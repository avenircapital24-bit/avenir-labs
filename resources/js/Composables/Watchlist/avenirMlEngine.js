/**
 * avenirMlEngine.js
 * Mesin Machine Learning (Regresi Logistik 21 Fitur, Regularisasi L2 λ=0.02, Adam 260 iterasi)
 * Dilatih ulang di browser setiap kali halaman dibuka pada riwayat harian `_UNI`.
 * Disinkronkan 1:1 dengan PRD-Avenir-AI-Avenir-Picks.
 */

export const ML_FEATS = [
  ['ret1', 'Return 1 sesi'],
  ['ret5', 'Return 5 sesi'],
  ['ret20', 'Return 20 sesi'],
  ['ma20', 'Harga vs MA20'],
  ['ma40', 'Harga vs MA40'],
  ['rsi', 'RSI 14'],
  ['rsi2', 'RSI ekstrem'],
  ['vol20', 'Volatilitas 20 sesi'],
  ['vr', 'Lonjakan volume'],
  ['fr', 'Lonjakan frekuensi'],
  ['lr', 'Ukuran lot per transaksi'],
  ['bo', 'Antrean bid vs offer'],
  ['fpct', 'Neto asing / volume 5 sesi'],
  ['hi40', 'Jarak dari tertinggi 40 sesi'],
  ['clv', 'Posisi tutup dalam rentang hari'],
  ['gap', 'Gap pembukaan'],
  ['lval', 'Nilai transaksi (log)'],
  ['turn', 'Turnover'],
  ['obv', 'Arah OBV 20 sesi'],
  ['rng', 'Rentang harian'],
  ['mkt5', 'Kondisi pasar 5 sesi'],
];

const DESC = {
  ret1: ['Naik hari ini', 'Turun hari ini'],
  ret5: ['Naik 5 sesi', 'Turun 5 sesi'],
  ret20: ['Naik 20 sesi', 'Turun 20 sesi'],
  ma20: ['Di atas MA20', 'Di bawah MA20'],
  ma40: ['Di atas MA40', 'Di bawah MA40'],
  rsi: ['RSI tinggi', 'RSI rendah'],
  rsi2: ['RSI ekstrem', 'RSI netral'],
  vol20: ['Volatilitas tinggi', 'Volatilitas rendah'],
  vr: ['Volume melonjak', 'Volume sepi'],
  fr: ['Frekuensi melonjak', 'Frekuensi sepi'],
  lr: ['Lot per transaksi membesar', 'Lot per transaksi mengecil'],
  bo: ['Antrean beli tebal', 'Antrean jual tebal'],
  fpct: ['Asing net beli', 'Asing net jual'],
  hi40: ['Dekat tertinggi 40 sesi', 'Jauh dari tertinggi 40 sesi'],
  clv: ['Tutup dekat high harian', 'Tutup dekat low harian'],
  gap: ['Gap naik saat buka', 'Gap turun saat buka'],
  lval: ['Nilai transaksi besar', 'Nilai transaksi kecil'],
  turn: ['Turnover tinggi', 'Turnover rendah'],
  obv: ['OBV naik', 'OBV turun'],
  rng: ['Rentang harian lebar', 'Rentang harian sempit'],
};

const HORIZON = 5;
const TARGET = 0.02;
const MIN_VAL = 1e9;
const START = 42;
const K = ML_FEATS.length;

function rsiSeries(c) {
  const out = new Array(c.length).fill(null);
  let g = 0;
  let l = 0;
  let n = 0;
  let prev = null;
  let init = false;
  for (let i = 0; i < c.length; i++) {
    const x = c[i];
    if (!x) continue;
    if (prev != null) {
      const d = x - prev;
      if (!init) {
        g += Math.max(d, 0);
        l += Math.max(-d, 0);
        n++;
        if (n === 14) {
          g /= 14;
          l /= 14;
          init = true;
        }
      } else {
        g = (g * 13 + Math.max(d, 0)) / 14;
        l = (l * 13 + Math.max(-d, 0)) / 14;
      }
      if (init) out[i] = l === 0 ? (g === 0 ? 50 : 100) : 100 - 100 / (1 + g / l);
    }
    prev = x;
  }
  return out;
}

const mean = (a) => a.reduce((x, y) => x + y, 0) / a.length;

