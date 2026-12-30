import assert from 'node:assert/strict';
import test from 'node:test';
import { bukaPengganti, lukisCandle, tahanNol } from '../../resources/js/terminal/grafik/candle.mjs';

const D = {
  close: [33, 32, null, 30, 27, 55, 40], high: [35, 35, null, 32, 27, 55, 44], low: [32, 31, null, 28, 27, 55, 38],
  kosong: [true, true, false, true, true, true, true], tanpaH: [false, false, false, false, false, true, false], tanpaL: [false, false, false, false, false, true, false],
};

test('badan candle tanpa pembukaan ditarik dari penutupan sebelumnya, di dalam rentang hari itu', () => {
  assert.equal(bukaPengganti(D, 1), 33);
  assert.equal(bukaPengganti(D, 3), 32, 'hari kosong dilewati');
  assert.equal(bukaPengganti(D, 6), 44, 'penutupan sebelumnya di atas High ditahan di High');
});

test('hari pertama, hari terkunci di satu harga, dan hari tanpa rentang tidak diberi badan', () => {
  assert.equal(bukaPengganti(D, 0), null);
  assert.equal(bukaPengganti(D, 4), null);
  assert.equal(bukaPengganti(D, 5), null);
});

test('candle dengan pembukaan pengganti punya badan selebar candle biasa', () => {
  const kotak = [], ctx = { fillStyle: '', fillRect: (...a) => kotak.push(a) };
  lukisCandle(ctx, 1, { x: 50, o: 10, h: 5, l: 40, c: 30, badan: 9, sumbu: 1, warna: '#f00' });
  assert.ok(kotak.some(([, y, l, t]) => l === 9 && y === 10 && t === 20));
});

test('sumbu harga tidak turun di bawah nol dan lebar rentangnya tetap', () => {
  assert.deepEqual(tahanNol(-20, 90), [0, 110]);
  assert.deepEqual(tahanNol(12, 40), [12, 40]);
});
