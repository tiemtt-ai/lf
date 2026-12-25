<?php

namespace App\Http\Requests\Auth;

use App\Models\User;
use App\Support\AccountRules;
use App\Support\AuditLog;
use App\Support\TenantContext;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    /**
     * Wrong passwords allowed and the seconds they are counted for (LF-Core-Auth § Sign-in Limits). The first stops one
     * person guessing, the second many addresses guessing one account, the third one address trying many accounts; a
     * whole school may share that address, so the third is wide.
     */
    private const LIMITS = [
        'account_ip' => [5, 60],
        'account' => [20, 900],
        'ip' => [100, 900],
    ];

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        AccountRules::normalize($this);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ];
    }

    /**
     * Attempt to authenticate the request's credentials.
     *
     * @throws ValidationException
     */
    public function authenticate(): void
    {
        $this->ensureIsNotRateLimited();

        $locked = false;
        $signedIn = Auth::attemptWhen([
            'email' => $this->string('email')->toString(),
            'password' => $this->string('password')->toString(),
            'customer_id' => TenantContext::customerId(),
        ], function (User $user) use (&$locked): bool {
            $locked = $user->status !== 'active';

            return ! $locked;
        }, $this->boolean('remember'));

        // Only somebody who knows the password learns that the account exists and is locked.
        if ($locked) {
            throw ValidationException::withMessages(['email' => __('lf.LF_auth_error_account_locked')]);
        }

        if (! $signedIn) {
            $this->countFailure();

            throw ValidationException::withMessages(['email' => trans('auth.failed')]);
        }

        RateLimiter::clear($this->throttleKey('account_ip'));
        RateLimiter::clear($this->throttleKey('account'));
    }

    /**
     * Ensure the login request is not rate limited.
     *
     * @throws ValidationException
     */
    public function ensureIsNotRateLimited(): void
    {
        $seconds = 0;
        foreach (self::LIMITS as $scope => [$attempts]) {
            if (RateLimiter::tooManyAttempts($this->throttleKey($scope), $attempts)) {
                $seconds = max($seconds, RateLimiter::availableIn($this->throttleKey($scope)));
            }
        }

        if ($seconds === 0) {
            return;
        }

        event(new Lockout($this));

        throw ValidationException::withMessages([
            'email' => trans('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => (int) ceil($seconds / 60),
            ]),
        ]);
    }

    /** The attempt that reaches a limit is written once to the tenant's audit log; the ones refused after it are not. */
    private function countFailure(): void
    {
        foreach (self::LIMITS as $scope => [$attempts, $seconds]) {
            if (RateLimiter::hit($this->throttleKey($scope), $seconds) !== $attempts) {
                continue;
            }

            $customerId = (int) TenantContext::customerId();
            AuditLog::record($this, $customerId, 'auth.login_limited', $scope === 'ip' ? null : DB::table('users')
                ->where('customer_id', $customerId)
                ->where('email', $this->string('email')->toString())
                ->value('id'), after: ['scope' => $scope]);
        }
    }

    /** One key for both doors (ADR-0043 D2). An account is a tenant and an email. */
    private function throttleKey(string $scope): string
    {
        $account = TenantContext::customerId().'|'.$this->string('email');

        return 'login:'.$scope.':'.hash('sha256', match ($scope) {
            'account_ip' => $account.'|'.$this->ip(),
            'account' => $account,
            'ip' => (string) $this->ip(),
        });
    }
}
