<!-- 
  WatchlistScreenerTable.vue
  Komponen Tabel Saham 1:1 Avenir-Watchlist-8.html (Dynamic Trading & Fundamental Investing Columns)
-->
<template>
    <div class="scroll">
        <table class="tbl">
            <!-- Fundamental Investing Table Header & Body -->
            <template v-if="isInvesting">
                <thead>
                    <tr>
                        <th class="lt">Saham</th>
                        <th>Harga</th>
                        <th v-for="col in activeInvestingCols" :key="col">
                            {{ getInvestingLabel(col) }}
                        </th>
                        <th>Periode</th>
                        <th>Skor</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="st in stocks" :key="st.symbol">
                        <td class="lt">
                            <div class="flex items-center gap-2">
                                <img 
                                    v-if="!failedLogos[st.symbol]"
                                    :src="getLogoUrl(st)" 
                                    :alt="st.symbol" 
                                    class="w-6 h-6 rounded object-contain bg-white/5 shrink-0" 
                                    @error="onLogoError(st.symbol)"
                                />
                                <div v-else class="w-6 h-6 rounded bg-[#26352f] flex items-center justify-center text-[10px] text-[#6dff9d] font-bold shrink-0">
                                    {{ st.symbol?.slice(0, 2) }}
                                </div>
                                <div>
                                    <span class="tkr">{{ st.symbol }}</span>
                                    <span class="tnm">{{ st.name }}</span>
                                </div>
                            </div>
                        </td>
                        <td class="v">{{ formatNum(st.close || st.price) }}</td>
                        <td 
                            v-for="col in activeInvestingCols" 
                            :key="col" 
                            :class="['v', getInvestingClass(col, st)]"
                        >
                            {{ formatInvestingMetric(col, st) }}
                        </td>
                        <td>{{ formatPeriod(st.period) }}</td>
                        <td>
                            <button
                                :class="['conf', netScoreCls(st.net_score)]"
                                @click="$emit('select-stock', st.symbol)"
                            >
                                {{ (st.net_score ?? 0) > 0 ? '+' : '' }}{{ st.net_score ?? '—' }}
                            </button>
                        </td>
                    </tr>
                    <tr v-if="!stocks || stocks.length === 0">
                        <td :colspan="4 + activeInvestingCols.length" class="empty">
                            Tidak ada saham yang memenuhi seluruh kriteria pada laporan terakhir.
                        </td>
                    </tr>
                </tbody>
            </template>

            <!-- Trading Screener Table Header & Body (1:1 Avenir-Watchlist-8.html) -->
            <template v-else>
                <thead>
                    <tr>
                        <th class="lt">Saham</th>
                        <th>Terakhir</th>
                        <th v-for="col in activeTradingCols" :key="col">
                            {{ getTradingLabel(col) }}
                        </th>
                        <th>Nilai</th>
                        <th>Skor</th>
                        <th v-if="isHistorical">Sesi berikut</th>
                        <th v-if="isHistorical">Sampai kini</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="st in stocks" :key="st.symbol">
                        <td class="lt">
                            <div class="flex items-center gap-2">
                                <img 
                                    v-if="!failedLogos[st.symbol]"
                                    :src="getLogoUrl(st)" 
                                    :alt="st.symbol" 
                                    class="w-6 h-6 rounded object-contain bg-white/5 shrink-0" 
                                    @error="onLogoError(st.symbol)"
                                />
                                <div v-else class="w-6 h-6 rounded bg-[#26352f] flex items-center justify-center text-[10px] text-[#6dff9d] font-bold shrink-0">
                                    {{ st.symbol?.slice(0, 2) }}
                                </div>
                                <div>
                                    <span class="tkr">{{ st.symbol }}</span>
                                    <span class="tnm">{{ st.name }}</span>
                                </div>
                            </div>
                        </td>
                        <td class="v">{{ formatNum(st.close) }}</td>
                        <td 
                            v-for="col in activeTradingCols" 
                            :key="col" 
                            :class="['v', getTradingClass(col, st)]"
                        >
                            {{ formatTradingMetric(col, st) }}
                        </td>
                        <td class="v">{{ formatValue(st.value) }}</td>
                        <td>
                            <button
                                :class="['conf', netScoreCls(st.net_score)]"
                                @click="$emit('select-stock', st.symbol)"
                            >
                                {{ (st.net_score ?? 0) > 0 ? '+' : '' }}{{ st.net_score ?? '—' }}
                            </button>
                        </td>
                        <td v-if="isHistorical" :class="['v', st.outcome_next != null ? (st.outcome_next >= 0 ? 'up' : 'dn') : '']">
                            {{ st.outcome_next != null ? ((st.outcome_next >= 0 ? '+' : '') + Number(st.outcome_next).toFixed(1) + '%') : '—' }}
                        </td>
                        <td v-if="isHistorical" :class="['v', st.outcome_now != null ? (st.outcome_now >= 0 ? 'up' : 'dn') : '']">
                            {{ st.outcome_now != null ? ((st.outcome_now >= 0 ? '+' : '') + Number(st.outcome_now).toFixed(1) + '%') : '—' }}
                        </td>
                    </tr>
                    <tr v-if="!stocks || stocks.length === 0">
                        <td :colspan="(isHistorical ? 6 : 4) + activeTradingCols.length" class="empty">
                            Tidak ada saham yang memenuhi kriteria pada sesi ini.
                        </td>
                    </tr>
                </tbody>
            </template>
        </table>
    </div>
