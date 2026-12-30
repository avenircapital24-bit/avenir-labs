<?php

namespace App\Services\MyAvenir;

use App\Models\Article;
use App\Models\News;
use App\Models\Research;
use App\Services\AvenirTerminalFlowService;
use App\Services\EmitenProfileService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Alat agent yang melihat banyak emiten sekaligus: screening, ringkasan pasar, sektor, broker, perbandingan, dan kinerja harga, ditambah berita, kalender, dan profil.
 * Cuma membaca, dan angkanya sudah ditulis dengan satuan dan tanggal. Daftar emitennya juga jadi kartu yang bisa diketuk di bawah jawaban.
 */
class AlatPasar
{
    /** Kartu dari alat terakhir yang menghasilkan daftar. baris: [kode, nama, harga, ubah, keterangan] */
    public ?array $kartu = null;

    public function __construct(private Screening $screening, private PasarHarian $pasar, private RentangBursa $bursa, private DataAvenir $data, private EmitenProfileService $profil) {}

    /** @return array{0: array, 1: ?array} hasil untuk model, dan asalnya */
    public function jalankan(string $nama, array $x, ?string $kode): array
    {
        $o = match ($nama) {
            'screening' => $this->screening($x), 'pasar' => $this->ringkasPasar($x['periode'] ?? ''), 'sektor' => $this->sektor($x), 'broker' => $this->broker($x, $kode), 'bandingkan' => $this->bandingkan($x['kode_emiten'] ?? ''),
            'kinerja_harga' => $this->kinerja($kode, $x['periode'] ?? ''), 'rasio' => $this->rasio($kode), 'berita' => $this->berita($kode), 'kalender' => $this->kalender(), 'profil' => $this->profilEmiten($kode),
        };
        $asal = isset($o['tidak_ada']) ? null : ['screening' => 'Harga harian Avenir', 'pasar' => 'Harga harian Avenir', 'sektor' => 'Harga harian Avenir', 'broker' => 'Broker summary Avenir', 'bandingkan' => 'Harga dan laporan Avenir', 'kinerja_harga' => 'Harga harian Avenir', 'rasio' => 'Harga dan laporan Avenir'][$nama] ?? null;

        return [$o, $asal === null ? null : [$asal, $o['tanggal'] ?? null]];
    }

