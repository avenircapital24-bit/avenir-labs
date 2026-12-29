<?php

namespace App\Services\MyAvenir;

use App\Models\MacroSeries;
use App\Services\Makro\Domestik;
use App\Services\Makro\Internasional;
use App\Services\Makro\Simpanan;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Angka Dashboard Makro untuk My Avenir, cuma dibaca. Deretnya dari Makro\Domestik dan Makro\Internasional, sama persis dengan yang digambar halaman makro.
 * Penarikan data dari luar (Makro\Penyegar) sengaja tidak dipanggil dari sini.
 */
class DataMakro
{
    private const SEJAK_HARIAN = '2026-12-01'; // fed funds: rata-rata bulanan sebelum tanggal ini, harian sesudahnya

    /** id => nama, deret di halaman makro, seri di macro_series, jarak titik, [awalan, desimal, akhiran], penerbit, kata yang dikenali agent */
    private const DAFTAR = [
        'indonesia' => [
            'bi' => ['BI Rate', 'bi', 'bi_rate', 'tangga', ['', 2, '%'], 'Bank Indonesia', 'bi rate|suku bunga(?! (the )?(fed|as\b|amerika))'],
            'infl' => ['Inflasi YoY', 'infl', 'cpi_yoy', 'bulan', ['', 2, '%'], 'BPS', 'inflasi(?! (inti|pangan|bergejolak|as\b|amerika|us\b))'],
            'gdp' => ['PDB YoY', 'gdp', 'gdp_yoy', 'kuartal', ['', 2, '%'], 'BPS', '(pdb|pertumbuhan ekonomi)(?! (as\b|amerika|us\b))'],
            'idr' => ['USD/IDR', 'idr', 'usdidr', 'hari', ['', 0, ''], 'Bank Indonesia (JISDOR)', '(?<!dalam )(?<!\d )(rupiah|kurs(?! (euro?\b|yen|jpy|yuan|cny|sgd|dolar (singapura|australia)))( dolar| usd)?|usd ?\/? ?idr|(?<!indeks )dolar(?! (index|singapura|australia)))'],
            'ihsg' => ['IHSG', 'ihsg', null, 'hari', ['', 0, ''], 'BEI', 'ihsg'],
            'sbn' => ['SBN 10 tahun', 'sbn', 'sbn_10y', 'hari', ['', 2, '%'], 'DJPPR Kementerian Keuangan', '(sbn|obligasi negara|obligasi pemerintah)(?! ?(tenor )?(?!10(?!\d))\d)'],
            'cds' => ['CDS 5 tahun', 'cds', 'cds_5y', 'hari', ['', 1, ' bp'], 'Riwayat riset Avenir', 'cds'],
            'flow' => ['Arus asing kumulatif', 'flow', null, 'hari', ['Rp', 1, ' T'], 'BEI, pasar reguler', 'arus asing'],
            'cadev' => ['Cadangan devisa', 'cadev', 'cadangan_devisa', 'bulan', ['US$', 1, ' B'], 'Bank Indonesia', 'cadangan devisa|cadev'],
            'nd' => ['Neraca perdagangan', 'nd', 'trade_balance', 'bulan', ['US$', 2, ' B'], 'BPS', 'neraca (per)?dagang'],
            'ca' => ['Transaksi berjalan', 'ca', 'current_account', 'kuartal', ['', 1, '% PDB'], 'Bank Indonesia', 'transaksi berjalan|current account'],
            'pmi' => ['PMI manufaktur', 'pmi', 'pmi_manufaktur', 'bulan', ['', 1, ''], 'S&P Global', 'pmi'],
            'ikk' => ['Keyakinan konsumen', 'ikk', 'ikk', 'bulan', ['', 1, ''], 'Bank Indonesia', 'keyakinan konsumen|ikk'],
            'm2' => ['M2 YoY', 'm2', 'm2_yoy', 'bulan', ['', 2, '%'], 'Bank Indonesia', 'm2|uang beredar'],
        ],
        'global' => [
            'effr' => ['Fed funds', 'EFFR', 'effr', 'campur', ['', 2, '%'], 'Federal Reserve', 'fed funds|the fed|suku bunga (the )?(fed|as\b|amerika)'],
            'u10' => ['UST 10 tahun', '10Y', 'ust_10y', 'hari', ['', 2, '%'], 'US Treasury', '(ust|treasury)(?! ?(tenor )?(?!10(?!\d))\d)'],
            'u2' => ['UST 2 tahun', '2Y', 'ust_2y', 'hari', ['', 2, '%'], 'US Treasury', '(ust|treasury) ?(tenor )?2(?!\d)'],
            'cpi' => ['CPI AS YoY', 'CPI', 'us_cpi_yoy', 'bulan', ['', 2, '%'], 'BLS', 'cpi(?! inti)|inflasi (as\b|amerika|us\b)'],
            'ccpi' => ['CPI inti AS YoY', 'CCPI', 'us_core_cpi_yoy', 'bulan', ['', 2, '%'], 'BLS', 'cpi inti|inflasi inti (as\b|amerika|us\b)'],
            'un' => ['Pengangguran AS', 'UN', 'us_unrate', 'bulan', ['', 1, '%'], 'BLS', 'pengangguran (as\b|amerika|us\b)'],
            'usgdp' => ['PDB riil AS YoY', 'GDP', 'us_gdp_yoy', 'kuartal', ['', 2, '%'], 'BEA', '(pdb|pertumbuhan ekonomi) (as\b|amerika|us\b)'],
            'wti' => ['Minyak WTI', 'WTI', 'wti', 'hari', ['US$', 2, ''], 'EIA', '(minyak )?wti|harga minyak(?! brent)'],
        ],
    ];

