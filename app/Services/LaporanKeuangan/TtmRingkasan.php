<?php

namespace App\Services\LaporanKeuangan;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Bahan TTM untuk emiten yang laporan setahun penuhnya belum ada di xlsx: setahun lalu (dari emiten_financials) + sejak awal tahun ini - periode sama tahun lalu.
 *
 * Bahan satu kuartal juga disusun di sini (`kuartal`) kalau xlsx periode sebelumnya tidak ada: 9M26 dari xlsx - 6M26 dari ringkasan. Tidak ada kuartal yang ditaksir.
 *
 * Ringkasan hanya menyimpan sebagian akun, jadi yang berdiri sendiri hanya akun yang terbukti: angkanya di ringkasan sama dengan xlsx di periode yang ada di keduanya.
 * Akun lain digabung jadi satu pos di antara dua jumlah, bernama "Pos lain (belum dirinci)", dan nama akunnya ada di `gabungan`.
 * Tidak ada yang dihitung nol, dan pendapatan tetap mengalir pas sampai laba bersih.
 *
 * Pendapatan setahun penuhnya dipakai kalau (1) ringkasan 9M25-nya terbukti sama dengan pembanding di xlsx, atau (2) ringkasan 9M25-nya kosong atau salah baris tapi
 * besarnya wajar dibanding pembanding di xlsx, atau (3) pendapatannya salah tapi jumlah segmennya wajar. Selain itu TTM-nya tidak dibuat dan diagram tetap memakai
 * angka sejak awal tahun, karena arus tanpa pendapatan yang pasti menyesatkan.
 *
 * Pembanding tahun lalu yang disajikan ulang tidak dicampur dengan setahun penuh versi lama. Kolom pengurangnya ikut dari ringkasan, supaya kuartal penutupnya
 * dihitung dari dua laporan dengan penyajian yang sama. Itu pun hanya kalau ringkasan laporan terbarunya terbukti sama dengan xlsx.
 * Kalau yang disajikan ulang hanya beberapa akun, misalnya biaya yang dipindah dari beban pokok ke beban umum, aturan yang sama dipakai per akun.
 */
class TtmRingkasan
{
    private const BRUTO = 'jumlah_laba_bruto', OPERASIONAL = 'jumlah_laba_operasional', PAJAK = 'jumlah_laba_rugi_sebelum_pajak_penghasilan', BERSIH = 'jumlah_laba_rugi';
    private const INDUK = 'laba_rugi_yang_dapat_diatribusikan_ke_entitas_induk', NONPENGENDALI = 'laba_rugi_yang_dapat_diatribusikan_ke_kepentingan_non_pengendali';
    /** Laba usaha tidak ada barisnya di xlsx emiten umum. Barisnya dibuat di sini kalau hitungannya dari akun xlsx sama dengan ringkasan. */
    private const USAHA = 'laba_usaha_ringkasan';
    /** Sama dengan BUKAN_USAHA di arus-laba-rugi.mjs: pos di bawah laba usaha. */
    private const BUKAN_USAHA = '/^(pendapatan (dividen|bunga|investasi|keuangan)|beban (bunga|pajak final)|bagian atas laba|keuntungan \(kerugian\) (selisih kurs|perubahan nilai wajar|dari transaksi perdagangan efek|atas instrumen))/i';
    private const JUMLAH = [self::BRUTO => 'gross_profit', self::OPERASIONAL => 'operating_profit', self::PAJAK => 'profit_before_tax', self::BERSIH => 'net_profit'];
    private const LABA = ['profit_before_tax', 'net_profit'];
    /** Sama dengan PENGURANG di arus-laba-rugi.mjs: akun yang mengurangi laba walaupun ditulis positif. */
    private const PENGURANG = '/^(beban|premi (reasuransi|retrosesi)|pembentukan|penyisihan|bahan baku|ujrah dibayar|kerugian lainnya|hak pihak ketiga|kenaikan \(penurunan\) (estimasi liabilitas klaim|liabilitas (manfaat|pemegang)|provisi))/i';
    private const BUNGA = '/^(beban bunga|beban bagi hasil|hak pihak ketiga)/i';
    /** Akun xlsx dan kolom ringkasan yang mungkin berisi angkanya. Dipakai hanya kalau angkanya memang sama. */
    private const AKUN = [
        '/^beban (penjualan|pemasaran)$/i' => ['selling_expenses'],
        '/^beban umum dan administrasi$/i' => ['general_admin_expenses'],
        '/^(pendapatan|keuntungan)( operasional| operasi| usaha)? lainnya$/i' => ['other_operating_income'],
        '/^(beban|kerugian)( operasional| operasi| usaha)? lainnya$/i' => ['other_operating_expenses'],
        '/^pendapatan (keuangan|bunga|investasi)/i' => ['finance_income'],
        '/^beban (bunga|keuangan|pendanaan)/i' => ['finance_cost', 'interest_expense'],
        '/entitas asosiasi/i' => ['share_profit_associate'],
        '/ventura bersama/i' => ['share_profit_jv'],
        '/^beban pajak final$/i' => ['final_tax_expense'],
        '/^pendapatan non-?operasional lainnya$/i' => ['other_non_operating_income'],
        '/^beban non-?operasional lainnya$/i' => ['other_non_operating_expense'],
    ];
    /** Setahun penuh dibagi 9M25 kalau ringkasan 9M25-nya tidak bisa membuktikan barisnya. Pendapatan emiten keuangan lebih rata, jadi rentangnya lebih sempit. */
    private const WAJAR = [0.999, 3], WAJAR_KEUANGAN = [1.15, 1.8];
    /** Kalau barisnya terbukti benar: pendapatan proyek bisa menumpuk di 4Q, dan koreksi atau retur bisa membuat setahunnya sedikit lebih kecil. */
    private const TERBUKTI = [0.5, 20];

