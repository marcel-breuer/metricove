<?php

namespace Tests\Feature;

use App\Models\HouseholdSettings;
use App\Models\HouseholdTask;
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

    public function test_shopping_dashboard_chooses_an_open_list_only_when_no_list_was_requested(): void
    {
        $admin = $this->member(true);
        $this->enable($admin, ['shopping']);
        $this->grant($admin, 'shopping', ['view' => true, 'create' => true]);

        $openListId = (int) $this->actingAs($admin, 'web')->postJson('/api/shopping/lists', [
            'name' => 'B Open list',
        ])->assertCreated()->json('list.id');
        $this->actingAs($admin, 'web')->postJson("/api/shopping/lists/{$openListId}/items", [
            'name' => 'Oats',
        ])->assertCreated();
        $emptyListId = (int) $this->actingAs($admin, 'web')->postJson('/api/shopping/lists', [
            'name' => 'A Empty default',
        ])->assertCreated()->json('list.id');

        $defaultDashboard = $this->actingAs($admin, 'web')->getJson('/api/dashboard/today')->assertOk();
        $this->assertSame($emptyListId, $defaultDashboard->json('cards.shopping.lists.0.id'));
        $this->assertSame($openListId, $defaultDashboard->json('cards.shopping.active_list.id'));
        $this->assertSame('Oats', $defaultDashboard->json('cards.shopping.items.0.name'));

        $explicitDashboard = $this->actingAs($admin, 'web')->getJson('/api/dashboard/today?shopping_list_id='.$emptyListId)->assertOk();
        $this->assertSame($emptyListId, $explicitDashboard->json('cards.shopping.active_list.id'));
        $this->assertSame([], $explicitDashboard->json('cards.shopping.items'));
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

    public function test_layout_is_private_to_the_member_and_reset_restores_defaults(): void
    {
        $endpoint = '/api/profile/today-layout';
        $admin = $this->member(true);
        $viewer = $this->member();
        $this->enable($admin, ['tasks', 'analytics']);
        foreach ([$admin, $viewer] as $member) {
            $this->grant($member, 'tasks', ['view' => true]);
            $this->grant($member, 'analytics', ['view' => true]);
        }

        $layout = [
            ['key' => 'analytics', 'hidden' => true, 'size' => 'small'],
            ['key' => 'due', 'hidden' => false, 'size' => 'large'],
        ];

        $this->actingAs($viewer, 'web')->getJson($endpoint)->assertOk()->assertExactJson(['layout' => []]);
        $this->putJson($endpoint, ['layout' => $layout, 'user_id' => $admin->id])->assertOk()->assertExactJson(['layout' => $layout]);
        $this->actingAs($admin, 'web')->getJson($endpoint)->assertOk()->assertExactJson(['layout' => []]);
        $this->actingAs($viewer, 'web')->getJson($endpoint)->assertOk()->assertExactJson(['layout' => $layout]);
        $this->deleteJson($endpoint)->assertOk()->assertExactJson(['layout' => []]);
        $this->assertNull($viewer->refresh()->today_layout);
        $this->getJson($endpoint)->assertOk()->assertExactJson(['layout' => []]);
        $this->putJson($endpoint, ['layout' => []])->assertOk()->assertExactJson(['layout' => []]);
    }

    public function test_layout_ignores_disabled_modules_and_revoked_view_permissions(): void
    {
        $endpoint = '/api/profile/today-layout';
        $admin = $this->member(true);
        $viewer = $this->member();
        $this->enable($admin, ['shopping', 'pantry', 'utilities']);
        foreach (['shopping', 'pantry', 'utilities'] as $module) {
            $this->grant($viewer, $module, ['view' => true]);
        }

        $layout = [
            ['key' => 'shopping', 'hidden' => true, 'size' => 'large'],
            ['key' => 'pantry', 'hidden' => false, 'size' => 'large'],
            ['key' => 'readings', 'hidden' => false, 'size' => 'small'],
        ];

        $this->actingAs($viewer, 'web')->putJson($endpoint, ['layout' => $layout])
            ->assertOk()->assertExactJson(['layout' => $layout]);

        app(ModuleManagementService::class)->setEnabled($admin, 'shopping', false);
        $this->grant($viewer, 'pantry', []);
        $this->getJson($endpoint)->assertOk()->assertExactJson(['layout' => [$layout[2]]]);
        $this->assertSame($layout, $viewer->refresh()->today_layout);
        $this->getJson('/api/dashboard/today')->assertOk()
            ->assertJsonMissingPath('cards.shopping')->assertJsonMissingPath('cards.pantry')
            ->assertJsonPath('cards.readings.utilities', [])->assertJsonMissingPath('cards.readings.vehicles');

        $this->putJson($endpoint, ['layout' => $layout])
            ->assertOk()->assertExactJson(['layout' => [$layout[2]]]);
        $this->assertSame([$layout[2]], $viewer->refresh()->today_layout);
    }

    public function test_layout_endpoints_require_an_active_member(): void
    {
        $endpoint = '/api/profile/today-layout';
        $inactive = $this->member();
        $inactive->forceFill(['is_active' => false])->save();

        foreach (['GET', 'PUT', 'DELETE'] as $method) {
            $this->json($method, $endpoint, ['layout' => []])->assertUnauthorized();
            $this->actingAs($inactive, 'web')->json($method, $endpoint, ['layout' => []])->assertUnauthorized();
        }
    }

    public function test_layout_validation_requires_a_bounded_list_of_well_formed_unique_widgets(): void
    {
        $endpoint = '/api/profile/today-layout';
        $this->actingAs($this->member(), 'web');
        $valid = ['key' => 'due', 'hidden' => false, 'size' => 'small'];

        $this->putJson($endpoint, [])->assertUnprocessable()->assertJsonValidationErrors('layout');
        $this->putJson($endpoint, ['layout' => ['widget' => $valid]])->assertUnprocessable()->assertJsonValidationErrors('layout');
        $this->putJson($endpoint, ['layout' => array_fill(0, 7, $valid)])->assertUnprocessable()->assertJsonValidationErrors('layout');
        $this->putJson($endpoint, ['layout' => [$valid, $valid]])->assertUnprocessable()->assertJsonValidationErrors('layout.1.key');
        $this->putJson($endpoint, ['layout' => [['key' => 'unknown', 'hidden' => 'true', 'size' => 'medium']]])
            ->assertUnprocessable()->assertJsonValidationErrors(['layout.0.key', 'layout.0.hidden', 'layout.0.size']);
    }

    public function test_due_tasks_are_found_behind_more_than_200_older_completed_tasks(): void
    {
        $admin = $this->member(true);
        $this->enable($admin, ['tasks']);
        $this->grant($admin, 'tasks', ['view' => true]);
        $row = [
            'created_by_user_id' => $admin->id, 'is_private' => false, 'timezone' => 'UTC', 'priority' => 'low',
            'recurrence_interval' => 1, 'occurrence_number' => 1, 'version' => 1,
        ];
        HouseholdTask::query()->insert(array_map(fn (int $number): array => [
            ...$row, 'title' => "Done {$number}", 'is_completed' => true, 'due_at' => now()->subDays(30), 'completed_at' => now()->subDays(29),
        ], range(1, 200)));

        $this->actingAs($admin, 'web')->getJson('/api/dashboard/today')->assertOk()
            ->assertJsonPath('cards.due.tasks', [])->assertJsonPath('first_run', false);

        HouseholdTask::query()->insert([...$row, 'title' => 'Still due', 'is_completed' => false, 'due_at' => now()]);

        $this->getJson('/api/dashboard/today')->assertOk()
            ->assertJsonCount(1, 'cards.due.tasks')->assertJsonPath('cards.due.tasks.0.title', 'Still due');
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
