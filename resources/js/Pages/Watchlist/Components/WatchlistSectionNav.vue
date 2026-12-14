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
    background: var(--bg, #070E0B);
    padding: 10px 0;
    
    margin-left: -4px;
    padding-left: 4px;
    border-radius: 8px;
}
.secnav button {
    background: var(--surface-control, #13201B);
    border: 1px solid var(--line2, #24382D);
    color: var(--ink2, #A3BBAE);
    font-family: var(--font-sans, system-ui, sans-serif);
    font-size: 12px;
    font-weight: 600;
    padding: 8px 14px;
    border-radius: 8px;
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
