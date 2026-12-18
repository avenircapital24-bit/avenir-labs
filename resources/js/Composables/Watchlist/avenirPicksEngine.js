/**
 * avenirPicksEngine.js
 * Engine simulasi portofolio Avenir Picks (P1/P1b/P2/P3), Benchmark IHSG/LQ45,
 * Trading Ledger (FIFO/avgCost, slippage, fee, gap SL/TP), dan SVG Chart interaktif.
 * Disinkronkan 1:1 dengan PRD-Avenir-AI-Avenir-Picks & Avenir · Watchlist.html.
 */
import {
  SECTIONS_PICKS,
  KONS_MIN,
  CABUT_HARI,
  KONS_RNG,
  dayRows,
  levels,
  getAmbangNilai,
} from './avenirScreenerDefinitions.js';
import SECTOR_MAP from './avenirSectorMaster.json' with { type: 'json' };
import OHLC_REPAIRS from './avenirOhlcRepairs.json' with { type: 'json' };

const VALID = (x) => typeof x === 'number' && Number.isFinite(x);
const EPS = 1e-10;

export const DEFAULT_REPAIRS = OHLC_REPAIRS;

export function createAvenirPicksEngine(UNI, BENCH) {
  const CACHE = new Map();
  const TECH = new Map();
  const SIG_DAY = new Map();
  const W_CACHE = new Map();
  const RANK_CACHE = new Map();
  const REGIME_CACHE = new Map();

  function universe(at) {
    const key = `${at}:${getAmbangNilai()}`;
    if (CACHE.has(key)) return CACHE.get(key);
    const rows = dayRows(UNI, at);
    const hits = {};
    const byCode = new Map(rows.map((r) => [r.t, { row: r, positive: [], warnings: [], allPositive: [], net: 0 }]));
    for (const S of SECTIONS_PICKS) {
      for (const F of S.items) {
        const found = rows
          .filter((r) => {
            try { return !!F.f(r); } catch { return false; }
          })
          .sort((a, b) => b.val - a.val)
          .slice(0, 10);
        hits[F.n] = found.map((r) => r.t);
        for (const row of found) {
          const p = byCode.get(row.t);
          const info = { name: F.n, group: S.n, badge: S.badge, hold: F.hold || CABUT_HARI };
          if (S.badge !== 'hindari') p.allPositive.push(info);
          if (S.id === 'baru' || S.id === 'senyap') continue;
          if (S.badge === 'hindari') {
            p.warnings.push(info);
            p.net--;
          } else {
            p.positive.push(info);
            p.net++;
          }
        }
      }
    }
    const value = { rows, hits, byCode };
    CACHE.set(key, value);
    return value;
  }

  function consensus(at, minScore = 3) {
    if (!Number.isInteger(at) || at < 25 || at >= UNI.days.length) return [];
    const now = universe(at);
    const out = [];
    for (const p of now.byCode.values()) {
      const r = p.row;
      if (p.net < minScore || !VALID(r.rngPct) || r.rngPct >= KONS_RNG) continue;
      const threshold = p.net >= KONS_MIN ? KONS_MIN : KONS_MIN - 1;
      let start = at;
      for (let back = 1; back <= 8; back++) {
        const k = at - back;
        if (k < 22) break;
        if ((universe(k).byCode.get(r.t)?.net || 0) < threshold) break;
        start = k;
      }
      const eo = start + 1 <= at ? UNI.e[r.t]?.o[start + 1] : null;
      const initial = eo > 0 ? eo : start + 1 <= at ? UNI.e[r.t]?.c[start + 1] : null;
      const ret = initial > 0 ? 100 * (r.c / initial - 1) : null;
      const age = at - start;
      const hold = Math.max(CABUT_HARI, ...p.allPositive.map((f) => f.hold));
      const stopHit = VALID(ret) && r.atr > 0 && ret <= -1.5 * r.atr;
      const timedOut = age >= hold && VALID(ret) && ret <= 0;
      if (stopHit || timedOut) continue;
      const lv = levels(r);
      out.push({
        symbol: r.t,
        name: r.n,
        price: r.c,
        change: r.chg,
        value: r.val,
        count: p.positive.length,
        net: p.net,
        positive: p.positive,
        warnings: p.warnings,
        entryDate: UNI.days[start],
        age,
        hold,
        defaultLevels: lv ? { entry: r.c, stop: lv.batas, target: lv.tp2 } : null,
        row: r,
      });
    }
    return out.sort((a, b) => b.count - a.count || b.net - a.net || b.value - a.value || a.symbol.localeCompare(b.symbol));
  }

  function techSeries(sym) {
    if (TECH.has(sym)) return TECH.get(sym);
    const c = UNI.e[sym]?.c || [];
    const n = c.length;
    const ema = (a, p) => {
      const k = 2 / (p + 1);
      const o = new Array(n).fill(null);
      let e = null;
      for (let i = 0; i < n; i++) {
        const v = a[i];
        if (v == null || (!(v > 0) && a === c)) {
          o[i] = e;
          continue;
        }
        e = e == null ? v : v * k + e * (1 - k);
        o[i] = e;
      }
      return o;
    };
    const m12 = ema(c, 12);
    const m26 = ema(c, 26);
    const macd = m12.map((x, i) => (x != null && m26[i] != null ? x - m26[i] : null));
    const sig = ema(macd, 9);
    const rsi = new Array(n).fill(null);
    let g = 0;
    let l = 0;
    for (let i = 1; i < n; i++) {
      const d = (c[i] || c[i - 1] || 0) - (c[i - 1] || 0);
      if (i <= 14) {
        g += Math.max(d, 0) / 14;
        l += Math.max(-d, 0) / 14;
        if (i === 14) rsi[i] = l === 0 ? 100 : 100 - 100 / (1 + g / l);
        continue;
      }
      g = (g * 13 + Math.max(d, 0)) / 14;
      l = (l * 13 + Math.max(-d, 0)) / 14;
      rsi[i] = l === 0 ? 100 : 100 - 100 / (1 + g / l);
    }
    const out = { c, macd, sig, rsi };
    TECH.set(sym, out);
    return out;
  }

  function tech(sym, at) {
    const t = techSeries(sym);
    const c = t.c;
    const ma = (p, j) => {
      if (j - p + 1 < 0) return null;
      let s = 0;
      for (let k = j - p + 1; k <= j; k++) {
        if (!(c[k] > 0)) return null;
        s += c[k];
      }
      return s / p;
    };
    const m5 = ma(5, at);
    const m20 = ma(20, at);
    const m5p = ma(5, at - 3);
    const m20p = ma(20, at - 3);
    const r = t.rsi[at];
    if (m5 == null || m20 == null || t.macd[at] == null || t.sig[at] == null) return null;
    const out = {
      ma5: m5,
      ma20: m20,
      aboveMa5: c[at] > m5,
      trend: m5 > m20,
      goldenCross: m5 > m20 && m5p != null && m20p != null && m5p <= m20p,
      macd: t.macd[at],
      signal: t.sig[at],
      macdUp: t.macd[at] > t.sig[at],
      macdCross: t.macd[at] > t.sig[at] && t.macd[at - 2] != null && t.macd[at - 2] <= t.sig[at - 2],
      rsi: r,
      rsiOk: r != null && r >= 50 && r <= 75,
      up5: at >= 5 && c[at - 5] > 0 ? 100 * (c[at] / c[at - 5] - 1) : null,
    };
    out.score = (out.aboveMa5 ? 1 : 0) + (out.trend ? 1 : 0) + (out.macdUp ? 1 : 0) + (out.rsiOk ? 1 : 0);
    out.tags = [
      out.aboveMa5 && 'di atas MA5',
      out.goldenCross ? 'golden cross MA5/MA20' : out.trend && 'MA5 > MA20',
      out.macdCross ? 'MACD baru cross' : out.macdUp && 'MACD > signal',
      out.rsiOk && `RSI ${Math.round(r)}`,
    ].filter(Boolean);
    return out;
  }

  function foreignPct5(sym, at) {
    const e = UNI.e[sym];
    if (!e || at < 4) return null;
    let fn5 = 0;
    let val5 = 0;
    for (let k = at - 4; k <= at; k++) {
      fn5 += ((e.fn?.[k] || 0) * (e.c?.[k] || 0)) / 1e6;
      val5 += e.val?.[k] || 0;
    }
    return val5 > 0 ? (fn5 / val5) * 100 : null;
  }

  function candidates(at, cfg = {}) {
    const minScore = cfg.minScore ?? 3;
    const minTech = cfg.minTech ?? 3;
    const techNet = cfg.techNet ?? 1;
    const konsTech = cfg.konsTech ?? 0;
    const maxChg = cfg.maxChg ?? 10;
    const maxUp5 = cfg.maxUp5 ?? 10;
    const useTech = cfg.useTech ?? true;
    if (!Number.isInteger(at) || at < 25 || at >= UNI.days.length) return [];
    const now = universe(at);
    const out = [];
    for (const p of now.byCode.values()) {
      const r = p.row;
      if (!VALID(r.rngPct) || r.rngPct >= (cfg.maxRng ?? KONS_RNG)) continue;
      {
        const e = UNI.e[r.t];
        let act = 0;
        for (let j = Math.max(0, at - 19); j <= at; j++) if ((e.v[j] || 0) > 0) act++;
        if (act < 17 || !(e.o[at] > 0 && e.c[at] > 0)) continue;
        // F6: Filter foreign net sell 5 sesi hanya aktif bila fsellSkip > 0
        if ((cfg.fsellSkip ?? 0) > 0 && at >= 5) {
          const fp = foreignPct5(r.t, at);
          const weak = cfg.fsellAbsorb === false || !(e.c?.[at] && e.c?.[at - 5] && e.c[at] >= e.c[at - 5]);
          if (fp != null && fp < -cfg.fsellSkip && weak) continue;
        }
      }
      const t = tech(r.t, at);
      const ts = t ? t.score : 0;
      const viaKons = p.net >= minScore && ts >= konsTech;
      const viaTech = useTech && t && p.net >= techNet && ts >= minTech && t.trend && t.macdUp;
      const needTech = cfg.requireBoth && minTech > 0;
      if (needTech ? !(viaKons && viaTech) : cfg.requireBoth ? !viaKons : !viaKons && !viaTech) continue;
      if (maxChg > 0 && r.chg >= maxChg) continue;
      if (maxUp5 > 0 && t && t.up5 != null && t.up5 >= maxUp5) continue;
      const lv = levels(r);
      if (!lv) continue;
      const hold = Math.max(CABUT_HARI, ...p.allPositive.map((f) => f.hold));
      out.push({
        symbol: r.t,
        name: r.n,
        price: r.c,
        change: r.chg,
        value: r.val,
        count: Math.max(0, p.positive.length) + (useTech && minTech > 0 ? ts : 0),
        screeners: p.positive.length,
        net: p.net,
        positive: p.positive,
        warnings: p.warnings,
        tech: t,
        via: viaKons && viaTech ? 'konsensus + teknikal' : viaKons ? 'konsensus' : 'teknikal',
        entryDate: UNI.days[at],
        age: 0,
        hold,
        defaultLevels: { entry: r.c, stop: lv.batas, target: lv.tp2 },
        row: r,
      });
    }
    return out.sort((a, b) => b.count - a.count || b.net - a.net || b.value - a.value || a.symbol.localeCompare(b.symbol));
  }

  const TECH_SIGNALS = [
    ['t:aboveMa5', 'Di atas MA5', (t) => t.aboveMa5],
    ['t:trend', 'MA5 > MA20', (t) => t.trend],
    ['t:golden', 'Golden cross baru MA5/MA20', (t) => t.goldenCross],
    ['t:macdUp', 'MACD > signal', (t) => t.macdUp],
    ['t:macdCross', 'MACD baru cross naik', (t) => t.macdCross],
    ['t:rsiOk', 'RSI 50–75', (t) => t.rsiOk],
    ['t:rsiHot', 'RSI > 75', (t) => t.rsi != null && t.rsi > 75],
    ['t:rsiLow', 'RSI < 40', (t) => t.rsi != null && t.rsi < 40],
  ];
  const SIG_LABEL = new Map(TECH_SIGNALS.map(([id, l]) => [id, l]));

  function signalDay(at) {
    if (SIG_DAY.has(at)) return SIG_DAY.get(at);
    const rows = at >= 22 ? dayRows(UNI, at) : [];
    const sig = new Map();
    for (const r of rows) sig.set(r.t, []);
    for (const S of SECTIONS_PICKS) {
      for (const F of S.items) {
        const id = `s:${F.n}`;
        SIG_LABEL.set(id, F.n);
        for (const r of rows) {
          let ok = false;
          try { ok = !!F.f(r); } catch {}
          if (ok) sig.get(r.t).push(id);
        }
      }
    }
    for (const r of rows) {
      const t = tech(r.t, at);
      if (!t) continue;
      const a = sig.get(r.t);
      for (const [id, , f] of TECH_SIGNALS) if (f(t)) a.push(id);
      if (r.chg >= 10) a.push('t:chase');
    }
    SIG_LABEL.set('t:chase', 'Naik ≥10% di hari sinyal');
    let out = null;
    const N = UNI.days.length;
    if (at + 3 < N && rows.length) {
      const ex = new Map();
      let sum = 0;
      let n = 0;
      for (const r of rows) {
        const e = UNI.e[r.t];
        const o = e.o[at + 1] > 0 ? e.o[at + 1] : e.c[at + 1];
        if (!(o > 0) || !(e.c[at + 3] > 0)) continue;
        const x = 100 * (e.c[at + 3] / o - 1);
        ex.set(r.t, x);
        sum += x;
        n++;
      }
      const m = n ? sum / n : 0;
      out = new Map();
      for (const [k, x] of ex) out.set(k, Math.max(-15, Math.min(15, x - m)));
    }
    const v = { rows, sig, out };
    SIG_DAY.set(at, v);
    return v;
  }

  function signalWeights(at, win = 60, shrink = 40) {
    const key = `${at}:${win}:${shrink}`;
    if (W_CACHE.has(key)) return W_CACHE.get(key);
    const acc = new Map();
    for (let d = Math.max(22, at - win); d <= at - 3; d++) {
      const D = signalDay(d);
      if (!D.out) continue;
      for (const [sym, ids] of D.sig) {
        const x = D.out.get(sym);
        if (x == null) continue;
        for (const id of ids) {
          const a = acc.get(id) || { s: 0, n: 0 };
          a.s += x;
          a.n++;
          acc.set(id, a);
        }
      }
    }
    const w = new Map();
    for (const [id, a] of acc) w.set(id, { w: a.s / (a.n + shrink), n: a.n, mean: a.s / a.n });
    W_CACHE.set(key, w);
    return w;
  }

  function ranking(at, cfg = {}) {
    const win = cfg.rankWindow ?? 60;
    const shrink = cfg.rankShrink ?? 40;
    const maxChg = cfg.maxChg ?? 10;
    const fixed = cfg.rankMode !== 'learn';
    const nw = cfg.netWeight ?? 1;
    const needTrend = cfg.needTrend ?? true;
    const key = `${at}:${win}:${shrink}:${maxChg}:${fixed}:${nw}:${needTrend}:${cfg.rankMinNet ?? cfg.minScore ?? 2}`;
    if (RANK_CACHE.has(key)) return RANK_CACHE.get(key);
    const D = fixed ? { rows: universe(at).rows, sig: new Map() } : signalDay(at);
    const W = fixed ? new Map() : signalWeights(at, win, shrink);
    const list = [];
    for (const r of D.rows) {
      const ids = D.sig.get(r.t) || [];
      let score = 0;
      const parts = [];
      for (const id of ids) {
        const x = W.get(id);
        if (!x) continue;
        score += x.w;
        parts.push({ id, label: SIG_LABEL.get(id) || id, w: x.w, n: x.n });
      }
      const e = UNI.e[r.t];
      let act = 0;
      for (let j = Math.max(0, at - 19); j <= at; j++) if ((e.v[j] || 0) > 0) act++;
      const lv = levels(r);
      const t = tech(r.t, at);
      const u = universe(at).byCode.get(r.t);
      if (fixed) score = nw * (u?.net ?? 0) + (t ? t.score : 0);
      const ok =
        act >= 17 &&
        lv &&
        VALID(r.rngPct) &&
        r.rngPct < KONS_RNG &&
        !(maxChg > 0 && r.chg >= maxChg) &&
        (!fixed || !needTrend || (t && t.trend && t.macdUp)) &&
        (!fixed || (u?.net ?? 0) >= (cfg.rankMinNet ?? cfg.minScore ?? 2));
      list.push({
        symbol: r.t,
        name: r.n,
        price: r.c,
        change: r.chg,
        value: r.val,
        score,
        parts: parts.sort((a, b) => b.w - a.w),
        ok,
        tech: t,
        net: u?.net ?? 0,
        screeners: u ? u.positive.length : 0,
        positive: u?.positive || [],
        warnings: u?.warnings || [],
        count: 1,
        entryDate: UNI.days[at],
        age: 0,
        hold: cfg.maxHold ?? 10,
        defaultLevels: lv ? { entry: r.c, stop: lv.batas, target: lv.tp2 } : null,
        row: r,
        via: 'peringkat',
      });
    }
    list.sort((a, b) => b.score - a.score || b.value - a.value);
    list.forEach((x, i) => { x.rank = i + 1; });
    const okList = list.filter((x) => x.ok && x.score > 0);
    okList.forEach((x, i) => { x.pick = i + 1; });
    const res = { all: list, picks: okList, bySymbol: new Map(list.map((x) => [x.symbol, x])), weights: W };
    RANK_CACHE.set(key, res);
    return res;
  }

  function slots(level, cfg = {}) {
    return level === 'buruk'
      ? [0, cfg.badMax ?? 5]
      : level === 'waspada'
        ? [cfg.cautionMin ?? 6, cfg.cautionMax ?? 10]
        : [cfg.minN ?? 10, cfg.maxN ?? 15];
  }

  function rankPicks(at, cfg = {}) {
    const g = regime(at, cfg);
    const [mn, mx] = slots(g.level, cfg);
    const R = ranking(at, cfg);
    return R.picks.slice(0, mx).map((x) => ({ ...x, slotMin: mn, slotMax: mx }));
  }

  const SECTOR_CACHE = new Map();

  function sectorOf(sym) {
    const s = SECTOR_MAP[sym];
    return s && s !== 'General' ? s : null;
  }

  function sectorRank(at, win = 20) {
    const key = `${at}:${win}`;
    if (SECTOR_CACHE.has(key)) return SECTOR_CACHE.get(key);
    const sum = new Map();
    for (let j = Math.max(1, at - win + 1); j <= at; j++) {
      const acc = new Map();
      for (const [t, e] of Object.entries(UNI.e)) {
        const sec = sectorOf(t);
        if (!sec) continue;
        const c0 = e.c[j - 1];
        const c1 = e.c[j];
        if (!(c0 > 0 && c1 > 0) || (e.val[j] || 0) < 1000) continue;
        const r = c1 / c0 - 1;
        if (r < -0.35 || r > 0.35) continue;
        const a = acc.get(sec) || [0, 0];
        a[0] += r;
        a[1]++;
        acc.set(sec, a);
      }
      for (const [sec, a] of acc) {
        if (a[1] >= 3) sum.set(sec, (sum.get(sec) || 0) + a[0] / a[1]);
      }
    }
    const rows = [...sum.entries()]
      .map(([sector, rs]) => ({ sector, rs: 100 * rs }))
      .sort((a, b) => b.rs - a.rs);
    rows.forEach((r, i) => {
      r.rank = i + 1;
    });
    const out = { rows, n: rows.length, by: new Map(rows.map((r) => [r.sector, r])) };
    SECTOR_CACHE.set(key, out);
    return out;
  }

  function sectorMult(sym, at, st) {
    if (!st) return 1;
    const sr = sectorRank(at, st.win || 20);
    const x = sr.by.get(sectorOf(sym));
    if (!x) return 1;
    return x.rank <= (st.top || 3) ? (st.hi ?? 1.5) : x.rank > sr.n - (st.bot || 3) ? (st.lo ?? 0.5) : 1;
  }

  function sectorRotation(at, win = 20) {
    if (!Number.isInteger(at) || at < 1) {
      return { topSectors: [], bottomSectors: [], sectorReturns: {}, multipliers: {} };
    }
    const sr = sectorRank(at, win);
    const topSectors = sr.rows.slice(0, 3).map((s) => s.sector);
    const bottomSectors = sr.rows.slice(-3).map((s) => s.sector);
    const multipliers = {};
    for (const s of topSectors) multipliers[s] = 1.5;
    for (const s of bottomSectors) multipliers[s] = 0.5;
    return {
      topSectors,
      bottomSectors,
      sectorReturns: Object.fromEntries(sr.rows.map((s) => [s.sector, s.rs / 100])),
      multipliers,
    };
  }

  function regime(at, cfg = {}) {
    const rule = cfg.regimeRule || 'ma20';
    const maLen = cfg.regimeMa || 20;
    const key = `${at}:${rule}:${maLen}:${cfg.maxEquity || 80}:${cfg.cautionEquity || 60}:${cfg.badEquity || 40}:${cfg.regimeFast ? 1 : 0}`;
    if (REGIME_CACHE.has(key)) return REGIME_CACHE.get(key);
    const date = UNI.days[at];
    const D = BENCH?.ihsg?.d || [];
    const C = BENCH?.ihsg?.c || [];
    let k = -1;
    for (let j = 0; j < D.length; j++) {
      if (D[j] <= date) k = j;
      else break;
    }
    const ma = (n) => (k - n + 1 < 0 ? null : C.slice(k - n + 1, k + 1).reduce((a, b) => a + b, 0) / n);
    const px = k >= 0 ? C[k] : null;
    const m20 = ma(maLen);
    const m50 = ma(50);
    const r20 = k >= 20 ? 100 * (C[k] / C[k - 20] - 1) : null;
    const sr = sectorRotation(at);

    // PRD 24 Nov: Aturan tunggal IHSG vs MA20 (default sejak 24 Nov)
    if (rule === 'ma20') {
      const level = (px != null && m20 != null && px < m20) ? 'buruk' : 'normal';
      const exposure = level === 'buruk' ? (cfg.badEquity ?? 40) : (cfg.maxEquity ?? 80);
      const pxStr = px != null ? Math.round(px).toLocaleString('id-ID') : '—';
      const m20Str = m20 != null ? Math.round(m20).toLocaleString('id-ID') : '—';
      const compWord = (px != null && m20 != null && px < m20) ? 'di bawah' : 'di atas';
      const signs = [px != null && m20 != null ? `IHSG ${pxStr} ${compWord} MA${maLen} ${m20Str}` : 'IHSG di atas MA20'];
      const out = { date, level, exposure, signs, ihsg: px, ma20: m20, ma50: m50, ret20: r20, breadth: null, flowScore: null, sectorRotation: sr };
      REGIME_CACHE.set(key, out);
      return out;
    }

    // Fallback aturan warisan/legacy
    let up = 0;
    let tot = 0;
    for (const e of Object.values(UNI.e)) {
      const c = e.c;
      if (!c[at] || (e.val[at] || 0) < 1000) continue;
      let s = 0;
      let ok = true;
      for (let j = at - 19; j <= at; j++) {
        if (!c[j]) { ok = false; break; }
        s += c[j];
      }
      if (!ok) continue;
      tot++;
      if (c[at] > s / 20) up++;
    }
    const breadth = tot >= 50 ? (100 * up) / tot : null;
    const signs = [];
    if (px != null && m20 != null && px < m20) signs.push('IHSG di bawah MA20');
    if (m20 != null && m50 != null && m20 < m50) signs.push('MA20 IHSG di bawah MA50');
    if (r20 != null && r20 <= -5) signs.push(`IHSG turun ${Math.abs(r20).toFixed(1).replace('.', ',')}% dalam 20 sesi`);
    if (breadth != null && breadth < 35) signs.push(`hanya ${Math.round(breadth)}% saham likuid di atas MA20`);

    let flowScore = BENCH?.flow_v2?.[date] ?? null;
    if (flowScore == null && BENCH?.flow_v2) {
      for (let k = at - 1; k >= Math.max(0, at - 5); k--) {
        const dPrev = UNI.days[k];
        if (dPrev && BENCH.flow_v2[dPrev] != null) {
          flowScore = BENCH.flow_v2[dPrev];
          break;
        }
      }
    }
    if (flowScore != null) {
      if (flowScore < 43.0) signs.push(`Flow asing v2 (${flowScore.toFixed(1)}) < 43,0`);
      else if (flowScore < 48.4) signs.push(`Flow asing v2 (${flowScore.toFixed(1)}) < 48,4`);
    }

    const n = signs.length;
    const lim = cfg.regimeFast ? [2, 4] : [2, 3];
    let level = n >= lim[1] ? 'buruk' : n >= lim[0] ? 'waspada' : 'normal';

    if (flowScore != null) {
      if (flowScore < 43.0) level = 'buruk';
      else if (flowScore < 48.4 && level === 'normal') level = 'waspada';
    }

    const exposure = level === 'buruk' ? (cfg.badEquity ?? 40) : level === 'waspada' ? (cfg.cautionEquity ?? 60) : (cfg.maxEquity ?? 80);
    const out = { date, level, exposure, signs, ihsg: px, ma20: m20, ma50: m50, ret20: r20, breadth, flowScore, sectorRotation: sr };
    REGIME_CACHE.set(key, out);
    return out;
  }

  function waterfill(scores, total, cap) {
    const w = scores.map(() => 0);
    let left = total;
    let open = scores.map((s, i) => (s > 0 ? i : -1)).filter((i) => i >= 0);
    for (let guard = 0; guard < 50 && left > 1e-9 && open.length; guard++) {
      const sum = open.reduce((a, i) => a + scores[i], 0);
      if (sum <= 0) break;
      let used = 0;
      const next = [];
      for (const i of open) {
        const add = (left * scores[i]) / sum;
        const room = cap - w[i];
        if (add >= room - 1e-12) {
          w[i] = cap;
          used += room;
        } else {
          w[i] += add;
          used += add;
          next.push(i);
        }
      }
      left -= used;
      open = next.filter((i) => w[i] < cap - 1e-9);
      if (next.length === open.length && used <= 1e-12) break;
    }
    return w;
  }

  function risk(level) {
    if (!level || !['entry', 'stop', 'target'].every((k) => VALID(level[k]) && level[k] > 0)) {
      return { valid: false, reason: 'Harga masuk, stop, dan target harus positif.', rr: null, factor: 0 };
    }
    if (!(level.stop < level.entry && level.entry < level.target)) {
      return { valid: false, reason: 'Gunakan stop < harga masuk < target.', rr: null, factor: 0 };
    }
    const rr = (level.target - level.entry) / (level.entry - level.stop);
    if (!VALID(rr) || rr <= 0) return { valid: false, reason: 'RR tidak dapat dihitung.', rr: null, factor: 0 };
    return {
      valid: true,
      reason: '',
      rr,
      factor: rr >= 3 - EPS ? 1 : rr / 3,
      loss: (level.entry - level.stop) / level.entry,
      reward: (level.target - level.entry) / level.entry,
      threshold: level.entry + 3 * (level.entry - level.stop),
    };
  }

  function allocate(cands, cap = 20, overrides = {}, exposure = 80, sectorMult = {}) {
    if (!VALID(cap) || cap <= 0 || cap > 100) throw new Error('Batas bobot harus di atas 0% dan maksimal 100%.');
    const denominator = cands.reduce((s, p) => s + (VALID(p.count) && p.count > 0 ? p.count : 0), 0);
    const pre = cands.map((p) => {
      const level = overrides[p.symbol] || p.defaultLevels;
      const rr = risk(level);
      const count = VALID(p.count) && p.count > 0 ? p.count : 0;
      const sec = SECTOR_MAP[p.symbol];
      const sMult = (sec && sectorMult[sec] != null) ? sectorMult[sec] : (p.sectorMultiplier ?? 1);
      const techScore = p.tech?.score ?? 0;
      const tierMult = techScore >= 4 ? 1000 : techScore === 3 ? 30 : 1;
      const score = rr.valid
        ? (p.screeners ?? count) * (0.5 + 0.5 * rr.factor) * tierMult * sMult
        : 0;
      return { p, level, rr, count, score };
    });
    const fill = waterfill(pre.map((x) => x.score), exposure, cap);
    const rows = pre.map(({ p, level, rr, count }, i) => {
      const raw = denominator > 0 ? (100 * count) / denominator : 0;
      const full = Math.min(cap, raw);
      const weight = fill[i];
      return { ...p, level, risk: rr, raw, full, weight, manual: !!overrides[p.symbol], portfolioRisk: rr.valid ? weight * rr.loss : 0 };
    });
    const equity = rows.reduce((s, p) => s + p.weight, 0);
    const cash = Math.max(0, 100 - equity);
    if (equity > 100 + EPS) throw new Error('Total bobot melampaui 100%.');
    return { rows, denominator, equity, cash, cap, risk: rows.reduce((s, p) => s + p.portfolioRisk, 0) };
  }

  function monthWindow(at) {
    const date = UNI.days[at];
    if (!date) return null;
    const [y, m, d] = date.split('-').map(Number);
    const lastDay = new Date(Date.UTC(y, m - 1, 0)).getUTCDate();
    const target = new Date(Date.UTC(y, m - 2, Math.min(d, lastDay))).toISOString().slice(0, 10);
    let base = -1;
    for (let i = 0; i <= at; i++) {
      if (UNI.days[i] <= target) base = i;
      else break;
    }
    return { date, target, base, at, complete: base >= 0 };
  }

  function priceReturn(symbol, at, back) {
    const prices = UNI.e[symbol]?.c;
    if (!prices || at < back) return null;
    const end = prices[at];
    const start = prices[at - back];
    return end > 0 && start > 0 ? 100 * (end / start - 1) : null;
  }

  function instrumentHistory(symbol, at) {
    const windowObj = monthWindow(at);
    const source = UNI.e[symbol];
    if (!windowObj || !source) return { points: [], monthReturn: null, complete: false, reason: 'Data emiten tidak tersedia.' };
    const first = windowObj.base >= 0 ? windowObj.base : 0;
    const base = windowObj.base >= 0 && source.c[windowObj.base] > 0 ? source.c[windowObj.base] : null;
    const points = [];
    for (let k = first; k <= at; k++) {
      const close = source.c[k] > 0 ? source.c[k] : null;
      const prev = k > 0 && source.c[k - 1] > 0 ? source.c[k - 1] : null;
      points.push({
        date: UNI.days[k],
        at: k,
        close,
        dayReturn: close && prev ? 100 * (close / prev - 1) : null,
        cumulative: close && base ? 100 * (close / base - 1) : null,
      });
    }
    const complete = windowObj.complete && base != null && source.c[at] > 0;
    return {
      points,
      monthReturn: complete ? 100 * (source.c[at] / base - 1) : null,
      complete,
      missing: points.filter((p) => p.close == null).length,
      baseDate: windowObj.base >= 0 ? UNI.days[windowObj.base] : null,
      targetDate: windowObj.target,
      endDate: windowObj.date,
      reason: complete ? '' : windowObj.base < 0 ? 'Riwayat belum mencakup satu bulan.' : 'Harga awal atau akhir periode tidak tersedia.',
    };
  }

  function instrumentMetrics(symbol, at, entryDate) {
    const hist = instrumentHistory(symbol, at);
    const entry = UNI.days.indexOf(entryDate);
    const source = UNI.e[symbol];
    return {
      oneDay: priceReturn(symbol, at, 1),
      oneWeek: priceReturn(symbol, at, 5),
      twentySessions: priceReturn(symbol, at, 20),
      oneMonth: hist.monthReturn,
      baseDate: hist.baseDate,
      endDate: hist.endDate,
      complete: hist.complete,
      missing: hist.missing || 0,
      history: hist.points,
      sinceEntry: entry >= 0 && entry <= at && source?.c[entry] > 0 && source?.c[at] > 0 ? 100 * (source.c[at] / source.c[entry] - 1) : null,
    };
  }

  return {
    universe,
    consensus,
    candidates,
    foreignPct5,
    tech,
    ranking,
    rankPicks,
    slots,
    signalWeights,
    risk,
    allocate,
    regime,
    sectorRank,
    sectorOf,
    sectorMult,
    sectorRotation,
    waterfill,
    monthWindow,
    instrumentHistory,
    instrumentMetrics,
    priceReturn,
    clearCache: () => CACHE.clear(),
  };
}

