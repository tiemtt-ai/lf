<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Controllers\LiveClassAttendanceCheckInController;
use App\Http\Requests\Auth\LoginRequest;
use App\Support\AuditLog;
use App\Support\LoginDoor;
use App\Support\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AuthenticatedSessionController extends Controller
{
    public function create(Request $request): View|RedirectResponse
    {
        if (TenantContext::customerId() === null) {
            abort(404);
        }

        // The old learner link `/login?experience=student` moved to plain `/login` (ADR-0043 D6).
        if ($request->query->has('experience')) {
            return redirect()->route(LoginDoor::isBackoffice($request) ? 'admin.login' : 'login', [], 301);
        }

        if ($this->verificationReturn($request)) {
            $request->session()->now('status', __('lf.LF_auth_verify_login_first'));
        }

        return view(LoginDoor::isBackoffice($request) ? 'auth.backoffice.login' : 'auth.login');
    }

    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();

        $request->session()->regenerate();

        $user = $request->user();

        if (! in_array($user->role, ['customer_admin', 'teacher', 'student'], true)) {
            Auth::logout();

            $request->session()->invalidate();
            $request->session()->regenerateToken();

            abort(403, __('lf.LF_common_message_public_page_forbidden'));
        }

        AuditLog::record($request, (int) $user->customer_id, 'auth.login', (int) $user->id);

        // A verification link opened before signing in is finished first, whatever the role.
        if ($verificationUrl = $this->verificationReturn($request)) {
            $request->session()->forget('url.intended');

            return redirect()->to($verificationUrl);
        }

        // Either door accepts every role and redirects by role (ADR-0043 D3).
        return match ($user->role) {
            'customer_admin' => redirect()->route('admin.dashboard'),
            'teacher' => redirect()->route('teacher.dashboard'),
            // A learner lands on "Khóa học của tôi"; a phone that opened the attendance QR link before signing in goes back to it.
            'student' => redirect()->to($this->studentReturn($request) ?? route('student.courses.index')),
        };
    }

    /** Only the check-in page may be returned to, and only on the tenant that set it. */
    private function studentReturn(Request $request): ?string
    {
        $url = $request->session()->pull(LiveClassAttendanceCheckInController::RETURN_TO);
        $path = is_string($url) ? (string) parse_url($url, PHP_URL_PATH) : '';
        $host = is_string($url) ? parse_url($url, PHP_URL_HOST) : null;

        return preg_match('#^/my-courses/live-sessions/\d+/check-in$#', $path) && $host === $request->getHost() ? $url : null;
    }

    /** The verification link the sign-in page interrupted, only on the host that set it. */
    private function verificationReturn(Request $request): ?string
    {
        $url = $request->session()->get('url.intended');

        return is_string($url)
            && parse_url($url, PHP_URL_HOST) === $request->getHost()
            && preg_match('#^/verify-email/\d+/[0-9a-f]{40}$#', (string) parse_url($url, PHP_URL_PATH)) ? $url : null;
    }

    public function destroy(Request $request): RedirectResponse
    {
        $role = $request->user()?->role;

        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if (TenantContext::customerId() !== null) {
            return redirect()->to(LoginDoor::urlForRole($role));
        }

        return redirect()->route('public.home');
    }
}
