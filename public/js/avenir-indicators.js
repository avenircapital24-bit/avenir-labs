/* ==========================================================================
   Avenir Terminal — Modul Indikator Teknikal (AvIndTA & AvInd)
   Fase 1: Fungsi perhitungan murni, bebas efek samping, dan null-safe.
   Tidak mengubah objek TA lama di avenir-terminal-engine.js.
   ========================================================================== */
(function (root) {
  'use strict';

  function isValidNum(v) {
    return v != null && typeof v === 'number' && Number.isFinite(v);
  }

  function sma(arr, p) {
    if (!Array.isArray(arr)) return [];
    const n = arr.length;
    const period = Math.floor(+p);
    const out = new Array(n).fill(null);
    if (!(period >= 1) || n < period) return out;

    for (let i = period - 1; i < n; i++) {
      let sum = 0;
      let ok = true;
      for (let j = i - period + 1; j <= i; j++) {
        const v = arr[j];
        if (!isValidNum(v)) {
          ok = false;
          break;
        }
        sum += v;
      }
      out[i] = ok ? sum / period : null;
    }
    return out;
  }

  function ema(arr, p) {
    if (!Array.isArray(arr)) return [];
    const n = arr.length;
    const period = Math.floor(+p);
    const out = new Array(n).fill(null);
    if (!(period >= 1) || n < period) return out;

    const alpha = 2 / (period + 1);
    let prev = null;
    let runLen = 0;
    let runSum = 0;

    for (let i = 0; i < n; i++) {
      const v = arr[i];
      if (!isValidNum(v)) {
        out[i] = null;
        prev = null;
        runLen = 0;
        runSum = 0;
        continue;
      }
      if (prev === null) {
        runSum += v;
        runLen++;
        if (runLen === period) {
          prev = runSum / period;
          out[i] = prev;
        } else {
          out[i] = null;
        }
      } else {
        prev = v * alpha + prev * (1 - alpha);
        out[i] = prev;
      }
    }
    return out;
  }

  function stdev(arr, p) {
    if (!Array.isArray(arr)) return [];
    const n = arr.length;
    const period = Math.floor(+p);
    const out = new Array(n).fill(null);
    if (!(period >= 1) || n < period) return out;

    for (let i = period - 1; i < n; i++) {
      let sum = 0;
      let ok = true;
      for (let j = i - period + 1; j <= i; j++) {
        const v = arr[j];
        if (!isValidNum(v)) {
          ok = false;
          break;
        }
        sum += v;
      }
      if (!ok) {
        out[i] = null;
        continue;
      }
      const mean = sum / period;
      let sq = 0;
      for (let j = i - period + 1; j <= i; j++) {
        const diff = arr[j] - mean;
        sq += diff * diff;
      }
      out[i] = Math.sqrt(sq / period);
    }
    return out;
  }

  function bollinger(close, p = 20, k = 2) {
    const mid = sma(close, p);
    const sd = stdev(close, p);
    const mult = +k;
    const n = mid.length;
    const up = new Array(n).fill(null);
    const lo = new Array(n).fill(null);
    if (!Number.isFinite(mult)) {
      return { mid, up, lo };
    }
    for (let i = 0; i < n; i++) {
      if (mid[i] == null || sd[i] == null) {
        up[i] = null;
        lo[i] = null;
      } else {
        up[i] = mid[i] + mult * sd[i];
        lo[i] = mid[i] - mult * sd[i];
      }
    }
    return { mid, up, lo };
  }

  function rsi(close, p = 14) {
    if (!Array.isArray(close)) return [];
    const n = close.length;
    const period = Math.floor(+p);
    const out = new Array(n).fill(null);
    if (!(period >= 1) || n <= period) return out;

    let seeded = false;
    let ag = 0;
    let al = 0;
    let diffCount = 0;
    let sumG = 0;
    let sumL = 0;

    for (let i = 0; i < n; i++) {
      const curr = close[i];
      if (!isValidNum(curr)) {
        seeded = false;
        ag = 0;
        al = 0;
        diffCount = 0;
        sumG = 0;
        sumL = 0;
        continue;
      }
      if (i === 0 || !isValidNum(close[i - 1])) {
        continue;
      }
      const d = curr - close[i - 1];
      const g = d > 0 ? d : 0;
      const l = d < 0 ? -d : 0;

      if (!seeded) {
        sumG += g;
        sumL += l;
        diffCount++;
        if (diffCount === period) {
          ag = sumG / period;
          al = sumL / period;
          seeded = true;
          out[i] = (ag === 0 && al === 0) ? null : (al === 0 ? 100 : 100 - 100 / (1 + ag / al));
        }
      } else {
        ag = (ag * (period - 1) + g) / period;
        al = (al * (period - 1) + l) / period;
        out[i] = (ag === 0 && al === 0) ? null : (al === 0 ? 100 : 100 - 100 / (1 + ag / al));
      }
    }
    return out;
  }

  function macd(close, f = 12, s = 26, g = 9) {
    if (!Array.isArray(close)) return { line: [], signal: [], hist: [] };
    const n = close.length;
    const fast = Math.floor(+f);
    const slow = Math.floor(+s);
    const sig = Math.floor(+g);
    if (!(fast >= 1) || !(slow >= 1) || !(sig >= 1) || slow <= fast) {
      return {
        line: new Array(n).fill(null),
        signal: new Array(n).fill(null),
        hist: new Array(n).fill(null),
      };
    }

    const ef = ema(close, fast);
    const es = ema(close, slow);
    const line = new Array(n).fill(null);
    for (let i = 0; i < n; i++) {
      line[i] = (ef[i] == null || es[i] == null) ? null : ef[i] - es[i];
    }
    const signal = ema(line, sig);
    const hist = new Array(n).fill(null);
    for (let i = 0; i < n; i++) {
      hist[i] = (line[i] == null || signal[i] == null) ? null : line[i] - signal[i];
    }
    return { line, signal, hist };
  }

  function stochastic(high, low, close, p = 14, d = 3) {
    if (!Array.isArray(close)) return { k: [], d: [] };
    const n = close.length;
    const period = Math.floor(+p);
    const smooth = Math.floor(+d);
    if (
      !Array.isArray(high) ||
      !Array.isArray(low) ||
      high.length !== n ||
      low.length !== n ||
      !(period >= 1) ||
      !(smooth >= 1)
    ) {
      return {
        k: new Array(n).fill(null),
        d: new Array(n).fill(null),
      };
    }

    const k = new Array(n).fill(null);
    for (let i = period - 1; i < n; i++) {
      const c = close[i];
      if (!isValidNum(c)) continue;
      let hh = -Infinity;
      let ll = Infinity;
      let ok = true;
      for (let j = i - period + 1; j <= i; j++) {
        const hv = high[j];
        const lv = low[j];
        if (!isValidNum(hv) || !isValidNum(lv)) {
          ok = false;
          break;
        }
        if (hv > hh) hh = hv;
        if (lv < ll) ll = lv;
      }
      if (!ok || hh <= ll) {
        k[i] = null;
      } else {
        k[i] = ((c - ll) / (hh - ll)) * 100;
      }
    }
    return { k, d: sma(k, smooth) };
  }

  function donchian(high, low, p = 20) {
    if (!Array.isArray(high) || !Array.isArray(low) || high.length !== low.length) {
      return { up: [], mid: [], lo: [] };
    }
    const n = high.length;
    const period = Math.floor(+p);
    const up = new Array(n).fill(null);
    const mid = new Array(n).fill(null);
    const lo = new Array(n).fill(null);
    if (!(period >= 1) || n < period) return { up, mid, lo };

    for (let i = period - 1; i < n; i++) {
      let hh = -Infinity;
      let ll = Infinity;
      let ok = true;
      for (let j = i - period + 1; j <= i; j++) {
        const hv = high[j];
        const lv = low[j];
        if (!isValidNum(hv) || !isValidNum(lv)) {
          ok = false;
          break;
        }
        if (hv > hh) hh = hv;
        if (lv < ll) ll = lv;
      }
      if (ok) {
        up[i] = hh;
        lo[i] = ll;
        mid[i] = (hh + ll) / 2;
      }
    }
    return { up, mid, lo };
  }

  root.AvIndTA = {
    sma,
    ema,
    stdev,
    bollinger,
    rsi,
    macd,
    stochastic,
    donchian,
  };

  /* ==========================================================================
     Fase 4 & 5: UI Modal Indikator (8 Indikator), Popover Gear Parameter,
     Favorit localStorage, dan satu set indikator per akun yang sama di semua emiten.
     ========================================================================== */
  const TARGET_IDS = [
    'ma', 'ema', 'wma', 'macross', 'vwap', 'bb', 'keltner', 'donch', 'ichi', 'supert',
    'psar', 'adx', 'pivot', 'zigzag', 'pola', 'rsi', 'macd', 'stoch', 'stochrsi', 'wr',
    'cci', 'mom', 'roc', 'vol', 'value', 'obv', 'ad', 'atr', 'sdev',
  ];
  // indikator tambahan dari terminal/grafik/indikator-lanjut.mjs, yang sudah dimuat lebih dulu oleh halamannya
  const LANJUT = (root.AvIndLanjut && root.AvIndLanjut.DEFS) || {};
  TARGET_IDS.push(...Object.keys(LANJUT));
  const TARGET_SET = new Set(TARGET_IDS);
  // satu garis satu warna; yang warnanya punya arti (naik, turun, awan) tidak bisa diubah
  const PEWARNA = new Set(['ma', 'ema', 'wma', 'vwap', 'keltner', 'donch', 'psar', 'zigzag', 'rsi', 'stochrsi', 'wr', 'cci', 'mom', 'roc', 'obv', 'ad', 'atr', 'sdev', ...Object.keys(LANJUT).filter(k => LANJUT[k].warna)]);
  const CATEGORIES = ['Semua', 'Favorit', 'Moving Average', 'Pita dan Kanal', 'Tren', 'Osilator', 'Volume', 'Asing dan Frekuensi', 'Volatilitas'];
  const FAV_KEY = 'avInd.fav';
  const WARNA = /^#[0-9a-f]{6}$/i;
  const PALET = ['#e0a940', '#4d9fff', '#b794f6', '#22c98d', '#4dd0e1', '#f78fb3', '#ff9f43', '#ff5c72', '#9aa5b1'];
  const MAX_ITEMS = 20;

  const FALLBACK_DEFS = {
    ma:    { name: 'Moving Average',      pane: 'price', p: [{ k: 'n', label: 'Periode', def: 20, min: 2, max: 500, step: 1 }], color: '#e0a940', abbr: 'MA',    group: 'Moving Average', desc: 'Rata-rata pergerakan harga penutupan sederhana (SMA)' },
    ema:   { name: 'Moving Average Exp.', pane: 'price', p: [{ k: 'n', label: 'Periode', def: 20, min: 2, max: 500, step: 1 }], color: '#4dd0e1', abbr: 'EMA',   group: 'Moving Average', desc: 'Rata-rata pergerakan eksponensial yang lebih responsif pada harga terbaru' },
    bb:    { name: 'Bollinger Bands',     pane: 'price', p: [{ k: 'n', label: 'Periode', def: 20, min: 2, max: 500, step: 1 }, { k: 'k', label: 'σ', def: 2, min: 0.5, max: 5, step: 0.1 }], color: '#b794f6', abbr: 'BB', group: 'Pita dan Kanal', desc: 'Pita volatilitas berbasis rata-rata bergerak dan standar deviasi' },
    donch: { name: 'Donchian Channel',    pane: 'price', p: [{ k: 'n', label: 'Periode', def: 20, min: 2, max: 500, step: 1 }], color: '#7a808c', abbr: 'DONCH', group: 'Pita dan Kanal', desc: 'Kanal harga tertinggi, terendah, dan garis tengah periode n' },
    vol:   { name: 'Volume',              pane: 'sub',   p: [], color: '#4d9fff', h: 0.16, abbr: 'VOL', group: 'Volume', desc: 'Volume transaksi per bar dengan warna mengikuti arah candle' },
    rsi:   { name: 'RSI',                 pane: 'sub',   p: [{ k: 'n', label: 'Periode', def: 14, min: 2, max: 100, step: 1 }], color: '#4d9fff', h: 0.18, abbr: 'RSI', group: 'Osilator', desc: 'Osilator momentum Wilder (0–100) untuk area jenuh beli dan jenuh jual' },
    macd:  { name: 'MACD',                pane: 'sub',   p: [{ k: 'f', label: 'Cepat', def: 12, min: 2, max: 100, step: 1 }, { k: 's', label: 'Lambat', def: 26, min: 3, max: 200, step: 1 }, { k: 'g', label: 'Signal', def: 9, min: 2, max: 100, step: 1 }], color: '#4d9fff', h: 0.20, abbr: 'MACD', group: 'Osilator', desc: 'Selisih dua EMA beserta garis sinyal dan histogram momentum' },
    stoch: { name: 'Stochastic',          pane: 'sub',   p: [{ k: 'n', label: 'Periode', def: 14, min: 2, max: 100, step: 1 }, { k: 'd', label: 'Smooth', def: 3, min: 1, max: 20, step: 1 }], color: '#4dd0e1', h: 0.18, abbr: 'STOCH', group: 'Osilator', desc: 'Posisi harga penutupan relatif terhadap rentang tertinggi–terendah' },
  };

  function getDef(id) {
    if (root.IND_DEFS && root.IND_DEFS[id]) return root.IND_DEFS[id];
    return FALLBACK_DEFS[id] || null;
  }

  function clampParams(type, rawParams, baseParams) {
    if (typeof root.indClampParams === 'function') {
      return root.indClampParams(type, rawParams, baseParams);
    }
    const d = getDef(type);
    if (!d) return {};
    const P = {};
    (d.p || []).forEach(spec => {
      const hasBase = baseParams && typeof baseParams[spec.k] === 'number' && Number.isFinite(baseParams[spec.k]);
      const fb = hasBase ? baseParams[spec.k] : spec.def;
      let v = fb;
      if (rawParams && rawParams[spec.k] != null && rawParams[spec.k] !== '') {
        const parsed = Number(rawParams[spec.k]);
        if (Number.isFinite(parsed)) v = parsed;
      }
      if (spec.step != null && spec.step > 0) {
        v = spec.step === 1 ? Math.round(v) : +(Math.round(v / spec.step) * spec.step).toFixed(4);
      }
      if (spec.min != null && v < spec.min) v = spec.min;
      if (spec.max != null && v > spec.max) v = spec.max;
      P[spec.k] = v;
    });
    if (type === 'macd' && P.s <= P.f) {
      P.s = Math.min(200, P.f + 1);
    }
    return P;
  }

  function esc(str) {
    return String(str == null ? '' : str)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;');
  }

  let ctx = null;
  let applying = false;
  let activeCat = 'Semua';
  let searchQuery = '';
  let modalEl = null;
  let gearEl = null;
  let gearIndId = null;
  let lastTrigger = null;
  let eventsWired = false;
  /**
   * Set indikator akun. `isi` set terakhir yang diketahui (undefined: belum dimuat, null: akun belum pernah mengatur),
   * `awal` yang diatur sebelum simpanan itu datang, `ubah` ada perubahan yang belum sampai ke server, `kirim` penyimpanan yang sedang berjalan.
   */
  const AKUN = { isi: undefined, awal: null, sig: null, ubah: false, muat: null, kirim: null, jeda: null, gagal: 0, coba: 0, ulang: 0, pada: 0 };
  const URL_AKUN = '/api/terminal/chart-indicators';
  const BAWAAN = [{ id: 'vol', params: {}, on: true }];

  const favSet = new Set();
  function loadFavs() {
    favSet.clear();
    if (root.AvFavorit) { root.AvFavorit.daftar().forEach(id => { if (TARGET_SET.has(id)) favSet.add(id); }); return; }   // milik akun
    try {
      if (typeof root.localStorage === 'undefined' || !root.localStorage) return;
      const raw = root.localStorage.getItem(FAV_KEY);
      if (!raw) return;
      const arr = JSON.parse(raw);
      if (Array.isArray(arr)) {
        arr.forEach(id => {
          if (TARGET_SET.has(id)) favSet.add(id);
        });
      }
    } catch (_) {
      // Ignore storage access errors (private mode / blocked storage)
    }
  }

  function saveFavs() {
    try {
      if (typeof root.localStorage === 'undefined' || !root.localStorage) return;
      root.localStorage.setItem(FAV_KEY, JSON.stringify(Array.from(favSet)));
    } catch (_) {
      // Ignore storage access errors
    }
  }

  function isFav(id) {
    return favSet.has(id);
  }

  function getFavs() {
    return Array.from(favSet);
  }

  function toggleFav(id) {
    if (!TARGET_SET.has(id)) return false;
    if (root.AvFavorit) { root.AvFavorit.tukar(id); loadFavs(); renderModalBody(); return favSet.has(id); }
    if (favSet.has(id)) favSet.delete(id);
    else favSet.add(id);
    saveFavs();
    renderModalBody();
    return favSet.has(id);
  }

  function getChart() {
    if (ctx && typeof ctx.getAVC === 'function') return ctx.getAVC();
    return null;
  }

  function getCategoryCounts() {
    const counts = {};
    CATEGORIES.forEach(c => { counts[c] = 0; });
    TARGET_IDS.forEach(id => {
      const d = getDef(id);
      if (!d) return;
      counts['Semua']++;
      if (favSet.has(id)) counts['Favorit']++;
      if (counts[d.group] != null) counts[d.group]++;
    });
    return counts;
  }

  function filterItems(query, category) {
    const q = String(query == null ? '' : query).trim().toLowerCase();
    const cat = category || 'Semua';
    return TARGET_IDS.filter(id => {
      const d = getDef(id);
      if (!d) return false;
      const matchCat = cat === 'Semua'
        || (cat === 'Favorit' ? favSet.has(id) : d.group === cat);
      if (!matchCat) return false;
      if (!q) return true;
      const hay = `${id} ${d.abbr || ''} ${d.name || ''} ${d.desc || ''}`.toLowerCase();
      return hay.includes(q);
    });
  }

  function countActiveByType(type) {
    const chart = getChart();
    if (!chart || typeof chart.inds !== 'function') return 0;
    return chart.inds().filter(x => x.type === type).length;
  }

  function hasAnyTargetActive() {
    const chart = getChart();
    if (!chart || typeof chart.inds !== 'function') return false;
    return chart.inds().some(x => TARGET_SET.has(x.type));
  }

  function serialize() {
    const chart = getChart();
    if (!chart || typeof chart.inds !== 'function') return { v: 1, items: [] };
    const items = chart.inds()
      .filter(x => TARGET_SET.has(x.type))
      .slice(0, MAX_ITEMS)
      .map(x => ({
        id: x.type,
        params: clampParams(x.type, x.params, null),
        on: x.on !== false,
        ...(WARNA.test(x.color) ? { color: x.color } : {}),
        ...(x.w ? { w: x.w } : {}),
      }));
    return { v: 1, items };
  }

  function applyItems(items) {
    const chart = getChart();
    if (!chart) return;
    const safeList = Array.isArray(items) ? items.slice(0, MAX_ITEMS) : [];
    applying = true;
    try {
      const existingTargets = chart.inds().filter(x => TARGET_SET.has(x.type));
      existingTargets.forEach(x => chart.removeInd(x.id, true));
      safeList.forEach(item => {
        if (!item || !TARGET_SET.has(item.id)) return;
        const added = chart.addInd(item.id, clampParams(item.id, item.params, null), { color: WARNA.test(item.color || '') ? item.color : null, w: item.w });
        if (added && item.on === false && typeof chart.toggleInd === 'function') {
          chart.toggleInd(added.id);
        }
      });
      AKUN.sig = JSON.stringify(serialize());
      if (typeof chart.mulaiRiwayat === 'function') chart.mulaiRiwayat();   // urungkan tidak boleh mundur ke emiten sebelumnya
    } finally {
      applying = false;
    }
    syncUI();
  }

  /** Set akun dipasang ke grafik. Kalau sudah sama, grafiknya tidak disentuh. */
  function pasang() {
    const chart = getChart();
    if (!chart || typeof chart.inds !== 'function') return;
    const items = AKUN.isi && Array.isArray(AKUN.isi.items) ? AKUN.isi.items : BAWAAN;
    const kini = JSON.stringify(serialize());
    const sama = kini === JSON.stringify({ v: 1, items: items.filter(x => x && TARGET_SET.has(x.id)).slice(0, MAX_ITEMS).map(x => ({ id: x.id, params: clampParams(x.id, x.params, null), on: x.on !== false, ...(WARNA.test(x.color || '') ? { color: x.color } : {}), ...(x.w ? { w: x.w } : {}) })) });
    if (!sama) { closeGear(); applyItems(items); return; }
    AKUN.sig = kini;
    if (typeof chart.mulaiRiwayat === 'function') chart.mulaiRiwayat();   // urungkan tidak boleh mundur ke emiten sebelumnya
    syncUI();
  }

  function status(teks) {
    if (typeof document === 'undefined' || typeof document.getElementById !== 'function') return;
    const btn = document.getElementById('avIndBtn');
    if (!btn) return;
    btn.classList.toggle('err', !!teks);
    btn.title = teks || 'Indikator';
  }

  function minta(opsi) {
    const kepala = ctx && typeof ctx.headers === 'function' ? ctx.headers() : { 'Content-Type': 'application/json', Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' };
    return root.fetch(URL_AKUN, { credentials: 'same-origin', headers: kepala, ...opsi }).then(async r => {
      let res = null;
      try { res = await r.json(); } catch (_) { /* bukan JSON: dianggap gagal */ }
      if (!r.ok || !res || res.success !== true) { const err = new Error('HTTP ' + r.status); err.status = r.status; throw err; }
      return res;
    });
  }

  const setDari = res => (res.indicators && Array.isArray(res.indicators.items) ? res.indicators : null);

  /** Perubahan yang dibuat sebelum simpanan akun datang ditambahkan ke simpanan itu, bukan menimpanya. */
  function gabung(simpanan) {
    if (!simpanan) return AKUN.awal;
    const kini = AKUN.awal.items, jenis = JSON.stringify, dasar = BAWAAN.map(x => x.id);
    const baru = kini.filter(x => !dasar.includes(x.id) && !simpanan.items.some(y => y.id === x.id && jenis(y.params) === jenis(x.params)));
    const dibuang = dasar.filter(id => !kini.some(x => x.id === id));
    return { v: 1, items: simpanan.items.filter(x => !dibuang.includes(x.id)).concat(baru).slice(0, MAX_ITEMS) };
  }

  function muat() {
    if (AKUN.muat) return AKUN.muat;
    AKUN.muat = minta({ method: 'GET' }).then(res => {
      AKUN.muat = null;
      AKUN.gagal = 0;
      AKUN.pada = Date.now();
      status('');
      if (AKUN.isi !== undefined && AKUN.ubah) return;   // yang di layar lebih baru
      const awal = AKUN.isi === undefined && AKUN.ubah && !!AKUN.awal;
      AKUN.isi = awal ? gabung(setDari(res)) : setDari(res);
      pasang();
      if (awal) simpan();
    }).catch(err => {
      AKUN.muat = null;
      AKUN.gagal = Date.now();
      console.warn('[indikator] Gagal memuat indikator akun:', err);
      if (AKUN.isi !== undefined) return;
      status('Indikator tersimpan belum termuat');
      if (AKUN.ulang < 2 && ![401, 403, 419].includes(err && err.status)) { AKUN.ulang++; setTimeout(muat, 5000); }
    });
    return AKUN.muat;
  }

  function simpan() {
    clearTimeout(AKUN.jeda);
    AKUN.jeda = setTimeout(() => kirim(false), 600);
  }

  /** Satu penyimpanan pada satu waktu, supaya yang lama tidak datang belakangan dan menimpa yang baru. */
  function kirim(keepalive) {
    clearTimeout(AKUN.jeda);
    AKUN.jeda = null;
    if (!AKUN.ubah || AKUN.isi === undefined || (AKUN.kirim && !keepalive)) return AKUN.kirim;
    const isi = AKUN.isi;
    const jalan = minta({ method: 'PUT', body: JSON.stringify({ indicators: isi }), keepalive: !!keepalive }).then(() => {
      if (AKUN.isi === isi) AKUN.ubah = false;
      AKUN.coba = 0;
      status('');
      return true;
    }).catch(err => {
      const tetap = [401, 403, 413, 419, 422].includes(err && err.status);
      console.warn('[indikator] Gagal menyimpan indikator akun:', err);
      status(err && (err.status === 401 || err.status === 419) ? 'Sesi berakhir, muat ulang halaman' : 'Indikator belum tersimpan');
      if (!tetap && !keepalive && AKUN.coba < 2) { AKUN.coba++; clearTimeout(AKUN.jeda); AKUN.jeda = setTimeout(() => kirim(false), 4000); }
      return false;
    }).then(ok => {
      if (AKUN.kirim === jalan) AKUN.kirim = null;
      if (ok && AKUN.ubah && !AKUN.jeda) simpan();   // berubah lagi selama dikirim
    });
    AKUN.kirim = jalan;
    return jalan;
  }

  /** Dipanggil tiap grafik memuat emiten: set yang sama dipasang lagi. */
  function onSymbol() {
    if (!ctx) return;
    pasang();
    if (AKUN.isi === undefined) {
      if (!AKUN.gagal || Date.now() - AKUN.gagal > 5000) muat();
    } else if (AKUN.ubah && !AKUN.kirim && !AKUN.jeda) {
      AKUN.coba = 0;
      simpan();
    }
  }

  function onInds() {
    if (gearIndId) {
      const chart = getChart();
      if (!chart || !chart.inds().some(x => x.id === gearIndId)) closeGear();
    }
    syncUI();
    if (applying || !ctx) return;
    const next = serialize();
    const sig = JSON.stringify(next);
    if (AKUN.sig === null) {
      AKUN.sig = sig;
      return;
    }
    if (AKUN.sig === sig) return;
    AKUN.sig = sig;
    AKUN.ubah = true;
    AKUN.coba = 0;
    if (AKUN.isi === undefined) {   // simpanan akun belum datang: ditahan dulu, disatukan di muat()
      AKUN.awal = next;
      if (!AKUN.gagal || Date.now() - AKUN.gagal > 5000) muat();
      return;
    }
    AKUN.isi = next;
    simpan();
  }

  function toggleType(type) {
    if (!TARGET_SET.has(type)) return;
    const chart = getChart();
    if (!chart) return;
    const existing = chart.inds().filter(x => x.type === type);
    if (existing.length > 0) {
      existing.forEach(x => chart.removeInd(x.id));
    } else {
      chart.addInd(type, {});
    }
    renderModalBody();
  }

  function syncToolbarButtons() {
    if (typeof document === 'undefined' || typeof document.getElementById !== 'function') return;
    const isModalOpen = !!(modalEl && modalEl.classList.contains('is-open'));
    const on = isModalOpen || hasAnyTargetActive();
    const btn = document.getElementById('avIndBtn');
    if (btn) btn.classList.toggle('on', on);
  }

  function syncUI() {
    syncToolbarButtons();
    if (modalEl && modalEl.classList.contains('is-open')) {
      renderModalBody();
    }
  }

  function syncBodyLock() {
    if (typeof document === 'undefined' || !document.body) return;
    const modalOpen = !!(modalEl && modalEl.classList.contains('is-open'));
    document.body.classList.toggle('fx-lock', modalOpen);
  }

  function ensureModal() {
    if (typeof document === 'undefined' || !document.createElement) return null;
    if (modalEl && modalEl.isConnected) return modalEl;
    const existing = document.getElementById('avIndModal');
    if (existing) {
      modalEl = existing;
      return modalEl;
    }

    const overlay = document.createElement('div');
    overlay.id = 'avIndModal';
    overlay.className = 'avind-overlay';
    overlay.setAttribute('aria-hidden', 'true');
    overlay.innerHTML =
      '<div class="avind-modal" role="dialog" aria-modal="true" aria-labelledby="avIndModalTitle">' +
        '<div class="avind-hd">' +
          '<div class="avind-title-wrap">' +
            '<h3 id="avIndModalTitle" class="avind-title">Indikator</h3>' +
            '<span class="avind-subtitle">Pilih indikator teknikal untuk chart utama</span>' +
          '</div>' +
          '<button type="button" class="avind-close" aria-label="Tutup dialog">&times;</button>' +
        '</div>' +
        '<div class="avind-search-wrap">' +
          '<svg class="avind-search-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">' +
            '<circle cx="11" cy="11" r="7"/><path stroke-linecap="round" d="M20 20l-3.5-3.5"/>' +
          '</svg>' +
          '<input type="text" id="avIndSearch" class="avind-search" placeholder="Cari nama atau singkatan indikator" autocomplete="off">' +
        '</div>' +
        '<div class="avind-body">' +
          '<nav class="avind-sidebar" id="avIndCats" aria-label="Kategori indikator"></nav>' +
          '<div class="avind-list" id="avIndList" role="list"></div>' +
        '</div>' +
        '<div class="avind-foot">' +
          '<span id="avIndFootInfo" class="avind-foot-info"></span>' +
          '<span class="avind-foot-hint">Klik baris untuk memasang atau melepas</span>' +
        '</div>' +
      '</div>';

    overlay.addEventListener('click', e => {
      if (e.target === overlay || e.target.closest('.avind-close')) {
        close();
        return;
      }
      const catBtn = e.target.closest('.avind-cat');
      if (catBtn) {
        activeCat = catBtn.dataset.cat || 'Semua';
        renderModalBody();
        return;
      }
      const favBtn = e.target.closest('.avind-fav');
      if (favBtn) {
        e.stopPropagation();
        toggleFav(favBtn.dataset.id);
        return;
      }
      const row = e.target.closest('.avind-row');
      if (row) {
        toggleType(row.dataset.id);
      }
    });

    const searchInput = overlay.querySelector('#avIndSearch');
    if (searchInput) {
      searchInput.addEventListener('input', () => {
        searchQuery = searchInput.value;
        renderModalBody();
      });
    }

    document.body.appendChild(overlay);
    modalEl = overlay;
    return modalEl;
  }

  function renderModalBody() {
    if (!modalEl) return;
    const catWrap = modalEl.querySelector('#avIndCats');
    const listWrap = modalEl.querySelector('#avIndList');
    const footInfo = modalEl.querySelector('#avIndFootInfo');
    if (!catWrap || !listWrap) return;

    const counts = getCategoryCounts();
    catWrap.innerHTML = CATEGORIES.map(cat =>
      `<button type="button" class="avind-cat${activeCat === cat ? ' is-on' : ''}" data-cat="${esc(cat)}">` +
        `<span class="avind-cat-label">${esc(cat)}</span>` +
        `<span class="avind-cat-cnt">${counts[cat] || 0}</span>` +
      '</button>'
    ).join('');

    const ids = filterItems(searchQuery, activeCat);
    if (!ids.length) {
      const emptyMsg = activeCat === 'Favorit' && !searchQuery.trim()
        ? 'Belum ada indikator favorit. Klik ikon bintang (★) untuk menambahkan.'
        : 'Tidak ada indikator yang cocok dengan pencarian.';
      listWrap.innerHTML = `<div class="avind-empty">${esc(emptyMsg)}</div>`;
    } else {
      listWrap.innerHTML = ids.map(id => {
        const d = getDef(id);
        const cnt = countActiveByType(id);
        const active = cnt > 0;
        const fav = isFav(id);
        const statusTxt = cnt > 1 ? `Aktif ×${cnt}` : (active ? 'Aktif' : '');
        return (
          `<div class="avind-row${active ? ' is-active' : ''}" data-id="${esc(id)}" role="listitem" tabindex="0">` +
            '<div class="avind-row-main">' +
              '<div class="avind-row-top">' +
                `<span class="avind-row-name">${esc(d.name)}</span>` +
                `<span class="avind-abbr">${esc(d.abbr || id.toUpperCase())}</span>` +
                (active ? `<span class="avind-active-badge">✓ ${esc(statusTxt)}</span>` : '') +
              '</div>' +
              `<div class="avind-row-desc">${esc(d.desc || '')}</div>` +
            '</div>' +
            '<div class="avind-row-side">' +
              `<span class="avind-chip">${esc(d.group || '')}</span>` +
              `<button type="button" class="avind-fav${fav ? ' is-fav' : ''}" data-id="${esc(id)}" aria-label="${fav ? 'Hapus dari favorit' : 'Tambah ke favorit'}" title="${fav ? 'Hapus dari favorit' : 'Tambah ke favorit'}">${fav ? '★' : '☆'}</button>` +
            '</div>' +
          '</div>'
        );
      }).join('');

      listWrap.querySelectorAll('.avind-row').forEach(el => {
        el.addEventListener('keydown', e => {
          if (e.key === 'Enter' || e.key === ' ') {
            if (e.target.closest('.avind-fav')) return;
            e.preventDefault();
            toggleType(el.dataset.id);
          }
        });
      });
    }

    if (footInfo) {
      const totalActive = TARGET_IDS.filter(id => countActiveByType(id) > 0).length;
      footInfo.textContent = `${totalActive}/${TARGET_IDS.length} indikator aktif`;
    }
  }

  function open(triggerEl) {
    const el = ensureModal();
    if (!el) return;
    lastTrigger = triggerEl || document.activeElement || document.getElementById('avIndBtn');
    el.classList.add('is-open');
    el.setAttribute('aria-hidden', 'false');
    renderModalBody();
    syncBodyLock();
    syncToolbarButtons();
    const searchInput = el.querySelector('#avIndSearch');
    if (searchInput && !(root.matchMedia && root.matchMedia('(pointer: coarse)').matches)) {
      setTimeout(() => {
        try { searchInput.focus(); } catch (_) {}
      }, 20);
    }
  }

  function close() {
    if (!modalEl || !modalEl.classList.contains('is-open')) return;
    modalEl.classList.remove('is-open');
    modalEl.setAttribute('aria-hidden', 'true');
    syncBodyLock();
    syncToolbarButtons();
    if (lastTrigger && typeof lastTrigger.focus === 'function') {
      try { lastTrigger.focus(); } catch (_) {}
    }
    lastTrigger = null;
  }

  function ensureGearPop() {
    if (typeof document === 'undefined' || !document.createElement) return null;
    if (gearEl && gearEl.isConnected) return gearEl;
    const existing = document.getElementById('avIndGearPop');
    if (existing) {
      gearEl = existing;
      return gearEl;
    }
    const pop = document.createElement('div');
    pop.id = 'avIndGearPop';
    pop.className = 'avind-gear-pop';
    pop.setAttribute('role', 'dialog');
    pop.setAttribute('aria-label', 'Parameter Indikator');
    document.body.appendChild(pop);
    gearEl = pop;
    return gearEl;
  }

  function closeGear() {
    gearIndId = null;
    if (!gearEl) return;
    gearEl.classList.remove('is-open');
    gearEl.innerHTML = '';
  }

  function openGear(ind, anchor) {
    const chart = getChart();
    const liveInd = (chart && ind && ind.id) ? (chart.inds().find(x => x.id === ind.id) || ind) : ind;
    if (!liveInd) return;
    const d = getDef(liveInd.type);
    if (!d || !Array.isArray(d.p)) return;
    const pop = ensureGearPop();
    if (!pop) return;

    gearIndId = liveInd.id;
    const fieldsHtml = d.p.map(spec => {
      const val = liveInd.params && liveInd.params[spec.k] != null ? liveInd.params[spec.k] : spec.def;
      if (spec.pilihan) {
        return '<label class="avind-pop-field">' + `<span class="avind-pop-lbl">${esc(spec.label)}</span>` +
          `<select class="avind-pop-in" data-k="${esc(spec.k)}">` + spec.pilihan.map(([v, t]) => `<option value="${esc(v)}"${v === val ? ' selected' : ''}>${esc(t)}</option>`).join('') + '</select></label>';
      }
      const hint = (spec.min != null && spec.max != null) ? `${spec.min} sampai ${spec.max}` : '';
      return (
        '<label class="avind-pop-field">' +
          `<span class="avind-pop-lbl">${esc(spec.label)}${hint ? ` <small>(${esc(hint)})</small>` : ''}</span>` +
          `<input type="number" class="avind-pop-in" data-k="${esc(spec.k)}" value="${esc(val)}"` +
            (spec.min != null ? ` min="${esc(spec.min)}"` : '') +
            (spec.max != null ? ` max="${esc(spec.max)}"` : '') +
            (spec.step != null ? ` step="${esc(spec.step)}"` : '') +
          '>' +
        '</label>'
      );
    }).join('');

    const warnaHtml = PEWARNA.has(liveInd.type)
      ? '<div class="avind-pop-warna" role="group" aria-label="Warna garis">' + PALET.map(c => `<button type="button" data-c="${c}" class="${c === liveInd.color ? 'on' : ''}" style="background:${c}" aria-label="Warna ${c}"></button>`).join('') + '</div>' +
        '<div class="avind-pop-tebal" role="group" aria-label="Tebal garis">' + [1, 1.5, 2.5, 3.5].map(w => `<button type="button" data-w="${w}" class="${w === (liveInd.w || 1.5) ? 'on' : ''}" aria-label="Tebal ${w}"><i style="height:${w}px"></i></button>`).join('') + '</div>'
      : '';

    pop.innerHTML =
      '<div class="avind-pop-hd">' +
        `<span class="avind-pop-title">${esc(d.name)}</span>` +
        '<button type="button" class="avind-pop-x" aria-label="Tutup">&times;</button>' +
      '</div>' +
      `<form class="avind-pop-form">${fieldsHtml}${warnaHtml}` +
        '<div class="avind-pop-warn" role="alert"></div>' +
        '<div class="avind-pop-actions">' +
          '<button type="button" class="avind-pop-btn avind-pop-reset">Reset</button>' +
          '<button type="submit" class="avind-pop-btn avind-pop-apply">Terapkan</button>' +
        '</div>' +
      '</form>';

    pop.classList.add('is-open');

    // Clamp popover position inside viewport
    const vw = root.innerWidth || 1024;
    const vh = root.innerHeight || 768;
    const popW = Math.min(270, vw - 16);
    const popH = Math.min(pop.offsetHeight || 220, vh - 16);
    let left = anchor && Number.isFinite(anchor.left) ? anchor.left : (vw - popW) / 2;
    let top = anchor && Number.isFinite(anchor.top) ? anchor.top + (anchor.height || 14) + 6 : 80;
    if (left + popW > vw - 8) left = vw - popW - 8;
    if (left < 8) left = 8;
    if (top + popH > vh - 8) top = Math.max(8, (anchor && Number.isFinite(anchor.top) ? anchor.top - popH - 6 : vh - popH - 8));
    pop.style.left = `${Math.round(left)}px`;
    pop.style.top = `${Math.round(top)}px`;

    const warnEl = pop.querySelector('.avind-pop-warn');
    const form = pop.querySelector('.avind-pop-form');
    const closeBtn = pop.querySelector('.avind-pop-x');
    const resetBtn = pop.querySelector('.avind-pop-reset');

    if (closeBtn) closeBtn.addEventListener('click', closeGear);
    pop.querySelectorAll('[data-c], [data-w]').forEach(b => b.addEventListener('click', () => {
      const ch = getChart();
      if (ch) ch.updateInd(liveInd.id, {}, b.dataset.c ? { color: b.dataset.c } : { w: +b.dataset.w });
      b.parentElement.querySelectorAll('button').forEach(x => x.classList.toggle('on', x === b));
    }));

    if (resetBtn) {
      resetBtn.addEventListener('click', () => {
        const defs = {};
        d.p.forEach(spec => { defs[spec.k] = spec.def; });
        const ch = getChart();
        if (ch) ch.updateInd(liveInd.id, defs);
        pop.querySelectorAll('.avind-pop-in').forEach(inp => {
          inp.value = defs[inp.dataset.k];
        });
        if (warnEl) { warnEl.textContent = ''; warnEl.classList.remove('is-show'); }
      });
    }

    if (form) {
      form.addEventListener('submit', e => {
        e.preventDefault();
        const ch = getChart();
        if (!ch) return;
        const raw = {};
        const notes = [];
        pop.querySelectorAll('.avind-pop-in').forEach(inp => {
          raw[inp.dataset.k] = inp.value;
        });
        const clamped = clampParams(liveInd.type, raw, liveInd.params);
        d.p.forEach(spec => {
          const rStr = String(raw[spec.k] == null ? '' : raw[spec.k]).trim();
          const rNum = rStr === '' ? NaN : Number(rStr);
          if (!Number.isFinite(rNum)) {
            notes.push(`${spec.label} bukan angka valid, dikembalikan ke ${clamped[spec.k]}.`);
          } else if (rNum !== clamped[spec.k]) {
            if (liveInd.type === 'macd' && spec.k === 's' && Number(raw.s) <= Number(raw.f)) {
              notes.push(`Lambat disesuaikan ke ${clamped.s} agar lebih besar dari Cepat (${clamped.f}).`);
            } else if (spec.min != null && rNum < spec.min) {
              notes.push(`${spec.label} disesuaikan ke minimum ${spec.min}.`);
            } else if (spec.max != null && rNum > spec.max) {
              notes.push(`${spec.label} disesuaikan ke maksimum ${spec.max}.`);
            } else {
              notes.push(`${spec.label} dibulatkan ke ${clamped[spec.k]}.`);
            }
          }
        });

        ch.updateInd(liveInd.id, clamped);
        if (notes.length > 0) {
          pop.querySelectorAll('.avind-pop-in').forEach(inp => {
            inp.value = clamped[inp.dataset.k];
          });
          if (warnEl) {
            warnEl.textContent = notes.join(' ');
            warnEl.classList.add('is-show');
          }
        } else {
          closeGear();
        }
      });
    }

    const firstInput = pop.querySelector('.avind-pop-in');
    // di layar sentuh papan ketik tidak langsung dibuka
    if (firstInput && !(root.matchMedia && root.matchMedia('(pointer: coarse)').matches)) {
      setTimeout(() => { try { firstInput.focus(); firstInput.select(); } catch (_) {} }, 15);
    }
  }

  function wireGlobalEvents() {
    if (eventsWired || typeof document === 'undefined' || typeof document.addEventListener !== 'function') return;
    eventsWired = true;

    document.addEventListener('click', e => {
      const btn = e.target && e.target.closest ? e.target.closest('#avIndBtn') : null;
      if (btn) {
        e.preventDefault();
        e.stopPropagation();
        open(btn);
      }
    });

    document.addEventListener('visibilitychange', () => {
      if (document.visibilityState === 'hidden') { kirim(true); return; }
      // set yang diubah di perangkat lain ikut terpasang saat halaman dibuka lagi
      if (getChart() && AKUN.isi !== undefined && !AKUN.ubah && Date.now() - AKUN.pada > 60000 && !(gearEl && gearEl.classList.contains('is-open'))) muat();
    });
    if (typeof root.addEventListener === 'function') root.addEventListener('pagehide', () => kirim(true));

    document.addEventListener('mousedown', e => {
      if (gearEl && gearEl.classList.contains('is-open')) {
        if (!gearEl.contains(e.target) && !(e.target && e.target.id === 'gtKanvas')) {
          closeGear();
        }
      }
    });

    document.addEventListener('keydown', e => {
      if (e.key !== 'Escape') return;
      if (gearEl && gearEl.classList.contains('is-open')) {
        e.stopPropagation();
        closeGear();
        return;
      }
      if (modalEl && modalEl.classList.contains('is-open')) {
        e.stopPropagation();
        close();
      }
    });
  }

  function bind(context) {
    ctx = context || null;
    loadFavs();
    wireGlobalEvents();
    syncUI();
  }

  loadFavs();
  wireGlobalEvents();

  root.AvInd = {
    TARGET_IDS,
    CATEGORIES,
    bind,
    open,
    close,
    openGear,
    closeGear,
    onSymbol,
    onInds,
    serialize,
    applyItems,
    toggleType,
    toggleFav,
    isFav,
    favBerubah() { loadFavs(); if (typeof document !== 'undefined' && document.querySelector('.avind-overlay')) renderModalBody(); },
    getFavs,
    filterItems,
    getCategoryCounts,
    syncUI,
  };
})(typeof window !== 'undefined' ? window : globalThis);
