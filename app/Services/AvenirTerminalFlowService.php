<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Carbon\Carbon;

class AvenirTerminalFlowService
{
    /**
     * Registri Broker Terminal (88 broker, 21 institusional asing, 8 ritel).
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

    public function getForeignBrokers(): array
    {
        $res = [];
        foreach (self::BROKER_REG as $k => $v) {
            if (($v['origin'] ?? '') === 'foreign' && ($v['cohort'] ?? '') === 'institutional') {
                $res[] = $k;
            }
        }
        return $res;
    }

    public function getRetailBrokers(): array
    {
        $res = [];
        foreach (self::BROKER_REG as $k => $v) {
            if (($v['cohort'] ?? '') === 'retail') {
                $res[] = $k;
            }
        }
        return $res;
    }

    /**
     * Hitung dataset lengkap Smart Money (Lapis A + B, Kohort Asing/Ritel, Harga, dan Flow mentah)
     * persis sesuai formula PRD Avenir Smart Money v4.2.
     */
    public function getFlowSmeData(string $symbol, bool $fresh = false): array
    {
        $code = strtoupper(trim(str_replace(['.JK', '.jk'], '', $symbol)));
        $cacheKey = "avenir_flow_sme_v4_{$code}";

        if ($fresh) {
            Cache::forget($cacheKey);
        }

        // Simpan cache selama 24 jam (86400 detik) karena data EOD bursa diperbarui harian
        return Cache::remember($cacheKey, 86400, function () use ($code) {
            return $this->calculateFlowSmeData($code);
        });
    }

