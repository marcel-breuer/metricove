<?php

namespace Tests\Feature;

use App\Models\HouseholdReminder;
use App\Models\HouseholdSettings;
use App\Models\ModuleUserPermission;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleMaintenanceRecord;
use App\Services\Modules\ModuleManagementService;
use App\Services\Reminders\ReminderService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** MCP tools that mirror REST operations: checklists, deletions, corrections, reminders and discovery lists. */
class McpOperationalCoverageTest extends TestCase
{
    use RefreshDatabase;

    public function test_discovery_exposes_the_approval_guide_and_prompts_without_data(): void
    {
        $admin = $this->admin();
        $secret = $this->createToken($admin, ['core:profile:view']);

        $resources = $this->mcp($secret, 'resources/list')->assertOk()->json('result.resources');
        $this->assertContains('metricove://mcp/approval-workflow', array_column($resources, 'uri'));
        $guide = $this->mcp($secret, 'resources/read', ['uri' => 'metricove://mcp/approval-workflow'])->assertOk();
        $this->assertStringContainsString('complete_approved_mcp_change', $guide->json('result.contents.0.text'));

        $prompts = $this->mcp($secret, 'prompts/list')->assertOk()->json('result.prompts');
        $this->assertEqualsCanonicalizing(
            ['weekly_household_review', 'propose_change_with_approval'],
            array_column($prompts, 'name'),
        );
    }

    public function test_reminders_read_tool_requires_its_core_scope_and_stays_personal(): void
    {
        $admin = $this->admin();
        $withoutScope = $this->createToken($admin, ['core:profile:view']);
        $this->assertNotContains('list_visible_reminders', $this->toolNames($withoutScope));
        $this->assertToolRejected($this->mcp($withoutScope, 'tools/call', ['name' => 'list_visible_reminders', 'arguments' => (object) []]));

        $secret = $this->createToken($admin, ['core:reminders:view']);
        $this->assertContains('list_visible_reminders', $this->toolNames($secret));
        $result = $this->structured($this->mcp($secret, 'tools/call', ['name' => 'list_visible_reminders', 'arguments' => (object) []])->assertOk());
        $this->assertSame([], $result['reminders']);
        $this->assertSame(0, $result['unread_count']);

        $this->actingAs($admin, 'web')->patchJson('/api/profile/mcp/permissions', [
            'module_permissions' => ['reminders' => ['level' => 'no_access']],
        ])->assertOk();
        $this->assertNotContains('list_visible_reminders', $this->toolNames($secret));
    }

    public function test_vehicle_charging_mcp_previews_require_approval_and_batch_import_deduplicates_sessions(): void
    {
        $admin = $this->admin();
        $this->grant($admin, 'vehicles', ['view' => true, 'create' => true, 'manage' => true]);
        $this->enable($admin, 'vehicles');
        $vehicleId = (int) $this->actingAs($admin, 'web')->postJson('/api/vehicles', [
            'name' => 'EV', 'make' => 'Volvo', 'model' => 'EX30', 'fuel_type' => 'electric', 'odometer_unit' => 'km', 'visibility' => 'private',
        ])->assertCreated()->json('vehicle.id');
        $secret = $this->createToken($admin, ['vehicles:view', 'vehicles:create']);
        $names = $this->toolNames($secret);
        $this->assertContains('preview_add_vehicle_charging', $names);
        $this->assertContains('preview_import_vehicle_charging_sessions', $names);

        $single = $this->preview($secret, 'preview_add_vehicle_charging', [
            'vehicle_id' => $vehicleId, 'date' => '2026-10-01', 'kwh' => '20.000', 'total_cost' => '8.00',
            'currency' => 'EUR', 'charger_type' => 'home', 'odometer' => '10000', 'full_charge' => true,
        ]);
        $this->assertSame('pending', DB::table('mcp_action_previews')->where('id', $single)->value('state'));
        $this->approve($admin, $single);
        $this->complete($secret, $single)->assertOk();

        $sessions = [
            ['date' => '2026-10-02', 'kwh' => '12.5', 'total_cost' => '4.00', 'charger_type' => 'ac', 'location' => 'Home', 'external_session_id' => 'session-1'],
            ['date' => '2026-10-03', 'kwh' => '10', 'total_cost' => '3.20', 'external_session_id' => 'session-2'],
        ];
        $batch = $this->preview($secret, 'preview_import_vehicle_charging_sessions', [
            'vehicle_id' => $vehicleId, 'currency' => 'EUR', 'sessions' => $sessions,
        ]);
        $this->approve($admin, $batch);
        $this->complete($secret, $batch)->assertOk();
        $retry = $this->preview($secret, 'preview_import_vehicle_charging_sessions', [
            'vehicle_id' => $vehicleId, 'currency' => 'EUR', 'sessions' => [$sessions[0], ['date' => '2026-10-04', 'kwh' => '5', 'total_cost' => '1.60', 'external_session_id' => 'session-3']],
        ]);
        $this->approve($admin, $retry);
        $this->complete($secret, $retry)->assertOk();
        $this->assertDatabaseCount('vehicle_costs', 4);
        $this->assertDatabaseHas('vehicle_costs', ['vehicle_id' => $vehicleId, 'external_session_id' => 'session-1']);

        $read = $this->structured($this->tool($secret, 'list_visible_vehicle_records', ['vehicle_id' => $vehicleId, 'type' => 'costs']));
        $charging = collect($read['costs'])->where('category', 'charging')->firstWhere('charging_kwh', '20.000');
        $this->assertSame('20.000', $charging['charging_kwh']);
        $this->assertSame('home', $charging['charging_charger_type']);

        $invalid = $this->tool($secret, 'preview_add_vehicle_charging', [
            'vehicle_id' => $vehicleId, 'date' => '2026-10-05', 'kwh' => '3', 'total_cost' => '1.00',
            'currency' => 'EUR', 'charger_type' => 'dc', 'start_soc' => 80, 'end_soc' => 20,
        ]);
        $this->assertToolRejected($invalid);
        $tooMany = array_fill(0, 101, ['date' => '2026-10-06', 'kwh' => '1', 'total_cost' => '0.40']);
        $this->assertToolRejected($this->tool($secret, 'preview_import_vehicle_charging_sessions', [
            'vehicle_id' => $vehicleId, 'currency' => 'EUR', 'sessions' => $tooMany,
        ]));

        app(ModuleManagementService::class)->setEnabled($admin, 'vehicles', false);
        $this->assertToolRejected($this->tool($secret, 'preview_add_vehicle_charging', [
            'vehicle_id' => $vehicleId, 'date' => '2026-10-07', 'kwh' => '1', 'total_cost' => '0.40',
            'currency' => 'EUR', 'charger_type' => 'home',
        ]));
    }

