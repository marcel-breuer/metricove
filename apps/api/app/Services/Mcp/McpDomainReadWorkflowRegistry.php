<?php

namespace App\Services\Mcp;

use App\Models\User;
use App\Services\Analytics\AnalyticsService;
use App\Services\MealPlanning\MealPlanningService;
use App\Services\Notes\NoteService;
use App\Services\Pantry\PantryService;
use App\Services\Receipts\ReceiptService;
use App\Services\Recipes\RecipeService;
use App\Services\Reminders\ReminderService;
use App\Services\Shopping\ShoppingService;
use App\Services\Tasks\HouseholdTaskService;
use App\Services\Tracking\TrackerEntryService;
use App\Services\Tracking\TrackerSchemaService;
use App\Services\Utilities\UtilityService;
use App\Services\Utilities\UtilityTariffService;
use App\Services\Vehicles\VehicleService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Explicit catalog of bounded reads backed by existing module services. */
class McpDomainReadWorkflowRegistry
{
    /** @var array<string, array<string, mixed>> */
    private array $reads;

    public function __construct(private readonly Container $container)
    {
        $this->reads = [
            'show_current_member_profile' => [
                'module' => 'core', 'scopes' => ['core:profile:view'], 'title' => 'Show your Core profile',
                'description' => 'Show the authenticated token owner’s basic profile and preferences. It never returns credentials or other members’ data.',
                'schema' => ['type' => 'object', 'properties' => new \stdClass, 'additionalProperties' => false], 'rules' => [],
                'execute' => fn (User $actor): array => ['profile' => [
                    'name' => $actor->name,
                    'language' => $actor->language,
                    'number_locale' => $actor->number_locale,
                    'default_currency' => $actor->default_currency,
                    'currency_display' => $actor->currency_display,
                ]],
            ],
            'list_visible_reminders' => [
                'module' => 'core', 'scopes' => ['core:reminders:view'], 'title' => 'List your open reminders',
                'description' => 'List the token owner’s open reminders for visible tasks and records, honoring their reminder preferences. It never returns other members’ reminders.',
                'schema' => ['type' => 'object', 'properties' => new \stdClass, 'additionalProperties' => false], 'rules' => [],
                'execute' => fn (User $actor): array => $this->container->make(ReminderService::class)->index($actor),
            ],
            'list_visible_vehicles' => [
                'module' => 'vehicles', 'scopes' => ['vehicles:view'], 'title' => 'List visible vehicles',
                'description' => 'List vehicles currently visible to the member, including the ids needed by other vehicle tools.',
                'schema' => ['type' => 'object', 'properties' => new \stdClass, 'additionalProperties' => false], 'rules' => [],
                'execute' => fn (User $actor): array => ['vehicles' => $this->container->make(VehicleService::class)->index($actor)],
            ],
            'show_visible_vehicle_cost_summary' => [
                'module' => 'vehicles', 'scopes' => ['vehicles:view'], 'title' => 'Show visible vehicle cost summary',
                'description' => 'Show annualized costs by currency and visible mileage for one vehicle the member may view.',
                'schema' => ['type' => 'object', 'properties' => ['vehicle_id' => ['type' => 'integer', 'minimum' => 1], 'year' => ['type' => 'integer', 'minimum' => 1900, 'maximum' => 2200]], 'required' => ['vehicle_id'], 'additionalProperties' => false],
                'rules' => ['vehicle_id' => ['required', 'integer', 'min:1'], 'year' => ['nullable', 'integer', 'between:1900,2200']],
                'execute' => fn (User $actor, array $data): array => $this->container->make(VehicleService::class)->costSummary($actor, (int) $data['vehicle_id'], (int) ($data['year'] ?? now()->year)),
            ],
            'show_visible_vehicle_cost_comparison' => [
                'module' => 'vehicles', 'scopes' => ['vehicles:view'], 'title' => 'Compare visible vehicle costs',
                'description' => 'Compare annualized costs for all vehicles the member may view; currencies remain separate.',
                'schema' => ['type' => 'object', 'properties' => ['year' => ['type' => 'integer', 'minimum' => 1900, 'maximum' => 2200]], 'additionalProperties' => false],
                'rules' => ['year' => ['nullable', 'integer', 'between:1900,2200']],
                'execute' => fn (User $actor, array $data): array => $this->container->make(VehicleService::class)->costComparison($actor, (int) ($data['year'] ?? now()->year)),
            ],
            'list_visible_vehicle_odometer_readings' => [
                'module' => 'vehicles', 'scopes' => ['vehicles:view'], 'title' => 'List visible odometer readings',
                'description' => 'List a bounded, cursor-based page of odometer readings for one authorized vehicle, newest first.',
                'schema' => ['type' => 'object', 'properties' => ['vehicle_id' => ['type' => 'integer', 'minimum' => 1], 'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50], 'before_reading_date' => ['type' => 'string', 'format' => 'date'], 'before_id' => ['type' => 'integer', 'minimum' => 1]], 'required' => ['vehicle_id'], 'additionalProperties' => false],
                'rules' => ['vehicle_id' => ['required', 'integer', 'min:1'], 'limit' => ['nullable', 'integer', 'between:1,50'], 'before_reading_date' => ['required_with:before_id', 'nullable', 'date_format:Y-m-d'], 'before_id' => ['required_with:before_reading_date', 'nullable', 'integer', 'min:1']],
                'execute' => fn (User $actor, array $data): array => $this->container->make(VehicleService::class)->odometerHistory($actor, (int) $data['vehicle_id'], (int) ($data['limit'] ?? 30), $data['before_reading_date'] ?? null, isset($data['before_id']) ? (int) $data['before_id'] : null),
            ],
            'list_visible_vehicle_records' => [
                'module' => 'vehicles', 'scopes' => ['vehicles:view'], 'title' => 'List visible vehicle records',
                'description' => 'List a bounded, cursor-based page of maintenance records, insurance policies or costs for one authorized vehicle. Invoice files are not returned.',
                'schema' => ['type' => 'object', 'properties' => ['vehicle_id' => ['type' => 'integer', 'minimum' => 1], 'type' => ['type' => 'string', 'enum' => ['maintenance', 'insurance', 'costs']], 'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50], 'before_date' => ['type' => 'string', 'format' => 'date'], 'before_id' => ['type' => 'integer', 'minimum' => 1]], 'required' => ['vehicle_id', 'type'], 'additionalProperties' => false],
                'rules' => ['vehicle_id' => ['required', 'integer', 'min:1'], 'type' => ['required', 'in:maintenance,insurance,costs'], 'limit' => ['nullable', 'integer', 'between:1,50'], 'before_date' => ['required_with:before_id', 'nullable', 'date_format:Y-m-d'], 'before_id' => ['required_with:before_date', 'nullable', 'integer', 'min:1']],
                'execute' => function (User $actor, array $data): array {
                    $result = $this->container->make(VehicleService::class)->recordHistory($actor, (int) $data['vehicle_id'], $data['type'], (int) ($data['limit'] ?? 5), $data['before_date'] ?? null, isset($data['before_id']) ? (int) $data['before_id'] : null);

                    return $this->withoutKeys($result, ['invoice_url', 'invoice_file_url']);
                },
            ],
            'list_visible_utility_meters' => [
                'module' => 'utilities', 'scopes' => ['utilities:view'], 'title' => 'List visible utility meters',
                'description' => 'List utility meters currently visible to the member, including the ids needed by other utility tools.',
                'schema' => ['type' => 'object', 'properties' => new \stdClass, 'additionalProperties' => false], 'rules' => [],
                'execute' => fn (User $actor): array => ['meters' => $this->container->make(UtilityService::class)->index($actor)],
            ],
            'show_visible_recipe' => [
                'module' => 'recipes', 'scopes' => ['recipes:view'], 'title' => 'Show a visible recipe',
                'description' => 'Show one authorized recipe with its ingredient list and preparation steps.',
                'schema' => ['type' => 'object', 'properties' => ['recipe_id' => ['type' => 'integer', 'minimum' => 1]], 'required' => ['recipe_id'], 'additionalProperties' => false],
                'rules' => ['recipe_id' => ['required', 'integer', 'min:1']],
                'execute' => fn (User $actor, array $data): array => $this->container->make(RecipeService::class)->show($actor, (int) $data['recipe_id']),
            ],
            'list_visible_notes' => [
                'module' => 'notes', 'scopes' => ['notes:view'], 'title' => 'List visible notes',
                'description' => 'List a bounded page of notes currently visible to the member, with optional search and filters.',
                'schema' => ['type' => 'object', 'properties' => ['search' => ['type' => 'string', 'maxLength' => 160], 'folder_id' => ['type' => 'integer', 'minimum' => 1], 'tag' => ['type' => 'string', 'maxLength' => 48], 'status' => ['type' => 'string', 'enum' => ['active', 'archived', 'all']], 'page' => ['type' => 'integer', 'minimum' => 1]], 'additionalProperties' => false],
                'rules' => ['search' => ['nullable', 'string', 'max:160'], 'folder_id' => ['nullable', 'integer', 'min:1'], 'tag' => ['nullable', 'string', 'max:48'], 'status' => ['nullable', 'in:active,archived,all'], 'page' => ['nullable', 'integer', 'min:1']],
                'execute' => fn (User $actor, array $data): array => $this->container->make(NoteService::class)->index($actor, $data),
            ],
            'show_visible_note' => [
                'module' => 'notes', 'scopes' => ['notes:view'], 'title' => 'Show a visible note',
                'description' => 'Show one note, including its body, only when the member can view that resource.',
                'schema' => ['type' => 'object', 'properties' => ['note_id' => ['type' => 'integer', 'minimum' => 1]], 'required' => ['note_id'], 'additionalProperties' => false],
                'rules' => ['note_id' => ['required', 'integer', 'min:1']],
                'execute' => fn (User $actor, array $data): array => ['note' => $this->container->make(NoteService::class)->show($actor, (int) $data['note_id'])],
            ],
            'list_visible_note_folders' => [
                'module' => 'notes', 'scopes' => ['notes:view'], 'title' => 'List note folders',
                'description' => 'List folders owned by the authenticated member.',
                'schema' => ['type' => 'object', 'properties' => new \stdClass, 'additionalProperties' => false], 'rules' => [],
                'execute' => fn (User $actor): array => ['folders' => $this->container->make(NoteService::class)->folders($actor)],
            ],
            'list_visible_receipts' => [
                'module' => 'receipts', 'scopes' => ['receipts:view'], 'title' => 'List visible receipts',
                'description' => 'List a bounded page of receipts and invoice metadata currently visible to the member. Original files are not returned.',
                'schema' => ['type' => 'object', 'properties' => ['search' => ['type' => 'string', 'maxLength' => 100], 'date_from' => ['type' => 'string', 'format' => 'date'], 'date_to' => ['type' => 'string', 'format' => 'date'], 'min_amount' => ['type' => 'string', 'maxLength' => 19], 'max_amount' => ['type' => 'string', 'maxLength' => 19], 'currency' => ['type' => 'string', 'pattern' => '^[A-Z]{3}$'], 'target_type' => ['type' => 'string', 'enum' => ['vehicle', 'archive']], 'sharing_status' => ['type' => 'string', 'enum' => ['private', 'shared']], 'page' => ['type' => 'integer', 'minimum' => 1]], 'additionalProperties' => false],
                'rules' => ['search' => ['nullable', 'string', 'max:100'], 'date_from' => ['nullable', 'date_format:Y-m-d'], 'date_to' => ['nullable', 'date_format:Y-m-d'], 'min_amount' => ['nullable', 'regex:/\A\d{1,16}(?:\.\d{1,2})?\z/'], 'max_amount' => ['nullable', 'regex:/\A\d{1,16}(?:\.\d{1,2})?\z/'], 'currency' => ['nullable', 'regex:/\A[A-Z]{3}\z'], 'target_type' => ['nullable', 'in:vehicle,archive'], 'sharing_status' => ['nullable', 'in:private,shared'], 'page' => ['nullable', 'integer', 'min:1']],
                'execute' => function (User $actor, array $data): array {
                    $result = $this->container->make(ReceiptService::class)->index($actor, $data);
                    foreach ($result['receipts'] as &$receipt) {
                        unset($receipt['file_url']);
                    }
                    unset($receipt);

                    return $result;
                },
            ],
            'show_visible_receipt' => [
                'module' => 'receipts', 'scopes' => ['receipts:view'], 'title' => 'Show a visible receipt',
                'description' => 'Show reviewed receipt details and visible linked records. Original files and file URLs are never returned.',
                'schema' => ['type' => 'object', 'properties' => ['receipt_id' => ['type' => 'integer', 'minimum' => 1]], 'required' => ['receipt_id'], 'additionalProperties' => false],
                'rules' => ['receipt_id' => ['required', 'integer', 'min:1']],
                'execute' => fn (User $actor, array $data): array => $this->container->make(ReceiptService::class)->show($actor, (int) $data['receipt_id']),
            ],
            'list_meal_plan_week' => [
                'module' => 'meal_planning', 'scopes' => ['meal_planning:view', 'recipes:view'], 'title' => 'List a visible meal plan week',
                'description' => 'Show a Monday-to-Sunday meal plan week. Recipe-linked slots also require Recipes view access.',
                'schema' => ['type' => 'object', 'properties' => ['week_start' => ['type' => 'string', 'format' => 'date']], 'required' => ['week_start'], 'additionalProperties' => false],
                'rules' => ['week_start' => ['required', 'date_format:Y-m-d']],
                'execute' => fn (User $actor, array $data): array => $this->container->make(MealPlanningService::class)->week($actor, $data['week_start']),
            ],
            'list_visible_tracker_schemas' => [
                'module' => 'tracking', 'scopes' => ['tracking:view'], 'title' => 'List visible tracker schemas',
                'description' => 'List tracker definitions visible to the member, without private entry values.',
                'schema' => ['type' => 'object', 'properties' => new \stdClass, 'additionalProperties' => false], 'rules' => [],
                'execute' => fn (User $actor): array => ['trackers' => $this->container->make(TrackerSchemaService::class)->index($actor)],
            ],
            'show_visible_tracker_schema' => [
                'module' => 'tracking', 'scopes' => ['tracking:view'], 'title' => 'Show a visible tracker schema',
                'description' => 'Show one authorized tracker definition and its bounded schema revision history.',
                'schema' => ['type' => 'object', 'properties' => ['tracker_id' => ['type' => 'integer', 'minimum' => 1]], 'required' => ['tracker_id'], 'additionalProperties' => false],
                'rules' => ['tracker_id' => ['required', 'integer', 'min:1']],
                'execute' => fn (User $actor, array $data): array => $this->container->make(TrackerSchemaService::class)->show($actor, (int) $data['tracker_id']),
            ],
            'list_visible_tracker_entries' => [
                'module' => 'tracking', 'scopes' => ['tracking:view'], 'title' => 'List visible tracker entries',
                'description' => 'List a bounded page of authorized entries using the current typed tracker schema.',
                'schema' => ['type' => 'object', 'properties' => ['tracker_id' => ['type' => 'integer', 'minimum' => 1], 'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50], 'before_recorded_at' => ['type' => 'string', 'format' => 'date-time'], 'before_id' => ['type' => 'integer', 'minimum' => 1]], 'required' => ['tracker_id'], 'additionalProperties' => false],
                'rules' => ['tracker_id' => ['required', 'integer', 'min:1'], 'limit' => ['nullable', 'integer', 'between:1,50'], 'before_recorded_at' => ['nullable', 'date'], 'before_id' => ['nullable', 'integer', 'min:1']],
                'execute' => fn (User $actor, array $data): array => $this->container->make(TrackerEntryService::class)->history($actor, (int) $data['tracker_id'], (int) ($data['limit'] ?? 30), $data['before_recorded_at'] ?? null, isset($data['before_id']) ? (int) $data['before_id'] : null),
            ],
            'show_visible_utility_meter' => [
                'module' => 'utilities', 'scopes' => ['utilities:view'], 'title' => 'Show a visible utility meter',
                'description' => 'Show one authorized meter with its bounded readings and usage summary.',
                'schema' => ['type' => 'object', 'properties' => ['meter_id' => ['type' => 'integer', 'minimum' => 1]], 'required' => ['meter_id'], 'additionalProperties' => false],
                'rules' => ['meter_id' => ['required', 'integer', 'min:1']],
                'execute' => fn (User $actor, array $data): array => $this->container->make(UtilityService::class)->show($actor, (int) $data['meter_id']),
            ],
            'list_utility_tariffs' => [
                'module' => 'utilities', 'scopes' => ['utilities:view'], 'title' => 'List utility tariffs',
                'description' => 'List tariffs for one meter the member can view.',
                'schema' => ['type' => 'object', 'properties' => ['meter_id' => ['type' => 'integer', 'minimum' => 1]], 'required' => ['meter_id'], 'additionalProperties' => false],
                'rules' => ['meter_id' => ['required', 'integer', 'min:1']],
                'execute' => fn (User $actor, array $data): array => $this->container->make(UtilityTariffService::class)->index($actor, (int) $data['meter_id']),
            ],
            'show_utility_cost_summary' => [
                'module' => 'utilities', 'scopes' => ['utilities:view'], 'title' => 'Show utility cost summary',
                'description' => 'Calculate a bounded period summary from visible meter readings and tariffs.',
                'schema' => ['type' => 'object', 'properties' => ['meter_id' => ['type' => 'integer', 'minimum' => 1], 'from' => ['type' => 'string', 'format' => 'date'], 'to' => ['type' => 'string', 'format' => 'date']], 'required' => ['meter_id'], 'additionalProperties' => false],
                'rules' => ['meter_id' => ['required', 'integer', 'min:1'], 'from' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:2100-12-31'], 'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from', 'after_or_equal:2000-01-01', 'before_or_equal:2100-12-31']],
                'execute' => fn (User $actor, array $data): array => $this->container->make(UtilityTariffService::class)->costSummary($actor, (int) $data['meter_id'], $data['from'] ?? null, $data['to'] ?? null),
            ],
            'list_visible_utility_reading_revisions' => [
                'module' => 'utilities', 'scopes' => ['utilities:view'], 'title' => 'List visible utility reading revisions',
                'description' => 'List the bounded audit history for one authorized reading.',
                'schema' => ['type' => 'object', 'properties' => ['reading_id' => ['type' => 'integer', 'minimum' => 1]], 'required' => ['reading_id'], 'additionalProperties' => false],
                'rules' => ['reading_id' => ['required', 'integer', 'min:1']],
                'execute' => fn (User $actor, array $data): array => ['revisions' => $this->container->make(UtilityService::class)->revisions($actor, (int) $data['reading_id'])],
            ],
            'show_visible_vehicle' => [
                'module' => 'vehicles', 'scopes' => ['vehicles:view'], 'title' => 'Show a visible vehicle',
                'description' => 'Show one authorized vehicle with bounded odometer, maintenance, insurance and cost records.',
                'schema' => ['type' => 'object', 'properties' => ['vehicle_id' => ['type' => 'integer', 'minimum' => 1]], 'required' => ['vehicle_id'], 'additionalProperties' => false],
                'rules' => ['vehicle_id' => ['required', 'integer', 'min:1']],
                'execute' => fn (User $actor, array $data): array => $this->container->make(VehicleService::class)->show($actor, (int) $data['vehicle_id']),
            ],
            'list_visible_vehicle_odometer_revisions' => [
                'module' => 'vehicles', 'scopes' => ['vehicles:view'], 'title' => 'List visible odometer revisions',
                'description' => 'List the bounded audit history for one authorized odometer reading.',
                'schema' => ['type' => 'object', 'properties' => ['reading_id' => ['type' => 'integer', 'minimum' => 1]], 'required' => ['reading_id'], 'additionalProperties' => false],
                'rules' => ['reading_id' => ['required', 'integer', 'min:1']],
                'execute' => fn (User $actor, array $data): array => ['revisions' => $this->container->make(VehicleService::class)->odometerRevisions($actor, (int) $data['reading_id'])],
            ],
            'list_visible_pantry_movements' => [
                'module' => 'pantry', 'scopes' => ['pantry:view'], 'title' => 'List visible pantry movements',
                'description' => 'List the bounded stock movement history for one authorized pantry item.',
                'schema' => ['type' => 'object', 'properties' => ['item_id' => ['type' => 'integer', 'minimum' => 1]], 'required' => ['item_id'], 'additionalProperties' => false],
                'rules' => ['item_id' => ['required', 'integer', 'min:1']],
                'execute' => fn (User $actor, array $data): array => ['movements' => $this->container->make(PantryService::class)->movements($actor, (int) $data['item_id'])],
            ],
            'show_visible_shopping_list' => [
                'module' => 'shopping', 'scopes' => ['shopping:view'], 'title' => 'Show a visible shopping list',
                'description' => 'Show one authorized shopping list and its currently visible items.',
                'schema' => ['type' => 'object', 'properties' => ['list_id' => ['type' => 'integer', 'minimum' => 1]], 'required' => ['list_id'], 'additionalProperties' => false],
                'rules' => ['list_id' => ['required', 'integer', 'min:1']],
                'execute' => fn (User $actor, array $data): array => $this->container->make(ShoppingService::class)->show($actor, (int) $data['list_id']),
            ],
            'list_visible_shopping_history' => [
                'module' => 'shopping', 'scopes' => ['shopping:view'], 'title' => 'List visible shopping history',
                'description' => 'List the bounded activity history for one authorized shopping list.',
                'schema' => ['type' => 'object', 'properties' => ['list_id' => ['type' => 'integer', 'minimum' => 1]], 'required' => ['list_id'], 'additionalProperties' => false],
                'rules' => ['list_id' => ['required', 'integer', 'min:1']],
                'execute' => fn (User $actor, array $data): array => ['events' => $this->container->make(ShoppingService::class)->history($actor, (int) $data['list_id'])],
            ],
            'list_visible_task_assignees' => [
                'module' => 'tasks', 'scopes' => ['tasks:view'], 'title' => 'List task assignees',
                'description' => 'List active household members who can be assigned to a visible task.',
                'schema' => ['type' => 'object', 'properties' => new \stdClass, 'additionalProperties' => false], 'rules' => [],
                'execute' => fn (User $actor): array => ['assignees' => $this->container->make(HouseholdTaskService::class)->assignees($actor)],
            ],
            'list_visible_task_history' => [
                'module' => 'tasks', 'scopes' => ['tasks:view'], 'title' => 'List visible task history',
                'description' => 'List the bounded completion history for one authorized task.',
                'schema' => ['type' => 'object', 'properties' => ['task_id' => ['type' => 'integer', 'minimum' => 1]], 'required' => ['task_id'], 'additionalProperties' => false],
                'rules' => ['task_id' => ['required', 'integer', 'min:1']],
                'execute' => fn (User $actor, array $data): array => ['history' => $this->container->make(HouseholdTaskService::class)->history($actor, (int) $data['task_id'])],
            ],
            'list_visible_analytics_metrics' => [
                'module' => 'analytics', 'scopes' => ['analytics:view'], 'title' => 'List visible analytics metrics',
                'description' => 'List only metrics enabled by the member’s current source module permissions.',
                'schema' => ['type' => 'object', 'properties' => new \stdClass, 'additionalProperties' => false], 'rules' => [],
                'execute' => fn (User $actor): array => ['metrics' => $this->container->make(AnalyticsService::class)->catalog($actor)],
            ],
        ];
    }

    /** @return list<array{name: string, module: string, scopes: list<string>, title: string, description: string, inputSchema: array<string, mixed>}> */
    public function all(): array
    {
        return array_map(fn (string $name, array $read): array => [
            'name' => $name,
            'module' => $read['module'],
            'scopes' => $read['scopes'],
            'title' => $read['title'],
            'description' => $read['description'],
            'inputSchema' => $read['schema'],
        ], array_keys($this->reads), array_values($this->reads));
    }

    /** @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    public function execute(string $name, User $actor, array $arguments): array
    {
        $read = $this->reads[$name] ?? throw new \InvalidArgumentException('Unknown MCP read workflow.');
        if (array_diff(array_keys($arguments), array_keys((array) $read['schema']['properties'])) !== []) {
            throw ValidationException::withMessages(['arguments' => 'Unexpected MCP read arguments.']);
        }

        $validator = Validator::make($arguments, $read['rules']);
        if ($name === 'show_utility_cost_summary') {
            $validator->after(static function (\Illuminate\Validation\Validator $validator) use ($arguments): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }
                $start = CarbonImmutable::parse($arguments['from'] ?? now()->startOfYear()->toDateString());
                $end = CarbonImmutable::parse($arguments['to'] ?? CarbonImmutable::today()->toDateString());
                if ($end->lt($start)) {
                    $validator->errors()->add('to', 'The end date must not precede the start date.');
                } elseif ($end->gt($start->addYears(5))) {
                    $validator->errors()->add('to', 'The date range may not exceed five years.');
                }
            });
        }
        $validated = $validator->validate();

        return ($read['execute'])($actor, $validated);
    }

    /** @param array<mixed> $data
     * @param  list<string>  $keys
     * @return array<mixed>
     */
    private function withoutKeys(array $data, array $keys): array
    {
        foreach ($data as $key => $value) {
            if (is_string($key) && in_array($key, $keys, true)) {
                unset($data[$key]);
            } elseif (is_array($value)) {
                $data[$key] = $this->withoutKeys($value, $keys);
            }
        }

        return $data;
    }
}
