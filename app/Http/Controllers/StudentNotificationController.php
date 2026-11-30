<?php

namespace App\Http\Controllers;

use App\Services\Notifications\NotificationService;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Chuông trên site học viên (ADR-0037 D3): the bell's rows, its unread count (asked again every 60 seconds), opening a
 * row and "Đánh dấu đã đọc tất cả". Every answer is JSON for resources/js/student-notifications.js.
 */
class StudentNotificationController extends Controller
{
    public function __construct(private readonly NotificationService $notifications) {}

    public function index(Request $request): JsonResponse
    {
        $customerId = $this->customerId();
        $userId = (int) $request->user()->id;

        return response()->json([
            'unread' => $this->notifications->unreadCount($customerId, $userId),
            'items' => $this->notifications->latest($customerId, $userId),
        ]);
    }

    public function count(Request $request): JsonResponse
    {
        return response()->json(['unread' => $this->notifications->unreadCount($this->customerId(), (int) $request->user()->id)]);
    }

    public function open(Request $request, int $id): JsonResponse
    {
        $customerId = $this->customerId();
        $userId = (int) $request->user()->id;
        $url = $this->notifications->open($customerId, $userId, $id);

        return response()->json(['url' => $url, 'unread' => $this->notifications->unreadCount($customerId, $userId)]);
    }

    public function readAll(Request $request): JsonResponse
    {
        $this->notifications->markAllRead($this->customerId(), (int) $request->user()->id);

        return response()->json(['unread' => 0]);
    }

    private function customerId(): int
    {
        $customerId = TenantContext::customerId();
        abort_if(! $customerId, 404);

        return $customerId;
    }
}
