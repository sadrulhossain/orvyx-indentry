<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Str;

class MeNotificationController extends Controller
{
    /**
     * Own notifications
     *
     * The latest 20, newest first, and how many are unread in total.
     */
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json([
            'data' => $user->notifications()->limit(20)->get()->map(fn (DatabaseNotification $n) => [
                'id' => $n->id,
                'subject' => $n->data['subject'] ?? '',
                'body' => $n->data['body'] ?? '',
                'url' => $n->data['url'] ?? null,
                'read_at' => $n->read_at,
                'created_at' => $n->created_at,
            ]),
            'unread' => $user->unreadNotifications()->count(),
        ]);
    }

    /** Mark one of your notifications read */
    public function read(Request $request, string $notification): Response
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless(Str::isUuid($notification), 404);
        $user->notifications()->findOrFail($notification)->markAsRead();

        return response()->noContent();
    }

    /** Mark all your notifications read */
    public function readAll(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $user->unreadNotifications()->update(['read_at' => now()]);

        return response()->noContent();
    }
}
