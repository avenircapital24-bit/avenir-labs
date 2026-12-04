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
document.addEventListener('DOMContentLoaded', function() {
    var hydrateBrief = function() {
        var b = window.__AVENIR_LATEST_BRIEF__;
        if (!b) return;
        // Hydrate headline & regime score if present in Pasar Saham tab
        var headlineEl = document.querySelector('#pasar-saham h1, #pasar-saham .hl-title, .hl-title');
        if (headlineEl && b.headline) headlineEl.textContent = b.headline;
        var summaryEl = document.querySelector('#pasar-saham .hl-sub, .hl-sub, #pasar-saham .hl-body');
        if (summaryEl && (b.summary || b.narrative)) summaryEl.textContent = b.summary || b.narrative;
        var scoreEl = document.querySelector('#pasar-saham .regime-score-val, .regime-score-val');
        if (scoreEl && b.regime_score != null) scoreEl.textContent = b.regime_score;
    };
    hydrateBrief();
    var attachIcons = function() {
        // 1. Replace 2-letter avatar boxes next to 4-letter ticker codes (e.g. Top Movers)
        document.querySelectorAll('span, div, b, strong, td').forEach(function(el) {
            if (el.children.length > 0) return;
            var sym = (el.textContent || '').trim();
            if (!/^[A-Z]{4}$/.test(sym)) return;
            var prev = el.previousElementSibling;
            if (!prev || prev.querySelector('img.avn-emiten-logo')) return;
            var prevTxt = (prev.textContent || '').trim();
            if (/^[A-Z]{2}$/.test(prevTxt)) {
                var img = document.createElement('img');
                img.className = 'avn-emiten-logo';
                img.src = window.getEmitenLogo(sym);
                img.alt = sym;
                img.style.cssText = 'width:100%;height:100%;border-radius:inherit;object-fit:cover;display:block;';
                img.onerror = function() {
                    if (!this.dataset.fallbackTried) {
                        this.dataset.fallbackTried = '1';
                        this.src = 'https://assets.stockbit.com/logos/companies/' + sym + '.png';
                        return;
                    }
                    prev.textContent = prevTxt;
                };
                prev.textContent = '';
                prev.style.overflow = 'hidden';
                prev.appendChild(img);
            }
        });
    };
    attachIcons();
    var obs = new MutationObserver(function() { attachIcons(); });
    if (document.body) obs.observe(document.body, { childList: true, subtree: true });
});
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
.avn-nav,.nav,.avn-foot,.foot,.disclaimer-foot,.bnav,.mob-nav{display:none!important;}
html,body{font-family:"Inter",-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif!important;}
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
