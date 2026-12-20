<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateReminderPreferencesRequest;
use App\Http\Requests\UpdateReminderRequest;
use App\Models\User;
use App\Services\Reminders\ReminderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReminderController extends Controller
{
    /** @queryParam include_snoozed boolean Also return the signed-in member's snoozed reminders in a separate list. Example: true */
    public function index(Request $request, ReminderService $reminders): JsonResponse
    {
        $actor = $this->actor($request);
        $inbox = $reminders->index($actor);
        if ($request->boolean('include_snoozed')) {
            $inbox['snoozed_reminders'] = $reminders->snoozed($actor);
        }

        return response()->json($inbox);
    }

    public function preferences(Request $request, ReminderService $reminders): JsonResponse
    {
        return response()->json(['preferences' => $reminders->preferences($this->actor($request))]);
    }

    public function updatePreferences(UpdateReminderPreferencesRequest $request, ReminderService $reminders): JsonResponse
    {
        return response()->json([
            'message' => 'Reminder preferences updated.',
            'preferences' => $reminders->updatePreferences($this->actor($request), $request->validated()),
        ]);
    }

    /** @bodyParam until string Required when action is snooze. An ISO 8601 timestamp with timezone, in the future and at most 90 days away. Example: 2027-01-03T08:00:00Z */
    public function update(UpdateReminderRequest $request, int $reminder, ReminderService $reminders): JsonResponse
    {
        $actor = $this->actor($request);
        $action = $request->validated('action');
        if ($action === 'snooze') {
            $until = $reminders->snooze($actor, $reminder, $request->validated('until'));

            return response()->json(['message' => 'Reminder snoozed.', 'snoozed_until' => $until->toISOString()]);
        }

        $reminders->update($actor, $reminder, $action);

        return response()->json(['message' => 'Reminder updated.']);
    }

    private function actor(Request $request): User
    {
        $actor = $request->user('web');
        abort_unless($actor instanceof User, 401);

        return $actor;
    }
}
