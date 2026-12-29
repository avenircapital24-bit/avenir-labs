<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_submissions', function (Blueprint $table) {
            $table->string('utm_source', 100)->nullable()->after('user_nama');
            $table->string('utm_medium', 100)->nullable()->after('utm_source');
            $table->string('utm_campaign', 150)->nullable()->after('utm_medium');
            $table->unsignedBigInteger('email_blast_id')->nullable()->after('utm_campaign');

            $table->index('email_blast_id', 'ps_email_blast_id_idx');
            $table->index('utm_campaign', 'ps_utm_campaign_idx');
        });
    }

    public function down(): void
    {
        Schema::table('payment_submissions', function (Blueprint $table) {
            $table->dropIndex('ps_email_blast_id_idx');
            $table->dropIndex('ps_utm_campaign_idx');
            $table->dropColumn(['utm_source', 'utm_medium', 'utm_campaign', 'email_blast_id']);
        });
    }
};
