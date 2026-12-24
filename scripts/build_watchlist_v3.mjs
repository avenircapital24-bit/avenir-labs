/**
 * Menyusun isi halaman Watchlist dari ekspor database.
 *
 *   node scripts/build_watchlist_v3.mjs <folder-ekspor> <folder-hasil> [buku-picks.json.gz] [--ulang-picks]
 *
 * Buku Avenir Picks yang sudah tercatat tidak dihitung ulang: hanya sesi baru yang ditambahkan. Aturan yang berubah atau
 * --ulang-picks membuat buku baru dengan nomor versi berikutnya, dan versi itu tampil di halaman.
 *
 * Dipanggil oleh `php artisan watchlist:build-v3`. Semua angka dihitung di sini, sekali per pembaruan data, supaya browser
 * pengunjung hanya mengunduh hasil untuk tanggal dan tab yang dibuka.
 */
import { existsSync, mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { gunzipSync, gzipSync } from 'node:zlib';
import { FUND_SECTIONS, KONS_MIN, SECTIONS } from '../resources/js/WatchlistV3/aturan.js';
import { bacaHarga, bacaJson, bersihkanIndeks, jendela } from '../resources/js/WatchlistV3/mesin/bahan.js';
import { rasioInvesting, susunLaporan } from '../resources/js/WatchlistV3/mesin/fundamental.js';
import { susunModel } from '../resources/js/WatchlistV3/mesin/ml.js';
import { buatPasar } from '../resources/js/WatchlistV3/mesin/pasar.js';
import { ATURAN, filterIhsg, lanjutkan, simulasi } from '../resources/js/WatchlistV3/mesin/portofolio.js';
import { susunRingkasan } from '../resources/js/WatchlistV3/mesin/ringkasan.js';
import { buatTesis } from '../resources/js/WatchlistV3/mesin/tesis.js';

const [masuk, keluar, bukuLama] = process.argv.slice(2).filter(a => !a.startsWith('--')), ulang = process.argv.includes('--ulang-picks');
if (!masuk || !keluar) { console.error('Pakai: node scripts/build_watchlist_v3.mjs <folder-ekspor> <folder-hasil>'); process.exit(1); }

/** Riwayat yang ditampilkan, dan sesi pertama yang riwayatnya cukup untuk disaring. */
const JENDELA = 136, SESI_PERTAMA = 25, SESI_TESIS = 40;

for (const d of ['hari', 'tesis']) mkdirSync(join(keluar, d), { recursive: true });
const ringkasAngka = (k, v) => typeof v === 'number' && !Number.isInteger(v) ? Number(v.toPrecision(7)) : v;
const tulis = (nama, isi) => writeFileSync(join(keluar, nama + '.json.gz'), gzipSync(JSON.stringify(isi, ringkasAngka), { level: 9 }));

const semua = await bacaHarga(masuk), uni = jendela(semua, JENDELA), emiten = bacaJson(masuk, 'emiten.json'), indeks = bacaJson(masuk, 'indeks.json');
const pasar = buatPasar(uni), { days, N } = pasar, ihsg = bersihkanIndeks(indeks.ihsg, semua.days), lq45 = bersihkanIndeks(indeks.lq45, semua.days);
const saham = k => semua.e[k]?.ls, hargaAkhir = k => uni.e[k]?.c[N - 1] || null;
const { data: laporan, tolak } = susunLaporan(bacaJson(masuk, 'laporan.json'), bacaJson(masuk, 'kurs.json'), emiten, saham);

/** Buku yang rusak tidak diam-diam diganti: rekam jejaknya harus dipulihkan, atau dihitung ulang dengan sadar. */
function bacaBuku() {
  if (!bukuLama || !existsSync(bukuLama)) return null;
  const buka = f => JSON.parse(gunzipSync(readFileSync(f)));
  try { return buka(bukuLama); } catch {
    if (!ulang) { console.error('Buku Avenir Picks (buku-picks.json.gz) rusak. Pulihkan dari cadangan, atau jalankan watchlist:build-v3 --ulang-picks untuk membuat versi baru.'); process.exit(1); }
    try { return { catatan: buka(join(dirname(bukuLama), 'picks.json.gz')).catatan }; } catch { return null; }
  }
}

/* ---------- Avenir Picks: sesi baru disambung ke buku yang sudah tercatat ---------- */
const pasarPenuh = buatPasar(semua), rezim = filterIhsg(semua.days, ihsg.nilai);
const tercatat = bacaBuku(), { hitungSuspensi } = bacaJson(masuk, 'picks.json'), aturan = { ...ATURAN, hitungSuspensi, riwayatSejak: semua.days[0] }, sidik = JSON.stringify(aturan), terakhir = semua.days.at(-1);
const lama = ulang ? null : lanjutkan(tercatat, terakhir, sidik), sudahAda = lama?.titik.length || 0;
const buku = simulasi(semua, i => pasarPenuh.consensus(i, ATURAN.skorKonsensus).map(x => [x.symbol, x.net]), rezim, { lama, hitungSuspensi });
const catatanBuku = lama ? tercatat.catatan : { versi: (tercatat?.catatan.versi || 0) + 1, disusun: terakhir };
const urutan = new Map(semua.days.map((d, i) => [d, i])), nama = {};
for (const p of buku.titik.slice(sudahAda)) {
  const i = urutan.get(p.date);
  const bukti = p.plan.some(x => x.net != null) && new Map(pasarPenuh.consensus(i, ATURAN.skorKonsensus).map(x => [x.symbol, x]));
  for (const x of p.plan) if (x.net != null) { const k = bukti.get(x.symbol); x.positif = k.positive; x.peringatan = k.warnings; }
  for (const x of [...p.active, ...p.plan]) x.tek = pasarPenuh.teknikal(x.symbol, i);
}
for (const x of [...buku.orders, ...buku.titik.flatMap(p => p.plan)]) nama[x.symbol] = semua.e[x.symbol]?.n || x.symbol;
const { keadaan, ...isiBuku } = buku;
writeFileSync(join(keluar, 'buku-picks.json.gz'), gzipSync(JSON.stringify({ sidik, catatan: catatanBuku, ...buku })));
const sejak = semua.days.filter(d => d >= ATURAN.mulai), deretIndeks = x => sejak.map(d => x.nilai.get(d) ?? null);
tulis('picks', { aturan, catatan: catatanBuku, nama, ...isiBuku, indeks: { hari: sejak, ihsg: deretIndeks(ihsg), lq45: deretIndeks(lq45) } });

/* ---------- Trading dan Tesis per tanggal ---------- */
const KOLOM = ['t', 'n', 'c', 'o', 'hi', 'lo', 'chg', 'val', 'atr', 'ma5', 'ma10', 'ma20', 'ma5p', 'ma20p', 'r3', 'r5', 'trend', 'LH', 'LL', 'volr', 'volr20', 'freqr', 'lotR', 'freqTr', 'volTr10', 'bidof', 'boSlope', 'fnet5', 'turn', 'mcapT', 'clsPos', 'rng10', 'rngPct', 'dLo', 'dHi', 'gap', 'ext5'];
const tesis = buatTesis(pasar), semuaScreener = SECTIONS.flatMap(S => S.items), tanggal = [], tanggalTesis = [];
for (let i = SESI_PERTAMA; i < N; i++) {
  const u = pasar.universe(i), kons = pasar.kartu(i), pakai = new Set([...Object.values(u.hits).flatMap(x => x || []), ...kons.aktif.map(k => k.t), ...kons.cabut.map(k => k.t)]);
  const panjang = Object.fromEntries(semuaScreener.filter(F => F.hold && pasar.bisa(F)).map(F => [F.n, pasar.sinyalPanjang(F, i)]));
  for (const r of Object.values(panjang).flat()) if (u.byCode.has(r.t)) pakai.add(r.t);
  const hasil = {}, lampau = i < N - 1, sudah = lampau ? u.rows.map(r => [r.t, pasar.hasil(r.t, i)?.[0]]).filter(x => x[1] != null) : [], kelompok = sudah.filter(([t]) => pasar.net(i, t) >= KONS_MIN - 1);
  if (lampau) for (const t of pakai) hasil[t] = pasar.hasil(t, i);
  if (i >= Math.max(tesis.awal, N - SESI_TESIS)) {
    tulis(`tesis/${days[i]}`, { tanggal: days[i], daftar: pasar.consensus(i, 3).map(x => tesis.susun(x, i)).filter(Boolean) });
    tanggalTesis.push(days[i]);
  }
  tanggal.push(days[i]);
  tulis(`hari/${days[i]}`, {
    tanggal: days[i], lolos: u.rows.length, naik: u.rows.filter(r => r.chg > 0).length, tanpaVolume: !u.rows.length,
    kolom: KOLOM, baris: u.rows.filter(r => pakai.has(r.t)).map(r => KOLOM.map(k => r[k] ?? null)),
    kena: u.hits, panjang: Object.fromEntries(Object.entries(panjang).map(([n, a]) => [n, a.map(r => ({ ...Object.fromEntries(KOLOM.map(k => [k, r[k] ?? null])), sigDate: r.sigDate, age: r.age, sigPx: r.sigPx, nowPx: r.nowPx, since: r.since }))])),
    skor: Object.fromEntries([...pakai].map(t => [t, pasar.net(i, t)])), konsensus: kons, dukungan: pasar.dukungan(i), hasil: lampau ? hasil : null,
    arsip: lampau ? { n: sudah.length, naik: sudah.filter(x => x[1] > 0).length, nKons: kelompok.length, naikKons: kelompok.filter(x => x[1] > 0).length } : null,
  });
}

/* ---------- AI Screener dan Investing ---------- */
const model = susunModel(uni), ringkasan = susunRingkasan({ pasar, emiten, laporan, model });
const kunci = Object.keys(ringkasan.stocks[0]);
tulis('ai', { as_of: ringkasan.as_of, coverage: ringkasan.coverage, kolom: kunci, baris: ringkasan.stocks.map(r => kunci.map(k => r[k])), model: model && { uji: model.uji, bobot: model.bobot, sampel: model.sampel, dari: model.dari, sampai: model.sampai } });

const { periode, data: rasio } = rasioInvesting(laporan, emiten, hargaAkhir, saham), skorF = {}, kenaF = {};
for (const S of FUND_SECTIONS) for (const F of S.items) {
  const a = Object.values(rasio).filter(f => F.f(f)).sort((x, y) => y.mcap - x.mcap);
  kenaF[F.n] = { n: a.length, atas: a.slice(0, 15).map(f => f.symbol) };
  for (const f of a) skorF[f.symbol] = (skorF[f.symbol] || 0) + (S.badge === 'hindari' ? -1 : 1);
}
const dipakai = Object.keys(rasio).filter(t => skorF[t] >= 2 || Object.values(kenaF).some(k => k.atas.includes(t)));
tulis('investing', {
  as_of: days[N - 1], periode, dinilai: Object.keys(rasio).length, kena: kenaF, skor: Object.fromEntries(dipakai.map(t => [t, skorF[t] || 0])), data: Object.fromEntries(dipakai.map(t => [t, rasio[t]])),
  lolos: Object.values(rasio).filter(f => FUND_SECTIONS.some(S => S.badge !== 'hindari' && S.items.some(F => F.f(f)))).length, perlu: Object.values(rasio).filter(f => FUND_SECTIONS.some(S => S.badge === 'hindari' && S.items.some(F => F.f(f)))).length,
});

/* ---------- Ringkasan untuk halaman dan daftar kekurangan data ---------- */
const kosong = (x, a) => a.filter(d => !x.nilai.has(d)).length;
const meta = {
  as_of: days[N - 1], days, tanggal, tanggalTesis, emiten: Object.keys(uni.e).length, bidOffer: pasar.adaBidOffer, belumDihitung: semuaScreener.filter(F => !pasar.bisa(F)).map(F => F.n),
  rekam: pasar.rekamJejak(), kalibrasi: Object.fromEntries([3, 4, 5].map(k => [k, tesis.kalibrasi(k)])),
  data: {
    ihsgBulanRusak: ihsg.bulanRusak, ihsgKosong: ihsg.kosong.filter(d => d >= ATURAN.mulai), filterKosong: rezim.filter((r, i) => r === null && semua.days[i] >= ATURAN.mulai).length, lq45Kosong: kosong(lq45, sejak), sesiPicks: sejak.length,
    tanpaVolume: tanggal.filter(d => !pasar.universe(days.indexOf(d)).rows.length), sesiDilewati: bacaJson(masuk, 'sesi.json').lewati, laporanDitolak: tolak.length, tradable: Object.values(semua.e).some(e => e.ts !== e.ls),
  },
};
writeFileSync(join(keluar, 'meta.json'), JSON.stringify(meta, ringkasAngka));
console.log(`Watchlist ${meta.as_of}: ${tanggal.length} tanggal, ${meta.emiten} emiten, ${buku.selesai.length} trade selesai, ${ringkasan.stocks.length} saham di AI Screener, ${Object.keys(rasio).length} emiten di Investing.`);
