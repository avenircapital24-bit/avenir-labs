<?php

namespace App\Services\Makro;

use App\Http\Controllers\Admin\MacroController;
use App\Models\MacroCalendar;
use App\Models\MacroSeries;

/**
 * Satu pintu untuk menulis macro_series dari rilis resmi dan sumber otomatis.
 * Angka yang diisi orang di Admin tidak pernah ditimpa, dan tidak ada baris yang dihapus.
 */
class Simpanan
{
    private const HARIAN = [
        'usdidr' => ['USD/IDR', 'domestik', 'IDR'],
        'sbn_1y' => ['SBN 1 Tahun', 'domestik', '%'],
        'sbn_2y' => ['SBN 2 Tahun', 'domestik', '%'],
        'sbn_3y' => ['SBN 3 Tahun', 'domestik', '%'],
        'sbn_5y' => ['SBN 5 Tahun', 'domestik', '%'],
        'sbn_10y' => ['SBN 10 Tahun', 'domestik', '%'],
        'sbn_15y' => ['SBN 15 Tahun', 'domestik', '%'],
        'sbn_20y' => ['SBN 20 Tahun', 'domestik', '%'],
        'sbn_30y' => ['SBN 30 Tahun', 'domestik', '%'],
        'cds_5y' => ['CDS Indonesia 5 Tahun', 'domestik', 'bp'],
        'indonia' => ['INDONIA', 'domestik', '%'],
        'ust_3m' => ['UST 3M Yield', 'global', '%'],
        'ust_2y' => ['UST 2Y Yield', 'global', '%'],
        'ust_5y' => ['UST 5Y Yield', 'global', '%'],
        'ust_10y' => ['UST 10Y Yield', 'global', '%'],
        'ust_30y' => ['UST 30Y Yield', 'global', '%'],
        't10y2y' => ['US 10Y-2Y Spread', 'global', '%'],
        'effr' => ['Fed Funds Rate (EFFR)', 'global', '%'],
        'ust_10y_riil' => ['UST 10Y Riil', 'global', '%'],
        'wti' => ['WTI Crude Oil', 'global', 'US$/bbl'],
        'dxy_broad' => ['Broad Dollar Index', 'global', 'pts'],
        'vix' => ['CBOE VIX Index', 'global', 'pts'],
        'idx_spx' => ['S&P 500', 'global', 'pts'],
        'idx_ixic' => ['Nasdaq Composite', 'global', 'pts'],
        'idx_dji' => ['Dow Jones', 'global', 'pts'],
        'idx_n225' => ['Nikkei 225', 'global', 'pts'],
        'idx_hsi' => ['Hang Seng', 'global', 'pts'],
        'idx_ks11' => ['KOSPI', 'global', 'pts'],
        'idx_sx5e' => ['Euro Stoxx 50', 'global', 'pts'],
        'idx_hstech' => ['Hang Seng TECH', 'global', 'pts'],
        'idx_csi' => ['CSI 300', 'global', 'pts'],
        'idx_sti' => ['Straits Times', 'global', 'pts'],
        'idx_asx' => ['S&P/ASX 200', 'global', 'pts'],
        'idx_sxxp' => ['Stoxx 600', 'global', 'pts'],
        'idx_ftse' => ['FTSE 100', 'global', 'pts'],
        'idx_dax' => ['DAX 40', 'global', 'pts'],
        'idx_cac' => ['CAC 40', 'global', 'pts'],
        'gold' => ['Emas', 'global', 'US$/oz'],
        'silver' => ['Perak', 'global', 'US$/oz'],
        'copper' => ['Tembaga', 'global', 'US$/ton'],
        'eurusd' => ['EUR/USD', 'global', 'US$'],
        'usdjpy' => ['USD/JPY', 'global', 'JPY'],
        'btcusd' => ['Bitcoin', 'global', 'US$'],
        'kre' => ['Bank Regional AS (KRE)', 'global', 'US$'],
        'bizd' => ['BDC (BIZD)', 'global', 'US$'],
        'bkln' => ['Pinjaman Leveraged (BKLN)', 'global', 'US$'],
    ];

