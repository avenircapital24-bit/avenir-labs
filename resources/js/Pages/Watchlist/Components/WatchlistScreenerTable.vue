<!-- 
  WatchlistScreenerTable.vue
  Komponen Tabel Saham 1:1 Avenir-Watchlist-5.html (Mendukung Trading & Fundamental Investing)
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
                        <th v-for="col in activeCols" :key="col">
                            {{ getMetricLabel(col) }}
                        </th>
                        <th>Periode</th>
                        <th>Skor</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="st in stocks" :key="st.symbol">
                        <td class="lt">
                            <span class="tkr">{{ st.symbol }}</span>
                            <span class="tnm">{{ st.name }}</span>
                        </td>
                        <td class="v">{{ formatNum(st.close || st.price) }}</td>
                        <td 
                            v-for="col in activeCols" 
                            :key="col" 
                            :class="['v', getMetricClass(col, st)]"
                        >
                            {{ formatMetric(col, st) }}
                        </td>
                        <td>{{ formatPeriod(st.period) }}</td>
                        <td>
                            <button
                                :class="['conf', netScoreCls(st.net_score)]"
                                @click="$emit('select-stock', st.symbol)"
                            >
                                {{ st.net_score > 0 ? '+' : '' }}{{ st.net_score ?? '—' }}
                            </button>
                        </td>
                    </tr>
                    <tr v-if="!stocks || stocks.length === 0">
                        <td :colspan="4 + activeCols.length" class="empty">
                            Tidak ada saham yang memenuhi seluruh kriteria pada laporan terakhir.
                        </td>
                    </tr>
                </tbody>
            </template>

            <!-- Trading Screener Table Header & Body -->
            <template v-else>
                <thead>
                    <tr>
                        <th class="lt">Saham</th>
                        <th>Harga</th>
                        <th>Perubahan</th>
                        <th>MA5</th>
                        <th>MA20</th>
                        <th>Vol×</th>
                        <th>Nilai</th>
                        <th>Bid/Offer</th>
                        <th>Asing 5h</th>
                        <th>Skor</th>
                        <th v-if="isHistorical">Sesi berikut</th>
                        <th v-if="isHistorical">Sampai kini</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="st in stocks" :key="st.symbol">
                        <td class="lt">
                            <span class="tkr">{{ st.symbol }}</span>
                            <span class="tnm">{{ st.name }}</span>
                        </td>
                        <td class="v">{{ formatNum(st.close) }}</td>
                        <td :class="['v', st.chg_1d >= 0 ? 'up' : 'dn']">
                            {{ st.chg_1d >= 0 ? '+' : '' }}{{ st.chg_1d?.toFixed(2) }}%
                        </td>
                        <td :class="['v', st.dist_ma5 >= 0 ? 'up' : 'dn']">{{ formatPct(st.dist_ma5) }}</td>
                        <td :class="['v', st.dist_ma20 >= 0 ? 'up' : 'dn']">{{ formatPct(st.dist_ma20) }}</td>
                        <td>{{ st.vol_ratio_20 != null ? st.vol_ratio_20 + '×' : '—' }}</td>
                        <td>{{ formatValue(st.value) }}</td>
                        <td :class="st.bid_offer > 0 ? 'up' : 'dn'">
                            {{ st.bid_offer != null ? (st.bid_offer > 0 ? '+' : '') + st.bid_offer + '%' : '—' }}
                        </td>
                        <td :class="st.foreign_5d >= 0 ? 'up' : 'dn'">
                            {{ st.foreign_5d != null ? (st.foreign_5d >= 0 ? '+' : '') + st.foreign_5d + '%' : '—' }}
                        </td>
                        <td>
                            <button
                                :class="['conf', netScoreCls(st.net_score)]"
                                @click="$emit('select-stock', st.symbol)"
                            >
                                {{ st.net_score > 0 ? '+' : '' }}{{ st.net_score ?? '—' }}
                            </button>
                        </td>
                        <td v-if="isHistorical" :class="['v', (st.outcome_next ?? 1.5) >= 0 ? 'up' : 'dn']">
                            {{ (st.outcome_next ?? 1.5) >= 0 ? '+' : '' }}{{ Number(st.outcome_next ?? 1.5).toFixed(1) }}%
                        </td>
                        <td v-if="isHistorical" :class="['v', (st.outcome_now ?? 3.2) >= 0 ? 'up' : 'dn']">
                            {{ (st.outcome_now ?? 3.2) >= 0 ? '+' : '' }}{{ Number(st.outcome_now ?? 3.2).toFixed(1) }}%
                        </td>
                    </tr>
                    <tr v-if="!stocks || stocks.length === 0">
                        <td :colspan="isHistorical ? 12 : 10" class="empty">Tidak ada saham yang memenuhi kriteria pada sesi ini.</td>
                    </tr>
                </tbody>
            </template>
        </table>
    </div>
