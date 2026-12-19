<script setup>
import { ref, computed, watch } from 'vue';
import {
  rawOwnershipData,
  historyOwnershipData,
  eodData,
  kongloData,
  masterStocks,
  setSelected,
  fmtPct,
} from '@/Composables/useOwnershipLogic';
import {
  OI_COLORS,
  fmtNum,
  fmtRupiahShort,
  buildSmartMoneyList,
  computePrdReturn,
  fmtDateShortId,
  getTickerLogoUrl,
  getGroupPhoto,
} from '@/Composables/useOwnershipV2Helpers';
import PortfolioDetailPage from './PortfolioDetailPage.vue';

const emit = defineEmits(['navigate-issuer']);

const searchQuery = ref('');
const sortBy = ref('tot'); // 'tot' | 'ret' | 'n' | 'akt' | 'nama'
const sortDir = ref(-1); // -1 desc (or A-Z when nama=1)
const filterBy = ref('all'); // 'all' | 'pos' | 'neg' | 'chg'
const selectedInvestor = ref(null);
const displayLimit = ref(60);
const showAllCards = ref(false);
const prdRetCache = new Map();

watch([rawOwnershipData, historyOwnershipData, eodData], () => {
  prdRetCache.clear();
});

function getInvReturn(inv) {
  if (!inv) return null;
  if (prdRetCache.has(inv.key)) return prdRetCache.get(inv.key);
  // Gunakan retPct cepat dari list; hitung computePrdReturn hanya jika diperlukan
  const val = inv.retPct ?? null;
  prdRetCache.set(inv.key, val);
  return val;
}

const latestDateShort = computed(() => {
  const d = rawOwnershipData.value?.stats?.latestDate || '';
  return d ? fmtDateShortId(d) : '';
});

function toggleSort(col) {
  if (sortBy.value === col) {
    sortDir.value = -sortDir.value;
  } else {
    sortBy.value = col;
    sortDir.value = col === 'nama' ? 1 : -1;
  }
  showAllCards.value = false;
}

const allInvestors = computed(() => {
  return buildSmartMoneyList(rawOwnershipData.value, eodData.value, kongloData.value);
});

const filteredInvestors = computed(() => {
  let list = allInvestors.value;
  const q = searchQuery.value.trim().toLowerCase();
  if (q) {
    list = list.filter((inv) => {
      if (inv.name.toLowerCase().includes(q)) return true;
      return inv.rows.some(
        (r) => r.ticker.toLowerCase().includes(q) || (r.issuer || '').toLowerCase().includes(q)
      );
    });
  }

  if (filterBy.value === 'pos') {
    list = list.filter((inv) => {
      const r = getInvReturn(inv);
      return r != null && r > 0;
    });
  } else if (filterBy.value === 'neg') {
    list = list.filter((inv) => {
      const r = getInvReturn(inv);
      return r != null && r < 0;
    });
  } else if (filterBy.value === 'chg') {
    list = list.filter((inv) => inv.recentChanges && inv.recentChanges.length > 0);
  }

  const sorted = list.slice();
  const d = sortDir.value;
  if (sortBy.value === 'ret') {
    sorted.sort((a, b) => {
      const ra = getInvReturn(a);
      const rb = getInvReturn(b);
      if (ra == null && rb == null) return b.totalVal - a.totalVal;
      if (ra == null) return 1;
      if (rb == null) return -1;
      return (d < 0 ? rb - ra : ra - rb) || b.totalVal - a.totalVal;
    });
  } else if (sortBy.value === 'n') {
    sorted.sort((a, b) => (d < 0 ? b.issuerCount - a.issuerCount : a.issuerCount - b.issuerCount) || b.totalVal - a.totalVal);
  } else if (sortBy.value === 'akt') {
    sorted.sort((a, b) => (d < 0 ? b.activityVal - a.activityVal : a.activityVal - b.activityVal) || b.totalVal - a.totalVal);
  } else if (sortBy.value === 'nama') {
    sorted.sort((a, b) => d * a.name.localeCompare(b.name));
  } else {
    sorted.sort((a, b) => (d < 0 ? b.totalVal - a.totalVal : a.totalVal - b.totalVal));
  }

  return sorted;
});

