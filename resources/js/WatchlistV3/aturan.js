// Aturan screener Technical Labs: hanya logika dan keterangan, tanpa data pasar.
// `perlu: 'bidOffer'` menandai screener yang tidak bisa dihitung tanpa volume antrean bid dan offer.

/** Nilai transaksi minimal satu sesi supaya saham ikut disaring (rupiah). */
export const AMBANG_NILAI = 1e9;
/** Skor bersih minimal konsensus, dan lama pantau bawaan (sesi). */
export const KONS_MIN = 4;
export const CABUT_HARI = 3;
/** Rentang harian maksimal (%) saham konsensus. */
export const KONS_RNG = 10;

/** Kelompok yang rekam jejaknya terlalu pendek untuk menggerakkan skor konsensus. */
export const DI_LUAR_KONSENSUS = new Set(['baru', 'senyap']);

/** Sembilan ukuran yang dipakai mencocokkan kejadian serupa di Tesis & Forecast. */
export const FITUR_ANALOG = ['return 5 sesi', 'return 20 sesi', 'jarak MA20', 'jarak MA60', 'RSI', 'histogram MACD', 'volume', 'ATR', 'posisi 20 sesi'];

/** Area entri, target, dan batas risiko dari volatilitas saham itu sendiri. */
export function levels(r) {
  const a = r.atr;
  if (!a || !r.c) return null;
  const atas = r.c, bawah = (r.ma5p > 0 && r.ma5) ? r.ma5 : r.c * 0.99;
  return {
    dari: Math.min(bawah, atas), sampai: Math.max(bawah, atas),
    tp1: atas * (1 + 1.5 * a / 100), tp2: atas * (1 + 3 * a / 100), batas: atas * (1 - 1.5 * a / 100),
    resisten: (r.hi && r.hi > atas * 1.005) ? r.hi : null,
    status: r.ma5p > 7 ? 'melar' : (r.ma5p >= 0 && r.ma5p <= 3) ? 'ideal' : 'wajar', atr: a,
  };
}

