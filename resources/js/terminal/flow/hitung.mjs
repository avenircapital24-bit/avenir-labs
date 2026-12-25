/**
 * Hitungan menu Flow Terminal. Berkas ini tidak menyentuh layar, jadi bisa diuji langsung dengan node.
 *
 * Satuan: nilai dalam rupiah, lot = 100 lembar, harga dalam rupiah per lembar.
 * Sesi = hari yang ada broker summary pasar regulernya. Hari yang datanya bolong tidak ditebak.
 */

export const LANGKAH = 6;      // poin indeks per satuan tekanan (PRD Flow)
export const ACUAN = 20;       // sesi pembanding indeks
export const KEBIASAAN = 60;   // sesi untuk mengukur laju indeks yang biasa
export const BELAKANG = 5;     // sesi untuk membaca arah terbaru
export const LOMPAT = 0.36;    // di atas batas auto rejection bursa (35%), jadi pasti aksi korporasi atau data rusak

const BV = 0, SV = 1, BL = 2, SL = 3, BF = 4, SF = 5;

export function median(a) {
  if (!a.length) return null;
  const w = [...a].sort((x, y) => x - y), m = w.length >> 1;
  return w.length % 2 ? w[m] : (w[m - 1] + w[m]) / 2;
}

/** Membuka kiriman server: broker dikemas sebagai deret angka per sesi. */
export function buka(j) {
  const kode = j.broker?.kode ?? [];
  const sesi = (j.broker?.hari ?? []).map(([d, x]) => {
    const isi = new Map();
    for (let i = 0; i < x.length; i += 7) isi.set(kode[x[i]], x.slice(i + 1, i + 7));
    return { d, isi };
  });
  const h = j.harga ?? { d: [], c: [], vol: [], val: [], fb: [], fs: [] };
  const reg = {};
  for (const [k, [nama, asal, golongan]] of Object.entries(j.registri ?? {})) reg[k] = { nama, asal, golongan };
  return { kode: j.symbol, sesi, tekanan: j.tekanan ?? [], reg, harga: h, indeks: indeks(j.tekanan ?? []) };
}

/**
 * Smart Money Index: mulai 100, tiap sesi bergerak 6 x tekanan bersih.
 *
 * Indeks ini cenderung naik terus karena transaksi beli rata-rata lebih besar per order daripada jual,
 * jadi posisinya dibandingkan dengan median 20 sesi sebelumnya DITAMBAH laju naiknya yang biasa.
 * Semua pembanding hanya memakai sesi sebelum sesi yang dinilai.
 */
export function indeks(tekanan) {
  const hasil = [], nilai = [], delta = [];
  let kini = 100;
  tekanan.forEach(([d, t], i) => {
    const geser = LANGKAH * t;
    kini += geser;
    const r = { d, tekanan: t, nilai: kini, acuan: null, selisih: null, dorong: null, biasa: null, status: null };
    if (i >= ACUAN) {
      const laju = median(delta.slice(-KEBIASAAN));
      r.biasa = laju * BELAKANG;
      r.acuan = median(nilai.slice(-ACUAN)) + laju * (ACUAN + 1) / 2;
      r.selisih = kini - r.acuan;
      r.dorong = kini - nilai[i - BELAKANG] - r.biasa;
      r.status = status(r.selisih, r.dorong);
    }
    nilai.push(kini); delta.push(geser); hasil.push(r);
  });
  return hasil;
}

/** selisih = jarak indeks dari acuannya; dorong = gerak 5 sesi terakhir dikurangi gerak yang biasa. */
export function status(selisih, dorong) {
  if (Math.abs(selisih) <= 2 && Math.abs(dorong) < 0.5) return 'netral';
  if (selisih > 0) return dorong >= 0.5 ? 'akumulasi' : dorong <= -0.5 ? 'akumulasi-lemah' : 'netral';
  return dorong <= -0.5 ? 'distribusi' : dorong >= 0.5 ? 'distribusi-reda' : 'netral';
}

/** Porsi tiap broker dalam tekanan satu sesi, satuannya sama dengan tekanan. */
export function porsiTekanan(isi) {
  let kotor = 0; const bersih = new Map();
  for (const [k, a] of isi) {
    const b = a[BF] > 0 ? a[BV] * a[BV] / a[BF] : 0, s = a[SF] > 0 ? a[SV] * a[SV] / a[SF] : 0;
    kotor += b + s; bersih.set(k, b - s);
  }
  for (const [k, v] of bersih) bersih.set(k, kotor > 0 ? v / kotor : 0);
  return bersih;
}

