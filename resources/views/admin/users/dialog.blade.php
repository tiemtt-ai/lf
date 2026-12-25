{{-- Add / edit user popup for the users list. $user is null when adding; $role is the preset role (the list tab). --}}
@php
    $isEdit = $user !== null;
    $selectedRole = $isEdit ? $user->role : $role;
    $selectAttributes = 'data-ui-kit-select data-ui-empty-label="'.e(__('lf.LF_course_category_index_no_options')).'"';
@endphp
<x-ui-form-dialog :action="$isEdit ? route('admin.users.update', $user->id) : route('admin.users.store')"
                  :method="$isEdit ? 'PUT' : 'POST'"
                  :title="$isEdit ? __('lf.LF_admin_user_edit_title') : __('lf.LF_admin_user_create_'.$role)"
                  title-id="user-dialog-title">
    @if ($isEdit)<input type="hidden" name="{{ \App\Support\FormVersion::FIELD }}" value="{{ $formVersion }}">@endif
    <div class="ui-modal__grid">
        <div class="ui-field">
            <label class="ui-field__label" for="user-form-name"><span class="ui-field__required" aria-hidden="true">*</span>{{ __('lf.LF_common_label_name') }}</label>
            <input id="user-form-name" type="text" name="name" value="{{ $user?->name }}" maxlength="255" required placeholder="{{ __('lf.LF_admin_placeholder_user_name') }}">
        </div>
        <div class="ui-field">
            <label class="ui-field__label ui-field__label--tip" for="user-form-email"><span><span class="ui-field__required" aria-hidden="true">*</span>{{ __('lf.LF_common_label_email') }}</span>
                @if ($isOwnAccount)<x-info-tip :text="__('lf.LF_account_email_change_help')" />@endif</label>
            <input id="user-form-email" type="email" name="email" value="{{ $user?->email }}" maxlength="255" required placeholder="{{ __('lf.LF_admin_placeholder_user_email') }}"
                   @if ($isOwnAccount) @include('partials.account.email-confirm', ['email' => $user->email]) @endif>
        </div>
        <div class="ui-field">
            <label class="ui-field__label" for="user-form-phone">{{ __('lf.LF_common_label_phone') }}</label>
            <input id="user-form-phone" type="text" name="phone" value="{{ $user?->phone }}" maxlength="30" placeholder="{{ __('lf.LF_admin_placeholder_user_phone') }}">
        </div>
        <div class="ui-field">
            <label class="ui-field__label" for="user-form-birth">{{ __('lf.LF_common_label_date_of_birth') }}</label>
            <x-ui-date-input id="user-form-birth" name="date_of_birth" :value="$user?->date_of_birth ? \Illuminate\Support\Carbon::parse($user->date_of_birth)->format('Y-m-d') : ''" :max="now()->format('Y-m-d')" />
        </div>
        <div class="ui-field">
            <label class="ui-field__label" for="user-form-gender">{{ __('lf.LF_common_label_gender') }}</label>
            <select id="user-form-gender" name="gender" {!! $selectAttributes !!} data-ui-clear-label="{{ __('lf.LF_common_gender_common_select') }}">
                <option value="">{{ __('lf.LF_common_gender_common_select') }}</option>
                @foreach (['male' => 'LF_common_gender_common_male', 'female' => 'LF_common_gender_common_female', 'other' => 'LF_common_gender_common_other'] as $value => $key)
                    <option value="{{ $value }}" @selected($user?->gender === $value)>{{ __('lf.'.$key) }}</option>
                @endforeach
            </select>
        </div>
        <div class="ui-field">
            <label class="ui-field__label ui-field__label--tip" for="user-form-role"><span><span class="ui-field__required" aria-hidden="true">*</span>{{ __('lf.LF_common_label_role') }}</span>
                @if ($isOwnerAccount)<x-info-tip :text="__('lf.LF_admin_user_owner_role_help')" />
                @elseif ($isOwnAccount)<x-info-tip :text="__('lf.LF_admin_user_error_role_self')" />@endif</label>
            <select id="user-form-role" name="role" required {!! $selectAttributes !!}>
                @foreach (['customer_admin' => 'LF_common_role_admin_customer_admin', 'teacher' => 'LF_common_role_teacher_teacher', 'student' => 'LF_common_role_student_student'] as $value => $key)
                    {{-- Only the owner grants the admin role; the owner keeps it, and nobody changes their own role (ADR-0033 D2). --}}
                    @continue($value === 'customer_admin' && ! $mayChooseAdmin)
                    @continue($value !== $selectedRole && $isOwnAccount)
                    <option value="{{ $value }}" @selected($selectedRole === $value)>{{ __('lf.'.$key) }}</option>
                @endforeach
            </select>
        </div>
        @unless ($isEdit)
            <div class="ui-field">
                <label class="ui-field__label" for="user-form-password"><span class="ui-field__required" aria-hidden="true">*</span>{{ __('lf.LF_common_label_password') }}</label>
                <x-ui-password-input id="user-form-password" name="password" autocomplete="new-password" required placeholder="{{ __('lf.LF_admin_placeholder_user_password') }}" />
            </div>
            <div class="ui-field">
                <label class="ui-field__label" for="user-form-password-confirmation"><span class="ui-field__required" aria-hidden="true">*</span>{{ __('lf.LF_common_label_confirm_password') }}</label>
                <x-ui-password-input id="user-form-password-confirmation" name="password_confirmation" autocomplete="new-password" required placeholder="{{ __('lf.LF_admin_placeholder_user_password_confirmation') }}" />
            </div>
        @endunless
    </div>
</x-ui-form-dialog>
