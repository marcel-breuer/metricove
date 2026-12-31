<?php

namespace Tests\Feature;

use App\Mail\AnalyticsMonthlyDigest;
use App\Models\HouseholdSettings;
use App\Models\ModuleUserPermission;
use App\Models\User;
use App\Models\UtilityMeter;
use App\Models\UtilityReading;
use App\Models\Vehicle;
use App\Models\VehicleCost;
use App\Models\VehicleMaintenanceRecord;
use App\Models\VehicleOdometerReading;
use App\Services\Modules\ModuleManagementService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;
use Mockery;
use Tests\TestCase;

class AnalyticsModuleTest extends TestCase
{
    use RefreshDatabase;

    public function test_report_requires_analytics_access_and_valid_period(): void
    {
        $admin = $this->member(true);
        $member = User::factory()->create(['is_admin' => false, 'is_active' => true]);
        $this->enable($admin, ['analytics']);
        $this->grant($member, 'analytics', ['view' => false]);
        $this->actingAs($member, 'web')->getJson('/api/analytics/reports?year=2026&month=12')->assertForbidden();
        $this->grant($member, 'analytics', ['view' => true]);
        $this->actingAs($member, 'web')->getJson('/api/analytics/reports?year=2026&month=13')->assertUnprocessable();
        $this->getJson('/api/analytics/reports?year=2026&month=12')->assertOk()->assertJsonPath('sections', []);
        auth()->guard('web')->logout();
        $this->getJson('/api/analytics/reports?year=2026&month=12')->assertUnauthorized();
    }

    public function test_report_excludes_another_members_private_readings(): void
    {
        $admin = $this->member(true);
        $viewer = User::factory()->create(['is_admin' => false, 'is_active' => true]);
        $owner = User::factory()->create(['is_admin' => false, 'is_active' => true]);
        $this->enable($admin, ['analytics', 'utilities']);
        $this->grant($viewer, 'analytics', ['view' => true]);
        $this->grant($viewer, 'utilities', ['view' => true]);
        $meter = UtilityMeter::query()->create([
            'owner_user_id' => null, 'created_by_user_id' => $admin->id, 'name' => 'Shared meter',
            'meter_type' => 'electricity', 'unit' => 'kWh', 'is_private' => false,
        ]);
        CarbonImmutable::setTestNow('2026-12-15 12:00:00');
        $this->utilityReading($meter, $owner, true, '987.000000', '2026-12-10');

        $response = $this->actingAs($viewer, 'web')->getJson('/api/analytics/reports?year=2026&month=12')->assertOk();
        $this->assertSame(0, $response->json('sections.utilities.readings.current'));
        $this->assertStringNotContainsString('987.000000', $response->getContent());
        CarbonImmutable::setTestNow();
    }

    public function test_opted_in_monthly_digest_is_sent_once(): void
    {
        Mail::fake();
        $admin = $this->member(true);
        $recipient = User::factory()->create(['is_admin' => false, 'is_active' => true, 'monthly_digest_enabled' => true]);
        $this->enable($admin, ['analytics', 'utilities']);
        $this->grant($recipient, 'analytics', ['view' => true]);
        $this->grant($recipient, 'utilities', ['view' => true]);

        Artisan::call('analytics:send-monthly-digest');
        Artisan::call('analytics:send-monthly-digest');

        Mail::assertSent(AnalyticsMonthlyDigest::class, 1);
    }

