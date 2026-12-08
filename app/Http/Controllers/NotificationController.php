<?php

namespace App\Http\Controllers;

use App\Models\PushSubscription;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class NotificationController extends Controller
{
    /**
     * Store a browser push subscription for the logged-in user.
     * Called from the frontend JS after the user grants notification permission.
     */
    public function subscribe(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'endpoint' => 'required|string',
            'keys.p256dh' => 'required|string',
            'keys.auth'   => 'required|string',
        ]);

        PushSubscription::updateOrCreate(
            [
                'user_id'  => $request->user()->id,
                'endpoint' => $validated['endpoint'],
            ],
            [
                'public_key'       => $validated['keys']['p256dh'],
                'auth_token'       => $validated['keys']['auth'],
                'content_encoding' => 'aesgcm',
            ]
        );

        return response()->json(['status' => 'subscribed']);
    }

    /**
     * Remove a push subscription (e.g. user disabled notifications).
     */
    public function unsubscribe(Request $request): JsonResponse
    {
        $request->validate(['endpoint' => 'required|string']);

        PushSubscription::where('user_id', $request->user()->id)
            ->where('endpoint', $request->endpoint)
            ->delete();

        return response()->json(['status' => 'unsubscribed']);
    }

    /**
     * Return the public VAPID key so the frontend can subscribe.
     */
    public function vapidKey(): JsonResponse
    {
        // env() here would return null once config is cached on the server.
        return response()->json([
            'publicKey' => config('services.vapid.public_key'),
        ]);
    }

    /**
     * Fetch unread notifications for the bell icon dropdown.
     */
    public function index(Request $request): JsonResponse
    {
        $notifications = $request->user()
            ->notifications()
            ->latest()
            ->limit(15)
            ->get()
            ->map(function ($n) {
                return [
                    'id'        => $n->id,
                    'message'   => $n->data['message'] ?? '',
                    'url'       => $n->data['url'] ?? '#',
                    'urgency'   => $n->data['urgency'] ?? null,
                    'read'      => !is_null($n->read_at),
                    'created_at'=> $n->created_at->diffForHumans(),
                ];
            });

        return response()->json([
            'notifications' => $notifications,
            'unread_count'  => $request->user()->unreadNotifications()->count(),
        ]);
    }

    /**
     * Mark a single notification as read (called on click).
     */
    public function markAsRead(Request $request, string $id): JsonResponse
    {
        $notification = $request->user()->notifications()->where('id', $id)->first();

        if ($notification) {
            $notification->markAsRead();
        }

        return response()->json(['status' => 'ok']);
    }

    /**
     * Mark all as read.
     */
    public function markAllAsRead(Request $request): JsonResponse
    {
        $request->user()->unreadNotifications->markAsRead();
        return response()->json(['status' => 'ok']);
    }
}
