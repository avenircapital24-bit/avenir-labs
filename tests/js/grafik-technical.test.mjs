import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';
import { ALAT } from '../../resources/js/terminal/grafik/gambar.mjs';
import { lukisCandle, angkaBulat, tandaWaktu, ukuranCandle } from '../../resources/js/terminal/grafik/candle.mjs';

const baca = p => fs.readFileSync(new URL('../../' + p, import.meta.url), 'utf8');
const mesin = baca('resources/js/terminal/avenir-terminal-engine.js'), dialog = baca('public/js/avenir-indicators.js'), pengendali = baca('app/Http/Controllers/Api/ChartDrawingController.php');
const potong = (s, awal, akhir) => { const a = s.indexOf(awal), b = s.indexOf(akhir, a); assert.ok(a >= 0 && b > a, `penanda tidak ada: ${awal}`); return s.slice(a, b + akhir.length); };
const kotak = vm.createContext({});
vm.runInContext([
  potong(mesin, 'const IND_DEFS = {', '\n};'), potong(mesin, 'function chBase(D) {', '\n}'), potong(mesin, 'const TA = {', '\n};'), potong(mesin, 'const TAX = {', '\n};'),
  'this.IND_DEFS = IND_DEFS; this.TA = TA; this.TAX = TAX; this.chBase = chBase;',
].join('\n'), kotak);
const { IND_DEFS, TA, TAX, chBase } = kotak;