    protected function calculateFlowSmeData(string $code): array
    {
        $targetCodes = array_values(array_unique([$code, "{$code}.JK"]));

        // 1. Ambil data harga historis (stock_prices)
        $prices = DB::table('stock_prices')
            ->whereIn('kode', $targetCodes)
            ->where('close', '>', 0)
            ->orderBy('date', 'asc')
            ->get(['date', 'open', 'high', 'low', 'close', 'volume', 'value', 'foreign_net', 'foreign_buy', 'foreign_sell']);

        $priceMap = [];
        $P = [
            'd'   => [],
            'o'   => [],
            'h'   => [],
            'l'   => [],
            'c'   => [],
            'vol' => [],
            'val' => [],
            'fn'  => [],
            'ft'  => [],
        ];

        foreach ($prices as $p) {
            $d = substr((string)$p->date, 0, 10);
            $c = (float)$p->close;
            $o = (float)($p->open ?? $c);
            $h = (float)($p->high ?? $c);
            $l = (float)($p->low ?? $c);
            $vol = round((float)($p->volume ?? 0) / 100, 2);
            $val = (float)($p->value ?? ($vol * 100 * $c));
            
            $fn = $p->foreign_net !== null ? round((float)$p->foreign_net / 100, 2) : null;
            $ft = ($p->foreign_buy !== null && $p->foreign_sell !== null) ? round(((float)$p->foreign_buy + (float)$p->foreign_sell) / 100, 2) : null;

            $priceMap[$d] = [
                'o' => $o, 'h' => $h, 'l' => $l, 'c' => $c, 'vol' => $vol, 'val' => $val, 'fn' => $fn, 'ft' => $ft
            ];

            $P['d'][]   = $d;
            $P['o'][]   = $o;
            $P['h'][]   = $h;
            $P['l'][]   = $l;
            $P['c'][]   = $c;
            $P['vol'][] = $vol;
            $P['val'][] = $val;
            $P['fn'][]  = $fn;
            $P['ft'][]  = $ft;
        }

        // 2. Ambil data broker summary untuk emiten ini (mulai 2023 agar tidak membebani memori PHP)
        $bsList = DB::table('broker_summaries')
            ->whereIn('kode', $targetCodes)
            ->where('date', '>=', '2023-01-01')
            ->orderBy('date', 'asc')
            ->get();

        if ($bsList->isEmpty()) {
            return [
                'status' => 'empty',
                'symbol' => $code,
                'grup'   => ['d' => [], 'N' => [], 'NA' => [], 'nb' => [], 'np' => [], 'gk' => [], 'dk' => [], 'pt' => [], 'w' => [], 'kd' => [], 'sumber' => 'avenir'],
                'kohort' => [],
                'prices' => $P,
                'flow'   => null,
            ];
        }

        // Kelompokkan broker summary per hari
        $dailyBrokers = [];
        foreach ($bsList as $row) {
            $d = substr((string)$row->date, 0, 10);
            $bCode = strtoupper(trim((string)$row->broker_code));
            if (empty($bCode)) continue;

            $mkt = strtoupper(trim((string)($row->market ?? 'RG')));
            if (empty($mkt)) $mkt = 'RG';

            $bval = (float)($row->buy_value ?? 0);
            $sval = (float)($row->sell_value ?? 0);
            $blot = (float)($row->buy_lot ?? 0);
            $slot = (float)($row->sell_lot ?? 0);
            $bfreq = (int)($row->buy_freq ?? 0);
            $sfreq = (int)($row->sell_freq ?? 0);
            $bavg = $row->buy_avg !== null ? (float)$row->buy_avg : ($blot > 0 ? round($bval / ($blot * 100), 2) : null);
            $savg = $row->sell_avg !== null ? (float)$row->sell_avg : ($slot > 0 ? round($sval / ($slot * 100), 2) : null);

            $dailyBrokers[$d][] = [
                'code'   => $bCode,
                'market' => $mkt,
                'm'      => $mkt,
                'bval'   => $bval,
                'sval'   => $sval,
                'blot'   => $blot,
                'slot'   => $slot,
                'bfreq'  => $bfreq,
                'sfreq'  => $sfreq,
                'bavg'   => $bavg,
                'savg'   => $savg,
            ];
        }

        ksort($dailyBrokers);
        $allDates = array_keys($dailyBrokers);

        $foreignSet = array_flip($this->getForeignBrokers());
        $retailSet  = array_flip($this->getRetailBrokers());

        // 3. Hitung Kohort Asing & Ritel per hari (A2 - Pasar Reguler RG)
        $kohort = [];
        foreach ($dailyBrokers as $d => $brks) {
            $aNet = 0.0;
            $rNet = 0.0;
            foreach ($brks as $b) {
                if (($b['market'] ?? 'RG') !== 'RG') continue;
                $net = $b['bval'] - $b['sval'];
                if (isset($foreignSet[$b['code']])) {
                    $aNet += $net;
                }
                if (isset($retailSet[$b['code']])) {
                    $rNet += $net;
                }
            }
            $kohort[$d] = [$aNet, $rNet];
        }

        // 4. Hitung Kelompok Big Money (Lapis A + B) per hari (A1 - PRD v4.3)
        // Parameter PRD:
        // SME_K = 1.5, SME_PART = 0.01 (Lapis A: 90 hari kalender, tiket >= 1.5x pasar & >= 1% nilai)
        // SME_KB = 3.0, SME_PB = 0.05, SME_PBLOK = 0.05, SME_INGAT = 28 hari (Lapis B)
        // SME_WMAKS = 3.0 (Bobot log2 ukuran transaksi)
        $tandaB = []; // [broker_code => timestamp_last_trigger]

        $G = [
            'd'      => [],
            'N'      => [],
            'NA'     => [],
            'nb'     => [],
            'np'     => [],
            'gk'     => [],
            'dk'     => [],
            'pt'     => [],
            'w'      => [],
            'kd'     => [],
            'sumber' => 'avenir',
        ];

        // Format tanggal ke timestamp ms
        $dayObjects = [];
        foreach ($allDates as $d) {
            $dayObjects[] = [
                't'       => strtotime($d) * 1000,
                'date'    => $d,
                'brokers' => $dailyBrokers[$d],
            ];
        }

        $totalDays = count($dayObjects);

        for ($k = 0; $k < $totalDays; $k++) {
            $h = $dayObjects[$k];
            $curT = $h['t'];
            $curD = $h['date'];

            // Jendela 90 hari kalender sebelumnya (tanpa hari ini)
            $w90 = [];
            for ($j = 0; $j < $k; $j++) {
                if ($dayObjects[$j]['t'] >= $curT - (90 * 86400 * 1000)) {
                    $w90[] = $dayObjects[$j];
                }
            }

            // Agregat pasar 90 hari & broker 90 hari
            $acc = [];
            $G60 = 0.0;
            $F60 = 0;
            foreach ($w90 as $prevDay) {
                foreach ($prevDay['brokers'] as $b) {
                    $c = $b['code'];
                    if (!isset($acc[$c])) {
                        $acc[$c] = ['g' => 0.0, 'f' => 0, 'bb' => 0.0, 'bf' => 0, 'sb' => 0.0, 'sf' => 0];
                    }
                    $gb = $b['bval'] + $b['sval'];
                    $fb = $b['bfreq'] + $b['sfreq'];
                    $acc[$c]['g'] += $gb;
                    $acc[$c]['f'] += $fb;
                    $acc[$c]['bb'] += $b['bval'];
                    $acc[$c]['bf'] += $b['bfreq'];
                    $acc[$c]['sb'] += $b['sval'];
                    $acc[$c]['sf'] += $b['sfreq'];
                    $G60 += $gb;
                    $F60 += $fb;
                }
            }

            // Transaksi pasar hari ini
            $Gd = 0.0;
            $Fd = 0;
            $Vd = 0.0;
            $Td = 0;
            foreach ($h['brokers'] as $b) {
                $Gd += ($b['bval'] + $b['sval']);
                $Fd += ($b['bfreq'] + $b['sfreq']);
                $Vd += $b['blot'];
                $Td += $b['bfreq'];
            }

            $ell = ($Td > 0) ? ($Vd / $Td) : 0;
            $tau = ($F60 > 0) ? ($G60 / $F60) : 0;
            $tauD = ($Fd > 0) ? ($Gd / $Fd) : 0;

            // Evaluasi Lapis B untuk hari ini
            foreach ($h['brokers'] as $b) {
                $c = $b['code'];
                $gb = $b['bval'] + $b['sval'];
                $fb = $b['bfreq'] + $b['sfreq'];
                $vb = max(0, $b['blot'] - ($b['bfreq'] * $ell));
                $vs = max(0, $b['slot'] - ($b['sfreq'] * $ell));

                $syaratTiket = ($tauD > 0 && $fb > 0 && ($gb / $fb) >= (3.0 * $tauD) && $gb >= (0.05 * $Gd));
                $syaratBlok  = false;
                if ($ell > 0 && $fb > 0) {
                    $lot_per_transaksi = ($b['blot'] + $b['slot']) / $fb;
                    $syaratBlok = ($lot_per_transaksi >= 2.0 * $ell && ($b['blot'] + $b['slot']) >= 0.10 * $Vd);
                }

                // lapis B tidak lagi mengecualikan kode broker tertentu, tapi tetap exclude ritel?
                // PRD: "lapis B tidak lagi mengecualikan kode broker tertentu"
                if (!isset($retailSet[$c]) && ($syaratTiket || $syaratBlok)) {
                    $tandaB[$c] = $curT;
                }
            }

            // LPM bobot ukuran transaksi (semua broker) - jendela 28 hari
            $w28 = [];
            for ($j = max(0, $k - 27); $j <= $k; $j++) {
                if ($dayObjects[$j]['t'] >= $curT - (27 * 86400 * 1000)) {
                    $w28[] = $dayObjects[$j];
                }
            }

            $G28 = 0.0;
            $F28 = 0;
            $acc28 = [];
            foreach ($w28 as $wDay) {
                foreach ($wDay['brokers'] as $b) {
                    $c = $b['code'];
                    if (!isset($acc28[$c])) {
                        $acc28[$c] = ['g' => 0.0, 'f' => 0];
                    }
                    $gb = $b['bval'] + $b['sval'];
                    $fb = $b['bfreq'] + $b['sfreq'];
                    $acc28[$c]['g'] += $gb;
                    $acc28[$c]['f'] += $fb;
                    $G28 += $gb;
                    $F28 += $fb;
                }
            }

            $tau28 = ($F28 > 0) ? ($G28 / $F28) : 0;
            $Wt = 0.0;

            if ($tau28 > 0) {
                foreach ($h['brokers'] as $b) {
                    $c = $b['code'];
                    $a28 = $acc28[$c] ?? null;
                    if ($a28 && $a28['f'] > 0) {
                        $ratio = ($a28['g'] / $a28['f']) / $tau28;
                        if ($ratio > 0) {
                            $weight = min(3.0, max(0.0, log($ratio, 2)));
                            $Wt += $weight * ($b['bval'] - $b['sval']);
                        }
                    }
                }
            }

            // Filter anggota kelompok Big Money (Lapis A | Lapis B)
            $N = 0.0;
            $NA = 0.0;
            $nb = 0;
            $np = 0;
            $gk = 0.0;
            $dk = 0.0;
            $VB = 0.0;
            $VJ = 0.0;
            $kd = [];
            
            // Variabel Penampung & Keserentakan (v4.4)
            $PBb = 0.0;
            $PJb = 0.0;
            $Pt = 0.0;
            $nm = 0;
            $pbk_list = [];

            foreach ($h['brokers'] as $b) {
                $c = $b['code'];
                $a = $acc[$c] ?? null;

                $okA = ($tau > 0 && $a && $a['f'] > 0 && ($a['g'] / $a['f']) >= (1.5 * $tau) && $a['g'] >= (0.01 * $G60));
                $okB = (isset($tandaB[$c]) && ($curT - $tandaB[$c]) <= (28 * 86400 * 1000));
                $isBigMoney = $okA || $okB;

                $net = $b['bval'] - $b['sval'];
                $netLot = $b['blot'] - $b['slot'];
                $gross = $b['bval'] + $b['sval'];
                
                // Hitung pola besar
                $bp = false;
                $jp = false;
                if ($b['bval'] > $b['sval']) {
                    $Pt += $net;
                }
                
                if ($b['bfreq'] > 0) {
                    $b_ticket = $b['bval'] / $b['bfreq'];
                    if ($a && $a['bf'] > 0) {
                        $bb = $a['bb'] / $a['bf'];
                        $bp = ($b_ticket >= 2 * $bb);
                    } else if ($tauD > 0) {
                        $bp = ($b_ticket >= 3 * $tauD);
                    }
                }
                
                if ($b['sfreq'] > 0) {
                    $s_ticket = $b['sval'] / $b['sfreq'];
                    if ($a && $a['sf'] > 0) {
                        $sb = $a['sb'] / $a['sf'];
                        $jp = ($s_ticket >= 2 * $sb);
                    } else if ($tauD > 0) {
                        $jp = ($s_ticket >= 3 * $tauD);
                    }
                }

                if ($isBigMoney && $net > 0 && $bp) {
                    $PBb += $net;
                    if ($net >= 0.04 * $Gd) {
                        $nm++;
                    }
                    $pbk_list[] = [
                        'code' => $c,
                        'net' => $net
                    ];
                }
                
                // PJb diukur dari sisi sebaliknya
                if ($net < 0 && $jp) {
                    $PJb += abs($net);
                }

                if ($isBigMoney) {
                    $N += $net;
                    $NA += $netLot;
                    $gk += $gross;
                    $nb++;
                    if ($net > 0) $np++;

                    if (isset($foreignSet[$c])) $dk += $net;
                    if (isset($retailSet[$c])) $dk -= $net;

                    $vb = max(0, $b['blot'] - ($b['bfreq'] * $ell));
                    $vs = max(0, $b['slot'] - ($b['sfreq'] * $ell));
                    $VB += $vb;
                    $VJ += $vs;

                    $kd[] = [
                        'abs_net' => abs($net),
                        'label'   => $c . ($okA ? '' : '*') . ($net >= 0 ? '+' : '-'),
                    ];
                }
            }

            usort($kd, fn($x, $y) => $y['abs_net'] <=> $x['abs_net']);
            $kdFormatted = array_map(fn($x) => $x['label'], $kd);
            
            usort($pbk_list, fn($x, $y) => $y['net'] <=> $x['net']);
            $pbkFormatted = array_map(fn($x) => $x['code'] . ($x['net'] < 1e8 ? round($x['net'] / 1e6, 1) : round($x['net'] / 1e6)), $pbk_list);
            $pbkStr = implode(' ', array_slice($pbkFormatted, 0, 3));

            $G['d'][]  = $curD;
            $G['N'][]  = round($N, 2);
            $G['NA'][] = round($NA, 2);
            $G['nb'][] = $nb;
            $G['np'][] = $np;
            $G['gk'][] = round($gk, 2);
            $G['dk'][] = round($dk, 2);
            $G['pt'][] = (int)round(min($VB, $VJ));
            $G['w'][]  = round($Wt, 2);
            $G['kd'][] = $kdFormatted;
            
            // Add new fields
            $G['pbb'][] = round($PBb, 2);
            $G['pjb'][] = round($PJb, 2);
            $G['ptt'][] = round($Pt, 2);
            $G['nm'][] = $nm;
            $G['pbk'][] = $pbkStr;
        }

        // 5. Data Flow mentah untuk Tab Flow & Intensitas Broker
        $flowDaily = [];
        $foreignFlow = [];

        foreach ($dayObjects as $h) {
            $d = $h['date'];
            $brks = $h['brokers'];

            usort($brks, fn($x, $y) => ($y['bval'] + $y['sval']) <=> ($x['bval'] + $x['sval']));

            $flowDaily[] = [
                'date'    => $d,
                'brokers' => $brks,
            ];

            $fNet = 0.0;
            foreach ($brks as $b) {
                if (isset($foreignSet[$b['code']])) {
                    $fNet += ($b['bval'] - $b['sval']);
                }
            }
            $foreignFlow[] = [
                'date' => $d,
                'net'  => round($fNet),
            ];
        }

        $flow = [
            'ticker'   => $code,
            'range'    => [
                'start'    => $allDates[0] ?? '',
                'end'      => end($allDates) ?: '',
                'sessions' => count($allDates),
            ],
            'registry' => self::BROKER_REG,
            'daily'    => $flowDaily,
            'foreign'  => $foreignFlow,
            'src'      => 'Avenir',
        ];

        return [
            'status' => 'success',
            'symbol' => $code,
            'grup'   => $G,
            'kohort' => $kohort,
            'prices' => $P,
            'flow'   => $flow,
        ];
    }
}
