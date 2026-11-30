<?php

namespace Tests\Feature\Assessment;

use App\Services\Assessment\QuestionTypes\QuestionTypes;
use Illuminate\Support\Facades\View;
use Tests\TestCase;

/** The question type registry (ADR-0036 D1 rule 2, D8): the nine types, what each allows, and a take page partial for each. */
class AssessmentQuestionTypesTest extends TestCase
{
    public function test_the_registry_holds_the_nine_types_with_their_rules(): void
    {
        $this->assertSame(['single_choice', 'multiple_choice', 'true_false', 'short_answer', 'fill_blank', 'matching', 'ordering', 'essay', 'speaking'], QuestionTypes::keys());
        $this->assertSame(['single_choice', 'multiple_choice'], QuestionTypes::withOptions());
        $this->assertSame(['essay', 'speaking'], QuestionTypes::gradedByHand());
        $this->assertSame(['essay'], QuestionTypes::allowingFiles());
        $this->assertSame(['short_answer', 'fill_blank'], QuestionTypes::allowingScoreOverride());
        $this->assertSame(['matching', 'ordering'], QuestionTypes::formOnly());

        $answerTypes = array_map(fn ($type) => $type->answerType(), QuestionTypes::all());
        $this->assertSame(['single_choice' => 'option', 'multiple_choice' => 'option', 'true_false' => 'structured',
            'short_answer' => 'text', 'fill_blank' => 'structured', 'matching' => 'structured', 'ordering' => 'structured',
            'essay' => 'text', 'speaking' => 'audio'], $answerTypes);
        // Cách tính điểm (D9): the first is what a new question starts with.
        $this->assertSame(['single_choice' => ['all_or_nothing'], 'multiple_choice' => ['per_part', 'all_or_nothing'],
            'true_false' => ['per_part', 'all_or_nothing', 'thpt_true_false'], 'short_answer' => ['all_or_nothing'],
            'fill_blank' => ['per_part', 'all_or_nothing'], 'matching' => ['per_part', 'all_or_nothing'],
            'ordering' => ['per_part', 'all_or_nothing'], 'essay' => ['all_or_nothing'], 'speaking' => ['all_or_nothing']], QuestionTypes::scoringMethods());

        foreach (QuestionTypes::all() as $type) {
            $this->assertTrue(View::exists($type->takeView()), $type->key().' has no take page partial');
            // Every type labels itself in both languages.
            $this->assertNotSame('lf.LF_assessment_question_type_'.$type->key(), __('lf.LF_assessment_question_type_'.$type->key(), [], 'vi'));
            $this->assertNotSame('lf.LF_assessment_question_type_'.$type->key(), __('lf.LF_assessment_question_type_'.$type->key(), [], 'en'));
        }

        $this->assertFalse(QuestionTypes::exists('drag_drop'));
        $this->assertFalse(QuestionTypes::exists(null));
    }

    public function test_answer_rules_per_type(): void
    {
        $two = fn (bool $a, bool $b) => [['text' => 'A', 'correct' => $a], ['text' => 'B', 'correct' => $b]];

        $this->assertNull(QuestionTypes::get('single_choice')->answerProblem($two(true, false)));
        $this->assertSame('single', QuestionTypes::get('single_choice')->answerProblem($two(true, true)));
        $this->assertSame('single', QuestionTypes::get('single_choice')->draftProblem($two(true, true)));
        $this->assertNull(QuestionTypes::get('multiple_choice')->answerProblem($two(true, true)));
        $this->assertNull(QuestionTypes::get('multiple_choice')->draftProblem($two(true, true)));
        $this->assertSame('multiple', QuestionTypes::get('multiple_choice')->answerProblem($two(false, false)));
        $this->assertSame('true_false', QuestionTypes::get('true_false')->answerProblem(
            QuestionTypes::get('true_false')->optionsFrom(['true_false_answer' => null])));
        $this->assertNull(QuestionTypes::get('true_false')->answerProblem(
            QuestionTypes::get('true_false')->optionsFrom(['true_false_answer' => 'false'])));
        $this->assertSame('short_answer', QuestionTypes::get('short_answer')->answerProblem([]));
        $this->assertNull(QuestionTypes::get('essay')->answerProblem([]));
        $this->assertNull(QuestionTypes::get('speaking')->answerProblem([]));
    }
}