export const SECTIONS = [
  {
    id: "senyap", n: "Akumulasi Senyap", badge: "menarik",
    sub: "akumulasi tanpa lonjakan harga",
    items: [
      {
        n: "Quiet Range with Bid Support", tier: 1, mech: "Rentang sempit, tekanan beli", perlu: 'bidOffer',
        d: "Rentang harian di bawah 3% sementara volume antrean beli jauh melebihi antrean jual (ketidakseimbangan di atas +40). Pembeli sabar menyerap di harga yang sama tanpa membiarkan harga lari. Kandidatnya disaring lagi oleh skor peluang enam fitur: rentang harian, posisi tutup, ketidakseimbangan antrean, jarak ke MA20, frekuensi, dan volatilitas. Berdiri sendiri, tidak ikut menggerakkan skor konsensus.",
        cols: ["boNow","rngHari","val","_skor"],
        f: r => r.boNow != null && r.boNow >= 40 && r.rngHari != null && r.rngHari <= 0.03 && r.val >= AMBANG_NILAI && r._skor != null && r._skor >= 0.5745,
      },
    ],
  },
  {
    id: "baru", n: "Belum Cukup Bukti", badge: "tunggu",
    sub: "kejadiannya jarang, belum ikut skor konsensus",
    items: [
      {
        n: "Block Trade Breakout", tier: 0, mech: "Tembus EMA20 lewat transaksi besar",
        d: "Harga menembus ke atas EMA20 dengan volume lebih dari dua kali rata-rata 20 hari, dan <b>lot per transaksi</b> lebih dari 1,5 kali rata-ratanya sendiri. Ukuran terakhir membedakan potongan besar dari keramaian ritel. Saringan tambahan: harga minimal Rp50 dan nilai transaksi di atas Rp5 miliar. Kejadiannya jarang, jadi tidak ikut menggerakkan skor konsensus.",
        cols: ["xEMA20up","volr20i","lotTrxN","lotTrxR","c","val"],
        f: r => r.xEMA20up && r.volr20i > 2 && r.lotTrxN >= 25 && r.lotTrxR > 1.5 && r.c >= 50 && r.val > 5e9,
      },
    ],
  },
  {
    id: "hit", n: "Peluang Kenaikan Tertinggi", badge: "menarik",
    sub: "koreksi ringan, breakout, dan aliran dana yang diutamakan",
    items: [
      {
        n: "Shallow Pullback in Uptrend", tier: 1, mech: "Koreksi ringan",
        d: "Harga terkoreksi tipis kurang dari 5% dalam lima hari, masih di atas MA20, dan struktur puncak serta lembahnya masih meninggi.",
        cols: ["r5","ma20p","trend","val"],
        f: r => r.r5 < 0 && r.r5 >= -5 && r.ma20p > 0 && r.trend === 1 && r.val >= AMBANG_NILAI,
      },
      {
        n: "Quiet Pullback Above MA20", tier: 1, mech: "Koreksi ringan",
        d: "Koreksi tipis di atas MA20 yang disertai volume mereda. Peminat jual menipis, bukan bertambah.",
        cols: ["r5","ma20p","volTr10","val"],
        f: r => r.r5 < 0 && r.r5 >= -5 && r.ma20p > 0 && r.volTr10 != null && r.volTr10 < 0 && r.val >= AMBANG_NILAI,
      },
      {
        n: "Large Lot Accumulation", tier: 1, mech: "Ukuran transaksi", hold: 13,
        d: "Volume naik sedang sementara <b>jumlah transaksinya justru menurun</b>, dan harga masih bergerak mendatar. Barang berpindah dalam potongan yang lebih besar per transaksi. Ini sinyal berhorizon dua sampai tiga pekan, bukan untuk sesi berikutnya, sehingga dipantau 13 sesi.",
        cols: ["volr","freqr","rng10","val"],
        f: r => r.volr > 1.3 && r.freqr < 1 && r.rng10 < 15 && r.val >= AMBANG_NILAI,
      },
      {
        n: "Volatile Resistance Breakout", tier: 1, mech: "Breakout",
        d: "Rentang pergerakan 10 hari lebar dan harga menembus resisten lebih dari 3%. Saham yang memang bergerak lebar cenderung melanjutkan setelah menembus.",
        cols: ["rng10","brkH3","val"],
        f: r => r.rng10 > 15 && r.brkH3 && r.val >= AMBANG_NILAI,
      },
      {
        n: "Resistance Breakout on Volume", tier: 1, mech: "Breakout",
        d: "Menembus resisten lebih dari 3% disertai volume di atas rata-rata. Penembusan yang diikuti volume menunjukkan ada permintaan nyata, bukan sekadar harga bergeser di perdagangan tipis.",
        cols: ["brkH3","volr","val"],
        f: r => r.brkH3 && r.volr > 1.5 && r.val >= AMBANG_NILAI,
      },
      {
        n: "Bid Pressure + Foreign Inflow", tier: 1, mech: "Aliran dana", perlu: 'bidOffer',
        d: "Antrean beli jauh melebihi antrean jual di penutupan, asing mencatat pembelian bersih sepekan, dan kapitalisasi masih di bawah Rp 5 triliun.",
        cols: ["bidof","fnet5","mcapT","val"],
        f: r => r.bidof != null && r.bidof > 25 && r.fnet5 != null && r.fnet5 > 0 && r.mcapT != null && r.mcapT < 5 && r.val >= AMBANG_NILAI,
      },
      {
        n: "High Turnover + Bid Pressure", tier: 1, mech: "Aliran dana", perlu: 'bidOffer',
        d: "Perputaran di atas 0,5% saham beredar disertai antrean beli yang dominan dan arus dana asing masuk.",
        cols: ["turn","bidof","fnet5","val"],
        f: r => r.turn != null && r.turn > 0.5 && r.bidof != null && r.bidof > 25 && r.fnet5 != null && r.fnet5 > 0 && r.val >= AMBANG_NILAI,
      },
      {
        n: "Frequency Dry Up on Weakness", tier: 1, mech: "Kejenuhan jual",
        d: "Harga melemah sepekan dan jumlah transaksi ikut mengering lebih dari 20%. Peminat jual menipis, bukan bertambah.",
        cols: ["r5","freqTr","val"],
        f: r => r.r5 < -3 && r.freqTr != null && r.freqTr < -0.2 && r.val >= AMBANG_NILAI,
      },
    ],
  },
  {
    id: "wait", n: "Pantau Dulu", badge: "tunggu",
    sub: "arahnya masih perlu dikonfirmasi",
    items: [
      {
        n: "MA10 Retracement in Uptrend", tier: 2, mech: "Retracement",
        d: "Kembali menguji MA10 dengan susunan rata-rata bergerak masih tersusun naik.",
        cols: ["ma10","c","align","val"],
        f: r => r.ma10 != null && (r.c / r.ma10 - 1) * 100 >= 0 && (r.c / r.ma10 - 1) * 100 <= 2 && r.align && r.val >= AMBANG_NILAI,
      },
      {
        n: "Calm Day Near High", tier: 2, mech: "Peluang naik",
        d: "Bergejolak dan menempel di puncak 20 hari, tetapi hari ini bergerak tenang.",
        cols: ["chg","atr","dHi","val"],
        f: r => r.chg < 2 && r.atr > 4 && r.dHi > -1 && r.val >= AMBANG_NILAI,
      },
      {
        n: "Faded Into The Close", tier: 2, mech: "Peringatan",
        d: "Sempat menguat tinggi namun ditutup di dasar rentang hariannya.",
        cols: ["clsPos","rngPct","val"],
        f: r => r.clsPos != null && r.clsPos <= 15 && r.rngPct >= 4 && r.val >= 5e9,
      },
      {
        n: "Weak Close on High Volatility", tier: 2, mech: "Pembalikan",
        d: "Saham bergejolak yang ditutup di bagian bawah rentang hariannya.",
        cols: ["atr","clsPos","val"],
        f: r => r.atr > 3 && r.clsPos != null && r.clsPos < 30 && r.val >= AMBANG_NILAI,
      },
      {
        n: "Gap Up Holding", tier: 2, mech: "Breakout",
        d: "Dibuka melompat dari penutupan sebelumnya dan celah harga bertahan sampai penutupan.",
        cols: ["gap","c","o","val"],
        f: r => r.gap >= 1 && r.c >= r.o && r.val >= 5e9,
      },
      {
        n: "Strong Close on High Volatility", tier: 2, mech: "Momentum",
        d: "Saham bergejolak yang ditutup di bagian atas rentang hariannya.",
        cols: ["atr","clsPos","val"],
        f: r => r.atr > 3 && r.clsPos != null && r.clsPos > 70 && r.val >= AMBANG_NILAI,
      },
      {
        n: "Foreign Selling Exhaustion", tier: 2, mech: "Kejenuhan jual",
        d: "Harga melemah lebih dari 3% sepekan sementara asing terus melepas. Tekanan yang sudah berlangsung lama cenderung habis dengan sendirinya.",
        cols: ["r5","fnet5","val"],
        f: r => r.r5 < -3 && r.fnet5 != null && r.fnet5 < -2 && r.val >= AMBANG_NILAI,
      },
      {
        n: "Trend Following", tier: 2, mech: "Momentum",
        d: "MA10 berada di atas MA20 dan keduanya masih menanjak, dengan harga di atas MA10.",
        cols: ["ma10","ma20","ma20rise","ma10rise","c","val"],
        f: r => r.ma10 > r.ma20 && r.ma20rise && r.ma10rise && r.c > r.ma10 && r.val >= AMBANG_NILAI,
      },
      {
        n: "Price Breakout MA20 Today", tier: 2, mech: "Perubahan tren",
        d: "Baru menembus MA20 <b>tanpa syarat volume</b>. Versi yang disertai volume ada di kelompok Sebaiknya Dihindari sampai arahnya terbukti.",
        cols: ["xMA20up","val"],
        f: r => r.xMA20up && r.val >= AMBANG_NILAI,
      },
      {
        n: "Foreign Inflow Confirmation", tier: 2, mech: "Aliran dana",
        d: "Harga menguat sepekan dan asing membukukan pembelian bersih.",
        cols: ["r5","fnet5","val"],
        f: r => r.r5 > 3 && r.fnet5 != null && r.fnet5 > 2 && r.val >= AMBANG_NILAI,
      },
      {
        n: "Testing Support", tier: 2, mech: "Pembalikan",
        d: "Bergerak mendekati titik terendah 20 hari. Bila bertahan menjadi area pantul, bila jebol biasanya berlanjut turun.",
        cols: ["dLo","val"],
        f: r => r.dLo <= 4 && r.val >= 5e9,
      },
      {
        n: "Wide Range Quiet Frequency", tier: 2, mech: "Peluang naik",
        d: "Rentang pergerakan 10 hari lebar, frekuensi transaksi di bawah rata-rata, dan penutupan di bagian atas rentang harian.",
        cols: ["freqr","rng10","clsPos","val"],
        f: r => r.freqr < 1 && r.rng10 > 15 && r.clsPos != null && r.clsPos > 60 && r.val >= AMBANG_NILAI,
      },
      {
        n: "Overextended Spike", tier: 2, mech: "Peringatan",
        d: "Melonjak lebih dari 4% dengan volume berlipat, sehingga harga masuk pada sesi berikutnya sudah jauh.",
        cols: ["chg","volr","val"],
        f: r => r.chg >= 4 && r.volr >= 2 && r.val >= 5e9,
      },
      {
        n: "Quiet Volume Strong Close", tier: 2, mech: "Peluang naik",
        d: "Saham bergejolak yang ditutup di bagian atas rentang hariannya, namun volumenya justru di bawah rata-rata. Kenaikan yang tidak disertai keramaian menyisakan ruang untuk lanjut.",
        cols: ["volr","atr","clsPos","val"],
        f: r => r.volr < 1 && r.atr > 4 && r.clsPos != null && r.clsPos > 60 && r.val >= AMBANG_NILAI,
      },
    ],
  },
  {
    id: "avoid", n: "Sebaiknya Dihindari", badge: "hindari",
    sub: "pola yang perlu diwaspadai",
    items: [
      {
        n: "Far Above MA20", tier: 3, mech: "Momentum", warn: true,
        d: "Harga sudah lebih dari 20% di atas MA20. Pergerakan berikutnya cenderung besar ke salah satu arah, jadi tunggu konfirmasi sebelum bertindak.",
        cols: ["ma20p","val"],
        f: r => r.ma20p >= 20 && r.val >= 5e9,
      },
      {
        n: "Volatile Well Above Support", tier: 3, mech: "Momentum", warn: true,
        d: "Rentang pergerakan lebar dan harga sudah jauh meninggalkan dasar 20 harinya.",
        cols: ["rng10","dLo","val"],
        f: r => r.rng10 > 15 && r.dLo > 15 && r.val >= AMBANG_NILAI,
      },
      {
        n: "Volume Build-Up with Bid Support", tier: 3, mech: "Order book", warn: true, perlu: 'bidOffer',
        d: "Rata-rata volume lima hari terakhir naik lebih dari 50% dibanding lima hari sebelumnya, <b>dan</b> antrean beli di penutupan jauh melebihi antrean jual.",
        cols: ["volTr10","bidof","val"],
        f: r => r.volTr10 != null && r.volTr10 > 50 && r.bidof != null && r.bidof > 25 && r.val >= AMBANG_NILAI,
      },
      {
        n: "MA5 Wick Test", tier: 3, mech: "Retracement", warn: true,
        d: "Harga sempat menembus MA5 namun penutupan bertahan di atasnya, dengan MA5 yang masih menanjak.",
        cols: ["ma5","lo","c","ma5rise","ext5","val"],
        f: r => r.ma5 != null && r.lo != null && r.lo <= r.ma5 * 1.005 && r.c >= r.ma5 && r.ma5rise && r.ext5 >= 3 && r.val >= AMBANG_NILAI,
      },
      {
        n: "Rising Volume and Rising Bids", tier: 3, mech: "Order book", warn: true, perlu: 'bidOffer',
        d: "Volume menanjak dan ketimpangan antrean bergerak konsisten ke arah pembeli sepanjang sepuluh hari, bukan hanya melonjak di hari terakhir.",
        cols: ["volTr10","boSlope","val"],
        f: r => r.volTr10 != null && r.volTr10 > 50 && r.boSlope != null && r.boSlope > 2 && r.val >= AMBANG_NILAI,
      },
      {
        n: "MA20 Breakout on Strong Volume", tier: 3, mech: "Perubahan tren", warn: true,
        d: "Harga baru menembus MA20 hari ini dengan volume lebih dari dua kali lipat, dan MA20 sendiri sudah menanjak. Digolongkan sebagai pantauan sampai arahnya terkonfirmasi.",
        cols: ["xMA20up","volr20","ma20rise","val"],
        f: r => r.xMA20up && r.volr20 > 2 && r.ma20rise && r.val >= AMBANG_NILAI,
      },
      {
        n: "High Volume Breakout", tier: 3, mech: "Volume", warn: true,
        d: "Volume lebih dari dua kali lipat rata-rata 20 hari tanpa syarat lain. Lonjakan volume saja tidak menunjukkan arah.",
        cols: ["volr20","val"],
        f: r => r.volr20 > 2 && r.val >= AMBANG_NILAI,
      },
      {
        n: "Rising Frequency Above Support", tier: 3, mech: "Volume", warn: true,
        d: "Frekuensi transaksi meningkat tajam sementara harga jauh di atas dasarnya.",
        cols: ["freqr","dLo","val"],
        f: r => r.freqr > 1.5 && r.dLo > 15 && r.val >= AMBANG_NILAI,
      },
      {
        n: "Crowded Advance", tier: 3, mech: "Peringatan", warn: true,
        d: "Harga menguat sepekan dan jumlah transaksi melonjak lebih dari 20%. Banyak pihak masuk bersamaan.",
        cols: ["r5","freqTr","val"],
        f: r => r.r5 > 3 && r.freqTr != null && r.freqTr > 0.2 && r.val >= AMBANG_NILAI,
      },
      {
        n: "Advance on Foreign Selling", tier: 3, mech: "Peringatan", warn: true,
        d: "Harga naik sepekan namun asing justru melepas.",
        cols: ["r5","fnet5","val"],
        f: r => r.r5 > 3 && r.fnet5 != null && r.fnet5 < -2 && r.val >= AMBANG_NILAI,
      },
      {
        n: "Silent Accumulation", tier: 3, mech: "Volume", warn: true,
        d: "Volume naik jelas namun harga bergerak tipis dan masih menempel di rata-rata 5 harinya.",
        cols: ["volr","chg","ma5p","val"],
        f: r => r.volr >= 2 && Math.abs(r.chg) < 2 && r.ma5p > -1 && r.val >= 5e9,
      },
      {
        n: "Oversold Below MA20", tier: 3, mech: "Pembalikan", warn: true,
        d: "Harga tertekan lebih dari 10% di bawah MA20. Murah bukan berarti akan memantul.",
        cols: ["ma20p","val"],
        f: r => r.ma20p <= -10 && r.val >= 5e9,
      },
    ],
  },
];

