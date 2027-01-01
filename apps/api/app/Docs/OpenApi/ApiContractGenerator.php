<?php

namespace App\Docs\OpenApi;

use App\Services\Dashboard\TodayLayoutService;
use Illuminate\Routing\Route;
use Illuminate\Support\Str;
use Knuckles\Camel\Output\OutputEndpointData;
use Knuckles\Scribe\Writing\OpenApiSpecGenerators\OpenApiGenerator;

/**
 * Turns Scribe's raw extraction into the Metricove HTTP API contract: module tags, summaries,
 * the uniform error envelope, and machine-readable module gating taken from route middleware.
 */
class ApiContractGenerator extends OpenApiGenerator
{
    private const TAGS = [
        'admin' => 'Administration',
        'ai' => 'AI assistant',
        'analytics' => 'Analytics',
        'automations' => 'Household automations',
        'auth' => 'Authentication',
        'health' => 'Health',
        'invitations' => 'Setup and invitations',
        'meal-planning' => 'Meal planning',
        'modules' => 'Modules',
        'notes' => 'Notes',
        'pantry' => 'Pantry',
        'profile' => 'Profile and MCP access',
        'receipts' => 'Receipts',
        'recipes' => 'Recipes',
        'reminders' => 'Reminders',
        'search' => 'Search',
        'setup' => 'Setup and invitations',
        'shopping' => 'Shopping',
        'tasks' => 'Tasks',
        'tracking' => 'Tracking',
        'utilities' => 'Utilities',
        'vehicles' => 'Vehicles',
    ];

    private const VERBS = ['GET' => 'Get', 'POST' => 'Create', 'PUT' => 'Replace', 'PATCH' => 'Update', 'DELETE' => 'Delete'];

