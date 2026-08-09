<!-- 
  Watchlist/Index.vue
  Halaman Utama Fitur Watchlist (Menu ke-4 Platform Avenir)
  ---------------------------------------------------------
  Komponen ini merakit seluruh sub-komponen terisolasi:
  - WatchlistHeader
  - WatchlistHero
  - WatchlistConsensus
  - WatchlistSectionNav
  - WatchlistScreenerCard
  - WatchlistStockModal
  - WatchlistFootnote
-->
<template>
    <AppLayout title="Avenir · Watchlist Screener Harian">
        <div class="page-container">
            <!-- Header Section -->
            <WatchlistHeader 
                :trade-date="watchlist?.trade_date" 
                :next-session="watchlist?.next_session"
                @share="handleShare"
                @print="handlePrint"
            />

            <div class="wrap">
                <!-- Hero Section Stats -->
                <WatchlistHero 
                    :universe-size="watchlist?.universe_size"
                    :screened-count="watchlist?.screened_count"
                    :advancing-count="watchlist?.advancing_count"
                />

                <!-- Top Confirmations Consensus Grid -->
                <WatchlistConsensus 
                    :sections="watchlist?.sections"
                    @select-stock="openStockModal"
                />

                <!-- Sticky Category Navigation -->
                <WatchlistSectionNav 
                    v-model:mode="currentMode"
                    v-model:active-section="activeSection"
                    :sections="watchlist?.sections"
                />

                <!-- Screeners Body List -->
                <div class="body-list">
                    <div v-for="sec in filteredSections" :key="sec.id" class="secblock">
                        <div class="sectitle">
                            <h2>{{ sec.name }}</h2>
                            <p class="secsub">{{ sec.subtitle }}</p>
                        </div>
                        <div class="screener-grid">
                            <WatchlistScreenerCard 
                                v-for="sc in sec.screeners" 
                                :key="sc.id" 
                                :screener="sc"
                                @select-stock="openStockModal"
                            />
                        </div>
                    </div>
                </div>
            </div>

            <!-- Footer Disclaimer -->
            <WatchlistFootnote />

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

// Reactive state
const currentMode = ref('trading');
const activeSection = ref('all');

// Modal state
const showModal = ref(false);
const modalLoading = ref(false);
const selectedStockData = ref(null);

// Computed filtered sections based on active tab and category filter
const filteredSections = computed(() => {
    let list = props.watchlist?.sections || [];
    if (activeSection.value !== 'all') {
        list = list.filter(sec => sec.id === activeSection.value);
    }
    return list;
});

// Modal Actions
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

// Share & Print Actions
const handleShare = () => {
    if (navigator.clipboard) {
        navigator.clipboard.writeText(window.location.href);
        Swal.fire({
            icon: 'success',
            title: 'Tautan Ditinggalkan!',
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
}
.wrap {
    padding: 18px 26px 30px;
    max-width: 1560px;
    margin: 0 auto;
}
.secblock {
    margin-bottom: 24px;
}
.sectitle {
    margin-bottom: 12px;
}
.sectitle h2 {
    font-size: 18px;
    font-weight: 700;
    color: #EAEAE7;
}
.secsub {
    font-size: 12px;
    color: #7C7C76;
    margin-top: 2px;
}
.screener-grid {
    display: grid;
    grid-template-columns: 1fr;
    gap: 16px;
}
</style>
