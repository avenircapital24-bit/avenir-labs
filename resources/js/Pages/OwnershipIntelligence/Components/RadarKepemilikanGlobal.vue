<script setup>
import { ref, computed } from 'vue';
import {
  lbreData,
  rawOwnershipData,
  setSelected,
} from '@/Composables/useOwnershipLogic';
import {
  OI_COLORS,
  fmtNum,
  fmtPct,
  fmtDeltaPct,
  fmtSharesShort,
  truncateText,
  getLbrePeriods,
  ringkasLbre,
  hitungTemuanLbre,
} from '@/Composables/useOwnershipV2Helpers';

const emit = defineEmits(['navigate-issuer']);

// Periode terpilih (default: periode terbaru)
const periods = computed(() => getLbrePeriods(lbreData.value));
const selectedPeriod = ref(null);

const activePeriod = computed({
  get() {
    if (selectedPeriod.value && periods.value.includes(selectedPeriod.value)) {
      return selectedPeriod.value;
    }
    return periods.value.length ? periods.value[periods.value.length - 1] : '2026-10';
  },
  set(val) {
    selectedPeriod.value = val;
  },
});

// Format label periode (e.g. 2026-10 -> Oktober 2026)
const BULAN_NAMES = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
function formatPeriodLabel(p) {
  if (!p) return '—';
  const parts = p.split('-');
  if (parts.length === 2) {
    const y = parts[0];
    const m = Number(parts[1]);
    return `${BULAN_NAMES[m - 1] || parts[1]} ${y}`;
  }
  return p;
}

// Data LBRE pada periode aktif
const currentPeriodRecords = computed(() => {
  const data = lbreData.value;
  const p = activePeriod.value;
  if (!data || !data[p]) return [];
  return Object.values(data[p]);
});

// Ringkasan per emiten
const summaries = computed(() => {
  return currentPeriodRecords.value.map(ringkasLbre).filter(Boolean);
});

// 4 Kotak Ringkas Pasar
const marketStats = computed(() => {
  const S = summaries.value;
  const total = S.length;
  const koreksiCount = S.filter(s => s.koreksi).length;

  // SID changes
  const sidWithChg = S.filter(s => s.sidChg != null);
  const sidUp = sidWithChg.filter(s => s.sidChg > 0).length;
  const sidDown = sidWithChg.filter(s => s.sidChg < 0).length;
  const totalSidChg = sidWithChg.reduce((acc, s) => acc + s.sidChg, 0);

  // Free float changes
  const ffWithChg = S.filter(s => s.ffChg != null && Math.abs(s.ffChg) > 0.05);
  const ffDown = ffWithChg.filter(s => s.ffChg < 0).length;
  const ffUp = ffWithChg.filter(s => s.ffChg > 0).length;

  // Management transaction
  const mgmtChgPeople = S.reduce((acc, s) => acc + (s.mgmt || []).length, 0);

  return {
    total,
    koreksiCount,
    totalSidChg,
    sidUp,
    sidDown,
    ffDown,
    ffUp,
    mgmtChgPeople,
  };
});

// Temuan Otomatis Terbesar
const autoFindings = computed(() => {
  return hitungTemuanLbre(summaries.value).slice(0, 12);
});

// Sorting Tabel
const sortKey = ref('sidPct');
const sortAsc = ref(false);

function setSort(k) {
  if (sortKey.value === k) {
    sortAsc.value = !sortAsc.value;
  } else {
    sortKey.value = k;
    sortAsc.value = false;
  }
}

const sortedSummaries = computed(() => {
  const list = [...summaries.value];
  const k = sortKey.value;
  const dir = sortAsc.value ? 1 : -1;

  return list.sort((a, b) => {
    let va = a[k];
    let vb = b[k];

    if (k === 'mgmtCount') {
      va = (a.mgmt || []).length;
      vb = (b.mgmt || []).length;
    } else if (k === 'bigCount') {
      va = (a.big || []).length;
      vb = (b.big || []).length;
    }

    if (va == null && vb == null) return 0;
    if (va == null) return 1;
    if (vb == null) return -1;
    if (typeof va === 'string') {
      return dir * va.localeCompare(vb);
    }
    return dir * (va - vb);
  });
});

function openIssuerDetail(ticker) {
  if (!ticker) return;
  setSelected(`E:${ticker.toUpperCase().trim()}`);
  emit('navigate-issuer', { ticker, subTab: 'lbre' });
}
</script>

