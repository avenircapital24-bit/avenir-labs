<!-- 
  WatchlistScreenerCard.vue
  Komponen Kartu Individu Screener
  --------------------------------
  Menampilkan judul screener, deskripsi, indikator tier, warning badge,
  serta komponen tabel emiten (WatchlistScreenerTable).
-->
<template>
    <div :class="['scard', screener.is_warning ? 'warning' : '']">
        <div class="sheader">
            <div class="stitle">
                {{ screener.name }}
                <span :class="['tierbadge', 't' + screener.tier]">Tier {{ screener.tier }}</span>
                <span v-if="screener.is_warning" class="warnbadge">⚠ PERLU KEHATI-HATIAN</span>
            </div>
            <div class="sdesc">{{ screener.description }}</div>
        </div>
        <WatchlistScreenerTable 
            :stocks="screener.stocks" 
            @select-stock="$emit('select-stock', $event)" 
        />
    </div>
</template>

<script setup>
import WatchlistScreenerTable from './WatchlistScreenerTable.vue';

defineProps({
    screener: {
        type: Object,
        required: true,
    },
});

defineEmits(['select-stock']);
</script>

<style scoped>
.scard {
    background: #121212;
    border: 1px solid #242424;
    border-radius: 10px;
    padding: 16px;
    margin-bottom: 16px;
}
.scard.warning {
    border-color: rgba(226, 112, 92, 0.3);
}
.sheader {
    margin-bottom: 12px;
}
.stitle {
    font-size: 15px;
    font-weight: 700;
    color: #EAEAE7;
    display: flex;
    align-items: center;
    gap: 10px;
}
.sdesc {
    font-size: 12px;
    color: #7C7C76;
    margin-top: 4px;
}
.tierbadge {
    font-size: 10px;
    font-weight: 600;
    padding: 2px 6px;
    border-radius: 4px;
    border: 1px solid transparent;
}
.tierbadge.t1 {
    background: rgba(70, 196, 110, 0.12);
    color: #46C46E;
    border-color: rgba(70, 196, 110, 0.3);
}
.tierbadge.t2 {
    background: rgba(95, 160, 216, 0.12);
    color: #5FA0D8;
    border-color: rgba(95, 160, 216, 0.3);
}
.tierbadge.t3 {
    background: rgba(217, 155, 62, 0.12);
    color: #D99B3E;
    border-color: rgba(217, 155, 62, 0.3);
}
.warnbadge {
    background: rgba(226, 112, 92, 0.12);
    color: #E2705C;
    border: 1px solid rgba(226, 112, 92, 0.3);
    font-size: 10px;
    font-weight: 700;
    padding: 2px 6px;
    border-radius: 4px;
}
</style>
