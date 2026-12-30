// Uji strategi "MACD + RSI dip" dengan modal, slot, bobot, lot, dan biaya yang sama dengan Avenir Picks. Hanya untuk uji: halaman tidak memakainya.
// Aturannya ditetapkan sebelum hasilnya dilihat: beli saat histogram MACD(12,26,9) turun 4 hari berturut-turut, RSI(2) di bawah 25, dan penutupan
// di bawah harga terendah 5 hari sebelumnya. Jual di penutupan pertama yang di atas harga tertinggi hari sebelumnya. Tanpa utang, tanpa stop loss.
import { ATURAN as A } from './portofolio.js';

export const DIP = { macd: [12, 26, 9], turun: 4, rsi: 2, rsiMaks: 25, terendah: 5, pemanasan: 60, konsensus: 3, ingat: 10 };
const HARI_SETAHUN = 245;

/** Tanda beli dan jual per bar (hanya hari yang diperdagangkan), dari keluaran susunBar. */
export function tandaDip(s) {
  const n = s.c.length, dip = new Array(n).fill(false), tanpaMacd = new Array(n).fill(false), keluar = new Array(n).fill(false), rsi = new Array(n).fill(null), hist = new Array(n).fill(null);
  const [cepat, lambat, sinyal] = DIP.macd.map(p => 2 / (p + 1));
  let a = s.c[0], b = s.c[0], g = 0, r = 0, z = 0, lompat = -Infinity;
  for (let j = 0; j < n; j++) {
    a += (s.c[j] - a) * cepat; b += (s.c[j] - b) * lambat; g += (a - b - g) * sinyal; hist[j] = a - b - g;
    if (j) { const d = s.c[j] - s.c[j - 1]; r += (Math.max(d, 0) - r) / DIP.rsi; z += (Math.max(-d, 0) - z) / DIP.rsi; rsi[j] = r + z > 0 ? 100 * r / (r + z) : 50; keluar[j] = s.c[j] > s.h[j - 1]; }
    if (s.buruk[j]) lompat = j; // dugaan aksi korporasi yang belum disetarakan, dijauhi selama sebulan lebih seperti di Avenir Picks
    if (j < DIP.pemanasan || j - lompat <= A.jedaLonjakan) continue;
    tanpaMacd[j] = rsi[j] < DIP.rsiMaks && s.c[j] < Math.min(...s.l.slice(j - DIP.terendah, j));
    let turun = tanpaMacd[j]; for (let k = 0; turun && k < DIP.turun; k++) turun = hist[j - k] < hist[j - k - 1];
    dip[j] = turun;
  }
  return { dip, tanpaMacd, keluar, rsi, hist };
}

/** Batas naik (ARA) dan turun (ARB) papan utama. ARB menjadi 15% untuk semua harga sejak 8 April 2025. Papan pemantauan khusus tidak bisa dikenali dari data. */
export function batasHarian(sebelum, tanggal) {
  const ara = sebelum <= 200 ? 0.35 : sebelum <= 5000 ? 0.25 : 0.2;
  return { ara, arb: tanggal >= '2025-04-08' ? 0.15 : ara };
}
const TOLERANSI = 0.01;
const mentokNaik = (s, j, harga, tgl) => j > 0 && harga / s.c[j - 1] - 1 >= batasHarian(s.c[j - 1], tgl).ara - TOLERANSI || s.h[j] === s.l[j] && j > 0 && s.c[j] > s.c[j - 1];
const mentokTurun = (s, j, harga, tgl) => j > 0 && 1 - harga / s.c[j - 1] >= batasHarian(s.c[j - 1], tgl).arb - TOLERANSI || s.h[j] === s.l[j] && j > 0 && s.c[j] < s.c[j - 1];

/**
 * @param bar keluaran susunBar @param tanda Map kode ke tandaDip @param sinyal (i) => [kode, ...] urut prioritas pada penutupan sesi i
 * @param opsi.awal indeks sesi pertama @param opsi.besok beli dan jual di pembukaan sesi berikutnya, bukan di penutupan hari sinyal
 */
