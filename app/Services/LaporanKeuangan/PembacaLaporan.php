<?php

namespace App\Services\LaporanKeuangan;

use App\Services\CurrencyExchangeService;
use App\Services\DynamicFinancialStatementService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Laba rugi, neraca, dan arus kas satu emiten untuk menu Finansial Terminal, akun per akun seperti di xlsx IDX.
 *
 * Laba rugi dan arus kas di xlsx selalu kumulatif sejak awal tahun (3, 6, 9, 12 bulan).
 * Angka satu kuartal didapat dari selisih dua laporan; kalau salah satunya tidak ada, kuartal itu tidak ditampilkan, tidak dikira-kira.
 * Begitu juga akun yang hanya ada di salah satu dari dua laporan itu: sel kosong bisa berarti nol, bisa juga tergabung di akun lain.
 * Sel kosong baru dianggap nol kalau laporannya sendiri membuktikannya, lihat terbuktiNol().
 */
class PembacaLaporan
{
    public const JENIS = ['income', 'balance', 'cashflow'];
    public const PERIODE = ['tahunan', 'kuartalan', 'kumulatif'];
    private const URUT = ['Q1' => 1, 'Q2' => 2, 'Q3' => 3, 'FY' => 4];
    private const BULAN = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    private const POS_LAINNYA = '/^(pendapatan|beban)( operasional| usaha)? lainnya/iu';
    /** Dua nama yang dipakai bergantian untuk satu akun, lihat samakanNama(). */
    private const PADANAN = [['pendapatan_bunga', 'pendapatan_keuangan']];
    private const MAKS = ['tahunan' => 10, 'kuartalan' => 20, 'kumulatif' => 20];

    public function ambil(string $kode, string $periode = 'tahunan', ?string $mataUang = null): array
    {
        $kode = strtoupper(trim($kode));
        $periode = in_array($periode, self::PERIODE, true) ? $periode : 'tahunan';
        $mataUang = in_array($mataUang, ['IDR', 'USD'], true) ? $mataUang : null;
        $cap = DB::table('fs_filings')->where('kode', $kode)->selectRaw('count(*) as n, max(updated_at) as t')->first();

        // Ringkasan mengisi periode yang xlsx-nya tidak ada, jadi simpanannya diperbarui juga kalau ringkasannya berubah.
        $ringkas = Schema::hasTable('emiten_financials') ? DB::table('emiten_financials')->where('kode', $kode)->selectRaw('count(*) as n, max(updated_at) as t')->first() : null;

        return Cache::remember("laporan_keuangan_16_{$kode}_{$periode}_{$mataUang}_" . md5("{$cap->n}|{$cap->t}|{$ringkas?->n}|{$ringkas?->t}"), 21600, fn () => $this->susun($kode, $periode, $mataUang));
    }

    private function susun(string $kode, string $periode, ?string $mataUang): array
    {
        $ditahan = LaporanTertukar::ditahan($kode);
        $filing = DB::table('fs_filings as f')->join('fs_source_documents as d', 'd.id', '=', 'f.source_document_id')
            ->where('f.kode', $kode)->where('f.is_current_published', true)
            ->get(['f.id', 'f.fiscal_year', 'f.quarter', 'f.period_start', 'f.period_end', 'f.currency', 'f.raw_scale', 'f.audit_status', 'f.consolidation', 'd.original_filename'])
            ->filter(fn ($f) => isset(self::URUT[$f->quarter]) && !in_array($f->id, $ditahan))
            ->sortByDesc(fn ($f) => $f->fiscal_year * 4 + self::URUT[$f->quarter])->values();
        if ($filing->isEmpty()) {
            return $this->tanpaXlsx($kode, $periode, $mataUang);
        }

        $benar = array_column(MataUangLaporan::laporan($kode), null, 'id');
        $filing->each(function ($f) use ($benar) {
            $f->currency = $benar[$f->id]->mata_uang ?? $f->currency;
            $f->raw_scale = $benar[$f->id]->skala ?? $f->raw_scale;
        });

        $data = $this->muat($filing);
        $this->luruskanLabaPerSaham($data, $kode);
        $asli = $filing->first()->currency;
        $tujuan = $mataUang ?? $asli;
        // Diagram Arus Laba Rugi meminta tanpa mata uang dan menyusun akunnya sendiri dari xlsx, jadi di sana periodenya tidak ditambah.
        $ringkasan = $mataUang ? LaporanRingkasan::baca($kode, $asli, $this->totalAset($data['balance'] ?? []), (bool) preg_match('/^[4568]/', (string) ($data['income'][0]['lembar'] ?? ''))) : null;
        $laporan = [];
        foreach (self::JENIS as $jenis) {
            $laporan[$jenis] = $this->laporan($jenis, $data[$jenis] ?? [], $periode, $tujuan, $ringkasan);
        }

        // Hanya untuk diagram Arus Laba Rugi, yang meminta tanpa mata uang. Tabel di menu Finansial tetap persis isi xlsx-nya.
        if ($periode === 'kumulatif' && !$mataUang && ($ttm = TtmRingkasan::susun($kode, $laporan['income'], $laporan['balance'], $asli))) {
            $laporan['income_ttm'] = $ttm;
        }
        if ($periode === 'kumulatif' && !$mataUang && ($kuartal = TtmRingkasan::kuartal($kode, $laporan['income'], $laporan['balance'], $asli))) {
            $laporan['income_kuartal'] = $kuartal;
        }

        return [
            'kode' => $kode,
            'ada_xlsx' => true,
            'periode' => $periode,
            'mata_uang' => $tujuan,
            'mata_uang_asli' => $asli,
            'terakhir' => self::label($filing->first()->fiscal_year, self::URUT[$filing->first()->quarter]),
            'jumlah_file' => $filing->count(),
            'laporan' => $laporan,
        ] + ($asli === 'USD' && $tujuan === 'USD' && $periode === 'kumulatif' ? ['kurs' => $this->kursRata([...$laporan['income']['periode'], ...($laporan['income_ttm']['periode'] ?? []), ...($laporan['income_kuartal']['periode'] ?? [])])] : []);
    }

    /** Emiten yang belum punya xlsx satu pun: semua periodenya dari ringkasan. */
    private function tanpaXlsx(string $kode, string $periode, ?string $mataUang): array
    {
        $dasar = ['kode' => $kode, 'ada_xlsx' => false, 'periode' => $periode];
        $keuangan = Schema::hasTable('master_stocks') && DB::table('master_stocks')->where('code', $kode)->where('sector', 'like', 'Financial%')->exists();
        if (!$mataUang || !($ringkasan = LaporanRingkasan::baca($kode, null, [], $keuangan))->ada()) {
            return $dasar;
        }
        $n = $ringkasan->terakhir();

        return $dasar + ['mata_uang' => $mataUang, 'mata_uang_asli' => $ringkasan->mataUang, 'terakhir' => self::label(intdiv($n - 1, 4), ($n - 1) % 4 + 1), 'jumlah_file' => 0,
            'laporan' => array_combine(self::JENIS, array_map(fn ($jenis) => $this->laporan($jenis, [], $periode, $mataUang, $ringkasan), self::JENIS))];
    }