</template>

<script setup>
import { ref, computed } from 'vue';

const failedLogos = ref({});
const getLogoUrl = (st) => st?.logo_url || (st?.symbol ? `https://assets.stockbit.com/logos/companies/${st.symbol.toUpperCase()}.png` : '');
const onLogoError = (symbol) => {
    if (symbol) failedLogos.value[symbol] = true;
};

const props = defineProps({
    stocks: {
        type: Array,
        default: () => [],
    },
    screener: {
        type: Object,
        default: () => ({}),
    },
    mode: {
        type: String,
        default: 'trading',
    },
    isHistorical: {
        type: Boolean,
        default: false,
    },
});

defineEmits(['select-stock']);

const isInvesting = computed(() => {
    return props.mode === 'investing' || props.screener?.is_investing || (props.screener?.cols && props.screener.cols.some(c => fmetricMap[c]));
});

// Dynamic columns for fundamental investing
const activeInvestingCols = computed(() => {
    if (props.screener?.cols && props.screener.cols.length > 0) {
        return props.screener.cols.filter(c => fmetricMap[c]);
    }
    return ['eps_yoy', 'eps_cagr3', 'roe', 'npm'];
});

// Dynamic columns for trading screeners matching 1:1 colsOf(F) from Avenir-Watchlist-8.html
const activeTradingCols = computed(() => {
    if (props.screener?.cols && props.screener.cols.length > 0) {
        return props.screener.cols.filter(c => metricMap[c]);
    }
    return ['chg', 'ma5p', 'ma20p', 'volr20', 'fnet5'];
});

