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
        <div class="page-container watchlist-page">
            <!-- Header Section -->
            <WatchlistHeader 
                :trade-date="selectedDate"
                :next-session="dateLoading ? '' : watchlist?.next_session"
                :days="watchlist?.days || []"
                :selected-date="pendingDate || selectedDate"
                :loading="dateLoading"
                @change-date="handleChangeDate"
                @share="handleShare"
                @print="handlePrint"
            />

            <div class="wrap">
                <!-- Mode Switcher Tabs Trading vs Investing -->
                <div class="tabs" id="mode">
                    <button :class="{ on: currentMode === 'trading' }" @click="switchMode('trading')">Trading</button>
                    <button :class="{ on: currentMode === 'investing' }" @click="switchMode('investing')">Investing</button>
                </div>

                <div v-if="dateLoading" class="arsip" role="status">Memuat Watchlist {{ pendingDate }}…</div>
                <div v-else-if="dateError" class="arsip" role="alert">{{ dateError }}</div>
                <div v-if="!dateLoading && watchlist?.status === 'unavailable'" class="arsip" role="status">
                    Data Watchlist{{ selectedDate ? ` tanggal ${selectedDate}` : '' }} belum tersedia.
                </div>
                <div v-else-if="!dateLoading && currentMode === 'investing' && !currentSectionsData.length" class="arsip" role="status">
                    Data Investing tanggal {{ selectedDate }} belum tersedia.
                </div>
                <template v-else-if="!dateLoading">
                <!-- Historical Archive Notice Banner -->
                <div v-if="isHistoricalDate" class="arsip">
                    <b>Anda sedang melihat daftar lampau.</b> Dua kolom terakhir pada tiap tabel menunjukkan hasil sesi berikutnya dan hasil sampai penutupan terakhir jika tersedia.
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
            <WatchlistFootnote v-if="!dateLoading && watchlist?.status !== 'unavailable'" :trade-date="selectedDate" max-width="1440px" />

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
import { ref, computed } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import WatchlistHeader from './Components/WatchlistHeader.vue';
import WatchlistHero from './Components/WatchlistHero.vue';
import WatchlistConsensus from './Components/WatchlistConsensus.vue';
import WatchlistSectionNav from './Components/WatchlistSectionNav.vue';
import WatchlistScreenerCard from './Components/WatchlistScreenerCard.vue';
import WatchlistStockModal from './Components/WatchlistStockModal.vue';
import WatchlistFootnote from './Components/WatchlistFootnote.vue';
import Swal from 'sweetalert2';

const props = defineProps({
    watchlist: {
        type: Object,
        default: () => ({}),
    },
    bare: { type: Boolean, default: false },
});

const currentMode = ref('trading');
const activeSection = ref('all');
const selectedDate = computed(() => props.watchlist?.trade_date || '');
const pendingDate = ref('');
const dateLoading = computed(() => pendingDate.value !== '');
const dateError = ref('');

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
    if (dateLoading.value || newDate === selectedDate.value) return;
    pendingDate.value = newDate;
    dateError.value = '';
    closeStockModal();
    let loaded = false;
    router.get('/desk-brief/watchlist', { date: newDate }, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
        onSuccess: (page) => {
            loaded = page.props.watchlist?.trade_date === newDate;
            activeSection.value = 'all';
        },
        onFinish: () => {
            if (!loaded) dateError.value = `Gagal memuat Watchlist ${newDate}. Silakan coba lagi.`;
            pendingDate.value = '';
        },
    });
};

const switchMode = (mode) => {
    currentMode.value = mode;
    activeSection.value = 'all';
};

