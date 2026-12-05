<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = ['finance_imported_transactions', 'finance_import_runs'];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new RuntimeException("Cannot remove non-empty {$table}; archive its rows before retrying.");
            }
        }

        foreach (self::TABLES as $table) {
            Schema::dropIfExists($table);
        }
    }

    public function down(): void
    {
        Schema::create('finance_import_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->uuid('idempotency_key');
            $table->char('fingerprint', 64);
            $table->unsignedSmallInteger('created_count');
            $table->unsignedSmallInteger('skipped_count');
            $table->timestampsTz();
            $table->unique(['user_id', 'idempotency_key'], 'finance_import_user_idempotency_unique');
        });

        Schema::create('finance_imported_transactions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('financial_transaction_id')->unique()->constrained()->cascadeOnDelete();
            $table->char('source_fingerprint', 64);
            $table->timestampsTz();
            $table->unique(['user_id', 'source_fingerprint'], 'finance_imported_user_fingerprint_unique');
        });
    }
};
