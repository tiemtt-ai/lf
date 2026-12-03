{{-- Điền chỗ trống (ADR-0036 D8.3): the prompt drawn with its blanks in place, each typed or picked from a list. --}}
@php
    $blanks = collect($question->structure['blanks'] ?? [])->keyBy('no');
    // A number used twice (a version published before that was refused) gets one field; the others read "(n) ____".
    $drawn = [];
    $draw = function (int $no) use ($blanks, $question, $name, &$drawn): string {
        $blank = isset($drawn[$no]) ? null : $blanks->get($no);
        $drawn[$no] = true;
        $label = e(__('lf.LF_assessment_question_blank_label', ['no' => $no]));
        $value = $question->response[(string) $no] ?? null;
        if ($blank === null) {
            return e(\App\Services\Assessment\AssessmentMarkup::blankText($no));
        }
        if ($blank['kind'] === 'select') {
            $options = '<option value="">'.e('('.$no.')').'</option>';
            foreach ($blank['choices'] as $choice) {
                $options .= '<option value="'.(int) $choice['key'].'"'.($value === (int) $choice['key'] ? ' selected' : '').'>'
                    .e(\App\Services\Assessment\AssessmentMarkup::plain($choice['text'], $question->format)).'</option>';
            }

            return '<select class="lf-exam-blank lf-exam-blank--select" name="'.e($name.'[response]['.$no.']').'" aria-label="'.$label.'">'.$options.'</select>';
        }

        return '<input type="text" class="lf-exam-blank" name="'.e($name.'[response]['.$no.']').'" maxlength="500" autocomplete="off" spellcheck="false"'
            .' value="'.e(is_string($value) ? $value : '').'" aria-label="'.$label.'" placeholder="('.$no.')">';
    };
@endphp
<div class="lf-exam-text lf-exam-question__prompt lf-exam-blanks">{{ \App\Services\Assessment\AssessmentMarkup::html($question->prompt, $question->format, $draw, $figures ?? null) }}</div>