export function createAvenirBenchmarks(BENCH) {
  const sources = BENCH?.sources || {
    ihsg: { id: 'ihsg', label: 'IHSG', source_file: 'historical_data-IDX_Composite.csv', count: BENCH?.ihsg?.d?.length || 0, first_date: BENCH?.ihsg?.d?.[0] || '', last_date: BENCH?.ihsg?.d?.at(-1) || '' },
    lq45: { id: 'lq45', label: 'LQ45', source_file: 'historical_data-IDX_LQ45.csv', count: BENCH?.lq45?.d?.length || 0, first_date: BENCH?.lq45?.d?.[0] || '', last_date: BENCH?.lq45?.d?.at(-1) || '' },
  };
  const ids = ['ihsg', 'lq45'];
  const maps = Object.fromEntries(ids.map((k) => [k, new Map((BENCH?.[k]?.d || []).map((d, i) => [d, BENCH[k].c[i]]))]));
  const positive = (x) => typeof x === 'number' && Number.isFinite(x) && x > 0;
  const RANGE_MONTHS = { '1m': 1, '3m': 3, '6m': 6, '1y': 12 };

  function monthsBefore(date, n) {
    const [y, m, d] = date.split('-').map(Number);
    const last = new Date(Date.UTC(y, m - n, 0)).getUTCDate();
    return new Date(Date.UTC(y, m - 1 - n, Math.min(d, last))).toISOString().slice(0, 10);
  }

  function startOfYear(date) {
    const y = date.split('-')[0];
    return `${y}-01-01`;
  }

  function analyze(all, { range = '1m', asOf } = {}) {
    if (!Array.isArray(all) || !all.length) return { rows: [], stats: {}, quality: { valid: false, reason: 'Riwayat portofolio belum tersedia.' } };
    for (let i = 0; i < all.length; i++) {
      const p = all[i];
      if (!/^\d{4}-\d{2}-\d{2}$/.test(p.date) || !positive(p.nav) || (i > 0 && p.date <= all[i - 1].date)) {
        throw new Error('Tanggal/NAV portofolio tidak valid atau tidak berurutan.');
      }
      if (asOf && p.date > asOf) throw new Error('Riwayat mengandung tanggal setelah cut-off.');
    }
    const end = all.at(-1);
    let target = all[0].date;
    let base = 0;
    if (range === 'ytd') {
      target = startOfYear(end.date);
      const i = all.findIndex((p) => p.date >= target);
      base = i >= 0 ? i : 0;
    } else {
      const months = RANGE_MONTHS[range];
      target = months ? monthsBefore(end.date, months) : all[0].date;
      if (months) {
        const i = all.findLastIndex((p) => p.date <= target);
        base = i >= 0 ? i : 0;
      }
    }
    let points = all.slice(base);
    if (range === 'all' && points.length) {
      const ihsgDates = BENCH?.ihsg?.d || [];
      let prevDate = null;
      for (let j = 0; j < ihsgDates.length; j++) {
        if (ihsgDates[j] < points[0].date) prevDate = ihsgDates[j];
        else break;
      }
      if (prevDate && positive(maps.ihsg.get(prevDate))) {
        points = [{ ...points[0], date: prevDate, nav: points[0].nav, isBaseAnchor: true }, ...points];
      }
    }
    const first = points[0];
    const basis = Object.fromEntries(ids.map((k) => [k, maps[k].get(first.date)]));
    const missing = { ihsg: [], lq45: [] };
    const rows = points.map((p) => {
      const r = { ...p, portfolioReturn: 100 * (p.nav / first.nav - 1) };
      for (const k of ids) {
        const v = maps[k].get(p.date);
        r[`${k}Close`] = positive(v) ? v : null;
        r[`${k}Return`] = positive(v) && positive(basis[k]) ? 100 * (v / basis[k] - 1) : null;
        if (!positive(v)) missing[k].push(p.date);
      }
      return r;
    });
    const last = rows.at(-1);
    const stats = { portfolio: { start: first.nav, end: end.nav, returnPct: 100 * (end.nav / first.nav - 1) } };
    for (const k of ids) {
      stats[k] = {
        start: positive(basis[k]) ? basis[k] : null,
        end: last[`${k}Close`],
        returnPct: positive(basis[k]) && positive(last[`${k}Close`]) ? 100 * (last[`${k}Close`] / basis[k] - 1) : null,
        missing: missing[k],
      };
    }
    const excess = Object.fromEntries(ids.map((k) => [k, stats[k].returnPct == null ? null : stats.portfolio.returnPct - stats[k].returnPct]));
    return {
      rows,
      stats,
      excess,
      firstDate: first.date,
      lastDate: end.date,
      requestedAsOf: asOf || end.date,
      targetDate: target,
      monthComplete: first.date <= target,
      quality: { valid: ids.every((k) => !missing[k].length), missing, sameDateBasis: true },
      sources,
    };
  }

  return { analyze, monthsBefore, RANGE_MONTHS, sources, close: (id, date) => maps[id]?.get(date) ?? null };
}

