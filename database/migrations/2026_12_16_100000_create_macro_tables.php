<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('macro_calendar');
        Schema::dropIfExists('macro_series');

        Schema::create('macro_series', function (Blueprint $table) {
            $table->id();
            $table->string('series_key', 64)->index();
            $table->string('label', 120);
            $table->string('region', 16)->default('domestik')->index(); // domestik | global
            $table->string('frequency', 16)->default('daily')->index(); // daily | monthly | quarterly
            $table->string('unit', 32)->default('%');
            $table->string('period_label', 48)->nullable();
            $table->date('as_of_date')->nullable()->index();
            $table->decimal('value', 18, 4)->nullable();
            $table->decimal('previous_value', 18, 4)->nullable();
            $table->string('source', 120)->nullable();
            $table->string('status', 24)->default('unavailable'); // live | manual | unavailable
            $table->boolean('is_optional')->default(false);
            $table->string('notes', 255)->nullable();
            $table->uuid('updated_by')->nullable()->index();
            $table->timestamps();

            $table->unique(['series_key', 'as_of_date'], 'macro_series_key_date_unique');
        });

        Schema::create('macro_calendar', function (Blueprint $table) {
            $table->id();
            $table->string('region', 16)->default('domestik')->index(); // domestik | global
            $table->date('event_date')->index();
            $table->string('time_wib', 16)->nullable();
            $table->string('event_name', 160);
            $table->string('period_label', 48)->nullable();
            $table->string('impact', 16)->default('high'); // high | med | low
            $table->string('actual', 48)->nullable();
            $table->string('forecast', 48)->nullable();
            $table->string('previous', 48)->nullable();
            $table->string('source', 120);
            $table->uuid('updated_by')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('macro_calendar');
        Schema::dropIfExists('macro_series');
    }
};
