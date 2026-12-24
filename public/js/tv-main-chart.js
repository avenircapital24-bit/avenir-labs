/* ============================================================================
 * tv-main-chart.js
 * ----------------------------------------------------------------------------
 * Mengganti chart utama AvChart (canvas #avChart di dalam #chWrap) dengan
 * widget TradingView (.tradingview-widget-container), TANPA mengubah file
 * avenir-terminal-engine.js.
 *
 * CARA PASANG:
 *   Muat script ini SETELAH engine, SEBELUM bootTerminal() dipanggil:
 *
 *     <script src="/api/terminal/assets/engine.js"></script>
 *     <script src="/js/tv-main-chart.js"></script>
 *
 * CARA KERJA:
 *   - Meng-override window.loadChart (satu-satunya pintu masuk chart utama).
 *   - Mode emiten  -> render widget TradingView "IDX:{kode}" ke #chWrap.
 *   - Mode grup/indeks (CH.show !== 'emiten') -> tetap pakai AvChart asli,
 *     karena TradingView tidak bisa menggambar grup saham kustom.
 *   - Toolbar khusus AvChart (range, timeframe, tipe chart, indikator, alat
 *     gambar, legend) disembunyikan via class body "tv-main-chart" —
 *     TradingView punya toolbar sendiri.
 *   - Harga realtime #chPx / #chChg TETAP di-update dari API terminal
 *     (fetchAndApplyRealtime), independen dari TradingView.
 *   - Selector grup/indeks (#chIdxSel), tombol grup (#chGrpBtn), dan modal
 *     fullscreen (#btnFullTv) tetap berfungsi.
 *   - Fallback: bila script embed TradingView gagal/diblokir, otomatis pakai
 *     iframe embed (createFallbackTvIframe bawaan engine).
 *
 * KEMBALI KE AVCHART:
 *   - Hapus tag <script> ini, ATAU
 *   - Set window.MAIN_CHART_ENGINE = 'avchart' sebelum script ini dimuat, ATAU
 *   - Jalankan setMainChartEngine('avchart') di console (runtime).
 * ==========================================================================*/
