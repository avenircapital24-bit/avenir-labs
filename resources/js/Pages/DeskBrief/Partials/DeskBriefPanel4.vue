<template>
  <div class="contents" id="p4Card">
    <!-- ==================== 4a. REGIME & FLOW CARD ==================== -->
    <div class="card span-4a" id="card4a">
      <!-- DESKTOP / MOBILE HEADER -->
      <div class="flex flex-col md:flex-row justify-between items-start md:items-center mb-3 gap-4">
        <div>
          <div class="flex items-center gap-3 flex-wrap">
            <div class="chd" style="border:none;padding:0;margin:0">
              <div class="t"><b>4a.</b>REGIME &amp; FLOW</div>
            </div>

            <!-- Dropdown chart selector for 4a -->
            <div class="p4dd" :class="{ open: ddOpen }" @click.stop="ddOpen = !ddOpen">
              <button class="p4dd-btn">
                <span id="p4DdLabel">{{ selectedChartLabel }}</span>  
                <span class="p4dd-arw">▾</span>
              </button>
              <div class="p4dd-menu">
                <div class="p4dd-item" :class="{ on: selectedChart === 'regime' }" @click.stop="selectChart('regime')">
                  <div style="display:flex;align-items:center;gap:10px">
                    <span class="p4dd-dot" style="background:var(--blue)"></span>
                    <span>Regime Score</span>
                  </div>
                  <span class="p4dd-check">✓</span>
                </div>
                <div class="p4dd-item" :class="{ on: selectedChart === 'momentum' }" @click.stop="selectChart('momentum')">
                  <div style="display:flex;align-items:center;gap:10px">
                    <span class="p4dd-dot" style="background:var(--ink)"></span>
                    <span>Foreign Momentum</span>
                  </div>
                  <span class="p4dd-check">✓</span>
                </div>
                <div class="p4dd-item" :class="{ on: selectedChart === 'stress' }" @click.stop="selectChart('stress')">
                  <div style="display:flex;align-items:center;gap:10px">
                    <span class="p4dd-dot" style="background:var(--ink)"></span>
                    <span>Market Stress Engine</span>
                  </div>
                  <span class="p4dd-check">✓</span>
                </div>
              </div>
            </div>
          </div>

          <!-- Latest Value & Subtitle Info -->
          <div class="mt-2 flex items-baseline gap-2.5 flex-wrap">
            <span class="font-bold text-[var(--brand-header-text)]" style="font-size:22px;line-height:1.1;font-variant-numeric:tabular-nums">
              {{ chartStats.current }}
            </span>
            <span class="font-semibold px-2 py-0.5 rounded-md" style="font-size:10.5px" :style="{ color: chartColor, background: 'var(--inset)', border: '1px solid var(--line2)' }">
              {{ chartStats.lvl }}
            </span>
            <span class="font-medium" style="font-size:10.5px;color:var(--muted)">
              {{ sourceDesc }}
            </span>
          </div>
        </div>

        <!-- Timeframe selector buttons for 4a -->
        <div class="flex flex-wrap gap-1 p-1 rounded-lg" style="background:var(--bg)">
          <button 
            v-for="tf in timeframes" 
            :key="tf"
            @click="activeTimeframe = tf"
            :class="['px-2.5 py-1 font-medium rounded-md transition-colors hover:text-[var(--ink)]', activeTimeframe === tf ? 'shadow-sm font-semibold' : '']"
            :style="{ fontSize: '10px', background: activeTimeframe === tf ? 'var(--surface-selected)' : 'transparent', color: activeTimeframe === tf ? 'var(--green)' : 'var(--muted)' }"
          >
            {{ tf }}
          </button>
        </div>
      </div>

      <!-- END VALUES SUMMARY BADGES / LEGEND FOR 4a -->
      <div v-if="endValues.length" class="flex flex-wrap gap-4 mb-3 text-xs font-semibold px-1">
        <div v-for="(ev, idx) in endValues" :key="idx" class="flex items-center gap-1.5" :style="{ color: ev.color }">
          <span class="w-2.5 h-2.5 rounded-full" :style="{ background: ev.color }"></span>
          <span>{{ ev.label }}: {{ ev.value }}</span>
        </div>
      </div>

      <!-- MAIN CHART AREA FOR 4a -->
      <div class="h-72 flex-1 min-h-[260px] w-full relative">
        <VueApexCharts
          v-if="chartSeries.length && filteredHistoricalScores.length"
          :key="selectedChart + '_' + activeTimeframe"
          type="line"
          height="100%"
          :options="chartOptions"
          :series="chartSeries"
        />
        <div v-else class="h-full flex items-center justify-center text-gray-500 text-xs font-mono">
          No historical data available for {{ selectedChartLabel }}
        </div>
      </div>

      <!-- BOTTOM STATS CARDS FOR 4a -->
      <div class="smstats grid grid-cols-1 sm:grid-cols-3 gap-3 mt-4">
        <div class="sms">
          <div class="k">CURRENT {{ selectedChartLabel.toUpperCase() }}</div>
          <div class="v" :style="{ color: chartColor }">{{ chartStats.current }}</div>
          <div class="s">{{ chartStats.lvl }}</div>
        </div>
        <div class="sms">
          <div class="k">AVG ({{ activeTimeframe }})</div>
          <div class="v">{{ chartStats.avg }}</div>
          <div class="s">Rata-rata periode</div>
        </div>
        <div class="sms">
          <div class="k">RANGE ({{ activeTimeframe }})</div>
          <div class="v">{{ chartStats.min }}–{{ chartStats.max }}</div>
          <div class="s">Min–Max skor</div>
        </div>
      </div>
    </div>

    <!-- ==================== DUAL CARDS 4b & 4c ==================== -->
    <div class="span-4bc grid grid-cols-1 lg:grid-cols-12 gap-[10px] items-stretch">
      
      <!-- 4c. FEAR & GREED IDX (ORDER 1 ON NARROW / MOBILE, RIGHT COL 6 ON DESKTOP - EQUAL SPACE) -->
      <div class="card lg:col-span-6 lg:order-2 order-1 h-full flex flex-col justify-between" id="card4c">
        <div>
          <!-- Header 4c -->
          <div class="chd" style="margin-bottom:8px;padding-bottom:8px">
            <div class="t"><b>4c.</b>FEAR &amp; GREED IDX</div>
            <div class="meta">0 – 100</div>
          </div>
          <p class="mb-3" style="font-size:10px;color:var(--muted)">
            {{ fgMeta.emitenCount || '957' }} emiten · 5 komponen · data {{ fgMeta.dataDate || '28 Agu 2026' }}
          </p>

          <!-- Speedometer 180° SVG Gauge Container -->
          <div class="relative w-full max-w-[280px] mx-auto flex flex-col items-center justify-center my-2">
            <svg viewBox="0 0 200 108" class="w-full h-auto overflow-visible">
              <defs>
                <filter id="gaugeShadow" x="-20%" y="-20%" width="140%" height="140%">
                  <feDropShadow dx="0" dy="2" stdDeviation="2" flood-color="#000000" flood-opacity="0.5"/>
                </filter>
              </defs>

              <!-- 5 Arc Bands -->
              <path d="M 15 100 A 85 85 0 0 1 39.9 39.9 L 57.6 57.6 A 60 60 0 0 0 40 100 Z" fill="#B91C1C" />
              <path d="M 39.9 39.9 A 85 85 0 0 1 86.7 16.1 L 90.6 40.8 A 60 60 0 0 0 57.6 57.6 Z" fill="#EF4444" />
              <path d="M 86.7 16.1 A 85 85 0 0 1 113.3 16.1 L 109.4 40.8 A 60 60 0 0 0 90.6 40.8 Z" fill="#F59E0B" />
              <path d="M 113.3 16.1 A 85 85 0 0 1 160.1 39.9 L 142.4 57.6 A 60 60 0 0 0 109.4 40.8 Z" fill="#10B981" />
              <path d="M 160.1 39.9 A 85 85 0 0 1 185 100 L 160 100 A 60 60 0 0 0 142.4 57.6 Z" fill="#047857" />

              <!-- Needle Pointer -->
              <g :style="{ transform: `rotate(${needleAngle}deg)`, transformOrigin: '100px 100px', transition: 'transform 0.5s ease-out' }">
                <polygon points="100,103 96,100 100,18 104,100" :fill="fgColor" filter="url(#gaugeShadow)" />
                <circle cx="100" cy="100" r="5" fill="#FFFFFF" />
                <circle cx="100" cy="100" r="2.5" :fill="fgColor" />
              </g>

              <!-- Scale Marks -->
              <text x="18" y="112" class="text-[10px] font-mono fill-gray-400">0</text>
              <text x="182" y="112" class="text-[10px] font-mono fill-gray-400" text-anchor="end">100</text>
            </svg>

            <!-- Score & Phase Label Moved Below Pivot to Prevent Needle Overlap -->
            <div class="text-center mt-1">
              <div class="font-extrabold font-mono tracking-tight leading-none" style="font-size:22px" :style="{ color: fgTextColor }">
                {{ currentFgScore }}
              </div>
              <div class="font-bold tracking-widest uppercase mt-1" style="font-size:10.5px" :style="{ color: fgTextColor }">
                {{ fgPhaseLabel }}
              </div>
            </div>
          </div>
        </div>

        <!-- 5 Band Color Legend Pills -->
        <div class="mt-4 pt-3 border-t border-[var(--line2)] flex flex-wrap justify-between gap-1 text-[10px] font-semibold">
          <div class="flex items-center gap-1">
            <span class="w-2.5 h-2.5 rounded-sm bg-[#B91C1C]"></span>
            <span class="text-[var(--brand-muted)]">Extreme Fear <span class="text-[9px] text-[var(--muted)]">0-25</span></span>
          </div>
          <div class="flex items-center gap-1">
            <span class="w-2.5 h-2.5 rounded-sm bg-[#EF4444]"></span>
            <span class="text-[var(--brand-muted)]">Fear <span class="text-[9px] text-[var(--muted)]">25-45</span></span>
          </div>
          <div class="flex items-center gap-1">
            <span class="w-2.5 h-2.5 rounded-sm bg-[#F59E0B]"></span>
            <span class="text-[var(--brand-muted)]">Neutral <span class="text-[9px] text-[var(--muted)]">45-55</span></span>
          </div>
          <div class="flex items-center gap-1">
            <span class="w-2.5 h-2.5 rounded-sm bg-[#10B981]"></span>
            <span class="text-[var(--brand-muted)]">Greed <span class="text-[9px] text-[var(--muted)]">55-75</span></span>
          </div>
          <div class="flex items-center gap-1">
            <span class="w-2.5 h-2.5 rounded-sm bg-[#047857]"></span>
            <span class="text-[var(--brand-muted)]">Extreme Greed <span class="text-[9px] text-[var(--muted)]">75-100</span></span>
          </div>
        </div>
      </div>

      <!-- 4b. SIKLUS MAKRO (ORDER 2 ON NARROW / MOBILE, LEFT COL 6 ON DESKTOP - EQUAL SPACE) -->
      <div class="card lg:col-span-6 lg:order-1 order-2 h-full flex flex-col justify-between" id="card4b">
        <div>
          <!-- Header 4b -->
          <div class="chd" style="margin-bottom:8px;padding-bottom:8px">
            <div class="t"><b>4b.</b>SIKLUS MAKRO</div>
            <div class="flex items-center gap-1 bg-[var(--bg)] p-0.5 rounded-md">
              <button 
                v-for="tf in macroTimeframes" 
                :key="tf"
                @click="activeMacroTf = tf"
                :class="['px-2 py-0.5 rounded font-mono font-bold transition-all hover:text-[var(--ink)]', activeMacroTf === tf ? 'shadow-sm' : '']"
                :style="{ fontSize: '9.5px', background: activeMacroTf === tf ? 'var(--surface-selected)' : 'transparent', color: activeMacroTf === tf ? 'var(--green)' : 'var(--muted)' }">
                {{ tf }}
              </button>
            </div>
          </div>
          <div class="flex items-baseline gap-2 mb-3 flex-wrap">
            <span class="font-extrabold tracking-tight" style="font-size:18px" :style="{ color: macroPhaseColor }">
              {{ macroPhaseName }}
            </span>
            <span class="font-mono" style="font-size:10px;color:var(--muted)">
              sejak {{ macroPhaseSince }} · skor {{ macroZScoreStr }}
            </span>
          </div>

          <!-- Main Bar Chart Container (Historical Z-Score Bar Chart + Index Line) -->
          <div class="h-56 w-full relative my-2 flex flex-col justify-between">
            <div class="h-48 w-full">
              <VueApexCharts
                v-if="macroSeries.length"
                type="line"
                height="100%"
                :options="macroChartOptions"
                :series="macroSeries"
              />
              <div v-else class="h-full flex items-center justify-center text-xs text-gray-500 font-mono">
                Memuat data Siklus Makro...
              </div>
            </div>
            <!-- Start and End Date labels matching PRD 2.3 -->
            <div class="flex justify-between items-center px-1 text-[11px] font-mono text-gray-400 mt-1 select-none">
              <span>{{ macroStartDate }}</span>
              <span>{{ macroEndDate }}</span>
            </div>
          </div>
        </div>

        <!-- 3 Component Indicators Row Below Chart -->
        <div class="mt-3 pt-3 border-t border-[var(--line2)] grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
          <!-- Foreign Flow -->
          <div class="bg-[var(--bg)] p-2.5">
            <div class="flex justify-between items-center mb-1 font-mono">
              <span class="text-[11px] text-[var(--brand-muted)]">Aliran asing</span>
              <span class="font-bold" :class="components.k4.z >= 0 ? 'text-emerald-400' : 'text-rose-400'">
                {{ components.k4.valStr }} ({{ components.k4.zStr }})
              </span>
            </div>
            <!-- Two-way Progress Bar -->
            <div class="w-full bg-[var(--brand-border)] h-1.5 rounded-full overflow-hidden relative flex items-center">
              <div class="absolute left-1/2 top-0 bottom-0 w-[1px] bg-gray-500 z-10"></div>
              <div 
                class="h-full rounded-full transition-all"
                :class="components.k4.z >= 0 ? 'bg-emerald-500' : 'bg-rose-500'"
                :style="{
                  width: Math.min(Math.abs(components.k4.z) / 3 * 50, 50) + '%',
                  marginLeft: components.k4.z >= 0 ? '50%' : 'calc(50% - ' + Math.min(Math.abs(components.k4.z) / 3 * 50, 50) + '%)'
                }">
              </div>
            </div>
          </div>

          <!-- Order Book -->
          <div class="bg-[var(--bg)] p-2.5">
            <div class="flex justify-between items-center mb-1 font-mono">
              <span class="text-[11px] text-[var(--brand-muted)]">Buku order</span>
              <span class="font-bold" :class="components.k5.z >= 0 ? 'text-emerald-400' : 'text-rose-400'">
                {{ components.k5.valStr }} ({{ components.k5.zStr }})
              </span>
            </div>
            <!-- Two-way Progress Bar -->
            <div class="w-full bg-[var(--brand-border)] h-1.5 rounded-full overflow-hidden relative flex items-center">
              <div class="absolute left-1/2 top-0 bottom-0 w-[1px] bg-gray-500 z-10"></div>
              <div 
                class="h-full rounded-full transition-all"
                :class="components.k5.z >= 0 ? 'bg-emerald-500' : 'bg-rose-500'"
                :style="{
                  width: Math.min(Math.abs(components.k5.z) / 3 * 50, 50) + '%',
                  marginLeft: components.k5.z >= 0 ? '50%' : 'calc(50% - ' + Math.min(Math.abs(components.k5.z) / 3 * 50, 50) + '%)'
                }">
              </div>
            </div>
          </div>

          <!-- Participation -->
          <div class="bg-[var(--bg)] p-2.5">
            <div class="flex justify-between items-center mb-1 font-mono">
              <span class="text-[11px] text-[var(--brand-muted)]">Partisipasi</span>
              <span class="font-bold" :class="components.k6.z >= 0 ? 'text-emerald-400' : 'text-rose-400'">
                {{ components.k6.valStr }} ({{ components.k6.zStr }})
              </span>
            </div>
            <!-- Two-way Progress Bar -->
            <div class="w-full bg-[var(--brand-border)] h-1.5 rounded-full overflow-hidden relative flex items-center">
              <div class="absolute left-1/2 top-0 bottom-0 w-[1px] bg-gray-500 z-10"></div>
              <div 
                class="h-full rounded-full transition-all"
                :class="components.k6.z >= 0 ? 'bg-emerald-500' : 'bg-rose-500'"
                :style="{
                  width: Math.min(Math.abs(components.k6.z) / 3 * 50, 50) + '%',
                  marginLeft: components.k6.z >= 0 ? '50%' : 'calc(50% - ' + Math.min(Math.abs(components.k6.z) / 3 * 50, 50) + '%)'
                }">
              </div>
            </div>
          </div>
        </div>
      </div>

    </div>
  </div>
