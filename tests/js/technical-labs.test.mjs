// Aturan hitung Technical Labs dengan data karangan.
// Jalankan: node tests/js/technical-labs.test.mjs
import assert from 'node:assert/strict';
import { readFileSync, readdirSync } from 'node:fs';
import { deret } from '../../resources/js/WatchlistV3/deret.js';
import { SECTIONS } from '../../resources/js/WatchlistV3/aturan.js';
import { num, pct, uang } from '../../resources/js/WatchlistV3/format.js';
import { bersihkanIndeks, setarakan } from '../../resources/js/WatchlistV3/mesin/bahan.js';
import { pertumbuhan, rasioInvesting, susunLaporan, valuasi } from '../../resources/js/WatchlistV3/mesin/fundamental.js';
import { buatPasar } from '../../resources/js/WatchlistV3/mesin/pasar.js';
import { filterIhsg, lanjutkan, simulasi, susunBar } from '../../resources/js/WatchlistV3/mesin/portofolio.js';
import { buatTesis } from '../../resources/js/WatchlistV3/mesin/tesis.js';
import { F, PRESETS, buatKriteria } from '../../resources/js/WatchlistV3/tampilan/kriteria.js';

/* Pasar karangan yang selalu sama. */
let benih = 7; const acak = () => (benih = (benih * 16807) % 2147483647) / 2147483647;
const days = []; for (let t = Date.UTC(2025, 0, 1); days.length < 130; t += 864e5) if (![0, 6].includes(new Date(t).getUTCDay())) days.push(new Date(t).toISOString().slice(0, 10));
const e = {};
for (let k = 0; k < 60; k++) {
  const s = { n: 'Emiten', ls: 1e9, ts: 1e9, bo: null, o: [], h: [], l: [], c: [], v: [], val: [], f: [], fn: [] }; let c = 1000;
  for (let i = 0; i < days.length; i++) { const o = c; c = Math.max(60, Math.round(c * (1 + (acak() - 0.48) * 0.06))); const v = Math.round((1 + 8 * acak()) * 1e6); s.o.push(o); s.c.push(c); s.h.push(Math.max(o, c) + 5); s.l.push(Math.min(o, c) - 5); s.v.push(v); s.val.push(v * c); s.f.push(Math.round(200 + 900 * acak())); s.fn.push(Math.round((acak() - 0.5) * v / 5)); }
  e['A' + String.fromCharCode(65 + Math.floor(k / 26), 65 + k % 26) + 'X'] = s;
}
const uni = { days, e }, potong = n => ({ days: days.slice(0, n), e: Object.fromEntries(Object.entries(e).map(([k, s]) => [k, Object.fromEntries(Object.entries(s).map(([x, v]) => [x, Array.isArray(v) ? v.slice(0, n) : v]))])) });
const pasar = buatPasar(uni), semua = SECTIONS.flatMap(S => S.items);

assert.equal(semua.length, 36);
const tanpa = semua.filter(x => !pasar.bisa(x));
assert.equal(tanpa.length, 5); assert.ok(tanpa.every(x => pasar.universe(100).hits[x.n] === null), 'tanpa bid dan offer screener kosong, bukan nol');

/* Hasil satu tanggal tidak boleh berubah karena data sesudahnya. */
const dulu = buatPasar(potong(101));
assert.deepEqual(dulu.universe(100).hits, pasar.universe(100).hits); assert.deepEqual(dulu.consensus(100, 3), pasar.consensus(100, 3));
const skor = p => i => p.consensus(i, 4).map(x => [x.symbol, x.net]), a = simulasi(uni, skor(pasar), days.map(() => true)), b = simulasi(potong(101), skor(dulu), days.slice(0, 101).map(() => true));
const sampai = days[100]; assert.deepEqual(a.titik.filter(p => p.date <= sampai), b.titik); assert.deepEqual(a.orders.filter(o => o.date <= sampai), b.orders);
for (const p of a.titik) assert.ok(Math.abs(p.nav - p.cash - p.active.reduce((s, x) => s + x.qty * x.close, 0)) < 0.01, 'nilai = kas + posisi');
assert.ok(a.titik.every(p => p.active.length <= 10 && p.cash >= 0)); assert.ok(a.orders.filter(o => o.side === 'BUY').every(o => o.signalDate < o.date), 'beli selalu sesudah hari sinyal');
assert.ok(simulasi(uni, skor(pasar), days.map(() => null)).titik.every(p => p.active.length <= 2), 'filter IHSG kosong diperlakukan tidak aktif');

