@php
    $isEdit = $quiz !== null;
    $selectLabels = 'data-ui-empty-label="'.e(__('lf.LF_assessment_category_no_options')).'" data-ui-clear-label="'.e(__('lf.LF_assessment_category_clear_selection')).'"';
    $passScore = $quiz?->pass_score_percentage !== null ? rtrim(rtrim((string) $quiz->pass_score_percentage, '0'), '.') : '';
    // Bài thi tổ hợp (ADR-0036 D5): always an exam, timed by its stages; no type, time or listening here.
    $composite = ($quiz?->quiz_kind ?? ($kind ?? 'single')) === 'composite';
    $mode = $composite ? 'exam' : ($quiz?->assessment_type ?? ($template['assessment_type'] ?? 'exercise'));
    $defaults = \App\Services\Assessment\AssessmentQuizService::MODE_DEFAULTS;
    // A new quiz opens with its mode's (or its template's) settings; an edited one with its own.
    // Số lần nghe is a tool of the frameworks with listening (ADR-0036 D6): elsewhere the field is off unless a limit is set.
    $listenTool = \App\Services\Assessment\Frameworks::hasTool($framework, 'listen_limit') || $quiz?->listen_limit !== null;
    // Chỉ ghi âm một lần (ADR-0036 D10.8) goes with the recording tool the same way.
    $recordTool = \App\Services\Assessment\Frameworks::hasTool($framework, 'recording') || (bool) $quiz?->record_once;
    $values = $quiz !== null
        ? ['duration_minutes' => $quiz->duration_minutes, 'max_attempts' => $quiz->max_attempts, 'show_result_mode' => $quiz->show_result_mode, 'listen_limit' => $quiz->listen_limit,
            'shuffle_questions' => (bool) $quiz->shuffle_questions, 'shuffle_options' => (bool) $quiz->shuffle_options,
            'record_once' => (bool) $quiz->record_once]
        : array_merge($defaults[$mode], array_intersect_key($template ?? [], $defaults[$mode]));