</template>

<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue';
import { useTemaTerang } from '@/Composables/useTemaTerang';
import VueApexCharts from 'vue3-apexcharts';
import { CHARTS } from './MockDataPanel567.js';

const { terang, warna } = useTemaTerang();
const props = defineProps({
  macroCycle: { type: Object, default: null },
  fearGreed: { type: Object, default: null },
  historicalScores: { type: Array, default: () => [] },
  ihsgHistory: { type: Array, default: () => [] },
});

// ----------------------------------------------------
// 4a. REGIME & FLOW SETUP
// ----------------------------------------------------
const ddOpen = ref(false);
const selectedChart = ref('regime'); // Default to 'regime'
const timeframes = ['1M', '3M', '6M', 'YTD', '1Y', 'All'];
const activeTimeframe = ref('All');

const closeDd = () => { ddOpen.value = false; };
onMounted(() => { document.addEventListener('click', closeDd); });
onUnmounted(() => { document.removeEventListener('click', closeDd); });

function selectChart(val) {
  selectedChart.value = val;
  ddOpen.value = false;
}

const selectedChartLabel = computed(() => {
  if (selectedChart.value === 'regime') return 'Regime Score';
  if (selectedChart.value === 'momentum') return 'Foreign Momentum';
  if (selectedChart.value === 'stress') return 'Market Stress Engine';
  return '';
});

