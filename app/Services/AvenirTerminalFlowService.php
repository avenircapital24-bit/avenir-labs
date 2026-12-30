<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use App\Services\Harga\KisaranHarga;
use Illuminate\Support\Facades\Cache;

class AvenirTerminalFlowService
{
    /**
     * Registri broker Terminal: nama, asal (foreign, domestic, bumn), dan golongan.
     */
    public const BROKER_REG = [
        "AD" => ["name" => "Sukadana Prima Sekuritas", "origin" => "domestic", "cohort" => "institutional"],
        "AF" => ["name" => "Harita Kencana Sekuritas", "origin" => "domestic", "cohort" => "mixed"],
        "AG" => ["name" => "Kiwoom Sekuritas Indonesia", "origin" => "foreign", "cohort" => "institutional"],
        "AH" => ["name" => "Shinhan Sekuritas Indonesia", "origin" => "foreign", "cohort" => "institutional"],
        "AI" => ["name" => "Kay Hian Sekuritas", "origin" => "foreign", "cohort" => "institutional"],
        "AK" => ["name" => "UBS Sekuritas Indonesia", "origin" => "foreign", "cohort" => "institutional"],
        "AO" => ["name" => "Erdikha Elit Sekuritas", "origin" => "domestic", "cohort" => "mixed"],
        "AP" => ["name" => "Pacific Sekuritas Indonesia", "origin" => "domestic", "cohort" => "unknown"],
        "AR" => ["name" => "Binaartha Sekuritas", "origin" => "domestic", "cohort" => "institutional"],
        "AT" => ["name" => "Phintraco Sekuritas", "origin" => "domestic", "cohort" => "mixed"],
        "AZ" => ["name" => "Sucor Sekuritas", "origin" => "domestic", "cohort" => "mixed"],
        "BB" => ["name" => "Verdhana Sekuritas Indonesia", "origin" => "foreign", "cohort" => "institutional"],
        "BF" => ["name" => "Inti Fikasa Sekuritas", "origin" => "domestic", "cohort" => "mixed"],
        "BK" => ["name" => "J.P. Morgan Sekuritas Indonesia", "origin" => "foreign", "cohort" => "institutional"],
        "BQ" => ["name" => "Korea Investment and Sekuritas Indonesia", "origin" => "foreign", "cohort" => "institutional"],
        "BR" => ["name" => "Trust Sekuritas", "origin" => "domestic", "cohort" => "mixed"],
        "BS" => ["name" => "Equity Sekuritas Indonesia", "origin" => "domestic", "cohort" => "mixed"],
        "CC" => ["name" => "Mandiri Sekuritas", "origin" => "bumn", "cohort" => "mixed"],
        "CD" => ["name" => "Mega Capital Sekuritas", "origin" => "domestic", "cohort" => "mixed"],
        "CP" => ["name" => "KB Valbury Sekuritas", "origin" => "foreign", "cohort" => "institutional"],
        "DD" => ["name" => "Makindo Sekuritas", "origin" => "domestic", "cohort" => "retail"],
        "DH" => ["name" => "Sinarmas Sekuritas", "origin" => "domestic", "cohort" => "mixed"],
        "DP" => ["name" => "DBS Vickers Sekuritas Indonesia", "origin" => "foreign", "cohort" => "institutional"],
        "DR" => ["name" => "RHB Sekuritas Indonesia", "origin" => "foreign", "cohort" => "institutional"],
        "DU" => ["name" => "KAF Sekuritas Indonesia", "origin" => "domestic", "cohort" => "institutional"],
        "DX" => ["name" => "Bahana Sekuritas", "origin" => "bumn", "cohort" => "mixed"],
        "EL" => ["name" => "Evergreen Sekuritas Indonesia", "origin" => "domestic", "cohort" => "mixed"],
        "EP" => ["name" => "MNC Sekuritas", "origin" => "domestic", "cohort" => "mixed"],
        "ES" => ["name" => "Ekokapital Sekuritas", "origin" => "domestic", "cohort" => "mixed"],
        "FO" => ["name" => "Forte Global Sekuritas", "origin" => "domestic", "cohort" => "unknown"],
        "FS" => ["name" => "Yuanta Sekuritas Indonesia", "origin" => "foreign", "cohort" => "institutional"],
        "FZ" => ["name" => "Waterfront Sekuritas Indonesia", "origin" => "domestic", "cohort" => "institutional"],
        "GA" => ["name" => "BNC Sekuritas Indonesia", "origin" => "domestic", "cohort" => "institutional"],
        "GI" => ["name" => "Webull Sekuritas Indonesia", "origin" => "foreign", "cohort" => "institutional"],
        "GR" => ["name" => "PANIN SEKURITAS Tbk.", "origin" => "domestic", "cohort" => "mixed"],
        "HD" => ["name" => "KGI Sekuritas Indonesia", "origin" => "foreign", "cohort" => "institutional"],
        "HP" => ["name" => "Henan Putihrai Sekuritas", "origin" => "domestic", "cohort" => "mixed"],
        "IC" => ["name" => "Integrity Capital Sekuritas", "origin" => "domestic", "cohort" => "institutional"],
        "ID" => ["name" => "Anugerah Sekuritas Indonesia", "origin" => "domestic", "cohort" => "mixed"],
        "IF" => ["name" => "Samuel Sekuritas Indonesia", "origin" => "domestic", "cohort" => "mixed"],
        "IH" => ["name" => "Indo Harvest Sekuritas", "origin" => "domestic", "cohort" => "mixed"],
        "II" => ["name" => "Danatama Makmur Sekuritas", "origin" => "domestic", "cohort" => "institutional"],
        "IN" => ["name" => "Investindo Nusantara Sekurita", "origin" => "domestic", "cohort" => "institutional"],
        "IT" => ["name" => "Inti Teladan Sekuritas", "origin" => "domestic", "cohort" => "mixed"],
        "IU" => ["name" => "Indo Capital Sekuritas", "origin" => "domestic", "cohort" => "institutional"],
        "KI" => ["name" => "Ciptadana Sekuritas Asia", "origin" => "domestic", "cohort" => "mixed"],
        "KK" => ["name" => "Phillip Sekuritas Indonesia", "origin" => "foreign", "cohort" => "institutional"],
        "KZ" => ["name" => "CLSA Sekuritas Indonesia", "origin" => "foreign", "cohort" => "institutional"],
        "LG" => ["name" => "Trimegah Sekuritas Indonesia Tbk.", "origin" => "domestic", "cohort" => "mixed"],
        "LS" => ["name" => "Reliance Sekuritas Indonesia Tbk.", "origin" => "domestic", "cohort" => "mixed"],
        "MG" => ["name" => "Semesta Indovest Sekuritas", "origin" => "domestic", "cohort" => "institutional"],
        "MI" => ["name" => "Victoria Sekuritas Indonesia", "origin" => "domestic", "cohort" => "mixed"],
        "MU" => ["name" => "Minna Padi Investama Sekuritas", "origin" => "domestic", "cohort" => "institutional"],
        "NI" => ["name" => "BNI Sekuritas", "origin" => "bumn", "cohort" => "mixed"],
        "OD" => ["name" => "BRI Danareksa Sekuritas", "origin" => "bumn", "cohort" => "mixed"],
        "OK" => ["name" => "NET Sekuritas", "origin" => "domestic", "cohort" => "institutional"],
        "PC" => ["name" => "FAC Sekuritas Indonesia", "origin" => "domestic", "cohort" => "mixed"],
        "PD" => ["name" => "Indo Premier Sekuritas", "origin" => "domestic", "cohort" => "mixed"],
        "PF" => ["name" => "Danasakti Sekuritas Indonesia", "origin" => "domestic", "cohort" => "mixed"],
        "PG" => ["name" => "Panca Global Sekuritas", "origin" => "domestic", "cohort" => "mixed"],
        "PI" => ["name" => "Magenta Kapital Sekuritas Indonesia", "origin" => "domestic", "cohort" => "mixed"],
        "PO" => ["name" => "Pilarmas Investindo Sekuritas", "origin" => "domestic", "cohort" => "mixed"],
        "PP" => ["name" => "Aldiracita Sekuritas Indonesia", "origin" => "domestic", "cohort" => "retail"],
        "QA" => ["name" => "Tuntun Sekuritas Indonesia", "origin" => "domestic", "cohort" => "retail"],
        "RB" => ["name" => "Ina Sekuritas Indonesia", "origin" => "domestic", "cohort" => "institutional"],
        "RF" => ["name" => "Buana Capital Sekuritas", "origin" => "domestic", "cohort" => "institutional"],
        "RG" => ["name" => "Profindo Sekuritas Indonesia", "origin" => "domestic", "cohort" => "institutional"],
        "RO" => ["name" => "Pluang Maju Sekuritas", "origin" => "domestic", "cohort" => "mixed"],
        "RS" => ["name" => "Yulie Sekuritas Indonesia Tbk.", "origin" => "domestic", "cohort" => "mixed"],
        "RX" => ["name" => "Macquarie Sekuritas Indonesia", "origin" => "foreign", "cohort" => "institutional"],
        "SA" => ["name" => "Elit Sukses Sekuritas", "origin" => "domestic", "cohort" => "mixed"],
        "SF" => ["name" => "Surya Fajar Sekuritas", "origin" => "domestic", "cohort" => "mixed"],
        "SH" => ["name" => "Artha Sekuritas Indonesia", "origin" => "domestic", "cohort" => "mixed"],
        "SQ" => ["name" => "BCA Sekuritas", "origin" => "domestic", "cohort" => "mixed"],
        "SS" => ["name" => "Supra Sekuritas Indonesia", "origin" => "domestic", "cohort" => "institutional"],
        "TF" => ["name" => "Laba Sekuritas Indonesia", "origin" => "domestic", "cohort" => "institutional"],
        "TP" => ["name" => "OCBC Sekuritas Indonesia", "origin" => "foreign", "cohort" => "institutional"],
        "TS" => ["name" => "Dwidana Sakti Sekuritas", "origin" => "domestic", "cohort" => "mixed"],
        "XA" => ["name" => "NH Korindo Sekuritas Indonesia", "origin" => "foreign", "cohort" => "institutional"],
        "XC" => ["name" => "Ajaib Sekuritas Asia", "origin" => "domestic", "cohort" => "retail"],
        "XL" => ["name" => "Stockbit Sekuritas Digital", "origin" => "domestic", "cohort" => "retail"],
        "YB" => ["name" => "Yakin Bertumbuh Sekuritas", "origin" => "domestic", "cohort" => "mixed"],
        "YJ" => ["name" => "Lotus Andalan Sekuritas", "origin" => "domestic", "cohort" => "institutional"],
        "YO" => ["name" => "Amantara Sekuritas Indonesia", "origin" => "domestic", "cohort" => "mixed"],
        "YP" => ["name" => "Mirae Asset Sekuritas Indonesia", "origin" => "foreign", "cohort" => "institutional"],
        "YU" => ["name" => "CGS International Sekuritas Indonesia", "origin" => "foreign", "cohort" => "institutional"],
        "ZP" => ["name" => "Maybank Sekuritas Indonesia", "origin" => "foreign", "cohort" => "institutional"],
        "ZR" => ["name" => "Bumiputera Sekuritas", "origin" => "domestic", "cohort" => "mixed"],
    ];

