// Portofolio model Avenir Picks: breakout 55 hari + konsensus screener, dihitung ulang dari awal setiap kali data bertambah.
// Tidak melihat masa depan: sinyal penutupan hari i baru dieksekusi di pembukaan sesi i + 1.
export const ATURAN = {
  mulai: '2025-01-03', modal: 100000000, lot: 100, slot: 10, slotLemah: 2, beli: 0.0015, jual: 0.0025,
  atrStop: 1.5, atrTarget: 1.5, atrTrailing: 3, kunciModal: 1.004, puncak: 55, kaliNilai: 2.5,
  nilaiMin: 5e9, hargaMin: 100, lonjakan: 0.35, jedaLonjakan: 30, skorKonsensus: 4, skorSaatLemah: 6,
};
const A = ATURAN;

/* Deret bar per saham: hari suspensi (volume nol) dilewati supaya ATR tidak mengecil dan SL tidak merapat selama saham tidak bisa
   dijual, atau ikut dihitung bila `hitungSuspensi`. Hasil portofolio peka terhadap pilihan ini.
   Harga pembukaan yang kosong di berkas bursa dibiarkan kosong. Hari yang rentangnya tidak ada memakai penutupannya saja. */
export function susunBar(uni, hitungSuspensi = false) {
  const out = new Map();
  for (const [t, e] of Object.entries(uni.e)) {
    const pos = new Map(), hari = [], o = [], h = [], l = [], c = [], val = [];
    for (let i = 0; i < uni.days.length; i++) {
      if (!e.c[i] || !hitungSuspensi && (e.v[i] === 0 || !e.v[i] && (!e.h[i] || !e.l[i]))) continue;
      pos.set(i, hari.length); hari.push(i);
      h.push(Math.max(e.h[i] || e.c[i], e.c[i])); l.push(Math.min(e.l[i] || e.c[i], e.c[i])); c.push(e.c[i]); val.push(e.val[i]); o.push(e.o[i] || null);
    }
    const n = c.length, atr = new Array(n).fill(null), buruk = new Array(n).fill(false);
    let a = null;
    for (let i = 1; i < n; i++) {
      const tr = Math.max(h[i] - l[i], Math.abs(h[i] - c[i - 1]), Math.abs(l[i] - c[i - 1]));
      a = a == null ? tr : (a * 13 + tr) / 14;
      if (i >= 13) atr[i] = a;
      buruk[i] = Math.abs(c[i] / c[i - 1] - 1) > A.lonjakan || o[i] != null && Math.abs(o[i] / c[i - 1] - 1) > A.lonjakan;
    }
    out.set(t, { pos, hari, o, h, l, c, val, atr, buruk });
  }
  return out;
}

const rata = a => a.reduce((x, y) => x + y, 0) / a.length;
const v20 = (s, j) => { const w = s.val.slice(Math.max(0, j - 19), j + 1).filter(x => x > 0); return w.length >= 15 ? rata(w) : null; };
const barusanMelonjak = (s, j) => { for (let k = Math.max(0, j - A.jedaLonjakan); k <= j; k++) if (s.buruk[k]) return true; return false; };

/** Rasio nilai transaksi bila saham menembus puncak 55 hari pada bar j, selain itu null. */
export function breakout(s, j) {
  if (j < A.puncak || barusanMelonjak(s, j) || s.c[j] < A.hargaMin) return null;
  const now = v20(s, j), lalu = v20(s, j - 1);
  if (!(now >= A.nilaiMin) || !lalu || !(s.val[j] >= A.kaliNilai * lalu)) return null;
  if (!(s.c[j] > Math.max(...s.h.slice(j - A.puncak, j)))) return null;
  if (!(s.h[j] > s.l[j]) || (s.c[j] - s.l[j]) / (s.h[j] - s.l[j]) < 0.7) return null;
  return s.c[j] > rata(s.c.slice(j - 49, j + 1)) ? s.val[j] / lalu : null;
}

/** Filter IHSG: MA20 di atas MA50. null berarti salah satu dari 50 nilai terakhir tidak tersedia.
    Sesi paling akhir yang penutupan IHSG-nya belum masuk memakai filter sesi terakhir yang sudah punya penutupan. */
