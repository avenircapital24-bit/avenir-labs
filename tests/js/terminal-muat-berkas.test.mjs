import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import { ALAMAT_DATA, ALAMAT_MESIN, muatBerkas, unduhDuluan } from '../../resources/js/terminal/muat-berkas.mjs';

const dokumen = mesinDimuat => {
  const isi = [];
  return {
    isi, head: { appendChild: l => isi.push(l) },
    createElement: () => ({ atr: {}, setAttribute(k, v) { this.atr[k] = v; }, remove() { isi.splice(isi.indexOf(this), 1); } }),
    querySelectorAll: () => [...isi],
    getElementById: () => (mesinDimuat ? { getAttribute: () => 'true' } : null),
  };
};

test('data dan mesin mulai diunduh bersamaan, alamat mesin tetap supaya bisa disimpan browser', () => {
  const d = dokumen(false);
  unduhDuluan(d, 7);
  assert.deepEqual(d.isi.map(l => [l.rel, l.as, l.href]), [['preload', 'script', `${ALAMAT_DATA}?v=7`], ['preload', 'script', ALAMAT_MESIN]]);
  unduhDuluan(d, 8);
  assert.deepEqual(d.isi.map(l => l.href), [`${ALAMAT_DATA}?v=8`, ALAMAT_MESIN]);
});

test('mesin yang sudah berjalan tidak diunduh lagi', () => {
  const d = dokumen(true);
  unduhDuluan(d, 7);
  assert.deepEqual(d.isi.map(l => l.href), [`${ALAMAT_DATA}?v=7`]);
});

test('berkas yang gagal dicoba lagi dengan alamat baru, lalu menyerah sesudah empat kali', async () => {
  const minta = [], jeda = [];
  const tunda = async ms => { jeda.push(ms); };
  await muatBerkas(async u => { minta.push(u); if (minta.length < 3) throw new Error('putus'); }, ALAMAT_MESIN, 'x', tunda);
  assert.equal(minta[0], ALAMAT_MESIN);
  assert.match(minta[1], /engine\.js\?v=\d+$/);
  assert.deepEqual(jeda, [1500, 4000]);
  let n = 0;
  await assert.rejects(muatBerkas(async () => { n++; throw new Error('mati'); }, `${ALAMAT_DATA}?v=1`, 'x', tunda), /mati/);
  assert.equal(n, 4);
});

test('halaman memakai alamat yang sama untuk unduhan awal dan skripnya', () => {
  const v = fs.readFileSync(new URL('../../resources/js/Pages/AvenirTerminal/Index.vue', import.meta.url), 'utf8');
  assert.match(v, /unduhDuluan\(document, versiData\)/);
  assert.match(v, /muatBerkas\(fetchScript, `\$\{ALAMAT_DATA\}\?v=\$\{versiData\}`/);
  assert.equal(v.match(/initTerminalApp\(loadScriptWithFallback, versiData\)/g).length, 2);
});
