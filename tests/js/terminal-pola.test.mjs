import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import vm from 'node:vm';
import { execFileSync } from 'node:child_process';
import zlib from 'node:zlib';

// Menu Pola dan daftar sinyal semua emiten: tidak melihat masa depan, target dan batas gagal di sisi yang benar, dan hitungan server sama dengan halaman.
const src = fs.readFileSync(new URL('../../resources/js/terminal/avenir-terminal-engine.js', import.meta.url), 'utf8');
const acuan = JSON.parse(fs.readFileSync(new URL('./risk-acuan.json', import.meta.url), 'utf8'));
const potong = (awal, akhir) => { const i = src.indexOf(awal), j = src.indexOf(akhir, i); assert.ok(i >= 0 && j > i, `Penanda tidak ada: ${awal}`); return src.slice(i, j); };
const M = vm.runInNewContext(potong('const ADR = (function() {', 'var BASE_EMITEN_NAMES') + potong('function rHalfEven(', '/*') + potong('const TA = {', '/* ==================== PANEL TEKNIKAL')
  + potong('function rdSesuai(', 'function rdTrx(') + potong('const BT = {', '/* ==================== TAB ALGO') + potong('/* ===== DETEKSI POLA ===== */', '/* ==================== TAB POLA')
  + '; ({ BT, PAT_DEFS, POLA, cariPola, detectPatterns, nasibPola, nasibLevel, rangkumPola, hargaSetara, sinyalEmiten, btEvaluate, btPosisi, btBulanan, btRun })');
const biasa = x => JSON.parse(JSON.stringify(x));
const data = e => ({ dates: [...e.dates], close: [...e.close], high: e.close.map(c => c * 1.01), low: e.close.map(c => c * 0.99), vol: e.vol ? [...e.vol] : e.close.map(() => 1e7) });
/* Garis patah: [harga, lama hari] */
const jalur = (...titik) => { const c = [titik[0][0]]; titik.slice(1).forEach(([p, n]) => { const a = c.at(-1); for (let i = 1; i <= n; i++) c.push(a + (p - a) * i / n); }); return { close: c, high: c.map(x => x * 1.002), low: c.map(x => x * 0.998) }; };
const hari = n => Array.from({ length: n }, (_, i) => new Date(Date.UTC(2022, 0, 3 + i + 2 * Math.floor(i / 5))).toISOString().slice(0, 10));

// Satu contoh buku teks per jenis pola naik. Pola turunnya dicerminkan dari sini.
const NAIK = {
  dbottom: [[1400, 0], [1000, 30], [1200, 15], [1005, 15], [1300, 25]],
  tbottom: [[1400, 0], [1000, 30], [1150, 12], [1005, 12], [1150, 12], [998, 12], [1300, 25]],
  ihns: [[1500, 0], [1000, 30], [1110, 12], [850, 14], [1105, 14], [990, 12], [1300, 25]],
  rectu: [[700, 0], [1000, 40], [900, 10], [1000, 10], [902, 10], [998, 10], [900, 10], [1200, 25]],
  atri: [[600, 0], [1000, 40], [850, 12], [1000, 12], [900, 10], [1000, 10], [950, 8], [1200, 20]],
  symu: [[600, 0], [1000, 40], [800, 14], [970, 12], [840, 10], [940, 8], [880, 6], [1200, 20]],
  fwedge: [[1500, 0], [1000, 30], [1180, 12], [940, 14], [1040, 10], [890, 12], [1200, 20]],
  bflag: [[1000, 0], [1010, 40], [1500, 10], [1420, 4], [1470, 4], [1385, 4], [1435, 4], [1360, 4], [1700, 10]],
  bpen: [[1000, 0], [1010, 40], [1500, 10], [1380, 5], [1465, 4], [1400, 4], [1440, 3], [1700, 10]],
};
const balik = titik => titik.map(([p, n]) => [2400 - p, n]), CERMIN = { dbottom: 'dtop', tbottom: 'ttop', ihns: 'hns', rectu: 'rectd', atri: 'dtri', symu: 'symd', fwedge: 'rwedge', bflag: 'brflag', bpen: 'brpen' };
const lengkung = (awal, tepi, dalam, n, ekor) => { const D = jalur(...awal), c = [...D.close]; for (let i = 1; i <= n; i++) { const x = 2 * i / n - 1; c.push(tepi - dalam * (1 - x * x)); } const E = jalur([c.at(-1), 0], ...ekor); c.push(...E.close.slice(1)); return { close: c, high: c.map(x => x * 1.002), low: c.map(x => x * 0.998) }; };
const CONTOH = Object.fromEntries(Object.entries(NAIK).flatMap(([k, v]) => [[k, jalur(...v)], [CERMIN[k], jalur(...balik(v))]]));
CONTOH.rbottom = lengkung([[1500, 0], [1030, 40], [1070, 4]], 1070, 250, 70, [[1300, 15]]);
CONTOH.rtop = lengkung([[900, 0], [1370, 40], [1330, 4]], 1330, -250, 70, [[1100, 15]]);
CONTOH.cup = lengkung([[600, 0], [1000, 40]], 1000, 200, 60, [[940, 8], [1150, 14]]);
const jenis = D => M.cariPola(D).jadi.map(x => x.type);