export function createAvenirTradingEngine(UNI, BENCH, picksEngine, REPAIRS = DEFAULT_REPAIRS) {
  const DEFAULTS = {
    initial: 100000000, cap: 20, minScore: 3, riskPerTrade: 3, portfolioRisk: 18, maxHold: 10,
    buyFee: 0.15, sellFee: 0.25, slippage: 0.05, lot: 100, cooldown: 1, mode: 'konsensus',
    rankMode: 'mom', netWeight: 2, needTrend: true, minN: 10, maxN: 15, cautionMin: 6,
    cautionMax: 10, badMax: 5, ignoreHorizon: false, trail: 0, timeOnlyWeak: false,
    maxStop: 10, techTilt: 0.75, keepN: 25, rankWindow: 60, rankShrink: 40,
    holdScore: 3, minHold: 5, maxChg: 13, maxRng: 10, maxUp5: 0, minTech: 4,
    techNet: 1, konsTech: 0, useTech: false, requireBoth: false, tierFill: true,
    holdTrend: true, regimeFast: false, regimeRule: 'ma20', regimeMa: 20,
    gapMax: 0, stopAtr: 0, targetR: 2, maxEquity: 80, cautionEquity: 60, badEquity: 40, band: 25,
    entryMode: 'open', entryPct: 2, limitRules: true, capTotal: true,
    sectorTilt: { top: 3, bot: 3, hi: 1.5, lo: 0.5, win: 20 },
    fsellSkip: 0, fsellAbsorb: true,
  };
  let executionCache = null;
  const positive = (x) => typeof x === 'number' && Number.isFinite(x) && x > 0;
  const bar = (market, symbol, i) => {
    const q = market[symbol];
    return q ? { open: q.o?.[i], high: q.h?.[i], low: q.l?.[i], close: q.c?.[i] } : null;
  };
  const validBar = (b) => b && [b.open, b.high, b.low, b.close].every(positive) && b.high >= Math.max(b.open, b.close) && b.low <= Math.min(b.open, b.close) && b.high >= b.low;

  function tickOf(x) {
    return x < 200 ? 1 : x < 500 ? 2 : x < 2000 ? 5 : x < 5000 ? 10 : 25;
  }

  function arbPrice(prev, date) {
    if (!(prev > 0)) return null;
    if (prev <= 10 || (date >= '2026-10-20' && prev <= 14)) return Math.max(1, prev - 1);
    const pct = date >= '2026-10-19' ? 0.07 : 0.15;
    const raw = prev * (1 - pct);
    const t = tickOf(raw);
    return Math.ceil(raw / t - 1e-9) * t;
  }

  function araPrice(prev) {
    if (!(prev > 0)) return null;
    if (prev <= 10) return prev + 1;
    const pct = prev <= 200 ? 0.35 : prev <= 5000 ? 0.25 : 0.20;
    const raw = prev * (1 + pct);
    const t = tickOf(raw);
    return Math.floor(raw / t + 1e-9) * t;
  }

  function executionMarket() {
    if (executionCache) return executionCache;
    const m = { ...UNI.e };
    for (const q of REPAIRS) {
      const i = UNI.days.indexOf(q.date);
      const old = UNI.e[q.kode];
      if (i < 0 || !old || Math.abs(Number(q.close) - old.c[i]) > 0.0001) continue;
      const b = { open: Number(q.open), high: Number(q.high), low: Number(q.low), close: Number(q.close) };
      if (!validBar(b)) continue;
      if (m[q.kode] === old) m[q.kode] = { ...old, o: old.o.slice(), h: old.h.slice(), l: old.l.slice() };
      m[q.kode].o[i] = b.open;
      m[q.kode].h[i] = b.high;
      m[q.kode].l[i] = b.low;
    }
    let est = 0;
    for (const [k, e] of Object.entries(m)) {
      let copy = null;
      for (let i = 1; i < e.c.length; i++) {
        const c = e.c[i];
        if (!(c > 0)) continue;
        if (e.o[i] > 0 && e.h[i] > 0 && e.l[i] > 0) {
          const hi = Math.max(e.h[i], e.o[i], c);
          const lo = Math.min(e.l[i], e.o[i], c);
          if (hi !== e.h[i] || lo !== e.l[i]) {
            if (!copy) { copy = { ...e, o: e.o.slice(), h: e.h.slice(), l: e.l.slice() }; m[k] = copy; }
            copy.h[i] = hi;
            copy.l[i] = lo;
            est++;
          }
          continue;
        }
        if (!copy) { copy = { ...e, o: e.o.slice(), h: e.h.slice(), l: e.l.slice() }; m[k] = copy; }
        const pc = e.c[i - 1] > 0 ? e.c[i - 1] : c;
        const hi = e.h[i] > 0 ? Math.max(e.h[i], c) : Math.max(c, pc);
        const lo = e.l[i] > 0 ? Math.min(e.l[i], c) : Math.min(c, pc);
        copy.o[i] = Math.min(hi, Math.max(lo, pc));
        copy.h[i] = hi;
        copy.l[i] = lo;
        est++;
      }
    }
    executionMarket.estimatedOpen = est;
    executionCache = m;
    return m;
  }

  function settings(raw = {}) {
    const s = { ...DEFAULTS, ...raw };
    for (const k of ['initial', 'cap', 'riskPerTrade', 'portfolioRisk', 'maxHold', 'lot', 'maxEquity', 'cautionEquity', 'badEquity', 'minN', 'maxN']) {
      if (!positive(s[k])) throw new Error(`Pengaturan ${k} harus positif.`);
    }
    for (const k of ['maxStop', 'badMax', 'cautionMin', 'cautionMax', 'buyFee', 'sellFee', 'slippage', 'cooldown', 'minHold', 'maxChg', 'gapMax', 'stopAtr', 'holdScore', 'minTech', 'maxUp5']) {
      if (!Number.isFinite(s[k]) || s[k] < 0) throw new Error(`Pengaturan ${k} tidak valid.`);
    }
    if (s.maxEquity > 100 || s.cautionEquity > s.maxEquity || s.badEquity > s.cautionEquity) {
      throw new Error('Porsi saham harus normal ≥ waspada ≥ buruk, maksimal 100%.');
    }
    if (!(s.band >= 0 && s.band < 100) || s.cap > 100 || s.riskPerTrade > s.portfolioRisk || s.portfolioRisk > 100 || s.slippage >= 100 || s.buyFee >= 100 || s.sellFee >= 100 || !Number.isInteger(s.lot) || !Number.isInteger(s.maxHold) || !Number.isInteger(s.cooldown) || !Number.isInteger(s.minHold) || !Number.isInteger(s.minN) || !Number.isInteger(s.maxN) || s.minN > s.maxN || s.minHold > s.maxHold || !(s.maxRng > 0)) {
      throw new Error('Batas bobot, risiko, biaya, atau waktu tidak valid.');
    }
    return s;
  }

  function trigger(b, p, gapOnly = false) {
    if (b.open <= p.stop) return { price: b.open, reason: 'STOP_GAP' };
    if (b.open >= p.target) return { price: b.open, reason: 'TARGET_GAP' };
    if (gapOnly) return null;
    const stop = b.low <= p.stop;
    const target = b.high >= p.target;
    if (stop) return { price: p.stop, reason: target ? 'STOP_AMBIGUOUS' : 'STOP' };
    if (target) return { price: p.target, reason: 'TARGET' };
    return null;
  }

  function createSimulation({ days, market, signalAt, benchmark = {}, first = 25, end = days.length - 1, config = {}, adjustments = [] }) {
    const cfg = settings(config);
    const buyFee = cfg.buyFee / 100;
    const sellFee = cfg.sellFee / 100;
    const slip = cfg.slippage / 100;
    const lot = cfg.lot;
    if (!Number.isInteger(first) || !Number.isInteger(end) || first < 0 || end < first || end >= days.length) {
      throw new Error('Rentang simulasi tidak valid.');
    }
    const positions = new Map();
    const manualByDate = new Map();
    const seen = new Set();
    for (const order of [...adjustments].sort((a, b) => String(a.created ?? '').localeCompare(String(b.created ?? '')) || String(a.id).localeCompare(String(b.id)))) {
      if (order.src !== 'manual' || order.status !== 'isi' || !order.id || seen.has(order.id)) continue;
      const date = order.fillDate || order.date;
      seen.add(order.id);
      if (!manualByDate.has(date)) manualByDate.set(date, []);
      manualByDate.get(date).push(order);
    }
    const modelPositions = () => Array.from(positions.values()).filter((p) => !p.manual);
    const lastExit = new Map();
    const points = [];
    const orders = [];
    const realizations = [];
    const completed = [];
    const skipped = [];
    const blocked = [];
    let cash = cfg.initial;
    let realized = 0;
    let fees = 0;
    let serial = 0;
    let cycleSerial = 0;
    let peak = cfg.initial;
    let problem = null;
    const baseBench = positive(benchmark[days[first]]) ? benchmark[days[first]] : null;
    const floor = (q) => Math.max(0, Math.floor((q + 1e-9) / lot) * lot);
    const stopNet = (p) => p.stop * (1 - slip) * (1 - sellFee);
    const bookRisk = (p) => p.manual ? 0 : Math.max(0, p.avgCost - stopNet(p)) * p.qty;

    function value(i, field = 'close') {
      let nav = cash;
      for (const p of positions.values()) {
        const v = bar(market, p.symbol, i)?.[field];
        if (!positive(v)) return null;
        nav += p.qty * v;
      }
      return nav;
    }

    function sell(p, qty, raw, rsn, i, signalDate) {
      qty = Math.min(p.qty, floor(qty));
      if (qty <= 0) return;
      if (!p.manual && cfg.limitRules !== false) {
        const b = bar(market, p.symbol, i);
        const prev = market[p.symbol]?.c?.[i - 1];
        const arb = arbPrice(prev, days[i]);
        if (arb && raw <= arb + 1e-9) {
          const atOpen = Math.abs(raw - b.open) < 1e-9;
          const cleared = atOpen && !cfg.arbStrict ? b.high > arb + 1e-9 : b.close > arb + 1e-9;
          if (!cleared) {
            blocked.push({ date: days[i], symbol: p.symbol, reason: rsn, price: arb });
            return;
          }
          raw = arb;
          if (!rsn.endsWith('_ARB')) rsn += '_ARB';
        }
      }
      const fill = p.manual ? raw : raw * (1 - slip);
      const gross = qty * fill;
      const fee = gross * sellFee;
      const cost = qty * p.avgCost;
      const proceeds = gross - fee;
      const pnl = proceeds - cost;
      const partial = qty < p.qty;
      cash += proceeds;
      fees += fee;
      realized += pnl;
      p.qty -= qty;
      p.cycle.pnl += pnl;
      p.cycle.cost += cost;
      p.cycle.sold += qty;
      const rec = {
        id: ++serial, cycleId: p.cycle.id, date: days[i], at: i, signalDate: signalDate || null,
        symbol: p.symbol, name: p.name, side: 'SELL', qty, lots: qty / lot, rawPrice: raw, price: fill,
        gross, fee, cashFlow: proceeds, cost, pnl, returnPct: (100 * pnl) / cost, reason: rsn, partial,
        entryDate: p.entryDate, entryPrice: p.avgEntry, avgCost: p.avgCost, stop: p.stop, target: p.target, age: i - p.entryAt,
      };
      orders.push(rec);
      realizations.push(rec);
      if (!p.qty) {
        completed.push({ ...p.cycle, exitDate: days[i], exitAt: i, age: i - p.entryAt, reason: rsn, returnPct: (100 * p.cycle.pnl) / p.cycle.cost });
        positions.delete(p.manual ? `manual:${p.symbol}` : p.symbol);
        if (!p.manual) lastExit.set(p.symbol, i);
      }
    }

    function buy(candidate, qty, raw, i, manual = false) {
      qty = floor(qty);
      if (qty <= 0) return;
      const fill = manual ? raw : raw * (1 + slip);
      const unit = fill * (1 + buyFee);
      qty = Math.min(qty, floor(cash / unit));
      if (qty <= 0) return;
      const gross = qty * fill;
      const fee = gross * buyFee;
      const cost = gross + fee;
      const key = manual ? `manual:${candidate.symbol}` : candidate.symbol;
      let p = positions.get(key);
      if (!p) {
        p = {
          symbol: candidate.symbol, name: candidate.name, qty: 0, avgEntry: 0, avgCost: 0, manual,
          entryDate: days[i], entryAt: i, signalDate: days[i - 1], stop: candidate.stop, target: candidate.target,
          holdLimit: cfg.ignoreHorizon ? cfg.maxHold : Math.min(cfg.maxHold, candidate.hold || cfg.maxHold),
          peak: raw, entryCount: candidate.count,
          cycle: { id: ++cycleSerial, symbol: candidate.symbol, name: candidate.name, entryDate: days[i], pnl: 0, cost: 0, sold: 0 },
        };
        positions.set(key, p);
      }
      p.avgEntry = (p.avgEntry * p.qty + gross) / (p.qty + qty);
      p.avgCost = (p.avgCost * p.qty + cost) / (p.qty + qty);
      p.qty += qty;
      cash -= cost;
      fees += fee;
      if (cash < 0 && cash > -1e-6) cash = 0;
      orders.push({
        id: ++serial, cycleId: p.cycle.id, date: days[i], at: i, signalDate: days[i - 1],
        symbol: p.symbol, name: p.name, side: 'BUY', qty, lots: qty / lot, rawPrice: raw, price: fill,
        gross, fee, cashFlow: -cost, pnl: null, reason: manual ? 'ORDER_DESK' : p.qty === qty ? 'ENTRY' : 'ADD',
        stop: p.stop, target: p.target, entryDate: p.entryDate,
      });
    }

    function snapshot(i) {
      const nav = value(i);
      if (nav == null) throw new Error('Harga valuasi posisi tidak tersedia.');
      const active = Array.from(positions.values()).map((p) => {
        const close = market[p.symbol].c[i];
        const cost = p.qty * p.avgCost;
        const marketValue = p.qty * close;
        return {
          ...p, cycle: { ...p.cycle }, close, cost, marketValue,
          weight: (100 * marketValue) / nav, unrealized: marketValue - cost,
          returnPct: 100 * (close / p.avgCost - 1), risk: bookRisk(p),
          riskPct: (100 * bookRisk(p)) / nav, age: i - p.entryAt,
          remaining: p.manual ? null : Math.max(0, p.holdLimit - (i - p.entryAt)),
          rr: p.manual ? null : (p.target - p.avgEntry) / (p.avgEntry - p.stop),
        };
      });
      const floating = active.reduce((a, p) => a + p.unrealized, 0);
      peak = Math.max(peak, nav);
      const reconciliation = cfg.initial + realized + floating - nav;
      if (Math.abs(reconciliation) > 1e-5) throw new Error(`Rekonsiliasi NAV gagal: ${reconciliation}`);
      if (cash < -1e-6) throw new Error('Kas menjadi negatif.');
      const b = benchmark[days[i]];
      const daily = orders.filter((t) => t.at === i);
      points.push({
        at: i, date: days[i], nav, value: (nav / cfg.initial) * 1000,
        totalReturn: 100 * (nav / cfg.initial - 1),
        benchmark: positive(b) && baseBench ? (1000 * b) / baseBench : null,
        cash, equity: (100 * (nav - cash)) / nav, realized, unrealized: floating,
        drawdown: 100 * (nav / peak - 1), n: active.length,
        risk: active.reduce((s, p) => s + p.riskPct, 0), fees,
        buyCount: daily.filter((t) => t.side === 'BUY').length,
        sellCount: daily.filter((t) => t.side === 'SELL').length, active,
      });
    }

    function applyAdjustments(i) {
      for (const order of manualByDate.get(days[i]) ?? []) {
        const symbol = order.s;
        const px = Number(order.fillPx);
        const qty = Number(order.fillLot) * lot;
        const position = positions.get(`manual:${symbol}`);
        const reject = (reason) => skipped.push({ date: days[i], symbol, reason: `Order Desk: ${reason}` });
        if (!positive(px) || !Number.isSafeInteger(qty) || qty <= 0 || !validBar(bar(market, symbol, i))) {
          reject('fill atau OHLC tidak valid');
        } else if (order.side === 'B' && qty * px * (1 + buyFee) <= cash + 1e-9) {
          buy({ symbol, name: market[symbol].n || symbol, stop: null, target: null }, qty, px, i, true);
        } else if (order.side === 'S' && position && qty <= position.qty) {
          sell(position, qty, px, 'ORDER_DESK', i, null);
        } else {
          reject('kas atau lot penyesuaian tidak cukup');
        }
      }
    }

    applyAdjustments(first);
    snapshot(first);
    function step(i) {
      const missing = Array.from(positions.values()).find((p) => !validBar(bar(market, p.symbol, i)))?.symbol;
      if (missing) {
        problem = { symbol: missing, date: days[i], reason: 'OHLC posisi aktif tidak lengkap' };
        return false;
      }
      const signalDate = days[i - 1];
      const signals = signalAt(i - 1) || [];
      const sum = signals.reduce((a, r) => a + (r.count > 0 ? r.count : 0), 0);
      const candidates = new Map();

      for (const p of modelPositions()) {
        const hit = trigger(bar(market, p.symbol, i), p, true);
        if (hit) sell(p, p.qty, hit.price, hit.reason, i, null);
      }
      for (const p of modelPositions()) {
        const member = signals.find((s) => s.symbol === p.symbol);
        let keep = !!member;
        if (!keep && cfg.mode === 'rank') {
          const x = picksEngine.ranking(i - 1, cfg).bySymbol.get(p.symbol);
          keep = i - p.entryAt < cfg.minHold || (!!x && x.score > 0 && x.pick != null && x.pick <= cfg.keepN);
          if (!keep) sell(p, p.qty, bar(market, p.symbol, i).open, 'RANK_EXIT', i, signalDate);
          else if (i - p.entryAt >= p.holdLimit && !member) sell(p, p.qty, bar(market, p.symbol, i).open, 'TIME_EXIT', i, signalDate);
          continue;
        }
        if (!keep && i - p.entryAt < cfg.minHold) keep = true;
        if (!keep && cfg.holdScore < cfg.minScore) {
          const u = picksEngine.universe(i - 1).byCode.get(p.symbol);
          keep = !!u && u.net >= cfg.holdScore;
        }
        if (!keep && cfg.holdTrend) {
          const t = picksEngine.tech(p.symbol, i - 1);
          keep = !!t && t.trend && t.macdUp && t.aboveMa5;
        }
        if (cfg.trail > 0) {
          const pc = market[p.symbol]?.c?.[i - 1];
          if (pc > 0) {
            p.peak = Math.max(p.peak || pc, pc);
            if (i - p.entryAt >= 1 && pc < p.peak * (1 - cfg.trail / 100)) {
              sell(p, p.qty, bar(market, p.symbol, i).open, 'TRAIL', i, signalDate);
              continue;
            }
          }
        }
        if (!keep) sell(p, p.qty, bar(market, p.symbol, i).open, 'CONSENSUS_EXIT', i, signalDate);
        else if (i - p.entryAt >= p.holdLimit && !(cfg.timeOnlyWeak && member)) sell(p, p.qty, bar(market, p.symbol, i).open, 'TIME_EXIT', i, signalDate);
      }

      const navOpen = value(i, 'open');
      if (!positive(navOpen)) throw new Error('NAV pembukaan tidak valid.');
      const reg = picksEngine.regime(i - 1, cfg);
      const pre = [];

      let heldOut = 0;
      if (cfg.capTotal !== false) {
        for (const p of positions.values()) {
          if (!p.manual && signals.some((x) => x.symbol === p.symbol)) continue;
          const px = bar(market, p.symbol, i)?.open;
          if (px > 0) heldOut += (100 * p.qty * px) / navOpen;
        }
      }

      for (const r of signals) {
        if (lastExit.has(r.symbol) && i <= lastExit.get(r.symbol) + cfg.cooldown) continue;
        const b = bar(market, r.symbol, i);
        if (!validBar(b)) { skipped.push({ date: days[i], symbol: r.symbol, reason: 'OHLC belum lengkap; order baru tidak diisi' }); continue; }
        const held = positions.get(r.symbol);
        const lv = r.defaultLevels;
        if (!held && !lv) continue;
        if (!held && (cfg.fsellSkip ?? 0) > 0) {
          const fp = picksEngine.foreignPct5(r.symbol, i - 1);
          if (fp != null && fp < -cfg.fsellSkip) {
            skipped.push({ date: days[i], symbol: r.symbol, reason: 'Asing jual besar 5 sesi' });
            continue;
          }
        }
        if (!held && cfg.sectorSkip > 0) {
          const sr = picksEngine.sectorRank(i - 1, cfg.sectorWin || 20);
          const x = sr.by.get(picksEngine.sectorOf(r.symbol));
          if (x && x.rank > sr.n - cfg.sectorSkip) {
            skipped.push({ date: days[i], symbol: r.symbol, reason: 'Sektor sedang paling lemah' });
            continue;
          }
        }
        if (!held && cfg.maxChg > 0 && (r.change >= cfg.maxChg || (r.row?.rngPct ?? 0) >= cfg.maxRng)) {
          skipped.push({ date: days[i], symbol: r.symbol, reason: 'Sudah naik/bergejolak terlalu jauh di hari sinyal' });
          continue;
        }
        if (!held && cfg.gapMax > 0 && r.price > 0 && b.open > r.price * (1 + cfg.gapMax / 100)) {
          skipped.push({ date: days[i], symbol: r.symbol, reason: `Gap pembukaan di atas ${cfg.gapMax}% dari penutupan sinyal` });
          continue;
        }

        let fx = b.open;
        if (!held && cfg.entryMode && cfg.entryMode !== 'open' && r.row) {
          const rc = r.row.c;
          const lo = r.row.ma5p > 0 && r.row.ma5 ? Math.min(r.row.ma5, rc) : rc * 0.99;
          const L = cfg.entryMode === 'closePctFb' ? rc * (1 - (cfg.entryPct || 2) / 100)
            : cfg.entryMode === 'openPctFb' ? b.open * (1 - (cfg.entryPct || 2) / 100)
            : cfg.entryMode === 'openPct' ? b.open * (1 - (cfg.entryPct || 1) / 100)
            : cfg.entryMode === 'dayLow' ? b.low
            : cfg.entryMode === 'low' ? lo
            : cfg.entryMode === 'mid' ? (lo + rc) / 2
            : cfg.entryMode === 'close' ? rc
            : rc * (1 - (cfg.entryPct || 1) / 100);
          if (cfg.entryMode !== 'openPct' && cfg.entryMode !== 'openPctFb' && b.open <= L) fx = b.open;
          else if (b.low <= L) fx = L;
          else if (cfg.entryMode === 'closePctFb' || cfg.entryMode === 'openPctFb') fx = b.close;
          else {
            skipped.push({ date: days[i], symbol: r.symbol, reason: 'Harga tidak turun ke area entry' });
            continue;
          }
        }

        if (cfg.limitRules !== false) {
          const prev = market[r.symbol]?.c?.[i - 1];
          const ara = araPrice(prev);
          if (ara && b.open >= ara - 1e-9 && b.high <= b.low + 1e-9) {
            skipped.push({ date: days[i], symbol: r.symbol, reason: 'ARA terkunci, antre beli tidak terisi' });
            continue;
          }
        }

        const atrStop = cfg.stopAtr > 0 && r.row?.atr > 0 ? fx * (1 - (cfg.stopAtr * r.row.atr) / 100) : null;
        const stop = held?.stop ?? Math.max(atrStop ?? lv.stop, cfg.maxStop > 0 ? fx * (1 - cfg.maxStop / 100) : 0);
        const target = held?.target ?? (atrStop ? fx + cfg.targetR * (fx - atrStop) : lv.target);
        const entry = fx * (1 + slip);
        if (!(positive(stop) && stop < entry && entry < target)) {
          if (!held) skipped.push({ date: days[i], symbol: r.symbol, reason: 'Harga pembukaan di luar rentang stop–target' });
          continue;
        }
        const rr = (target - entry) / (entry - stop);
        const full = Math.min(cfg.cap, sum > 0 ? (100 * r.count) / sum : 0);
        const costUnit = entry * (1 + buyFee);
        const riskUnit = Math.max(1e-9, (held?.avgCost ?? costUnit) - stop * (1 - slip) * (1 - sellFee));

        const sMult = picksEngine.sectorMult(r.symbol, i - 1, cfg.sectorTilt);
        const techScore = r.tech?.score ?? 0;
        const tierMult = cfg.tierFill === 'net'
          ? ((r.net ?? 0) >= 5 ? 1000 : (r.net ?? 0) >= 4 ? 30 : 1)
          : cfg.tierFill
            ? ({ 4: 1000, 3: 30 }[techScore] || 1)
            : cfg.techTilt > 0
              ? (1 - cfg.techTilt) + cfg.techTilt * (techScore / 4)
              : 1;
        const score = (r.screeners ?? r.count ?? 0) * (0.5 + 0.5 * Math.min(rr / 3, 1)) * sMult * tierMult;
        pre.push({ r, held, stop, target, rr, full, b, entry, fx, costUnit, riskUnit, score });
      }

      // Target porsi saham mengikuti kondisi pasar (normal 80%, buruk 40%), semua sinyal aktif ikut waterfill & rebalance
      const sl = picksEngine.slots(reg.level, cfg);
      const capNow = cfg.mode === 'rank' ? Math.min(cfg.cap, reg.exposure / Math.max(1, sl[0] || sl[1] || 1)) : cfg.cap;
      const fill = picksEngine.waterfill(pre.map((x) => x.score), Math.max(0, reg.exposure - heldOut), capNow);

      pre.forEach((x, k) => {
        const weight = fill[k];
        const qty = Math.min(floor((navOpen * weight) / 100 / x.entry), floor((navOpen * cfg.riskPerTrade) / 100 / x.riskUnit));
        candidates.set(x.r.symbol, { ...x.r, stop: x.stop, target: x.target, rr: x.rr, full: x.full, weight, qty, b: x.b, fx: x.fx, entry: x.entry, costUnit: x.costUnit, regime: reg.level });
      });

      for (const p of modelPositions()) {
        const t = candidates.get(p.symbol);
        if (!t) continue;
        const overRisk = bookRisk(p) > (navOpen * cfg.riskPerTrade) / 100 + 1e-6;
        if (t.qty < p.qty && (overRisk || p.qty > t.qty * (1 + cfg.band / 100))) {
          const targetByRisk = (navOpen * cfg.riskPerTrade) / 100;
          const rsn = bookRisk(p) > targetByRisk + 1e-6 ? 'RISK_REDUCE' : 'REBALANCE';
          sell(p, p.qty - t.qty, t.b.open, rsn, i, signalDate);
        }
      }

      let riskExcess = Array.from(positions.values()).reduce((s, p) => s + bookRisk(p), 0) - (navOpen * cfg.portfolioRisk) / 100;
      if (riskExcess > 1e-7) {
        const lowPriority = modelPositions().sort((a, b) => (candidates.get(a.symbol)?.count || 0) - (candidates.get(b.symbol)?.count || 0) || a.symbol.localeCompare(b.symbol));
        for (const p of lowPriority) {
          if (riskExcess <= 1e-7) break;
          const unit = Math.max(0, p.avgCost - stopNet(p));
          if (unit <= 0) continue;
          const qty = Math.min(p.qty, Math.ceil(riskExcess / unit / lot) * lot);
          sell(p, qty, bar(market, p.symbol, i).open, 'RISK_REDUCE', i, signalDate);
          riskExcess -= qty * unit;
        }
      }

      for (const c of candidates.values()) {
        if (lastExit.has(c.symbol) && i <= lastExit.get(c.symbol) + cfg.cooldown) continue;
        const held = positions.get(c.symbol);
        const desired = c.qty - (held?.qty || 0);
        if (desired <= 0) continue;
        if (held && desired < (c.qty * cfg.band) / 100) continue;
        const currentRisk = held ? bookRisk(held) : 0;
        const poolRisk = Array.from(positions.values()).reduce((s, p) => s + bookRisk(p), 0);
        const newRisk = Math.max(1e-9, c.costUnit - c.stop * (1 - slip) * (1 - sellFee));
        const allowance = Math.min((navOpen * cfg.riskPerTrade) / 100 - currentRisk, (navOpen * cfg.portfolioRisk) / 100 - poolRisk);
        const qty = Math.min(desired, floor(Math.max(0, allowance) / newRisk), floor(cash / c.costUnit));
        buy(c, qty, c.fx ?? c.b.open, i);
      }

      for (const p of modelPositions()) {
        const hit = trigger(bar(market, p.symbol, i), p, false);
        if (hit) sell(p, p.qty, hit.price, hit.reason, i, null);
      }
      applyAdjustments(i);
      snapshot(i);
      return true;
    }

    function finish() {
      const last = points.at(-1);
      const gains = completed.reduce((s, c) => s + Math.max(c.pnl, 0), 0);
      const losses = -completed.reduce((s, c) => s + Math.min(c.pnl, 0), 0);
      return {
        config: cfg, points, orders, realizations, completed, skipped, blocked, complete: last.at === end, problem,
        first: days[first], asOf: last.date, active: last.active, cash: last.cash, nav: last.nav,
        realized: last.realized, unrealized: last.unrealized, fees: last.fees, totalReturn: last.totalReturn,
        maxDrawdown: Math.min(...points.map((p) => p.drawdown)),
        winRate: completed.length ? (100 * completed.filter((c) => c.pnl > 0).length) / completed.length : null,
        profitFactor: losses > 0 ? gains / losses : null,
        risk: last.risk,
      };
    }

    return { first, end, step, finish };
  }

  function simulate(opts) {
    const sim = createSimulation(opts);
    for (let i = sim.first + 1; i <= sim.end; i++) {
      if (!sim.step(i)) break;
    }
    return sim.finish();
  }

  async function simulateAsync(opts, { onProgress = null, shouldAbort = null } = {}) {
    const sim = createSimulation(opts);
    const total = Math.max(1, sim.end - sim.first);
    let sliceStart = performance.now();
    for (let i = sim.first + 1; i <= sim.end; i++) {
      if (shouldAbort && shouldAbort()) return null;
      if (!sim.step(i)) break;
      if (performance.now() - sliceStart >= 14) {
        if (onProgress) onProgress(i - sim.first, total);
        await new Promise((r) => setTimeout(r, 0));
        sliceStart = performance.now();
      }
    }
    if (onProgress) onProgress(total, total);
    return sim.finish();
  }

  function run(end, config = {}, adjustments = []) {
    const cfg = settings(config);
    const benchmark = Object.fromEntries((BENCH?.ihsg?.d || []).map((d, i) => [d, BENCH.ihsg.c[i]]));
    return simulate({
      days: UNI.days,
      market: executionMarket(),
      signalAt: (at) => (cfg.mode === 'rank' ? picksEngine.rankPicks(at, cfg) : picksEngine.candidates(at, cfg)),
      benchmark,
      first: 25,
      end,
      config: cfg,
      adjustments,
    });
  }

  async function runAsync(end, config = {}, callbacks = {}) {
    const cfg = settings(config);
    const benchmark = Object.fromEntries((BENCH?.ihsg?.d || []).map((d, i) => [d, BENCH.ihsg.c[i]]));
    return simulateAsync({
      days: UNI.days,
      market: executionMarket(),
      signalAt: (at) => (cfg.mode === 'rank' ? picksEngine.rankPicks(at, cfg) : picksEngine.candidates(at, cfg)),
      benchmark,
      first: 25,
      end,
      config: cfg,
    }, callbacks);
  }

  return {
    DEFAULTS, settings, simulate, simulateAsync, run, runAsync, trigger, validBar,
    repairMetadata: { count: REPAIRS.length, source: 'Avenir Research ID · stock_prices', upstream: 'yfinance', checked: UNI.days.at(-1) || '' },
  };
}

