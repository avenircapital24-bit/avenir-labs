/**
 * Hitungan menu Flow Terminal selain Smart Money. Berkas ini tidak menyentuh layar, jadi bisa diuji langsung dengan node.
 *
 * Satuan: nilai dalam rupiah, lot = 100 lembar, harga dalam rupiah per lembar.
 * Sesi = hari yang ada broker summary pasar regulernya. Isinya semua pasar yang tersimpan; pasar reguler saja
 * atau nego saja lewat saring(). Hari yang datanya bolong tidak ditebak.
 */

export const LOMPAT = 0.36;    // di atas batas auto rejection bursa (35%), jadi pasti aksi korporasi atau data rusak

const BV = 0, SV = 1, BL = 2, SL = 3, BF = 4, SF = 5;
const RASIO = [2, 3, 4, 5, 8, 10, 20, 25, 40, 50, 100];
const bulatkan = f => { for (const q of RASIO) { if (Math.abs(f * q - 1) < 0.15) return 1 / q; if (Math.abs(f / q - 1) < 0.15) return q; } return f; };

export function median(a) {
  if (!a.length) return null;
  const w = [...a].sort((x, y) => x - y), m = w.length >> 1;
  return w.length % 2 ? w[m] : (w[m - 1] + w[m]) / 2;
}

/**
 * Harga dan volume disesuaikan mundur ke basis harga terbaru (PRD Smart Money 3.2), supaya stock split tidak
 * terbaca sebagai harga jatuh. Lot broker dari sebelum pemecahan dibagi faktor yang sama. Nilai rupiah tetap.
 */
export function sesuaikan(h) {
  const n = h.d.length, f = new Array(n).fill(1), ganti = [];
  for (let i = n - 1; i > 0; i--) {
    const r = h.c[i] / h.c[i - 1], lompat = Math.abs(r - 1) > LOMPAT;
    if (lompat) ganti.unshift(h.d[i]);
    f[i - 1] = f[i] * (lompat ? bulatkan(r) : 1);
  }
  const kali = a => a.map((v, i) => v * f[i]);
  return { d: h.d, tanpa: new Set(h.tanpa ?? []), o: kali(h.o), h: kali(h.h), l: kali(h.l), c: kali(h.c), vol: h.vol.map((v, i) => v / f[i] / 100), val: h.val, f, ganti, akhir: h.akhir,
    // arus asing resmi bursa: lembar dikali harga rata-rata hari itu; hari tanpa angka dibiarkan kosong
    asing: h.fb.map((b, i) => (b == null || h.fs[i] == null || !(h.vol[i] > 0) ? null : { net: (b - h.fs[i]) * h.val[i] / h.vol[i], porsi: (b + h.fs[i]) / 2 / h.vol[i] })) };
}

const KOSONG = { d: [], o: [], h: [], l: [], c: [], vol: [], val: [], fb: [], fs: [] };

/** Membuka kiriman server: broker dikemas sebagai deret angka per sesi. */
export function buka(j) {
  const kode = j.broker?.kode ?? [], harga = sesuaikan({ ...KOSONG, ...(j.harga ?? {}) });
  const faktor = d => { let i = harga.d.length - 1; while (i > 0 && harga.d[i] > d) i--; return harga.f[i] ?? 1; };
  const urai = daftar => (daftar ?? []).map(([d, x]) => {
    const isi = new Map(), f = harga.ganti.length ? faktor(d) : 1;
    for (let i = 0; i < x.length; i += 7) {
      const k = kode[x[i]], a = x.slice(i + 1, i + 7), t = isi.get(k);
      a[BL] /= f; a[SL] /= f;
      if (t) for (let n = 0; n < 6; n++) t[n] += a[n]; else isi.set(k, a);
    }
    return { d, isi };
  });
  const grup = (j.grup ?? []).map(g => { const f = harga.ganti.length ? faktor(g.d) : 1; return f === 1 ? g : { ...g, na: g.na / f, pl: g.pl / f }; });
  const reg = {};
  for (const [k, [nama, asal, golongan]] of Object.entries(j.registri ?? {})) reg[k] = { nama, asal, golongan };
  const rg = urai(j.broker?.hari), [nego, lain] = [j.nego, j.lain].map(x => new Map(urai(x).map(s => [s.d, s.isi])));
  const sesi = rg.map(s => (nego.has(s.d) || lain.has(s.d) ? { d: s.d, isi: gabung(s.isi, nego.get(s.d), lain.get(s.d)) } : s));
  return { kode: j.symbol, sesi, rg, nego, grup, reg, harga };
}