    /** @return array<int, float> total aset tiap periode di neraca xlsx, termasuk kolom pembandingnya */
    private function totalAset(array $neraca): array
    {
        $aset = [];
        foreach ($neraca as $s) {
            $r = $s['baris']['jumlah_aset'] ?? [];
            $aset[$s['tahun'] * 4 + $s['q']] = $r['b'] ?? null;
            $aset[($s['tahun'] - 1) * 4 + 4] ??= $r['c'] ?? null;
        }

        return array_filter($aset, fn ($v) => $v > 0);
    }

    /**
     * Kurs rata-rata tiap kuartal di laba rugi, supaya diagram Arus Laba Rugi bisa menyusun akunnya dalam dolar lalu menampilkan rupiah.
     * Kuartal yang kursnya belum ada tidak dikirim, jadi diagramnya tetap dolar daripada memakai kurs perkiraan.
     *
     * @return array<string, float> kunci tahun-kuartal
     */
    private function kursRata(array $periode): array
    {
        $kurs = [];
        foreach ($periode as $p) {
            [$tahun, $akhir] = array_map('intval', explode('-', $p['kunci']));
            foreach (range(1, $akhir) as $q) {
                $k = $this->kursKuartal($tahun, $q);
                if ($k['source'] !== 'default_fallback') {
                    $kurs["{$tahun}-{$q}"] = $k['avg'];
                }
            }
        }

        return $kurs;
    }

    /** @return array<string, list<array>> tiap jenis laporan: daftar lembar, terbaru dulu, berisi baris dengan angka berjalan (b) dan pembanding (c) */
    private function muat($filing): array
    {
        $lembar = DB::table('fs_filing_sheets')->whereIn('filing_id', $filing->pluck('id'))->where('chosen', true)
            ->get(['id', 'filing_id', 'statement_type', 'sheet_name', 'parse_status'])->groupBy('filing_id');
        $idLembar = $lembar->flatten(1)->pluck('id');
        $fakta = DB::table('fs_fact_values as v')->join('fs_source_lines as l', 'l.id', '=', 'v.source_line_id')
            ->whereIn('l.filing_sheet_id', $idLembar)->whereNotNull('v.raw_numeric')
            ->get(['v.source_line_id', 'v.is_comparative', 'v.raw_numeric'])->groupBy('source_line_id');
        $baris = DB::table('fs_source_lines as l')->leftJoin('fs_account_identities as i', 'i.id', '=', 'l.account_identity_id')
            ->whereIn('l.filing_sheet_id', $idLembar)->orderBy('l.filing_sheet_id')->orderBy('l.source_order')
            ->get(['l.id', 'l.filing_sheet_id', 'l.source_row', 'l.original_label_id', 'l.original_label_en', 'l.line_role', 'l.raw_indent', 'l.parent_line_id', 'i.stable_key'])
            ->groupBy('filing_sheet_id');

        $hasil = [];
        foreach ($filing as $f) {
            $skala = (int) $f->raw_scale ?: 1;
            foreach ($lembar[$f->id] ?? [] as $s) {
                $isi = [];
                foreach ($baris[$s->id] ?? [] as $l) {
                    $b = $c = null;
                    foreach ($fakta[$l->id] ?? [] as $v) {
                        $v->is_comparative ? $c = (float) $v->raw_numeric : $b = (float) $v->raw_numeric;
                    }
                    $isi[$l->source_row] = ['id' => $l->id, 'kunci' => $l->stable_key, 'label' => $l->original_label_id, 'en' => $l->original_label_en, 'peran' => $l->line_role,
                        'indent' => (int) $l->raw_indent, 'induk' => $l->parent_line_id, 'b' => $b, 'c' => $c, 'baris' => (int) $l->source_row];
                }
                $hasil[$s->statement_type][] = ['tahun' => (int) $f->fiscal_year, 'q' => self::URUT[$f->quarter], 'mata_uang' => $f->currency, 'skala' => $skala, 'akhir' => $f->period_end,
                    'awal' => $f->period_start, 'audit' => $f->audit_status, 'file' => $f->original_filename, 'lembar' => $s->sheet_name, 'filing' => $f->id,
                    'baris' => $this->rapikan($isi, $s->parse_status === DynamicFinancialStatementService::PARSER)];
            }
        }
        // Data yang disimpan pembaca lama belum memeriksa pembulatannya; angka neraca yang menentukan untuk satu file.
        $betul = [];
        foreach ($hasil['balance'] ?? [] as $s) {
            $betul[$s['filing']] = SusunanBaris::skalaSebenarnya(array_column($s['baris'], 'b'), $s['skala']);
        }
        foreach ($hasil as &$daftar) {
            foreach ($daftar as &$s) {
                $s['skala_eps'] = $s['skala'];
                $s['skala'] = $betul[$s['filing']] ?? $s['skala'];
                foreach ($s['baris'] as &$r) {
                    if (!$r['eps']) {
                        $r['b'] = $r['b'] === null ? null : $r['b'] * $s['skala'];
                        $r['c'] = $r['c'] === null ? null : $r['c'] * $s['skala'];
                    }
                }
                unset($r);
            }
            unset($s);
        }
        unset($daftar);

        return $hasil;
    }

    /** Samakan bentuk baris dari pembaca lama dan baru: berurut, induk memakai kunci, tanpa baris kosong. */
    private function rapikan(array $isi, bool $baru): array
    {
        if ($baru) {
            $kunci = array_column($isi, 'kunci', 'id');
            $isi = array_map(fn ($r) => ['induk' => $r['induk'] ? ($kunci[$r['induk']] ?? null) : null] + $r, $isi);
        } else {
            $susunan = SusunanBaris::susun(array_values(array_map(fn ($r) => ['baris' => $r['baris'], 'label' => $r['label'], 'indent' => $r['indent'], 'ada' => $r['b'] !== null || $r['c'] !== null], $isi)));
            $isi = array_intersect_key($isi, $susunan);
            foreach ($isi as $n => &$r) {
                $s = $susunan[$n];
                $r = ['kunci' => $s['kunci'], 'peran' => $s['peran'], 'induk' => $s['induk'] === null ? null : $susunan[$s['induk']]['kunci']] + $r;
            }
            unset($r);
        }

        $hasil = [];
        foreach ($isi as $r) {
            $hasil[$r['kunci']] = ['eps' => SusunanBaris::perSaham($r['label'])] + $r;
        }

        return $hasil;
    }

