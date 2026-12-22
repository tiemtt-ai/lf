@php
    $selectLabels = 'data-ui-empty-label="'.e(__('lf.LF_assessment_category_no_options')).'" data-ui-clear-label="'.e(__('lf.LF_assessment_category_clear_selection')).'"';
    $editing = $assignment !== null;
    $local = fn (?string $value) => $value ? \Illuminate\Support\Carbon::parse($value)->format('Y-m-d\TH:i') : null;
    // The mode of the quiz version decides the times (ADR-0036 D4.2, D4.3): a deadline for Bài tập (it may lock), a closing
    // time for Đề thi, none for Luyện tập.
    $types = $editing ? [(string) $assignment->quiz_id => $assignment->assessment_type] : $quizzes->mapWithKeys(fn ($quiz) => [(string) $quiz->id => $quiz->assessment_type])->all();
    $quizValue = $editing ? (string) $assignment->quiz_id : ($quizId ? (string) $quizId : '');
    // What the đề sets for each attempt, shown under the Đề field (rà UI 2026-12-03): the closing time is planned around
    // its duration. An exam open for registration cannot be given (D4.10); the form says so as soon as it is picked.
    $summary = fn (object $quiz): string => collect([
        ($quiz->quiz_kind ?? 'single') === 'composite' ? __('lf.LF_assessment_composite') : __('lf.LF_assessment_quiz_type_'.$quiz->assessment_type),
        ($quiz->quiz_kind ?? 'single') === 'composite' ? null : ($quiz->duration_minutes ? __('lf.LF_assessment_quiz_minutes', ['count' => $quiz->duration_minutes]) : __('lf.LF_assessment_assignment_quiz_no_time')),
        $quiz->max_attempts === null ? __('lf.LF_assessment_quiz_attempts_unlimited') : trans_choice('lf.LF_assessment_quiz_attempts_count', (int) $quiz->max_attempts, ['count' => $quiz->max_attempts]),
        __('lf.LF_assessment_quiz_result_'.$quiz->show_result_mode),
    ])->filter()->implode(' · ');
    $summaries = $editing ? [] : $quizzes->mapWithKeys(fn ($quiz) => [(string) $quiz->id => $summary($quiz)])->all();
    $openQuizzes = $editing ? [] : $quizzes->filter(fn ($quiz) => $quiz->assessment_type === 'exam' && $quiz->registration_open)
        ->map(fn ($quiz) => (string) $quiz->id)->values()->all();
    // A teacher cannot close registration of an admin's đề chung: the warning sends them to an admin (D4.13).
    $openShared = $editing ? [] : $quizzes->filter(fn ($quiz) => in_array((string) $quiz->id, $openQuizzes, true) && ($quiz->shared ?? false))
        ->map(fn ($quiz) => (string) $quiz->id)->values()->all();
