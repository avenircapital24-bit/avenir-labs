// node tests/terminal-flow.mjs, hitungan menu Flow Terminal dengan data karangan.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import * as H from '../resources/js/terminal/flow/hitung.mjs';
import * as S from '../resources/js/terminal/flow/smart-money.mjs';
import { teksSmartMoney } from '../resources/js/terminal/flow/teks-smart-money.mjs';
import { KELOMPOK_LAPISAN, bacaLapisan, barAwal } from '../resources/js/terminal/flow/lapisan.mjs';
import { keBar, keTanggal } from '../resources/js/terminal/flow/gambar-sme.mjs';
import { bacaTanggal, jepit, sesiPada } from '../resources/js/terminal/flow/tanggal.mjs';
import { satuan, satuanMiliar } from '../resources/js/terminal/satuan.mjs';
import { harga, persen, poin, rentang, rentangPendek, ringkas, tanda, tanggal } from '../resources/js/terminal/flow/format.mjs';
import { sebaran } from '../resources/js/Pages/AvenirTerminal/Partials/Flow/sebaran.js';

const dekat = (a, b, e = 1e-6) => assert.ok(Math.abs(a - b) <= e, `${a} seharusnya ${b}`);
const hari = n => { const r = []; for (let t = Date.UTC(2026, 0, 1); r.length < n; t += 864e5) if (![0, 6].includes(new Date(t).getUTCDay())) r.push(new Date(t).toISOString().slice(0, 10)); return r; };
const sesi = (d, isi) => ({ d, isi: new Map(Object.entries(isi)) });
const D = hari(120);

const hargaRata = (d, c, lebih = {}) => ({ d, o: c, h: c, l: c, c, vol: c.map(() => 100_000), val: c.map(x => x * 100_000), fb: c.map(() => null), fs: c.map(() => null), akhir: d.at(-1) ?? null, ...lebih });
const kiriman = lebih => ({ symbol: 'UJIX', broker: null, nego: [], grup: [], registri: {}, harga: hargaRata([], []), ...lebih });