test('tiap jenis pola dikenali dari bentuk buku teksnya, target dan batas gagalnya di sisi yang benar', () => {
  assert.deepEqual(Object.keys(CONTOH).sort(), Object.keys(M.PAT_DEFS).sort());
  for (const [type, D] of Object.entries(CONTOH)) {
    const p = M.cariPola(D).jadi.find(x => x.type === type); assert.ok(p, `${type} tidak ditemukan, yang ada ${jenis(D)}`);
    const naik = M.PAT_DEFS[type].dir === 1;
    assert.ok(naik ? p.batas < p.level && p.level < p.target : p.target < p.level && p.level < p.batas, `${type} ${p.batas} ${p.level} ${p.target}`);
    assert.ok(naik ? D.close[p.confirm] > p.level : D.close[p.confirm] < p.level); assert.ok(p.target > 0 && p.garis.length);
  }
});

test('tren sebelum pola yang tidak cocok ditolak', () => {
  const tanpaTren = v => jalur([v[1][0] * 1.01, 0], [v[1][0] * 1.03, 20], [v[1][0], 20], ...v.slice(2));
  for (const k of ['dbottom', 'tbottom', 'ihns', 'rectu', 'atri', 'symu']) {
    assert.ok(!jenis(tanpaTren(NAIK[k])).includes(k), `${k} tanpa tren`);
    assert.ok(!jenis(tanpaTren(balik(NAIK[k]))).includes(CERMIN[k]), `${CERMIN[k]} tanpa tren`);
  }
  for (const k of ['bflag', 'bpen']) assert.ok(!jenis(jalur([1480, 0], [1510, 20], [1470, 20], ...NAIK[k].slice(2))).includes(k), `${k} tanpa tiang`);
  assert.ok(!jenis(jalur([600, 0], ...NAIK.dbottom.slice(1))).includes('dbottom'), 'double bottom sesudah naik');
  assert.ok(!jenis(jalur([1400, 0], ...NAIK.rectu.slice(1))).includes('rectu'), 'bullish rectangle sesudah turun');
});

test('jarak dasar yang terlalu beda dan lonjakan sehari bukan pola', () => {
  assert.ok(!jenis(jalur([1400, 0], [1000, 30], [1200, 15], [1060, 15], [1300, 25])).includes('dbottom'));
  const D = jalur([1400, 0], [1000, 30], [1010, 15], [1000, 15], [1300, 25]); D.close[45] = 1200; D.high[45] = 1202;
  assert.ok(!jenis(D).includes('dbottom'));
});

