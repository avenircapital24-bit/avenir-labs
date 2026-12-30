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
  // Lompatan 80% yang bukan rasio pemecahan: seluruh riwayat dihitung sesudahnya, periode yang melewatinya tetap kosong
  const D = deret([['2024-01-02', 1000], ['2024-06-03', 1100], ['2024-06-04', 1980 * 0.88], ['2026-12-23', 2000]]);
  D.close = D.close.map((c, i) => c * (i % 2 ? 1.01 : 1));
  const X = hitung(salin(D)), k = D.dates.indexOf('2024-06-04');
  assert.equal(X.sesuai.t[X.sesuai.mulai], '2024-06-04');
  dekat(X.summary.total_ret, (D.close.at(-1) / D.close[k] - 1) * 100, 'sejak lompatan', 1e-6);
  dekat(X.trailing.ITD.total, X.summary.total_ret, 'ITD', 1e-6);
  for (const m of ['cagr', 'maxdd', 'ulcer', 'calmar', 'ann_vol']) assert.ok(X.summary[m] != null, m);
  assert.ok(X.dd.slice(0, k).every(v => v == null));
  assert.ok(X.trailing['1T'].total > 0); assert.equal(X.trailing['3T'], undefined);
  // Lompatannya baru 40 hari: harinya kurang, jadi kosong
  const n = k + 41, Y = hitung({ dates: D.dates.slice(0, n), close: D.close.slice(0, n), vol: D.vol.slice(0, n) });
  for (const m of ['total_ret', 'cagr', 'maxdd', 'ulcer', 'calmar']) assert.equal(Y.summary[m], null, m);
});

test('harga baru membuat statistik lama dihitung ulang', () => {
  const D = mesin.rdDeriv(deret([['2025-01-02', 100], ['2026-12-23', 200]]));
  const baru = Object.assign({}, D, { close: D.close.map((c, i) => (i === D.close.length - 1 ? 260 : c)) });
  delete baru.ret; delete baru.summary;    // sama seperti fetchAndApplyRealtime
  assert.ok(mesin.rdDeriv(baru).trailing['1T'].total > D.trailing['1T'].total + 30);
});

test('potongan harga 2020 di depan lubang setahun dibuang, suspensi tidak', () => {
  const lama = deret([['2020-07-27', 520], ['2020-08-31', 550]]), baru = deret([['2021-09-01', 2640], ['2026-12-23', 1200]]);
  const gabung = (a, b) => ({ dates: [...a.dates, ...b.dates], close: [...a.close, ...b.close], vol: [...a.vol, ...b.vol] });
  const A = hitung(gabung(lama, baru)), B = hitung(salin(baru));
  assert.equal(A.sesuai.t[0], '2021-09-01');
  for (const k of ['total_ret', 'cagr', 'ann_vol', 'calmar', 'ulcer', 'maxdd']) dekat(A.summary[k], B.summary[k], k, 1e-9);
  assert.deepEqual([A.trailing, A.monthly], [B.trailing, B.monthly]);
  // disuspensi setahun: barisnya tetap ada dengan volume nol, jadi harga sebelum suspensi tetap dipakai
  const s1 = deret([['2022-01-03', 100], ['2022-02-15', 120]]), henti = deret([['2022-02-16', 120], ['2023-03-01', 120]]), s2 = deret([['2023-03-02', 125], ['2024-12-23', 150]]);
  henti.vol = henti.vol.map(() => 0);
  assert.equal(hitung(gabung(gabung(s1, henti), s2)).sesuai.t[0], '2022-01-03');
  // potongan yang panjang juga tidak dibuang
  assert.equal(hitung(gabung(deret([['2020-01-02', 100], ['2020-08-31', 120]]), deret([['2021-09-01', 130], ['2026-12-23', 150]]))).sesuai.t[0], '2020-01-02');
});

test('Drawdown Episodes terisi: lima terdalam, yang terdalam sama dengan Max DD, dan yang belum pulih ditandai', () => {
  const D = hitung(deret([['2024-01-01', 100], ['2024-02-01', 80], ['2024-03-01', 110], ['2024-04-01', 99], ['2024-05-01', 120], ['2024-12-02', 60], ['2024-12-31', 70]]));
  assert.equal(D.episodes.length, 3);
  dekat(D.episodes[0].depth, D.summary.maxdd, 'terdalam');
  assert.deepEqual([D.episodes[0].peak, D.episodes[0].trough, D.episodes[0].recover], ['2024-05-01', '2024-12-02', null]);
  assert.equal(D.episodes[0].dur, D.dates.length - 1 - D.dates.indexOf('2024-05-01'));
  assert.equal(D.episodes[1].peak, '2024-01-01'); assert.ok(D.episodes[1].recover > '2024-02-01');
  for (const e of Object.values(acuan)) {
    const A = hitung(salin(e));
    assert.ok(A.episodes.length > 0 && A.episodes.length <= 5); dekat(A.episodes[0].depth, A.summary.maxdd, 'acuan');
  }
});

