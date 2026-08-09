<!-- 
  WatchlistScreenerTable.vue
  Komponen Tabel Emiten Saham
  ---------------------------
  Menampilkan tabel daftar emiten yang lolos pada sebuah screener
  (Kode, Terakhir, Perubahan, MA5, MA20, Volume, Nilai, Resisten, Support, Konfirmasi).
-->
<template>
    <div class="twrap">
        <table class="stable">
            <thead>
                <tr>
                    <th>Kode</th>
                    <th class="num">Terakhir</th>
                    <th class="num">Perubahan</th>
                    <th class="num">MA5</th>
                    <th class="num">MA20</th>
                    <th class="num">Volume</th>
                    <th class="num">Nilai</th>
                    <th class="num">Resisten</th>
                    <th class="num">Support</th>
                    <th class="num">Konfirmasi</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="st in stocks" :key="st.symbol">
                    <td>
                        <div class="symcell">
                            <span class="sym">{{ st.symbol }}</span>
                            <span class="name">{{ st.name }}</span>
                        </div>
                    </td>
                    <td class="num font-bold">Rp {{ formatNum(st.close) }}</td>
                    <td :class="['num', st.chg_1d >= 0 ? 'up' : 'dn']">
                        {{ st.chg_1d >= 0 ? '+' : '' }}{{ st.chg_1d }}%
                    </td>
                    <td class="num">{{ formatPct(st.dist_ma5) }}</td>
                    <td class="num">{{ formatPct(st.dist_ma20) }}</td>
                    <td class="num">{{ st.vol_ratio_20 ? st.vol_ratio_20 + '×' : '—' }}</td>
                    <td class="num">{{ formatValue(st.value) }}</td>
                    <td class="num">{{ formatPct(st.dist_high_20d) }}</td>
                    <td class="num">{{ formatPct(st.dist_low_20d) }}</td>
                    <td class="num">
                        <button class="confbtn" @click="$emit('select-stock', st.symbol)">
                            {{ st.confirmations || 1 }}
                        </button>
                    </td>
                </tr>
                <tr v-if="!stocks || stocks.length === 0">
                    <td colspan="10" class="empty">Tidak ada saham yang lolos pada sinyal ini</td>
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
    if (val === null || val === undefined) return '0';
    return Number(val).toLocaleString('id-ID');
};

const formatPct = (val) => {
    if (val === null || val === undefined) return '—';
    return (val >= 0 ? '+' : '') + val + '%';
};

const formatValue = (val) => {
    if (!val) return '—';
    if (val >= 1_000_000_000_000) {
        return (val / 1_000_000_000_000).toFixed(1) + ' T';
    }
    if (val >= 1_000_000_000) {
        return (val / 1_000_000_000).toFixed(1) + ' M';
    }
    return (val / 1_000_000).toFixed(0) + ' Jt';
};
</script>

<style scoped>
.twrap {
    overflow-x: auto;
}
.stable {
    width: 100%;
    border-collapse: collapse;
    font-size: 12px;
    text-align: left;
}
.stable th {
    background: #141414;
    color: #7C7C76;
    font-weight: 600;
    font-size: 11px;
    text-transform: uppercase;
    letter-spacing: 0.03em;
    padding: 8px 12px;
    border-bottom: 1px solid #242424;
}
.stable td {
    padding: 10px 12px;
    border-bottom: 1px solid #1E1E1E;
    color: #EAEAE7;
}
.stable tr:hover td {
    background: #181818;
}
.num {
    text-align: right;
}
.symcell {
    display: flex;
    flex-direction: column;
}
.sym {
    font-weight: 700;
    color: #46C46E;
}
.name {
    font-size: 10.5px;
    color: #7C7C76;
    max-width: 180px;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
.up {
    color: #46C46E;
}
.dn {
    color: #E2705C;
}
.font-bold {
    font-weight: 600;
}
.confbtn {
    background: #242424;
    color: #C9A227;
    border: 1px solid #383838;
    border-radius: 4px;
    font-size: 11px;
    font-weight: 700;
    padding: 2px 8px;
    cursor: pointer;
    transition: background 0.15s;
}
.confbtn:hover {
    background: #2E9E55;
    color: #FFF;
    border-color: #46C46E;
}
.empty {
    text-align: center;
    color: #565651;
    padding: 20px;
    font-style: italic;
}
</style>
