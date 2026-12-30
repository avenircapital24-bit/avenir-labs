import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';

// Kartu Cash Flow: FCF adalah arus kas operasi dikurangi capex, dan kalau belum bisa dihitung kartunya menulis alasannya.
const src = fs.readFileSync(new URL('../../resources/js/terminal/avenir-terminal-engine.js', import.meta.url), 'utf8');
const potong = (awal, akhir) => {
  const i = src.indexOf(awal), j = src.indexOf(akhir, i);
  assert.ok(i >= 0 && j > i, `Penanda tidak ada: ${awal}`);
  return src.slice(i, j);
};

function gambar(Q, { m = 'fcf', b = 'q', sec = 'D' } = {}) {
  const wadah = { style: {} };
  const el = { cfChart: { closest: () => wadah, getContext: () => null }, cfHead: { innerHTML: '' }, cfNote: { innerHTML: '' } };
  let seri = null;
  const tombol = { dataset: { m: 'fcf' }, style: {} };
  const k = vm.createContext({
    Math, Number, Array, isFinite, FCH: { cfM: m, cfB: b }, getOrBuildFinData: () => ({ ...Q, sec }), getSecCode: s => s,
    AvMini: () => ({ set: (L, s) => { seri = s; } }), _fmtM: v => String(v), _leg: () => '', trQ: s => s,
    document: { getElementById: id => el[id], querySelectorAll: () => [tombol] },
  });
  vm.runInContext([potong('function nomorKuartal(Q, k) {', 'function getOrBuildFinData'), potong('/** Kenapa FCF-nya belum ada', '/* ---------- rasio pasar')].join('\n') + '\ndrawCashflow("BEEF");', k);
  return { data: Array.from(seri[0]?.data ?? []), kepala: el.cfHead.innerHTML, catatan: el.cfNote.innerHTML, grafik: wadah.style.display, tombol: tombol.style.display };
}
const L = ['25 Q1', '25 Q2', '25 Q3', '25 Q4'];

test('FCF kuartalan dan setahun dihitung dari capex, termasuk capex nol dan capex yang dikoreksi turun', () => {
  const Q = { labels: L, cfo: [100, 50, 80, 20], cfi: [-30, -10, -5, -40], cff: [0, 0, 0, 0], capex: [30, 0, -5, 40], fcf: [70, 50, 85, -20], fcf_ttm: [null, null, null, 185] };
  const kuartal = gambar(Q);
  assert.deepEqual(kuartal.data, [70, 50, 85, -20]);
  assert.equal(kuartal.grafik, '');
  assert.deepEqual(gambar(Q, { b: 'ttm' }).data, [null, null, null, 185]);
  assert.match(kuartal.catatan, /FCF = CFO dikurangi capex/);
  assert.doesNotMatch(kuartal.catatan, /CFO \+ CFI/);
});

test('kuartal yang capex-nya belum ada tetap kosong, tidak memakai total arus investasi', () => {
  assert.deepEqual(gambar({ labels: L, cfo: [100, 50, 80, 20], cfi: [-30, -10, -5, -40], cff: [], capex: [null, null, 10, 40], fcf: [null, null, 70, -20] }).data, [null, null, 70, -20]);
});

test('kartu menulis alasannya kalau FCF belum bisa dihitung, dan grafiknya kembali di pilihan lain', () => {
  const Q = { labels: L, cfo: [100, 50, 80, 20], cfi: [-30, -10, -5, -40], cff: [], capex: [null, null, null, null], fcf: [null, null, null, null] };
  const r = gambar(Q);
  assert.equal(r.grafik, 'none');
  assert.match(r.kepala, /arus kas BEEF dari xlsx IDX belum masuk/);
  assert.match(gambar({ ...Q, capex: [null, 5, null, 5], fcf: [null, 45, null, 15] }, { b: 'ttm' }).kepala, /belum lengkap empat kuartal/);
  const operasi = gambar(Q, { m: 'cfo' });
  assert.equal(operasi.grafik, '');
  assert.deepEqual(operasi.data, [100, 50, 80, 20]);
});

test('FCF disembunyikan untuk emiten keuangan', () => {
  assert.equal(gambar({ labels: L, cfo: [1, 1, 1, 1], cfi: [], cff: [], capex: [1, 1, 1, 1] }, { sec: 'G' }).tombol, 'none');
});
