<?php

namespace App\Services\Assessment\Capture;

use App\Exceptions\QuestionCaptureFailure;
use App\Jobs\RunAssessmentCapture;
use App\Models\User;
use App\Services\Assessment\AssessmentCategoryService;
use App\Support\TenantContext;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Tạo đề từ ảnh, PDF, DOCX, and questions made by the AI (ADR-0046): one row per request, seen and changed only by the person who made it, whatever
 * their role. This class owns the row's life — sending, trying again, deleting, expiring; CaptureRunner reads the pages
 * and CaptureReviewService turns what was read into questions.
 */
final class AssessmentCaptureService
{
    public const TABLE = 'core_assessment_captures';

    public const ITEMS_TABLE = 'core_assessment_capture_items';

    /** Chép đề, Soạn câu mới (D8): both from pages. */
    public const PAGE_TASKS = ['transcribe', 'compose'];

    /** Câu tương tự (D9): from bank questions, without any file. */
    public const VARIANT = 'variant';

    public const COMPOSE_MAX = 40;

    /** Candidates of one Câu tương tự request, and how many of them count as one page (D10). */
    public const VARIANT_MAX = 60;

    public const VARIANTS_PER_PAGE = 5;

    public const RUNNING = ['queued', 'preparing', 'reading', 'checking'];

    public const KEEP_DAYS = 7;

    /** Uploads one person may have in progress: a guard on cost and on the queue. */
    public const MAX_RUNNING = 3;

    private const STUCK_MINUTES = 60;

    public function __construct(
        private readonly CaptureFiles $files,
        private readonly CaptureGate $gate,
    ) {}

    public function scoped(int $customerId, User $user): Builder
    {
        return DB::table(self::TABLE)->where('customer_id', $customerId)->where('created_by', $user->id)->whereNull('purged_at');
    }

    public function find(int $customerId, User $user, int $id, bool $lock = false): object
    {
        $capture = $this->scoped($customerId, $user)->where('id', $id)->when($lock, fn ($query) => $query->lockForUpdate())->first();
        abort_if($capture === null, 404);
        $capture->sources = json_decode((string) $capture->sources, true) ?: [];
        $capture->pages = json_decode((string) $capture->pages, true) ?: [];
        $capture->options = json_decode((string) $capture->options, true) ?: [];

        return $capture;
    }

    /** Lần gần đây: the author's uploads of the last days, newest first, with how many questions wait. */
    public function recent(int $customerId, User $user, int $limit = 20): Collection
    {
        $count = fn (string $status) => fn ($query) => $query->from(self::ITEMS_TABLE.' as i')->selectRaw('count(*)')
            ->whereColumn('i.capture_id', self::TABLE.'.id')->where('i.customer_id', $customerId)->where('i.item_kind', 'question')->where('i.status', $status);

        return $this->scoped($customerId, $user)->select(['id', 'title', 'task', 'status', 'error_code', 'page_count', 'quiz_id', 'created_at', 'expires_at'])
            ->selectSub($count('pending'), 'pending_count')->selectSub($count('accepted'), 'accepted_count')
            ->orderByDesc('created_at')->orderByDesc('id')->limit($limit)->get();
    }

    /** @return Collection<int, object> the items in document order, decoded */
    public function items(int $customerId, int $captureId): Collection
    {
        return DB::table(self::ITEMS_TABLE)->where('customer_id', $customerId)->where('capture_id', $captureId)->orderBy('sort_order')->get()
            ->map(self::decode(...));
    }

    public static function decode(object $item): object
    {
        foreach (['content', 'figures', 'flags'] as $column) {
            $item->{$column} = json_decode((string) $item->{$column}, true) ?: [];
        }

        return $item;
    }

