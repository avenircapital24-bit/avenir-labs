<!-- 
  WatchlistHero.vue
  Komponen Hero Section / Ringkasan Statistik Watchlist
  ----------------------------------------------------
  Menampilkan jumlah saham lolos saringan likuiditas (Universe),
  jumlah saham yang masuk screener, serta persentase saham naik.
-->
<template>
    <div class="hero">
        <div class="hmain">
            <div class="lab">Screener Harian</div>
            <div class="big">{{ screenedCount }} Saham</div>
            <div class="hmeta">
                <div class="m"><span class="k">Semesta Likuid</span><span class="v">{{ universeSize }} emiten (≥ Rp 3 M/hari)</span></div>
                <div class="m"><span class="k">Saham Lolos</span><span class="v">{{ screenedCount }} emiten masuk sinyal</span></div>
                <div class="m"><span class="k">Arah Sesi</span><span class="v">{{ advancingCount }} saham ditutup naik</span></div>
            </div>
        </div>
        <div class="hstats">
            <div class="statbox">
                <div class="slab">Cakupan Pasar</div>
                <div class="sval">{{ marketCoverage }}%</div>
                <div class="ssub">dari seluruh emiten likuid</div>
            </div>
            <div class="statbox">
                <div class="slab">Rasio Saham Naik</div>
                <div class="sval green">{{ advancingRatio }}%</div>
                <div class="ssub">{{ advancingCount }} dari {{ screenedCount }} saham</div>
            </div>
            <div class="statbox">
                <div class="slab">Batasan Likuiditas</div>
                <div class="sval">Rp 3M</div>
                <div class="ssub">rata-rata nilai 20 sesi</div>
            </div>
            <div class="statbox">
                <div class="slab">Total Screener</div>
                <div class="sval">29</div>
                <div class="ssub">strategi trading & investing</div>
            </div>
        </div>
    </div>
</template>

<script setup>
import { computed } from 'vue';

const props = defineProps({
    universeSize: {
        type: Number,
        default: 957,
    },
    screenedCount: {
        type: Number,
        default: 215,
    },
    advancingCount: {
        type: Number,
        default: 125,
    },
});

const marketCoverage = computed(() => {
    if (!props.universeSize) return 0;
    return ((props.screenedCount / props.universeSize) * 100).toFixed(1);
});

const advancingRatio = computed(() => {
    if (!props.screenedCount) return 0;
    return ((props.advancingCount / props.screenedCount) * 100).toFixed(1);
});
</script>

<style scoped>
.hero {
    background: linear-gradient(180deg, #141414, #111);
    border: 1px solid #2E2E2E;
    border-radius: 12px;
    padding: 20px 24px;
    display: grid;
    grid-template-columns: 280px 1fr;
    gap: 26px;
    margin-bottom: 18px;
}
.lab {
    font-size: 9.5px;
    letter-spacing: .16em;
    text-transform: uppercase;
    color: #7C7C76;
    font-weight: 600;
}
.big {
    font-size: 28px;
    font-weight: 700;
    color: #46C46E;
    margin-top: 9px;
    line-height: 1.06;
    letter-spacing: -.01em;
}
.hmeta {
    display: flex;
    flex-direction: column;
    gap: 9px;
    margin-top: 14px;
}
.hmeta .m {
    display: flex;
    gap: 10px;
    font-size: 11.5px;
}
.hmeta .k {
    color: #7C7C76;
    width: 104px;
    flex: none;
}
.hmeta .v {
    color: #B6B6B0;
}
.hstats {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(120px, 1fr));
    gap: 14px;
    align-content: start;
}
.statbox {
    background: #161616;
    border: 1px solid #242424;
    border-radius: 8px;
    padding: 12px 14px;
}
.slab {
    font-size: 10px;
    color: #7C7C76;
    text-transform: uppercase;
    letter-spacing: .05em;
}
.sval {
    font-size: 20px;
    font-weight: 700;
    color: #EAEAE7;
    margin-top: 6px;
}
.sval.green {
    color: #46C46E;
}
.ssub {
    font-size: 10.5px;
    color: #565651;
    margin-top: 4px;
}
@media (max-width: 768px) {
    .hero {
        grid-template-columns: 1fr;
    }
}
</style>
