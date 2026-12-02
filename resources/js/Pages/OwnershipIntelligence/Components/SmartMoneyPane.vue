<script setup>
import { ref, computed } from 'vue';
import {
  rawOwnershipData,
  eodData,
  kongloData,
  setSelected,
  fmtPct,
} from '@/Composables/useOwnershipLogic';
import {
  OI_COLORS,
  fmtNum,
  fmtRupiahShort,
  buildSmartMoneyList,
  pfLangkahForEntity,
} from '@/Composables/useOwnershipV2Helpers';
import PortfolioValueChart from './PortfolioValueChart.vue';

const emit = defineEmits(['navigate-issuer']);

const searchQuery = ref('');
const expandedKey = ref(null);
const displayLimit = ref(40);

const allInvestors = computed(() => {
  return buildSmartMoneyList(rawOwnershipData.value, eodData.value, kongloData.value);
});

const filteredInvestors = computed(() => {
  const q = searchQuery.value.trim().toLowerCase();
  if (!q) return allInvestors.value;
  return allInvestors.value.filter((inv) => {
    if (inv.name.toLowerCase().includes(q)) return true;
    return inv.rows.some(
      (r) => r.ticker.toLowerCase().includes(q) || (r.issuer || '').toLowerCase().includes(q)
    );
  });
});

const visibleInvestors = computed(() => filteredInvestors.value.slice(0, displayLimit.value));

const totalSmartMoneyVal = computed(() => {
  return allInvestors.value.reduce((s, inv) => s + (inv.totalVal || 0), 0);
});

function toggleExpand(key) {
  expandedKey.value = expandedKey.value === key ? null : key;
}

function jumpToIssuer(ticker) {
  setSelected(`E:${ticker}`);
  emit('navigate-issuer', ticker);
}

const SEG_COLORS = ['#46C46E', '#38BDF8', '#A78BFA', '#F59E0B', '#EC4899', '#14B8A6', '#94A3B8'];

function getCompositionSegments(inv) {
  if (!inv || !inv.rows.length || !inv.totalVal) return [];
  const top = inv.rows.slice(0, 6);
  const segs = top.map((r, i) => ({
    ticker: r.ticker,
    pct: (r.val / inv.totalVal) * 100,
    color: SEG_COLORS[i % SEG_COLORS.length],
  }));
  const rest = inv.rows.slice(6).reduce((s, r) => s + r.val, 0);
  if (rest > 0) {
    segs.push({ ticker: 'Lainnya', pct: (rest / inv.totalVal) * 100, color: '#475569' });
  }
  return segs;
}

function getInvestorSteps(inv) {
  if (!inv || !rawOwnershipData.value) return [];
  return pfLangkahForEntity(rawOwnershipData.value, inv.rows, [], inv.key, inv.name);
}
</script>