    public function test_vehicle_cost_mcp_supports_optional_fuel_details_for_add_and_update(): void
    {
        $admin = $this->admin();
        $this->grant($admin, 'vehicles', ['view' => true, 'create' => true, 'edit' => true, 'manage' => true]);
        $this->enable($admin, 'vehicles');
        $vehicleId = $this->createVehicle($admin, 'private', 'Fuel car');
        $this->actingAs($admin, 'web')->postJson("/api/vehicles/{$vehicleId}/costs", [
            'category' => 'fuel', 'amount' => '100.00', 'currency' => 'EUR', 'period_start' => '2026-10-01',
            'period' => 'once', 'fuel_liters' => '50', 'fuel_unit_price' => '2', 'fuel_odometer_value' => '1000', 'fuel_full_tank' => true,
        ])->assertCreated();

        $secret = $this->createToken($admin, ['vehicles:view', 'vehicles:create', 'vehicles:edit']);
        $created = $this->preview($secret, 'preview_add_vehicle_cost', [
            'vehicle_id' => $vehicleId, 'category' => 'fuel', 'amount' => '80.00', 'currency' => 'EUR',
            'period_start' => '2026-10-02', 'period' => 'once', 'fuel_liters' => '40', 'fuel_unit_price' => '2',
            'fuel_odometer_value' => '1500', 'fuel_full_tank' => true,
        ]);
        $this->assertDatabaseCount('vehicle_costs', 1);
        $this->approve($admin, $created);
        $this->complete($secret, $created);

        $records = $this->structured($this->tool($secret, 'list_visible_vehicle_records', ['vehicle_id' => $vehicleId, 'type' => 'costs']));
        $fuel = collect($records['costs'])->firstWhere('fuel_odometer_value', '1500.000');
        $this->assertSame('40.000', $fuel['fuel_liters']);
        $this->assertSame('8.000', $fuel['fuel_consumption_l_per_100km']);
        $this->assertSame('0.1600', $fuel['fuel_cost_per_km']);

        $costId = (int) $fuel['id'];
        $updated = $this->preview($secret, 'preview_update_vehicle_cost', [
            'cost_id' => $costId, 'category' => 'fuel', 'amount' => '60.00', 'currency' => 'EUR',
            'period_start' => '2026-10-02', 'period' => 'once', 'fuel_liters' => '30', 'fuel_unit_price' => '2',
            'fuel_odometer_value' => '2000', 'fuel_full_tank' => true,
        ]);
        $this->approve($admin, $updated);
        $this->complete($secret, $updated);
        $records = $this->structured($this->tool($secret, 'list_visible_vehicle_records', ['vehicle_id' => $vehicleId, 'type' => 'costs']));
        $fuel = collect($records['costs'])->firstWhere('id', $costId);
        $this->assertSame('30.000', $fuel['fuel_liters']);
        $this->assertSame('3.000', $fuel['fuel_consumption_l_per_100km']);
        $this->assertSame('0.0600', $fuel['fuel_cost_per_km']);

        $withoutFuelDetails = $this->preview($secret, 'preview_add_vehicle_cost', [
            'vehicle_id' => $vehicleId, 'category' => 'fuel', 'amount' => '10.00', 'currency' => 'EUR',
            'period_start' => '2026-10-03', 'period' => 'once',
        ]);
        $this->approve($admin, $withoutFuelDetails);
        $this->complete($secret, $withoutFuelDetails);
        $this->assertDatabaseHas('vehicle_costs', ['category' => 'fuel', 'fuel_liters' => null, 'fuel_unit_price' => null, 'fuel_full_tank' => false]);

        $this->assertToolRejected($this->tool($secret, 'preview_add_vehicle_cost', [
            'vehicle_id' => $vehicleId, 'category' => 'tax', 'amount' => '20.00', 'currency' => 'EUR',
            'period_start' => '2026-10-04', 'period' => 'once', 'fuel_liters' => '10',
        ]));
    }

    public function test_discovery_reads_respect_privacy_scope_and_pagination_limits(): void
    {
        $admin = $this->admin();
        $member = User::factory()->create(['is_admin' => false, 'is_active' => true]);
        foreach ([$admin, $member] as $user) {
            $this->grant($user, 'vehicles', ['view' => true, 'create' => true, 'edit' => true, 'manage' => true]);
        }
        $this->enable($admin, 'vehicles');
        $privateVehicle = $this->createVehicle($admin, 'private', 'Admin only car');
        $sharedVehicle = $this->createVehicle($admin, 'household', 'Shared car');
        $this->actingAs($admin, 'web')->postJson("/api/vehicles/{$sharedVehicle}/maintenance", [
            'title' => 'Winter tyres', 'service_type' => 'tires', 'occurred_on' => '2026-10-01',
        ])->assertCreated();
        foreach (['2026-10-01' => '1000', '2026-10-02' => '1100'] as $date => $value) {
            $this->actingAs($admin, 'web')->postJson("/api/vehicles/{$sharedVehicle}/odometer-readings", [
                'reading_date' => $date, 'value' => $value,
            ])->assertCreated();
        }

        $secret = $this->createToken($member, ['vehicles:view']);
        $vehicles = $this->structured($this->tool($secret, 'list_visible_vehicles', []));
        $this->assertSame(['Shared car'], array_column($vehicles['vehicles'], 'name'));

        $page = $this->structured($this->tool($secret, 'list_visible_vehicle_odometer_readings', ['vehicle_id' => $sharedVehicle, 'limit' => 1]));
        $this->assertCount(1, $page['odometer_readings']);
        $this->assertTrue($page['has_more_odometer_readings']);
        $records = $this->structured($this->tool($secret, 'list_visible_vehicle_records', ['vehicle_id' => $sharedVehicle, 'type' => 'maintenance']));
        $this->assertSame('Winter tyres', $records['maintenance_records'][0]['title']);
        $this->assertToolRejected($this->tool($secret, 'list_visible_vehicle_records', ['vehicle_id' => $privateVehicle, 'type' => 'maintenance']));
        $this->assertToolRejected($this->tool($secret, 'list_visible_vehicle_records', ['vehicle_id' => $sharedVehicle, 'type' => 'invoices']));
        $this->assertToolRejected($this->tool($secret, 'list_visible_vehicle_records', ['vehicle_id' => $sharedVehicle, 'type' => 'costs', 'limit' => 500]));

    }

