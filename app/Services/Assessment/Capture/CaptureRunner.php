<?php

namespace App\Services\Assessment\Capture;

use App\Contracts\Ai\QuestionCaptureProvider;
use App\Exceptions\QuestionCaptureFailure;
use App\Support\Ai\CapturePage;
use App\Support\Ai\QuestionCaptureContract;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * One attempt of a capture in the background (ADR-0046, Quy trình 1–4): pages, first pass, second pass, review. Câu
 * tương tự has no pages: its first pass starts from bank questions. Every
 * step moves the row only from the state it expects, so an attempt that was stopped or replaced ends quietly.
 */
final class CaptureRunner
{
    public function __construct(
        private readonly AssessmentCaptureService $captures,
        private readonly CaptureFiles $files,
        private readonly CapturePages $pages,
        private readonly CaptureGate $gate,
        private readonly CaptureNormalizer $normalizer,
        private readonly CaptureOriginals $originals,
    ) {}

    /** @return bool false: the files are still being scanned, come back later */
    public function run(int $customerId, int $captureId, int $attempt): bool
    {
        $capture = DB::table(AssessmentCaptureService::TABLE)->where('customer_id', $customerId)->where('id', $captureId)
            ->where('attempt_no', $attempt)->where('status', 'queued')->first();
        if ($capture === null) {
            return true;
        }
        $sources = json_decode((string) $capture->sources, true) ?: [];
        $capture->options = json_decode((string) $capture->options, true) ?: [];
        $workspace = null;
        try {
            if ($capture->task === AssessmentCaptureService::VARIANT) {
                if ($this->move($capture, 'queued', ['status' => 'reading'])) {
                    $this->makeVariants($capture);
                }

                return true;
            }
            // Thử lại reads the page images an earlier attempt stored: they are scanned like the files sent.
            $stored = json_decode((string) $capture->pages, true) ?: [];
            if (! $this->scanned($customerId, $sources, array_column($stored, 'media_file_id'))) {
                return false;
            }
            if (! $this->move($capture, 'queued', ['status' => 'preparing'])) {
                return true;
            }
            $workspace = CaptureFiles::workspace();
            $pages = $stored !== [] ? $this->pages->restore($captureId, $stored, $workspace)
                : $this->keep($capture, $this->pages->prepare($captureId, $sources, $workspace));
            if (! $this->move($capture, 'preparing', ['status' => 'reading'])) {
                return true;
            }
            $this->read($capture, $pages);
        } catch (Throwable $exception) {
            if (! $exception instanceof QuestionCaptureFailure) {
                report($exception);
            }
            $this->captures->stop($customerId, $captureId, $attempt, $exception instanceof QuestionCaptureFailure ? $exception->errorCode : 'interrupted');
        } finally {
            if ($workspace !== null) {
                CaptureFiles::forget($workspace);
            }
        }

        return true;
    }

    /**
     * @param  list<array<string, mixed>>  $sources
     * @param  list<int>  $pageIds  page images kept by an earlier attempt
     */
    private function scanned(int $customerId, array $sources, array $pageIds): bool
    {
        if ($sources === []) {
            throw new QuestionCaptureFailure('no_files');
        }
        $ids = [...array_column($sources, 'media_file_id'), ...$pageIds];
        $statuses = $this->files->statuses($customerId, $ids);
        if (count($statuses) !== count(array_unique($ids)) || array_diff($statuses, ['ready', 'processing', 'uploading', 'pending']) !== []) {
            throw new QuestionCaptureFailure('file_rejected');
        }

        return array_diff($statuses, ['ready']) === [];
    }

    /**
     * Keeps the page images made from a document, for the review screen and for another attempt.
     *
     * @param  list<array<string, mixed>>  $pages
     * @return list<array<string, mixed>>
     */
    private function keep(object $capture, array $pages): array
    {
        return DB::transaction(function () use ($capture, $pages): array {
            foreach ($pages as &$page) {
                $page['media_file_id'] ??= $this->files->store(CapturePages::upload($page['path'], $page['number']), (int) $capture->id,
                    CaptureFiles::PAGE, $capture->title.' — '.$page['number'], (int) $capture->created_by);
            }
            unset($page);
            DB::table(AssessmentCaptureService::TABLE)->where('customer_id', $capture->customer_id)->where('id', $capture->id)->update([
                'page_count' => count($pages),
                'pages' => AssessmentCaptureService::json(array_map(fn (array $page) => ['media_file_id' => $page['media_file_id'], 'text' => $page['text']], $pages)),
                'updated_at' => now(),
            ]);

            return $pages;
        });
    }

