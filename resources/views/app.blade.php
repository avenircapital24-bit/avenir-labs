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
            
            $seoTitle = (!empty($meta['title']) && $meta['title'] !== 'My Premium CMS') ? $meta['title'] : $defaultSiteName;
            $seoDesc = $meta['description'] ?? $defaultDescription;
            $rawImage = !empty($meta['image']) ? $meta['image'] : 'favicon.png';
            if (str_starts_with($rawImage, 'http://') || str_starts_with($rawImage, 'https://')) {
                $seoImage = $rawImage;
            } else {
                $seoImage = 'https://researchavenir.com/' . ltrim($rawImage, '/');
            }
            $seoType = $meta['type'] ?? 'website';
            $seoTwitter = $meta['twitter_card'] ?? 'summary_large_image';
        @endphp

        <title inertia>{{ $seoTitle }}</title>
        
        <!-- Primary Meta Tags -->
        <meta name="title" content="{{ $seoTitle }}">
        <meta name="description" content="{{ $seoDesc }}">

        <!-- Open Graph / Facebook -->
        <meta property="og:type" content="{{ $seoType }}">
        <meta property="og:url" content="{{ request()->url() }}">
        <meta property="og:title" content="{{ $seoTitle }}">
        <meta property="og:description" content="{{ $seoDesc }}">
        <meta property="og:image" content="{{ $seoImage }}">

        <!-- Twitter -->
        <meta property="twitter:card" content="{{ $seoTwitter }}">
        <meta property="twitter:url" content="{{ request()->url() }}">
        <meta property="twitter:title" content="{{ $seoTitle }}">
        <meta property="twitter:description" content="{{ $seoDesc }}">
        <meta property="twitter:image" content="{{ $seoImage }}">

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