function gabung(...daftar) {
  const m = new Map();
  for (const isi of daftar) for (const [k, a] of isi ?? []) { const t = m.get(k); if (t) for (let n = 0; n < 6; n++) t[n] += a[n]; else m.set(k, a.slice(0, 6)); }
  return m;
}

/**
 * Pilihan pasar: 'ALL' semua, 'RG' reguler, 'NG' nego. Pilihan investor: 'ALL', 'F' broker asing,
 * 'D' broker lainnya. sesi adalah potongan data.sesi.
 */
export function saring(data, sesi, pasar = 'ALL', investor = 'ALL') {
  if (pasar === 'ALL' && investor === 'ALL') return sesi;
  const rg = pasar === 'RG' ? new Map(data.rg.map(s => [s.d, s.isi])) : null;
  return sesi.map(s => {
    const isi = pasar === 'ALL' ? s.isi : (pasar === 'RG' ? rg : data.nego).get(s.d) ?? new Map();
    return { d: s.d, isi: investor === 'ALL' ? isi : new Map([...isi].filter(([k]) => (data.reg[k]?.asal === 'foreign') === (investor === 'F'))) };
  });
}

/** Rentang kartu: banyak sesi, 'ytd', 'semua', atau tanggal awal. Ujungnya selalu tanggal yang dipilih di atas halaman. */
export function irisan(sesi, akhir, pilih) {
  const s = sesi.slice(0, akhir + 1);
  if (pilih === 'semua' || !s.length) return s;
  if (typeof pilih === 'number') return s.slice(-pilih);
  const dari = pilih === 'ytd' ? s[s.length - 1].d.slice(0, 4) + '-01-01' : pilih, r = s.filter(x => x.d >= dari);
  return r.length ? r : s.slice(-1);
}

/** Sesi terakhir pada atau sebelum tanggal yang dipilih. Tanpa tanggal berarti sesi paling baru. */
export function posisiSesi(sesi, tanggal) {
  if (!tanggal) return sesi.length - 1;
  let i = sesi.length - 1;
  while (i >= 0 && sesi[i].d > tanggal) i--;
  return i;
}

export function jumlahkan(sesi) {
  const m = new Map();
  for (const s of sesi) for (const [k, a] of s.isi) {
    const t = m.get(k); if (!t) { m.set(k, a.slice(0, 6)); continue; }
    for (let i = 0; i < 6; i++) t[i] += a[i];
  }
  return m;
}

const urut = (x, y) => y.nilai - x.nilai || (x.kode < y.kode ? -1 : 1);

/** Pembeli dan penjual bersih menurut nilai beli dikurangi nilai jual. Dipakai kotak angka, Broker Action, sebaran, dan analisis. */
export function ringkasan(m) {
  const beli = [], jual = [];
  let total = 0;
  for (const [kode, a] of m) {
    const nilai = a[BV] - a[SV]; total += a[BV];
    if (nilai > 0) beli.push({ kode, nilai }); else if (nilai < 0) jual.push({ kode, nilai: -nilai });
  }
  beli.sort(urut); jual.sort(urut);
  const tiga = r => { const s = r.reduce((n, x) => n + x.nilai, 0); return s > 0 ? r.slice(0, 3).reduce((n, x) => n + x.nilai, 0) / s : null; };
  return { beli, jual, total, tigaBeli: tiga(beli), tigaJual: tiga(jual) };
}

