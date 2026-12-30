// Skor AI: regresi logistik ber-regularisasi yang dilatih ulang dari harga di database setiap kali Technical Labs disusun.
// Sasaran: return 5 sesi ke depan mengungguli median semua saham likuid pada hari yang sama.
import { AMBANG_NILAI } from '../aturan.js';

const HORIZON = 5, AWAL = 42;
/* kunci, nama fitur, keterangan saat nilainya di atas dan di bawah rata-rata */
const FITUR = [
  ['ret1', 'Return 1 sesi', 'Naik hari ini', 'Turun hari ini'], ['ret5', 'Return 5 sesi', 'Naik 5 sesi', 'Turun 5 sesi'], ['ret20', 'Return 20 sesi', 'Naik 20 sesi', 'Turun 20 sesi'],
  ['ma20', 'Harga vs MA20', 'Di atas MA20', 'Di bawah MA20'], ['ma40', 'Harga vs MA40', 'Di atas MA40', 'Di bawah MA40'],
  ['rsi', 'RSI 14', 'RSI tinggi', 'RSI rendah'], ['rsi2', 'RSI ekstrem', 'RSI ekstrem', 'RSI netral'], ['vol20', 'Volatilitas 20 sesi', 'Volatilitas tinggi', 'Volatilitas rendah'],
  ['vr', 'Lonjakan volume', 'Volume melonjak', 'Volume sepi'], ['fr', 'Lonjakan frekuensi', 'Frekuensi melonjak', 'Frekuensi sepi'], ['lr', 'Ukuran lot per transaksi', 'Lot per transaksi membesar', 'Lot per transaksi mengecil'],
  ['bo', 'Antrean bid vs offer', 'Antrean beli tebal', 'Antrean jual tebal'], ['fpct', 'Neto asing / volume 5 sesi', 'Asing net beli', 'Asing net jual'],
  ['hi40', 'Jarak dari tertinggi 40 sesi', 'Dekat tertinggi 40 sesi', 'Jauh dari tertinggi 40 sesi'], ['clv', 'Posisi tutup dalam rentang hari', 'Tutup dekat high harian', 'Tutup dekat low harian'],
  ['gap', 'Gap pembukaan', 'Gap naik saat buka', 'Gap turun saat buka'], ['lval', 'Nilai transaksi (log)', 'Nilai transaksi besar', 'Nilai transaksi kecil'],
  ['turn', 'Turnover', 'Turnover tinggi', 'Turnover rendah'], ['obv', 'Arah OBV 20 sesi', 'OBV naik', 'OBV turun'], ['rng', 'Rentang harian', 'Rentang harian lebar', 'Rentang harian sempit'],
  ['mkt5', 'Kondisi pasar 5 sesi', '', ''],
];
const mean = a => a.reduce((x, y) => x + y, 0) / a.length;
const sig = t => 1 / (1 + Math.exp(-t));
const tengah = a => { const v = a.slice().sort((x, y) => x - y); return v[v.length >> 1]; };

function rsiSeri(c) {
  const out = new Array(c.length).fill(null);
  let g = 0, l = 0, n = 0, prev = null, siap = false;
  for (let i = 0; i < c.length; i++) {
    const x = c[i];
    if (!x) continue;
    if (prev != null) {
      const d = x - prev;
      if (!siap) { g += Math.max(d, 0); l += Math.max(-d, 0); if (++n === 14) { g /= 14; l /= 14; siap = true; } } else { g = (g * 13 + Math.max(d, 0)) / 14; l = (l * 13 + Math.max(-d, 0)) / 14; }
      if (siap) out[i] = l === 0 ? (g === 0 ? 50 : 100) : 100 - 100 / (1 + g / l);
    }
    prev = x;
  }
  return out;
}

