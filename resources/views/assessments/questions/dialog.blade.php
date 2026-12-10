@php
    $isEdit = $question !== null;
    $service = \App\Services\Assessment\AssessmentQuestionService::class;
    $types = \App\Services\Assessment\QuestionTypes\QuestionTypes::class;
    $selectedType = $question?->question_type ?? 'single_choice';
    // A new question starts Sẵn sàng, the state a quiz takes; one saved unfinished is chosen Nháp (rà UI 2026-12-03).
    $selectedStatus = $question?->status ?? 'published';
    // Tạo câu mới from a quiz (ADR-0036 Amendment 1.11, D12.5): saved Sẵn sàng in the quiz's category, then added to a section.
    // A new child of a passage starts with the passage's Danh mục, Kỹ năng and Độ khó (rà Kiểm tra 2026-12-05); it may change them.
    $fromPassage = $isEdit ? null : $passage;
    $selectedCategory = (string) ($question?->category_id ?? $target?->quiz->category_id ?? $fromPassage?->category_id ?? '');
    $selectedSkill = $question?->skill_type ?? $fromPassage?->skill_type;
    $selectedLevel = $question?->difficulty_level ?? $fromPassage?->difficulty_level;
    $trimPoints = fn ($value) => rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');
    // Tạo câu mới in a quiz: the points start at the section's chỉ tiêu and follow the section picked; the question goes in
    // with what the form shows (rà UI 2026-12-03).
    $sectionPoints = $target ? $target->sections->mapWithKeys(fn ($section) => [$section->id => $section->quota_points === null ? null : $trimPoints($section->quota_points)]) : collect();
    $points = $question ? $trimPoints($question->default_points) : ($sectionPoints[$target?->section->id] ?? '1');
    $imageSlots = collect(\App\Services\Assessment\AssessmentPromptMediaService::roles('question'))
        ->filter(fn (string $slot) => str_starts_with($slot, 'prompt_image'))->values();
    $hasAudio = ($promptMedia['prompt_audio'] ?? null) !== null;
    // Cách tính điểm hints per type: each names what the type counts (ý, đáp án, ô, cặp, mục); a type without its own sentence uses the method's.
    $scoringHints = collect(\App\Services\Assessment\QuestionTypes\Scoring::METHODS)->mapWithKeys(fn (string $method) => [$method => collect($types::scoringMethods())
        ->map(fn ($methods, string $type) => __(\Illuminate\Support\Facades\Lang::has('lf.LF_assessment_question_scoring_hint_'.$method.'_'.$type)
            ? 'lf.LF_assessment_question_scoring_hint_'.$method.'_'.$type : 'lf.LF_assessment_question_scoring_hint_'.$method))]);
    // ⓘ of Dạng câu (rà Kiểm tra 2026-12-05): what the learner does in each type, with a short example; every type, its
    // name bold, so they can be compared, as the quiz form's tips do (rà Kiểm tra 2026-12-09).
    $typeHelps = collect($types::keys())->mapWithKeys(fn (string $type) => [$type => __('lf.LF_assessment_question_type_help_'.$type)]);
    $typeHelp = $typeHelps->map(fn (string $help, string $type) => '• '.__('lf.LF_assessment_question_type_'.$type)."\t".$help)->implode("\n");
    $statusHelp = collect($service::STATUSES)->map(fn (string $status) => '• '.__('lf.LF_assessment_question_status_'.$status)."\t".__('lf.LF_assessment_question_status_'.$status.'_help'))->implode("\n");
    // ⓘ of Cách tính điểm: the choices the type offers, each with its example (rà Kiểm tra 2026-12-09).
    $scoringLabels = collect(\App\Services\Assessment\QuestionTypes\Scoring::METHODS)->mapWithKeys(fn (string $method) => [$method => __('lf.LF_assessment_question_scoring_'.$method)]);
    $scoringNow = $types::scoringMethods()[$selectedType] ?? ['all_or_nothing'];
    if ($selectedType === 'true_false') {
        $scoringNow = $trueFalseStatements->count() <= 1 ? ['all_or_nothing'] : ($trueFalseStatements->count() === 4 ? $scoringNow : array_values(array_diff($scoringNow, ['thpt_true_false'])));
    }
    // In the order of the radios below (Scoring::METHODS), whatever order the type lists them in.
    $scoringNow = array_values(array_intersect(\App\Services\Assessment\QuestionTypes\Scoring::METHODS, $scoringNow));
    $scoringText = collect($scoringNow)->map(fn (string $method) => '• '.$scoringLabels[$method]."\t".($scoringHints[$method][$selectedType] ?? ''))->implode("\n");
    $scoringExpr = \Illuminate\Support\Js::from(\App\Services\Assessment\QuestionTypes\Scoring::METHODS).'.filter(m => scoringChoices.includes(m)).map(m => \'• \' + '.\Illuminate\Support\Js::from($scoringLabels).'[m] + \'\\t\' + scoringHint(m)).join(\'\\n\')';
    $selectLabels = 'data-ui-empty-label="'.e(__('lf.LF_assessment_category_no_options')).'" data-ui-clear-label="'.e(__('lf.LF_assessment_category_clear_selection')).'"';