/* Buku tercatat: menyambung hari demi hari sama dengan sekali hitung, dan membetulkan data lama tidak mengubah yang sudah tercatat. */
const hidup = days.map(() => true); let buku = null;
for (const n of [90, 91, 95, 95, 95, 94, 95, 96, 130]) { const u = potong(n), P = buatPasar(u), lama = lanjutkan(buku, u.days.at(-1), 'a'); buku = { sidik: 'a', ...JSON.parse(JSON.stringify(simulasi(u, skor(P), hidup, { lama }))) }; }
assert.ok(a.orders.length > 20); assert.deepEqual([buku.titik, buku.orders, buku.selesai], JSON.parse(JSON.stringify([a.titik, a.orders, a.selesai])));
const tengah = { sidik: 'a', ...simulasi(potong(100), skor(buatPasar(potong(100))), hidup) }, ubah = simulasi(uni, () => [], days.map(() => false), { lama: lanjutkan(tengah, days.at(-1), 'a') });
assert.deepEqual(ubah.titik.filter(p => p.date <= days[99]), tengah.titik); assert.deepEqual(ubah.orders.filter(o => o.date <= days[99]), tengah.orders);
assert.equal(lanjutkan(tengah, days.at(-1), 'aturan lain'), null); assert.throws(() => lanjutkan(tengah, days[50], 'a'), /lebih lama/);
/* Pembelian memakai sinyal yang tercatat semalam, walau data hari itu dikoreksi sesudahnya. */
const hariBeli = a.orders.find(o => o.side === 'BUY' && days.indexOf(o.date) > 60), iB = days.indexOf(hariBeli.date), sblm = potong(iB), malam = { sidik: 'a', ...JSON.parse(JSON.stringify(simulasi(sblm, skor(buatPasar(sblm)), hidup))) };
assert.ok(malam.titik.at(-1).plan.some(x => x.symbol === hariBeli.symbol)); const pagi = simulasi(potong(iB + 1), () => [], hidup, { lama: lanjutkan(malam, hariBeli.date, 'a') });
assert.deepEqual(pagi.orders.filter(o => o.date === hariBeli.date), a.orders.filter(o => o.date === hariBeli.date));
/* Hari suspensi: dilewati membuat ATR tetap, dihitung membuat ATR mengecil. */
const diam = structuredClone(e.AAAX); for (const i of [60, 61, 62]) { for (const k of ['o', 'h', 'l', 'c']) diam[k][i] = diam.c[59]; diam.v[i] = diam.val[i] = 0; }
const [lewat, hitung] = [false, true].map(x => susunBar({ days, e: { AAAX: diam } }, x).get('AAAX'));
assert.equal(lewat.pos.has(61), false); assert.equal(hitung.pos.has(61), true); assert.ok(hitung.atr[62] < hitung.atr[59] * 0.85);
/* Stock split yang membuat seluruh riwayat disesuaikan ulang: nilai posisi terbuka tetap, bukan dianggap rugi. */
const pegang = tengah.titik.at(-1).active[0], split = structuredClone(uni); assert.ok(pegang);
for (const k of ['o', 'h', 'l', 'c']) split.e[pegang.symbol][k] = split.e[pegang.symbol][k].map(x => x / 5);
const s0 = simulasi(potong(101), () => [], hidup, { lama: lanjutkan(tengah, days[100], 'a') }), s1 = simulasi({ ...split, days: days.slice(0, 101) }, () => [], hidup, { lama: lanjutkan(tengah, days[100], 'a') });
assert.ok(Math.abs(s0.titik.at(-1).nav / s1.titik.at(-1).nav - 1) < 1e-9);

/* Harga pembukaan kosong: tidak ditebak. Beli di penutupan hari itu dan ditandai, tidak ada SL di hari yang sama, jual di SL atau penutupan yang lebih rendah. */
const tanpaBuka = structuredClone(uni); for (const s of Object.values(tanpaBuka.e)) s.o = s.o.map(() => null);
const kosongBuka = simulasi(tanpaBuka, skor(buatPasar(tanpaBuka)), hidup), beliKosong = kosongBuka.orders.filter(o => o.side === 'BUY');
assert.ok(beliKosong.length > 5 && beliKosong.every(o => o.tanpaBuka && o.price === tanpaBuka.e[o.symbol].c[days.indexOf(o.date)]), 'beli di penutupan hari itu dan ditandai');
for (const o of kosongBuka.orders.filter(o => o.side === 'SELL')) { assert.ok(o.beliDiTutup && o.date > o.entryDate); assert.ok(o.price <= tanpaBuka.e[o.symbol].c[days.indexOf(o.date)] + 1e-9 || o.price < o.entryPrice || o.reason === 'STOP_TRAIL', 'harga jual tidak lebih bagus dari yang mungkin'); }
assert.ok(buatPasar(tanpaBuka).universe(100).rows.every(r => r.gap === null), 'gap buka kosong, bukan nol');
assert.ok(a.orders.every(o => !o.tanpaBuka && !o.beliDiTutup));
const gbr = deret(tanpaBuka.e.AAAX); assert.ok(gbr.o.every(x => x === null)); assert.ok(gbr.badan.every((x, i) => x >= gbr.l[i] && x <= gbr.h[i]));

