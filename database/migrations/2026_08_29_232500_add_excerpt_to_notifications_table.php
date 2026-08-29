<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('notifications') && !Schema::hasColumn('notifications', 'excerpt')) {
            Schema::table('notifications', function (Blueprint $table) {
                $table->text('excerpt')->nullable()->after('category');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('notifications') && Schema::hasColumn('notifications', 'excerpt')) {
            Schema::table('notifications', function (Blueprint $table) {
                $table->dropColumn('excerpt');
            });
        }
    }
};
