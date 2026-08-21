<template>
  <div class="card span12 stmap-wrap">
    <div class="stmap-head">
      <div class="chd" style="margin:0">
        <div class="t">
          <b>11.</b>PETA BURSA — STOCK HEATMAP 
          <span style="color:var(--faint);font-weight:400;text-transform:none;letter-spacing:0">
            (ukuran = {{ sortMode === 'mcap' ? 'market cap' : 'return' }} · warna = return · klik sektor untuk zoom)
          </span>
        </div>
      </div>
      <div class="seg" id="stmapSeg">
        <button :class="{ on: sortMode === 'mcap' }" @click="sortMode = 'mcap'; draw()">Market Cap</button>
        <button :class="{ on: sortMode === 'ret' }" @click="sortMode = 'ret'; draw()">Return</button>
      </div>
    </div>

    <div id="stmap" ref="stmapContainer">
      <!-- FAB Back Button to Reset Zoom -->
      <div class="stmap-fab" :class="{ show: currentZoom }" @click="resetZoom">
        <span class="ar">←</span>
        <span>SEMUA SEKTOR</span>
        <span class="sub" id="stmapFabSub" v-if="currentZoom">({{ currentZoom }})</span>
      </div>

      <!-- D3 SVG Container -->
      <svg class="stmap" ref="stmapSvg"></svg>
    </div>

    <div class="scale" style="margin-top:10px">
      <span>−5%</span>
      <span id="stmapScale" style="display:flex;height:8px;width:180px;border-radius:3px;overflow:hidden"></span>
      <span>+5%</span>
    </div>
  </div>
</template>

<script setup>
import { ref, onMounted, onUnmounted, watch, nextTick } from 'vue';
import * as d3 from 'd3';

const props = defineProps({
  sectors: { type: Array, default: () => [] },
  sectorStocks: { type: Object, default: () => ({}) }
});

const stmapContainer = ref(null);
const stmapSvg = ref(null);
const sortMode = ref('mcap');
const currentZoom = ref(null);
let resizeObserver = null;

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

