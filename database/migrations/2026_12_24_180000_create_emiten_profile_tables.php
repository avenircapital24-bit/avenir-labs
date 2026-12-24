<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('emiten_profiles', function (Blueprint $table) {
            $table->string('code', 10)->primary();
            $table->text('summary')->nullable();
            $table->json('facts');
            $table->json('sources');
            $table->json('missing');
            $table->string('assets_unit', 30)->nullable();
            $table->date('as_of');
            $table->date('checked_at');
            $table->timestamps();
        });

        Schema::create('emiten_profile_people', function (Blueprint $table) {
            $table->id();
            $table->string('code', 10)->index();
            $table->string('body', 20); // direksi, komisaris, komite_audit, sekretaris
            $table->string('name');
            $table->string('position');
            $table->boolean('is_independent')->nullable();
            $table->string('basis')->nullable();
            $table->string('source_id', 20);
            $table->string('source_page', 30);
            $table->unsignedSmallInteger('sort');
        });

        Schema::create('emiten_profile_entities', function (Blueprint $table) {
            $table->id();
            $table->string('code', 10)->index();
            $table->string('kind', 20); // anak_usaha, asosiasi, ventura_bersama
            $table->string('relation', 20)->nullable(); // langsung, tidak_langsung
            $table->string('name');
            $table->string('activity')->nullable();
            $table->string('domicile')->nullable();
            $table->string('commercial_since', 20)->nullable();
            $table->decimal('ownership_pct', 7, 4)->nullable();
            $table->decimal('total_assets', 24, 2)->nullable();
            $table->string('status', 10)->default('aktif'); // aktif, dilepas
            $table->string('note')->nullable();
            $table->string('source_id', 20);
            $table->string('source_page', 30);
            $table->unsignedSmallInteger('sort');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('emiten_profile_entities');
        Schema::dropIfExists('emiten_profile_people');
        Schema::dropIfExists('emiten_profiles');
    }
};
