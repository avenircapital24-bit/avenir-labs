/* ------------------------------------------------------------------ *
 * DATA CONTOH
 * Semua orang, kode emiten, judul, harga, dan angka di sini karangan.
 * Yang nyata cuma paket dan harganya (dari researchavenir.com/langganan, dibaca 23 Des 2026), nama sektor, dan jumlah emiten per sektor.
 * Waktu dipasang, ganti isi API.load() dengan data dari server. Bentuk
 * datanya tetap sama, jadi tampilan nggak perlu diubah.
 * ------------------------------------------------------------------ */
const DAY = 864e5, N = 365, T = N - 1;
const TODAY = Date.UTC(2026, 11, 23);
const at = i => new Date(TODAY + (i - T) * DAY);

const API = {
  async load() { return sample(); },
  /* Data satu halaman menu, dipanggil waktu menunya pertama kali dibuka. Kalau gagal, lempar error, nanti muncul tombol Coba lagi. */
  async menu(id) { return menuContoh(id); },
  /* Dipanggil tiap ada tindakan dan ditunggu jawabannya. Layar baru berubah setelah ini selesai. Kalau server menolak, lempar error.
     Pembatalan memakai nama yang sama ditambah ".undo", dengan ref dari jawaban pertama. payload.kunci sama kalau tindakannya diulang, supaya server nggak memproses dua kali. */
  async act(name, payload) { console.info('Tindakan contoh', name, payload); return { demo: true }; },
};

