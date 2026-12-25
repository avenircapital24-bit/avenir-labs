// Membaca berkas ekspor database (app/Services/WatchlistV3/DatasetExporter.php) menjadi deret per saham.
import { createReadStream, readFileSync } from 'node:fs';
import { createInterface } from 'node:readline';
import { join } from 'node:path';

export const bacaJson = (dir, nama) => JSON.parse(readFileSync(join(dir, nama), 'utf8'));
const angka = s => s === '' || s === undefined ? null : Number(s);
const harga = s => { const x = angka(s); return x > 0 ? x : null; };

export async function bacaHarga(dir) {
  const { pakai: days } = bacaJson(dir, 'sesi.json'), nama = new Map(bacaJson(dir, 'emiten.json').map(m => [m.code, m.name]));
  const idx = new Map(days.map((d, i) => [d, i])), N = days.length, e = {};
  for await (const baris of createInterface({ input: createReadStream(join(dir, 'harga.tsv')), crlfDelay: Infinity })) {
    const r = baris.split('\t'), i = idx.get(r[1]);
    if (i === undefined) continue;
    let s = e[r[0]];
    if (!s) { s = e[r[0]] = { n: nama.get(r[0]) || r[0], ls: null, ts: null, bo: null }; for (const k of ['o', 'h', 'l', 'c', 'v', 'val', 'f', 'fn']) s[k] = new Array(N).fill(null); }
    s.o[i] = harga(r[2]); s.h[i] = harga(r[3]); s.l[i] = harga(r[4]); s.c[i] = harga(r[5]);
    s.v[i] = angka(r[6]); s.val[i] = angka(r[7]); s.f[i] = angka(r[8]); s.fn[i] = angka(r[9]);
    if (Number(r[10]) > 0) s.ls = Number(r[10]);
    if (Number(r[11]) > 0) s.ts = Number(r[11]);
    const bid = angka(r[12]), offer = angka(r[13]);
    if (bid != null && offer != null && bid + offer > 0) { s.bo ||= new Array(N).fill(null); s.bo[i] = 100 * (bid - offer) / (bid + offer); }
  }
  for (const s of Object.values(e)) s.ts ??= s.ls; // weight_for_index kosong: turnover memakai saham tercatat
  return { days, e };
}

const KUNCI = ['o', 'h', 'l', 'c', 'v', 'val', 'f', 'fn', 'bo'];
/** Jendela n sesi terakhir. Saham tanpa satu pun harga di jendela itu tidak ikut. */
export function jendela(uni, n) {
  const a = Math.max(0, uni.days.length - n), e = {};
  for (const [k, s] of Object.entries(uni.e)) {
    if (!s.c.slice(a).some(x => x)) continue;
    e[k] = { ...s };
    for (const x of KUNCI) e[k][x] = s[x] ? s[x].slice(a) : null;
  }
  return { days: uni.days.slice(a), e };
}

/* Nilai indeks yang bisa dipercaya. Bila satu bulan punya nilai bertanggal Sabtu atau Minggu, tanggal bulan itu tertukar
   saat impor, jadi seluruh nilainya tidak dipakai. Celah dibiarkan kosong, tidak diisi perkiraan. */
export function bersihkanIndeks(rows, days) {
  const akhirPekan = d => [0, 6].includes(new Date(d + 'T00:00:00Z').getUTCDay());
  const rusak = new Set(rows.filter(([d]) => akhirPekan(d)).map(([d]) => d.slice(0, 7))), sesi = new Set(days);
  const nilai = new Map(rows.filter(([d, v]) => v > 0 && sesi.has(d) && !rusak.has(d.slice(0, 7))));
  return { nilai, bulanRusak: [...rusak].sort(), kosong: days.filter(d => !nilai.has(d)) };
}
