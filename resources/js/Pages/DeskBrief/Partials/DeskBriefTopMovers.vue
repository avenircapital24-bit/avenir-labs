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

const getStockLogo = (symbol) => `https://assets.stockbit.com/logos/companies/${symbol}.png`;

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

  if (abs > 0 && abs < 100_000) {
    if (abs >= 1000) {
      return prefix + (abs / 1000).toFixed(2).replace('.', ',') + ' T';
    }
    return prefix + abs.toFixed(1).replace('.', ',') + ' M';
  }

  if (abs >= 1_000_000_000_000) {
    return prefix + (abs / 1_000_000_000_000).toFixed(2).replace('.', ',') + ' T';
  } else if (abs >= 1_000_000_000) {
    return prefix + (abs / 1_000_000_000).toFixed(1).replace('.', ',') + ' M';
  } else if (abs >= 1_000_000) {
    return prefix + (abs / 1_000_000).toFixed(1).replace('.', ',') + ' Jt';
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

  if (activeTab.value === 'gainer' || activeTab.value === 'loser') {
    return formatPrice(item.last_close);
  }

  if (activeTab.value === 'value') {
    if (item.value_str) return item.value_str;
    if (item.value !== undefined && item.value !== null) return formatMoneyValue(item.value);
    if (item.trading_value !== undefined && item.trading_value !== null) return formatMoneyValue(item.trading_value);
    if (item.val !== undefined && item.val !== null) return formatMoneyValue(item.val);
    return formatPrice(item.last_close);
  }

  if (activeTab.value === 'volume') {
    if (item.volume_str) return item.volume_str;
    if (item.volume !== undefined && item.volume !== null) return formatVolumeValue(item.volume);
    if (item.vol !== undefined && item.vol !== null) return formatVolumeValue(item.vol);
    return formatPrice(item.last_close);
  }

  if (activeTab.value === 'net_buy') {
    if (item.net_flow) return item.net_flow;
    if (item.net_buy !== undefined && item.net_buy !== null) return formatMoneyValue(item.net_buy);
    if (item.net_buy_val !== undefined && item.net_buy_val !== null) return formatMoneyValue(item.net_buy_val);
    if (item.net !== undefined && item.net !== null) return formatMoneyValue(item.net);
    if (item.foreign_net !== undefined && item.foreign_net !== null) return formatMoneyValue(item.foreign_net);
    return formatPrice(item.last_close);
  }

  if (activeTab.value === 'net_sell') {
    if (item.net_flow) return item.net_flow;
    if (item.net_sell !== undefined && item.net_sell !== null) return formatMoneyValue(item.net_sell);
    if (item.net_sell_val !== undefined && item.net_sell_val !== null) return formatMoneyValue(item.net_sell_val);
    if (item.net !== undefined && item.net !== null) return formatMoneyValue(item.net);
    if (item.foreign_net !== undefined && item.foreign_net !== null) return formatMoneyValue(item.foreign_net);
    return formatPrice(item.last_close);
  }

  return formatPrice(item.last_close);
}

function formatDisplaySub(item) {
  if (!item) return '-';

  if (item.sub) return item.sub;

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
    <div class="movers-list">
      <div
        v-for="(item, idx) in currentItems"
        :key="(item.code || item.symbol) + idx"
        class="mover-row"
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
          <div class="price-text">{{ formatDisplayValue(item) }}</div>
          <div
            class="change-text"
            :class="isPositive(item) ? 'pos' : 'neg'"
          >
            {{ formatDisplaySub(item) }}
          </div>
        </div>
      </div>

      <div v-if="!currentItems.length" class="empty-state">
        Data tidak tersedia.
      </div>
    </div>

    <!-- Footer Action Button & Note -->
    <div class="movers-footer" style="display:flex;align-items:center;justify-content:space-between">
      <button class="expand-btn" @click="isExpanded = !isExpanded">
        {{ isExpanded ? 'Lebih Sedikit ∧' : 'Selengkapnya ›' }}
      </button>
      <div style="font-size:10.5px;color:var(--muted,#7C7C76)">{{ noteText }}</div>
    </div>
  </div>
</template>

<style scoped>
.movers-card {
  padding: 16px 20px;
  background: var(--card, #121212);
  border-radius: 12px;
  border: 1px solid var(--line, #222);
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
  color: var(--green, #46C46E);
  font-weight: 600;
}
.live .d {
  width: 6px;
  height: 6px;
  border-radius: 50%;
  background: var(--green, #46C46E);
  box-shadow: 0 0 6px var(--green, #46C46E);
}

/* Tabs */
.movers-tabs-wrapper {
  border-bottom: 1px solid var(--line, #242424);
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
  color: var(--green, #46C46E);
  font-weight: 700;
}
.tab-btn.active::after {
  content: '';
  position: absolute;
  bottom: 0;
  left: 0;
  right: 0;
  height: 2px;
  background: var(--green, #46C46E);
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
  padding: 12px 4px;
  border-bottom: 1px solid var(--line, #1f1f1f);
  transition: background 0.1s ease;
  min-width: 0;
}
.mover-row:last-child {
  border-bottom: none;
}
.mover-row:hover {
  background: rgba(255, 255, 255, 0.02);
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
  color: var(--green, #46C46E);
}
.change-text.neg {
  color: var(--red, #E2705C);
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
  color: var(--green, #46C46E);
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
  .movers-card {
    padding: 14px 14px;
  }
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
</style>
