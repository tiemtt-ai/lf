<?php

namespace App\Services\Assessment\Capture;

use App\Models\User;
use App\Services\Assessment\AssessmentCategoryService;
use App\Services\Assessment\AssessmentMarkup;
use App\Services\Assessment\AssessmentPassageService;
use App\Services\Assessment\AssessmentPromptMediaService;
use App\Services\Assessment\AssessmentQuestionService;
use App\Services\Assessment\AssessmentQuizDraftService;
use App\Services\Assessment\AssessmentQuizService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * The author's decisions on what was read (ADR-0046, Quy trình 5–6). Accepting saves through the services the question
 * and passage forms use, as the author's own content; nothing else turns a capture into a question.
 */
final class CaptureReviewService
{
    /** Flags after which a question cannot be Sẵn sàng, whatever its answer looks like. */
    private const DRAFT_FLAGS = ['no_answer', 'incomplete', 'missing_audio'];

    public function __construct(
        private readonly AssessmentCaptureService $captures,
        private readonly CaptureFiles $files,
        private readonly AssessmentQuestionService $questions,
        private readonly AssessmentPassageService $passages,
        private readonly AssessmentPromptMediaService $media,
        private readonly AssessmentQuizService $quizzes,
        private readonly AssessmentQuizDraftService $drafts,
    ) {}

    /**
     * The present status of accepted questions; one deleted since is left out.
     *
     * @param  list<int>  $questionIds
     * @return array<int, string>
     */
    public function savedStatuses(int $customerId, User $user, array $questionIds): array
    {
        return $questionIds === [] ? [] : $this->questions->scoped($customerId, $user)->whereIn('id', $questionIds)->pluck('status', 'id')->all();
    }

    /**
     * Nhận: the question, and its passage the first time, go to the author's bank; a câu tương tự joins its original's
     * group. `$asDraft`: Nháp even when it is complete.
     *
     * @return array{question_id: int, status: string}
     */
    public function accept(int $customerId, User $user, int $captureId, int $itemId, bool $asDraft = false): array
    {
        $capture = $this->captures->find($customerId, $user, $captureId);
        $workspace = CaptureFiles::workspace();
        try {
            return $this->acceptOne($customerId, $user, $capture, $itemId, $workspace, $asDraft);
        } finally {
            CaptureFiles::forget($workspace);
        }
    }

    /**
     * Nhận các câu không có nhãn: each question is saved on its own, so one that cannot be saved stays waiting.
     *
     * @return array{accepted: int, failed: int}
     */
    public function acceptClean(int $customerId, User $user, int $captureId): array
    {
        $capture = $this->captures->find($customerId, $user, $captureId);
        $result = ['accepted' => 0, 'failed' => 0];
        $workspace = CaptureFiles::workspace();
        try {
            foreach ($this->captures->items($customerId, $captureId) as $item) {
                if ($item->item_kind !== 'question' || $item->status !== 'pending' || $item->flags !== []) {
                    continue;
                }
                try {
                    $this->acceptOne($customerId, $user, $capture, (int) $item->id, $workspace);
                    $result['accepted']++;
                } catch (ValidationException) {
                    $result['failed']++;
                }
            }
        } finally {
            CaptureFiles::forget($workspace);
        }

        return $result;
    }

    /** Bỏ, or Khôi phục a question that was put aside. */
    public function dismiss(int $customerId, User $user, int $captureId, int $itemId, bool $dismissed): void
    {
        DB::transaction(function () use ($customerId, $user, $captureId, $itemId, $dismissed): void {
            $this->open($customerId, $user, $captureId);
            $this->lockItem($customerId, $captureId, $itemId, $dismissed ? 'pending' : 'dismissed');
            $this->update($customerId, $itemId, ['status' => $dismissed ? 'dismissed' : 'pending', 'decided_at' => $dismissed ? now() : null]);
        });
    }

    /**
     * Moves one frame of a waiting question or passage: image n of its text is what the frame holds.
     *
     * @param  array{x: float, y: float, w: float, h: float}  $box
     * @return array{page: int, x: float, y: float, w: float, h: float}
     */
    public function moveFigure(int $customerId, User $user, int $captureId, int $itemId, int $index, array $box): array
    {
        return DB::transaction(function () use ($customerId, $user, $captureId, $itemId, $index, $box): array {
            $capture = $this->open($customerId, $user, $captureId);
            $item = $this->lockItem($customerId, $captureId, $itemId, 'pending', null);
            abort_unless(isset($item->figures[$index]), 404);
            $frame = CaptureNormalizer::frame($item->figures[$index]['page'], $box['x'], $box['y'], $box['w'], $box['h'], (int) $capture->page_count);
            if ($frame === null) {
                throw ValidationException::withMessages(['figure' => __('lf.LF_assessment_capture_error_figure')]);
            }
            $figures = $item->figures;
            $figures[$index] = $frame;
            $this->update($customerId, $itemId, ['figures' => AssessmentCaptureService::json($figures)]);

            return $frame;
        });
    }

