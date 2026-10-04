<!-- 
  WatchlistHero.vue
  Komponen Hero Section 1:1 Avenir-Watchlist-4.html
-->
<template>
    <div class="hero">
        <div v-if="mode === 'trading'">
            <div class="lab">Kondisi Bursa</div>
            <div class="big" style="color:var(--amber, #D99B3E)">TERBAGI RATA</div>
            <div class="hmeta">
                <div class="m"><span class="k">Cakupan</span><span class="v">{{ universeSize }} saham tercatat</span></div>
                <div class="m"><span class="k">Saringan</span><span class="v">nilai transaksi minimal Rp 3 miliar</span></div>
                <div class="m"><span class="k">Horizon</span><span class="v">1 sesi perdagangan</span></div>
            </div>
        </div>

        <div v-else>
            <div class="lab">Basis Penilaian</div>
            <div class="big" style="color:#46C46E">LAPORAN KEUANGAN</div>
            <div class="hmeta">
                <div class="m"><span class="k">Cakupan</span><span class="v">{{ screenedCount }} emiten berdata kuartalan lengkap</span></div>
                <div class="m"><span class="k">Periode</span><span class="v">laporan Q2 2026</span></div>
                <div class="m"><span class="k">Horizon</span><span class="v">menengah hingga panjang</span></div>
            </div>
        </div>

        <div class="hstats" v-if="mode === 'trading'">
            <div class="hs">
                <div class="k">Lolos Saringan</div>
                <div class="v">{{ screenedCount }}</div>
                <div class="s">dari {{ universeSize }} saham</div>
            </div>
            <div class="hs">
                <div class="k">Ditutup Menguat</div>
                <div class="v" style="color:#46C46E">{{ advancingCount }}</div>
                <div class="s">{{ advancingRatio }}% dari yang tersaring</div>
            </div>
            <div class="hs">
                <div class="k">Layak Ditelusuri</div>
                <div class="v" style="color:#46C46E">{{ nBuy }}</div>
                <div class="s">prioritas tinjauan</div>
            </div>
            <div class="hs">
                <div class="k">Pantau Dulu</div>
                <div class="v" style="color:#D99B3E">{{ nWait }}</div>
                <div class="s">butuh konfirmasi arah</div>
            </div>
            <div class="hs">
                <div class="k">Dihindari</div>
                <div class="v" style="color:#E2705C">{{ nAvoid }}</div>
                <div class="s">terukur di bawah pasar</div>
            </div>
        </div>

        <div class="hstats" v-else>
            <div class="hs">
                <div class="k">Emiten Dinilai</div>
                <div class="v">{{ screenedCount }}</div>
                <div class="s">laporan kuartalan IDX</div>
            </div>
            <div class="hs">
                <div class="k">Lolos Kriteria</div>
                <div class="v" style="color:#46C46E">{{ nFundLolos }}</div>
                <div class="s">minimal satu screener</div>
            </div>
            <div class="hs">
                <div class="k">Perlu Diperiksa</div>
                <div class="v" style="color:#D99B3E">{{ nFundWarn }}</div>
                <div class="s">tanda tekanan keuangan</div>
            </div>
            <div class="hs">
                <div class="k">Screener</div>
                <div class="v">{{ nFundScreeners }}</div>
                <div class="s">kriteria fundamental</div>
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
    sections: {
        type: Array,
        default: () => [],
    },
    fundamentalSections: {
        type: Array,
        default: () => [],
    },
});

const advancingRatio = computed(() => {
    if (!props.screenedCount) return 0;
    return Math.round((props.advancingCount / props.screenedCount) * 100);
});

// Hitung jumlah saham unik per badge dari sections
const countUniqueBadge = (badge) => {
    const sec = props.sections.find(s => s.badge === badge);
    if (!sec) return 0;
    const symbols = new Set();
    sec.screeners?.forEach(sc => sc.stocks?.forEach(st => symbols.add(st.symbol)));
    return symbols.size;
};

const nBuy   = computed(() => countUniqueBadge('menarik'));
const nWait  = computed(() => countUniqueBadge('tunggu'));
const nAvoid = computed(() => countUniqueBadge('hindari'));

// Stats investing mode
const nFundLolos = computed(() => {
    const symbols = new Set();
    props.fundamentalSections
        .filter(s => s.badge !== 'hindari')
        .forEach(sec => sec.screeners?.forEach(sc => sc.stocks?.forEach(st => symbols.add(st.symbol))));
    return symbols.size;
});

const nFundWarn = computed(() => {
    const symbols = new Set();
    props.fundamentalSections
        .filter(s => s.badge === 'hindari')
        .forEach(sec => sec.screeners?.forEach(sc => sc.stocks?.forEach(st => symbols.add(st.symbol))));
    return symbols.size;
});

const nFundScreeners = computed(() => {
    return props.fundamentalSections.reduce((sum, sec) => sum + (sec.screeners?.length || 0), 0);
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
    font-size: 12px;
    letter-spacing: .16em;
    text-transform: uppercase;
    color: #7C7C76;
    font-weight: 600;
}
.big {
    font-size: 28px;
    font-weight: 700;
    font-family: var(--font-mono, 'IBM Plex Mono', monospace);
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
    font-size: 14px;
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
.hs {
    background: #101010;
    border: 1px solid #242424;
    border-radius: 9px;
    padding: 12px 14px;
}
.hs .k {
    font-size: 12px;
    letter-spacing: .13em;
    text-transform: uppercase;
    color: #7C7C76;
    font-weight: 600;
}
.hs .v {
    font-size: 22px;
    font-weight: 700;
    font-family: var(--font-mono, 'IBM Plex Mono', monospace);
    margin-top: 6px;
    letter-spacing: -.01em;
    color: #EAEAE7;
}
.hs .s {
    font-size: 12px;
    color: #565651;
    margin-top: 3px;
}
@media (max-width: 1000px) {
    .hero {
        grid-template-columns: 1fr;
        gap: 18px;
    }
}
</style>