export const FUND_SECTIONS = [
  {
    id: "growth", n: "Pertumbuhan", badge: "menarik",
    sub: "laba dan pendapatan yang tumbuh cepat dengan pengembalian modal tinggi",
    items: [
      {
        n: "Compounding Earnings Growth", tier: 1, mech: "Pertumbuhan",
        d: "Laba per saham tumbuh di atas 20% dibanding setahun lalu <b>dan</b> rata-rata di atas 20% per tahun selama tiga tahun, dengan pengembalian ekuitas di atas 15%. Syarat tiga tahun menyaring pertumbuhan yang berulang, bukan lonjakan sekali.",
        rules: ["EPS YoY > 20%","EPS CAGR 3 tahun > 20%","ROE (TTM) > 15%"],
        cols: ["eps_yoy","eps_cagr3","roe","npm"],
        f: f => f.eps_yoy != null && f.eps_yoy > 20 && f.eps_cagr3 != null && f.eps_cagr3 > 20 && f.roe != null && f.roe > 15,
      },
      {
        n: "Cash-Backed High Return", tier: 1, mech: "Kualitas",
        d: "Laba yang benar-benar berubah menjadi kas: arus kas operasi minimal 80% dari laba bersih, arus kas bebas positif, utang terkendali, disertai pengembalian ekuitas, pengembalian modal, dan marjin bersih yang sama-sama tinggi.",
        rules: ["Kas operasi (TTM) > 0,8 × laba bersih","Arus kas bebas (TTM) > 0","Liabilitas < 5 × laba bersih","ROE (TTM) ≥ 15%","ROIC (TTM) ≥ 12%","Marjin bersih (TTM) > 20%"],
        cols: ["cash_conv","roe","roic","npm"],
        f: f => !f.isFinancial && f.cash_conv != null && f.cash_conv > 0.8 && f.fcf_ttm != null && f.fcf_ttm > 0 && f.liab != null && f.ni_ttm != null && f.ni_ttm > 0 && f.liab < 5 * f.ni_ttm && f.roe != null && f.roe >= 15 && f.roic != null && f.roic >= 12 && f.npm != null && f.npm > 20,
      },
      {
        n: "Mid Cap Growth at Fair Value", tier: 1, mech: "Nilai & tumbuh",
        d: "Perusahaan berkapitalisasi menengah yang pendapatannya tumbuh kencang, marjinnya sehat, arus kasnya positif, dan harganya belum mahal terhadap laba operasi. Ukuran yang belum besar menyisakan ruang tumbuh.",
        rules: ["ROIC (TTM) > 10%","Kapitalisasi ≤ Rp 4 triliun","Marjin bersih (TTM) ≥ 10%","Pendapatan kuartalan YoY > 25%","Kas operasi kuartalan > 0","Arus kas bebas (TTM) > 0","EV/EBIT ≤ 20"],
        cols: ["roic","mcap","npm","rev_yoy","ev_ebit"],
        f: f => !f.isFinancial && f.roic != null && f.roic > 10 && f.mcap != null && f.mcap <= 4e12 && f.npm != null && f.npm >= 10 && f.rev_yoy != null && f.rev_yoy > 25 && f.cfo_q != null && f.cfo_q > 0 && f.fcf_ttm != null && f.fcf_ttm > 0 && f.ev_ebit != null && f.ev_ebit <= 20,
      },
    ],
  },
  {
    id: "value", n: "Nilai & Kualitas", badge: "menarik",
    sub: "kriteria mazhab investor klasik",
    items: [
      {
        n: "Defensive Value Screen", tier: 2, mech: "Nilai",
        d: "Harga murah terhadap laba dan nilai buku, utang tidak berlebihan, dan laba tetap positif. Kriteria bertahan untuk pemodal yang mendahulukan keamanan modal daripada potensi kenaikan.",
        rules: ["P/E ≤ 15","P/BV ≤ 1,5","P/E × P/BV ≤ 22,5","D/E ≤ 1 (non-keuangan)","Laba bersih positif"],
        cols: ["per","pbv","der","roe"],
        f: f => f.per != null && f.per > 0 && f.per <= 15 && f.pbv != null && f.pbv > 0 && f.pbv <= 1.5 && f.per * f.pbv <= 22.5 && (f.isFinancial || (f.der != null && f.der <= 1)) && f.ni_ttm != null && f.ni_ttm > 0,
      },
      {
        n: "Durable Return on Equity", tier: 2, mech: "Kualitas",
        d: "Pengembalian ekuitas tinggi yang bertahan, disertai konversi kas yang baik dan marjin tebal. Kombinasi ini menandakan usaha yang sulit ditiru pesaing, bukan sekadar untung sesaat.",
        rules: ["ROE (TTM) ≥ 18%","Marjin bersih ≥ 12%","Kas operasi ≥ laba bersih (non-keuangan)","D/E ≤ 1,5 (non-keuangan)"],
        cols: ["roe","cash_conv","npm","der"],
        f: f => f.roe != null && f.roe >= 18 && f.npm != null && f.npm >= 12 && (f.isFinancial || (f.cash_conv != null && f.cash_conv >= 1 && f.der != null && f.der <= 1.5)),
      },
      {
        n: "Cheap High Return on Capital", tier: 2, mech: "Nilai",
        d: "Perusahaan yang menghasilkan pengembalian tinggi atas modal yang dipakai, namun dihargai pasar relatif murah terhadap laba operasinya. Murah dan berkualitas sekaligus jarang berpadu.",
        rules: ["EV/EBIT ≤ 12","ROIC (TTM) ≥ 15%"],
        cols: ["ev_ebit","roic","npm"],
        f: f => !f.isFinancial && f.ev_ebit != null && f.ev_ebit > 0 && f.ev_ebit <= 12 && f.roic != null && f.roic >= 15,
      },
      {
        n: "Growth at Reasonable Price", tier: 2, mech: "Tumbuh wajar",
        d: "Rasio harga terhadap laba lebih rendah daripada laju pertumbuhan labanya sendiri. Membayar wajar untuk pertumbuhan, bukan mengejar apa pun yang sedang tumbuh.",
        rules: ["PEG ≤ 1","Pertumbuhan EPS > 15%","D/E ≤ 1,5 (non-keuangan)"],
        cols: ["per","eps_yoy","der"],
        f: f => f.per != null && f.per > 0 && f.eps_yoy != null && f.eps_yoy > 15 && (f.per / f.eps_yoy) <= 1 && (f.isFinancial || (f.der != null && f.der <= 1.5)),
      },
    ],
  },
  {
    id: "fwarn", n: "Perlu Kehati-hatian", badge: "hindari",
    sub: "laporan keuangan yang menunjukkan tekanan",
    items: [
      {
        n: "Earnings Without Cash", tier: 3, mech: "Kualitas laba", warn: true,
        d: "Laba bersih tercatat positif namun arus kas operasinya jauh lebih kecil, bahkan negatif. Laba yang tidak berubah menjadi kas patut diperiksa lebih jauh sebelum dijadikan dasar keputusan.",
        rules: ["Laba bersih (TTM) > 0","Kas operasi < 0,5 × laba bersih"],
        cols: ["cash_conv","roe","npm"],
        f: f => !f.isFinancial && f.ni_ttm != null && f.ni_ttm > 0 && f.cash_conv != null && f.cash_conv < 0.5,
      },
      {
        n: "Heavy Balance Sheet", tier: 3, mech: "Struktur modal", warn: true,
        d: "Liabilitas lebih dari dua kali ekuitas dan pengembalian ekuitasnya tidak cukup tinggi untuk membayar risiko itu. <b>Emiten sektor keuangan dikecualikan</b> — sebagian besar liabilitas bank dan pembiayaan adalah dana nasabah, bukan utang, sehingga rasio ini tidak berlaku bagi mereka.",
        rules: ["Bukan sektor keuangan","D/E > 2","ROE < 20%"],
        cols: ["der","roe","npm"],
        f: f => !f.isFinancial && f.der != null && f.der > 2 && f.roe != null && f.roe < 20,
      },
      {
        n: "Shrinking Earnings", tier: 3, mech: "Pertumbuhan", warn: true,
        d: "Laba per saham turun lebih dari 20% dibanding setahun lalu.",
        rules: ["EPS YoY < −20%"],
        cols: ["eps_yoy","roe","npm"],
        f: f => f.eps_yoy != null && f.eps_yoy < -20,
      },
    ],
  },
];
