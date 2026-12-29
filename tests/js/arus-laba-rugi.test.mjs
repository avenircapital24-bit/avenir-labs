// Arus Laba Rugi (Sankey) dari xlsx IDX. Jalankan: node --test tests/js/arus-laba-rugi.test.mjs
// Contoh angkanya baris laba rugi asli delapan emiten, hasil PembacaLaporan (periode=kumulatif).
import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';
import { susunArus, pilihKolom, namaPendek, segmenOperasi } from '../../resources/js/terminal/arus-laba-rugi.mjs';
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
  assert.equal(namaPendek('Beban lainnya', 5), 'Beban lainnya (neto)');
});

// ---- pemakaian di mesin Terminal ----
const mesin = fs.readFileSync(new URL('../../resources/js/terminal/avenir-terminal-engine.js', import.meta.url), 'utf8');
const potong = (a, b) => { const i = mesin.indexOf(a), j = mesin.indexOf(b, i); assert.ok(i >= 0 && j > i, `penanda tidak ada: ${a}`); return mesin.slice(i, j); };
const kuartal = (n, x) => Object.fromEntries(Object.entries(x).map(([k, v]) => [k, Array(n).fill(v)]));
function kotak({ emiten = {}, ringkasan = {} } = {}) {
  const c = vm.createContext({ window: { avenirArus: { susunArus }, avenirSatuan: { satuan } }, QREAL: {}, FCH: { snkB: 'ttm' }, active: 'X', drawSankey() {}, byCode: new Map(Object.entries(emiten)), getOrBuildFinData: k => ringkasan[k] ?? { empty: true }, ebitdaTaksiran: () => false });
  vm.runInContext(potong('const trQ =', '/* opsi angka') + potong('function nomorKuartal(', 'function ttmPada(') + potong('const SANKEY_DET = {', 'function _skRenderSvg(') + ';this._skLaporan=_skLaporan;this._skBuildModel=_skBuildModel;this._skComputeLayout=_skComputeLayout;this._skBuildSvgMarkup=_skBuildSvgMarkup;', c);
  return c;
}
const Bank = { s: 'Financials', si: 'Banks' }, label = ['25 Q1', '25 Q2', '25 Q3', '25 Q4'];
const ringkasanBank = { labels: label, ...kuartal(4, { rev_q: 727, gp_q: 700, finance_income: 51946, interest_expense: 14321, op_q: 18311, ebt_q: 18198, ni_q: 14283, po_q: 14163 }) };

test('mesin: xlsx dipakai kalau ada, dengan mata uang laporannya', () => {
  const c = kotak({ emiten: { BREN: { s: 'Utilities', si: 'x' } } }); c._skLaporan.set('BREN', { data: contoh.BREN });
  const m = c._skBuildModel('BREN', 'detailed');
  assert.match(m.per, /US\$$/); assert.match(m.fmt(1.5e6), /^US\$1,50 jt$/); assert.match(m.sumber, /^Sumber: xlsx IDX, lembar 1/);
});

test('mesin: tanpa xlsx, bank memakai pendapatan bunga dan tidak pernah beban pokok', () => {
  const m = kotak({ emiten: { BBRI: Bank }, ringkasan: { BBRI: ringkasanBank } })._skBuildModel('BBRI', 'detailed');
  assert.equal(m.N[0].l, 'Pendapatan bunga'); assert.equal(Math.round(m.N[0].v), 207784000); assert.ok(m.ringkasan);
  assert.ok(!m.N.some(n => /pokok|bruto/i.test(n.l)));
  const tanpaBunga = { ...ringkasanBank, interest_expense: Array(4).fill(null) };
  assert.deepEqual({ ...kotak({ emiten: { BBRI: Bank }, ringkasan: { BBRI: tanpaBunga } })._skBuildModel('BBRI') }, { tunggu: true });
  assert.deepEqual({ ...kotak({ emiten: { BFIN: { s: 'Financials', si: 'Consumer Finance' } }, ringkasan: { BFIN: ringkasanBank } })._skBuildModel('BFIN') }, { tunggu: true });
});

test('mesin: segmen hanya ikut kalau kuartal dan jumlahnya cocok dengan laporan', () => {
  const d = salin(contoh.ASII), i = d.laporan.income, n = i.periode.findIndex(p => p.kunci === '2025-4');
  i.periode = [i.periode[n]]; for (const b of i.baris) { b.nilai = [b.nilai[n]]; b.sel = [b.sel?.[n]]; }
  const rev = i.baris.find(b => /^penjualan dan pendapatan usaha/i.test(b.nama)).nilai[0] / 1e9 / 4;
  const f = seg => ({ labels: label, ...kuartal(4, { rev_q: rev }), rev_segments: Array(4).fill(seg) });
  const coba = seg => { const c = kotak({ emiten: { ASII: { s: 'Industrials', si: 'x' } }, ringkasan: { ASII: f(seg) } }); c._skLaporan.set('ASII', { data: d }); return c._skBuildModel('ASII', 'detailed').N.filter(x => /^segmen/.test(x.id)); };
  const pas = coba([{ name: 'Barang', value: rev * 700 }, { name: 'Jasa', value: rev * 300 }]);
  assert.deepEqual(pas.map(x => x.l), ['Barang', 'Jasa']); assert.ok(Math.abs(pas[0].v + pas[1].v - rev * 4e9) < 1e3);
  assert.equal(coba([{ name: 'Barang', value: rev * 700 }, { name: 'Jasa', value: rev * 100 }]).length, 0);
});

