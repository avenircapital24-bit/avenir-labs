// Ringkasan satu baris per saham untuk AI Screener pada penutupan terakhir.
import { pertumbuhan, sektorKeuangan } from './fundamental.js';

const rata = a => a.reduce((x, y) => x + y, 0) / a.length;
const bulat = (x, d) => x == null || !Number.isFinite(x) ? null : +x.toFixed(d);
const tglRasio = s => { const m = /^(\d\d)\/(\d\d)\/(\d{4})$/.exec(s || ''); return m ? `${m[3]}-${m[1]}-${m[2]}` : s || null; };

function rsi14(c) {
  const x = c.filter(v => v);
  if (x.length < 30) return null;
  let g = 0, l = 0;
  for (let k = 1; k < x.length; k++) {
    const d = x[k] - x[k - 1];
    if (k <= 14) { g += Math.max(d, 0) / 14; l += Math.max(-d, 0) / 14; } else { g = (g * 13 + Math.max(d, 0)) / 14; l = (l * 13 + Math.max(-d, 0)) / 14; }
  }
  return l === 0 ? (g === 0 ? 50 : 100) : 100 - 100 / (1 + g / l);
}

export function susunRingkasan({ pasar, emiten, laporan, model }) {
  const { days, e: E, N } = pasar, i = N - 1, info = new Map(emiten.map(m => [m.code, m])), stocks = [];
  for (const [t, e] of Object.entries(E)) {
    const { c, v, f, h, l } = e, m = info.get(t) || {};
    if (!c[i] || !e.ls) continue;
    const px = c[i], ambil = (a, n, geser = 0) => a.slice(Math.max(0, i + 1 - n - geser), i + 1 - geser), penuh = n => { const w = ambil(c, n); return w.length === n && w.every(x => x) ? w : null; };
    const ma = n => { const w = penuh(n); return w ? rata(w) : null; }, ma20 = ma(20), ma60 = ma(60), w63 = penuh(63), ret = n => c[i - n] ? 100 * (px / c[i - n] - 1) : null;
    const v20 = ambil(v, 20, 1).filter(x => x != null), f20 = ambil(f, 20, 1).filter(x => x != null), av = v20.length >= 15 ? rata(v20) : null, af = f20.length >= 15 ? rata(f20) : null;
    const jumlah = a => a.reduce((x, y) => x + (y || 0), 0), lpt = f[i] ? v[i] / f[i] : null, aggF = jumlah(f20), agg = aggF ? jumlah(v20) / aggF : null;
    let obv = 0, ad = 0, ada = 0;
    for (let k = i - 19; k <= i; k++) {
      if (!c[k]) continue;
      ada++;
      if (c[k - 1]) obv += Math.sign(c[k] - c[k - 1]) * (v[k] || 0);
      if (h[k] > l[k]) ad += ((c[k] - l[k]) - (h[k] - c[k])) / (h[k] - l[k]) * (v[k] || 0);
    }
    const rr = [];
    for (let k = i - 19; k <= i; k++) if (c[k] && c[k - 1]) rr.push(c[k] / c[k - 1] - 1);
    const mu = rr.length ? rata(rr) : 0, tutup = ambil(c, 63).filter(x => x), v5 = jumlah(ambil(v, 5)), keu = sektorKeuangan(m), D = laporan[t], s = model?.skor[t], eps = Number(m.eps) || 0, bv = Number(m.book_value) || 0;
    stocks.push({
      symbol: t, name: m.name || t, sector: m.sector || null, sub_industry: m.sub_industry || null, is_sharia: m.is_sharia ? 1 : 0, chart: ambil(c, 20).filter(x => x),
      price: px, change_pct: bulat(ret(1), 4), market_cap: px * e.ls, volume: v[i], traded_value: e.val[i], frequency: f[i],
      volume_ratio: av ? bulat((v[i] || 0) / av, 4) : null, frequency_ratio: af ? bulat((f[i] || 0) / af, 4) : null, lots_per_trade: lpt == null ? null : bulat(lpt / 100, 4), lot_ratio: lpt != null && agg ? bulat(lpt / agg, 4) : null,
      ma20_gap: ma20 ? bulat(100 * (px / ma20 - 1), 4) : null, ma60_gap: ma60 ? bulat(100 * (px / ma60 - 1), 4) : null, ma_trend: ma20 && ma60 ? bulat(100 * (ma20 / ma60 - 1), 4) : null,
      return5: bulat(ret(5), 4), return20: bulat(ret(20), 4), return63: bulat(ret(63), 4), range63: w63 ? bulat(100 * (Math.max(...w63) / Math.min(...w63) - 1), 4) : null,
      obv_delta20: ada >= 15 ? Math.round(obv) : null, ad_delta20: ada >= 15 ? Math.round(ad) : null,
      foreign_net5_shares: ambil(e.fn, 5).some(x => x != null) ? jumlah(ambil(e.fn, 5)) : null, foreign_net20_shares: ambil(e.fn, 20).some(x => x != null) ? jumlah(ambil(e.fn, 20)) : null, foreign_pct5: v5 ? bulat(100 * jumlah(ambil(e.fn, 5)) / v5, 4) : null,
      rsi14: bulat(rsi14(c), 2), volatility20: rr.length >= 15 ? bulat(100 * Math.sqrt(rr.reduce((a, b) => a + (b - mu) ** 2, 0) / (rr.length - 1)), 3) : null,
      high63_gap: tutup.length >= 40 ? bulat(100 * (px / Math.max(...tutup) - 1), 3) : null, low63_gap: tutup.length >= 40 ? bulat(100 * (px / Math.min(...tutup) - 1), 3) : null,
      turnover: e.ts && v[i] ? bulat(100 * v[i] / e.ts, 4) : null, bidoffer: v[i] ? bulat(e.bo?.[i], 2) : null, konsensus: pasar.net(i, t),
      ratio_period: tglRasio(m.fs_date), pe: eps > 0 ? bulat(px / eps, 4) : null, pbv: bv > 0 ? bulat(px / bv, 4) : null, roe: m.roe == null ? null : Number(m.roe),
      report_period: null, profit_growth: null, profit_growth_ttm: null, revenue_growth: null, npm_ttm: null, der: null,
      ...(D ? Object.fromEntries(Object.entries(pertumbuhan(D, keu)).map(([k, x]) => [k, typeof x === 'number' ? bulat(x, 4) : x])) : {}),
      ai_prob: s ? bulat(s.prob, 1) : null, ai_rank: s ? s.rank : null, anomaly: s ? bulat(s.anomali, 2) : null, ai: s ? { naik: s.naik, turun: s.turun, mirip: s.mirip } : null,
    });
  }
  const kunci = Object.keys(stocks[0] || {}).filter(k => !['symbol', 'name', 'chart', 'ai'].includes(k));
  return { as_of: days[i], stocks, coverage: Object.fromEntries(kunci.map(k => [k, stocks.filter(r => r[k] != null).length])) };
}
