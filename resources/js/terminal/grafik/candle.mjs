/**
 * Candle yang tajam di layar apa pun, dipakai grafik Technical dan Smart Money.
 * Semua ukuran dihitung dalam piksel layar, bukan piksel CSS: sumbu selalu tepat di tengah badan,
 * tepinya tidak pernah jatuh di setengah piksel, dan antar candle selalu ada celah.
 */
const LEBAR_MAKS = 24;

/** Lebar badan dan sumbu candle untuk satu jarak antar bar (piksel CSS). */
export function ukuranCandle(jarak, dpr = 1) {
  const sumbu = Math.max(1, Math.floor(dpr)), ruang = jarak * dpr;
  let badan = Math.min(Math.floor(ruang * (jarak < 5 ? 0.86 : jarak < 12 ? 0.78 : jarak < 18 ? 0.68 : 0.58)), Math.floor(ruang) - 1, Math.round(LEBAR_MAKS * dpr));
  if (badan <= sumbu) return { badan: Math.max(1, Math.min(sumbu, Math.floor(ruang) || 1)), sumbu: Math.max(1, Math.min(sumbu, Math.floor(ruang) || 1)) };
  if ((badan - sumbu) % 2) badan -= 1;
  return { badan, sumbu };
}

/** Jalankan `lukis` dalam piksel layar, lalu kembalikan kanvas seperti semula. */
export function dalamPiksel(ctx, lukis) {
  ctx.save(); ctx.setTransform(1, 0, 0, 1, 0, 0); lukis(); ctx.restore();
}

/**
 * Satu candle. `x` dan nilai y dalam piksel CSS; panggil dari dalam `dalamPiksel`.
 * jenis: 'penuh', 'kosong' (badan naik cuma garis tepi), atau 'bar' (OHLC). `o` null berarti pembukaannya
 * tidak ada di data, jadi yang digambar hanya rentang hari itu dan penutupannya. Kalau rentangnya juga tidak ada
 * (h sama dengan l), yang digambar hanya garis datar di penutupan.
 * `gaya` diisi kalau badan, garis tepi, dan sumbunya tidak sewarna atau ada yang dimatikan: { isi: boolean, tepi, sumbu }, warna atau false.
 */
export function lukisCandle(ctx, dpr, { x, o, h, l, c, badan, sumbu, warna, jenis = 'penuh', berongga = false, gaya = null }) {
  const kiri = Math.round(x * dpr - badan / 2), tengah = kiri + (badan - sumbu) / 2;
  const yh = Math.round(h * dpr), yl = Math.round(l * dpr), yc = Math.round(c * dpr);
  ctx.fillStyle = warna;
  if (o == null && yh === yl) { ctx.fillRect(kiri, yc - sumbu, badan, 2 * sumbu); return; }
  if (jenis === 'bar' || o == null) {
    const sayap = Math.max(sumbu, Math.floor(badan / 2)), geser = Math.floor(sumbu / 2);
    ctx.fillRect(tengah, yh, sumbu, Math.max(sumbu, yl - yh));
    if (badan > sumbu) {
      ctx.fillRect(tengah, yc - geser, sayap + sumbu, sumbu);
      if (o != null) ctx.fillRect(tengah - sayap, Math.round(o * dpr) - geser, sayap + sumbu, sumbu);
    }
    return;
  }
  const yo = Math.round(o * dpr), atas = Math.min(yo, yc), tinggi = Math.max(sumbu, Math.abs(yo - yc));
  if (gaya) return candleBergaya(ctx, { kiri, tengah, yh, yl, atas, tinggi, badan, sumbu, warna, berongga, gaya });
  if (badan <= sumbu) { ctx.fillRect(kiri, Math.min(yh, atas), badan, Math.max(tinggi, yl - yh)); return; }
  if (yh < atas) ctx.fillRect(tengah, yh, sumbu, atas - yh);
  if (yl > atas + tinggi) ctx.fillRect(tengah, atas + tinggi, sumbu, yl - atas - tinggi);
  if (berongga && badan > 3 * sumbu && tinggi > 2 * sumbu) {
    ctx.fillRect(kiri, atas, badan, sumbu); ctx.fillRect(kiri, atas + tinggi - sumbu, badan, sumbu);
    ctx.fillRect(kiri, atas, sumbu, tinggi); ctx.fillRect(kiri + badan - sumbu, atas, sumbu, tinggi);
  } else ctx.fillRect(kiri, atas, badan, tinggi);
}

function candleBergaya(ctx, { kiri, tengah, yh, yl, atas, tinggi, badan, sumbu, warna, berongga, gaya }) {
  const kotak = (w, x, y, l, t) => { if (w && l > 0 && t > 0) { ctx.fillStyle = w; ctx.fillRect(x, y, l, t); } }, isi = gaya.isi && warna, tepi = gaya.tepi || (berongga && isi), bawah = atas + tinggi;
  if (badan <= sumbu) { kotak(gaya.sumbu, kiri, yh, badan, Math.max(sumbu, yl - yh)); kotak(isi || tepi, kiri, atas, badan, tinggi); return; }
  if (!isi && !tepi) { kotak(gaya.sumbu, tengah, yh, sumbu, Math.max(sumbu, yl - yh)); return; }
  kotak(gaya.sumbu, tengah, yh, sumbu, atas - yh); kotak(gaya.sumbu, tengah, bawah, sumbu, yl - bawah);
  // candle yang terlalu kecil untuk bertepi digambar satu warna
  if (badan < 3 * sumbu || tinggi <= 2 * sumbu) { kotak(isi || tepi, kiri, atas, badan, tinggi); if (isi && tepi && tinggi <= 2 * sumbu) kotak(tepi, kiri, atas, badan, tinggi); return; }
  if (isi && !berongga) kotak(isi, kiri, atas, badan, tinggi);
  if (tepi) { kotak(tepi, kiri, atas, badan, sumbu); kotak(tepi, kiri, bawah - sumbu, badan, sumbu); kotak(tepi, kiri, atas, sumbu, tinggi); kotak(tepi, kiri + badan - sumbu, atas, sumbu, tinggi); }
}

