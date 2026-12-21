<!doctype html>
<html lang="id">
<meta charset="utf-8">
<title>Izinkan ChatGPT — Avenir Picks Demo</title>
<main>
    <h1>Hubungkan ChatGPT ke Avenir Picks Demo?</h1>
    <p>Akses mencakup baca Watchlist Trading dan Investing serta portofolio Picks.
        @if (config('services.picks_mcp.allow_write') === true)
            Pencatatan keputusan dan konfirmasi entry model demo juga diizinkan.
        @else
            Operasi tulis tidak diizinkan.
        @endif
        Tidak ada akses broker atau produksi.
    </p>
    <form method="post" action="/picks-mcp/authorize">
        @csrf
        <p>Access token berlaku maksimal satu jam dan dapat diperbarui otomatis selama izin masih aktif.</p>
        <button type="submit">Izinkan sampai dicabut</button>
    </form>
    <p>Tutup halaman ini untuk membatalkan.</p>
    <p>Kelola atau cabut izin di <a href="/picks-mcp/connections">Koneksi Picks Demo</a>.</p>
</main>
</html>