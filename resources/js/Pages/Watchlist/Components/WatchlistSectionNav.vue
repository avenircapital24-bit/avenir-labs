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
    background: #0A0A0A;
    padding: 10px 0;
    
    margin-left: -4px;
    padding-left: 4px;
    border-radius: 8px;
}
.secnav button {
    background: #161616;
    border: 1px solid #2E2E2E;
    color: #B6B6B0;
    font-family: var(--font-sans, system-ui, sans-serif);
    font-size: 12px;
    font-weight: 600;
    padding: 8px 14px;
    border-radius: 8px;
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
