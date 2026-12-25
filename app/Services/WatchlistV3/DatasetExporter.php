<?php

namespace App\Services\WatchlistV3;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Mengambil bahan hitung Watchlist langsung dari database, tanpa berkas data tertanam.
 *
 * Hasilnya berkas sementara yang dibaca scripts/build_watchlist_v3.mjs:
 *   harga.tsv     harga harian per saham (stock_prices)
 *   sesi.json     tanggal bursa yang dipakai dan yang dilewati beserta alasannya
 *   emiten.json   nama, sektor, dan rasio (master_stocks)
 *   indeks.json   IHSG dan LQ45 apa adanya (market_snapshots)
 *   laporan.json  laporan keuangan kuartalan (emiten_financials)
 *   kurs.json     kurs USD/IDR per kuartal (exchange_rates)
 *   picks.json    pilihan aturan simulasi Avenir Picks (config/services.php)
 */
class DatasetExporter
{
    /** Tanggal dianggap hari bursa bila sedikitnya sekian emiten diperdagangkan. */
    public const MIN_EMITEN_AKTIF = 300;

    /**
     * @return array{sesi: int, terakhir: string}
     */
    public function export(string $dir): array
    {
        File::ensureDirectoryExists($dir);

        $sesi = $this->sesi();
        if (count($sesi['pakai']) < 60) {
            throw new RuntimeException('Riwayat harga di stock_prices belum cukup untuk menyusun Watchlist.');
        }

        $this->tulisJson("$dir/sesi.json", $sesi);
        $this->tulisHarga("$dir/harga.tsv", $sesi['pakai']);
        $this->tulisJson("$dir/emiten.json", $this->emiten());
        $this->tulisJson("$dir/indeks.json", $this->indeks());
        $this->tulisJson("$dir/laporan.json", $this->laporan());
        $this->tulisJson("$dir/picks.json", ['hitungSuspensi' => config('services.watchlist.picks.hitung_suspensi')]);
        $this->tulisJson("$dir/kurs.json", DB::table('exchange_rates')
            ->where('currency', 'USD')->where('target_currency', 'IDR')
            ->orderBy('period_date')
            ->get(['year', 'quarter', 'rate_closing', 'rate_avg'])
            ->map(fn ($r) => [(int) $r->year, (int) $r->quarter, (float) $r->rate_closing, (float) $r->rate_avg])->all());

        return ['sesi' => count($sesi['pakai']), 'terakhir' => end($sesi['pakai'])];
    }

    /**
     * Hari bursa yang sah. Akhir pekan dan hari libur kadang ikut tersimpan (salinan hari sebelumnya atau volume nol),
     * dan harus dilewati supaya rata-rata bergerak tidak bergeser.
     *
     * @return array{pakai: list<string>, lewati: list<array{0: string, 1: string}>}
     */
    public function sesi(): array
    {
        $mulai = config('services.watchlist.picks.riwayat_sejak');
        $pakai = $lewati = [];
        $rows = DB::table('stock_prices')
            ->where('date', '>=', $mulai)
            ->selectRaw('date, SUM(CASE WHEN volume > 0 THEN 1 ELSE 0 END) as aktif')
            ->groupBy('date')->orderBy('date')->get();

        foreach ($rows as $row) {
            $tanggal = substr((string) $row->date, 0, 10);
            if (Carbon::parse($tanggal)->isWeekend()) {
                $lewati[] = [$tanggal, 'akhir pekan'];
            } elseif ((int) $row->aktif < self::MIN_EMITEN_AKTIF && ! $this->hargaBerubah($tanggal, end($pakai) ?: null)) {
                $lewati[] = [$tanggal, 'hari libur, harga sama dengan sesi sebelumnya'];
            } else {
                $pakai[] = $tanggal;
            }
        }

        return ['pakai' => $pakai, 'lewati' => $lewati];
    }

