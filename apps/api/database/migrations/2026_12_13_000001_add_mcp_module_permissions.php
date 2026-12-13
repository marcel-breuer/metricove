<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->json('mcp_module_permissions')->nullable();
        });

        Schema::table('mcp_access_tokens', function (Blueprint $table): void {
            $table->json('permission_overrides')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('mcp_access_tokens', function (Blueprint $table): void {
            $table->dropColumn('permission_overrides');
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('mcp_module_permissions');
        });
    }
};