/** Spesifikasi PHP dibaca dari berkasnya, supaya batas di layar dan di server tidak bisa berbeda diam-diam. */
const spesifikasi = () => {
  const isi = potong(pengendali, 'private const IND_SPECS = [', '\n    ];'), hasil = {};
  for (const [, id, badan] of isi.matchAll(/^ {8}'(\w+)' => \[([\s\S]*?)\],?(?=\n {8}'|\n {4}\])/gm)) {
    hasil[id] = Object.fromEntries([...badan.matchAll(/'(\w+)' => \['min' => ([\d.-]+), 'max' => ([\d.]+), 'int' => (true|false)\]/g)].map(m => [m[1], [+m[2], +m[3]]]));
  }
  return hasil;
};

test('indikator di dialog, mesin, dan server memakai daftar dan batas yang sama', () => {
  const id = [...potong(dialog, 'const TARGET_IDS = [', ']').matchAll(/'(\w+)'/g)].map(m => m[1]), php = spesifikasi();
  assert.ok(id.length >= 29);
  assert.deepEqual([...id].sort(), Object.keys(php).sort());
  for (const k of id) {
    assert.ok(IND_DEFS[k]?.desc && IND_DEFS[k].abbr, `${k} belum punya keterangan`);
    assert.deepEqual(Object.fromEntries([...IND_DEFS[k].p].map(p => [p.k, [p.min, p.max]])), php[k], `batas ${k} berbeda`);
  }
});

test('alat lukis yang bisa dipakai semuanya bisa disimpan', () => {
  const php = [...potong(pengendali, 'TYPES = [', ']').matchAll(/'(\w+)'/g)].map(m => m[1]);
  assert.deepEqual(Object.keys(ALAT).filter(k => !php.includes(k)), []);
});

test('hari tanpa harga tetap kosong dan pembukaan yang tidak ada tidak dikarang', () => {
  const b = chBase({ dates: ['2026-08-03', '2026-08-04', '2026-08-05'], open: [100, 0, null], high: [110, 0, 108], low: [95, 0, 101], close: [105, 0, 104], vol: [10, 0, 5] });
  assert.deepEqual([...b.close], [105, null, 104]); assert.deepEqual([...b.low], [95, null, 101]);
  assert.deepEqual([...b.kosong], [false, false, true]);
  const t = chBase({ dates: ['2026-08-03'], open: [100], high: [0], low: [null], close: [104], vol: [1] }); assert.deepEqual([t.tanpaH[0], t.tanpaL[0]], [true, true]);
});

test('hari yang ditandai server tanpa kisaran digambar garis datar, yang cuma tanpa pembukaan tetap bersumbu', () => {
  const b = chBase({ dates: ['2026-09-03', '2026-10-05', '2026-12-23'], open: [108, 109, 110], high: [108, 112, 115], low: [108, 104, 109], close: [108, 109, 111], vol: [1, 1, 1], tanpaBuka: ['2026-09-03', '2026-10-05'], tanpaKisaran: ['2026-09-03'] });
  assert.deepEqual([[...b.kosong], [...b.tanpaH], [...b.tanpaL]], [[true, true, false], [true, false, false], [true, false, false]]);
  assert.deepEqual([[...b.high], [...b.low]], [[108, 112, 115], [108, 104, 109]]);
  const kotakLukis = c => { const r = []; lukisCandle({ fillRect: (...q) => r.push(q) }, 1, { x: 10, badan: 7, sumbu: 1, warna: '#fff', ...c }); return r; };
  assert.deepEqual(kotakLukis({ o: null, h: 50, l: 50, c: 50 }), [[7, 49, 7, 2]]);
  assert.deepEqual(kotakLukis({ o: null, h: 40, l: 60, c: 50 })[0], [10, 40, 1, 20]);
});

test('Parabolic SAR, RSI, ATR, EMA, dan CCI sama dengan hitungan TA-Lib', () => {
  const { h, l, c, sar, rsi, atr, ema, cci } = JSON.parse(baca('tests/js/grafik-talib.json'));
  const sama = (a, b, n) => b.forEach((v, i) => assert.ok(Math.abs(a.at(i - b.length) - v) < 1e-3, `${n}: ${a.at(i - b.length)} seharusnya ${v}`));
  sama(TAX.psar(h, l, 0.02, 0.2), sar, 'SAR'); sama(TA.rsi(c, 14), rsi, 'RSI'); sama(TA.atr(h, l, c, 14), atr, 'ATR'); sama(TA.ema(c, 20), ema, 'EMA');
  if (TAX.cci) sama(TAX.cci(h, l, c, 20), cci, 'CCI');
});

test('pita Supertrend tidak melonggar selama arahnya sama', () => {
  const { h, l, c } = JSON.parse(baca('tests/js/grafik-talib.json')), { st, dir } = TAX.supertrend(h, l, c, 10, 2);
  for (let i = 1; i < st.length; i++) if (st[i - 1] != null && dir[i] === dir[i - 1]) assert.ok(dir[i] === 1 ? st[i] >= st[i - 1] - 1e-9 : st[i] <= st[i - 1] + 1e-9, `bar ${i}`);
});

test('sumbu candle selalu di tengah badan dan antar candle ada celah', () => {
  for (const dpr of [1, 1.5, 2, 2.625, 3]) for (let j = 1.2; j < 60; j += 0.35) {
    const { badan, sumbu } = ukuranCandle(j, dpr);
    assert.equal((badan - sumbu) % 2, 0, `jarak ${j} dpr ${dpr}`); if (badan > sumbu) assert.ok(badan < j * dpr, `menempel di ${j}`);
  }
});

test('penanda tanggal tidak berdempetan dan tahun menang atas bulan', () => {
  const hari = []; for (let t = Date.UTC(2025, 9, 1); t < Date.UTC(2026, 3, 1); t += 864e5) if (![0, 6].includes(new Date(t).getUTCDay())) hari.push(new Date(t).toISOString().slice(0, 10));
  const p = tandaWaktu(hari, 0, hari.length - 1, i => i * 6, 60);
  assert.ok(p.some(q => q.teks === '2026' && q.tebal)); p.slice(1).forEach((q, i) => assert.ok(q.x - p[i].x >= 60 * 0.72));
  assert.ok(angkaBulat(4800, 6700, 6).every(v => v % 100 === 0));
});
