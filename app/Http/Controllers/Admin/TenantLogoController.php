<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\TenantLogoService;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Logo của trung tâm (ADR-0045): always the tenant of the address, never an id from the request. */
class TenantLogoController extends Controller
{
    public function __construct(private readonly TenantLogoService $logos) {}

    public function update(Request $request): RedirectResponse|JsonResponse
    {
        $request->validate(['logo' => ['required', 'file']], [
            'logo.required' => __('lf.LF_admin_logo_error_type'),
            'logo.file' => __('lf.LF_admin_logo_error_type'),
            'logo.uploaded' => __('lf.LF_admin_logo_error_size'),
        ]);
        $this->logos->set($request, $this->customerId(), $request->file('logo'));

        return $this->done($request, __('lf.LF_admin_logo_updated'));
    }

    public function destroy(Request $request): RedirectResponse|JsonResponse
    {
        $this->logos->remove($request, $this->customerId());

        return $this->done($request, __('lf.LF_admin_logo_removed'));
    }

    private function done(Request $request, string $message): RedirectResponse|JsonResponse
    {
        // The page reloads after the change and shows this as a toast.
        $request->session()->flash('success', $message);

        return $request->expectsJson() ? response()->json(['message' => $message]) : redirect()->route('admin.organization.edit');
    }

    private function customerId(): int
    {
        $customerId = TenantContext::customerId();
        abort_if(! $customerId, 404);

        return $customerId;
    }
}