test('mesin: tidak ada node sekolom yang bertumpuk, semua di dalam bidang gambar', () => {
  const c = kotak();
  for (const [nama, m] of semua) for (const k of [240, 360]) {
    m.fmt = v => 'Rp' + satuan(Math.abs(v), { tetap: true });
    const hp = nama.endsWith('HP'), t = c._skComputeLayout(m, hp ? { W: 472, k: 230, fs: 1, nwk: 1, bungkus: 13 } : { W: 1640, k, fs: 1, nwk: 1 }, null);
    for (let kol = 0; kol < t.nc; kol++) {
      const isi = t.N.filter(x => x.c === kol).sort((a, b) => a.y - b.y);
      isi.forEach((x, n) => {
        assert.ok(x.y >= 0 && x.y + x.h <= t.H, `${nama}: ${x.l} keluar bidang`);
        if (n) assert.ok(x.y + x.h / 2 - (isi[n - 1].y + isi[n - 1].h / 2) >= 34, `${nama}: ${isi[n - 1].l} dan ${x.l} bertumpuk`);
      });
    }
    assert.ok(!/NaN|undefined/.test(Object.values(c._skBuildSvgMarkup(t, true)).join('')), nama);
  }
});

test('mesin: Detail di HP memuat semua akun selebar layar, tanpa label terpotong atau bertumpuk', () => {
  const c = kotak();
  for (const [nama, m] of semua.filter(([n]) => n.endsWith('detail'))) for (const W of [296, 326, 356]) {
    m.fmt = v => 'Rp' + satuan(Math.abs(v), { tetap: true });
    const t = c._skComputeLayout(m, { tegak: true, W }, null), label = t.N.map(x => { const n = t.baris(x).length, cy = x.y + x.h / 2; return { x, atas: cy - 17 - (n - 1) * 7, bawah: cy + 17 + (n - 1) * 7, kiri: x.x + x.w, kanan: x.x + x.w + 8 + Math.max(...t.baris(x).map(b => b.length)) * 6.6 }; }).sort((a, b) => a.atas - b.atas);
    assert.equal(t.N.length, m.N.length, nama);
    label.forEach((a, n) => {
      assert.ok(a.atas >= 0 && a.bawah <= t.H + 1, `${nama} ${W}: ${a.x.l} keluar atas atau bawah`);
      assert.ok(a.kanan <= W + 6 || !a.x.l.includes(' '), `${nama} ${W}: ${a.x.l} terpotong di kanan`);
      if (n) assert.ok(a.atas >= label[n - 1].bawah - 1.5, `${nama} ${W}: ${label[n - 1].x.l} dan ${a.x.l} bertumpuk`);
    });
    assert.ok(!/NaN|undefined/.test(Object.values(c._skBuildSvgMarkup(t, false)).join('')), nama);
  }
});

// ---- segmen operasi ----
const catatan = JSON.parse(fs.readFileSync(new URL('../../resources/data/segmen-operasi.json', import.meta.url), 'utf8'));
const seg = (periode, a, b, eliminasi) => ({ periode, mata_uang: 'IDR', satuan: 1e9, segmen: [{ nama: 'A', nilai: a }, { nama: 'B', nilai: b }], eliminasi, konsolidasi: a + b + eliminasi, sumber: `Catatan ${periode}` });

test('data segmen operasi: tiap baris punya sumber dan jumlahnya sama dengan konsolidasi', () => {
  for (const [kode, daftar] of Object.entries(catatan)) for (const x of daftar) {
    assert.match(x.periode, /^\d{4}-[1-4]$/); assert.ok(x.sumber, kode); assert.ok(x.eliminasi <= 0, kode);
    assert.equal(x.segmen.reduce((a, s) => a + s.nilai, 0) + x.eliminasi, x.konsolidasi, `${kode} ${x.periode}`);
  }
});

test('segmen operasi: eliminasi dipisah, TTM hanya kalau ketiga catatannya ada', () => {
  const d = [seg('2025-4', 200, 100, -10), seg('2026-2', 110, 60, -6), seg('2025-2', 90, 50, -4)], ttm = [['2026-2', 1], ['2025-4', 1], ['2025-2', -1]];
  const s = segmenOperasi(d, ttm, 318e9, 'IDR');
  assert.deepEqual(s.segmen, [{ nama: 'A', v: 220e9 }, { nama: 'B', v: 110e9 }]); assert.equal(s.eliminasi, -12e9);
  assert.equal(segmenOperasi(d.slice(0, 2), ttm, 318e9, 'IDR'), null);
  assert.equal(segmenOperasi(d, ttm, 330e9, 'IDR'), null, 'jumlahnya tidak sama dengan pendapatan di xlsx');
  assert.equal(segmenOperasi(d, ttm, 318e9, 'USD'), null);
});

test('segmen operasi di diagram: segmen, jumlah segmen, eliminasi, lalu pendapatan konsolidasi', () => {
  const d = salin(contoh.ASII), rev = susunArus(d, { basis: 'ytd' }).ukuran / 1e9; d.segmen_operasi = [seg(d.laporan.income.periode[0].kunci, rev, 5000, -5000)];
  const m = susunArus(d, { basis: 'ytd' });
  assert.equal(m.rincian, 'segmen'); assert.equal(node(m, 'Jumlah segmen').v, (rev + 5000) * 1e9); assert.equal(node(m, 'Eliminasi antarsegmen').v, 5000e9); assert.equal(node(m, 'Pendapatan').v, rev * 1e9);
  assert.ok(m.cek.every(c => c.pas)); assert.equal(node(m, 'Laba bersih').v, node(susunArus(contoh.ASII, { basis: 'ytd' }), 'Laba bersih').v);
  assert.equal(susunArus(d, { basis: 'ttm' }).rincian, null);
});
