import assert from 'node:assert/strict';
import test from 'node:test';
import { BAGIAN, BAWAAN, DAFTAR, TEGAS, TEMPLAT_MAKS, WARNA, alasPekat, warnaJarang, bacaTampilan, bacaTemplat, barisTampil, bawaan, gabungWarna, hapusTemplat, letakLabel, rapikan, simpanTampilan, simpanTemplat, teksTanggal, teksVolume, temaDengan, tintaDi, uraiWarna } from '../../resources/js/terminal/grafik/pengaturan.mjs';
import { lukisCandle } from '../../resources/js/terminal/grafik/candle.mjs';

const gudang = () => { const m = new Map(); globalThis.localStorage = { getItem: k => m.get(k) ?? null, setItem: (k, v) => m.set(k, String(v)) }; return m; };
const T = { bg: '#08110D', grid: 'g', axis: 'a', muted: 'm', text: 't', cross: 'c', up: '#34D399', dn: '#F87171', volUp: 'vu', volDn: 'vd' };

test('setiap baris dialog punya pilihan yang dikenal, dan setiap pilihan punya baris', () => {
  const isi = BAGIAN.flatMap(b => b.isi), k = new Set(isi.map(b => b.k).filter(Boolean));
  assert.deepEqual(Object.keys(BAWAAN).filter(x => !k.has(x)), []);
  isi.forEach(b => { if (b.k) assert.ok(b.k in BAWAAN, b.k); if (b.jenis === 'pilih') assert.ok(DAFTAR[b.k].some(([v]) => v === BAWAAN[b.k]), b.k); });
  BAGIAN.forEach(b => { const d = b.isi.map(x => (x.judul ? `judul ${x.judul}` : x.t)); assert.equal(new Set(d).size, d.length, b.nama); });
  const warna = new Set(isi.flatMap(b => [...(b.warna ?? []), ...(b.warnaLagi?.({ tampil: { latar: 'gradasi' } }) ?? [])])); assert.deepEqual(WARNA.filter(w => !warna.has(w)), []);
});

test('tanpa pengaturan, warnanya memakai tampilan tegas di kedua tema, dan garis bantunya mati', () => {
  assert.deepEqual([BAWAAN.tegak, BAWAAN.datar], [false, false]); assert.deepEqual(Object.keys(TEGAS.gelap), Object.keys(TEGAS.terang));
  for (const [terang, G] of [[false, TEGAS.gelap], [true, TEGAS.terang]]) {
    const t = temaDengan(T, bawaan(), terang); Object.keys(G).forEach(k => assert.equal(t[k], G[k], k)); assert.equal(alasPekat(terang), G.bg);
    assert.deepEqual([t.tegak, t.datar, t.tepiNaik, t.sumbuTurun, t.garis], ['g', 'g', G.up, G.dn, null]);
  }
});

test('pengaturan yang sudah disimpan menang atas tampilan tegas', () => {
  const lama = rapikan({ tegak: true, datar: true, warna: { gelap: { naik: '#123456', latar: '#0a0a0a', pemisah: '#445566' } } }), t = temaDengan(T, lama, false);
  assert.deepEqual([lama.tegak, lama.datar, t.up, t.bg, t.sekat, t.dn], [true, true, '#123456', '#0a0a0a', '#445566', TEGAS.gelap.dn]);
});

test('angka sumbu, candle, dan pemisah panel cukup kontras dengan latarnya', () => {
  const terang = h => { const [r, g, b] = [1, 3, 5].map(i => parseInt(h.slice(i, i + 2), 16) / 255).map(v => (v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4)); return 0.2126 * r + 0.7152 * g + 0.0722 * b; };
  const beda = (a, b) => { const [x, y] = [terang(a), terang(b)].sort((p, q) => q - p); return (x + 0.05) / (y + 0.05); };
  for (const G of Object.values(TEGAS)) { assert.ok(beda(G.muted, G.bg) >= 7); assert.ok(beda(G.up, G.bg) >= 4 && beda(G.dn, G.bg) >= 4); assert.ok(beda(G.sekat, G.bg) >= 2.5); }
});

