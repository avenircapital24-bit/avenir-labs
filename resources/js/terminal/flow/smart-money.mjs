/**
 * Hitungan kartu Avenir Smart Money. Dasarnya PRD Avenir Smart Money v4.3 bab 5 sampai 10 dan pembaruan v4.4.
 * Kelompok big money per hari datang dari server (AvenirTerminalFlowService::kelompok). Berkas ini tidak
 * menyentuh layar, jadi bisa diuji langsung dengan node.
 *
 * Satuan: nilai dalam rupiah, volume dalam lot. BP dan LPM dalam bagian ADV20 (0,1 = 10% ADV).
 */
import { median } from './hitung.mjs';

const jumlah = a => a.reduce((s, x) => s + x, 0);

/** Kemiringan 5 sesi dibagi simpangan baku perubahan harian 60 sesi terakhir. */
export function arahSeri(s, k = 5) {
  const n = s.length;
  if (n < 7) return 'datar';
  const d = [];
  for (let i = Math.max(1, n - 60); i < n; i++) d.push(s[i] - s[i - 1]);
  const m = jumlah(d) / d.length, sd = Math.sqrt(d.reduce((a, x) => a + (x - m) ** 2, 0) / Math.max(1, d.length - 1));
  const z = sd > 0 ? (s[n - 1] - s[n - 1 - k]) / (sd * Math.sqrt(k)) : 0;
  return z >= 0.5 ? 'naik' : z <= -0.5 ? 'turun' : 'datar';
}

/** Batas robust terhadap kebiasaan 60 sesi sebelumnya; sebelum ada 10 sesi dipakai setengah ADV. */
function batasi(lalu, x) {
  const w = lalu.slice(-60);
  let lo = -0.5, hi = 0.5;
  if (w.length >= 10) { const m = median(w), r = 4 * Math.max(1.4826 * median(w.map(v => Math.abs(v - m))), 0.05); lo = m - r; hi = m + r; }
  lalu.push(x);
  return Math.min(hi, Math.max(lo, x));
}

