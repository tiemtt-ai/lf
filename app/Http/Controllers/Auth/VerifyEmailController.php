<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Support\AuditLog;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class VerifyEmailController extends Controller
{
    /**
     * Mark the authenticated user's email address as verified. The signature is checked here, not by the `signed`
     * middleware, so a link that cannot be used says why and what to do next.
     */
    public function __invoke(Request $request, string $id, string $hash): RedirectResponse|Response
    {
        $user = $request->user();

        if ((string) $user->getKey() !== $id) {
            return response()->view('auth.verify-email-other', [], 403);
        }

        if (! $user->hasVerifiedEmail()) {
            // Out of date, changed on the way, or sent to an email the account no longer has.
            if (! $request->hasValidSignature() || ! hash_equals(sha1($user->getEmailForVerification()), $hash)) {
                return redirect()->route('verification.notice')->with('status', 'verification-link-expired');
            }

            if ($user->markEmailAsVerified()) {
                event(new Verified($user));
                AuditLog::record($request, (int) $user->customer_id, 'auth.email_verified', (int) $user->id);
            }
        }

        return redirect()->intended(route('dashboard', absolute: false).'?verified=1');
    }
}