    /**
     * Permintaan seluruh pasar yang bisa dijawab tanpa AI: "saham menarik Senin kemarin", "top gainer", "sektor apa yang naik".
     *
     * @return ?array{string, array} jawaban dan lampirannya, null kalau bukan permintaan seperti itu
     */
    public function dariKalimat(string $isi): ?array
    {
        $t = str_replace('pangsa pasar', '', mb_strtolower($isi));
        $ada = fn (string $pola) => preg_match("/\\b(?:$pola)\\b/u", $t) === 1;
        $saring = $ada('screening|screener|screen|skrin\p{L}*|sekrin\p{L}*|saring\p{L}*|salah tener');
        if (! $saring && ! $ada('saham|emiten|top|gainers?|losers?|sektor|market|bursa|pasar|paling')) {
            return null;
        }
        $gaya = collect(['naik' => 'gainers?|(?:paling|terbesar|yang) naik|naik (?:paling|terbesar|tertinggi)|kenaikan terbesar', 'turun' => 'losers?|(?:paling|yang) (?:turun|jatuh|anjlok)|turun (?:paling|terbesar|terdalam)|penurunan terbesar', 'asing_jual' => 'asing (?:lagi |banyak |paling banyak )?(?:jual|keluar|buang|lepas)|net sell asing|(?:di)?jual asing', 'asing_beli' => 'asing',
            'broker_beli' => 'bandar|big money|smart money|broker', 'breakout' => 'break ?out', 'oversold' => 'oversold|jenuh jual|rsi rendah', 'overbought' => 'overbought|jenuh beli|rsi tinggi', 'volume' => 'volume', 'rasio_rendah' => 'murah|undervalued?|(?:per|pe|pbv) (?:rendah|kecil|murah)|valuasi',
            'tumbuh' => 'growth|laba\p{L}* (?:\p{L}+ )?(?:tumbuh|naik|bertumbuh)|pertumbuhan laba', 'roe_tinggi' => 'roe', 'teraktif' => 'teraktif|(?:paling|ter)ramai|paling (?:ramai|aktif|likuid)', 'tren_naik' => 'uptrend|tren naik', 'terbesar' => 'kapitalisasi|big ?caps?'])->search(fn ($p) => $ada($p)) ?: null;
        $kriteria = Screening::dariKalimat($t);
        if ($kriteria !== '' && in_array($gaya, ['roe_tinggi', 'rasio_rendah', 'oversold', 'overbought', 'tumbuh', 'volume'], true)) {
            $gaya = null; // angkanya dari pengguna, jadi ambang bawaannya tidak ikut
        }
        $waktu = ($this->bursa->baca($t)['terbaca'] ?? false) ? $t : '';
        $this->kartu = null;
        if (! $saring && ! $gaya && $kriteria === '' && $ada('market|bursa|pasar') && $ada('gimana|bagaimana|kondisi|keadaan|hari ini|kemarin|rangkum\p{L}*|ringkas\p{L}*|tadi')) {
            $h = $this->ringkasPasar($waktu);
            $isi = isset($h['tidak_ada']) ? $h['tidak_ada'] : "Pasar {$h['tanggal']}: ".(isset($h['ihsg']) ? "IHSG {$h['ihsg']}, " : '')."{$h['naik']} naik dan {$h['turun']} turun, transaksi sehari {$h['nilai_transaksi_sehari']}".(isset($h['asing_seluruh_pasar']) ? ", asing {$h['asing_seluruh_pasar']}" : '').'.';
        } elseif (! $saring && $kriteria === '' && $ada('sektor') && ! PasarHarian::sektor($t)) {
            $h = $this->sektor(['periode' => $waktu]);
            $isi = isset($h['tidak_ada']) ? $h['tidak_ada'] : "Sektor {$h['tanggal']}, dari yang paling naik:\n".implode("\n", array_map(fn ($k, $x) => "- $k ".($x['perubahan'] ?? 'tidak ada datanya'), array_keys($h['sektor']), $h['sektor']));
        } elseif ($saring || $gaya || $kriteria !== '' || $ada('(?:saham|emiten)(?: apa)?(?: (?:yang|yg|lagi|paling))* (?:menarik|bagus|potensial|oke|rekomendasi|aja|saja)|rekomendasi saham|saham apa')) {
            $h = $this->screening(array_filter(['periode' => $waktu, 'gaya' => $gaya, 'saringan' => $kriteria, 'urut' => $gaya ? null : trim(explode(';', preg_replace('/[<>=]/', ';', $kriteria))[0]), 'sektor' => PasarHarian::sektor($t), 'indeks' => preg_match('/\b(?:lq ?45|idx ?30|syariah)\b/', $t, $m) ? $m[0] : null]));
            $isi = $h['tidak_ada'] ?? (isset($h['jumlah_lolos']) ? ($ada('rekomendasi\p{L}*|beli') ? 'Aku tidak memberi ajakan beli atau jual. ' : '')."Ini emiten yang lolos kriteria, {$h['tanggal']}, bukan rekomendasi. Kriterianya ada di kartu, dan bisa diganti, misalnya \"top gainer kemarin\" atau \"saham oversold sektor bank\"."
                : "Tidak ada emiten yang lolos di {$h['tanggal']}. Kriterianya: {$h['kriteria']}. Coba hari lain atau kriteria lain.");
        } else {
            return null;
        }

        return [$isi, array_filter(['jenis' => 'daftar', 'daftar' => $this->kartu])];
    }

