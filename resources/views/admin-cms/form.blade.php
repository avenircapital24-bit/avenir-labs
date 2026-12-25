{{-- Editor admin dan editor mitra memakai halaman yang sama. $mitra menghilangkan bagian yang cuma milik tim. --}}
@php($mitra = $mitra ?? false)
@php($kembali = $mitra ? route('mitra.dashboard', [], false) : '/admin/dashboard')
<!DOCTYPE html>
<html lang="id" data-theme="gelap">
<head>
<meta charset="utf-8">
<title>Editor | AvenirLabs</title>
<meta name="robots" content="noindex, nofollow">
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<link rel="icon" href="/favicon.png?v=2" type="image/png" sizes="64x64">
{{-- Mode terang atau gelap ikut pilihan di halaman depan, dipasang sebelum halamannya digambar --}}
<script>try{if(localStorage.getItem('avenir-theme')==='light')document.documentElement.dataset.theme='terang'}catch(e){}</script>
@vite(['resources/css/admin-cms/form.css', 'resources/js/admin-cms/form.js'])
<script>window.AVENIR_CMS=@json($cms, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)</script>
</head>
<body{!! $mitra ? ' class="mitra"' : '' !!}>
@include('admin-cms._form')
</body>
</html>
