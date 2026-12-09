@php
    $selectLabels = 'data-ui-empty-label="'.e(__('lf.LF_assessment_category_no_options')).'" data-ui-clear-label="'.e(__('lf.LF_assessment_category_clear_selection')).'"';
    $editing = $slot !== null;
    $start = $editing ? \Illuminate\Support\Carbon::parse($slot->starts_at) : null;
    $placeType = $slot->place_type ?? 'center';
    $interviews = \App\Services\Assessment\AssessmentInterviewService::class;
@endphp
{{-- Ca hỏi thi (ADR-0038 D2): one ca, or the ca of a day from one hour to another, each the length of the interview.
     A ca with students booked keeps its time; its examiner, place, link and note still change. --}}
<form class="ui-modal__form" method="POST" novalidate data-modal-columns="2" x-data="{ place: @js($placeType) }"
      action="{{ $editing ? route($routePrefix.'.interview-slots.update', [$quizId, $slot->id]) : route($routePrefix.'.interview-slots.store', $quizId) }}">
    @csrf
    @if ($editing)
        @method('PUT')
    @endif
    <header class="ui-modal__header">
        <div>
            <h3 id="assessment-interview-slot-dialog-title">{{ $editing ? __('lf.LF_assessment_interview_slot_edit') : __('lf.LF_assessment_interview_slot_create') }}</h3>
        </div>
        <button class="ui-modal__close cursor-interaction" type="button" data-ui-dialog-form-cancel
                aria-label="{{ __('lf.LF_common_button_close') }}">×</button>
    </header>
    <div class="ui-modal__body">
        <div class="ui-modal__grid">
            {{-- The popup's note on a light card at the top of the body, as the other forms say their notes (rà Kiểm tra 2026-12-09). --}}
            <div class="ui-note-card ui-field--full">
                <p class="ui-note-card__text">{{ $editing ? ($booked > 0 ? trans_choice('lf.LF_assessment_interview_slot_edit_booked', $booked, ['count' => $booked]) : __('lf.LF_assessment_interview_slot_edit_help')) : __('lf.LF_assessment_interview_slot_create_help') }}</p>
            </div>
            <div class="ui-field" data-ui-error-for="date">
                <label class="ui-field__label" for="assessment-interview-slot-date"><span class="ui-field__required" aria-hidden="true">*</span>{{ __('lf.LF_assessment_interview_slot_date') }}</label>
                @if ($editing && $booked > 0)
                    <input id="assessment-interview-slot-date" type="text" value="{{ $start->format('d/m/Y') }}" readonly>
                    <input type="hidden" name="date" value="{{ $start->format('Y-m-d') }}">
                @else
                    <x-ui-date-input id="assessment-interview-slot-date" name="date" :value="$start?->format('Y-m-d')" :min="now()->format('Y-m-d')" />
                @endif
            </div>
            <div class="ui-field" data-ui-error-for="length">
                <label class="ui-field__label" for="assessment-interview-slot-length"><span class="ui-field__required" aria-hidden="true">*</span>{{ __('lf.LF_assessment_interview_slot_length') }}</label>
                <input id="assessment-interview-slot-length" type="number" name="length" min="5" max="{{ \App\Services\Assessment\AssessmentCompositeService::MAX_INTERVIEW_MINUTES }}"
                       step="1" inputmode="numeric" required value="{{ $length }}" @readonly($editing && $booked > 0)>
            </div>
            <div class="ui-field" data-ui-error-for="from">
                <label class="ui-field__label" for="assessment-interview-slot-from"><span class="ui-field__required" aria-hidden="true">*</span>{{ $editing ? __('lf.LF_assessment_interview_slot_start') : __('lf.LF_assessment_interview_slot_from') }}</label>
                <input id="assessment-interview-slot-from" type="time" name="from" required value="{{ $start?->format('H:i') }}" @readonly($editing && $booked > 0)>
            </div>
            @unless ($editing)
                <div class="ui-field" data-ui-error-for="to">
                    <label class="ui-field__label ui-field__label--tip" for="assessment-interview-slot-to"><span>{{ __('lf.LF_assessment_interview_slot_to') }}</span>
                        <x-info-tip :text="__('lf.LF_assessment_interview_slot_to_help', ['max' => $interviews::MAX_BATCH])" /></label>
                    <input id="assessment-interview-slot-to" type="time" name="to">
                </div>
            @endunless
            <div class="ui-field" data-ui-error-for="examiner_id">
                <label class="ui-field__label" for="assessment-interview-slot-examiner"><span class="ui-field__required" aria-hidden="true">*</span>{{ __('lf.LF_assessment_interview_examiner') }}</label>
                <select id="assessment-interview-slot-examiner" name="examiner_id" data-ui-kit-select required {!! $selectLabels !!}>
                    <option value="">{{ __('lf.LF_assessment_interview_choose_examiner') }}</option>
                    @foreach ($examiners as $examiner)
                        <option value="{{ $examiner->id }}" @selected((int) ($slot->examiner_id ?? auth()->id()) === (int) $examiner->id)>{{ $examiner->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="ui-field" data-ui-error-for="capacity">
                <label class="ui-field__label ui-field__label--tip" for="assessment-interview-slot-capacity"><span><span class="ui-field__required" aria-hidden="true">*</span>{{ __('lf.LF_assessment_interview_slot_capacity') }}</span>
                    <x-info-tip :text="__('lf.LF_assessment_interview_slot_capacity_help', ['max' => $interviews::MAX_CAPACITY])" /></label>
                <input id="assessment-interview-slot-capacity" type="number" name="capacity" min="{{ max(1, $booked) }}" max="{{ $interviews::MAX_CAPACITY }}"
                       step="1" inputmode="numeric" required value="{{ $slot->capacity ?? 1 }}">
            </div>
            <fieldset class="ui-field ui-field--full" data-ui-error-for="place_type">
                <legend class="ui-field__label"><span class="ui-field__required" aria-hidden="true">*</span>{{ __('lf.LF_assessment_interview_place') }}</legend>
                <div class="ui-radio-group__options">
                    <label class="ui-check"><input type="radio" name="place_type" value="center" x-model="place"> {{ __('lf.LF_assessment_interview_place_center') }}</label>
                    <label class="ui-check"><input type="radio" name="place_type" value="online" x-model="place"> {{ __('lf.LF_assessment_interview_place_online') }}</label>
                </div>
            </fieldset>
            <div class="ui-field ui-field--full" data-ui-error-for="place" x-show="place === 'center'" @if ($placeType !== 'center') x-cloak @endif>
                <label class="ui-field__label" for="assessment-interview-slot-place"><span class="ui-field__required" aria-hidden="true">*</span>{{ __('lf.LF_assessment_interview_slot_place') }}</label>
                <input id="assessment-interview-slot-place" type="text" name="place" maxlength="255" value="{{ $slot->place ?? '' }}"
                       placeholder="{{ __('lf.LF_assessment_interview_slot_place_placeholder') }}" x-bind:disabled="place !== 'center'">
            </div>
            <div class="ui-field ui-field--full" data-ui-error-for="meeting_url" x-show="place === 'online'" @if ($placeType !== 'online') x-cloak @endif>
                <label class="ui-field__label ui-field__label--tip" for="assessment-interview-slot-url"><span><span class="ui-field__required" aria-hidden="true">*</span>{{ __('lf.LF_assessment_interview_slot_url') }}</span>
                    <x-info-tip :text="__('lf.LF_assessment_interview_slot_url_help', ['minutes' => $interviews::LINK_BEFORE_MINUTES])" /></label>
                <input id="assessment-interview-slot-url" type="url" name="meeting_url" maxlength="500" value="{{ $slot->meeting_url ?? '' }}"
                       placeholder="https://" x-bind:disabled="place !== 'online'">
            </div>
            <div class="ui-field ui-field--full" data-ui-error-for="note">
                <label class="ui-field__label" for="assessment-interview-slot-note">{{ __('lf.LF_assessment_interview_slot_note') }}</label>
                <textarea id="assessment-interview-slot-note" name="note" rows="2" maxlength="500"
                          placeholder="{{ __('lf.LF_assessment_interview_slot_note_placeholder') }}">{{ $slot->note ?? '' }}</textarea>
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