    public function screening(array $x): array
    {
        $h = $this->screening->cari($x);
        if ($h['kosong']) {
            return ['tidak_ada' => $h['kosong']];
        }
        $kolom = array_values(array_diff($h['kolom'], ['ubah', 'harga']));
        $sebut = ['nilai' => 'transaksi', 'volume' => 'volume', 'asing' => 'asing', 'broker' => '3 broker terbesar', 'laba_yoy' => 'laba', 'pendapatan_yoy' => 'pendapatan', 'kapitalisasi' => 'kapitalisasi'];
        $satu = fn (string $k, mixed $v) => $v === null ? null : ($sebut[$k] ?? Screening::nama($k)).' '.$v;
        $ket = fn (array $e) => implode(', ', array_filter(array_map(fn ($k) => $satu($k, Screening::tulis($k, $e[$k] ?? null)), array_slice($kolom, 0, 4))));
        $isi = array_map($ket, $h['isi']);
        $this->kartu = $h['isi'] ? ['judul' => $h['jumlah'].' emiten lolos kriteria', 'per' => $h['periode'], 'ket' => $h['kriteria'].'. Diurutkan menurut '.$h['urutan'].'.', 'catatan' => $h['catatan'], 'baris' => $this->baris($h['isi'], $isi)] : null;

        return array_filter(['tanggal' => $h['periode'], 'jumlah_lolos' => $h['jumlah'], 'kriteria' => $h['kriteria'], 'diurutkan' => $h['urutan'], 'catatan' => $h['catatan'], 'kartu_tampil' => $h['isi'] ? 'ya' : null,
            'emiten' => array_map(fn ($k, $e) => ['kode' => $k, 'nama' => $e['nama'], 'harga' => 'Rp'.DataContoh::angka($e['harga'], 0), 'ubah' => self::persen($e['ubah']), 'rincian' => $isi[$k]], array_keys($h['isi']), $h['isi']),
            'tidak_ada_yang_lolos' => $h['isi'] ? null : 'Tidak ada emiten yang memenuhi semua kriterianya. Tawarkan satu kriteria yang dilonggarkan.']);
    }

    private function ringkasPasar(string $periode): array
    {
        if (! $r = $this->bursa->baca($periode)) {
            return ['tidak_ada' => 'Harga hariannya belum ada di data Avenir.'];
        }
        $e = $this->pasar->tabel($r['dari'], $r['sampai'])['emiten'];
        $ubah = array_filter(array_column($e, 'ubah'), fn ($x) => $x !== null);
        $cair = array_filter($e, fn ($x) => $x['nilai20'] >= 1e9);
        $atas = function (string $k, bool $turun, callable $tulis) use ($cair) {
            $x = array_filter($cair, fn ($e) => $e[$k] !== null && ($turun ? $e[$k] > 0 : $e[$k] < 0));
            uasort($x, fn ($a, $b) => $turun ? $b[$k] <=> $a[$k] : $a[$k] <=> $b[$k]);

            return array_map(fn ($kode, $e) => "$kode ".$tulis($e[$k]), array_keys(array_slice($x, 0, 5)), array_slice($x, 0, 5));
        };
        $asing = array_filter(array_column($e, 'asing'), fn ($x) => $x !== null);
        $naik = array_filter($cair, fn ($x) => $x['ubah'] > 0);
        uasort($naik, fn ($a, $b) => $b['ubah'] <=> $a['ubah']);
        $this->kartu ??= $naik ? ['judul' => 'Kenaikan terbesar', 'per' => $r['nama'], 'ket' => 'Rata-rata transaksi 20 sesi minimal Rp1 B.', 'catatan' => $r['catatan'], 'baris' => $this->baris($n = array_slice($naik, 0, 5), array_map(fn ($x) => 'transaksi '.AgenAvenir::rupiah($x['nilai']), $n))] : null;

        return array_filter(['tanggal' => $r['nama'], 'catatan' => $r['catatan'], 'ihsg' => $this->indeks('IHSG', $r), 'lq45' => $this->indeks('LQ45', $r), 'naik' => count(array_filter($ubah, fn ($x) => $x > 0)).' emiten', 'turun' => count(array_filter($ubah, fn ($x) => $x < 0)).' emiten', 'tetap' => count(array_filter($ubah, fn ($x) => $x == 0)).' emiten',
            'nilai_transaksi_sehari' => AgenAvenir::rupiah(array_sum(array_column($e, 'nilai'))), 'asing_seluruh_pasar' => $asing ? AgenAvenir::bersih(array_sum($asing)) : null,
            'naik_terbesar' => $atas('ubah', true, self::persen(...)), 'turun_terbesar' => $atas('ubah', false, self::persen(...)), 'asing_beli_terbesar' => $atas('asing', true, AgenAvenir::bersih(...)), 'asing_jual_terbesar' => $atas('asing', false, AgenAvenir::bersih(...)), 'paling_ramai' => $atas('nilai', true, AgenAvenir::rupiah(...))]);
    }

