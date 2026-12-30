import { reactive } from 'vue';

/** Favorit alat gambar dan jenis grafik, satu daftar untuk Technical dan Smart Money, diingat di perangkat ini. */
const KUNCI = 'avGrafik.bintang.v1', daftar = v => (Array.isArray(v) ? v.filter(x => typeof x === 'string').slice(0, 60) : []);
function baca() { try { const x = JSON.parse(localStorage.getItem(KUNCI)) || {}; return { alat: daftar(x.alat), jenis: daftar(x.jenis) }; } catch { return { alat: [], jenis: [] }; } }
export const bintang = reactive(baca());
export function tukarBintang(k, v) {
  const i = bintang[k].indexOf(v); if (i < 0) bintang[k].push(v); else bintang[k].splice(i, 1);
  try { localStorage.setItem(KUNCI, JSON.stringify(bintang)); } catch { /* penyimpanan ditutup peramban */ }
}
