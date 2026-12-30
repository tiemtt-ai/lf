<button type="button" @class(['cursor-interaction', 'ux-row-delete' => $rowIcon, 'ui-button ui-button--danger-outline' => ! $rowIcon]) data-ui-row-delete
        data-url="{{ route($routePrefix.'.destroy', $capture->id) }}"
        data-confirm-title="{{ __('lf.LF_assessment_capture_delete_title') }}"
        data-confirm-message="{{ __('lf.LF_assessment_capture_delete_confirm') }}"
        data-confirm-label="{{ __('lf.LF_assessment_category_bulk_delete') }}"
        @if ($rowIcon) data-tooltip="{{ __('lf.LF_assessment_category_bulk_delete') }}" aria-label="{{ __('lf.LF_assessment_category_bulk_delete') }}: {{ $capture->title }}" @endif>
    <x-backend-icon name="trash-2" class="ui-icon" />
    @unless ($rowIcon) {{ __('lf.LF_assessment_category_bulk_delete') }} @endunless
</button>
