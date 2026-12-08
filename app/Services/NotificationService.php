<?php

namespace App\Services;

use App\Models\Notification;
use Illuminate\Support\Facades\Auth;

class NotificationService
{
    public function getForUser($user, bool $unreadOnly = false)
    {
        $query = Notification::where('notifiable_type', $user?->getMorphClass())
            ->where('notifiable_id', $user->id)
            ->with('company')
            ->latest();

        if ($unreadOnly) {
            $query->whereNull('read_at');
        }

        return $query->get();
    }

    public function markAsRead($user, string $notificationId): ?Notification
    {
        $notification = Notification::where('notifiable_type', $user?->getMorphClass())
            ->where('notifiable_id', $user->id)
            ->where('id', $notificationId)
            ->first();

        if (!$notification) {
            return null;
        }

        $notification->markAsRead();

        return $notification;
    }

    public function markAllAsRead($user): void
    {
        Notification::where('notifiable_type', $user?->getMorphClass())
            ->where('notifiable_id', $user->id)
            ->whereNull('read_at')
            ->update([
                'read_at' => now(),
            ]);
    }

    public function delete($user, string $notificationId): bool
    {
        $notification = Notification::where('notifiable_type', $user?->getMorphClass())
            ->where('notifiable_id', $user->id)
            ->where('id', $notificationId)
            ->first();

        if (!$notification) {
            return false;
        }

        $notification->delete();

        return true;
    }
}
