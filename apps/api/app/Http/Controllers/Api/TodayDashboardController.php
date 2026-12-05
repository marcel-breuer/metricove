<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Dashboard\TodayDashboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class TodayDashboardController extends Controller
{
    /**
     * Return a permission-filtered summary of records that need attention today.
     *
     * @queryParam shopping_list_id integer Select a visible shopping list. Example: 2
     *
     * @response 200 scenario="First-run dashboard" {"date":"2026-12-05","first_run":true,"onboarding_modules":["shopping"],"cards":{}}
     */
    public function __invoke(Request $request, TodayDashboardService $dashboard): JsonResponse
    {
        $rawListId = $request->query('shopping_list_id');
        $shoppingListId = null;
        if ($rawListId !== null) {
            $validatedListId = is_string($rawListId)
                ? filter_var($rawListId, FILTER_VALIDATE_INT)
                : false;
            if ($validatedListId === false || $validatedListId < 1) {
                throw ValidationException::withMessages(['shopping_list_id' => 'Choose a visible shopping list.']);
            }
            $shoppingListId = (int) $validatedListId;
        }
        $actor = $request->user('web');
        abort_unless($actor instanceof User && $actor->is_active, 401);

        return response()->json($dashboard->today($actor, $shoppingListId));
    }
}
