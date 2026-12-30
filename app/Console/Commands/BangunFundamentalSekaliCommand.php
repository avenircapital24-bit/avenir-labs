<?php

namespace App\Console\Commands;

use App\Models\MasterStock;
use App\Services\LaporanKeuangan\PengisiLaporan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Hitung ulang data Fundamental semua emiten satu kali sesudah kodenya berubah, tanpa menunggu terminal:build-data jam 19.00.
 *
 * Harga tidak dibaca dari database. Yang dipakai harga di file yang sedang tampil, yaitu EOD lengkap terakhir, jadi harga hari ini yang belum lengkap tidak ikut
 * dan grafik harga serta Flow tidak berubah. File tiap emiten diganti utuh, jadi layar memakai yang lama sampai yang baru selesai ditulis.
 *
 * Jalan dari penjadwal tiap menit selama VERSI belum tercatat selesai. Mengalah kalau situs sedang dibangun, memori kurang, pembaca xlsx atau
 * terminal:build-data sedang jalan, dan sekitar jam 19.00, lalu dilanjutkan dari emiten terakhir.
 */
class BangunFundamentalSekaliCommand extends BuildTerminalDataCommand
{
    /** Ganti isinya kalau hitungan Fundamental berubah dan hasilnya perlu tampil hari itu juga. */
    public const VERSI = '2026-12-30-berkas-tertukar';
    private const SEDANG = 'terminal_fundamental_sekali';
    /** Memori yang harus tersisa di server: untuk mulai, dan selama jalan (saat itu yang dipakai perintah ini sudah ikut terpotong). */
    private const SISA_RAM_MB = [600, 400];
    private const PERCOBAAN = 5;

    protected $signature = 'terminal:fundamental-sekali';
    protected $description = 'Hitung ulang data Fundamental Terminal satu kali per versi kode, memakai harga EOD yang sedang tampil';

    public static function perlu(): bool
    {
        $c = self::catatan();

        return is_file(self::berkasInti()) && !$c['selesai'] && $c['coba'] < self::PERCOBAAN && !self::sekitarJadwal();
    }

    /** Pembaca xlsx menunggu selama ini jalan. */
    public static function sedangJalan(): bool
    {
        return Cache::has(self::SEDANG);
    }

    public function handle()
    {
        if (!self::perlu()) {
            return 0;
        }
        config(['services.laporan_keuangan.sisa_ram_mb' => self::SISA_RAM_MB[0]]);
        if ($sebab = $this->mengalah()) {
            $this->info("Ditunda: {$sebab}");

            return 0;
        }
        config(['services.laporan_keuangan.sisa_ram_mb' => self::SISA_RAM_MB[1]]);
        ini_set('memory_limit', '700M');
        DB::connection()->disableQueryLog();
        Cache::put(self::SEDANG, true, 180);
        $c = self::catatan();
        $c['coba']++; // hanya bertambah kalau prosesnya mati di tengah jalan; berhenti dengan rapi menguranginya lagi
        self::catat($c);

        try {
            return $this->kerjakan($c);
        } finally {
            Cache::forget(self::SEDANG);
        }
    }