function rowAt(e, rsi, i) {
  const { c, o, h, l, v, f } = e;
  if (!c[i] || !c[i - 1] || !v[i] || (e.val[i] || 0) * 1e6 < MIN_VAL || !h[i] || !l[i]) return null;
  for (let k = i - 40; k <= i; k++) if (!c[k]) return null;
  const w20 = c.slice(i - 19, i + 1);
  const w40 = c.slice(i - 39, i + 1);
  const ma20 = mean(w20);
  const ma40 = mean(w40);
  const vp = v.slice(i - 20, i).filter((x) => x);
  const fp = f.slice(i - 20, i).filter((x) => x);
  if (vp.length < 10 || fp.length < 10) return null;
  const av = mean(vp);
  const af = mean(fp);
  const lpt = v[i] / f[i];
  const agg = vp.reduce((a, b) => a + b, 0) / fp.reduce((a, b) => a + b, 0);
  const rr = [];
  for (let k = i - 19; k <= i; k++) rr.push(c[k] / c[k - 1] - 1);
  const m = mean(rr);
  const sd = Math.sqrt(rr.reduce((a, b) => a + (b - m) ** 2, 0) / 19);
  let fn5 = 0;
  let v5 = 0;
  for (let k = i - 4; k <= i; k++) {
    fn5 += e.fn[k] || 0;
    v5 += (v[k] || 0) * 1000;
  }
  let obv = 0;
  let vs = 0;
  for (let k = i - 19; k <= i; k++) {
    const d = c[k] - c[k - 1];
    obv += d > 0 ? v[k] : d < 0 ? -v[k] : 0;
    vs += v[k] || 0;
  }
  const r = rsi[i] ?? 50;
  return [
    c[i] / c[i - 1] - 1,
    c[i] / c[i - 5] - 1,
    c[i] / c[i - 20] - 1,
    c[i] / ma20 - 1,
    c[i] / ma40 - 1,
    (r - 50) / 50,
    ((r - 50) / 50) ** 2,
    sd,
    Math.log(v[i] / av),
    Math.log((f[i] || 1) / af),
    Math.log(lpt / agg),
    (e.bo && e.bo[i] != null ? e.bo[i] : 0) / 100,
    v5 ? fn5 / v5 : 0,
    c[i] / Math.max(...w40) - 1,
    h[i] > l[i] ? (c[i] - l[i] - (h[i] - c[i])) / (h[i] - l[i]) : 0,
    o[i] && o[i] > 0 ? o[i] / c[i - 1] - 1 : 0,
    Math.log((e.val[i] || 1) * 1e6),
    e.ts ? Math.log(1e-6 + (v[i] * 1000) / e.ts) : 0,
    vs ? obv / vs : 0,
    h[i] / l[i] - 1,
    0,
  ];
}

function fitScaler(X, idx) {
  const lo = [];
  const hi = [];
  const mu = [];
  const sd = [];
  for (let k = 0; k < K; k++) {
    const v = idx.map((j) => X[j][k]).sort((a, b) => a - b);
    lo[k] = v[Math.floor(v.length * 0.01)];
    hi[k] = v[Math.floor(v.length * 0.99)];
    const w = v.map((x) => Math.min(hi[k], Math.max(lo[k], x)));
    mu[k] = mean(w);
    sd[k] = Math.sqrt(mean(w.map((x) => (x - mu[k]) ** 2))) || 1;
  }
  return { lo, hi, mu, sd };
}

const z = (sc, x) => x.map((v, k) => (Math.min(sc.hi[k], Math.max(sc.lo[k], v)) - sc.mu[k]) / sc.sd[k]);
const sig = (t) => 1 / (1 + Math.exp(-t));

function train(X, Y, idx, sc, lambda = 0.02, iters = 260) {
  const Z = idx.map((j) => z(sc, X[j]));
  const y = idx.map((j) => Y[j]);
  const n = Z.length;
  const w = new Array(K).fill(0);
  let b = Math.log(mean(y) / (1 - mean(y)));
  const mw = new Array(K + 1).fill(0);
  const vw = new Array(K + 1).fill(0);
  const lr = 0.05;
  const b1 = 0.9;
  const b2 = 0.999;

  for (let it = 1; it <= iters; it++) {
    const g = new Array(K + 1).fill(0);
    for (let r = 0; r < n; r++) {
      let t = b;
      const zr = Z[r];
      for (let k = 0; k < K; k++) t += w[k] * zr[k];
      const d = sig(t) - y[r];
      for (let k = 0; k < K; k++) g[k] += d * zr[k];
      g[K] += d;
    }
    for (let k = 0; k <= K; k++) {
      const gk = g[k] / n + (k < K ? lambda * w[k] : 0);
      mw[k] = b1 * mw[k] + (1 - b1) * gk;
      vw[k] = b2 * vw[k] + (1 - b2) * gk * gk;
      const st = (lr * (mw[k] / (1 - b1 ** it))) / (Math.sqrt(vw[k] / (1 - b2 ** it)) + 1e-8);
      if (k < K) w[k] -= st;
      else b -= st;
    }
  }
  return { w, b };
}

