<!-- 
  WatchlistStockModal.vue
  Komponen Modal Stock Detail 1:1 Avenir-Watchlist-4.html
-->
<template>
    <div v-if="show" class="modal open" @click.self="$emit('close')">
        <div class="mbox">
            <div class="mhd">
                <div>
                    <div class="mtkr">{{ stockData?.symbol }}</div>
                    <div class="mnm">{{ stockData?.name }}</div>
                </div>
                <button class="mx" @click="$emit('close')">×</button>
            </div>

            <div v-if="loading" class="mstat" style="padding: 20px 0;">Memuat rincian sinyal saham...</div>
            <div v-else-if="stockData">
                <div class="mprice">
                    <span class="p">Rp {{ formatNum(stockData.close) }}</span>
                    <span :class="['c', stockData.chg_1d >= 0 ? 'up' : 'dn']">
                        {{ stockData.chg_1d >= 0 ? '+' : '' }}{{ stockData.chg_1d }}%
                    </span>
                    <span class="mstat">Sesi {{ stockData.trade_date }}</span>
                </div>

                <div class="mmets">
                    <div class="mmet">
                        <span class="k">Jarak MA5</span>
                        <span :class="['v', stockData.metrics?.dist_ma5 >= 0 ? 'up' : 'dn']">
                            {{ formatPct(stockData.metrics?.dist_ma5) }}
                        </span>
                    </div>
                    <div class="mmet">
                        <span class="k">Jarak MA20</span>
                        <span :class="['v', stockData.metrics?.dist_ma20 >= 0 ? 'up' : 'dn']">
                            {{ formatPct(stockData.metrics?.dist_ma20) }}
                        </span>
                    </div>
                    <div class="mmet">
                        <span class="k">Nilai Transaksi</span>
                        <span class="v">{{ formatVal(stockData.metrics?.value) }}</span>
                    </div>
                    <div class="mmet">
                        <span class="k">Rasio Volume 20D</span>
                        <span class="v">{{ stockData.metrics?.vol_ratio_20 }}×</span>
                    </div>
                    <div class="mmet">
                        <span class="k">Resisten 20D</span>
                        <span class="v">{{ formatNum(stockData.metrics?.high_20d) }} ({{ formatPct(stockData.metrics?.dist_high_20d) }})</span>
                    </div>
                    <div class="mmet">
                        <span class="k">Support 20D</span>
                        <span class="v">{{ formatNum(stockData.metrics?.low_20d) }} ({{ formatPct(stockData.metrics?.dist_low_20d) }})</span>
                    </div>
                </div>

                <div class="mgrp">
                    <div class="mglab">Screener yang Menandai (+{{ stockData.confirmations }})</div>
                    <div class="mchips">
                        <div 
                            v-for="m in stockData.matched" 
                            :key="m.id" 
                            :class="['mchip', m.is_warning ? 'c3' : 'c1']"
                        >
                            <span>{{ m.name }}</span>
                            <i>{{ m.section }} · Tier {{ m.tier }}</i>
                        </div>
                    </div>
                </div>

                <div class="mfoot">
                    Disusun otomatis oleh Avenir Watchlist Engine berbasis data penutupan harian EOD Bursa Efek Indonesia.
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

const formatPct = (val) => {
    if (val === null || val === undefined) return '—';
    return (val >= 0 ? '+' : '') + val + '%';
};

const formatVal = (val) => {
    if (!val) return '—';
    if (val >= 1_000_000_000_000) return (val / 1_000_000_000_000).toFixed(2) + ' Triliun';
    if (val >= 1_000_000_000) return (val / 1_000_000_000).toFixed(2) + ' Miliar';
    return (val / 1_000_000).toFixed(0) + ' Juta';
};
</script>

<style scoped>
.modal {
    display: none;
    position: fixed;
    inset: 0;
    z-index: 200;
    background: rgba(0, 0, 0, 0.72);
    align-items: flex-start;
    justify-content: center;
    padding: 40px 18px;
    overflow-y: auto;
}
.modal.open {
    display: flex;
}
.mbox {
    background: #151515;
    border: 1px solid #2E2E2E;
    border-radius: 12px;
    width: 100%;
    max-width: 560px;
    padding: 20px 22px 18px;
    box-shadow: 0 24px 70px rgba(0, 0, 0, 0.6);
}
.mhd {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 14px;
}
.mtkr {
    font-size: 22px;
    font-weight: 700;
    letter-spacing: -.01em;
    color: #46C46E;
}
.mnm {
    font-size: 12px;
    color: #7C7C76;
    margin-top: 3px;
}
.mx {
    background: transparent;
    border: none;
    color: #7C7C76;
    font-size: 26px;
    line-height: 1;
    cursor: pointer;
    padding: 0 2px;
}
.mx:hover {
    color: #EAEAE7;
}
.mprice {
    display: flex;
    align-items: baseline;
    gap: 12px;
    margin-top: 14px;
    flex-wrap: wrap;
}
.mprice .p {
    font-size: 26px;
    font-weight: 700;
    color: #EAEAE7;
}
.mprice .c {
    font-size: 14px;
    font-weight: 600;
}
.up { color: #46C46E; }
.dn { color: #E2705C; }
.mstat {
    font-size: 10.5px;
    color: #7C7C76;
}

.mmets {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 1px;
    background: #242424;
    border: 1px solid #242424;
    border-radius: 9px;
    overflow: hidden;
    margin-top: 16px;
}
.mmet {
    background: #101010;
    padding: 10px 12px;
    display: flex;
    flex-direction: column;
    gap: 3px;
}
.mmet .k {
    font-size: 9px;
    letter-spacing: .1em;
    text-transform: uppercase;
    color: #7C7C76;
    font-weight: 600;
}
.mmet .v {
    font-size: 13px;
    font-weight: 600;
    color: #EAEAE7;
}

.mgrp {
    margin-top: 16px;
}
.mglab {
    font-size: 9.5px;
    letter-spacing: .14em;
    text-transform: uppercase;
    color: #7C7C76;
    font-weight: 600;
    margin-bottom: 8px;
}
.mchips {
    display: flex;
    flex-wrap: wrap;
    gap: 7px;
}
.mchip {
    display: flex;
    flex-direction: column;
    gap: 2px;
    padding: 7px 11px;
    border-radius: 7px;
    font-size: 11.5px;
    font-weight: 600;
    border: 1px solid #2E2E2E;
    background: #101010;
    color: #B6B6B0;
}
.mchip i {
    font-style: normal;
    font-size: 9px;
    color: #565651;
    font-weight: 400;
    letter-spacing: .04em;
}
.mchip.c1 {
    border-color: #2E9E55;
    background: rgba(70, 196, 110, 0.12);
    color: #46C46E;
}
.mchip.c3 {
    border-color: rgba(217, 155, 62, 0.32);
    background: rgba(217, 155, 62, 0.12);
    color: #D99B3E;
}

.mfoot {
    margin-top: 16px;
    padding-top: 12px;
    border-top: 1px solid #242424;
    font-size: 10.5px;
    color: #565651;
}
</style>