    public function test_task_checklist_writes_need_approval_scope_and_the_current_version(): void
    {
        $admin = $this->admin();
        $this->grant($admin, 'tasks', ['view' => true, 'create' => true, 'edit' => true, 'manage' => true]);
        $this->enable($admin, 'tasks');
        $taskId = (int) $this->actingAs($admin, 'web')->postJson('/api/tasks', [
            'title' => 'Prepare the trip', 'visibility' => 'private', 'timezone' => 'Europe/Berlin', 'priority' => 'medium',
        ])->assertCreated()->json('task.id');

        $readOnly = $this->createToken($admin, ['tasks:view']);
        $this->assertNotContains('preview_add_task_checklist_item', $this->toolNames($readOnly));
        $secret = $this->createToken($admin, ['tasks:view', 'tasks:edit']);
        foreach (['preview_add_task_checklist_item', 'preview_update_task_checklist_item', 'preview_set_task_checklist_item_completed', 'preview_reorder_task_checklist_items', 'preview_delete_task_checklist_item'] as $name) {
            $this->assertContains($name, $this->toolNames($secret));
        }

        $preview = $this->preview($secret, 'preview_add_task_checklist_item', [
            'task_id' => $taskId, 'expected_version' => 1, 'title' => 'Pack passports', 'reminder_lead_minutes' => 0,
        ]);
        $this->assertDatabaseCount('household_task_checklist_items', 0);
        $this->assertToolRejected($this->complete($secret, $preview, expectSuccess: false));
        $this->approve($admin, $preview);
        $this->complete($secret, $preview);
        $this->assertDatabaseHas('household_task_checklist_items', ['title' => 'Pack passports']);

        $itemId = (int) $this->actingAs($admin, 'web')->getJson('/api/tasks')->json('tasks.0.checklist_items.0.id');
        $stale = $this->preview($secret, 'preview_set_task_checklist_item_completed', [
            'task_id' => $taskId, 'item_id' => $itemId, 'expected_version' => 1, 'completed' => true,
        ]);
        $this->approve($admin, $stale);
        $this->assertToolRejected($this->complete($secret, $stale, expectSuccess: false));
        $this->assertDatabaseHas('household_task_checklist_items', ['id' => $itemId, 'title' => 'Pack passports']);

        $this->assertToolRejected($this->tool($secret, 'preview_update_task_checklist_item', ['task_id' => $taskId, 'item_id' => $itemId, 'expected_version' => 2]));
        $this->assertToolRejected($this->tool($secret, 'preview_add_task_checklist_item', ['task_id' => $taskId, 'expected_version' => 2, 'title' => 'x', 'reminder_lead_minutes' => 0, 'extra' => 'nope']));

        $deletion = $this->preview($secret, 'preview_delete_task_checklist_item', [
            'task_id' => $taskId, 'item_id' => $itemId, 'expected_version' => 2,
        ]);
        $this->approve($admin, $deletion);
        $this->complete($secret, $deletion);
        $this->assertDatabaseCount('household_task_checklist_items', 0);
    }

    public function test_task_checklist_tools_do_not_touch_other_members_private_tasks(): void
    {
        $admin = $this->admin();
        $other = User::factory()->create(['is_admin' => false, 'is_active' => true]);
        foreach ([$admin, $other] as $user) {
            $this->grant($user, 'tasks', ['view' => true, 'create' => true, 'edit' => true]);
        }
        $this->enable($admin, 'tasks');
        $taskId = (int) $this->actingAs($other, 'web')->postJson('/api/tasks', [
            'title' => 'Private errand', 'visibility' => 'private', 'timezone' => 'UTC', 'priority' => 'low',
        ])->assertCreated()->json('task.id');

        $secret = $this->createToken($admin, ['tasks:view', 'tasks:edit']);
        $response = $this->tool($secret, 'preview_add_task_checklist_item', [
            'task_id' => $taskId, 'expected_version' => 1, 'title' => 'Peek', 'reminder_lead_minutes' => 0,
        ]);
        $this->assertToolRejected($response);
        $this->assertDatabaseCount('household_task_checklist_items', 0);
    }

    public function test_record_deletions_and_cost_updates_are_scoped_approved_and_audited(): void
    {
        $admin = $this->admin();
        $this->grant($admin, 'vehicles', ['view' => true, 'create' => true, 'edit' => true, 'manage' => true]);
        $this->grant($admin, 'utilities', ['view' => true, 'create' => true, 'edit' => true, 'manage' => true]);
        $this->enable($admin, 'vehicles');
        $this->enable($admin, 'utilities');
        $vehicleId = $this->createVehicle($admin, 'household', 'Family car');
        $costId = (int) $this->actingAs($admin, 'web')->postJson("/api/vehicles/{$vehicleId}/costs", [
            'category' => 'tax', 'amount' => '120.00', 'currency' => 'EUR', 'period_start' => '2026-10-01', 'period' => 'yearly',
        ])->assertCreated()->json('cost.id');
        $maintenanceId = (int) $this->actingAs($admin, 'web')->postJson("/api/vehicles/{$vehicleId}/maintenance", [
            'title' => 'Oil change', 'service_type' => 'service', 'occurred_on' => '2026-10-02',
        ])->assertCreated()->json('maintenance_record.id');
        $odometerId = (int) $this->actingAs($admin, 'web')->postJson("/api/vehicles/{$vehicleId}/odometer-readings", [
            'reading_date' => '2026-10-03', 'value' => '5000',
        ])->assertCreated()->json('reading.id');
        $meterId = (int) $this->actingAs($admin, 'web')->postJson('/api/utilities/meters', [
            'name' => 'Cellar water', 'meter_type' => 'water', 'visibility' => 'household',
        ])->assertCreated()->json('meter.id');
        $readingId = (int) $this->actingAs($admin, 'web')->postJson("/api/utilities/meters/{$meterId}/readings", [
            'reading_date' => '2026-10-04', 'value' => '12',
        ])->assertCreated()->json('reading.id');

        $viewOnly = $this->createToken($admin, ['vehicles:view', 'utilities:view']);
        foreach (['preview_delete_vehicle_record', 'preview_delete_vehicle_odometer_reading', 'preview_update_vehicle_cost', 'preview_delete_utility_reading'] as $name) {
            $this->assertNotContains($name, $this->toolNames($viewOnly));
        }
        $secret = $this->createToken($admin, ['vehicles:view', 'vehicles:edit', 'utilities:view', 'utilities:edit']);

        $update = $this->preview($secret, 'preview_update_vehicle_cost', [
            'cost_id' => $costId, 'category' => 'tax', 'amount' => '135.50', 'currency' => 'EUR',
            'period_start' => '2026-10-01', 'period' => 'yearly', 'description' => 'Corrected tax',
        ]);
        $this->assertDatabaseHas('vehicle_costs', ['id' => $costId, 'amount' => '120.00']);
        $this->approve($admin, $update);
        $this->complete($secret, $update);
        $this->assertDatabaseHas('vehicle_costs', ['id' => $costId, 'amount' => '135.50', 'description' => 'Corrected tax']);

        foreach ([
            ['preview_delete_vehicle_record', ['type' => 'costs', 'record_id' => $costId], 'vehicle_costs', $costId],
            ['preview_delete_vehicle_record', ['type' => 'maintenance', 'record_id' => $maintenanceId], 'vehicle_maintenance_records', $maintenanceId],
            ['preview_delete_vehicle_odometer_reading', ['reading_id' => $odometerId], 'vehicle_odometer_readings', $odometerId],
            ['preview_delete_utility_reading', ['reading_id' => $readingId], 'utility_readings', $readingId],
        ] as [$tool, $arguments, $table, $id]) {
            $preview = $this->preview($secret, $tool, $arguments);
            $this->assertDatabaseHas($table, ['id' => $id]);
            $this->approve($admin, $preview);
            $this->complete($secret, $preview);
            $this->assertDatabaseMissing($table, ['id' => $id]);
        }
        $this->assertDatabaseHas('household_audit_events', ['action' => 'mcp.action.executed']);
    }

