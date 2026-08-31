<template>
  <div class="span12 mb-6" id="p4Card">
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
      
      <!-- 4c. FEAR & GREED IDX (ORDER 1 ON NARROW / MOBILE, RIGHT COL 4 ON DESKTOP) -->
      <div class="lg:col-span-4 lg:order-2 order-1 bg-[var(--card)] border border-[var(--line2)] rounded-xl p-5 shadow-lg flex flex-col justify-between" id="card4c">
        <div>
          <!-- Header 4c -->
          <div class="flex items-center justify-between mb-1">
            <h3 class="text-sm font-bold text-white tracking-wide uppercase flex items-center gap-2">
              <span class="text-emerald-400 font-mono font-extrabold">4c.</span> FEAR &amp; GREED IDX
            </h3>
            <span class="text-[10px] font-mono text-[var(--muted)]">0 – 100</span>
          </div>
          <p class="text-[11px] text-[var(--muted)] mb-4">
            {{ fgMeta.emitenCount || '957' }} emiten · 5 komponen · data {{ fgMeta.dataDate || '28 Agu 2026' }}
          </p>

          <!-- Speedometer 180° SVG Gauge Container -->
          <div class="relative w-full max-w-[280px] mx-auto flex flex-col items-center justify-center my-2">
            <svg viewBox="0 0 200 120" class="w-full h-auto overflow-visible">
              <defs>
                <!-- Dropshadow for gauge needle pin -->
                <filter id="gaugeShadow" x="-20%" y="-20%" width="140%" height="140%">
                  <feDropShadow dx="0" dy="2" stdDeviation="2" flood-color="#000000" flood-opacity="0.5"/>
                </filter>
              </defs>

              <!-- 5 Arc Bands (Total 180°, 36° each band) -->
              <!-- Outer Radius: 85, Inner Radius: 55, Center: (100, 100) -->
              <!-- Band 1: Extreme Fear (0-25 => 180° to 135°) -->
              <path d="M 15 100 A 85 85 0 0 1 39.9 39.9 L 57.6 57.6 A 60 60 0 0 0 40 100 Z" fill="#B91C1C" />
              <!-- Band 2: Fear (25-45 => 135° to 99°) -->
              <path d="M 39.9 39.9 A 85 85 0 0 1 86.7 16.1 L 90.6 40.8 A 60 60 0 0 0 57.6 57.6 Z" fill="#EF4444" />
              <!-- Band 3: Neutral (45-55 => 99° to 81°) -->
              <path d="M 86.7 16.1 A 85 85 0 0 1 113.3 16.1 L 109.4 40.8 A 60 60 0 0 0 90.6 40.8 Z" fill="#F59E0B" />
              <!-- Band 4: Greed (55-75 => 81° to 45°) -->
              <path d="M 113.3 16.1 A 85 85 0 0 1 160.1 39.9 L 142.4 57.6 A 60 60 0 0 0 109.4 40.8 Z" fill="#10B981" />
              <!-- Band 5: Extreme Greed (75-100 => 45° to 0°) -->
              <path d="M 160.1 39.9 A 85 85 0 0 1 185 100 L 160 100 A 60 60 0 0 0 142.4 57.6 Z" fill="#047857" />

              <!-- Needle Pointer (Rotating around (100, 100)) -->
              <g :style="{ transform: `rotate(${needleAngle}deg)`, transformOrigin: '100px 100px', transition: 'transform 0.5s ease-out' }">
                <!-- Sharp Triangular Needle -->
                <polygon points="100,103 96,100 100,18 104,100" :fill="fgColor" filter="url(#gaugeShadow)" />
                <!-- Pin Circle at base -->
                <circle cx="100" cy="100" r="5" fill="#FFFFFF" />
                <circle cx="100" cy="100" r="2.5" :fill="fgColor" />
              </g>

              <!-- Center Score Display -->
              <text x="100" y="82" text-anchor="middle" class="font-mono text-3xl font-extrabold" :fill="fgColor">{{ currentFgScore }}</text>
              <text x="100" y="96" text-anchor="middle" class="text-[11px] font-bold tracking-wider uppercase" :fill="fgColor">{{ fgPhaseLabel }}</text>

              <!-- Scale Marks 0 and 100 -->
              <text x="18" y="114" class="text-[10px] font-mono fill-gray-400">0</text>
              <text x="182" y="114" class="text-[10px] font-mono fill-gray-400" text-anchor="end">100</text>
            </svg>
          </div>
        </div>

        <!-- 5 Band Color Legend Pills -->
        <div class="mt-4 pt-3 border-t border-[var(--line2)] flex flex-wrap justify-between gap-1 text-[10px] font-semibold">
          <div class="flex items-center gap-1">
            <span class="w-2.5 h-2.5 rounded-sm bg-[#B91C1C]"></span>
            <span class="text-gray-300">Extreme Fear <span class="text-[9px] text-[var(--muted)]">0-25</span></span>
          </div>
          <div class="flex items-center gap-1">
            <span class="w-2.5 h-2.5 rounded-sm bg-[#EF4444]"></span>
            <span class="text-gray-300">Fear <span class="text-[9px] text-[var(--muted)]">25-45</span></span>
          </div>
          <div class="flex items-center gap-1">
            <span class="w-2.5 h-2.5 rounded-sm bg-[#F59E0B]"></span>
            <span class="text-gray-300">Neutral <span class="text-[9px] text-[var(--muted)]">45-55</span></span>
          </div>
          <div class="flex items-center gap-1">
            <span class="w-2.5 h-2.5 rounded-sm bg-[#10B981]"></span>
            <span class="text-gray-300">Greed <span class="text-[9px] text-[var(--muted)]">55-75</span></span>
          </div>
          <div class="flex items-center gap-1">
            <span class="w-2.5 h-2.5 rounded-sm bg-[#047857]"></span>
            <span class="text-gray-300">Extreme Greed <span class="text-[9px] text-[var(--muted)]">75-100</span></span>
          </div>
        </div>
      </div>

      <!-- 4b. SIKLUS MAKRO (ORDER 2 ON NARROW / MOBILE, LEFT COL 8 ON DESKTOP) -->
      <div class="lg:col-span-8 lg:order-1 order-2 bg-[var(--card)] border border-[var(--line2)] rounded-xl p-5 shadow-lg flex flex-col justify-between" id="card4b">
        <div>
          <!-- Header 4b -->
          <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center mb-3 gap-2">
            <div>
              <h3 class="text-sm font-bold text-white tracking-wide uppercase flex items-center gap-2">
                <span class="text-blue-400 font-mono font-extrabold">4b.</span> SIKLUS MAKRO
              </h3>
              <div class="flex items-baseline gap-2 mt-1 flex-wrap">
                <span class="text-xl font-extrabold tracking-tight" :style="{ color: macroPhaseColor }">
                  {{ macroPhaseName }}
                </span>
                <span class="text-xs text-[var(--muted)] font-mono">
                  sejak {{ macroPhaseSince }} · skor {{ macroZScoreStr }}
                </span>
              </div>
            </div>

            <!-- Timeframe selector -->
            <div class="flex items-center gap-1 bg-[var(--bg2)] p-1 rounded-md text-xs">
              <button 
                v-for="tf in macroTimeframes" 
                :key="tf"
                @click="activeMacroTf = tf"
                :class="['px-2.5 py-0.5 rounded font-mono font-bold transition-all', activeMacroTf === tf ? 'bg-blue-600 text-white shadow' : 'text-gray-400 hover:text-white']">
                {{ tf }}
              </button>
            </div>
          </div>

          <!-- Main Bar Chart Container (Historical Z-Score Bar Chart + Index Line) -->
          <div class="h-56 w-full relative my-2">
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
        </div>

        <!-- 3 Component Indicators Row Below Chart -->
        <div class="mt-3 pt-3 border-t border-[var(--line2)] grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
          <!-- Foreign Flow -->
          <div class="bg-[var(--bg2)] p-2.5 rounded-lg border border-[var(--line2)]">
            <div class="flex justify-between items-center mb-1 font-mono">
              <span class="text-[11px] text-gray-400">Aliran asing</span>
              <span class="font-bold" :class="components.k4.z >= 0 ? 'text-emerald-400' : 'text-rose-400'">
                {{ components.k4.valStr }} ({{ components.k4.zStr }})
              </span>
            </div>
            <!-- Two-way Progress Bar -->
            <div class="w-full bg-gray-800 h-1.5 rounded-full overflow-hidden relative flex items-center">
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
          <div class="bg-[var(--bg2)] p-2.5 rounded-lg border border-[var(--line2)]">
            <div class="flex justify-between items-center mb-1 font-mono">
              <span class="text-[11px] text-gray-400">Buku order</span>
              <span class="font-bold" :class="components.k5.z >= 0 ? 'text-emerald-400' : 'text-rose-400'">
                {{ components.k5.valStr }} ({{ components.k5.zStr }})
              </span>
            </div>
            <!-- Two-way Progress Bar -->
            <div class="w-full bg-gray-800 h-1.5 rounded-full overflow-hidden relative flex items-center">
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
          <div class="bg-[var(--bg2)] p-2.5 rounded-lg border border-[var(--line2)]">
            <div class="flex justify-between items-center mb-1 font-mono">
              <span class="text-[11px] text-gray-400">Partisipasi</span>
              <span class="font-bold" :class="components.k6.z >= 0 ? 'text-emerald-400' : 'text-rose-400'">
                {{ components.k6.valStr }} ({{ components.k6.zStr }})
              </span>
            </div>
            <!-- Two-way Progress Bar -->
            <div class="w-full bg-gray-800 h-1.5 rounded-full overflow-hidden relative flex items-center">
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
import { ref, computed } from 'vue';
import VueApexCharts from 'vue3-apexcharts';

