/** Bantuan pemilih tanggal Flow. Tanggal selalu teks 'YYYY-MM-DD', jadi bisa dibandingkan langsung. */
const BULAN = ['jan', 'feb', 'mar', 'apr', 'mei', 'jun', 'jul', 'agu', 'sep', 'okt', 'nov', 'des'];

/** Hari data terakhir pada atau sebelum d; kalau d sebelum hari pertama, hari pertama. */
export function sesiPada(hari, d) {
  let a = 0, b = hari.length - 1;
  while (a < b) { const t = (a + b + 1) >> 1; if (hari[t] <= d) a = t; else b = t - 1; }
  return hari[a];
}
export const jepit = (d, awal, akhir) => (d < awal ? awal : d > akhir ? akhir : d);

/** Membaca '23/12/2026', '23-12-26', '23 Des 2026', atau '2026-12-23'. Tanggal yang tidak ada (31 Feb) menjadi null. */
export function bacaTanggal(teks) {
  const t = String(teks).trim().toLowerCase(); let y, m, d, c;
  if ((c = t.match(/^(\d{4})[-/. ](\d{1,2})[-/. ](\d{1,2})$/))) [, y, m, d] = c.map(Number);
  else if ((c = t.match(/^(\d{1,2})[-/. ](\d{1,2})[-/. ](\d{4}|\d{2})$/))) [, d, m, y] = c.map(Number);
  else if ((c = t.match(/^(\d{1,2})[-/. ]([a-z]{3,9})[-/. ](\d{4}|\d{2})$/))) { d = +c[1]; m = BULAN.indexOf(c[2].slice(0, 3)) + 1; y = +c[3]; }
  else return null;
  if (y < 100) y += 2000;
  const x = new Date(Date.UTC(y, m - 1, d));
  return x.getUTCFullYear() === y && x.getUTCMonth() === m - 1 && x.getUTCDate() === d ? x.toISOString().slice(0, 10) : null;
}
