/**
 * avenirScreenerDefinitions.js
 * Definisi 36 Screener Trading, struktur tren CSA, skor peluang (6-fitur),
 * kalkulasi fitur harian `dayRows`, dan kalkulasi level Entry/SL/TP.
 * Disinkronkan 1:1 dengan PRD-Avenir-AI-Avenir-Picks & Avenir · Watchlist.html.
 */

export const KONS_MIN = 4;
export const CABUT_HARI = 3;
export const KONS_RNG = 10;

export const getAmbangNilai = () => (typeof window !== 'undefined' && window.AMBANG_NILAI) || 1e9;

export const SECTIONS_PICKS = [
  {
    id: 'senyap',
    n: 'Akumulasi Senyap',
    badge: 'menarik',
    sub: 'barang dikumpulkan tanpa harga dibiarkan lari \u2014 diukur terpisah, tidak ikut menggerakkan skor konsensus',
    items: [
      {
        n: 'Quiet Range with Bid Support',
        tier: 1,
        mech: 'Rentang sempit, tekanan beli',
        d: 'Rentang harian di bawah 3% dengan ketidakseimbangan buku order di atas +40, artinya volume antrean beli jauh melebihi antrean jual.',
        f: (r) => r.boNow != null && r.boNow >= 40 && r.rngHari != null && r.rngHari <= 0.03 && r.val >= getAmbangNilai() && r._skor != null && r._skor >= 0.5745,
      },
    ],
  },
  {
    id: 'baru',
    n: 'Belum Cukup Bukti',
    badge: 'tunggu',
    sub: 'riwayatnya belum cukup panjang untuk dipercaya; ditampilkan agar bisa diamati dan diuji ulang, bukan diikuti',
    items: [
      {
        n: 'Block Trade Breakout',
        tier: 0,
        mech: 'Tembus EMA20 lewat transaksi besar',
        d: 'Harga menembus ke atas EMA 20 hari disertai volume > 2x rata-rata 20 hari dan lot per transaksi > 1,5x rata-ratanya.',
        f: (r) => r.xEMA20up && r.volr20i > 2 && r.lotTrxN >= 25 && r.lotTrxR > 1.5 && r.c >= 50 && r.val > 5e9,
      },
    ],
  },
  {
    id: 'hit',
    n: 'Peluang Kenaikan Tertinggi',
    badge: 'menarik',
    sub: 'terukur lebih baik daripada rata-rata pasar di kedua paruh periode pengujian',
    items: [
      {
        n: 'Shallow Pullback in Uptrend',
        tier: 1,
        mech: 'Koreksi ringan',
        d: 'Harga terkoreksi tipis kurang dari 5% dalam lima hari, masih di atas MA20 dan struktur puncak/lembah meninggi.',
        f: (r) => r.r5 < 0 && r.r5 >= -5 && r.ma20p > 0 && r.trend === 1 && r.val >= getAmbangNilai(),
      },
      {
        n: 'Quiet Pullback Above MA20',
        tier: 1,
        mech: 'Koreksi ringan',
        d: 'Koreksi tipis di atas MA20 yang disertai tren volume/frekuensi mereda.',
        f: (r) => r.r5 < 0 && r.r5 >= -5 && r.ma20p > 0 && r.volTr10 != null && r.volTr10 < 0 && r.val >= getAmbangNilai(),
      },
      {
        n: 'Large Lot Accumulation',
        tier: 1,
        mech: 'Ukuran transaksi',
        hold: 13,
        d: 'Volume naik sedang sementara jumlah transaksi menurun, dan harga bergerak mendatar.',
        f: (r) => r.volr > 1.3 && r.freqr < 1 && r.rng10 < 15 && r.val >= getAmbangNilai(),
      },
      {
        n: 'Volatile Resistance Breakout',
        tier: 1,
        mech: 'Breakout',
        d: 'Rentang pergerakan 10 hari lebar dan harga menembus resisten lebih dari 3%.',
        f: (r) => r.rng10 > 15 && r.brkH3 && r.val >= getAmbangNilai(),
      },
      {
        n: 'Resistance Breakout on Volume',
        tier: 1,
        mech: 'Breakout',
        d: 'Menembus resisten lebih dari 3% disertai volume di atas rata-rata.',
        f: (r) => r.brkH3 && r.volr > 1.5 && r.val >= getAmbangNilai(),
      },
      {
        n: 'Bid Pressure + Foreign Inflow',
        tier: 1,
        mech: 'Aliran dana',
        d: 'Antrean beli mendominasi di penutupan, asing net buy sepekan, kapitalisasi di bawah Rp 5 T.',
        f: (r) => r.bidof != null && r.bidof > 25 && r.fnet5 != null && r.fnet5 > 0 && r.mcapT != null && r.mcapT < 5 && r.val >= getAmbangNilai(),
      },
      {
        n: 'High Turnover + Bid Pressure',
        tier: 1,
        mech: 'Aliran dana',
        d: 'Perputaran di atas 0,5% saham beredar disertai antrean beli dominan dan arus dana asing masuk.',
        f: (r) => r.turn != null && r.turn > 0.5 && r.bidof != null && r.bidof > 25 && r.fnet5 != null && r.fnet5 > 0 && r.val >= getAmbangNilai(),
      },
      {
        n: 'Frequency Dry Up on Weakness',
        tier: 1,
        mech: 'Kejenuhan jual',
        d: 'Harga melemah sepekan dan jumlah transaksi ikut mengering lebih dari 20%.',
        f: (r) => r.r5 < -3 && r.freqTr != null && r.freqTr < -0.2 && r.val >= getAmbangNilai(),
      },
    ],
  },
  {
    id: 'wait',
    n: 'Pantau Dulu',
    badge: 'tunggu',
    sub: 'hasilnya berbeda arah antara dua paruh periode pengujian, atau selisihnya tipis',
    items: [
      {
        n: 'MA10 Retracement in Uptrend',
        tier: 2,
        mech: 'Retracement',
        d: 'Kembali menguji MA10 dengan susunan rata-rata bergerak masih tersusun naik.',
        f: (r) => r.ma10 != null && (r.c / r.ma10 - 1) * 100 >= 0 && (r.c / r.ma10 - 1) * 100 <= 2 && r.align && r.val >= getAmbangNilai(),
      },
      {
        n: 'Calm Day Near High',
        tier: 2,
        mech: 'Peluang naik',
        d: 'Bergejolak, menempel di puncak 20 hari, tetapi hari ini bergerak tenang.',
        f: (r) => r.chg < 2 && r.atr > 4 && r.dHi > -1 && r.val >= getAmbangNilai(),
      },
      {
        n: 'Faded Into The Close',
        tier: 2,
        mech: 'Peringatan',
        d: 'Sempat menguat tinggi namun ditutup di dasar rentang hariannya.',
        f: (r) => r.clsPos != null && r.clsPos <= 15 && r.rngPct >= 4 && r.val >= 5e9,
      },
      {
        n: 'Weak Close on High Volatility',
        tier: 2,
        mech: 'Pembalikan',
        d: 'Saham bergejolak yang ditutup di bagian bawah rentang hariannya.',
        f: (r) => r.atr > 3 && r.clsPos != null && r.clsPos < 30 && r.val >= getAmbangNilai(),
      },
      {
        n: 'Gap Up Holding',
        tier: 2,
        mech: 'Breakout',
        d: 'Dibuka melompat dari penutupan sebelumnya dan celah harga bertahan sampai penutupan.',
        f: (r) => r.gap >= 1 && r.c >= r.o && r.val >= 5e9,
      },
      {
        n: 'Strong Close on High Volatility',
        tier: 2,
        mech: 'Momentum',
        d: 'Saham bergejolak yang ditutup di bagian atas rentang hariannya.',
        f: (r) => r.atr > 3 && r.clsPos != null && r.clsPos > 70 && r.val >= getAmbangNilai(),
      },
      {
        n: 'Foreign Selling Exhaustion',
        tier: 2,
        mech: 'Kejenuhan jual',
        d: 'Harga melemah lebih dari 3% sepekan sementara asing terus melepas.',
        f: (r) => r.r5 < -3 && r.fnet5 != null && r.fnet5 < -2 && r.val >= getAmbangNilai(),
      },
      {
        n: 'Trend Following',
        tier: 2,
        mech: 'Momentum',
        d: 'MA10 berada di atas MA20 dan keduanya masih menanjak.',
        f: (r) => r.ma10 > r.ma20 && r.ma20rise && r.ma10rise && r.c > r.ma10 && r.val >= getAmbangNilai(),
      },
      {
        n: 'Price Breakout MA20 Today',
        tier: 2,
        mech: 'Perubahan tren',
        d: 'Baru menembus MA20 tanpa konfirmasi volume.',
        f: (r) => r.xMA20up && r.val >= getAmbangNilai(),
      },
      {
        n: 'Foreign Inflow Confirmation',
        tier: 2,
        mech: 'Aliran dana',
        d: 'Harga menguat sepekan dan asing membukukan pembelian bersih.',
        f: (r) => r.r5 > 3 && r.fnet5 != null && r.fnet5 > 2 && r.val >= getAmbangNilai(),
      },
      {
        n: 'Testing Support',
        tier: 2,
        mech: 'Pembalikan',
        d: 'Bergerak mendekati titik terendah 20 hari.',
        f: (r) => r.dLo <= 4 && r.val >= 5e9,
      },
      {
        n: 'Wide Range Quiet Frequency',
        tier: 2,
        mech: 'Peluang naik',
        d: 'Rentang pergerakan 10 hari lebar, frekuensi di bawah rata-rata, tutup di bagian atas.',
        f: (r) => r.freqr < 1 && r.rng10 > 15 && r.clsPos != null && r.clsPos > 60 && r.val >= getAmbangNilai(),
      },
      {
        n: 'Overextended Spike',
        tier: 2,
        mech: 'Peringatan',
        d: 'Melonjak lebih dari 4% dengan volume berlipat.',
        f: (r) => r.chg >= 4 && r.volr >= 2 && r.val >= 5e9,
      },
      {
        n: 'Quiet Volume Strong Close',
        tier: 2,
        mech: 'Peluang naik',
        d: 'Saham bergejolak ditutup di bagian atas rentang hariannya, volume di bawah rata-rata.',
        f: (r) => r.volr < 1 && r.atr > 4 && r.clsPos != null && r.clsPos > 60 && r.val >= getAmbangNilai(),
      },
    ],
  },
  {
    id: 'avoid',
    n: 'Sebaiknya Dihindari',
    badge: 'hindari',
    sub: 'terukur di bawah rata-rata pasar di kedua paruh; ditampilkan agar tidak keliru dikejar',
    items: [
      {
        n: 'Far Above MA20',
        tier: 3,
        mech: 'Momentum',
        warn: 1,
        d: 'Harga sudah lebih dari 20% di atas MA20.',
        f: (r) => r.ma20p >= 20 && r.val >= 5e9,
      },
      {
        n: 'Volatile Well Above Support',
        tier: 3,
        mech: 'Momentum',
        warn: 1,
        d: 'Rentang pergerakan lebar dan harga jauh meninggalkan dasar 20 hari.',
        f: (r) => r.rng10 > 15 && r.dLo > 15 && r.val >= getAmbangNilai(),
      },
      {
        n: 'Volume Build-Up with Bid Support',
        tier: 3,
        mech: 'Order book',
        warn: 1,
        d: 'Rata-rata volume 5 hari naik > 50% dan antrean beli mendominasi.',
        f: (r) => r.volTr10 != null && r.volTr10 > 50 && r.bidof != null && r.bidof > 25 && r.val >= getAmbangNilai(),
      },
      {
        n: 'MA5 Wick Test',
        tier: 3,
        mech: 'Retracement',
        warn: 1,
        d: 'Terendah menembus MA5 namun penutupan bertahan di atasnya.',
        f: (r) => r.ma5 != null && r.lo != null && r.lo <= r.ma5 * 1.005 && r.c >= r.ma5 && r.ma5rise && r.ext5 >= 3 && r.val >= getAmbangNilai(),
      },
      {
        n: 'Rising Volume and Rising Bids',
        tier: 3,
        mech: 'Order book',
        warn: 1,
        d: 'Volume menanjak dan ketimpangan antrean bergerak konsisten ke arah pembeli 10 hari.',
        f: (r) => r.volTr10 != null && r.volTr10 > 50 && r.boSlope != null && r.boSlope > 2 && r.val >= getAmbangNilai(),
      },
      {
        n: 'MA20 Breakout on Strong Volume',
        tier: 3,
        mech: 'Perubahan tren',
        warn: 1,
        d: 'Menembus MA20 hari ini dengan volume > 2x dan MA20 menanjak.',
        f: (r) => r.xMA20up && r.volr20 > 2 && r.ma20rise && r.val >= getAmbangNilai(),
      },
      {
        n: 'High Volume Breakout',
        tier: 3,
        mech: 'Volume',
        warn: 1,
        d: 'Volume lebih dari 2x rata-rata 20 hari tanpa syarat lain.',
        f: (r) => r.volr20 > 2 && r.val >= getAmbangNilai(),
      },
      {
        n: 'Rising Frequency Above Support',
        tier: 3,
        mech: 'Volume',
        warn: 1,
        d: 'Frekuensi transaksi meningkat tajam sementara harga jauh di atas dasarnya.',
        f: (r) => r.freqr > 1.5 && r.dLo > 15 && r.val >= getAmbangNilai(),
      },
      {
        n: 'Crowded Advance',
        tier: 3,
        mech: 'Peringatan',
        warn: 1,
        d: 'Harga menguat sepekan dan jumlah transaksi melonjak > 20%.',
        f: (r) => r.r5 > 3 && r.freqTr != null && r.freqTr > 0.2 && r.val >= getAmbangNilai(),
      },
      {
        n: 'Advance on Foreign Selling',
        tier: 3,
        mech: 'Peringatan',
        warn: 1,
        d: 'Harga naik sepekan namun asing justru melepas.',
        f: (r) => r.r5 > 3 && r.fnet5 != null && r.fnet5 < -2 && r.val >= getAmbangNilai(),
      },
      {
        n: 'Silent Accumulation',
        tier: 3,
        mech: 'Volume',
        warn: 1,
        d: 'Volume naik jelas namun harga bergerak tipis dan menempel di MA5.',
        f: (r) => r.volr >= 2 && Math.abs(r.chg) < 2 && r.ma5p > -1 && r.val >= 5e9,
      },
      {
        n: 'Oversold Below MA20',
        tier: 3,
        mech: 'Pembalikan',
        warn: 1,
        d: 'Harga tertekan lebih dari 10% di bawah MA20.',
        f: (r) => r.ma20p <= -10 && r.val >= 5e9,
      },
    ],
  },
];

