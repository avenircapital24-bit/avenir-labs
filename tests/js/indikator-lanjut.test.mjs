import assert from 'node:assert/strict';
import fs from 'node:fs';
import test from 'node:test';
import { DEFS, hitung } from '../../resources/js/terminal/grafik/indikator-lanjut.mjs';

// Pembandingnya dibuat dengan TA-Lib dan pandas dari 260 bar buatan, termasuk bar datar dan bar tanpa transaksi.
const A = JSON.parse(fs.readFileSync(new URL('./indikator-acuan.json', import.meta.url), 'utf8')), n = A.data.close.length;
const X = { ...A.data, dates: Array.from({ length: n }, (_, i) => new Date(Date.UTC(2026, 0, 5) + (Math.floor(i / 5) * 7 + i % 5) * 864e5).toISOString().slice(0, 10)) };
const pakai = (k, d = X) => hitung({ type: k, color: '#e0a940', params: Object.fromEntries(DEFS[k].p.map(p => [p.k, p.def])) }, d);
const seri = s => [...(s.lines ?? []).map(g => g.data), ...(s.hist ? [s.hist.data] : [])];
const baca = f => fs.readFileSync(new URL(`../../${f}`, import.meta.url), 'utf8');

for (const [k, acuan] of Object.entries(A.acuan)) test(`${k} sama dengan hitungan pembanding`, () => {
  const s = seri(pakai(k)); assert.equal(s.length, acuan.length); let cocok = 0;
  acuan.forEach((d, j) => d.forEach((v, m) => {
    const i = A.ambil[m], x = s[j][i] ?? null;
    if (v == null) { assert.equal(x, null, `${k}[${j}] bar ${i} seharusnya kosong, dapat ${x}`); return; }
    assert.ok(x != null && Math.abs(x - v) <= 1e-6 * Math.max(1, Math.abs(v)), `${k}[${j}] bar ${i}: ${x}, pembanding ${v}`); cocok += 1;
  })); assert.ok(cocok >= 30, `${k} hanya ${cocok} titik`);
});

test('fraktal menandai puncak dan lembah yang sama dengan pembanding', () => {
  const s = pakai('fraktal').marks; assert.deepEqual(s.map(m => [m.i, m.dir]).sort((a, b) => a[0] - b[0] || a[1] - b[1]), [...A.fraktal].sort((a, b) => a[0] - b[0] || a[1] - b[1]));
  s.forEach(m => assert.equal(m.price, m.dir === 1 ? X.low[m.i] : X.high[m.i])); assert.ok(s.every(m => m.i <= n - 3), 'dua bar terakhir belum bisa dipastikan');
});

test('puncak dan lembah rata ditandai sekali, di bar terakhirnya, seperti di TradingView', () => {
  const R = A.fraktalRata, m = R.high.length, Y = { high: R.high, low: R.low, open: R.low, close: R.low, vol: R.low, dates: Array(m).fill('2026-01-05') }, urut = a => a.sort((x, y) => x[0] - y[0] || x[1] - y[1]);
  for (const [k, h] of Object.entries(R.hasil)) assert.deepEqual(urut(hitung({ type: 'fraktal', params: { n: +k } }, Y).marks.map(q => [q.i, q.dir])), urut(h), `n ${k}`);
  const h = [1, 2, 5, 5, 5, 2, 1, 1], D = { high: h, low: h.map(() => 1), open: h, close: h, vol: h, dates: h.map(() => '2026-01-05') };
  assert.deepEqual(hitung({ type: 'fraktal', params: { n: 2 } }, D).marks.map(q => q.i), [4]);
});

test('hari tanpa data dilewati, bukan memutus atau mengubah hasilnya', () => {
  const sisip = [20, 21, 150], tambah = (a, v) => { const o = [...a]; sisip.forEach(i => o.splice(i, 0, v)); return o; }, Y = Object.fromEntries(Object.entries(X).map(([k, a]) => [k, tambah(a, k === 'dates' ? '2026-01-01' : k === 'vol' ? 0 : null)]));
  Object.keys(DEFS).forEach(k => { const a = seri(pakai(k)), b = seri(pakai(k, Y)); a.forEach((d, j) => { const geser = d.length - n, isi = d.slice(geser), y = b[j].slice(geser).filter((_, i) => !sisip.includes(i)); assert.deepEqual(y, isi, k); sisip.forEach(i => assert.equal(b[j][i + geser], null, k)); }); });
});

test('data yang terlalu pendek, datar, atau tanpa volume tidak menghasilkan angka rusak', () => {
  const datar = { open: Array(80).fill(100), high: Array(80).fill(100), low: Array(80).fill(100), close: Array(80).fill(100), vol: Array(80).fill(0), dates: X.dates.slice(0, 80) }, pendek = Object.fromEntries(Object.entries(X).map(([k, a]) => [k, a.slice(0, 3)]));
  for (const D of [datar, pendek, { open: [], high: [], low: [], close: [], vol: [], dates: [] }]) Object.keys(DEFS).forEach(k => seri(pakai(k, D)).flat().forEach(v => assert.ok(v == null || Number.isFinite(v), k)));
});

test('definisi, dialog, dan server memuat indikator serta batas yang sama', async () => {
  const php = baca('app/Http/Controllers/Api/ChartDrawingController.php'), blok = php.slice(php.indexOf('const IND_SPECS'), php.indexOf('\n    ];', php.indexOf('const IND_SPECS')));
  const server = Object.fromEntries([...blok.matchAll(/^ {8}'([a-z]+)' => \[([\s\S]*?)\],$(?=\n {8}'|(?![\s\S]))/gm)].map(([, k, isi]) => [k, Object.fromEntries([...isi.matchAll(/'(\w+)' => \['min' => ([\d.]+), 'max' => ([\d.]+), 'int' => (true|false)\]/g)].map(m => [m[1], [+m[2], +m[3], m[4] === 'true']]))]));
  const mesin = baca('resources/js/terminal/avenir-terminal-engine.js'), i = mesin.indexOf('const IND_DEFS = {'), IND_DEFS = Function(`${mesin.slice(i, mesin.indexOf('\n};', i) + 3)} return IND_DEFS;`)(); Object.assign(IND_DEFS, DEFS);
  globalThis.window = globalThis; globalThis.document ??= { addEventListener() {}, getElementById: () => null, querySelector: () => null, readyState: 'loading' }; globalThis.AvIndLanjut = { DEFS, hitung }; globalThis.IND_DEFS = IND_DEFS; globalThis.addEventListener ??= () => {};
  Function(baca('public/js/avenir-indicators.js'))(); const dialog = globalThis.AvInd.TARGET_IDS, kelompok = globalThis.AvInd.CATEGORIES;
  assert.equal(new Set(dialog).size, dialog.length); assert.deepEqual([...dialog].sort(), Object.keys(server).sort());
  dialog.forEach(k => { const d = IND_DEFS[k]; assert.match(k, /^[a-z]{2,12}$/); assert.ok(d?.abbr && d.desc && kelompok.includes(d.group), k); d.p.forEach(p => { assert.deepEqual(server[k][p.k], [p.min, p.max, p.step === 1], `${k}.${p.k}`); assert.ok(p.def >= p.min && p.def <= p.max); }); });
  assert.equal(new Set(dialog.map(k => IND_DEFS[k].abbr)).size, dialog.length, 'singkatannya tidak boleh kembar');
});