/** LPM, intensitas, inventory, average cost, dan waktu keluar per sesi (PRD bab 5 sampai 7). */
export function deretLpm(grup, P) {
  const iP = new Map(P.d.map((d, i) => [d, i])), adv = [], advLot = [];
  let sv = 0, sl = 0;
  for (let i = 0; i < P.d.length; i++) {
    sv += P.val[i]; sl += P.vol[i];
    if (i >= 20) { sv -= P.val[i - 20]; sl -= P.vol[i - 20]; }
    const n = Math.min(20, i + 1); adv.push(sv / n); advLot.push(sl / n);
  }

  // Riwayat broker yang bolong lebih dari 20 sesi bursa: seri dimulai ulang dari segmen terakhir (PRD 3.2).
  const isi = grup.filter(g => iP.has(g.d));
  let mulai = 0, putus = null, celah = [];
  for (let q = 1; q < isi.length; q++) {
    const a = iP.get(isi[q - 1].d), b = iP.get(isi[q].d);
    if (b - a > 20) { mulai = q; putus = { dari: isi[q - 1].d, sampai: isi[q].d }; celah = []; }
    else if (b - a > 5) celah.push({ dari: P.d[a + 1], sampai: P.d[b - 1], sesi: b - a - 1 });
  }

  const R = [], lalu = [], laluW = [], a10 = 2 / 11;
  let cum = 0, lpm = null, inv = 0, cost = null;
  for (const g of isi.slice(mulai)) {
    const i = iP.get(g.d);
    if (!(adv[i] > 0)) continue;
    const mentah = g.n / adv[i], bp = batasi(lalu, mentah), mentahW = g.w / adv[i], bpw = batasi(laluW, mentahW);
    cum += bpw; lpm = lpm == null ? cum : lpm + a10 * (cum - lpm);
    const vwap = P.vol[i] > 0 ? P.val[i] / (P.vol[i] * 100) : P.c[i], na = mentah !== 0 ? g.na * (bp / mentah) : 0;
    if (na > 0) { cost = cost == null || inv <= 0 ? vwap : (cost * inv + vwap * na) / (inv + na); inv += na; } else inv = Math.max(0, inv + na);
    if (inv < 0.005 * advLot[i]) { inv = 0; cost = null; }
    const porsi = g.gk > 0 ? g.n / g.gk : 0;
    R.push({ d: g.d, i, g, bp, lpm, dipotong: bpw !== mentahW, inv, cost, adv: adv[i], advLot: advLot[i], pindah: g.pl,
      // arah hari: net >= 10% nilai kotor kelompok atau >= 10% ADV
      hari: g.gk <= 0 ? 'diam' : (porsi >= 0.1 || mentah >= 0.1) && g.n > 0 ? 'beli' : (porsi <= -0.1 || mentah <= -0.1) && g.n < 0 ? 'jual' : 'seimbang',
      dte: { cepat: inv / (advLot[i] * 0.3), dasar: inv / (advLot[i] * 0.2), lambat: inv / (advLot[i] * 0.1) } });
  }

  const n = R.length;
  R.forEach((r, t) => {
    r.datar = r.datar ?? false; r.kondisi = null;
    if (t >= 19) {
      const c = R.slice(Math.max(0, t - 29), t + 1).map(x => P.c[x.i]), mx = Math.max(...c), mn = Math.min(...c);
      r.ubah30 = c[c.length - 1] / c[0] - 1;
      r.kondisi = (mx - mn) / (jumlah(c) / c.length) <= 0.15 && Math.abs(r.ubah30) <= 0.05 ? 'sideways' : r.ubah30 > 0 ? 'naik' : 'turun';
      if (r.kondisi === 'sideways') for (let q = Math.max(0, t - 29); q <= t; q++) R[q].datar = true;
    }
    const w = R.slice(Math.max(0, t - 60), t).map(x => x.g.gk).filter(x => x > 0), m = w.length >= 10 ? median(w) : null;
    r.intensitas = m ? r.g.gk / m : null;
    const l = R[t - 5];
    r.trenDte = !l ? 'datar' : r.dte.dasar > l.dte.dasar * 1.05 + 0.2 ? 'naik' : r.dte.dasar < l.dte.dasar * 0.95 - 0.2 ? 'turun' : 'datar';
    r.trenInv = !l ? 'datar' : r.inv > l.inv * 1.03 + 50 ? 'naik' : r.inv < l.inv * 0.97 - 50 ? 'turun' : 'datar';
    r.dteLalu = l ? l.dte.dasar : null;
    r.net20 = jumlah(R.slice(Math.max(0, t - 19), t + 1).map(x => x.g.n));
  });
  return { R, putus, celah, n };
}

/** Bar mana yang diarsir sideways. Hari tanpa data broker (null) ikut hanya kalau sesi sebelum dan sesudahnya sideways, supaya arsirannya tidak terbelah. */
export function arsirSideways(R) {
  const searah = a => { let v = false; return a.map(r => (r ? (v = !!r.datar) : v)); }, kiri = searah(R), kanan = searah([...R].reverse()).reverse();
  return R.map((r, k) => kiri[k] && kanan[k]);
}

/** MA20/60 dan swing teori Dow (PRD bab 8). Swing baru dipakai setelah terkonfirmasi, jadi tidak melihat ke depan. */
export function konteksHarga(P) {
  const n = P.c.length;
  const ma = k => { let s = 0; return P.c.map((c, i) => { s += c; if (i >= k) s -= P.c[i - k]; return i >= k - 1 ? s / k : null; }); };
  const tr = P.c.map((c, i) => (i ? Math.max(P.h[i] - P.l[i], Math.abs(P.h[i] - P.c[i - 1]), Math.abs(P.l[i] - P.c[i - 1])) / P.c[i - 1] : (P.h[i] - P.l[i]) / c));
  const swing = []; let s = 0, naik = true, e = 0;
  for (let i = 0; i < n; i++) {
    s += tr[i]; if (i >= 20) s -= tr[i - 20];
    if (!i) continue;
    const th = Math.max(0.04, 2.5 * ((i >= 19 ? s / 20 : 0) || 0.02));
    if (naik ? P.c[i] >= P.c[e] : P.c[i] <= P.c[e]) e = i;
    else if (naik ? P.c[i] <= P.c[e] * (1 - th) : P.c[i] >= P.c[e] * (1 + th)) { swing.push({ i: e, p: P.c[e], t: naik ? 'H' : 'L', pasti: i }); naik = !naik; e = i; }
  }
  let H = null, L = null;
  for (const v of swing) {
    if (v.t === 'H') { v.label = H == null ? 'H' : v.p > H ? 'HH' : 'LH'; H = v.p; } else { v.label = L == null ? 'L' : v.p > L ? 'HL' : 'LL'; L = v.p; }
  }
  return { ma20: ma(20), ma60: ma(60), swing };
}