test('tembus yang besoknya langsung balik tidak dihitung, dan sisi mendatar benar-benar satu harga', () => {
  const v = NAIK.dbottom, D = jalur(...v.slice(0, 4), [1190, 14], [1240, 1], [1130, 1], [1100, 25]), i = v[1][1] + 30 + 15;
  assert.ok(D.close[i] > 1200 && D.close[i + 1] < 1200); assert.ok(!jenis(D).includes('dbottom'), 'lonjakan sehari');
  assert.equal(M.cariPola(CONTOH.dbottom).jadi.find(x => x.type === 'dbottom').confirm - CONTOH.dbottom.close.findIndex((x, k) => k > 60 && x > 1210) <= 2, true);
  for (const k of ['rectu', 'rectd', 'atri', 'dtri']) M.cariPola(CONTOH[k]).jadi.find(x => x.type === k).garis.filter((_, j) => k.startsWith('rect') || !j).forEach(g => assert.equal(g[1], g[3], k));
  const miring = [[600, 0], [1000, 40], [850, 12], [1035, 12], [940, 10], [1070, 10], [1010, 8], [1250, 20]];
  assert.ok(!jenis(jalur(...miring)).includes('atri'), 'garis atas miring');
});

test('pola tidak melihat masa depan: data yang dipotong di tengah memberi pola yang sama', () => {
  for (const e of Object.values(acuan).filter(x => x && x.close && x.dates)) {
    const H = M.hargaSetara(data(e)), penuh = biasa(M.cariPola(H).jadi);
    for (const n of [400, 700, 1000].filter(n => n < H.close.length)) {
      const potongan = { close: H.close.slice(0, n), high: H.high.slice(0, n), low: H.low.slice(0, n) };
      assert.deepEqual(biasa(M.cariPola(potongan).jadi), penuh.filter(p => p.confirm < n));
    }
  }
});

test('nasib pola: dibeli sehari sesudah tembus, target dan batas di hari yang sama dihitung gagal', () => {
  const D = { close: [100, 110, 112, 115, 120], high: [100, 110, 112, 131, 120], low: [100, 110, 112, 89, 120] }, p = { type: 'dbottom', confirm: 1, target: 130, batas: 90 };
  assert.deepEqual(biasa(M.nasibPola(D, p)), { status: 'gagal', masuk: 112, i: 3 });
  D.low[3] = 114; assert.equal(M.nasibPola(D, p).status, 'target');
  D.high[3] = 116; assert.equal(M.nasibPola(D, p).status, 'jalan');
  assert.equal(M.nasibPola(D, { ...p, confirm: 4 }).status, 'baru');
  assert.equal(M.nasibPola(D, { ...p, target: 111 }).status, 'lewat');
  assert.equal(M.nasibPola(D, { type: 'dtop', confirm: 1, target: 90, batas: 119 }).status, 'gagal');
});

test('rangkuman: tanpa selisih tidak disebut lebih baik, dan jumlah kecil tidak dinilai', () => {
  const buat = (n, kena) => Array.from({ length: n }, (_, i) => ({ type: 'atri', t: `20${22 + (i % 4)}-${String(1 + (i % 12)).padStart(2, '0')}-10`, status: kena(i) ? 'target' : 'gagal', acakKena: 0.5, acakGagal: 0.5, r: [1, 1, 1] }));
  const u = (a) => M.rangkumPola(a, {}).find(x => x.type === 'atri');
  assert.ok(Math.abs(u(buat(480, i => Math.floor(i / 12) % 2)).z) < M.POLA.KUAT); assert.ok(u(buat(480, i => i % 10 < 9)).z >= M.POLA.KUAT);
  assert.equal(u(buat(20, () => 1)).z, null); assert.equal(u(buat(480, i => i % 2)).kena, 50);
});

test('posisi strategi mengikuti sinyal terakhir, eksekusinya sehari sesudahnya', () => {
  const p = s => biasa(M.btPosisi({ n: s.length }, { sinyal: s }));
  assert.deepEqual(p([0, 0, 1]), { status: 'Beli', beli: true, sinyal: 2, eksekusi: null });
  assert.deepEqual(p([0, 1, 1]), { status: 'Tahan', beli: true, sinyal: 1, eksekusi: 2 });
  assert.deepEqual(p([1, 1, 0]), { status: 'Keluar', beli: false, sinyal: 2, eksekusi: null });
  assert.deepEqual(p([1, 0, 0]), { status: 'Di luar', beli: false, sinyal: 1, eksekusi: 2 });
  assert.deepEqual(p([0, 0, 0]), { status: 'Belum ada', beli: false, sinyal: null, eksekusi: null });
});