    /** @var array<string, array> akun laba rugi xlsx, nilai: [kini, null, pembanding] */
    private array $akun = [];
    private const BELUM = 'Pos lain (belum dirinci)';
    /** Pembanding yang disajikan ulang dibagi angka lamanya. Di luar ini barisnya mungkin bukan akun yang sama. */
    private const ULANG = [0.7, 1.4];

    /** @var list<object> ringkasan [kini, setahun, periode sama tahun lalu], angkanya sudah dalam satuan penuh. Untuk satu kuartal: [kini, kosong, periode sebelumnya] */
    private array $ringkas = [];
    private bool $ulang = false;
    private bool $kuartal = false;

    /**
     * @param array $income laporan laba rugi kumulatif dari PembacaLaporan, dalam mata uang laporannya
     * @param array $balance neraca kumulatifnya, untuk memastikan satuan ringkasan setahun penuh
     * @return array|null bentuknya sama dengan $income dengan tiga kolom; null kalau tidak perlu atau tidak terbukti
     */
    public static function susun(string $kode, array $income, array $balance, string $mataUang): ?array
    {
        return (new self)->bangun($kode, $income, $balance, $mataUang);
    }

    /** Bahan satu kuartal terbaru. Null kalau xlsx sebelumnya ada (tidak perlu), atau ringkasannya tidak ada atau tidak terbukti. */
    public static function kuartal(string $kode, array $income, array $balance, string $mataUang): ?array
    {
        return (new self)->bangunKuartal($kode, $income, $balance, $mataUang);
    }

