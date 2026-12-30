/**
 * Menyusun arus laba rugi (diagram Sankey) langsung dari baris xlsx IDX yang sudah dibaca PembacaLaporan.
 * Tiap akun yang berisi angka jadi satu node. Bank, asuransi, pembiayaan, dan emiten umum punya tahap masing-masing,
 * mengikuti lembar laporannya. Tidak ada angka yang ditebak: kalau rincian tidak pas dengan jumlah di laporan,
 * selisihnya jadi node sendiri.
 *
 * Masukannya jawaban /api/terminal/laporan-keuangan dengan periode=kumulatif. TTM = setahun + sejak awal tahun ini - periode sama tahun lalu.
 */
const JUMLAH = { bruto: 'jumlah_laba_bruto', operasional: 'jumlah_laba_operasional', pajak: 'jumlah_laba_rugi_sebelum_pajak_penghasilan', bersih: 'jumlah_laba_rugi' };
const INDUK = 'laba_rugi_yang_dapat_diatribusikan_ke_entitas_induk', NONPENGENDALI = 'laba_rugi_yang_dapat_diatribusikan_ke_kepentingan_non_pengendali';

/** Akun yang mengurangi laba walaupun ditulis positif di xlsx. Hasilnya tetap diuji ke jumlah tiap laporan, lihat `tandai`. */
const PENGURANG = /^(beban|premi (reasuransi|retrosesi)|pembentukan|penyisihan|bahan baku|ujrah dibayar|kerugian lainnya|kenaikan \(penurunan\) (estimasi liabilitas klaim|liabilitas (manfaat|pemegang)|provisi))/i;
/** Akun yang hanya bisa bertambah sepanjang tahun, jadi angka negatif berarti isinya dipindah ke akun lain di salah satu laporan. */
const BRUTO = b => /^(pendapatan|penjualan|premi|beban|penerimaan)\b/i.test(b) && !/\(|kurs|nilai wajar|pajak|bukan operasional|lainnya|bersih|penurunan nilai/i.test(b);

const CADANGAN = /penyisihan|penurunan nilai|estimasi kerugian/i, BUNGA = /^(beban bunga|beban bagi hasil|hak pihak ketiga)/i;
const ASURANSI = /^(beban (klaim|asuransi|komisi asuransi|akuisisi)|klaim|premi|ujrah dibayar|(kenaikan|penurunan) \((penurunan|kenaikan)\) (estimasi liabilitas|liabilitas|provisi|premi|pendapatan premi))/i;
/** Pos di bawah laba usaha untuk emiten umum. */
const BUKAN_USAHA = /^(pendapatan (dividen|bunga|investasi|keuangan)|beban (bunga|pajak final)|bagian atas laba|keuntungan \(kerugian\) (selisih kurs|perubahan nilai wajar|dari transaksi perdagangan efek|atas instrumen))/i;
const MASUK = /^(pendapatan|penerimaan|keuntungan|premi penjaminan|pemulihan|bagian atas|penjualan)/i;

/**
 * Tahap tiap jenis laporan. `pokok` memilih akun sumber di kiri, lalu tiap tahap mengambil akun yang cocok dan belum terpakai.
 * `sampai` = tahap itu menampung semua sisa akun sampai baris jumlah tersebut, dan hasilnya harus sama dengan jumlah di laporan.
 * [nama kalau untung, nama kalau rugi, gabungan beban di Ringkas, gabungan pendapatan di Ringkas]
 * `lewat` = di versi padat (Ringkas di HP) tahap ini tidak jadi node hasil, posnya langsung masuk tahap berikutnya.
 */
const SUSUNAN = {
  umum: {
    pokok: b => /^penjualan dan pendapatan usaha/i.test(b), nama: 'Pendapatan', dasar: 'pendapatan',
    tahap: [
      { nama: ['Laba bruto', 'Rugi bruto', 'Beban pokok', 'Pendapatan lain'], sampai: 'bruto' },
      { nama: ['Laba usaha', 'Rugi usaha', 'Beban usaha', 'Pendapatan usaha lain'], ambil: b => !BUKAN_USAHA.test(b), hitungan: true },
      { nama: ['Laba sebelum pajak', 'Rugi sebelum pajak', 'Beban bunga & lainnya', 'Pendapatan lain-lain'], sampai: 'pajak', lewat: true },
    ],
  },
  bank: {
    pokok: b => /^(pendapatan bunga|pendapatan pengelolaan dana oleh bank)/i.test(b), nama: 'Pendapatan bunga & syariah', dasar: 'pendapatan bunga',
    tahap: [
      { nama: ['Pendapatan bunga bersih', 'Beban bunga bersih', 'Beban bunga', 'Pendapatan bunga lain'], ambil: b => BUNGA.test(b), hitungan: true, syariah: 'Bagi hasil bersih' },
      { nama: ['Pendapatan operasional', 'Rugi pendapatan operasional', 'Klaim & rugi perdagangan', 'Pendapatan nonbunga'], ambil: b => !CADANGAN.test(b) && (MASUK.test(b) || ASURANSI.test(b)), hitungan: true, lewat: true },
      { nama: ['Laba sebelum pencadangan', 'Rugi sebelum pencadangan', 'Beban operasional', 'Pendapatan lain'], ambil: b => !CADANGAN.test(b), hitungan: true, lewat: true },
      { nama: ['Laba operasional', 'Rugi operasional', 'Pencadangan (CKPN)', 'Pemulihan pencadangan'], sampai: 'operasional' },
      { nama: ['Laba sebelum pajak', 'Rugi sebelum pajak', 'Beban nonoperasional', 'Pendapatan nonoperasional'], sampai: 'pajak', lewat: true },
    ],
  },
  asuransi: {
    pokok: b => /^pendapatan dari premi asuransi/i.test(b), nama: 'Premi asuransi', dasar: 'premi asuransi',
    tahap: [
      { nama: ['Premi bersih', 'Premi bersih negatif', 'Premi reasuransi', 'Penyesuaian premi'], ambil: b => /premi/i.test(b), hitungan: true },
      { nama: ['Total pendapatan', 'Rugi pendapatan', 'Rugi investasi & lainnya', 'Investasi & lainnya'], ambil: b => /^(pendapatan|penerimaan|laba|penghasilan|keuntungan)/i.test(b), hitungan: true, lewat: true },
      { nama: ['Hasil setelah klaim', 'Rugi setelah klaim', 'Klaim & komisi', 'Klaim reasuransi'], ambil: b => !/^beban (umum|bunga)/i.test(b), hitungan: true, lewat: true },
      { nama: ['Laba sebelum pajak', 'Rugi sebelum pajak', 'Beban umum & bunga', 'Pendapatan lain'], sampai: 'pajak' },
    ],
  },
  pembiayaan: {
    pokok: (b, v) => v > 0 && MASUK.test(b), nama: 'Total pendapatan', dasar: 'total pendapatan',
    tahap: [
      { nama: ['Pendapatan setelah bunga', 'Rugi setelah bunga', 'Beban bunga', 'Pendapatan lain'], ambil: b => BUNGA.test(b), hitungan: true },
      { nama: ['Laba sebelum pencadangan', 'Rugi sebelum pencadangan', 'Beban operasional', 'Pendapatan lain'], ambil: b => !CADANGAN.test(b), hitungan: true, lewat: true },
      { nama: ['Laba sebelum pajak', 'Rugi sebelum pajak', 'Pencadangan (CKPN)', 'Pemulihan pencadangan'], sampai: 'pajak' },
    ],
  },
  // Sekuritas, dan emiten tanpa penjualan (perusahaan investasi)
  lain: {
    pokok: (b, v) => v > 0, nama: 'Total pendapatan', dasar: 'total pendapatan',
    tahap: [{ nama: ['Laba sebelum pajak', 'Rugi sebelum pajak', 'Total beban', 'Pendapatan lain'], sampai: 'pajak' }],
  },
};
const JENIS = { 4: 'bank', 5: 'lain', 6: 'asuransi', 8: 'pembiayaan' };

/** Nama pendek untuk label di diagram. Nama lengkap dari xlsx tetap tampil waktu node disentuh. */
const PENDEK = [
  [/^penjualan dan pendapatan usaha$/i, 'Pendapatan'], [/^beban pokok penjualan dan pendapatan$/i, 'Beban pokok penjualan'],
  [/^pendapatan pengelolaan dana oleh bank sebagai mudharib$/i, 'Pendapatan syariah'], [/^hak pihak ketiga atas bagi hasil.*$/i, 'Bagi hasil ke nasabah'],
  [/^pendapatan dari premi asuransi$/i, 'Premi asuransi'], [/^penurunan \(kenaikan\) (pendapatan )?premi.*$/i, 'Perubahan premi'],
  [/^kenaikan \(penurunan\) estimasi liabilitas klaim$/i, 'Estimasi klaim'], [/^kenaikan \(penurunan\) liabilitas manfaat polis.*$/i, 'Manfaat polis masa depan'],
  [/^kenaikan \(penurunan\) liabilitas pemegang polis.*$/i, 'Liabilitas unit-linked'], [/^beban akuisisi dari kontrak asuransi$/i, 'Beban akuisisi asuransi'],
  [/^pendapatan kegiatan penjamin emisi.*$/i, 'Penjaminan & jual efek'], [/^pendapatan kegiatan jasa manajer investasi$/i, 'Jasa manajer investasi'],
  [/^pendapatan pembiayaan transaksi nasabah$/i, 'Pembiayaan nasabah'], [/^pendapatan jasa biro administrasi efek$/i, 'Biro administrasi efek'],
  [/^pendapatan kegiatan jasa penasehat keuangan$/i, 'Jasa penasihat keuangan'],
  [/^pendapatan provisi dan komisi.*$/i, 'Provisi & komisi'], [/^pendapatan transaksi perdagangan$/i, 'Transaksi perdagangan'],
  [/^penerimaan kembali aset yang telah dihapusbukukan$/i, 'Pemulihan hapus buku'],
  [/^(pemulihan|pembentukan) penyisihan kerugian penurunan nilai aset produktif$/i, 'CKPN aset produktif'], [/^(pemulihan|pembentukan) penyisihan kerugian penurunan nilai aset non-produktif$/i, 'CKPN aset nonproduktif'],
  [/^pemulihan penyisihan kerugian penurunan nilai aset keuangan( - .*)?$/i, 'CKPN aset keuangan'], [/^pemulihan penyisihan kerugian penurunan nilai aset non-keuangan( - .*)?$/i, 'CKPN aset nonkeuangan'],
  [/^(pemulihan penyisihan estimasi kerugian atas komitmen.*|pembalikan \(beban\) estimasi kerugian komitmen.*)$/i, 'CKPN komitmen'], [/^pembentukan.*penurunan nilai.*$/i, 'CKPN'],
  [/^pendapatan operasional lainnya$/i, 'Operasional lainnya'], [/^beban umum dan administrasi$/i, 'Umum & administrasi'], [/^beban sewa, pemeliharaan, dan perbaikan$/i, 'Sewa & pemeliharaan'], [/^beban provisi dan komisi$/i, 'Beban provisi & komisi'],
  [/^beban gaji dan tunjangan karyawan$/i, 'Gaji & tunjangan'], [/^beban manfaat karyawan$/i, 'Beban karyawan'], [/^beban penyusutan.*$/i, 'Penyusutan & amortisasi'],
  [/^beban tiket, penjualan, dan promosi$/i, 'Penjualan & promosi'], [/^bahan baku dan barang habis pakai$/i, 'Bahan baku'], [/^beban pemeliharaan dan perbaikan$/i, 'Pemeliharaan & perbaikan'],
  [/^beban bunga dan keuangan$/i, 'Beban bunga & keuangan'], [/^pendapatan bunga dan keuangan$/i, 'Bunga & keuangan'],
  [/^pendapatan dari (.*)$/i, (_, x) => x[0].toUpperCase() + x.slice(1).replace(' dan ', ' & ')], [/^pendapatan bersih investasi$/i, 'Hasil investasi'],
  [/^pendapatan \(beban\) pajak$/i, 'Pajak penghasilan'], [/^laba \(rugi\) dari operasi yang dihentikan$/i, 'Operasi yang dihentikan'],
];
const BERTANDA = [
  [/selisih kurs/i, 'selisih kurs'], [/entitas asosiasi/i, 'entitas asosiasi'], [/ventura bersama/i, 'ventura bersama'], [/transaksi perdagangan efek/i, 'jual beli efek'], [/perubahan nilai wajar efek/i, 'nilai wajar efek'],
  [/derivatif/i, 'derivatif'], [/pelepasan aset tetap/i, 'pelepasan aset'], [/agunan/i, 'pelepasan agunan'], [/lainnya/i, 'lainnya'],
];
export function namaPendek(nama, nilai) {
  if (/^(keuntungan \(kerugian\)|bagian atas laba \(rugi\))/i.test(nama)) {
    const x = BERTANDA.find(([r]) => r.test(nama));
    if (x) return `${nilai < 0 ? 'Rugi' : 'Untung'} ${x[1]}`;
  }
  if (/^pendapatan \(beban\) pajak$/i.test(nama) && nilai > 0) return 'Manfaat pajak';
  if (/^(pendapatan|beban) bukan operasional$/i.test(nama)) return `${nilai < 0 ? 'Beban' : 'Pendapatan'} nonoperasional`;
  if (/^laba \(rugi\) dari operasi yang dihentikan$/i.test(nama)) return `${nilai < 0 ? 'Rugi' : 'Laba'} operasi dihentikan`;
  const cocok = PENDEK.find(([r]) => r.test(nama)), pendek = cocok ? nama.replace(cocok[0], cocok[1]) : nama;
  if (/^CKPN/.test(pendek)) return nilai > 0 ? `Pemulihan ${pendek}` : pendek;
  // Saldo neto yang berlawanan dengan nama akunnya: pendapatan yang mengurangi laba disebut beban, dan sebaliknya, supaya tidak terbaca terbalik.
  const masuk = /^(pendapatan(?! \(beban)|penerimaan|penjualan|keuntungan lainnya)/i.test(nama), beban = /^(beban|kerugian lainnya)/i.test(nama);
  if (!(masuk && nilai < 0) && !(beban && nilai > 0)) return pendek;
  const inti = pendek.replace(/^(pendapatan|penerimaan|beban|keuntungan|kerugian|hasil) /i, '').replace(/^[A-Z](?=[a-z])/, h => h.toLowerCase());
  if (/investasi$/i.test(inti)) return `${nilai < 0 ? 'Rugi' : 'Hasil'} ${inti} (neto)`;
  if (/lainnya$|^(bunga|keuangan)/i.test(inti)) return `${nilai < 0 ? 'Beban' : 'Pendapatan'} ${inti} (neto)`;
  return `Pengurang ${masuk ? '' : 'beban '}${inti} (neto)`;
}
/** Akun dua arah yang namanya tidak menyebut arahnya. Kalau mengurangi laba, angkanya diberi tanda minus. */
const DUA_ARAH = /^((kenaikan|penurunan) \((penurunan|kenaikan)\)|klaim (reasuransi|retrosesi))/i;

const urutan = p => { const [y, q] = p.kunci.split('-').map(Number); return { y, q }; };
const label = (y, q) => `${q}Q${String(y % 100).padStart(2, '0')}`;

/** Laporan mana yang dijumlahkan untuk periode yang diminta. Laporan dengan mata uang yang diubah tidak dicampur. */
export function pilihKolom(periode, basis) {
  const ada = new Map(periode.map((p, i) => [p.kunci, i])), sama = (...i) => new Set(i.map(n => periode[n].kurs === undefined)).size === 1;
  if (!periode.length) return null;
  if (basis === 'ytd') {
    const { y, q } = urutan(periode[0]);
    return { pakai: [[0, 1]], per: `${q === 4 ? 'FY' : `${q * 3}M`}${String(y % 100).padStart(2, '0')} · ${q === 4 ? 'setahun penuh' : 'sejak awal tahun'}`, cara: periode[0].label, akhir: label(y, q), kuartal: q };
  }
  if (basis === 'q') {
    const { y, q } = urutan(periode[0]), lalu = ada.get(`${y}-${q - 1}`);
    if (q === 1) return { pakai: [[0, 1]], per: `${label(y, 1)} · kuartalan`, cara: periode[0].label, akhir: label(y, 1), kuartal: 1 };
    if (lalu !== undefined && sama(0, lalu)) return { pakai: [[0, 1], [lalu, -1]], per: `${label(y, q)} · kuartalan`, cara: `${periode[0].label} − ${periode[lalu].label}`, akhir: label(y, q), kuartal: 1 };
  } else {
    for (let i = 0; i < periode.length; i++) {
      const { y, q } = urutan(periode[i]);
      if (q === 4) return { pakai: [[i, 1]], per: `TTM (${label(y, 1)}–${label(y, 4)})`, cara: periode[i].label, akhir: label(y, 4), kuartal: 4 };
      const setahun = ada.get(`${y - 1}-4`), lalu = ada.get(`${y - 1}-${q}`);
      if (setahun !== undefined && lalu !== undefined && sama(i, setahun, lalu)) {
        return { pakai: [[i, 1], [setahun, 1], [lalu, -1]], per: `TTM (${label(y - 1, q + 1)}–${label(y, q)})`, cara: `${periode[setahun].label} + ${periode[i].label} − ${periode[lalu].label}`, akhir: label(y, q), kuartal: 4 };
      }
    }
  }
  const { y, q } = urutan(periode[0]);
  return { pakai: [[0, 1]], per: `${q * 3}M ${y} · sejak awal tahun`, cara: periode[0].label, akhir: label(y, q), kuartal: q };
}

/**
 * Kurs untuk menampilkan diagram laporan dolar dalam rupiah, sama dengan menu Finansial: satu kuartal memakai kurs rata-rata kuartal itu, angka sejak
 * awal tahun memakai rata-rata kurs kuartal-kuartalnya. TTM menjumlahkan tiga laporan dengan kursnya masing-masing, ditimbang dengan pendapatannya.
 * Seluruh diagram memakai satu kurs, jadi jumlah akunnya tetap pas.
 * @param pakai [[letak periode, 1 | -1]]
 * @param pendapatan pendapatan tiap laporan di pakai, urutannya sama
 * @param kurs { '2026-1': kurs rata-rata }
 * @returns null kalau kurs salah satu kuartalnya belum ada
 */
export function kursArus(periode, pakai, pendapatan, kuartal, kurs) {
  const rata = ({ y, q }, dari = 1) => { let n = 0; for (let i = dari; i <= q; i++) { const k = Number(kurs?.[`${y}-${i}`]); if (!(k > 0)) return null; n += k; } return n / (q - dari + 1); };
  const p = pakai.map(([i]) => urutan(periode[i]));
  if (kuartal === 1) return rata(p[0], p[0].q);
  const k = p.map(x => rata(x)), jumlah = f => pakai.reduce((a, [, t], i) => a + t * f(i), 0), total = jumlah(i => pendapatan[i]);
  if (k.some(x => x === null)) return null;
  return pakai.length > 1 && total > 0 ? jumlah(i => pendapatan[i] * k[i]) / total : k[0];
}

/**
 * Pendapatan per segmen operasi dari catatan laporan keuangan resmi (xlsx IDX tidak memuat tabelnya, lihat resources/data/segmen-operasi.json).
 * Catatan itu kumulatif sejak awal tahun, jadi TTM dan satu kuartal dihitung dengan cara yang sama seperti akunnya. Satu laporan saja tidak ada catatannya,
 * nama segmennya berubah, atau jumlahnya tidak sama dengan pendapatan di xlsx: tidak ditampilkan.
 * @param pakai [[kunci periode, 1 | -1]]
 */
export function segmenOperasi(daftar, pakai, pendapatan, uang) {
  const isi = pakai.map(([k, t]) => [daftar?.find(x => x.periode === k), t]);
  if (!isi.length || isi.some(([x]) => !x || x.mata_uang !== uang)) return null;
  const nama = isi[0][0].segmen.map(x => x.nama), jumlah = f => isi.reduce((a, [x, t]) => a + t * f(x) * x.satuan, 0);
  if (isi.some(([x]) => x.segmen.length !== nama.length || nama.some(n => !x.segmen.some(y => y.nama === n)))) return null;
  // Segmen yang belum berpendapatan di periode itu (ditulis strip di laporannya) tidak diberi node
  const segmen = nama.map(n => ({ nama: n, v: jumlah(x => x.segmen.find(y => y.nama === n).nilai) })).filter(x => x.v), eliminasi = jumlah(x => x.eliminasi ?? 0);
  const batas = isi.reduce((a, [x]) => a + x.satuan * (nama.length + 1), 0);
  if (segmen.length < 2 || segmen.some(x => x.v < 0) || eliminasi > 0 || Math.abs(segmen.reduce((a, x) => a + x.v, 0) + eliminasi - pendapatan) > batas) return null;
  return { segmen, eliminasi, sumber: [...new Set(isi.map(([x]) => x.sumber))].join('; ') };
}

/**
 * Segmen operasi untuk diagram dari ringkasan kuartalan, selama xlsx emitennya belum masuk. Ringkasan selalu dalam rupiah, jadi laporan rupiah
 * harus sama dengan pendapatannya (selisih paling banyak 1%), dan laporan dolar dirupiahkan dengan kurs yang sama seperti pendapatan di ringkasan itu.
 * Kurs yang tidak masuk akal berarti periodenya tidak sama: tidak ditampilkan.
 * @param nomor kuartal terakhir, tahun dua angka * 4 + kuartal
 * @param banyak 4 untuk TTM, 1 untuk satu kuartal
 */
export function segmenRingkasan(daftar, nomor, banyak, rupiah) {
  if (!daftar?.length || !(rupiah > 0) || !nomor || ![1, 4].includes(banyak)) return null;
  const q = (nomor - 1) % 4 + 1, y = 2000 + (nomor - q) / 4, k = (t, n) => `${t}-${n}`;
  const pakai = banyak === 4 ? (q === 4 ? [[k(y, 4), 1]] : [[k(y, q), 1], [k(y - 1, 4), 1], [k(y - 1, q), -1]]) : q === 1 ? [[k(y, 1), 1]] : [[k(y, q), 1], [k(y, q - 1), -1]];
  const isi = pakai.map(([p, t]) => [daftar.find(x => x.periode === p), t]);
  if (isi.some(([x]) => !x)) return null;
  const uang = isi[0][0].mata_uang, jumlah = isi.reduce((a, [x, t]) => a + t * x.konsolidasi * x.satuan, 0), s = segmenOperasi(daftar, pakai, jumlah, uang), kurs = rupiah / jumlah;
  if (!s || (uang === 'IDR' ? Math.abs(kurs - 1) > 0.01 : uang !== 'USD' || kurs < 14000 || kurs > 19000)) return null;
  return { segmen: s.segmen.map(x => ({ nama: x.nama, v: x.v * kurs })), eliminasi: s.eliminasi * kurs, sumber: s.sumber, kurs: uang === 'USD' ? kurs : null };
}

/** Label jumlah, dan label induk yang rinciannya bisa ada di baris lain. */
const JENIS_JUMLAH = /^(tipe pendapatan|type of revenue|jumlah( pendapatan)?|total( revenue)?|subtotal|penjualan dan pendapatan usaha|sales and revenue)$/i;
const JENIS_INDUK = /^(pendapatan dari (produk|jasa)|pendapatan (produk|jasa)|revenue from (products|services)|(total|jumlah) (produk|jasa))$/i;
const JENIS_SAMA = { ethanol: 'Etanol', 'carbon dioxide': 'Karbon dioksida', fertilizer: 'Pupuk', fertilizers: 'Pupuk', others: 'Lainnya', other: 'Lainnya', 'lain lain': 'Lainnya', lainnya: 'Lainnya', coal: 'Batubara', 'coal sales': 'Penjualan batubara', logistics: 'Logistik', gold: 'Emas', 'nickel ore': 'Bijih nikel', ferronickel: 'Feronikel' };

/** Porsi tiap jenis pendapatan di satu laporan, atau null kalau jumlahnya beda lebih dari 1% dengan pendapatan laporan itu. Satuannya boleh beda kelipatan seribu. */
function porsiJenis(segmen, pendapatan) {
  if (!(pendapatan > 0)) return null;
  const semua = (segmen || []).map(x => ({ nama: String(x?.name ?? x?.label ?? '').replace(/\(\s*\)|\[\s*\]/g, ' ').replace(/\s+/g, ' ').replace(/^[\s.,;:-]+|[\s.,;:-]+$/g, ''), v: Number(x?.value ?? x?.val ?? 0) })).filter(x => x.nama && x.v > 0 && !JENIS_JUMLAH.test(x.nama));
  for (const isi of [semua, semua.filter(x => !JENIS_INDUK.test(x.nama))]) {
    const jumlah = isi.reduce((a, x) => a + x.v, 0);
    if (!jumlah || ![1, 1e3, 1e6, 1e9, 1e-3, 1e-6, 1e-9].some(k => Math.abs(jumlah * k / pendapatan - 1) <= 0.01)) continue;
    const hasil = new Map();
    for (const x of isi) {
      const kata = x.nama.toLowerCase().replace(/[^\p{L}\p{N}\s]+/gu, ' ').replace(/\b(service|product)s\b/g, '$1').replace(/\s+/g, ' ').trim(), nama = JENIS_SAMA[kata] ?? x.nama, k = nama.toLowerCase() === x.nama.toLowerCase() ? kata : nama.toLowerCase();
      hasil.set(k, { nama: hasil.get(k)?.nama ?? nama, porsi: (hasil.get(k)?.porsi ?? 0) + x.v / jumlah });
    }
    return hasil;
  }
  return null;
}

/** Salah ketik satu huruf di satu kata panjang, misalnya "jasa kontruksi" dan "jasa konstruksi". Istilah yang memang berbeda tidak disamakan. */
function salahKetik(a, b) {
  const x = a.split(' '), y = b.split(' '), beda = x.flatMap((k, i) => (k === y[i] ? [] : [i]));
  if (x.length !== y.length || beda.length !== 1) return false;
  const [p, q] = [x[beda[0]], y[beda[0]]].sort((m, n) => m.length - n.length), i = [...q].findIndex((h, n) => h !== p[n]);
  return p.length >= 5 && !/\d/.test(p + q) && q.length - p.length <= 1 && (p.length === q.length ? p.slice(i + 1) : p.slice(i)) === q.slice(i + 1);
}

/**
 * Pendapatan per jenis dari catatan xlsx (kolom rev_segments). Catatannya kumulatif sejak awal tahun, jadi TTM dan satu kuartal dihitung dari
 * laporan yang sama seperti akunnya. Yang dipakai porsinya, dan tiap laporan harus cocok sendiri dengan pendapatannya. Kalau susunan jenisnya berubah
 * di antara laporan itu, atau hasil pengurangannya minus, tidak ditampilkan. Paling banyak delapan jenis terbesar yang punya node sendiri, sisanya digabung.
 * @param isi [{ segmen: [{name, value}], pendapatan, t: 1 | -1, lapor }] lapor = pendapatan dalam mata uang laporan, kalau pendapatan sudah dirupiahkan
 * @returns [{ nama, porsi }] atau null
 */
export function jenisPendapatan(isi) {
  const kolom = isi.map(x => porsiJenis(x.segmen, x.lapor ?? x.pendapatan)), total = isi.reduce((a, x) => a + x.t * x.pendapatan, 0);
  if (!isi.length || kolom.some(x => !x) || !(total > 0)) return null;
  // Nama yang sama tapi salah ketik di salah satu laporan disatukan, asal keduanya tidak pernah muncul di laporan yang sama
  const nama = () => [...new Set(kolom.flatMap(x => [...x.keys()]))];
  for (const a of nama()) for (const b of nama()) {
    if (a === b || !salahKetik(a, b) || !kolom.some(x => x.has(a)) || kolom.some(x => x.has(a) && x.has(b))) continue;
    for (const x of kolom) if (x.has(b)) { x.set(a, x.get(b)); x.delete(b); }
  }
  const besar = [], kecil = [];
  for (const k of nama()) {
    const ada = kolom.filter(x => x.has(k)).map(x => x.get(k)), porsi = isi.reduce((a, x, n) => a + x.t * x.pendapatan * (kolom[n].get(k)?.porsi ?? 0), 0) / total;
    if (porsi < -0.005 || (ada.length < kolom.length && ada.some(x => x.porsi > 0.02))) return null;
    (porsi < 0.005 || ada.length < kolom.length ? kecil : besar).push({ nama: ada[0].nama, porsi });
  }
  besar.sort((a, b) => b.porsi - a.porsi);
  kecil.push(...besar.splice(8));
  const sisa = 1 - besar.reduce((a, x) => a + x.porsi, 0), lain = besar.find(x => x.nama === 'Lainnya');
  if (sisa > 1e-6 && lain) lain.porsi += sisa;
  else if (sisa > 1e-6) besar.push({ nama: kecil.filter(x => x.porsi > 0).length === 1 ? kecil.find(x => x.porsi > 0).nama : 'Jenis lainnya', porsi: sisa });
  else for (const x of besar) x.porsi /= 1 - sisa;
  return besar.length > 1 ? besar : null;
}

/**
 * Jenis pendapatan untuk rentang kuartal di ringkasan. Pendapatan sejak awal tahun dijumlahkan dari kuartalnya.
 * @param ringkas { nomor: [tahun dua angka * 4 + kuartal], pendapatan: [per kuartal], segmen: [per kuartal], lapor: [pendapatan kumulatif di laporannya] }, sejajar
 * @param acuan pendapatan tiap laporan menurut xlsx, Map nomor => angka; menggantikan pendapatan ringkasan
 */
export function jenisRingkasan(ringkas, nomor, banyak, acuan = null) {
  const q = (nomor - 1) % 4 + 1, awal = nomor - q, pakai = banyak === q ? [[nomor, 1]] : banyak === 4 ? [[nomor, 1], [awal, 1], [nomor - 4, -1]] : banyak === 1 ? [[nomor, 1], [nomor - 1, -1]] : null;
  if (!nomor || !pakai) return null;
  const letak = new Map(ringkas.nomor.map((n, i) => [n, i]));
  const isi = pakai.map(([n, t]) => {
    const i = letak.get(n), mulai = n - (n - 1) % 4, kuartal = Array.from({ length: n - mulai + 1 }, (_, x) => ringkas.pendapatan[letak.get(mulai + x)]);
    if (i === undefined || (acuan ? !acuan.has(n) : kuartal.some(v => v == null))) return null;
    const lapor = ringkas.lapor?.[i];
    return { segmen: ringkas.segmen?.[i], t, pendapatan: acuan ? acuan.get(n) : kuartal.reduce((a, v) => a + Number(v), 0), ...(acuan || !(lapor > 0) ? {} : { lapor: Number(lapor) }) };
  });
  return isi.some(x => !x) ? null : jenisPendapatan(isi);
}

/**
 * Jenis pendapatan dari lembar rincian di xlsx yang sama dengan laba ruginya, untuk semua emiten yang lembarnya terisi.
 * Semua laporan yang dipakai harus punya rincian, mata uangnya sama, dan jumlahnya cocok dengan pendapatan laporan itu.
 * @param daftar jenis_pendapatan dari API: [{ periode: '2026-3', mata_uang, jenis: [{ nama, nilai }] }]
 * @param pakai [[kunci periode, 1 | -1]]
 * @param acuan pendapatan tiap laporan di pakai, urutannya sama
 */
export function jenisLaporan(daftar, pakai, acuan, uang) {
  const isi = pakai.map(([k, t], i) => { const x = (daftar || []).find(d => d.periode === k && d.mata_uang === uang); return x && { t, pendapatan: acuan[i], segmen: x.jenis.map(j => ({ name: j.nama, value: j.nilai })) }; });
  return isi.some(x => !x) ? null : jenisPendapatan(isi);
}

/** Kelipatan angka di laporan: file "Jutaan" semua angkanya habis dibagi sejuta. Dipakai untuk batas pembulatan. */
const kelipatan = angka => [1e9, 1e6, 1e3].find(k => angka.every(v => v % k === 0)) ?? 1;

/**
 * Tanda tiap akun di satu laporan. Aturan umumnya dari namanya, lalu diuji: jumlah semua akun harus sama dengan laba sebelum pajak.
 * Sebagian emiten menulis satu beban dengan tanda terbalik. Kalau membalik tepat satu akun membuat jumlahnya sama persis, akun itu dibalik.
 */
function tandai(baris, i, jumlah) {
  const isi = baris.map(b => {
    const v = b.nilai[i] ?? 0;
    return /^hak pihak ketiga/i.test(b.nama) ? -Math.abs(v) : b.kurang || PENGURANG.test(b.nama) ? -v : v;
  });
  const total = jumlah?.nilai[i];
  if (total == null) return { isi, selisih: null };
  const batas = Math.max(6 * kelipatan([...isi.filter(Boolean), total]), Math.abs(total) * 1e-5), selisih = total - isi.reduce((a, v) => a + v, 0);
  if (Math.abs(selisih) <= batas) return { isi, selisih: 0 };
  const calon = isi.flatMap((v, n) => (v && Math.abs(selisih + 2 * v) <= batas ? [n] : []));
  if (calon.length === 1) { isi[calon[0]] *= -1; return { isi, selisih: 0, dibalik: baris[calon[0]].nama }; }
  return { isi, selisih };
}

/**
 * @param data jawaban /api/terminal/laporan-keuangan?periode=kumulatif
 * @param opsi basis 'ttm' | 'q' | 'ytd'; rinci false = pos sejenis di tiap tahap digabung; padat true = Ringkas dengan tahap sesedikit mungkin, untuk layar HP; segmen = jenis pendapatan dari catatan xlsx, [{nama, porsi}] atau fungsi ({akhir, kuartal, acuan, uang}) => daftar itu, acuan = pendapatan tiap laporan; hanya rincian yang jumlahnya sudah cocok dengan pendapatan, dan hanya kalau segmen operasinya tidak ada
 * @returns null kalau tidak ada laporannya, atau { N, L, per, uang, kurs (untuk merupiahkan laporan dolar, angka di N dan L tetap dolar), dasar, jenis, cara, lembar, cek, catatan }
 */
export function susunArus(data, { basis = 'ttm', rinci = true, padat = false, segmen = null } = {}) {
  const lap = data?.laporan?.income, kolom = lap?.periode?.length ? pilihKolom(lap.periode, basis) : null;
  if (!data?.ada_xlsx || !kolom) return null;
  const { pakai } = kolom, semua = lap.baris, punyaAnak = new Set(semua.map(b => b.induk).filter(Boolean)), per = new Map(semua.map((b, n) => [b.k, { ...b, n }]));
  const jumlah = k => { const b = per.get(JUMLAH[k] ?? k); if (!b || pakai.some(([i]) => b.nilai[i] == null)) return null; return pakai.reduce((a, [i, t]) => a + t * b.nilai[i], 0); };
  const batasPajak = per.get(JUMLAH.pajak)?.n, batasBersih = per.get(JUMLAH.bersih)?.n;
  if (batasPajak === undefined || batasBersih === undefined || jumlah('pajak') === null || jumlah('bersih') === null) return null;

  const akun = semua.map((b, n) => ({ ...b, n })).filter(b => b.peran === 'DETAIL' && !punyaAnak.has(b.k) && b.n < batasBersih && !/komprehensif/i.test(b.nama));
  const atas = akun.filter(b => b.n < batasPajak), catatan = [];
  const kolomTanda = pakai.map(([i]) => tandai(atas, i, per.get(JUMLAH.pajak)));
  const nilaiAtas = new Map(atas.map((b, n) => [b.k, pakai.reduce((a, [, t], j) => a + t * kolomTanda[j].isi[n], 0)]));
  for (const nama of new Set(kolomTanda.map(x => x.dibalik).filter(Boolean))) catatan.push({ jenis: 'tanda', akun: nama });

  const hitung = b => {
    const v = nilaiAtas.has(b.k) ? nilaiAtas.get(b.k) : pakai.reduce((a, [i, t]) => a + t * (b.nilai[i] ?? 0), 0);
    // Akun yang kosong di salah satu laporan dihitung nol di sana dan ditandai bintang.
    const kosong = pakai.some(([i]) => b.nilai[i] == null) && pakai.some(([i]) => b.nilai[i]);
    // Susunannya berganti kalau akunnya ada di laporan yang dikurangkan tapi tidak ada di laporan yang mencakupnya, atau hasilnya bertanda mustahil.
    const balik = pakai.length > 1 && BRUTO(b.nama) && pakai.every(([i]) => (b.nilai[i] ?? 0) >= 0) && v * (PENGURANG.test(b.nama) || b.kurang ? -1 : 1) < 0;
    const isi = j => b.nilai[pakai[j][0]] != null, dikurang = pakai.length > 1 && isi(pakai.length - 1), mencakup = pakai.length > 1 && isi(pakai.length - 2);
    const ket = kosong ? `Kosong di ${pakai.filter(([i]) => b.nilai[i] == null).map(([i]) => lap.periode[i].label).join(' dan ')}, jadi dihitung nol di laporan itu` : null;
    return { k: b.k, nama: b.nama, n: b.n, v, ket, kosong, hilang: balik || (dikurang && !mencakup), muncul: !dikurang && mencakup, sel: b.sel?.[pakai[0][0]] ?? pakai.map(([i]) => b.sel?.[i]).find(s => s != null) ?? null };
  };
  const sisa = atas.map(hitung).filter(b => b.v || b.kosong), lembar = lap.periode[pakai[0][0]].lembar;
  let jenis = JENIS[String(lembar)[0]] ?? 'umum', S = SUSUNAN[jenis];
  const ambilPokok = s => sisa.filter(b => s.pokok(b.nama, b.v) && b.v > 0);
  let pokok = ambilPokok(S);
  if (!pokok.length) { jenis = 'lain'; S = SUSUNAN.lain; pokok = ambilPokok(S); }
  if (!pokok.length) return { kosong: true, per: kolom.per };
  for (const p of pokok) sisa.splice(sisa.indexOf(p), 1);

  const N = [], L = [], cek = [], ukuran = pokok.reduce((a, b) => a + b.v, 0), kecil = Math.max(ukuran * 2e-5, 12 * kelipatan(pakai.flatMap(([i]) => atas.map(b => b.nilai[i]).filter(Boolean))));
  const node = (id, l, c, v, k, o, x = {}) => N.push({ id, l, c, v: Math.abs(v), k, o, signed: k === 'c' && !x.hasil && !x.minus ? Math.abs(v) : v, ...x });
  const penuh = b => ({ penuh: b.nama, sel: b.sel, ket: b.ket });

  // Kiri: rincian sumbernya. Satu sumber saja langsung jadi node utama.
  let kol = 0, utama = 'pokok';
  const kunci = pakai.map(([i, t]) => [lap.periode[i].kunci, t]), operasi = padat ? null : segmenOperasi(data.segmen_operasi, kunci, ukuran, data.mata_uang);
  // Pendapatan tiap laporan yang dipakai, untuk mencocokkan catatannya satu per satu. Nomornya tahun dua angka * 4 + kuartal.
  const acuan = new Map(pakai.map(([i], j) => { const { y, q } = urutan(lap.periode[i]); return [y % 100 * 4 + q, pokok.reduce((a, p) => a + kolomTanda[j].isi[atas.findIndex(b => b.k === p.k)], 0)]; }));
  const porsi = operasi || !['umum', 'bank'].includes(jenis) || !rinci ? null : jenisLaporan(data.jenis_pendapatan, kunci, [...acuan.values()], data.mata_uang) ?? (typeof segmen === 'function' ? segmen({ akhir: kolom.akhir, kuartal: kolom.kuartal, acuan, uang: data.mata_uang }) : segmen);
  const bagian = operasi ? operasi.segmen.map((x, n) => ({ k: `segmen${n}`, nama: x.nama, l: x.nama, v: x.v, asal: `Segmen operasi: ${x.nama}`, ket: operasi.sumber }))
    : porsi?.length > 1 ? porsi.map((x, n) => ({ k: `segmen${n}`, nama: x.nama, l: x.nama, v: x.porsi * ukuran, asal: `Jenis pendapatan: ${x.nama}`, ket: 'Dari catatan rincian pendapatan di xlsx, bukan segmen operasi' }))
    : pokok.length > 1 && !padat ? pokok : [];
  if (bagian.length) {
    bagian.forEach((b, n) => { node(b.k, b.l ?? namaPendek(b.nama, b.v), 0, b.v, 'p', n, b.asal ? { penuh: b.asal, ket: b.ket } : penuh(b)); L.push([b.k, utama, b.v]); });
    kol = 1;
  }
  // Transaksi antarsegmen dihitung dua kali di jumlah segmen, jadi eliminasinya dikurangkan dulu sebelum sampai ke pendapatan konsolidasi.
  const eliminasi = operasi?.eliminasi || 0, namaPokok = bagian.length || pokok.length > 1 || jenis === 'umum' ? S.nama : namaPendek(pokok[0].nama, pokok[0].v);
  const penuhPokok = pokok.length > 1 ? { penuh: `${S.nama} (jumlah ${pokok.length} akun)` } : penuh(pokok[0]);
  node(utama, eliminasi ? 'Jumlah segmen' : namaPokok, kol, ukuran - eliminasi, 'p', 0, { utama: true, ...(eliminasi ? { penuh: 'Jumlah pendapatan segmen sebelum eliminasi', ket: operasi.sumber } : penuhPokok) });

  let v0 = ukuran - eliminasi, titipan = [], nomor = 0;
  const tahap = (nama, isi, akhir, { hitungan = false, lewat = false, penuh: p = null } = {}) => {
    const dasar = v0 + titipan.reduce((a, b) => a + b.v, 0), seharusnya = akhir ?? dasar + isi.reduce((a, b) => a + b.v, 0), selisih = seharusnya - dasar - isi.reduce((a, b) => a + b.v, 0);
    if (akhir !== null && akhir !== undefined) cek.push({ nama: nama[0], laporan: akhir, hitungan: akhir - selisih, selisih, pas: Math.abs(selisih) <= kecil });
    // Kalau susunan akun berganti di tengah periode, akun yang hilang dan yang menggantikannya hanya benar kalau dijumlahkan.
    const campur = isi.some(b => b.hilang) ? isi.filter(b => b.hilang || b.muncul) : [], nilaiCampur = campur.reduce((a, b) => a + b.v, 0);
    let pos = isi.filter(b => !campur.includes(b) && b.v).map(b => ({ ...b, l: namaPendek(b.nama, b.v) + (b.kosong ? ' *' : ''), minus: DUA_ARAH.test(b.nama), ...penuh(b) }));
    if (campur.length && Math.abs(nilaiCampur) > kecil) {
      pos.push({ k: `campur-${campur[0].k}`, v: nilaiCampur, l: campur.length > 1 ? 'Pos berganti susunan' : namaPendek(campur[0].nama, nilaiCampur) + ' *', penuh: campur.map(b => b.nama).join('; '), campur: true, minus: true, sel: null, ket: 'Angkanya dipindah antarakun di tengah periode, jadi hanya jumlahnya yang bisa dipakai' });
    }
    if (Math.abs(selisih) > kecil) pos.push({ k: `selisih-${N.length}`, v: selisih, l: 'Selisih di laporan', penuh: 'Selisih di laporan', selisih: true, minus: true, ket: 'Rincian akunnya tidak pas dengan jumlah yang tertulis di laporan' });
    if (!rinci) {
      const gabung = (isi, l) => (isi.length < 2 ? isi : [{ k: `gabung-${isi[0].k}`, v: isi.reduce((a, b) => a + b.v, 0), l, penuh: isi.map(b => b.penuh ?? b.nama).join('; ') }]);
      pos = [...gabung(pos.filter(b => b.v < 0), nama[2]), ...gabung(pos.filter(b => b.v > 0), nama[3])];
    }
    if (padat && lewat) { titipan.push(...pos); return; }
    pos.unshift(...titipan); titipan = [];
    if (!pos.length && akhir == null) return;
    const rugi = seharusnya < 0, id = `t${++nomor}`, c = kol + 1, beban = pos.filter(b => b.v < 0), masuk = pos.filter(b => b.v > 0), dariRugi = v0 < 0;
    const x = b => ({ penuh: b.penuh, sel: b.sel, ket: b.ket, campur: b.campur, selisih: b.selisih, minus: b.minus });
    const totalBeban = beban.reduce((a, b) => a - b.v, 0), totalMasuk = masuk.reduce((a, b) => a + b.v, 0);
    beban.forEach((b, o) => {
      if (dariRugi) { node(b.k, b.l, c - 1, b.v, 'c', 5 + o, x(b)); L.push([b.k, id, -b.v, -b.v, rugi ? -b.v * -seharusnya / (-v0 + totalBeban) : 0]); }
      else { node(b.k, b.l, c, b.v, 'c', o, x(b)); L.push([utama, b.k, -b.v, totalBeban > v0 ? -b.v * v0 / totalBeban : -b.v, -b.v]); }
    });
    // Pendapatan yang masuk saat hasilnya masih rugi hanya mengecilkan ruginya, jadi alirannya menyempit sampai habis.
    masuk.forEach((b, o) => { node(b.k, b.l, c - 1, b.v, 'p', 25 + o, x(b)); L.push([b.k, id, b.v, b.v, rugi ? 0 : b.v * Math.min(1, seharusnya / (Math.max(0, v0 - totalBeban) + totalMasuk))]); });
    if (rugi && !dariRugi) { node(`${id}-defisit`, `Defisit ${nama[1].replace(/^Rugi /, '')}`, c - 1, seharusnya, 'c', 50, { hasil: true, penuh: `Defisit ${nama[1].replace(/^Rugi /, '')}`, ket: 'Bagian beban yang tidak tertutup pendapatan di tahap ini' }); L.push([`${id}-defisit`, id, -seharusnya]); }
    else if (dariRugi) L.push([utama, id, -v0, -v0, rugi ? v0 * seharusnya / (-v0 + totalBeban) : 0]);
    else if (v0 - totalBeban > 0) L.push([utama, id, v0 - totalBeban, v0 - totalBeban, Math.min(v0 - totalBeban, seharusnya)]);
    node(id, nama[rugi ? 1 : 0], c, seharusnya, rugi ? 'c' : 'p', 9, { utama: true, hasil: true, penuh: p ?? nama[rugi ? 1 : 0], ket: hitungan ? 'Subtotal hitungan dari akun sebelumnya, tidak ada barisnya di xlsx' : null });
    utama = id; kol = c; v0 = seharusnya;
  };

  if (eliminasi) tahap([namaPokok, namaPokok, 'Eliminasi antarsegmen'], [{ k: 'eliminasi', nama: 'Eliminasi antarsegmen', v: eliminasi, ket: operasi.sumber }], ukuran, { penuh: penuhPokok.penuh });
  for (const t of S.tahap) {
    const akhir = t.sampai ? jumlah(t.sampai) : null, batas = t.sampai ? per.get(JUMLAH[t.sampai])?.n : undefined;
    if (t.sampai && (akhir === null || batas === undefined)) continue; // laporan tanpa laba bruto: tahapnya dilewati, akunnya masuk tahap berikutnya
    const batasAtas = t.ambil && jenis === 'bank' ? per.get(JUMLAH.operasional)?.n ?? batasPajak : batasPajak;
    const isi = sisa.filter(b => (t.sampai ? b.n < batas : b.n < batasAtas && t.ambil(b.nama, b.v)));
    for (const b of isi) sisa.splice(sisa.indexOf(b), 1);
    if (!isi.length && akhir === null) continue;
    const nama = t.syariah && pokok.every(b => /mudharib/i.test(b.nama)) ? [t.syariah, 'Bagi hasil bersih negatif', 'Bagi hasil ke nasabah', t.nama[3]] : t.nama;
    tahap(nama, isi, akhir, t);
  }
  tahap(['Laba bersih', 'Rugi bersih', 'Pajak & operasi dihentikan', 'Manfaat pajak & lainnya'], akun.filter(b => b.n > batasPajak).map(hitung).filter(b => b.v || b.kosong), jumlah('bersih'), { penuh: 'Jumlah laba (rugi)' });

  const induk = jumlah(INDUK), lain = jumlah(NONPENGENDALI) ?? (induk === null ? null : jumlah('bersih') - induk);
  if (induk !== null) cek.push({ nama: 'Induk + nonpengendali', laporan: v0, hitungan: induk + lain, selisih: v0 - induk - lain, pas: Math.abs(v0 - induk - lain) <= kecil });
  if (!padat && induk !== null && Math.abs(lain) > Math.abs(v0) * 1e-6) {
    const total = Math.abs(induk) + Math.abs(lain);
    [[INDUK, 'Pemilik entitas induk', induk, 0], [NONPENGENDALI, 'Non-pengendali', lain, 1]].forEach(([k, l, v, o]) => {
      if (!v) return;
      node(k, l, kol + 1, v, v >= 0 ? 'p' : 'c', o, { hasil: true, penuh: per.get(k)?.nama ?? l, sel: per.get(k)?.sel?.[pakai[0][0]] ?? null }); L.push([utama, k, Math.abs(v), Math.abs(v) * Math.min(1, Math.abs(v0) / total), Math.abs(v)]);
    });
  }
  return { N, L, per: kolom.per, cara: kolom.cara, akhir: kolom.akhir, kuartal: kolom.kuartal, lembar, uang: data.mata_uang, kurs: data.mata_uang === 'USD' ? kursArus(lap.periode, pakai, [...acuan.values()], kolom.kuartal, data.kurs) : null, dasar: N.some(n => n.l === 'Pendapatan syariah') ? 'pendapatan syariah' : S.dasar, ukuran, jenis, cek, catatan, rincian: operasi ? 'segmen' : porsi?.length > 1 ? 'jenis' : null, sumberSegmen: operasi?.sumber, file: pakai.map(([i]) => lap.periode[i].file) };
}
