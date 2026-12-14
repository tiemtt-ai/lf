@php
    $isEdit = $quiz !== null;
    $selectLabels = 'data-ui-empty-label="'.e(__('lf.LF_assessment_category_no_options')).'" data-ui-clear-label="'.e(__('lf.LF_assessment_category_clear_selection')).'"';
    $passScore = $quiz?->pass_score_percentage !== null ? rtrim(rtrim((string) $quiz->pass_score_percentage, '0'), '.') : '';
    // Bài thi tổ hợp (ADR-0036 D5): always an exam, timed by its stages; no type, time or listening here.
    $composite = ($quiz?->quiz_kind ?? ($kind ?? 'single')) === 'composite';
    $mode = $composite ? 'exam' : ($quiz?->assessment_type ?? 'exercise');
    $defaults = \App\Services\Assessment\AssessmentQuizService::MODE_DEFAULTS;
    // A new quiz opens with its mode's settings; an edited one with its own. Số lần nghe and Chỉ ghi âm một lần are
    // always offered (ADR-0036 Amendment 1.16 D13.1).
    $values = $quiz !== null
        ? ['duration_minutes' => $quiz->duration_minutes, 'max_attempts' => $quiz->max_attempts, 'show_result_mode' => $quiz->show_result_mode, 'listen_limit' => $quiz->listen_limit,
            'shuffle_questions' => (bool) $quiz->shuffle_questions, 'shuffle_options' => (bool) $quiz->shuffle_options,
            'record_once' => (bool) $quiz->record_once]
        : $defaults[$mode];