    public function root(array $root, array $groupedEndpoints): array
    {
        $root['info']['title'] = 'Metricove HTTP API';
        $root['info']['description'] = 'First-party REST API of a Metricove installation. Authentication uses the browser session cookie; state-changing requests also need the X-XSRF-TOKEN header. '
            .'Errors use a JSON envelope: `{"message": string}` and, for validation failures (422), `{"message": string, "errors": {field: [string]}}`. '
            .'Optional modules answer 404 when disabled and 403 without the member capability. AI agents use the MCP endpoint instead (see docs/mcp).';
        $root['tags'] = collect(array_unique(array_values(self::TAGS)))->sort()->values()
            ->map(fn (string $name): array => ['name' => $name])->all();
        $error = ['type' => 'object', 'required' => ['message'], 'properties' => ['message' => ['type' => 'string']]];
        $root['components']['schemas'] = [
            'IngredientCatalogEntry' => [
                'type' => 'object',
                'required' => ['id', 'name', 'category', 'usage_counts'],
                'properties' => [
                    'id' => ['type' => 'integer'],
                    'name' => ['type' => 'string'],
                    'category' => ['type' => ['string', 'null']],
                    'usage_counts' => [
                        'type' => 'object',
                        'required' => ['recipes', 'shopping', 'pantry'],
                        'properties' => [
                            'recipes' => ['type' => ['integer', 'null'], 'description' => 'Distinct visible recipes using this ingredient; null when Recipes usage cannot be viewed.'],
                            'shopping' => ['type' => ['integer', 'null'], 'description' => 'Visible shopping items using this ingredient; null when Shopping usage cannot be viewed.'],
                            'pantry' => ['type' => ['integer', 'null'], 'description' => 'Visible pantry items using this ingredient; null when Pantry usage cannot be viewed.'],
                        ],
                    ],
                ],
            ],
            'ShoppingList' => [
                'type' => 'object',
                'required' => ['id', 'categories', 'item_count', 'open_item_count'],
                'properties' => [
                    'id' => ['type' => 'integer'],
                    'categories' => [
                        'type' => 'array',
                        'uniqueItems' => true,
                        'items' => ['type' => 'string', 'maxLength' => 40],
                        'description' => 'Category suggestions from the current items on this list.',
                    ],
                    'item_count' => ['type' => 'integer'],
                    'open_item_count' => ['type' => 'integer'],
                ],
            ],
            'ShoppingItem' => [
                'type' => 'object',
                'required' => ['id', 'name', 'category', 'version'],
                'properties' => [
                    'id' => ['type' => 'integer'],
                    'name' => ['type' => 'string'],
                    'category' => ['type' => ['string', 'null'], 'maxLength' => 40],
                    'version' => ['type' => 'integer'],
                ],
            ],
            'TodayLayout' => [
                'type' => 'object',
                'required' => ['layout'],
                'properties' => [
                    'layout' => [
                        'type' => 'array',
                        'maxItems' => count(TodayLayoutService::KEYS),
                        'description' => 'Widget order as displayed on Today. Each key may occur only once.',
                        'items' => [
                            'type' => 'object',
                            'additionalProperties' => false,
                            'required' => ['key', 'hidden', 'size'],
                            'properties' => [
                                'key' => ['type' => 'string', 'enum' => TodayLayoutService::KEYS],
                                'hidden' => ['type' => 'boolean'],
                                'size' => ['type' => 'string', 'enum' => TodayLayoutService::SIZES],
                            ],
                        ],
                    ],
                ],
            ],
            'UtilityTrendInterval' => [
                'type' => 'object',
                'required' => ['end_date', 'consumption'],
                'properties' => [
                    'end_date' => ['type' => 'string', 'format' => 'date'],
                    'consumption' => ['type' => 'string', 'description' => 'Exact decimal consumption in the meter unit.'],
                ],
            ],
            'UtilityMonthlyConsumptionMonth' => [
                'type' => 'object',
                'required' => ['month', 'consumption', 'projected', 'measured_days', 'days_in_month'],
                'properties' => [
                    'month' => ['type' => 'string', 'pattern' => '^\\d{4}-\\d{2}$'],
                    'consumption' => ['type' => ['string', 'null'], 'description' => 'Measured consumption, with six decimal places.'],
                    'projected' => ['type' => ['string', 'null'], 'description' => 'Measured consumption plus forecast use for unmeasured days on or after the latest visible reading.'],
                    'measured_days' => ['type' => 'integer'],
                    'days_in_month' => ['type' => 'integer'],
                ],
            ],
            'UtilityMonthlyConsumption' => [
                'type' => 'object',
                'required' => ['months', 'average_daily', 'average_monthly'],
                'properties' => [
                    'months' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/UtilityMonthlyConsumptionMonth']],
                    'average_daily' => ['type' => ['string', 'null'], 'description' => 'Measured use per measured day in the trailing 365-day window.'],
                    'average_monthly' => ['type' => ['string', 'null'], 'description' => 'Average daily use multiplied by 365 and divided by 12.'],
                ],
            ],
            'UtilityLatestReading' => [
                'type' => 'object',
                'required' => ['value', 'date'],
                'properties' => [
                    'value' => ['type' => 'string', 'description' => 'Exact decimal in the meter unit.'],
                    'date' => ['type' => 'string', 'format' => 'date'],
                ],
            ],
            'UtilityMeterIndexItem' => [
                'type' => 'object',
                'required' => ['id', 'name', 'meter_type', 'meter_label', 'unit', 'description', 'visibility', 'alert_threshold', 'created_at', 'updated_at', 'latest_reading', 'trend'],
                'properties' => [
                    'id' => ['type' => 'integer'],
                    'name' => ['type' => 'string'],
                    'meter_type' => ['type' => 'string'],
                    'meter_label' => ['type' => 'string'],
                    'unit' => ['type' => 'string'],
                    'description' => ['type' => ['string', 'null']],
                    'visibility' => ['type' => 'string', 'enum' => ['private', 'household']],
                    'alert_threshold' => ['type' => ['string', 'null']],
                    'created_at' => ['type' => ['string', 'null'], 'format' => 'date-time'],
                    'updated_at' => ['type' => ['string', 'null'], 'format' => 'date-time'],
                    'latest_reading' => ['oneOf' => [
                        ['$ref' => '#/components/schemas/UtilityLatestReading'],
                        ['type' => 'null'],
                    ]],
                    'trend' => [
                        'type' => 'array',
                        'maxItems' => 12,
                        'description' => 'Latest visible adjacent-reading consumption intervals, in chronological order.',
                        'items' => ['$ref' => '#/components/schemas/UtilityTrendInterval'],
                    ],
                ],
            ],
            'UtilityDashboardReading' => [
                'type' => 'object',
                'required' => ['id', 'meter_id', 'meter_name', 'reading_date', 'value', 'unit', 'trend'],
                'properties' => [
                    'id' => ['type' => 'integer'],
                    'meter_id' => ['type' => 'integer'],
                    'meter_name' => ['type' => 'string'],
                    'reading_date' => ['type' => 'string', 'format' => 'date'],
                    'value' => ['type' => 'string'],
                    'unit' => ['type' => 'string'],
                    'trend' => [
                        'type' => 'array',
                        'maxItems' => 12,
                        'items' => ['$ref' => '#/components/schemas/UtilityTrendInterval'],
                    ],
                ],
            ],
            'VehicleLatestOdometer' => [
                'type' => 'object',
                'required' => ['value', 'date'],
                'properties' => [
                    'value' => ['type' => 'string', 'description' => 'Exact decimal in the odometer unit of the vehicle.'],
                    'date' => ['type' => 'string', 'format' => 'date'],
                ],
            ],
            'VehicleIndexItem' => [
                'type' => 'object',
                'required' => ['id', 'name', 'make', 'model', 'model_year', 'fuel_type', 'odometer_unit', 'description', 'visibility', 'created_at', 'updated_at', 'latest_odometer', 'next_service_on'],
                'properties' => [
                    'id' => ['type' => 'integer'],
                    'name' => ['type' => 'string'],
                    'make' => ['type' => 'string'],
                    'model' => ['type' => 'string'],
                    'model_year' => ['type' => ['integer', 'null']],
                    'fuel_type' => ['type' => 'string'],
                    'odometer_unit' => ['type' => 'string', 'enum' => ['km', 'mi']],
                    'description' => ['type' => ['string', 'null']],
                    'visibility' => ['type' => 'string', 'enum' => ['private', 'household']],
                    'created_at' => ['type' => ['string', 'null'], 'format' => 'date-time'],
                    'updated_at' => ['type' => ['string', 'null'], 'format' => 'date-time'],
                    'latest_odometer' => ['oneOf' => [
                        ['$ref' => '#/components/schemas/VehicleLatestOdometer'],
                        ['type' => 'null'],
                    ], 'description' => 'Newest visible mileage from odometer readings, service records and fuel or charging costs.'],
                    'next_service_on' => ['type' => ['string', 'null'], 'format' => 'date', 'description' => 'Earliest visible service due date from today onwards.'],
                ],
            ],
            'VehicleDashboardReading' => [
                'type' => 'object',
                'required' => ['id', 'vehicle_id', 'vehicle_name', 'reading_date', 'value', 'unit', 'source'],
                'properties' => [
                    'id' => ['type' => 'integer'],
                    'vehicle_id' => ['type' => 'integer'],
                    'vehicle_name' => ['type' => 'string'],
                    'reading_date' => ['type' => 'string', 'format' => 'date'],
                    'value' => ['type' => 'string'],
                    'unit' => ['type' => 'string'],
                    'source' => ['type' => 'string'],
                ],
            ],
            'TrackerEntryValueSnapshot' => [
                'type' => 'object',
                'required' => ['key', 'label', 'type', 'unit', 'value'],
                'properties' => [
                    'key' => ['type' => 'string'],
                    'label' => ['type' => 'string'],
                    'type' => ['type' => 'string', 'enum' => ['number', 'text', 'date', 'boolean']],
                    'unit' => ['type' => ['string', 'null']],
                    'value' => ['oneOf' => [
                        ['type' => 'string', 'description' => 'Decimal, text or calendar-date value.'],
                        ['type' => 'boolean'],
                    ]],
                ],
            ],
            'TrackerLatestEntry' => [
                'type' => 'object',
                'required' => ['id', 'recorded_at', 'values'],
                'properties' => [
                    'id' => ['type' => 'integer'],
                    'recorded_at' => ['type' => 'string', 'format' => 'date-time'],
                    'values' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/TrackerEntryValueSnapshot']],
                ],
            ],
            'TrackerDefinitionIndexItem' => [
                'type' => 'object',
                'required' => ['id', 'name', 'description', 'visibility', 'schema_version', 'can_manage_schema', 'latest_entry', 'fields', 'created_at', 'updated_at'],
                'properties' => [
                    'id' => ['type' => 'integer'],
                    'name' => ['type' => 'string'],
                    'description' => ['type' => ['string', 'null']],
                    'visibility' => ['type' => 'string', 'enum' => ['private', 'household']],
                    'schema_version' => ['type' => 'integer'],
                    'can_manage_schema' => ['type' => 'boolean'],
                    'latest_entry' => ['oneOf' => [
                        ['$ref' => '#/components/schemas/TrackerLatestEntry'],
                        ['type' => 'null'],
                    ], 'description' => 'Latest entry visible to this member; private entries are omitted unless the member owns them or has an exact record view grant.'],
                    'fields' => [
                        'type' => 'array',
                        'items' => ['type' => 'object', 'required' => ['id', 'key', 'label', 'type', 'unit', 'required', 'minimum', 'maximum', 'active', 'created_version', 'retired_version', 'sort_order'], 'properties' => [
                            'id' => ['type' => 'integer'],
                            'key' => ['type' => 'string'],
                            'label' => ['type' => 'string'],
                            'type' => ['type' => 'string'],
                            'unit' => ['type' => ['string', 'null']],
                            'required' => ['type' => 'boolean'],
                            'minimum' => ['type' => ['string', 'null']],
                            'maximum' => ['type' => ['string', 'null']],
                            'active' => ['type' => 'boolean'],
                            'created_version' => ['type' => 'integer'],
                            'retired_version' => ['type' => ['integer', 'null']],
                            'sort_order' => ['type' => 'integer'],
                        ]],
                    ],
                    'created_at' => ['type' => ['string', 'null'], 'format' => 'date-time'],
                    'updated_at' => ['type' => ['string', 'null'], 'format' => 'date-time'],
                ],
            ],
            'Error' => $error,
            'ValidationError' => [
                'type' => 'object', 'required' => ['message', 'errors'],
                'properties' => [
                    'message' => ['type' => 'string'],
                    'errors' => ['type' => 'object', 'additionalProperties' => ['type' => 'array', 'items' => ['type' => 'string']]],
                ],
            ],
        ];
        $reference = fn (string $schema): array => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/'.$schema]]];
        $root['components']['responses'] = [
            'Unauthenticated' => ['description' => 'No valid session.', 'content' => $reference('Error')],
            'Forbidden' => ['description' => 'The member lacks the required capability, role or resource access.', 'content' => $reference('Error')],
            'NotFound' => ['description' => 'The resource does not exist, is not visible to the member, or its module is disabled.', 'content' => $reference('Error')],
            'Conflict' => ['description' => 'The record changed since it was read (optimistic version check).', 'content' => $reference('Error')],
            'ValidationError' => ['description' => 'The request failed validation.', 'content' => $reference('ValidationError')],
            'TooManyRequests' => ['description' => 'Rate limit exceeded.', 'content' => $reference('Error')],
        ];

        return $root;
    }

