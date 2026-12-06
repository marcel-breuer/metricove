<?php

namespace Tests\Feature;

use App\Models\HouseholdSettings;
use App\Models\ModuleUserPermission;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleCost;
use App\Models\VehicleMaintenanceRecord;
use App\Models\VehicleOdometerReading;
use App\Services\Modules\ModuleManagementService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TodayDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_only_includes_enabled_modules_granted_to_the_member(): void
    {
        $admin = $this->member(true);
        $viewer = $this->member();
        $this->enable($admin, ['tasks', 'shopping', 'pantry']);
        $this->grant($viewer, 'tasks', ['view' => true]);
        $this->grant($viewer, 'shopping', []);
        $this->grant($viewer, 'pantry', []);

        $privateListId = (int) $this->actingAs($admin, 'web')->postJson('/api/shopping/lists', [
            'name' => 'Private shopping metadata', 'visibility' => 'private',
        ])->assertCreated()->json('list.id');

        $response = $this->actingAs($viewer, 'web')->getJson("/api/dashboard/today?shopping_list_id={$privateListId}")->assertOk();

        $response->assertJsonStructure(['date', 'first_run', 'onboarding_modules', 'cards' => ['due']]);
        $response->assertJsonMissingPath('cards.shopping');
        $response->assertJsonMissingPath('cards.pantry');
        $this->assertStringNotContainsString('Private shopping metadata', $response->getContent());
        $this->assertSame(CarbonImmutable::today()->toDateString(), $response->json('date'));
    }

    public function test_dashboard_keeps_private_tasks_hidden_from_an_admin_and_returns_first_run_actions(): void
    {
        $admin = $this->member(true);
        $owner = $this->member();
        $this->enable($admin, ['tasks']);
        $this->grant($admin, 'tasks', ['view' => true, 'create' => true, 'manage' => true]);
        $this->grant($owner, 'tasks', ['view' => true, 'create' => true]);

        $dueAt = CarbonImmutable::today()->setTime(12, 0)->toIso8601String();
        $this->actingAs($owner, 'web')->postJson('/api/tasks', [
            'title' => 'Private task detail', 'visibility' => 'private', 'due_at' => $dueAt,
            'timezone' => config('app.timezone'), 'priority' => 'medium',
        ])->assertCreated();

        $dashboard = $this->actingAs($admin, 'web')->getJson('/api/dashboard/today')->assertOk();

        $this->assertStringNotContainsString('Private task detail', $dashboard->getContent());
        $this->assertTrue($dashboard->json('first_run'));
        $this->assertContains('tasks', $dashboard->json('onboarding_modules'));
        $dashboard->assertJsonPath('cards.due.tasks', []);
    }

    public function test_dashboard_rejects_non_positive_shopping_list_selection(): void
    {
        $viewer = $this->member();

        $this->actingAs($viewer, 'web')->getJson('/api/dashboard/today?shopping_list_id=0')->assertUnprocessable();
    }

    public function test_manage_without_create_does_not_add_a_module_to_onboarding_actions(): void
    {
        $admin = $this->member(true);
        $this->enable($admin, ['tasks']);
        $this->grant($admin, 'tasks', ['view' => true, 'manage' => true]);

        $dashboard = $this->actingAs($admin, 'web')->getJson('/api/dashboard/today')->assertOk();

        $this->assertNotContains('tasks', $dashboard->json('onboarding_modules'));
    }

    public function test_private_utility_and_vehicle_readings_are_not_visible_to_an_administrator(): void
    {
        $admin = $this->member(true);
        $owner = $this->member();
        $this->enable($admin, ['utilities', 'vehicles']);
        $this->grant($admin, 'utilities', ['view' => true]);
        $this->grant($admin, 'vehicles', ['view' => true]);
        $this->grant($owner, 'utilities', ['view' => true, 'create' => true]);
        $this->grant($owner, 'vehicles', ['view' => true, 'create' => true]);

        $meterId = (int) $this->actingAs($owner, 'web')->postJson('/api/utilities/meters', [
            'name' => 'Private meter detail', 'meter_type' => 'electricity', 'visibility' => 'private',
        ])->assertCreated()->json('meter.id');
        $this->actingAs($owner, 'web')->postJson("/api/utilities/meters/{$meterId}/readings", [
            'reading_date' => CarbonImmutable::today()->toDateString(), 'value' => '123456',
        ])->assertCreated();

        $vehicle = Vehicle::query()->create([
            'owner_user_id' => $owner->id, 'created_by_user_id' => $owner->id, 'name' => 'Private vehicle detail',
            'make' => 'Example', 'model' => 'Model', 'fuel_type' => 'petrol', 'odometer_unit' => 'km', 'is_private' => true,
        ]);
        VehicleOdometerReading::query()->create([
            'vehicle_id' => $vehicle->id, 'owner_user_id' => $owner->id, 'created_by_user_id' => $owner->id,
            'is_private' => true, 'reading_date' => CarbonImmutable::today()->toDateString(), 'value' => '98765.000',
        ]);

        $dashboard = $this->actingAs($admin, 'web')->getJson('/api/dashboard/today')->assertOk();

        $this->assertStringNotContainsString('Private meter detail', $dashboard->getContent());
        $this->assertStringNotContainsString('123456', $dashboard->getContent());
        $this->assertStringNotContainsString('Private vehicle detail', $dashboard->getContent());
        $this->assertStringNotContainsString('98765.000', $dashboard->getContent());
        $dashboard->assertJsonPath('cards.readings.utilities', [])->assertJsonPath('cards.readings.vehicles', []);
        $this->assertTrue($dashboard->json('first_run'));

        $ownerDashboard = $this->actingAs($owner, 'web')->getJson('/api/dashboard/today')->assertOk();
        $ownerDashboard->assertJsonPath('cards.readings.utilities.0.meter_name', 'Private meter detail')
            ->assertJsonPath('cards.readings.utilities.0.value', '123456.000000')
            ->assertJsonPath('cards.readings.vehicles.0.vehicle_name', 'Private vehicle detail')
            ->assertJsonPath('cards.readings.vehicles.0.value', '98765.000');
    }

    public function test_dashboard_latest_vehicle_reading_uses_the_latest_visible_odometer_source(): void
    {
        $admin = $this->member(true);
        $owner = $this->member();
        $this->enable($admin, ['vehicles']);
        $this->grant($admin, 'vehicles', ['view' => true, 'create' => true, 'manage' => true]);
        $vehicle = Vehicle::query()->create([
            'owner_user_id' => null, 'created_by_user_id' => $admin->id, 'name' => 'Audi S3',
            'make' => 'Audi', 'model' => 'S3', 'fuel_type' => 'petrol', 'odometer_unit' => 'km', 'is_private' => false,
        ]);
        $odometerDate = CarbonImmutable::today()->subDays(16)->format('Y-m-d');
        VehicleOdometerReading::query()->create([
            'vehicle_id' => $vehicle->id, 'owner_user_id' => null, 'created_by_user_id' => $admin->id,
            'is_private' => false, 'reading_date' => $odometerDate, 'value' => '63795.000',
        ]);
        $fuelDate = CarbonImmutable::today()->subDays(6)->format('Y-m-d');
        VehicleCost::query()->create([
            'vehicle_id' => $vehicle->id, 'owner_user_id' => null, 'created_by_user_id' => $admin->id,
            'is_private' => false, 'category' => 'fuel', 'amount' => '1.00', 'currency' => 'EUR',
            'period_start' => $fuelDate, 'period' => 'once', 'fuel_odometer_value' => '64242.000',
        ]);
        VehicleMaintenanceRecord::query()->create([
            'vehicle_id' => $vehicle->id, 'owner_user_id' => $owner->id, 'created_by_user_id' => $owner->id,
            'is_private' => true, 'title' => 'Private service', 'service_type' => 'service',
            'occurred_on' => CarbonImmutable::today()->format('Y-m-d'), 'odometer_value' => '65000.000',
        ]);

        $dashboard = $this->actingAs($admin, 'web')->getJson('/api/dashboard/today')->assertOk();

        $dashboard->assertJsonPath('cards.readings.vehicles.0.vehicle_name', 'Audi S3')
            ->assertJsonPath('cards.readings.vehicles.0.reading_date', $fuelDate)
            ->assertJsonPath('cards.readings.vehicles.0.value', '64242.000')
            ->assertJsonPath('cards.readings.vehicles.0.source', 'fuel');
        $this->assertStringNotContainsString('65000.000', $dashboard->getContent());
    }

    private function member(bool $admin = false): User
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
}