function struktur(K, i, c) {
  let H = null, L = null;
  for (let q = K.swing.length - 1; q >= 0 && (!H || !L); q--) { const v = K.swing[q]; if (v.pasti > i) continue; if (v.t === 'H') H ??= v; else L ??= v; }
  let st = H?.label === 'HH' && L?.label === 'HL' ? 'naik' : H?.label === 'LH' && L?.label === 'LL' ? 'turun' : 'campur';
  if (st === 'naik' && c < L.p) st = 'patah-naik';
  if (st === 'turun' && c > H.p) st = 'patah-turun';
  return { st, H, L };
}

export const FASE = {
  akumulasi: ['#22c98d', 'Akumulasi'], reakumulasi: ['#8be0b8', 'Re-akumulasi'], markup: ['#4d9fff', 'Markup'],
  distribusi: ['#ff9f43', 'Distribusi'], redistribusi: ['#ff7a8a', 'Re-distribusi'], markdown: ['#ff5c72', 'Markdown'], netral: ['#5b606b', 'Transisi'],
};

/** Fase Wyckoff per sesi (PRD bab 9). Fase mentah baru berlaku setelah sama 5 sesi berturut-turut. */
export function fase(R, P, K) {
  const lpm = R.map(r => r.lpm);
  R.forEach((r, t) => {
    const i = r.i, c = P.c[i], m20 = K.ma20[i], m60 = K.ma60[i], ma = m20 != null && m60 != null;
    const c60 = P.c.slice(Math.max(0, i - 59), i + 1), r40 = i >= 40 ? c / P.c[i - 40] - 1 : 0, S = struktur(K, i, c);
    r.trenMA = !ma ? 'transisi' : c > m20 && m20 > m60 ? 'naik' : c < m20 && m20 < m60 ? 'turun' : 'transisi';
    r.arah = t >= 6 ? arahSeri(lpm.slice(0, t + 1)) : 'datar';
    const w5 = R.slice(Math.max(0, t - 4), t + 1), kuat = h => w5.filter(x => x.hari === h && (x.intensitas || 0) >= 1.5).length >= 2;
    r.net5 = jumlah(w5.map(x => x.bp));
    r.beliKuat = r.net5 >= 0.1 && kuat('beli');
    const jual = (r.net5 <= -0.1 && kuat('jual')) || r.arah === 'turun', beli = r.beliKuat || r.arah === 'naik', sw = r.kondisi === 'sideways';
    const reli = (c / Math.min(...c60) - 1 >= 0.2 || r40 >= 0.15) && ((ma && m20 > m60) || S.st === 'naik');
    const jatuh = 1 - c / Math.max(...c60) >= 0.2 || r40 <= -0.15 || (ma && m20 < m60 && c < m60);
    r.mentah = reli && jual ? 'distribusi'
      : (jatuh || (sw && m60 != null && c <= m60 * 1.05)) && beli ? 'akumulasi'
      : sw && ma && m20 >= m60 && beli ? 'reakumulasi'
      : sw && ma && m20 < m60 && jual ? 'redistribusi'
      : r.trenMA === 'naik' && S.st !== 'turun' && S.st !== 'patah-naik' ? 'markup'
      : r.trenMA === 'turun' && S.st !== 'naik' && S.st !== 'patah-turun' ? 'markdown' : 'netral';
    r.fase = t >= 4 && R.slice(t - 4, t).some(x => x.mentah !== r.mentah) ? R[t - 1].fase : r.mentah;
    r.silang = null;
    for (let q = i; q > Math.max(1, i - 30); q--) {
      const [a, b, a0, b0] = [K.ma20[q], K.ma60[q], K.ma20[q - 1], K.ma60[q - 1]];
      if ([a, b, a0, b0].some(x => x == null)) break;
      if (a0 <= b0 && a > b) { r.silang = { t: 'Golden', d: P.d[q] }; break; }
      if (a0 >= b0 && a < b) { r.silang = { t: 'Death', d: P.d[q] }; break; }
    }
    const w30 = R.slice(Math.max(0, t - 29), t + 1).map(x => P.c[x.i]);
    Object.assign(r, { dow: S, m20, m60, atas30: Math.max(...w30), bawah30: Math.min(...w30) });
  });
}

