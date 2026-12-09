{{-- Sửa đáp án sau khi đã thi (ADR-0036 Amendment 1.8, D9.6): "Cho điểm tất cả" or "Đổi đáp án đúng" on one frozen
     question; saving grades every finished attempt of the version again. The version itself never changes. --}}
@php
    $trim = fn ($value) => rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');
    $date = fn ($value) => $value ? \Illuminate\Support\Carbon::parse($value)->format('d/m/Y H:i') : '—';
    $startWith = $keyView ? 'answer_key' : 'full_credit';
@endphp
<form class="ui-modal__form" method="POST" novalidate action="{{ route($routePrefix.'.corrections.store', $question->id) }}"
      x-data="{ kind: @js($startWith) }">
    @csrf
    <header class="ui-modal__header">
        <div>
            <h3 id="assessment-correction-title">{{ __('lf.LF_assessment_correction_title') }}</h3>
            <p class="ui-caption">{{ __('lf.LF_assessment_correction_scope', ['quiz' => $question->version->title, 'version' => $question->version->version_no, 'count' => $reach['attempts']]) }}</p>
        </div>
        <button class="ui-modal__close cursor-interaction" type="button" data-ui-dialog-form-cancel
                aria-label="{{ __('lf.LF_common_button_close') }}">×</button>
    </header>
    <div class="ui-modal__body">
        <div class="ui-modal__grid">
            <div class="ui-field ui-field--full">
                <span class="ui-field__label">{{ __('lf.LF_assessment_question_prompt') }}</span>
                <p class="ui-passage-content">{{ \Illuminate\Support\Str::limit($prompt, 400) }}</p>
                <p class="ui-caption">{{ __('lf.LF_assessment_question_type_'.$question->question_type) }} · {{ __('lf.LF_assessment_learner_fact_points', ['points' => $trim($question->points)]) }}@if ($fullCredit) · {{ __('lf.LF_assessment_correction_full_credit_now') }}@endif</p>
            </div>

            <fieldset class="ui-field ui-field--full" data-ui-error-for="correction_type">
                {{-- Every way this question can be fixed, names bold, as the other forms list their choices (rà Kiểm tra 2026-12-09). --}}
                @php
                    $kindHelp = collect($keyView ? ['answer_key', 'full_credit'] : ['full_credit'])
                        ->map(fn ($kind) => '• '.__('lf.LF_assessment_correction_kind_'.$kind)."\t".__('lf.LF_assessment_correction_'.$kind.'_help'))->implode("\n");
                @endphp
                <legend class="ui-field__label ui-field__label--tip"><span><span class="ui-field__required" aria-hidden="true">*</span>{{ __('lf.LF_assessment_correction_kind') }}</span>
                    <x-info-tip class="lf-info-tip--wide" :text="$kindHelp" /></legend>
                <div class="ui-radio-group__options">
                    @if ($keyView)
                        <label class="ui-check"><input type="radio" name="correction_type" value="answer_key" x-model="kind"> {{ __('lf.LF_assessment_correction_kind_answer_key') }}</label>
                    @endif
                    <label class="ui-check"><input type="radio" name="correction_type" value="full_credit" x-model="kind"> {{ __('lf.LF_assessment_correction_kind_full_credit') }}</label>
                </div>
                @unless ($keyView)
                    <p class="ui-caption">{{ __('lf.LF_assessment_correction_full_credit_only') }}</p>
                @endunless
            </fieldset>

            @if ($keyView)
                <div class="ui-field ui-field--full" data-ui-error-for="answer" x-show="kind === 'answer_key'">
                    @include($keyView)
                </div>
            @endif

            <div class="ui-field ui-field--full" data-ui-error-for="reason">
                <label class="ui-field__label ui-field__label--tip" for="assessment-correction-reason"><span><span class="ui-field__required" aria-hidden="true">*</span>{{ __('lf.LF_assessment_correction_reason') }}</span>
                    <x-info-tip :text="__('lf.LF_assessment_correction_reason_help')" /></label>
                <textarea id="assessment-correction-reason" name="reason" rows="2" required minlength="5" maxlength="500"
                          placeholder="{{ __('lf.LF_assessment_correction_reason_placeholder') }}"></textarea>
            </div>

            <div class="ui-field ui-field--full">
                <p class="ui-caption">{{ __('lf.LF_assessment_correction_effect') }}</p>
                @if ($reach['kept'] > 0)
                    <p class="ui-caption">{{ trans_choice('lf.LF_assessment_correction_kept', $reach['kept'], ['count' => $reach['kept']]) }}</p>
                @endif
                <p class="ui-caption">{{ __('lf.LF_assessment_correction_bank_note') }}</p>
            </div>

            @if ($history->isNotEmpty())
                <div class="ui-field ui-field--full">
                    <span class="ui-field__label">{{ __('lf.LF_assessment_correction_history') }}</span>
                    <ul class="ui-caption" data-correction-history>
                        @foreach ($history as $row)
                            <li>
                                {{ $date($row->created_at) }} · {{ $row->creator_name ?? '—' }} · {{ __('lf.LF_assessment_correction_kind_'.$row->correction_type) }}:
                                {{ $row->reason }}
                                @if ($row->applied_at)
                                    ({{ trans_choice('lf.LF_assessment_correction_changed', (int) $row->changed_count, ['count' => (int) $row->changed_count]) }})
                                @elseif ($row->is_current)
                                    ({{ __('lf.LF_assessment_correction_running') }})
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </div>
    </div>
    <footer class="ui-modal__footer">
        <span class="ui-caption ui-field__error" role="alert" data-ui-dialog-form-feedback></span>
        <button type="button" class="ui-button cursor-interaction" data-ui-dialog-form-cancel>{{ __('lf.LF_common_button_cancel') }}</button>
        <button type="submit" class="ui-button ui-button--primary cursor-interaction" data-ui-dialog-form-submit>
            <x-backend-icon name="check" class="ui-icon" />
            {{ __('lf.LF_assessment_correction_submit') }}
        </button>
    </footer>
</form>
