<script setup>
import { computed, onMounted, onUnmounted, ref } from 'vue';
import VueApexCharts from 'vue3-apexcharts';

const props = defineProps({
  history: { type: [Array, Object], required: true, default: () => [] },
  briefDate: { type: String, default: null },
});

const safeHistory = computed(() => {
  if (Array.isArray(props.history)) return props.history;
  if (props.history && typeof props.history === 'object') return Object.values(props.history);
  return [];
});

// Tanggal penutupan terakhir, dan penanda bila sesi brief belum punya penutupan IHSG
const lastCloseDate = computed(() => String(safeHistory.value[safeHistory.value.length - 1]?.date ?? '').slice(0, 10));
const isStale = computed(() => !!props.briefDate && lastCloseDate.value !== '' && lastCloseDate.value < String(props.briefDate).slice(0, 10));
const fmtTgl = (d) => new Date(`${String(d).slice(0, 10)}T00:00:00`).toLocaleDateString('id-ID', { day: '2-digit', month: 'short', year: 'numeric' });
const closeLabel = computed(() => lastCloseDate.value
  ? `Penutupan ${fmtTgl(lastCloseDate.value)}` + (isStale.value ? `. Penutupan ${fmtTgl(props.briefDate)} belum tersedia` : '')
  : '');

const timeframes = ['1M', '3M', '6M', 'YTD', '1Y', '3Y', '5Y', 'All'];
const activeTimeframe = ref('1Y');
const isDarkTheme = ref(true);
let themeObserver;

onMounted(() => {
  const updateTheme = () => {
    isDarkTheme.value = document.documentElement.dataset.theme !== 'light';
  };

  updateTheme();
  themeObserver = new MutationObserver(updateTheme);
  themeObserver.observe(document.documentElement, {
    attributes: true,
    attributeFilter: ['data-theme'],
  });
});

onUnmounted(() => {
  if (themeObserver) themeObserver.disconnect();
});

const chartTheme = computed(() => isDarkTheme.value
  ? { up: '#35D68F', down: '#F2596E', label: '#8DA79A', grid: '#1D2E26', annotation: '#5A7268' }
  : { up: '#16723A', down: '#B83A2B', label: '#536157', grid: '#D3DDD4', annotation: '#93A397' });

// Helper to get cutoff date based on timeframe
const getCutoffDate = (tf) => {
  if (tf === 'All') return new Date(0);
  const data = safeHistory.value;
  const lastDate = (data && data.length)
    ? new Date(data[data.length - 1].date)
    : new Date();
  const cutoff = new Date(lastDate.getTime());
  if (tf === '1M') cutoff.setDate(cutoff.getDate() - 30);
  else if (tf === '3M') cutoff.setDate(cutoff.getDate() - 90);
  else if (tf === '6M') cutoff.setDate(cutoff.getDate() - 180);
  else if (tf === 'YTD') { cutoff.setFullYear(lastDate.getFullYear(), 0, 1); cutoff.setHours(0, 0, 0, 0); }
  else if (tf === '1Y') cutoff.setDate(cutoff.getDate() - 365);
  else if (tf === '3Y') cutoff.setDate(cutoff.getDate() - (365 * 3));
  else if (tf === '5Y') cutoff.setDate(cutoff.getDate() - (365 * 5));
  return cutoff;
};

const chartDataRaw = computed(() => {
  const cutoff = getCutoffDate(activeTimeframe.value);
  return safeHistory.value.filter(item => item && item.date && new Date(item.date) >= cutoff);
});

const chartData = computed(() => {
  if (chartDataRaw.value.length === 0) return [];
  
  return [{
    name: 'IHSG',
    data: chartDataRaw.value.map(item => ({
      x: new Date(item.date).getTime(),
      y: parseFloat(item.value)
    }))
  }];
});

const latestData = computed(() => {
  if (chartDataRaw.value.length === 0) return null;
  return chartDataRaw.value[chartDataRaw.value.length - 1];
});

const startData = computed(() => {
  if (chartDataRaw.value.length === 0) return null;
  return chartDataRaw.value[0];
});

const periodChangeAbs = computed(() => {
  if (!latestData.value || !startData.value) return 0;
  return parseFloat(latestData.value.value) - parseFloat(startData.value.value);
});

const periodChangePct = computed(() => {
  if (!latestData.value || !startData.value || parseFloat(startData.value.value) === 0) return 0;
  return (periodChangeAbs.value / parseFloat(startData.value.value)) * 100;
});

const isUp = computed(() => {
  return periodChangeAbs.value >= 0;
});

const hoveredData = ref(null);

