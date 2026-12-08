<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pantry_items', function (Blueprint $table): void {
            $table->decimal('min_quantity', 14, 3)->nullable();
        });

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE pantry_items ADD CONSTRAINT pantry_items_min_quantity_check CHECK (min_quantity IS NULL OR min_quantity >= 0)');
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE pantry_items DROP CONSTRAINT pantry_items_min_quantity_check');
        }

        Schema::table('pantry_items', function (Blueprint $table): void {
            $table->dropColumn('min_quantity');
        });
    }
};
