<!-- 
  Watchlist/Index.vue
  Halaman Utama Fitur Watchlist Screener 1:1 Avenir-Watchlist-8.html
-->
<template>
    <Head v-if="!bare" title="Watchlist Screener BEI" />
    <Head v-if="!bare">
        <meta name="description" content="Screener harian saham Bursa Efek Indonesia (BEI) berbasis 29 strategi teknikal dan fundamental laporan keuangan kuartalan oleh Avenir Research." />
    </Head>

    <component
        :is="bare ? 'div' : AppLayout"
        :title="bare ? undefined : 'Watchlist Screener Harian BEI · Avenir Research'"
    >
        <div class="page-container">
            <!-- Header Section -->
            <WatchlistHeader 
                :trade-date="selectedDate || watchlist?.trade_date" 
                :next-session="watchlist?.next_session"
                :days="watchlist?.days || []"
                :selected-date="selectedDate || watchlist?.trade_date"
                @change-date="handleChangeDate"
                @share="handleShare"
                @print="handlePrint"
            />

            <div class="wrap">
                <!-- Mode Switcher Tabs: Trading, Investing, AI Screener, Avenir Picks -->
                <div class="tabs" id="mode">
                    <button :class="{ on: currentMode === 'trading' }" @click="switchMode('trading')">Trading</button>
                    <button :class="{ on: currentMode === 'investing' }" @click="switchMode('investing')">Investing</button>
                    <button :class="{ on: currentMode === 'ai' }" @click="switchMode('ai')">
                        AI Screener <span class="ai-new">NEW</span>
                    </button>
                    <button :class="{ on: currentMode === 'picks' }" @click="switchMode('picks')">
                        Avenir Picks <span class="ai-new">NEW</span>
                    </button>
                    <button :class="{ on: currentMode === 'tesis' }" @click="switchMode('tesis')">
                        Tesis &amp; Forecast <span class="ai-new">{{ tesisComingSoon ? 'SOON' : 'NEW' }}</span>
                    </button>
                </div>

                <!-- AI Screener & Avenir Picks Skeleton Loader (1:1 gaya Terminal) -->
                <div v-if="(currentMode === 'ai' || currentMode === 'picks' || (currentMode === 'tesis' && !tesisComingSoon)) && (aiPicksLoading || (!aiPicksData && !aiPicksError))" class="wl-skel-wrap">
                    <div class="wl-skel-panel">
                        <div class="wl-skel-head">
                            <div class="wl-skel-head-left">
                                <span class="wl-skel-sq"></span>
                                <span class="wl-skel-bar wl-skel-title"></span>
                            </div>
                            <span class="wl-skel-bar wl-skel-pill"></span>
                        </div>
                        <div class="wl-skel-stats">
                            <div v-for="n in 4" :key="n" class="wl-skel-stat">
                                <span class="wl-skel-bar wl-skel-k"></span>
                                <span class="wl-skel-bar wl-skel-v"></span>
                            </div>
                        </div>
                    </div>

                    <div class="wl-skel-panel">
                        <div class="wl-skel-head">
                            <span class="wl-skel-bar wl-skel-sub"></span>
                            <span class="wl-skel-bar wl-skel-pill-sm"></span>
                        </div>
                        <div class="wl-skel-body">
                            <span class="spin"></span>
                            <span>{{ currentMode === 'picks' ? 'Menyiapkan Kinerja Portofolio & Benchmark…' : 'Menyiapkan Mesin AI Screener…' }}</span>
                        </div>
                    </div>

                    <div class="wl-skel-panel">
                        <div class="wl-skel-head">
                            <span class="wl-skel-bar wl-skel-sub"></span>
                            <span class="wl-skel-bar wl-skel-pill-sm"></span>
                        </div>
                        <div class="wl-skel-body">
                            <span class="spin"></span>
                            <span>{{ currentMode === 'picks' ? 'Menyiapkan Trading Plan & Jurnal…' : 'Menyiapkan Daftar Kandidat & Probabilitas…' }}</span>
                        </div>
                    </div>
                </div>
                <div v-else-if="(currentMode === 'ai' || currentMode === 'picks' || (currentMode === 'tesis' && !tesisComingSoon)) && aiPicksError" class="ai-picks-error">
                    <p>{{ aiPicksError }}</p>
                    <button type="button" class="retry-btn" @click="loadAiPicksData(true)">Coba lagi</button>
                </div>

                <WatchlistAiScreener
                    v-if="mountedTabs.ai && aiPicksData"
                    v-show="currentMode === 'ai'"
                    :uni="aiPicksData.uni"
                    :screen-data="aiPicksData.screenData"
                />

                <WatchlistPicks
                    v-if="mountedTabs.picks && aiPicksData"
                    v-show="currentMode === 'picks'"
                    :uni="aiPicksData.uni"
                    :benchmarks="aiPicksData.benchmarks"
                    :investing-index="aiPicksData.investingIndex"
                />

                <WatchlistTesisForecast
                    v-if="mountedTabs.tesis && (tesisComingSoon || aiPicksData)"
                    v-show="currentMode === 'tesis'"
                    :uni="aiPicksData?.uni || { days: [], e: {} }"
                    :benchmarks="aiPicksData?.benchmarks || { ihsg: { d: [], c: [] }, lq45: { d: [], c: [] } }"
                    :coming-soon="tesisComingSoon"
                    :selected-date="selectedDate || watchlist?.trade_date || ''"
                />

                <template v-if="currentMode === 'trading' || currentMode === 'investing'">

                <!-- Historical Archive Notice Banner -->
                <div v-if="isHistoricalDate" class="arsip">
                    <b>Anda sedang melihat daftar lampau.</b> Hasil sesudahnya sudah diketahui dan ditampilkan apa adanya. 
                    Pada sesi berikutnya, <b>{{ watchlist?.advancing_count || 12 }} dari {{ watchlist?.screened_count || 24 }}</b> saham tersaring ditutup menguat ({{ Math.round(100 * (watchlist?.advancing_count || 12) / (watchlist?.screened_count || 24)) }}%), 
                    sedangkan dari kelompok konsensus <b>2 dari 3</b> (67%). Dua kolom terakhir pada tiap tabel menunjukkan hasil sesi berikutnya dan hasil sampai penutupan terakhir.
                </div>

                <!-- Hero Section Stats -->
                <WatchlistHero 
                    :mode="currentMode"
                    :universe-size="watchlist?.universe_size"
                    :screened-count="watchlist?.screened_count"
                    :advancing-count="watchlist?.advancing_count"
                    :sections="watchlist?.sections || []"
                    :fundamental-sections="watchlist?.fundamental_sections || []"
                />

                <!-- Top Confirmations Consensus Grid & Portfolio Simulation Card -->
                <WatchlistConsensus 
                    :mode="currentMode"
                    :consensus="watchlist?.consensus || { active: [], removed: [] }"
                    :kinerja-data="watchlist?.kinerja_konsensus"
                    :sections="currentSectionsData"
                    :track-days="watchlist?.track_days || 41"
                    :is-historical="isHistoricalDate"
                    @select-stock="openStockModal"
                />

                <!-- Sticky Category Navigation -->
                <WatchlistSectionNav 
                    :mode="currentMode"
                    :sections="currentSectionsData"
                    v-model:active-section="activeSection"
                />

                <!-- Screeners Body List Grid -->
                <div class="body-list">
                    <div v-for="sec in filteredSections" :key="sec.id" class="secblock">
                        <div class="sechd">
                            <h2>{{ sec.name }}</h2>
                            <span :class="['badge-sec', 'b-' + (sec.badge || 'tunggu')]">{{ badgeText(sec.badge) }}</span>
                            <div class="s">{{ sec.subtitle }}</div>
                        </div>
                        <div class="grid">
                            <WatchlistScreenerCard 
                                v-for="sc in sec.screeners" 
                                :key="sc.id" 
                                :screener="sc"
                                :section-badge="sec.badge || 'tunggu'"
                                :mode="currentMode"
                                :track-from="watchlist?.track_from || '17 Jun 2026'"
                                :is-historical="isHistoricalDate"
                                @select-stock="openStockModal"
                            />
                        </div>
                    </div>

                    <div v-if="!filteredSections || filteredSections.length === 0" class="empty-list">
                        Tidak ada screener yang memenuhi kriteria pada kategori ini.
                    </div>
                </div>
                </template>
            </div>

            <!-- Footer Disclaimer -->
            <WatchlistFootnote :trade-date="selectedDate || watchlist?.trade_date" max-width="1560px" />

            <!-- Stock Detail Modal -->
            <WatchlistStockModal 
                :show="showModal"
                :loading="modalLoading"
                :stock-data="selectedStockData"
                @close="closeStockModal"
            />
        </div>
    </component>
