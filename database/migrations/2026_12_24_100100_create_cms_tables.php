<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tabel pendukung dashboard admin baru.
 * - cms_actions    : tiap tindakan dari dashboard. Kunci mencegah satu tindakan diproses dua kali, sebelum dipakai untuk Urungkan.
 * - cms_reminders  : member yang sudah ditandai diingatkan untuk masa langganan tertentu.
 * - pool_approvals : honor mitra yang sudah disetujui per bulan, dikunci supaya tidak ikut berubah.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cms_actions', function (Blueprint $table) {
            $table->id();
            $table->char('user_id', 36);
            $table->string('kunci', 64);
            $table->string('nama', 60);
            $table->json('sebelum')->nullable();
            $table->timestamp('dibatalkan_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'kunci']);
        });

        Schema::create('cms_reminders', function (Blueprint $table) {
            $table->id();
            $table->char('user_id', 36);
            $table->dateTime('untuk_masa')->nullable();
            $table->char('oleh', 36)->nullable();
            $table->timestamps();
            $table->index(['user_id', 'untuk_masa']);
        });

        Schema::create('pool_approvals', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('period_year');
            $table->unsignedTinyInteger('period_month');
            $table->decimal('total', 15, 2);
            $table->json('rows');
            $table->char('approved_by', 36)->nullable();
            $table->timestamps();
            $table->unique(['period_year', 'period_month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pool_approvals');
        Schema::dropIfExists('cms_reminders');
        Schema::dropIfExists('cms_actions');
    }
};
