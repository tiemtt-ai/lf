{{-- Đổi đáp án đúng of a Điền chỗ trống question: per blank, the right choice or more accepted answers. --}}
@php $inForce = (array) ($correct['blanks'] ?? []); @endphp
<span class="ui-field__label">{{ __('lf.LF_assessment_correction_answer_blanks') }}</span>
@foreach (($options['blanks'] ?? []) as $blank)
    @php $mine = (array) ($inForce[(string) $blank['no']] ?? []); @endphp
    <div class="ui-field">
        @if (($blank['kind'] ?? null) === \App\Services\Assessment\QuestionTypes\FillBlank::KIND_SELECT)
            <label class="ui-caption" for="assessment-correction-blank-{{ $blank['no'] }}">({{ $blank['no'] }}) {{ __('lf.LF_assessment_correction_answer_choice') }}</label>
            <select id="assessment-correction-blank-{{ $blank['no'] }}" name="blanks[{{ $blank['no'] }}][key]" x-bind:disabled="kind !== 'answer_key'">
                @foreach (($blank['choices'] ?? []) as $choice)
                    <option value="{{ $choice['key'] }}" @selected((int) ($mine['key'] ?? 0) === (int) $choice['key'])>{{ $choice['text'] }}</option>
                @endforeach
            </select>
        @else
            <label class="ui-caption" for="assessment-correction-blank-{{ $blank['no'] }}">({{ $blank['no'] }}) {{ __('lf.LF_assessment_correction_accepted_now', ['answers' => implode(' | ', $mine['accepted'] ?? [])]) }}</label>
            <textarea id="assessment-correction-blank-{{ $blank['no'] }}" name="blanks[{{ $blank['no'] }}][extra]" rows="2" maxlength="12000" x-bind:disabled="kind !== 'answer_key'"
                      placeholder="{{ __('lf.LF_assessment_correction_answer_extra_placeholder') }}"></textarea>
        @endif
    </div>
@endforeach
<p class="ui-caption">{{ __('lf.LF_assessment_correction_answer_extra_help') }}</p>
