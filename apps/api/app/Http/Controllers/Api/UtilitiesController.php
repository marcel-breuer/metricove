<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\CorrectUtilityReadingRequest;
use App\Http\Requests\StoreUtilityMeterRequest;
use App\Http\Requests\StoreUtilityReadingRequest;
use App\Http\Requests\StoreUtilityTariffRequest;
use App\Http\Requests\UpdateUtilityMeterRequest;
use App\Http\Requests\UtilityCostSummaryRequest;
use App\Models\User;
use App\Services\Utilities\UtilityService;
use App\Services\Utilities\UtilityTariffService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class UtilitiesController extends Controller
{
    public function tariffs(Request $request, int $meter, UtilityTariffService $tariffs): JsonResponse
    {
        return response()->json($tariffs->index($this->actor($request), $meter));
    }

    public function storeTariff(StoreUtilityTariffRequest $request, int $meter, UtilityTariffService $tariffs): JsonResponse
    {
        return response()->json(['message' => 'Tariff created.', 'tariff' => $tariffs->create($this->actor($request), $meter, $request->validated())], 201);
    }

    public function updateTariff(StoreUtilityTariffRequest $request, int $meter, int $tariff, UtilityTariffService $tariffs): JsonResponse
    {
        return response()->json(['message' => 'Tariff updated.', 'tariff' => $tariffs->update($this->actor($request), $meter, $tariff, $request->validated())]);
    }

    public function destroyTariff(Request $request, int $meter, int $tariff, UtilityTariffService $tariffs): JsonResponse
    {
        $tariffs->delete($this->actor($request), $meter, $tariff);

        return response()->json(['message' => 'Tariff deleted.']);
    }

    public function costSummary(UtilityCostSummaryRequest $request, int $meter, UtilityTariffService $tariffs): JsonResponse
    {
        $validated = $request->validated();

        return response()->json($tariffs->costSummary($this->actor($request), $meter, $validated['from'] ?? null, $validated['to'] ?? null));
    }

    /**
     * @response 200 scenario="Visible meters with recent readings" {"meters":[{"id":1,"name":"Water meter","meter_type":"water","meter_label":"Water","unit":"m³","description":null,"visibility":"household","alert_threshold":null,"created_at":"2026-12-01T10:00:00.000000Z","updated_at":"2026-12-01T10:00:00.000000Z","latest_reading":{"value":"1234.000000","date":"2026-12-01"},"trend":[{"end_date":"2026-12-01","consumption":"12.000000"}]}]}
     *
     * @responseField meters.latest_reading ?object Latest visible reading, or null when the meter has no visible readings.
     * @responseField meters.trend array Latest up to 12 visible consumption intervals.
     */
    public function index(Request $request, UtilityService $utilities): JsonResponse
    {
        return response()->json(['meters' => $utilities->index($this->actor($request))]);
    }

    public function store(StoreUtilityMeterRequest $request, UtilityService $utilities): JsonResponse
    {
        return response()->json([
            'message' => 'Meter created.',
            'meter' => $utilities->createMeter($this->actor($request), $request->validated()),
        ], 201);
    }

    public function show(Request $request, int $meter, UtilityService $utilities): JsonResponse
    {
        return response()->json($utilities->show($this->actor($request), $meter));
    }

    public function update(
        UpdateUtilityMeterRequest $request,
        int $meter,
        UtilityService $utilities,
    ): JsonResponse {
        return response()->json([
            'message' => 'Meter updated.',
            'meter' => $utilities->updateMeter($this->actor($request), $meter, $request->validated()),
        ]);
    }

    public function storeReading(
        StoreUtilityReadingRequest $request,
        int $meter,
        UtilityService $utilities,
    ): JsonResponse {
        return response()->json([
            'message' => 'Reading saved.',
            'reading' => $utilities->createReading($this->actor($request), $meter, $request->validated()),
        ], 201);
    }

    public function correctReading(
        CorrectUtilityReadingRequest $request,
        int $reading,
        UtilityService $utilities,
    ): JsonResponse {
        return response()->json([
            'message' => 'Reading corrected.',
            'reading' => $utilities->correctReading($this->actor($request), $reading, $request->validated()),
        ]);
    }

    public function destroyReading(Request $request, int $reading, UtilityService $utilities): JsonResponse
    {
        $utilities->deleteReading($this->actor($request), $reading);

        return response()->json(['message' => 'Reading deleted.']);
    }

    public function revisions(Request $request, int $reading, UtilityService $utilities): JsonResponse
    {
        return response()->json(['revisions' => $utilities->revisions($this->actor($request), $reading)]);
    }

    public function photo(Request $request, int $reading, UtilityService $utilities): BinaryFileResponse
    {
        $response = response()->file($utilities->photo($this->actor($request), $reading), [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
        $response->setPrivate();
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    private function actor(Request $request): User
    {
        $actor = $request->user('web');

        abort_unless($actor instanceof User, 401);

        return $actor;
    }
}
