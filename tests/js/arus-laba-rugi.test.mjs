// Arus Laba Rugi (Sankey) dari xlsx IDX. Jalankan: node --test tests/js/arus-laba-rugi.test.mjs
// Contoh angkanya baris laba rugi asli delapan emiten, hasil PembacaLaporan (periode=kumulatif).
import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';
import { susunArus, pilihKolom, namaPendek, jenisPendapatan, jenisRingkasan } from '../../resources/js/terminal/arus-laba-rugi.mjs';
import { satuan } from '../../resources/js/terminal/satuan.mjs';

const contoh = JSON.parse(fs.readFileSync(new URL('./arus-laba-rugi.json', import.meta.url), 'utf8'));
const salin = x => JSON.parse(JSON.stringify(x));
const node = (m, l) => m.N.find(n => n.l === l);
const semua = Object.keys(contoh).flatMap(k => ['ttm', 'q', 'ytd'].flatMap(basis => [['detail', { rinci: true }], ['ringkas', { rinci: false }], ['ringkas HP', { rinci: false, padat: true }]].map(([n, o]) => [`${k} ${basis} ${n}`, susunArus(contoh[k], { basis, ...o })])));

test('jumlah tiap tahap sama dengan jumlah yang tertulis di laporan', () => {
  for (const [nama, m] of semua) {
    assert.ok(m.cek.length >= 3, nama);
    for (const c of m.cek) assert.ok(c.pas, `${nama}: ${c.nama} selisih ${c.selisih}`);
    assert.ok(!m.N.some(n => n.selisih), `${nama}: tidak ada selisih yang perlu ditampilkan`);
  }
});

test('aliran seimbang: yang masuk dan keluar node hasil sama dengan nilainya', () => {
  for (const [nama, m] of semua) {
    const ids = new Set(m.N.map(n => n.id));
    assert.equal(ids.size, m.N.length, `${nama}: id node ganda`);
    for (const [a, b] of m.L) assert.ok(ids.has(a) && ids.has(b), `${nama}: aliran tanpa node`);
    let v = null;
    for (const n of m.N.filter(x => x.utama)) {
      if (v !== null) {
        const pos = m.N.filter(x => !x.utama && !/defisit/.test(x.id) && ((x.k === 'c' && m.L.some(([a, b]) => b === x.id && a === v.id)) || m.L.some(([a, b]) => a === x.id && b === n.id)));
        const hasil = v.signed + pos.reduce((t, x) => t + (x.k === 'c' ? -x.v : x.v), 0);
        assert.ok(Math.abs(hasil - n.signed) <= Math.abs(m.ukuran) * 2e-5, `${nama}: ${n.l} ${hasil} vs ${n.signed}`);
      }
      v = n;
    }
  }
});

test('bank: mulai dari pendapatan bunga, tanpa laba bruto atau beban pokok', () => {
  for (const k of ['BBRI', 'BBKP', 'BRIS']) {
    const m = susunArus(contoh[k], { basis: 'ttm' });
    assert.equal(m.jenis, 'bank');
    assert.ok(!m.N.some(n => /bruto|pokok penjualan/i.test(n.l)), k);
    assert.match(m.N[0].l, k === 'BRIS' ? /syariah/ : /^Pendapatan bunga$/);
    assert.ok(m.N.some(n => /CKPN/.test(n.l)) && node(m, 'Umum & administrasi'), k);
  }
  // Angka tahun 2025 BBRI: pendapatan bunga 207,78 T, bukan pendapatan komprehensif lain 2,91 T
  const d = salin(contoh.BBRI), i = d.laporan.income, n = i.periode.findIndex(p => p.kunci === '2025-4');
  i.periode = [i.periode[n]]; for (const b of i.baris) { b.nilai = [b.nilai[n]]; b.sel = [b.sel[n]]; }
  assert.equal(susunArus(d).ukuran, 207783368e6);
});

test('asuransi, pembiayaan, dan emiten umum punya alur sendiri', () => {
  assert.deepEqual(['ASRM', 'BFIN', 'ASII', 'BREN'].map(k => susunArus(contoh[k]).jenis), ['asuransi', 'pembiayaan', 'umum', 'umum']);
  assert.ok(node(susunArus(contoh.ASRM), 'Premi reasuransi') && node(susunArus(contoh.ASRM), 'Beban klaim'));
  assert.ok(node(susunArus(contoh.ASII), 'Beban pokok penjualan') && node(susunArus(contoh.ASII), 'Laba bruto'));
  assert.equal(susunArus(contoh.BREN).uang, 'USD');
});

test('laporan dolar ditampilkan dalam rupiah dengan kurs yang sama seperti menu Finansial', () => {
  const kurs = { '2024-1': 15000, '2024-2': 15000, '2024-3': 15000, '2024-4': 15000, '2025-1': 16000, '2025-2': 16400, '2025-3': 16500, '2025-4': 16700, '2026-1': 17000, '2026-2': 17600 };
  const d = { ...contoh.BREN, kurs }, nilai = k => { const i = contoh.BREN.laporan.income.periode.findIndex(p => p.kunci === k); return susunArus({ ...contoh.BREN, laporan: { income: { periode: [contoh.BREN.laporan.income.periode[i]], baris: contoh.BREN.laporan.income.baris.map(b => ({ ...b, nilai: [b.nilai[i]], sel: [b.sel?.[i]] })) } } }, { basis: 'ytd' }).ukuran; };
  assert.equal(susunArus(d, { basis: 'ytd' }).kurs, 17300);
  assert.equal(susunArus(d, { basis: 'q' }).kurs, 17600);
  const ttm = susunArus(d, { basis: 'ttm' });
  assert.ok(Math.abs(ttm.ukuran * ttm.kurs - (nilai('2025-4') * 16400 + nilai('2026-2') * 17300 - nilai('2025-2') * 16200)) < 1);
  // Angka di N tetap dolar, jadi pencocokan segmen dan jumlah akunnya tidak berubah
  assert.deepEqual(ttm.N, susunArus(contoh.BREN, { basis: 'ttm' }).N);
  assert.equal(susunArus({ ...d, kurs: { ...kurs, '2026-1': undefined } }, { basis: 'ytd' }).kurs, null);
  assert.equal(susunArus({ ...contoh.ASII, kurs }).kurs, null);
});

test('rugi: ada node defisit dan hasilnya negatif', () => {
  const m = susunArus(contoh.BUKA, { basis: 'q' });
  assert.ok(node(m, 'Rugi bersih').signed < 0 && node(m, 'Defisit usaha').signed < 0);
  for (const [, , v, a, b] of m.L) for (const x of [v, a ?? 0, b ?? 0]) assert.ok(x >= 0 && Number.isFinite(x));
});

test('ringkas di HP: paling banyak empat kolom, hasil akhirnya sama dengan versi detail', () => {
  for (const k of Object.keys(contoh)) for (const basis of ['ttm', 'q']) {
    const a = susunArus(contoh[k], { basis }), b = susunArus(contoh[k], { basis, rinci: false, padat: true });
    assert.ok(Math.max(...b.N.map(n => n.c)) <= 3, k);
    const akhir = m => m.N.filter(n => n.utama).at(-1);
    assert.equal(akhir(a).signed, akhir(b).signed, k); assert.match(akhir(b).l, /bersih$/); assert.equal(a.ukuran, b.ukuran);
  }
});

