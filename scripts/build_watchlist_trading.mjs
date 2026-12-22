#!/usr/bin/env node
/**
 * build_watchlist_trading.mjs
 * Bangun Tab Trading /desk-brief/watchlist sesuai PRD Watchlist · Tab Trading (24 Nov 2026).
 * Sumber kebenaran tunggal: resources/js/Composables/Watchlist/avenirScreenerDefinitions.js
 * (definisi screener sama persis dengan yang dipakai Order Desk / Avenir Picks).
 *
 * Input : storage/app/uni_dynamic.json (dibangun dari stock_prices oleh watchlist:calculate)
 * Output: storage/app/watchlist_latest.json (fundamental_sections lama dipertahankan untuk Tab Investing)
 */
import fs from 'node:fs';
import { createHash } from 'node:crypto';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const ROOT = path.resolve(__dirname, '..');
globalThis.window = globalThis.window || { AMBANG_NILAI: 1e9 };

const defs = await import(path.join(ROOT, 'resources/js/Composables/Watchlist/avenirScreenerDefinitions.js'));
const { SECTIONS, dayRows, levels, KONS_RNG, CABUT_HARI } = defs;

const UNI_PATH = process.argv[2] || path.join(ROOT, 'storage/app/uni_dynamic.json');
const OUT_PATH = process.argv[3] || path.join(ROOT, 'storage/app/watchlist_latest.json');
const HISTORY_DAYS = 30;
const TOP_N = 10;
const LONG_MAX = 12;

if (!fs.existsSync(UNI_PATH)) {
  console.error(`[watchlist] _UNI tidak ditemukan: ${UNI_PATH}`);
  process.exit(1);
}
const UNI = JSON.parse(fs.readFileSync(UNI_PATH, 'utf8'));
const DAYS = UNI.days || [];
const N = DAYS.length;
if (N < 25) {
  console.error('[watchlist] Riwayat _UNI kurang dari 25 sesi.');
  process.exit(1);
}

const ACTIVE_SECTIONS = SECTIONS.filter((S) => S.id !== 'baru');
const NET_SECTIONS = ACTIVE_SECTIONS.filter((S) => S.id !== 'senyap');
const slug = (s) => s.toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_|_$/g, '');
const r1 = (v, d = 1) => (v == null || !Number.isFinite(v) ? null : Number(v.toFixed(d)));

const COLS_BY_MECH = {
  'Koreksi ringan': ['r5', 'ma20p', 'volTr10'],
  'Ukuran transaksi': ['volr', 'freqr', 'rng10'],
  Breakout: ['chg', 'rng10', 'volr'],
  'Aliran dana': ['bidof', 'fnet5', 'turn'],
  'Kejenuhan jual': ['r5', 'freqTr', 'fnet5'],
  'Akumulasi asing': ['fnet5', 'bidof', 'dHi'],
  Konsolidasi: ['chg', 'rngPct', 'dHi'],
  'Peluang naik': ['chg', 'atr', 'clsPos'],
  Retracement: ['ma5p', 'ext5', 'clsPos'],
  Momentum: ['ma20p', 'rng10', 'dLo'],
  Pembalikan: ['ma20p', 'dLo', 'clsPos'],
  Peringatan: ['chg', 'volr', 'clsPos'],
  'Perubahan tren': ['chg', 'ma20p', 'volr20'],
  Volume: ['volr20', 'freqr', 'dLo'],
  'Order book': ['volTr10', 'bidof', 'boSlope'],
  'Rentang sempit, tekanan beli': ['rngPct', 'bidof', 'chg'],
  'Tembus EMA20 lewat transaksi besar': ['chg', 'volr20', 'ma20p'],
};
const colsOf = (F) => ['chg', ...(COLS_BY_MECH[F.mech] || ['ma5p', 'ma20p', 'volr20']).filter((c) => c !== 'chg')].slice(0, 4);

const rowCache = new Map();
function rowsAt(i) {
  if (!rowCache.has(i)) rowCache.set(i, i >= 21 ? dayRows(UNI, i) : []);
  return rowCache.get(i);
}

function hitsAt(i) {
  const rows = rowsAt(i);
  const hits = {};
  ACTIVE_SECTIONS.forEach((S) => S.items.forEach((F) => {
    hits[F.n] = rows.filter((r) => { try { return !!F.f(r); } catch { return false; } })
      .sort((a, b) => b.val - a.val)
      .slice(0, TOP_N);
  }));
  return hits;
}

