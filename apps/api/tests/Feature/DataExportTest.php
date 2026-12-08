<?php

namespace Tests\Feature;

use App\Enums\ModuleCapability;
use App\Models\HouseholdAuditEvent;
use App\Models\ModuleUserPermission;
use App\Models\PersonalNote;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleOdometerReading;
use App\Services\Modules\ModuleAccessService;
use App\Services\Modules\ModuleManagementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DataExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_exports_only_visible_notes_and_audits_metadata_without_row_content(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'is_active' => true]);
        $owner = User::factory()->create(['is_admin' => false, 'is_active' => true]);
        $viewer = User::factory()->create(['is_admin' => false, 'is_active' => true]);
        app(ModuleManagementService::class)->setEnabled($admin, 'notes', true);
        PersonalNote::query()->create(['owner_user_id' => $owner->id, 'title' => 'Private title', 'body' => 'private-body', 'shared_with_household' => false, 'version' => 1]);
        $shared = PersonalNote::query()->create(['owner_user_id' => $owner->id, 'title' => '=SUM(1,2)', 'body' => "visible, with \"quotes\"\r\nnext", 'shared_with_household' => true, 'version' => 1]);
        foreach (['+SUM(1,2)', '-2+3', '-12.50', "-cmd|' /C calc'!A0", '=1+1', '@SUM(1,2)', "\t=1+1", "\r=1+1", "\n=1+1"] as $title) {
            PersonalNote::query()->create(['owner_user_id' => $owner->id, 'title' => $title, 'body' => 'formula test', 'shared_with_household' => true, 'version' => 1]);
        }
        PersonalNote::query()->create(['owner_user_id' => $admin->id, 'title' => 'Admin private title', 'body' => 'admin-private-body', 'shared_with_household' => false, 'version' => 1]);

        $this->actingAs($admin, 'web')->getJson('/api/exports')->assertOk()->assertJsonPath('datasets.0.id', 'notes');
        $csv = $this->actingAs($viewer, 'web')->get('/api/exports/notes?format=csv')->assertOk();
        $contents = $csv->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $contents);
        $this->assertStringContainsString("'=SUM(1,2)", $contents);
        $this->assertStringContainsString("'+SUM(1,2)", $contents);
        $this->assertStringContainsString("'-2+3", $contents);
        $this->assertStringContainsString('-12.50', $contents);
        $this->assertStringContainsString("'-cmd|' /C calc'!A0", $contents);
        $this->assertStringContainsString("'=1+1", $contents);
        $this->assertStringContainsString("'@SUM(1,2)", $contents);
        $this->assertStringContainsString("'\t=1+1", $contents);
        $this->assertStringContainsString("'\r=1+1", $contents);
        $this->assertStringContainsString("'\n=1+1", $contents);
        $this->assertStringContainsString("\"visible, with \"\"quotes\"\"\r\nnext\"", $contents);
        $this->assertStringNotContainsString('Private title', $contents);
        $this->assertStringNotContainsString('Admin private title', $contents);

        $json = $this->actingAs($viewer, 'web')->get('/api/exports/notes?format=json')->assertOk()->streamedContent();
        $payload = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('notes', $payload['dataset']);
        $this->assertCount(10, $payload['rows']);
        $this->assertSame($shared->id, $payload['rows'][0]['id']);
        $this->assertSame("visible, with \"quotes\"\r\nnext", $payload['rows'][0]['body']);
        $adminJson = $this->actingAs($admin, 'web')->get('/api/exports/notes?format=json')->assertOk()->streamedContent();
        $adminRows = json_decode($adminJson, true, flags: JSON_THROW_ON_ERROR)['rows'];
        $this->assertCount(11, $adminRows);
        $this->assertSame('=SUM(1,2)', $adminRows[0]['title']);
        $this->assertSame('Admin private title', $adminRows[10]['title']);
        $this->assertDatabaseHas('household_audit_events', [
            'actor_user_id' => $viewer->id,
            'subject_user_id' => $viewer->id,
            'action' => 'data.exported',
        ]);
        $audit = HouseholdAuditEvent::query()->where('actor_user_id', $viewer->id)->where('action', 'data.exported')->latest('id')->firstOrFail();
        $this->assertSame(['dataset' => 'notes', 'format' => 'json', 'row_count' => 10], $audit->details);
        $this->assertStringNotContainsString('visible, with', json_encode($audit->details, JSON_THROW_ON_ERROR));
    }

    public function test_export_audit_is_written_before_the_first_streamed_byte(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'is_active' => true]);
        app(ModuleManagementService::class)->setEnabled($admin, 'notes', true);
        PersonalNote::query()->create(['owner_user_id' => $admin->id, 'title' => 'Visible', 'body' => 'content', 'shared_with_household' => true, 'version' => 1]);

        $response = $this->actingAs($admin, 'web')->get('/api/exports/notes?format=json')->assertOk();
        $auditExistsAtFirstByte = false;
        ob_start(static function (string $chunk) use (&$auditExistsAtFirstByte, $admin): string {
            if ($chunk !== '') {
                $auditExistsAtFirstByte = HouseholdAuditEvent::query()->where('actor_user_id', $admin->id)->where('action', 'data.exported')->exists();
            }

            return $chunk;
        }, 1);
        $response->baseResponse->sendContent();
        $contents = ob_get_clean();

        $this->assertTrue($auditExistsAtFirstByte);
        $this->assertCount(1, json_decode($contents, true, flags: JSON_THROW_ON_ERROR)['rows']);
        $audit = HouseholdAuditEvent::query()->where('actor_user_id', $admin->id)->where('action', 'data.exported')->firstOrFail();
        $this->assertSame(['dataset' => 'notes', 'format' => 'json', 'row_count' => 1], $audit->details);
    }

    public function test_disabled_or_ungranted_module_is_not_listed_or_exportable_and_downloads_are_rate_limited(): void
    {
        Cache::flush();
        $admin = User::factory()->create(['is_admin' => true, 'is_active' => true]);
        $member = User::factory()->create(['is_admin' => false, 'is_active' => true]);
        app(ModuleManagementService::class)->setEnabled($admin, 'notes', true);
        ModuleUserPermission::query()->where('user_id', $member->id)->where('module_key', 'notes')->update(['can_view' => false]);

        $this->actingAs($member, 'web')->getJson('/api/exports')->assertOk()->assertJsonMissing(['id' => 'notes']);
        $this->actingAs($member, 'web')->getJson('/api/exports/notes?format=json')->assertForbidden();

        ModuleUserPermission::query()->where('user_id', $member->id)->where('module_key', 'notes')->update(['can_view' => true]);
        app(ModuleManagementService::class)->setEnabled($admin, 'notes', false);
        $this->actingAs($member, 'web')->getJson('/api/exports')->assertOk()->assertJsonMissing(['id' => 'notes']);
        $this->actingAs($member, 'web')->getJson('/api/exports/notes?format=json')->assertNotFound();
        app(ModuleManagementService::class)->setEnabled($admin, 'notes', true);

        Cache::flush();
        for ($request = 0; $request < 10; $request++) {
            $this->actingAs($member, 'web')->getJson('/api/exports/notes?format=json')->assertOk();
        }
        $this->actingAs($member, 'web')->getJson('/api/exports/notes?format=json')->assertTooManyRequests();
    }

    public function test_private_vehicle_readings_are_hidden_until_the_resource_is_shared(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'is_active' => true]);
        $owner = User::factory()->create(['is_admin' => false, 'is_active' => true]);
        $viewer = User::factory()->create(['is_admin' => false, 'is_active' => true]);
        app(ModuleManagementService::class)->setEnabled($admin, 'vehicles', true);
        $vehicle = Vehicle::query()->create([
            'owner_user_id' => $owner->id, 'created_by_user_id' => $owner->id, 'name' => 'Private car',
            'make' => 'Example', 'model' => 'One', 'model_year' => 2020, 'fuel_type' => 'petrol',
            'odometer_unit' => 'km', 'is_private' => true,
        ]);
        $reading = VehicleOdometerReading::query()->create([
            'vehicle_id' => $vehicle->id, 'owner_user_id' => $owner->id, 'created_by_user_id' => $owner->id,
            'is_private' => true, 'reading_date' => '2026-12-01', 'value' => '42000.000', 'note' => 'private-reading',
        ]);

        $hidden = $this->actingAs($viewer, 'web')->get('/api/exports/odometer_readings?format=json')->assertOk()->streamedContent();
        $this->assertSame([], json_decode($hidden, true, flags: JSON_THROW_ON_ERROR)['rows']);
        app(ModuleAccessService::class)->grantPrivateResourceAccess($owner, $reading, $viewer, ModuleCapability::View);
        $stillHidden = $this->actingAs($viewer, 'web')->get('/api/exports/odometer_readings?format=json')->assertOk()->streamedContent();
        $this->assertSame([], json_decode($stillHidden, true, flags: JSON_THROW_ON_ERROR)['rows']);
        app(ModuleAccessService::class)->grantPrivateResourceAccess($owner, $vehicle, $viewer, ModuleCapability::View);
        $visible = $this->actingAs($viewer, 'web')->get('/api/exports/odometer_readings?format=json')->assertOk()->streamedContent();
        $this->assertStringContainsString('private-reading', $visible);
    }

    public function test_exports_reject_datasets_above_the_visible_row_limit(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'is_active' => true]);
        app(ModuleManagementService::class)->setEnabled($admin, 'notes', true);
        $now = now();
        for ($offset = 0; $offset < 50001; $offset += 500) {
            $rows = [];
            for ($id = $offset; $id < min($offset + 500, 50001); $id++) {
                $rows[] = [
                    'owner_user_id' => $admin->id, 'title' => 'Note '.$id, 'body' => 'Body',
                    'shared_with_household' => true, 'version' => 1, 'created_at' => $now, 'updated_at' => $now,
                ];
            }
            DB::table('notes')->insert($rows);
        }

        $this->actingAs($admin, 'web')->getJson('/api/exports/notes?format=json')
            ->assertStatus(422)->assertJsonPath('message', 'This export exceeds the 50,000 row limit.');
    }
}