const chartColor = computed(() => {
  if (selectedChart.value === 'regime') return warna('#4EA8C9');
  if (selectedChart.value === 'momentum') return warna('#FFFFFF');
  if (selectedChart.value === 'stress') return warna('#FFFFFF');
  return warna('#FFFFFF');
});

const sourceDesc = computed(() => {
  if (selectedChart.value === 'regime') return 'engine Avenir 5-komponen';
  if (selectedChart.value === 'momentum') return 'foreign flow momentum & exhaustion model';
  if (selectedChart.value === 'stress') return 'IHSG, USD/IDR, Indonesia 10Y, and foreign-flow historical data';
  return '';
});

const effectiveScores = computed(() => {
  if (props.historicalScores && props.historicalScores.length) {
    return props.historicalScores;
  }
  
  if (!CHARTS) return [];
  
  const dateMap = {};
  
  const fm = CHARTS.foreign_momentum;
  if (fm && fm.raw_dates) {
    for (let i = 0; i < fm.raw_dates.length; i++) {
      const d = fm.raw_dates[i];
      dateMap[d] = {
        date: d,
        score: 50,
        flow_momentum_v2_score: fm.values?.[i] ?? 50,
        flow_exhaustion_score: fm.exhaustion?.[i] ?? 20,
        reversal_probability: fm.reversal?.[i] ?? 50,
        market_stress_composite: 50,
        macro_stress: 50,
        flow_internal_stress: 50,
        label: 'Neutral',
      };
    }
  }

  const ms = CHARTS.market_stress;
  if (ms && ms.raw_dates) {
    for (let i = 0; i < ms.raw_dates.length; i++) {
      const d = ms.raw_dates[i];
      if (!dateMap[d]) {
        dateMap[d] = { date: d, score: 50 };
      }
      dateMap[d].market_stress_composite = ms.values?.[i] ?? 50;
      dateMap[d].macro_stress = ms.macro?.[i] ?? 50;
      dateMap[d].flow_internal_stress = ms.flowint?.[i] ?? 50;
    }
  }

  const rf = CHARTS.regime_flow;
  if (rf && rf.raw_dates) {
    for (let i = 0; i < rf.raw_dates.length; i++) {
      const d = rf.raw_dates[i];
      if (!dateMap[d]) {
        dateMap[d] = { date: d };
      }
      dateMap[d].score = rf.values?.[i] ?? 50;
      dateMap[d].label = rf.label_text || 'Defensive Neutral';
    }
  }

  return Object.values(dateMap).sort((a, b) => new Date(a.date) - new Date(b.date));
});