/* Stock split 1:5 di hari ke-80: harga lama dibagi, volume dan arus asing dikali, nilai transaksi tetap. Lompatan tanpa penjelasan dikosongkan. */
const mentah = structuredClone(uni), m1 = mentah.e.AABX; for (let i = 0; i < 80; i++) { for (const k of ['o', 'h', 'l', 'c']) m1[k][i] *= 5; m1.v[i] /= 5; m1.fn[i] /= 5; }
const rata5 = setarakan(mentah, { AABX: [[days[79], 5]] }); for (const k of ['o', 'h', 'l', 'c', 'v', 'val', 'fn']) rata5.e.AABX[k].forEach((x, i) => assert.ok(Math.abs(x - e.AABX[k][i]) < 1e-6, k));
assert.equal(m1.c[0], e.AABX.c[0] * 5, 'harga asal tidak ikut berubah'); assert.deepEqual(setarakan(mentah, { AABX: [[days[79], null]] }).e.AABX.c.slice(78, 81), [null, null, e.AABX.c[80]]);

/* Laporan dari Terminal, rupiah penuh: [t, rev, ebt, ni, cfo, as, lb, eq, ibd, revT, niT, cfoT, fcfT, ragu]. */
const tQ = 2026 * 4 + 2, laba = (dari, n, ni, ubah = {}) => Array.from({ length: n }, (_, i) => { const t = dari + i; return [t, 10e9, 2e9, ni(t), 1.5e9, 100e9, 40e9, 60e9, 20e9, null, null, null, 3e9, ubah[t] ?? null]; });
const { data: lap, ragu } = susunLaporan({ AAAA: laba(tQ - 8, 9, t => t > tQ - 4 ? 2e9 : 1e9), BBBB: laba(tQ - 8, 9, () => 1e9, { [tQ]: 1 }), CCCC: laba(tQ - 1, 2, () => 1e9), DDDD: laba(tQ - 8, 9, () => -1e9) });
assert.deepEqual(ragu, ['BBBB']); assert.deepEqual(valuasi(lap.AAAA, 80e9), { ratio_period: '2026-09-30', pe: 10, pbv: 80 / 60, roe: 100 * 8 / 60 });
assert.equal(valuasi(lap.CCCC, 80e9).pe, null, 'dua kuartal tidak dijadikan TTM'); assert.equal(valuasi(lap.DDDD, 80e9).pe, null, 'rugi: P/E kosong');
assert.equal(pertumbuhan(lap.AAAA, false).profit_growth_ttm, 100); assert.equal(pertumbuhan(lap.AAAA, true).der, null);
const kali = (n, dari) => laba(tQ - 8, 9, () => 1e9).map(b => b[0] === dari ? b.map((x, i) => i && i < 9 && x != null ? x * n : x) : b);
const satuan = susunLaporan({ LAMA: kali(1000, tQ - 5), KINI: laba(tQ - 8, 9, () => 1e9).map(b => b[0] === tQ ? [b[0], b[1] * 1e6, ...b.slice(2)] : b) });
assert.deepEqual([...satuan.data.LAMA.keys()].sort(), [tQ - 4, tQ - 3, tQ - 2, tQ - 1, tQ], 'kuartal salah satuan dan yang lebih lama tidak dipakai'); assert.equal(pertumbuhan(satuan.data.LAMA, false).profit_growth_ttm, null); assert.deepEqual(satuan.ragu, ['KINI']);
const banyak = Object.fromEntries(Array.from({ length: 60 }, (_, i) => ['Z' + String.fromCharCode(65 + Math.floor(i / 26), 65 + i % 26) + 'Z', laba(tQ - 8, 9, () => 1e9)]));
const inv = rasioInvesting(susunLaporan(banyak).data, Object.keys(banyak).map(code => ({ code, name: code, sector: 'Energy' })), k => k === 'ZAAZ' ? null : 1000, () => 1e8);
assert.equal(inv.periode, '3Q26'); assert.equal(Object.keys(inv.data).length, 59, 'tanpa harga tidak ikut'); assert.equal(inv.data.ZABZ.mcap, 1e11); assert.equal(inv.data.ZABZ.per, 25); assert.equal(rasioInvesting({}, [], () => 1, () => 1).periode, null);

