<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="bg-[#090b0a]">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="theme-color" content="#090b0a">
        
        <!-- Google AdSense meta (non-blocking) -->
        <meta name="google-adsense-account" content="ca-pub-7190047001129861">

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
            $canonicalUrl = !empty($meta['canonical']) ? $meta['canonical'] : request()->url();
            $ogTitle = !empty($meta['og_title']) ? $meta['og_title'] : $seoTitle;
            $ogDesc = !empty($meta['og_description']) ? $meta['og_description'] : $seoDesc;
            
            $rawImage = !empty($meta['image']) ? $meta['image'] : (!empty($meta['og_image']) ? $meta['og_image'] : '/images/hero_laptop.png');
            if (str_contains($rawImage, '/og-thumb')) {
                $seoImage = $rawImage;
            } else {
                $cleanPath = ltrim(parse_url($rawImage, PHP_URL_PATH) ?? $rawImage, '/');
                if (!str_starts_with($cleanPath, 'storage/') && !str_starts_with($cleanPath, 'images/') && !str_starts_with($cleanPath, 'assets/') && !str_starts_with($rawImage, 'http')) {
                    $cleanPath = 'storage/' . $cleanPath;
                }
                $paramToThumb = str_starts_with($rawImage, 'http') ? $rawImage : $cleanPath;
                $seoImage = url('/og-thumb?path=' . urlencode($paramToThumb));
            }
            $seoType = $meta['type'] ?? 'article';
            $seoTwitter = $meta['twitter_card'] ?? 'summary_large_image';
            $jsonLd = $meta['json_ld'] ?? null;
        @endphp

        <title inertia>{{ $seoTitle }}</title>
        
        <!-- Canonical URL -->
        <link rel="canonical" href="{{ $canonicalUrl }}">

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

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=Roboto:wght@300;400;500;600;700;800&family=Roboto:wght@400;500;700&display=swap" rel="stylesheet">

        <!-- Favicon -->
        <link rel="shortcut icon" href="/favicon.ico?v=2" type="image/x-icon">
        <link rel="icon" href="/favicon.png?v=2" type="image/png" sizes="64x64">

        <!-- Scripts -->
        @routes
        @vite(['resources/js/app.js'])
        @inertiaHead
    </head>
    <body class="font-sans antialiased bg-[#090b0a] text-slate-100 min-h-screen">
        @inertia

        <!-- Google AdSense (defer agar tidak blocking page load) -->
        <script defer src="https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client=ca-pub-7190047001129861" crossorigin="anonymous"></script>
    </body>
</html>