    private function bangunKuartal(string $kode, array $income, array $balance, string $mataUang): ?array
    {
        [$tahun, $q] = array_map('intval', explode('-', $income['periode'][0]['kunci'] ?? '0-0'));
        $lalu = "{$tahun}-" . ($q - 1);
        if ($q < 2 || in_array($lalu, array_column($income['periode'], 'kunci'), true) || isset($income['periode'][0]['kurs']) || !Schema::hasTable('emiten_financials')) {
            return null;
        }
        $this->kuartal = true;
        foreach ($income['baris'] as $n => $b) {
            $this->akun[$b['k']] = $b + ['n' => $n, 'x' => [0 => $b['nilai'][0], 2 => null]];
        }
        if (!isset($this->akun[self::PAJAK], $this->akun[self::BERSIH]) || !$this->muatRingkasan($kode, [[$tahun, $q], null, [$tahun, $q - 1]], $balance, $mataUang)
            || !($pokok = $this->pokok((int) ($income['periode'][0]['lembar'][0] ?? 1)))) {
            return null;
        }
        $v = $this->nilai($pokok[0], $pokok[1]['x']);
        // Pendapatan yang tidak bertambah berarti salah satu barisnya keliru atau dikoreksi. Kuartalnya tidak ditampilkan daripada menyesatkan.
        if (!$v || $v[2] <= 0 || $v[0] - $v[2] <= $v[0] * 0.005 || !($baris = $this->alirkan($pokok, $v))) {
            return null;
        }
        $kini = $income['periode'][0];

        return [
            'periode' => [$kini, ['kunci' => $lalu, 'label' => [1 => '3M', 2 => '6M', 3 => '9M'][$q - 1] . " {$tahun} (ringkasan)", 'akhir' => $tahun . ['', '-03-31', '-06-30', '-09-30'][$q - 1], 'file' => null, 'lembar' => $kini['lembar'], 'kolom' => null, 'audit' => null, 'ringkasan' => true]],
            'baris' => array_map(fn ($b) => ['nilai' => [$b['nilai'][0], $b['nilai'][2]], 'sel' => [$b['sel'][0], null]] + $b, $baris),
        ];
    }

    private function bangun(string $kode, array $income, array $balance, string $mataUang): ?array
    {
        $letak = array_flip(array_column($income['periode'], 'kunci'));
        [$tahun, $q] = array_map('intval', explode('-', $income['periode'][0]['kunci'] ?? '0-0'));
        $lalu = $letak[($tahun - 1) . "-{$q}"] ?? null;
        if (!in_array($q, [1, 2, 3], true) || isset($letak[($tahun - 1) . '-4']) || $lalu === null || isset($income['periode'][0]['kurs']) || isset($income['periode'][$lalu]['kurs']) || !Schema::hasTable('emiten_financials')) {
            return null;
        }
        foreach ($income['baris'] as $n => $b) {
            $this->akun[$b['k']] = $b + ['n' => $n, 'x' => [0 => $b['nilai'][0], 2 => $b['nilai'][$lalu]]];
        }
        if (!isset($this->akun[self::PAJAK], $this->akun[self::BERSIH]) || !$this->muatRingkasan($kode, [[$tahun, $q], [$tahun - 1, 4], [$tahun - 1, $q]], $balance, $mataUang)) {
            return null;
        }

        $pokok = $this->pokok((int) ($income['periode'][0]['lembar'][0] ?? 1));
        if (!$pokok) {
            return null;
        }
        [$kolomPokok, $barisPokok, $anggota] = $pokok;
        $lama = $barisPokok['x'][2];
        $barisSama = $this->sama($kolomPokok, $lama, 2);
        $semuaSama = $barisSama && $this->sama('net_profit', $this->akun[self::BERSIH]['x'][2], 2) && $this->sama('profit_before_tax', $this->akun[self::PAJAK]['x'][2], 2);
        $this->ulang = !$semuaSama && $this->ulangWajar($kolomPokok, $barisPokok);
        $terbukti = $barisSama || $this->ulang;
        $dasar = $this->ulang ? $this->ringkas[2]->$kolomPokok : $lama;
        [$bawah, $atas] = in_array($income['periode'][0]['lembar'][0] ?? '', ['4', '5', '6', '8'], true) ? self::WAJAR_KEUANGAN : self::WAJAR;
        // Rentangnya ditulis untuk 9M25. Untuk 1Q dan 2Q setahun penuhnya memang lebih besar lagi.
        $wajar = fn (?float $v) => $v !== null && $v >= $dasar * $bawah && $v <= $dasar * $atas * 3 / $q;
        $pendapatan = $this->ringkas[1]->$kolomPokok ?? null;
        if ($terbukti ? $pendapatan < $dasar * self::TERBUKTI[0] || $pendapatan > $dasar * self::TERBUKTI[1] : !$wajar($pendapatan)) {
            // Satuan segmennya bisa beda dari barisnya. Rentangnya jauh di bawah seribu kali, jadi paling banyak satu yang cocok.
            $segmen = array_values(array_filter(array_map(fn ($k) => ($this->ringkas[1]->segmen ?? 0) * $k, [1, 1e3, 1e6, 1e-3, 1e-6]), $wajar));
            if (!$segmen) {
                return null;
            }
            $this->ringkas[1]->$kolomPokok = $segmen[0];
            $this->ringkas[1]->gross_profit = null; // dihitung dari pendapatan yang salah baris itu
        }
        if (!$terbukti) {
            $this->ringkas[2]->$kolomPokok = $lama;
        }
        $setahun = $this->ringkas[1]->$kolomPokok;
        if ($setahun + $barisPokok['x'][0] - $dasar <= 0) {
            return null;
        }

        if (!$hasil = $this->alirkan($pokok, $this->nilai($kolomPokok, $barisPokok['x']))) {
            return null;
        }
        $kini = $income['periode'][0];

        return [
            'periode' => [$kini, ['kunci' => ($tahun - 1) . '-4', 'label' => '12M ' . ($tahun - 1) . ' (ringkasan)', 'akhir' => ($tahun - 1) . '-12-31', 'file' => null, 'lembar' => $kini['lembar'], 'kolom' => null, 'audit' => null, 'ringkasan' => true],
                ($this->ulang ? ['label' => $income['periode'][$lalu]['label'] . ' (sebelum disajikan ulang)', 'ringkasan' => true] : []) + $income['periode'][$lalu]],
            'baris' => $hasil,
            'disajikan_ulang' => $this->ulang,
            'pendapatan_turun' => $setahun < $dasar * 0.999,
        ];
    }

