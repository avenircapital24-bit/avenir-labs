<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('website_page_views', function (Blueprint $table) {
            $table->id();
            $table->string('url', 500)->index();
            $table->string('route_name')->nullable()->index();
            $table->string('ip_address', 45)->nullable()->index();
            $table->text('user_agent')->nullable();
            $table->uuid('user_id')->nullable()->index();
            $table->boolean('is_unique')->default(false);
            $table->timestamps();

            $table->index(['created_at', 'is_unique']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('website_page_views');
    }
};
