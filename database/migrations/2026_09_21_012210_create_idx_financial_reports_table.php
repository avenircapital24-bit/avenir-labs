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
        Schema::create('idx_financial_reports', function (Blueprint $table) {
            $table->id();
            $table->string('ticker', 10)->index();
            $table->string('emiten_name');
            $table->string('year', 4);
            $table->string('period', 20); // e.g. 'TW1', 'TW2', 'TW3', 'Audit', 'Tahunan'
            $table->string('report_title')->nullable();
            $table->string('xlsx_file_name')->nullable();
            $table->text('xlsx_file_url')->nullable();
            $table->string('pdf_file_name')->nullable();
            $table->text('pdf_file_url')->nullable();
            $table->text('idx_source_url')->nullable();
            $table->dateTime('published_at')->nullable()->index();
            $table->boolean('is_read')->default(false)->index();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->unique(['ticker', 'year', 'period', 'xlsx_file_name'], 'idx_fin_rep_unique_entry');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('idx_financial_reports');
    }
};