function netAtIdx(i, hits) {
  const net = {};
  const pos = {};
  const warn = {};
  NET_SECTIONS.forEach((S) => S.items.forEach((F) => {
    (hits[F.n] || []).forEach((r) => {
      const isWarn = S.badge === 'hindari';
      net[r.t] = (net[r.t] || 0) + (isWarn ? -1 : 1);
      if (isWarn) (warn[r.t] = warn[r.t] || []).push(F.n);
      else (pos[r.t] = pos[r.t] || []).push(F.n);
    });
  }));
  return { net, pos, warn };
}

const closeOf = (t, i) => { const e = UNI.e[t]; return e && e.c[i] > 0 ? e.c[i] : null; };
const openOf = (t, i) => { const e = UNI.e[t]; return e && e.o && e.o[i] > 0 ? e.o[i] : closeOf(t, i); };
const retPct = (a, b) => (a > 0 && b > 0 ? (b / a - 1) * 100 : null);

function stockOut(r, i, extra = {}) {
  const nextC = i + 1 < N ? closeOf(r.t, i + 1) : null;
  const lastC = closeOf(r.t, N - 1);
  const sym = r.t.toUpperCase();
  return {
    symbol: sym,
    name: r.n || sym,
    logo_url: `https://assets.stockbit.com/logos/companies/${sym}.png`,
    close: r.c,
    price: r.c,
    o: r.o,
    h: r.h,
    l: r.l,
    lo: r.lo,
    hi: r.hi,
    chg_1d: r1(r.chg, 2),
    chg: r1(r.chg, 2),
    ma5p: r1(r.ma5p, 2),
    dist_ma5: r1(r.ma5p, 2),
    ma20p: r1(r.ma20p, 2),
    dist_ma20: r1(r.ma20p, 2),
    ma5: r1(r.ma5, 2),
    ma10: r1(r.ma10, 2),
    ma20: r1(r.ma20, 2),
    volr: r1(r.volr),
    volr20: r1(r.volr20),
    vol_ratio_20: r1(r.volr20),
    freqr: r1(r.freqr),
    freqTr: r1(r.freqTr, 2),
    bidof: r1(r.bidof),
    bid_offer: r1(r.bidof),
    volTr10: r1(r.volTr10),
    boSlope: r1(r.boSlope, 2),
    fnet5: r1(r.fnet5),
    foreign_5d: r1(r.fnet5),
    turn: r1(r.turn, 2),
    turnover: r1(r.turn, 2),
    mcapT: r1(r.mcapT, 2),
    mcap_t: r1(r.mcapT, 2),
    clsPos: r1(r.clsPos, 0),
    close_pos: r1(r.clsPos, 0),
    cls_pos: r1(r.clsPos, 0),
    atr: r1(r.atr),
    rng10: r1(r.rng10),
    rngPct: r1(r.rngPct),
    dLo: r1(r.dLo),
    dHi: r1(r.dHi),
    dHi10: r1(r.dHi10),
    gap: r1(r.gap),
    ext5: r1(r.ext5),
    brkH3: !!r.brkH3,
    brkL3: !!r.brkL3,
    r5: r1(r.r5),
    r5_pct: r1(r.r5),
    r3: r1(r.r3),
    value: r.val,
    high_20d: r.hi,
    low_20d: r.lo,
    trade_date: DAYS[i],
    outcome_next: i + 1 < N ? r1(retPct(r.c, nextC)) : null,
    outcome_now: i < N - 1 ? r1(retPct(r.c, lastC)) : null,
    ...extra,
  };
}

// Pelacakan masuk konsensus: entri = open sesi berikut setelah pertama kali NET >= 3
const NET_HIST = new Map();
function netCached(i) {
  if (!NET_HIST.has(i)) {
    const hits = hitsAt(i);
    NET_HIST.set(i, { hits, ...netAtIdx(i, hits) });
  }
  return NET_HIST.get(i);
}

function entryInfo(t, i) {
  let k = i;
  while (k - 1 >= 21 && (netCached(k - 1).net[t] || 0) >= 3 && i - k < 40) k--;
  const signalIdx = k;
  const entryIdx = signalIdx + 1;
  const pending = entryIdx > i;
  const entryPx = pending ? null : openOf(t, entryIdx);
  return {
    signalDate: DAYS[signalIdx],
    entryDate: pending ? null : DAYS[entryIdx],
    entryPx,
    days: pending ? 0 : i - entryIdx,
    ret: entryPx ? retPct(entryPx, closeOf(t, i)) : null,
    pending,
  };
}

