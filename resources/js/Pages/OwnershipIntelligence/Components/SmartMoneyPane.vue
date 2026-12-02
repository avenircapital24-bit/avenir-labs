<script setup>
import { ref, computed } from 'vue';
import {
  rawOwnershipData,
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
  pfLangkahForEntity,
} from '@/Composables/useOwnershipV2Helpers';
import PortfolioValueChart from './PortfolioValueChart.vue';

const emit = defineEmits(['navigate-issuer']);

const searchQuery = ref('');
const sortBy = ref('tot'); // 'tot' | 'ret' | 'n' | 'akt' | 'nama'
const filterBy = ref('all'); // 'all' | 'pos' | 'neg' | 'chg'
const expandedKey = ref(null);
const detailTab = ref('aktivitas'); // 'aktivitas' | 'holdings' | 'ringkasan'
const actFilter = ref('all'); // 'all' | 'buy' | 'sell'
const displayLimit = ref(36);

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
    list = list.filter((inv) => inv.retPct != null && inv.retPct > 0);
  } else if (filterBy.value === 'neg') {
    list = list.filter((inv) => inv.retPct != null && inv.retPct < 0);
  } else if (filterBy.value === 'chg') {
    list = list.filter((inv) => inv.recentChanges && inv.recentChanges.length > 0);
  }

  const sorted = list.slice();
  if (sortBy.value === 'ret') {
    sorted.sort((a, b) => (b.retPct ?? -999) - (a.retPct ?? -999));
  } else if (sortBy.value === 'n') {
    sorted.sort((a, b) => b.issuerCount - a.issuerCount || b.totalVal - a.totalVal);
  } else if (sortBy.value === 'akt') {
    sorted.sort((a, b) => b.activityVal - a.activityVal || b.totalVal - a.totalVal);
  } else if (sortBy.value === 'nama') {
    sorted.sort((a, b) => a.name.localeCompare(b.name));
  } else {
    sorted.sort((a, b) => b.totalVal - a.totalVal);
  }

  return sorted;
});

const visibleInvestors = computed(() => filteredInvestors.value.slice(0, displayLimit.value));

const totalSmartMoneyVal = computed(() => {
  return allInvestors.value.reduce((s, inv) => s + (inv.totalVal || 0), 0);
});