    /** Penutupan indeks dan perubahannya dari penutupan sebelum rentangnya */
    private function indeks(string $nama, array $r): ?string
    {
        $q = fn () => DB::table('market_snapshots')->where('symbol_or_metric', $nama)->where('value', '>', 0)->orderByDesc('date');
        $kini = $q()->where('date', '<=', $r['sampai'])->first(['date', 'value']);
        if (! $kini || ($t = substr((string) $kini->date, 0, 10)) < date('Y-m-d', strtotime($r['sampai'].' -14 days'))) {
            return null;
        }
        $lalu = $q()->where('date', '<', min($t, $r['dari']))->first(['value']);

        return DataContoh::angka((float) $kini->value, 2).($lalu ? ' ('.self::persen(($kini->value / $lalu->value - 1) * 100).')' : '').($t === $r['sampai'] ? '' : ', per '.DataAvenir::tanggal($t));
    }

    private function sektor(array $x): array
    {
        if (! $r = $this->bursa->baca($x['periode'] ?? '')) {
            return ['tidak_ada' => 'Harga hariannya belum ada di data Avenir.'];
        }
        $e = $this->pasar->tabel($r['dari'], $r['sampai'])['emiten'];
        if (($s = trim($x['sektor'] ?? '')) !== '') {
            if (! $nama = PasarHarian::sektor($s)) {
                return ['tidak_ada' => "Sektor \"$s\" tidak dikenal.", 'pilihan' => PasarHarian::daftarSektor()];
            }

            return $this->screening(['periode' => $x['periode'] ?? '', 'sektor' => $nama, 'gaya' => 'terbesar', 'jumlah' => '10']) + ['sektor' => $nama] + array_diff_key($this->ukurSektor(array_filter($e, fn ($x) => $x['sektor'] === $nama)), ['urut' => 1]);
        }
        $o = [];
        foreach (collect($e)->filter(fn ($x) => $x['sektor'] !== null)->groupBy('sektor', true) as $nama => $isi) {
            $o[$nama] = $this->ukurSektor($isi->all());
        }
        uasort($o, fn ($a, $b) => $b['urut'] <=> $a['urut']);

        return $o ? array_filter(['tanggal' => $r['nama'], 'catatan' => $r['catatan'], 'cara' => 'perubahan rata-rata, dibobot kapitalisasi pasar', 'sektor' => array_map(fn ($x) => array_diff_key($x, ['urut' => 1]), $o)]) : ['tidak_ada' => 'Sektor emitennya belum ada di data Avenir.'];
    }

    private function ukurSektor(array $e): array
    {
        $e = array_filter($e, fn ($x) => $x['ubah'] !== null);
        $k = array_sum($bobot = array_map(fn ($x) => (float) $x['kapitalisasi'] / (1 + $x['ubah'] / 100), $e));
        $rata = $k > 0 ? array_sum(array_map(fn ($x, $b) => $x['ubah'] * $b, $e, $bobot)) / $k : null;
        $asing = array_filter(array_column($e, 'asing'), fn ($x) => $x !== null);
        uasort($e, fn ($a, $b) => $b['kapitalisasi'] <=> $a['kapitalisasi']);

        return ['urut' => $rata ?? -1e9] + array_filter(['perubahan' => $rata === null ? null : self::persen($rata), 'naik' => count(array_filter($e, fn ($x) => $x['ubah'] > 0)).' emiten', 'turun' => count(array_filter($e, fn ($x) => $x['ubah'] < 0)).' emiten', 'asing' => $asing ? AgenAvenir::bersih(array_sum($asing)) : null, 'terbesar' => implode(', ', array_map(fn ($k, $x) => "$k ".self::persen($x['ubah']), array_keys(array_slice($e, 0, 3)), array_slice($e, 0, 3)))]);
    }

