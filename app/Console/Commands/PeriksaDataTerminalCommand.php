<?php

namespace App\Console\Commands;

use App\Services\LaporanKeuangan\PengisiLaporan;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Memeriksa angka Fundamental semua emiten dan sub-sektor sesudah data Terminal selesai dihitung, supaya yang janggal ketahuan sebelum pemakai melihatnya.
 *
 * Hanya membaca hasilnya. Temuannya ditulis ke api_sync_logs (provider pemeriksa-terminal), satu baris per jenis, dan menggantikan temuan sebelumnya:
 * SELECT endpoint, status, error_message FROM api_sync_logs WHERE provider = 'pemeriksa-terminal'
 * Berkas emiten dibuka satu per satu, jadi memorinya kecil.
 */
class PeriksaDataTerminalCommand extends Command
{
    public const PROVIDER = 'pemeriksa-terminal';
    /** Kuartal terakhir yang dilihat. Lompatan yang lebih lama jarang tampil di kartu. */
    private const KUARTAL = 12;
    /** Naik atau turun sebanyak ini dalam satu kuartal hanya wajar kalau satuannya salah (1.000 kali) atau dolar terbaca rupiah (sekitar 17.000 kali). */
    private const LOMPAT = 100;
    private const JENIS = [
        'satuan' => 'Angka melompat lebih dari 100 kali dari kuartal sebelumnya, dugaan salah satuan atau mata uang',
        'eps' => 'EPS tidak cocok dengan laba dibagi jumlah saham',
        'rasio' => 'P/E atau P/BV di luar batas wajar',
        'celah' => 'Kuartal kosong di tengah riwayat',
        'ttm' => 'TTM kosong di kuartal terakhir, garis P/E berhenti',
        'harga' => 'Harga berhenti sebelum hari bursa terakhir',
        'kartu' => 'Kartu kosong atau tertinggal padahal ringkasan di database ada',
        'capex' => 'Arus kas terbaca tapi capex tidak ada',
        'subsektor' => 'P/E sub-sektor melompat dari kuartal sebelumnya',
    ];

    protected $signature = 'terminal:periksa-data {--paksa : Periksa walau datanya belum berubah}';
    protected $description = 'Periksa angka Fundamental semua emiten dan sub-sektor, lalu catat yang janggal';

    /** Data Terminal lebih baru daripada pemeriksaan terakhir. */
    public static function perlu(): bool
    {
        clearstatcache();

        return is_file(self::inti()) && filemtime(self::inti()) > (int) @filemtime(self::tanda()) && !BangunFundamentalSekaliCommand::perlu() && !BangunFundamentalSekaliCommand::sedangJalan();
    }

    public function handle(): int
    {
        if (!$this->option('paksa') && !self::perlu()) {
            return 0;
        }
        if ($sebab = app(PengisiLaporan::class)->serverSibuk('artisan (terminal:build-data|terminal:fundamental-sekali|watchlist:calculate)')) {
            $this->info("Ditunda: {$sebab}");

            return 0;
        }
        $mulai = now();
        $umur = filemtime(self::inti());
        $inti = json_decode(rtrim((string) preg_replace('/^window\.__TERMINAL_DB\s*=\s*/', '', (string) file_get_contents(self::inti())), ";\n\r "), true) ?: [];
        $iss = array_map(fn ($x) => array_intersect_key($x, ['c' => 1, 's' => 1, 'px' => 1]), $inti['iss'] ?? []);
        $hari = end($inti['DATES']) ?: null;
        $temuan = array_fill_keys(array_keys(self::JENIS), []);
        $temuan['subsektor'] = self::subSektor($inti['INDDATA'] ?? []);
        unset($inti);

        $terakhir = [];
        foreach (DB::table('emiten_financials')->where('period_type', 'Quarterly')->whereNotNull('total_assets')->selectRaw('kode, year, MAX(quarter) as q')->groupBy('kode', 'year')->orderBy('year')->get() as $r) {
            if (preg_match('/([1-4])/', (string) $r->q, $m)) {
                $terakhir[strtoupper(str_replace('.JK', '', trim((string) $r->kode)))] = sprintf('%d-%02d', $r->year, $m[1] * 3);
            }
        }
        foreach ($iss as $x) {
            $isi = json_decode((string) @file_get_contents(storage_path("app/terminal/terminal-data/{$x['c']}.json")), true) ?: [];
            foreach (self::emiten($isi, $x, $terakhir[$x['c']] ?? null, $hari) as $jenis => $nilai) {
                $temuan[$jenis][] = "{$x['c']} {$nilai}";
            }
        }

        $this->catat($temuan, $mulai, count($iss));
        @touch(self::tanda(), $umur);

        return 0;
    }