    /**
     * Laba per saham di sebagian file ikut dibagi pembulatan (BBRI 2Q26 tertulis 0,000205 untuk Rp205).
     * Yang benar ditentukan dari jumlah saham yang tersirat, laba dibagi laba per saham, dibandingkan antarlaporan emiten itu.
     */
    private function luruskanLabaPerSaham(array &$data, string $kode): void
    {
        $calon = [];
        foreach ($data['income'] ?? [] as $i => $s) {
            $eps = null;
            foreach ($s['baris'] as $r) {
                $eps ??= $r['eps'] && $r['b'] ? $r['b'] : null;
            }
            $laba = ($s['baris']['laba_rugi_yang_dapat_diatribusikan_ke_entitas_induk'] ?? $s['baris']['jumlah_laba_rugi'] ?? [])['b'] ?? null;
            if ($eps && $laba) {
                $calon[$i] = [abs($laba / $eps), abs($laba / $eps / $s['skala_eps'])];
            }
        }
        if (!$calon) {
            return;
        }
        $tengah = function (int $n) use ($calon) {
            $v = array_column($calon, $n);
            sort($v);

            return $v[intdiv(count($v), 2)];
        };
        $acuan = $tengah(0) <= 5e12 ? $tengah(0) : $tengah(1);
        foreach ($data['income'] as $i => &$s) {
            $c = $calon[$i] ?? null;
            if (!$c || $s['skala_eps'] <= 1 || abs(log($c[0] / $acuan)) <= abs(log($c[1] / $acuan))) {
                continue;
            }
            foreach ($s['baris'] as &$r) {
                if ($r['eps']) {
                    $r['b'] = $r['b'] === null ? null : $r['b'] * $s['skala_eps'];
                    $r['c'] = $r['c'] === null ? null : $r['c'] * $s['skala_eps'];
                }
            }
            unset($r);
        }
        unset($s);

        // Ada yang menulisnya per 1.000 saham di semua laporan, jadi terakhir dicocokkan dengan jumlah saham beredar.
        $saham = Schema::hasTable('stock_prices') ? (float) DB::table('stock_prices')->whereIn('kode', [$kode, "{$kode}.JK"])->where('listed_shares', '>', 0)->orderByDesc('date')->value('listed_shares') : 0;
        foreach ($data['income'] as &$s) {
            $laba = $s['baris']['laba_rugi_yang_dapat_diatribusikan_ke_entitas_induk'] ?? $s['baris']['jumlah_laba_rugi'] ?? null;
            foreach ($s['baris'] as &$r) {
                foreach ($r['eps'] && $laba ? ['b', 'c'] : [] as $n) {
                    $r[$n] = $r[$n] === null ? null : $r[$n] * LabaPerSaham::pengali((float) $r[$n], (float) $laba[$n], $saham);
                }
            }
            unset($r);
        }
        unset($s);
    }

    private function laporan(string $jenis, array $lembar, string $periode, string $tujuan, ?LaporanRingkasan $ringkasan = null): array
    {
        if (!$lembar && !$ringkasan?->ada()) {
            return ['periode' => [], 'baris' => [], 'grafik' => [], 'kosong' => []];
        }
        [$baris, $tabel] = $this->gabung($jenis, $lembar, $ringkasan);
        [$kolom, $kosong] = $this->kolom($jenis, $tabel, $periode);
        $kolom = array_slice($kolom, 0, self::MAKS[$periode]);
        if ($jenis === 'income') {
            $this->samakanNama($lembar, $kolom, $tabel);
        }

        $sejakAkhir = false;
        foreach ($baris as $k => &$r) {
            $r['saat'] = $jenis === 'cashflow' ? (str_contains($k, 'awal_periode') ? 'awal' : (($sejakAkhir = $sejakAkhir || str_contains($k, 'akhir_periode')) ? 'akhir' : null)) : null;
            $r['nilai'] = $r['mentah'] = array_map(fn ($p) => $this->nilai($k, $r, $p, $tabel, $jenis, $tujuan), $kolom);
            $r['tahan'] = [];
            $r['sel'] = array_map(fn ($p) => $tabel[$p['idx']]['baris'][$k]['baris'] ?? null, $kolom);
        }
        unset($r);
        $this->tahanYangTidakSebanding($baris, $kolom, $tabel, $jenis === 'income', $jenis === 'balance' ? [] : $this->persamaan($jenis, $baris));
        $dariRingkasan = array_keys(array_filter($kolom, fn ($p) => self::ringkasan($p, $tabel)));
        $baris = $this->tampak($baris, $jenis, $dariRingkasan);

        return [
            'periode' => array_map(fn ($p) => $this->keterangan($p, $tabel, $jenis, $tujuan), $kolom),
            'baris' => array_values(array_map(fn ($r, $k) => ['k' => $k, 'nama' => $r['label'], 'en' => $r['en'], 'peran' => $r['peran'], 'induk' => $r['induk'], 'lvl' => $r['lvl'], 'nilai' => $r['nilai'], 'sel' => $r['sel']]
                + ($r['kurang'] ? ['kurang' => true] : []) + (isset($r['dihitung']) ? ['dihitung' => $r['dihitung']] : []) + ($r['tahan'] ? ['tahan' => $r['tahan']] : []) + (($r['waspada'] ?? []) ? ['waspada' => $r['waspada']] : []), $baris, array_keys($baris))),
            'grafik' => $this->grafik($jenis, $baris, count($kolom)),
            'kosong' => $kosong,
            'tidak_seimbang' => $jenis === 'balance' ? $this->tidakSeimbang($baris, array_diff_key($kolom, array_flip($dariRingkasan))) : [],
        ];
    }

    /**
     * Satukan daftar akun semua periode, urut seperti laporan terbaru; akun yang hanya ada di laporan lama masuk setelah tetangganya.
     * $tabel berisi angka tiap periode. Periode tanpa file sendiri diisi dari kolom pembanding laporan setahun sesudahnya dan ditandai.
     */
    private function gabung(string $jenis, array $lembar, ?LaporanRingkasan $ringkasan = null): array
    {
        $urut = $info = $tabel = [];
        foreach ($lembar as $s) {
            $sebelum = null;
            foreach ($s['baris'] as $k => $r) {
                if ($k === 'jumlah_pendapatan_komprehensif_lainnya_setelah_pajak') {
                    $r['induk'] = null; // di sebagian lembar ada di dalam judulnya, di lembar lain berdiri sendiri; disamakan supaya satu baris
                }
                if (!isset($info[$k])) {
                    $info[$k] = ['label' => $r['label'], 'en' => $r['en'], 'peran' => $r['peran'], 'induk' => $r['induk'], 'eps' => $r['eps'], 'kurang' => SusunanBaris::mengurangi($jenis, $r['label']) && $r['peran'] === 'DETAIL'];
                    array_splice($urut, $sebelum === null ? 0 : array_search($sebelum, $urut, true) + 1, 0, [$k]);
                }
                $sebelum = $k;
            }
            $tabel[$s['tahun'] * 4 + $s['q']] = array_diff_key($s, ['baris' => 1]) + ['pembanding' => false,
                'dipakai' => array_filter(array_column($s['baris'], 'c', 'kunci')), 'baris' => array_map(fn ($r) => ['v' => $r['b'], 'baris' => $r['baris']], array_filter($s['baris'], fn ($r) => $r['b'] !== null))];
        }
        $info = array_replace(array_flip($urut), $info);
        $kelompok = $this->kelompok($jenis, $info);
        foreach ($lembar as $s) {
            $idx = ($s['tahun'] - 1) * 4 + ($jenis === 'balance' ? 4 : $s['q']);
            $isi = array_map(fn ($r) => ['v' => $r['c'], 'baris' => $r['baris']], array_filter($s['baris'], fn ($r) => $r['c'] !== null));
            if (!isset($tabel[$idx])) {
                if ($isi) {
                    $tabel[$idx] = ['tahun' => $s['tahun'] - 1, 'q' => $idx % 4 ?: 4, 'pembanding' => true, 'audit' => null, 'akhir' => $this->setahunLalu($s, $jenis), 'dipakai' => array_filter(array_column($s['baris'], 'b', 'kunci')), 'baris' => $isi] + array_diff_key($s, ['baris' => 1]);
                }
            } elseif (!$tabel[$idx]['pembanding'] && ($isian = $this->tambalan($kelompok, $tabel[$idx], $isi, $s['skala']))) {
                $tabel[$idx]['baris'] += array_map(fn ($r) => ['v' => $r['v'], 'baris' => null], $isian);
                $tabel[$idx]['tambalan'] = $s['file'];
            }
        }
        $info = $ringkasan?->lengkapi($jenis, $info, $tabel) ?? $info;
        krsort($tabel);
        foreach ($tabel as &$t) {
            $t['tidak_pas'] = isset($t['ringkasan']) ? [] : array_values(array_map(fn ($k) => $info[$k]['label'], array_filter(array_keys($kelompok), fn ($k) => array_intersect_key($kelompok[$k], $t['baris']) && !$this->pas($k, $kelompok[$k], $t['baris'], $t['skala']))));
        }
        unset($t);

        return [$info, $tabel];
    }

