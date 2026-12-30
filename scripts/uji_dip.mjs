/**
 * Uji strategi MACD + RSI dip untuk Avenir Picks, sejak sesi pertama 2025. Dijalankan `php artisan watchlist:uji-dip`.
 *   node scripts/uji_dip.mjs <folder-ekspor> <berkas-hasil.json> [picks.json.gz]
 * Semua varian dan urutan prioritasnya ditetapkan di sini sebelum hasilnya dilihat. Yang utama hanya satu, sisanya pembanding.
 */
import { readFileSync, writeFileSync } from 'node:fs';
import { gunzipSync } from 'node:zlib';
import { bacaHarga, bacaJson, bersihkanIndeks, setarakan } from '../resources/js/WatchlistV3/mesin/bahan.js';
import { DIP, median, mingguan, simulasiDip, tandaDip, ukur, ukurTrade } from '../resources/js/WatchlistV3/mesin/dip.js';
import { buatPasar } from '../resources/js/WatchlistV3/mesin/pasar.js';
import { ATURAN, susunBar } from '../resources/js/WatchlistV3/mesin/portofolio.js';

const [masuk, keluar, berkasPicks] = process.argv.slice(2), MULAI = '2025-01-01', ACAK = 300;
const uni = setarakan(await bacaHarga(masuk), bacaJson(masuk, 'faktor.json')), { days } = uni, awal = days.findIndex(d => d >= MULAI);
if (awal < DIP.pemanasan) { console.error(`Riwayat sebelum 2025 hanya ${awal} sesi, belum cukup untuk menghitung sinyal.`); process.exit(1); }
const pasar = buatPasar(uni, { simpan: 20 }), bar = susunBar(uni), tanda = new Map([...bar].map(([t, s]) => [t, tandaDip(s)]));
const hari = days.slice(awal);

/* Per sesi: saham likuid (saringan tab Trading) dan skor konsensus tertinggi dalam sepuluh sesi terakhir, termasuk sesi itu. */
const kons = [], likuid = [], KANDIDAT = [];
for (let i = Math.max(25, awal - DIP.ingat); i < days.length; i++) {
  kons[i] = new Map(pasar.consensus(i, DIP.konsensus).map(x => [x.symbol, x.net]));
  if (i < awal) continue;
  likuid[i] = new Set(pasar.dayRows(i).map(r => r.t));
  const skor = new Map(); for (let k = i - DIP.ingat + 1; k <= i; k++) for (const [t, n] of kons[k] || []) skor.set(t, Math.max(n, skor.get(t) || 0));
  KANDIDAT[i] = new Map([...skor].filter(([t]) => likuid[i].has(t) && bar.get(t)?.pos.get(i) >= DIP.pemanasan));
}
/** Prioritas kalau sinyalnya lebih banyak dari slot: skor konsensus tertinggi, lalu RSI(2) terendah. */
const urut = (i, a, skor) => a.sort((x, y) => (skor(y) - skor(x)) || tanda.get(x).rsi[bar.get(x).pos.get(i)] - tanda.get(y).rsi[bar.get(y).pos.get(i)] || (x < y ? -1 : 1));
const kena = (i, a, jenis) => [...a].filter(t => { const j = bar.get(t)?.pos.get(i); return j !== undefined && tanda.get(t)[jenis][j]; });
const cari = (semesta, jenis) => { const simpan = []; return i => simpan[i] ??= urut(i, kena(i, semesta(i), jenis), t => KANDIDAT[i].get(t) || 0); };
const konsensus10 = i => KANDIDAT[i].keys(), konsensusHariIni = i => [...kons[i].keys()].filter(t => KANDIDAT[i].has(t));

const VARIAN = {
  utama: ['Dip pada saham yang konsensusnya +3 ke atas dalam 10 sesi terakhir, beli dan jual di penutupan', cari(konsensus10, 'dip')],
  besok: ['Sama dengan utama, tapi beli dan jual di pembukaan sesi berikutnya', cari(konsensus10, 'dip'), true],
  hariSama: ['Konsensus +3 di hari yang sama dengan dip', cari(konsensusHariIni, 'dip')],
  tanpaMacd: ['Sama dengan utama, tanpa syarat MACD', cari(konsensus10, 'tanpaMacd')],
  semuaLikuid: ['Dip di semua saham likuid, tanpa konsensus', cari(i => likuid[i], 'dip')],
};
const hasil = {};
for (const [nama, [ket, sinyal, besok]] of Object.entries(VARIAN)) {
  const h = simulasiDip(days, bar, tanda, sinyal, { awal, besok }), jumlah = hari.reduce((a, _, k) => a + sinyal(awal + k).length, 0);
  hasil[nama] = {
    ket, ...ukur(hari, h.nav), ...ukurTrade(h.selesai), sinyal: jumlah, posisiTerbuka: h.posisi, rataDanaTerpakaiPersen: +(100 * h.isi.reduce((a, x) => a + x, 0) / h.isi.length).toFixed(1), hariAdaPosisiPersen: +(100 * h.isi.filter(x => x > 0).length / h.isi.length).toFixed(1),
    ...(besok ? { eksekusiTanpaHargaPembukaan: h.tanpaBuka } : {}), batalBeliKarenaAra: h.gagalBeli, tundaJualKarenaArb: h.gagalJual, ditutupAksiKorporasi: h.selesai.filter(x => x.sebab !== 'aturan').length, mingguan: mingguan(hari, h.nav),
  };
}

