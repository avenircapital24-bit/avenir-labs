<template>
  <div class="card span12 stmap-wrap">
    <!-- Header Controls -->
    <div class="stmap-head">
      <div class="chd" style="margin:0">
        <div class="t">
          <b>11.</b>PETA BURSA — STOCK HEATMAP 
          <span class="sub-desc">
            (ukuran = {{ sortMode === 'mcap' ? 'market cap' : 'return' }} · warna = return · klik emiten untuk analisis terminal)
          </span>
        </div>
      </div>
      
      <div class="stmap-ctrls">
        <!-- Back Button to Reset Sector Zoom (Moved outside #stmap) -->
        <button
          v-if="currentZoom"
          type="button"
          class="stmap-back-btn"
          @click="resetZoom"
        >
          <span class="ar">←</span>
          <span>Semua Sektor</span>
          <span class="sub">({{ currentZoom }})</span>
        </button>

        <!-- View Mode: Heatmap vs List -->
        <div class="seg seg-view">
          <button :class="{ on: viewType === 'heatmap' }" @click="viewType = 'heatmap'">
            <svg class="w-3.5 h-3.5 inline-block mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z" />
            </svg>
            Heatmap
          </button>
          <button :class="{ on: viewType === 'list' }" @click="viewType = 'list'">
            <svg class="w-3.5 h-3.5 inline-block mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 10h16M4 14h16M4 18h16" />
            </svg>
            List
          </button>
        </div>

        <!-- Sort Mode: Market Cap vs Return -->
        <div class="seg seg-sort">
          <button :class="{ on: sortMode === 'mcap' }" @click="sortMode = 'mcap'; redraw()">Market Cap</button>
          <button :class="{ on: sortMode === 'ret' }" @click="sortMode = 'ret'; redraw()">Return</button>
        </div>
      </div>
    </div>

    <!-- Scale Legend & Breadth Counter (Top Full-Width) -->
    <div class="scale scale-top">
      <div class="scale-labels">
        <span class="breadth-down">▼ {{ breadthStats.down }} Emiten Turun</span>
        <span v-if="breadthStats.flat > 0" class="breadth-flat">{{ breadthStats.flat }} Tetap</span>
        <span class="breadth-up">▲ {{ breadthStats.up }} Emiten Naik</span>
        <span style="color:var(--muted);font-size:10.5px;margin-left:6px">&middot; seluruh {{ breadthStats.up + breadthStats.down + breadthStats.flat }} emiten (1H)</span>
      </div>
      <span id="stmapScale" class="scale-bar"></span>
    </div>

    <!-- Main Container -->
    <div id="stmap" ref="stmapContainer">
      <!-- HEATMAP VIEW MODE -->
      <template v-if="viewType === 'heatmap'">
        <div v-if="!layoutTiles.length" class="stmap-empty">
          Belum ada data emiten untuk {{ currentZoom ? `sektor ${currentZoom}` : 'peta bursa' }}.
        </div>
        <!-- HTML Treemap Tiles Overlay -->
        <div v-else class="stmap-tiles-wrap" :style="{ width: stageWidth + 'px', height: stageHeight + 'px' }">
          <div 
            v-for="tile in layoutTiles" 
            :key="tile.id"
            class="stmap-tile"
            :title="`${tile.name}: ${tile.retStr}`"
            :style="{
              left: tile.x + 'px',
              top: tile.y + 'px',
              width: tile.w + 'px',
              height: tile.h + 'px',
              backgroundColor: tile.bgColor,
              borderColor: tile.borderColor
            }"
            @click="handleTileClick(tile)"
          >
            <!-- Sector Tile Content (Overview Mode) -->
            <template v-if="!currentZoom">
              <div
                v-if="tile.showTitle"
                class="tile-content sector-tile"
                :class="{ 'is-vertical': tile.isVertical }"
              >
                <span class="sec-label" :style="{ fontSize: tile.titleFontSize + 'px' }">{{ tile.title }}</span>
                <span v-if="tile.showSub" class="sec-ret" :style="{ fontSize: tile.subFontSize + 'px' }">{{ tile.retStr }}</span>
              </div>
            </template>

            <!-- Stock Tile Content (Zoomed Sector Mode) -->
            <template v-else>
              <div class="tile-content stock-tile">
                <!-- Stock Logo Container -->
                <div 
                  v-if="tile.w >= 36 && tile.h >= 36"
                  class="stk-logo-box"
                  :style="{ width: tile.logoSize + 'px', height: tile.logoSize + 'px' }"
                >
                  <img 
                    v-if="!failedLogos[tile.code]"
                    :src="getStockLogo(tile.code)" 
                    :alt="tile.code"
                    class="stk-logo-img"
                    @error="failedLogos[tile.code] = true"
                  />
                  <div v-else class="stk-logo-fallback">
                    {{ tile.code.slice(0, 2) }}
                  </div>
                </div>

                <div class="stk-text-box">
                  <span class="stk-code" :style="{ fontSize: tile.titleFontSize + 'px' }">{{ tile.code }}</span>
                  <span 
                    v-if="tile.h >= 24"
                    class="stk-ret" 
                    :style="{ fontSize: tile.subFontSize + 'px' }"
                  >
                    {{ tile.retStr }}
                  </span>
                </div>
              </div>
            </template>
          </div>
        </div>
      </template>

      <!-- LIST VIEW MODE -->
      <template v-else>
        <div class="stmap-list-wrap">
          <div class="stmap-list-header">
            <span class="title">
              {{ currentZoom ? `Daftar Emiten Sektor ${currentZoom}` : 'Daftar Emiten Beralokasi Sektor (Semua Sektor)' }}
            </span>
            <span class="subtitle">
              Diurutkan berdasarkan {{ sortMode === 'mcap' ? 'Market Cap Terbesar' : 'Return Tertinggi' }}
            </span>
          </div>

          <div class="stmap-table-responsive">
            <table class="stmap-table">
              <thead>
                <tr>
                  <th class="text-center w-12">#</th>
                  <th>EMITEN</th>
                  <th>SEKTOR</th>
                  <th class="text-right">MARKET CAP</th>
                  <th class="text-right">RETURN 1D</th>
                  <th class="text-center w-28">AKSI</th>
                </tr>
              </thead>
              <tbody>
                <tr 
                  v-for="(stk, idx) in activeListItems" 
                  :key="stk.code || stk.name"
                  class="stmap-row"
                  @click="openTerminal(stk.code || stk.name)"
                >
                  <td class="text-center idx-cell">{{ idx + 1 }}</td>
                  <td>
                    <div class="flex items-center gap-2.5">
                      <div class="w-7 h-7 rounded bg-[var(--card2)] border border-[var(--line2)] flex items-center justify-center overflow-hidden shrink-0">
                        <img 
                          v-if="!failedLogos[stk.code]"
                          :src="getStockLogo(stk.code)" 
                          :alt="stk.code" 
                          class="w-full h-full object-contain p-0.5"
                          @error="failedLogos[stk.code] = true"
                        />
                        <span v-else class="text-[10px] font-bold text-[var(--green)]">
                          {{ (stk.code || stk.name).slice(0, 2) }}
                        </span>
                      </div>
                      <div>
                        <div class="font-bold text-[var(--ink)] text-[12px] flex items-center gap-1.5">
                          {{ stk.code || stk.name }}
                        </div>
                        <div class="text-[10.5px] text-[var(--muted)] truncate max-w-[180px]">
                          {{ stk.name }}
                        </div>
                      </div>
                    </div>
                  </td>
                  <td class="text-[11.5px] text-[var(--muted)] font-medium">
                    {{ stk.sector || currentZoom || 'Finance' }}
                  </td>
                  <td class="text-right font-mono text-[12px] text-[var(--muted)] whitespace-nowrap">
                    Rp {{ formatNum(stk.mcap || stk.marketCap || 0) }} T
                  </td>
                  <td class="text-right font-mono font-bold text-[12px] whitespace-nowrap">
                    <span :class="stk.wret >= 0 ? 'text-[var(--green)]' : 'text-[var(--red)]'">
                      {{ stk.wret >= 0 ? '+' : '' }}{{ (stk.wret || 0).toFixed(2) }}%
                    </span>
                  </td>
                  <td class="text-center">
                    <button class="btn-terminal-link" @click.stop="openTerminal(stk.code)">
                      Terminal →
                    </button>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </template>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, onMounted, onUnmounted, watch, nextTick } from 'vue';