function fitur(e, rsi, i) {
  const { c, o, h, l, v, f } = e;
  if (!c[i] || !c[i - 1] || !v[i] || (e.val[i] || 0) < AMBANG_NILAI || !h[i] || !l[i]) return null;
  for (let k = i - 40; k <= i; k++) if (!c[k]) return null;
  const vp = v.slice(i - 20, i).filter(x => x), fp = f.slice(i - 20, i).filter(x => x);
  if (vp.length < 10 || fp.length < 10) return null;
  const w40 = c.slice(i - 39, i + 1), lpt = v[i] / f[i], agg = vp.reduce((a, b) => a + b, 0) / fp.reduce((a, b) => a + b, 0), rr = [];
  for (let k = i - 19; k <= i; k++) rr.push(c[k] / c[k - 1] - 1);
  const m = mean(rr), sd = Math.sqrt(rr.reduce((a, b) => a + (b - m) ** 2, 0) / 19);
  let fn5 = 0, v5 = 0, obv = 0, vs = 0;
  for (let k = i - 4; k <= i; k++) { fn5 += e.fn[k] || 0; v5 += v[k] || 0; }
  for (let k = i - 19; k <= i; k++) { const d = c[k] - c[k - 1]; obv += d > 0 ? v[k] : d < 0 ? -v[k] : 0; vs += v[k] || 0; }
  const r = rsi[i] ?? 50;
  return {
    ret1: c[i] / c[i - 1] - 1, ret5: c[i] / c[i - 5] - 1, ret20: c[i] / c[i - 20] - 1, ma20: c[i] / mean(c.slice(i - 19, i + 1)) - 1, ma40: c[i] / mean(w40) - 1,
    rsi: (r - 50) / 50, rsi2: ((r - 50) / 50) ** 2, vol20: sd, vr: Math.log(v[i] / mean(vp)), fr: Math.log((f[i] || 1) / mean(fp)), lr: f[i] ? Math.log(lpt / agg) : 0,
    bo: (e.bo?.[i] ?? 0) / 100, fpct: v5 ? fn5 / v5 : 0, hi40: c[i] / Math.max(...w40) - 1, clv: h[i] > l[i] ? ((c[i] - l[i]) - (h[i] - c[i])) / (h[i] - l[i]) : 0,
    gap: o[i] > 0 ? o[i] / c[i - 1] - 1 : null, lval: Math.log(e.val[i] || 1), turn: e.ts ? Math.log(1e-6 + v[i] / e.ts) : 0, obv: vs ? obv / vs : 0, rng: h[i] / l[i] - 1, mkt5: 0,
  };
}

function penskala(X, idx, K) {
  const lo = [], hi = [], mu = [], sd = [];
  for (let k = 0; k < K; k++) {
    const v = Float64Array.from(idx.filter(j => X[j][k] != null), j => X[j][k]).sort();
    lo[k] = v[Math.floor(v.length * 0.01)]; hi[k] = v[Math.floor(v.length * 0.99)];
    const w = v.map(x => Math.min(hi[k], Math.max(lo[k], x)));
    mu[k] = mean(w); sd[k] = Math.sqrt(mean(w.map(x => (x - mu[k]) ** 2))) || 1;
  }
  return { lo, hi, mu, sd };
}
/* Fitur yang datanya tidak ada (gap tanpa harga pembukaan) bernilai netral, jadi tidak menaikkan atau menurunkan skor. */
const baku = (s, x) => x.map((v, k) => v == null ? 0 : (Math.min(s.hi[k], Math.max(s.lo[k], v)) - s.mu[k]) / s.sd[k]);

function latih(X, Y, idx, sc, K, lambda = 0.02, putaran = 260) {
  const Z = idx.map(j => Float64Array.from(baku(sc, X[j]))), y = idx.map(j => Y[j]), n = Z.length, w = new Float64Array(K);
  const mw = new Float64Array(K + 1), vw = new Float64Array(K + 1), g = new Float64Array(K + 1);
  let b = Math.log(mean(y) / (1 - mean(y)));
  for (let it = 1; it <= putaran; it++) {
    g.fill(0);
    for (let r = 0; r < n; r++) {
      const zr = Z[r];
      let t = b;
      for (let k = 0; k < K; k++) t += w[k] * zr[k];
      const d = sig(t) - y[r];
      for (let k = 0; k < K; k++) g[k] += d * zr[k];
      g[K] += d;
    }
    for (let k = 0; k <= K; k++) {
      const gk = g[k] / n + (k < K ? lambda * w[k] : 0);
      mw[k] = 0.9 * mw[k] + 0.1 * gk; vw[k] = 0.999 * vw[k] + 0.001 * gk * gk;
      const st = 0.05 * (mw[k] / (1 - 0.9 ** it)) / (Math.sqrt(vw[k] / (1 - 0.999 ** it)) + 1e-8);
      if (k < K) w[k] -= st; else b -= st;
    }
  }
  return { w: [...w], b };
}
function auc(p, y) {
  const a = p.map((v, i) => [v, y[i]]).sort((x, z) => x[0] - z[0]);
  let pos = 0, neg = 0, rank = 0;
  a.forEach(([, l], i) => { if (l) { pos++; rank += i + 1; } else neg++; });
  return pos && neg ? (rank - pos * (pos + 1) / 2) / (pos * neg) : null;
}

