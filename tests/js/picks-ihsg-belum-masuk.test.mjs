import test from 'node:test';
import assert from 'node:assert/strict';
import { filterIhsg } from '../../resources/js/WatchlistV3/mesin/portofolio.js';

const hari = Array.from({ length: 80 }, (_, i) => new Date(Date.UTC(2026, 8, 1 + i)).toISOString().slice(0, 10));
const naik = new Map(hari.map((d, i) => [d, 5000 + i * 10])), tanpa = (...i) => new Map([...naik].filter(([d]) => !i.includes(hari.indexOf(d))));

test('sesi terakhir yang penutupan IHSG-nya belum masuk memakai filter sesi sebelumnya', () => {
  const lengkap = filterIhsg(hari, naik), kurang = filterIhsg(hari, tanpa(78, 79));
  assert.equal(lengkap[77], true);
  assert.deepEqual(kurang.slice(0, 78), lengkap.slice(0, 78));
  assert.deepEqual(kurang.slice(78), [true, true]);
});

test('sesi kosong di tengah riwayat tetap mematikan filter, seperti sebelumnya', () => {
  const r = filterIhsg(hari, tanpa(60));
  assert.equal(r[59], true);
  assert.ok(r.slice(60).every(x => x === null));
});

test('tanpa data IHSG sama sekali, filter kosong', () => assert.ok(filterIhsg(hari, new Map()).every(x => x === null)));