/** Poin indeks yang disumbang tiap broker selama beberapa sesi, dari yang paling besar pengaruhnya. */
export function penyumbang(sesi) {
  const m = new Map();
  for (const s of sesi) for (const [k, v] of porsiTekanan(s.isi)) m.set(k, (m.get(k) ?? 0) + LANGKAH * v);
  return [...m].map(([kode, poin]) => ({ kode, poin })).sort((a, b) => Math.abs(b.poin) - Math.abs(a.poin));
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

/**
 * Daftar pembeli dan penjual. Mode bersih: nilai dan lot adalah beli dikurangi jual. Harga rata-rata
 * selalu harga transaksi di sisinya (nilai beli / lot beli), bukan nilai bersih / lot bersih, karena hasil
 * bagi selisih itu bisa jatuh di luar rentang harga yang pernah terjadi.
 */
export function ringkasan(m, bersih) {
  const beli = [], jual = [];
  let total = 0;
  for (const [kode, a] of m) {
    total += a[BV];
    const rb = a[BL] > 0 ? a[BV] / (a[BL] * 100) : null, rj = a[SL] > 0 ? a[SV] / (a[SL] * 100) : null;
    if (bersih) {
      const v = a[BV] - a[SV], l = a[BL] - a[SL];
      if (v > 0) beli.push({ kode, nilai: v, lot: l, rata: rb });
      else if (v < 0) jual.push({ kode, nilai: -v, lot: -l, rata: rj });
    } else {
      if (a[BV] > 0) beli.push({ kode, nilai: a[BV], lot: a[BL], rata: rb });
      if (a[SV] > 0) jual.push({ kode, nilai: a[SV], lot: a[SL], rata: rj });
    }
  }
  const urut = (x, y) => y.nilai - x.nilai || (x.kode < y.kode ? -1 : 1);
  beli.sort(urut); jual.sort(urut);
  const tiga = (r) => { const s = r.reduce((n, x) => n + x.nilai, 0); return s > 0 ? r.slice(0, 3).reduce((n, x) => n + x.nilai, 0) / s : null; };
  return { beli, jual, total, tigaBeli: tiga(beli), tigaJual: tiga(jual) };
}

/** Net beli kumulatif per broker sejak sesi pertama rentang. bidang: 'nilai' atau 'lot'. */
export function kumulatif(sesi, kode, bidang) {
  const [b, s] = bidang === 'lot' ? [BL, SL] : [BV, SV];
  let n = 0;
  return sesi.map(x => { const a = x.isi.get(kode); if (a) n += a[b] - a[s]; return n; });
}

/** Broker dengan net beli dan net jual terbesar selama rentang, untuk pilihan awal grafik. */
export function brokerUtama(m, banyak = 3) {
  const r = ringkasan(m, true);
  return [...r.beli.slice(0, banyak), ...r.jual.slice(0, banyak)].map(x => x.kode);
}

export function harian(sesi, kode) {
  const m = new Map();
  for (const s of sesi) { const a = s.isi.get(kode); if (a) m.set(s.d, { nilai: a[BV] - a[SV], lot: a[BL] - a[SL], beli: a[BV], jual: a[SV] }); }
  return m;
}

/**
 * Posisi dan P/L broker menurut PRD Flow: persediaan berjalan per sesi, beli masuk dulu, jual keluar pada
 * rata-rata modal saat itu. Penjualan yang melebihi pembelian selama rentang adalah barang lama; harga
 * modalnya tidak diketahui, jadi tidak diberi P/L.
 */
export function posisi(sesi, harga) {
  const m = new Map();
  for (const s of sesi) for (const [kode, a] of s.isi) {
    let p = m.get(kode);
    if (!p) m.set(kode, p = { kode, lot: 0, modal: 0, realisasi: 0, lama: 0, transaksi: 0, beli: 0, lotBeli: 0, jual: 0, lotJual: 0 });
    p.transaksi += a[BV] + a[SV]; p.beli += a[BV]; p.lotBeli += a[BL]; p.jual += a[SV]; p.lotJual += a[SL];
    p.lot += a[BL]; p.modal += a[BV];
    if (a[SL] > 0) {
      const keluar = Math.min(a[SL], p.lot);
      if (keluar > 0) {
        const modal = p.modal * keluar / p.lot;
        p.realisasi += a[SV] * keluar / a[SL] - modal;
        p.modal -= modal; p.lot -= keluar;
        if (p.lot === 0) p.modal = 0;
      }
      p.lama += a[SL] - keluar;
    }
  }
  return [...m.values()].map(p => {
    const belum = p.lot > 0 && harga ? p.lot * 100 * harga - p.modal : 0;
    return { ...p, rata: p.lot > 0 ? p.modal / (p.lot * 100) : null, belum, total: p.realisasi + belum };
  });
}

/** Net per golongan broker selama rentang. Nilainya selalu berjumlah nol: ada yang beli, ada yang jual. */
export function golongan(m, reg) {
  const g = { institusi: 0, ritel: 0, campuran: 0 };
  for (const [k, a] of m) {
    const c = reg[k]?.golongan;
    g[c === 'institutional' ? 'institusi' : c === 'retail' ? 'ritel' : 'campuran'] += a[BV] - a[SV];
  }
  return g;
}

/**
 * Arus asing resmi bursa. Yang tersimpan jumlah lembar, jadi nilainya dikalikan harga rata-rata hari itu.
 * Hari tanpa angka asing dibiarkan kosong, bukan dianggap nol.
 */
export function asing(harga, dari, sampai) {
  const r = []; let n = 0;
  harga.d.forEach((d, i) => {
    if (d < dari || d > sampai) return;
    const ada = harga.fb[i] != null && harga.fs[i] != null && harga.vol[i] > 0;
    const v = ada ? (harga.fb[i] - harga.fs[i]) * harga.val[i] / harga.vol[i] : null;
    if (ada) n += v;
    r.push({ d, net: v, kum: ada ? n : null, porsi: ada && harga.vol[i] > 0 ? (harga.fb[i] + harga.fs[i]) / (2 * harga.vol[i]) : null, tutup: harga.c[i] });
  });
  return r;
}

export function hargaPada(harga, tanggal) {
  let i = harga.d.length - 1;
  while (i >= 0 && tanggal && harga.d[i] > tanggal) i--;
  return i >= 0 ? { d: harga.d[i], c: harga.c[i] } : null;
}

/** Perubahan harga tutup antara dua tanggal. Kosong kalau di antaranya ada lompatan karena aksi korporasi. */
export function ubahHarga(harga, dari, sampai) {
  const a = hargaPada(harga, dari), b = hargaPada(harga, sampai);
  if (!a || !b || a.d === b.d || lompatan(harga, a.d, b.d)) return null;
  return b.c / a.c - 1;
}

/** Tanggal lompatan harga terakhir di antara dua tanggal: stock split, right issue, atau data yang beda basis. */
export function lompatan(harga, dari, sampai) {
  for (let i = harga.d.length - 1; i > 0; i--) {
    if (harga.d[i] > sampai) continue;
    if (harga.d[i] <= dari) break;
    const r = harga.c[i] / harga.c[i - 1];
    if (r > 1 + LOMPAT || r < 1 - LOMPAT) return harga.d[i];
  }
  return null;
}

/**
 * Harga untuk menilai sisa posisi: penutupan terakhir. Kalau basis harga berubah sesudah sesi broker terakhir
 * (stock split misalnya), lot dan modalnya masih basis lama, jadi dipakai penutupan di sesi broker itu.
 */
export function hargaNilai(harga, sesiAkhir) {
  const kini = hargaPada(harga), lompat = kini ? lompatan(harga, sesiAkhir, kini.d) : null;
  return lompat ? { ...hargaPada(harga, sesiAkhir), lompat } : kini && { ...kini, lompat: null };
}

/** Potongan rentang yang aman dijumlahkan lotnya: mulai dari lompatan harga terakhir kalau ada. */
export function potong(sesi, harga) {
  if (!sesi.length) return { sesi, lompat: null };
  const lompat = lompatan(harga, sesi[0].d, sesi[sesi.length - 1].d);
  return { sesi: lompat ? sesi.filter(s => s.d >= lompat) : sesi, lompat };
}

/** Hari bursa yang harganya ada tetapi broker summary-nya tidak, di antara dua tanggal. */
export function bolong(harga, sesi, dari, sampai) {
  const ada = new Set(sesi.map(s => s.d));
  return harga.d.filter(d => d > dari && d <= sampai && !ada.has(d));
}
