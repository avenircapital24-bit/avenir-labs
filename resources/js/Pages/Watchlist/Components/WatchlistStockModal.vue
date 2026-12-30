<!-- 
  WatchlistStockModal.vue
  Komponen Modal Stock Detail 1:1 Avenir-Watchlist-8.html
-->
<template>
    <div v-if="show" class="modal open" @click.self="$emit('close')">
        <div class="mbox">
            <div class="mhd">
                <div class="flex items-center gap-3">
                    <img 
                        v-if="stockData?.symbol && !imgError"
                        :src="stockData.logo_url || `https://assets.stockbit.com/logos/companies/${stockData.symbol.toUpperCase()}.png`" 
                        :alt="stockData?.symbol" 
                        class="w-7 h-7 rounded object-contain bg-white/5 shrink-0" 
                        @error="imgError = true"
                    />
                    <div v-else-if="stockData?.symbol" class="w-7 h-7 rounded bg-[#26352f] flex items-center justify-center text-[11px] text-[#6dff9d] font-bold shrink-0">
                        {{ stockData.symbol.slice(0, 2) }}
                    </div>
                    <div>
                        <div class="mtkr">{{ stockData?.symbol }}</div>
                        <div class="mnm">{{ stockData?.name }}</div>
                    </div>
                </div>
                <button class="mx" @click="$emit('close')">&times;</button>
            </div>

            <div v-if="loading" class="mstat" style="padding: 20px 0; text-align: center;">Memuat rincian sinyal saham...</div>
            <div v-else-if="stockData">
                <!-- Price & Score Header -->
                <div class="mprice">
                    <span class="p">Rp {{ formatNum(stockData.close) }}</span>
                    <span :class="['c', (stockData.chg_1d ?? 0) >= 0 ? 'up' : 'dn']">
                        {{ formatPct(stockData.chg_1d, 2) }}
                    </span>
                    <span :class="['conf', netScoreClass(stockData.net_score)]">
                        skor {{ stockData.net_score > 0 ? '+' : '' }}{{ stockData.net_score }}
                    </span>
                    <span class="mstat" v-if="stockData.entry">
                        <template v-if="stockData.entry.pending">
                            masuk konsensus: buka sesi berikutnya
                        </template>
                        <template v-else>
                            masuk konsensus {{ stockData.entry.date }} · hari ke-{{ (stockData.entry.days || 0) + 1 }}
                            <template v-if="stockData.entry.ret != null">
                                · <span :class="stockData.entry.ret >= 0 ? 'up' : 'dn'">{{ formatPct(stockData.entry.ret, 2) }}</span> {{ stockData.entry.basis === 'close' ? 'sejak penutupan hari itu' : 'sejak masuk' }}
                            </template>
                        </template>
                    </span>
                </div>

                <!-- 12 Key Technical Metrics Grid -->
                <div class="mmets">
                    <div class="mmet">
                        <span class="k">vs MA5</span>
                        <span :class="['v', (stockData.metrics?.dist_ma5 || 0) >= 0 ? 'up' : 'dn']">
                            {{ formatPct(stockData.metrics?.dist_ma5) }}
                        </span>
                    </div>
                    <div class="mmet">
                        <span class="k">vs MA20</span>
                        <span :class="['v', (stockData.metrics?.dist_ma20 || 0) >= 0 ? 'up' : 'dn']">
                            {{ formatPct(stockData.metrics?.dist_ma20) }}
                        </span>
                    </div>
                    <div class="mmet">
                        <span class="k">Volume</span>
                        <span class="v">{{ stockData.metrics?.vol_ratio_20 != null ? stockData.metrics.vol_ratio_20 + '× rata-rata' : '—' }}</span>
                    </div>
                    <div class="mmet">
                        <span class="k">Nilai</span>
                        <span class="v">Rp {{ formatVal(stockData.metrics?.value) }}</span>
                    </div>
                    <div class="mmet">
                        <span class="k">Return 5 hari</span>
                        <span :class="['v', (stockData.metrics?.r5_pct || 0) >= 0 ? 'up' : 'dn']">
                            {{ formatPct(stockData.metrics?.r5_pct) }}
                        </span>
                    </div>
                    <div class="mmet">
                        <span class="k">Volatilitas 20 hari</span>
                        <span class="v">{{ stockData.metrics?.atr_pct != null ? stockData.metrics.atr_pct + '%' : '—' }}</span>
                    </div>
                    <div class="mmet" v-if="stockData.metrics?.bid_offer != null">
                        <span class="k">Antrean beli vs jual</span>
                        <span :class="['v', (stockData.metrics?.bid_offer || 0) >= 0 ? 'up' : 'dn']">
                            {{ formatPct(stockData.metrics?.bid_offer) }}
                        </span>
                    </div>
                    <div class="mmet" v-if="stockData.metrics?.foreign_5d != null">
                        <span class="k">Arus asing 5 hari</span>
                        <span :class="['v', (stockData.metrics?.foreign_5d || 0) >= 0 ? 'up' : 'dn']">
                            {{ formatPct(stockData.metrics?.foreign_5d) }} dari volume
                        </span>
                    </div>
                    <div class="mmet" v-if="stockData.metrics?.freq_trend != null">
                        <span class="k">Tren frekuensi</span>
                        <span :class="['v', (stockData.metrics?.freq_trend || 0) >= 0 ? 'up' : 'dn']">
                            {{ formatPct(stockData.metrics?.freq_trend) }}
                        </span>
                    </div>
                    <div class="mmet">
                        <span class="k">Posisi tutup dalam rentang</span>
                        <span class="v">{{ stockData.metrics?.cls_pos != null ? stockData.metrics.cls_pos + '%' : '—' }}</span>
                    </div>
                    <div class="mmet">
                        <span class="k">Turnover</span>
                        <span class="v">{{ stockData.metrics?.turnover != null ? stockData.metrics.turnover + '% saham beredar' : '—' }}</span>
                    </div>
                    <div class="mmet" v-if="stockData.metrics?.mcap_t != null">
                        <span class="k">Kapitalisasi</span>
                        <span class="v">Rp {{ stockData.metrics?.mcap_t }} T</span>
                    </div>
                </div>

                <!-- Area Entri & Target (Hanya jika levels tersedia & skor >= 3) -->
                <div class="mgrp" v-if="showLevels">
                    <div class="mglab">Area entri & target</div>
                    <div class="mmets">
                        <div class="mmet">
                            <span class="k">Area entri</span>
                            <span class="v">{{ formatNum(stockData.levels.dari) }} – {{ formatNum(stockData.levels.sampai) }}</span>
                        </div>
                        <div class="mmet">
                            <span class="k">Penilaian area</span>
                            <span :class="['v', levelTagClass(stockData.levels.status)]">
                                {{ levelTagLabel(stockData.levels.status) }}
                            </span>
                        </div>
                        <div class="mmet">
                            <span class="k">Target 1 (1,5× volatilitas)</span>
                            <span class="v up">
                                {{ formatNum(stockData.levels.tp1) }}
                                <small>({{ calcPct(stockData.levels.tp1, stockData.close) }})</small>
                            </span>
                        </div>
                        <div class="mmet">
                            <span class="k">Target 2 (3× volatilitas)</span>
                            <span class="v up">
                                {{ formatNum(stockData.levels.tp2) }}
                                <small>({{ calcPct(stockData.levels.tp2, stockData.close) }})</small>
                            </span>
                        </div>
                        <div class="mmet">
                            <span class="k">Batas risiko</span>
                            <span class="v dn">
                                {{ formatNum(stockData.levels.batas) }}
                                <small>({{ calcPct(stockData.levels.batas, stockData.close) }})</small>
                            </span>
                        </div>
                        <div class="mmet">
                            <span class="k">Volatilitas harian</span>
                            <span class="v">{{ stockData.levels.atr }}%</span>
                        </div>
                    </div>
                    <div class="mfoot" style="border:none; padding-top:8px;">
                        {{ levelTagTitle(stockData.levels.status) }}
                    </div>
                </div>

                <!-- Grouped Matched Screeners Chips -->
                <div class="mgrp" v-if="utamaScreeners.length">
                    <div class="mglab">Layak ditelusuri</div>
                    <div class="mchips">
                        <div v-for="m in utamaScreeners" :key="m.id" class="mchip c1">
                            <span>{{ m.name }}</span>
                            <i>{{ m.section }} · Tier {{ m.tier }}</i>
                        </div>
                    </div>
                </div>

                <div class="mgrp" v-if="dukungScreeners.length">
                    <div class="mglab">Pantau dulu</div>
                    <div class="mchips">
                        <div v-for="m in dukungScreeners" :key="m.id" class="mchip c2">
                            <span>{{ m.name }}</span>
                            <i>{{ m.section }} · Tier {{ m.tier }}</i>
                        </div>
                    </div>
                </div>

                <div class="mgrp" v-if="peringatanScreeners.length">
                    <div class="mglab">Sebaiknya dihindari</div>
                    <div class="mchips">
                        <div v-for="m in peringatanScreeners" :key="m.id" class="mchip c3">
                            <span>{{ m.name }}</span>
                            <i>{{ m.section }} · Tier {{ m.tier }}</i>
                        </div>
                    </div>
                </div>

                <div class="mfoot">
                    Penutupan {{ stockData.trade_date || 'terbaru' }} · dari {{ stockData.confirmations || stockData.matched?.length || 0 }} screener yang dijalankan
                </div>
            </div>
        </div>
    </div>
