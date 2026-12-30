import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';

const src = fs.readFileSync(new URL('../../public/js/avenir-indicators.js', import.meta.url), 'utf8');
const napas = async () => { for (let i = 0; i < 12; i++) await Promise.resolve(); };
const ma = (n, on = true) => ({ id: 'ma', params: { n }, on, color: '#e0a940' }), vol = { id: 'vol', params: {}, on: true };
const ringkas = daftar => daftar.map(x => `${x.type ?? x.id}${x.params?.n ?? ''}${x.on === false ? '-' : ''}`).join(',');

/** Peladen tiruan dengan jawaban yang bisa ditahan, dan grafik tiruan yang bisa dibuat ulang seperti saat pindah menu. */
function siapkan({ simpanan = null, tahan = false, gagal = false } = {}) {
  const S = { simpanan, gagal, put: [], antre: [], jeda: new Map(), id: 1 };
  const jawab = (isi, status = 200) => ({ ok: status < 400, status, json: async () => isi });
  const fetch = (url, o) => new Promise(res => {
    assert.equal(url, '/api/terminal/chart-indicators');
    const jalan = () => {
      if (S.gagal) return res(jawab({}, S.gagal));
      if (o.method === 'PUT') { S.simpanan = JSON.parse(o.body).indicators; S.put.push(ringkas(S.simpanan.items)); }
      res(jawab({ success: true, indicators: S.simpanan }));
    };
    if (S.tahan) S.antre.push(jalan); else jalan();
  });
  S.tahan = tahan;
  const akar = { fetch, console: { warn() {} }, setTimeout: (f, ms) => { S.jeda.set(S.id, { f, ms }); return S.id++; }, clearTimeout: k => S.jeda.delete(k), addEventListener() {} };
  akar.window = akar; vm.createContext(akar); vm.runInContext(src, akar);
  const grafik = () => { const G = { n: 0, daftar: [], riwayat: 0, inds: () => G.daftar, mulaiRiwayat() { G.riwayat++; },
    addInd(type, params, lain = {}) { const x = { id: `i${G.n++}`, type, params, on: true, color: lain.color || '#e0a940' }; if (type === 'vol') delete x.color; G.daftar.push(x); akar.AvInd.onInds(); return x; },
    removeInd(k) { G.daftar = G.daftar.filter(x => x.id !== k); akar.AvInd.onInds(); }, toggleInd(k) { const x = G.daftar.find(z => z.id === k); x.on = !x.on; akar.AvInd.onInds(); }, clearInds() { G.daftar = []; akar.AvInd.onInds(); } }; return G; };
  let G = grafik(); akar.AvInd.bind({ getAVC: () => G, CH: {} });
  return { S, A: akar.AvInd, G: () => G, buat() { G = grafik(); return G; }, async jam() { const d = [...S.jeda.values()]; S.jeda.clear(); d.forEach(t => t.f()); await napas(); }, async lepas(k = 0) { S.antre.splice(k, 1)[0](); await napas(); } };
}
const isi = h => ringkas(h.G().daftar);

test('ganti emiten: set yang sama tetap terpasang, dan tidak disusun ulang', async () => {
  const h = siapkan({ simpanan: { v: 1, items: [ma(20), ma(50, false), vol] } });
  h.A.onSymbol('BBCA'); await napas(); assert.equal(isi(h), 'ma20,ma50-,vol');
  h.G().addInd('rsi', { n: 14 }); await h.jam(); assert.deepEqual(h.S.put, ['ma20,ma50-,vol,rsi14']);
  const id = h.G().daftar.map(x => x.id).join(); h.A.onSymbol('TLKM'); await napas(); assert.equal(isi(h), 'ma20,ma50-,vol,rsi14'); assert.equal(h.G().daftar.map(x => x.id).join(), id);
  h.buat(); h.A.onSymbol('ADRO'); assert.equal(isi(h), 'ma20,ma50-,vol,rsi14', 'grafik yang dibuat ulang langsung berisi, tanpa menunggu server'); assert.equal(h.S.put.length, 1);
});

test('akun baru memakai Volume tanpa menyimpannya, dan kosong yang disengaja tetap kosong', async () => {
  const h = siapkan(); h.A.onSymbol('BBCA'); await napas(); assert.equal(isi(h), 'vol'); await h.jam(); assert.equal(h.S.put.length, 0);
  h.G().clearInds(); await h.jam(); assert.deepEqual(h.S.put, ['']); assert.equal(h.S.simpanan.items.length, 0);
  h.A.onSymbol('TLKM'); await napas(); assert.equal(isi(h), '');
  const lain = siapkan({ simpanan: h.S.simpanan }); lain.A.onSymbol('ADRO'); await napas(); assert.equal(isi(lain), '', 'sesudah dimuat ulang pun tetap kosong');
});

test('perubahan sebelum simpanan datang ditambahkan, bukan menimpa simpanan', async () => {
  const h = siapkan({ simpanan: { v: 1, items: [ma(20), vol] }, tahan: true });
  h.A.onSymbol('BBCA'); assert.equal(isi(h), 'vol'); h.G().addInd('rsi', { n: 14 }); h.A.onSymbol('TLKM'); assert.equal(h.S.antre.length, 1); await h.jam(); assert.equal(h.S.put.length, 0);
  h.S.tahan = false; await h.lepas(); assert.equal(isi(h), 'ma20,vol,rsi14'); await h.jam(); assert.deepEqual(h.S.put, ['ma20,vol,rsi14']);
});

test('penyimpanan berurutan: yang lama tidak pernah datang sesudah yang baru', async () => {
  const h = siapkan({ simpanan: { v: 1, items: [vol] } }); h.A.onSymbol('BBCA'); await napas();
  h.S.tahan = true; h.G().addInd('rsi', { n: 14 }); await h.jam(); assert.equal(h.S.antre.length, 1);
  h.A.onSymbol('TLKM'); h.G().addInd('ma', { n: 50 }); h.A.onSymbol('ADRO'); await h.jam(); assert.equal(h.S.antre.length, 1, 'yang kedua menunggu yang pertama');
  await h.lepas(); await h.jam(); assert.equal(h.S.antre.length, 1); await h.lepas(); assert.deepEqual(h.S.put, ['vol,rsi14', 'vol,rsi14,ma50']); await h.jam(); assert.equal(h.S.antre.length, 0);
});

test('gagal memuat tidak menimpa simpanan, gagal menyimpan dicoba lagi', async () => {
  const h = siapkan({ simpanan: { v: 1, items: [ma(20), vol] }, gagal: 500 }); h.A.onSymbol('BBCA'); await napas(); h.G().addInd('rsi', { n: 14 }); await napas();
  h.S.gagal = false; await h.jam(); assert.equal(isi(h), 'ma20,vol,rsi14'); await h.jam(); assert.deepEqual(h.S.put, ['ma20,vol,rsi14']);
  h.S.gagal = 500; h.G().addInd('ma', { n: 200 }); await h.jam(); assert.equal(h.S.put.length, 1); h.S.gagal = false; await h.jam(); assert.deepEqual(h.S.put.at(-1), 'ma20,vol,rsi14,ma200');
  h.S.gagal = 419; h.G().clearInds(); await h.jam(); assert.equal(h.S.jeda.size, 0, 'sesi berakhir tidak dicoba terus');
});
