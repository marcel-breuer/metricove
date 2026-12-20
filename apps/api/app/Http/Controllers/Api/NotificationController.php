<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Notifications\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request, NotificationService $service): JsonResponse
    {
        return response()->json(['notifications' => $service->index($this->actor($request), $request->boolean('unread'))->items(), 'unread_count' => $service->unreadCount($this->actor($request))]);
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
                throw \Illuminate\Validation\ValidationException::withMessages(['preferences' => 'The notification source is invalid.']);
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