    /** @param  list<array<string, mixed>>  $pages */
    private function read(object $capture, array $pages): void
    {
        $sent = array_map(CapturePages::forProvider(...), $pages);
        $count = count($pages);
        $compose = $capture->task === 'compose';
        [$instructions, $name, $schema] = $compose
            ? [QuestionCaptureContract::composeInstructions($capture->options), 'new_questions', QuestionCaptureContract::composeSchema($capture->options)]
            : [QuestionCaptureContract::readInstructions(), 'exam_questions', QuestionCaptureContract::readSchema()];
        $answer = $this->gate->run(CaptureGate::PURPOSE, $this->correlation($capture, 'read'), (int) $capture->created_by, $count, $count,
            fn (QuestionCaptureProvider $provider, string $model) => $provider->answer($model, $instructions, $sent, $name, $schema),
            fn (array $data) => $compose ? QuestionCaptureContract::assertComposed($data) : QuestionCaptureContract::assertRead($data));

        $rows = $compose ? $this->normalizer->composed($answer['data'], $count, $capture->options) : $this->normalizer->items($answer['data'], $count);
        $this->propose($capture, $rows, $answer['run_uuid'], $sent);
    }

    private function makeVariants(object $capture): void
    {
        $options = $capture->options;
        $originals = $this->originals->load((int) $capture->customer_id, $options['question_ids']);
        if ($originals->isEmpty()) {
            throw new QuestionCaptureFailure('nothing_made');
        }
        $pages = AssessmentCaptureService::variantPages($originals->count() * $options['per']);
        $answer = $this->gate->run(CaptureGate::VARIANT, $this->correlation($capture, 'read'), (int) $capture->created_by, $pages, $pages,
            fn (QuestionCaptureProvider $provider, string $model) => $provider->answer($model, QuestionCaptureContract::variantInstructions(CaptureOriginals::forProvider($originals), $options),
                [], 'similar_questions', QuestionCaptureContract::variantSchema()),
            QuestionCaptureContract::assertVariants(...));

        $made = $this->normalizer->variants($answer['data'], $originals, $options['per']);
        $this->propose($capture, $made['rows'], $answer['run_uuid'], [], ['options' => AssessmentCaptureService::json(['dropped' => $made['dropped']] + $options)]);
    }

    /**
     * Keeps what the first pass gave for the author, then has it checked.
     *
     * @param  list<array<string, mixed>>  $rows
     * @param  list<CapturePage>  $pages
     * @param  array<string, mixed>  $values
     */
    private function propose(object $capture, array $rows, string $runUuid, array $pages, array $values = []): void
    {
        if ($rows === []) {
            throw new QuestionCaptureFailure('nothing_made');
        }
        $saved = DB::transaction(function () use ($capture, $rows, $runUuid, $values): bool {
            if (! $this->move($capture, 'reading', ['status' => 'checking', 'read_run_uuid' => $runUuid] + $values)) {
                return false;
            }
            $passages = [];
            $now = now();
            foreach ($rows as $i => $row) {
                $id = DB::table(AssessmentCaptureService::ITEMS_TABLE)->insertGetId([
                    'customer_id' => $capture->customer_id, 'capture_id' => $capture->id,
                    'parent_id' => $row['parent_key'] === null ? null : $passages[$row['parent_key']],
                    'item_kind' => $row['kind'], 'sort_order' => $i + 1, 'page_no' => $row['page'],
                    'source_question_id' => $row['source_question_id'] ?? null, 'section_title' => $row['section'],
                    'content' => AssessmentCaptureService::json($row['content']), 'figures' => AssessmentCaptureService::json($row['figures']),
                    'answer_source' => $row['answer_source'], 'flags' => AssessmentCaptureService::json($row['flags']),
                    'created_at' => $now, 'updated_at' => $now,
                ]);
                if ($row['kind'] === 'passage') {
                    $passages[$row['key']] = $id;
                }
            }

            return true;
        });
        if ($saved) {
            $this->check($capture, $pages);
        }
    }