function sample() {
  let seed = 20261223;
  const rnd = () => { seed = seed + 0x6D2B79F5 | 0; let t = Math.imul(seed ^ seed >>> 15, 1 | seed); t = t + Math.imul(t ^ t >>> 7, 61 | t) ^ t; return ((t ^ t >>> 14) >>> 0) / 4294967296; };
  const int = (a, b) => a + Math.floor(rnd() * (b - a + 1));
  const pickBy = (list, w) => { let r = rnd() * list.reduce((s, x) => s + w(x), 0); for (const x of list) if ((r -= w(x)) <= 0) return x; return list.at(-1); };

  /* Paket persis seperti halaman langganan: Pro dan Platinum, bulanan dan tahunan. Diskonnya cuma di paket bulanan. */
  const packages = [
    { id: 'pro_bulan', name: 'Pro Bulanan', price: 249000, months: 1, days: 30, w: 40, promo: T + 8, off: 15 },
    { id: 'pro_tahun', name: 'Pro Tahunan', price: 2249000, months: 12, days: 365, w: 10, promo: null, off: 0 },
    { id: 'plat_bulan', name: 'Platinum Bulanan', price: 549000, months: 1, days: 30, w: 26, promo: T + 7, off: 15 },
    { id: 'plat_tahun', name: 'Platinum Tahunan', price: 4949000, months: 12, days: 365, w: 7, promo: null, off: 0 },
  ];
  const P = Object.fromEntries(packages.map(p => [p.id, p])), harga = (p, promo) => Math.round(p.price * (promo ? 1 - p.off / 100 : 1));

  /* ---- Riset dan artikel ---- */
  const authors = ['Nadira S.', 'Bagas P.', 'Tim Avenir', 'Laras W.', 'Yudha M.', 'Citra A.'];
  const titles = [
    ['r', 'Emiten ritel di tengah daya beli yang melambat', 'Consumer Cyclicals'], ['r', 'Membedah arus kas kontraktor tambang 9M26', 'Energy'], ['a', 'Cara membaca laba yang naik saat kas turun', 'Edukasi'],
    ['a', 'BI Rate ditahan, sektor mana yang bernapas', 'Makro & Ekonomi'], ['r', 'Bank menengah dan perang bunga deposito', 'Financials'], ['a', 'Rights issue, kapan investor lama dirugikan', 'Aksi Korporasi'],
    ['r', 'Menara telekomunikasi setelah konsolidasi operator', 'Infrastructures'], ['a', 'Lima pos neraca yang sering dilewatkan', 'Edukasi'], ['r', 'Prospek produsen kertas saat harga pulp pulih', 'Basic Materials'],
    ['a', 'Rupiah melemah, siapa yang menanggung biayanya', 'Makro & Ekonomi'], ['r', 'Rumah sakit swasta dan ruang tumbuh BPJS', 'Healthcare'], ['a', 'Bedah prospektus IPO dalam 30 menit', 'Analisis Saham'],
    ['r', 'Sawit 4Q26, volume pulih tapi biaya ikut naik', 'Consumer Non-Cyclicals'], ['a', 'Free float baru dan dampaknya ke indeks', 'Market Insight'], ['r', 'Kawasan industri dan gelombang data center', 'Properties & Real Estate'],
    ['a', 'Membaca transaksi afiliasi tanpa tersesat', 'Edukasi'], ['r', 'Pelayaran batu bara, tarif angkut lewat puncak', 'Transportation & Logistic'], ['a', 'APBN 2027 dan emiten yang bergantung proyek', 'Makro & Ekonomi'],
    ['r', 'Produsen semen menunggu proyek pemerintah', 'Basic Materials'], ['a', 'Buyback, sinyal murah atau sekadar kosmetik', 'Aksi Korporasi'], ['r', 'Distribusi farmasi dengan margin setipis kertas', 'Healthcare'],
    ['a', 'Menghitung nilai wajar bank pakai PBV dan ROE', 'Analisis Saham'], ['r', 'Unggas, harga jagung menentukan semuanya', 'Consumer Non-Cyclicals'], ['a', 'Dividen besar yang dibayar dari utang', 'Analisis Saham'],
    ['r', 'Energi terbarukan, kontrak panjang dan utang besar', 'Energy'], ['a', 'Tiga skenario IHSG menuju 1Q27', 'Market Insight'], ['r', 'Komponen otomotif saat penjualan mobil turun', 'Consumer Cyclicals'],
    ['a', 'Arti opini wajar dengan pengecualian', 'Edukasi'], ['r', 'Perangkat lunak lokal dan pelanggan pemerintah', 'Technology'], ['a', 'Musim laporan 3Q26, apa yang berubah', 'Market Insight'],
  ];
  const contents = titles.map(([t, title, cat], k) => {
    const d = k < 6 ? T - 1 - k * 3 : int(20, T - 18);
    const base = int(24, 88) * (t === 'r' ? .8 : 1.15) * (k % 7 === 0 ? 1.8 : 1), tau = int(7, 26);
    const daily = Array.from({ length: N }, (_, i) => i < d ? 0 : Math.round((base * Math.exp(-(i - d) / tau) + base * .05) * (.7 + rnd() * .6)));
    let s = 0; const sum = [0, ...daily.map(v => s += v)];
    return { id: 'c' + k, t, title, cat, author: authors[(k * 5 + (k >> 2)) % 6], day: d, premium: t === 'r' ? k % 5 > 0 : k % 4 === 1, daily, sum, unik: .62 + rnd() * .2, likes: int(1, 19), komentar: int(0, 6), kata: int(1010, 2450) };
  });
  const views = (c, a, b) => c.sum[b + 1] - c.sum[a];

  /* ---- Member dan pembayaran ---- */
  const first = 'Raka,Dewi,Fajar,Intan,Hendra,Sari,Yoga,Maya,Reza,Putri,Galih,Tia,Bayu,Nina,Aldi,Wulan,Eko,Rani,Dimas,Lia,Surya,Vera,Joko,Mira,Kevin,Ayu,Teguh,Siska,Andra,Bella'.split(',');
  const last = 'WPSHMKLTANDRGB';
  const members = [], payments = [];
  for (let k = 0; k < 176; k++) {
    const s = Math.floor(Math.pow(rnd(), .72) * (T - 1));
    let pkg = pickBy(packages, p => p.w), day = s, until = s, loyal = .6 + rnd() * .38;
    const via = rnd() < .34 ? null : pickBy(contents, c => c.day <= s ? c.daily[s] + 2 : 0);
    const m = { id: 'AV-' + (1040 + k * 7), name: first[int(0, 29)] + ' ' + last[int(0, 13)] + '.', via: via && via.day <= s ? via.id : null, pays: [], reads: 0, seen: 0, reminded: null };
    for (;;) {
      /* Paket bulanan bulan ini kena promo yang sedang berjalan. Sebelumnya promonya cuma sesekali. Tahunan selalu harga penuh. */
      const undi = rnd(), price = harga(pkg, pkg.off && (undi < .15 || (day >= T - 22 && promoAktif(pkg, day))));
      until = Math.max(until, day) + pkg.days;
      const p = { m: m.id, day, pkg: pkg.id, price, until };
      m.pays.push(p); payments.push(p);
      if (rnd() > loyal) break;
      day = until - int(-4, 3);
      if (day > T) break;
      if (rnd() < .12) pkg = pickBy(packages, x => x.w);
    }
    m.until = until; m.start = s;
    m.reads = until > T ? (rnd() < .24 ? int(0, 2) : int(4, 46)) : int(0, 3);
    m.seen = until > T ? (m.reads < 3 ? int(9, 27) : int(0, 5)) : int(12, 90);
    members.push(m);
  }
  payments.sort((a, b) => a.day - b.day);

  /* ---- Harian ---- */
  const wk = i => [.62, 1.02, 1.1, 1.12, 1.08, 1, .58][at(i).getUTCDay()];
  const series = { web: [], unik: [], daftar: [], trial: [], klik: [], tayang: [], sesi: [] };
  for (let i = 0; i < N; i++) {
    const g = .45 + .55 * i / T, spike = [351, 352, 318, 290, 244].includes(i) ? 1.9 : 1;
    const c = contents.reduce((s, x) => s + x.daily[i], 0);
    const web = Math.round((610 * g * (.85 + rnd() * .3) + c * .9) * wk(i) * spike);
    const d = Math.round(web * (.0042 + rnd() * .0025));
    const push = (k, v) => series[k].push(Math.round(v));
    push('web', web); push('unik', web * (.31 + rnd() * .05)); push('daftar', d); push('trial', d * (.5 + rnd() * .22));
    push('klik', web * (.02 + rnd() * .012)); push('tayang', web * (1.5 + rnd() * .5)); push('sesi', web * (.33 + rnd() * .04));
  }
  for (const k of ['r', 'a']) series[k] = Array.from({ length: N }, (_, i) => contents.reduce((s, c) => s + (c.t === k ? c.daily[i] : 0), 0));

  /* ---- Yang menunggu diputuskan ---- */
  const active = members.filter(m => m.until > T).sort((a, b) => a.until - b.until);
  /* Harga yang dicocokkan ikut hari transfernya masuk, bukan hari diceknya. Halaman ini dianggap dibuka jam 09.42. */
  const pend = (m, pkg, cut, jam, h = hargaKini(P[pkg], jam > 9 ? T - Math.ceil((jam - 9) / 24) : T)) => ({ id: 'TRX-' + (2081 + pendings.length), m: m.id, pkg, harga: h, nominal: h - cut, jam, bank: ['BCA', 'Mandiri', 'BRI'][pendings.length % 3] });
  const pendings = [];
  pendings.push(pend(active[0], active[0].pays.at(-1).pkg, 0, 19));
  pendings.push(pend(active[3], 'plat_bulan', 0, 7));
  pendings.push(pend(active[5], 'pro_bulan', 50000, 3));

  const queue = [
    { id: 'q0', t: 'a', title: 'Sektor properti setelah insentif PPN berakhir', cat: 'Sektor & Industri', author: 'Laras W.', status: 'pending', kata: 1320, cover: true, sumber: true, posisi: true, umur: 1, premium: true },
    { id: 'q1', t: 'a', title: 'Membaca laporan 3Q26: laba naik, kas turun', cat: 'Edukasi', author: 'Yudha M.', status: 'pending', kata: 870, cover: true, sumber: true, posisi: false, umur: 3, premium: true },
    { id: 'q2', t: 'r', title: 'Emiten galangan kapal, pesanan penuh sampai FY27', cat: 'Industrials', author: 'Citra A.', status: 'draft', kata: 640, cover: false, sumber: true, posisi: false, umur: 2, premium: true },
    { id: 'q3', t: 'a', title: 'Kalender dividen 1Q27', cat: 'Market Insight', author: 'Tim Avenir', status: 'draft', kata: 410, cover: false, sumber: false, posisi: true, umur: 5, premium: true },
    { id: 'q4', t: 'r', title: 'Asuransi umum dan premi yang akhirnya naik', cat: 'Financials', author: 'Nadira S.', status: 'jadwal', kata: 1780, cover: true, sumber: true, posisi: true, umur: 1, premium: true, tayang: T + 1 },
    { id: 'q5', t: 'a', title: 'Yang perlu dipantau di RUPS akhir tahun', cat: 'Aksi Korporasi', author: 'Bagas P.', status: 'jadwal', kata: 1150, cover: true, sumber: true, posisi: true, umur: 0, premium: true, tayang: T + 2 },
    { id: 'q6', t: 'a', title: 'Saham murah yang memang pantas murah', cat: 'Analisis Saham', author: 'Yudha M.', status: 'ditolak', kata: 1040, cover: true, sumber: false, posisi: false, umur: 6, premium: true, alasan: 'Sumber data valuasi belum dicantumkan.' },
  ];

  /* Isi tulisan contoh: h judul bagian, p paragraf, t tabel, s sumber. Di versi asli ini diganti isi dari editor. */
  for (const q of queue) q.isi = [['p', `Laba bersih emiten di kelompok ini naik 12% yoy di 3Q26, tapi arus kas operasinya turun 8%. Selisih itu yang dibedah di tulisan ini.`], ['h', 'Dari mana selisihnya'], ['p', 'Piutang usaha tumbuh 27%, jauh di atas penjualan yang naik 6%. Pelanggan membayar lebih lambat, jadi sebagian laba belum menjadi uang.'], ['t', [['Rp miliar', '3Q25', '3Q26'], ['Pendapatan', '1.240', '1.314'], ['Laba bersih', '98', '110'], ['Arus kas operasi', '131', '121']]], ['h', 'Yang perlu dipantau'], ['p', 'Umur piutang di laporan 4Q26 dan penyisihan kerugiannya. Kalau keduanya membaik, tekanan kas ini cuma soal waktu.'], ['h', 'Risiko'], ['p', 'Penyisihan yang naik bisa memangkas laba FY26, dan utang jangka pendek jadi lebih mahal kalau kas tetap seret.'], ['s', q.sumber ? 'Sumber: laporan keuangan 3Q26, data contoh' : 'Sumber belum dicantumkan penulis']];

  /* ---- Rapor rekomendasi, kode emiten karangan ---- */
  const calls = [
    ['SRYA', 'BUY', 1240, 1610, 1655, 212, 4.1], ['NMPL', 'BUY', 5200, 6400, 5925, 148, 2.6], ['KRTA', 'HOLD', 880, 910, 902, 121, 1.9], ['LNTR', 'SELL', 2310, 1800, 1935, 96, -1.2], ['BHRI', 'BUY', 436, 580, 402, 88, -.8],
    ['PLGO', 'BUY', 3120, 3900, 3480, 61, 1.4], ['GNDS', 'HOLD', 1525, 1600, 1490, 52, .9], ['CKRW', 'BUY', 7150, 8300, 8375, 176, 3.3], ['WJYA', 'SELL', 645, 500, 690, 40, .4], ['DLMA', 'BUY', 2080, 2600, 2130, 19, -.3],
  ].map(([kode, rek, awal, target, kini, umur, ihsg], k) => ({ id: 'k' + k, kode, rek, awal, target, kini, day: T - umur, ihsg, author: authors[k % 6] }));

  /* ---- Cakupan. Jumlah emiten per sektor dari tabel master_stocks, 23 Des 2026 ---- */
  const extra = ['KSTR', 'RJWL', 'TMRN', 'BYNG', 'LMBH', 'ARTH', 'PNTR', 'SMTR', 'TRNA', 'MNTR'];
  const sectors = [['Consumer Cyclicals', 165, 14], ['Consumer Non-Cyclicals', 132, 19], ['Basic Materials', 113, 16], ['Financials', 106, 21], ['Properties & Real Estate', 92, 5], ['Energy', 91, 23], ['Infrastructures', 70, 11], ['Industrials', 66, 6], ['Technology', 48, 9], ['Transportation & Logistic', 40, 4], ['Healthcare', 39, 10]]
    .map(([name, total, isi], k) => ({ id: 's' + k, name, total, isi, basi: Math.round(isi * (.15 + rnd() * .3)), cari: Array.from({ length: 4 }, (_, j) => ({ kode: extra[(k * 3 + j * 7) % 10], n: Math.round((260 - j * 48) * (.4 + rnd() * .9)) })).sort((a, b) => b.n - a.n) }));

  /* ---- Mitra, iklan, sumber data ---- */
  const src = (id, name, jam, last, fail, ket, jadwal) => ({ id, name, jam, last, ket, jadwal, runs: Array.from({ length: 14 }, (_, i) => i >= 14 - fail ? 2 : rnd() < .05 ? 1 : 0) });
  const sources = [
    src('kurs', 'Kurs USD/IDR', '09.00', '2 hari lalu', 2, 'Penyedia data nggak merespons sampai batas waktu. Kurs terakhir yang masuk 21 Des.', 'Tiap hari'),
    src('harga', 'Harga penutupan (EOD)', '18.27', 'kemarin 18.27', 0, '', 'Tiap hari bursa'),
    src('lapkeu', 'Lapkeu IDX', '06.00', 'hari ini 06.00', 0, '', 'Tiap 6 jam'),
    src('broker', 'Broker summary', '18.45', 'kemarin 18.45', 0, '', 'Tiap hari bursa'),
    src('rasio', 'Financial ratios', '02.00', 'hari ini 02.00', 0, '', 'Tiap minggu'),
    src('ga', 'Google Analytics 4', '08.00', 'hari ini 08.00', 0, '', 'Tiap hari'),
    src('gsc', 'Search Console', '08.00', 'hari ini 08.00', 0, 'Google telat 2 hari, jadi data terakhir 21 Des.', 'Tiap hari'),
    src('email', 'Pengiriman email', '09.10', 'hari ini 09.10', 0, '', 'Saat dipakai'),
  ];
  const ads = [
    { id: 'i0', nama: 'Avenir Pro, akses riset dan Desk Brief', slot: 'Halaman berita, bawah artikel', judul: 'Baca riset lengkapnya', cta: 'Lihat paket', url: '/langganan', mulai: '2026-11-20', selesai: '2027-01-20', aktif: true, r: .052, v: .31, k: .012 },
    { id: 'i1', nama: 'Promo akhir tahun Platinum Bulanan', slot: 'Halaman berita, samping', judul: 'Diskon 15% sampai 30 Des', cta: 'Ambil promo', url: '/langganan', mulai: '2026-12-01', selesai: '2026-12-30', aktif: true, r: .031, v: .44, k: .021 },
  ];
  const lapkeu = [['SRYA', 'Laporan keuangan 3Q26, revisi', '08.12'], ['PLGO', 'Laporan keuangan 3Q26', '07.40'], ['TRNA', 'Laporan keuangan 1H26, terlambat', 'Kemarin']];
  const log = [['09.31', 'Admin 2', 'Mengubah promo Pro Bulanan jadi 15%', 'Paket'], ['08.55', 'Laras W.', 'Mengirim artikel untuk disetujui', 'Konten'], ['08.02', 'Sistem', 'Sinkron Search Console selesai', 'Data'], ['Kemarin', 'Admin 1', 'Memverifikasi TRX-2078', 'Pembayaran'], ['Kemarin', 'Admin 1', 'Menerbitkan riset sawit 4Q26', 'Konten'], ['Kemarin', 'Admin 2', 'Mengirim email ke 412 penerima', 'Email']]
    .map(([jam, siapa, apa, jenis]) => ({ jam, siapa, apa, jenis }));

  return { packages, contents, views, members, payments, series, pendings, queue, calls, sectors, sources, ads, lapkeu, log, authors, akun: 1840, mitra: 12, poolOk: false, promoOk: false };
}
