<?php

namespace App\Services\Cms\Menu;

use App\Http\Controllers\Admin\Cms\Tolak;
use App\Http\Controllers\Admin\WatchlistRecapController;
use App\Services\Cms\DasborData;
use App\Services\Cms\Modul;
use Illuminate\Http\Request;

/**
 * Rekap Sinyal Konsensus: sinyal harian dari Watchlist dan hasilnya. Isinya satu file yang dibuat scripts/build_watchlist_recap.mjs, bukan tabel.
 */
class Rekap extends Modul
{
    public const MENU = 'rekap';

    public const AKSI = ['rekap.buat' => ['buat', true, false, true]];

    /** Sinyal yang dikirim ke layar, dari yang terbaru. CSV-nya tetap berisi semua. */
    private const BANYAK = 5000;

    public function __construct(private DasborData $data) {}

    private function file(): string
    {
        return storage_path('app/watchlist_consensus_trades.json');
    }

    public function data(Request $request): array
    {
        $isi = is_file($this->file()) ? json_decode((string) file_get_contents($this->file()), true) : null;
        $semua = array_values(array_filter(is_array($isi['trades'] ?? null) ? $isi['trades'] : [], fn ($x) => is_array($x) && ! empty($x['symbol'])));
        $angka = fn ($n) => is_numeric($n) ? round((float) $n, 2) : null;
        $dibuat = is_string($isi['updated_at'] ?? null) ? strtotime($isi['updated_at']) : false;

        return [
            'ada' => is_array($isi), 'jumlah' => count($semua), 'dibuat' => $dibuat ? $this->data->hari(date('Y-m-d H:i:s', $dibuat)) : null,
            'rows' => array_map(fn ($x) => [
                'id' => $x['symbol'].'-'.($x['signal_date'] ?? ''), 'kode' => (string) $x['symbol'], 'nama' => (string) ($x['name'] ?? ''), 'day' => $this->data->hari($x['signal_date'] ?? null), 'skor' => (int) ($x['score'] ?? 0), 'positif' => (int) ($x['pos_count'] ?? 0), 'awas' => (int) ($x['warn_count'] ?? 0),
                'masuk' => $angka($x['entry_price'] ?? null), 'masukHari' => $this->data->hari($x['entry_date'] ?? null), 'tp1' => $angka($x['tp1'] ?? null), 'tp2' => $angka($x['tp2'] ?? null), 'sl' => $angka($x['stop_loss'] ?? null),
                'status' => (string) ($x['status'] ?? ''), 'keluar' => $angka($x['exit_price'] ?? null), 'keluarHari' => $this->data->hari($x['exit_date'] ?? null), 'sesi' => (int) ($x['hold_sesi'] ?? 0), 'hasil' => $angka($x['return_pct'] ?? null),
            ], array_slice($semua, 0, self::BANYAK)),
        ];
    }

    /** Halaman lama menghitung rekapnya sendiri kalau filenya belum ada. Di sini lewat tombol, supaya membuka halaman tidak menjalankan proses berat. */
    public function buat(Request $r): void
    {
        if (is_file($this->file())) {
            throw new Tolak('Rekapnya sudah ada. Muat ulang data buat lihat hasilnya.');
        }
        $this->lama(WatchlistRecapController::class, 'index', [], [], [], 'GET');
        if (! is_file($this->file())) {
            throw new Tolak('Rekapnya belum bisa dihitung. Riwayat Watchlist di server belum ada.');
        }
    }
}
