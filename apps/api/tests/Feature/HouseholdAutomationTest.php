<?php

namespace Tests\Feature;

use App\Models\HouseholdAuditEvent;
use App\Models\HouseholdSettings;
use App\Models\ModuleUserPermission;
use App\Models\Notification;
use App\Models\PantryItem;
use App\Models\ShoppingItem;
use App\Models\User;
use App\Models\UtilityMeter;
use App\Models\Vehicle;
use App\Services\Modules\ModuleManagementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class HouseholdAutomationTest extends TestCase
{
    use RefreshDatabase;

    public function test_private_rules_and_shared_configuration_are_hidden_even_from_administrators(): void
    {
        $this->getJson('/api/automations')->assertUnauthorized();
        [$admin, $owner] = $this->household(['pantry']);
        $item = $this->pantry($owner);
        $data = $this->rule('pantry_low', $item->id);

        $private = $this->create($owner, $data);
        $shared = $this->create($owner, ['visibility' => 'household'] + $data);
        $this->getJson('/api/automations')->assertJsonCount(2, 'rules')
            ->assertJsonPath('rules.0.subject_id', $item->id);
        $this->assertSame(2, HouseholdAuditEvent::query()->where('action', 'automation.created')->count());

        $this->actingAs($admin, 'web')->getJson('/api/automations')->assertOk()->assertJsonCount(1, 'rules')
            ->assertJsonPath('rules.0.id', $shared)->assertJsonPath('rules.0.can_manage', false)
            ->assertJsonMissingPath('rules.0.subject_id')->assertJsonMissingPath('rules.0.action_text')
            ->assertJsonMissingPath('rules.0.last_run');
        foreach ([$private, $shared] as $id) {
            $this->getJson("/api/automations/{$id}/runs")->assertNotFound();
            $this->patchJson("/api/automations/{$id}/enabled", ['enabled' => true])->assertNotFound();
            $this->putJson("/api/automations/{$id}", $data)->assertNotFound();
            $this->deleteJson("/api/automations/{$id}")->assertNotFound();
        }
        $this->postJson('/api/automations', $data)->assertForbidden();
        $this->getJson('/api/admin/member-audit')->assertOk()->assertJsonMissing(['action' => 'automation.created']);

        $this->actingAs($owner, 'web')->putJson("/api/automations/{$private}", ['name' => 'Restock oats'] + $data)
            ->assertOk()->assertJsonPath('rule.name', 'Restock oats');
        $this->deleteJson("/api/automations/{$private}")->assertOk()->assertJsonPath('deleted', true);
    }

    public function test_pantry_refill_is_latched_and_respects_the_rate_limit_after_restock(): void
    {
        [, $owner] = $this->household(['pantry', 'shopping']);
        $item = $this->pantry($owner);
        $list = $this->actingAs($owner, 'web')->postJson('/api/shopping/lists', ['name' => 'Groceries'])->assertCreated()->json('list.id');
        $rule = $this->create($owner, ['action' => 'add_shopping_item', 'action_text' => null, 'shopping_list_id' => $list] + $this->rule('pantry_low', $item->id));

        $this->scan();
        $this->assertDatabaseCount('shopping_items', 0);
        $this->enable($rule);
        $this->scan();
        $this->scan();
        $this->assertDatabaseHas('shopping_items', ['shopping_list_id' => $list, 'created_by_user_id' => $owner->id, 'name' => 'Oats', 'quantity' => 3]);
        $this->getJson("/api/automations/{$rule}/runs")->assertJsonCount(1, 'runs')
            ->assertJsonPath('runs.0.result', 'succeeded');
        $shoppingItem = ShoppingItem::query()->sole();
        $this->patchJson("/api/shopping/items/{$shoppingItem->id}/checked", ['checked' => true, 'expected_version' => 1])->assertOk();

        $this->travel(61)->minutes();
        $this->scan();
        $this->assertDatabaseCount('shopping_items', 1);
        $item->update(['quantity' => '6']);
        $this->scan();
        $item->update(['quantity' => '0']);
        $this->scan();
        $this->assertDatabaseCount('shopping_items', 2);

        $item->update(['quantity' => '5']);
        $this->scan();
        $item->update(['quantity' => '0']);
        $this->scan();
        $this->getJson("/api/automations/{$rule}/runs")->assertJsonCount(2, 'runs');
    }

    public function test_missing_permission_and_disabled_modules_skip_runs_and_resume_safely(): void
    {
        [$admin, $owner] = $this->household(['utilities', 'tasks']);
        $meter = UtilityMeter::query()->create([
            'owner_user_id' => $owner->id, 'created_by_user_id' => $owner->id,
            'name' => 'Water meter', 'meter_type' => 'water', 'unit' => 'm³', 'is_private' => true,
        ]);
        $rule = $this->create($owner, [
            'trigger_threshold' => 7, 'action' => 'create_task', 'action_text' => 'Record the meter',
        ] + $this->rule('meter_overdue', $meter->id));
        $this->enable($rule);
        $this->scan();
        $this->assertDatabaseCount('household_automation_runs', 0);

        app(ModuleManagementService::class)->setEnabled($admin, 'utilities', false);
        $this->travel(7)->days();
        $this->scan();
        $this->scan();
        $this->assertDatabaseCount('household_tasks', 0);
        $this->getJson("/api/automations/{$rule}/runs")->assertJsonCount(1, 'runs')
            ->assertJsonPath('runs.0.result', 'skipped')->assertJsonPath('runs.0.error', 'access_unavailable');
        $this->postJson('/api/automations', ['trigger_threshold' => 7] + $this->rule('meter_overdue', $meter->id))->assertNotFound();

        app(ModuleManagementService::class)->setEnabled($admin, 'utilities', true);
        $permission = ModuleUserPermission::query()->where('user_id', $owner->id)->where('module_key', 'tasks');
        $permission->update(['can_create' => false]);
        $this->travel(61)->minutes();
        $this->scan();
        $this->assertDatabaseCount('household_tasks', 0);
        $this->getJson("/api/automations/{$rule}/runs")->assertJsonCount(2, 'runs')
            ->assertJsonPath('runs.0.error', 'access_unavailable');

        $permission->update(['can_create' => true]);
        $this->travel(61)->minutes();
        $this->scan();
        $this->assertDatabaseHas('household_tasks', ['owner_user_id' => $owner->id, 'created_by_user_id' => $owner->id, 'title' => 'Record the meter', 'is_private' => true]);
        $this->getJson('/api/automations')->assertJsonPath('rules.0.last_run.result', 'succeeded');
    }

    public function test_only_new_task_completions_trigger_owner_notifications_and_actions_do_not_complete_tasks(): void
    {
        Mail::fake();
        [, $owner] = $this->household(['tasks']);
        $this->travelTo(now()->setDate(2026, 12, 20)->setTime(8, 0));
        $task = $this->actingAs($owner, 'web')->postJson('/api/tasks', [
            'title' => 'Water plants', 'due_at' => '2026-12-20T08:00:00Z', 'recurrence_frequency' => 'daily',
        ])->assertCreated()->json('task.id');
        $this->postJson("/api/tasks/{$task}/complete", ['expected_version' => 1])->assertOk();
        $rule = $this->create($owner, $this->rule('task_completed', $task));
        $this->enable($rule);
        $this->scan();
        $this->assertDatabaseCount('notifications', 0);

        $followUp = $this->create($owner, ['action' => 'create_task', 'action_text' => 'Refill watering can'] + $this->rule('task_completed', $task));
        $this->enable($followUp);
        $this->travel(1)->days();
        $this->postJson("/api/tasks/{$task}/complete", ['expected_version' => 2])->assertOk();
        $this->scan();
        $this->travel(61)->minutes();
        $this->scan();

        $this->assertDatabaseCount('household_task_completions', 2);
        $this->assertDatabaseCount('household_tasks', 2);
        $this->assertDatabaseHas('household_tasks', ['title' => 'Refill watering can', 'owner_user_id' => $owner->id, 'is_completed' => false]);
        $this->assertSame(1, Notification::query()->where('source', 'automation')->count());
        $this->getJson('/api/notifications')->assertJsonFragment(['title_key' => 'Automation notification', 'title_params' => ['title' => 'Check the source']]);
        Mail::assertNothingSent();
    }

    public function test_vehicle_service_interval_uses_visible_mileage_and_rearms_after_service(): void
    {
        [, $owner] = $this->household(['vehicles']);
        $vehicle = Vehicle::query()->create([
            'owner_user_id' => $owner->id, 'created_by_user_id' => $owner->id,
            'name' => 'Family car', 'make' => 'Toyota', 'model' => 'Corolla', 'fuel_type' => 'petrol', 'odometer_unit' => 'km', 'is_private' => true,
        ]);
        $attributes = ['owner_user_id' => $owner->id, 'created_by_user_id' => $owner->id, 'is_private' => true];
        $vehicle->odometerReadings()->create(['reading_date' => '2026-11-01', 'value' => '1000'] + $attributes);
        $vehicle->odometerReadings()->create(['reading_date' => '2026-11-02', 'value' => '1100'] + $attributes);

        $data = $this->rule('vehicle_service', $vehicle->id);
        $this->actingAs($owner, 'web')->postJson('/api/automations', $data)->assertUnprocessable()->assertJsonValidationErrors('trigger_threshold');
        $this->postJson('/api/automations', ['trigger' => 'script'] + $data)->assertUnprocessable()->assertJsonValidationErrors('trigger');
        $rule = $this->create($owner, ['trigger_threshold' => 100] + $data);
        $this->enable($rule);
        $this->scan();
        $this->assertDatabaseCount('notifications', 1);

        $vehicle->maintenanceRecords()->create(['title' => 'Service', 'service_type' => 'service', 'occurred_on' => '2026-11-03', 'odometer_value' => '1100'] + $attributes);
        $vehicle->odometerReadings()->create(['reading_date' => '2026-11-04', 'value' => '1199.999'] + $attributes);
        $this->travel(61)->minutes();
        $this->scan();
        $this->assertDatabaseCount('notifications', 1);
        $vehicle->odometerReadings()->create(['reading_date' => '2026-11-05', 'value' => '1200'] + $attributes);
        $this->scan();
        $this->assertDatabaseCount('notifications', 2);
    }

    public function test_a_private_trigger_cannot_publish_to_a_shared_shopping_list(): void
    {
        [$admin] = $this->household(['pantry', 'shopping']);
        $item = $this->pantry($admin);
        $list = $this->actingAs($admin, 'web')->postJson('/api/shopping/lists', ['name' => 'Shared', 'visibility' => 'household'])
            ->assertCreated()->json('list.id');
        $this->postJson('/api/automations', ['action' => 'add_shopping_item', 'shopping_list_id' => $list] + $this->rule('pantry_low', $item->id))
            ->assertForbidden();
        $this->assertDatabaseCount('household_automations', 0);
    }

    /** @param list<string> $modules
     * @return array{User, User}
     */
    private function household(array $modules): array
    {
        HouseholdSettings::query()->whereKey(1)->update(['setup_completed_at' => now()]);
        $admin = User::factory()->create(['is_admin' => true, 'is_active' => true]);
        $owner = User::factory()->create(['is_active' => true]);
        foreach ($modules as $module) {
            app(ModuleManagementService::class)->setEnabled($admin, $module, true);
            foreach ([$admin, $owner] as $member) {
                ModuleUserPermission::query()->where('user_id', $member->id)->where('module_key', $module)
                    ->update(['can_view' => true, 'can_create' => true, 'can_edit' => true, 'can_manage' => true]);
            }
        }

        return [$admin, $owner];
    }

    private function pantry(User $owner): PantryItem
    {
        return PantryItem::query()->create([
            'owner_user_id' => $owner->id, 'created_by_user_id' => $owner->id, 'is_private' => true,
            'name' => 'Oats', 'quantity' => '2', 'min_quantity' => '5', 'unit' => 'g', 'version' => 1,
        ]);
    }

    private function rule(string $trigger, int $subject): array
    {
        return [
            'name' => 'Household rule', 'visibility' => 'private', 'trigger' => $trigger,
            'subject_id' => $subject, 'action' => 'create_notification', 'action_text' => 'Check the source',
        ];
    }

    private function create(User $owner, array $data): int
    {
        return (int) $this->actingAs($owner, 'web')->postJson('/api/automations', $data)
            ->assertCreated()->assertJsonPath('rule.enabled', false)->json('rule.id');
    }

    private function enable(int $rule): void
    {
        $this->patchJson("/api/automations/{$rule}/enabled", ['enabled' => true])->assertOk()->assertJsonPath('rule.enabled', true);
    }

    private function scan(): void
    {
        $this->artisan('automations:scan')->assertSuccessful();
    }
}
