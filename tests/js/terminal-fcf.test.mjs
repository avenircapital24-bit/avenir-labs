import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';

// Kartu Cash Flow: FCF adalah arus kas operasi dikurangi capex, dan kalau belum bisa dihitung kartunya menulis alasannya.
const src = fs.readFileSync(new URL('../../resources/js/terminal/avenir-terminal-engine.js', import.meta.url), 'utf8');
const potong = (awal, akhir) => {
  const i = src.indexOf(awal), j = src.indexOf(akhir, i);
  assert.ok(i >= 0 && j > i, `Penanda tidak ada: ${awal}`);
  return src.slice(i, j);
};

function gambar(Q, { m = 'fcf', b = 'q', sec = 'D', pilih = true } = {}) {
  const wadah = { style: {} };
  const el = { cfChart: { closest: () => wadah, getContext: () => null }, cfHead: { innerHTML: '' }, cfNote: { innerHTML: '' } };
  let seri = null, label = null;
  const tombol = { dataset: { m: 'fcf' }, style: {} }, basis = ['ytd', 'ttm', 'q'].map(x => ({ dataset: { b: x }, style: {}, nyala: false, classList: { toggle(_, v) { basis.find(y => y.dataset.b === x).nyala = v; } } }));
  const k = vm.createContext({
    Math, Number, Array, isFinite, FCH: { cfM: m, cfB: b, cfPilih: pilih }, getOrBuildFinData: () => ({ ...Q, sec }), getSecCode: s => s,
    AvMini: () => ({ set: (L, s) => { seri = s; label = L; } }), _fmtM: v => String(v), _leg: (w, n, v) => `[${n} ${v}]`, trQ: s => s,
    document: { getElementById: id => el[id], querySelectorAll: s => (s.includes('cfBasis') ? basis : [tombol]) },
  });
  vm.runInContext([potong('function nomorKuartal(Q, k) {', 'function getOrBuildFinData'), potong('/** Kenapa FCF-nya belum ada', '/* ---------- rasio pasar')].join('\n') + '\ndrawCashflow("BEEF");', k);
  return { data: Array.from(seri[0]?.data ?? []), kepala: el.cfHead.innerHTML, catatan: el.cfNote.innerHTML, grafik: wadah.style.display, tombol: tombol.style.display, seri: Array.from(seri, s => Array.from(s.data)), label: Array.from(label), basis: basis.find(x => x.nyala)?.dataset.b, ytd: basis[0].style.display };
}
const L = ['25 Q1', '25 Q2', '25 Q3', '25 Q4'];

test('FCF kuartalan dan setahun dihitung dari capex, termasuk capex nol dan capex yang dikoreksi turun', () => {
  const Q = { labels: L, cfo: [100, 50, 80, 20], cfi: [-30, -10, -5, -40], cff: [0, 0, 0, 0], capex: [30, 0, -5, 40], fcf: [70, 50, 85, -20], fcf_ttm: [null, null, null, 185] };
  const kuartal = gambar(Q);
  assert.deepEqual(kuartal.data, [70, 50, 85, -20]);
  assert.equal(kuartal.grafik, '');
  assert.deepEqual(gambar(Q, { b: 'ttm' }).data, [null, null, null, 185]);
  assert.match(kuartal.catatan, /FCF = CFO dikurangi capex/);
  assert.doesNotMatch(kuartal.catatan, /CFO \+ CFI/);
});

test('kuartal yang capex-nya belum ada tetap kosong, tidak memakai total arus investasi', () => {
  assert.deepEqual(gambar({ labels: L, cfo: [100, 50, 80, 20], cfi: [-30, -10, -5, -40], cff: [], capex: [null, null, 10, 40], fcf: [null, null, 70, -20] }).data, [null, null, 70, -20]);
});

test('kartu menulis alasannya kalau FCF belum bisa dihitung, dan grafiknya kembali di pilihan lain', () => {
  const Q = { labels: L, cfo: [100, 50, 80, 20], cfi: [-30, -10, -5, -40], cff: [], capex: [null, null, null, null], fcf: [null, null, null, null] };
  const r = gambar(Q);
  assert.equal(r.grafik, 'none');
  assert.match(r.kepala, /arus kas BEEF dari xlsx IDX belum masuk/);
  assert.match(gambar({ ...Q, capex: [null, 5, null, 5], fcf: [null, 45, null, 15] }, { b: 'ttm' }).kepala, /belum lengkap empat kuartal/);
  const operasi = gambar(Q, { m: 'cfo' });
  assert.equal(operasi.grafik, '');
  assert.deepEqual(operasi.data, [100, 50, 80, 20]);
});

test('FCF disembunyikan untuk emiten keuangan', () => {
  assert.equal(gambar({ labels: L, cfo: [1, 1, 1, 1], cfi: [], cff: [], capex: [1, 1, 1, 1] }, { sec: 'G' }).tombol, 'none');
});