    /**
     * Tạo đề nháp from the accepted questions that are Sẵn sàng, one section per part of the document; once per capture.
     *
     * @return array{quiz_id: int, added: int, left: int} left: accepted questions still Nháp, not in the quiz
     */
    public function createQuiz(int $customerId, User $user, int $captureId, string $title, string $type): array
    {
        return DB::transaction(function () use ($customerId, $user, $captureId, $title, $type): array {
            $capture = $this->open($customerId, $user, $captureId);
            abort_if($capture->task === AssessmentCaptureService::VARIANT, 404);
            $items = $this->captures->items($customerId, $captureId)->where('item_kind', 'question')->where('status', 'accepted')->whereNotNull('question_id');
            $ready = $this->questions->scoped($customerId, $user)->whereIn('id', $items->pluck('question_id'))->where('status', 'published')->whereNull('variant_of_id')
                ->pluck('id')->map(fn ($id) => (int) $id)->flip();
            $sections = [];
            foreach ($items as $item) {
                if (! $ready->has((int) $item->question_id)) {
                    continue;
                }
                $name = (string) $item->section_title;
                if ($sections === [] || end($sections)['name'] !== $name) {
                    $sections[] = ['name' => $name, 'ids' => []];
                }
                $sections[array_key_last($sections)]['ids'][] = (int) $item->question_id;
            }
            if ($sections === []) {
                throw ValidationException::withMessages(['title' => __('lf.LF_assessment_capture_error_no_ready')]);
            }
            $quizId = $this->quizzes->save($customerId, $user, null, [
                'title' => $title, 'description' => null, 'category_id' => $this->category($customerId, $capture),
                'assessment_type' => $type, 'pass_score_percentage' => null,
            ] + AssessmentQuizService::MODE_DEFAULTS[$type], array_map(fn (array $section) => [
                'title' => $section['name'] !== '' ? $section['name'] : __('lf.LF_assessment_quiz_default_section')], $sections));
            $sectionIds = $this->drafts->sections($customerId, $quizId)->pluck('id')->all();
            $added = 0;
            foreach ($sections as $i => $section) {
                $added += $this->drafts->addQuestions($customerId, $user, $quizId, (int) $sectionIds[$i], $section['ids'], [], true);
            }
            DB::table(AssessmentCaptureService::TABLE)->where('customer_id', $customerId)->where('id', $captureId)
                ->update(['status' => 'completed', 'quiz_id' => $quizId] + AssessmentCaptureService::touched());

            return ['quiz_id' => $quizId, 'added' => $added, 'left' => $items->count() - $added];
        });
    }

    /** @return array{question_id: int, status: string} */
    private function acceptOne(int $customerId, User $user, object $capture, int $itemId, string $workspace, bool $asDraft = false): array
    {
        $items = $this->captures->items($customerId, (int) $capture->id)->keyBy('id');
        $item = $items[$itemId] ?? null;
        abort_if($item === null || $item->item_kind !== 'question', 404);
        $parent = $item->parent_id === null ? null : $items[$item->parent_id];
        // The pictures are cut before anything is locked: it reads files. A frame moved meanwhile is refused below.
        $figures = $this->cut($capture, $item, $workspace);
        $passageFigures = $parent !== null && $parent->status === 'pending' ? $this->cut($capture, $parent, $workspace) : [];

        return DB::transaction(function () use ($customerId, $user, $capture, $item, $parent, $figures, $passageFigures, $asDraft): array {
            $this->open($customerId, $user, (int) $capture->id);
            $passageId = null;
            if ($parent !== null) {
                $parentNow = $this->lockItem($customerId, (int) $capture->id, (int) $parent->id, null, 'passage');
                $passageId = $parentNow->status === 'accepted' ? $parentNow->passage_id : $this->savePassage($customerId, $user, $capture, $parent, $parentNow, $passageFigures);
                if ($passageId === null) {
                    throw ValidationException::withMessages(['item' => __('lf.LF_assessment_capture_error_passage_gone')]);
                }
            }
            $locked = $this->lockItem($customerId, (int) $capture->id, (int) $item->id, 'pending');
            abort_if($locked->figures !== $item->figures, 409, __('lf.LF_assessment_capture_error_changed'));

            $status = ! $asDraft && array_intersect(array_column($item->flags, 'code'), self::DRAFT_FLAGS) === [] && CaptureNormalizer::problem($item->content) === null ? 'published' : 'draft';
            $questionId = $capture->task === AssessmentCaptureService::VARIANT ? $this->saveVariant($customerId, $user, $locked, $status) : $this->questions->save($customerId, $user, null, [
                'category_id' => $this->category($customerId, $capture),
                'skill_type' => $this->skill($item->content['question_type'], $item->flags),
                'difficulty_level' => null, 'status' => $status, 'content_format' => AssessmentMarkup::MARKUP,
                'passage_id' => $passageId === null ? null : (int) $passageId, 'rubric_id' => null,
            ] + $item->content);
            $this->attach('question', $customerId, $user, $questionId, $figures, $item->content['prompt']);
            $this->update($customerId, (int) $item->id, ['status' => 'accepted', 'question_id' => $questionId, 'decided_at' => now()]);
            DB::table(AssessmentCaptureService::TABLE)->where('customer_id', $customerId)->where('id', $capture->id)->update(AssessmentCaptureService::touched());

            return ['question_id' => $questionId, 'status' => $status];
        });
    }

