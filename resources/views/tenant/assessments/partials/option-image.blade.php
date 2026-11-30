{{-- The image of one choice (ADR-0036 D7), when the version froze one and the file is still ready. --}}
@php $optionImage = isset($option['media']['media_file_id']) ? ($mediaUrls[$option['media']['media_file_id']] ?? null) : null; @endphp
@if ($optionImage)
    <img class="lf-exam-option__image" src="{{ $optionImage }}" alt="{{ __('lf.LF_assessment_question_choice_image') }} {{ $option['label'] }}" loading="lazy">
@endif