    public function test_deletions_fail_after_scope_or_module_access_is_lost(): void
    {
        $admin = $this->admin();
        $this->grant($admin, 'utilities', ['view' => true, 'create' => true, 'edit' => true]);
        $this->enable($admin, 'utilities');
        $meterId = (int) $this->actingAs($admin, 'web')->postJson('/api/utilities/meters', [
            'name' => 'Garden water', 'meter_type' => 'water', 'visibility' => 'private',
        ])->assertCreated()->json('meter.id');
        $readingId = (int) $this->actingAs($admin, 'web')->postJson("/api/utilities/meters/{$meterId}/readings", [
            'reading_date' => '2026-10-04', 'value' => '2',
        ])->assertCreated()->json('reading.id');
        $secret = $this->createToken($admin, ['utilities:view', 'utilities:edit']);

        $preview = $this->preview($secret, 'preview_delete_utility_reading', ['reading_id' => $readingId]);
        $this->approve($admin, $preview);
        app(ModuleManagementService::class)->setEnabled($admin, 'utilities', false);

        $this->assertToolRejected($this->complete($secret, $preview, expectSuccess: false));
        $this->assertDatabaseHas('utility_readings', ['id' => $readingId]);
        $this->assertNotContains('preview_delete_utility_reading', $this->toolNames($secret));
    }

    public function test_copying_a_meal_plan_week_is_a_gated_approved_write(): void
    {
        $admin = $this->admin();
        $this->grant($admin, 'meal_planning', ['view' => true, 'create' => true, 'edit' => true, 'manage' => true]);
        $this->enable($admin, 'meal_planning');
        $this->actingAs($admin, 'web')->postJson('/api/meal-planning/slots', [
            'planned_for' => '2026-10-19', 'meal_type' => 'dinner', 'dish_name' => 'Lemon pasta', 'servings' => 4,
        ])->assertCreated();

        $this->assertNotContains('preview_copy_previous_meal_plan_week', $this->toolNames($this->createToken($admin, ['meal_planning:view'])));
        $secret = $this->createToken($admin, ['meal_planning:view', 'meal_planning:create']);
        $this->assertToolRejected($this->tool($secret, 'preview_copy_previous_meal_plan_week', ['week_start' => '2026-10-27']));

        $preview = $this->preview($secret, 'preview_copy_previous_meal_plan_week', ['week_start' => '2026-10-26']);
        $this->assertDatabaseCount('meal_plan_slots', 1);
        $this->approve($admin, $preview);
        $this->complete($secret, $preview);
        $this->assertDatabaseCount('meal_plan_slots', 2);
        $this->assertDatabaseHas('meal_plan_slots', ['planned_for' => '2026-10-26', 'dish_name' => 'Lemon pasta']);
    }

    public function test_completion_on_approval_executes_once_and_the_status_tool_reports_it(): void
    {
        $admin = $this->admin();
        $this->grant($admin, 'tasks', ['view' => true, 'create' => true, 'edit' => true, 'manage' => true]);
        $this->enable($admin, 'tasks');
        $taskId = (int) $this->actingAs($admin, 'web')->postJson('/api/tasks', [
            'title' => 'Prepare the trip', 'visibility' => 'private', 'timezone' => 'Europe/Berlin', 'priority' => 'medium',
        ])->assertCreated()->json('task.id');
        $manual = $this->createToken($admin, ['tasks:view', 'tasks:edit']);
        $auto = $this->actingAs($admin, 'web')->postJson('/api/profile/mcp/tokens', [
            'name' => 'Auto client', 'scopes' => ['tasks:view', 'tasks:edit'], 'expires_in_days' => 30, 'complete_on_approval' => true,
        ])->assertCreated()->json('secret');

        $pendingManual = $this->preview($manual, 'preview_add_task_checklist_item', ['task_id' => $taskId, 'expected_version' => 1, 'title' => 'Manual', 'reminder_lead_minutes' => 0]);
        $this->assertSame('pending', $this->changeStatus($manual, $pendingManual)['state']);
        $this->approve($admin, $pendingManual);
        $this->assertDatabaseCount('household_task_checklist_items', 0);
        $this->assertSame('approved', $this->changeStatus($manual, $pendingManual)['state']);

        $preview = $this->preview($auto, 'preview_add_task_checklist_item', ['task_id' => $taskId, 'expected_version' => 1, 'title' => 'Pack passports', 'reminder_lead_minutes' => 0]);
        $this->assertDatabaseCount('household_task_checklist_items', 0);
        $this->approve($admin, $preview);
        $this->actingAs($admin, 'web')->postJson('/api/profile/mcp/actions/'.$preview.'/approve')->assertForbidden();
        $this->assertDatabaseCount('household_task_checklist_items', 1);
        $status = $this->changeStatus($auto, $preview);
        $this->assertSame('completed', $status['state']);
        $this->assertSame(['status' => 'completed'], $status['result']);
        $this->assertDatabaseHas('household_audit_events', ['action' => 'mcp.action.executed', 'actor_user_id' => $admin->id]);
        $this->assertToolRejected($this->complete($auto, $preview, expectSuccess: false));
        $this->assertDatabaseCount('household_task_checklist_items', 1);

        $this->assertToolRejected($this->tool($manual, 'get_approved_mcp_change_status', ['preview_id' => $preview]));
        $this->assertToolRejected($this->tool($auto, 'get_approved_mcp_change_status', ['preview_id' => (string) Str::uuid()]));
    }

