<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mcp_activity_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('mcp_access_token_id')->constrained('mcp_access_tokens')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('tool_name', 120);
            $table->string('module', 64)->default('core');
            $table->string('type', 24);
            $table->string('result', 24);
            $table->timestamp('created_at')->useCurrent();
            $table->index(['user_id', 'created_at']);
            $table->index(['mcp_access_token_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mcp_activity_logs');
    }
};