    /** Hari bursa yang volumenya belum terisi tetap dipakai harganya. Hari libur harganya sama dengan sesi sebelumnya. */
    private function hargaBerubah(string $tanggal, ?string $sebelum): bool
    {
        return $sebelum !== null && DB::table('stock_prices as a')
            ->join('stock_prices as b', fn ($j) => $j->on('b.kode', '=', 'a.kode')->where('b.date', $sebelum))
            ->where('a.date', $tanggal)->where('a.close', '>', 0)->whereColumn('a.close', '<>', 'b.close')
            ->count() >= self::MIN_EMITEN_AKTIF;
    }

    /** Kolom antrean belum ada di stock_prices. Begitu ditambahkan, screener antrean ikut hidup tanpa ubah kode. */
    public static function punyaBidOffer(): bool
    {
        return Schema::hasColumn('stock_prices', 'bid_volume') && Schema::hasColumn('stock_prices', 'offer_volume');
    }

    /** Kolom harga dengan urutan yang sama untuk ekspor dan untuk grafik per saham. */
    public static function kolomHarga(): array
    {
        $kolom = ['open', 'high', 'low', 'close', 'volume', 'value', 'frequency', 'foreign_net', 'listed_shares', 'weight_for_index'];
        $kolom = array_map(fn ($k) => Schema::hasColumn('stock_prices', $k) ? $k : DB::raw("NULL as $k"), $kolom);

        return self::punyaBidOffer() ? [...$kolom, 'bid_volume', 'offer_volume'] : $kolom;
    }

    private function tulisHarga(string $path, array $sesi): void
    {
        $out = fopen($path, 'w');
        $kolom = self::kolomHarga();

        foreach (array_chunk($sesi, 20) as $potong) {
            $rows = DB::table('stock_prices')
                ->whereIn('date', $potong)
                ->whereRaw('LENGTH(kode) = 4')
                ->where('close', '>', 0)
                ->orderBy('date')->orderBy('kode')
                ->get(['kode', 'date', ...$kolom]);

            foreach ($rows as $r) {
                $baris = [$r->kode, substr((string) $r->date, 0, 10), $r->open, $r->high, $r->low, $r->close, $r->volume, $r->value,
                    $r->frequency, $r->foreign_net, $r->listed_shares, $r->weight_for_index, $r->bid_volume ?? null, $r->offer_volume ?? null];
                fwrite($out, implode("\t", array_map(fn ($v) => $v === null ? '' : (string) $v, $baris))."\n");
            }
        }

        fclose($out);
    }

    private function emiten(): array
    {
        return DB::table('master_stocks')->whereRaw('LENGTH(code) = 4')->orderBy('code')
            ->get(['code', 'name', 'sector', 'sub_industry', 'eps', 'book_value', 'roe', 'is_sharia', 'fs_date'])
            ->map(fn ($r) => (array) $r)->all();
    }

    private function indeks(): array
    {
        $out = [];
        foreach (['IHSG', 'LQ45'] as $nama) {
            $out[strtolower($nama)] = DB::table('market_snapshots')->where('symbol_or_metric', $nama)
                ->where('date', '>=', config('services.watchlist.picks.riwayat_sejak'))->orderBy('date')->get(['date', 'value'])
                ->map(fn ($r) => [substr((string) $r->date, 0, 10), (float) $r->value])->all();
        }

        return $out;
    }

    private function laporan(): array
    {
        return DB::table('emiten_financials')
            ->whereNotNull('quarter')
            ->where('year', '>=', now()->year - 4)
            ->orderBy('kode')->orderBy('year')->orderBy('quarter')
            ->get(['kode', 'year', 'quarter', 'currency', 'unit', 'revenue', 'profit_before_tax', 'net_profit', 'net_profit_parent',
                'total_assets', 'total_liabilities', 'total_equity', 'interest_bearing_debt', 'operating_cash_flow', 'investing_cash_flow', 'shares_outstanding'])
            ->map(fn ($r) => array_values((array) $r))->all();
    }

    private function tulisJson(string $path, mixed $isi): void
    {
        File::put($path, json_encode($isi, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
}
