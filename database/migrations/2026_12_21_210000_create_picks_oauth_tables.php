<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('picks_oauth_grants', function (Blueprint $table) {
            $table->id();
            $table->string('owner_id');
            $table->string('binding', 64);
            $table->string('code_hash', 64)->nullable()->unique();
            $table->string('challenge', 43);
            $table->unsignedBigInteger('code_expires');
            $table->string('current_refresh', 64)->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
        });
        Schema::create('picks_oauth_tokens', function (Blueprint $table) {
            $table->string('hash', 64)->primary();
            $table->foreignId('grant_id')->constrained('picks_oauth_grants')->cascadeOnDelete();
            $table->unsignedBigInteger('expires')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('picks_oauth_tokens');
        Schema::dropIfExists('picks_oauth_grants');
    }
};