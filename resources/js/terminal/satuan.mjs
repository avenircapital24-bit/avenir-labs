/**
 * Satu cara menyingkat uang di seluruh Terminal: rb (ribu), jt (juta), M (miliar), T (triliun).
 * `satuan` menerima rupiah penuh, `satuanMiliar` menerima miliar rupiah seperti data laporan keuangan.
 * Lot dan lembar saham memakai huruf yang sama. Pembulatan tidak pernah menghasilkan "1.000 jt", langsung naik ke "1 M".
 */
export const TINGKAT = [[1e12, 'T'], [1e9, 'M'], [1e6, 'jt'], [1e3, 'rb']];
const bulat = (v, d) => Math.round(v * 10 ** d) / 10 ** d;

export function satuan(v, { desimal = 2, tetap = false, sela = ' ' } = {}) {
  if (v == null || !Number.isFinite(Number(v))) return '-';
  const a = Math.abs(Number(v)), [b, huruf] = TINGKAT.find(([t, h]) => bulat(a / (t / 1e3), h === 'rb' ? 0 : desimal) >= 1e3) ?? [1, ''];
  const d = huruf ? desimal : 0, x = bulat(a / b, d);
  return (Number(v) < 0 && x ? '-' : '') + x.toLocaleString('id-ID', { minimumFractionDigits: tetap ? d : 0, maximumFractionDigits: d }) + (huruf && sela + huruf);
}
export const satuanMiliar = (v, opsi) => satuan(v == null ? v : Number(v) * 1e9, opsi);