    /** Broker summary yang dikirim ke layar dimulai dari tanggal ini. Kelompok big money tetap dihitung dari seluruh riwayat. */
    public const AWAL_BROKER = '2023-01-01';

    /** Baris harga yang dikirim ke layar, cukup untuk seluruh riwayat sejak 2020. */
    public const SESI_HARGA = 2000;

    /* Parameter Smart Money. Dasarnya PRD v4.3 bab 4 dan 12; syarat blok, jendela bobot LPM, dan pola besar
       memakai pembaruan v4.4 (commit 4b8fffb0, 5 Oktober 2026). Jendela dalam hari kalender. */
    private const A_NILAI = 1.5, A_PORSI = 0.01, A_JENDELA = 90;

    private const B_NILAI = 3.0, B_PORSI = 0.05, B_BLOK_LOT = 2.0, B_BLOK_VOLUME = 0.10, B_INGAT = 28;

    private const BOBOT_MAKS = 3.0, BOBOT_JENDELA = 27, POLA = 2.0, SERENTAK = 0.04;

    /**
     * Data menu Flow satu emiten: broker summary, kelompok big money harian untuk Smart Money,
     * dan harga beserta arus asing resmi dari bursa.
     *
     * Kunci cache memuat ujung datanya, jadi broker summary atau harga yang baru masuk
     * langsung terbaca tanpa menunggu cache habis.
     */
    public function getFlowData(string $symbol): array
    {
        $code = self::kode($symbol);
        $kunci = sprintf('avenir_flow_v9_%s_%s', $code, md5(json_encode($this->ujungData($code))));

        $d = Cache::remember($kunci, 86400, fn () => $this->susun($code));
        // Cache situs menolak objek, jadi di sana registri tetap array. Di sini dijadikan objek supaya yang kosong terkirim {} dan bukan [].
        $d['registri'] = (object) $d['registri'];

        return $d;
    }

