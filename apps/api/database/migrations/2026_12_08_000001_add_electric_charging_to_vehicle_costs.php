<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vehicle_costs', function (Blueprint $table): void {
            $table->decimal('charging_kwh', 14, 3)->nullable();
            $table->decimal('charging_unit_price', 14, 4)->nullable();
            $table->decimal('charging_odometer_value', 20, 3)->nullable();
            $table->string('charging_charger_type', 8)->nullable();
            $table->unsignedTinyInteger('charging_start_soc')->nullable();
            $table->unsignedTinyInteger('charging_end_soc')->nullable();
            $table->boolean('charging_full_charge')->default(false);
            $table->string('charging_location', 160)->nullable();
            $table->string('external_session_id', 160)->nullable();
            $table->unique(['vehicle_id', 'external_session_id']);
        });

        Schema::table('receipt_documents', function (Blueprint $table): void {
            $table->decimal('charging_kwh', 14, 3)->nullable();
            $table->decimal('charging_unit_price', 14, 4)->nullable();
            $table->decimal('charging_odometer_value', 20, 3)->nullable();
            $table->string('charging_charger_type', 8)->nullable();
            $table->unsignedTinyInteger('charging_start_soc')->nullable();
            $table->unsignedTinyInteger('charging_end_soc')->nullable();
            $table->boolean('charging_full_charge')->default(false);
        });

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE vehicle_costs ADD CONSTRAINT vehicle_costs_charging_category_check CHECK ((category = 'charging') OR (charging_kwh IS NULL AND charging_unit_price IS NULL AND charging_odometer_value IS NULL AND charging_charger_type IS NULL AND charging_start_soc IS NULL AND charging_end_soc IS NULL AND NOT charging_full_charge AND charging_location IS NULL AND external_session_id IS NULL))");
            DB::statement("ALTER TABLE vehicle_costs ADD CONSTRAINT vehicle_costs_charging_values_check CHECK ((charging_kwh IS NULL OR charging_kwh > 0) AND (charging_unit_price IS NULL OR charging_unit_price > 0) AND (charging_odometer_value IS NULL OR charging_odometer_value >= 0) AND (charging_charger_type IS NULL OR charging_charger_type IN ('home', 'ac', 'dc')) AND (charging_start_soc IS NULL OR charging_start_soc BETWEEN 0 AND 100) AND (charging_end_soc IS NULL OR charging_end_soc BETWEEN 0 AND 100))");
            DB::statement("ALTER TABLE vehicle_costs ADD CONSTRAINT vehicle_costs_charging_full_check CHECK (NOT charging_full_charge OR (category = 'charging' AND charging_kwh IS NOT NULL AND charging_odometer_value IS NOT NULL))");
            DB::statement("ALTER TABLE receipt_documents ADD CONSTRAINT receipt_documents_charging_values_check CHECK ((charging_kwh IS NULL OR charging_kwh > 0) AND (charging_unit_price IS NULL OR charging_unit_price > 0) AND (charging_odometer_value IS NULL OR charging_odometer_value >= 0) AND (charging_charger_type IS NULL OR charging_charger_type IN ('home', 'ac', 'dc')) AND (charging_start_soc IS NULL OR charging_start_soc BETWEEN 0 AND 100) AND (charging_end_soc IS NULL OR charging_end_soc BETWEEN 0 AND 100))");
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE vehicle_costs DROP CONSTRAINT IF EXISTS vehicle_costs_charging_category_check');
            DB::statement('ALTER TABLE vehicle_costs DROP CONSTRAINT IF EXISTS vehicle_costs_charging_values_check');
            DB::statement('ALTER TABLE vehicle_costs DROP CONSTRAINT IF EXISTS vehicle_costs_charging_full_check');
            DB::statement('ALTER TABLE receipt_documents DROP CONSTRAINT IF EXISTS receipt_documents_charging_values_check');
        }

        Schema::table('vehicle_costs', function (Blueprint $table): void {
            $table->dropUnique(['vehicle_id', 'external_session_id']);
            $table->dropColumn(['charging_kwh', 'charging_unit_price', 'charging_odometer_value', 'charging_charger_type', 'charging_start_soc', 'charging_end_soc', 'charging_full_charge', 'charging_location', 'external_session_id']);
        });
        Schema::table('receipt_documents', function (Blueprint $table): void {
            $table->dropColumn(['charging_kwh', 'charging_unit_price', 'charging_odometer_value', 'charging_charger_type', 'charging_start_soc', 'charging_end_soc', 'charging_full_charge']);
        });
    }
};