    /**
     * Akun dari pendapatan sampai laba bersih, tiap kolomnya mengalir pas.
     *
     * @param array $pokok hasil pokok()
     * @param array $pendapatan angkanya di tiga periode
     * @return list<array>|null null kalau laba sebelum pajak atau laba bersihnya tidak terbukti
     */
    private function alirkan(array $pokok, array $pendapatan): ?array
    {
        [, $barisPokok, $anggota] = $pokok;
        $jumlah = [];
        foreach (self::JUMLAH as $k => $kolom) {
            if (isset($this->akun[$k]) && ($nilai = $this->nilai($kolom, $this->akun[$k]['x']))) {
                $jumlah[$k] = $nilai;
            }
        }
        if (!isset($jumlah[self::PAJAK], $jumlah[self::BERSIH])) {
            return null;
        }

        if (!isset($jumlah[self::OPERASIONAL]) && ($usaha = $this->labaUsaha($pokok))) {
            $jumlah[self::USAHA] = $usaha;
        }

        $hasil = [$this->baris($barisPokok, $pendapatan)];
        $mulai = $hasil[0]['nilai'];
        $terpakai = $anggota;
        foreach ([self::BRUTO, self::OPERASIONAL, self::USAHA, self::PAJAK] as $batas) {
            if (!isset($jumlah[$batas])) {
                continue; // tidak terbukti: jumlahnya tidak ditampilkan, akunnya masuk tahap berikutnya
            }
            $n = $this->akun[$batas === self::USAHA ? self::PAJAK : $batas]['n'];
            $isi = array_filter($this->akun, fn ($b, $k) => $b['n'] < $n && $this->rincian($b) && !isset($terpakai[$k]) && !($batas === self::USAHA && preg_match(self::BUKAN_USAHA, $b['nama'])), ARRAY_FILTER_USE_BOTH);
            $terpakai += $isi;
            $sisa = array_map(fn ($a, $b) => $a - $b, $jumlah[$batas], $mulai);
            foreach ($this->berdiri($isi) as $k => $b) {
                $hasil[] = $b;
                $sisa = array_map(fn ($s, $v) => $s - (preg_match(self::PENGURANG, $b['nama']) ? -$v : $v), $sisa, $b['nilai']);
                $isi = array_diff_key($isi, array_flip($b['anggota'] ?? [$k]));
            }
            array_push($hasil, ...$this->sisanya($isi, $sisa, $batas));
            $hasil[] = $this->baris($this->akun[$batas] ?? ['k' => self::USAHA, 'nama' => 'Laba usaha', 'peran' => 'TOTAL'], $jumlah[$batas]);
            $mulai = $jumlah[$batas];
        }
        $dari = $this->akun[self::PAJAK]['n'];
        $bawah = array_filter($this->akun, fn ($b) => $b['n'] > $dari && $b['n'] < $this->akun[self::BERSIH]['n'] && $this->rincian($b));
        array_push($hasil, ...$this->sisanya($bawah, array_map(fn ($a, $b) => $a - $b, $jumlah[self::BERSIH], $mulai), self::BERSIH));
        $hasil[] = $this->baris($this->akun[self::BERSIH], $jumlah[self::BERSIH]);
        array_push($hasil, ...$this->pemilik($jumlah[self::BERSIH]));

        return array_map(fn ($b) => array_diff_key($b, ['anggota' => 1]), $hasil);
    }

