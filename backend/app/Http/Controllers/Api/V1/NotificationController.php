<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;

class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $notifications = $request->user()->notifications()->paginate(20);

        return response()->json([
            'data' => collect($notifications->items())->map(fn (DatabaseNotification $notification): array => [
                'id' => $notification->id,
                'kind' => $notification->data['kind'] ?? null,
                'title' => $notification->data['title'] ?? '',
                'body' => $notification->data['body'] ?? '',
                'request_type' => $notification->data['request_type'] ?? null,
                'request_id' => $notification->data['request_id'] ?? null,
                'report_id' => $notification->data['report_id'] ?? null,
                'read_at' => $notification->read_at?->toIso8601String(),
                'created_at' => $notification->created_at->toIso8601String(),
            ]),
            'meta' => [
                'current_page' => $notifications->currentPage(),
                'last_page' => $notifications->lastPage(),
                'unread' => $request->user()->unreadNotifications()->count(),
            ],
        ]);
    }

    /**
     * Tandai dibaca: id tertentu, atau semua bila ids kosong.
     */
    public function markRead(Request $request): JsonResponse
    {
        $request->validate(['ids' => ['nullable', 'array'], 'ids.*' => ['string']]);

        $request->user()->unreadNotifications()
            ->when($request->filled('ids'), fn ($query) => $query->whereIn('id', $request->input('ids')))
            ->update(['read_at' => now()]);

        return response()->json([
            'message' => 'Notifikasi ditandai sudah dibaca.',
            'unread' => $request->user()->unreadNotifications()->count(),
        ]);
    }

    /**
     * Simpan token FCM perangkat untuk push notification (kosong = hapus).
     */
    public function deviceToken(Request $request): JsonResponse
    {
        $request->validate(['token' => ['nullable', 'string', 'max:4096']]);
        $request->user()->forceFill(['fcm_token' => $request->input('token') ?: null])->save();

        return response()->json(['message' => 'Perangkat terdaftar untuk notifikasi.']);
    }
}