const getCutoffDate = (tf) => {
  if (tf === 'All') return new Date(0);
  const now = new Date();
  if (tf === '1M') { const d = new Date(now); d.setMonth(d.getMonth() - 1); return d; }
  if (tf === '3M') { const d = new Date(now); d.setMonth(d.getMonth() - 3); return d; }
  if (tf === '6M') { const d = new Date(now); d.setMonth(d.getMonth() - 6); return d; }
  if (tf === '1Y') { const d = new Date(now); d.setFullYear(d.getFullYear() - 1); return d; }
  if (tf === 'YTD') { return new Date(now.getFullYear(), 0, 1); }
  return new Date(0);
};

const filteredHistoricalScores = computed(() => {
  const scores = effectiveScores.value;
  if (!scores || !scores.length) return [];
  const cutoff = getCutoffDate(activeTimeframe.value);
  let res = scores.filter(d => new Date(d.date) >= cutoff);
  if (selectedChart.value === 'regime') {
    // Only 'regime' (Regime Score) starts from 1 July 2026
    const juliCutoff = new Date('2026-07-01');
    const effectiveCutoff = cutoff > juliCutoff ? cutoff : juliCutoff;
    res = res.filter(d => new Date(d.date) >= effectiveCutoff);
  } else if (selectedChart.value === 'momentum' || selectedChart.value === 'stress') {
    // Market Stress Engine & Foreign Momentum start from 2025-01-01 (excluding flat 50 baseline from 2020-2024)
    const realEngineCutoff = new Date('2025-01-01');
    const effectiveCutoff = cutoff > realEngineCutoff ? cutoff : realEngineCutoff;
    res = res.filter(d => new Date(d.date) >= effectiveCutoff);
  }
  return res;
});

