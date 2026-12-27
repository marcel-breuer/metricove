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
     * @response 200 scenario="Dashboard readings" {"date":"2026-12-01","first_run":false,"onboarding_modules":["utilities"],"cards":{"readings":{"utilities":[{"id":1,"meter_id":2,"meter_name":"Water meter","reading_date":"2026-12-01","value":"1234.000000","unit":"m³","trend":[{"end_date":"2026-12-01","consumption":"12.000000"}]}],"can_add_utility":true,"vehicles":[{"id":3,"vehicle_id":4,"vehicle_name":"City car","reading_date":"2026-12-01","value":"12345.000","unit":"km","source":"odometer"}],"can_add_vehicle":false}}}
     *
     * @responseField cards.readings.utilities.trend array Latest up to 12 visible utility consumption intervals for each meter shown.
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
