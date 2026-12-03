@php
    $isEdit = $stage !== null;
    $type = match (true) {
        $isEdit && $stage->stage_mode === 'interview' => 'interview',
        $isEdit && $stage->choose_count !== null => 'elective',
        default => 'fixed',
    };
    $composites = \App\Services\Assessment\AssessmentCompositeService::class;
    $points = $stage?->converted_points !== null && $isEdit ? rtrim(rtrim((string) $stage->converted_points, '0'), '.') : '';
@endphp
{{-- Chặng of a Bài thi tổ hợp (ADR-0036 D5): its own clock, one quiz or K of N, and the points it is worth; or a chặng
     Nói hẹn giờ (ADR-0038 D1), outside the clock, taken with an examiner at a booked ca. --}}
<form class="ui-modal__form" method="POST" novalidate data-modal-columns="2" x-data="{ type: @js($type) }"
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
        <div class="ui-modal__grid">
            <div class="ui-field">
                <label class="ui-field__label" for="assessment-composite-stage-title"><span class="ui-field__required" aria-hidden="true">*</span>{{ __('lf.LF_assessment_composite_stage_title') }}</label>
                <input id="assessment-composite-stage-title" type="text" name="title" value="{{ $stage?->title }}" required maxlength="255"
                       placeholder="{{ __('lf.LF_assessment_composite_stage_title_placeholder') }}">
            </div>
            <div class="ui-field">
                <label class="ui-field__label ui-field__label--tip" for="assessment-composite-stage-duration"><span><span class="ui-field__required" aria-hidden="true">*</span><span x-text="type === 'interview' ? @js(__('lf.LF_assessment_composite_interview_minutes')) : @js(__('lf.LF_assessment_composite_stage_duration'))">{{ __($type === 'interview' ? 'lf.LF_assessment_composite_interview_minutes' : 'lf.LF_assessment_composite_stage_duration') }}</span></span>
                    <x-info-tip :text="$type === 'interview' ? __('lf.LF_assessment_composite_interview_minutes_help', ['max' => $composites::MAX_INTERVIEW_MINUTES]) : __('lf.LF_assessment_composite_stage_duration_help')"
                                :expr="'type === \'interview\' ? '.\Illuminate\Support\Js::from(__('lf.LF_assessment_composite_interview_minutes_help', ['max' => $composites::MAX_INTERVIEW_MINUTES])).' : '.\Illuminate\Support\Js::from(__('lf.LF_assessment_composite_stage_duration_help'))" /></label>
                <input id="assessment-composite-stage-duration" type="number" name="duration_minutes" min="1" max="{{ $composites::MAX_STAGE_MINUTES }}"
                       x-bind:max="type === 'interview' ? {{ $composites::MAX_INTERVIEW_MINUTES }} : {{ $composites::MAX_STAGE_MINUTES }}"
                       step="1" inputmode="numeric" required value="{{ $stage?->duration_minutes ?? ($type === 'interview' ? $composites::DEFAULT_INTERVIEW_MINUTES : '') }}">
            </div>
            <div class="ui-field ui-field--full">
                <span class="ui-field__label ui-field__label--tip"><span id="assessment-composite-stage-type">{{ __('lf.LF_assessment_composite_stage_type') }}</span>
                    <x-info-tip :text="__('lf.LF_assessment_composite_stage_type_'.$type.'_help')"
                                :expr="'('.\Illuminate\Support\Js::from(collect(['fixed', 'elective', 'interview'])->mapWithKeys(fn ($option) => [$option => __('lf.LF_assessment_composite_stage_type_'.$option.'_help')])).')[type]'" /></span>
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
            <div class="ui-field" x-show="type === 'elective'" @if ($type !== 'elective') x-cloak @endif>
                <label class="ui-field__label ui-field__label--tip" for="assessment-composite-stage-choose"><span><span class="ui-field__required" aria-hidden="true">*</span>{{ __('lf.LF_assessment_composite_stage_choose') }}</span>
                    <x-info-tip :text="__('lf.LF_assessment_composite_stage_choose_help')" /></label>
                <input id="assessment-composite-stage-choose" type="number" name="choose_count" min="1" max="{{ \App\Services\Assessment\AssessmentCompositeService::MAX_ELECTIVE - 1 }}"
                       step="1" inputmode="numeric" value="{{ $stage?->choose_count }}" x-bind:disabled="type !== 'elective'">
            </div>
            <div class="ui-field">
                <label class="ui-field__label ui-field__label--tip" for="assessment-composite-stage-points"><span><span class="ui-field__required" aria-hidden="true" x-show="type === 'elective'" @if ($type !== 'elective') x-cloak @endif>*</span>{{ __('lf.LF_assessment_composite_stage_points') }}</span>
                    <x-info-tip :text="__($type === 'elective' ? 'lf.LF_assessment_composite_stage_points_help_elective' : 'lf.LF_assessment_composite_stage_points_help')"
                                :expr="'type === \'elective\' ? '.\Illuminate\Support\Js::from(__('lf.LF_assessment_composite_stage_points_help_elective')).' : '.\Illuminate\Support\Js::from(__('lf.LF_assessment_composite_stage_points_help'))" /></label>
                <input id="assessment-composite-stage-points" type="number" name="converted_points" min="0.01" max="999999" step="0.01" inputmode="decimal"
                       value="{{ $points }}" placeholder="{{ __('lf.LF_assessment_composite_stage_points_raw') }}">
            </div>
            <div class="ui-field" x-show="type === 'interview'" @if ($type !== 'interview') x-cloak @endif>
                <label class="ui-field__label ui-field__label--tip" for="assessment-composite-stage-due"><span><span class="ui-field__required" aria-hidden="true">*</span>{{ __('lf.LF_assessment_composite_interview_due') }}</span>
                    <x-info-tip :text="__('lf.LF_assessment_composite_interview_due_help', ['max' => $composites::MAX_INTERVIEW_DUE_DAYS])" /></label>
                <input id="assessment-composite-stage-due" type="number" name="interview_due_days" min="1" max="{{ $composites::MAX_INTERVIEW_DUE_DAYS }}"
                       step="1" inputmode="numeric" value="{{ $stage?->interview_due_days ?? $composites::DEFAULT_INTERVIEW_DUE_DAYS }}" x-bind:disabled="type !== 'interview'">
            </div>
            <div class="ui-field" x-show="type !== 'interview'" @if ($type === 'interview') x-cloak @endif>
                <label class="ui-field__label ui-field__label--tip" for="assessment-composite-stage-break"><span>{{ __('lf.LF_assessment_composite_stage_break') }}</span>
                    <x-info-tip :text="__('lf.LF_assessment_composite_stage_break_help', ['max' => \App\Services\Assessment\AssessmentCompositeService::MAX_BREAK_MINUTES])" /></label>
                <input id="assessment-composite-stage-break" type="number" name="break_minutes" min="0" max="{{ \App\Services\Assessment\AssessmentCompositeService::MAX_BREAK_MINUTES }}"
                       step="1" inputmode="numeric" value="{{ $isEdit ? (int) $stage->break_minutes : 0 }}" x-bind:disabled="type === 'interview'">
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
