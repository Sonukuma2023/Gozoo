<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\UserNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        $latest = UserNotification::query()
            ->where('user_id', $user->id)
            ->latest('id')
            ->first();

        if ($latest) {
            UserNotification::query()
                ->where('user_id', $user->id)
                ->where('id', '!=', $latest->id)
                ->delete();
        }

        $notifications = $latest ? collect([$latest]) : collect();

        $unreadCount = UserNotification::query()
            ->where('user_id', $user->id)
            ->whereNull('read_at')
            ->count();

        return response()->json([
            'notifications' => $notifications,
            'unread_count' => $unreadCount,
        ]);
    }

    public function markRead(Request $request, int $id): JsonResponse
    {
        $user = $request->user();

        $notification = UserNotification::query()
            ->where('user_id', $user->id)
            ->find($id);

        if (! $notification) {
            return response()->json(['message' => 'Notification not found.'], 404);
        }

        if (! $notification->read_at) {
            $notification->update(['read_at' => now()]);
        }

        $unreadCount = UserNotification::query()
            ->where('user_id', $user->id)
            ->whereNull('read_at')
            ->count();

        return response()->json([
            'notification' => $notification,
            'unread_count' => $unreadCount,
        ]);
    }

    public function markAllRead(Request $request): JsonResponse
    {
        $user = $request->user();

        UserNotification::query()
            ->where('user_id', $user->id)
            ->delete();

        return response()->json([
            'message' => 'All notifications cleared.',
            'unread_count' => 0,
        ]);
    }
}