const displayData = computed(() => hoveredData.value || latestData.value);

const displayChangeAbs = computed(() => {
  if (!displayData.value || !startData.value) return 0;
  return parseFloat(displayData.value.value) - parseFloat(startData.value.value);
});

const displayChangePct = computed(() => {
  if (!displayData.value || !startData.value || parseFloat(startData.value.value) === 0) return 0;
  return (displayChangeAbs.value / parseFloat(startData.value.value)) * 100;
});

const displayIsUp = computed(() => displayChangeAbs.value >= 0);

const displayDateLabel = computed(() => {
  if (hoveredData.value) {
    const d = new Date(hoveredData.value.date);
    return d.toLocaleDateString('id-ID', { day: '2-digit', month: 'short', year: 'numeric' });
  }
  return periodLabel.value;
});

const periodLabel = computed(() => {
  const map = {
    '1M': '1 Bulan Terakhir',
    '3M': '3 Bulan Terakhir',
    '6M': '6 Bulan Terakhir',
    'YTD': 'Tahun Ini (YTD)',
    '1Y': '1 Tahun Terakhir',
    '3Y': '3 Tahun Terakhir',
    '5Y': '5 Tahun Terakhir',
    'All': 'Keseluruhan',
  };
  return map[activeTimeframe.value] || activeTimeframe.value;
});

const chartOptions = computed(() => ({
  chart: {
    type: 'area',
    toolbar: { show: false },
    background: 'transparent',
    parentHeightOffset: 0,
    zoom: { enabled: false },
    animations: { enabled: false },
    events: {
      mouseMove: function(event, chartContext, config) {
        if (config.dataPointIndex !== -1 && chartDataRaw.value[config.dataPointIndex]) {
          hoveredData.value = chartDataRaw.value[config.dataPointIndex];
        }
      },
      mouseLeave: function() {
        hoveredData.value = null;
      }
    }
  },
  theme: { mode: isDarkTheme.value ? 'dark' : 'light' },
  colors: [isUp.value ? chartTheme.value.up : chartTheme.value.down],
  fill: {
    type: 'gradient',
    gradient: {
      shadeIntensity: 1,
      opacityFrom: 0.4,
      opacityTo: 0,
      stops: [0, 90, 100]
    }
  },
  annotations: {
    yaxes: startData.value ? [
      {
        y: parseFloat(startData.value.value),
        borderColor: chartTheme.value.annotation,
        strokeDashArray: 5,
        opacity: 0.8,
      }
    ] : []
  },
  dataLabels: { enabled: false },
  stroke: { curve: 'smooth', width: 2 },
  xaxis: {
    type: 'datetime',
    labels: { style: { colors: chartTheme.value.label }, datetimeUTC: false },
    axisBorder: { show: false },
    axisTicks: { show: false },
    tooltip: { enabled: false }
  },
  responsive: [
    {
      breakpoint: 640,
      options: {
        xaxis: {
          labels: { show: false }
        }
      }
    }
  ],
  yaxis: {
    decimalsInFloat: 0,
    forceNiceScale: true,
    labels: {
      align: 'left',
      offsetX: -15,
      formatter: (value) => value !== null && value !== undefined ? Math.round(value).toLocaleString('en-US') : '',
      style: { colors: chartTheme.value.label },
    }
  },
  grid: {
    borderColor: chartTheme.value.grid,
    strokeDashArray: 4,
    xaxis: { lines: { show: false } },
    yaxis: { lines: { show: false } },
    padding: { top: 0, right: 0, bottom: 0, left: 0 }
  },
  tooltip: {
    theme: isDarkTheme.value ? 'dark' : 'light',
    x: { format: 'dd MMM yyyy' },
    y: { formatter: (val) => val !== null && val !== undefined ? parseFloat(val).toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) : '' }
  }
}));
</script>

