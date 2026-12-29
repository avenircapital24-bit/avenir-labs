<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('users')) {
            Schema::table('users', function (Blueprint $table) {
                if (!Schema::hasColumn('users', 'email_unsubscribed')) {
                    $table->boolean('email_unsubscribed')->default(false)->after('email_verified_at');
                }
                if (!Schema::hasColumn('users', 'unsubscribed_at')) {
                    $table->timestamp('unsubscribed_at')->nullable()->after('email_unsubscribed');
                }
                if (!Schema::hasColumn('users', 'marketing_opt_in')) {
                    $table->boolean('marketing_opt_in')->default(true)->after('unsubscribed_at');
                }
                if (!Schema::hasColumn('users', 'marketing_consent_at')) {
                    $table->timestamp('marketing_consent_at')->nullable()->after('marketing_opt_in');
                }
            });
        }

        if (!Schema::hasTable('email_suppressions')) {
            Schema::create('email_suppressions', function (Blueprint $table) {
                $table->id();
                $table->string('email')->unique();
                $table->string('reason', 32)->default('stop');
                $table->string('source', 32)->default('link');
                $table->timestamp('suppressed_at')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('email_suppressions');

        if (Schema::hasTable('users')) {
            Schema::table('users', function (Blueprint $table) {
                foreach (['marketing_consent_at', 'marketing_opt_in', 'unsubscribed_at', 'email_unsubscribed'] as $col) {
                    if (Schema::hasColumn('users', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