const props = defineProps({
  macroCycle: { type: Object, default: null },
  fearGreed: { type: Object, default: null },
  historicalScores: { type: Array, default: () => [] }
});

const macroTimeframes = ['1T', '3T', '5T', 'ALL'];
const activeMacroTf = ref('ALL');

// ----------------------------------------------------
// 4c. FEAR & GREED COMPUTED
// ----------------------------------------------------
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
  // Map 0 -> -90 deg (left), 100 -> 90 deg (right)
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

// ----------------------------------------------------
// 4b. SIKLUS MAKRO COMPUTED
// ----------------------------------------------------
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
  if (z < -1.5) return '#3B82F6';
  if (z < -0.5) return '#60A5FA';
  if (z < 0.5) return '#F59E0B';
  if (z < 1.5) return '#10B981';
  return '#059669';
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

// Chart Series & Options for Siklus Makro
const macroSeries = computed(() => {
  const history = props.macroCycle?.history ?? [
    { date: '2021-10-27', score: 0.85, idx: 100 },
    { date: '2022-04-15', score: 1.20, idx: 112 },
    { date: '2022-11-20', score: -0.45, idx: 104 },
    { date: '2023-05-10', score: -1.10, idx: 98 },
    { date: '2024-01-18', score: 0.60, idx: 115 },
    { date: '2024-08-30', score: 1.45, idx: 128 },
    { date: '2025-03-12', score: -0.80, idx: 110 },
    { date: '2025-10-05', score: -1.65, idx: 95 },
    { date: '2026-05-19', score: -1.26, idx: 102 },
    { date: '2026-08-28', score: -1.26, idx: 105 }
  ];

  return [
    {
      name: 'Skor-Z Siklus',
      type: 'column',
      data: history.map(h => ({ x: h.date, y: h.score }))
    },
    {
      name: 'Garis Indeks',
      type: 'line',
      data: history.map(h => ({ x: h.date, y: h.idx }))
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
    theme: { mode: 'dark' },
    stroke: { width: [0, 2.5], curve: 'smooth' },
    plotOptions: {
      bar: {
        colors: {
          ranges: [
            { from: -3, to: -0.5, color: '#3B82F6' },
            { from: -0.5, to: 0.5, color: '#D97706' },
            { from: 0.5, to: 3, color: '#10B981' }
          ]
        },
        columnWidth: '80%'
      }
    },
    colors: ['#3B82F6', '#FFFFFF'],
    xaxis: {
      type: 'datetime',
      labels: { style: { colors: '#9CA3AF', fontSize: '10px' } },
      axisBorder: { show: false },
      axisTicks: { show: false }
    },
    yaxis: [
      {
        title: { text: 'Skor-Z', style: { color: '#9CA3AF', fontSize: '10px' } },
        labels: { style: { colors: '#9CA3AF', fontSize: '10px' } },
        min: -3,
        max: 3
      },
      {
        opposite: true,
        title: { text: 'Indeks Dasar', style: { color: '#9CA3AF', fontSize: '10px' } },
        labels: { style: { colors: '#9CA3AF', fontSize: '10px' } }
      }
    ],
    grid: { borderColor: '#1F2937', strokeDashArray: 3 },
    legend: { show: false },
    tooltip: { theme: 'dark' }
  };
});
</script>