    /** Dipanggil setelah broker summary satu emiten ditulis ulang. */
    public function segarkan(string $symbol): void
    {
        Cache::forever('avenir_flow_versi_'.self::kode($symbol), (string) now()->getPreciseTimestamp(3));
    }

    public static function kode(string $symbol): string
    {
        return strtoupper(trim(str_ireplace('.JK', '', $symbol)));
    }

    protected function varian(string $code): array
    {
        return [$code, "{$code}.JK"];
    }

    protected function ujungData(string $code): array
    {
        $broker = DB::table('broker_summaries')->whereIn('kode', $this->varian($code))
            ->selectRaw('COUNT(*) as n, MAX(date) as akhir')->first();
        // Jumlahnya ikut dibaca supaya koreksi harga lama juga langsung terlihat, bukan cuma baris baru.
        $harga = DB::table('stock_prices')->whereIn('kode', $this->varian($code))
            ->selectRaw('COUNT(*) as n, MAX(date) as akhir, SUM(open) as o, SUM(high) as h, SUM(low) as l, SUM(close) as c, SUM(volume) as v, SUM(value) as r, SUM(foreign_buy) as fb, SUM(foreign_sell) as fs')->first();

        return [(int) ($broker->n ?? 0), $broker->akhir ?? null, array_values((array) $harga),
            Cache::get("avenir_flow_versi_{$code}")];
    }