/**
 * Baris tabel Broker Summary, sama dengan cara Stockbit. Mode bersih: lot net positif berarti pembeli, negatif
 * berarti penjual, dan Avg = nilai net / lot net. Kalau tanda nilai dan lotnya berlawanan, dipakai rata-rata harga
 * transaksi di sisinya. Mode kotor menampilkan beli dan jual apa adanya.
 */
export function tabelBroker(m, bersih) {
  const beli = [], jual = [];
  for (const [kode, a] of m) {
    const rb = a[BL] > 0 ? a[BV] / (a[BL] * 100) : null, rj = a[SL] > 0 ? a[SV] / (a[SL] * 100) : null;
    if (!bersih) {
      if (a[BV] > 0) beli.push({ kode, nilai: a[BV], lot: a[BL], rata: rb });
      if (a[SV] > 0) jual.push({ kode, nilai: a[SV], lot: a[SL], rata: rj });
      continue;
    }
    const v = a[BV] - a[SV], l = a[BL] - a[SL], arah = Math.sign(l) || Math.sign(v);
    if (arah) (arah > 0 ? beli : jual).push({ kode, nilai: Math.abs(v), lot: Math.abs(l), rata: l && Math.sign(v) === arah ? v / (l * 100) : arah > 0 ? rb : rj });
  }
  return { beli: beli.sort(urut), jual: jual.sort(urut) };
}

/** Net beli kumulatif per broker sejak sesi pertama rentang. bidang: 'nilai' atau 'lot'. */
export function kumulatif(sesi, kode, bidang) {
  const [b, s] = bidang === 'lot' ? [BL, SL] : [BV, SV];
  let n = 0;
  return sesi.map(x => { const a = x.isi.get(kode); if (a) n += a[b] - a[s]; return n; });
}

/** Broker dengan net beli dan net jual terbesar selama rentang, untuk pilihan awal grafik. */
export function brokerUtama(m, banyak = 3) {
  const r = ringkasan(m);
  return [...r.beli.slice(0, banyak), ...r.jual.slice(0, banyak)].map(x => x.kode);
}

export function harian(sesi, kode) {
  const m = new Map();
  for (const s of sesi) { const a = s.isi.get(kode); if (a) m.set(s.d, { nilai: a[BV] - a[SV], lot: a[BL] - a[SL], rata: a[BL] + a[SL] > 0 ? (a[BV] + a[SV]) / ((a[BL] + a[SL]) * 100) : null }); }
  return m;
}

/**
 * Posisi dan P/L broker selama rentang. Avg buy dan avg sell adalah rata-rata harga beli dan harga jual sepanjang rentang.
 * Realized = (avg sell - avg buy) x lot yang dibeli dan dijual lagi. Unrealized = sisa lot dinilai pada `harga`.
 * Lot yang dijual melebihi yang dibeli adalah barang lama (`lama`), tidak ikut dihitung.
 */
export function posisi(sesi, harga) {
  return [...jumlahkan(sesi)].filter(([, a]) => a[BL] || a[SL]).map(([kode, a]) => {
    const rataBeli = a[BL] > 0 ? a[BV] / (a[BL] * 100) : null, rataJual = a[SL] > 0 ? a[SV] / (a[SL] * 100) : null;
    const lot = Math.max(0, a[BL] - a[SL]), terjual = Math.min(a[BL], a[SL]);
    const realisasi = terjual > 0 ? (rataJual - rataBeli) * terjual * 100 : 0, belum = lot > 0 && rataBeli && harga ? (harga - rataBeli) * lot * 100 : 0;
    return { kode, lot, terjual, lama: Math.max(0, a[SL] - a[BL]), rataBeli, rataJual, realisasi, belum, total: realisasi + belum, transaksi: a[BV] + a[SV] };
  });
}

