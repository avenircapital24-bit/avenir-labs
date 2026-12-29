<?php

namespace App\Services\LaporanKeuangan;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Mengisi capex dan free cash flow di emiten_financials dari laporan arus kas yang sudah masuk tabel fs_*.
 *
 * Pembaca ringkasan (parse_idx_xbrl.py) baru mengambil capex sejak 28 Des 2026, jadi laporan yang dibaca sebelum itu tersimpan tanpa capex.
 * Capex adalah semua pembelian aset produktif jangka panjang (daftarnya di AKUN), FCF adalah arus kas operasi dikurangi capex. Definisinya satu
 * untuk semua emiten dan sama dengan pembaca itu. Total arus investasi tidak pernah dipakai, karena isinya juga akuisisi dan penempatan dana.
 *
 * Yang diisi hanya baris yang capex-nya kosong atau masih memakai definisi lama (aset tetap saja), dan hanya kalau arus kas operasinya sama dengan
 * yang di laporan. Itu sekaligus memastikan periode, mata uang, dan satuannya sama. Aman diulang.
 */
class PengisiCapex
{
    /** Nilai sebelum diubah, satu baris JSON per periode, untuk batalkan(). */
    private const CATATAN = 'capex-sebelum-diisi.jsonl';
    private const ASET_TETAP = 'pembayaran untuk perolehan aset tetap';

    /** Harus sama dengan AKUN_CAPEX di scripts/parse_idx_xbrl.py. */
    public const AKUN = [
        self::ASET_TETAP,
        'pembayaran uang muka pembelian aset tetap',
        'pembayaran untuk perolehan aset takberwujud',
        'pembayaran untuk perolehan persediaan hewan ternak produksi',
        'pembayaran untuk perolehan hutan tanaman industri',
        'pembayaran untuk perolehan tanaman perkebunan',
        'pembayaran untuk perolehan aset minyak dan gas bumi',
        'pembayaran untuk perolehan aset eksplorasi dan evaluasi',
        'pembayaran untuk perolehan properti pertambangan',
        'pembayaran untuk perolehan hak penguasaan jalan tol',
    ];
    private const OPERASI = ['jumlah arus kas bersih yang diperoleh dari (digunakan untuk) aktivitas operasi', 'jumlah arus kas bersih dari (untuk) aktivitas operasi'];

    /**
     * @param list<string>|null $kode null untuk semua emiten yang laporannya sudah masuk
     * @return array{emiten:int, terisi:int, berubah:int, emiten_terisi:int, tanpa_akun:int, tidak_cocok:int, keuangan:int}
     */
    public function isi(?array $kode = null, bool $tulis = true, ?callable $kabar = null): array
    {
        $hasil = ['emiten' => 0, 'terisi' => 0, 'berubah' => 0, 'emiten_terisi' => 0, 'tanpa_akun' => 0, 'tidak_cocok' => 0, 'keuangan' => 0];
        if (!Schema::hasTable('fs_filings') || !Schema::hasTable('emiten_financials')) {
            return $hasil;
        }
        $semua = DB::table('fs_filings')->where('is_current_published', true)->when($kode, fn ($q) => $q->whereIn('kode', $kode))->distinct()->orderBy('kode')->pluck('kode');
        foreach ($semua as $k) {
            $hasil['emiten']++;
            $sebelum = $hasil;
            foreach ($this->satu($k, $tulis) as $jenis => $n) {
                $hasil[$jenis] += $n;
            }
            if ($hasil['terisi'] > $sebelum['terisi']) {
                $hasil['emiten_terisi']++;
                $kabar && $kabar("{$k}: " . ($hasil['terisi'] - $sebelum['terisi']) . ' periode' . (($n = $hasil['berubah'] - $sebelum['berubah']) ? ", {$n} di antaranya mengganti angka lama" : ''));
            }
        }

        return $hasil;
    }