test('periode: TTM butuh tiga laporan, yang tidak lengkap disebut apa adanya', () => {
  const p = (...k) => k.map(kunci => ({ kunci, label: `${Number(kunci.split('-')[1]) * 3}M ${kunci.slice(0, 4)}` }));
  assert.deepEqual(pilihKolom(p('2026-2', '2025-4', '2025-2'), 'ttm').pakai, [[0, 1], [1, 1], [2, -1]]);
  assert.equal(pilihKolom(p('2026-2', '2025-4', '2025-2'), 'ttm').per, 'TTM (3Q25–2Q26)');
  assert.equal(pilihKolom(p('2026-2', '2025-4'), 'ttm').per, 'TTM (1Q25–4Q25)', 'tanpa pembanding setahun lalu, dipakai setahun penuh terakhir');
  assert.match(pilihKolom(p('2026-2'), 'ttm').per, /^6M 2026 · sejak awal tahun$/);
  assert.match(pilihKolom(p('2026-3', '2026-1'), 'q').per, /sejak awal tahun/, 'kuartal yang bolong tidak ditebak');
  assert.equal(pilihKolom([], 'ttm'), null);
  const kurs = p('2026-2', '2025-4', '2025-2'); kurs[1].kurs = 16000;
  assert.notEqual(pilihKolom(kurs, 'ttm').pakai.length, 3, 'laporan beda mata uang tidak dijumlahkan');
});

test('rincian yang tidak pas jadi node selisih, bukan ditebak atau disembunyikan', () => {
  const d = salin(contoh.BBRI), b = d.laporan.income.baris.find(x => x.nama === 'Beban umum dan administrasi');
  b.nilai = b.nilai.map(v => (v == null ? v : v / 2));
  const m = susunArus(d);
  assert.ok(m.cek.some(c => !c.pas) && m.N.some(n => n.l === 'Selisih di laporan'));
  const e = salin(contoh.BBRI); e.laporan.income.baris = e.laporan.income.baris.filter(x => x.k !== 'jumlah_laba_rugi');
  assert.equal(susunArus(e), null, 'tanpa laba bersih di laporan, diagram tidak dibuat');
  assert.equal(susunArus({ ada_xlsx: false }), null);
});

test('nama akun: arah dan tanda ikut nilainya', () => {
  assert.equal(namaPendek('Keuntungan (kerugian) selisih kurs mata uang asing', -1), 'Rugi selisih kurs');
  assert.equal(namaPendek('Pendapatan (beban) pajak', 5), 'Manfaat pajak'); assert.equal(namaPendek('Pendapatan (beban) pajak', -5), 'Pajak penghasilan');
  assert.equal(namaPendek('Beban lainnya', 5), 'Pendapatan lainnya (neto)');
});

test('nama akun: saldo neto yang berbalik tidak pernah memakai nama arah sebaliknya', () => {
  for (const [nama, minus, plus] of [
    ['Pendapatan lainnya', 'Beban lainnya (neto)', 'Pendapatan lainnya'], ['Pendapatan keuangan', 'Beban keuangan (neto)', 'Pendapatan keuangan'], ['Pendapatan operasional lainnya', 'Beban operasional lainnya (neto)', 'Operasional lainnya'],
    ['Pendapatan bersih investasi', 'Rugi investasi (neto)', 'Hasil investasi'], ['Pendapatan dari anjak piutang', 'Pengurang anjak piutang (neto)', 'Anjak piutang'], ['Penerimaan ujrah', 'Pengurang ujrah (neto)', 'Penerimaan ujrah'],
    ['Pendapatan bukan operasional', 'Beban nonoperasional', 'Pendapatan nonoperasional'], ['Laba (rugi) dari operasi yang dihentikan', 'Rugi operasi dihentikan', 'Laba operasi dihentikan'],
    ['Beban operasional lainnya', 'Beban operasional lainnya', 'Pendapatan operasional lainnya (neto)'], ['Beban klaim', 'Beban klaim', 'Pengurang beban klaim (neto)'], ['Beban sewa, pemeliharaan, dan perbaikan', 'Sewa & pemeliharaan', 'Pengurang beban sewa & pemeliharaan (neto)'],
    ['Pembentukan penyisihan kerugian penurunan nilai aset produktif', 'CKPN aset produktif', 'Pemulihan CKPN aset produktif'], ['Pemulihan penyisihan kerugian penurunan nilai aset keuangan', 'CKPN aset keuangan', 'Pemulihan CKPN aset keuangan'],
  ]) { assert.equal(namaPendek(nama, -5), minus); assert.equal(namaPendek(nama, 5), plus); }
});

test('semua jenis laporan: node merah tidak bernama pendapatan, node hijau tidak bernama beban, dan akun dua arah diberi minus', () => {
  for (const [nama, m] of semua) for (const n of m.N.filter(x => !x.utama && !x.hasil)) {
    if (n.k === 'c') assert.ok(!/^(pendapatan|penerimaan|untung|laba|pemulihan)/i.test(n.l), `${nama}: ${n.l} mengurangi laba`);
    else assert.ok(!/^(beban|rugi|CKPN)/i.test(n.l), `${nama}: ${n.l} menambah laba`);
    if (n.k === 'c' && /^(perubahan premi|estimasi klaim|klaim reasuransi|pos berganti|selisih)/i.test(n.l)) assert.ok(n.signed < 0, `${nama}: ${n.l} tanpa minus`);
  }
});

// ---- pemakaian di mesin Terminal ----
const mesin = fs.readFileSync(new URL('../../resources/js/terminal/avenir-terminal-engine.js', import.meta.url), 'utf8');
const potong = (a, b) => { const i = mesin.indexOf(a), j = mesin.indexOf(b, i); assert.ok(i >= 0 && j > i, `penanda tidak ada: ${a}`); return mesin.slice(i, j); };
const kuartal = (n, x) => Object.fromEntries(Object.entries(x).map(([k, v]) => [k, Array(n).fill(v)]));
function kotak({ emiten = {}, ringkasan = {} } = {}) {
  const c = vm.createContext({ window: { avenirArus: { susunArus, jenisRingkasan }, avenirSatuan: { satuan } }, QREAL: {}, FCH: { snkB: 'ttm' }, active: 'X', drawSankey() {}, document: { getElementById: () => null }, byCode: new Map(Object.entries(emiten)), getOrBuildFinData: k => ringkasan[k] ?? { empty: true }, ebitdaTaksiran: () => false });
  vm.runInContext(potong('const trQ =', '/* opsi angka') + potong('function nomorKuartal(', 'function ttmPada(') + potong('const SANKEY_DET = {', '/* Tinggi layar HP yang benar') + potong('const _SK_SUSUNAN =', '// Susunan yang digeser pengguna') + ';this._skSusun=_skSusun;this._skLaporan=_skLaporan;this._skBuildModel=_skBuildModel;this._skBasisAwal=_skBasisAwal;this._skComputeLayout=_skComputeLayout;this._skBuildSvgMarkup=_skBuildSvgMarkup;', c);
  return c;
}
const Bank = { s: 'Financials', si: 'Banks' }, label = ['25 Q1', '25 Q2', '25 Q3', '25 Q4'];
const ringkasanBank = { labels: label, ...kuartal(4, { rev_q: 727, gp_q: 700, finance_income: 51946, interest_expense: 14321, op_q: 18311, ebt_q: 18198, ni_q: 14283, po_q: 14163 }) };

