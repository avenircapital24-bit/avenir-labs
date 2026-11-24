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

const activePeriod = computed(() => {
  if (selectedPeriod.value && periods.value.includes(selectedPeriod.value)) {
    return selectedPeriod.value;
  }
  return periods.value.length ? periods.value[periods.value.length - 1] : '2026-10';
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
        <div class="lbS">
          Sumber: Laporan Bulanan Registrasi Pemegang Efek (LBRE) resmi IDX · Posisi akhir {{ formatPeriodLabel(activePeriod) }} · {{ summaries.length }} emiten melapor
        </div>
      </div>
      <div v-if="periods.length > 1" style="display: flex; align-items: center; gap: 8px;">
        <span style="font-size: 11.5px; color: var(--muted);">Pilih Periode:</span>
        <select v-model="selectedPeriod" class="lbSel">
          <option v-for="p in [...periods].reverse()" :key="p" :value="p">
            {{ formatPeriodLabel(p) }}
          </option>
        </select>
      </div>
    </div>

    <!-- 4 Kotak Ringkasan Pasar -->
    <div class="ovStrip" style="margin-bottom: 14px;">
      <div class="ovKotak">
        <div class="k">Emiten Melapor</div>
        <div class="v num" style="color: var(--green);">{{ marketStats.total }} emiten</div>
        <div class="n">
          <template v-if="marketStats.koreksiCount">{{ marketStats.koreksiCount }} laporan koreksi</template>
          <template v-else>semua laporan final</template>
        </div>
      </div>
      <div class="ovKotak">
        <div class="k">Δ Pemegang Saham (SID)</div>
        <div class="v num" :style="{ color: marketStats.totalSidChg >= 0 ? OI_COLORS.green : OI_COLORS.red }">
          {{ marketStats.totalSidChg >= 0 ? '+' : '' }}{{ fmtNum(marketStats.totalSidChg) }}
        </div>
        <div class="n">{{ marketStats.sidUp }} naik · {{ marketStats.sidDown }} turun</div>
      </div>
      <div class="ovKotak">
        <div class="k">Free Float Saham</div>
        <div class="v num" :style="{ color: marketStats.ffDown > 0 ? OI_COLORS.amber : OI_COLORS.green }">
          {{ marketStats.ffDown }} emiten turun
        </div>
        <div class="n">{{ marketStats.ffUp }} emiten naik &gt; 0,05 poin</div>
      </div>
      <div class="ovKotak">
        <div class="k">Transaksi Manajemen</div>
        <div class="v num" :style="{ color: OI_COLORS.blue }">
          {{ marketStats.mgmtChgPeople }} direksi/komisaris
        </div>
        <div class="n">saldo saham berubah bulan ini</div>
      </div>
    </div>

    <!-- Kotak Temuan Otomatis Terbesar Bulan Ini -->
    <div v-if="autoFindings.length" class="lbBox" style="margin-bottom: 14px;">
      <div class="lbBT">Perubahan Terbesar Bulan Ini (Deteksi Anomali LBRE)</div>
      <div
        v-for="(tem, idx) in autoFindings"
        :key="idx"
        class="lbTem"
        title="Klik untuk membuka detail emiten"
        @click="openIssuerDetail(tem.ticker)"
      >
        <span class="dot" :style="{ background: tem.color, width: '7px', height: '7px', borderRadius: '50%', flexShrink: 0 }"></span>
        <b style="color: var(--green); cursor: pointer;">{{ tem.ticker }}</b>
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
              <span v-if="sortKey === 'ticker'">{{ sortAsc ? '▲' : '▼' }}</span>
            </th>
            <th style="text-align: right;" @click="setSort('sidNow')">
              Pemegang (SID)
              <span v-if="sortKey === 'sidNow'">{{ sortAsc ? '▲' : '▼' }}</span>
            </th>
            <th style="text-align: right;" @click="setSort('sidChg')">
              Δ Pemegang
              <span v-if="sortKey === 'sidChg'">{{ sortAsc ? '▲' : '▼' }}</span>
            </th>
            <th style="text-align: right;" @click="setSort('sidPct')">
              Δ %
              <span v-if="sortKey === 'sidPct'">{{ sortAsc ? '▲' : '▼' }}</span>
            </th>
            <th style="text-align: right;" @click="setSort('ffNow')">
              Free Float
              <span v-if="sortKey === 'ffNow'">{{ sortAsc ? '▲' : '▼' }}</span>
            </th>
            <th style="text-align: right;" @click="setSort('ffChg')">
              Δ FF (poin)
              <span v-if="sortKey === 'ffChg'">{{ sortAsc ? '▲' : '▼' }}</span>
            </th>
            <th style="text-align: right;" @click="setSort('mgmtCount')">
              Δ Saham Manajemen
              <span v-if="sortKey === 'mgmtCount'">{{ sortAsc ? '▲' : '▼' }}</span>
            </th>
            <th style="text-align: center;" @click="setSort('bigCount')">
              ≥ 5% Berubah
              <span v-if="sortKey === 'bigCount'">{{ sortAsc ? '▲' : '▼' }}</span>
            </th>
            <th style="text-align: right;" @click="setSort('trChg')">
              Δ Treasuri
              <span v-if="sortKey === 'trChg'">{{ sortAsc ? '▲' : '▼' }}</span>
            </th>
            <th>Pemilik Manfaat (UBO)</th>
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
              <b style="color: var(--green);">{{ row.ticker }}</b>
              <span v-if="row.koreksi" class="shBadge" style="margin-left: 5px; background: rgba(233,180,76,0.2); color: var(--amber);">
                Koreksi
              </span>
              <br />
              <span class="shSub">{{ truncateText(row.nama, 28) }}</span>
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
              style="text-align: right; font-weight: 700;"
              :style="{ color: (row.sidPct || 0) > 0 ? OI_COLORS.green : (row.sidPct || 0) < 0 ? OI_COLORS.red : OI_COLORS.muted }"
            >
              {{ row.sidPct == null ? '—' : fmtDeltaPct(row.sidPct) }}
            </td>
            <td class="num" style="text-align: right; font-weight: 600;">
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
                  {{ row.mNet > 0 ? '+' : '' }}{{ fmtSharesShort(row.mNet) }}
                </span>
                <span style="font-size: 10.5px; color: var(--muted); margin-left: 4px;">({{ row.mgmt.length }})</span>
              </template>
              <span v-else style="color: var(--muted);">0</span>
            </td>
            <td style="text-align: center;">
              <span v-if="(row.big || []).length" class="shBadge" style="background: rgba(53,214,143,0.2); color: var(--green);">
                {{ row.big.length }} pemegang
              </span>
              <span v-else style="color: var(--muted); font-size: 11px;">—</span>
            </td>
            <td
              class="num"
              style="text-align: right;"
              :style="{ color: (row.trChg || 0) > 0 ? OI_COLORS.amber : OI_COLORS.muted }"
            >
              {{ row.trChg ? `${row.trChg > 0 ? '+' : ''}${fmtSharesShort(row.trChg)}` : '0' }}
            </td>
            <td>
              <span v-if="row.ubo && row.ubo.length" style="font-size: 11.5px; color: var(--text);">
                {{ truncateText(row.ubo.join(', '), 32) }}
              </span>
              <span v-else style="color: var(--muted); font-size: 11px;">—</span>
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
</style>