/**
 * Pembukaan pengganti untuk menggambar badan candle di hari yang pembukaannya tidak ada (`D.kosong`). Ringkasan Saham menulis
 * nol di Open Price dan First Trade untuk papan Akselerasi, Pemantauan Khusus, dan saham yang tidak terbentuk harga pembukaannya,
 * jadi badannya ditarik dari penutupan sebelumnya, dibatasi rentang hari itu. Hanya untuk gambar: keterangan O tetap kosong
 * dan hitungan indikator tidak memakainya. null berarti digambar datar (harganya tidak bergerak, atau rentangnya tidak ada).
 */
export function bukaPengganti(D, i) {
  const h = D.high[i], l = D.low[i]; if ((D.tanpaH?.[i] && D.tanpaL?.[i]) || !(h > l)) return null;
  let j = i - 1; while (j >= 0 && !(D.close[j] > 0)) j--;
  return j < 0 ? null : Math.min(h, Math.max(l, D.close[j]));
}

/** Harga tidak pernah di bawah nol: skala yang digeser atau diperlebar pemakai ditahan di nol, lebar rentangnya tetap. */
export const tahanNol = (lo, hi) => (lo < 0 ? [0, hi - lo] : [lo, hi]);

/** Kotak batang (volume, histogram) yang selebar dan setengah candle di atasnya. */
export function lukisBatang(ctx, dpr, x, y0, y1, badan, warna) {
  const a = Math.round(Math.min(y0, y1) * dpr), b = Math.round(Math.max(y0, y1) * dpr);
  ctx.fillStyle = warna; ctx.fillRect(Math.round(x * dpr - badan / 2), a, badan, Math.max(1, b - a));
}

const BULAN = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
const hariKe = t => Date.UTC(+t.slice(0, 4), +t.slice(5, 7) - 1, +t.slice(8, 10)) / 864e5;
const pekan = t => Math.floor((hariKe(t) + 3) / 7);

/**
 * Penanda sumbu waktu: pergantian tahun menang atas bulan, bulan atas pekan, pekan atas hari.
 * Hasilnya [{ i, teks, tebal }] dengan jarak paling sedikit `renggang` piksel.
 */
export function tandaWaktu(tanggal, a, b, xAt, renggang) {
  const calon = [];
  for (let i = Math.max(0, a); i <= Math.min(tanggal.length - 1, b); i++) {
    const t = tanggal[i], s = tanggal[i - 1]; if (!t) continue;
    const bobot = !s ? 0 : t.slice(0, 4) !== s.slice(0, 4) ? 3 : t.slice(0, 7) !== s.slice(0, 7) ? 2 : pekan(t) !== pekan(s) ? 1 : 0;
    calon.push({ i, bobot, x: xAt(i) });
  }
  const pakai = [];
  for (let bobot = 3; bobot >= 0; bobot--) {
    // sela antarpenanda diisi merata: satu tingkat hanya dipakai kalau jaraknya memang cukup
    const tingkat = calon.filter(c => c.bobot === bobot); let langkah = 1;
    if (bobot === 2 || bobot === 0) { const jarak = tingkat.length > 1 ? Math.abs(tingkat.at(-1).x - tingkat[0].x) / (tingkat.length - 1) : renggang; langkah = Math.max(1, Math.ceil(renggang / Math.max(jarak, 0.01))); }
    const boleh = bobot === 2 ? c => (langkah <= 1 || (+tanggal[c.i].slice(5, 7) - 1) % (langkah <= 2 ? 2 : langkah <= 3 ? 3 : 6) === 0) : () => true;
    // panjang bulan tidak sama, jadi bulan yang sedikit lebih rapat tetap ditulis, bukan diganti angka tanggal
    const sela = bobot === 2 ? renggang * 0.72 : renggang;
    for (const c of tingkat) if (boleh(c) && pakai.every(p => Math.abs(p.x - c.x) >= sela)) pakai.push(c);
  }
  return pakai.sort((p, q) => p.i - q.i).map(({ i, bobot, x }) => ({ i, x, tebal: bobot === 3, teks: bobot === 3 ? tanggal[i].slice(0, 4) : bobot === 2 ? BULAN[+tanggal[i].slice(5, 7) - 1] : String(+tanggal[i].slice(8, 10)) }));
}

/** Angka bulat yang enak dibaca di antara lo dan hi, paling banyak sekitar `n`. */
export function angkaBulat(lo, hi, n) {
  const rentang = hi - lo; if (!(rentang > 0)) return [];
  const kasar = rentang / Math.max(1, n), p = 10 ** Math.floor(Math.log10(kasar)), k = kasar / p;
  const langkah = (k <= 1 ? 1 : k <= 2 ? 2 : k <= 2.5 ? 2.5 : k <= 5 ? 5 : 10) * p, hasil = [];
  for (let q = Math.ceil(lo / langkah - 1e-9); q * langkah <= hi + langkah * 1e-9; q++) hasil.push(+(q * langkah).toPrecision(12));
  return hasil;
}
