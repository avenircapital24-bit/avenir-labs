// Mesin hitung Technical Labs (jalan di server lewat scripts/build_watchlist_v3.mjs, tidak ikut ke browser).
// Masukannya hanya data dari database: { days: ['YYYY-MM-DD'], e: { KODE: { n, o, h, l, c, v, val, f, fn, bo, ls, ts } } }
// v = lembar, val = rupiah, fn = beli dikurangi jual asing (lembar), bo = (bid - offer) / (bid + offer) x 100 atau tidak ada.
import { AMBANG_NILAI, CABUT_HARI, DI_LUAR_KONSENSUS, KONS_MIN, KONS_RNG, SECTIONS } from '../aturan.js';

const rata = a => a.reduce((x, y) => x + y, 0) / a.length;
const isi = x => !!x;
/** Sesi paling awal yang punya cukup riwayat untuk saringan. */
export const SESI_AWAL = 22;

/* Skor peluang: regresi logistik enam fitur berupa peringkat di dalam hari yang sama.
   Koefisiennya bagian dari aturan. Kosong bila salah satu fitur tidak ada (termasuk antrean bid dan offer). */
const SKOR_FITUR = ['boNow', 'rngHari', 'mVol20', 'freqr', 'mTutup', 'mMa20'];
const SKOR_KOEF = [0.327, -0.5334, -0.0458, -0.2283, -0.4152, 0.3];
const SKOR_B0 = 0.2619;
function skorPeluang(rows) {
  if (rows.length < 20 || rows.every(r => r.boNow == null)) { rows.forEach(r => { r._skor = null; }); return; }
  const rank = SKOR_FITUR.map(f => {
    const v = rows.map(r => r[f]).filter(x => x != null).sort((a, b) => a - b);
    return x => {
      if (x == null || !v.length) return null;
      let lo = 0, sama = 0;
      for (const y of v) { if (y < x) lo++; else if (y === x) sama++; }
      return (lo + 0.5 * sama) / v.length;
    };
  });
  rows.forEach(r => {
    let z = SKOR_B0, ada = 0;
    SKOR_FITUR.forEach((f, k) => { const p = rank[k](r[f]); if (p != null) { z += SKOR_KOEF[k] * p; ada++; } });
    r._skor = ada === SKOR_FITUR.length ? 1 / (1 + Math.exp(-z)) : null;
  });
}