/** Penampung 20 sesi: porsi net beli dari broker yang nilai per transaksinya >= 2x kebiasaannya sendiri (v4.4). */
export function penampung(grup, akhir) {
  const w = grup.slice(Math.max(0, akhir - 19), akhir + 1), total = jumlah(w.map(g => g.pt));
  if (!(total > 0)) return { beli: null, jual: null, penyumbang: [], serentak: null, biasa: null, tinggi: false };
  const m = new Map();
  for (const g of w) for (const [k, v] of g.pk) m.set(k, (m.get(k) ?? 0) + v);
  const penyumbang = [...m].sort((a, b) => b[1] - a[1]).slice(0, 3).filter(x => x[1] / total >= 0.02).map(([kode, v]) => ({ kode, porsi: v / total }));
  let serentak = null, biasa = null, tinggi = false;
  if (w.length >= 10 && akhir + 1 >= 40) {
    serentak = w.filter(g => g.nm >= 3).length;
    biasa = grup.slice(0, akhir + 1).filter(g => g.nm >= 3).length / (akhir + 1) * 20;
    tinggi = serentak >= Math.max(3, 2 * biasa);
  }
  return { beli: jumlah(w.map(g => g.pb)) / total, jual: jumlah(w.map(g => g.pj)) / total, penyumbang, serentak, biasa, tinggi };
}

/** Bacaan 20 sesi: satu kesimpulan dari pola penampung, net big money, dan harga (v4.4). */
export function bacaan20(R, P, tampung) {
  const n = R.length;
  if (n <= 20) return { jenis: null, tipis: false };
  const k = R[n - 1], l = R[n - 21], ubahHarga = P.c[k.i] / P.c[l.i] - 1;
  const geser = []; for (let t = 20; t < n; t++) geser.push(Math.abs(R[t].lpm - R[t - 20].lpm));
  geser.sort((a, b) => a - b);
  const tipis = Math.abs(k.lpm - l.lpm) < Math.max(0.25, geser[Math.floor(geser.length / 2)]);
  const net = k.net20 / (jumlah(R.slice(-20).map(r => r.adv)) / 20), pb = tampung.beli ?? 0, pj = tampung.jual ?? 0, turun = k.trenMA === 'turun' && ubahHarga <= -0.03;
  const jenis = pb >= 0.5 && (pb - pj >= 0.1 || tampung.tinggi) ? (net <= -0.3 ? 'pindah' : 'pembeli')
    : net >= 0.3 ? 'akumulasi'
    : pb >= 0.5 && pj >= 0.5 ? 'antar'
    : turun && net <= -0.3 && pb < 0.5 ? 'distribusi'
    : net <= -0.3 ? 'berkurang'
    : ubahHarga >= 0.15 ? 'naik-tanpa'
    : ubahHarga <= -0.15 ? 'turun-tanpa' : null;
  return { jenis, net, ubahHarga, tipis };
}

/** Semua yang dibutuhkan kartu Smart Money sampai satu tanggal. Kosong kalau riwayatnya belum 20 sesi. */
export function smartMoney(data, tanggal, terbaru = true) {
  const h = data.harga, sampai = terbaru ? h.d.length : h.d.filter(d => d <= tanggal).length;
  const P = Object.fromEntries(['d', 'o', 'h', 'l', 'c', 'vol', 'val'].map(k => [k, h[k].slice(0, sampai)]));
  P.tanpa = h.tanpa;
  const grup = data.grup.filter(g => g.d <= tanggal), { R, putus, celah, n } = deretLpm(grup, P);
  if (n < 20) return { siap: false, n };
  const K = konteksHarga(P);
  fase(R, P, K);
  const kini = R[n - 1], tampung = penampung(grup, grup.length - 1);
  return { siap: true, n, P, R, K, kini, putus, celah, tampung, baca: bacaan20(R, P, tampung), beli20: R.slice(-20).filter(r => r.g.n > 0).length };
}
