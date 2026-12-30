<?php

namespace App\Services\WatchlistV3;

use App\Console\Commands\BangunFundamentalSekaliCommand;
use App\Console\Commands\SinyalTerminalCommand;

/**
 * Uji Avenir Picks kalau pola Terminal ikut menyaring, sekali jalan per KODE. Avenir Picks yang tampil hanya dibaca.
 * Hasilnya di api_sync_logs, satu baris per varian:
 * SELECT endpoint, status, error_message FROM api_sync_logs WHERE provider = 'uji-pola'
 */
class UjiPola extends UjiDip
{
    public const KODE = '2026-12-30-pola';
    /** Riwayat harga sama dengan Avenir Picks, supaya varian tanpa pola bisa dicocokkan dengan yang tampil. */
    protected const RIWAYAT_SEJAK = null;
    protected const PROVIDER = 'uji-pola';
    protected const SKRIP = 'scripts/uji_pola.mjs';

    /** Bergiliran dengan hitungan lain, karena memori server kecil: Fundamental dulu, lalu daftar sinyal, baru uji ini. */
    public function perlu(): bool
    {
        return is_file(SinyalTerminalCommand::pola()) && ! BangunFundamentalSekaliCommand::perlu() && ! BangunFundamentalSekaliCommand::sedangJalan()
            && ! SinyalTerminalCommand::perlu() && ! SinyalTerminalCommand::sedangJalan() && parent::perlu();
    }

    protected function berkasTambahan(): array
    {
        return [SinyalTerminalCommand::pola()];
    }
}
