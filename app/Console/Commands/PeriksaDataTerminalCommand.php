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
    /** Pendapatan setahun lebih dari sekian kali aset hanya terjadi kalau satuannya beda. Di bawah batas kecilnya, pendapatan kuartal itu memang nyaris tidak ada. */
    private const PORSI_ASET = [0.004, 20];
    private const JENIS = [
        'satuan' => 'Angka melompat lebih dari 100 kali dari kuartal sebelumnya, dugaan salah satuan atau mata uang',
        'nyaris_nol' => 'Melompat lebih dari 100 kali karena salah satu kuartalnya nyaris nol, sedangkan angkanya cocok dengan laporan. Biasanya memang begitu, tidak dihitung salah satuan',
        'eps' => 'EPS tidak cocok dengan laba dibagi jumlah saham',
        'rasio' => 'P/E atau P/BV di luar batas wajar',
        'celah' => 'Kuartal kosong di tengah riwayat. Sebabnya di dalam kurung. Tanpa keterangan berarti angkanya hilang saat dihitung',
        'ttm' => 'TTM laba kosong di kuartal terakhir, garis P/E berhenti. Di dalam kurung laporan yang dibutuhkan tapi tidak ada',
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
        $iss = array_map(fn ($x) => array_intersect_key($x, ['c' => 1, 's' => 1, 'si' => 1, 'px' => 1]), $inti['iss'] ?? []);
        $hari = end($inti['DATES']) ?: null;
        $temuan = array_fill_keys(array_keys(self::JENIS), []);
        $temuan['subsektor'] = self::subSektor($inti['INDDATA'] ?? [], array_count_values(array_filter(array_column($iss, 'si'))));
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
            $h['harga'] = 'sampai ' . end($tanggal) . (($iss['c'] ?? '') === 'IHSG' ? ' (indeks, sumbernya bukan ringkasan saham)' : '');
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

        $lompat = $kecil = $celah = [];
        $bulan = fn (int $i) => (int) substr((string) $periode[$i], 0, 4) * 4 + intdiv((int) substr((string) $periode[$i], 5, 2), 3);
        $sebab = array_column($q['kosong'] ?? [], 1, 0);
        // Batas bawahnya supaya emiten yang angkanya hampir nol tidak ikut tercatat: 10 miliar, atau Rp10 per saham.
        foreach (['rev' => 'pendapatan', 'as' => 'aset', 'eps' => 'EPS', 'bvps' => 'nilai buku per saham'] as $k => $nama) {
            $lalu = $di = null;
            for ($i = max(0, $n - self::KUARTAL); $i <= $n; $i++) {
                if ($k === 'as' && $i > 0 && $i > $n - self::KUARTAL) {
                    for ($m = $bulan($i - 1) + 1; $m < $bulan($i); $m++) {
                        $celah[$m] = (($m - 1) % 4 + 1) . 'Q' . substr((string) intdiv($m - 1, 4), 2) . ' (' . ($sebab[substr((string) intdiv($m - 1, 4), 2) . ' Q' . (($m - 1) % 4 + 1)] ?? 'laporannya belum ada') . ')';
                    }
                }
                $v = $nilai($k, $i);
                if ($v === null || $v == 0) {
                    if ($v === null && $lalu !== null && in_array($k, ['rev', 'as'], true) && $i < $n) {
                        $celah[$bulan($i)] = $kuartal($i) . (isset($sebab[$q['labels'][$i] ?? '']) ? " ({$sebab[$q['labels'][$i]]})" : '');
                    }
                    continue;
                }
                if ($lalu !== null && max(abs($v), abs($lalu)) > 10 && ($r = max(abs($v / $lalu), abs($lalu / $v))) >= self::LOMPAT) {
                    $isi = "{$nama} {$kuartal($i)} " . self::angka($lalu) . ' ke ' . self::angka($v) . ' (' . self::angka($r) . 'x)';
                    self::wajar($k, $nilai, abs($v) > abs($lalu) ? $i : $di, abs($v) > abs($lalu) ? $di : $i) ? $kecil[] = $isi : $lompat[] = $isi;
                }
                [$lalu, $di] = [$v, $i];
            }
        }
        ksort($celah);
        $h += $lompat ? ['satuan' => implode(', ', array_slice($lompat, 0, 3))] : [];
        $h += $kecil ? ['nyaris_nol' => implode(', ', array_slice($kecil, 0, 3))] : [];
        $h += $celah ? ['celah' => implode(' ', $celah)] : [];

        $laba = $nilai('po_ttm', $n) ?? $nilai('ni_ttm', $n);
        [$eps, $saham] = [$nilai('eps', $n), $nilai('sh', $n)];
        if ($laba === null) {
            // Setahun lalu dan periode yang sama tahun lalu
            $ada = array_map($bulan, array_keys($periode));
            $butuh = $bulan($n) % 4 === 0 ? [] : array_diff([$bulan($n) - (($bulan($n) - 1) % 4 + 1), $bulan($n) - 4], $ada);
            $h['ttm'] = $kuartal($n) . ($butuh ? ' (' . implode(', ', array_map(fn ($m) => (($m - 1) % 4 + 1) . 'Q' . substr((string) intdiv($m - 1, 4), 2), $butuh)) . ' tidak ada)' : '');
        } elseif ($eps !== null && $saham > 0) {
            $hitung = $laba * 1e9 / $saham;
            if (max(abs($eps), abs($hitung)) > 1 && ($eps * $hitung <= 0 || max($eps / $hitung, $hitung / $eps) > 1.5)) {
                $h['eps'] = 'tampil ' . self::angka($eps) . ', dari laba ' . self::angka($hitung);
            }
        }
        [$pe, $pbv] = [$nilai('per', $n), $nilai('pbv', $n)];
        $rasio = array_filter([$pe !== null && $pe > 0 && $pe < 0.5 ? 'P/E ' . self::angka($pe) : null, $pbv !== null && ($pbv > 100 || ($pbv > 0 && $pbv < 0.02)) ? 'P/BV ' . self::angka($pbv) : null]);
        // Harga yang tidak bergerak berbulan-bulan (disuspensi, SCPI) membuat rasionya tidak masuk akal walau laporannya benar.
        $tutup = array_slice($isi['RISKDATA']['close'] ?? [], -60);
        $diam = count($tutup) >= 20 && count(array_unique($tutup)) === 1 ? ' (harganya tidak bergerak)' : '';
        $h += $rasio ? ['rasio' => implode(', ', $rasio) . $diam] : [];
        if (($q['kas_ytd']['cfo'][$n] ?? null) !== null && ($q['kas_ytd']['capex'][$n] ?? null) === null && !str_contains(strtolower((string) ($iss['s'] ?? '')), 'financ')) {
            $h['capex'] = $kuartal($n);
        }

        return $h;
    }

    /**
     * Lompatannya memang ada di laporan, bukan salah satuan. Pendapatan: yang besar masih wajar terhadap asetnya dan yang kecil memang nyaris nol.
     * EPS dan nilai buku per saham: kedua titiknya cocok dengan laba dan ekuitas dibagi jumlah saham.
     */
    private static function wajar(string $k, callable $nilai, int $besar, int $kecil): bool
    {
        if ($k === 'rev') {
            [$a, $b] = [$nilai('as', $besar), $nilai('as', $kecil)];

            return $a > 0 && $b > 0 && $a / $b < self::LOMPAT && $b / $a < self::LOMPAT && abs($nilai('rev', $besar)) * 4 / $a <= self::PORSI_ASET[1] && abs($nilai('rev', $kecil)) * 4 / $b <= self::PORSI_ASET[0];
        }
        if (!in_array($k, ['eps', 'bvps'], true)) {
            return false;
        }
        foreach ([$besar, $kecil] as $i) {
            $dasar = $k === 'eps' ? $nilai('po_ttm', $i) ?? $nilai('ni_ttm', $i) : $nilai('eq', $i);
            $saham = $nilai('sh', $i);
            // Laba atau ekuitas yang satuannya salah ikut melompat, jadi asetnya juga dilihat.
            if (!$dasar || !($saham > 0) || abs($nilai($k, $i) - $dasar * 1e9 / $saham) > max(1, abs($dasar * 1e9 / $saham) * 0.5) || !($nilai('as', $i) > 0) || abs($dasar) > $nilai('as', $i) * 3) {
                return false;
            }
        }
        [$a, $b] = [$nilai('as', $besar), $nilai('as', $kecil)];

        return $a / $b < self::LOMPAT && $b / $a < self::LOMPAT;
    }

    /**
     * @param array<string, int> $anggota jumlah emiten tiap sub-sektor. Yang isinya satu dua emiten bergerak seperti sahamnya sendiri, jadi tidak dinilai
     * @return list<string>
     */
    public static function subSektor(array $ind, array $anggota = []): array
    {
        $h = [];
        foreach ($ind['ind'] ?? [] as $k => $d) {
            // Tiap kelompok disimpan juga dengan nama berhuruf besar dan dengan kodenya.
            if ($k !== ($d['n'] ?? null) || isset($anggota[$k]) && $anggota[$k] < 3) {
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