/** @param simpan banyaknya sesi terakhir yang hasilnya disimpan di memori. Dibatasi untuk riwayat panjang yang dibaca urut sekali jalan. */
export function buatPasar(uni, { simpan = Infinity } = {}) {
  const W = uni.days, E = uni.e, N = W.length;
  const adaBidOffer = Object.values(E).some(e => e.bo && e.bo.some(x => x != null));
  const bisa = F => !F.perlu || (F.perlu === 'bidOffer' && adaBidOffer);

  /* EMA20 dan titik pivot dihitung sekali per saham, hasilnya sama untuk semua tanggal. */
  const PRA = new Map();
  function pra(t) {
    if (PRA.has(t)) return PRA.get(t);
    const { c, h, l } = E[t], n = c.length, ema20 = new Array(n).fill(null), k = 2 / 21;
    let e = null;
    for (let z = 0; z < n; z++) { if (c[z] != null) e = e == null ? c[z] : c[z] * k + e * (1 - k); ema20[z] = e; }
    const ph = [], pl = [];
    for (let j = 2; j < n - 2; j++) {
      if (!h[j] || !l[j]) continue;
      let H = true, L = true;
      for (let d = -2; d <= 2; d++) {
        if (!h[j + d] || !l[j + d]) { H = L = false; break; }
        if (h[j + d] > h[j]) H = false;
        if (l[j + d] < l[j]) L = false;
      }
      if (H) ph.push(j);
      if (L) pl.push(j);
    }
    const out = { ema20, ph, pl };
    PRA.set(t, out);
    return out;
  }
  /* Struktur puncak dan lembah: pivot dikonfirmasi dua bar di tiap sisi, hanya memakai data sampai hari i. */
  function struktur(t, i) {
    const { c, h, l } = E[t], { ph, pl } = pra(t);
    const dua = a => { let z = a.length - 1; while (z >= 0 && a[z] + 2 > i) z--; return z < 0 ? [] : z === 0 ? [a[0]] : [a[z - 1], a[z]]; };
    const H = dua(ph), L = dua(pl);
    let trend = 0;
    if (H.length === 2 && L.length === 2) {
      if (h[H[1]] > h[H[0]] && l[L[1]] > l[L[0]]) trend = 1;
      else if (h[H[1]] < h[H[0]] && l[L[1]] < l[L[0]]) trend = -1;
    }
    const LH = H.length ? h[H.at(-1)] : null, LL = L.length ? l[L.at(-1)] : null;
    return { trend, LH, LL, brkH3: LH != null && c[i] > LH * 1.03, brkL3: LL != null && c[i] < LL * 0.97 };
  }

  /** Ciri teknikal tiap saham likuid pada satu sesi. */
  function hitungBaris(i) {
    const out = [];
    for (const t of Object.keys(E)) {
      const d = E[t], { c, o, h, l, v, val, f: fq } = d;
      if (!c[i] || !v[i] || (val[i] || 0) < AMBANG_NILAI) continue;
      const rentang = h[i] > 0 && l[i] > 0; // tanpa rentang harian yang asli, ukuran yang memakainya kosong
      const w20 = c.slice(Math.max(0, i - 19), i + 1);
      if (w20.length < 11 || w20.some(x => !x)) continue;
      const vw = v.slice(Math.max(0, i - 20), i).filter(isi);
      if (!vw.length) continue;
      const sma = (a, b) => { if (a < 0) return null; const w = c.slice(a, b); return w.some(x => !x) ? null : rata(w); };
      const ma5 = (c[i] + c[i - 1] + c[i - 2] + c[i - 3] + c[i - 4]) / 5;
      const pm5 = (c[i - 1] + c[i - 2] + c[i - 3] + c[i - 4] + c[i - 5]) / 5;
      const ma10 = sma(i - 9, i + 1), pm10 = sma(i - 10, i), ma20v = sma(i - 19, i + 1), pm20 = sma(i - 20, i);
      const ma20 = ma20v ?? rata(w20), avgv = rata(vw);
      const fw20 = fq.slice(Math.max(0, i - 20), i).filter(isi), avgF = fw20.length ? rata(fw20) : 0;
      const freqr = (avgF && fq[i]) ? fq[i] / avgF : 0;
      const { ema20 } = pra(t), e0 = ema20[i], e1 = i > 0 ? ema20[i - 1] : null;
      const vw20i = v.slice(Math.max(0, i - 19), i + 1).filter(isi);
      const lpt = [];
      for (let z = Math.max(0, i - 29); z <= i; z++) if (fq[z] && v[z]) lpt.push(v[z] / fq[z]);
      const kembali = [];
      for (let z = Math.max(1, i - 19); z <= i; z++) if (c[z] && c[z - 1]) kembali.push(c[z] / c[z - 1] - 1);
      const mu = kembali.length ? rata(kembali) : 0;
      let fs5 = 0, vs5 = 0;
      for (let k = Math.max(0, i - 4); k <= i; k++) { fs5 += d.fn[k] || 0; vs5 += v[k] || 0; }
      const f3 = fq.slice(Math.max(0, i - 2), i + 1).filter(isi), f5b = fq.slice(Math.max(0, i - 7), Math.max(0, i - 2)).filter(isi);
      const va = v.slice(Math.max(0, i - 4), i + 1).filter(isi), vb = v.slice(Math.max(0, i - 9), Math.max(0, i - 4)).filter(isi);
      const lotHist = [];
      for (let k = Math.max(0, i - 20); k < i; k++) if (v[k] && fq[k]) lotHist.push(v[k] / fq[k]);
      const boNow = d.bo?.[i] ?? null;
      let bidof = null, boSlope = null;
      if (d.bo) {
        for (let k = i; k >= Math.max(0, i - 2); k--) if (d.bo[k] != null) { bidof = d.bo[k]; break; }
        const bow = d.bo.slice(Math.max(0, i - 9), i + 1).filter(x => x != null);
        if (bow.length >= 8) {
          const mx = (bow.length - 1) / 2, my = rata(bow);
          let num = 0, den = 0;
          bow.forEach((y, k) => { num += (k - mx) * (y - my); den += (k - mx) ** 2; });
          boSlope = den ? num / den : 0;
        }
      }
      const hi = Math.max(...w20), lo = Math.min(...w20), w10 = c.slice(i - 9, i + 1);
      const rets = [];
      for (let k = 1; k < w20.length; k++) rets.push(w20[k] / w20[k - 1] - 1);
      const m = rata(rets), sd = Math.sqrt(rets.reduce((a, b) => a + (b - m) ** 2, 0) / Math.max(1, rets.length - 1)) * 100;
      let puncak5 = 0;
      for (let k = Math.max(0, i - 5); k < i; k++) if (c[k] > puncak5) puncak5 = c[k];
      out.push({
        t, n: d.n, c: c[i], o: o[i], h: h[i], l: l[i], chg: (c[i] / c[i - 1] - 1) * 100,
        ma5p: (c[i] / ma5 - 1) * 100, ma20p: (c[i] / ma20 - 1) * 100,
        volr: v[i] / avgv, volr20: v[i] / avgv, val: val[i], hi, lo,
        dHi: (c[i] / hi - 1) * 100, dLo: (c[i] / lo - 1) * 100, atr: sd,
        r5: c[i - 5] ? (c[i] / c[i - 5] - 1) * 100 : 0, r3: c[i - 3] ? (c[i] / c[i - 3] - 1) * 100 : 0,
        rng10: (Math.max(...w10) / Math.min(...w10) - 1) * 100,
        gap: (o[i] && c[i - 1]) ? (o[i] / c[i - 1] - 1) * 100 : null, // tanpa harga pembukaan asli tidak ada gap
        clsPos: rentang && h[i] > l[i] ? (c[i] - l[i]) / (h[i] - l[i]) * 100 : null,
        ...struktur(t, i),
        ma10, ma20, ma5, ma5rise: ma5 > pm5, align: ma10 != null && ma5 > ma10 && ma10 > ma20,
        ext5: ma5 ? (puncak5 / ma5 - 1) * 100 : 0,
        freqr, xEMA20up: e0 != null && e1 != null && c[i - 1] != null && c[i] > e0 && c[i - 1] < e1,
        volr20i: v[i] / rata(vw20i), lotTrxR: (fq[i] && lpt.length) ? (v[i] / fq[i]) / rata(lpt) : 0, lotTrxN: lpt.length,
        boNow, rngHari: rentang ? (h[i] - l[i]) / c[i] : null,
        mVol20: kembali.length >= 12 ? Math.sqrt(kembali.reduce((a, b) => a + (b - mu) ** 2, 0) / kembali.length) : null,
        mTutup: rentang && h[i] > l[i] ? (c[i] - l[i]) / (h[i] - l[i]) : null, mMa20: w20.length >= 12 ? c[i] / rata(w20) - 1 : null,
        lotR: (fq[i] && lotHist.length >= 10) ? (v[i] / fq[i]) / rata(lotHist) : null,
        bidof, boSlope, fnet5: vs5 ? 100 * fs5 / vs5 : null,
        freqTr: (f3.length >= 3 && f5b.length >= 4) ? rata(f3) / rata(f5b) - 1 : null,
        volTr10: (va.length >= 4 && vb.length >= 4) ? (rata(va) / rata(vb) - 1) * 100 : null,
        turn: d.ts ? 100 * v[i] / d.ts : null, mcapT: d.ls ? d.ls * c[i] / 1e12 : null,
        xMA10up: pm10 != null && ma10 != null && c[i] > ma10 && c[i - 1] <= pm10,
        xMA20up: pm20 != null && c[i] > ma20 && c[i - 1] <= pm20,
        ma10rise: pm10 != null && ma10 != null && ma10 > pm10, ma20rise: pm20 != null && ma20 > pm20,
        rngPct: rentang ? (h[i] / l[i] - 1) * 100 : null,
      });
    }
    skorPeluang(out);
    return out;
  }
  const BARIS = new Map();
  const dayRows = i => { if (!BARIS.has(i)) { BARIS.set(i, i < 0 || i >= N ? [] : hitungBaris(i)); BARIS.delete(i - simpan); } return BARIS.get(i); };

  /** Semua screener pada satu sesi: 10 saham bernilai transaksi terbesar per screener, plus skor bersih tiap saham. */
  const UNIV = new Map();
  function universe(i) {
    if (UNIV.has(i)) return UNIV.get(i);
    const rows = dayRows(i), hits = {}, byCode = new Map(rows.map(r => [r.t, { row: r, positive: [], warnings: [], hold: CABUT_HARI, net: 0 }]));
    for (const S of SECTIONS) for (const F of S.items) {
      if (!bisa(F)) { hits[F.n] = null; continue; }
      const kena = rows.filter(r => F.f(r)).sort((a, b) => b.val - a.val).slice(0, 10);
      hits[F.n] = kena.map(r => r.t);
      for (const r of kena) {
        const p = byCode.get(r.t);
        if (S.badge !== 'hindari') p.hold = Math.max(p.hold, F.hold || CABUT_HARI);
        if (DI_LUAR_KONSENSUS.has(S.id)) continue;
        if (S.badge === 'hindari') { p.warnings.push(F.n); p.net--; } else { p.positive.push(F.n); p.net++; }
      }
    }
    const out = { rows, hits, byCode };
    UNIV.set(i, out); UNIV.delete(i - simpan);
    return out;
  }
  const net = (i, t) => universe(i).byCode.get(t)?.net || 0;

  /** Sejak sesi mana saham berada di konsensus (mundur maksimal 8 sesi). */
  function mulai(t, i, skor) {
    const ambang = skor >= KONS_MIN ? KONS_MIN : KONS_MIN - 1;
    let s = i;
    for (let back = 1; back <= 8; back++) { const k = i - back; if (k < SESI_AWAL || net(k, t) < ambang) break; s = k; }
    return s;
  }
  /* Konsensus terbit setelah penutupan, jadi harga masuk = pembukaan sesi berikutnya, atau penutupannya bila harga pembukaan tidak ada. */
  function masuk(t, s, i) {
    const j = s + 1, e = E[t];
    if (j > i) return { tanggal: null, harga: null, ret: null };
    const p = e.o[j] || e.c[j] || null;
    return { tanggal: W[j], harga: p, tutup: !e.o[j], ret: p && e.c[i] ? (e.c[i] / p - 1) * 100 : null };
  }

  const konsRentang = r => r.rngPct != null && r.rngPct < KONS_RNG;

  /** Kartu konsensus tab Trading: aktif, dikeluarkan, dan alasan keluarnya. */
  function kartu(i) {
    const aktif = [], cabut = [];
    if (i < SESI_AWAL) return { aktif, cabut };
    for (const [t, p] of universe(i).byCode) {
      if (p.net < KONS_MIN - 1 || !konsRentang(p.row)) continue;
      const s = mulai(t, i, p.net), m = masuk(t, s, i), umur = i - s;
      const k = { t, net: p.net, sinyal: W[s], masuk: m.tanggal, diTutup: m.tutup || undefined, ret: m.ret, umur, hold: p.hold, positif: p.positive, peringatan: p.warnings.length };
      const lawan = m.ret != null && p.row.atr ? m.ret <= -1.5 * p.row.atr : false;
      const habis = umur >= p.hold && m.ret != null && m.ret <= 0;
      if (lawan || habis) { k.sebab = lawan ? 'menembus batas risiko' : `belum bergerak setelah ${p.hold} hari bursa`; cabut.push(k); } else aktif.push(k);
    }
    const urut = (a, b) => b.net - a.net || universe(i).byCode.get(b.t).row.val - universe(i).byCode.get(a.t).row.val;
    return { aktif: aktif.sort(urut), cabut: cabut.sort(urut) };
  }

  /** Konsensus aktif untuk Avenir Picks dan Tesis. */
  function consensus(i, minScore = 3) {
    if (i < 25 || i >= N) return [];
    const by = universe(i).byCode;
    return kartu(i).aktif.filter(k => k.net >= minScore).map(k => {
      const p = by.get(k.t), r = p.row;
      return { symbol: k.t, name: r.n, price: r.c, change: r.chg, value: r.val, net: k.net, positive: p.positive, warnings: p.warnings, entryDate: k.sinyal, age: k.umur, hold: k.hold, row: r };
    }).sort((a, b) => b.positive.length - a.positive.length || b.net - a.net || b.value - a.value || a.symbol.localeCompare(b.symbol));
  }

  /** Screener berhorizon panjang: sinyal yang masih di dalam masa berlakunya, kemunculan terbaru tiap saham. */
  function sinyalPanjang(F, i) {
    const lihat = new Map();
    for (let k = Math.max(SESI_AWAL, i - F.hold); k <= i; k++) for (const r of dayRows(k)) {
      if (!F.f(r)) continue;
      const px = E[r.t].c[i];
      lihat.set(r.t, { ...r, sigDate: W[k], age: i - k, sigPx: r.c, nowPx: px, since: px && r.c ? (px / r.c - 1) * 100 : null });
    }
    return [...lihat.values()].sort((a, b) => a.age - b.age || b.val - a.val).slice(0, 12);
  }

  /** Hasil yang sudah diketahui sesudah sesi i: sesi berikutnya dan sampai penutupan terakhir. */
  function hasil(t, i) {
    const c = E[t].c, c0 = c[i];
    if (i >= N - 1 || !c0) return null;
    return [c[i + 1] ? (c[i + 1] / c0 - 1) * 100 : null, c[N - 1] ? (c[N - 1] / c0 - 1) * 100 : null];
  }

  /** Dekat dukungan (SMA20 atau terendah periode) disertai volume lebih dari 1,5 kali rata-rata 20 hari. */
  function dukungan(i = N - 1, dekat = 0.015, kali = 1.5) {
    const out = [];
    let calon = 0;
    for (const t of Object.keys(E)) {
      const e = E[t], c = e.c, v = e.v;
      if (!c[i]) continue;
      const w = c.slice(i - 19, i + 1), wv = v.slice(i - 19, i + 1);
      if (w.length < 20 || w.some(x => !x) || wv.some(x => x == null)) continue;
      const vAvg = rata(wv), ma = rata(w), lows = e.l.slice(0, i + 1).filter(isi);
      if (!vAvg || !lows.length) continue;
      const lo = lows.reduce((a, b) => Math.min(a, b)), px = c[i], di = x => px <= x * (1 + dekat) && px >= x * (1 - dekat);
      if (!di(ma) && !di(lo)) continue;
      calon++;
      if (!((v[i] || 0) > vAvg * kali)) continue;
      const jenis = di(lo) ? 'lo' : 'ma', acuan = jenis === 'lo' ? lo : ma;
      out.push({ t, n: e.n, px, acuan, jenis, jarak: (px / acuan - 1) * 100, rasio: v[i] / vAvg, nilai: e.val[i] || 0 });
    }
    return { calon, penuh: out.length, daftar: out.sort((a, b) => b.nilai - a.nilai).slice(0, 40) };
  }

  /* Rekam jejak dihitung dari harga: sinyal penutupan hari i, dibeli di pembukaan i+1.
     Screener dinilai dari semua saham yang lolos (bukan hanya 10 teratas), konsensus dari skor bersih. */
  const maju = (t, i, h) => { const e = E[t], p = e.o[i + 1] || e.c[i + 1], x = e.c[i + h]; return p && x ? 100 * (x / p - 1) : null; };
  function rekamJejak() {
    const dasar = { n: 0, w: 0 }, scr = {}, kel = {}, tiga = { n: 0, w: 0 };
    let dari = null, sampai = null, hari = 0, tanpaKuat = 0;
    const catat = (o, r) => { if (r == null) return; o.n++; if (r > 0) o.w++; if (r > 2) o.up2 = (o.up2 || 0) + 1; };
    for (let i = SESI_AWAL; i < N; i++) {
      const u = universe(i);
      if (!u.rows.length) continue;
      if (i + 3 < N) {
        dari ??= W[i]; sampai = W[i]; hari++;
        if (!kartu(i).aktif.some(k => k.net >= KONS_MIN)) tanpaKuat++;
        for (const p of u.byCode.values()) {
          const r = maju(p.row.t, i, 3);
          catat(tiga, r);
          if (p.net >= KONS_MIN - 1 && konsRentang(p.row)) catat(kel[p.net >= KONS_MIN ? 'kuat' : 'cukup'] ??= { n: 0, w: 0 }, r);
        }
      }
      if (i + 5 < N) {
        const r5 = new Map(u.rows.map(r => [r.t, maju(r.t, i, 5)]));
        for (const x of r5.values()) catat(dasar, x);
        for (const S of SECTIONS) for (const F of S.items) if (bisa(F)) for (const r of u.rows) if (F.f(r)) catat(scr[F.n] ??= { n: 0, w: 0 }, r5.get(r.t));
      }
    }
    return { dari, sampai, hari, tanpaKuat, dasar5: dasar, dasar3: tiga, screener: scr, konsensus: kel };
  }

  /* Indikator ringkas untuk kolom Teknikal di Avenir Picks. */
  const TEK = new Map();
  function tek(t) {
    if (TEK.has(t)) return TEK.get(t);
    const c = E[t].c, n = c.length;
    const ema = (a, p) => { const k = 2 / (p + 1); let e = null; return a.map(v => { if (v != null) e = e == null ? v : v * k + e * (1 - k); return e; }); };
    const a = ema(c, 12), b = ema(c, 26), macd = a.map((x, i) => x != null && b[i] != null ? x - b[i] : null), sig = ema(macd, 9), rsi = new Array(n).fill(null);
    let g = 0, l = 0, k = 0, prev = null;
    for (let i = 0; i < n; i++) {
      if (!(c[i] > 0)) { rsi[i] = i ? rsi[i - 1] : null; continue; }
      if (prev != null) { const d = c[i] - prev; k++; if (k <= 14) { g += Math.max(d, 0) / 14; l += Math.max(-d, 0) / 14; } else { g = (g * 13 + Math.max(d, 0)) / 14; l = (l * 13 + Math.max(-d, 0)) / 14; } }
      prev = c[i];
      if (k >= 14) rsi[i] = l === 0 ? 100 : 100 - 100 / (1 + g / l);
    }
    const out = { macd, sig, rsi };
    TEK.set(t, out);
    return out;
  }
  function teknikal(t, i) {
    if (!E[t] || i < 20) return null;
    const c = E[t].c, m5 = c.slice(i - 4, i + 1), m20 = c.slice(i - 19, i + 1), x = tek(t);
    if (m20.some(y => !y) || x.macd[i] == null || x.sig[i] == null) return null;
    const a = rata(m5), b = rata(m20), rsi = x.rsi[i];
    return (c[i] > a ? 1 : 0) + (a > b ? 1 : 0) + (x.macd[i] > x.sig[i] ? 1 : 0) + (rsi != null && rsi >= 50 && rsi <= 75 ? 1 : 0);
  }

  return { days: W, e: E, N, adaBidOffer, bisa, dayRows, universe, net, kartu, consensus, sinyalPanjang, hasil, dukungan, rekamJejak, teknikal };
}
