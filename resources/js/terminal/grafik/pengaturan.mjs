/**
 * Pengaturan tampilan grafik Technical dan Smart Money: daftar pilihannya, nilai bawaannya, dan penyimpanannya per akun di perangkat ini.
 * `BAWAAN` dan `TEGAS` adalah tampilan grafik tanpa pengaturan. Warna yang tidak diganti bernilai kosong dan mengikuti `TEGAS`,
 * dan warna yang diganti disimpan terpisah untuk tema gelap dan terang.
 */
const TAMPIL = [['semua', 'Label dan garis'], ['label', 'Label saja'], ['garis', 'Garis saja'], ['mati', 'Tidak tampil']];
const persen = (...d) => [[null, 'Otomatis'], ...d.map(v => [v, `${v}%`])];

/** Pilihan yang berupa daftar; juga dipakai `rapikan` untuk menolak nilai yang tidak dikenal. */
export const DAFTAR = {
  desimal: [[null, 'Otomatis'], [0, '1'], [1, '1,0'], [2, '1,00'], [3, '1,000'], [4, '1,0000']],
  tebal: [[1, 'Tipis'], [2, 'Sedang'], [3, 'Tebal'], [4, 'Sangat tebal']],
  nama: [['kode', 'Kode'], ['nama', 'Nama perusahaan'], ['keduanya', 'Kode dan nama'], ['mati', 'Tidak tampil']],
  letak: [['kanan', 'Kanan'], ['kiri', 'Kiri']],
  akhir: TAMPIL, kemarin: TAMPIL, ujung: TAMPIL,
  format: [['panjang', '29 Des 2026'], ['pendek', "29 Des '26"], ['bulan', 'Des 29, 2026'], ['garis', '29/12/2026'], ['strip', '29-12-2026'], ['iso', '2026-12-29']],
  latar: [['polos', 'Polos'], ['gradasi', 'Gradasi']],
  silangTebal: [[1, 'Tipis'], [2, 'Sedang'], [3, 'Tebal']],
  silangGaya: [['putus', 'Putus-putus'], ['titik', 'Titik-titik'], ['penuh', 'Garis penuh']],
  airmark: [['mati', 'Tidak tampil'], ['kode', 'Kode'], ['lengkap', 'Kode dan interval']],
  ukuran: [[null, 'Otomatis'], ...[9, 10, 11, 12, 13, 14, 16].map(v => [v, String(v)])],
  atas: persen(0, 5, 10, 15, 20, 25, 30), bawah: persen(0, 5, 10, 15, 20, 25, 30),
  kanan: [[null, 'Otomatis'], ...[0, 3, 5, 10, 15, 20, 30].map(v => [v, `${v} bar`])],
};
/** Kunci warna yang boleh diganti. Garis tepi dan sumbu mengikuti badan selama belum diberi warna sendiri. */
export const WARNA = ['naik', 'turun', 'tepiNaik', 'tepiTurun', 'sumbuNaik', 'sumbuTurun', 'volNaik', 'volTurun', 'garis', 'latar', 'latar2', 'tegak', 'datar', 'pemisah', 'silang', 'airmark', 'teks', 'skala'];

export const BAWAAN = {
  lalu: false, badan: true, tepi: true, sumbu: true, desimal: null, tebal: 2,
  nama: 'kode', interval: true, tanggal: true, ohlc: true, beda: true, vol: false, judul: true, isian: true, nilai: true, latarTulisan: 0,
  letak: 'kanan', hargaSaja: false, akhir: 'semua', akhirNama: false, kemarin: 'mati', ujung: 'mati', labelInd: true, format: 'panjang', hari: false,
  latar: 'polos', tegak: false, datar: false, silang: true, silangTebal: 1, silangGaya: 'putus', airmark: 'mati', ukuran: null, navigasi: false, atas: null, bawah: null, kanan: null,
};
export const bawaan = () => ({ ...BAWAAN, warna: { gelap: {}, terang: {} } });
const LATAR2 = { gelap: '#1f2823', terang: '#E6ECE8' };
/** Warna bawaan kedua grafik ini: latar polos, candle padat, serta angka sumbu dan pemisah panel yang jelas. Grafik lain tetap memakai tema Terminal. */
export const TEGAS = {
  gelap: { bg: '#131615', axis: '#343c38', sekat: '#59645e', muted: '#c3ccc7', text: '#ffffff', cross: 'rgba(255,255,255,.6)', level: 'rgba(255,255,255,.3)', up: '#00c076', dn: '#ff4056', volUp: 'rgba(0,192,118,.6)', volDn: 'rgba(255,64,86,.6)' },
  terang: { bg: '#ffffff', axis: '#cbd4cf', sekat: '#8f9c95', muted: '#38443e', text: '#0b110e', cross: 'rgba(11,17,14,.55)', level: 'rgba(11,17,14,.3)', up: '#0a8f4d', dn: '#d92339', volUp: 'rgba(10,143,77,.55)', volDn: 'rgba(217,35,57,.55)' },
};
/** Latar pekat di bawah latar pilihan pemakai yang tembus pandang. */
export const alasPekat = terang => TEGAS[terang ? 'terang' : 'gelap'].bg;