const T = buatTesis(pasar), T0 = buatTesis(dulu);
for (const x of dulu.consensus(100, 3)) assert.deepEqual(T.susun(x, 100)?.fc, T0.susun(x, 100)?.fc, 'forecast hanya memakai kejadian yang sudah selesai');

/* Indeks: satu bulan dengan nilai akhir pekan dibuang, celah tidak diisi. */
const ix = bersihkanIndeks([['2026-08-07', 1], ['2026-08-08', 2], ['2026-09-01', 3]], ['2026-08-07', '2026-09-01']);
assert.deepEqual([ix.bulanRusak, ix.kosong, ix.nilai.get('2026-09-01')], [['2026-08'], ['2026-08-07'], 3]);
const H = days.slice(0, 60), penuh = new Map(H.map((d, i) => [d, 100 + i])); assert.equal(filterIhsg(H, penuh).at(-1), true); penuh.delete(H[40]); assert.equal(filterIhsg(H, penuh).at(-1), null);

assert.equal(num(-1.5, 1), '−1,5'); assert.equal(num(-0.001, 0), '0'); assert.equal(pct(2.345, 1), '+2,3%');

/* Kriteria: contoh bawaan terbaca semua, kalimat asing ditolak, dan data kosong tidak pernah lolos. */
const kunci = Object.keys(F), saham = [{ symbol: 'BBCA', name: 'Bank', sector: 'Financials', sub_industry: 'Banks', pe: 10, roe: 20, traded_value: 5e9, ai: { mirip: [['TLKM', 80]] } }, { symbol: 'TLKM', name: 'Telkom', sector: 'Infrastructures', sub_industry: 'Telecommunication', pe: null, roe: 30, traded_value: 5e9 }];
const K = buatKriteria(saham, Object.fromEntries(kunci.map(k => [k, 1]))), saring = q => { const r = K.parse(q); assert.deepEqual(r.errors, [], q); return saham.filter(s => r.rules.every(x => K.matches(s, x))).map(s => s.symbol); };
for (const p of PRESETS) assert.deepEqual(K.parse(p.query).errors, [], p.name);
assert.deepEqual(saring('PE < 15'), ['BBCA']); assert.deepEqual(saring('ROE > 15%'), ['BBCA', 'TLKM']); assert.deepEqual(saring('mirip BBCA'), ['TLKM']); assert.deepEqual(saring('bank, PE di bawah 15'), ['BBCA']);
for (const q of ['kriteria yang asing sekali', 'PE < 10 atau ROE > 5', '']) assert.ok(K.parse(q).errors.length, q);
for (const r of K.parse('PE < 15, nilai transaksi minimal 100 juta').rules) assert.deepEqual(K.parse(K.ruleQuery(r)).rules.find(x => x.key === r.key)?.value, r.value);
assert.ok(buatKriteria(saham, { bidoffer: 0 }).parse('bid tebal').errors.length, 'data yang belum ada ditolak dengan jelas');

