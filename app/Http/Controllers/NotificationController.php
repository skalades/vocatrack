<?php

namespace App\Http\Controllers;

use App\Services\NotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class NotificationController extends Controller
{
    public function index(Request $request, NotificationService $notificationService)
    {
        $user = Auth::user();
        $unreadCount = $notificationService->getUnreadCount($user);
        $notifications = $notificationService->getRecentNotifications($user, 20);

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'unread_count' => $unreadCount,
                'notifications' => $notifications->map(function ($n) {
                    $type = (string) ($n->data['type'] ?? 'general');
                    $studentMsgId = isset($n->data['student_message_id']) ? (int) $n->data['student_message_id'] : null;
                    $staffMsgId = isset($n->data['staff_message_id']) ? (int) $n->data['staff_message_id'] : null;
                    $entityKey = $studentMsgId
                        ? 'student:' . $studentMsgId
                        : ($staffMsgId ? 'staff:' . $staffMsgId : null);

                    return [
                        'id' => $n->id,
                        'type' => $type,
                        'entity_key' => $entityKey,
                        'student_message_id' => $studentMsgId,
                        'staff_message_id' => $staffMsgId,
                        'title' => $n->data['title'] ?? 'Pemberitahuan',
                        'message' => $n->data['message'] ?? '',
                        'url' => $n->data['url'] ?? '#',
                        'color' => $n->data['color'] ?? 'indigo',
                        'read_at' => $n->read_at ? $n->read_at->diffForHumans() : null,
                        'is_read' => $n->read_at !== null,
                        'created_at' => $n->created_at->diffForHumans(),
                    ];
                }),
            ]);
        }

        return view('notifications.index', compact('notifications', 'unreadCount'));
    }

    public function markAsRead(string $id, NotificationService $notificationService)
    {
        $notificationService->markAsRead(Auth::user(), $id);

        if (request()->wantsJson() || request()->ajax()) {
            return response()->json(['success' => true]);
        }

        return back()->with('success', 'Notifikasi telah ditandai dibaca.');
    }

    public function markAllAsRead(NotificationService $notificationService)
    {
        $count = $notificationService->markAllAsRead(Auth::user());

        if (request()->wantsJson() || request()->ajax()) {
            return response()->json(['success' => true, 'count' => $count]);
        }

        return back()->with('success', "{$count} notifikasi telah ditandai dibaca.");
    }
}