test('mesin: laporan dolar selalu tampil rupiah dengan kurs CMS, juga segmennya, dan tidak pernah dolar', () => {
  const kurs = Object.fromEntries([2024, 2025, 2026].flatMap(y => [1, 2, 3, 4].map(q => [`${y}-${q}`, 16000]))), c = kotak({ emiten: { BREN: { s: 'Utilities', si: 'x' } } }); c.FCH.snkB = 'ytd';
  const kunci = contoh.BREN.laporan.income.periode[0].kunci, rev = susunArus(contoh.BREN, { basis: 'ytd' }).ukuran;
  c._skLaporan.set('BREN', { data: { ...contoh.BREN, kurs, jenis_pendapatan: [{ periode: kunci, mata_uang: 'USD', jenis: [{ nama: 'Listrik', nilai: rev * .8 }, { nama: 'Uap', nilai: rev * .2 }] }] } });
  const m = c._skBuildModel('BREN', 'detailed'), kiri = m.N.filter(n => /^segmen/.test(n.id));
  assert.equal(m.kurs, 16000); assert.equal(kiri.length, 2); assert.equal(m.fmt(kiri.reduce((a, n) => a + n.v, 0)), m.fmt(m.N.find(n => n.id === 'pokok').v)); assert.equal(m.fmt(1e6), 'Rp16,00 B');
  c._skLaporan.set('BREN', { data: contoh.BREN }); assert.ok(!c._skBuildModel('BREN', 'detailed')?.N, 'kurs belum ada: bukan dolar'); c._skLaporan.set('BREN', { data: { ...contoh.BREN, kurs: Object.fromEntries(Object.keys(kurs).map(k => [k, 1])) } });
  const satu = c._skBuildModel('BREN', 'detailed');
  assert.match(satu.per, /Rp$/); assert.deepEqual([1.5e6, 2.5e9, 999.996e6, 3e12, 1200, 5].map(v => satu.fmt(v)), ['Rp1,50 M', 'Rp2,50 B', 'Rp1,00 B', 'Rp3,00 T', 'Rp1,20 K', 'Rp5']); assert.equal(satu.fmt(1e9, -1e9), '-Rp1,00 B'); assert.match(m.sumber, /^Sumber: xlsx IDX, lembar 1/);
});

test('mesin: tanpa xlsx, bank memakai pendapatan bunga dan tidak pernah beban pokok', () => {
  const m = kotak({ emiten: { BBRI: Bank }, ringkasan: { BBRI: ringkasanBank } })._skBuildModel('BBRI', 'detailed');
  assert.equal(m.N[0].l, 'Pendapatan bunga'); assert.equal(Math.round(m.N[0].v), 207784000); assert.ok(m.ringkasan);
  assert.ok(!m.N.some(n => /pokok|bruto/i.test(n.l)));
  assert.deepEqual({ ...kotak({ emiten: { BFIN: { s: 'Financials', si: 'Consumer Finance' } }, ringkasan: { BFIN: ringkasanBank } })._skBuildModel('BFIN') }, { tunggu: true });
});

test('mesin: tanpa xlsx, bank tetap digambar dari pos yang ada dan tidak pernah kosong tanpa sebab', () => {
  const kosong = Array(4).fill(null), nama = (x, info = Bank) => { const m = kotak({ emiten: { BBRI: info }, ringkasan: { BBRI: { ...ringkasanBank, ...x } } })._skBuildModel('BBRI', 'detailed'); return m.N ? { l: m.N.filter(n => n.o === 9 || n.id === 'rev').map(n => n.l), m } : { ...m }; };
  const { l, m } = nama({ interest_expense: kosong }); assert.deepEqual([...l], ['Pendapatan bunga', 'Laba sebelum pajak', 'Laba bersih']); assert.equal(m.kurang, 'beban bunga');
  assert.deepEqual([...nama({ op_q: kosong }).l], ['Pendapatan bunga', 'Pendapatan bunga bersih', 'Laba sebelum pajak', 'Laba bersih']);
  // bank syariah dan kuartal dari API tidak punya pendapatan bunga: "pendapatan" yang salah baris tidak dipakai, arusnya mulai dari laba sebelum pajak
  const syariah = nama({ finance_income: kosong, interest_expense: kosong, rev_q: Array(4).fill(1.3) });
  assert.deepEqual([...syariah.l], ['Laba sebelum pajak', 'Laba bersih']); assert.equal(syariah.m.N[0].v, 18198 * 4000); assert.equal(syariah.m.kurang, 'pendapatan bunga');
  // "pendapatan" dipakai kalau terbukti pendapatan bunga: dikurangi beban bunga sama dengan pendapatan bunga bersih di laporan
  const terbukti = nama({ finance_income: kosong, rev_q: Array(4).fill(7066), interest_expense: Array(4).fill(2284), gp_q: Array(4).fill(4782), op_q: Array(4).fill(2439), general_admin_expenses: Array(4).fill(2027) });
  assert.deepEqual([...terbukti.l], ['Pendapatan bunga', 'Pendapatan bunga bersih', 'Laba operasional', 'Laba sebelum pajak', 'Laba bersih'].filter(x => x)); assert.equal(terbukti.m.N[0].v, 7066 * 4000);
  assert.equal(node(terbukti.m, 'Beban umum & administrasi').v, 2027 * 4000); assert.equal(node(terbukti.m, 'CKPN & beban lain (neto)').v, (4782 - 2027 - 2439) * 4000);
  const bris = nama({ finance_income: kosong, rev_q: Array(4).fill(7066), interest_expense: Array(4).fill(2284), gp_q: Array(4).fill(4782) }, { ...Bank, n: 'Bank Syariah Indonesia Tbk' });
  assert.deepEqual([...bris.l].slice(0, 2), ['Pendapatan syariah', 'Pendapatan syariah bersih']); assert.ok(node(bris.m, 'Bagi hasil') && !bris.m.N.some(n => /bunga/i.test(n.l)));
  assert.equal(nama({ finance_income: kosong, interest_expense: kosong }, { ...Bank, n: 'Bank BTPN Syariah Tbk' }).m.kurang, 'pendapatan syariah');
  // rincian lama tidak menutupi kuartal yang jauh lebih baru
  const n = 8, d = i => Array.from({ length: n }, (_, j) => (j < 4 ? i : null)), panjang = { labels: ['24 Q1', '24 Q2', '24 Q3', '24 Q4', ...label], ...kuartal(n, { ebt_q: 18198, ni_q: 14283, po_q: 14163, op_q: 18311, rev_q: 727 }), finance_income: d(51946), interest_expense: d(14321) };
  assert.match(nama(panjang).m.per, /1Q25–4Q25/);
  assert.deepEqual(nama({ ebt_q: kosong }), { tunggu: true }); assert.deepEqual(nama({ ebt_q: Array(4).fill(-50), finance_income: kosong }), { tunggu: true });
  assert.deepEqual([...nama({}, { s: 'General', si: 'General', n: 'Bank Rakyat Indonesia (Persero) Tbk' }).l].slice(0, 2), ['Pendapatan bunga', 'Pendapatan bunga bersih'], 'sektor belum terisi, dikenali dari nama');
});

