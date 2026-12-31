<?php

namespace Tests\Feature;

use App\Docs\OpenApi\OpenApiContract;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Fails when the checked-in contract (docs/api/openapi.yaml) and the real routes drift apart. */
class OpenApiContractTest extends TestCase
{
    private function contract(): OpenApiContract
    {
        return new OpenApiContract;
    }

    /** @return list<string> */
    private function routeOperations(): array
    {
        $operations = [];
        foreach (Route::getRoutes()->getRoutes() as $route) {
            $uri = '/'.trim($route->uri(), '/');
            if (! str_starts_with($uri, '/api/') || $uri === '/api/mcp') {
                continue;
            }
            foreach ($route->methods() as $method) {
                if (in_array($method, ['HEAD', 'OPTIONS'], true)) {
                    continue;
                }
                $operations[] = $method.' '.OpenApiContract::canonicalPath($uri);
            }
        }
        sort($operations);

        return $operations;
    }

    public function test_committed_spec_lists_exactly_the_routed_api_operations(): void
    {
        $committed = $this->contract()->committed();

        $this->assertSame('3.1.0', $committed['openapi']);
        $this->assertSame($this->routeOperations(), $this->contract()->operations($committed),
            'docs/api/openapi.yaml is out of date. Run `php artisan api:openapi` in apps/api and commit the result.');
    }

    public function test_committed_spec_matches_freshly_generated_contract(): void
    {
        // Scribe renders views with output buffering, so regenerate only when no output exists yet.
        if (! Storage::disk('local')->exists('scribe/openapi.yaml')) {
            $this->artisan('scribe:generate')->assertExitCode(0);
        }

        $this->assertEquals(
            $this->contract()->generated(),
            $this->contract()->committed(),
            'docs/api/openapi.yaml differs from the generated contract. Run `php artisan api:openapi` in apps/api and commit the result.',
        );
    }

    public function test_every_operation_declares_security_tags_responses_and_the_error_envelope(): void
    {
        $spec = $this->contract()->committed();
        $this->assertArrayHasKey('Error', $spec['components']['schemas']);
        $this->assertArrayHasKey('ValidationError', $spec['components']['schemas']);

        foreach ($spec['paths'] as $path => $item) {
            foreach ($item as $method => $operation) {
                if (! is_array($operation) || ! isset($operation['operationId'])) {
                    continue;
                }
                $label = strtoupper($method).' '.$path;
                $this->assertArrayHasKey('security', $operation, $label);
                $this->assertNotEmpty($operation['tags'] ?? [], $label);
                $this->assertNotEmpty($operation['summary'] ?? '', $label);
                $this->assertNotEmpty(array_filter(array_keys($operation['responses']),
                    fn (int|string $code): bool => preg_match('/^2[0-9]{2}$/', (string) $code) === 1), $label);
                if ($operation['security'] !== []) {
                    $this->assertArrayHasKey('401', $operation['responses'], $label);
                }
                if (in_array($method, ['post', 'put', 'patch', 'delete'], true)) {
                    $this->assertArrayHasKey('422', $operation['responses'], $label);
                }
            }
        }
    }

    public function test_module_gated_routes_declare_their_module_in_the_spec(): void
    {
        $spec = $this->contract()->committed();

        $this->assertSame(['key' => 'analytics', 'capability' => 'view'], $spec['paths']['/api/analytics/dashboard']['get']['x-metricove-module']);
        $this->assertTrue($spec['paths']['/api/admin/members']['get']['x-metricove-admin-only']);
        $this->assertArrayNotHasKey('/api/mcp', $spec['paths']);
    }

    public function test_today_dashboard_contract_documents_its_visible_list_filter_and_response_shape(): void
    {
        $operation = $this->contract()->committed()['paths']['/api/dashboard/today']['get'];

        $this->assertSame('shopping_list_id', $operation['parameters'][0]['name']);
        $this->assertSame('query', $operation['parameters'][0]['in']);
        $this->assertSame('object', $operation['responses']['200']['content']['application/json']['schema']['type']);
        $this->assertSame(
            ['date', 'first_run', 'onboarding_modules', 'cards'],
            $operation['responses']['200']['content']['application/json']['schema']['required'],
        );
        $this->assertArrayHasKey('422', $operation['responses']);
    }

    public function test_meter_dashboard_and_tracker_lists_document_additive_latest_values(): void
    {
        $spec = $this->contract()->committed();
        $schemas = $spec['components']['schemas'];
        $meterIndex = $spec['paths']['/api/utilities/meters']['get']['responses']['200']['content']['application/json']['schema'];
        $trackerIndex = $spec['paths']['/api/tracking/trackers']['get']['responses']['200']['content']['application/json']['schema'];
        $today = $spec['paths']['/api/dashboard/today']['get']['responses']['200']['content']['application/json']['schema'];

        $this->assertSame('#/components/schemas/UtilityMeterIndexItem', $meterIndex['properties']['meters']['items']['$ref']);
        $this->assertSame(['value', 'date'], $schemas['UtilityLatestReading']['required']);
        $this->assertSame(12, $schemas['UtilityMeterIndexItem']['properties']['trend']['maxItems']);
        $this->assertSame('#/components/schemas/UtilityTrendInterval', $schemas['UtilityDashboardReading']['properties']['trend']['items']['$ref']);
        $this->assertSame('#/components/schemas/TrackerDefinitionIndexItem', $trackerIndex['properties']['trackers']['items']['$ref']);
        $this->assertSame('#/components/schemas/TrackerLatestEntry', $schemas['TrackerDefinitionIndexItem']['properties']['latest_entry']['oneOf'][0]['$ref']);
    }

    public function test_meter_detail_contract_includes_monthly_consumption_and_forecast(): void
    {
        $spec = $this->contract()->committed();
        $detail = $spec['paths']['/api/utilities/meters/{id}']['get']['responses']['200']['content']['application/json']['schema'];

        $this->assertSame(['meter', 'readings', 'monthly'], $detail['required']);
        $this->assertSame('#/components/schemas/UtilityMonthlyConsumption', $detail['properties']['monthly']['$ref']);
        $this->assertSame(['months', 'average_daily', 'average_monthly'], $spec['components']['schemas']['UtilityMonthlyConsumption']['required']);
        $this->assertSame(['month', 'consumption', 'projected', 'measured_days', 'days_in_month'], $spec['components']['schemas']['UtilityMonthlyConsumptionMonth']['required']);
    }

    public function test_household_search_contract_limits_query_and_returns_only_record_references(): void
    {
        $operation = $this->contract()->committed()['paths']['/api/search']['get'];

        $this->assertSame(2, $operation['parameters'][0]['schema']['minLength']);
        $this->assertSame(100, $operation['parameters'][0]['schema']['maxLength']);
        $this->assertSame(['type', 'title', 'url'], $operation['responses']['200']['content']['application/json']['schema']['properties']['results']['items']['required']);
        $this->assertArrayHasKey('422', $operation['responses']);
    }
}