export const AvenirPicksChart = (() => {
  const controllers = new WeakMap();
  const hiddenMap = new WeakMap();
  let serial = 0;
  const fmt = (n, d = 2) => (n == null || !Number.isFinite(+n) ? '—' : Number(n).toLocaleString('id-ID', { minimumFractionDigits: d, maximumFractionDigits: d }));
  const dateLabel = (d) => new Date(`${d}T00:00:00`).toLocaleDateString('id-ID', { day: 'numeric', month: 'short' });
  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

  function spark(points, key = 'close', color = '#6cdb9a') {
    const vals = points.map((p) => p[key]).filter((v) => v != null && Number.isFinite(v));
    if (vals.length < 2) return '<span class="ap-muted">Belum cukup data</span>';
    const min = Math.min(...vals);
    const max = Math.max(...vals);
    const span = max - min || Math.max(1, Math.abs(min) * 0.01);
    const x = (i) => 2 + (116 * i) / Math.max(1, points.length - 1);
    const y = (v) => 29 - (24 * (v - min)) / span;
    let path = '';
    let connected = false;
    points.forEach((p, i) => {
      const v = p[key];
      if (v == null || !Number.isFinite(v)) { connected = false; return; }
      path += (connected ? 'L' : 'M') + x(i).toFixed(2) + ',' + y(v).toFixed(2);
      connected = true;
    });
    return `<svg viewBox="0 0 120 34" width="120" height="34" aria-hidden="true"><path d="${path}" fill="none" stroke="${color}" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" vector-effect="non-scaling-stroke"/></svg>`;
  }

  function curve(coords) {
    if (!coords.length) return '';
    if (coords.length === 1) return `M${coords[0].join(',')}`;
    const slopes = coords.slice(1).map((p, i) => (p[1] - coords[i][1]) / (p[0] - coords[i][0]));
    const m = coords.map((p, i) => (i === 0 ? slopes[0] : i === coords.length - 1 ? slopes.at(-1) : slopes[i - 1] * slopes[i] <= 0 ? 0 : 2 / (1 / slopes[i - 1] + 1 / slopes[i])));
    for (let i = 0; i < slopes.length; i++) {
      if (Math.abs(slopes[i]) < 1e-10) { m[i] = 0; m[i + 1] = 0; continue; }
      const a = m[i] / slopes[i];
      const b = m[i + 1] / slopes[i];
      const r = a * a + b * b;
      if (r > 9) { const t = 3 / Math.sqrt(r); m[i] = t * a * slopes[i]; m[i + 1] = t * b * slopes[i]; }
    }
    let d = `M${coords[0].join(',')}`;
    for (let i = 0; i < coords.length - 1; i++) {
      const a = coords[i];
      const b = coords[i + 1];
      const dx = (b[0] - a[0]) / 3;
      d += `C${[a[0] + dx, a[1] + m[i] * dx, b[0] - dx, b[1] - m[i + 1] * dx, b[0], b[1]].map((v) => v.toFixed(2)).join(',')}`;
    }
    return d;
  }

  function seriesPath(points, key, x, y) {
    const segments = [];
    let run = [];
    for (let i = 0; i < points.length; i++) {
      const v = points[i][key];
      if (v == null || !Number.isFinite(v)) {
        if (run.length) segments.push(run);
        run = [];
      } else run.push([x(i), y(v)]);
    }
    if (run.length) segments.push(run);
    return segments.map(curve).join('');
  }

  function mount(host, config) {
    if (!host) return null;
    controllers.get(host)?.destroy();
    const uid = `apc${++serial}`;
    const points = config.points || [];
    const series = config.series || [];
    let observer = null;
    let active = null;
    let pinned = false;
    let lastW = 0;
    let W = 0;
    let firstDraw = true;
    const good = (v) => v != null && Number.isFinite(v);
    const format = (v) => fmt(v, config.decimals ?? 2) + (config.percent ? '%' : config.suffix || '');
    const signed = (v) => (good(v) ? (v > 0 ? '+' : '') + format(v) : '—');
    const hidden = hiddenMap.get(host) || new Set();
    hiddenMap.set(host, hidden);
    if (!points.length || !points.some((p) => series.some((s) => good(p[s.key])))) {
      host.innerHTML = '<div class="ap-empty">Belum ada data untuk periode ini.</div>';
      return null;
    }
    host.innerHTML = `<div class="apx-read"><button type="button" class="apx-date" title="Kembali ke penutupan terakhir"></button><div class="apx-chips"></div><div class="apx-detail"></div></div><div class="apx-plot"><svg class="ap-chart-svg" role="group" aria-label="${esc(config.label || 'Grafik harian')}"></svg></div><div class="apx-hint">Geser jari / kursor di grafik untuk melihat nilai harian · ketuk label untuk menyembunyikan garis</div><div class="ap-sr-only" aria-live="polite"></div>`;
    const svg = host.querySelector('svg');
    const read = host.querySelector('.apx-read');
    const dateEl = host.querySelector('.apx-date');
    const chips = host.querySelector('.apx-chips');
    const detail = host.querySelector('.apx-detail');
    const live = host.querySelector('.ap-sr-only');
    let H; let L; let R; let T; let B; let PW; let PH; let yMin; let yMax; let x; let y; let cross; let dots; let bubble;
    const vis = () => series.filter((s) => !hidden.has(s.key));
    function chipHTML(p) {
      return series.map((s) => {
        const v = p[s.key];
        const off = hidden.has(s.key);
        return `<button type="button" class="apx-chip${off ? ' off' : ''}" data-key="${esc(s.key)}" aria-pressed="${!off}"><i style="background:${s.color}"></i><span>${esc(s.name)}</span><b class="${config.percent || config.suffix ? (good(v) ? (v >= 0 ? 'up' : 'dn') : '') : ''}">${config.percent ? signed(v) : good(v) ? format(v) : '—'}</b></button>`;
      }).join('');
    }
    chips.addEventListener('click', (ev) => {
      const b = ev.target.closest('.apx-chip');
      if (!b) return;
      const k = b.dataset.key;
      if (hidden.has(k)) hidden.delete(k);
      else if (vis().length > 1) hidden.add(k);
      draw();
    });
    dateEl.addEventListener('click', () => { pinned = false; show(points.length - 1, false, true); });

    function readout(i, isLast) {
      const p = points[i];
      dateEl.innerHTML = `<span>${isLast ? 'Close terakhir' : 'Dipilih'}</span>${esc(new Date(`${p.date}T00:00:00`).toLocaleDateString('id-ID', { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric' }))}${isLast ? '' : ' <em>↺</em>'}`;
      chips.innerHTML = chipHTML(p);
      detail.textContent = config.detail ? config.detail(p) : '';
      read.classList.toggle('scrub', !isLast);
    }
    function reset() { active = null; pinned = false; dots?.setAttribute('opacity', '0'); readout(points.length - 1, true); }
    function show(index, announce, quiet) {
      active = Math.max(0, Math.min(points.length - 1, index));
      const p = points[active];
      const xx = x(active);
      const S = vis();
      if (quiet && active === points.length - 1) { reset(); return; }
      cross.setAttribute('x1', xx);
      cross.setAttribute('x2', xx);
      dots.setAttribute('opacity', '1');
      for (const d of dots.querySelectorAll('circle')) {
        const v = p[d.dataset.key];
        d.setAttribute('opacity', good(v) ? '1' : '0');
        if (good(v)) { d.setAttribute('cx', xx); d.setAttribute('cy', y(v)); }
      }
      const mv = p[S[0].key];
      if (good(mv)) {
        const t = bubble.querySelector('text');
        const r = bubble.querySelector('rect');
        const txt = config.percent ? signed(mv) : format(mv);
        t.textContent = txt;
        const w = txt.length * 6.6 + 14;
        const bx = Math.max(L, Math.min(L + PW - w, xx - w / 2));
        const by = Math.max(0, y(mv) - 30);
        r.setAttribute('x', bx);
        r.setAttribute('y', by);
        r.setAttribute('width', w);
        t.setAttribute('x', bx + w / 2);
        t.setAttribute('y', by + 14);
        bubble.setAttribute('opacity', '1');
      } else bubble.setAttribute('opacity', '0');
      readout(active, active === points.length - 1 && !pinned);
      const hit = svg.querySelector('.ap-plot-hit');
      hit.setAttribute('aria-valuenow', active);
      const txt = `${p.date}; ${S.map((s) => `${s.name} ${format(p[s.key])}`).join('; ')}`;
      hit.setAttribute('aria-valuetext', txt);
      if (announce) live.textContent = txt;
    }

    function draw() {
      W = Math.max(280, Math.floor(host.clientWidth || 780));
      const mob = W < 600;
      H = mob ? 260 : config.height || 320;
      L = 4; R = mob ? 50 : 66; T = 14; B = 28;
      PW = W - L - R; PH = H - T - B;
      const S = vis();
      const all = points.flatMap((p) => S.map((s) => p[s.key])).filter(good);
      let mn = Math.min(...all, config.percent ? 0 : Infinity);
      let mx = Math.max(...all, config.percent ? 0 : -Infinity);
      if (!Number.isFinite(mn)) { mn = Math.min(...all); mx = Math.max(...all); }
      const pad = Math.max((mx - mn) * 0.1, config.percent ? 0.5 : Math.abs(mx) * 0.004 || 1);
      mn -= pad; mx += pad;
      const desired = (mx - mn) / (mob ? 4 : 5);
      const power = 10 ** Math.floor(Math.log10(desired || 1));
      const factor = desired / power;
      const step = ([1, 2, 2.5, 5, 10].find((f) => f >= factor) || 10) * power;
      yMin = Math.floor(mn / step) * step;
      yMax = Math.ceil(mx / step) * step;
      x = (i) => L + (points.length > 1 ? (PW * i) / (points.length - 1) : PW / 2);
      y = (v) => T + (PH * (yMax - v)) / (yMax - yMin);
      const grid = [];
      for (let v = yMin; v <= yMax + step * 0.01; v += step) grid.push(+v.toFixed(10));
      const xCount = Math.min(points.length, mob ? 4 : 6);
      const ids = Array.from({ length: xCount }, (_, i) => Math.round(((points.length - 1) * i) / Math.max(1, xCount - 1))).filter((v, i, a) => a.indexOf(v) === i);
      const pathOf = (s) => (s.smooth === false
        ? points.map((p, i) => { const v = p[s.key]; return !good(v) ? '' : (i === 0 || !good(points[i - 1][s.key]) ? 'M' : 'L') + x(i).toFixed(2) + ',' + y(v).toFixed(2); }).join('')
        : seriesPath(points, s.key, x, y));
      const main = S[0];
      const mainPath = pathOf(main);
      const base = config.fillZero || config.percent ? Math.max(T, Math.min(T + PH, y(0))) : T + PH;
      const area = config.area && points.every((p) => good(p[main.key])) ? `${mainPath}L${x(points.length - 1)},${base}L${x(0)},${base}Z` : '';
      const ends = S.map((s) => {
        let i = points.length - 1;
        while (i > 0 && !good(points[i][s.key])) i--;
        const v = points[i][s.key];
        return good(v) ? { s, v, yy: y(v) } : null;
      }).filter(Boolean).sort((a, b) => a.yy - b.yy);
      for (let k = 1; k < ends.length; k++) if (ends[k].yy - ends[k - 1].yy < 19) ends[k].yy = ends[k - 1].yy + 19;
      const over = ends.at(-1)?.yy > T + PH ? ends.at(-1).yy - (T + PH) : 0;
      ends.forEach((e) => { e.yy -= over; });
      const ylab = grid.filter((v) => !ends.some((e) => Math.abs(e.yy - y(v)) < 14) || (Math.abs(v) < step * 0.01 && config.percent));
      svg.setAttribute('viewBox', `0 0 ${W} ${H}`);
      svg.setAttribute('width', W);
      svg.setAttribute('height', H);
      const fs = mob ? 10.5 : 11.5;
      svg.innerHTML =
        `<defs><linearGradient id="${uid}fill" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="${main.color}" stop-opacity=".28"/><stop offset=".7" stop-color="${main.color}" stop-opacity=".04"/><stop offset="1" stop-color="${main.color}" stop-opacity="0"/></linearGradient><clipPath id="${uid}clip"><rect x="${L - 4}" y="${T - 6}" width="${PW + 8}" height="${PH + 12}"/></clipPath></defs>` +
        grid.map((v) => { const z = Math.abs(v) < step * 0.01 && (config.percent || config.fillZero); return `<line x1="${L}" x2="${L + PW}" y1="${y(v)}" y2="${y(v)}" stroke="${z ? '#4a4a45' : '#1f1f1f'}" stroke-dasharray="${z ? '4 4' : '0'}"/>`; }).join('') +
        ylab.map((v) => { const zc = ends.some((e) => Math.abs(e.yy - y(v)) < 14); return `<text x="${zc ? L + 4 : W - 4}" y="${y(v) + (zc ? -5 : 4)}" text-anchor="${zc ? 'start' : 'end'}" fill="#6f6f6a" font-family="Arial,sans-serif" font-size="${fs}">${fmt(v, step < 1 ? 1 : 0)}${config.percent ? '%' : ''}</text>`; }).join('') +
        ids.map((i, k) => `<line x1="${x(i)}" x2="${x(i)}" y1="${T + PH}" y2="${T + PH + 4}" stroke="#383838"/><text x="${x(i)}" y="${H - 6}" text-anchor="${k === 0 ? 'start' : k === ids.length - 1 ? 'end' : 'middle'}" fill="#7C7C76" font-family="Arial,sans-serif" font-size="${fs}">${esc(dateLabel(points[i].date))}</text>`).join('') +
        `<g clip-path="url(#${uid}clip)">${area ? `<path class="apx-area" d="${area}" fill="url(#${uid}fill)"/>` : ''}` +
        S.slice().reverse().map((s) => `<path class="apx-line${s === main ? ' main' : ''}" d="${s === main ? mainPath : pathOf(s)}" ${s === main ? 'pathLength="1"' : ''} fill="none" stroke="${s.color}" stroke-width="${s === main ? (mob ? 1.6 : 1.8) : s.width ? Math.min(s.width, 1.2) : 1.1}" ${s.dash ? `stroke-dasharray="${typeof s.dash === 'string' ? s.dash : '5 5'}"` : ''} ${s === main ? '' : 'opacity=".85"'} stroke-linejoin="round" stroke-linecap="round"/>`).join('') +
        ends.map((e) => `<circle cx="${x(points.length - 1)}" cy="${y(e.v)}" r="2.6" fill="${e.s.color}" stroke="#151515" stroke-width="1.2"/>`).join('') +
        `</g>` +
        ends.map((e) => `<g class="apx-end"><rect x="${L + PW + 4}" y="${e.yy - 9}" width="${R - 6}" height="18" rx="5" fill="${e.s.color}" fill-opacity=".16" stroke="${e.s.color}" stroke-opacity=".5"/><text x="${L + PW + 4 + (R - 6) / 2}" y="${e.yy + 4}" text-anchor="middle" fill="${e.s.color}" font-family="Arial,sans-serif" font-weight="700" font-size="${mob ? 10 : 11}">${config.percent ? (e.v > 0 ? '+' : '') + fmt(e.v, Math.abs(e.v) >= 100 ? 0 : 1) + '%' : fmt(e.v, config.decimals ?? 1)}</text></g>`).join('') +
        `<g class="ap-chart-focus" opacity="0"><line class="ap-cross" x1="0" x2="0" y1="${T}" y2="${T + PH}" stroke="#8E8E88" stroke-width="1"/>${S.map((s) => `<circle data-key="${esc(s.key)}" r="${s === main ? 3.6 : 3}" fill="${s.color}" stroke="#0A0A0A" stroke-width="1.4"/>`).join('')}<g class="apx-bubble"><rect rx="5" height="20" fill="#EAEAE7"/><text font-family="Arial,sans-serif" font-size="11" font-weight="700" fill="#0A0A0A" text-anchor="middle"></text></g></g>` +
        `<rect class="ap-plot-hit" tabindex="0" role="slider" aria-label="Tanggal grafik; gunakan panah kiri atau kanan" aria-valuemin="0" aria-valuemax="${points.length - 1}" x="0" y="0" width="${L + PW + 2}" height="${H}" fill="transparent"/>`;
      if (firstDraw) { svg.classList.add('apx-anim'); setTimeout(() => svg.classList.remove('apx-anim'), 900); firstDraw = false; }
      const hit = svg.querySelector('.ap-plot-hit');
      cross = svg.querySelector('.ap-cross');
      dots = svg.querySelector('.ap-chart-focus');
      bubble = svg.querySelector('.apx-bubble');
      const idxAt = (ev) => { const box = svg.getBoundingClientRect(); const sx = ((ev.clientX - box.left) / box.width) * W; return Math.round(((sx - L) / PW) * (points.length - 1)); };
      let dragging = false;
      hit.addEventListener('pointerdown', (ev) => { dragging = true; pinned = ev.pointerType !== 'mouse'; try { hit.setPointerCapture(ev.pointerId); } catch {} show(idxAt(ev), false); });
      hit.addEventListener('pointermove', (ev) => { if (ev.pointerType === 'mouse' || dragging) show(idxAt(ev), false); });
      const endFn = () => { dragging = false; };
      hit.addEventListener('pointerup', endFn);
      hit.addEventListener('pointercancel', endFn);
      hit.addEventListener('pointerleave', (ev) => { if (ev.pointerType === 'mouse' && !pinned) reset(); });
      hit.addEventListener('keydown', (ev) => {
        let n = active ?? points.length - 1;
        if (ev.key === 'ArrowLeft') n--;
        else if (ev.key === 'ArrowRight') n++;
        else if (ev.key === 'Home') n = 0;
        else if (ev.key === 'End') n = points.length - 1;
        else if (ev.key === 'Escape') { reset(); return; }
        else return;
        ev.preventDefault();
        show(n, true);
      });
      if (active != null && active !== points.length - 1) show(active, false);
      else reset();
    }

    draw();
    if (window.ResizeObserver) {
      observer = new ResizeObserver((entries) => {
        const w = Math.floor(entries[0].contentRect.width);
        if (w !== lastW && Math.abs(w - W) > 2) { lastW = w; draw(); }
      });
      observer.observe(host);
    }
    const controller = { destroy() { observer?.disconnect(); host.innerHTML = ''; }, show: (i, a) => { pinned = true; show(i, a); } };
    controllers.set(host, controller);
    return controller;
  }

  return { mount, spark, clear: (host) => controllers.get(host)?.destroy(), _show: (host, i) => controllers.get(host)?.show(i, false) };
})();