    /** @return array<string, int> */
    private function satu(string $kode, bool $tulis): array
    {
        $n = ['terisi' => 0, 'berubah' => 0, 'tanpa_akun' => 0, 'tidak_cocok' => 0, 'keuangan' => 0];
        $baris = DB::table('emiten_financials')->where('kode', $kode)->whereNotNull('operating_cash_flow')
            ->get(['id', 'year', 'quarter', 'period_type', 'currency', 'operating_cash_flow', 'capex', 'free_cash_flow']);
        if ($baris->isEmpty()) {
            return $n;
        }
        $ubah = [];
        [$laporan, $keuangan] = $this->arusKas($kode);
        foreach ($baris->groupBy('year') as $setahun) {
            $pasangan = $setahun->map(fn ($b) => [$b, ...$this->cocokkan($b, $laporan)]);
            // Kuartal dihitung dari selisih angka kumulatif, jadi satu tahun harus memakai satu definisi. Kalau ada capex lama yang laporannya belum masuk
            // sehingga tidak bisa dihitung ulang, tahun itu tetap memakai aset tetap saja sampai laporannya ada.
            $lama = $pasangan->contains(fn ($p) => $p[0]->capex !== null && !($p[2] && ($this->sama($p[0], $p[2][0], false) || $this->sama($p[0], $p[2][0], true))));
            foreach ($pasangan as [$b, $ada, $cocok]) {
                if (!$ada || $keuangan) {
                    $n['keuangan'] += $ada && $b->capex === null ? 1 : 0;
                    continue;
                }
                if (!$cocok) {
                    $n['tidak_cocok'] += $b->capex === null ? 1 : 0;
                    continue;
                }
                $capex = $this->capex($cocok[0], $lama);
                if ($capex === null) {
                    $n['tanpa_akun'] += $b->capex === null ? 1 : 0;
                    continue;
                }
                if ($b->capex !== null && ($lama || $this->sama($b, $cocok[0], false))) {
                    continue;
                }
                $n['terisi']++;
                $n['berubah'] += $b->capex !== null || $b->free_cash_flow !== null ? 1 : 0;
                $ubah[] = ['id' => $b->id, 'kode' => $kode, 'lama' => [$b->capex, $b->free_cash_flow], 'baru' => [$capex, round((float) $b->operating_cash_flow - $capex, 2)]];
            }
        }
        if ($tulis && $ubah) {
            $this->tulis($ubah);
        }

        return $n;
    }

    private function tulis(array $ubah): void
    {
        $catatan = Storage::disk('local')->path(self::CATATAN);
        if (file_put_contents($catatan, implode('', array_map(fn ($u) => json_encode($u) . "\n", $ubah)), FILE_APPEND | LOCK_EX) === false) {
            throw new \RuntimeException('Nilai lama tidak bisa dicatat, jadi tidak ada yang diubah.');
        }
        DB::transaction(function () use ($ubah) {
            foreach ($ubah as $u) {
                // updated_at tidak disentuh, supaya tanggal data laporannya tetap tanggal saat laporannya dibaca.
                DB::table('emiten_financials')->where('id', $u['id'])->update(['capex' => $u['baru'][0], 'free_cash_flow' => $u['baru'][1]]);
            }
        });
    }

    /** Kembalikan semua nilai sebelum diisi. Baris yang sesudahnya sudah diubah hal lain, misalnya unggahan baru, tidak disentuh. */
    public function batalkan(): int
    {
        $catatan = Storage::disk('local')->path(self::CATATAN);
        $baris = is_file($catatan) ? array_reverse(file($catatan, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES)) : [];
        $n = 0;
        DB::transaction(function () use ($baris, &$n) {
            foreach ($baris as $b) {
                $u = json_decode($b, true);
                $kini = DB::table('emiten_financials')->where('id', $u['id'])->value('capex');
                if ($kini !== null && abs((float) $kini - (float) $u['baru'][0]) < 0.01) {
                    $n += DB::table('emiten_financials')->where('id', $u['id'])->update(['capex' => $u['lama'][0], 'free_cash_flow' => $u['lama'][1]]);
                }
            }
        });
        if ($baris) {
            rename($catatan, $catatan . '.dibatalkan-' . date('Ymd-His'));
        }

        return $n;
    }

    /** @return array{0: bool, 1: list<array{0: float, 1: array<string, float>}>} ada laporannya atau tidak, dan laporan yang arus kas operasinya sama */
    private function cocokkan(object $b, array $laporan): array
    {
        $kuartal = $b->period_type === 'Annual' || $b->quarter === 'Q4' ? 'FY' : $b->quarter;
        $calon = $laporan["{$b->year}-{$kuartal}"] ?? [];
        foreach ($calon as [$operasi, $dolar, $akun]) {
            if (($kali = $this->pengali((float) $b->operating_cash_flow, $operasi, $dolar && $b->currency !== 'USD')) !== null) {
                return [true, [[$kali, $akun]]];
            }
        }

        return [(bool) $calon, []];
    }