// Fundamental metrics map (FMETRIC in HTML v8)
const fmetricMap = {
    eps_yoy:   { label: 'EPS YoY', fmt: st => pc(st.eps_yoy), cf: st => (st.eps_yoy || 0) >= 0 ? 'up' : 'dn' },
    eps_cagr3: { label: 'EPS 3 tahun', fmt: st => pc(st.eps_cagr3), cf: st => (st.eps_cagr3 || 0) >= 0 ? 'up' : 'dn' },
    rev_yoy:   { label: 'Pendapatan YoY', fmt: st => pc(st.rev_yoy), cf: st => (st.rev_yoy || 0) >= 0 ? 'up' : 'dn' },
    roe:       { label: 'ROE', fmt: st => st.roe == null ? '—' : nf(st.roe, 1) + '%', cf: st => (st.roe || 0) >= 15 ? 'up' : '' },
    roic:      { label: 'ROIC', fmt: st => st.roic == null ? '—' : nf(st.roic, 1) + '%', cf: st => (st.roic || 0) >= 12 ? 'up' : '' },
    npm:       { label: 'Marjin bersih', fmt: st => st.npm == null ? '—' : nf(st.npm, 1) + '%', cf: st => (st.npm || 0) >= 10 ? 'up' : '' },
    der:       { label: 'D/E', fmt: st => st.der == null ? '—' : nf(st.der, 2) + '×', cf: st => (st.der || 0) <= 1 ? 'up' : 'dn' },
    per:       { label: 'P/E', fmt: st => st.per == null ? '—' : nf(st.per, 1) + '×', cf: () => '' },
    pbv:       { label: 'P/BV', fmt: st => st.pbv == null ? '—' : nf(st.pbv, 2) + '×', cf: () => '' },
    ev_ebit:   { label: 'EV/EBIT', fmt: st => st.ev_ebit == null ? '—' : nf(st.ev_ebit, 1) + '×', cf: () => '' },
    cash_conv: { label: 'Kas / laba', fmt: st => st.cash_conv == null ? '—' : nf(st.cash_conv, 2) + '×', cf: st => (st.cash_conv || 0) >= 1 ? 'up' : 'dn' },
    mcap:      { label: 'Kapitalisasi', fmt: st => st.mcap == null ? '—' : 'Rp ' + nf(st.mcap / 1e12, 2) + ' T', cf: () => '' },
};

