/**
 * Indikator tambahan grafik Technical: definisi dan rumusnya. Mesin Terminal (IND_DEFS, indCompute) dan dialog Indikator
 * mengambilnya lewat `window.AvIndLanjut`, dan batas parameternya harus sama dengan IND_SPECS di ChartDrawingController.
 * Semua rumus dihitung hanya dari bar yang punya harga penutupan; hari tanpa data dilewati, lalu hasilnya dikembalikan ke tempatnya.
 * Hasilnya dibandingkan dengan hitungan pembanding di tests/js/indikator-lanjut.test.mjs.
 */
import { teksVolume as satuan } from './pengaturan.mjs';

const n1 = (k, label, def, min, max, step = 1) => ({ k, label, def, min, max, step }), P = (def, min = 2, max = 500) => n1('n', 'Periode', def, min, max);
const RATA = 'Moving Average', PITA = 'Pita dan Kanal', TREN = 'Tren', OSI = 'Osilator', VOL = 'Volume', BURSA = 'Asing dan Frekuensi', SEBAR = 'Volatilitas';
const NAIK = '#22c98d', TURUN = '#ff5c72', BIRU = '#4d9fff', KUNING = '#e0a940';
const koma = d => x => x.toLocaleString('id-ID', { minimumFractionDigits: d, maximumFractionDigits: d }), persen = d => x => `${koma(d)(x)}%`;

/* ---------- rumus dasar; deretnya boleh kosong di depan, tidak di tengah ---------- */
const awal = a => { const k = a.findIndex(v => v != null && Number.isFinite(v)); return k < 0 ? a.length : k; };
const deret = (n, f) => Array.from({ length: n }, (_, i) => f(i));
export function sma(a, n) { const m = awal(a); return deret(a.length, i => { if (i - m < n - 1) return null; let s = 0; for (let k = 0; k < n; k++) s += a[i - k]; return s / n; }); }
/** Rata-rata eksponensial, dimulai dari rata-rata sederhana n nilai pertama. `k` bobot nilai terbarunya. */
export function ema(a, n, k = 2 / (n + 1)) { const m = awal(a), o = new Array(a.length).fill(null); let s = 0, e = null; for (let i = m; i < a.length; i++) { if (e == null) { s += a[i]; if (i - m === n - 1) e = s / n; } else e += (a[i] - e) * k; o[i] = e; } return o; }
/** Rata-rata Wilder, bobotnya 1/n. */
export const smma = (a, n) => ema(a, n, 1 / n);
export function wma(a, n) { const m = awal(a), b = n * (n + 1) / 2; return deret(a.length, i => { if (i - m < n - 1) return null; let s = 0; for (let k = 0; k < n; k++) s += a[i - k] * (n - k); return s / b; }); }
/** Jumlah n bar terakhir, dijumlah ulang tiap bar supaya jendela yang isinya nol benar-benar nol. */
const jumlah = (a, n) => { const m = awal(a); return deret(a.length, i => { if (i - m < n - 1) return null; let s = 0; for (let k = 0; k < n; k++) s += a[i - k]; return s; }); };
const gabung = (f, ...d) => d[0].map((_, i) => (d.some(x => x[i] == null) ? null : f(...d.map(x => x[i]))));
const maks = (a, n) => deret(a.length, i => (i < n - 1 ? null : Math.max(...a.slice(i - n + 1, i + 1)))), min = (a, n) => deret(a.length, i => (i < n - 1 ? null : Math.min(...a.slice(i - n + 1, i + 1))));
const beda = (a, k = 1) => a.map((v, i) => (i < k || v == null || a[i - k] == null ? null : v - a[i - k]));
/** Simpangan baku; `contoh` membaginya dengan n - 1. */
const sebaran = (a, n, contoh = false) => { const m = sma(a, n); return a.map((_, i) => { if (m[i] == null) return null; let s = 0; for (let k = 0; k < n; k++) s += (a[i - k] - m[i]) ** 2; return Math.sqrt(s / (contoh ? n - 1 : n)); }); };
const rentangAsli = ({ h, l, c }) => c.map((_, i) => (i ? Math.max(h[i], c[i - 1]) - Math.min(l[i], c[i - 1]) : h[i] - l[i]));
/** Garis regresi linear n bar terakhir, nilainya di bar itu sendiri. */
function regresi(a, n) { const sx = n * (n - 1) / 2, sxx = (n - 1) * n * (2 * n - 1) / 6; return deret(a.length, i => { if (i < n - 1) return null; let sy = 0, sxy = 0; for (let k = 0; k < n; k++) { const y = a[i - n + 1 + k]; sy += y; sxy += k * y; } const m = (n * sxy - sx * sy) / (n * sxx - sx * sx); return (sy - m * sx) / n + m * (n - 1); }); }
/** Rata-rata adaptif Kaufman: cepat saat harga searah, lambat saat bolak-balik. */
function kama(c, n) {
  const o = new Array(c.length).fill(null), a = 2 / 3, b = 2 / 31; let k = c[n - 1];
  for (let i = n; i < c.length; i++) { let g = 0; for (let j = i - n + 1; j <= i; j++) g += Math.abs(c[j] - c[j - 1]); const e = g ? Math.abs(c[i] - c[i - n]) / g : 0; k += (c[i] - k) * (e * (a - b) + b) ** 2; o[i] = k; }
  return o;
}
/** Volume aliran uang: volume dikali letak penutupan di antara tertinggi dan terendah, dari -1 sampai 1. */
const aliran = ({ h, l, c, v }) => c.map((x, i) => (h[i] > l[i] ? (2 * x - h[i] - l[i]) / (h[i] - l[i]) * v[i] : 0));
const kumulatif = a => { let s = 0; return a.map(x => (s += x ?? 0)); };
/**
 * Puncak fraktal seperti di TradingView: n bar sesudahnya harus lebih rendah. Sebelumnya boleh ada sampai empat bar yang sama tinggi atau
 * lebih rendah, lalu n bar yang lebih rendah. Jadi puncak rata ditandai sekali, di bar terakhirnya. `tanda` -1 untuk lembah.
 */