test('mesin: segmen hanya ikut kalau kuartal dan jumlahnya cocok dengan laporan', () => {
  const d = salin(contoh.ASII), i = d.laporan.income, n = i.periode.findIndex(p => p.kunci === '2025-4');
  i.periode = [i.periode[n]]; for (const b of i.baris) { b.nilai = [b.nilai[n]]; b.sel = [b.sel?.[n]]; }
  const rev = i.baris.find(b => /^penjualan dan pendapatan usaha/i.test(b.nama)).nilai[0] / 1e9 / 4;
  const f = seg => ({ labels: label, ...kuartal(4, { rev_q: rev }), rev_segments: Array(4).fill(seg) });
  const coba = seg => { const c = kotak({ emiten: { ASII: { s: 'Industrials', si: 'x' } }, ringkasan: { ASII: f(seg) } }); c._skLaporan.set('ASII', { data: d }); return c._skBuildModel('ASII', 'detailed').N.filter(x => /^segmen/.test(x.id)); };
  const pas = coba([{ name: 'Barang', value: rev * 2800 }, { name: 'Jasa', value: rev * 1200 }]);
  assert.deepEqual(pas.map(x => x.l), ['Barang', 'Jasa']); assert.ok(Math.abs(pas[0].v + pas[1].v - rev * 4e9) < 1e3);
  assert.equal(coba([{ name: 'Barang', value: rev * 2800 }, { name: 'Jasa', value: rev * 1100 }]).length, 0);
});

test('mesin: laporan di antaranya belum masuk, Per kuartal dan TTM memakai ringkasan kuartalan dengan label yang benar', () => {
  const tanpa = (...buang) => { const d = salin(contoh.ASII), i = d.laporan.income, n = i.periode.map((_, j) => j).filter(j => !buang.includes(i.periode[j].kunci)); i.periode = n.map(j => i.periode[j]); for (const b of i.baris) { b.nilai = n.map(j => b.nilai[j]); b.sel = n.map(j => b.sel?.[j]); } return d; };
  const label = ['25 Q3', '25 Q4', '26 Q1', '26 Q2'], f = { labels: label, ...kuartal(4, { gp_q: 18000, op_q: 9000, ebt_q: 10000, ni_q: 8000, po_q: 7000 }), rev_q: [80000, 81000, 82000, 83000] };
  const coba = (d, basis, ringkasan = { ASII: f }) => { const c = kotak({ emiten: { ASII: { s: 'Industrials', si: 'x' } }, ringkasan }); c.FCH.snkB = basis; c._skLaporan.set('ASII', { data: d }); return c._skBuildModel('ASII', 'detailed'); };
  const rev = m => m.N.find(x => x.id === 'rev').v;

  const q = coba(tanpa('2026-1'), 'q');
  assert.match(q.per, /^2Q26 · kuartalan/); assert.equal(q.ringkasan, true); assert.deepEqual([...q.bolong.laporan], ['3M26']);
  assert.ok(Math.abs(rev(coba(tanpa('2026-1'), 'q')) / rev(coba(tanpa('2025-4'), 'ttm')) - 83 / 326) < 1e-9);
  // Tanpa angka kuartalan sama sekali: pesan yang jelas, bukan angka sejak awal tahun
  const kosong = coba(tanpa('2026-1'), 'q', {}); assert.ok(!kosong.N); assert.match(kosong.kosong, /^Angka 2Q26 saja belum bisa dihitung karena rincian laporan 3M26 tidak ada/);
  // Ringkasan yang lebih lama dari laporan terbaru tidak dipakai
  assert.ok(!coba(tanpa('2026-1'), 'q', { ASII: { ...f, labels: ['25 Q2', '25 Q3', '25 Q4', '26 Q1'] } }).N);

  const ttm = coba(tanpa('2025-4'), 'ttm');
  assert.match(ttm.per, /^TTM \(3Q25–2Q26\)/); assert.equal(ttm.ringkasan, true); assert.deepEqual([...ttm.bolong.laporan], ['FY25']);
  // Laporannya lengkap: tetap rincian xlsx. YTD tidak pernah berpindah
  for (const b of ['q', 'ttm', 'ytd']) assert.ok(!coba(contoh.ASII, b).ringkasan, b);
  assert.ok(!coba(tanpa('2026-1', '2025-4'), 'ytd').ringkasan);
});

test('mesin: tidak ada node sekolom yang bertumpuk, semua di dalam bidang gambar', () => {
  const c = kotak();
  for (const [nama, m] of semua) for (const k of [400, 640]) {
    m.fmt = v => 'Rp' + satuan(Math.abs(v), { tetap: true });
const hp = nama.endsWith('HP'), t = c._skSusun(m, hp ? 'ringkas' : 'desktop', k, hp ? 0 : 1300).l;
    for (let kol = 0; kol < t.nc; kol++) {
      const isi = t.N.filter(x => x.c === kol).sort((a, b) => a.y - b.y);
      isi.forEach((x, n) => {
        assert.ok(x.y >= 0 && x.y + x.h <= t.H, `${nama}: ${x.l} keluar bidang`);
        if (n) assert.ok(x.y + x.h / 2 - (isi[n - 1].y + isi[n - 1].h / 2) >= (hp ? 20 : 27), `${nama}: ${isi[n - 1].l} dan ${x.l} bertumpuk`);
      });
    }
    assert.ok(!/NaN|undefined/.test(Object.values(c._skBuildSvgMarkup(t, true)).join('')), nama);
  }
});

test('mesin: diagram mengalir ke samping dengan semua akun, garisnya melengkung penuh, dan tidak ada yang menimpa tulisan', () => {
  const c = kotak();
  for (const [nama, m] of semua) for (const [jenis, tinggi, lebar] of [[nama.endsWith('HP') ? 'ringkas' : 'hp', 300], ['hp', 420], ['hp', 560], ['desktop', 640, 1300], ['desktop', 640, 960]]) {
    m.fmt = v => 'Rp' + satuan(Math.abs(v), { tetap: true });
    const { l: t, o } = c._skSusun(m, jenis, tinggi, lebar), svg = c._skBuildSvgMarkup(t, true), judul = `${nama} ${jenis} ${tinggi}`;
    assert.equal(t.N.length, m.N.length, judul); assert.ok(12.5 * o.fs <= (jenis === 'desktop' ? 12.5 : 9.5), judul); if (lebar) assert.ok(t.W >= lebar - 2, `${judul}: tidak mengisi kartu`); assert.ok(!/NaN|undefined/.test(svg.paths + svg.nodes), judul);
    for (const [a, b] of m.L) assert.ok(t.by[a].x < t.by[b].x, `${judul}: ${t.by[a].l} ke ${t.by[b].l} tidak ke kanan`);
    const kena = (a, b) => Math.min(a.x1, b.x1) - Math.max(a.x0, b.x0) > 0 && Math.min(a.y1, b.y1) - Math.max(a.y0, b.y0) > 0;
    const label = t.N.map(x => ({ x, ...c._skLabel(t, x) })), garis = c._skGaris(t);
    label.forEach((a, n) => {
      assert.ok(a.x0 >= 0 && a.x1 <= t.W + 1 && a.y0 >= -1 && a.y1 <= t.H + 1, `${judul}: ${a.x.l} terpotong`);
      for (const b of label.slice(n + 1)) assert.ok(!kena(a, b), `${judul}: ${a.x.l} dan ${b.x.l} bertumpuk`);
      for (const x of t.N) assert.ok(!kena(a, { x0: x.x, x1: x.x + t.nw, y0: x.y, y1: x.y + x.h }), `${judul}: ${a.x.l} menimpa batang ${x.l}`);
    });
    for (const g of garis) {
      // Lengkungnya dihitung ulang dari bentuk yang digambar, lepas dari hitungan mesinnya
      const [x0, y0, c0, , c1, , x1, y1] = g.d.match(/-?[\d.]+(?:e-?\d+)?/g).map(Number);
      assert.ok(c0 - x0 >= (x1 - x0) * .49 && x1 - c1 >= (x1 - x0) * .15, `${judul}: garis ${g.a.l} ke ${g.b.l} kaku`);
      for (let q = 0; q <= 1; q += .005) {
        const u = 1 - q, X = u ** 3 * x0 + 3 * u * u * q * c0 + 3 * u * q * q * c1 + q ** 3 * x1, s = q * q * (3 - 2 * q), Y = y0 + (y1 - y0) * s;
        for (const a of label) assert.ok(!(X > a.x0 && X < a.x1 && Y < a.y1 && Y + g.w + (g.w1 - g.w) * s > a.y0), `${judul}: garis ${g.a.l} ke ${g.b.l} melewati ${a.x.l}`);
      }
    }
  }
});

