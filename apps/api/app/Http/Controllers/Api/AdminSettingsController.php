<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateAiProviderSettingsRequest;
use App\Http\Requests\UpdateMcpActivityRetentionRequest;
use App\Http\Requests\UpdateMeasurementUnitsRequest;
use App\Http\Requests\UpdateNetworkAccessSettingsRequest;
use App\Models\HouseholdSettings;
use App\Models\User;
use App\Services\AI\AiProviderConfiguration;
use App\Services\NetworkAccess\ClientIpResolver;
use App\Services\NetworkAccess\NetworkAccessConfiguration;
use App\Services\Settings\MeasurementUnitSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminSettingsController extends Controller
{
    public function updateMcpActivityRetention(UpdateMcpActivityRetentionRequest $request): JsonResponse
    {
        HouseholdSettings::query()->whereKey(1)->update(['mcp_activity_retention_days' => $request->validated('retention_days')]);

        return response()->json(['retention_days' => (int) HouseholdSettings::query()->value('mcp_activity_retention_days')]);
    }

    public function show(
        Request $request,
        AiProviderConfiguration $configuration,
        NetworkAccessConfiguration $networkAccess,
        MeasurementUnitSettings $measurementUnits,
        ClientIpResolver $clientIpResolver,
    ): JsonResponse {
        return response()->json([
            'ai' => $configuration->forAdmin(),
            'network_access' => $networkAccess->forAdmin($clientIpResolver->resolve($request)),
            'measurement_units' => $measurementUnits->forAdmin(),
            'mcp_activity_retention_days' => (int) HouseholdSettings::query()->value('mcp_activity_retention_days'),
        ]);
    }

    public function updateMeasurementUnits(UpdateMeasurementUnitsRequest $request, MeasurementUnitSettings $configuration): JsonResponse
    {
        $actor = $request->user('web');
        abort_unless($actor instanceof User, 401);

        /** @var array{units: list<string>|null} $validated */
        $validated = $request->validated();
        $configuration->update($actor, $validated['units']);

        return response()->json([
            'message' => 'Measurement units saved.',
            'measurement_units' => $configuration->forAdmin(),
        ]);
    }

    public function update(UpdateAiProviderSettingsRequest $request, AiProviderConfiguration $configuration): JsonResponse
    {
        $actor = $request->user('web');
        abort_unless($actor instanceof User, 401);

        $validated = $request->validated();
        if (isset($validated['mcp_activity_retention_days'])) {
            HouseholdSettings::query()->whereKey(1)->update(['mcp_activity_retention_days' => $validated['mcp_activity_retention_days']]);
        }

        return response()->json([
            'message' => 'General settings saved.',
            'ai' => $configuration->update($actor, $request->validated()),
            'mcp_activity_retention_days' => (int) HouseholdSettings::query()->value('mcp_activity_retention_days'),
        ]);
    }

    public function updateNetworkAccess(
        UpdateNetworkAccessSettingsRequest $request,
        NetworkAccessConfiguration $configuration,
        ClientIpResolver $clientIpResolver,
    ): JsonResponse {
        $actor = $request->user('web');
        abort_unless($actor instanceof User, 401);

        $validated = $request->validated();
        $clientIp = $clientIpResolver->resolve($request);
        if ($validated['allowed_ip_ranges'] !== []
            && ! $configuration->includesClientAddress($validated['allowed_ip_ranges'], $clientIp)
            && ! $request->boolean('confirm_lockout')) {
            return response()->json([
                'message' => 'The new allowlist does not include the current client address.',
                'reason' => 'network_access_lockout',
            ], 409);
        }

        $configuration->update($actor, $validated['allowed_ip_ranges']);

        return response()->json([
            'message' => 'Network access settings saved.',
            'network_access' => $configuration->forAdmin($clientIp),
        ]);
    }
}