    /**
     * Sebagian file resmi, terutama tahun buku 2023, membiarkan sel akun besar kosong padahal jumlahnya terisi (penjualan dan aset tetap ASII 2023).
     * Sel kosong itu diisi dari kolom pembanding laporan sesudahnya, hanya kalau jumlahnya sama di kedua file dan rinciannya menjadi pas.
     */
    private function tambalan(array $kelompok, array $sendiri, array $berikut, int $skala): array
    {
        $isian = [];
        foreach ($kelompok as $k => $rincian) {
            $jumlah = $sendiri['baris'][$k]['v'] ?? null;
            if ($jumlah === null || ($berikut[$k]['v'] ?? null) !== $jumlah || $this->pas($k, $rincian, $sendiri['baris'] + $isian, $skala)) {
                continue;
            }
            $calon = array_filter(array_intersect_key($berikut, $rincian), fn ($r, $n) => $r['v'] && !isset($sendiri['baris'][$n]), ARRAY_FILTER_USE_BOTH);
            if ($calon && $this->pas($k, $rincian, $sendiri['baris'] + $isian + $calon, $skala)) {
                $isian += $calon;
            }
        }

        return $isian;
    }

    /** @return array<string, array<string, int>> tiap baris jumlah: rincian yang seharusnya membentuknya, dengan tandanya */
    private function kelompok(string $jenis, array $info): array
    {
        $rincian = array_filter($info, fn ($r) => $r['peran'] === 'DETAIL' && !SusunanBaris::jumlahSebagian($r['label']));
        $tanda = array_map(fn ($r) => $r['kurang'] ? -1 : 1, $rincian);
        $hasil = [];
        foreach ($info as $k => $r) {
            if ($r['peran'] !== 'TOTAL') {
                continue;
            }
            if ($r['induk'] !== null) {
                $di = function (?string $i) use ($info, $r) {
                    while ($i !== null && $i !== $r['induk']) {
                        $i = $info[$i]['induk'] ?? null;
                    }

                    return $i !== null;
                };
                $hasil[$k] = array_filter($tanda, fn ($n) => $di($info[$n]['induk']), ARRAY_FILTER_USE_KEY);
            } elseif ($jenis === 'income' && $k === 'jumlah_laba_rugi_sebelum_pajak_penghasilan') {
                $hasil[$k] = array_intersect_key($tanda, array_slice($info, 0, array_search($k, array_keys($info), true), true));
            }
        }

        return $hasil;
    }

    private function pas(string $jumlah, array $rincian, array $baris, int $skala): bool
    {
        $v = $baris[$jumlah]['v'] ?? null;
        $n = 0.0;
        foreach ($rincian as $k => $tanda) {
            $n += $tanda * ($baris[$k]['v'] ?? 0);
        }

        return $v === null || abs($n - $v) <= max(6 * $skala, abs($v) * 1e-5);
    }

    private function setahunLalu(array $s, string $jenis): string
    {
        return $jenis === 'balance' && $s['q'] !== 4 && $s['awal']
            ? \Illuminate\Support\Carbon::parse($s['awal'])->subDay()->toDateString()
            : \Illuminate\Support\Carbon::parse($s['akhir'])->subYearNoOverflow()->toDateString();
    }

    /** Kolom yang bisa ditampilkan, terbaru dulu, dan kuartal yang tidak bisa dihitung beserta laporan yang dibutuhkan. */
    private function kolom(string $jenis, array $tabel, string $periode): array
    {
        $kolom = $kosong = [];
        foreach ($tabel as $idx => $t) {
            if ($periode === 'tahunan' && $t['q'] !== 4) {
                continue;
            }
            $kurang = $periode === 'kuartalan' && $jenis !== 'balance' && $t['q'] > 1 ? $idx - 1 : null;
            if ($kurang !== null && (!isset($tabel[$kurang]) || $tabel[$kurang]['mata_uang'] !== $t['mata_uang'])) {
                $kosong[] = ['label' => self::label($t['tahun'], $t['q']), 'butuh' => self::label($t['tahun'], $t['q'] - 1)];
                continue;
            }
            $kolom[] = ['idx' => $idx, 'kurangi' => $kurang, 'jenis' => $periode];
        }

        return [$kolom, $kosong];
    }

    /**
     * PTRO menulis "Pendapatan keuangan" di 3M dan 6M, lalu "Pendapatan bunga" di 9M dan 12M, untuk akun yang sama. Kuartalnya dihitung dengan nama di laporan
     * terakhir kalau pergantiannya terjadi tepat di antara dua laporan itu dan angka sejak awal tahunnya tidak turun. Tidak berlaku untuk emiten yang pernah mengisi
     * keduanya di satu laporan, atau yang angkanya untuk periode yang sama berbeda di bawah kedua nama itu, karena di sana keduanya akun yang berbeda.
     */
    private function samakanNama(array $lembar, array &$kolom, array &$tabel): void
    {
        foreach (self::PADANAN as $nama) {
            $isi = [];
            foreach ($lembar as $s) {
                foreach (['b' => 0, 'c' => 1] as $n => $mundur) {
                    $ada = array_filter(array_map(fn ($k) => $s['baris'][$k][$n] ?? null, array_combine($nama, $nama)));
                    if (count($ada) > 1 || preg_match('/^[4568]/', (string) $s['lembar'])) {
                        continue 3;
                    }
                    foreach ($ada as $k => $v) {
                        $isi[($s['tahun'] - $mundur) * 4 + $s['q']][] = [$k, $v, $s['skala']];
                    }
                }
            }
            foreach ($isi as $x) {
                if (count($x) > 1 && $x[0][0] !== $x[1][0] && abs($x[0][1] - $x[1][1]) > 2 * max($x[0][2], $x[1][2], 500)) {
                    continue 2;
                }
            }
            foreach ($kolom as &$p) {
                if ($p['kurangi'] === null || self::ringkasan($p, $tabel)) {
                    continue;
                }
                $kini = array_values(array_filter($nama, fn ($k) => ($tabel[$p['idx']]['baris'][$k]['v'] ?? 0) != 0));
                $lalu = array_values(array_filter($nama, fn ($k) => ($tabel[$p['kurangi']]['baris'][$k]['v'] ?? 0) != 0));
                if (count($kini) === 1 && count($lalu) === 1 && $kini !== $lalu && !self::menyusut($tabel[$p['idx']]['baris'][$kini[0]]['v'], $tabel[$p['kurangi']]['baris'][$lalu[0]]['v'])) {
                    // Hanya untuk pengurang kolom ini. Laporan sebelumnya sendiri tetap tampil dengan nama aslinya.
                    $salinan = $tabel[$p['kurangi']];
                    $salinan['baris'][$kini[0]] = $salinan['baris'][$lalu[0]];
                    unset($salinan['baris'][$lalu[0]]);
                    $tabel[$p['kurangi'] = "{$p['kurangi']}:{$p['idx']}"] = $salinan;
                }
            }
            unset($p);
        }
    }