/* Kiriman server dibuka kembali persis; pasar nego digabung ke sesi tapi tetap bisa dipisah. */
{
  const r = H.buka(kiriman({ broker: { kode: ['AK', 'YP'], hari: [[D[0], [0, 100, 40, 10, 4, 2, 1, 1, 40, 100, 4, 10, 3, 5]]] }, nego: [[D[0], [0, 1000, 0, 5, 0, 1, 0]]], lain: [[D[0], [1, 60, 0, 6, 0, 1, 0]]],
    registri: { AK: ['UBS', 'foreign', 'institutional'], YP: ['Mirae', 'foreign', 'institutional'] }, harga: hargaRata([D[0]], [100]) }));
  assert.deepEqual(r.sesi[0].isi.get('YP'), [100, 100, 10, 10, 4, 5]); // pasar tunai ikut di semua pasar, tidak di nego
  assert.deepEqual(r.sesi[0].isi.get('AK'), [1100, 40, 15, 4, 3, 1]); assert.equal(r.reg.AK.nama, 'UBS');
  assert.equal(H.saring(r, r.sesi, 'RG')[0].isi.get('AK')[0], 100); assert.deepEqual([...H.saring(r, r.sesi, 'NG')[0].isi], [['AK', [1000, 0, 5, 0, 1, 0]]]); assert.equal(H.saring(r, r.sesi, 'ALL', 'D')[0].isi.size, 0);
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

/* Delapan lapisan grafik lama tetap ada (MA20 dan MA60 sekarang bisa dipilih sendiri-sendiri), dan pilihan lama tetap terbaca. */
{
  assert.deepEqual(KELOMPOK_LAPISAN.flatMap(k => k[1].map(x => x[0])).sort(), ['avg', 'dow', 'fase', 'int', 'inv', 'kohort', 'lpm', 'ma20', 'ma60']);
  let isi = null; globalThis.localStorage = { getItem: () => isi, setItem: (_, v) => { isi = v; } };
  assert.deepEqual([bacaLapisan().lpm, bacaLapisan().ma20], [true, false]);
  isi = JSON.stringify({ lpm: false, ma: true }); const x = bacaLapisan(); assert.deepEqual([x.lpm, x.ma20, x.ma60, x.int], [false, true, true, true]); delete globalThis.localStorage;
}

/* Hari yang data brokernya kosong: tidak diarsir, garisnya putus tanpa sambungan, dan arsiran sideways tidak terbelah. */
{
  const y = { datar: true }, t = { datar: false };
  assert.deepEqual(S.arsirSideways([y, null, y, null, t, null, null, y, null]), [true, true, true, false, false, false, false, true, false]);
  const baca = p => readFileSync(new URL('../resources/' + p, import.meta.url), 'utf8'), grafik = baca('js/Pages/AvenirTerminal/Partials/Flow/GrafikSmartMoney.vue'), svg = baca('js/Pages/AvenirTerminal/Partials/Flow/FlowGrafik.vue');
  assert.ok(!/lompat/.test(grafik + baca('js/terminal/grafik/bagan.mjs')), 'hari kosong tidak boleh disambung garis');
  assert.ok(/blok\(x => !x\.r, 'transparent'/.test(grafik) && !/<rect/.test(svg), 'hari kosong tidak boleh diarsir');
  assert.ok(/'Data broker', 'kosong'/.test(grafik) && /ket: 'Garis dibiarkan putus/.test(grafik), 'alasan garis putus harus muncul saat ditahan');
  assert.ok(/B\[k\] && !B\[k\]\.r\) \{ ctx\.beginPath\(\); ctx\.arc/.test(grafik) && /<circle v-for="d in kosong"/.test(svg), 'hari kosong ditandai titik kecil, supaya terlihat juga di rentang panjang');
}

/* Label struktur Dow tidak masuk ke baris harga: skala harga menyisakan ruang di atas, dan labelnya dijepit di bawah baris itu. */
{
  const baca = p => readFileSync(new URL('../resources/js/' + p, import.meta.url), 'utf8'), grafik = baca('Pages/AvenirTerminal/Partials/Flow/GrafikSmartMoney.vue');
  assert.ok(/ruangAtas: \(\) => dasarBaris\(\) \+ \(props\.lapisan\.dow \? LABEL/.test(grafik) && /Math\.max\(dasarBaris\(\) \+ LABEL/.test(grafik) && /opsi\.ruangAtas/.test(baca('terminal/grafik/bagan.mjs')));
}

/* Grafiknya dibuka di sesi terakhir yang terbaca. */
assert.deepEqual([barAwal(true, 300), barAwal(false, 300), barAwal(true, 20)], [45, 90, 20]);

/* Gambar di Smart Money tetap di tanggalnya walau rentang yang dibuka berubah. */
{
  const g = [{ type: 'trend', color: '#fff', pts: [{ i: 10.25, p: 100 }, { i: 90, p: 120 }] }], simpan = keTanggal(g, D);
  assert.deepEqual(simpan[0].pts, [{ t: D[10], s: 0.25, p: 100 }, { t: D[90], s: 0, p: 120 }]);
  assert.deepEqual(keBar(simpan, D)[0].pts.map(q => q.i), [10.25, 90]);
  const sempit = D.slice(50, 80), b = keBar(simpan, sempit); assert.ok(b[0].pts[0].i < -30 && b[0].pts[1].i > 35);
  assert.deepEqual(keTanggal(b, sempit), simpan);   // disimpan dari rentang sempit, tanggalnya tidak berubah
  b[0].pts[1] = { i: 5, p: 99 }; assert.deepEqual(keTanggal(b, sempit)[0].pts, [simpan[0].pts[0], { t: D[55], s: 0, p: 99 }]);
}

/* Intensitas Broker, Broker Action, rotasi, dan mikrostruktur. */
{
  const s = D.slice(0, 25).map((d, i) => sesi(d, { AK: [i < 12 ? 300 : 100, 100, 1, 1, 1, 1], YP: [100, i < 12 ? 300 : 100, 1, 1, 10, 10], ...(i >= 13 && { CC: [0, 50, 0, 1, 0, 1], AK: [100, 400, 1, 1, 1, 1], YP: [450, 100, 1, 1, 10, 10] }) }));
  const t = H.intensitas(s.slice(-1), s.slice(0, -1)); dekat(t.baris.reduce((a, x) => a + x.porsi, 0), 1); assert.equal(t.baris[0].kode, 'YP'); assert.ok(t.hhi > 2500 && t.kelas === 'tinggi');
  assert.deepEqual(H.rotasi(s).map(x => x.kode).sort(), ['AK', 'YP']);
  const m = H.mikro(s, H.jumlahkan(s), { AK: { asal: 'foreign' } }, H.sesuaikan(hargaRata(D.slice(0, 26), D.slice(0, 26).map((_, i) => 100 + i)))); assert.equal(m.tiga, -900); assert.equal(m.beli + m.jual, 24); assert.ok(m.kini != null && m.besok != null);
  assert.equal(H.mikro(s.slice(0, 4), H.jumlahkan(s), {}, H.sesuaikan(hargaRata(D, D.map(() => 100)))).kini, null); // paling sedikit empat pasangan
  assert.equal(H.aksi([{ nilai: 90 }], [{ nilai: 10 }]).nama, 'Big accumulation'); assert.equal(H.aksi([{ nilai: 10 }], [{ nilai: 90 }]).arah, -1); assert.equal(H.aksi([], []).nama, 'Netral');
}

/* Broker Summary. Net: sisi menurut lot, Avg = nilai net / lot net, atau harga sisinya kalau tandanya berlawanan. */
{
  const m = H.jumlahkan([sesi(D[0], { AK: [120_000, 88_000, 10, 8, 1, 1], YP: [99_000, 110_000, 9, 10, 1, 1], CC: [90_000, 100_000, 9, 8, 1, 1], ZP: [50_000, 40_000, 5, 5, 1, 1] })]), t = H.tabelBroker(m, true);
  assert.deepEqual(t.beli.map(r => [r.kode, r.nilai, r.lot]), [['AK', 32_000, 2], ['CC', 10_000, 1], ['ZP', 10_000, 0]]); dekat(t.beli[0].rata, 160); dekat(t.beli[1].rata, 100); dekat(t.beli[2].rata, 100);
  assert.deepEqual(t.jual.map(r => [r.kode, r.nilai, r.lot, r.rata]), [['YP', 11_000, 1, 110]]);
  assert.equal(H.tabelBroker(m, false).beli.length, 4); dekat(H.tabelBroker(m, false).beli[0].rata, 120);
  // kotak angka dan Broker Action tetap menurut nilai
  const r = H.ringkasan(m); assert.deepEqual(r.jual.map(x => x.kode), ['YP', 'CC']); assert.equal(r.total, 359_000); dekat(r.tigaBeli, 1);
}

/* P/L: rata-rata beli dan jual sepanjang rentang; kelebihan jual adalah barang lama tanpa P/L. */
{
  const s = [sesi(D[0], { AK: [100_000, 0, 10, 0, 1, 0] }), sesi(D[1], { AK: [60_000, 120_000, 5, 10, 1, 1] }), sesi(D[2], { AK: [0, 130_000, 0, 10, 0, 1] })], beli = 160_000 / 1500;
  const p = H.posisi(s.slice(0, 2), 125)[0]; assert.deepEqual([p.lot, p.terjual, p.lama], [5, 10, 0]); dekat(p.rataBeli, beli); dekat(p.realisasi, (120 - beli) * 1000); dekat(p.belum, (125 - beli) * 500); dekat(p.total, p.realisasi + p.belum);
  const q = H.posisi(s, 125)[0]; assert.deepEqual([q.lot, q.terjual, q.lama, q.belum], [0, 15, 5, 0]); dekat(q.realisasi, (125 - beli) * 1500);
  // jual lebih dulu tetap dipasangkan dengan pembelian di rentang yang sama
  const t = H.posisi([sesi(D[0], { AK: [0, 120_000, 0, 10, 0, 1] }), sesi(D[1], { AK: [100_000, 0, 10, 0, 1, 0] })], 110)[0]; dekat(t.total, 20_000); assert.equal(t.lot, 0);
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

/* Golongan berjumlah nol; JB tanpa golongan, kode lain yang tidak terdaftar masuk campuran. */
{
  const g = H.golongan(H.jumlahkan([sesi(D[0], { AK: [10, 4, 1, 1, 1, 1], YP: [2, 5, 1, 1, 1, 1], '??': [1, 4, 1, 1, 1, 1], JB: [9, 2, 1, 1, 1, 1] })]), { AK: { golongan: 'institutional' }, YP: { golongan: 'retail' } });
  assert.deepEqual(g, { institusi: 6, ritel: -3, campuran: -3, 'tanpa golongan': 7 });
}

/* Sebaran tidak keluar dari kotaknya walau dua sisi tidak sama besar. */
{
  const r = sebaran([{ kode: 'A', nilai: 900 }, { kode: 'B', nilai: 5 }], [{ kode: 'C', nilai: 100 }, { kode: 'D', nilai: 50 }, { kode: 'E', nilai: 1 }], 320);
  for (const b of [...r.kiri, ...r.kanan]) assert.ok(b.y + b.t <= r.tinggi + 1e-6, `${b.kode} meluber`); assert.equal(sebaran([], [{ kode: 'C', nilai: 1 }], 320), null);
}

/* Pemilih tanggal: ketikan, tanggal yang tidak ada, batas data, dan hari tanpa sesi. */
{
  assert.deepEqual(['23/12/2026', '3-1-26', '23 Des 2026', '2026-12-23', '29/2/2028'].map(bacaTanggal), ['2026-12-23', '2026-01-03', '2026-12-23', '2026-12-23', '2028-02-29']);
  assert.deepEqual(['31/2/2026', '29/2/2026', '12/2026', '', 'besok', '23/13/2026', '0/1/2026'].map(bacaTanggal), Array(7).fill(null));
  const h = ['2026-12-18', '2026-12-21', '2026-12-23']; assert.deepEqual(['2026-12-20', '2026-12-22', '2026-12-23', '2027-01-01', '2020-01-01'].map(d => sesiPada(h, d)), ['2026-12-18', '2026-12-21', '2026-12-23', '2026-12-23', '2026-12-18']);
  assert.equal(jepit('2026-12-25', h[0], h[2]), h[2]);
}

/* Satuan: menu Flow memakai K, M, B, T (ringkas, tanda); menu Terminal lain di Live tetap rb, jt, M, T (satuan). Dicek di tiap batasnya. */
assert.deepEqual([0, 999, 1000, 999_499, 999_999, 1e6, 999.994e6, 999.996e6, 1e9, 999.999e9, 1e12, 1.5e15].map(v => satuan(v)), ['0', '999', '1 rb', '999,5 rb', '1 jt', '1 jt', '999,99 jt', '1 M', '1 M', '1 T', '1 T', '1.500 T']);
assert.deepEqual([-999, -1000, -25.4e6, -1e9, -2.345e12].map(v => satuan(v)), ['-999', '-1 rb', '-25,4 jt', '-1 M', '-2,35 T']);
assert.deepEqual([satuan(null), satuan(NaN), satuan(-0.2), satuan(2e9, { tetap: true, sela: '' }), satuanMiliar(1234.5), satuanMiliar(0.5), satuanMiliar(null)], ['-', '-', '0', '2,00M', '1,23 T', '500 jt', '-']);
assert.deepEqual([999, 999.6, 1000, 999_500, 1e6, 999.5e6, 1e9, 1e12, -1000, -1e6, -1e9, -1e12].map(ringkas), ['999', '1,0K', '1,0K', '1,00M', '1,00M', '1,00B', '1,00B', '1,00T', '−1,0K', '−1,00M', '−1,00B', '−1,00T']);
assert.deepEqual([950, 1500, 2.5e6, 116.4e9, -1.26e12, 999.96e6, null].map(ringkas), ['950', '1,5K', '2,50M', '116B', '−1,26T', '1,00B', '-']);
assert.equal(tanda(2e9), '+2,00B'); assert.equal(harga(5950), '5.950'); assert.equal(harga(30.8), '30,8'); assert.equal(harga(84.04), '84'); assert.equal(persen(-0.141), '−14,1%'); assert.equal(poin(0.04), '+0,0');
assert.equal(tanggal('2026-12-23'), '23 Des 2026'); assert.equal(rentang('2026-11-30', '2026-12-23'), '30 Nov sampai 23 Des 2026'); assert.equal(rentangPendek('2025-11-30', '2026-12-23'), '30 Nov 25 - 23 Des 26'); assert.equal(rentangPendek('2026-12-02', '2026-12-23'), '2 Des - 23 Des 26'); assert.equal(rentangPendek('2026-12-23', '2026-12-23'), '23 Des 26');

/* Mesin Terminal: menu Flow hanya mengirim peristiwa, dan semua tab digambar ulang saat emiten diganti. */
const mesin = readFileSync(new URL('../resources/js/terminal/avenir-terminal-engine.js', import.meta.url), 'utf8');
assert.ok(/terminal-flow-tampil/.test(mesin)); assert.ok(!/FLOWDATA\s*=\s*\(function/.test(mesin), 'data broker contoh tidak boleh kembali'); assert.ok(!/else if\(view==='fs'\)\s*if\([^\n]*\n\s*else if\(view==='risk'/.test(mesin), 'else tab lain menempel ke if tab Finansial');
assert.ok(/case 'fflow'/.test(mesin) && /case 'fcum'/.test(mesin) && /case 'bval'/.test(mesin), 'tiga indikator bandarmologi di grafik harga harus tetap ada');
/* Tabel broker harian di tab Transaksi memakai cara yang sama dengan Broker Summary. */
{
  const i = mesin.indexOf('function flowSummaryDay(day, reg)'), kode = mesin.slice(i, mesin.indexOf('\n}', i) + 2), acak = q => Math.round(Math.abs(Math.sin(q * 12.9898)) * 1e5);
  const tabel = new Function('FLB', `${kode}; return flowSummaryDay;`)({ B: v => v, n: v => v, col: () => '' }), brokers = Array.from({ length: 30 }, (_, q) => ({ code: 'B' + q, bval: acak(q) * 100, sval: acak(q + 40) * 100, blot: acak(q + 80), slot: acak(q + 120) }));
  const t = H.tabelBroker(new Map(brokers.map(b => [b.code, [b.bval, b.sval, b.blot, b.slot, 1, 1]])), true), isi = [...tabel({ brokers }, {}).matchAll(/font-weight:700">(\w+)<\/td><td class="v (\w+)">([\d.]+)<\/td><td class="v">([\d.]+)<\/td><td class="v">([\d.e-]+)</g)].map(m => [m[1], m[2], +m[3], +m[4], +m[5]]);
  for (const [sisi, r] of [['up', t.beli], ['dn', t.jual]]) assert.deepEqual(isi.filter(x => x[1] === sisi), r.slice(0, 12).map(x => [x.kode, sisi, x.nilai, x.lot, x.rata]));
}
console.log('terminal-flow: lolos');
