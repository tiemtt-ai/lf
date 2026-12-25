<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\AccountRules;
use App\Support\AuditLog;
use App\Support\TenantAddress;
use App\Support\VerificationMail;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class CustomerRegisterController extends Controller
{
    private const DONE = 'customer_registration_done';

    public function show(): View
    {
        return view('auth.register-customer');
    }

    public function store(Request $request): RedirectResponse
    {
        AccountRules::normalize($request);
        $request->merge([
            'slug' => Str::slug((string) $request->input('customer_name')),
        ]);

        $addressTaken = __('lf.LF_auth_register_slug_unavailable', ['address' => $request->input('slug')]);
        $validated = $request->validate([
            'customer_name' => ['required', 'string', 'max:255'],
            'slug' => [
                'required',
                'string',
                'max:50',
                'alpha_dash',
                Rule::unique('saas_customers', 'slug'),
                Rule::unique('saas_customers', 'subdomain'),
                fn (string $attribute, mixed $value, Closure $fail) => TenantAddress::isReserved((string) $value) ? $fail($addressTaken) : null,
            ],
            'organization_type' => ['required', Rule::in([
                'training_center',
                'school',
                'corporate',
                'individual',
            ])],
            'name' => AccountRules::profile()['name'],
            'email' => AccountRules::email(),
            'phone' => ['required', 'string', 'max:30'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ], [
            ...AccountRules::messages(),
            'slug.required' => __('lf.LF_auth_register_slug_required'),
            'slug.max' => __('lf.LF_auth_register_slug_max'),
            'slug.unique' => $addressTaken,
        ]);

        $user = DB::transaction(function () use ($request, $validated): User {
            $now = now(); // one moment for both columns: tenant:release-unverified compares them
            $slug = $validated['slug'];

            $customerId = DB::table('saas_customers')->insertGetId([
                'name' => $validated['customer_name'],
                'slug' => $slug,
                'subdomain' => $slug,
                'custom_domain' => null,
                'phone' => $validated['phone'],
                'organization_type' => $validated['organization_type'],
                'theme_key' => 'default',
                'layout_key' => 'default',
                'status' => 'active',
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $userId = DB::table('users')->insertGetId([
                'customer_id' => $customerId,
                'name' => $validated['name'],
                'email' => $validated['email'],
                'phone' => $validated['phone'],
                'password' => Hash::make($validated['password']),
                'role' => 'customer_admin',
                'status' => 'active',
                'email_verified_at' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            // The first admin is the tenant owner (ADR-0033 D2), written in the transaction that creates the tenant.
            DB::table('saas_customers')->where('id', $customerId)->update(['owner_user_id' => $userId]);

            $account = DB::table('users')->where('id', $userId)->first();

            AuditLog::record(
                $request,
                $customerId,
                'user.created',
                $userId,
                after: [
                    'id' => (int) $account->id,
                    'name' => $account->name,
                    'email' => $account->email,
                    'phone' => $account->phone,
                    'date_of_birth' => $account->date_of_birth,
                    'gender' => $account->gender,
                    'role' => $account->role,
                    'status' => $account->status,
                    'email_verified_at' => $account->email_verified_at,
                ]
            );

            return User::query()->findOrFail($userId);
        });

        // The tenant exists from here on: a failing mail server is told on the next page, where the mail can be asked for again.
        $request->session()->put(self::DONE, [
            'name' => $validated['customer_name'],
            'subdomain' => $validated['slug'],
            'email' => $user->email,
            'mail_sent' => VerificationMail::send($user),
        ]);

        return redirect()->route('customer.register.done');
    }

    /** What was just created, its address and what to do next. Kept in the session, so a reload still shows it. */
    public function done(Request $request): View|RedirectResponse
    {
        $registration = $request->session()->get(self::DONE);

        if (! is_array($registration)) {
            return redirect()->route('customer.register');
        }

        return view('auth.register-customer-done', [
            'registration' => $registration,
            'address' => TenantAddress::url((object) $registration),
            'loginUrl' => TenantAddress::url((object) $registration, 'admin/login'),
        ]);
    }
}