@endphp
{{-- Giao bài (ADR-0036 D4): a quiz to a class or picked students, with its times. Editing changes only the times and note. --}}
<form class="ui-modal__form" method="POST" novalidate data-modal-columns="2"
      action="{{ $editing ? route($routePrefix.'.update', $assignment->id) : route($routePrefix.'.store') }}"
      x-data="{
          quiz: @js($quizValue),
          types: @js($types),
          target: 'cohort',
          repeat: false,
          lock: @js($editing ? (bool) $assignment->lock_after_due : false),
          summaries: @js($summaries),
          openQuizzes: @js($openQuizzes),
          openShared: @js($openShared),
          hasDue: @js($editing && $assignment->due_at !== null),
          q: '',
          chosen: 0,
          get type() { return this.types[this.quiz] ?? null },
          // Khoá khi hết hạn needs a due time (D4.2): the switch waits for one and lets go when it is cleared.
          sync() {
              const value = (name) => this.$root.querySelector('[name=' + name + ']')?.value ?? '';
              this.hasDue = this.repeat ? value('due_days') !== '' || value('due_hours') !== '' : value('due_at') !== '';
              if (! this.hasDue) this.lock = false;
          },
          show(text) { return this.q.trim() === '' || text.includes(this.q.trim().toLowerCase()); },
      }"
      x-on:change="chosen = $el.querySelectorAll('input[name=&quot;student_ids[]&quot;]:checked').length; sync()" x-on:input="sync()">
    @csrf
    @if ($editing)
        @method('PUT')
    @endif
    <header class="ui-modal__header">
        <div>
            <h3 id="assessment-assignment-dialog-title">{{ $editing ? __('lf.LF_assessment_assignment_edit') : __('lf.LF_assessment_assignment_create') }}</h3>
        </div>
        <button class="ui-modal__close cursor-interaction" type="button" data-ui-dialog-form-cancel
                aria-label="{{ __('lf.LF_common_button_close') }}">×</button>
    </header>
    <div class="ui-modal__body">
        <div class="ui-modal__grid">
            {{-- The popup's note on a light card at the top of the body, as the quiz form says its notes (rà Kiểm tra 2026-12-09). --}}
            <div class="ui-note-card ui-field--full">
                <p class="ui-note-card__text">{{ $editing ? __('lf.LF_assessment_assignment_edit_help') : __('lf.LF_assessment_assignment_create_help') }}</p>
            </div>
            @unless ($editing)
                <div class="ui-field ui-field--full" data-ui-error-for="quiz_id">
                    <label class="ui-field__label" for="assessment-assignment-quiz"><span class="ui-field__required" aria-hidden="true">*</span>{{ __('lf.LF_assessment_registration_quiz') }}</label>
                    <select id="assessment-assignment-quiz" name="quiz_id" data-ui-kit-select required {!! $selectLabels !!}
                            @change="quiz = $event.target.value; if (type !== 'exercise') lock = false">
                        <option value="">{{ __('lf.LF_assessment_registration_choose_quiz') }}</option>
                        @foreach ($quizzes as $quiz)
                            <option value="{{ $quiz->id }}" @selected($quizValue === (string) $quiz->id)>{{ $quiz->title }} · {{ __('lf.LF_assessment_quiz_type_'.$quiz->assessment_type) }}@if ($quiz->shared ?? false) · {{ __('lf.LF_assessment_quiz_shared') }}@endif @if (in_array((string) $quiz->id, $openQuizzes, true)) · {{ __('lf.LF_assessment_quiz_registration_open') }}@endif</option>
                        @endforeach
                    </select>
                    @if ($quizzes->isEmpty())
                        <p class="ui-caption">{{ __('lf.LF_assessment_registration_no_quizzes') }}</p>
                    @endif
                    <p class="ui-caption" x-show="summaries[quiz] && ! openQuizzes.includes(quiz)" x-text="summaries[quiz] ?? ''" @if (! isset($summaries[$quizValue]) || in_array($quizValue, $openQuizzes, true)) x-cloak @endif>{{ $summaries[$quizValue] ?? '' }}</p>
                    <p class="ui-caption ui-caption--warning" x-show="openQuizzes.includes(quiz) && ! openShared.includes(quiz)" @unless (in_array($quizValue, $openQuizzes, true) && ! in_array($quizValue, $openShared, true)) x-cloak @endunless>{{ __('lf.LF_assessment_assignment_quiz_open_warning') }}</p>
                    <p class="ui-caption ui-caption--warning" x-show="openShared.includes(quiz)" @unless (in_array($quizValue, $openShared, true)) x-cloak @endunless>{{ __('lf.LF_assessment_assignment_quiz_open_warning_shared') }}</p>
                </div>

                <fieldset class="ui-field ui-field--full" data-ui-error-for="target_type">
                    {{-- Both choices in the tip, names bold (rà Kiểm tra 2026-12-09); who in the class gets it is said here, not on Lớp. --}}
                    @php
                        $targetHelp = '• '.__('lf.LF_assessment_assignment_target_cohort')."\t".__('lf.LF_assessment_assignment_cohort_help')
                            ."\n• ".__('lf.LF_assessment_assignment_target_pick')."\t".__('lf.LF_assessment_assignment_target_pick_help');
                    @endphp
                    <legend class="ui-field__label ui-field__label--tip"><span><span class="ui-field__required" aria-hidden="true">*</span>{{ __('lf.LF_assessment_assignment_target') }}</span>
                        <x-info-tip class="lf-info-tip--wide" :text="$targetHelp" /></legend>
                    <div class="ui-radio-group__options">
                        <label class="ui-check"><input type="radio" name="target_type" value="cohort" x-model="target"> {{ __('lf.LF_assessment_assignment_target_cohort') }}</label>
                        <label class="ui-check"><input type="radio" name="target_type" value="students" x-model="target" @change="repeat = false"> {{ __('lf.LF_assessment_assignment_target_pick') }}</label>
                    </div>
                </fieldset>

                <div class="ui-field ui-field--full" data-ui-error-for="cohort_id" x-show="target === 'cohort'">
                    <label class="ui-field__label" for="assessment-assignment-cohort"><span class="ui-field__required" aria-hidden="true">*</span>{{ __('lf.LF_assessment_assignment_cohort') }}</label>
                    <select id="assessment-assignment-cohort" name="cohort_id" data-ui-kit-select {!! $selectLabels !!} :disabled="target !== 'cohort'">
                        <option value="">{{ __('lf.LF_assessment_assignment_choose_cohort') }}</option>
                        @foreach ($cohorts as $cohort)
                            <option value="{{ $cohort->id }}">{{ $cohort->name }}@if (filled($cohort->code)) · {{ $cohort->code }}@endif</option>
                        @endforeach
                    </select>
                    @if ($cohorts->isEmpty())
                        <p class="ui-caption">{{ __('lf.LF_assessment_assignment_no_cohorts') }}</p>
                    @endif
                </div>

                {{-- Lặp lại hằng tuần (ADR-0036 Amendment 1.4, D4.7): a class only; each date is given at its opening time. --}}
                <div class="ui-field ui-field--full" x-show="target === 'cohort'">
                    <label class="ui-switch-row" for="assessment-assignment-repeat">
                        <span class="ui-switch-row__text">
                            <b>{{ __('lf.LF_assessment_series_repeat') }}</b>
                            <small>{{ __('lf.LF_assessment_series_repeat_help') }}</small>
                        </span>
                        <span class="ui-switch">
                            <input type="hidden" name="repeat" value="0">
                            <input id="assessment-assignment-repeat" type="checkbox" role="switch" name="repeat" value="1" x-model="repeat" :disabled="target !== 'cohort'">
                            <span></span>
                        </span>
                    </label>
                </div>

                <fieldset class="ui-field ui-field--full" data-ui-error-for="weekdays" x-show="repeat" x-cloak>
                    <legend class="ui-field__label"><span class="ui-field__required" aria-hidden="true">*</span>{{ __('lf.LF_assessment_series_weekdays') }}</legend>
                    <div class="ui-chip-list">
                        @foreach (range(1, 7) as $day)
                            <label class="ui-chip"><input type="checkbox" name="weekdays[]" value="{{ $day }}" :disabled="!repeat"> {{ __('lf.LF_course_cohort_schedule_weekday_'.$day) }}</label>
                        @endforeach
                    </div>
                </fieldset>
                <div class="ui-field" data-ui-error-for="open_time" x-show="repeat" x-cloak>
                    <label class="ui-field__label" for="assessment-assignment-open-time"><span class="ui-field__required" aria-hidden="true">*</span>{{ __('lf.LF_assessment_series_open_time') }}</label>
                    <input id="assessment-assignment-open-time" type="time" name="open_time" :disabled="!repeat">
                </div>
                <div class="ui-field" data-ui-error-for="due_days" x-show="repeat && type !== 'practice'" x-cloak>
                    <span class="ui-field__label ui-field__label--tip" id="assessment-assignment-due-after"><span class="ui-field__required" aria-hidden="true" x-show="type === 'exam'" x-cloak>*</span><span
                          x-text="type === 'exam' ? @js(__('lf.LF_assessment_series_closes_after')) : @js(__('lf.LF_assessment_series_due_after_label'))">{{ __('lf.LF_assessment_series_due_after_label') }}</span>
                        <x-info-tip :text="__(($types[$quizValue] ?? null) === 'exam' ? 'lf.LF_assessment_assignment_closes_at_help' : 'lf.LF_assessment_series_due_help')"
                                    :expr="'type === \'exam\' ? '.\Illuminate\Support\Js::from(__('lf.LF_assessment_assignment_closes_at_help')).' : '.\Illuminate\Support\Js::from(__('lf.LF_assessment_series_due_help'))" /></span>
                    {{-- Each box carries its unit (rà UI 2026-12-03). --}}
                    <div class="ui-asm-due-after" role="group" aria-labelledby="assessment-assignment-due-after">
                        <span class="ui-asm-due-after__part">
                            <input type="number" name="due_days" min="0" max="30" inputmode="numeric" aria-label="{{ __('lf.LF_assessment_series_due_days') }}"
                                   :disabled="!repeat || type === 'practice'">
                            <span aria-hidden="true">{{ __('lf.LF_assessment_series_unit_days') }}</span>
                        </span>
                        <span class="ui-asm-due-after__part">
                            <input type="number" name="due_hours" min="0" max="23" inputmode="numeric" aria-label="{{ __('lf.LF_assessment_series_due_hours') }}"
                                   :disabled="!repeat || type === 'practice'">
                            <span aria-hidden="true">{{ __('lf.LF_assessment_series_unit_hours') }}</span>
                        </span>
                    </div>
                </div>
                <div class="ui-field" data-ui-error-for="starts_on" x-show="repeat" x-cloak>
                    <label class="ui-field__label" for="assessment-assignment-starts-on"><span class="ui-field__required" aria-hidden="true">*</span>{{ __('lf.LF_assessment_series_starts_on') }}</label>
                    <x-ui-date-input id="assessment-assignment-starts-on" name="starts_on" x-bind:disabled="!repeat" />
                </div>
                <div class="ui-field" data-ui-error-for="ends_on" x-show="repeat" x-cloak>
                    <label class="ui-field__label ui-field__label--tip" for="assessment-assignment-ends-on"><span><span class="ui-field__required" aria-hidden="true">*</span>{{ __('lf.LF_assessment_series_ends_on') }}</span>
                        <x-info-tip :text="__('lf.LF_assessment_series_ends_on_help')" /></label>
                    <x-ui-date-input id="assessment-assignment-ends-on" name="ends_on" x-bind:disabled="!repeat" />
                </div>

                <div class="ui-field ui-field--full" data-ui-error-for="student_ids" x-show="target === 'students'" x-cloak>
                    <span class="ui-field__label" id="assessment-assignment-students">
                        <span class="ui-field__required" aria-hidden="true">*</span>{{ __('lf.LF_assessment_registration_students') }}
                        <span class="ui-caption" x-show="chosen > 0" x-text="@js(__('lf.LF_assessment_registration_chosen')).replace(':count', chosen)"></span>
                    </span>
                    <input type="search" x-model="q" aria-label="{{ __('lf.LF_common_button_search') }}" placeholder="{{ __('lf.LF_assessment_registration_student_search') }}">
                    <div class="ui-pick-list" role="group" aria-labelledby="assessment-assignment-students">
                        @forelse ($students as $student)
                            <label class="ui-pick-row cursor-interaction" data-search="{{ mb_strtolower($student->name.' '.$student->email) }}" x-show="show($el.dataset.search)">
                                <input type="checkbox" class="ui-bulk-box" name="student_ids[]" value="{{ $student->id }}" :disabled="target !== 'students'">
                                <span>
                                    <span>{{ $student->name }}</span>
                                    <span class="ui-caption">{{ $student->email }}</span>
                                </span>
                                <span></span>
                            </label>
                        @empty
                            <p class="ui-caption ui-pick-empty">{{ __('lf.LF_assessment_registration_no_students') }}</p>
                        @endforelse
                    </div>
                </div>
            @else
                <div class="ui-field ui-field--full">
                    <span class="ui-field__label">{{ __('lf.LF_assessment_registration_quiz') }}</span>
                    <p>{{ $assignment->quiz_title }} · {{ __('lf.LF_assessment_assignment_version', ['number' => $assignment->version_no]) }}</p>
                    <p class="ui-caption">{{ $summary($assignment) }}</p>
                </div>
            @endunless

            <div class="ui-field" data-ui-error-for="opens_at" x-show="!repeat">
                <label class="ui-field__label ui-field__label--tip" for="assessment-assignment-opens-at"><span>@if ($editing)<span class="ui-field__required" aria-hidden="true">*</span>@endif{{ __('lf.LF_assessment_assignment_opens_at') }}</span>
                    @unless ($editing)<x-info-tip :text="__('lf.LF_assessment_assignment_opens_at_help')" />@endunless</label>
                <x-ui-date-input time id="assessment-assignment-opens-at" name="opens_at" :value="$editing ? $local($assignment->opens_at) : null" x-bind:disabled="repeat" />
            </div>
            <div class="ui-field" data-ui-error-for="due_at" x-show="!repeat && type !== 'practice'">
                <label class="ui-field__label ui-field__label--tip" for="assessment-assignment-due-at"><span><span class="ui-field__required" aria-hidden="true" x-show="type === 'exam'" @if (($types[$quizValue] ?? null) !== 'exam') x-cloak @endif>*</span><span
                       x-text="type === 'exam' ? @js(__('lf.LF_assessment_assignment_closes_at')) : @js(__('lf.LF_assessment_assignment_due_at'))">{{ __(($types[$quizValue] ?? null) === 'exam' ? 'lf.LF_assessment_assignment_closes_at' : 'lf.LF_assessment_assignment_due_at') }}</span></span>
                    <x-info-tip :text="__(($types[$quizValue] ?? null) === 'exam' ? 'lf.LF_assessment_assignment_closes_at_help' : 'lf.LF_assessment_assignment_due_at_help')"
                                :expr="'type === \'exam\' ? '.\Illuminate\Support\Js::from(__('lf.LF_assessment_assignment_closes_at_help')).' : '.\Illuminate\Support\Js::from(__('lf.LF_assessment_assignment_due_at_help'))" /></label>
                <x-ui-date-input time id="assessment-assignment-due-at" name="due_at" :value="$editing ? $local($assignment->due_at) : null"
                                 x-bind:disabled="repeat || type === 'practice'" />
            </div>

            <div class="ui-field ui-field--full" x-show="type === 'exercise'" x-cloak>
                <label class="ui-switch-row" for="assessment-assignment-lock">
                    <span class="ui-switch-row__text">
                        <b>{{ __('lf.LF_assessment_assignment_lock') }}</b>
                        <small>{{ __('lf.LF_assessment_assignment_lock_help') }}</small>
                        <small class="ui-caption--warning" x-show="! hasDue" @if ($editing && $assignment->due_at !== null) x-cloak @endif>{{ __('lf.LF_assessment_assignment_lock_needs_due') }}</small>
                    </span>
                    <span class="ui-switch">
                        <input type="hidden" name="lock_after_due" value="0">
                        <input id="assessment-assignment-lock" type="checkbox" role="switch" name="lock_after_due" value="1" x-model="lock" :disabled="type !== 'exercise' || ! hasDue">
                        <span></span>
                    </span>
                </label>
            </div>

            <div class="ui-field ui-field--full" data-ui-error-for="note">
                <label class="ui-field__label" for="assessment-assignment-note">{{ __('lf.LF_assessment_registration_note') }}</label>
                <input id="assessment-assignment-note" type="text" name="note" maxlength="500" value="{{ $editing ? $assignment->note : '' }}"
                       placeholder="{{ __('lf.LF_assessment_registration_note_placeholder') }}">
            </div>
        </div>
    </div>
    <footer class="ui-modal__footer">
        <span class="ui-caption ui-field__error" role="alert" data-ui-dialog-form-feedback></span>
        <button type="button" class="ui-button cursor-interaction" data-ui-dialog-form-cancel>{{ __('lf.LF_common_button_cancel') }}</button>
        <button type="submit" class="ui-button ui-button--primary cursor-interaction" data-ui-dialog-form-submit>
            <x-backend-icon name="check" class="ui-icon" />
            {{ $editing ? __('lf.LF_common_button_confirm') : __('lf.LF_assessment_assignment_submit') }}
        </button>
    </footer>
</form>
