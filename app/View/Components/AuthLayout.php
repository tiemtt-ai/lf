<?php

namespace App\View\Components;

use App\Support\TenantContext;
use Illuminate\View\Component;
use Illuminate\View\View;

class AuthLayout extends Component
{
    public function __construct(public string $title) {}

    /**
     * Get the view / contents that represents the component.
     */
    public function render(): View
    {
        return view('layouts.auth', ['tenantName' => TenantContext::customer()?->name ?? config('app.name')]);
    }
}
