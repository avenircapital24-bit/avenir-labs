<script setup>
import '@/terminal/grafik/indikator-lanjut.mjs';   // dibaca mesin Terminal dan dialog Indikator, jadi harus dimuat sebelum keduanya
import { ref, onMounted, onUnmounted } from 'vue';
import { Head, usePage } from '@inertiajs/vue3';
import { mulaiBintang } from './Partials/Teknikal/pakaiBintang';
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
import TabRisetArtikel from './Partials/TabRisetArtikel.vue';
import TabProfile from './Partials/TabProfile.vue';
import { ambilTeks } from '@/Composables/ambilData.mjs';
import { ALAMAT_DATA, ALAMAT_MESIN, muatBerkas, unduhDuluan } from '@/terminal/muat-berkas.mjs';
import { satuan, satuanMiliar, TINGKAT_KMBT } from '@/terminal/satuan.mjs';
import { susunArus, jenisRingkasan } from '@/terminal/arus-laba-rugi.mjs';

const props = defineProps({
  symbol: { type: String, default: '' },
  bare: { type: Boolean, default: false },
});

mulaiBintang(usePage().props.auth?.user?.id ?? null);   // favorit grafik milik akun

if (typeof window !== 'undefined') {
  // mesin Terminal dimuat sebagai skrip biasa, jadi tidak bisa mengimpor sendiri
  window['avenirSatuan'] = { satuan, satuanMiliar, TINGKAT_KMBT };
  window['avenirArus'] = { susunArus, jenisRingkasan };
  window['avenirAmbilTeks'] = ambilTeks;
  if (props.symbol) {
    window['__INITIAL_SYMBOL__'] = props.symbol.toUpperCase().trim();
  } else {
    window['__INITIAL_SYMBOL__'] = null;
  }
}

const isTerminalLoading = ref(true);
const isTabLoading = ref(false);
const activeTabName = ref('');
const loadProgress = ref(15);
const loadError = ref(null);
const dataWarning = ref(null);
/** { code, teks } kalau data utama emiten yang dipilih tetap gagal dimuat sesudah beberapa kali dicoba. */
const gagalMuat = ref(null);
const saatGagal = e => { gagalMuat.value = e.detail; };
const cobaLagi = () => { gagalMuat.value = null; window['muatUlangEmiten']?.(); };
const loaderSubtitle = ref('Menyiapkan 9 Modul Analisis, Engine Grafik, & Master Dataset Emiten');

const tabNameMap = {
  financial: 'Fundamental',
  fs: 'Finansial',
  risk: 'Technical & Risk',
  trx: 'Transaksi',
  pola: 'Pola',
  algo: 'Algo',
  quant: 'Quant',
  flow: 'Flow',
  content: 'Riset & Artikel',
  profile: 'Profile'
};

let progressInterval = null;
let bootedListener = null;
let maxTimeoutTimer = null;
let tabSwitchingListener = null;
let tabSwitchedListener = null;

function reloadTerminal() {
    window.location.reload();
}

function verifyDataLoaded() {
    return (
        typeof window['bootTerminal'] === 'function' &&
        (
            (typeof window.EMLIST !== 'undefined' && Array.isArray(window.EMLIST) && window.EMLIST.length > 0) ||
            (typeof window.__TERMINAL_DB !== 'undefined' && window.__TERMINAL_DB && Array.isArray(window.__TERMINAL_DB.iss) && window.__TERMINAL_DB.iss.length > 0)
        )
    );
}

function markComplete(timer) {
    if (timer) clearTimeout(timer);
    loadProgress.value = 100;
    if (progressInterval) clearInterval(progressInterval);
    setTimeout(() => {
        isTerminalLoading.value = false;
        if (!verifyDataLoaded()) {
            dataWarning.value = 'Dataset emiten belum fully ready. Silakan klik Muat Ulang jika data belum lengkap.';
        } else {
            dataWarning.value = null;
        }
    }, 300);
}