    private function saveVariant(int $customerId, User $user, object $item, string $status): int
    {
        if ($item->source_question_id === null || ! $this->questions->scoped($customerId, $user)->where('id', $item->source_question_id)
            ->whereNull('passage_id')->whereNull('variant_of_id')->where('question_type', $item->content['question_type'])->exists()) {
            throw ValidationException::withMessages(['item' => __('lf.LF_assessment_similar_error_original')]);
        }

        return $this->questions->saveVariant($customerId, $user, (int) $item->source_question_id, ['status' => $status, 'content_format' => AssessmentMarkup::MARKUP] + $item->content);
    }

    /** @param  array<string, UploadedFile>  $figures */
    private function savePassage(int $customerId, User $user, object $capture, object $read, object $now, array $figures): int
    {
        abort_if($now->figures !== $read->figures || $now->status !== 'pending', 409, __('lf.LF_assessment_capture_error_changed'));
        $passageId = $this->passages->save($customerId, $user, null, [
            'title' => $now->content['title'], 'content' => $now->content['content'], 'status' => 'published',
            'category_id' => $this->category($customerId, $capture), 'skill_type' => null, 'difficulty_level' => null,
        ]);
        $this->attach('passage', $customerId, $user, $passageId, $figures, $now->content['title']);
        $this->update($customerId, (int) $now->id, ['status' => 'accepted', 'passage_id' => $passageId, 'decided_at' => now()]);

        return $passageId;
    }

    /** @param  array<string, UploadedFile>  $figures */
    private function attach(string $kind, int $customerId, User $user, int $ownerId, array $figures, string $name): void
    {
        if ($figures !== []) {
            $this->media->sync($kind, $customerId, (int) $user->id, $ownerId, $figures, [], AssessmentMarkup::excerpt($name, AssessmentMarkup::MARKUP, true, 100));
        }
    }

    /**
     * The pictures of an item, cut out of the page images.
     *
     * @return array<string, UploadedFile> prompt media slot => picture
     */
    private function cut(object $capture, object $item, string $workspace): array
    {
        $slots = array_values(array_filter(AssessmentPromptMediaService::roles('question'), fn (string $slot) => AssessmentPromptMediaService::fileType('question', $slot) === 'image'));
        $files = [];
        foreach ($item->figures as $i => $frame) {
            $page = $workspace.'/page-'.$frame['page'];
            $path = $workspace.'/figure-'.$item->id.'-'.$i.'.jpg';
            try {
                if (! is_file($page)) {
                    $this->files->copy((int) $capture->pages[$frame['page'] - 1]['media_file_id'], (int) $capture->id, $page);
                }
                PageCrop::jpeg($page, $frame, $path);
            } catch (Throwable $exception) {
                report($exception);
                throw ValidationException::withMessages(['item' => __('lf.LF_assessment_capture_error_page_wait')]);
            }
            $files[$slots[$i]] = new UploadedFile($path, 'figure-'.($i + 1).'.jpg', 'image/jpeg', null, true);
        }

        return $files;
    }

    /**
     * The category chosen when sending, while it can still take new content; one archived since leaves what is accepted
     * Chưa phân loại, so the review is never stuck on it.
     */
    private function category(int $customerId, object $capture): ?int
    {
        return $capture->category_id !== null && DB::table(AssessmentCategoryService::TABLE)->where('customer_id', $customerId)
            ->where('id', $capture->category_id)->where('status', 'active')->exists() ? (int) $capture->category_id : null;
    }

    private function skill(string $type, array $flags): ?string
    {
        return match (true) {
            in_array('missing_audio', array_column($flags, 'code'), true) => 'listening',
            $type === 'speaking' => 'speaking',
            default => null,
        };
    }

    /** The author's capture, locked, while it is under review. */
    private function open(int $customerId, User $user, int $captureId): object
    {
        $capture = $this->captures->find($customerId, $user, $captureId, true);
        abort_unless($capture->status === 'review', 409, __('lf.LF_assessment_capture_error_changed'));

        return $capture;
    }

    private function lockItem(int $customerId, int $captureId, int $itemId, ?string $status, ?string $kind = 'question'): object
    {
        $item = DB::table(AssessmentCaptureService::ITEMS_TABLE)->where('customer_id', $customerId)->where('capture_id', $captureId)->where('id', $itemId)
            ->when($kind !== null, fn ($query) => $query->where('item_kind', $kind))->lockForUpdate()->first();
        abort_if($item === null, 404);
        abort_if($status !== null && $item->status !== $status, 409, __('lf.LF_assessment_capture_error_changed'));

        return AssessmentCaptureService::decode($item);
    }

    private function update(int $customerId, int $itemId, array $values): void
    {
        DB::table(AssessmentCaptureService::ITEMS_TABLE)->where('customer_id', $customerId)->where('id', $itemId)->update($values + ['updated_at' => now()]);
    }
}
