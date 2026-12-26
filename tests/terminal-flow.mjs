// node tests/terminal-flow.mjs, hitungan menu Flow Terminal dengan data karangan.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import * as H from '../resources/js/terminal/flow/hitung.mjs';
import { harga, persen, poin, rentang, ringkas, tanda, tanggal } from '../resources/js/terminal/flow/format.mjs';
import { sebaran } from '../resources/js/Pages/AvenirTerminal/Partials/Flow/sebaran.js';

const dekat = (a, b, e = 1e-6) => assert.ok(Math.abs(a - b) <= e, `${a} seharusnya ${b}`);
const hari = n => { const r = []; for (let t = Date.UTC(2026, 0, 1); r.length < n; t += 864e5) if (![0, 6].includes(new Date(t).getUTCDay())) r.push(new Date(t).toISOString().slice(0, 10)); return r; };
const sesi = (d, isi) => ({ d, isi: new Map(Object.entries(isi)) });
const D = hari(120);

/* Kiriman server dibuka kembali persis. */
{
  const r = H.buka({ symbol: 'UJIX', broker: { kode: ['AK', 'YP'], hari: [[D[0], [0, 100, 40, 10, 4, 2, 1, 1, 40, 100, 4, 10, 3, 5]]] }, tekanan: [[D[0], 0.5]], registri: { AK: ['UBS', 'foreign', 'institutional'] }, harga: { d: [D[0]], c: [100], vol: [1], val: [1], fb: [null], fs: [null], akhir: D[0] } });
  assert.deepEqual(r.sesi[0].isi.get('YP'), [40, 100, 4, 10, 3, 5]); assert.equal(r.reg.AK.nama, 'UBS'); dekat(r.indeks[0].nilai, 103);
  const kosong = H.buka({ symbol: 'UJIX', broker: null, tekanan: [], registri: {}, harga: { d: [], c: [], vol: [], val: [], fb: [], fs: [], akhir: null } }); assert.equal(kosong.sesi.length, 0);
}

/* Indeks: pembanding hanya dari masa lalu, dan laju yang tetap terbaca netral. */
{
  const t = D.map((d, i) => [d, 0.05]); const r = H.indeks(t);
  assert.equal(r[19].status, null); assert.equal(r[20].status, 'netral'); dekat(r[119].selisih, 0); dekat(r[119].dorong, 0);
  const naik = t.map(([d, x], i) => [d, i >= 115 ? 0.6 : x]); assert.equal(H.indeks(naik)[119].status, 'akumulasi');
  const turun = t.map(([d, x], i) => [d, i >= 115 ? -0.6 : x]); assert.equal(H.indeks(turun)[119].status, 'distribusi');
  const a = H.indeks(naik.slice(0, 118)), b = H.indeks(naik); assert.deepEqual(b.slice(0, 118), a, 'sesi baru tidak boleh mengubah nilai lama');
  assert.equal(H.status(4, -1), 'akumulasi-lemah'); assert.equal(H.status(-4, 1), 'distribusi-reda'); assert.equal(H.status(1, 0.2), 'netral');
}

/* Bobot: satu order besar mengalahkan seribu order kecil dengan nilai yang sama. */
{
  const s = sesi(D[0], { AK: [1000, 0, 10, 0, 1, 0], YP: [0, 1000, 0, 10, 0, 1000] }), p = H.porsiTekanan(s.isi);
  dekat(p.get('AK') + p.get('YP'), (1e6 - 1e3) / (1e6 + 1e3)); assert.ok(p.get('AK') > 0.99);
  const q = H.penyumbang([s, s]); assert.equal(q[0].kode, 'AK'); dekat(q[0].poin, 12 * p.get('AK'));
}

/* Ringkasan: harga selalu harga transaksi di sisinya, bukan selisih dibagi selisih. */
{
  const m = H.jumlahkan([sesi(D[0], { AK: [120_000, 99_000, 10, 9, 1, 1], YP: [99_000, 120_000, 9, 10, 1, 1] })]), r = H.ringkasan(m, true);
  assert.equal(r.beli[0].kode, 'AK'); assert.equal(r.beli[0].nilai, 21_000); assert.equal(r.beli[0].lot, 1); dekat(r.beli[0].rata, 120); dekat(r.jual[0].rata, 120);
  assert.equal(r.total, 219_000); assert.equal(H.ringkasan(m, false).beli.length, 2); dekat(r.beli.reduce((s, x) => s + x.nilai, 0), r.jual.reduce((s, x) => s + x.nilai, 0));
}

/* P/L: persediaan berjalan, beli dulu, sisanya barang lama tanpa P/L. */
{
  const s = [sesi(D[0], { AK: [100_000, 0, 10, 0, 1, 0] }), sesi(D[1], { AK: [60_000, 120_000, 5, 10, 1, 1] }), sesi(D[2], { AK: [0, 130_000, 0, 10, 0, 1] })];
  const p = H.posisi(s.slice(0, 2), 125)[0]; const modal = 160_000 / 15;
  dekat(p.realisasi, 120_000 - modal * 10); assert.equal(p.lot, 5); dekat(p.rata, modal / 100); dekat(p.belum, 5 * 100 * 125 - modal * 5); dekat(p.total, p.realisasi + p.belum);
  const q = H.posisi(s, 125)[0]; assert.equal(q.lot, 0); assert.equal(q.lama, 5); assert.equal(q.belum, 0); dekat(q.realisasi, 120_000 - modal * 10 + 65_000 - modal * 5); assert.equal(q.rata, null);
}

