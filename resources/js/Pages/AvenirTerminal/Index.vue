<script setup>
import { ref, onMounted, onUnmounted } from 'vue';
import { Head } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import AppLoader from '@/Components/AppLoader.vue';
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
const loadProgress = ref(15);
const loadError = ref(null);

let progressInterval = null;
let bootedListener = null;

onMounted(() => {
    // Safety fallback: Guarantee loader disappears if scripts fail or network hangs after 10s
    const safetyTimer = setTimeout(() => {
        if (isTerminalLoading.value) {
            loadProgress.value = 100;
            setTimeout(() => {
                isTerminalLoading.value = false;
            }, 300);
        }
    }, 10000);

    progressInterval = setInterval(() => {
        if (loadProgress.value < 90) {
            loadProgress.value += Math.min(10, (90 - loadProgress.value) * 0.25);
        }
    }, 120);

    bootedListener = () => {
        markComplete(safetyTimer);
    };
    window.addEventListener('terminal-booted', bootedListener, { once: true });

    // 1. Inject CSS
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

    const loadJQuery = () => {
        if (!window.jQuery) {
            const jq = document.createElement('script');
            jq.src = 'https://code.jquery.com/jquery-3.7.1.min.js';
            jq.id = 'jquery-script';
            jq.onload = loadSelect2;
            jq.onerror = () => {
                loadError.value = 'Gagal mengunduh jQuery library';
                isTerminalLoading.value = false;
            };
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
            s2Js.onerror = () => {
                loadError.value = 'Gagal mengunduh Select2 library';
                isTerminalLoading.value = false;
            };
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
            chartScript.onload = () => initTerminalApp(safetyTimer);
            chartScript.onerror = () => {
                loadError.value = 'Gagal mengunduh Chart.js library';
                isTerminalLoading.value = false;
            };
            document.head.appendChild(chartScript);
        } else {
            initTerminalApp(safetyTimer);
        }
    };

    loadJQuery();
});

onUnmounted(() => {
    if (progressInterval) clearInterval(progressInterval);
    if (bootedListener) window.removeEventListener('terminal-booted', bootedListener);
    const cssLink = document.getElementById('avenir-terminal-css');
    if (cssLink) cssLink.remove();
});

function markComplete(safetyTimer) {
    loadProgress.value = 100;
    if (progressInterval) clearInterval(progressInterval);
    setTimeout(() => {
        isTerminalLoading.value = false;
        if (safetyTimer) clearTimeout(safetyTimer);
    }, 300);
}

function initTerminalApp(safetyTimer) {
    requestAnimationFrame(() => {
        if (typeof window.bootTerminal === 'function') {
            window.bootTerminal();
            markComplete(safetyTimer);
        } else if (!document.getElementById('avenir-terminal-engine-script')) {
            const loadEngineScript = () => {
                const termScript = document.createElement('script');
                termScript.src = '/js/avenir-terminal-engine.js?v=' + Date.now();
                termScript.id = 'avenir-terminal-engine-script';
                termScript.onload = () => {
                    if (typeof window.bootTerminal === 'function') {
                        window.bootTerminal();
                    }
                    markComplete(safetyTimer);
                };
                termScript.onerror = () => {
                    loadError.value = 'Gagal mengunduh Terminal Engine script';
                    isTerminalLoading.value = false;
                };
                document.body.appendChild(termScript);
            };

            const dataScript = document.createElement('script');
            dataScript.src = '/js/avenir-terminal-data.js?v=' + Date.now();
            dataScript.id = 'avenir-terminal-data-script';
            dataScript.onload = loadEngineScript;
            dataScript.onerror = loadEngineScript;
            document.body.appendChild(dataScript);
        } else {
            markComplete(safetyTimer);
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
    />

    <div class="terminal-page-wrapper" :class="{ 'is-ready': !isTerminalLoading }">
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
    </div>
  </AppLayout>
</template>

<style scoped>
.terminal-page-wrapper {
  width: 100%;
  min-height: calc(100vh - 80px);
  background-color: #0b0e14;
  color: #e8eaed;
  padding: 24px 28px 60px;
  opacity: 0;
  transition: opacity 0.35s ease-out;
}
.terminal-page-wrapper.is-ready {
  opacity: 1;
}
.av-app.shell {
  max-width: 100%;
  margin: 0 auto;
  padding: 0;
}
</style>
