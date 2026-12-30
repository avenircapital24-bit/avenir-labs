<?php

namespace App\Http\Controllers;

use App\Models\MacroCalendar;
use App\Models\MacroSeries;
use App\Services\Makro\Domestik;
use App\Services\Makro\Internasional;
use App\Services\Makro\Kesegaran;
use App\Services\Makro\Penyegar;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class DashboardMakroController extends Controller
{
    public function domestik(Request $request): Response
    {
        return $this->halaman($request, 'domestik', 'Domestik Makro | Avenir Research');
    }

    public function global(Request $request): Response
    {
        return $this->halaman($request, 'global', 'Global Macro Monitor | Avenir Research');
    }

    private function halaman(Request $request, string $wilayah, string $judulLama): Response
    {
        // ?lama=1 membuka halaman sebelumnya, untuk membandingkan atau bila versi baru bermasalah.
        if ($request->boolean('lama')) {
            return Inertia::render('DashboardMakro/Show', [
                'title' => $judulLama,
                'iframeSrc' => route('dashboard-makro.raw.'.$wilayah),
            ]);
        }

        return Inertia::render('V2/DataMakro', ['wilayah' => $wilayah]);
    }

    /** Isi halaman: riwayat dari resources/data-makro yang disambung dan dihitung ulang dengan macro_series, dan nilai terbarunya. */
    public function data(string $wilayah): JsonResponse
    {
        $berkas = resource_path("data-makro/{$wilayah}.json");
        abort_unless(is_file($berkas), 404);
        Penyegar::bilaPerlu();
        $live = $this->buildMacroPayload();
        unset($live['history']);

        return response()->json([
            'statis' => $wilayah === 'domestik' ? Domestik::isi() : Internasional::isi(),
            'live' => $live,
        ], 200, [], JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
    }

    public function rawDomestik(): HttpResponse
    {
        $stockLogos = [];
        try {
            $stockLogos = DB::table('master_stocks')
                ->whereNotNull('logo_url')
                ->pluck('logo_url', 'code')
                ->toArray();
        } catch (\Throwable $e) {
            // Fallback gracefully if table is unavailable
        }

        $latestBrief = null;
        try {
            $latestBrief = DB::table('desk_briefs')
                ->where('is_published', 1)
                ->orderByDesc('id')
                ->first();
            if (!$latestBrief) {
                $latestBrief = DB::table('desk_briefs')->orderByDesc('id')->first();
            }
        } catch (\Throwable $e) {
            // Fallback gracefully if table is unavailable
        }

        $logosJson = json_encode($stockLogos, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '{}';
        $briefJson = json_encode($latestBrief, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: 'null';
        $macroJson = json_encode($this->buildMacroPayload(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '{}';

        $injectScript = <<<HTML
<script>
window.__AVENIR_STOCK_LOGOS__ = {$logosJson};
window.__AVENIR_LATEST_BRIEF__ = {$briefJson};
window.__AVENIR_MACRO_DATA__ = {$macroJson};
window.getEmitenLogo = function(symbol) {
    var sym = String(symbol || '').trim().toUpperCase();
    if (!sym) return '';
    return window.__AVENIR_STOCK_LOGOS__[sym] || ('https://assets.stockbit.com/logos/companies/' + sym + '.png');
};
(function() {
    var STATIC_SEL = '#pasar, #brief-ringkasan, .pssub, .ps-asof, .suite-desk > .wrap > .phead, .hero.dh';
    var notifyParent = function(id) {
        try {
            var navEl = document.querySelector('.dmw > .dmhead, .dmw > .dmnav');
            var topH = 110;
            var dmw = document.getElementById('dmw');
            if (dmw) {
                var nav = dmw.querySelector('.dmnav');
                if (nav) {
                    var rect = nav.getBoundingClientRect();
                    topH = Math.ceil(rect.bottom + 8);
                }
            }
            window.parent.postMessage({
                type: 'dm-tab-change',
                tab: id || 'dm-makro',
                headerHeight: topH
            }, '*');
        } catch (e) {}
    };

    var apply = function(id) {
        var isPasar = id === 'pasar';
        document.querySelectorAll(STATIC_SEL).forEach(function(el) {
            el.style.setProperty('display', 'none', 'important');
        });
        document.querySelectorAll('.dmw > .sec').forEach(function(el) {
            if (isPasar) {
                el.style.setProperty('display', 'none', 'important');
            } else {
                el.style.removeProperty('display');
            }
        });
        notifyParent(id);
    };

    window.addEventListener('dmtab', function(e) { apply(e.detail); });
    window.addEventListener('message', function(e) {
        if (e.data && e.data.type === 'dm-select-tab' && window.dmTab) {
            window.dmTab(e.data.tab, 1);
        }
    });
    document.addEventListener('DOMContentLoaded', function() {
        setTimeout(function() { apply(window.dmCur || 'dm-makro'); }, 0);
    });
})();
</script>
HTML;
        $injectScript .= $this->buildDomestikLiveScript();

        return $this->serveRawHtml(resource_path('views/dashboard-makro/domestik.html'), $injectScript);
    }

    public function liveData(): JsonResponse
    {
        return response()->json($this->buildMacroPayload());
    }

    private function buildMacroPayload(): array
    {
        $seriesRows = collect();
        $calendars = collect();

        try {
            $seriesRows = MacroSeries::query()
                ->orderByDesc('as_of_date')
                ->orderByDesc('id')
                ->get();
            $calendars = MacroCalendar::query()
                ->orderBy('event_date')
                ->get();
        } catch (\Throwable $e) {
            // Table might not exist yet prior to migration
        }

        [$kini, $sehat] = [now('Asia/Jakarta')->toDateString(), Kesegaran::sehat()];
        $latest = $seriesRows->unique('series_key')->mapWithKeys(function (MacroSeries $s) use ($kini, $sehat) {
            $isAvailable = $s->status !== 'unavailable' && $s->value !== null;
            return [
                $s->series_key => [
                    'series_key' => $s->series_key,
                    'label' => $s->label,
                    'region' => $s->region,
                    'frequency' => $s->frequency,
                    'unit' => $s->unit,
                    'period_label' => $s->period_label,
                    'as_of_date' => $s->as_of_date?->format('Y-m-d'),
                    'value' => $isAvailable ? $s->value : null,
                    'previous_value' => $isAvailable ? $s->previous_value : null,
                    'source' => $s->source,
                    'notes' => $isAvailable ? $s->notes : null,
                    'status' => $isAvailable ? $s->status : 'unavailable',
                    'is_optional' => (bool) $s->is_optional,
                    'lama' => $isAvailable && $s->as_of_date && Kesegaran::lama($s->series_key, (string) $s->frequency, $s->as_of_date->format('Y-m-d'), (string) $s->source, $kini, $sehat),
                    'display_value' => $isAvailable ? ($s->value . ' ' . $s->unit) : 'Data belum tersedia',
                ],
            ];
        })->all();

        $history = $seriesRows
            ->where('status', '!=', 'unavailable')
            ->whereNotNull('value')
            ->whereNotNull('as_of_date')
            ->groupBy('series_key')
            ->map(fn ($items) => $items->sortBy('as_of_date')->values()->map(fn (MacroSeries $r) => [
                'date' => $r->as_of_date->format('Y-m-d'),
                'value' => $r->value,
            ])->all())
            ->all();

        return [
            'series' => $latest,
            'history' => $history,
            'calendar' => $calendars->map(fn (MacroCalendar $c) => [
                'id' => $c->id,
                'region' => $c->region,
                'event_date' => $c->event_date?->format('Y-m-d'),
                'time_wib' => $c->time_wib,
                'event_name' => $c->event_name,
                'period_label' => $c->period_label,
                'impact' => $c->impact,
                'actual' => $c->actual,
                'forecast' => $c->forecast,
                'previous' => $c->previous,
                'source' => $c->source,
            ])->values()->all(),
        ];
    }

    public function rawGlobal(): HttpResponse
    {
        $macroJson = json_encode($this->buildMacroPayload(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '{}';
        $injectScript = "<script>window.__AVENIR_MACRO_DATA__ = {$macroJson};</script>" . $this->buildGlobalLiveScript();
        return $this->serveRawHtml(resource_path('views/dashboard-makro/global.html'), $injectScript);
    }

    private function buildDomestikLiveScript(): string
    {
        return <<<'HTML'
<script>
(function() {
    var fmtNum = function(v, d) {
        if (v === null || v === undefined || isNaN(Number(v))) return 'Data belum tersedia';
        return Number(v).toLocaleString('id-ID', { minimumFractionDigits: d, maximumFractionDigits: d });
    };
    var esc = function(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function(c) {
            return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c];
        });
    };

    var bindDomestik = function() {
        var data = window.__AVENIR_MACRO_DATA__ || {};
        var ser = data.series || {};
        var cal = data.calendar || [];
        var getS = function(k) { return ser[k] || null; };
        var isLive = function(s) { return s && s.status !== 'unavailable' && s.value !== null && s.value !== undefined; };

        // 1. Tab Ringkasan (#dm-makro -> #dmk & #dmread)
        var dmk = document.getElementById('dmk');
        if (dmk) {
            var kpiDefs = [
                { key: 'bi_rate', title: 'BI Rate', dec: 2, unit: '%' },
                { key: 'cpi_yoy', title: 'Inflasi YoY', dec: 2, unit: '%' },
                { key: 'gdp_yoy', title: 'PDB YoY', dec: 2, unit: '%' },
                { key: 'usdidr', title: 'USD/IDR', dec: 0, unit: '' },
                { key: 'sbn_10y', title: 'SBN 10Y', dec: 2, unit: '%' },
                { key: 'cadangan_devisa', title: 'Cadangan devisa (US$ miliar)', dec: 1, unit: '' }
            ];
            dmk.innerHTML = kpiDefs.map(function(def) {
                var s = getS(def.key);
                var ok = isLive(s);
                var valHtml = ok
                    ? esc(fmtNum(s.value, def.dec) + (def.unit || ''))
                    : '<span style="font-size:13px;color:#e9b44c;font-weight:600">Data belum tersedia</span>';
                var sub = ok
                    ? esc((s.period_label || s.as_of_date || '-') + (s.source ? ' · ' + s.source : ''))
                    : '<span style="color:#8da79a">Menunggu input / sumber resmi</span>';
                return '<div class="kpi"><div class="k">' + esc(def.title) + '</div><div class="v">' + valHtml + '</div><div class="s"><span class="mu">' + sub + '</span></div></div>';
            }).join('');
        }

        // Update subheader tanggal di #dm-makro jika ada
        var dmMakro = document.getElementById('dm-makro');
        if (dmMakro) {
            var oldMeta = document.getElementById('avLiveMetaBar');
            if (!oldMeta) {
                oldMeta = document.createElement('div');
                oldMeta.id = 'avLiveMetaBar';
                oldMeta.style.cssText = 'margin:4px 0 12px;font-size:12px;color:#8da79a;';
                var h2 = dmMakro.querySelector('h2');
                if (h2 && h2.nextSibling) dmMakro.insertBefore(oldMeta, h2.nextSibling);
            }
            var usd = getS('usdidr'), sbn10 = getS('sbn_10y'), bi = getS('bi_rate');
            var parts = [];
            if (isLive(usd)) parts.push('USD/IDR: ' + (usd.as_of_date || '-') + ' (' + (usd.source || 'API') + ')');
            if (isLive(sbn10)) parts.push('SBN 10Y: ' + (sbn10.as_of_date || '-') + ' (' + (sbn10.source || 'API') + ')');
            if (isLive(bi)) parts.push('BI Rate: ' + (bi.period_label || bi.as_of_date || '-'));
            oldMeta.textContent = parts.length ? ('Sumber Live & Manual Admin · ' + parts.join(' · ')) : 'Sumber Live & Manual Admin';
        }

        // 2. Tab Indikator Ekonomi (#dm-ind -> #dmboard)
        var dmboard = document.getElementById('dmboard');
        if (dmboard) {
            var indKeys = ['bi_rate', 'cpi_yoy', 'gdp_yoy', 'ikk', 'retail_sales', 'credit_growth', 'current_account', 'pmi_manufaktur', 'trade_balance', 'cadangan_devisa'];
            var rowsHtml = indKeys.map(function(k) {
                var s = getS(k);
                var label = s ? s.label : k;
                if (!isLive(s)) {
                    return '<tr><td>' + esc(label) + '<span class="e">Manual Admin</span></td><td colspan="4" style="color:#e9b44c">Data belum tersedia</td></tr>';
                }
                var dec = (s.unit === 'IDR') ? 0 : 2;
                var prevStr = (s.previous_value !== null && s.previous_value !== undefined) ? (fmtNum(s.previous_value, dec) + (s.unit === '%' ? '%' : '')) : '—';
                var chg = (s.previous_value !== null && s.previous_value !== undefined) ? (s.value - s.previous_value) : null;
                var chgStr = chg === null ? '—' : ((chg > 0 ? '+' : chg < 0 ? '−' : '') + fmtNum(Math.abs(chg), dec));
                return '<tr><td>' + esc(s.label) + '<span class="e">' + esc(s.source || '-') + '</span></td>'
                    + '<td><b>' + esc(fmtNum(s.value, dec) + (s.unit === '%' ? '%' : ' ' + s.unit)) + '</b></td>'
                    + '<td>' + esc(prevStr) + '</td>'
                    + '<td>' + esc(chgStr) + '</td>'
                    + '<td class="pd">' + esc(s.period_label || s.as_of_date || '-') + '</td></tr>';
            }).join('');
            dmboard.innerHTML = '<tr><th>Indikator</th><th>Terakhir</th><th>Sebelumnya</th><th>Perubahan</th><th>Periode</th></tr>' + rowsHtml;
        }

        // 3. Tab Konsensus (#dm-kons -> #dmkt)
        var dmkt = document.getElementById('dmkt');
        if (dmkt) {
            var domCal = cal.filter(function(c) { return !c.region || c.region === 'domestik'; });
            if (domCal.length === 0) {
                dmkt.innerHTML = '<tr><th>Rilis</th><th>Jadwal (WIB)</th><th>Konsensus</th><th>Sebelumnya</th><th>Aktual &amp; Sumber</th></tr>'
                    + '<tr><td colspan="5" style="text-align:center;color:#e9b44c;padding:16px">Data belum tersedia — isi jadwal Catalyst Calendar di Admin &rarr; Data Makro</td></tr>';
            } else {
                dmkt.innerHTML = '<tr><th>Rilis</th><th>Jadwal (WIB)</th><th>Konsensus</th><th>Sebelumnya</th><th>Aktual &amp; Sumber</th></tr>'
                    + domCal.map(function(c) {
                        var sch = (c.event_date || '-') + (c.time_wib ? ' · ' + c.time_wib + ' WIB' : '');
                        return '<tr><td>' + esc(c.event_name) + (c.period_label ? '<span class="e">' + esc(c.period_label) + '</span>' : '') + '</td>'
                            + '<td>' + esc(sch) + '</td>'
                            + '<td>' + esc(c.forecast || '—') + '</td>'
                            + '<td>' + esc(c.previous || '—') + '</td>'
                            + '<td>' + esc(c.actual || 'Belum terbit') + '<span class="e">' + esc(c.source || '-') + '</span></td></tr>';
                    }).join('');
            }
        }

        // 4. Tab Obligasi (#dm-obl -> #dmcvs, #dmcds, #dmcdss)
        var dmcvs = document.getElementById('dmcvs');
        if (dmcvs) {
            var s2 = getS('sbn_2y'), s5 = getS('sbn_5y'), s10 = getS('sbn_10y'), ind = getS('indonia');
            var cards = [
                { title: 'SBN 2 Tahun', s: s2 },
                { title: 'SBN 5 Tahun', s: s5 },
                { title: 'SBN 10 Tahun', s: s10 },
                { title: 'INDONIA', s: ind }
            ];
            dmcvs.innerHTML = cards.map(function(c) {
                var ok = isLive(c.s);
                var val = ok ? fmtNum(c.s.value, 2) + (c.s.unit || '%') : 'Data belum tersedia';
                var meta = ok ? ((c.s.as_of_date || '-') + ' · ' + (c.s.source || 'API')) : 'Sumber belum stabil';
                return '<div class="st"><div class="k">' + esc(c.title) + '</div><div class="n" style="' + (ok ? '' : 'color:#e9b44c;font-size:13px') + '">' + esc(val) + '</div><div class="k">' + esc(meta) + '</div></div>';
            }).join('');
        }

        var cds = getS('cds_5y');
        var dmcds = document.getElementById('dmcds');
        var dmcdss = document.getElementById('dmcdss');
        if (dmcdss) {
            if (!isLive(cds)) {
                if (dmcds && dmcds.parentElement) {
                    dmcds.style.display = 'none';
                    var msgEl = document.getElementById('avCdsUnavailable');
                    if (!msgEl) {
                        msgEl = document.createElement('div');
                        msgEl.id = 'avCdsUnavailable';
                        msgEl.style.cssText = 'padding:32px 16px;text-align:center;border:1px dashed rgba(233,180,76,0.35);border-radius:10px;color:#e9b44c;font-size:13px;';
                        msgEl.textContent = 'CDS Indonesia 5 Tahun: Data belum tersedia (menunggu sumber API stabil)';
                        dmcds.parentElement.appendChild(msgEl);
                    }
                }
                dmcdss.innerHTML = '<div class="st"><div class="k">CDS 5Y</div><div class="n" style="color:#e9b44c;font-size:13px">Data belum tersedia</div><div class="k">Seri opsional</div></div>';
            } else {
                dmcdss.innerHTML = '<div class="st"><div class="k">Terakhir</div><div class="n">' + esc(fmtNum(cds.value, 1) + ' bp') + '</div><div class="k">' + esc((cds.as_of_date || '-') + ' · ' + (cds.source || 'API')) + '</div></div>';
            }
        }
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function() { setTimeout(bindDomestik, 80); });
    } else {
        setTimeout(bindDomestik, 80);
    }
    window.addEventListener('dmtab', function() { setTimeout(bindDomestik, 30); });
})();
</script>
HTML;
    }

    private function buildGlobalLiveScript(): string
    {
        return <<<'HTML'
<script>
(function() {
    var esc = function(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function(c) {
            return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c];
        });
    };
    var fmt = function(v, d) {
        if (v === null || v === undefined || isNaN(Number(v))) return 'Data belum tersedia';
        return Number(v).toFixed(d === undefined ? 2 : d);
    };

    var bindGlobal = function() {
        var data = window.__AVENIR_MACRO_DATA__ || {};
        var ser = data.series || {};
        var isLive = function(s) { return s && s.status !== 'unavailable' && s.value !== null && s.value !== undefined; };

        var keys = [
            { k: 'ust_3m', label: 'UST 3M' },
            { k: 'ust_2y', label: 'UST 2Y' },
            { k: 'ust_5y', label: 'UST 5Y' },
            { k: 'ust_10y', label: 'UST 10Y' },
            { k: 'ust_30y', label: 'UST 30Y' },
            { k: 't10y2y', label: '2s10s Spread' },
            { k: 'vix', label: 'VIX' },
            { k: 'dxy_broad', label: 'Broad Dollar' },
            { k: 'wti', label: 'WTI Crude' },
            { k: 'effr', label: 'EFFR (Manual)' },
            { k: 'us_cpi_yoy', label: 'US CPI YoY (Manual)' },
            { k: 'us_unrate', label: 'US Unemp (Manual)' }
        ];

        var bar = document.getElementById('avGlobalLiveStrip');
        if (!bar) {
            bar = document.createElement('section');
            bar.id = 'avGlobalLiveStrip';
            bar.style.cssText = 'max-width:1440px;margin:14px auto 8px;padding:14px 16px;background:#0e1714;border:1px solid #1d2e26;border-radius:10px;color:#e6efe9;';
            document.body.insertBefore(bar, document.body.firstChild);
        }

        var cardsHtml = keys.map(function(item) {
            var s = ser[item.k];
            var ok = isLive(s);
            var valStr = ok ? (fmt(s.value, 2) + (s.unit === '%' ? '%' : ' ' + (s.unit || ''))) : 'Data belum tersedia';
            var subStr = ok ? ((s.period_label || s.as_of_date || '-') + ' · ' + (s.source || 'API')) : 'Belum tersedia';
            return '<div style="padding:10px 12px;background:#09110e;border:1px solid #16231d;border-radius:8px;">'
                + '<div style="font-size:11px;color:#8da79a;text-transform:uppercase;letter-spacing:.04em;">' + esc(item.label) + '</div>'
                + '<div style="font-size:' + (ok ? '17px' : '12px') + ';font-weight:700;margin-top:4px;color:' + (ok ? '#46C46E' : '#e9b44c') + ';">' + esc(valStr) + '</div>'
                + '<div style="font-size:10px;color:#6e7f74;margin-top:3px;">' + esc(subStr) + '</div>'
                + '</div>';
        }).join('');

        bar.innerHTML = '<div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;margin-bottom:10px;">'
            + '<strong style="font-size:13px;color:#e6efe9;">Data Live FRED &amp; Input Manual Admin (Tanpa Dummy)</strong>'
            + '<span style="font-size:11px;color:#8da79a;">Sumber resmi: FRED API + Admin Data Makro</span>'
            + '</div>'
            + '<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(165px,1fr));gap:8px;">' + cardsHtml + '</div>';
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function() { setTimeout(bindGlobal, 80); });
    } else {
        setTimeout(bindGlobal, 80);
    }
})();
</script>
HTML;
    }

    private function serveRawHtml(string $path, string $bodyInject = ''): HttpResponse
    {
        abort_unless(file_exists($path), 404);

        $html = file_get_contents($path);
        $hideCss = '<style>
.avn-nav,.nav,.avn-foot,.foot,.disclaimer-foot,.bnav,.mob-nav,.avn-scrim,.avn-drw,.phead,.suite-nav,.suite-audit,#brief-ringkasan,#pasar,.pssub,.ps-asof,.suite-desk>.wrap>.phead,.suite-desk>.wrap>.hero.dh,.suite-desk>.wrap>.grid{display:none!important;}
html,body{font-family:"Inter",-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif!important;background:#080E0A!important;}
.wrap,.in,.subnav .in,main{max-width:1440px!important;margin-left:auto!important;margin-right:auto!important;}
</style>';

        if (stripos($html, '</head>') !== false) {
            $html = str_ireplace('</head>', $hideCss . '</head>', $html);
        } else {
            $html = $hideCss . $html;
        }

        if ($bodyInject !== '' && stripos($html, '</body>') !== false) {
            $html = str_ireplace('</body>', $bodyInject . '</body>', $html);
        }

        return response($html, 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
        ]);
    }
}
