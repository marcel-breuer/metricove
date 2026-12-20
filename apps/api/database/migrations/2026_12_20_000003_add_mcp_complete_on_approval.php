<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mcp_access_tokens', function (Blueprint $table): void {
            $table->boolean('complete_on_approval')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('mcp_access_tokens', function (Blueprint $table): void {
            $table->dropColumn('complete_on_approval');
        });
    }
};
