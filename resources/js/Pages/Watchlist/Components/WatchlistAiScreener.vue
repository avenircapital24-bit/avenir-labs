<!--
  WatchlistAiScreener.vue
  Tab "AI Screener" (Avenir AI): Mesin ML Regresi Logistik 21 Fitur (in-browser),
  Pengurai Kalimat Bahasa Indonesia (NLP Parser + Chips), 14 Preset, Analis AI,
  Profil Hasil, Tabel Sortable/Paginasi + Sparkline, Ekspor CSV, dan 3 Dialog (A1, A3, A4) + A2.
  Disinkronkan 1:1 dengan PRD-Avenir-AI-Avenir-Picks & Avenir · Watchlist.html.
-->
<template>
  <div ref="hostEl" id="aiScreener"></div>
</template>

<script setup>
import { ref, onMounted, onUnmounted, watch } from 'vue';
import { createAvenirML } from '@/Composables/Watchlist/avenirMlEngine';
import { netAt } from '@/Composables/Watchlist/avenirScreenerDefinitions';
import { AvenirPicksChart } from '@/Composables/Watchlist/avenirPicksEngine';

const props = defineProps({
  uni: { type: Object, required: true },
  screenData: { type: Object, required: true },
});

const hostEl = ref(null);
const dialogIds = ['aiDetail', 'aiRuleDialog', 'aiSaveDialog', 'aiToast'];

function cleanupDialogs() {
  dialogIds.forEach((id) => {
    const el = document.getElementById(id);
    if (el) el.remove();
  });
}

