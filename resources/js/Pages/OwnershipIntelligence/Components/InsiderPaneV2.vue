<script setup>
import { ref, computed } from 'vue';
import { rawOwnershipData, historyOwnershipData, setSelected } from '@/Composables/useOwnershipLogic';
import {
  OI_COLORS,
  fmtNum,
  fmtPct,
  fmtRupiahShort,
  truncateText,
  parseDateSortable,
} from '@/Composables/useOwnershipV2Helpers';
import OwnershipDetailModal from './OwnershipDetailModal.vue';

const emit = defineEmits(['navigate-issuer']);

const filterSource = ref('all'); // 'all' | '5%' | '1%'
const filterAction = ref('all'); // 'all' | 'Buy' | 'Sell'
const searchQuery = ref('');
const displayLimit = ref(60);
const activeCard = ref(null);

const allFeedItems = computed(() => {
  const data = rawOwnershipData.value;
  if (!data) return [];
  const out = [];
  const latestDate = data.stats?.latestDate || '—';

  // 1. KSEI 5% daily snapshots
  const snaps = data.insiderData?.snapshots || historyOwnershipData.value?.snapshots || [];
  snaps.forEach((s) => {
    const tgl = s.dateNow || s.date || latestDate;
    Object.keys(s.issuers || {}).forEach((tkr) => {
      (s.issuers[tkr] || []).forEach((r) => {
        if (!r.change) return;
        out.push({
          sumber: '5%',
          tanggal: tgl,
          _u: parseDateSortable(tgl),
          ticker: tkr,
          investor: r.investor || '—',
          broker: r.broker || '',
          aksi: r.change > 0 ? 'Buy' : 'Sell',
          saham: r.change,
          kini: r.sharesNow,
          kiniPct: r.pctNow,
          lalu: r.sharesPrev,
          laluPct: r.pctPrev,
          dPct: r.pctNow != null && r.pctPrev != null ? r.pctNow - r.pctPrev : null,
          nilai: null,
          harga: null,
          tipe: r.lf === 'F' ? 'Foreign' : r.lf === 'L' ? 'Domestic' : '',
          domisili: r.domicile || '',
        });
      });
    });
  });

  // 2. KSEI 1% monthly changes
  (data.changes || []).forEach((c) => {
    if (!c.deltaShares) return;
    out.push({
      sumber: '1%',
      tanggal: latestDate,
      _u: parseDateSortable(latestDate),
      ticker: c.ticker || '—',
      investor: c.investor || '—',
      broker: '',
      aksi: c.deltaShares > 0 ? 'Buy' : 'Sell',
      saham: c.deltaShares,
      kini: c.latestShares,
      kiniPct: c.latestPct,
      lalu: c.prevShares,
      laluPct: c.prevPct,
      dPct: c.deltaPct,
      nilai: null,
      harga: null,
      tipe: c.localForeign === 'F' ? 'Foreign' : c.localForeign === 'L' ? 'Domestic' : '',
      arah: c.direction,
    });
  });

  out.sort((a, b) => b._u.urut - a._u.urut || Math.abs(b.saham) - Math.abs(a.saham));
  return out;
});

const filteredItems = computed(() => {
  const q = searchQuery.value.trim().toUpperCase();
  return allFeedItems.value.filter((r) => {
    if (filterSource.value !== 'all' && r.sumber !== filterSource.value) return false;
    if (filterAction.value !== 'all' && r.aksi !== filterAction.value) return false;
    if (q) {
      const hay = `${r.ticker} ${r.investor} ${r.broker}`.toUpperCase();
      if (!hay.includes(q)) return false;
    }
    return true;
  });
});

const visibleItems = computed(() => filteredItems.value.slice(0, displayLimit.value));