/* Asing: lembar dikali harga rata-rata, hari tanpa data tetap kosong. */
{
  const h = { d: D.slice(0, 3), c: [100, 110, 120], vol: [1000, 1000, 1000], val: [100_000, 110_000, 120_000], fb: [600, null, 100], fs: [100, null, 300] }, r = H.asing(h, D[0], D[2]);
  assert.deepEqual(r.map(x => x.net), [50_000, null, -24_000]); assert.deepEqual(r.map(x => x.kum), [50_000, null, 26_000]); dekat(r[0].porsi, 0.35);
}

/* Tanggal, celah data, dan aksi korporasi. */
{
  const s = [0, 1, 4].map(i => sesi(D[i], { AK: [1, 1, 1, 1, 1, 1] })), h = { d: D.slice(0, 6), c: [1000, 1010, 205, 206, 207, 208] };
  assert.equal(H.posisiSesi(s, null), 2); assert.equal(H.posisiSesi(s, D[3]), 1); assert.equal(H.posisiSesi(s, '2020-01-01'), -1);
  assert.deepEqual(H.bolong(h, s, D[0], D[4]), [D[2], D[3]]); assert.equal(H.lompatan(h, D[0], D[5]), D[2]); assert.equal(H.lompatan(h, D[2], D[5]), null);
  assert.equal(H.ubahHarga(h, D[0], D[5]), null); dekat(H.ubahHarga(h, D[2], D[5]), 208 / 205 - 1); assert.equal(H.potong(s, h).sesi.length, 1);
}

/* Split sesudah sesi broker terakhir: posisi dinilai di basis harga yang sama dengan modalnya. */
{
  const h = { d: D.slice(0, 5), c: [1500, 1510, 1490, 300, 299] };
  assert.deepEqual(H.hargaNilai(h, D[1]), { d: D[1], c: 1510, lompat: D[3] }); assert.deepEqual(H.hargaNilai(h, D[3]), { d: D[4], c: 299, lompat: null });
  assert.equal(H.hargaNilai({ d: [], c: [] }, D[1]), null);
}

/* Golongan berjumlah nol; broker yang belum terdaftar masuk campuran. */
{
  const g = H.golongan(H.jumlahkan([sesi(D[0], { AK: [10, 4, 1, 1, 1, 1], YP: [2, 5, 1, 1, 1, 1], '??': [1, 4, 1, 1, 1, 1] })]), { AK: { golongan: 'institutional' }, YP: { golongan: 'retail' } });
  assert.deepEqual(g, { institusi: 6, ritel: -3, campuran: -3 });
}

/* Sebaran tidak keluar dari kotaknya walau dua sisi tidak sama besar. */
{
  const r = sebaran([{ kode: 'A', nilai: 900 }, { kode: 'B', nilai: 5 }], [{ kode: 'C', nilai: 100 }, { kode: 'D', nilai: 50 }, { kode: 'E', nilai: 1 }], 320);
  for (const b of [...r.kiri, ...r.kanan]) assert.ok(b.y + b.t <= r.tinggi + 1e-6, `${b.kode} meluber`); assert.equal(sebaran([], [{ kode: 'C', nilai: 1 }], 320), null);
}

/* Satuan: M selalu miliar, T selalu triliun. */
assert.deepEqual([950, 1500, 2.5e6, 116.4e9, -1.26e12, 999.96e6, null].map(ringkas), ['950', '1,5 rb', '2,5 jt', '116 M', '−1,3 T', '1,0 M', '-']);
assert.equal(tanda(2e9), '+2,0 M'); assert.equal(harga(5950), '5.950'); assert.equal(harga(30.8), '30,8'); assert.equal(harga(84.04), '84'); assert.equal(persen(-0.141), '−14,1%'); assert.equal(poin(0.04), '+0,0');
assert.equal(tanggal('2026-12-23'), '23 Des 2026'); assert.equal(rentang('2026-11-30', '2026-12-23'), '30 Nov sampai 23 Des 2026');

/* Mesin Terminal: menu Flow hanya mengirim peristiwa, dan semua tab digambar ulang saat emiten diganti. */
const mesin = readFileSync(new URL('../resources/js/terminal/avenir-terminal-engine.js', import.meta.url), 'utf8');
assert.ok(/terminal-flow-tampil/.test(mesin)); assert.ok(!/FLOWDATA\s*=\s*\(function/.test(mesin), 'data broker contoh tidak boleh kembali'); assert.ok(!/else if\(view==='fs'\)\s*if\([^\n]*\n\s*else if\(view==='risk'/.test(mesin), 'else tab lain menempel ke if tab Finansial');
console.log('terminal-flow: lolos');
