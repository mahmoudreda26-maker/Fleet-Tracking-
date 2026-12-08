<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\NotificationResource;
use App\Services\NotificationService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    use ApiResponse;

    public function __construct(
        protected NotificationService $notificationService
    ) {}

    public function index(Request $request): JsonResponse
    {
        $notifications = $this->notificationService->getForUser($request->user());

        return $this->success(
            NotificationResource::collection($notifications),
            'Notifications retrieved successfully.'
        );
    }

    public function unread(Request $request): JsonResponse
    {
        $notifications = $this->notificationService->getForUser($request->user(), true);

        return $this->success(
            NotificationResource::collection($notifications),
            'Unread notifications retrieved successfully.'
        );
    }

    public function markAsRead(
        Request $request,
        string $notification
    ): JsonResponse {
        $userNotification = $this->notificationService->markAsRead($request->user(), $notification);

        if (!$userNotification) {
            return $this->error('Notification not found.', [], 404);
        }

        return $this->success(
            new NotificationResource($userNotification),
            'Notification marked as read successfully.'
        );
    }

    public function markAllAsRead(Request $request): JsonResponse
    {
        $this->notificationService->markAllAsRead($request->user());

        return $this->success(
            null,
            'All notifications marked as read successfully.'
        );
    }

    public function destroy(
        Request $request,
        string $notification
    ): JsonResponse {
        $deleted = $this->notificationService->delete($request->user(), $notification);

        if (!$deleted) {
            return $this->error('Notification not found.', [], 404);
        }

        return $this->success(
            null,
            'Notification deleted successfully.'
        );
    }
}
