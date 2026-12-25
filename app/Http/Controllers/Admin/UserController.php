<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AccountCommitments;
use App\Services\TenantOwner;
use App\Support\AccountRules;
use App\Support\AuditLog;
use App\Support\FormVersion;
use App\Support\LikePattern;
use App\Support\TenantContext;
use App\Support\VerificationMail;
use App\Support\XlsxDownload;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class UserController extends Controller
{
    public function __construct(
        private readonly TenantOwner $owner,
        private readonly AccountCommitments $commitments,
    ) {}

    public function index(Request $request)
    {
        [$role, $keyword, $status] = $this->listFilters($request);
        $customerId = TenantContext::customerId();

        $roleCounts = DB::table('users')
            ->where('customer_id', $customerId)
            ->whereIn('role', AccountRules::ROLES)
            ->select('role', DB::raw('COUNT(*) as aggregate'))
            ->groupBy('role')
            ->pluck('aggregate', 'role');

        $users = $this->listQuery($customerId, $role, $keyword, $status)
            ->paginate(10)
            ->withQueryString();

        // Only the owner touches another admin's account (ADR-0033 D2).
        $isOwner = $this->owner->is($request->user());

        return view('admin.users.index', [
            'users' => $users,
            'role' => $role,
            'roleCounts' => $roleCounts,
            'keyword' => $keyword,
            'status' => $status,
            'ownerId' => $this->owner->id((int) $customerId),
            'isOwner' => $isOwner,
            'manageableIds' => $users->getCollection()
                ->filter(fn (object $user): bool => $this->owner->mayManage($request->user(), $user, $isOwner))
                ->map(fn (object $user): int => (int) $user->id)->values()->all(),
            // Named in the question before a teacher is locked: these classes need another teacher.
            'classesOfTeacher' => $role === 'teacher'
                ? $this->commitments->classesOf((int) $customerId, $users->getCollection()->map(fn (object $user): int => (int) $user->id)->all())
                : collect(),
        ]);
    }

    /** The list as .xlsx: the role tab and filters on screen, every page, this tenant only. */
    public function export(Request $request)
    {
        [$role, $keyword, $status] = $this->listFilters($request);
        $roleLabels = [
            'customer_admin' => __('lf.LF_common_role_admin_customer_admin'),
            'teacher' => __('lf.LF_common_role_teacher_teacher'),
            'student' => __('lf.LF_common_role_student_student'),
        ];

        $users = $this->listQuery(TenantContext::customerId(), $role, $keyword, $status)
            ->limit(XlsxDownload::MAX_ROWS)
            ->get(['name', 'email', 'phone', 'date_of_birth', 'role', 'status', 'created_at']);

        return XlsxDownload::response(
            [
                __('lf.table_no'), __('lf.LF_common_label_name'), __('lf.LF_common_label_email'),
                __('lf.LF_common_label_phone'), __('lf.LF_export_col_date_of_birth'), __('lf.LF_common_label_role'),
                __('lf.LF_common_label_common_status'), __('lf.LF_export_col_created_at'),
            ],
            $users->values()->map(fn (object $user, int $index) => [
                $index + 1, $user->name, $user->email, $user->phone, XlsxDownload::date($user->date_of_birth),
                $roleLabels[$user->role] ?? $user->role,
                __($user->status === 'active' ? 'lf.LF_common_status_common_active' : 'lf.LF_admin_user_status_locked'),
                XlsxDownload::dateTime($user->created_at),
            ]),
            __('lf.LF_export_file_users').'-'.$role,
            $roleLabels[$role],
        );
    }

    /** @return array{0: string, 1: string, 2: ?string} role, keyword, status */
    private function listFilters(Request $request): array
    {
        // Without a role the list opens on the first tab, Học viên.
        $role = in_array($request->query('role'), AccountRules::ROLES, true) ? $request->query('role') : 'student';
        $status = in_array($request->query('status'), ['active', 'inactive'], true) ? $request->query('status') : null;

        $keyword = $request->query('keyword');

        return [$role, is_string($keyword) ? trim($keyword) : '', $status];
    }

    private function listQuery(?int $customerId, string $role, string $keyword, ?string $status)
    {
        return DB::table('users')
            ->where('customer_id', $customerId)
            ->where('role', $role)
            ->when($keyword !== '', function ($query) use ($keyword): void {
                $like = LikePattern::contains($keyword);
                $query->where(function ($query) use ($like): void {
                    $query
                        ->where('name', 'like', $like)
                        ->orWhere('email', 'like', $like)
                        ->orWhere('phone', 'like', $like);
                });
            })
            ->when($status, fn ($query) => $query->where('status', $status))
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }

    public function create(Request $request)
    {
        $role = in_array($request->query('role'), AccountRules::ROLES, true)
            ? $request->query('role')
            : 'student';
        $isOwner = $this->owner->is($request->user());
        abort_if($role === 'customer_admin' && ! $isOwner, 403, __('lf.LF_admin_user_error_owner_only'));

        // The form is a popup of the users list (XHR); a direct visit lands on the list.
        if (! $request->ajax()) {
            return $this->toList($role);
        }

        return view('admin.users.dialog', [
            'role' => $role, 'user' => null, 'mayChooseAdmin' => $isOwner, 'isOwnerAccount' => false, 'isOwnAccount' => false,
        ]);
    }

    public function store(Request $request)
    {
        AccountRules::normalize($request);
        $request->validate([
            ...AccountRules::profile(),
            'email' => AccountRules::email(),
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
            'role' => ['required', 'in:'.implode(',', AccountRules::ROLES)],
        ], AccountRules::messages());

        $customerId = TenantContext::customerId();
        $this->ensureMayGrantAdmin($request, null);

        DB::transaction(function () use ($request, $customerId): void {
            $userId = DB::table('users')->insertGetId([
                'customer_id' => $customerId,
                'name' => $request->name,
                'email' => $request->email,
                'phone' => $request->phone,
                'date_of_birth' => $request->date_of_birth,
                'gender' => $request->gender,
                'password' => Hash::make($request->password),
                'role' => $request->role,
                'status' => 'active',
                'email_verified_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $user = DB::table('users')->where('id', $userId)->first();

            AuditLog::record(
                $request,
                $customerId,
                'user.created',
                $userId,
                after: $this->auditFields($user)
            );
            // A tenant without an owner yet takes its first admin.
            $this->owner->id($customerId);
        });

        return $this->saved($request, __('lf.LF_admin_user_message_created'), $request->role, 201);
    }

    public function edit(Request $request, $id)
    {
        $user = DB::table('users')
            ->where('customer_id', TenantContext::customerId())
            ->where('id', $id)
            ->first();

        abort_if(! $user, 404);
        $this->ensureMayManage($request, $user);
        if (! $request->ajax()) {
            return $this->toList($user->role);
        }

        return view('admin.users.dialog', [
            'user' => $user, 'role' => $user->role,
            'formVersion' => FormVersion::of($this->formFields($user)),
            'isOwnAccount' => (int) $user->id === (int) $request->user()->id,
            'mayChooseAdmin' => $this->owner->is($request->user()) || $user->role === 'customer_admin',
            // The owner is never demoted, not even by themself.
            'isOwnerAccount' => $this->owner->id((int) $user->customer_id) === (int) $user->id,
        ]);
    }

    public function editPassword(Request $request, $id)
    {
        abort_unless($request->ajax(), 404);

        $user = DB::table('users')
            ->where('customer_id', TenantContext::customerId())
            ->where('id', $id)
            ->first();

        abort_if(! $user, 404);
        $this->ensureMayManage($request, $user);

        return view('admin.users.password-dialog', ['user' => $user]);
    }

    public function update(Request $request, $id)
    {
        if ($request->boolean('password_reset')) {
            return $this->resetPassword($request, $id);
        }

        AccountRules::normalize($request);
        $validated = $request->validate([
            ...AccountRules::profile(),
            'email' => AccountRules::email((int) $id),
            'role' => ['required', 'in:'.implode(',', AccountRules::ROLES)],
        ], AccountRules::messages());

        $customerId = TenantContext::customerId();
        $isOwnAccount = (int) $id === (int) $request->user()->id;

        $emailChanged = DB::transaction(function () use ($request, $validated, $id, $customerId, $isOwnAccount): bool {
            $this->lockTenant($customerId);

            $user = DB::table('users')
                ->where('customer_id', $customerId)
                ->where('id', $id)
                ->lockForUpdate()
                ->first();

            abort_if(! $user, 404);
            $this->ensureMayManage($request, $user);
            if (FormVersion::isStale($request->input(FormVersion::FIELD), $this->formFields($user))) {
                throw ValidationException::withMessages([FormVersion::FIELD => __('lf.LF_admin_user_error_stale')]);
            }
            $this->ensureMayGrantAdmin($request, $user);
            if ($validated['role'] !== $user->role) {
                $this->ensureMayLeaveRole($user, $customerId, $isOwnAccount);
            }

            $before = $this->auditFields($user);
            // An address stored in capitals before every form lower-cased it is still the same address.
            $emailChanged = $validated['email'] !== mb_strtolower((string) $user->email);
            $attributes = [
                'name' => $validated['name'],
                'email' => $validated['email'],
                'phone' => $validated['phone'] ?? null,
                'date_of_birth' => $validated['date_of_birth'] ?? null,
                'gender' => $validated['gender'] ?? null,
                'role' => $validated['role'],
                // An admin vouches for the email they give somebody else (as when the account is created); their own new
                // email has to be verified.
                'email_verified_at' => match (true) {
                    ! $emailChanged => $user->email_verified_at,
                    $isOwnAccount => null,
                    default => now(),
                },
                'updated_at' => now(),
            ];
            // The permission group only means something for a teacher (saas_teacher_permission_groups § Column On users).
            if ($validated['role'] !== 'teacher') {
                $attributes['teacher_permission_group_id'] = null;
            }

            DB::table('users')
                ->where('id', $id)
                ->where('customer_id', $customerId)
                ->update($attributes);

            $updatedUser = DB::table('users')
                ->where('id', $id)
                ->where('customer_id', $customerId)
                ->first();

            AuditLog::record(
                $request,
                $customerId,
                'user.updated',
                (int) $id,
                $before,
                $this->auditFields($updatedUser)
            );

            if ($user->role !== $updatedUser->role) {
                AuditLog::record(
                    $request,
                    $customerId,
                    'user.role_changed',
                    (int) $id,
                    ['role' => $user->role],
                    ['role' => $updatedUser->role]
                );
            }

            return $emailChanged;
        });

        if ($emailChanged && $isOwnAccount) {
            $status = VerificationMail::sendAfterChange((int) $customerId, (int) $id);
            session()->flash('status', $status);

            return $request->expectsJson()
                ? response()->json(['message' => __('lf.LF_admin_user_message_updated'), 'redirect' => route('verification.notice')])
                : redirect()->route('verification.notice');
        }

        return $this->saved($request, __('lf.LF_admin_user_message_updated'), $validated['role']);
    }

    private function resetPassword(Request $request, $id)
    {
        $customerId = TenantContext::customerId();
        $user = DB::table('users')
            ->where('customer_id', $customerId)
            ->where('id', $id)
            ->first();

        abort_if(! $user, 404);
        $this->ensureMayManage($request, $user);

        $isOwnAccount = (int) $user->id === (int) auth()->id();
        $passwordRules = ['required', 'confirmed', Password::defaults()];

        if ($isOwnAccount) {
            $passwordRules[] = function (string $attribute, mixed $value, \Closure $fail) use ($user): void {
                if (Hash::check($value, $user->password)) {
                    $fail(__('lf.LF_account_error_password_same'));
                }
            };
        }

        $rules = [
            'password' => $passwordRules,
        ];

        if ($isOwnAccount) {
            $rules['current_password'] = ['required', 'current_password'];
        }

        $validated = $request->validateWithBag('resetPassword', $rules);

        DB::transaction(function () use ($request, $validated, $id, $customerId, $isOwnAccount): void {
            $this->lockTenant($customerId);

            $user = DB::table('users')
                ->where('customer_id', $customerId)
                ->where('id', $id)
                ->lockForUpdate()
                ->first();

            abort_if(! $user, 404);

            abort_if($isOwnAccount !== ((int) $user->id === (int) auth()->id()), 403);

            $before = $this->auditFields($user);

            DB::table('users')
                ->where('id', $id)
                ->where('customer_id', $customerId)
                ->update([
                    'password' => Hash::make($validated['password']),
                    // With the new password every open session of the account ends (AuthenticateSession); this ends
                    // the remembered ones.
                    'remember_token' => Str::random(60),
                    'updated_at' => now(),
                ]);

            $updatedUser = DB::table('users')
                ->where('id', $id)
                ->where('customer_id', $customerId)
                ->first();

            AuditLog::record(
                $request,
                $customerId,
                'user.password_reset',
                (int) $id,
                $before,
                $this->auditFields($updatedUser)
            );
        });

        if ($isOwnAccount) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if ($request->expectsJson()) {
                $message = __('lf.LF_auth_message_password_changed_login_again');
                session()->flash('status', $message);

                return response()->json(['message' => $message, 'redirect' => route('admin.login')]);
            }

            return redirect()
                ->route('admin.login')
                ->with('status', __('lf.LF_auth_message_password_changed_login_again'));
        }

        return $this->saved($request, __('lf.LF_admin_user_message_password_reset'), $user->role);
    }

    /** Locks or unlocks an account. The wanted status is sent, so a page left open never turns the switch the wrong way. */
    public function toggleStatus(Request $request, $id)
    {
        $status = $request->validate(['status' => ['required', 'in:active,inactive']])['status'];
        $customerId = TenantContext::customerId();

        $error = DB::transaction(function () use ($request, $id, $customerId, $status): ?string {
            $this->lockTenant($customerId);

            $user = DB::table('users')
                ->where('customer_id', $customerId)
                ->where('id', $id)
                ->lockForUpdate()
                ->first();

            abort_if(! $user, 404);
            $this->ensureMayManage($request, $user);

            if ($user->status === $status) {
                return null;
            }
            if ($status === 'inactive') {
                $error = match (true) {
                    $this->owner->id($customerId) === (int) $user->id => 'LF_admin_user_error_lock_owner',
                    (int) $user->id === (int) $request->user()->id => 'LF_admin_user_error_lock_self',
                    $this->isLastActiveCustomerAdmin($user, $customerId) => 'LF_admin_user_error_last_admin',
                    default => null,
                };
                if ($error !== null) {
                    return $error;
                }
            }

            DB::table('users')
                ->where('id', $id)
                ->where('customer_id', $customerId)
                ->update([
                    'status' => $status,
                    'updated_at' => now(),
                ]);

            AuditLog::record(
                $request,
                $customerId,
                'user.status_toggled',
                (int) $id,
                ['status' => $user->status],
                ['status' => $status]
            );

            return null;
        });

        return $error !== null
            ? back()->withErrors(['status' => __('lf.'.$error)])
            : back()->with('success', __($status === 'active' ? 'lf.LF_admin_user_message_unlocked' : 'lf.LF_admin_user_message_locked'));
    }

    /** Hands the owner role to another active admin (ADR-0033 D2): the owner only, after a confirmation. */
    public function transferOwnership(Request $request, $id)
    {
        $customerId = TenantContext::customerId();
        abort_unless($this->owner->is($request->user()), 403, __('lf.LF_admin_user_error_owner_only'));

        $done = DB::transaction(function () use ($request, $id, $customerId): bool {
            $this->lockTenant($customerId);
            // Asked again under the lock: two transfers sent together must not both run as the owner.
            abort_unless($this->owner->is($request->user()), 403, __('lf.LF_admin_user_error_owner_only'));

            return $this->owner->transfer($request, $customerId, (int) $id);
        });

        return $done
            ? redirect()->route('admin.users.index', ['role' => 'customer_admin'])->with('success', __('lf.LF_admin_user_owner_transferred'))
            : back()->withErrors(['owner' => __('lf.LF_admin_user_error_owner_target')]);
    }

    /** Another admin's account is the owner's alone (ADR-0033 D2). */
    private function ensureMayManage(Request $request, object $target): void
    {
        abort_unless($this->owner->mayManage($request->user(), $target), 403, __('lf.LF_admin_user_error_owner_only'));
    }

    /** Creating an admin, or promoting someone to admin, is the owner's alone (ADR-0033 D2). */
    private function ensureMayGrantAdmin(Request $request, ?object $target): void
    {
        $grants = $request->role === 'customer_admin' && ($target === null || $target->role !== 'customer_admin');
        if ($grants && ! $this->owner->is($request->user())) {
            throw ValidationException::withMessages(['role' => __('lf.LF_admin_user_error_owner_only')]);
        }
    }

    /**
     * The owner stays an admin, nobody changes their own role, and an account still tied to classes or enrollments keeps
     * the role those need.
     */
    private function ensureMayLeaveRole(object $user, int $customerId, bool $isOwnAccount): void
    {
        $message = match (true) {
            $this->owner->id($customerId) === (int) $user->id => __('lf.LF_admin_user_error_owner_demote'),
            $isOwnAccount => __('lf.LF_admin_user_error_role_self'),
            $this->isLastActiveCustomerAdmin($user, $customerId) => __('lf.LF_admin_user_error_last_admin'),
            default => null,
        };
        if ($message === null && $user->role === 'teacher') {
            $classes = $this->commitments->classesOf($customerId, [(int) $user->id])->get((int) $user->id, []);
            $message = $classes === [] ? null : __('lf.LF_admin_user_error_role_has_classes', ['classes' => AccountCommitments::sentence($classes)]);
        }
        if ($message === null && $user->role === 'student') {
            $courses = $this->commitments->enrollmentsOf($customerId, (int) $user->id);
            $message = $courses === [] ? null : __('lf.LF_admin_user_error_role_has_enrollments', ['courses' => AccountCommitments::sentence($courses)]);
        }
        if ($message !== null) {
            throw ValidationException::withMessages(['role' => $message]);
        }
    }

    private function toList(string $role)
    {
        return redirect()->route('admin.users.index', ['role' => $role]);
    }

    /** The popup follows the redirect; both ways land on the account's tab with the message. */
    private function saved(Request $request, string $message, string $role, int $code = 200)
    {
        session()->flash('success', $message);

        return $request->expectsJson()
            ? response()->json(['message' => $message, 'redirect' => route('admin.users.index', ['role' => $role])], $code)
            : $this->toList($role);
    }

    /** @return array<string, mixed> what the edit popup shows and saves */
    private function formFields(object $user): array
    {
        return [
            'name' => $user->name, 'email' => $user->email, 'phone' => $user->phone,
            'date_of_birth' => $user->date_of_birth, 'gender' => $user->gender, 'role' => $user->role,
        ];
    }

    private function lockTenant(?int $customerId): void
    {
        abort_if(! $customerId, 404);

        $tenant = DB::table('saas_customers')
            ->where('id', $customerId)
            ->lockForUpdate()
            ->first();

        abort_if(! $tenant, 404);
    }

    private function isLastActiveCustomerAdmin(object $user, int $customerId): bool
    {
        if ($user->role !== 'customer_admin' || $user->status !== 'active') {
            return false;
        }

        return DB::table('users')
            ->where('customer_id', $customerId)
            ->where('role', 'customer_admin')
            ->where('status', 'active')
            ->count() <= 1;
    }

    private function auditFields(object $user): array
    {
        return [
            'id' => (int) $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'date_of_birth' => $user->date_of_birth,
            'gender' => $user->gender,
            'role' => $user->role,
            'status' => $user->status,
            'email_verified_at' => $user->email_verified_at,
        ];
    }
}
