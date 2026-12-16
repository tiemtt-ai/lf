<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\TenantOwner;
use App\Support\AuditLog;
use App\Support\TenantContext;
use App\Support\XlsxDownload;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class UserController extends Controller
{
    private const ROLES = ['customer_admin', 'teacher', 'student'];

    public function __construct(private readonly TenantOwner $owner) {}

    public function index(Request $request)
    {
        [$role, $keyword, $status] = $this->listFilters($request);
        $customerId = TenantContext::customerId();

        $roleCounts = DB::table('users')
            ->where('customer_id', $customerId)
            ->whereIn('role', self::ROLES)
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
                __('lf.LF_common_status_common_'.($user->status === 'active' ? 'active' : 'inactive')),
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
        $role = in_array($request->query('role'), self::ROLES, true) ? $request->query('role') : 'student';
        $status = in_array($request->query('status'), ['active', 'inactive'], true) ? $request->query('status') : null;

        return [$role, trim((string) $request->query('keyword', '')), $status];
    }

    private function listQuery(?int $customerId, string $role, string $keyword, ?string $status)
    {
        return DB::table('users')
            ->where('customer_id', $customerId)
            ->where('role', $role)
            ->when($keyword !== '', function ($query) use ($keyword): void {
                $query->where(function ($query) use ($keyword): void {
                    $query
                        ->where('name', 'like', '%'.$keyword.'%')
                        ->orWhere('email', 'like', '%'.$keyword.'%')
                        ->orWhere('phone', 'like', '%'.$keyword.'%');
                });
            })
            ->when($status, fn ($query) => $query->where('status', $status))
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }

    public function create(Request $request)
    {
        $role = in_array($request->query('role'), ['customer_admin', 'teacher', 'student'], true)
            ? $request->query('role')
            : 'customer_admin';
        $isOwner = $this->owner->is($request->user());
        abort_if($role === 'customer_admin' && ! $isOwner, 403, __('lf.LF_admin_user_error_owner_only'));

        // The users list opens this form as a UI Kit popup (XHR); the full page stays for direct visits.
        return view($request->ajax() ? 'admin.users.dialog' : 'admin.users.create', [
            'role' => $role, 'user' => null, 'mayChooseAdmin' => $isOwner, 'isOwnerAccount' => false,
        ]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:30'],
            'date_of_birth' => ['nullable', 'date'],
            'gender' => ['nullable', 'in:male,female,other'],
            'password' => ['required', 'confirmed', 'min:8'],
            'role' => ['required', 'in:customer_admin,teacher,student'],
        ]);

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

        if ($request->expectsJson()) {
            $message = __('lf.LF_admin_user_message_created');
            session()->flash('success', $message);

            return response()->json(['message' => $message, 'redirect' => route('admin.users.index', ['role' => $request->role])], 201);
        }

        return redirect()
            ->route('admin.users.index')
            ->with('success', 'User created successfully.');
    }

    public function edit(Request $request, $id)
    {
        $user = DB::table('users')
            ->where('customer_id', TenantContext::customerId())
            ->where('id', $id)
            ->first();

        abort_if(! $user, 404);
        $this->ensureMayManage($request, $user);

        return view($request->ajax() ? 'admin.users.dialog' : 'admin.users.edit', [
            'user' => $user, 'role' => $user->role,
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

        $request->validate([
            'name' => ['required'],
            'email' => [
                'required',
                'email',
                Rule::unique('users', 'email')->ignore($id),
            ],
            'phone' => ['nullable', 'string', 'max:30'],
            'date_of_birth' => ['nullable', 'date'],
            'gender' => ['nullable', 'in:male,female,other'],
            'role' => ['required', 'in:customer_admin,teacher,student'],
        ]);

        $customerId = TenantContext::customerId();

        $result = DB::transaction(function () use ($request, $id, $customerId): array {
            $this->lockTenant($customerId);

            $user = DB::table('users')
                ->where('customer_id', $customerId)
                ->where('id', $id)
                ->lockForUpdate()
                ->first();

            abort_if(! $user, 404);
            $this->ensureMayManage($request, $user);
            $this->ensureMayGrantAdmin($request, $user);

            if ($request->role !== 'customer_admin' && $this->owner->id($customerId) === (int) $user->id) {
                return ['blocked' => 'owner', 'email_changed' => false];
            }

            if (
                $request->role !== 'customer_admin'
                && $this->isLastActiveCustomerAdmin($user, $customerId)
            ) {
                return ['blocked' => true, 'email_changed' => false];
            }

            $before = $this->auditFields($user);
            $emailChanged = $request->email !== $user->email;
            $attributes = [
                'name' => $request->name,
                'email' => $request->email,
                'phone' => $request->phone,
                'date_of_birth' => $request->date_of_birth,
                'gender' => $request->gender,
                'role' => $request->role,
                'email_verified_at' => $emailChanged ? null : $user->email_verified_at,
                'updated_at' => now(),
            ];
            // The permission group only means something for a teacher (saas_teacher_permission_groups § Column On users).
            if ($request->role !== 'teacher') {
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
            $after = $this->auditFields($updatedUser);

            AuditLog::record(
                $request,
                $customerId,
                'user.updated',
                (int) $id,
                $before,
                $after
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

            return ['blocked' => false, 'email_changed' => $emailChanged];
        });

        if ($result['blocked'] === 'owner') {
            return $this->roleError($request, __('lf.LF_admin_user_error_owner_demote'));
        }

        if ($result['blocked'] && $request->expectsJson()) {
            return response()->json(['message' => 'The given data was invalid.', 'errors' => ['role' => [__('lf.LF_admin_user_error_last_admin')]]], 422);
        }

        if ($result['blocked']) {
            return back()
                ->withErrors(['role' => 'This tenant must have at least one active customer admin.'])
                ->withInput();
        }

        if ($result['email_changed']) {
            $updatedUser = User::query()
                ->where('customer_id', $customerId)
                ->findOrFail($id);

            if ($updatedUser instanceof MustVerifyEmail) {
                $updatedUser->sendEmailVerificationNotification();
            }
        }

        if ($request->expectsJson()) {
            $message = __('lf.LF_admin_user_message_updated');
            session()->flash('success', $message);

            return response()->json(['message' => $message, 'redirect' => route('admin.users.index', ['role' => $request->role])]);
        }

        return redirect()
            ->route('admin.users.edit', $id)
            ->with('success', 'User updated successfully.');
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
                    $fail('The new password must be different from the current password.');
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

        if ($request->expectsJson()) {
            $message = __('lf.LF_admin_user_message_password_reset');
            session()->flash('success', $message);

            return response()->json(['message' => $message, 'redirect' => route('admin.users.index', ['role' => $user->role])]);
        }

        return redirect()
            ->route('admin.users.edit', $id)
            ->with('success', 'Password updated successfully.');
    }

    public function toggleStatus(Request $request, $id)
    {
        $customerId = TenantContext::customerId();

        $blocked = DB::transaction(function () use ($request, $id, $customerId): bool {
            $this->lockTenant($customerId);

            $user = DB::table('users')
                ->where('customer_id', $customerId)
                ->where('id', $id)
                ->lockForUpdate()
                ->first();

            abort_if(! $user, 404);
            $this->ensureMayManage($request, $user);

            $newStatus = $user->status === 'active'
                ? 'inactive'
                : 'active';

            if (
                $newStatus === 'inactive'
                && ($this->isLastActiveCustomerAdmin($user, $customerId) || $this->owner->id($customerId) === (int) $user->id)
            ) {
                return true;
            }

            DB::table('users')
                ->where('id', $id)
                ->where('customer_id', $customerId)
                ->update([
                    'status' => $newStatus,
                    'updated_at' => now(),
                ]);

            AuditLog::record(
                $request,
                $customerId,
                'user.status_toggled',
                (int) $id,
                ['status' => $user->status],
                ['status' => $newStatus]
            );

            return false;
        });

        if ($blocked) {
            return back()
                ->withErrors(['status' => 'This tenant must have at least one active customer admin.']);
        }

        return back()
            ->with('success', 'Status updated.');
    }

    /** Hands the owner role to another active admin (ADR-0033 D2): the owner only, after a confirmation. */
    public function transferOwnership(Request $request, $id)
    {
        $customerId = TenantContext::customerId();
        abort_unless($this->owner->is($request->user()), 403, __('lf.LF_admin_user_error_owner_only'));

        $done = DB::transaction(function () use ($request, $id, $customerId): bool {
            $this->lockTenant($customerId);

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

    private function roleError(Request $request, string $message)
    {
        return $request->expectsJson()
            ? response()->json(['message' => 'The given data was invalid.', 'errors' => ['role' => [$message]]], 422)
            : back()->withErrors(['role' => $message])->withInput();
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