    /**
     * Sends photos, or one document, to be read. The same capture_uuid sent again (a double click, a resent form) gives
     * back the first capture.
     *
     * @param  array{capture_uuid: string, title: string, category_id: int|null, from: int|null, to: int|null, task?: string, options?: array<string, mixed>|null}  $data
     * @param  list<UploadedFile>  $photos
     */
    public function create(int $customerId, User $user, array $data, array $photos, ?UploadedFile $document): int
    {
        abort_unless($this->gate->enabled($customerId), 403);
        if (($id = $this->sent($customerId, $user, $data['capture_uuid'])) !== null) {
            return $id;
        }
        $this->assertRoom($customerId, $user);
        if ($data['category_id'] !== null && ! DB::table(AssessmentCategoryService::TABLE)->where('customer_id', $customerId)
            ->where('id', $data['category_id'])->where('status', 'active')->exists()) {
            throw ValidationException::withMessages(['category_id' => __('lf.LF_assessment_question_error_category')]);
        }

        $clean = [];
        try {
            foreach ($photos as $i => $photo) {
                try {
                    $clean[] = CaptureFiles::clean($photo);
                } catch (Throwable) {
                    throw ValidationException::withMessages(['photos' => __('lf.LF_assessment_capture_error_photo', ['number' => $i + 1])]);
                }
            }

            return DB::transaction(function () use ($customerId, $user, $data, $clean, $photos, $document): int {
                $id = $this->insert($customerId, $user, $data);
                $sources = [];
                foreach ($clean as $i => $photo) {
                    $name = $photos[$i]->getClientOriginalName();
                    $sources[] = ['kind' => 'image', 'media_file_id' => $this->files->store($photo, $id, CaptureFiles::SOURCE, $name, (int) $user->id),
                        'name' => mb_substr($name, 0, 255), 'from' => null, 'to' => null];
                }
                if ($document !== null) {
                    $name = $document->getClientOriginalName();
                    $sources[] = ['kind' => strtolower($document->getClientOriginalExtension()),
                        'media_file_id' => $this->files->store($document, $id, CaptureFiles::SOURCE, $name, (int) $user->id),
                        'name' => mb_substr($name, 0, 255), 'from' => $data['from'], 'to' => $data['to']];
                }
                DB::table(self::TABLE)->where('customer_id', $customerId)->where('id', $id)->update(['sources' => self::json($sources)]);
                // After the virus-scan jobs of the files, which were queued by the same commit.
                RunAssessmentCapture::dispatch($customerId, $id, 1)->afterCommit();

                return $id;
            });
        } catch (UniqueConstraintViolationException $exception) {
            return $this->sent($customerId, $user, $data['capture_uuid']) ?? throw $exception;
        } finally {
            foreach ($clean as $photo) {
                @unlink($photo->getRealPath());
            }
        }
    }

    /**
     * AI tạo câu tương tự (D9): asks for candidates of the given originals, which the caller chose among the eligible
     * ones (CaptureOriginals). Whole originals only: those past VARIANT_MAX candidates are left for another request.
     *
     * @param  array{capture_uuid: string, title: string, per: int, changes: list<string>, note: string|null, quiz_id: int|null}  $data
     * @param  list<int>  $questionIds
     */
    public function createVariants(int $customerId, User $user, array $data, array $questionIds): int
    {
        abort_unless($this->gate->enabled($customerId, CaptureGate::VARIANT), 403);
        if (($id = $this->sent($customerId, $user, $data['capture_uuid'])) !== null) {
            return $id;
        }
        $this->assertRoom($customerId, $user, 'per');
        $options = ['question_ids' => array_slice($questionIds, 0, max(1, intdiv(self::VARIANT_MAX, $data['per'])))]
            + array_intersect_key($data, array_flip(['per', 'changes', 'note', 'quiz_id']));
        try {
            return DB::transaction(function () use ($customerId, $user, $data, $options): int {
                $id = $this->insert($customerId, $user, ['task' => self::VARIANT, 'category_id' => null, 'options' => $options] + $data);
                RunAssessmentCapture::dispatch($customerId, $id, 1)->afterCommit();

                return $id;
            });
        } catch (UniqueConstraintViolationException $exception) {
            return $this->sent($customerId, $user, $data['capture_uuid']) ?? throw $exception;
        }
    }

