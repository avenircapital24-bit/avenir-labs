// node --test tests/js/kontras-isi-riset.test.mjs
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const sumber = readFileSync(new URL('../../resources/js/Composables/useKontrasIsi.js', import.meta.url), 'utf8')
  .replace(/import[^\n]+\n/, '').replace(/^export /gm, '');
const { uraiWarna, warnaPengganti, latarTampil } = new Function(`${sumber}; return { uraiWarna, warnaPengganti, latarTampil };`)();
const w = uraiWarna;
const el = (gaya, parentElement = null) => ({ gaya: { backgroundImage: 'none', backgroundColor: 'rgba(0, 0, 0, 0)', ...gaya }, parentElement });
const latar = e => latarTampil(e, x => x.gaya);

test('teks gelap di kotak gelap menjadi terang', () => {
  assert.equal(warnaPengganti(w('rgb(23, 33, 26)'), w('rgb(15, 31, 23)')), '#f4f8f5');
});

test('teks putih di kotak muda menjadi gelap', () => {
  assert.equal(warnaPengganti(w('rgb(244, 248, 245)'), w('rgb(240, 253, 244)')), '#17211a');
});

test('warna pilihan penulis yang terbaca dibiarkan', () => {
  assert.equal(warnaPengganti(w('rgb(52, 211, 153)'), w('rgb(15, 31, 23)')), null);
  assert.equal(warnaPengganti(w('rgb(185, 28, 28)'), w('rgb(255, 255, 255)')), null);
});

test('latar dibaca dari kotak terdekat yang berwarna', () => {
  const kotak = el({ backgroundColor: 'rgb(16, 23, 19)' }, el({ backgroundColor: 'rgb(255, 255, 255)' }));
  assert.deepEqual(latar(el({}, kotak)), [16, 23, 19, 1]);
  assert.deepEqual(latar(el({ backgroundImage: 'linear-gradient(135deg, rgb(10, 20, 30), rgb(20, 30, 40))' })), [15, 25, 35, 1]);
  assert.equal(latar(el({ backgroundImage: 'url("a.jpg")' })), null);
});
