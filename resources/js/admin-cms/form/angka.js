/* ================= ANGKA =================
   Format Indonesia: titik ribuan, koma desimal. Format Inggris dikenali dari seluruh kolom atau tabel,
   bukan ditebak dari satu sel. Kalau tetap meragukan, hasilnya "ragu" dan pemakainya diberi pilihan.
   Satuan di laporan keuangan: M = miliar, T = triliun, jt = juta. */
const KALI = { rb: 1e3, ribu: 1e3, k: 1e3, jt: 1e6, juta: 1e6, mn: 1e6, mio: 1e6, million: 1e6, m: 1e9, miliar: 1e9, milyar: 1e9, milliar: 1e9, b: 1e9, bn: 1e9, billion: 1e9, t: 1e12, tn: 1e12, triliun: 1e12, trilyun: 1e12, trillion: 1e12 };
const SATUAN = Object.keys(KALI).concat('%', 'persen', 'bps', 'x', 'kali').sort((a, b) => b.length - a.length).join('|');
const POLA = new RegExp(`^([+\\-−–]?)\\s*(\\d[\\d.,]*|[.,]\\d+)(\\s*)(${SATUAN})?$`, 'i');
function baca(text) { // "Rp 1,2 triliun" -> bagian-bagiannya, null kalau bukan angka
  let s = String(text).replace(/\u200b/g, '').replace(/[\u00a0\u202f]/g, ' ').trim(), neg = false;
  const k = s.match(/^\((.*)\)(%?)$/);
  if (k) { neg = true; s = (k[1] + k[2]).trim(); }
  const rp = s.match(/^([+\-−–]?)\s*(rp\.?|idr|us\$|usd|\$)\s*/i);
  if (rp) s = rp[1] + s.slice(rp[0].length);
  s = s.replace(/(\d) (?=\d{3}(\D|$))/g, '$1');
  const m = s.match(POLA);
  if (!m) return null;
  const d = m[2], b = bentuk(d), u = (m[4] || '').toLowerCase();
  if (!b) return null;
  return { d, b, neg: neg !== /[-−–]/.test(m[1]), kali: KALI[u] || 1, jenis: KALI[u] ? 'skala' : u === 'persen' ? '%' : u === 'kali' ? 'x' : u, label: m[4] ? m[3] + m[4] : '', rp: rp ? rp[2] : '' };
}
function bentuk(d) { // 'id', 'en', '-' tanpa pemisah, '?,' dan '?.' berarti bisa dua-duanya
  const t = d.split('.').length - 1, k = d.split(',').length - 1;
  if (!t && !k) return '-';
  if (t && k) return /^\d{1,3}(\.\d{3})+,\d+$/.test(d) ? 'id' : /^\d{1,3}(,\d{3})+\.\d+$/.test(d) ? 'en' : null;
  if (k > 1) return /^\d{1,3}(,\d{3})+$/.test(d) ? 'en' : null;
  if (t > 1) return /^\d{1,3}(\.\d{3})+$/.test(d) ? 'id' : null;
  if (/^[1-9]\d{0,2}[.,]\d{3}$/.test(d)) return k ? '?,' : '?.';
  return /^\d*[.,]\d+$/.test(d) ? (k ? 'id' : 'en') : null;
}
function urai(a, f = 'id') { // nilai murni tanpa satuan, dan banyaknya angka di belakang koma
  const des = a.b === '?,' ? (f === 'en' ? '' : ',') : a.b === '?.' ? (f === 'en' ? '.' : '') : a.b === '-' ? '' : /,/.test(a.d) && /\./.test(a.d) ? (a.b === 'id' ? ',' : '.') : a.d.split(/[.,]/).length > 2 ? '' : a.b === 'id' ? ',' : '.';
  const [i, p = ''] = des ? [a.d.slice(0, a.d.lastIndexOf(des)), a.d.slice(a.d.lastIndexOf(des) + 1)] : [a.d];
  return { n: (a.neg ? -1 : 1) * Number((i.replace(/[.,]/g, '') || '0') + (p ? '.' + p : '')), des: p.length };
}
function num(text, f) { const a = baca(text); return a ? urai(a, f).n * a.kali : NaN; }
/* Tentukan format dari kumpulan angka. "luar" dipakai kalau kumpulannya sendiri tidak memberi petunjuk */
function format(texts, luar) {
  const A = texts.map(baca).filter(Boolean), ada = b => A.some(a => a.b === b), en = ada('en'), id = ada('id');
  if (en && !id) {
    // 12.5 bersama 14.200: titiknya bisa desimal, bisa ribuan
    const pasti = A.some(a => a.b === 'en' && (/,/.test(a.d) || a.d.split('.')[1].length === 3));
    return ada('?.') && !pasti ? { f: 'id', ragu: '.' } : { f: 'en', ragu: '' };
  }
  if (id) return { f: 'id', ragu: en && (ada('?,') || ada('?.')) ? (ada('?.') ? '.' : ',') : '' };
  if (luar) return { f: luar, ragu: '' };
  return { f: 'id', ragu: ada('?,') ? ',' : '' };
}
const contohRagu = (texts, r) => (texts.map(baca).find(a => a && a.b === '?' + r) || {}).d || '';
const fmt = (n, des = 2) => new Intl.NumberFormat('id-ID', Math.abs(n) >= 1e5 ? { notation: 'compact', maximumFractionDigits: 1 } : { maximumFractionDigits: des }).format(n);

