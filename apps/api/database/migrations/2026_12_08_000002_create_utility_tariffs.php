<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('utility_tariffs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('utility_meter_id')->constrained('utility_meters')->cascadeOnDelete();
            $table->date('valid_from');
            $table->decimal('unit_price', 20, 6);
            $table->decimal('base_fee_monthly', 20, 2)->nullable();
            $table->decimal('advance_payment_monthly', 20, 2)->nullable();
            $table->text('note')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->timestampsTz();
            $table->unique(['utility_meter_id', 'valid_from']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('utility_tariffs');
    }
};
