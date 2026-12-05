<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const DEFAULTS = ['g', 'kg', 'pf', 'dag', 'ml', 'cl', 'dl', 'l', 'tsp', 'tbsp', 'cup', 'oz', 'fl_oz', 'lb'];

    public function up(): void
    {
        Schema::create('measurement_units', function (Blueprint $table): void {
            $table->string('key', 40)->primary();
            $table->unsignedInteger('position');
            $table->timestampsTz();
        });
        DB::statement('CREATE UNIQUE INDEX measurement_units_lower_key_unique ON measurement_units (lower("key"))');

        $now = now();
        DB::table('measurement_units')->insert(array_map(
            static fn (string $key, int $position): array => [
                'key' => $key,
                'position' => $position,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            self::DEFAULTS,
            array_keys(self::DEFAULTS),
        ));

        $known = array_fill_keys(array_map(mb_strtolower(...), self::DEFAULTS), true);
        $custom = [];

        if (Schema::hasColumn('users', 'recipe_units')) {
            foreach (DB::table('users')->orderBy('id')->get(['id', 'recipe_units']) as $user) {
                $legacyUnits = $user->recipe_units === null
                    ? []
                    : json_decode($user->recipe_units, true, 512, JSON_THROW_ON_ERROR);
                if (! is_array($legacyUnits) || ! array_is_list($legacyUnits)) {
                    throw new RuntimeException("Legacy recipe units for user {$user->id} are not a JSON list.");
                }

                foreach ($legacyUnits as $unit) {
                    if (! is_string($unit) || ($unit = trim($unit)) === '') {
                        continue;
                    }

                    if (mb_strlen($unit) > 40) {
                        throw new RuntimeException("Legacy recipe unit for user {$user->id} exceeds 40 characters.");
                    }

                    $normalized = mb_strtolower($unit);
                    if (! isset($known[$normalized])) {
                        $known[$normalized] = true;
                        $custom[] = $unit;
                    }
                }
            }
        }

        foreach (DB::table('recipe_ingredients')->whereNotNull('unit')->orderBy('id')->pluck('unit') as $unit) {
            $unit = trim($unit);
            if ($unit === '') {
                continue;
            }

            if (mb_strlen($unit) > 40) {
                throw new RuntimeException('Legacy recipe ingredient unit exceeds 40 characters.');
            }

            $normalized = mb_strtolower($unit);
            if (! isset($known[$normalized])) {
                $known[$normalized] = true;
                $custom[] = $unit;
            }
        }

        if ($custom !== []) {
            DB::table('measurement_units')->insert(array_map(
                static fn (string $key, int $position): array => [
                    'key' => $key,
                    'position' => count(self::DEFAULTS) + $position,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                $custom,
                array_keys($custom),
            ));
        }

        if (Schema::hasColumn('users', 'recipe_units')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->dropColumn('recipe_units');
            });
        }
    }

    public function down(): void
    {
        $units = DB::table('measurement_units')->orderBy('position')->orderBy('key')->pluck('key')->all();
        // Rollback gives every user the current shared list because distinct personal lists no longer exist.
        Schema::table('users', function (Blueprint $table): void {
            $table->json('recipe_units')->nullable();
        });
        DB::table('users')->update(['recipe_units' => json_encode($units)]);
        Schema::dropIfExists('measurement_units');
    }
};
