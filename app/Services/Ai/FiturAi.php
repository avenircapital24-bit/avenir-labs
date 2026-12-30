<?php

namespace App\Services\Ai;

use App\Services\MyAvenir\JatahAi;
use App\Services\Proyeksi\Setelan;
use Illuminate\Support\Facades\DB;

/** Model dan saklar tiap fitur yang memakai kunci OpenRouter. Dibaca langsung dari tabelnya, supaya pilihan admin langsung berlaku. */
class FiturAi
{
    public const KUNCI = 'ai_fitur';

    /** Bawaan untuk fitur yang modelnya belum dipilih, dan cadangannya */
    public const BAWAAN = ['utama' => 'openrouter_default_model', 'cadangan' => 'openrouter_fallback_model'];

    /** @return array<string, array{model?: string, masuk?: float, keluar?: float, nyala?: bool}> */
    public static function setelan(): array
    {
        $x = json_decode((string) DB::table('settings')->where('key', self::KUNCI)->value('value'), true);

        return is_array($x) ? $x : [];
    }

    public static function id(string $fitur): string
    {
        return $fitur === 'proyeksi' ? Setelan::ambil()['model'] : (self::setelan()[$fitur]['model'] ?? ($fitur === 'my_avenir' ? config('my_avenir.ai.model') : self::bawaan('utama')));
    }

    public static function bawaan(string $jenis): string
    {
        return DB::table('settings')->where('key', self::BAWAAN[$jenis])->value('value') ?: (string) config('services.openrouter.'.['utama' => 'default_model', 'cadangan' => 'fallback_model'][$jenis]);
    }

    /**
     * Model My Avenir dengan harganya, untuk batas biaya: dari daftar terakhir, atau yang tercatat waktu modelnya dipilih.
     *
     * @return array{id: string, masuk: float, keluar: float, nalar: bool}
     */
    public static function myAvenir(): array
    {
        $id = self::id('my_avenir');
        $lama = self::setelan()['my_avenir'] ?? [];
        $m = DaftarModel::cari($id) ?? (isset($lama['masuk']) ? $lama : config('my_avenir.ai.harga'));

        return ['id' => $id, 'masuk' => (float) $m['masuk'], 'keluar' => (float) $m['keluar'], 'nalar' => (bool) ($m['nalar'] ?? true)];
    }

    public static function nyala(string $fitur): bool
    {
        return match ($fitur) {
            'my_avenir' => config('my_avenir.ai.aktif') && DB::table('settings')->where('key', JatahAi::SAKLAR)->value('value') !== '0',
            'proyeksi' => (bool) Setelan::ambil()['aktif'],
            default => (bool) (self::setelan()[$fitur]['nyala'] ?? config("ai_fitur.fitur.$fitur.nyala")),
        };
    }
}