onMounted(() => {
    progressInterval = setInterval(() => {
        if (loadProgress.value < 90) {
            loadProgress.value += Math.min(10, (90 - loadProgress.value) * 0.2);
        }
    }, 150);

    bootedListener = () => {
        markComplete(maxTimeoutTimer);
    };
    window.addEventListener('terminal-booted', bootedListener, { once: true });

    tabSwitchingListener = (e) => {
        const v = e.detail?.view || '';
        activeTabName.value = tabNameMap[v] || v || 'Modul';
        isTabLoading.value = true;
    };
    tabSwitchedListener = () => {
        setTimeout(() => {
            isTabLoading.value = false;
        }, 200);
    };
    window.addEventListener('terminal-tab-switching', tabSwitchingListener);
    window.addEventListener('terminal-tab-switched', tabSwitchedListener);

    window.addEventListener('terminal-data-gagal', saatGagal);
    const emitenSwitchingListener = (e) => {
        gagalMuat.value = null;
        const code = e.detail?.code || '';
        activeTabName.value = `Emiten ${code}`;
        isTabLoading.value = true;
    };
    const emitenSwitchedListener = () => {
        setTimeout(() => {
            isTabLoading.value = false;
        }, 300);
    };
    window.addEventListener('emiten-switching', emitenSwitchingListener);
    window.addEventListener('emiten-switched', emitenSwitchedListener);

    maxTimeoutTimer = setTimeout(() => {
        if (isTerminalLoading.value) {
            if (verifyDataLoaded()) {
                markComplete();
            } else {
                loadError.value = 'Proses mengunduh dataset emiten memakan waktu lebih lama dari biasanya. Pastikan koneksi internet Anda stabil.';
            }
        }
    }, 120000);

    // Force purge stale in-memory datasets on every mount
    try {
        if (window.__TERMINAL_DB) delete window.__TERMINAL_DB;
        window.__LOADED_TICKERS = {};   // datanya baru saja dibuang, jadi tiap emiten diambil lagi
        const oldDataScript = document.getElementById('avenir-terminal-data-script');
        if (oldDataScript) oldDataScript.remove();
    } catch (e) {}

    // Keduanya mulai diunduh sekarang, bersamaan dengan pustaka grafik di bawah, lalu dijalankan berurutan di initTerminalApp.
    const versiData = Date.now();
    unduhDuluan(document, versiData);

    const cssLink = document.getElementById('avenir-terminal-css') || document.createElement('link');
    cssLink.rel = 'stylesheet';
    cssLink.href = '/css/avenir-terminal.css?v=' + Date.now();
    cssLink.id = 'avenir-terminal-css';
    if (!cssLink.parentNode) {
        document.head.appendChild(cssLink);
    }
    // Lapisan tata letak: harus sesudah avenir-terminal.css
    const cssRapi = document.getElementById('avenir-terminal-rapi-css') || document.createElement('link');
    cssRapi.rel = 'stylesheet';
    cssRapi.href = '/css/avenir-terminal-rapi.css?v=' + Date.now();
    cssRapi.id = 'avenir-terminal-rapi-css';
    document.head.appendChild(cssRapi);
    if (!document.getElementById('select2-css')) {
        const s2Css = document.createElement('link');
        s2Css.rel = 'stylesheet';
        s2Css.href = 'https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css';
        s2Css.id = 'select2-css';
        document.head.appendChild(s2Css);
    }

    const loadScriptWithFallback = (urls, id) => {
        const urlArray = Array.isArray(urls) ? urls : [urls];
        return new Promise((resolve, reject) => {
            const existing = document.getElementById(id);
            if (existing) {
                if (existing.getAttribute('data-loaded') === 'true' || (id === 'jquery-script' && window.jQuery) || (id === 'chartjs-script' && window.Chart)) {
                    return resolve();
                }
            }

            let attemptIndex = 0;
            const tryNext = () => {
                if (attemptIndex >= urlArray.length) {
                    return reject(new Error('Failed to load ' + id + ' from all sources'));
                }
                const currentUrl = urlArray[attemptIndex++];
                const prev = document.getElementById(id);
                if (prev) prev.remove();

                const s = document.createElement('script');
                s.src = currentUrl;
                s.id = id;
                s.onload = () => {
                    s.setAttribute('data-loaded', 'true');
                    resolve();
                };
                s.onerror = () => {
                    s.remove();
                    tryNext();
                };
                document.head.appendChild(s);
            };
            tryNext();
        });
    };

    // Load jQuery first (with cdnjs & jsdelivr fallbacks)
    loadScriptWithFallback([
        'https://code.jquery.com/jquery-3.7.1.min.js',
        'https://cdnjs.cloudflare.com/ajax/libs/jquery/3.7.1/jquery.min.js',
        'https://cdn.jsdelivr.net/npm/jquery@3.7.1/dist/jquery.min.js'
    ], 'jquery-script')
        .then(() => Promise.all([
            loadScriptWithFallback([
                'https://cdnjs.cloudflare.com/ajax/libs/select2/4.0.13/js/select2.min.js',
                'https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js',
                'https://unpkg.com/select2@4.0.13/dist/js/select2.min.js'
            ], 'select2-js').catch(() => {}),
            loadScriptWithFallback([
                '/js/chart.umd.min.js?v=20260905',
                'https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.5.0/chart.umd.min.js',
                'https://cdn.jsdelivr.net/npm/chart.js@4.5.0/dist/chart.umd.min.js',
                'https://unpkg.com/chart.js@4.5.0/dist/chart.umd.js'
            ], 'chartjs-script')
            .then(() => loadScriptWithFallback([
                'https://cdnjs.cloudflare.com/ajax/libs/hammer.js/2.0.8/hammer.min.js'
            ], 'hammerjs-script'))
            .then(() => loadScriptWithFallback([
                'https://cdnjs.cloudflare.com/ajax/libs/chartjs-plugin-zoom/2.0.1/chartjs-plugin-zoom.min.js'
            ], 'chartjs-zoom-script'))
            .catch(() => {})
        ]))
        .then(() => {
            initTerminalApp(loadScriptWithFallback, versiData);
        })
        .catch((err) => {
            console.warn('Script loading error:', err);
            if (window.jQuery || typeof window['bootTerminal'] === 'function') {
                initTerminalApp(loadScriptWithFallback, versiData);
            } else {
                loadError.value = 'Gagal mengunduh library dependency Terminal (jQuery/Select2/Chart.js). Periksa koneksi internet atau adblocker Anda.';
            }
        });
});