<template>
  <div class="smPaneWrap">
    <div class="lbHead">
      <div>
        <div class="lbT">Smart Money</div>
        <div class="lbS">
          {{ fmtNum(allInvestors.length) }} individu non-pengendali · total ≈ {{ fmtRupiahShort(totalSmartMoneyVal) }} · menampilkan {{ fmtNum(visibleInvestors.length) }}
        </div>
      </div>
      <div class="smSearchWrap">
        <input
          v-model="searchQuery"
          type="search"
          class="smSearchInput"
          placeholder="Cari nama investor atau kode emiten…"
        />
      </div>
    </div>

    <div v-if="!visibleInvestors.length" class="kosongGrafik" style="margin-top: 14px;">
      Tidak ada investor Smart Money yang cocok dengan pencarian.
    </div>

    <div v-else class="smList">
      <div
        v-for="(inv, idx) in visibleInvestors"
        :key="inv.key"
        class="smCard"
        :class="{ open: expandedKey === inv.key }"
      >
        <button type="button" class="smCardHead" @click="toggleExpand(inv.key)">
          <div class="smCardLeft">
            <span class="smRank num">#{{ idx + 1 }}</span>
            <div>
              <div class="smName">{{ inv.name }}</div>
              <div class="smSub">
                {{ inv.issuerCount }} emiten · Terbesar: <b>{{ inv.topTicker }}</b>
              </div>
            </div>
          </div>
          <div class="smCardRight">
            <div class="smVal num">{{ fmtRupiahShort(inv.totalVal) }}</div>
            <span class="smChev">{{ expandedKey === inv.key ? '▲' : '▼' }}</span>
          </div>
        </button>

        <div v-if="expandedKey === inv.key" class="smCardBody">
          <div class="ovStrip">
            <div class="ovKotak">
              <div class="k">Total nilai kepemilikan (est.)</div>
              <div class="v num" :style="{ color: OI_COLORS.green }">{{ fmtRupiahShort(inv.totalVal) }}</div>
              <div class="n">berdasarkan harga EOD terakhir</div>
            </div>
            <div class="ovKotak">
              <div class="k">Jumlah emiten</div>
              <div class="v num">{{ inv.issuerCount }}</div>
              <div class="n">posisi ≥1% / ≥5% KSEI</div>
            </div>
            <div class="ovKotak">
              <div class="k">Posisi terbesar</div>
              <div class="v num">{{ inv.topTicker }}</div>
              <div class="n">{{ fmtRupiahShort(inv.topVal) }}</div>
            </div>
            <div class="ovKotak">
              <div class="k">Kategori</div>
              <div class="v" style="font-size: 13px;">Individu Non-Pengendali</div>
              <div class="n">Smart Money</div>
            </div>
          </div>

          <PortfolioValueChart
            :active-rows="inv.rows"
            :steps="getInvestorSteps(inv)"
            :eod-data="eodData"
            :storage-key="`sm_${inv.key}`"
          />

          <div v-if="getCompositionSegments(inv).length" class="smCompBox">
            <div class="smCompTitle">Komposisi menurut nilai</div>
            <div class="smCompBar">
              <div
                v-for="seg in getCompositionSegments(inv)"
                :key="seg.ticker"
                :style="{ width: `${Math.max(1, seg.pct)}%`, background: seg.color }"
                :title="`${seg.ticker}: ${seg.pct.toFixed(1)}%`"
              ></div>
            </div>
            <div class="smCompLeg">
              <span v-for="seg in getCompositionSegments(inv)" :key="seg.ticker" class="smLegItem">
                <i :style="{ background: seg.color }"></i>
                <b>{{ seg.ticker }}</b> {{ seg.pct.toFixed(1) }}%
              </span>
            </div>
          </div>

          <div class="tableWrap" style="margin-top: 12px;">
            <table class="tbl">
              <thead>
                <tr>
                  <th>Emiten</th>
                  <th style="text-align: right;">Saham</th>
                  <th style="text-align: right;">Porsi</th>
                  <th style="text-align: right;">Nilai (est.)</th>
                  <th style="text-align: right;">% Portofolio</th>
                </tr>
              </thead>
              <tbody>
                <tr
                  v-for="r in inv.rows"
                  :key="r.ticker"
                  style="cursor: pointer;"
                  @click="jumpToIssuer(r.ticker)"
                >
                  <td>
                    <b style="color: var(--green);">{{ r.ticker }}</b>
                    <div class="shSub">{{ r.issuer }}</div>
                  </td>
                  <td class="num" style="text-align: right;">{{ fmtNum(r.shares) }}</td>
                  <td class="num" style="text-align: right;">{{ fmtPct(r.pct) }}</td>
                  <td class="num" style="text-align: right;">{{ fmtRupiahShort(r.val) }}</td>
                  <td class="num" style="text-align: right;">{{ r.weight.toFixed(1) }}%</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </div>

    <div v-if="filteredInvestors.length > displayLimit" class="insMore" style="margin-top: 14px;">
      <button type="button" class="ovPil" @click="displayLimit += 40">
        Tampilkan {{ Math.min(40, filteredInvestors.length - displayLimit) }} lagi · sisa {{ fmtNum(filteredInvestors.length - displayLimit) }}
      </button>
    </div>
  </div>
</template>

<style scoped>
.smPaneWrap {
  width: 100%;
}
.smSearchWrap {
  min-width: 240px;
}
.smSearchInput {
  width: 100%;
  background: #0b1511;
  border: 1px solid #1e3128;
  color: #e6efe9;
  padding: 7px 11px;
  font-size: 12px;
  border-radius: 6px;
}
.smList {
  display: flex;
  flex-direction: column;
  gap: 8px;
  margin-top: 12px;
}
.smCard {
  background: #0a130f;
  border: 1px solid #1b2c24;
  border-radius: 8px;
  overflow: hidden;
}
.smCardHead {
  width: 100%;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  padding: 12px 14px;
  background: transparent;
  border: 0;
  color: #e6efe9;
  text-align: left;
  cursor: pointer;
}
.smCardHead:hover {
  background: rgba(70, 196, 110, 0.05);
}
.smCardLeft {
  display: flex;
  align-items: center;
  gap: 10px;
  min-width: 0;
}
.smRank {
  font-size: 11px;
  color: #7d8f86;
  min-width: 28px;
}
.smName {
  font-size: 13.5px;
  font-weight: 700;
  color: #ffffff;
}
.smSub {
  font-size: 11px;
  color: #8da79a;
  margin-top: 2px;
}
.smCardRight {
  display: flex;
  align-items: center;
  gap: 10px;
  flex-shrink: 0;
}
.smVal {
  font-size: 13.5px;
  font-weight: 700;
  color: #46c46e;
}
.smChev {
  font-size: 10px;
  color: #7d8f86;
}
.smCardBody {
  padding: 0 14px 14px;
  border-top: 1px solid #16241d;
}
.smCompBox {
  margin-top: 12px;
  padding: 10px 12px;
  background: #070e0b;
  border: 1px solid #182720;
  border-radius: 6px;
}
.smCompTitle {
  font-size: 11px;
  color: #8da79a;
  margin-bottom: 6px;
}
.smCompBar {
  display: flex;
  height: 8px;
  border-radius: 4px;
  overflow: hidden;
  gap: 1px;
}
.smCompLeg {
  display: flex;
  flex-wrap: wrap;
  gap: 10px;
  margin-top: 8px;
  font-size: 11px;
  color: #cdd9d2;
}
.smLegItem {
  display: inline-flex;
  align-items: center;
  gap: 5px;
}
.smLegItem i {
  display: inline-block;
  width: 8px;
  height: 8px;
  border-radius: 2px;
}
</style>