    private function broker(array $x, ?string $kode): array
    {
        if (! $r = $this->bursa->baca($x['periode'] ?? '')) {
            return ['tidak_ada' => 'Harga hariannya belum ada di data Avenir.'];
        }
        $b = $this->pasar->broker($r['dari'], $r['sampai']);
        if (! $b['per']) {
            return ['tidak_ada' => 'Broker summary-nya belum ada di data Avenir.'];
        }
        $dasar = array_filter(['tanggal' => $b['per'], 'catatan' => $r['catatan'], 'cakupan' => 'pasar reguler']);
        $tulis = fn (array $isi) => array_map(fn ($k, $v) => PasarHarian::namaBroker((string) $k).': '.AgenAvenir::bersih($v), array_keys($isi), $isi);
        if ($kode) {
            $e = $b['emiten'][$kode] ?? null;

            return $e ? $dasar + ['kode' => $kode, 'pembeli_bersih_terbesar' => $tulis($e['beli']), 'penjual_bersih_terbesar' => $tulis($e['jual']), '3_pembeli_terbesar_dikurangi_3_penjual_terbesar' => AgenAvenir::bersih($e['net'])] : ['tidak_ada' => "Tidak ada transaksi broker $kode di {$b['per']}."];
        }
        if (($s = trim($x['broker'] ?? '')) !== '') {
            $satu = $this->kodeBroker($s);
            if (! $satu || ! isset($b['broker'][$satu])) {
                return ['tidak_ada' => "Broker \"$s\" tidak ada di broker summary {$b['per']}."];
            }
            [$dari, $sampai] = $b['rentang'];
            $isi = $this->pasar->satuBroker($satu, $dari, $sampai);
            $beli = array_slice(array_filter($isi, fn ($v) => $v > 0), 0, 8, true);
            $jual = array_slice(array_reverse(array_filter($isi, fn ($v) => $v < 0), true), 0, 8, true);
            $e = $this->pasar->tabel($r['dari'], $r['sampai'])['emiten'];
            $ada = array_intersect_key($beli, $e);
            $this->kartu = $ada ? ['judul' => 'Beli bersih terbesar '.PasarHarian::namaBroker($satu), 'per' => $b['per'], 'ket' => 'Pasar reguler.', 'catatan' => $r['catatan'], 'baris' => $this->baris(array_replace($ada, array_intersect_key($e, $ada)), array_map(AgenAvenir::bersih(...), $ada))] : null;

            return $dasar + ['broker' => PasarHarian::namaBroker($satu), 'kartu_tampil' => $ada ? 'ya' : 'tidak', 'beli_bersih_terbesar' => array_map(fn ($k, $v) => "$k ".AgenAvenir::bersih($v), array_keys($beli), $beli), 'jual_bersih_terbesar' => array_map(fn ($k, $v) => "$k ".AgenAvenir::bersih($v), array_keys($jual), $jual)];
        }
        $net = array_map(fn ($v) => $v['beli'] - $v['jual'], $b['broker']);
        arsort($net);
        $ramai = array_map(fn ($v) => $v['beli'] + $v['jual'], $b['broker']);
        arsort($ramai);

        return $dasar + ['pembeli_bersih_terbesar' => $tulis(array_slice(array_filter($net, fn ($v) => $v > 0), 0, 5, true)), 'penjual_bersih_terbesar' => $tulis(array_slice(array_reverse(array_filter($net, fn ($v) => $v < 0), true), 0, 5, true)),
            'paling_ramai' => array_map(fn ($k, $v) => PasarHarian::namaBroker((string) $k).': '.AgenAvenir::rupiah($v), array_keys(array_slice($ramai, 0, 5, true)), array_slice($ramai, 0, 5, true))];
    }

    /** Kode dua huruf, atau bagian nama brokernya: "mandiri", "UBS" */
    private function kodeBroker(string $s): ?string
    {
        $daftar = AvenirTerminalFlowService::BROKER_REG;
        if (preg_match('/^(?:broker\s+)?([A-Z]{2})$/i', $s, $m) && isset($daftar[strtoupper($m[1])])) {
            return strtoupper($m[1]);
        }
        $s = trim(preg_replace('/\b(?:broker|sekuritas|securities)\b/iu', '', $s));

        return mb_strlen($s) < 3 ? null : (array_key_first(array_filter($daftar, fn ($x) => mb_stripos($x['name'], $s) !== false)) ?? null);
    }

