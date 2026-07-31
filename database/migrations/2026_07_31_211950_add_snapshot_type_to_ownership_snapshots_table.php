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
        Schema::table('ownership_snapshots', function (Blueprint $table) {
            $table->string('snapshot_type', 50)->nullable()->default('Harian (≥5%)')->after('period_date');
            $table->text('files_summary')->nullable()->after('snapshot_type');
        });
    }

    public function down(): void
    {
        Schema::table('ownership_snapshots', function (Blueprint $table) {
            $table->dropColumn(['snapshot_type', 'files_summary']);
        });
    }
};
