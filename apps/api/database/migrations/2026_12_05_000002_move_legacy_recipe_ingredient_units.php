<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            Schema::table('recipe_ingredients', static function (Blueprint $table): void {
                $table->string('note', 255)->nullable()->change();
            });

            $units = DB::table('measurement_units')->pluck('key')->mapWithKeys(
                static fn (string $key): array => [mb_strtolower($key) => $key],
            )->all();

            if (DB::connection()->getDriverName() === 'pgsql') {
                DB::statement('ALTER TABLE recipe_ingredients DROP CONSTRAINT IF EXISTS recipe_ingredients_quantity_unit_check');
            }

            $ingredients = DB::table('recipe_ingredients')
                ->join('recipes', 'recipes.id', '=', 'recipe_ingredients.recipe_id')
                ->leftJoin('users as recipe_owner', DB::raw('recipe_owner.id'), '=', DB::raw('COALESCE(recipes.owner_user_id, recipes.created_by_user_id)'))
                ->whereNotNull('recipe_ingredients.unit')
                ->whereRaw("TRIM(recipe_ingredients.unit) <> ''")
                ->select('recipe_ingredients.id as ingredient_id', 'recipe_ingredients.unit', 'recipe_ingredients.note', 'recipe_owner.language')
                ->orderBy('recipe_ingredients.id');

            $ingredients->chunkById(200, static function ($rows) use ($units): void {
                foreach ($rows as $ingredient) {
                    $canonicalUnit = $units[mb_strtolower(trim($ingredient->unit))] ?? null;
                    if ($canonicalUnit !== null) {
                        if ($ingredient->unit !== $canonicalUnit) {
                            DB::table('recipe_ingredients')->where('id', $ingredient->ingredient_id)->update(['unit' => $canonicalUnit]);
                        }

                        continue;
                    }

                    $language = $ingredient->language === 'de' ? 'de' : 'en';
                    $oldUnit = match (mb_strtolower($ingredient->unit)) {
                        'piece', 'pc', 'stk.' => $language === 'de' ? 'Stk.' : 'pc',
                        'bunch' => $language === 'de' ? 'Bund' : 'bunch',
                        default => $ingredient->unit,
                    };
                    $marker = ($language === 'de' ? 'Einheit prüfen: ' : 'Check unit: ').$oldUnit;
                    $separator = $ingredient->note !== null && $ingredient->note !== '' ? ' · ' : '';
                    $existing = $ingredient->note !== null && $ingredient->note !== '' ? $ingredient->note : '';
                    $note = $existing.$separator.$marker;
                    if (mb_strlen($note) > 255) {
                        throw new RuntimeException('Legacy ingredient note exceeds the safe expanded note length; migration aborted without truncating data.');
                    }

                    DB::table('recipe_ingredients')->where('id', $ingredient->ingredient_id)->update([
                        'unit' => null,
                        'note' => $note,
                    ]);
                }
            }, 'recipe_ingredients.id', 'ingredient_id');
        });
    }

    public function down(): void
    {
        // This is one-way: moved units cannot be split from notes reliably; canonicalized keys remain valid.
    }
};
