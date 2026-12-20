<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mcp_access_tokens', function (Blueprint $table): void {
            $table->string('tool_profile', 16)->default('full');
        });
    }

    public function down(): void
    {
        Schema::table('mcp_access_tokens', function (Blueprint $table): void {
            $table->dropColumn('tool_profile');
        });
    }
};
