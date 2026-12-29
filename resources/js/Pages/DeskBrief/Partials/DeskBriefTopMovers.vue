<script setup>
import { ref, computed } from 'vue';
import { MOVERS } from './MockDataPanel567.js';

const props = defineProps({
  topMovers: {
    type: Object,
    default: () => ({
      gainers: [],
      losers: [],
      values: [],
      volumes: [],
      frequencies: [],
      net_buy: [],
      net_sell: []
    })
  }
});

const activeTab = ref('gainer'); // 'gainer' | 'loser' | 'value' | 'volume' | 'net_buy' | 'net_sell'
const isExpanded = ref(false);
const failedLogos = ref({});

const tabs = [
  { id: 'gainer', name: 'Top Gainer' },
  { id: 'loser', name: 'Top Loser' },
  { id: 'value', name: 'Top Value' },
  { id: 'volume', name: 'Top Volume' },
  { id: 'net_buy', name: 'Top Net Buy Foreign' },
  { id: 'net_sell', name: 'Top Net Sell Foreign' }
];

const getStockLogo = (symbol) => `https://assets.stockbit.com/logos/companies/${symbol ? symbol.toUpperCase() : ''}.png`;

function openTerminal(item) {
  const code = item.code || item.symbol;
  if (!code) return;
  window.location.href = `/desk-brief/terminal?symbol=${code.toUpperCase()}`;
}

const currentItems = computed(() => {
  let list = [];
  const keyMap = {
    gainer: 'gainers',
    loser: 'losers',
    value: 'values',
    volume: 'volumes',
    net_buy: 'net_buy',
    net_sell: 'net_sell'
  };
  
  const moversKeyMap = {
    gainer: 'gainer',
    loser: 'loser',
    value: 'value',
    volume: 'volume',
    net_buy: 'netbuy',
    net_sell: 'netsell'
  };

  const propKey = keyMap[activeTab.value];
  if (props.topMovers && props.topMovers[propKey] && props.topMovers[propKey].length > 0) {
    list = props.topMovers[propKey];
  } else if (MOVERS && MOVERS.tabs && MOVERS.tabs[moversKeyMap[activeTab.value]]) {
    list = MOVERS.tabs[moversKeyMap[activeTab.value]];
  }

  return isExpanded.value ? list : list.slice(0, 5);
});

function resolveLogoUrl(item) {
  const sym = item.code || item.symbol;
  if (item.logo_url) return item.logo_url;
  if (sym) return getStockLogo(sym);
  return null;
}

function formatPrice(val) {
  if (val === null || val === undefined) return '-';
  return Number(val).toLocaleString('id-ID');
}

function formatMoneyValue(val) {
  if (val === null || val === undefined || isNaN(val)) return null;
  let num = Number(val);
  const prefix = num < 0 ? '-' : (num > 0 ? '+' : '');
  let abs = Math.abs(num);

  if (abs >= 1_000_000_000) {
    return prefix + (abs / 1_000_000_000).toFixed(2).replace('.', ',') + ' B';
  } else if (abs >= 1_000_000) {
    return prefix + (abs / 1_000_000).toFixed(2).replace('.', ',') + ' M';
  } else if (abs > 0 && abs < 100_000) {
    return prefix + abs.toFixed(2).replace('.', ',') + ' B';
  }
  return prefix + abs.toLocaleString('id-ID');
}

function formatVolumeValue(val) {
  if (val === null || val === undefined || isNaN(val)) return null;
  const num = Number(val);
  const abs = Math.abs(num);
  return abs.toLocaleString('id-ID') + ' lot';
}

function formatDisplayValue(item) {
  if (!item) return '-';

  if (item.price !== undefined && item.price !== null) {
    return Number(item.price).toLocaleString('id-ID');
  }
  if (item.last_close !== undefined && item.last_close !== null) {
    return Number(item.last_close).toLocaleString('id-ID');
  }
  return '-';
}

function formatNetFlowValue(val) {
  if (val === null || val === undefined || isNaN(val)) return '-';
  let num = Number(val);
  let abs = Math.abs(num);

  if (abs >= 1_000_000_000) {
    return (abs / 1_000_000_000).toFixed(2) + ' B';
  } else if (abs >= 1_000_000) {
    return (abs / 1_000_000).toFixed(2) + ' M';
  } else if (abs > 0 && abs < 100_000) {
    return abs.toFixed(2) + ' B';
  } else if (abs >= 100_000 && abs < 1_000_000) {
    return (abs / 1000).toFixed(2) + ' B';
  }
  return abs.toFixed(2) + ' B';
}

