/* ---------- Tombol kembali di HP ----------
   Panel, menu kecil, dan pencarian di HP nyaris setinggi layar, jadi orang mengiranya halaman baru. Selama ada yang terbuka, riwayat ditambah
   satu langkah (LAPIS.ada). Kembali menutup yang paling atas dulu. Kalau ditutup lewat tombolnya, langkah itu dibuang lagi,
   dan kalau dari situ pindah halaman, langkah itu dipakai buat halaman barunya. Jadi satu kali kembali selalu satu langkah yang kelihatan. */
const LAPIS = { ada: false, buang: false, tunda: null, jadwal: 0, pergi: false };
const adaLapis = () => !wide() && (S.stack.length > 0 || !$('menu').hidden || !!$('pal')?.open);
function selaras() { if (!LAPIS.jadwal) LAPIS.jadwal = setTimeout(() => {
  LAPIS.jadwal = 0; if (LAPIS.buang || LAPIS.pergi) return;
  const perlu = adaLapis(); if (perlu === LAPIS.ada) return;
  if (perlu) { try { history.pushState({ lapis: 1 }, ''); LAPIS.ada = true; } catch { /* riwayat nggak boleh diubah, misalnya di bingkai tertutup */ } } else buangLapis();
}, 0); }
function buangLapis() {
  LAPIS.ada = false; LAPIS.buang = true; history.back();
  setTimeout(() => { if (LAPIS.buang) selesaiBuang(); }, 700);
}
function selesaiBuang() { LAPIS.buang = false; const t = LAPIS.tunda; LAPIS.tunda = null; if (t) pergi(t); else selaras(); }
function tutupAtas() { if ($('pal')?.open) $('pal').close(); else if (!$('menu').hidden) unmenu(); else if (S.stack.length > 1) ACT.pop(); else if (S.stack.length) closeD(); }
addEventListener('popstate', e => {
  if (LAPIS.buang) return selesaiBuang();
  const lapis = !!e.state?.lapis;
  if (LAPIS.ada && !lapis) { LAPIS.ada = false; tutupAtas(); selaras(); }
  /* Maju lagi ke langkah yang panelnya sudah ditutup: dilewati, supaya nggak ada langkah kosong */
  else if (!LAPIS.ada && lapis) buangLapis();
});
/* Semua pindah halaman dari kode lewat sini */
function pergi(ke) {
  if (ke[0] !== '#') return keluarHalaman(ke);
  if (LAPIS.buang) { LAPIS.tunda = ke; return; }
  if (location.hash === ke) { if (LAPIS.ada) { if ($('pal')?.open) $('pal').close(); unmenu(); if (S.stack.length) closeD(); } return; }
  const ganti = LAPIS.ada; LAPIS.ada = false;
  try { history[ganti ? 'replaceState' : 'pushState'](null, '', ke); } catch { location.hash = ke; return; }
  route();
}
/* Halaman di luar dashboard (situs, profil, dashboard lama). Menunya ikut menutup, tapi langkah tambahannya jangan dibuang lewat history.back():
   browser membatalkan halaman yang sedang dibuka, jadi tombolnya kelihatan nggak jalan di HP. Langkah itu dipakai buat halaman barunya. */
function keluarHalaman(ke) {
  if (LAPIS.buang) { LAPIS.tunda = ke; return; }
  berangkat(); location[LAPIS.ada ? 'replace' : 'assign'](ke);
}
/* Selama halaman barunya ditunggu, riwayat nggak disentuh. Kalau sesudah 15 detik masih di sini (dihentikan atau sinyalnya putus), kembali seperti biasa. */
function berangkat() { LAPIS.pergi = true; clearTimeout(LAPIS.batas); LAPIS.batas = setTimeout(() => { LAPIS.pergi = false; selaras(); }, 15000); }
/* Tautan ke luar dashboard yang diketuk waktu menu kecil terbuka. Tab baru dan unduhan nggak ikut, karena halaman ini tetap terbuka. */
function tautanLuar(e) {
  if ($('menu').hidden || e.button || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return null;
  const a = e.target.closest('a[href]'); return a && !a.target && !a.hasAttribute('download') && a.getAttribute('href')[0] !== '#' ? a.getAttribute('href') : null;
}
/* Kembali ke dashboard yang masih disimpan browser: susunannya dicocokkan lagi */
addEventListener('pageshow', e => { if (!e.persisted) return; LAPIS.pergi = false; LAPIS.ada = !!history.state?.lapis; selaras(); });