    private function bandingkan(string $isi): array
    {
        preg_match_all('/\b[A-Za-z]{4}\b/', $isi, $m);
        $minta = array_slice(array_values(array_unique(array_map('strtoupper', $m[0]))), 0, 6);
        $kode = array_values(array_intersect($minta, $this->data->yangAda($minta)));
        $sesi = $this->bursa->baca('');
        if (! $kode || ! $sesi) {
            return ['tidak_ada' => 'Kode emitennya tidak ada di daftar Avenir. Cari kodenya dulu dengan cari_emiten.'];
        }
        [$bulan, $tahun] = [$this->bursa->baca('1 bulan'), $this->bursa->baca('ytd')];
        $laporan = $this->pasar->laporan($kode);
        $teknikal = $this->pasar->teknikal($kode, $sesi['sampai']);
        $o = $kartu = [];
        foreach ($kode as $k) {
            if (! $e = $this->pasar->satu($k, $sesi['dari'], $sesi['sampai'])) {
                $o[$k] = ['tidak_ada' => 'Tidak ditransaksikan di sesi terakhir.'];

                continue;
            }
            $r = PasarHarian::rasio($e['kapitalisasi'], $laporan[$k] ?? null);
            $o[$k] = array_filter(['nama' => $this->data->nama($k), 'harga' => 'Rp'.DataContoh::angka($e['harga'], 0), 'sehari' => self::persen($e['ubah']), 'sebulan' => self::persen($this->pasar->satu($k, $bulan['dari'], $bulan['sampai'])['ubah'] ?? null), 'sejak_awal_tahun' => self::persen($this->pasar->satu($k, $tahun['dari'], $tahun['sampai'])['ubah'] ?? null),
                'kapitalisasi' => Screening::tulis('kapitalisasi', $e['kapitalisasi']), 'transaksi' => Screening::tulis('nilai', $e['nilai']), 'asing' => $e['asing'] === null ? null : AgenAvenir::bersih($e['asing']), 'RSI' => Screening::tulis('rsi', $teknikal[$k]['rsi'] ?? null)] + self::tulisRasio($r), fn ($v) => $v !== null);
            $kartu[$k] = $e + ['nama' => $this->data->nama($k)];
        }
        $this->kartu = $kartu ? ['judul' => 'Perbandingan '.implode(', ', array_keys($kartu)), 'per' => $sesi['nama'], 'ket' => null, 'catatan' => null, 'baris' => $this->baris($kartu, array_map(fn ($k) => implode(', ', array_filter(array_map(fn ($n) => isset($o[$k][$n]) ? "$n {$o[$k][$n]}" : null, ['PER', 'PBV', 'ROE', 'RSI']))), array_combine(array_keys($kartu), array_keys($kartu))))] : null;

        return array_filter(['tanggal' => $sesi['nama'], 'emiten' => $o, 'cara' => self::CARA_RASIO, 'tidak_ditemukan' => array_values(array_diff($minta, $kode)) ?: null]);
    }

    private const CARA_RASIO = 'PER dari laba induk empat kuartal terakhir, PBV dan ROE dari ekuitas terakhir';

    private static function tulisRasio(array $r): array
    {
        return array_filter(['PER' => Screening::tulis('per', $r['per']), 'PBV' => Screening::tulis('pbv', $r['pbv']), 'ROE' => Screening::tulis('roe', $r['roe']), 'laba_yoy' => self::persen($r['laba_yoy'], 1), 'pendapatan_yoy' => self::persen($r['pendapatan_yoy'], 1), 'laporan' => $r['periode']]);
    }

    private function rasio(string $kode): array
    {
        $sesi = $this->bursa->baca('');
        $e = $sesi ? $this->pasar->satu($kode, $this->bursa->baca('30 sesi')['dari'], $sesi['sampai']) : null;
        $r = PasarHarian::rasio($e['kapitalisasi'] ?? null, $this->pasar->laporan([$kode])[$kode] ?? null);
        if (! self::tulisRasio($r)) {
            return ['tidak_ada' => "Rasio $kode belum bisa dihitung, karena harga, jumlah saham, atau empat kuartal laporannya belum lengkap."];
        }
        // Pembandingnya emiten sesektor yang ramai ditransaksikan
        $semua = $this->pasar->tabel($sesi['dari'], $sesi['sampai'])['emiten'];
        $s = $semua[$kode]['sektor'] ?? null;
        $teman = $s ? array_filter($semua, fn ($x) => $x['sektor'] === $s && $x['nilai20'] >= 1e9) : [];
        $l = $this->pasar->laporan(array_keys($teman));
        $rasio = array_map(fn ($x, $k) => PasarHarian::rasio($x['kapitalisasi'], $l[$k] ?? null), $teman, array_keys($teman));
        $tengah = function (string $k) use ($rasio) {
            $v = array_values(array_filter(array_column($rasio, $k), fn ($x) => $x !== null));
            sort($v);

            return count($v) < 5 ? null : ($v[intdiv(count($v) - 1, 2)] + $v[intdiv(count($v), 2)]) / 2;
        };

        return array_filter(['kode' => $kode, 'tanggal' => 'harga '.DataAvenir::tanggal($e['tanggal'])] + self::tulisRasio($r) + ['kapitalisasi' => Screening::tulis('kapitalisasi', $e['kapitalisasi']), 'sektor' => $s,
            'nilai_tengah_sektor' => array_filter(['PER' => Screening::tulis('per', $tengah('per')), 'PBV' => Screening::tulis('pbv', $tengah('pbv')), 'ROE' => Screening::tulis('roe', $tengah('roe'))]) ?: null, 'cara' => self::CARA_RASIO, 'catatan' => $r['per'] === null ? 'PER tidak ada karena labanya minus atau belum lengkap empat kuartal.' : null]);
    }