    /** Kolom yang angkanya, atau pengurangnya, dari ringkasan. */
    private static function ringkasan(array $p, array $tabel): bool
    {
        return isset($tabel[$p['idx']]['ringkasan']) || $p['kurangi'] !== null && isset($tabel[$p['kurangi']]['ringkasan']);
    }

    private function nilai(string $k, array $r, array $p, array $tabel, string $jenis, string $tujuan): ?float
    {
        $t = $tabel[$p['idx']];
        $v = $t['baris'][$k]['v'] ?? null;
        if ($p['kurangi'] !== null) {
            $lalu = $tabel[$p['kurangi']]['baris'];
            if ($r['saat'] === 'awal') {
                // Kas awal kuartal adalah kas akhir kuartal sebelumnya, bukan selisihnya.
                $akhir = array_values(array_filter(array_keys($lalu), fn ($x) => str_contains($x, 'akhir_periode')))[0] ?? null;
                $v = $akhir ? $lalu[$akhir]['v'] : null;
            } elseif ($r['saat'] !== 'akhir') {
                $w = $lalu[$k]['v'] ?? null;
                // Kosong di ringkasan berarti tidak diketahui, bukan nol.
                $v = $v === null && $w === null || ($v === null || $w === null) && self::ringkasan($p, $tabel) ? null : ($v ?? 0) - ($w ?? 0);
            }
        }
        if ($v === null) {
            return null;
        }
        if ($t['mata_uang'] !== $tujuan) {
            $kurs = $this->kurs($t, $p, $jenis === 'balance' ? 'akhir' : $r['saat']);
            $v = $tujuan === 'IDR' ? $v * $kurs : $v / $kurs;
        }

        return $r['eps'] ? round($v, 6) : round($v, abs($v) < 1e5 ? 2 : 0);
    }

    /**
     * Angka kuartal hanya sah kalau akunnya ada di kedua laporan yang diselisihkan. BBCA baru memisahkan premi asuransi di laporan tahunan 2025,
     * jadi selisihnya adalah angka setahun penuh, bukan 4Q25. Sel seperti itu dikosongkan dan alasannya dikirim ke layar:
     * 'lalu' = tidak ada di laporan sebelumnya, 'kini' = tidak ada lagi di laporan ini, 'pindah' = akun sekelompok yang isinya ikut berpindah,
     * 'susut' = angka sejak awal tahunnya turun, padahal akun seperti itu hanya bisa bertambah (premi asuransi BMRI 2025: 2,29T di 3M, 61B di 6M karena klaim dimasukkan ke sana).
     */
    private function tahanYangTidakSebanding(array &$baris, array $kolom, array $tabel, bool $labaRugi, array $persamaan): void
    {
        foreach ($kolom as $i => $p) {
            if ($p['kurangi'] === null) {
                continue;
            }
            $kini = $tabel[$p['idx']]['baris'];
            $lalu = $tabel[$p['kurangi']]['baris'];
            $nol = $this->terbuktiNol($baris, $persamaan, $tabel[$p['idx']], $tabel[$p['kurangi']], $labaRugi);
            $pindah = $asing = [];
            $susut = 0;
            $terserap = [];
            $terbesar = $kini ? max(array_map(fn ($x) => abs($x['v']), $kini)) : 0;
            foreach ($baris as $k => &$r) {
                $v = $kini[$k]['v'] ?? null;
                $w = $lalu[$k]['v'] ?? null;
                if (($v === null) !== ($w === null) && self::ringkasan($p, $tabel)) {
                    continue;
                }
                if ($r['saat'] === null && ($v === null) !== ($w === null) && ($v ?? $w) != 0 && !isset($nol[$k])) {
                    $r['tahan'][$i] = $w === null ? 'lalu' : 'kini';
                    $r['nilai'][$i] = null;
                    if ($labaRugi && $r['induk'] !== null && $r['peran'] === 'DETAIL') {
                        $pindah[$r['induk']][] = [$w === null, abs($v ?? $w)];
                    }
                    if ($labaRugi && $r['peran'] === 'DETAIL' && ($jenis = $this->jenisPos($r['label']))) {
                        $asing[$jenis][] = ['akun' => $r['label'], 'nilai' => abs($v ?? $w), 'sebab' => $r['tahan'][$i], 'induk' => $r['induk']];
                    }
                } elseif ($r['saat'] === null && $r['peran'] === 'DETAIL' && !$r['eps'] && self::menyusut($v, $w) && (($tentu = SusunanBaris::hanyaBertambah($r['label'])) || SusunanBaris::lainnyaBruto($r['label']))) {
                    // Koreksi kecil itu wajar (beban provisi BBCA 4Q24 turun Rp1 juta), angkanya tetap tampil.
                    if (abs($v - $w) <= max(5 * $tabel[$p['idx']]['skala'], abs($w) * 0.02, $terbesar * 1e-4)) {
                        $r['kum'][$i] = [$v, $w];
                        continue;
                    }
                    if (!$tentu) {
                        // Pos "lainnya" memang bisa turun, jadi angkanya tampil dengan tanda.
                        $r['waspada'][$i][] = ['akun' => $r['label'], 'sebab' => 'susut'];
                        $r['kum'][$i] = [$v, $w];
                        continue;
                    }
                    $r['tahan'][$i] = 'susut';
                    $r['nilai'][$i] = null;
                    $susut = max($susut, abs($v - $w));
                }
                $r['kum'][$i] = [$v, $w];
            }
            unset($r);
            // Akun sekelompok yang menampung pindahan itu: angka sejak awal tahunnya menyusut, atau melonjak sebesar akun yang hilang (premi asuransi BBRI 2025).
            // Hanya untuk laba rugi: di arus kas, penerimaan dan pembayaran memang wajar muncul di satu kuartal saja.
            foreach ($baris as $k => &$r) {
                $v = $kini[$k]['v'] ?? null;
                $w = $lalu[$k]['v'] ?? null;
                if ($r['peran'] !== 'DETAIL' || !$v || !$w || !isset($pindah[$r['induk'] ?? ''])) {
                    continue;
                }
                $selisih = $v - $w;
                foreach ($pindah[$r['induk']] as [$muncul, $besar]) {
                    if ($muncul ? $selisih * $w < 0 && abs($selisih) <= $besar : $selisih * $v > 0 && abs($selisih) >= $besar && $besar >= abs($selisih) / 4) {
                        $r['tahan'][$i] = 'pindah';
                        $terserap[$r['induk']] = true;
                        $r['nilai'][$i] = null;
                    }
                }
            }
            unset($r);
            // Pos "lainnya" yang mungkin menampung akun itu saat belum, atau sudah tidak, disebut sendiri. Tidak bisa dibuktikan dari filenya, jadi angkanya tetap tampil dengan peringatan.
            foreach ($baris as &$r) {
                $jenis = $r['peran'] === 'DETAIL' && $r['nilai'][$i] && preg_match(self::POS_LAINNYA, $r['label']) ? $this->jenisPos($r['label']) : null;
                foreach ($jenis ? $asing[$jenis] ?? [] : [] as $a) {
                    // Pindahannya sudah terlihat di kelompoknya sendiri, atau di akun yang menyusut.
                    $sudahKetemu = isset($terserap[$a['induk'] ?? '']) || $a['sebab'] === 'kini' && $susut >= $a['nilai'] / 2;
                    if (!$sudahKetemu && $a['induk'] !== $r['induk'] && $a['nilai'] >= abs($r['mentah'][$i]) * 0.02) {
                        $r['waspada'][$i][] = ['akun' => $a['akun'], 'sebab' => $a['sebab']];
                    }
                }
            }
            unset($r);
        }
    }