    /** Pasar di tab Aset dan Quant Lab: kunci deretnya di berkas riset => seri di tabel. Belum punya sumber otomatis. */
    public const PASAR = ['GOLD' => 'gold', 'SILVER' => 'silver', 'CU' => 'copper', 'EUR' => 'eurusd', 'JPY' => 'usdjpy', 'BTC' => 'btcusd', 'KRE' => 'kre', 'BIZD' => 'bizd', 'BKLN' => 'bkln'];

    /** Penutupan terakhir di berkas riset, supaya umur datanya terbaca dan isian pertama punya pembanding. Perak, euro, dan tembaga di berkas cuma punya angka akhir bulan. */
    private const PASAR_AWAL = [
        'gold' => ['2026-12-02', 3643.1], 'silver' => ['2026-11-30', 42.94], 'copper' => ['2026-10-30', 14508], 'eurusd' => ['2026-11-30', 1.0881], 'usdjpy' => ['2026-12-02', 160.82],
        'btcusd' => ['2026-12-02', 59286], 'kre' => ['2026-12-02', 68.45], 'bizd' => ['2026-12-02', 12.3], 'bkln' => ['2026-12-02', 20.5],
    ];

    /** Rilis Amerika Serikat yang ditarik otomatis dan tidak ada di daftar isian tangan. */
    private const RILIS = [
        'us_klaim' => ['Klaim Pengangguran Mingguan AS', 'global', 'ribu', 'weekly'],
        'fed_aset' => ['Neraca The Fed', 'global', 'US$ triliun', 'weekly'],
        'us_core_cpi_yoy' => ['CPI Inti AS (YoY)', 'global', '%', 'monthly'],
        'us_cpi_mom' => ['CPI AS (MoM)', 'global', '%', 'monthly'],
        'us_cpi_3m' => ['CPI AS 3 Bulan Disetahunkan', 'global', '%', 'monthly'],
        'us_nfp_12b' => ['Payrolls AS, Rata-rata 12 Bulan', 'global', 'ribu', 'monthly'],
        'us_jolts' => ['Lowongan Kerja AS (JOLTS)', 'global', 'juta', 'monthly'],
        'us_selisih_kerja' => ['Selisih Lowongan dan Penganggur AS', 'global', 'pp', 'monthly'],
        'us_retail_yoy' => ['Penjualan Ritel AS (YoY)', 'global', '%', 'monthly'],
        'us_core_pce_yoy' => ['PCE Inti AS (YoY)', 'global', '%', 'monthly'],
        'us_rpce_yoy' => ['Konsumsi Riil AS (YoY)', 'global', '%', 'monthly'],
        'us_gdp_qoq' => ['PDB Riil AS (QoQ Disetahunkan)', 'global', '%', 'quarterly'],
        'us_m2' => ['M2 AS', 'global', 'US$ triliun', 'monthly'],
        'us_kredit_ndfi' => ['Kredit Bank AS ke Lembaga Nonbank', 'global', 'US$ miliar', 'monthly'],
        'us_sloos' => ['Bank AS yang Memperketat Kredit', 'global', '%', 'quarterly'],
        'dxr_broad' => ['Dolar Riil Broad', 'global', 'pts', 'monthly'],
    ];