const chartSeries = computed(() => {
  const data = filteredHistoricalScores.value;
  if (!data.length) return [];

  if (selectedChart.value === 'regime') {
    return [{
      name: 'Regime Score',
      data: data.map(d => ({
        x: new Date(d.date).getTime(),
        y: Math.round(parseFloat(d.score || 50))
      }))
    }];
  }

  if (selectedChart.value === 'momentum') {
    return [
      {
        name: 'Flow Momentum',
        data: data.map(d => ({ x: new Date(d.date).getTime(), y: parseFloat(d.flow_momentum_v2_score ?? d.score ?? 50) }))
      },
      {
        name: 'Flow Exhaustion',
        data: data.map(d => ({ x: new Date(d.date).getTime(), y: parseFloat(d.flow_exhaustion_score ?? 20) }))
      },
      {
        name: 'Reversal Probability',
        data: data.map(d => ({ x: new Date(d.date).getTime(), y: parseFloat(d.reversal_probability ?? 50) }))
      }
    ];
  }

  if (selectedChart.value === 'stress') {
    return [
      {
        name: 'Market Stress Composite',
        data: data.map(d => ({ x: new Date(d.date).getTime(), y: parseFloat(d.market_stress_composite ?? 50) }))
      },
      {
        name: 'Macro Stress',
        data: data.map(d => ({ x: new Date(d.date).getTime(), y: parseFloat(d.macro_stress ?? 50) }))
      },
      {
        name: 'Flow & Internal Stress',
        data: data.map(d => ({ x: new Date(d.date).getTime(), y: parseFloat(d.flow_internal_stress ?? 50) }))
      }
    ];
  }
  return [];
});

