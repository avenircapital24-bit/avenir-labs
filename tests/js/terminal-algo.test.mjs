import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';

// Menu Algo: eksekusi sehari sesudah sinyal, pemecahan saham bukan rugi, dan hasilnya hanya bergantung pada emiten yang dibuka.
const src = fs.readFileSync(new URL('../../resources/js/terminal/avenir-terminal-engine.js', import.meta.url), 'utf8');
const acuan = JSON.parse(fs.readFileSync(new URL('./risk-acuan.json', import.meta.url), 'utf8'));
const potong = (awal, akhir) => {
  const i = src.indexOf(awal), j = src.indexOf(akhir, i);
  assert.ok(i >= 0 && j > i, `Penanda tidak ada: ${awal}`);
  return src.slice(i, j);
};
const M = vm.runInNewContext(potong('const ADR = (function() {', 'var BASE_EMITEN_NAMES') + potong('function rHalfEven(', '/*') + potong('const TA = {', '/* ==================== PANEL TEKNIKAL')
  + potong('function rdSesuai(', 'function rdTrx(') + potong('const BT = {', '/* ==================== TAB ALGO') + '; ({ BT, btRun, btStrategies, btEvaluate })');
const data = (e, kali = () => 1) => ({ dates: [...e.dates], close: e.close.map((c, i) => c * kali(i)), high: e.close.map((c, i) => c * 1.01 * kali(i)), low: e.close.map((c, i) => c * 0.99 * kali(i)), vol: [...e.vol] });
const angka = R => JSON.parse(JSON.stringify({ rows: R.rows.map(r => [r.fam, r.label, r.sebab, r.is.sharpe, r.oos && [r.oos.cagr, r.oos.trades]]), lolos: R.lolos, acak: R.acak }));
const dekat = (a, b, batas = 1e-9) => assert.ok(Math.abs(a - b) <= batas, `${a}, seharusnya ${b}`);

test('untung dihitung dari penutupan sesudah beli, dengan biaya beli dan jual', () => {
  const R = M.btRun([100, 110, 121, 100, 90], [0, 0, 1, 0, 0], 0, 4);
  dekat(R.equity.at(-1), 1.1 * (1 - 0.0015) * (1 - 0.0025));
  assert.equal(R.trades, 1);
  dekat(R.tradeList[0].ret, (1.1 * (1 - 0.0015) * (1 - 0.0025) - 1) * 100);
});

test('sinyal hari t dieksekusi di penutupan hari t+1', () => {
  const R = M.btEvaluate(data(acuan.BBCA)), S = M.btStrategies(R.close, R.close.map(() => null), R.close.map(() => null));
  for (const r of R.rows.filter(r => r.fam !== 'MACD + RSI')) {
    const s = S.find(x => x.label === r.label);
    for (const i of [300, 500, 900, 1200]) assert.equal(r.pos[i], s.sig(i - 2), `${r.label} hari ${i}`);
    assert.equal(r.posNow, s.sig(R.n - 1));
  }
});

test('hasilnya tetap, dan pemecahan saham 1:5 tidak mengubahnya', () => {
  const A = angka(M.btEvaluate(data(acuan.BBCA))), B = angka(M.btEvaluate(data(acuan.BBCA))), i = acuan.BBCA.dates.indexOf('2021-10-13');
  assert.deepEqual(A, B);
  const C = angka(M.btEvaluate(data(acuan.BBCA, k => (k < i ? 5 : 1))));
  A.rows.forEach((r, n) => { assert.deepEqual(C.rows[n].slice(0, 3), r.slice(0, 3)); dekat(C.rows[n][3] ?? 0, r[3] ?? 0, 1e-6); });
  assert.equal(A.acak.putaran, M.BT.ACAK);
});

test('delapan keluarga selalu tampil, yang jarang bertransaksi diberi sebab', () => {
  const e = acuan.BBCA, n = M.BT.MIN_HARI, D = data({ dates: e.dates.slice(-n), close: e.close.slice(-n), vol: e.vol.slice(-n) }), R = M.btEvaluate(D);
  assert.equal(R.rows.length, 8); assert.equal(R.n, n);
  assert.ok(R.dinilai < 8);
  for (const r of R.rows.filter(r => !r.cukup)) { assert.equal(r.oos, null); assert.match(r.sebab, /^baru \d+ transaksi latih$/); assert.equal(r.pass, false); }
  assert.equal(M.btEvaluate(data({ dates: e.dates.slice(1 - n), close: e.close.slice(1 - n), vol: e.vol.slice(1 - n) })).pendek, true);
});

test('MACD + RSI: beli saat jatuh, jual di atas tertinggi kemarin, high atau low kosong tidak ditebak', () => {
  // naik pelan, lalu jatuh makin dalam enam hari, lalu melonjak
  const c = Array.from({ length: 80 }, (_, i) => 1000 + i * 4 + (i % 3) * 3), jatuh = [8, 14, 22, 32, 44, 58];
  jatuh.forEach(x => c.push(c.at(-1) - x)); c.push(c.at(-1) + 90, c.at(-1) + 95);
  const h = c.map(x => x + 5), l = c.map(x => x - 5), ambil = (hi, lo) => { const s = M.btStrategies(c, hi, lo).find(x => x.label === 'MACD turun 4 hari & RSI(2) < 25'); return c.map((_, i) => s.sig(i)); };
  const pos = ambil(h, l), beli = pos.indexOf(1);
  assert.deepEqual([...M.btStrategies(c, h, l)].filter(s => s.fam === 'MACD + RSI').map(s => s.label), ['MACD turun 4 hari & RSI(2) < 25']);   // satu aturan tetap, tidak dicari per emiten
  assert.ok(beli >= 83 && beli <= 85, `beli di ${beli}`);
  assert.equal(pos[85], 1); assert.equal(pos[86], 0);
  assert.ok(ambil(h, l.map((x, i) => (i === 81 ? null : x))).slice(80, 86).every(x => !x));      // satu low kosong di lima hari terakhir: tidak beli
  assert.equal(ambil(h.map((x, i) => (i === 85 ? null : x)), l)[86], 1);                         // tertinggi kemarin kosong: belum jual
});