@endphp
<form class="ui-modal__form" method="POST" enctype="multipart/form-data" novalidate data-modal-columns="3"
      x-data="{ mode: @js($mode), defaults: @js($defaults), editing: @js($isEdit),
                apply(mode) {
                    this.mode = mode;
                    // Only an exam needs a time: its error for a missing time goes when the mode changes (rà UI 2026-12-03).
                    const duration = this.$root.querySelector('[name=duration_minutes]');
                    if (duration && mode !== 'exam' && duration.getAttribute('aria-invalid') === 'true') {
                        document.getElementById(duration.id + '-error')?.remove();
                        duration.setAttribute('aria-invalid', 'false');
                        duration.removeAttribute('aria-describedby');
                    }
                    // An edited quiz keeps its own settings when its mode changes; only an exam without a time gets the
                    // default one, as an exam needs it. A new quiz takes the settings of the mode chosen.
                    const values = this.editing
                        ? (mode === 'exam' && this.$root.querySelector('[name=duration_minutes]')?.value === '' ? { duration_minutes: this.defaults.exam.duration_minutes } : {})
                        : this.defaults[mode];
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
    <header class="ui-modal__header">
        <div>
            <h3 id="assessment-quiz-dialog-title">{{ $isEdit ? __($composite ? 'lf.LF_assessment_composite_edit' : 'lf.LF_assessment_quiz_edit') : __($composite ? 'lf.LF_assessment_composite_create' : 'lf.LF_assessment_quiz_create') }}</h3>
        </div>
        <button class="ui-modal__close cursor-interaction" type="button" data-ui-dialog-form-cancel
                aria-label="{{ __('lf.LF_common_button_close') }}">×</button>
    </header>
    <div class="ui-modal__body">
        <div class="ui-modal__grid">
            {{-- No group headings, only item labels; rows of three (rà Kiểm tra 2026-12-09), the same start for both
                 kinds: Tên đề (two columns) and Danh mục; Giới thiệu. Đề / Bài tập: Loại, Hiện kết quả, Điểm đạt
                 (Loại fills in the rest); Thời gian, Số lượt làm, Số lần nghe; the switches. Bài thi tổ hợp has no
                 Loại: Số lượt làm, Hiện kết quả, Điểm đạt; Cách tính tổng, Làm tròn tổng. Số lượt làm is rendered once
                 and placed per kind. --}}
            {{-- The popup's note, short and on a light card above the fields (rà Kiểm tra 2026-12-09): what a Bài thi tổ
                 hợp is when creating one; that a change waits for the next publish when editing a published quiz. --}}
            @if ($composite && ! $isEdit)
            <div class="ui-note-card ui-field--full">
                <p class="ui-note-card__text">{{ __('lf.LF_assessment_composite_create_help') }}</p>
            </div>
            @elseif ($isEdit && $quiz->status !== 'draft')
            <div class="ui-note-card ui-field--full">
                <p class="ui-note-card__text">{{ __('lf.LF_assessment_quiz_edit_published_note') }}</p>
            </div>
            @endif
            @php ob_start() @endphp
            <div class="ui-field">
                <label class="ui-field__label ui-field__label--tip" for="assessment-quiz-form-attempts"><span>{{ __('lf.LF_assessment_quiz_max_attempts') }}</span>
                    <x-info-tip :text="__('lf.LF_assessment_quiz_max_attempts_help')" /></label>
                <input id="assessment-quiz-form-attempts" type="number" name="max_attempts" min="1" max="100" step="1" inputmode="numeric"
                       value="{{ $values['max_attempts'] }}" placeholder="{{ __('lf.LF_assessment_quiz_unlimited_attempts') }}">
            </div>
            @php $attemptsField = ob_get_clean() @endphp
            <div class="ui-field ui-field--span-2">
                <label class="ui-field__label" for="assessment-quiz-form-title"><span class="ui-field__required" aria-hidden="true">*</span>{{ __('lf.LF_assessment_quiz_title') }}</label>
                <input id="assessment-quiz-form-title" type="text" name="title" value="{{ $quiz?->title }}" required maxlength="255"
                       placeholder="{{ __('lf.LF_assessment_quiz_title_placeholder') }}">
            </div>
            <div class="ui-field">
                <label class="ui-field__label" for="assessment-quiz-form-category">{{ __('lf.LF_assessment_question_category') }}</label>
                <select id="assessment-quiz-form-category" name="category_id" data-ui-kit-select {!! $selectLabels !!}>
                    <option value="">{{ __('lf.LF_assessment_question_no_category') }}</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category->id }}" @selected((string) $quiz?->category_id === (string) $category->id)>{{ $category->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="ui-field ui-field--full">
                <label class="ui-field__label" for="assessment-quiz-form-description">{{ __('lf.LF_assessment_quiz_description') }}</label>
                <textarea id="assessment-quiz-form-description" name="description" rows="4" maxlength="5000"
                          placeholder="{{ __('lf.LF_assessment_quiz_description_placeholder') }}">{{ $quiz?->description }}</textarea>
            </div>
            {{-- Ảnh bìa (ADR-0036 Amendment 1.24, D3.1): Tải lên | Thư viện, as every file choice of the module. --}}
            <div class="ui-field ui-field--full ui-question-media">
                <p class="ui-field__label ui-field__label--tip" id="assessment-quiz-cover-label">
                    {{ __('lf.LF_assessment_quiz_cover') }}
                    <x-info-tip :text="__('lf.LF_assessment_quiz_cover_help')" />
                </p>
                <div class="ui-question-media__item">
                    <x-ui-media-slot id="cover_image_file" name="cover_image_file" accept="image/jpeg,image/png,image/gif,image/webp" kind="image"
                        labelledby="assessment-quiz-cover-label"
                        :presentation="$cover['presentation'] ?? null"
                        :display-name="$cover['name'] ?? null"
                        :preview-url="$cover['url'] ?? null"
                        remove-name="remove_cover_image"
                        empty-icon="upload" library-split
                        library-name="cover_image_library_id" :library-caption="__('lf.LF_assessment_quiz_cover')">
                        <x-upload-hint ui-kit :formats="['JPG', 'PNG', 'GIF', 'WEBP']" />
                    </x-ui-media-slot>
                </div>
            </div>
            @if ($composite)
            {!! $attemptsField !!}
            @else
            <div class="ui-field">
                <label class="ui-field__label ui-field__label--tip" for="assessment-quiz-form-type"><span><span class="ui-field__required" aria-hidden="true">*</span>{{ __('lf.LF_assessment_quiz_type') }}</span>
                    {{-- Every type in the tip, named bold, as Hiện kết quả does (rà Kiểm tra 2026-12-09). --}}
                    @php
                        $typeHelp = collect(\App\Services\Assessment\AssessmentQuizService::TYPES)
                            ->map(fn ($type) => '• '.__('lf.LF_assessment_quiz_type_'.$type)."\t".__('lf.LF_assessment_quiz_type_help_'.$type))->implode("\n");
                    @endphp
                    <x-info-tip class="lf-info-tip--wide" :text="$typeHelp" /></label>
                <select id="assessment-quiz-form-type" name="assessment_type" data-ui-kit-select required {!! $selectLabels !!}
                        x-on:change="if ($event.target.value !== mode) apply($event.target.value)">
                    @foreach (\App\Services\Assessment\AssessmentQuizService::TYPES as $type)
                        <option value="{{ $type }}" @selected($mode === $type)>{{ __('lf.LF_assessment_quiz_type_'.$type) }}</option>
                    @endforeach
                </select>
            </div>
            @endif
            <div class="ui-field">
                @php
                    // Every choice with what it shows and when, so they can be compared before choosing (rà Kiểm tra
                    // 2026-12-09); an exam adds that an assignment with a closing time holds the answers (D4.8).
                    $resultHelp = collect(\App\Services\Assessment\AssessmentQuizService::RESULT_MODES)
                        ->map(fn ($resultMode) => '• '.__('lf.LF_assessment_quiz_result_'.$resultMode)."\t".__('lf.LF_assessment_quiz_result_'.$resultMode.'_help'))
                        ->implode("\n");
                    // Answers shown on submit while another attempt is left: the best attempt counts, so it could copy
                    // them (rà UI 2026-12-03). Said in the tip, not under the field (rà Kiểm tra 2026-12-09); Luyện tập
                    // does not count.
                    $resultLeak = "\n".__('lf.LF_assessment_quiz_result_answers_warning');
                    $resultHold = "\n".__('lf.LF_assessment_quiz_result_exam_hold_help');
                    // Kiểm tra of a practice question always shows its answer (ADR-0036 D10.5): the mode only rules the
                    // result page. Said first in the tip for Luyện tập, so no line grows the row (rà Kiểm tra 2026-12-09).
                    $resultPractice = __('lf.LF_assessment_quiz_result_practice_note')."\n";
                    $resultExpr = '(mode === \'practice\' ? '.\Illuminate\Support\Js::from($resultPractice).' : \'\') + '
                        .\Illuminate\Support\Js::from($resultHelp)
                        .' + (mode !== \'practice\' ? '.\Illuminate\Support\Js::from($resultLeak).' : \'\')'
                        .' + (mode === \'exam\' ? '.\Illuminate\Support\Js::from($resultHold).' : \'\')';
                    $resultText = ($mode === 'practice' ? $resultPractice : '').$resultHelp.($mode !== 'practice' ? $resultLeak : '').($mode === 'exam' ? $resultHold : '');
                @endphp
                <label class="ui-field__label ui-field__label--tip" for="assessment-quiz-form-result"><span><span class="ui-field__required" aria-hidden="true">*</span>{{ __('lf.LF_assessment_quiz_show_result') }}</span> <x-info-tip class="lf-info-tip--lines lf-info-tip--wide" :text="$resultText" :expr="$resultExpr" /></label>
                <select id="assessment-quiz-form-result" name="show_result_mode" data-ui-kit-select required {!! $selectLabels !!}>
                    @foreach (\App\Services\Assessment\AssessmentQuizService::RESULT_MODES as $resultMode)
                        <option value="{{ $resultMode }}" @selected($values['show_result_mode'] === $resultMode)>{{ __('lf.LF_assessment_quiz_result_'.$resultMode) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="ui-field">
                <label class="ui-field__label ui-field__label--tip" for="assessment-quiz-form-pass"><span>{{ __('lf.LF_assessment_quiz_pass_score') }}</span>
                    <x-info-tip :text="__('lf.LF_assessment_quiz_pass_score_help')" /></label>
                <input id="assessment-quiz-form-pass" type="number" name="pass_score_percentage" min="0" max="100" step="0.01" inputmode="decimal"
                       value="{{ $passScore }}" placeholder="{{ __('lf.LF_assessment_quiz_no_pass_score') }}">
            </div>
            @unless ($composite)
            <div class="ui-field">
                <label class="ui-field__label ui-field__label--tip" for="assessment-quiz-form-duration"><span><span class="ui-field__required" aria-hidden="true" x-show="mode === 'exam'" @if ($mode !== 'exam') x-cloak @endif>*</span>{{ __('lf.LF_assessment_quiz_duration') }}</span>
                    @php
                        $durationHelp = __('lf.LF_assessment_quiz_duration_help');
                        $durationExam = "\n".__('lf.LF_assessment_quiz_duration_help_exam');
                    @endphp
                    <x-info-tip :text="$durationHelp.($mode === 'exam' ? $durationExam : '')"
                                :expr="\Illuminate\Support\Js::from($durationHelp).' + (mode === \'exam\' ? '.\Illuminate\Support\Js::from($durationExam).' : \'\')'" /></label>
                <input id="assessment-quiz-form-duration" type="number" name="duration_minutes" min="1" max="1440" step="1" inputmode="numeric"
                       value="{{ $values['duration_minutes'] }}" placeholder="{{ __('lf.LF_assessment_quiz_no_time_limit') }}" x-bind:required="mode === 'exam'">
            </div>
            {!! $attemptsField !!}
            {{-- Số lần nghe sits by the other limits; Chỉ ghi âm một lần follows the shuffles: both are about the audio of the quiz. --}}
            <div class="ui-field">
                <label class="ui-field__label ui-field__label--tip" for="assessment-quiz-form-listen"><span>{{ __('lf.LF_assessment_quiz_listen_limit') }}</span>
                    <x-info-tip :text="__('lf.LF_assessment_quiz_listen_limit_help')" /></label>
                <input id="assessment-quiz-form-listen" type="number" name="listen_limit" min="1" max="{{ \App\Services\Assessment\AssessmentQuizService::MAX_LISTEN_LIMIT }}" step="1" inputmode="numeric"
                       value="{{ $values['listen_limit'] }}" placeholder="{{ __('lf.LF_assessment_quiz_unlimited_listens') }}">
            </div>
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
            <div class="ui-field ui-field--full">
                <label class="ui-switch-row" for="assessment-quiz-form-record-once">
                    <span class="ui-switch-row__text">
                        <b>{{ __('lf.LF_assessment_quiz_record_once') }}</b>
                        <small>{{ __('lf.LF_assessment_quiz_record_once_help') }}</small>
                    </span>
                    <span class="ui-switch">
                        <input id="assessment-quiz-form-record-once" type="checkbox" role="switch" name="record_once" value="1" @checked($values['record_once'])>
                        <span></span>
                    </span>
                </label>
            </div>
            @endunless
            @if ($composite)
            {{-- Cách tính tổng, Làm tròn tổng (ADR-0036 Amendment 1.20, D5.12): IELTS, VSTEP average the skills and round to 0,5. --}}
            @php
                $rounding = $quiz?->total_rounding !== null ? number_format((float) $quiz->total_rounding, 2, '.', '') : '';
            @endphp
            <div class="ui-field">
                <label class="ui-field__label ui-field__label--tip" for="assessment-quiz-form-total-method"><span>{{ __('lf.LF_assessment_composite_total_method') }}</span>
                    @php
                        $totalHelp = collect(\App\Services\Assessment\CompositeScoring::TOTAL_METHODS)
                            ->map(fn ($option) => '• '.__('lf.LF_assessment_composite_total_method_'.$option)."\t".__('lf.LF_assessment_composite_total_method_'.$option.'_help'))->implode("\n");
                    @endphp
                    <x-info-tip class="lf-info-tip--wide" :text="$totalHelp" /></label>
                <select id="assessment-quiz-form-total-method" name="total_method" data-ui-kit-select {!! $selectLabels !!}>
                    @foreach (\App\Services\Assessment\CompositeScoring::TOTAL_METHODS as $totalMethod)
                        <option value="{{ $totalMethod }}" @selected(($quiz->total_method ?? 'sum') === $totalMethod)>{{ __('lf.LF_assessment_composite_total_method_'.$totalMethod) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="ui-field">
                <label class="ui-field__label ui-field__label--tip" for="assessment-quiz-form-total-rounding"><span>{{ __('lf.LF_assessment_composite_total_rounding') }}</span>
                    <x-info-tip :text="__('lf.LF_assessment_composite_total_rounding_help')" /></label>
                <select id="assessment-quiz-form-total-rounding" name="total_rounding" data-ui-kit-select {!! $selectLabels !!}>
                    <option value="" @selected($rounding === '')>{{ __('lf.LF_assessment_composite_total_rounding_none') }}</option>
                    @foreach (\App\Services\Assessment\CompositeScoring::ROUNDINGS as $step)
                        <option value="{{ $step }}" @selected($rounding === $step)>{{ __('lf.LF_assessment_composite_total_rounding_step', ['step' => \App\Services\Assessment\CompositeScoring::show((float) $step)]) }}</option>
                    @endforeach
                </select>
            </div>
            @endif
            {{-- Xếp loại last, for every kind (ADR-0036 Amendment 1.22, D9.8): a switch, then the rows. --}}
            @include('assessments.quizzes.partials.grade-scale-field')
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
    <x-media-library-picker />
</form>