test('warna terang dan gelap terpisah, tepi dan sumbu mengikuti badan', () => {
  const t = bawaan(); t.warna.gelap.naik = '#ffffff';
  assert.equal(temaDengan(T, t, false).tepiNaik, '#ffffff'); assert.equal(temaDengan(T, t, true).tepiNaik, TEGAS.terang.up);
  t.warna.gelap.tepiNaik = '#000000'; assert.equal(temaDengan(T, t, false).sumbuNaik, '#ffffff'); assert.equal(temaDengan(T, t, false).tepiNaik, '#000000');
});

test('isi simpanan yang rusak atau asing dibuang', () => {
  assert.deepEqual(rapikan(null), bawaan()); assert.deepEqual(rapikan('x'), bawaan());
  const t = rapikan({ letak: 'atas', desimal: 9, tegak: 'ya', datar: 1, kanan: 10, latarTulisan: 999, asing: 1, hari: true, warna: { gelap: { naik: 'red;background:url(x)', turun: '#abc', asing: '#fff' }, terang: 5 } });
  assert.deepEqual([t.letak, t.desimal, t.tegak, t.kanan, t.latarTulisan, t.hari, 'asing' in t], ['kanan', null, false, 10, 100, true, false]); assert.deepEqual(t.warna, { gelap: { turun: '#abc' }, terang: {} });
});

test('tampilan dan templat disimpan per akun', () => {
  gudang(); assert.deepEqual(bacaTampilan(1), bawaan()); assert.ok(simpanTampilan(1, { ...bawaan(), letak: 'kiri' })); assert.equal(bacaTampilan(1).letak, 'kiri'); assert.equal(bacaTampilan(2).letak, 'kanan');
  assert.equal(simpanTemplat(1, '  ', bawaan()), null); simpanTemplat(1, 'Putih', bawaan()); assert.equal(simpanTemplat(1, 'putih', { ...bawaan(), hari: true }).length, 1); assert.equal(bacaTemplat(1)[0].isi.hari, true); assert.equal(bacaTemplat(2).length, 0);
  for (let i = 1; i < TEMPLAT_MAKS; i++) assert.ok(simpanTemplat(1, `T${i}`, bawaan())); assert.equal(simpanTemplat(1, 'lebih', bawaan()), null); assert.equal(hapusTemplat(1, 'putih').length, TEMPLAT_MAKS - 1);
  globalThis.localStorage = { getItem() { throw new Error(); }, setItem() { throw new Error(); } }; assert.deepEqual(bacaTampilan(1), bawaan()); assert.equal(simpanTampilan(1, bawaan()), false); delete globalThis.localStorage;
});

test('tanggal, volume, dan warna ditulis benar', () => {
  const g = f => teksTanggal('2026-12-09', f); assert.deepEqual(DAFTAR.format.map(([k]) => g(k)), ['9 Des 2026', "9 Des '26", 'Des 9, 2026', '09/12/2026', '09-12-2026', '2026-12-09']); assert.equal(teksTanggal('2026-12-29', 'panjang', true), 'Sel, 29 Des 2026'); assert.equal(teksTanggal(undefined), '');
  assert.deepEqual([950, 12345, 5e6, 1.234e9, 2e12, 999999, null].map(teksVolume), ['950', '12,3K', '5M', '1,23B', '2T', '1M', '–']);
  assert.deepEqual(uraiWarna('rgba(16, 25, 20, 0.5)'), { hex: '#101914', alfa: 0.5 }); assert.equal(gabungWarna('#101914', 0.5), '#10191480'); assert.equal(gabungWarna('#101914', 1), '#101914'); assert.deepEqual([tintaDi('#ffffff'), tintaDi('#101914')], ['#07110c', '#fff']);
});

