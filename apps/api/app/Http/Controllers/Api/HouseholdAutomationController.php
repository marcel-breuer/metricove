<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ModuleDisabled;
use App\Exceptions\ModuleNotFound;
use App\Http\Controllers\Controller;
use App\Http\Requests\SaveHouseholdAutomationRequest;
use App\Models\User;
use App\Services\Automations\AutomationRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class HouseholdAutomationController extends Controller
{
    /**
     * List owned rules and summaries of household-shared rules.
     *
     * @queryParam page integer Page number, starting at 1.
     *
     * @response 200 {"rules":[{"id":1,"name":"Restock oats","owner_user_id":1,"visibility":"private","enabled":true,"trigger":"pantry_low","action":"add_shopping_item","can_manage":true,"subject_id":5,"trigger_threshold":null,"shopping_list_id":2,"action_text":null,"last_run":{"id":1,"result":"succeeded","error":null,"ran_at":"2026-12-20T08:00:00+00:00"}}],"meta":{"current_page":1,"last_page":1}}
     */
    public function index(Request $request, AutomationRules $rules): JsonResponse
    {
        return response()->json($rules->index($this->actor($request)));
    }

    /**
     * Create a paused automation. Enable it to begin evaluation.
     *
     * @response 201 {"rule":{"id":1,"name":"Restock oats","owner_user_id":1,"visibility":"private","enabled":false,"trigger":"pantry_low","action":"add_shopping_item","can_manage":true,"subject_id":5,"trigger_threshold":null,"shopping_list_id":2,"action_text":null,"last_run":null}}
     * @response 404 {"message":"This module is unavailable."}
     */
    public function store(SaveHouseholdAutomationRequest $request, AutomationRules $rules): JsonResponse
    {
        try {
            return response()->json(['rule' => $rules->save($this->actor($request), $request->validated())], 201);
        } catch (ModuleDisabled|ModuleNotFound) {
            return $this->unavailable();
        }
    }

    /** Replace the configuration of an owned automation. */
    public function update(SaveHouseholdAutomationRequest $request, int $rule, AutomationRules $rules): JsonResponse
    {
        try {
            return response()->json(['rule' => $rules->save($this->actor($request), $request->validated(), $rule)]);
        } catch (ModuleDisabled|ModuleNotFound) {
            return $this->unavailable();
        }
    }

    /** Enable or pause an owned automation. */
    public function toggle(Request $request, int $rule, AutomationRules $rules): JsonResponse
    {
        $request->validate(['enabled' => ['required', 'boolean']]);

        try {
            return response()->json(['rule' => $rules->toggle($this->actor($request), $rule, $request->boolean('enabled'))]);
        } catch (ModuleDisabled|ModuleNotFound) {
            return $this->unavailable();
        }
    }

    /**
     * List the last 50 attempted runs of an owned automation.
     *
     * @response 200 {"runs":[{"id":1,"result":"skipped","error":"access_unavailable","ran_at":"2026-12-20T08:00:00+00:00"}]}
     */
    public function history(Request $request, int $rule, AutomationRules $rules): JsonResponse
    {
        return response()->json(['runs' => $rules->history($this->actor($request), $rule)]);
    }

    /** Delete an owned automation and its run history. */
    public function destroy(Request $request, int $rule, AutomationRules $rules): JsonResponse
    {
        $rules->delete($this->actor($request), $rule);

        return response()->json(['deleted' => true]);
    }

    private function unavailable(): JsonResponse
    {
        return response()->json(['message' => 'This module is unavailable.'], 404);
    }

    private function actor(Request $request): User
    {
        $actor = $request->user('web');
        abort_unless($actor instanceof User, 401);

        return $actor;
    }
}