function initModule() {
  const host = hostEl.value;
  if (!host || !props.screenData || !props.uni) return;

  cleanupDialogs();
  const D = JSON.parse(JSON.stringify(props.screenData));
  D.coverage = D.coverage || {};
  const HIST = props.uni && props.uni.days && props.uni.days.length ? props.uni : null;
  const ML = HIST ? createAvenirML(HIST) : null;
  const $ = (id) => document.getElementById(id);

  // Augment snapshot with _UNI indicators (A/D, RSI14, Volatility20, High/Low63, Turnover, BidOffer, Konsensus, ML)
  if (HIST) {
    const N = HIST.days.length - 1;
    let net = {};
    try { net = netAt(HIST, N) || {}; } catch { net = {}; }
    for (const row of D.stocks) {
      const e = HIST.e[row.symbol];
      row.konsensus = e ? (net[row.symbol] || 0) : null;
      if (!e) continue;
      const { c, h, l, v } = e;
      let ad = 0;
      let ok = 0;
      for (let k = Math.max(0, N - 19); k <= N; k++) {
        if (!c[k]) continue;
        ok++;
        const hi = h[k];
        const lo = l[k];
        if (hi && lo && hi > lo) ad += (((c[k] - lo) - (hi - c[k])) / (hi - lo)) * (v[k] || 0) * 1000;
      }
      row.ad_delta20 = ok >= 15 ? Math.round(ad) : null;

      const cl = c.slice(0, N + 1).filter((x) => x);
      if (cl.length >= 30) {
        let g = 0;
        let ls = 0;
        for (let k = 1; k <= 14; k++) {
          const d = cl[k] - cl[k - 1];
          if (d > 0) g += d;
          else ls -= d;
        }
        g /= 14;
        ls /= 14;
        for (let k = 15; k < cl.length; k++) {
          const d = cl[k] - cl[k - 1];
          g = (g * 13 + Math.max(d, 0)) / 14;
          ls = (ls * 13 + Math.max(-d, 0)) / 14;
        }
        row.rsi14 = +(ls === 0 ? (g === 0 ? 50 : 100) : 100 - 100 / (1 + g / ls)).toFixed(2);
      } else {
        row.rsi14 = null;
      }

      const rr = [];
      for (let k = Math.max(1, N - 19); k <= N; k++) if (c[k] && c[k - 1]) rr.push(c[k] / c[k - 1] - 1);
      if (rr.length >= 15) {
        const m = rr.reduce((a, b) => a + b, 0) / rr.length;
        row.volatility20 = +(100 * Math.sqrt(rr.reduce((a, b) => a + (b - m) ** 2, 0) / (rr.length - 1))).toFixed(3);
      } else {
        row.volatility20 = null;
      }

      const w = c.slice(Math.max(0, N - 62), N + 1).filter((x) => x);
      if (w.length >= 40) {
        row.high63_gap = +(100 * (c[N] / Math.max(...w) - 1)).toFixed(3);
        row.low63_gap = +(100 * (c[N] / Math.min(...w) - 1)).toFixed(3);
      } else {
        row.high63_gap = row.low63_gap = null;
      }
      row.turnover = e.ts && v[N] ? +((100 * v[N] * 1000) / e.ts).toFixed(4) : null;
      row.bidoffer = e.bo && e.bo[N] != null && v[N] ? e.bo[N] : null;
    }

    try {
      const M = ML && ML.run();
      if (M) {
        for (const row of D.stocks) {
          const sc = M.scores[row.symbol];
          row.ai_prob = sc ? +(sc.p * 100).toFixed(1) : null;
          row.ai_rank = sc ? sc.rank : null;
          row.anomaly = sc ? +sc.anomaly.toFixed(2) : null;
        }
      }
    } catch (err) {
      console.error('AvenirML error:', err);
    }

    for (const k of ['ai_prob', 'ai_rank', 'anomaly', 'ad_delta20', 'rsi14', 'volatility20', 'high63_gap', 'low63_gap', 'turnover', 'bidoffer', 'konsensus']) {
      D.coverage[k] = D.stocks.filter((r) => r[k] != null).length;
    }
  }

  const MEDIAN = (a) => {
    const v = a.filter((x) => x != null && Number.isFinite(x)).sort((x, y) => x - y);
    if (!v.length) return null;
    const m = v.length >> 1;
    return v.length % 2 ? v[m] : (v[m - 1] + v[m]) / 2;
  };
  const RANK = {};
  function pctRank(key, val) {
    if (val == null) return null;
    if (!RANK[key]) RANK[key] = D.stocks.map((r) => r[key]).filter((x) => x != null && Number.isFinite(x)).sort((a, b) => a - b);
    const a = RANK[key];
    if (!a.length) return null;
    let lo = 0;
    let hi = a.length;
    while (lo < hi) {
      const m = (lo + hi) >> 1;
      if (a[m] < val) lo = m + 1;
      else hi = m;
    }
    return Math.round((100 * lo) / a.length);
  }
  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const num = (n, d = 1) => (n == null || !Number.isFinite(+n) ? '—' : Number(n).toLocaleString('id-ID', { maximumFractionDigits: d, minimumFractionDigits: d }));
  const pct = (n, d = 1) => (n == null ? '—' : (n > 0 ? '+' : '') + num(n, d) + '%');
  const money = (n) => (n == null ? '—' : Math.abs(n) >= 1e12 ? `Rp${num(n / 1e12, 2)} T` : Math.abs(n) >= 1e9 ? `Rp${num(n / 1e9, 2)} B` : Math.abs(n) >= 1e6 ? `Rp${num(n / 1e6, 1)} M` : `Rp${num(n, 0)}`);
  const short = (n) => (n == null ? '—' : Math.abs(n) >= 1e9 ? `${num(n / 1e9, 2)} B` : Math.abs(n) >= 1e6 ? `${num(n / 1e6, 2)} M` : Math.abs(n) >= 1e3 ? `${num(n / 1e3, 1)} K` : num(n, 0));
  const date = (s) => (s ? new Date(`${s}T12:00:00`).toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' }) : '—');
  const SECTORS = {
    Energy: 'Energi', 'Basic Materials': 'Bahan baku', Industrials: 'Industri',
    'Consumer Cyclicals': 'Konsumer siklikal', 'Consumer Non-Cyclicals': 'Konsumer primer',
    Healthcare: 'Kesehatan', Financials: 'Keuangan', 'Properties & Real Estate': 'Properti',
    Technology: 'Teknologi', Infrastructures: 'Infrastruktur', 'Transportation & Logistic': 'Transportasi & logistik',
  };
  const fnum = (label, unit = 'number', note = '') => ({ label, unit, note });
  const F = {
    ai_prob: fnum('Skor AI', 'number', 'Peluang (0–100) bahwa return 5 sesi ke depan mengungguli median pasar, dari model yang dilatih di browser pada riwayat harian.'),
    anomaly: fnum('Skor anomali transaksi', 'number', 'Seberapa tidak biasa volume, frekuensi, ukuran lot, antrean, arus asing, gap, dan rentang hari ini dibanding seluruh saham likuid. ≥1,5 = tidak biasa.'),
    similar: { label: 'Mirip dengan', unit: 'text' },
    pe: fnum('P/E', 'multiple', 'Harga terbaru ÷ EPS TTM master Avenir; hanya EPS positif.'),
    pbv: fnum('PBV', 'multiple', 'Harga terbaru ÷ nilai buku per saham master Avenir; hanya nilai buku positif.'),
    roe: fnum('ROE', 'pct', 'Rasio ROE tersimpan pada master Avenir.'),
    npm_ttm: fnum('NPM TTM', 'pct', 'Laba pemilik induk TTM ÷ pendapatan TTM; tidak digunakan untuk sektor keuangan.'),
    profit_growth: fnum('Pertumbuhan laba YoY', 'pct', 'Laba pemilik induk kumulatif periode terakhir vs periode sama setahun lalu.'),
    profit_growth_ttm: fnum('Pertumbuhan laba TTM', 'pct', 'TTM terakhir dibanding TTM setahun sebelumnya.'),
    revenue_growth: fnum('Pertumbuhan pendapatan YoY', 'pct', 'Pendapatan kumulatif vs periode yang sama setahun lalu.'),
    der: fnum('Utang berbunga / ekuitas', 'multiple', 'Hanya utang berbunga yang tersedia. Sektor keuangan dikecualikan.'),
    price: fnum('Harga', 'money', 'Harga penutupan snapshot Avenir.'),
    market_cap: fnum('Kapitalisasi pasar', 'money', 'Harga penutupan × jumlah saham tercatat.'),
    traded_value: fnum('Nilai transaksi', 'money', 'Nilai transaksi saham pada sesi snapshot, dalam rupiah.'),
    volume: fnum('Volume', 'shares', 'Jumlah lembar diperdagangkan pada sesi snapshot.'),
    volume_ratio: fnum('Volume / rata-rata 20 sesi', 'multiple', 'Volume hari ini ÷ rata-rata 20 sesi sebelumnya.'),
    frequency: fnum('Frekuensi', 'number', 'Jumlah transaksi sesi snapshot.'),
    frequency_ratio: fnum('Frekuensi / rata-rata 20 sesi', 'multiple', 'Frekuensi hari ini ÷ rata-rata 20 sesi sebelumnya.'),
    lots_per_trade: fnum('Lot per transaksi', 'lots', 'Volume lembar ÷ frekuensi ÷ 100.'),
    lot_ratio: fnum('Lot/transaksi vs 20 sesi', 'multiple', 'Lot per transaksi hari ini dibanding 20 sesi sebelumnya.'),
    ma20_gap: fnum('Harga vs MA20', 'pct', 'Selisih harga terhadap rata-rata penutupan 20 sesi.'),
    ma60_gap: fnum('Harga vs MA60', 'pct', 'Selisih harga terhadap rata-rata penutupan 60 sesi.'),
    ma_trend: fnum('MA20 vs MA60', 'pct', 'Selisih rata-rata 20 sesi terhadap rata-rata 60 sesi.'),
    return5: fnum('Return 5 sesi', 'pct'),
    return20: fnum('Return 20 sesi', 'pct'),
    return63: fnum('Return 63 sesi', 'pct'),
    range63: fnum('Rentang harga 63 sesi', 'pct', '(Penutupan tertinggi ÷ penutupan terendah − 1) × 100 pada 63 sesi.'),
    rsi14: fnum('RSI 14', 'number', 'Relative Strength Index 14 sesi (Wilder). <30 jenuh jual, >70 jenuh beli.'),
    volatility20: fnum('Volatilitas 20 sesi', 'pct', 'Simpangan baku return harian 20 sesi terakhir.'),
    high63_gap: fnum('Jarak dari tertinggi 63 sesi', 'pct', 'Harga ÷ penutupan tertinggi 63 sesi − 1.'),
    low63_gap: fnum('Jarak dari terendah 63 sesi', 'pct', 'Harga ÷ penutupan terendah 63 sesi − 1.'),
    turnover: fnum('Turnover harian', 'pct', 'Volume hari ini ÷ saham beredar.'),
    bidoffer: fnum('Antrean bid vs offer', 'pct', '(Bid vol − offer vol) ÷ (bid vol + offer vol) × 100 pada penutupan.'),
    konsensus: fnum('Skor konsensus Watchlist', 'number', 'Jumlah screener Trading positif dikurangi screener peringatan.'),
    obv_delta20: fnum('Perubahan OBV 20 sesi', 'shares', 'Jumlah signed volume 20 sesi.'),
    ad_delta20: fnum('Perubahan A/D 20 sesi', 'shares', 'Jumlah ((2C−H−L)/(H−L)) × volume selama 20 sesi.'),
    foreign_net5_shares: fnum('Neto asing 5 sesi', 'shares', 'Foreign buy − sell 5 sesi, dalam lembar.'),
    foreign_net20_shares: fnum('Neto asing 20 sesi', 'shares', 'Foreign buy − sell 20 sesi, dalam lembar.'),
    foreign_pct5: fnum('Neto asing / volume 5 sesi', 'pct', 'Jumlah neto asing 5 sesi ÷ volume total 5 sesi.'),
    sector: { label: 'Sektor', unit: 'sector' },
    sub_industry: { label: 'Subindustri', unit: 'text' },
    is_sharia: { label: 'Syariah', unit: 'bool' },
    symbol: { label: 'Kode saham', unit: 'text' },
  };

  const PRESETS = [
    { name: 'Pilihan model AI', query: 'Pilihan AI, nilai transaksi minimal 1 miliar' },
    { name: 'AI + asing masuk', query: 'Pilihan AI, asing net buy 5 hari, nilai transaksi minimal 1 miliar' },
    { name: 'Transaksi tidak biasa', query: 'Anomali, nilai transaksi minimal 1 miliar' },
    { name: 'Mirip BBCA', query: 'Mirip BBCA' },
    { name: 'Valuasi & kualitas', query: 'PE < 15, ROE > 15%, nilai transaksi minimal 100 juta' },
    { name: 'Volume mulai masuk', query: 'Harga di atas MA20, volume minimal 1,5x, nilai transaksi minimal 100 juta' },
    { name: 'Sideways + OBV', query: 'Sideways 3 bulan, OBV naik, frekuensi mengecil, nilai transaksi minimal 100 juta' },
    { name: 'Laba TTM tumbuh', query: 'Laba TTM tumbuh di atas 20%, PE < 20' },
    { name: 'Bank ber-PBV rendah', query: 'Bank dengan PBV < 2 dan ROE > 15%' },
    { name: 'Asing + tren harga', query: 'Asing net buy 5 hari, harga di atas MA20, nilai transaksi minimal 1 miliar' },
    { name: 'Breakout 3 bulan', query: 'Dekat tertinggi 63 sesi, volume minimal 1,5x, nilai transaksi minimal 1 miliar' },
    { name: 'Oversold + akumulasi', query: 'RSI < 35, A/D naik, nilai transaksi minimal 500 juta' },
    { name: 'Konsensus Watchlist', query: 'Masuk konsensus, nilai transaksi minimal 1 miliar' },
    { name: 'Tenang & murah', query: 'Volatilitas < 2%, PE < 12, ROE > 10%' },
  ];

  const state = { rules: [], rows: [], page: 0, size: 20, search: '', sort: 'ai_prob', sortDir: -1, query: '', dirty: false, errors: [], notes: [] };
  let saved = [];
  let toastTimer = null;
  const STORAGE = 'avenir.ai-screener.saved.v1';
  const SYMBOLS = new Set(D.stocks.map((r) => r.symbol));
  const ops = { '<': '<', '>': '>', '<=': '≤', '>=': '≥', '=': '=', '!=': '≠' };
  const format = (key, v) => {
    if (v == null || (typeof v === 'number' && !Number.isFinite(v))) return '—';
    const unit = F[key]?.unit;
    if (unit === 'money') return money(v);
    if (unit === 'pct') return `${num(v, 2)}%`;
    if (unit === 'multiple') return `${num(v, 2)}×`;
    if (unit === 'shares') return `${short(v)} lbr`;
    if (unit === 'lots') return `${num(v, 1)} lot`;
    if (unit === 'bool') return v ? 'Ya' : 'Tidak';
    if (unit === 'sector') return SECTORS[v] || v;
    return typeof v === 'string' ? v : num(v, 0);
  };
  const ruleLabel = (r) => {
    const f = F[r.key];
    return `${f.label} ${ops[r.op]} ${f.unit === 'sector' ? (SECTORS[r.value] || r.value) : f.unit === 'bool' ? (r.value ? 'Ya' : 'Tidak') : f.unit === 'text' ? r.value : format(r.key, r.value)}`;
  };
  const validRule = (r) => r && F[r.key] && Object.hasOwn(ops, r.op) && (['text', 'sector'].includes(F[r.key].unit) ? typeof r.value === 'string' && r.value.length > 0 && r.value.length < 100 : typeof r.value === 'number' && Number.isFinite(r.value));
  const SIMC = {};
  const simSet = (sym) => {
    if (!SIMC[sym]) SIMC[sym] = new Set(ML ? ML.similar(sym, 20).map((x) => x.symbol) : []);
    return SIMC[sym];
  };
  const matches = (row, r) => {
    if (r.key === 'similar') return simSet(r.value).has(row.symbol) === (r.op !== '!=');
    const v = row[r.key];
    if (v == null || (typeof v === 'number' && !Number.isFinite(v))) return false;
    switch (r.op) {
      case '>': return v > r.value;
      case '>=': return v >= r.value;
      case '<': return v < r.value;
      case '<=': return v <= r.value;
      case '!=': return v !== r.value;
      default: return v === r.value;
    }
  };
  const uniqueRules = (rr) => rr.filter((r, i, a) => validRule(r) && a.findIndex((x) => x.key === r.key && x.op === r.op && x.value === r.value) === i);

  const NUM = '(-?\\d+(?:[.,]\\d+)?)';
  const OP = '(>=|<=|>|<|=|minimal|minimum|min\\b|maksimal|maksimum|maks\\b|max\\b|setidaknya|paling sedikit|lebih dari|di\\s*atas|di\\s*bawah|kurang dari|under|over|above|below|paling banyak)';
  const UNIT = '(?:\\s*(triliun|trilyun|miliar|milyar|juta|ribu|billion|million|jt|rb|tn|tr|bn|t|b|m|k|x|×|kali|lot|lembar|%))?';
  const number = (s) => Number(String(s).replace(',', '.'));
  const unitScale = (u) => (/^(t|tn|tr|triliun|trilyun)$/.test(u || '') ? 1e12 : /^(b|bn|miliar|milyar|billion)$/.test(u || '') ? 1e9 : /^(m|jt|juta|million)$/.test(u || '') ? 1e6 : /^(rb|ribu|k)$/.test(u || '') ? 1e3 : 1);
  const operator = (s) => {
    if (['>', '<', '>=', '<=', '='].includes(s)) return s;
    if (/minimal|minimum|^min$|setidaknya|paling sedikit/.test(s)) return '>=';
    if (/maksimal|maksimum|^maks$|^max$|paling banyak/.test(s)) return '<=';
    return /kurang|bawah|under|below/.test(s) ? '<' : '>';
  };

  function parse(query) {
    const rules = [];
    const notes = [];
    const errors = [];
    let s = query.toLowerCase().normalize('NFKC').replace(/[–—]/g, '-').replace(/≥/g, '>=').replace(/≤/g, '<=').replace(/\bdiatas\b/g, 'di atas').replace(/\bdibawah\b/g, 'di bawah');
    if (s.length > 700) return { rules, notes, errors: ['Batasi pencarian sampai 700 karakter.'] };
    if (/\b(atau|or)\b/.test(s)) errors.push('Gabungan ATAU belum didukung di versi uji. Pisahkan pencarian atau gunakan filter sektor. Semua filter saat ini memakai DAN.');
    const add = (key, op, value, source = 'query') => rules.push({ key, op, value, source });
    const take = (re, fn) => { s = s.replace(re, (...args) => { fn(...args); return ' '; }); };

    take(/\b(sektor|subindustri|kode)\s*(!=|=)\s*"([^"]+)"/g, (all, k, op, v) => {
      const canonical = k === 'kode' ? (SYMBOLS.has(v.toUpperCase()) ? v.toUpperCase() : null) : k === 'sektor' ? Object.keys(SECTORS).find((z) => z.toLowerCase() === v.toLowerCase()) : D.stocks.map((z) => z.sub_industry).find((z) => z && z.toLowerCase() === v.toLowerCase());
      if (canonical) add(k === 'sektor' ? 'sector' : k === 'kode' ? 'symbol' : 'sub_industry', op, canonical);
      else errors.push(`Sektor/subindustri tidak tersedia: ${v}`);
    });

    const specs = [
      ['profit_growth_ttm', '(?:pertumbuhan\\s+laba(?:\\s+bersih)?\\s+ttm|(?:laba(?:\\s+bersih)?\\s+ttm)(?:\\s*(?:tumbuh|growth|naik))?)'],
      ['profit_growth', '(?:pertumbuhan\\s+laba(?:\\s+bersih)?|laba(?:\\s+bersih)?\\s*(?:tumbuh|growth|naik))'],
      ['revenue_growth', '(?:pertumbuhan\\s+(?:revenue|pendapatan)|(?:revenue|pendapatan)\\s*(?:tumbuh|growth|naik))'],
      ['foreign_pct5', '(?:neto\\s+asing\\s*[/]\\s*volume\\s*5\\s*(?:sesi|hari))'],
      ['npm_ttm', '(?:npm(?:\\s+ttm)?|net\\s+profit\\s+margin|mar(?:gin|jin)(?:\\s+laba(?:\\s+bersih)?)?)'],
      ['pe', '(?:p\\s*[/]\\s*e|p\\s*e|per)\\b'], ['pbv', 'pbv\\b'], ['roe', 'roe\\b'], ['der', '(?:der|utang\\s+berbunga\\s*[/]\\s*ekuitas)\\b'],
      ['ma20_gap', 'harga\\s+vs\\s+ma20'], ['ma60_gap', 'harga\\s+vs\\s+ma60'], ['ma_trend', 'ma20\\s+vs\\s+ma60'],
      ['obv_delta20', 'obv'], ['ad_delta20', 'a\\s*[/]\\s*d'], ['foreign_net5_shares', 'neto\\s+asing\\s+5\\s+(?:sesi|hari)'], ['foreign_net20_shares', 'neto\\s+asing\\s+20\\s+(?:sesi|hari)'], ['lot_ratio', 'rasio\\s+lot'],
      ['market_cap', '(?:kapitalisasi(?:\\s+pasar)?|market\\s*cap|mcap)'], ['traded_value', '(?:nilai\\s+transaksi(?:\\s+harian)?|nilai\\s+harian|transaksi\\s+harian|value)'],
      ['ai_prob', '(?:skor|peluang|probabilitas)\\s+ai'], ['anomaly', '(?:skor\\s+)?anomali'], ['rsi14', 'rsi(?:\\s*14)?'], ['volatility20', '(?:volatilitas|volatility)(?:\\s+(?:20\\s*(?:sesi|hari)|harian))?'],
      ['high63_gap', 'jarak\\s+(?:dari\\s+)?(?:high|tertinggi)(?:\\s+63\\s*sesi)?'], ['low63_gap', 'jarak\\s+(?:dari\\s+)?(?:low|terendah)(?:\\s+63\\s*sesi)?'], ['turnover', '(?:turnover|perputaran)'],
      ['bidoffer', '(?:antrean|bid\\s*(?:vs|/)\\s*offer|bid-offer)'], ['konsensus', '(?:skor\\s+)?konsensus'],
      ['price', 'harga(?:\\s+saham)?'], ['frequency_ratio', '(?:rasio\\s+frekuensi|frekuensi\\s*[/]\\s*(?:20\\s*(?:sesi|hari)|rata-rata))'],
      ['frequency', '(?:frekuensi|frequensi|frequency|freq)'], ['lots_per_trade', '(?:lot\\s+per\\s+transaksi|lot\\s*[/]\\s*transaksi|rata-rata\\s+lot)'],
      ['volume_ratio', 'volume(?:\\s+harian)?'], ['return5', 'return\\s+5\\s*(?:sesi|hari)'], ['return20', 'return\\s+20\\s*(?:sesi|hari)'], ['return63', 'return\\s+63\\s*(?:sesi|hari)'],
      ['range63', '(?:rentang(?:\\s+high-low)?(?:\\s+(?:3\\s+bulan|63\\s+sesi))?)'],
    ];

    for (const [key, alias] of specs) {
      const re = new RegExp(`\\b${alias}\\s*(?:nya\\s*)?${OP}\\s*(?:rp\\.?\\s*)?${NUM}${UNIT}(?![a-z0-9])`, 'g');
      take(re, (all, op, raw, u) => {
        let value = number(raw);
        let k = key;
        u = (u || '').toLowerCase();
        if (['traded_value', 'market_cap', 'price'].includes(key)) {
          if (u && unitScale(u) === 1 && u !== '') errors.push(`Gunakan juta, miliar, atau triliun untuk ${F[key].label.toLowerCase()}.`);
          value *= unitScale(u);
        }
        if (key === 'volume_ratio') {
          if (u === 'lot' || u === 'lembar' || unitScale(u) > 1) { k = 'volume'; value *= u === 'lot' ? 100 : unitScale(u); }
          else if (value > 100 && u !== 'x' && u !== '×' && u !== 'kali') errors.push('Untuk volume absolut, tulis satuan lembar atau lot; untuk rasio tulis misalnya volume > 1,5x.');
        }
        if (key === 'frequency' && ['x', '×', 'kali'].includes(u)) k = 'frequency_ratio';
        if (key === 'lots_per_trade' && u === 'lembar') value /= 100;
        if (['foreign_net5_shares', 'foreign_net20_shares', 'obv_delta20', 'ad_delta20'].includes(k)) {
          if (!['', 'lembar', 'lot', 'ribu', 'rb', 'k', 'juta', 'jt', 'm', 'miliar', 'b'].includes(u)) errors.push('Neto asing dan aliran volume memakai lembar, bukan nilai rupiah.');
          value *= u === 'lot' ? 100 : unitScale(u);
        }
        add(k, operator(op), value);
      });
    }

    take(/(?:harga\s+)?(?:di\s+)?(atas|bawah)\s+(?:sma|ma)\s*(20|60)\b/g, (all, dir, n) => add(`ma${n}_gap`, dir === 'atas' ? '>' : '<', 0));
    take(/(?:sma|ma)\s*20\s*(>|<|di\s+atas|di\s+bawah)\s*(?:sma|ma)\s*60/g, (all, dir) => add('ma_trend', dir === '>' || dir.includes('atas') ? '>' : '<', 0));
    take(/\b(?:obv)\s*(naik|turun|positif|negatif)\b(?:\s*(?:selama|dalam)?\s*20\s*(?:sesi|hari))?/g, (all, dir) => add('obv_delta20', /naik|positif/.test(dir) ? '>' : '<', 0));
    take(/\b(?:a\s*\/\s*d(?:\s+line)?|ad\s*line|accumulation\s*distribution)\s*(naik|turun|positif|negatif)\b(?:\s*20\s*(?:sesi|hari))?/g, (all, dir) => add('ad_delta20', /naik|positif/.test(dir) ? '>' : '<', 0));
    take(/\b(?:asing\s+(?:net\s+buy|beli\s+bersih)|net\s+buy\s+asing)(?:\s+(5|20)\s*(?:hari|sesi))?\b/g, (all, n) => add(`foreign_net${n || 5}_shares`, '>', 0));
    take(/\b(?:asing\s+(?:net\s+sell|jual\s+bersih)|net\s+sell\s+asing)(?:\s+(5|20)\s*(?:hari|sesi))?\b/g, (all, n) => add(`foreign_net${n || 5}_shares`, '<', 0));
    take(/\bfre(?:k|q)u?ensi\s+(?:kecil|mengecil|turun|mengering)\b/g, () => { add('frequency_ratio', '<', 0.8); notes.push('Frekuensi mengecil diartikan <0,80× rata-rata 20 sesi.'); });
    take(/\bvolume\s+(?:besar|melonjak|naik\s+tajam)\b/g, () => { add('volume_ratio', '>=', 1.5); notes.push('Volume besar diartikan ≥1,50× rata-rata 20 sesi sebelumnya.'); });
    take(/\blot\s+besar\b/g, () => { add('lots_per_trade', '>=', 25); notes.push('Lot besar diartikan rata-rata ≥25 lot per transaksi.'); });
    take(/\bsideways(?:\s*(?:selama|dalam|sekitar))?(?:\s*(?:3\s*bulan|63\s*sesi))?\b/g, () => { if (!rules.some((x) => x.key === 'range63')) add('range63', '<=', 20); notes.push('Sideways memakai rentang harga penutupan 63 sesi ≤20%.'); });
    take(/\b(?:mirip|seperti|serupa|sejenis)\s+(?:dengan\s+)?(?:saham\s+)?([a-z]{4})\b/g, (all, t) => {
      const T = t.toUpperCase();
      if (SYMBOLS.has(T)) { add('similar', '=', T); notes.push(`Mirip ${T} = 20 saham dengan pola teknikal dan aliran transaksi terdekat menurut model.`); }
      else errors.push(`Kode ${T} tidak ada di snapshot.`);
    });
    take(/\b(?:pilihan|rekomendasi|favorit|top|unggulan)\s+(?:model\s+)?ai\b|\bskor\s+ai\s+tinggi\b/g, () => { add('ai_prob', '>=', 55); notes.push('Pilihan AI diartikan skor AI ≥ 55.'); });
    take(/\b(?:anomali|tidak\s+biasa|janggal|aneh)\b/g, () => { add('anomaly', '>=', 1.5); notes.push('Anomali diartikan skor anomali transaksi ≥ 1,5.'); });
    take(/\brsi\s*(?:14\s*)?(?:oversold|jenuh\s+jual)\b|\b(?:oversold|jenuh\s+jual)\b/g, () => { add('rsi14', '<', 30); notes.push('Oversold diartikan RSI 14 < 30.'); });
    take(/\brsi\s*(?:14\s*)?(?:overbought|jenuh\s+beli)\b|\b(?:overbought|jenuh\s+beli)\b/g, () => { add('rsi14', '>', 70); notes.push('Overbought diartikan RSI 14 > 70.'); });
    take(/\b(?:dekat|mendekati|di\s+dekat)\s+(?:high|tertinggi|puncak)(?:\s+(?:63\s*sesi|3\s*bulan))?\b/g, () => { add('high63_gap', '>=', -5); notes.push('Dekat tertinggi diartikan harga maksimal 5% di bawah penutupan tertinggi 63 sesi.'); });
    take(/\b(?:breakout|tembus\s+(?:high|tertinggi))(?:\s+(?:63\s*sesi|3\s*bulan))?\b/g, () => { add('high63_gap', '>=', 0); notes.push('Breakout diartikan penutupan hari ini menjadi penutupan tertinggi 63 sesi.'); });
    take(/\b(?:masuk|lolos)\s+konsensus\b/g, () => { add('konsensus', '>=', 3); notes.push('Masuk konsensus diartikan skor konsensus Watchlist ≥ +3.'); });
    take(/\b(?:bid\s+(?:tebal|kuat)|antrean\s+beli(?:\s+(?:tebal|kuat))?)\b/g, () => { add('bidoffer', '>=', 30); notes.push('Antrean beli tebal diartikan bid vs offer ≥ +30.'); });
    take(/\b(?:volatilitas\s+rendah|tidak\s+liar|tenang)\b/g, () => { add('volatility20', '<=', 2); notes.push('Volatilitas rendah diartikan simpangan baku return harian 20 sesi ≤ 2%.'); });
    take(/\b(?:non[-\s]?syariah|bukan\s+syariah)\b/g, () => add('is_sharia', '=', 0));
    take(/\bsyariah\b/g, () => add('is_sharia', '=', 1));
    take(/\b(?:tanpa|kecuali|hindari|bukan)\s+(?:saham\s+)?(?:bank|perbankan)\b/g, () => add('sub_industry', '!=', 'Banks'));
    take(/\b(?:bank|perbankan|banks)\b/g, () => add('sub_industry', '=', 'Banks'));

    const sectorAliases = [
      ['Consumer Non-Cyclicals', 'konsumer\\s+(?:primer|non[- ]?siklikal)|consumer\\s+non[- ]?cyclicals'],
      ['Consumer Cyclicals', 'konsumer\\s+siklikal|consumer\\s+cyclicals'],
      ['Basic Materials', 'bahan\\s+baku|barang\\s+baku|basic\\s+materials'],
      ['Energy', 'energi|energy'],
      ['Industrials', 'perindustrian|industrials|industri'],
      ['Healthcare', 'kesehatan|healthcare'],
      ['Financials', 'keuangan|financials'],
      ['Properties & Real Estate', 'properti|real\\s+estate'],
      ['Technology', 'teknologi|technology'],
      ['Infrastructures', 'infrastruktur|infrastructures'],
      ['Transportation & Logistic', 'transportasi(?:\\s*(?:dan|&)\\s*logistik)?|logistik'],
    ];
    for (const [val, alias] of sectorAliases) take(new RegExp(`\\b(?:sektor\\s+)?(?:${alias})\\b`, 'g'), () => add('sector', '=', val));
    for (const tk of SYMBOLS) {
      const re = new RegExp(`\\b${tk.toLowerCase()}\\b`, 'g');
      if (re.test(s)) { s = s.replace(re, ' '); add('symbol', '=', tk); }
    }
    s = s.replace(/rata[-\s]rata\s*(?:20\s*(?:hari|sesi))?(?:\s*sebelumnya)?/g, ' ').replace(/\b(?:cari|carikan|tolong|bantu|pilih|saring|screening|screen|screener|tampilkan|saham|emiten|yang|dan|dengan|serta|punya|memiliki|rasio|untuk|sektor|juga|saja|aja|dong|yaa|ya|nya|harian|yoy)\b/g, ' ').replace(/[,;:.%&()\n]/g, ' ').replace(/\s+/g, ' ').trim();
    if (s) errors.push(`Bagian ini belum terbaca: “${s}”. Hapus atau ubah menjadi filter yang tersedia.`);
    if (!rules.length && !errors.length) errors.push('Tulis minimal satu kriteria, misalnya PE < 15 atau harga di atas MA20.');
    for (const r of rules) if (F[r.key] && D.coverage[r.key] === 0) errors.push(`Data ${F[r.key].label} belum tersedia pada snapshot ini.`);
    if (!rules.some((r) => r.key === 'traded_value')) {
      add('traded_value', '>=', 1e8, 'default');
      notes.push('Nilai transaksi minimal Rp100 juta ditambahkan sebagai batas awal; bisa dihapus.');
    }
    return { rules: uniqueRules(rules), notes: [...new Set(notes)], errors: [...new Set(errors)] };
  }

  function persist() { try { localStorage.setItem(STORAGE, JSON.stringify(saved)); return true; } catch { return false; } }
  function readSaved() {
    try {
      const v = JSON.parse(localStorage.getItem(STORAGE) || '[]');
      saved = Array.isArray(v) ? v.filter((x) => typeof x?.name === 'string' && x.name.length <= 60 && typeof x.query === 'string' && x.query.length <= 700 && Array.isArray(x.rules) && x.rules.length <= 25 && x.rules.every(validRule)).slice(0, 10) : [];
    } catch { saved = []; }
  }
  function toast(text) {
    const el = $('aiToast');
    if (!el) return;
    el.textContent = text;
    el.hidden = false;
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => { el.hidden = true; }, 3500);
  }
  function spark(row, large = false) {
    const values = row.chart || [];
    const v = values.map(Number).filter(Number.isFinite);
    if (v.length < 2) return '<span>—</span>';
    const w = large ? 620 : 86;
    const h = large ? 150 : 28;
    const pad = large ? 12 : 2;
    const lo = Math.min(...v);
    const hi = Math.max(...v);
    const den = hi - lo || Math.max(Math.abs(lo) * 0.01, 1);
    const xx = (i) => pad + (i * (w - 2 * pad)) / (v.length - 1);
    const yy = (n) => h - pad - ((n - lo) / den) * (h - 2 * pad);
    const path = v.map((n, i) => `${i ? 'L' : 'M'}${xx(i).toFixed(2)},${yy(n).toFixed(2)}`).join(' ');
    const col = v.at(-1) >= v[0] ? '#46c46e' : '#e2705c';
    return `<svg ${!large ? 'class="ai-spark" ' : ''}viewBox="0 0 ${w} ${h}" role="img" aria-label="Harga ${esc(row.symbol)}"><path d="${path}" stroke="${col}" stroke-width="${large ? '1.8' : '1.4'}" fill="none" stroke-linejoin="round"/><circle cx="${xx(v.length - 1)}" cy="${yy(v.at(-1))}" r="${large ? '3' : '1.8'}" fill="${col}"/></svg>`;
  }

  function renderModel() {
    const mHost = $('aiModel');
    const M = ML && ML.run();
    if (!mHost) return;
    if (!M) { mHost.hidden = true; return; }
    const t = M.test;
    const top = D.stocks.filter((r) => r.ai_prob != null).sort((a, b) => b.ai_prob - a.ai_prob).slice(0, 10);
    const mx = Math.max(0.0001, ...M.importance.map((x) => Math.abs(x.w)));
    const q = t.quint.map((x, i) => `<div class="aim-q"><i style="height:${Math.round(x.hit * 100 * 1.4)}px" class="${x.hit >= t.base ? 'up' : 'dn'}"></i><b>${num(x.hit * 100, 0)}%</b><span>K${i + 1}</span></div>`).join('');
    mHost.innerHTML =
      `<div class="aim-head"><div><div class="aia-title"><span class="aia-spark">◈</span> Mesin AI <span class="aia-badge on">model lokal · ${num(M.trainN, 0)} sampel</span></div><p>Regresi logistik ${M.feats.length} fitur dilatih ulang di browser setiap halaman dibuka, dari riwayat harian ${date(M.trainFrom)} – ${date(M.trainTo)}. Target: return 5 sesi mengungguli median saham likuid.</p></div><button type="button" class="ai-tool" data-aim-toggle>Detail model</button></div>` +
      `<div class="aim-grid"><div class="aim-stat"><span>Akurasi uji · AUC</span><b>${num(t.auc, 3)}</b><small>0,5 = acak · ${t.days} sesi uji di luar data latih</small></div><div class="aim-stat"><span>20 skor teratas / hari</span><b class="up">${num(t.top20 * 100, 1)}%</b><small>mengungguli pasar · acak ${num(t.base * 100, 1)}%</small></div><div class="aim-stat"><span>Median return 5 sesi</span><b>${pct(t.topMedRet * 100, 2)}</b><small>20 teratas · semua saham ${pct(t.allMedRet * 100, 2)}</small></div><div class="aim-top"><span>Skor AI tertinggi · ${date(D.as_of)}</span><div>${top.map((r) => `<button type="button" class="aim-chip" data-detail="${r.symbol}"><b>${r.symbol}</b>${num(r.ai_prob, 0)}</button>`).join('')}</div></div></div>` +
      `<div class="aim-more" hidden><div><div class="aim-lab">Tingkat keberhasilan per kelompok skor (uji, K1 terendah → K5 tertinggi)</div><div class="aim-qs">${q}</div></div><div><div class="aim-lab">Bobot fitur model (hijau menaikkan skor, merah menurunkan)</div>${M.importance.slice(0, 10).map((x) => `<div class="aim-w"><span>${esc(x.label)}</span><i><b class="${x.w >= 0 ? 'up' : 'dn'}" style="width:${(100 * Math.abs(x.w)) / mx}%"></b></i></div>`).join('')}</div><p class="aim-note">Skor adalah probabilitas historis, bukan kepastian atau rekomendasi. Pada sesi uji, ${t.days} hari terakhir tidak dipakai melatih model.</p></div>`;
    mHost.querySelector('[data-aim-toggle]').onclick = (e) => {
      const m = mHost.querySelector('.aim-more');
      m.hidden = !m.hidden;
      e.target.textContent = m.hidden ? 'Detail model' : 'Tutup detail';
    };
  }

  function aiBlock(r) {
    if (r.ai_prob == null || !ML) return '';
    const ex = ML.explain(r.symbol, 4) || { up: [], down: [] };
    const sim = ML.similar(r.symbol, 6);
    return `<h3>Analisis model AI</h3><div class="aid"><div class="aid-score" style="--p:${r.ai_prob}"><b>${num(r.ai_prob, 0)}</b><span>skor AI · persentil ${r.ai_rank}</span></div><div class="aid-f"><div><div class="aim-lab">Mendorong skor</div>${ex.up.map((x) => `<span class="aid-tag up">▲ ${esc(x.label)}</span>`).join('') || '<span class="ai-muted">—</span>'}</div><div><div class="aim-lab">Menahan skor</div>${ex.down.map((x) => `<span class="aid-tag dn">▼ ${esc(x.label)}</span>`).join('') || '<span class="ai-muted">—</span>'}</div><div class="aim-lab">Skor anomali transaksi: <b style="color:var(--ink)">${num(r.anomaly, 2)}</b>${r.anomaly >= 1.5 ? ' · tidak biasa' : ''}</div></div></div><div class="aim-lab" style="margin-top:12px">Pola paling mirip</div><div class="aid-sim">${sim.map((x) => `<button type="button" class="aim-chip" data-sim-open="${x.symbol}"><b>${x.symbol}</b>${x.sim}%</button>`).join('')}</div>`;
  }

  const metricCard = (k, v, s, color = '') => `<div class="ai-metric"><div class="k">${esc(k)}</div><div class="v"${color ? ` style="color:${color}"` : ''}>${esc(v)}</div><div class="s">${esc(s)}</div></div>`;
  const logoHTML = (symbol) => {
    const cleanSym = esc(symbol).toUpperCase();
    const fallback = cleanSym.slice(0, 2);
    return `<span class="ai-logo-wrap"><img src="https://assets.stockbit.com/logos/companies/${cleanSym}.png" class="ai-logo-img" alt="${cleanSym}" onerror="this.style.display='none';this.nextElementSibling.style.display='inline-flex'" /><span class="ai-logo-fallback" style="display:none">${fallback}</span></span>`;
  };
  const coverage = (rr) => D.stocks.filter((row) => rr.every((r) => r.key === 'similar' || (row[r.key] != null && !(typeof row[r.key] === 'number' && !Number.isFinite(row[r.key]))))).length;
  const viewRows = () => {
    const term = state.search.trim().toLowerCase();
    const a = state.rows.filter((r) => !term || `${r.symbol} ${r.name}`.toLowerCase().includes(term));
    const key = state.sort;
    const dir = state.sortDir || (key === 'pe' || key === 'symbol' ? 1 : -1);
    return a.sort((a2, b2) => {
      const av = a2[key];
      const bv = b2[key];
      if (av == null && bv == null) return a2.symbol.localeCompare(b2.symbol);
      if (av == null) return 1;
      if (bv == null) return -1;
      const diff = typeof av === 'string' ? av.localeCompare(bv) : av - bv;
      return dir * diff || a2.symbol.localeCompare(b2.symbol);
    });
  };
  const visibleColumns = () => {
    const skip = ['sector', 'sub_industry', 'symbol', 'is_sharia', 'price', 'traded_value', 'similar', 'ai_prob'];
    const active = [...new Set(state.rules.map((r) => r.key).filter((k) => !skip.includes(k)))];
    const base = ['price', 'change_pct', 'ai_prob', ...active];
    for (const k of ['pe', 'roe', 'volume_ratio', 'rsi14', 'konsensus']) if (base.length < 9) base.push(k);
    base.push('traded_value');
    return [...new Set(base)].slice(0, 11);
  };

  function renderChips() {
    $('aiChips').innerHTML = `${state.rules.map((r, i) => `<span class="ai-chip"><button type="button" data-edit="${i}" title="Ubah filter">${esc(ruleLabel(r))}${r.source === 'default' ? '<span class="ai-rule-default">awal</span>' : ''}</button><button type="button" data-remove="${i}" aria-label="Hapus filter">×</button></span>`).join('')}<button type="button" class="ai-add" data-add>＋ Tambah filter</button>`;
  }

  function renderInsight() {
    const box = $('aiInsight');
    if (!box) return;
    const rows = state.rows;
    if (state.errors.length || !rows.length) { box.hidden = true; return; }
    box.hidden = false;
    const all = D.stocks.filter((r) => r.traded_value >= 1e8);
    const cmp = [['ai_prob', 'Skor AI', 'n'], ['return20', 'Return 20 sesi', 'pct'], ['change_pct', 'Perubahan hari ini', 'pct'], ['volume_ratio', 'Volume / 20D', 'x'], ['rsi14', 'RSI 14', 'n'], ['konsensus', 'Skor konsensus', 'n']];
    const f = (v, u) => (v == null ? '—' : u === 'pct' ? pct(v, 2) : u === 'x' ? `${num(v, 2)}×` : num(v, 1));
    const cards = cmp.filter(([k]) => D.coverage[k] !== 0).map(([k, l, u]) => {
      const m = MEDIAN(rows.map((r) => r[k]));
      const b = MEDIAN(all.map((r) => r[k]));
      const d = m != null && b != null ? m - b : null;
      return `<div class="ai-ins-card"><span>${esc(l)}</span><b>${f(m, u)}</b><small>pasar likuid ${f(b, u)}${d != null ? ` · <em class="${d >= 0 ? 'up' : 'dn'}">${d >= 0 ? '+' : ''}${num(d, u === 'pct' ? 2 : u === 'x' ? 2 : 1)}${u === 'pct' ? ' poin' : u === 'x' ? '×' : ''}</em>` : ''}</small></div>`;
    }).join('');
    const sec = {};
    for (const r of rows) { const k = SECTORS[r.sector] || r.sector || 'Lainnya'; sec[k] = (sec[k] || 0) + 1; }
    const top = Object.entries(sec).sort((a, b) => b[1] - a[1]).slice(0, 6);
    const mx = top[0]?.[1] || 1;
    const up = rows.filter((r) => r.change_pct > 0).length;
    const dn = rows.filter((r) => r.change_pct < 0).length;
    const fl = rows.length - up - dn;
    box.innerHTML = `<div class="ai-ins-head"><h2>Profil hasil</h2><span>median ${num(rows.length, 0)} saham lolos dibanding median seluruh saham likuid (≥Rp100 M)</span></div><div class="ai-ins-grid"><div class="ai-ins-cards">${cards}</div><div class="ai-ins-side"><div class="ai-ins-lab">Sebaran sektor</div>${top.map(([k, n]) => `<div class="ai-bar"><span>${esc(k)}</span><i><b style="width:${(100 * n) / mx}%"></b></i><em>${n}</em></div>`).join('')}<div class="ai-ins-lab" style="margin-top:12px">Arah hari ini</div><div class="ai-breadth"><b class="up" style="flex:${up}"></b><b class="fl" style="flex:${fl}"></b><b class="dn" style="flex:${dn}"></b></div><div class="ai-breadth-l"><span class="up">${up} naik</span><span>${fl} tetap</span><span class="dn">${dn} turun</span></div></div></div>`;
  }

  function renderResults() {
    const a = viewRows();
    const cols = visibleColumns();
    state.page = Math.min(state.page, Math.max(0, Math.ceil(a.length / state.size) - 1));
    $('aiCount').textContent = `${state.errors.length ? '—' : num(a.length, 0)} saham`;
    const qShort = state.query.length > 160 ? `${state.query.slice(0, 157)}…` : state.query;
    $('aiResultSub').textContent = state.errors.length ? 'Tidak ada screening yang dijalankan sebelum semua kriteria terbaca.' : `${state.search ? `Pencarian di dalam ${state.rows.length} hasil. ` : ''}Kriteria diterapkan: ${qShort}`;
    if (state.errors.length) {
      $('aiResults').innerHTML = '<div class="ai-empty"><b>Kriterianya belum lengkap.</b>Perjelas bagian yang ditandai di atas atau gunakan Tambah filter.</div>';
      $('aiPagination').innerHTML = '';
      return;
    }
    if (!a.length) {
      $('aiResults').innerHTML = `<div class="ai-empty"><b>${esc(state.search ? 'Tidak ada kode / nama yang cocok.' : 'Belum ada saham yang memenuhi semua syarat.')}</b>${esc(state.search ? 'Coba kata pencarian lain.' : 'Ubah satu batas filter untuk memperluas pencarian.')}${state.search ? '<br><button type="button" class="ai-tool" data-reset-search>Hapus pencarian kode</button>' : '<br><button type="button" class="ai-tool" data-preset="0">Coba pilihan model AI</button>'}</div>`;
      $('aiPagination').innerHTML = '';
      return;
    }
    const headings = {
      price: 'Harga', change_pct: '1D', pe: 'P/E', roe: 'ROE', volume_ratio: 'Vol / 20D', frequency_ratio: 'Frek / 20D',
      traded_value: 'Nilai transaksi', ai_prob: 'Skor AI', anomaly: 'Anomali', rsi14: 'RSI', konsensus: 'Konsensus',
      volatility20: 'Volat. 20D', high63_gap: 'Dari high 63', low63_gap: 'Dari low 63', bidoffer: 'Bid/offer', turnover: 'Turnover',
      ma20_gap: 'vs MA20', ma60_gap: 'vs MA60', ma_trend: 'MA20/60', return5: 'Ret 5D', return20: 'Ret 20D', return63: 'Ret 63D',
      obv_delta20: 'OBV 20D', ad_delta20: 'A/D 20D', foreign_net5_shares: 'Asing 5D', foreign_net20_shares: 'Asing 20D',
      foreign_pct5: 'Asing/vol 5D', profit_growth_ttm: 'Laba TTM', profit_growth: 'Laba YoY', revenue_growth: 'Pendapatan YoY',
      npm_ttm: 'NPM', range63: 'Rentang 63D', lots_per_trade: 'Lot/trx', lot_ratio: 'Lot vs 20D',
    };
    const start = state.page * state.size;
    const rows = a.slice(start, start + state.size);
    $('aiResults').innerHTML =
      `<div class="ai-table-wrap"><table class="ai-table"><thead><tr><th>Saham / sektor</th>${cols.map((k) => `<th title="${esc(F[k]?.note || '')}"><button type="button" class="ai-th${state.sort === k ? ' on' : ''}" data-sort="${k}">${esc(headings[k] || F[k].label)}${state.sort === k ? (state.sortDir === 1 ? ' ↑' : ' ↓') : ''}</button></th>`).join('')}<th>20 sesi</th><th><span class="sub">Rincian</span></th></tr></thead><tbody>${rows.map((row) => `<tr><td><div class="ai-stock-cell">${logoHTML(row.symbol)}<div><button type="button" class="ai-symbol" data-detail="${esc(row.symbol)}">${esc(row.symbol)}</button><span class="ai-name" title="${esc(row.name)}">${esc(row.name)}</span><span class="ai-sector">${esc(SECTORS[row.sector] || row.sector || 'Belum terpetakan')}</span></div></div></td>${cols.map((k) => `<td class="ai-num ${k === 'ai_prob' ? (row[k] >= 55 ? 'up' : row[k] < 45 ? 'dn' : '') : ['change_pct', 'return5', 'return20', 'return63', 'ma20_gap', 'ma60_gap', 'ma_trend', 'foreign_pct5', 'bidoffer'].includes(k) ? (row[k] > 0 ? 'up' : row[k] < 0 ? 'dn' : '') : k === 'konsensus' ? (row[k] >= 3 ? 'up' : row[k] < 0 ? 'dn' : '') : k === 'rsi14' ? (row[k] < 30 ? 'dn' : row[k] > 70 ? 'up' : '') : ''}">${k === 'change_pct' ? pct(row[k], 2) : k === 'ai_prob' && row[k] != null ? `<span class="ai-score" style="--p:${row[k]}"><i></i><b>${num(row[k], 0)}</b></span>` : esc(format(k, row[k]))}</td>`).join('')}<td>${spark(row)}</td><td><button type="button" class="ai-row-open" data-detail="${esc(row.symbol)}">↗</button></td></tr>`).join('')}</tbody></table></div>`;
    const pages = Math.ceil(a.length / state.size);
    $('aiPagination').innerHTML = `<span>${num(start + 1, 0)}–${num(Math.min(start + state.size, a.length), 0)} dari ${num(a.length, 0)} saham · klik kode untuk alasan lolos</span><div class="ai-page-controls"><button class="ai-tool" type="button" data-page="-1" ${!state.page ? 'disabled' : ''}>←</button><span>${state.page + 1} / ${pages}</span><button class="ai-tool" type="button" data-page="1" ${state.page >= pages - 1 ? 'disabled' : ''}>→</button></div>`;
  }

  function run(override) {
    const query = $('aiQuery').value.trim();
    const parsed = override ? { rules: uniqueRules(override), notes: [], errors: override.length ? [] : ['Tambahkan minimal satu filter.'] } : parse(query);
    for (const r of parsed.rules) if (D.coverage[r.key] === 0 && !parsed.errors.some((e) => e.includes(F[r.key].label))) parsed.errors.push(`Data ${F[r.key].label} belum tersedia pada snapshot ini.`);
    state.rules = parsed.rules;
    state.errors = parsed.errors;
    state.notes = parsed.notes;
    state.query = query;
    state.page = 0;
    state.dirty = false;
    $('aiParseTitle').textContent = parsed.errors.length ? 'Kriteria perlu diperjelas' : 'Filter yang digunakan · klik untuk mengubah';
    renderChips();
    $('aiFeedback').className = `ai-feedback${parsed.errors.length ? ' ai-error' : ''}`;
    $('aiFeedback').innerHTML = parsed.errors.length ? parsed.errors.map(esc).join('<br>') : parsed.notes.map(esc).join(' ');
    state.rows = parsed.errors.length ? [] : D.stocks.filter((row) => state.rules.every((r) => matches(row, r)));
    const covered = coverage(state.rules);
    const miss = D.stocks.length - covered;
    $('aiMetrics').innerHTML =
      metricCard('Cakupan', num(D.stocks.length, 0), 'saham di snapshot') +
      metricCard('Data kriteria lengkap', num(covered, 0), miss ? `${num(miss, 0)} saham kekurangan data` : 'semua data kriteria tersedia') +
      metricCard('Memenuhi semua filter', parsed.errors.length ? '—' : num(state.rows.length, 0), parsed.errors.length ? 'perbaiki kriteria dulu' : `${state.rules.length} syarat diterapkan`, 'var(--green)') +
      metricCard('Tanggal harga', date(D.as_of), 'periode rasio per emiten di rincian');
    $('aiSave').disabled = !!parsed.errors.length || !state.rules.length;
    $('aiExport').disabled = !!parsed.errors.length || !state.rows.length;
    renderInsight();
    renderResults();
  }

  function openDetail(symbol) {
    const r = D.stocks.find((x) => x.symbol === symbol);
    if (!r) return;
    const keys = [...new Set(state.rules.map((x) => x.key).concat(['pe', 'pbv', 'roe', 'volume_ratio', 'frequency_ratio', 'lots_per_trade', 'profit_growth_ttm', 'npm_ttm', 'foreign_net5_shares']))].filter((k) => F[k] && !['sector', 'sub_industry', 'symbol', 'is_sharia'].includes(k));
    $('aiDetail').innerHTML =
      `<div class="ai-dhead"><div><div class="ai-small-label">${esc(SECTORS[r.sector] || r.sector)} · ${esc(r.sub_industry || '')}</div><div class="flex items-center gap-2"><span class="ai-logo-wrap">${logoHTML(r.symbol)}</span><h2 id="aiDetailTitle">${esc(r.symbol)}</h2></div><p>${esc(r.name)}</p></div><button type="button" class="ai-close" aria-label="Tutup rincian">×</button></div>` +
      `<div class="ai-dprice">Rp${num(r.price, 0)}<span class="${r.change_pct >= 0 ? 'up' : 'dn'}">${pct(r.change_pct, 2)}</span></div>` +
      `<p>Penutupan ${date(D.as_of)} · nilai transaksi ${money(r.traded_value)}</p>` +
      `<div class="ai-chart"><div class="ai-chart-caption"><span>${HIST && HIST.e[symbol] ? 'Harga penutupan · MA20 · MA60' : `Harga penutupan · ${(r.chart || []).length} sesi terakhir`}</span><span id="aiChartValue">Geser di grafik untuk nilai harian</span></div>${HIST && HIST.e[symbol] ? '<div class="ai-chart-tabs"><button type="button" data-crng="63" class="on">3 bulan</button><button type="button" data-crng="20">1 bulan</button><button type="button" data-crng="999">Semua</button></div><div id="aiPriceChart"></div>' : spark(r, true)}</div>` +
      aiBlock(r) +
      `<h3>Posisi terhadap seluruh pasar</h3><div class="ai-pct">${['return20', 'volume_ratio', 'rsi14', 'roe', 'pe', 'foreign_pct5'].filter((k) => r[k] != null).map((k) => { const p = pctRank(k, r[k]); return `<div class="ai-pct-row"><span>${esc(F[k].label)}</span><i><b style="left:${p}%"></b></i><em>${format(k, r[k])} · persentil ${p}</em></div>`; }).join('')}</div>` +
      `<h3>Mengapa ${esc(symbol)} lolos?</h3><div class="ai-proof">${state.rules.map((rule) => `<div class="ai-proof-row"><span>${esc(ruleLabel(rule))}</span><span>✓ ${esc(format(rule.key, r[rule.key]))}</span></div>`).join('')}</div>` +
      `<div class="ai-dstats">${keys.slice(0, 12).map((k) => metricCard(F[k].label, format(k, r[k]), ['pe', 'pbv', 'roe'].includes(k) ? `basis ${date(r.ratio_period)}` : k.includes('growth') || k === 'npm_ttm' || k === 'der' ? `laporan ${date(r.report_period)}` : `snapshot ${date(D.as_of)}`)).join('')}</div>` +
      `<div class="ai-dfoot"><b>Dasar data</b><br>EPS / BVPS / ROE: ${date(r.ratio_period)}. Laporan keuangan: ${date(r.report_period)}.<br>${(r.notes || []).map(esc).join(' ')}<br>Sumber: Avenir Research ID.</div>`;
    $('aiDetail').querySelector('.ai-close').onclick = () => $('aiDetail').close();
    $('aiDetail').querySelectorAll('[data-sim-open]').forEach((b) => { b.onclick = () => openDetail(b.dataset.simOpen); });
    $('aiDetail').showModal();
    if (HIST && HIST.e[symbol]) {
      const e = HIST.e[symbol];
      const drawP = (n) => {
        const N = HIST.days.length;
        const st = Math.max(0, N - n);
        const pts = [];
        for (let k = st; k < N; k++) {
          if (!e.c[k]) continue;
          const ma = (w) => {
            if (k - w + 1 < 0) return null;
            const s = e.c.slice(k - w + 1, k + 1);
            return s.some((x) => !x) ? null : s.reduce((a, b) => a + b, 0) / w;
          };
          pts.push({ date: HIST.days[k], close: e.c[k], ma20: ma(20), ma60: ma(60), vol: e.v[k] * 1000 });
        }
        AvenirPicksChart.mount($('aiPriceChart'), {
          points: pts,
          series: [
            { key: 'close', name: 'Harga', color: r.change_pct >= 0 ? '#46C46E' : '#E2705C', width: 2.6 },
            { key: 'ma20', name: 'MA20', color: '#5FA0D8', width: 1.5, smooth: false },
            { key: 'ma60', name: 'MA60', color: '#D99B3E', width: 1.5, dash: '4 4', smooth: false },
          ],
          percent: false,
          decimals: 0,
          area: true,
          height: 260,
          label: `Harga ${symbol}`,
          detail: (p) => `Volume ${short(p.vol)} lembar`,
        });
      };
      drawP(63);
      $('aiDetail').querySelectorAll('[data-crng]').forEach((b) => {
        b.onclick = () => {
          $('aiDetail').querySelectorAll('[data-crng]').forEach((x) => x.classList.toggle('on', x === b));
          drawP(Number(b.dataset.crng));
        };
      });
    }
  }

  function ruleQuery(r) {
    const names = { pe: 'PE', pbv: 'PBV', roe: 'ROE', npm_ttm: 'NPM TTM', profit_growth: 'laba tumbuh', profit_growth_ttm: 'laba TTM tumbuh', revenue_growth: 'pendapatan tumbuh', der: 'DER', price: 'harga', market_cap: 'kapitalisasi pasar', traded_value: 'nilai transaksi', volume: 'volume', volume_ratio: 'volume', frequency: 'frekuensi', frequency_ratio: 'frekuensi', lots_per_trade: 'lot per transaksi', lot_ratio: 'rasio lot', ma20_gap: 'harga vs MA20', ai_prob: 'skor AI', anomaly: 'skor anomali', rsi14: 'RSI', volatility20: 'volatilitas', high63_gap: 'jarak dari tertinggi', low63_gap: 'jarak dari terendah', turnover: 'turnover', bidoffer: 'antrean', konsensus: 'skor konsensus', ma60_gap: 'harga vs MA60', ma_trend: 'MA20 vs MA60', return5: 'return 5 sesi', return20: 'return 20 sesi', return63: 'return 63 sesi', range63: 'rentang 63 sesi', obv_delta20: 'OBV', ad_delta20: 'A/D', foreign_net5_shares: 'neto asing 5 sesi', foreign_net20_shares: 'neto asing 20 sesi', foreign_pct5: 'neto asing / volume 5 sesi' };
    if (r.key === 'sector' || r.key === 'sub_industry') return `${r.key === 'sector' ? 'sektor' : 'subindustri'} ${r.op} "${r.value}"`;
    if (r.key === 'is_sharia') return (r.op === '=' ? r.value : !r.value) ? 'syariah' : 'bukan syariah';
    if (r.key === 'symbol') return `kode ${r.op} "${r.value}"`;
    if (r.key === 'similar') return `mirip ${r.value}`;
    const unit = F[r.key].unit;
    const tail = unit === 'pct' ? '%' : unit === 'multiple' ? 'x' : unit === 'shares' ? ' lembar' : unit === 'lots' ? ' lot' : '';
    return `${names[r.key] || F[r.key].label} ${r.op} ${String(r.value).replace('.', ',')}${tail}`;
  }

  function manualRun() {
    state.rules = uniqueRules(state.rules);
    if (!state.rules.length) { $('aiQuery').value = ''; state.errors = ['Tambahkan minimal satu filter.']; run([]); return; }
    $('aiQuery').value = state.rules.map(ruleQuery).join(', ');
    run(state.rules);
  }

  function openRule(idx) {
    const r = idx == null ? { key: 'pe', op: '<', value: 15 } : state.rules[idx];
    $('aiRuleDialog').innerHTML = `<div class="ai-dhead"><h2 id="aiRuleTitle">${idx == null ? 'Tambah filter' : 'Ubah filter'}</h2><button class="ai-close" type="button" aria-label="Tutup">×</button></div><form id="aiRuleForm"><div class="ai-form-row"><label>Metrik<select id="aiRuleKey">${Object.keys(F).map((k) => `<option value="${k}" ${k === r.key ? 'selected' : ''} ${D.coverage[k] === 0 ? 'disabled' : ''}>${esc(F[k].label)}${D.coverage[k] === 0 ? ' · belum tersedia' : ''}</option>`).join('')}</select></label><label>Operator<select id="aiRuleOp">${Object.keys(ops).map((k) => `<option value="${k}" ${k === r.op ? 'selected' : ''}>${ops[k]}</option>`).join('')}</select></label><label>Nilai<span id="aiRuleValueWrap"></span></label></div><p id="aiRuleHelp"></p><p id="aiRuleError" role="alert" style="color:#f0a48f"></p><div class="ai-dialog-actions"><button type="button" class="ai-tool" data-rule-cancel>Batal</button><button type="submit" class="ai-run">Terapkan filter</button></div></form>`;
    const setValue = (val) => {
      const key = $('aiRuleKey').value;
      const f = F[key];
      const wrap = $('aiRuleValueWrap');
      if (f.unit === 'sector') wrap.innerHTML = `<select id="aiRuleValue">${Object.keys(SECTORS).map((k) => `<option value="${esc(k)}" ${k === val ? 'selected' : ''}>${SECTORS[k]}</option>`).join('')}</select>`;
      else if (f.unit === 'bool') wrap.innerHTML = `<select id="aiRuleValue"><option value="1" ${val === 1 ? 'selected' : ''}>Ya</option><option value="0" ${val === 0 ? 'selected' : ''}>Tidak</option></select>`;
      else wrap.innerHTML = `<input id="aiRuleValue" ${f.unit === 'text' ? 'type="text" maxlength="80"' : 'type="number" step="any"'} value="${esc(val ?? '')}" required>`;
      $('aiRuleHelp').textContent = (f.note || 'Gunakan nilai yang tersedia pada snapshot.') + (f.unit === 'money' ? ' Nilai diisi dalam rupiah penuh.' : f.unit === 'pct' ? ' Diisi dalam persen: 20 berarti 20%.' : '');
      const op = $('aiRuleOp');
      for (const o of op.options) o.disabled = ['sector', 'bool', 'text'].includes(f.unit) && !['=', '!='].includes(o.value);
      if (op.selectedOptions[0].disabled) op.value = '=';
    };
    setValue(r.value);
    $('aiRuleKey').addEventListener('change', () => setValue(F[$('aiRuleKey').value].unit === 'text' ? '' : 0));
    $('aiRuleForm').addEventListener('submit', (e) => {
      e.preventDefault();
      const key = $('aiRuleKey').value;
      const unit = F[key].unit;
      const value = ['text', 'sector'].includes(unit) ? $('aiRuleValue').value.trim() : Number($('aiRuleValue').value);
      const rule = { key, op: $('aiRuleOp').value, value, source: 'manual' };
      if (!validRule(rule) || $('aiRuleValue').value.trim() === '') { $('aiRuleError').textContent = 'Masukkan nilai filter yang valid.'; return; }
      if (idx == null) state.rules.push(rule);
      else state.rules[idx] = rule;
      $('aiRuleDialog').close();
      manualRun();
    });
    $('aiRuleDialog').querySelector('.ai-close').onclick = () => $('aiRuleDialog').close();
    $('aiRuleDialog').querySelector('[data-rule-cancel]').onclick = () => $('aiRuleDialog').close();
    $('aiRuleDialog').showModal();
  }

  function renderSaved() {
    document.querySelector('.ai-side')?.classList.toggle('has-saved', saved.length > 0);
    $('aiSavedList').innerHTML = saved.length
      ? saved.map((x, i) => `<div class="ai-saved-item"><button type="button" data-saved="${i}" title="${esc(x.query)}">${esc(x.name)}</button><button type="button" data-delete-saved="${i}" aria-label="Hapus pencarian">×</button></div>`).join('')
      : '<p>Belum ada pencarian tersimpan. Simpan kriteria yang sering Anda pakai dari hasil di bawah.</p>';
  }

  function openSave() {
    if (state.errors.length || !state.rules.length) return;
    $('aiSaveDialog').innerHTML = '<div class="ai-dhead"><h2 id="aiSaveTitle">Simpan pencarian</h2><button class="ai-close" type="button" aria-label="Tutup">×</button></div><p>Disimpan di perangkat ini, termasuk filter yang sudah Anda ubah.</p><form id="aiSaveForm"><label style="margin-top:15px">Nama pencarian<input style="width:100%;margin-top:7px" id="aiSaveName" maxlength="60" required placeholder="Contoh: Bank PBV rendah"></label><div class="ai-dialog-actions"><button type="submit" class="ai-run">Simpan kriteria</button></div></form>';
    $('aiSaveDialog').querySelector('.ai-close').onclick = () => $('aiSaveDialog').close();
    $('aiSaveForm').addEventListener('submit', (e) => {
      e.preventDefault();
      const name = $('aiSaveName').value.trim();
      if (!name) return;
      const item = { name, query: state.query, rules: state.rules.map((r) => ({ ...r })), date: D.as_of };
      const old = saved.findIndex((x) => x.name === name);
      if (old >= 0) saved[old] = item;
      else saved.unshift(item);
      saved = saved.slice(0, 10);
      const ok = persist();
      renderSaved();
      $('aiSaveDialog').close();
      toast(ok ? 'Kriteria tersimpan di perangkat ini.' : 'Penyimpanan perangkat dibatasi.');
    });
    $('aiSaveDialog').showModal();
  }

  function exportCSV() {
    const a = viewRows();
    if (!a.length) return;
    const cols = ['symbol', 'name', 'sector', 'price', 'change_pct', 'ai_prob', 'ai_rank', 'anomaly', 'pe', 'pbv', 'roe', 'profit_growth', 'profit_growth_ttm', 'revenue_growth', 'npm_ttm', 'traded_value', 'market_cap', 'volume', 'frequency', 'volume_ratio', 'frequency_ratio', 'lots_per_trade', 'obv_delta20', 'ad_delta20', 'foreign_net5_shares', 'rsi14', 'volatility20', 'high63_gap', 'turnover', 'bidoffer', 'konsensus', 'ratio_period', 'report_period'];
    const cell = (v) => {
      let s = String(v ?? '');
      if (typeof v === 'string' && /^[=+@\t\r-]/.test(s)) s = `'${s}`;
      return `"${s.replace(/"/g, '""')}"`;
    };
    const lines = [['Sumber', 'Avenir Research ID'], ['Tanggal harga', D.as_of], ['Pencarian', state.query], ['Filter', state.rules.map(ruleLabel).join(' DAN ')], [], cols, ...a.map((r) => cols.map((k) => r[k] ?? ''))].map((r) => r.map(cell).join(','));
    const blob = new Blob([`\ufeff${lines.join('\r\n')}`], { type: 'text/csv;charset=utf-8;' });
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = `Avenir_AI_Screener_${D.as_of}.csv`;
    document.body.appendChild(link);
    link.click();
    link.remove();
    setTimeout(() => URL.revokeObjectURL(url), 1500);
    toast(`${a.length} saham diekspor ke CSV.`);
  }

  const ASSIST_SUGGESTIONS = ['Saham mana yang skor AI-nya tertinggi hari ini, dan apa alasannya?', 'Ringkas kondisi pasar hari ini dari data snapshot', 'Cari bank dengan PBV rendah, ROE tinggi, dan skor AI di atas rata-rata', 'Saham apa yang polanya mirip BBCA?', 'Seberapa akurat model AI ini?'];
  const ASSIST_FIELDS = ['symbol', 'name', 'sector', 'price', 'change_pct', 'ai_prob', 'anomaly', 'pe', 'pbv', 'roe', 'profit_growth_ttm', 'traded_value', 'market_cap', 'volume_ratio', 'foreign_net5_shares', 'rsi14', 'return20', 'konsensus'];
  let assistHistory = [];
  let assistBusy = false;

  function assistMd(t) {
    let h = esc(t).replace(/\*\*(.+?)\*\*/g, '<b>$1</b>');
    h = h.split(/\n{2,}/).map((b) => {
      const L = b.split('\n');
      if (L.every((l) => /^\s*[-•*]\s+/.test(l))) return `<ul>${L.map((l) => `<li>${l.replace(/^\s*[-•*]\s+/, '')}</li>`).join('')}</ul>`;
      return `<p>${b.replace(/\n/g, '<br>')}</p>`;
    }).join('');
    const symbols = new Set(D.stocks.map((r) => r.symbol));
    return h.replace(/\b([A-Z]{4})\b/g, (m) => (symbols.has(m) ? `<button type="button" class="aia-sym" data-detail="${m}">${m}</button>` : m));
  }

  function assistContext() {
    const pick = (r) => Object.fromEntries(ASSIST_FIELDS.filter((k) => r[k] !== null && r[k] !== undefined).map((k) => [k, typeof r[k] === 'number' ? Math.round(r[k] * 100) / 100 : r[k]]));
    const chg = D.stocks.map((r) => r.change_pct).filter((v) => typeof v === 'number');
    const topAi = [...D.stocks].filter((r) => typeof r.ai_prob === 'number').sort((a, b) => b.ai_prob - a.ai_prob).slice(0, 10);
    let t = {};
    try { const M = ML && ML.run(); t = (M && M.test) || {}; } catch { t = {}; }
    return {
      as_of: D.as_of,
      summary: {
        total_saham: D.stocks.length,
        naik: chg.filter((v) => v > 0).length,
        turun: chg.filter((v) => v < 0).length,
        tetap: chg.filter((v) => v === 0).length,
        skor_ai_tertinggi: topAi.map((r) => `${r.symbol}:${Math.round(r.ai_prob)}`),
        model_auc: t.auc, model_top20_hit_rate: t.top20, model_base_rate: t.base,
      },
      current_query: state.query,
      rows: [...state.rows].sort((a, b) => (b.ai_prob ?? -1) - (a.ai_prob ?? -1)).slice(0, 30).map(pick),
      examples: PRESETS.map((p) => p.query),
    };
  }

  function assistAppend(role, html) {
    const el = document.createElement('div');
    el.className = `aia-msg ${role}`;
    el.innerHTML = html;
    $('aiaLog').appendChild(el);
    $('aiaLog').scrollTop = $('aiaLog').scrollHeight;
    return el;
  }

  let runTimer = null;
  function runWithLoading(override) {
    const btn = $('aiRun');
    const resultsEl = $('aiResults');
    if (!btn) { run(override); return; }
    if (runTimer) clearTimeout(runTimer);
    btn.disabled = true;
    btn.innerHTML = '<span class="ai-spin"></span> Menyaring…';
    if (resultsEl) {
      resultsEl.innerHTML = `<div class="ai-table-loading"><div class="ai-table-loading-head"><span class="ai-spin"></span> Memperbarui hasil screening…</div><div class="ai-skel"></div><div class="ai-skel"></div><div class="ai-skel"></div><div class="ai-skel"></div></div>`;
    }
    runTimer = setTimeout(() => {
      run(override);
      btn.disabled = !$('aiQuery').value.trim();
      btn.innerHTML = 'Jalankan screener <span aria-hidden="true">↗</span>';
      const resEl = document.querySelector('.ai-result');
      if (resEl) {
        resEl.classList.remove('ai-flash');
        void resEl.offsetWidth;
        resEl.classList.add('ai-flash');
      }
      runTimer = null;
    }, 240);
  }

  async function assistAsk(raw) {
    const q = String(raw || '').trim();
    if (!q || assistBusy) return;
    assistBusy = true;
    $('aiaSend').disabled = true;
    $('aiaSend').innerHTML = '<span class="ai-spin"></span> Menganalisis…';
    $('aiaInput').value = '';
    $('aiaSugs').hidden = true;
    assistAppend('user', esc(q));
    const box = assistAppend('bot', '<span class="aia-wait"><span class="ai-spin"></span> Menganalisis snapshot &amp; menyusun jawaban…</span>');
    try {
      const { data } = await window.axios.post('/api/watchlist/ai-assist', { question: q, context: assistContext(), history: assistHistory.slice(-6) }, { timeout: 90000 });
      let html = assistMd(data.answer || '(tidak ada jawaban)');
      if (data.screener_query) {
        const parsed = parse(data.screener_query);
        if (!parsed.errors.length && parsed.rules.length) {
          $('aiQuery').value = data.screener_query;
          state.search = '';
          $('aiFind').value = '';
          run();
          const resEl = document.querySelector('.ai-result');
          if (resEl) { resEl.classList.remove('ai-flash'); void resEl.offsetWidth; resEl.classList.add('ai-flash'); }
          html += `<div class="aia-apply"><span class="aia-applied">✓ Filter diterapkan otomatis ke tabel (${num(state.rows.length, 0)} saham)</span><code>${esc(data.screener_query)}</code><button type="button" class="ai-tool" data-aia-scroll>Lihat hasil ↓</button></div>`;
        } else {
          html += `<div class="aia-apply"><code>${esc(data.screener_query)}</code><button type="button" class="ai-tool" data-aia-apply="${esc(data.screener_query)}">Terapkan ke screener ↗</button></div>`;
        }
      }
      if (typeof data.remaining === 'number') html += `<div class="aia-quota">Sisa ${data.remaining} pertanyaan hari ini</div>`;
      box.innerHTML = html;
      assistHistory.push({ role: 'user', text: q }, { role: 'assistant', text: data.answer || '' });
    } catch (e) {
      box.innerHTML = `<span class="aia-err">${esc(e?.response?.data?.message || 'Analis AI gagal merespons. Coba lagi.')}</span>`;
    }
    assistBusy = false;
    $('aiaSend').disabled = false;
    $('aiaSend').innerHTML = 'Tanya ↗';
    $('aiaLog').scrollTop = $('aiaLog').scrollHeight;
  }

  function initAssist() {
    $('aiaSend').onclick = () => assistAsk($('aiaInput').value);
    $('aiaInput').addEventListener('keydown', (e) => { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); assistAsk($('aiaInput').value); } });
    $('aiaSugs').onclick = (e) => { const b = e.target.closest('.aia-sug'); if (b) assistAsk(b.textContent); };
    $('aiaLog').addEventListener('click', (e) => {
      if (e.target.closest('[data-aia-scroll]')) {
        document.querySelector('.ai-result')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
        return;
      }
      const b = e.target.closest('[data-aia-apply]');
      if (!b) return;
      $('aiQuery').value = b.dataset.aiaApply;
      state.search = '';
      $('aiFind').value = '';
      runWithLoading();
      document.querySelector('.ai-parse')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    });
    $('aiaClear').onclick = () => { assistHistory = []; $('aiaLog').innerHTML = ''; $('aiaSugs').hidden = false; };
  }

  // Render Shell
  host.innerHTML = `<section class="ai" aria-label="AI Screener Avenir">
    <div class="ai-head"><div><div class="ai-eyebrow"><span class="ai-dot"></span>Avenir · AI Screener <span style="color:#8d9f90;letter-spacing:.03em">/ live data</span></div><h1>Screener bertenaga AI.</h1><p class="ai-intro">Model machine learning menilai peluang tiap saham mengungguli pasar, mendeteksi transaksi tidak biasa, dan mencari saham berpola mirip. Tulis kriteria dalam bahasa Indonesia atau gunakan preset.</p></div><div class="ai-snapshot"><b>${date(D.as_of)}</b>Penutupan Avenir Research ID<span>Snapshot · ${num(D.stocks.length, 0)} saham</span></div></div>
    <div class="ai-workspace"><div><div class="ai-compose"><label class="ai-composer-label" for="aiQuery"><span class="ai-orbit" aria-hidden="true">✧</span> Mau cari saham seperti apa?</label><textarea id="aiQuery" maxlength="700" spellcheck="false" placeholder="Contoh: PE di bawah 15, ROE di atas 15%, nilai transaksi minimal 100 juta"></textarea><div class="ai-compose-bottom"><span class="ai-keyboard">Ctrl / ⌘ + Enter untuk menjalankan</span><button class="ai-run" id="aiRun" type="button">Jalankan screener <span aria-hidden="true">↗</span></button></div></div>
    <div class="ai-presets"><div class="ai-small-label">Mulai dari contoh</div><div class="ai-preset-wrap">${PRESETS.map((p, i) => `<button type="button" class="ai-preset" data-preset="${i}" title="${esc(p.query)}">${esc(p.name)} <span aria-hidden="true" style="color:#6f8f77;margin-left:5px">↗</span></button>`).join('')}</div></div></div>
    <aside class="ai-side"><h2><span style="color:var(--green)" aria-hidden="true">▤</span> Pencarian tersimpan</h2><div id="aiSavedList" class="ai-save-list"></div><div class="ai-how"><b>Kalimat → filter → hasil</b><br>Kotak kriteria memakai pengurai kalimat lokal; Analis AI (Gemini) membantu menyusun kriteria & menjelaskan hasil. Skor AI, saham mirip, dan anomali berasal dari model ML yang dilatih langsung di browser pada riwayat harian database Avenir.</div></aside></div>
    <div id="aiAssist" class="aia"><div class="aia-head"><div><div class="aia-title"><span class="aia-spark">✦</span> Analis AI <span class="aia-badge on" id="aiaBadge">Avenir AI · aktif</span></div><p>Tanya dalam bahasa bebas. Analis AI membaca snapshot & hasil screener aktif, menjelaskan alasannya, dan bisa menyusun filter untuk tabel di bawah.</p></div><button type="button" class="ai-tool" id="aiaClear">Percakapan baru</button></div><div class="aia-log" id="aiaLog"></div><div class="aia-sugs" id="aiaSugs">${ASSIST_SUGGESTIONS.map((q) => `<button type="button" class="aia-sug">${esc(q)}</button>`).join('')}</div><div class="aia-input"><textarea id="aiaInput" rows="2" maxlength="1200" placeholder="Contoh: carikan saham konsumer yang sedang diakumulasi asing tapi belum naik banyak"></textarea><button type="button" class="ai-run" id="aiaSend">Tanya ↗</button></div></div>
    <div id="aiModel" class="aim"></div>
    <div class="ai-parse"><div class="ai-parse-head"><div class="ai-parse-title" id="aiParseTitle">Filter yang digunakan</div><div class="ai-logic">SEMUA SYARAT · DAN</div></div><div id="aiChips" class="ai-chips"></div><div id="aiFeedback" class="ai-feedback" role="status" aria-live="polite"></div></div>
    <div id="aiMetrics" class="ai-metrics"></div>
    <div id="aiInsight" class="ai-insight" hidden></div>
    <section class="ai-result" aria-label="Hasil screening"><div class="ai-result-head"><div><h2>Hasil screening <span id="aiCount" class="ai-count">0 saham</span></h2><p class="ai-result-sub" id="aiResultSub"></p></div><div class="ai-controls"><input id="aiFind" class="ai-input" type="search" placeholder="Cari kode / nama…" aria-label="Cari kode atau nama"><select id="aiSort" aria-label="Urutkan hasil"><option value="ai_prob" selected>Skor AI ↓</option><option value="anomaly">Anomali ↓</option><option value="traded_value">Nilai transaksi ↓</option><option value="market_cap">Kapitalisasi ↓</option><option value="pe">P/E terendah</option><option value="roe">ROE tertinggi</option><option value="profit_growth_ttm">Pertumbuhan TTM ↓</option><option value="volume_ratio">Lonjakan volume ↓</option><option value="rsi14">RSI terendah</option><option value="konsensus">Skor konsensus ↓</option><option value="return20">Return 20 sesi ↓</option><option value="high63_gap">Terdekat ke high 63 sesi</option><option value="volatility20">Volatilitas terendah</option><option value="symbol">Kode A → Z</option></select><button type="button" class="ai-tool" id="aiSave">＋ Simpan</button><button type="button" class="ai-tool" id="aiExport">↓ CSV</button></div></div><div id="aiResults"></div><div id="aiPagination" class="ai-pagination"></div></section>
    <p class="ai-data-note"><span style="color:#74957c" aria-hidden="true">ⓘ</span><span>Data yang tidak tersedia tidak dianggap nol dan tidak dapat meloloskan filter. Aliran OBV, A/D, dan ukuran lot menunjukkan pola transaksi; identitas pembeli tidak dapat ditentukan dari data ini.</span></p>
    <details><summary>Sumber data, cakupan &amp; cara menghitung</summary><div class="ai-method-grid"><div><p><b>Snapshot Avenir Research ID</b><br>${num(D.stocks.length, 0)} saham pada ${date(D.as_of)}. Harga, volume, frekuensi, saham tercatat, dan foreign net diambil dari database Avenir.</p><p><b>Valuasi &amp; profitabilitas</b><br>P/E dan PBV dihitung ulang dengan harga snapshot dan EPS / BVPS master.</p></div><div><p><b>Volume, frekuensi &amp; sideways</b><br>Rasio harian memakai rata-rata 20 sesi sebelum hari snapshot. Sideways berarti rentang harga penutupan 63 sesi ≤20%.</p><p><b>Probabilitas Historis</b><br>Skor AI adalah probabilitas historis dengan akurasi uji terukur, bukan rekomendasi beli/jual.</p></div></div></details>
  </section>`;

  document.body.insertAdjacentHTML('beforeend', `<dialog id="aiDetail" class="ai-dialog" aria-labelledby="aiDetailTitle"></dialog><dialog id="aiRuleDialog" class="ai-dialog" aria-labelledby="aiRuleTitle" style="max-width:560px"></dialog><dialog id="aiSaveDialog" class="ai-dialog" aria-labelledby="aiSaveTitle" style="max-width:460px"></dialog><div id="aiToast" class="ai-toast" role="status" hidden></div>`);

  host.onclick = (e) => {
    const b = e.target.closest('button');
    if (!b) return;
    if (b.hasAttribute('data-preset')) { const p = PRESETS[Number(b.dataset.preset)]; if (p) { $('aiQuery').value = p.query; state.search = ''; $('aiFind').value = ''; runWithLoading(); } return; }
    if (b.hasAttribute('data-remove')) { state.rules.splice(Number(b.dataset.remove), 1); manualRun(); return; }
    if (b.hasAttribute('data-edit')) { openRule(Number(b.dataset.edit)); return; }
    if (b.hasAttribute('data-add')) { openRule(null); return; }
    if (b.dataset.detail) { openDetail(b.dataset.detail); return; }
    if (b.dataset.sort) { const k = b.dataset.sort; if (state.sort === k) state.sortDir = -(state.sortDir || -1); else { state.sort = k; state.sortDir = ['pe', 'symbol', 'volatility20', 'rsi14'].includes(k) ? 1 : -1; } const o = [...$('aiSort').options].find((x) => x.value === k); $('aiSort').value = o ? k : $('aiSort').value; state.page = 0; renderResults(); return; }
    if (b.hasAttribute('data-page')) { state.page += Number(b.dataset.page); renderResults(); return; }
    if (b.hasAttribute('data-saved')) { const x = saved[Number(b.dataset.saved)]; if (x) { $('aiQuery').value = x.query; run(x.rules); } return; }
    if (b.hasAttribute('data-delete-saved')) { saved.splice(Number(b.dataset.deleteSaved), 1); persist(); renderSaved(); return; }
    if (b.hasAttribute('data-reset-search')) { $('aiFind').value = ''; state.search = ''; renderResults(); }
  };

  $('aiQuery').addEventListener('keydown', (e) => { if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) { e.preventDefault(); runWithLoading(); } });
  $('aiQuery').addEventListener('input', () => { state.dirty = true; $('aiParseTitle').textContent = 'Kalimat diubah · jalankan untuk menerapkan'; $('aiRun').disabled = !$('aiQuery').value.trim(); });
  $('aiRun').addEventListener('click', () => runWithLoading());
  $('aiFind').addEventListener('input', () => { state.search = $('aiFind').value; state.page = 0; renderResults(); });
  $('aiSort').addEventListener('change', () => { state.sort = $('aiSort').value; state.sortDir = ['pe', 'symbol', 'volatility20', 'rsi14'].includes(state.sort) ? 1 : -1; state.page = 0; renderResults(); });
  $('aiSave').addEventListener('click', openSave);
  $('aiExport').addEventListener('click', exportCSV);
  for (const id of ['aiDetail', 'aiRuleDialog', 'aiSaveDialog']) {
    $(id).addEventListener('click', (e) => {
      if (e.target === $(id)) {
        const rect = $(id).getBoundingClientRect();
        if (e.clientX < rect.left || e.clientX > rect.right || e.clientY < rect.top || e.clientY > rect.bottom) $(id).close();
      }
    });
  }

  readSaved();
  renderSaved();
  renderModel();
  initAssist();
  $('aiQuery').value = PRESETS[0].query;
  run();
}

