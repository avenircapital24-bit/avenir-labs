<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sector_prices', function (Blueprint $table) {
            $table->id();
            $table->date('date')->index();
            $table->string('sector_code', 20)->index();
            $table->string('sector_name', 100)->index();
            $table->decimal('close', 15, 4)->default(0);
            $table->decimal('open', 15, 4)->nullable();
            $table->decimal('high', 15, 4)->nullable();
            $table->decimal('low', 15, 4)->nullable();
            $table->decimal('volume', 20, 2)->nullable();
            $table->decimal('change_pct', 8, 4)->nullable();
            $table->string('source', 50)->default('investing_csv');
            $table->timestamps();

            $table->unique(['date', 'sector_name'], 'sp_date_sector_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sector_prices');
    }
};
