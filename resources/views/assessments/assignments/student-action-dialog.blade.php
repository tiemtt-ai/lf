@php
    $selectLabels = 'data-ui-empty-label="'.e(__('lf.LF_assessment_category_no_options')).'" data-ui-clear-label="'.e(__('lf.LF_assessment_category_clear_selection')).'"';
    $extend = $action === 'extend';
    $title = __($extend ? 'lf.LF_assessment_assignment_extend' : 'lf.LF_assessment_assignment_retake');
@endphp
{{-- Cộng giờ / Cho làm lại for one student of a Lượt giao (ADR-0036 Amendment 1.15, D4.16). --}}
<form class="ui-modal__form" method="POST" novalidate data-modal-columns="2"
      action="{{ route($routePrefix.($extend ? '.extend.store' : '.retake.store'), [$assignment->id, $student->student_id]) }}">
    @csrf
    <header class="ui-modal__header">
        <div>
            <h3 id="assessment-assignment-student-action-title">{{ $title }}</h3>
        </div>
        <button class="ui-modal__close cursor-interaction" type="button" data-ui-dialog-form-cancel
                aria-label="{{ __('lf.LF_common_button_close') }}">×</button>
    </header>
    <div class="ui-modal__body">
        <div class="ui-modal__grid">
            {{-- The popup's note on a light card at the top of the body, as the other forms say their notes (rà Kiểm tra 2026-12-09). --}}
            <div class="ui-note-card ui-field--full">
                <p class="ui-note-card__text">{{ $extend
                    ? __('lf.LF_assessment_assignment_extend_help', ['name' => $student->name, 'time' => \Illuminate\Support\Carbon::parse($student->last->deadline_at)->format('d/m/Y H:i')])
                    : __('lf.LF_assessment_assignment_retake_help', ['name' => $student->name]) }}</p>
            </div>
            @if ($extend)
                <div class="ui-field ui-field--full" data-ui-error-for="minutes">
                    <label class="ui-field__label" for="assessment-assignment-extend-minutes">
                        <span class="ui-field__required" aria-hidden="true">*</span>{{ __('lf.LF_assessment_assignment_extend_minutes') }}
                    </label>
                    <select id="assessment-assignment-extend-minutes" name="minutes" data-ui-kit-select required {!! $selectLabels !!}>
                        @foreach ($minutes as $value)
                            <option value="{{ $value }}" @selected($value === 10)>{{ __('lf.LF_assessment_assignment_extend_minutes_option', ['count' => $value]) }}</option>
                        @endforeach
                    </select>
                </div>
            @elseif ($until)
                <div class="ui-field ui-field--full" data-ui-error-for="until">
                    <label class="ui-field__label ui-field__label--tip" for="assessment-assignment-retake-until">
                        <span><span class="ui-field__required" aria-hidden="true">*</span>{{ __('lf.LF_assessment_assignment_retake_until') }}</span>
                        <x-info-tip :text="__('lf.LF_assessment_assignment_retake_until_help')" />
                    </label>
                    <x-ui-date-input time id="assessment-assignment-retake-until" name="until" :value="$until->format('Y-m-d\TH:i')" :min="$untilMin?->format('Y-m-d\TH:i')" />
                </div>
            @endif
        </div>
    </div>
    <footer class="ui-modal__footer">
        <span class="ui-caption ui-field__error" role="alert" data-ui-dialog-form-feedback></span>
        <button type="button" class="ui-button cursor-interaction" data-ui-dialog-form-cancel>{{ __('lf.LF_common_button_cancel') }}</button>
        <button type="submit" class="ui-button ui-button--primary cursor-interaction" data-ui-dialog-form-submit>
            <x-backend-icon name="check" class="ui-icon" />
            {{ $title }}
        </button>
    </footer>
</form>
