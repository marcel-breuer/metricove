<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\SaveHouseholdAutomationRequest;
use App\Models\User;
use App\Services\Automations\AutomationRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class HouseholdAutomationController extends Controller
{
    /** List owned rules and summaries of household-shared rules. */
    public function index(Request $request, AutomationRules $rules): JsonResponse
    {
        $request->validate(['page' => ['sometimes', 'integer', 'min:1']]);

        return response()->json($rules->index($this->actor($request)));
    }

    /** Create a paused automation. Enable it to begin evaluation. */
    public function store(SaveHouseholdAutomationRequest $request, AutomationRules $rules): JsonResponse
    {
        return response()->json(['rule' => $rules->save($this->actor($request), $request->validated())], 201);
    }

    /** Replace the configuration of an owned automation. */
    public function update(SaveHouseholdAutomationRequest $request, int $rule, AutomationRules $rules): JsonResponse
    {
        return response()->json(['rule' => $rules->save($this->actor($request), $request->validated(), $rule)]);
    }

    /** Enable or pause an owned automation. */
    public function toggle(Request $request, int $rule, AutomationRules $rules): JsonResponse
    {
        $request->validate(['enabled' => ['required', 'boolean']]);

        return response()->json(['rule' => $rules->toggle($this->actor($request), $rule, $request->boolean('enabled'))]);
    }

    /** List the last 50 attempted runs of an owned automation. */
    public function history(Request $request, int $rule, AutomationRules $rules): JsonResponse
    {
        return response()->json(['runs' => $rules->history($this->actor($request), $rule)]);
    }

    /** Delete an owned automation and its run history. */
    public function destroy(Request $request, int $rule, AutomationRules $rules): Response
    {
        $rules->delete($this->actor($request), $rule);

        return response()->noContent();
    }

    private function actor(Request $request): User
    {
        $actor = $request->user('web');
        abort_unless($actor instanceof User, 401);

        return $actor;
    }
}
