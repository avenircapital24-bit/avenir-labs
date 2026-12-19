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
        
        <button 
            v-for="cat in currentCategories" 
            :key="cat.id" 
            :class="{ on: activeSection === cat.id }"
            @click="$emit('update:activeSection', cat.id)"
        >
            {{ cat.name }}
        </button>
    </div>
</template>

<script setup>
import { computed } from 'vue';

const props = defineProps({
    mode: {
        type: String,
        default: 'trading',
    },
    sections: {
        type: Array,
        default: () => [],
    },
    activeSection: {
        type: String,
        default: 'all',
    },
});

defineEmits(['update:activeSection']);

const tradingCategories = [
    { id: 'hit', name: 'Peluang Kenaikan Tertinggi' },
    { id: 'wait', name: 'Pantau Dulu' },
    { id: 'avoid', name: 'Sebaiknya Dihindari' },
    { id: 'senyap', name: 'Akumulasi Senyap' },
];

const investingCategories = [
    { id: 'growth', name: 'Pertumbuhan' },
    { id: 'value', name: 'Nilai & Kualitas' },
    { id: 'fwarn', name: 'Perlu Kehati-hatian' },
];

const currentCategories = computed(() => {
    if (props.sections && props.sections.length > 0) {
        return props.sections.map(s => ({
            id: s.id,
            name: s.name,
        }));
    }
    return props.mode === 'investing' ? investingCategories : tradingCategories;
});
</script>

<style scoped>
.secnav {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
    margin-bottom: 16px;
    position: sticky;
    top: 72px;
    z-index: 40;
    background: var(--bg, #08110D);
    padding: 10px 0;
    
    margin-left: -4px;
    padding-left: 4px;
    border-radius: 4px;
}
.secnav button {
    background: var(--surface-control, var(--bg2, #0D1913));
    border: 1px solid var(--line2, #2B4739);
    color: var(--ink2, #B4C8BC);
    font-family: var(--font-sans, system-ui, sans-serif);
    font-size: 12px;
    font-weight: 600;
    padding: 8px 14px;
    border-radius: 4px;
    cursor: pointer;
    transition: all 0.15s;
}
.secnav button:hover {
    border-color: var(--line3, #2C4435);
    color: var(--ink, #E6EFE9);
}
.secnav button.on {
    background: var(--greensoft, rgba(53, 214, 143, 0.12));
    border-color: var(--green2, #2BBF7E);
    color: var(--green, #35D68F);
}
</style>
