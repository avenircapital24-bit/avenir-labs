// Mengambil data dari berkas HTML dasbor makro menjadi JSON untuk halaman Data Makro.
// Jalankan setiap domestik.html atau global.html diganti: node scripts/data-makro/ekstrak.mjs
import { readFileSync, writeFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';

const akar = new URL('../../', import.meta.url), sumber = n => readFileSync(new URL(`resources/views/dashboard-makro/${n}.html`, akar), 'utf8');

/** Mengambil satu nilai literal (objek atau larik) sesudah penanda, dengan mencocokkan kurung dan melewati isi teks. */
function ambil(teks, penanda) {
  const i = teks.indexOf(penanda);
  if (i < 0) throw new Error(`Penanda tidak ditemukan: ${penanda}`);
  let j = i + penanda.length, dalam = 0, petik = null; const awal = j;
  for (; j < teks.length; j++) {
    const h = teks[j];
    if (petik) { if (h === '\\') j++; else if (h === petik) petik = null; continue; }
    if (h === '"' || h === "'" || h === '`') petik = h;
    else if (h === '{' || h === '[') dalam++;
    else if ((h === '}' || h === ']') && --dalam === 0) break;
  }
  return JSON.parse(JSON.stringify(runInNewContext(`(${teks.slice(awal, j + 1)})`)));
}
/** Titik desimal menjadi koma, tanpa mengubah jam. */
const koma = s => s.replace(/(\d)\.(\d)/g, '$1,$2');
const polos = s => s.replace(/<[^>]+>/g, '').replace(/&gt;/g, '>').replace(/&lt;/g, '<').replace(/&amp;/g, '&').replace(/\s+/g, ' ').trim();
/** Baris tabel HTML menjadi [[isi, keterangan, arah], ...]. Kolom jam tidak diubah formatnya. */
const tabel = (html, jam = -1) => [...html.matchAll(/<tr>(.*?)<\/tr>/gs)].map(m => [...m[1].matchAll(/<td([^>]*)>(.*?)<\/td>/gs)].map((s, k) => {
  const ket = /<span class="e">(.*?)<\/span>/s.exec(s[2]), isi = polos(s[2].replace(/<span class="e">.*?<\/span>/s, '')), f = k === jam ? x => x : koma;
  return [f(isi), ket ? f(polos(ket[1])) : '', /class="(up|dn)"/.exec(s[1] + s[2])?.[1] || ''];
})).filter(b => b.length);
const antara = (t, a, b) => { const i = t.indexOf(a), j = t.indexOf(b, i); if (i < 0 || j < 0) throw new Error(`Bagian tidak ditemukan: ${a}`); return t.slice(i, j); };

const d = sumber('domestik'), DM = ambil(d, 'const DM=');
delete DM.E.board; // tabel indikator selalu dari database
writeFileSync(new URL('resources/data-makro/domestik.json', akar), JSON.stringify({ ...DM, per: ambil(d, 'window.DMASOF='), silang: ambil(d, 'window.QX='), kejutan: tabel(antara(d, "$('dmsur').innerHTML=", ';\n')) }));

const g = sumber('global'), resesi = ambil(g, 'const R=');
writeFileSync(new URL('resources/data-makro/global.json', akar), JSON.stringify({
  D: ambil(g, 'const D='), seri: ambil(g, 'const SER='), Q: ambil(g, 'const Q='), hitung: ambil(g, 'const S2='), P: ambil(g, 'const PJ='), indeks: ambil(g, 'const IDX='), peta: ambil(g, ',MP='),
  aset: ambil(g, 'window.AX='), silang: ambil(g, 'window.QX='), resesi, rilis: tabel(antara(g, '<table class="ktab">', '</table>'), 1), kejutan: tabel(antara(g, 'Kejutan data terakhir', '</table>')),
}));
console.log('Selesai: resources/data-makro/domestik.json dan global.json');