test('return per bulan dirangkai kembali menjadi modal akhir', () => {
  const A = M.btEvaluate(data(acuan.BBCA), false), r = A.rows.find(x => x.cukup), R = M.btRun(A.close, r.pos, A.warm, A.n - 1), b = M.btBulanan(A.dates, R.equity, A.warm);
  const akhir = Object.values(b).reduce((a, x) => a * (1 + x / 100), 1);
  assert.ok(Math.abs(akhir / R.equity.at(-1) - 1) < 1e-9);
  assert.equal(Object.keys(b)[0], A.dates[A.warm + 1].slice(0, 7)); assert.equal(Object.keys(b).at(-1), A.dates.at(-1).slice(0, 7));
});

test('skrip server: isinya sama dengan hitungan halaman, yang sepi dan yang berhenti tidak masuk daftar', () => {
  const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'sinyal-')), masuk = path.join(dir, 'd'), keluar = path.join(dir, 's.json'); fs.mkdirSync(masuk);
  const n = 160, D = f => { const j = jalur(...NAIK.dbottom.slice(0, 4), [1260, 18]), k = Array.from({ length: n - j.close.length }, (_, i) => 1400 * (1 + 0.006 * (i % 2))); const c = [...k, ...j.close].slice(-n); return { dates: hari(n), close: c, high: c.map(x => x * 1.002), low: c.map(x => x * 0.998), vol: c.map(() => f) }; };
  const tulis = (k, d) => fs.writeFileSync(path.join(masuk, `${k}.json`), JSON.stringify({ RISKDATA: d }));
  tulis('BBCA', D(1e8)); tulis('RAMAI', D(1e8)); tulis('SEPI', D(10)); const berhenti = D(1e8); Object.keys(berhenti).forEach(k => berhenti[k].pop()); tulis('STOP', berhenti); tulis('IHSG', D(1e8)); fs.writeFileSync(path.join(masuk, 'KOSONG.json'), '{"RISKDATA":null}');
  execFileSync(process.execPath, [new URL('../../scripts/terminal_sinyal.mjs', import.meta.url).pathname, masuk, keluar, `${keluar}.gz`]);
  const S = JSON.parse(fs.readFileSync(keluar, 'utf8')), semua = new Set([...S.algo, ...S.pola.baru, ...S.pola.calon].map(x => x.k)), L = M.sinyalEmiten(D(1e8));
  assert.deepEqual([S.hitung.emiten, S.hitung.sepi, S.hitung.berhenti, S.terakhir], [4, 1, 1, hari(n).at(-1)]);
  assert.ok(L.baru.length + L.calon.length > 0, 'contohnya harus punya pola'); assert.deepEqual([...semua].sort(), ['BBCA', 'RAMAI']);
  assert.deepEqual(S.pola.baru.filter(x => x.k === 'RAMAI').map(x => [x.p, x.t, x.st]), biasa(L.baru.map(x => [x.p, x.t, x.st])));
  assert.equal(S.pola.uji.length, Object.keys(M.PAT_DEFS).length);
  // berkas pola untuk Technical Labs: isinya pengenal yang sama, tanggal dan harganya bisa dicocokkan
  const G = JSON.parse(zlib.gunzipSync(fs.readFileSync(`${keluar}.gz`))), H = M.hargaSetara(D(1e8)), P = M.cariPola(H), v = G.emiten.RAMAI;
  assert.equal(G.terakhir, S.terakhir); assert.deepEqual(Object.keys(G.jenis), Object.keys(M.PAT_DEFS)); assert.ok(v?.length, 'RAMAI punya pola'); assert.ok(!('STOP' in G.emiten) || G.emiten.STOP.every(x => x.t));
  for (const x of v || []) { const p = [...P.jadi, ...P.calon].find(p => p.type === x.p && (p.confirm == null ? null : H.dates[p.confirm]) === x.t); assert.ok(p, x.p); assert.ok(Math.abs(x.lv - p.level) < 0.01); assert.equal(x.k.length, p.pts.length); }
  fs.rmSync(dir, { recursive: true });
});
