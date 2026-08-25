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
        $tables = ['articles', 'news', 'research'];

        foreach ($tables as $tableName) {
            if (Schema::hasTable($tableName)) {
                Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                    if (!Schema::hasColumn($tableName, 'seo_title')) {
                        $table->string('seo_title')->nullable()->after('title');
                    }
                    if (!Schema::hasColumn($tableName, 'meta_description')) {
                        $table->text('meta_description')->nullable();
                    }
                    if (!Schema::hasColumn($tableName, 'seo_keywords')) {
                        $table->string('seo_keywords')->nullable();
                    }
                    if (!Schema::hasColumn($tableName, 'canonical_url')) {
                        $table->string('canonical_url', 500)->nullable();
                    }
                    if (!Schema::hasColumn($tableName, 'og_title')) {
                        $table->string('og_title')->nullable();
                    }
                    if (!Schema::hasColumn($tableName, 'og_description')) {
                        $table->text('og_description')->nullable();
                    }
                    if (!Schema::hasColumn($tableName, 'og_image')) {
                        $table->string('og_image', 500)->nullable();
                    }
                    if (!Schema::hasColumn($tableName, 'schema_type')) {
                        $table->string('schema_type', 50)->nullable();
                    }
                    if (!Schema::hasColumn($tableName, 'structured_data')) {
                        $table->json('structured_data')->nullable();
                    }
                });
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $tables = ['articles', 'news', 'research'];
        $columns = [
            'seo_title',
            'meta_description',
            'seo_keywords',
            'canonical_url',
            'og_title',
            'og_description',
            'og_image',
            'schema_type',
            'structured_data'
        ];

        foreach ($tables as $tableName) {
            if (Schema::hasTable($tableName)) {
                Schema::table($tableName, function (Blueprint $table) use ($tableName, $columns) {
                    foreach ($columns as $column) {
                        if (Schema::hasColumn($tableName, $column)) {
                            $table->dropColumn($column);
                        }
                    }
                });
            }
        }
    }
};