const visibleInvestors = computed(() => {
  if (showAllCards.value) return filteredInvestors.value;
  return filteredInvestors.value.slice(0, displayLimit.value);
});

const totalSmartMoneyVal = computed(() => {
  return allInvestors.value.reduce((s, inv) => s + (inv.totalVal || 0), 0);
});

function openDetail(inv) {
  selectedInvestor.value = inv;
}

function getInvestorActivitySummary(inv) {
  const steps = getInvestorSteps(inv) || [];
  let beli = 0;
  let jual = 0;
  const items = steps.map((st) => {
    const val = Number(st.val || st.nilai || 0);
    const isBuy = (st.ds || st.deltaShares || 0) > 0 || st.dir === 'BUY' || st.dir === 'NEW' || st.dir === 'INCREASE';
    if (isBuy) beli += Math.abs(val);
    else jual += Math.abs(val);
    return { ...st, isBuy, absVal: Math.abs(val) };
  });
  return { beli, jual, net: beli - jual, items };
}

function jumpToIssuer(ticker) {
  setSelected(`E:${ticker}`);
  emit('navigate-issuer', ticker);
}

const DONUT_COLORS = ['#3B82F6', '#EF4444', '#F97316', '#6089C9', '#C76B6B', '#CC8854', '#8CA7D6', '#D49494', '#D9AA82'];

function getInitials(name) {
  const parts = String(name || '')
    .replace(/[^A-Za-z0-9\s]/g, ' ')
    .trim()
    .split(/\s+/)
    .filter(Boolean);
  if (!parts.length) return 'SM';
  if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase();
  return (parts[0][0] + parts[1][0]).toUpperCase();
}

function getDonutArcs(inv) {
  if (!inv || !inv.rows.length || !inv.totalVal) return [];
  const rows = [...inv.rows].sort((a, b) => (b.val || 0) - (a.val || 0));
  const R = 44;
  const C = 2 * Math.PI * R;
  let offset = 0;
  return rows.slice(0, 7).map((r, i) => {
    const frac = Math.max(0.01, r.val / inv.totalVal);
    const len = frac * C;
    const arc = {
      ticker: r.ticker,
      color: DONUT_COLORS[i % DONUT_COLORS.length],
      dashArray: `${len.toFixed(2)} ${(C - len).toFixed(2)}`,
      dashOffset: (-offset).toFixed(2),
    };
    offset += len;
    return arc;
  });
}

const failedLogos = ref({});

function getDonutLogos(inv) {
  if (!inv || !inv.rows.length || !inv.totalVal) return [];
  const ms = masterStocks.value || {};
  let cum = 0;
  return inv.rows.slice(0, 6).map((r) => {
    const frac = Math.max(0.01, r.val / inv.totalVal);
    const mid = cum + frac / 2;
    cum += frac;
    if (frac < 0.05) return null;
    const ang = mid * 2 * Math.PI - Math.PI / 2;
    const radPct = 40; // 48/120 = 40%
    return {
      ticker: r.ticker,
      logo: getTickerLogoUrl(r.ticker, ms),
      left: `${(50 + Math.cos(ang) * radPct).toFixed(1)}%`,
      top: `${(50 + Math.sin(ang) * radPct).toFixed(1)}%`,
    };
  }).filter(Boolean);
}

function dirBadge(dir) {
  if (dir === 'NEW') return { text: 'Baru', cls: 'up' };
  if (dir === 'EXIT') return { text: 'Keluar', cls: 'dn' };
  if (dir === 'INCREASE' || dir === 'BUY') return { text: 'Tambah', cls: 'up' };
  return { text: 'Kurangi', cls: 'dn' };
}

