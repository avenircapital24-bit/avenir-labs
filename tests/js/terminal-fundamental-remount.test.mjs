import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';
import * as avenirSatuan from '../../resources/js/terminal/satuan.mjs';

// Halaman Terminal dipasang ulang lewat navigasi Inertia tanpa memuat ulang mesin.
// Grafik kartu Fundamental harus pindah ke kanvas yang baru.
const src = fs.readFileSync(new URL('../../resources/js/terminal/avenir-terminal-engine.js', import.meta.url), 'utf8');
const potong = (awal, akhir) => {
  const i = src.indexOf(awal);
  assert.notEqual(i, -1, `Penanda tidak ada: ${awal}`);
  const j = src.indexOf(akhir, i);
  assert.notEqual(j, -1, `Penanda tidak ada: ${akhir}`);
  return src.slice(i, j);
};

function siapkan() {
  const pendengar = { resize: new Set(), mouseup: new Set() };
  const pengamat = new Set();
  const window = {
    innerWidth: 396, devicePixelRatio: 1, avenirSatuan,
    addEventListener: (t, f) => pendengar[t]?.add(f),
    removeEventListener: (t, f) => pendengar[t]?.delete(f),
  };
  class ResizeObserver {
    constructor() { pengamat.add(this); }
    observe() {}
    disconnect() { pengamat.delete(this); }
  }
  let elemen = {};
  const kanvas = () => {
    const cv = { style: {}, clientWidth: 344, clientHeight: 280, width: 0, height: 0, batang: 0, pendengar: {}, addEventListener(t, f) { cv.pendengar[t] = f; } };
    const ctx = new Proxy({}, {
      get: (_, k) => k === 'measureText' ? () => ({ width: 20 })
        : k === 'clearRect' ? () => { cv.batang = 0; }
        : k === 'fillRect' || k === 'fill' ? () => { cv.batang++; } : () => {},
      set: () => true,
    });
    cv.getContext = () => ctx;
    return cv;
  };
  const pasangHalaman = () => {
    const isTabs = {
      dataset: {}, tombol: { dataset: { m: 'rev_q' } }, children: [],
      querySelector() { return this.tombol; }, addEventListener() {},
    };
    elemen = { isChart: kanvas(), isHead: { innerHTML: '' }, isNote: { innerHTML: '' }, isTabs };
    return elemen;
  };
  const F = { labels: ['26 Q1', '26 Q2', '26 Q3'], rev_q: [16707, 24038, 25220], ni_q: [2289, 5292, 3900] };
  const konteks = vm.createContext({
    window, ResizeObserver, console, Math, Number, Object, Array, isFinite, isNaN,
    document: { documentElement: { clientWidth: 396 }, getElementById: id => elemen[id] || null },
    getTerminalChartTheme: () => ({}), calcYoYSeries: a => a.map(() => null), ttmSum: a => a, keteranganKosong: () => '',
    getOrBuildFinData: () => F, active: 'AADI',
  });
  vm.runInContext([
    potong('const satuan = ', '\n\n'),
    potong('const TR_BLN = ', '/* opsi angka tampilan'),
    potong('function AvMini(canvas, opt) {', '/* ---------- kartu Income Statement'),
    potong('const FCH = {', 'window.shiftTerminalChart'),
    potong('function _finDestroyCharts() {', 'function _finClearAll()'),
    potong('function profilSatuan(){', 'function renderProfileSummary'), potong('const _fmtUang = ', 'const _nf ='),
    potong('function drawIncome(code) {', 'function drawBalance(code)'),
    potong('function wireFinCards() {', "  bind('bsTabs'"),
    '}\nthis.FCH = FCH;',
  ].join('\n'), konteks);
  return { konteks, pendengar, pengamat, pasangHalaman };
}

test('grafik digambar di kanvas baru sesudah halaman dipasang ulang', () => {
  const { konteks, pendengar, pengamat, pasangHalaman } = siapkan();
  const lama = pasangHalaman();
  konteks.drawIncome('AADI');
  assert.ok(lama.isChart.batang > 0);

  const baru = pasangHalaman();
  konteks._finDestroyCharts(); // langkah pembersihan di bootTerminal()
  konteks.drawIncome('AADI');
  assert.ok(baru.isChart.batang > 0, 'kanvas baru kosong');
  assert.equal(pendengar.resize.size, 1, 'pendengar resize lama tertinggal');
  assert.equal(pendengar.mouseup.size, 1, 'pendengar mouseup lama tertinggal');
  assert.equal(pengamat.size, 1, 'ResizeObserver lama tertinggal');
});

test('bootTerminal melepas grafik Fundamental sebelum render pertama', () => {
  const boot = potong('function bootTerminal(){', 'window.bootTerminal = bootTerminal');
  assert.ok(boot.indexOf('_finDestroyCharts()') > 0);
  assert.ok(boot.indexOf('_finDestroyCharts()') < boot.indexOf('setEmiten(start)'));
});

test('pilihan metrik mengikuti tombol yang menyala di halaman baru', () => {
  const { konteks, pasangHalaman } = siapkan();
  pasangHalaman();
  konteks.wireFinCards();
  konteks.FCH.isM = 'ni_q'; // pengguna memilih Net Profit lalu pindah halaman
  pasangHalaman();
  konteks.wireFinCards();
  assert.equal(konteks.FCH.isM, 'rev_q');
});

test('ukuran kanvas tidak bergantung pada CSS yang datang terlambat', () => {
  const { konteks, pasangHalaman } = siapkan();
  const { isChart } = pasangHalaman();
  konteks.drawIncome('AADI');
  assert.equal(isChart.style.width, '100%');
  assert.equal(isChart.style.height, '100%');
});

test('grafik digambar lagi setelah peramban memulihkan kanvas', () => {
  const { konteks, pasangHalaman } = siapkan();
  const { isChart } = pasangHalaman();
  konteks.drawIncome('AADI');
  isChart.batang = 0;
  isChart.pendengar.contextrestored();
  assert.ok(isChart.batang > 0);
});
