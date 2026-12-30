// Format angka dan tanggal Indonesia, dipakai server dan browser.
export const sah = x => typeof x === 'number' && Number.isFinite(x);
export const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
export const num = (v, d = 2) => v == null || !Number.isFinite(+v) ? '–' : Number(v).toLocaleString('id-ID', { minimumFractionDigits: d, maximumFractionDigits: d }).replace(/^-(?=[0,.]*$)/, '').replace('-', '−');
/** Persen bertanda, contoh +3,5%. */
export const pct = (v, d = 1) => v == null || !Number.isFinite(+v) ? '–' : (v > 0 ? '+' : v < 0 ? '−' : '') + num(Math.abs(v), d) + '%';
export const rp = v => sah(v) ? Math.round(v).toLocaleString('id-ID') : '–';
const BULAN = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
const HARI = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
const pecah = s => s.split('-').map(Number);
export const tglPanjang = s => { if (!s) return '–'; const [y, m, d] = pecah(s); return `${d} ${BULAN[m - 1]} ${y}`; };
export const tgl = s => { if (!s) return '–'; const [y, m, d] = pecah(s); return `${d} ${m === 8 ? 'Agu' : BULAN[m - 1].slice(0, 3)} ${y}`; };
export const tglPendek = s => { const [, m, d] = s.split('-'); return `${d}/${m}`; };
export const hari = s => HARI[new Date(s + 'T00:00:00Z').getUTCDay()];
/** Rupiah ringkas dengan jt (juta), B (miliar), T (triliun): Rp1,25 T, Rp340,5 B, Rp12,0 jt. Jutaan tidak ditulis M, karena sesudah Rp terbaca miliar. */
export const uang = v => v == null ? '–' : (v < 0 ? '−' : '') + 'Rp' + (a => a >= 1e12 ? num(a / 1e12, 2) + ' T' : a >= 1e9 ? num(a / 1e9, 1) + ' B' : a >= 1e6 ? num(a / 1e6, 1) + ' jt' : num(a, 0))(Math.abs(v));