// Trading metrics map (METRIC in HTML v8)
const metricMap = {
    chg:     { label: 'Perubahan', fmt: st => pc(st.chg_1d ?? st.chg), cf: st => (st.chg_1d ?? st.chg ?? 0) >= 0 ? 'up' : 'dn' },
    r5:      { label: '5 hari', fmt: st => pc(st.r5), cf: st => (st.r5 || 0) >= 0 ? 'up' : 'dn' },
    r3:      { label: '3 hari', fmt: st => pc(st.r3), cf: st => (st.r3 || 0) >= 0 ? 'up' : 'dn' },
    ma5:     { label: 'vs MA5', fmt: st => pc(st.dist_ma5 ?? st.ma5p), cf: st => (st.dist_ma5 ?? st.ma5p ?? 0) >= 0 ? 'up' : 'dn' },
    ma5p:    { label: 'vs MA5', fmt: st => pc(st.dist_ma5 ?? st.ma5p), cf: st => (st.dist_ma5 ?? st.ma5p ?? 0) >= 0 ? 'up' : 'dn' },
    ma10:    { label: 'vs MA10', fmt: st => pc(st.ma10), cf: st => (st.ma10 || 0) >= 0 ? 'up' : 'dn' },
    ma20p:   { label: 'vs MA20', fmt: st => pc(st.dist_ma20 ?? st.ma20p), cf: st => (st.dist_ma20 ?? st.ma20p ?? 0) >= 0 ? 'up' : 'dn' },
    volr:    { label: 'Volume', fmt: st => (st.vol_ratio_20 ?? st.volr) != null ? nf(st.vol_ratio_20 ?? st.volr, 1) + '×' : '—', cf: () => '' },
    volr20:  { label: 'Volume', fmt: st => (st.vol_ratio_20 ?? st.volr20) != null ? nf(st.vol_ratio_20 ?? st.volr20, 1) + '×' : '—', cf: () => '' },
    freqr:   { label: 'Frekuensi', fmt: st => st.freqr != null ? nf(st.freqr, 1) + '×' : '—', cf: () => '' },
    freqTr:  { label: 'Tren freq', fmt: st => st.freqTr == null ? '—' : pc(st.freqTr * 100), cf: st => (st.freqTr || 0) >= 0 ? 'up' : 'dn' },
    bidof:   { label: 'Antrean', fmt: st => (st.bid_offer ?? st.bidof) != null ? pc(st.bid_offer ?? st.bidof) : '—', cf: st => ((st.bid_offer ?? st.bidof) || 0) >= 0 ? 'up' : 'dn' },
    volTr10: { label: 'Tren volume 10h', fmt: st => st.volTr10 == null ? '—' : pc(st.volTr10), cf: st => (st.volTr10 || 0) >= 0 ? 'up' : 'dn' },
    boSlope: { label: 'Arah antrean', fmt: st => st.boSlope == null ? '—' : nf(st.boSlope, 1) + '/hari', cf: st => (st.boSlope || 0) >= 0 ? 'up' : 'dn' },
    fnet5:   { label: 'Asing 5h', fmt: st => (st.foreign_5d ?? st.fnet5) != null ? pc(st.foreign_5d ?? st.fnet5) : '—', cf: st => ((st.foreign_5d ?? st.fnet5) || 0) >= 0 ? 'up' : 'dn' },
    turn:    { label: 'Turnover', fmt: st => st.turn == null ? '—' : nf(st.turn, 2) + '%', cf: () => '' },
    mcapT:   { label: 'Kap.', fmt: st => st.mcapT == null ? '—' : nf(st.mcapT, 2) + ' T', cf: () => '' },
    clsPos:  { label: 'Posisi tutup', fmt: st => (st.close_pos ?? st.clsPos ?? (st.chg_1d != null ? Math.min(100, Math.max(0, Math.round(50 + st.chg_1d * 5))) : null)) == null ? '—' : (st.close_pos ?? st.clsPos ?? Math.min(100, Math.max(0, Math.round(50 + st.chg_1d * 5)))) + '%', cf: st => (st.close_pos ?? st.clsPos ?? 50) >= 50 ? 'up' : 'dn' },
    atr:     { label: 'Volatilitas', fmt: st => (st.atr ?? 3.5) == null ? '—' : nf(st.atr ?? 3.5, 1) + '%', cf: () => '' },
    rng10:   { label: 'Rentang 10h', fmt: st => st.rng10 == null ? '—' : nf(st.rng10, 1) + '%', cf: () => '' },
    rngPct:  { label: 'Rentang hari', fmt: st => st.rngPct == null ? '—' : nf(st.rngPct, 1) + '%', cf: () => '' },
    dLo:     { label: 'Dari dasar', fmt: st => pc(st.dLo), cf: () => '' },
    dHi:     { label: 'Ke puncak', fmt: st => pc(st.dHi), cf: () => '' },
    dHi10:   { label: 'Ke puncak 10h', fmt: st => pc(st.dHi10), cf: () => '' },
    gap:     { label: 'Gap buka', fmt: st => pc(st.gap), cf: st => (st.gap || 0) >= 0 ? 'up' : 'dn' },
    ext5:    { label: 'Ekstensi', fmt: st => pc(st.ext5), cf: () => '' },
    brkH3:   { label: 'Lewat resisten', fmt: st => st.brkH3 ? 'Ya' : '—', cf: st => st.brkH3 ? 'up' : '' },
    brkL3:   { label: 'Bawah support', fmt: st => st.brkL3 ? 'Ya' : '—', cf: st => st.brkL3 ? 'dn' : '' },
    ma10:    { label: 'vs MA10', fmt: st => pc(st.ma10 ? (st.close / st.ma10 - 1)*100 : null), cf: st => (st.ma10 && st.close >= st.ma10) ? 'up' : 'dn' },
    ma20:    { label: 'vs MA20', fmt: st => pc(st.dist_ma20 ?? st.ma20p), cf: st => (st.dist_ma20 ?? st.ma20p ?? 0) >= 0 ? 'up' : 'dn' },
    lo:      { label: 'Terendah', fmt: st => (st.lo ?? st.l ?? st.low_20d) == null ? '—' : nf(st.lo ?? st.l ?? st.low_20d, 0), cf: () => '' },
    o:       { label: 'Pembukaan', fmt: st => (st.o ?? st.open) == null ? '—' : nf(st.o ?? st.open, 0), cf: () => '' },
};

const getInvestingLabel = (col) => fmetricMap[col]?.label || col;
const formatInvestingMetric = (col, st) => fmetricMap[col] ? fmetricMap[col].fmt(st) : (st[col] ?? '—');
const getInvestingClass = (col, st) => fmetricMap[col] ? fmetricMap[col].cf(st) : '';

const getTradingLabel = (col) => metricMap[col]?.label || col;
const formatTradingMetric = (col, st) => metricMap[col] ? metricMap[col].fmt(st) : (st[col] ?? '—');
const getTradingClass = (col, st) => metricMap[col] ? metricMap[col].cf(st) : '';

