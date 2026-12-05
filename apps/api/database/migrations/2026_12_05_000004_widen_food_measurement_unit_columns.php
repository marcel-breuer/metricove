<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const COLUMNS = [
        'shopping_items' => ['unit' => true],
        'pantry_items' => ['unit' => false],
        'pantry_stock_movements' => ['unit' => false],
    ];

    public function up(): void
    {
        foreach (self::COLUMNS as $tableName => $columns) {
            Schema::table($tableName, static function (Blueprint $table) use ($columns): void {
                foreach ($columns as $column => $nullable) {
                    $table->string($column, 40)->nullable($nullable)->change();
                }
            });
        }
    }

    public function down(): void
    {
        foreach (self::COLUMNS as $table => $columns) {
            foreach ($columns as $column => $nullable) {
                if (DB::table($table)->whereNotNull($column)->whereRaw("length(\"{$column}\") > 32")->exists()) {
                    throw new RuntimeException("Cannot narrow {$table}.{$column}: values longer than 32 characters exist.");
                }
            }
        }

        foreach (self::COLUMNS as $tableName => $columns) {
            Schema::table($tableName, static function (Blueprint $table) use ($columns): void {
                foreach ($columns as $column => $nullable) {
                    $table->string($column, 32)->nullable($nullable)->change();
                }
            });
        }
    }
};
