<?php

namespace Tests\Feature;

use App\Enums\ModuleCapability;
use App\Exceptions\ModuleDisabled;
use App\Models\HouseholdSettings;
use App\Models\HouseholdTask;
use App\Models\ModuleUserPermission;
use App\Models\PantryItem;
use App\Models\Recipe;
use App\Models\ResourceUserPermission;
use App\Models\User;
use App\Models\UtilityMeter;
use App\Models\UtilityReading;
use App\Services\Modules\ModuleAccessService;
use App\Services\Modules\ModuleManagementService;
use App\Services\Pantry\PantryService;
use App\Services\Recipes\RecipeService;
use App\Services\Tasks\HouseholdTaskService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BatchResourcePermissionTest extends TestCase
{
    use RefreshDatabase;

    public function test_batch_answers_match_authorize_for_every_member_row_and_capability(): void
    {
        $admin = $this->member(true);
        $owner = $this->member();
        $granted = $this->member();
        $stranger = $this->member();
        $inactive = $this->member();
        $viewOnly = $this->member();
        $unpermitted = $this->member();
        $this->enable($admin, 'tasks');
        foreach ([$admin, $owner, $granted, $stranger, $inactive] as $member) {
            $this->grant($member, 'tasks', ['view', 'edit']);
        }
        $this->grant($viewOnly, 'tasks', ['view']);
        $inactive->forceFill(['is_active' => false])->save();

        $shared = $this->task($owner, false);
        $private = $this->task($owner, true);
        $sharedForView = $this->task($owner, true);
        $sharedForEdit = $this->task($owner, true);
        $this->share($sharedForView, $granted, ModuleCapability::View);
        $this->share($sharedForView, $viewOnly, ModuleCapability::View);
        $this->share($sharedForEdit, $granted, ModuleCapability::Edit);
        $this->share($sharedForEdit, $unpermitted, ModuleCapability::View);
        $tasks = HouseholdTask::query()->get();
        $access = app(ModuleAccessService::class);
        $capabilities = [ModuleCapability::View, ModuleCapability::Edit];

        $assertMatches = function (User $member) use ($access, $tasks, $capabilities): void {
            $allows = $access->resourcePermissions($member, 'tasks', $capabilities, $tasks);
            foreach ($tasks as $task) {
                foreach ($capabilities as $capability) {
                    try {
                        $access->authorize($member, 'tasks', $capability, $task);
                        $expected = true;
                    } catch (AuthorizationException|ModuleDisabled) {
                        $expected = false;
                    }
                    $this->assertSame($expected, $allows($task, $capability), "member {$member->id}, task {$task->id}, {$capability->value}");
                }
            }
        };

        foreach ([$admin, $owner, $granted, $stranger, $inactive, $viewOnly, $unpermitted] as $member) {
            $assertMatches($member);
        }
        $allows = $access->resourcePermissions($stranger, 'tasks', $capabilities, $tasks);
        $this->assertFalse($allows($private, ModuleCapability::View));
        $this->assertTrue($allows($shared, ModuleCapability::View));
        $this->assertFalse($access->resourcePermissions($owner, 'tasks', $capabilities, [$shared])($private, ModuleCapability::View));

        app(ModuleManagementService::class)->setEnabled($admin, 'tasks', false);
        $assertMatches($owner);
        $this->assertFalse($access->resourcePermissions($owner, 'tasks', $capabilities, $tasks)($shared, ModuleCapability::View));
    }

    public function test_recipe_and_pantry_lists_keep_can_edit_and_do_not_query_per_row(): void
    {
        $admin = $this->member(true);
        $member = $this->member();
        foreach (['recipes', 'pantry'] as $module) {
            $this->enable($admin, $module);
            $this->grant($admin, $module, ['view', 'edit', 'manage']);
            $this->grant($member, $module, ['view', 'edit', 'manage']);
        }
        $add = function (string $name, bool $private) use ($member): void {
            $visibility = ['created_by_user_id' => $member->id, 'owner_user_id' => $private ? $member->id : null, 'is_private' => $private];
            Recipe::query()->create([...$visibility, 'title' => $name, 'instructions' => 'Cook.', 'servings' => 1]);
            PantryItem::query()->create([...$visibility, 'name' => $name, 'quantity' => '1', 'unit' => 'piece', 'version' => 1]);
        };
        $lists = function (User $actor): array {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $rows = [app(RecipeService::class)->index($actor), app(PantryService::class)->index($actor)];
            DB::disableQueryLog();

            return [count(DB::getQueryLog()), array_map(fn (array $list): array => array_column($list, 'can_edit'), $rows)];
        };

        $add('a shared', false);
        $add('b mine', true);
        [$few] = $lists($member);
        foreach (range(1, 5) as $number) {
            $add("c shared {$number}", false);
        }
        [$many, $asMember] = $lists($member);

        $this->assertSame($few, $many);
        // Household rows are editable by an admin only; private rows by their owner.
        $this->assertSame([false, true, false, false, false, false, false], $asMember[0]);
        $this->assertEqualsCanonicalizing([false, true, false, false, false, false, false], $asMember[1]);
        [, $asAdmin] = $lists($admin);
        $this->assertSame(array_fill(0, 6, true), $asAdmin[0]);
        $this->assertSame(array_fill(0, 6, true), $asAdmin[1]);
    }

    public function test_one_long_lived_service_sees_permission_changes_on_the_next_call(): void
    {
        $admin = $this->member(true);
        $owner = $this->member();
        $viewer = $this->member();
        $this->enable($admin, 'tasks');
        $this->grant($owner, 'tasks', ['view', 'edit']);
        $this->grant($viewer, 'tasks', ['view', 'edit']);
        $task = $this->task($owner, true);
        $task->forceFill(['assignee_user_id' => $viewer->id])->save();
        $this->share($task, $viewer, ModuleCapability::View);
        $this->share($task, $viewer, ModuleCapability::Edit);
        // A queue worker resolves a service once and keeps it across jobs.
        $service = app(HouseholdTaskService::class);

        $this->assertTrue($service->index($viewer, [])[0]['can_complete']);
        ResourceUserPermission::query()->where('capability', 'edit')->delete();
        $this->assertFalse($service->index($viewer, [])[0]['can_complete']);
        ResourceUserPermission::query()->delete();
        $this->assertSame([], $service->index($viewer, []));

        $this->grant($viewer, 'tasks', []);
        $this->expectException(AuthorizationException::class);
        $service->index($viewer, []);
    }

    public function test_listing_queries_do_not_grow_with_the_number_of_rows(): void
    {
        $admin = $this->member(true);
        $this->enable($admin, 'tasks');
        $this->enable($admin, 'utilities');
        $this->grant($admin, 'tasks', ['view', 'edit', 'manage']);
        $this->grant($admin, 'utilities', ['view', 'edit']);
        $meter = UtilityMeter::query()->create(['created_by_user_id' => $admin->id, 'name' => 'Meter', 'meter_type' => 'electricity', 'unit' => 'kWh', 'is_private' => false]);
        $addRows = function (int $day) use ($admin, $meter): void {
            $this->task($admin, false);
            $this->task($admin, true);
            UtilityReading::query()->create(['utility_meter_id' => $meter->id, 'created_by_user_id' => $admin->id, 'is_private' => false, 'reading_date' => "2026-01-0{$day}", 'value' => (string) $day]);
        };
        $queries = function (string $url) use ($admin): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($admin, 'web')->getJson($url)->assertOk();
            DB::disableQueryLog();

            // Eager loads and lazy relations are not what this guards; permission lookups are.
            return count(array_filter(DB::getQueryLog(), fn (array $query): bool => str_contains($query['query'], '_permissions') || str_contains($query['query'], 'module_states')));
        };

        $addRows(1);
        $tasks = $queries('/api/tasks');
        $readings = $queries("/api/utilities/meters/{$meter->id}");
        $addRows(2);
        $addRows(3);

        $this->assertSame($tasks, $queries('/api/tasks'));
        $this->assertSame($readings, $queries("/api/utilities/meters/{$meter->id}"));
    }

    private function member(bool $admin = false): User
    {
        HouseholdSettings::query()->whereKey(1)->update(['setup_completed_at' => now()]);

        return User::factory()->create(['is_admin' => $admin, 'is_active' => true]);
    }

    private function enable(User $admin, string $module): void
    {
        app(ModuleManagementService::class)->setEnabled($admin, $module, true);
    }

    /** @param list<string> $capabilities */
    private function grant(User $member, string $module, array $capabilities): void
    {
        ModuleUserPermission::query()->updateOrCreate(['user_id' => $member->id, 'module_key' => $module], [
            'can_view' => in_array('view', $capabilities, true),
            'can_create' => false,
            'can_edit' => in_array('edit', $capabilities, true),
            'can_manage' => in_array('manage', $capabilities, true),
        ]);
    }

    private function task(User $owner, bool $private): HouseholdTask
    {
        return HouseholdTask::query()->create([
            'owner_user_id' => $private ? $owner->id : null, 'created_by_user_id' => $owner->id, 'is_private' => $private,
            'title' => 'Task', 'timezone' => 'UTC', 'priority' => 'low',
        ]);
    }

    private function share(HouseholdTask $task, User $member, ModuleCapability $capability): void
    {
        ResourceUserPermission::query()->create([
            'resource_type' => $task->getMorphClass(), 'resource_id' => $task->id,
            'user_id' => $member->id, 'capability' => $capability->value,
        ]);
    }
}