    /** Seri harian yang belum punya sumber otomatis, jadi diisi tim lewat Admin. Angka di luar batas ini dianggap salah ketik. */
    public const TANGAN = [
        'sbn_1y' => [1, 25], 'sbn_2y' => [1, 25], 'sbn_3y' => [1, 25], 'sbn_5y' => [1, 25], 'sbn_10y' => [1, 25], 'sbn_15y' => [1, 25], 'sbn_20y' => [1, 25], 'sbn_30y' => [1, 25],
        'cds_5y' => [10, 1500], 'vix' => [5, 150],
        'idx_spx' => [2000, 30000], 'idx_ixic' => [6000, 100000], 'idx_dji' => [15000, 200000], 'idx_n225' => [15000, 250000], 'idx_hsi' => [7000, 90000], 'idx_ks11' => [1300, 22000], 'idx_sx5e' => [1500, 25000],
        'idx_hstech' => [1000, 15000], 'idx_csi' => [1000, 16000], 'idx_sti' => [1200, 20000], 'idx_asx' => [2500, 36000], 'idx_sxxp' => [180, 2600], 'idx_ftse' => [3000, 44000], 'idx_dax' => [7000, 100000], 'idx_cac' => [2000, 34000],
        'gold' => [800, 15000], 'silver' => [8, 300], 'copper' => [3000, 50000], 'eurusd' => [0.7, 1.7], 'usdjpy' => [70, 260], 'btcusd' => [5000, 1000000], 'kre' => [15, 250], 'bizd' => [3, 60], 'bkln' => [8, 60],
    ];

    /** Tanggal paling lama yang diterima dari isian tangan, supaya salah ketik tahun tidak masuk ke grafik. */
    public const TANGAN_SEJAK = '2020-01-01';

    /** Seri yang tanggalnya memang hari keputusan, hari pasar, atau bulan surveinya (SLOOS disurvei di awal kuartal), bukan akhir periode. */
    private const TANGGAL_SENDIRI = ['bi_rate', 'effr', 'us_sloos'];

    private const NAMA_BULAN = [
        ['jan', 'januari', 'january'], ['feb', 'februari', 'pebruari', 'february'], ['mar', 'maret', 'march'], ['apr', 'april'], ['mei', 'may'], ['jun', 'juni', 'june'], ['jul', 'juli', 'july'],
        ['agu', 'ags', 'agt', 'aug', 'agustus', 'august'], ['sep', 'sept', 'september'], ['okt', 'oct', 'oktober', 'october'], ['nov', 'nop', 'november', 'nopember'], ['des', 'dec', 'desember', 'december'],
    ];

    private const BULAN = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

    /** Sisipkan rilis resmi yang sudah diperiksa. Periode yang sudah punya baris dilewati. */
    public static function sisipkanRilis(?string $berkas = null): int
    {
        $n = 0;
        foreach (json_decode(file_get_contents($berkas ?? resource_path('data-makro/rilis.json')), true, 512, JSON_THROW_ON_ERROR) as $r) {
            $n += (int) self::simpan($r['seri'], $r['per'], $r['nilai'], $r['sumber'], $r['periode'], $r['lalu'], trim('Rilis '.$r['rilis'].'. '.$r['catatan'].' '.$r['url']), false);
        }
        foreach (array_filter(self::jisdor(), fn ($v, $d) => $d > '2026-12-02', ARRAY_FILTER_USE_BOTH) as $d => $v) {
            $n += (int) self::simpan('usdidr', $d, $v, 'Bank Indonesia (JISDOR)', null, null, null, false);
        }

        return $n;
    }