    private function kerjakan(array $c): int
    {
        $inti = $this->bacaInti();
        if (count($inti['iss'] ?? []) < 100) {
            $this->error('Data inti Terminal tidak terbaca, tidak ada yang diubah.');

            return 1;
        }
        $tampil = array_column($inti['iss'], null, 'c');
        $eod = end($inti['DATES']) ?: null;
        unset($inti);

        if (Schema::hasTable('fs_filings')) {
            $this->pelaporDolar = DB::table('fs_filings')->where('is_current_published', true)->where('currency', 'USD')->distinct()->pluck('kode')->flip()->all();
        }
        $eps = is_file($f = storage_path('app/cache_eps.json')) ? (json_decode((string) file_get_contents($f), true) ?: []) : [];
        // Yang ringkasannya belum ada tapi xlsx-nya sudah terbaca ikut dihitung (TOWR).
        $xlsx = Schema::hasTable('fs_filings') ? DB::table('fs_filings')->where('is_current_published', true)->distinct()->pluck('kode') : collect();
        $berisi = DB::table('emiten_financials')->distinct()->pluck('kode')->concat($xlsx)->map(fn ($k) => strtoupper(trim(str_replace('.JK', '', (string) $k))))->flip();
        // Pelapor dolar dulu, karena angkanya yang paling jauh meleset.
        $saham = MasterStock::whereIn('code', array_keys($tampil))->orderBy('code')->get()->filter(fn ($s) => isset($berisi[$s->code]))
            ->sortBy(fn ($s) => [isset($this->pelaporDolar[$s->code]) ? 0 : 1, $s->code])->values();

        $jumlahDolar = $saham->filter(fn ($s) => isset($this->pelaporDolar[$s->code]))->count();
        $berhenti = null;
        foreach ($saham as $s) {
            if (isset($c['sudah'][$s->code])) {
                continue;
            }
            if ($berhenti = $this->mengalah()) {
                break;
            }
            Cache::put(self::SEDANG, true, 180);
            $c['sudah'][$s->code] = $this->satu($s, $tampil[$s->code], $eps);
            if (count($c['sudah']) % 150 === 0 || count($c['sudah']) === $jumlahDolar) {
                $c = $this->simpanInti($c);
                self::catat($c);
                gc_collect_cycles();
            }
        }
        $c = $this->simpanInti($c, !$berhenti);
        $c['coba']--;
        if (!$berhenti) {
            $c = ['selesai' => now()->toDateTimeString(), 'sudah' => count($c['sudah']), 'eod' => $eod] + $c;
        }
        self::catat($c);
        $pesan = $berhenti ? 'Fundamental dihitung ulang sebagian (' . count($c['sudah']) . " dari {$saham->count()} emiten), dilanjutkan nanti: {$berhenti}"
            : "Fundamental dihitung ulang: {$c['sudah']} emiten, harga EOD {$eod}, puncak memori " . round(memory_get_peak_usage(true) / 1048576) . ' MB';
        $this->info($pesan);
        Log::info($pesan);

        return 0;
    }

    /** @return array|bool ringkasan emiten yang baru untuk data inti, false kalau hitungannya gagal dan yang lama dibiarkan */
    private function satu(MasterStock $saham, array $lama, array $eps): array|bool
    {
        $jalur = storage_path("app/terminal/terminal-data/{$saham->code}.json");
        $isi = is_file($jalur) ? json_decode((string) file_get_contents($jalur), true) : null;
        if (!is_array($isi)) {
            return false;
        }
        $baris = DB::table('emiten_financials')->whereIn('kode', [$saham->code, "{$saham->code}.JK"])->orderBy('year')->orderBy('quarter')->get()->groupBy('period_type');
        $iss = $metrik = [];
        try {
            $baru = $this->buildFundamentalDataForStock($saham->code, $saham, $baris->get('Quarterly', collect()), $baris->get('Annual', collect()), (float) ($lama['px'] ?? 0),
                ($lama['sh'] ?? 0) > 0 ? (float) $lama['sh'] : null, $iss, $metrik, $isi['RISKDATA'] ?? null, $eps);
        } catch (\Throwable $e) {
            Log::warning("Fundamental {$saham->code} gagal dihitung ulang: {$e->getMessage()}");

            return false;
        }
        if (!$baru) {
            return false;
        }
        if (json_encode($baru) !== json_encode($isi['QREAL'] ?? null)) {
            self::ganti($jalur, json_encode(['QREAL' => $baru] + $isi, JSON_UNESCAPED_SLASHES));
        }

        return $iss[0] ?? false;
    }

