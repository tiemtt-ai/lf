<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\AccountRules;
use App\Support\AuditLog;
use App\Support\LoginDoor;
use App\Support\TenantContext;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class NewPasswordController extends Controller
{
    /**
     * Display the password reset view.
     */
    public function create(Request $request): View
    {
        abort_if(TenantContext::customerId() === null, 404);

        return view(
            LoginDoor::isBackoffice($request) ? 'auth.backoffice.reset-password' : 'auth.reset-password',
            ['request' => $request]
        );
    }

    /**
     * Handle an incoming new password request.
     *
     * @throws ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        AccountRules::normalize($request);
        $request->validate([
            'token' => ['required'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ]);

        $customerId = TenantContext::customerId();

        abort_if($customerId === null, 404);

        $role = null;

        $status = Password::reset(
            [
                ...$request->only('email', 'password', 'password_confirmation', 'token'),
                'customer_id' => $customerId,
                'status' => 'active',
            ],
            function (User $user) use ($request, &$role) {
                $role = $user->role;

                $user->forceFill([
                    'password' => Hash::make($request->password),
                    'remember_token' => Str::random(60),
                ])->save();

                event(new PasswordReset($user));

                AuditLog::record($request, (int) $user->customer_id, 'auth.password_reset', (int) $user->id);
            }
        );

        if ($status === Password::INVALID_USER) {
            $status = Password::INVALID_TOKEN;
        }

        return $status == Password::PASSWORD_RESET
                    ? redirect()->to(LoginDoor::urlForRole($role))->with('status', __($status))
                    : back()->withInput($request->only('email'))
                        ->withErrors(['email' => __($status)]);
    }
}