    /** Sisipkan riwayat per bulan, kuartal, dan hari yang sudah dicocokkan ke sumbernya, lalu jadwal RDG. Periode dan tanggal yang sudah ada dilewati. */
    public static function sisipkanRiwayat(): int
    {
        $n = 0;
        foreach (json_decode(file_get_contents(resource_path('data-makro/riwayat.json')), true, 512, JSON_THROW_ON_ERROR) as $r) {
            $lalu = null;
            foreach ($r['data'] as $bulan => $v) {
                $harian = strlen($bulan) === 10;
                $per = $harian ? $bulan : gmdate('Y-m-t', strtotime($bulan.'-01 UTC'));
                $periode = $harian ? null : ($r['seri'] === 'current_account' ? 'Q'.intdiv((int) substr($bulan, 5, 2), 3).' '.substr($bulan, 0, 4) : self::namaBulan($per));
                $n += (int) self::simpan($r['seri'], $per, $v, $r['sumber'], $periode, $lalu, trim($r['catatan'].' '.$r['url']), false);
                $lalu = $v;
            }
        }
        foreach (Domestik::RDG as [, $d]) {
            if (! MacroCalendar::whereDate('event_date', $d)->where('region', 'domestik')->where(fn ($q) => $q->where('event_name', 'like', '%RDG%')->orWhere('event_name', 'like', '%BI%Rate%'))->exists()) {
                MacroCalendar::create(['region' => 'domestik', 'event_date' => $d, 'event_name' => 'Keputusan BI Rate (RDG)', 'period_label' => self::namaBulan($d), 'impact' => 'high', 'source' => 'Bank Indonesia']);
                $n++;
            }
        }

        return $n;
    }

    /** Angka awal pasar yang belum punya baris. */
    public static function sisipkanPasar(): int
    {
        $n = 0;
        foreach (self::PASAR_AWAL as $k => [$d, $v]) {
            $n += MacroSeries::where('series_key', $k)->exists() ? 0 : (int) self::simpan($k, $d, $v, 'Alpha Vantage, berkas riset Avenir', null, null, null, false);
        }

        return $n;
    }

    /** Dibaca halaman Konsensus: jadwal yang sumbernya memuat kata "Perkiraan" diberi tanda sampai sumbernya diganti di Admin. */
    public const SUMBER_JADWAL = 'Perkiraan, menurut kalender Trading Economics';

    /** Tanggal rilis berikutnya: nama, periode, tanggal, jam WIB. BI belum mengumumkan tanggal cadangan devisa dan survei konsumen. */
    private const JADWAL_RILIS = [
        ['Inflasi', 'Des 2026', '2027-01-04', '11.00'],
        ['Neraca perdagangan', 'Nov 2026', '2027-01-04', '11.00'],
        ['PDB', 'Q4 2026', '2027-02-04', '09.00'],
    ];

    /** Pengangguran, inflasi inti, harga harian WTI setahun, dan jadwal rilis BPS berikutnya. Yang sudah ada, termasuk yang diubah orang, dilewati. */
    public static function sisipkanPelengkap(): int
    {
        $n = self::sisipkanRilis(resource_path('data-makro/rilis-pengangguran-inti.json')) + self::sisipkanInternasional('wti');
        foreach (self::JADWAL_RILIS as [$nama, $periode, $tgl, $jam]) {
            if (! MacroCalendar::where('region', 'domestik')->where('event_name', 'like', "%{$nama}%")->whereDate('event_date', '>', '2026-12-25')->exists()) {
                MacroCalendar::create(['region' => 'domestik', 'event_date' => $tgl, 'time_wib' => $jam, 'event_name' => $nama, 'period_label' => $periode, 'impact' => 'high', 'source' => self::SUMBER_JADWAL]);
                $n++;
            }
        }

        return $n;
    }

    /** Jadwal yang disisipkan sebagai tanggal pasti ditandai perkiraan. Yang sudah diubah orang tidak disentuh. */
    public static function tandaiPerkiraan(): int
    {
        return MacroCalendar::where('source', 'BPS, tanggalnya menurut kalender Trading Economics')->whereNull('updated_by')->update(['source' => self::SUMBER_JADWAL]);
    }

    /** Sisipkan angka makro global yang sudah dibaca di penerbitnya sampai 25 Desember 2026. Tanggal yang sudah ada dilewati. */
    public static function sisipkanInternasional(?string $hanya = null): int
    {
        $n = 0;
        foreach (json_decode(file_get_contents(resource_path('data-makro/internasional.json')), true, 512, JSON_THROW_ON_ERROR)['seri'] as $r) {
            if ($hanya !== null && $r['seri'] !== $hanya) {
                continue;
            }
            $isi = [];
            foreach ($r['data'] as $d => $v) {
                $isi[strlen($d) === 10 ? $d : gmdate('Y-m-t', strtotime($d.'-01 UTC'))] = $v;
            }
            $n += self::banyak($r['seri'], $isi, $r['sumber'], $r['url'], false);
        }

        return $n;
    }