import * as d3 from 'd3';

const props = defineProps({
  sectors: { type: Array, default: () => [] },
  sectorStocks: { type: Object, default: () => ({}) }
});

const stmapContainer = ref(null);
const sortMode = ref('mcap'); // 'mcap' | 'ret'
const viewType = ref('heatmap'); // 'heatmap' | 'list'
const currentZoom = ref(null); // Sector Name or null
const failedLogos = ref({});
const stageWidth = ref(800);
const stageHeight = ref(540);
let resizeObserver = null;

// Stockbit Logo CDN URL
const getStockLogo = (symbol) => {
  if (!symbol) return '';
  return `https://assets.stockbit.com/logos/companies/${symbol.toUpperCase()}.png`;
};

// Format Number helper
const formatNum = (val) => {
  if (val == null || isNaN(val)) return '0';
  const num = Number(val);
  if (num < 1 && num > 0) {
    return num.toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  }
  return num.toLocaleString('id-ID', { minimumFractionDigits: 1, maximumFractionDigits: 1 });
};

// Sector Name Normalization Map
const sectorNameMap = {
  'Banking': 'Financials',
  'Financials': 'Financials',
  'Telecom': 'Infrastructures',
  'Infrastructure': 'Infrastructures',
  'Infrastructures': 'Infrastructures',
  'Consumer Staples': 'Consumer Non-Cyclicals',
  'Consumer Non-Cyclical': 'Consumer Non-Cyclicals',
  'Consumer Non-Cyclicals': 'Consumer Non-Cyclicals',
  'Retail': 'Consumer Cyclicals',
  'Consumer Cyclical': 'Consumer Cyclicals',
  'Consumer Cyclicals': 'Consumer Cyclicals',
  'Mining': 'Energy',
  'Energy': 'Energy',
  'Industrial': 'Industrials',
  'Industrials': 'Industrials',
  'Transportation': 'Transportation & Logistic',
  'Transportation & Logistic': 'Transportation & Logistic',
  'Property': 'Properties & Real Estate',
  'Properties & Real Estate': 'Properties & Real Estate',
  'Healthcare': 'Healthcare',
  'Health': 'Healthcare',
  'Basic Materials': 'Basic Materials',
  'Technology': 'Technology',
  'Tech': 'Technology',
};