onUnmounted(() => {
    if (typeof window !== 'undefined') {
        window.__TERMINAL_BOOTED__ = false;
    }
    window.removeEventListener('terminal-data-gagal', saatGagal);
    if (progressInterval) clearInterval(progressInterval);
    if (maxTimeoutTimer) clearTimeout(maxTimeoutTimer);
    if (bootedListener) window.removeEventListener('terminal-booted', bootedListener);
    if (tabSwitchingListener) window.removeEventListener('terminal-tab-switching', tabSwitchingListener);
    if (tabSwitchedListener) window.removeEventListener('terminal-tab-switched', tabSwitchedListener);
    const cssLink = document.getElementById('avenir-terminal-css');
    if (cssLink) cssLink.remove();
    document.getElementById('avenir-terminal-rapi-css')?.remove();
    ['flPeriodModalWrap', 'flBrokerModalWrap', 'avIndModal', 'avIndGearPop'].forEach(id => {
        const el = document.getElementById(id);
        if (el) el.remove();
    });
    document.body.classList.remove('fx-lock');
});

function initTerminalApp(loadScriptFn, versiData) {
    requestAnimationFrame(() => {
        loaderSubtitle.value = 'Menyiapkan Master Dataset Emiten BEI & Engine Grafik...';
        
        const fetchScript = loadScriptFn || ((src, id) => new Promise((resolve, reject) => {
            const s = document.createElement('script');
            s.src = src;
            s.id = id;
            s.onload = resolve;
            s.onerror = reject;
            document.head.appendChild(s);
        }));

        const vCache = Date.now();
        muatBerkas(fetchScript, `${ALAMAT_DATA}?v=${versiData}`, 'avenir-terminal-data-script')
            .then(() => muatBerkas(fetchScript, ALAMAT_MESIN, 'avenir-terminal-engine-script'))
            .then(() => fetchScript(`/js/avenir-indicators.js?v=${vCache}`, 'avenir-indicators-script').catch(() => null))
            .then(() => {
                setTimeout(() => {
                    if (typeof window['bootTerminal'] === 'function') {
                        window['bootTerminal']();
                    }
                    markComplete(maxTimeoutTimer);
                }, 50);
            })
            .catch(() => {
                loadError.value = 'Data Terminal gagal dimuat setelah beberapa kali dicoba. Cek koneksi internet, lalu coba lagi.';
            });
    });
}
</script>