export function filterIhsg(days, nilai) {
  const x = days.map(d => nilai.get(d) ?? null);
  const ma = (i, n) => { if (i < n - 1) return null; let s = 0; for (let k = i - n + 1; k <= i; k++) { if (x[k] == null) return null; s += x[k]; } return s / n; };
  const akhir = x.findLastIndex(v => v != null);
  return days.map((_, i) => { const k = akhir < 0 ? i : Math.min(i, akhir), a = ma(k, 20), b = ma(k, 50); return a == null || b == null ? null : a > b; });
}

/** Banyaknya sesi terakhir yang keadaannya disimpan, supaya hari yang datanya disusul masih bisa dihitung ulang. */
const SIMPAN_KEADAAN = 5;

/* Harga lama yang disesuaikan ulang di database (misalnya setelah stock split) ikut mengubah harga dan jumlah posisi terbuka.
   Hanya bila hari masuk dan hari terakhir bergeser dengan rasio yang sama, jadi koreksi satu hari tidak dianggap aksi korporasi. */
function sesuaikan(s, days, p, tanggal) {
  if (!s) return;
  const i = days.findLastIndex(d => d <= tanggal);
  let j = s.hari.length - 1; while (j >= 0 && s.hari[j] > i) j--;
  const m = s.pos.get(days.indexOf(p.ent)); if (j < 0 || m === undefined || !p.tutup) return;
  const masuk = p.diTutup ? s.c[m] : s.o[m]; if (masuk == null) return;
  const r = s.c[j] / p.tutup, r0 = masuk / p.px;
  if (Math.abs(r - 1) < 0.01 || Math.abs(r / r0 - 1) > 0.01) return;
  for (const k of ['px', 'avgCost', 'stop', 'tp1', 'peak', 'tutup']) p[k] *= r;
  p.qty /= r;
}

/** Buku tercatat yang dipotong sampai sesi terakhir sebelum `terakhir`, siap dilanjutkan. null bila aturannya sudah berbeda. */
export function lanjutkan(buku, terakhir, sidik) {
  if (!buku || buku.sidik !== sidik) return null;
  const keadaan = buku.keadaan.filter(k => k.tanggal < terakhir).at(-1);
  if (!keadaan) throw new Error(`Tanggal terakhir di database (${terakhir}) lebih lama dari buku Avenir Picks. Periksa stock_prices.`);
  const sampai = a => a.filter(x => (x.date ?? x.exitDate) <= keadaan.tanggal);
  return { titik: sampai(buku.titik), orders: sampai(buku.orders), selesai: sampai(buku.selesai), keadaan, jejak: buku.keadaan.filter(k => k.tanggal <= keadaan.tanggal) };
}

/**
 * Eksekusi di hari yang harga pembukaannya tidak ada: beli di penutupan hari itu, jual di SL atau penutupan, mana yang lebih rendah. Keduanya ditandai.
 *
 * @param uni harga sejak sebelum tanggal mulai
 * @param skor (i) => [[kode, skor bersih]] saham konsensus aktif berskor minimal 4 pada sesi i
 * @param rezim keluaran filterIhsg
 * @param opsi.saring (kode, i) => boleh dibeli dari sinyal penutupan sesi i. Hanya dipakai uji (scripts/uji_pola.mjs), Avenir Picks yang tampil tidak menyaring.
 * @param opsi.dasar Map sinyal per sesi sebelum disaring, dipakai bersama oleh beberapa simulasi supaya tidak dihitung berulang
 * @param opsi.lama buku yang sudah tercatat { titik, orders, selesai, keadaan }. Bila diisi, hanya sesi sesudahnya yang dihitung.
 */
