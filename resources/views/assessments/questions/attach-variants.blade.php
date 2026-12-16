{{--
    Gắn câu có sẵn (ADR-0042 D3.2): lone questions of the user, of the original's type, with no group of their own and in no
    quiz draft, become equivalents of the original. Their own sharing goes; the group follows the original (D4.1).
--}}
@php
    $kind ??= 'question';
    $title = __($kind === 'passage' ? 'lf.LF_assessment_variant_passage_attach' : 'lf.LF_assessment_variant_attach');
    $lead = $kind === 'passage' ? __('lf.LF_assessment_variant_passage_attach_lead', ['room' => max(0, $room)])
        : __('lf.LF_assessment_variant_attach_lead', ['type' => __('lf.LF_assessment_question_type_'.$original->question_type), 'room' => max(0, $room)]);
@endphp
<form class="ui-modal__form" method="POST" novalidate data-modal-columns="2" action="{{ $action }}"
      x-data="{ search: '', chosen: 0, room: {{ max(0, $room) }} }">
    @csrf
    <header class="ui-modal__header">
        <div>
            <h3 id="assessment-question-dialog-title">{{ $title }}</h3>
            <p class="ui-caption">{{ $lead }}</p>
        </div>
        <button class="ui-modal__close cursor-interaction" type="button" data-ui-dialog-form-cancel aria-label="{{ __('lf.LF_common_button_close') }}">×</button>
    </header>
    <div class="ui-modal__body">
        @if ($candidates->isEmpty())
            <p class="ui-caption" role="status">{{ __($kind === 'passage' ? 'lf.LF_assessment_variant_passage_attach_empty' : 'lf.LF_assessment_variant_attach_empty') }}</p>
        @else
            <div class="ui-field">
                <label class="ui-field__label ui-sr-only" for="assessment-variant-attach-search">{{ __('lf.LF_common_button_search') }}</label>
                <input id="assessment-variant-attach-search" type="search" x-model="search" placeholder="{{ __('lf.LF_assessment_question_search_placeholder') }}">
            </div>
            <div class="ui-check-list ui-variant-attach-list" role="group" aria-label="{{ $title }}">
                @foreach ($candidates as $candidate)
                    @php $prompt = \Illuminate\Support\Str::limit((string) $candidate->prompt, 160); @endphp
                    <label class="ui-check" x-show="search === '' || @js(mb_strtolower($prompt)).includes(search.toLowerCase())">
                        <input type="checkbox" name="ids[]" value="{{ $candidate->id }}"
                               @change="chosen += $event.target.checked ? 1 : -1"
                               :disabled="!$el.checked && chosen >= room">
                        <span>{{ $prompt !== '' ? $prompt : '#'.$candidate->id }}
                            <span class="ui-caption">· {{ __('lf.LF_assessment_question_status_'.$candidate->status) }}</span></span>
                    </label>
                @endforeach
            </div>
            <p class="ui-caption ui-caption--warning">{{ __('lf.LF_assessment_variant_attach_sharing') }}</p>
        @endif
    </div>
    <footer class="ui-modal__footer">
        <span class="ui-caption ui-field__error" role="alert" data-ui-dialog-form-feedback></span>
        <button type="button" class="ui-button cursor-interaction" data-ui-dialog-form-cancel>{{ __('lf.LF_common_button_cancel') }}</button>
        @if ($candidates->isNotEmpty())
            <button type="submit" class="ui-button ui-button--primary cursor-interaction" data-ui-dialog-form-submit :disabled="chosen === 0">
                <x-backend-icon name="check" class="ui-icon" />
                {{ $title }}
            </button>
        @endif
    </footer>
</form>
