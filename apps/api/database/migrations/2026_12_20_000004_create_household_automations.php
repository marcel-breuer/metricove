<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('household_automations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('owner_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('name', 120);
            $table->boolean('is_private');
            $table->boolean('enabled');
            $table->string('trigger', 32);
            $table->unsignedBigInteger('subject_id');
            $table->unsignedInteger('trigger_threshold')->nullable();
            $table->string('action', 32);
            $table->unsignedBigInteger('shopping_list_id')->nullable();
            $table->string('action_text', 180)->nullable();
            $table->string('trigger_marker')->nullable();
            $table->timestamps();
            $table->index(['enabled', 'id']);
            $table->index(['owner_user_id', 'id']);
        });

        Schema::create('household_automation_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('household_automation_id')->constrained()->cascadeOnDelete();
            $table->string('result', 16);
            $table->string('error', 32)->nullable();
            $table->timestamp('ran_at');
            $table->index(['household_automation_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('household_automation_runs');
        Schema::dropIfExists('household_automations');
    }
};