const shortNameMap = {
  'Consumer Non-Cyclicals': { full: 'Consumer Non-Cyclicals', mid: 'Consumer Non-C.', short: 'Non-Cyc.', micro: 'NON-CYC' },
  'Consumer Cyclicals': { full: 'Consumer Cyclicals', mid: 'Consumer Cyclical', short: 'Cyclical', micro: 'CYC' },
  'Properties & Real Estate': { full: 'Properties & Real Estate', mid: 'Properties & RE', short: 'Property', micro: 'PROP' },
  'Transportation & Logistic': { full: 'Transportation & Logistic', mid: 'Transportation', short: 'Transport', micro: 'TRANS' },
  'Basic Materials': { full: 'Basic Materials', mid: 'Basic Materials', short: 'Basic Mat.', micro: 'BASIC' },
  'Infrastructures': { full: 'Infrastructures', mid: 'Infrastructures', short: 'Infra', micro: 'INFRA' },
  'Industrials': { full: 'Industrials', mid: 'Industrials', short: 'Industrial', micro: 'IND' },
  'Financials': { full: 'Financials', mid: 'Financials', short: 'Financials', micro: 'FIN' },
  'Healthcare': { full: 'Healthcare', mid: 'Healthcare', short: 'Health', micro: 'HLTH' },
  'Technology': { full: 'Technology', mid: 'Technology', short: 'Tech', micro: 'TECH' },
  'Energy': { full: 'Energy', mid: 'Energy', short: 'Energy', micro: 'NRG' }
};

const OFFICIAL_11_SECTORS = [
  'Financials',
  'Energy',
  'Basic Materials',
  'Industrials',
  'Consumer Non-Cyclicals',
  'Consumer Cyclicals',
  'Healthcare',
  'Properties & Real Estate',
  'Technology',
  'Infrastructures',
  'Transportation & Logistic'
];

function getColor(c) {
  if (c > 0.005) return d3.scaleLinear().domain([0, 1, 3, 5]).range(["#34A867", "#1E7E4A", "#125732", "#06361D"]).clamp(true)(c);
  if (c < -0.005) return d3.scaleLinear().domain([-5, -3, -1, 0]).range(["#450A0A", "#7F1D1D", "#B91C1C", "#D94848"]).clamp(true)(c);
  return '#B5A61C';
}

