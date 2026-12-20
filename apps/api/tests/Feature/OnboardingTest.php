<?php

namespace Tests\Feature;

use App\Models\HouseholdSettings;
use App\Models\ModuleUserPermission;
use App\Models\User;
use App\Services\Modules\ModuleManagementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OnboardingTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_only_steps_are_hidden_from_members_and_inaccessible_modules_are_filtered(): void
    {
        $admin = $this->member(true);
        $member = $this->member();
        app(ModuleManagementService::class)->setEnabled($admin, 'shopping', true);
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

    private function member(bool $admin = false): User
    {
        HouseholdSettings::query()->whereKey(1)->update(['setup_completed_at' => now()]);

        return User::factory()->create(['is_admin' => $admin, 'is_active' => true]);
    }
}