    /**
     * Simpan banyak tanggal sekaligus. Tanggal baru ditulis dalam satu kali jalan, tanggal lama hanya disentuh bila nilainya direvisi.
     *
     * @param  array<string, float>  $isi  tanggal => nilai
     */
    public static function banyak(string $kunci, array $isi, string $sumber, ?string $catatan = null, bool $perbarui = true): int
    {
        if (! $isi) {
            return 0;
        }
        ksort($isi);
        [$nama, $wilayah, $satuan, $frekuensi] = self::keterangan($kunci);
        $ada = MacroSeries::where('series_key', $kunci)->whereNotNull('value')->whereNotNull('as_of_date')->orderBy('as_of_date')->get(['as_of_date', 'value', 'period_label']);
        $lama = $ada->mapWithKeys(fn ($x) => [$x->as_of_date->format('Y-m-d') => (float) $x->value])->all();
        $label = $frekuensi === 'daily' || $frekuensi === 'weekly' ? [] : $ada->pluck('period_label')->flip()->all();
        $semua = $isi + $lama;
        ksort($semua);
        $lalu = $sebelum = null;
        foreach ($semua as $d => $v) {
            $sebelum[$d] = $lalu;
            $lalu = $lama[$d] ?? $v;
        }
        $n = 0;
        $baru = [];
        foreach ($isi as $d => $v) {
            $periode = match ($frekuensi) {
                'monthly' => self::namaBulan($d),
                'quarterly' => 'Q'.intdiv((int) substr($d, 5, 2) + 2, 3).' '.substr($d, 0, 4),
                default => $d,
            };
            if (isset($lama[$d]) || isset($label[$periode])) {
                $n += $perbarui && abs(($lama[$d] ?? INF) - $v) >= 0.00005 ? (int) self::simpan($kunci, $d, $v, $sumber, $periode, null, $catatan) : 0;

                continue;
            }
            $baru[] = [
                'series_key' => $kunci, 'label' => $nama, 'region' => $wilayah, 'frequency' => $frekuensi, 'unit' => $satuan, 'period_label' => $periode, 'as_of_date' => $d, 'value' => $v,
                'previous_value' => $sebelum[$d], 'source' => $sumber, 'status' => 'live', 'is_optional' => false, 'notes' => $catatan ? mb_substr($catatan, 0, 255) : null, 'created_at' => now(), 'updated_at' => now(),
            ];
        }
        // Tanggal yang barisnya sudah ada tapi dikosongkan orang, atau baru ditulis penarikan lain, dilewati.
        foreach (array_chunk($baru, 200) as $b) {
            $n += MacroSeries::insertOrIgnore($b);
        }

        return $n;
    }

    /**
     * @param  bool  $perbarui  baris otomatis dengan tanggal yang sama boleh diperbarui (revisi dari sumbernya)
     * @return bool ada baris yang ditulis
     */
    public static function simpan(string $kunci, string $per, float $nilai, string $sumber, ?string $periode = null, ?float $lalu = null, ?string $catatan = null, bool $perbarui = true): bool
    {
        [$nama, $wilayah, $satuan, $frekuensi] = self::keterangan($kunci);
        $ada = MacroSeries::where('series_key', $kunci)->whereDate('as_of_date', $per)->first();
        if (! $ada && $periode && $frekuensi !== 'daily' && $kunci !== 'bi_rate') {
            $ada = MacroSeries::where('series_key', $kunci)->where('period_label', $periode)->first();
        }
        if ($ada && (! $perbarui || $ada->status !== 'live' || $ada->updated_by !== null || abs((float) $ada->value - $nilai) < 0.00005)) {
            return false;
        }
        $lalu ??= MacroSeries::where('series_key', $kunci)->whereNotNull('value')->whereDate('as_of_date', '<', $per)->orderByDesc('as_of_date')->value('value');
        ($ada ?? new MacroSeries)->fill([
            'series_key' => $kunci, 'label' => $nama, 'region' => $wilayah, 'frequency' => $frekuensi, 'unit' => $satuan,
            'period_label' => $periode ?? $per, 'as_of_date' => $per, 'value' => $nilai, 'previous_value' => $lalu,
            'source' => $sumber, 'status' => 'live', 'is_optional' => false, 'notes' => $catatan ? mb_substr($catatan, 0, 255) : null,
        ])->save();

        return true;
    }

