<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('ALTER TABLE shopping_list_events DROP CONSTRAINT shopping_list_events_type_check');
        DB::statement("ALTER TABLE shopping_list_events ADD CONSTRAINT shopping_list_events_type_check CHECK (event_type IN ('list_created', 'list_renamed', 'item_added', 'item_updated', 'item_checked', 'item_unchecked', 'item_deleted', 'item_reordered', 'item_added_to_pantry'))");
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        if (DB::table('shopping_list_events')->where('event_type', 'item_added_to_pantry')->exists()) {
            throw new RuntimeException('Cannot roll back the pantry receipt event while shopping history contains it.');
        }

        DB::statement('ALTER TABLE shopping_list_events DROP CONSTRAINT shopping_list_events_type_check');
        DB::statement("ALTER TABLE shopping_list_events ADD CONSTRAINT shopping_list_events_type_check CHECK (event_type IN ('list_created', 'list_renamed', 'item_added', 'item_updated', 'item_checked', 'item_unchecked', 'item_deleted', 'item_reordered'))");
    }
};