onMounted(initModule);
watch(() => [props.uni, props.screenData], initModule);
onUnmounted(cleanupDialogs);
</script>

<style>
#aiScreener {
  --bg: #0A0A0A; --bg2: #0E0E0E; --card: #151515; --card2: #1A1A1A; --inset: #101010;
  --line: #242424; --line2: #2E2E2E; --line3: #383838;
  --ink: #EAEAE7; --ink2: #B6B6B0; --muted: #7C7C76; --faint: #565651;
  --green: #46C46E; --green2: #2E9E55; --greensoft: rgba(70, 196, 110, .12);
  --red: #E2705C; --redsoft: rgba(226, 112, 92, .12);
  --amber: #D99B3E; --ambersoft: rgba(217, 155, 62, .12);
  --sans: Arial, Arimo, 'Liberation Sans', 'DejaVu Sans', sans-serif;
}
.ai { --ai-soft: #102219; --ai-border: #28513a; --ai-muted: #99a198; padding: 3px 0 12px; color: var(--ink); max-width: 100%; overflow-x: hidden; }
.ai, .ai * { box-sizing: border-box; }
.ai button, .ai input, .ai select, .ai textarea, .ai-dialog button, .ai-dialog input, .ai-dialog select { font-family: var(--sans); }
.ai button { cursor: pointer; }
.ai button:disabled { cursor: not-allowed; opacity: .45; }
.ai-head { display: flex; justify-content: space-between; gap: 20px; align-items: center; margin: 15px 0 24px; flex-wrap: wrap; }
.ai-eyebrow { display: flex; align-items: center; gap: 8px; font-size: 10px; font-weight: 600; color: var(--green); letter-spacing: .12em; text-transform: uppercase; margin-bottom: 12px; }
.ai-dot { height: 6px; width: 6px; display: inline-block; background: var(--green); border-radius: 50%; box-shadow: 0 0 0 4px #46c46e14; }
.ai h1 { font-size: 29px; line-height: 1.2; letter-spacing: -.7px; font-weight: 600; max-width: 730px; }
.ai-intro { color: var(--ai-muted); font-size: 12.5px; line-height: 1.65; margin-top: 10px; max-width: 700px; }
.ai-snapshot { color: var(--ink2); font-size: 11px; line-height: 1.8; text-align: right; white-space: nowrap; }
.ai-snapshot b { display: block; color: var(--ink); font-size: 14px; }
.ai-snapshot span { color: var(--muted); display: block; font-size: 10px; }
.ai-workspace { display: grid; grid-template-columns: minmax(0, 1fr) 270px; gap: 16px; align-items: start; margin-bottom: 16px; }
.ai-workspace > * { min-width: 0; }
.ai-compose { background: linear-gradient(125deg, #15211a, #141615 48%, #141414); border: 1px solid #365441; border-radius: 13px; padding: 20px; }
.ai-composer-label { font-size: 12px; font-weight: 600; display: flex; align-items: center; gap: 8px; }
.ai-orbit { width: 21px; height: 21px; display: flex; align-items: center; justify-content: center; border: 1px solid #326143; color: var(--green); border-radius: 6px; }
.ai textarea { width: 100%; display: block; resize: vertical; min-height: 95px; max-height: 220px; background: transparent; border: 0; color: var(--ink); font-size: 17px; line-height: 1.65; padding: 16px 0 10px; outline: 0; }
.ai textarea::placeholder { color: #707b72; }
.ai-compose-bottom { display: flex; justify-content: space-between; gap: 14px; align-items: center; border-top: 1px solid #ffffff0d; padding-top: 14px; }
.ai-keyboard { color: var(--muted); font-size: 10px; line-height: 1.7; }
.ai-run { background: var(--green); color: #07190c; border: 1px solid var(--green); padding: 11px 17px; display: flex; align-items: center; gap: 12px; border-radius: 7px; font-size: 12px; font-weight: 700; white-space: nowrap; }
.ai-run:hover { background: #65d388; }
.ai-presets { margin-top: 16px; }
.ai-small-label { font-size: 9px; color: var(--muted); letter-spacing: .13em; font-weight: 600; text-transform: uppercase; margin-bottom: 9px; }
.ai-preset-wrap { display: flex; flex-wrap: wrap; gap: 7px; }
.ai-preset { border: 1px solid var(--line2); border-radius: 6px; padding: 8px 10px; background: #131513; color: var(--ink2); font-size: 10.5px; text-align: left; line-height: 1.45; }
.ai-preset:hover { color: var(--green); border-color: #366747; background: #142019; }
.ai-side { background: #121412; border: 1px solid var(--line); border-radius: 10px; padding: 16px; min-height: 100%; }
.ai-side h2 { font-size: 12px; font-weight: 600; display: flex; align-items: center; gap: 8px; }
.ai-side p { font-size: 11px; line-height: 1.65; color: var(--muted); margin-top: 9px; }
.ai-save-list { display: grid; gap: 6px; margin-top: 11px; }
.ai-saved-item { display: flex; align-items: center; border-bottom: 1px solid #242824; gap: 4px; }
.ai-saved-item button { background: none; border: 0; padding: 9px 0; color: var(--ink2); font-size: 11px; text-align: left; flex: 1; min-width: 0; line-height: 1.4; }
.ai-saved-item button:first-child:hover { color: var(--green); }
.ai-saved-item button:last-child { flex: 0; padding: 6px; color: var(--muted); font-size: 17px; }
.ai-side .ai-how { margin-top: 20px; padding-top: 13px; border-top: 1px solid var(--line); font-size: 10.5px; color: #a5b1a5; line-height: 1.75; }
.ai-parse { background: #111512; border: 1px solid #26352b; border-radius: 10px; padding: 15px 17px; margin: 16px 0 19px; }
.ai-parse-head { display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-bottom: 10px; }
.ai-parse-title { font-size: 11.5px; color: var(--ink2); font-weight: 600; }
.ai-logic { font-size: 9px; color: var(--muted); border: 1px solid var(--line2); border-radius: 4px; padding: 4px 6px; }
.ai-chips { display: flex; flex-wrap: wrap; gap: 7px; align-items: center; }
.ai-chip { display: flex; align-items: stretch; border: 1px solid #36513d; border-radius: 6px; background: #15251b; max-width: 100%; }
.ai-chip button { border: 0; background: none; color: #a5dbb5; font-size: 10.5px; line-height: 1.4; padding: 7px 8px; min-width: 0; }
.ai-chip button:last-child { border-left: 1px solid #2c3f30; padding: 4px 9px; color: #799e83; font-size: 15px; }
.ai-chip .ai-rule-default { color: #738f78; font-size: 9px; padding-left: 4px; }
.ai-add { border: 1px dashed #3a4a3d; background: transparent; border-radius: 6px; padding: 8px 10px; color: var(--ink2); font-size: 10.5px; }
.ai-feedback { font-size: 10.5px; line-height: 1.7; color: #a4afa6; margin-top: 9px; }
.ai-feedback:empty { display: none; }
.ai-error { color: #f0a48f; padding: 10px 12px; background: #2a1a17; border: 1px solid #614034; border-radius: 7px; margin-top: 12px; }
.ai-metrics { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 12px; margin: 18px 0 21px; }
.ai-metric { padding: 13px 16px; border: 1px solid var(--line); border-radius: 9px; background: #111311; min-width: 0; }
.ai-metric .k { color: var(--muted); font-size: 9px; text-transform: uppercase; letter-spacing: .1em; }
.ai-metric .v { font-size: 22px; font-weight: 600; letter-spacing: -.5px; margin: 6px 0 4px; }
.ai-metric .s { color: var(--muted); font-size: 10px; line-height: 1.5; }
.ai-result { border: 1px solid var(--line2); border-radius: 11px; background: #131513; overflow: hidden; }
.ai-result-head { display: flex; align-items: center; justify-content: space-between; gap: 14px; padding: 17px 18px; border-bottom: 1px solid var(--line2); flex-wrap: wrap; }
.ai-result h2 { font-size: 14px; font-weight: 600; display: flex; align-items: center; gap: 9px; }
.ai-count { font-size: 10px; color: var(--green); background: #173020; border: 1px solid #2a5436; border-radius: 4px; padding: 3px 6px; }
.ai-result-sub { font-size: 10px; color: var(--muted); line-height: 1.6; margin-top: 5px; max-width: 780px; }
.ai-controls { display: flex; gap: 7px; align-items: center; flex-wrap: wrap; }
.ai-input, .ai select, .ai-dialog input, .ai-dialog select { background: #101210; border: 1px solid var(--line2); border-radius: 6px; color: var(--ink2); padding: 8px 10px; font-size: 11px; max-width: 100%; }
.ai-input { width: 152px; }
.ai-tool { padding: 8px 10px; font-size: 10.5px; border: 1px solid var(--line2); border-radius: 6px; background: #171a17; color: var(--ink2); display: inline-flex; align-items: center; gap: 7px; }
.ai-tool:hover { border-color: #4a6350; color: var(--ink); }
.ai-table-wrap { width: 100%; overflow: auto; scrollbar-color: #455448 #141414; }
.ai-table { border-collapse: collapse; width: 100%; white-space: nowrap; font-size: 11.5px; text-align: right; min-width: 870px; }
.ai-table th { padding: 12px 11px; border-bottom: 1px solid var(--line2); color: var(--muted); font-size: 9px; font-weight: 500; text-transform: uppercase; letter-spacing: .05em; background: #111411; }
.ai-table td { padding: 13px 11px; border-bottom: 1px solid #222822; color: var(--ink2); font-variant-numeric: tabular-nums; }
.ai-table th:first-child, .ai-table td:first-child { text-align: left; padding-left: 18px; position: sticky; left: 0; z-index: 1; background: #131513; }
.ai-table th:first-child { background: #111411; }
.ai-table tr:hover td { background: #19221b; }
.ai-stock-cell { display: inline-flex; align-items: flex-start; gap: 8px; text-align: left; }
.ai-logo-wrap { width: 20px; height: 20px; margin-top: 1px; flex-shrink: 0; display: inline-flex; align-items: center; justify-content: center; }
.ai-logo-img { width: 20px; height: 20px; border-radius: 4px; object-fit: contain; background: rgba(255, 255, 255, 0.05); }
.ai-logo-fallback { width: 20px; height: 20px; border-radius: 4px; background: rgba(16, 185, 129, 0.2); color: #34d399; font-weight: 700; font-size: 9px; display: inline-flex; align-items: center; justify-content: center; text-transform: uppercase; }
.ai-table .ai-symbol { border: 0; background: none; color: var(--ink); font-weight: 700; font-size: 12px; letter-spacing: .025em; text-align: left; }
.ai-name { max-width: 205px; overflow: hidden; text-overflow: ellipsis; display: block; color: var(--muted); font-size: 9.5px; margin-top: 4px; }
.ai-sector { font-size: 9px; color: #7f9c85; display: block; margin-top: 4px; }
.ai-table td.ai-num { color: var(--ink); }
.ai-table .up { color: var(--green); }
.ai-table .dn { color: var(--red); }
.ai-spark { width: 85px; height: 29px; display: block; margin: auto; }
.ai-row-open { border: 1px solid #313f33; background: transparent; color: #90b79a; border-radius: 5px; min-width: 26px; height: 26px; font-size: 14px; }
.ai-pagination { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 14px 18px; font-size: 10.5px; color: var(--muted); flex-wrap: wrap; }
.ai-page-controls { display: flex; align-items: center; gap: 9px; }
.ai-empty { padding: 38px 22px; text-align: center; color: var(--muted); font-size: 12px; line-height: 1.85; }
.ai-empty b { color: var(--ink); display: block; font-size: 16px; font-weight: 500; margin-bottom: 6px; }
.ai-data-note { display: flex; align-items: flex-start; gap: 8px; font-size: 10.5px; line-height: 1.7; color: var(--muted); padding: 15px 2px 3px; }
.ai details { border-top: 1px solid var(--line); margin-top: 16px; padding-top: 15px; font-size: 11px; color: var(--muted); line-height: 1.8; }
.ai summary { color: var(--ink2); cursor: pointer; font-weight: 500; }
.ai-method-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 12px 22px; margin-top: 14px; max-width: 1150px; }
.ai-dialog { margin: auto; width: min(710px, calc(100% - 30px)); max-height: calc(100dvh - 40px); overflow: auto; color: var(--ink); background: #131713; border: 1px solid #3b5140; border-radius: 12px; padding: 23px; box-shadow: 0 28px 100px #0008; color-scheme: dark; }
.ai-dialog::backdrop { background: #000b; backdrop-filter: blur(3px); }
.ai-dialog h2 { font-size: 20px; font-weight: 600; }
.ai-dialog h3 { font-size: 13px; font-weight: 500; margin: 19px 0 10px; }
.ai-dialog p { font-size: 11px; color: var(--muted); line-height: 1.8; }
.ai-dialog .ai-dhead { display: flex; justify-content: space-between; gap: 18px; align-items: flex-start; margin-bottom: 12px; }
.ai-close { background: none; border: 0; color: var(--ink2); font-size: 24px; cursor: pointer; min-height: 32px; min-width: 32px; line-height: 1; }
.ai-dprice { font-size: 26px; display: flex; align-items: baseline; gap: 12px; font-weight: 600; margin: 16px 0 4px; }
.ai-dprice span { font-size: 13px; font-weight: 400; }
.ai-chart { background: #0f130f; border: 1px solid var(--line); border-radius: 9px; padding: 14px; margin: 16px 0; }
.ai-chart-caption { display: flex; justify-content: space-between; gap: 12px; line-height: 1.65; font-size: 10px; color: var(--muted); margin-bottom: 7px; }
.ai-dstats { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 8px; margin: 14px 0; }
.ai-dstats .ai-metric { padding: 10px; }
.ai-dstats .ai-metric .v { font-size: 16px; letter-spacing: 0; line-height: 1.5; }
.ai-proof { border: 1px solid #2b4431; border-radius: 8px; overflow: hidden; margin-top: 9px; }
.ai-proof-row { display: flex; justify-content: space-between; align-items: center; gap: 12px; padding: 9px 12px; background: #122017; border-bottom: 1px solid #243629; font-size: 11px; line-height: 1.5; }
.ai-proof-row:last-child { border: 0; }
.ai-proof-row span:last-child { color: var(--green); white-space: nowrap; }
.ai-dfoot { margin-top: 15px; border-top: 1px solid var(--line); padding-top: 12px; color: var(--muted); font-size: 10px; line-height: 1.8; }
.ai-form-row { display: grid; grid-template-columns: 1.5fr 1fr 1fr; gap: 10px; margin: 20px 0 15px; }
.ai-form-row label, .ai-dialog label { display: block; font-size: 10px; color: var(--ink2); line-height: 1.5; }
.ai-form-row select, .ai-form-row input { width: 100%; margin-top: 7px; }
.ai-dialog-actions { display: flex; align-items: center; justify-content: flex-end; gap: 8px; margin-top: 20px; }
.ai-toast { position: fixed; bottom: 25px; left: 50%; transform: translateX(-50%); z-index: 400; background: #1e3626; border: 1px solid #4a7755; border-radius: 8px; padding: 12px 19px; color: #c2e5cb; font-size: 12px; max-width: calc(100% - 32px); text-align: center; }
.ai-th { background: none; border: 0; padding: 0; color: inherit; font: inherit; text-transform: inherit; letter-spacing: inherit; cursor: pointer; white-space: nowrap; }
.ai-th:hover, .ai-th.on { color: var(--ink); }
.ai-insight { border: 1px solid var(--line); border-radius: 12px; background: #111311; padding: 16px 18px; margin: 0 0 18px; }
.ai-ins-head { display: flex; justify-content: space-between; align-items: baseline; gap: 12px; flex-wrap: wrap; margin-bottom: 12px; }
.ai-ins-head h2 { font-size: 15px; font-weight: 650; }
.ai-ins-head span { font-size: 11.5px; color: var(--muted); }
.ai-ins-grid { display: grid; grid-template-columns: minmax(0, 1.6fr) minmax(0, 1fr); gap: 18px; }
.ai-ins-cards { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 8px; }
.ai-ins-card { border: 1px solid #232823; border-radius: 9px; padding: 10px 12px; background: #0d100d; min-width: 0; }
.ai-ins-card span { display: block; font-size: 10.5px; color: var(--muted); text-transform: uppercase; letter-spacing: .05em; }
.ai-ins-card b { display: block; font-size: 18px; margin: 4px 0 2px; font-variant-numeric: tabular-nums; }
.ai-ins-card small { font-size: 11px; color: var(--faint); }
.ai-ins-card em { font-style: normal; }
.ai-ins-lab { font-size: 10.5px; color: var(--muted); text-transform: uppercase; letter-spacing: .05em; margin-bottom: 7px; }
.ai-bar { display: grid; grid-template-columns: 110px 1fr 26px; gap: 8px; align-items: center; font-size: 12px; color: var(--ink2); margin-bottom: 5px; }
.ai-bar span { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.ai-bar i { height: 7px; background: #1c211c; border-radius: 4px; overflow: hidden; }
.ai-bar i b { display: block; height: 100%; background: linear-gradient(90deg, #2E9E55, #46C46E); border-radius: 4px; }
.ai-bar em { font-style: normal; text-align: right; color: var(--muted); font-variant-numeric: tabular-nums; }
.ai-breadth { display: flex; height: 8px; border-radius: 4px; overflow: hidden; gap: 2px; }
.ai-breadth b.up { background: #46C46E; }
.ai-breadth b.dn { background: #E2705C; }
.ai-breadth b.fl { background: #3a3a36; }
.ai-breadth-l { display: flex; justify-content: space-between; font-size: 11px; color: var(--muted); margin-top: 5px; }
.ai-chart-tabs { display: flex; gap: 6px; margin: 0 0 10px; }
.ai-chart-tabs button { background: #151915; border: 1px solid #2a2f2a; color: var(--ink2); border-radius: 999px; padding: 5px 12px; font-size: 12px; cursor: pointer; }
.ai-chart-tabs button.on { background: var(--greensoft); border-color: var(--green2); color: var(--green); }
.ai-pct { display: grid; gap: 9px; margin: 6px 0 4px; }
.ai-pct-row { display: grid; grid-template-columns: 150px 1fr 170px; gap: 10px; align-items: center; font-size: 12.5px; color: var(--ink2); }
.ai-pct-row i { position: relative; height: 6px; border-radius: 3px; background: linear-gradient(90deg, #3a1f1b, #2a2a26 50%, #16301f); }
.ai-pct-row i b { position: absolute; top: -4px; width: 3px; height: 14px; margin-left: -1px; background: #EAEAE7; border-radius: 2px; }
.ai-pct-row em { font-style: normal; color: var(--muted); font-size: 11.5px; text-align: right; font-variant-numeric: tabular-nums; }
.aia, .aim { border: 1px solid #2a3a2e; border-radius: 12px; background: linear-gradient(160deg, #121a14, #111311 60%); padding: 16px 18px; margin: 0 0 16px; }
.aia-head, .aim-head { display: flex; justify-content: space-between; align-items: flex-start; gap: 14px; }
.aia-head p, .aim-head p { font-size: 12.5px; color: var(--muted); margin-top: 5px; max-width: 760px; line-height: 1.6; }
.aia-title { font-size: 15px; font-weight: 700; display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
.aia-spark { color: var(--green); }
.aia-badge { font-size: 10.5px; font-weight: 600; letter-spacing: .04em; padding: 3px 8px; border-radius: 999px; border: 1px solid #33443a; color: var(--muted); }
.aia-badge.on { color: var(--green); border-color: var(--green2); background: var(--greensoft); }
.aia-log { display: flex; flex-direction: column; gap: 10px; max-height: 420px; overflow-y: auto; margin-top: 12px; }
.aia-log:empty { display: none; }
.aia-msg { font-size: 12.5px; line-height: 1.65; border-radius: 10px; padding: 10px 13px; max-width: 92%; }
.aia-msg.user { align-self: flex-end; background: #173020; border: 1px solid #2a5436; color: #d6eedd; }
.aia-msg.bot { align-self: flex-start; background: #0d100d; border: 1px solid #232b24; color: var(--ink2); }
.aia-msg p + p, .aia-msg ul { margin-top: 6px; }
.aia-msg ul { padding-left: 18px; list-style: disc; }
.aia-sym { background: #142018; border: 1px solid #2a4733; color: var(--green); border-radius: 5px; padding: 0 5px; font-size: 11.5px; font-weight: 700; cursor: pointer; }
.aia-wait { display: inline-flex; align-items: center; gap: 8px; color: var(--muted); font-style: italic; }
.aia-err { color: #f0a48f; }
.aia-apply { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; margin-top: 10px; padding-top: 9px; border-top: 1px solid #232b24; }
.aia-applied { font-size: 11px; color: var(--green); font-weight: 600; }
.aia-apply code { font-size: 11px; color: #a5dbb5; background: #15251b; border-radius: 5px; padding: 4px 7px; }
.ai-spin { display: inline-block; width: 13px; height: 13px; border: 2px solid currentColor; border-right-color: transparent; border-radius: 50%; animation: aiSpin .65s linear infinite; vertical-align: -2px; }
@keyframes aiSpin { to { transform: rotate(360deg); } }
.ai-flash { animation: aiFlash .75s ease-out; }
@keyframes aiFlash { 0% { border-color: var(--green); box-shadow: 0 0 0 2px rgba(70, 196, 110, .25); } 100% { border-color: var(--line2); box-shadow: none; } }
.ai-table-loading { padding: 18px; display: flex; flex-direction: column; gap: 10px; }
.ai-table-loading-head { display: inline-flex; align-items: center; gap: 8px; font-size: 12px; color: var(--green); font-weight: 600; margin-bottom: 4px; }
.ai-skel { height: 34px; border-radius: 7px; background: linear-gradient(90deg, #161b18 25%, #1e2822 50%, #161b18 75%); background-size: 200% 100%; animation: aiSkel 1.1s infinite linear; }
@keyframes aiSkel { 0% { background-position: 200% 0; } 100% { background-position: -200% 0; } }
.aia-quota { margin-top: 6px; font-size: 10px; color: var(--faint); }
.aia-sugs { display: flex; flex-wrap: wrap; gap: 7px; margin-top: 12px; }
.aia-sugs[hidden] { display: none; }
.aia-sug { border: 1px solid var(--line2); border-radius: 999px; padding: 6px 11px; background: #131513; color: var(--ink2); font-size: 11px; text-align: left; }
.aia-sug:hover { color: var(--green); border-color: #366747; }
.aia-input { display: flex; gap: 10px; align-items: flex-end; margin-top: 12px; }
.aia-input textarea { flex: 1; min-height: 46px; font-size: 13px; padding: 10px 12px; border: 1px solid var(--line2); border-radius: 8px; background: #0d100d; }
@media (max-width: 600px) { .aia-input { flex-direction: column; align-items: stretch; } }
.aim-grid { display: grid; grid-template-columns: repeat(3, minmax(0, .7fr)) minmax(0, 1.6fr); gap: 10px; margin-top: 12px; }
.aim-stat { border: 1px solid #232b24; border-radius: 9px; background: #0d100d; padding: 10px 12px; }
.aim-stat span, .aim-top > span, .aim-lab { display: block; font-size: 10.5px; color: var(--muted); text-transform: uppercase; letter-spacing: .05em; }
.aim-stat b { display: block; font-size: 20px; margin: 4px 0 2px; font-variant-numeric: tabular-nums; }
.aim-stat small { font-size: 11px; color: var(--faint); }
.aim .up, .aid .up { color: var(--green); }
.aim .dn, .aid .dn { color: var(--red); }
.aim-top { border: 1px solid #232b24; border-radius: 9px; background: #0d100d; padding: 10px 12px; }
.aim-top > div, .aid-sim { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 8px; }
.aim-chip { display: inline-flex; gap: 6px; align-items: baseline; background: #142018; border: 1px solid #2a4733; color: var(--green); border-radius: 7px; padding: 4px 9px; font-size: 12px; cursor: pointer; }
.aim-chip b { color: var(--ink); font-weight: 700; }
.aim-more { display: grid; grid-template-columns: 1fr 1fr; gap: 22px; margin-top: 14px; padding-top: 14px; border-top: 1px solid #232b24; }
.aim-more[hidden] { display: none; }
.aim-qs { display: flex; gap: 10px; align-items: flex-end; height: 120px; margin-top: 8px; }
.aim-q { flex: 1; display: flex; flex-direction: column; align-items: center; justify-content: flex-end; gap: 4px; font-size: 11px; color: var(--muted); }
.aim-q i { width: 100%; max-width: 46px; border-radius: 5px 5px 0 0; background: #3a1f1b; }
.aim-q i.up { background: linear-gradient(#46C46E, #2E9E55); }
.aim-q i.dn { background: #5b2a23; }
.aim-w { display: grid; grid-template-columns: 170px 1fr; gap: 8px; align-items: center; font-size: 12px; color: var(--ink2); margin: 6px 0; }
.aim-w i { height: 7px; background: #1a1f1a; border-radius: 4px; overflow: hidden; }
.aim-w b { display: block; height: 100%; border-radius: 4px; }
.aim-w b.up { background: #46C46E; }
.aim-w b.dn { background: #E2705C; }
.aim-note { grid-column: 1 / -1; font-size: 11.5px; color: var(--muted); line-height: 1.6; }
.ai-score { display: inline-flex; align-items: center; gap: 7px; justify-content: flex-end; }
.ai-score i { width: 38px; height: 6px; border-radius: 3px; background: linear-gradient(90deg, var(--green) calc(var(--p) * 1%), #232823 0); }
.aid { display: grid; grid-template-columns: 120px 1fr; gap: 16px; align-items: center; border: 1px solid #263126; border-radius: 10px; background: #0d100d; padding: 12px 14px; }
.aid-score { width: 110px; height: 110px; border-radius: 50%; background: conic-gradient(var(--green) calc(var(--p) * 1%), #222822 0); display: flex; flex-direction: column; align-items: center; justify-content: center; position: relative; }
.aid-score::before { content: ''; position: absolute; inset: 9px; border-radius: 50%; background: #0d100d; }
.aid-score b, .aid-score span { position: relative; }
.aid-score b { font-size: 28px; color: var(--ink); }
.aid-score span { font-size: 10px; color: var(--muted); text-align: center; max-width: 76px; line-height: 1.3; }
.aid-f { display: grid; gap: 8px; }
.aid-tag { display: inline-block; font-size: 11.5px; border-radius: 6px; padding: 3px 8px; margin: 4px 5px 0 0; background: #141a14; border: 1px solid #263026; }
@media (max-width: 1024px) {
  .ai-workspace { grid-template-columns: 1fr; }
}
@media (max-width: 900px) {
  .aim-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); }
  .aim-top { grid-column: 1 / -1; }
  .aim-more { grid-template-columns: 1fr; }
  .ai-ins-grid { grid-template-columns: 1fr; }
}
@media (max-width: 600px) {
  .ai-head { display: block; }
  .ai-snapshot { text-align: left; margin-top: 10px; }
  .ai-metrics { grid-template-columns: repeat(2, minmax(0, 1fr)); }
  .aim-grid { grid-template-columns: 1fr 1fr; }
  .aim-stat:first-child { grid-column: 1 / -1; }
  .ai-ins-cards { grid-template-columns: repeat(2, minmax(0, 1fr)); }
  .ai-form-row { grid-template-columns: 1fr; }
  .aid { grid-template-columns: 1fr; justify-items: center; }
  .ai-pct-row { grid-template-columns: 1fr 1fr; row-gap: 4px; }
  .ai-pct-row em { grid-column: 1 / -1; text-align: left; }
}
</style>

