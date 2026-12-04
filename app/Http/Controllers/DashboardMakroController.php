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
    // Tab "Pasar saham" = Desk Brief asli (data real DB), menggantikan konten statis HTML.
    var STATIC_SEL = '#pasar, #brief-ringkasan, .pssub, .ps-asof, .suite-desk > .phead, .hero.dh';
    var wrap = null, frame = null, timer = null;

    var fit = function() {
        if (!frame) return;
        try {
            var d = frame.contentDocument;
            if (!d || !d.body) return;
            var navHdr = d.querySelector('header');
            if (navHdr && navHdr.querySelector('nav[aria-label="Navigasi utama"]')) {
                navHdr.remove();
            }
            frame.style.height = Math.max(d.documentElement.scrollHeight, d.body.scrollHeight, 600) + 'px';
        } catch (e) {}
    };

    var ensureFrame = function() {
        if (wrap) return;
        wrap = document.createElement('section');
        wrap.id = 'dm-deskbrief-real';
        wrap.style.cssText = 'display:none;width:100%;max-width:1440px;margin:0 auto;';
        frame = document.createElement('iframe');
        frame.src = '/desk-brief-backup';
        frame.title = 'Pasar saham - Desk Brief';
        frame.style.cssText = 'width:100%;min-height:1400px;height:1400px;border:0;display:block;background:#080E0A;';
        frame.addEventListener('load', function() {
            try {
                var d = frame.contentDocument;
                var st = d.createElement('style');
                st.textContent = 'header:has(nav[aria-label="Navigasi utama"]),nav[aria-label="Navigasi utama"],footer{display:none!important}html,body,.deskbrief-page{background:#080E0A!important}';
                d.head.appendChild(st);
                if (window.ResizeObserver) new ResizeObserver(fit).observe(d.body);
            } catch (e) {}
            fit();
            clearInterval(timer);
            timer = setInterval(fit, 1500);
        });
        wrap.appendChild(frame);
        document.body.appendChild(wrap);
    };

    var apply = function(id) {
        var isPasar = id === 'pasar';
        if (isPasar) ensureFrame();
        document.querySelectorAll(STATIC_SEL).forEach(function(el) {
            if (wrap && wrap.contains(el)) return;
            el.style.setProperty('display', isPasar ? 'none' : '', isPasar ? 'important' : '');
            if (!isPasar) el.style.removeProperty('display');
        });
        if (wrap) wrap.style.display = isPasar ? 'block' : 'none';
        if (isPasar) fit();
    };

    window.addEventListener('dmtab', function(e) { apply(e.detail); });
    document.addEventListener('DOMContentLoaded', function() {
        setTimeout(function() { apply(window.dmCur || ''); }, 0);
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
