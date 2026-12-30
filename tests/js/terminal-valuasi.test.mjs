import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';

// Grafik Valuasi: garis P/E tidak putus selama harga dan laba 12 bulannya ada.
const src = fs.readFileSync(new URL('../../resources/js/terminal/avenir-terminal-engine.js', import.meta.url), 'utf8');
const potong = (awal, akhir) => {
  const i = src.indexOf(awal), j = src.indexOf(akhir, i);
  assert.ok(i >= 0 && j > i, `Penanda tidak ada: ${awal}`);
  return src.slice(i, j);
};
const k = vm.createContext({ Math, Number, String, Date, Array, isFinite, isNaN, parseInt });
vm.runInContext([potong('function getFilingReleaseDate(', 'function valSeries('), potong('function calcEmitenValuation(', '/** Batas atas sumbu emiten'), potong('/** Batas atas sumbu emiten', 'function drawValuation('), potong('function nomorKuartal(Q, k) {', 'function getOrBuildFinData')].join('\n'), k);
const hitung = (F, dates, metrik = 'pe', harga = 360) => Array.from(k.calcEmitenValuation('DGNS', metrik, dates, dates.map(() => harga), F));

const periods = ['2024-03-31', '2024-06-30', '2024-09-30', '2024-12-31', '2025-06-30', '2025-09-30', '2025-12-31', '2026-03-31', '2026-06-30', '2026-09-30'];
const labels = periods.map(p => `${p.slice(2, 4)} Q${+p.slice(5, 7) / 3}`);
const DGNS = { periods, labels, sh: periods.map(() => 1375e6), po: [5, 5, 5, 5, null, 1, 5.587, -1.5, -1.5, -1.466], po_ttm: [null, null, null, 20, null, 11, 9, 7, 4, 1.121], rev: periods.map(() => 45), rev_ttm: periods.map(() => 180) };

test('P/E ratusan kali saat laba tipis tetap ada titiknya', () => {
  assert.deepEqual(hitung(DGNS, ['2026-12-28', '2026-12-29']).map(Math.round), [442, 442]);
});

test('kuartal yang bolong memakai TTM server, dan yang tidak punya TTM memakai TTM terakhir yang sah', () => {
  const [q4, q2, q3] = hitung(DGNS, ['2025-01-02', '2025-07-01', '2025-10-01']);
  assert.equal(q4, 24.75);
  assert.equal(q2, 24.75, '2Q25 tidak punya TTM, jadi TTM 4Q24 dipakai');
  assert.equal(q3, 45, 'bukan rata-rata tiga kuartal dikali empat');
});

test('rugi tetap minus di hitungan supaya bisa ditandai, dan P/S memakai aturan TTM yang sama', () => {
  assert.ok(hitung({ ...DGNS, po: periods.map(() => -1), po_ttm: null }, ['2026-12-29'])[0] < 0);
  assert.equal(hitung({ ...DGNS, rev: [45, 45, 45, 45, null, 45, 45, 45, 45, 45] }, ['2025-10-01'], 'ps')[0], 2.75);
});

test('sumbu P/E tetap terbaca kalau ada nilai ekstrem', () => {
  assert.equal(k._batasSumbuValuasi([10, 12, 14, 900], 'pe', 16), 80);
  assert.equal(k._batasSumbuValuasi([40, 50, 60], 'pe', 70), 250);
  assert.equal(k._batasSumbuValuasi([], 'pb', null), Infinity);
});
