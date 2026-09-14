<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('user_profiles')
            ->whereNull('subscription_package_id')
            ->orderBy('id')
            ->chunkById(100, function ($profiles): void {
                foreach ($profiles as $profile) {
                    $packageId = DB::table('payment_submissions')
                        ->where('user_id', $profile->user_id)
                        ->where('status', 'verified')
                        ->orderByDesc('verified_at')
                        ->value('paket');

                    if ($packageId) {
                        DB::table('user_profiles')
                            ->where('id', $profile->id)
                            ->update(['subscription_package_id' => $packageId]);
                    }
                }
            });
    }

    public function down(): void
    {
        // Package IDs are required to retain the access level of migrated users.
    }
};
