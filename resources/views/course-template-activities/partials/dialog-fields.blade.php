@php
    $formActivity = $activity ?? null;
    $isRequired = static fn (string $field): bool => in_array($field, $requiredFields, true);
    $star = '<span class="ui-field__required" aria-hidden="true">*</span>';
    $selectedActivityType = $formActivity?->activity_type ?? 'video';
    $selectedRequired = (string) ($formActivity?->is_required ?? 1);
    $selectedCountsForAttendance = (bool) ($formActivity?->counts_for_attendance ?? false);
    $selectedCompletionRule = (string) ($formActivity?->completion_rule ?? '');
    $selectedPreview = (string) ($formActivity?->is_preview ?? 0);
    $selectedUnlockRule = $formActivity?->unlock_rule ?? 'none';
    $selectedPrerequisiteId = $formActivity?->unlock_after_activity_id;
    $currentMedia = $currentActivityMedia ?? [];
    $currentUsageMetadata = json_decode((string) ($currentMedia['media']->usage_metadata ?? ''), true) ?: [];
    $storedProcessingLocales = $currentUsageMetadata['processing_locales']
        ?? (($currentMedia['media']->processing_locale ?? '') !== '' ? [$currentMedia['media']->processing_locale] : []);
    $storedSpeechToText = array_key_exists('speech_to_text_requested', $currentUsageMetadata)
        ? (bool) $currentUsageMetadata['speech_to_text_requested']
        : (bool) ($currentUsageMetadata['speech_to_text'] ?? true);
    $selectedVideoSpeechToText = (bool) ($currentUsageMetadata['speech_to_text_requested'] ?? false);
    $videoSttQualification ??= [
        'qualified' => false,
        'code' => 'evidence_missing',
        'message_key' => 'lf.LF_course_template_activity_video_stt_qualification_evidence_missing',
    ];
    // ADR-0022: the Template course type bounds the learning availability (and whether a live class exists).
    $courseType = $template->course_type ?? \App\Support\CourseType::BLENDED;
    $selfPaced = $courseType === \App\Support\CourseType::SELF_PACED;
    // ADR-0022 Amendment 1.3: a class has no preview, unlock rule, estimated duration or manual completion;
    // a self-study session has no live class and no phases.
    $classBased = \App\Support\CourseType::isClassBased($courseType);
    $classSelfStudy = $classBased && ! \App\Support\LessonType::isLed($lesson->lesson_type ?? null);
    if (! \App\Support\CourseType::allowsLiveClass($courseType) || $classSelfStudy) {
        $activityTypes = array_values(array_diff($activityTypes, ['live_class']));
    }
    $selectedLearningPhases = $formActivity
        ? array_keys(array_filter([
            'anytime' => (bool) ($formActivity->available_anytime ?? true),
            'before_session' => (bool) ($formActivity->available_before_session ?? false),
            'during_session' => (bool) ($formActivity->available_during_session ?? false),
            'after_session' => (bool) ($formActivity->available_after_session ?? false),
        ]))
        // A new Activity of a class-based course starts by session; the phase is the teacher's choice.
        : array_filter([$presetPhase ?? null]);
    if ($selfPaced || $classSelfStudy) {
        $selectedLearningPhases = ['anytime'];
    }
    // A led session takes exactly one part; a legacy Activity in several parts, or anytime, opens with none chosen.
    $selectedClassPhase = count($selectedLearningPhases) === 1
        && in_array($selectedLearningPhases[0], \App\Support\CourseType::SESSION_PHASES, true)
        ? $selectedLearningPhases[0] : '';
    $storedEstimateMinutes = $formActivity?->estimated_duration_seconds !== null
        ? (int) ceil($formActivity->estimated_duration_seconds / 60)
        : null;
    $storedDurationSeconds = (int) ($formActivity?->duration_seconds ?? 0);
    $completionRules = collect(['video', 'audio', 'document', 'embedded_video', 'quiz', 'live_class', 'external_link'])
        ->mapWithKeys(fn (string $type) => [$type => \App\Support\CourseType::completionRules($courseType, $type)])->all();
    $allCompletionRules = array_values(array_intersect(
        ['view', 'watch_percent', 'submit', 'pass', 'join', 'manual'],
        array_merge(...array_values($completionRules))
    ));
    $completionRuleLabels = collect($allCompletionRules)
        ->mapWithKeys(fn (string $rule) => [$rule => __('lf.LF_course_template_activity_common_completion_'.$rule)])
        ->all();
    $completionRuleLabelsByType = [
        'audio' => [
            'view' => __('lf.LF_course_template_activity_common_completion_audio_view'),
            'watch_percent' => __('lf.LF_course_template_activity_common_completion_audio_watch_percent'),
        ],
    ];
    // The saved media is shown in the slot of its own type only; only that slot can mark it for removal.
    $slotMedia = static fn (string $type): ?array => ($currentMedia['type'] ?? null) === $type
        && in_array($currentMedia['state'] ?? 'empty', ['available', 'processing'], true) ? $currentMedia : null;
    $selectAttributes = 'data-ui-kit-select data-ui-empty-label="'.e(__('lf.LF_course_template_lesson_dialog_no_options')).'" data-ui-clear-label="'.e(__('lf.LF_common_button_clear')).'"';
    $localeOptions = ['vi' => __('lf.LF_course_template_activity_locale_vi'), 'ko' => __('lf.LF_course_template_activity_locale_ko'), 'en' => __('lf.LF_course_template_activity_locale_en')];
    $typeCards = [
        'video' => ['video', 'violet'], 'embedded_video' => ['link', 'blue'], 'audio' => ['audio', 'teal'],
        'document' => ['file-text', 'blue'], 'quiz' => ['clipboard-check', 'orange'], 'live_class' => ['square-play', 'green'],
        'external_link' => ['external-link', 'teal'],
    ];
    $typeNames = collect($activityTypes)
        ->mapWithKeys(fn (string $type) => [$type => __('lf.LF_course_template_activity_common_type_'.$type)])->all();
    $savedFileNames = ['video' => '', 'audio' => '', 'document' => ''];
    if (in_array($currentMedia['state'] ?? 'empty', ['available', 'processing'], true) && isset($savedFileNames[$currentMedia['type'] ?? ''])) {
        $savedFileNames[$currentMedia['type']] = (string) ($currentMedia['media']->display_name ?? '');
    }
    $phaseNames = collect(['before_session', 'during_session', 'after_session'])
        ->mapWithKeys(fn (string $phase) => [$phase => __('lf.LF_course_template_activity_learning_availability_'.$phase)])->all();
@endphp

