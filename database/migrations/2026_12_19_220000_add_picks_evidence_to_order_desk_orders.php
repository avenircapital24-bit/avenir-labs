<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('order_desk_orders', fn (Blueprint $table) => $table->json('picks_evidence')->nullable());
    }

    public function down(): void
    {
        Schema::table('order_desk_orders', fn (Blueprint $table) => $table->dropColumn('picks_evidence'));
    }
};