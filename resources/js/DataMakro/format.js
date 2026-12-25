// Format tanggal untuk deret makro (tanggal disimpan sebagai jumlah hari sejak 1970).
import { num } from '../WatchlistV3/format.js';

const BLN = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
const pecah = d => { const x = new Date(d * 864e5); return [x.getUTCFullYear(), x.getUTCMonth(), x.getUTCDate()]; };
export const hariTgl = d => { const [y, m, h] = pecah(d); return `${h} ${BLN[m]} ${y}`; };
export const hariBulan = d => { const [y, m] = pecah(d); return `${BLN[m]} ${y}`; };
export const hariBulanPendek = d => { const [y, m] = pecah(d); return `${BLN[m]} ${String(y).slice(2)}`; };
export const hariKuartal = d => { const [y, m] = pecah(d); return `${Math.floor(m / 3) + 1}Q${String(y).slice(2)}`; };
export const kunciBulan = k => { const [y, m] = k.split('-'); return `${BLN[m - 1]} ${y}`; };
export const keHari = iso => Math.floor(Date.parse(iso + 'T00:00:00Z') / 864e5);
export const keIso = d => new Date(d * 864e5).toISOString().slice(0, 10);

/** Rentang tanggal rapat, contoh 19–20 Jan 2027. */
export function hariRentang([a, b]) {
  const [y1, m1, h1] = pecah(keHari(a)), [y2, m2, h2] = pecah(keHari(b || a));
  return y1 === y2 && m1 === m2 ? `${h1 === h2 ? h1 : `${h1}–${h2}`} ${BLN[m1]} ${y1}` : y1 === y2 ? `${h1} ${BLN[m1]}–${h2} ${BLN[m2]} ${y1}` : `${hariTgl(keHari(a))}–${hariTgl(keHari(b))}`;
}

/** Angka bertanda, contoh +1,38 atau −0,31. */
export const tanda = (v, d = 2) => v == null ? '–' : (v > 0 ? '+' : v < 0 ? '−' : '') + num(Math.abs(v), d);
export const umur = d => Math.floor(Date.now() / 864e5 - d);
export { num };