function formatDisplaySub(item) {
  if (!item) return '-';

  if (activeTab.value === 'net_buy' || activeTab.value === 'net_sell') {
    const netVal = item.foreign_net ?? item.net_buy ?? item.net_sell ?? item.net_buy_val ?? item.net_sell_val ?? item.net;
    if (netVal !== undefined && netVal !== null && netVal !== '' && !isNaN(netVal)) {
      return formatNetFlowValue(netVal);
    }

    if (item.net_flow !== undefined && item.net_flow !== null) {
      if (!isNaN(item.net_flow)) return formatNetFlowValue(item.net_flow);
      return item.net_flow;
    }

    if (item.sub) {
      let s = String(item.sub);
      let clean = s.replace(',', '.');
      let match = clean.match(/([0-9]+(?:\.[0-9]+)?)/);
      if (match) {
        let num = parseFloat(match[1]);
        if (!isNaN(num)) {
          if (s.includes('B') || s.includes('Miliar')) {
            return num.toFixed(2) + ' B';
          }
          if (s.includes('M') || s.includes('Jt')) {
            if (num < 1000) {
              return num.toFixed(2) + ' B';
            } else {
              return (num / 1000).toFixed(2) + ' B';
            }
          }
          return num.toFixed(2) + ' B';
        }
      }
      return s;
    }
    return '-';
  }

  if (item.sub) return item.sub;

  if (activeTab.value === 'value') {
    if (item.value_str) return item.value_str;
    const tv = item.trading_value ?? item.value ?? item.val ?? item.value_traded;
    if (tv !== undefined && tv !== null) return formatMoneyValue(tv);
  }

  if (activeTab.value === 'volume') {
    if (item.volume_str) return item.volume_str;
    const vol = item.volume ?? item.vol;
    if (vol !== undefined && vol !== null) return formatVolumeValue(vol);
  }

  const pctVal = item.price_pct !== undefined ? Number(item.price_pct) : (item.chg !== undefined ? Number(item.chg) : 0);
  const pctStr = (item.price_pct !== undefined || item.chg !== undefined)
    ? (pctVal > 0 ? `+${pctVal.toFixed(2)}%` : `${pctVal.toFixed(2)}%`)
    : '';

  if (activeTab.value === 'gainer' || activeTab.value === 'loser') {
    const abs = item.change_abs !== undefined 
      ? (item.change_abs > 0 ? `+${Number(item.change_abs).toLocaleString('id-ID')}` : `${Number(item.change_abs).toLocaleString('id-ID')}`)
      : (item.last_close && (item.price_pct || item.chg) ? (pctVal > 0 ? `+${Math.round(item.last_close * (pctVal / 100))}` : `${Math.round(item.last_close * (pctVal / 100))}`) : '');

    if (abs && pctStr) return `${abs}(${pctStr})`;
    if (pctStr) return pctStr;
    return '-';
  }

  const abs = item.change_abs !== undefined 
    ? (item.change_abs > 0 ? `+${Number(item.change_abs).toLocaleString('id-ID')}` : `${Number(item.change_abs).toLocaleString('id-ID')}`)
    : '';

  if (abs && pctStr) return `${abs}(${pctStr})`;
  if (pctStr) return pctStr;
  return '-';
}

function isPositive(item) {
  if (activeTab.value === 'loser' || activeTab.value === 'net_sell') return false;
  if (item.chg !== undefined) return Number(item.chg) >= 0;
  if (item.price_pct !== undefined) return Number(item.price_pct) >= 0;
  if (item.change_abs !== undefined) return Number(item.change_abs) >= 0;
  return true;
}

function getMetricColorClass() {
  if (activeTab.value === 'value' || activeTab.value === 'volume') return 'white';
  if (activeTab.value === 'net_buy') return 'pos';
  if (activeTab.value === 'net_sell') return 'neg';
  return 'white';
}

const noteText = computed(() => {
  const meta = {
    gainer: 'Kenaikan harga 1D terbesar',
    loser: 'Penurunan harga 1D terbesar',
    value: 'Nilai transaksi 1D terbesar',
    volume: 'Volume (lembar saham) 1D terbesar',
    net_buy: 'Net beli asing 1D terbesar',
    net_sell: 'Net jual asing 1D terbesar',
  };
  const desc = meta[activeTab.value] || '';
  const prevDate = MOVERS.prev_date || '2026-07-23';
  const curDate = MOVERS.date || '2026-07-24';
  const univ = MOVERS.universe || 959;
  return `${desc} · basis ${prevDate} → ${curDate} · universe ${univ} emiten`;
});

// Background circle color based on stock symbol for avatars without images
const avatarColors = [
  '#0d9488', '#059669', '#2563eb', '#7c3aed', '#c026d3', '#db2777', '#d97706', '#dc2626'
];
function getAvatarBg(symbol) {
  const sym = symbol || '';
  if (!sym) return '#222';
  let hash = 0;
  for (let i = 0; i < sym.length; i++) hash += sym.charCodeAt(i);
  return avatarColors[hash % avatarColors.length];
}
</script>

