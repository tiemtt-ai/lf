<?php

namespace App\Support;

use App\Models\User;
use Throwable;

/** Sends the verification email of an account that already exists. */
final class VerificationMail
{
    /** Flash value of the verify page: the email was just changed and the mail went out, or did not. */
    public const SENT = 'email-changed';

    public const NOT_SENT = 'email-changed-unsent';

    /** The account is already saved when this runs, so a mail server that fails is reported, never thrown. */
    public static function send(User $user): bool
    {
        try {
            $user->sendEmailVerificationNotification();

            return true;
        } catch (Throwable $exception) {
            report($exception);

            return false;
        }
    }

    /** @return string the flash value for the verify page */
    public static function sendAfterChange(int $customerId, int $userId): string
    {
        return self::send(User::query()->where('customer_id', $customerId)->findOrFail($userId)) ? self::SENT : self::NOT_SENT;
    }
}
