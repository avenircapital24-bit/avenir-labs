<?php

namespace App\Services\WatchlistV3;

use App\Services\Harga\KisaranHarga;
use App\Services\Proyeksi\AksiKorporasi;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Mengambil bahan hitung Technical Labs dari database dan dari data Terminal, tanpa berkas data tertanam.
 *
 * Hasilnya berkas sementara yang dibaca scripts/build_watchlist_v3.mjs:
 *   harga.tsv     harga harian per saham apa adanya (stock_prices). Harga pembukaan dan rentang yang tidak ada dibiarkan kosong
 *   faktor.json   pembagi harga lama tiap saham yang pernah stock split, saham bonus, atau rights issue
 *   sesi.json     tanggal bursa yang dipakai dan yang dilewati beserta alasannya
 *   emiten.json   nama dan sektor (master_stocks)
 *   indeks.json   IHSG dan LQ45 apa adanya (market_snapshots)
 *   laporan.json  laporan keuangan yang tampil di Terminal, dalam rupiah penuh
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
            throw new RuntimeException('Riwayat harga di stock_prices belum cukup untuk menyusun Technical Labs.');
        }

        $emiten = $this->emiten();
        $this->tulisJson("$dir/sesi.json", $sesi);
        $this->tulisJson("$dir/faktor.json", (object) $this->tulisHarga("$dir/harga.tsv", $sesi['pakai']));
        $this->tulisJson("$dir/emiten.json", $emiten);
        $this->tulisJson("$dir/indeks.json", $this->indeks());
        $this->tulisJson("$dir/laporan.json", (object) $this->laporan(array_column($emiten, 'code')));
        $this->tulisJson("$dir/picks.json", ['hitungSuspensi' => config('services.watchlist.picks.hitung_suspensi')]);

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

    /**
     * Harga satu atau beberapa saham, urut kode lalu tanggal. Di hari yang harga buka, tertinggi, dan terendahnya buatan (unggahan lama
     * mengisinya dari penutupan), ketiganya dikosongkan.
     */
    public static function harga(array $kode, array $sesi): Collection
    {
        $kolom = array_map(fn ($k) => Schema::hasColumn('stock_prices', $k) ? $k : DB::raw("NULL as $k"),
            ['open', 'high', 'low', 'close', 'volume', 'value', 'frequency', 'foreign_net', 'listed_shares', 'weight_for_index', 'last_price', 'source']);
        $buatan = KisaranHarga::hariBuatan();
        $pakai = array_flip($sesi);

        return DB::table('stock_prices')->whereIn('kode', $kode)->whereBetween('date', [$sesi[0], end($sesi)])->where('close', '>', 0)
            ->orderBy('kode')->orderBy('date')
            ->get(['kode', 'date', ...$kolom, ...(self::punyaBidOffer() ? ['bid_volume', 'offer_volume'] : [])])
            ->each(function ($r) use ($buatan) {
                $r->date = substr((string) $r->date, 0, 10);
                if (isset($buatan[$r->date]) && $r->open > 0 && $r->high > 0 && $r->low > 0 && KisaranHarga::tanpaSumbu((float) $r->open, (float) $r->high, (float) $r->low, (float) $r->close)) {
                    $r->open = $r->high = $r->low = null;
                }
            })
            ->filter(fn ($r) => isset($pakai[$r->date]))->values();
    }

    /** @return array<string, list<array{0: string, 1: ?float}>> pembagi harga lama, hanya untuk saham yang memerlukannya */
    private function tulisHarga(string $path, array $sesi): array
    {
        $out = fopen($path, 'w');
        $faktor = [];
        $semua = DB::table('stock_prices')->where('date', '>=', $sesi[0])->whereRaw('LENGTH(kode) = 4')->distinct()->orderBy('kode')->pluck('kode');

        foreach ($semua->chunk(40) as $kode) {
            foreach (self::harga($kode->values()->all(), $sesi)->groupBy('kode') as $k => $rows) {
                foreach ($rows as $r) {
                    $baris = [$r->kode, $r->date, $r->open, $r->high, $r->low, $r->close, $r->volume, $r->value,
                        $r->frequency, $r->foreign_net, $r->listed_shares, $r->weight_for_index, $r->bid_volume ?? null, $r->offer_volume ?? null];
                    fwrite($out, implode("\t", array_map(fn ($v) => $v === null ? '' : (string) $v, $baris))."\n");
                }
                if ($f = self::faktor($rows->all())) {
                    $faktor[$k] = $f;
                }
            }
        }

        fclose($out);

        return $faktor;
    }

    /**
     * Pembagi harga lama satu saham, dari aturan yang sama dengan proyeksi harga. Hari tanpa transaksi mengikuti hari bertransaksi di sebelahnya
     * yang harganya paling dekat.
     *
     * @param  list<object>  $rows  urut tanggal
     * @return list<array{0: string, 1: ?float}> [tanggal terakhir yang memakai pembagi ini, pembagi], kosong bila tidak ada yang perlu disetarakan
     */
    public static function faktor(array $rows): array
    {
        $ramai = array_keys(array_filter($rows, fn ($r) => $r->volume > 0));
        if (! $ramai) {
            return [];
        }
        $bagi = array_combine($ramai, AksiKorporasi::pembagi(array_map(fn ($i) => AksiKorporasi::baris($rows[$i]), $ramai)));
        if (! array_filter($bagi, fn ($f) => $f === null || abs($f - 1) > 1e-6)) {
            return [];
        }

        $hasil = [];
        $n = 0;
        foreach ($rows as $i => $r) {
            while (isset($ramai[$n + 1]) && $ramai[$n + 1] <= $i) {
                $n++;
            }
            [$kiri, $kanan] = [$ramai[$n], $ramai[$n + 1] ?? $ramai[$n]];
            $jarak = fn (int $j) => abs(log($r->close / $rows[$j]->close));
            $f = $i <= $kiri || $jarak($kiri) <= $jarak($kanan) ? $bagi[$kiri] : $bagi[$kanan];
            $f = $f === null ? null : round($f, 8);
            if ($hasil && end($hasil)[1] === $f) {
                array_pop($hasil);
            }
            $hasil[] = [$r->date, $f];
        }

        return $hasil;
    }

    private function emiten(): array
    {
        return DB::table('master_stocks')->whereRaw('LENGTH(code) = 4')->orderBy('code')
            ->get(['code', 'name', 'sector', 'sub_industry', 'is_sharia'])
            ->map(fn ($r) => (array) $r)->all();
    }

    private function indeks(): array
    {
        $out = [];
        // Sesi yang penutupan resmi IHSG-nya belum masuk tidak ikut. Riwayat sebelumnya apa adanya, karena filter MA20/MA50 butuh sesi yang berurutan.
        $akhir = \App\Models\MarketSnapshot::ihsgResmi()->toBase()->max('date');
        foreach (['IHSG', 'LQ45'] as $nama) {
            $out[strtolower($nama)] = DB::table('market_snapshots')->where('symbol_or_metric', $nama)
                ->where('date', '>=', config('services.watchlist.picks.riwayat_sejak'))->when($nama === 'IHSG' && $akhir, fn ($q) => $q->where('date', '<=', $akhir))->orderBy('date')->get(['date', 'value'])
                ->map(fn ($r) => [substr((string) $r->date, 0, 10), (float) $r->value])->all();
        }

        return $out;
    }

    /**
     * Laporan per kuartal dari data Terminal, yang satuan, mata uang, dan kursnya sudah diluruskan. Di sana angkanya miliar rupiah.
     *
     * @return array<string, list<array>> urutan kolomnya sama dengan KOLOM di resources/js/WatchlistV3/mesin/fundamental.js
     */
    private function laporan(array $kode): array
    {
        $hasil = [];
        foreach ($kode as $k) {
            $berkas = storage_path("app/terminal/terminal-data/$k.json");
            $q = is_file($berkas) ? json_decode((string) file_get_contents($berkas), true)['QREAL'] ?? null : null;
            foreach ($q['periods'] ?? [] as $i => $tanggal) {
                $ambil = fn (string $kolom) => isset($q[$kolom][$i]) ? round((float) $q[$kolom][$i] * 1e9) : null;
                $hasil[$k][] = [
                    (int) substr($tanggal, 0, 4) * 4 + intdiv((int) substr($tanggal, 5, 2), 3) - 1,
                    ...array_map($ambil, ['rev', 'ebt', 'po', 'cfo', 'as', 'lb', 'eq', 'debt', 'rev_ttm', 'po_ttm', 'cfo_ttm', 'fcf_ttm']),
                    // Terminal mengosongkan laba per saham kalau satuan laporannya tidak bisa dipastikan
                    ($q['sh'][$i] ?? 0) > 0 && isset($q['po_ttm'][$i]) && ! isset($q['eps_ttm'][$i]) ? 1 : null,
                ];
            }
        }

        return $hasil;
    }

    private function tulisJson(string $path, mixed $isi): void
    {
        File::put($path, json_encode($isi, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
}
