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
        Schema::table('research', function (Blueprint $table) {
            if (!Schema::hasColumn('research', 'status')) {
                $table->string('status')->default('published')->after('is_premium');
            }
            if (!Schema::hasColumn('research', 'rejection_reason')) {
                $table->text('rejection_reason')->nullable()->after('status');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('research', function (Blueprint $table) {
            if (Schema::hasColumn('research', 'status')) {
                $table->dropColumn('status');
            }
            if (Schema::hasColumn('research', 'rejection_reason')) {
                $table->dropColumn('rejection_reason');
            }
        });
    }
};
