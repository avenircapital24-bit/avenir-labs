<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_desk_configs', function (Blueprint $table) {
            $table->id();
            $table->string('pf', 16)->unique(); // picks | invest
            $table->decimal('modal', 18, 2)->default(100000000);
            $table->decimal('buy_fee', 6, 4)->default(0.15);
            $table->decimal('sell_fee', 6, 4)->default(0.25);
            $table->decimal('cap', 6, 2)->default(20);
            $table->json('seed')->nullable();
            $table->timestamps();
        });

        Schema::create('order_desk_orders', function (Blueprint $table) {
            $table->string('id', 40)->primary();
            $table->string('pf', 16)->index(); // picks | invest
            $table->enum('side', ['B', 'S']);
            $table->string('s', 16)->index();
            $table->enum('type', ['limit', 'open'])->default('limit');
            $table->decimal('px', 14, 2);
            $table->unsignedInteger('lot');
            $table->decimal('sl', 14, 2)->nullable();
            $table->decimal('tp', 14, 2)->nullable();
            $table->date('date')->index(); // planned execution date
            $table->date('signal')->index(); // EOD signal date
            $table->string('src', 64)->default('manual');
            $table->string('note', 120)->nullable();
            $table->enum('status', ['antre', 'isi', 'batal'])->default('antre')->index();
            $table->decimal('fill_px', 14, 2)->nullable();
            $table->unsignedInteger('fill_lot')->nullable();
            $table->date('fill_date')->nullable()->index();
            $table->string('created_iso', 40);
            $table->timestamps();
        });

        Schema::create('order_desk_plans', function (Blueprint $table) {
            $table->id();
            $table->string('plan_key', 48)->unique(); // <pf>_<signal>
            $table->string('pf', 16)->index();
            $table->date('date')->index();
            $table->json('items');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_desk_plans');
        Schema::dropIfExists('order_desk_orders');
        Schema::dropIfExists('order_desk_configs');
    }
};

