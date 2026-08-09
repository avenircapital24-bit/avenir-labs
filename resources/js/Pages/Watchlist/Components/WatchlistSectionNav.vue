<!-- 
  WatchlistSectionNav.vue
  Komponen Navigasi Sticky Section & Mode Switcher
  -----------------------------------------------
  Menyediakan tab toggle "Trading" vs "Investing" serta tombol filter kategori
  melekat (sticky) di bawah header.
-->
<template>
    <div class="navcontainer">
        <!-- Main Mode Tabs -->
        <div class="modetabs">
            <button 
                :class="['mbtn', mode === 'trading' ? 'on' : '']" 
                @click="$emit('update:mode', 'trading')"
            >
                Trading (Sinyal Teknikal)
            </button>
            <button 
                :class="['mbtn', mode === 'investing' ? 'on' : '']" 
                @click="$emit('update:mode', 'investing')"
            >
                Investing (Valuasi & Fundamental)
            </button>
        </div>

        <!-- Section Category Buttons Bar -->
        <div class="secnav">
            <button 
                :class="['sbtn', activeSection === 'all' ? 'on' : '']" 
                @click="$emit('update:activeSection', 'all')"
            >
                Semua Kategori
            </button>
            <button 
                v-for="sec in sections" 
                :key="sec.id" 
                :class="['sbtn', activeSection === sec.id ? 'on' : '']"
                @click="$emit('update:activeSection', sec.id)"
            >
                {{ sec.name }}
            </button>
        </div>
    </div>
</template>

<script setup>
defineProps({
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

defineEmits(['update:mode', 'update:activeSection']);
</script>

<style scoped>
.navcontainer {
    position: sticky;
    top: 58px;
    z-index: 40;
    background: #0A0A0A;
    padding: 10px 0;
    margin-bottom: 16px;
    border-bottom: 1px solid #242424;
}
.modetabs {
    display: flex;
    gap: 8px;
    margin-bottom: 10px;
}
.mbtn {
    background: #161616;
    border: 1px solid #2E2E2E;
    color: #7C7C76;
    font-size: 12.5px;
    font-weight: 600;
    padding: 8px 16px;
    border-radius: 8px;
    cursor: pointer;
    transition: all 0.2s;
}
.mbtn.on {
    background: #1F1F1F;
    border-color: #46C46E;
    color: #EAEAE7;
}
.secnav {
    display: flex;
    gap: 8px;
    overflow-x: auto;
    padding-bottom: 4px;
}
.sbtn {
    background: #121212;
    border: 1px solid #242424;
    color: #B6B6B0;
    font-size: 11.5px;
    font-weight: 500;
    padding: 6px 12px;
    border-radius: 6px;
    cursor: pointer;
    white-space: nowrap;
    transition: all 0.15s;
}
.sbtn.on, .sbtn:hover {
    border-color: #383838;
    background: #181818;
    color: #EAEAE7;
}
.sbtn.on {
    border-color: #46C46E;
    color: #46C46E;
}
</style>