    /** @param array{0: float, 1: array<string, float>} $isi */
    private function capex(array $isi, bool $lama): ?float
    {
        [$kali, $akun] = $isi;
        $akun = $lama ? array_intersect_key($akun, [self::ASET_TETAP => 1]) : $akun;

        return $akun ? round(array_sum($akun) * $kali, 2) : null;
    }

    private function sama(object $b, array $isi, bool $lama): bool
    {
        $x = $this->capex($isi, $lama);

        return $x !== null && abs(abs((float) $b->capex) - $x) <= max(0.011, $x * 1e-6);
    }

    /**
     * Arus kas operasi dan capex kumulatif per periode dari laporan yang tayang. Kolom pembanding dipakai untuk periode setahun sebelumnya,
     * sesudah laporan aslinya.
     *
     * @return array{0: array<string, list<array{0: float, 1: bool, 2: array<string, float>}>>, 1: bool}
     */
    private function arusKas(string $kode): array
    {
        $baris = DB::table('fs_filings as f')
            ->join('fs_filing_sheets as s', fn ($j) => $j->on('s.filing_id', '=', 'f.id')->where('s.statement_type', 'cashflow')->where('s.chosen', true))
            ->join('fs_source_lines as l', 'l.filing_sheet_id', '=', 's.id')
            ->join('fs_fact_values as v', 'v.source_line_id', '=', 'l.id')
            ->where('f.kode', $kode)->where('f.is_current_published', true)
            ->where(fn ($q) => $q->where('l.original_label_id', 'like', 'Pembayaran%')->orWhere('l.original_label_id', 'like', 'Jumlah arus kas%operasi%'))
            ->get(['f.id', 'f.currency', 's.sheet_name', 'l.original_label_id as label', 'v.period_key', 'v.is_comparative', 'v.normalized_numeric as nilai']);

        $peta = [];
        $keuangan = false;
        foreach ($baris as $b) {
            // Digit pertama nama lembar IDX adalah jenis laporannya: 4 bank, 5 sekuritas, 6 asuransi, 8 pembiayaan. FCF tidak bermakna di sana.
            $keuangan = $keuangan || preg_match('/^[4568]\d{6}/', (string) $b->sheet_name);
            $label = mb_strtolower(trim((string) $b->label));
            if ($b->nilai === null || !($operasi = in_array($label, self::OPERASI, true)) && !in_array($label, self::AKUN, true)) {
                continue;
            }
            $kunci = $b->period_key . '|' . (int) $b->is_comparative . '|' . $b->id;
            $peta[$kunci] ??= ['operasi' => null, 'dolar' => $b->currency === 'USD', 'akun' => []];
            if ($operasi) {
                $peta[$kunci]['operasi'] ??= (float) $b->nilai;
            } else {
                // Akun pembayaran ada yang ditulis minus, padahal artinya sama-sama uang keluar.
                $peta[$kunci]['akun'][$label] ??= abs((float) $b->nilai);
            }
        }
        ksort($peta);
        $hasil = [];
        foreach ($peta as $kunci => $isi) {
            if ($isi['operasi'] !== null) {
                $hasil[explode('|', $kunci)[0]][] = array_values($isi);
            }
        }

        return [$hasil, $keuangan];
    }

    /**
     * Satuan baris dibanding laporannya: 1, atau kelipatan seribu untuk data lama yang disimpan dalam ribu, juta, atau miliar. Null kalau angkanya beda.
     * Sebagian laporan dolar dulu disimpan dalam rupiah dengan satu kurs bulat; kurs itu dipakai juga untuk capex-nya.
     */
    private function pengali(float $tersimpan, float $laporan, bool $dirupiahkan): ?float
    {
        if ($laporan == 0.0) {
            return $tersimpan == 0.0 ? 1.0 : null;
        }
        foreach ([1.0, 1e-3, 1e-6, 1e-9] as $kali) {
            $harap = $laporan * $kali;
            if (abs($harap) >= 1 && abs($tersimpan - $harap) <= max(0.011, abs($harap) * 0.0005)) {
                return $kali;
            }
        }
        $kurs = $tersimpan / $laporan;
        if ($dirupiahkan && $kurs >= 8000 && $kurs <= 25000 && abs($kurs - round($kurs)) < 0.005) {
            return round($kurs);
        }

        return null;
    }
}