    protected function susun(string $code): array
    {
        /* Pasar nego dikirim terpisah karena punya pilihannya sendiri; pasar tunai hanya ikut di "Semua pasar".
           Kelompok big money membaca semua pasar yang tersimpan. */
        $baris = DB::table('broker_summaries')
            ->whereIn('kode', $this->varian($code))
            ->orderBy('date')->orderBy('broker_code')
            ->select(['date', 'market', 'broker_code', 'buy_value', 'sell_value', 'buy_lot', 'sell_lot', 'buy_freq', 'sell_freq'])
            ->cursor();

        $hari = $nego = $lain = $semua = $ada = [];
        foreach ($baris as $r) {
            $broker = strtoupper(trim((string) $r->broker_code));
            if ($broker === '') {
                continue;
            }
            $tanggal = substr((string) $r->date, 0, 10);
            $pasar = strtoupper(trim((string) $r->market)) ?: 'RG';
            $angka = [(float) $r->buy_value, (float) $r->sell_value, (float) $r->buy_lot, (float) $r->sell_lot, (int) $r->buy_freq, (int) $r->sell_freq];
            // kode dengan dan tanpa akhiran .JK bisa sama-sama ada; satu broker tetap satu baris per hari dan pasar
            if ($pasar === 'ALL' || isset($ada[$tanggal][$pasar][$broker])) {
                continue;
            }
            $ada[$tanggal][$pasar][$broker] = true;
            if ($pasar === 'RG') {
                $hari[$tanggal][$broker] = $angka;
            } elseif ($pasar === 'NG') {
                $nego[$tanggal][$broker] = $angka;
            } else {
                $lain[$tanggal]["{$broker} {$pasar}"] = $angka;
            }
            $semua[$tanggal][$pasar === 'RG' ? $broker : "{$broker} {$pasar}"] = $angka;
        }

        // hari yang isinya hanya pasar nego atau tunai tetap satu sesi, seperti di Live
        $hari += array_fill_keys(array_keys($semua), []);
        ksort($hari);
        $harga = $this->harga($code, array_map(fn ($isi) => [array_sum(array_column($isi, 2)) * 100, array_sum(array_column($isi, 0))], $hari));
        if ($hari === []) {
            return ['status' => 'empty', 'symbol' => $code, 'broker' => null, 'nego' => [], 'lain' => [], 'grup' => [], 'registri' => [], 'harga' => $harga];
        }

        $dikirim = array_filter($hari, fn ($d) => $d >= self::AWAL_BROKER, ARRAY_FILTER_USE_KEY) ?: array_slice($hari, -1, null, true);
        $nego = array_intersect_key($nego, $dikirim);
        $lain = array_intersect_key($lain, $dikirim);
        $kode = array_keys(array_merge(...array_values($dikirim)));
        foreach ([...array_values($nego), ...array_values($lain)] as $isi) {
            foreach (array_keys($isi) as $k) {
                $kode[] = strtok($k, ' ');
            }
        }
        $kode = array_values(array_unique(array_map('strval', $kode)));
        sort($kode, SORT_STRING);
        $nomor = array_flip($kode);
        // lot pecahan (transaksi di bawah 100 lembar) dikirim apa adanya
        $kemas = function (array $per) use ($nomor) {
            $sesi = [];
            foreach ($per as $tanggal => $isi) {
                $datar = [];
                foreach ($isi as $k => $a) {
                    array_push($datar, $nomor[strtok((string) $k, ' ')], self::bulat($a[0]), self::bulat($a[1]), self::bulat($a[2]), self::bulat($a[3]), $a[4], $a[5]);
                }
                $sesi[] = [$tanggal, $datar];
            }

            return $sesi;
        };

        $registri = [];
        foreach ($kode as $k) {
            if (isset(self::BROKER_REG[$k])) {
                $registri[$k] = array_values(self::BROKER_REG[$k]);
            }
        }

        return [
            'status' => 'success',
            'symbol' => $code,
            'broker' => ['kode' => $kode, 'hari' => $kemas($dikirim)],
            'nego' => $kemas($nego),
            'lain' => $kemas($lain),
            'grup' => self::kelompok($semua),
            'registri' => $registri,
            'harga' => $harga,
        ];
    }

