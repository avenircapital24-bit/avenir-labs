<script setup>
import { ref, onMounted, onUnmounted } from 'vue';
import { Head } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import AppLoader from '@/Components/AppLoader.vue';
import WatchlistFootnote from '@/Pages/Watchlist/Components/WatchlistFootnote.vue';

// Import Modular Tab Components per-card / per-tab
import TerminalHeader from './Partials/TerminalHeader.vue';
import TabFundamental from './Partials/TabFundamental.vue';
import TabFs from './Partials/TabFs.vue';
import TabTechnicalRisk from './Partials/TabTechnicalRisk.vue';
import TabTransaksi from './Partials/TabTransaksi.vue';
import TabPola from './Partials/TabPola.vue';
import TabAlgo from './Partials/TabAlgo.vue';
import TabQuant from './Partials/TabQuant.vue';
import TabFlow from './Partials/TabFlow.vue';
import TabProfile from './Partials/TabProfile.vue';

const isTerminalLoading = ref(true);
const loadProgress = ref(10);
const loadError = ref(null);
let progressInterval = null;

function reloadTerminal() {
  window.location.reload();
}

onMounted(() => {
    progressInterval = setInterval(() => {
      if (loadProgress.value < 90) {
        loadProgress.value += Math.min(15, (90 - loadProgress.value) * 0.3);
      }
    }, 200);

    // 1. Inject scoped Avenir Terminal stylesheet (idempotent)
    if (!document.getElementById('avenir-terminal-css')) {
        const cssLink = document.createElement('link');
        cssLink.rel = 'stylesheet';
        cssLink.href = '/css/avenir-terminal.css?v=' + Date.now();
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
            jq.onerror = () => { loadError.value = 'Gagal mengunduh jQuery library'; };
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
            s2Js.onerror = () => { loadError.value = 'Gagal mengunduh Select2 library'; };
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
            chartScript.onerror = () => { loadError.value = 'Gagal mengunduh Chart.js library'; };
            document.head.appendChild(chartScript);
        } else {
            initTerminalApp();
        }
    };

    loadJQuery();
});

onUnmounted(() => {
    if (progressInterval) clearInterval(progressInterval);
    const cssLink = document.getElementById('avenir-terminal-css');
    if (cssLink) cssLink.remove();
});

function initTerminalApp() {
    requestAnimationFrame(() => {
        if (!document.getElementById('emSel')) return;

        const markComplete = () => {
            loadProgress.value = 100;
            if (progressInterval) clearInterval(progressInterval);
            setTimeout(() => {
                isTerminalLoading.value = false;
            }, 300);
        };

        if (typeof window.bootTerminal === 'function') {
            window.bootTerminal();
            markComplete();
        } else if (!document.getElementById('avenir-terminal-engine-script')) {
            const loadEngineScript = () => {
                const termScript = document.createElement('script');
                termScript.src = '/js/avenir-terminal-engine.js?v=' + Date.now();
                termScript.id = 'avenir-terminal-engine-script';
                termScript.onload = () => {
                    if (typeof window.bootTerminal === 'function') window.bootTerminal();
                    markComplete();
                };
                termScript.onerror = () => { loadError.value = 'Gagal mengunduh Terminal Engine script'; };
                document.body.appendChild(termScript);
            };

            const dataScript = document.createElement('script');
            dataScript.src = '/js/avenir-terminal-data.js?v=' + Date.now();
            dataScript.id = 'avenir-terminal-data-script';
            dataScript.onload = loadEngineScript;
            dataScript.onerror = loadEngineScript;
            document.body.appendChild(dataScript);
        } else {
            markComplete();
        }
    });
}
</script>

<template>
  <Head title="Avenir Terminal" />

  <AppLayout>
    <!-- Professional Full-Screen App Loader -->
    <AppLoader 
      :show="isTerminalLoading" 
      title="Memuat Avenir Terminal..."
      subtitle="Menyiapkan 9 Modul Analisis, Engine Grafik, & Master Dataset Emiten"
      :progress="loadProgress"
      :error="loadError"
      @retry="reloadTerminal"
    />

    <div class="terminal-page-wrapper">
      <div id="app" class="av-app shell">
        <!-- Modular Header Component -->
        <TerminalHeader />

        <!-- Modular Tab Components -->
        <div class="page">
          <TabFundamental />
          <TabFs />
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
