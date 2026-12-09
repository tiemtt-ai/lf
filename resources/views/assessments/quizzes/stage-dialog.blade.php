@php
    $isEdit = $stage !== null;
    $type = match (true) {
        $isEdit && $stage->stage_mode === 'interview' => 'interview',
        $isEdit && $stage->choose_count !== null => 'elective',
        default => 'fixed',
    };
    $composites = \App\Services\Assessment\AssessmentCompositeService::class;
    $points = $stage?->converted_points !== null && $isEdit ? rtrim(rtrim((string) $stage->converted_points, '0'), '.') : '';
    $scoring = \App\Services\Assessment\CompositeScoring::class;
    // Cách tính điểm (ADR-0036 Amendment 1.20, D5.11): raw, proportional or a table; an elective stage cannot be raw.
    $method = $stage->score_method ?? ($points !== '' ? 'proportional' : ($type === 'elective' ? 'proportional' : 'raw'));
    $tableText = $isEdit && $stage->score_table !== null ? $scoring::text($stage->score_table) : '';
    $eliminatory = $isEdit && $stage->eliminatory_score !== null ? $scoring::show((float) $stage->eliminatory_score) : '';
    $copies = $tables->map(fn ($row) => ['label' => $row->quiz_title.' · '.$row->title, 'text' => $scoring::text($row->score_table)])->values();
@endphp
{{-- Chặng of a Bài thi tổ hợp (ADR-0036 D5): its own clock, one quiz or K of N, and the points it is worth; or a chặng
     Nói hẹn giờ (ADR-0038 D1), outside the clock, taken with an examiner at a booked ca. --}}
