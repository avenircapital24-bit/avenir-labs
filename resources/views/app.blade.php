<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <meta name="theme-color" content="#08110D">
        <script>
            (function () {
                var savedTheme = null;
                try {
                    savedTheme = localStorage.getItem('avenir-theme');
                } catch (e) {}
                var theme = savedTheme === 'light' ? 'light' : 'dark';
                var root = document.documentElement;
                root.dataset.theme = theme;
                if (theme === 'dark') {
                    root.classList.add('dark');
                } else {
                    root.classList.remove('dark');
                }
                var metaTheme = document.querySelector('meta[name="theme-color"]');
                if (metaTheme) {
                    metaTheme.setAttribute('content', theme === 'dark' ? '#08110D' : '#F5F8F6');
                }
            })();
        </script>

        @php
            $siteNameSetting = \App\Models\Setting::getValue('site_name', 'Avenir Research');
            $defaultSiteName = ($siteNameSetting && $siteNameSetting !== 'My Premium CMS') ? $siteNameSetting : 'Avenir Research';
            
            $siteDescSetting = \App\Models\Setting::getValue('site_description');
            $defaultDescription = ($siteDescSetting && !str_contains($siteDescSetting, 'CMS serbaguna')) ? $siteDescSetting : 'Avenir - Platform riset dan direktori pasar modal Indonesia yang komprehensif.';
            
            $pageProps = $page['props'] ?? [];
            $meta = $meta ?? ($pageProps['meta'] ?? []);
            $isHomePage = request()->routeIs('home');

            $seoTitle = (!empty($meta['title']) && $meta['title'] !== 'My Premium CMS') ? $meta['title'] : $defaultSiteName;
            $seoDesc = !empty($meta['description']) ? $meta['description'] : $defaultDescription;
            $seoKeywords = $meta['keywords'] ?? null;

            $rawCanonical = !empty($meta['canonical']) ? $meta['canonical'] : request()->url();
            // Normalisasi ke domain kanonis https://researchavenir.com (tanpa www & tanpa query string)
            $cleanCanonical = preg_replace('#^https?://(www\.)?researchavenir\.com#i', 'https://researchavenir.com', $rawCanonical);
            $parsedUrl = parse_url($cleanCanonical);
            $path = $parsedUrl['path'] ?? '/';
            $canonicalUrl = 'https://researchavenir.com' . (rtrim($path, '/') ?: '/');

            $ogTitle = !empty($meta['og_title']) ? $meta['og_title'] : $seoTitle;
            $ogDesc = !empty($meta['og_description']) ? $meta['og_description'] : $seoDesc;
            
            $rawImage = !empty($meta['image']) ? $meta['image'] : (!empty($meta['og_image']) ? $meta['og_image'] : '/images/og-avenirlabs.png');
            $seoImage = \App\Helpers\OgImageHelper::getOptimizedOgUrl($rawImage);
            $seoType = $meta['type'] ?? 'article';
            $seoTwitter = $meta['twitter_card'] ?? 'summary_large_image';
            $jsonLd = $meta['json_ld'] ?? null;

            // Robots directive resolution
            $isPrivatePath = request()->is('admin*') || request()->is('dashboard*') || request()->is('profile*') || request()->is('watchlist*') || request()->is('mitra/dashboard*') || request()->is('desk-brief*') || request()->is('avenir-terminal*') || request()->is('market*') || request()->is('bookmarks*') || request()->is('tersimpan*');
            $robotsContent = !empty($meta['robots']) 
                ? $meta['robots'] 
                : ($isPrivatePath ? 'noindex, nofollow' : 'index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1');

            // Detect web crawlers & bots for SEO / AdSense prerender (public pages only)
            $userAgent = strtolower(request()->header('User-Agent', ''));
            $isCrawler = !$isPrivatePath && (bool) preg_match('/(googlebot|mediapartners-google|adsbot-google|bingbot|yandex|baiduspider|facebookexternalhit|twitterbot|rogerbot|linkedinbot|embedly|quora link preview|showyoubot|outbrain|pinterest|slackbot|vkshare|w3c_validator|whatsapp|duckduckbot|ia_archiver|bot|crawl|spider|slurp|headless)/i', $userAgent);
        @endphp

        @if($isHomePage && !$isCrawler)
            @php
                // Match the first public lead article image in V2/Home.vue
                // (including its missing/SVG fallback); no extra query.
                $homeLeadImage = $pageProps['insightTerbaru'][0]['image'] ?? null;
                if (!is_string($homeLeadImage) || $homeLeadImage === '' || str_ends_with(strtolower($homeLeadImage), '.svg')) {
                    $homeLeadImage = '/images/home/jakarta-skyline.webp';
                }
                $homeLeadScheme = parse_url($homeLeadImage, PHP_URL_SCHEME);
                $homeLeadIsPublicUrl = (str_starts_with($homeLeadImage, '/') && !str_starts_with($homeLeadImage, '//')) || in_array(strtolower((string) $homeLeadScheme), ['http', 'https'], true);
            @endphp
            @if($homeLeadIsPublicUrl)
                <link rel="preload" as="image" href="{{ $homeLeadImage }}" fetchpriority="high">
            @endif
        @endif

        <title inertia>{{ $seoTitle }}</title>
        
        <!-- Primary Meta Tags -->
        <meta name="title" content="{{ $seoTitle }}">
        <meta name="description" content="{{ $seoDesc }}">
        @if($seoKeywords)
        <meta name="keywords" content="{{ $seoKeywords }}">
        @endif

        <!-- Open Graph / Facebook / WhatsApp -->
        <meta property="og:site_name" content="{{ $isHomePage ? 'AvenirLabs' : $defaultSiteName }}">
        <meta property="og:type" content="{{ $seoType }}">
        <meta property="og:url" content="{{ $canonicalUrl }}">
        <meta property="og:title" content="{{ $ogTitle }}">
        <meta property="og:description" content="{{ $ogDesc }}">
        <meta property="og:image" content="{{ $seoImage }}">
        <meta property="og:image:secure_url" content="{{ $seoImage }}">
        <meta property="og:image:type" content="image/jpeg">
        <meta property="og:image:width" content="1200">
        <meta property="og:image:height" content="630">

        <!-- Twitter -->
        <meta property="twitter:card" content="{{ $seoTwitter }}">
        <meta property="twitter:url" content="{{ $canonicalUrl }}">
        <meta property="twitter:title" content="{{ $ogTitle }}">
        <meta property="twitter:description" content="{{ $ogDesc }}">
        <meta property="twitter:image" content="{{ $seoImage }}">

        <!-- Canonical URL -->
        <link rel="canonical" href="{{ $canonicalUrl }}">

        <!-- Robots Meta Tag -->
        <meta name="robots" content="{{ $robotsContent }}">

        <!-- GEO & Local Targeting Tags for Indonesia -->
        <meta name="geo.region" content="ID-JK">
        <meta name="geo.placename" content="Jakarta, Indonesia">
        <meta name="geo.position" content="-6.2088;106.8456">
        <meta name="ICBM" content="-6.2088, 106.8456">
        <meta name="language" content="id-ID">
        <meta http-equiv="content-language" content="id-ID">

        <!-- Google AdSense meta & async script -->
        <meta name="google-adsense-account" content="ca-pub-7190047001129861">
        <script async src="https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client=ca-pub-7190047001129861" crossorigin="anonymous"></script>

        @if(!request()->is('admin*'))
        <!-- Google Analytics 4 (AvenirLabs Web) -->
        <script async src="https://www.googletagmanager.com/gtag/js?id=G-VVE4HBF826"></script>
        <script>
            window.dataLayer = window.dataLayer || [];
            function gtag(){dataLayer.push(arguments);}
            gtag('js', new Date());
            gtag('config', 'G-VVE4HBF826', { send_page_view: true });
        </script>
        @endif

        @if($jsonLd)
        <!-- Google Search Console Structured Data (JSON-LD) -->
        <script type="application/ld+json">
        {!! json_encode($jsonLd, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | ($isHomePage ? (JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) : 0)) !!}
        </script>
        @endif

        <!-- Favicon -->
        @if($isHomePage)
        {{-- Beranda saja: ikon resmi AvenirLabs (latar gelap, A hijau) untuk tampilan hasil pencarian Google. Halaman lain tetap memakai aset lama. --}}
        <link rel="icon" href="/brand/avenirlabs-favicon-48.png" type="image/png" sizes="48x48">
        <link rel="icon" href="/brand/avenirlabs-favicon-96.png" type="image/png" sizes="96x96">
        <link rel="icon" href="/brand/avenirlabs-favicon-192.png" type="image/png" sizes="192x192">
        <link rel="apple-touch-icon" href="/brand/avenirlabs-apple-touch-icon-180.png" sizes="180x180">
        @else
        <link rel="shortcut icon" href="/favicon.ico?v=2" type="image/x-icon">
        <link rel="icon" href="/favicon.png?v=2" type="image/png" sizes="64x64">
        @endif

        <!-- Scripts -->
        @routes
        @vite(['resources/js/app.js'])
        <style>
            html, body {
                background-color: var(--brand-paper, #08110D) !important;
                color: var(--brand-ink, #ECF3EE);
                margin: 0;
                padding: 0;
            }
            html[data-theme='light'], html[data-theme='light'] body {
                background-color: var(--brand-paper, #F5F8F6) !important;
                color: var(--brand-ink, #101914);
            }
            #app {
                min-height: 100vh;
                background-color: var(--brand-paper, #08110D);
            }
            html[data-theme='light'] #app {
                background-color: var(--brand-paper, #F5F8F6);
            }
            #app-pre-loader {
                min-height: 100vh;
                display: flex;
                flex-direction: column;
                align-items: center;
                justify-content: center;
                background-color: var(--brand-paper, #08110D);
                color: var(--brand-ink, #ECF3EE);
                font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
                padding: 24px;
                box-sizing: border-box;
            }
            html[data-theme='light'] #app-pre-loader {
                background-color: var(--brand-paper, #F5F8F6);
                color: var(--brand-ink, #101914);
            }
            .pre-loader-card {
                display: flex;
                flex-direction: column;
                align-items: center;
                text-align: center;
                max-width: 360px;
                width: 100%;
            }
            .pre-loader-logo-wrap {
                position: relative;
                width: 172px;
                min-height: 96px;
                display: flex;
                align-items: center;
                justify-content: center;
                margin-bottom: 14px;
            }
            .pre-loader-pulse {
                position: absolute;
                inset: -10px;
                border-radius: 9999px;
                background: radial-gradient(circle, rgba(76, 201, 141, 0.24) 0%, rgba(76, 201, 141, 0) 70%);
                animation: prePulse 2s cubic-bezier(0.4, 0, 0.6, 1) infinite;
            }
            .pre-loader-logo {
                width: 164px;
                max-width: 100%;
                height: auto;
                object-fit: contain;
                position: relative;
                z-index: 2;
                filter: drop-shadow(0 0 12px rgba(76, 201, 141, 0.25));
            }
            .pre-loader-logo-light {
                display: none;
            }
            html[data-theme='light'] .pre-loader-logo-dark {
                display: none;
            }
            html[data-theme='light'] .pre-loader-logo-light {
                display: block;
            }
            .pre-loader-sub {
                font-size: 11px;
                color: var(--brand-muted, #97AEA1);
                letter-spacing: 0.05em;
                margin-bottom: 22px;
            }
            .pre-loader-track {
                width: 120px;
                height: 2px;
                background: rgba(151, 174, 161, 0.2);
                border-radius: 9999px;
                overflow: hidden;
                position: relative;
            }
            .pre-loader-line {
                position: absolute;
                top: 0;
                bottom: 0;
                left: -50%;
                width: 50%;
                background: linear-gradient(90deg, transparent, var(--brand-primary, #4CC98D), var(--brand-accent, #5CD69C), transparent);
                border-radius: 9999px;
                animation: preGlide 1.3s ease-in-out infinite;
            }
            @keyframes prePulse {
                0%, 100% { transform: scale(0.92); opacity: 0.4; }
                50% { transform: scale(1.18); opacity: 0.95; }
            }
            @keyframes preGlide {
                0% { left: -50%; }
                100% { left: 100%; }
            }
            @keyframes spin { to { transform: rotate(360deg); } }
        </style>
        <script>
            // Mobile Webview & Safari Storage Protection
            window.safeStorage = {
                getItem: function(k) { try { return localStorage.getItem(k); } catch(e) { return null; } },
                setItem: function(k, v) { try { localStorage.setItem(k, v); } catch(e) {} },
                removeItem: function(k) { try { localStorage.removeItem(k); } catch(e) {} }
            };
        </script>
    </head>
    <body class="font-sans antialiased bg-brand-paper text-brand-ink min-h-screen">
        <div id="app" data-page="{{ json_encode($page) }}">
            @if($isCrawler || request()->routeIs('produk.show'))
                @include('partials.crawler-prerender', ['page' => $page])
            @else
                <div id="app-pre-loader" class="app-pre-loader">
                    <div class="pre-loader-card">
                        <div class="pre-loader-logo-wrap">
                            <div class="pre-loader-pulse"></div>
                            <img src="/images/logo-lengkap.png" alt="AvenirLabs" class="pre-loader-logo pre-loader-logo-dark" width="164" height="102" />
                            <img src="/images/logo-lengkap-light.png" alt="AvenirLabs" class="pre-loader-logo pre-loader-logo-light" width="164" height="102" />
                        </div>
                        <div class="pre-loader-sub">Platform Intelijensi Pasar Modal</div>
                        <div class="pre-loader-track">
                            <div class="pre-loader-line"></div>
                        </div>
                    </div>
                </div>
            @endif
        </div>

        <!-- SEO / Bot Fallback for AdSense and Search Engines -->
        @unless(request()->routeIs('produk.show'))
        <noscript>
            <div style="padding: 20px; font-family: 'Bitsans', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Oxygen, Ubuntu, Cantarell, 'Open Sans', 'Helvetica Neue', sans-serif; color: #333; background: #fff;">
                <h1>{{ $isHomePage ? 'AvenirLabs' : 'Avenir Research' }}</h1>
                @if($isHomePage)
                <p>AvenirLabs (researchavenir.com) adalah terminal saham dan platform riset ekuitas Indonesia: Avenir Terminal, Technical Labs, Dashboard Makro, Ownership Intelligence, dan Research Desk.</p>
                @else
                <p>{{ $isHomePage ? 'AvenirLabs' : 'Avenir Research' }} (researchavenir.com) adalah platform riset ekuitas dan inteligensi pasar modal Indonesia yang didedikasikan untuk memberikan data komprehensif, analisis mendalam, dan proyeksi pasar berstandar institusi kepada para investor dan profesional keuangan.</p>
                @endif
                <p>Kami menyajikan publikasi eksklusif mulai dari Outlook IHSG, analisis sektor industri perbankan, energi, dan konsumen, hingga ringkasan aksi korporasi emiten yang tercatat di Bursa Efek Indonesia (BEI).</p>
                <h2>Navigasi Utama</h2>
                <ul>
                    <li><a href="/katalog">Katalog Riset Premium</a></li>
                    <li><a href="/artikel">Artikel Analisis Pasar</a></li>
                    <li><a href="/news">Berita Pasar Terbaru</a></li>
                    <li><a href="/tentang">Tentang Kami</a></li>
                    <li><a href="/kontak">Kontak Kami</a></li>
                    <li><a href="/privacy-policy">Kebijakan Privasi</a></li>
                    <li><a href="/syarat-penggunaan">Syarat &amp; Ketentuan Penggunaan</a></li>
                    <li><a href="/disclaimer">Penafian (Disclaimer)</a></li>
                    <li><a href="/kode-etik-analis">Kode Etik Analis</a></li>
                    <li><a href="/mitra">Tim Analis Kami</a></li>
                </ul>
                <p>Dengan misi untuk mendemokratisasi akses terhadap informasi pasar modal berkualitas premium, Avenir menyediakan ekosistem terpadu yang mencakup Katalog Riset Ekuitas, Ownership Intelligence (analisis kepemilikan institusional), serta Avenir Terminal untuk pemantauan data emiten dan indikator makroekonomi secara aktual.</p>
                <p>Seluruh konten riset dan opini pasar kami disusun oleh tim analis bersertifikasi dengan metodologi yang ketat, memastikan setiap investor – baik ritel maupun institusional – dapat membuat keputusan investasi yang lebih cerdas dan berbasis data objektif.</p>
            </div>
        </noscript>
        @endunless

        <script>
            // Fallback timeout for mobile webviews & slow network (Safari, In-App Browsers, Email links)
            setTimeout(function() {
                if (window.__vue_mounted) return;
                var appEl = document.getElementById('app');
                if (appEl && (!appEl.children || appEl.children.length === 0 || document.getElementById('app-pre-loader') || (appEl.children.length === 1 && appEl.children[0].id === 'inertia-loader-fallback'))) {
                    appEl.innerHTML = '<div style="display:flex;flex-direction:column;align-items:center;justify-content:center;min-height:80vh;padding:24px;text-align:center;color:#e2e8f0;font-family:system-ui,-apple-system,BlinkMacSystemFont,Segoe UI,sans-serif;">' +
                        '<div style="width:44px;height:44px;border:3px solid rgba(16,185,129,0.2);border-top-color:#10b981;border-radius:50%;animation:spin 0.8s linear infinite;margin-bottom:16px;"></div>' +
                        '<div style="font-size:16px;font-weight:600;margin-bottom:6px;">Avenir Research</div>' +
                        '<div style="font-size:13px;color:#94a3b8;margin-bottom:20px;">Koneksi internet lambat. Memuat aplikasi...</div>' +
                        '<button onclick="window.location.reload(true)" style="background:#10b981;color:#ffffff;border:none;padding:10px 22px;border-radius:8px;font-weight:600;font-size:14px;cursor:pointer;box-shadow:0 4px 12px rgba(16,185,129,0.3);">Muat Ulang Halaman</button>' +
                        '</div>';
                }
            }, 12000);
        </script>

    </body>
</html>
