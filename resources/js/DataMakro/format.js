// Format tanggal untuk deret makro (tanggal disimpan sebagai jumlah hari sejak 1970).
import { num } from '../WatchlistV3/format.js';

const BLN = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
const pecah = d => { const x = new Date(d * 864e5); return [x.getUTCFullYear(), x.getUTCMonth(), x.getUTCDate()]; };
export const hariTgl = d => { const [y, m, h] = pecah(d); return `${h} ${BLN[m]} ${y}`; };
export const hariBulan = d => { const [y, m] = pecah(d); return `${BLN[m]} ${y}`; };
export const hariBulanPendek = d => { const [y, m] = pecah(d); return `${BLN[m]} ${String(y).slice(2)}`; };
export const hariKuartal = d => { const [y, m] = pecah(d); return `Q${Math.floor(m / 3) + 1} ${y}`; };
export const kunciBulan = k => { const [y, m] = k.split('-'); return `${BLN[m - 1]} ${y}`; };
export const keHari = iso => Math.floor(Date.parse(iso + 'T00:00:00Z') / 864e5);
export const keIso = d => new Date(d * 864e5).toISOString().slice(0, 10);

/** Angka bertanda, contoh +1,38 atau −0,31. */
export const tanda = (v, d = 2) => v == null ? '–' : (v > 0 ? '+' : v < 0 ? '−' : '') + num(Math.abs(v), d);
export const umur = d => Math.floor(Date.now() / 864e5 - d);
export { num };