    /**
     * Penjumlahan yang berlaku di laba rugi dan arus kas IDX: tiap baris jumlah dengan pembentuknya, termasuk antarbagian
     * (laba bersih dari laba sebelum pajak, laba komprehensif dari laba bersih, kas akhir dari kas awal).
     *
     * @return array<string, array{0: string, 1: array<string, int>}> baris jumlah dan pembentuknya beserta tandanya
     */
    private function persamaan(string $jenis, array $baris): array
    {
        $hasil = [];
        foreach ($this->kelompok($jenis, $baris) as $k => $isi) {
            $hasil[] = [$k, $isi];
        }
        $urut = array_keys($baris);
        $di = array_flip($urut);
        $antara = fn (?string $a, string $b) => array_map(fn ($r) => $r['kurang'] ? -1 : 1, array_filter(
            array_intersect_key($baris, array_flip(array_slice($urut, $a === null ? 0 : $di[$a] + 1, max(0, $di[$b] - ($a === null ? 0 : $di[$a] + 1))))),
            fn ($r) => $r['peran'] === 'DETAIL' && !SusunanBaris::jumlahSebagian($r['label'])));
        $jumlah = fn (string $pola) => array_values(array_filter($urut, fn ($k) => $baris[$k]['peran'] === 'TOTAL' && preg_match($pola, $k)));
        if ($jenis === 'income') {
            [$pajak, $laba, $lain, $semua] = ['jumlah_laba_rugi_sebelum_pajak_penghasilan', 'jumlah_laba_rugi', 'jumlah_pendapatan_komprehensif_lainnya_setelah_pajak', 'jumlah_laba_rugi_komprehensif'];
            if (isset($di[$pajak], $di[$laba])) {
                $hasil[] = [$laba, [$pajak => 1] + $antara($pajak, $laba)];
            }
            // Emiten memilih menyajikannya sebelum pajak (dengan satu baris pajak di bawahnya) atau langsung setelah pajak.
            $kotor = 'jumlah_pendapatan_komprehensif_lainnya_sebelum_pajak';
            foreach (['sebelum' => $kotor, 'setelah' => $lain] as $pajakOci => $k) {
                if (isset($di[$k]) && ($bagian = $jumlah("/^jumlah_pendapatan_komprehensif_lainnya_yang_(tidak_)?akan_direklasifikasi_ke_laba_rugi_{$pajakOci}_pajak$/"))) {
                    $hasil[] = [$k, array_fill_keys($bagian, 1)];
                }
            }
            if (isset($di[$kotor], $di[$lain])) {
                $hasil[] = [$lain, [$kotor => 1] + array_map(fn () => -1, $antara($kotor, $lain))];
            }
            if (isset($di[$laba], $di[$lain], $di[$semua])) {
                $hasil[] = [$semua, [$laba => 1, $lain => 1]];
            }
            foreach ([$laba => '/^laba_rugi_yang_dapat_diatribusikan_ke_/', $semua => '/^laba_rugi_komprehensif_yang_dapat_diatribusikan_ke_/'] as $k => $pola) {
                if (isset($di[$k]) && ($bagian = preg_grep($pola, $urut))) {
                    $hasil[] = [$k, array_fill_keys($bagian, 1)];
                }
            }
        } elseif ($naik = $jumlah('/^jumlah_kenaikan_penurunan_bersih_kas/')[0] ?? null) {
            $hasil[] = [$naik, array_fill_keys($jumlah('/^jumlah_arus_kas_.*aktivitas_(operasi|investasi|pendanaan)$/'), 1)];
            $akhir = array_values(preg_grep('/akhir_periode/', $urut))[0] ?? null;
            if ($akhir !== null) {
                $hasil[] = [$akhir, [$naik => 1] + $antara($naik, $akhir)];
            }
        }

        return $hasil;
    }

    /**
     * Akun yang kosong di laporan sebelumnya, tapi memang nol di sana: jumlah di laporan itu sudah habis dijelaskan baris yang terisi,
     * dan tidak ada akun lain yang mungkin menampung isinya. Rugi FVOCI PTRO kosong di 3M 2026 karena seluruh penghasilan komprehensif lainnya selisih kurs.
     * Jumlah yang pas saja tidak cukup: premi asuransi BBCA di 9M 2025 juga pas, karena masih tergabung di pos "lainnya".
     *
     * @return array<string, true>
     */
    private function terbuktiNol(array $baris, array $persamaan, array $kini, array $lalu, bool $labaRugi): array
    {
        $calon = array_filter($baris, fn ($r, $k) => $r['saat'] === null && ($kini['baris'][$k]['v'] ?? 0) != 0 && !isset($lalu['baris'][$k]), ARRAY_FILTER_USE_BOTH);
        if (!$calon || !$persamaan || isset($kini['ringkasan']) || isset($lalu['ringkasan'])) {
            return [];
        }
        $sisa = function (array $t, string $jumlah, array $isi, array $nol = []) {
            $v = $t['baris'][$jumlah]['v'] ?? (isset($nol[$jumlah]) ? 0.0 : null);
            if ($v === null) {
                return null;
            }
            $selisih = abs(array_sum(array_map(fn ($k, $tanda) => $tanda * ($t['baris'][$k]['v'] ?? 0), array_keys($isi), $isi)) - $v);

            return $selisih <= max(6 * $t['skala'], abs($v) * 1e-5) ? $selisih : null;
        };

        // Jumlah yang juga kosong bisa dibuktikan dari jumlah di atasnya, lalu dipakai membuktikan rinciannya.
        $nol = $dasar = [];
        do {
            $lama = count($dasar);
            foreach ($persamaan as $n => [$jumlah, $isi]) {
                if (!isset($dasar[$n]) && ($beda = $sisa($lalu, $jumlah, $isi, $nol)) !== null) {
                    $dasar[$n] = $beda;
                    foreach (array_diff_key($isi, $lalu['baris']) as $k => $_) {
                        $nol[$k][] = $n;
                    }
                }
            }
        } while (count($dasar) > $lama);

        $hasil = [];
        foreach (array_intersect_key($calon, $nol) as $k => $r) {
            $v = abs($kini['baris'][$k]['v']);
            $bukti = array_filter($nol[$k], fn ($n) => $dasar[$n] <= $v * 0.05 && $sisa($kini, ...$persamaan[$n]) !== null);
            if ($bukti && $this->mungkinTergabung($k, $baris, $labaRugi ? array_replace(...array_map(fn ($n) => $persamaan[$n][1], $bukti)) : $baris, $kini, $lalu, $labaRugi) <= $v * 0.05) {
                $hasil[$k] = true;
            }
        }

        return $hasil;
    }

