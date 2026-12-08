<?php

namespace App\Services\Exports;

use App\Enums\ModuleCapability;
use App\Exceptions\ModuleDisabled;
use App\Exceptions\ModuleNotFound;
use App\Models\HouseholdAuditEvent;
use App\Models\HouseholdTask;
use App\Models\MealPlanSlot;
use App\Models\PantryItem;
use App\Models\PersonalNote;
use App\Models\ReceiptDocument;
use App\Models\Recipe;
use App\Models\ShoppingItem;
use App\Models\ShoppingList;
use App\Models\TrackerDefinition;
use App\Models\TrackerEntry;
use App\Models\User;
use App\Models\UtilityMeter;
use App\Models\UtilityReading;
use App\Models\UtilityTariff;
use App\Models\Vehicle;
use App\Models\VehicleCost;
use App\Models\VehicleOdometerReading;
use App\Services\Modules\ModuleAccessService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use LogicException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DataExportService
{
    private const ROW_LIMIT = 50000;

    /** @var array<string, array{label: string, module: string, model: class-string<Model>, columns: list<string>, parent?: class-string<Model>, relation?: string, eager?: string, private_column?: string|null, resource_visibility?: bool}> */
    private const DATASETS = [
        'vehicles' => ['label' => 'Vehicles', 'module' => 'vehicles', 'model' => Vehicle::class, 'columns' => ['id', 'name', 'make', 'model', 'model_year', 'fuel_type', 'odometer_unit', 'description']],
        'vehicle_costs' => ['label' => 'Vehicle costs', 'module' => 'vehicles', 'model' => VehicleCost::class, 'columns' => ['id', 'vehicle_id', 'category', 'amount', 'currency', 'period_start', 'period_end', 'description', 'fuel_liters', 'fuel_unit_price', 'fuel_odometer_value', 'fuel_full_tank', 'charging_kwh', 'charging_unit_price', 'charging_odometer_value', 'charging_charger_type', 'charging_start_soc', 'charging_end_soc', 'charging_full_charge', 'charging_location'], 'parent' => Vehicle::class, 'relation' => 'vehicle_id', 'resource_visibility' => true],
        'odometer_readings' => ['label' => 'Odometer readings', 'module' => 'vehicles', 'model' => VehicleOdometerReading::class, 'columns' => ['id', 'vehicle_id', 'reading_date', 'value', 'note'], 'parent' => Vehicle::class, 'relation' => 'vehicle_id', 'resource_visibility' => true],
        'utility_meters' => ['label' => 'Utility meters', 'module' => 'utilities', 'model' => UtilityMeter::class, 'columns' => ['id', 'name', 'meter_type', 'unit', 'description', 'alert_threshold']],
        'utility_readings' => ['label' => 'Utility readings', 'module' => 'utilities', 'model' => UtilityReading::class, 'columns' => ['id', 'utility_meter_id', 'reading_date', 'value', 'note'], 'parent' => UtilityMeter::class, 'relation' => 'utility_meter_id', 'resource_visibility' => true],
        'tariffs' => ['label' => 'Tariffs', 'module' => 'utilities', 'model' => UtilityTariff::class, 'columns' => ['id', 'utility_meter_id', 'valid_from', 'unit_price', 'base_fee_monthly', 'advance_payment_monthly', 'note'], 'parent' => UtilityMeter::class, 'relation' => 'utility_meter_id'],
        'pantry_items' => ['label' => 'Pantry items', 'module' => 'pantry', 'model' => PantryItem::class, 'columns' => ['id', 'name', 'quantity', 'unit', 'location', 'best_before_on', 'min_quantity']],
        'shopping_lists' => ['label' => 'Shopping lists', 'module' => 'shopping', 'model' => ShoppingList::class, 'columns' => ['id', 'name']],
        'shopping_items' => ['label' => 'Shopping items', 'module' => 'shopping', 'model' => ShoppingItem::class, 'columns' => ['id', 'shopping_list_id', 'name', 'quantity', 'unit', 'sort_order', 'is_checked', 'checked_at'], 'parent' => ShoppingList::class, 'relation' => 'shopping_list_id'],
        'recipes' => ['label' => 'Recipes', 'module' => 'recipes', 'model' => Recipe::class, 'columns' => ['id', 'title', 'category', 'instructions', 'servings', 'preparation_minutes', 'ingredients'], 'eager' => 'ingredients'],
        'meal_plan_slots' => ['label' => 'Meal plan slots', 'module' => 'meal_planning', 'model' => MealPlanSlot::class, 'columns' => ['id', 'planned_for', 'meal_type', 'dish_type', 'dish_name', 'servings', 'notes']],
        'notes' => ['label' => 'Notes', 'module' => 'notes', 'model' => PersonalNote::class, 'columns' => ['id', 'title', 'body']],
        'tasks' => ['label' => 'Tasks', 'module' => 'tasks', 'model' => HouseholdTask::class, 'columns' => ['id', 'title', 'description', 'due_at', 'timezone', 'priority', 'recurrence_frequency', 'recurrence_interval', 'is_completed', 'completed_at']],
        'trackers' => ['label' => 'Trackers', 'module' => 'tracking', 'model' => TrackerDefinition::class, 'columns' => ['id', 'name', 'description', 'schema_version']],
        'tracker_entries' => ['label' => 'Tracker entries', 'module' => 'tracking', 'model' => TrackerEntry::class, 'columns' => ['id', 'tracker_definition_id', 'schema_version', 'recorded_at', 'note'], 'eager' => 'values', 'parent' => TrackerDefinition::class, 'relation' => 'tracker_definition_id', 'private_column' => null, 'resource_visibility' => true],
        'receipts' => ['label' => 'Receipts', 'module' => 'receipts', 'model' => ReceiptDocument::class, 'columns' => ['id', 'merchant', 'description', 'invoice_number', 'invoice_date', 'amount', 'currency', 'tax_amount', 'fuel_liters', 'fuel_unit_price', 'fuel_odometer_value', 'fuel_full_tank', 'charging_kwh', 'charging_unit_price', 'charging_odometer_value', 'charging_charger_type', 'charging_start_soc', 'charging_end_soc', 'charging_full_charge']],
    ];

    public function __construct(private readonly ModuleAccessService $access) {}

    /** @return list<array{id: string, label: string, module: string}> */
    public function datasets(User $actor): array
    {
        $available = [];
        foreach (self::DATASETS as $id => $dataset) {
            try {
                $this->access->authorize($actor, $dataset['module'], ModuleCapability::View);
                $available[] = ['id' => $id, 'label' => $dataset['label'], 'module' => $dataset['module']];
            } catch (AuthorizationException|ModuleDisabled|ModuleNotFound) {
                // A missing grant or disabled module is omitted from the catalog.
            }
        }

        return $available;
    }

    public function download(User $actor, string $datasetId, string $format): StreamedResponse
    {
        $dataset = self::DATASETS[$datasetId] ?? abort(404);
        try {
            $this->access->authorize($actor, $dataset['module'], ModuleCapability::View);
            $query = $this->query($dataset, $actor);
        } catch (ModuleDisabled|ModuleNotFound) {
            abort(404, 'This module is unavailable.');
        }
        $countQuery = (clone $query)->without($dataset['eager'] ?? [])->reorder()
            ->limit(self::ROW_LIMIT + 1)
            ->toBase()
            ->select($query->getModel()->getQualifiedKeyName());
        $rowCount = DB::query()->fromSub($countQuery, 'export_rows')->count();
        if ($rowCount > self::ROW_LIMIT) {
            throw new HttpResponseException(response()->json(['message' => 'This export exceeds the 50,000 row limit.'], 422));
        }

        $filename = $datasetId.'.'.$format;
        $response = response()->streamDownload(function () use ($actor, $dataset, $query, $format, $datasetId, $rowCount): void {
            HouseholdAuditEvent::query()->create([
                'actor_user_id' => $actor->id,
                'subject_user_id' => $actor->id,
                'action' => 'data.exported',
                'details' => ['dataset' => $datasetId, 'format' => $format, 'row_count' => $rowCount],
                'created_at' => now(),
            ]);
            $stream = fopen('php://output', 'wb');
            if ($stream === false) {
                return;
            }
            $count = 0;
            if ($format === 'csv') {
                fwrite($stream, "\xEF\xBB\xBF");
                fputcsv($stream, $this->headers($dataset), ',', '"', '', "\r\n");
            } else {
                fwrite($stream, '{"dataset":'.json_encode($datasetId, JSON_THROW_ON_ERROR).',"rows":[');
            }
            foreach ($query->lazyById(500) as $record) {
                if ($count >= self::ROW_LIMIT) {
                    break;
                }
                $row = $this->row($datasetId, $dataset, $record);
                if ($format === 'csv') {
                    fputcsv($stream, array_map($this->csvCell(...), array_values($row)), ',', '"', '', "\r\n");
                } else {
                    if ($count > 0) {
                        fwrite($stream, ',');
                    }
                    fwrite($stream, json_encode($row, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                }
                $count++;
            }
            if ($format === 'json') {
                fwrite($stream, ']}');
            }
            fclose($stream);
        }, $filename, ['Content-Type' => $format === 'csv' ? 'text/csv; charset=UTF-8' : 'application/json; charset=UTF-8']);

        return $response;
    }

    /** @param array{model: class-string<Model>, module: string, columns: list<string>, relation?: string, eager?: string, parent?: class-string<Model>, private_column?: string|null, resource_visibility?: bool} $dataset
     * @return Builder<covariant Model>
     */
    private function query(array $dataset, User $actor): Builder
    {
        if ($dataset['model'] === PersonalNote::class) {
            return PersonalNote::query()->availableTo($actor)->orderBy('id');
        }

        $query = $dataset['model']::query()->orderBy('id');
        if (isset($dataset['eager'])) {
            $query->with($dataset['eager']);
        }
        if (isset($dataset['parent'])) {
            $parentQuery = $dataset['parent']::query();
            $parentQuery = $this->access->visibleResources($actor, $dataset['module'], ModuleCapability::View, $parentQuery);
            $foreignKey = $dataset['relation'] ?? throw new LogicException('Parent datasets must declare their foreign key.');
            $query->whereIn($foreignKey, $parentQuery->select('id'));
            if ($dataset['resource_visibility'] ?? false) {
                $privateColumn = array_key_exists('private_column', $dataset) ? $dataset['private_column'] : 'is_private';
                $query = $this->access->visibleResources($actor, $dataset['module'], ModuleCapability::View, $query, $privateColumn);
            }
        } else {
            $privateColumn = array_key_exists('private_column', $dataset) ? $dataset['private_column'] : 'is_private';
            $query = $this->access->visibleResources($actor, $dataset['module'], ModuleCapability::View, $query, $privateColumn);
        }

        return $query;
    }

    /** @param array{columns: list<string>, relation?: string} $dataset
     * @return array<string, mixed>
     */
    private function row(string $datasetId, array $dataset, Model $record): array
    {
        $row = [];
        foreach ($dataset['columns'] as $column) {
            $row[$column] = $record->getAttribute($column);
        }
        if ($datasetId === 'tracker_entries') {
            $row['values'] = $record->getRelation('values')->map(static fn (Model $value): array => [
                'field' => $value->getAttribute('field_label_snapshot'),
                'value' => $value->getAttribute('decimal_value') ?? $value->getAttribute('text_value') ?? $value->getAttribute('date_value') ?? $value->getAttribute('boolean_value'),
                'unit' => $value->getAttribute('unit_snapshot'),
            ])->values()->all();
        } elseif ($datasetId === 'recipes') {
            $row['ingredients'] = $record->getRelation('ingredients')->map(static fn (Model $ingredient): array => [
                'name' => $ingredient->getAttribute('name'),
                'quantity' => $ingredient->getAttribute('quantity'),
                'unit' => $ingredient->getAttribute('unit'),
                'note' => $ingredient->getAttribute('note'),
            ])->values()->all();
        }

        return $row;
    }

    /** @param array{columns: list<string>, eager?: string} $dataset
     * @return list<string>
     */
    private function headers(array $dataset): array
    {
        return array_merge($dataset['columns'], isset($dataset['eager']) && $dataset['eager'] === 'values' ? ['values'] : []);
    }

    private function csvCell(mixed $value): string
    {
        $cell = is_array($value) ? json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : (is_bool($value) ? ($value ? 'true' : 'false') : (string) ($value ?? ''));

        return preg_match('/^-?\d+(\.\d+)?$/', $cell) === 1 || preg_match('/^[=+\-@\t\r\n]/', $cell) !== 1 ? $cell : "'".$cell;
    }
}
