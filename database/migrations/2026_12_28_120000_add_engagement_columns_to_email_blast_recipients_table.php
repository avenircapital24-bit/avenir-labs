<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('email_blast_recipients', function (Blueprint $table) {
            $table->timestamp('delivered_at')->nullable()->after('sent_at');
            $table->timestamp('opened_at')->nullable()->after('delivered_at');
            $table->timestamp('proxy_opened_at')->nullable()->after('opened_at');
            $table->timestamp('clicked_at')->nullable()->after('proxy_opened_at');
            $table->timestamp('soft_bounced_at')->nullable()->after('clicked_at');
            $table->timestamp('hard_bounced_at')->nullable()->after('soft_bounced_at');
            $table->timestamp('unsubscribed_at')->nullable()->after('hard_bounced_at');
            $table->timestamp('spam_reported_at')->nullable()->after('unsubscribed_at');
            $table->unsignedInteger('open_count')->default(0)->after('spam_reported_at');
            $table->unsignedInteger('click_count')->default(0)->after('open_count');
            $table->timestamp('last_synced_at')->nullable()->after('click_count');

            $table->index('brevo_message_id', 'ebr_brevo_message_id_idx');
        });
    }

    public function down(): void
    {
        Schema::table('email_blast_recipients', function (Blueprint $table) {
            $table->dropIndex('ebr_brevo_message_id_idx');
            $table->dropColumn([
                'delivered_at',
                'opened_at',
                'proxy_opened_at',
                'clicked_at',
                'soft_bounced_at',
                'hard_bounced_at',
                'unsubscribed_at',
                'spam_reported_at',
                'open_count',
                'click_count',
                'last_synced_at',
            ]);
        });
    }
};
