<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Support\AccountRules;
use App\Support\LoginDoor;
use App\Support\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PasswordResetLinkController extends Controller
{
    /**
     * Display the password reset link request view.
     */
    public function create(Request $request): View
    {
        abort_if(TenantContext::customerId() === null, 404);

        return view(LoginDoor::isBackoffice($request) ? 'auth.backoffice.forgot-password' : 'auth.forgot-password');
    }

    /**
     * Handle an incoming password reset link request.
     *
     * @throws ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        AccountRules::normalize($request);
        $request->validate([
            'email' => ['required', 'email'],
        ]);

        $customerId = TenantContext::customerId();

        abort_if($customerId === null, 404);

        $credentials = [
            'email' => $request->string('email')->toString(),
            'customer_id' => $customerId,
            'status' => 'active',
        ];

        // After the answer has gone out: neither its time nor a failing mail server tells whether the email has an account.
        defer(fn () => rescue(fn () => Password::sendResetLink($credentials)));

        return back()->with('status', __('passwords.sent'));
    }
}