    /**
     * @param array $isi isi berkas satu emiten
     * @param ?string $terakhir bulan laporan terbaru di ringkasan, misalnya 2026-09
     * @return array<string, string> jenis => nilai yang janggal
     */
    public static function emiten(array $isi, array $iss, ?string $terakhir, ?string $hari): array
    {
        $q = $isi['QREAL'] ?? [];
        $periode = $q['periods'] ?? [];
        $h = [];
        $tanggal = $isi['RISKDATA']['dates'] ?? [];
        if ($hari && $tanggal && end($tanggal) < $hari && ($iss['px'] ?? 0) > 0) {
            $h['harga'] = 'sampai ' . end($tanggal);
        }
        if (!$periode) {
            return $h + ($terakhir ? ['kartu' => "kosong, ringkasan sampai {$terakhir}"] : []);
        }
        $n = count($periode) - 1;
        $kini = substr((string) $periode[$n], 0, 7);
        if ($terakhir && $kini < $terakhir) {
            $h['kartu'] = "sampai {$kini}, ringkasan sampai {$terakhir}";
        }
        $nilai = fn (string $k, int $i) => isset($q[$k][$i]) && is_numeric($q[$k][$i]) ? (float) $q[$k][$i] : null;
        $kuartal = fn (int $i) => ((int) substr((string) $periode[$i], 5, 2) / 3) . 'Q' . substr((string) $periode[$i], 2, 2);

        $lompat = $celah = [];
        // Batas bawahnya supaya emiten yang angkanya hampir nol tidak ikut tercatat: 10 miliar, atau Rp10 per saham.
        foreach (['rev' => 'pendapatan', 'as' => 'aset', 'eps' => 'EPS', 'bvps' => 'nilai buku per saham'] as $k => $nama) {
            $lalu = null;
            for ($i = max(0, $n - self::KUARTAL); $i <= $n; $i++) {
                $v = $nilai($k, $i);
                if ($v === null || $v == 0) {
                    if ($v === null && $lalu !== null && in_array($k, ['rev', 'as'], true) && $i < $n) {
                        $celah[$kuartal($i)] = $kuartal($i);
                    }
                    continue;
                }
                if ($lalu !== null && max(abs($v), abs($lalu)) > 10 && ($r = max(abs($v / $lalu), abs($lalu / $v))) >= self::LOMPAT) {
                    $lompat[] = "{$nama} {$kuartal($i)} " . self::angka($lalu) . ' ke ' . self::angka($v) . ' (' . self::angka($r) . 'x)';
                }
                $lalu = $v;
            }
        }
        $h += $lompat ? ['satuan' => implode(', ', array_slice($lompat, 0, 3))] : [];
        $h += $celah ? ['celah' => implode(' ', $celah)] : [];

        $laba = $nilai('po_ttm', $n) ?? $nilai('ni_ttm', $n);
        [$eps, $saham] = [$nilai('eps', $n), $nilai('sh', $n)];
        if ($laba === null) {
            $h['ttm'] = $kuartal($n);
        } elseif ($eps !== null && $saham > 0) {
            $hitung = $laba * 1e9 / $saham;
            if (max(abs($eps), abs($hitung)) > 1 && ($eps * $hitung <= 0 || max($eps / $hitung, $hitung / $eps) > 1.5)) {
                $h['eps'] = 'tampil ' . self::angka($eps) . ', dari laba ' . self::angka($hitung);
            }
        }
        [$pe, $pbv] = [$nilai('per', $n), $nilai('pbv', $n)];
        $rasio = array_filter([$pe !== null && $pe > 0 && $pe < 0.5 ? 'P/E ' . self::angka($pe) : null, $pbv !== null && ($pbv > 100 || ($pbv > 0 && $pbv < 0.02)) ? 'P/BV ' . self::angka($pbv) : null]);
        $h += $rasio ? ['rasio' => implode(', ', $rasio)] : [];
        if (($q['kas_ytd']['cfo'][$n] ?? null) !== null && ($q['kas_ytd']['capex'][$n] ?? null) === null && !str_contains(strtolower((string) ($iss['s'] ?? '')), 'financ')) {
            $h['capex'] = $kuartal($n);
        }

        return $h;
    }

    /** @return list<string> */
    public static function subSektor(array $ind): array
    {
        $h = [];
        foreach ($ind['ind'] ?? [] as $k => $d) {
            // Tiap kelompok disimpan juga dengan nama berhuruf besar dan dengan kodenya.
            if ($k !== ($d['n'] ?? null)) {
                continue;
            }
            $pe = $d['pe'] ?? [];
            [$kini, $lalu] = [end($pe) ?: null, $pe[count($pe) - 2] ?? null];
            if ($kini && $lalu && ($kini < 2 || $kini / $lalu > 2.5 || $lalu / $kini > 2.5)) {
                $h[] = "{$k} " . self::angka($lalu) . ' ke ' . self::angka($kini);
            }
        }

        return $h;
    }

    private function catat(array $temuan, \DateTimeInterface $mulai, int $jumlah): void
    {
        $baris = [];
        foreach (self::JENIS as $jenis => $arti) {
            $isi = implode('; ', $temuan[$jenis]);
            $baris[] = ['provider' => self::PROVIDER, 'endpoint' => $jenis, 'status' => (string) count($temuan[$jenis]), 'credits_used' => 0, 'started_at' => $mulai, 'completed_at' => now(),
                'error_message' => mb_strcut("{$arti}. {$isi}", 0, 20000), 'created_at' => now(), 'updated_at' => now()];
        }
        $ringkas = "Pemeriksaan {$jumlah} emiten: " . implode(', ', array_map(fn ($b) => "{$b['endpoint']} {$b['status']}", $baris));
        $this->info($ringkas);
        if (Schema::hasTable('api_sync_logs')) {
            DB::transaction(function () use ($baris) {
                DB::table('api_sync_logs')->where('provider', self::PROVIDER)->delete();
                DB::table('api_sync_logs')->insert($baris);
            });
        }
    }

    private static function angka(float $v): string
    {
        return number_format($v, abs($v) >= 100 ? 0 : 2, ',', '.');
    }

    private static function inti(): string
    {
        return storage_path('app/terminal/avenir-terminal-data.js');
    }

    private static function tanda(): string
    {
        return storage_path('app/terminal/periksa-data.tanda');
    }
}
