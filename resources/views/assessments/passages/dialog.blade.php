@php
    $isEdit = $passage !== null;
    $selectLabels = 'data-ui-empty-label="'.e(__('lf.LF_assessment_category_no_options')).'" data-ui-clear-label="'.e(__('lf.LF_assessment_category_clear_selection')).'"';
    // Up to five images (ADR-0036 Amendment 1.6), put in with the toolbar's Ảnh tool only.
    $imageSlots = collect(\App\Services\Assessment\AssessmentPromptMediaService::roles('passage'))
        ->filter(fn (string $slot) => str_starts_with($slot, 'prompt_image'))->values();
    $slots = [
        'prompt_audio' => ['audio', '.mp3,.wav,.m4a,.aac,.ogg', ['MP3', 'WAV', 'M4A', 'AAC', 'OGG'], __('lf.LF_assessment_question_prompt_audio_tile')],
        'prompt_video' => ['video', '.mp4,.webm,.mov', ['MP4', 'WEBM', 'MOV'], __('lf.LF_assessment_passage_prompt_video')],
    ];
@endphp
<form class="ui-modal__form" method="POST" enctype="multipart/form-data" novalidate data-modal-columns="3"
      action="{{ $isEdit ? route($routePrefix.'.update', $passage->id) : route($routePrefix.'.store') }}"
      x-data="{
          hasAudio: @js(($promptMedia['prompt_audio'] ?? null) !== null),
          watchSlot(item, set) {
              const slot = item.querySelector('[data-ui-media-slot]');
              const read = () => set(slot.dataset.state === 'filled');
              read();
              new MutationObserver(read).observe(slot, { attributes: true, attributeFilter: ['data-state'] });
          },
      }">
    @csrf
    @if ($isEdit)
        @method('PUT')
    @endif
    <header class="ui-modal__header">
        <div>
            <h3 id="assessment-passage-dialog-title">
                {{ $isEdit ? __('lf.LF_assessment_passage_edit') : __('lf.LF_assessment_passage_create') }}
            </h3>
        </div>
        <button class="ui-modal__close cursor-interaction" type="button" data-ui-dialog-form-cancel
                aria-label="{{ __('lf.LF_common_button_close') }}">×</button>
    </header>
    <div class="ui-modal__body">
        <div class="ui-modal__grid">
            {{-- What a passage is, on a light card at the top of the body, as the quiz form says its notes (rà Kiểm tra 2026-12-09). --}}
            <div class="ui-note-card ui-field--full">
                <p class="ui-note-card__text">{{ __('lf.LF_assessment_passages_tip') }}</p>
            </div>
            {{-- Row one: Tiêu đề and Trạng thái; row two: Danh mục, Kỹ năng, Độ khó (rà UI 2026-12-03). A new passage starts
                 Sẵn sàng as a new question does; one saved unfinished is chosen Nháp (rà Kiểm tra 2026-12-05). --}}
            <div class="ui-field ui-field--span-2">
                <label class="ui-field__label" for="assessment-passage-form-title"><span class="ui-field__required" aria-hidden="true">*</span>{{ __('lf.LF_assessment_passage_title') }}</label>
                <input id="assessment-passage-form-title" type="text" name="title" value="{{ $passage?->title }}" required maxlength="255"
                       placeholder="{{ __('lf.LF_assessment_passage_title_placeholder') }}">
            </div>
            <div class="ui-field">
                <label class="ui-field__label ui-field__label--tip" for="assessment-passage-form-status"><span><span class="ui-field__required" aria-hidden="true">*</span>{{ __('lf.LF_assessment_category_status') }}</span>
                    {{-- Every status, its name bold, as the question form's Trạng thái (rà Kiểm tra 2026-12-09). --}}
                    @php
                        $statusHelp = collect(\App\Services\Assessment\AssessmentPassageService::STATUSES)
                            ->map(fn ($status) => '• '.__('lf.LF_assessment_question_status_'.$status)."\t".__('lf.LF_assessment_passage_status_'.$status.'_help'))->implode("\n");
                    @endphp
                    <x-info-tip class="lf-info-tip--wide" :text="$statusHelp" /></label>
                <select id="assessment-passage-form-status" name="status" data-ui-kit-select required {!! $selectLabels !!}>
                    @foreach (\App\Services\Assessment\AssessmentPassageService::STATUSES as $statusOption)
                        <option value="{{ $statusOption }}" @selected(($passage?->status ?? 'published') === $statusOption)>{{ __('lf.LF_assessment_question_status_'.$statusOption) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="ui-field">
                <label class="ui-field__label" for="assessment-passage-form-category">{{ __('lf.LF_assessment_question_category') }}</label>
                <select id="assessment-passage-form-category" name="category_id" data-ui-kit-select {!! $selectLabels !!}>
                    <option value="">{{ __('lf.LF_assessment_question_no_category') }}</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category->id }}" @selected((string) $passage?->category_id === (string) $category->id)>{{ $category->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="ui-field">
                <label class="ui-field__label" for="assessment-passage-form-skill">{{ __('lf.LF_assessment_question_skill') }}</label>
                <select id="assessment-passage-form-skill" name="skill_type" data-ui-kit-select {!! $selectLabels !!}>
                    <option value="">{{ __('lf.LF_assessment_question_not_set') }}</option>
                    @foreach (\App\Services\Assessment\AssessmentQuestionService::SKILLS as $skill)
                        <option value="{{ $skill }}" @selected($passage?->skill_type === $skill)>{{ __('lf.LF_assessment_question_skill_'.$skill) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="ui-field">
                <label class="ui-field__label" for="assessment-passage-form-level">{{ __('lf.LF_assessment_question_level') }}</label>
                <select id="assessment-passage-form-level" name="difficulty_level" data-ui-kit-select {!! $selectLabels !!}>
                    <option value="">{{ __('lf.LF_assessment_question_not_set') }}</option>
                    @foreach (\App\Services\Assessment\AssessmentQuestionService::LEVELS as $level)
                        <option value="{{ $level }}" @selected($passage?->difficulty_level === $level)>{{ __('lf.LF_assessment_question_level_'.$level) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="ui-field ui-field--full">
                <label class="ui-field__label" for="assessment-passage-form-content" x-text="hasAudio ? @js(__('lf.LF_assessment_passage_content_shown')) : @js(__('lf.LF_assessment_passage_content'))">{{ __('lf.LF_assessment_passage_content') }}</label>
                <x-assessment-markup-toolbar :preview-url="route(\Illuminate\Support\Str::beforeLast($routePrefix, '.').'.markup-preview')" compact />
                <textarea id="assessment-passage-form-content" name="content" rows="8" maxlength="50000" data-markup-field data-markup-blocks="table image"
                          placeholder="{{ __('lf.LF_assessment_passage_content_placeholder') }}">{{ $contentText }}</textarea>
            </div>

            {{-- Images go in only with the toolbar's Ảnh tool (rà UI 2026-12-03): their five slots stay in the form, out of sight;
                 a slot the text no longer places is dropped on saving (assessment-markup.js). Tệp của ngữ liệu is the
                 audio and the video. --}}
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
            {{-- Tệp nghe and Video: Tải lên | Thư viện, as every file choice of the form (rà UI 2026-12-03). --}}
            <div class="ui-field ui-field--full ui-question-media">
                <div class="ui-question-media__row ui-question-media__groups">
                    @foreach ($slots as $role => [$kind, $accept, $formats, $tile])
                        <div class="ui-question-media__group" @if ($role === 'prompt_audio') x-init="watchSlot($el, filled => hasAudio = filled)" @endif>
                            <p class="ui-field__label ui-field__label--tip" id="assessment-passage-{{ $role }}-label">
                                {{ $tile }}
                                <x-info-tip :text="__('lf.LF_assessment_passage_'.$role.'_help')" />
                            </p>
                            <x-ui-media-slot :id="$role.'_file'" :name="$role.'_file'" :accept="$accept" :kind="$kind"
                                :labelledby="'assessment-passage-'.$role.'-label'"
                                :presentation="$promptMedia[$role]['presentation'] ?? null"
                                :display-name="$promptMedia[$role]['name'] ?? null"
                                :preview-url="$promptMedia[$role]['url'] ?? null"
                                :remove-name="'remove_'.$role"
                                empty-icon="upload" library-split
                                :library-name="$role.'_library_id'" :library-caption="__('lf.LF_assessment_passage_'.$role)">
                                <x-upload-hint ui-kit :formats="$formats" />
                            </x-ui-media-slot>
                        </div>
                    @endforeach
                </div>
            </div>
            {{-- Lời thoại (ADR-0036 D10.2): with an audio only; learners see it with the answers, after submitting. Without an audio it
                 is not sent, and the server drops what was kept (rà UI 2026-12-03). --}}
            <div class="ui-field ui-field--full" x-show="hasAudio" @if (($promptMedia['prompt_audio'] ?? null) === null) x-cloak @endif>
                <label class="ui-field__label ui-field__label--tip" for="assessment-passage-form-transcript"><span>{{ __('lf.LF_assessment_question_transcript') }}</span>
                    <x-info-tip :text="__('lf.LF_assessment_passage_transcript_help')" /></label>
                <textarea id="assessment-passage-form-transcript" name="transcript" rows="5" maxlength="50000" data-markup-field
                          :disabled="! hasAudio"
                          placeholder="{{ __('lf.LF_assessment_question_transcript_placeholder') }}">{{ $transcriptText }}</textarea>
            </div>
            {{-- Dùng chung (ADR-0040 D1, D7): its questions follow it. --}}
            <div class="ui-field ui-field--full">
                <input type="hidden" name="is_shared" value="0">
                <label class="ui-switch-row" for="assessment-passage-form-shared">
                    <span class="ui-switch-row__text">
                        <b>{{ __('lf.LF_assessment_share_switch') }}</b>
                        <small>{{ __('lf.LF_assessment_share_switch_help_passage') }}</small>
                    </span>
                    <span class="ui-switch">
                        <input id="assessment-passage-form-shared" type="checkbox" role="switch" name="is_shared" value="1" @checked($passage?->is_shared)>
                        <span></span>
                    </span>
                </label>
            </div>
        </div>
    </div>
    <x-media-library-picker />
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