/** Net asing resmi bursa (bukan net broker asing) dari tanggal awal sampai akhir; null kalau tidak ada datanya. */
export function asingResmi(harga, dari, sampai) {
  const a = harga.asing.filter((x, i) => x && harga.d[i] >= dari && harga.d[i] <= sampai);
  return a.length ? a.reduce((s, x) => s + x.net, 0) : null;
}

/** Kode yang tercatat tanpa golongan. Kode lain yang tidak ada di registri dihitung campuran. */
const TANPA_GOLONGAN = new Set(['JB', '--']);

/** Net per golongan broker selama rentang. Nilainya selalu berjumlah nol: ada yang beli, ada yang jual. */
export function golongan(m, reg) {
  const g = { institusi: 0, ritel: 0, campuran: 0, 'tanpa golongan': 0 };
  for (const [k, a] of m) {
    const c = reg[k]?.golongan ?? (TANPA_GOLONGAN.has(k) ? 'unknown' : 'mixed');
    g[c === 'institutional' ? 'institusi' : c === 'retail' ? 'ritel' : c === 'unknown' ? 'tanpa golongan' : 'campuran'] += a[BV] - a[SV];
  }
  return g;
}

/**
 * Broker Action: condong ke pembeli atau penjual besar, dari selisih net satu, tiga, dan lima broker teratas.
 * letak = posisi penunjuk 0 sampai 100 pada pita Big Dist, Neutral, Big Acc.
 */
export function aksi(beli, jual) {
  const n = (a, k) => a.slice(0, k).reduce((s, x) => s + x.nilai, 0), condong = k => { const b = n(beli, k), j = n(jual, k); return b + j ? (b - j) / (b + j) : 0; };
  const c = condong(1) * 0.35 + condong(3) * 0.45 + condong(5) * 0.2, jepit = (lo, hi, v) => Math.max(lo, Math.min(hi, v));
  const letak = c < -0.12 ? jepit(10, 25, 25 + c * 60) : c < -0.03 ? jepit(26, 42, 38 + c * 100) : c > 0.12 ? jepit(75, 90, 75 + c * 60) : c > 0.03 ? jepit(58, 74, 62 + c * 100) : 50 + c * 100;
  const nama = c > 0.12 ? 'Big accumulation' : c > 0.03 ? 'Akumulasi' : c < -0.12 ? 'Big distribution' : c < -0.03 ? 'Distribusi' : 'Netral';
  return { condong: c, letak, nama, arah: c > 0.03 ? 1 : c < -0.03 ? -1 : 0, beli3: n(beli, 3), jual3: n(jual, 3) };
}

/** Profil aktivitas broker pada satu rentang dibanding 20 sesi sebelumnya (PRD Intensitas Broker, bab 11). */
export function intensitas(kini, lalu) {
  const kum = sesi => {
    const m = new Map(); let g = 0, f = 0;
    for (const s of sesi) for (const [k, a] of s.isi) {
      const n = a[BV] + a[SV]; if (!n) continue;
      const t = m.get(k) ?? { g: 0, b: 0, f: 0, hari: 0 };
      t.g += n; t.b += a[BV]; t.f += a[BF] + a[SF]; t.hari++; m.set(k, t); g += n; f += a[BF] + a[SF];
    }
    return { m, g, tiket: f > 0 ? g / f : null };
  };
  const A = kum(kini), P = kum(lalu), W = kini.length, L = lalu.length, cukup = L >= 5;
  const baris = [...A.m].map(([kode, a]) => {
    const p = P.m.get(kode);
    return { kode, porsi: a.g / A.g, beli: a.b / a.g, tiket: a.f > 0 && A.tiket ? a.g / a.f / A.tiket : null, lonjak: !cukup ? null : p?.g > 0 ? (a.g / W) / (p.g / L) : Infinity, aktif: a.hari / W };
  }).sort((x, y) => y.porsi - x.porsi);
  const hhi = baris.reduce((s, r) => s + (r.porsi * 100) ** 2, 0);
  return { baris, hhi, kelas: hhi < 1500 ? 'rendah' : hhi < 2500 ? 'sedang' : 'tinggi', lima: baris.slice(0, 5).reduce((s, r) => s + r.porsi, 0),
    tiket: A.tiket, ubahTiket: A.tiket && P.tiket ? A.tiket / P.tiket - 1 : null, pasar: cukup && P.g > 0 ? (A.g / W) / (P.g / L) : null };
}