function getColor(c) {
  if (c > 0.05) return d3.scaleLinear().domain([0, 1, 3, 5]).range(["#183021", "#2E9E55", "#3FB36B", "#46C46E"])(c);
  if (c < -0.05) return d3.scaleLinear().domain([-5, -3, -1, 0]).range(["#E2705C", "#B8503F", "#6E332A", "#241a1d"])(c);
  return '#222222';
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
      value: Number(s.marketCap || s.mcap || 50)
    }));
  } else {
    const fallback = fallbackStockMap[stdName] || fallbackStockMap['Financials'];
    list = fallback.map(s => ({
      code: s.code,
      name: s.name,
      wret: Number(s.change || 0),
      mcap: Number(s.marketCap || 50),
      value: Number(s.marketCap || 50)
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

function draw() {
  if (!stmapSvg.value || !stmapContainer.value) return;
  const container = stmapContainer.value;
  const W = container.clientWidth;
  const H = container.clientHeight || (W <= 600 ? 460 : 540);
  if (W === 0 || H === 0) return;

  const svg = d3.select(stmapSvg.value);
  svg.selectAll('*').remove();
  svg.attr("width", W)
     .attr("height", H)
     .attr("viewBox", `0 0 ${W} ${H}`);

  const defs = svg.append("defs");
  let root;

  // OVERVIEW MODE: Render 11 Sectors
  if (!currentZoom.value) {
    const sectorData = getSectorData();
    root = d3.hierarchy({ name: "IHSG", children: sectorData });

    if (sortMode.value === 'ret') {
      root.sum(d => d.retWeight || 0);
    } else {
      root.sum(d => d.mcap || d.value || 1);
    }

    root.sort((a, b) => b.value - a.value);

    d3.treemap()
      .tile(d3.treemapSquarify)
      .size([W, H])
      .paddingInner(6)
      .round(true)(root);

    const leaves = root.leaves();

    leaves.forEach((d, i) => {
      const w = Math.max(0, d.x1 - d.x0);
      const h = Math.max(0, d.y1 - d.y0);
      defs.append("clipPath")
        .attr("id", `stmap-clip-sec-${i}`)
        .append("rect")
        .attr("x", 1)
        .attr("y", 1)
        .attr("width", Math.max(0, w - 2))
        .attr("height", Math.max(0, h - 2));
    });

    const nodes = svg.selectAll("g")
      .data(leaves)
      .enter()
      .append("g")
      .attr("id", (d, i) => `stmap-node-${i}`)
      .attr("transform", d => `translate(${d.x0},${d.y0})`);

    nodes.append("rect")
      .attr("width", d => Math.max(0, d.x1 - d.x0))
      .attr("height", d => Math.max(0, d.y1 - d.y0))
      .attr("fill", d => getColor(d.data.wret))
      .attr("rx", 6)
      .attr("ry", 6)
      .attr("stroke", "var(--line2)")
      .attr("stroke-width", 1)
      .style("cursor", "pointer")
      .on("click", (e, d) => {
        currentZoom.value = d.data.name;
        draw();
      });

    // Render Sector Labels
    leaves.forEach((d, i) => {
      const w = d.x1 - d.x0;
      const h = d.y1 - d.y0;
      if (w < 10 || h < 10) return;

      const nodeGroup = svg.select(`#stmap-node-${i}`);
      const labelGroup = nodeGroup.append("g")
        .attr("clip-path", `url(#stmap-clip-sec-${i})`);

      const entry = shortNameMap[d.data.name] || { full: d.data.name, mid: d.data.name, short: d.data.name, micro: d.data.name };
      const retStr = (d.data.wret > 0 ? '+' : '') + d.data.wret.toFixed(2) + '%';

      // Pick title based on available width w
      let title = entry.full;
      if (w < 165) title = entry.mid;
      if (w < 115) title = entry.short;
      if (w < 60) title = entry.micro;

      // MODE 1: Standard Box (h >= 36 && w >= 45) -> 2 lines
      if (h >= 36 && w >= 45) {
        labelGroup.append("text")
          .attr("class", "sec-name")
          .attr("x", 7)
          .attr("y", h < 50 ? 14 : 18)
          .attr("fill", "#ffffff")
          .style("font-size", w > 130 ? "12px" : (w > 80 ? "10.5px" : "9.5px"))
          .style("font-weight", "700")
          .style("pointer-events", "none")
          .text(title);

        labelGroup.append("text")
          .attr("class", "sec-ret")
          .attr("x", 7)
          .attr("y", h < 50 ? 27 : 32)
          .attr("fill", "#ffffff")
          .style("font-size", w > 130 ? "11px" : (w > 80 ? "10px" : "9px"))
          .style("font-weight", "700")
          .style("pointer-events", "none")
          .text(retStr);
      }
      // MODE 2: Medium/Compact Box (h >= 22) -> Centered 2 lines or 1 line
      else if (h >= 22) {
        // Centered title
        labelGroup.append("text")
          .attr("class", "sec-name")
          .attr("x", w / 2)
          .attr("y", h > 28 ? (h / 2 - 2) : (h / 2 + 3))
          .attr("text-anchor", "middle")
          .attr("fill", "#ffffff")
          .style("font-size", Math.min(10, Math.max(7.5, w / 4.5)) + "px")
          .style("font-weight", "700")
          .style("pointer-events", "none")
          .text(title);

        if (h > 28) {
          labelGroup.append("text")
            .attr("class", "sec-ret")
            .attr("x", w / 2)
            .attr("y", h / 2 + 9)
            .attr("text-anchor", "middle")
            .attr("fill", "#ffffff")
            .style("font-size", Math.min(9, Math.max(7, w / 5)) + "px")
            .style("font-weight", "700")
            .style("pointer-events", "none")
            .text(retStr);
        }
      }
      // MODE 3: Micro Box (h < 22) -> Single line centered text
      else {
        const microText = w > 55 ? `${title} ${retStr}` : title;
        labelGroup.append("text")
          .attr("class", "sec-name")
          .attr("x", w / 2)
          .attr("y", h / 2 + 3)
          .attr("text-anchor", "middle")
          .attr("fill", "#ffffff")
          .style("font-size", Math.min(9, Math.max(7, w / 4)) + "px")
          .style("font-weight", "700")
          .style("pointer-events", "none")
          .text(microText);
      }
    });
  } 
  // ZOOMED MODE: Render Stocks in Selected Sector
  else {
    const stocks = getStocksForSector(currentZoom.value);
    root = d3.hierarchy({ name: currentZoom.value, children: stocks });

    if (sortMode.value === 'ret') {
      root.sum(d => d.retWeight || 0);
    } else {
      root.sum(d => d.mcap || d.value || 1);
    }

    root.sort((a, b) => b.value - a.value);

    d3.treemap()
      .tile(d3.treemapSquarify)
      .size([W, H])
      .paddingInner(4)
      .round(true)(root);

    const leaves = root.leaves();

    leaves.forEach((d, i) => {
      const w = Math.max(0, d.x1 - d.x0);
      const h = Math.max(0, d.y1 - d.y0);
      defs.append("clipPath")
        .attr("id", `stmap-clip-stk-${i}`)
        .append("rect")
        .attr("x", 1)
        .attr("y", 1)
        .attr("width", Math.max(0, w - 2))
        .attr("height", Math.max(0, h - 2));
    });

    const nodes = svg.selectAll("g")
      .data(leaves)
      .enter()
      .append("g")
      .attr("id", (d, i) => `stmap-stk-${i}`)
      .attr("transform", d => `translate(${d.x0},${d.y0})`);

    nodes.append("rect")
      .attr("width", d => Math.max(0, d.x1 - d.x0))
      .attr("height", d => Math.max(0, d.y1 - d.y0))
      .attr("fill", d => getColor(d.data.wret))
      .attr("rx", 4)
      .attr("ry", 4)
      .attr("stroke", "rgba(0,0,0,0.3)")
      .attr("stroke-width", 1);

    leaves.forEach((d, i) => {
      const w = d.x1 - d.x0;
      const h = d.y1 - d.y0;
      if (w < 10 || h < 10) return;

      const nodeGroup = svg.select(`#stmap-stk-${i}`);
      const labelGroup = nodeGroup.append("g")
        .attr("clip-path", `url(#stmap-clip-stk-${i})`);

      const retStr = (d.data.wret > 0 ? '+' : '') + d.data.wret.toFixed(1) + '%';

      if (h >= 26 && w >= 32) {
        labelGroup.append("text")
          .attr("class", "stk-code")
          .attr("x", w / 2)
          .attr("y", h / 2 - 2)
          .attr("text-anchor", "middle")
          .attr("fill", "#ffffff")
          .style("font-size", Math.min(13, Math.max(8.5, w / 4)) + "px")
          .style("font-weight", "800")
          .style("pointer-events", "none")
          .text(d.data.code);

        labelGroup.append("text")
          .attr("class", "stk-ret")
          .attr("x", w / 2)
          .attr("y", h / 2 + 10)
          .attr("text-anchor", "middle")
          .attr("fill", "#ffffff")
          .style("font-size", Math.min(10.5, Math.max(8, w / 5)) + "px")
          .style("font-weight", "600")
          .style("pointer-events", "none")
          .text(retStr);
      } else {
        labelGroup.append("text")
          .attr("class", "stk-code")
          .attr("x", w / 2)
          .attr("y", h / 2 + 3)
          .attr("text-anchor", "middle")
          .attr("fill", "#ffffff")
          .style("font-size", Math.min(10, Math.max(7.5, w / 4)) + "px")
          .style("font-weight", "800")
          .style("pointer-events", "none")
          .text(d.data.code);
      }
    });
  }
}

function resetZoom() {
  currentZoom.value = null;
  draw();
}

onMounted(() => {
  nextTick(() => {
    draw();
    // Render color scale bar
    const scale = d3.select("#stmapScale");
    scale.selectAll('*').remove();
    for(let i = -5; i <= 5; i += 0.5) {
      scale.append("span")
        .style("flex", "1")
        .style("background", getColor(i));
    }
  });

  if (stmapContainer.value) {
    resizeObserver = new ResizeObserver(() => {
      draw();
    });
    resizeObserver.observe(stmapContainer.value);
  }
  window.addEventListener('resize', draw);
});

onUnmounted(() => {
  if (resizeObserver) resizeObserver.disconnect();
  window.removeEventListener('resize', draw);
});

watch(() => [props.sectors, props.sectorStocks], draw, { deep: true });
</script>

<style scoped>
.chd{display:flex;align-items:center;justify-content:space-between;margin-bottom:14px}
.chd .t{font-size:11px;letter-spacing:.1em;text-transform:uppercase;color:var(--ink2);font-weight:700}
.chd .t b{color:#888888;font-weight:700;margin-right:5px}
.stmap-wrap{position:relative}
.stmap-head{display:flex;align-items:center;gap:14px;margin-bottom:12px;flex-wrap:wrap;}
.stmap-head .seg{display:flex;background:#161616;border:1px solid var(--line2);border-radius:7px;overflow:hidden;margin-left:auto}
.stmap-head .seg button{background:none;border:none;color:var(--muted);padding:6px 12px;font-size:11px;font-weight:600;cursor:pointer;font-family:var(--sans)}
.stmap-head .seg button+button{border-left:1px solid var(--line2)}
.stmap-head .seg button.on{background:#1E1E1E;color:var(--green);box-shadow:inset 0 -2px 0 var(--green)}
#stmap{width:100%;height:540px;position:relative;border-radius:8px;overflow:hidden;background:var(--inset)}
.stmap .sec-name{font-family:var(--sans);font-weight:700;fill:#fff;}
.stmap .sec-ret{font-family:var(--mono);font-weight:700;fill:#fff;}
.stmap .stk-code{font-family:var(--sans);font-weight:800;fill:#fff;}
.stmap .stk-ret{font-family:var(--mono);font-weight:600;fill:#fff;}
#stmap svg{width:100%;height:100%;display:block}
.stmap-fab{position:absolute;top:12px;left:12px;z-index:30;display:none;width:max-content;align-items:center;gap:8px;background:rgba(20,20,20,.96);border:1px solid var(--green2);border-radius:20px;padding:8px 15px 8px 12px;cursor:pointer;font-size:12.5px;font-weight:600;color:var(--ink);box-shadow:0 6px 18px rgba(0,0,0,.5);transition:all .15s ease}
.stmap-fab:hover{background:rgba(30,30,30,.98);border-color:var(--green)}
.stmap-fab.show{display:flex}
.stmap-fab .ar{color:var(--green);font-size:15px;font-weight:bold}
.stmap-fab .sub{font-size:10.5px;color:var(--muted);font-weight:400;font-family:var(--mono)}
.scale{display:flex;justify-content:space-between;align-items:center;font-size:9px;color:var(--muted);margin-top:11px}

@media (max-width: 600px) {
  .stmap-head {
    flex-direction: column;
    align-items: flex-start;
    gap: 10px;
  }
  .stmap-head .seg {
    margin-left: 0;
    width: 100%;
  }
  .stmap-head .seg button {
    flex: 1;
  }
  #stmap {
    height: 460px;
  }
}
</style>
