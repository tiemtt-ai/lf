<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Two login doors on a tenant domain, one authentication mechanism (ADR-0043).
 * `/login` is the learner door in the tenant-website look; `/admin/login` is the
 * back office door for customer_admin and teacher. Either door accepts every role
 * and redirects by role; the door only decides the look.
 */
final class LoginDoor
{
    /** Route names that render the back office look. */
    private const BACKOFFICE_ROUTES = ['admin.login', 'admin.password.request', 'admin.password.reset'];

    public static function isBackoffice(Request $request): bool
    {
        return $request->routeIs(...self::BACKOFFICE_ROUTES);
    }

    public static function isBackofficeRole(?string $role): bool
    {
        return in_array($role, ['customer_admin', 'teacher'], true);
    }

    public static function urlForRole(?string $role): string
    {
        return self::isBackofficeRole($role) ? route('admin.login') : route('login');
    }

    /** Guests sent to log in from back office pages use the back office door. */
    public static function urlForGuest(Request $request): string
    {
        return $request->routeIs('admin.*', 'teacher.*') ? route('admin.login') : route('login');
    }
}