    /** The words of a status: making questions reads as another step than reading them. */
    public static function statusKey(string $task, string $status): string
    {
        return 'lf.LF_assessment_capture_status_'.$status.($task !== 'transcribe' && in_array($status, ['queued', 'reading', 'failed'], true) ? '_make' : '');
    }

    /** What a Câu tương tự request takes from the centre's pages. */
    public static function variantPages(int $candidates): int
    {
        return (int) ceil($candidates / self::VARIANTS_PER_PAGE);
    }

    /** Thử lại: the same files or originals, and for a document another page range. */
    public function retry(int $customerId, User $user, int $id, ?int $from, ?int $to): void
    {
        $task = $this->find($customerId, $user, $id)->task;
        abort_unless($this->gate->enabled($customerId, $task === self::VARIANT ? CaptureGate::VARIANT : CaptureGate::PURPOSE), 403);
        $this->assertRoom($customerId, $user);
        $stale = DB::transaction(function () use ($customerId, $user, $id, $from, $to): array {
            $capture = $this->find($customerId, $user, $id, true);
            abort_unless($capture->status === 'failed', 409, __('lf.LF_assessment_capture_error_changed'));
            $sources = array_map(fn (array $source) => $source['kind'] === 'image' ? $source : array_replace($source, ['from' => $from, 'to' => $to]), $capture->sources);
            $values = ['status' => 'queued', 'error_code' => null, 'attempt_no' => (int) $capture->attempt_no + 1] + self::touched();
            $stale = [];
            if ($sources !== $capture->sources) {
                $stale = array_column($capture->pages, 'media_file_id');
                $values += ['sources' => self::json($sources), 'pages' => null, 'page_count' => 0];
            }
            DB::table(self::TABLE)->where('customer_id', $customerId)->where('id', $id)->update($values);
            RunAssessmentCapture::dispatch($customerId, $id, $values['attempt_no'])->afterCommit();

            return $stale;
        });
        if ($stale !== []) {
            $this->files->release($customerId, $id, $stale);
        }
    }

    /** Xoá: what was read and its files; questions already accepted stay in the bank. */
    public function delete(int $customerId, User $user, int $id): void
    {
        $capture = $this->find($customerId, $user, $id);
        abort_if(in_array($capture->status, self::RUNNING, true), 409, __('lf.LF_assessment_capture_error_running'));
        $this->purge($customerId, $id);
    }

    /**
     * D7: the files and the raw content go. Only the rows of accepted questions stay, without content, to trace them; a
     * capture nothing was accepted from goes entirely.
     */
    public function purge(int $customerId, int $id): void
    {
        $purged = DB::transaction(function () use ($customerId, $id): bool {
            $capture = DB::table(self::TABLE)->where('customer_id', $customerId)->where('id', $id)->whereNull('purged_at')->lockForUpdate()->first(['status']);
            if ($capture === null || in_array($capture->status, self::RUNNING, true)) {
                return false;
            }
            $items = fn () => DB::table(self::ITEMS_TABLE)->where('customer_id', $customerId)->where('capture_id', $id);
            $items()->where('status', '<>', 'accepted')->delete();
            $items()->update(['content' => null, 'figures' => null, 'flags' => null]);
            DB::table(self::TABLE)->where('customer_id', $customerId)->where('id', $id)
                ->update(['sources' => null, 'pages' => null, 'options' => null, 'purged_at' => now(), 'updated_at' => now()]);

            return true;
        });
        if (! $purged) {
            return;
        }
        $this->files->release($customerId, $id);
        DB::table(self::TABLE)->where('customer_id', $customerId)->where('id', $id)
            ->whereNotExists(fn ($items) => $items->selectRaw('1')->from(self::ITEMS_TABLE)->whereColumn('capture_id', self::TABLE.'.id'))->delete();
    }

