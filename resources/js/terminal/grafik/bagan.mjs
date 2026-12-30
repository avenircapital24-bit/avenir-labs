/**
 * Mesin grafik harga menu Technical dan Smart Money: candle dan jenis lain, panel indikator, dan alat lukis.
 * Tanpa pustaka luar. Definisi dan hitungan indikatornya (IND_DEFS, indCompute) tetap milik mesin Terminal, kecuali
 * pemakainya membawa sendiri lewat `opsi.def` dan `opsi.hitung`; hiasan tambahan digambar lewat `opsi.hias`,
 * dan gambar disimpan sebagai { type, color, text, w, lock, hide, pts: [{ i: indeks bar, p: harga }] },
 * bentuk yang sama dengan versi sebelumnya, jadi gambar lama pemakai tetap terbaca.
 *
 * Dua kanvas bertumpuk: `kanvas` untuk isi, dan satu lagi di atasnya hanya untuk garis silang,
 * supaya menggerakkan kursor tidak menggambar ulang seluruh grafik.
 */
import { angkaBulat, bukaPengganti, dalamPiksel, lukisBatang, lukisCandle, tahanNol, tandaWaktu, ukuranCandle } from './candle.mjs';
import { LANJUT, profilVolume } from './alat-lanjut.mjs';
import { ALAT, kenaGambar, KUAS, lukisGambar, TITIK } from './gambar.mjs';
import { alasPekat, bawaan, letakLabel, rapikan, teksTanggal, temaDengan, tintaDi, uraiWarna, warnaJarang } from './pengaturan.mjs';

export const JENIS = [
  ['candle', 'Candle'], ['hollow', 'Candle berongga'], ['bars', 'Bar'], ['heikin', 'Heikin Ashi'],
  ['volcandle', 'Candle volume'], ['hlcbars', 'Bar HLC'], ['highlow', 'Tertinggi dan terendah'],
  ['line', 'Garis'], ['markers', 'Garis bertitik'], ['step', 'Garis langkah'], ['area', 'Area'], ['hlcarea', 'Area HLC'], ['baseline', 'Baseline'], ['columns', 'Kolom'],
];
const HURUF = 'Inter, system-ui, sans-serif', BAWAH = 24, ATAS = 8, SEKAT = 1, PEGANG = 7, PEGANG_JARI = 13, TAHAN = 220, LIPAT = 22, PANEL_MIN = 34, HARGA_MIN = 70;
const id = (v, d = 0) => v.toLocaleString('id-ID', { minimumFractionDigits: d, maximumFractionDigits: d });

/** Harga dengan desimal otomatis, atau sebanyak `desimal` kalau diisi. */
export const teksHarga = (v, desimal = null) => (v == null || !Number.isFinite(v) ? '–' : id(v, desimal ?? (Math.abs(v) < 10 && v % 1 ? 2 : Math.abs(v) < 100 && v % 1 ? 1 : 0)));
export { teksTanggal };

/** Heikin Ashi dari deret aslinya; hari tanpa harga tetap kosong. */
function heikin(D) {
  const o = [], h = [], l = [], c = []; let po = null, pc = null;
  D.close.forEach((x, i) => {
    if (!(x > 0)) { o.push(null); h.push(null); l.push(null); c.push(null); return; }
    const kc = (D.open[i] + D.high[i] + D.low[i] + x) / 4, ko = po == null ? (D.open[i] + x) / 2 : (po + pc) / 2;
    o.push(ko); c.push(kc); h.push(Math.max(D.high[i], ko, kc)); l.push(Math.min(D.low[i], ko, kc)); po = ko; pc = kc;
  });
  return { o, h, l, c };
}

