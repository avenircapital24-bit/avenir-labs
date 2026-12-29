/** Huruf satuan menu Flow. Menu Terminal lain di Live tetap memakai rb, jt, M, T dari `satuan.mjs`, jadi daftarnya berdiri sendiri. */
const TINGKAT = [[1e12, 'T'], [1e9, 'B'], [1e6, 'M'], [1e3, 'K']];

/** Satu cara menulis angka untuk seluruh menu Flow: K (ribu), M (juta), B (miliar), T (triliun). */
const angka = (v, d) => v.toLocaleString('id-ID', { minimumFractionDigits: d, maximumFractionDigits: d });

export function ringkas(v) {
  if (v == null || !Number.isFinite(v)) return '-';
  const a = Math.abs(v), minus = v < 0 ? '−' : '';
  for (const [b, s] of TINGKAT) {
    const n = a / b;
    if (n < 0.9995) continue;
    return `${minus}${angka(n, n >= 99.95 ? 0 : n >= 9.995 || s === 'K' ? 1 : 2)}${s}`;
  }
  return minus + angka(a, 0);
}
export const tanda = v => (v > 0 ? '+' : '') + ringkas(v);
export const harga = v => (v == null || !Number.isFinite(v) ? '-' : angka(v, v < 100 && Math.round(v * 10) % 10 ? 1 : 0));
export const persen = (v, d = 1) => (v == null || !Number.isFinite(v) ? '-' : (v < 0 ? '−' : '') + angka(Math.abs(v) * 100, d) + '%');
export const persenTanda = (v, d = 1) => (v > 0 ? '+' : '') + persen(v, d);
export const poin = (v, d = 1) => (v == null || !Number.isFinite(v) ? '-' : (v > 0 ? '+' : v < 0 ? '−' : '') + angka(Math.abs(v), d));

const BULAN = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
const BULAN_PANJANG = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
/** '2026-12-23' menjadi '23 Des 2026', atau '23 Des' tanpa tahun. */
export function tanggal(d, tahun = true) {
  if (!d) return '-';
  const [y, m, h] = d.split('-').map(Number);
  return `${h} ${BULAN[m - 1]}${tahun ? ' ' + y : ''}`;
}
export function rentang(a, b) {
  if (a === b) return tanggal(a);
  return a.slice(0, 4) === b.slice(0, 4) ? `${tanggal(a, false)} sampai ${tanggal(b)}` : `${tanggal(a)} sampai ${tanggal(b)}`;
}
/** Untuk tombol: '23 Des 26', atau '2 Des - 23 Des 26'. */
export function rentangPendek(a, b) {
  const t = (d, tahun) => tanggal(d, false) + (tahun ? ` ${d.slice(2, 4)}` : '');
  return a === b ? t(a, true) : `${t(a, a.slice(0, 4) !== b.slice(0, 4))} - ${t(b, true)}`;
}
export const bulan = (y, m) => `${BULAN_PANJANG[m - 1]} ${y}`;
export const rasio = (v, d = 1) => (v == null || !Number.isFinite(v) ? '-' : angka(v, d) + '×');
export const rupiah = v => (v == null || !Number.isFinite(v) ? '-' : `${v < 0 ? '−' : ''}Rp${ringkas(Math.abs(v))}`);
