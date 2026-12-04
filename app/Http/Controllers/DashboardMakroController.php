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
    var mountRealDeskBrief = function() {
        var panel = document.querySelector('#pasar-saham, [data-tab="pasar-saham"], .tab-pane:last-of-type');
        if (!panel || panel.dataset.deskbriefMounted) return;
        panel.dataset.deskbriefMounted = '1';
        panel.innerHTML = '<iframe id="deskbrief-embed-frame" src="/desk-brief-backup" style="width:100%;height:calc(100vh - 115px);border:0;display:block;background:#080E0A;"></iframe>';
        var f = document.getElementById('deskbrief-embed-frame');
        if (f) {
            f.addEventListener('load', function() {
                try {
                    var d = f.contentDocument || f.contentWindow.document;
                    if (!d) return;
                    var s = d.createElement('style');
                    s.textContent = 'header, footer, nav[aria-label="Navigasi utama"], #v2-mobile-menu { display: none !important; }';
                    d.head.appendChild(s);
                } catch (e) {}
            });
        }
    };
    mountRealDeskBrief();
    document.addEventListener('click', function(e) {
        var t = e.target && e.target.closest ? e.target.closest('a, button, [role="tab"]') : null;
        if (t && /pasar\s*saham/i.test(t.textContent || '')) {
            setTimeout(mountRealDeskBrief, 50);
        }
    });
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