    private function kinerja(string $kode, string $periode): array
    {
        $r = $this->bursa->baca($periode);
        $e = $r ? $this->pasar->satu($kode, $r['dari'], $r['sampai']) : null;
        if (! $e) {
            return ['tidak_ada' => $r ? "$kode tidak ditransaksikan di {$r['nama']}." : 'Harga hariannya belum ada di data Avenir.'];
        }

        return array_filter(['kode' => $kode, 'tanggal' => $r['nama'], 'catatan' => trim($r['catatan'].($e['tanggal'] === $r['sampai'] ? '' : ' Terakhir ditransaksikan '.DataAvenir::tanggal($e['tanggal']).'.')) ?: null, 'harga_penutupan' => 'Rp'.DataContoh::angka($e['harga'], 0),
            'perubahan' => self::persen($e['ubah']) ?? 'tidak bisa dihitung, ada lompatan harga yang belum jelas sebabnya', 'tertinggi' => 'Rp'.DataContoh::angka($e['tertinggi'], 0), 'terendah' => 'Rp'.DataContoh::angka($e['terendah'], 0),
            'transaksi_sehari' => AgenAvenir::rupiah($e['nilai']), 'volume_dibanding_20_sesi_sebelumnya' => Screening::tulis('volume', $e['volume_x']), 'asing' => $e['asing'] === null ? null : AgenAvenir::bersih($e['asing'])]);
    }

    /** Judul berita yang sudah tayang. Isinya dibuka di halamannya sendiri. */
    private function berita(?string $kode): array
    {
        $q = News::query()->where('status', 'published')->where('published_at', '<=', now())->orderByDesc('published_at')->limit(8)->select(['id', 'title', 'slug', 'source', 'published_at']);
        if ($kode) {
            $q->where(fn ($w) => $w->whereIn('id', DB::table('news_ticker')->join('tickers', 'tickers.id', '=', 'news_ticker.ticker_id')->whereIn('tickers.symbol', [$kode, "$kode.JK"])->select('news_ticker.news_id'))->orWhere('title', 'like', "%$kode%"));
        }
        $waktu = fn ($t) => $t ? Carbon::parse($t)->locale('id')->translatedFormat(Carbon::parse($t)->isStartOfDay() ? 'j M Y' : 'j M Y, H.i') : null;
        $berita = $q->get()->map(fn ($b) => ['judul' => $b->title, 'waktu' => $waktu($b->published_at), 'sumber' => $b->source, 'alamat' => "/news/{$b->slug}"])->all();
        $tulisan = $kode ? [] : [
            ...Research::query()->tayang()->orderByDesc('first_published_at')->limit(3)->get(['id', 'title', 'slug', 'first_published_at'])->map(fn ($b) => ['jenis' => 'Riset Avenir', 'judul' => $b->title, 'waktu' => $waktu($b->first_published_at), 'alamat' => "/katalog/{$b->slug}"]),
            ...Article::query()->where('status', 'published')->orderByDesc('published_at')->limit(3)->get(['id', 'title', 'slug', 'published_at'])->map(fn ($b) => ['jenis' => 'Artikel Avenir', 'judul' => $b->title, 'waktu' => $waktu($b->published_at), 'alamat' => "/artikel/{$b->slug}"]),
        ];
        if (! $berita && ! $tulisan) {
            return ['tidak_ada' => $kode ? "Belum ada berita $kode yang tayang di Avenir. Coba juga alat riset." : 'Belum ada berita yang tayang.'];
        }
        $this->kartu = ['judul' => $kode ? "Berita $kode" : 'Tulisan terbaru', 'per' => null, 'ket' => null, 'catatan' => null, 'tautan' => array_map(fn ($b) => [$b['judul'], implode(', ', array_filter([$b['jenis'] ?? $b['sumber'] ?? null, $b['waktu']])), $b['alamat']], [...$tulisan, ...$berita])];
        $tanpa = fn (array $x) => array_map(fn ($b) => array_filter(array_diff_key($b, ['alamat' => 1])), $x);

        return array_filter(['kode' => $kode, 'berita' => $tanpa($berita), 'tulisan_avenir' => $tanpa($tulisan), 'kartu_tampil' => 'ya', 'catatan' => 'Cuma judulnya yang dibaca di sini.']);
    }