    /** The second pass: it never stops the review (D5.3). @param  list<\App\Support\Ai\CapturePage>  $pages */
    private function check(object $capture, array $pages): void
    {
        $results = [];
        $runUuid = null;
        try {
            $items = $this->captures->items((int) $capture->customer_id, (int) $capture->id)->keyBy('id');
            $asked = $items->where('item_kind', 'question')->filter(CaptureChecker::checkable(...))->each(function (object $item) use ($items): void {
                $parent = $item->parent_id === null ? null : $items[$item->parent_id];
                $item->passage = $parent === null ? null : trim($parent->content['title']."\n".$parent->content['content']);
                $item->figures = [...$item->figures, ...($parent->figures ?? [])];
            });
            if ($asked->isNotEmpty()) {
                $questions = CaptureChecker::questions($asked->values()->all());
                $shown = $asked->flatMap(fn (object $item) => array_column($item->figures, 'page'))->unique()->all();
                $sent = array_values(array_filter($pages, fn ($page) => in_array($page->number, $shown, true)));
                $answer = $this->gate->run($capture->task === AssessmentCaptureService::VARIANT ? CaptureGate::VARIANT : CaptureGate::PURPOSE, $this->correlation($capture, 'check'), (int) $capture->created_by, 1, 0,
                    fn (QuestionCaptureProvider $provider, string $model) => $provider->answer($model, QuestionCaptureContract::checkInstructions($questions), $sent, 'exam_answers', QuestionCaptureContract::checkSchema()),
                    QuestionCaptureContract::assertCheck(...));
                $results = array_filter($answer['data']['results'], 'is_array');
                $runUuid = $answer['run_uuid'];
            }
        } catch (Throwable $exception) {
            if (! $exception instanceof QuestionCaptureFailure) {
                report($exception);
            }
            Log::notice('Question capture second pass skipped.', ['capture_id' => $capture->id]);
        }
        $this->review((int) $capture->customer_id, (int) $capture->id, (int) $capture->attempt_no, $results, $runUuid);
    }

    /**
     * Puts the flags of the second pass on the questions and opens the review.
     *
     * @param  array<int, array<string, mixed>>  $results
     */
    public function review(int $customerId, int $captureId, int $attempt, array $results, ?string $runUuid): bool
    {
        $byId = array_column($results, null, 'id');

        return DB::transaction(function () use ($customerId, $captureId, $attempt, $byId, $runUuid): bool {
            $moved = DB::table(AssessmentCaptureService::TABLE)->where('customer_id', $customerId)->where('id', $captureId)
                ->where('attempt_no', $attempt)->where('status', 'checking')
                ->update(['status' => 'review', 'check_run_uuid' => $runUuid] + AssessmentCaptureService::touched()) === 1;
            if (! $moved) {
                return false;
            }
            foreach ($this->captures->items($customerId, $captureId)->where('item_kind', 'question')->filter(CaptureChecker::checkable(...)) as $item) {
                $flag = CaptureChecker::flag($item->content, (string) $item->answer_source, $byId[$item->id] ?? null);
                if ($flag !== null) {
                    DB::table(AssessmentCaptureService::ITEMS_TABLE)->where('customer_id', $customerId)->where('id', $item->id)
                        ->update(['flags' => AssessmentCaptureService::json([...$item->flags, $flag]), 'updated_at' => now()]);
                }
            }

            return true;
        });
    }

    /** @param  array<string, mixed>  $values */
    private function move(object $capture, string $from, array $values): bool
    {
        return DB::table(AssessmentCaptureService::TABLE)->where('customer_id', $capture->customer_id)->where('id', $capture->id)
            ->where('attempt_no', $capture->attempt_no)->where('status', $from)->update($values + ['updated_at' => now()]) === 1;
    }

    private function correlation(object $capture, string $step): string
    {
        return CaptureGate::correlation($capture->capture_uuid, (int) $capture->attempt_no, $step);
    }
}
