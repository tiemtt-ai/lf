{{-- A tenant that exists but is suspended or inactive (App\Http\Middleware\ResolveTenant). No tenant is resolved here. --}}
@extends('errors.layout', [
    'code' => null,
    'title' => __('lf.LF_common_title_public_tenant_paused'),
    'message' => __('lf.LF_common_message_public_tenant_paused', ['tenant' => $tenantName]),
    'icon' => 'lock',
    'symbol' => '!',
])
