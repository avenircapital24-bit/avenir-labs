import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';

const src = fs.readFileSync(new URL('../../resources/js/terminal/avenir-terminal-engine.js', import.meta.url), 'utf8');
const potong = (awal, akhir) => {
  const i = src.indexOf(awal), j = src.indexOf(akhir, i);
  assert.ok(i >= 0 && j > i, `Penanda tidak ada: ${awal}`);
  return src.slice(i, j + akhir.length);
};
const muat = jawaban => {
  const jeda = [];
  const k = vm.createContext({
    active: 'BUMI', console, Date, JSON, Promise, Error, SyntaxError,
    setTimeout: (f, ms) => { jeda.push(ms); f(); },
    window: { avenirAmbilTeks: async () => { const j = jawaban.shift(); if (j instanceof Error) throw j; return typeof j === 'function' ? j(k) : j; } },
  });
  vm.runInContext(potong('const MUAT_JEDA', '\n  throw galat;\n}'), k);
  return { hasil: vm.runInContext('muatEmiten("BUMI")', k), jeda, sisa: jawaban };
};
const galat = kode => Object.assign(new Error(`kode ${kode}`), { kode });

test('data utama dicoba lagi sesudah server sibuk atau berkasnya terpotong', async () => {
  const m = muat([galat(503), '{"QREAL":{"la', '{"QREAL":{"labels":["26 Q3"]}}']);
  assert.equal((await m.hasil).QREAL.labels[0], '26 Q3');
  assert.deepEqual(m.jeda, [1500, 4000]);
});

test('tetap gagal sesudah empat kali menjadi galat, bukan diganti sumber lain', async () => {
  const m = muat([galat(502), galat(502), galat(502), galat(502), '{"QREAL":{}}']);
  await assert.rejects(m.hasil, /kode 502/);
  assert.equal(m.sisa.length, 1);
  assert.doesNotMatch(src, /\/api\/emiten\/[^\n]*financials/);
});

test('sesi habis tidak diulang, emiten tanpa berkas dianggap kosong, pindah emiten berhenti', async () => {
  const habis = muat([galat(401), '{}']);
  await assert.rejects(habis.hasil, /kode 401/);
  assert.equal(habis.sisa.length, 1);
  assert.equal(JSON.stringify(await muat([galat(404)]).hasil), '{}');
  assert.equal(await muat([k => { k.active = 'ASII'; throw galat(503); }]).hasil, null);
});

test('YoY yang tidak bisa dihitung tetap kosong, tidak digambar nol', () => {
  const k = vm.createContext({ Math, isFinite, isNaN, Number, Array });
  vm.runInContext(potong('function calcYoYSeries', '\n}\n'), k);
  const y = JSON.parse(JSON.stringify(vm.runInContext('calcYoYSeries([null, 10, 20, 30, 40, 20, null, 60])', k)));
  assert.deepEqual(y.slice(0, 5), [null, null, null, null, null]);
  assert.equal(y[6], null);
  assert.ok(Math.abs(y[5] - 100) < 1e-9 && Math.abs(y[7] - 100) < 1e-9);
});