</template>

<script setup>
import { ref, shallowRef, computed, onMounted } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import WatchlistHeader from './Components/WatchlistHeader.vue';
import WatchlistHero from './Components/WatchlistHero.vue';
import WatchlistConsensus from './Components/WatchlistConsensus.vue';
import WatchlistSectionNav from './Components/WatchlistSectionNav.vue';
import WatchlistScreenerCard from './Components/WatchlistScreenerCard.vue';
import WatchlistStockModal from './Components/WatchlistStockModal.vue';
import WatchlistFootnote from './Components/WatchlistFootnote.vue';
import WatchlistAiScreener from './Components/WatchlistAiScreener.vue';
import WatchlistPicks from './Components/WatchlistPicks.vue';
import WatchlistTesisForecast from './Components/WatchlistTesisForecast.vue';
import Swal from 'sweetalert2';

const props = defineProps({
    watchlist: {
        type: Object,
        default: () => ({}),
    },
    bare: { type: Boolean, default: false },
    tesisComingSoon: { type: Boolean, default: false },
});

const initialHash = typeof window !== 'undefined' ? window.location.hash : '';
const initialMode = initialHash === '#tesis-forecast'
    ? 'tesis'
    : initialHash === '#avenir-picks'
        ? 'picks'
        : initialHash === '#ai-screener'
            ? 'ai'
            : initialHash === '#investing'
                ? 'investing'
                : 'trading';