    /** Yang ditulis kalau pertanyaannya umum, misalnya "bagaimana makro sekarang?" */
    public const RINGKAS = ['bi', 'infl', 'gdp', 'idr', 'sbn', 'effr', 'u10'];

    private const LAMA = ['tangga' => 1095, 'campur' => 1095, 'hari' => 365, 'bulan' => 1125, 'kuartal' => 1500]; // panjang grafik, dalam hari

    /** Angka makro yang tidak ada di daftar atau ditulis dengan cara lain. Batasnya ditanyakan balik, supaya tidak menjadi batas harga saham. */
    private const LAIN = 'sbn|ust|treasury|obligasi|minyak|brent|kurs|euro?|yen|yuan|dolar|dollar|usd|(?<!dalam )(?<!\d )rupiah|inflasi|suku bunga|bi rate|fed|pengangguran|pdb|pertumbuhan ekonomi|cpi|pce|payroll|dxy|vix|cds|ihsg|pmi|ikk|m2|emas|perak|batu ?bara|cpo|nikel|kredit perbankan|penjualan eceran|devisa|neraca (per)?dagang|transaksi berjalan|arus asing|uang beredar|keyakinan konsumen';

    /** @var array<string, array>|null hasil baca, dipakai lagi selama satu permintaan */
    private ?array $isi = null;

    /** @return array{indonesia: list<array>, global: list<array>} */
    public function isi(): array
    {
        return array_map(array_values(...), $this->semua());
    }

    /** Satu indikator */
    public function satu(string $id): array
    {
        $s = $this->semua();

        return $s['indonesia'][$id] ?? $s['global'][$id];
    }

    public static function ada(string $id): bool
    {
        return isset(self::DAFTAR['indonesia'][$id]) || isset(self::DAFTAR['global'][$id]);
    }

    /** @return list<string> indikator yang disebut di kalimat, huruf kecil semua */
    public static function disebut(string $t): array
    {
        return array_keys(array_filter(self::rata(), fn ($x) => preg_match("/\b({$x[6]})/u", $t) === 1));
    }

    /** Ada angka makro yang disebut, dikenali maupun tidak. Kalimatnya huruf kecil semua. */
    public static function menyebut(string $t): bool
    {
        return preg_match('/\b('.self::LAIN.')(nya)?\b/u', $t) === 1 || self::disebut($t) !== [];
    }