    public function test_completion_on_approval_keeps_the_approval_when_the_change_is_stale(): void
    {
        $admin = $this->admin();
        $this->grant($admin, 'tasks', ['view' => true, 'create' => true, 'edit' => true, 'manage' => true]);
        $this->enable($admin, 'tasks');
        $taskId = (int) $this->actingAs($admin, 'web')->postJson('/api/tasks', [
            'title' => 'Prepare the trip', 'visibility' => 'private', 'timezone' => 'Europe/Berlin', 'priority' => 'medium',
        ])->assertCreated()->json('task.id');
        $auto = $this->actingAs($admin, 'web')->postJson('/api/profile/mcp/tokens', [
            'name' => 'Auto client', 'scopes' => ['tasks:view', 'tasks:edit'], 'expires_in_days' => 30, 'complete_on_approval' => true,
        ])->assertCreated()->json('secret');

        $first = $this->preview($auto, 'preview_add_task_checklist_item', ['task_id' => $taskId, 'expected_version' => 1, 'title' => 'One', 'reminder_lead_minutes' => 0]);
        $stale = $this->preview($auto, 'preview_add_task_checklist_item', ['task_id' => $taskId, 'expected_version' => 1, 'title' => 'Two', 'reminder_lead_minutes' => 0]);
        $this->approve($admin, $first);
        $this->approve($admin, $stale);

        $this->assertDatabaseCount('household_task_checklist_items', 1);
        $this->assertSame('approved', $this->changeStatus($auto, $stale)['state']);
        $this->assertDatabaseHas('household_audit_events', ['action' => 'mcp.action.completion_failed']);
    }

    public function test_bulk_decisions_report_each_preview_and_never_touch_other_members_previews(): void
    {
        $admin = $this->admin();
        $other = User::factory()->create(['is_admin' => false, 'is_active' => true]);
        foreach ([$admin, $other] as $user) {
            $this->grant($user, 'tasks', ['view' => true, 'create' => true, 'edit' => true]);
        }
        $this->enable($admin, 'tasks');
        $taskId = (int) $this->actingAs($admin, 'web')->postJson('/api/tasks', [
            'title' => 'Prepare the trip', 'visibility' => 'private', 'timezone' => 'Europe/Berlin', 'priority' => 'medium',
        ])->assertCreated()->json('task.id');
        $secret = $this->createToken($admin, ['tasks:view', 'tasks:edit']);
        $otherSecret = $this->createToken($other, ['tasks:view', 'tasks:edit']);
        $arguments = ['task_id' => $taskId, 'expected_version' => 1, 'title' => 'Item', 'reminder_lead_minutes' => 0];
        $a = $this->preview($secret, 'preview_add_task_checklist_item', $arguments);
        $b = $this->preview($secret, 'preview_add_task_checklist_item', $arguments);
        $otherTaskId = (int) $this->actingAs($other, 'web')->postJson('/api/tasks', [
            'title' => 'Private errand', 'visibility' => 'private', 'timezone' => 'UTC', 'priority' => 'low',
        ])->assertCreated()->json('task.id');
        $foreign = $this->preview($otherSecret, 'preview_add_task_checklist_item', ['task_id' => $otherTaskId, 'expected_version' => 1, 'title' => 'Item', 'reminder_lead_minutes' => 0]);
        $missing = (string) Str::uuid();

        $response = $this->actingAs($admin, 'web')->postJson('/api/profile/mcp/actions/bulk', [
            'decision' => 'approve', 'preview_ids' => [$a, $b, $foreign, $missing, $a],
        ])->assertOk();
        $this->assertSame(
            [$a => 'approved', $b => 'approved', $foreign => 'not_found', $missing => 'not_found'],
            collect($response->json('results'))->pluck('status', 'id')->all(),
        );
        $this->assertSame('pending', DB::table('mcp_action_previews')->where('id', $foreign)->value('state'));

        $again = $this->actingAs($admin, 'web')->postJson('/api/profile/mcp/actions/bulk', ['decision' => 'reject', 'preview_ids' => [$a, $b]])->assertOk();
        $this->assertSame(['rejected', 'rejected'], array_column($again->json('results'), 'status'));
        $this->assertSame('rejected', DB::table('mcp_action_previews')->where('id', $a)->value('state'));
        $this->assertDatabaseCount('household_task_checklist_items', 0);

        $this->actingAs($admin, 'web')->postJson('/api/profile/mcp/actions/bulk', ['decision' => 'approve', 'preview_ids' => []])->assertUnprocessable();
        $this->actingAs($admin, 'web')->postJson('/api/profile/mcp/actions/bulk', ['decision' => 'approve', 'preview_ids' => ['nope']])->assertUnprocessable();
        auth()->forgetGuards();
        $this->postJson('/api/profile/mcp/actions/bulk', ['decision' => 'approve', 'preview_ids' => [$a]])->assertUnauthorized();
    }

    /** @return array<string, mixed> */
    private function changeStatus(string $secret, string $previewId): array
    {
        $response = $this->tool($secret, 'get_approved_mcp_change_status', ['preview_id' => $previewId]);
        $this->assertNotTrue($response->json('result.isError') ?? false, $response->getContent());

        return $this->structured($response->assertOk());
    }