function getStocksForSector(secName) {
  const stdName = sectorNameMap[secName] || secName;
  let propList = null;

  if (props.sectorStocks) {
    propList = props.sectorStocks[secName] || props.sectorStocks[stdName];
    if (!propList) {
      const key = Object.keys(props.sectorStocks).find(k => 
        k.toLowerCase().includes(stdName.toLowerCase()) || stdName.toLowerCase().includes(k.toLowerCase())
      );
      if (key) propList = props.sectorStocks[key];
    }
  }

  let list = [];
  if (propList && propList.length) {
    list = propList.map(s => ({
      code: s.code,
      name: s.name || s.code,
      wret: Number(s.change || 0),
      mcap: Number(s.marketCap || s.mcap || 0),
      value: Number(s.marketCap || s.mcap || 0.1),
      sector: stdName
    }));
  }

  if (!list.length) return [];

  if (sortMode.value === 'ret') {
    list.sort((a, b) => b.wret - a.wret);
  } else {
    list.sort((a, b) => b.mcap - a.mcap);
  }

  const returns = list.map(s => s.wret);
  const minRet = Math.min(...returns);
  const maxRet = Math.max(...returns);
  const retRange = maxRet - minRet;

  list.forEach(s => {
    if (retRange > 0.001) {
      const norm = (s.wret - minRet) / retRange;
      s.retWeight = 15 + Math.pow(norm, 1.2) * 85;
    } else {
      s.retWeight = 50;
    }
  });

  return list;
}

function getSectorMarketCap(secName) {
  const stocks = getStocksForSector(secName);
  return stocks.reduce((sum, s) => sum + (s.mcap || s.value || 0), 0);
}

function getSectorData() {
  const inputSectors = (props.sectors && props.sectors.length) ? props.sectors : [];
  
  const sectorReturnMap = {};
  inputSectors.forEach(s => {
    const stdName = sectorNameMap[s.name] || s.name;
    if (OFFICIAL_11_SECTORS.includes(stdName)) {
      sectorReturnMap[stdName] = Number(s.change || 0);
    }
  });

  const result = OFFICIAL_11_SECTORS.map(secName => {
    const wret = sectorReturnMap[secName] !== undefined ? sectorReturnMap[secName] : 0.0;
    const mcap = getSectorMarketCap(secName);
    return {
      name: secName,
      rawName: secName,
      wret: wret,
      mcap: mcap,
      value: mcap > 0 ? mcap : 0.1
    };
  }).filter(s => s.mcap > 0 || sectorReturnMap[s.name] !== undefined);

  if (!result.length) return [];

  if (sortMode.value === 'ret') {
    result.sort((a, b) => b.wret - a.wret);
  } else {
    result.sort((a, b) => b.mcap - a.mcap);
  }

  const returns = result.map(s => s.wret);
  const minRet = Math.min(...returns);
  const maxRet = Math.max(...returns);
  const retRange = maxRet - minRet;

  result.forEach(s => {
    if (retRange > 0.001) {
      const norm = (s.wret - minRet) / retRange;
      s.retWeight = 15 + Math.pow(norm, 1.2) * 85;
    } else {
      s.retWeight = 50;
    }
  });

  return result;
}

// Compute active list items for List View Mode
const activeListItems = computed(() => {
  if (currentZoom.value) {
    return getStocksForSector(currentZoom.value);
  } else {
    let all = [];
    OFFICIAL_11_SECTORS.forEach(secName => {
      all.push(...getStocksForSector(secName));
    });
    if (sortMode.value === 'ret') {
      all.sort((a, b) => b.wret - a.wret);
    } else {
      all.sort((a, b) => b.mcap - a.mcap);
    }
    return all;
  }
});

// Breadth stats: number of stocks up / down / flat in current view
const breadthStats = computed(() => {
  const items = activeListItems.value || [];
  let up = 0;
  let down = 0;
  let flat = 0;
  for (const stk of items) {
    if (stk.wret > 0.005) up++;
    else if (stk.wret < -0.005) down++;
    else flat++;
  }
  return { up, down, flat, total: items.length };
});

// Layout Tiles calculation via D3 Treemap engine
const layoutTiles = ref([]);