/** Net harian broker asing, atau broker lainnya kalau asing = false. */
export const netAsing = (sesi, reg, asing = true) => sesi.map(s => { let n = 0; for (const [k, a] of s.isi) if ((reg[k]?.asal === 'foreign') === asing) n += a[BV] - a[SV]; return n; });

/** Broker yang berbalik dari net beli ke net jual atau sebaliknya antara paruh awal dan paruh akhir rentang. */
export function rotasi(sesi, banyak = 5) {
  const t = Math.floor(sesi.length / 2), a = jumlahkan(sesi.slice(0, t)), b = jumlahkan(sesi.slice(t)), net = x => x[BV] - x[SV];
  return [...b].filter(([k, x]) => a.has(k) && Math.sign(net(a.get(k))) !== Math.sign(net(x)))
    .map(([kode, x]) => ({ kode, dari: net(a.get(kode)), ke: net(x) })).sort((x, y) => Math.abs(y.ke - y.dari) - Math.abs(x.ke - x.dari)).slice(0, banyak);
}

export function korelasi(a, b) {
  const p = a.map((x, i) => [x, b[i]]).filter(([x, y]) => x != null && y != null), n = p.length;
  if (n < 4) return null;
  const mx = p.reduce((s, q) => s + q[0], 0) / n, my = p.reduce((s, q) => s + q[1], 0) / n;
  let xy = 0, xx = 0, yy = 0;
  for (const [x, y] of p) { xy += (x - mx) * (y - my); xx += (x - mx) ** 2; yy += (y - my) ** 2; }
  return xx > 0 && yy > 0 ? xy / Math.sqrt(xx * yy) : null;
}

/** Konsentrasi, momentum, dan hubungan aliran broker asing dengan return harga dari satu sesi broker ke sesi berikutnya. */
export function mikro(sesi, m, reg, harga) {
  const net = netAsing(sesi, reg), jml = k => net.slice(-k).reduce((s, v) => s + v, 0), tutup = new Map(harga.d.map((d, i) => [d, harga.c[i]]));
  const c = sesi.map(s => tutup.get(s.d)), ret = c.map((v, i) => (i && v && c[i - 1] ? v / c[i - 1] - 1 : null));
  const nilai = [...m.values()].map(a => Math.abs(a[BV] - a[SV])), total = nilai.reduce((s, v) => s + v, 0) || 1, tiga = jml(3), sepuluh = jml(10);
  return { hhi: nilai.reduce((s, v) => s + (v / total) ** 2, 0) * 10000, beli: net.filter(v => v > 0).length, jual: net.filter(v => v < 0).length, tiga, sepuluh, searah: tiga >= 0 === sepuluh >= 0,
    kini: korelasi(net, ret), besok: korelasi(net.slice(0, -1), ret.slice(1)) };
}

export function hargaPada(harga, tanggal) {
  let i = harga.d.length - 1;
  while (i >= 0 && tanggal && harga.d[i] > tanggal) i--;
  return i >= 0 ? { d: harga.d[i], c: harga.c[i] } : null;
}

/** Hari bursa yang harganya ada tetapi broker summary-nya tidak, di antara dua tanggal. */
export function bolong(harga, sesi, dari, sampai) {
  const ada = new Set(sesi.map(s => s.d));
  return harga.d.filter(d => d > dari && d <= sampai && !ada.has(d));
}
