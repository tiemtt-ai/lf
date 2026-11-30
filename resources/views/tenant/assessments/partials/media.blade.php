{{-- One media file of the version snapshot (question or passage). --}}
@if ($url)
    @if ($media['media_role'] === 'prompt_image')
        <img class="lf-exam-media" data-exam-media="{{ $media['media_file_id'] }}" src="{{ $url }}" alt="" loading="lazy">
    @elseif ($media['media_role'] === 'prompt_audio' && isset($listensLeft[$media['media_file_id']]))
        {{-- Số lần nghe (ADR-0036 D10.1): each play from the start is asked of the server; no skipping through. --}}
        @php $left = $listensLeft[$media['media_file_id']]; @endphp
        <div class="lf-exam-listen" data-listen="{{ $media['media_file_id'] }}">
            <audio class="lf-exam-media" data-exam-media="{{ $media['media_file_id'] }}" controls controlslist="nodownload noplaybackrate" preload="metadata" src="{{ $url }}" @if ($left === 0) data-listen-spent @endif></audio>
            <p class="student-section-copy lf-exam-listen__left" data-listen-left="{{ $left }}" aria-live="polite">{{ $left === 0 ? __('lf.LF_assessment_learner_listen_none') : trans_choice('lf.LF_assessment_learner_listen_left', $left, ['count' => $left]) }}</p>
        </div>
    @elseif ($media['media_role'] === 'prompt_audio')
        <audio class="lf-exam-media" data-exam-media="{{ $media['media_file_id'] }}" controls preload="metadata" src="{{ $url }}"></audio>
    @else
        <video class="lf-exam-media" data-exam-media="{{ $media['media_file_id'] }}" controls preload="metadata" src="{{ $url }}"></video>
    @endif
@else
    <p class="student-section-copy">{{ __('lf.LF_assessment_passage_media_processing') }}</p>
@endif
