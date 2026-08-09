<!-- 
  WatchlistConsensus.vue
  Komponen Konsensus Screener 1:1 Avenir-Watchlist-4.html
-->
<template>
    <div class="ccontainer" v-if="consensusStocks.length > 0">
        <div class="sechd">
            <h2>{{ mode === 'trading' ? 'Konsensus Screener' : 'Konsensus Fundamental' }}</h2>
            <div class="s">
                {{ mode === 'trading' ? 'skor bersih minimal +3 setelah dikurangi screener peringatan' : 'emiten yang lolos beberapa kriteria sekaligus' }}
            </div>
        </div>

        <div class="konsnote">
            <template v-if="mode === 'trading'">
                Skor bersih adalah jumlah screener yang menandai saham dikurangi jumlah screener peringatan.
                Pada 15 hari bursa yang sudah dinilai, saham berskor <b>+3 atau lebih</b> ditutup lebih tinggi dalam tiga hari sebanyak <b>71%</b> dan naik lebih dari 2% sebanyak <b>58%</b>, berbanding 51% dan 35% untuk seluruh saham tersaring. Saham yang setelah tiga hari bursa masih berada di bawah harga saat masuk dikeluarkan dari daftar.
            </template>
            <template v-else>
                Skor bersih adalah jumlah screener kualitas yang terpenuhi dikurangi jumlah screener peringatan. Emiten dengan skor tinggi lolos beberapa mazhab penilaian sekaligus — pertumbuhan, kualitas laba, dan harga yang wajar tidak sering berpadu pada satu perusahaan.
            </template>
        </div>

        <div class="kwrap">
            <div 
                v-for="st in consensusStocks" 
                :key="st.symbol" 
                class="kcard"
                @click="$emit('select-stock', st.symbol)"
            >
                <div class="kt">
                    <span class="tkr">{{ st.symbol }}</span>
                    <span class="conf hi">+{{ st.confirmations }}</span>
                </div>
                <div class="kn">{{ st.name }}</div>
                <div class="kp">
                    <span class="v">{{ formatNum(st.close) }}</span>
                    <span :class="st.chg_1d >= 0 ? 'up' : 'dn'">{{ st.chg_1d >= 0 ? '+' : '' }}{{ st.chg_1d }}%</span>
                </div>
                <div class="kentry">
                    Masuk {{ st.trade_date || '2026-08-07' }} · hari ke-1 · <span class="up">0.0%</span> sejak masuk
                </div>
                <div class="ks">
                    Bid Pressure · Foreign Inflow · High Turnover
                </div>
            </div>
        </div>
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
.konsnote {
    font-size: 11.5px;
    line-height: 1.6;
    color: #B6B6B0;
    background: #101010;
    border: 1px solid #242424;
    border-radius: 8px;
    padding: 10px 13px;
    margin-bottom: 12px;
}
.konsnote b {
    color: #EAEAE7;
}
.kwrap {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(212px, 1fr));
    gap: 11px;
    margin-bottom: 16px;
}
.kcard {
    background: #151515;
    border: 1px solid #242424;
    border-radius: 9px;
    padding: 12px 13px;
    cursor: pointer;
    transition: border-color 0.15s;
}
.kcard:hover {
    border-color: #383838;
}
.kt {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
}
.tkr {
    color: #EAEAE7;
    font-weight: 700;
    font-size: 12.5px;
}
.conf {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 22px;
    height: 20px;
    padding: 0 6px;
    border-radius: 5px;
    background: #1C1C1C;
    border: 1px solid #2E2E2E;
    color: #7C7C76;
    font-size: 11px;
    font-weight: 700;
}
.conf.hi {
    background: rgba(70, 196, 110, 0.12);
    border-color: #2E9E55;
    color: #46C46E;
}
.kn {
    font-size: 10.5px;
    color: #565651;
    margin-top: 3px;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
.kp {
    display: flex;
    align-items: baseline;
    gap: 9px;
    margin-top: 8px;
}
.kp .v {
    font-size: 17px;
    font-weight: 700;
    color: #EAEAE7;
}
.kp span:last-child {
    font-size: 12px;
    font-weight: 600;
}
.up { color: #46C46E; }
.dn { color: #E2705C; }
.kentry {
    font-size: 9.5px;
    color: #7C7C76;
    margin-top: 7px;
    line-height: 1.5;
}
.ks {
    font-size: 10px;
    color: #7C7C76;
    margin-top: 8px;
    line-height: 1.5;
    border-top: 1px solid #242424;
    padding-top: 7px;
}
</style>
