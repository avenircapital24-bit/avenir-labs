// node tests/terminal-flow.mjs, hitungan menu Flow Terminal dengan data karangan.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import * as H from '../resources/js/terminal/flow/hitung.mjs';
import * as S from '../resources/js/terminal/flow/smart-money.mjs';
import { teksSmartMoney } from '../resources/js/terminal/flow/teks-smart-money.mjs';
import { LAPISAN } from '../resources/js/terminal/flow/lapisan.mjs';
import { harga, persen, poin, rentang, ringkas, tanda, tanggal } from '../resources/js/terminal/flow/format.mjs';
import { sebaran } from '../resources/js/Pages/AvenirTerminal/Partials/Flow/sebaran.js';

const dekat = (a, b, e = 1e-6) => assert.ok(Math.abs(a - b) <= e, `${a} seharusnya ${b}`);
const hari = n => { const r = []; for (let t = Date.UTC(2026, 0, 1); r.length < n; t += 864e5) if (![0, 6].includes(new Date(t).getUTCDay())) r.push(new Date(t).toISOString().slice(0, 10)); return r; };
const sesi = (d, isi) => ({ d, isi: new Map(Object.entries(isi)) });
const D = hari(120);

const hargaRata = (d, c, lebih = {}) => ({ d, o: c, h: c, l: c, c, vol: c.map(() => 100_000), val: c.map(x => x * 100_000), fb: c.map(() => null), fs: c.map(() => null), akhir: d.at(-1) ?? null, ...lebih });
const kiriman = lebih => ({ symbol: 'UJIX', broker: null, nego: [], grup: [], registri: {}, harga: hargaRata([], []), ...lebih });

/* Kiriman server dibuka kembali persis; pasar nego digabung ke sesi tapi tetap bisa dipisah. */
{
  const r = H.buka(kiriman({ broker: { kode: ['AK', 'YP'], hari: [[D[0], [0, 100, 40, 10, 4, 2, 1, 1, 40, 100, 4, 10, 3, 5]]] }, nego: [[D[0], [0, 1000, 0, 5, 0, 1, 0]]],
    registri: { AK: ['UBS', 'foreign', 'institutional'], YP: ['Mirae', 'foreign', 'institutional'] }, harga: hargaRata([D[0]], [100]) }));
  assert.deepEqual(r.sesi[0].isi.get('YP'), [40, 100, 4, 10, 3, 5]); assert.deepEqual(r.sesi[0].isi.get('AK'), [1100, 40, 15, 4, 3, 1]); assert.equal(r.reg.AK.nama, 'UBS');
  assert.equal(H.saring(r, r.sesi, 'RG')[0].isi.get('AK')[0], 100); assert.equal(H.saring(r, r.sesi, 'NG')[0].isi.get('AK')[0], 1000); assert.equal(H.saring(r, r.sesi, 'ALL', 'D')[0].isi.size, 0);
  assert.equal(H.buka(kiriman()).sesi.length, 0);
}

/* Stock split: harga lama turun ke basis baru, lot lama naik, nilai rupiah tetap. */
{
  const r = H.buka(kiriman({ broker: { kode: ['AK'], hari: [[D[0], [0, 500, 0, 10, 0, 1, 0]], [D[2], [0, 500, 0, 50, 0, 1, 0]]] }, harga: hargaRata(D.slice(0, 3), [1000, 1010, 202]) }));
  assert.deepEqual(r.harga.c.map(Math.round), [200, 202, 202]); assert.deepEqual(r.harga.ganti, [D[2]]); dekat(r.sesi[0].isi.get('AK')[2], 50); assert.equal(r.sesi[0].isi.get('AK')[0], 500);
}

