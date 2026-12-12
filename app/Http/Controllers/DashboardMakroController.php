<?php

namespace App\Http\Controllers;

use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class DashboardMakroController extends Controller
{
    public function domestik(): Response
    {
        return Inertia::render('DashboardMakro/Show', [
            'title' => 'Domestik Makro | Avenir Research',
            'iframeSrc' => route('dashboard-makro.raw.domestik'),
        ]);
    }

    public function global(): Response
    {
        return Inertia::render('DashboardMakro/Show', [
            'title' => 'Global Macro Monitor | Avenir Research',
            'iframeSrc' => route('dashboard-makro.raw.global'),
        ]);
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

        $injectScript = <<<HTML
<script>
window.__AVENIR_STOCK_LOGOS__ = {$logosJson};
window.__AVENIR_LATEST_BRIEF__ = {$briefJson};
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

        return $this->serveRawHtml(resource_path('views/dashboard-makro/domestik.html'), $injectScript);
    }

    public function rawGlobal(): HttpResponse
    {
        return $this->serveRawHtml(resource_path('views/dashboard-makro/global.html'));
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