    public function test_report_keeps_utility_units_distance_units_and_cost_currencies_separate(): void
    {
        $admin = $this->member(true);
        $viewer = User::factory()->create(['is_admin' => false, 'is_active' => true]);
        $this->enable($admin, ['analytics', 'utilities', 'vehicles']);
        $this->grant($viewer, 'analytics', ['view' => true]);
        $this->grant($viewer, 'utilities', ['view' => true]);
        $this->grant($viewer, 'vehicles', ['view' => true]);
        CarbonImmutable::setTestNow('2026-12-15 12:00:00');

        foreach ([['kWh', 'electricity', '100', '102'], ['m³', 'water', '200', '204']] as [$unit, $type, $before, $after]) {
            $meter = UtilityMeter::query()->create(['owner_user_id' => null, 'created_by_user_id' => $admin->id, 'name' => "Shared {$unit}", 'meter_type' => $type, 'unit' => $unit, 'is_private' => false]);
            $this->utilityReading($meter, null, false, $before, '2026-11-30');
            $this->utilityReading($meter, null, false, $after, '2026-12-10');
        }

        foreach ([['km', '10', '13'], ['mi', '50', '55']] as [$unit, $before, $after]) {
            $vehicle = $this->vehicle($admin, false, $unit);
            $this->odometerReading($vehicle, null, false, $before, '2026-11-30');
            $this->odometerReading($vehicle, null, false, $after, '2026-12-10');
            foreach ([['EUR', '12.50'], ['USD', '7.25']] as [$currency, $amount]) {
                VehicleCost::query()->create(['vehicle_id' => $vehicle->id, 'owner_user_id' => null, 'created_by_user_id' => $admin->id, 'is_private' => false, 'category' => 'fuel', 'amount' => $amount, 'currency' => $currency, 'period_start' => '2026-12-10', 'period' => 'once']);
            }
        }

        $sections = $this->actingAs($viewer, 'web')->getJson('/api/analytics/reports?year=2026&month=12')->assertOk()->json('sections');
        $utilities = collect($sections['utilities']['breakdown'])->keyBy('label');
        $distance = collect($sections['vehicles']['distance_breakdown'])->keyBy('label');
        $costs = collect($sections['vehicles']['cost_breakdown'])->keyBy('label');
        $this->assertSame('1.800000', $utilities['kWh']['current']);
        $this->assertSame('3.600000', $utilities['m³']['current']);
        $this->assertSame('3.000', $distance['km']['current']);
        $this->assertSame('5.000', $distance['mi']['current']);
        $this->assertSame('25.00', $costs['EUR']['current']);
        $this->assertSame('14.50', $costs['USD']['current']);
        CarbonImmutable::setTestNow();
    }

    public function test_failed_monthly_digest_releases_its_idempotency_claim(): void
    {
        $admin = $this->member(true);
        $recipient = User::factory()->create(['is_admin' => false, 'is_active' => true, 'monthly_digest_enabled' => true]);
        $this->enable($admin, ['analytics', 'utilities']);
        $this->grant($recipient, 'analytics', ['view' => true]);
        $this->grant($recipient, 'utilities', ['view' => true]);
        $mailer = Mockery::mock();
        Mail::shouldReceive('to')->once()->with($recipient->email)->andReturn($mailer);
        $mailer->shouldReceive('send')->once()->andThrow(new \RuntimeException('SMTP unavailable'));

        try {
            Artisan::call('analytics:send-monthly-digest');
        } catch (\RuntimeException $exception) {
            $this->assertSame('SMTP unavailable', $exception->getMessage());
        }

        $this->assertDatabaseCount('analytics_digest_deliveries', 0);
    }

