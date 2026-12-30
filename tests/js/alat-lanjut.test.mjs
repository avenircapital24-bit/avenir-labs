import assert from 'node:assert/strict';
import fs from 'node:fs';
import test from 'node:test';
import { bentukAlat, hitungPosisi, kenaBentuk, LANJUT, profilVolume, vwapDari } from '../../resources/js/terminal/grafik/alat-lanjut.mjs';
import { ALAT, KELOMPOK, TITIK } from '../../resources/js/terminal/grafik/gambar.mjs';
import { IKON } from '../../resources/js/Pages/AvenirTerminal/Partials/Teknikal/ikon.js';

const D = { dates: ['2026-12-21', '2026-12-22', '2026-12-23', '2026-12-24', '2026-12-28'], open: [100, 102, 104, 103, 106], high: [104, 106, 108, 107, 110], low: [98, 101, 102, 101, 105], close: [102, 104, 103, 106, 109], vol: [10, 20, 30, 0, 40] };
const alat = { xAt: i => 50 + i * 40, yAt: p => 400 - (p - 90) * 10, kanan: 400, panel: { top: 0, h: 400 }, T: { up: '#00c076', dn: '#ff4056' }, data: D, teksHarga: v => String(Math.round(v)) };

test('tiap alat punya nama, tempat di bilah, ikon, dan diterima server', () => {
  const php = fs.readFileSync(new URL('../../app/Http/Controllers/Api/ChartDrawingController.php', import.meta.url), 'utf8'), types = [...php.match(/const TYPES = \[([\s\S]*?)\];/)[1].matchAll(/'([a-z]+)'/g)].map(m => m[1]);
  const bilah = KELOMPOK.flatMap(([, d]) => d); assert.deepEqual([...bilah].sort(), Object.keys(ALAT).sort()); assert.deepEqual([...types].sort(), Object.keys(ALAT).sort());
  Object.keys(ALAT).forEach(k => { assert.ok(IKON[k], k); assert.ok(ALAT[k].length > 2); }); assert.equal(new Set(Object.values(ALAT)).size, Object.keys(ALAT).length);
});

test('VWAP dari titik sama dengan hitungan tangan, dan hari tanpa transaksi melanjutkan nilainya', () => {
  const khas = i => (D.high[i] + D.low[i] + D.close[i]) / 3, v = vwapDari(D, 1);
  assert.equal(v[0], null); assert.equal(v[1], khas(1)); assert.ok(Math.abs(v[2] - (khas(1) * 20 + khas(2) * 30) / 50) < 1e-9); assert.equal(v[3], v[2]);
  assert.ok(Math.abs(v[4] - (khas(1) * 20 + khas(2) * 30 + khas(4) * 40) / 90) < 1e-9); assert.equal(vwapDari(D, 99).filter(x => x != null).length, 1);
});

test('profil volume: jumlahnya utuh, sebarannya menurut harga, dan area nilainya memuat 70%', () => {
  const v = profilVolume(D, 4, 0, 12); assert.ok(Math.abs(v.total - 100) < 1e-9); assert.deepEqual([v.lo, v.hi, v.a, v.b], [98, 110, 0, 4]);
  // pembanding: bar pertama 98 sampai 104 bervolume 10, jadi tiap baris selebar 1 mendapat 10/6
  assert.ok(Math.abs(v.jumlah[0] - 10 / 6) < 1e-9); const baris = k => [[98, 104, 10], [101, 106, 20], [102, 108, 30], [105, 110, 40]].reduce((s, [l, h, q]) => s + q * Math.max(0, Math.min(h, 99 + k) - Math.max(l, 98 + k)) / (h - l), 0);
  v.jumlah.forEach((q, k) => assert.ok(Math.abs(q - baris(k)) < 1e-9, k)); assert.equal(v.poc, v.jumlah.indexOf(Math.max(...v.jumlah)));
  assert.ok(v.jumlah.slice(v.va[0], v.va[1] + 1).reduce((s, x) => s + x, 0) >= 70 - 1e-9); assert.ok(Math.abs(v.turun.reduce((s, x) => s + x, 0) - 30) < 1e-9);
  assert.equal(profilVolume({ ...D, vol: [0, 0, 0, 0, 0] }, 0, 4), null); assert.equal(profilVolume({ ...D, high: D.close, low: D.close, open: D.close }, 0, 0, 5).total, 10);
});