function updateTreemapLayout() {
  if (!stmapContainer.value) return;
  const container = stmapContainer.value;
  const W = container.clientWidth || 800;
  const H = W <= 600 ? 460 : 540;
  
  stageWidth.value = W;
  stageHeight.value = H;

  const children = !currentZoom.value ? getSectorData() : getStocksForSector(currentZoom.value);
  if (!children.length) {
    layoutTiles.value = [];
    return;
  }

  const root = d3.hierarchy({ name: currentZoom.value || 'IHSG', children });
  if (sortMode.value === 'ret') {
    root.sum(d => d.retWeight || 0);
  } else {
    root.sum(d => d.mcap || d.value || 1);
  }

  root.sort((a, b) => b.value - a.value);

  d3.treemap()
    .tile(d3.treemapSquarify)
    .size([W, H])
    .paddingInner(currentZoom.value ? 4 : 5)
    .round(true)(root);

  const leaves = root.leaves();
  
  layoutTiles.value = leaves.map((d, i) => {
    const w = Math.max(0, d.x1 - d.x0);
    const h = Math.max(0, d.y1 - d.y0);
    const wret = d.data.wret || 0;
    const name = d.data.name || d.data.code;
    const code = d.data.code || d.data.name;

    const entry = shortNameMap[name] || { full: name, mid: name, short: name, micro: name };
    const retStr = (wret > 0 ? '+' : '') + wret.toFixed(1) + '%';

    // Detect tall & narrow tiles so we can rotate text vertically instead of clipping
    const isVertical = !currentZoom.value && h >= 36 && w < 38 && h > w * 1.6;
    const effW = isVertical ? h : w;
    const effH = isVertical ? w : h;

    const padW = effW < 30 ? 2 : 6;
    const padH = effH < 20 ? 2 : 6;
    const availW = Math.max(4, effW - padW);
    const availH = Math.max(4, effH - padH);

    // Choose best-fitting label tier against effective horizontal width
    const candidates = currentZoom.value
      ? [code]
      : [entry.full, entry.mid, entry.short, entry.micro, entry.micro.slice(0, 2)];

    let titleFontSize = Math.min(13, Math.max(7.5, effW / 5.5));
    let title = candidates[candidates.length - 1];
    if (currentZoom.value) {
      title = code;
    } else {
      // Try fitting each tier at >= 8.5px before falling back to shorter micro label
      const testSize = Math.min(titleFontSize, Math.max(8.5, availW / 8));
      for (const cand of candidates) {
        title = cand;
        if (cand.length * testSize * 0.58 <= availW) break;
      }
    }

    // Clamp font sizes to fit BOTH horizontal width and vertical height
    const maxTitleByW = availW / Math.max(1, title.length * 0.6);
    titleFontSize = Math.min(titleFontSize, maxTitleByW);

    let subFontSize = Math.min(11, Math.max(6.5, effW / 6.5));
    const maxSubByW = availW / Math.max(1, retStr.length * 0.6);
    subFontSize = Math.min(subFontSize, maxSubByW);

    const showTitle = effW >= 12 && effH >= 8 && titleFontSize >= 5.0;
    const showSub = showTitle && effH >= 20 && subFontSize >= 5.5 && (titleFontSize * 1.15 + subFontSize * 1.15) <= availH;

    // Prevent vertical overflow
    const requiredH = (titleFontSize * 1.15) + (showSub ? subFontSize * 1.15 + 2 : 0);
    if (requiredH > availH) {
      const scale = Math.max(0.45, availH / requiredH);
      titleFontSize = titleFontSize * scale;
      subFontSize = subFontSize * scale;
    }

    const logoSize = Math.min(26, Math.max(14, Math.min(w / 3.5, h / 3.5)));

    return {
      id: i,
      x: d.x0,
      y: d.y0,
      w: w,
      h: h,
      name: name,
      code: code,
      title: title,
      retStr: retStr,
      wret: wret,
      data: d.data,
      titleFontSize: Number(titleFontSize.toFixed(1)),
      subFontSize: Number(subFontSize.toFixed(1)),
      showTitle,
      showSub,
      isVertical,
      logoSize: logoSize,
      bgColor: getColor(wret),
      borderColor: wret > 0 ? 'rgba(63, 179, 107, 0.4)' : (wret < 0 ? 'rgba(226, 112, 92, 0.4)' : 'rgba(255, 255, 255, 0.1)')
    };
  });
}

function redraw() {
  nextTick(() => {
    updateTreemapLayout();
  });
}

