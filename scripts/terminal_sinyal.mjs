/**
 * Daftar sinyal semua emiten untuk menu Algo dan Pola di Terminal. Dijalankan `php artisan terminal:sinyal`.
 *   node scripts/terminal_sinyal.mjs <folder terminal-data> <berkas-hasil.json> [berkas-pola.json.gz]
 * Berkas pola berisi semua pola tiap emiten sejak awal 2025. Technical Labs (Tesis dan Avenir Picks) membaca berkas itu dan tidak mengenali pola sendiri.
 * Hitungannya memakai fungsi yang sama dengan halaman, dipotong dari mesin Terminal, jadi hasilnya tidak bisa berbeda dari yang dilihat pemakai.
 * Berkas emiten dibuka satu per satu supaya memorinya kecil. Tidak membaca database.
 */
import { readFileSync, readdirSync, renameSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { gzipSync } from 'node:zlib';
import vm from 'node:vm';

const NILAI_MIN = 1e9, HARI_NILAI = 20, POLA_SEJAK = '2025-01-01';   // yang masuk daftar: transaksi rata-rata minimal Rp1 miliar sehari dan harga minimal POLA.MIN_HARGA
const [masuk, keluar, keluarPola] = process.argv.slice(2);
if (!masuk || !keluar) { console.error('Pakai: node scripts/terminal_sinyal.mjs <folder terminal-data> <berkas-hasil.json>'); process.exit(1); }

const sumber = readFileSync(new URL('../resources/js/terminal/avenir-terminal-engine.js', import.meta.url), 'utf8');
const potong = (awal, akhir) => {
  const i = sumber.indexOf(awal), j = sumber.indexOf(akhir, i);
  if (i < 0 || j < 0) throw new Error(`Penanda tidak ada di mesin Terminal: ${i < 0 ? awal : akhir}`);
  return sumber.slice(i, j);
};
const { sinyalEmiten, bagikanPola, rangkumPola, POLA, PAT_DEFS } = vm.runInThisContext('(() => {' + potong('const ADR = (function() {', 'var BASE_EMITEN_NAMES') + potong('function rHalfEven(', '/*') + potong('const TA = {', '/* ==================== PANEL TEKNIKAL')
  + potong('function rdSesuai(', 'function rdTrx(') + potong('const BT = {', '/* ==================== TAB ALGO') + potong('/* ===== DETEKSI POLA ===== */', '/* ==================== TAB POLA') + '; return { sinyalEmiten, bagikanPola, rangkumPola, POLA, PAT_DEFS }; })()');

const baca = kode => JSON.parse(readFileSync(join(masuk, `${kode}.json`), 'utf8')).RISKDATA;
const daftar = readdirSync(masuk).filter(f => /^[A-Z0-9-]+\.json$/.test(f)).map(f => f.slice(0, -5)).filter(k => k !== 'IHSG').sort();
if (!daftar.length) { console.error(`Tidak ada berkas emiten di ${masuk}`); process.exit(1); }
const sesi = (daftar.includes('BBCA') ? baca('BBCA') : baca(daftar[0])).dates.map(t => String(t).slice(0, 10)), terakhir = sesi.at(-1), nilaiSejak = sesi.at(-HARI_NILAI) ?? sesi[0];

const algo = [], baru = [], calon = [], kejadian = [], pasar = {}, semuaPola = {}, gagal = [], hitung = { emiten: 0, diuji: 0, sepi: 0, berhenti: 0 };
for (const k of daftar) {
  try {
    const D = baca(k);
    if (!D?.close?.length || D.is_dummy) continue;
    const S = sinyalEmiten(D), { dates, close, asli } = S.H, n = close.length;
    if (!n) continue;
    hitung.emiten++; if (!S.pendek) hitung.diuji++;
    for (const x of S.kejadian) kejadian.push(x);
    if (keluarPola) { const v = bagikanPola(S.H, S.P, POLA_SEJAK).filter(x => x.t || dates[n - 1] === terakhir); if (v.length) semuaPola[k] = v; }
    for (let i = 0; i + 1 < n; i++) {
      if (!(asli[i] >= POLA.MIN_HARGA)) continue;
      const p = pasar[dates[i]] ??= POLA.HORIZON.map(() => [0, 0]);
      POLA.HORIZON.forEach((h, j) => { if (i + h < n) { p[j][0] += (close[i + h] / close[i] - 1) * 100; p[j][1]++; } });
    }
    if (dates[n - 1] !== terakhir) { hitung.berhenti++; continue; }   // tidak diperdagangkan di sesi terakhir
    let nilai = 0; D.dates.forEach((t, i) => { if (String(t).slice(0, 10) >= nilaiSejak) nilai += (D.close[i] || 0) * (D.vol?.[i] || 0); });
    nilai = Math.round(nilai / HARI_NILAI);
    if (nilai < NILAI_MIN || asli[n - 1] < POLA.MIN_HARGA) { hitung.sepi++; continue; }
    const dasar = { k, h: asli[n - 1], v: nilai }, bulat = x => Object.fromEntries(Object.entries(x).map(([a, b]) => [a, typeof b === 'number' ? +b.toFixed(2) : b]));
    S.algo.forEach(x => algo.push(bulat({ ...dasar, ...x })));
    S.baru.forEach(x => baru.push(bulat({ ...dasar, ...x })));
    S.calon.forEach(x => calon.push(bulat({ ...dasar, ...x })));
  } catch (e) { gagal.push(`${k}: ${e.message}`); }
}
if (!hitung.emiten || gagal.length > hitung.emiten / 10) { console.error(`${gagal.length} emiten gagal dihitung. ${gagal.slice(0, 5).join('; ')}`); process.exit(1); }

const rata = Object.fromEntries(Object.entries(pasar).map(([t, p]) => [t, p.map(([a, b]) => (b ? a / b : 0))]));
const nilaiTurun = (a, b) => b.v - a.v, uji = rangkumPola(kejadian, rata).map(x => JSON.parse(JSON.stringify(x, (_, v) => (typeof v === 'number' ? +v.toFixed(2) : v))));
const hasil = { terakhir, dari: Object.keys(pasar).sort()[0], hitung, gagal: gagal.slice(0, 20), algo: algo.sort(nilaiTurun), pola: { uji, baru: baru.sort((a, b) => (a.t < b.t ? 1 : a.t > b.t ? -1 : 0) || nilaiTurun(a, b)), calon: calon.sort(nilaiTurun) } };
writeFileSync(`${keluar}.tmp`, JSON.stringify(hasil)); renameSync(`${keluar}.tmp`, keluar);
if (keluarPola) {
  const jenis = Object.fromEntries(Object.entries(PAT_DEFS).map(([k, d]) => { const u = uji.find(x => x.type === k); return [k, { nama: d.name, arah: d.dir, n: u.n, kena: u.kena ?? null, acak: u.acak ?? null, z: u.z ?? null }]; }));
  writeFileSync(`${keluarPola}.tmp`, gzipSync(JSON.stringify({ terakhir, jenis, emiten: semuaPola }), { level: 9 })); renameSync(`${keluarPola}.tmp`, keluarPola);
}
console.log(`${terakhir}: ${hitung.emiten} emiten, ${algo.length} sinyal algo, ${baru.length} pola baru, ${calon.length} hampir tembus, ${kejadian.length} pola diuji, ${gagal.length} gagal, memori ${Math.round(process.memoryUsage().rss / 1048576)} MB`);