/** Warna sah: #rgb, #rrggbb, #rrggbbaa, atau rgba() berisi angka biasa. */
export const warnaSah = w => typeof w === 'string' && (/^#([0-9a-f]{3}|[0-9a-f]{6}|[0-9a-f]{8})$/i.test(w) || /^rgba?\(\s*\d{1,3}\s*,\s*\d{1,3}\s*,\s*\d{1,3}\s*(,\s*(0|1|0?\.\d+)\s*)?\)$/.test(w));

/** Isi simpanan atau templat dirapikan: hanya kunci yang dikenal, jenis nilai yang benar, dan warna yang sah. */
export function rapikan(isi) {
  const t = bawaan(); if (!isi || typeof isi !== 'object') return t;
  Object.keys(BAWAAN).forEach(k => {
    const v = isi[k]; if (v === undefined) return;
    if (DAFTAR[k]) { if (DAFTAR[k].some(([x]) => x === v)) t[k] = v; }
    else if (k === 'latarTulisan') { if (Number.isFinite(v)) t[k] = Math.round(Math.max(0, Math.min(100, v))); }
    else if (typeof v === 'boolean') t[k] = v;
  });
  ['gelap', 'terang'].forEach(m => WARNA.forEach(k => { const w = isi.warna?.[m]?.[k]; if (warnaSah(w)) t.warna[m][k] = w; }));
  return t;
}

/** Tema grafik sesudah warna pilihan pemakai dipasang. `T` dari `getTerminalChartTheme`. */
export function temaDengan(dasar, t, terang) {
  const T = { ...dasar, ...TEGAS[terang ? 'terang' : 'gelap'] }, w = t.warna[terang ? 'terang' : 'gelap'], up = w.naik ?? T.up, dn = w.turun ?? T.dn;
  return {
    ...T, up, dn, volUp: w.volNaik ?? T.volUp, volDn: w.volTurun ?? T.volDn, tepiNaik: w.tepiNaik ?? up, tepiTurun: w.tepiTurun ?? dn, sumbuNaik: w.sumbuNaik ?? up, sumbuTurun: w.sumbuTurun ?? dn,
    garis: w.garis ?? null, bg: w.latar ?? T.bg, bg2: w.latar2 ?? LATAR2[terang ? 'terang' : 'gelap'], tegak: w.tegak ?? T.grid, datar: w.datar ?? T.grid, sekat: w.pemisah ?? T.sekat, axis: w.skala ?? T.axis,
    cross: w.silang ?? T.cross, muted: w.teks ?? T.muted, text: w.teks ?? T.text, airmark: w.airmark ?? (terang ? 'rgba(16,25,20,.09)' : 'rgba(236,243,238,.09)'),
  };
}
/** Warna yang sedang berlaku untuk satu kunci, dipakai kotak warnanya. */
export function warnaBerlaku(T, t, terang, k) {
  const x = temaDengan(T, t, terang);
  return { naik: x.up, turun: x.dn, tepiNaik: x.tepiNaik, tepiTurun: x.tepiTurun, sumbuNaik: x.sumbuNaik, sumbuTurun: x.sumbuTurun, volNaik: x.volUp, volTurun: x.volDn, garis: x.garis ?? x.up, latar: x.bg, latar2: x.bg2, tegak: x.tegak, datar: x.datar, pemisah: x.sekat, silang: x.cross, airmark: x.airmark, teks: x.muted, skala: x.axis }[k];
}

/** '#rrggbb', '#rrggbbaa', atau 'rgba()' menjadi { hex, alfa }. */
export function uraiWarna(w) {
  if (w?.[0] === '#') { const h = w.length === 4 ? [...w.slice(1)].map(x => x + x).join('') : w.slice(1); return { hex: `#${h.slice(0, 6).toLowerCase()}`, alfa: h.length === 8 ? parseInt(h.slice(6), 16) / 255 : 1 }; }
  const a = (w ?? '').match(/[\d.]+/g)?.map(Number) ?? [0, 0, 0];
  return { hex: `#${a.slice(0, 3).map(v => Math.min(255, v).toString(16).padStart(2, '0')).join('')}`, alfa: a[3] ?? 1 };
}
export const gabungWarna = (hex, alfa = 1) => (alfa >= 0.995 ? hex : hex + Math.round(Math.max(0, alfa) * 255).toString(16).padStart(2, '0'));
/** Tinta yang terbaca di atas satu warna. */
export function tintaDi(w) { const { hex } = uraiWarna(w), [r, g, b] = [1, 3, 5].map(i => parseInt(hex.slice(i, i + 2), 16)); return r * 0.299 + g * 0.587 + b * 0.114 > 140 ? '#07110c' : '#fff'; }

const BULAN = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'], HARI = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'];
/** Tanggal ISO dalam gaya yang dipilih, bisa dengan nama harinya. */
export function teksTanggal(t, gaya = 'panjang', hari = false) {
  if (!/^\d{4}-\d{2}-\d{2}/.test(t || '')) return t || '';
  const [y, m, d] = [t.slice(0, 4), t.slice(5, 7), t.slice(8, 10)], b = BULAN[+m - 1];
  const teks = { pendek: `${+d} ${b} '${y.slice(2)}`, bulan: `${b} ${+d}, ${y}`, garis: `${d}/${m}/${y}`, strip: `${d}-${m}-${y}`, iso: `${y}-${m}-${d}` }[gaya] ?? `${+d} ${b} ${y}`;
  return hari ? `${HARI[new Date(Date.UTC(+y, +m - 1, +d)).getUTCDay()]}, ${teks}` : teks;
}
/** Volume dengan K, M, B, T. */
export function teksVolume(v) {
  if (v == null || !Number.isFinite(v)) return '–';
  const [b, s] = [[1e12, 'T'], [1e9, 'B'], [1e6, 'M'], [1e3, 'K']].find(([b]) => Math.abs(v) / b >= 0.9995) ?? [1, ''], n = v / b, a = Math.abs(n);
  return n.toLocaleString('id-ID', { maximumFractionDigits: !s || a >= 100 ? 0 : a >= 10 ? 1 : 2 }) + s;
}

