<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Masa akses mitra dicabut lalu diaktifkan lagi. Tayangan di masa itu tidak ikut honor. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('partner_access_gaps', function (Blueprint $table) {
            $table->id();
            $table->char('user_id', 36)->index();
            $table->dateTime('revoked_at');
            $table->dateTime('restored_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('partner_access_gaps');
    }
};