    /**
     * Kelompok big money per sesi, seluruh riwayat.
     *
     * Lapis A: 90 hari kalender sebelumnya rata-rata nilai per transaksinya >= 1,5x pasar dan porsinya >= 1% nilai.
     * Lapis B: hari itu nilai per transaksinya >= 3x pasar dan >= 5% nilai, atau lot per transaksinya >= 2x pasar dan
     * lotnya >= 10% volume; diingat 28 hari.
     * Kunci broker 'YU' berarti pasar reguler, 'YU NG' atau 'YU TN' pasar lain: tiap baris dinilai sendiri, jadi blok
     * nego tetap terbaca sebagai transaksi besar. as dan ri (net institusi asing dan ritel) hanya dari pasar reguler.
     * w adalah net seluruh broker yang ditimbang log2(nilai per transaksi / pasar) dari 28 hari terakhir, dibatasi 0 sampai 3.
     *
     * @param  array<string, array<string, array{0: float, 1: float, 2: float, 3: float, 4: int, 5: int}>>  $hari
     * @return list<array<string, mixed>>
     */
    public static function kelompok(array $hari): array
    {
        $asing = $ritel = [];
        foreach (self::BROKER_REG as $k => $r) {
            if ($r['origin'] === 'foreign' && $r['cohort'] === 'institutional') {
                $asing[$k] = true;
            } elseif ($r['cohort'] === 'retail') {
                $ritel[$k] = true;
            }
        }

        // Jendela digeser: sesi yang keluar dikurangkan, bukan dijumlah ulang tiap hari.
        $jendela = $dekat = $bobot = [];
        $Gb = $Fb = 0.0;
        $geserBobot = function (array $isi, int $arah) use (&$bobot, &$Gb, &$Fb) {
            foreach ($isi as $k => $a) {
                $k = self::broker($k);
                $bobot[$k] ??= [0.0, 0];
                $bobot[$k][0] += $arah * ($a[0] + $a[1]);
                $bobot[$k][1] += $arah * ($a[4] + $a[5]);
                $Gb += $arah * ($a[0] + $a[1]);
                $Fb += $arah * ($a[4] + $a[5]);
            }
        };
        $riwayat = []; // broker => [nilai, transaksi, nilai beli, transaksi beli, nilai jual, transaksi jual]
        $G = $F = 0.0;
        $geser = function (array $isi, int $arah) use (&$riwayat, &$G, &$F) {
            foreach ($isi as $k => $a) {
                $k = self::broker($k);
                $riwayat[$k] ??= [0.0, 0, 0.0, 0, 0.0, 0];
                foreach ([$a[0] + $a[1], $a[4] + $a[5], $a[0], $a[4], $a[1], $a[5]] as $i => $v) {
                    $riwayat[$k][$i] += $arah * $v;
                }
                $G += $arah * ($a[0] + $a[1]);
                $F += $arah * ($a[4] + $a[5]);
            }
        };

        $blokTerakhir = [];
        $hasil = [];
        foreach ($hari as $tanggal => $isi) {
            $t = intdiv(strtotime("{$tanggal} UTC"), 86400);
            while ($jendela && $jendela[0][0] < $t - self::A_JENDELA) {
                $geser(array_shift($jendela)[1], -1);
            }
            $dekat[] = [$t, $isi];
            $geserBobot($isi, 1);
            while ($dekat[0][0] < $t - self::BOBOT_JENDELA) {
                $geserBobot(array_shift($dekat)[1], -1);
            }

            $nilai = array_sum(array_map(fn ($a) => $a[0] + $a[1], $isi));
            $transaksi = array_sum(array_map(fn ($a) => $a[4] + $a[5], $isi));
            $volume = array_sum(array_column($isi, 2));
            $beli = array_sum(array_column($isi, 4));
            $wajar = $beli > 0 ? $volume / $beli : 0.0;
            $pasar = $F > 0 ? $G / $F : 0.0;
            $pasarHari = $transaksi > 0 ? $nilai / $transaksi : 0.0;
            $blok = fn ($a) => [max(0.0, $a[2] - $a[4] * $wajar), max(0.0, $a[3] - $a[5] * $wajar)];

            foreach ($isi as $k => $a) {
                $k = self::broker($k);
                $f = $a[4] + $a[5];
                if (isset($ritel[$k]) || $f <= 0) {
                    continue;
                }
                $g = $a[0] + $a[1];
                $lot = $a[2] + $a[3];
                if (($g / $f >= self::B_NILAI * $pasarHari && $g >= self::B_PORSI * $nilai)
                    || ($wajar > 0 && $lot / $f >= self::B_BLOK_LOT * $wajar && $lot >= self::B_BLOK_VOLUME * $volume)) {
                    $blokTerakhir[$k] = $t;
                }
            }

            $r = ['d' => $tanggal, 'n' => 0.0, 'na' => 0.0, 'nb' => 0, 'np' => 0, 'gk' => 0.0, 'w' => 0.0, 'as' => 0.0, 'ri' => 0.0, 'pb' => 0.0, 'pj' => 0.0, 'pt' => 0.0, 'nm' => 0];
            $kode = $pola = $lapis = [];
            $blokBeli = $blokJual = 0.0;
            foreach ($isi as $baris => $a) {
                $k = self::broker($baris);
                [$bv, $sv, $bl, $sl, $bf, $sf] = $a;
                $net = $bv - $sv;
                $g = $bv + $sv;
                $f = $bf + $sf;
                $h = $riwayat[$k] ?? null;
                if ($bobot[$k][0] > 0 && $bobot[$k][1] > 0) {
                    $r['w'] += min(self::BOBOT_MAKS, max(0.0, log($bobot[$k][0] / $bobot[$k][1] / ($Gb / $Fb), 2))) * $net;
                }
                $r['as'] += $k === (string) $baris && isset($asing[$k]) ? $net : 0;
                $r['ri'] += $k === (string) $baris && isset($ritel[$k]) ? $net : 0;
                $r['pt'] += max(0.0, $net);

                $lapisA = $pasar > 0 && $h && $h[1] > 0 && $h[0] / $h[1] >= self::A_NILAI * $pasar && $h[0] >= self::A_PORSI * $G;
                $anggota = $lapisA || (isset($blokTerakhir[$k]) && $t - $blokTerakhir[$k] <= self::B_INGAT);

                // Pola besar: nilai per transaksi hari itu >= 2x kebiasaan broker itu sendiri (tanpa riwayat: 3x pasar).
                $besar = fn ($v, $n, $i) => $n > 0 && $v / $n >= ($h && $h[$i + 1] > 0 ? self::POLA * $h[$i] / $h[$i + 1] : self::B_NILAI * $pasarHari);
                if ($net > 0 && $anggota && $besar($bv, $bf, 2)) {
                    $r['pb'] += $net;
                    $r['nm'] += $net >= self::SERENTAK * $nilai ? 1 : 0;
                    $pola[$k] = ($pola[$k] ?? 0) + $net;
                } elseif ($net < 0 && $besar($sv, $sf, 4)) {
                    $r['pj'] -= $net;
                }
                if (! $anggota) {
                    continue;
                }
                $r['n'] += $net;
                $r['na'] += $bl - $sl;
                $r['gk'] += $g;
                $r['nb']++;
                $r['np'] += $net > 0 ? 1 : 0;
                [$x, $y] = $blok($a);
                $blokBeli += $x;
                $blokJual += $y;
                // satu broker di dua pasar tetap satu label, dengan arah jumlahnya
                $kode[$k] = ($kode[$k] ?? 0) + $net;
                $lapis[$k] = $lapisA ? '' : '*';
            }
            uasort($kode, fn ($x, $y) => abs($y) <=> abs($x));
            arsort($pola);
            $r['pl'] = (int) round(min($blokBeli, $blokJual));
            $r['kd'] = array_map(fn ($k, $v) => $k.$lapis[$k].($v >= 0 ? '+' : '-'), array_keys($kode), $kode);
            $r['pk'] = array_map(fn ($k, $v) => [(string) $k, (int) round($v)], array_keys(array_slice($pola, 0, 3, true)), array_slice($pola, 0, 3));
            foreach (['n', 'na', 'gk', 'w', 'as', 'ri', 'pb', 'pj', 'pt'] as $x) {
                $r[$x] = self::bulat($r[$x]);
            }
            $hasil[] = $r;

            $jendela[] = [$t, $isi];
            $geser($isi, 1);
        }

        return $hasil;
    }