/**
 * Isi dialognya. Satu baris: { t: nama, k: saklar atau pilihan, jenis, warna: [kunci warna], ket }.
 * `kalau(p)` menyembunyikan baris yang tidak berpengaruh ke grafik itu; `p` = { jenis, vol, sme, tampil }.
 */
const candle = p => ['candle', 'hollow', 'heikin', 'volcandle'].includes(p.jenis);
export const BAGIAN = [
  { k: 'simbol', nama: 'Simbol', ikon: 'candle', isi: [
    { judul: 'Candle', kalau: candle },
    { t: 'Warna menurut penutupan sebelumnya', k: 'lalu', jenis: 'saklar', ket: 'Bawaannya hijau kalau penutupan di atas pembukaan hari itu.', kalau: p => candle(p) || ['bars', 'hlcbars', 'columns'].includes(p.jenis) },
    { t: 'Badan', k: 'badan', jenis: 'saklar', warna: ['naik', 'turun'], kalau: candle },
    { t: 'Garis tepi', k: 'tepi', jenis: 'saklar', warna: ['tepiNaik', 'tepiTurun'], kalau: candle },
    { t: 'Sumbu', k: 'sumbu', jenis: 'saklar', warna: ['sumbuNaik', 'sumbuTurun'], kalau: candle },
    { t: 'Naik dan turun', jenis: 'warna', warna: ['naik', 'turun'], kalau: p => !candle(p) && !['columns', 'highlow'].includes(p.jenis) },
    { t: 'Garis harga', jenis: 'warna', warna: ['garis'], ket: 'Selama kosong, warnanya mengikuti arah harga di layar.', kalau: p => ['line', 'markers', 'step', 'area', 'hlcarea', 'highlow'].includes(p.jenis) },
    { t: 'Tebal garis', k: 'tebal', jenis: 'pilih', kalau: p => ['line', 'markers', 'step', 'area', 'hlcarea', 'baseline'].includes(p.jenis) },
    { t: 'Batang volume', jenis: 'warna', warna: ['volNaik', 'volTurun'], kalau: p => p.vol || p.jenis === 'columns' },
    { judul: 'Harga' },
    { t: 'Desimal harga', k: 'desimal', jenis: 'pilih' },
  ] },
  { k: 'baris', nama: 'Baris status', ikon: 'baris', isi: [
    { judul: 'Emiten' },
    { t: 'Nama', k: 'nama', jenis: 'pilih' },
    { t: 'Interval', k: 'interval', jenis: 'saklar', kalau: p => !p.sme },
    { t: 'Tanggal', k: 'tanggal', jenis: 'saklar' },
    { t: 'Harga OHLC', k: 'ohlc', jenis: 'saklar' },
    { t: 'Perubahan', k: 'beda', jenis: 'saklar' },
    { t: 'Volume', k: 'vol', jenis: 'saklar' },
    { judul: 'Indikator' },
    { t: 'Judul', k: 'judul', jenis: 'saklar' },
    { t: 'Isian', k: 'isian', jenis: 'saklar', ket: 'Angka di belakang nama, misalnya 20 di MA 20.', kalau: p => !p.sme },
    { t: 'Nilai', k: 'nilai', jenis: 'saklar' },
    { judul: 'Latar tulisan' },
    { t: 'Kepekatan', k: 'latarTulisan', jenis: 'geser' },
  ] },
  { k: 'skala', nama: 'Skala dan garis', ikon: 'skala', isi: [
    { judul: 'Skala harga' },
    { t: 'Letak skala', k: 'letak', jenis: 'pilih' },
    { t: 'Otomatis', s: 'otomatis', jenis: 'saklar' },
    { t: 'Persen', s: 'persen', jenis: 'saklar', ket: 'Dihitung dari bar pertama di layar.' },
    { t: 'Logaritmik', s: 'log', jenis: 'saklar' },
    { t: 'Kunci rasio harga dan waktu', s: 'rasio', jenis: 'saklar', ket: 'Kemiringan garis tidak berubah saat grafik diperbesar.' },
    { t: 'Skala dari harga saja', k: 'hargaSaja', jenis: 'saklar', ket: 'Garis indikator tidak ikut menentukan skalanya.' },
    { judul: 'Label dan garis harga' },
    { t: 'Harga terakhir', k: 'akhir', jenis: 'pilih' },
    { t: 'Kode di label harga', k: 'akhirNama', jenis: 'saklar', kalau: p => ['semua', 'label'].includes(p.tampil.akhir) },
    { t: 'Penutupan sebelumnya', k: 'kemarin', jenis: 'pilih' },
    { t: 'Tertinggi dan terendah', k: 'ujung', jenis: 'pilih', ket: 'Dari bar yang terlihat di layar.' },
    { t: 'Label nilai indikator', k: 'labelInd', jenis: 'saklar' },
    { judul: 'Skala tanggal' },
    { t: 'Format tanggal', k: 'format', jenis: 'pilih' },
    { t: 'Nama hari', k: 'hari', jenis: 'saklar' },
  ] },
  { k: 'kanvas', nama: 'Kanvas', ikon: 'kanvas', isi: [
    { judul: 'Latar' },
    { t: 'Latar', k: 'latar', jenis: 'pilih', warna: ['latar'], warnaLagi: p => (p.tampil.latar === 'gradasi' ? ['latar2'] : []) },
    { t: 'Garis bantu tegak', k: 'tegak', jenis: 'saklar', warna: ['tegak'] },
    { t: 'Garis bantu datar', k: 'datar', jenis: 'saklar', warna: ['datar'] },
    { t: 'Garis antarpanel', jenis: 'warna', warna: ['pemisah'] },
    { t: 'Watermark', k: 'airmark', jenis: 'pilih', warnaLagi: p => (p.tampil.airmark === 'mati' ? [] : ['airmark']) },
    { judul: 'Crosshair' },
    { t: 'Tampilkan', k: 'silang', jenis: 'saklar', warna: ['silang'] },
    { t: 'Gaya garis', k: 'silangGaya', jenis: 'pilih', kalau: p => p.tampil.silang },
    { t: 'Tebal garis', k: 'silangTebal', jenis: 'pilih', kalau: p => p.tampil.silang },
    { judul: 'Skala' },
    { t: 'Tulisan skala', k: 'ukuran', jenis: 'pilih', warna: ['teks'] },
    { t: 'Garis skala', jenis: 'warna', warna: ['skala'] },
    { judul: 'Margin' },
    { t: 'Atas', k: 'atas', jenis: 'pilih' },
    { t: 'Bawah', k: 'bawah', jenis: 'pilih' },
    { t: 'Kanan', k: 'kanan', jenis: 'pilih' },
    { judul: 'Tombol' },
    { t: 'Tombol geser dan perbesar', k: 'navigasi', jenis: 'saklar' },
  ] },
];
/** Baris yang tampil untuk satu grafik; judul yang tidak punya isi ikut hilang. */
export function barisTampil(isi, p) {
  const ada = isi.filter(b => !b.kalau || b.kalau(p));
  return ada.filter((b, i) => !b.judul || (ada[i + 1] && !ada[i + 1].judul));
}