    public function test_household_resources_and_prompts_follow_scopes_and_module_gates(): void
    {
        $admin = $this->admin();
        $other = User::factory()->create(['is_admin' => false, 'is_active' => true, 'name' => 'Other Member']);
        foreach ([$admin, $other] as $user) {
            $this->grant($user, 'tasks', ['view' => true, 'create' => true, 'edit' => true, 'manage' => true]);
        }
        $this->enable($admin, 'tasks');
        $outsider = User::factory()->create(['is_admin' => false, 'is_active' => true, 'name' => 'Outsider']);
        $this->actingAs($admin, 'web')->postJson('/api/tasks', [
            'title' => 'Shared errand', 'visibility' => 'household', 'timezone' => 'UTC', 'priority' => 'low',
        ])->assertCreated();
        $this->actingAs($other, 'web')->postJson('/api/tasks', [
            'title' => 'Hidden errand', 'visibility' => 'private', 'timezone' => 'UTC', 'priority' => 'low',
        ])->assertCreated();

        $profileOnly = $this->createToken($admin, ['core:profile:view']);
        $uris = array_column($this->mcp($profileOnly, 'resources/list')->assertOk()->json('result.resources'), 'uri');
        $this->assertContains('metricove://mcp/household-overview', $uris);
        $this->assertNotContains('metricove://mcp/open-tasks', $uris);
        $this->assertNotContains('metricove://mcp/pantry-snapshot', $uris);
        $names = array_column($this->mcp($profileOnly, 'prompts/list')->assertOk()->json('result.prompts'), 'name');
        $this->assertNotContains('vehicle_cost_check', $names);
        $this->assertNotContains('plan_meals_and_shopping_list', $names);

        $secret = $this->createToken($admin, ['core:profile:view', 'tasks:view']);
        $uris = array_column($this->mcp($secret, 'resources/list')->assertOk()->json('result.resources'), 'uri');
        $this->assertContains('metricove://mcp/open-tasks', $uris);

        $tasks = $this->mcp($secret, 'resources/read', ['uri' => 'metricove://mcp/open-tasks'])->assertOk();
        $text = (string) $tasks->json('result.contents.0.text');
        $this->assertStringContainsString('Shared errand', $text);
        $this->assertStringNotContainsString('Hidden errand', $text);

        $overview = json_decode((string) $this->mcp($secret, 'resources/read', ['uri' => 'metricove://mcp/household-overview'])->assertOk()->json('result.contents.0.text'), true, flags: JSON_THROW_ON_ERROR);
        $this->assertContains('tasks', array_column($overview['modules'], 'key'));
        $this->assertNotContains('pantry', array_column($overview['modules'], 'key'));
        $this->assertEqualsCanonicalizing([$admin->id, $other->id], array_column($overview['members'], 'id'));
        $this->assertNotContains($outsider->id, array_column($overview['members'], 'id'));

        $this->actingAs($admin, 'web')->patchJson('/api/profile/mcp/permissions', [
            'module_permissions' => ['tasks' => ['level' => 'no_access']],
        ])->assertOk();
        $uris = array_column($this->mcp($secret, 'resources/list')->assertOk()->json('result.resources'), 'uri');
        $this->assertNotContains('metricove://mcp/open-tasks', $uris);
        $this->assertNotContains('tasks', array_column(json_decode((string) $this->mcp($secret, 'resources/read', ['uri' => 'metricove://mcp/household-overview'])->json('result.contents.0.text'), true)['modules'], 'key'));
    }

    public function test_batch_preview_is_approved_once_and_applies_all_operations_or_none(): void
    {
        $admin = $this->admin();
        $other = User::factory()->create(['is_admin' => false, 'is_active' => true]);
        foreach ([$admin, $other] as $user) {
            $this->grant($user, 'tasks', ['view' => true, 'create' => true, 'edit' => true]);
        }
        $this->enable($admin, 'tasks');
        $taskIds = [];
        foreach (['First', 'Second'] as $title) {
            $taskIds[] = (int) $this->actingAs($admin, 'web')->postJson('/api/tasks', [
                'title' => $title, 'visibility' => 'private', 'timezone' => 'UTC', 'priority' => 'low',
            ])->assertCreated()->json('task.id');
        }
        $foreignTask = (int) $this->actingAs($other, 'web')->postJson('/api/tasks', [
            'title' => 'Not yours', 'visibility' => 'private', 'timezone' => 'UTC', 'priority' => 'low',
        ])->assertCreated()->json('task.id');
        $secret = $this->createToken($admin, ['tasks:view', 'tasks:edit']);
        $this->assertContains('preview_batch', $this->toolNames($secret));
        $item = fn (int $taskId, string $title, int $version = 1): array => [
            'workflow' => 'preview_add_task_checklist_item',
            'arguments' => ['task_id' => $taskId, 'expected_version' => $version, 'title' => $title, 'reminder_lead_minutes' => 0],
        ];

        $response = $this->tool($secret, 'preview_batch', ['operations' => [$item($taskIds[0], 'Alpha'), $item($taskIds[1], 'Beta')]]);
        $this->assertNotTrue($response->json('result.isError') ?? false, $response->getContent());
        $batch = $this->structured($response->assertOk());
        $this->assertSame('pending_human_approval', $batch['state']);
        $this->assertCount(2, $batch['operations']);
        $this->assertSame(1, DB::table('mcp_action_previews')->count());
        $this->assertDatabaseCount('household_task_checklist_items', 0);
        $this->assertToolRejected($this->complete($secret, $batch['preview_id'], expectSuccess: false));

        $pending = $this->actingAs($admin, 'web')->getJson('/api/profile/mcp')->json('actions');
        $this->assertCount(1, $pending);
        $this->assertSame('Batch of 2 changes', $pending[0]['action']);
        $this->approve($admin, $batch['preview_id']);
        $this->complete($secret, $batch['preview_id']);
        $this->assertDatabaseCount('household_task_checklist_items', 2);

        // One stale operation undoes the whole batch.
        $partial = $this->structured($this->tool($secret, 'preview_batch', ['operations' => [$item($taskIds[0], 'Gamma', 2), $item($taskIds[1], 'Delta', 1)]])->assertOk());
        $this->approve($admin, $partial['preview_id']);
        $this->assertToolRejected($this->complete($secret, $partial['preview_id'], expectSuccess: false));
        $this->assertDatabaseCount('household_task_checklist_items', 2);
        $this->assertDatabaseMissing('household_task_checklist_items', ['title' => 'Gamma']);

        // A foreign private record, an unknown workflow, an oversized batch and extra keys reject the whole batch.
        $before = DB::table('mcp_action_previews')->count();
        $this->assertToolRejected($this->tool($secret, 'preview_batch', ['operations' => [$item($taskIds[0], 'Epsilon', 3), $item($foreignTask, 'Zeta')]]));
        $this->assertToolRejected($this->tool($secret, 'preview_batch', ['operations' => [['workflow' => 'preview_nope', 'arguments' => []]]]));
        $this->assertToolRejected($this->tool($secret, 'preview_batch', ['operations' => array_fill(0, 11, $item($taskIds[0], 'Many', 3))]));
        $this->assertToolRejected($this->tool($secret, 'preview_batch', ['operations' => []]));
        $this->assertToolRejected($this->tool($secret, 'preview_batch', ['operations' => [$item($taskIds[0], 'Extra', 3) + ['extra' => 1]]]));
        $this->assertSame($before, DB::table('mcp_action_previews')->count());

        $readOnly = $this->createToken($admin, ['tasks:view']);
        $this->assertNotContains('preview_batch', $this->toolNames($readOnly));
    }

