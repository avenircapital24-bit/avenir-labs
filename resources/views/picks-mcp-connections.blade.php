<!doctype html>
<html lang="id">
<meta charset="utf-8">
<title>Koneksi Picks Demo</title>
<main>
    <h1>Koneksi Picks Demo</h1>
    <p>Koneksi OAuth aktif: {{ $active }}</p>
    <form method="post" action="/picks-mcp/revoke">
        @csrf
        <p>Mencabut izin akan menonaktifkan semua token OAuth Picks Demo milik Anda. ChatGPT harus meminta persetujuan ulang.</p>
        <button type="submit">Cabut semua izin</button>
    </form>
</main>
</html>