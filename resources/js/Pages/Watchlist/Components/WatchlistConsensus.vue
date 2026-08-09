<!-- 
  WatchlistConsensus.vue
  Komponen Konsensus / Top Confirmations Grid
  -------------------------------------------
  Menampilkan kartu emiten yang memperoleh jumlah konfirmasi (sinyal screener)
  terbanyak pada sesi bursa hari ini (min 3 konfirmasi, maks 12 kartu).
-->
<template>
    <div class="cwrap" v-if="consensusStocks.length > 0">
        <div class="ctitle">
            Saham Sinyal Terbanyak <span class="badge">{{ consensusStocks.length }} Saham</span>
            <span class="sub">paling banyak lolos screener secara bersamaan</span>
        </div>
        <div class="cgrid">
            <div 
                v-for="st in consensusStocks" 
                :key="st.symbol" 
                class="ccard"
                @click="$emit('select-stock', st.symbol)"
            >
                <div class="ctop">
                    <div class="csym">{{ st.symbol }}</div>
                    <div class="cconf">{{ st.confirmations }} Konfirmasi</div>
                </div>
                <div class="cname">{{ st.name }}</div>
                <div class="cpx">
                    <span class="cclose">Rp {{ formatNum(st.close) }}</span>
                    <span :class="['cchg', st.chg_1d >= 0 ? 'up' : 'dn']">
                        {{ st.chg_1d >= 0 ? '+' : '' }}{{ st.chg_1d }}%
                    </span>
                </div>
            </div>
        </div>
    </div>
</template>

<script setup>
import { computed } from 'vue';

const props = defineProps({
    sections: {
        type: Array,
        default: () => [],
    },
});

defineEmits(['select-stock']);

const formatNum = (val) => {
    if (val === null || val === undefined) return '0';
    return Number(val).toLocaleString('id-ID');
};

const consensusStocks = computed(() => {
    const map = new Map();
    (props.sections || []).forEach(sec => {
        (sec.screeners || []).forEach(sc => {
            (sc.stocks || []).forEach(st => {
                if (!map.has(st.symbol)) {
                    map.set(st.symbol, { ...st });
                }
            });
        });
    });

    return Array.from(map.values())
        .filter(st => (st.confirmations || 0) >= 3)
        .sort((a, b) => (b.confirmations || 0) - (a.confirmations || 0))
        .slice(0, 12);
});
</script>

<style scoped>
.cwrap {
    background: #121212;
    border: 1px solid #242424;
    border-radius: 12px;
    padding: 16px 20px;
    margin-bottom: 20px;
}
.ctitle {
    font-size: 14px;
    font-weight: 700;
    color: #EAEAE7;
    display: flex;
    align-items: center;
    gap: 10px;
    margin-bottom: 14px;
}
.badge {
    background: rgba(70, 196, 110, 0.12);
    color: #46C46E;
    border: 1px solid rgba(70, 196, 110, 0.3);
    font-size: 10.5px;
    padding: 2px 7px;
    border-radius: 4px;
}
.sub {
    font-size: 11.5px;
    font-weight: 400;
    color: #7C7C76;
    margin-left: auto;
}
.cgrid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(180px, 1fr));
    gap: 12px;
}
.ccard {
    background: #181818;
    border: 1px solid #282828;
    border-radius: 8px;
    padding: 12px;
    cursor: pointer;
    transition: transform 0.15s, border-color 0.15s;
}
.ccard:hover {
    border-color: #383838;
    transform: translateY(-2px);
}
.ctop {
    display: flex;
    justify-content: space-between;
    align-items: center;
}
.csym {
    font-size: 15px;
    font-weight: 700;
    color: #46C46E;
}
.cconf {
    font-size: 10.5px;
    font-weight: 600;
    background: #242424;
    color: #C9A227;
    padding: 2px 6px;
    border-radius: 4px;
}
.cname {
    font-size: 11px;
    color: #7C7C76;
    margin-top: 4px;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
.cpx {
    display: flex;
    justify-content: space-between;
    align-items: baseline;
    margin-top: 10px;
}
.cclose {
    font-size: 13px;
    font-weight: 600;
    color: #EAEAE7;
}
.cchg {
    font-size: 11.5px;
    font-weight: 600;
}
.cchg.up {
    color: #46C46E;
}
.cchg.dn {
    color: #E2705C;
}
</style>