    /**
     * Batas angka makro di kalimat, misalnya "rupiah di atas 18.500" atau "BI Rate di bawah 5,5". Yang sudah terbaca dibuang dari kalimatnya, supaya tidak dibaca lagi sebagai batas harga.
     *
     * @return list<array{jenis: string, nilai: float, seri: string}>
     */
    public static function batas(string &$t): array
    {
        $p = [];
        $arah = '(?:di\s?atas|lebih dari|di\s?bawah|kurang dari)';
        $nilai = '(?:rp\.?|us\$)?\s*-?(?:\d{1,3}(?:\.\d{3})+(?:,\d+)?|\d{1,3}(?:,\d{3}){2,}|\d+(?:[.,]\d+)?)(?![.,]?\d)\s*(?:%|persen|bp)?';
        foreach (self::rata() as $id => $x) {
            // Batas kedua boleh menyusul tanpa menyebut namanya lagi: "rupiah di atas 18.500 atau di bawah 17.000"
            $pola = "/\b(?:{$x[6]})\w*(?:\s*(?:10\s*)?(?:tahun|thn|y)\b)?(?:\s+(?:yoy|nya|indonesia|ri|acuan|sekarang|sudah|mulai|naik|turun|sampai|ke|jadi|menjadi))*\s+(?<batas>$arah\s*$nilai(?:\s*(?:,|atau|dan)*\s*$arah\s*$nilai)*)/u";
            $t = preg_replace_callback($pola, function ($m) use (&$p, $id, $x, $arah) {
                preg_match_all("/($arah)\D*?(-?\d[\d.,]*)/u", $m['batas'], $semua, PREG_SET_ORDER);
                foreach ($semua as [, $a, $n]) {
                    $p[] = ['jenis' => preg_match('/atas|lebih/', $a) ? 'makro_atas' : 'makro_bawah', 'nilai' => self::angka(rtrim($n, '.,'), $x[4]), 'seri' => $id];
                }

                return ' ';
            }, $t);
        }

        return $p;
    }

    /** 18.500 dan 1.234,5 ribuan titik, kecuali untuk persen: 6.125 di BI Rate berarti 6,125. 18,500 cuma ribuan untuk angka tanpa desimal, seperti kurs dan IHSG. */
    private static function angka(string $n, array $bentuk): float
    {
        [, $desimal, $akhiran] = $bentuk;

        return (float) match (true) {
            str_starts_with($akhiran, '%') && preg_match('/^-?\d{1,3}\.\d{3}$/', $n) === 1 => $n,
            preg_match('/^-?\d{1,3}(\.\d{3})+/', $n) === 1 => str_replace(['.', ','], ['', '.'], $n),
            preg_match($desimal === 0 ? '/^-?\d{1,3}(,\d{3})+$/' : '/^-?\d{1,3}(,\d{3}){2,}$/', $n) === 1 => str_replace(',', '', $n),
            default => str_replace(',', '.', $n),
        };
    }

    public static function kalimatBatas(array $p): string
    {
        $x = self::rata()[$p['seri']];

        return $x[0].($p['jenis'] === 'makro_atas' ? ' di atas ' : ' di bawah ').$x[4][0].DataContoh::angka((float) $p['nilai'], 2).$x[4][2];
    }

    private static function rata(): array
    {
        return self::DAFTAR['indonesia'] + self::DAFTAR['global'];
    }

    private function semua(): array
    {
        return $this->isi ??= ['indonesia' => $this->wilayah('indonesia', fn () => Domestik::isi()['S']), 'global' => $this->wilayah('global', fn () => Internasional::isi()['seri'])];
    }

