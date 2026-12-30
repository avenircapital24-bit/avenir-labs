/**
 * Uji Avenir Picks kalau pola Terminal ikut menyaring, sejak awal 2025. Dijalankan `php artisan watchlist:uji-pola`. Avenir Picks yang tampil tidak berubah.
 *   node scripts/uji_pola.mjs <folder-ekspor> <berkas-hasil.json> <pola.json.gz> [picks.json.gz]
 * Aturan masuk, keluar, slot, lot, biaya, dan suspensi sama persis dengan Avenir Picks. Yang berbeda hanya saham mana yang boleh dibeli.
 * Polanya hanya yang sudah tembus dan belum berakhir pada penutupan hari sinyal. Triple Bottom tidak dianggap pola naik karena sering salah dikenali.
 * Semua varian ditetapkan di sini sebelum hasilnya dilihat. Yang utama hanya satu, sisanya pembanding.
 */
import { readFileSync, writeFileSync } from 'node:fs';
import { gunzipSync } from 'node:zlib';
import { bacaHarga, bacaJson, bersihkanIndeks } from '../resources/js/WatchlistV3/mesin/bahan.js';
import { mingguan, ukur, ukurTrade } from '../resources/js/WatchlistV3/mesin/dip.js';
import { buatPasar } from '../resources/js/WatchlistV3/mesin/pasar.js';
import { berjalan } from '../resources/js/WatchlistV3/mesin/pola.js';
import { ATURAN, filterIhsg, simulasi } from '../resources/js/WatchlistV3/mesin/portofolio.js';

const [masuk, keluar, berkasPola, berkasPicks] = process.argv.slice(2), ACAK = 200, TIDAK_DIPAKAI = ['tbottom'];
const buka = f => JSON.parse(gunzipSync(readFileSync(f))), pola = buka(berkasPola);
const uni = await bacaHarga(masuk), { days } = uni, ihsg = bersihkanIndeks(bacaJson(masuk, 'indeks.json').ihsg, days), rezim = filterIhsg(days, ihsg.nilai), { hitungSuspensi } = bacaJson(masuk, 'picks.json');
const pasar = buatPasar(uni, { simpan: 20 }), skor = i => pasar.consensus(i, ATURAN.skorKonsensus).map(x => [x.symbol, x.net]), dasar = new Map();
const hari = days.filter(d => d >= ATURAN.mulai), awal = days.indexOf(hari[0]);

const arahPola = new Map(), arah = (t, i) => { const k = t + i; if (!arahPola.has(k)) { const a = berjalan(pola, t, days[i]).filter(p => !TIDAK_DIPAKAI.includes(p.p)).map(p => pola.jenis[p.p].arah); arahPola.set(k, { naik: a.includes(1), turun: a.includes(-1) }); } return arahPola.get(k); };
const VARIAN = {
  sekarang: ['Aturan Avenir Picks sekarang, tanpa pola', null],
  utama: ['Hanya beli saham yang pola naiknya masih berjalan di Terminal', (t, i) => arah(t, i).naik],
  tolakTurun: ['Aturan sekarang, tapi saham yang pola turunnya masih berjalan dilewati', (t, i) => !arah(t, i).turun],
};
const jalankan = saring => simulasi(uni, skor, rezim, { hitungSuspensi, saring, dasar }), hasil = {}, rapikan = b => b.selesai.map(x => ({ t: x.symbol, ret: x.returnPct / 100, pnl: x.pnl, sesi: x.age, masuk: x.entryDate }));
for (const [nama, [ket, saring]] of Object.entries(VARIAN)) {
  const b = jalankan(saring), nav = b.titik.map(x => x.nav); let sinyal = 0, lolos = 0;
  for (let i = awal; i < days.length; i++) for (const x of dasar.get(i) || []) { sinyal++; if (!saring || saring(x.t, i)) lolos++; }
  hasil[nama] = { ket, ...ukur(hari, nav), ...ukurTrade(rapikan(b)), sinyal, sinyalLolos: lolos, posisiTerbuka: b.titik.at(-1).active.length, rataDanaTerpakaiPersen: +(100 * b.titik.reduce((a, x) => a + 1 - x.cash / x.nav, 0) / b.titik.length).toFixed(1), beli: b.orders.filter(o => o.side === 'BUY').length, mingguan: mingguan(hari, nav) };
}

/* Pembanding undian: tiap hari jumlah saham yang lolos sama dengan varian itu, tapi sahamnya diundi dari sinyal hari yang sama. */
let benih = 20250103; const undi = () => (benih = (benih * 16807) % 2147483647) / 2147483647, p = (v, q) => { const a = v.toSorted((x, y) => x - y); return +a[Math.min(a.length - 1, Math.floor(q * a.length))].toFixed(2); };
for (const nama of ['utama', 'tolakTurun']) {
  const lolos = VARIAN[nama][1], total = [];
  for (let n = 0; n < ACAK; n++) {
    const pilih = new Map(), saring = (t, i) => { if (!pilih.has(i)) { const a = dasar.get(i).map(x => x.t), k = a.filter(x => lolos(x, i)).length; for (let x = 0; x < k; x++) { const y = x + Math.floor(undi() * (a.length - x)); [a[x], a[y]] = [a[y], a[x]]; } pilih.set(i, new Set(a.slice(0, k))); } return pilih.get(i).has(t); };
    total.push(100 * (jalankan(saring).titik.at(-1).nav / ATURAN.modal - 1));
  }
  hasil[`acak-${nama}`] = { ket: `${ACAK} undian dengan jumlah saham lolos per hari yang sama`, p5: p(total, 0.05), median: p(total, 0.5), p95: p(total, 0.95), lebihBaikDariPersen: +(100 * total.filter(x => x < hasil[nama].returnPersen).length / ACAK).toFixed(1) };
}

const awalIhsg = ihsg.nilai.get(hari.find(d => ihsg.nilai.has(d))), nIhsg = hari.map(d => ihsg.nilai.has(d) ? ATURAN.modal * ihsg.nilai.get(d) / awalIhsg : null);
hasil.ihsg = { ket: 'IHSG dibeli di penutupan sesi pertama lalu didiamkan', ...ukur(hari, nIhsg), mingguan: mingguan(hari, nIhsg) };
if (berkasPicks) { const a = buka(berkasPicks).titik.at(-1); hasil.tampil = { ket: 'Avenir Picks yang tampil di halaman, untuk mencocokkan varian sekarang', sampai: a.date, returnPersen: +(100 * (a.nav / ATURAN.modal - 1)).toFixed(2) }; }
hasil.keterangan = { dari: hari[0], sampai: hari.at(-1), sesi: hari.length, polaPer: pola.terakhir, tidakDipakai: TIDAK_DIPAKAI, detikNode: Math.round(performance.now() / 100) / 10, memoriNodeMb: Math.round(process.resourceUsage().maxRSS / 1024) };
writeFileSync(keluar, JSON.stringify(hasil));
console.log(`Uji pola ${hari[0]} sampai ${hari.at(-1)}: sekarang ${hasil.sekarang.returnPersen}%, dengan pola ${hasil.utama.returnPersen}%.`);
