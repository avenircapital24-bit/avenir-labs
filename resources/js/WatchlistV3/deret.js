// Deret indikator satu saham. Dipakai server (forecast) dan browser (grafik Tesis), supaya angkanya pasti sama.
/** @param e { n, o, h, l, c, v, f, fn, val } dari database, null bila kosong */
export function deret(e) {
  const n = e.c.length, c = new Array(n), o = new Array(n), h = new Array(n), l = new Array(n), live = new Array(n), badan = new Array(n);
  let last = null;
  for (let i = 0; i < n; i++) {
    const x = e.c[i] > 0 ? e.c[i] : null;
    live[i] = !!(x && e.h[i] > 0 && e.l[i] > 0 && (e.v[i] || 0) > 0);
    if (x) last = x;
    c[i] = last; o[i] = e.o[i] > 0 ? e.o[i] : null;
    h[i] = e.h[i] > 0 ? e.h[i] : last; l[i] = e.l[i] > 0 ? e.l[i] : last;
    // Hanya untuk menggambar: badan candle tanpa harga pembukaan dimulai dari penutupan sebelumnya, tidak keluar dari rentang hari itu
    badan[i] = o[i] ?? (i && c[i - 1] != null ? Math.min(h[i], Math.max(l[i], c[i - 1])) : last);
  }
  const sma = p => { const out = new Array(n).fill(null); let s = 0, k = 0; for (let i = 0; i < n; i++) { if (c[i] == null) { k = 0; s = 0; continue; } s += c[i]; k++; if (k > p) { s -= c[i - p]; k = p; } if (k === p) out[i] = s / p; } return out; };
  const ema = (a, p) => { const k = 2 / (p + 1); let v = null; return a.map(x => { if (x != null) v = v == null ? x : x * k + v * (1 - k); return v; }); };
  const e12 = ema(c, 12), e26 = ema(c, 26), macd = e12.map((x, i) => x != null && e26[i] != null ? x - e26[i] : null), sig = ema(macd, 9), hist = macd.map((x, i) => x != null && sig[i] != null ? x - sig[i] : null);
  const rsi = new Array(n).fill(null), atr = new Array(n).fill(null);
  let g = 0, ls = 0, k = 0, a = null, m = 0;
  for (let i = 1; i < n; i++) {
    if (c[i] == null || c[i - 1] == null) continue;
    const d = c[i] - c[i - 1], tr = Math.max(h[i] - l[i], Math.abs(h[i] - c[i - 1]), Math.abs(l[i] - c[i - 1]));
    k++;
    if (k <= 14) { g += Math.max(d, 0) / 14; ls += Math.max(-d, 0) / 14; } else { g = (g * 13 + Math.max(d, 0)) / 14; ls = (ls * 13 + Math.max(-d, 0)) / 14; }
    if (k >= 14) rsi[i] = ls === 0 ? 100 : 100 - 100 / (1 + g / ls);
    m++; a = a == null ? tr : m <= 14 ? (a * (m - 1) + tr) / m : (a * 13 + tr) / 14;
    if (m >= 14) atr[i] = a;
  }
  const rasio = arr => arr.map((x, i) => { let s = 0, z = 0; for (let j = Math.max(0, i - 19); j <= i; j++) if ((arr[j] || 0) > 0) { s += arr[j]; z++; } return z >= 10 && (x || 0) > 0 ? x / (s / z) : null; });
  return { name: e.n, c, o, h, l, live, badan, v: e.v, f: e.f || [], val: e.val, fn: e.fn || [], ma20: sma(20), ma60: sma(60), macd, sig, hist, rsi, atr, vr: rasio(e.v), fr: rasio(e.f || []) };
}