<template>
  <div class="card span12 movers-card">
    <!-- Header -->
    <div class="chd">
      <div class="t">
        MOVERS
        <span class="subtext" style="color:var(--faint);font-weight:400;text-transform:none;letter-spacing:0;margin-left:6px">
          (Sectors.app EOD &amp; Foreign Flow)
        </span>
      </div>
      <div class="meta">
        <span class="live"><span class="d"></span>Live EOD</span>
      </div>
    </div>

    <!-- Scrollable Tab Strip -->
    <div class="movers-tabs-wrapper">
      <div class="movers-tabs">
        <button
          v-for="t in tabs"
          :key="t.id"
          class="tab-btn"
          :class="{ active: activeTab === t.id }"
          @click="activeTab = t.id"
        >
          {{ t.name }}
        </button>
      </div>
    </div>

    <!-- Movers List -->
    <div class="movers-list table-scroll-wrapper">
      <div
        v-for="(item, idx) in currentItems"
        :key="(item.code || item.symbol) + idx"
        class="mover-row"
        @click="openTerminal(item)"
      >
        <!-- Left: Logo + Symbol & Badge + Name -->
        <div class="mover-left">
          <div class="avatar-box">
            <img
              v-if="resolveLogoUrl(item) && !failedLogos[item.code || item.symbol]"
              :src="resolveLogoUrl(item)"
              :alt="item.code || item.symbol"
              class="avatar-img"
              @error="failedLogos[item.code || item.symbol] = true"
            />
            <div
              v-else
              class="avatar-fallback"
              :style="{ backgroundColor: getAvatarBg(item.code || item.symbol) }"
            >
              {{ (item.code || item.symbol) ? (item.code || item.symbol).substring(0, 2) : 'ST' }}
            </div>
          </div>

          <div class="mover-info">
            <div class="symbol-row">
              <span class="symbol-text">{{ item.code || item.symbol }}</span>
              <span
                v-if="item.badge"
                class="mover-badge"
                :class="item.badge_type || (isPositive(item) ? 'purp' : 'danger')"
              >
                {{ item.badge }}
              </span>
            </div>
            <div class="name-text" :title="item.name || item.code || item.symbol">{{ item.name || item.code || item.symbol }}</div>
          </div>
        </div>

        <!-- Right: Price / Metric Value & Change -->
        <div class="mover-right">
          <template v-if="activeTab === 'gainer' || activeTab === 'loser'">
            <div class="price-text">{{ formatDisplayValue(item) }}</div>
            <div
              class="change-text"
              :class="isPositive(item) ? 'pos' : 'neg'"
            >
              {{ formatDisplaySub(item) }}
            </div>
          </template>
          <template v-else>
            <div
              class="metric-value-text"
              :class="getMetricColorClass()"
            >
              {{ formatDisplaySub(item) }}
            </div>
          </template>
        </div>
      </div>

      <div v-if="!currentItems.length" class="empty-state">
        Data tidak tersedia.
      </div>
    </div>

    <!-- Footer Action Button -->
    <div class="movers-footer">
      <button class="expand-btn" @click="isExpanded = !isExpanded">
        {{ isExpanded ? 'Lebih Sedikit ∧' : 'Selengkapnya ›' }}
      </button>
    </div>
  </div>
</template>

<style scoped>
.movers-card {
  background: var(--card);
}

