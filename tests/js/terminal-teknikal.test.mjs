import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';

// Kartu Ringkasan Teknikal: skor lima sinyal, dan isinya selalu milik emiten yang sedang dibuka.
const src = fs.readFileSync(new URL('../../resources/js/terminal/avenir-terminal-engine.js', import.meta.url), 'utf8');
const acuan = JSON.parse(fs.readFileSync(new URL('./risk-acuan.json', import.meta.url), 'utf8'));
const potong = (awal, akhir) => {
  const i = src.indexOf(awal), j = src.indexOf(akhir, i);
  assert.ok(i >= 0 && j > i, `Penanda tidak ada: ${awal}`);
  return src.slice(i, j);
};
const M = vm.runInNewContext(potong('const ADR = (function() {', 'var BASE_EMITEN_NAMES') + potong('function rHalfEven(', '/*') + potong('const TA = {', '/* ==================== PANEL TEKNIKAL')
  + potong('function rdSesuai(', 'function rdTrx(') + potong('function skorTeknikal(', '\n}\n') + '\n}\n; ({ TA, rdDeriv, rdTeknikal, skorTeknikal })');
const akhir = a => a.findLast(v => v != null) ?? null;
const ohlc = (e, n = e.close.length) => {
  const k = e.close.slice(-n);
  return { dates: e.dates.slice(-n), close: k, high: k.map(c => c * 1.01), low: k.map((c, i) => Math.min(c, k[i - 1] ?? c) * 0.99), vol: e.vol.slice(-n) };
};
const skor = D => {
  const S = M.rdTeknikal(M.rdDeriv(D)), c = S.close, x = M.TA.adx(S.high, S.low, c);
  return M.skorTeknikal({ last: c.at(-1), ma20: akhir(M.TA.sma(c, 20)), ma50: akhir(M.TA.sma(c, 50)), ma200: akhir(M.TA.sma(c, 200)), hist: akhir(M.TA.macd(c).hist), rsi: akhir(M.TA.rsi(c)), pdi: akhir(x.pdi), mdi: akhir(x.mdi) });
};
const nilai = R => [...R.sinyal].map(x => x.nilai);

test('jumlah sinyal hanya yang datanya cukup, dan kurang dari tiga tidak diberi label', () => {
  const penuh = skor(ohlc(acuan.BBCA));
  assert.equal(penuh.ada, 5);
  assert.equal(penuh.skor, nilai(penuh).reduce((a, b) => a + b, 0));
  for (const n of [1, 10, 30]) {
    const R = skor(ohlc(acuan.BBCA, n));
    assert.deepEqual([R.skor, R.label], [null, 'Data belum cukup'], `${n} hari`);
    assert.ok(R.ada < 3);
  }
  const tanpa = ohlc(acuan.BBCA); tanpa.high = []; tanpa.low = [];
  assert.equal(skor(tanpa).ada, 4);
});

test('RSI netral tetap terhitung sebagai sinyal, nilainya nol', () => {
  const R = M.skorTeknikal({ last: 10, ma20: 11, ma50: 10, ma200: 9, hist: 1, rsi: 50, pdi: 20, mdi: 10 });
  assert.deepEqual([R.ada, R.skor, R.label], [5, 4, 'BULLISH']);
});

test('saham yang harganya tidak bergerak netral, bukan bearish dan overbought', () => {
  const D = ohlc(acuan.BBCA, 300);
  for (const k of ['close', 'high', 'low']) D[k] = D[k].map(() => 50);
  const R = skor(D);
  assert.deepEqual([R.skor, R.label], [0, 'Netral']);
});

test('pemecahan saham 1:5 tidak mengubah skor', () => {
  const asli = ohlc(acuan.BBCA, 300), pecah = ohlc(acuan.BBCA, 300);
  for (const k of ['close', 'high', 'low']) pecah[k] = pecah[k].map((v, i) => (i < 270 ? v * 5 : v));
  const [a, b] = [skor(asli), skor(pecah)];
  assert.deepEqual(nilai(b), nilai(a));
  b.sinyal.forEach((x, i) => { if (x.a != null) assert.ok(Math.abs(x.a - a.sinyal[i].a) < 1e-6 * Math.max(1, Math.abs(x.a)), x.nama); });
});

test('hari tanpa harga penutupan atau tanpa kisaran tidak dihitung nol', () => {
  const D = ohlc(acuan.BBCA, 300), P = ohlc(acuan.BBCA, 300);
  [100, 290, 299].forEach(i => { P.close[i] = null; });
  assert.ok(Math.abs(skor(P).sinyal[3].a - skor(D).sinyal[3].a) < 6, 'RSI tidak jatuh ke nol');
  const Q = ohlc(acuan.BBCA, 300); Q.high[280] = Q.low[280] = null;
  const x = M.TA.adx(Q.high, Q.low, Q.close);
  assert.ok(akhir(x.pdi) < 60 && akhir(x.mdi) < 60);
});

test('kartu dikosongkan saat pindah emiten dan tetap diisi walau grafik Risk gagal', () => {
  const isi = { taVerdict: 'ADMR', taLevels: 'ADMR' }, el = id => ({ style: {}, set innerHTML(v) { isi[id] = v; }, get innerHTML() { return isi[id]; } });
  const k = vm.createContext({
    active: 'BBCA', RISKDATA: { BBCA: {} }, console: { warn() {} },
    document: { getElementById: el, querySelectorAll: () => ['taVerdict', 'taLevels'].map(el) },
    drawRisk() { throw new Error('grafik'); }, drawTeknikal(kode) { isi.taVerdict += kode; },
  });
  vm.runInContext(potong('function renderRisk(){', 'function drawTeknikal(') + ';renderRisk()', k);
  assert.deepEqual([isi.taVerdict, isi.taLevels], ['BBCA', '']);
  assert.match(potong('function setEmiten(', 'const renderActiveView'), /kosongkanRisk\(\)/);
  assert.match(potong('function fetchAndApplyRealtime(', '/* Dipakai panel grafik'), /view === 'risk'\) renderRisk\(\)/);
});

test('grafik tidak lagi punya tombol dan jendela TradingView', () => {
  for (const f of ['js/terminal/avenir-terminal-engine.js', 'js/Pages/AvenirTerminal/Partials/TerminalHeader.vue', 'js/Pages/AvenirTerminal/Partials/Teknikal/PanelGrafik.vue']) {
    assert.doesNotMatch(fs.readFileSync(new URL(`../../resources/${f}`, import.meta.url), 'utf8'), /tradingview|btnFullTv|tvModal/i);
  }
});