const currentSectionsData = computed(() => {
    if (currentMode.value === 'investing') {
        return props.watchlist?.fundamental_sections || [];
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
    const date = selectedDate.value;
    showModal.value = true;
    modalLoading.value = true;
    selectedStockData.value = null;

    try {
        const response = await fetch(`/api/watchlist/stock/${symbol}?date=${date}`);
        if (response.ok) {
            const data = await response.json();
            if (dateLoading.value || selectedDate.value !== date || data.trade_date !== date) return;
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
    --bg: #08110D;
    --bg2: #0D1913;
    --card: var(--bg);
    --card2: #1C3327;
    --inset: #0E1B15;
    --line: #263F32;
    --line2: #2B4739;
    --line3: #355646;
    --ink: #ECF3EE;
    --ink2: #B4C8BC;
    --muted: #97AEA1;
    --faint: #677A70;
    --green: #34D399;
    --green2: #2BBF7E;
    --greensoft: rgba(52, 211, 153, 0.14);
    --red: #F87171;
    --amber: #FBBF24;
    --gold: #C9A227;
    --blue: #4EA8C9;
    --surface-control: var(--bg2);
    --surface-selected: #1C3327;
    background: var(--bg);
    min-height: 100vh;
    color: var(--ink);
    font-family: var(--font-sans, 'Inter', system-ui, sans-serif);
    font-size: 13px;
    -webkit-font-smoothing: antialiased;
}
.wrap {
    padding: 18px 16px 30px;
    max-width: 1440px;
    margin: 0 auto;
}
.tabs {
    display: flex;
    gap: 8px;
    margin-bottom: 14px;
}
.tabs button {
    background: var(--surface-control);
    border: 1px solid var(--line2);
    color: var(--ink2);
    font-size: 13px;
    font-weight: 600;
    padding: 9px 22px;
    border-radius: 4px;
    cursor: pointer;
    transition: all 0.15s;
}
.tabs button.on {
    background: var(--greensoft);
    border-color: var(--green2);
    color: var(--green);
}
.arsip {
    background: rgba(78, 168, 201, 0.12);
    border: 1px solid rgba(78, 168, 201, 0.32);
    color: var(--blue);
    font-size: 12px;
    line-height: 1.6;
    padding: 12px 16px;
    border-radius: 4px;
    margin-bottom: 16px;
}
.arsip b {
    color: var(--ink);
}
.sechd {
    display: flex;
    align-items: baseline;
    gap: 12px;
    margin: 26px 0 12px;
    flex-wrap: wrap;
}
.sechd h2 {
    font-size: 20px;
    font-weight: 700;
    letter-spacing: -0.01em;
    color: var(--ink);
}
.sechd .s {
    font-size: 11.5px;
    color: var(--muted);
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
.b-menarik { background: var(--greensoft); color: var(--green); }
.b-tunggu  { background: var(--surface-control); color: var(--muted); }
.b-hindari { background: rgba(233, 180, 76, 0.12); color: var(--amber); }
.grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(430px, 1fr));
    gap: 14px;
}
.empty-list {
    text-align: center;
    padding: 40px 20px;
    color: var(--faint);
    font-size: 12.5px;
    border: 1px dashed var(--line);
    border-radius: 4px;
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

/* Scrollbar tipis selaras Avenir Terminal */
.watchlist-page :deep(.scroll) {
    scrollbar-width: thin;
    scrollbar-color: color-mix(in srgb, var(--brand-accent, #5CD69C) 30%, transparent) transparent;
}
.watchlist-page :deep(.scroll::-webkit-scrollbar) {
    width: 5px;
    height: 5px;
}
.watchlist-page :deep(.scroll::-webkit-scrollbar-thumb) {
    background: color-mix(in srgb, var(--brand-accent, #5CD69C) 30%, transparent);
    border-radius: 4px !important;
}
.watchlist-page :deep(.scroll::-webkit-scrollbar-thumb:hover) {
    background: color-mix(in srgb, var(--brand-accent, #5CD69C) 50%, transparent);
}
.watchlist-page :deep(.scroll::-webkit-scrollbar-track) {
    background: transparent;
}

.watchlist-page :deep(*) {
    scrollbar-width: thin;
    scrollbar-color: #263F32 transparent;
}
.watchlist-page :deep(*::-webkit-scrollbar) {
    width: 7px;
    height: 7px;
}
.watchlist-page :deep(*::-webkit-scrollbar-thumb) {
    background: #263F32;
    border-radius: 4px;
}
.watchlist-page :deep(*::-webkit-scrollbar-thumb:hover) {
    background: var(--brand-accent, #5CD69C);
}
.watchlist-page :deep(*::-webkit-scrollbar-track) {
    background: transparent;
}
</style>

<style>
html[data-theme='light'] .page-container {
    --bg: #F5F8F6;
    --bg2: #FFFFFF;
    --card: #FFFFFF;
    --card2: #EDF3EF;
    --inset: #F0F5F2;
    --line: #CFDAD3;
    --line2: #BCCAC1;
    --line3: #A8BCB0;
    --ink: #101914;
    --ink2: #2D3D34;
    --muted: #52635A;
    --faint: #677A70;
    --green: #15803D;
    --green2: #166534;
    --greensoft: rgba(21, 128, 61, 0.10);
    --red: #B91C1C;
    --amber: #B45309;
    --gold: #92400E;
    --blue: #1769AA;
    --surface-control: #EDF3EF;
    --surface-selected: #E0EBE4;
    --watchlist-bg: #F5F8F6;
    --watchlist-surface: #FFFFFF;
    --watchlist-surface-alt: #EDF3EF;
    --watchlist-border: #CFDAD3;
    --watchlist-ink: #101914;
    --watchlist-secondary: #2D3D34;
    --watchlist-muted: #52635A;
    --watchlist-green: #15803D;
    --watchlist-green-soft: rgba(21, 128, 61, 0.10);
    --watchlist-red: #B91C1C;
    --watchlist-amber: #B45309;
    --watchlist-amber-soft: rgba(180, 83, 9, 0.10);
    color-scheme: light;
    background: var(--watchlist-bg) !important;
    color: var(--watchlist-ink) !important;
}

html[data-theme='light'] section[aria-label='Watchlist Screener Harian'] {
    background: #F5F8F6 !important;
    border-color: #CFDAD3 !important;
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

html[data-theme='light'] .page-container .tabs button:hover:not(.on),
html[data-theme='light'] .page-container .secnav button:hover,
html[data-theme='light'] .page-container .kons-tab-btn:hover {
    border-color: var(--watchlist-green) !important;
    color: var(--watchlist-green) !important;
}

html[data-theme='light'] .page-container .dsel:hover,
html[data-theme='light'] .page-container .dsel:focus {
    border-color: var(--watchlist-green) !important;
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
html[data-theme='light'] .page-container .secnav button.on,
html[data-theme='light'] .page-container .kons-tab-btn.active {
    background: var(--watchlist-green-soft) !important;
    border-color: var(--watchlist-green) !important;
    color: var(--watchlist-green) !important;
}

html[data-theme='light'] .page-container .kons-tab-btn {
    background: var(--watchlist-surface) !important;
    border-color: var(--watchlist-border) !important;
    color: var(--watchlist-secondary) !important;
}

html[data-theme='light'] .page-container .kons-tab-cnt {
    background: rgba(16, 20, 17, 0.08) !important;
    color: inherit !important;
}

html[data-theme='light'] .page-container .kons-tab-btn.active .kons-tab-cnt {
    background: rgba(0, 122, 77, 0.16) !important;
    color: var(--watchlist-green) !important;
}

html[data-theme='light'] .page-container .kons-empty-note {
    background: var(--watchlist-amber-soft) !important;
    border-color: rgba(180, 83, 9, 0.28) !important;
    color: var(--watchlist-secondary) !important;
}

html[data-theme='light'] .page-container .kons-empty-switch {
    color: var(--watchlist-amber) !important;
}

html[data-theme='light'] .page-container .kons-empty-switch:hover {
    color: var(--watchlist-ink) !important;
}

html[data-theme='light'] .page-container .conf {
    color: var(--watchlist-secondary) !important;
}

html[data-theme='light'] .page-container .conf:hover {
    border-color: var(--watchlist-green) !important;
    color: var(--watchlist-green) !important;
}

html[data-theme='light'] .page-container .mx {
    color: var(--watchlist-secondary) !important;
}

html[data-theme='light'] .page-container .mx:hover {
    color: var(--watchlist-ink) !important;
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
    border-color: var(--watchlist-green) !important;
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
    border-color: rgba(220, 38, 38, 0.35) !important;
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
html[data-theme='light'] .page-container select,
html[data-theme='light'] .page-container select option {
    background-color: var(--watchlist-surface) !important;
    border-color: var(--watchlist-border) !important;
    color: var(--watchlist-ink) !important;
}

html[data-theme='light'] .page-container .modal {
    background: rgba(16, 20, 17, 0.45) !important;
}

/* Scrollbar halaman & light theme selaras Avenir Terminal */
html:has(.watchlist-page),
html:has(.watchlist-page) body {
    scrollbar-width: thin;
    scrollbar-color: #263F32 #08110D;
}
html:has(.watchlist-page)::-webkit-scrollbar {
    width: 7px;
    height: 7px;
}
html:has(.watchlist-page)::-webkit-scrollbar-track {
    background: #08110D;
}
html:has(.watchlist-page)::-webkit-scrollbar-thumb {
    background: #263F32;
    border-radius: 4px;
}
html:has(.watchlist-page)::-webkit-scrollbar-thumb:hover {
    background: var(--brand-accent, #5CD69C);
}

html[data-theme='light']:has(.watchlist-page),
html[data-theme='light']:has(.watchlist-page) body {
    scrollbar-color: #CFDAD3 #F5F8F6;
}
html[data-theme='light']:has(.watchlist-page)::-webkit-scrollbar-track {
    background: #F5F8F6;
}
html[data-theme='light']:has(.watchlist-page)::-webkit-scrollbar-thumb {
    background: #CFDAD3;
}
html[data-theme='light']:has(.watchlist-page)::-webkit-scrollbar-thumb:hover {
    background: var(--brand-primary, #1C3327);
}

html[data-theme='light'] .watchlist-page .scroll {
    scrollbar-color: color-mix(in srgb, var(--brand-primary, #1C3327) 30%, transparent) transparent;
}
html[data-theme='light'] .watchlist-page .scroll::-webkit-scrollbar-thumb {
    background: color-mix(in srgb, var(--brand-primary, #1C3327) 30%, transparent);
}
html[data-theme='light'] .watchlist-page .scroll::-webkit-scrollbar-thumb:hover {
    background: color-mix(in srgb, var(--brand-primary, #1C3327) 50%, transparent);
}
html[data-theme='light'] .watchlist-page * {
    scrollbar-color: #CFDAD3 transparent;
}
html[data-theme='light'] .watchlist-page *::-webkit-scrollbar-thumb {
    background: #CFDAD3;
}
html[data-theme='light'] .watchlist-page *::-webkit-scrollbar-thumb:hover {
    background: var(--brand-primary, #1C3327);
}
</style>