<template>
  <div class="card" style="margin-bottom:10px; display:block">
    <!-- DESKTOP HEADER (hidden on mobile) -->
    <div class="hidden md:flex flex-row justify-between items-center mb-6">
      <div>
        <div class="flex items-center gap-3">
          <h2 class="text-lg font-bold tracking-tight" style="margin:0;color:var(--ink)">IHSG</h2>
          <span class="text-xs font-semibold" style="color:var(--muted); background:var(--bg2); padding:3px 8px; border-radius:4px">Indeks Harga Saham Gabungan</span>
        </div>
        <div class="mt-2 flex items-baseline gap-3">
          <span class="text-2xl font-bold" style="font-variant-numeric:tabular-nums;color:var(--ink)">{{ displayData ? parseFloat(displayData.value).toLocaleString('id-ID', {minimumFractionDigits:2, maximumFractionDigits:2}) : '—' }}</span>
          <span :class="['text-sm font-semibold flex items-center']" :style="{ color: displayIsUp ? 'var(--green)' : 'var(--red)' }">
            <svg v-if="displayIsUp" class="w-4 h-4 mr-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6" /></svg>
            <svg v-else class="w-4 h-4 mr-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 17h8m0 0v-8m0 8l-8-8-4 4-6-6" /></svg>
            {{ displayChangeAbs > 0 ? '+' : '' }}{{ displayChangeAbs.toFixed(2) }} 
            ({{ displayChangePct > 0 ? '+' : '' }}{{ displayChangePct.toFixed(2) }}%)
            <span style="color:var(--muted); font-weight:normal; margin-left:8px">{{ displayDateLabel }}</span>
          </span>
        </div>
        <div v-if="closeLabel" class="text-xs" :style="{ color: isStale ? 'var(--amber)' : 'var(--muted)', marginTop: '4px' }">{{ closeLabel }}</div>
      </div>
      
      <div class="flex flex-wrap gap-1 p-1 rounded-lg" style="background:var(--bg)">
        <button 
          v-for="tf in timeframes" 
          :key="tf"
          @click="activeTimeframe = tf"
          :class="['px-3 py-1 text-xs font-medium rounded-md transition-colors hover:text-[var(--ink)]', activeTimeframe === tf ? 'shadow-sm' : '']"
          :style="{ background: activeTimeframe === tf ? 'var(--surface-selected)' : 'transparent', color: activeTimeframe === tf ? 'var(--green)' : 'var(--muted)' }"
        >
          {{ tf }}
        </button>
      </div>
    </div>

    <!-- MOBILE HEADER (hidden on desktop) -->
    <div class="flex md:hidden flex-col mb-4">
      <div class="text-xs font-medium" style="color:var(--muted); margin-bottom:4px">Indeks Harga Saham Gabungan</div>
      <div class="flex justify-between items-center">
        <div class="text-2xl font-bold tracking-tight" style="font-variant-numeric:tabular-nums;color:var(--ink)">{{ displayData ? parseFloat(displayData.value).toLocaleString('id-ID', {minimumFractionDigits:2, maximumFractionDigits:2}) : '—' }}</div>
        <img src="/favicon.png" alt="Logo" class="w-8 h-8 rounded-full object-contain bg-white p-1" />
      </div>
      <div class="mt-1 flex items-center text-sm font-semibold" :style="{ color: displayIsUp ? 'var(--green)' : 'var(--red)' }">
        <svg v-if="displayIsUp" class="w-4 h-4 mr-1" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 17L17 7M17 7H7M17 7V17" /></svg>
        <svg v-else class="w-4 h-4 mr-1" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 7L7 17M7 17H17M7 17V7" /></svg>
        <span>{{ displayChangeAbs > 0 ? '+' : '' }}{{ displayChangeAbs.toLocaleString('id-ID', {minimumFractionDigits:2, maximumFractionDigits:2}) }} ({{ displayChangePct > 0 ? '+' : '' }}{{ displayChangePct.toFixed(2) }}%) <span style="color:var(--muted); font-weight:normal; margin-left:4px">{{ periodLabel }}</span></span>
      </div>
      <div v-if="closeLabel" class="text-xs" :style="{ color: isStale ? 'var(--amber)' : 'var(--muted)', marginTop: '4px' }">{{ closeLabel }}</div>
    </div>
    
    <div class="h-72 w-full">
      <VueApexCharts
        v-if="chartData.length"
        :key="`${activeTimeframe}-${isDarkTheme ? 'dark' : 'light'}`"
        type="area"
        height="100%"
        :options="chartOptions"
        :series="chartData"
      />
      <div v-else class="h-full flex items-center justify-center" style="color:var(--muted)">
        No data available
      </div>
    </div>

    <!-- MOBILE TIMEFRAMES (hidden on desktop) -->
    <div class="flex md:hidden mt-4 flex-wrap justify-between items-center px-1">
      <button 
        v-for="tf in timeframes" 
        :key="tf"
        @click="activeTimeframe = tf"
        class="text-xs font-semibold px-2 py-1 transition-colors"
        :style="{ color: activeTimeframe === tf ? 'var(--ink)' : 'var(--muted)', borderBottom: activeTimeframe === tf ? '2px solid ' + (displayIsUp ? 'var(--green)' : 'var(--red)') : '2px solid transparent' }"
      >
        {{ tf }}
      </button>
    </div>
  </div>
</template>
