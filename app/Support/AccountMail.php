<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The two account mails, in the language of the page that asked for them and in the name of the tenant
 * (LF-Core-Auth § Account Mail).
 */
final class AccountMail
{
    public static function verify(User $user, string $url): MailMessage
    {
        return self::message($user, 'verify', $url, (int) config('auth.verification.expire', 60));
    }

    public static function resetPassword(User $user, string $url): MailMessage
    {
        return self::message($user, 'reset', $url, (int) config('auth.passwords.'.config('auth.defaults.passwords').'.expire', 60));
    }

    private static function message(User $user, string $kind, string $url, int $minutes): MailMessage
    {
        $tenant = self::plainName((string) DB::table('saas_customers')->where('id', $user->customer_id)->value('name'));

        return (new MailMessage)
            ->from((string) config('mail.from.address'), $tenant.' ('.config('app.name').')')
            ->subject(__('lf.LF_auth_mail_'.$kind.'_subject', ['tenant' => $tenant]))
            ->action(__('lf.LF_auth_mail_'.$kind.'_action'), $url)
            ->markdown('mail.account', ['kind' => $kind, 'tenant' => $tenant, 'minutes' => $minutes]);
    }

    /**
     * Anyone may register a tenant under any name and give somebody else's email. The name therefore reaches a mail as
     * plain words only: nothing in it can become a link, a header or markup.
     */
    private static function plainName(string $name): string
    {
        $name = preg_replace(['/[^\pL\pM\pN &\'(),.\-]+/u', '/\.(?=\S)/u', '/\s+/u'], [' ', ' ', ' '], $name) ?? '';

        return Str::limit(trim($name), 80, '…') ?: (string) config('app.name');
    }
}