    /** @return array{0: float, 1: float, 2: float}|null laba usaha emiten umum, dihitung dari akun xlsx lalu dibuktikan dengan ringkasan */
    private function labaUsaha(array $pokok): ?array
    {
        [, $barisPokok, $anggota] = $pokok;
        if (!preg_match('/^penjualan dan pendapatan usaha/i', $barisPokok['nama'])) {
            return null;
        }
        // Ringkasan menghitungnya dari empat akun ini, dan yang kosong dilewati. Laporan yang isinya beda tidak bisa dikurangkan.
        $ada = array_filter($this->ringkas, fn ($r) => isset($r->operating_profit));
        foreach (['selling_expenses', 'general_admin_expenses', 'other_operating_income', 'other_operating_expenses'] as $c) {
            if (count(array_unique(array_map(fn ($r) => isset($r->$c), $ada))) > 1) {
                return null;
            }
        }
        $x = $barisPokok['x'];
        foreach ($this->akun as $k => $b) {
            if (!isset($anggota[$k]) && $b['n'] < $this->akun[self::PAJAK]['n'] && $this->rincian($b) && !preg_match(self::BUKAN_USAHA, $b['nama'])) {
                foreach ([0, 2] as $i) {
                    $x[$i] += (preg_match(self::PENGURANG, $b['nama']) ? -1 : 1) * ($b['x'][$i] ?? 0);
                }
            }
        }

        return $this->nilai('operating_profit', $this->kuartal ? [0 => $x[0], 2 => null] : $x);
    }

    private function rincian(array $b): bool
    {
        return $b['peran'] === 'DETAIL' && !preg_match('/komprehensif/i', $b['nama']) && !in_array($b['k'], array_column($this->akun, 'induk'), true) && (($b['x'][0] ?? 0) != 0 || ($b['x'][2] ?? 0) != 0);
    }

    /**
     * Ringkasan tiga periode dalam satuan penuh. Satuan setahun penuh dipastikan dari total aset akhir tahun di kolom pembanding neraca.
     *
     * @param array $periode [kini, setahun, yang dikurangkan], masing-masing [tahun, kuartal] atau null
     */
    private function muatRingkasan(string $kode, array $periode, array $balance, string $mataUang): bool
    {
        $semua = LaporanTertukar::buang($kode, DB::table('emiten_financials')->where('kode', $kode)->where('period_type', 'Quarterly')->whereNotNull('total_assets')->orderBy('id')->get());
        if ($mataUang === 'USD') {
            $semua = (MataUangLaporan::dalamDolar($kode, $semua) ?? [collect()])[0];
        }
        $cari = fn (int $t, int $k) => $semua->last(fn ($r) => (int) $r->year === $t && preg_match('/Q?' . $k . '$/', (string) $r->quarter) && ($r->data_source ?? 'excel') === 'excel' && MataUangLaporan::dolar($r) === ($mataUang === 'USD'));
        $aset = null;
        foreach ($balance['baris'] ?? [] as $b) {
            $n = array_search(($periode[0][0] - 1) . '-4', array_column($balance['periode'], 'kunci'), true);
            $aset = $b['k'] === 'jumlah_aset' && $n !== false ? $b['nilai'][$n] : $aset;
        }
        foreach ($periode as $i => $p) {
            $r = $p ? $cari(...$p) : null;
            $kali = null;
            foreach ($r && $aset > 0 ? [1, 1e3, 1e6, 1e9, 1e-3] : [] as $calon) {
                $banding = $r->total_assets * $calon / $aset;
                $kali ??= $banding > ($i === 1 ? 0.7 : 0.2) && $banding < ($i === 1 ? 1.5 : 5) ? $calon : null;
            }
            if ($kali === null) {
                if ($i === ($this->kuartal ? 2 : 1)) {
                    return false;
                }
                $this->ringkas[$i] = (object) [];
                continue;
            }
            $r = clone $r;
            $r->segmen = self::jumlahSegmen($r->rev_segments ?? null);
            $this->ringkas[$i] = (object) array_map(fn ($v) => is_numeric($v) ? $v * $kali : null, array_intersect_key((array) $r, array_flip(['revenue', 'net_profit_parent', 'segmen', ...array_values(self::JUMLAH), ...array_merge(...array_values(self::AKUN))])));
        }

        return true;
    }

