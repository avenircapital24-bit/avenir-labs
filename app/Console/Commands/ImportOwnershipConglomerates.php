<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ImportOwnershipConglomerates extends Command
{
    protected $signature = 'ownership:import-conglomerates {file? : Path to Master Konglomerasi XLSX} {--no-sync-json : Skip syncing latest ownership_data JSON}';
    protected $description = 'Import Master Konglomerasi Excel (122 grup, claims, universe) ke database dan sinkronkan ke JSON Ownership aktif';

    public function handle(): int
    {
        $file = $this->argument('file') ?: storage_path('app/public/ownership_master/Avenir_Master_Konglomerasi_TERINTEGRASI_RisetMendalam_15Nov2026.xlsx');
        if (!file_exists($file)) {
            $fallback = '/home/hasanarofid/Downloads/Avenir_Master_Konglomerasi_TERINTEGRASI_RisetMendalam_15Nov2026.xlsx';
            if (file_exists($fallback)) {
                $file = $fallback;
            } else {
                $this->error("File Excel tidak ditemukan: {$file}");
                return self::FAILURE;
            }
        }

        $script = base_path('scripts/parse_master_conglomerate_xlsx.py');
        $cmd = 'python3 ' . escapeshellarg($script) . ' ' . escapeshellarg($file);
        $raw = shell_exec($cmd);
        $parsed = json_decode((string) $raw, true);

        if (!$parsed || ($parsed['status'] ?? '') !== 'success') {
            $this->error('Gagal parsing file Master Konglomerasi Excel.');
            return self::FAILURE;
        }

        $groups = $parsed['groups'] ?? [];
        $claims = $parsed['claims'] ?? [];
        $universe = $parsed['universe'] ?? [];
        $now = now();

        DB::transaction(function () use ($groups, $claims, $universe, $now) {
            DB::table('ownership_conglomerate_groups')->delete();
            foreach (array_chunk($groups, 100) as $chunk) {
                $rows = array_map(fn ($g) => [
                    'group_code' => $g['group_code'],
                    'name' => $g['name'],
                    'category' => $g['category'] ?: null,
                    'ubo_identity' => $g['ubo_identity'] ?: null,
                    'audit_tier' => $g['audit_tier'] ?: null,
                    'audit_tier_label' => $g['audit_tier_label'] ?: null,
                    'audit_type' => $g['audit_type'] ?: null,
                    'anchor_ticker' => $g['anchor_ticker'] ?: null,
                    'chain_note' => $g['chain_note'] ?: null,
                    'source_url' => $g['source_url'] ?: null,
                    'review_date' => $g['review_date'] ?: null,
                    'priority' => $g['priority'] ?: null,
                    'alias_names' => json_encode($g['alias_names'] ?? []),
                    'core_tickers' => json_encode($g['core_tickers'] ?? []),
                    'other_tickers' => json_encode($g['other_tickers'] ?? []),
                    'created_at' => $now,
                    'updated_at' => $now,
                ], $chunk);
                DB::table('ownership_conglomerate_groups')->insert($rows);
            }

            DB::table('ownership_conglomerate_claims')->delete();
            foreach (array_chunk($claims, 100) as $chunk) {
                $rows = array_map(fn ($c) => [
                    'group_code' => $c['group_code'] ?: null,
                    'group_name' => $c['group_name'],
                    'ticker' => $c['ticker'],
                    'legal_holder' => $c['legal_holder'] ?: null,
                    'direct_pct' => $c['direct_pct'],
                    'snapshot_date' => $c['snapshot_date'] ?: null,
                    'relation_type' => $c['relation_type'] ?: null,
                    'audit_status' => $c['audit_status'] ?: null,
                    'chain_note' => $c['chain_note'] ?: null,
                    'source_sheet' => $c['source_sheet'] ?: null,
                    'source_url' => $c['source_url'] ?: null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ], $chunk);
                DB::table('ownership_conglomerate_claims')->insert($rows);
            }

            DB::table('ownership_conglomerate_universe')->delete();
            foreach (array_chunk($universe, 100) as $chunk) {
                $rows = array_map(fn ($u) => [
                    'ticker' => $u['ticker'],
                    'issuer_name' => $u['issuer_name'] ?: null,
                    'universe_status' => $u['universe_status'] ?: null,
                    'ultimate_group' => $u['ultimate_group'] ?: null,
                    'ubo_controller' => $u['ubo_controller'] ?: null,
                    'control_status' => $u['control_status'] ?: null,
                    'minority_groups' => $u['minority_groups'] ?: null,
                    'core_count' => $u['core_count'] ?? 0,
                    'other_count' => $u['other_count'] ?? 0,
                    'chain_note' => $u['chain_note'] ?: null,
                    'direct_holder' => $u['direct_holder'] ?: null,
                    'direct_pct' => $u['direct_pct'],
                    'is_delisted' => (bool) ($u['is_delisted'] ?? false),
                    'delisted_effective_date' => $u['delisted_effective_date'] ?: null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ], $chunk);
                DB::table('ownership_conglomerate_universe')->insert($rows);
            }
        });

        $this->info('Database imported: ' . count($groups) . ' groups, ' . count($claims) . ' claims, ' . count($universe) . ' universe.');

        if (!$this->option('no-sync-json')) {
            $this->syncToLatestJson($groups, $claims);
        }

        return self::SUCCESS;
    }

    protected function syncToLatestJson(array $groups, array $claims): void
    {
        $snapshots = DB::table('ownership_snapshots')
            ->whereNotNull('file_path')
            ->orderBy('period_date', 'desc')
            ->orderBy('id', 'desc')
            ->get();

        $targetPath = null;
        foreach ($snapshots as $snap) {
            if ($snap->file_path && Storage::disk('public')->exists($snap->file_path)) {
                $full = Storage::disk('public')->path($snap->file_path);
                if (@filesize($full) > 100) {
                    $targetPath = $full;
                    break;
                }
            }
        }

        if (!$targetPath) {
            $this->warn('Tidak ada file ownership_data_*.json aktif untuk disinkronkan.');
            return;
        }

        $coreData = json_decode(file_get_contents($targetPath), true);
        if (!is_array($coreData)) {
            $this->warn("Gagal membaca JSON {$targetPath}.");
            return;
        }

        $claimsByGroupCode = [];
        $claimsByGroupName = [];
        foreach ($claims as $c) {
            $item = [
                'ticker' => $c['ticker'],
                'legalHolder' => $c['legal_holder'],
                'pct' => $c['direct_pct'],
                'date' => $c['snapshot_date'],
                'relationType' => $c['relation_type'],
                'auditStatus' => $c['audit_status'],
                'chainNote' => $c['chain_note'],
                'sourceSheet' => $c['source_sheet'],
                'sourceUrl' => $c['source_url'],
            ];
            if (!empty($c['group_code'])) {
                $claimsByGroupCode[$c['group_code']][] = $item;
            }
            $claimsByGroupName[strtolower($c['group_name'])][] = $item;
        }

        $audits = $coreData['audits'] ?? [];
        $entities = $coreData['entities'] ?? [];
        $existingGroups = $coreData['groups'] ?? [];

        $newGroups = [];
        foreach ($groups as $g) {
            $name = $g['name'];
            $oldG = $existingGroups[$name] ?? [];
            $oldIssuersMap = [];
            foreach (($oldG['issuers'] ?? []) as $oi) {
                $tk = is_array($oi) ? ($oi['ticker'] ?? '') : $oi;
                if ($tk) {
                    $oldIssuersMap[$tk] = is_array($oi) ? $oi : ['ticker' => $tk];
                }
            }

            $allTickers = array_values(array_unique(array_merge($g['core_tickers'] ?? [], $g['other_tickers'] ?? [])));
            $issuers = [];
            foreach ($allTickers as $tkr) {
                $ek = 'E:' . $tkr;
                $aud = $audits[$ek] ?? [];
                $ent = $entities[$ek] ?? [];
                $oldI = $oldIssuersMap[$tkr] ?? [];
                $pct = $oldI['controllerPct'] ?? ($aud['top1'] ?? ($aud['controller']['pct'] ?? 0));
                $issuers[] = [
                    'key' => $ek,
                    'ticker' => $tkr,
                    'issuer' => $oldI['issuer'] ?? ($ent['label'] ?? $tkr),
                    'controllerPct' => is_numeric($pct) ? round((float) $pct, 2) : 0,
                    'controlLabel' => $oldI['controlLabel'] ?? ($aud['controlLabel'] ?? null),
                ];
            }

            $groupClaims = $claimsByGroupCode[$g['group_code']]
                ?? ($claimsByGroupName[strtolower($name)] ?? []);

            $rantai = array_values(array_filter($groupClaims, fn ($c) => ($c['sourceSheet'] ?? '') === '04 Chain & Cross'));
            $holdings = array_values(array_filter($groupClaims, fn ($c) => ($c['sourceSheet'] ?? '') !== '04 Chain & Cross'));

            $newGroups[$name] = [
                'id' => $g['group_code'],
                'label' => $name,
                'kategori' => $g['category'],
                'ubo' => $g['ubo_identity'],
                'tier' => $g['audit_tier'],
                'statusUbo' => $g['audit_tier_label'],
                'jenisUbo' => $g['audit_type'],
                'jangkar' => $g['anchor_ticker'],
                'prioritas' => $g['priority'],
                'catatanUbo' => $g['chain_note'],
                'sumberUbo' => $g['source_url'],
                'issuerCount' => count($issuers),
                'issuers' => $issuers,
                'claims' => $groupClaims,
                'holdings' => $holdings,
                'rantai' => $rantai,
                'totalPct' => round(array_sum(array_column($issuers, 'controllerPct')), 2),
            ];
        }

        $coreData['groups'] = $newGroups;

        $tmp = $targetPath . '.tmp_' . uniqid();
        file_put_contents($tmp, json_encode($coreData));
        @chmod($tmp, 0664);
        rename($tmp, $targetPath);

        $this->info('Synced ' . count($newGroups) . ' groups to ' . basename($targetPath));
    }
}

