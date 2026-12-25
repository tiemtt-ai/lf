<?php

namespace Tests;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\ParallelTesting;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Laravel namespaces Storage::fake() only for its own --parallel
        // runner. Independent PHPUnit processes otherwise clean the same fake
        // disk and can remove another suite's source files mid-test.
        ParallelTesting::resolveTokenUsing(static fn (): string => (string) getmypid());
    }

    /**
     * Acting as somebody else is a new sign-in. The session of a test outlives its requests, so the password hash that
     * AuthenticateSession kept for the previous user goes, as it does when a person signs out.
     */
    public function be(Authenticatable $user, $guard = null)
    {
        $this->forgetSessionPasswordHash();

        return parent::be($user, $guard);
    }

    /** Starting the session by hand reads the previous request's copy back, hash included. */
    public function withSession(array $data)
    {
        parent::withSession($data);
        $this->forgetSessionPasswordHash();

        return $this;
    }

    private function forgetSessionPasswordHash(): void
    {
        $this->app['session']->forget('password_hash_'.config('auth.defaults.guard'));
    }
}