    /** Jumlah segmen pendapatan yang tersimpan, tanpa baris jumlah dan induk. Null kalau satu baris sebesar gabungan baris lainnya, karena berarti terhitung dua kali. */
    private static function jumlahSegmen(mixed $segmen): ?float
    {
        $isi = is_string($segmen) ? json_decode($segmen, true) : $segmen;
        $v = [];
        foreach (is_array($isi) ? $isi : [] as $s) {
            $nama = trim((string) ($s['name'] ?? $s['label'] ?? ''));
            $n = (float) ($s['value'] ?? $s['val'] ?? 0);
            if ($n > 0 && !preg_match('/^(tipe pendapatan|type of revenue|jumlah|total|subtotal|penjualan dan pendapatan usaha|sales and revenue|pendapatan (dari )?(produk|jasa)$|revenue from (products|services)$)/i', $nama)) {
                $v[] = $n;
            }
        }
        $jumlah = array_sum($v);

        return count($v) < 2 || abs(2 * max($v) - $jumlah) <= $jumlah * 1e-3 && count($v) > 2 ? null : $jumlah;
    }

    private function sama(string $kolom, ?float $xlsx, int $i, bool $mutlak = false): bool
    {
        $v = $this->ringkas[$i]->$kolom ?? null;

        return $v !== null && $xlsx !== null && abs(($mutlak ? abs($v) : $v) - ($mutlak ? abs($xlsx) : $xlsx)) <= abs($xlsx) * 1e-4 + 1;
    }

    /** Pembandingnya disajikan ulang: ringkasan terbaru harus terbukti membaca baris yang benar, dan bedanya masih wajar untuk perusahaan yang sama. */
    private function ulangWajar(string $kolom, array $pokok): bool
    {
        $lama = $this->ringkas[2]->$kolom ?? null;

        return $lama > 0 && isset($this->ringkas[2]->net_profit, $this->ringkas[2]->profit_before_tax) && $lama / $pokok['x'][2] > self::ULANG[0] && $lama / $pokok['x'][2] < self::ULANG[1]
            && $this->sama($kolom, $pokok['x'][0], 0) && $this->sama('net_profit', $this->akun[self::BERSIH]['x'][0], 0) && $this->sama('profit_before_tax', $this->akun[self::PAJAK]['x'][0], 0);
    }

    /** @return array{0: string, 1: array, 2: array<string, int>}|null kolom ringkasan, barisnya, dan akun xlsx yang termasuk di dalamnya */
    private function pokok(int $lembar): ?array
    {
        $atas = array_filter($this->akun, fn ($b) => $b['n'] < $this->akun[self::PAJAK]['n'] && $this->rincian($b));
        $isi = [];
        if (in_array($lembar, [5, 8], true)) {
            // Sekuritas dan pembiayaan: pos pendapatan berurutan dari atas, definisinya sama dengan pendapatan_emiten_keuangan di parse_idx_xbrl.py.
            foreach ($atas as $k => $b) {
                if (!preg_match('/^(pendapatan|penerimaan)/i', $b['nama'])) {
                    break;
                }
                $isi[$k] = $b;
            }
        } else {
            $pola = [4 => '/^(pendapatan bunga|pendapatan pengelolaan dana oleh bank)/i', 6 => '/^pendapatan dari premi asuransi/i'][$lembar] ?? '/^penjualan dan pendapatan usaha/i';
            $isi = array_filter($atas, fn ($b) => preg_match($pola, $b['nama']));
        }
        if (!$isi) {
            return null;
        }
        $b = $this->satukan($isi, [4 => 'Pendapatan bunga dan syariah'][$lembar] ?? 'Pendapatan usaha');
        if (!($b['x'][0] > 0 && ($this->kuartal || $b['x'][2] > 0))) {
            return null;
        }
        foreach (['revenue', 'finance_income'] as $kolom) {
            if (($this->ringkas[$this->kuartal ? 2 : 1]->$kolom ?? 0) > 0 && ($this->sama($kolom, $b['x'][2], 2) || $this->sama($kolom, $b['x'][0], 0))) {
                return [$kolom, $b, array_flip(array_keys($isi))];
            }
        }

        return ['revenue', $b, array_flip(array_keys($isi))]; // belum terbukti, diuji besarnya di bangun()
    }

