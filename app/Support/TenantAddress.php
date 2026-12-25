<?php

namespace App\Support;

/** The web address of a tenant: which names a registration may take and the full URL of a page on it. */
final class TenantAddress
{
    /** Names LearnForge keeps: its own hosts, mail and DNS names, and names a visitor would take for an official page. */
    private const RESERVED = [
        'www', 'web', 'app', 'api', 'admin', 'administrator', 'root', 'system', 'internal', 'dashboard', 'console', 'portal',
        'login', 'logout', 'signin', 'signup', 'register', 'auth', 'sso', 'oauth', 'account', 'accounts', 'security', 'verify',
        'mail', 'email', 'webmail', 'smtp', 'imap', 'pop', 'pop3', 'mx', 'autodiscover', 'autoconfig', 'postmaster', 'hostmaster',
        'webmaster', 'abuse', 'noreply', 'no-reply', 'ns', 'ns1', 'ns2', 'dns', 'ftp', 'sftp', 'ssh', 'vpn', 'proxy', 'gateway',
        'support', 'help', 'helpdesk', 'contact', 'about', 'status', 'docs', 'blog', 'news', 'legal', 'privacy', 'terms',
        'billing', 'payment', 'payments', 'pay', 'invoice', 'shop', 'store', 'sales', 'pricing',
        'cdn', 'assets', 'static', 'media', 'files', 'upload', 'uploads', 'download', 'storage', 'images', 'img', 'video',
        'ws', 'wss', 'socket', 'reverb', 'queue', 'db', 'database', 'redis', 'monitor', 'metrics', 'logs',
        'dev', 'test', 'testing', 'staging', 'stage', 'sandbox', 'beta', 'demo', 'preview', 'local', 'localhost', 'lf',
    ];

    public static function isReserved(string $slug): bool
    {
        $slug = strtolower($slug);

        return in_array($slug, self::RESERVED, true) || str_contains(str_replace(['-', '_'], '', $slug), 'learnforge');
    }

    /** @param  object  $customer  with `subdomain` and, when it has one, `custom_domain` */
    public static function url(object $customer, string $path = ''): string
    {
        $host = ($customer->custom_domain ?? null) ?: $customer->subdomain.'.'.config('app.base_domain');
        $port = parse_url((string) config('app.url'), PHP_URL_PORT);

        return config('app.tenant_scheme', 'https').'://'.$host.($port ? ':'.$port : '').($path === '' ? '' : '/'.ltrim($path, '/'));
    }
}