export const SECTIONS = [
  {
    id: 'senyap',
    n: 'Akumulasi Senyap',
    badge: 'menarik',
    sub: 'barang dikumpulkan tanpa harga dibiarkan lari — diukur terpisah, tidak ikut menggerakkan skor konsensus',
    items: [
      {
        n: 'Quiet Range with Bid Support',
        tier: 1,
        mech: 'Rentang sempit, tekanan beli',
        d: 'Rentang harian di bawah 3% dengan ketidakseimbangan buku order di atas +40, artinya volume antrean beli jauh melebihi antrean jual.',
        f: (r) => r.boNow != null && r.boNow >= 40 && r.rngHari != null && r.rngHari <= 0.03 && r.val >= getAmbangNilai() && r._skor != null && r._skor >= 0.5745,
      },
    ],
  },
  {
    id: 'hit',
    n: 'Peluang Kenaikan Tertinggi',
    badge: 'menarik',
    sub: 'terukur lebih baik daripada rata-rata pasar di kedua paruh periode pengujian',
    items: [
      {
        n: 'Foreign Accumulation Near High',
        tier: 1,
        mech: 'Akumulasi asing',
        d: 'Net beli asing 5 hari > 2%, bid/offer > 25, menempel puncak 20 hari (-4% s/d 0%), dan perubahan harian <= 2%.',
        f: (r) => r.fnet5 != null && r.fnet5 > 2 && r.bidof != null && r.bidof > 25 && r.dHi != null && r.dHi >= -4 && r.dHi <= 0 && r.chg <= 2 && r.val >= getAmbangNilai(),
      },
      {
        n: 'Foreign Buying Mild Advance',
        tier: 1,
        mech: 'Akumulasi asing',
        d: 'Kenaikan moderat 0,5% s/d 1,5%, rentang harian <= 3%, disertai net beli asing 5 hari > 2%.',
        f: (r) => r.chg >= 0.5 && r.chg <= 1.5 && r.rngPct != null && r.rngPct <= 3 && r.fnet5 != null && r.fnet5 > 2 && r.val >= getAmbangNilai(),
      },
      {
        n: 'Tight Range Not Extended',
        tier: 1,
        mech: 'Konsolidasi',
        d: 'Perubahan -0,8% s/d 1,5%, rentang harian <= 2,8%, dan belum melar jauh dari MA5 (ext5 <= 1%).',
        f: (r) => r.chg >= -0.8 && r.chg <= 1.5 && r.rngPct != null && r.rngPct <= 2.8 && r.ext5 <= 1 && r.val >= getAmbangNilai(),
      },
      {
        n: 'Tight Consolidation Below High',
        tier: 1,
        mech: 'Konsolidasi',
        d: 'Konsolidasi ketat di bawah puncak (-3% s/d -1% dari high 20 hari) dengan rentang harian <= 2,8%.',
        f: (r) => r.dHi != null && r.dHi >= -3 && r.dHi <= -1 && r.rngPct != null && r.rngPct <= 2.8 && r.val >= getAmbangNilai(),
      },
      {
        n: 'Calm Day Near High',
        tier: 1,
        mech: 'Peluang naik',
        d: 'Bergejolak, menempel di puncak 20 hari, tetapi hari ini bergerak tenang.',
        f: (r) => r.chg < 2 && r.atr > 4 && r.dHi > -1 && r.val >= getAmbangNilai(),
      },
      {
        n: 'MA10 Retracement in Uptrend',
        tier: 1,
        mech: 'Retracement',
        d: 'Kembali menguji MA10 dengan susunan rata-rata bergerak masih tersusun naik.',
        f: (r) => r.ma10 != null && (r.c / r.ma10 - 1) * 100 >= 0 && (r.c / r.ma10 - 1) * 100 <= 2 && r.align && r.val >= getAmbangNilai(),
      },
      {
        n: 'Foreign Inflow Confirmation',
        tier: 1,
        mech: 'Aliran dana',
        d: 'Harga menguat sepekan dan asing membukukan pembelian bersih.',
        f: (r) => r.r5 > 3 && r.fnet5 != null && r.fnet5 > 2 && r.val >= getAmbangNilai(),
      },
      {
        n: 'Volatile Resistance Breakout',
        tier: 1,
        mech: 'Breakout',
        d: 'Rentang pergerakan 10 hari lebar dan harga menembus resisten lebih dari 3%.',
        f: (r) => r.rng10 > 15 && r.brkH3 && r.val >= getAmbangNilai(),
      },
      {
        n: 'Bid Pressure + Foreign Inflow',
        tier: 1,
        mech: 'Aliran dana',
        d: 'Antrean beli mendominasi di penutupan, asing net buy sepekan, kapitalisasi di bawah Rp 5 T.',
        f: (r) => r.bidof != null && r.bidof > 25 && r.fnet5 != null && r.fnet5 > 0 && r.mcapT != null && r.mcapT < 5 && r.val >= getAmbangNilai(),
      },
      {
        n: 'Quiet Pullback Above MA20',
        tier: 1,
        mech: 'Koreksi ringan',
        d: 'Koreksi tipis di atas MA20 yang disertai tren volume/frekuensi mereda.',
        f: (r) => r.r5 < 0 && r.r5 >= -5 && r.ma20p > 0 && r.volTr10 != null && r.volTr10 < 0 && r.val >= getAmbangNilai(),
      },
      {
        n: 'Shallow Pullback in Uptrend',
        tier: 1,
        mech: 'Koreksi ringan',
        d: 'Harga terkoreksi tipis kurang dari 5% dalam lima hari, masih di atas MA20 dan struktur puncak/lembah meninggi.',
        f: (r) => r.r5 < 0 && r.r5 >= -5 && r.ma20p > 0 && r.trend === 1 && r.val >= getAmbangNilai(),
      },
    ],
  },
  {
    id: 'wait',
    n: 'Pantau Dulu',
    badge: 'tunggu',
    sub: 'hasilnya berbeda arah antara dua paruh periode pengujian, atau selisihnya tipis',
    items: [
      {
        n: 'Far Above MA20',
        tier: 2,
        mech: 'Momentum',
        d: 'Harga sudah lebih dari 20% di atas MA20.',
        f: (r) => r.ma20p >= 20 && r.val >= 5e9,
      },
      {
        n: 'Resistance Breakout on Volume',
        tier: 2,
        mech: 'Breakout',
        d: 'Menembus resisten lebih dari 3% disertai volume di atas rata-rata.',
        f: (r) => r.brkH3 && r.volr > 1.5 && r.val >= getAmbangNilai(),
      },
      {
        n: 'High Turnover + Bid Pressure',
        tier: 2,
        mech: 'Aliran dana',
        d: 'Perputaran di atas 0,5% saham beredar disertai antrean beli dominan dan arus dana asing masuk.',
        f: (r) => r.turn != null && r.turn > 0.5 && r.bidof != null && r.bidof > 25 && r.fnet5 != null && r.fnet5 > 0 && r.val >= getAmbangNilai(),
      },
      {
        n: 'Large Lot Accumulation',
        tier: 2,
        mech: 'Ukuran transaksi',
        hold: 13,
        d: 'Volume naik sedang sementara jumlah transaksi menurun, dan harga bergerak mendatar.',
        f: (r) => r.volr > 1.3 && r.freqr < 1 && r.rng10 < 15 && r.val >= getAmbangNilai(),
      },
      {
        n: 'Frequency Dry Up on Weakness',
        tier: 2,
        mech: 'Kejenuhan jual',
        d: 'Harga melemah sepekan dan jumlah transaksi ikut mengering lebih dari 20%.',
        f: (r) => r.r5 < -3 && r.freqTr != null && r.freqTr < -0.2 && r.val >= getAmbangNilai(),
      },
      {
        n: 'Trend Following',
        tier: 2,
        mech: 'Momentum',
        d: 'MA10 berada di atas MA20 dan keduanya masih menanjak.',
        f: (r) => r.ma10 > r.ma20 && r.ma20rise && r.ma10rise && r.c > r.ma10 && r.val >= getAmbangNilai(),
      },
      {
        n: 'Wide Range Quiet Frequency',
        tier: 2,
        mech: 'Peluang naik',
        d: 'Rentang pergerakan 10 hari lebar, frekuensi di bawah rata-rata, tutup di bagian atas.',
        f: (r) => r.freqr < 1 && r.rng10 > 15 && r.clsPos != null && r.clsPos > 60 && r.val >= getAmbangNilai(),
      },
      {
        n: 'Quiet Volume Strong Close',
        tier: 2,
        mech: 'Peluang naik',
        d: 'Saham bergejolak ditutup di bagian atas rentang hariannya, volume di bawah rata-rata.',
        f: (r) => r.volr < 1 && r.atr > 4 && r.clsPos != null && r.clsPos > 60 && r.val >= getAmbangNilai(),
      },
      {
        n: 'Foreign Selling Exhaustion',
        tier: 2,
        mech: 'Kejenuhan jual',
        d: 'Harga melemah lebih dari 3% sepekan sementara asing terus melepas.',
        f: (r) => r.r5 < -3 && r.fnet5 != null && r.fnet5 < -2 && r.val >= getAmbangNilai(),
      },
      {
        n: 'Testing Support',
        tier: 2,
        mech: 'Pembalikan',
        d: 'Bergerak mendekati titik terendah 20 hari.',
        f: (r) => r.dLo <= 4 && r.val >= 5e9,
      },
      {
        n: 'Weak Close on High Volatility',
        tier: 2,
        mech: 'Pembalikan',
        d: 'Saham bergejolak yang ditutup di bagian bawah rentang hariannya.',
        f: (r) => r.atr > 3 && r.clsPos != null && r.clsPos < 30 && r.val >= getAmbangNilai(),
      },
      {
        n: 'Faded Into The Close',
        tier: 2,
        mech: 'Peringatan',
        d: 'Sempat menguat tinggi namun ditutup di dasar rentang hariannya.',
        f: (r) => r.clsPos != null && r.clsPos <= 15 && r.rngPct >= 4 && r.val >= 5e9,
      },
      {
        n: 'Strong Close on High Volatility',
        tier: 2,
        mech: 'Momentum',
        d: 'Saham bergejolak yang ditutup di bagian atas rentang hariannya.',
        f: (r) => r.atr > 3 && r.clsPos != null && r.clsPos > 70 && r.val >= getAmbangNilai(),
      },
    ],
  },
  {
    id: 'avoid',
    n: 'Sebaiknya Dihindari',
    badge: 'hindari',
    sub: 'terukur di bawah rata-rata pasar di kedua paruh; ditampilkan agar tidak keliru dikejar',
    items: [
      {
        n: 'Block Trade Breakout',
        tier: 3,
        mech: 'Tembus EMA20 lewat transaksi besar',
        warn: 1,
        d: 'Harga menembus ke atas EMA 20 hari disertai volume > 2x rata-rata 20 hari dan lot per transaksi > 1,5x rata-ratanya.',
        f: (r) => r.xEMA20up && r.volr20i > 2 && r.lotTrxN >= 25 && r.lotTrxR > 1.5 && r.c >= 50 && r.val > 5e9,
      },
      {
        n: 'Gap Up Holding',
        tier: 3,
        mech: 'Breakout',
        warn: 1,
        d: 'Dibuka melompat dari penutupan sebelumnya dan celah harga bertahan sampai penutupan.',
        f: (r) => r.gap >= 1 && r.c >= r.o && r.val >= 5e9,
      },
      {
        n: 'Price Breakout MA20 Today',
        tier: 3,
        mech: 'Perubahan tren',
        warn: 1,
        d: 'Baru menembus MA20 tanpa konfirmasi volume.',
        f: (r) => r.xMA20up && r.val >= getAmbangNilai(),
      },
      {
        n: 'Overextended Spike',
        tier: 3,
        mech: 'Peringatan',
        warn: 1,
        d: 'Melonjak lebih dari 4% dengan volume berlipat.',
        f: (r) => r.chg >= 4 && r.volr >= 2 && r.val >= 5e9,
      },
      {
        n: 'MA20 Breakout on Strong Volume',
        tier: 3,
        mech: 'Perubahan tren',
        warn: 1,
        d: 'Menembus MA20 hari ini dengan volume > 2x dan MA20 menanjak.',
        f: (r) => r.xMA20up && r.volr20 > 2 && r.ma20rise && r.val >= getAmbangNilai(),
      },
      {
        n: 'Rising Frequency Above Support',
        tier: 3,
        mech: 'Volume',
        warn: 1,
        d: 'Frekuensi transaksi meningkat tajam sementara harga jauh di atas dasarnya.',
        f: (r) => r.freqr > 1.5 && r.dLo > 15 && r.val >= getAmbangNilai(),
      },
      {
        n: 'Crowded Advance',
        tier: 3,
        mech: 'Peringatan',
        warn: 1,
        d: 'Harga menguat sepekan dan jumlah transaksi melonjak > 20%.',
        f: (r) => r.r5 > 3 && r.freqTr != null && r.freqTr > 0.2 && r.val >= getAmbangNilai(),
      },
      {
        n: 'Volatile Well Above Support',
        tier: 3,
        mech: 'Momentum',
        warn: 1,
        d: 'Rentang pergerakan lebar dan harga jauh meninggalkan dasar 20 hari.',
        f: (r) => r.rng10 > 15 && r.dLo > 15 && r.val >= getAmbangNilai(),
      },
      {
        n: 'Rising Volume and Rising Bids',
        tier: 3,
        mech: 'Order book',
        warn: 1,
        d: 'Volume menanjak dan ketimpangan antrean bergerak konsisten ke arah pembeli 10 hari.',
        f: (r) => r.volTr10 != null && r.volTr10 > 50 && r.boSlope != null && r.boSlope > 2 && r.val >= getAmbangNilai(),
      },
      {
        n: 'Volume Build-Up with Bid Support',
        tier: 3,
        mech: 'Order book',
        warn: 1,
        d: 'Rata-rata volume 5 hari naik > 50% dan antrean beli mendominasi.',
        f: (r) => r.volTr10 != null && r.volTr10 > 50 && r.bidof != null && r.bidof > 25 && r.val >= getAmbangNilai(),
      },
      {
        n: 'Advance on Foreign Selling',
        tier: 3,
        mech: 'Peringatan',
        warn: 1,
        d: 'Harga naik sepekan namun asing justru melepas.',
        f: (r) => r.r5 > 3 && r.fnet5 != null && r.fnet5 < -2 && r.val >= getAmbangNilai(),
      },
      {
        n: 'Silent Accumulation',
        tier: 3,
        mech: 'Volume',
        warn: 1,
        d: 'Volume naik jelas namun harga bergerak tipis dan menempel di MA5.',
        f: (r) => r.volr >= 2 && Math.abs(r.chg) < 2 && r.ma5p > -1 && r.val >= 5e9,
      },
      {
        n: 'Oversold Below MA20',
        tier: 3,
        mech: 'Pembalikan',
        warn: 1,
        d: 'Harga tertekan lebih dari 10% di bawah MA20.',
        f: (r) => r.ma20p <= -10 && r.val >= 5e9,
      },
      {
        n: 'High Volume Breakout',
        tier: 3,
        mech: 'Volume',
        warn: 1,
        d: 'Volume lebih dari 2x rata-rata 20 hari tanpa syarat lain.',
        f: (r) => r.volr20 > 2 && r.val >= getAmbangNilai(),
      },
      {
        n: 'MA5 Wick Test',
        tier: 3,
        mech: 'Retracement',
        warn: 1,
        d: 'Terendah menembus MA5 namun penutupan bertahan di atasnya.',
        f: (r) => r.ma5 != null && r.lo != null && r.lo <= r.ma5 * 1.005 && r.c >= r.ma5 && r.ma5rise && r.ext5 >= 3 && r.val >= getAmbangNilai(),
      },
    ],
  },
];

