<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('meal_plan_slots', function (Blueprint $table): void {
            $table->timestampTz('cooked_at')->nullable();
        });
        Schema::create('recipe_cookings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('recipe_id')->constrained()->cascadeOnDelete();
            $table->foreignId('meal_plan_slot_id')->nullable()->constrained()->nullOnDelete();
            $table->uuid('idempotency_key');
            $table->char('request_hash', 64);
            $table->text('result');
            $table->timestampsTz();
            $table->unique(['user_id', 'idempotency_key']);
        });
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE pantry_stock_movements DROP CONSTRAINT IF EXISTS pantry_stock_movements_type_check');
            DB::statement("ALTER TABLE pantry_stock_movements ADD CONSTRAINT pantry_stock_movements_type_check CHECK (movement_type IN ('initial', 'adjustment', 'cooked'))");
        }
    }

    public function down(): void
    {
        if (DB::table('pantry_stock_movements')->where('movement_type', 'cooked')->exists()) {
            throw new RuntimeException('Cannot roll back recipe cooking tracking while cooked pantry movements exist.');
        }

        Schema::dropIfExists('recipe_cookings');
        Schema::table('meal_plan_slots', function (Blueprint $table): void {
            $table->dropColumn('cooked_at');
        });
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE pantry_stock_movements DROP CONSTRAINT IF EXISTS pantry_stock_movements_type_check');
            DB::statement("ALTER TABLE pantry_stock_movements ADD CONSTRAINT pantry_stock_movements_type_check CHECK (movement_type IN ('initial', 'adjustment'))");
        }
    }
};
