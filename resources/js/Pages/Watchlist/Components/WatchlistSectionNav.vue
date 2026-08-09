<!-- 
  WatchlistSectionNav.vue
  Komponen Category Navigation 1:1 Avenir-Watchlist-4.html
-->
<template>
    <div class="secnav">
        <button 
            :class="{ on: activeSection === 'all' }" 
            @click="$emit('update:activeSection', 'all')"
        >
            Semua Screener
        </button>
        
        <template v-if="mode === 'trading'">
            <button 
                v-for="cat in tradingCategories" 
                :key="cat.id" 
                :class="{ on: activeSection === cat.id }"
                @click="$emit('update:activeSection', cat.id)"
            >
                {{ cat.name }}
            </button>
        </template>

        <template v-else>
            <button 
                v-for="cat in investingCategories" 
                :key="cat.id" 
                :class="{ on: activeSection === cat.id }"
                @click="$emit('update:activeSection', cat.id)"
            >
                {{ cat.name }}
            </button>
        </template>
    </div>
</template>

<script setup>
defineProps({
    mode: {
        type: String,
        default: 'trading',
    },
    activeSection: {
        type: String,
        default: 'all',
    },
});

defineEmits(['update:activeSection']);

// Category Navigation Items 1:1 dari HTML Avenir-Watchlist-4.html
const tradingCategories = [
    { id: 'flow', name: 'Aliran Dana' },
    { id: 'breakout', name: 'Penembusan Resisten & Momentum' },
    { id: 'setup', name: 'Retracement & Konsolidasi' },
    { id: 'caution', name: 'Perlu Kehati-hatian' },
];

const investingCategories = [
    { id: 'growth', name: 'Pertumbuhan' },
    { id: 'value', name: 'Nilai & Kualitas' },
    { id: 'fwarn', name: 'Perlu Kehati-hatian' },
];
</script>

<style scoped>
.secnav {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
    margin-bottom: 16px;
    position: sticky;
    top: 58px;
    z-index: 40;
    background: #0A0A0A;
    padding: 10px 0;
    margin-left: -4px;
    padding-left: 4px;
}
.secnav button {
    background: #161616;
    border: 1px solid #2E2E2E;
    color: #B6B6B0;
    font-family: Arial, Arimo, sans-serif;
    font-size: 12px;
    font-weight: 600;
    padding: 8px 14px;
    border-radius: 7px;
    cursor: pointer;
    transition: all 0.15s;
}
.secnav button:hover {
    border-color: #383838;
    color: #EAEAE7;
}
.secnav button.on {
    background: rgba(70, 196, 110, 0.12);
    border-color: #2E9E55;
    color: #46C46E;
}
</style>
