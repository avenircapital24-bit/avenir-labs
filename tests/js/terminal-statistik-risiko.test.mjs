import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';

// Statistik menu Technical & Risk (IT-20261224-001). risk-acuan.json berisi harga dan angka keluaran transform.py yang
// tertanam di prototipe docs/PRD/avenir-terminal/Avenir-Terminal-10.html, jadi rumusnya dicocokkan dengan sumber aslinya.
const src = fs.readFileSync(new URL('../../resources/js/terminal/avenir-terminal-engine.js', import.meta.url), 'utf8');
const acuan = JSON.parse(fs.readFileSync(new URL('./risk-acuan.json', import.meta.url), 'utf8'));
const potong = (awal, akhir) => {
  const i = src.indexOf(awal), j = src.indexOf(akhir, i);
  assert.ok(i >= 0 && j > i, `Penanda tidak ada: ${awal}`);
  return src.slice(i, j);
};
const ada = src.includes('function rdSesuai(') ? 'rdSesuai' : 'rdDeriv';
const mesin = vm.runInNewContext(
  potong('const ADR = (function() {', 'var BASE_EMITEN_NAMES') + potong('function rHalfEven(', '/*')
  + 'const TA = { sma: a => a };' + potong(`function ${ada}(`, 'function rdTrx(') + '; ({ rdDeriv })');
const hitung = D => JSON.parse(JSON.stringify(mesin.rdDeriv(D)));
const dekat = (a, b, ket, batas = 0.006) => assert.ok(a != null && Math.abs(a - b) <= batas, `${ket}: ${a}, seharusnya ${b}`);

// Hari bursa Senin sampai Jumat, harga di antara dua titik ditarik lurus.
function deret(titik) {
  const dates = [], close = [];
  titik.slice(1).forEach(([t1, c1], k) => {
    const [t0, c0] = titik[k], a = Date.parse(t0), b = Date.parse(t1);
    for (let x = k ? a + 864e5 : a; x <= b; x += 864e5) {
      if ([0, 6].includes(new Date(x).getUTCDay())) continue;
      dates.push(new Date(x).toISOString().slice(0, 10)); close.push(c0 + (c1 - c0) * (x - a) / (b - a));
    }
  });
  return { dates, close, vol: close.map(() => 1) };
}
const salin = ({ dates, close, vol }) => ({ dates: [...dates], close: [...close], vol: [...vol] });

test('angka ringkasan sama dengan transform.py', () => {
  for (const [kode, e] of Object.entries(acuan)) {
    const S = hitung(salin(e)).summary;
    for (const [k, v] of Object.entries(e.acuan)) dekat(S[k], v, `${kode} ${k}`, k === 'winrate' ? 0.051 : 0.0051);
  }
});

test('pemecahan saham 1:5 tidak mengubah CAGR, Max DD, volatilitas, dan grafiknya', () => {
  const asli = acuan.BBCA, i = asli.dates.indexOf('2021-10-13'), mentah = salin(asli);
  assert.ok(i > 0);
  mentah.close = mentah.close.map((c, k) => (k < i ? c * 5 : c));
  const harga = [...mentah.close], A = hitung(salin(asli)), B = hitung(mentah);
  assert.deepEqual(mentah.close, harga);   // harga mentah tetap
  for (const k of Object.keys(asli.acuan)) dekat(B.summary[k], A.summary[k], k, 1e-6);
  assert.deepEqual([B.dd, B.rvol, B.monthly], [A.dd, A.rvol, A.monthly]);
});

test('Trailing Returns BBCA dan AADI dihitung per periode, bukan sejak data pertama', () => {
  const bbca = hitung(deret([['2021-09-01', 32825], ['2021-10-12', 36600], ['2021-10-13', 7525], ['2025-12-23', 8025], ['2026-11-23', 5675], ['2026-12-23', 5950]])).trailing;
  dekat(bbca['1T'].total, (5950 / 8025 - 1) * 100, 'BBCA 1T'); dekat(bbca['1B'].total, (5950 / 5675 - 1) * 100, 'BBCA 1B');
  dekat(bbca.ITD.total, (5950 * 5 / 32825 - 1) * 100, 'BBCA sejak awal');
  const aadi = hitung(deret([['2024-12-05', 6650], ['2025-12-23', 7025], ['2025-12-31', 7000], ['2026-11-23', 9850], ['2026-12-23', 9050]])).trailing;
  dekat(aadi['1T'].total, (9050 / 7025 - 1) * 100, 'AADI 1T'); dekat(aadi['1T'].cagr, aadi['1T'].total, 'AADI 1T setahun');
  dekat(aadi['1B'].total, (9050 / 9850 - 1) * 100, 'AADI 1B'); dekat(aadi.YTD.total, (9050 / 7000 - 1) * 100, 'AADI YTD');
  assert.equal(aadi['3T'], undefined);     // datanya belum tiga tahun
});

test('return bulanan memakai penutupan bulan sebelumnya', () => {
  for (const [kode, e] of Object.entries(acuan)) {
    const mo = hitung(salin(e)).monthly;
    for (const [k, v] of Object.entries(e.monthly)) dekat(mo[k], v, `${kode} ${k}`, 0.011);
  }
});

test('yang tidak bisa dipastikan menjadi kosong, bukan angka karangan', () => {
  const datar = hitung(deret([['2026-01-02', 50], ['2026-12-23', 50]]));
  for (const k of ['sharpe', 'sortino', 'omega', 'calmar']) assert.equal(datar.summary[k], null, k);
  // Lompatan 80% yang bukan rasio pemecahan: angka yang melewatinya kosong, setahun terakhir tetap ada
  const D = deret([['2024-01-02', 1000], ['2024-06-03', 1100], ['2024-06-04', 1980 * 0.88], ['2026-12-23', 2000]]);
  D.close = D.close.map((c, i) => c * (i % 2 ? 1.01 : 1));
  const X = hitung(D);
  for (const k of ['total_ret', 'cagr', 'maxdd', 'ulcer', 'calmar']) assert.equal(X.summary[k], null, k);
  assert.ok(X.summary.ann_vol > 0); assert.ok(X.trailing['1T'].total > 0);
  assert.equal(X.trailing['3T'], undefined); assert.equal(X.trailing.ITD.total, null);
});

test('harga baru membuat statistik lama dihitung ulang', () => {
  const D = mesin.rdDeriv(deret([['2025-01-02', 100], ['2026-12-23', 200]]));
  const baru = Object.assign({}, D, { close: D.close.map((c, i) => (i === D.close.length - 1 ? 260 : c)) });
  delete baru.ret; delete baru.summary;    // sama seperti fetchAndApplyRealtime
  assert.ok(mesin.rdDeriv(baru).trailing['1T'].total > D.trailing['1T'].total + 30);
});
