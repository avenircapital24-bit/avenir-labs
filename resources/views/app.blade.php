<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="bg-[#090b0a]">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <meta name="theme-color" content="#090b0a">
        
        <!-- Google AdSense meta & async script -->
        <meta name="google-adsense-account" content="ca-pub-7190047001129861">
        <script async src="https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client=ca-pub-7190047001129861" crossorigin="anonymous"></script>

        @php
            $siteNameSetting = \App\Models\Setting::getValue('site_name', 'Avenir Research');
            $defaultSiteName = ($siteNameSetting && $siteNameSetting !== 'My Premium CMS') ? $siteNameSetting : 'Avenir Research';
            
            $siteDescSetting = \App\Models\Setting::getValue('site_description');
            $defaultDescription = ($siteDescSetting && !str_contains($siteDescSetting, 'CMS serbaguna')) ? $siteDescSetting : 'Avenir - Platform riset dan direktori pasar modal Indonesia yang komprehensif.';
            
            $pageProps = $page['props'] ?? [];
            $meta = $meta ?? ($pageProps['meta'] ?? []);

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
            
            $rawImage = !empty($meta['image']) ? $meta['image'] : (!empty($meta['og_image']) ? $meta['og_image'] : '/images/hero_laptop.webp');
            $seoImage = \App\Helpers\OgImageHelper::getOptimizedOgUrl($rawImage);
            $seoType = $meta['type'] ?? 'article';
            $seoTwitter = $meta['twitter_card'] ?? 'summary_large_image';
            $jsonLd = $meta['json_ld'] ?? null;

            // Robots directive resolution
            $isPrivatePath = request()->is('admin*') || request()->is('dashboard*') || request()->is('profile*') || request()->is('watchlist*') || request()->is('mitra/dashboard*') || request()->is('desk-brief*') || request()->is('avenir-terminal*') || request()->is('market*') || request()->is('bookmarks*') || request()->is('tersimpan*');
            $robotsContent = !empty($meta['robots']) 
                ? $meta['robots'] 
                : ($isPrivatePath ? 'noindex, nofollow' : 'index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1');
        @endphp

        <title inertia>{{ $seoTitle }}</title>
        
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

        <!-- Primary Meta Tags -->
        <meta name="title" content="{{ $seoTitle }}">
        <meta name="description" content="{{ $seoDesc }}">
        @if($seoKeywords)
        <meta name="keywords" content="{{ $seoKeywords }}">
        @endif

        <!-- Open Graph / Facebook / WhatsApp -->
        <meta property="og:site_name" content="{{ $defaultSiteName }}">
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

        @if($jsonLd)
        <!-- Google Search Console Structured Data (JSON-LD) -->
        <script type="application/ld+json">
        {!! json_encode($jsonLd, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}
        </script>
        @endif

        <!-- Favicon -->
        <link rel="shortcut icon" href="/favicon.ico?v=2" type="image/x-icon">
        <link rel="icon" href="/favicon.png?v=2" type="image/png" sizes="64x64">

        <!-- Scripts -->
        @routes
        @vite(['resources/js/app.js'])
        <style>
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
    <body class="font-sans antialiased bg-[#090b0a] text-slate-100 min-h-screen">
        <div id="app" data-page="{{ json_encode($page) }}">
            @include('partials.crawler-prerender', ['page' => $page])
        </div>

        <!-- SEO / Bot Fallback for AdSense and Search Engines -->
        <noscript>
            <div style="padding: 20px; font-family: 'Bitsans', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Oxygen, Ubuntu, Cantarell, 'Open Sans', 'Helvetica Neue', sans-serif; color: #333; background: #fff;">
                <h1>Avenir Research</h1>
                <p>Avenir Research (researchavenir.com) adalah platform riset ekuitas dan inteligensi pasar modal Indonesia yang didedikasikan untuk memberikan data komprehensif, analisis mendalam, dan proyeksi pasar berstandar institusi kepada para investor dan profesional keuangan.</p>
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

        <script>
            // Fallback timeout for mobile webviews & slow network (Safari, In-App Browsers, Email links)
            setTimeout(function() {
                if (window.__vue_mounted) return;
                var appEl = document.getElementById('app');
                if (appEl && (!appEl.children || appEl.children.length === 0 || (appEl.children.length === 1 && appEl.children[0].id === 'inertia-loader-fallback'))) {
                    appEl.innerHTML = '<div style="display:flex;flex-direction:column;align-items:center;justify-content:center;min-height:80vh;padding:24px;text-align:center;color:#e2e8f0;font-family:system-ui,-apple-system,BlinkMacSystemFont,Segoe UI,sans-serif;">' +
                        '<div style="width:44px;height:44px;border:3px solid rgba(16,185,129,0.2);border-top-color:#10b981;border-radius:50%;animation:spin 0.8s linear infinite;margin-bottom:16px;"></div>' +
                        '<div style="font-size:16px;font-weight:600;margin-bottom:6px;">Avenir Research</div>' +
                        '<div style="font-size:13px;color:#94a3b8;margin-bottom:20px;">Memuat aplikasi pada peramban seluler...</div>' +
                        '<button onclick="window.location.reload(true)" style="background:#10b981;color:#ffffff;border:none;padding:10px 22px;border-radius:8px;font-weight:600;font-size:14px;cursor:pointer;box-shadow:0 4px 12px rgba(16,185,129,0.3);">Muat Ulang Halaman</button>' +
                        '</div>';
                }
            }, 12000);
        </script>

    </body>
</html>
