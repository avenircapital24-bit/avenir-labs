// Uji strategi MACD + RSI dip: tanda, tidak melihat masa depan, dan uang yang tidak bocor. Jalankan: node tests/js/uji-dip.test.mjs
import assert from 'node:assert/strict';
import { DIP, batasHarian, simulasiDip, tandaDip, ukur, ukurTrade } from '../../resources/js/WatchlistV3/mesin/dip.js';
import { ATURAN as A, susunBar } from '../../resources/js/WatchlistV3/mesin/portofolio.js';

let benih = 5; const acak = () => (benih = (benih * 16807) % 2147483647) / 2147483647;
const days = []; for (let t = Date.UTC(2024, 6, 1); days.length < 400; t += 864e5) if (![0, 6].includes(new Date(t).getUTCDay())) days.push(new Date(t).toISOString().slice(0, 10));
const e = {}; for (let k = 0; k < 40; k++) { const s = { o: [], h: [], l: [], c: [], v: [], val: [] }; let c = 1000 + 50 * k; for (const _ of days) { const o = Math.round(c * (1 + (acak() - 0.5) * 0.01)); c = Math.max(100, Math.round(c * (1 + (acak() - 0.5) * 0.05))); s.o.push(o); s.c.push(c); s.h.push(Math.max(o, c) + 4); s.l.push(Math.min(o, c) - 4); s.v.push(1e6); s.val.push(1e6 * c); } e['X' + String.fromCharCode(65 + Math.floor(k / 26), 65 + k % 26) + 'X'] = s; }
const bar = susunBar({ days, e }), tanda = new Map([...bar].map(([t, s]) => [t, tandaDip(s)])), awal = days.findIndex(d => d >= '2025-01-01');

/* Tanda dihitung ulang dengan cara lain, langsung dari definisinya. */
const ema = (a, p) => { let x = a[0]; return a.map(v => x = v * 2 / (p + 1) + x * (1 - 2 / (p + 1))); };
let jumlah = 0;
for (const [t, s] of bar) {
  const m = ema(s.c, 12).map((v, i) => v - ema(s.c, 26)[i]); const g = (() => { let x = 0; return m.map(v => x = v * 0.2 + x * 0.8); })(), hist = m.map((v, i) => v - g[i]), T = tanda.get(t);
  for (let j = DIP.pemanasan; j < s.c.length; j++) {
    let naik = 0, turun = 0; for (let k = 1; k <= j; k++) { const d = s.c[k] - s.c[k - 1]; naik = (naik + Math.max(d, 0)) / 2; turun = (turun + Math.max(-d, 0)) / 2; }
    const rsi = 100 * naik / (naik + turun), murah = rsi < 25 && s.l.slice(j - 5, j).every(x => s.c[j] < x), macd = [0, 1, 2, 3].every(k => hist[j - k] < hist[j - k - 1]);
    assert.equal(T.tanpaMacd[j], murah, `${t} ${j}`); assert.equal(T.dip[j], murah && macd); assert.equal(T.keluar[j], s.c[j] > s.h[j - 1]); jumlah += T.dip[j];
  }
}
assert.ok(jumlah > 50);

const sinyal = i => [...bar.keys()].filter(t => tanda.get(t).dip[bar.get(t).pos.get(i)]);
for (const besok of [false, true]) {
  const h = simulasiDip(days, bar, tanda, sinyal, { awal, besok }); assert.ok(h.selesai.length > 20); assert.ok(h.isi.every(x => x >= 0 && x <= 1), 'tanpa utang');
  /* Uang: nilai akhir = modal + laba yang sudah ditutup + laba posisi terbuka. */
  if (!h.posisi) assert.ok(Math.abs(h.nav.at(-1) - A.modal - h.selesai.reduce((a, x) => a + x.pnl, 0)) < 1);
  for (const x of h.selesai) {
    const s = bar.get(x.t), a = days.indexOf(x.masuk), b = days.indexOf(x.keluar), [hBeli, hJual] = besok ? [s.o[a], s.o[b]] : [s.c[a], s.c[b]];
    assert.ok(Math.abs(x.ret - (hJual * (1 - A.jual) / (hBeli * (1 + A.beli)) - 1)) < 1e-9, 'return bersih biaya di harga yang benar'); assert.equal(tanda.get(x.t).dip[besok ? a - 1 : a], true);
    const jual = besok ? b - 1 : b; assert.equal(tanda.get(x.t).keluar[jual], true); for (let k = besok ? a : a + 1; k < jual; k++) assert.equal(tanda.get(x.t).keluar[k], false, 'dijual di kesempatan pertama');
  }
  /* Memotong data sesudahnya tidak mengubah apa pun sebelumnya. */
  const n = 300, P = susunBar({ days: days.slice(0, n), e: Object.fromEntries(Object.entries(e).map(([k, s]) => [k, Object.fromEntries(Object.entries(s).map(([x, v]) => [x, v.slice(0, n)]))])) }), TP = new Map([...P].map(([t, s]) => [t, tandaDip(s)]));
  const p = simulasiDip(days.slice(0, n), P, TP, i => [...P.keys()].filter(t => TP.get(t).dip[P.get(t).pos.get(i)]), { awal, besok }); assert.deepEqual(p.nav, h.nav.slice(0, p.nav.length));
}

/* Batas harga: terkunci naik tidak bisa dibeli. */
assert.deepEqual([batasHarian(150, '2025-01-02'), batasHarian(1000, '2025-04-08'), batasHarian(6000, '2025-04-07')], [{ ara: 0.35, arb: 0.35 }, { ara: 0.25, arb: 0.15 }, { ara: 0.2, arb: 0.2 }]);
const kunci = structuredClone(e), i0 = awal + 5; for (const s of Object.values(kunci)) { const x = Math.round(s.c[i0 - 1] * 1.245); s.o[i0] = s.h[i0] = s.l[i0] = s.c[i0] = x; }
const bk = susunBar({ days, e: kunci }), tk = new Map([...bk].map(([t, s]) => [t, tandaDip(s)])), k = simulasiDip(days, bk, tk, i => i === i0 - 1 ? [...bk.keys()].slice(0, 3) : [], { awal, besok: true }); assert.equal(k.beli, 0); assert.equal(k.gagalBeli, 3);

/* Ukuran hasil. */
const u = ukur(['2025-12-30', '2025-12-31', '2026-01-02', '2026-01-05'], [110, 121, 60.5, 121], 100); assert.equal(u.returnPersen, 21); assert.equal(u.drawdownPersen, -50); assert.deepEqual([u.th2025.returnPersen, u.th2026.returnPersen, u.th2026.drawdownPersen], [21, 0, -50]);
const w = ukurTrade([{ t: 'A', ret: 0.1, pnl: 2e6, sesi: 2 }, { t: 'B', ret: -0.05, pnl: -1e6, sesi: 4 }]); assert.deepEqual([w.trade, w.winRatePersen, w.rataTradePersen, w.rataUntungPersen, w.rataRugiPersen, w.rataSesi], [2, 50, 2.5, 10, -5, 3]);
console.log('OK: uji dip.');