[SECTIONS, SECTIONS_PICKS].forEach((list) => list.forEach((S) => S.items.forEach((F) => { F._badge = S.badge; })));

export function csaStruct(c, h, l, k = 2) {
  const ph = [];
  const pl = [];
  for (let j = k; j < h.length - k; j++) {
    if (!h[j] || !l[j]) continue;
    let isH = true;
    let isL = true;
    for (let d = -k; d <= k; d++) {
      if (!h[j + d] || !l[j + d]) { isH = isL = false; break; }
      if (h[j + d] > h[j]) isH = false;
      if (l[j + d] < l[j]) isL = false;
    }
    if (isH) ph.push(j);
    if (isL) pl.push(j);
  }
  const i = c.length - 1;
  const H = ph.filter((j) => j + k <= i).slice(-2);
  const L = pl.filter((j) => j + k <= i).slice(-2);
  let trend = 0;
  if (H.length === 2 && L.length === 2) {
    if (h[H[1]] > h[H[0]] && l[L[1]] > l[L[0]]) trend = 1;
    else if (h[H[1]] < h[H[0]] && l[L[1]] < l[L[0]]) trend = -1;
  }
  const LH = H.length ? h[H[H.length - 1]] : null;
  const LL = L.length ? l[L[L.length - 1]] : null;
  return {
    trend,
    LH,
    LL,
    brkH: LH != null && c[i] > LH,
    brkH3: LH != null && c[i] > LH * 1.03,
    brkL: LL != null && c[i] < LL,
    brkL3: LL != null && c[i] < LL * 0.97,
  };
}