test('mesin: semua yang merah di atas jalur laba, pendapatan lain di bawahnya', () => {
  const c = kotak();
  for (const [nama, m] of semua) {
    m.fmt = v => 'Rp' + satuan(Math.abs(v), { tetap: true });
    const { l: t } = c._skSusun(m, nama.endsWith('HP') ? 'ringkas' : 'hp', 420), utama = Object.keys(t.isM).map(id => t.by[id]), melepas = x => (t.outs[x.id] || []).some(l => !t.isM[l[1]] && t.by[l[1]].k === 'c');
    for (const x of t.N) {
      const M = utama.find(u => u.c === x.c); if (t.isM[x.id] || !M || x.c < Math.min(...utama.map(u => u.c))) continue;
      // Defisit masuk dari bawah: di atasnya lewat garis beban dari batang sekolomnya
      const atas = x.k === 'c' && !(t.outs[x.id] && melepas(M));
      assert.equal(x.y < M.y, atas, `${nama}: ${x.l} ${atas ? 'harus di atas' : 'harus di bawah'} ${M.l}`);
    }
  }
});

test('mesin: gambar unduhan berkepala emiten dan periode, berkaki sumber dan AvenirLabs, dan nama filenya jelas', () => {
  const c = kotak(), m = { per: 'TTM (4Q25\u20133Q26) \u00b7 Rp', akhir: '3Q26', N: [{ l: 'Untung kurs *' }] }, isi = '<g id="isi"/>';
  const u = c._skLembarUnduh({ isi, W: 900, H: 400, m, code: 'BUMI', nama: 'Bumi & Resources Tbk.', isDark: false, logo: '' });
  for (const t of ['BUMI \u00b7 Bumi &amp; Resources Tbk.', 'Arus Laba Rugi \u00b7 TTM (4Q25\u20133Q26) \u00b7 dalam rupiah', 'Sumber: laporan keuangan emiten (IDX)', 'AvenirLabs', '* Akun ini kosong', isi]) assert.ok(u.svg.includes(t), t);
  assert.ok(u.tinggi > 400 + 84 && u.lebar === 948); assert.ok(!u.svg.includes('ringkasan')); assert.ok(c._skLembarUnduh({ isi, W: 300, H: 200, m: { ...m, ringkasan: true }, code: 'BUMI', nama: '', isDark: true, logo: 'data:x' }).svg.includes('Dari ringkasan kuartalan'));
  assert.ok(c._skLembarUnduh({ isi, W: 900, H: 400, m: { ...m, kabar: 'Sebagian akun 4Q25 digabung.' }, code: 'DKFT', nama: '', isDark: true, logo: '' }).svg.includes('Sebagian akun 4Q25 digabung.'));
  assert.equal(c._skNamaUnduh(m, 'BUMI', 'png'), 'BUMI-arus-laba-rugi-TTM-3Q26.png');
  assert.equal(c._skNamaUnduh({ per: '9M26 \u00b7 sejak awal tahun \u00b7 Rp', akhir: '3Q26' }, 'BBCA', 'svg'), 'BBCA-arus-laba-rugi-9M26.svg');
  assert.equal(c._skNamaUnduh({ per: '3Q26 \u00b7 kuartalan \u00b7 Rp', akhir: '3Q26' }, 'BBCA', 'png'), 'BBCA-arus-laba-rugi-3Q26.png');
});

// ---- jenis pendapatan dari catatan xlsx (rev_segments), kumulatif sejak awal tahun ----
const jenis = (...x) => x.map(([name, value]) => ({ name, value })), bulat = x => x?.map(({ nama, porsi }) => [nama, Math.round(porsi * 1000) / 10]);

test('jenis pendapatan: porsi dari satu laporan, satuannya boleh beda kelipatan seribu, jumlahnya harus cocok 1%', () => {
  const a = jenis(['Sawit', 880], ['Inti sawit', 119], ['Lain-lain', 1]);
  assert.deepEqual(bulat(jenisPendapatan([{ segmen: a, pendapatan: 1e6, t: 1 }])), [['Sawit', 88], ['Inti sawit', 11.9], ['Lainnya', 0.1]]);
  assert.equal(jenisPendapatan([{ segmen: a, pendapatan: 1.02e6, t: 1 }]), null); assert.equal(jenisPendapatan([{ segmen: a, pendapatan: 5e6, t: 1 }]), null);
  assert.equal(jenisPendapatan([{ segmen: [], pendapatan: 1e6, t: 1 }]), null); assert.equal(jenisPendapatan([{ segmen: jenis(['Sawit', 1000]), pendapatan: 1000, t: 1 }]), null, 'satu jenis saja bukan rincian');
  assert.deepEqual(bulat(jenisPendapatan([{ segmen: jenis(['Alumina', 100], ['Emas', 800], ['ALUMINA', 100], ['Jumlah pendapatan', 1000]), pendapatan: 1000, t: 1 }])), [['Emas', 80], ['Alumina', 20]]);
  // Dua belas jenis tampil semua, tidak digabung
  assert.equal(jenisPendapatan([{ segmen: jenis(...[...'ABCDEFGHIJKL'].map(x => ['Produk ' + x, 100])), pendapatan: 1200, t: 1 }]).length, 12);
  // "Pendapatan jasa" bisa jenis tersendiri atau jumlah dari baris lain, dibedakan dari cocok tidaknya jumlahnya
  assert.deepEqual(bulat(jenisPendapatan([{ segmen: jenis(['Barang', 700], ['Pendapatan jasa', 300]), pendapatan: 1000, t: 1 }])), [['Barang', 70], ['Pendapatan jasa', 30]]);
  assert.deepEqual(bulat(jenisPendapatan([{ segmen: jenis(['Sewa', 700], ['Iklan', 300], ['Pendapatan jasa', 1000]), pendapatan: 1000, t: 1 }])), [['Sewa', 70], ['Iklan', 30]]);
});