function fmtDeltaPctShort(dp) {
  if (dp == null || !Number.isFinite(dp)) return '—';
  const abs = Math.abs(dp);
  const sign = dp > 0 ? '+' : dp < 0 ? '-' : '';
  if (abs > 0 && abs < 0.01) return `${sign}<0,01%`;
  return `${sign}${abs.toFixed(2).replace('.', ',')}%`;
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
        <!-- <div class="lbS">
          {{ fmtNum(allInvestors.length) }} individu non-pengendali · total ≈ {{ fmtRupiahShort(totalSmartMoneyVal) }} · menampilkan {{ fmtNum(visibleInvestors.length) }}
        </div> -->
      </div>
    </div>

    <div class="smControls">
      <input
        v-model="searchQuery"
        type="search"
        class="smSearchInput"
        placeholder="Cari nama atau kode emiten…"
      />
      <div class="smCtrlRow">
        <div class="smCtrlGrp">
          <span class="smCtrlLbl">Urutkan</span>
          <button type="button" class="ovPil" :class="{ on: sortBy === 'tot' }" @click="toggleSort('tot')">
            Nilai portofolio{{ sortBy === 'tot' ? (sortDir < 0 ? ' · ▼ terbesar' : ' · ▲ terkecil') : '' }}
          </button>
          <button type="button" class="ovPil" :class="{ on: sortBy === 'ret' }" @click="toggleSort('ret')">
            Return 1 Thn{{ sortBy === 'ret' ? (sortDir < 0 ? ' · ▼ terbesar' : ' · ▲ terkecil') : '' }}
          </button>
          <button type="button" class="ovPil" :class="{ on: sortBy === 'n' }" @click="toggleSort('n')">
            Jumlah emiten{{ sortBy === 'n' ? (sortDir < 0 ? ' · ▼ terbesar' : ' · ▲ terkecil') : '' }}
          </button>
          <button type="button" class="ovPil" :class="{ on: sortBy === 'akt' }" @click="toggleSort('akt')">
            Aktivitas terbaru{{ sortBy === 'akt' ? (sortDir < 0 ? ' · ▼ terbesar' : ' · ▲ terkecil') : '' }}
          </button>
          <button type="button" class="ovPil" :class="{ on: sortBy === 'nama' }" @click="toggleSort('nama')">
            Nama A–Z{{ sortBy === 'nama' ? (sortDir > 0 ? ' · A→Z' : ' · Z→A') : '' }}
          </button>
        </div>
        <div class="smCtrlGrp">
          <span class="smCtrlLbl">Filter</span>
          <button type="button" class="ovPil" :class="{ on: filterBy === 'all' }" @click="filterBy = 'all'">Semua</button>
          <button type="button" class="ovPil" :class="{ on: filterBy === 'pos' }" @click="filterBy = 'pos'">Return positif</button>
          <button type="button" class="ovPil" :class="{ on: filterBy === 'neg' }" @click="filterBy = 'neg'">Return negatif</button>
          <button type="button" class="ovPil" :class="{ on: filterBy === 'chg' }" @click="filterBy = 'chg'">Ada perubahan</button>
        </div>
      </div>
    </div>

    <div v-if="!visibleInvestors.length" class="kosongGrafik" style="margin-top: 14px;">
      Tidak ada investor Smart Money yang cocok dengan pencarian.
    </div>

    <div v-else class="smGrid">
      <div
        v-for="inv in visibleInvestors"
        :key="inv.key"
        class="smCardWrap"
      >
        <div class="smCard" @click="openDetail(inv)">
          <div class="smL">
            <div class="smT">Portofolio {{ inv.name }}</div>
            <div v-if="getInvReturn(inv) != null" class="smRetRow">
              <span class="smRet num" :style="{ color: getInvReturn(inv) >= 0 ? 'var(--green)' : 'var(--red)' }">
                {{ getInvReturn(inv) >= 0 ? '+' : '' }}{{ getInvReturn(inv).toFixed(2).replace('.', ',') }}%
              </span>
              <span class="smRl">Return 1 Thn</span>
            </div>
            <div class="smSub">
              {{ inv.issuerCount }} emiten · {{ fmtRupiahShort(inv.totalVal) }}
            </div>
            <div v-if="inv.recentChanges.length" class="smChs">
              <div v-for="c in inv.recentChanges" :key="c.ticker" class="smCh">
                <b>{{ c.ticker }}</b>
                <span class="smPc num">{{ fmtDeltaPctShort(c.dp) }}</span>
                <span :class="dirBadge(c.dir).cls">{{ dirBadge(c.dir).text }}</span>
              </div>
            </div>
            <div v-else class="smSub" style="margin-top: 10px;">
              Tidak ada perubahan di periode terakhir
            </div>
            <div v-if="latestDateShort" class="smUpd">Diperbarui {{ latestDateShort }}</div>
          </div>

          <div class="smDn">
            <svg viewBox="0 0 120 120">
              <circle cx="60" cy="60" r="44" fill="none" stroke="var(--card2, #16241d)" stroke-width="20" />
              <circle
                v-for="arc in getDonutArcs(inv)"
                :key="arc.ticker"
                cx="60"
                cy="60"
                r="44"
                fill="none"
                :stroke="arc.color"
                stroke-width="20"
                :stroke-dasharray="arc.dashArray"
                :stroke-dashoffset="arc.dashOffset"
                transform="rotate(-90 60 60)"
              />
            </svg>
            <img
              v-if="getGroupPhoto(inv.name)"
              class="smAvImg"
              :src="getGroupPhoto(inv.name)"
              :alt="inv.name"
            />
            <div v-else class="smAvC">{{ getInitials(inv.name) }}</div>
            <div
              v-for="lg in getDonutLogos(inv)"
              :key="lg.ticker"
              class="smLg"
              :style="{ left: lg.left, top: lg.top }"
              :title="lg.ticker"
            >
              <img
                v-if="lg.logo && !failedLogos[lg.ticker]"
                :src="lg.logo"
                :alt="lg.ticker"
                @error="failedLogos[lg.ticker] = true"
              />
              <span v-else>{{ lg.ticker.slice(0, 2) }}</span>
            </div>
          </div>
        </div>
      </div>
    </div>

    <div v-if="!showAllCards && filteredInvestors.length > visibleInvestors.length" class="insMore" style="margin-top: 14px;">
      <button type="button" class="ovPil" @click="showAllCards = true">
        Tampilkan semua {{ fmtNum(filteredInvestors.length) }} individu
      </button>
    </div>

    <PortfolioDetailPage
      :entity="selectedInvestor"
      @close="selectedInvestor = null"
      @navigate-issuer="jumpToIssuer"
    />
  </div>
</template>

<style scoped>
.smPaneWrap {
  padding: 12px 18px;
  width: 100%;
}
.smControls {
  margin-top: 10px;
  display: flex;
  flex-direction: column;
  gap: 10px;
}
.smSearchInput {
  width: 100%;
  background: var(--card, #0b1511);
  border: 1px solid var(--line, #1e3128);
  color: var(--ink, #e6efe9);
  padding: 9px 12px;
  font-size: 12.5px;
  border-radius: 8px;
}
.smSearchInput::placeholder {
  color: var(--muted, #7c8b84);
}
.smCtrlRow {
  display: flex;
  flex-wrap: wrap;
  gap: 12px;
  align-items: center;
  justify-content: space-between;
}
.smCtrlGrp {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  align-items: center;
}
.smCtrlLbl {
  font-size: 11px;
  color: var(--muted, #7c8b84);
  margin-right: 4px;
}
.smGrid {
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: 12px;
  margin-top: 14px;
  align-items: start;
}
@media (max-width: 1024px) {
  .smGrid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}
.smUpd {
  margin-top: 10px;
  font-size: 11px;
  color: var(--muted, #6b7d75);
}
@media (max-width: 600px) {
  .smGrid {
    grid-template-columns: 1fr;
  }
  .smPaneWrap{
    padding: 5px;
  }
}
.smCardWrap {
  background: var(--card);
  border: 1px solid var(--line, #1b2c24);
  border-radius: 14px;
  overflow: hidden;
}
.smCardWrap.open {
  grid-column: 1 / -1;
}
.smCard {
  display: flex;
  justify-content: space-between;
  gap: 12px;
  padding: 18px 18px 16px;
  cursor: pointer;
}
.smCard:hover {
  background: var(--greensoft, rgba(70, 196, 110, 0.03));
}
.smL {
  min-width: 0;
  flex: 1;
  display: flex;
  flex-direction: column;
}
.smT {
  font-weight: 700;
  font-size: 16px;
  color: var(--ink, #edede8);
  line-height: 1.25;
}
.smRetRow {
  margin-top: 6px;
  display: flex;
  align-items: baseline;
  gap: 6px;
}
.smRet {
  font-weight: 700;
  font-size: 20px;
}
.smRl {
  font-size: 12.5px;
  color: var(--muted, #7c8b84);
}
.smSub {
  font-size: 11.5px;
  color: var(--muted, #6b8077);
  margin-top: 4px;
}
.smChs {
  margin: 10px 0 4px;
}
.smCh {
  display: flex;
  gap: 10px;
  font-size: 12.5px;
  padding: 2px 0;
  align-items: baseline;
}
.smCh b {
  width: 46px;
  flex: none;
  color: var(--ink, #c7d1cc);
  font-weight: 600;
}
.smPc {
  width: 68px;
  flex: none;
  color: var(--ink2, #b6b6b0);
}
.up {
  color: var(--green, #46c46e);
  font-weight: 600;
}
.dn {
  color: var(--red, #e2705c);
  font-weight: 600;
}
.smDn {
  position: relative;
  width: 120px;
  height: 120px;
  flex: none;
  align-self: center;
}
.smDn svg {
  width: 100%;
  height: 100%;
  display: block;
}
.smAvImg {
  position: absolute;
  left: 50%;
  top: 50%;
  width: 56px;
  height: 56px;
  margin: -28px 0 0 -28px;
  border-radius: 50%;
  object-fit: cover;
  object-position: center 20%;
  border: 1px solid var(--line2, #263d31);
  background: #fff;
}
.smAvC {
  position: absolute;
  left: 50%;
  top: 50%;
  width: 56px;
  height: 56px;
  margin: -28px 0 0 -28px;
  border-radius: 50%;
  background: var(--card2, #101a16);
  border: 1px solid var(--line, #263d31);
  display: flex;
  align-items: center;
  justify-content: center;
  color: var(--green, #46c46e);
  font-weight: 700;
  font-size: 16px;
}
.smLg {
  position: absolute;
  width: 21px;
  height: 21px;
  margin: -10.5px 0 0 -10.5px;
  border-radius: 50%;
  background: #fff;
  display: flex;
  align-items: center;
  justify-content: center;
  overflow: hidden;
  font-weight: 700;
  font-size: 8px;
  color: #16201c;
  border: 1px solid var(--line2, #0b1210);
}
.smLg img {
  width: 100%;
  height: 100%;
  object-fit: contain;
}
.smCardBody {
  padding: 12px 18px 18px;
  border-top: 1px solid var(--line, #182720);
}
.smDetHead {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
  margin-bottom: 12px;
}
.smBackBtn {
  background: transparent;
  border: 1px solid var(--line2, #243830);
  color: var(--ink, #e6efe9);
  padding: 5px 10px;
  border-radius: 6px;
  font-size: 12px;
  cursor: pointer;
}
.smDetTabs {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}
</style>