const chartOptions = computed(() => ({
  chart: {
    type: 'line',
    toolbar: { show: false },
    background: 'transparent',
    parentHeightOffset: 0,
    zoom: { enabled: false },
    animations: { enabled: false },
  },
  colors: selectedChart.value === 'regime'
    ? [warna('#4EA8C9')]
    : (selectedChart.value === 'momentum'
      ? ['#FFFFFF', '#35D68F', '#F2596E'].map(warna)
      : ['#FFFFFF', '#35D68F', '#F2596E'].map(warna)),
  annotations: {
    yaxes: [
      {
        y: 50,
        borderColor: terang.value ? '#93A397' : '#4b5563',
        strokeDashArray: 4,
        label: {
          text: 'Neutral (50)',
          style: terang.value ? { color: '#536157', background: '#F0F4F0' } : { color: '#9ca3af', background: '#1f2937' }
        }
      }
    ]
  },
  dataLabels: { enabled: false },
  stroke: {
    curve: 'smooth',
    width: selectedChart.value === 'regime' ? 2 : [2, 1.5, 1.5],
    dashArray: selectedChart.value === 'regime' ? 0 : [0, 6, 3]
  },
  xaxis: {
    type: 'datetime',
    labels: {
      style: { colors: terang.value ? '#536157' : '#9ca3af' },
      datetimeUTC: false,
      datetimeFormatter: {
        year: 'yyyy',
        month: "MMM 'yy",
        day: 'dd MMM',
        hour: 'HH:mm'
      }
    },
    axisBorder: { show: false },
    axisTicks: { show: false },
    tooltip: { enabled: false }
  },
  yaxis: {
    min: 0,
    max: 100,
    labels: {
      align: 'left',
      offsetX: -10,
      formatter: (val) => Math.round(val),
      style: { colors: terang.value ? '#536157' : '#9ca3af' }
    }
  },
  grid: {
    borderColor: terang.value ? '#D3DDD4' : '#2E2E2E',
    strokeDashArray: 4,
    xaxis: { lines: { show: false } },
    yaxis: { lines: { show: true } },
    padding: { top: 10, right: 10, bottom: 0, left: 10 }
  },
  legend: { show: false },
  tooltip: {
    theme: terang.value ? 'light' : 'dark',
    x: { format: 'dd MMM yyyy' },
    y: { formatter: (val) => typeof val === 'number' ? val.toFixed(1) : val }
  }
}));

const chartStats = computed(() => {
  const data = filteredHistoricalScores.value;
  if (!data || !data.length) return { current: '-', avg: '-', min: '-', max: '-', lvl: 'No Data' };

  const getVal = (d) => {
    if (selectedChart.value === 'regime') return d.score || 50;
    if (selectedChart.value === 'momentum') return d.flow_momentum_v2_score ?? d.score ?? 50;
    if (selectedChart.value === 'stress') return d.market_stress_composite ?? 50;
    return 50;
  };

  const values = data.map(d => parseFloat(getVal(d)));
  const current = values[values.length - 1];
  const avg = (values.reduce((a, b) => a + b, 0) / values.length).toFixed(1);
  const min = Math.min(...values).toFixed(1);
  const max = Math.max(...values).toFixed(1);

  let lvl = 'Neutral';
  if (selectedChart.value === 'stress') {
    if (current < 40) lvl = 'Low Stress / Normal';
    else if (current > 60) lvl = 'Extreme Stress';
    else lvl = 'Elevated';
  } else if (selectedChart.value === 'momentum') {
    if (current > 60) lvl = 'Accumulation Phase';
    else if (current < 40) lvl = 'Distribution Phase';
    else lvl = 'Neutral / Transition';
  } else {
    if (current > 60) lvl = 'Bullish Regime';
    else if (current < 40) lvl = 'Bearish Regime';
    else lvl = 'Neutral Regime';
  }

  const currentFormatted = selectedChart.value === 'regime' ? Math.round(current).toString() : current.toFixed(1);

  return {
    current: currentFormatted,
    avg,
    min,
    max,
    lvl
  };
});

const endValues = computed(() => {
  const data = filteredHistoricalScores.value;
  if (!data || !data.length) return [];
  const last = data[data.length - 1];

  if (selectedChart.value === 'momentum') {
    return [
      { label: 'Flow Momentum', value: (last.flow_momentum_v2_score ?? 50).toFixed(1), color: warna('#FFFFFF') },
      { label: 'Flow Exhaustion', value: (last.flow_exhaustion_score ?? 20).toFixed(1), color: warna('#35D68F') },
      { label: 'Reversal Prob', value: (last.reversal_probability ?? 50).toFixed(1) + '%', color: warna('#F2596E') },
    ];
  }

  if (selectedChart.value === 'stress') {
    return [
      { label: 'Composite Stress', value: (last.market_stress_composite ?? 50).toFixed(1), color: warna('#FFFFFF') },
      { label: 'Macro Stress', value: (last.macro_stress ?? 50).toFixed(1), color: warna('#35D68F') },
      { label: 'Flow & Internal', value: (last.flow_internal_stress ?? 50).toFixed(1), color: warna('#F2596E') },
    ];
  }

  return [];
});

// ----------------------------------------------------
// 4b & 4c COMPUTED
// ----------------------------------------------------
const macroTimeframes = ['1T', '3T', '5T', 'ALL'];
const activeMacroTf = ref('ALL');

const fgMeta = computed(() => {
  return {
    emitenCount: props.fearGreed?.emiten_count ?? '957',
    dataDate: props.fearGreed?.date ?? '28 Agu 2026'
  };
});

const currentFgScore = computed(() => {
  return props.fearGreed?.score ?? 43;
});