const summary = computed(() => {
  const list = filteredItems.value;
  const buy = list.filter((r) => r.aksi === 'Buy').length;
  const sell = list.length - buy;
  const totalVal = list.reduce((acc, r) => acc + (r.nilai || 0), 0);
  const lastDate = allFeedItems.value.length ? allFeedItems.value[0]._u.label : '—';
  return { buy, sell, totalVal, lastDate };
});

function setSource(src) {
  filterSource.value = src;
  displayLimit.value = 60;
}

function setAction(act) {
  filterAction.value = act;
  displayLimit.value = 60;
}

function jumpToIssuer(ticker) {
  activeCard.value = null;
  setSelected(`E:${ticker}`);
  emit('navigate-issuer', ticker);
}
</script>

<template>
  <div>
    <!-- Bilah Ringkasan -->
    <div class="ovStrip">
      <div class="ovKotak">
        <div class="k">Aktivitas tercatat</div>
        <div class="v num">{{ fmtNum(filteredItems.length) }}</div>
        <div class="n">dari {{ fmtNum(allFeedItems.length) }} total</div>
      </div>
      <div class="ovKotak">
        <div class="k">Buy</div>
        <div class="v num" :style="{ color: OI_COLORS.green }">{{ fmtNum(summary.buy) }}</div>
        <div class="n">posisi bertambah</div>
      </div>
      <div class="ovKotak">
        <div class="k">Sell</div>
        <div class="v num" :style="{ color: OI_COLORS.red }">{{ fmtNum(summary.sell) }}</div>
        <div class="n">posisi berkurang</div>
      </div>
      <div class="ovKotak">
        <div class="k">Aktivitas terakhir</div>
        <div class="v num">{{ summary.lastDate }}</div>
        <div class="n">posisi terbaru</div>
      </div>
    </div>

    <!-- Filter Bar -->
    <div class="ovBar">
      <button
        v-for="src in [['all', 'Semua'], ['5%', 'KSEI 5%'], ['1%', 'KSEI 1%']]"
        :key="src[0]"
        type="button"
        class="ovPil"
        :class="{ on: filterSource === src[0] }"
        @click="setSource(src[0])"
      >
        {{ src[1] }}
      </button>
      <span class="insSep"></span>
      <button
        v-for="act in [['all', 'All Action'], ['Buy', 'Buy'], ['Sell', 'Sell']]"
        :key="act[0]"
        type="button"
        class="ovPil"
        :class="{ on: filterAction === act[0] }"
        @click="setAction(act[0])"
      >
        {{ act[1] }}
      </button>
      <input
        v-model="searchQuery"
        class="ovCari"
        placeholder="Cari emiten, pemegang, broker…"
        @input="displayLimit = 60"
      />
      <span class="ovHasil">{{ fmtNum(filteredItems.length) }} baris</span>
    </div>

    <!-- Grid Kartu Insider -->
    <div v-if="!visibleItems.length" class="kosongGrafik">
      Belum ada aktivitas transaksi yang sesuai dengan filter.
    </div>
    <div v-else class="insGrid">
      <div
        v-for="(r, idx) in visibleItems"
        :key="idx"
        class="insCard"
        @click="activeCard = r"
      >
        <div class="insTop">
          <span class="insTgl">{{ r._u.label }}</span>
          <span class="insAksi" :style="{ color: r.aksi === 'Buy' ? OI_COLORS.green : OI_COLORS.red }">
            {{ r.aksi }}
          </span>
          <span class="insArrow">›</span>
        </div>

        <div class="insNama">
          <span class="insTk">{{ r.ticker }}</span>
          <span>{{ truncateText(r.investor, 34) }}</span>
          <span class="insDelta" :style="{ color: r.aksi === 'Buy' ? OI_COLORS.green : OI_COLORS.red }">
            {{ r.aksi === 'Buy' ? '↗' : '↘' }} {{ fmtNum(Math.abs(r.saham)) }}
            <template v-if="r.dPct != null">
              ({{ r.dPct >= 0 ? '+' : '' }}{{ r.dPct.toFixed(2) }}%)
            </template>
          </span>
        </div>

        <div class="insRow2">
          <span class="k">Current</span>
          <span class="v" :style="{ color: r.aksi === 'Buy' ? OI_COLORS.green : OI_COLORS.red }">
            {{ fmtNum(r.kini) }}<template v-if="r.kiniPct != null"> ({{ fmtPct(r.kiniPct) }})</template>
          </span>
        </div>
        <div class="insRow2">
          <span class="k">Previous</span>
          <span class="v">
            {{ fmtNum(r.lalu) }}<template v-if="r.laluPct != null"> ({{ fmtPct(r.laluPct) }})</template>
          </span>
        </div>
        <div class="insRow2">
          <span class="k">Broker</span>
          <span class="v">{{ r.broker || '—' }}</span>
        </div>
        <div class="insRow2">
          <span class="k">Type</span>
          <span class="v">{{ r.tipe || '—' }}</span>
        </div>
        <div class="insRow2">
          <span class="k">Source</span>
          <span class="v">KSEI {{ r.sumber }}</span>
        </div>
      </div>
    </div>

    <div v-if="filteredItems.length > displayLimit" class="insMore">
      <button type="button" class="ovPil" @click="displayLimit += 60">
        Tampilkan {{ Math.min(60, filteredItems.length - displayLimit) }} lagi · sisa {{ fmtNum(filteredItems.length - displayLimit) }}
      </button>
    </div>

    <div class="ovNote">
      Buy dan Sell di sini mencerminkan perubahan posisi pemegang antara dua posisi berkas KSEI (5% harian dan 1% bulanan).
    </div>

    <!-- Modal Rincian -->
    <OwnershipDetailModal
      :open="!!activeCard"
      :title="activeCard ? `${activeCard.ticker} · ${truncateText(activeCard.investor, 40)}` : ''"
      :badge="activeCard?.aksi || ''"
      :badge-class="activeCard?.aksi === 'Buy' ? 't-INCREASE' : 't-DECREASE'"
      @close="activeCard = null"
    >
      <template v-if="activeCard">
        <div class="ovModalGrid">
          <div class="ovRinci"><div class="k">Tanggal</div><div class="v">{{ activeCard._u.label }}</div></div>
          <div class="ovRinci"><div class="k">Sumber</div><div class="v">KSEI {{ activeCard.sumber }}</div></div>
          <div class="ovRinci"><div class="k">Perubahan Saham</div><div class="v">{{ activeCard.saham > 0 ? '+' : '' }}{{ fmtNum(activeCard.saham) }}</div></div>
          <div class="ovRinci"><div class="k">Perubahan Porsi</div><div class="v">{{ activeCard.dPct != null ? `${activeCard.dPct >= 0 ? '+' : ''}${activeCard.dPct.toFixed(2)}%` : '—' }}</div></div>
          <div class="ovRinci"><div class="k">Posisi Kini</div><div class="v">{{ fmtNum(activeCard.kini) }} ({{ fmtPct(activeCard.kiniPct) }})</div></div>
          <div class="ovRinci"><div class="k">Posisi Sebelumnya</div><div class="v">{{ fmtNum(activeCard.lalu) }} ({{ fmtPct(activeCard.laluPct) }})</div></div>
          <div class="ovRinci"><div class="k">Broker</div><div class="v">{{ activeCard.broker || '—' }}</div></div>
          <div class="ovRinci"><div class="k">Tipe</div><div class="v">{{ activeCard.tipe || '—' }}</div></div>
        </div>
        <div style="display: flex; justify-content: flex-end;">
          <button type="button" class="btn green" @click="jumpToIssuer(activeCard.ticker)">
            Lihat Pemegang Saham {{ activeCard.ticker }} →
          </button>
        </div>
      </template>
    </OwnershipDetailModal>
  </div>
</template>