    /** Ringkasan per emiten di data inti (kartu atas, daftar, DCF). Yang harganya sudah berganti berarti baru dibangun proses lain, jadi dibiarkan. */
    private function simpanInti(array $c, bool $selesai = false): array
    {
        $baru = array_filter($c['sudah'], 'is_array');
        if (!$baru && !$selesai) {
            return $c;
        }
        $inti = $this->bacaInti();
        if (count($inti['iss'] ?? []) >= 100) {
            foreach ($inti['iss'] as &$x) {
                if (isset($baru[$x['c']]) && (float) $x['px'] === (float) $baru[$x['c']]['px']) {
                    $x = $baru[$x['c']] + $x;
                }
            }
            unset($x);
            if ($selesai) {
                $inti['INDDATA'] = $this->rasioIndustri($inti['iss'], $this->rasioTampil(array_column($inti['iss'], 'c')), $this->bacaPeHarian(storage_path('app/pe_sektor_harian.csv')));
            }
            $inti['updated_at'] = date('Y-m-d H:i:s');
            self::ganti(self::berkasInti(), 'window.__TERMINAL_DB = ' . json_encode($inti, JSON_UNESCAPED_SLASHES) . ";\n");
        }
        $c['sudah'] = array_map(fn ($x) => (bool) $x, $c['sudah']);

        return $c;
    }

    /** Deret rasio semua emiten dari berkasnya yang sekarang, untuk menghitung ulang rasio sektor dan sub-sektor. Dibaca satu per satu supaya memorinya kecil. */
    private function rasioTampil(array $kode): array
    {
        $hasil = [];
        foreach ($kode as $k) {
            $q = json_decode((string) @file_get_contents(storage_path("app/terminal/terminal-data/{$k}.json")), true)['QREAL'] ?? null;
            if (!empty($q['periods'])) {
                $hasil[$k] = array_intersect_key($q, array_flip(['periods', 'per', 'pbv', 'ni_ttm', 'ni', 'eq', 'der', 'bvps', 'eps', 'rev_ttm', 'px', 'sh']));
            }
        }

        return $hasil;
    }

    private function bacaInti(): array
    {
        return json_decode(rtrim((string) preg_replace('/^window\.__TERMINAL_DB\s*=\s*/', '', (string) @file_get_contents(self::berkasInti())), ";\n\r "), true) ?: [];
    }

    private function mengalah(): ?string
    {
        return self::sekitarJadwal() ? 'mendekati jadwal 19.00' : app(PengisiLaporan::class)->serverSibuk('artisan (fs:isi|terminal:build-data|terminal:sinyal|watchlist:calculate|watchlist:uji-pola|eod:import-stored-files)');
    }

    /** Data EOD masuk mulai 16.45 dan dibangun 19.00, dan hasil bangunan itu sudah memakai kode yang sama. */
    private static function sekitarJadwal(): bool
    {
        $jam = now('Asia/Jakarta')->format('H:i');

        return $jam >= '16:40' && $jam < '20:00';
    }

    private static function ganti(string $jalur, string|false $isi): void
    {
        $sementara = "{$jalur}.tmp." . getmypid();
        if ($isi === false || @file_put_contents($sementara, $isi) !== strlen($isi) || !@rename($sementara, $jalur)) {
            @unlink($sementara);

            throw new \RuntimeException("Tidak bisa menulis {$jalur}");
        }
        @chmod($jalur, 0664);
    }

    private static function berkasInti(): string
    {
        return storage_path('app/terminal/avenir-terminal-data.js');
    }

    /** @return array{versi: string, selesai: ?string, coba: int, sudah: array|int} */
    private static function catatan(): array
    {
        $c = json_decode((string) @file_get_contents(storage_path('app/terminal/fundamental-sekali.json')), true);

        return ($c['versi'] ?? null) === self::VERSI ? $c : ['versi' => self::VERSI, 'selesai' => null, 'coba' => 0, 'sudah' => []];
    }

    private static function catat(array $c): void
    {
        self::ganti(storage_path('app/terminal/fundamental-sekali.json'), json_encode($c));
    }
}
