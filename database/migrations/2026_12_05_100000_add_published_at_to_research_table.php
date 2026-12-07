<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('research', function (Blueprint $table) {
            if (! Schema::hasColumn('research', 'published_at')) {
                $table->timestamp('published_at')->nullable()->after('status');
                $table->index('published_at');
            }
        });

        DB::table('research')
            ->whereIn('status', ['published', 'approved'])
            ->whereNull('published_at')
            ->orderBy('id')
            ->eachById(function ($research) {
                $publishedAt = $research->updated_at ?: $research->created_at;

                DB::table('research')
                    ->where('id', $research->id)
                    ->update(['published_at' => $publishedAt]);
            }, 100);
    }

    public function down(): void
    {
        Schema::table('research', function (Blueprint $table) {
            if (Schema::hasColumn('research', 'published_at')) {
                $table->dropIndex(['published_at']);
                $table->dropColumn('published_at');
            }
        });
    }
};