    /** Kode broker dari kunci baris 'YU' atau 'YU NG'. */
    private static function broker(int|string $baris): string
    {
        return strtok((string) $baris, ' ');
    }

    /**
     * Hari tanpa volume dengan harga yang sama (libur atau suspensi) tidak ikut, tanggal terakhirnya tetap dicatat.
     * Baris hari Sabtu, Minggu, atau libur yang isinya salinan hari bursa sebelumnya juga dibuang supaya tidak
     * dihitung dua kali. Hari yang ada broker summary-nya selalu ikut; kalau volume atau nilainya belum tercatat,
     * dipakai jumlah dari broker.
     *
     * @param  array<string, array{0: float, 1: float}>  $broker  tanggal => [lembar, nilai] pasar reguler
     */
    protected function harga(string $code, array $broker = []): array
    {
        $baris = DB::table('stock_prices')
            ->whereIn('kode', $this->varian($code))
            ->where('close', '>', 0)
            ->orderByDesc('date')->orderBy('kode')->limit(self::SESI_HARGA * 2)
            ->get(['date', 'open', 'high', 'low', 'close', 'volume', 'value', 'foreign_buy', 'foreign_sell'])
            ->unique(fn ($r) => substr((string) $r->date, 0, 10))
            ->filter(fn ($r) => (int) date('N', strtotime(substr((string) $r->date, 0, 10))) <= 5)
            ->reverse()->values();
        $baris = $baris
            ->filter(function ($r, $i) use ($baris, $broker) {
                $s = $i ? $baris[$i - 1] : null;

                return isset($broker[substr((string) $r->date, 0, 10)])
                    || ($s === null ? $r->volume > 0 : $r->close != $s->close || ($r->volume > 0 && [$r->volume, $r->value] != [$s->volume, $s->value]));
            })
            ->take(-self::SESI_HARGA)->values();

        $h = ['d' => [], 'o' => [], 'h' => [], 'l' => [], 'c' => [], 'vol' => [], 'val' => [], 'fb' => [], 'fs' => [], 'tanpa' => []];
        $hariBuatan = KisaranHarga::hariBuatan();
        foreach ($baris as $r) {
            $h['d'][] = substr((string) $r->date, 0, 10);
            // Tertinggi atau terendah yang tidak masuk akal dianggap tidak ada: kisarannya jadi penutupan saja dan tanggalnya
            // dicatat di `tanpa`. Pembukaan yang kosong dikirim 0, tertinggi dan terendahnya tetap dipakai.
            $x = KisaranHarga::baris($r, $hariBuatan);
            $kisaran = ! $x['tanpa_kisaran'] && $r->high >= $r->close && $r->low <= $r->close;
            $h['o'][] = $kisaran && ! $x['tanpa_buka'] && $r->open <= $r->high && $r->open >= $r->low ? $x['open'] : 0.0;
            $h['h'][] = $kisaran ? (float) $r->high : (float) $r->close;
            $h['l'][] = $kisaran ? (float) $r->low : (float) $r->close;
            if (! $kisaran) {
                $h['tanpa'][] = substr((string) $r->date, 0, 10);
            }
            $h['c'][] = (float) $r->close;
            $volume = $r->volume > 0 ? $r->volume : $broker[substr((string) $r->date, 0, 10)][0] ?? 0;
            $h['vol'][] = (float) $volume;
            $h['val'][] = (float) ($r->value > 0 ? $r->value : ($r->volume > 0 ? $r->volume * $r->close : $broker[substr((string) $r->date, 0, 10)][1] ?? 0));
            $h['fb'][] = $r->foreign_buy === null ? null : (float) $r->foreign_buy;
            $h['fs'][] = $r->foreign_sell === null ? null : (float) $r->foreign_sell;
        }
        $h['akhir'] = substr((string) DB::table('stock_prices')->whereIn('kode', $this->varian($code))->max('date'), 0, 10) ?: null;

        return $h;
    }

    /** Dua angka di belakang koma sudah cukup; angka utuh dikirim tanpa koma supaya datanya ringkas. */
    private static function bulat(float $v): int|float
    {
        $r = round($v, 2);

        return $r == (int) $r ? (int) $r : $r;
    }
}