<template>
  <div class="lbreGlobalWrap">
    <!-- Header & Periode Selector -->
    <div class="lbHead">
      <div>
        <div class="lbT">Radar Kepemilikan</div>
        <!-- <div class="lbS">
          Sumber: Laporan Bulanan Registrasi Pemegang Efek (LBRE) resmi IDX · posisi akhir {{ formatPeriodLabel(activePeriod) }} · {{ summaries.length }} emiten · perubahan dibanding akhir bulan sebelumnya
        </div> -->
      </div>
      <select v-if="periods.length > 0" v-model="activePeriod" class="lbSel">
        <option v-for="p in [...periods].reverse()" :key="p" :value="p">
          {{ formatPeriodLabel(p) }}
        </option>
      </select>
    </div>

    <!-- 4 Kotak Ringkasan Pasar -->
    <div class="ovStrip">
      <div class="ovKotak">
        <div class="k">Emiten melapor</div>
        <div class="v num">{{ fmtNum(marketStats.total) }}</div>
        <div class="n">
          <template v-if="marketStats.koreksiCount">{{ marketStats.koreksiCount }} laporan koreksi</template>
          <template v-else>semua laporan final</template>
        </div>
      </div>
      <div class="ovKotak">
        <div class="k">Δ jumlah pemegang</div>
        <div class="v num" :style="{ color: marketStats.totalSidChg >= 0 ? OI_COLORS.green : OI_COLORS.red }">
          {{ marketStats.totalSidChg >= 0 ? '+' : '' }}{{ fmtNum(marketStats.totalSidChg) }}
        </div>
        <div class="n">{{ marketStats.sidUp }} naik · {{ marketStats.sidDown }} turun</div>
      </div>
      <div class="ovKotak">
        <div class="k">Free float</div>
        <div class="v num">{{ marketStats.ffDown }} turun · {{ marketStats.ffUp }} naik</div>
        <div class="n">perubahan &gt; 0,05 poin</div>
      </div>
      <div class="ovKotak">
        <div class="k">Transaksi manajemen</div>
        <div class="v num">{{ fmtNum(marketStats.mgmtChgPeople) }}</div>
        <div class="n">direksi/komisaris yang saldonya berubah</div>
      </div>
    </div>

    <!-- Kotak Temuan Otomatis Terbesar Bulan Ini -->
    <div v-if="autoFindings.length" class="lbBox">
      <div class="lbBT">Perubahan terbesar bulan ini</div>
      <div
        v-for="(tem, idx) in autoFindings"
        :key="idx"
        class="lbTem"
        title="Klik untuk membuka detail emiten"
        @click="openIssuerDetail(tem.ticker)"
      >
        <b>{{ tem.ticker }}</b>
        <span :style="{ color: tem.color, fontSize: '10px', lineHeight: 1 }">●</span>
        <span style="flex: 1;">{{ tem.text }}</span>
        <span style="font-size: 11px; color: var(--muted);">↗</span>
      </div>
    </div>

    <!-- Tabel Delta Seluruh Emiten -->
    <div class="tableWrap lbTbl">
      <table class="tbl">
        <thead>
          <tr>
            <th @click="setSort('ticker')">
              Emiten
              <span v-if="sortKey === 'ticker'">{{ sortAsc ? '▴' : '▾' }}</span>
            </th>
            <th style="text-align: right;" @click="setSort('sidNow')">
              Pemegang
              <span v-if="sortKey === 'sidNow'">{{ sortAsc ? '▴' : '▾' }}</span>
            </th>
            <th style="text-align: right;" @click="setSort('sidChg')">
              Δ pemegang
              <span v-if="sortKey === 'sidChg'">{{ sortAsc ? '▴' : '▾' }}</span>
            </th>
            <th style="text-align: right;" @click="setSort('sidPct')">
              Δ %
              <span v-if="sortKey === 'sidPct'">{{ sortAsc ? '▴' : '▾' }}</span>
            </th>
            <th style="text-align: right;" @click="setSort('ffNow')">
              Free float
              <span v-if="sortKey === 'ffNow'">{{ sortAsc ? '▴' : '▾' }}</span>
            </th>
            <th style="text-align: right;" @click="setSort('ffChg')">
              Δ FF (poin)
              <span v-if="sortKey === 'ffChg'">{{ sortAsc ? '▴' : '▾' }}</span>
            </th>
            <th style="text-align: right;" @click="setSort('mgmtCount')">
              Δ saham manajemen
              <span v-if="sortKey === 'mgmtCount'">{{ sortAsc ? '▴' : '▾' }}</span>
            </th>
            <th style="text-align: right;" @click="setSort('bigCount')">
              ≥5% berubah
              <span v-if="sortKey === 'bigCount'">{{ sortAsc ? '▴' : '▾' }}</span>
            </th>
            <th style="text-align: right;" @click="setSort('trChg')">
              Δ treasuri
              <span v-if="sortKey === 'trChg'">{{ sortAsc ? '▴' : '▾' }}</span>
            </th>
            <th style="text-align: right;">Pemilik manfaat</th>
          </tr>
        </thead>
        <tbody>
          <tr
            v-for="(row, idx) in sortedSummaries"
            :key="idx"
            class="lbRow"
            title="Klik untuk membuka analisis lengkap emiten ini"
            @click="openIssuerDetail(row.ticker)"
          >
            <td>
              <b>{{ row.ticker }}</b>
              <span v-if="row.koreksi" class="shBadge" style="margin-left: 5px; background: rgba(217, 155, 62, 0.14); color: #D99B3E;">
                Koreksi
              </span>
              <div class="shSub">{{ truncateText(row.nama, 34) }}</div>
            </td>
            <td class="num" style="text-align: right;">{{ row.sidNow != null ? fmtNum(row.sidNow) : '—' }}</td>
            <td
              class="num"
              style="text-align: right;"
              :style="{ color: (row.sidChg || 0) > 0 ? OI_COLORS.green : (row.sidChg || 0) < 0 ? OI_COLORS.red : OI_COLORS.muted }"
            >
              {{ row.sidChg == null ? '—' : `${row.sidChg > 0 ? '+' : ''}${fmtNum(row.sidChg)}` }}
            </td>
            <td
              class="num"
              style="text-align: right;"
              :style="{ color: (row.sidChg || 0) > 0 ? OI_COLORS.green : (row.sidChg || 0) < 0 ? OI_COLORS.red : OI_COLORS.muted }"
            >
              {{ row.sidPct == null ? '—' : `${row.sidPct > 0 ? '+' : ''}${row.sidPct.toFixed(1)}%` }}
            </td>
            <td class="num" style="text-align: right;">
              {{ row.ffNow != null ? fmtPct(row.ffNow) : '—' }}
            </td>
            <td
              class="num"
              style="text-align: right;"
              :style="{ color: (row.ffChg || 0) > 0 ? OI_COLORS.green : (row.ffChg || 0) < 0 ? OI_COLORS.red : OI_COLORS.muted }"
            >
              {{ row.ffChg == null ? '—' : `${row.ffChg > 0 ? '+' : ''}${row.ffChg.toFixed(2)}` }}
            </td>
            <td class="num" style="text-align: right;">
              <template v-if="(row.mgmt || []).length">
                <span :style="{ color: row.mNet > 0 ? OI_COLORS.green : row.mNet < 0 ? OI_COLORS.red : OI_COLORS.muted }">
                  {{ row.mNet > 0 ? '+' : '' }}{{ fmtNum(row.mNet) }}
                </span>
                <div class="shSub">{{ row.mgmt.length }} orang</div>
              </template>
              <span v-else style="color: var(--muted);">—</span>
            </td>
            <td style="text-align: right;">
              <span v-if="(row.big || []).length">{{ row.big.length }} pihak</span>
              <span v-else style="color: var(--muted);">—</span>
            </td>
            <td
              class="num"
              style="text-align: right;"
              :style="{ color: (row.trChg || 0) > 0 ? OI_COLORS.amber : OI_COLORS.muted }"
            >
              {{ row.trChg ? `${row.trChg > 0 ? '+' : ''}${fmtNum(row.trChg)}` : '—' }}
            </td>
            <td style="text-align: right;">
              <span v-if="row.ubo && row.ubo.length">
                {{ truncateText(row.ubo.join(', '), 40) }}
              </span>
              <span v-else style="color: var(--muted);">—</span>
            </td>
          </tr>
        </tbody>
      </table>
    </div>
    <div class="ovNote" style="margin-top: 10px;">
      Basis data: Laporan Bulanan Registrasi Pemegang Efek (LBRE) resmi dari emiten yang dilaporkan ke Bursa Efek Indonesia. Klik salah satu baris emiten untuk membuka analisis lengkap kepemilikan dan tren riwayatnya.
    </div>
  </div>
</template>

<style scoped>
.lbreGlobalWrap {
  padding: 4px 0;
}
.lbRow:hover {
  background: rgba(53, 214, 143, 0.05);
}
.lbTbl {
  scrollbar-width: thin;
  scrollbar-color: color-mix(in srgb, var(--green) 30%, transparent) transparent;
  -webkit-overflow-scrolling: touch;
}
.lbTbl::-webkit-scrollbar {
  width: 5px;
  height: 5px;
}
.lbTbl::-webkit-scrollbar-thumb {
  background: color-mix(in srgb, var(--green) 30%, transparent);
  border-radius: 4px;
}
</style>

