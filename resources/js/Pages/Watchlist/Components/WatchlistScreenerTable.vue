<!-- 
  WatchlistScreenerTable.vue
  Komponen Tabel Saham 1:1 Avenir-Watchlist-4.html
-->
<template>
    <div class="scroll">
        <table class="tbl">
            <thead>
                <tr>
                    <th class="lt">Saham</th>
                    <th>Harga</th>
                    <th>Perubahan</th>
                    <th>MA5</th>
                    <th>MA20</th>
                    <th>Volume</th>
                    <th>Nilai</th>
                    <th>Resisten</th>
                    <th>Support</th>
                    <th>Konfirmasi</th>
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
                        {{ st.chg_1d >= 0 ? '+' : '' }}{{ st.chg_1d }}%
                    </td>
                    <td class="v">{{ formatPct(st.dist_ma5) }}</td>
                    <td class="v">{{ formatPct(st.dist_ma20) }}</td>
                    <td>{{ st.vol_ratio_20 ? st.vol_ratio_20 + '×' : '—' }}</td>
                    <td>{{ formatValue(st.value) }}</td>
                    <td>{{ formatPct(st.dist_high_20d) }}</td>
                    <td>{{ formatPct(st.dist_low_20d) }}</td>
                    <td>
                        <button class="conf hi" @click="$emit('select-stock', st.symbol)">
                            +{{ st.confirmations || 1 }}
                        </button>
                    </td>
                </tr>
                <tr v-if="!stocks || stocks.length === 0">
                    <td colspan="10" class="empty">Tidak ada saham yang memenuhi kriteria pada sesi ini.</td>
                </tr>
            </tbody>
        </table>
    </div>
</template>

<script setup>
defineProps({
    stocks: {
        type: Array,
        default: () => [],
    },
});

defineEmits(['select-stock']);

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
.conf:hover {
    border-color: #2E9E55;
    color: #46C46E;
}
</style>