export function susunModel(uni) {
  const { days, e: E } = uni, N = days.length, adaBo = Object.values(E).some(e => e.bo);
  const F = FITUR.filter(f => f[0] !== 'bo' || adaBo), K = F.length, X = [], Y = [], R = [], T = [], S = [], hari = Array.from({ length: N }, () => []);
  for (const [s, e] of Object.entries(E)) {
    const rsi = rsiSeri(e.c);
    for (let i = AWAL; i < N; i++) {
      const x = fitur(e, rsi, i);
      if (!x) continue;
      const beli = i + 1 < N ? e.o[i + 1] || e.c[i + 1] : null; // fitur penutupan hari i, beli di pembukaan i + 1
      hari[i].push(X.length); X.push(F.map(f => x[f[0]])); T.push(i); S.push(s); Y.push(null);
      R.push(i + HORIZON < N && e.c[i + HORIZON] && beli ? e.c[i + HORIZON] / beli - 1 : null);
    }
  }
  for (const ids of hari) {
    if (!ids.length) continue;
    const ada = ids.filter(j => R[j] != null);
    if (ada.length) { const md = tengah(ada.map(j => R[j])); for (const j of ada) Y[j] = R[j] > md ? 1 : 0; }
    const pasar = tengah(ids.map(j => X[j][1]));
    for (const j of ids) X[j][K - 1] = pasar;
  }
  const label = X.map((_, j) => j).filter(j => Y[j] != null);
  if (label.length < 2000 || !hari[N - 1].length) return null;
  const akhir = label.reduce((a, j) => Math.max(a, T[j]), 0), awal = label.reduce((a, j) => Math.min(a, T[j]), N), batas = akhir - 24;
  const prob = (m, sc, j) => { const z = baku(sc, X[j]), bagian = z.map((v, k) => v * m.w[k]); return { z, bagian, p: sig(m.b + bagian.reduce((a, b) => a + b, 0)) }; };

  // uji di luar data latih: sekitar 25 sesi terakhir yang hasilnya sudah diketahui
  const tr = label.filter(j => T[j] <= batas - HORIZON), te = label.filter(j => T[j] > batas), s1 = penskala(X, tr, K), m1 = latih(X, Y, tr, s1, K);
  const pt = te.map(j => prob(m1, s1, j).p), yt = te.map(j => Y[j]), per = new Map();
  te.forEach((j, q) => { if (!per.has(T[j])) per.set(T[j], []); per.get(T[j]).push([pt[q], Y[j], R[j]]); });
  const atas = [...per.values()].flatMap(a => a.sort((x, y) => y[0] - x[0]).slice(0, 20)), urut = pt.map((p, q) => [p, yt[q]]).sort((a, b) => a[0] - b[0]);
  const uji = {
    auc: auc(pt, yt), dasar: mean(yt), atas20: mean(atas.map(x => x[1])), n: te.length, sesi: per.size, dari: days[batas + 1], sampai: days[akhir],
    medianAtas: tengah(atas.map(x => x[2])), medianSemua: tengah(te.map(j => R[j])),
    kelompok: [0, 1, 2, 3, 4].map(d => mean(urut.slice(Math.floor(d * urut.length / 5), Math.floor((d + 1) * urut.length / 5)).map(x => x[1]))),
  };

  // model akhir memakai semua data berlabel, lalu menilai sesi terakhir
  const sc = penskala(X, label, K), m = latih(X, Y, label, sc, K), nilai = hari[N - 1].map(j => ({ s: S[j], ...prob(m, sc, j) }));
  const ps = nilai.map(x => x.p).sort((a, b) => a - b), kolomAnomali = ['vr', 'fr', 'lr', 'bo', 'fpct', 'gap', 'rng'].map(k => F.findIndex(f => f[0] === k)).filter(k => k >= 0);
  const kolomMirip = F.map((f, k) => [f[0], k]).filter(([f]) => !['mkt5', 'rsi2', 'lval'].includes(f)).map(x => x[1]), skor = {};
  for (const x of nilai) {
    const alasan = F.map((f, k) => ({ t: f[x.z[k] >= 0 ? 2 : 3], c: x.bagian[k] })).filter(a => a.t);
    skor[x.s] = {
      prob: 100 * x.p, rank: Math.round(100 * ps.findIndex(p => p >= x.p) / ps.length), anomali: Math.sqrt(mean(kolomAnomali.map(k => x.z[k] ** 2))),
      naik: alasan.filter(a => a.c > 0).sort((a, b) => b.c - a.c).slice(0, 4).map(a => a.t), turun: alasan.filter(a => a.c < 0).sort((a, b) => a.c - b.c).slice(0, 4).map(a => a.t),
      mirip: nilai.filter(y => y !== x).map(y => { let d = 0; for (const k of kolomMirip) d += (y.z[k] - x.z[k]) ** 2; return [y.s, Math.sqrt(d / kolomMirip.length)]; }).sort((a, b) => a[1] - b[1]).slice(0, 20).map(([s, d]) => [s, Math.round(100 * Math.exp(-d))]),
    };
  }
  return { uji, bobot: F.map((f, k) => ({ label: f[1], w: m.w[k] })).sort((a, b) => Math.abs(b.w) - Math.abs(a.w)), sampel: label.length, dari: days[awal], sampai: days[akhir], skor };
}
