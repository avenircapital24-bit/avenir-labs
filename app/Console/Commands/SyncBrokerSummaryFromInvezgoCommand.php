<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Services\InvezgoApiService;
use App\Services\InvezgoQuotaNotificationService;
use Carbon\Carbon;
use Carbon\CarbonPeriod;

class SyncBrokerSummaryFromInvezgoCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * Usage examples:
     *   php artisan broker:sync-from-invezgo                                     # sync semua emiten untuk hari bursa kemarin
     *   php artisan broker:sync-from-invezgo --ticker=BBCA                      # sync 1 emiten
     *   php artisan broker:sync-from-invezgo --ticker=BBCA,BMSR,TLKM            # sync beberapa emiten sekaligus
     *   php artisan broker:sync-from-invezgo --ticker=BBCA --date=2026-09-25     # sync 1 emiten tanggal tertentu
     *   php artisan broker:sync-from-invezgo --ticker=BBCA --start=2026-09-20 --end=2026-09-25
     *   php artisan broker:sync-from-invezgo --ticker=BBCA --fresh              # hapus data lokal lama dulu
     */
    protected $signature = 'broker:sync-from-invezgo
                            {--ticker=   : Kode emiten spesifik (e.g. BBCA atau BBCA,BMSR,TLKM). Jika kosong, sync semua emiten.}
                            {--date=     : Tanggal spesifik (YYYY-MM-DD). Jika diset, --start/--end diabaikan.}
                            {--start=    : Start date range (YYYY-MM-DD).}
                            {--end=      : End date range (YYYY-MM-DD). Default: hari ini / kemarin.}
                            {--market=RG : Jenis pasar (RG, NG, TN). Default: RG (Hemat Token).}
                            {--fresh     : Hapus data lama untuk range yang dipilih sebelum re-fetch.}
                            {--bangun-ulang : Bangun ulang data Flow Terminal kalau ada baris yang masuk, walau sebagian emiten galat.}
                            {--lewati-kosong : Dipakai jadwal: lewati emiten yang hari ini sudah berkali-kali kosong. Tarikan manual selalu menanyakan lagi.}
                            {--kabari-mulai= : Mulai jam ini (HH:MM WIB), kirim kabar kalau datanya masih belum lengkap.}';

    protected $description = 'Sync data Broker Summary dari Invezgo API ke tabel broker_summaries.';

    /**
     * Jawaban kosong berturut-turut sebelum satu tanggal dianggap belum terbit.
     * Hanya dipakai selama tanggal itu belum punya satu baris pun.
     */
    public const BATAS_KOSONG = 20;

    /**
     * Kalau tanggalnya sudah terbit, jadwal menanyakan emiten yang tetap kosong paling banyak sekian kali
     * sehari, ditambah sekali di percobaan terakhir. Tarikan manual tidak dibatasi.
     */
    public const BATAS_TANYA_KOSONG = 3;

    /**
     * Filter keluar kode waran dan indeks yang tidak memiliki broker summary di Invezgo.
     */
    public static function isSyncableStockCode(string $code): bool
    {
        return !str_contains($code, '-W')
            && !str_contains($code, '.WS')
            && !in_array($code, ['IHSG', 'COMPOSITE', 'NQ100'], true);
    }

    /**
     * Tentukan apakah tanggal bursa masih perlu dijalankan sync broker summary.
     * Mencegah false-skip jika data baru terisi sebagian (partial sync).
     */
    public static function needsSyncForDate(string $date, string $market = 'RG'): bool
    {
        $activeCodes = DB::table('stock_prices')
            ->where('date', $date)
            ->where('volume', '>', 0)
            ->distinct()
            ->pluck('kode')
            ->filter(fn ($code) => self::isSyncableStockCode((string) $code))
            ->values();

        $activeCount = $activeCodes->count();
        if ($activeCount === 0) {
            return false;
        }

        $syncedCount = DB::table('broker_summaries')
            ->where('date', $date)
            ->where('market', $market)
            ->whereIn('kode', $activeCodes)
            ->distinct('kode')
            ->count('kode');

        // Toleransi 10% untuk emiten suspensi / 204 No Data; jika di bawah 90%, retry tetap berjalan
        $requiredCount = max(1, (int) floor($activeCount * 0.9));

        return $syncedCount < $requiredCount;
    }

    public function handle(InvezgoApiService $invezgoApi, InvezgoQuotaNotificationService $quotaNotifier): int
    {
        $tickerInput = trim($this->option('ticker') ?? '');
        $date        = $this->option('date');
        $market      = strtoupper(trim($this->option('market') ?? 'RG'));
        if ($market === 'ALL' || empty($market)) {
            $market = 'RG';
        }
        $fresh       = $this->option('fresh');
        $mulaiKabar  = $this->option('kabari-mulai');
        $terakhir    = $mulaiKabar && now()->timezone('Asia/Jakarta')->format('H:i') >= $mulaiKabar;
        $lewati      = $this->option('lewati-kosong') && !$terakhir;

        // ── Tentukan date range ─────────────────────────────────────────────────
        if ($date) {
            $startDate = $date;
            $endDate   = $date;
        } else {
            $startDate = $this->option('start') ?: Carbon::yesterday()->toDateString();
            $endDate   = $this->option('end')   ?: ($this->option('start') ? Carbon::today()->toDateString() : Carbon::yesterday()->toDateString());
        }

        // ── Tentukan list tanggal bursa ──────────────────────────────────────────
        $period = CarbonPeriod::create($startDate, $endDate);
        $rawDates = [];
        foreach ($period as $dt) {
            if (!$dt->isWeekend()) {
                $rawDates[] = $dt->toDateString();
            }
        }
        if (empty($rawDates)) {
            $rawDates = [$startDate];
        }

        // ── Filter hari bursa aktif ──────────────────────────────────────────────
        $validDates = [];
        foreach ($rawDates as $dStr) {
            $hasEodRecords = DB::table('stock_prices')->where('date', $dStr)->exists();
            $hasTrading    = DB::table('stock_prices')->where('date', $dStr)->where('volume', '>', 0)->exists();

            // Hanya skip jika stock_prices SUDAH ADA catatannya tetapi volume = 0 (libur bursa terkonfirmasi)
            if ($hasEodRecords && !$hasTrading && Carbon::parse($dStr)->isPast() && $dStr !== Carbon::today()->toDateString()) {
                $this->warn("Hari bursa libur / tidak ada transaksi pada {$dStr} (Skip date).");
                continue;
            }
            $validDates[] = $dStr;
        }

        if (empty($validDates)) {
            $validDates = $rawDates;
        }
        $dates = $validDates;

        $this->info("=== Broker Summary Sync dari Invezgo API ===");
        $this->info("Dates  : " . implode(', ', $dates));
        $this->info("Market : {$market}");

        $userTickers = [];
        if (!empty($tickerInput)) {
            $userTickers = array_filter(array_map('strtoupper', array_map('trim', explode(',', $tickerInput))));
        }

        $allMasterTickers = DB::table('master_stocks')->pluck('code')->toArray();

        $success         = 0;
        $skipped         = 0;
        $skippedExisting = 0;
        $skippedSuspended= 0;
        $errors          = 0;
        $inserted        = 0;
        $totalRequests   = 0;
        $sudahTerbit     = [];
        $pernahKosong    = [];
        $lewatKosong     = 0;
        $kosongBeruntun  = [];
        $belumTerbit     = [];

        // Build list of tasks per (code, dStr)
        $tasks = [];
        foreach ($dates as $dStr) {
            $sudahTerbit[$dStr]  = DB::table('broker_summaries')->where('date', $dStr)->where('market', $market)->exists();
            $pernahKosong[$dStr] = Cache::get("broksum_kosong_{$dStr}_{$market}", []);
            $tradedQuery = DB::table('stock_prices')
                ->where('date', $dStr)
                ->where('volume', '>', 0);

            if (!empty($userTickers)) {
                $tradedQuery->whereIn('kode', $userTickers);
            }

            $tradedTickersOnDate = $tradedQuery->distinct()->pluck('kode')->toArray();

            // Fallback ke master_stocks jika stock_prices belum di-upload untuk tanggal tersebut
            if (empty($tradedTickersOnDate)) {
                $tradedTickersOnDate = !empty($userTickers) ? $userTickers : $allMasterTickers;
            }

            foreach ($tradedTickersOnDate as $code) {
                if (!self::isSyncableStockCode((string) $code)) {
                    continue;
                }
                $tasks[] = ['code' => $code, 'date' => $dStr];
            }
        }

        $totalTasks = count($tasks);
        if ($totalTasks === 0) {
            $this->warn("Tidak ada transaksi saham aktif ditemukan pada rentang tanggal yang dipilih.");
            return self::SUCCESS;
        }

        $this->info("Total Target Item Transaksi Aktif (Bebas Suspensi): {$totalTasks}");

        $bar = $this->output->createProgressBar($totalTasks);
        $bar->setFormat(' %current%/%max% [%bar%] %percent:3s%% • %message%');
        $bar->start();

        foreach ($tasks as $task) {
            $code = $task['code'];
            $dStr = $task['date'];
            $bar->setMessage("{$code} ({$dStr})");

            if (isset($belumTerbit[$dStr])) {
                $bar->advance();
                continue;
            }

            if (!$fresh) {
                // Pre-check data lokal: Jika data broker summary tanggal & market tersebut sudah ada, skip request API
                $alreadyExistsQ = DB::table('broker_summaries')
                    ->where('kode', $code)
                    ->where('date', $dStr);
                if ($market !== 'ALL') {
                    $alreadyExistsQ->where('market', $market);
                } else {
                    $alreadyExistsQ->whereIn('market', ['RG', 'NG', 'TN', 'ALL']);
                }
                $alreadyExists = $alreadyExistsQ->exists();

                if ($alreadyExists) {
                    $skippedExisting++;
                    $bar->advance();
                    continue;
                }

                // Jadwal melewati emiten yang sudah berkali-kali kosong hari ini, kecuali di percobaan terakhir
                if ($lewati && ($pernahKosong[$dStr][$code] ?? 0) >= self::BATAS_TANYA_KOSONG) {
                    $lewatKosong++;
                    $bar->advance();
                    continue;
                }
            }

            $bar->advance();

            // Proteksi Paket Expired (401) atau Kuota Habis (429)
            if ($invezgoApi->getConsecutive401Count() > 0) {
                $this->newLine();
                $this->error("🚨 TERDETEKSI HTTP 401: Paket/Session Invezgo API expired atau tidak valid!");
                $this->warn("Menghentikan loop penarikan data lebih awal dan mengirim notifikasi ke admin.");
                break;
            }

            if ($invezgoApi->getConsecutive429Count() > 0) {
                $this->newLine();
                $this->error("🚨 TERDETEKSI HTTP 429: Rate limit atau batas kuota Invezgo API!");
                $this->warn("Menghentikan loop penarikan data lebih awal untuk menghemat resource server.");
                break;
            }

            try {
                $beforeRequests = $invezgoApi->getRequestCount();
                $rows = $invezgoApi->fetchBrokerSummary($code, $dStr, $dStr, 'all', $market);
                $totalRequests += $invezgoApi->getRequestCount() - $beforeRequests;

                if (empty($rows)) {
                    $status = $invezgoApi->getLastResponseStatus();
                    if ($status < 200 || $status >= 300) {
                        $errors++;
                        if (in_array($status, [401, 429], true) || $beforeRequests === $invezgoApi->getRequestCount()) break;
                    } else {
                        $skipped++;
                        if ($sudahTerbit[$dStr]) {
                            $pernahKosong[$dStr][$code] = ($pernahKosong[$dStr][$code] ?? 0) + 1;
                        } else {
                            // Invezgo belum menerbitkan tanggal ini: berhenti bertanya supaya token tidak habis untuk jawaban kosong
                            $kosongBeruntun[$dStr] = ($kosongBeruntun[$dStr] ?? 0) + 1;
                            if ($kosongBeruntun[$dStr] >= self::BATAS_KOSONG) {
                                $belumTerbit[$dStr] = true;
                            }
                        }
                    }
                    continue;
                }

                // Upsert ke database
                DB::transaction(function () use ($fresh, $code, $dStr, $market, $rows) {
                    if ($fresh) {
                        DB::table('broker_summaries')->where('kode', $code)->where('date', $dStr)->where('market', $market)->delete();
                    }
                    $now = now()->toDateTimeString();
                    foreach (array_chunk($rows, 200) as $batch) {
                        DB::table('broker_summaries')->upsert(
                            array_map(fn($r) => array_merge($r, [
                                'created_at' => $now,
                                'updated_at' => $now,
                            ]), $batch),
                            ['kode', 'date', 'broker_code', 'market'],
                            ['buy_value', 'buy_lot', 'buy_freq', 'buy_avg',
                             'sell_value', 'sell_lot', 'sell_freq', 'sell_avg',
                             'updated_at']
                        );
                    }
                });

                $inserted += count($rows);
                $success++;
                $sudahTerbit[$dStr] = true;

            } catch (\Throwable $e) {
                $errors++;
                Log::error("broker:sync-from-invezgo [{$code} - {$dStr}] error: " . $e->getMessage());
            }

            // Throttle 120ms per request API (aman untuk batas Prime 500 req/menit)
            if ($totalTasks > 5) {
                usleep(120_000);
            }
        }

        $bar->finish();
        $this->newLine(2);

        $this->table(
            ['Metric', 'Value'],
            [
                ['Total Target Transaksi Aktif', $totalTasks],
                ['Total Request API Dikirim',    $totalRequests],
                ['Sukses (Ada Data)',            $success],
                ['Sudah Ada Lokal (Skipped)',    $skippedExisting],
                ['Emiten Suspensi/Kosong (Skip)',$skipped],
                ['Kosong Berulang (Dilewati)',   $lewatKosong],
                ['Error',                        $errors],
                ['Total Baris Di-upsert',        number_format($inserted)],
            ]
        );

        if ($belumTerbit) {
            $this->warn('Data belum terbit di Invezgo untuk ' . implode(', ', array_keys($belumTerbit)) . ': ' . self::BATAS_KOSONG . ' emiten berturut-turut kosong, sisanya tidak ditanyakan.');
        }

        foreach ($pernahKosong as $dStr => $daftar) {
            if ($daftar) {
                Cache::put("broksum_kosong_{$dStr}_{$market}", $daftar, now()->addDay());
            }
        }

        // Tarikan semua emiten baru disebut berhasil kalau tiap tanggalnya lengkap
        $kurang = [];
        if (empty($userTickers)) {
            foreach ($dates as $dStr) {
                if (isset($belumTerbit[$dStr]) || !$sudahTerbit[$dStr] || self::needsSyncForDate($dStr, $market)) {
                    $kurang[] = $dStr;
                }
            }
        }
        $adaIsi = count(array_filter($sudahTerbit)) > 0;

        // ── Invalidate Cache Flow Terminal agar langsung muncul di web ──────────
        if ($inserted > 0) {
            $uniqueTickers = array_unique(array_column($tasks, 'code'));
            $this->info("Membersihkan cache Flow Terminal (" . count($uniqueTickers) . " emiten)...");
            foreach ($uniqueTickers as $c) {
                app(\App\Services\AvenirTerminalFlowService::class)->segarkan($c);
            }
        }

        // ── Catat ringkasan batch ke api_sync_logs (tanpa double-count credits) ──
        if ($totalRequests > 0) {
            try {
                DB::table('api_sync_logs')->insert([
                    'provider'     => 'invezgo',
                    'endpoint'     => '/analysis/summary/stock/batch',
                    'status'       => ($invezgoApi->getConsecutive401Count() > 0)
                        ? 'unauthorized'
                        : (($invezgoApi->getConsecutive429Count() > 0) ? 'rate_limited' : ($errors > 0 ? 'error' : ($kurang ? ($adaIsi ? 'incomplete' : 'no_data') : 'success'))),
                    'credits_used' => 0, // Credits per request sudah tercatat di InvezgoApiService
                    'started_at'   => Carbon::parse($startDate)->startOfDay(),
                    'completed_at' => now(),
                    'created_at'   => now(),
                    'updated_at'   => now(),
                ]);
            } catch (\Throwable $e) {
                Log::warning("Gagal menyimpan api_sync_logs Invezgo: " . $e->getMessage());
            }
        }

        // ── Evaluasi Sisa Kuota & Kirim Notifikasi Multi-Channel ──────────────────
        $hit429 = ($invezgoApi->getConsecutive429Count() > 0) || ($invezgoApi->getLastResponseStatus() === 429);
        $hit401 = ($invezgoApi->getConsecutive401Count() > 0) || ($invezgoApi->getLastResponseStatus() === 401);
        $quotaStatus = $quotaNotifier->getQuotaStatus($hit429, $hit401);

        $this->newLine();
        $this->info("=== Status Kuota Invezgo API ===");
        $this->table(
            ['Metrik Kuota', 'Nilai'],
            [
                ['Sisa Kuota Token',          number_format($quotaStatus['remaining'], 0, ',', '.') . ' Token'],
                ['Terpakai Bulan Ini',        number_format($quotaStatus['used_this_month'], 0, ',', '.') . ' Token'],
                ['Batas Kuota Bulanan',       number_format($quotaStatus['monthly_limit'], 0, ',', '.') . ' Token'],
                ['Estimasi Kebutuhan Harian', '~' . number_format($quotaStatus['daily_requirement'], 0, ',', '.') . ' Token / hari bursa'],
                ['Daya Tahan Kuota',          '± ' . $quotaStatus['days_remaining'] . ' Hari Kerja Bursa'],
                ['Cukup untuk Hari Kerja Besok?', $quotaStatus['is_sufficient_for_tomorrow'] ? '✅ YA (CUKUP)' : '❌ TIDAK (KURANG / HABIS)'],
                ['Status API',                $quotaStatus['api_status']],
                ['Status Monitoring',         $quotaStatus['status_label']],
            ]
        );

        // Kirim alert jika kuota tidak cukup untuk besok atau status warning/critical/exhausted
        if (!$quotaStatus['is_sufficient_for_tomorrow'] || $quotaStatus['status'] !== 'safe') {
            $contextMsg = "Sync Broker Summary: {$success} emiten sukses, {$errors} error, {$totalRequests} request.";
            $notifyRes = $quotaNotifier->checkAndNotify($hit429, force: false, context: $contextMsg, hit401: $hit401);
            if ($notifyRes['notified']) {
                $ch = $notifyRes['channels'];
                $this->warn("📢 Notifikasi Alert Terkirim: Telegram=" . ($ch['telegram'] ? 'OK' : 'FAIL') . ", Email=" . ($ch['email'] ? 'OK' : 'FAIL') . ", Sistem=" . ($ch['system'] ? 'OK' : 'FAIL'));
            }
        }

        if ($kurang) {
            $this->warn('Belum lengkap: ' . implode(', ', $kurang));
            if ($terakhir) {
                $quotaNotifier->kabariBelumLengkap($kurang, $market);
            }
        }

        // Satu emiten yang galat tidak boleh menahan data emiten lain yang sudah masuk
        if ($inserted > 0 && $this->option('bangun-ulang')) {
            $this->call('terminal:build-data', ['--tab' => 'flow']);
        }

        return $errors > 0 || $hit401 || $hit429 || $kurang ? self::FAILURE : self::SUCCESS;
    }
}
