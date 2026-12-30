<?php

namespace App\Services\Assessment\Capture;

use App\Models\User;
use App\Services\Assessment\AssessmentCategoryService;
use App\Services\Assessment\AssessmentMarkup;
use App\Services\Assessment\AssessmentPromptMediaService;
use App\Services\Assessment\AssessmentQuestionService;
use App\Services\Assessment\AssessmentQuizService;
use App\Services\Assessment\QuestionTypes\Numbers;
use App\Services\Assessment\QuestionTypes\QuestionTypes;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** The bank questions Câu tương tự starts from (ADR-0046 D9): which ones may, and what they hold in the shape of a capture item. */
final class CaptureOriginals
{
    private const OPTIONS_TABLE = 'core_assessment_question_options';

    public function __construct(private readonly AssessmentQuestionService $questions) {}

    /**
     * Lone questions `$user` may change that are no one's equivalent, have no picture or audio, are not Nói, and have
     * room for `$per` more in their group.
     */
    public function eligible(int $customerId, User $user, int $per = 1): Builder
    {
        $of = fn (string $table) => fn ($query) => $query->selectRaw('1')->from($table.' as x')->whereColumn('x.question_id', 'q.id')->where('x.customer_id', $customerId);

        return $this->questions->scoped($customerId, $user, 'q')->whereNull('q.passage_id')->whereNull('q.variant_of_id')
            ->where('q.question_type', '<>', 'speaking')->where('q.status', '<>', 'archived')
            ->whereNotExists($of(AssessmentPromptMediaService::TABLE))
            ->whereNotExists(fn ($query) => $of(self::OPTIONS_TABLE)($query)->whereNotNull('x.media_file_id'))
            ->where(fn ($count) => $count->selectRaw('count(*)')->from(AssessmentQuestionService::TABLE.' as v')->whereColumn('v.variant_of_id', 'q.id')
                ->where('v.customer_id', $customerId), '<=', AssessmentQuestionService::VARIANT_GROUP_MAX - 1 - $per);
    }

    /**
     * The eligible questions of a quiz draft, in its order.
     *
     * @return Collection<int, object{id: int, has_variant: bool}>
     */
    public function ofQuiz(int $customerId, User $user, int $quizId, int $per = 1): Collection
    {
        return $this->eligible($customerId, $user, $per)
            ->join(AssessmentQuizService::QUESTIONS_TABLE.' as qq', fn ($join) => $join->on('qq.question_id', '=', 'q.id')->on('qq.customer_id', '=', 'q.customer_id'))
            ->join(AssessmentQuizService::SECTIONS_TABLE.' as s', fn ($join) => $join->on('s.id', '=', 'qq.quiz_section_id')->on('s.customer_id', '=', 'qq.customer_id'))
            ->where('qq.quiz_id', $quizId)->orderBy('s.sort_order')->orderBy('qq.sort_order')
            ->select('q.id')->selectRaw('EXISTS (SELECT 1 FROM '.AssessmentQuestionService::TABLE.' v WHERE v.variant_of_id = q.id AND v.customer_id = q.customer_id) as has_variant')
            ->get()->map(fn (object $row) => (object) ['id' => (int) $row->id, 'has_variant' => (bool) $row->has_variant]);
    }