    private function wilayah(string $w, callable $baca): array
    {
        try {
            $S = $baca();
            $tabel = $this->barisAkhir(array_filter(array_column(self::DAFTAR[$w], 2)));
        } catch (Throwable $e) {
            report($e);
            $gagal = true;
        }

        return collect(self::DAFTAR[$w])->map(fn ($x, $id) => ['id' => $id, 'nama' => $x[0], 'bentuk' => $x[4], 'jarak' => $x[3]]
            + (isset($gagal) ? ['kosong' => 'Bagian ini gagal dibaca. Coba lagi sebentar lagi.', 'gagal' => true] : $this->susun($x, array_values($S[$x[1]] ?? []), $tabel->get($x[2])))
            + ['nilai' => null, 'teks' => null, 'tanggal' => null, 'per' => null, 'lalu' => null, 'sumber' => null, 'titik' => [], 'kosong' => null, 'gagal' => false])->all();
    }

    /** @param  list<array{int, float}>  $titik  hari sejak 1970 dan nilainya */
    private function susun(array $x, array $titik, ?Collection $baris): array
    {
        [, , , $jarak, $bentuk, $penerbit] = $x;
        if (! $titik) {
            return ['kosong' => 'Belum ada di data Avenir.'];
        }
        [$h, $v] = $titik[count($titik) - 1];
        // BI Rate digambar sebagai tangga, jadi pembandingnya angka lain yang terakhir berlaku, bukan titik sebelumnya
        $lalu = $jarak === 'tangga' ? collect($titik)->last(fn ($p) => (float) $p[1] !== (float) $v) : ($titik[count($titik) - 2] ?? null);
        $mulai = $h - self::LAMA[$jarak];

        return ['nilai' => (float) $v, 'teks' => self::teks((float) $v, $bentuk), 'tanggal' => $t = self::per($h, $jarak), 'per' => "per $t",
            'lalu' => $lalu ? ['teks' => self::teks((float) $lalu[1], $bentuk), 'per' => ($jarak === 'tangga' ? 'sampai ' : '').self::per($lalu[0], $jarak)] : null,
            'sumber' => $this->sumber($h, (float) $v, $baris) ?? $penerbit.($x[1] === 'flow' ? ', dijumlah sejak '.self::per($titik[0][0], 'hari') : ''),
            'titik' => array_values(array_filter($titik, fn ($p) => $p[0] >= $mulai))];
    }

    /** Sumber yang tercatat di tabel, kalau angka terakhirnya memang dari sana. Titik bulanan dan kuartalan ditulis di awal periodenya, barisnya di akhir. */
    private function sumber(int $h, float $v, ?Collection $baris): ?string
    {
        return $baris?->first(fn ($b) => ($s = Domestik::hari($b->as_of_date->format('Y-m-d')) - $h) >= 0 && $s <= 92 && abs($b->value - $v) < 0.0051 && filled($b->source))?->source;
    }

    /** @return Collection<string, Collection<int, MacroSeries>> beberapa baris terakhir tiap seri */
    private function barisAkhir(array $kunci): Collection
    {
        return MacroSeries::whereIn('series_key', $kunci)->whereNotNull('value')->whereNotNull('as_of_date')->where('status', '!=', 'unavailable')->where('as_of_date', '>=', now()->subDays(400)->toDateString())
            ->orderByDesc('as_of_date')->get(['series_key', 'as_of_date', 'value', 'source'])->groupBy('series_key');
    }

    private static function per(int $h, string $jarak): string
    {
        $t = Domestik::iso($h);

        return match (true) {
            $jarak === 'kuartal' => intdiv((int) substr($t, 5, 2) + 2, 3).'Q'.substr($t, 2, 2),
            $jarak === 'bulan', $jarak === 'campur' && $t < self::SEJAK_HARIAN => Simpanan::namaBulan($t),
            default => (int) substr($t, 8, 2).' '.Simpanan::namaBulan($t),
        };
    }

    private static function teks(float $v, array $bentuk): string
    {
        return ($v < 0 && round($v, $bentuk[1]) != 0 ? '-' : '').$bentuk[0].number_format(abs($v), $bentuk[1], ',', '.').$bentuk[2];
    }
}
