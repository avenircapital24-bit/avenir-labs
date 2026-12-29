<?php

namespace App\Services\LaporanKeuangan;

/**
 * Menyusun baris satu lembar laporan IDX: mana judul, mana rincian, mana jumlah, siapa induknya, dan apa kuncinya.
 * Dipakai saat file disimpan dan saat membaca data lama yang disimpan pembaca file versi pertama.
 */
class SusunanBaris
{
    /** Baris yang mengurangi, padahal di xlsx IDX angkanya ditulis positif. Diuji ke jumlahnya, lihat tests/Feature/LaporanKeuanganTest. */
    private const PENGURANG = [
        'balance' => '/^(cadangan kerugian penurunan nilai|saham tre(a)?suri)/iu',
        'income' => '/^(beban|premi reasuransi|pembentukan|penyisihan|kenaikan \(penurunan\) estimasi liabilitas klaim)/iu',
        'cashflow' => '/^(pembayaran|beban|pengeluaran kas|penempatan |uang muka dan pinjaman diberikan)/iu',
    ];

    public static function kunci(string $label): string
    {
        $s = trim(preg_replace('/[^a-z0-9]+/', '_', mb_strtolower($label)), '_');

        return strlen($s) > 100 ? substr($s, 0, 90) . '_' . substr(md5($s), 0, 8) : $s;
    }

    /**
     * Akun yang angka sejak awal tahunnya hanya bisa bertambah: penerimaan dan pembayaran bruto, pendapatan, beban.
     * Yang memang bisa berbalik (pos "lainnya", selisih kurs, nilai wajar, penyisihan, pajak, laba rugi, dan nama yang memakai tanda kurung) tidak termasuk.
     */
    public static function hanyaBertambah(string $label): bool
    {
        return self::bruto($label) && !str_contains(mb_strtolower($label), 'lainnya');
    }

    /** Pos bruto "lainnya", di laba rugi maupun arus kas: isinya bisa dipindah ke akun lain, jadi angka sejak awal tahunnya bisa turun. */
    public static function lainnyaBruto(string $label): bool
    {
        return self::bruto($label) && str_contains(mb_strtolower($label), 'lainnya');
    }

    private static function bruto(string $label): bool
    {
        return preg_match('/^(pendapatan|penghasilan|penjualan|penerimaan|pencairan|pembayaran|premi|klaim|beban|biaya)\b/iu', trim($label))
            && !preg_match('/\(|komprehensif|kurs|nilai wajar|penyisihan|penurunan nilai|cadangan|pemulihan|pembalikan|pajak|laba|rugi|transaksi perdagangan|bukan operasional|non-operasional|neto|bersih/iu', $label);
    }

    public static function perSaham(string $label): bool
    {
        return stripos($label, 'per saham') !== false;
    }

    public static function jumlah(string $label): bool
    {
        return (bool) preg_match('/^(jumlah|total)\b/iu', $label);
    }

    /** Jumlah sebagian yang tidak diawali kata "Jumlah". */
    public static function jumlahSebagian(string $label): bool
    {
        return (bool) preg_match('/^(kas diperoleh dari \(digunakan untuk\) operasi|arus kas sebelum perubahan)/iu', $label);
    }

    public static function mengurangi(string $jenis, string $label): bool
    {
        return isset(self::PENGURANG[$jenis]) && (bool) preg_match(self::PENGURANG[$jenis], $label);
    }

    /**
     * @param  list<array{baris:int, label:string, indent:int, ada:bool}>  $baris  seluruh baris lembar, urut, termasuk yang kosong
     * @return array<int, array{kunci:string, induk:?int, peran:string}>  hanya baris yang berisi angka dan judul di atasnya, dengan nomor baris sebagai kunci
     */
    public static function susun(array $baris): array
    {
        // Judul baru diakui kalau baris sesudahnya menjorok dan bukan "Jumlah"; judul dan rincian yang namanya sama punya kunci berbeda.
        $judul = $kunci = [];
        foreach ($baris as $i => $b) {
            $berikut = $baris[$i + 1] ?? null;
            $judul[$i] = !$b['ada'] && $berikut && $berikut['indent'] > $b['indent'] && !self::jumlah($berikut['label']);
            $kunci[$i] = self::kunci($b['label']) . ($judul[$i] ? '~j' : '');
        }
        $kembar = array_count_values($kunci);
        $tumpuk = $hasil = $pakai = $hitung = [];

        foreach ($baris as $i => $b) {
            while ($tumpuk && end($tumpuk)['indent'] >= $b['indent']) {
                array_pop($tumpuk);
            }
            $induk = $tumpuk ? end($tumpuk) : null;
            $k = $kunci[$i];
            // Nama yang muncul dua kali di satu lembar (mis. "Beban operasional lainnya") dibedakan dari judul di atasnya.
            if ($kembar[$k] > 1) {
                $k .= $induk ? '~' . substr(md5($induk['kunci']), 0, 6) : '~0';
                $hitung[$k] = ($hitung[$k] ?? 0) + 1;
                $k .= $hitung[$k] > 1 ? '~' . $hitung[$k] : '';
            }
            $peran = match (true) {
                $judul[$i] => 'HEADING',
                self::perSaham($b['label']) => 'EPS',
                self::jumlah($b['label']) => 'TOTAL',
                default => 'DETAIL',
            };
            $hasil[$b['baris']] = ['kunci' => $k, 'induk' => $induk['baris'] ?? null, 'peran' => $peran];
            if ($judul[$i]) {
                $tumpuk[] = ['indent' => $b['indent'], 'baris' => $b['baris'], 'kunci' => $k];
            }
            if ($b['ada']) {
                for ($n = $b['baris']; $n !== null && !isset($pakai[$n]); $n = $hasil[$n]['induk']) {
                    $pakai[$n] = true;
                }
            }
        }

        return array_intersect_key($hasil, $pakai);
    }

    /** Pembulatan yang ditulis di file bisa salah: angka sudah penuh tapi mengaku "Jutaan". Aturannya sama dengan parse_rounding_actual di skrip pembaca. */
    public static function skalaSebenarnya(array $angka, int $skala): int
    {
        if ($skala <= 1) {
            return 1;
        }
        $angka = array_filter(array_map(fn ($v) => abs((float) $v), $angka));
        $besar = array_filter($angka, fn ($v) => $v >= $skala);
        $bulat = array_filter($besar, fn ($v) => fmod($v, $skala) == 0.0);

        return count($besar) >= 8 && count($bulat) >= 0.9 * count($besar) && count($besar) >= 0.8 * count($angka) ? 1 : $skala;
    }
}
