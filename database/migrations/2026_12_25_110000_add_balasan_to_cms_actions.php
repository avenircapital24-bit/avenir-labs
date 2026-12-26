<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Jawaban tiap tindakan disimpan, supaya permintaan yang dikirim ulang karena koneksi putus mendapat jawaban yang sama. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cms_actions', fn (Blueprint $t) => $t->json('balasan')->nullable()->after('sebelum'));
    }

    public function down(): void
    {
        Schema::table('cms_actions', fn (Blueprint $t) => $t->dropColumn('balasan'));
    }
};
