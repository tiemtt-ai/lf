@php
    $selected = count($ids);
@endphp
{{--
    Dùng chung hàng loạt (ADR-0040 D2.3, D7): turn the switch on or off for the rows checked that the user may change, or
    for every such row of the list's filters. Each choice says how many rows it touches.
--}}
<form class="ui-modal__form" method="POST" novalidate action="{{ $action }}"
      x-data="{ scope: @js($selected > 0 ? 'selected' : 'filter') }">
    @csrf
    @method('PUT')
    @foreach ($ids as $id)
        <input type="hidden" name="ids[]" value="{{ $id }}">
    @endforeach
    @foreach ($filters as $name => $value)
        <input type="hidden" name="{{ $name }}" value="{{ $value }}">
    @endforeach
    <header class="ui-modal__header">
        <div>
            <h3 id="assessment-share-dialog-title">{{ __('lf.LF_assessment_share_title') }}</h3>
            <p class="ui-caption">{{ __('lf.LF_assessment_share_switch_help') }}</p>
        </div>
        <button class="ui-modal__close cursor-interaction" type="button" data-ui-dialog-form-cancel
                aria-label="{{ __('lf.LF_common_button_close') }}">×</button>
    </header>
    <div class="ui-modal__body">
        <div class="ui-modal__grid">
            <fieldset class="ui-field ui-field--full">
                <legend class="ui-field__label">{{ __('lf.LF_assessment_share_scope') }}</legend>
                <div class="ui-framework-setup__choices">
                    <label @class(['ui-framework-setup__choice', 'cursor-interaction' => $selected > 0])>
                        <input type="radio" name="scope" value="selected" x-model="scope" @disabled($selected === 0)>
                        <span>
                            <span class="ui-framework-setup__name">{{ trans_choice('lf.LF_assessment_share_scope_selected_'.$kind, $selected, ['count' => $selected]) }}</span>
                            @if ($selected === 0)
                                <span class="ui-caption">{{ __('lf.LF_assessment_share_scope_selected_none') }}</span>
                            @endif
                        </span>
                    </label>
                    <label class="ui-framework-setup__choice cursor-interaction">
                        <input type="radio" name="scope" value="filter" x-model="scope">
                        <span>
                            <span class="ui-framework-setup__name">{{ trans_choice('lf.LF_assessment_share_scope_filter_'.$kind, $filterCount, ['count' => $filterCount]) }}</span>
                            <span class="ui-caption">{{ __('lf.LF_assessment_share_scope_filter_help') }}</span>
                        </span>
                    </label>
                </div>
            </fieldset>
            <fieldset class="ui-field ui-field--full">
                <legend class="ui-field__label">{{ __('lf.LF_assessment_share_action') }}</legend>
                <div class="ui-framework-setup__choices">
                    <label class="ui-framework-setup__choice cursor-interaction">
                        <input type="radio" name="shared" value="1" checked>
                        <span>
                            <span class="ui-framework-setup__name">{{ __('lf.LF_assessment_share_on') }}</span>
                            <span class="ui-caption">{{ __('lf.LF_assessment_share_on_help') }}</span>
                        </span>
                    </label>
                    <label class="ui-framework-setup__choice cursor-interaction">
                        <input type="radio" name="shared" value="0">
                        <span>
                            <span class="ui-framework-setup__name">{{ __('lf.LF_assessment_share_off') }}</span>
                            <span class="ui-caption">{{ __('lf.LF_assessment_share_off_help') }}</span>
                        </span>
                    </label>
                </div>
            </fieldset>
        </div>
    </div>
    <footer class="ui-modal__footer">
        <span class="ui-caption ui-field__error" role="alert" data-ui-dialog-form-feedback></span>
        <button type="button" class="ui-button cursor-interaction" data-ui-dialog-form-cancel>{{ __('lf.LF_common_button_cancel') }}</button>
        <button type="submit" class="ui-button ui-button--primary cursor-interaction" data-ui-dialog-form-submit
                :disabled="scope === 'filter' && {{ $filterCount }} === 0">
            <x-backend-icon name="check" class="ui-icon" />
            {{ __('lf.LF_common_button_confirm') }}
        </button>
    </footer>
</form>
