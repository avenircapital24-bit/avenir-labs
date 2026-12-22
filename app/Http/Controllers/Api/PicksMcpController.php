<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\OrderDeskConfig;
use App\Models\OrderDeskOrder;
use App\Services\OrderDeskService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class PicksMcpController extends Controller
{
    private const TOOLS = [
        'get_picks_watchlist' => ['Baca Watchlist Trading per sesi. source=avenir (default, internal bukan DA) atau DA; section=senyap, hit, consensus atau audit (ticker wajib untuk audit).', ['date' => 'string', 'section' => 'string'], ['ticker' => 'string', 'source' => 'string']],
        'get_investing_watchlist' => ['Baca Watchlist Investing per sesi. source=avenir (default, snapshot internal bukan DA) atau DA. Tidak mengubah portofolio.', ['date' => 'string'], ['ticker' => 'string', 'source' => 'string']],
        'get_picks_portfolio' => ['Baca posisi, kas, NAV dan antrean sandbox Picks.', [], []],
        'get_picks_consensus_history' => ['Baca histori konsensus per periode, termasuk tanggal tanpa kandidat. dataset=archive atau reconstructed. Maksimal 10 sesi per halaman.', ['from' => 'string', 'to' => 'string', 'dataset' => 'string'], ['offset' => 'integer']],
        'queue_picks_decision' => ['Catat keputusan model tanpa fill.', [
            'decision_id' => 'string', 'signal' => 'string', 'date' => 'string', 'ticker' => 'string',
            'action' => 'string', 'target_weight' => 'number', 'reason' => 'string', 'reference_px' => 'number',
        ], ['entry_low' => 'number', 'entry_high' => 'number', 'sl' => 'number', 'tp' => 'number']],
        'confirm_picks_entry' => ['Konfirmasi entry atau tambah dari bukti OHLC resmi; bukan order broker.', ['decision_id' => 'string'], []],
    ];

    public function __construct(private OrderDeskService $desk) {}

    public function __invoke(Request $request)
    {
        $token = config('services.picks_mcp.token');
        PicksOAuthController::requireDemo($request);
        $staticTokenEnabled = is_string($token) && strlen($token) >= 32;
        abort_unless($staticTokenEnabled || PicksOAuthController::enabled(), 404);
        $bearer = (string) $request->bearerToken();
        $static = $staticTokenEnabled && hash_equals($token, $bearer);
        $grant = $static ? null : PicksOAuthController::accessGrant($bearer);
        if (!$static && $grant === null) {
            $challenge = PicksOAuthController::enabled() ? 'Bearer resource_metadata="'.PicksOAuthController::RESOURCE_METADATA.'"' : 'Bearer';
            return response()->json(['message' => 'Unauthenticated.'], 401, ['WWW-Authenticate' => $challenge]);
        }

        $id = $request->input('id');
        $method = $request->input('method');
        $reply = fn (array $body) => response()->json(['jsonrpc' => '2.0', 'id' => $id] + $body);
        if ($request->input('jsonrpc') !== '2.0' || !is_string($method)) {
            return $reply(['error' => ['code' => -32600, 'message' => 'Invalid Request']]);
        }
        if (!$request->exists('id')) {
            return response()->noContent(202);
        }

        $result = match ($method) {
            'initialize' => [
                'protocolVersion' => in_array($request->input('params.protocolVersion'), ['2025-03-26', '2025-06-18', '2025-11-25'], true)
                    ? $request->input('params.protocolVersion') : '2025-03-26',
                'capabilities' => ['tools' => (object) []],
                'serverInfo' => ['name' => 'avenir-picks-demo', 'version' => '1.2.0'],
            ],
            'ping' => (object) [],
            'tools/list' => ['tools' => $this->tools($grant)],
            'tools/call' => $this->call($request->input('params.name'), $request->input('params.arguments', []), $grant),
            default => null,
        };

        return $result === null ? $reply(['error' => ['code' => -32601, 'message' => 'Method not found']]) : $reply(['result' => $result]);
    }

    private function tools(?int $grant = null): array
    {
        $tools = [];
        foreach (self::TOOLS as $name => [$description, $required, $optional]) {
            if (!$this->toolAllowed($name, $grant)) {
                continue;
            }
            $properties = array_map(fn ($type) => ['type' => $type], $required + $optional);
            if (isset($properties['source'])) {
                $properties['source'] += ['enum' => ['avenir', 'DA'], 'default' => 'avenir'];
            }
            if (isset($properties['section'])) {
                $properties['section']['enum'] = ['senyap', 'hit', 'consensus', 'audit'];
            }
            if (isset($properties['dataset'])) {
                $properties['dataset']['enum'] = ['archive', 'reconstructed'];
            }
            $tools[] = compact('name', 'description') + ['inputSchema' => [
                'type' => 'object', 'properties' => (object) $properties,
                'required' => array_keys($required), 'additionalProperties' => false,
            ], 'annotations' => ['readOnlyHint' => str_starts_with($name, 'get_')]];
        }

        return $tools;
    }

    private function toolAllowed(string $name, ?int $grant): bool
    {
        return isset(self::TOOLS[$name]) && (str_starts_with($name, 'get_') || PicksOAuthController::canWrite($grant));
    }

    private function call(mixed $name, mixed $args, ?int $grant): array
    {
        try {
            $this->require(is_string($name) && isset(self::TOOLS[$name]) && is_array($args), 'Tool atau argumen tidak valid.');
            $this->require($this->toolAllowed($name, $grant), 'Operasi tulis MCP Picks belum diizinkan.');
            [, $required, $optional] = self::TOOLS[$name];
            $this->require(!array_diff_key($args, $required + $optional), 'Argumen tambahan tidak diizinkan.');
            Log::info('Picks MCP tool called', ['tool' => $name, 'grant_id' => $grant, 'auth' => $grant === null ? 'static' : 'oauth']);
            $result = match ($name) {
                'get_picks_watchlist' => $this->watchlist($args),
                'get_investing_watchlist' => $this->watchlist($args, investing: true),
                'get_picks_consensus_history' => $this->consensusHistory($args),
                'get_picks_portfolio' => $this->portfolio() + ['queue' => OrderDeskOrder::where('pf', 'picks')->where('status', 'antre')
                    ->orderBy('created_iso')->get()->map(fn ($order) => $this->format($order))->all()],
                'queue_picks_decision' => $this->queue($args, $grant),
                'confirm_picks_entry' => $this->confirm($args, $grant),
            };
        } catch (ValidationException $e) {
            return ['isError' => true, 'content' => [['type' => 'text', 'text' => $e->getMessage()]]];
        }

        return ['content' => [['type' => 'text', 'text' => json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)]]];
    }

    private function require(bool $condition, string $message): void
    {
        if (!$condition) {
            throw ValidationException::withMessages(['picks' => $message]);
        }
    }

    private function session(string $date): ?array
    {
        // ponytail: terima ekspor DA yang dipasang operator; ganti dengan ingestion resmi setelah kontrak DA tersedia.
        $path = storage_path("app/picks-da/{$date}.json");
        $data = is_file($path) ? json_decode(file_get_contents($path), true) : null;
        if (!is_array($data) || ($data['date'] ?? null) !== $date || ($data['source'] ?? null) !== 'DA'
            || !$this->timestamp($data['source_timestamp'] ?? null)
            || !is_string($data['source_ref'] ?? null) || trim($data['source_ref']) === '') {
            return null;
        }

        return $data;
    }

    private function timestamp(mixed $value): bool
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:\d{2})$/D', $value)
            && strtotime($value) !== false;
    }

    private function watchlist(array $args, bool $investing = false): array
    {
        $rules = ['date' => 'required|date_format:Y-m-d', 'ticker' => 'sometimes|string|regex:/^[A-Z0-9]{1,16}$/Di', 'source' => 'sometimes|in:DA,avenir'];
        if (!$investing) {
            $rules['section'] = 'required|in:senyap,hit,consensus,audit';
        }
        $data = Validator::make($args, $rules)->validate();
        $scope = $investing ? ['mode' => 'investing'] : ['mode' => 'trading', 'section' => $data['section']];
        if (($data['source'] ?? 'avenir') === 'avenir') {
            $this->require(($data['section'] ?? null) !== 'audit' || isset($data['ticker']), 'Audit memerlukan ticker.');
            return $this->avenirWatchlist($data, $scope, $investing);
        }
        $this->require(!in_array($data['section'] ?? null, ['consensus', 'audit'], true), 'Konsensus internal memerlukan source=avenir.');
        $session = $this->session($data['date']);
        $rows = $investing ? ($session['investing']['candidates'] ?? null) : ($session['sections'][$data['section']] ?? null);
        $provenance = $investing ? ($session['investing'] ?? []) : ($session ?? []);
        if (!is_array($rows) || !array_is_list($rows) || collect($rows)->contains(fn ($row) => !is_array($row)
            || !is_string($row['ticker'] ?? null) || !is_string($row['screener'] ?? null)
            || (!$investing && (!is_numeric($row['frequency'] ?? null) || !is_numeric($row['volume'] ?? null)
                || !is_string($row['volume_unit'] ?? null))))
            || ($provenance['date'] ?? null) !== $data['date'] || ($provenance['source'] ?? null) !== 'DA'
            || !$this->timestamp($provenance['source_timestamp'] ?? null)
            || !is_string($provenance['source_ref'] ?? null) || trim($provenance['source_ref']) === '') {
            return ['status' => 'unavailable', 'date' => $data['date'], 'source' => 'DA'] + $scope;
        }

        return ['status' => 'available', 'candidates' => array_values(array_filter($rows,
            fn ($row) => !isset($data['ticker']) || $row['ticker'] === strtoupper($data['ticker'])))]
            + $scope + array_intersect_key($provenance, array_flip(['date', 'source', 'source_timestamp', 'source_ref']));
    }

    private function avenirWatchlist(array $data, array $scope, bool $investing): array
    {
        $date = $data['date'];
        $origin = $investing ? 'demo' : config('services.picks_mcp.watchlist_origin', 'demo');
        $this->require(in_array($origin, ['demo', 'live_reference'], true), 'Konfigurasi sumber Watchlist tidak valid.');
        $base = ['date' => $date, 'source' => 'avenir', 'origin' => $origin, 'source_ref' => "picks-watchlist/{$origin}/{$date}.json", 'verified_for_order' => false] + $scope;
        $unavailable = ['status' => 'unavailable'] + $base;
        $dir = storage_path("app/picks-watchlist/{$origin}");
        $index = $this->readSmallJson($dir.'/index.json', 65536);
        $session = $this->readSmallJson($dir.'/'.$date.'.json', 4194304);
        if (($session['trade_date'] ?? null) !== $date || ($index['origin'] ?? null) !== $origin
            || !is_array($index['dates'] ?? null) || !in_array($date, $index['dates'], true) || ($session['provenance']['origin'] ?? null) !== $origin
            || !is_string($index['snapshot_id'] ?? null) || $index['snapshot_id'] !== ($session['provenance']['snapshot_id'] ?? null)) {
            return $unavailable + ['reason' => 'snapshot_missing_or_inconsistent'];
        }
        $base['provenance'] = $session['provenance'];
        $base['next_session'] = $session['next_session'] ?? null;
        $base['usable_for_sandbox_queue'] = !$investing && ($data['section'] ?? null) === 'consensus';
        $unavailable = ['status' => 'unavailable'] + $base;
        if (!$investing && $data['section'] === 'audit') {
            return $this->scoreAudit($session, strtoupper($data['ticker'])) + $base;
        }
        $matches = fn ($row) => !isset($data['ticker']) || $row['ticker'] === strtoupper($data['ticker']);
        if (!$investing && $data['section'] === 'consensus') {
            $groups = [];
            foreach (['active', 'active4', 'active3', 'removed'] as $group) {
                $rows = $session['consensus'][$group] ?? null;
                if (!is_array($rows) || !array_is_list($rows)) {
                    return $unavailable;
                }
                $groups[$group] = [];
                foreach ($rows as $row) {
                    if (!is_string($row['symbol'] ?? null)) {
                        return $unavailable;
                    }
                    $candidate = ['ticker' => $row['symbol']] + array_intersect_key($row, array_flip(['name', 'close', 'chg_1d', 'net_score', 'signal_date', 'entry_date', 'entry_price', 'entry_pending', 'entry_days', 'entry_ret', 'matched_screeners', 'warning_screeners', 'warning_count', 'levels']));
                    if ($matches($candidate)) {
                        $groups[$group][] = $candidate;
                    }
                }
            }
            return ['status' => 'available', 'candidates' => $groups['active'], 'consensus' => $groups, 'rules' => $session['consensus']['rules'] ?? null] + $base;
        }

        $sections = $session[$investing ? 'fundamental_sections' : 'sections'] ?? null;
        if (!is_array($sections) || !$sections) {
            return $unavailable + ['reason' => 'section_not_available'];
        }
        $candidates = $screeners = [];
        $hasStocks = false;
        foreach ($sections as $section) {
            $sectionId = $section['id'] ?? null;
            if (!$investing && $sectionId !== $data['section']) {
                continue;
            }
            if (!is_string($sectionId) || empty($section['screeners']) || !is_array($section['screeners'])) {
                return $unavailable;
            }
            foreach ($section['screeners'] as $screener) {
                if (!is_string($screener['name'] ?? null) || !is_array($screener['stocks'] ?? null) || !array_is_list($screener['stocks'])) {
                    return $unavailable;
                }
                $meta = ['section' => $sectionId, 'screener' => $screener['name'], 'is_warning' => !empty($screener['is_warning']) || ($section['badge'] ?? '') === 'hindari'];
                $screeners[] = $meta;
                foreach ($screener['stocks'] as $stock) {
                    $hasStocks = true;
                    if (!is_string($stock['symbol'] ?? null) || ($stock['trade_date'] ?? null) !== $date) {
                        return $unavailable;
                    }
                    $candidate = ['ticker' => $stock['symbol']] + $meta + array_intersect_key($stock, array_flip(['name', 'close', 'chg_1d', 'net_score', 'freqr', 'volr20', 'bidof', 'rngPct', 'value', 'trade_date', 'signal_date', 'signal_age', 'roe', 'roic', 'per', 'pbv', 'der', 'eps_yoy', 'eps_cagr3', 'rev_yoy', 'npm', 'ev_ebit', 'cash_conv', 'period', 'confirmations']));
                    if ($matches($candidate)) {
                        $candidates[] = $candidate;
                    }
                }
            }
        }
        if (!$screeners) {
            return $unavailable;
        }
        // ponytail: Investing snapshot prices can be refreshed independently of screening. Expose screening date only when producer records it.
        if ($investing) {
            $base['fundamental_calculation_date'] = null;
            if (!$hasStocks) {
                return $unavailable;
            }
        }
        return ['status' => 'available', 'candidates' => $candidates, 'screeners' => $screeners] + $base;
    }

    private function readSmallJson(string $path, int $limit): ?array
    {
        $raw = is_file($path) ? file_get_contents($path, false, null, 0, $limit + 1) : false;
        $data = is_string($raw) && strlen($raw) <= $limit ? json_decode($raw, true) : null;
        return is_array($data) ? $data : null;
    }

    private function consensusHistory(array $args): array
    {
        $d = Validator::make($args, ['from' => 'required|date_format:Y-m-d', 'to' => 'required|date_format:Y-m-d|after_or_equal:from',
            'dataset' => 'required|in:archive,reconstructed', 'offset' => 'sometimes|integer|min:0|max:10000'])->validate();
        $origin = $d['dataset'] === 'reconstructed' ? 'reconstructed' : config('services.picks_mcp.watchlist_origin', 'demo');
        $this->require(in_array($origin, ['demo', 'live_reference', 'reconstructed'], true), 'Sumber histori tidak valid.');
        $dir = storage_path("app/picks-watchlist/{$origin}");
        $index = $this->readSmallJson($dir.'/index.json', 65536);
        $base = ['dataset' => $d['dataset'], 'origin' => $origin, 'verified_for_order' => false, 'from' => $d['from'], 'to' => $d['to']];
        if (!is_array($index['dates'] ?? null) || ($index['origin'] ?? null) !== $origin) return ['status' => 'unavailable'] + $base;
        $dates = $index['dates'];
        $archived = $d['dataset'] === 'archive' && is_dir($dir.'/archive');
        if ($archived) {
            $dates = array_map(fn ($path) => basename($path, '.json'), glob($dir.'/archive/????-??-??.json') ?: []);
        }
        sort($dates);
        $selected = array_values(array_filter($dates, fn ($date) => $date >= $d['from'] && $date <= $d['to']));
        $offset = (int) ($d['offset'] ?? 0);
        $sessions = [];
        foreach (array_slice($selected, $offset, 10) as $date) {
            if (!is_string($date) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date)) return ['status' => 'unavailable'] + $base;
            $session = $this->readSmallJson($dir.($archived ? '/archive/' : '/').$date.'.json', 4194304);
            if (($session['trade_date'] ?? null) !== $date || ($session['provenance']['origin'] ?? null) !== $origin
                || (!$archived && ($session['provenance']['snapshot_id'] ?? null) !== ($index['snapshot_id'] ?? null))) return ['status' => 'unavailable', 'reason' => 'snapshot_missing_or_inconsistent'] + $base;
            $cards = [];
            foreach (['active4', 'active3', 'removed'] as $group) {
                if (!is_array($session['consensus'][$group] ?? null)) return ['status' => 'unavailable'] + $base;
                foreach ($session['consensus'][$group] as $row) {
                    $cards[] = ['ticker' => $row['symbol'], 'group' => $group] + array_intersect_key($row, array_flip(['close', 'net_score', 'matched_screeners', 'warning_screeners', 'warning_count']));
                }
            }
            $sessions[] = ['date' => $date, 'candidates' => $cards, 'provenance' => $session['provenance']];
        }
        return ['status' => 'available', 'available_from' => $dates[0] ?? null, 'available_to' => end($dates) ?: null,
            'available_sessions' => count($dates), 'matching_sessions' => count($selected), 'sessions' => $sessions,
            'snapshot_id' => $archived ? null : $index['snapshot_id'], 'provenance' => $index['provenance'] ?? null,
            'next_offset' => $offset + 10 < count($selected) ? $offset + 10 : null] + $base;
    }

    private function scoreAudit(array $session, string $ticker): array
    {
        $positive = $warning = $scores = [];
        $bidof = null;
        foreach ($session['sections'] ?? [] as $section) {
            foreach ($section['screeners'] ?? [] as $screener) {
                foreach ($screener['stocks'] ?? [] as $stock) {
                    if (($stock['symbol'] ?? null) !== $ticker || ($stock['trade_date'] ?? null) !== $session['trade_date']) continue;
                    $bidof = $stock['bidof'] ?? null;
                    if (isset($stock['net_score'])) $scores[] = $stock['net_score'];
                    if (in_array($section['id'], ['senyap', 'baru'], true) || ($screener['long_signals'] ?? false) && ($stock['signal_date'] ?? null) !== $session['trade_date']) continue;
                    if (($section['badge'] ?? null) === 'hindari') $warning[] = $screener['name'];
                    else $positive[] = $screener['name'];
                }
            }
        }
        $membership = 'not_listed';
        foreach (['active4', 'active3', 'removed'] as $group) {
            foreach ($session['consensus'][$group] ?? [] as $card) {
                if ($card['symbol'] !== $ticker) continue;
                $membership = $group;
                $scores[] = $card['net_score'];
                $positive = $card['matched_screeners'] ?? $positive;
                $warning = $card['warning_screeners'] ?? $warning;
            }
        }
        $scores = array_values(array_unique($scores));
        $score = count($scores) === 1 ? (int) $scores[0] : null;
        return ['status' => $score === null ? 'unavailable' : 'available', 'ticker' => $ticker, 'net_score' => $score,
            'positive_count' => count($positive), 'warning_count' => count($warning), 'positive_screeners' => $positive, 'warning_screeners' => $warning,
            'contributions_match' => $score !== null && $score === count($positive) - count($warning), 'bid_offer' => $bidof,
            'membership' => $membership, 'membership_reason' => match (true) {
                $score === null => 'score_not_available_or_inconsistent',
                $membership !== 'not_listed' => 'stored_consensus_group',
                $score < 3 => 'below_minimum_score',
                default => 'not_listed_filter_or_rank_not_recorded',
            }, 'rules' => $session['consensus']['rules'] ?? null];
    }

    private function portfolio(): array
    {
        $this->require(OrderDeskConfig::where('pf', 'picks')->whereNotNull('seed')->exists(), 'Seed Picks demo belum tersedia.');
        $this->require(!empty($this->desk->loadUni()['days']), 'Data valuasi Picks belum tersedia.');

        return $this->desk->computePortfolio('picks');
    }

    private function format(OrderDeskOrder $order): array
    {
        return $this->desk->formatOrder($order) + ['decision' => $order->picks_evidence];
    }

    private function queue(array $args, int $grant): array
    {
        $d = Validator::make($args, [
            'decision_id' => 'required|string|regex:/^[a-zA-Z0-9_-]{1,37}$/D', 'signal' => 'required|date_format:Y-m-d',
            'date' => 'required|date_format:Y-m-d|after:signal', 'ticker' => 'required|string|regex:/^[A-Z0-9]{1,16}$/Di',
            'action' => 'required|in:buy,add,trim,sell', 'target_weight' => 'required|numeric|between:0,100',
            'reason' => 'required|string|max:120', 'reference_px' => 'required|numeric|between:0.01,999999999',
            'entry_low' => 'sometimes|numeric|between:0.01,999999999', 'entry_high' => 'sometimes|numeric|between:0.01,999999999',
            'sl' => 'sometimes|numeric|between:0.01,999999999', 'tp' => 'sometimes|numeric|between:0.01,999999999',
        ])->validate();
        $d['ticker'] = strtoupper($d['ticker']);
        $buy = in_array($d['action'], ['buy', 'add'], true);
        $id = 'bp_'.$d['decision_id'];

        return DB::transaction(function () use ($d, $buy, $id, $grant) {
            $this->lockPortfolio();
            $existing = OrderDeskOrder::find($id);
            if ($existing) {
                $this->require($existing->src === 'mcp:picks' && ($existing->picks_evidence['plan'] ?? null) == $d, 'decision_id sudah dipakai untuk rencana berbeda.');
                return $this->format($existing);
            }
            $today = now('Asia/Jakarta')->toDateString();
            $this->require($d['signal'] <= $today && $d['date'] >= $today, 'Tanggal sinyal atau rencana tidak valid.');
            $reference = $this->avenirWatchlist(['date' => $d['signal'], 'section' => 'consensus', 'ticker' => $d['ticker']], ['section' => 'consensus'], false);
            $candidate = $reference['candidates'][0] ?? null;
            if ($buy) {
                $this->require($candidate !== null && (float) $candidate['close'] === (float) $d['reference_px'], 'Referensi kandidat atau harga sinyal tidak cocok dengan snapshot konsensus.');
                $this->require(($reference['next_session'] ?? null) === $d['date'], 'Tanggal entry harus sesi berikutnya dari sinyal.');
                $this->require(now('Asia/Jakarta')->lt(CarbonImmutable::parse($d['date'].' 09:00:00', 'Asia/Jakarta')), 'Rencana entry harus dicatat sebelum pembukaan sesi.');
            }
            $this->require(!$buy || (isset($d['entry_low'], $d['entry_high'], $d['sl'], $d['tp'])
                && $d['sl'] < $d['entry_low'] && $d['entry_low'] <= $d['entry_high'] && $d['entry_high'] < $d['tp']), 'Zona entry, SL, atau TP tidak valid.');
            $this->require(!empty($this->desk->loadUni()['e'][$d['ticker']]), 'Ticker tidak tersedia pada universe demo.');
            $this->require(!OrderDeskOrder::where('pf', 'picks')->where('s', $d['ticker'])->where('status', 'antre')->exists(), 'Ticker sudah memiliki keputusan antre.');
            $p = $this->portfolio();
            $held = (int) (collect($p['holdings'])->firstWhere('s', $d['ticker'])['lot'] ?? 0);
            $this->require($d['action'] === 'buy' ? $held === 0 : $held > 0, 'Aksi tidak sesuai posisi saat ini.');
            $this->require($d['action'] === 'sell' ? (float) $d['target_weight'] === 0.0
                : $d['target_weight'] > 0 && $d['target_weight'] <= $p['cap'], 'Bobot target tidak valid.');
            $px = round((float) ($buy ? $d['entry_high'] : $d['reference_px']), 2);
            $this->require($this->desk->isValidBeiTick($px) && (!$buy || $this->desk->isValidBeiTick((float) $d['entry_low'])), 'Harga rencana tidak mengikuti fraksi BEI.');
            $target = (int) floor($p['nav'] * $d['target_weight'] / 100 / ($px * 100));
            $lot = $buy ? $target - $held : $held - $target;
            $this->require($lot > 0 && (!$buy || $lot * $px * 100 * (1 + $p['buyFee'] / 100) <= $p['freeCash']), 'Lot atau kas bebas tidak mencukupi.');
            $order = new OrderDeskOrder([
                'id' => $id, 'pf' => 'picks', 'side' => $buy ? 'B' : 'S', 's' => $d['ticker'], 'type' => 'limit',
                'px' => $px, 'lot' => $lot, 'sl' => $d['sl'] ?? null, 'tp' => $d['tp'] ?? null, 'date' => $d['date'],
                'signal' => $d['signal'], 'src' => 'mcp:picks', 'note' => $d['reason'], 'status' => 'antre',
                'created_iso' => now('Asia/Jakarta')->toIso8601String(),
            ]);
            $order->picks_evidence = ['plan' => $d, 'grant_id' => $grant, 'signal_reference' => $reference['provenance'] ?? null, 'signal_candidate' => $candidate];
            $order->save();

            return $this->format($order);
        });
    }

    private function lockPortfolio(): void
    {
        $this->require(OrderDeskConfig::where('pf', 'picks')->whereNotNull('seed')->lockForUpdate()->first() !== null, 'Seed Picks demo belum tersedia.');
    }

    private function confirm(array $args, int $grant): array
    {
        $d = Validator::make($args, ['decision_id' => 'required|string|regex:/^[a-zA-Z0-9_-]{1,37}$/D'])->validate();

        return DB::transaction(function () use ($d, $grant) {
            $this->lockPortfolio();
            $order = OrderDeskOrder::where('pf', 'picks')->where('src', 'mcp:picks')->lockForUpdate()->find('bp_'.$d['decision_id']);
            $this->require($order !== null, 'Keputusan Baskara tidak ditemukan.');
            if ($order->status === 'isi') {
                return $this->format($order);
            }
            $this->require($order->side === 'B' && $order->status === 'antre', 'Hanya entry beli antre yang dapat dikonfirmasi.');
            $session = $this->session((string) $order->date);
            $bar = $session['ohlc'][$order->s] ?? null;
            $plan = $order->picks_evidence['plan'];
            $reason = 'Data DA sesi berikutnya belum tersedia.';
            $px = null;
            if (($session['previous_session'] ?? null) === $order->signal && is_array($bar) && ($bar['final'] ?? null) === true
                && $this->timestamp($bar['open_timestamp'] ?? null)
                && CarbonImmutable::parse($bar['open_timestamp'])->setTimezone('Asia/Jakarta')->toDateString() === $order->date
                && strtotime($bar['open_timestamp']) > strtotime($order->created_iso)
                && strtotime($session['source_timestamp']) >= strtotime($bar['open_timestamp'])
                && strtotime($session['source_timestamp']) <= now()->timestamp) {
                [$px, $reason] = self::entryPrice($plan, $bar);
            }
            $evidence = ['reason' => $reason, 'checked_at' => now()->toIso8601String(), 'actor' => 'baskara', 'grant_id' => $grant, 'date' => $order->date,
                'source' => $session['source'] ?? null, 'source_timestamp' => $session['source_timestamp'] ?? null,
                'source_ref' => $session['source_ref'] ?? null, 'ohlc' => $bar];
            if ($px !== null) {
                $this->require($this->desk->isValidBeiTick($px), 'Harga resmi tidak mengikuti fraksi BEI.');
                $portfolio = $this->portfolio();
                $this->require($order->lot * 100 * $px * (1 + $portfolio['buyFee'] / 100) <= $portfolio['cash'], 'Kas tidak cukup untuk konfirmasi.');
                $order->status = 'isi';
                $order->fill_px = $px;
                $order->fill_lot = $order->lot;
                $order->fill_date = $order->date;
            }
            $order->picks_evidence = array_replace($order->picks_evidence, ['fill_check' => $evidence]);
            $order->save();

            return $this->format($order);
        });
    }

    public static function entryPrice(array $plan, array $bar): array
    {
        foreach (['open', 'low', 'high', 'close'] as $key) {
            if (!isset($bar[$key]) || !is_numeric($bar[$key]) || !is_finite((float) $bar[$key]) || $bar[$key] <= 0) {
                return [null, 'OHLC tidak lengkap.'];
            }
        }
        $open = (float) $bar['open'];
        if ($bar['low'] > min($open, $bar['close']) || $bar['high'] < max($open, $bar['close'])
            || $open < $plan['entry_low'] || $bar['low'] <= $plan['sl'] || $bar['high'] >= $plan['tp']) {
            return [null, 'Gap melewati zona, OHLC tidak valid, atau urutan entry dan SL/TP tidak pasti.'];
        }
        if ($open <= $plan['entry_high']) {
            return [$open, 'Open masuk zona entry.'];
        }
        if ($bar['low'] <= $plan['entry_high']) {
            return [(float) $plan['entry_high'], 'Low menyentuh batas atas zona entry.'];
        }

        return [null, 'Zona entry belum tersentuh.'];
    }
}