export function buatBagan(kanvas, opsi = {}) {
  const ctx = kanvas.getContext('2d'), atas = document.createElement('canvas'), ctxA = atas.getContext('2d'), wadah = kanvas.parentElement;
  atas.className = 'gt-silang'; atas.setAttribute('aria-hidden', 'true'); wadah.appendChild(atas);
  const DEF = opsi.def ?? window.IND_DEFS, hitung = opsi.hitung ?? ((ind, D) => window.indCompute(ind, D)), S = {
    data: null, i0: 0, i1: 0, yMin: 0, yMax: 1, yManual: false, type: 'candle', logY: false, persen: false,
    inds: [], seq: 1, cacheKey: null, cache: {}, cross: null, tool: null, draws: [], drawing: null, sel: null, objDrag: null, color: '#e0a940', w: 2,
    magnet: false, tetap: false, kunci: false, sembunyi: false, tinggi: {}, lipat: {}, faktor: {}, geserY: {}, panel: [], kanan: 60, kiri: 0, dead: false,
    tampil: bawaan(), rasio: false, rasioNilai: null, isi: [0, 1],
  };
  let bingkai = 0, dpr = 1, ha = null, diam = false, riwayat = [], pos = -1, luncur = 0;
  const panggil = (nama, ...a) => { if (!S.dead && opsi[nama]) { try { opsi[nama](...a); } catch (e) { console.warn(`grafik ${nama}:`, e); } } };
  const tema = () => temaDengan(window.getTerminalChartTheme(), S.tampil, temaTerang());
  const hargaTeks = v => teksHarga(v, S.tampil.desimal);
  /** Skala harga di kiri: sumbu harga dan sumbu tambahannya bertukar sisi. */
  const balik = () => S.tampil.letak === 'kiri';
  const W = () => kanvas.clientWidth, H = () => kanvas.clientHeight, sempit = () => W() < 560;
  // S.kiri dan S.kanan lebar sumbu di tiap sisi; nol kalau sisi itu tidak punya sumbu
  const ujung = () => Math.max(S.kiri + 10, W() - S.kanan), lebarPlot = () => ujung() - S.kiri, n = () => (S.data ? S.data.close.length : 0);
  const jarak = () => lebarPlot() / Math.max(1, S.i1 - S.i0);
  const xAt = i => S.kiri + (i - S.i0 + 0.5) * jarak(), iAt = x => S.i0 + (x - S.kiri) / jarak() - 0.5;

  /* ---------- panel dan skala ---------- */
  const menumpuk = x => x.type === 'vol';                       // volume menumpang di dasar panel harga
  const bawah = () => S.inds.filter(x => x.on && DEF[x.type].pane === 'sub' && !menumpuk(x));
  /** Tinggi dan lipatan diingat per jenis indikator, bukan per id, supaya tetap berlaku sesudah halaman dimuat ulang. */
  const kunciPanel = x => { const k = S.inds.filter(z => z.type === x.type).indexOf(x); return k > 0 ? `${x.type}#${k}` : x.type; };
  function susunPanel() {
    const sub = bawah(), ruang = Math.max(60, H() - ATAS - BAWAH), kunci = sub.map(kunciPanel), lipat = kunci.map(k => !!S.lipat[k]);
    const tinggi = kunci.map((k, j) => (lipat[j] ? LIPAT : Math.max(PANEL_MIN, (S.tinggi[k] ?? opsi.tinggiAwal?.[k] ?? (sempit() ? 0.2 : 0.19)) * ruang)));
    const muat = Math.max(0, ruang - HARGA_MIN - sub.length * SEKAT), tetap = lipat.filter(Boolean).length * LIPAT, isi = tinggi.reduce((a, b) => a + b, 0) - tetap, skala = isi > muat - tetap ? Math.max(0, muat - tetap) / isi : 1;
    const T = tinggi.map((t, j) => Math.round(lipat[j] ? t : t * skala)), harga = ruang - T.reduce((a, b) => a + b + SEKAT, 0);
    let y = ATAS + harga; const P = [{ ind: null, top: ATAS, h: harga }];
    sub.forEach((ind, k) => { P.push({ ind, kunci: kunci[k], lipat: lipat[k], top: y + SEKAT, h: T[k] }); y += SEKAT + T[k]; });
    S.panel = P;
  }
  const ln = v => Math.log(Math.max(1e-9, v));
  const yDi = (v, p) => (p.log ? p.top + (ln(p.hi) - ln(v)) / (ln(p.hi) - ln(p.lo)) * p.h : p.top + (p.hi - v) / (p.hi - p.lo) * p.h);
  const nilaiDi = (y, p) => (p.log ? Math.exp(ln(p.hi) - (y - p.top) / p.h * (ln(p.hi) - ln(p.lo))) : p.hi - (y - p.top) / p.h * (p.hi - p.lo));
  const yAt = v => yDi(v, S.panel[0]), pAt = y => nilaiDi(y, S.panel[0]);
  function deret(ind) { const k = ind.id; return S.cache[k] ??= hitung(ind, S.data) || {}; }
  const dilihat = () => [Math.max(0, Math.floor(S.i0)), Math.min(n() - 1, Math.ceil(S.i1))];
  const satuSeri = () => ['line', 'markers', 'step', 'area', 'baseline', 'columns'].includes(S.type);
  const ohlc = () => { const D = S.data; if (S.type !== 'heikin') return { o: D.open, h: D.high, l: D.low, c: D.close }; return (ha ??= heikin(D)); };

  /** Margin atas dan bawah pilihan pemakai, dalam persen tinggi panel harga. Yang tidak diisi memakai ruang otomatisnya. */
  function marginHarga(p) {
    const { atas: A, bawah: B } = S.tampil; if (A == null && B == null) return;
    const u = S.logY ? v => ln(v) : v => v, k = S.logY ? Math.exp : v => v, [lo, hi] = S.isi.map(u), y0 = u(S.yMin), y1 = u(S.yMax), a = A == null ? (y1 - hi) / (y1 - y0) : A / 100, b = B == null ? (lo - y0) / (y1 - y0) : B / 100;
    const r = Math.max(hi - lo, S.logY ? 0.002 : Math.abs(hi) * 0.002, 1e-9) / Math.max(0.2, 1 - a - b); S.yMax = k(hi + r * a); S.yMin = k(lo - r * b); if (!S.logY) S.yMin = Math.max(0, S.yMin);
    p.lo = S.yMin; p.hi = S.yMax;
  }
  /** Rasio terkunci: tinggi satu bar dalam harga tetap sama, jadi rentang harganya mengikuti jarak antar bar. */
  function kunciRasio(p) {
    if (!S.rasio) return; const u = S.logY ? v => ln(v) : v => v, k = S.logY ? Math.exp : v => v, lo = u(S.yMin), hi = u(S.yMax), satu = p.h / jarak();
    if (S.rasioNilai == null) { S.rasioNilai = (hi - lo) / satu; if (!S.yManual) { S.yManual = true; panggil('onSkala', false); } return; }
    const m = (lo + hi) / 2, r = S.rasioNilai * satu / 2; S.yMin = k(m - r); S.yMax = k(m + r); p.lo = S.yMin; p.hi = S.yMax;
  }
  function skalaHarga() {
    const [a, b] = dilihat(), X = ohlc(), p = S.panel[0]; let lo = Infinity, hi = -Infinity;
    const lihat = v => { if (v != null && Number.isFinite(v)) { if (v < lo) lo = v; if (v > hi) hi = v; } };
    for (let i = a; i <= b; i++) { if (!(X.c[i] > 0)) continue; lihat(X.c[i]); if (!satuSeri()) { lihat(X.h[i]); lihat(X.l[i]); } }
    if (lo === Infinity) { lo = 0; hi = 1; }
    const tengah = (lo + hi) / 2, ruang = Math.max(hi - lo, tengah * 0.01);
    // garis yang jauh dari harga (misalnya MA panjang) tidak boleh menggencet candle
    const dekat = v => { if (v != null && v > lo0 - 1.2 * ruang && v < hi0 + 1.2 * ruang) lihat(v); }, lo0 = lo, hi0 = hi;
    if (!S.tampil.hargaSaja) S.inds.forEach(x => { if (!x.on || DEF[x.type].pane !== 'price') return; const s = deret(x); [...(s.lines || []), ...(s.dots ? [s.dots] : [])].forEach(g => { if (Array.isArray(g.data) && !g.skala) for (let i = a; i <= b; i++) dekat(g.data[i]); }); });
    S.isi = [lo, hi]; const vol = S.inds.some(x => x.on && menumpuk(x)), t = Math.max(hi - lo, tengah * 0.01);
    S.yMin = Math.max(S.logY ? lo * 0.5 : 0, lo - t * (vol ? 0.24 : 0.07)); S.yMax = hi + t * (sempit() ? 0.12 : 0.1);
    if (S.logY) { const r = ln(hi) - ln(Math.max(lo, 1e-9)) || 0.02; S.yMin = lo * Math.exp(-r * (vol ? 0.24 : 0.07)); S.yMax = hi * Math.exp(r * 0.1); }
    if (S.type === 'columns' && !S.logY) S.yMin = Math.max(0, S.yMin);
    // `ruangAtas` px dari tepi atas kanvas dibiarkan kosong untuk tulisan di sana, supaya tidak tertimpa candle dan labelnya
    const r = Math.min(0.4, Math.max(0, ((opsi.ruangAtas?.() ?? 0) - p.top) / p.h));
    if (r) S.yMax = Math.max(S.yMax, S.logY ? Math.exp(ln(hi) + (ln(hi) - ln(S.yMin)) * r / (1 - r)) : hi + (hi - S.yMin) * r / (1 - r));
    p.lo = S.yMin; p.hi = S.yMax;
  }
  function skalaPanel(p) {
    const s = deret(p.ind), [a, b] = dilihat(); let lo = Infinity, hi = -Infinity;
    const lihat = d => { if (Array.isArray(d)) for (let i = a; i <= b; i++) { const v = d[i]; if (v != null && Number.isFinite(v)) { if (v < lo) lo = v; if (v > hi) hi = v; } } };
    if (s.range) [lo, hi] = s.range;
    else {
      (s.lines || []).forEach(g => { if (!g.skala) lihat(g.data); }); if (s.hist) lihat(s.hist.data); if (s.bars) { lihat(s.bars.data); lo = Math.min(lo, 0); hi = Math.max(hi, 0); }
      if (s.zero) { lo = Math.min(lo, 0); hi = Math.max(hi, 0); }
      if (!Number.isFinite(lo) || lo === hi) { const m = Number.isFinite(lo) ? lo : 0; lo = m - 1; hi = m + 1; }
      if (s.simetri) { hi = Math.max(s.simetri, Math.abs(lo), Math.abs(hi)); lo = -hi; }
      const t = hi - lo; hi += t * (s.ruang ?? 0.12); lo -= (s.bars || s.zero) && lo === 0 ? 0 : t * 0.08;
    }
    [p.lo, p.hi] = skalaTangan(p.kunci, lo, hi, lo === 0 ? 0 : (lo + hi) / 2); p.s = s;
  }
  /** Skala yang diatur pemakai: `faktor` lebar rentangnya terhadap yang otomatis, `geserY` geserannya dalam bagian tinggi panel. */
  function skalaTangan(kunci, lo, hi, m) {
    const f = S.faktor[kunci] ?? 1, d = (S.geserY[kunci] ?? 0) * (hi - lo) * f; return [m + (lo - m) * f + d, m + (hi - m) * f + d];
  }
  /** Kunci semua skala di satu panel indikator: sumbunya sendiri, lalu skala tambahan (sumbu kiri dan garis tanpa sumbu). */
  const kunciSkala = p => [p.kunci, ...Object.keys(p.lain || {}).map(k => `${p.kunci}:${k}`)];
  const diatur = p => !!p.ind && !p.lipat && kunciSkala(p).some(k => (S.faktor[k] ?? 1) !== 1 || S.geserY[k]);
  const pulihkan = p => kunciSkala(p).forEach(k => { delete S.faktor[k]; delete S.geserY[k]; });
  /**
   * Skala tambahan di satu panel, untuk garis yang satuannya lain (`skala` pada garisnya). `kiri` ditulis di sumbu kiri, yang lain hanya bentuknya.
   * Garis bertanda `dariTepi` dihitung dari bar pertama yang terlihat, jadi jumlah berjalan yang panjang tetap terbaca bentuknya di rentang mana pun.
   */
  function skalaLain(p) {
    const [a, b] = dilihat(), garis = (p.ind ? [p.ind] : S.inds.filter(x => x.on && DEF[x.type].pane === 'price')).flatMap(x => (deret(x).lines || []).filter(g => g.skala)); p.lain = {}; p.tepi = new Map();
    garis.forEach(g => {
      const q = p.lain[g.skala] ??= { top: p.top, h: p.h, lo: Infinity, hi: -Infinity, fmt: g.fmt || hargaTeks, nama: g.nama, warna: g.color, data: g.data };
      let nol = g.dariTepi ? null : 0;
      for (let i = a; i <= b; i++) { const v = g.data[i]; if (v != null && Number.isFinite(v)) { nol ??= v; if (v - nol < q.lo) q.lo = v - nol; if (v - nol > q.hi) q.hi = v - nol; } }
      if (nol) p.tepi.set(g.data, nol);
    });
    Object.entries(p.lain).forEach(([nama, q]) => {
      if (q.lo === Infinity) { q.lo = 0; q.hi = 1; q.hampa = true; } const t = Math.max(q.hi - q.lo, nama === 'kiri' ? Math.abs(q.hi) * 0.02 : 0, 1e-6), vol = !p.ind; let lo = q.lo - t * (vol ? 0.2 : 0.35), hi = q.hi + t * (vol ? 0.1 : 0.55);
      [q.lo, q.hi] = skalaTangan(`${p.kunci ?? 'harga'}:${nama}`, lo, hi, (lo + hi) / 2);
    });
  }

  /* ---------- lukis ---------- */
  function siapkan(k, c) {
    const w = Math.round(W() * dpr), h = Math.round(H() * dpr);
    if (k.width !== w || k.height !== h) { k.width = w; k.height = h; if (k === atas) { atas.style.width = `${W()}px`; atas.style.height = `${H()}px`; } }
    c.setTransform(dpr, 0, 0, dpr, 0, 0);
  }
  const huruf = (tebal = 400, uk = sempit() ? 10.5 : 11.5) => `${tebal} ${uk}px ${HURUF}`;
  const hurufSkala = (tebal = 500) => huruf(tebal, S.tampil.ukuran ?? (sempit() ? 12 : 13));
  const teksSumbu = v => { if (!S.persen) return hargaTeks(v); const d = dasarPersen(); return d ? `${v >= d ? '+' : '−'}${id(Math.abs(v / d - 1) * 100, 2)}%` : hargaTeks(v); };
  function dasarPersen() { const [a, b] = dilihat(); for (let i = a; i <= b; i++) if (S.data.close[i] > 0) return S.data.close[i]; return null; }
  const garisTajam = (c, x1, y1, x2, y2) => { c.beginPath(); c.moveTo(x1, y1); c.lineTo(x2, y2); c.stroke(); };
  const tajam = v => (Math.round(v * dpr) + (Math.max(1, Math.floor(dpr)) % 2) / 2) / dpr;
  /** Label di sumbu harga, atau di sumbu tambahannya dengan `lain`. */
  const tinggiLabel = () => Math.max(sempit() ? 18 : 20, (S.tampil.ukuran ?? 0) + 6);
  function label(c, y, teks, latar, warna, lain = false) {
    const kiri = lain !== balik(), t = tinggiLabel(), yy = Math.max(t / 2, Math.min(H() - BAWAH - t / 2, y));
    const x = kiri ? 1 : W() - S.kanan + 1, l = (kiri ? S.kiri : S.kanan) - 2;
    c.fillStyle = latar; c.beginPath(); c.roundRect(x, yy - t / 2, l, t, kiri ? [3, 0, 0, 3] : [0, 3, 3, 0]); c.fill();
    c.fillStyle = warna; c.textAlign = kiri ? 'right' : 'left'; c.textBaseline = 'middle'; c.fillText(teks, kiri ? S.kiri - 6 : x + 6, yy + 0.5);
  }
  function garisData(d, p, warna, tebal = 1.5, putus = null, langkah = false) {
    const a = Math.max(0, Math.floor(S.i0) - 1), b = Math.min(d.length - 1, Math.ceil(S.i1) + 1);
    ctx.strokeStyle = warna; ctx.lineWidth = tebal; ctx.lineJoin = 'round'; if (putus) ctx.setLineDash(putus);
    ctx.beginPath(); let mulai = false, y0 = 0;
    for (let i = a; i <= b; i++) {
      const v = d[i]; if (v == null || !Number.isFinite(v)) { mulai = false; continue; }
      const x = xAt(i), y = yDi(v, p); if (!mulai) ctx.moveTo(x, y); else { if (langkah) ctx.lineTo(x, y0); ctx.lineTo(x, y); } mulai = true; y0 = y;
    }
    ctx.stroke(); ctx.setLineDash([]); ctx.lineWidth = 1;
  }
  /** Satu garis dengan semua sifatnya: skala lain, langkah, isian ke dasar panel, dan titik untuk hari yang berdiri sendiri. Hari tanpa data memutus garisnya. */
  function lukisGaris(g, p, tebal) {
    if (!Array.isArray(g.data)) return; const nol = p.tepi?.get(g.data) ?? 0, q0 = g.skala ? p.lain[g.skala] : p, q = nol ? { ...q0, lo: q0.lo + nol, hi: q0.hi + nol } : q0, a = Math.max(0, Math.floor(S.i0) - 1), b = Math.min(g.data.length - 1, Math.ceil(S.i1) + 1);
    if (g.isi) {
      const dasar = yDi(Math.max(0, q.lo), q); ctx.fillStyle = g.isi; let x0 = null, y0 = 0; ctx.beginPath();
      const tutup = x => { if (x0 != null) { ctx.lineTo(x, y0); ctx.lineTo(x, dasar); ctx.closePath(); } x0 = null; };
      for (let i = a; i <= b; i++) { const v = g.data[i], x = xAt(i); if (v == null) { if (x0 != null) tutup(xAt(i - 1)); continue; } const y = yDi(v, q); if (x0 == null) { x0 = x; ctx.moveTo(x, dasar); ctx.lineTo(x, y); } else { if (g.langkah) ctx.lineTo(x, y0); ctx.lineTo(x, y); } y0 = y; }
      tutup(xAt(b)); ctx.fill();
    }
    garisData(g.data, q, g.color, tebal, g.dash, g.langkah);
    if (g.titik) {   // satu hari yang diapit hari kosong tidak punya garis, jadi digambar sebagai titik
      ctx.fillStyle = g.color; const ada = i => Number.isFinite(g.data[i]);
      for (let i = a; i <= b; i++) if (ada(i) && !ada(i - 1) && !ada(i + 1)) { ctx.beginPath(); ctx.arc(xAt(i), yDi(g.data[i], q), 1.6, 0, Math.PI * 2); ctx.fill(); }
    }
  }
  /** Bidang di antara dua garis (Bollinger, awan Ichimoku); warnanya mengikuti garis mana yang di atas. */
  function bidang({ a: A, b: B, naik, turun = naik }, p) {
    const m = Math.max(0, Math.floor(S.i0) - 1), z = Math.min(Math.min(A.length, B.length) - 1, Math.ceil(S.i1) + 1);
    // satu jalur per warna: kalau digambar per bar, sambungannya tampak sebagai garis-garis tegak
    const jalur = [new Path2D(), new Path2D()];
    for (let i = m; i < z; i++) {
      if (A[i] == null || B[i] == null || A[i + 1] == null || B[i + 1] == null) continue;
      const q = jalur[A[i] + A[i + 1] >= B[i] + B[i + 1] ? 0 : 1], x0 = xAt(i), x1 = xAt(i + 1);
      q.moveTo(x0, yDi(A[i], p)); q.lineTo(x1, yDi(A[i + 1], p)); q.lineTo(x1, yDi(B[i + 1], p)); q.lineTo(x0, yDi(B[i], p)); q.closePath();
    }
    [naik, turun].forEach((w, k) => { ctx.fillStyle = w; ctx.fill(jalur[k]); });
  }
  function potong(p, lukis) { ctx.save(); ctx.beginPath(); ctx.rect(S.kiri, p.top, lebarPlot(), p.h); ctx.clip(); lukis(); ctx.restore(); }
  const tutupLalu = (d, i) => { let j = i - 1; while (j >= 0 && !(d[j] > 0)) j--; return j >= 0 ? d[j] : null; };
  const arahHari = i => { const D = S.data; if (S.tampil.lalu) { const l = tutupLalu(D.close, i); return l == null || D.close[i] >= l; }
    const o = D.kosong?.[i] ? null : D.open[i], c = D.close[i]; return o != null && o !== c ? c > o : i > 0 && D.close[i - 1] > 0 ? c >= D.close[i - 1] : true; };

  function lukisHarga(T, p) {
    const D = S.data, X = ohlc(), t = S.tampil, a = Math.max(0, Math.floor(S.i0) - 1), b = Math.min(n() - 1, Math.ceil(S.i1) + 1), { badan, sumbu } = ukuranCandle(jarak(), dpr);
    const gaya = t.badan && t.tepi && t.sumbu && ['Naik', 'Turun'].every(k => [T[`tepi${k}`], T[`sumbu${k}`]].every(w => w === (k === 'Naik' ? T.up : T.dn))) ? null : [false, true].map(k => ({ isi: t.badan, tepi: t.tepi && (k ? T.tepiNaik : T.tepiTurun), sumbu: t.sumbu && (k ? T.sumbuNaik : T.sumbuTurun) }));
    if (S.type === 'highlow') return lukisTinggiRendah(T, p, a, b, badan);
    if (S.type === 'hlcarea') return lukisAreaHLC(T, p, a, b);
    if (!satuSeri()) {
      let vMaks = 0; if (S.type === 'volcandle') for (let i = Math.max(0, a); i <= b; i++) vMaks = Math.max(vMaks, D.vol?.[i] || 0);
      const bar = ['bars', 'hlcbars'].includes(S.type), lebarnya = i => { if (!vMaks) return badan; const l = Math.max(sumbu, Math.round(badan * (0.15 + 0.85 * (D.vol[i] || 0) / vMaks))); return l > sumbu && (l - sumbu) % 2 ? l - 1 : l; };
      dalamPiksel(ctx, () => {
        for (let i = a; i <= b; i++) {
          const c = X.c[i]; if (!(c > 0)) continue;
          // jenis Bar menandai pembukaan dengan sirip kiri, jadi harga penggantinya tidak dipakai di sana
          const tanpa = S.type !== 'heikin' && D.kosong?.[i], o = tanpa ? (bar ? null : bukaPengganti(D, i)) : X.o[i], naik = S.type !== 'heikin' ? arahHari(i) : t.lalu ? c >= (tutupLalu(X.c, i) ?? c) : c >= X.o[i];
          lukisCandle(ctx, dpr, { x: xAt(i), o: o == null || S.type === 'hlcbars' ? null : yAt(o), h: yAt(X.h[i]), l: yAt(X.l[i]), c: yAt(c), badan: lebarnya(i), sumbu, warna: naik ? T.up : T.dn, jenis: bar ? 'bar' : 'penuh', berongga: S.type === 'hollow' && o != null && c >= o, gaya: gaya && !bar ? gaya[+naik] : null });
        }
      });
      return;
    }
    const c = D.close, isi = Array.from(c, v => (v > 0 ? v : null)), [m, z] = dilihat(); let awal = null, akhir = null;
    for (let i = m; i <= z; i++) if (isi[i] != null) { awal ??= isi[i]; akhir = isi[i]; }
    const warna = T.garis && S.type !== 'baseline' ? T.garis : akhir >= awal ? T.up : T.dn;
    if (S.type === 'columns') { dalamPiksel(ctx, () => { for (let i = a; i <= b; i++) if (isi[i] != null) lukisBatang(ctx, dpr, xAt(i), yAt(isi[i]), p.top + p.h, badan, arahHari(i) ? T.volUp : T.volDn); }); return; }
    if (S.type === 'baseline') {
      const yb = p.top + p.h / 2;
      [[p.top, yb, T.up], [yb, p.top + p.h, T.dn]].forEach(([y1, y2, w]) => {
        ctx.save(); ctx.beginPath(); ctx.rect(S.kiri, y1, lebarPlot(), y2 - y1); ctx.clip();
        ctx.globalAlpha = 0.16; ctx.fillStyle = w; ctx.beginPath(); let x0 = null, xk = 0; for (let i = a; i <= b; i++) if (isi[i] != null) { const x = xAt(i); if (x0 == null) { x0 = x; ctx.moveTo(x, yb); } ctx.lineTo(x, yAt(isi[i])); xk = x; } ctx.lineTo(xk, yb); ctx.fill(); ctx.globalAlpha = 1;
        garisData(isi, p, w, t.tebal); ctx.restore();
      });
      ctx.strokeStyle = T.cross; ctx.setLineDash([2, 3]); garisTajam(ctx, S.kiri, tajam(yb), ujung(), tajam(yb)); ctx.setLineDash([]);
      return;
    }
    if (S.type === 'area') {
      const g = ctx.createLinearGradient(0, p.top, 0, p.top + p.h); g.addColorStop(0, warna); g.addColorStop(1, 'transparent');
      ctx.globalAlpha = 0.26; ctx.fillStyle = g; ctx.beginPath(); let x0 = null, xk = 0;
      for (let i = a; i <= b; i++) if (isi[i] != null) { const x = xAt(i); if (x0 == null) { x0 = x; ctx.moveTo(x, p.top + p.h); } ctx.lineTo(x, yAt(isi[i])); xk = x; }
      if (x0 != null) { ctx.lineTo(xk, p.top + p.h); ctx.closePath(); ctx.fill(); } ctx.globalAlpha = 1;
    }
    garisData(isi, p, warna, t.tebal, null, S.type === 'step');
    if (S.type === 'markers') { ctx.fillStyle = warna; const r = Math.max(1.2, Math.min(3.6, jarak() * 0.24)); ctx.beginPath(); for (let i = a; i <= b; i++) if (isi[i] != null) { ctx.moveTo(xAt(i) + r, yAt(isi[i])); ctx.arc(xAt(i), yAt(isi[i]), r, 0, 7); } ctx.fill(); }
    // harga tertinggi dan terendah di layar
    let hi = -1, lo = -1; for (let i = m; i <= z; i++) if (isi[i] != null) { if (hi < 0 || isi[i] > isi[hi]) hi = i; if (lo < 0 || isi[i] < isi[lo]) lo = i; }
    ctx.font = huruf(600); ctx.fillStyle = warna; ctx.textBaseline = 'middle';
    [[hi, -9], [lo, 10]].forEach(([i, g]) => { if (i < 0) return; const x = xAt(i); ctx.textAlign = x > ujung() - 44 ? 'right' : x < S.kiri + 44 ? 'left' : 'center'; ctx.fillText(hargaTeks(isi[i]), x, Math.max(p.top + 9, Math.min(p.top + p.h - 9, yAt(isi[i]) + g))); });
  }
  /** Kolom dari harga terendah ke tertinggi tiap bar; angkanya ditulis kalau muat. */
  function lukisTinggiRendah(T, p, a, b, badan) {
    const D = S.data, w = T.garis ?? '#4d9fff'; dalamPiksel(ctx, () => { for (let i = a; i <= b; i++) if (D.close[i] > 0) lukisBatang(ctx, dpr, xAt(i), yAt(D.high[i]), yAt(D.low[i]), badan, w); });
    ctx.font = huruf(500, sempit() ? 9.5 : 10.5); ctx.textAlign = 'center'; ctx.textBaseline = 'middle'; ctx.fillStyle = T.text; if (jarak() < ctx.measureText(hargaTeks(p.hi)).width + 5) return;
    for (let i = a; i <= b; i++) if (D.close[i] > 0) { ctx.fillText(hargaTeks(D.high[i]), xAt(i), yAt(D.high[i]) - 8); ctx.fillText(hargaTeks(D.low[i]), xAt(i), yAt(D.low[i]) + 9); }
  }
  /** Garis tertinggi, terendah, dan penutupan, dengan bidang hijau di atas penutupan dan merah di bawahnya. */
  function lukisAreaHLC(T, p, a, b) {
    const D = S.data, ambil = d => Array.from(d, (v, i) => (D.close[i] > 0 && v > 0 ? v : null)), h = ambil(D.high), l = ambil(D.low), c = ambil(D.close);
    [[h, T.up], [l, T.dn]].forEach(([d, w]) => { ctx.globalAlpha = 0.2; bidang({ a: d, b: c, naik: w }, p); ctx.globalAlpha = 1; garisData(d, p, w, 1); }); garisData(c, p, T.garis ?? T.text, S.tampil.tebal);
  }
  /** Volume menurut harga dari bar di layar, rata kanan. Baris di area nilai lebih pekat, dan POC diberi garis. */
  function lukisProfil({ baris, lebar, color }, p, a, b) {
    const v = profilVolume(S.data, a, b, baris); if (!v) return; const kanan = ujung(), maks = lebarPlot() * lebar / 100, mx = v.jumlah[v.poc]; ctx.save(); ctx.fillStyle = color;
    v.jumlah.forEach((q, k) => { if (!q) return; const y1 = yAt(v.lo + (k + 1) * v.t), y2 = yAt(v.lo + k * v.t), l = maks * q / mx; ctx.globalAlpha = k >= v.va[0] && k <= v.va[1] ? 0.38 : 0.18; ctx.fillRect(kanan - l, y1 + 0.5, l, Math.max(1, y2 - y1 - 1)); });
    ctx.globalAlpha = 0.9; ctx.strokeStyle = color; ctx.setLineDash([5, 3]); const y = yAt(v.harga(v.poc)); garisTajam(ctx, S.kiri, tajam(y), kanan, tajam(y)); ctx.restore();
  }
  function lukisVolume(T, p) {
    const ind = S.inds.find(x => x.on && menumpuk(x)); if (!ind) return;
    const v = deret(ind).bars?.data; if (!v) return; const [a, b] = dilihat(), { badan } = ukuranCandle(jarak(), dpr); let mx = 0;
    for (let i = a; i <= b; i++) if (v[i] > mx) mx = v[i]; if (!mx) return;
    const t = p.h * 0.17, dasar = p.top + p.h; ctx.globalAlpha = 0.62;
    dalamPiksel(ctx, () => { ctx.globalAlpha = 0.62; for (let i = a; i <= b; i++) if (v[i] > 0) lukisBatang(ctx, dpr, xAt(i), dasar - v[i] / mx * t, dasar, badan, arahHari(i) ? T.volUp : T.volDn); }); ctx.globalAlpha = 1;
  }
  function lukisPola(s, T, a, b) {
    (s.marks || []).forEach(mk => {
      if (mk.i < a || mk.i > b) return; const naik = mk.dir === 1, x = xAt(mk.i), y = yAt(mk.price) + (naik ? 10 : -10), d = naik ? 5 : -5;
      ctx.fillStyle = naik ? T.up : T.dn; ctx.beginPath(); ctx.moveTo(x, y); ctx.lineTo(x - 5, y + d); ctx.lineTo(x + 5, y + d); ctx.closePath(); ctx.fill();
      if (mk.level != null && mk.from != null) { ctx.globalAlpha = 0.6; ctx.strokeStyle = ctx.fillStyle; ctx.setLineDash([2, 3]); garisTajam(ctx, xAt(Math.max(a, mk.from)), yAt(mk.level), x, yAt(mk.level)); ctx.setLineDash([]); ctx.globalAlpha = 1; }
    });
  }

  function draw() {
    cancelAnimationFrame(bingkai); bingkai = 0;
    if (S.dead || !S.data || W() < 20 || H() < 60) return;
    dpr = window.devicePixelRatio || 1; const T = tema(); siapkan(kanvas, ctx);
    susunPanel(); const P = S.panel, p = P[0]; p.log = S.logY;
    const skalai = () => { if (S.yManual) { p.lo = S.yMin; p.hi = S.yMax; } else { skalaHarga(); marginHarga(p); } }; skalai();
    P.slice(1).forEach(skalaPanel); P.forEach(skalaLain);

    // lebar sumbu mengikuti tulisan terpanjangnya
    const tp = S.tampil, besar = tp.ukuran != null || tp.desimal != null;
    ctx.font = hurufSkala(600); let lebar = ctx.measureText(teksSumbu(p.hi)).width; lebar = Math.max(lebar, ctx.measureText(teksSumbu(p.lo)).width, ctx.measureText(hargaTeks(S.data.close.at(-1))).width);
    P.slice(1).forEach(q => { if (q.lipat) return; const f = q.s.fmt || teksHarga; [...(q.s.tanda?.(q) ?? [q.hi, q.lo]), ...(q.s.zero ? [q.hi * 0.7] : [])].forEach(v => { lebar = Math.max(lebar, ctx.measureText(f(v)).width); }); });
    const utama = Math.min(besar ? 140 : 92, Math.ceil(lebar) + 15);
    const diLain = P.filter(q => q.lain.kiri && !q.lipat).map(q => q.lain.kiri), kedua = diLain.length ? Math.min(besar ? 110 : 74, Math.ceil(Math.max(...diLain.flatMap(q => [q.lo, q.hi, akhirDari(q.data)?.[1] ?? 0].map(v => ctx.measureText(q.fmt(v)).width).concat(ctx.measureText(q.nama || '').width)))) + 12) : 0;
    const [kiri, kanan] = balik() ? [utama, kedua] : [kedua, utama];
    if (Math.abs(kanan - S.kanan) > 3 || Math.abs(kiri - S.kiri) > 3 || !kiri !== !S.kiri || !kanan !== !S.kanan) { S.kanan = kanan; S.kiri = kiri; skalai(); }
    kunciRasio(p); if (!S.logY) { [S.yMin, S.yMax] = tahanNol(S.yMin, S.yMax); p.lo = S.yMin; p.hi = S.yMax; }

    const K = S.kiri, L = ujung(), dasar = H() - BAWAH, [a, b] = dilihat();
    let alas = T.bg; if (tp.latar === 'gradasi') { alas = ctx.createLinearGradient(0, 0, 0, H()); alas.addColorStop(0, T.bg); alas.addColorStop(1, T.bg2); }
    const tembus = [T.bg, ...(tp.latar === 'gradasi' ? [T.bg2] : [])].some(w => uraiWarna(w).alfa < 1); lukisAlas(alas, tembus, [[0, 0, W(), H()]]); if (tp.airmark !== 'mati') lukisAirmark(T, p);
    ctx.font = huruf(); ctx.textBaseline = 'middle'; ctx.lineWidth = 1 / dpr * Math.max(1, Math.floor(dpr));

    /* garis bantu dan sumbu */
    const waktu = tandaWaktu(S.data.dates, a, b, xAt, sempit() ? 56 : 78).filter(t => t.x > K + 12 && t.x < L - 8);
    const hias = { ctx, xAt, yAt, jarak: jarak(), kiri: K, kanan: L, dasar, panel: P, yDi, T, data: S.data, a, b, huruf, terang: temaTerang() };
    if (opsi.hias?.belakang) { ctx.save(); ctx.beginPath(); ctx.rect(K, 0, L - K, dasar); ctx.clip(); opsi.hias.belakang(hias); ctx.restore(); }
    if (tp.tegak) { ctx.strokeStyle = T.tegak; waktu.forEach(t => garisTajam(ctx, tajam(t.x), 0, tajam(t.x), dasar)); } ctx.strokeStyle = T.datar;
    let yLalu = Infinity; const harga = [];
    angkaBulat(p.lo, p.hi, Math.max(2, p.h / (sempit() ? 44 : 50)) * (S.logY ? 2 : 1)).forEach(v => { const y = yAt(v); if (y < p.top + 6 || y > p.top + p.h - 6 || yLalu - y < 26) return; yLalu = y; harga.push([v, y]); if (tp.datar) garisTajam(ctx, K, tajam(y), L, tajam(y)); });
    P.slice(1).forEach(q => { if (q.lipat) return; ctx.setLineDash([3, 3]); ctx.strokeStyle = T.level; [...(q.s.levels || []), ...(q.s.zero ? [0] : [])].forEach(v => { const y = yDi(v, q); if (y > q.top && y < q.top + q.h) garisTajam(ctx, K, tajam(y), L, tajam(y)); }); ctx.setLineDash([]); });

    /* panel harga */
    potong(p, () => {
      const pakai = S.inds.filter(x => x.on && DEF[x.type].pane === 'price').map(x => [x, deret(x)]);
      pakai.forEach(([, s]) => (s.fill || []).forEach(f => bidang(f, p)));
      lukisVolume(T, p); pakai.forEach(([, s]) => s.profil && lukisProfil(s.profil, p, a, b)); lukisHarga(T, p);
      pakai.forEach(([x, s]) => {
        (s.lines || []).forEach(g => lukisGaris(g, p, x.w || g.w || 1.5));
        if (s.dots) { ctx.fillStyle = s.dots.color; const r = Math.max(1.1, Math.min(2.2, jarak() * 0.16)); for (let i = a; i <= b; i++) { const v = s.dots.data[i]; if (v != null) { ctx.beginPath(); ctx.arc(xAt(i), yAt(v), r, 0, 7); ctx.fill(); } } }
        lukisPola(s, T, a, b);
      });
      if (opsi.hias?.depan) { ctx.save(); opsi.hias.depan(hias); ctx.restore(); }
      lukisSemuaGambar(T, p);
    });

    /* panel indikator */
    P.slice(1).forEach(q => {
      const s = q.s, y0 = q.top - SEKAT;
      ctx.strokeStyle = T.sekat; ctx.setLineDash([]); garisTajam(ctx, 0, tajam(y0), W(), tajam(y0)); if (q.lipat) return;
      potong(q, () => {
        const { badan } = ukuranCandle(jarak(), dpr);
        if (s.levels && s.levels.length > 1 && s.range) { ctx.globalAlpha = 0.07; ctx.fillStyle = q.ind.color; ctx.fillRect(K, yDi(Math.max(...s.levels), q), L - K, yDi(Math.min(...s.levels), q) - yDi(Math.max(...s.levels), q)); ctx.globalAlpha = 1; }
        const d = s.bars || s.hist;
        if (d) dalamPiksel(ctx, () => { for (let i = a; i <= b; i++) { const v = d.data[i]; if (v != null) lukisBatang(ctx, dpr, xAt(i), yDi(v, q), yDi(0, q), badan, d.warna ? d.warna[i] : s.hist || !s.bars.byDir ? (v >= 0 ? T.volUp : T.volDn) : arahHari(i) ? T.volUp : T.volDn); } });
        (s.lines || []).forEach(g => lukisGaris(g, q, q.ind.w || g.w || 1.5)); lukisSemuaGambar(T, q);
      });
    });
    if (opsi.hias?.atas) { ctx.save(); ctx.beginPath(); ctx.rect(K, 0, L - K, dasar); ctx.clip(); opsi.hias.atas(hias); ctx.restore(); }

    /* sumbu harga dan waktu */
    lukisAlas(alas, tembus, [[L, 0, S.kanan, H()], [0, dasar, W(), BAWAH], [0, 0, K, H()]]);
    ctx.strokeStyle = T.axis; if (S.kanan) garisTajam(ctx, tajam(L), 0, tajam(L), dasar); garisTajam(ctx, 0, tajam(dasar), W(), tajam(dasar)); if (K) garisTajam(ctx, tajam(K), 0, tajam(K), dasar);
    ctx.strokeStyle = T.sekat; P.slice(1).forEach(q => { garisTajam(ctx, L, tajam(q.top - SEKAT), W(), tajam(q.top - SEKAT)); if (K) garisTajam(ctx, 0, tajam(q.top - SEKAT), K, tajam(q.top - SEKAT)); });
    // letak tulisan: sumbu harga di satu sisi, sumbu tambahan di sisi seberangnya
    const xU = balik() ? K - 7 : L + 7, aU = balik() ? 'right' : 'left', xL = balik() ? L + 6 : K - 6, aL = balik() ? 'left' : 'right', renggang = Math.max(sempit() ? 17 : 18, (tp.ukuran ?? 0) + 4), labelAkhir = ['semua', 'label'].includes(tp.akhir);
    // pegangan di garis antarpanel, supaya terlihat bisa ditarik
    ctx.fillStyle = T.muted; ctx.globalAlpha = 0.55; P.slice(1).forEach(q => { ctx.beginPath(); ctx.roundRect((K + L) / 2 - 14, q.top - SEKAT - 1, 28, 3, 1.5); ctx.fill(); }); ctx.globalAlpha = 1;
    let k = n() - 1; while (k >= 0 && !(S.data.close[k] > 0)) k--;
    const yAkhir = k >= 0 && labelAkhir ? yAt(S.data.close[k]) : -99, acuan = acuanHarga(T, p, k);   // angka yang tertutup tanda harga terakhir tidak ditulis
    ctx.font = hurufSkala(); ctx.fillStyle = T.muted; ctx.textAlign = aU; harga.forEach(([v, y]) => { if (Math.abs(y - yAkhir) > renggang && !acuan.some(d => d.yl != null && Math.abs(y - d.yl) <= renggang)) ctx.fillText(teksSumbu(v), xU, y); });
    P.slice(1).forEach(q => { if (q.lipat) return; const f = q.s.fmt || teksHarga, daftar = q.s.tanda?.(q) ?? q.s.levels ?? angkaBulat(q.lo, q.hi, Math.max(2, q.h / 34)); let y1 = Infinity; const tag = (tp.labelInd ? q.s.lines || [] : []).filter(g => !g.skala).map(g => (Array.isArray(g.data) && g.data[n() - 1] != null ? yDi(g.data[n() - 1], q) : -99)); [...daftar].sort((x, y) => x - y).forEach(v => { const y = yDi(v, q); if (y < q.top + 7 || y > q.top + q.h - (diatur(q) ? 24 : 6) || y1 - y < renggang || tag.some(z => Math.abs(z - y) < renggang)) return; y1 = y; ctx.fillStyle = T.muted; ctx.fillText(f(v), xU, y); }); });
    ctx.textAlign = 'center'; waktu.forEach(t => { ctx.font = hurufSkala(t.tebal ? 700 : 500); ctx.fillStyle = t.tebal ? T.text : T.muted; ctx.fillText(t.teks, t.x, dasar + BAWAH / 2); });

    /* nilai terakhir di sumbu */
    ctx.font = hurufSkala(600);
    if (tp.labelInd) P.slice(1).forEach(q => { if (q.lipat) return; const f = q.s.fmt || teksHarga, pakai = []; (q.s.lines || []).filter(g => !g.skala).forEach(g => { const v = Array.isArray(g.data) ? g.data[n() - 1] : null; if (v == null) return; const y = yDi(v, q); if (y < q.top || y > q.top + q.h || pakai.some(z => Math.abs(z - y) < 18)) return; pakai.push(y); label(ctx, y, f(v), g.color, '#0b120e'); }); });
    P.forEach(q => {
      const s = q.lain.kiri; if (!s || q.lipat || s.hampa) return; const v = akhirDari(s.data), ya = v ? yDi(v[1], s) : -99, dalam = tp.labelInd && ya > q.top + 2 && ya < q.top + q.h - 2, ruang = q.ind ? 0 : 14; let y1 = Infinity;
      ctx.font = hurufSkala(); ctx.textAlign = aL; ctx.textBaseline = 'middle';
      angkaBulat(s.lo, s.hi, Math.max(2, q.h / 60)).forEach(x => { const y = yDi(x, s); if (y < q.top + ruang + 9 || y > q.top + q.h - 7 || y1 - y < 20 || (dalam && Math.abs(y - ya) < 17)) return; y1 = y; ctx.fillStyle = s.warna; ctx.fillText(s.fmt(x), xL, y); });
      if (s.nama && (!dalam || ya > q.top + 24)) { ctx.font = huruf(600, sempit() ? 9.5 : 10); ctx.fillStyle = T.muted; ctx.textAlign = aL; ctx.fillText(s.nama, xL, q.top + 9); }
      if (dalam) { ctx.font = hurufSkala(600); label(ctx, ya, s.fmt(v[1]), s.warna, '#07110c', true); }
    });
    ctx.font = hurufSkala(600);
    if (!S.sembunyi) S.draws.concat(S.drawing || []).forEach(g => { const q = !g.hide && ['hline', 'hray'].includes(g.type) && panelGambar(g); if (!q) return; const v = g.pts[0].p, y = yDi(v, q); if (y > q.top && y < q.top + q.h) label(ctx, y, q.ind ? (q.s.fmt || teksHarga)(v) : teksSumbu(v), g.color || '#e0a940', '#0b120e'); });
    if (!S.sembunyi && tp.labelInd) S.draws.concat(S.drawing || []).forEach(g => { const f = !g.hide && LANJUT[g.type]?.label; if (!f) return; const v = f({ g, data: S.data }), y = v == null ? -1 : yAt(v); if (y > p.top && y < p.top + p.h) label(ctx, y, teksSumbu(v), g.color || '#e0a940', tintaDi(g.color || '#e0a940')); });
    lukisPulih(T);
    lukisAcuan(acuan);
    lukisSilang(); kabariTata();
  }
  /** Harga acuan yang diberi garis atau label: harga terakhir, penutupan sebelumnya, lalu tertinggi dan terendah di layar. `yl` tinggi labelnya. */
  function acuanHarga(T, p, k) {
    if (k < 0) return []; const t = S.tampil, D = S.data, daftar = [], polos = S.type !== 'columns' && S.type !== 'baseline' && satuSeri(), tinta = temaTerang() ? '#fff' : '#07110c';
    const tambah = (mode, v, lain) => { if (mode === 'mati' || !(v > 0)) return; const y = yAt(v); if (y > p.top && y < p.top + p.h) daftar.push({ v, y, garis: mode !== 'label', label: mode !== 'garis', ...lain }); };
    const w = S.tampil.warna[temaTerang() ? 'terang' : 'gelap'], warna = polos && T.garis ? T.garis : arahHari(k) ? T.up : T.dn;
    tambah(t.akhir, D.close[k], { warna, tinta: w.naik || w.turun || w.garis ? tintaDi(warna) : tinta, putus: [1.5, 2.5], nama: t.akhirNama && opsi.judul?.()[0] });
    const redup = { warna: T.muted, tinta: tintaDi(T.muted), putus: [4, 3] }; if (t.kemarin !== 'mati') tambah(t.kemarin, tutupLalu(D.close, k), redup);
    if (t.ujung !== 'mati') {
      const [a, b] = dilihat(), X = ohlc(); let hi = null, lo = null;
      for (let i = a; i <= b; i++) { if (!(X.c[i] > 0)) continue; const h = satuSeri() ? D.close[i] : X.h[i], l = satuSeri() ? D.close[i] : X.l[i]; if (hi == null || h > hi) hi = h; if (lo == null || l < lo) lo = l; }
      tambah(t.ujung, hi, { ...redup, warna: T.up, tinta: tintaDi(T.up) }); tambah(t.ujung, lo, { ...redup, warna: T.dn, tinta: tintaDi(T.dn) });
    }
    // nilai terakhir garis indikator di panel harga: warnanya sama dengan garisnya, paling banyak enam supaya sumbunya tetap terbaca
    if (t.labelInd) S.inds.filter(x => x.on && DEF[x.type].pane === 'price').flatMap(x => (deret(x).lines || []).filter(g => !g.skala && Array.isArray(g.data))).slice(0, 6).forEach(g => tambah('label', g.data[n() - 1], { warna: g.color, tinta: tintaDi(g.color) }));
    const sela = Math.max(sempit() ? 19 : 21, (t.ukuran ?? 0) + 7), setengah = tinggiLabel() / 2, berlabel = daftar.filter(d => d.label);
    letakLabel(berlabel.map(d => d.y), sela, Math.max(p.top, setengah), p.top + p.h - (S.panel.length > 1 ? setengah : 0)).forEach((y, i) => { berlabel[i].yl = y; });
    return daftar;
  }
  function lukisAcuan(daftar) {
    [...daftar].reverse().forEach(({ v, y, yl, garis, warna, tinta, putus, nama }) => {
      if (garis) { ctx.strokeStyle = warna; ctx.setLineDash(putus); garisTajam(ctx, S.kiri, tajam(y), ujung(), tajam(y)); ctx.setLineDash([]); }
      if (yl == null) return; label(ctx, yl, teksSumbu(v), warna, tinta);
      if (nama) { const l = ctx.measureText(nama).width + 12, x = balik() ? S.kiri + 1 : ujung() - l - 1; ctx.fillStyle = warna; ctx.beginPath(); ctx.roundRect(x, yl - 9, l, 18, 3); ctx.fill(); ctx.fillStyle = tinta; ctx.textAlign = 'center'; ctx.fillText(nama, x + l / 2, yl + 0.5); }
    });
  }
  /**
   * Latar satu bingkai. Warna latar pilihan pemakai bisa tembus pandang, jadi dasarnya ditutup warna tema yang pekat dulu;
   * tanpa itu bingkai sebelumnya tetap terlihat dan candle membayang waktu digeser. Kotak yang bertumpuk diisi sekali saja.
   */
  function lukisAlas(alas, tembus, kotak) {
    ctx.fillStyle = alas; if (!tembus) return kotak.forEach(k => ctx.fillRect(...k));
    ctx.beginPath(); kotak.forEach(k => ctx.rect(...k)); ctx.fillStyle = alasPekat(temaTerang()); ctx.fill(); ctx.fillStyle = alas; ctx.fill();
  }
  /** Kode emiten besar di belakang candle. */
  function lukisAirmark(T, p) {
    const [kode, bawahnya] = opsi.judul?.() ?? []; if (!kode) return; const x = S.kiri + lebarPlot() / 2, lengkap = S.tampil.airmark === 'lengkap' && bawahnya, uk = Math.max(20, Math.min(84, lebarPlot() / 5, p.h * 0.32)), y = p.top + p.h / 2 - (lengkap ? uk * 0.22 : 0);
    ctx.save(); ctx.fillStyle = T.airmark; ctx.textAlign = 'center'; ctx.textBaseline = 'middle'; ctx.font = huruf(700, uk); ctx.fillText(kode, x, y); if (lengkap) { ctx.font = huruf(600, uk * 0.34); ctx.fillText(bawahnya, x, y + uk * 0.72); } ctx.restore();
  }
  /** Tombol kecil "Auto" di sumbu panel indikator yang skalanya sedang diatur sendiri. */
  const kotakPulih = p => { const w = 30, x = balik() ? Math.max(2, S.kiri - w - 4) : ujung() + 5; return { x, y: p.top + p.h - 17, w, h: 14 }; };
  const tombolPulih = (q, tol = 0) => S.panel.find(p => { if (!diatur(p)) return false; const k = kotakPulih(p); return q.x >= k.x - tol && q.x <= k.x + k.w + tol && q.y >= k.y - tol && q.y <= k.y + k.h + Math.min(tol, 3); });
  function lukisPulih(T) {
    const daftar = S.panel.filter(diatur); if (!daftar.length) return; ctx.save(); ctx.font = huruf(600, 9.5); ctx.textAlign = 'center'; ctx.textBaseline = 'middle'; ctx.lineWidth = 1;
    daftar.forEach(p => { const k = kotakPulih(p); ctx.beginPath(); ctx.roundRect(k.x + 0.5, k.y + 0.5, k.w, k.h, 3); ctx.fillStyle = alasPekat(temaTerang()); ctx.fill(); ctx.strokeStyle = T.muted; ctx.stroke(); ctx.fillStyle = T.text; ctx.fillText('Auto', k.x + k.w / 2, k.y + k.h / 2 + 1); }); ctx.restore();
  }
  const temaTerang = () => document.documentElement.dataset.theme === 'light';
  const akhirDari = d => { for (let i = d.length - 1; i >= 0; i--) if (d[i] != null && Number.isFinite(d[i])) return [i, d[i]]; return null; };
  const alatLukis = (T, p = S.panel[0]) => ({ ctx, xAt, yAt: v => yDi(v, p), kiri: S.kiri, kanan: ujung(), a: Math.floor(S.i0), b: Math.ceil(S.i1), panel: p, T, data: S.data, huruf, satuanVolume: opsi.satuanVolume ?? 'lembar', teksHarga: p.ind ? p.s?.fmt || teksHarga : hargaTeks });
  /** Gambar milik satu panel. Yang di panel harga tidak bertanda; yang di panel indikator membawa kunci panelnya. */
  const diPanel = (g, p) => (g.panel ?? null) === (p.kunci ?? null);
  const panelGambar = g => S.panel.find(p => diPanel(g, p) && !p.lipat);
  function lukisSemuaGambar(T, p) {
    const alat = alatLukis(T, p); if (!S.sembunyi) S.draws.forEach((g, k) => { if (!g.hide && diPanel(g, p)) lukisGambar(alat, g, { pilih: k === S.sel }); });
    if (S.drawing && diPanel(S.drawing, p)) lukisGambar(alat, S.drawing, { pilih: true });
  }
  const minta = () => { if (!bingkai && !S.dead) bingkai = requestAnimationFrame(draw); };

  /* ---------- garis silang dan nilai ---------- */
  function lukisSilang() {
    siapkan(atas, ctxA); ctxA.clearRect(0, 0, W(), H()); if (!S.data) return;
    const s = S.cross, T = tema(); let i = n() - 1; const sr = S.panel[mode === 'pisah' ? mula?.k : sekatSorot];
    if (sr?.ind) { ctxA.fillStyle = T.text; ctxA.globalAlpha = 0.55; ctxA.fillRect(0, sr.top - SEKAT - 0.5, W(), 2); ctxA.globalAlpha = 1; }
    if (s) {
      i = Math.max(0, Math.min(n() - 1, Math.round(iAt(s.x)))); const bebas = Math.round(iAt(s.x)), x = xAt(bebas), K = S.kiri, L = ujung(), dasar = H() - BAWAH, q = S.panel.find(z => !z.lipat && s.y >= z.top && s.y <= z.top + z.h);
      const t0 = S.tampil; if (!t0.silang) return kabariNilai(i, true);
      ctxA.strokeStyle = T.cross; ctxA.lineWidth = t0.silangTebal; ctxA.setLineDash({ titik: [t0.silangTebal, 3 * t0.silangTebal], penuh: [] }[t0.silangGaya] ?? [4, 4]); if (x <= L && x >= K) garisTajam(ctxA, tajam(x), 0, tajam(x), dasar); if (q) garisTajam(ctxA, K, tajam(s.y), L, tajam(s.y)); ctxA.setLineDash([]);
      ctxA.font = hurufSkala(600); const gelap = temaTerang() ? '#101914' : '#3a5548';
      if (q) label(ctxA, s.y, q.ind ? (q.s.fmt || teksHarga)(nilaiDi(s.y, q)) : teksSumbu(pAt(s.y)), gelap, '#fff'); if (q?.lain?.kiri && !q.lain.kiri.hampa) label(ctxA, s.y, q.lain.kiri.fmt(nilaiDi(s.y, q.lain.kiri)), gelap, '#fff', true);
      const t = teksTanggal(S.data.dates[bebas], t0.format, t0.hari); if (t) { const w = ctxA.measureText(t).width + 16, kiri = Math.max(K, Math.min(L - w, x - w / 2)); ctxA.fillStyle = gelap; ctxA.beginPath(); ctxA.roundRect(kiri, dasar + 1, w, BAWAH - 4, [0, 0, 3, 3]); ctxA.fill(); ctxA.fillStyle = '#fff'; ctxA.textAlign = 'center'; ctxA.textBaseline = 'middle'; ctxA.fillText(t, kiri + w / 2, dasar + BAWAH / 2); }
    }
    kabariNilai(i, !!s);
  }
  function kabariNilai(i, aktif) {
    if (!opsi.onInfo) return; const D = S.data; while (!aktif && i > 0 && !(D.close[i] > 0)) i--;
    let lalu = i - 1; while (lalu >= 0 && !(D.close[lalu] > 0)) lalu--;
    const ada = D.close[i] > 0, tanpa = D.kosong?.[i];
    panggil('onInfo', { i, aktif, date: D.dates[i], open: ada && !tanpa ? D.open[i] : null, high: ada && !D.tanpaH?.[i] ? D.high[i] : null, low: ada && !D.tanpaL?.[i] ? D.low[i] : null, close: ada ? D.close[i] : null, vol: D.vol[i], naik: ada && arahHari(i), x: xAt(i), y: S.cross?.y ?? null,
      beda: ada && lalu >= 0 ? D.close[i] - D.close[lalu] : null, chg: ada && lalu >= 0 ? (D.close[i] / D.close[lalu] - 1) * 100 : null,
      inds: S.inds.map(x => { const s = deret(x), f = s.fmt || (DEF[x.type].pane === 'price' ? hargaTeks : teksHarga), v = []; (s.lines || []).forEach(g => { if (Array.isArray(g.data) && g.data[i] != null) v.push([(g.fmt || f)(g.data[i]), g.color]); }); if (s.tanpaData) v.push([s.tanpaData, null]); const d = s.hist || s.bars; if (d && d.data[i] != null) v.push([f(d.data[i]), null]); if (s.dots && s.dots.data[i] != null) v.push([f(s.dots.data[i]), s.dots.color]); return { id: x.id, nilai: v }; }) });
  }
  let tataLalu = '';
  function kabariTata() {
    const t = S.panel.map(p => ({ id: p.ind?.id ?? null, lipat: !!p.lipat, top: Math.round(p.top), h: Math.round(p.h) })), k = JSON.stringify([t, S.kanan, S.kiri]);
    if (k !== tataLalu) { tataLalu = k; panggil('onTata', t, S.kanan, S.kiri); }
    kabariPilih();
  }
  let pilihLalu = '';
  function kabariPilih() {
    const g = S.sel != null && !S.objDrag && !S.drawing ? S.draws[S.sel] : null, i = g && { i: S.sel, type: g.type, color: g.color || '#e0a940', w: g.w || 2, lock: !!g.lock, text: g.text || '' }, k = JSON.stringify(i);
    if (k !== pilihLalu) { pilihLalu = k; panggil('onPilih', i); }
  }

  /* ---------- riwayat urungkan dan ulangi ---------- */
  // Kalau lapisannya milik pemakai mesin ini (`lapisanLuar`), yang diurungkan hanya gambar
  const rekam = () => JSON.stringify(opsi.lapisanLuar ? { d: S.draws } : { d: S.draws, n: S.inds });
  const lapor = () => panggil('onRiwayat', pos > 0, pos < riwayat.length - 1);
  function catat() { if (diam) return; const r = rekam(); if (r === riwayat[pos]) return; riwayat = riwayat.slice(Math.max(0, pos - 58), pos + 1).concat(r); pos = riwayat.length - 1; lapor(); }
  function mulaiRiwayat() { riwayat = [rekam()]; pos = 0; lapor(); }
  function langkah(d) {
    if (!riwayat[pos + d]) return; const lama = JSON.parse(riwayat[pos]), r = JSON.parse(riwayat[pos += d]);
    diam = true; S.drawing = null; S.sel = null; S.draws = r.d; if (r.n) { S.inds = r.n; S.cache = {}; } draw();
    if (JSON.stringify(lama.d) !== JSON.stringify(r.d)) panggil('onDraws', d < 0 ? 'undo' : 'redo'); if (JSON.stringify(lama.n) !== JSON.stringify(r.n)) panggil('onInds', S.inds); diam = false; lapor();
  }
  const ubahGambar = sebab => { catat(); draw(); panggil('onDraws', sebab); };
  const ubahInd = () => { S.cache = {}; catat(); draw(); panggil('onInds', S.inds); };

  /* ---------- geser dan perbesar ---------- */
  const batasLebar = t => { const N = n(); return Math.max(8, Math.min(Math.max(30, N * 1.15, N + 1 + (S.tampil.kanan ?? 0)), t)); };
  function batasi() {
    const N = n(); if (!N) return; const t = batasLebar(S.i1 - S.i0);
    S.i0 = Math.max(-t * 0.5, Math.min(N - Math.min(6, N), S.i0)); S.i1 = S.i0 + t;
  }
  function perbesar(f, x) { const p = iAt(x) + 0.5; S.i0 = p - (p - S.i0) * f; const t = (S.i1 - p) * f; S.i1 = p + t; batasi(); minta(); }
  function meluncur(v) { cancelAnimationFrame(luncur); if (Math.abs(v) < 0.05) return; let t0 = performance.now(); const jalan = t => { const dt = Math.min(40, t - t0); t0 = t; const d = -v * dt / jarak(); S.i0 += d; S.i1 += d; const s = S.i0; batasi(); draw(); v *= 0.994 ** dt; if (Math.abs(v) > 0.03 && s === S.i0) luncur = requestAnimationFrame(jalan); }; luncur = requestAnimationFrame(jalan); }

  /* ---------- penunjuk: tetikus, pena, dan jari lewat satu jalur ---------- */
  const jari = new Map(); let ketuk = null, duaLalu = 0, mode = null, mula = null, tahan = 0, sentuhLalu = 0, laju = [];
  const letak = e => { const r = kanvas.getBoundingClientRect(); return { x: e.clientX - r.left, y: e.clientY - r.top }; };
  const sekat = (y, tol) => S.panel.findIndex((q, k) => k && Math.abs(y - q.top) <= tol);
  const daerah = ({ x, y }, tol = PEGANG) => (sekat(y, tol) > 0 ? 'pisah' : y > H() - BAWAH ? 'waktu' : x > ujung() ? (balik() ? 'kiri' : 'harga') : x < S.kiri ? (balik() ? 'harga' : 'kiri') : 'isi');
  const panelDi = y => S.panel.find(q => y >= q.top && y <= q.top + q.h) ?? S.panel[0];
  const kenaDi = (q, sentuh) => { const p = panelDi(q.y); return S.sembunyi || p.lipat ? null : kenaGambar(alatLukis(tema(), p), S.draws, q.x, q.y, sentuh ? 13 : 7, S.sel); };
  /** Titik gambar di bawah penunjuk, dalam satuan panelnya. Di panel indikator penunjuknya ditahan di dalam panel, dan magnetnya menempel ke garis atau batangnya. */
  function titik(q, p = S.panel[0]) {
    const y = p.ind ? Math.max(p.top, Math.min(p.top + p.h, q.y)) : q.y; let i = iAt(q.x), v = nilaiDi(y, p); const k = Math.round(i), D = S.data;
    if (S.magnet && D.close[k] > 0) {
      const calon = p.ind ? [...(p.s.lines || []).filter(g => !g.skala), p.s.hist, p.s.bars].map(g => (Array.isArray(g?.data) ? g.data[k] : null)).filter(z => z != null && Number.isFinite(z)) : [...(D.kosong?.[k] ? [] : [D.open[k]]), D.high[k], D.low[k], D.close[k]];
      const d = calon.map(z => [Math.abs(yDi(z, p) - y), z]).sort((a, b) => a[0] - b[0])[0]; if (d) { i = k; if (d[0] < 28) v = d[1]; }
    }
    return { i, p: p.ind ? v : Math.max(0, v) };
  }
  const titikBaru = q => titik(q, panelGambar(S.drawing));
  const kursor = k => { if (kanvas.style.cursor !== k) kanvas.style.cursor = k; };
  function selesaiGambar() {
    const g = S.drawing; S.drawing = null; mode = null; if (!g) return; if (TITIK[g.type] === Infinity) kabariSambung();
    if (KUAS.has(g.type) && g.pts.length > 300) { const k = (g.pts.length - 1) / 299; g.pts = Array.from({ length: 300 }, (_, i) => g.pts[Math.round(i * k)]); }   // server menerima paling banyak 400 titik
    const L = LANJUT[g.type]; if (L?.lengkapi && g.pts.length === 1) { const p = S.panel[0]; g.pts = L.lengkapi(g.pts, { lebar: S.i1 - S.i0, rentang: S.logY ? g.pts[0].p * 0.4 : p.hi - p.lo }); }
    const butuh = TITIK[g.type] ?? 2, geser = KUAS.has(g.type) ? g.pts.length > 2 : butuh === 1 || g.pts.some(q => Math.abs(q.i - g.pts[0].i) > 0.01 || Math.abs(q.p - g.pts[0].p) > 1e-9);
    if (geser) { S.draws.push(g); S.sel = S.draws.length - 1; if (!S.tetap) aturAlat(null, true); ubahGambar('add'); } else draw();
  }
  /** Alat banyak titik: tiap ketukan menambah titik. Selesai dengan mengetuk titik terakhir lagi, titik pertama, Enter, atau tombol Selesai. */
  function sambung(g, sentuh) {
    const p = panelGambar(g), di = t => ({ x: xAt(t.i), y: yDi(t.p, p) }), dekat = (a, b, r) => Math.hypot(di(a).x - di(b).x, di(a).y - di(b).y) <= r, t = g.pts[g.aktif], r = sentuh ? 16 : 8;
    if (g.aktif > 1 && dekat(t, g.pts[g.aktif - 1], r)) return selesaiSambung();
    if (g.type === 'polyline' && g.aktif > 2 && dekat(t, g.pts[0], r)) { g.pts[g.aktif] = { ...g.pts[0] }; return selesaiGambar(); }
    if (g.aktif === 1 && dekat(t, g.pts[0], 4)) return minta();
    if (g.pts.length >= 200) return selesaiGambar(); g.pts.push({ ...t }); g.aktif += 1; kabariSambung(); minta();
  }
  /** Titik yang masih mengikuti penunjuk dibuang, sisanya jadi gambar. */
  function selesaiSambung() { const g = S.drawing; if (!g || TITIK[g.type] !== Infinity) return false; if (g.aktif < 2) { S.drawing = null; kabariSambung(); draw(); return true; } g.pts.length = g.aktif; selesaiGambar(); return true; }
  const kabariSambung = () => panggil('onSambung', S.drawing && TITIK[S.drawing.type] === Infinity ? S.drawing.aktif : 0);
  const tanda = p => (p.kunci ? { panel: p.kunci } : {});
  function titikKetiga(g) { const [a, b] = g.pts, r = panelGambar(g); return g.type === 'channel' || g.type === 'tri' ? { i: (a.i + b.i) / 2, p: Math.min(a.p, b.p) - Math.max(Math.abs(a.p - b.p) * 0.4, (r.hi - r.lo) * 0.05) } : { i: b.i, p: b.p + (a.p - b.p) * 0.5 }; }
  async function tulis(q) { const p = panelDi(q.y), t = titik(q, p); mode = null; const isi = await opsi.mintaTeks?.(q); if (S.dead) return; if (isi?.trim()) { S.draws.push({ type: 'text', ...tanda(p), pts: [t], text: isi.trim().slice(0, 200), color: S.color, w: S.w }); S.sel = S.draws.length - 1; aturAlat(null, true); ubahGambar('add'); } else { aturAlat(null, true); draw(); } }

  function turun(e) {
    if (S.dead || !S.data || (e.pointerType === 'mouse' && e.button !== 0)) return;
    const q = letak(e), sentuh = e.pointerType !== 'mouse'; cancelAnimationFrame(luncur); jari.set(e.pointerId, q);
    try { kanvas.setPointerCapture(e.pointerId); } catch { /* penunjuk sudah lepas */ }
    if (jari.size === 2) {
      clearTimeout(tahan); S.cross = null;
      // jari kedua datang: gambar yang sedang digeser disimpan di tempat terakhirnya, dan titik yang sudah dipasang tidak hilang
      const geser = S.objDrag?.geser; S.objDrag = null; if (geser) ubahGambar('edit');
      if (mode === 'gambar' && !mula?.lanjut) S.drawing = null;
      const [a, b] = [...jari.values()]; mode = 'cubit'; mula = { d: Math.max(20, Math.hypot(a.x - b.x, a.y - b.y)), x: (a.x + b.x) / 2, i0: S.i0, i1: S.i1 }; return draw();
    }
    if (jari.size > 2) return;
    const z = daerah(q, sentuh ? PEGANG_JARI : PEGANG); laju = [[performance.now(), q.x]];
    mula = { ...q, i0: S.i0, i1: S.i1, lo: S.panel[0].lo, hi: S.panel[0].hi, log: S.logY, geser: false, sentuh };
    const pulih = tombolPulih(q, sentuh ? 9 : 3); if (pulih) { mode = 'pulih'; mula.p = pulih; return; }
    if (z === 'pisah') { const k = sekat(q.y, sentuh ? PEGANG_JARI : PEGANG); mode = 'pisah'; mula.k = k; mula.tinggi = S.panel.map(p => p.h); S.cross = null; return; }
    if (z === 'kiri' || (z === 'harga' && panelDi(q.y).ind)) { const p = panelDi(q.y), nama = `${p.kunci ?? 'harga'}${z === 'kiri' ? ':kiri' : ''}`; mode = 'faktor'; mula.nama = nama; mula.f = S.faktor[nama] ?? 1; return; }
    if (z !== 'isi') { mode = z; return; }
    const pq = S.drawing ? panelGambar(S.drawing) : panelDi(q.y); if (S.drawing && !pq) S.drawing = null;   // panelnya dilipat atau dimatikan di tengah menggambar
    if (S.tool && pq && !pq.lipat && q.y <= H() - BAWAH) {
      S.cross = sentuh ? null : S.cross;
      if (LANJUT[S.tool]?.harga && pq.ind) { mode = null; return; }   // butuh harga dan volume, jadi hanya di panel harga
      if (S.tool === 'text') { mode = 'teks'; return; }
      if (S.drawing) { S.drawing.pts[S.drawing.aktif] = titikBaru(q); mode = 'gambar'; mula.lanjut = true; return minta(); }
      const t = titik(q, pq), butuh = TITIK[S.tool] ?? 2; S.sel = null; mode = 'gambar';
      S.drawing = { type: S.tool, ...tanda(pq), color: S.color, w: S.w, pts: butuh === 1 ? [t] : [t, { ...t }], aktif: butuh === 1 ? 0 : 1 };
      Object.defineProperty(S.drawing, 'aktif', { enumerable: false, writable: true }); return minta();
    }
    const kena = kenaDi(q, sentuh);
    if (kena) {
      S.sel = kena.k; const g = S.draws[kena.k]; mode = S.kunci || g.lock ? 'pilih' : 'objek';
      if (mode === 'objek') S.objDrag = { k: kena.k, pegang: kena.pegang, asal: g.pts.map(t => ({ ...t })), geser: false };
      return draw();
    }
    if (S.sel != null) { S.sel = null; minta(); }
    mode = 'geser'; mula.p = panelDi(q.y); mula.g0 = Object.fromEntries(kunciSkala(mula.p).map(k => [k, S.geserY[k] ?? 0])); mula.f0 = { ...S.faktor }; if (!sentuh) kursor('grabbing');
    else tahan = setTimeout(() => { if (mode === 'geser' && mula && !mula.geser) { mode = 'lihat'; S.cross = q; lukisSilang(); } }, TAHAN);
  }
  function gerak(e) {
    if (S.dead || !S.data) return; const q = letak(e), sentuh = e.pointerType !== 'mouse';
    if (!jari.has(e.pointerId)) {                                 // tetikus melayang
      if (sentuh || performance.now() - sentuhLalu < 900) return;
      if (S.drawing && panelGambar(S.drawing)) { S.drawing.pts[S.drawing.aktif] = titikBaru(q); minta(); }
      const z = tombolPulih(q, 3) ? 'pulih' : daerah(q); S.cross = z === 'isi' ? q : null; sorotSekat(z === 'pisah' ? sekat(q.y, PEGANG) : 0);
      const kena = z === 'isi' && !S.tool ? kenaDi(q) : null; kursor(z === 'pulih' ? 'pointer' : z === 'pisah' ? 'row-resize' : z === 'harga' || z === 'kiri' ? 'ns-resize' : z === 'waktu' ? 'ew-resize' : kena ? (kena.pegang >= 0 ? 'nwse-resize' : 'pointer') : 'crosshair');
      return lukisSilang();
    }
    jari.set(e.pointerId, q);
    if (mode === 'cubit') { if (jari.size < 2) return; const [a, b] = [...jari.values()], f = mula.d / Math.max(20, Math.hypot(a.x - b.x, a.y - b.y)), t0 = mula.i1 - mula.i0, r = (mula.x - S.kiri) / lebarPlot(), pusat = mula.i0 + r * t0, t = t0 * f, x = ((a.x + b.x) / 2 - S.kiri) / lebarPlot(); S.i0 = pusat - x * t; S.i1 = S.i0 + t; batasi(); return minta(); }
    if (!mula) return; const dx = q.x - mula.x, dy = q.y - mula.y; if (Math.hypot(dx, dy) > 5) { if (!mula.geser && mode === 'geser') { mula.x0 = 0; } mula.geser = true; clearTimeout(tahan); }
    if (mode === 'lihat') { S.cross = { x: Math.max(S.kiri, Math.min(ujung() - 1, q.x)), y: q.y }; return lukisSilang(); }
    if (mode === 'gambar' && S.drawing && panelGambar(S.drawing)) { const g = S.drawing; if (KUAS.has(g.type)) { if (g.pts.length < 1500) g.pts.push(titikBaru(q)); } else g.pts[g.aktif] = titikBaru(q); if (!sentuh) S.cross = q; return minta(); }
    if (mode === 'objek' && S.objDrag) {
      if (!mula.geser) return; const o = S.objDrag, g = S.draws[o.k], p = g && panelGambar(g); if (!p) return; const t = titik(q, p); o.geser = true;
      if (o.pegang >= 0 && !KUAS.has(g.type)) { const tutup = g.type === 'polyline' && o.pegang === 0 && g.pts.length > 3 && g.pts.at(-1).i === g.pts[0].i && g.pts.at(-1).p === g.pts[0].p; g.pts[o.pegang] = t; if (tutup) g.pts[g.pts.length - 1] = { ...t }; LANJUT[g.type]?.ikat?.(g.pts, o.pegang); } else { const di = iAt(q.x) - iAt(mula.x), r = p.log ? nilaiDi(q.y, p) / nilaiDi(mula.y, p) : null, dp = nilaiDi(q.y, p) - nilaiDi(mula.y, p); g.pts = o.asal.map(z => ({ i: z.i + di, p: r ? z.p * r : z.p + dp })); if (S.magnet && g.pts.length === 1) g.pts = [t]; }
      S.cross = null; return minta();
    }
    if (mode === 'geser' && mula.geser) {
      const t = mula.i1 - mula.i0, d = -dx / (lebarPlot() / t); S.i0 = mula.i0 + d; S.i1 = mula.i1 + d; batasi();
      if (mula.p?.ind) geserTegak(mula.p, dx, dy, sentuh);
      else if (S.yManual) { if (S.logY) { const r = Math.exp(dy / S.panel[0].h * (ln(mula.hi) - ln(mula.lo))); S.yMin = mula.lo * r; S.yMax = mula.hi * r; } else { const g = dy / S.panel[0].h * (mula.hi - mula.lo); S.yMin = mula.lo + g; S.yMax = mula.hi + g; } }
      laju.push([performance.now(), q.x]); if (laju.length > 6) laju.shift(); S.cross = null; return minta();
    }
    if (mode === 'harga' && mula.geser) { skalaHargaTangan(mula.lo, mula.hi, Math.exp(dy / 170)); return minta(); }
    if (mode === 'faktor' && mula.geser) { S.faktor[mula.nama] = Math.max(0.05, Math.min(20, mula.f * Math.exp(dy / 170))); return minta(); }
    // seperti di TradingView: sumbu tanggal ditarik ke kiri membesar, ke kanan mengecil, dengan tepi kanan tetap di tempatnya, juga di batas perkecilannya
    if (mode === 'waktu') { const t = (mula.i1 - mula.i0) * Math.exp(dx / 200); S.i1 = mula.i1; S.i0 = S.i1 - Math.min(batasLebar(t), Math.max(8, 2 * S.i1)); batasi(); return minta(); }
    if (mode === 'pisah') {
      if (!S.panel[mula.k]) { mode = null; return; }   // indikatornya hilang selagi garisnya ditarik
      // garisnya memindahkan ruang antara panel di atas dan di bawahnya; panel yang ditarik sampai habis dilipat, dan ditarik lagi terbuka
      const ruang = H() - ATAS - BAWAH, k = mula.k, bawahnya = S.panel[k], atasnya = S.panel[k - 1], jumlah = mula.tinggi[k - 1] + mula.tinggi[k];
      const batasAtas = atasnya.ind ? LIPAT : HARGA_MIN, h = Math.max(LIPAT, Math.min(jumlah - batasAtas, mula.tinggi[k] - dy));
      S.panel.slice(1).forEach((p, j) => { if (!S.lipat[p.kunci]) S.tinggi[p.kunci] = mula.tinggi[j + 1] / ruang; });
      const pasang = (p, t) => { if (t < PANEL_MIN) S.lipat[p.kunci] = true; else { delete S.lipat[p.kunci]; S.tinggi[p.kunci] = t / ruang; } };
      pasang(bawahnya, h); if (atasnya.ind) pasang(atasnya, jumlah - h); return minta();
    }
  }
  /**
   * Geser tegak isi panel indikator. Tetikus boleh langsung menggesernya asal tarikannya memang tegak, supaya geser mendatar tidak ikut naik turun.
   * Di layar sentuh hanya berlaku sesudah skala panelnya diatur, atau di layar penuh, karena usapan tegak biasa milik halaman.
   */
  function geserTegak(p, dx, dy, sentuh) {
    mula.tegak ??= diatur(p) || ((!sentuh || !!opsi.penuh?.()) && Math.abs(dy) > Math.abs(dx)); if (!mula.tegak) return;
    kunciSkala(p).forEach(k => { S.geserY[k] = Math.max(-3, Math.min(3, (mula.g0[k] ?? 0) + dy / p.h)); });
  }
  let sekatSorot = 0; const sorotSekat = k => { sekatSorot = k; };
  function naik(e) {
    if (!jari.has(e.pointerId)) return; const q = letak(e), sentuh = e.pointerType !== 'mouse', batal = e.type === 'pointercancel'; jari.delete(e.pointerId); clearTimeout(tahan); if (sentuh) sentuhLalu = performance.now();
    if (mode === 'cubit') { if (jari.size === 1) { mode = 'geser'; const [s] = jari.values(); mula = { ...s, i0: S.i0, i1: S.i1, lo: S.panel[0].lo, hi: S.panel[0].hi, geser: true }; } else mode = null; return; }
    if (jari.size) return; const m = mode; mode = null; if (m === 'pisah' && mula.geser) kabariTinggi();
    if (m === 'pulih') { const { p } = mula; mula = null; if (!batal && tombolPulih(q, 12) === p) pulihkan(p); return draw(); }
    // dua ketukan jari dikenali sendiri, karena tidak semua peramban HP mengirim dblclick
    if (sentuh && !batal && !mula.geser && !['teks', 'gambar', 'objek', 'lihat'].includes(m)) { const t = performance.now(); if (ketuk && t - ketuk[0] < 320 && Math.hypot(q.x - ketuk[1].x, q.y - ketuk[1].y) < 26) { ketuk = null; duaLalu = t; mula = null; return atasi(q); } ketuk = [t, q]; }
    if (m === 'teks') { if (!batal && !mula.geser) tulis(q); }
    else if (m === 'gambar' && S.drawing) {
      if (batal) { S.drawing = null; kabariSambung(); draw(); } else {
        const g = S.drawing, butuh = TITIK[g.type] ?? 2;
        if (butuh === 1) selesaiGambar();
        else if (butuh === Infinity) sambung(g, sentuh);
        else if (!mula.geser && !mula.lanjut) { /* ketukan pertama: titik berikutnya menyusul */ }
        else if (butuh === 3 && g.pts.length === 2) { if (mula.geser && !mula.lanjut) { g.pts.push(titikKetiga(g)); selesaiGambar(); } else { g.pts.push({ ...g.pts[1] }); g.aktif = 2; minta(); } }
        else selesaiGambar();
      }
    } else if (m === 'objek' && S.objDrag) { const o = S.objDrag; S.objDrag = null; if (batal) S.draws[o.k].pts = o.asal; if (o.geser && !batal) ubahGambar('edit'); else draw(); }
    else if (m === 'geser' && mula.geser && !batal) { const t = laju.at(-1), s = laju[0], dt = t[0] - s[0]; if (sentuh && dt > 0 && performance.now() - t[0] < 60) meluncur((t[1] - s[1]) / dt); kursor('crosshair'); }
    if (sentuh && S.cross) S.cross = null;
    mula = null; lukisSilang();
  }
  const pergi = () => { if (sekatSorot) { sekatSorot = 0; lukisSilang(); } if (!jari.size && S.cross) { S.cross = null; lukisSilang(); } };
  // Jari yang sedang menahan nilai, melukis, atau mencubit tidak ikut menggulir halaman; usapan tegak biasa tetap menggulir.
  const jagaGulir = e => { if (e.cancelable && (e.touches.length > 1 || (mode && mode !== 'geser') || (mode === 'geser' && mula?.geser && opsi.penuh?.()))) e.preventDefault(); };
  /** Roda di atas sumbu nilai memperbesar atau mengecilkan skala sumbu itu saja. */
  function rodaSkala(q, z, f) {
    const p = panelDi(q.y); if (z === 'kiri' || p.ind) { const k = `${p.kunci ?? 'harga'}${z === 'kiri' ? ':kiri' : ''}`; S.faktor[k] = Math.max(0.05, Math.min(20, (S.faktor[k] ?? 1) * f)); return minta(); }
    skalaHargaTangan(S.yMin, S.yMax, f); minta();
  }
  function skalaHargaTangan(lo, hi, f) {
    S.yManual = true; const u = S.logY ? ln : v => v, k = S.logY ? Math.exp : v => v, m = (u(lo) + u(hi)) / 2, r = (u(hi) - u(lo)) / 2 * f; S.yMin = k(m - r); S.yMax = k(m + r); S.rasioNilai = null; panggil('onSkala', false);
  }
  function roda(e) { if (!S.data) return; e.preventDefault(); cancelAnimationFrame(luncur); const q = letak(e), k = e.deltaMode === 1 ? 30 : 1, z = daerah(q, 0); if ((z === 'harga' || z === 'kiri') && Math.abs(e.deltaY) >= Math.abs(e.deltaX)) return rodaSkala(q, z, Math.exp(Math.max(-120, Math.min(120, e.deltaY * k)) * 0.0016)); if (Math.abs(e.deltaX) > Math.abs(e.deltaY) || e.shiftKey) { const d = (e.deltaX || e.deltaY) * k / jarak(); S.i0 += d; S.i1 += d; batasi(); return minta(); } perbesar(Math.exp(Math.max(-120, Math.min(120, e.deltaY * k)) * 0.0016), Math.max(S.kiri, Math.min(q.x, ujung()))); }
  const kabariTinggi = () => panggil('onTinggi', { tinggi: { ...S.tinggi }, lipat: { ...S.lipat } });
  const duaKali = e => { if (performance.now() - duaLalu > 700) atasi(letak(e)); };
  /** Ketuk dua kali mengembalikan yang diubah: tinggi panel di garisnya, skala di sumbunya, atau skala dan rentang di kanvasnya. */
  function atasi(q) {
    if (S.tool || S.drawing) return; const z = daerah(q, PEGANG);
    if (z === 'pisah') { S.tinggi = {}; S.lipat = {}; draw(); return kabariTinggi(); }
    if (z === 'waktu') return panggil('onAwal');
    const p = panelDi(q.y); if (p.ind && diatur(p)) { pulihkan(p); return draw(); } if (p.ind && z === 'harga') return;
    if (z === 'kiri') { delete S.faktor[`${p.kunci ?? 'harga'}:kiri`]; return draw(); }
    const ubah = S.yManual || Object.keys(S.faktor).length > 0 || Object.keys(S.geserY).length > 0; S.faktor = {}; S.geserY = {}; if (S.yManual) { S.yManual = false; S.rasioNilai = null; panggil('onSkala', true); }
    if (!ubah && opsi.ketukAwal) panggil('onAwal'); else draw();
  }
  function papan(e) {
    if (S.dead || !kanvas.isConnected || kanvas.offsetParent === null && !opsi.penuh?.()) return; const t = e.target || {}; if (/^(INPUT|TEXTAREA|SELECT)$/.test(t.tagName || '') || t.isContentEditable) return;
    const ctrl = e.ctrlKey || e.metaKey, k = e.key.toLowerCase();
    if (ctrl && (k === 'z' || k === 'y')) { if (riwayat.length < 2) return; e.preventDefault(); return langkah(k === 'y' || e.shiftKey ? 1 : -1); }
    if (e.key === 'Enter' && S.drawing && selesaiSambung()) { e.preventDefault(); return; }
    if (e.key === 'Escape') { if (S.drawing) { S.drawing = null; kabariSambung(); draw(); } else if (S.tool) aturAlat(null, true); else if (S.sel != null) { S.sel = null; draw(); } else return; e.stopPropagation(); return; }
    if ((e.key === 'Delete' || e.key === 'Backspace') && S.sel != null) { e.preventDefault(); hapusPilihan(); }
  }
  function hapusPilihan() { const g = S.draws[S.sel]; if (!g || g.lock || S.kunci) return; S.draws.splice(S.sel, 1); S.sel = null; ubahGambar('delete'); }
  function aturAlat(k, kabari = false) { S.tool = k && ALAT[k] ? k : null; if (S.drawing) { S.drawing = null; kabariSambung(); } if (S.tool) S.sel = null; kanvas.style.touchAction = S.tool || opsi.penuh?.() ? 'none' : 'pan-y'; if (kabari) panggil('onAlat', S.tool); minta(); }

  const DENGAR = [['pointerdown', turun], ['pointermove', gerak], ['pointerup', naik], ['pointercancel', naik], ['pointerleave', pergi], ['dblclick', duaKali], ['mousedown', e => { if (performance.now() - sentuhLalu < 900) e.preventDefault(); }], ['contextmenu', e => { if (jari.size || S.tool) e.preventDefault(); }]];
  DENGAR.forEach(([k, f]) => kanvas.addEventListener(k, f)); kanvas.addEventListener('wheel', roda, { passive: false }); kanvas.addEventListener('touchmove', jagaGulir, { passive: false }); window.addEventListener('keydown', papan);
  kanvas.style.touchAction = 'pan-y'; kanvas.style.cursor = 'crosshair';
  const ukur = new ResizeObserver(() => { if (!mula) draw(); else minta(); }); ukur.observe(kanvas);
  const gantiTema = new MutationObserver(() => requestAnimationFrame(draw)); gantiTema.observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] });
  document.fonts?.ready.then(minta);

  // Keterangan indikator dan tombol geser menumpang di atas kanvas. Tarikan dan roda yang dimulai di sana diteruskan ke grafik; ketukannya tetap milik mereka.
  const TUMPANG = '.gt-leg,.gt-navi'; let titip = null, baruTitip = 0;
  const tumpang = e => e.target !== kanvas && !!e.target.closest?.(TUMPANG);
  const LUAR = [['pointerdown', e => { baruTitip = 0; titip = tumpang(e) && (e.pointerType !== 'mouse' || e.button === 0) ? { id: e.pointerId, x: e.clientX, y: e.clientY, pisah: daerah(letak(e), e.pointerType === 'mouse' ? PEGANG : PEGANG_JARI) === 'pisah' } : null; }],
    ['touchmove', e => { if (tumpang(e)) { if (titip?.pisah && e.cancelable) e.preventDefault(); else jagaGulir(e); } }],
    ['pointermove', e => {
      if (!titip || titip.id !== e.pointerId || !e.buttons || Math.hypot(e.clientX - titip.x, e.clientY - titip.y) < 6) return; const { id: pointerId, x: clientX, y: clientY } = titip; titip = null; baruTitip = performance.now();
      turun({ pointerId, clientX, clientY, pointerType: e.pointerType, button: 0 }); gerak(e);
    }],
    ['pointerup', () => { titip = null; }], ['pointercancel', () => { titip = null; }], ['wheel', e => { if (tumpang(e)) roda(e); }]];
  LUAR.forEach(([k, f]) => wadah?.addEventListener(k, f, k === 'wheel' || k === 'touchmove' ? { passive: false } : undefined));
  const redamKlik = e => { if (baruTitip && performance.now() - baruTitip < 10000 && e.target !== kanvas) { e.stopPropagation(); e.preventDefault(); } baruTitip = 0; }; wadah?.addEventListener('click', redamKlik, true);

  /* ---------- dipakai mesin Terminal dan panelnya ---------- */
  return {
    kanvas, state: S, draw,
    setData(D, kunci) { S.data = D; S.cacheKey = kunci; S.cache = {}; ha = null; S.drawing = null; S.objDrag = null; },
    /** Data yang sama banyak barnya dengan isi yang dilengkapi: rentang, skala, dan gambar yang sedang dibuat tidak berubah. */
    lengkapiData(D) { S.data = D; S.cache = {}; ha = null; minta(); },
    fit(bar) { const N = n(), t = bar ? Math.min(N, bar) : N, sisa = S.tampil.kanan ?? Math.max(3, Math.round(t * (sempit() ? 0.05 : 0.04))); S.i0 = N - t - 0.5; S.i1 = N + sisa; if (t < 12) { S.i0 -= 3; } S.yManual = false; S.rasioNilai = null; panggil('onSkala', true); batasi(); draw(); },
    addInd(type, params, lain = {}) {
      const d = DEF[type]; if (!d) return null; const ma = S.inds.filter(x => d.group === 'Moving Average' && DEF[x.type].group === d.group), palet = window.MA_COLORS || [d.color], terpakai = ma.flatMap(x => (x.type === 'macross' ? ['#e0a940', '#4d9fff'] : [x.color]));
      const ind = { id: `i${S.seq++}`, type, params: window.indClampParams(type, params, null), on: true, color: lain.color || (['ma', 'ema', 'wma'].includes(type) || (d.group === 'Moving Average' && d.warna && terpakai.includes(d.color)) ? warnaJarang(palet, terpakai) : d.color) };
      if (lain.w) ind.w = lain.w; S.inds.push(ind); ubahInd(); return ind;
    },
    updateInd(k, params, lain = {}) { const x = S.inds.find(z => z.id === k); if (!x) return; x.params = window.indClampParams(x.type, params, x.params); if (lain.color) x.color = lain.color; if (lain.w) x.w = lain.w; ubahInd(); },
    /** `biarkan` membiarkan gambar di panelnya, untuk set indikator yang dipasang ulang, bukan dihapus pemakainya. */
    removeInd(k, biarkan) {
      if (biarkan) { S.inds = S.inds.filter(x => x.id !== k); return ubahInd(); }
      const lama = new Map(S.inds.map(x => [kunciPanel(x), x.id])); S.inds = S.inds.filter(x => x.id !== k); const baru = new Map(S.inds.map(x => [x.id, kunciPanel(x)]));
      // gambar di panel yang dihapus ikut terhapus; panel sejenis di belakangnya naik satu nomor, jadi gambarnya ikut pindah
      const d = S.draws.filter(g => !g.panel || baru.has(lama.get(g.panel)) || !lama.has(g.panel)).map(g => { const p = g.panel && baru.get(lama.get(g.panel)); return p && p !== g.panel ? { ...g, panel: p } : g; });
      const beda = d.length !== S.draws.length || d.some((g, i) => g !== S.draws[i]); if (beda) { S.draws = d; S.sel = null; S.drawing = null; } ubahInd(); if (beda) panggil('onDraws', 'edit');
    },
    toggleInd(k) { const x = S.inds.find(z => z.id === k); if (x) { x.on = !x.on; ubahInd(); } },
    clearInds() { const d = S.draws.filter(g => !g.panel), beda = d.length !== S.draws.length; S.inds = []; S.draws = d; if (beda) S.sel = null; ubahInd(); if (beda) panggil('onDraws', 'edit'); }, setAllVisible(v) { S.inds.forEach(x => { x.on = v; }); ubahInd(); }, inds: () => S.inds,
    setTool: k => aturAlat(k), setType(t) { S.type = JENIS.some(j => j[0] === t) ? t : 'candle'; ha = null; draw(); }, getType: () => S.type,
    setLog(v) { S.logY = v; S.yManual = false; S.rasioNilai = null; panggil('onSkala', true); draw(); }, isLog: () => S.logY, setPersen(v) { S.persen = v; draw(); }, setAuto(v = true) { S.yManual = !v; if (v) { S.rasio = false; S.rasioNilai = null; panggil('onRasio', false); } panggil('onSkala', v); draw(); },
    /** Mengunci perbandingan harga dan waktu di layar sekarang, atau melepasnya kembali ke skala otomatis. */
    setRasio(v) { S.rasio = v; S.rasioNilai = null; if (!v) { S.yManual = false; panggil('onSkala', true); } draw(); },
    /** Pengaturan tampilan dari `pengaturan.mjs`. Margin kanan yang baru langsung dipakai selama bar terakhir terlihat. */
    setTampil(t) { const lama = S.tampil.kanan, N = n(); S.tampil = rapikan(t); const { kanan } = S.tampil; if (N && kanan !== lama && S.i1 > N - 1) { S.i1 = N + (kanan ?? Math.max(3, Math.round((N - S.i0) * (sempit() ? 0.05 : 0.04)))); batasi(); } draw(); },
    /** Keadaan skala dan rentang di layar, untuk dikembalikan persis kalau pengaturannya dibatalkan. */
    ambilSkala: () => Object.fromEntries(['i0', 'i1', 'yMin', 'yMax', 'yManual', 'logY', 'persen', 'rasio', 'rasioNilai', 'kiri', 'kanan'].map(k => [k, S[k]])),
    pasangSkala(k) { Object.assign(S, k); panggil('onSkala', !S.yManual); panggil('onRasio', S.rasio); draw(); },
    geserBar(d) { cancelAnimationFrame(luncur); S.i0 += d; S.i1 += d; batasi(); draw(); }, lebarBar: () => S.i1 - S.i0,
    /** Grafik kecil berisi data, lapisan, dan rentang yang sama, tanpa mengabari pemakainya. `pakaiSub()` menentukan panel bawahnya ikut atau tidak. */
    cermin(kanvas2, pakaiSub = () => true) {
      const diamkan = Object.fromEntries(Object.entries(opsi).filter(([k]) => !/^on[A-Z]|^mintaTeks$/.test(k))), B = buatBagan(kanvas2, diamkan), segar = () => { Object.assign(B.state, { data: S.data, inds: S.inds.filter(x => pakaiSub() || DEF[x.type].pane !== 'sub' || menumpuk(x)).map(x => ({ ...x })), draws: S.draws, type: S.type, sembunyi: S.sembunyi, faktor: { ...S.faktor }, geserY: { ...S.geserY }, tinggi: { ...S.tinggi }, lipat: { ...S.lipat }, tampil: S.tampil, cache: S.cache, ...this.ambilSkala(), rasio: false }); const t = S.i1 - S.i0, r = Math.min(1, kanvas2.clientWidth / Math.max(1, W())); if (r < 1) B.state.i0 = S.i1 - t * r; B.draw(); };
      segar(); return { segar, destroy: () => B.destroy() };
    },
    setOpsi(o) { Object.assign(S, o); if (o.sembunyi) S.sel = null; draw(); },
    /** Mengubah gambar yang dipilih: warna, tebal, kunci, atau tulisannya. Warnanya juga jadi warna gambar berikutnya. */
    ubahPilihan(o) { const g = S.draws[S.sel]; if (o.color) S.color = o.color; if (o.w) S.w = o.w; if (!g) return; Object.assign(g, o); if (!g.lock) delete g.lock; ubahGambar('edit'); },
    deleteSelected: hapusPilihan, selesaiSambung,
    clearDraws() { S.draws = []; S.drawing = null; S.sel = null; ubahGambar('clear'); },
    setDraws(d) { const baru = Array.isArray(d) ? d : [], sama = JSON.stringify(baru) === JSON.stringify(S.draws); S.draws = baru; if (!sama) S.objDrag = null; if (!sama) { S.sel = null; mulaiRiwayat(); } else if (pos < 0) mulaiRiwayat(); draw(); },
    draws: () => S.draws, selected: () => S.sel, lepasPilihan() { S.sel = null; S.drawing = null; S.objDrag = null; draw(); },
    undo: () => langkah(-1), redo: () => langkah(1), mulaiRiwayat, aturSentuh: () => aturAlat(S.tool),
    perbesar: f => perbesar(f, S.kiri + lebarPlot() * 0.7),
    /** Lipat atau buka satu panel di bawah grafik. */
    lipat(k) { const p = S.panel.find(z => z.ind?.id === k); if (!p) return; if (S.lipat[p.kunci]) { delete S.lipat[p.kunci]; if ((S.tinggi[p.kunci] ?? 1) * (H() - ATAS - BAWAH) < 60) delete S.tinggi[p.kunci]; } else S.lipat[p.kunci] = true; draw(); kabariTinggi(); },
    /** Garis silang di satu bar, untuk tombol panah; null menghilangkannya. */
    silang(i) { S.cross = i == null || !S.data ? null : { x: xAt(i), y: yAt(S.data.close[i]) }; lukisSilang(); },
    /** Lapisan milik pemakainya sendiri (bukan daftar indikator Technical). */
    aturInds(daftar) { S.inds = daftar; S.cache = {}; },
    xyOf: t => ({ x: xAt(t.i), y: yAt(t.p) }),
    destroy() { S.dead = true; cancelAnimationFrame(bingkai); cancelAnimationFrame(luncur); clearTimeout(tahan); ukur.disconnect(); gantiTema.disconnect(); window.removeEventListener('keydown', papan); DENGAR.forEach(([k, f]) => kanvas.removeEventListener(k, f)); LUAR.forEach(([k, f]) => wadah?.removeEventListener(k, f)); wadah?.removeEventListener('click', redamKlik, true); kanvas.removeEventListener('wheel', roda); kanvas.removeEventListener('touchmove', jagaGulir); atas.remove(); },
  };
}