/* Smart Money: beli terus dengan tiket besar terbaca naik, jual terus terbaca turun, dan riwayat pendek ditolak. */
{
  const grup = arah => D.map((d, i) => ({ d, n: arah * (1 + i / 60) * 2e9, na: arah * 2e5, nb: 1, np: arah > 0 ? 1 : 0, gk: 4e9, w: arah * (1 + i / 60) * 2e9, as: 0, ri: 0, pb: arah > 0 ? 2e9 : 0, pj: arah < 0 ? 2e9 : 0, pt: 2.5e9, nm: 0, pl: 0, kd: ['AK' + (arah > 0 ? '+' : '-')], pk: arah > 0 ? [['AK', 2e9]] : [] }));
  const data = (arah, c) => H.buka(kiriman({ broker: { kode: ['AK'], hari: D.map(d => [d, [0, 1, 1, 1, 1, 1, 1]]) }, grup: grup(arah), harga: hargaRata(D, c, { vol: D.map(() => 1e8), val: c.map(x => x * 1e8) }) }));
  const naik = S.smartMoney(data(1, D.map((_, i) => 100 + i)), D.at(-1)), turun = S.smartMoney(data(-1, D.map((_, i) => 300 - i)), D.at(-1));
  assert.ok(naik.siap && naik.kini.lpm > 0 && naik.kini.inv > 0); assert.equal(naik.baca.jenis, 'pembeli'); assert.equal(naik.tampung.penyumbang[0].kode, 'AK');
  assert.ok(turun.siap && turun.kini.lpm < 0 && turun.kini.inv === 0); assert.equal(turun.baca.jenis, 'distribusi');
  for (const x of [naik, turun]) { const t = teksSmartMoney(x); const tulisan = []; JSON.stringify(t, (_, v) => { if (typeof v === 'string') tulisan.push(v); if (typeof v === 'number') assert.ok(Number.isFinite(v)); return v; }); assert.ok(tulisan.length > 10 && !/null|undefined|NaN|Infinity/.test(tulisan.join(' '))); }
  assert.equal(S.smartMoney(data(1, D.map(() => 100)), D[10], false).siap, false);
  // hari sesudahnya tidak boleh mengubah bacaan lama
  const penuh = data(1, D.map((_, i) => 100 + i)), p = S.smartMoney(penuh, D[80], false), k = naik.R.find(r => r.g.d === D[80]); dekat(p.kini.lpm, k.lpm); dekat(p.kini.inv, k.inv, 1);
}

/* Delapan lapisan grafik lama tetap ada. */
assert.deepEqual(LAPISAN.map(x => x[0]).sort(), ['avg', 'dow', 'fase', 'int', 'inv', 'kohort', 'lpm', 'ma']);