<div x-data="{
         activityType: @js($selectedActivityType ?? ''),
         libraryChosen: { video: false, audio: false, document: false },
         // The file already saved on the Activity, still kept: its processing was chosen when it was uploaded.
         savedFileKept: { video: @js($slotMedia('video') !== null), audio: @js($slotMedia('audio') !== null), document: @js($slotMedia('document') !== null) },
         get processingFixed() { return !! this.savedFileKept[this.activityType]; },
         get libraryMedia() { return !! this.libraryChosen[this.activityType]; },
         initialActivityType: @js($formActivity?->activity_type),
         storedDurationSeconds: @js($storedDurationSeconds),
         storedEstimateMinutes: @js($storedEstimateMinutes),
         estimatedDurationMinutes: @js($storedEstimateMinutes),
         mediaDurationSeconds: @js($storedDurationSeconds > 0 ? $storedDurationSeconds : null),
         mediaDurationState: @js($storedDurationSeconds > 0 ? 'ready' : 'empty'),
         mediaTypeError: '',
         documentIsPdf: false,
         processingLocaleRequired: false,
         audioFileSelected: false,
         speechToTextEnabled: @js($storedSpeechToText),
         videoSpeechToTextEnabled: @js($selectedVideoSpeechToText),
         videoSttQualified: @js((bool) $videoSttQualification['qualified']),
         completionRule: @js($selectedCompletionRule),
         unlockRule: @js($selectedUnlockRule),
         learningMode: @js(in_array('anytime', $selectedLearningPhases, true) ? 'anytime' : 'session'),
         sessionPhases: @js($selectedClassPhase === '' ? [] : [$selectedClassPhase]),
         classPhase: @js($selectedClassPhase),
         classBased: @js($classBased),
         countsForAttendance: @js($selectedCountsForAttendance),
         classWatchPercent: @js(\App\Support\CourseType::CLASS_WATCH_PERCENT),
         completionRules: @js($completionRules),
         completionRuleLabels: @js($completionRuleLabels),
         completionRuleLabelsByType: @js($completionRuleLabelsByType),
         completionPlaceholder: @js(__('lf.LF_course_template_activity_placeholder_completion_rule')),
         completionPlaceholderFirst: @js(__('lf.LF_course_template_activity_common_select_type_first')),
         typeNames: @js($typeNames),
         fileNames: @js($savedFileNames),
         nameAuto: false,
         durationAuto: false,
         pendingType: null,
         mismatch: null,
         get hasFile() { return !! this.fileNames[this.activityType]; },
         // A file was chosen for, or removed from, the file slot of a type: fill the name and the estimate from it when they are not the user's own.
         fileChanged(type, info) {
             this.fileNames[type] = info ? info.name : '';
             this.savedFileKept[type] = false;
             // Also called from a file slot, whose $root is the slot: look the title up from the form.
             const title = this.$root.closest('form')?.querySelector('#activity-form-title');
             if (info && title && (title.value.trim() === '' || this.nameAuto)) {
                 title.value = info.name;
                 title.dispatchEvent(new Event('input', { bubbles: true }));
                 this.nameAuto = true;
             } else if (! info && title && this.nameAuto) {
                 title.value = '';
                 this.nameAuto = false;
             }
             if (info && info.seconds) { this.estimatedDurationMinutes = Math.ceil(info.seconds / 60); this.durationAuto = true; this.mediaDurationSeconds = info.seconds; this.mediaDurationState = 'ready'; }
             else if (! info && this.durationAuto) { this.estimatedDurationMinutes = null; this.durationAuto = false; }
         },
         fileTitle(file) { return file.name.replace(/\.[^.]+$/, '').replace(/[_-]+/g, ' ').trim(); },
         fileKind(file) {
             const name = file.name.toLowerCase();
             if (file.type.startsWith('video/') || /\.(mp4|webm|mov|avi|mkv)$/.test(name)) return 'video';
             if (file.type.startsWith('audio/') || /\.(mp3|wav|m4a|aac|ogg)$/.test(name)) return 'audio';
             if (/\.(pdf|docx?|xlsx?|pptx?|txt)$/.test(name)) return 'document';
             return null;
         },
         chooseType(event, type) {
             if (type === this.activityType || ! this.hasFile) { this.pendingType = null; return; }
             event.preventDefault();
             this.pendingType = type;
         },
         applyType(type) {
             this.$dispatch('activity-file-clear', { type: this.activityType });
             this.fileChanged(this.activityType, null);
             this.pendingType = null;
             this.mismatch = null;
             const radio = this.$root.querySelector('#activity-form-activity_type-' + type);
             if (radio) radio.checked = true;
             this.activityType = type;
             this.activityTypeChanged();
         },
         adoptMismatch() {
             const { file, kind } = this.mismatch;
             this.applyType(kind);
             this.$nextTick(() => {
                 const input = this.$root.querySelector('input[name=activity_' + kind + '_file]');
                 if (! input) return;
                 const transfer = new DataTransfer();
                 transfer.items.add(file);
                 input.files = transfer.files;
                 input.dispatchEvent(new Event('change', { bubbles: true }));
             });
         },
         dismissMismatch() {
             this.mismatch = null;
             this.$root.querySelector('input[name=activity_' + this.activityType + '_file]')?.click();
         },
         mediaCleared(type) {
             this.mediaDurationSeconds = null;
             this.mediaDurationState = 'empty';
             this.processingLocaleRequired = false;
             this.audioFileSelected = false;
             this.fileChanged(type, null);
         },
         phaseNames: @js($phaseNames),
         anytimeName: @js(__('lf.LF_course_template_activity_learning_availability_anytime')),
         selfStudyName: @js($classSelfStudy ? __(\App\Support\LessonType::labelKey(\App\Support\LessonType::SELF_STUDY)) : ''),
         noPhaseName: @js(__('lf.LF_course_template_activity_phase_none')),
         recognizedLabel: @js(__('lf.LF_course_template_activity_url_recognized', ['provider' => '__P__'])),
         externalUrl: @js((string) ($formActivity?->external_video_url ?? '')),
         // A live class is taught during the session: it cannot be anytime and takes no other phase
         // (LF-Core-Course § Amendment 2026-11-17).
         get liveLocked() { return this.activityType === 'live_class'; },
         // Only the providers the server accepts (TrustedVideoUrlService).
         get urlProvider() {
             let host = '';
             try { host = new URL(this.externalUrl.trim()).hostname.replace('www.', ''); } catch (error) { return ''; }
             const known = { 'youtube.com': 'YouTube', 'youtu.be': 'YouTube', 'vimeo.com': 'Vimeo' };
             const match = Object.keys(known).find(domain => host === domain || host.endsWith('.' + domain));
             return match ? known[match] : '';
         },
         phaseLabel() {
             if (this.selfStudyName) return this.selfStudyName;
             if (this.learningMode === 'anytime') return this.anytimeName;
             const names = Object.keys(this.phaseNames).filter(key => this.sessionPhases.includes(key)).map(key => this.phaseNames[key]);
             return names.length ? names.join(' · ') : this.noPhaseName;
         },
         previewOpen: false,
         preview: { name: '', url: '', mimeType: '', mediaType: '' },
         liveAdjusted: false,
         init() {
             // A live class cannot be anytime. One saved earlier as anytime opens switched to during the session,
             // with a note asking to check the phases and save.
             if (this.liveLocked) {
                 this.liveAdjusted = this.learningMode !== 'session' && @js($formActivity !== null);
                 this.learningMode = 'session';
                 this.sessionPhases = ['during_session'];
                 this.classPhase = 'during_session';
             }
             this.$nextTick(() => this.syncCompletionOptions(false));
         },
         completionRuleLabel(rule) {
             return this.completionRuleLabelsByType[this.activityType]?.[rule] ?? this.completionRuleLabels[rule];
         },
         // The rules offered depend on the type. The options are rendered once by the server; the type enables
         // the allowed ones and the combobox of the select adapter re-reads them when it opens.
         syncCompletionOptions(clear) {
             const select = this.$refs.completionRule;
             if (! select) return;
             const allowed = this.completionRules[this.activityType] || [];
             for (const option of select.options) {
                 if (option.value === '') {
                     option.textContent = this.activityType ? this.completionPlaceholder : this.completionPlaceholderFirst;
                     continue;
                 }
                 option.disabled = ! allowed.includes(option.value);
                 option.textContent = this.completionRuleLabel(option.value);
             }
             // A type with one criterion (a class-based course) has it chosen for the author.
             if (clear || ! allowed.includes(select.value)) select.value = allowed.length === 1 ? allowed[0] : '';
             this.completionRuleChanged(select.value);
             select.dispatchEvent(new Event('change', { bubbles: true }));
         },
         // A class counts a video or audio as watched at 80% unless the author sets another share.
         completionRuleChanged(rule) {
             this.completionRule = rule;
             const threshold = this.$refs.completionThreshold;
             if (this.classBased && rule === 'watch_percent' && threshold && threshold.value === '') threshold.value = this.classWatchPercent;
         },
         activityTypeChanged() {
             const automatic = ['video', 'audio'].includes(this.activityType);
             const unchanged = this.activityType === this.initialActivityType;
             this.mediaDurationSeconds = automatic && unchanged && this.storedDurationSeconds > 0 ? this.storedDurationSeconds : null;
             this.mediaDurationState = this.mediaDurationSeconds ? 'ready' : 'empty';
             this.mediaTypeError = '';
             this.documentIsPdf = false;
             this.processingLocaleRequired = false;
             this.audioFileSelected = false;
             this.videoSpeechToTextEnabled = false;
             this.estimatedDurationMinutes = unchanged ? this.storedEstimateMinutes : null;
             this.externalUrl = '';
             if (this.liveLocked) { this.learningMode = 'session'; this.sessionPhases = ['during_session']; this.classPhase = 'during_session'; }
             this.syncCompletionOptions(true);
         },
         documentFileChanged(event) {
             const file = event.target.files?.[0];
             if (! file) { this.documentIsPdf = false; this.mediaCleared('document'); return; }
             const kind = this.fileKind(file);
             if (kind && kind !== 'document') {
                 this.mismatch = { file, kind };
                 event.target.value = '';
                 event.target.dispatchEvent(new Event('change', { bubbles: true }));
                 return;
             }
             this.mismatch = null;
             this.fileChanged('document', { name: this.fileTitle(file) });
             const extension = file?.name.split('.').pop()?.toLowerCase() || '';
             this.processingLocaleRequired = Boolean(file);
             this.documentIsPdf = extension === 'pdf';
             if (! this.documentIsPdf) {
                 const checkbox = this.$root.querySelector('#activity-form-structured_extraction');
                 if (checkbox) checkbox.checked = false;
             }
         },
         readMediaDuration(event, expectedType) {
             const file = event.target.files?.[0];
             if (! file) {
                 // A cleared picker. A wrong file that was just discarded keeps its message.
                 if (this.mediaTypeError === '') this.mediaCleared(expectedType);
                 return;
             }
             this.audioFileSelected = expectedType === 'audio';
             this.processingLocaleRequired = expectedType === 'audio' ? this.speechToTextEnabled : this.videoSpeechToTextEnabled;
             const extension = file.name.split('.').pop()?.toLowerCase() || '';
             const allowedExtensions = { video: ['mp4', 'webm', 'mov', 'avi'], audio: ['mp3', 'wav', 'm4a', 'aac', 'ogg'] };
             const matchesType = file.type.startsWith(`${expectedType}/`) && allowedExtensions[expectedType].includes(extension);
             const kind = this.fileKind(file);
             if (! matchesType && kind && kind !== expectedType) {
                 // A file of another kind: offer to switch the activity type instead of only refusing it.
                 this.mismatch = { file, kind };
                 this.mediaTypeError = '';
                 event.target.value = '';
                 event.target.dispatchEvent(new Event('change', { bubbles: true }));
                 return;
             }
             if (! matchesType) {
                 this.processingLocaleRequired = false;
                 this.audioFileSelected = false;
                 this.mediaDurationSeconds = null;
                 this.mediaDurationState = 'invalid_type';
                 this.mediaTypeError = expectedType;
                 // Empty the picker and tell the tile (it hears a cancelled choice and returns to its base state).
                 event.target.value = '';
                 event.target.dispatchEvent(new Event('change', { bubbles: true }));
                 return;
             }
             this.mediaTypeError = '';
             this.mismatch = null;
             this.fileChanged(expectedType, { name: this.fileTitle(file) });
             this.mediaDurationState = 'probing';
             this.mediaDurationSeconds = null;
             const objectUrl = URL.createObjectURL(file);
             const media = document.createElement(this.activityType === 'audio' ? 'audio' : 'video');
             media.preload = 'metadata';
             media.onloadedmetadata = () => {
                 const duration = Number.isFinite(media.duration) && media.duration > 0 ? Math.ceil(media.duration) : null;
                 this.mediaDurationSeconds = duration;
                 this.mediaDurationState = duration ? 'ready' : 'unavailable';
                 this.estimatedDurationMinutes = duration ? Math.ceil(duration / 60) : null;
                 this.durationAuto = Boolean(duration);
                 URL.revokeObjectURL(objectUrl);
             };
             media.onerror = () => {
                 this.mediaDurationSeconds = null;
                 this.mediaDurationState = 'unavailable';
                 URL.revokeObjectURL(objectUrl);
             };
             media.src = objectUrl;
         },
         speechToTextChanged() {
             this.processingLocaleRequired = this.activityType === 'audio' && this.audioFileSelected && this.speechToTextEnabled;
         },
         videoSpeechToTextChanged() {
             this.processingLocaleRequired = this.activityType === 'video' && this.mediaDurationState !== 'invalid_type' && this.videoSpeechToTextEnabled;
         },
         languageProfileEnabled() {
             // A Media picked from the library keeps what was already processed: no language or processing choice applies.
             // The saved file likewise: a save without a new upload processes nothing.
             if (this.libraryMedia || this.processingFixed) return false;

             return this.activityType === 'document'
                 || (this.activityType === 'audio' && this.speechToTextEnabled)
                 || (this.activityType === 'video' && this.videoSpeechToTextEnabled);
         },
         formattedMediaDuration() {
             if (! this.mediaDurationSeconds) return '—';
             const hours = Math.floor(this.mediaDurationSeconds / 3600);
             const minutes = Math.floor((this.mediaDurationSeconds % 3600) / 60);
             const seconds = this.mediaDurationSeconds % 60;
             return [
                 hours ? `${hours} {{ __('lf.LF_course_template_activity_unit_hours') }}` : '',
                 minutes ? `${minutes} {{ __('lf.LF_course_template_activity_unit_minutes') }}` : '',
                 seconds || (! hours && ! minutes) ? `${seconds} {{ __('lf.LF_course_template_activity_unit_seconds') }}` : '',
             ].filter(Boolean).join(' ');
         },
         openPreview(detail) {
             if (! ['video', 'audio'].includes(detail.kind)) {
                 window.open(detail.url, '_blank', 'noopener');
                 return;
             }
             this.preview = { name: detail.name, url: detail.url, mimeType: detail.mimeType || '', mediaType: detail.kind };
             this.previewOpen = true;
         },
         closePreview() {
             this.previewOpen = false;
             this.preview = { name: '', url: '', mimeType: '', mediaType: '' };
         },
     }"
     x-on:ui-media-preview="openPreview($event.detail)"
     x-on:change="
        if ($event.target.name === 'activity_video_file') readMediaDuration($event, 'video');
        else if ($event.target.name === 'activity_audio_file') readMediaDuration($event, 'audio');
        else if ($event.target.name === 'activity_document_file') documentFileChanged($event);
     ">
    <span hidden x-on:library-media.window="libraryChosen[$event.detail.type] = $event.detail.chosen"></span>
    <span hidden x-effect="$dispatch('activity-phase-label', phaseLabel())"></span>

    <section class="ui-activity-section">
        <fieldset class="ui-field ui-fieldset-reset" data-ui-error-for="activity_type">
            <legend class="ui-field__label">{!! $star !!}{{ __('lf.LF_course_template_activity_common_type') }}</legend>
            <div class="ui-type-grid" role="radiogroup">
                @foreach ($activityTypes as $activityTypeOption)
                    @php
                        [$typeIcon, $typeColor] = $typeCards[$activityTypeOption] ?? ['file-text', 'blue'];
                    @endphp
                    <label class="ui-type-card" x-on:click="chooseType($event, '{{ $activityTypeOption }}')">
                        <input type="radio" name="activity_type" value="{{ $activityTypeOption }}" id="activity-form-activity_type-{{ $activityTypeOption }}"
                               @if ($loop->first) required @endif @checked($selectedActivityType === $activityTypeOption)
                               x-on:change="activityType = $event.target.value; activityTypeChanged()">
                        <span class="ui-type-card__icon"><x-backend-icon :name="$typeIcon" class="ui-icon" /></span>
                        <span class="ui-type-card__text">
                            <b>{{ __('lf.LF_course_template_activity_common_type_'.$activityTypeOption) }}</b>
                            <small>{{ __('lf.LF_course_template_activity_type_hint_'.$activityTypeOption) }}</small>
                        </span>
                    </label>
                @endforeach
            </div>
            <div class="ui-banner" role="alert" x-show="pendingType" x-cloak>
                <x-backend-icon name="circle" class="ui-icon ui-banner__icon" />
                <span class="ui-banner__text" x-text="@js(__('lf.LF_activity_type_change_confirm', ['type' => '__T__', 'name' => '__N__'])).replace('__T__', typeNames[pendingType] ?? '').replace('__N__', fileNames[activityType] ?? '')"></span>
                <span class="ui-banner__actions">
                    <button type="button" class="ui-button cursor-interaction" x-on:click="pendingType = null">{{ __('lf.LF_activity_type_keep') }}</button>
                    <button type="button" class="ui-button ui-button--primary cursor-interaction" x-on:click="applyType(pendingType)">{{ __('lf.LF_activity_type_change') }}</button>
                </span>
            </div>
        </fieldset>
    </section>

    <section class="ui-activity-section">
        <div class="ui-field">
            <label class="ui-field__label" for="activity-form-title">{!! $star !!}{{ __('lf.LF_course_template_activity_common_name') }}</label>
            <input id="activity-form-title" type="text" name="title" value="{{ $formActivity?->title }}" maxlength="255" required
                   x-on:input="if ($event.isTrusted) nameAuto = false"
                   placeholder="{{ __('lf.LF_course_template_activity_placeholder_name') }}">
        </div>

        {{-- Video: an uploaded file and, when the platform allows it, speech-to-text. --}}
        <div class="ui-field" x-show="activityType === 'video'" x-cloak>
            <p class="ui-field__label" id="activity-video-label">{{ __('lf.LF_course_template_activity_common_type_video') }}</p>
            <div class="ui-banner ui-banner--info" role="alert" x-show="mismatch && activityType === 'video'" x-cloak>
                <x-backend-icon name="circle" class="ui-icon ui-banner__icon" />
                <span class="ui-banner__text" x-text="mismatch ? @js(__('lf.LF_activity_file_mismatch', ['name' => '__N__', 'kind' => '__K__', 'type' => '__T__'])).replace('__N__', mismatch.file.name).replace('__K__', (typeNames[mismatch.kind] ?? '').toLowerCase()).replace('__T__', (typeNames[activityType] ?? '').toLowerCase()) : ''"></span>
                <span class="ui-banner__actions">
                    <button type="button" class="ui-button cursor-interaction" x-on:click="dismissMismatch()">{{ __('lf.LF_activity_file_choose_other') }}</button>
                    <button type="button" class="ui-button ui-button--primary cursor-interaction" x-on:click="adoptMismatch()" x-text="mismatch ? @js(__('lf.LF_activity_file_switch_to', ['type' => '__T__'])).replace('__T__', typeNames[mismatch.kind] ?? '') : ''"></button>
                </span>
            </div>
            <x-activity-file-slot type="video" accept=".mp4,.webm,.mov,.avi,video/mp4,video/webm,video/quicktime,video/x-msvideo" :formats="['MP4', 'WEBM', 'MOV', 'AVI']" :max-size="\App\Support\UploadLimit::effectiveVideoKilobytes()"
                :current="$slotMedia('video')"
                :unavailable="($currentMedia['type'] ?? null) === 'video' && ($currentMedia['state'] ?? '') === 'unavailable'" />
            <span class="ui-field__error" role="alert" x-show="mediaDurationState === 'invalid_type' && mediaTypeError === 'video'" x-cloak>{{ __('lf.LF_course_template_activity_media_invalid_video') }}</span>
            <div class="ui-ai-status" x-show="libraryMedia" x-cloak>
                <span class="ui-ai-status__icon" aria-hidden="true"><x-backend-icon name="check" class="ui-icon" /></span>
                <span><b>{{ __('lf.LF_activity_file_reuse_title') }}</b><small>{{ __('lf.LF_media_pick_hint') }}</small></span>
            </div>
        </div>

        {{-- Video from a link. --}}
        <div class="ui-field" x-show="activityType === 'embedded_video'" x-cloak>
            <label class="ui-field__label ui-field__label--tip" for="activity-form-external_video_url"><span>{!! $star !!}{{ __('lf.LF_course_template_activity_common_external_url') }}</span>
                <x-info-tip :text="__('lf.LF_course_template_activity_url_help_embedded_video')" /></label>
            <input id="activity-form-external_video_url" type="url" name="external_video_url" value="{{ $formActivity?->external_video_url }}"
                   placeholder="{{ __('lf.LF_course_template_activity_placeholder_video_url') }}" :disabled="activityType !== 'embedded_video'" :required="activityType === 'embedded_video'"
                   x-on:input="externalUrl = $event.target.value">
            <span class="ui-field__success" x-show="urlProvider" x-cloak x-text="recognizedLabel.replace('__P__', urlProvider)"></span>
        </div>

        {{-- ADR-0035: a link to an outside platform the learner opens in a new tab; HTTPS only. --}}
        <div class="ui-field" x-show="activityType === 'external_link'" x-cloak data-activity-external-link-field>
            <label class="ui-field__label ui-field__label--tip" for="activity-form-external_link_url"><span>{!! $star !!}{{ __('lf.LF_course_template_activity_external_link_url') }}</span>
                <x-info-tip :text="__('lf.LF_course_template_activity_external_link_help')" /></label>
            <input id="activity-form-external_link_url" type="url" name="external_link_url" value="{{ $formActivity?->external_link_url }}" maxlength="1000"
                   placeholder="https://" :disabled="activityType !== 'external_link'" :required="activityType === 'external_link'">
        </div>

        {{-- A live session marks a taught, attended lesson; in class or online and the meeting link are chosen when the class is scheduled. --}}
        <div class="ui-field" x-show="activityType === 'live_class'" x-cloak>
            <span class="ui-field__hint">{{ __('lf.LF_course_template_activity_url_help_live_class') }}</span>
        </div>

        {{-- Audio: a file and optional transcription. --}}
        <div class="ui-field" x-show="activityType === 'audio'" x-cloak>
            <p class="ui-field__label" id="activity-audio-label">{{ __('lf.LF_course_template_activity_common_type_audio') }}</p>
            <div class="ui-banner ui-banner--info" role="alert" x-show="mismatch && activityType === 'audio'" x-cloak>
                <x-backend-icon name="circle" class="ui-icon ui-banner__icon" />
                <span class="ui-banner__text" x-text="mismatch ? @js(__('lf.LF_activity_file_mismatch', ['name' => '__N__', 'kind' => '__K__', 'type' => '__T__'])).replace('__N__', mismatch.file.name).replace('__K__', (typeNames[mismatch.kind] ?? '').toLowerCase()).replace('__T__', (typeNames[activityType] ?? '').toLowerCase()) : ''"></span>
                <span class="ui-banner__actions">
                    <button type="button" class="ui-button cursor-interaction" x-on:click="dismissMismatch()">{{ __('lf.LF_activity_file_choose_other') }}</button>
                    <button type="button" class="ui-button ui-button--primary cursor-interaction" x-on:click="adoptMismatch()" x-text="mismatch ? @js(__('lf.LF_activity_file_switch_to', ['type' => '__T__'])).replace('__T__', typeNames[mismatch.kind] ?? '') : ''"></button>
                </span>
            </div>
            <x-activity-file-slot type="audio" accept=".mp3,.wav,.m4a,.aac,.ogg" :formats="['MP3', 'WAV', 'M4A', 'AAC', 'OGG']"
                :current="$slotMedia('audio')"
                :unavailable="($currentMedia['type'] ?? null) === 'audio' && ($currentMedia['state'] ?? '') === 'unavailable'" />
            <span class="ui-field__error" role="alert" x-show="mediaDurationState === 'invalid_type' && mediaTypeError === 'audio'" x-cloak>{{ __('lf.LF_course_template_activity_media_invalid_audio') }}</span>
            <div class="ui-ai-status" x-show="libraryMedia" x-cloak>
                <span class="ui-ai-status__icon" aria-hidden="true"><x-backend-icon name="check" class="ui-icon" /></span>
                <span><b>{{ __('lf.LF_activity_file_reuse_title') }}</b><small>{{ __('lf.LF_media_pick_hint') }}</small></span>
            </div>
        </div>

        {{-- Document: a file and, for a PDF, structure extraction. --}}
        <div class="ui-field" x-show="activityType === 'document'" x-cloak>
            <p class="ui-field__label" id="activity-document-label">{{ __('lf.LF_course_template_activity_common_type_document') }}</p>
            <div class="ui-banner ui-banner--info" role="alert" x-show="mismatch && activityType === 'document'" x-cloak>
                <x-backend-icon name="circle" class="ui-icon ui-banner__icon" />
                <span class="ui-banner__text" x-text="mismatch ? @js(__('lf.LF_activity_file_mismatch', ['name' => '__N__', 'kind' => '__K__', 'type' => '__T__'])).replace('__N__', mismatch.file.name).replace('__K__', (typeNames[mismatch.kind] ?? '').toLowerCase()).replace('__T__', (typeNames[activityType] ?? '').toLowerCase()) : ''"></span>
                <span class="ui-banner__actions">
                    <button type="button" class="ui-button cursor-interaction" x-on:click="dismissMismatch()">{{ __('lf.LF_activity_file_choose_other') }}</button>
                    <button type="button" class="ui-button ui-button--primary cursor-interaction" x-on:click="adoptMismatch()" x-text="mismatch ? @js(__('lf.LF_activity_file_switch_to', ['type' => '__T__'])).replace('__T__', typeNames[mismatch.kind] ?? '') : ''"></button>
                </span>
            </div>
            <x-activity-file-slot type="document" accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,application/pdf" :formats="['PDF', 'DOC', 'DOCX', 'XLS', 'XLSX', 'PPT', 'PPTX', 'TXT']"
                :current="$slotMedia('document')"
                :unavailable="($currentMedia['type'] ?? null) === 'document' && ($currentMedia['state'] ?? '') === 'unavailable'" />
            <div class="ui-ai-status" x-show="libraryMedia" x-cloak>
                <span class="ui-ai-status__icon" aria-hidden="true"><x-backend-icon name="check" class="ui-icon" /></span>
                <span><b>{{ __('lf.LF_activity_file_reuse_title') }}</b><small>{{ __('lf.LF_media_pick_hint') }}</small></span>
            </div>
        </div>

        {{-- Quiz Picker Amendment: the Quiz is chosen in the picker, never typed; the hidden id is what is saved. --}}
        <div class="ui-field" x-show="activityType === 'quiz'" x-cloak data-activity-quiz-field data-ui-error-for="assessment_quiz_id"
             x-data="{ quiz: @js($activityQuiz ?? null) }"
             x-on:quiz-picked.window="if ($event.target?.closest?.('form') === $root.closest('form')) quiz = $event.detail.chosen">
            <span class="ui-field__label ui-field__label--tip"><span id="activity-form-quiz-label">{!! $star !!}{{ __('lf.LF_course_template_activity_quiz_label') }}</span>
                <x-info-tip :text="__('lf.LF_course_template_activity_quiz_hint')" /></span>
            <input type="hidden" name="assessment_quiz_id" x-bind:value="quiz ? quiz.id : ''" :disabled="activityType !== 'quiz'">
            <div class="ui-quiz-choice">
                <span x-show="quiz" x-text="quiz?.name" data-activity-quiz-name></span>
                <span class="ui-caption" x-show="! quiz">{{ __('lf.LF_course_template_activity_quiz_none') }}</span>
                <button type="button" id="activity-form-assessment_quiz_id" class="ui-button cursor-interaction" data-quiz-choose aria-describedby="activity-form-quiz-label"
                        x-on:click="$dispatch('open-quiz-picker', { chosenId: quiz?.id ?? null })">
                    <x-backend-icon name="clipboard-check" class="ui-icon" />
                    <span x-text="quiz ? @js(__('lf.LF_course_template_activity_quiz_change')) : @js(__('lf.LF_course_template_activity_quiz_choose'))"></span>
                </button>
            </div>
        </div>


        {{-- An Activity that keeps its saved file: the choices below apply to a new upload only. --}}
        <p class="ui-field__hint" x-show="processingFixed" x-cloak data-activity-processing-fixed>
            <span x-show="activityType === 'audio'">{{ __('lf.LF_activity_ai_fixed_audio') }}</span>
            <span x-show="activityType !== 'audio'">{{ __('lf.LF_activity_ai_fixed') }}</span>
        </p>

        {{-- Processing of a new upload (speech-to-text, document analysis) and the languages it reads: one card for the file type. --}}
        <section class="ui-ai-card" x-show="['video', 'audio', 'document'].includes(activityType) && ! libraryMedia && ! processingFixed" x-cloak
                 x-data="{ localeCount: @js(count($storedProcessingLocales)) }"
                 x-on:change="if ($event.target.name === 'processing_locales[]') localeCount = $root.querySelectorAll('input[name=&quot;processing_locales[]&quot;]:checked').length">
            <div class="ui-ai-card__head">
                <span class="ui-ai-card__icon" aria-hidden="true"><x-backend-icon name="sparkles" class="ui-icon" /></span>
                <div class="ui-ai-card__text">
                    <div class="ui-ai-card__title">
                        <b id="activity-ai-title-video" x-show="activityType === 'video'">{{ __('lf.LF_activity_ai_title_video') }}</b>
                        <b id="activity-ai-title-audio" x-show="activityType === 'audio'">{{ __('lf.LF_activity_ai_title_audio') }}</b>
                        <b id="activity-ai-title-document" x-show="activityType === 'document'">{{ __('lf.LF_activity_ai_title_document') }}</b>
                        @if (($videoSttQualification['code'] ?? null) === 'local_test')
                            <span class="ui-ai-card__badge ui-tip" tabindex="0" x-show="activityType === 'video'" data-tooltip="{{ __($videoSttQualification['message_key']) }}">{{ __('lf.LF_activity_ai_badge_local') }}</span>
                        @endif
                    </div>
                    <span class="ui-field__hint" x-show="activityType === 'video'">{{ __('lf.LF_activity_ai_help_video') }}</span>
                    <span class="ui-field__hint" x-show="activityType === 'audio'">{{ __('lf.LF_activity_ai_help_audio') }}</span>
                    <span class="ui-field__hint" x-show="activityType === 'document'">{{ __('lf.LF_activity_ai_help_document') }}</span>
                    @unless ($videoSttQualification['qualified'])
                        <span class="ui-field__error" x-show="activityType === 'video'">{{ __($videoSttQualification['message_key']) }}</span>
                    @endunless
                </div>
                <span class="ui-switch" x-show="activityType === 'video'">
                    <input type="hidden" name="video_speech_to_text" value="0" :disabled="activityType !== 'video'">
                    <input id="activity-form-video_speech_to_text" type="checkbox" name="video_speech_to_text" value="1" role="switch" aria-labelledby="activity-ai-title-video"
                           x-model="videoSpeechToTextEnabled" x-on:change="videoSpeechToTextChanged()"
                           :disabled="activityType !== 'video' || !videoSttQualified"
                           @disabled(! $videoSttQualification['qualified'])
                           @checked($selectedVideoSpeechToText && $videoSttQualification['qualified'])>
                    <span></span>
                </span>
                <span class="ui-switch" x-show="activityType === 'audio'">
                    <input type="hidden" name="speech_to_text" value="0" :disabled="activityType !== 'audio'">
                    <input id="activity-form-speech_to_text" type="checkbox" name="speech_to_text" value="1" role="switch" aria-labelledby="activity-ai-title-audio"
                           x-model="speechToTextEnabled" x-on:change="speechToTextChanged()"
                           :disabled="activityType !== 'audio'" @checked($storedSpeechToText)>
                    <span></span>
                </span>
            </div>

            <div class="ui-ai-card__body" x-show="languageProfileEnabled() || activityType === 'document'">
                <fieldset class="ui-field ui-fieldset-reset" x-show="languageProfileEnabled()" data-ui-error-for="processing_locales">
                    <div class="ui-ai-card__row">
                        <div class="ui-ai-card__legend">
                            <span class="ui-field__label ui-field__label--tip"><span><span class="ui-field__required" aria-hidden="true" x-show="processingLocaleRequired">*</span><span x-show="activityType === 'video'">{{ __('lf.LF_activity_ai_languages_video') }}</span><span x-show="activityType === 'audio'">{{ __('lf.LF_activity_ai_languages_audio') }}</span><span x-show="activityType === 'document'">{{ __('lf.LF_activity_ai_languages_document') }}</span></span>
                                <x-info-tip :text="__('lf.LF_activity_ai_languages_hint')" /></span>
                        </div>
                        <span class="ui-ai-card__counter" aria-live="polite" x-text="localeCount + '/3'"></span>
                    </div>
                    <div class="ui-chip-list">
                        @foreach ($localeOptions as $localeCode => $localeLabel)
                            <label class="ui-chip">
                                <input type="checkbox" name="processing_locales[]" value="{{ $localeCode }}"
                                       id="activity-form-processing_locales-{{ $localeCode }}"
                                       :disabled="!languageProfileEnabled()"
                                       @checked(in_array($localeCode, $storedProcessingLocales, true))>
                                <x-backend-icon name="check" class="ui-icon ui-chip__check" />
                                <span>{{ preg_replace('/\s*\([a-z]{2}\)$/', '', $localeLabel) }}</span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>

                <p class="ui-ai-card__note" x-show="activityType === 'document'">
                    <x-backend-icon name="circle" class="ui-icon" />
                    <span>{{ __('lf.LF_activity_ai_note_document') }}</span>
                </p>

                <label class="ui-switch-row" x-show="activityType === 'document' && documentIsPdf" x-cloak>
                    <span class="ui-switch-row__text">
                        <b>{{ __('lf.LF_course_template_activity_structured_switch') }}</b>
                        <small>{{ __('lf.LF_course_template_activity_structured_switch_help') }}</small>
                    </span>
                    <span class="ui-switch">
                        <input id="activity-form-structured_extraction" type="checkbox" name="structured_extraction" value="1" :disabled="! documentIsPdf">
                        <span></span>
                    </span>
                </label>

                <details class="ui-details">
                    <summary>{{ __('lf.LF_media_processing_details') }}</summary>
                    <div x-show="activityType === 'video'">
                <p>{{ __('lf.LF_course_template_activity_video_stt_help') }}</p>
                <p>{{ __('lf.LF_media_processing_video_short_warning') }}</p>
                <p>{{ __('lf.LF_media_processing_processing_requirements') }}</p>
                <p>{{ __('lf.LF_media_processing_video_limits', [
                    'minutes' => config('media.processing.speech_to_text.max_video_duration_seconds') / 60,
                    'gib' => config('media.processing.speech_to_text.max_video_source_bytes') / 1073741824,
                ]) }}</p>
                    </div>
                    <div x-show="activityType === 'audio'">
                <p>{{ __('lf.LF_media_processing_audio_limits', ['minutes' => config('media.processing.speech_to_text.max_duration_seconds') / 60, 'gib' => config('media.processing.speech_to_text.max_bytes') / 1073741824]) }}</p>
                <p>{{ __('lf.LF_media_processing_processing_requirements') }}</p>
                <p>{{ __('lf.LF_course_template_activity_audio_stt_on_help') }}</p>
                <p>{{ __('lf.LF_course_template_activity_audio_stt_off_help') }}</p>
                    </div>
                    <div x-show="activityType === 'document'">
                <p>{{ __('lf.LF_course_template_activity_document_limit_help', ['size' => \App\Support\UploadLimit::humanReadable(), 'pages' => config('media.processing.local_document.max_pages', 100)]) }}</p>
                <p>{{ __('lf.LF_course_template_activity_document_structured_help') }}</p>
                <p>{{ __('lf.LF_media_processing_document_limits', ['pages' => config('media.processing.structured_extraction.max_pages'), 'ocr_pages' => config('media.processing.local_document.max_pages'), 'regions' => config('media.processing.structured_extraction.max_regions_per_page'), 'total' => config('media.processing.structured_extraction.max_regions_per_document')]) }}</p>
                <p>{{ __('lf.LF_media_processing_processing_requirements') }}</p>
                    </div>
                </details>
            </div>
        </section>

        <div class="ui-field">
            <label class="ui-field__label ui-field__label--tip" for="activity-form-description"><span>{{ __('lf.LF_course_template_activity_common_description') }}</span>
                <x-info-tip :text="__('lf.LF_course_template_activity_external_link_description_help')" x-show="activityType === 'external_link'" :x-cloak="$selectedActivityType !== 'external_link'" /></label>
            <textarea id="activity-form-description" name="description" rows="4"
                      placeholder="{{ __('lf.LF_course_template_activity_placeholder_description') }}">{{ $formActivity?->description }}</textarea>
        </div>
    </section>

    @if ($selfPaced || $classSelfStudy)
        {{-- A self-paced course is learned at any time, and a self-study session has no phases
             (ADR-0022 Amendment 1.3): the choice is fixed, so the field is not shown. --}}
        <input type="hidden" name="learning_phases_present" value="1">
        <input type="hidden" name="learning_phases[]" value="anytime">
    @else
    <section class="ui-activity-section">
        {{-- ADR-0022 Amendment 1.3: in a led session every Activity belongs to exactly one part of it. --}}
        <fieldset class="ui-field ui-fieldset-reset" data-ui-error-for="learning_phases"
                  data-ui-required-group="learning_phases" data-ui-required-message="{{ __('lf.LF_course_template_activity_class_phase_one') }}"
                  x-on:change="if ($event.target.name === 'learning_phases[]') $el.querySelectorAll('[data-ui-dialog-form-error]').forEach(node => node.remove())">
            <input type="hidden" name="learning_phases_present" value="1">
            <legend class="ui-field__label">
                <span>{!! $star !!}{{ __('lf.LF_course_template_activity_class_phase') }}</span>
            </legend>
            <div class="ui-option-cards ui-option-cards--three" role="radiogroup">
                @foreach (\App\Support\CourseType::SESSION_PHASES as $phase)
                    {{-- A live class shows only its fixed part; the disabled radio is sent by the hidden field below. --}}
                    <div class="ui-option-box"
                         @if ($phase !== 'during_session') x-show="!liveLocked" @endif
                         x-bind:class="{ 'is-selected': classPhase === '{{ $phase }}' }">
                        <label class="ui-option-card">
                            <input type="radio" name="learning_phases[]" value="{{ $phase }}" id="activity-form-learning_phases-{{ $phase }}"
                                   x-model="classPhase" x-on:change="sessionPhases = [classPhase]" x-bind:disabled="liveLocked">
                            <span class="ui-option-card__dot" aria-hidden="true"></span>
                            <span><b>{{ __('lf.LF_course_template_activity_learning_availability_'.$phase) }}</b><small>{{ __('lf.LF_course_template_activity_class_phase_'.$phase.'_help') }}</small></span>
                        </label>
                    </div>
                @endforeach
            </div>
            <input type="hidden" name="learning_phases[]" value="during_session" disabled x-bind:disabled="!liveLocked">
            <div class="ui-option-cards__error" data-ui-error-slot></div>
            <span class="ui-field__hint" x-show="liveLocked" x-cloak>{{ __('lf.LF_course_template_activity_live_phase_locked') }}</span>
            <span class="ui-field__hint ui-field__hint--notice" role="status" x-show="liveLocked && liveAdjusted" x-cloak>{{ __('lf.LF_activity_live_phase_adjusted') }}</span>
        </fieldset>
    </section>
    @endif

    <section class="ui-activity-section">
        @if ($classBased)
            <div class="ui-field__label">{{ __('lf.LF_course_template_activity_class_completion_attendance_title') }}</div>
        @endif
        <div class="ui-modal__grid ui-modal__grid--pair">
            <div class="ui-field">
                <label class="ui-field__label" for="activity-form-completion_rule">{!! $star !!}{{ __('lf.LF_course_template_activity_common_completion_rule') }}</label>
                <select id="activity-form-completion_rule" name="completion_rule" required x-ref="completionRule" {!! $selectAttributes !!}
                        x-on:change="completionRuleChanged($event.target.value)">
                    <option value="">{{ $selectedActivityType ? __('lf.LF_course_template_activity_placeholder_completion_rule') : __('lf.LF_course_template_activity_common_select_type_first') }}</option>
                    @foreach ($allCompletionRules as $rule)
                        <option value="{{ $rule }}" @selected($selectedCompletionRule === $rule)
                                @disabled($selectedActivityType && ! in_array($rule, $completionRules[$selectedActivityType] ?? [], true))>{{ $completionRuleLabelsByType[$selectedActivityType][$rule] ?? $completionRuleLabels[$rule] }}</option>
                    @endforeach
                </select>
            </div>

            @unless ($classBased)
            <div class="ui-field">
                <label class="ui-field__label ui-field__label--tip" for="activity-form-estimated_duration_minutes">
                    {{ __('lf.LF_course_template_activity_common_estimated_duration_minutes') }}
                    <x-info-tip align="end" :text="__('lf.LF_course_template_activity_common_estimated_duration_help').' '.__('lf.LF_course_template_activity_media_estimated_duration_help')" />
                </label>
                <input id="activity-form-estimated_duration_minutes" type="number" min="1" step="1" name="estimated_duration_minutes"
                       x-model.number="estimatedDurationMinutes" x-on:input="durationAuto = false"
                       placeholder="{{ __('lf.LF_course_template_activity_placeholder_estimated_duration') }}">
                {{-- One line under the field: where the value came from, or what will fill it. --}}
                <span class="ui-field__hint ui-field__hint--line" aria-live="polite" x-show="durationAuto" x-cloak>
                    <span class="ui-tag-auto"><x-backend-icon name="check" class="ui-icon" />{{ __('lf.LF_activity_duration_from_file') }}<span x-show="mediaDurationSeconds" x-text="' · ' + formattedMediaDuration()"></span></span>
                </span>
                <span class="ui-field__hint ui-field__hint--line" x-show="! durationAuto && ['video', 'audio'].includes(activityType) && mediaDurationState === 'ready'" x-cloak>
                    {{ __('lf.LF_course_template_activity_media_actual_duration') }} <strong x-text="formattedMediaDuration()"></strong>
                </span>
                <span class="ui-field__hint ui-field__hint--line" x-show="['video', 'audio'].includes(activityType) && mediaDurationState === 'probing'" x-cloak>{{ __('lf.LF_course_template_activity_media_duration_probing') }}</span>
                <span class="ui-field__hint ui-field__hint--line" x-show="! durationAuto && ['video', 'audio'].includes(activityType) && mediaDurationState === 'empty'" x-cloak>{{ __('lf.LF_activity_duration_autofill_hint') }}</span>
                <span class="ui-field__hint ui-field__hint--line" x-show="['video', 'audio'].includes(activityType) && mediaDurationState === 'unavailable'" x-cloak>{{ __('lf.LF_course_template_activity_media_duration_unknown') }}</span>
            </div>
            @endunless

            <div class="ui-field" x-show="['watch_percent', 'pass'].includes(completionRule)" x-cloak>
                <label class="ui-field__label" for="activity-form-completion_threshold">{{ __('lf.LF_course_template_activity_common_completion_threshold') }}</label>
                <input id="activity-form-completion_threshold" type="number" min="1" max="100" name="completion_threshold" x-ref="completionThreshold"
                       value="{{ $formActivity?->completion_threshold }}"
                       placeholder="{{ __('lf.LF_course_template_activity_placeholder_completion_threshold_percent') }}">
            </div>
        </div>

        {{-- A class opens its content by the class schedule: no preview or unlock rule; the server sets them. --}}
        @unless ($classBased)
        <div class="ui-modal__grid ui-modal__grid--pair">
            <div class="ui-field">
                <label class="ui-field__label" for="activity-form-is_preview">{!! $star !!}{{ __('lf.LF_course_template_activity_common_preview') }}</label>
                <select id="activity-form-is_preview" name="is_preview" required {!! $selectAttributes !!}>
                    <option value="0" @selected($selectedPreview === '0')>{{ __('lf.LF_course_template_activity_common_no') }}</option>
                    <option value="1" @selected($selectedPreview === '1')>{{ __('lf.LF_course_template_activity_common_yes') }}</option>
                </select>
            </div>

            <div class="ui-field">
                <label class="ui-field__label" for="activity-form-unlock_rule">{!! $star !!}{{ __('lf.LF_course_template_activity_common_unlock_rule') }}</label>
                <select id="activity-form-unlock_rule" name="unlock_rule" required {!! $selectAttributes !!}
                        x-on:change="unlockRule = $event.target.value">
                    @foreach (['none', 'previous_activity_completed'] as $rule)
                        <option value="{{ $rule }}" @selected($selectedUnlockRule === $rule)>{{ __('lf.LF_course_template_activity_common_unlock_'.$rule) }}</option>
                    @endforeach
                </select>
            </div>

            <div class="ui-field" x-show="unlockRule === 'previous_activity_completed'" x-cloak>
                <label class="ui-field__label" for="activity-form-unlock_after_activity_id">{{ __('lf.LF_course_template_activity_common_unlock_after_activity') }}</label>
                <select id="activity-form-unlock_after_activity_id" name="unlock_after_activity_id" {!! $selectAttributes !!}>
                    <option value="">{{ __('lf.LF_course_template_activity_placeholder_prerequisite') }}</option>
                    @foreach ($prerequisiteActivities as $item)
                        <option value="{{ $item->id }}" @selected((string) $selectedPrerequisiteId === (string) $item->id)>{{ $item->title }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        @endunless

        @if ($classBased)
        {{-- ADR-0022 Amendment 1.3, Đợt 3: what the criterion applies to. "Tính vào điểm danh" exists in the
             "Trong" and "Sau" parts of a led session; the live session always counts, by the class's own policy. --}}
        <div class="ui-apply-box" data-activity-apply>
            <div class="ui-field__label">{{ __('lf.LF_course_template_activity_apply_title') }}</div>
            <label class="ui-switch-row">
                <input type="hidden" name="is_required" value="0">
                <input id="activity-form-is_required" type="checkbox" name="is_required" value="1" @checked($selectedRequired === '1')>
                <span class="ui-switch-row__text">
                    <b>{{ __('lf.LF_course_template_activity_apply_completion') }}</b>
                    <small>{{ __('lf.LF_course_template_activity_apply_completion_help') }}</small>
                </span>
            </label>
            @if ($classSelfStudy)
            {{-- A self-study session has no parts: every ticked Activity must be done before the session ends (Đợt 4, Bước 3). --}}
            <label class="ui-switch-row" data-activity-attendance>
                <input type="hidden" name="counts_for_attendance" value="0">
                <input id="activity-form-counts_for_attendance" type="checkbox" name="counts_for_attendance" value="1" x-model="countsForAttendance">
                <span class="ui-switch-row__text">
                    <b>{{ __('lf.LF_course_template_activity_apply_attendance') }}</b>
                    <small>{{ __('lf.LF_course_template_activity_apply_attendance_self_study_help') }}</small>
                </span>
            </label>
            @else
            <label class="ui-switch-row" x-show="!liveLocked && classPhase !== 'before_session'" x-cloak data-activity-attendance>
                <input type="hidden" name="counts_for_attendance" value="0">
                <input id="activity-form-counts_for_attendance" type="checkbox" name="counts_for_attendance" value="1" x-model="countsForAttendance">
                <span class="ui-switch-row__text">
                    <b>{{ __('lf.LF_course_template_activity_apply_attendance') }}</b>
                    <small x-show="classPhase !== 'after_session'">{{ __('lf.LF_course_template_activity_apply_attendance_during_help') }}</small>
                    <small x-show="classPhase === 'after_session'" x-cloak>{{ __('lf.LF_course_template_activity_apply_attendance_after_help') }}</small>
                </span>
            </label>
            <label class="ui-switch-row is-locked" x-show="liveLocked" x-cloak data-activity-attendance-live>
                <input type="checkbox" checked disabled>
                <span class="ui-switch-row__text">
                    <b>{{ __('lf.LF_course_template_activity_apply_attendance') }}</b>
                    <small>{{ __('lf.LF_course_template_activity_apply_attendance_live_help') }}</small>
                </span>
            </label>
            @endif
        </div>
        @else
        <label class="ui-switch-row ui-switch-row--boxed">
            <span class="ui-switch-row__text">
                <b>{{ __('lf.LF_course_template_activity_common_required') }}</b>
                <small>{{ __('lf.LF_course_template_activity_required_help') }}</small>
            </span>
            <span class="ui-switch">
                <input type="hidden" name="is_required" value="0">
                <input id="activity-form-is_required" type="checkbox" name="is_required" value="1" @checked($selectedRequired === '1')>
                <span></span>
            </span>
        </label>
        @endif
    </section>

    <x-media-preview-modal ui-kit id="activity-form-preview-title" show="previewOpen" close="closePreview()" title="preview.name" compact="false">
        <template x-if="previewOpen && preview.mediaType === 'video'">
            <video controls preload="metadata" autoplay x-bind:src="preview.url"></video>
        </template>
        <template x-if="previewOpen && preview.mediaType === 'audio'">
            <audio controls preload="metadata" autoplay x-bind:src="preview.url"></audio>
        </template>
    </x-media-preview-modal>
</div>