test('baris yang tidak berpengaruh disembunyikan bersama judulnya', () => {
  const nama = p => barisTampil(BAGIAN[0].isi, { tampil: BAWAAN, ...p }).map(b => b.t ?? `# ${b.judul}`);
  assert.deepEqual(nama({ jenis: 'candle', vol: false }), ['# Candle', 'Warna menurut penutupan sebelumnya', 'Badan', 'Garis tepi', 'Sumbu', '# Harga', 'Desimal harga']);
  assert.deepEqual(nama({ jenis: 'line', vol: true }), ['Naik dan turun', 'Garis harga', 'Tebal garis', 'Batang volume', '# Harga', 'Desimal harga']);
});

test('warna watermark hanya ditawarkan kalau watermarknya tampil', () => {
  const b = BAGIAN.find(x => x.k === 'kanvas').isi.find(x => x.k === 'airmark'), w = airmark => b.warnaLagi({ tampil: { ...BAWAAN, airmark } });
  assert.equal(b.warna, undefined); assert.deepEqual([w('mati'), w('kode'), w('lengkap')], [[], ['airmark'], ['airmark']]);
});

test('label harga yang berdempetan tetap urut, terpisah, dan tidak keluar panel', () => {
  assert.deepEqual(letakLabel([9], 20, 8, 78), [9]); assert.deepEqual(letakLabel([50, 10, 200], 20, 8, 300), [50, 10, 200]);
  assert.deepEqual(letakLabel([50, 45, 55], 20, 8, 300), [50, 30, 70]);
  assert.deepEqual(letakLabel([15, 12, 10, 60], 20, 8, 78), [48, 28, 8, 68]); assert.deepEqual(letakLabel([76, 77], 20, 8, 78), [58, 78]);
  assert.deepEqual(letakLabel([20, 20, 20], 20, 8, 30), [10, 30, null]);
  for (let a = 8; a <= 78; a += 7) for (let b = 8; b <= 78; b += 5) for (let c = 8; c <= 78; c += 9) for (let d = 8; d <= 78; d += 11) {
    const y = [a, b, c, d], h = letakLabel(y, 23, 8, 78), u = [0, 1, 2, 3].sort((i, j) => h[i] - h[j]);
    assert.ok(h.every(v => v >= 8 - 1e-9 && v <= 78 + 1e-9), `${y} ${h}`); for (let k = 1; k < 4; k++) assert.ok(h[u[k]] - h[u[k - 1]] >= 23 - 1e-9 && y[u[k]] >= y[u[k - 1]], `${y} ${h}`);
  }
});

test('candle: badan, tepi, dan sumbu bisa berbeda warna atau dimatikan', () => {
  const rekam = gaya => { const d = []; const ctx = { fillStyle: '', fillRect(x, y, w, h) { d.push([this.fillStyle, x, y, w, h].join()); } }; lukisCandle(ctx, 1, { x: 10, o: 30, h: 10, l: 50, c: 20, badan: 7, sumbu: 1, warna: 'B', gaya }); return d; };
  assert.deepEqual(rekam(null), ['B,10,10,1,10', 'B,10,30,1,20', 'B,7,20,7,10']);
  assert.deepEqual(rekam({ isi: true, tepi: false, sumbu: 'S' }), ['S,10,10,1,10', 'S,10,30,1,20', 'B,7,20,7,10']);
  assert.deepEqual(rekam({ isi: false, tepi: 'T', sumbu: false }), ['T,7,20,7,1', 'T,7,29,7,1', 'T,7,20,1,10', 'T,13,20,1,10']);
  assert.deepEqual(rekam({ isi: false, tepi: false, sumbu: 'S' }), ['S,10,10,1,40']);
});

test('warna garis baru memakai yang paling jarang dipakai', () => {
  const p = ['a', 'b', 'c', 'd'], pakai = ['a', 'b'], hasil = []; for (let i = 0; i < 6; i++) { const w = warnaJarang(p, pakai); pakai.push(w); hasil.push(w); }
  assert.deepEqual(hasil, ['c', 'd', 'a', 'b', 'c', 'd']);
});