const currentMode = ref(initialMode);
const activeSection = ref('all');
const selectedDate = ref(props.watchlist?.trade_date || '');
const aiPicksData = shallowRef(null);
const aiPicksLoading = ref(false);
const aiPicksError = ref('');

async function loadAiPicksData(force = false) {
    if (aiPicksData.value && !force) return;
    if (aiPicksLoading.value) return;
    aiPicksLoading.value = true;
    aiPicksError.value = '';
    try {
        const ctrl = new AbortController();
        const timer = setTimeout(() => ctrl.abort(), 45000);
        const res = await fetch('/api/watchlist/ai-picks-data', {
            credentials: 'same-origin',
            headers: { Accept: 'application/json' },
            signal: ctrl.signal,
        });
        clearTimeout(timer);
        if (!res.ok) throw new Error(`HTTP ${res.status}`);
        const ct = res.headers.get('content-type') || '';
        if (!ct.includes('application/json')) {
            throw new Error('Respons server bukan JSON (sesi login mungkin berakhir, silakan muat ulang halaman).');
        }
        const json = await res.json();
        if (!json?.uni?.days?.length || !json?.screenData?.stocks?.length) {
            throw new Error('Dataset AI Screener & Avenir Picks belum tersedia.');
        }
        aiPicksData.value = json;
    } catch (err) {
        aiPicksError.value = `Gagal memuat dataset AI & Picks: ${err.message}`;
    } finally {
        aiPicksLoading.value = false;
    }
}

const latestDate = computed(() => {
    if (props.watchlist?.days && props.watchlist.days.length) {
        return props.watchlist.days[props.watchlist.days.length - 1];
    }
    return props.watchlist?.trade_date || '';
});

const isHistoricalDate = computed(() => {
    if (!selectedDate.value) return false;
    return selectedDate.value !== latestDate.value;
});