    private function kalender(): array
    {
        $x = DB::table('macro_calendar')->whereBetween('event_date', [now()->subDays(3)->toDateString(), now()->addDays(21)->toDateString()])->orderBy('event_date')->orderBy('time_wib')->limit(20)->get();

        return $x->isEmpty() ? ['tidak_ada' => 'Jadwal rilis makro tiga minggu ke depan belum diisi. Jadwal RUPS dan dividen emiten belum ada di data Avenir.'] : ['jadwal_makro' => $x->map(fn ($j) => array_filter(['tanggal' => DataAvenir::tanggal((string) $j->event_date), 'jam' => $j->time_wib, 'acara' => $j->event_name, 'periode' => $j->period_label, 'wilayah' => $j->region,
            'hasil' => $j->actual, 'perkiraan' => $j->forecast, 'sebelumnya' => $j->previous]))->all(), 'catatan' => 'Jadwal RUPS dan dividen emiten belum ada di data Avenir.'];
    }

    private function profilEmiten(string $kode): array
    {
        $p = rescue(fn () => $this->profil->detail($kode), null, false);
        $t = DB::table('tickers')->where('symbol', $kode)->first(['papan_pencatatan', 'tanggal_listing', 'industri', 'business_summary', 'description']);
        $m = DB::table('master_stocks')->where('code', $kode)->first(['sector', 'sub_industry']);
        $usaha = trim(strip_tags((string) (($p['summary'] ?? null) ?: ($t->business_summary ?? null) ?: ($t->description ?? null))));
        $orang = fn (string $b) => array_map(fn ($o) => trim("{$o['name']}, {$o['position']}", ', '), array_slice($p['people'][$b] ?? [], 0, 6)) ?: null;
        $o = array_filter(['usaha' => $usaha === '' ? null : mb_substr($usaha, 0, 900), 'sektor' => PasarHarian::sektor($m->sector ?? null) ?? ($m->sector ?? null), 'industri' => ($m->sub_industry ?? null) ?: ($t->industri ?? null), 'papan' => $t->papan_pencatatan ?? null, 'tercatat_sejak' => ($t->tanggal_listing ?? null) ? DataAvenir::tanggal((string) $t->tanggal_listing) : null] + ($p ? array_filter(array_combine(array_keys($p['people']), array_map($orang, array_keys($p['people'])))) : []));

        return $o ? ['kode' => $kode, 'nama' => $this->data->nama($kode)] + $o + array_filter(['per' => ($p['as_of'] ?? null) ? DataAvenir::tanggal($p['as_of']) : null]) : ['tidak_ada' => "Profil $kode belum ada di data Avenir."];
    }

    /** @return list<array{string, string, ?string, ?float, ?string}> */
    private function baris(array $e, array $ket): array
    {
        return array_map(fn ($k, $x) => [(string) $k, $x['nama'], 'Rp'.DataContoh::angka($x['harga'], 0), $x['ubah'], $ket[$k] ?: null], array_keys($e), $e);
    }

    private static function persen(?float $x, int $d = 2): ?string
    {
        return $x === null ? null : ($x > 0 ? '+' : '').DataContoh::angka($x, $d).'%';
    }
}