<form class="ui-modal__form" method="POST" novalidate data-modal-columns="2" x-data="{ type: @js($type), method: @js($method), copies: @js($copies) }"
      x-effect="if (type === 'elective' && method === 'raw') method = 'proportional'"
      action="{{ $isEdit ? route($routePrefix.'.stages.update', [$quizId, $stage->id]) : route($routePrefix.'.stages.store', $quizId) }}">
    @csrf
    @if ($isEdit)
        @method('PUT')
    @endif
    <header class="ui-modal__header">
        <div>
            <h3 id="assessment-composite-stage-dialog-title">{{ $isEdit ? __('lf.LF_assessment_composite_stage_edit') : __('lf.LF_assessment_composite_stage_create') }}</h3>
        </div>
        <button class="ui-modal__close cursor-interaction" type="button" data-ui-dialog-form-cancel
                aria-label="{{ __('lf.LF_common_button_close') }}">×</button>
    </header>
    <div class="ui-modal__body">
        {{-- Rà Kiểm tra 2026-12-09: name and clock; the two choices side by side, each tip naming every option; then the numbers
             the choices ask for, sharing one row however many there are; the table, when chosen, last. --}}
        <div class="ui-modal__grid">
            <div class="ui-field">
                <label class="ui-field__label" for="assessment-composite-stage-title"><span class="ui-field__required" aria-hidden="true">*</span>{{ __('lf.LF_assessment_composite_stage_title') }}</label>
                <input id="assessment-composite-stage-title" type="text" name="title" value="{{ $stage?->title }}" required maxlength="255"
                       placeholder="{{ __('lf.LF_assessment_composite_stage_title_placeholder') }}">
            </div>
            <div class="ui-field">
                @php
                    $durationHelp = __('lf.LF_assessment_composite_stage_duration_help', ['max' => $composites::MAX_STAGE_MINUTES]);
                    $interviewHelp = __('lf.LF_assessment_composite_interview_minutes_help', ['max' => $composites::MAX_INTERVIEW_MINUTES]);
                @endphp
                <label class="ui-field__label ui-field__label--tip" for="assessment-composite-stage-duration"><span><span class="ui-field__required" aria-hidden="true">*</span><span x-text="type === 'interview' ? @js(__('lf.LF_assessment_composite_interview_minutes')) : @js(__('lf.LF_assessment_composite_stage_duration'))">{{ __($type === 'interview' ? 'lf.LF_assessment_composite_interview_minutes' : 'lf.LF_assessment_composite_stage_duration') }}</span></span>
                    <x-info-tip :text="$type === 'interview' ? $interviewHelp : $durationHelp"
                                :expr="'type === \'interview\' ? '.\Illuminate\Support\Js::from($interviewHelp).' : '.\Illuminate\Support\Js::from($durationHelp)" /></label>
                <input id="assessment-composite-stage-duration" type="number" name="duration_minutes" min="1" max="{{ $composites::MAX_STAGE_MINUTES }}"
                       x-bind:max="type === 'interview' ? {{ $composites::MAX_INTERVIEW_MINUTES }} : {{ $composites::MAX_STAGE_MINUTES }}"
                       {{-- Switched to Nói hẹn giờ with the box empty: the default length of a session, as a new interview stage opens
                            with (rà Kiểm tra 2026-12-09). Only a change of type runs it, so a box the user cleared stays empty. --}}
                       x-effect="if (type === 'interview' && $el.value === '') $el.value = {{ $composites::DEFAULT_INTERVIEW_MINUTES }}"
                       step="1" inputmode="numeric" required value="{{ $stage?->duration_minutes ?? ($type === 'interview' ? $composites::DEFAULT_INTERVIEW_MINUTES : '') }}">
            </div>
            <div class="ui-field">
                @php
                    $typeHelp = collect(['fixed', 'elective', 'interview'])->map(fn ($option) => '• '.__('lf.LF_assessment_composite_stage_type_'.$option)."\t".__('lf.LF_assessment_composite_stage_type_'.$option.'_help', ['max' => $composites::MAX_ELECTIVE]))->implode("\n");
                @endphp
                <span class="ui-field__label ui-field__label--tip"><span id="assessment-composite-stage-type">{{ __('lf.LF_assessment_composite_stage_type') }}</span>
                    <x-info-tip class="lf-info-tip--lines lf-info-tip--wide" :text="$typeHelp" /></span>
                <div class="ui-chip-list" role="radiogroup" aria-labelledby="assessment-composite-stage-type">
                    @foreach (['fixed', 'elective', 'interview'] as $option)
                        <label class="ui-chip cursor-interaction">
                            <input type="radio" name="stage_type" value="{{ $option }}" x-model="type" @checked($type === $option)>
                            <x-backend-icon name="check" class="ui-chip__check" />
                            {{ __('lf.LF_assessment_composite_stage_type_'.$option) }}
                        </label>
                    @endforeach
                </div>
            </div>
            <div class="ui-field">
                @php
                    // Every way of scoring in the tip; for a Tự chọn stage it first says why Điểm gốc is off.
                    $methodHelp = collect($scoring::METHODS)->map(fn ($option) => '• '.__('lf.LF_assessment_composite_score_method_'.$option)."\t".__('lf.LF_assessment_composite_score_method_'.$option.'_help'))->implode("\n");
                    $electiveNote = __('lf.LF_assessment_composite_score_method_elective_note')."\n";
                @endphp
                <span class="ui-field__label ui-field__label--tip"><span id="assessment-composite-stage-method">{{ __('lf.LF_assessment_composite_score_method') }}</span>
                    <x-info-tip class="lf-info-tip--lines lf-info-tip--wide" :text="($type === 'elective' ? $electiveNote : '').$methodHelp"
                                :expr="'(type === \'elective\' ? '.\Illuminate\Support\Js::from($electiveNote).' : \'\') + '.\Illuminate\Support\Js::from($methodHelp)" /></span>
                <div class="ui-chip-list" role="radiogroup" aria-labelledby="assessment-composite-stage-method">
                    @foreach ($scoring::METHODS as $option)
                        <label class="ui-chip cursor-interaction" @if ($option === 'raw') x-bind:class="{ 'is-disabled': type === 'elective' }" @endif>
                            <input type="radio" name="score_method" value="{{ $option }}" x-model="method" @checked($method === $option)
                                   @if ($option === 'raw') x-bind:disabled="type === 'elective'" @endif>
                            <x-backend-icon name="check" class="ui-chip__check" />
                            {{ __('lf.LF_assessment_composite_score_method_'.$option) }}
                        </label>
                    @endforeach
                </div>
            </div>
            <div class="ui-stage-numbers">
                <div class="ui-field" x-show="type === 'elective'" @if ($type !== 'elective') x-cloak @endif>
                    <label class="ui-field__label ui-field__label--tip" for="assessment-composite-stage-choose"><span><span class="ui-field__required" aria-hidden="true">*</span>{{ __('lf.LF_assessment_composite_stage_choose') }}</span>
                        <x-info-tip :text="__('lf.LF_assessment_composite_stage_choose_help')" /></label>
                    <input id="assessment-composite-stage-choose" type="number" name="choose_count" min="1" max="{{ $composites::MAX_ELECTIVE - 1 }}"
                           step="1" inputmode="numeric" value="{{ $stage?->choose_count }}" x-bind:disabled="type !== 'elective'">
                </div>
                <div class="ui-field" x-show="method === 'proportional'" @if ($method !== 'proportional') x-cloak @endif>
                    <label class="ui-field__label ui-field__label--tip" for="assessment-composite-stage-points"><span><span class="ui-field__required" aria-hidden="true">*</span>{{ __('lf.LF_assessment_composite_stage_points') }}</span>
                        <x-info-tip :text="__($type === 'elective' ? 'lf.LF_assessment_composite_stage_points_help_elective' : 'lf.LF_assessment_composite_stage_points_help')"
                                    :expr="'type === \'elective\' ? '.\Illuminate\Support\Js::from(__('lf.LF_assessment_composite_stage_points_help_elective')).' : '.\Illuminate\Support\Js::from(__('lf.LF_assessment_composite_stage_points_help'))" /></label>
                    <input id="assessment-composite-stage-points" type="number" name="converted_points" min="0.01" max="999999" step="0.01" inputmode="decimal"
                           value="{{ $points }}" x-bind:disabled="method !== 'proportional'">
                </div>
                <div class="ui-field">
                    <label class="ui-field__label ui-field__label--tip" for="assessment-composite-stage-eliminatory"><span>{{ __('lf.LF_assessment_composite_eliminatory') }}</span>
                        <x-info-tip :text="__('lf.LF_assessment_composite_eliminatory_help')" /></label>
                    <input id="assessment-composite-stage-eliminatory" type="number" name="eliminatory_score" min="0" max="999999" step="0.01" inputmode="decimal"
                           value="{{ $eliminatory !== '' ? str_replace(',', '.', $eliminatory) : '' }}" placeholder="{{ __('lf.LF_assessment_composite_eliminatory_none') }}">
                </div>
                <div class="ui-field" x-show="type === 'interview'" @if ($type !== 'interview') x-cloak @endif>
                    <label class="ui-field__label ui-field__label--tip" for="assessment-composite-stage-due"><span><span class="ui-field__required" aria-hidden="true">*</span>{{ __('lf.LF_assessment_composite_interview_due') }}</span>
                        <x-info-tip :text="__('lf.LF_assessment_composite_interview_due_help', ['max' => $composites::MAX_INTERVIEW_DUE_DAYS])" /></label>
                    <input id="assessment-composite-stage-due" type="number" name="interview_due_days" min="1" max="{{ $composites::MAX_INTERVIEW_DUE_DAYS }}"
                           step="1" inputmode="numeric" value="{{ $stage?->interview_due_days ?? $composites::DEFAULT_INTERVIEW_DUE_DAYS }}" x-bind:disabled="type !== 'interview'">
                </div>
                <div class="ui-field" x-show="type !== 'interview'" @if ($type === 'interview') x-cloak @endif>
                    <label class="ui-field__label ui-field__label--tip" for="assessment-composite-stage-break"><span>{{ __('lf.LF_assessment_composite_stage_break') }}</span>
                        <x-info-tip :text="__('lf.LF_assessment_composite_stage_break_help', ['max' => $composites::MAX_BREAK_MINUTES])" /></label>
                    <input id="assessment-composite-stage-break" type="number" name="break_minutes" min="0" max="{{ $composites::MAX_BREAK_MINUTES }}"
                           step="1" inputmode="numeric" value="{{ $isEdit ? (int) $stage->break_minutes : 0 }}" x-bind:disabled="type === 'interview'">
                </div>
            </div>
            <div class="ui-field ui-field--full" x-show="method === 'table'" @if ($method !== 'table') x-cloak @endif>
                <div class="ui-composite-table-head">
                    <label class="ui-field__label ui-field__label--tip" for="assessment-composite-stage-table"><span><span class="ui-field__required" aria-hidden="true">*</span>{{ __('lf.LF_assessment_composite_score_table') }}</span>
                        <x-info-tip :text="__('lf.LF_assessment_composite_score_table_help', ['max' => $scoring::MAX_TABLE_ROWS])" /></label>
                    @if ($copies->isNotEmpty())
                        <select class="ui-composite-table-copy" aria-label="{{ __('lf.LF_assessment_composite_score_table_copy') }}" data-ui-kit-select
                                x-on:change="if ($event.target.value !== '') { $refs.table.value = copies[$event.target.value].text; $refs.table.dispatchEvent(new Event('input', { bubbles: true })); }">
                            <option value="">{{ __('lf.LF_assessment_composite_score_table_copy') }}</option>
                            @foreach ($copies as $i => $copy)
                                <option value="{{ $i }}">{{ $copy['label'] }}</option>
                            @endforeach
                        </select>
                    @endif
                </div>
                <textarea id="assessment-composite-stage-table" name="score_table" rows="8" x-ref="table" class="ui-composite-table-input" spellcheck="false"
                          placeholder="{{ __('lf.LF_assessment_composite_score_table_placeholder') }}" x-bind:disabled="method !== 'table'">{{ $tableText }}</textarea>
            </div>
        </div>
    </div>
    <footer class="ui-modal__footer">
        <span class="ui-caption ui-field__error" role="alert" data-ui-dialog-form-feedback></span>
        <button type="button" class="ui-button cursor-interaction" data-ui-dialog-form-cancel>{{ __('lf.LF_common_button_cancel') }}</button>
        <button type="submit" class="ui-button ui-button--primary cursor-interaction" data-ui-dialog-form-submit>
            <x-backend-icon name="check" class="ui-icon" />
            {{ __('lf.LF_common_button_confirm') }}
        </button>
    </footer>
</form>