const SKOR_FITUR = ['boNow', 'rngHari', 'mVol20', 'mFreqr', 'mTutup', 'mMa20'];
const SKOR_KOEF = [0.327, -0.5334, -0.0458, -0.2283, -0.4152, 0.3];
const SKOR_B0 = 0.2619;

export function skorPeluang(rows) {
  const n = rows.length;
  if (n < 20) {
    rows.forEach((r) => { r._skor = null; });
    return;
  }
  const rank = {};
  SKOR_FITUR.forEach((f) => {
    const v = rows.map((r) => r[f]).filter((x) => x != null).sort((a, b) => a - b);
    rank[f] = (x) => {
      if (x == null || !v.length) return null;
      let lo = 0;
      let sama = 0;
      for (const y of v) {
        if (y < x) lo++;
        else if (y === x) sama++;
      }
      return (lo + 0.5 * sama) / v.length;
    };
  });
  rows.forEach((r) => {
    let z = SKOR_B0;
    let ada = 0;
    SKOR_FITUR.forEach((f, k) => {
      const p = rank[f](r[f]);
      if (p == null) return;
      z += SKOR_KOEF[k] * p;
      ada++;
    });
    r._skor = ada === SKOR_FITUR.length ? 1 / (1 + Math.exp(-z)) : null;
  });
}