/**
 * Letak label harga yang berdempetan: urutannya menurut harga tetap, jaraknya paling sedikit `sela`, dan semuanya di antara `atas` dan `bawah`.
 * `ys` urut dari yang terpenting. Yang pertama diam di tempatnya selama ruangnya cukup; kalau tidak muat semua, yang paling akhir jadi null.
 */
export function letakLabel(ys, sela, atas, bawah) {
  const muat = Math.max(1, Math.floor((bawah - atas) / sela) + 1), urut = ys.map((y, i) => ({ i, y })).slice(0, muat).sort((a, b) => a.y - b.y || a.i - b.i), pusat = urut.findIndex(d => d.i === 0), hasil = ys.map(() => null);
  for (let k = pusat - 1; k >= 0; k--) urut[k].y = Math.min(urut[k].y, urut[k + 1].y - sela);
  for (let k = pusat + 1; k < urut.length; k++) urut[k].y = Math.max(urut[k].y, urut[k - 1].y + sela);
  // yang terdorong keluar ditarik masuk lagi, dan yang di sebelahnya ikut bergeser
  urut.forEach((d, k) => { d.y = Math.max(d.y, k ? urut[k - 1].y + sela : atas); });
  for (let k = urut.length - 1; k >= 0; k--) urut[k].y = Math.min(urut[k].y, k < urut.length - 1 ? urut[k + 1].y - sela : bawah);
  urut.forEach(d => { hasil[d.i] = d.y; }); return hasil;
}

