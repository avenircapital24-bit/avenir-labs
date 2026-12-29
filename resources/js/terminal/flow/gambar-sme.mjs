/**
 * Gambar di grafik Smart Money, disimpan di perangkat per emiten. Titiknya disimpan menurut tanggal, bukan nomor bar,
 * karena jumlah barnya berubah kalau ada sesi baru atau tanggalnya diganti.
 */
const KUNCI = 'avSme.gambar.v1', PALING = 60;
const semua = () => { try { return JSON.parse(localStorage.getItem(KUNCI)) || {}; } catch { return {}; } };

// Titik di luar rentang yang sedang dibuka ditaruh kira-kira di kiri atau kanan grafik (5 sesi per 7 hari), dan tanggal aslinya ikut dibawa
const sesi = (a, b) => Math.round((Date.parse(b) - Date.parse(a)) / 864e5 * 5 / 7), geserHari = (t, n) => new Date(Date.parse(t) + Math.round(n * 7 / 5) * 864e5).toISOString().slice(0, 10);

export function keTanggal(daftar, dates) {
  const akhir = dates.length - 1;
  return daftar.map(g => ({ ...g, pts: g.pts.map(q => {
    if (q.t && q.i === q.i0) return { t: q.t, s: q.s, p: q.p };   // tidak digeser sejak dibaca
    const k = Math.floor(q.i), s = +(q.i - k).toFixed(3);
    return { t: k < 0 ? geserHari(dates[0], k) : k > akhir ? geserHari(dates[akhir], k - akhir) : dates[k], s, p: q.p };
  }) }));
}
export function keBar(daftar, dates) {
  const akhir = dates.length - 1, cari = t => { let a = 0, b = dates.length; while (a < b) { const m = (a + b) >> 1; if (dates[m] < t) a = m + 1; else b = m; } return a; };
  const letak = t => (t < dates[0] ? sesi(dates[0], t) : t > dates[akhir] ? akhir + sesi(dates[akhir], t) : cari(t));
  return daftar.map(g => ({ ...g, pts: g.pts.map(q => { const i = letak(q.t) + q.s; return { i, p: q.p, t: q.t, s: q.s, i0: i }; }) }));
}
export const bacaGambar = (kode, dates) => (dates.length ? keBar(semua()[kode] ?? [], dates) : []);
export function simpanGambar(kode, daftar, dates) {
  const x = semua(); delete x[kode]; if (daftar.length) x[kode] = keTanggal(daftar, dates);
  const kunci = Object.keys(x); if (kunci.length > PALING) delete x[kunci[0]];   // yang paling lama tidak disentuh
  try { localStorage.setItem(KUNCI, JSON.stringify(x)); } catch { /* penyimpanan ditutup peramban */ }
}
