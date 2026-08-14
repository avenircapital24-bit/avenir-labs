<script setup>
import { onMounted, onUnmounted } from 'vue';
import { Head } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import WatchlistFootnote from '@/Pages/Watchlist/Components/WatchlistFootnote.vue';

// Import Modular Tab Components per-card / per-tab
import TerminalHeader from './Partials/TerminalHeader.vue';
import TabFundamental from './Partials/TabFundamental.vue';
import TabTechnicalRisk from './Partials/TabTechnicalRisk.vue';
import TabTransaksi from './Partials/TabTransaksi.vue';
import TabPola from './Partials/TabPola.vue';
import TabAlgo from './Partials/TabAlgo.vue';
import TabQuant from './Partials/TabQuant.vue';
import TabFlow from './Partials/TabFlow.vue';
import TabProfile from './Partials/TabProfile.vue';

onMounted(() => {
    // 1. Inject scoped Avenir Terminal stylesheet (idempotent)
    if (!document.getElementById('avenir-terminal-css')) {
        const cssLink = document.createElement('link');
        cssLink.rel = 'stylesheet';
        cssLink.href = '/css/avenir-terminal.css?v=20260814_3';
        cssLink.id = 'avenir-terminal-css';
        document.head.appendChild(cssLink);
    }
    if (!document.getElementById('select2-css')) {
        const s2Css = document.createElement('link');
        s2Css.rel = 'stylesheet';
        s2Css.href = 'https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css';
        s2Css.id = 'select2-css';
        document.head.appendChild(s2Css);
    }

    // 2. Load jQuery, Select2 JS, Chart.js, then initialize terminal
    const loadJQuery = () => {
        if (!window.jQuery) {
            const jq = document.createElement('script');
            jq.src = 'https://code.jquery.com/jquery-3.7.1.min.js';
            jq.id = 'jquery-script';
            jq.onload = loadSelect2;
            document.head.appendChild(jq);
        } else {
            loadSelect2();
        }
    };

    const loadSelect2 = () => {
        if (!window.jQuery || !window.jQuery.fn || !window.jQuery.fn.select2) {
            const s2Js = document.createElement('script');
            s2Js.src = 'https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js';
            s2Js.id = 'select2-js';
            s2Js.onload = loadChartJs;
            document.head.appendChild(s2Js);
        } else {
            loadChartJs();
        }
    };

    const loadChartJs = () => {
        if (!window.Chart) {
            const chartScript = document.createElement('script');
            chartScript.src = 'https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.5.0/chart.umd.min.js';
            chartScript.id = 'chartjs-script';
            chartScript.onload = () => initTerminalApp();
            document.head.appendChild(chartScript);
        } else {
            initTerminalApp();
        }
    };

    loadJQuery();
});

onUnmounted(() => {
    // Only remove CSS — NEVER remove the engine script or reset __terminalInitialized.
    const cssLink = document.getElementById('avenir-terminal-css');
    if (cssLink) cssLink.remove();
});

function initTerminalApp() {
    if (!document.getElementById('emSel')) return;

    if (!window.__terminalInitialized) {
        window.__terminalInitialized = true;
        const loadEngineScript = () => {
            const termScript = document.createElement('script');
            termScript.src = '/js/avenir-terminal-engine.js?v=' + Date.now();
            termScript.id = 'avenir-terminal-engine-script';
            document.body.appendChild(termScript);
        };

        const dataScript = document.createElement('script');
        dataScript.src = '/js/avenir-terminal-data.js?v=' + Date.now();
        dataScript.id = 'avenir-terminal-data-script';
        dataScript.onload = loadEngineScript;
        dataScript.onerror = loadEngineScript;
        document.body.appendChild(dataScript);
    } else {
        // SPA remount: load fresh terminal data script to ensure newly synced emitens are loaded
        const freshDataScript = document.createElement('script');
        freshDataScript.src = '/js/avenir-terminal-data.js?v=' + Date.now();
        freshDataScript.onload = () => {
            if (typeof FINDATA !== 'undefined' && typeof FINDATA.sync === 'function') {
                FINDATA.sync();
            }
            requestAnimationFrame(() => {
                const api = window.__terminalAPI;
                const sel = document.getElementById('emSel');
                if (api && api.EMLIST && sel) {
                    const par = new URLSearchParams(location.search).get('s');
                    const up = par ? par.toUpperCase() : null;
                    const targetCode = (up && api.EMLIST.some(e => e.c === up)) ? up : sel.value;
                    if (targetCode) {
                        if (typeof window.jQuery !== 'undefined' && window.jQuery(sel).data('select2')) {
                            window.jQuery(sel).val(targetCode).trigger('change');
                        } else {
                            sel.value = targetCode;
                            if (typeof api.setEmiten === 'function') api.setEmiten(targetCode);
                        }
                    }
                }
            });
        };
        document.body.appendChild(freshDataScript);
    }
}
</script>

<template>
  <Head title="Avenir Terminal" />

  <AppLayout>
    <div class="terminal-page-wrapper">
      <div id="app" class="av-app shell">
        <!-- Modular Header Component -->
        <TerminalHeader />

        <!-- Modular Tab Components -->
        <div class="page">
          <TabFundamental />
          <TabTechnicalRisk />
          <TabTransaksi />
          <TabPola />
          <TabAlgo />
          <TabQuant />
          <TabFlow />
          <TabProfile />
        </div>
      </div>
      <WatchlistFootnote />
    </div>
  </AppLayout>
</template>

<style scoped>
.terminal-page-wrapper {
  width: 100%;
  min-height: 100vh;
  background-color: #0b0e14;
  color: #e8eaed;
}
.av-app.shell {
  max-width: 1400px;
  margin: 0 auto;
  padding: 24px 20px 60px;
}
</style>