function puncak(a, i, n, tanda) {
  const x = a[i] * tanda; for (let k = 1; k <= n; k++) if (!(a[i + k] * tanda < x)) return false;
  for (let m = 0; m <= 4 && i - m - n >= 0; m++) { if (m && !(a[i - m] * tanda <= x)) return false; let sah = true; for (let k = 1; k <= n && sah; k++) sah = a[i - m - k] * tanda < x; if (sah) return true; }
  return false;
}
/** Beli dikurangi jual asing; kosong kalau hari itu tidak ada datanya. */
const netAsing = B => B.fb.map((x, i) => (x == null || B.fs[i] == null ? null : x - B.fs[i]));
/** Jumlah berjalan yang mulai di data pertama; hari tanpa data meneruskan nilai sebelumnya. */
const berjalan = a => { let s = null; return a.map(x => { if (x != null) s = (s ?? 0) + x; return s; }); };
/** Jumlah n bar terakhir dari yang ada datanya; kosong sebelum n bar sejak data pertama, atau kalau tidak satu pun ada. */
const jumlahAda = (a, n) => { const m = awal(a); return deret(a.length, i => { if (i - m < n - 1) return null; let s = null; for (let k = i - n + 1; k <= i; k++) if (a[k] != null) s = (s ?? 0) + a[k]; return s; }); };
/** Banyak bar dalam setahun menurut jarak antar tanggalnya: harian 252, mingguan 52, bulanan 12. */
function barSetahun(t) { const d = []; for (let i = Math.max(1, t.length - 40); i < t.length; i++) d.push((Date.parse(t[i]) - Date.parse(t[i - 1])) / 864e5); const m = d.sort((a, b) => a - b)[d.length >> 1] ?? 1; return m < 5 ? 252 : m < 15 ? 52 : 12; }

const garis = (data, color, lain) => ({ data, color, ...lain }), satu = f => (B, p, w) => ({ lines: [garis(f(B, p), w)] });
const warnaHist = d => d.map((v, i) => (v == null ? null : i && d[i - 1] != null && v < d[i - 1] ? 'rgba(255,92,114,.75)' : 'rgba(34,201,141,.75)'));

/**
 * `warna: true` berarti garisnya satu warna dan boleh diganti pemakai. `hitung(B, p, w)` menerima bar tanpa lubang
 * { o, h, l, c, v, t }, parameter, dan warna; keluarannya bentuk yang sama dengan indCompute. `geser` memajukan garis sekian bar.
 */
