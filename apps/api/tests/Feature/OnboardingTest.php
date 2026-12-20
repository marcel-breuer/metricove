<?php

namespace Tests\Feature;

use App\Models\HouseholdSettings;
use App\Models\ModuleUserPermission;
use App\Models\User;
use App\Services\Modules\ModuleManagementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class OnboardingTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_only_steps_are_hidden_from_members_and_inaccessible_modules_are_filtered(): void
    {
        $admin = $this->member(true);
        $member = $this->member();
        app(ModuleManagementService::class)->setEnabled($admin, 'shopping', true);
        $initialKeys = collect($this->actingAs($member, 'web')->getJson('/api/onboarding')->assertOk()->json('steps'))->pluck('key')->all();
        $this->assertContains('shopping', $initialKeys);
        ModuleUserPermission::query()->where('user_id', $member->id)->where('module_key', 'shopping')->update(['can_view' => false, 'can_create' => false, 'can_edit' => false, 'can_manage' => false]);

        $response = $this->actingAs($member, 'web')->getJson('/api/onboarding')->assertOk();
        $keys = collect($response->json('steps'))->pluck('key')->all();
        $this->assertNotContains('modules', $keys);
        $this->assertNotContains('invite', $keys);
        $this->assertNotContains('shopping', $keys);
        $this->assertContains('mcp', $keys);

        $adminKeys = collect($this->actingAs($admin, 'web')->getJson('/api/onboarding')->assertOk()->json('steps'))->pluck('key')->all();
        $this->assertContains('modules', $adminKeys);
        $this->assertContains('invite', $adminKeys);
    }

    public function test_member_can_dismiss_and_reopen_checklist_state_on_server(): void
    {
        $member = $this->member();
        $otherMember = $this->member();
        $this->actingAs($member, 'web')->patchJson('/api/onboarding', ['dismissed' => true])->assertOk()->assertJsonPath('dismissed', true);
        $this->getJson('/api/onboarding')->assertOk()->assertJsonPath('dismissed', true);
        $this->actingAs($otherMember, 'web')->getJson('/api/onboarding')->assertOk()->assertJsonPath('dismissed', false);
        $this->actingAs($member, 'web');
        $this->patchJson('/api/onboarding', ['dismissed' => false])->assertOk();
        $this->getJson('/api/onboarding')->assertOk()->assertJsonPath('dismissed', false);
    }

    public function test_disabled_modules_are_not_returned_even_when_member_has_a_grant(): void
    {
        $member = $this->member();
        ModuleUserPermission::query()->create(['user_id' => $member->id, 'module_key' => 'utilities', 'can_view' => true, 'can_create' => true, 'can_edit' => false, 'can_manage' => false]);

        $keys = collect($this->actingAs($member, 'web')->getJson('/api/onboarding')->assertOk()->json('steps'))->pluck('key')->all();
        $this->assertNotContains('meter', $keys);
    }

    public function test_completion_flags_follow_visible_records_and_active_unexpired_mcp_tokens(): void
    {
        $admin = $this->member(true);
        $member = $this->member();
        app(ModuleManagementService::class)->setEnabled($admin, 'shopping', true);
        DB::table('shopping_lists')->insert(['owner_user_id' => null, 'created_by_user_id' => $admin->id, 'is_private' => false, 'name' => 'Household list', 'version' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $tokenId = DB::table('mcp_access_tokens')->insertGetId(['user_id' => $member->id, 'name' => 'MCP test token', 'token_hash' => hash('sha256', 'token'), 'scopes' => json_encode(['core:profile:view']), 'expires_at' => now()->subMinute(), 'revoked_at' => null, 'created_at' => now(), 'updated_at' => now()]);

        $steps = collect($this->actingAs($member, 'web')->getJson('/api/onboarding')->assertOk()->json('steps'))->keyBy('key');
        $this->assertTrue($steps->get('shopping')['done']);
        $this->assertFalse($steps->get('mcp')['done']);
        DB::table('mcp_access_tokens')->where('id', $tokenId)->update(['expires_at' => now()->addDay()]);
        $this->assertTrue(collect($this->getJson('/api/onboarding')->assertOk()->json('steps'))->keyBy('key')->get('mcp')['done']);
        DB::table('mcp_access_tokens')->where('id', $tokenId)->update(['revoked_at' => now()]);
        $this->assertFalse(collect($this->getJson('/api/onboarding')->assertOk()->json('steps'))->keyBy('key')->get('mcp')['done']);
    }

    public function test_private_records_from_other_members_do_not_complete_steps_but_shared_records_do(): void
    {
        $admin = $this->member(true);
        $member = $this->member();
        $owner = $this->member();
        app(ModuleManagementService::class)->setEnabled($admin, 'utilities', true);
        app(ModuleManagementService::class)->setEnabled($admin, 'vehicles', true);
        app(ModuleManagementService::class)->setEnabled($admin, 'tracking', true);
        app(ModuleManagementService::class)->setEnabled($admin, 'shopping', true);

        foreach (['shopping_lists', 'utility_meters', 'vehicles', 'tracker_definitions'] as $table) {
            DB::table($table)->insert($this->record($table, $owner->id, true));
        }
        $privateSteps = collect($this->actingAs($member, 'web')->getJson('/api/onboarding')->assertOk()->json('steps'))->keyBy('key');
        foreach (['shopping', 'meter', 'vehicle', 'tracker'] as $key) {
            $this->assertFalse($privateSteps->get($key)['done']);
        }

        foreach (['shopping_lists', 'utility_meters', 'vehicles', 'tracker_definitions'] as $table) {
            DB::table($table)->insert($this->record($table, null, false));
        }
        $sharedSteps = collect($this->getJson('/api/onboarding')->assertOk()->json('steps'))->keyBy('key');
        foreach (['shopping', 'meter', 'vehicle', 'tracker'] as $key) {
            $this->assertTrue($sharedSteps->get($key)['done']);
        }
    }

    public function test_guests_are_rejected_and_dismissed_must_be_boolean(): void
    {
        $this->getJson('/api/onboarding')->assertUnauthorized();
        $this->patchJson('/api/onboarding', ['dismissed' => false])->assertUnauthorized();
        $member = $this->member();
        $this->actingAs($member, 'web')->patchJson('/api/onboarding', ['dismissed' => 'yes'])->assertUnprocessable();
        $this->patchJson('/api/onboarding', [])->assertUnprocessable();
    }

    /** @return array<string, mixed> */
    private function record(string $table, ?int $ownerId, bool $private): array
    {
        $common = ['owner_user_id' => $ownerId, 'created_by_user_id' => $ownerId, 'is_private' => $private, 'created_at' => now(), 'updated_at' => now()];

        return match ($table) {
            'shopping_lists' => [...$common, 'name' => 'Test list', 'version' => 1],
            'utility_meters' => [...$common, 'name' => 'Test meter', 'meter_type' => 'electricity', 'unit' => 'kWh'],
            'vehicles' => [...$common, 'name' => 'Test car', 'make' => 'Test', 'model' => 'Car', 'fuel_type' => 'petrol'],
            'tracker_definitions' => [...$common, 'name' => 'Test tracker'],
            default => throw new \InvalidArgumentException('Unsupported onboarding record table.'),
        };
    }

    private function member(bool $admin = false): User
    {
        HouseholdSettings::query()->whereKey(1)->update(['setup_completed_at' => now()]);

        return User::factory()->create(['is_admin' => $admin, 'is_active' => true]);
    }
}