test('jenis pendapatan: TTM dan satu kuartal dari pengurangan laporan, dan hanya kalau susunannya sama', () => {
  const r = { nomor: [100, 101, 102, 103, 104, 105, 106, 107], pendapatan: [9, 100, 100, 100, 100, 200, 200, 200], segmen: [[], jenis(['A', 60], ['B', 40]), jenis(['A', 120], ['B', 80]), jenis(['A', 180], ['B', 120]), jenis(['A', 200], ['B', 200]), jenis(['A', 100], ['B', 100]), jenis(['a', 100e3], ['B', 300e3]), jenis(['A', 150], ['B', 450])] };
  assert.deepEqual(bulat(jenisRingkasan(r, 107, 3)), [['B', 75], ['A', 25]]);
  assert.deepEqual(bulat(jenisRingkasan(r, 107, 1)), [['B', 75], ['A', 25]]);
  assert.deepEqual(bulat(jenisRingkasan(r, 107, 4)), [['B', 75.7], ['A', 24.3]]); // 150 + 200 - 180 dari 700
  assert.deepEqual(bulat(jenisRingkasan(r, 104, 4)), [['A', 50], ['B', 50]]); assert.equal(jenisRingkasan(r, 104, 1).length, 2);
  assert.equal(jenisRingkasan(r, 103, 4), null, 'tahun sebelumnya tidak lengkap'); assert.equal(jenisRingkasan(r, 105, 2), null);
  const ganti = (i, x) => ({ ...r, segmen: r.segmen.map((s, n) => (n === i ? x : s)) });
  assert.equal(jenisRingkasan(ganti(6, jenis(['A', 200], ['Baru', 200])), 107, 1), null, 'nama jenisnya berubah');
  assert.deepEqual(bulat(jenisRingkasan(ganti(6, jenis(['A', 100], ['B', 299], ['Kecil', 1])), 107, 1)).map(x => x[0]), ['B', 'A'], 'jenis kecil yang hilang tidak menahan');
  assert.equal(jenisRingkasan(ganti(6, jenis(['A', 200], ['B', 200])), 107, 1), null, 'A menyusut dari 200 ke 150: kuartalnya minus');
  assert.equal(jenisRingkasan(ganti(6, []), 107, 1), null); assert.ok(jenisRingkasan(ganti(6, []), 107, 3));
  // tanda baca, huruf besar, dan salah ketik satu huruf disamakan; istilah lain tidak
  const dua = (a, b) => jenisRingkasan({ nomor: [105, 106], pendapatan: [100, 100], segmen: [jenis([a, 60], ['Lain', 40]), jenis([b, 120], ['Lain', 80])] }, 106, 1);
  for (const [a, b] of [['Jasa kontruksi', 'Jasa Konstruksi'], ['Takri', 'Taksi'], ['Beton siap-pakai', 'Beton siap pakai'], ['Kelapa / Sawit', 'Kelapa/Sawit']]) assert.deepEqual(bulat(dua(a, b)).map(x => x[1]), [60, 40], a);
  for (const [a, b] of [['Alat berat', 'Mesin konstruksi'], ['Unit 1', 'Unit 2'], ['Produk susu', 'Dairy products'], ['Jasa keuangan', 'Jasa keuangan dan asuransi']]) assert.equal(dua(a, b), null, a);
  // laporan dolar: dicocokkan dengan pendapatan aslinya, bukan yang sudah dirupiahkan
  const usd = { nomor: [105], pendapatan: [16200], segmen: [jenis(['Batu bara', 0.9e6], ['Emas', 0.1e6])], lapor: [1e6] };
  assert.deepEqual(bulat(jenisRingkasan(usd, 105, 1)), [['Batu bara', 90], ['Emas', 10]]); assert.equal(jenisRingkasan({ ...usd, lapor: [1.1e6] }, 105, 1), null); assert.equal(jenisRingkasan({ ...usd, lapor: null }, 105, 1), null);
  assert.equal(jenisRingkasan(usd, 105, 1, new Map([[105, 1e6]])).length, 2, 'pendapatan dari xlsx yang dipakai'); assert.equal(jenisRingkasan(usd, 105, 1, new Map([[104, 1e6]])), null);
});

test('mesin: jenis pendapatan di ringkasan, tiga tombol, dan pembukaan pertama di YTD', () => {
  const labels = ['25 Q1', '25 Q2', '25 Q3', '25 Q4', '26 Q1', '26 Q2'], seg = n => jenis(['A', 700 * n], ['B', 300 * n]);
  const f = { labels, ...kuartal(6, { rev_q: 1, gp_q: 0.4, op_q: 0.2, ebt_q: 0.2, ni_q: 0.1, po_q: 0.1 }), rev_segments: [[], seg(2), [], [], seg(1), seg(2)] };
  const c = kotak({ emiten: { XX: { s: 'Energy', si: 'x' } }, ringkasan: { XX: f } }), lihat = (b, x) => { c.FCH.snkB = b; return c._skBuildModel('XX', x || 'detailed'); }, kiri = m => salin([...m.N].filter(n => /^r\d/.test(n.id)).map(n => [n.l, Math.round(n.v)]));
  assert.deepEqual(kiri(lihat('ytd')), [['A', 1400], ['B', 600]]); assert.match(lihat('ytd').per, /^6M26 · sejak awal tahun/); assert.match(lihat('ytd').sumberSegmen, /dari lembar rincian di xlsx/);
  assert.deepEqual(kiri(lihat('q')), [['A', 700], ['B', 300]]); assert.match(lihat('q').per, /^2Q26 · kuartalan/);
  assert.deepEqual(kiri(lihat('ttm')), []); assert.ok(lihat('ttm').bukaYtd && !lihat('q').bukaYtd); assert.match(lihat('ttm').sumberSegmen, /buka YTD/);
  c.FCH.snkB = 'ttm'; c._skBasisAwal('XX'); assert.equal(c.FCH.snkB, 'ytd');
  // 1Q26 kosong: angka sejak awal tahun ini tidak bisa dijumlahkan, jadi setahun penuh terakhir. Tanpa itu, kuartal terakhirnya
  const buka = (labels, buang) => { const x = { ...salin(f), labels, rev_q: f.rev_q.map((v, n) => (n === buang ? null : v)) }, d = kotak({ emiten: { XX: { s: 'Energy', si: 'x' } }, ringkasan: { XX: x } }); d._skBasisAwal('XX'); return `${d.FCH.snkB} ${d._skBuildModel('XX', 'detailed').per}`; };
  assert.match(buka(labels, 4), /^ytd FY25 · setahun penuh/); assert.match(buka(['26 Q1', '26 Q2'], 0), /^q 2Q26/);
  f.rev_segments[3] = seg(4); assert.deepEqual(kiri(lihat('ttm')), [['A', 2800], ['B', 1200]]); assert.match(lihat('ttm').per, /^TTM/);
  assert.deepEqual(kiri(lihat('ytd', 'simple')).length > 0, true);
  f.usd = true; assert.deepEqual(kiri(lihat('ytd')), [], 'laporan dolar tanpa pendapatan aslinya'); f.rev_lapor = [null, null, null, null, 1000, 2000]; assert.equal(kiri(lihat('ytd')).length, 2);
});

test('jenis pendapatan dari lembar xlsx: dipakai kalau semua laporannya ada dan jumlahnya cocok dengan pendapatan', () => {
  const coba = (jenis, basis, kode) => susunArus({ ...contoh[kode], jenis_pendapatan: jenis }, { basis });
  const dasar = kode => { const m = coba(undefined, 'ytd', kode); return m.N.find(x => x.utama || x.id === 'pokok').v; };
  for (const kode of ['BBRI', 'ASII', 'BREN']) {
    const p = contoh[kode].laporan.income.periode[0].kunci, v = dasar(kode), uang = contoh[kode].mata_uang;
    const m = coba([{ periode: p, mata_uang: uang, jenis: [{ nama: 'Kredit', nilai: v * .7 }, { nama: 'Efek', nilai: v * .3 }] }], 'ytd', kode);
    assert.equal(m.rincian, 'jenis', kode); assert.deepEqual(m.N.filter(x => /^segmen/.test(x.id)).map(x => [x.l, Math.round(x.v / v * 100)]), [['Kredit', 70], ['Efek', 30]]);
    assert.notEqual(coba([{ periode: p, mata_uang: uang, jenis: [{ nama: 'Kredit', nilai: v * .7 }, { nama: 'Efek', nilai: v * .2 }] }], 'ytd', kode).rincian, 'jenis', 'jumlahnya beda');
    assert.notEqual(coba([{ periode: '2019-1', mata_uang: uang, jenis: [{ nama: 'Kredit', nilai: v }] }], 'ytd', kode).rincian, 'jenis', 'laporannya tidak ada');
  }
});

