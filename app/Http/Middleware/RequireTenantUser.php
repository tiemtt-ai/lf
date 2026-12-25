<?php

namespace App\Http\Middleware;

use App\Support\LoginDoor;
use App\Support\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class RequireTenantUser
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return redirect()->route('login');
        }

        $tenant = TenantContext::customer();

        if (! $tenant) {
            abort(404, 'Tenant not found.');
        }

        if ((int) $user->customer_id !== (int) $tenant->id) {
            abort(403, __('lf.LF_auth_error_other_tenant'));
        }

        if ($user->status !== 'active') {
            return $this->turnAway($request, $user->role);
        }

        return $next($request);
    }

    /**
     * An account locked while signed in is signed out and told so at its own door. A background request only gets the 403:
     * the message then shows on the next page the person opens.
     */
    private function turnAway(Request $request, ?string $role): Response
    {
        $message = __('lf.LF_auth_error_account_locked');
        abort_if($request->expectsJson() || $request->ajax(), 403, $message);

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->to(LoginDoor::urlForRole($role))->withErrors(['email' => $message]);
    }
}
