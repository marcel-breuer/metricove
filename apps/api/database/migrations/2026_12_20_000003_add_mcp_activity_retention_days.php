<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('household_settings', function (Blueprint $table): void {
            $table->unsignedSmallInteger('mcp_activity_retention_days')->default(90);
        });
    }

    public function down(): void
    {
        Schema::table('household_settings', function (Blueprint $table): void {
            $table->dropColumn('mcp_activity_retention_days');
        });
    }
};