    /**
     * The questions by id, in the order asked; one deleted meanwhile is left out.
     *
     * @param  list<int>  $ids
     * @return Collection<int, object{id: int, content: array<string, mixed>, category: string|null, level: string|null, cognitive: string|null, variants: list<string>, existing: list<string>}>
     */
    public function load(int $customerId, array $ids): Collection
    {
        $rows = DB::table(AssessmentQuestionService::TABLE.' as q')
            ->join('core_assessment_question_contents as c', fn ($join) => $join->on('c.question_id', '=', 'q.id')->on('c.customer_id', '=', 'q.customer_id')
                ->where('c.locale', '=', $this->questions->locale()))
            ->leftJoin(AssessmentCategoryService::TABLE.' as cat', fn ($join) => $join->on('cat.id', '=', 'q.category_id')->on('cat.customer_id', '=', 'q.customer_id'))
            ->where('q.customer_id', $customerId)->where(fn ($query) => $query->whereIn('q.id', $ids)->orWhereIn('q.variant_of_id', $ids))
            ->orderBy('q.id')->get(['q.*', 'c.prompt', 'c.explanation', 'c.reference_answer', 'c.content_format', 'cat.name as category_name'])->keyBy('id');
        $options = DB::table(self::OPTIONS_TABLE)->where('customer_id', $customerId)->whereIn('question_id', $rows->keys())
            ->orderBy('sort_order')->get()->groupBy('question_id');
        $content = $rows->map(fn (object $row) => self::content($row, $options->get($row->id) ?? collect()));
        $groups = $rows->whereNotNull('variant_of_id')->groupBy('variant_of_id');

        return collect($ids)->filter(fn (int $id) => $rows->has($id))->mapWithKeys(fn (int $id) => [$id => (object) [
            'id' => $id,
            'content' => $content[$id],
            'category' => $rows[$id]->category_name,
            'level' => $rows[$id]->difficulty_level,
            'cognitive' => $rows[$id]->cognitive_level,
            'variants' => ($groups->get($id) ?? collect())->map(fn (object $row) => CaptureNormalizer::fingerprint($content[$row->id]))->values()->all(),
            'existing' => ($groups->get($id) ?? collect())->map(fn (object $row) => AssessmentMarkup::excerpt($content[$row->id]['prompt'], AssessmentMarkup::MARKUP, true, 300))->values()->all(),
        ]]);
    }

    /** What the AI is sent about each original (D10.1). @return list<array<string, mixed>> */
    public static function forProvider(Collection $originals): array
    {
        $keep = ['question_type', 'prompt', 'options', 'statements', 'accepted_answers', 'blanks', 'pairs', 'distractors', 'order_items', 'reference_answer', 'explanation'];

        return $originals->map(fn (object $original) => array_filter([
            'id' => $original->id, 'category' => $original->category, 'difficulty' => $original->level, 'cognitive_level' => $original->cognitive,
            ...array_intersect_key($original->content, array_flip($keep)), 'existing' => $original->existing,
        ], fn ($value) => filled($value)))->values()->all();
    }

    /** A stored question as the question form would send it, the shape of a capture item. */
    private static function content(object $row, Collection $options): array
    {
        $state = QuestionTypes::editorState($row->question_type, $options, $row);
        $markup = fn (?string $text) => $row->content_format === AssessmentMarkup::MARKUP ? $text : ($text === null ? null : AssessmentMarkup::fromPlain($text));
        $texts = fn (iterable $list) => collect($list)->map(fn ($text) => (string) $text)->filter(fn (string $text) => $text !== '')->values()->all();
        $filled = fn (iterable $list, string $key) => collect($list)->filter(fn (array $entry) => (string) $entry[$key] !== '')->values();
        $type = $row->question_type;

        return [
            'number' => '',
            'question_type' => $type,
            'prompt' => (string) $markup($row->prompt),
            'explanation' => $markup($row->explanation),
            'reference_answer' => $markup($row->reference_answer),
            'default_points' => number_format((float) $row->default_points, 2, '.', ''),
            'answer_kind' => $state['answerKind'],
            'options' => $filled($state['choiceOptions'], 'text')->map(fn (array $option) => ['text' => (string) $option['text'], 'correct' => (bool) $option['correct']])->all(),
            // One statement without text is a whole question answered Đúng or Sai.
            'statements' => $type === 'true_false' ? collect($state['trueFalseStatements'])->values()->all() : [],
            // The form shows a decimal comma; a capture item holds the stored number.
            'accepted_answers' => array_map(fn (string $text) => $state['answerKind'] === 'number' ? (Numbers::normalize($text) ?? $text) : $text, $texts($state['acceptedAnswers'])),
            'blanks' => collect($state['fillBlanks'])->map(fn (array $blank) => ['no' => $blank['no'], 'kind' => $blank['kind'],
                'accepted' => $blank['kind'] === 'select' ? [] : $texts($blank['accepted']),
                'choices' => $blank['kind'] === 'select' ? $filled($blank['choices'], 'text')->all() : []])->values()->all(),
            'pairs' => $filled($state['matchPairs'], 'left')->all(),
            'distractors' => $texts($state['matchDistractors']),
            'order_items' => $texts($state['orderItems']),
        ];
    }
}