function handleTileClick(tile) {
  if (!currentZoom.value) {
    // Zoom into Sector
    currentZoom.value = tile.name;
    redraw();
  } else {
    // Open Stock Terminal / Detail
    openTerminal(tile.code);
  }
}

function openTerminal(code) {
  if (!code) return;
  window.location.href = `/desk-brief/terminal?symbol=${code.toUpperCase()}`;
}

function resetZoom() {
  currentZoom.value = null;
  redraw();
}

onMounted(() => {
  nextTick(() => {
    updateTreemapLayout();
    
    // Render color scale bar
    const scale = d3.select("#stmapScale");
    if (scale.node()) {
      scale.selectAll('*').remove();
      for (let i = -5; i <= 5; i += 0.5) {
        scale.append("span")
          .style("flex", "1")
          .style("background", getColor(i));
      }
    }
  });

  if (stmapContainer.value) {
    resizeObserver = new ResizeObserver(() => {
      updateTreemapLayout();
    });
    resizeObserver.observe(stmapContainer.value);
  }
  window.addEventListener('resize', updateTreemapLayout);
});

onUnmounted(() => {
  if (resizeObserver) resizeObserver.disconnect();
  window.removeEventListener('resize', updateTreemapLayout);
});

watch(() => [props.sectors, props.sectorStocks, sortMode.value, currentZoom.value, viewType.value], () => {
  redraw();
}, { deep: true });
</script>

<style scoped>
.chd { display: flex; align-items: center; justify-content: space-between; margin-bottom: 14px; }
.chd .t { font-size: 11px; letter-spacing: .1em; text-transform: uppercase; color: var(--ink2); font-weight: 700; }
.chd .t b { color: var(--muted); font-weight: 700; margin-right: 5px; }
.stmap-wrap { position: relative; }
.sub-desc { color: var(--faint); font-weight: 400; text-transform: none; letter-spacing: 0; }

.stmap-head { display: flex; align-items: center; justify-content: space-between; gap: 14px; margin-bottom: 12px; flex-wrap: wrap; }
.stmap-ctrls { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; margin-left: auto; }

.seg { display: flex; background: var(--surface-control); border: 1px solid var(--line2); border-radius: 4px; overflow: hidden; }
.seg button { background: var(--card2); border: none; color: var(--muted); padding: 6px 12px; font-size: 11px; font-weight: 600; cursor: pointer; font-family: var(--sans); transition: all .15s ease; }
.seg button + button { border-left: 1px solid var(--line2); }
.seg button:hover:not(.on) { background: var(--surface-control); color: var(--ink); }
.seg button.on { background: var(--surface-selected); color: var(--green); box-shadow: inset 0 -2px 0 var(--green); }
.seg-view button.on { color: var(--green); box-shadow: inset 0 -2px 0 var(--green); }

#stmap { width: 100%; min-height: 480px; height: 540px; position: relative; border-radius: 4px; overflow: hidden; background: var(--inset); border: 1px solid var(--line2); }

.stmap-tiles-wrap { position: relative; width: 100%; height: 100%; }

.stmap-tile { 
  position: absolute;
  border-radius: 0px;
  border-style: solid;
  border-width: 1px;
  box-sizing: border-box;
  overflow: hidden;
  cursor: pointer;
  transition: transform 0.15s ease, box-shadow 0.15s ease, filter 0.15s ease;
  user-select: none;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 2px;
}
.stmap-tile:hover {
  transform: scale(1.012);
  z-index: 10;
  box-shadow: 0 8px 24px rgba(0,0,0,0.6);
  filter: brightness(1.15);
  border-color: var(--green) !important;
}

.tile-content {
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  width: 100%;
  height: 100%;
  text-align: center;
  color: #ffffff;
}
.tile-content.is-vertical {
  writing-mode: vertical-rl;
  transform: rotate(180deg);
}

.sector-tile .sec-label { font-family: var(--sans); font-weight: 700; line-height: 1.15; }
.sector-tile .sec-ret { font-family: var(--mono); font-weight: 700; margin-top: 2px; }

.stock-tile { gap: 3px; }
.stk-logo-box {
  border-radius: 4px;
  background: rgba(0,0,0,0.3);
  border: 1px solid rgba(255,255,255,0.15);
  overflow: hidden;
  display: flex;
  align-items: center;
  justify-content: center;
  shrink: 0;
}
.stk-logo-img { width: 100%; height: 100%; object-fit: contain; padding: 1px; }
.stk-logo-fallback { font-size: 9px; font-weight: 800; color: var(--green); }