@endphp
<form class="ui-modal__form ui-question-form" method="POST" enctype="multipart/form-data" novalidate data-modal-columns="3"
      action="{{ $readOnlyBy !== null ? ($question->passage_id ? '' : route($routePrefix.'.copy', $question->id)) : ($isEdit ? route($routePrefix.'.update', $question->id) : route($routePrefix.'.store')) }}"
      x-data="{
          type: @js($selectedType),
          {{-- Choices keep a stable key: a picked image file stays with its row when another row is removed. --}}
          options: @js($choiceOptions->values()).map((option, i) => ({ ...option, preview: null, uid: i })),
          nextUid: 100,
          {{-- Nhiều đáp án → một đáp án keeps only the first choice marked correct (rà Kiểm tra 2026-12-05): a radio shows one,
               so two green rows would save as an error the author cannot see. The marks are set again after the switch: the
               radios share one name, so the browser has unticked rows whose `correct` did not change. --}}
          init() {
              this.$watch('type', (type) => {
                  if (type === 'single_choice') {
                      const first = this.options.findIndex(option => option.correct);
                      this.options.forEach((option, i) => option.correct = i === first);
                  }
                  this.$nextTick(() => this.$el.querySelectorAll('[name=choice_correct_marker]')
                      .forEach((marker, i) => marker.checked = Boolean(this.options[i]?.correct)));
              });
          },
          watchSlot(item, set) {
              const slot = item.querySelector('[data-ui-media-slot]');
              const read = () => set(slot.dataset.state === 'filled');
              read();
              new MutationObserver(read).observe(slot, { attributes: true, attributeFilter: ['data-state'] });
          },
          answers: @js($acceptedAnswers),
          answerKind: @js($answerKind),
          {{-- Cách tính điểm (ADR-0036 D9): the saved or picked one; a new question picks none (rà UI 2026-12-03). --}}
          methods: @js($scoringMethods),
          scoring: @js($question?->scoring_method),
          {{-- Đúng / Sai (rà UI 2026-12-03): one statement asks nothing, every method giving the same mark; Thang THPT
               only with exactly 4. The statement rows (answers-parts) keep statementCount current. --}}
          statementCount: {{ $trueFalseStatements->count() }},
          get scoringChoices() {
              const choices = this.methods[this.type] ?? ['all_or_nothing'];
              if (this.type !== 'true_false') return choices;
              if (this.statementCount <= 1) return ['all_or_nothing'];
              return this.statementCount === 4 ? choices : choices.filter(method => method !== 'thpt_true_false');
          },
          get scoringValue() { return this.scoringChoices.includes(this.scoring) ? this.scoring : null; },
          {{-- One plain sentence per choice, named after what the type counts: ý, đáp án, ô, cặp, mục (rà UI 2026-12-03). --}}
          scoringHint(method) {
              const hints = @js($scoringHints);
              return hints[method]?.[this.type] ?? '';
          },
          {{-- What the type allows, from the question type registry: a rubric and reference answer, Cho nộp tệp. --}}
          {{-- Lời thoại shows while the question has an audio prompt (ADR-0036 D10.2). --}}
          hasAudio: @js($hasAudio),
          {{-- Giới hạn độ dài: Tối thiểu / Tối đa only once a unit is picked, named after it (rà UI 2026-12-03). --}}
          lengthUnit: @js($question?->answer_length_unit ?? ''),
          lengthUnits: @js(collect(\App\Services\Assessment\AnswerLength::UNITS)->mapWithKeys(fn (string $unit) => [$unit => __('lf.LF_assessment_question_length_unit_'.$unit)])),
          lengthLabel(label) { return this.lengthUnit ? label + ' (' + (this.lengthUnits[this.lengthUnit] ?? '') + ')' : label; },
          handGraded: @js($types::gradedByHand()),
          fileTypes: @js($types::allowingFiles()),
          get gradedByHand() { return this.handGraded.includes(this.type); },
          get takesFiles() { return this.fileTypes.includes(this.type); },
          get isChoice() { return this.type === 'single_choice' || this.type === 'multiple_choice'; },
          {{-- Công thức of a choice (Owner 2026-12-05): the ∑ last in each choice opens the formula editor on it; a choice holding a
               formula draws it on a line under the box. --}}
          imageChoice: null,
          imageButton: null,
          openChoiceImage(index, button) {
              this.imageChoice = index;
              this.imageButton = button;
              this.$refs.choiceImage.showModal();
          },
          {{-- Tải lên: the row's own file input; Thư viện: the form's library picker, answering the row's Ảnh button. --}}
          choiceImageUpload() {
              this.$refs.choiceImage.close();
              this.imageButton?.closest('.ui-question-answers__row')?.querySelector('input[type=file]')?.click();
          },
          choiceImageLibrary() {
              this.$refs.choiceImage.close();
              if (this.imageButton && this.options[this.imageChoice]) this.pickOptionLibrary(this.options[this.imageChoice], this.imageButton, this.imageChoice);
          },
          editFormula(option, button) {
              const box = button.closest('.ui-question-choice__field').querySelector('textarea');
              box.focus();
              const at = box.value.indexOf('\\(');
              const caret = at >= 0 ? at + 2 : box.value.length;
              box.setSelectionRange(caret, caret);
          },
          drawChoiceMath(line, text) {
              line.replaceChildren();
              const pattern = /\\\(([\s\S]*?)\\\)/g;
              let last = 0, found;
              while ((found = pattern.exec(text ?? '')) !== null) {
                  line.append(text.slice(last, found.index));
                  const math = document.createElement('span');
                  math.className = 'lf-math';
                  math.dataset.tex = found[1];
                  line.append(math);
                  last = pattern.lastIndex;
              }
              line.append((text ?? '').slice(last));
          },
          {{-- Đánh số of the choices (rà UI 2026-12-03): A, B, C or 1, 2, 3. --}}
          numbering: @js($choiceNumbering),
          letter(index) { return this.numbering === 'number' ? String(index + 1) : String.fromCharCode(65 + index); },
          grow(box) { box.style.height = 'auto'; box.style.height = box.scrollHeight + 'px'; },
          markCorrect(index) {
              if (this.type === 'single_choice') this.options.forEach((option, i) => option.correct = i === index);
              else this.options[index].correct = ! this.options[index].correct;
          },
          optionImage(option) { return option.preview || option.image_url; },
          hasOptionImage(option) { return Boolean(option.preview || option.media_id); },
          pickOptionImage(option, event) {
              const file = event.target.files[0];
              if (option.preview) URL.revokeObjectURL(option.preview);
              option.preview = file ? URL.createObjectURL(file) : null;
              // The saved image (media_id) still goes with the form: the server swaps it once the new one is stored.
              if (file) { option.image_url = null; option.image_state = null; }
          },
          {{-- Thư viện for a choice: the form's library picker answers with library-media; the choice keeps that Media's id. --}}
          pickOptionLibrary(option, button, index) {
              if (button._libraryWait) window.removeEventListener('library-media', button._libraryWait);
              button._libraryWait = (event) => {
                  if (event.detail?.target !== button) return;
                  window.removeEventListener('library-media', button._libraryWait);
                  button._libraryWait = null;
                  const item = event.detail.chosen;
                  if (! item) return;
                  if (option.preview) URL.revokeObjectURL(option.preview);
                  const input = button.closest('.ui-question-answers__row').querySelector('input[type=file]');
                  if (input) input.value = '';
                  option.preview = null; option.media_id = item.id; option.image_url = item.preview || null; option.image_state = null;
              };
              window.addEventListener('library-media', button._libraryWait);
              button.dispatchEvent(new CustomEvent('open-media-library', { bubbles: true,
                  detail: { type: 'image', chosenId: option.media_id ?? null, caption: @js(__('lf.LF_assessment_question_choice_label')) + ' ' + this.letter(index) } }));
          },
          clearOptionImage(option, button) {
              if (option.preview) URL.revokeObjectURL(option.preview);
              option.preview = null; option.media_id = null; option.image_url = null; option.image_state = null;
              const input = button.closest('.ui-question-answers__row').querySelector('input[type=file]');
              if (input) input.value = '';
          },
      }">
    @csrf
    @if ($isEdit && $readOnlyBy === null)
        @method('PUT')
    @endif
    <header class="ui-modal__header">
        <div>
            <h3 id="assessment-question-dialog-title">
                {{ $readOnlyBy !== null ? __('lf.LF_assessment_question_view') : ($isEdit ? __('lf.LF_assessment_question_edit') : __('lf.LF_assessment_question_create')) }}
            </h3>
            {{-- Dùng chung của người khác (ADR-0040 D3.2): read-only; a lone question may be copied to change it. --}}
            @if ($readOnlyBy !== null)
                <p class="ui-caption">{{ __($question->passage_id ? 'lf.LF_assessment_question_view_shared_child' : 'lf.LF_assessment_question_view_shared', ['name' => $readOnlyBy]) }}</p>
            @endif
            @if ($usedIn > 0)
                <p class="ui-caption ui-caption--warning">{{ trans_choice('lf.LF_assessment_question_used_in_quizzes', $usedIn, ['count' => $usedIn]) }}</p>
            @endif
        </div>
        <button class="ui-modal__close cursor-interaction" type="button" data-ui-dialog-form-cancel
                aria-label="{{ __('lf.LF_common_button_close') }}">×</button>
    </header>
    <div class="ui-modal__body">
        @if ($readOnlyBy !== null)
            <fieldset class="ui-readonly-fieldset" disabled>
        @endif
        @if ($passage)
            @unless ($isEdit)
                <input type="hidden" name="passage_id" value="{{ $passage->id }}">
            @endunless
            <p class="ui-caption ui-question-passage-note">{{ __('lf.LF_assessment_question_in_passage', ['title' => $passage->title]) }}</p>
        @endif
        @if ($target)
            <input type="hidden" name="target_quiz_id" value="{{ $target->quiz->id }}">
            <input type="hidden" name="status" value="published">
            <p class="ui-caption ui-question-passage-note">{{ __('lf.LF_assessment_question_in_quiz', ['title' => $target->quiz->title]) }}</p>
        @endif
        <div class="ui-modal__grid">
            {{-- Dạng câu | Danh mục | Trạng thái (or the quiz section) | Điểm, then the classification and Cách tính điểm. --}}
            <div class="ui-field--full ui-question-head">
                <div class="ui-field ui-question-type-field">
                    {{-- Xem mẫu sits beside the label of the field it follows, as a text link (Owner 2026-12-05): the bar below
                         keeps Hủy / Xác nhận only. --}}
                    <div class="ui-question-type-field__head">
                        <label class="ui-field__label ui-field__label--tip" for="assessment-question-form-type"><span><span class="ui-field__required" aria-hidden="true">*</span>{{ __('lf.LF_assessment_question_type') }}</span> <x-info-tip class="lf-info-tip--wide" :text="$typeHelp" /></label>
                        <button type="button" class="ui-question-sample__link cursor-interaction" aria-haspopup="dialog" x-on:click="$refs.sample.showModal()">
                            <x-backend-icon name="eye" class="ui-icon" />{{ __('lf.LF_assessment_question_sample_button') }}
                        </button>
                    </div>
                    <select id="assessment-question-form-type" name="question_type" data-ui-kit-select required x-model="type" {!! $selectLabels !!}>
                        @foreach ($types::keys() as $type)
                            <option value="{{ $type }}" @selected($selectedType === $type)>{{ __('lf.LF_assessment_question_type_'.$type) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="ui-field">
                    <label class="ui-field__label" for="assessment-question-form-category">{{ __('lf.LF_assessment_question_category') }}</label>
                    <select id="assessment-question-form-category" name="category_id" data-ui-kit-select {!! $selectLabels !!}>
                        <option value="">{{ __('lf.LF_assessment_question_no_category') }}</option>
                        @foreach ($categories as $category)
                            <option value="{{ $category->id }}" @selected($selectedCategory === (string) $category->id)>{{ $category->name }}</option>
                        @endforeach
                    </select>
                </div>
                @if ($target)
                    {{-- The section of the quiz it goes into; the question itself is saved Sẵn sàng (D12.5). --}}
                    @if ($target->sections->count() > 1)
                        <div class="ui-field">
                            <label class="ui-field__label" for="assessment-question-form-section"><span class="ui-field__required" aria-hidden="true">*</span>{{ __('lf.LF_assessment_quiz_section') }}</label>
                            <select id="assessment-question-form-section" name="target_section_id" data-ui-kit-select required {!! $selectLabels !!}
                                    x-on:change="const p = @js($sectionPoints)[$event.target.value]; if (p !== null && p !== undefined) document.getElementById('assessment-question-form-points').value = p">
                                @foreach ($target->sections as $section)
                                    <option value="{{ $section->id }}" @selected((int) $target->section->id === (int) $section->id)>{{ $section->title }}</option>
                                @endforeach
                            </select>
                        </div>
                    @else
                        <input type="hidden" name="target_section_id" value="{{ $target->section->id }}">
                    @endif
                @else
                <div class="ui-field">
                    <label class="ui-field__label ui-field__label--tip" for="assessment-question-form-status"><span><span class="ui-field__required" aria-hidden="true">*</span>{{ __('lf.LF_assessment_category_status') }}</span> <x-info-tip class="lf-info-tip--wide" :text="$statusHelp" /></label>
                    <select id="assessment-question-form-status" name="status" data-ui-kit-select required {!! $selectLabels !!}>
                        @foreach ($service::STATUSES as $statusOption)
                            <option value="{{ $statusOption }}" @selected($selectedStatus === $statusOption)>{{ __('lf.LF_assessment_question_status_'.$statusOption) }}</option>
                        @endforeach
                    </select>
                </div>
                @endif
                <div class="ui-field">
                    {{-- The bank's points are only what a quiz starts from (rà UI 2026-12-03). --}}
                    <span class="ui-field__label ui-field__label--tip">
                        <label for="assessment-question-form-points"><span class="ui-field__required" aria-hidden="true">*</span>{{ __('lf.LF_assessment_question_points') }}</label>
                        <x-info-tip :text="__('lf.LF_assessment_question_points_help')" />
                    </span>
                    <input id="assessment-question-form-points" type="number" name="default_points" value="{{ $points }}" min="0" max="999999.99" step="0.01" required>
                </div>
            </div>
            <div class="ui-field--full ui-question-head">
                <div class="ui-field">
                    <label class="ui-field__label" for="assessment-question-form-skill">{{ __('lf.LF_assessment_question_skill') }}</label>
                    <select id="assessment-question-form-skill" name="skill_type" data-ui-kit-select {!! $selectLabels !!}>
                        <option value="">{{ __('lf.LF_assessment_question_not_set') }}</option>
                        @foreach ($service::SKILLS as $skill)
                            <option value="{{ $skill }}" @selected($selectedSkill === $skill)>{{ __('lf.LF_assessment_question_skill_'.$skill) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="ui-field">
                    <label class="ui-field__label" for="assessment-question-form-level">{{ __('lf.LF_assessment_question_level') }}</label>
                    <select id="assessment-question-form-level" name="difficulty_level" data-ui-kit-select {!! $selectLabels !!}>
                        <option value="">{{ __('lf.LF_assessment_question_not_set') }}</option>
                        @foreach ($service::LEVELS as $level)
                            <option value="{{ $level }}" @selected($selectedLevel === $level)>{{ __('lf.LF_assessment_question_level_'.$level) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="ui-field">
                    <label class="ui-field__label" for="assessment-question-form-cognitive">{{ __('lf.LF_assessment_question_cognitive') }}</label>
                    <select id="assessment-question-form-cognitive" name="cognitive_level" data-ui-kit-select {!! $selectLabels !!}>
                        <option value="">{{ __('lf.LF_assessment_question_not_set') }}</option>
                        @foreach ($service::COGNITIVE_LEVELS as $cognitive)
                            <option value="{{ $cognitive }}" @selected($question?->cognitive_level === $cognitive)>{{ __('lf.LF_assessment_question_cognitive_'.$cognitive) }}</option>
                        @endforeach
                    </select>
                </div>
                {{-- Cách tính điểm (rà UI 2026-12-03): only for types that offer a choice; any other type is all or nothing. A new
                     question picks none: saving asks for one (scoring_asked tells the server the form showed it). The ⓘ of the
                     legend explains every choice the type offers (rà Kiểm tra 2026-12-09). --}}
                <fieldset class="ui-field ui-question-scoring" data-ui-error-for="scoring_method" x-show="scoringChoices.length > 1" x-cloak
                          data-ui-required-group="scoring_method" data-ui-required-message="{{ __('lf.LF_assessment_question_scoring_required') }}">
                    <legend class="ui-field__label ui-field__label--tip"><span><span class="ui-field__required" aria-hidden="true">*</span>{{ __('lf.LF_assessment_question_scoring') }}</span>
                        <x-info-tip class="lf-info-tip--wide" :text="$scoringText" :expr="$scoringExpr" /></legend>
                    <input type="hidden" name="scoring_asked" value="1" :disabled="scoringChoices.length <= 1">
                    <div class="ui-radio-group__options">
                        @foreach (\App\Services\Assessment\QuestionTypes\Scoring::METHODS as $method)
                            <label class="ui-check ui-question-scoring__option" x-show="scoringChoices.includes(@js($method))">
                                <input type="radio" name="scoring_method" value="{{ $method }}" :checked="scoringValue === @js($method)"
                                       x-on:change="scoring = @js($method)" :disabled="scoringChoices.length <= 1 || ! scoringChoices.includes(@js($method))"
                                       :aria-description="scoringHint(@js($method))">
                                {{ __('lf.LF_assessment_question_scoring_'.$method) }}
                            </label>
                        @endforeach
                    </div>
                </fieldset>
            </div>

            <div class="ui-field ui-field--full">
                <label class="ui-field__label" for="assessment-question-form-prompt"><span class="ui-field__required" aria-hidden="true">*</span>{{ __('lf.LF_assessment_question_prompt') }}</label>
                <x-assessment-markup-toolbar :preview-url="route(\Illuminate\Support\Str::beforeLast($routePrefix, '.').'.markup-preview')"
                    compact>
                    {{-- Điền chỗ trống (D8.3): a blank [[n]] at the caret, and its row in the answers below. --}}
                    <button type="button" class="ui-markup-toolbar__button ui-markup-toolbar__button--tool cursor-interaction" x-show="type === 'fill_blank'" x-cloak
                            x-on:click.stop="$dispatch('lf-insert-blank')"><x-backend-icon name="rectangle-ellipsis" class="ui-icon" />{{ __('lf.LF_assessment_question_blank_insert') }}</button>
                </x-assessment-markup-toolbar>
                <textarea id="assessment-question-form-prompt" name="prompt" rows="4" maxlength="20000" required data-markup-field data-markup-blocks="table image"
                          :data-markup-blanks="type === 'fill_blank' ? '' : null"
                          placeholder="{{ __('lf.LF_assessment_question_prompt_placeholder') }}">{{ $content?->prompt }}</textarea>
            </div>

            {{-- Images go in only with the toolbar's Ảnh tool (rà UI 2026-12-03): their five slots (D7.5) stay in the form, out of
                 sight, and the tool fills, lists and picks them; a slot the text no longer places is dropped on saving
                 (assessment-markup.js). Tệp của đề bài is the audio. --}}
            <div class="ui-markup-image-store" data-markup-image-store hidden>
                @foreach ($imageSlots as $i => $slot)
                    <x-ui-media-slot :id="$slot.'_file'" :name="$slot.'_file'" accept="image/*" kind="image"
                        :presentation="$promptMedia[$slot]['presentation'] ?? null"
                        :display-name="$promptMedia[$slot]['name'] ?? null"
                        :preview-url="$promptMedia[$slot]['url'] ?? null"
                        :remove-name="'remove_'.$slot"
                        :library-name="$slot.'_library_id'" :library-caption="__('lf.LF_assessment_markup_image_alt', ['number' => $i + 1])" />
                @endforeach
            </div>
            {{-- Tệp nghe: Tải lên | Thư viện, as every file choice of the form (rà UI 2026-12-03). --}}
            <div class="ui-field ui-field--full ui-question-media">
                <p class="ui-field__label ui-field__label--tip" id="assessment-question-audio-label">
                    {{ __('lf.LF_assessment_question_prompt_audio_tile') }}
                    <x-info-tip :text="__('lf.LF_assessment_question_prompt_audio_help')" />
                </p>
                <div class="ui-question-media__item" x-init="watchSlot($el, filled => hasAudio = filled)">
                    <x-ui-media-slot id="prompt_audio_file" name="prompt_audio_file" accept=".mp3,.wav,.m4a,.aac,.ogg" kind="audio"
                        labelledby="assessment-question-audio-label"
                        :presentation="$promptMedia['prompt_audio']['presentation'] ?? null"
                        :display-name="$promptMedia['prompt_audio']['name'] ?? null"
                        :preview-url="$promptMedia['prompt_audio']['url'] ?? null"
                        remove-name="remove_prompt_audio"
                        empty-icon="upload" library-split
                        library-name="prompt_audio_library_id" :library-caption="__('lf.LF_assessment_question_prompt_audio')">
                        <x-upload-hint ui-kit :formats="['MP3', 'WAV', 'M4A', 'AAC', 'OGG']" />
                    </x-ui-media-slot>
                </div>
            </div>
            <div class="ui-field ui-field--full" x-show="hasAudio" @if (($promptMedia['prompt_audio'] ?? null) === null) x-cloak @endif>
                <label class="ui-field__label ui-field__label--tip" for="assessment-question-form-transcript"><span>{{ __('lf.LF_assessment_question_transcript') }}</span> <x-info-tip :text="__('lf.LF_assessment_question_transcript_help')" /></label>
                <textarea id="assessment-question-form-transcript" name="transcript" rows="3" maxlength="50000" data-markup-field :disabled="! hasAudio"
                          placeholder="{{ __('lf.LF_assessment_question_transcript_placeholder') }}">{{ $content?->transcript ?? '' }}</textarea>
            </div>
            <div class="ui-modal__row-break" aria-hidden="true"></div>

            {{-- Answers: the part shown follows the question type; hidden parts are disabled so they are not sent. --}}
            {{-- Các lựa chọn (rà UI 2026-12-03): the box (round for one answer) before the letter marks a choice correct and the
                 row turns green; a choice is text,
                 an image or both, its image right under its text as learners see it; the text box grows with the text and
                 stays one line (Enter does nothing). --}}
            <div class="ui-field ui-field--full" :data-ui-error-for="isChoice ? 'options' : null" x-show="isChoice">
                <div class="ui-question-choice__head">
                    {{-- The hint in ⓘ, the count on the add button (rà Kiểm tra 2026-12-05). --}}
                    <span class="ui-field__label ui-field__label--tip">
                        <span>{{ __('lf.LF_assessment_question_choices') }}</span>
                        <x-info-tip :text="__($selectedType === 'multiple_choice' ? 'lf.LF_assessment_question_choices_help_multiple' : 'lf.LF_assessment_question_choices_help_single')"
                                    :expr="'type === \'single_choice\' ? '.\Illuminate\Support\Js::from(__('lf.LF_assessment_question_choices_help_single')).' : '.\Illuminate\Support\Js::from(__('lf.LF_assessment_question_choices_help_multiple'))" />
                    </span>
                    <label class="ui-question-choice__numbering" for="assessment-question-form-numbering">
                        <span>{{ __('lf.LF_assessment_question_numbering') }}</span>
                        <select id="assessment-question-form-numbering" name="option_numbering" x-model="numbering" :disabled="! isChoice" data-ui-kit-select {!! $selectLabels !!}>
                            @foreach (\App\Services\Assessment\QuestionTypes\ListChoiceType::NUMBERINGS as $numbering)
                                <option value="{{ $numbering }}" @selected($choiceNumbering === $numbering)>{{ __('lf.LF_assessment_question_numbering_'.$numbering) }}</option>
                            @endforeach
                        </select>
                    </label>
                </div>
                <div class="ui-question-answers__error" data-ui-error-slot></div>
                <div class="ui-question-answers" role="group" aria-label="{{ __('lf.LF_assessment_question_choices') }}">
                    <template x-for="(option, index) in options" :key="option.uid">
                        <div class="ui-question-answers__row ui-question-choice" :class="{ 'is-correct': option.correct }">
                            <label class="ui-question-choice__mark cursor-interaction" :title="@js(__('lf.LF_assessment_question_correct')) + ' ' + letter(index)">
                                <input :type="type === 'single_choice' ? 'radio' : 'checkbox'" name="choice_correct_marker" class="ui-question-choice__marker"
                                       :checked="option.correct" x-on:change="markCorrect(index)" :disabled="! isChoice"
                                       :aria-label="@js(__('lf.LF_assessment_question_correct')) + ' ' + letter(index)">
                                <span class="ui-question-choice__letter" aria-hidden="true" x-text="letter(index)"></span>
                            </label>
                            <input type="hidden" :name="'options[' + index + '][correct]'" :value="option.correct ? 1 : 0" :disabled="! isChoice">
                            {{-- One image per choice (D7.5): a saved one goes back by id, a new file is stored after saving. --}}
                            <input type="hidden" :name="'options[' + index + '][media_id]'" :value="option.media_id ?? ''" :disabled="! isChoice || ! option.media_id">
                            <div class="ui-question-choice__body">
                                <div class="ui-question-choice__field">
                                    <textarea rows="1" :id="'assessment-question-option-' + index" :name="'options[' + index + '][text]'" x-model="option.text"
                                              maxlength="2000" :disabled="! isChoice" data-markup-field data-ui-error-focus
                                              :aria-label="@js(__('lf.LF_assessment_question_choice_label')) + ' ' + letter(index)"
                                              :placeholder="@js(__('lf.LF_assessment_question_choice_placeholder', ['letter' => '__L__'])).replace('__L__', letter(index))"
                                              x-init="$nextTick(() => grow($el))"
                                              x-on:input="option.text = option.text.replace(/\s*\n\s*/g, ' '); grow($el)"
                                              x-on:keydown.enter.prevent></textarea>
                                    {{-- Ảnh of the choice: Tải lên | Thư viện, the same pair as every file choice of the form. --}}
                                    <div class="ui-question-choice__image-tools">
                                        {{-- Ảnh (Owner 2026-12-05): one tool; its popup offers Tải lên | Thư viện as the toolbar's Ảnh does. The file
                                             input stays in the row, where the form sends it. --}}
                                        <button type="button" class="ui-question-choice__image-pick cursor-interaction" x-show="! hasOptionImage(option)" data-tooltip="{{ __('lf.LF_assessment_question_choice_image_button') }}"
                                                aria-haspopup="dialog" :disabled="! isChoice" x-on:click="openChoiceImage(index, $el)"
                                                :aria-label="@js(__('lf.LF_assessment_question_choice_image_button')) + ' ' + letter(index)">
                                            <x-backend-icon name="image" class="ui-icon" />
                                        </button>
                                        <input type="file" accept="image/*" class="sr-only" tabindex="-1" :name="'option_image_files[' + index + ']'" :disabled="! isChoice"
                                               x-on:change="pickOptionImage(option, $event)" :aria-label="@js(__('lf.LF_assessment_question_choice_image_add')) + ' ' + letter(index)">
                                        {{-- ∑: the toolbar's Công thức tool (assessment-markup.js) on this choice, its formula opened when it has one. --}}
                                        <button type="button" class="ui-question-choice__image-pick cursor-interaction" data-markup-tool="formula"
                                                data-tooltip="{{ __('lf.LF_assessment_question_choice_formula') }}" aria-haspopup="dialog" :disabled="! isChoice"
                                                x-on:click="editFormula(option, $el)"
                                                :aria-label="@js(__('lf.LF_assessment_question_choice_formula')) + ' ' + letter(index)">
                                            <x-backend-icon name="sigma" class="ui-icon" />
                                        </button>
                                    </div>
                                </div>
                                <p class="ui-question-choice__math" x-show="(option.text ?? '').includes('\\(')" x-cloak
                                   x-effect="drawChoiceMath($el, option.text)" aria-hidden="true"></p>
                                <div class="ui-question-choice__image" x-show="hasOptionImage(option)" x-cloak>
                                    <template x-if="optionImage(option)">
                                        <img :src="optionImage(option)" :alt="@js(__('lf.LF_assessment_question_choice_image')) + ' ' + letter(index)">
                                    </template>
                                    {{-- A saved image that is not ready yet has no link: the box keeps its place and says why. --}}
                                    <span class="ui-question-choice__image-state" :class="{ 'is-failed': option.image_state === 'failed' }"
                                          x-show="! optionImage(option)" x-cloak
                                          x-text="option.image_state === 'failed' ? @js(__('lf.LF_assessment_question_choice_image_failed')) : @js(__('lf.LF_assessment_question_choice_image_processing'))"></span>
                                    <button type="button" class="ui-question-choice__image-remove cursor-interaction" x-on:click="clearOptionImage(option, $el)"
                                            :aria-label="@js(__('lf.LF_assessment_question_choice_image_remove')) + ' ' + letter(index)">
                                        <x-backend-icon name="x" class="ui-icon" />
                                    </button>
                                </div>
                            </div>
                            <button type="button" class="ux-row-delete cursor-interaction" x-on:click="options.splice(index, 1)" :disabled="options.length <= 2"
                                    :aria-label="@js(__('lf.LF_assessment_question_choice_remove')) + ' ' + letter(index)">
                                <x-backend-icon name="trash" class="ui-icon" />
                            </button>
                        </div>
                    </template>
                </div>
                {{-- The Ảnh popup of a choice: Tải lên | Thư viện, as the toolbar's Ảnh popup (Owner 2026-12-05). --}}
                <dialog class="ui-modal ui-markup-popup ui-markup-popup--image" x-ref="choiceImage" aria-labelledby="assessment-question-choice-image-title"
                        x-on:click.self="$el.close()" x-on:keydown.escape.stop>
                    <div class="ui-modal__form">
                        <header class="ui-modal__header">
                            <h3 id="assessment-question-choice-image-title" x-text="@js(__('lf.LF_assessment_question_choice_image_title', ['letter' => '__L__'])).replace('__L__', letter(imageChoice ?? 0))"></h3>
                            <button type="button" class="ui-modal__close cursor-interaction" aria-label="{{ __('lf.LF_common_button_close') }}" x-on:click="$refs.choiceImage.close()">×</button>
                        </header>
                        <div class="ui-modal__body ui-markup-popup__body">
                            <div class="ui-markup-popup__images">
                                <button type="button" class="ui-markup-popup__image ui-markup-popup__image--upload cursor-interaction" x-on:click="choiceImageUpload()">
                                    <span class="ui-markup-popup__image-frame" aria-hidden="true"><x-backend-icon name="upload" class="ui-icon" /></span>
                                    <span class="ui-markup-popup__image-name">{{ __('lf.LF_media_slot_upload') }}</span>
                                </button>
                                <button type="button" class="ui-markup-popup__image ui-markup-popup__image--upload cursor-interaction" x-on:click="choiceImageLibrary()">
                                    <span class="ui-markup-popup__image-frame" aria-hidden="true"><x-backend-icon name="folder" class="ui-icon" /></span>
                                    <span class="ui-markup-popup__image-name">{{ __('lf.LF_media_pick_short') }}</span>
                                </button>
                            </div>
                            <p class="ui-caption">{{ __('lf.LF_assessment_question_choice_image_help') }}</p>
                        </div>
                        <footer class="ui-modal__footer">
                            <button type="button" class="ui-button cursor-interaction" x-on:click="$refs.choiceImage.close()">{{ __('lf.LF_common_button_cancel') }}</button>
                        </footer>
                    </div>
                </dialog>
                <div class="ui-question-choice__after">
                    <button type="button" class="ui-button ui-button--outline cursor-interaction" x-on:click="options.push({ text: '', correct: false, media_id: null, image_url: null, preview: null, uid: nextUid++ })" :disabled="options.length >= 20">
                        <x-backend-icon name="plus" class="ui-icon" />
                        {{ __('lf.LF_assessment_question_choice_add') }}
                        <span class="ui-question-parts__count" x-text="options.length + '/20'"></span>
                    </button>
                    {{-- Giữ nguyên thứ tự lựa chọn (ADR-0036 D10.6.3): a quiz that shuffles choices leaves this question's alone. --}}
                    <div class="ui-question-choice__keep">
                        <label class="ui-check" for="assessment-question-form-keep-order">
                            <input id="assessment-question-form-keep-order" type="checkbox" name="keep_option_order" value="1"
                                   :disabled="! isChoice" @checked($question?->keep_option_order)>
                            <span x-text="@js(__('lf.LF_assessment_question_keep_option_order', ['labels' => '__L__'])).replace('__L__', [0, 1, 2].map((i) => letter(i)).join(', ') + '…')">{{ __('lf.LF_assessment_question_keep_option_order', ['labels' => 'A, B, C…']) }}</span>
                        </label>
                        <x-info-tip :text="__('lf.LF_assessment_question_keep_option_order_help')" />
                    </div>
                </div>
            </div>
@include('assessments.questions.partials.answers-parts')

            <div class="ui-field ui-field--full" :data-ui-error-for="type === 'short_answer' ? 'options' : null" x-show="type === 'short_answer'">
                {{-- Kiểu chữ or kiểu số (D8.2): numbers are compared as numbers, within the tolerance. Its own label and ⓘ, above
                     the answers, so it does not read as an answer (rà Kiểm tra 2026-12-05). --}}
                <span class="ui-field__label ui-field__label--tip"><span>{{ __('lf.LF_assessment_question_answer_kind') }}</span> <x-info-tip class="lf-info-tip--wide" :text="collect(['text', 'number'])->map(fn ($kind) => '• '.__('lf.LF_assessment_question_answer_kind_'.$kind).chr(9).__('lf.LF_assessment_question_answer_kind_'.$kind.'_help'))->implode(chr(10))" /></span>
                <span class="ui-radio-group__options" role="radiogroup" aria-label="{{ __('lf.LF_assessment_question_answer_kind') }}">
                    <label class="ui-check"><input type="radio" name="answer_kind" value="text" x-model="answerKind" :disabled="type !== 'short_answer'"> {{ __('lf.LF_assessment_question_answer_kind_text') }}</label>
                    <label class="ui-check"><input type="radio" name="answer_kind" value="number" x-model="answerKind" :disabled="type !== 'short_answer'"> {{ __('lf.LF_assessment_question_answer_kind_number') }}</label>
                </span>
                <span class="ui-field__label">{{ __('lf.LF_assessment_question_accepted_answers') }}</span>
                <p class="ui-caption" x-text="answerKind === 'number' ? @js(__('lf.LF_assessment_question_number_hint')) : @js(__('lf.LF_assessment_question_accepted_answers_help'))"></p>
                <div class="ui-question-answers__error" data-ui-error-slot></div>
                <div class="ui-question-answers" role="group" aria-label="{{ __('lf.LF_assessment_question_accepted_answers') }}">
                    <template x-for="(answer, index) in answers" :key="index">
                        <div class="ui-question-answers__row ui-question-answers__row--text">
                            <input type="text" :id="'assessment-question-answer-' + index" name="accepted_answers[]" x-model="answers[index]" maxlength="500" data-ui-error-focus
                                   :disabled="type !== 'short_answer'" :aria-label="@js(__('lf.LF_assessment_question_accepted_answers')) + ' ' + (index + 1)"
                                   :placeholder="answerKind === 'number' ? @js(__('lf.LF_assessment_question_number_placeholder')) : @js(__('lf.LF_assessment_question_accepted_answers'))">
                            <button type="button" class="ux-row-delete cursor-interaction" x-on:click="answers.splice(index, 1)" :disabled="answers.length <= 1"
                                    :aria-label="@js(__('lf.LF_assessment_question_choice_remove')) + ' ' + (index + 1)">
                                <x-backend-icon name="trash" class="ui-icon" />
                            </button>
                        </div>
                    </template>
                </div>
                <div>
                    <button type="button" class="ui-button ui-button--outline cursor-interaction" x-on:click="answers.push('')" :disabled="answers.length >= 20">
                        <x-backend-icon name="plus" class="ui-icon" />
                        {{ __('lf.LF_assessment_question_accepted_answer_add') }}
                        <span class="ui-question-parts__count" x-text="answers.length + '/20'"></span>
                    </button>
                </div>
                <div class="ui-question-parts__tolerance" x-show="answerKind === 'number'" x-cloak>
                    <label class="ui-field__label ui-field__label--tip" for="assessment-question-form-tolerance"><span>{{ __('lf.LF_assessment_question_numeric_tolerance') }}</span> <x-info-tip :text="__('lf.LF_assessment_question_numeric_tolerance_hint')" /></label>
                    <input id="assessment-question-form-tolerance" type="text" inputmode="decimal" name="numeric_tolerance" maxlength="20"
                           value="{{ $numericTolerance }}" :disabled="type !== 'short_answer' || answerKind !== 'number'">
                </div>
            </div>

            {{-- Tùy chọn thêm: what a hand-graded type (Tự luận, Nói) allows beyond its prompt; shown only for them and open
                 from the start, since it holds their main settings (rà Kiểm tra 2026-12-05). --}}
            <details class="ui-field--full ui-question-more" x-show="gradedByHand" open>
                <summary class="ui-question-more__summary cursor-interaction">{{ __('lf.LF_assessment_question_more') }}</summary>
                <div class="ui-question-more__grid">
                    <div class="ui-field ui-question-more__wide" x-show="gradedByHand">
                        <label class="ui-field__label ui-field__label--tip" for="assessment-question-form-rubric"><span>{{ __('lf.LF_assessment_question_rubric') }}</span> <x-info-tip :text="__('lf.LF_assessment_question_rubric_help')" /></label>
                        {{-- ADR-0026 Amendment 1.1 (D8.5): the rubrics of the question's category first, then the shared ones, then
                             the rest, each by title; picking another category re-sorts them without changing the choice. --}}
                        <select id="assessment-question-form-rubric" name="rubric_id" data-ui-kit-select {!! $selectLabels !!}
                                :disabled="! gradedByHand"
                                x-init="const sortRubrics = (category) => {
                                            const rank = (option) => option.value === '' ? -1 : (category !== '' && option.dataset.rubricCategory === category ? 0 : (option.dataset.rubricCategory === '' ? 1 : 2));
                                            [...$el.options].sort((a, b) => (category === '' ? 0 : rank(a) - rank(b)) || a.dataset.rubricOrder - b.dataset.rubricOrder)
                                                .forEach(option => $el.appendChild(option));
                                        };
                                        $el.closest('form').querySelector('#assessment-question-form-category')?.addEventListener('change', (event) => sortRubrics(event.target.value));">
                            <option value="" data-rubric-order="-1">{{ __('lf.LF_assessment_question_rubric_none') }}</option>
                            @foreach ($rubrics as $rubric)
                                <option value="{{ $rubric->id }}" data-rubric-category="{{ $rubric->category_id }}" data-rubric-order="{{ $rubric->title_order }}" @selected((string) $question?->rubric_id === (string) $rubric->id)>{{ $rubric->title }} · {{ __('lf.LF_assessment_rubric_points', ['points' => \App\Services\Assessment\AssessmentRubricService::points((float) $rubric->total_points)]) }}@if ($rubric->status === 'archived') ({{ __('lf.LF_assessment_rubric_status_label_archived') }})@endif</option>
                            @endforeach
                        </select>
                    </div>

                    {{-- Giới hạn độ dài (ADR-0036 D10.3): a warning on the take page, never a block. --}}
                    <div class="ui-field" x-show="type === 'essay'" x-cloak>
                        <label class="ui-field__label ui-field__label--tip" for="assessment-question-form-length-unit"><span>{{ __('lf.LF_assessment_question_length') }}</span> <x-info-tip :text="__('lf.LF_assessment_question_length_help')" /></label>
                        <select id="assessment-question-form-length-unit" name="answer_length_unit" data-ui-kit-select {!! $selectLabels !!} :disabled="type !== 'essay'"
                                x-on:change="lengthUnit = $event.target.value">
                            <option value="">{{ __('lf.LF_assessment_question_length_none') }}</option>
                            @foreach (\App\Services\Assessment\AnswerLength::UNITS as $unit)
                                <option value="{{ $unit }}" @selected($question?->answer_length_unit === $unit)>{{ __('lf.LF_assessment_question_length_by_'.$unit) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="ui-field" x-show="type === 'essay' && lengthUnit" x-cloak>
                        <label class="ui-field__label" for="assessment-question-form-length-min" x-text="lengthLabel(@js(__('lf.LF_assessment_question_length_min_label')))">{{ __('lf.LF_assessment_question_length_min_label') }}</label>
                        <input id="assessment-question-form-length-min" type="number" name="answer_min_length" min="0" :max="lengthUnit === 'words' ? @js(\App\Services\Assessment\AnswerLength::CEILINGS['words']) : @js(\App\Services\Assessment\AnswerLength::CEILINGS['characters'])" step="1" inputmode="numeric"
                               value="{{ $question?->answer_min_length }}" :disabled="type !== 'essay' || ! lengthUnit">
                    </div>
                    <div class="ui-field" x-show="type === 'essay' && lengthUnit" x-cloak>
                        <label class="ui-field__label" for="assessment-question-form-length-max" x-text="lengthLabel(@js(__('lf.LF_assessment_question_length_max_label')))">{{ __('lf.LF_assessment_question_length_max_label') }}</label>
                        <input id="assessment-question-form-length-max" type="number" name="answer_max_length" min="1" :max="lengthUnit === 'words' ? @js(\App\Services\Assessment\AnswerLength::CEILINGS['words']) : @js(\App\Services\Assessment\AnswerLength::CEILINGS['characters'])" step="1" inputmode="numeric"
                               value="{{ $question?->answer_max_length }}" :disabled="type !== 'essay' || ! lengthUnit">
                    </div>
                    {{-- Thời gian ghi âm tối đa (D10.4): the take page stops the recording and saves it. --}}
                    <div class="ui-field" x-show="type === 'speaking'" x-cloak>
                        <label class="ui-field__label ui-field__label--tip" for="assessment-question-form-recording"><span>{{ __('lf.LF_assessment_question_recording_max') }}</span> <x-info-tip :text="__('lf.LF_assessment_question_recording_max_help')" /></label>
                        <input id="assessment-question-form-recording" type="number" name="recording_max_seconds" min="10" max="1800" step="1" inputmode="numeric"
                               value="{{ $question?->recording_max_seconds }}" placeholder="{{ __('lf.LF_assessment_quiz_no_time_limit') }}" :disabled="type !== 'speaking'">
                    </div>
                    {{-- Thời gian chuẩn bị (Amendment 1.3, D10.9): a countdown before the recording starts by itself. --}}
                    <div class="ui-field" x-show="type === 'speaking'" x-cloak>
                        <label class="ui-field__label ui-field__label--tip" for="assessment-question-form-prepare"><span>{{ __('lf.LF_assessment_question_prepare') }}</span> <x-info-tip :text="__('lf.LF_assessment_question_prepare_help')" /></label>
                        <input id="assessment-question-form-prepare" type="number" name="prepare_seconds" min="5" max="600" step="1" inputmode="numeric"
                               value="{{ $question?->prepare_seconds }}" placeholder="{{ __('lf.LF_assessment_question_prepare_none') }}" :disabled="type !== 'speaking'">
                    </div>

                    <div class="ui-field ui-question-more__wide" x-show="gradedByHand">
                        <label class="ui-field__label" for="assessment-question-form-reference">{{ __('lf.LF_assessment_question_reference_answer') }}</label>
                        <textarea id="assessment-question-form-reference" name="reference_answer" rows="3" maxlength="20000" data-markup-field data-markup-blocks="table"
                                  :disabled="! gradedByHand"
                                  placeholder="{{ __('lf.LF_assessment_question_reference_answer_placeholder') }}">{{ $content?->reference_answer }}</textarea>
                    </div>

                    {{-- Cho nộp tệp (ADR-0027 D5): only types that take files (essay); another type sends nothing, so the flag is cleared. --}}
                    <div class="ui-field ui-question-more__wide" x-show="takesFiles" x-cloak>
                        <label class="ui-switch-row" for="assessment-question-form-file-answer">
                            <span class="ui-switch-row__text">
                                <b>{{ __('lf.LF_assessment_question_allow_file_answer') }}</b>
                                <small>{{ __('lf.LF_assessment_question_allow_file_answer_help') }}</small>
                            </span>
                            <span class="ui-switch">
                                <input id="assessment-question-form-file-answer" type="checkbox" role="switch" name="allow_file_answer" value="1"
                                       :disabled="! takesFiles" @checked($question?->allow_file_answer)>
                                <span></span>
                            </span>
                        </label>
                    </div>
                </div>
            </details>

            <div class="ui-field ui-field--full">
                <label class="ui-field__label" for="assessment-question-form-explanation">{{ __('lf.LF_assessment_question_explanation') }}</label>
                <textarea id="assessment-question-form-explanation" name="explanation" rows="2" maxlength="20000" data-markup-field data-markup-blocks="table"
                          placeholder="{{ __('lf.LF_assessment_question_explanation_placeholder') }}">{{ $content?->explanation }}</textarea>
            </div>

            {{-- Dùng chung (ADR-0040 D1, D7): a lone question; a child follows its passage. --}}
            @if (! $passage && $readOnlyBy === null)
                <div class="ui-field ui-field--full">
                    <input type="hidden" name="is_shared" value="0">
                    <label class="ui-switch-row" for="assessment-question-form-shared">
                        <span class="ui-switch-row__text">
                            <b>{{ __('lf.LF_assessment_share_switch') }}</b>
                            <small>{{ __('lf.LF_assessment_share_switch_help') }}</small>
                        </span>
                        <span class="ui-switch">
                            <input id="assessment-question-form-shared" type="checkbox" role="switch" name="is_shared" value="1" @checked($question?->is_shared)>
                            <span></span>
                        </span>
                    </label>
                </div>
            @endif
        </div>
        @if ($readOnlyBy !== null)
            </fieldset>
        @endif
    </div>
    <x-media-library-picker />
    {{-- Xem mẫu (Owner 2026-12-05, opened from the link beside Dạng câu): for someone new, the form of the chosen type filled in with a basic example beside the
         same question as the learner sees it; the images and the PDF of the 9 types are in public/guides (rebuilt from
         storage/app/question-guide-build). --}}
    {{-- Under the images: Cách tính điểm (the methods the type offers, with the form's own hints, and a note on when one must
         be picked) and the type's options and limits. --}}
    @php($sampleTypes = collect($types::keys())->mapWithKeys(fn (string $type) => [$type => [
        'name' => __('lf.LF_assessment_question_type_'.$type), 'how' => __('lf.LF_assessment_question_sample_how_'.$type),
        'scoring' => count($types::scoringMethods()[$type] ?? []) > 1 ? collect($types::scoringMethods()[$type])->map(fn (string $method) => [
            'label' => __('lf.LF_assessment_question_scoring_'.$method), 'hint' => $scoringHints[$method][$type] ?? ''])->values() : [],
        'note' => __('lf.LF_assessment_question_sample_scoring_note_'.$type),
        'options' => explode("\n", __('lf.LF_assessment_question_sample_options_'.$type))]]))
    <dialog class="ui-modal ui-question-sample" x-ref="sample" aria-labelledby="assessment-question-sample-title"
            x-on:click.self="$el.close()" x-on:keydown.escape.stop>
        <div class="ui-question-sample__frame" x-data="{ samples: @js($sampleTypes), helps: @js($typeHelps), base: @js(asset('guides/question-types')),
                 {{-- Điền đáp án ngắn has two examples, Chữ and Số: the popup opens on the kind the form has, and its own
                      switch shows the other without touching the form. --}}
                 kind: null, numberHow: @js(__('lf.LF_assessment_question_sample_how_short_answer_number')),
                 get number() { return type === 'short_answer' && (this.kind ?? answerKind) === 'number'; },
                 get image() { return this.number ? 'short_answer_number' : type; } }"
             x-init="$watch('answerKind', () => kind = null)">
            <header class="ui-modal__header">
                <h3 id="assessment-question-sample-title" x-text="@js(__('lf.LF_assessment_question_sample_title', ['type' => '__T__'])).replace('__T__', samples[type]?.name ?? '')"></h3>
                <button type="button" class="ui-modal__close cursor-interaction" aria-label="{{ __('lf.LF_assessment_question_sample_close') }}" x-on:click="$refs.sample.close()">×</button>
            </header>
            <div class="ui-modal__body ui-question-sample__body">
                <p x-text="helps[type] ?? ''"></p>
                <p class="ui-question-sample__how" x-text="number ? numberHow : (samples[type]?.how ?? '')"></p>
                <div class="ui-question-sample__kinds" role="group" aria-label="{{ __('lf.LF_assessment_question_answer_kind') }}" x-show="type === 'short_answer'" x-cloak>
                    <span>{{ __('lf.LF_assessment_question_answer_kind') }}:</span>
                    <button type="button" class="ui-button ui-button--sm cursor-interaction" :class="{ 'ui-button--primary': ! number }" :aria-pressed="(! number).toString()" x-on:click="kind = 'text'">{{ __('lf.LF_assessment_question_answer_kind_text') }}</button>
                    <button type="button" class="ui-button ui-button--sm cursor-interaction" :class="{ 'ui-button--primary': number }" :aria-pressed="number.toString()" x-on:click="kind = 'number'">{{ __('lf.LF_assessment_question_answer_kind_number') }}</button>
                </div>
                <p class="ui-caption">{{ __('lf.LF_assessment_question_sample_steps') }}</p>
                <div class="ui-question-sample__pair">
                    <figure>
                        <figcaption>{{ __('lf.LF_assessment_question_sample_form') }}</figcaption>
                        <img :src="base + '/form-' + image + '.png'" alt="{{ __('lf.LF_assessment_question_sample_form') }}" loading="lazy">
                    </figure>
                    <div class="ui-question-sample__side">
                    <figure>
                        <figcaption>{{ __('lf.LF_assessment_question_sample_learner') }}</figcaption>
                        <img :src="base + '/learner-' + image + '.png'" alt="{{ __('lf.LF_assessment_question_sample_learner') }}" loading="lazy">
                    </figure>
                    <div class="ui-question-sample__rules">
                        <section>
                            <h4>{{ __('lf.LF_assessment_question_sample_scoring_title') }}</h4>
                            <ul x-show="(samples[type]?.scoring ?? []).length">
                                <template x-for="method in samples[type]?.scoring ?? []" :key="method.label">
                                    <li><b x-text="method.label + ': '"></b><span x-text="method.hint"></span></li>
                                </template>
                            </ul>
                            <p x-text="samples[type]?.note ?? ''"></p>
                        </section>
                        <section>
                            <h4>{{ __('lf.LF_assessment_question_sample_options_title') }}</h4>
                            <ul>
                                <template x-for="(line, i) in samples[type]?.options ?? []" :key="i">
                                    <li x-text="line"></li>
                                </template>
                            </ul>
                        </section>
                    </div>
                    </div>
                </div>
            </div>
            <footer class="ui-modal__footer">
                <a class="ui-button ui-button--outline ui-question-sample__open cursor-interaction" href="{{ asset('guides/LF-Huong-dan-9-dang-cau-hoi.pdf') }}" target="_blank" rel="noopener" download>
                    <x-backend-icon name="file-pdf" class="ui-icon" />{{ __('lf.LF_assessment_question_sample_download') }}
                </a>
                <button type="button" class="ui-button cursor-interaction" x-on:click="$refs.sample.close()">{{ __('lf.LF_assessment_question_sample_close') }}</button>
            </footer>
        </div>
    </dialog>
    <footer class="ui-modal__footer">
        <span class="ui-caption ui-field__error" role="alert" data-ui-dialog-form-feedback></span>
        <button type="button" class="ui-button cursor-interaction" data-ui-dialog-form-cancel>
            {{ $readOnlyBy !== null ? __('lf.LF_common_button_close') : __('lf.LF_common_button_cancel') }}
        </button>
        @if ($readOnlyBy === null)
            <button type="submit" class="ui-button ui-button--primary cursor-interaction" data-ui-dialog-form-submit>
                <x-backend-icon name="check" class="ui-icon" />
                {{ __('lf.LF_common_button_confirm') }}
            </button>
        @elseif (! $question->passage_id)
            <button type="submit" class="ui-button ui-button--primary cursor-interaction" data-ui-dialog-form-submit>
                <x-backend-icon name="copy" class="ui-icon" />
                {{ __('lf.LF_assessment_question_copy') }}
            </button>
        @endif
    </footer>
</form>
