<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mitra_evaluation_batches', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('partner_id')->constrained('partners')->cascadeOnDelete();
            $table->string('period_month', 7);
            $table->decimal('amount', 15, 2)->default(0);
            $table->string('status')->default('Rollover');
            $table->string('transfer_reference')->nullable();
            $table->text('proof_url')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->text('admin_notes')->nullable();
            $table->timestamps();
        });

        Schema::create('mitra_evaluations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('partner_id')->constrained('partners')->cascadeOnDelete();
            $table->string('content_type');
            $table->unsignedBigInteger('content_id');
            $table->string('title');
            $table->timestamp('published_at')->nullable();
            $table->text('publication_url')->nullable();
            $table->decimal('accuracy_score', 5, 2)->nullable();
            $table->decimal('analysis_score', 5, 2)->nullable();
            $table->decimal('originality_score', 5, 2)->nullable();
            $table->decimal('presentation_score', 5, 2)->nullable();
            $table->unsignedTinyInteger('final_score')->nullable();
            $table->string('qc_status')->default('draft');
            $table->boolean('quality_gate_pass')->default(true);
            $table->text('strength')->nullable();
            $table->text('improvement')->nullable();
            $table->decimal('approved_honor', 15, 2)->default(0);
            $table->timestamp('approved_at')->nullable();
            $table->uuid('batch_id')->nullable();
            $table->timestamp('date_received')->nullable();
            $table->timestamps();

            $table->unique(['partner_id', 'content_type', 'content_id']);
            $table->index(['partner_id', 'published_at']);
            $table->foreign('batch_id')->references('id')->on('mitra_evaluation_batches')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mitra_evaluations');
        Schema::dropIfExists('mitra_evaluation_batches');
    }
};
