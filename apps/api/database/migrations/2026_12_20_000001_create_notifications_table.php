<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notifications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('member_id')->constrained('users')->cascadeOnDelete();
            $table->string('source', 32);
            $table->string('module', 64);
            $table->string('subject_type', 128)->nullable();
            $table->string('subject_id', 64)->nullable();
            $table->string('title_key', 160);
            $table->json('title_params')->default('{}');
            $table->string('dedupe_key', 191);
            $table->timestamp('read_at')->nullable();
            $table->timestamp('emailed_at')->nullable();
            $table->boolean('in_app')->default(true);
            $table->timestamps();
            $table->unique(['member_id', 'dedupe_key']);
            $table->index(['member_id', 'read_at', 'created_at']);
            $table->index(['module', 'subject_type', 'subject_id']);
        });
        Schema::table('users', function (Blueprint $table): void {
            $table->json('notification_preferences')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('notification_preferences'));
        Schema::dropIfExists('notifications');
    }
};
