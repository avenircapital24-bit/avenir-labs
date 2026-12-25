<!DOCTYPE html>
<html lang="id" data-theme="gelap">
<head>
<meta charset="utf-8">
<title>Workspace Mitra | AvenirLabs</title>
<meta name="robots" content="noindex, nofollow">
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<link rel="icon" href="/favicon.png?v=2" type="image/png" sizes="64x64">
{{-- Mode terang atau gelap ikut pilihan di halaman depan, dipasang sebelum halamannya digambar --}}
<script>try{if(localStorage.getItem('avenir-theme')==='light')document.documentElement.dataset.theme='terang'}catch(e){}</script>
@vite(['resources/css/admin-cms/dash.css', 'resources/js/admin-cms/mitra.js'])
<script>window.AVENIR_CMS=@json($cms, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)</script>
</head>
<body class="mitra">
@include('admin-cms._ikon')
<div class="app">
<header class="head"><h1 id="h1" class="sr">Beranda</h1><div class="head-in"><a class="logo" href="#hari" aria-label="AvenirLabs, ke Beranda"><img class="g" src="/images/admin-cms/logo-gelap.png" width="125" height="18" alt=""><img class="t" src="/images/admin-cms/logo-terang.png" width="125" height="18" alt=""></a>
<nav class="menu-atas" id="nav" aria-label="Menu"></nav>
<button type="button" class="ib hp" data-do="add" aria-label="Tulis baru" aria-haspopup="true" aria-expanded="false"><svg class="i" width="20" height="20" aria-hidden="true"><use href="#i-plus"/></svg></button>
<button type="button" class="ib kotak" id="b-tema" data-do="theme"></button>
<button type="button" class="ib akun" data-do="me" aria-label="Akun" title="Akun" aria-haspopup="true" aria-expanded="false"><span class="face">AV</span></button></div></header>
<div class="tata bersisi"><nav class="sisi" id="sisi" aria-label="Menu samping"></nav><main class="canvas" id="canvas"></main></div>
</div>
<aside class="insp" id="insp" aria-label="Detail"></aside>
<nav class="dock" id="dock" aria-label="Menu bawah"></nav>
<button type="button" class="scrim" id="scrim-insp" data-do="close" aria-label="Tutup detail" tabindex="-1" hidden></button>
<button type="button" class="scrim" id="scrim-menu" aria-label="Tutup" tabindex="-1" style="z-index:69" hidden></button>
<div class="menu" id="menu" hidden></div>
<div class="tip" id="tip" role="tooltip" hidden></div>
<div class="toast" id="toast" role="status" hidden></div>
</body>
</html>