export function simulasi(uni, skor, rezim, { lama = null, hitungSuspensi = false, saring = null, dasar = new Map() } = {}) {
  const { days } = uni, bar = dasar.bar ||= susunBar(uni, hitungSuspensi), awal = days.findIndex(d => d >= A.mulai), asal = lama?.keadaan;
  const pos = new Map((asal?.pos || []).map(([t, p]) => [t, { ...p }])), orders = [...(lama?.orders || [])], selesai = [...(lama?.selesai || [])], titik = [...(lama?.titik || [])], keadaan = [...(lama?.jejak || [])];
  let { kas, serial, siklus, realisasi, biaya, puncak } = asal || { kas: A.modal, serial: 0, siklus: 0, realisasi: 0, biaya: 0, puncak: A.modal };
  const dari = asal ? days.findIndex(d => d > asal.tanggal) : awal, sebelum = asal && titik.at(-1);
  if (asal) for (const [t, p] of pos) sesuaikan(bar.get(t), days, p, asal.tanggal);
  // filter IHSG kemarin memakai yang sudah tercatat, bukan nilai yang mungkin baru diperbaiki
  const filter = i => sebelum && i === dari - 1 ? sebelum.reg : rezim[i];

  // Sinyal malam sebelumnya memakai yang sudah tercatat, jadi pembelian pagi harinya selalu cocok dengan rencana yang tampil.
  const SINYAL = new Map(asal?.sinyal ? [[dari - 1, asal.sinyal]] : []);
  const ukuran = (t, i) => { const s = bar.get(t), j = s.pos.get(i); return j === undefined ? { atr: null } : { c: s.c[j], atr: barusanMelonjak(s, j) ? null : s.atr[j] }; };
  function sinyal(i) {
    if (SINYAL.has(i)) return SINYAL.get(i);
    if (!dasar.has(i)) dasar.set(i, hitungSinyal(i));
    const out = saring ? dasar.get(i).filter(x => saring(x.t, i)) : dasar.get(i);
    SINYAL.set(i, out);
    return out;
  }
  function hitungSinyal(i) {
    const m = new Map();
    for (const [t, s] of bar) { const j = s.pos.get(i); if (j === undefined) continue; const b = breakout(s, j); if (b != null) m.set(t, { b }); }
    for (const [t, k] of skor(i)) if (bar.has(t)) m.set(t, { ...m.get(t), k });
    return [...m].map(([t, x]) => ({ t, ...x, pr: (x.b != null && x.k != null ? 3e6 : x.b != null ? 2e6 : 1e6) + (x.b || 0) * 1e3 + (x.k || 0), model: x.b != null && x.k != null ? 'Keduanya' : x.b != null ? 'Breakout 55' : 'Konsensus', ...ukuran(t, i) }))
      .sort((a, b) => b.pr - a.pr || (a.t < b.t ? -1 : 1));
  }
  const boleh = (x, normal) => normal || x.b != null || x.k >= A.skorSaatLemah;

  function jual(t, p, harga, alasan, i, umur, tanpaBuka = false) {
    const gross = p.qty * harga, fee = gross * A.jual, terima = gross - fee, modal = p.qty * p.avgCost, pnl = terima - modal;
    kas += terima; biaya += fee; realisasi += pnl;
    orders.push({ id: ++serial, cycleId: p.cyc, date: days[i], side: 'SELL', symbol: t, qty: p.qty, price: harga, gross, fee, cashFlow: terima, cost: modal, pnl, returnPct: 100 * pnl / modal, reason: alasan, entryDate: p.ent, entryPrice: p.px, avgCost: p.avgCost, stop: p.stop, target: p.tp1, age: umur, model: p.model, signalDate: p.sig, ...(tanpaBuka ? { tanpaBuka } : {}), ...(p.diTutup ? { beliDiTutup: true } : {}) });
    selesai.push({ id: p.cyc, symbol: t, entryDate: p.ent, exitDate: days[i], pnl, cost: modal, sold: p.qty, age: umur, reason: alasan, returnPct: 100 * pnl / modal, model: p.model });
    pos.delete(t);
  }
  function geser(p, s, j) {
    if (s.h[j] >= p.tp1) p.hit = true;
    p.peak = Math.max(p.peak, s.c[j]);
    if (p.hit && s.atr[j]) p.stop = Math.max(p.stop, p.peak - A.atrTrailing * s.atr[j], p.px * A.kunciModal);
  }

  for (let i = dari; i >= 0 && i < days.length; i++) {
    // 1. keluar: stop loss, trailing stop, atau aksi korporasi
    for (const [t, p] of [...pos]) {
      const s = bar.get(t), j = s.pos.get(i);
      if (j === undefined) continue;
      if (s.buruk[j]) { jual(t, p, s.c[j - 1], 'CORPORATE', i, p.k + 1); continue; }
      const kosong = s.o[j] == null;
      if (!kosong && s.o[j] <= p.stop) { jual(t, p, s.o[j], 'STOP_GAP', i, p.k + 1); continue; }
      if (s.l[j] <= p.stop) { jual(t, p, kosong ? Math.min(p.stop, s.c[j]) : p.stop, p.hit ? 'STOP_TRAIL' : 'STOP', i, p.k + 1, kosong); continue; }
      geser(p, s, j); p.k++;
    }
    // 2. masuk: sinyal kemarin, di pembukaan hari ini
    if (i > awal) {
      const normal = filter(i - 1) === true, batas = normal ? A.slot : A.slotLemah;
      const ekuitas = kas + [...pos.values()].reduce((a, p) => a + p.qty * p.avgCost, 0);
      for (const x of sinyal(i - 1)) {
        if (pos.size >= batas) break;
        if (pos.has(x.t) || !boleh(x, normal)) continue;
        const s = bar.get(x.t), j = s?.pos.get(i);
        if (j === undefined || s.buruk[j] || !x.atr) continue;
        const geserHarga = s.c[s.pos.get(i - 1)] / x.c, diTutup = s.o[j] == null, o = diTutup ? s.c[j] : s.o[j], atr = x.atr * (Math.abs(geserHarga - 1) > A.lonjakan ? geserHarga : 1), qty = Math.floor(Math.min(kas, ekuitas / A.slot) / (o * (1 + A.beli)) / A.lot) * A.lot;
        if (qty <= 0) continue;
        const gross = qty * o, fee = gross * A.beli, modal = gross + fee;
        kas -= modal; biaya += fee;
        const p = { cyc: ++siklus, qty, px: o, avgCost: modal / qty, stop: o - A.atrStop * atr, tp1: o + A.atrTarget * atr, hit: false, peak: o, k: 0, ent: days[i], sig: days[i - 1], model: x.model, ...(diTutup ? { diTutup } : {}) };
        pos.set(x.t, p);
        orders.push({ id: ++serial, cycleId: p.cyc, date: days[i], side: 'BUY', symbol: x.t, qty, price: o, gross, fee, cashFlow: -modal, cost: null, pnl: null, returnPct: null, reason: 'ENTRY', entryDate: p.ent, entryPrice: null, avgCost: null, stop: p.stop, target: p.tp1, age: null, model: p.model, signalDate: p.sig, ...(diTutup ? { tanpaBuka: true } : {}) });
        p.k = 1;
        if (diTutup) continue; // dibeli saat penutupan, jadi rentang hari itu sudah lewat
        if (s.l[j] <= p.stop) { jual(x.t, p, p.stop, 'STOP', i, 1); continue; }
        geser(p, s, j);
      }
    }
    // 3. nilai harian dan rencana sesi berikutnya
    const aktif = [];
    let nilai = 0;
    for (const [t, p] of pos) {
      const s = bar.get(t);
      let j = s.pos.get(i);
      if (j === undefined) { j = s.hari.length - 1; while (j >= 0 && s.hari[j] > i) j--; }
      p.tutup = s.c[j]; nilai += p.qty * s.c[j];
      aktif.push({ symbol: t, qty: p.qty, avgEntry: p.px, avgCost: p.avgCost, entryDate: p.ent, signalDate: p.sig, stop: p.stop, target: p.tp1, tpHit: p.hit, age: p.k, cyc: p.cyc, model: p.model, close: s.c[j], ...(p.diTutup ? { diTutup: true } : {}) });
    }
    const nav = kas + nilai, normal = rezim[i] === true, rencana = [];
    puncak = Math.max(puncak, nav);
    let sisa = (normal ? A.slot : A.slotLemah) - pos.size;
    for (const x of sinyal(i)) {
      if (sisa <= 0) break;
      if (pos.has(x.t) || !boleh(x, normal) || !x.atr) continue;
      sisa--;
      rencana.push({ symbol: x.t, last: x.c, sl: x.c - A.atrStop * x.atr, tp: x.c + A.atrTarget * x.atr, model: x.model, net: x.k ?? null });
    }
    titik.push({ date: days[i], nav, cash: kas, realized: realisasi, fees: biaya, dd: 100 * (nav / puncak - 1), reg: rezim[i], active: aktif, plan: rencana });
    if (i >= days.length - SIMPAN_KEADAAN) keadaan.push({ tanggal: days[i], kas, serial, siklus, realisasi, biaya, puncak, sinyal: sinyal(i), pos: [...pos].map(([t, p]) => [t, { ...p }]) });
  }
  return { titik, orders, selesai, keadaan: keadaan.slice(-SIMPAN_KEADAAN) };
}
