import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';

// Kartu Distribusi Sektor: label emiten tidak boleh menimpa label lain, titik, garis median, atau tulisan median.
const src = fs.readFileSync(new URL('../../resources/js/terminal/avenir-terminal-engine.js', import.meta.url), 'utf8');
const awal = src.indexOf('function susunLabelSebaran('), akhir = src.indexOf('/* Kotak info grafik sebaran', awal);
assert.ok(awal >= 0 && akhir > awal, 'Fungsi label sebaran tidak ditemukan');
const konteks = vm.createContext({ Math, Infinity });
vm.runInContext(`${src.slice(awal, akhir)}\nthis.susun = susunLabelSebaran;`, konteks);

const batas = [40, 1, 340, 230], tulisanMedian = [62, 4, 120, 14], garisX = 57;
const susun = titik => [...konteks.susun(titik, { batas, garisX, kotakLain: [tulisanMedian] })];
const titik = (x, y, lain = {}) => ({ x, y, r: 4.1, w: 26, h: 7.6, label: true, wajib: false, ...lain });
const timpa = (a, b) => a[0] < b[2] && a[2] > b[0] && a[1] < b[3] && a[3] > b[1];
const kena = (k, t) => Math.hypot(Math.max(k[0] - t.x, 0, t.x - k[2]), Math.max(k[1] - t.y, 0, t.y - k[3])) < t.r;

function periksa(semua, hasil) {
  hasil.forEach(({ kotak: k }, n) => {
    assert.ok(k[0] >= batas[0] && k[1] >= batas[1] && k[2] <= batas[2] && k[3] <= batas[3], 'label keluar dari grafik');
    assert.ok(!timpa(k, tulisanMedian), 'label menimpa tulisan median');
    assert.ok(!(k[0] < garisX && k[2] > garisX), 'label dilewati garis median');
    semua.forEach(t => assert.ok(!kena(k, t), 'label menimpa titik'));
    hasil.slice(n + 1).forEach(l => assert.ok(!timpa(k, l.kotak), 'label menimpa label lain'));
  });
}

test('titik yang sendirian diberi label tepat di atasnya', () => {
  const [l] = susun([titik(200, 100)]);
  assert.equal((l.kotak[0] + l.kotak[2]) / 2, 200);
  assert.ok(l.kotak[3] < 100 - 4.1);
  assert.equal(l.garis, null);
});

test('titik tanpa label tetap dihindari', () => {
  const semua = [titik(200, 100), titik(205, 89, { label: false }), titik(212, 100, { label: false })];
  const hasil = susun(semua);
  assert.equal(hasil.length, 1);
  periksa(semua, hasil);
});

test('sebaran padat: tidak ada yang bertumpuk dan emiten terpilih selalu berlabel', () => {
  let benih = 7; const acak = () => (benih = benih * 16807 % 2147483647) / 2147483647;
  for (let n = 0; n < 150; n++) {
    // sebagian besar menumpuk di kiri, seperti P/BV
    const semua = Array.from({ length: 20 + Math.floor(acak() * 140) }, (_, i) => titik(41 + (acak() < .8 ? acak() * 25 : acak() * 290), 20 + acak() * 205, { label: acak() < .6 || !i, wajib: !i, penting: i < 6, r: i ? 4.1 : 7.3 }));
    const hasil = susun(semua);
    assert.ok(hasil.some(l => l.i === 0), 'emiten terpilih kehilangan label');
    periksa(semua, hasil);
  }
});
