<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** One set of input rules for every form that writes an account: Người dùng, Tài khoản của tôi, teacher and student profile. */
final class AccountRules
{
    public const ROLES = ['customer_admin', 'teacher', 'student'];

    /** An email is stored in lower case whichever form it came from, so no form refuses what another one accepted. */
    public static function normalize(Request $request): void
    {
        $email = $request->input('email');
        if (is_string($email)) {
            $request->merge(['email' => mb_strtolower(trim($email))]);
        }
    }

    /** @return array<string, list<mixed>> name, phone, birth date and gender */
    public static function profile(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'date_of_birth' => ['nullable', 'date', 'before_or_equal:today'],
            'gender' => ['nullable', 'in:male,female,other'],
        ];
    }

    /** @return list<mixed> */
    public static function email(?int $ignoreId = null): array
    {
        return ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($ignoreId)];
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return [
            'date_of_birth.before_or_equal' => __('lf.LF_account_error_birth_future'),
            'email.unique' => __('lf.LF_account_error_email_taken'),
        ];
    }
}
