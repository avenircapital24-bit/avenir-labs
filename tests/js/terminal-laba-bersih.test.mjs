import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';

const src = fs.readFileSync(new URL('../../resources/js/terminal/avenir-terminal-engine.js', import.meta.url), 'utf8');
const potong = (awal, akhir) => {
  const i = src.indexOf(awal), j = src.indexOf(akhir, i);
  assert.ok(i >= 0 && j > i, `Penanda tidak ada: ${awal}`);
  return src.slice(i, j);
};

// ASII 1Q26 dan 2Q26: laba bersih seluruhnya berbeda dari bagian pemilik induk.
function tabel(F) {
  const el = Object.fromEntries(['faGrowth', 'faQuality', 'faDupont'].map(i => [i, { innerHTML: '', style: {} }]));
  const k = vm.createContext({ Math, Number, isFinite, Boolean, document: { getElementById: i => el[i] ?? null }, trNum: (v, d) => v.toFixed(d), trQ: String, trTgl: String, _fmtM: String,
    getOrBuildFinData: () => F, getFin: () => F, window: {} });
  k.createSafeDOMProxy = i => k.document.getElementById(i);
  const rumus = potong('function nomorKuartal(', 'function ttmPada(') + potong('function fnLast(', 'function drawFundAnalysis(');
  vm.runInContext(rumus + potong('function drawFundAnalysis(', '  /* ---------- 3. posisi terhadap') + potong('  /* ---------- 4. kualitas', '  /* ---------- 5. ringkasan') + '\n}\ndrawFundAnalysis("ASII");', k);
  return Object.fromEntries(Object.entries(el).map(([i, e]) => [i, e.innerHTML.replace(/<[^>]+>/g, '|').replace(/\|+/g, '|')]));
}
const F = { labels: ['25 Q3', '25 Q4', '26 Q1', '26 Q2'], rev_q: [100, 100, 100, 100], ni_q: [40, 50, 50, 50], po_q: [30, 40, 40, 40], eq: [500, 500, 500, 500], as: [900, 900, 900, 900], roe: [30], der: [0.8] };

test('Laba bersih dan laba pemilik induk berisi angkanya masing-masing, dan porsi induk dihitung dari keduanya', () => {
  const t = tabel(F);
  assert.match(t.faGrowth, /\|Laba bersih\|50\|/);
  assert.match(t.faGrowth, /\|Laba pemilik induk\|40\|/);
  assert.match(t.faQuality, /\|Laba milik pemilik induk\|80,0%\|/);
  assert.match(t.faDupont, /Margin laba bersih\|37,50%/, 'dasar margin dan ROE tidak berubah: laba pemilik induk');
});

test('tanpa laba pemilik induk, laba bersihnya tetap tampil', () => {
  assert.match(tabel({ ...F, po_q: [] }).faGrowth, /\|Laba bersih\|50\|.*\|Laba pemilik induk\|tidak tersedia/);
});
