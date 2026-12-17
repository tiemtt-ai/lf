<?php

namespace App\Http\Controllers;

use App\Services\UserAvatarService;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Ảnh đại diện (ADR-0044): Đổi ảnh and Gỡ ảnh on the profile page of each role, always for the signed-in account
 * (D1.3). The role's route group decides who reaches it; there is no user id in the address.
 */
class UserAvatarController extends Controller
{
    public function __construct(private readonly UserAvatarService $avatars) {}

    public function update(Request $request): RedirectResponse|JsonResponse
    {
        $request->validate(['avatar' => ['required', 'file']], [
            'avatar.required' => __('lf.LF_avatar_error_type'),
            'avatar.file' => __('lf.LF_avatar_error_type'),
            'avatar.uploaded' => __('lf.LF_avatar_error_size'),
        ]);
        $this->avatars->set($this->customerId(), $request->user(), $request->file('avatar'));

        return $this->done($request, __('lf.LF_avatar_updated'));
    }

    public function destroy(Request $request): RedirectResponse|JsonResponse
    {
        $this->avatars->remove($this->customerId(), $request->user());

        return $this->done($request, __('lf.LF_avatar_removed'));
    }

    private function done(Request $request, string $message): RedirectResponse|JsonResponse
    {
        // The page reloads after the change: the admin and teacher page shows `success` as a toast, the website profile
        // page shows `avatar_success`.
        $request->session()->flash('success', $message);
        $request->session()->flash('avatar_success', $message);
        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'url' => $this->avatars->url($this->customerId(), (int) $request->user()->id),
            ]);
        }

        return back();
    }

    private function customerId(): int
    {
        $customerId = TenantContext::customerId();
        abort_if(! $customerId, 404);

        return $customerId;
    }
}