    private function satukan(array $isi, string $nama): array
    {
        $satu = reset($isi);
        $x = [0 => 0.0, 2 => 0.0];
        foreach ($isi as $b) {
            foreach ($x as $i => $v) {
                $x[$i] = $v + ($b['x'][$i] ?? 0);
            }
        }

        return count($isi) === 1 ? ['x' => $x] + $satu : ['k' => 'ttm_' . SusunanBaris::kunci($nama), 'nama' => $nama, 'x' => $x, 'sel' => null, 'anggota' => array_keys($isi)] + $satu;
    }

    /** @return array{0: float, 1: float, 2: float}|null angka [kini, setahun, periode sama tahun lalu], tandanya mengikuti xlsx. Null kalau ringkasannya tidak terbukti. */
    private function nilai(string $kolom, array $x, bool $mutlak = false): ?array
    {
        $lama = $this->ringkas[2]->$kolom ?? null;
        if ($this->kuartal) {
            // Akun yang kosong di salah satunya tidak diketahui, bukan nol. Yang dua-duanya kosong memang tidak ada.
            if ($lama === null || !$x[0] || !$this->sama($kolom, $x[0], 0, $mutlak)) {
                return null;
            }
            $tanda = $mutlak && $x[0] * $this->ringkas[0]->$kolom < 0 ? -1 : 1;

            return [(float) $x[0], 0.0, $tanda * $lama];
        }
        $setahun = $this->ringkas[1]->$kolom ?? null;
        // Hanya akun ini yang disajikan ulang: kuartal penutupnya dihitung dari penyajian lama, sama dengan setahun penuhnya.
        $pindah = !$this->ulang && $x[0] && $x[2] && $lama && !$this->sama($kolom, $x[2], 2, $mutlak) && !in_array($kolom, self::LABA, true)
            && $this->sama($kolom, $x[0], 0, $mutlak) && abs($lama / $x[2]) > self::ULANG[0] && abs($lama / $x[2]) < self::ULANG[1];
        if ($pindah && $setahun !== null) {
            $tanda = $mutlak && $x[0] * $this->ringkas[0]->$kolom < 0 ? -1 : 1;

            return [(float) $x[0], $tanda * $setahun, $tanda * $lama];
        }
        // Ringkasan 9M25 yang kosong tidak membantah apa pun: laba diterima apa adanya, akun lain harus terbukti dari laporan terbaru.
        $terbukti = match (true) {
            $this->ulang => $this->sama($kolom, $x[0], 0, $mutlak) && $x[0] && $lama !== null,
            (bool) $x[2] && $lama !== null => $this->sama($kolom, $x[2], 2, $mutlak) || in_array($kolom, self::LABA, true) && $this->sama($kolom, $x[0], 0),
            (bool) $x[2] => in_array($kolom, self::LABA, true) || $x[0] && $this->sama($kolom, $x[0], 0, $mutlak),
            default => $x[0] && !$lama && $this->sama($kolom, $x[0], 0, $mutlak),
        };
        if (!$terbukti || $setahun === null) {
            return null;
        }
        $tanda = $mutlak && ($this->ulang || !$x[2] || $lama === null ? $x[0] * $this->ringkas[0]->$kolom : $x[2] * $lama) < 0 ? -1 : 1;

        return [(float) ($x[0] ?? 0), $tanda * $setahun, $this->ulang ? $tanda * $lama : (float) ($x[2] ?? 0)];
    }

