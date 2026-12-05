<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class FinanceImportStorageCleanupTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('finance_imported_transactions');
        Schema::dropIfExists('finance_import_runs');
        Schema::create('finance_import_runs', static function (Blueprint $table): void {
            $table->id();
        });
        Schema::create('finance_imported_transactions', static function (Blueprint $table): void {
            $table->id();
        });
    }

    public function test_it_removes_empty_finance_import_tables(): void
    {
        $migration = require __DIR__.'/../../database/migrations/2026_12_05_000001_remove_unused_finance_import_tables.php';
        $migration->up();

        $this->assertFalse(Schema::hasTable('finance_import_runs'));
        $this->assertFalse(Schema::hasTable('finance_imported_transactions'));
    }

    public function test_it_keeps_all_legacy_import_rows_when_cleanup_cannot_safely_proceed(): void
    {
        DB::table('finance_imported_transactions')->insert(['id' => 17]);
        $migration = require __DIR__.'/../../database/migrations/2026_12_05_000001_remove_unused_finance_import_tables.php';

        try {
            $migration->up();
            $this->fail('A non-empty table must stop the cleanup.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('archive its rows', $exception->getMessage());
        }

        $this->assertDatabaseCount('finance_imported_transactions', 1);
        $this->assertTrue(Schema::hasTable('finance_import_runs'));
    }
}