test('Perbandingan Return: IHSG dan emiten terbesar sejenis, semua mulai 0% di hari yang sama', () => {
  const k = vm.runInNewContext(potong('const ADR = (function() {', 'var BASE_EMITEN_NAMES') + potong('function rdSesuai(', 'function rdMetrik(').replace(/\/\* Statistik dari[\s\S]*$/, '')
    + potong('const BANDING_JUMLAH', 'const _banding') + ';({ rdSesuai, bandingCalon, bandingGaris })');
  const E = (c, si, mc, s = 'Basic Materials') => ({ c, si, s, mc });
  const daftar = [E('ANTM', 'Mineral', 50), E('AMMN', 'Tembaga', 90), E('BRPT', 'Kimia', 80), E('TPIA', 'Kimia', 70), E('SMGR', 'Semen', 60), E('INTP', 'Semen', 55), E('KECIL', 'Semen', 1), E('KOSONG', 'Semen', null), E('BBCA', 'Banks', 999, 'Financials'), E('BMRI', 'Banks', 500, 'Financials'), E('BBRI', 'Banks', 600, 'Financials')];
  const calon = JSON.parse(JSON.stringify(k.bandingCalon('ANTM', daftar)));
  assert.deepEqual(calon.map(c => [c.tingkat, c.kode]), [['sub-industri', []], ['sektor', ['AMMN', 'BRPT', 'TPIA', 'SMGR', 'INTP', 'KECIL']]]);
  assert.deepEqual([...k.bandingCalon('BBCA', daftar)[0].kode], ['BBRI', 'BMRI']);

  const seri = {}, isi = (kode, titik) => { seri[kode] = k.rdSesuai(deret(titik)); };
  isi('ANTM', [['2021-09-01', 1000], ['2026-12-29', 1500]]);
  isi('AMMN', [['2023-07-07', 1000], ['2026-12-29', 4000]]);                                     // baru tercatat 2023
  isi('BRPT', [['2021-09-01', 1000], ['2024-01-02', 1000], ['2024-01-03', 200], ['2026-12-29', 400]]);   // pecah 1:5
  isi('TPIA', [['2021-09-01', 100], ['2026-12-29', 90]]); isi('SMGR', [['2021-09-01', 100], ['2026-12-29', 50]]); isi('INTP', [['2021-09-01', 100], ['2026-12-29', 60]]);
  seri.IHSG = { t: ['2021-08-31', '2026-12-28'], nilai: [6000, 5400], mulai: 0, ragu: [] };
  const X = seri.ANTM, semua = k.bandingGaris('ANTM', X, seri, calon, 0), setahun = k.bandingGaris('ANTM', X, seri, calon, 252);
  assert.equal(semua.awal, '2021-09-01');
  assert.equal(semua.asal.tingkat, 'sektor');
  assert.deepEqual([...semua.garis.map(g => g.kode)], ['ANTM', 'IHSG', 'BRPT', 'TPIA', 'SMGR', 'INTP']);   // AMMN belum tercatat, diganti yang terbesar berikutnya
  assert.deepEqual([...setahun.garis.map(g => g.kode)], ['ANTM', 'IHSG', 'AMMN', 'BRPT', 'TPIA', 'SMGR']);
  for (const B of [semua, setahun]) for (const g of B.garis) { assert.equal(g.isi[0], 0); assert.equal(g.isi.length, B.t.length); }
  assert.deepEqual([...semua.garis.map(g => g.isi.at(-1))], [50, -10, 100, -10, -50, -40]);
  assert.equal(setahun.awal, X.t.filter(h => h <= '2025-12-29').at(-1));   // sama dengan hari dasar 1 Tahun di Trailing Returns
  assert.equal(k.bandingGaris('ANTM', X, seri, calon, 756).awal, X.t.filter(h => h <= '2023-12-29').at(-1));

  // Emiten baru IPO: mulai dari hari pertamanya sendiri. Tanpa jawaban server: garisnya sendiri tetap tampil.
  isi('BARU', [['2026-06-01', 100], ['2026-12-29', 150]]);
  assert.equal(k.bandingGaris('BARU', seri.BARU, seri, k.bandingCalon('BARU', [...daftar, E('BARU', 'Banks', 2, 'Financials')]), 1260).awal, '2026-06-01');
  assert.deepEqual([...k.bandingGaris('ANTM', X, {}, calon, 0).garis.map(g => g.kode)], ['ANTM']);
});
