// node --test tests/js/terminal-warna-grafik.test.mjs
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const mesin = readFileSync(new URL('../../resources/js/terminal/avenir-terminal-engine.js', import.meta.url), 'utf8');
const potong = (awal, akhir) => mesin.slice(mesin.indexOf(awal), mesin.indexOf(akhir));
const kode = potong('const WARNA_TERANG', 'function updateTerminalChartTheme');
const buat = terang => new Function('temaTerang', `${kode}; return { warnaGrafik, WARNA_TERANG };`)(() => terang);

const cahaya = hex => {
  const [r, g, b] = [1, 3, 5].map(i => parseInt(hex.slice(i, i + 2), 16) / 255)
    .map(v => (v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4));
  return 0.2126 * r + 0.7152 * g + 0.0722 * b;
};
const kontras = (a, b) => { const [x, y] = [cahaya(a), cahaya(b)].sort((p, q) => q - p); return (x + 0.05) / (y + 0.05); };

test('warna seri terbaca di kartu putih saat tema terang', () => {
  const { warnaGrafik, WARNA_TERANG } = buat(true);
  Object.keys(WARNA_TERANG).filter(w => w.startsWith('#')).forEach(w => {
    assert.ok(kontras(warnaGrafik(w), '#ffffff') >= 4.5, `${w} menjadi ${warnaGrafik(w)}`);
  });
  assert.equal(warnaGrafik('#E09A63'), warnaGrafik('#e09a63'));
});

test('tema gelap dan warna lain tidak berubah', () => {
  const gelap = buat(false);
  Object.keys(gelap.WARNA_TERANG).forEach(w => assert.equal(gelap.warnaGrafik(w), w));
  assert.equal(buat(true).warnaGrafik('#123456'), '#123456');
  assert.equal(buat(true).warnaGrafik(undefined), undefined);
});
