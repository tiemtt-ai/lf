{{-- Nói: a recording made on the page or picked as a file. --}}
@php
    // Chỉ ghi âm một lần (ADR-0036 Amendment 1.3, D10.8): one saved recording is the answer; no file to pick.
    $once = (bool) ($version->record_once ?? false);
    $locked = $once && $question->answered;
    // Thời gian chuẩn bị (D10.9): only before the first recording, and only once; a reload counts on from the server.
    $prepare = $question->prepare_seconds !== null && ! $question->answered && $question->prepare_left !== 0;
@endphp
<div class="lf-exam-recorder" data-recorder @if ($question->recording_max_seconds) data-record-max="{{ $question->recording_max_seconds }}" @endif
     @if ($once) data-record-once @endif
     @if ($prepare) data-prepare="{{ $question->prepare_seconds }}" @if ($question->prepare_left !== null) data-prepare-left="{{ $question->prepare_left }}" @endif @endif>
    <div class="lf-exam-recorder__controls">
        <button type="button" class="student-button is-small" data-record-start @if ($locked) hidden @endif
                data-label-record="{{ __('lf.LF_assessment_learner_record') }}"
                data-label-again="{{ __('lf.LF_assessment_learner_record_again') }}">{{ match (true) {
                    $prepare => __('lf.LF_assessment_learner_prepare_start'),
                    $question->answered => __('lf.LF_assessment_learner_record_again'),
                    default => __('lf.LF_assessment_learner_record'),
                } }}</button>
        <button type="button" class="student-button is-small" data-record-now hidden>{{ __('lf.LF_assessment_learner_prepare_now') }}</button>
        <button type="button" class="student-button is-outline is-small" data-record-stop hidden>{{ __('lf.LF_assessment_learner_record_stop') }}</button>
        <button type="button" class="student-button is-small" data-record-retry hidden>{{ __('lf.LF_assessment_learner_record_retry') }}</button>
        <span class="lf-exam-recorder__time" data-record-time aria-live="off" hidden>0:00</span>
        {{-- Mức âm (rà Kiểm tra 2026-12-05): shows the microphone is heard while recording. --}}
        <span class="lf-exam-recorder__level" data-record-level aria-hidden="true" hidden><span></span></span>
    </div>
    <audio class="lf-exam-media" controls data-record-preview hidden></audio>
    <p class="student-section-copy" data-record-status role="status">{{ match (true) {
        $locked => __('lf.LF_assessment_learner_record_once_done'),
        $question->answered => __('lf.LF_assessment_learner_recorded'),
        $prepare => __('lf.LF_assessment_learner_prepare_help', ['time' => sprintf('%d:%02d', intdiv($question->prepare_seconds, 60), $question->prepare_seconds % 60)]),
        default => __('lf.LF_assessment_learner_record_help'),
    } }}</p>
    <p class="student-section-copy lf-exam-recorder__quiet" data-record-quiet role="alert" hidden>{{ __('lf.LF_assessment_learner_record_quiet') }}</p>
    @if ($question->recording_max_seconds)
        <p class="student-section-copy">{{ __('lf.LF_assessment_learner_record_limit', ['time' => sprintf('%d:%02d', intdiv($question->recording_max_seconds, 60), $question->recording_max_seconds % 60)]) }}</p>
    @endif
    @if ($once)
        @unless ($locked)
            <p class="student-section-copy">{{ __('lf.LF_assessment_learner_record_once_help') }}</p>
        @endunless
    @else
        <label class="lf-exam-recorder__file">
            {{ __('lf.LF_assessment_learner_record_file') }}
            <input type="file" accept="audio/*" data-record-file>
        </label>
    @endif
</div>