    /** Sebesar apa isi akun lain di laporan sebelumnya yang mungkin memuat akun ini: akun yang hilang, yang menyusut, dan di laba rugi juga pos "lainnya". */
    private function mungkinTergabung(string $akun, array $baris, array $sekitar, array $kini, array $lalu, bool $labaRugi): float
    {
        $besar = 0.0;
        $jenis = $this->jenisPos($baris[$akun]['label']);
        foreach (array_intersect_key($baris, $sekitar) as $k => $r) {
            $v = $kini['baris'][$k]['v'] ?? null;
            $w = $lalu['baris'][$k]['v'] ?? null;
            if (!$w || $k === $akun || $r['saat'] !== null || $r['eps'] || $r['peran'] === 'HEADING') {
                continue;
            }
            $lainnya = $r['peran'] === 'DETAIL' && stripos(str_ireplace('komprehensif lainnya', '', $r['label']), 'lainnya') !== false;
            // Kolom pembanding di laporan yang sama mengisi akun ini, jadi waktu itu akunnya sudah berdiri sendiri.
            $lainnya = $lainnya && $labaRugi && !isset($lalu['dipakai'][$akun]) && !($jenis && ($j = $this->jenisPos($r['label'])) && $j !== $jenis);
            $susut = (SusunanBaris::hanyaBertambah($r['label']) || SusunanBaris::lainnyaBruto($r['label'])) && self::menyusut($v, $w);
            if ($v === null || $lainnya || $susut) {
                $besar = max($besar, abs($w));
            }
        }

        return $besar;
    }

    private static function menyusut(?float $v, ?float $w): bool
    {
        return $v !== null && $w && ($v * $w < 0 || abs($v) < abs($w));
    }

    private function jenisPos(string $label): ?string
    {
        return preg_match('/^(pendapatan|beban)\b/iu', $label, $m) && !preg_match('/komprehensif|pajak|bukan operasional/iu', $label) ? mb_strtolower($m[1]) : null;
    }

    /** Neraca dan saldo kas memakai kurs penutupan, laba rugi dan arus kas memakai kurs rata-rata selama periodenya. */
    private function kurs(array $t, array $p, ?string $saat): float
    {
        if ($saat === 'awal') {
            [$th, $q] = $p['kurangi'] !== null ? [$t['tahun'], $t['q'] - 1] : [$t['tahun'] - 1, 4];

            return $this->kursKuartal($th, $q)['closing'];
        }
        if ($saat === 'akhir') {
            return $this->kursKuartal($t['tahun'], $t['q'])['closing'];
        }
        $kuartal = $p['kurangi'] !== null ? [$t['q']] : range(1, $t['q']);

        return array_sum(array_map(fn ($q) => $this->kursKuartal($t['tahun'], $q)['avg'], $kuartal)) / count($kuartal);
    }

    private array $simpanKurs = [];

    private function kursKuartal(int $tahun, int $q): array
    {
        return $this->simpanKurs["$tahun-$q"] ??= CurrencyExchangeService::getQuarterRates($tahun, "Q{$q}");
    }

    private function keterangan(array $p, array $tabel, string $jenis, string $tujuan): array
    {
        $t = $tabel[$p['idx']];
        $bulan = self::BULAN[(int) substr((string) $t['akhir'], 5, 2)] ?? '';
        $k = [
            'kunci' => "{$t['tahun']}-{$t['q']}",
            'label' => match (true) {
                $p['jenis'] === 'kuartalan' => self::label($t['tahun'], $t['q']),
                $jenis === 'balance' => $bulan . ' ' . substr((string) $t['akhir'], 0, 4),
                default => ($t['q'] * 3) . 'M ' . $t['tahun'],
            },
            'akhir' => substr((string) $t['akhir'], 0, 10),
            'file' => $t['file'],
            'lembar' => $t['lembar'],
            'kolom' => $t['pembanding'] ? 'C' : 'B',
            'audit' => $t['audit'],
        ];
        if (self::ringkasan($p, $tabel)) {
            $k['ringkasan'] = true;
        }
        if ($p['kurangi'] !== null) {
            $l = $tabel[$p['kurangi']];
            $k['dari'] = [($t['q'] * 3) . 'M ' . $t['tahun'], ($l['q'] * 3) . 'M ' . $l['tahun']];
            $k['file_lalu'] = $l['file'];
        }
        if (isset($t['tambalan'])) {
            $k['tambalan'] = $t['tambalan'];
        }
        if ($t['tidak_pas']) {
            $k['tidak_pas'] = $t['tidak_pas'];
        }
        if ($t['mata_uang'] !== $tujuan) {
            $k['kurs'] = round($this->kurs($t, $p, $jenis === 'balance' ? 'akhir' : null), 2);
            $k['kurs_bawaan'] = $this->kursKuartal($t['tahun'], $t['q'])['source'] === 'default_fallback';
        }

        return $k;
    }