export function simulasiDip(days, bar, tanda, sinyal, { awal, besok = false }) {
  const pos = new Map(), selesai = [], nav = [], isi = [];
  let kas = A.modal, beli = 0, tanpaBuka = 0, gagalBeli = 0, gagalJual = 0, tunggu = [];
  const barTerakhir = (s, i) => { let j = s.pos.get(i); if (j === undefined) { let x = i; while (x >= 0 && s.pos.get(x) === undefined) x--; j = s.pos.get(x); } return j; };
  const jual = (t, p, harga, i, sebab) => { const terima = p.qty * harga * (1 - A.jual); kas += terima; selesai.push({ t, masuk: p.ent, keluar: days[i], ret: terima / p.modal - 1, pnl: terima - p.modal, sesi: i - p.i, sebab }); pos.delete(t); };
  const masuk = (t, harga, i, ekuitas) => {
    const qty = Math.floor(Math.min(kas, ekuitas / A.slot) / (harga * (1 + A.beli)) / A.lot) * A.lot; if (qty <= 0) return;
    const modal = qty * harga * (1 + A.beli); kas -= modal; pos.set(t, { qty, modal, ent: days[i], i }); beli++;
  };
  const nilai = i => [...pos].reduce((a, [t, p]) => { const s = bar.get(t); return a + p.qty * s.c[barTerakhir(s, i)]; }, 0);
  const eksekusi = (s, j) => { if (s.o[j] == null) { tanpaBuka++; return s.c[j]; } return s.o[j]; };

  for (let i = awal; i < days.length; i++) {
    for (const [t, p] of [...pos]) {
      const s = bar.get(t), j = s.pos.get(i); if (j === undefined || p.i === i) continue;
      if (s.buruk[j]) { jual(t, p, s.c[j - 1], i, 'aksi korporasi'); continue; }
      if (besok) {
        if (p.jual) { const h = eksekusi(s, j); if (mentokTurun(s, j, h, days[i])) { gagalJual++; continue; } jual(t, p, h, i, 'aturan'); } else if (tanda.get(t).keluar[j]) p.jual = true;
      } else if (tanda.get(t).keluar[j]) jual(t, p, s.c[j], i, 'aturan');
    }
    const calon = besok ? tunggu : sinyal(i), ekuitas = kas + nilai(besok ? Math.max(awal, i - 1) : i);
    for (const t of calon) {
      if (pos.size >= A.slot) break;
      const s = bar.get(t), j = s.pos.get(i); if (pos.has(t) || j === undefined || s.buruk[j]) continue;
      const h = besok ? eksekusi(s, j) : s.c[j]; if (mentokNaik(s, j, h, days[i])) { gagalBeli++; continue; }
      masuk(t, h, i, ekuitas);
      if (besok && pos.has(t) && tanda.get(t).keluar[j]) pos.get(t).jual = true;
    }
    if (besok) tunggu = sinyal(i);
    const x = nilai(i); nav.push(kas + x); isi.push(x / (kas + x));
  }
  return { nav, isi, selesai, beli, tanpaBuka, gagalBeli, gagalJual, posisi: pos.size };
}

const bulat = (x, d = 2) => x == null || !Number.isFinite(x) ? null : +x.toFixed(d), rata = a => a.length ? a.reduce((x, y) => x + y, 0) / a.length : null;
export const median = a => { const v = [...a].sort((x, y) => x - y), m = v.length >> 1; return !v.length ? null : v.length % 2 ? v[m] : (v[m - 1] + v[m]) / 2; };

/** Ukuran hasil dari nilai harian. Sharpe tanpa mengurangi bunga bebas risiko. */
export function ukur(hari, nav, modal = A.modal) {
  const bagian = (dari, sampai) => {
    const k = hari.map((d, i) => i).filter(i => hari[i] >= dari && hari[i] <= sampai && nav[i] != null); if (!k.length) return null;
    const mula = k[0] ? nav.slice(0, k[0]).findLast(x => x != null) ?? modal : modal, n = [mula, ...k.map(i => nav[i])], r = n.slice(1).map((x, i) => x / n[i] - 1), mu = rata(r), sd = Math.sqrt(r.reduce((a, x) => a + (x - mu) ** 2, 0) / Math.max(1, r.length - 1));
    let puncak = mula, dd = 0; for (const x of n) { puncak = Math.max(puncak, x); dd = Math.min(dd, x / puncak - 1); }
    const total = n.at(-1) / mula, tahun = Math.max(1 / 365.25, (Date.parse(hari[k.at(-1)]) - Date.parse(hari[k[0]])) / 864e5 / 365.25);
    return { returnPersen: bulat(100 * (total - 1)), cagrPersen: tahun >= 0.9 ? bulat(100 * (total ** (1 / tahun) - 1)) : null, drawdownPersen: bulat(100 * dd), sharpe: sd ? bulat(mu / sd * Math.sqrt(HARI_SETAHUN)) : null };
  };
  const setahun = th => { const x = bagian(`${th}-01-01`, `${th}-12-31`); if (x) delete x.cagrPersen; return x; };
  return { ...bagian('0', '9'), th2025: setahun(2025), th2026: setahun(2026) };
}

/** @param T [{ t, ret, pnl, sesi, masuk }] trade yang sudah ditutup. Return tiap trade sudah bersih biaya. */
export function ukurTrade(T) {
  const untung = T.filter(x => x.pnl > 0), rugi = T.filter(x => x.pnl <= 0), per = {}; for (const x of T) per[x.t] = (per[x.t] || 0) + x.pnl;
  const urut = Object.entries(per).sort((a, b) => b[1] - a[1]), tulis = a => a.map(([t, v]) => `${t} ${bulat(v / 1e6, 1)}`).join(', ');
  return {
    trade: T.length, winRatePersen: T.length ? bulat(100 * untung.length / T.length, 1) : null, rataTradePersen: bulat(100 * rata(T.map(x => x.ret))), medianTradePersen: bulat(100 * median(T.map(x => x.ret))), rataUntungPersen: bulat(100 * rata(untung.map(x => x.ret))), rataRugiPersen: bulat(100 * rata(rugi.map(x => x.ret))),
    terburukPersen: T.length ? bulat(100 * Math.min(...T.map(x => x.ret))) : null, rataSesi: bulat(rata(T.map(x => x.sesi)), 1), penyumbangJt: tulis(urut.slice(0, 5)), perugiJt: tulis(urut.slice(-3).reverse()),
  };
}

/** Nilai portofolio tiap akhir pekan bursa dalam juta rupiah. */
export function mingguan(hari, nav) {
  const minggu = d => Math.floor((Date.parse(d) / 864e5 + 3) / 7), out = [];
  hari.forEach((d, i) => { if ((i === hari.length - 1 || minggu(hari[i + 1]) !== minggu(d)) && nav[i] != null) out.push([d, bulat(nav[i] / 1e6, 1)]); });
  return out;
}