    /** Hari terakhir dari periode yang ditulis orang, misalnya "Nov 2026", "3Q26", atau "Kuartal III 2026". Null bila tulisannya tidak dikenali. */
    public static function akhirPeriode(string $frekuensi, ?string $label): ?string
    {
        $l = trim(preg_replace('/[\\s.\\-\\/\x27’]+/u', ' ', mb_strtolower((string) $label)));
        $bulan = null;
        if (preg_match('/^([a-z]+) ?(\d{4}|\d{2})$/', $l, $m)) {
            foreach (self::NAMA_BULAN as $i => $nama) {
                if (in_array($m[1], $nama, true)) {
                    [$bulan, $tahun] = [$i + 1, $m[2]];
                }
            }
        } elseif (preg_match('/^(\d{4}) (\d{1,2})$/', $l, $m) || preg_match('/^(?<b>\d{1,2}) (?<t>\d{4})$/', $l, $m)) {
            [$bulan, $tahun] = isset($m['b']) ? [(int) $m['b'], $m['t']] : [(int) $m[2], $m[1]];
        }
        if ($frekuensi === 'quarterly') {
            if (preg_match('/^([1-4]) ?q ?(\d{4}|\d{2})$/', $l, $m) || preg_match('/^(?:q|kuartal|triwulan|tw) ?([1-4]|iv|i{1,3}) (\d{4}|\d{2})$/', $l, $m)) {
                $q = ['i' => 1, 'ii' => 2, 'iii' => 3, 'iv' => 4][$m[1]] ?? (int) $m[1];
                [$bulan, $tahun] = [$q * 3, $m[2]];
            } elseif ($bulan) {
                $bulan = intdiv($bulan + 2, 3) * 3;
            }
        } elseif ($frekuensi !== 'monthly') {
            return null;
        }
        if (! $bulan || $bulan > 12) {
            return null;
        }
        $tahun = (int) $tahun + (strlen((string) $tahun) === 2 ? 2000 : 0);

        return $tahun < 1950 || $tahun > 2100 ? null : gmdate('Y-m-t', gmmktime(0, 0, 0, $bulan, 1, $tahun));
    }

    public static function namaPeriode(string $frekuensi, string $per): string
    {
        return $frekuensi === 'quarterly' ? 'Q'.intdiv((int) substr($per, 5, 2) + 2, 3).' '.substr($per, 0, 4) : self::namaBulan($per);
    }

