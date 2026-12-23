<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class EnrichOwnershipInsiderValues extends Command
{
    protected $signature = 'ownership:enrich-values';
    protected $description = 'Enrich Insider Activity JSON with Tujuan Transaksi (Laporan IDX PDF) and Est. Value using T-2 closing price from stock_prices for KSEI';

    /** @var array<string, float|null> */
    protected array $t2PriceCache = [];

    public function handle(): int
    {
        $snapshots = DB::table('ownership_snapshots')
            ->whereNotNull('file_path')
            ->orderBy('period_date', 'desc')
            ->orderBy('id', 'desc')
            ->get();

        $corePath = null;
        $histPath = null;
        foreach ($snapshots as $snap) {
            if ($snap->file_path && Storage::disk('public')->exists($snap->file_path)) {
                $full = Storage::disk('public')->path($snap->file_path);
                if (@filesize($full) > 100) {
                    $corePath = $full;
                    $hp = str_replace('ownership_data_', 'ownership_history_', $snap->file_path);
                    if (Storage::disk('public')->exists($hp)) {
                        $histPath = Storage::disk('public')->path($hp);
                    }
                    break;
                }
            }
        }

        if (!$corePath) {
            $this->error('Tidak ada ownership_data_*.json aktif.');
            return self::FAILURE;
        }

        $coreData = json_decode(file_get_contents($corePath), true);
        if (!is_array($coreData)) {
            $this->error('Gagal membaca JSON core.');
            return self::FAILURE;
        }

        $histData = ($histPath && file_exists($histPath))
            ? json_decode(file_get_contents($histPath), true)
            : null;

        $latestDateRaw = $coreData['stats']['latestDate'] ?? '';
        $latestIso = $this->toIsoDate($latestDateRaw);

        // 1. Re-parse IDX PDFs that are missing purpose (Tujuan Transaksi)
        $pdfMetaByUrl = [];
        $pdfArgs = [];
        $collectPdf = function (?string $pdfUrl) use (&$pdfArgs, &$pdfMetaByUrl) {
            if (!$pdfUrl || isset($pdfMetaByUrl[$pdfUrl])) return;
            $rel = ltrim(preg_replace('#^/storage/#', '', $pdfUrl), '/');
            $full = Storage::disk('public')->path($rel);
            if (file_exists($full)) {
                $pdfMetaByUrl[$pdfUrl] = null;
                $pdfArgs[] = escapeshellarg($full . '::' . $pdfUrl);
            }
        };

        foreach ($coreData['changes'] ?? [] as $c) {
            if (($c['source'] ?? '') === 'Laporan IDX' || !empty($c['pdfUrl'])) {
                $badPrice = (!empty($c['avgPrice']) && (float) $c['avgPrice'] > 500000)
                    || (!empty($c['totalValue']) && (float) $c['totalValue'] > 5e13);
                if ((empty($c['purpose']) || $badPrice) && !empty($c['pdfUrl'])) {
                    $collectPdf($c['pdfUrl']);
                }
            }
        }

        if (!empty($pdfArgs)) {
            $script = base_path('scripts/parse_idx_pdf.py');
            foreach (array_chunk($pdfArgs, 25) as $chunk) {
                $out = shell_exec('python3 ' . escapeshellarg($script) . ' ' . implode(' ', $chunk));
                $res = json_decode((string) $out, true);
                foreach ($res['items'] ?? [] as $it) {
                    if (($it['status'] ?? null) === 'success' && !empty($it['pdf_url'])) {
                        $pdfMetaByUrl[$it['pdf_url']] = $it;
                    }
                }
            }
        }

        // 2. Enrich coreData['changes']
        $idxUpdated = 0;
        $kseiUpdated = 0;
        foreach ($coreData['changes'] as &$c) {
            $isIdx = ($c['source'] ?? '') === 'Laporan IDX' || !empty($c['pdfUrl']);
            if ($isIdx) {
                $badPrice = (!empty($c['avgPrice']) && (float) $c['avgPrice'] > 500000)
                    || (!empty($c['totalValue']) && (float) $c['totalValue'] > 5e13);
                $meta = !empty($c['pdfUrl']) ? ($pdfMetaByUrl[$c['pdfUrl']] ?? null) : null;
                if ($badPrice) {
                    $c['avgPrice'] = ($meta && !empty($meta['avg_price']) && (float) $meta['avg_price'] <= 500000) ? $meta['avg_price'] : null;
                    $c['totalValue'] = ($meta && !empty($meta['total_value']) && (float) $meta['total_value'] <= 5e13) ? $meta['total_value'] : null;
                }
                if ($meta) {
                    if (empty($c['purpose']) && !empty($meta['purpose'])) {
                        $c['purpose'] = $meta['purpose'];
                        $idxUpdated++;
                    }
                    if (empty($c['avgPrice']) && !empty($meta['avg_price']) && (float) $meta['avg_price'] <= 500000) {
                        $c['avgPrice'] = $meta['avg_price'];
                    }
                    if (empty($c['totalValue']) && !empty($meta['total_value']) && (float) $meta['total_value'] <= 5e13) {
                        $c['totalValue'] = $meta['total_value'];
                    }
                }
            } else {
                $tkr = strtoupper(trim((string) ($c['ticker'] ?? '')));
                $rawDelta = !empty($c['deltaShares'])
                    ? (float) $c['deltaShares']
                    : (!empty($c['magnitude'])
                        ? (float) $c['magnitude']
                        : ((float) ($c['latestShares'] ?? 0) - (float) ($c['prevShares'] ?? 0)));
                $delta = abs($rawDelta);
                $docIso = $this->toIsoDate($c['date'] ?? '') ?: $latestIso;
                if ($tkr && $delta > 0 && $docIso) {
                    $t2Close = $this->getT2ClosingPrice($tkr, $docIso);
                    if ($t2Close !== null && $t2Close > 0) {
                        $c['estPrice'] = $t2Close;
                        $c['estValue'] = round($delta * $t2Close, 2);
                        $kseiUpdated++;
                    }
                }
            }
        }
        unset($c);

        // 3. Enrich insiderData.snapshots (both in coreData if present & histData)
        $enrichSnapshots = function (&$snaps) use ($latestIso, $pdfMetaByUrl, &$kseiUpdated) {
            if (!is_array($snaps)) return;
            foreach ($snaps as &$snap) {
                $docIso = $this->toIsoDate($snap['dateNow'] ?? $snap['date'] ?? '') ?: $latestIso;
                if (!isset($snap['issuers']) || !is_array($snap['issuers'])) continue;
                foreach ($snap['issuers'] as $tkr => &$rows) {
                    if (!is_array($rows)) continue;
                    foreach ($rows as &$r) {
                        $isIdx = ($r['source'] ?? '') === 'Laporan IDX' || !empty($r['pdfUrl']);
                        if ($isIdx) {
                            $badPrice = (!empty($r['avgPrice']) && (float) $r['avgPrice'] > 500000)
                                || (!empty($r['totalValue']) && (float) $r['totalValue'] > 5e13);
                            $meta = !empty($r['pdfUrl']) ? ($pdfMetaByUrl[$r['pdfUrl']] ?? null) : null;
                            if ($badPrice) {
                                $r['avgPrice'] = ($meta && !empty($meta['avg_price']) && (float) $meta['avg_price'] <= 500000) ? $meta['avg_price'] : null;
                                $r['totalValue'] = ($meta && !empty($meta['total_value']) && (float) $meta['total_value'] <= 5e13) ? $meta['total_value'] : null;
                            }
                            if ($meta) {
                                if (empty($r['purpose']) && !empty($meta['purpose'])) {
                                    $r['purpose'] = $meta['purpose'];
                                }
                                if (empty($r['avgPrice']) && !empty($meta['avg_price']) && (float) $meta['avg_price'] <= 500000) {
                                    $r['avgPrice'] = $meta['avg_price'];
                                }
                                if (empty($r['totalValue']) && !empty($meta['total_value']) && (float) $meta['total_value'] <= 5e13) {
                                    $r['totalValue'] = $meta['total_value'];
                                }
                            }
                        } else {
                            if (isset($r['sharesNow'], $r['sharesPrev']) && $r['sharesNow'] != $r['sharesPrev']) {
                                $expected = (float) $r['sharesNow'] - (float) $r['sharesPrev'];
                                $curChg = (float) ($r['change'] ?? 0);
                                if ($curChg == 0 || abs(abs($curChg) * 1000 - abs($expected)) <= 10) {
                                    $r['change'] = $expected;
                                }
                            }
                            $rawChg = !empty($r['change'])
                                ? (float) $r['change']
                                : (isset($r['sharesNow'], $r['sharesPrev']) ? ((float) $r['sharesNow'] - (float) $r['sharesPrev']) : 0.0);
                            $delta = abs($rawChg);
                            if ($delta > 0 && $docIso) {
                                $t2Close = $this->getT2ClosingPrice(strtoupper((string) $tkr), $docIso);
                                if ($t2Close !== null && $t2Close > 0) {
                                    $r['estPrice'] = $t2Close;
                                    $r['estValue'] = round($delta * $t2Close, 2);
                                    $kseiUpdated++;
                                }
                            }
                        }
                    }
                    unset($r);
                }
                unset($rows);
            }
            unset($snap);
        };

        if (isset($coreData['insiderData']['snapshots'])) {
            $enrichSnapshots($coreData['insiderData']['snapshots']);
        }
        if (is_array($histData) && isset($histData['insiderData']['snapshots'])) {
            $enrichSnapshots($histData['insiderData']['snapshots']);
        }

        // Write atomically
        $writeAtomic = function (string $path, array $payload) {
            $tmp = $path . '.tmp_' . uniqid();
            file_put_contents($tmp, json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            @chmod($tmp, 0664);
            rename($tmp, $path);
        };

        $writeAtomic($corePath, $coreData);
        if (is_array($histData) && $histPath) {
            $writeAtomic($histPath, $histData);
        }

        $this->info("Enriched: IDX purpose={$idxUpdated}, KSEI T-2 Est.Value={$kseiUpdated}");
        return self::SUCCESS;
    }

    protected function getT2ClosingPrice(string $ticker, string $docIsoDate): ?float
    {
        $cacheKey = "{$ticker}|{$docIsoDate}";
        if (array_key_exists($cacheKey, $this->t2PriceCache)) {
            return $this->t2PriceCache[$cacheKey];
        }

        $rows = DB::table('stock_prices')
            ->select('date', 'close', 'last_price')
            ->where('kode', $ticker)
            ->where('date', '<=', $docIsoDate)
            ->orderBy('date', 'desc')
            ->limit(3)
            ->get();

        if ($rows->isEmpty()) {
            return $this->t2PriceCache[$cacheKey] = null;
        }

        // Dokumen KSEI keluar T+2: jika ada baris tepat pada tanggal dokumen (T), T-2 adalah index ke-2;
        // jika data stock_prices baru sampai T-1, T-2 adalah index ke-1.
        $firstDate = substr((string) $rows[0]->date, 0, 10);
        $targetIdx = ($firstDate === $docIsoDate) ? 2 : 1;
        $picked = $rows[$targetIdx] ?? $rows->last();

        $price = (float) ($picked->close ?: $picked->last_price ?: 0);
        return $this->t2PriceCache[$cacheKey] = ($price > 0 ? $price : null);
    }

    protected function toIsoDate(?string $raw): ?string
    {
        $s = trim((string) $raw);
        if (!$s) return null;
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $s, $m)) {
            return "{$m[1]}-{$m[2]}-{$m[3]}";
        }
        $months = [
            'JAN' => '01', 'JANUARI' => '01', 'JANUARY' => '01',
            'FEB' => '02', 'FEBRUARI' => '02', 'FEBRUARY' => '02',
            'MAR' => '03', 'MARET' => '03', 'MARCH' => '03',
            'APR' => '04', 'APRIL' => '04',
            'MAY' => '05', 'MEI' => '05',
            'JUN' => '06', 'JUNI' => '06', 'JUNE' => '06',
            'JUL' => '07', 'JULI' => '07', 'JULY' => '07',
            'AUG' => '08', 'AGU' => '08', 'AGUSTUS' => '08', 'AUGUST' => '08',
            'SEP' => '09', 'SEPT' => '09', 'SEPTEMBER' => '09',
            'OCT' => '10', 'OKT' => '10', 'OKTOBER' => '10', 'OCTOBER' => '10',
            'NOV' => '11', 'NOVEMBER' => '11',
            'DEC' => '12', 'DES' => '12', 'DESEMBER' => '12', 'DECEMBER' => '12',
        ];
        $parts = str_contains($s, '-') ? explode('-', $s) : preg_split('/\s+/', $s);
        if (count($parts) === 3) {
            $mKey = strtoupper($parts[1]);
            if (isset($months[$mKey])) {
                $dd = str_pad($parts[0], 2, '0', STR_PAD_LEFT);
                return "{$parts[2]}-{$months[$mKey]}-{$dd}";
            }
        }
        return null;
    }
}

