<!-- 
  Watchlist/Index.vue
  Halaman Utama Fitur Watchlist Screener 1:1 Avenir-Watchlist-6.html
-->
<template>
    <Head>
        <title>Watchlist Screener Harian BEI · Avenir Research</title>
        <meta name="description" content="Screener harian saham Bursa Efek Indonesia (BEI) berbasis 29 strategi teknikal dan fundamental laporan keuangan kuartalan oleh Avenir Research." />
    </Head>

    <AppLayout title="Watchlist Screener Harian BEI · Avenir Research">
        <div class="page-container">
            <!-- Header Section -->
            <WatchlistHeader 
                :trade-date="watchlist?.trade_date" 
                :next-session="watchlist?.next_session"
                @share="handleShare"
                @print="handlePrint"
            />

            <div class="wrap">
                <!-- Mode Switcher Tabs Trading vs Investing -->
                <div class="tabs" id="mode">
                    <button :class="{ on: currentMode === 'trading' }" @click="switchMode('trading')">Trading</button>
                    <button :class="{ on: currentMode === 'investing' }" @click="switchMode('investing')">Investing</button>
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

                <!-- Top Confirmations Consensus Grid -->
                <WatchlistConsensus 
                    :mode="currentMode"
                    :consensus="watchlist?.consensus || { active: [], removed: [] }"
                    :sections="currentSectionsData"
                    :track-days="watchlist?.track_days || 41"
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
                                @select-stock="openStockModal"
                            />
                        </div>
                    </div>

                    <div v-if="!filteredSections || filteredSections.length === 0" class="empty-list">
                        Tidak ada screener yang memenuhi kriteria pada kategori ini.
                    </div>
                </div>
            </div>

            <!-- Footer Disclaimer -->
            <WatchlistFootnote :trade-date="watchlist?.trade_date" max-width="1560px" />

            <!-- Stock Detail Modal -->
            <WatchlistStockModal 
                :show="showModal"
                :loading="modalLoading"
                :stock-data="selectedStockData"
                @close="closeStockModal"
            />
        </div>
    </AppLayout>
</template>

<script setup>
import { ref, computed } from 'vue';
import { Head } from '@inertiajs/vue3';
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
});

const currentMode = ref('trading');
const activeSection = ref('all');

const switchMode = (mode) => {
    currentMode.value = mode;
    activeSection.value = 'all';
};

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
        const response = await fetch(`/api/watchlist/stock/${symbol}`);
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
    font-family: Arial, Arimo, 'Liberation Sans', sans-serif;
    font-size: 13px;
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
}
.tabs button.on {
    background: rgba(70, 196, 110, 0.12);
    border-color: #2E9E55;
    color: #46C46E;
}
.sechd {
    display: flex;
    align-items: baseline;
    gap: 12px;
    margin: 26px 0 12px;
    flex-wrap: wrap;
}
.sechd h2 {
    font-size: 15px;
    font-weight: 700;
    letter-spacing: -.01em;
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
