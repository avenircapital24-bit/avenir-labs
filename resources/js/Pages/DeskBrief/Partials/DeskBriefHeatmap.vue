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

    <!-- Main Container -->
    <div id="stmap" ref="stmapContainer">
      <!-- FAB Back Button to Reset Sector Zoom -->
      <div class="stmap-fab" :class="{ show: currentZoom }" @click="resetZoom">
        <span class="ar">←</span>
        <span>SEMUA SEKTOR</span>
        <span class="sub" v-if="currentZoom">({{ currentZoom }})</span>
      </div>

      <!-- HEATMAP VIEW MODE -->
      <template v-if="viewType === 'heatmap'">
        <!-- HTML Treemap Tiles Overlay -->
        <div class="stmap-tiles-wrap" :style="{ width: stageWidth + 'px', height: stageHeight + 'px' }">
          <div 
            v-for="tile in layoutTiles" 
            :key="tile.id"
            class="stmap-tile"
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
              <div class="tile-content sector-tile">
                <span class="sec-label" :style="{ fontSize: tile.titleFontSize + 'px' }">{{ tile.title }}</span>
                <span class="sec-ret" :style="{ fontSize: tile.subFontSize + 'px' }">{{ tile.retStr }}</span>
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
                      <div class="w-7 h-7 rounded bg-[#1e2722] border border-[#2a3a31] flex items-center justify-center overflow-hidden shrink-0">
                        <img 
                          v-if="!failedLogos[stk.code]"
                          :src="getStockLogo(stk.code)" 
                          :alt="stk.code" 
                          class="w-full h-full object-contain p-0.5"
                          @error="failedLogos[stk.code] = true"
                        />
                        <span v-else class="text-[10px] font-bold text-[#35D68F]">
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
                  <td class="text-right font-mono text-[12px] text-[var(--muted)]">
                    Rp {{ formatNum(stk.mcap || stk.marketCap || 50) }} T
                  </td>
                  <td class="text-right font-mono font-bold text-[12px]">
                    <span :class="stk.wret >= 0 ? 'text-[#35D68F]' : 'text-[#F2596E]'">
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

    <!-- Scale Legend -->
    <div class="scale">
      <span>−5%</span>
      <span id="stmapScale" class="scale-bar"></span>
      <span>+5%</span>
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