/* Jumlah atau rata-rata. Satuan campur (triliun dan miliar) disamakan dulu; yang tidak sejenis ditolak */
function hitungAngka(texts, kind, f) {
  const A = texts.map(baca).filter(Boolean);
  if (!A.length) return { teks: '' };
  if (uniq(A.map(a => a.jenis)).length > 1) return { teks: '', campur: true };
  const besar = Math.max(...A.map(a => a.kali)), beda = A.some(a => a.kali !== besar), V = A.map(a => urai(a, f)), d = Math.max(...V.map(v => v.des));
  const jml = V.reduce((s, v, i) => s + v.n * (A[i].kali / besar), 0), v = Number((kind === 'rata' ? jml / A.length : jml).toPrecision(13));
  const o = beda ? { maximumFractionDigits: Math.max(3, d) } : { minimumFractionDigits: d, maximumFractionDigits: kind === 'rata' ? Math.max(d, 1) : d };
  const rp = A.every(a => a.rp) ? A[0].rp + (/^\$|\$$/.test(A[0].rp) ? '' : ' ') : '';
  return { teks: (v < 0 ? '-' : '') + rp + Math.abs(v).toLocaleString(f === 'en' ? 'en-US' : 'id-ID', o) + A.find(a => a.kali === besar).label };
}

/* Periode: 3Q25, Q1 2026, 1H26, 9M26, FY25, 2026F, Des 2026, 12 Des 2026, 31/12/2026 */
const BULAN = { jan: 1, feb: 2, mar: 3, apr: 4, mei: 5, may: 5, jun: 6, jul: 7, agu: 8, ags: 8, agt: 8, aug: 8, sep: 9, okt: 10, oct: 10, nov: 11, des: 12, dec: 12 };
function periode(s) {
  s = String(s).trim();
  const th = y => +y < 100 ? 2000 + +y : +y;
  let m;
  if ((m = s.match(/^([1-4])\s?[QK]\s?[’'-]?(\d{4}|\d{2})[AEF]?$/i)) || (m = s.match(/^[QK]([1-4])[\s’'-]*(\d{4}|\d{2})[AEF]?$/i))) return th(m[2]) + m[1] * .25;
  if ((m = s.match(/^([12])\s?[HS]\s?[’'-]?(\d{4}|\d{2})[AEF]?$/i))) return th(m[2]) + m[1] * .5;
  if ((m = s.match(/^(3|6|9|12)M\s?[’'-]?(\d{4}|\d{2})[AEF]?$/i))) return th(m[2]) + m[1] / 12;
  if ((m = s.match(/^FY\s?[’'-]?(\d{4}|\d{2})[AEF]?$/i)) || (m = s.match(/^((?:19|20)\d\d)[AEF]?$/i))) return th(m[1]) + 1;
  if ((m = s.match(/^(?:(\d{1,2})[\s-])?([a-z]{3})[a-z]*[\s’'-]+(\d{4}|\d{2})$/i)) && BULAN[m[2].toLowerCase()]) return th(m[3]) + (BULAN[m[2].toLowerCase()] - 1 + (m[1] ? m[1] / 32 : .99)) / 12;
  if ((m = s.match(/^(\d{1,2})[/.-](\d{1,2})[/.-](\d{4}|\d{2})$/)) && +m[2] <= 12) return th(m[3]) + (m[2] - 1 + m[1] / 32) / 12;
  if ((m = s.match(/^(\d{4})-(\d{2})-(\d{2})$/))) return +m[1] + (m[2] - 1 + m[3] / 32) / 12;
  return NaN;
}
