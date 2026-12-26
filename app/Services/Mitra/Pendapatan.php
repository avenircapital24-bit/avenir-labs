<?php

namespace App\Services\Mitra;

use App\Models\PartnerProfile;
use App\Services\Honor\RekapHonor;
use Illuminate\Support\Facades\Route;

/**
 * SATU-SATUNYA tempat workspace mitra mengambil angka pendapatan dan menentukan menu Honor muncul atau tidak.
 * Kalau hitungan honor per tulisan (App\Services\Honor) sudah terpasang dan dinyalakan, kartunya memakai itu.
 * Kalau belum, kartunya memakai catatan pencairan lama. Hitungannya sendiri tidak dikerjakan di sini.
 */
class Pendapatan
{
    public static function honorBaru(): bool
    {
        return class_exists(RekapHonor::class) && config('cms.honor_pedoman', true);
    }

    /** Alamat halaman nilai dan honor, null kalau halamannya belum ada */
    public static function halaman(): ?string
    {
        return self::honorBaru() && Route::has('mitra.honor') ? route('mitra.honor', [], false) : null;
    }

    /** Dua kartu: [['l' => nama, 'v' => rupiah, 'ket' => keterangan], ...] */
    public static function kartu(string $userId): array
    {
        if (self::honorBaru()) {
            $k = app(RekapHonor::class)->kartu($userId);

            return [
                ['l' => 'Saldo honor', 'v' => (int) $k['saldo'], 'ket' => 'belum ditransfer'],
                ['l' => 'Honor dibayar', 'v' => (int) $k['dibayar'], 'ket' => 'total sejak awal'],
            ];
        }
        [$bulan, $total] = self::lama($userId);

        return [
            ['l' => 'Pendapatan', 'v' => (int) round($bulan), 'ket' => now()->locale('id')->translatedFormat('F Y')],
            ['l' => 'Total pendapatan', 'v' => (int) round($total), 'ket' => 'total sejak awal'],
        ];
    }

    /** Hitungan lama, dipakai juga oleh dashboard mitra yang lama: [bulan ini, semua] */
    public static function lama(string $userId): array
    {
        $profil = PartnerProfile::where('user_id', $userId)->first();
        if (! $profil) {
            return [0, 0];
        }

        return [
            $profil->payouts()->whereHas('period', fn ($q) => $q->whereYear('period_month', now()->year)->whereMonth('period_month', now()->month))->sum('payout_amount'),
            $profil->payouts()->sum('payout_amount'),
        ];
    }
}