const needleAngle = computed(() => {
  const score = Math.max(0, Math.min(100, currentFgScore.value));
  return -90 + (score * 1.8);
});

const fgPhaseLabel = computed(() => {
  const score = currentFgScore.value;
  if (score < 25) return 'EXTREME FEAR';
  if (score < 45) return 'FEAR';
  if (score < 55) return 'NEUTRAL';
  if (score < 75) return 'GREED';
  return 'EXTREME GREED';
});

const fgColor = computed(() => {
  const score = currentFgScore.value;
  if (score < 25) return '#B91C1C';
  if (score < 45) return '#EF4444';
  if (score < 55) return '#F59E0B';
  if (score < 75) return '#10B981';
  return '#047857';
});

/* Jarum memakai warna busur. Angka dan labelnya digelapkan di tema terang. */
const fgTextColor = computed(() => warna(fgColor.value));

const macroZScore = computed(() => {
  return props.macroCycle?.score ?? -1.26;
});

const macroZScoreStr = computed(() => {
  const z = macroZScore.value;
  return (z >= 0 ? '+' : '') + z.toFixed(2).replace('.', ',');
});

const macroPhaseName = computed(() => {
  const z = macroZScore.value;
  if (z < -1.5) return 'Extreme Bear';
  if (z < -0.5) return 'Bear';
  if (z < 0.5) return 'Early Bull';
  if (z < 1.5) return 'Bull';
  return 'Overheated Bull';
});

const macroPhaseColor = computed(() => {
  const z = macroZScore.value;
  if (z < -1.5) return warna('#3B82F6');
  if (z < -0.5) return warna('#60A5FA');
  if (z < 0.5) return warna('#F59E0B');
  if (z < 1.5) return warna('#10B981');
  return warna('#059669');
});

const macroPhaseSince = computed(() => {
  return props.macroCycle?.phase_since ?? '19 Mei 2026';
});

const components = computed(() => {
  const c = props.macroCycle?.components ?? {};
  return {
    k4: {
      valStr: c.k4?.value_str ?? '-6,7%',
      zStr: (c.k4?.z >= 0 ? '+' : '') + (c.k4?.z ?? -1.60).toFixed(2).replace('.', ','),
      z: c.k4?.z ?? -1.60
    },
    k5: {
      valStr: c.k5?.value_str ?? '+17,3%',
      zStr: (c.k5?.z >= 0 ? '+' : '') + (c.k5?.z ?? 0.86).toFixed(2).replace('.', ','),
      z: c.k5?.z ?? 0.86
    },
    k6: {
      valStr: c.k6?.value_str ?? '0,83×',
      zStr: (c.k6?.z >= 0 ? '+' : '') + (c.k6?.z ?? -0.81).toFixed(2).replace('.', ','),
      z: c.k6?.z ?? -0.81
    }
  };
});

const safeMacroHistory = computed(() => {
  const raw = props.macroCycle?.history;
  let items = [];
  if (Array.isArray(raw)) items = raw;
  else if (raw && typeof raw === 'object') items = Object.values(raw);
  
  if (!items || !items.length) {
    items = [
      { date: '2021-10-27', score: 0.85, idx: 100 },
      { date: '2022-04-15', score: 1.20, idx: 112 },
      { date: '2022-11-20', score: -0.45, idx: 104 },
      { date: '2023-05-10', score: -1.10, idx: 98 },
      { date: '2024-01-18', score: 0.60, idx: 115 },
      { date: '2024-08-30', score: 1.45, idx: 128 },
      { date: '2025-03-12', score: -0.80, idx: 110 },
      { date: '2025-10-05', score: -1.65, idx: 95 },
      { date: '2026-05-19', score: -1.26, idx: 102 },
      { date: '2026-08-31', score: 0.56, idx: 105 }
    ];
  }

  return items
    .filter(h => h && h.date)
    .map(h => ({
      date: String(h.date).slice(0, 10),
      score: typeof h.score === 'number' ? h.score : (parseFloat(h.score) || 0),
      idx: typeof h.idx === 'number' ? h.idx : (parseFloat(h.idx) || 100)
    }));
});

const filteredMacroHistory = computed(() => {
  const hist = safeMacroHistory.value;
  if (!hist.length) return [];
  const tf = activeMacroTf.value;
  if (tf === 'ALL') return hist;
  
  const lastItem = hist[hist.length - 1];
  const lastDate = lastItem && lastItem.date ? new Date(lastItem.date) : new Date();
  const years = tf === '1T' ? 1 : (tf === '3T' ? 3 : 5);
  const cutoff = new Date(lastDate.getFullYear() - years, lastDate.getMonth(), lastDate.getDate());
  return hist.filter(h => h && new Date(h.date) >= cutoff);
});

const macroStartDate = computed(() => {
  const hist = filteredMacroHistory.value;
  return hist.length ? hist[0].date : '';
});

const macroEndDate = computed(() => {
  const hist = filteredMacroHistory.value;
  return hist.length ? hist[hist.length - 1].date : '';
});