(function () {
  'use strict';

  if (typeof window === 'undefined' || typeof window.loadChart !== 'function') {
    console.warn('[tv-main-chart] avenir-terminal-engine.js harus dimuat lebih dulu.');
    return;
  }

  /* Flag mesin chart utama: 'tradingview' (default) atau 'avchart' */
  window.MAIN_CHART_ENGINE = window.MAIN_CHART_ENGINE || 'tradingview';

  var origLoadChart = window.loadChart;
  var CSS_ID = 'tv-main-chart-css';

  /* Elemen toolbar yang hanya relevan untuk AvChart */
  var HIDE_SELECTOR = [
    '#chInterval',          /* tombol timeframe D/W/M       */
    '#chLog',               /* skala log                    */
    '#chIndBtn', '#chFx', '#chFxPanel', '#chInds', '#chIndMgr', /* indikator */
    '#chTypeBtn', '#chTypeMenu',   /* dropdown tipe chart   */
    '#chDrawBtn', '#chTools',      /* alat gambar           */
    '#chReset',             /* reset zoom                   */
    '#chLegend',            /* legend OHLC buatan engine    */
    'button[data-r]',       /* chip range 1D/1M/1Y/... (hanya button;
                               rect[data-r] heatmap korelasi JANGAN ikut) */
    'button[data-t]'        /* tombol tipe chart            */
  ].join(',');

  function injectCss() {
    if (document.getElementById(CSS_ID)) return;
    var st = document.createElement('style');
    st.id = CSS_ID;
    st.textContent = 'body.tv-main-chart ' + HIDE_SELECTOR.split(',').join(',body.tv-main-chart ') +
      '{display:none !important;}';
    document.head.appendChild(st);
  }

  function tvTheme() {
    /* ikuti tema terminal (data-theme="light" di <html>) */
    return document.documentElement.dataset.theme === 'light' ? 'light' : 'dark';
  }

  function renderTvMain(sym) {
    var wrap = document.getElementById('chWrap');
    if (!wrap) return;
    sym = String(sym || (typeof active !== 'undefined' ? active : '') || '').toUpperCase().trim();
    if (!sym) return;

    /* 1) Matikan instance AvChart bila ada (hindari chart yatim & bocor memori) */
    if (typeof AVC !== 'undefined' && AVC) {
      try { if (AVC.destroy) AVC.destroy(); } catch (e) {}
      AVC = null;
    }

    /* 2) Label simbol + state CH tetap konsisten */
    var symEl = document.getElementById('chSym');
    if (symEl) symEl.textContent = sym;
    if (typeof CH !== 'undefined') CH.sym = sym;

    /* 3) Sembunyikan toolbar AvChart */
    injectCss();
    document.body.classList.add('tv-main-chart');

    /* 4) autosize TradingView butuh tinggi kontainer yang jelas.
          Ambil tinggi canvas/wrap lama; bila tidak ada, pakai default. */
    var oldCv = document.getElementById('avChart');
    var minTvH = (window.innerWidth <= 768 ? 420 : 680);
    var h = Math.max(wrap.clientHeight || 0, oldCv ? (oldCv.clientHeight || 0) : 0, minTvH);
    wrap.style.height = h + 'px';
    wrap.style.position = 'relative';

    /* 5) Jangan re-embed bila simbol sama (loadChart bisa dipanggil berulang,
          mis. oleh syncTerminalData) — hindari flicker/reload iframe.
          tvPending menutup race: iframe embed dibuat async oleh script TV. */
    if (wrap.dataset.tvSym === sym &&
        (wrap.querySelector('iframe') || wrap.dataset.tvPending === '1')) {
      if (typeof fetchAndApplyRealtime === 'function') fetchAndApplyRealtime(sym);
      return;
    }
    wrap.dataset.tvSym = sym;
    wrap.dataset.tvPending = '1';
    wrap.innerHTML = '';

    /* 6) Bangun .tradingview-widget-container — pola sama persis dengan
          initTradingViewWidget() bawaan engine (modal fullscreen). */
    var widgetWrap = document.createElement('div');
    widgetWrap.className = 'tradingview-widget-container';
    widgetWrap.style.cssText = 'width:100%;height:100%;min-height:320px;';

    var widgetDiv = document.createElement('div');
    widgetDiv.className = 'tradingview-widget-container__widget';
    widgetDiv.style.cssText = 'width:100%;height:100%;';
    widgetWrap.appendChild(widgetDiv);

    var script = document.createElement('script');
    script.type = 'text/javascript';
    script.src = 'https://s3.tradingview.com/external-embedding/embed-widget-advanced-chart.js';
    script.async = true;
    script.innerHTML = JSON.stringify({
      autosize: true,
      symbol: 'IDX:' + sym,
      interval: 'D',
      timezone: 'Asia/Jakarta',
      theme: tvTheme(),
      style: '1',
      locale: 'id',
      allow_symbol_change: false,  /* simbol mengikuti selector emiten terminal */
      withdateranges: true,
      hide_side_toolbar: false,
      details: false,
      calendar: false,
      support_host: 'https://www.tradingview.com'
    });
    script.onerror = function () {
      if (typeof createFallbackTvIframe === 'function') createFallbackTvIframe(wrap, sym);
    };
    widgetWrap.appendChild(script);
    wrap.appendChild(widgetWrap);

    /* Fallback bila script embed diblokir/tidak menghasilkan iframe */
    setTimeout(function () {
      if (wrap.dataset.tvSym !== sym) return; /* sudah ganti simbol, abaikan */
      if (!wrap.querySelector('iframe')) {
        if (typeof createFallbackTvIframe === 'function') createFallbackTvIframe(wrap, sym);
      }
      delete wrap.dataset.tvPending;
    }, 2500);

    /* 7) Wiring yang normally dilakukan loadChart asli saat membuat AVC:
          selector indeks/grup + modal fullscreen. Semua idempotent
          (dijaga dataset.wired di engine). */
    if (typeof chFillIdxSel === 'function') chFillIdxSel();
    if (typeof wireGrp === 'function') wireGrp();
    if (typeof wireTradingViewModalEvents === 'function') wireTradingViewModalEvents();

    /* 8) Harga & perubahan realtime tetap dari API terminal (#chPx/#chChg).
          AVC null -> fungsi ini hanya update teks harga, tidak redraw. */
    if (typeof fetchAndApplyRealtime === 'function') fetchAndApplyRealtime(sym);
  }

  /* ------------------------------------------------------------------
   * Override loadChart: satu-satunya pintu masuk chart utama
   * (dipanggil setEmiten/runAfterLoad, bootTerminal, syncTerminalData,
   *  selector #chIdxSel, dan panel grup).
   * ----------------------------------------------------------------*/
  window.loadChart = function (sym) {
    var isAvMode = window.MAIN_CHART_ENGINE === 'avchart';
    var isCustomShow = (typeof CH !== 'undefined' && CH.show !== 'emiten'); /* grup / indeks */

    if (isAvMode || isCustomShow) {
      /* Kembali ke AvChart asli: tampilkan lagi toolbar & buang penanda TV */
      document.body.classList.remove('tv-main-chart');
      var wrap = document.getElementById('chWrap');
      if (wrap) delete wrap.dataset.tvSym;
      return origLoadChart(sym);
    }
    renderTvMain(sym);
  };

  /* Toggle runtime: setMainChartEngine('avchart') / setMainChartEngine('tradingview') */
  window.setMainChartEngine = function (mode) {
    window.MAIN_CHART_ENGINE = (mode === 'avchart') ? 'avchart' : 'tradingview';
    var wrap = document.getElementById('chWrap');
    if (wrap) delete wrap.dataset.tvSym;
    if (typeof active !== 'undefined' && active) window.loadChart(active);
  };

  /* Ekspos untuk refresh manual bila perlu */
  window.renderTvMainChart = renderTvMain;

  /* Ikuti perubahan tema terminal (light/dark) -> re-embed widget */
  if (typeof MutationObserver !== 'undefined') {
    new MutationObserver(function () {
      if (window.MAIN_CHART_ENGINE !== 'tradingview') return;
      if (!document.body.classList.contains('tv-main-chart')) return;
      var wrap = document.getElementById('chWrap');
      if (wrap && wrap.dataset.tvSym) {
        var s = wrap.dataset.tvSym;
        delete wrap.dataset.tvSym;
        renderTvMain(s);
      }
    }).observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] });
  }
})();