@endphp
<form class="ui-modal__form" method="POST" novalidate data-modal-columns="3"
      x-data="{ mode: @js($mode), defaults: @js($defaults),
                apply(mode) {
                    this.mode = mode;
                    const values = this.defaults[mode];
                    for (const [name, value] of Object.entries(values)) {
                        const field = this.$root.querySelector('[name=' + name + ']');
                        if (!field) continue;
                        if (field.type === 'checkbox') field.checked = !! value;
                        else field.value = value ?? '';
                        field.dispatchEvent(new Event('change', { bubbles: true }));
                    }
                } }"
      action="{{ $isEdit ? route($routePrefix.'.update', $quiz->id) : route($routePrefix.'.store') }}">
    @csrf
    @if ($isEdit)
        @method('PUT')
    @endif
    @if ($composite)
        <input type="hidden" name="assessment_type" value="exam">
        @unless ($isEdit)
            <input type="hidden" name="quiz_kind" value="composite">
        @endunless
    @endif
    @if (! empty($template['key']))
        <input type="hidden" name="template" value="{{ $template['key'] }}">
    @endif
    <header class="ui-modal__header">
        <div>
            <h3 id="assessment-quiz-dialog-title">{{ $isEdit ? __($composite ? 'lf.LF_assessment_composite_edit' : 'lf.LF_assessment_quiz_edit') : __($composite ? 'lf.LF_assessment_composite_create' : 'lf.LF_assessment_quiz_create') }}</h3>
            @if ($composite && ! $isEdit)
                <p class="ui-caption">{{ __('lf.LF_assessment_composite_create_help') }}</p>
            @endif
            @if ($isEdit && $quiz->status !== 'draft')
                <p class="ui-caption">{{ __('lf.LF_assessment_quiz_edit_published_note') }}</p>
            @endif
            @if (! empty($template['key']))
                {{-- Mẫu đề (ADR-0036 D11): its sections and quotas are made with the quiz; "Đổi mẫu" goes back to the list. --}}
                <p class="ui-caption">
                    {{ __('lf.LF_assessment_quiz_template_chosen', ['template' => __('lf.LF_assessment_quiz_template_'.$template['key']), 'count' => count($template['sections'])]) }}
                    · <button type="button" class="ui-link-button cursor-interaction" data-ui-dialog-form-open
                              data-url="{{ route($routePrefix.'.create') }}">{{ __('lf.LF_assessment_quiz_template_change') }}</button>
                </p>
            @endif
        </div>
        <button class="ui-modal__close cursor-interaction" type="button" data-ui-dialog-form-cancel
                aria-label="{{ __('lf.LF_common_button_close') }}">×</button>
    </header>
    <div class="ui-modal__body">
        <div class="ui-modal__grid">
            <div class="ui-field ui-field--full">
                <label class="ui-field__label" for="assessment-quiz-form-title"><span class="ui-field__required" aria-hidden="true">*</span>{{ __('lf.LF_assessment_quiz_title') }}</label>
                <input id="assessment-quiz-form-title" type="text" name="title" value="{{ $quiz?->title ?? ($template['title'] ?? '') }}" required maxlength="255"
                       placeholder="{{ __('lf.LF_assessment_quiz_title_placeholder') }}">
            </div>
            @unless ($composite)
            <div class="ui-field">
                <label class="ui-field__label" for="assessment-quiz-form-type"><span class="ui-field__required" aria-hidden="true">*</span>{{ __('lf.LF_assessment_quiz_type') }}</label>
                <select id="assessment-quiz-form-type" name="assessment_type" data-ui-kit-select required {!! $selectLabels !!}
                        x-on:change="if ($event.target.value !== mode) apply($event.target.value)">
                    @foreach (\App\Services\Assessment\AssessmentQuizService::TYPES as $type)
                        <option value="{{ $type }}" @selected($mode === $type)>{{ __('lf.LF_assessment_quiz_type_'.$type) }}</option>
                    @endforeach
                </select>
                @foreach (\App\Services\Assessment\AssessmentQuizService::TYPES as $type)
                    <p class="ui-caption" x-show="mode === @js($type)" @if ($mode !== $type) x-cloak @endif>{{ __('lf.LF_assessment_quiz_type_help_'.$type) }}</p>
                @endforeach
            </div>
            @endunless
            <div class="ui-field">
                <label class="ui-field__label" for="assessment-quiz-form-category">{{ __('lf.LF_assessment_question_category') }}</label>
                <select id="assessment-quiz-form-category" name="category_id" data-ui-kit-select {!! $selectLabels !!}>
                    <option value="">{{ __('lf.LF_assessment_question_no_category') }}</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category->id }}" @selected((string) $quiz?->category_id === (string) $category->id)>{{ $category->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="ui-field">
                <label class="ui-field__label" for="assessment-quiz-form-result"><span class="ui-field__required" aria-hidden="true">*</span>{{ __('lf.LF_assessment_quiz_show_result') }}</label>
                <select id="assessment-quiz-form-result" name="show_result_mode" data-ui-kit-select required {!! $selectLabels !!}>
                    @foreach (\App\Services\Assessment\AssessmentQuizService::RESULT_MODES as $resultMode)
                        <option value="{{ $resultMode }}" @selected($values['show_result_mode'] === $resultMode)>{{ __('lf.LF_assessment_quiz_result_'.$resultMode) }}</option>
                    @endforeach
                </select>
            </div>
            @unless ($composite)
            <div class="ui-field">
                <label class="ui-field__label" for="assessment-quiz-form-duration"><span class="ui-field__required" aria-hidden="true" x-show="mode === 'exam'" @if ($mode !== 'exam') x-cloak @endif>*</span>{{ __('lf.LF_assessment_quiz_duration') }}</label>
                <input id="assessment-quiz-form-duration" type="number" name="duration_minutes" min="1" max="1440" step="1" inputmode="numeric"
                       value="{{ $values['duration_minutes'] }}" placeholder="{{ __('lf.LF_assessment_quiz_no_time_limit') }}" x-bind:required="mode === 'exam'">
                <p class="ui-caption" x-text="mode === 'exam' ? @js(__('lf.LF_assessment_quiz_duration_help_exam')) : @js(__('lf.LF_assessment_quiz_duration_help'))">{{ __($mode === 'exam' ? 'lf.LF_assessment_quiz_duration_help_exam' : 'lf.LF_assessment_quiz_duration_help') }}</p>
            </div>
            @endunless
            <div class="ui-field">
                <label class="ui-field__label" for="assessment-quiz-form-attempts">{{ __('lf.LF_assessment_quiz_max_attempts') }}</label>
                <input id="assessment-quiz-form-attempts" type="number" name="max_attempts" min="1" max="100" step="1" inputmode="numeric"
                       value="{{ $values['max_attempts'] }}" placeholder="{{ __('lf.LF_assessment_quiz_unlimited_attempts') }}">
                <p class="ui-caption">{{ __('lf.LF_assessment_quiz_max_attempts_help') }}</p>
            </div>
            @unless ($composite)
            <div class="ui-field" @unless ($listenTool) hidden @endunless>
                <label class="ui-field__label" for="assessment-quiz-form-listen">{{ __('lf.LF_assessment_quiz_listen_limit') }}</label>
                <input id="assessment-quiz-form-listen" type="number" name="listen_limit" @disabled(! $listenTool) min="1" max="{{ \App\Services\Assessment\AssessmentQuizService::MAX_LISTEN_LIMIT }}" step="1" inputmode="numeric"
                       value="{{ $values['listen_limit'] }}" placeholder="{{ __('lf.LF_assessment_quiz_unlimited_listens') }}">
                <p class="ui-caption">{{ __('lf.LF_assessment_quiz_listen_limit_help') }}</p>
            </div>
            @endunless
            @unless ($composite)
            {{-- Trộn thứ tự (ADR-0036 D10.6): each attempt gets its own order; an exam starts with both on. --}}
            <div class="ui-field ui-field--full">
                <label class="ui-switch-row" for="assessment-quiz-form-shuffle-questions">
                    <span class="ui-switch-row__text">
                        <b>{{ __('lf.LF_assessment_quiz_shuffle_questions') }}</b>
                        <small>{{ __('lf.LF_assessment_quiz_shuffle_questions_help') }}</small>
                    </span>
                    <span class="ui-switch">
                        <input id="assessment-quiz-form-shuffle-questions" type="checkbox" role="switch" name="shuffle_questions" value="1" @checked($values['shuffle_questions'])>
                        <span></span>
                    </span>
                </label>
            </div>
            <div class="ui-field ui-field--full">
                <label class="ui-switch-row" for="assessment-quiz-form-shuffle-options">
                    <span class="ui-switch-row__text">
                        <b>{{ __('lf.LF_assessment_quiz_shuffle_options') }}</b>
                        <small>{{ __('lf.LF_assessment_quiz_shuffle_options_help') }}</small>
                    </span>
                    <span class="ui-switch">
                        <input id="assessment-quiz-form-shuffle-options" type="checkbox" role="switch" name="shuffle_options" value="1" @checked($values['shuffle_options'])>
                        <span></span>
                    </span>
                </label>
            </div>
            <div class="ui-field ui-field--full" @unless ($recordTool) hidden @endunless>
                <label class="ui-switch-row" for="assessment-quiz-form-record-once">
                    <span class="ui-switch-row__text">
                        <b>{{ __('lf.LF_assessment_quiz_record_once') }}</b>
                        <small>{{ __('lf.LF_assessment_quiz_record_once_help') }}</small>
                    </span>
                    <span class="ui-switch">
                        <input id="assessment-quiz-form-record-once" type="checkbox" role="switch" name="record_once" value="1" @disabled(! $recordTool) @checked($values['record_once'])>
                        <span></span>
                    </span>
                </label>
            </div>
            @endunless
            <div class="ui-field">
                <label class="ui-field__label" for="assessment-quiz-form-pass">{{ __('lf.LF_assessment_quiz_pass_score') }}</label>
                <input id="assessment-quiz-form-pass" type="number" name="pass_score_percentage" min="0" max="100" step="0.01" inputmode="decimal"
                       value="{{ $passScore }}" placeholder="{{ __('lf.LF_assessment_quiz_no_pass_score') }}">
                <p class="ui-caption">{{ __('lf.LF_assessment_quiz_pass_score_help') }}</p>
            </div>
            <div class="ui-field ui-field--full">
                <label class="ui-field__label" for="assessment-quiz-form-description">{{ __('lf.LF_assessment_quiz_description') }}</label>
                <textarea id="assessment-quiz-form-description" name="description" rows="4" maxlength="5000"
                          placeholder="{{ __('lf.LF_assessment_quiz_description_placeholder') }}">{{ $quiz?->description }}</textarea>
            </div>
        </div>
    </div>
    <footer class="ui-modal__footer">
        <span class="ui-caption ui-field__error" role="alert" data-ui-dialog-form-feedback></span>
        <button type="button" class="ui-button cursor-interaction" data-ui-dialog-form-cancel>
            {{ __('lf.LF_common_button_cancel') }}
        </button>
        <button type="submit" class="ui-button ui-button--primary cursor-interaction" data-ui-dialog-form-submit>
            <x-backend-icon name="check" class="ui-icon" />
            {{ __('lf.LF_common_button_confirm') }}
        </button>
    </footer>
</form>
