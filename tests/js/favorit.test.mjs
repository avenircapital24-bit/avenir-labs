import assert from 'node:assert/strict';
import test from 'node:test';
import { buatFavorit } from '../../resources/js/terminal/grafik/favorit.mjs';

const napas = async () => { for (let i = 0; i < 20; i++) await Promise.resolve(); }, F = (alat = [], jenis = [], indikator = []) => ({ alat, jenis, indikator });
/** Server tiruan per akun; jawabannya bisa ditahan. */
function siapkan({ server = {}, laci = {}, tahan = false } = {}) {
  const S = { server, put: [], antre: [], tahan, gagal: false, jeda: [], akun: null }, isi = F();
  const gudang = () => ({ getItem: k => laci[k] ?? null, setItem: (k, v) => { laci[k] = v; } });
  const minta = (metode, x) => new Promise((ya, tidak) => { const a = S.akun, jalan = () => { if (S.gagal) return tidak(new Error('500')); if (metode === 'PUT') { S.server[a] = structuredClone(x); S.put.push(structuredClone(x)); } ya(S.server[a] ? structuredClone(S.server[a]) : null); }; S.tahan ? S.antre.push(jalan) : jalan(); });
  const f = buatFavorit({ isi, gudang, minta, jeda: g => S.jeda.push(g) });
  return { S, isi, laci, f, masuk(a) { S.akun = a; f.mulai(a); }, async lepas() { S.antre.splice(0).forEach(g => g()); await napas(); }, async jam() { S.jeda.splice(0).forEach(g => g()); await napas(); } };
}

test('favorit mengikuti akun, bukan perangkat', async () => {
  const h = siapkan({ server: { b: F(['rect']) } }); h.masuk('a'); await napas(); h.f.tukar('alat', 'fib'); h.f.tukar('indikator', 'rsi'); await napas(); assert.deepEqual(h.S.server.a, F(['fib'], [], ['rsi']));
  h.masuk('b'); assert.deepEqual(h.isi.alat, [], 'favorit akun sebelumnya tidak boleh terlihat'); await napas(); assert.deepEqual(h.isi, F(['rect']));
  const lain = siapkan({ server: h.S.server }); lain.masuk('a'); await napas(); assert.deepEqual(lain.isi, F(['fib'], [], ['rsi']), 'perangkat lain mendapat favorit yang sama');
});

test('favorit lama di perangkat dibawa sekali ke akun yang belum punya', async () => {
  const laci = { 'avGrafik.bintang.v1': JSON.stringify({ alat: ['long'], jenis: ['line'] }), 'avInd.fav': '["macd"]' };
  const h = siapkan({ laci, server: { b: F() } }); h.masuk('a'); await napas(); assert.deepEqual(h.S.server.a, F(['long'], ['line'], ['macd']));
  h.f.tukar('alat', 'long'); h.f.tukar('jenis', 'line'); h.f.tukar('indikator', 'macd'); await napas(); const ulang = siapkan({ laci, server: h.S.server }); ulang.masuk('a'); await napas(); assert.deepEqual(ulang.isi, F(), 'yang sudah dikosongkan tidak muncul lagi');
  h.masuk('b'); await napas(); assert.deepEqual(h.isi, F()); 
});

test('bintang yang ditekan sebelum simpanan datang ditambahkan, bukan menimpa', async () => {
  const h = siapkan({ server: { a: F(['fib', 'rect']) }, tahan: true }); h.masuk('a'); h.f.tukar('alat', 'long'); assert.deepEqual(h.isi.alat, ['long']); assert.equal(h.S.put.length, 0);
  h.S.tahan = false; await h.lepas(); assert.deepEqual(h.S.server.a.alat, ['fib', 'rect', 'long']); assert.deepEqual(h.isi.alat, ['fib', 'rect', 'long']);
});

test('gagal memuat tidak menimpa simpanan, gagal menyimpan dicoba lagi, dan tidak tanpa henti', async () => {
  const h = siapkan({ server: { a: F(['fib']) } }); h.S.gagal = true; h.masuk('a'); await napas(); h.f.tukar('alat', 'long'); await napas(); assert.equal(h.S.put.length, 0);
  h.S.gagal = false; await h.jam(); assert.deepEqual(h.S.server.a.alat, ['fib', 'long']);
  h.S.gagal = true; h.f.tukar('jenis', 'line'); await napas(); for (let i = 0; i < 6; i++) await h.jam(); assert.equal(h.S.jeda.length, 0); assert.deepEqual(h.S.server.a.jenis, []);
  h.S.gagal = false; h.f.tukar('jenis', 'candle'); await napas(); assert.deepEqual(h.S.server.a.jenis, ['line', 'candle']);
});

test('kiriman berurutan, dan jawaban akun lama diabaikan sesudah ganti akun', async () => {
  const h = siapkan({ server: { a: F(), b: F(['rect']) } }); h.masuk('a'); await napas(); h.S.tahan = true; h.f.tukar('alat', 'fib'); h.f.tukar('alat', 'long'); await napas(); assert.equal(h.S.antre.length, 1);
  await h.lepas(); await h.lepas(); assert.deepEqual(h.S.put.map(x => x.alat), [['fib'], ['fib', 'long']]);
  h.f.tukar('alat', 'text'); h.masuk('b'); h.S.tahan = false; await h.lepas(); assert.deepEqual(h.isi.alat, ['rect']); assert.deepEqual(h.S.server.b.alat, ['rect']);
});

test('tamu hanya memakai perangkat, dan isi simpanan yang rusak dibuang', async () => {
  const h = siapkan({ laci: { 'avGrafik.favorit.v1:tamu': JSON.stringify({ alat: ['fib', 5, '<b>', 'fib'], jenis: 'x' }) } }); h.masuk(null); h.f.tukar('jenis', 'line'); await napas();
  assert.deepEqual(h.isi, F(['fib'], ['line'])); assert.equal(h.S.put.length + h.S.antre.length, 0);
});