function auc(p, y) {
  const a = p.map((v, i) => [v, y[i]]).sort((x, y2) => x[0] - y2[0]);
  let pos = 0;
  let neg = 0;
  let rank = 0;
  a.forEach(([, l], i) => {
    if (l) {
      pos++;
      rank += i + 1;
    } else neg++;
  });
  return pos && neg ? (rank - (pos * (pos + 1)) / 2) / (pos * neg) : null;
}

export function createAvenirML(U) {
  if (!U || !U.days || !U.e || U.days.length < START + HORIZON + 5) return null;
  const DAYS = U.days;
  const N = DAYS.length;
  const E = U.e;

  let built = null;
  function build() {
    if (built) return built;
    const t0 = performance.now();
    const X = [];
    const Y = [];
    const R = [];
    const T = [];
    const S = [];
    const syms = Object.keys(E);
    const byDay = Array.from({ length: N }, () => []);
    for (const s of syms) {
      const e = E[s];
      const rsi = rsiSeries(e.c);
      for (let i = START; i < N; i++) {
        const x = rowAt(e, rsi, i);
        if (!x) continue;
        let y = null;
        let fr = null;
        const eo = i + 1 < N ? e.o[i + 1] || e.c[i + 1] : null;
        if (i + HORIZON < N && e.c[i + HORIZON] && eo) {
          fr = e.c[i + HORIZON] / eo - 1;
          y = fr >= TARGET ? 1 : 0;
        }
        byDay[i].push(X.length);
        X.push(x);
        Y.push(y);
        R.push(fr);
        T.push(i);
        S.push(s);
      }
    }
    for (let i = 0; i < N; i++) {
      const ids = byDay[i].filter((j) => R[j] != null);
      if (!ids.length) continue;
      const v = ids.map((j) => R[j]).sort((a, b) => a - b);
      const md = v[v.length >> 1];
      for (const j of ids) Y[j] = R[j] > md ? 1 : 0;
    }
    for (let i = 0; i < N; i++) {
      const ids = byDay[i];
      if (!ids.length) continue;
      const v = ids.map((j) => X[j][1]).sort((a, b) => a - b);
      const med = v[v.length >> 1];
      for (const j of ids) X[j][K - 1] = med;
    }
    built = { X, Y, R, T, S, byDay, ms: performance.now() - t0 };
    return built;
  }

  let MODEL = null;
  function run() {
    if (MODEL) return MODEL;
    const B = build();
    const t0 = performance.now();
    const lab = [];
    for (let j = 0; j < B.X.length; j++) if (B.Y[j] != null) lab.push(j);
    if (!lab.length) return null;
    const lastLab = Math.max(...lab.map((j) => B.T[j]));
    const firstDay = Math.min(...lab.map((j) => B.T[j]));
    const split = Math.max(firstDay + HORIZON + 5, lastLab - 24);
    const tr = lab.filter((j) => B.T[j] <= split - HORIZON);
    const te = lab.filter((j) => B.T[j] > split);
    const sc1 = fitScaler(B.X, tr.length ? tr : lab);
    const m1 = train(B.X, B.Y, tr.length ? tr : lab, sc1);
    const pt = te.map((j) => {
      const zz = z(sc1, B.X[j]);
      return sig(m1.b + zz.reduce((a, v, k) => a + v * m1.w[k], 0));
    });
    const yt = te.map((j) => B.Y[j]);

    const byT = {};
    te.forEach((j, q) => {
      (byT[B.T[j]] || (byT[B.T[j]] = [])).push([pt[q], B.Y[j], B.R[j]]);
    });
    let topHit = 0;
    let topN = 0;
    const topRet = [];
    const allRet = [];
    for (const d in byT) {
      const a = byT[d].sort((x, y2) => y2[0] - x[0]);
      a.slice(0, 20).forEach((r) => {
        topHit += r[1];
        topN++;
        topRet.push(r[2]);
      });
      a.forEach((r) => allRet.push(r[2]));
    }
    const dec = [];
    const srt = pt.map((p, q) => [p, yt[q]]).sort((a, b) => a[0] - b[0]);
    for (let d = 0; d < 5; d++) {
      const s = srt.slice(Math.floor((d * srt.length) / 5), Math.floor(((d + 1) * srt.length) / 5));
      dec.push({ lo: s[0]?.[0], hi: s.at(-1)?.[0], hit: s.length ? mean(s.map((x) => x[1])) : 0 });
    }
    const med = (a) => {
      if (!a.length) return 0;
      const v = a.slice().sort((x, y2) => x - y2);
      return v[v.length >> 1];
    };
    const test = {
      auc: pt.length ? auc(pt, yt) : 0.5,
      base: yt.length ? mean(yt) : 0.5,
      top20: topN ? topHit / topN : 0.5,
      n: te.length,
      days: Object.keys(byT).length,
      from: DAYS[split + 1] || DAYS[lastLab],
      to: DAYS[lastLab],
      topMedRet: med(topRet),
      allMedRet: med(allRet),
      quint: dec,
    };

    const sc = fitScaler(B.X, lab);
    const m = train(B.X, B.Y, lab, sc);
    const imp = ML_FEATS.map(([k, l], i) => ({ key: k, label: l, w: m.w[i] })).sort((a, b) => Math.abs(b.w) - Math.abs(a.w));
    const scores = {};
    for (const j of B.byDay[N - 1]) {
      const zz = z(sc, B.X[j]);
      const parts = zz.map((v, k) => v * m.w[k]);
      const p = sig(m.b + parts.reduce((a, b) => a + b, 0));
      scores[B.S[j]] = { p, z: zz, parts };
    }
    const ps = Object.values(scores).map((s) => s.p).sort((a, b) => a - b);
    for (const s of Object.values(scores)) {
      let lo = 0;
      while (lo < ps.length && ps[lo] < s.p) lo++;
      s.rank = ps.length ? Math.round((100 * lo) / ps.length) : 0;
    }
    const AN = ['vr', 'fr', 'lr', 'bo', 'fpct', 'gap', 'rng'].map((k) => ML_FEATS.findIndex((f) => f[0] === k));
    for (const s of Object.values(scores)) {
      s.anomaly = Math.sqrt(mean(AN.map((k) => s.z[k] ** 2)));
    }
    MODEL = {
      feats: ML_FEATS,
      weights: m,
      scaler: sc,
      importance: imp,
      test,
      scores,
      trainN: lab.length,
      trainFrom: DAYS[firstDay],
      trainTo: DAYS[lastLab],
      asOf: DAYS[N - 1],
      horizon: HORIZON,
      target: TARGET,
      minVal: MIN_VAL,
      ms: Math.round(B.ms + performance.now() - t0),
    };
    return MODEL;
  }

  function explain(sym, n = 4) {
    const m = run();
    const s = m?.scores?.[sym];
    if (!s) return null;
    const a = ML_FEATS.map(([k, l], i) => ({
      key: k,
      label: DESC[k] ? DESC[k][s.z[i] >= 0 ? 0 : 1] : l,
      c: s.parts[i],
      z: s.z[i],
    })).filter((x) => x.key !== 'mkt5');
    return {
      up: a.filter((x) => x.c > 0).sort((x, y) => y.c - x.c).slice(0, n),
      down: a.filter((x) => x.c < 0).sort((x, y) => x.c - y.c).slice(0, n),
    };
  }

  function similar(sym, n = 8) {
    const m = run();
    const S = m?.scores;
    const s = S?.[sym];
    if (!s) return [];
    const idx = ML_FEATS.map((f, i) => i).filter((i) => !['mkt5', 'rsi2', 'lval'].includes(ML_FEATS[i][0]));
    return Object.entries(S)
      .filter(([k]) => k !== sym)
      .map(([k, v]) => {
        let d = 0;
        for (const i of idx) d += (v.z[i] - s.z[i]) ** 2;
        return { symbol: k, dist: Math.sqrt(d / idx.length) };
      })
      .sort((a, b) => a.dist - b.dist)
      .slice(0, n)
      .map((x) => ({ ...x, sim: Math.round(100 * Math.exp(-x.dist)) }));
  }

  return { run, explain, similar, FEATS: ML_FEATS };
}

