<?php

namespace App\Services\Settings;

use App\Models\HouseholdAuditEvent;
use App\Models\HouseholdSettings;
use App\Models\MeasurementUnit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MeasurementUnitSettings
{
    public const DEFAULTS = ['g', 'kg', 'pf', 'dag', 'ml', 'cl', 'dl', 'l', 'tsp', 'tbsp', 'cup', 'oz', 'fl_oz', 'lb'];

    /** @return list<string> */
    public function current(): array
    {
        return MeasurementUnit::query()->orderBy('position')->orderBy('key')->pluck('key')->all();
    }

    /** @return array{units: list<string>, in_use_counts: array<string, int>, is_default: bool} */
    public function forAdmin(): array
    {
        $units = $this->current();
        $counts = DB::table('recipe_ingredients')
            ->select('unit', DB::raw('COUNT(*) AS aggregate'))
            ->whereIn('unit', $units)
            ->groupBy('unit')
            ->pluck('aggregate', 'unit')
            ->map(static fn (mixed $count): int => (int) $count)
            ->all();

        return ['units' => $units, 'in_use_counts' => $counts, 'is_default' => $units === self::DEFAULTS];
    }

    /** @param list<string>|null $units */
    public function update(User $actor, ?array $units): void
    {
        $units ??= self::DEFAULTS;

        DB::transaction(function () use ($actor, $units): void {
            HouseholdSettings::query()->whereKey(1)->lockForUpdate()->firstOrFail();
            $currentActor = User::query()->whereKey($actor->id)->lockForUpdate()->first();
            abort_unless($currentActor instanceof User && $currentActor->is_active && $currentActor->is_admin, 403);

            $existing = MeasurementUnit::query()->lockForUpdate()->pluck('key')->all();
            $removed = array_values(array_diff($existing, $units));
            foreach ($removed as $key) {
                $count = DB::table('recipe_ingredients')->where('unit', $key)->count();
                if ($count > 0) {
                    throw ValidationException::withMessages([
                        'units' => "Unit {$key} is used by {$count} recipe ingredients.",
                    ]);
                }
            }

            MeasurementUnit::query()->whereIn('key', $removed)->delete();
            foreach ($units as $position => $key) {
                $unit = MeasurementUnit::query()->find($key) ?? new MeasurementUnit(['key' => $key]);
                $unit->position = $position;
                $unit->save();
            }

            HouseholdAuditEvent::query()->create([
                'actor_user_id' => $currentActor->id,
                'subject_user_id' => $currentActor->id,
                'action' => 'household.measurement_units_changed',
                'details' => ['unit_count' => count($units)],
                'created_at' => now(),
            ]);
        }, 3);
    }
}
