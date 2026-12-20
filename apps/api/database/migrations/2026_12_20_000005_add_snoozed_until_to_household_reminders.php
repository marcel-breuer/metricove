<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('household_reminders', function (Blueprint $table): void {
            $table->timestamp('snoozed_until')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('household_reminders', function (Blueprint $table): void {
            $table->dropIndex(['snoozed_until']);
            $table->dropColumn('snoozed_until');
        });
    }
};
