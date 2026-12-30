import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';

// Grafik Income Statement TTM dibuka dari kuartal pertama yang bisa dihitung; tampilan Kuartal tetap dari laporan pertama.
const src = fs.readFileSync(new URL('../../resources/js/terminal/avenir-terminal-engine.js', import.meta.url), 'utf8');
const potong = (awal, akhir) => {
  const i = src.indexOf(awal), j = src.indexOf(akhir, i);
  assert.ok(i >= 0 && j > i, `Penanda tidak ada: ${awal}`);
  return src.slice(i, j);
};
const nama = src.slice(0, src.indexOf("rev_q: ['Revenue', F.rev_q ?? F.rev")).match(/function (\w+)\(code\) \{(?![\s\S]*function \w+\(code\) \{)/)[1];

function gambar(F, { m = 'rev_q', b = 'ttm' } = {}) {
  const el = {};
  let seri, label;
  const k = vm.createContext({
    Math, Number, Array, isFinite, isNaN, FCH: { isM: m, isB: b, is: { set: (L, s) => { label = L; seri = s; } } }, getOrBuildFinData: () => F,
    trNum: String, trQ: s => s, _fmtM: String, _pct1: v => `${v}%`,
    document: { getElementById: id => (el[id] ??= { innerHTML: '', getContext: () => null }), querySelectorAll: () => [] }, window: {},
  });
  vm.runInContext([potong('/** `lalu`: angka setahun', 'function yoyQ('), potong('function nomorKuartal(Q, k) {', 'function getOrBuildFinData'), potong(`function ${nama}(code) {`, 'function drawBalance(code)')].join('\n') + `\n${nama}("AALI");`, k);
  return { label: Array.from(label), nilai: Array.from(seri[0].data), yoy: Array.from(seri[1].data), kepala: el.isHead.innerHTML, catatan: el.isNote.innerHTML };
}
const labels = ['22 Q1', '22 Q2', '22 Q3', '22 Q4', '23 Q1'];
const F = { labels, periods: ['2022-03-31', '2022-06-30', '2022-09-30', '2022-12-31', '2023-03-31'], ttm_pasti: true, rev_q: [100, 120, 110, 130, 105], po_q: [10, 12, 11, 13, 10], rev_ttm: [null, null, null, 460, 465], po_ttm: [null, null, null, 46, 46],
  setahun_lalu: { rev_q: [80, null, null, 130], rev_ttm: [null, null, null, 400] } };

test('TTM yang belum bisa dihitung di awal riwayat tidak diberi batang kosong', () => {
  const r = gambar(F);
  assert.deepEqual(r.label, ['22 Q4', '23 Q1']);
  assert.deepEqual(r.nilai, [460, 465]);
  assert.deepEqual(r.yoy, [15, null], 'YoY titik pertama dari kolom tahun sebelumnya di laporan');
  assert.match(r.kepala, /465.*23 Q1/);
  assert.match(r.catatan, /dimulai dari 22 Q4/);
  assert.deepEqual(gambar(F, { m: 'ni_q' }).nilai, [46, 46]);
});

test('TTM 1Q22 yang dihitung dari pembandingnya tampil, taksiran di data lama tidak', () => {
  const isi = { ...F, rev_ttm: [420, 440, 450, 460, 465] };
  assert.deepEqual([gambar(isi).label[0], gambar(isi).nilai[0]], ['22 Q1', 420]);
  assert.deepEqual(gambar({ ...isi, ttm_pasti: undefined }).nilai, [460, 465]);
});

test('tampilan Kuartal tetap dari laporan pertama, dengan YoY kalau pembandingnya ada', () => {
  const r = gambar(F, { b: 'q' });
  assert.deepEqual(r.label, labels);
  assert.deepEqual(r.yoy, [25, null, null, 0, 5]);
});

test('kuartal yang kosong disebut dengan sebabnya, dan yang sebabnya sama digabung', () => {
  const isi = { ...F, rev_q: [100, 120, 110, null, 105], kosong: [['22 Q4', 'laporan 3Q22 belum ada'], ['23 Q2', 'laporannya belum ada'], ['23 Q3', 'laporannya belum ada']] };
  assert.match(gambar(isi, { b: 'q' }).catatan, /22 Q4 \(laporan 3Q22 belum ada\); 23 Q2, 23 Q3 \(laporannya belum ada\)/);
  assert.match(gambar({ ...isi, kosong: [['22 Q4', 'pendapatan 3Q22 belum terbaca']] }, { b: 'q' }).catatan, /Terisi sendiri/);
  assert.doesNotMatch(gambar({ ...isi, kosong: [['22 Q4', 'belum tercatat di bursa']] }, { b: 'q' }).catatan, /Terisi sendiri/);
  assert.doesNotMatch(gambar(F, { b: 'q' }).catatan, /Kosong:/);
  assert.match(gambar({ ...F, rev_ttm: [null, 440, null, 460, 465], rev_q: [100, 120, null, 130, 105] }).catatan, /22 Q3 \(laporan setahun sebelumnya/);
});

// Isi RALS di Live, 30 Des 2026: 1Q25 tidak punya baris dan pendapatan 2Q25 kosong. Dulu 1Q26 dibanding 4Q24 (+52,3%) dan 3Q25 dibanding 2Q24 (-52,7%).
const bolong = { labels: ['23 Q4', '24 Q1', '24 Q2', '24 Q3', '24 Q4', '25 Q2', '25 Q3', '25 Q4', '26 Q1', '26 Q2', '26 Q3'], periods: [], rev_q: [604, 872, 792.15, 448, 646.7, null, 374.99, 490, 985.16, 327.8, 351.69] };

test('YoY dibanding kuartal yang sama tahun lalu, bukan empat batang ke belakang', () => {
  const y = gambar(bolong, { b: 'q' }).yoy;
  assert.equal(y[4], 7.1);
  assert.equal(y[6], -16.3, '3Q25 dibanding 3Q24');
  assert.equal(y[7], -24.2, '4Q25 dibanding 4Q24');
  assert.equal(y[8], null, '1Q25 tidak ada, jadi 1Q26 kosong');
  assert.equal(y[10], -6.2);
});

test('tabel Pertumbuhan memakai pembanding yang sama dengan grafiknya', () => {
  const k = vm.createContext({ Math, Number, Array, String });
  vm.runInContext([potong('function nomorKuartal(Q, k) {', 'function empatBerurutan'), potong('function fnBanding(', 'function drawFundAnalysis')].join('\n').replace(/const fn/g, 'var fn'), k);
  k.F = bolong;
  const hitung = i => vm.runInContext(`[fnYoY(F.rev_q, ${i}, F), fnQoQ(F.rev_q, ${i}, F)].map(v => v == null ? null : Math.round(v * 10) / 10).join()`, k);
  assert.equal(hitung(6), '-16.3,');
  assert.equal(hitung(8), ',101.1');
  assert.equal(hitung(10), '-6.2,7.3');
});