const macroSeries = computed(() => {
  const history = filteredMacroHistory.value;
  if (!history.length) return [];

  return [
    {
      name: 'Skor-Z Siklus',
      type: 'column',
      data: history.map(h => ({ x: String(h.date), y: Number(h.score) }))
    },
    {
      name: 'Harga IHSG',
      type: 'line',
      data: history.map(h => ({ x: String(h.date), y: Number(h.idx) }))
    }
  ];
});

const macroChartOptions = computed(() => {
  return {
    chart: {
      type: 'line',
      toolbar: { show: false },
      background: 'transparent'
    },
    theme: { mode: terang.value ? 'light' : 'dark' },
    stroke: { width: [0, 2.5], curve: 'smooth' },
    plotOptions: {
      bar: {
        colors: {
          ranges: [
            { from: -3, to: -1.0, color: '#2563EB' },
            { from: -1.0, to: 0, color: '#38BDF8' },
            { from: 0, to: 0.5, color: terang.value ? '#CA8A04' : '#FACC15' },
            { from: 0.5, to: 1.2, color: '#F97316' },
            { from: 1.2, to: 3, color: '#EF4444' }
          ]
        },
        columnWidth: '80%'
      }
    },
    colors: ['#3B82F6', terang.value ? '#536157' : '#9CA3AF'],
    xaxis: {
      type: 'category',
      labels: { show: false },
      axisBorder: { show: false },
      axisTicks: { show: false }
    },
    yaxis: [
      {
        title: { text: 'Skor-Z', style: { color: terang.value ? '#536157' : '#9CA3AF', fontSize: '10px' } },
        labels: {
          style: { colors: terang.value ? '#536157' : '#9CA3AF', fontSize: '10px' },
          formatter: (val) => typeof val === 'number' ? (val >= 0 ? '+' : '') + val.toFixed(1) : val
        },
        min: -3,
        max: 3
      },
      {
        opposite: true,
        show: false
      }
    ],
    grid: { borderColor: terang.value ? '#D3DDD4' : '#1F2937', strokeDashArray: 3 },
    legend: { show: false },
    tooltip: {
      theme: terang.value ? 'light' : 'dark',
      y: {
        formatter: function(val, { seriesIndex }) {
          if (seriesIndex === 1) return Math.round(val).toLocaleString('id-ID') + ' pts';
          return (val >= 0 ? '+' : '') + Number(val).toFixed(2);
        }
      }
    }
  };
});
</script>

<style scoped>
.chd { display: flex; align-items: center; justify-content: space-between; margin-bottom: 14px; }
.p4dd { position: relative; display: inline-block; }
.p4dd-btn { display: flex; align-items: center; gap: 8px; background: transparent; border: 1px solid var(--green2); color: var(--green); font-size: 11px; font-weight: 600; padding: 5px 12px; border-radius: 20px; cursor: pointer; transition: background .12s; }
.p4dd-btn:hover { background: var(--greensoft); }
.p4dd-arw { font-size: 9px; transition: transform .18s; }
.p4dd.open .p4dd-arw { transform: rotate(180deg); }
.p4dd-menu { position: absolute; top: calc(100% + 6px); left: 0; min-width: 190px; background: var(--card2); border: 1px solid var(--line3); border-radius: 4px; padding: 5px; z-index: 40; opacity: 0; visibility: hidden; transform: translateY(-6px); transition: opacity .14s, transform .14s; box-shadow: 0 14px 40px rgba(0,0,0,.6); }
.p4dd.open .p4dd-menu { opacity: 1; visibility: visible; transform: translateY(0); }
.p4dd-item { display: flex; align-items: center; justify-content: space-between; gap: 10px; padding: 8px 11px; border-radius: 4px; font-size: 11.5px; color: var(--ink2); cursor: pointer; }
.p4dd-item:hover { background: var(--surface-control); color: var(--ink); }
.p4dd-item.on { color: var(--green); }
.p4dd-item .p4dd-dot { width: 7px; height: 7px; border-radius: 50%; flex-shrink: 0; }
.p4dd-item .p4dd-check { font-size: 11px; opacity: 0; }
.p4dd-item.on .p4dd-check { opacity: 1; }

.smstats { display: grid; grid-template-columns: repeat(3, 1fr); gap: 10px; margin-top: 14px; }
.sms { background: var(--bg); border: 1px solid var(--border); border-radius: 4px; padding: 12px 14px; }
.sms .k { font-size: 10px; color: var(--muted); text-transform: uppercase; letter-spacing: .04em; font-weight: 600; }
.sms .v { font-size: 15.5px; font-weight: 700; margin-top: 4px; }
.sms .s { font-size: 10px; color: var(--faint); margin-top: 2px; }

.span-4a { grid-column: span 12; }
.span-4bc { grid-column: span 12; }
@media screen and (max-width: 1280px) {
  .span-4a { grid-column: span 6; }
}
@media screen and (max-width: 1024px) {
  .span-4a, .span-4bc { grid-column: 1 / -1; width: 100%; }
}
@media screen and (max-width: 640px) {
  .smstats { grid-template-columns: 1fr; }
}
</style>