function buildConsensus(i, NETI) {
  const rows = rowsAt(i);
  const byT = new Map(rows.map((r) => [r.t, r]));
  const active4 = [];
  const active3 = [];
  const removed = [];
  Object.keys(NETI.net).forEach((t) => {
    const net = NETI.net[t];
    const r = byT.get(t);
    if (!r || net < 3) return;
    if (!(r.rngPct != null && r.rngPct < KONS_RNG)) return;
    if (Math.abs(r.chg) >= KONS_RNG) return;
    const en = entryInfo(t, i);
    const sym = t.toUpperCase();
    const card = {
      symbol: sym,
      name: r.n || sym,
      logo_url: `https://assets.stockbit.com/logos/companies/${sym}.png`,
      close: r.c,
      chg_1d: r1(r.chg, 2),
      net_score: net,
      signal_date: en.signalDate,
      entry_date: en.entryDate,
      entry_price: en.entryPx ? r1(en.entryPx, 0) : null,
      entry_pending: en.pending,
      entry_days: en.days,
      entry_ret: en.ret != null ? r1(en.ret, 2) : null,
      matched_screeners: NETI.pos[t] || [],
      warning_screeners: NETI.warn[t] || [],
      warning_count: (NETI.warn[t] || []).length,
      levels: (() => {
        const lv = levels(r);
        if (!lv) return null;
        return {
          dari: Math.round(lv.dari), sampai: Math.round(lv.sampai), tp1: Math.round(lv.tp1), tp2: Math.round(lv.tp2),
          batas: Math.round(lv.batas), resisten: lv.resisten ? Math.round(lv.resisten) : null, status: lv.status, atr: r1(lv.atr),
        };
      })(),
      value: r.val,
      outcome_next: i + 1 < N ? r1(retPct(r.c, closeOf(t, i + 1))) : null,
      outcome_now: i < N - 1 ? r1(retPct(r.c, closeOf(t, N - 1))) : null,
    };
    // Dikeluarkan: setelah 3 hari bursa sejak entri harga masih di bawah harga entri
    if (!en.pending && en.days >= CABUT_HARI && en.ret != null && en.ret < 0) removed.push(card);
    else if (net >= 4) active4.push(card);
    else active3.push(card);
  });
  const sortFn = (a, b) => b.net_score - a.net_score || b.value - a.value;
  return {
    active4: active4.sort(sortFn).slice(0, 12),
    active3: active3.sort(sortFn).slice(0, 8),
    removed: removed.sort((a, b) => (a.entry_ret ?? 0) - (b.entry_ret ?? 0)).slice(0, 6),
  };
}

// Rekam jejak per screener (_TRACK): win 5 hari vs rata-rata pasar tersaring
function buildTrack() {
  const acc = {};
  let mktWin = 0;
  let mktN = 0;
  const konsAcc = { hi: { w: 0, w2: 0, n: 0 }, all: { w: 0, w2: 0, n: 0 } };
  for (let i = 21; i + 5 < N; i++) {
    const rows = rowsAt(i);
    rows.forEach((r) => {
      const c5 = closeOf(r.t, i + 5);
      if (!c5) return;
      mktN++;
      if (c5 > r.c) mktWin++;
      const c3 = closeOf(r.t, i + 3);
      if (c3) {
        konsAcc.all.n++;
        if (c3 > r.c) konsAcc.all.w++;
        if (c3 > r.c * 1.02) konsAcc.all.w2++;
      }
    });
    const NETI = netCached(i);
    Object.entries(NETI.hits).forEach(([name, list]) => {
      list.forEach((r) => {
        const c5 = closeOf(r.t, i + 5);
        if (!c5) return;
        const a = (acc[name] = acc[name] || { n: 0, w: 0 });
        a.n++;
        if (c5 > r.c) a.w++;
      });
    });
    Object.entries(NETI.net).forEach(([t, net]) => {
      if (net < 3) return;
      const c0 = closeOf(t, i);
      const c3 = closeOf(t, i + 3);
      if (!c0 || !c3) return;
      konsAcc.hi.n++;
      if (c3 > c0) konsAcc.hi.w++;
      if (c3 > c0 * 1.02) konsAcc.hi.w2++;
    });
  }
  const market5 = mktN ? Math.round((100 * mktWin) / mktN) : null;
  const track = {};
  Object.entries(acc).forEach(([name, a]) => {
    const win5 = a.n ? Math.round((100 * a.w) / a.n) : null;
    track[name] = { n: a.n, win5, market5, excess: win5 != null && market5 != null ? win5 - market5 : null };
  });
  const pct = (x, n) => (n ? Math.round((100 * x) / n) : null);
  return {
    track,
    kons: {
      days: Math.max(0, N - 5 - 21),
      hi: { n: konsAcc.hi.n, up3: pct(konsAcc.hi.w, konsAcc.hi.n), up3_2: pct(konsAcc.hi.w2, konsAcc.hi.n) },
      lo: { n: konsAcc.all.n, up3: pct(konsAcc.all.w, konsAcc.all.n), up3_2: pct(konsAcc.all.w2, konsAcc.all.n) },
    },
  };
}

