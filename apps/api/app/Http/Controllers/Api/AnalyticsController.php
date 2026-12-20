<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreAnalyticsWidgetRequest;
use App\Http\Requests\UpdateAnalyticsWidgetRequest;
use App\Models\User;
use App\Services\Analytics\AnalyticsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class AnalyticsController extends Controller
{
    /**
     * @queryParam year integer required Report year. Example: 2026
     * @queryParam month integer Month from 1 through 12; omit for a yearly report. Example: 12
     *
     * @response 200 scenario="Monthly report" {"period":{"year":2026,"month":12,"from":"2026-12-01","to":"2026-12-31"},"comparison":{"from":"2026-11-01","to":"2026-11-30"},"sections":{"utilities":{"readings":{"current":8,"previous":6,"delta":2,"percent_delta":33.3333},"breakdown":[{"label":"kWh","current":"42.000000","previous":"38.000000","delta":"4.000000","percent_delta":10.5263}]},"vehicles":{"distance_breakdown":[{"label":"km","current":"120.000","previous":"100.000","delta":"20.000","percent_delta":20}],"cost_breakdown":[{"label":"EUR","current":"82.50","previous":"67.50","delta":"15.00","percent_delta":22.2222}]}}}
     */
    public function report(Request $request, AnalyticsService $analytics): JsonResponse
    {
        $validated = Validator::make($request->query(), ['year' => ['required', 'integer', 'between:2000,2100'], 'month' => ['nullable', 'integer', 'between:1,12']])->validate();

        return response()->json($analytics->report($this->actor($request), (int) $validated['year'], isset($validated['month']) ? (int) $validated['month'] : null));
    }

    public function catalog(Request $request, AnalyticsService $analytics): JsonResponse
    {
        return response()->json(['metrics' => $analytics->catalog($this->actor($request))]);
    }

    public function dashboard(Request $request, AnalyticsService $analytics): JsonResponse
    {
        return response()->json($analytics->dashboard($this->actor($request)));
    }

    public function store(StoreAnalyticsWidgetRequest $request, AnalyticsService $analytics): JsonResponse
    {
        return response()->json([
            'message' => 'Dashboard widget created.',
            'widget' => $analytics->createWidget($this->actor($request), $request->validated()),
        ], 201);
    }

    public function update(UpdateAnalyticsWidgetRequest $request, int $widget, AnalyticsService $analytics): JsonResponse
    {
        return response()->json([
            'message' => 'Dashboard widget updated.',
            'widget' => $analytics->updateWidget($this->actor($request), $widget, $request->validated()),
        ]);
    }

    public function destroy(Request $request, int $widget, AnalyticsService $analytics): JsonResponse
    {
        $analytics->deleteWidget($this->actor($request), $widget);

        return response()->json(['message' => 'Dashboard widget removed.']);
    }

    private function actor(Request $request): User
    {
        $actor = $request->user('web');
        abort_unless($actor instanceof User, 401);

        return $actor;
    }
}