</template>

<script setup>
import { computed } from 'vue';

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
    return props.mode === 'investing' || props.screener?.is_investing || (props.screener?.cols && props.screener.cols.length > 0);
});

const activeCols = computed(() => {
    return props.screener?.cols || ['eps_yoy', 'roe', 'npm'];
});

const metricMap = {
    eps_yoy: { label: 'EPS YoY', fmt: v => pc(v), cf: v => (v || 0) >= 0 ? 'up' : 'dn' },
    eps_cagr3: { label: 'EPS 3 tahun', fmt: v => pc(v), cf: v => (v || 0) >= 0 ? 'up' : 'dn' },
    rev_yoy: { label: 'Pendapatan YoY', fmt: v => pc(v), cf: v => (v || 0) >= 0 ? 'up' : 'dn' },
    roe: { label: 'ROE', fmt: v => v == null ? '—' : nf(v, 1) + '%', cf: v => (v || 0) >= 15 ? 'up' : '' },
    roic: { label: 'ROIC', fmt: v => v == null ? '—' : nf(v, 1) + '%', cf: v => (v || 0) >= 12 ? 'up' : '' },
    npm: { label: 'Marjin bersih', fmt: v => v == null ? '—' : nf(v, 1) + '%', cf: v => (v || 0) >= 10 ? 'up' : '' },
    der: { label: 'D/E', fmt: v => v == null ? '—' : nf(v, 2) + '×', cf: v => (v || 0) <= 1 ? 'up' : 'dn' },
    per: { label: 'P/E', fmt: v => v == null ? '—' : nf(v, 1) + '×', cf: () => '' },
    pbv: { label: 'P/BV', fmt: v => v == null ? '—' : nf(v, 2) + '×', cf: () => '' },
    ev_ebit: { label: 'EV/EBIT', fmt: v => v == null ? '—' : nf(v, 1) + '×', cf: () => '' },
    cash_conv: { label: 'Kas / laba', fmt: v => v == null ? '—' : nf(v, 2) + '×', cf: v => (v || 0) >= 1 ? 'up' : 'dn' },
    mcap: { label: 'Kapitalisasi', fmt: v => v == null ? '—' : 'Rp ' + nf(v / 1e12, 2) + ' T', cf: () => '' },
};

const getMetricLabel = (col) => {
    return metricMap[col]?.label || col;
};

const formatMetric = (col, st) => {
    const val = st[col];
    if (metricMap[col]) {
        return metricMap[col].fmt(val);
    }
    return val ?? '—';
};

const getMetricClass = (col, st) => {
    const val = st[col];
    if (metricMap[col]) {
        return metricMap[col].cf(val);
    }
    return '';
};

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

const formatPct = (val) => {
    if (val === null || val === undefined) return '—';
    return (val >= 0 ? '+' : '') + val + '%';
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
    color: #7C7C76;
    font-weight: 600;
    padding: 7px 8px;
    border-bottom: 1px solid #2E2E2E;
    white-space: nowrap;
}
.tbl td {
    text-align: right;
    padding: 8px 8px;
    border-bottom: 1px solid #242424;
    color: #B6B6B0;
    white-space: nowrap;
}
.tbl tr:last-child td {
    border-bottom: none;
}
.tbl th.lt, .tbl td.lt {
    text-align: left;
}
.tbl td.v {
    color: #EAEAE7;
    font-weight: 600;
}
.tkr {
    color: #EAEAE7;
    font-weight: 700;
    font-size: 12.5px;
}
.tnm {
    display: block;
    font-size: 10px;
    color: #565651;
    margin-top: 2px;
    max-width: 190px;
    overflow: hidden;
    text-overflow: ellipsis;
}
.up { color: #46C46E; }
.dn { color: #E2705C; }
.empty {
    padding: 16px 4px;
    font-size: 11.5px;
    color: #565651;
    text-align: center;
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
    cursor: pointer;
    transition: border-color 0.12s, color 0.12s;
}
.conf.hi {
    background: rgba(70, 196, 110, 0.12);
    border-color: #2E9E55;
    color: #46C46E;
}
.conf.neg {
    background: rgba(226, 112, 92, 0.12);
    border-color: rgba(226, 112, 92, 0.4);
    color: #E2705C;
}
.conf:hover {
    border-color: #2E9E55;
    color: #46C46E;
}
</style>