export function dayRows(uni, atIdx) {
  if (!uni || !uni.days || !uni.e) return [];
  const W = uni.days;
  const E = uni.e;
  const i = atIdx == null ? W.length - 1 : atIdx;
  const ambang = getAmbangNilai();
  const out = [];

  Object.keys(E).forEach((t) => {
    const d = E[t];
    const c = d.c;
    const o = d.o;
    const h = d.h;
    const l = d.l;
    const v = d.v.map((x) => x * 1000);
    const val = d.val.map((x) => (x || 0) * 1e6);
    if (!c[i] || !v[i] || val[i] < ambang) return;
    if (!h[i] || !l[i]) return;
    const w20 = c.slice(Math.max(0, i - 19), i + 1);
    if (w20.length < 11 || w20.some((x) => !x)) return;
    const vw = v.slice(Math.max(0, i - 20), i).filter((x) => x);
    if (!vw.length) return;
    const ma5 = (c[i] + c[i - 1] + c[i - 2] + c[i - 3] + c[i - 4]) / 5;
    const sl = (a, b2) => {
      const w = c.slice(a, b2);
      return w.some((x) => !x) ? null : w.reduce((x, y) => x + y, 0) / w.length;
    };
    const ma10 = sl(i - 9, i + 1);
    const pm10 = sl(i - 10, i);
    const ma20v = sl(i - 19, i + 1);
    const pm20 = sl(i - 20, i);
    const vw20 = v.slice(Math.max(0, i - 20), i).filter((x) => x);
    const avg20 = vw20.length ? vw20.reduce((a2, b2) => a2 + b2, 0) / vw20.length : 0;
    const fq = d.f || [];
    const fw20 = fq.slice(Math.max(0, i - 20), i).filter((x) => x);
    const avgF = fw20.length ? fw20.reduce((a2, b2) => a2 + b2, 0) / fw20.length : 0;
    const freqR = avgF && fq[i] ? fq[i] / avgF : 0;

    const emaAt = (arr, n, sampai) => {
      const k = 2 / (n + 1);
      let e = null;
      for (let z = 0; z <= sampai; z++) {
        const x = arr[z];
        if (x == null) continue;
        e = e == null ? x : x * k + e * (1 - k);
      }
      return e;
    };
    const ema20 = emaAt(c, 20, i);
    const ema20p = i > 0 ? emaAt(c, 20, i - 1) : null;
    const fw30 = fq.slice(Math.max(0, i - 30), i).filter((x) => x);
    const avgF30 = fw30.length ? fw30.reduce((a2, b2) => a2 + b2, 0) / fw30.length : 0;
    const freqR30 = avgF30 && fq[i] ? fq[i] / avgF30 : 0;
    const freqN30 = fw30.length;

    const vw20i = v.slice(Math.max(0, i - 19), i + 1).filter((x) => x);
    const avg20i = vw20i.length ? vw20i.reduce((a2, b2) => a2 + b2, 0) / vw20i.length : 0;
    const volr20i = avg20i ? v[i] / avg20i : 0;
    const fw30i = fq.slice(Math.max(0, i - 29), i + 1).filter((x) => x);
    const avgF30i = fw30i.length ? fw30i.reduce((a2, b2) => a2 + b2, 0) / fw30i.length : 0;
    const freqR30i = avgF30i && fq[i] ? fq[i] / avgF30i : 0;

    const lptArr = [];
    for (let z = Math.max(0, i - 29); z <= i; z++) {
      if (fq[z] && v[z]) lptArr.push(v[z] / fq[z]);
    }
    const lptMA = lptArr.length ? lptArr.reduce((a2, b2) => a2 + b2, 0) / lptArr.length : 0;
    const lotTrxR = lptMA && fq[i] && v[i] ? v[i] / fq[i] / lptMA : 0;
    const lotTrxN = lptArr.length;

    const boNow = d.bo && d.bo[i] != null ? d.bo[i] : null;
    const rngHari = h[i] && l[i] && c[i] ? (h[i] - l[i]) / c[i] : null;
    const tutupDiRentang = h[i] > l[i] ? (c[i] - l[i]) / (h[i] - l[i]) : null;
    const ma20abs = (() => {
      const w = c.slice(Math.max(0, i - 19), i + 1).filter((x) => x);
      return w.length >= 12 ? w.reduce((a2, b2) => a2 + b2, 0) / w.length : null;
    })();
    const ma20rel = ma20abs ? c[i] / ma20abs - 1 : null;
    const vol20m = (() => {
      const r = [];
      for (let z = Math.max(1, i - 19); z <= i; z++) {
        if (c[z] && c[z - 1]) r.push(c[z] / c[z - 1] - 1);
      }
      if (r.length < 12) return null;
      const mu = r.reduce((a2, b2) => a2 + b2, 0) / r.length;
      return Math.sqrt(r.reduce((a2, b2) => a2 + (b2 - mu) * (b2 - mu), 0) / r.length);
    })();
    const xEMA20up = ema20 != null && ema20p != null && c[i - 1] != null ? c[i] > ema20 && c[i - 1] < ema20p : false;
    let fs5 = 0;
    let vs5 = 0;
    for (let k = Math.max(0, i - 4); k <= i; k++) {
      fs5 += (d.fn && d.fn[k]) || 0;
      vs5 += v[k] || 0;
    }
    const fnet5 = vs5 ? (100 * fs5) / vs5 : null;
    const f3 = fq.slice(Math.max(0, i - 2), i + 1).filter((x) => x);
    const f5b = fq.slice(Math.max(0, i - 7), i - 2).filter((x) => x);
    const va = v.slice(Math.max(0, i - 4), i + 1).filter((x) => x);
    const vb = v.slice(Math.max(0, i - 9), i - 4).filter((x) => x);
    const volTr10 = va.length >= 4 && vb.length >= 4
      ? (va.reduce((a2, b2) => a2 + b2, 0) / va.length / (vb.reduce((a2, b2) => a2 + b2, 0) / vb.length) - 1) * 100
      : null;

    const bow = (d.bo || []).slice(Math.max(0, i - 9), i + 1).filter((x) => x != null);
    let boSlope = null;
    if (bow.length >= 8) {
      const n2 = bow.length;
      const mx = (n2 - 1) / 2;
      const my = bow.reduce((a2, b2) => a2 + b2, 0) / n2;
      let numVal = 0;
      let den = 0;
      bow.forEach((y, k) => {
        numVal += (k - mx) * (y - my);
        den += (k - mx) ** 2;
      });
      boSlope = den ? numVal / den : 0;
    }

    const lotNow = fq[i] && v[i] ? v[i] / fq[i] : null;
    const lotHist = [];
    for (let k = Math.max(0, i - 20); k < i; k++) if (v[k] && fq[k]) lotHist.push(v[k] / fq[k]);
    const lotR = lotNow && lotHist.length >= 10 ? lotNow / (lotHist.reduce((a2, b2) => a2 + b2, 0) / lotHist.length) : null;
    const freqTr = f3.length >= 3 && f5b.length >= 4
      ? f3.reduce((a2, b2) => a2 + b2, 0) / f3.length / (f5b.reduce((a2, b2) => a2 + b2, 0) / f5b.length) - 1
      : null;
    const ma20 = ma20v != null ? ma20v : w20.reduce((a, b) => a + b, 0) / w20.length;
    const pm5 = (c[i - 1] + c[i - 2] + c[i - 3] + c[i - 4] + c[i - 5]) / 5;
    const pw = c.slice(Math.max(0, i - 20), i);
    const pma20 = pw.reduce((a, b) => a + b, 0) / pw.length;
    const avgv = vw.reduce((a, b) => a + b, 0) / vw.length;
    const hi = Math.max(...w20);
    const lo = Math.min(...w20);
    const w10 = c.slice(i - 9, i + 1);
    const rets = [];
    for (let k = 1; k < w20.length; k++) rets.push(w20[k] / w20[k - 1] - 1);
    const m = rets.reduce((a, b) => a + b, 0) / rets.length;
    const sd = Math.sqrt(rets.reduce((a, b) => a + (b - m) ** 2, 0) / Math.max(1, rets.length - 1)) * 100;

    const previous = uni.prevRefs?.[W[i]]?.[t] ?? c[i - 1];

    out.push({
      t,
      n: d.n,
      c: c[i],
      o: o[i],
      h: h[i],
      l: l[i],
      chg: previous ? (c[i] / previous - 1) * 100 : 0,
      ma5p: (c[i] / ma5 - 1) * 100,
      ma20p: (c[i] / ma20 - 1) * 100,
      volr: v[i] / avgv,
      val: val[i],
      hi,
      lo,
      dHi: (c[i] / hi - 1) * 100,
      dLo: (c[i] / lo - 1) * 100,
      atr: sd,
      r5: c[i - 5] ? (c[i] / c[i - 5] - 1) * 100 : 0,
      r3: c[i - 3] ? (c[i] / c[i - 3] - 1) * 100 : 0,
      rng10: (Math.max(...w10) / Math.min(...w10) - 1) * 100,
      dHi10: (c[i] / Math.max(...w10) - 1) * 100,
      dHi60: (c[i] / Math.max(...c.slice(0, i + 1).filter((x) => x)) - 1) * 100,
      gc: ma5 > ma20 && pm5 <= pma20,
      down3: c[i - 1] < c[i - 2] && c[i - 2] < c[i - 3] && c[i - 3] < c[i - 4],
      gap: o[i] && previous ? (o[i] / previous - 1) * 100 : 0,
      clsPos: h[i] && l[i] && h[i] > l[i] ? ((c[i] - l[i]) / (h[i] - l[i])) * 100 : null,
      ...csaStruct(c.slice(0, i + 1), h.slice(0, i + 1), l.slice(0, i + 1), 2),
      ma10,
      ma20,
      ma5,
      ma5rise: pm5 != null ? ma5 > pm5 : false,
      align: ma10 != null && ma20 != null ? ma5 > ma10 && ma10 > ma20 : false,
      ext5: (() => {
        let mx = 0;
        for (let k = Math.max(0, i - 5); k < i; k++) if (c[k] > mx) mx = c[k];
        return ma5 ? (mx / ma5 - 1) * 100 : 0;
      })(),
      volr20: avg20 ? v[i] / avg20 : 0,
      freqr: freqR,
      freqr30: freqR30,
      freqN30,
      ema20,
      xEMA20up,
      volr20i,
      freqr30i: freqR30i,
      freqN30i: fw30i.length,
      boNow,
      rngHari,
      mVol20: vol20m,
      mFreqr: freqR,
      mTutup: tutupDiRentang,
      mMa20: ma20rel,
      lotTrxR,
      lotTrxN,
      lotR,
      bidof: (() => {
        if (!d.bo) return null;
        for (let k = i; k >= Math.max(0, i - 2); k--) if (d.bo[k] != null) return d.bo[k];
        return null;
      })(),
      bidofAge: (() => {
        if (!d.bo) return null;
        for (let k = i; k >= Math.max(0, i - 2); k--) if (d.bo[k] != null) return i - k;
        return null;
      })(),
      fnet5,
      freqTr,
      volTr10,
      boSlope,
      turn: (d.lsByDate ? d.lsByDate[i] : d.ts) && v[i] ? (100 * v[i]) / (d.lsByDate ? d.lsByDate[i] : d.ts) : null,
      mcapT: (d.lsByDate ? d.lsByDate[i] : d.ls) && c[i] ? ((d.lsByDate ? d.lsByDate[i] : d.ls) * c[i]) / 1e12 : null,
      xMA10up: pm10 != null && c[i - 1] != null ? c[i] > ma10 && c[i - 1] <= pm10 : false,
      xMA20up: pm20 != null && c[i - 1] != null ? c[i] > ma20 && c[i - 1] <= pm20 : false,
      ma10rise: pm10 != null ? ma10 > pm10 : false,
      ma20rise: pm20 != null ? ma20 > pm20 : false,
      rngPct: h[i] && l[i] && l[i] > 0 ? (h[i] / l[i] - 1) * 100 : 0,
    });
  });

  skorPeluang(out);
  return out;
}

