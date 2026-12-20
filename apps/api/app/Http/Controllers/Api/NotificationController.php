<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Notification;
use App\Models\User;
use App\Services\Notifications\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class NotificationController extends Controller
{
    public function index(Request $request, NotificationService $service): JsonResponse
    {
        $member = $this->actor($request);
        $page = $service->index($member, $request->boolean('unread'));

        return response()->json([
            'notifications' => array_map(fn (Notification $notification): array => [
                'id' => $notification->id,
                'source' => $notification->source,
                'module' => $notification->module,
                'title_key' => $notification->title_key,
                'title_params' => $notification->title_params ?? [],
                'subject_id' => $notification->subject_id,
                'read_at' => $notification->read_at?->toIso8601String(),
                'created_at' => $notification->created_at?->toIso8601String(),
            ], $page->items()),
            'unread_count' => $service->unreadCount($member),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function count(Request $request, NotificationService $service): JsonResponse
    {
        return response()->json(['unread_count' => $service->unreadCount($this->actor($request))]);
    }

    public function read(Request $request, int $notification, NotificationService $service): JsonResponse
    {
        $service->read($this->actor($request), $notification);

        return response()->json(['message' => 'Notification marked as read.']);
    }

    public function readAll(Request $request, NotificationService $service): JsonResponse
    {
        return response()->json(['updated' => $service->readAll($this->actor($request))]);
    }

    public function preferences(Request $request, NotificationService $service): JsonResponse
    {
        return response()->json(['preferences' => $service->preferences($this->actor($request))]);
    }

    public function updatePreferences(Request $request, NotificationService $service): JsonResponse
    {
        $preferences = $request->validate(['preferences' => ['required', 'array'], 'preferences.*' => ['required', 'string', 'in:in_app,email,both,off']])['preferences'];
        foreach (array_keys($preferences) as $source) {
            if (! in_array($source, ['reminder', 'task_due', 'task_assigned', 'mcp_approval'], true)) {
                throw ValidationException::withMessages(['preferences' => 'The notification source is invalid.']);
            }
        }

        return response()->json(['preferences' => $service->updatePreferences($this->actor($request), $preferences)]);
    }

    private function actor(Request $request): User
    {
        $actor = $request->user('web');
        abort_unless($actor instanceof User, 401);

        return $actor;
    }
}
