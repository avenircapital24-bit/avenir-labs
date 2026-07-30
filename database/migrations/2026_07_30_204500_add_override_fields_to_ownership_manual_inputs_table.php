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
        Schema::table('ownership_manual_inputs', function (Blueprint $table) {
            $table->string('ubo')->nullable()->after('ticker');
            $table->decimal('ubo_pct', 8, 2)->nullable()->after('ubo');
            $table->string('group_override')->nullable()->after('ubo_pct');
            $table->text('ubo_source')->nullable()->after('group_override');
            $table->text('note')->nullable()->after('ubo_source');
            $table->string('pdf_path')->nullable()->after('shareholder_image_path');
            $table->string('pdf_name')->nullable()->after('pdf_path');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('ownership_manual_inputs', function (Blueprint $table) {
            $table->dropColumn(['ubo', 'ubo_pct', 'group_override', 'ubo_source', 'note', 'pdf_path', 'pdf_name']);
        });
    }
};