    /**
     * Angka bulanan dan kuartalan selalu disimpan di hari terakhir periodenya. Tanggal yang diketik orang dibaca sebagai tanggal rilis dan masuk ke catatan.
     *
     * @return array{0: string, 1: string, 2: ?string} periode, tanggal, catatan
     *
     * @throws \InvalidArgumentException dengan kalimat yang bisa langsung dibaca pengisinya
     */
    public static function rapikan(string $kunci, string $frekuensi, string $label, string $tanggal, ?string $catatan = null): array
    {
        if (! in_array($frekuensi, ['monthly', 'quarterly'], true)) {
            return [$label, $tanggal, $catatan];
        }
        $per = self::akhirPeriode($frekuensi, $label) ?? throw new \InvalidArgumentException('Periodenya belum terbaca. Tulis seperti '.($frekuensi === 'quarterly' ? '3Q26.' : 'Nov 2026.'));
        $nama = self::namaPeriode($frekuensi, $per);
        $awal = gmdate('Y-m-01', strtotime(substr($per, 0, 7).'-01 -'.($frekuensi === 'quarterly' ? 2 : 0).' month UTC'));
        if (in_array($kunci, self::TANGGAL_SENDIRI, true)) {
            if ($tanggal < $awal || $tanggal > $per) {
                throw new \InvalidArgumentException("Tanggalnya di luar {$nama}. Cek lagi periode atau tanggalnya.");
            }

            return [$nama, $tanggal, $catatan];
        }
        if ($per > now('Asia/Jakarta')->toDateString()) {
            throw new \InvalidArgumentException("{$nama} belum selesai, jadi angkanya belum mungkin terbit.");
        }
        if ($tanggal < $awal) {
            throw new \InvalidArgumentException("Tanggal rilisnya lebih dulu dari {$nama}. Cek lagi periode atau tanggalnya.");
        }
        if ($tanggal > $per && ! str_starts_with((string) $catatan, 'Rilis ')) {
            $catatan = mb_substr(trim("Rilis {$tanggal}. {$catatan}"), 0, 255);
        }

        return [$nama, $per, $catatan];
    }

    /**
     * Deret tiap seri menurut periodenya. Baris lama yang tanggalnya bukan akhir periode tetap jatuh di periode yang tertulis.
     * Bila satu periode punya dua baris, yang diisi orang menang, lalu yang tanggalnya pas.
     *
     * @return array<string, array<string, float>> seri => tanggal => nilai
     */
    public static function deret(iterable $baris): array
    {
        $isi = $bobot = [];
        foreach ($baris as $x) {
            $k = $x->series_key;
            $asli = $x->as_of_date->format('Y-m-d');
            $per = in_array($k, self::TANGGAL_SENDIRI, true) ? $asli : self::akhirPeriode((string) $x->frequency, $x->period_label) ?? $asli;
            $w = ($x->status === 'live' && $x->updated_by === null ? 0 : 2) + ($per === $asli ? 1 : 0);
            if ($w >= ($bobot[$k][$per] ?? 0)) {
                $isi[$k][$per] = (float) $x->value;
                $bobot[$k][$per] = $w;
            }
        }
        foreach ($isi as &$m) {
            ksort($m);
        }

        return $isi;
    }

    /** Pindahkan baris bulanan dan kuartalan yang tanggalnya bukan akhir periode. Nilainya tidak disentuh, dan periode yang sudah punya baris dilewati. */
    public static function rapikanTanggal(): int
    {
        $n = 0;
        $pas = MacroSeries::whereIn('frequency', ['monthly', 'quarterly'])->whereNotIn('series_key', self::TANGGAL_SENDIRI)->whereNotNull('as_of_date')->orderByDesc('as_of_date')->get();
        foreach ($pas as $x) {
            $asli = $x->as_of_date->format('Y-m-d');
            $per = self::akhirPeriode($x->frequency, $x->period_label);
            if (! $per || $per === $asli || $per > now('Asia/Jakarta')->toDateString() || MacroSeries::where('series_key', $x->series_key)->whereDate('as_of_date', $per)->exists()) {
                continue;
            }
            $x->fill(['as_of_date' => $per, 'period_label' => self::namaPeriode($x->frequency, $per), 'notes' => mb_substr(trim("Tanggal semula {$asli}. {$x->notes}"), 0, 255)])->save();
            $n++;
        }

        return $n;
    }