function nextSession(dateStr) {
  const d = new Date(`${dateStr}T00:00:00Z`);
  do { d.setUTCDate(d.getUTCDate() + 1); } while ([0, 6].includes(d.getUTCDay()));
  return d.toISOString().slice(0, 10);
}

function buildDay(i, TRACK) {
  const NETI = netCached(i);
  const rows = rowsAt(i);
  const advancing = rows.filter((r) => r.chg > 0).length;
  const sections = ACTIVE_SECTIONS.map((S) => ({
    id: S.id,
    name: S.n,
    subtitle: S.sub,
    badge: S.badge,
    screeners: S.items.map((F) => {
      let stocks;
      let longSignals = false;
      if (F.hold && F.hold > 1) {
        // Horizon panjang (Large Lot Accumulation 13 sesi): tampilkan sinyal aktif dalam jendela hold
        longSignals = true;
        const seen = new Map();
        for (let k = i; k >= Math.max(21, i - F.hold + 1); k--) {
          (netCached(k).hits[F.n] || []).forEach((r) => {
            if (seen.has(r.t)) return;
            const cur = rows.find((x) => x.t === r.t);
            const sincePct = retPct(r.c, closeOf(r.t, i));
            seen.set(r.t, stockOut(cur || r, i, {
              signal_date: DAYS[k],
              signal_price: r.c,
              signal_age: i - k,
              since_signal: r1(sincePct),
              net_score: NETI.net[r.t] ?? 0,
            }));
          });
        }
        stocks = [...seen.values()].sort((a, b) => (a.signal_age - b.signal_age) || (b.value - a.value)).slice(0, LONG_MAX);
      } else {
        stocks = (NETI.hits[F.n] || []).map((r) => stockOut(r, i, { net_score: NETI.net[r.t] ?? 0 }));
      }
      return {
        id: slug(F.n),
        name: F.n,
        tier: F.tier,
        mech: F.mech || '',
        hold: F.hold || 1,
        is_warning: S.badge === 'hindari',
        description: F.d,
        cols: longSignals ? ['signal_date', 'signal_price', 'since_signal', 'chg'] : colsOf(F),
        long_signals: longSignals,
        track_record: TRACK.track[F.n] || null,
        stocks,
      };
    }),
  }));
  const kons = buildConsensus(i, NETI);
  return {
    trade_date: DAYS[i],
    next_session: i + 1 < N ? DAYS[i + 1] : nextSession(DAYS[i]),
    universe_size: Object.keys(UNI.e).length,
    screened_count: rows.length,
    advancing_count: advancing,
    breadth_pct: rows.length ? Math.round((100 * advancing) / rows.length) : null,
    sections,
    consensus: {
      active: [...kons.active4, ...kons.active3],
      active4: kons.active4,
      active3: kons.active3,
      removed: kons.removed,
      rules: { min_rng: KONS_RNG, max4: 12, max3: 8, maxRemoved: 6, cabut_hari: CABUT_HARI },
    },
  };
}

