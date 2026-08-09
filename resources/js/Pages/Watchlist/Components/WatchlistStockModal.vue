<!-- 
  WatchlistStockModal.vue
  Komponen Modal Detail Saham Watchlist
  ------------------------------------
  Muncul saat pengguna mengklik badge angka Konfirmasi.
  Menampilkan metrik pasar emiten serta daftar seluruh screener yang cocok.
-->
<template>
    <div v-if="show" class="mbackdrop" @click.self="$emit('close')">
        <div class="mcontent">
            <div class="mheader">
                <div>
                    <div class="msym">{{ stockData?.symbol }} <span class="mname">{{ stockData?.name }}</span></div>
                    <div class="msub">Konfirmasi pada sesi {{ stockData?.trade_date }}</div>
                </div>
                <button class="mclose" @click="$emit('close')">✕</button>
            </div>

            <div v-if="loading" class="mloading">Memuat rincian sinyal saham...</div>
            <div v-else-if="stockData" class="mbody">
                <!-- Highlight metrics grid -->
                <div class="mgrid">
                    <div class="mbox">
                        <div class="mlab">Harga Terakhir</div>
                        <div class="mval">Rp {{ formatNum(stockData.close) }}</div>
                        <div :class="['msubval', stockData.chg_1d >= 0 ? 'up' : 'dn']">
                            {{ stockData.chg_1d >= 0 ? '+' : '' }}{{ stockData.chg_1d }}% (1D)
                        </div>
                    </div>
                    <div class="mbox">
                        <div class="mlab">Total Konfirmasi</div>
                        <div class="mval gold">{{ stockData.confirmations }} Sinyal</div>
                        <div class="msubval">lolos bersamaan</div>
                    </div>
                    <div class="mbox">
                        <div class="mlab">Nilai Transaksi</div>
                        <div class="mval">{{ formatVal(stockData.metrics?.value) }}</div>
                        <div class="msubval">Vol 20D: {{ stockData.metrics?.vol_ratio_20 }}×</div>
                    </div>
                    <div class="mbox">
                        <div class="mlab">Kapitalisasi Pasar</div>
                        <div class="mval">Rp {{ stockData.metrics?.market_cap_t }} T</div>
                        <div class="msubval">Market Cap</div>
                    </div>
                </div>

                <!-- Matched screeners list -->
                <div class="matchwrap">
                    <div class="matchtitle">Daftar Screener yang Cocok (Matched)</div>
                    <div class="matchlist">
                        <div v-for="m in stockData.matched" :key="m.id" class="matchitem">
                            <div class="mtop">
                                <span class="mscname">{{ m.name }}</span>
                                <span :class="['tierbadge', 't' + m.tier]">Tier {{ m.tier }}</span>
                                <span v-if="m.is_warning" class="warnbadge">⚠ PERLU KEHATI-HATIAN</span>
                            </div>
                            <div class="msec">Kategori: {{ m.section }}</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>

<script setup>
defineProps({
    show: {
        type: Boolean,
        default: false,
    },
    loading: {
        type: Boolean,
        default: false,
    },
    stockData: {
        type: Object,
        default: null,
    },
});

defineEmits(['close']);

const formatNum = (val) => {
    if (val === null || val === undefined) return '0';
    return Number(val).toLocaleString('id-ID');
};

const formatVal = (val) => {
    if (!val) return '—';
    if (val >= 1_000_000_000_000) return (val / 1_000_000_000_000).toFixed(2) + ' Triliun';
    if (val >= 1_000_000_000) return (val / 1_000_000_000).toFixed(2) + ' Miliar';
    return (val / 1_000_000).toFixed(0) + ' Juta';
};
</script>

<style scoped>
.mbackdrop {
    position: fixed;
    top: 0; left: 0; right: 0; bottom: 0;
    background: rgba(0, 0, 0, 0.75);
    backdrop-filter: blur(4px);
    z-index: 100;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 20px;
}
.mcontent {
    background: #141414;
    border: 1px solid #2E2E2E;
    border-radius: 12px;
    width: 100%;
    max-width: 620px;
    max-height: 85vh;
    overflow-y: auto;
    padding: 24px;
}
.mheader {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    border-bottom: 1px solid #242424;
    padding-bottom: 14px;
    margin-bottom: 16px;
}
.msym {
    font-size: 22px;
    font-weight: 800;
    color: #46C46E;
}
.mname {
    font-size: 14px;
    font-weight: 400;
    color: #B6B6B0;
    margin-left: 8px;
}
.msub {
    font-size: 12px;
    color: #7C7C76;
    margin-top: 4px;
}
.mclose {
    background: transparent;
    border: none;
    color: #7C7C76;
    font-size: 18px;
    cursor: pointer;
}
.mclose:hover {
    color: #EAEAE7;
}
.mloading {
    padding: 30px;
    text-align: center;
    color: #7C7C76;
}
.mgrid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 12px;
    margin-bottom: 20px;
}
.mbox {
    background: #1A1A1A;
    border: 1px solid #282828;
    border-radius: 8px;
    padding: 12px;
}
.mlab {
    font-size: 10.5px;
    color: #7C7C76;
    text-transform: uppercase;
}
.mval {
    font-size: 18px;
    font-weight: 700;
    color: #EAEAE7;
    margin-top: 4px;
}
.mval.gold {
    color: #C9A227;
}
.msubval {
    font-size: 11px;
    color: #7C7C76;
    margin-top: 2px;
}
.msubval.up { color: #46C46E; }
.msubval.dn { color: #E2705C; }

.matchtitle {
    font-size: 13px;
    font-weight: 700;
    color: #EAEAE7;
    margin-bottom: 10px;
}
.matchlist {
    display: flex;
    flex-direction: column;
    gap: 8px;
}
.matchitem {
    background: #181818;
    border: 1px solid #262626;
    border-radius: 6px;
    padding: 10px 12px;
}
.mtop {
    display: flex;
    align-items: center;
    gap: 8px;
}
.mscname {
    font-size: 12.5px;
    font-weight: 600;
    color: #EAEAE7;
}
.msec {
    font-size: 11px;
    color: #7C7C76;
    margin-top: 4px;
}
.tierbadge {
    font-size: 9.5px;
    font-weight: 600;
    padding: 1px 5px;
    border-radius: 3px;
}
.tierbadge.t1 { background: rgba(70,196,110,.12); color: #46C46E; }
.tierbadge.t2 { background: rgba(95,160,216,.12); color: #5FA0D8; }
.tierbadge.t3 { background: rgba(217,155,62,.12); color: #D99B3E; }
.warnbadge { background: rgba(226,112,92,.12); color: #E2705C; font-size: 9.5px; padding: 1px 5px; border-radius: 3px; }
</style>
