<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ingredients', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 180);
            $table->string('normalized_name', 180)->unique();
            $table->string('category', 80)->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
        });

        foreach (['recipe_ingredients', 'shopping_items', 'pantry_items'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->foreignId('ingredient_id')->nullable()->constrained('ingredients')->nullOnDelete();
            });
        }
        Schema::table('recipe_ingredients', function (Blueprint $table): void {
            $table->string('name', 180)->change();
        });

        foreach (['recipe_ingredients', 'shopping_items', 'pantry_items'] as $tableName) {
            DB::table($tableName)->select(['id', 'name'])->orderBy('id')->chunkById(500, function ($rows) use ($tableName): void {
                foreach ($rows as $row) {
                    $normalized = self::normalizeName((string) $row->name);
                    if ($normalized === '') {
                        continue;
                    }
                    $ingredient = DB::table('ingredients')->where('normalized_name', $normalized)->first();
                    if ($ingredient === null) {
                        $now = now();
                        $id = DB::table('ingredients')->insertGetId([
                            'name' => mb_substr(trim((string) $row->name), 0, 180),
                            'normalized_name' => $normalized,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                    } else {
                        $id = $ingredient->id;
                    }
                    DB::table($tableName)->where('id', $row->id)->update(['ingredient_id' => $id]);
                }
            });
        }
    }

    public function down(): void
    {
        foreach (['recipe_ingredients', 'shopping_items', 'pantry_items'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->dropConstrainedForeignId('ingredient_id');
            });
        }
        Schema::dropIfExists('ingredients');
    }

    private static function normalizeName(string $name): string
    {
        $name = trim($name);
        if (class_exists(Normalizer::class)) {
            $name = Normalizer::normalize($name, Normalizer::FORM_C) ?: $name;
        }

        return mb_strtolower(preg_replace('/\s+/u', ' ', $name) ?? $name);
    }
};