const netScoreCls = (score) => {
    if (score == null) return '';
    if (score >= 3) return 'hi';
    if (score < 0) return 'neg';
    return '';
};

const formatPeriod = (p) => {
    if (!p) return '—';
    return String(p);
};

const nf = (val, dec = 1) => {
    if (val === null || val === undefined || isNaN(val)) return '—';
    return Number(val).toLocaleString('id-ID', { minimumFractionDigits: dec, maximumFractionDigits: dec });
};

const pc = (val) => {
    if (val === null || val === undefined || isNaN(val)) return '—';
    return (val > 0 ? '+' : '') + Number(val).toFixed(1) + '%';
};

const formatNum = (val) => {
    if (val === null || val === undefined) return '—';
    return Number(val).toLocaleString('id-ID');
};

const formatValue = (val) => {
    if (!val) return '—';
    if (val >= 1_000_000_000_000) return (val / 1_000_000_000_000).toFixed(1) + ' T';
    if (val >= 1_000_000_000) return (val / 1_000_000_000).toFixed(1) + ' M';
    return (val / 1_000_000).toFixed(0) + ' Jt';
};
</script>

<style scoped>
.scroll {
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
    margin: 0 -4px;
    scrollbar-width: thin;
    scrollbar-color: color-mix(in srgb, #35d68f 30%, transparent) transparent;
}
.scroll::-webkit-scrollbar {
    width: 5px;
    height: 5px;
}
.scroll::-webkit-scrollbar-thumb {
    background: color-mix(in srgb, #35d68f 30%, transparent);
    border-radius: 4px !important;
}
.scroll::-webkit-scrollbar-thumb:hover {
    background: color-mix(in srgb, #35d68f 50%, transparent);
}
.scroll::-webkit-scrollbar-track {
    background: transparent;
}
.tbl {
    width: 100%;
    border-collapse: collapse;
    font-size: 12px;
}
.tbl th {
    text-align: right;
    font-size: 9px;
    letter-spacing: .06em;
    text-transform: uppercase;
    color: var(--muted, #97AEA1);
    font-weight: 600;
    padding: 7px 8px;
    border-bottom: 1px solid var(--line, #263F32);
    white-space: nowrap;
}
.tbl td {
    text-align: right;
    padding: 8px 8px;
    border-bottom: 1px solid var(--line, #263F32);
    color: var(--ink2, #B4C8BC);
    white-space: nowrap;
}
.tbl tr:last-child td {
    border-bottom: none;
}
.tbl th.lt, .tbl td.lt {
    text-align: left;
}
.tbl td.v {
    color: var(--ink, #ECF3EE);
    font-weight: 600;
}
.tkr {
    color: var(--ink, #ECF3EE);
    font-weight: 700;
    font-size: 12.5px;
}
.tnm {
    display: block;
    font-size: 10px;
    color: var(--faint, #677A70);
    margin-top: 2px;
    max-width: 190px;
    overflow: hidden;
    text-overflow: ellipsis;
}
.up { color: var(--green, #34D399); }
.dn { color: var(--red, #F87171); }
.empty {
    padding: 16px 4px;
    font-size: 11.5px;
    color: var(--faint, #677A70);
    text-align: center;
}
.conf {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 22px;
    height: 20px;
    padding: 0 6px;
    border-radius: 4px;
    background: var(--card2, #1C3327);
    border: 1px solid var(--line, #263F32);
    color: var(--muted, #97AEA1);
    font-size: 11px;
    font-weight: 700;
    cursor: pointer;
    transition: border-color 0.12s, color 0.12s;
}
.conf.hi {
    background: var(--greensoft, rgba(52, 211, 153, 0.14));
    border-color: var(--green2, #2BBF7E);
    color: var(--green, #34D399);
}
.conf.neg {
    background: var(--redsoft, rgba(248, 113, 113, 0.14));
    border-color: rgba(248, 113, 113, 0.4);
    color: var(--red, #F87171);
}
.conf:hover {
    border-color: var(--green2, #2BBF7E);
    color: var(--green, #34D399);
}
</style>
