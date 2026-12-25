{{-- Logo of the tenant (ADR-0045): preview, upload and remove. The behaviour is resources/js/user-avatar.js (picture field on a page). --}}
@php
    $logoService = app(\App\Services\TenantLogoService::class);
    $logo = $logoService->current((int) $tenant->id);
    $logoReady = $logoService->image((int) $tenant->id) !== null;
@endphp
<section class="ui-dash-card ui-org-logo" aria-labelledby="organization-logo-title">
    <header class="ui-dash-card__head">
        <h2 id="organization-logo-title">{{ __('lf.LF_admin_label_tenant_logo') }}</h2>
    </header>
    <div class="ui-org-logo__body" data-avatar-editor>
        <div class="ui-org-logo__preview"><x-tenant-logo name-class="ui-org-logo__name" /></div>
        <div class="lf-avatar-controls lf-avatar-controls--admin" data-avatar-controls data-field="logo"
             data-update-url="{{ route('admin.organization.logo.update') }}" data-destroy-url="{{ route('admin.organization.logo.destroy') }}" data-csrf="{{ csrf_token() }}"
             data-max-bytes="{{ \App\Services\TenantLogoService::MAX_KILOBYTES * 1024 }}"
             data-extensions="{{ implode(',', \App\Services\TenantLogoService::EXTENSIONS) }}"
             data-error-type="{{ __('lf.LF_admin_logo_error_type') }}" data-error-size="{{ __('lf.LF_admin_logo_error_size') }}"
             data-error-generic="{{ __('lf.LF_admin_logo_error_generic') }}" data-uploading="{{ __('lf.LF_admin_logo_uploading') }}">
            <div class="lf-avatar-controls__actions">
                <button type="button" class="ui-button cursor-interaction" data-avatar-pick>{{ $logo ? __('lf.LF_admin_logo_change') : __('lf.LF_admin_logo_add') }}</button>
                <input type="file" class="lf-avatar-controls__input" tabindex="-1" aria-hidden="true" data-avatar-input
                       accept=".png,.jpg,.jpeg,.webp,image/png,image/jpeg,image/webp">
                @if ($logo)
                    <button type="button" class="ui-button ui-button--danger-outline cursor-interaction" data-avatar-remove aria-haspopup="dialog">{{ __('lf.LF_admin_logo_remove') }}</button>
                @endif
            </div>
            <p class="lf-avatar-controls__help">{{ $logo && ! $logoReady && $logo->status === 'processing' ? __('lf.LF_admin_logo_processing') : __('lf.LF_admin_logo_help') }}</p>
            <p class="lf-avatar-controls__status" data-avatar-status role="status" aria-live="polite" hidden></p>

            @if ($logo)
                <dialog class="lf-avatar-confirm" data-avatar-confirm aria-labelledby="logo-confirm-text">
                    <p id="logo-confirm-text">{{ __('lf.LF_admin_logo_remove_confirm') }}</p>
                    <div class="lf-avatar-confirm__actions">
                        <button type="button" class="ui-button cursor-interaction" data-avatar-cancel autofocus>{{ __('lf.LF_common_button_cancel') }}</button>
                        <button type="button" class="ui-button ui-button--danger-outline cursor-interaction" data-avatar-remove-confirm>{{ __('lf.LF_admin_logo_remove') }}</button>
                    </div>
                </dialog>
            @endif
        </div>
    </div>
</section>
