<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\CorrectVehicleOdometerReadingRequest;
use App\Http\Requests\StoreVehicleCostRequest;
use App\Http\Requests\StoreVehicleInsuranceRequest;
use App\Http\Requests\StoreVehicleMaintenanceRequest;
use App\Http\Requests\StoreVehicleOdometerReadingRequest;
use App\Http\Requests\StoreVehicleRequest;
use App\Http\Requests\UpdateVehicleRequest;
use App\Models\User;
use App\Services\Vehicles\VehicleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class VehiclesController extends Controller
{
    public function index(Request $request, VehicleService $vehicles): JsonResponse
    {
        return response()->json(['vehicles' => $vehicles->indexWithStatus($this->actor($request))]);
    }

    public function costComparison(Request $request, VehicleService $vehicles): JsonResponse
    {
        $filters = $request->validate(['year' => ['sometimes', 'integer', 'between:1900,2200']]);

        return response()->json($vehicles->costComparison($this->actor($request), (int) ($filters['year'] ?? now()->year)));
    }

    public function costSummary(Request $request, int $vehicle, VehicleService $vehicles): JsonResponse
    {
        $filters = $request->validate(['year' => ['sometimes', 'integer', 'between:1900,2200']]);

        return response()->json($vehicles->costSummary($this->actor($request), $vehicle, (int) ($filters['year'] ?? now()->year)));
    }

    public function store(StoreVehicleRequest $request, VehicleService $vehicles): JsonResponse
    {
        return response()->json([
            'message' => 'Vehicle created.',
            'vehicle' => $vehicles->create($this->actor($request), $request->validated()),
        ], 201);
    }

    public function show(Request $request, int $vehicle, VehicleService $vehicles): JsonResponse
    {
        return response()->json($vehicles->show($this->actor($request), $vehicle));
    }

    public function odometerReadings(Request $request, int $vehicle, VehicleService $vehicles): JsonResponse
    {
        $filters = $request->validate([
            'limit' => ['sometimes', 'integer', 'min:1', 'max:50'],
            'before_reading_date' => ['required_with:before_id', 'date'],
            'before_id' => ['required_with:before_reading_date', 'integer', 'min:1'],
        ]);

        return response()->json($vehicles->odometerHistory(
            $this->actor($request),
            $vehicle,
            (int) ($filters['limit'] ?? 30),
            isset($filters['before_reading_date']) ? (string) $filters['before_reading_date'] : null,
            isset($filters['before_id']) ? (int) $filters['before_id'] : null,
        ));
    }

    public function recordHistory(Request $request, int $vehicle, string $type, VehicleService $vehicles): JsonResponse
    {
        $filters = $request->validate([
            'limit' => ['sometimes', 'integer', 'min:1', 'max:50'],
            'before_date' => ['required_with:before_id', 'date'],
            'before_id' => ['required_with:before_date', 'integer', 'min:1'],
        ]);

        return response()->json($vehicles->recordHistory(
            $this->actor($request),
            $vehicle,
            $type,
            (int) ($filters['limit'] ?? 5),
            isset($filters['before_date']) ? (string) $filters['before_date'] : null,
            isset($filters['before_id']) ? (int) $filters['before_id'] : null,
        ));
    }

    public function update(UpdateVehicleRequest $request, int $vehicle, VehicleService $vehicles): JsonResponse
    {
        return response()->json([
            'message' => 'Vehicle updated.',
            'vehicle' => $vehicles->update($this->actor($request), $vehicle, $request->validated()),
        ]);
    }

    public function storeOdometerReading(
        StoreVehicleOdometerReadingRequest $request,
        int $vehicle,
        VehicleService $vehicles,
    ): JsonResponse {
        return response()->json([
            'message' => 'Odometer reading saved.',
            'reading' => $vehicles->addOdometerReading($this->actor($request), $vehicle, $request->validated()),
        ], 201);
    }

    public function correctOdometerReading(
        CorrectVehicleOdometerReadingRequest $request,
        int $reading,
        VehicleService $vehicles,
    ): JsonResponse {
        return response()->json([
            'message' => 'Odometer reading corrected.',
            'reading' => $vehicles->correctOdometerReading($this->actor($request), $reading, $request->validated()),
        ]);
    }

    public function destroyOdometerReading(Request $request, int $reading, VehicleService $vehicles): JsonResponse
    {
        $vehicles->deleteRecord($this->actor($request), 'odometer', $reading);

        return response()->json(['message' => 'Odometer reading deleted.']);
    }

    public function odometerRevisions(Request $request, int $reading, VehicleService $vehicles): JsonResponse
    {
        return response()->json(['revisions' => $vehicles->odometerRevisions($this->actor($request), $reading)]);
    }

    public function storeMaintenance(
        StoreVehicleMaintenanceRequest $request,
        int $vehicle,
        VehicleService $vehicles,
    ): JsonResponse {
        return response()->json([
            'message' => 'Maintenance record saved.',
            'maintenance_record' => $vehicles->addMaintenance($this->actor($request), $vehicle, $request->validated()),
        ], 201);
    }

    public function storeInsurance(
        StoreVehicleInsuranceRequest $request,
        int $vehicle,
        VehicleService $vehicles,
    ): JsonResponse {
        return response()->json([
            'message' => 'Insurance policy saved.',
            'insurance_policy' => $vehicles->addInsurance($this->actor($request), $vehicle, $request->validated()),
        ], 201);
    }

    public function storeCost(
        StoreVehicleCostRequest $request,
        int $vehicle,
        VehicleService $vehicles,
    ): JsonResponse {
        return response()->json([
            'message' => 'Vehicle cost saved.',
            'cost' => $vehicles->addCost($this->actor($request), $vehicle, $request->validated()),
        ], 201);
    }

    public function updateCost(StoreVehicleCostRequest $request, int $cost, VehicleService $vehicles): JsonResponse
    {
        return response()->json([
            'message' => 'Vehicle cost updated.',
            'cost' => $vehicles->updateCost($this->actor($request), $cost, $request->validated()),
        ]);
    }

    public function costInvoice(Request $request, int $cost, VehicleService $vehicles): BinaryFileResponse
    {
        $invoice = $vehicles->invoice($this->actor($request), $cost);
        $response = response()->file($invoice['path'], [
            'Content-Type' => $invoice['mime'],
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
        $response->headers->set('Content-Disposition', $response->headers->makeDisposition('inline', $invoice['name'], 'invoice'));
        $response->setPrivate();
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    public function destroyMaintenance(Request $request, int $record, VehicleService $vehicles): JsonResponse
    {
        $vehicles->deleteRecord($this->actor($request), 'maintenance', $record);

        return response()->json(['message' => 'Maintenance record deleted.']);
    }

    public function destroyInsurance(Request $request, int $policy, VehicleService $vehicles): JsonResponse
    {
        $vehicles->deleteRecord($this->actor($request), 'insurance', $policy);

        return response()->json(['message' => 'Insurance policy deleted.']);
    }

    public function destroyCost(Request $request, int $cost, VehicleService $vehicles): JsonResponse
    {
        $vehicles->deleteRecord($this->actor($request), 'costs', $cost);

        return response()->json(['message' => 'Vehicle cost deleted.']);
    }

    private function actor(Request $request): User
    {
        $actor = $request->user('web');

        abort_unless($actor instanceof User, 401);

        return $actor;
    }
}
