<?php

namespace App\Services\Proyeksi;

use App\Services\Ai\DaftarModel;
use App\Services\WatchlistV3\WatchlistStore;
use Illuminate\Support\Facades\DB;

/** Setelan admin untuk agent proyeksi, dan emiten mana yang masuk cakupannya */
class Setelan
{
    public const KUNCI = 'proyeksi_harga';

    public const CAKUPAN = ['manual' => 'Cuma yang dijalankan admin', 'picks' => 'Emiten di Avenir Picks', 'tesis' => 'Emiten yang punya riset atau artikel Avenir', 'semua' => 'Semua emiten yang cukup ramai'];

    /** Dibaca langsung dari tabelnya, supaya mematikan agent langsung berlaku */
    public static function ambil(): array
    {
        $x = json_decode((string) DB::table('settings')->where('key', self::KUNCI)->value('value'), true);
        $s = array_intersect_key(is_array($x) ? $x : [], config('proyeksi.bawaan')) + config('proyeksi.bawaan');
        if (! self::model($s['model'])) {
            $s['model'] = config('proyeksi.bawaan.model');
        }

        return $s;
    }

    /** @return array{nama: string, masuk: float, keluar: float}|null harganya US$ per 1 juta token. Yang di luar config dibaca dari daftar model OpenRouter. */
    public static function model(string $id): ?array
    {
        return config('proyeksi.model')[$id] ?? DaftarModel::cari($id);
    }

    /** @return list<string> kode emiten, yang transaksinya paling besar di sesi itu lebih dulu */
    public static function emiten(string $cakupan, string $tanggal): array
    {
        $q = DB::table('stock_prices as p')->join('master_stocks as m', 'm.code', '=', 'p.kode')->where('p.date', $tanggal)->where('p.volume', '>', 0)->where('p.close', '>', 0);
        if ($cakupan === 'semua') {
            $q->where('p.value', '>=', config('proyeksi.min_nilai_harian'));
        } else {
            $q->whereIn('p.kode', match ($cakupan) {
                'picks' => self::picks(), 'tesis' => app(SumberTesis::class)->emiten(), default => []
            });
        }

        return $q->orderByDesc('p.value')->orderBy('p.kode')->pluck('p.kode')->all();
    }

    private static function picks(): array
    {
        $isi = app(WatchlistStore::class)->baca('picks');
        $titik = $isi ? (json_decode((string) @gzdecode($isi[0]), true)['titik'] ?? []) : [];
        $x = $titik ? end($titik) : [];

        return array_values(array_unique(array_filter(array_column([...($x['active'] ?? []), ...($x['plan'] ?? [])], 'symbol'), 'is_string')));
    }
}