    public function test_utility_and_vehicle_values_are_grouped_by_unit_and_hidden_readings_break_intervals(): void
    {
        $admin = $this->member(true);
        $viewer = User::factory()->create(['is_admin' => false, 'is_active' => true]);
        $owner = User::factory()->create(['is_admin' => false, 'is_active' => true]);
        $this->enable($admin, ['analytics', 'utilities', 'vehicles']);
        $this->grant($viewer, 'analytics', ['view' => true, 'create' => true]);
        $this->grant($viewer, 'utilities', ['view' => true]);
        $this->grant($viewer, 'vehicles', ['view' => true]);

        $meter = UtilityMeter::query()->create([
            'owner_user_id' => null, 'created_by_user_id' => $admin->id, 'name' => 'Shared electricity',
            'meter_type' => 'electricity', 'unit' => 'kWh', 'is_private' => false,
        ]);
        $base = CarbonImmutable::today()->subDays(6);
        $this->utilityReading($meter, null, false, '100.000000', $base->format('Y-m-d'));
        $this->utilityReading($meter, $owner, true, '105.000000', $base->addDay()->format('Y-m-d'));
        $this->utilityReading($meter, null, false, '110.000000', $base->addDays(2)->format('Y-m-d'));
        $this->utilityReading($meter, null, false, '111.000000', $base->addDays(3)->format('Y-m-d'));

        $water = UtilityMeter::query()->create([
            'owner_user_id' => null, 'created_by_user_id' => $admin->id, 'name' => 'Shared water',
            'meter_type' => 'water', 'unit' => 'm³', 'is_private' => false,
        ]);
        $this->utilityReading($water, null, false, '10.000000', $base->addDays(2)->format('Y-m-d'));
        $this->utilityReading($water, null, false, '12.125000', $base->addDays(3)->format('Y-m-d'));

        $km = $this->vehicle($admin, false, 'km');
        $this->odometerReading($km, null, false, '100.000', $base->format('Y-m-d'));
        $this->odometerReading($km, null, false, '125.125', $base->addDays(3)->format('Y-m-d'));
        VehicleCost::query()->create([
            'vehicle_id' => $km->id, 'owner_user_id' => null, 'created_by_user_id' => $admin->id,
            'is_private' => false, 'category' => 'fuel', 'amount' => '1.00', 'currency' => 'EUR',
            'period_start' => $base->addDays(4)->format('Y-m-d'), 'period' => 'once', 'fuel_odometer_value' => '140.000',
        ]);
        VehicleMaintenanceRecord::query()->create([
            'vehicle_id' => $km->id, 'owner_user_id' => null, 'created_by_user_id' => $admin->id,
            'is_private' => false, 'title' => 'Service', 'service_type' => 'service',
            'occurred_on' => $base->addDays(5)->format('Y-m-d'), 'odometer_value' => '150.000',
        ]);
        $mi = $this->vehicle($admin, false, 'mi');
        $this->odometerReading($mi, null, false, '10.000', $base->format('Y-m-d'));
        $this->odometerReading($mi, null, false, '14.000', $base->addDays(3)->format('Y-m-d'));
        $privateVehicle = $this->vehicle($owner, true, 'km');
        $this->odometerReading($privateVehicle, $owner, true, '50.000', $base->format('Y-m-d'));
        $this->odometerReading($privateVehicle, $owner, true, '900.000', $base->addDays(3)->format('Y-m-d'));

        $this->createWidget($viewer, 'utilities.consumption', '30d');
        $this->createWidget($viewer, 'vehicles.distance', '30d');
        $this->actingAs($viewer, 'web')->postJson('/api/analytics/widgets', [
            'metric_key' => 'utilities.consumption', 'range_key' => '30d', 'chart_type' => 'bar',
            'measure_key' => 'value', 'group_key' => 'record',
        ])->assertCreated()->assertJsonPath('widget.measure_key', 'value')->assertJsonPath('widget.group_key', 'record');
        $dashboard = $this->actingAs($viewer, 'web')->getJson('/api/analytics/dashboard')->assertOk();
        $utility = collect($dashboard->json('widgets'))->firstWhere('metric_key', 'utilities.consumption');
        $vehicle = collect($dashboard->json('widgets'))->firstWhere('metric_key', 'vehicles.distance');
        $readingsWidget = collect($dashboard->json('widgets'))->first(fn (array $widget): bool => $widget['measure_key'] === 'value');

        $this->assertSame('1.000000', collect($utility['series'])->firstWhere('label', 'kWh')['total']);
        $this->assertSame('2.125000', collect($utility['series'])->firstWhere('label', 'm³')['total']);
        $this->assertSame('50.000', collect($vehicle['series'])->firstWhere('label', 'km')['total']);
        $this->assertSame('4.000', collect($vehicle['series'])->firstWhere('label', 'mi')['total']);
        $this->assertSame('321.000000', collect($readingsWidget['series'])->firstWhere('label', 'Shared electricity')['total']);
        $this->assertStringNotContainsString('900.000', json_encode($dashboard->json(), JSON_THROW_ON_ERROR));
    }

    public function test_report_rounds_a_percentage_change_that_does_not_terminate(): void
    {
        $admin = $this->member(true);
        $this->enable($admin, ['analytics', 'utilities']);
        $this->grant($admin, 'analytics', ['view' => true]);
        $this->grant($admin, 'utilities', ['view' => true]);
        CarbonImmutable::setTestNow('2026-12-15 12:00:00');
        $meter = UtilityMeter::query()->create(['owner_user_id' => null, 'created_by_user_id' => $admin->id, 'name' => 'Shared', 'meter_type' => 'electricity', 'unit' => 'kWh', 'is_private' => false]);
        foreach (['2026-10-31' => '100', '2026-11-30' => '103', '2026-12-10' => '107'] as $date => $value) {
            $this->utilityReading($meter, null, false, $value, $date);
        }

        $this->actingAs($admin, 'web')->getJson('/api/analytics/reports?year=2026&month=12')->assertOk()
            ->assertJsonPath('sections.utilities.breakdown.0.percent_delta', 9.090909);
        CarbonImmutable::setTestNow();
    }