/* Masuk acak: di hari yang sama dengan jumlah sinyal utama yang sama, tapi sahamnya diundi dari semesta konsensus yang sama. Cara jualnya sama. */
let benih = 20250102; const undi = () => (benih = (benih * 16807) % 2147483647) / 2147483647, acak = [];
for (let n = 0; n < ACAK; n++) {
  const pilih = i => { const a = [...KANDIDAT[i].keys()], k = Math.min(a.length, VARIAN.utama[1](i).length); for (let x = 0; x < k; x++) { const y = x + Math.floor(undi() * (a.length - x)); [a[x], a[y]] = [a[y], a[x]]; } return a.slice(0, k); };
  const h = simulasiDip(days, bar, tanda, pilih, { awal }), T = h.selesai.map(x => x.ret); acak.push({ total: 100 * (h.nav.at(-1) / ATURAN.modal - 1), trade: T.length ? 100 * T.reduce((a, x) => a + x, 0) / T.length : 0, menang: T.length ? 100 * T.filter(x => x > 0).length / T.length : 0 });
}
const p = (k, q) => { const v = acak.map(x => x[k]).sort((a, b) => a - b); return +v[Math.min(v.length - 1, Math.floor(q * v.length))].toFixed(2); }, U = hasil.utama;
hasil.acak = { ket: `${ACAK} undian: hari dan jumlah sinyal sama dengan utama, sahamnya acak dari semesta konsensus yang sama`, medianReturnPersen: p('total', 0.5), p5: p('total', 0.05), p95: p('total', 0.95), medianRataTradePersen: p('trade', 0.5), medianWinRatePersen: p('menang', 0.5), utamaLebihBaikDariPersen: +(100 * acak.filter(x => x.total < U.returnPersen).length / ACAK).toFixed(1), utamaPerTradeLebihBaikDariPersen: +(100 * acak.filter(x => x.trade < U.rataTradePersen).length / ACAK).toFixed(1) };

/* Pembanding yang sudah ada. IHSG dimulai dari penutupan sesi pertama, sama seperti Avenir Picks dan strateginya. IHSG tidak menghitung dividen, sama seperti strateginya. */
const ix = bersihkanIndeks(bacaJson(masuk, 'indeks.json').ihsg, days), dasar = ix.nilai.get(hari.find(d => ix.nilai.has(d))), nIhsg = hari.map(d => ix.nilai.has(d) ? ATURAN.modal * ix.nilai.get(d) / dasar : null);
hasil.ihsg = { ket: 'IHSG dibeli di awal lalu didiamkan', ...ukur(hari, nIhsg), sesiKosong: nIhsg.filter(x => x == null).length, mingguan: mingguan(hari, nIhsg) };
if (berkasPicks) {
  const P = JSON.parse(gunzipSync(readFileSync(berkasPicks))), n = new Map(P.titik.map(x => [x.date, x.nav])), nav = hari.map(d => n.get(d) ?? null), akhir = P.titik.at(-1).date;
  hasil.picks = { ket: 'Avenir Picks yang tampil sekarang', sampai: akhir, ...ukur(hari, nav), ...ukurTrade(P.selesai.map(x => ({ t: x.symbol, ret: x.returnPct / 100, pnl: x.pnl, sesi: x.age, masuk: x.entryDate }))), posisiTerbuka: P.titik.at(-1).active.length, rataDanaTerpakaiPersen: +(100 * P.titik.reduce((a, x) => a + 1 - x.cash / x.nav, 0) / P.titik.length).toFixed(1), mingguan: mingguan(hari, nav) };
}
hasil.keterangan = { dari: hari[0], sampai: hari.at(-1), sesi: hari.length, riwayatSejak: days[0], aturan: DIP, modal: ATURAN.modal, slot: ATURAN.slot, biayaBeli: ATURAN.beli, biayaJual: ATURAN.jual, rataSemestaKonsensus: median(hari.map((_, k) => KANDIDAT[awal + k].size)), detikNode: Math.round(performance.now() / 100) / 10, memoriNodeMb: Math.round(process.resourceUsage().maxRSS / 1024) };
writeFileSync(keluar, JSON.stringify(hasil));
console.log(`Uji dip ${hari[0]} sampai ${hari.at(-1)}: ${U.trade} trade.`);
