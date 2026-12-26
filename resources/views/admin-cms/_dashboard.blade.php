@include('admin-cms._ikon')
<div class="app">
<header class="head"><h1 id="h1" class="sr">Ringkasan</h1><div class="head-in"><a class="logo" href="#hari" aria-label="AvenirLabs, ke Ringkasan"><img class="g" src="/images/admin-cms/logo-gelap.png" width="125" height="18" alt=""><img class="t" src="/images/admin-cms/logo-terang.png" width="125" height="18" alt=""></a>
<nav class="menu-atas" id="nav" aria-label="Bagian utama"></nav>
<button type="button" class="ib sempit-" data-do="palette" aria-label="Cari member, konten, kode emiten, atau menu" title="Cari (tekan /)"><svg class="i" width="20" height="20" aria-hidden="true"><use href="#i-find"/></svg></button>
<button type="button" class="ib sempit-" data-do="bell" aria-label="Kabar laporan keuangan IDX" title="Kabar laporan keuangan IDX" aria-haspopup="true" aria-expanded="false"><svg class="i" width="20" height="20" aria-hidden="true"><use href="#i-bell"/></svg><i class="pip" id="pip"></i></button>
<button type="button" class="ib hp" data-do="add" aria-label="Buat baru" aria-haspopup="true" aria-expanded="false"><svg class="i" width="20" height="20" aria-hidden="true"><use href="#i-plus"/></svg></button>
<button type="button" class="ib kotak" id="b-tema" data-do="theme"></button>
<button type="button" class="btn main hide" data-do="add" aria-haspopup="true" aria-expanded="false"><svg class="i" width="20" height="20" aria-hidden="true"><use href="#i-plus"/></svg>Buat</button>
<button type="button" class="ib akun" data-do="me" aria-label="Akun" title="Akun" aria-haspopup="true" aria-expanded="false"><span class="face">AV</span></button></div></header>
<div class="tata" id="tata"><nav class="sisi" id="sisi" hidden></nav><main class="canvas" id="canvas"></main></div>
</div>
<aside class="insp" id="insp" aria-label="Detail"></aside>
<nav class="dock" id="dock" aria-label="Bagian dashboard"></nav>
<button type="button" class="scrim" id="scrim-insp" data-do="close" aria-label="Tutup detail" tabindex="-1" hidden></button>
<button type="button" class="scrim" id="scrim-menu" aria-label="Tutup" tabindex="-1" style="z-index:69" hidden></button>
<div class="menu" id="menu" hidden></div>
<dialog class="pal" id="pal" aria-label="Pencarian cepat"><label><svg class="i" width="20" height="20" aria-hidden="true"><use href="#i-find"/></svg><input id="pal-q" type="text" role="combobox" aria-expanded="true" aria-controls="pal-list" aria-label="Cari" placeholder="Cari member, konten, kode emiten, atau menu" autocomplete="off" spellcheck="false"><button type="button" class="ib" data-do="unpal" aria-label="Tutup"><svg class="i" width="20" height="20" aria-hidden="true"><use href="#i-x"/></svg></button></label><div id="pal-list" role="listbox" aria-label="Hasil"></div></dialog>
<div class="tip" id="tip" role="tooltip" hidden></div>
<div class="toast" id="toast" role="status" hidden></div>