    public function test_reminder_actions_need_the_edit_scope_approval_and_stay_personal(): void
    {
        $admin = $this->admin();
        $other = User::factory()->create(['is_admin' => false, 'is_active' => true]);
        foreach ([$admin, $other] as $user) {
            $this->grant($user, 'vehicles', ['view' => true, 'create' => true, 'edit' => true, 'manage' => true]);
        }
        $this->enable($admin, 'vehicles');
        $this->travelTo(CarbonImmutable::parse('2026-10-24 08:00:00'));
        foreach ([$admin, $other] as $user) {
            $vehicle = Vehicle::query()->create([
                'owner_user_id' => $user->id, 'created_by_user_id' => $user->id, 'name' => 'Car', 'make' => 'Example', 'model' => 'One',
                'model_year' => 2022, 'fuel_type' => 'petrol', 'odometer_unit' => 'km', 'description' => null, 'is_private' => true,
            ]);
            VehicleMaintenanceRecord::query()->create([
                'vehicle_id' => $vehicle->id, 'owner_user_id' => $user->id, 'created_by_user_id' => $user->id, 'is_private' => true,
                'title' => 'Annual service', 'service_type' => 'service', 'occurred_on' => '2026-01-10', 'next_due_on' => '2026-10-28', 'odometer_value' => null, 'note' => null,
            ]);
            app(ReminderService::class)->updatePreferences($user, ['lead_days' => 7]);
        }
        app(ReminderService::class)->generate();
        $mine = HouseholdReminder::query()->where('recipient_user_id', $admin->id)->firstOrFail();
        $foreign = HouseholdReminder::query()->where('recipient_user_id', $other->id)->firstOrFail();

        $viewOnly = $this->createToken($admin, ['core:reminders:view']);
        $this->assertNotContains('preview_dismiss_reminder', $this->toolNames($viewOnly));
        $secret = $this->createToken($admin, ['core:reminders:view', 'core:reminders:edit']);
        $this->assertContains('preview_dismiss_reminder', $this->toolNames($secret));
        $this->assertContains('preview_mark_reminder_done', $this->toolNames($secret));

        $this->assertToolRejected($this->tool($secret, 'preview_dismiss_reminder', ['reminder_id' => $foreign->id]));
        $this->assertNull($foreign->fresh()->dismissed_at);

        $this->assertNotContains('preview_snooze_reminder', $this->toolNames($viewOnly));
        $this->assertContains('preview_snooze_reminder', $this->toolNames($secret));
        $arguments = ['reminder_id' => $mine->id, 'until' => now()->addHour()->toISOString()];
        $this->assertToolRejected($this->tool($viewOnly, 'preview_snooze_reminder', $arguments));
        $this->assertToolRejected($this->tool($secret, 'preview_snooze_reminder', ['reminder_id' => $foreign->id] + $arguments));
        foreach (['tomorrow', now()->subSecond()->toISOString(), now()->addDays(91)->toISOString()] as $invalidUntil) {
            $this->assertToolRejected($this->tool($secret, 'preview_snooze_reminder', ['until' => $invalidUntil] + $arguments));
        }
        app(ModuleManagementService::class)->setEnabled($admin, 'vehicles', false);
        $this->assertToolRejected($this->tool($secret, 'preview_snooze_reminder', $arguments));
        $this->enable($admin, 'vehicles');

        $snooze = $this->preview($secret, 'preview_snooze_reminder', $arguments);
        $this->assertNull($mine->fresh()->snoozed_until);
        $this->assertToolRejected($this->complete($secret, $snooze, expectSuccess: false));
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        $this->postJson('/api/profile/mcp/actions/'.$snooze.'/approve', [], ['Authorization' => 'Bearer '.$secret])->assertUnauthorized();
        $this->assertNull($mine->fresh()->snoozed_until);

        $this->approve($admin, $snooze);
        $completion = ['preview_id' => $snooze, 'idempotency_key' => (string) Str::uuid()];
        $this->assertSame('completed', $this->structured($this->tool($secret, 'complete_approved_mcp_change', $completion)->assertOk())['status']);
        $this->assertSame($arguments['until'], $mine->fresh()->snoozed_until->toISOString());
        $this->assertNull($foreign->fresh()->snoozed_until);
        $this->assertSame([], $this->structured($this->tool($secret, 'list_visible_reminders', [])->assertOk())['reminders']);
        $this->travel(1)->hours();
        $this->assertSame('completed', $this->structured($this->tool($secret, 'complete_approved_mcp_change', $completion)->assertOk())['status']);
        $this->assertToolRejected($this->tool($secret, 'complete_approved_mcp_change', ['idempotency_key' => (string) Str::uuid()] + $completion));

        $stale = $this->preview($secret, 'preview_snooze_reminder', ['until' => now()->addSeconds(5)->toISOString()] + $arguments);
        $this->approve($admin, $stale);
        $this->travel(5)->seconds();
        $this->assertToolRejected($this->complete($secret, $stale, expectSuccess: false));
        $this->assertSame($arguments['until'], $mine->fresh()->snoozed_until->toISOString());

        $done = $this->preview($secret, 'preview_mark_reminder_done', ['reminder_id' => $mine->id]);
        $this->assertNull($mine->fresh()->read_at);
        $this->assertToolRejected($this->complete($secret, $done, expectSuccess: false));
        $this->approve($admin, $done);
        $this->complete($secret, $done);
        $this->assertNotNull($mine->fresh()->read_at);
        $this->assertNull($mine->fresh()->dismissed_at);

        $dismiss = $this->preview($secret, 'preview_dismiss_reminder', ['reminder_id' => $mine->id]);
        $this->approve($admin, $dismiss);
        $this->complete($secret, $dismiss);
        $this->assertNotNull($mine->fresh()->dismissed_at);
        $this->assertToolRejected($this->tool($secret, 'preview_dismiss_reminder', ['reminder_id' => $mine->id]));

        $this->actingAs($admin, 'web')->patchJson('/api/profile/mcp/permissions', [
            'module_permissions' => ['reminders' => ['level' => 'read_only']],
        ])->assertOk();
        $this->assertToolRejected($this->tool($secret, 'preview_dismiss_reminder', ['reminder_id' => $foreign->id]));
        $this->actingAs($admin, 'web')->patchJson('/api/profile/mcp/permissions', [
            'module_permissions' => ['reminders' => ['level' => 'no_access']],
        ])->assertOk();
        $this->assertNotContains('preview_dismiss_reminder', $this->toolNames($secret));
        $this->assertNotContains('preview_snooze_reminder', $this->toolNames($secret));
        $this->assertToolRejected($this->tool($secret, 'preview_snooze_reminder', ['reminder_id' => $foreign->id, 'until' => now()->addHour()->toISOString()]));
    }

