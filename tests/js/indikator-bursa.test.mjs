import assert from 'node:assert/strict';
import fs from 'node:fs';
import test from 'node:test';
import { DEFS, hitung } from '../../resources/js/terminal/grafik/indikator-lanjut.mjs';

const mesin = fs.readFileSync(new URL('../../resources/js/terminal/avenir-terminal-engine.js', import.meta.url), 'utf8');
const ambil = (dari, sampai) => { const i = mesin.indexOf(dari); assert.ok(i >= 0, dari); return mesin.slice(i, mesin.indexOf(sampai, i) + sampai.length); };
const { chBase, chAggregate } = Function(`${mesin.match(/const getISOWeekKey[^\n]*/)?.[0] ?? ambil('function getISOWeekKey', '\n}')}\n${ambil('const CH_BURSA', '\n}')}\n${ambil('function chBase', '\n}')}\nreturn { chBase, chAggregate };`)();
const pakai = (k, d, isian = {}) => hitung({ type: k, color: '#e0a940', params: { ...Object.fromEntries(DEFS[k].p.map(p => [p.k, p.def])), ...isian } }, d);

// Rabu 7 Jan tidak punya data asing, Kamis 8 Jan tidak punya data sama sekali; hasilnya dihitung dengan tangan.
const D = { dates: ['2026-01-05', '2026-01-06', '2026-01-07', '2026-01-08', '2026-01-12', '2026-01-13'], open: [10, 10, 11, 11, 12, 11], high: [11, 12, 12, 12, 13, 12], low: [9, 10, 10, 10, 11, 10], close: [10, 11, 12, 11, 12, 10], vol: [1, 1, 1, 1, 1, 1],
  asingBeli: [300, 500, null, null, 100, 0], asingJual: [100, 700, null, null, 50, 400], nilai: [1000, 2000, 5000, null, 500, 800], frek: [10, 40, 50, null, 5, 20] };

test('net asing kosong di hari tanpa data, dan jumlah berjalannya meneruskan nilai terakhir', () => {
  assert.deepEqual(pakai('netasing', D).hist.data, [200, -200, null, null, 50, -400]);
  for (const k of ['fflow', 'fflowu']) assert.deepEqual(pakai(k, D).lines[0].data, [200, 0, 0, 0, 50, -350], k);
  const u = pakai('fflowu', D).lines[0]; assert.ok(u.skala && u.dariTepi, 'garis di panel harga tidak boleh memakai skala harga');
});

test('porsi asing hanya membandingkan hari yang data asingnya ada', () => {
  assert.deepEqual(pakai('porsiasing', D, { n: 1 }).lines[0].data, [20, 30, null, null, 15, 25]);
  // dua bar: (400 + 1200) / 2 / 3000, lalu hari kosong tidak ikut menjadi penyebut
  assert.deepEqual(pakai('porsiasing', D, { n: 2 }).lines[0].data.map(v => v == null ? null : +v.toFixed(6)), [null, 26.666667, 30, null, 15, 21.153846]);
});

test('frekuensi, rata-ratanya, dan nilai per transaksi', () => {
  const s = pakai('frek', D, { n: 2 }); assert.deepEqual(s.hist.data, [10, 40, 50, null, 5, 20]); assert.deepEqual(s.lines[0].data, [null, 25, 45, 50, 5, 12.5]);
  assert.deepEqual(pakai('pertrans', D).lines[0].data, [100, 50, 100, null, 100, 40]);
});

test('data bursa ikut dibawa ke grafik dan dijumlah di grafik mingguan', () => {
  const B = chBase(D), W = chAggregate(B, 'W'); assert.deepEqual(B.asingBeli, D.asingBeli); assert.notEqual(B.frek, D.frek);
  assert.deepEqual([W.dates, W.asingBeli, W.asingJual, W.nilai, W.frek], [['2026-01-08', '2026-01-13'], [800, 100], [800, 450], [8000, 1300], [100, 25]]);
  const kosong = chAggregate({ ...B, asingBeli: Array(6).fill(null) }, 'W'); assert.deepEqual(kosong.asingBeli, [null, null], 'yang tidak ada datanya tidak boleh menjadi nol');
});

test('emiten atau indeks tanpa data bursa tidak menghasilkan angka karangan', () => {
  const { asingBeli, asingJual, nilai, frek, ...polos } = D, B = chBase(polos); assert.ok(!('frek' in B) && !('frek' in chAggregate(B, 'M')));
  for (const k of ['netasing', 'fflow', 'fflowu', 'porsiasing', 'frek', 'pertrans']) { const s = pakai(k, B); assert.equal(s.tanpaData, 'memuat', k); assert.equal(pakai(k, chBase({ ...polos, bursa: 'gagal' })).tanpaData, 'gagal dimuat'); assert.equal(pakai(k, polos).tanpaData, 'tidak ada data'); assert.ok(!pakai(k, D).tanpaData, k); [...(s.lines ?? []).map(g => g.data), ...(s.hist ? [s.hist.data] : [])].flat().forEach(v => assert.equal(v, null, k)); }
});
