<?php

namespace App\Services\Makro;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Cadangan untuk penjadwal. Saat Dashboard Makro dibuka dan penarikan terakhir sudah lebih dari enam jam,
 * data ditarik sesudah halaman terkirim, jadi pembaca tidak menunggu dan server yang penjadwalnya mati tetap mendapat data baru.
 */
class Penyegar
{
    public const JEDA_JAM = 6;

    public static function bilaPerlu(): void
    {
        if (app()->runningUnitTests() || ! Cache::add('makro:segar', now()->toDateTimeString(), now()->addHours(self::JEDA_JAM))) {
            return;
        }
        dispatch(function () {
            @set_time_limit(180);
            ignore_user_abort(true);
            try {
                Artisan::call('macro:sync-daily', ['--history' => 10]);
                Log::info('Data makro disegarkan. '.preg_replace('/\s+/', ' ', Artisan::output()));
            } catch (\Throwable $e) {
                Log::warning('Data makro gagal disegarkan: '.$e->getMessage());
            }
        })->afterResponse();
    }
}