    private function admin(): User
    {
        HouseholdSettings::query()->whereKey(1)->update(['setup_completed_at' => now()]);

        return User::factory()->create(['is_admin' => true, 'is_active' => true]);
    }

    private function enable(User $admin, string $module): void
    {
        app(ModuleManagementService::class)->setEnabled($admin, $module, true);
    }

    /** @param array{view?: bool, create?: bool, edit?: bool, manage?: bool} $capabilities */
    private function grant(User $user, string $module, array $capabilities): void
    {
        ModuleUserPermission::query()->updateOrCreate(
            ['user_id' => $user->id, 'module_key' => $module],
            [
                'can_view' => $capabilities['view'] ?? false,
                'can_create' => $capabilities['create'] ?? false,
                'can_edit' => $capabilities['edit'] ?? false,
                'can_manage' => $capabilities['manage'] ?? false,
            ],
        );
    }

    private function createVehicle(User $member, string $visibility, string $name): int
    {
        return (int) $this->actingAs($member, 'web')->postJson('/api/vehicles', [
            'name' => $name, 'make' => 'Volvo', 'model' => 'V60', 'model_year' => 2022,
            'fuel_type' => 'diesel', 'odometer_unit' => 'km', 'visibility' => $visibility,
        ])->assertCreated()->json('vehicle.id');
    }

    /** @param list<string> $scopes */
    private function createToken(User $user, array $scopes): string
    {
        return $this->actingAs($user, 'web')->postJson('/api/profile/mcp/tokens', [
            'name' => 'MCP coverage client', 'scopes' => $scopes, 'expires_in_days' => 30,
        ])->assertCreated()->json('secret');
    }

    /** @return list<string> */
    private function toolNames(string $secret): array
    {
        $names = [];
        $cursor = null;
        do {
            $page = $this->mcp($secret, 'tools/list', $cursor === null ? [] : ['cursor' => $cursor])->assertOk()->json('result');
            $names = [...$names, ...array_column($page['tools'] ?? [], 'name')];
            $cursor = $page['nextCursor'] ?? null;
        } while (is_string($cursor) && $cursor !== '');

        return $names;
    }

    /** @param array<string, mixed> $arguments */
    private function tool(string $secret, string $tool, array $arguments): TestResponse
    {
        return $this->mcp($secret, 'tools/call', ['name' => $tool, 'arguments' => $arguments === [] ? (object) [] : $arguments]);
    }

    /** @param array<string, mixed> $arguments */
    private function preview(string $secret, string $tool, array $arguments): string
    {
        $response = $this->tool($secret, $tool, $arguments);
        $this->assertSame(200, $response->getStatusCode(), $tool.' '.$response->getContent());
        $this->assertNotTrue($response->json('result.isError') ?? false, $response->getContent());

        return $this->structured($response)['preview_id'];
    }

    private function approve(User $user, string $previewId): void
    {
        $response = $this->actingAs($user, 'web')->postJson('/api/profile/mcp/actions/'.$previewId.'/approve');
        $this->assertSame(200, $response->getStatusCode(), $response->getContent());
    }

    private function complete(string $secret, string $previewId, bool $expectSuccess = true): TestResponse
    {
        $response = $this->tool($secret, 'complete_approved_mcp_change', [
            'preview_id' => $previewId, 'idempotency_key' => (string) Str::uuid(),
        ]);
        if ($expectSuccess) {
            $this->assertNotTrue($response->json('result.isError') ?? false, $response->getContent());
            $this->assertSame('completed', $this->structured($response->assertOk())['status'], $response->getContent());
        }

        return $response;
    }

    /** @return array<string, mixed> */
    private function structured(TestResponse $response): array
    {
        $payload = $response->json('result.structuredContent');
        if (! is_array($payload)) {
            $payload = json_decode((string) $response->json('result.content.0.text'), true, flags: JSON_THROW_ON_ERROR);
        }

        return $payload;
    }

    private function assertToolRejected(TestResponse $response): void
    {
        $this->assertTrue(
            $response->getStatusCode() !== 200 || $response->json('error') !== null || $response->json('result.isError') === true,
            'Expected the MCP call to be rejected: '.$response->getContent(),
        );
    }

    /** @param array<string, mixed> $params */
    private function mcp(string $secret, string $method, array $params = []): TestResponse
    {
        $params['_meta'] = [
            'io.modelcontextprotocol/protocolVersion' => '2026-07-28',
            'io.modelcontextprotocol/clientCapabilities' => (object) [],
        ];
        $headers = [
            'Authorization' => 'Bearer '.$secret,
            'MCP-Protocol-Version' => '2026-07-28',
            'Mcp-Method' => $method,
        ];
        $principal = $params['name'] ?? ($method === 'resources/read' ? $params['uri'] ?? null : null);
        if (is_string($principal)) {
            $headers['Mcp-Name'] = $principal;
        }

        return $this->withHeaders($headers)->postJson('/api/mcp', [
            'jsonrpc' => '2.0',
            'id' => (string) Str::uuid(),
            'method' => $method,
            'params' => $params,
        ]);
    }
}