/* ---------- simpanan ---------- */
export const TEMPLAT_MAKS = 20;
const gudang = () => { try { return globalThis.localStorage ?? null; } catch { return null; } };
const kunciUntuk = (jenis, akun) => `avGrafik.${jenis}.v1:${akun ?? 'tamu'}`;
function ambil(kunci) { try { return JSON.parse(gudang()?.getItem(kunci) ?? 'null'); } catch { return null; } }
function taruh(kunci, isi) { try { gudang().setItem(kunci, JSON.stringify(isi)); return true; } catch { return false; } }
export const bacaTampilan = akun => rapikan(ambil(kunciUntuk('tampilan', akun)));
export const simpanTampilan = (akun, t) => taruh(kunciUntuk('tampilan', akun), rapikan(t));
export function bacaTemplat(akun) {
  const d = ambil(kunciUntuk('templat', akun)); if (!Array.isArray(d)) return [];
  return d.filter(x => x && typeof x.nama === 'string' && x.nama.trim()).slice(0, TEMPLAT_MAKS).map(x => ({ nama: x.nama.trim().slice(0, 30), isi: rapikan(x.isi) }));
}
/** Templat bernama sama diganti isinya. Mengembalikan daftar barunya, atau null kalau tidak bisa disimpan. */
export function simpanTemplat(akun, nama, isi) {
  const n = String(nama ?? '').trim().slice(0, 30), lama = bacaTemplat(akun); if (!n) return null;
  const baru = { nama: n, isi: rapikan(isi) }, k = lama.findIndex(x => x.nama.toLowerCase() === n.toLowerCase()), d = k < 0 ? [...lama, baru] : lama.map((x, i) => (i === k ? baru : x));
  return d.length <= TEMPLAT_MAKS && taruh(kunciUntuk('templat', akun), d) ? d : null;
}
export function hapusTemplat(akun, nama) { const d = bacaTemplat(akun).filter(x => x.nama !== nama); taruh(kunciUntuk('templat', akun), d); return d; }

/** Warna palet yang paling jarang dipakai; kalau sama banyak, yang paling depan di palet. */
export const warnaJarang = (palet, terpakai) => { const n = palet.map(c => terpakai.filter(x => x === c).length); return palet[n.indexOf(Math.min(...n))]; };