test('posisi: persen dan rasio benar, titiknya tidak bisa terbalik, dan tepi kanannya sama', () => {
  assert.deepEqual(hitungPosisi([{ p: 100 }, { p: 110 }, { p: 95 }]), { target: 10, stop: -5, rasio: 2 }); assert.equal(hitungPosisi([{ p: 100 }, { p: 110 }, { p: 100 }]).rasio, null);
  for (const [k, arah] of [['long', 1], ['short', -1]]) {
    const p = LANJUT[k].lengkapi([{ i: 2, p: 100 }], { lebar: 50, rentang: 50 }); assert.equal(p.length, 3); assert.equal(p[1].i, p[2].i); assert.ok((p[1].p - 100) * arah > 0 && (p[2].p - 100) * arah < 0); assert.ok(Math.abs(hitungPosisi(p).rasio - 2) < 1e-9);
    p[1] = { i: 9, p: 100 - 20 * arah }; LANJUT[k].ikat(p, 1); assert.deepEqual([p[1].p, p[2].i], [100, 9]);
  }
  assert.ok(LANJUT.long.lengkapi([{ i: 0, p: 1 }], { lebar: 50, rentang: 900 })[2].p >= 0);
});

test('semua alat punya bentuk yang bisa digambar dan disentuh di tempat yang terlihat', () => {
  const titik = { long: [[0, 100], [3, 108], [3, 96]], short: [[0, 100], [3, 92], [3, 104]], rotrect: [[0, 100], [3, 106], [1, 98]], path: [[0, 100], [1, 106], [3, 99]], polyline: [[0, 100], [1, 106], [3, 99], [0, 100]], highlighter: [[0, 100], [1, 102], [2, 101]] };
  Object.keys(LANJUT).forEach(k => {
    const g = { type: k, w: 2, color: '#4d9fff', pts: (titik[k] ?? (TITIK[k] === 1 ? [[1, 103]] : [[0, 98], [3, 107]])).map(([i, p]) => ({ i, p })) }, b = bentukAlat(alat, g); assert.ok(b.length, k);
    b.forEach(q => (q.g ?? q.b ?? [q]).forEach(t => assert.ok(Number.isFinite(t.x) && Number.isFinite(t.y), k)));
    const pas = b.find(q => q.g?.length > 1) ?? b.find(q => q.b), d = pas.g ?? pas.b, x = pas.g ? (d[0].x + d[1].x) / 2 : d.reduce((s, t) => s + t.x, 0) / d.length, y = pas.g ? (d[0].y + d[1].y) / 2 : d.reduce((s, t) => s + t.y, 0) / d.length;
    assert.ok(kenaBentuk(alat, g, x, y, 6, true), `${k} tidak tersentuh`); assert.ok(!kenaBentuk(alat, g, -300, -300, 6, true), k);
    assert.doesNotThrow(() => bentukAlat(alat, { ...g, pts: g.pts.slice(0, 1) }), k);
  });
});

test('rentang tanggal menghitung bar, hari kalender, dan volumenya', () => {
  const s = bentukAlat(alat, { type: 'daterange', pts: [{ i: 0, p: 100 }, { i: 4, p: 105 }] }).find(q => q.s).s; assert.match(s, /^4 bar, 7 hari, vol 90 lembar$/);
  assert.match(bentukAlat({ ...alat, satuanVolume: 'lot' }, { type: 'daterange', pts: [{ i: 3, p: 100 }, { i: 9, p: 105 }] }).find(q => q.s).s, /^6 bar, vol 40 lot$/);
});
