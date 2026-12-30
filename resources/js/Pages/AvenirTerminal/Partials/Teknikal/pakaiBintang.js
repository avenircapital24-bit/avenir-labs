import { reactive } from 'vue';
import { ALAMAT_FAVORIT, buatFavorit } from '@/terminal/grafik/favorit.mjs';

/** Favorit alat gambar, jenis grafik, dan indikator. Satu daftar untuk Technical dan Smart Money, tersimpan di akun. */
export const bintang = reactive({ alat: [], jenis: [], indikator: [] });
function kepala() {
  const h = { 'Content-Type': 'application/json', Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, m = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
  if (m) h['X-XSRF-TOKEN'] = decodeURIComponent(m[1]); return h;
}
async function minta(method, isi) {
  const r = await fetch(ALAMAT_FAVORIT, { method, credentials: 'same-origin', headers: kepala(), ...(isi ? { body: JSON.stringify({ favorit: isi }) } : {}) }), x = await r.json();
  if (!r.ok || x?.success !== true) throw new Error(`HTTP ${r.status}`); return x.favorit;
}
const F = buatFavorit({ isi: bintang, minta, gudang: () => { try { return window.localStorage; } catch { return null; } }, ubah: () => window.AvInd?.favBerubah?.() });
export const mulaiBintang = F.mulai, tukarBintang = F.tukar;
// dialog Indikator dimuat sebagai skrip biasa, jadi membacanya lewat window
if (typeof window !== 'undefined') window.AvFavorit = { daftar: () => [...bintang.indikator], tukar: id => F.tukar('indikator', id) };