test('capex tampil sendiri dengan angka pengurang FCF, kuartal maupun TTM', () => {
  const Q = { labels: L, cfo: [100, 50, 80, 20], cfi: [], cff: [], capex: [30, 0, null, 40], fcf: [70, 50, null, -20], fcf_ttm: [null, null, null, 185], capex_ttm: [null, null, null, 65] };
  const kuartal = gambar(Q, { m: 'capex' });
  assert.deepEqual(kuartal.data, [30, 0, null, 40]);
  assert.match(kuartal.kepala, /40.*Capex.*FCF.*-20/);
  assert.deepEqual(gambar(Q, { m: 'capex', b: 'ttm' }).data, [null, null, null, 65]);
  // File lama belum punya capex_ttm: dijumlah hanya kalau empat kuartalnya lengkap
  assert.deepEqual(gambar({ ...Q, capex_ttm: undefined }, { m: 'capex', b: 'ttm' }).data, [null, null, null, null]);
  assert.deepEqual(gambar({ ...Q, capex_ttm: undefined, capex: [30, 0, 5, 40] }, { m: 'capex', b: 'ttm' }).data, [null, null, null, 75]);
  assert.equal(gambar({ ...Q, capex: [null, null, null, null], capex_ttm: undefined }, { m: 'capex' }).grafik, 'none');
});

test('emiten yang cuma punya berkas 3Q26 terbuka di YTD, dan capexnya langsung ada di Semua Arus', () => {
  const n = [null, null, null], Lb = ['25 Q3', '25 Q4', '26 Q3'];
  const Q = { labels: Lb, cfo: [100, 50, 80], cfi: [-30, -10, -5], cff: [1, 2, 3], capex: n, fcf: n, fcf_ttm: n,
    kas_ytd: { cfo: [300, null, 330], cfi: [-90, null, -120], cff: [5, null, 6], capex: [70, null, 90], fcf: [230, null, 240] } };
  const awal = gambar(Q, { m: 'all', pilih: false });
  assert.equal(awal.basis, 'ytd');
  assert.deepEqual(awal.label, ['9M25', '9M26'], 'periode tanpa laporan tidak diberi tempat');
  assert.deepEqual(awal.seri, [[300, 330], [-90, -120], [5, 6], [70, 90]]);
  assert.match(awal.kepala, /\[Capex 90\].*FCF <b>240.*9M26/);
  assert.match(awal.catatan, /langsung dari laporan/);
  // Pilihan pemakai didahulukan, dan kekosongannya diarahkan ke YTD
  const kuartal = gambar(Q, { m: 'all' });
  assert.equal(kuartal.basis, 'q');
  assert.equal(kuartal.seri.length, 3);
  assert.match(kuartal.catatan, /^Capex 26 Q3 per kuartal belum bisa dihitung.*YTD/);
  assert.match(gambar(Q, { m: 'capex', b: 'ttm' }).kepala, /Capex dan FCF BEEF setahun belum bisa dihitung.*pilihan YTD/);
  // Capex kuartal terakhir sudah ada: tetap terbuka per kuartal, dengan capex sebagai batang keempat
  const lengkap = gambar({ ...Q, capex: [null, 10, 20], fcf: [null, 40, 60] }, { m: 'all', pilih: false });
  assert.equal(lengkap.basis, 'q');
  assert.deepEqual(lengkap.seri[3], [null, 10, 20]);
});

test('laporan tanpa akun pembelian aset dijelaskan, data lama dan emiten keuangan tidak punya YTD', () => {
  const n = [null, null], Q = { labels: ['25 Q3', '26 Q3'], cfo: [1, 2], cfi: [], cff: [], capex: n, fcf: n, kas_ytd: { cfo: [3, 4], cfi: n, cff: n, capex: n, fcf: n } };
  assert.match(gambar(Q, { m: 'capex' }).kepala, /tidak memuat akun pembelian aset/);
  const semua = gambar(Q, { m: 'all', pilih: false });
  assert.equal(semua.basis, 'q');
  assert.match(semua.catatan, /tidak memuat akun pembelian aset/);
  assert.equal(gambar({ ...Q, kas_ytd: undefined }, { m: 'all', b: 'ytd' }).ytd, 'none');
  const bank = gambar({ ...Q, kas_ytd: { ...Q.kas_ytd, capex: [1, 2] } }, { m: 'all', b: 'ytd', sec: 'G' });
  assert.deepEqual([bank.basis, bank.ytd, bank.kepala.includes('Capex')], ['q', 'none', false]);
});

test('kartu Fundamental menulis uang dengan K, M, B, T, dan Turnover di Risk tidak ikut berubah', async () => {
  const k = vm.createContext({ Math, Number, isFinite, window: { avenirSatuan: await import('../../resources/js/terminal/satuan.mjs') } });
  vm.runInContext([potong('const satuan = (v, o)', 'function fmtMc'), potong('function profilSatuan(){', 'function renderProfileSummary'), potong('const _fmtUang = ', 'const _nf =')].join('\n') + '\nthis.m = _fmtM; this.t = _fmtTurnover;', k);
  assert.deepEqual([k.m(270.03), k.m(-1854.84), k.m(0.5), k.t(270.03)], ['270,03 B', '-1,85 T', '500 M', '270,03 M']);
});
