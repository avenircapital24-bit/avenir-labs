<?php

namespace App\Http\Controllers;

use Inertia\Inertia;
use Inertia\Response;

class DashboardMakroController extends Controller
{
    public function domestik(): Response
    {
        return $this->renderHtmlPage(
            resource_path('views/dashboard-makro/domestik.html'),
            'Domestik Makro | Avenir Research'
        );
    }

    public function global(): Response
    {
        return $this->renderHtmlPage(
            resource_path('views/dashboard-makro/global.html'),
            'Global Macro Monitor | Avenir Research'
        );
    }

    private function renderHtmlPage(string $path, string $defaultTitle): Response
    {
        abort_unless(file_exists($path), 404);

        $html = file_get_contents($path);

        $title = $defaultTitle;
        if (preg_match('/<title>(.*?)<\/title>/is', $html, $m)) {
            $title = trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        }

        $styles = '';
        if (preg_match_all('/<style[^>]*>(.*?)<\/style>/is', $html, $styleMatches)) {
            $styles = implode("\n", $styleMatches[1]);
        }

        // Neutralize global body/html resets from standalone HTML so system Navbar & Footer stay intact,
        // and hide the standalone HTML header/footer.
        $styles .= "\n" . <<<'CSS'
#makro-root .avn-nav,
#makro-root .nav,
#makro-root .avn-foot,
#makro-root .foot,
#makro-root .disclaimer-foot {
    display: none !important;
}
#makro-root {
    background: #080E0A;
    color: #E2EFE6;
    min-height: 70vh;
    position: relative;
}
CSS;

        $bodyHtml = '';
        if (preg_match('/<body[^>]*>(.*?)<\/body>/is', $html, $bodyMatch)) {
            $bodyHtml = $bodyMatch[1];
        } else {
            $bodyHtml = $html;
        }

        $scripts = [];
        $bodyHtml = preg_replace_callback(
            '/<script\b([^>]*)>(.*?)<\/script>/is',
            function ($matches) use (&$scripts) {
                $attrs = $matches[1];
                $code = $matches[2];
                $src = null;
                if (preg_match('/src=["\']([^"\']+)["\']/i', $attrs, $srcMatch)) {
                    $src = $srcMatch[1];
                }
                $scripts[] = [
                    'src' => $src,
                    'code' => $code,
                ];
                return '';
            },
            $bodyHtml
        );

        return Inertia::render('DashboardMakro/Show', [
            'title' => $title,
            'styles' => $styles,
            'bodyHtml' => $bodyHtml,
            'scripts' => $scripts,
        ]);
    }
}