.stk-text-box { display: flex; flex-direction: column; align-items: center; justify-content: center; line-height: 1.1; }
.stk-code { font-family: var(--sans); font-weight: 800; letter-spacing: -0.01em; }
.stk-ret { font-family: var(--mono); font-weight: 700; opacity: 0.95; }

/* Inline Back Button (outside #stmap) */
.stmap-back-btn {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  background: var(--greensoft);
  border: 1px solid var(--green2);
  border-radius: 4px;
  padding: 6px 12px;
  cursor: pointer;
  font-size: 11.5px;
  font-weight: 700;
  color: var(--ink);
  font-family: var(--sans);
  transition: all .15s ease;
}
.stmap-back-btn:hover { background: var(--surface-selected); border-color: var(--green); }
.stmap-back-btn .ar { color: var(--green); font-size: 13px; font-weight: bold; }
.stmap-back-btn .sub { font-size: 10.5px; color: var(--muted); font-weight: 500; font-family: var(--mono); }

.stmap-empty {
  display: flex;
  align-items: center;
  justify-content: center;
  height: 100%;
  min-height: 240px;
  color: var(--muted);
  font-size: 12.5px;
  padding: 20px;
  text-align: center;
}

/* List View Mode Styling */
.stmap-list-wrap {
  padding: 16px;
  height: 100%;
  overflow-y: auto;
}
.stmap-list-header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  margin-bottom: 14px;
  padding-bottom: 10px;
  border-bottom: 1px solid var(--line2);
  flex-wrap: wrap;
  gap: 8px;
}
.stmap-list-header .title { font-size: 13px; font-weight: 700; color: var(--ink); }
.stmap-list-header .subtitle { font-size: 11px; color: var(--muted); }

.stmap-table-responsive { width: 100%; overflow-x: auto; }
.stmap-table { width: 100%; border-collapse: collapse; text-align: left; }
.stmap-table th { padding: 10px 12px; font-size: 10.5px; font-weight: 700; color: var(--muted); text-transform: uppercase; border-bottom: 1px solid var(--line2); background: var(--card2); }
.stmap-table td { padding: 10px 12px; border-bottom: 1px solid var(--line); }
.stmap-row { cursor: pointer; transition: background 0.15s ease; }
.stmap-row:hover { background: var(--surface-control); }
.idx-cell { font-family: var(--mono); color: var(--muted); font-size: 11px; }

.btn-terminal-link {
  background: var(--greensoft);
  border: 1px solid var(--green2);
  color: var(--green);
  font-size: 11px;
  font-weight: 600;
  padding: 4px 10px;
  border-radius: 4px;
  cursor: pointer;
  transition: all 0.15s ease;
}
.btn-terminal-link:hover {
  background: var(--green);
  color: var(--bg);
}

.scale { display: flex; flex-direction: column; gap: 6px; font-size: 11px; font-weight: 700; color: var(--muted); margin: 0 0 12px; font-family: var(--mono); }
.scale-labels { display: flex; justify-content: space-between; align-items: center; gap: 10px; width: 100%; }
.scale-bar { display: flex; height: 10px; width: 100%; border-radius: 4px; overflow: hidden; }
.breadth-down { color: var(--red); white-space: nowrap; }
.breadth-up { color: var(--green); white-space: nowrap; }
.breadth-flat { font-size: 10.5px; color: var(--muted); font-weight: 600; white-space: nowrap; }

@media (max-width: 768px) {
  .stmap-head {
    flex-direction: column;
    align-items: flex-start;
    gap: 10px;
  }
  .stmap-ctrls {
    margin-left: 0;
    width: 100%;
    justify-content: space-between;
  }
  .stmap-back-btn {
    width: 100%;
    justify-content: center;
  }
  .seg { flex: 1; }
  .seg button { flex: 1; padding: 7px 8px; font-size: 10.5px; }
  #stmap {
    height: 480px;
    min-height: 440px;
  }
  .sub-desc { display: none; }
  .stmap-table th, .stmap-table td {
    padding: 8px 8px;
    font-size: 11px;
  }
  .scale { font-size: 10px; }
  .scale-bar { width: 100%; height: 9px; }
}
</style>