const D = {
  hma: { name: 'Hull Moving Average', abbr: 'HMA', group: RATA, pane: 'price', p: [P(9)], color: '#4dd0e1', warna: true, desc: 'Rata-rata yang mulus tetapi cepat mengikuti harga', hitung: satu(({ c }, { n }) => wma(gabung((a, b) => 2 * a - b, wma(c, Math.max(1, Math.floor(n / 2))), wma(c, n)), Math.max(1, Math.floor(Math.sqrt(n))))) },
  dema: { name: 'Double EMA', abbr: 'DEMA', group: RATA, pane: 'price', p: [P(20)], color: '#22c98d', warna: true, desc: 'EMA yang ketertinggalannya dikurangi sekali', hitung: satu(({ c }, { n }) => { const a = ema(c, n), b = ema(a, n); return gabung((x, y) => 2 * x - y, a, b); }) },
  tema: { name: 'Triple EMA', abbr: 'TEMA', group: RATA, pane: 'price', p: [P(20)], color: '#ff9f43', warna: true, desc: 'EMA yang ketertinggalannya dikurangi dua kali', hitung: satu(({ c }, { n }) => { const a = ema(c, n), b = ema(a, n), d = ema(b, n); return gabung((x, y, z) => 3 * x - 3 * y + z, a, b, d); }) },
  vwma: { name: 'Volume Weighted MA', abbr: 'VWMA', group: RATA, pane: 'price', p: [P(20)], color: '#f78fb3', warna: true, desc: 'Rata-rata penutupan yang ditimbang volume', hitung: satu(({ c, v }, { n }) => gabung((a, b) => (b ? a / b : null), sma(c.map((x, i) => x * v[i]), n), sma(v, n))) },
  smma: { name: 'Smoothed Moving Average', abbr: 'SMMA', group: RATA, pane: 'price', p: [P(14)], color: '#b794f6', warna: true, desc: 'Rata-rata Wilder, lebih lambat daripada EMA', hitung: satu(({ c }, { n }) => smma(c, n)) },
  lsma: { name: 'Least Squares MA', abbr: 'LSMA', group: RATA, pane: 'price', p: [P(25)], color: '#4d9fff', warna: true, desc: 'Ujung garis regresi linear periode n', hitung: satu(({ c }, { n }) => regresi(c, n)) },
  kama: { name: 'Kaufman Adaptive MA', abbr: 'KAMA', group: RATA, pane: 'price', p: [P(10)], color: '#4dd0e1', warna: true, desc: 'Cepat saat harga searah, lambat saat bolak-balik', hitung: satu(({ c }, { n }) => kama(c, n)) },
  env: { name: 'Envelope', abbr: 'ENV', group: PITA, pane: 'price', p: [P(20), n1('k', 'Jarak %', 10, 0.1, 50, 0.1)], color: '#9aa5b1', warna: true, desc: 'Pita berjarak persen tetap dari rata-rata', hitung: ({ c }, { n, k }, w) => { const m = sma(c, n), f = z => m.map(x => (x == null ? null : x * (1 + z * k / 100))); return { lines: [garis(f(1), w), garis(m, w, { dash: [4, 3] }), garis(f(-1), w)] }; } },
  gator: { name: 'Williams Alligator', abbr: 'ALLIGATOR', group: TREN, pane: 'price', p: [], color: BIRU, desc: 'Tiga rata-rata Wilder yang digeser maju: rahang, gigi, dan bibir', hitung: ({ h, l }) => { const m = h.map((x, i) => (x + l[i]) / 2); return { lines: [garis(smma(m, 13), BIRU, { geser: 8 }), garis(smma(m, 8), TURUN, { geser: 5 }), garis(smma(m, 5), NAIK, { geser: 3 })] }; } },
  fraktal: { name: 'Williams Fractal', abbr: 'FRAKTAL', group: TREN, pane: 'price', p: [n1('n', 'Bar di tiap sisi', 2, 2, 20)], color: NAIK, desc: 'Puncak dan lembah lokal. Baru pasti sesudah sekian bar berikutnya', hitung: ({ h, l }, { n }) => { const marks = []; for (let i = n; i < h.length - n; i++) { const a = puncak(h, i, n, 1), b = puncak(l, i, n, -1); if (a) marks.push({ i, price: h[i], dir: -1, label: 'Puncak' }); if (b) marks.push({ i, price: l[i], dir: 1, label: 'Lembah' }); } return { marks }; } },
  vortex: { name: 'Vortex', abbr: 'VI', group: TREN, pane: 'sub', h: 0.18, p: [P(14, 2, 200)], color: BIRU, desc: 'Arah tren: VI+ (biru) di atas VI- (merah) berarti naik', hitung: (B, { n }) => { const { h, l } = B, tr = jumlah(rentangAsli(B).map((v, i) => (i ? v : null)), n), f = d => gabung((a, b) => (b ? a / b : null), jumlah(d, n), tr); return { lines: [garis(f(h.map((x, i) => (i ? Math.abs(x - l[i - 1]) : null))), BIRU), garis(f(l.map((x, i) => (i ? Math.abs(x - h[i - 1]) : null))), TURUN)], levels: [1], fmt: koma(2) }; } },
  aroon: { name: 'Aroon', abbr: 'AROON', group: TREN, pane: 'sub', h: 0.18, p: [P(14, 2, 200)], color: KUNING, desc: 'Seberapa baru puncak (kuning) dan lembah (biru) terakhir, skala 0 sampai 100', hitung: ({ h, l }, { n }) => { const f = (a, lebih) => a.map((_, i) => { if (i < n) return null; let k = i; for (let j = i - 1; j >= i - n; j--) if (lebih(a[j], a[k])) k = j; return 100 * (n - (i - k)) / n; }); return { lines: [garis(f(h, (x, y) => x > y), KUNING), garis(f(l, (x, y) => x < y), BIRU)], range: [-5, 105], levels: [30, 70], fmt: koma(0) }; } },
  uo: { name: 'Ultimate Oscillator', abbr: 'UO', group: OSI, pane: 'sub', h: 0.18, p: [n1('a', 'Cepat', 7, 1, 100), n1('b', 'Tengah', 14, 2, 200), n1('d', 'Lambat', 28, 3, 400)], color: '#f78fb3', warna: true, desc: 'Tekanan beli dari tiga periode sekaligus, skala 0 sampai 100', hitung: (B, { a, b, d }, w) => { const { l, c } = B, tr = rentangAsli(B).map((v, i) => (i ? v : null)), bp = c.map((x, i) => (i ? x - Math.min(l[i], c[i - 1]) : null)), r = n => gabung((x, y) => (y ? x / y : null), jumlah(bp, n), jumlah(tr, n)); return { lines: [garis(gabung((x, y, z) => 100 * (4 * x + 2 * y + z) / 7, r(a), r(b), r(d)), w)], range: [0, 100], levels: [30, 70], fmt: koma(1) }; } },
  trix: { name: 'TRIX', abbr: 'TRIX', group: OSI, pane: 'sub', h: 0.18, p: [P(18, 2, 200)], color: '#ff5c72', warna: true, desc: 'Perubahan EMA rangkap tiga dari bar sebelumnya, dalam persen', hitung: ({ c }, { n }, w) => { const e = ema(ema(ema(c, n), n), n); return { lines: [garis(e.map((x, i) => (i && x != null && e[i - 1] != null ? (x / e[i - 1] - 1) * 100 : null)), w)], zero: true, fmt: persen(2) }; } },
  tsi: { name: 'True Strength Index', abbr: 'TSI', group: OSI, pane: 'sub', h: 0.18, p: [n1('a', 'Panjang', 25, 2, 200), n1('b', 'Pendek', 13, 2, 100), n1('g', 'Signal', 13, 1, 100)], color: BIRU, desc: 'Momentum yang dihaluskan dua kali (biru) dan garis sinyalnya (kuning)', hitung: ({ c }, { a, b, g }) => { const d = beda(c), f = x => ema(ema(x, a), b), t = gabung((x, y) => (y ? 100 * x / y : 0), f(d), f(d.map(x => (x == null ? null : Math.abs(x))))); return { lines: [garis(t, BIRU), garis(ema(t, g), KUNING)], zero: true, fmt: koma(1) }; } },
  cmo: { name: 'Chande Momentum Oscillator', abbr: 'CMO', group: OSI, pane: 'sub', h: 0.18, p: [P(9, 2, 200)], color: '#4dd0e1', warna: true, desc: 'Selisih jumlah kenaikan dan penurunan, skala -100 sampai 100', hitung: ({ c }, { n }, w) => { const d = beda(c), u = jumlah(d.map(x => (x == null ? null : Math.max(x, 0))), n), t = jumlah(d.map(x => (x == null ? null : Math.max(-x, 0))), n); return { lines: [garis(gabung((x, y) => (x + y ? 100 * (x - y) / (x + y) : 0), u, t), w)], range: [-100, 100], levels: [-50, 0, 50], fmt: koma(1) }; } },
  ao: { name: 'Awesome Oscillator', abbr: 'AO', group: OSI, pane: 'sub', h: 0.18, p: [], color: NAIK, desc: 'Selisih rata-rata 5 dan 34 bar dari harga tengah, hijau saat menguat', hitung: ({ h, l }) => { const m = h.map((x, i) => (x + l[i]) / 2), d = gabung((a, b) => a - b, sma(m, 5), sma(m, 34)); return { hist: { data: d, warna: warnaHist(d) }, zero: true }; } },
  cmf: { name: 'Chaikin Money Flow', abbr: 'CMF', group: VOL, pane: 'sub', h: 0.18, p: [P(20, 2, 200)], color: NAIK, warna: true, desc: 'Tekanan beli dan jual dari letak penutupan dan volume, skala -1 sampai 1', hitung: (B, { n }, w) => ({ lines: [garis(gabung((a, b) => (b ? a / b : null), jumlah(aliran(B), n), jumlah(B.v, n)), w)], zero: true, fmt: koma(2) }) },
  mfi: { name: 'Money Flow Index', abbr: 'MFI', group: VOL, pane: 'sub', h: 0.18, p: [P(14, 2, 200)], color: '#b794f6', warna: true, desc: 'RSI yang ditimbang volume, skala 0 sampai 100', hitung: ({ h, l, c, v }, { n }, w) => { const t = c.map((x, i) => (h[i] + l[i] + x) / 3), f = s => jumlah(t.map((x, i) => (i ? ((x - t[i - 1]) * s > 0 ? x * v[i] : 0) : null)), n); return { lines: [garis(gabung((a, b) => (a + b ? 100 * a / (a + b) : 50), f(1), f(-1)), w)], range: [0, 100], levels: [20, 80], fmt: koma(1) }; } },
  chosc: { name: 'Chaikin Oscillator', abbr: 'CHOSC', group: VOL, pane: 'sub', h: 0.18, p: [n1('f', 'Cepat', 3, 1, 100), n1('s', 'Lambat', 10, 2, 200)], color: '#ff9f43', warna: true, desc: 'Selisih dua EMA dari Accumulation/Distribution', hitung: (B, { f, s }, w) => { const a = kumulatif(aliran(B)); return { lines: [garis(gabung((x, y) => x - y, ema(a, f), ema(a, s)), w)], zero: true, fmt: satuan }; } },
  pvt: { name: 'Price Volume Trend', abbr: 'PVT', group: VOL, pane: 'sub', h: 0.18, p: [], color: '#4dd0e1', warna: true, desc: 'Volume kumulatif yang dikali persen perubahan harga', hitung: ({ c, v }, p, w) => ({ lines: [garis(kumulatif(c.map((x, i) => (i ? (x / c[i - 1] - 1) * v[i] : 0))), w)], fmt: satuan }) },
  netvol: { name: 'Net Volume', abbr: 'NETVOL', group: VOL, pane: 'sub', h: 0.16, p: [], color: NAIK, desc: 'Volume bertanda positif saat harga naik dan negatif saat turun', hitung: ({ c, v }) => ({ hist: { data: c.map((x, i) => (i ? Math.sign(x - c[i - 1]) * v[i] : null)) }, zero: true, fmt: satuan }) },
  volosc: { name: 'Volume Oscillator', abbr: 'VOLOSC', group: VOL, pane: 'sub', h: 0.16, p: [n1('f', 'Cepat', 5, 1, 100), n1('s', 'Lambat', 10, 2, 200)], color: BIRU, warna: true, desc: 'Selisih dua EMA volume dalam persen', hitung: ({ v }, { f, s }, w) => ({ lines: [garis(gabung((x, y) => (y ? (x / y - 1) * 100 : null), ema(v, f), ema(v, s)), w)], zero: true, fmt: persen(1) }) },
  vpvr: { name: 'Volume Profile (layar)', abbr: 'VPVR', group: VOL, pane: 'price', p: [n1('n', 'Baris', 24, 10, 100), n1('k', 'Lebar %', 30, 10, 60)], color: KUNING, warna: true, desc: 'Volume menurut harga dari bar yang terlihat di layar. Perkiraan dari data per bar', hitung: (B, { n, k }, w) => ({ profil: { baris: n, lebar: k, color: w } }) },
  netasing: { name: 'Net Foreign Buy/Sell', abbr: 'NET ASING', group: BURSA, pane: 'sub', h: 0.18, p: [], color: NAIK, desc: 'Beli dikurangi jual asing tiap bar, dalam rupiah', hitung: B => ({ hist: { data: netAsing(B) }, zero: true, fmt: satuan }) },
  fflow: { name: 'Foreign Flow', abbr: 'FFLOW', group: BURSA, pane: 'sub', h: 0.18, p: [], color: KUNING, warna: true, desc: 'Beli bersih asing yang dijumlah terus sejak data pertama, dalam rupiah', hitung: (B, p, w) => ({ lines: [garis(berjalan(netAsing(B)), w)], fmt: satuan }) },
  fflowu: { name: 'Foreign Flow Underlay', abbr: 'FFLOW U', group: BURSA, pane: 'price', p: [], color: KUNING, warna: true, desc: 'Garis Foreign Flow di belakang harga. Yang dibaca arahnya, skalanya terpisah dari harga', hitung: (B, p, w) => ({ lines: [garis(berjalan(netAsing(B)), w, { skala: 'asing', dariTepi: true, fmt: satuan, nama: 'Foreign Flow' })] }) },
  porsiasing: { name: 'Porsi Asing', abbr: 'PORSI ASING', group: BURSA, pane: 'sub', h: 0.16, p: [n1('n', 'Dihaluskan', 5, 1, 200)], color: BIRU, warna: true, desc: 'Bagian transaksi asing dari seluruh nilai transaksi, dalam persen', hitung: (B, { n }, w) => { const f = a => jumlahAda(a, n), ada = netAsing(B).map(v => v != null); return { lines: [garis(gabung((a, b) => (b ? 50 * a / b : null), f(B.fb.map((x, i) => (ada[i] ? x + B.fs[i] : null))), f(B.nilai.map((x, i) => (ada[i] ? x : null)))), w)], fmt: persen(1) }; } },
  frek: { name: 'Frequency', abbr: 'FREK', group: BURSA, pane: 'sub', h: 0.16, p: [n1('n', 'Rata-rata', 20, 2, 200)], color: KUNING, desc: 'Banyaknya transaksi tiap bar, dengan garis rata-ratanya', hitung: (B, { n }) => { const j = jumlahAda(B.frek, n), m = jumlahAda(B.frek.map(x => (x == null ? null : 1)), n); return { hist: { data: B.frek, warna: B.c.map((x, i) => (i && x < B.c[i - 1] ? 'rgba(255,92,114,.75)' : 'rgba(34,201,141,.75)')) }, lines: [garis(gabung((a, b) => a / b, j, m), KUNING)], fmt: satuan }; } },
  pertrans: { name: 'Nilai per Transaksi', abbr: 'NILAI/TRX', group: BURSA, pane: 'sub', h: 0.16, p: [], color: '#b794f6', warna: true, desc: 'Nilai transaksi dibagi frekuensinya, dalam rupiah. Naik berarti ukuran tiap transaksi membesar', hitung: (B, p, w) => ({ lines: [garis(gabung((a, b) => (b ? a / b : null), B.nilai, B.frek), w)], fmt: satuan }) },
  bbpersen: { name: 'Bollinger Bands %B', abbr: '%B', group: SEBAR, pane: 'sub', h: 0.16, p: [P(20), n1('k', 'σ', 2, 0.5, 5, 0.1)], color: '#2fb5a5', warna: true, desc: 'Letak harga di dalam Bollinger Bands: 0 di pita bawah, 1 di pita atas', hitung: ({ c }, { n, k }, w) => ({ lines: [garis(gabung((x, m, s) => (s ? (x - m + k * s) / (2 * k * s) : null), c, sma(c, n), sebaran(c, n)), w)], levels: [0, 0.5, 1], fmt: koma(2) }) },
  bblebar: { name: 'Bollinger Bands Width', abbr: 'BBW', group: SEBAR, pane: 'sub', h: 0.16, p: [P(20), n1('k', 'σ', 2, 0.5, 5, 0.1)], color: BIRU, warna: true, desc: 'Lebar Bollinger Bands dalam persen dari garis tengahnya', hitung: ({ c }, { n, k }, w) => ({ lines: [garis(gabung((m, s) => 200 * k * s / m, sma(c, n), sebaran(c, n)), w)], fmt: persen(1) }) },
  hv: { name: 'Historical Volatility', abbr: 'HV', group: SEBAR, pane: 'sub', h: 0.16, p: [P(20, 2, 400)], color: '#ff9f43', warna: true, desc: 'Simpangan baku imbal hasil harian, disetahunkan dengan 252 hari bursa', hitung: ({ c, t }, { n }, w) => ({ lines: [garis(sebaran(c.map((x, i) => (i ? Math.log(x / c[i - 1]) : null)), n, true).map(x => (x == null ? null : x * Math.sqrt(barSetahun(t)) * 100)), w)], fmt: persen(1) }) },
  chop: { name: 'Choppiness Index', abbr: 'CHOP', group: SEBAR, pane: 'sub', h: 0.16, p: [P(14, 2, 200)], color: '#9aa5b1', warna: true, desc: 'Di atas 61,8 harga bergerak mendatar, di bawah 38,2 sedang tren', hitung: (B, { n }, w) => ({ lines: [garis(gabung((s, a, b) => (a > b ? 100 * Math.log10(s / (a - b)) / Math.log10(n) : null), jumlah(rentangAsli(B), n), maks(B.h, n), min(B.l, n)), w)], range: [0, 100], levels: [38.2, 61.8], fmt: koma(1) }) },
};
export const DEFS = Object.fromEntries(Object.entries(D).map(([k, { hitung: _h, ...d }]) => [k, { cat: 'Teknikal', ...(d.group === BURSA ? { bursa: true } : {}), ...d }]));