test('bank: rincian lembar bunga mengalir ke pendapatan bunga, tidak pernah lewat beban pokok dan laba bruto', () => {
  const lap = JSON.parse(fs.readFileSync(new URL('./bbca-2q26.json', import.meta.url), 'utf8'));
  for (const basis of ['ytd', 'q', 'ttm']) {
    const m = susunArus(lap, { basis }), ke = (a, b) => m.L.some(l => l[0] === a && l[1] === b), id = l => m.N.find(x => x.l === l)?.id, bagian = m.N.filter(x => /^segmen/.test(x.id));
    if (basis === 'ytd') { assert.deepEqual(bagian.slice(0, 3).map(x => [x.l, +(x.v / 1e12).toFixed(2)]), [['Kredit yang diberikan', 33.65], ['Efek-efek', 13.25], ['Pembiayaan konsumen', 1.68]]); assert.equal(+(bagian.reduce((a, x) => a + x.v, 0) / 1e12).toFixed(2), 49.77); }
    else assert.equal(bagian.length, 0, 'laporan pembandingnya belum punya rincian');
    for (const x of bagian) assert.ok(ke(x.id, 'pokok'), x.l);
    for (const [a, b] of [['pokok', 'Beban bunga'], ['pokok', 'Pendapatan bunga bersih'], ['Pendapatan bunga bersih', 'Pendapatan operasional'], ['Pendapatan dividen', 'Pendapatan operasional'], ['Laba sebelum pencadangan', 'CKPN aset keuangan']]) assert.ok(ke(a === 'pokok' ? a : id(a), id(b)), `${basis}: ${a} ke ${b}`);
    assert.ok(!m.N.some(x => /beban pokok|laba (bruto|kotor)|jumlah segmen/i.test(x.l)), basis);
  }
});

// Rincian yang tersimpan saat xlsx diunggah (emiten_financials.rev_segments), kumulatif, ribuan dolar
const AADI = { '25 Q3': [3609128, 3448282, 139838, 21008], '25 Q4': [4910263, 4681799, 193423, 35041], '26 Q3': [3959192, 3723399, 130056, 17939, 87798] };
const namaAadi = ['Batubara', 'Logistik', 'Lainnya', 'Penyewaan kelistrikan'];

test('AADI TTM 3Q26: segmen dari rincian xlsx yang tersimpan, jenis baru dihitung nol di laporan lama', () => {
  const r = ['26 Q3', '25 Q4', '25 Q3'].map(l => AADI[l]), isi = r.map(([pendapatan, ...v], i) => ({ pendapatan, t: [1, 1, -1][i], segmen: jenis(...v.map((x, n) => [namaAadi[n], x])) })), total = 5260327;
  const x = jenisPendapatan(isi); assert.deepEqual(x.map(s => [s.nama, Math.round(s.porsi * total)]), [['Batubara', 4956916], ['Logistik', 183641], ['Penyewaan kelistrikan', 87798], ['Lainnya', 31972]]);
  assert.equal(x.reduce((a, s) => a + Math.round(s.porsi * total), 0), total); assert.deepEqual(jenisPendapatan(isi, true), x, 'jenis yang benar-benar baru tidak menahan');
  const ganti = (i, a, b) => isi.map((s, n) => (n === i ? { ...s, segmen: s.segmen.map(z => (z.name === a ? { ...z, name: b } : z)) } : s));
  assert.equal(jenisPendapatan(ganti(1, 'Batubara', 'Pertambangan')), null, 'yang dikurangkan tidak ada di laporan setahun penuh'); assert.equal(jenisPendapatan(ganti(0, 'Batubara', 'Pertambangan'), true), null, 'campuran dengan nama yang beda');
  // di mesin, ringkasannya rupiah dan rinciannya dolar
  const labels = ['25 Q1', '25 Q2', '25 Q3', '25 Q4', '26 Q1', '26 Q2', '26 Q3'], k = 16.5e-3, q = [3609128 / 3, 3609128 / 3, 3609128 / 3, 1301135, 3959192 / 3, 3959192 / 3, 3959192 / 3].map(v => v * k);
  const f = { labels, usd: true, rev_q: q, ...Object.fromEntries(Object.entries({ gp_q: .29, op_q: .25, ebt_q: .245, ni_q: .18, po_q: .17 }).map(([n, p]) => [n, q.map(v => v * p)])), rev_segments: labels.map(l => jenis(...(AADI[l]?.slice(1) || []).map((v, n) => [namaAadi[n], v]))), rev_lapor: labels.map(l => AADI[l]?.[0] ?? null) };
  const c = kotak({ emiten: { AADI: { s: 'Energy', si: 'Coal' } }, ringkasan: { AADI: f } }); c._skLaporan.set('AADI', { data: null });
  for (const [basis, n] of [['ttm', 4], ['ytd', 4]]) {
    c.FCH.snkB = basis; const m = c._skBuildModel('AADI', 'detailed'), kiri = m.N.filter(x => /^r\d/.test(x.id));
    assert.equal(kiri.length, n, basis); assert.ok(Math.abs(kiri.reduce((a, x) => a + x.v, 0) / m.N.find(x => x.id === 'rev').v - 1) < 1e-6); assert.ok(!m.bukaYtd); assert.ok(!m.N.some(x => /jumlah segmen|eliminasi/i.test(x.l)));
  }
  f.rev_segments[3] = []; c.FCH.snkB = 'ttm'; assert.ok(c._skBuildModel('AADI', 'detailed').bukaYtd, 'FY25 benar-benar kosong: tidak ditebak');
});

test('ASII TTM di xlsx: lembar laporan sendiri, lalu kolom pembanding, lalu rincian tersimpan, lalu campuran', () => {
  const d = salin(contoh.ASII), p = d.laporan.income.periode, pakai = ['2026-2', '2025-4', '2025-2'], nomor = k => (k.slice(0, 4) - 2000) * 4 + +k.slice(5), rev = {};
  susunArus(d, { basis: 'ttm', segmen: ({ acuan }) => { for (const k of pakai) rev[k] = acuan.get(nomor(k)); return null; } });
  const bagi = (k, a, nama = 'Penjualan barang') => ({ periode: k, mata_uang: 'IDR', jenis: [{ nama, nilai: rev[k] * a }, { nama: 'Jasa', nilai: rev[k] * (1 - a) }] });
  const simpan = (...kosong) => ({ nomor: pakai.map(nomor), pendapatan: [], segmen: pakai.map(k => (kosong.includes(k) ? [] : jenis(['Penjualan barang', rev[k] * .6 / 1e6], ['Jasa', rev[k] * .4 / 1e6]))) });
  const lihat = (baru, tersimpan) => { const m = susunArus({ ...d, jenis_pendapatan: baru }, { basis: 'ttm', segmen: ({ akhir, kuartal, acuan, lembar }) => jenisRingkasan(tersimpan, nomor('2026-2'), kuartal, acuan, lembar) }), kiri = m.N.filter(x => /^segmen/.test(x.id)); if (kiri.length) assert.ok(Math.abs(kiri.reduce((a, x) => a + x.v, 0) / m.ukuran - 1) < 1e-6); return kiri.map(x => Math.round(x.v / m.ukuran * 100)); };
  assert.ok(p.length && Object.values(rev).every(v => v > 0));
  assert.deepEqual(lihat(pakai.map(k => bagi(k, .7)), simpan()), [70, 30]);
  assert.deepEqual(lihat([bagi('2026-2', .7), bagi('2025-4', .7), bagi('2025-2', .7, 'Nama lama'), bagi('2025-2', .7)], simpan()), [70, 30], 'nama di laporannya sendiri tidak cocok, pembandingnya cocok');
  assert.deepEqual(lihat([bagi('2026-2', .7)], simpan()), [60, 40]);
  assert.equal(lihat([bagi('2026-2', .7), bagi('2025-2', .6)], simpan('2025-2')).length, 2, '3Q tahun lalu dari pembanding, setahun penuh dari yang tersimpan'); assert.deepEqual(lihat([bagi('2026-2', .7)], simpan('2025-2')), []);
});