    public function pathItem(array $pathItem, array $groupedEndpoints, OutputEndpointData $endpoint): array
    {
        $method = strtoupper($endpoint->httpMethods[0] ?? 'GET');
        $route = $this->route($endpoint, $method);
        $middleware = $route?->gatherMiddleware() ?? [];
        $segments = array_values(array_filter(explode('/', trim($endpoint->uri, '/'))));
        $static = array_values(array_filter(array_slice($segments, 1), fn (string $part): bool => ! str_starts_with($part, '{')));

        $pathItem['tags'] = [self::TAGS[$segments[1] ?? ''] ?? 'Core'];
        $pathItem['summary'] = (self::VERBS[$method] ?? $method).' '.Str::of(implode(' ', $static))->replace(['-', '.'], ' ')->lower();
        $description = match ([$endpoint->uri, $method]) {
            ['api/notes', 'POST'] => 'Creates a private note by default. Optional shared_with_household=true makes the note household-visible and requires Notes manage capability.',
            ['api/receipts/confirm', 'POST'] => 'Confirms the reviewed invoice and creates a private receipt document by default. Optional shared_with_household=true shares only the receipt document and requires Receipts manage; linked finance and vehicle records retain their own visibility.',
            ['api/meal-planning/copy-previous-week', 'POST'] => 'Copies visible meals into empty slots for the requested week. visibility defaults to private. Household copies require the same authorization as creating a household slot and use only household slots and the actor’s own private slots as sources.',
            default => null,
        };
        if ($description !== null) {
            $pathItem['description'] = $description;
        }
        if ($endpoint->uri === 'api/search') {
            $pathItem['summary'] = 'Search visible household records';
        }
        $pathItem['parameters'] = array_values(array_filter(
            $pathItem['parameters'] ?? [],
            fn (array $parameter): bool => ! (($parameter['in'] ?? null) === 'header' && ($parameter['name'] ?? null) === 'Cookie'),
        ));

        $responses = ['200' => ['description' => 'Successful response.']];
        $authenticated = collect($middleware)->contains(fn (string $name): bool => str_starts_with($name, 'auth:'));
        if ($authenticated) {
            $responses['401'] = ['$ref' => '#/components/responses/Unauthenticated'];
        }
        $gated = collect($middleware)->contains(fn (string $name): bool => str_starts_with($name, 'module.') || $name === 'active-admin');
        if ($gated || $authenticated) {
            $responses['403'] = ['$ref' => '#/components/responses/Forbidden'];
        }
        if ($segments !== [] && (collect($endpoint->urlParameters)->isNotEmpty() || collect($middleware)->contains(fn (string $name): bool => str_starts_with($name, 'module.')))) {
            $responses['404'] = ['$ref' => '#/components/responses/NotFound'];
        }
        if (in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            $responses['409'] = ['$ref' => '#/components/responses/Conflict'];
            $responses['422'] = ['$ref' => '#/components/responses/ValidationError'];
        }
        if (collect($middleware)->contains(fn (string $name): bool => str_starts_with($name, 'throttle:'))) {
            $responses['429'] = ['$ref' => '#/components/responses/TooManyRequests'];
        }
        ksort($responses);
        $pathItem['responses'] = $responses;

        if ($endpoint->uri === 'api/profile/today-layout') {
            $content = ['application/json' => ['schema' => ['$ref' => '#/components/schemas/TodayLayout']]];
            $pathItem['description'] = match ($method) {
                'PUT' => 'Replaces the current member’s layout. Entries for disabled or inaccessible widgets are ignored.',
                'DELETE' => 'Resets the current member’s layout to its defaults and returns an empty list.',
                default => 'Returns the current member’s saved layout, excluding disabled or inaccessible widgets. An empty list uses the default layout.',
            };
            $pathItem['responses']['200']['content'] = $content;
            unset($pathItem['responses']['409']);

            if ($method === 'PUT') {
                $pathItem['requestBody'] = ['required' => true, 'content' => $content];
            }
        }

        if ($method === 'GET') {
            $description = match ($endpoint->uri) {
                'api/ingredients' => 'Returns the shared ingredient catalog with per-module counts of records visible to the current member. Usage filters match visible references only; a usage count is null when that module is disabled or the member cannot view it. Results are filtered and sorted before the requested page is applied.',
                'api/recipes', 'api/recipes/{recipe}', 'api/recipes/{id}' => 'For linked ingredients, name is read from the current catalog entry. Legacy rows without an ingredient_id keep their saved name.',
                'api/pantry' => 'For linked ingredients, name is read from the current catalog entry. Legacy items without an ingredient_id keep their saved name.',
                'api/shopping/lists/{list}', 'api/shopping/lists/{id}' => 'For linked ingredients in list items, name is read from the current catalog entry. Legacy items without an ingredient_id keep their saved name.',
                'api/dashboard/today' => 'Returns cards only for enabled modules and records the member may view. An explicit shopping_list_id selects that visible list; without one, an empty default list falls back to the first visible list with open items.',
                'api/receipts' => 'For a linked finance expense, the receipt owner receives a receipt-scoped summary with amount, currency, date and category. Shared receipt viewers receive no linked_expense details; sharing never grants access to a private financial transaction or category.',
                default => null,
            };
            if ($description !== null) {
                $pathItem['description'] = $description;
            }
            if ($endpoint->uri === 'api/ingredients') {
                $pathItem['responses']['200']['content'] = [
                    'application/json' => [
                        'schema' => [
                            'type' => 'object',
                            'required' => ['ingredients', 'pagination'],
                            'properties' => [
                                'ingredients' => [
                                    'type' => 'array',
                                    'items' => ['$ref' => '#/components/schemas/IngredientCatalogEntry'],
                                ],
                                'pagination' => [
                                    'type' => 'object',
                                    'required' => ['current_page', 'last_page', 'per_page', 'total'],
                                    'properties' => [
                                        'current_page' => ['type' => 'integer'],
                                        'last_page' => ['type' => 'integer'],
                                        'per_page' => ['type' => 'integer'],
                                        'total' => ['type' => 'integer'],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ];
            }

            if ($endpoint->uri === 'api/receipts') {
                $pathItem['responses']['200']['content'] = ['application/json' => ['schema' => [
                    'type' => 'object',
                    'properties' => [
                        'receipts' => ['type' => 'array', 'items' => ['type' => 'object', 'additionalProperties' => true, 'properties' => [
                            'linked_expense' => ['oneOf' => [
                                ['type' => 'object', 'required' => ['amount', 'currency', 'date', 'category'], 'properties' => [
                                    'amount' => ['type' => 'string'],
                                    'currency' => ['type' => 'string'],
                                    'date' => ['type' => 'string', 'format' => 'date'],
                                    'category' => ['type' => ['string', 'null']],
                                ]],
                                ['type' => 'null'],
                            ], 'description' => 'Receipt-owner-only finance summary; null for other viewers, private transactions owned by another member, and unlinked receipts.'],
                        ]]],
                    ],
                ]]];
            }

            if ($endpoint->uri === 'api/utilities/meters') {
                $pathItem['responses']['200']['content'] = ['application/json' => ['schema' => [
                    'type' => 'object',
                    'required' => ['meters'],
                    'properties' => [
                        'meters' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/UtilityMeterIndexItem']],
                    ],
                ]]];
            }

            if ($endpoint->uri === 'api/utilities/meters/{id}') {
                $pathItem['description'] = 'Returns the meter and its latest 200 visible readings. Hidden readings break consumption intervals. Monthly consumption spreads each interval over its calendar days and includes a forecast only when the latest visible reading is fresh.';
                $pathItem['responses']['200']['content'] = ['application/json' => ['schema' => [
                    'type' => 'object',
                    'required' => ['meter', 'readings', 'monthly'],
                    'properties' => [
                        'meter' => ['type' => 'object', 'additionalProperties' => true],
                        'readings' => ['type' => 'array', 'items' => ['type' => 'object', 'additionalProperties' => true]],
                        'monthly' => ['$ref' => '#/components/schemas/UtilityMonthlyConsumption'],
                    ],
                ]]];
            }

            if ($endpoint->uri === 'api/vehicles') {
                $pathItem['responses']['200']['content'] = ['application/json' => ['schema' => [
                    'type' => 'object',
                    'required' => ['vehicles'],
                    'properties' => [
                        'vehicles' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/VehicleIndexItem']],
                    ],
                ]]];
            }

            if ($endpoint->uri === 'api/tracking/trackers') {
                $pathItem['responses']['200']['content'] = ['application/json' => ['schema' => [
                    'type' => 'object',
                    'required' => ['trackers'],
                    'properties' => [
                        'trackers' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/TrackerDefinitionIndexItem']],
                    ],
                ]]];
            }

            if ($endpoint->uri === 'api/dashboard/today') {
                $pathItem['responses']['200']['content'] = ['application/json' => ['schema' => [
                    'type' => 'object',
                    'required' => ['date', 'first_run', 'onboarding_modules', 'cards'],
                    'properties' => [
                        'date' => ['type' => 'string', 'format' => 'date'],
                        'first_run' => ['type' => 'boolean'],
                        'onboarding_modules' => ['type' => 'array', 'items' => ['type' => 'string']],
                        'cards' => [
                            'type' => 'object',
                            'description' => 'Permission-filtered cards. Available keys include due, meals, shopping, pantry, readings and analytics.',
                            'properties' => [
                                'readings' => [
                                    'type' => 'object',
                                    'description' => 'Utility and vehicle readings visible to this member.',
                                    'properties' => [
                                        'utilities' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/UtilityDashboardReading']],
                                        'can_add_utility' => ['type' => 'boolean'],
                                        'vehicles' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/VehicleDashboardReading']],
                                        'can_add_vehicle' => ['type' => 'boolean'],
                                    ],
                                ],
                            ],
                            'additionalProperties' => true,
                        ],
                    ],
                ]]];
                $pathItem['responses']['422'] = ['$ref' => '#/components/responses/ValidationError'];
            }

            if ($endpoint->uri === 'api/search') {
                $pathItem['description'] = 'Searches record titles across modules the member may view. Private records are filtered by resource-level permissions; only type, title and URL are returned.';
                $pathItem['parameters'] = array_map(static function (array $parameter): array {
                    if (($parameter['name'] ?? null) !== 'q') {
                        return $parameter;
                    }

                    $parameter['schema']['minLength'] = 2;
                    $parameter['schema']['maxLength'] = 100;

                    return $parameter;
                }, $pathItem['parameters']);
                $pathItem['responses']['422'] = ['$ref' => '#/components/responses/ValidationError'];
                $pathItem['responses']['200']['content'] = ['application/json' => ['schema' => [
                    'type' => 'object',
                    'required' => ['results'],
                    'properties' => ['results' => [
                        'type' => 'array',
                        'items' => ['type' => 'object', 'required' => ['type', 'title', 'url'], 'properties' => [
                            'type' => ['type' => 'string', 'enum' => ['tasks', 'notes', 'recipes', 'vehicles', 'utilities', 'tracking', 'shopping', 'pantry']],
                            'title' => ['type' => 'string'],
                            'url' => ['type' => 'string'],
                        ]],
                    ]],
                ]]];
            }
        }

        if ($endpoint->uri === 'api/auth/session' && $method === 'GET') {
            $pathItem['responses']['200']['content'] = ['application/json' => ['schema' => [
                'type' => 'object',
                'properties' => [
                    'user' => ['oneOf' => [['type' => 'object'], ['type' => 'null']]],
                    'household' => ['oneOf' => [[
                        'type' => 'object',
                        'properties' => ['measurement_units' => ['type' => 'array', 'description' => 'Ordered household unit keys. Defaults: g, kg, pf, dag, ml, cl, dl, l, tsp, tbsp, cup, oz, fl_oz, lb.', 'items' => ['type' => 'string'], 'example' => ['g', 'kg', 'pf', 'dag', 'ml', 'cl', 'dl', 'l', 'tsp', 'tbsp', 'cup', 'oz', 'fl_oz', 'lb']]],
                    ], ['type' => 'null']]],
                ],
            ]]];
        }

        if ($endpoint->uri === 'api/admin/settings' && $method === 'GET') {
            $pathItem['responses']['200']['content'] = ['application/json' => ['schema' => [
                'type' => 'object',
                'properties' => ['measurement_units' => [
                    'type' => 'object',
                    'required' => ['units', 'in_use_counts', 'is_default'],
                    'properties' => [
                        'units' => ['type' => 'array', 'description' => 'Ordered canonical unit keys. The usage counts are returned separately in in_use_counts. Defaults: g, kg, pf, dag, ml, cl, dl, l, tsp, tbsp, cup, oz, fl_oz, lb.', 'items' => ['type' => 'string'], 'example' => ['g', 'kg', 'pf', 'dag', 'ml', 'cl', 'dl', 'l', 'tsp', 'tbsp', 'cup', 'oz', 'fl_oz', 'lb']],
                        'in_use_counts' => ['type' => 'object', 'additionalProperties' => ['type' => 'integer']],
                        'is_default' => ['type' => 'boolean'],
                    ],
                ]],
            ]]];
        }

        if ($endpoint->uri === 'api/admin/settings/measurement-units' && $method === 'PATCH') {
            $units = ['oneOf' => [
                ['type' => 'array', 'minItems' => 1, 'maxItems' => 80, 'items' => ['type' => 'string', 'maxLength' => 40]],
                ['type' => 'null'],
            ], 'description' => 'Ordered unit keys; null resets the list to defaults. Keys are unique case-insensitively.'];
            $pathItem['requestBody'] = ['required' => true, 'content' => ['application/json' => ['schema' => [
                'type' => 'object', 'required' => ['units'], 'properties' => ['units' => $units],
            ]]]];
            $pathItem['responses']['200']['content'] = ['application/json' => ['schema' => [
                'type' => 'object', 'required' => ['message', 'measurement_units'], 'properties' => [
                    'message' => ['type' => 'string', 'example' => 'Measurement units saved.'],
                    'measurement_units' => ['type' => 'object', 'required' => ['units', 'in_use_counts', 'is_default'], 'properties' => [
                        'units' => ['type' => 'array', 'items' => ['type' => 'string']],
                        'in_use_counts' => ['type' => 'object', 'additionalProperties' => ['type' => 'integer']],
                        'is_default' => ['type' => 'boolean'],
                    ]],
                ],
            ]]];

        }

        $routeName = $route?->getName();
        if (str_starts_with($routeName ?? '', 'shopping.')) {
            $list = ['$ref' => '#/components/schemas/ShoppingList'];
            $item = ['$ref' => '#/components/schemas/ShoppingItem'];
            $properties = match ($routeName) {
                'shopping.lists.index' => ['lists' => ['type' => 'array', 'items' => $list]],
                'shopping.lists.show' => ['list' => $list, 'items' => ['type' => 'array', 'items' => $item]],
                'shopping.lists.store', 'shopping.lists.update' => ['list' => $list],
                'shopping.items.store', 'shopping.items.update', 'shopping.items.checked',
                'shopping.items.pantry-receipt', 'shopping.items.restore' => ['item' => $item],
                'shopping.items.destroy' => ['deleted_version' => [
                    'type' => 'integer',
                    'description' => 'Pass this as expected_version to undo this deletion.',
                ]],
                default => [],
            };
            if ($properties !== []) {
                $status = in_array($routeName, ['shopping.lists.store', 'shopping.items.store'], true) ? '201' : '200';
                $success = $pathItem['responses']['200'];
                unset($pathItem['responses']['200']);
                $pathItem['responses'][$status] = $success + ['content' => ['application/json' => ['schema' => [
                    'type' => 'object',
                    'required' => array_keys($properties),
                    'properties' => $properties,
                ]]]];
                ksort($pathItem['responses']);
            }
            if ($routeName === 'shopping.items.restore') {
                $pathItem['summary'] = 'Restore a deleted shopping item';
                $pathItem['description'] = 'Restores a soft-deleted item with the version returned by DELETE and the same permissions. Stale deletion versions return 409 and purged items return 404.';
            }
        }

        foreach ($middleware as $name) {
            if (preg_match('/^module\.access:([a-z_]+),([a-z]+)/', $name, $matches) === 1) {
                $pathItem['x-metricove-module'] = ['key' => $matches[1], 'capability' => $matches[2]];
            } elseif (preg_match('/^module\.enabled:([a-z_]+)/', $name, $matches) === 1 && ! isset($pathItem['x-metricove-module'])) {
                $pathItem['x-metricove-module'] = ['key' => $matches[1], 'capability' => 'resource-checked'];
            }
            if ($name === 'active-admin') {
                $pathItem['x-metricove-admin-only'] = true;
            }
        }

        return $pathItem;
    }

    private function route(OutputEndpointData $endpoint, string $method): ?Route
    {
        $uri = OpenApiContract::canonicalPath($endpoint->uri);
        foreach (app('router')->getRoutes()->getRoutes() as $route) {
            if (OpenApiContract::canonicalPath($route->uri()) === $uri && in_array($method, $route->methods(), true)) {
                return $route;
            }
        }

        return null;
    }
}