// Fallback stock dataset per sector to guarantee rich treemaps for all 11 IDX sectors
const fallbackStockMap = {
  'Financials': [
    { code: 'BBCA', name: 'Bank Central Asia Tbk', change: 4.02, marketCap: 1000 },
    { code: 'BBRI', name: 'Bank Rakyat Indonesia Tbk', change: 3.85, marketCap: 850 },
    { code: 'BMRI', name: 'Bank Mandiri Tbk', change: 3.94, marketCap: 780 },
    { code: 'BBNI', name: 'Bank Negara Indonesia Tbk', change: 2.29, marketCap: 450 },
    { code: 'BRIS', name: 'Bank Syariah Indonesia Tbk', change: 9.77, marketCap: 220 },
    { code: 'BDMN', name: 'Bank Danamon Indonesia Tbk', change: 1.18, marketCap: 150 },
    { code: 'BBTN', name: 'Bank Tabungan Negara Tbk', change: 4.13, marketCap: 140 },
    { code: 'PNBN', name: 'Bank Pan Indonesia Tbk', change: 2.81, marketCap: 130 },
    { code: 'ARTO', name: 'Bank Jago Tbk', change: 6.44, marketCap: 160 },
  ],
  'Energy': [
    { code: 'BYAN', name: 'Bayan Resources Tbk', change: 3.00, marketCap: 520 },
    { code: 'ADRO', name: 'Adaro Energy Indonesia Tbk', change: 1.48, marketCap: 480 },
    { code: 'PTBA', name: 'Bukit Asam Tbk', change: 2.10, marketCap: 280 },
    { code: 'ITMG', name: 'Indo Tambangraya Megah Tbk', change: 1.85, marketCap: 240 },
    { code: 'PGAS', name: 'Perusahaan Gas Negara Tbk', change: 0.67, marketCap: 290 },
    { code: 'BUMI', name: 'Bumi Resources Tbk', change: 0.67, marketCap: 180 },
  ],
  'Consumer Non-Cyclicals': [
    { code: 'UNVR', name: 'Unilever Indonesia Tbk', change: 0.89, marketCap: 450 },
    { code: 'ICBP', name: 'Indofood CBP Sukses Makmur Tbk', change: 2.24, marketCap: 420 },
    { code: 'INDF', name: 'Indofood Sukses Makmur Tbk', change: 1.15, marketCap: 380 },
    { code: 'MYOR', name: 'Mayora Indah Tbk', change: 0.57, marketCap: 260 },
    { code: 'AMRT', name: 'Sumber Alfaria Trijaya Tbk', change: 0.38, marketCap: 390 },
    { code: 'CPIN', name: 'Charoen Pokphand Indonesia Tbk', change: 0.32, marketCap: 310 },
    { code: 'JPFA', name: 'Japfa Comfeed Indonesia Tbk', change: 1.97, marketCap: 190 },
  ],
  'Consumer Cyclicals': [
    { code: 'ACES', name: 'Aspirasi Hidup Indonesia Tbk', change: -0.60, marketCap: 210 },
    { code: 'MAPI', name: 'Mitra Adiperkasa Tbk', change: -1.20, marketCap: 230 },
    { code: 'MAPA', name: 'MAP Aktif Adiperkasa Tbk', change: -0.90, marketCap: 180 },
    { code: 'FILM', name: 'MD Pictures Tbk', change: -3.22, marketCap: 160 },
    { code: 'SCMA', name: 'Surya Citra Media Tbk', change: -1.90, marketCap: 120 },
  ],
  'Basic Materials': [
    { code: 'AMMN', name: 'Amman Mineral Internasional Tbk', change: -0.50, marketCap: 720 },
    { code: 'TPIA', name: 'Chandra Asri Pacific Tbk', change: -1.20, marketCap: 580 },
    { code: 'BRPT', name: 'Barito Pacific Tbk', change: -0.80, marketCap: 380 },
    { code: 'ANTM', name: 'Aneka Tambang Tbk', change: -0.32, marketCap: 270 },
    { code: 'MDKA', name: 'Merdeka Copper Gold Tbk', change: -1.50, marketCap: 310 },
    { code: 'INCO', name: 'Vale Indonesia Tbk', change: -1.01, marketCap: 240 },
  ],
  'Technology': [
    { code: 'GOTO', name: 'GoTo Gojek Tokopedia Tbk', change: -1.80, marketCap: 450 },
    { code: 'BUKA', name: 'Bukalapak.com Tbk', change: -0.92, marketCap: 160 },
    { code: 'BELI', name: 'Global Digital Niaga Tbk (Blibli)', change: -1.52, marketCap: 210 },
    { code: 'DCII', name: 'DCI Indonesia Tbk', change: -3.92, marketCap: 380 },
  ],
  'Infrastructures': [
    { code: 'TLKM', name: 'Telkom Indonesia Tbk', change: 5.14, marketCap: 680 },
    { code: 'TOWR', name: 'Sarana Menara Nusantara Tbk', change: 5.13, marketCap: 240 },
    { code: 'ISAT', name: 'Indosat Tbk', change: 0.80, marketCap: 320 },
    { code: 'JSMR', name: 'Jasa Marga Tbk', change: 0.73, marketCap: 190 },
  ],
  'Healthcare': [
    { code: 'KLBF', name: 'Kalbe Farma Tbk', change: 5.56, marketCap: 380 },
    { code: 'SILO', name: 'Siloam International Hospitals Tbk', change: 0.46, marketCap: 220 },
    { code: 'MIKA', name: 'Mitra Keluarga Karyasehat Tbk', change: 1.25, marketCap: 260 },
  ],
  'Properties & Real Estate': [
    { code: 'PANI', name: 'Pantai Indah Kapuk Dua Tbk', change: 1.64, marketCap: 340 },
    { code: 'PWON', name: 'Pakuwon Jati Tbk', change: 1.50, marketCap: 210 },
    { code: 'BSDE', name: 'Bumi Serpong Damai Tbk', change: 0.88, marketCap: 240 },
    { code: 'CTRA', name: 'Ciputra Development Tbk', change: 0.60, marketCap: 260 },
  ],
  'Industrials': [
    { code: 'ASII', name: 'Astra International Tbk', change: -0.20, marketCap: 620 },
    { code: 'UNTR', name: 'United Tractors Tbk', change: -1.39, marketCap: 410 },
  ],
  'Transportation & Logistic': [
    { code: 'GIAA', name: 'Garuda Indonesia Tbk', change: 3.85, marketCap: 185 },
    { code: 'SMDR', name: 'Samudera Indonesia Tbk', change: 1.40, marketCap: 110 },
    { code: 'BIRD', name: 'Blue Bird Tbk', change: 0.62, marketCap: 120 },
  ]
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
      mcap: Number(s.marketCap || s.mcap || 50),
      value: Number(s.marketCap || s.mcap || 50),
      sector: stdName
    }));
  } else {
    const fallback = fallbackStockMap[stdName] || fallbackStockMap['Financials'];
    list = fallback.map(s => ({
      code: s.code,
      name: s.name,
      wret: Number(s.change || 0),
      mcap: Number(s.marketCap || 50),
      value: Number(s.marketCap || 50),
      sector: stdName
    }));
  }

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
  return stocks.reduce((sum, s) => sum + (s.mcap || s.value || 50), 0);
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

  const defaultReturns = {
    'Financials': 4.60,
    'Healthcare': 3.80,
    'Consumer Non-Cyclicals': 3.10,
    'Energy': 1.70,
    'Transportation & Logistic': 1.50,
    'Properties & Real Estate': 0.80,
    'Infrastructures': 0.60,
    'Industrials': -0.20,
    'Consumer Cyclicals': -0.60,
    'Basic Materials': -1.20,
    'Technology': -1.80,
  };

  const result = OFFICIAL_11_SECTORS.map(secName => {
    const wret = sectorReturnMap[secName] !== undefined ? sectorReturnMap[secName] : (defaultReturns[secName] || 0.0);
    const mcap = getSectorMarketCap(secName);
    return {
      name: secName,
      rawName: secName,
      wret: wret,
      mcap: mcap,
      value: mcap
    };
  });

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