const handleChangeDate = (newDate) => {
    selectedDate.value = newDate;
    router.get('/desk-brief/watchlist', { date: newDate }, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
};

const mountedTabs = ref({ ai: initialMode === 'ai', picks: initialMode === 'picks', tesis: initialMode === 'tesis' });

const switchMode = (mode) => {
    currentMode.value = mode;
    activeSection.value = 'all';
    const hashMap = { trading: '#trading', investing: '#investing', ai: '#ai-screener', picks: '#avenir-picks', tesis: '#tesis-forecast' };
    try { history.replaceState(null, '', hashMap[mode] || '#trading'); } catch {}
    if (mode === 'ai' || mode === 'picks' || mode === 'tesis') {
        mountedTabs.value[mode] = true;
        if (mode !== 'tesis' || !props.tesisComingSoon) {
            loadAiPicksData();
        }
    }
};

onMounted(() => {
    const h = window.location.hash;
    if (h === '#tesis-forecast') switchMode('tesis');
    else if (h === '#ai-screener') switchMode('ai');
    else if (h === '#avenir-picks') switchMode('picks');
    else if (h === '#investing') switchMode('investing');
    else {
        // Prefetch JSON terbaru di background agar saat pindah ke AI Screener / Avenir Picks langsung siap
        setTimeout(() => {
            if (!aiPicksData.value && !aiPicksLoading.value) loadAiPicksData();
        }, 350);
    }
});

const currentSectionsData = computed(() => {
    if (currentMode.value === 'investing') {
        return props.watchlist?.fundamental_sections || props.watchlist?.sections || [];
    }
    return props.watchlist?.sections || [];
});

const filteredSections = computed(() => {
    let list = currentSectionsData.value;
    if (activeSection.value !== 'all') {
        list = list.filter(sec => sec.id === activeSection.value);
    }
    return list;
});

const BADGE_TEXTS = { menarik: 'Layak Ditelusuri', tunggu: 'Pantau Dulu', hindari: 'Perlu Kehati-hatian' };
const badgeText = (badge) => BADGE_TEXTS[badge] || badge;

const showModal = ref(false);
const modalLoading = ref(false);
const selectedStockData = ref(null);

const openStockModal = async (symbol) => {
    showModal.value = true;
    modalLoading.value = true;
    selectedStockData.value = null;

    try {
        const response = await fetch(`/api/watchlist/stock/${symbol}?date=${selectedDate.value}`);
        if (response.ok) {
            const data = await response.json();
            selectedStockData.value = data;
        } else {
            Swal.fire({
                icon: 'error',
                title: 'Data Tidak Ditemukan',
                text: `Rincian saham ${symbol} tidak tersedia.`,
                confirmColor: '#2E9E55',
            });
            showModal.value = false;
        }
    } catch (err) {
        console.error('Failed to fetch stock detail:', err);
        showModal.value = false;
    } finally {
        modalLoading.value = false;
    }
};

const closeStockModal = () => {
    showModal.value = false;
};

const handleShare = () => {
    if (navigator.clipboard) {
        navigator.clipboard.writeText(window.location.href);
        Swal.fire({
            icon: 'success',
            title: 'Tautan Disalin!',
            text: 'Link Avenir Watchlist telah disalin ke clipboard.',
            timer: 2000,
            showConfirmButton: false,
        });
    }
};

const handlePrint = () => {
    window.print();
};
</script>

<style scoped>
.page-container {
    background: #0A0A0A;
    min-height: 100vh;
    color: #EAEAE7;
    font-family: var(--font-sans, system-ui, sans-serif);
    font-size: 14px;
    -webkit-font-smoothing: antialiased;
}
.wrap {
    padding: 18px 26px 30px;
    max-width: 1560px;
    margin: 0 auto;
}
.tabs {
    display: flex;
    gap: 8px;
    margin-bottom: 14px;
    flex-wrap: wrap;
}
.tabs button {
    background: #161616;
    border: 1px solid #2E2E2E;
    color: #B6B6B0;
    font-size: 13px;
    font-weight: 600;
    padding: 9px 22px;
    border-radius: 8px;
    cursor: pointer;
    transition: all 0.15s;
    white-space: nowrap;
}
.tabs button.on {
    background: rgba(70, 196, 110, 0.12);
    border-color: #2E9E55;
    color: #46C46E;
}
.ai-new {
    font-size: 9px;
    letter-spacing: 0.06em;
    border: 1px solid #376b47;
    color: #46C46E;
    border-radius: 4px;
    padding: 2px 5px;
    margin-left: 6px;
    vertical-align: middle;
}
.wl-skel-wrap {
    display: flex;
    flex-direction: column;
    gap: 14px;
    margin-top: 12px;
}
.wl-skel-panel {
    background: #081811;
    border: 1px solid #143625;
    padding: 16px;
}
.wl-skel-head {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 14px;
}
.wl-skel-head-left {
    display: flex;
    align-items: center;
    gap: 10px;
}
.wl-skel-sq {
    width: 18px;
    height: 18px;
    background: #103223;
    display: inline-block;
}
.wl-skel-bar {
    display: inline-block;
    background: #103223;
    animation: wlPulse 1.6s ease-in-out infinite;
}
.wl-skel-title { width: 180px; height: 14px; }
.wl-skel-sub { width: 150px; height: 12px; }
.wl-skel-pill { width: 96px; height: 14px; }
.wl-skel-pill-sm { width: 64px; height: 12px; }
.wl-skel-stats {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 12px;
}
.wl-skel-stat {
    background: #0a1f16;
    border: 1px solid #143625;
    padding: 12px 14px;
    display: flex;
    flex-direction: column;
    gap: 10px;
}
.wl-skel-k { width: 52px; height: 9px; }
.wl-skel-v { width: 92px; height: 14px; }
.wl-skel-body {
    height: 180px;
    background: #0a1f16;
    border: 1px solid #122d20;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 10px;
    color: #9bb8a8;
    font-size: 12.5px;
}
@keyframes wlPulse {
    0%, 100% { opacity: 0.65; }
    50% { opacity: 1; }
}
@media (max-width: 768px) {
    .wl-skel-stats {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}
.spin {
    width: 16px;
    height: 16px;
    border: 2px solid #2E2E2E;
    border-top-color: #46C46E;
    border-radius: 50%;
    animation: spin360 0.7s linear infinite;
}
@keyframes spin360 { to { transform: rotate(360deg); } }

.ap-lazy-container {
    max-width: 1460px;
    margin: 8px auto 0;
    padding: 28px;
    background: #121212;
    border: 1px solid #2E2E2E;
    border-radius: 18px;
}
.ap-lazy-skeleton {
    display: flex;
    flex-direction: column;
    gap: 20px;
}
.ap-lazy-head {
    display: flex;
    flex-direction: column;
    gap: 8px;
}
.ap-skel-title {
    width: 240px;
    height: 32px;
    background: #1c1c1c;
    border-radius: 6px;
    animation: apPulse 1.2s ease-in-out infinite;
}
.ap-skel-subtitle {
    width: 360px;
    height: 16px;
    background: #171717;
    border-radius: 4px;
    animation: apPulse 1.2s ease-in-out infinite;
}
.ap-lazy-cards {
    display: grid;
    grid-template-columns: repeat(5, 1fr);
    gap: 12px;
}
.ap-skel-card {
    height: 90px;
    background: #171717;
    border: 1px solid #242424;
    border-radius: 12px;
    animation: apPulse 1.2s ease-in-out infinite;
}
.ap-lazy-chart {
    height: 320px;
    background: #151515;
    border: 1px solid #262626;
    border-radius: 14px;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 12px;
    color: #8E8E88;
    font-size: 13.5px;
}
.ap-skel-spin {
    width: 24px;
    height: 24px;
    border: 2.5px solid #2A2A2A;
    border-top-color: #46C46E;
    border-radius: 50%;
    animation: spin360 0.75s linear infinite;
}
@keyframes apPulse {
    0%, 100% { opacity: 0.6; }
    50% { opacity: 0.25; }
}
@media (max-width: 900px) {
    .ap-lazy-cards { grid-template-columns: repeat(2, 1fr); }
}
.ai-picks-error {
    background: #2a1a17;
    border: 1px solid #614034;
    color: #f0a48f;
    padding: 20px;
    border-radius: 10px;
    text-align: center;
    margin: 20px 0;
}
.retry-btn {
    margin-top: 12px;
    background: #155d3e;
    color: #fff;
    border: 1px solid #2E9E55;
    border-radius: 7px;
    padding: 8px 16px;
    font-size: 12.5px;
    cursor: pointer;
}
.arsip {
    background: rgba(62, 168, 217, 0.12);
    border: 1px solid rgba(62, 85, 217, 0.32);
    color: rgb(62, 85, 217);
    font-size: 12px;
    line-height: 1.6;
    padding: 12px 16px;
    border-radius: 8px;
    margin-bottom: 16px;
}
.arsip b {
    color: #EAEAE7;
}
.sechd {
    display: flex;
    align-items: baseline;
    gap: 12px;
    margin: 26px 0 12px;
    flex-wrap: wrap;
}
.sechd h2 {
    font-size: 24px;
    font-weight: 700;
    letter-spacing: 0;
    color: #EAEAE7;
}
.sechd .s {
    font-size: 11.5px;
    color: #7C7C76;
}
.badge-sec {
    font-size: 8.5px;
    letter-spacing: .1em;
    text-transform: uppercase;
    font-weight: 700;
    padding: 3px 9px;
    border-radius: 4px;
    align-self: center;
}
.b-menarik { background: rgba(70, 196, 110, 0.12); color: #46C46E; }
.b-tunggu  { background: #1C1C1C; color: #7C7C76; }
.b-hindari { background: rgba(217, 155, 62, 0.12); color: #D99B3E; }
.grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(430px, 1fr));
    gap: 14px;
}
.empty-list {
    text-align: center;
    padding: 40px 20px;
    color: #565651;
    font-size: 12.5px;
    border: 1px dashed #242424;
    border-radius: 8px;
    margin-top: 20px;
}
@media (max-width: 1000px) {
    .grid {
        grid-template-columns: 1fr;
    }
}
@media (max-width: 640px) {
    .wrap {
        padding-left: 14px;
        padding-right: 14px;
    }
}
</style>

<style>
html[data-theme='light'] .page-container {
    --watchlist-bg: #f4f6f4;
    --watchlist-surface: #ffffff;
    --watchlist-surface-alt: #f0f4f2;
    --watchlist-border: #cbd3cd;
    --watchlist-ink: #101411;
    --watchlist-secondary: #4a5450;
    --watchlist-muted: #78847f;
    --watchlist-green: #007a4d;
    --watchlist-green-soft: rgba(0, 122, 77, 0.12);
    --watchlist-red: #dc2626;
    --watchlist-amber: #b45309;
    --watchlist-amber-soft: rgba(217, 119, 6, 0.1);
    color-scheme: light;
    background: var(--watchlist-bg) !important;
    color: var(--watchlist-ink) !important;
}

html[data-theme='light'] section[aria-label='Watchlist Screener Harian'] {
    background: #f4f6f4 !important;
    border-color: #cbd3cd !important;
}

html[data-theme='light'] .page-container .kk-rules-box,
html[data-theme='light'] .page-container .kk-pos-card {
    background: var(--watchlist-surface-alt) !important;
    border-color: var(--watchlist-border) !important;
}

html[data-theme='light'] .page-container .kk-rules-title,
html[data-theme='light'] .page-container .kk-rule-item {
    color: var(--watchlist-secondary) !important;
}

html[data-theme='light'] .page-container .kk-rule-badge {
    color: var(--watchlist-green) !important;
}

html[data-theme='light'] .page-container .kk-pos-row {
    background: var(--watchlist-surface) !important;
}

html[data-theme='light'] .page-container .kk-pos-row .text-white,
html[data-theme='light'] .page-container .kk-pos-row .text-gray-400 {
    color: var(--watchlist-ink) !important;
}

html[data-theme='light'] .page-container .kk-pos-title.text-emerald-400 {
    color: var(--watchlist-green) !important;
}

html[data-theme='light'] .page-container .kk-pos-title.text-rose-400 {
    color: var(--watchlist-red) !important;
}

html[data-theme='light'] .page-container .phead,
html[data-theme='light'] .page-container .foot,
html[data-theme='light'] .page-container .secnav,
html[data-theme='light'] .page-container .tabs button,
html[data-theme='light'] .page-container .btn,
html[data-theme='light'] .page-container .dsel,
html[data-theme='light'] .page-container .konsnote,
html[data-theme='light'] .page-container .conf,
html[data-theme='light'] .page-container .mmet,
html[data-theme='light'] .page-container .mgrp,
html[data-theme='light'] .page-container .kk-sub-card,
html[data-theme='light'] .page-container .kk-main-card,
html[data-theme='light'] .page-container .kk-chart-box,
html[data-theme='light'] .page-container .kk-svg-wrapper,
html[data-theme='light'] .page-container .hs,
html[data-theme='light'] .page-container .card,
html[data-theme='light'] .page-container .kcard,
html[data-theme='light'] .page-container .kk-card-container,
html[data-theme='light'] .page-container .mbox,
html[data-theme='light'] .page-container .mprice,
html[data-theme='light'] .page-container .kk-header {
    background-color: var(--watchlist-surface) !important;
    border-color: var(--watchlist-border) !important;
}

html[data-theme='light'] .page-container .secnav button {
    background: var(--watchlist-surface) !important;
    border-color: var(--watchlist-border) !important;
    color: var(--watchlist-secondary) !important;
}

html[data-theme='light'] .page-container .secnav button:hover {
    border-color: var(--watchlist-green) !important;
    color: var(--watchlist-green) !important;
}

html[data-theme='light'] .page-container .hero,
html[data-theme='light'] .page-container .tabs button,
html[data-theme='light'] .page-container .secnav,
html[data-theme='light'] .page-container .foot,
html[data-theme='light'] .page-container .kk-header,
html[data-theme='light'] .page-container .mhd,
html[data-theme='light'] .page-container .mfoot,
html[data-theme='light'] .page-container .tbl th,
html[data-theme='light'] .page-container .lvl,
html[data-theme='light'] .page-container .b-tunggu,
html[data-theme='light'] .page-container .p2 {
    background: var(--watchlist-surface-alt) !important;
    border-color: var(--watchlist-border) !important;
}

html[data-theme='light'] .page-container .ptitle,
html[data-theme='light'] .page-container .sechd h2,
html[data-theme='light'] .page-container .cname,
html[data-theme='light'] .page-container .tkr,
html[data-theme='light'] .page-container .kk-title,
html[data-theme='light'] .page-container .kk-chart-title,
html[data-theme='light'] .page-container .kk-card-label,
html[data-theme='light'] .page-container .kk-val-large,
html[data-theme='light'] .page-container .hs .v,
html[data-theme='light'] .page-container .tbl td,
html[data-theme='light'] .page-container .mmet .v,
html[data-theme='light'] .page-container .mtkr,
html[data-theme='light'] .page-container .mprice .p,
html[data-theme='light'] .page-container .kk-val-sub,
html[data-theme='light'] .page-container .sechd,
html[data-theme='light'] .page-container .kp .v {
    color: var(--watchlist-ink) !important;
}

html[data-theme='light'] .page-container .cd,
html[data-theme='light'] .page-container .cnt,
html[data-theme='light'] .page-container .mech,
html[data-theme='light'] .page-container .rec,
html[data-theme='light'] .page-container .sechd .s,
html[data-theme='light'] .page-container .lab,
html[data-theme='light'] .page-container .hmeta .k,
html[data-theme='light'] .page-container .hmeta .v,
html[data-theme='light'] .page-container .hs .k,
html[data-theme='light'] .page-container .hs .s,
html[data-theme='light'] .page-container .kn,
html[data-theme='light'] .page-container .kentry,
html[data-theme='light'] .page-container .konsnote,
html[data-theme='light'] .page-container .tbl th,
html[data-theme='light'] .page-container .mmet .k,
html[data-theme='light'] .page-container .mnm,
html[data-theme='light'] .page-container .kk-sub-label,
html[data-theme='light'] .page-container .kk-sub-desc,
html[data-theme='light'] .page-container .kk-card-footnote,
html[data-theme='light'] .page-container .kk-val-sub,
html[data-theme='light'] .page-container .foot,
html[data-theme='light'] .page-container .star,
html[data-theme='light'] .page-container .p2,
html[data-theme='light'] .page-container .empty-list {
    color: var(--watchlist-secondary) !important;
}

html[data-theme='light'] .page-container .konsnote b {
    color: var(--watchlist-ink) !important;
}

html[data-theme='light'] .page-container .tabs button,
html[data-theme='light'] .page-container .btn,
html[data-theme='light'] .page-container .dsel,
html[data-theme='light'] .page-container .secnav button,
html[data-theme='light'] .page-container .mmet,
html[data-theme='light'] .page-container .tbl,
html[data-theme='light'] .page-container .tbl th,
html[data-theme='light'] .page-container .tbl td,
html[data-theme='light'] .page-container .kk-sub-card,
html[data-theme='light'] .page-container .kk-main-card,
html[data-theme='light'] .page-container .card,
html[data-theme='light'] .page-container .kcard,
html[data-theme='light'] .page-container .kk-card-container,
html[data-theme='light'] .page-container .mbox,
html[data-theme='light'] .page-container .foot,
html[data-theme='light'] .page-container .mprice,
html[data-theme='light'] .page-container .mgrp,
html[data-theme='light'] .page-container .lvl {
    border-color: var(--watchlist-border) !important;
}

html[data-theme='light'] .page-container .tabs button,
html[data-theme='light'] .page-container .btn,
html[data-theme='light'] .page-container .dsel,
html[data-theme='light'] .page-container .secnav button {
    color: var(--watchlist-ink) !important;
}

html[data-theme='light'] .page-container .tabs button.on,
html[data-theme='light'] .page-container .btn.green,
html[data-theme='light'] .page-container .secnav button.on {
    background: var(--watchlist-green-soft) !important;
    border-color: var(--watchlist-green) !important;
    color: var(--watchlist-green) !important;
}

html[data-theme='light'] .page-container .up,
html[data-theme='light'] .page-container .p1,
html[data-theme='light'] .page-container .b-menarik,
html[data-theme='light'] .page-container .conf.hi,
html[data-theme='light'] .page-container .lv-ok {
    color: var(--watchlist-green) !important;
}

html[data-theme='light'] .page-container .conf.hi {
    background: var(--watchlist-green-soft) !important;
}

html[data-theme='light'] .page-container .dn,
html[data-theme='light'] .page-container .p3,
html[data-theme='light'] .page-container .b-hindari,
html[data-theme='light'] .page-container .conf.neg,
html[data-theme='light'] .page-container .lv-far {
    color: var(--watchlist-red) !important;
}

html[data-theme='light'] .page-container .conf.neg {
    background: rgba(220, 38, 38, 0.1) !important;
}

html[data-theme='light'] .page-container .amber,
html[data-theme='light'] .page-container .b-tunggu,
html[data-theme='light'] .page-container .lv-mid {
    color: var(--watchlist-amber) !important;
}

html[data-theme='light'] .page-container .b-tunggu {
    background: var(--watchlist-amber-soft) !important;
}

html[data-theme='light'] .page-container .lv {
    color: var(--watchlist-ink) !important;
}

html[data-theme='light'] .page-container .lvtag.lv-mid {
    background: var(--watchlist-amber-soft) !important;
    border-color: rgba(180, 83, 9, 0.3) !important;
    color: var(--watchlist-amber) !important;
}

html[data-theme='light'] .page-container .lvnote {
    color: var(--watchlist-secondary) !important;
}

html[data-theme='light'] .page-container .ks-chip.tier-1 {
    background: var(--watchlist-green-soft) !important;
    border-color: var(--watchlist-green) !important;
    color: var(--watchlist-green) !important;
}

html[data-theme='light'] .page-container .ks-chip.tier-2,
html[data-theme='light'] .page-container .mchip,
html[data-theme='light'] .page-container .mchip.c2 {
    background: var(--watchlist-surface-alt) !important;
    border-color: var(--watchlist-border) !important;
    color: var(--watchlist-secondary) !important;
}

html[data-theme='light'] .page-container .ks-chip.tier-3,
html[data-theme='light'] .page-container .mchip.c3 {
    background: var(--watchlist-amber-soft) !important;
    border-color: rgba(180, 83, 9, 0.3) !important;
    color: var(--watchlist-amber) !important;
}

html[data-theme='light'] .page-container .mchip.c1 {
    background: var(--watchlist-green-soft) !important;
    border-color: var(--watchlist-green) !important;
    color: var(--watchlist-green) !important;
}

html[data-theme='light'] .page-container .mchip i {
    color: var(--watchlist-secondary) !important;
}

html[data-theme='light'] .page-container .mmets {
    background: var(--watchlist-border) !important;
    border-color: var(--watchlist-border) !important;
}

html[data-theme='light'] .page-container .arsip {
    background: rgba(37, 99, 235, 0.08) !important;
    border-color: rgba(37, 99, 235, 0.24) !important;
    color: #1d4ed8 !important;
}

html[data-theme='light'] .page-container .arsip b {
    color: #1e3a8a !important;
}

html[data-theme='light'] .page-container input,
html[data-theme='light'] .page-container select {
    background-color: var(--watchlist-surface) !important;
    border-color: var(--watchlist-border) !important;
    color: var(--watchlist-ink) !important;
}

html[data-theme='light'] .page-container .modal {
    background: rgba(16, 20, 17, 0.45) !important;
}
</style>