test('TTM dengan setahun penuh dari ringkasan: akun yang tidak dirinci digabung di satu pos, laba usaha tetap tampil, dan alirannya tetap pas', () => {
  const b = (k, nama, nilai, x = {}) => ({ k, nama, peran: /^jumlah/.test(k) ? 'TOTAL' : 'DETAIL', induk: null, nilai, sel: [6, null, null], ...x });
  const p = (kunci, label) => ({ kunci, label, lembar: '1311000' });
  const income_ttm = { periode: [p('2026-3', '9M 2026'), p('2025-4', '12M 2025 (ringkasan)'), p('2025-3', '9M 2025')], baris: [
    b('penjualan_dan_pendapatan_usaha', 'Penjualan dan pendapatan usaha', [400, 420, 300]), b('beban_pokok', 'Beban pokok penjualan dan pendapatan', [250, 275, 200]), b('jumlah_laba_bruto', 'Jumlah laba bruto', [150, 145, 100]),
    b('beban_penjualan', 'Beban penjualan', [20, 21, 15]), 
    b('ttm_gabungan', 'Pos lain (belum dirinci)', [-15, -44, -27], { gabungan: ['Keuntungan (kerugian) selisih kurs mata uang asing', 'Beban lainnya'] }), b('jumlah_laba_rugi_sebelum_pajak_penghasilan', 'Jumlah laba (rugi) sebelum pajak penghasilan', [115, 80, 58]),
    b('pajak', 'Pendapatan (beban) pajak', [-17, -17, -12]), b('jumlah_laba_rugi', 'Jumlah laba (rugi)', [98, 63, 46])] };
  for (const x of income_ttm.baris) x.nilai = x.nilai.map(v => v === null ? null : v * 1e9);
  const income = { periode: [income_ttm.periode[0], income_ttm.periode[2]], baris: [...income_ttm.baris.filter(x => !x.gabungan).slice(0, 4), b('kurs', 'Keuntungan (kerugian) selisih kurs mata uang asing', [-6e9]), b('beban_lain', 'Beban lainnya', [9e9]), ...income_ttm.baris.filter(x => !x.gabungan).slice(4)].map(x => ({ ...x, nilai: [x.nilai[0], x.nilai[0] / 2] })) };
  const d = { ada_xlsx: true, mata_uang: 'IDR', laporan: { income, income_ttm } }, m = susunArus(d);
  assert.equal(m.per, 'TTM (4Q25–3Q26)'); assert.equal(m.akhir, '3Q26'); assert.equal(m.kuartal, 4);
  assert.ok(m.cek.every(c => c.pas) && !m.N.some(n => n.selisih), JSON.stringify(m.cek));
  assert.deepEqual(['Pendapatan', 'Laba bruto', 'Laba sebelum pajak', 'Laba bersih', 'Laba usaha sebelum pos lain', 'Pos lain (belum dirinci)'].map(l => m.N.find(n => n.l === l)?.v / 1e9), [520, 195, 137, 115, 169, 32]);
  assert.ok(!m.N.some(n => /\(9M26\)/.test(n.l)), 'tidak ada akun yang hanya berisi sebagian periodenya');
  // Beban yang bukan "lainnya" belum dirinci: laba usaha sebelum pos lain akan kebesaran, jadi tidak ditampilkan
  const tanpa = structuredClone(d); tanpa.laporan.income_ttm.baris.find(x => x.gabungan).gabungan.push('Beban umum dan administrasi');
  assert.ok(!susunArus(tanpa).N.some(n => /^Laba usaha/.test(n.l)));
  // Laba usaha yang sudah dibuktikan backend dipakai apa adanya
  const terbukti = structuredClone(d), r = terbukti.laporan.income_ttm.baris, g = r.findIndex(x => x.gabungan);
  r.splice(g, 1, b('g1', 'Pos lain (belum dirinci)', [-9e9, -34e9, -20e9], { gabungan: ['Beban lainnya'] }), b('laba_usaha_ringkasan', 'Laba usaha', [121e9, 90e9, 65e9], { peran: 'TOTAL' }), b('g2', 'Pos lain (belum dirinci)', [-6e9, -10e9, -7e9], { gabungan: ['Keuntungan (kerugian) selisih kurs mata uang asing'] }));
  const u = susunArus(terbukti); assert.equal(u.N.find(n => n.l === 'Laba usaha')?.v / 1e9, 146); assert.ok(u.cek.every(c => c.pas) && u.N.filter(n => n.l === 'Pos lain (belum dirinci)').length === 2);
  // Per kuartal: 9M26 dari xlsx - 6M26 dari ringkasan
  const q = structuredClone(d); q.laporan.income_kuartal = { periode: [p('2026-3', '9M 2026'), { ...p('2026-2', '6M 2026 (ringkasan)'), ringkasan: true }], baris: income_ttm.baris.map(x => ({ ...x, nilai: [x.nilai[0], x.nilai[0] * .6] })) };
  const k = susunArus(q, { basis: 'q' }); assert.equal(k.per, '3Q26 · kuartalan'); assert.equal(k.kuartal, 1); assert.ok(k.cek.every(c => c.pas)); assert.equal(Math.round(k.N.find(n => n.l === 'Pendapatan').v / 1e9), 160);
  assert.ok(susunArus(d, { rinci: false }).N.some(n => n.l === 'Pos lain (belum dirinci)'));
  assert.match(susunArus(d, { basis: 'ytd' }).per, /^9M26/);
});

test('segmen ISAT: nama yang bertambah satu kata di salah satu sumber tetap disatukan', () => {
  const s = (sel, midi, tetap, nama) => [{ name: 'Selular', value: sel }, { name: nama, value: midi }, { name: 'Telekomunikasi tetap', value: tetap }];
  const h = jenisPendapatan([{ segmen: s(37e6, 7e6, 1e6, 'Multimedia, Komunikasi Data, Internet (MIDI)'), pendapatan: 45e6, t: 1 }, { segmen: s(47355601, 8344950, 817590, 'Multimedia, Komunikasi Data Internet ()'), pendapatan: 56518141, t: 1 },
    { segmen: s(35e6, 6.2e6, 0.6e6, 'Multimedia, komunikasi data dan internet'), pendapatan: 41.8e6, t: -1 }], true);
  assert.equal(h.length, 3); assert.ok(Math.abs(h.reduce((a, x) => a + x.porsi, 0) - 1) < 1e-9); assert.match(h[1].nama, /^Multimedia/);
});