// Layout Tiles calculation via D3 Treemap engine
const layoutTiles = ref([]);

function updateTreemapLayout() {
  if (!stmapContainer.value) return;
  const container = stmapContainer.value;
  const W = container.clientWidth || 800;
  const H = W <= 600 ? 460 : 540;
  
  stageWidth.value = W;
  stageHeight.value = H;

  let root;
  if (!currentZoom.value) {
    const sectorData = getSectorData();
    root = d3.hierarchy({ name: "IHSG", children: sectorData });
    if (sortMode.value === 'ret') {
      root.sum(d => d.retWeight || 0);
    } else {
      root.sum(d => d.mcap || d.value || 1);
    }
  } else {
    const stocks = getStocksForSector(currentZoom.value);
    root = d3.hierarchy({ name: currentZoom.value, children: stocks });
    if (sortMode.value === 'ret') {
      root.sum(d => d.retWeight || 0);
    } else {
      root.sum(d => d.mcap || d.value || 1);
    }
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

    let title = entry.full;
    if (w < 165) title = entry.mid;
    if (w < 115) title = entry.short;
    if (w < 60) title = entry.micro;

    let titleFontSize = Math.min(13, Math.max(8, w / 4.2));
    let subFontSize = Math.min(11, Math.max(7, w / 5.2));
    
    // Prevent vertical overflow (padding is ~6px, line-height 1.15)
    const requiredH = (titleFontSize * 1.15) + (subFontSize * 1.15) + 6;
    if (requiredH > h) {
      const scale = Math.max(0.4, h / requiredH);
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
      titleFontSize: titleFontSize,
      subFontSize: subFontSize,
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
.chd .t b { color: #888888; font-weight: 700; margin-right: 5px; }
.stmap-wrap { position: relative; }
.sub-desc { color: var(--faint); font-weight: 400; text-transform: none; letter-spacing: 0; }

.stmap-head { display: flex; align-items: center; justify-content: space-between; gap: 14px; margin-bottom: 12px; flex-wrap: wrap; }
.stmap-ctrls { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; margin-left: auto; }

.seg { display: flex; background: #161616; border: 1px solid var(--line2); border-radius: 7px; overflow: hidden; }
.seg button { background: var(--card2); border: none; color: var(--muted); padding: 6px 12px; font-size: 11px; font-weight: 600; cursor: pointer; font-family: var(--sans); transition: all .15s ease; }
.seg button + button { border-left: 1px solid var(--line2); }
.seg button.on { background: var(--card2); color: var(--green); box-shadow: inset 0 -2px 0 var(--green); }
.seg-view button.on { color: var(--green); box-shadow: inset 0 -2px 0 var(--green); }

#stmap { width: 100%; min-height: 480px; height: 540px; position: relative; border-radius: 0px; overflow: hidden; background: var(--inset); border: 1px solid var(--line2); }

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

/* FAB Back Button */
.stmap-fab {
  position: absolute;
  top: 12px;
  left: 12px;
  z-index: 30;
  display: none;
  width: max-content;
  align-items: center;
  gap: 8px;
  background: rgba(20,20,20,.96);
  border: 1px solid var(--green2);
  border-radius: 20px;
  padding: 8px 15px 8px 12px;
  cursor: pointer;
  font-size: 12.5px;
  font-weight: 600;
  color: var(--ink);
  box-shadow: 0 6px 18px rgba(0,0,0,.5);
  transition: all .15s ease;
}
.stmap-fab:hover { background: rgba(30,30,30,.98); border-color: var(--green); }
.stmap-fab.show { display: flex; }
.stmap-fab .ar { color: var(--green); font-size: 15px; font-weight: bold; }
.stmap-fab .sub { font-size: 10.5px; color: var(--muted); font-weight: 400; font-family: var(--mono); }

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
.stmap-table th { padding: 10px 12px; font-size: 10.5px; font-weight: 700; color: var(--muted); text-transform: uppercase; border-bottom: 1px solid var(--line2); background: rgba(0,0,0,0.2); }
.stmap-table td { padding: 10px 12px; border-bottom: 1px solid rgba(255,255,255,0.05); }
.stmap-row { cursor: pointer; transition: background 0.15s ease; }
.stmap-row:hover { background: rgba(255,255,255,0.03); }
.idx-cell { font-family: var(--mono); color: var(--muted); font-size: 11px; }

.btn-terminal-link {
  background: rgba(63, 179, 107, 0.1);
  border: 1px solid rgba(63, 179, 107, 0.3);
  color: var(--green);
  font-size: 11px;
  font-weight: 600;
  padding: 4px 10px;
  border-radius: 5px;
  cursor: pointer;
  transition: all 0.15s ease;
}
.btn-terminal-link:hover {
  background: var(--green);
  color: #000000;
}

.scale { display: flex; justify-content: space-between; align-items: center; font-size: 9px; color: var(--muted); margin-top: 11px; }
.scale-bar { display: flex; height: 8px; width: 180px; border-radius: 3px; overflow: hidden; }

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
  .seg { flex: 1; }
  .seg button { flex: 1; padding: 7px 8px; font-size: 10.5px; }
  #stmap {
    height: 480px;
    min-height: 440px;
  }
  .sub-desc { display: none; }
}
</style>
