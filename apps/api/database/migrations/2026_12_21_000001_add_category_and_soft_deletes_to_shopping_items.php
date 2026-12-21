<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const EVENT_TYPES = "'list_created', 'list_renamed', 'item_added', 'item_updated', 'item_checked', 'item_unchecked', 'item_deleted', 'item_reordered', 'item_added_to_pantry'";

    public function up(): void
    {
        Schema::table('shopping_items', function (Blueprint $table): void {
            $table->string('category', 40)->nullable();
            $table->softDeletesTz();
            $table->index(['shopping_list_id', 'category']);
            $table->index(['deleted_at', 'id']);
        });

        $this->setEventTypes(self::EVENT_TYPES.", 'item_restored'");
    }

    public function down(): void
    {
        if (DB::table('shopping_items')->whereNotNull('deleted_at')->exists()) {
            throw new RuntimeException('Restore or purge deleted shopping items before rolling back.');
        }

        DB::table('shopping_list_events')->where('event_type', 'item_restored')->update(['event_type' => 'item_updated']);
        $this->setEventTypes(self::EVENT_TYPES);
        Schema::table('shopping_items', function (Blueprint $table): void {
            $table->dropIndex(['shopping_list_id', 'category']);
            $table->dropIndex(['deleted_at', 'id']);
            $table->dropSoftDeletesTz();
            $table->dropColumn('category');
        });
    }

    private function setEventTypes(string $types): void
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE shopping_list_events DROP CONSTRAINT shopping_list_events_type_check');
            DB::statement("ALTER TABLE shopping_list_events ADD CONSTRAINT shopping_list_events_type_check CHECK (event_type IN ({$types}))");
        }
    }
};
