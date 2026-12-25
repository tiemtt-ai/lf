<?php

namespace App\Http\Controllers;

use App\Support\AccountRules;
use App\Support\LoginDoor;
use App\Support\TenantContext;
use App\Support\VerificationMail;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class RoleProfileController extends Controller
{
    public function editTeacher(Request $request): View
    {
        // The teacher dashboard opens this form as a UI Kit popup (XHR); the full page stays for direct visits.
        return $this->edit('teacher', $request->ajax() ? 'teacher.profile.dialog' : 'teacher.profile.edit');
    }

    public function updateTeacher(Request $request): RedirectResponse|JsonResponse
    {
        return $this->update($request, 'teacher', 'teacher.profile.edit');
    }

    public function editTeacherPassword(Request $request): View
    {
        abort_unless($request->ajax(), 404);

        return view('partials.account.password-dialog', ['action' => route('teacher.profile.password.update')]);
    }

    public function updateTeacherPassword(Request $request): RedirectResponse|JsonResponse
    {
        return $this->updatePassword($request, 'teacher');
    }

    public function editStudent(): View
    {
        return $this->edit('student', 'tenant.profile.edit');
    }

    public function updateStudent(Request $request): RedirectResponse
    {
        return $this->update($request, 'student', 'student.profile.edit');
    }

    public function updateStudentPassword(Request $request): RedirectResponse
    {
        return $this->updatePassword($request, 'student');
    }

    private function edit(string $role, string $view): View
    {
        $user = DB::table('users')
            ->where('id', auth()->id())
            ->where('customer_id', TenantContext::customerId())
            ->where('role', $role)
            ->first();

        abort_if(! $user, 404);

        return view($view, compact('user'));
    }

    private function update(Request $request, string $role, string $route): RedirectResponse|JsonResponse
    {
        $userId = auth()->id();
        $customerId = TenantContext::customerId();

        abort_if(! $userId || ! $customerId, 404);

        AccountRules::normalize($request);
        $validated = $request->validate(
            [...AccountRules::profile(), 'email' => AccountRules::email((int) $userId)],
            AccountRules::messages()
        );

        $emailChanged = DB::transaction(function () use ($validated, $userId, $customerId, $role): bool {
            $user = DB::table('users')
                ->where('id', $userId)
                ->where('customer_id', $customerId)
                ->where('role', $role)
                ->lockForUpdate()
                ->first();

            abort_if(! $user, 404);

            // An address stored in capitals before every form lower-cased it is still the same address.
            $emailChanged = $validated['email'] !== mb_strtolower((string) $user->email);
            $attributes = [
                'name' => $validated['name'],
                'email' => $validated['email'],
                'phone' => $validated['phone'] ?? null,
                'date_of_birth' => $validated['date_of_birth'] ?? null,
                'gender' => $validated['gender'] ?? null,
                'email_verified_at' => $emailChanged ? null : $user->email_verified_at,
                'updated_at' => now(),
            ];

            DB::table('users')
                ->where('id', $userId)
                ->where('customer_id', $customerId)
                ->where('role', $role)
                ->update($attributes);

            return $emailChanged;
        });

        $message = __('lf.LF_admin_message_my_account_updated');
        if ($emailChanged) {
            // Until the new email is verified every page leads here, so go here at once and say why.
            session()->flash('status', VerificationMail::sendAfterChange((int) $customerId, (int) $userId));

            return $request->expectsJson()
                ? response()->json(['message' => $message, 'redirect' => route('verification.notice')])
                : redirect()->route('verification.notice');
        }

        if ($request->expectsJson()) {
            session()->flash('success', $message);

            return response()->json(['message' => $message, 'redirect' => $role === 'teacher' && $request->input('return') !== 'page' ? route('teacher.dashboard') : route($route)]);
        }

        return redirect()
            ->route($route)
            ->with('profile_success', $message);
    }

    private function updatePassword(Request $request, string $role): RedirectResponse|JsonResponse
    {
        $userId = auth()->id();
        $customerId = TenantContext::customerId();

        abort_if(! $userId || ! $customerId, 404);

        $user = DB::table('users')
            ->where('id', $userId)
            ->where('customer_id', $customerId)
            ->where('role', $role)
            ->first();

        abort_if(! $user, 404);

        $validated = $request->validateWithBag('updatePassword', [
            'current_password' => ['required', 'current_password'],
            'password' => [
                'required',
                Password::defaults(),
                'confirmed',
                function (string $attribute, mixed $value, \Closure $fail) use ($user): void {
                    if (Hash::check($value, $user->password)) {
                        $fail(__('lf.LF_account_error_password_same'));
                    }
                },
            ],
        ]);

        DB::transaction(function () use ($validated, $userId, $customerId, $role): void {
            $user = DB::table('users')
                ->where('id', $userId)
                ->where('customer_id', $customerId)
                ->where('role', $role)
                ->lockForUpdate()
                ->first();

            abort_if(! $user, 404);

            DB::table('users')
                ->where('id', $userId)
                ->where('customer_id', $customerId)
                ->where('role', $role)
                ->update([
                    'password' => Hash::make($validated['password']),
                    'updated_at' => now(),
                ]);
        });

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($request->expectsJson()) {
            $message = __('lf.LF_auth_message_password_changed_login_again');
            session()->flash('status', $message);

            return response()->json(['message' => $message, 'redirect' => LoginDoor::urlForRole($role)]);
        }

        return redirect()
            ->to(LoginDoor::urlForRole($role))
            ->with('status', __('lf.LF_auth_message_password_changed_login_again'));
    }
}
