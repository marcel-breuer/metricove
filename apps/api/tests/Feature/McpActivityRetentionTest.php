<?php

namespace Tests\Feature;

use App\Models\HouseholdSettings;
use App\Models\McpAccessToken;
use App\Models\McpActivityLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class McpActivityRetentionTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_read_and_update_retention_within_bounds(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'is_active' => true]);
        $this->actingAs($admin, 'web')->getJson('/api/admin/settings')->assertOk()->assertJsonPath('mcp_activity_retention_days', 90);
        foreach ([7, 365] as $days) {
            $this->patchJson('/api/admin/settings/mcp-activity-retention', ['retention_days' => $days])->assertOk()->assertJsonPath('retention_days', $days);
        }
        foreach ([6, 366] as $days) {
            $this->patchJson('/api/admin/settings/mcp-activity-retention', ['retention_days' => $days])->assertUnprocessable();
        }
    }

    public function test_prune_command_uses_household_retention_setting(): void
    {
        $user = User::factory()->create(['is_admin' => true, 'is_active' => true]);
        $token = McpAccessToken::query()->create(['user_id' => $user->id, 'name' => 'Agent', 'token_hash' => hash('sha256', 'secret'), 'scopes' => []]);
        HouseholdSettings::query()->whereKey(1)->update(['mcp_activity_retention_days' => 7]);
        McpActivityLog::query()->create(['mcp_access_token_id' => $token->id, 'user_id' => $user->id, 'tool_name' => 'search', 'module' => 'core', 'type' => 'read', 'result' => 'success', 'created_at' => now()->subDays(8)]);
        $this->artisan('mcp:prune-activity')->assertSuccessful();
        $this->assertDatabaseCount('mcp_activity_logs', 0);
    }
}