<template>
  <Head title="Avenir Terminal" />

  <component :is="bare ? 'div' : AppLayout">
    <!-- Professional Full-Screen App Loader -->
    <AppLoader 
      :show="isTerminalLoading" 
      logo-bulat
      title="Memuat Avenir Terminal..."
      :subtitle="loaderSubtitle"
      :progress="loadProgress"
      :error="loadError"
      @retry="reloadTerminal"
    />

    <div class="terminal-page-wrapper" :class="{ 'is-ready': !isTerminalLoading }">
      <div class="av-app shell">
        <!-- Incomplete Data Warning Banner if dataset didn't fully finish -->
        <div v-if="dataWarning" class="p-3 mb-4 bg-amber-500/10 border border-amber-500/30 rounded-none flex items-center justify-between text-xs text-amber-300 shadow-lg">
          <div class="flex items-center gap-2">
            <span class="text-base">⚠️</span>
            <span>{{ dataWarning }}</span>
          </div>
          <button @click="reloadTerminal" class="px-3.5 py-1.5 bg-amber-500/20 hover:bg-amber-500/30 text-amber-200 border border-amber-500/40 rounded-none text-xs font-bold transition-all cursor-pointer">
            🔄 Muat Ulang Data
          </button>
        </div>

        <div class="terminal-header-wrapper">
            <!-- Modular Header Component -->
            <TerminalHeader />
            <div v-show="false" :key="activeTabName"></div>
        </div>
        <!-- Modular Tab Components -->
        <div class="page relative min-h-[400px]">
          <!-- Inline Tab Loading Spinner Overlay -->
          <Transition name="fade">
            <div v-if="isTabLoading" class="tr-muat" role="status">
              <div>
                <svg class="animate-spin w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                  <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                  <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                </svg>
                <span>Memuat {{ activeTabName }}…</span>
              </div>
            </div>
          </Transition>

          <div v-if="gagalMuat" class="tr-muat tr-gagal" role="alert">
            <div>
              <p><b>Data {{ gagalMuat.code }} belum bisa dimuat</b>{{ gagalMuat.teks }}</p>
              <button type="button" @click="cobaLagi">Coba Lagi</button>
            </div>
          </div>

          <TabFundamental />
          <TabFs />
          <TabTechnicalRisk />
          <TabTransaksi />
          <TabPola />
          <TabAlgo />
          <TabQuant />
          <TabFlow />
          <TabRisetArtikel />
          <TabProfile />
        </div>
      </div>
    </div>
  </component>
</template>

<style scoped>
.terminal-page-wrapper {
  width: 100%;
  min-height: calc(100vh - 80px);
  background: var(--terminal-shell-bg, var(--bg));
  background-color: var(--bg);
  color: var(--text);
  /* padding: 24px 24px 60px; */
  opacity: 0;
  transition: opacity 0.35s ease-out;
}
.terminal-page-wrapper.is-ready {
  opacity: 1;
}
.av-app.shell {
  max-width: 100%;
  margin: 0 auto;
  padding: 12px 23px;
}
@media (min-width: 860px) {
  .av-app.shell {
    padding-left: calc(var(--terminal-nav-w, 186px) + var(--terminal-nav-gap, 24px));
  }
}
@media (max-width: 767px) {
  .terminal-header-wrapper {
    display: contents;
  }
  .terminal-page-wrapper {
    padding: 10px 10px 40px !important;
  }
}
</style>
