<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('foreign_flow_daily', function (Blueprint $table) {
            $table->id();
            $table->date('date')->index();
            $table->string('kode', 10)->index();
            $table->float('foreign_buy', 20, 2)->default(0);
            $table->float('foreign_sell', 20, 2)->default(0);
            $table->float('foreign_net', 20, 2)->virtualAs('foreign_buy - foreign_sell');
            $table->string('source', 50)->default('ringkasan_saham');
            $table->timestamps();

            $table->unique(['date', 'kode'], 'ffd_date_kode_unique');
            $table->index(['date', DB::raw('foreign_net')], 'ffd_date_net_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('foreign_flow_daily');
    }
};
