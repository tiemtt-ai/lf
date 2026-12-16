<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Controllers\LiveClassAttendanceCheckInController;
use App\Http\Requests\Auth\LoginRequest;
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

        return view(LoginDoor::isBackoffice($request) ? 'auth.backoffice.login' : 'auth.login');
    }

    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();

        $request->session()->regenerate();

        $user = $request->user();

        if ($user->status !== 'active') {
            Auth::logout();

            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return back()->withErrors([
                'email' => 'User is not active.',
            ]);
        }

        if ($user->customer_id != TenantContext::customerId()) {
            Auth::logout();

            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return back()->withErrors([
                'email' => 'This account does not belong to this tenant.',
            ]);
        }

        if (! in_array($user->role, ['customer_admin', 'teacher', 'student'], true)) {
            Auth::logout();

            $request->session()->invalidate();
            $request->session()->regenerateToken();

            abort(403, 'You do not have permission to access this application.');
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