/** Bar yang punya penutupan saja, dengan letak aslinya. Dihitung sekali untuk satu data. */
const simpan = new WeakMap();
function padat(X) {
  let B = simpan.get(X); if (B) return B; const letak = []; X.close.forEach((c, i) => { if (c > 0) letak.push(i); });
  const f = (a, ganti) => letak.map(i => (a?.[i] != null && Number.isFinite(a[i]) ? a[i] : ganti(i))), c = i => X.close[i], kosong = () => null;
  B = { letak, o: f(X.open, c), h: f(X.high, c), l: f(X.low, c), c: letak.map(c), v: f(X.vol, () => 0), fb: f(X.asingBeli, kosong), fs: f(X.asingJual, kosong), nilai: f(X.nilai, kosong), frek: f(X.frek, kosong), t: letak.map(i => String(X.dates[i])) }; simpan.set(X, B); return B;
}
/** Hasil satu indikator dalam bentuk yang dibaca mesin grafik. `ind` = { type, params, color }. */
export function hitung(ind, X) {
  const d = D[ind.type], B = padat(X), n = X.close.length, s = d.hitung(B, ind.params, ind.color ?? d.color);
  const balik = (a, geser = 0) => { const o = new Array(n + geser).fill(null); a.forEach((v, i) => { if (v != null && (typeof v === 'string' || Number.isFinite(v))) o[B.letak[i] + geser] = v; }); return o; };
  const tanpaData = d.group === BURSA && [...(s.lines ?? []).map(g => g.data), s.hist?.data ?? []].every(a => a.every(v => v == null));   // indeks, atau emiten yang datanya belum ada
  return { ...s, ...(tanpaData ? { tanpaData: { muat: 'memuat', gagal: 'gagal dimuat' }[X.bursa] ?? 'tidak ada data' } : {}), ...(s.lines ? { lines: s.lines.map(({ geser, ...g }) => ({ ...g, data: balik(g.data, geser) })) } : {}), ...(s.hist ? { hist: { data: balik(s.hist.data), ...(s.hist.warna ? { warna: balik(s.hist.warna) } : {}) } } : {}), ...(s.marks ? { marks: s.marks.map(m => ({ ...m, i: B.letak[m.i] })) } : {}) };
}

if (typeof window !== 'undefined') window.AvIndLanjut = { DEFS, hitung };