    /** Buang akun yang nol atau kosong di semua periode, lalu isi angka judul supaya tetap terbaca saat rinciannya ditutup. */
    private function tampak(array $baris, string $jenis, array $dariRingkasan = []): array
    {
        $pakai = [];
        foreach ($baris as $k => $r) {
            if ($r['tahan'] || array_filter($r['nilai'], fn ($v) => $v !== null && $v != 0)) {
                for ($n = $k; $n !== null && isset($baris[$n]) && !isset($pakai[$n]); $n = $baris[$n]['induk']) {
                    $pakai[$n] = true;
                }
            }
        }
        $baris = array_intersect_key($baris, $pakai);

        // Judul dengan satu isi yang namanya sama ("Persediaan lancar"), dan judul tengah laba per saham, tidak menambah keterangan.
        $isi = array_count_values(array_map(fn ($r) => $r['induk'] ?? '', $baris));
        foreach ($baris as $k => $r) {
            $n = $r['induk'];
            if ($n !== null && isset($baris[$n]) && $isi[$n] === 1 && ($baris[$n]['label'] === $r['label'] || $r['eps'] && $baris[$n]['induk'] !== null)) {
                $baris[$k]['induk'] = $baris[$n]['induk'];
                unset($baris[$n]);
            }
        }
        $anak = [];
        foreach ($baris as $k => &$r) {
            $r['induk'] = isset($baris[$r['induk']]) ? $r['induk'] : null;
            $anak[$r['induk'] ?? ''][] = $k;
            $r['lvl'] = $r['induk'] === null ? 0 : $baris[$r['induk']]['lvl'] + 1;
        }
        unset($r);
        foreach (array_reverse(array_keys($baris)) as $k) {
            if (!isset($anak[$k])) {
                continue;
            }
            $total = array_values(array_filter($anak[$k], fn ($a) => $baris[$a]['peran'] === 'TOTAL'));
            if ($total) {
                $baris[$k] = ['nilai' => $baris[end($total)]['nilai'], 'tahan' => $baris[end($total)]['tahan'], 'mentah' => $baris[end($total)]['mentah']] + $baris[$k];
                $baris[$k]['dihitung'] = 'jumlah';
            } elseif (!array_filter($anak[$k], fn ($a) => $baris[$a]['eps'])) {
                foreach ($baris[$k]['nilai'] as $i => $_) {
                    if (in_array($i, $dariRingkasan, true)) {
                        continue; // rinciannya tidak lengkap, jadi jumlahnya bukan jumlah kelompok ini
                    }
                    // Pindahan di dalam kelompok saling menutup, jadi jumlahnya tetap benar selama kelompok itu ada di kedua laporan.
                    $isi = array_filter(array_map(fn ($a) => ($v = $baris[$a]['mentah'][$i]) === null ? null : ($baris[$a]['kurang'] ? -$v : $v), $anak[$k]), fn ($v) => $v !== null);
                    $baris[$k]['nilai'][$i] = $baris[$k]['mentah'][$i] = $isi ? array_sum($isi) : null;
                    $sebab = array_map(fn ($a) => $baris[$a]['mentah'][$i] == 0 ? null : ($baris[$a]['tahan'][$i] ?? 'ada'), $anak[$k]);
                    $sebab = array_values(array_unique(array_filter($sebab)));
                    if (count($sebab) === 1 && in_array($sebab[0], ['lalu', 'kini'], true)) {
                        $baris[$k]['tahan'][$i] = $sebab[0];
                        $baris[$k]['nilai'][$i] = null;
                    }
                    // Kelompok yang isinya hanya akun yang menyusut ikut menyusut, jadi jumlahnya juga bukan angka satu kuartal.
                    $kum = [null, null];
                    foreach ($anak[$k] as $a) {
                        foreach ([0, 1] as $n) {
                            $x = $baris[$a]['kum'][$i][$n] ?? null;
                            $kum[$n] = $x === null ? $kum[$n] : ($kum[$n] ?? 0) + ($baris[$a]['kurang'] ? -$x : $x);
                        }
                        foreach (str_contains(mb_strtolower($baris[$k]['label']), 'lainnya') ? $baris[$a]['waspada'][$i] ?? [] : [] as $x) {
                            if (!in_array($x, $baris[$k]['waspada'][$i] ?? [], true)) {
                                $baris[$k]['waspada'][$i][] = $x;
                            }
                        }
                    }
                    $baris[$k]['kum'][$i] = $kum;
                    if (in_array('susut', $sebab, true) && !in_array('ada', $sebab, true) && self::menyusut(...$kum)) {
                        $baris[$k]['tahan'][$i] = 'susut';
                        $baris[$k]['nilai'][$i] = null;
                        unset($baris[$k]['waspada'][$i]);
                    }
                }
                $baris[$k]['dihitung'] = 'rincian';
            }
        }

        return $baris;
    }

    /** Seri grafik dan pembagi untuk tampilan persen. */
    private function grafik(string $jenis, array $baris, int $n): array
    {
        $ambil = function (string ...$kunci) use ($baris) {
            foreach ($kunci as $k) {
                if (isset($baris[$k])) {
                    return $baris[$k]['nilai'];
                }
            }

            return null;
        };
        if ($jenis === 'balance') {
            return ['aset' => $ambil('jumlah_aset'), 'liabilitas' => $ambil('jumlah_liabilitas'), 'ekuitas' => $ambil('jumlah_ekuitas'), 'dasar' => 'jumlah aset'];
        }
        if ($jenis === 'cashflow') {
            $cari = fn (string $kata) => $ambil(...array_filter(array_keys($baris), fn ($k) => str_starts_with($k, 'jumlah_arus_kas') && str_contains($k, "aktivitas_{$kata}")));

            return ['operasi' => $cari('operasi'), 'investasi' => $cari('investasi'), 'pendanaan' => $cari('pendanaan')];
        }

        // Pendapatan: penjualan untuk emiten umum; untuk bank, asuransi, dan pembiayaan dijumlahkan dari pos pendapatan sebelum beban pertama.
        $pendapatan = $ambil('penjualan_dan_pendapatan_usaha', 'jumlah_pendapatan');
        $dasar = 'pendapatan usaha';
        if (!$pendapatan) {
            $pos = [];
            foreach ($baris as $k => $r) {
                if ($r['peran'] === 'DETAIL') {
                    if ($r['kurang'] || !preg_match('/^(pendapatan|penerimaan)/iu', $r['label'])) {
                        break;
                    }
                    $pos[] = $k;
                }
            }
            $dasar = $pos && count($pos) < 3 ? mb_strtolower(implode(' dan ', array_map(fn ($k) => $baris[$k]['label'], $pos))) : 'jumlah pos pendapatan';
            for ($i = 0; $i < $n; $i++) {
                $isi = array_filter(array_map(fn ($k) => $baris[$k]['nilai'][$i], $pos), fn ($v) => $v !== null);
                $pendapatan[$i] = $isi && !array_filter($pos, fn ($k) => isset($baris[$k]['tahan'][$i])) ? array_sum($isi) : null;
            }
        }

        return ['pendapatan' => $pendapatan, 'laba' => $ambil('jumlah_laba_rugi'), 'laba_induk' => $ambil('laba_rugi_yang_dapat_diatribusikan_ke_entitas_induk'), 'dasar' => $dasar];
    }

    /** Periode yang asetnya tidak sama dengan liabilitas, dana syirkah temporer atau tabarru, dan ekuitas. */
    private function tidakSeimbang(array $baris, array $kolom): array
    {
        $kanan = array_values(array_filter(array_keys($baris), fn ($k) => preg_match('/^jumlah_(liabilitas|ekuitas|dana_syirkah_temporer|dana_tabarru)$/', $k)));
        $hasil = [];
        foreach ($kolom as $i => $_) {
            $aset = $baris['jumlah_aset']['nilai'][$i] ?? null;
            $lain = array_sum(array_map(fn ($k) => $baris[$k]['nilai'][$i] ?? 0, $kanan));
            if ($aset && abs($aset - $lain) > abs($aset) * 1e-4) {
                $hasil[] = ['i' => $i, 'selisih' => $aset - $lain];
            }
        }

        return $hasil;
    }

    public static function label(int $tahun, int $q): string
    {
        return $q . 'Q' . sprintf('%02d', $tahun % 100);
    }
}