.chd {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-bottom: 14px;
}
.chd .t {
  font-size: 13px;
  letter-spacing: 0.08em;
  text-transform: uppercase;
  color: var(--ink, #fff);
  font-weight: 700;
}
.chd .meta {
  font-size: 10px;
  color: var(--muted, #888);
}
.live {
  display: flex;
  align-items: center;
  gap: 5px;
  color: var(--green, #35D68F);
  font-weight: 600;
}
.live .d {
  width: 6px;
  height: 6px;
  border-radius: 50%;
  background: var(--green, #35D68F);
  box-shadow: 0 0 6px var(--green, #35D68F);
}

/* Tabs */
.movers-tabs-wrapper {
  border-bottom: 1px solid var(--line, #1D2E26);
  margin-bottom: 12px;
  overflow-x: auto;
  -webkit-overflow-scrolling: touch;
  scrollbar-width: none; /* Firefox */
}
.movers-tabs-wrapper::-webkit-scrollbar {
  display: none; /* Chrome/Safari */
}
.movers-tabs {
  display: flex;
  gap: 20px;
  min-width: max-content;
}
.tab-btn {
  background: transparent;
  border: none;
  color: var(--muted, #7C7C76);
  font-size: 13px;
  font-weight: 600;
  padding: 8px 2px 10px 2px;
  cursor: pointer;
  position: relative;
  transition: color 0.15s ease;
  white-space: nowrap;
}
.tab-btn:hover {
  color: var(--ink, #eaeae7);
}
.tab-btn.active {
  color: var(--green, #35D68F);
  font-weight: 700;
}
.tab-btn.active::after {
  content: '';
  position: absolute;
  bottom: 0;
  left: 0;
  right: 0;
  height: 2px;
  background: var(--green, #35D68F);
  border-radius: 2px 2px 0 0;
}

/* List Rows */
.movers-list {
  display: flex;
  flex-direction: column;
}
.mover-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 12px 6px;
  border-bottom: 1px solid var(--line, #1f1f1f);
  transition: background 0.15s ease;
  min-width: 0;
  cursor: pointer;
  border-radius: 4px;
}
.mover-row:last-child {
  border-bottom: none;
}
.mover-row:hover {
  background: var(--surface-control);
}

/* Mover Left */
.mover-left {
  display: flex;
  align-items: center;
  gap: 12px;
  min-width: 0;
  flex: 1;
}
.avatar-box {
  width: 38px;
  height: 38px;
  border-radius: 50%;
  overflow: hidden;
  flex-shrink: 0;
  background: #1a1a1a;
}
.avatar-img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}
.avatar-fallback {
  width: 100%;
  height: 100%;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 11px;
  font-weight: 700;
  color: #ffffff;
  text-transform: uppercase;
}

.mover-info {
  display: flex;
  flex-direction: column;
  gap: 2px;
  min-width: 0;
  flex: 1;
}
.symbol-row {
  display: flex;
  align-items: center;
  gap: 6px;
}
.symbol-text {
  font-size: 14px;
  font-weight: 700;
  color: var(--ink, #eaeae7);
}
.name-text {
  font-size: 11px;
  color: var(--muted, #7c7c76);
  width: 100%;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

/* Badges */
.mover-badge {
  font-size: 9px;
  font-weight: 700;
  padding: 1px 5px;
  border-radius: 4px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  line-height: 1.2;
}
.mover-badge.warn {
  background: #3f2d11;
  color: #f59e0b;
  border: 1px solid #78350f;
}
.mover-badge.purp {
  background: #2e1065;
  color: #c084fc;
  border: 1px solid #581c87;
}
.mover-badge.ok {
  background: #064e3b;
  color: #34d399;
  border: 1px solid #047857;
}
.mover-badge.danger {
  background: #450a0a;
  color: #f87171;
  border: 1px solid #991b1b;
}

/* Mover Right */
.mover-right {
  display: flex;
  flex-direction: column;
  align-items: flex-end;
  gap: 2px;
  flex-shrink: 0;
  margin-left: 10px;
}
.price-text {
  font-size: 14px;
  font-weight: 700;
  color: var(--ink, #eaeae7);
}
.change-text {
  font-size: 11px;
  font-weight: 600;
  white-space: nowrap;
}
.change-text.pos {
  color: var(--green, #35D68F);
}
.change-text.neg {
  color: var(--red, #F2596E);
}

.metric-value-text {
  font-size: 14px;
  font-weight: 700;
  white-space: nowrap;
}
.metric-value-text.white {
  color: var(--ink, #eaeae7);
}
.metric-value-text.pos {
  color: var(--green, #35D68F);
}
.metric-value-text.neg {
  color: var(--red, #F2596E);
}

.empty-state {
  padding: 16px;
  text-align: center;
  font-size: 12px;
  color: var(--muted, #7C7C76);
}

/* Footer Action */
.movers-footer {
  margin-top: 10px;
  padding-top: 8px;
}
.expand-btn {
  background: transparent;
  border: none;
  color: var(--green, #35D68F);
  font-size: 12px;
  font-weight: 600;
  cursor: pointer;
  padding: 4px 0;
  display: flex;
  align-items: center;
  gap: 4px;
  transition: opacity 0.15s ease;
}
.expand-btn:hover {
  opacity: 0.8;
}

@media (max-width: 640px) {
  .subtext {
    display: none;
  }
  .mover-left {
    gap: 8px;
  }
  .avatar-box {
    width: 34px;
    height: 34px;
  }
  .symbol-text {
    font-size: 13px;
  }
  .price-text {
    font-size: 13px;
  }
  .change-text {
    font-size: 10.5px;
  }
}

/* Tema terang: label memakai alas muda dengan teks tua. */
html[data-theme='light'] .mover-badge.warn { background: #FEF3C7; color: #854D0E; border-color: #FCD34D; }
html[data-theme='light'] .mover-badge.purp { background: #F3E8FF; color: #6B21A8; border-color: #D8B4FE; }
html[data-theme='light'] .mover-badge.ok { background: #DCFCE7; color: #166534; border-color: #86EFAC; }
html[data-theme='light'] .mover-badge.danger { background: #FEE2E2; color: #991B1B; border-color: #FCA5A5; }
html[data-theme='light'] .avatar-box { background: var(--inset); }
</style>
