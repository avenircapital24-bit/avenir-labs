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
        Schema::create('email_blasts', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('mode')->default('custom_content'); // 'custom_content', 'brevo_template'
            $table->string('subject')->nullable();
            $table->longText('body_content')->nullable();
            $table->unsignedBigInteger('brevo_template_id')->nullable();
            $table->json('template_params')->nullable();
            $table->string('sender_name')->nullable();
            $table->string('sender_email')->nullable();
            $table->string('target_type')->default('all_users'); // 'all_users', 'subscription_status', 'role', 'custom_csv', 'manual_list'
            $table->json('target_criteria')->nullable();
            $table->unsignedInteger('total_recipients')->default(0);
            $table->unsignedInteger('sent_count')->default(0);
            $table->unsignedInteger('failed_count')->default(0);
            $table->string('status')->default('draft'); // 'draft', 'scheduled', 'processing', 'completed', 'failed', 'cancelled'
            $table->timestamp('scheduled_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('status');
            $table->index('scheduled_at');
        });

        Schema::create('email_blast_recipients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('email_blast_id')->constrained('email_blasts')->cascadeOnDelete();
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('email');
            $table->string('name')->nullable();
            $table->string('status')->default('pending'); // 'pending', 'sent', 'failed'
            $table->string('brevo_message_id')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->index(['email_blast_id', 'status']);
            $table->index('email');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('email_blast_recipients');
        Schema::dropIfExists('email_blasts');
    }
};