</template>

<script setup>
import { ref, computed, watch } from 'vue';

const props = defineProps({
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

const imgError = ref(false);
watch(() => props.stockData, () => {
    imgError.value = false;
});

const showLevels = computed(() => {
    return props.stockData?.levels && (props.stockData?.net_score || 0) >= 3;
});

const utamaScreeners = computed(() => {
    return (props.stockData?.matched || []).filter(m => !m.is_warning && m.tier === 1);
});

const dukungScreeners = computed(() => {
    return (props.stockData?.matched || []).filter(m => !m.is_warning && m.tier !== 1);
});

const peringatanScreeners = computed(() => {
    return (props.stockData?.matched || []).filter(m => m.is_warning);
});

const formatNum = (val) => {
    if (val === null || val === undefined) return '0';
    return Number(val).toLocaleString('id-ID');
};

const formatPct = (val, decimals = 1) => {
    if (val === null || val === undefined || val === '') return '—';
    const num = typeof val === 'number' ? val : parseFloat(String(val).replace(/[^0-9.-]/g, ''));
    if (isNaN(num)) return '—';
    const sign = num > 0 ? '+' : '';
    return `${sign}${num.toFixed(decimals)}%`;
};

const formatVal = (val) => {
    if (!val) return '—';
    if (val >= 1_000_000_000_000) return (val / 1_000_000_000_000).toFixed(1) + ' T';
    if (val >= 1_000_000_000) return (val / 1_000_000_000).toFixed(1) + ' M';
    return (val / 1_000_000).toFixed(0) + ' Juta';
};

const netScoreClass = (score) => {
    if (score >= 3) return 'hi';
    if (score < 0) return 'neg';
    return '';
};

const levelTagClass = (status) => {
    if (status === 'ideal') return 'lv-ok';
    if (status === 'melar') return 'lv-far';
    return 'lv-mid';
};

const levelTagLabel = (status) => {
    if (status === 'ideal') return 'area ideal';
    if (status === 'melar') return 'sudah melar';
    return 'masih wajar';
};

const levelTagTitle = (status) => {
    if (status === 'ideal') return 'harga masih menempel di rata-rata 5 hari';
    if (status === 'melar') return 'lebih dari 7% di atas MA5 — pada pengujian, masuk di kondisi ini berakhir impas';
    return 'jarak ke rata-rata 5 hari belum ekstrem';
};

const calcPct = (target, current) => {
    if (!target || !current) return '0.0%';
    const pct = ((target / current) - 1) * 100;
    return (pct >= 0 ? '+' : '') + pct.toFixed(1) + '%';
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
    scrollbar-width: thin;
    scrollbar-color: #24362c transparent;
}
.modal::-webkit-scrollbar {
    width: 7px;
    height: 7px;
}
.modal::-webkit-scrollbar-thumb {
    background: #24362c;
    border-radius: 4px;
}
.modal::-webkit-scrollbar-thumb:hover {
    background: #35d68f;
}
.modal::-webkit-scrollbar-track {
    background: transparent;
}
.modal.open {
    display: flex;
}
.mbox {
    background: var(--card, var(--bg, #08110D));
    border: 1px solid var(--line, #263F32);
    border-radius: 4px;
    width: 100%;
    max-width: 580px;
    padding: 20px 22px 18px;
    box-shadow: none;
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
    color: var(--ink, #E6EFE9);
}
.mnm {
    font-size: 12px;
    color: var(--muted, #8DA79A);
    margin-top: 3px;
}
.mx {
    background: transparent;
    border: none;
    color: var(--muted, #8DA79A);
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
    gap: 10px;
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
.conf {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 2px 8px;
    border-radius: 4px;
    background: var(--card2, #1C3327);
    border: 1px solid var(--line, #263F32);
    color: var(--muted, #97AEA1);
    font-size: 11px;
    font-weight: 700;
}
.conf.hi  { background: var(--greensoft, rgba(52, 211, 153, 0.14)); border-color: var(--green2, #2BBF7E); color: var(--green, #34D399); }
.conf.neg { background: var(--redsoft, rgba(248, 113, 113, 0.14)); border-color: rgba(248,113,113,.4); color: var(--red, #F87171); }

.up { color: var(--green, #34D399); }
.dn { color: var(--red, #F87171); }
.mstat {
    font-size: 10.5px;
    color: var(--muted, #97AEA1);
    width: 100%;
    margin-top: 4px;
}

.mmets {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 1px;
    background: var(--line, #263F32);
    border: 1px solid var(--line, #263F32);
    border-radius: 4px;
    overflow: hidden;
    margin-top: 16px;
}
.mmet {
    background: var(--inset, #0E1B15);
    padding: 9px 12px;
    display: flex;
    flex-direction: column;
    gap: 3px;
}
.mmet .k {
    font-size: 9px;
    letter-spacing: .1em;
    text-transform: uppercase;
    color: var(--muted, #97AEA1);
    font-weight: 600;
}
.mmet .v {
    font-size: 12.5px;
    font-weight: 600;
    color: var(--ink, #ECF3EE);
}
.mmet .v small {
    font-size: 10px;
    font-weight: 400;
    margin-left: 4px;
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
    border-radius: 4px;
    font-size: 11.5px;
    font-weight: 600;
    border: 1px solid var(--line, #263F32);
    background: var(--inset, #0E1B15);
    color: var(--ink2, #B4C8BC);
}
.mchip i {
    font-style: normal;
    font-size: 9px;
    color: var(--faint, #677A70);
    font-weight: 400;
    letter-spacing: .04em;
}
.mchip.c1 {
    border-color: var(--green2, #2BBF7E);
    background: var(--greensoft, rgba(52, 211, 153, 0.14));
    color: var(--green, #34D399);
}
.mchip.c2 {
    border-color: var(--line, #263F32);
    background: var(--inset, #0E1B15);
    color: var(--ink2, #B4C8BC);
}
.mchip.c3 {
    border-color: rgba(251, 191, 36, 0.32);
    background: rgba(251, 191, 36, 0.12);
    color: var(--amber, #FBBF24);
}

.lv-ok { color: var(--green, #34D399); }
.lv-mid { color: var(--muted, #97AEA1); }
.lv-far { color: var(--amber, #FBBF24); }

.mfoot {
    margin-top: 16px;
    padding-top: 12px;
    border-top: 1px solid var(--line, #263F32);
    font-size: 10.5px;
    color: var(--faint, #677A70);
}
</style>
