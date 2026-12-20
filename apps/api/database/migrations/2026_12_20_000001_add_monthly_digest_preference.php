<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->boolean('monthly_digest_enabled')->default(false);
        });
        Schema::create('analytics_digest_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('period', 7);
            $table->timestampTz('sent_at');
            $table->unique(['user_id', 'period']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('analytics_digest_deliveries');
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('monthly_digest_enabled');
        });
    }
};
