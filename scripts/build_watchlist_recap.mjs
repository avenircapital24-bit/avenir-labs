import fs from 'fs';
import path from 'path';
import { fileURLToPath } from 'url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const ROOT = path.resolve(__dirname, '..');

const defs = await import(path.join(ROOT, 'resources/js/Composables/Watchlist/avenirScreenerDefinitions.js'));
const { SECTIONS, dayRows, levels, KONS_RNG } = defs;

const UNI_PATH = path.join(ROOT, 'storage/app/watchlist_history_universe.json');
const OUT_PATH = path.join(ROOT, 'storage/app/watchlist_consensus_trades.json');

globalThis.window = { AMBANG_NILAI: 1e9 };

if (!fs.existsSync(UNI_PATH)) {
  console.error("Missing universe file at:", UNI_PATH);
  process.exit(1);
}

const fileData = JSON.parse(fs.readFileSync(UNI_PATH, 'utf8'));
const UNI = fileData.uni || fileData;

const trades = [];

for (let at = 22; at < UNI.days.length; at++) {
  const rows = dayRows(UNI, at);
  const byT = new Map(rows.map(r => [r.t, r]));
  const positive = {}, warnings = {}, net = {};

  SECTIONS.forEach(S => {
    S.items.forEach(F => {
      if (S.id === 'baru' || S.id === 'senyap') return;
      rows.filter(r => { try { return !!F.f(r); } catch { return false; } })
        .sort((a, b) => b.val - a.val).slice(0, 10)
        .forEach(r => {
          if (S.badge === 'hindari') {
            warnings[r.t] = (warnings[r.t] || 0) + 1;
            net[r.t] = (net[r.t] || 0) - 1;
          } else {
            positive[r.t] = (positive[r.t] || 0) + 1;
            net[r.t] = (net[r.t] || 0) + 1;
          }
        });
    });
  });

  const sigDate = UNI.days[at];

  for (const [sym, r] of byT.entries()) {
    if (r.rngPct == null || r.rngPct >= KONS_RNG || Math.abs(r.chg) >= KONS_RNG) continue;
    const n = net[sym] || 0;
    const w = warnings[sym] || 0;
    const p = positive[sym] || 0;

    // Minimum net score 3 (karena konsensus mencakup +3 dan >= +4)
    if (n < 3) continue;

    const nextDay = at + 1;
    const hasNextDay = nextDay < UNI.days.length;
    const entryPrice = hasNextDay ? (UNI.e[sym]?.o?.[nextDay] || UNI.e[sym]?.c?.[nextDay]) : null;
    const entryDate = hasNextDay ? UNI.days[nextDay] : null;

    const lv = levels(r);
    const stopPrice = lv ? lv.batas : (r.c ? Math.round(r.c * (1 - 1.5 * (r.atr || 2) / 100)) : null);
    const tp1Price = lv ? lv.tp1 : (r.c ? Math.round(r.c * (1 + 1.5 * (r.atr || 2) / 100)) : null);
    const tp2Price = lv ? lv.tp2 : (r.c ? Math.round(r.c * (1 + 3.0 * (r.atr || 2) / 100)) : null);

    let status = 'Active';
    let exitPrice = null;
    let exitDate = null;
    let ret = null;
    let holdSesi = 0;

    if (!hasNextDay) {
      status = 'Pending Entry';
    } else {
      let exited = false;
      const maxExit = Math.min(nextDay + 3, UNI.days.length - 1);

      for (let d = nextDay; d <= maxExit; d++) {
        const h = UNI.e[sym]?.h?.[d];
        const l = UNI.e[sym]?.l?.[d];

        // Check Stop Loss
        if (stopPrice && l && l <= stopPrice) {
          status = 'Stop Loss';
          exitPrice = stopPrice;
          exitDate = UNI.days[d];
          holdSesi = d - nextDay + 1;
          ret = (stopPrice / entryPrice - 1) * 100;
          exited = true;
          break;
        }

        // Check TP2
        if (tp2Price && h && h >= tp2Price) {
          status = 'TP 2';
          exitPrice = tp2Price;
          exitDate = UNI.days[d];
          holdSesi = d - nextDay + 1;
          ret = (tp2Price / entryPrice - 1) * 100;
          exited = true;
          break;
        }

        // Check TP1
        if (tp1Price && h && h >= tp1Price) {
          status = 'TP 1';
          exitPrice = tp1Price;
          exitDate = UNI.days[d];
          holdSesi = d - nextDay + 1;
          ret = (tp1Price / entryPrice - 1) * 100;
          exited = true;
          break;
        }
      }

      if (!exited) {
        if (nextDay + 3 <= UNI.days.length - 1) {
          // Closed by 3-session timeout
          const closeAtExit = UNI.e[sym]?.c?.[maxExit];
          status = 'Time-Out';
          exitPrice = closeAtExit;
          exitDate = UNI.days[maxExit];
          holdSesi = 3;
          ret = exitPrice ? (exitPrice / entryPrice - 1) * 100 : 0;
        } else {
          // Still active currently
          const currentClose = UNI.e[sym]?.c?.[UNI.days.length - 1];
          status = 'Active';
          exitPrice = currentClose;
          exitDate = UNI.days[UNI.days.length - 1];
          holdSesi = UNI.days.length - 1 - nextDay + 1;
          ret = currentClose && entryPrice ? (currentClose / entryPrice - 1) * 100 : 0;
        }
      }
    }

    trades.push({
      signal_date: sigDate,
      symbol: sym,
      name: r.n || sym,
      score: n,
      pos_count: p,
      warn_count: w,
      entry_date: entryDate,
      entry_price: entryPrice,
      tp1: tp1Price,
      tp2: tp2Price,
      stop_loss: stopPrice,
      status: status,
      exit_date: exitDate,
      exit_price: exitPrice,
      hold_sesi: holdSesi,
      return_pct: ret != null ? Math.round(ret * 100) / 100 : null
    });
  }
}

// Sort from newest to oldest
trades.sort((a, b) => b.signal_date.localeCompare(a.signal_date) || b.score - a.score || a.symbol.localeCompare(b.symbol));

const output = {
  updated_at: new Date().toISOString(),
  total_trades: trades.length,
  trades: trades
};

fs.writeFileSync(OUT_PATH, JSON.stringify(output, null, 2));
console.log(`Successfully built ${trades.length} trades into ${OUT_PATH}`);
