<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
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

    /** Sesi broker yang dikirim ke layar. Tekanan indeks tetap dihitung dari seluruh riwayat. */
    public const SESI_BROKER = 260;

    /** Baris harga yang dikirim ke layar. */
    public const SESI_HARGA = 340;

    /**
     * Data menu Flow satu emiten: broker summary pasar reguler, tekanan harian untuk
     * Smart Money Index, dan harga beserta arus asing resmi dari bursa.
     *
     * Kunci cache memuat ujung datanya, jadi broker summary atau harga yang baru masuk
     * langsung terbaca tanpa menunggu cache habis.
     */
    public function getFlowData(string $symbol): array
    {
        $code = self::kode($symbol);
        $kunci = sprintf('avenir_flow_v5_%s_%s', $code, md5(json_encode($this->ujungData($code))));

        return Cache::remember($kunci, 86400, fn () => $this->susun($code));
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
            ->selectRaw('COUNT(*) as n, MAX(date) as akhir, SUM(close) as c, SUM(volume) as v, SUM(value) as r, SUM(foreign_buy) as fb, SUM(foreign_sell) as fs')->first();

        return [(int) ($broker->n ?? 0), $broker->akhir ?? null, array_values((array) $harga),
            Cache::get("avenir_flow_versi_{$code}")];
    }

    protected function susun(string $code): array
    {
        $harga = $this->harga($code);

        /* Hanya pasar reguler. Transaksi nego dan tunai disepakati di luar antrean, dan yang tersimpan
           cuma beberapa hari, jadi mencampurnya membuat hari-hari itu tidak sebanding dengan hari lain. */
        $baris = DB::table('broker_summaries')
            ->whereIn('kode', $this->varian($code))
            ->where(fn ($q) => $q->where('market', 'RG')->orWhereNull('market')->orWhere('market', ''))
            ->orderBy('date')->orderBy('broker_code')
            ->select(['date', 'broker_code', 'buy_value', 'sell_value', 'buy_lot', 'sell_lot', 'buy_freq', 'sell_freq'])
            ->cursor();

        $hari = [];
        foreach ($baris as $r) {
            $broker = strtoupper(trim((string) $r->broker_code));
            if ($broker === '') {
                continue;
            }
            $tanggal = substr((string) $r->date, 0, 10);
            $angka = [(float) $r->buy_value, (float) $r->sell_value, (float) $r->buy_lot, (float) $r->sell_lot, (int) $r->buy_freq, (int) $r->sell_freq];
            // kode dengan dan tanpa akhiran .JK bisa sama-sama ada; satu broker tetap satu baris per hari
            $hari[$tanggal][$broker] ??= $angka;
        }

        if ($hari === []) {
            return ['status' => 'empty', 'symbol' => $code, 'broker' => null, 'tekanan' => [], 'registri' => (object) [], 'harga' => $harga];
        }

        $tekanan = [];
        foreach ($hari as $tanggal => $isi) {
            $tekanan[] = [$tanggal, self::tekanan($isi)];
        }

        $dikirim = array_slice($hari, -self::SESI_BROKER, null, true);
        $kode = array_keys(array_merge(...array_values($dikirim)));
        sort($kode, SORT_STRING);
        $kode = array_map('strval', $kode);
        $nomor = array_flip($kode);

        $sesi = [];
        foreach ($dikirim as $tanggal => $isi) {
            $datar = [];
            foreach ($isi as $broker => $a) {
                array_push($datar, $nomor[$broker], (int) round($a[0]), (int) round($a[1]), (int) round($a[2]), (int) round($a[3]), $a[4], $a[5]);
            }
            $sesi[] = [$tanggal, $datar];
        }

        $registri = [];
        foreach ($kode as $k) {
            if (isset(self::BROKER_REG[$k])) {
                $registri[$k] = array_values(self::BROKER_REG[$k]);
            }
        }

        return [
            'status' => 'success',
            'symbol' => $code,
            'broker' => ['kode' => $kode, 'hari' => $sesi],
            'tekanan' => $tekanan,
            'registri' => (object) $registri,
            'harga' => $harga,
        ];
    }

    /**
     * Tekanan bersih satu sesi menurut PRD Flow: nilai beli dan jual tiap broker ditimbang dengan
     * rata-rata nilai per transaksinya. Rata-rata pasar ada di pembilang dan penyebut, jadi saling hapus.
     * Hasilnya antara -1 (semua tekanan di sisi jual) dan 1 (semua di sisi beli).
     *
     * @param  array<string, array{0: float, 1: float, 2: float, 3: float, 4: int, 5: int}>  $isi
     */
    public static function tekanan(array $isi): float
    {
        $bersih = 0.0;
        $kotor = 0.0;
        foreach ($isi as $a) {
            $beli = $a[4] > 0 ? $a[0] * $a[0] / $a[4] : 0.0;
            $jual = $a[5] > 0 ? $a[1] * $a[1] / $a[5] : 0.0;
            $bersih += $beli - $jual;
            $kotor += $beli + $jual;
        }

        return $kotor > 0 ? round($bersih / $kotor, 6) : 0.0;
    }

    /**
     * Hari tanpa transaksi (suspensi) tidak ikut, tanggal terakhirnya tetap dicatat. Baris hari Sabtu, Minggu,
     * atau libur yang isinya salinan hari bursa sebelumnya juga dibuang supaya tidak dihitung dua kali.
     */
    protected function harga(string $code): array
    {
        $baris = DB::table('stock_prices')
            ->whereIn('kode', $this->varian($code))
            ->where('close', '>', 0)->where('volume', '>', 0)
            ->orderByDesc('date')->orderBy('kode')->limit(self::SESI_HARGA * 2)
            ->get(['date', 'close', 'volume', 'value', 'foreign_buy', 'foreign_sell'])
            ->unique(fn ($r) => substr((string) $r->date, 0, 10))
            ->filter(fn ($r) => (int) date('N', strtotime(substr((string) $r->date, 0, 10))) <= 5)
            ->reverse()->values();
        $baris = $baris
            ->filter(fn ($r, $i) => $i === 0 || [$r->close, $r->volume, $r->value] != [$baris[$i - 1]->close, $baris[$i - 1]->volume, $baris[$i - 1]->value])
            ->take(-self::SESI_HARGA)->values();

        $h = ['d' => [], 'c' => [], 'vol' => [], 'val' => [], 'fb' => [], 'fs' => []];
        foreach ($baris as $r) {
            $h['d'][] = substr((string) $r->date, 0, 10);
            $h['c'][] = (float) $r->close;
            $h['vol'][] = (float) $r->volume;
            $h['val'][] = (float) ($r->value > 0 ? $r->value : $r->volume * $r->close);
            $h['fb'][] = $r->foreign_buy === null ? null : (float) $r->foreign_buy;
            $h['fs'][] = $r->foreign_sell === null ? null : (float) $r->foreign_sell;
        }
        $h['akhir'] = substr((string) DB::table('stock_prices')->whereIn('kode', $this->varian($code))->max('date'), 0, 10) ?: null;

        return $h;
    }
}