/* Intensitas Broker, Broker Action, rotasi, dan mikrostruktur. */
{
  const s = D.slice(0, 25).map((d, i) => sesi(d, { AK: [i < 12 ? 300 : 100, 100, 1, 1, 1, 1], YP: [100, i < 12 ? 300 : 100, 1, 1, 10, 10], ...(i >= 13 && { CC: [0, 50, 0, 1, 0, 1], AK: [100, 400, 1, 1, 1, 1], YP: [450, 100, 1, 1, 10, 10] }) }));
  const t = H.intensitas(s.slice(-1), s.slice(0, -1)); dekat(t.baris.reduce((a, x) => a + x.porsi, 0), 1); assert.equal(t.baris[0].kode, 'YP'); assert.ok(t.hhi > 2500 && t.kelas === 'tinggi');
  assert.deepEqual(H.rotasi(s).map(x => x.kode).sort(), ['AK', 'YP']);
  const m = H.mikro(s, H.jumlahkan(s), { AK: { asal: 'foreign' } }, H.sesuaikan(hargaRata(D.slice(0, 26), D.slice(0, 26).map((_, i) => 100 + i)))); assert.equal(m.tiga, -900); assert.equal(m.beli + m.jual, 24);
  assert.equal(H.aksi([{ nilai: 90 }], [{ nilai: 10 }]).nama, 'Big accumulation'); assert.equal(H.aksi([{ nilai: 10 }], [{ nilai: 90 }]).arah, -1); assert.equal(H.aksi([], []).nama, 'Netral');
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

/* Asing resmi bursa: lembar dikali harga rata-rata, hari tanpa data tidak ditebak. */
{
  const h = H.sesuaikan(hargaRata(D.slice(0, 3), [100, 110, 120], { vol: [1000, 1000, 1000], val: [100_000, 110_000, 120_000], fb: [600, null, 100], fs: [100, null, 300] }));
  assert.deepEqual(h.asing.map(x => x && x.net), [50_000, null, -24_000]); assert.equal(H.asingResmi(h, D[0], D[2]), 26_000); assert.equal(H.asingResmi(h, D[1], D[1]), null);
}

/* Tanggal dan celah data. */
{
  const s = [0, 1, 4].map(i => sesi(D[i], { AK: [1, 1, 1, 1, 1, 1] })), h = { d: D.slice(0, 6), c: [1000, 1010, 205, 206, 207, 208] };
  assert.equal(H.posisiSesi(s, null), 2); assert.equal(H.posisiSesi(s, D[3]), 1); assert.equal(H.posisiSesi(s, '2020-01-01'), -1);
  assert.deepEqual(H.bolong(h, s, D[0], D[4]), [D[2], D[3]]); assert.deepEqual(H.hargaPada(h, D[3]), { d: D[3], c: 206 }); assert.equal(H.hargaPada({ d: [], c: [] }, D[1]), null);
}

/* Golongan berjumlah nol; broker yang belum terdaftar masuk campuran. */
{
  const g = H.golongan(H.jumlahkan([sesi(D[0], { AK: [10, 4, 1, 1, 1, 1], YP: [2, 5, 1, 1, 1, 1], '??': [1, 4, 1, 1, 1, 1] })]), { AK: { golongan: 'institutional' }, YP: { golongan: 'retail' } });
  assert.deepEqual(g, { institusi: 6, ritel: -3, campuran: -3, 'tanpa golongan': 0 });
}

/* Sebaran tidak keluar dari kotaknya walau dua sisi tidak sama besar. */
{
  const r = sebaran([{ kode: 'A', nilai: 900 }, { kode: 'B', nilai: 5 }], [{ kode: 'C', nilai: 100 }, { kode: 'D', nilai: 50 }, { kode: 'E', nilai: 1 }], 320);
  for (const b of [...r.kiri, ...r.kanan]) assert.ok(b.y + b.t <= r.tinggi + 1e-6, `${b.kode} meluber`); assert.equal(sebaran([], [{ kode: 'C', nilai: 1 }], 320), null);
}

/* Satuan sama dengan menu Terminal lain: K ribu, M juta, B miliar, T triliun. */
assert.deepEqual([950, 1500, 2.5e6, 116.4e9, -1.26e12, 999.96e6, null].map(ringkas), ['950', '1,5K', '2,50M', '116B', '−1,26T', '1,00B', '-']);
assert.equal(tanda(2e9), '+2,00B'); assert.equal(harga(5950), '5.950'); assert.equal(harga(30.8), '30,8'); assert.equal(harga(84.04), '84'); assert.equal(persen(-0.141), '−14,1%'); assert.equal(poin(0.04), '+0,0');
assert.equal(tanggal('2026-12-23'), '23 Des 2026'); assert.equal(rentang('2026-11-30', '2026-12-23'), '30 Nov sampai 23 Des 2026');

/* Mesin Terminal: menu Flow hanya mengirim peristiwa, dan semua tab digambar ulang saat emiten diganti. */
const mesin = readFileSync(new URL('../resources/js/terminal/avenir-terminal-engine.js', import.meta.url), 'utf8');
assert.ok(/terminal-flow-tampil/.test(mesin)); assert.ok(!/FLOWDATA\s*=\s*\(function/.test(mesin), 'data broker contoh tidak boleh kembali'); assert.ok(!/else if\(view==='fs'\)\s*if\([^\n]*\n\s*else if\(view==='risk'/.test(mesin), 'else tab lain menempel ke if tab Finansial');
assert.ok(/case 'fflow'/.test(mesin) && /case 'fcum'/.test(mesin) && /case 'bval'/.test(mesin), 'tiga indikator bandarmologi di grafik harga harus tetap ada');
console.log('terminal-flow: lolos');