const t0 = Date.now();
if (process.argv[4] === '--reconstruct') {
  const [from, to] = process.argv.slice(5);
  const dates = DAYS.slice(21).filter(d => d >= from && d <= to);
  if (!dates.length) throw new Error('Tidak ada sesi setelah warm-up');
  fs.mkdirSync(OUT_PATH, { recursive: true });
  const provenance = { origin: 'reconstructed', snapshot_id: createHash('sha256').update(fs.readFileSync(UNI_PATH)).update(fs.readFileSync(fileURLToPath(import.meta.url))).update(fs.readFileSync(path.join(ROOT, 'resources/js/Composables/Watchlist/avenirScreenerDefinitions.js'))).update(from).update(to).digest('hex'), generated_at: new Date().toISOString(), bid_offer_method: 'missing', engine: 'current_trading_rules', definitions_sha256: createHash('sha256').update(fs.readFileSync(path.join(ROOT, 'resources/js/Composables/Watchlist/avenirScreenerDefinitions.js'))).digest('hex'), limitations: ['Reconstructed using current rules and available EOD; not original historical publication.', 'Missing bid/offer; invalid OHLC omitted; shares as of session; no future outcomes.'] };
  const write = (name, data) => {
    const target = path.join(OUT_PATH, name);
    fs.writeFileSync(`${target}.${process.pid}.tmp`, JSON.stringify(data));
    fs.renameSync(`${target}.${process.pid}.tmp`, target);
  };
  provenance.invalid_ohlc_rows = UNI.invalid_ohlc_rows ?? null;
  const csv = ['trade_date,ticker,group,close,net_score,positive_screeners,warning_screeners,dataset,snapshot_id'];
  for (const date of dates) {
    const i = DAYS.indexOf(date);
    const consensus = buildConsensus(i, netCached(i));
    for (const [group, cards] of Object.entries(consensus)) {
      for (const card of cards) {
        delete card.outcome_next;
        delete card.outcome_now;
        csv.push([date, card.symbol, group, card.close, card.net_score, JSON.stringify(card.matched_screeners), JSON.stringify(card.warning_screeners), 'reconstructed', provenance.snapshot_id].map(v => '"'+String(v).replaceAll('"', '""')+'"').join(','));
      }
    }
    write(`${date}.json`, { trade_date: date, consensus, provenance });
    // Keep only the lookback needed by entryInfo, not every session in memory.
    for (const k of rowCache.keys()) if (k < i - 41) rowCache.delete(k);
    for (const k of NET_HIST.keys()) if (k < i - 41) NET_HIST.delete(k);
  }
  fs.writeFileSync(path.join(OUT_PATH, `consensus.csv.${process.pid}.tmp`), csv.join('\n')+'\n');
  fs.renameSync(path.join(OUT_PATH, `consensus.csv.${process.pid}.tmp`), path.join(OUT_PATH, 'consensus.csv'));
  write('index.json', { origin: provenance.origin, snapshot_id: provenance.snapshot_id, dates, provenance });
  console.log(JSON.stringify({ from: dates[0], to: dates.at(-1), sessions: dates.length, rows: csv.length - 1 }));
  process.exit(0);
}
const TRACK = buildTrack();
const last = N - 1;
const latest = buildDay(last, TRACK);

const history = {};
for (let i = Math.max(21, N - HISTORY_DAYS); i <= last; i++) {
  history[DAYS[i]] = buildDay(i, TRACK);
}

let prev = {};
if (fs.existsSync(OUT_PATH)) {
  try { prev = JSON.parse(fs.readFileSync(OUT_PATH, 'utf8')); } catch { prev = {}; }
}

const firstTrackIdx = 21;
const out = {
  ...latest,
  engine: 'avenir-screener-definitions · PRD Tab Trading 24 Nov 2026',
  definitions_sha256: createHash('sha256').update(fs.readFileSync(path.join(ROOT, 'resources/js/Composables/Watchlist/avenirScreenerDefinitions.js'))).digest('hex'),
  generated_at: new Date().toISOString(),
  days: Object.keys(history),
  track_days: TRACK.kons.days,
  track_from: DAYS[firstTrackIdx],
  kons_track: TRACK.kons,
  fundamental_sections: prev.fundamental_sections || [],
  history,
};
if (prev.kinerja_konsensus) out.kinerja_konsensus = prev.kinerja_konsensus;

const tmp = `${OUT_PATH}.tmp.${process.pid}`;
fs.writeFileSync(tmp, JSON.stringify(out));
fs.renameSync(tmp, OUT_PATH);

const counts = latest.sections.map((s) => `${s.id}:${s.screeners.length}`).join(' ');
console.log(`[watchlist] ${DAYS[last]} · ${counts} · +4=${latest.consensus.active4.length} +3=${latest.consensus.active3.length} keluar=${latest.consensus.removed.length} · history=${out.days.length} · ${((Date.now() - t0) / 1000).toFixed(1)}s`);
