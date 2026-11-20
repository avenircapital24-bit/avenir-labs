<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fs_source_documents', function (Blueprint $table) {
            $table->id();
            $table->string('kode', 16)->index();
            $table->char('sha256', 64)->unique();
            $table->string('original_filename');
            $table->string('storage_uri');
            $table->unsignedBigInteger('file_size')->default(0);
            $table->string('doc_status', 32)->default('UPLOADED');
            $table->unsignedBigInteger('uploaded_by')->nullable();
            $table->json('audit_log')->nullable();
            $table->timestamps();
        });

        Schema::create('fs_filings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('source_document_id')->constrained('fs_source_documents')->cascadeOnDelete();
            $table->string('kode', 16);
            $table->unsignedSmallInteger('fiscal_year');
            $table->string('quarter', 8); // Q1, Q2, Q3, FY
            $table->date('period_start')->nullable();
            $table->date('period_end');
            $table->string('currency', 16)->default('IDR');
            $table->unsignedBigInteger('raw_scale')->default(1);
            $table->string('audit_status', 24)->default('UNKNOWN'); // AUDITED | UNAUDITED | UNKNOWN
            $table->string('consolidation', 24)->default('CONSOLIDATED'); // CONSOLIDATED | PARENT_ONLY | UNKNOWN
            $table->unsignedInteger('version_no')->default(1);
            $table->string('status', 24)->default('PENDING_REVIEW'); // PENDING_REVIEW | APPROVED | PUBLISHED | REJECTED
            $table->boolean('is_current_published')->default(false);
            $table->json('metadata_json')->nullable();
            $table->timestamps();

            $table->index(['kode', 'fiscal_year', 'quarter', 'status'], 'idx_fs_filings_lookup');
            $table->index(['kode', 'is_current_published'], 'idx_fs_filings_published');
        });

        Schema::create('fs_filing_sheets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('filing_id')->constrained('fs_filings')->cascadeOnDelete();
            $table->string('statement_type', 24); // balance | income | cashflow
            $table->string('sheet_name', 64);
            $table->string('worksheet_path', 128);
            $table->boolean('chosen')->default(false);
            $table->unsignedInteger('numeric_fact_count')->default(0);
            $table->string('parse_status', 24)->default('PARSED'); // PARSED | PENDING_REVIEW | REJECTED
            $table->timestamps();

            $table->index(['filing_id', 'statement_type', 'chosen'], 'idx_fs_sheets_chosen');
        });

        Schema::create('fs_account_identities', function (Blueprint $table) {
            $table->id();
            $table->string('kode', 16);
            $table->string('statement_type', 24);
            $table->string('stable_key', 128);
            $table->string('taxonomy_ref', 128)->nullable();
            $table->string('display_label_id');
            $table->string('display_label_en')->nullable();
            $table->string('status', 24)->default('APPROVED'); // PENDING_REVIEW | APPROVED
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();

            $table->unique(['kode', 'statement_type', 'stable_key'], 'uniq_fs_account_identity');
        });

        Schema::create('fs_source_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('filing_sheet_id')->constrained('fs_filing_sheets')->cascadeOnDelete();
            $table->unsignedInteger('source_row');
            $table->unsignedInteger('source_order');
            $table->string('original_label_id', 512);
            $table->string('original_label_en', 512)->nullable();
            $table->string('line_role', 24)->default('DETAIL'); // DETAIL | TOTAL | HEADING | EPS | OTHER
            $table->unsignedTinyInteger('raw_indent')->default(0);
            $table->unsignedBigInteger('parent_line_id')->nullable();
            $table->foreignId('account_identity_id')->nullable()->constrained('fs_account_identities')->nullOnDelete();
            $table->timestamps();

            $table->unique(['filing_sheet_id', 'source_row'], 'uniq_fs_sheet_row');
            $table->index(['filing_sheet_id', 'source_order'], 'idx_fs_sheet_order');
        });

        Schema::create('fs_fact_values', function (Blueprint $table) {
            $table->id();
            $table->foreignId('source_line_id')->constrained('fs_source_lines')->cascadeOnDelete();
            $table->string('period_key', 24); // e.g. 2026-Q1, 2022-FY
            $table->date('period_start')->nullable();
            $table->date('period_end');
            $table->string('period_kind', 16); // INSTANT | DURATION
            $table->string('period_basis', 24); // REPORTED_YTD | REPORTED_FY | REPORTED_INSTANT | DERIVED_QUARTER
            $table->boolean('is_comparative')->default(false);
            $table->string('source_cell', 32); // e.g. 1210000!B43
            $table->string('raw_cell_type', 24)->default('numeric'); // numeric | empty | string | formula | error
            $table->decimal('raw_numeric', 32, 8)->nullable();
            $table->decimal('normalized_numeric', 38, 8)->nullable();
            $table->string('unit_family', 24)->default('MONETARY'); // MONETARY | EPS | SHARES | PERCENT
            $table->decimal('source_scale', 24, 8)->default(1);
            $table->string('fact_status', 24)->default('VALID'); // VALID | EXPLICIT_ZERO | NULL_EMPTY | ERROR
            $table->timestamps();

            $table->unique(['source_line_id', 'period_key', 'source_cell'], 'uniq_fs_fact_cell');
            $table->index(['period_key', 'period_basis'], 'idx_fs_fact_period');
        });

        Schema::create('fs_review_events', function (Blueprint $table) {
            $table->id();
            $table->string('object_type', 48);
            $table->unsignedBigInteger('object_id');
            $table->string('action', 48);
            $table->unsignedBigInteger('reviewer_id')->nullable();
            $table->json('before_json')->nullable();
            $table->json('after_json')->nullable();
            $table->text('reason')->nullable();
            $table->timestamps();

            $table->index(['object_type', 'object_id'], 'idx_fs_review_object');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fs_review_events');
        Schema::dropIfExists('fs_fact_values');
        Schema::dropIfExists('fs_source_lines');
        Schema::dropIfExists('fs_account_identities');
        Schema::dropIfExists('fs_filing_sheets');
        Schema::dropIfExists('fs_filings');
        Schema::dropIfExists('fs_source_documents');
    }
};