/* Tidak ada data pasar yang ikut di kode tampilan. */
for (const d of ['', '/mesin', '/tampilan']) for (const f of readdirSync(new URL('../../resources/js/WatchlistV3' + d, import.meta.url)).filter(x => x.endsWith('.js'))) { const isi = readFileSync(new URL(`../../resources/js/WatchlistV3${d}/${f}`, import.meta.url), 'utf8'); assert.ok(!/["']20\d\d-\d\d-\d\d["'],\s*["']20\d\d/.test(isi) && !/(\d{2,},\s*){12}/.test(isi), 'data tertanam di ' + f); }
/* Uang disingkat jt, B, T. Pembaca yang mengetik M diberi tahu bahwa artinya juta. */
assert.ok(!/ M['`<]/.test(['trading', 'picks', 'ai', 'investing', 'tesis', 'grafik-tesis', 'kriteria'].map(f => readFileSync(new URL(`../../resources/js/WatchlistV3/tampilan/${f}.js`, import.meta.url), 'utf8')).join('')), 'tidak ada satuan M di tampilan');
const nilai = q => { const h = K.parse(q); assert.deepEqual(h.errors, [], q); return h.rules.find(r => r.key === 'traded_value').value; };
for (const [q, v] of [['500 juta', 5e8], ['500 M', 5e8], ['1 miliar', 1e9], ['1 B', 1e9], ['1,5 bn', 1.5e9], ['2 T', 2e12]]) assert.equal(nilai(`nilai transaksi minimal ${q}`), v, q);
assert.ok(K.parse('nilai transaksi minimal 5 M').notes.some(n => /juta/.test(n)), 'M diberi keterangan');
for (const [v, t] of [[2.5e12, 'Rp2,50 T'], [3.4e9, 'Rp3,4 B'], [12e6, 'Rp12,0 jt'], [-3.4e9, '−Rp3,4 B']]) assert.equal(uang(v), t);
console.log('OK: screener, konsensus, Picks, tesis, dan pengurai kriteria.');

/* Dropdown buatan sendiri: daftarnya selalu utuh di layar, dan semua <select> diganti. */
{
  const { letak } = await import('../../resources/js/WatchlistV3/tampilan/dropdown.js');
  const hp = { lebar: 390, tinggi: 780 }, isi = { lebar: 260, tinggi: 2000 }, kotak = (left, top, width = 230) => ({ left, top, width, bottom: top + 42 });
  for (const t of [kotak(140, 120), kotak(140, 700), kotak(300, 400, 80), kotak(-10, 10), kotak(14, 350)]) for (const layar of [hp, { lebar: 320, tinggi: 420 }]) {
    if (t.bottom > layar.tinggi) continue;
    const p = letak(t, layar, isi);
    assert.ok(p.kiri >= 8 && p.kiri + p.lebar <= layar.lebar - 8 && p.atas >= 8 && p.atas + p.tinggi <= layar.tinggi - 4, JSON.stringify([t, layar, p]));
  }
  assert.ok(letak(kotak(140, 700), hp, isi).atas < 700, 'dekat dasar layar, daftar membuka ke atas');
  const baca = f => readFileSync(new URL(`../../resources/js/WatchlistV3/tampilan/${f}`, import.meta.url), 'utf8');
  assert.match(baca('index.js'), /pasangDropdown\(akar\)/); assert.ok(!/\.wl-\w+ select\b/.test(baca('gaya.css')), 'gaya dropdown bawaan sudah tidak dipakai');
}
console.log('OK: dropdown.');

/* Pola dari Terminal: hanya yang sudah diketahui pada tanggal itu, dan Technical Labs tidak punya pengenal sendiri. */
{
  const { berjalan, polaPada } = await import('../../resources/js/WatchlistV3/mesin/pola.js'), p = (t, s, st) => ({ p: 'fwedge', t, s, st, lv: 100, tg: 120, bt: 90 });
  const isi = { terakhir: '2025-06-30', jenis: { fwedge: { nama: 'Falling Wedge', arah: 1 } }, emiten: { AAAA: [p('2025-03-03', '2025-04-10', 'gagal'), p('2025-06-02', null, 'jalan'), p(null, null, 'calon')], BBBB: [p(null, null, 'calon')] } };
  assert.equal(polaPada(isi, 'AAAA', '2025-03-01'), null, 'belum tembus'); assert.equal(berjalan(isi, 'AAAA', '2025-04-09').length, 1); assert.equal(berjalan(isi, 'AAAA', '2025-04-10').length, 0);
  assert.equal(polaPada(isi, 'AAAA', '2025-04-09').status, 'jalan', 'gagalnya belum diketahui'); assert.equal(polaPada(isi, 'AAAA', '2025-04-20').status, 'gagal'); assert.equal(polaPada(isi, 'AAAA', '2025-05-30'), null);
  assert.equal(polaPada(isi, 'AAAA', '2025-06-30').status, 'jalan'); assert.equal(polaPada(isi, 'BBBB', '2025-06-30').status, 'calon'); assert.equal(polaPada(isi, 'BBBB', '2025-06-27'), null, 'calon hanya untuk hari terakhir'); assert.equal(polaPada(null, 'AAAA', '2025-06-30'), null);
  for (const d of ['', 'mesin/', 'tampilan/']) for (const f of readdirSync(new URL(`../../resources/js/WatchlistV3/${d}`, import.meta.url)).filter(x => x.endsWith('.js'))) assert.doesNotMatch(readFileSync(new URL(`../../resources/js/WatchlistV3/${d}${f}`, import.meta.url), 'utf8'), /cariPola|zigzag/, f);
  console.log('OK: pola dari Terminal.');
}