    /** Penutupan indeks saham dunia yang sekarang tampil, supaya serinya muncul di Admin dan bisa diteruskan dengan tangan. */
    public static function sisipkanIndeks(): int
    {
        $n = 0;
        $isi = json_decode(file_get_contents(resource_path('data-makro/internasional.json')), true, 512, JSON_THROW_ON_ERROR)['indeks'];
        foreach ($isi as $k => $r) {
            $n += self::banyak('idx_'.$k, [$r['per'] => $r['nilai']], preg_replace('/^www\./', '', (string) parse_url($r['url'], PHP_URL_HOST)), $r['url'], false);
        }
        foreach (['sx5e' => ['2026-12-02', 6210.59], 'hstech' => ['2026-12-03', 3515.12], 'csi' => ['2026-12-03', 4059.93]] as $k => [$d, $v]) {
            $n += self::banyak('idx_'.$k, [$d => $v], 'Data riset, penerbitnya belum tercatat', null, false);
        }

        return $n;
    }

    /** Seri harian dan rilis Amerika Serikat yang dikenal di sini, di luar daftar isian bulanan dan kuartalan. @return array<int, string> */
    public static function kunciTersimpan(): array
    {
        return [...array_keys(self::HARIAN), ...array_keys(self::RILIS)];
    }

    /** Bulanan atau kuartalan yang disimpan di tanggal berlakunya. EFFR harian, jadi tidak termasuk. */
    public static function tanggalSendiri(string $kunci): bool
    {
        return in_array($kunci, self::TANGGAL_SENDIRI, true) && ! isset(self::HARIAN[$kunci]);
    }

    /** @return array{0: string, 1: string, 2: string, 3: string} nama, wilayah, satuan, frekuensi */
    public static function keterangan(string $kunci): array
    {
        if (isset(self::HARIAN[$kunci])) {
            return [...self::HARIAN[$kunci], 'daily'];
        }
        if (isset(self::RILIS[$kunci])) {
            return self::RILIS[$kunci];
        }
        $k = collect(MacroController::manualCatalog())->firstWhere('series_key', $kunci) ?? throw new \InvalidArgumentException("Seri {$kunci} tidak dikenal.");

        return [$k['label'], $k['region'], $k['unit'], $k['frequency']];
    }

    public static function namaBulan(string $per): string
    {
        return self::BULAN[(int) substr($per, 5, 2) - 1].' '.substr($per, 0, 4);
    }

    /**
     * Imbal hasil penutupan SUN seri acuan 5, 10, 15, dan 20 tahun, 31 Desember 2025 sampai 18 Desember 2026 (DJPPR).
     *
     * @return array<string, array<string, float>> kunci seri => tanggal => persen
     */
    public static function sbn(): array
    {
        $isi = [];
        foreach (array_slice(file(resource_path('data-makro/sbn.csv'), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES), 1) as $baris) {
            $v = explode(',', $baris);
            foreach (['sbn_5y', 'sbn_10y', 'sbn_15y', 'sbn_20y'] as $i => $k) {
                if ($v[$i + 1] !== '') {
                    $isi[$k][$v[0]] = (float) $v[$i + 1];
                }
            }
        }

        return $isi;
    }

    /**
     * Penutupan IHSG dan beli bersih asing (Rp miliar) 1 September 2025 sampai 2 Desember 2026.
     *
     * @return array{ihsg: array<string, float>, asing: array<string, float>}
     */
    public static function bursa(): array
    {
        $isi = ['ihsg' => [], 'asing' => []];
        foreach (array_slice(file(resource_path('data-makro/bursa.csv'), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES), 1) as $baris) {
            [$d, $i, $a] = explode(',', $baris);
            $isi['ihsg'][$d] = (float) $i;
            $isi['asing'][$d] = (float) $a;
        }

        return $isi;
    }

    /** Kurs JISDOR harian sejak Agustus 2025 yang ikut di repo. @return array<string, float> */
    public static function jisdor(): array
    {
        $isi = [];
        foreach (array_slice(file(resource_path('data-makro/jisdor.csv'), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES), 1) as $baris) {
            [$d, $v] = explode(',', $baris);
            $isi[$d] = (float) $v;
        }

        return $isi;
    }
}
