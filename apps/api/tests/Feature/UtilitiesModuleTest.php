<?php

namespace Tests\Feature;

use App\Enums\ModuleCapability;
use App\Models\HouseholdSettings;
use App\Models\ModuleUserPermission;
use App\Models\User;
use App\Models\UtilityMeter;
use App\Models\UtilityReading;
use App\Services\Mcp\McpDomainReadWorkflowRegistry;
use App\Services\Modules\ModuleAccessService;
use App\Services\Modules\ModuleManagementService;
use App\Services\Utilities\UtilityTariffService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class UtilitiesModuleTest extends TestCase
{
    use RefreshDatabase;

    public function test_tariffs_are_versioned_private_to_the_meter_and_calculate_yearly_costs(): void
    {
        $admin = $this->admin();
        $this->grant($admin, ['view' => true, 'create' => true, 'edit' => true, 'manage' => true]);
        app(ModuleManagementService::class)->setEnabled($admin, 'utilities', true);
        $meterId = (int) $this->actingAs($admin, 'web')->postJson('/api/utilities/meters', [
            'name' => 'Tariff test', 'meter_type' => 'electricity', 'visibility' => 'private',
        ])->assertCreated()->json('meter.id');
        $this->read($admin, $meterId, '2026-01-01', '100');
        $this->read($admin, $meterId, '2026-06-30', '150');
        $this->read($admin, $meterId, '2026-07-01', '150');
        $this->read($admin, $meterId, '2026-12-31', '200');

        $tariff = $this->actingAs($admin, 'web')->postJson("/api/utilities/meters/{$meterId}/tariffs", [
            'valid_from' => '2026-01-01', 'unit_price' => '0.125000', 'base_fee_monthly' => '10.00', 'advance_payment_monthly' => '20.00',
        ])->assertCreated()->assertJsonPath('tariff.unit_price', '0.125000');
        $this->actingAs($admin, 'web')->postJson("/api/utilities/meters/{$meterId}/tariffs", [
            'valid_from' => '2026-07-01', 'unit_price' => '0.250000', 'base_fee_monthly' => '12.00', 'advance_payment_monthly' => '22.00',
        ])->assertCreated();
        $this->assertSame(1, $tariff->json('tariff.version'));

        $this->actingAs($admin, 'web')->getJson("/api/utilities/meters/{$meterId}/cost-summary?from=2026-01-01&to=2026-12-31")
            ->assertOk()->assertJsonPath('consumption', '100.000000')->assertJsonPath('cost', '150.75')
            ->assertJsonPath('advance_payment', '252.00')->assertJsonPath('advance_status', 'over');
        $this->actingAs($admin, 'web')->postJson("/api/utilities/meters/{$meterId}/tariffs", [
            'valid_from' => '2026-01-01', 'unit_price' => '1',
        ])->assertUnprocessable()->assertJsonValidationErrors('valid_from');
        $this->actingAs($admin, 'web')->postJson("/api/utilities/meters/{$meterId}/tariffs", [
            'valid_from' => '2101-01-01', 'unit_price' => '1',
        ])->assertUnprocessable()->assertJsonValidationErrors('valid_from');
        $this->actingAs($admin, 'web')->getJson("/api/utilities/meters/{$meterId}/cost-summary?from=2020-01-01&to=2025-01-02")
            ->assertUnprocessable()->assertJsonValidationErrors('to');
        $this->actingAs($admin, 'web')->getJson("/api/utilities/meters/{$meterId}/cost-summary?from=2026-02-01&to=2026-01-31")
            ->assertUnprocessable()->assertJsonValidationErrors('to');
        try {
            app(UtilityTariffService::class)->costSummary($admin, $meterId, '2020-01-01', '2025-01-02');
            $this->fail('The service must reject periods longer than five years.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('to', $exception->errors());
        }
        try {
            app(McpDomainReadWorkflowRegistry::class)->execute('show_utility_cost_summary', $admin, [
                'meter_id' => $meterId, 'from' => '2020-01-01', 'to' => '2025-01-02',
            ]);
            $this->fail('The MCP workflow must reject periods longer than five years.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('to', $exception->errors());
        }

        $this->assertDatabaseHas('utility_tariffs', ['utility_meter_id' => $meterId, 'version' => 1]);
        app(ModuleManagementService::class)->setEnabled($admin, 'utilities', false);
        $this->actingAs($admin, 'web')->getJson("/api/utilities/meters/{$meterId}/tariffs")->assertNotFound();
    }

    public function test_tariffs_follow_private_meter_access_and_optimistic_versioning(): void
    {
        $admin = $this->admin();
        $owner = User::factory()->create(['is_admin' => false, 'is_active' => true]);
        $viewer = User::factory()->create(['is_admin' => false, 'is_active' => true]);
        $this->grant($admin, ['view' => true]);
        $this->grant($owner, ['view' => true, 'create' => true, 'edit' => true]);
        $this->grant($viewer, ['view' => true, 'edit' => true]);
        app(ModuleManagementService::class)->setEnabled($admin, 'utilities', true);
        $meterId = (int) $this->actingAs($owner, 'web')->postJson('/api/utilities/meters', [
            'name' => 'Private tariff', 'meter_type' => 'gas', 'visibility' => 'private',
        ])->assertCreated()->json('meter.id');
        $tariffId = (int) $this->actingAs($owner, 'web')->postJson("/api/utilities/meters/{$meterId}/tariffs", [
            'valid_from' => '2026-01-01', 'unit_price' => '1.25',
        ])->assertCreated()->json('tariff.id');
        $this->actingAs($viewer, 'web')->getJson("/api/utilities/meters/{$meterId}/tariffs")->assertNotFound();
        app(ModuleAccessService::class)->grantPrivateResourceAccess($owner, UtilityMeter::query()->findOrFail($meterId), $viewer, ModuleCapability::View);
        $this->actingAs($viewer, 'web')->getJson("/api/utilities/meters/{$meterId}/tariffs")->assertOk();
        $this->actingAs($viewer, 'web')->patchJson("/api/utilities/meters/{$meterId}/tariffs/{$tariffId}", [
            'valid_from' => '2026-01-01', 'unit_price' => '1.50', 'version' => 1,
        ])->assertNotFound();
        $this->actingAs($owner, 'web')->patchJson("/api/utilities/meters/{$meterId}/tariffs/{$tariffId}", [
            'valid_from' => '2026-01-01', 'unit_price' => '1.50', 'version' => 1,
        ])->assertOk()->assertJsonPath('tariff.version', 2);
        $this->actingAs($owner, 'web')->patchJson("/api/utilities/meters/{$meterId}/tariffs/{$tariffId}", [
            'valid_from' => '2026-01-01', 'unit_price' => '1.75', 'version' => 1,
        ])->assertUnprocessable()->assertJsonValidationErrors('version');
    }

    public function test_hidden_readings_break_tariff_cost_intervals(): void
    {
        $admin = $this->admin();
        $owner = User::factory()->create(['is_admin' => false, 'is_active' => true]);
        $viewer = User::factory()->create(['is_admin' => false, 'is_active' => true]);
        $this->grant($admin, ['view' => true]);
        $this->grant($owner, ['view' => true, 'create' => true]);
        $this->grant($viewer, ['view' => true]);
        app(ModuleManagementService::class)->setEnabled($admin, 'utilities', true);
        $meterId = (int) $this->actingAs($owner, 'web')->postJson('/api/utilities/meters', [
            'name' => 'Private tariff source', 'meter_type' => 'electricity', 'visibility' => 'private',
        ])->assertCreated()->json('meter.id');
        $this->read($owner, $meterId, '2026-01-01', '100');
        $this->read($owner, $meterId, '2026-06-01', '150');
        $this->actingAs($owner, 'web')->postJson("/api/utilities/meters/{$meterId}/tariffs", [
            'valid_from' => '2026-01-01', 'unit_price' => '0.2',
        ])->assertCreated();
        app(ModuleAccessService::class)->grantPrivateResourceAccess($owner, UtilityMeter::query()->findOrFail($meterId), $viewer, ModuleCapability::View);

        $this->actingAs($viewer, 'web')->getJson("/api/utilities/meters/{$meterId}/cost-summary?from=2026-01-01&to=2026-12-31")
            ->assertOk()->assertJsonPath('consumption', null)->assertJsonPath('cost', null)
            ->assertJsonPath('unavailable_reason', 'insufficient_readings');
    }

    public function test_yearly_forecast_annualizes_consumption_cost_and_adds_twelve_monthly_fees(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-20 12:00:00'));
        $admin = $this->admin();
        $this->grant($admin, ['view' => true, 'create' => true, 'edit' => true, 'manage' => true]);
        app(ModuleManagementService::class)->setEnabled($admin, 'utilities', true);
        $meterId = (int) $this->actingAs($admin, 'web')->postJson('/api/utilities/meters', [
            'name' => 'Forecast meter', 'meter_type' => 'electricity', 'visibility' => 'private',
        ])->assertCreated()->json('meter.id');
        $this->read($admin, $meterId, '2026-11-01', '100');
        $this->read($admin, $meterId, '2026-11-11', '110');
        $this->actingAs($admin, 'web')->postJson("/api/utilities/meters/{$meterId}/tariffs", [
            'valid_from' => '2026-01-01', 'unit_price' => '1.00', 'base_fee_monthly' => '10.00',
        ])->assertCreated();

        $this->actingAs($admin, 'web')->getJson("/api/utilities/meters/{$meterId}/cost-summary")
            ->assertOk()->assertJsonPath('cost', '120.00')->assertJsonPath('base_fees', '110.00')
            ->assertJsonPath('forecast_yearly', '485.00')->assertJsonPath('forecast_unavailable_reason', null);
    }

    public function test_yearly_forecast_is_unavailable_when_the_last_counted_reading_is_stale(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-20 12:00:00'));
        $admin = $this->admin();
        $this->grant($admin, ['view' => true, 'create' => true, 'edit' => true, 'manage' => true]);
        app(ModuleManagementService::class)->setEnabled($admin, 'utilities', true);
        $meterId = (int) $this->actingAs($admin, 'web')->postJson('/api/utilities/meters', [
            'name' => 'Stale forecast meter', 'meter_type' => 'electricity', 'visibility' => 'private',
        ])->assertCreated()->json('meter.id');
        $this->read($admin, $meterId, '2026-08-01', '100');
        $this->read($admin, $meterId, '2026-09-01', '110');
        $this->actingAs($admin, 'web')->postJson("/api/utilities/meters/{$meterId}/tariffs", [
            'valid_from' => '2026-01-01', 'unit_price' => '1.00', 'base_fee_monthly' => '10.00',
        ])->assertCreated();

        $this->actingAs($admin, 'web')->getJson("/api/utilities/meters/{$meterId}/cost-summary")
            ->assertOk()->assertJsonPath('forecast_yearly', null)->assertJsonPath('forecast_unavailable_reason', 'stale_readings');
    }

    public function test_meter_readings_use_whole_numbers_and_usage_alerts_use_exact_differences(): void
    {
        $admin = $this->admin();
        app(ModuleManagementService::class)->setEnabled($admin, 'utilities', true);
        $this->grant($admin, ['view' => true, 'create' => false, 'edit' => true, 'manage' => true]);

        $created = $this->actingAs($admin, 'web')->postJson('/api/utilities/meters', [
            'name' => 'Main electricity',
            'meter_type' => 'electricity',
            'visibility' => 'household',
            'description' => 'Whole-house meter',
            'alert_threshold' => '25.000001',
        ])->assertCreated()
            ->assertJsonPath('meter.unit', 'kWh')
            ->assertJsonPath('meter.visibility', 'household');
        $meterId = (int) $created->json('meter.id');

        $this->actingAs($admin, 'web')->postJson("/api/utilities/meters/{$meterId}/readings", [
            'reading_date' => '2026-10-01', 'value' => '100',
        ])->assertForbidden();
        $this->grant($admin, ['view' => true, 'create' => true, 'edit' => true, 'manage' => true]);

        $this->actingAs($admin, 'web')->postJson("/api/utilities/meters/{$meterId}/readings", [
            'reading_date' => '2026-10-01', 'value' => '100',
        ])->assertCreated()
            ->assertJsonPath('reading.consumption_since_previous', null);

        $later = $this->actingAs($admin, 'web')->postJson("/api/utilities/meters/{$meterId}/readings", [
            'reading_date' => '2026-10-10', 'value' => '150',
        ])->assertCreated();
        $this->assertSame('50.000000', $later->json('reading.consumption_since_previous'));
        $this->assertTrue($later->json('reading.alert'));

        $middle = $this->actingAs($admin, 'web')->postJson("/api/utilities/meters/{$meterId}/readings", [
            'reading_date' => '2026-10-05', 'value' => '125',
        ])->assertCreated();
        $this->assertSame('25.000000', $middle->json('reading.consumption_since_previous'));
        $this->assertFalse($middle->json('reading.alert'));

        $history = $this->actingAs($admin, 'web')->getJson("/api/utilities/meters/{$meterId}")
            ->assertOk()
            ->assertJsonPath('meter.unit', 'kWh');
        $this->assertSame(['2026-10-01', '2026-10-05', '2026-10-10'], array_column($history->json('readings'), 'reading_date'));
        $this->assertSame('25.000000', $history->json('readings.2.consumption_since_previous'));
        $this->assertFalse($history->json('readings.2.alert'));

        $this->actingAs($admin, 'web')->postJson("/api/utilities/meters/{$meterId}/readings", [
            'reading_date' => '2026-10-05', 'value' => '124',
        ])->assertUnprocessable()->assertJsonValidationErrors('reading_date');
        $this->actingAs($admin, 'web')->postJson("/api/utilities/meters/{$meterId}/readings", [
            'reading_date' => '2026-10-11', 'value' => '-1',
        ])->assertUnprocessable()->assertJsonValidationErrors('value');
        $this->actingAs($admin, 'web')->postJson("/api/utilities/meters/{$meterId}/readings", [
            'reading_date' => '2026-10-11', 'value' => 0.1,
        ])->assertUnprocessable()->assertJsonValidationErrors('value');
        $this->actingAs($admin, 'web')->postJson('/api/utilities/meters', [
            'name' => 'Invalid meter', 'meter_type' => 'steam', 'visibility' => 'household',
        ])->assertUnprocessable()->assertJsonValidationErrors('meter_type');
    }

    public function test_meter_detail_spreads_interval_consumption_across_months_and_projects_forward(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-01-15 12:00:00'));
        $admin = $this->admin();
        $this->grant($admin, ['view' => true, 'create' => true, 'edit' => true, 'manage' => true]);
        app(ModuleManagementService::class)->setEnabled($admin, 'utilities', true);
        $meterId = (int) $this->actingAs($admin, 'web')->postJson('/api/utilities/meters', [
            'name' => 'Monthly meter', 'meter_type' => 'electricity', 'visibility' => 'private',
        ])->assertCreated()->json('meter.id');
        $this->read($admin, $meterId, '2026-08-01', '100');
        $this->read($admin, $meterId, '2026-12-31', '252');

        $monthly = $this->actingAs($admin, 'web')->getJson("/api/utilities/meters/{$meterId}")
            ->assertOk()->json('monthly');
        $measured = collect($monthly['months'])->whereNotNull('consumption')->keyBy('month');
        $this->assertSame('31.000000', $measured['2026-08']['consumption']);
        $this->assertSame('30.000000', $measured['2026-09']['consumption']);
        $this->assertSame('31.000000', $measured['2026-10']['consumption']);
        $this->assertSame('30.000000', $measured['2026-11']['consumption']);
        $this->assertSame('30.000000', $measured['2026-12']['consumption']);
        $this->assertSame('152.000000', number_format(collect($measured)->sum(fn (array $month): float => (float) $month['consumption']), 6, '.', ''));
        $this->assertSame(9, count($monthly['months']));
        $this->assertSame('1.000000', $monthly['average_daily']);
        $this->assertSame('30.416667', $monthly['average_monthly']);
        $this->assertSame('31.000000', $monthly['months'][4]['projected']);
        $this->assertSame('31.000000', $monthly['months'][5]['projected']);
        $this->assertSame('30.000000', $monthly['months'][8]['projected']);
    }

    public function test_meter_detail_month_first_readings_cover_exactly_the_previous_month(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-15 12:00:00'));
        $admin = $this->admin();
        $this->grant($admin, ['view' => true, 'create' => true, 'manage' => true]);
        app(ModuleManagementService::class)->setEnabled($admin, 'utilities', true);
        $meterId = (int) $this->actingAs($admin, 'web')->postJson('/api/utilities/meters', [
            'name' => 'Month boundary meter', 'meter_type' => 'water', 'visibility' => 'private',
        ])->assertCreated()->json('meter.id');
        $this->read($admin, $meterId, '2026-11-01', '10');
        $this->read($admin, $meterId, '2026-12-01', '40');

        $monthly = $this->actingAs($admin, 'web')->getJson("/api/utilities/meters/{$meterId}")->assertOk()->json('monthly');
        $this->assertSame('30.000000', $monthly['months'][0]['consumption']);
        $this->assertSame(30, $monthly['months'][0]['measured_days']);
        $this->assertSame('2026-11', $monthly['months'][0]['month']);
        $this->assertNull($monthly['months'][1]['consumption']);
    }

    public function test_hidden_readings_break_monthly_intervals_for_other_members(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-31 12:00:00'));
        $admin = $this->admin();
        $owner = User::factory()->create(['is_admin' => false, 'is_active' => true]);
        $viewer = User::factory()->create(['is_admin' => false, 'is_active' => true]);
        $this->grant($admin, ['view' => true]);
        $this->grant($owner, ['view' => true, 'create' => true]);
        $this->grant($viewer, ['view' => true]);
        app(ModuleManagementService::class)->setEnabled($admin, 'utilities', true);
        $meterId = (int) $this->actingAs($admin, 'web')->postJson('/api/utilities/meters', [
            'name' => 'Shared meter', 'meter_type' => 'electricity', 'visibility' => 'household',
        ])->assertCreated()->json('meter.id');
        $this->read($admin, $meterId, '2026-11-01', '100');
        UtilityReading::query()->create([
            'utility_meter_id' => $meterId, 'owner_user_id' => $owner->id, 'created_by_user_id' => $owner->id,
            'is_private' => true, 'reading_date' => '2026-11-15', 'value' => '150',
        ]);
        $this->read($admin, $meterId, '2026-12-01', '200');

        $response = $this->actingAs($viewer, 'web')->getJson("/api/utilities/meters/{$meterId}")->assertOk();
        $this->assertSame([], $response->json('monthly.months'));
        $this->assertStringNotContainsString('150.000000', $response->getContent());
    }

    public function test_single_and_stale_readings_have_no_monthly_forecast(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-31 12:00:00'));
        $admin = $this->admin();
        $this->grant($admin, ['view' => true, 'create' => true, 'manage' => true]);
        app(ModuleManagementService::class)->setEnabled($admin, 'utilities', true);
        $meterId = (int) $this->actingAs($admin, 'web')->postJson('/api/utilities/meters', [
            'name' => 'Stale meter', 'meter_type' => 'gas', 'visibility' => 'private',
        ])->assertCreated()->json('meter.id');
        $this->read($admin, $meterId, '2024-02-01', '10');
        $this->read($admin, $meterId, '2025-12-30', '20');

        $monthly = $this->actingAs($admin, 'web')->getJson("/api/utilities/meters/{$meterId}")->assertOk()->json('monthly');
        $this->assertSame([], $monthly['months']);
        $this->assertNull($monthly['average_daily']);
        $this->assertNull($monthly['average_monthly']);
        $singleMeterId = (int) $this->actingAs($admin, 'web')->postJson('/api/utilities/meters', [
            'name' => 'Single meter', 'meter_type' => 'gas', 'visibility' => 'private',
        ])->assertCreated()->json('meter.id');
        $this->read($admin, $singleMeterId, '2026-12-30', '2');
        $single = $this->actingAs($admin, 'web')->getJson("/api/utilities/meters/{$singleMeterId}")->assertOk()->json('monthly');
        $this->assertSame([], $single['months']);
        $this->assertNull($single['average_daily']);
        $this->assertNull($single['average_monthly']);
    }

    public function test_meter_detail_uses_the_cutoff_context_reading_for_monthly_totals(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-31 12:00:00'));
        $admin = $this->admin();
        $this->grant($admin, ['view' => true, 'create' => true, 'manage' => true]);
        app(ModuleManagementService::class)->setEnabled($admin, 'utilities', true);
        $meterId = (int) $this->actingAs($admin, 'web')->postJson('/api/utilities/meters', [
            'name' => 'Cutoff meter', 'meter_type' => 'water', 'visibility' => 'private',
        ])->assertCreated()->json('meter.id');
        $start = CarbonImmutable::today()->subDays(200);
        foreach (range(0, 200) as $offset) {
            UtilityReading::query()->create([
                'utility_meter_id' => $meterId,
                'owner_user_id' => $admin->id,
                'created_by_user_id' => $admin->id,
                'is_private' => true,
                'reading_date' => $start->addDays($offset)->format('Y-m-d'),
                'value' => (string) $offset,
            ]);
        }

        $response = $this->actingAs($admin, 'web')->getJson("/api/utilities/meters/{$meterId}")->assertOk();
        $this->assertCount(200, $response->json('readings'));
        $this->assertSame('1.000000', $response->json('readings.0.consumption_since_previous'));
        $measured = collect($response->json('monthly.months'))->sum(fn (array $month): float => (float) ($month['consumption'] ?? 0));
        $this->assertSame('200.000000', number_format($measured, 6, '.', ''));
    }

    public function test_meter_list_and_today_trends_follow_corrections_and_deleted_readings(): void
    {
        $admin = $this->admin();
        $this->grant($admin, ['view' => true, 'create' => true, 'edit' => true, 'manage' => true]);
        app(ModuleManagementService::class)->setEnabled($admin, 'utilities', true);
        $meterId = (int) $this->actingAs($admin, 'web')->postJson('/api/utilities/meters', [
            'name' => 'Trend meter', 'meter_type' => 'electricity', 'visibility' => 'private',
        ])->assertCreated()->json('meter.id');

        $this->read($admin, $meterId, '2026-10-01', '100');
        $middleId = (int) $this->read($admin, $meterId, '2026-10-10', '150')->json('reading.id');
        $this->read($admin, $meterId, '2026-10-20', '200');

        $this->assertSame([
            ['end_date' => '2026-10-10', 'consumption' => '50.000000'],
            ['end_date' => '2026-10-20', 'consumption' => '50.000000'],
        ], $this->actingAs($admin, 'web')->getJson('/api/utilities/meters')->assertOk()->json('meters.0.trend'));

        $this->actingAs($admin, 'web')->patchJson('/api/utilities/readings/'.$middleId, [
            'reading_date' => '2026-10-10', 'value' => '160', 'note' => null, 'reason' => 'Corrected reading',
        ])->assertOk();
        $this->assertSame([
            ['end_date' => '2026-10-10', 'consumption' => '60.000000'],
            ['end_date' => '2026-10-20', 'consumption' => '40.000000'],
        ], $this->actingAs($admin, 'web')->getJson('/api/dashboard/today')->assertOk()->json('cards.readings.utilities.0.trend'));

        $this->actingAs($admin, 'web')->deleteJson('/api/utilities/readings/'.$middleId)->assertOk();
        $meter = $this->actingAs($admin, 'web')->getJson('/api/utilities/meters')->assertOk()->json('meters.0');
        $this->assertSame(['value' => '200.000000', 'date' => '2026-10-20'], $meter['latest_reading']);
        $this->assertSame([['end_date' => '2026-10-20', 'consumption' => '100.000000']], $meter['trend']);
    }

    public function test_meter_list_and_today_trends_do_not_cross_a_private_reading(): void
    {
        $admin = $this->admin();
        $owner = User::factory()->create(['is_admin' => false, 'is_active' => true]);
        $viewer = User::factory()->create(['is_admin' => false, 'is_active' => true]);
        $this->grant($admin, ['view' => true]);
        $this->grant($owner, ['view' => true, 'create' => true, 'manage' => true]);
        $this->grant($viewer, ['view' => true]);
        app(ModuleManagementService::class)->setEnabled($admin, 'utilities', true);

        $meterId = (int) $this->actingAs($admin, 'web')->postJson('/api/utilities/meters', [
            'name' => 'Shared meter', 'meter_type' => 'water', 'visibility' => 'household',
        ])->assertCreated()->json('meter.id');
        $this->read($admin, $meterId, '2026-10-01', '100');
        UtilityReading::query()->create([
            'utility_meter_id' => $meterId,
            'owner_user_id' => $owner->id,
            'created_by_user_id' => $owner->id,
            'is_private' => true,
            'reading_date' => '2026-10-10',
            'value' => '150',
        ]);
        $this->read($admin, $meterId, '2026-10-20', '200');

        $meter = $this->actingAs($viewer, 'web')->getJson('/api/utilities/meters')->assertOk()->json('meters.0');
        $this->assertSame(['value' => '200.000000', 'date' => '2026-10-20'], $meter['latest_reading']);
        $this->assertSame([], $meter['trend']);

        $history = $this->actingAs($viewer, 'web')->getJson('/api/utilities/meters/'.$meterId)->assertOk();
        $this->assertCount(2, $history->json('readings'));
        $this->assertNull($history->json('readings.1.consumption_since_previous'));

        $dashboard = $this->actingAs($viewer, 'web')->getJson('/api/dashboard/today')->assertOk();
        $this->assertSame([], $dashboard->json('cards.readings.utilities.0.trend'));
        $this->assertStringNotContainsString('150.000000', $dashboard->getContent());
    }

    public function test_meter_list_reads_summaries_with_bounded_query_count(): void
    {
        $admin = $this->admin();
        $this->grant($admin, ['view' => true, 'create' => true, 'manage' => true]);
        app(ModuleManagementService::class)->setEnabled($admin, 'utilities', true);

        foreach (range(1, 6) as $meterNumber) {
            $meterId = (int) $this->actingAs($admin, 'web')->postJson('/api/utilities/meters', [
                'name' => "Meter {$meterNumber}", 'meter_type' => 'water', 'visibility' => 'private',
            ])->assertCreated()->json('meter.id');
            foreach (range(1, 14) as $readingNumber) {
                UtilityReading::query()->create([
                    'utility_meter_id' => $meterId,
                    'owner_user_id' => $admin->id,
                    'created_by_user_id' => $admin->id,
                    'is_private' => true,
                    'reading_date' => CarbonImmutable::parse('2026-10-01')->addDays($readingNumber)->format('Y-m-d'),
                    'value' => (string) ($meterNumber * 100 + $readingNumber * 10),
                ]);
            }
        }

        $queryCount = 0;
        DB::listen(static function (QueryExecuted $query) use (&$queryCount): void {
            if (str_starts_with(strtolower(ltrim($query->sql)), 'select')) {
                $queryCount++;
            }
        });

        $meters = $this->actingAs($admin, 'web')->getJson('/api/utilities/meters')->assertOk()->json('meters');

        $this->assertCount(6, $meters);
        $this->assertCount(12, $meters[0]['trend']);
        $this->assertSame('10.000000', $meters[0]['trend'][0]['consumption']);
        $this->assertLessThanOrEqual(20, $queryCount, 'Meter list queries must stay bounded as the number of meters grows.');
    }

    public function test_corrections_preserve_audit_history_and_validate_both_neighbors(): void
    {
        $admin = $this->admin();
        $this->grant($admin, ['view' => true, 'create' => true, 'edit' => true, 'manage' => true]);
        app(ModuleManagementService::class)->setEnabled($admin, 'utilities', true);
        $meterId = (int) $this->actingAs($admin, 'web')->postJson('/api/utilities/meters', [
            'name' => 'Water meter', 'meter_type' => 'water', 'visibility' => 'private',
        ])->assertCreated()->json('meter.id');

        $this->read($admin, $meterId, '2026-10-01', '100');
        $middle = $this->read($admin, $meterId, '2026-10-10', '150');
        $middleId = (int) $middle->json('reading.id');
        $this->read($admin, $meterId, '2026-10-20', '200');

        $this->actingAs($admin, 'web')->patchJson("/api/utilities/readings/{$middleId}", [
            'reading_date' => '2026-10-10', 'value' => '99', 'note' => null, 'reason' => 'Correct transcription error',
        ])->assertUnprocessable()->assertJsonValidationErrors('value');
        $this->actingAs($admin, 'web')->patchJson("/api/utilities/readings/{$middleId}", [
            'reading_date' => '2026-10-20', 'value' => '175', 'note' => null, 'reason' => 'Move to the duplicate date',
        ])->assertUnprocessable()->assertJsonValidationErrors('reading_date');
        $this->actingAs($admin, 'web')->patchJson("/api/utilities/readings/{$middleId}", [
            'reading_date' => '2026-10-15', 'value' => '201', 'note' => null, 'reason' => 'Above next meter value',
        ])->assertUnprocessable()->assertJsonValidationErrors('value');

        $corrected = $this->actingAs($admin, 'web')->patchJson("/api/utilities/readings/{$middleId}", [
            'reading_date' => '2026-10-15', 'value' => '175', 'note' => 'Photo confirmed', 'reason' => 'Corrected from the meter photo',
        ])->assertOk()
            ->assertJsonPath('reading.reading_date', '2026-10-15')
            ->assertJsonPath('reading.value', '175.000000');
        $this->assertSame(1, $corrected->json('reading.revision_count'));

        $revisions = $this->actingAs($admin, 'web')->getJson("/api/utilities/readings/{$middleId}/revisions")
            ->assertOk()
            ->assertJsonPath('revisions.0.old_value', '150.000000')
            ->assertJsonPath('revisions.0.new_value', '175.000000')
            ->assertJsonPath('revisions.0.reason', 'Corrected from the meter photo');

        $this->assertCount(1, $revisions->json('revisions'));
        $history = $this->actingAs($admin, 'web')->getJson("/api/utilities/meters/{$meterId}")->assertOk();
        $this->assertSame('75.000000', $history->json('readings.1.consumption_since_previous'));
        $this->assertSame('25.000000', $history->json('readings.2.consumption_since_previous'));
        $this->assertDatabaseCount('utility_reading_revisions', 1);
    }

    public function test_private_meter_and_readings_require_exact_module_and_resource_grants_even_from_admins(): void
    {
        $admin = $this->admin();
        $owner = User::factory()->create(['is_admin' => false, 'is_active' => true]);
        $viewer = User::factory()->create(['is_admin' => false, 'is_active' => true]);
        $this->grant($admin, ['view' => true]);
        $this->grant($owner, ['view' => true, 'create' => true, 'edit' => true, 'manage' => true]);
        $this->grant($viewer, ['view' => true, 'edit' => true]);
        app(ModuleManagementService::class)->setEnabled($admin, 'utilities', true);

        $meter = $this->actingAs($owner, 'web')->postJson('/api/utilities/meters', [
            'name' => 'Private water', 'meter_type' => 'water', 'visibility' => 'private',
        ])->assertCreated();
        $meterId = (int) $meter->json('meter.id');
        $readingId = (int) $this->read($owner, $meterId, '2026-10-01', '8')->json('reading.id');

        $this->actingAs($admin, 'web')->getJson("/api/utilities/meters/{$meterId}")->assertNotFound();
        $this->actingAs($viewer, 'web')->getJson("/api/utilities/meters/{$meterId}")->assertNotFound();
        $this->actingAs($viewer, 'web')->patchJson("/api/utilities/readings/{$readingId}", [
            'reading_date' => '2026-10-01', 'value' => '9', 'note' => null, 'reason' => 'Corrected meter entry',
        ])->assertNotFound();

        $access = app(ModuleAccessService::class);
        $access->grantPrivateResourceAccess($owner, UtilityMeter::query()->findOrFail($meterId), $viewer, ModuleCapability::View);
        $access->grantPrivateResourceAccess($owner, UtilityReading::query()->findOrFail($readingId), $viewer, ModuleCapability::View);
        $access->grantPrivateResourceAccess($owner, UtilityMeter::query()->findOrFail($meterId), $viewer, ModuleCapability::Edit);
        $access->grantPrivateResourceAccess($owner, UtilityReading::query()->findOrFail($readingId), $viewer, ModuleCapability::Edit);

        $this->actingAs($viewer, 'web')->getJson("/api/utilities/meters/{$meterId}")
            ->assertOk()->assertJsonPath('readings.0.value', '8.000000');
        $this->actingAs($viewer, 'web')->patchJson("/api/utilities/readings/{$readingId}", [
            'reading_date' => '2026-10-01', 'value' => '9', 'note' => null, 'reason' => 'Corrected meter entry',
        ])->assertOk();
        $this->actingAs($admin, 'web')->getJson("/api/utilities/meters/{$meterId}")->assertNotFound();

        $this->grant($viewer, ['view' => false, 'edit' => true]);
        $this->actingAs($viewer, 'web')->getJson("/api/utilities/meters/{$meterId}")->assertForbidden();
        $this->actingAs($viewer, 'web')->patchJson("/api/utilities/readings/{$readingId}", [
            'reading_date' => '2026-10-01', 'value' => '10', 'note' => null, 'reason' => 'Try without view',
        ])->assertOk();

        app(ModuleManagementService::class)->setEnabled($admin, 'utilities', false);
        $this->actingAs($owner, 'web')->getJson('/api/utilities/meters')->assertNotFound();
        $this->actingAs($owner, 'web')->postJson("/api/utilities/meters/{$meterId}/readings", [
            'reading_date' => '2026-10-02', 'value' => '11',
        ])->assertNotFound();
        app(ModuleManagementService::class)->setEnabled($admin, 'utilities', true);
        $this->actingAs($owner, 'web')->getJson("/api/utilities/meters/{$meterId}")->assertOk();
    }

    public function test_uploaded_meter_photos_are_stored_privately_and_authorized_per_reading(): void
    {
        Storage::fake('local');
        $admin = $this->admin();
        $owner = User::factory()->create(['is_admin' => false, 'is_active' => true]);
        $this->grant($admin, ['view' => true]);
        $this->grant($owner, ['view' => true, 'create' => true]);
        app(ModuleManagementService::class)->setEnabled($admin, 'utilities', true);
        $meterId = (int) $this->actingAs($owner, 'web')->postJson('/api/utilities/meters', [
            'name' => 'Photo meter', 'meter_type' => 'gas', 'visibility' => 'private',
        ])->assertCreated()->json('meter.id');

        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/vN8AAAAASUVORK5CYII=', true);
        $response = $this->actingAs($owner, 'web')->post("/api/utilities/meters/{$meterId}/readings", [
            'reading_date' => '2026-10-01',
            'value' => '15',
            'photo' => UploadedFile::fake()->createWithContent('meter.png', $png),
        ], ['Accept' => 'application/json']);
        $response->assertCreated();
        $readingId = (int) $response->json('reading.id');
        $photoPath = UtilityReading::query()->findOrFail($readingId)->photo_path;
        $this->assertNotNull($photoPath);
        Storage::disk('local')->assertExists($photoPath);

        $this->actingAs($admin, 'web')->get("/api/utilities/readings/{$readingId}/photo")->assertNotFound();
        $this->actingAs($owner, 'web')->get("/api/utilities/readings/{$readingId}/photo")
            ->assertOk()->assertHeader('Cache-Control', 'no-store, private');
    }

    private function read(User $member, int $meterId, string $date, string $value): TestResponse
    {
        return $this->actingAs($member, 'web')->postJson("/api/utilities/meters/{$meterId}/readings", [
            'reading_date' => $date,
            'value' => $value,
        ])->assertCreated();
    }

    private function admin(): User
    {
        HouseholdSettings::query()->whereKey(1)->update(['setup_completed_at' => now()]);

        return User::factory()->create([
            'name' => 'Utilities Admin',
            'email' => 'utilities-admin@example.test',
            'is_admin' => true,
            'is_active' => true,
        ]);
    }

    /** @param array{view?: bool, create?: bool, edit?: bool, manage?: bool} $capabilities */
    private function grant(User $member, array $capabilities): void
    {
        ModuleUserPermission::query()->updateOrCreate(
            ['user_id' => $member->id, 'module_key' => 'utilities'],
            [
                'can_view' => $capabilities['view'] ?? false,
                'can_create' => $capabilities['create'] ?? false,
                'can_edit' => $capabilities['edit'] ?? false,
                'can_manage' => $capabilities['manage'] ?? false,
            ],
        );
    }
}