function toggleExpand(key) {
  if (expandedKey.value === key) {
    expandedKey.value = null;
  } else {
    expandedKey.value = key;
    detailTab.value = 'aktivitas';
    actFilter.value = 'all';
  }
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

const DONUT_COLORS = ['#5B8DEF', '#3DC9E0', '#8BD94A', '#F2C94C', '#F2994A', '#B589F5', '#2BD4B0', '#E8742C'];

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
  const R = 48;
  const C = 2 * Math.PI * R;
  let offset = 0;
  return inv.rows.slice(0, 7).map((r, i) => {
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
      logo: ms[r.ticker]?.logo_url || '',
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
        <div class="lbS">
          {{ fmtNum(allInvestors.length) }} individu non-pengendali · total ≈ {{ fmtRupiahShort(totalSmartMoneyVal) }} · menampilkan {{ fmtNum(visibleInvestors.length) }}
        </div>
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
          <button type="button" class="ovPil" :class="{ on: sortBy === 'tot' }" @click="sortBy = 'tot'">Nilai portofolio</button>
          <button type="button" class="ovPil" :class="{ on: sortBy === 'ret' }" @click="sortBy = 'ret'">Return</button>
          <button type="button" class="ovPil" :class="{ on: sortBy === 'n' }" @click="sortBy = 'n'">Jumlah emiten</button>
          <button type="button" class="ovPil" :class="{ on: sortBy === 'akt' }" @click="sortBy = 'akt'">Aktivitas terbaru</button>
          <button type="button" class="ovPil" :class="{ on: sortBy === 'nama' }" @click="sortBy = 'nama'">Nama A–Z</button>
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
        :class="{ open: expandedKey === inv.key }"
      >
        <div class="smCard" @click="toggleExpand(inv.key)">
          <div class="smL">
            <div class="smT">Portofolio {{ inv.name }}</div>
            <div v-if="inv.retPct != null" class="smRetRow">
              <span class="smRet num" :style="{ color: inv.retPct >= 0 ? OI_COLORS.green : OI_COLORS.red }">
                {{ inv.retPct >= 0 ? '+' : '' }}{{ inv.retPct.toFixed(2).replace('.', ',') }}%
              </span>
              <span class="smRl">Return</span>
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
          </div>

          <div class="smDn">
            <svg viewBox="0 0 120 120">
              <circle cx="60" cy="60" r="48" fill="none" stroke="#16241d" stroke-width="14" />
              <circle
                v-for="arc in getDonutArcs(inv)"
                :key="arc.ticker"
                cx="60"
                cy="60"
                r="48"
                fill="none"
                :stroke="arc.color"
                stroke-width="14"
                :stroke-dasharray="arc.dashArray"
                :stroke-dashoffset="arc.dashOffset"
                transform="rotate(-90 60 60)"
              />
            </svg>
            <div class="smAvC">{{ getInitials(inv.name) }}</div>
            <div
              v-for="lg in getDonutLogos(inv)"
              :key="lg.ticker"
              class="smLg"
              :style="{ left: lg.left, top: lg.top }"
              :title="lg.ticker"
            >
              <img v-if="lg.logo" :src="lg.logo" :alt="lg.ticker" />
              <span v-else>{{ lg.ticker.slice(0, 2) }}</span>
            </div>
          </div>
        </div>

        <div v-if="expandedKey === inv.key" class="smCardBody">
          <div class="smDetHead">
            <button type="button" class="smBackBtn" @click="expandedKey = null">‹ Kembali</button>
            <div class="smDetTabs">
              <button type="button" class="ovPil" :class="{ on: detailTab === 'aktivitas' }" @click="detailTab = 'aktivitas'">Aktivitas Trading</button>
              <button type="button" class="ovPil" :class="{ on: detailTab === 'holdings' }" @click="detailTab = 'holdings'">Holdings ({{ inv.issuerCount }})</button>
              <button type="button" class="ovPil" :class="{ on: detailTab === 'ringkasan' }" @click="detailTab = 'ringkasan'">Ringkasan</button>
            </div>
          </div>

          <template v-if="detailTab === 'aktivitas'">
            <div class="ovStrip">
              <div class="ovKotak">
                <div class="k">Total beli</div>
                <div class="v num" :style="{ color: OI_COLORS.green }">+{{ fmtRupiahShort(getInvestorActivitySummary(inv).beli) }}</div>
              </div>
              <div class="ovKotak">
                <div class="k">Total jual</div>
                <div class="v num" :style="{ color: OI_COLORS.red }">-{{ fmtRupiahShort(getInvestorActivitySummary(inv).jual) }}</div>
              </div>
              <div class="ovKotak">
                <div class="k">Net</div>
                <div class="v num" :style="{ color: getInvestorActivitySummary(inv).net >= 0 ? OI_COLORS.green : OI_COLORS.red }">
                  {{ getInvestorActivitySummary(inv).net >= 0 ? '+' : '-' }}{{ fmtRupiahShort(Math.abs(getInvestorActivitySummary(inv).net)) }}
                </div>
              </div>
            </div>
            <div class="smCtrlGrp" style="margin: 10px 0;">
              <button type="button" class="ovPil" :class="{ on: actFilter === 'all' }" @click="actFilter = 'all'">Semua</button>
              <button type="button" class="ovPil" :class="{ on: actFilter === 'buy' }" @click="actFilter = 'buy'">Beli</button>
              <button type="button" class="ovPil" :class="{ on: actFilter === 'sell' }" @click="actFilter = 'sell'">Jual</button>
            </div>
            <div v-if="!getInvestorActivitySummary(inv).items.filter(x => actFilter === 'all' || (actFilter === 'buy' ? x.isBuy : !x.isBuy)).length" class="kosongGrafik">
              Belum ada pergerakan posisi yang tercatat.
            </div>
            <div v-else class="tableWrap">
              <table class="tbl">
                <thead>
                  <tr>
                    <th>Tanggal</th>
                    <th>Emiten</th>
                    <th>Arah</th>
                    <th style="text-align: right;">Δ Saham</th>
                    <th style="text-align: right;">Nilai (est.)</th>
                  </tr>
                </thead>
                <tbody>
                  <tr
                    v-for="(it, idx) in getInvestorActivitySummary(inv).items.filter(x => actFilter === 'all' || (actFilter === 'buy' ? x.isBuy : !x.isBuy))"
                    :key="idx"
                    style="cursor: pointer;"
                    @click="it.ticker && jumpToIssuer(it.ticker)"
                  >
                    <td class="num">{{ it.date || it.tgl || '—' }}</td>
                    <td><b style="color: var(--green);">{{ it.ticker || '—' }}</b></td>
                    <td><span :class="it.isBuy ? 'up' : 'dn'">{{ it.isBuy ? 'Beli' : 'Jual' }}</span></td>
                    <td class="num" style="text-align: right;">{{ fmtNum(it.ds || it.deltaShares || 0) }}</td>
                    <td class="num" style="text-align: right;">{{ fmtRupiahShort(it.absVal) }}</td>
                  </tr>
                </tbody>
              </table>
            </div>
          </template>

          <template v-else-if="detailTab === 'holdings'">
            <div class="tableWrap" style="margin-top: 10px;">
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
          </template>

          <template v-else>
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
          </template>
        </div>
      </div>
    </div>

    <div v-if="filteredInvestors.length > displayLimit" class="insMore" style="margin-top: 14px;">
      <button type="button" class="ovPil" @click="displayLimit += 36">
        Tampilkan {{ Math.min(36, filteredInvestors.length - displayLimit) }} lagi · sisa {{ fmtNum(filteredInvestors.length - displayLimit) }}
      </button>
    </div>
  </div>
</template>

<style scoped>
.smPaneWrap {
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
  background: #0b1511;
  border: 1px solid #1e3128;
  color: #e6efe9;
  padding: 9px 12px;
  font-size: 12.5px;
  border-radius: 8px;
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
  color: #7c8b84;
  margin-right: 4px;
}
.smGrid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(360px, 1fr));
  gap: 12px;
  margin-top: 14px;
  align-items: start;
}
@media (max-width: 600px) {
  .smGrid {
    grid-template-columns: 1fr;
  }
}
.smCardWrap {
  background: #0f1513;
  border: 1px solid #1b2c24;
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
  background: rgba(70, 196, 110, 0.03);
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
  color: #edede8;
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
  color: #7c8b84;
}
.smSub {
  font-size: 11.5px;
  color: #6b8077;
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
  color: #c7d1cc;
  font-weight: 600;
}
.smPc {
  width: 68px;
  flex: none;
  color: #b6b6b0;
}
.up {
  color: #46c46e;
  font-weight: 600;
}
.dn {
  color: #e2705c;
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
.smAvC {
  position: absolute;
  left: 50%;
  top: 50%;
  width: 56px;
  height: 56px;
  margin: -28px 0 0 -28px;
  border-radius: 50%;
  background: #101a16;
  display: flex;
  align-items: center;
  justify-content: center;
  color: #46c46e;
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
  border: 1px solid #0b1210;
}
.smLg img {
  width: 100%;
  height: 100%;
  object-fit: contain;
}
.smCardBody {
  padding: 12px 18px 18px;
  border-top: 1px solid #182720;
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
  border: 1px solid #243830;
  color: #e6efe9;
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