    /** Akun yang terbukti berdiri sendiri. Beban yang minus atau yang setahun penuhnya lebih kecil dari sembilan bulannya tidak ikut, jadi masuk gabungan. */
    private function berdiri(array $isi): array
    {
        $bunga = array_filter($isi, fn ($b) => preg_match(self::BUNGA, $b['nama']));
        if (count($bunga) > 1) {
            $b = $this->satukan(array_map(fn ($b) => ['x' => array_map(fn ($v) => abs($v ?? 0), $b['x'])] + $b, $bunga), 'Beban bunga dan bagi hasil');
            $isi = array_diff_key($isi, $bunga) + [$b['k'] => $b];
        }
        $hasil = $terpakai = [];
        foreach ($isi as $k => $b) {
            foreach (self::AKUN as $pola => $kolom) {
                foreach (preg_match($pola, $b['nama']) || preg_match(self::BUNGA, $b['nama']) && $kolom[0] === 'finance_cost' ? $kolom : [] as $c) {
                    if (isset($hasil[$k]) || isset($terpakai[$c]) || !($v = $this->nilai($c, $b['x'], true))) {
                        continue;
                    }
                    if (str_starts_with(mb_strtolower($b['nama']), 'hak pihak ketiga')) {
                        $v = array_map('abs', $v);
                    }
                    if (preg_match('/^(beban|hak pihak|pendapatan)/i', $b['nama']) && (min($v) < 0 || ($this->kuartal ? $v[0] : $v[1]) < $v[2] * 0.999)) {
                        continue;
                    }
                    $terpakai[$c] = true;
                    $hasil[$k] = $this->baris($b, $v) + (isset($b['anggota']) ? ['anggota' => $b['anggota']] : []);
                }
            }
        }

        return $hasil;
    }

    /** @return list<array> satu pos untuk semua akun yang tidak diketahui satu per satu; kosong kalau sisanya hanya pembulatan */
    private function sisanya(array $isi, array $sisa, string $batas): array
    {
        $kecil = max(1, abs($this->akun[self::PAJAK]['x'][0]) * 1e-5);
        if (!$isi && max(array_map('abs', $sisa)) <= $kecil) {
            return [];
        }
        if (count($isi) === 1) {
            // Hanya satu akun yang tersisa, jadi sisanya memang akun itu.
            $b = reset($isi);
            $kurang = (bool) preg_match(self::PENGURANG, $b['nama']);
            $v = array_map(fn ($s) => $kurang ? -$s : $s, $sisa);
            if (!$kurang || min($v) >= 0) {
                return [$this->baris($b, $v)];
            }
        }
        return [['k' => "ttm_gabungan_{$batas}", 'nama' => $batas !== self::BERSIH ? self::BELUM : ($isi ? 'Pajak dan operasi yang dihentikan' : 'Pajak dan pos lain'), 'en' => null, 'peran' => 'DETAIL', 'induk' => null, 'lvl' => 0,
            'nilai' => array_values($sisa), 'sel' => [null, null, null], 'gabungan' => array_values(array_column($isi, 'nama'))]];
    }

    /** Pembagian ke pemilik induk. Ringkasan lama mengisi laba induk dengan laba total kalau barisnya tidak ditemukan, jadi yang seperti itu tidak dipakai. */
    private function pemilik(array $bersih): array
    {
        $induk = $this->akun[self::INDUK] ?? null;
        $v = $induk ? $this->nilai('net_profit_parent', $induk['x']) : null;
        $lain = $this->akun[self::NONPENGENDALI] ?? null;
        $i = $this->kuartal ? 2 : 1;
        if (!$v || $lain && ($lain['x'][0] || $lain['x'][2]) && $v[$i] == $bersih[$i]) {
            return [];
        }

        return array_values(array_filter([$this->baris($induk, $v), $lain ? $this->baris($lain, array_map(fn ($a, $b) => $a - $b, $bersih, $v)) : null]));
    }

    private function baris(array $b, array $nilai): array
    {
        return ['k' => $b['k'], 'nama' => $b['nama'], 'en' => $b['en'] ?? null, 'peran' => $b['peran'], 'induk' => null, 'lvl' => 0, 'nilai' => array_values($nilai), 'sel' => [$b['sel'][0] ?? null, null, null]];
    }
}