    public function test_utility_change_spreads_only_the_days_inside_the_analytics_report_range(): void
    {
        $admin = $this->member(true);
        $this->enable($admin, ['analytics', 'utilities']);
        $this->grant($admin, 'analytics', ['view' => true]);
        $this->grant($admin, 'utilities', ['view' => true]);
        CarbonImmutable::setTestNow('2027-01-15 12:00:00');
        $meter = UtilityMeter::query()->create([
            'owner_user_id' => null, 'created_by_user_id' => $admin->id, 'name' => 'Range meter',
            'meter_type' => 'electricity', 'unit' => 'kWh', 'is_private' => false,
        ]);
        $this->utilityReading($meter, null, false, '100', '2026-11-30');
        $this->utilityReading($meter, null, false, '132', '2027-01-01');

        $response = $this->actingAs($admin, 'web')->getJson('/api/analytics/reports?year=2026&month=12')->assertOk();
        $this->assertSame('31.000000', $response->json('sections.utilities.breakdown.0.current'));
        $this->assertSame('1.000000', $response->json('sections.utilities.breakdown.0.previous'));
        CarbonImmutable::setTestNow();
    }

    private function member(bool $admin): User
    {
        HouseholdSettings::query()->whereKey(1)->update(['setup_completed_at' => now()]);

        return User::factory()->create(['is_admin' => $admin, 'is_active' => true]);
    }

    /** @param list<string> $modules */
    private function enable(User $admin, array $modules): void
    {
        foreach ($modules as $module) {
            app(ModuleManagementService::class)->setEnabled($admin, $module, true);
        }
    }

    /** @param array{view?: bool, create?: bool, edit?: bool, manage?: bool} $capabilities */
    private function grant(User $member, string $module, array $capabilities): void
    {
        ModuleUserPermission::query()->updateOrCreate(
            ['user_id' => $member->id, 'module_key' => $module],
            [
                'can_view' => $capabilities['view'] ?? false,
                'can_create' => $capabilities['create'] ?? false,
                'can_edit' => $capabilities['edit'] ?? false,
                'can_manage' => $capabilities['manage'] ?? false,
            ],
        );
    }

    private function createWidget(User $owner, string $metric, string $range): void
    {
        $this->actingAs($owner, 'web')->postJson('/api/analytics/widgets', [
            'metric_key' => $metric,
            'range_key' => $range,
            'chart_type' => 'line',
        ])->assertCreated();
    }

    private function utilityReading(UtilityMeter $meter, ?User $owner, bool $private, string $value, string $date): void
    {
        UtilityReading::query()->create([
            'utility_meter_id' => $meter->id,
            'owner_user_id' => $private ? $owner?->id : null,
            'created_by_user_id' => $owner?->id ?? $meter->created_by_user_id,
            'is_private' => $private,
            'reading_date' => $date,
            'value' => $value,
        ]);
    }

    private function vehicle(User $owner, bool $private, string $unit): Vehicle
    {
        return Vehicle::query()->create([
            'owner_user_id' => $private ? $owner->id : null,
            'created_by_user_id' => $owner->id,
            'name' => fake()->unique()->word(),
            'make' => 'Example',
            'model' => 'Model',
            'fuel_type' => 'petrol',
            'odometer_unit' => $unit,
            'is_private' => $private,
        ]);
    }

    private function odometerReading(Vehicle $vehicle, ?User $owner, bool $private, string $value, string $date): void
    {
        VehicleOdometerReading::query()->create([
            'vehicle_id' => $vehicle->id,
            'owner_user_id' => $private ? $owner?->id : null,
            'created_by_user_id' => $owner?->id ?? $vehicle->created_by_user_id,
            'is_private' => $private,
            'reading_date' => $date,
            'value' => $value,
        ]);
    }
}
