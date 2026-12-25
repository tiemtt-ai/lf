{{--
    The tenant's logo, or its name when there is none or it is still being scanned (ADR-0045 D4). The attributes go to
    the image; $nameClass is the class of the name.
--}}
@props(['nameClass' => null])
@php
    $brandTenant = \App\Support\TenantContext::customer();
    $brandName = $brandTenant?->name ?? config('app.name');
    $brandLogo = $brandTenant ? app(\App\Services\TenantLogoService::class)->image((int) $brandTenant->id) : null;
@endphp
@if ($brandLogo)
    <img {{ $attributes }} src="{{ $brandLogo['url'] }}" alt="{{ $brandName }}" @if ($brandLogo['width'] && $brandLogo['height']) width="{{ $brandLogo['width'] }}" height="{{ $brandLogo['height'] }}" @endif decoding="sync">
@else
    <strong class="{{ $nameClass }}">{{ $brandName }}</strong>
@endif