export function netAt(uni, idx) {
  const rows = dayRows(uni, idx);
  const net = {};
  SECTIONS.forEach((S) =>
    S.items.forEach((F) => {
      if (S.id === 'baru' || S.id === 'senyap') return;
      rows
        .filter((r) => {
          try { return F.f(r); } catch { return false; }
        })
        .sort((a, b) => b.val - a.val)
        .slice(0, 10)
        .forEach((r) => {
          net[r.t] = (net[r.t] || 0) + (S.badge === 'hindari' ? -1 : 1);
        });
    }),
  );
  return net;
}

export function levels(r) {
  const a = r.atr;
  if (!a || !r.c) return null;
  const atas = r.c;
  const bawah = r.ma5p > 0 && r.ma5 ? r.ma5 : r.c * 0.99;
  const acuan = atas;
  const st = r.ma5p > 7 ? 'melar' : r.ma5p >= 0 && r.ma5p <= 3 ? 'ideal' : 'wajar';
  return {
    dari: Math.min(bawah, atas),
    sampai: Math.max(bawah, atas),
    tp1: acuan * (1 + (1.5 * a) / 100),
    tp2: acuan * (1 + (3 * a) / 100),
    batas: acuan * (1 - (1.5 * a) / 100),
    resisten: r.hi && r.hi > acuan * 1.005 ? r.hi : null,
    status: st,
    atr: a,
  };
}

