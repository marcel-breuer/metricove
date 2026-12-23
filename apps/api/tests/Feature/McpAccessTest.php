<?php

namespace Tests\Feature;

use App\Models\HouseholdAuditEvent;
use App\Models\HouseholdSettings;
use App\Models\McpAccessToken;
use App\Models\McpActivityLog;
use App\Models\MeasurementUnit;
use App\Models\ModuleUserPermission;
use App\Models\ReceiptDocument;
use App\Models\User;
use App\Models\UtilityMeter;
use App\Models\UtilityReading;
use App\Services\Mcp\McpAccessService;
use App\Services\Mcp\McpActivityRecorder;
use App\Services\Modules\ModuleManagementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class McpAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_activity_list_is_owner_scoped_filtered_and_never_returns_arguments(): void
    {
        $owner = $this->admin();
        $other = User::factory()->create(['is_admin' => true, 'is_active' => true]);
        $token = McpAccessToken::query()->create(['user_id' => $owner->id, 'name' => 'Agent', 'token_hash' => hash('sha256', 'agent-secret'), 'scopes' => []]);
        McpActivityLog::query()->create(['mcp_access_token_id' => $token->id, 'user_id' => $owner->id, 'tool_name' => 'search', 'module' => 'recipes', 'type' => 'read', 'result' => 'success']);
        $response = $this->actingAs($owner, 'web')->getJson('/api/profile/mcp/activity?token='.$token->id.'&module=recipes&type=read')->assertOk();
        $response->assertJsonPath('data.0.tool_name', 'search')->assertJsonMissing(['arguments' => '']);
        $this->assertSame(1, $response->json('total'));
        $this->actingAs($other, 'web')->getJson('/api/profile/mcp/activity?token='.$token->id)->assertOk()->assertJsonPath('total', 0);
        $this->assertDatabaseMissing('mcp_activity_logs', ['tool_name' => 'sentinel-secret-value']);
    }

    public function test_mcp_tool_dispatch_records_metadata_without_arguments_and_recorder_failure_is_safe(): void
    {
        $owner = $this->admin();
        $secret = $this->createToken($owner, ['core:profile:view']);
        $this->mcp($secret, 'tools/call', ['name' => 'show_current_member_profile', 'arguments' => (object) []])->assertOk();
        $this->assertDatabaseHas('mcp_activity_logs', ['tool_name' => 'show_current_member_profile', 'user_id' => $owner->id, 'result' => 'success']);
        $this->mcp($secret, 'tools/call', ['name' => 'unknown_tool', 'arguments' => ['value' => 'activity-secret-sentinel']])->assertStatus(400);
        $this->assertDatabaseHas('mcp_activity_logs', ['tool_name' => 'unknown_tool', 'result' => 'error']);
        $columns = array_keys(get_object_vars(DB::selectOne('select * from mcp_activity_logs limit 1')));
        $stored = DB::table('mcp_activity_logs')->first();
        $this->assertNotNull($stored);
        foreach ($columns as $column) {
            $this->assertStringNotContainsString('activity-secret-sentinel', (string) $stored->{$column});
        }

        $this->app->instance(McpActivityRecorder::class, new class extends McpActivityRecorder
        {
            public function record(McpAccessToken $token, string $tool, string $module, string $type, string $result): void
            {
                throw new \RuntimeException('recorder unavailable');
            }
        });
        $this->mcp($secret, 'tools/call', ['name' => 'show_current_member_profile', 'arguments' => (object) []])->assertOk();
    }

    public function test_assistant_registry_reads_record_their_module_and_denied_calls_are_recorded(): void
    {
        $admin = $this->admin();
        $this->enableModule($admin, 'shopping');
        $this->grant($admin, 'shopping', ['view' => true]);
        $secret = $this->createToken($admin, ['shopping:view']);

        $this->mcp($secret, 'tools/call', [
            'name' => 'list_visible_shopping_lists', 'arguments' => (object) [],
        ])->assertOk();

        $this->assertDatabaseHas('mcp_activity_logs', [
            'tool_name' => 'list_visible_shopping_lists', 'module' => 'shopping', 'type' => 'read', 'result' => 'success',
        ]);

        $deniedSecret = $this->createToken($admin, ['core:profile:view']);
        $this->mcp($deniedSecret, 'tools/call', [
            'name' => 'list_visible_shopping_lists', 'arguments' => (object) [],
        ]);
        $this->assertDatabaseHas('mcp_activity_logs', [
            'tool_name' => 'list_visible_shopping_lists', 'module' => 'shopping', 'type' => 'read', 'result' => 'denied',
        ]);
    }

    public function test_rejected_mcp_batches_do_not_record_embedded_tool_calls_for_either_protocol_revision(): void
    {
        $admin = $this->admin();
        $secret = $this->createToken($admin, ['core:profile:view']);
        $batch = [
            ['jsonrpc' => '2.0', 'id' => 'batch-known', 'method' => 'tools/call', 'params' => ['name' => 'show_current_member_profile', 'arguments' => (object) []]],
            ['jsonrpc' => '2.0', 'id' => 'batch-unknown', 'method' => 'tools/call', 'params' => ['name' => 'unknown_tool', 'arguments' => (object) []]],
        ];

        $this->mcpBatch($secret, $batch, '2026-07-28')->assertStatus(400);
        $this->assertDatabaseCount('mcp_activity_logs', 0);

        $this->mcpBatch($secret, $batch, '2025-06-18')->assertStatus(400);
        $this->assertDatabaseCount('mcp_activity_logs', 0);
    }

    public function test_mcp_clients_can_read_the_generated_http_api_contract(): void
    {
        $admin = $this->admin();
        if (! Storage::disk('local')->exists('scribe/openapi.yaml')) {
            $this->artisan('scribe:generate')->assertExitCode(0);
        }

        $this->actingAs($admin, 'web')->get('/docs/api')->assertOk();
        $openApi = $this->actingAs($admin, 'web')->getJson('/docs/api.json')->assertOk();
        $this->assertArrayHasKey('/api/health', $openApi->json('paths'));

        $secret = $this->createToken($admin, ['core:profile:view']);
        $this->app['auth']->forgetGuards();
        $this->withToken($secret)->getJson('/api/profile')->assertUnauthorized();

        $resources = $this->mcp($secret, 'resources/list')->assertOk();
        $this->assertSame(
            ['metricove://api/http/openapi.json', 'metricove://mcp/approval-workflow', 'metricove://mcp/household-overview'],
            array_column($resources->json('result.resources'), 'uri'),
        );

        $resourceRead = $this->mcp($secret, 'resources/read', [
            'uri' => 'metricove://api/http/openapi.json',
        ]);
        $this->assertSame(200, $resourceRead->getStatusCode(), $resourceRead->getContent());
        $reference = $resourceRead->json('result.contents.0');
        $specification = json_decode($reference['text'], true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame('application/json', $reference['mimeType']);
        $this->assertSame('3.1.0', $specification['openapi']);
        $this->assertArrayHasKey('/api/health', $specification['paths']);
        $this->assertArrayNotHasKey('/api/mcp', $specification['paths']);
        $this->assertSame('cookie', $specification['components']['securitySchemes']['sessionCookie']['in']);
    }

    public function test_tokens_are_hashed_scoped_revocable_and_modules_are_rechecked(): void
    {
        $admin = $this->admin();
        $this->enableModule($admin, 'utilities');
        $this->grant($admin, 'utilities', ['view' => true, 'create' => true]);

        $created = $this->actingAs($admin, 'web')->postJson('/api/profile/mcp/tokens', [
            'name' => 'Read utilities',
            'scopes' => ['utilities:view'],
            'expires_in_days' => 90,
        ])->assertCreated();
        $secret = $created->json('secret');
        $this->assertIsString($secret);
        $this->assertDatabaseMissing('mcp_access_tokens', ['token_hash' => $secret]);
        $stored = McpAccessToken::query()->findOrFail($created->json('token.id'));
        $this->assertSame(hash('sha256', $secret), $stored->token_hash);
        $this->assertSame('full', $stored->tool_profile);

        $this->postJson('/api/mcp', [])->assertUnauthorized()->assertHeader('WWW-Authenticate', 'Bearer');
        $list = $this->mcp($secret, 'tools/list')->assertOk();
        $this->assertStringContainsString('no-store', $list->headers->get('Cache-Control', ''));
        $names = array_column($list->json('result.tools'), 'name');
        $this->assertContains('summarize_visible_utility_readings', $names);
        $this->assertContains('show_visible_utility_meter', $names);
        $this->assertContains('list_visible_utility_reading_revisions', $names);
        $this->assertNotContains('show_visible_recipe', $names);

        $profileSecret = $this->createToken($admin, ['core:profile:view']);
        $profileNames = array_column($this->mcp($profileSecret, 'tools/list')->assertOk()->json('result.tools'), 'name');
        $this->assertSame(['show_current_member_profile'], $profileNames);
        $profile = $this->mcp($profileSecret, 'tools/call', ['name' => 'show_current_member_profile', 'arguments' => (object) []])
            ->assertOk()->json('result.structuredContent.profile');
        $this->assertSame($admin->name, $profile['name']);
        $this->assertArrayNotHasKey('email', $profile);

        app(ModuleManagementService::class)->setEnabled($admin, 'utilities', false);
        $afterDisable = $this->mcp($secret, 'tools/list')->assertOk();
        $this->assertSame([], $afterDisable->json('result.tools'));

        $this->actingAs($admin, 'web')->getJson('/api/profile/mcp')
            ->assertOk()
            ->assertJsonMissing(['secret' => $secret]);
        $this->actingAs($admin, 'web')->deleteJson('/api/profile/mcp/tokens/'.$stored->id)->assertOk();
        $this->mcp($secret, 'tools/list')->assertUnauthorized();
        $this->assertDatabaseHas('household_audit_events', ['action' => 'mcp.token.created']);
        $this->assertDatabaseHas('household_audit_events', ['action' => 'mcp.token.revoked']);
    }

    public function test_compact_profile_lists_generic_reads_and_keeps_only_authorized_writes(): void
    {
        $admin = $this->admin();
        $this->enableModule($admin, 'recipes');
        $this->grant($admin, 'recipes', ['view' => true, 'create' => true]);
        $secret = $this->actingAs($admin, 'web')->postJson('/api/profile/mcp/tokens', [
            'name' => 'Compact client', 'scopes' => ['recipes:view', 'recipes:create'], 'expires_in_days' => 30, 'tool_profile' => 'compact',
        ])->assertCreated()->json('secret');
        $tools = $this->mcp($secret, 'tools/list')->assertOk()->json('result.tools');
        $names = array_column($tools, 'name');
        $this->assertContains('search', $names);
        $this->assertContains('get', $names);
        $this->assertContains('preview_create_recipe', $names);
        $this->assertNotContains('show_visible_recipe', $names);
        $this->assertNotContains('list_visible_recipes', $names);
        $modules = ['recipes', 'notes', 'shopping', 'tracking', 'utilities', 'vehicles', 'pantry', 'tasks', 'meal_planning'];
        $broad = [];
        foreach ($modules as $module) {
            $this->enableModule($admin, $module);
            $this->grant($admin, $module, ['view' => true, 'create' => true]);
            array_push($broad, "{$module}:view", "{$module}:create");
        }
        $fullSecret = $this->createToken($admin, $broad);
        $fullTools = $this->mcp($fullSecret, 'tools/list')->assertOk()->json('result.tools');
        $compactSecret = $this->actingAs($admin, 'web')->postJson('/api/profile/mcp/tokens', [
            'name' => 'Compact broad', 'scopes' => $broad, 'expires_in_days' => 30, 'tool_profile' => 'compact',
        ])->assertCreated()->json('secret');
        $tools = $this->mcp($compactSecret, 'tools/list')->assertOk()->json('result.tools');
        $compactBytes = strlen(json_encode($tools, JSON_THROW_ON_ERROR));
        $fullBytes = strlen(json_encode($fullTools, JSON_THROW_ON_ERROR));
        $this->assertLessThan($fullBytes, $compactBytes);
        fwrite(STDOUT, sprintf("MCP tool definitions: compact %d bytes (~%d tokens), full %d bytes (~%d tokens)\n", $compactBytes, (int) ceil($compactBytes / 4), $fullBytes, (int) ceil($fullBytes / 4)));
        $this->assertSame('compact', McpAccessToken::query()->where('name', 'Compact client')->firstOrFail()->tool_profile);
        $this->mcp($secret, 'tools/call', ['name' => 'get', 'arguments' => ['type' => 'recipes', 'id' => 999999]])->assertOk()
            ->assertJsonPath('result.isError', true);
        app(ModuleManagementService::class)->setEnabled($admin, 'recipes', false);
        $this->assertSame([], $this->mcp($secret, 'tools/list')->assertOk()->json('result.tools'));
    }

    public function test_non_expiring_tokens_remain_usable_and_revocable(): void
    {
        $admin = $this->admin();
        $this->enableModule($admin, 'utilities');
        $this->grant($admin, 'utilities', ['view' => true]);

        $created = $this->actingAs($admin, 'web')->postJson('/api/profile/mcp/tokens', [
            'name' => 'Long-lived utilities client',
            'scopes' => ['utilities:view'],
            'expires_in_days' => null,
        ])->assertCreated()->assertJsonPath('token.expires_at', null);

        $secret = $created->json('secret');
        $token = McpAccessToken::query()->findOrFail($created->json('token.id'));
        $this->assertNull($token->expires_at);
        $this->assertTrue($token->isUsable());
        $this->assertDatabaseHas('household_audit_events', [
            'action' => 'mcp.token.created',
        ]);

        $this->mcp($secret, 'tools/list')->assertOk();
        $this->actingAs($admin, 'web')->getJson('/api/profile/mcp')
            ->assertOk()
            ->assertJsonPath('tokens.0.expires_at', null);

        $this->actingAs($admin, 'web')->deleteJson('/api/profile/mcp/tokens/'.$token->id)->assertOk();
        $this->assertFalse($token->fresh()->isUsable());
        $this->mcp($secret, 'tools/list')->assertUnauthorized();

        $this->actingAs($admin, 'web')->postJson('/api/profile/mcp/tokens', [
            'name' => 'Invalid long expiry',
            'scopes' => ['utilities:view'],
            'expires_in_days' => 366,
        ])->assertUnprocessable()->assertJsonValidationErrors('expires_in_days');
    }

    public function test_module_permission_levels_token_overrides_direct_execution_and_audit(): void
    {
        $admin = $this->admin();
        $this->enableModule($admin, 'utilities');
        $this->grant($admin, 'utilities', ['view' => true, 'create' => true]);
        $meter = UtilityMeter::query()->create([
            'owner_user_id' => null,
            'created_by_user_id' => $admin->id,
            'name' => 'Permission test meter',
            'meter_type' => 'electricity',
            'unit' => 'kWh',
            'is_private' => false,
        ]);

        $this->actingAs($admin, 'web')->patchJson('/api/profile/mcp/permissions', [
            'module_permissions' => ['utilities' => ['level' => 'read_only']],
        ])->assertOk()->assertJsonPath('module_permissions.utilities.level', 'read_only');
        $readOnlySecret = $this->createToken($admin, ['utilities:view', 'utilities:create']);
        $this->assertContains('preview_utility_reading', array_column($this->mcp($readOnlySecret, 'tools/list')->assertOk()->json('result.tools'), 'name'));
        $denied = $this->mcp($readOnlySecret, 'tools/call', [
            'name' => 'preview_utility_reading',
            'arguments' => ['meter_id' => $meter->id, 'reading_date' => '2026-12-01', 'value' => '42'],
        ])->assertOk();
        $this->assertTrue($denied->json('result.isError'));
        $this->assertStringContainsString('read-only', $denied->json('result.content.0.text'));
        $this->assertDatabaseCount('utility_readings', 0);

        $this->actingAs($admin, 'web')->patchJson('/api/profile/mcp/permissions', [
            'module_permissions' => ['utilities' => ['level' => 'write_with_approval']],
        ])->assertOk();
        $overrideResponse = $this->actingAs($admin, 'web')->postJson('/api/profile/mcp/tokens', [
            'name' => 'Direct utility client',
            'scopes' => ['utilities:view', 'utilities:create'],
            'expires_in_days' => 30,
            'permission_overrides' => ['utilities' => ['level' => 'write_without_approval']],
        ])->assertCreated();
        $directSecret = $overrideResponse->json('secret');
        $direct = $this->mcp($directSecret, 'tools/call', [
            'name' => 'preview_utility_reading',
            'arguments' => ['meter_id' => $meter->id, 'reading_date' => '2026-12-01', 'value' => '42', 'note' => 'Direct entry'],
        ])->assertOk();
        $result = $direct->json('result.structuredContent');
        if (! is_array($result)) {
            $result = json_decode($direct->json('result.content.0.text'), true, flags: JSON_THROW_ON_ERROR);
        }
        $this->assertSame('executed', $result['state']);
        $this->assertDatabaseCount('utility_readings', 1);
        $this->assertDatabaseHas('household_audit_events', [
            'action' => 'mcp.action.executed_without_approval',
            'subject_user_id' => $admin->id,
        ]);
        $event = HouseholdAuditEvent::query()->where('action', 'mcp.action.executed_without_approval')->firstOrFail();
        $this->assertSame($overrideResponse->json('token.id'), $event->details['token_id']);
        $this->assertSame('utilities', $event->details['module']);
        $this->assertSame('utility_reading.create', $event->details['action']);
        $this->assertArrayNotHasKey('payload', $event->details);
        $this->assertContains('value', $event->details['payload_fields']);

        $this->actingAs($admin, 'web')->patchJson('/api/profile/mcp/permissions', [
            'module_permissions' => ['utilities' => ['level' => 'no_access']],
        ])->assertOk();
        $this->assertNotContains('preview_utility_reading', array_column($this->mcp($readOnlySecret, 'tools/list')->assertOk()->json('result.tools'), 'name'));
    }

    public function test_utility_write_requires_profile_approval_and_is_idempotent(): void
    {
        $admin = $this->admin();
        $this->enableModule($admin, 'utilities');
        $this->grant($admin, 'utilities', ['view' => true, 'create' => true]);
        $meter = UtilityMeter::query()->create([
            'owner_user_id' => null,
            'created_by_user_id' => $admin->id,
            'name' => 'Kitchen electricity',
            'meter_type' => 'electricity',
            'unit' => 'kWh',
            'is_private' => false,
        ]);
        $secret = $this->createToken($admin, ['utilities:create']);
        $previewResponse = $this->mcp($secret, 'tools/call', [
            'name' => 'preview_utility_reading',
            'arguments' => [
                'meter_id' => $meter->id,
                'reading_date' => '2026-10-20',
                'value' => '987',
                'note' => 'Read from meter display',
            ],
        ])->assertOk();
        $preview = $previewResponse->json('result.structuredContent');
        if (! is_array($preview)) {
            $preview = json_decode($previewResponse->json('result.content.0.text'), true, flags: JSON_THROW_ON_ERROR);
        }

        $this->assertSame('pending_human_approval', $preview['state']);
        $this->assertDatabaseCount('utility_readings', 0);
        $storedPreview = DB::table('mcp_action_previews')->where('id', $preview['preview_id'])->value('payload');
        $this->assertIsString($storedPreview);
        $this->assertStringNotContainsString('987.000000', $storedPreview);
        $this->assertStringNotContainsString('Read from meter display', $storedPreview);

        $this->actingAs($admin, 'web')->getJson('/api/profile/mcp')
            ->assertOk()
            ->assertJsonPath('actions.0.value', '987')
            ->assertJsonPath('actions.0.note', 'Read from meter display');
        $unapproved = $this->mcp($secret, 'tools/call', [
            'name' => 'complete_approved_utility_reading',
            'arguments' => ['preview_id' => $preview['preview_id'], 'idempotency_key' => (string) Str::uuid()],
        ])->assertOk();
        $this->assertTrue($unapproved->json('result.isError') === true);
        $this->assertDatabaseCount('utility_readings', 0);

        $this->actingAs($admin, 'web')->postJson('/api/profile/mcp/actions/'.$preview['preview_id'].'/approve')->assertOk();
        $idempotencyKey = (string) Str::uuid();
        app(ModuleManagementService::class)->setEnabled($admin, 'utilities', false);
        $disabledCompletion = $this->mcp($secret, 'tools/call', [
            'name' => 'complete_approved_utility_reading',
            'arguments' => ['preview_id' => $preview['preview_id'], 'idempotency_key' => $idempotencyKey],
        ]);
        $this->assertTrue($disabledCompletion->getStatusCode() !== 200 || $disabledCompletion->json('result.isError') === true);
        $this->assertDatabaseCount('utility_readings', 0);
        app(ModuleManagementService::class)->setEnabled($admin, 'utilities', true);
        $completion = $this->mcp($secret, 'tools/call', [
            'name' => 'complete_approved_utility_reading',
            'arguments' => ['preview_id' => $preview['preview_id'], 'idempotency_key' => $idempotencyKey],
        ])->assertOk();
        $result = $completion->json('result.structuredContent');
        if (! is_array($result)) {
            $result = json_decode($completion->json('result.content.0.text'), true, flags: JSON_THROW_ON_ERROR);
        }

        $this->assertSame('completed', $result['status']);
        $this->assertSame('987.000000', UtilityReading::query()->firstOrFail()->value);
        $this->assertSame('Read from meter display', UtilityReading::query()->firstOrFail()->note);
        $this->assertDatabaseCount('utility_readings', 1);

        $replay = $this->mcp($secret, 'tools/call', [
            'name' => 'complete_approved_utility_reading',
            'arguments' => ['preview_id' => $preview['preview_id'], 'idempotency_key' => $idempotencyKey],
        ])->assertOk();
        $this->assertSame($result, $replay->json('result.structuredContent'));
        $this->assertDatabaseCount('utility_readings', 1);
        $differentKeyReplay = $this->mcp($secret, 'tools/call', [
            'name' => 'complete_approved_utility_reading',
            'arguments' => ['preview_id' => $preview['preview_id'], 'idempotency_key' => (string) Str::uuid()],
        ])->assertOk();
        $this->assertTrue($differentKeyReplay->json('result.isError') === true);
        $this->assertDatabaseCount('utility_readings', 1);
        $this->assertDatabaseHas('household_audit_events', ['action' => 'mcp.action.previewed']);
        $this->assertDatabaseHas('household_audit_events', ['action' => 'mcp.action.approved']);
        $this->assertDatabaseHas('household_audit_events', ['action' => 'mcp.action.executed']);

        $this->assertSame(0, HouseholdAuditEvent::query()->where('action', 'like', 'mcp.%')->whereRaw("CAST(details AS TEXT) LIKE '%987.000000%'")->count());
    }

    public function test_recipe_write_requires_member_approval_and_replays_idempotently(): void
    {
        $admin = $this->admin();
        $this->enableModule($admin, 'recipes');
        $this->grant($admin, 'recipes', ['view' => true, 'create' => true, 'edit' => true]);
        MeasurementUnit::query()->create(['key' => 'bunch', 'position' => 14]);
        $secret = $this->createToken($admin, ['recipes:create', 'recipes:edit']);
        $tools = $this->mcp($secret, 'tools/list')->assertOk();
        $names = array_column($tools->json('result.tools'), 'name');
        $this->assertContains('preview_create_recipe', $names);
        $this->assertContains('preview_update_recipe', $names);
        $this->assertContains('preview_delete_recipe', $names);

        $previewResponse = $this->mcp($secret, 'tools/call', [
            'name' => 'preview_create_recipe',
            'arguments' => [
                'title' => 'Approved pasta',
                'instructions' => 'Boil and serve.',
                'servings' => 2,
                'visibility' => 'private',
                'ingredients' => [['name' => 'Pasta', 'quantity' => '250', 'unit' => 'BUNCH']],
            ],
        ])->assertOk();
        $preview = $previewResponse->json('result.structuredContent');
        if (! is_array($preview)) {
            $preview = json_decode($previewResponse->json('result.content.0.text'), true, flags: JSON_THROW_ON_ERROR);
        }
        $this->assertSame('pending_human_approval', $preview['state']);
        $this->assertDatabaseCount('recipes', 0);
        $this->assertStringNotContainsString('Approved pasta', DB::table('mcp_action_previews')->where('id', $preview['preview_id'])->value('payload'));

        $this->actingAs($admin, 'web')->getJson('/api/profile/mcp')
            ->assertOk()
            ->assertJsonPath('actions.0.action', 'Create a recipe')
            ->assertJsonPath('actions.0.details.title', 'Approved pasta');
        $this->actingAs($admin, 'web')->postJson('/api/profile/mcp/actions/'.$preview['preview_id'].'/approve')->assertOk();
        $idempotencyKey = (string) Str::uuid();
        $firstResponse = $this->mcp($secret, 'tools/call', [
            'name' => 'complete_approved_mcp_change',
            'arguments' => ['preview_id' => $preview['preview_id'], 'idempotency_key' => $idempotencyKey],
        ])->assertOk();
        $first = $firstResponse->json('result.structuredContent');
        if (! is_array($first)) {
            $first = json_decode($firstResponse->json('result.content.0.text'), true, flags: JSON_THROW_ON_ERROR);
        }
        $this->assertSame(['status' => 'completed'], $first);
        $this->assertDatabaseCount('recipes', 1);
        $this->assertDatabaseHas('recipe_ingredients', ['name' => 'Pasta', 'quantity' => '250.0000', 'unit' => 'bunch']);

        $recipeId = DB::table('recipes')->value('id');
        $updateResponse = $this->mcp($secret, 'tools/call', [
            'name' => 'preview_update_recipe',
            'arguments' => ['recipe_id' => $recipeId, 'ingredients' => [['name' => 'Pasta', 'quantity' => '300', 'unit' => 'bunch']]],
        ])->assertOk();
        $updatePreview = $updateResponse->json('result.structuredContent');
        if (! is_array($updatePreview)) {
            $updatePreview = json_decode($updateResponse->json('result.content.0.text'), true, flags: JSON_THROW_ON_ERROR);
        }
        $this->actingAs($admin, 'web')->postJson('/api/profile/mcp/actions/'.$updatePreview['preview_id'].'/approve')->assertOk();
        $this->mcp($secret, 'tools/call', [
            'name' => 'complete_approved_mcp_change',
            'arguments' => ['preview_id' => $updatePreview['preview_id'], 'idempotency_key' => (string) Str::uuid()],
        ])->assertOk();
        $this->assertDatabaseHas('recipe_ingredients', ['name' => 'Pasta', 'quantity' => '300.0000', 'unit' => 'bunch']);

        $replay = $this->mcp($secret, 'tools/call', [
            'name' => 'complete_approved_mcp_change',
            'arguments' => ['preview_id' => $preview['preview_id'], 'idempotency_key' => $idempotencyKey],
        ])->assertOk();
        $this->assertSame($first, $replay->json('result.structuredContent'));
        $this->assertDatabaseCount('recipes', 1);
        $this->assertDatabaseHas('household_audit_events', ['action' => 'mcp.action.previewed']);
        $this->assertDatabaseHas('household_audit_events', ['action' => 'mcp.action.approved']);
        $this->assertDatabaseHas('household_audit_events', ['action' => 'mcp.action.executed']);
    }

    public function test_unknown_mcp_unit_with_full_length_note_is_rejected_before_preview_creation(): void
    {
        $admin = $this->admin();
        $this->enableModule($admin, 'recipes');
        $this->grant($admin, 'recipes', ['view' => true, 'create' => true]);
        MeasurementUnit::query()->whereKey('tsp')->delete();
        $secret = $this->createToken($admin, ['recipes:create']);

        $response = $this->mcp($secret, 'tools/call', [
            'name' => 'preview_create_recipe',
            'arguments' => [
                'title' => 'Salt test', 'instructions' => 'Season.', 'servings' => 2, 'visibility' => 'private',
                'ingredients' => [['name' => 'Salt', 'quantity' => '1', 'unit' => 'TL', 'note' => str_repeat('x', 255)]],
            ],
        ])->assertOk();

        $this->assertTrue($response->json('result.isError') === true);
        $this->assertDatabaseCount('mcp_action_previews', 0);
        $this->assertDatabaseCount('recipes', 0);
    }

    public function test_removed_default_alias_becomes_review_note_for_mcp_recipe_create_and_update(): void
    {
        $admin = $this->admin();
        $this->enableModule($admin, 'recipes');
        $this->grant($admin, 'recipes', ['view' => true, 'create' => true, 'edit' => true]);
        MeasurementUnit::query()->whereKey('tsp')->delete();
        $secret = $this->createToken($admin, ['recipes:create', 'recipes:edit']);
        $base = ['name' => 'Salt', 'quantity' => '1', 'unit' => 'TL', 'note' => str_repeat('x', 159)];

        $this->completeMcpWrite($admin, $secret, 'preview_create_recipe', [
            'title' => 'Salt test', 'instructions' => 'Season.', 'servings' => 2, 'visibility' => 'private',
            'ingredients' => [$base],
        ]);
        $recipeId = DB::table('recipes')->value('id');
        $this->assertDatabaseHas('recipe_ingredients', [
            'recipe_id' => $recipeId, 'name' => 'Salt', 'quantity' => '1.0000', 'unit' => null,
            'note' => str_repeat('x', 159).' · Check unit: TL',
        ]);

        $this->completeMcpWrite($admin, $secret, 'preview_update_recipe', [
            'recipe_id' => $recipeId,
            'ingredients' => [['name' => 'Salt', 'quantity' => '2', 'unit' => 'TL']],
        ]);
        $this->assertDatabaseHas('recipe_ingredients', [
            'recipe_id' => $recipeId, 'name' => 'Salt', 'quantity' => '2.0000', 'unit' => null, 'note' => 'Check unit: TL',
        ]);
    }

    public function test_notion_recipe_import_tool_is_no_longer_offered(): void
    {
        $admin = $this->admin();
        foreach (['recipes'] as $module) {
            $this->enableModule($admin, $module);
            $this->grant($admin, $module, ['view' => true, 'create' => true]);
        }

        $this->assertNotContains('import:create', app(McpAccessService::class)->allowedScopes($admin));

        $secret = $this->createToken($admin, ['recipes:create']);
        $names = array_column($this->mcp($secret, 'tools/list')->assertOk()->json('result.tools'), 'name');
        $this->assertNotContains('preview_import_notion_recipes', $names);

        $response = $this->mcp($secret, 'tools/call', [
            'name' => 'preview_import_notion_recipes', 'arguments' => ['recipes' => [['source_id' => 'notion-recipe-1', 'title' => 'Lemon pasta']]],
        ])->assertStatus(400);
        $this->assertNotNull($response->json('error'));
        $this->assertDatabaseCount('mcp_action_previews', 0);
        $this->assertDatabaseCount('recipes', 0);
    }

    public function test_notes_mcp_writes_require_approval_and_keep_note_content_out_of_audit(): void
    {
        $admin = $this->admin();
        $this->enableModule($admin, 'notes');
        $this->grant($admin, 'notes', ['view' => true, 'create' => true, 'edit' => true]);
        $secret = $this->createToken($admin, ['notes:view', 'notes:create', 'notes:edit']);

        $names = array_column($this->mcp($secret, 'tools/list')->assertOk()->json('result.tools'), 'name');
        $this->assertContains('list_visible_notes', $names);
        $this->assertContains('show_visible_note', $names);
        $this->assertContains('preview_create_note', $names);
        $this->assertContains('preview_update_note', $names);
        $this->assertNotContains('preview_update_note', array_column(
            $this->mcp($this->createToken($admin, ['notes:view']), 'tools/list')->assertOk()->json('result.tools'), 'name',
        ));

        $response = $this->mcp($secret, 'tools/call', [
            'name' => 'preview_create_note',
            'arguments' => ['title' => 'Private MCP note', 'body' => 'Review the pantry list.'],
        ])->assertOk();
        $preview = $response->json('result.structuredContent');
        if (! is_array($preview)) {
            $preview = json_decode($response->json('result.content.0.text'), true, flags: JSON_THROW_ON_ERROR);
        }
        $this->assertDatabaseCount('notes', 0);
        $this->actingAs($admin, 'web')->postJson('/api/profile/mcp/actions/'.$preview['preview_id'].'/approve')->assertOk();
        $completed = $this->mcp($secret, 'tools/call', [
            'name' => 'complete_approved_mcp_change',
            'arguments' => ['preview_id' => $preview['preview_id'], 'idempotency_key' => (string) Str::uuid()],
        ])->assertOk();
        $this->assertSame('completed', $completed->json('result.structuredContent.status'));
        $this->assertDatabaseCount('notes', 1);
        $this->assertSame(0, HouseholdAuditEvent::query()->where('action', 'like', 'mcp.%')
            ->whereRaw("CAST(details AS TEXT) LIKE '%Review the pantry list.%'")->count());
    }

    public function test_receipt_mcp_read_is_scoped_and_omits_file_links(): void
    {
        $admin = $this->admin();
        $this->enableModule($admin, 'receipts');
        $this->grant($admin, 'receipts', ['view' => true]);
        ReceiptDocument::query()->create([
            'owner_user_id' => $admin->id,
            'is_private' => true,
            'file_path' => 'receipts/private-test.pdf',
            'mime_type' => 'application/pdf',
            'merchant' => 'Local shop',
            'invoice_date' => '2026-11-01',
            'amount' => '12.50',
            'currency' => 'EUR',
            'idempotency_key' => (string) Str::uuid(),
            'file_digest' => str_repeat('a', 64),
            'request_fingerprint' => str_repeat('b', 64),
        ]);

        $secret = $this->createToken($admin, ['receipts:view']);
        $response = $this->mcp($secret, 'tools/call', [
            'name' => 'list_visible_receipts',
            'arguments' => ['search' => 'Local shop'],
        ])->assertOk();
        $receipt = $response->json('result.structuredContent.receipts.0');
        $this->assertSame('Local shop', $receipt['merchant']);
        $this->assertArrayNotHasKey('file_url', $receipt);

        $coreSecret = $this->createToken($admin, ['core:profile:view']);
        $coreTools = array_column($this->mcp($coreSecret, 'tools/list')->assertOk()->json('result.tools'), 'name');
        $this->assertNotContains('list_visible_receipts', $coreTools);
        $this->assertNotContains('show_visible_receipt', $coreTools);

        $detail = $this->mcp($secret, 'tools/call', ['name' => 'show_visible_receipt', 'arguments' => ['receipt_id' => (int) $receipt['id']]])->assertOk();
        $shown = $detail->json('result.structuredContent.receipt');
        $this->assertSame('Local shop', $shown['merchant']);
        $this->assertSame('12.50', $shown['amount']);
        $this->assertArrayNotHasKey('file_url', $shown);
        $this->assertArrayNotHasKey('mime_type', $shown);
        $this->assertStringNotContainsString('private-test.pdf', (string) $detail->getContent());

        $other = User::factory()->create(['is_admin' => false, 'is_active' => true]);
        $this->grant($other, 'receipts', ['view' => true]);
        $otherSecret = $this->createToken($other, ['receipts:view']);
        $foreign = $this->mcp($otherSecret, 'tools/call', ['name' => 'show_visible_receipt', 'arguments' => ['receipt_id' => (int) $receipt['id']]]);
        $this->assertTrue($foreign->json('result.isError') ?? false || $foreign->json('error') !== null, $foreign->getContent());
        $this->assertStringNotContainsString('Local shop', (string) $foreign->getContent());

        $missing = $this->mcp($secret, 'tools/call', ['name' => 'show_visible_receipt', 'arguments' => ['receipt_id' => 999999]]);
        $this->assertTrue($missing->json('result.isError') ?? false || $missing->json('error') !== null, $missing->getContent());
    }

    public function test_write_tool_catalog_is_typed_and_gated_by_current_module_grants(): void
    {
        $admin = $this->admin();
        $modules = ['tracking', 'utilities', 'vehicles', 'recipes', 'meal_planning', 'pantry', 'shopping', 'analytics', 'tasks', 'notes', 'receipts'];
        foreach ($modules as $module) {
            $this->enableModule($admin, $module);
            $this->grant($admin, $module, ['view' => true, 'create' => true, 'edit' => true, 'manage' => true]);
        }

        $scopes = app(McpAccessService::class)->allowedScopes($admin);
        $secret = $this->createToken($admin, $scopes);
        $tools = [];
        $cursor = null;
        do {
            $params = $cursor === null ? [] : ['cursor' => $cursor];
            $page = $this->mcp($secret, 'tools/list', $params)->assertOk()->json('result');
            $tools = [...$tools, ...($page['tools'] ?? [])];
            $cursor = $page['nextCursor'] ?? null;
        } while (is_string($cursor) && $cursor !== '');
        $names = array_column($tools, 'name');

        foreach ([
            'preview_create_utility_meter', 'preview_update_utility_meter', 'preview_create_utility_tariff', 'preview_update_utility_tariff', 'preview_create_vehicle', 'preview_update_vehicle',
            'preview_add_vehicle_maintenance', 'preview_add_vehicle_insurance', 'preview_add_vehicle_cost',
            'preview_create_recipe', 'preview_create_meal_plan_slot', 'preview_create_pantry_item', 'preview_create_shopping_list',
            'preview_create_analytics_widget', 'preview_create_household_task', 'complete_approved_mcp_change',
            'show_current_member_profile', 'show_visible_recipe', 'list_meal_plan_week',
            'list_visible_tracker_schemas', 'show_visible_tracker_schema', 'list_visible_tracker_entries',
            'show_visible_utility_meter', 'list_visible_utility_reading_revisions', 'list_utility_tariffs', 'show_utility_cost_summary',
            'show_visible_vehicle', 'list_visible_vehicle_odometer_revisions', 'list_visible_pantry_movements',
            'show_visible_shopping_list', 'list_visible_shopping_history', 'list_visible_task_assignees',
            'list_visible_task_history', 'list_visible_analytics_metrics',
            'list_visible_notes', 'show_visible_note', 'list_visible_note_folders', 'list_visible_receipts',
            'preview_create_note', 'preview_update_note', 'preview_archive_note', 'preview_create_note_folder',
        ] as $name) {
            $this->assertContains($name, $names, implode(', ', $names));
        }

        foreach ($tools as $tool) {
            if (str_starts_with($tool['name'], 'preview_')) {
                $this->assertSame(false, $tool['inputSchema']['additionalProperties'] ?? null, $tool['name']);
            }
        }

        $byName = array_column($tools, null, 'name');
        $this->assertArrayHasKey('min_quantity', $byName['preview_create_pantry_item']['inputSchema']['properties']);
        $this->assertArrayHasKey('min_quantity', $byName['preview_update_pantry_item']['inputSchema']['properties']);
        $this->actingAs($admin, 'web')->postJson('/api/pantry', [
            'name' => 'MCP low stock', 'quantity' => '0.500', 'min_quantity' => '1.000', 'unit' => 'kg', 'visibility' => 'private',
        ])->assertCreated();
        $pantryRead = $this->mcp($secret, 'tools/call', [
            'name' => 'list_visible_pantry_items', 'arguments' => (object) [],
        ])->assertOk();
        $this->assertSame('1.000', $pantryRead->json('result.structuredContent.items.0.min_quantity'));
        $this->assertTrue($pantryRead->json('result.structuredContent.items.0.is_low_stock'));

        app(ModuleManagementService::class)->setEnabled($admin, 'vehicles', false);
        $afterDisable = $this->mcp($secret, 'tools/list')->assertOk()->json('result.tools');
        $this->assertNotContains('preview_create_vehicle', array_column($afterDisable, 'name'));
    }

    public function test_shopping_mcp_reads_and_approved_writes_include_live_item_categories(): void
    {
        $admin = $this->admin();
        $this->enableModule($admin, 'shopping');
        $this->grant($admin, 'shopping', ['view' => true, 'create' => true, 'edit' => true]);
        $list = $this->actingAs($admin, 'web')->postJson('/api/shopping/lists', ['name' => 'Groceries'])
            ->assertCreated()->json('list.id');
        $secret = $this->createToken($admin, ['shopping:view', 'shopping:create', 'shopping:edit']);
        $this->completeMcpWrite($admin, $secret, 'preview_create_shopping_item', [
            'list_id' => $list, 'name' => 'Oats', 'category' => '  Dry   goods  ',
        ]);
        $item = $this->mcp($secret, 'tools/call', [
            'name' => 'show_visible_shopping_list', 'arguments' => ['list_id' => $list],
        ])->assertOk()->assertJsonPath('result.structuredContent.list.categories', ['Dry goods'])
            ->assertJsonPath('result.structuredContent.items.0.category', 'Dry goods')
            ->json('result.structuredContent.items.0');
        $this->completeMcpWrite($admin, $secret, 'preview_update_shopping_item', [
            'item_id' => $item['id'], 'expected_version' => $item['version'], 'category' => 'Breakfast',
        ]);
        $this->mcp($secret, 'tools/call', [
            'name' => 'list_visible_shopping_lists', 'arguments' => (object) [],
        ])->assertOk()->assertJsonPath('result.structuredContent.lists.0.items.0.category', 'Breakfast');
        $this->completeMcpWrite($admin, $secret, 'preview_update_shopping_item', [
            'item_id' => $item['id'], 'expected_version' => $item['version'] + 1, 'category' => null,
        ]);
        $this->mcp($secret, 'tools/call', [
            'name' => 'show_visible_shopping_list', 'arguments' => ['list_id' => $list],
        ])->assertOk()->assertJsonPath('result.structuredContent.items.0.category', null);
        $this->completeMcpWrite($admin, $secret, 'preview_update_shopping_item', [
            'item_id' => $item['id'], 'expected_version' => $item['version'] + 2, 'category' => 'Breakfast',
        ]);
        $this->actingAs($admin, 'web')->deleteJson('/api/shopping/items/'.$item['id'])->assertOk();
        $this->mcp($secret, 'tools/call', [
            'name' => 'show_visible_shopping_list', 'arguments' => ['list_id' => $list],
        ])->assertOk()->assertJsonPath('result.structuredContent.list.categories', [])
            ->assertJsonPath('result.structuredContent.list.open_item_count', 0)
            ->assertJsonCount(0, 'result.structuredContent.items');
        $this->mcp($secret, 'tools/call', [
            'name' => 'list_visible_shopping_history', 'arguments' => ['list_id' => $list],
        ])->assertOk()->assertJsonCount(1, 'result.structuredContent.events')
            ->assertJsonPath('result.structuredContent.events.0.type', 'list_created');
    }

    public function test_handshake_era_mcp_clients_can_initialize_and_use_shopping_reads(): void
    {
        $admin = $this->admin();
        $this->enableModule($admin, 'shopping');
        $this->grant($admin, 'shopping', ['view' => true, 'create' => true]);
        $list = $this->actingAs($admin, 'web')->postJson('/api/shopping/lists', ['name' => 'Handshake groceries'])
            ->assertCreated()->json('list.id');
        $secret = $this->createToken($admin, ['shopping:view']);

        $initialized = $this->mcpHandshake($secret, 'initialize', [
            'protocolVersion' => '2025-06-18',
            'capabilities' => (object) [],
            'clientInfo' => ['name' => 'Handshake client', 'version' => '1.0'],
        ])->assertOk()
            ->assertJsonPath('result.protocolVersion', '2025-06-18')
            ->assertJsonPath('result.serverInfo.name', 'Metricove');
        $this->assertFalse($initialized->headers->has('Mcp-Session-Id'));

        $this->mcpHandshake($secret, 'notifications/initialized')->assertStatus(202);
        $tools = $this->mcpHandshake($secret, 'tools/list')->assertOk()->json('result.tools');
        $byName = array_column($tools, null, 'name');
        $this->assertArrayHasKey('list_visible_shopping_lists', $byName);
        $this->assertTrue($byName['list_visible_shopping_lists']['annotations']['readOnlyHint']);
        $this->assertArrayNotHasKey('preview_create_shopping_item', $byName);

        $listResponse = $this->mcpHandshake($secret, 'tools/call', [
            'name' => 'list_visible_shopping_lists', 'arguments' => (object) [],
        ])->assertOk();
        $this->assertSame($list, $listResponse->json('result.structuredContent.lists.0.list.id'));
    }

    public function test_handshake_era_initialize_rejects_an_invalid_token(): void
    {
        $this->mcpHandshake('invalid-token', 'initialize')->assertUnauthorized();
    }

    public function test_mcp_read_tools_respect_resource_privacy_and_token_scope(): void
    {
        $admin = $this->admin();
        $owner = User::factory()->create(['is_admin' => false, 'is_active' => true]);
        $this->enableModule($admin, 'utilities');
        $this->grant($admin, 'utilities', ['view' => true]);
        $this->grant($owner, 'utilities', ['view' => true]);

        UtilityMeter::query()->create([
            'owner_user_id' => $admin->id,
            'created_by_user_id' => $admin->id,
            'name' => 'Private water meter',
            'meter_type' => 'water',
            'unit' => 'm³',
            'is_private' => true,
        ]);
        $sharedMeter = UtilityMeter::query()->create([
            'owner_user_id' => null,
            'created_by_user_id' => $admin->id,
            'name' => 'Shared gas meter',
            'meter_type' => 'gas',
            'unit' => 'm³',
            'is_private' => false,
        ]);
        UtilityReading::query()->create([
            'utility_meter_id' => $sharedMeter->id,
            'owner_user_id' => null,
            'created_by_user_id' => $admin->id,
            'is_private' => false,
            'reading_date' => '2026-10-20',
            'value' => '9.25',
            'note' => 'This note is private to the household UI.',
        ]);

        $secret = $this->createToken($owner, ['utilities:view']);
        $read = $this->mcp($secret, 'tools/call', [
            'name' => 'summarize_visible_utility_readings',
            'arguments' => (object) [],
        ])->assertOk();
        $content = json_encode($read->json('result.structuredContent') ?? $read->json('result.content'), JSON_THROW_ON_ERROR);

        $this->assertStringContainsString('Shared gas meter', $content);
        $this->assertStringNotContainsString('Private water meter', $content);
        $this->assertStringNotContainsString('This note is private', $content);

        $compactSecret = $this->actingAs($owner, 'web')->postJson('/api/profile/mcp/tokens', [
            'name' => 'Compact private check', 'scopes' => ['utilities:view'], 'expires_in_days' => 30, 'tool_profile' => 'compact',
        ])->assertCreated()->json('secret');
        $searchResult = $this->mcp($compactSecret, 'tools/call', ['name' => 'search', 'arguments' => ['query' => 'meter']])->assertOk();
        $searchContent = json_encode($searchResult->json('result.structuredContent'), JSON_THROW_ON_ERROR);
        $this->assertStringContainsString('Shared gas meter', $searchContent);
        $this->assertStringNotContainsString('Private water meter', $searchContent);
        $private = UtilityMeter::query()->where('name', 'Private water meter')->firstOrFail();
        $this->mcp($compactSecret, 'tools/call', ['name' => 'get', 'arguments' => ['type' => 'utilities', 'id' => $private->id]])
            ->assertOk()->assertJsonPath('result.isError', true);
        $this->mcp($compactSecret, 'tools/call', ['name' => 'get', 'arguments' => ['type' => 'utilities', 'id' => $sharedMeter->id]])
            ->assertOk()->assertJsonPath('result.isError', false);
        $this->mcp($compactSecret, 'tools/call', ['name' => 'get', 'arguments' => ['type' => 'recipes', 'id' => 1]])
            ->assertOk()->assertJsonPath('result.isError', true);
    }

    public function test_activity_attributes_module_and_type_from_the_tool_registry(): void
    {
        $admin = $this->admin();
        $this->enableModule($admin, 'notes');
        $this->grant($admin, 'notes', ['view' => true, 'create' => true, 'edit' => true]);
        $secret = $this->createToken($admin, ['notes:view', 'notes:create', 'notes:edit']);

        $this->mcp($secret, 'tools/call', ['name' => 'list_visible_notes', 'arguments' => (object) []])->assertOk();
        $this->mcp($secret, 'tools/call', ['name' => 'preview_create_note', 'arguments' => ['title' => 'Activity probe', 'body' => 'activity-body-sentinel']])->assertOk();

        $this->assertDatabaseHas('mcp_activity_logs', ['tool_name' => 'list_visible_notes', 'module' => 'notes', 'type' => 'read', 'result' => 'success']);
        $this->assertDatabaseHas('mcp_activity_logs', ['tool_name' => 'preview_create_note', 'module' => 'notes', 'type' => 'write', 'result' => 'success']);
        $this->assertDatabaseMissing('mcp_activity_logs', ['module' => 'list']);
        $this->assertDatabaseMissing('mcp_activity_logs', ['module' => 'preview']);
    }

    public function test_activity_records_a_tool_the_token_may_not_use_without_storing_arguments(): void
    {
        $admin = $this->admin();
        $this->enableModule($admin, 'notes');
        $this->grant($admin, 'notes', ['view' => true, 'create' => true, 'edit' => true]);
        $secret = $this->createToken($admin, ['notes:view']);

        $this->mcp($secret, 'tools/call', ['name' => 'preview_create_note', 'arguments' => ['title' => 'denied-title-sentinel', 'body' => 'x']]);

        $row = DB::table('mcp_activity_logs')->where('tool_name', 'preview_create_note')->first();
        $this->assertNotNull($row);
        $this->assertSame('denied', $row->result);
        $this->assertStringNotContainsString('denied-title-sentinel', json_encode($row, JSON_THROW_ON_ERROR));
    }

    public function test_activity_list_paginates_combines_filters_and_ignores_foreign_tokens(): void
    {
        $owner = $this->admin();
        $other = User::factory()->create(['is_admin' => true, 'is_active' => true]);
        $token = McpAccessToken::query()->create(['user_id' => $owner->id, 'name' => 'Agent', 'token_hash' => hash('sha256', 'a'), 'scopes' => []]);
        $foreign = McpAccessToken::query()->create(['user_id' => $other->id, 'name' => 'Other', 'token_hash' => hash('sha256', 'b'), 'scopes' => []]);
        foreach (range(1, 30) as $i) {
            McpActivityLog::query()->create(['mcp_access_token_id' => $token->id, 'user_id' => $owner->id, 'tool_name' => 'list_visible_notes', 'module' => 'notes', 'type' => 'read', 'result' => 'success', 'created_at' => now()->subMinutes($i)]);
        }
        McpActivityLog::query()->create(['mcp_access_token_id' => $token->id, 'user_id' => $owner->id, 'tool_name' => 'preview_create_note', 'module' => 'notes', 'type' => 'write', 'result' => 'success']);
        McpActivityLog::query()->create(['mcp_access_token_id' => $foreign->id, 'user_id' => $other->id, 'tool_name' => 'list_visible_notes', 'module' => 'notes', 'type' => 'read', 'result' => 'success']);

        $this->actingAs($owner, 'web');
        $this->getJson('/api/profile/mcp/activity')->assertOk()->assertJsonPath('total', 31)->assertJsonCount(25, 'data');
        $this->getJson('/api/profile/mcp/activity?page=2')->assertOk()->assertJsonCount(6, 'data');
        $this->getJson('/api/profile/mcp/activity?module=notes&type=write')->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.tool_name', 'preview_create_note');
        $this->getJson('/api/profile/mcp/activity?token='.$foreign->id)->assertOk()->assertJsonPath('total', 0);
        $this->getJson('/api/profile/mcp/activity?type=bogus')->assertUnprocessable();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/profile/mcp/activity')->assertUnauthorized();
    }

    private function admin(): User
    {
        HouseholdSettings::query()->whereKey(1)->update(['setup_completed_at' => now()]);

        return User::factory()->create(['is_admin' => true, 'is_active' => true]);
    }

    private function enableModule(User $admin, string $module): void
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

    /** @param list<string> $scopes */
    private function createToken(User $user, array $scopes): string
    {
        return $this->actingAs($user, 'web')->postJson('/api/profile/mcp/tokens', [
            'name' => 'MCP test client',
            'scopes' => $scopes,
            'expires_in_days' => 30,
        ])->assertCreated()->json('secret');
    }

    /** @param array<string, mixed> $arguments */
    private function completeMcpWrite(User $admin, string $secret, string $tool, array $arguments): void
    {
        $response = $this->mcp($secret, 'tools/call', ['name' => $tool, 'arguments' => $arguments])->assertOk();
        $preview = $response->json('result.structuredContent');
        if (! is_array($preview)) {
            $preview = json_decode($response->json('result.content.0.text'), true, flags: JSON_THROW_ON_ERROR);
        }
        $this->actingAs($admin, 'web')->postJson('/api/profile/mcp/actions/'.$preview['preview_id'].'/approve')->assertOk();
        $this->mcp($secret, 'tools/call', [
            'name' => 'complete_approved_mcp_change',
            'arguments' => ['preview_id' => $preview['preview_id'], 'idempotency_key' => (string) Str::uuid()],
        ])->assertOk();
    }

    /** @param array<string, mixed> $params */
    private function mcp(string $secret, string $method, array $params = []): TestResponse
    {
        $metadata = [
            'io.modelcontextprotocol/protocolVersion' => '2026-07-28',
            'io.modelcontextprotocol/clientCapabilities' => (object) [],
        ];
        $params['_meta'] = $metadata;

        $headers = [
            'Authorization' => 'Bearer '.$secret,
            'MCP-Protocol-Version' => '2026-07-28',
            'Mcp-Method' => $method,
        ];
        $principal = $params['name'] ?? ($method === 'resources/read' ? $params['uri'] ?? null : null);
        if (is_string($principal)) {
            $headers['Mcp-Name'] = $principal;
        }

        $response = $this->withHeaders($headers)->postJson('/api/mcp', [
            'jsonrpc' => '2.0',
            'id' => (string) Str::uuid(),
            'method' => $method,
            'params' => $params,
        ]);

        return $response;
    }

    /** @param array<string, mixed> $params */
    private function mcpHandshake(string $secret, string $method, array $params = []): TestResponse
    {
        $message = [
            'jsonrpc' => '2.0',
            'method' => $method,
            'params' => $params,
        ];
        if ($method !== 'notifications/initialized') {
            $message['id'] = (string) Str::uuid();
        }

        return $this->withHeaders([
            'Authorization' => 'Bearer '.$secret,
            'MCP-Protocol-Version' => '2025-06-18',
        ])->postJson('/api/mcp', $message);
    }

    /** @param list<array<string, mixed>> $messages */
    private function mcpBatch(string $secret, array $messages, string $protocolVersion): TestResponse
    {
        $headers = [
            'Authorization' => 'Bearer '.$secret,
            'MCP-Protocol-Version' => $protocolVersion,
        ];
        if ($protocolVersion === '2026-07-28') {
            $headers['Mcp-Method'] = 'tools/call';
        }

        return $this->withHeaders($headers)->postJson('/api/mcp', $messages);
    }
}
