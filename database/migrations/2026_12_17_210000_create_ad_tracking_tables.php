<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ad_campaigns')) {
            Schema::create('ad_campaigns', function (Blueprint $table) {
                $table->id();
                $table->string('name', 160);
                $table->string('slot_key', 64)->index();
                $table->string('badge_text', 40)->default('Sponsor');
                $table->string('title', 200);
                $table->text('description')->nullable();
                $table->string('cta_label', 60)->default('Pelajari Selengkapnya');
                $table->string('target_url', 500);
                $table->string('image_url', 500)->nullable();
                $table->boolean('is_active')->default(true)->index();
                $table->timestamp('starts_at')->nullable();
                $table->timestamp('ends_at')->nullable();
                $table->timestamps();
            });

            DB::table('ad_campaigns')->insert([
                'name' => 'AvenirLabs Pro — Akses Riset & Terminal',
                'slot_key' => 'news_in_article',
                'badge_text' => 'Sponsor',
                'title' => 'Akses Penuh Research Desk, Terminal Emiten & Macro Monitor',
                'description' => 'Dapatkan laporan riset mendalam emiten Indonesia & AS, screener saham, dan analisis kepemilikan dalam satu platform.',
                'cta_label' => 'Lihat Paket Langganan',
                'target_url' => '/langganan',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        if (!Schema::hasTable('ad_events')) {
            Schema::create('ad_events', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('campaign_id')->nullable()->index();
                $table->string('slot_key', 64)->index();
                $table->enum('event_type', ['impression', 'viewable', 'click'])->index();
                $table->string('page_url', 500)->nullable();
                $table->string('session_hash', 64)->nullable()->index();
                $table->string('ip_hash', 64)->nullable();
                $table->string('user_agent', 255)->nullable();
                $table->timestamp('created_at')->useCurrent()->index();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ad_events');
        Schema::dropIfExists('ad_campaigns');
    }
};
