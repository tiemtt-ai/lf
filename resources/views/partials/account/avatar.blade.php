{{--
    Ảnh đại diện on a profile page (ADR-0044): $part 'photo' is the photo (opens it full size, D6) or the initials;
    $part 'controls' is Đổi ảnh / Gỡ ảnh with the help line and the dialogs. Both sit inside one [data-avatar-editor]
    element of the page. $user, $updateUrl, $destroyUrl; $variant: 'student' (website) or 'admin' (UI Kit, admin and teacher).
--}}
@php
    $variant ??= 'admin';
    $avatarService = app(\App\Services\UserAvatarService::class);
    $customerId = (int) \App\Support\TenantContext::customerId();
    $avatar = $avatarService->current($customerId, (int) $user->id);
    $avatarUrl = $avatarService->url($customerId, (int) $user->id);
    $alt = __('lf.LF_avatar_alt', ['name' => $user->name]);
@endphp
@if ($part === 'photo')
    @php
        $initials = collect(preg_split('/\s+/u', trim((string) $user->name)) ?: [])
            ->filter()->map(fn (string $word) => mb_strtoupper(mb_substr($word, 0, 1)))->take(2)->implode('');
    @endphp
    @if ($avatarUrl)
        <button type="button" @class(['lf-avatar-photo', $class ?? null]) data-avatar-view aria-haspopup="dialog" title="{{ __('lf.LF_avatar_view') }}">
            <img src="{{ $avatarUrl }}" alt="{{ $alt }}">
            <span class="sr-only">{{ __('lf.LF_avatar_view') }}</span>
        </button>
    @else
        <span @class(['lf-avatar-photo', 'is-initials', $class ?? null]) aria-hidden="true">{{ $initials ?: '?' }}</span>
    @endif
@else
    @php
        $processing = $avatar !== null && $avatarUrl === null && $avatar->status === 'processing';
        $button = $variant === 'student' ? 'student-button is-outline lf-avatar-controls__button' : 'ui-button cursor-interaction';
        $danger = $variant === 'student' ? 'student-button is-outline lf-avatar-controls__button is-danger' : 'ui-button ui-button--danger-outline cursor-interaction';
        $confirm = $variant === 'student' ? 'student-button lf-avatar-controls__button is-danger-solid' : 'ui-button ui-button--danger-outline cursor-interaction';
        $cancel = $variant === 'student' ? 'student-button is-outline lf-avatar-controls__button' : 'ui-button cursor-interaction';
    @endphp
    <div @class(['lf-avatar-controls', 'lf-avatar-controls--'.$variant]) data-avatar-controls
         data-update-url="{{ $updateUrl }}" data-destroy-url="{{ $destroyUrl }}" data-csrf="{{ csrf_token() }}"
         data-max-bytes="{{ \App\Services\UserAvatarService::MAX_KILOBYTES * 1024 }}"
         data-extensions="{{ implode(',', \App\Services\UserAvatarService::EXTENSIONS) }}"
         data-error-type="{{ __('lf.LF_avatar_error_type') }}" data-error-size="{{ __('lf.LF_avatar_error_size') }}"
         data-error-generic="{{ __('lf.LF_avatar_error_generic') }}" data-uploading="{{ __('lf.LF_avatar_uploading') }}">
        <div class="lf-avatar-controls__actions">
            <button type="button" class="{{ $button }}" data-avatar-pick>{{ $avatar ? __('lf.LF_avatar_change') : __('lf.LF_avatar_add') }}</button>
            <input type="file" class="lf-avatar-controls__input" tabindex="-1" aria-hidden="true" data-avatar-input
                   accept=".jpg,.jpeg,.png,.webp,.heic,.heif,image/jpeg,image/png,image/webp,image/heic,image/heif">
            @if ($avatar)
                <button type="button" class="{{ $danger }}" data-avatar-remove aria-haspopup="dialog">{{ __('lf.LF_avatar_remove') }}</button>
            @endif
        </div>
        <p class="lf-avatar-controls__help">{{ $processing ? __('lf.LF_avatar_processing') : __('lf.LF_avatar_help') }}</p>
        <p class="lf-avatar-controls__status" data-avatar-status role="status" aria-live="polite" hidden></p>

        @if ($avatarUrl)
            <dialog class="lf-avatar-viewer" data-avatar-viewer aria-label="{{ $alt }}">
                <button type="button" class="lf-avatar-viewer__close" data-avatar-close aria-label="{{ __('lf.LF_avatar_close') }}">&times;</button>
                <img src="{{ $avatarUrl }}" alt="{{ $alt }}">
            </dialog>
        @endif

        @if ($avatar)
            <dialog class="lf-avatar-confirm" data-avatar-confirm aria-labelledby="avatar-confirm-text">
                <p id="avatar-confirm-text">{{ __('lf.LF_avatar_remove_confirm') }}</p>
                <div class="lf-avatar-confirm__actions">
                    <button type="button" class="{{ $cancel }}" data-avatar-cancel autofocus>{{ __('lf.LF_common_button_cancel') }}</button>
                    <button type="button" class="{{ $confirm }}" data-avatar-remove-confirm>{{ __('lf.LF_avatar_remove') }}</button>
                </div>
            </dialog>
        @endif
    </div>
@endif