    /**
     * The scheduled clean-up: captures a worker dropped are stopped, expired ones purged.
     *
     * @return array{stopped: int, purged: int}
     */
    public function prune(): array
    {
        $stopped = 0;
        foreach (DB::table(self::TABLE)->whereIn('status', self::RUNNING)->where('updated_at', '<', now()->subMinutes(self::STUCK_MINUTES))
            ->get(['id', 'customer_id', 'attempt_no']) as $capture) {
            $stopped += (int) $this->stop((int) $capture->customer_id, (int) $capture->id, (int) $capture->attempt_no, 'interrupted');
        }
        $purged = 0;
        $previous = TenantContext::customer();
        try {
            foreach (DB::table(self::TABLE)->whereNull('purged_at')->where('expires_at', '<=', now())->whereNotIn('status', self::RUNNING)
                ->orderBy('id')->limit(200)->get(['id', 'customer_id']) as $capture) {
                TenantContext::set(DB::table('saas_customers')->where('id', $capture->customer_id)->first());
                try {
                    $this->purge((int) $capture->customer_id, (int) $capture->id);
                    $purged++;
                } catch (Throwable $exception) {
                    report($exception);
                }
            }
        } finally {
            TenantContext::set($previous);
        }

        return ['stopped' => $stopped, 'purged' => $purged];
    }

    /**
     * Stops an attempt. During the second pass the questions are already there, so they go to review unchecked (D5.3).
     */
    public function stop(int $customerId, int $id, int $attempt, string $errorCode): bool
    {
        $rows = fn () => DB::table(self::TABLE)->where('customer_id', $customerId)->where('id', $id)->where('attempt_no', $attempt);
        $stopped = $rows()->where('status', 'checking')->exists()
            ? app(CaptureRunner::class)->review($customerId, $id, $attempt, [], null)
            : $rows()->whereIn('status', ['queued', 'preparing', 'reading'])->update([
                'status' => 'failed', 'error_code' => (new QuestionCaptureFailure($errorCode))->errorCode] + self::touched()) === 1;
        // A worker that died during a call left its pages held: the attempt is closed now, so they are given back (D5.5).
        $this->gate->settle($customerId);

        return $stopped;
    }

    /** @return array{expires_at: Carbon, updated_at: Carbon} every change starts the 7 days again */
    public static function touched(): array
    {
        return ['expires_at' => now()->addDays(self::KEEP_DAYS), 'updated_at' => now()];
    }

    public static function json(array $value): string
    {
        return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    public static function newUuid(): string
    {
        return (string) Str::uuid();
    }

    /** The request this form already made: a double click, a form sent again. */
    private function sent(int $customerId, User $user, string $uuid): ?int
    {
        $id = $this->scoped($customerId, $user)->where('capture_uuid', $uuid)->value('id');

        return $id === null ? null : (int) $id;
    }

    /** @param  array{capture_uuid: string, title: string, category_id: int|null, task?: string, options?: array<string, mixed>|null}  $data */
    private function insert(int $customerId, User $user, array $data): int
    {
        return DB::table(self::TABLE)->insertGetId([
            'customer_id' => $customerId, 'capture_uuid' => $data['capture_uuid'], 'title' => $data['title'], 'category_id' => $data['category_id'],
            'task' => $data['task'] ?? 'transcribe', 'options' => isset($data['options']) ? self::json($data['options']) : null,
            'created_by' => $user->id, 'created_at' => now()] + self::touched());
    }

    private function assertRoom(int $customerId, User $user, string $field = 'photos'): void
    {
        if ($this->scoped($customerId, $user)->whereIn('status', self::RUNNING)->count() >= self::MAX_RUNNING) {
            throw ValidationException::withMessages([$field => __('lf.LF_assessment_capture_error_busy', ['count' => self::MAX_RUNNING])]);
        }
    }
}
