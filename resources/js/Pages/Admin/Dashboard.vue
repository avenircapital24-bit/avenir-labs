<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { Head, Link } from '@inertiajs/vue3';
import { Users, FileText, Layers, Settings, ArrowRight, Activity, TrendingUp, UserCheck, Search, Award } from '@lucide/vue';
import { ref, computed, onMounted, onBeforeUnmount, watch } from 'vue';
import ProposalAdsAnalyticsSection from '@/Components/Admin/ProposalAdsAnalyticsSection.vue';

const props = defineProps({
  stats: {
    type: Object,
    required: true
  },
  recent_posts: {
    type: Array,
    required: true
  },
  google_audience: {
    type: Object,
    default: () => ({})
  },
  google_search_console: {
    type: Object,
    default: () => ({})
  },
  ad_performance: {
    type: Object,
    default: () => ({})
  }
});

const trendData = props.stats.trend_data || [];
const totalViews = props.stats.total_views || 0;
const websiteViewsToday = props.stats.website_views_today || 0;
const websiteViewsMonth = props.stats.website_views_month || 0;
const uniqueVisitorsCount = props.stats.unique_visitors_count || 0;
const topPages = props.stats.top_pages || [];

const activeSubscribers = props.stats.active_subscribers || 0;
const activeTrials = props.stats.active_trials || 0;
const totalMitra = props.stats.total_mitra || 0;
const totalAccounts = props.stats.users_count || 0;
const totalLikes = props.stats.likes_count || 0;
const totalComments = props.stats.comments_count || 0;
const totalEngagement = totalLikes + totalComments;

const newUsersThisMonth = props.stats.new_users_this_month || 0;
const mrr = props.stats.mrr || 0;
const topResearch = props.stats.top_research || [];
const topArticles = props.stats.top_articles || [];
const topAuthors = props.stats.top_authors || [];
const heatmapData = props.stats.heatmap || [];

const filteredResearch = computed(() => {
  return topResearch;
});

// State Grafik Pergerakan Trafik (Real data dari props.stats.trend_data)
const selectedDays = ref(30);
const selectedMetric = ref('website'); // 'website' | 'research' | 'article'
const chartViewMode = ref('daily'); // 'daily' | 'cumulative'
const activePointIndex = ref(null);

const METRIC_CONFIG = {
  website: { label: 'Website', color: '#7ee0ae', unit: 'tayangan' },
  research: { label: 'Riset', color: '#96bdff', unit: 'tayangan' },
  article: { label: 'Artikel', color: '#ffcb81', unit: 'tayangan' },
};

const periodData = computed(() => {
  if (!trendData.length) return [];
  const count = Math.min(selectedDays.value, trendData.length);
  return trendData.slice(-count);
});

const periodTotals = computed(() => {
  return periodData.value.reduce(
    (acc, item) => {
      acc.website += Number(item.daily_views || 0);
      acc.research += Number(item.research_views || 0);
      acc.article += Number(item.article_views || 0);
      return acc;
    },
    { website: 0, research: 0, article: 0 }
  );
});

const periodDateRange = computed(() => {
  if (!periodData.value.length) return '';
  const first = periodData.value[0]?.date || '';
  const last = periodData.value[periodData.value.length - 1]?.date || '';
  return first && last ? `${first} – ${last}` : first || last;
});

const activeMetricMeta = computed(() => METRIC_CONFIG[selectedMetric.value] || METRIC_CONFIG.website);

const chartSeriesValues = computed(() => {
  const keyMap = {
    website: 'daily_views',
    research: 'research_views',
    article: 'article_views',
  };
  const field = keyMap[selectedMetric.value] || 'daily_views';
  const raw = periodData.value.map((item) => Number(item[field] || 0));

  if (chartViewMode.value === 'daily') {
    return raw;
  }

  let running = 0;
  return raw.map((val) => {
    running += val;
    return running;
  });
});

watch([selectedDays, selectedMetric, chartViewMode], () => {
  activePointIndex.value = periodData.value.length ? periodData.value.length - 1 : null;
});

const chartContainerRef = ref(null);
const chartWidth = ref(720);
let chartResizeObserver = null;

onMounted(() => {
  if (periodData.value.length) {
    activePointIndex.value = periodData.value.length - 1;
  }
  if (chartContainerRef.value && typeof ResizeObserver !== 'undefined') {
    chartWidth.value = Math.max(300, Math.round(chartContainerRef.value.clientWidth || 720));
    chartResizeObserver = new ResizeObserver((entries) => {
      for (const entry of entries) {
        if (entry.contentRect?.width) {
          chartWidth.value = Math.max(300, Math.round(entry.contentRect.width));
        }
      }
    });
    chartResizeObserver.observe(chartContainerRef.value);
  }
});

onBeforeUnmount(() => {
  if (chartResizeObserver) {
    chartResizeObserver.disconnect();
    chartResizeObserver = null;
  }
});

const niceCeiling = (maxVal) => {
  const safeMax = Math.max(4, maxVal);
  const rawStep = safeMax / 4;
  const magnitude = Math.pow(10, Math.floor(Math.log10(rawStep)));
  const residual = rawStep / magnitude;
  let stepMultiplier = 10;
  if (residual <= 1) stepMultiplier = 1;
  else if (residual <= 2) stepMultiplier = 2;
  else if (residual <= 2.5) stepMultiplier = 2.5;
  else if (residual <= 5) stepMultiplier = 5;
  const step = Math.max(1, stepMultiplier * magnitude);
  return Math.ceil(safeMax / step) * step;
};

const chartGeometry = computed(() => {
  const values = chartSeriesValues.value;
  const w = chartWidth.value;
  const isCompact = w < 460;
  const h = isCompact ? 205 : 240;
  const padL = isCompact ? 40 : 48;
  const padR = 14;
  const padT = 14;
  const padB = 30;
  const plotW = Math.max(120, w - padL - padR);
  const plotH = Math.max(80, h - padT - padB);

  const maxRaw = values.length ? Math.max(...values) : 0;
  const yMax = niceCeiling(maxRaw);
  const yTicks = [0, 1, 2, 3, 4].map((i) => {
    const val = Math.round((yMax / 4) * i);
    const y = padT + plotH - (i / 4) * plotH;
    return { val, y };
  });

  const n = values.length;
  const points = values.map((val, idx) => {
    const x = n <= 1 ? padL + plotW / 2 : padL + (idx / (n - 1)) * plotW;
    const y = padT + plotH - (val / yMax) * plotH;
    return {
      idx,
      x,
      y,
      val,
      date: periodData.value[idx]?.date || '',
    };
  });

  const linePath = points
    .map((p, i) => `${i === 0 ? 'M' : 'L'} ${p.x.toFixed(1)} ${p.y.toFixed(1)}`)
    .join(' ');

  const areaPath = points.length
    ? `${linePath} L ${points[points.length - 1].x.toFixed(1)} ${(padT + plotH).toFixed(1)} L ${points[0].x.toFixed(1)} ${(padT + plotH).toFixed(1)} Z`
    : '';

  // Sparse X-axis labels: 3 ticks on compact/mobile, up to 5 on desktop
  const tickIndices = new Set();
  if (n > 0) {
    tickIndices.add(0);
    tickIndices.add(n - 1);
    const targetTicks = isCompact ? 3 : Math.min(5, n);
    if (targetTicks > 2) {
      for (let t = 1; t < targetTicks - 1; t++) {
        tickIndices.add(Math.round((t / (targetTicks - 1)) * (n - 1)));
      }
    }
  }

  const xTicks = Array.from(tickIndices)
    .sort((a, b) => a - b)
    .map((idx) => ({
      idx,
      x: points[idx].x,
      label: points[idx].date,
      anchor: idx === 0 ? 'start' : idx === n - 1 ? 'end' : 'middle',
    }));

  return {
    w,
    h,
    padL,
    padR,
    padT,
    padB,
    plotW,
    plotH,
    yTicks,
    xTicks,
    points,
    linePath,
    areaPath,
  };
});

const currentPoint = computed(() => {
  const pts = chartGeometry.value.points;
  if (!pts.length) return null;
  const idx =
    activePointIndex.value !== null && activePointIndex.value >= 0 && activePointIndex.value < pts.length
      ? activePointIndex.value
      : pts.length - 1;
  return pts[idx];
});

const handleChartPointer = (event) => {
  const svgEl = event.currentTarget;
  const pts = chartGeometry.value.points;
  if (!svgEl || !pts.length) return;
  const rect = svgEl.getBoundingClientRect();
  if (!rect.width) return;
  const relX = ((event.clientX - rect.left) / rect.width) * chartGeometry.value.w;
  let closestIdx = 0;
  let minDist = Infinity;
  for (let i = 0; i < pts.length; i++) {
    const dist = Math.abs(pts[i].x - relX);
    if (dist < minDist) {
      minDist = dist;
      closestIdx = i;
    }
  }
  activePointIndex.value = closestIdx;
};

const handleChartKeydown = (event) => {
  const len = chartGeometry.value.points.length;
  if (!len) return;
  const current = activePointIndex.value ?? len - 1;
  if (event.key === 'ArrowLeft') {
    event.preventDefault();
    activePointIndex.value = Math.max(0, current - 1);
  } else if (event.key === 'ArrowRight') {
    event.preventDefault();
    activePointIndex.value = Math.min(len - 1, current + 1);
  }
};

// Donut chart math helpers
const donutData = [
  { label: 'Subscriber', value: activeSubscribers, color: '#1B6B3A' },
  { label: 'Trial', value: activeTrials, color: '#10b981' },
  { label: 'Mitra', value: totalMitra, color: '#f59e0b' },
  { label: 'Inactive', value: Math.max(0, totalAccounts - activeSubscribers - activeTrials - totalMitra), color: '#374151' }
];

const totalUsers = donutData.reduce((sum, d) => sum + d.value, 0) || 1;
let currentPct = 0;
const donutArcs = donutData.map(d => {
  const pct = d.value / totalUsers;
  const startAngle = currentPct * 360;
  const endAngle = (currentPct + pct) * 360;
  currentPct += pct;
  
  const cx = 70, cy = 70, radius = 56;
  const startRad = (startAngle - 90) * Math.PI / 180;
  const endRad = (endAngle - 90) * Math.PI / 180;
  const x1 = cx + radius * Math.cos(startRad);
  const y1 = cy + radius * Math.sin(startRad);
  const x2 = cx + radius * Math.cos(endRad);
  const y2 = cy + radius * Math.sin(endRad);
  const largeArc = pct > 0.5 ? 1 : 0;
  
  const path = pct === 1 
    ? `M ${cx} ${cy-radius} A ${radius} ${radius} 0 1 1 ${cx} ${cy+radius} A ${radius} ${radius} 0 1 1 ${cx} ${cy-radius}`
    : `M ${x1} ${y1} A ${radius} ${radius} 0 ${largeArc} 1 ${x2} ${y2}`;
    
  return { ...d, path, pct };
});

const filters = ['Trending Now', 'Kesehatan Perusahaan', 'Persaingan', 'Sales Flow & Valuasi', 'Target Evaluasi', 'Fitback'];
const activeFilter = ref('Trending Now');



const maxResearchViews = computed(() => {
  if (topResearch.length === 0) return 1;
  return Math.max(...topResearch.map(r => r.views_count));
});

const maxArticleViews = computed(() => {
  if (topArticles.length === 0) return 1;
  return Math.max(...topArticles.map(a => a.views_count));
});

const totalAuthorViews = computed(() => {
  return topAuthors.reduce((sum, author) => sum + author.views_count, 0) || 1;
});

const getHeatmapClass = (day, hour) => {
  // mysql DAYOFWEEK: 1 = Sunday, 2 = Monday, ... 7 = Saturday
  // To map week row nicely, let's say day 1..7 directly
  const cell = heatmapData.find(d => d.day_of_week === day && d.hour_of_day === hour);
  if (!cell || cell.views_count === 0) return 'bg-slate-800';
  if (cell.views_count > 20) return 'bg-emerald-500';
  if (cell.views_count > 10) return 'bg-emerald-700';
  return 'bg-emerald-900';
};

</script>

<template>
  <Head title="Admin Dashboard" />

  <AdminLayout>
    <div id="admin-dashboard" class="-mx-3 space-y-4 pb-12 sm:mx-0 sm:space-y-6">
      <!-- Title Page -->
      <div class="flex items-center justify-between">
        <div>
          <h2 class="text-2xl sm:text-[28px] font-extrabold tracking-tight text-white flex items-center gap-2">
            Halo, Avenir <span class="text-xl sm:text-2xl">👋</span>
          </h2>
          <p class="admin-dashboard-description text-xs sm:text-sm text-slate-400 mt-1">Sistem pemantauan dan analitik Avenir Research.</p>
        </div>
      </div>

      <!-- Filter Tabs -->
      <div class="flex flex-wrap items-center gap-1.5 sm:gap-2 border-b border-emerald-950/30 pb-4">
        <div class="admin-dashboard-filter-label text-[10px] font-bold text-slate-500 uppercase tracking-widest mr-1 sm:mr-2">Views Filter:</div>
        <button 
          v-for="filter in filters" 
          :key="filter"
          @click="activeFilter = filter"
          :class="[
            'admin-dashboard-filter px-3 sm:px-4 py-1 sm:py-1.5 rounded-full text-[10px] sm:text-xs transition-all',
            activeFilter === filter 
              ? 'border border-emerald-500 bg-emerald-500 text-white font-bold'
              : 'border border-emerald-950/50 bg-[#121614] text-slate-300 hover:border-emerald-700 font-semibold'
          ]"
        >
          {{ filter }}
        </button>
      </div>

      <!-- Stats Grid (6 cards) -->
      <div class="admin-stat-grid grid grid-cols-2 gap-2 sm:gap-4 md:grid-cols-3 lg:grid-cols-6">
        <div class="min-h-[92px] bg-[#0f3823] border border-[#0f3823] rounded-xl sm:rounded-2xl p-3.5 sm:p-5 relative overflow-hidden shadow-xl flex flex-col justify-between">
          <div class="text-[11px] font-semibold text-emerald-300 uppercase tracking-wider sm:tracking-widest mb-1.5 sm:mb-3 flex items-center gap-1 sm:gap-1.5">
            <span>⚡</span> Total Akun
          </div>
          <div>
            <h3 class="text-[28px] sm:text-[32px] font-black leading-none text-white font-mono tabular-nums">{{ totalAccounts }}</h3>
            <p class="text-[10px] sm:text-xs text-emerald-400 mt-0.5 sm:mt-1">{{ newUsersThisMonth }} baru bulan ini</p>
          </div>
        </div>

        <div class="min-h-[92px] bg-[#121614] border border-emerald-950/30 rounded-xl sm:rounded-2xl p-3.5 sm:p-5 relative overflow-hidden shadow-xl flex flex-col justify-between">
          <div class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider sm:tracking-widest mb-1.5 sm:mb-3 flex items-center gap-1 sm:gap-1.5">
            <Users class="w-3.5 h-3.5" /> Subscriber
          </div>
          <div>
            <h3 class="text-[28px] sm:text-[32px] font-black leading-none text-emerald-500 font-mono tabular-nums">{{ activeSubscribers }}</h3>
            <p class="text-[10px] text-slate-500 mt-0.5 sm:mt-1">Berbayar / Aktif</p>
          </div>
        </div>

        <div class="min-h-[92px] bg-[#121614] border border-emerald-950/30 rounded-xl sm:rounded-2xl p-3.5 sm:p-5 relative overflow-hidden shadow-xl flex flex-col justify-between">
          <div class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider sm:tracking-widest mb-1.5 sm:mb-3 flex items-center gap-1 sm:gap-1.5">
            <Activity class="w-3.5 h-3.5 text-emerald-400" /> Total Traffic
          </div>
          <div>
            <h3 class="text-[28px] sm:text-[32px] font-black leading-none text-white font-mono tabular-nums">{{ totalViews.toLocaleString('id-ID') }}</h3>
            <p class="text-[10px] text-emerald-400 mt-0.5 sm:mt-1">Pageviews Keseluruhan</p>
          </div>
        </div>

        <div class="min-h-[92px] bg-[#121614] border border-emerald-950/30 rounded-xl sm:rounded-2xl p-3.5 sm:p-5 relative overflow-hidden shadow-xl flex flex-col justify-between">
          <div class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider sm:tracking-widest mb-1.5 sm:mb-3 flex items-center gap-1 sm:gap-1.5">
            <UserCheck class="w-3.5 h-3.5 text-blue-400" /> Pengunjung Unik
          </div>
          <div>
            <h3 class="text-[28px] sm:text-[32px] font-black leading-none text-blue-400 font-mono tabular-nums">{{ uniqueVisitorsCount.toLocaleString('id-ID') }}</h3>
            <p class="text-[10px] text-slate-500 mt-0.5 sm:mt-1">IP Sesi Unik</p>
          </div>
        </div>

        <div class="min-h-[92px] bg-[#121614] border border-emerald-950/30 rounded-xl sm:rounded-2xl p-3.5 sm:p-5 relative overflow-hidden shadow-xl flex flex-col justify-between">
          <div class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider sm:tracking-widest mb-1.5 sm:mb-3 flex items-center gap-1 sm:gap-1.5">
            <TrendingUp class="w-3.5 h-3.5 text-amber-400" /> Traffic Hari Ini
          </div>
          <div>
            <h3 class="text-[28px] sm:text-[32px] font-black leading-none text-amber-400 font-mono tabular-nums">{{ websiteViewsToday.toLocaleString('id-ID') }}</h3>
            <p class="text-[10px] text-slate-500 mt-0.5 sm:mt-1">Hari Ini</p>
          </div>
        </div>

        <div class="min-h-[92px] bg-[#121614] border border-emerald-950/30 rounded-xl sm:rounded-2xl p-3.5 sm:p-5 relative overflow-hidden shadow-xl flex flex-col justify-between">
          <div class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider sm:tracking-widest mb-1.5 sm:mb-3 flex items-center gap-1 sm:gap-1.5">
            <Search class="w-3.5 h-3.5 text-slate-400" /> Traffic Bulan Ini
          </div>
          <div>
            <h3 class="text-[28px] sm:text-[32px] font-black leading-none text-slate-200 font-mono tabular-nums">{{ websiteViewsMonth.toLocaleString('id-ID') }}</h3>
            <p class="text-[10px] text-slate-500 mt-0.5 sm:mt-1">Bulan Ini</p>
          </div>
        </div>
      </div>

      <!-- Traffic Summary & Interactive Chart (Skala Terpisah Per Metrik) -->
      <div class="space-y-4">
        <!-- 3 Kartu Ringkasan Periode Aktif -->
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 sm:gap-4">
          <button
            type="button"
            @click="selectedMetric = 'website'"
            :class="[
              'text-left bg-[#121614] border rounded-xl sm:rounded-2xl p-4 sm:p-5 transition-all cursor-pointer shadow-lg',
              selectedMetric === 'website'
                ? 'border-emerald-500/50 bg-[#141d18]'
                : 'border-emerald-950/30 hover:border-emerald-800/40'
            ]"
          >
            <div class="flex items-center justify-between text-[11px] font-semibold text-slate-400">
              <span>Trafik website</span>
              <span class="w-2 h-2 rounded-full bg-[#7ee0ae]"></span>
            </div>
            <div class="text-2xl sm:text-[28px] font-black text-white font-mono tabular-nums mt-2 leading-none">
              {{ periodTotals.website.toLocaleString('id-ID') }}
            </div>
            <div class="text-[11px] text-slate-500 mt-1.5">{{ selectedDays }} hari terakhir</div>
          </button>

          <button
            type="button"
            @click="selectedMetric = 'research'"
            :class="[
              'text-left bg-[#121614] border rounded-xl sm:rounded-2xl p-4 sm:p-5 transition-all cursor-pointer shadow-lg',
              selectedMetric === 'research'
                ? 'border-blue-400/50 bg-[#131922]'
                : 'border-emerald-950/30 hover:border-emerald-800/40'
            ]"
          >
            <div class="flex items-center justify-between text-[11px] font-semibold text-slate-400">
              <span>Tayangan riset</span>
              <span class="w-2 h-2 rounded-full bg-[#96bdff]"></span>
            </div>
            <div class="text-2xl sm:text-[28px] font-black text-white font-mono tabular-nums mt-2 leading-none">
              {{ periodTotals.research.toLocaleString('id-ID') }}
            </div>
            <div class="text-[11px] text-slate-500 mt-1.5">{{ selectedDays }} hari terakhir</div>
          </button>

          <button
            type="button"
            @click="selectedMetric = 'article'"
            :class="[
              'text-left bg-[#121614] border rounded-xl sm:rounded-2xl p-4 sm:p-5 transition-all cursor-pointer shadow-lg',
              selectedMetric === 'article'
                ? 'border-amber-300/50 bg-[#1b1912]'
                : 'border-emerald-950/30 hover:border-emerald-800/40'
            ]"
          >
            <div class="flex items-center justify-between text-[11px] font-semibold text-slate-400">
              <span>Tayangan artikel</span>
              <span class="w-2 h-2 rounded-full bg-[#ffcb81]"></span>
            </div>
            <div class="text-2xl sm:text-[28px] font-black text-white font-mono tabular-nums mt-2 leading-none">
              {{ periodTotals.article.toLocaleString('id-ID') }}
            </div>
            <div class="text-[11px] text-slate-500 mt-1.5">{{ selectedDays }} hari terakhir</div>
          </button>
        </div>

        <!-- Panel Grafik Utama -->
        <div class="bg-[#121614] border border-emerald-950/30 rounded-xl sm:rounded-2xl p-4 sm:p-6 shadow-xl space-y-4">
          <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3">
            <div class="space-y-2.5">
              <div class="flex flex-wrap items-center gap-2.5">
                <h3 class="text-sm sm:text-base font-bold text-white flex items-center gap-2">
                  <TrendingUp class="w-4 h-4 text-emerald-400 shrink-0" />
                  Pergerakan trafik
                </h3>
                <span v-if="periodDateRange" class="text-[11px] text-slate-400 font-mono">
                  {{ periodDateRange }}
                </span>
              </div>

              <!-- Metric Switcher Tabs (Skala Independen) -->
              <div class="flex flex-wrap items-center gap-1.5">
                <button
                  v-for="(meta, key) in METRIC_CONFIG"
                  :key="key"
                  type="button"
                  @click="selectedMetric = key"
                  :class="[
                    'inline-flex items-center gap-2 px-3 py-1.5 rounded-lg text-xs font-semibold border transition-all cursor-pointer',
                    selectedMetric === key
                      ? 'bg-[#1a221d] text-white border-emerald-500/40 shadow-sm'
                      : 'bg-transparent text-slate-400 border-transparent hover:text-slate-200 hover:bg-white/5'
                  ]"
                >
                  <span class="w-2 h-2 rounded-full shrink-0" :style="{ backgroundColor: meta.color }"></span>
                  {{ meta.label }}
                </button>
              </div>
            </div>

            <!-- Controls: Mode Harian/Akumulasi + Filter 7/14/30 Hari -->
            <div class="flex flex-wrap items-center gap-2">
              <div class="bg-[#0b0f0d] border border-emerald-950/60 p-1 rounded-lg flex items-center gap-1">
                <button
                  type="button"
                  @click="chartViewMode = 'daily'"
                  :class="[
                    'px-2.5 py-1 text-[11px] font-semibold rounded-md transition-all cursor-pointer',
                    chartViewMode === 'daily'
                      ? 'bg-emerald-600/25 text-emerald-300 border border-emerald-500/30'
                      : 'text-slate-400 hover:text-slate-200'
                  ]"
                >
                  Harian
                </button>
                <button
                  type="button"
                  @click="chartViewMode = 'cumulative'"
                  :class="[
                    'px-2.5 py-1 text-[11px] font-semibold rounded-md transition-all cursor-pointer',
                    chartViewMode === 'cumulative'
                      ? 'bg-emerald-600/25 text-emerald-300 border border-emerald-500/30'
                      : 'text-slate-400 hover:text-slate-200'
                  ]"
                >
                  Akumulasi
                </button>
              </div>

              <div class="bg-[#0b0f0d] border border-emerald-950/60 p-1 rounded-lg flex items-center gap-1">
                <button
                  v-for="days in [7, 14, 30]"
                  :key="days"
                  type="button"
                  @click="selectedDays = days"
                  :class="[
                    'px-2.5 py-1 text-[11px] font-semibold rounded-md transition-all cursor-pointer',
                    selectedDays === days
                      ? 'bg-emerald-600/25 text-emerald-300 border border-emerald-500/30'
                      : 'text-slate-400 hover:text-slate-200'
                  ]"
                >
                  {{ days }} hari
                </button>
              </div>
            </div>
          </div>

          <!-- Responsive Interactive SVG Chart -->
          <div ref="chartContainerRef" class="w-full select-none">
            <svg
              v-if="chartGeometry.points.length"
              :viewBox="`0 0 ${chartGeometry.w} ${chartGeometry.h}`"
              class="w-full h-auto overflow-visible touch-pan-y focus:outline-none"
              tabindex="0"
              role="img"
              :aria-label="`Grafik ${activeMetricMeta.label} (${chartViewMode === 'daily' ? 'Harian' : 'Akumulasi'})`"
              @pointermove="handleChartPointer"
              @pointerdown="handleChartPointer"
              @keydown="handleChartKeydown"
            >
              <defs>
                <linearGradient id="adminTrafficAreaGrad" x1="0" y1="0" x2="0" y2="1">
                  <stop offset="0%" :stop-color="activeMetricMeta.color" stop-opacity="0.28" />
                  <stop offset="100%" :stop-color="activeMetricMeta.color" stop-opacity="0.01" />
                </linearGradient>
              </defs>

              <!-- Horizontal Grid & Y Labels -->
              <g v-for="(tick, idx) in chartGeometry.yTicks" :key="`y-${idx}`">
                <line
                  :x1="chartGeometry.padL"
                  :x2="chartGeometry.w - chartGeometry.padR"
                  :y1="tick.y"
                  :y2="tick.y"
                  stroke="#1f2d26"
                  stroke-width="1"
                />
                <text
                  :x="chartGeometry.padL - 8"
                  :y="tick.y + 4"
                  text-anchor="end"
                  fill="#7f9387"
                  font-size="11"
                  font-family="ui-monospace, SFMono-Regular, Menlo, monospace"
                >
                  {{ tick.val.toLocaleString('id-ID') }}
                </text>
              </g>

              <!-- Area & Line -->
              <path :d="chartGeometry.areaPath" fill="url(#adminTrafficAreaGrad)" />
              <path
                :d="chartGeometry.linePath"
                fill="none"
                :stroke="activeMetricMeta.color"
                stroke-width="2.5"
                stroke-linecap="round"
                stroke-linejoin="round"
              />

              <!-- Sparse X-Axis Labels -->
              <g v-for="tick in chartGeometry.xTicks" :key="`x-${tick.idx}`">
                <text
                  :x="tick.x"
                  :y="chartGeometry.h - 8"
                  :text-anchor="tick.anchor"
                  fill="#7f9387"
                  font-size="11"
                  font-family="ui-sans-serif, system-ui, sans-serif"
                >
                  {{ tick.label }}
                </text>
              </g>

              <!-- Active Crosshair & Point Marker -->
              <g v-if="currentPoint">
                <line
                  :x1="currentPoint.x"
                  :x2="currentPoint.x"
                  :y1="chartGeometry.padT"
                  :y2="chartGeometry.padT + chartGeometry.plotH"
                  :stroke="activeMetricMeta.color"
                  stroke-opacity="0.45"
                  stroke-width="1"
                />
                <circle
                  :cx="currentPoint.x"
                  :cy="currentPoint.y"
                  r="4.5"
                  fill="#121614"
                  :stroke="activeMetricMeta.color"
                  stroke-width="2.5"
                />
              </g>
            </svg>
            <div v-else class="py-12 text-center text-xs text-slate-500">
              Belum ada data trafik untuk ditampilkan.
            </div>
          </div>

          <!-- Reading Bar (Hover / Tap / Arrow Key Output) -->
          <div
            v-if="currentPoint"
            class="flex items-center justify-between pt-2 border-t border-emerald-950/40 text-xs"
          >
            <span class="text-slate-400 font-medium">
              {{ currentPoint.date }}
              <span class="text-slate-600 ml-1">
                ({{ chartViewMode === 'daily' ? 'Harian' : 'Akumulasi' }})
              </span>
            </span>
            <span class="font-bold text-white font-mono tabular-nums">
              {{ currentPoint.val.toLocaleString('id-ID') }} {{ activeMetricMeta.unit }}
            </span>
          </div>
        </div>
      </div>

      <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <!-- Donut Chart (Distribusi User) -->
        <div class="bg-[#121614] border border-emerald-950/30 rounded-2xl p-6 shadow-xl">
          <div>
            <h3 class="text-lg font-bold text-white">Distribusi User</h3>
            <p class="text-xs text-slate-500">SNAPSHOT · Status akun saat ini</p>
          </div>
          
          <div class="flex flex-col sm:flex-row items-center gap-8 mt-8 justify-center">
            <div class="relative w-[140px] h-[140px] flex-shrink-0">
              <svg viewBox="0 0 140 140" class="w-full h-full -rotate-90">
                <circle cx="70" cy="70" r="56" fill="none" stroke="#1e293b" stroke-width="16" />
                <path v-for="(arc, i) in donutArcs" :key="i" 
                  :d="arc.path" fill="none" :stroke="arc.color" stroke-width="16" stroke-linecap="butt" 
                  v-show="arc.pct > 0" class="transition-all duration-500 ease-out" />
              </svg>
              <div class="absolute inset-0 flex flex-col items-center justify-center pointer-events-none">
                <span class="admin-dashboard-summary-value text-[28px] sm:text-[32px] font-black font-mono tabular-nums text-white">{{ totalUsers.toLocaleString('id-ID') }}</span>
                <span class="text-[10px] uppercase tracking-wider text-slate-500 font-bold">Total User</span>
              </div>
            </div>
            
            <div class="flex flex-col gap-3 flex-1 w-full max-w-[200px]">
              <div v-for="(arc, i) in donutArcs" :key="i" class="flex items-center justify-between">
                <div class="flex items-center gap-2">
                  <span class="w-3 h-3 rounded-full" :style="{ backgroundColor: arc.color }"></span>
                  <span class="text-xs font-semibold text-slate-300">{{ arc.label }}</span>
                </div>
                <span class="text-sm font-mono font-bold text-white">{{ arc.value.toLocaleString('id-ID') }}</span>
              </div>
            </div>
          </div>
        </div>

        <!-- Conversion & Revenue -->
        <div class="bg-[#121614] border border-emerald-950/30 rounded-2xl p-6 shadow-xl">
          <div>
            <h3 class="text-lg font-bold text-white">Konversi & Revenue</h3>
            <p class="text-xs text-slate-500">METRIC · Trial → Subscriber funnel</p>
          </div>
          
          <div class="mt-6 space-y-4">
            <div class="p-4 bg-[#090b0a] border border-emerald-950/30 rounded-xl flex items-center justify-between">
              <div>
                <div class="text-[10px] font-bold text-slate-500 uppercase tracking-widest mb-1">Estimated MRR</div>
                <div class="admin-dashboard-financial-value text-[28px] sm:text-[32px] font-black text-emerald-500 font-mono tabular-nums"><span class="text-sm">Rp</span> 5.9M</div>
              </div>
              <div class="w-12 h-12 rounded-full border-4 border-emerald-900 flex items-center justify-center">
                <Award class="w-5 h-5 text-emerald-500" />
              </div>
            </div>
            
            <div class="grid grid-cols-2 gap-4">
              <div class="p-4 bg-[#090b0a] border border-emerald-950/30 rounded-xl">
                <div class="text-[10px] font-bold text-slate-500 uppercase tracking-widest mb-1">Conversion Rate</div>
                <div class="admin-dashboard-financial-value text-[28px] sm:text-[32px] font-black text-white font-mono tabular-nums">5.0<span class="text-slate-400">%</span></div>
                <div class="w-full bg-slate-800 h-1.5 mt-3 rounded overflow-hidden">
                  <div class="bg-emerald-500 h-full" style="width: 5%"></div>
                </div>
              </div>
              <div class="p-4 bg-[#090b0a] border border-emerald-950/30 rounded-xl">
                <div class="text-[10px] font-bold text-slate-500 uppercase tracking-widest mb-1">Trial Drop-off</div>
                <div class="admin-dashboard-financial-value text-[28px] sm:text-[32px] font-black text-white font-mono tabular-nums">87.4<span class="text-slate-400">%</span></div>
                <div class="w-full bg-slate-800 h-1.5 mt-3 rounded overflow-hidden">
                  <div class="bg-rose-500 h-full" style="width: 87.4%"></div>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- Top Visited Pages Table (Halaman Paling Sering Dikunjungi) -->
      <div class="bg-[#121614] border border-emerald-950/30 rounded-2xl p-6 shadow-xl space-y-4">
        <div class="flex items-center justify-between">
          <div>
            <h3 class="text-lg font-bold text-white flex items-center gap-2">
              <Activity class="w-5 h-5 text-emerald-400" />
              Halaman Website Paling Sering Dikunjungi
            </h3>
            <p class="text-xs text-slate-500">Log ranking halaman dengan jumlah pageviews terbanyak di platform.</p>
          </div>
        </div>

        <div class="overflow-x-auto">
          <table class="w-full text-left text-xs">
            <thead class="bg-[#090b0a] text-slate-400 uppercase font-bold text-[10px] tracking-wider border-b border-emerald-950/50">
              <tr>
                <th class="py-3 px-4">URL Halaman</th>
                <th class="py-3 px-4 text-right">Total Pageviews</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-emerald-950/30 text-slate-200">
              <tr v-if="topPages.length === 0">
                <td colspan="2" class="py-4 text-center text-slate-500 italic">Traffic akan otomatis tercatat saat pengunjung membuka halaman website.</td>
              </tr>
              <tr v-for="(pageItem, idx) in topPages" :key="idx" class="hover:bg-emerald-950/20 transition-colors">
                <td class="py-2.5 px-4 font-mono font-medium text-emerald-300">{{ pageItem.url }}</td>
                <td class="py-2.5 px-4 text-right font-bold text-white font-mono">{{ pageItem.views_count.toLocaleString('id-ID') }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <!-- Pos Pertumbuhan -->
      <div class="bg-[#0f3823] border border-emerald-800/50 rounded-2xl p-6 shadow-xl relative overflow-hidden">
        <div class="absolute inset-0 bg-gradient-to-r from-emerald-900/20 to-transparent pointer-events-none"></div>
        <div class="relative z-10">
          <div class="flex items-center justify-between">
            <div>
              <h3 class="text-lg font-bold text-white">Pos Pertumbuhan — {{ new Date().toLocaleString('id-ID', {month: 'long', year: 'numeric'}) }}</h3>
              <p class="text-xs text-emerald-400/80">REVENUE POOL · Distribusi insentif untuk tim riset dan kontributor eksternal berdasarkan performa</p>
            </div>
          </div>
          
          <div class="mt-6 bg-[#090b0a]/40 border border-emerald-800/40 rounded-xl p-5">
            <div class="flex items-center justify-between border-b border-emerald-800/40 pb-4 mb-4">
              <div>
                <div class="text-[10px] font-bold text-emerald-500 uppercase tracking-widest mb-1">Tim Avenir</div>
                <div class="admin-dashboard-financial-value text-[28px] sm:text-[32px] font-black text-white font-mono tabular-nums">Rp 0</div>
              </div>
              <div class="px-3 py-1 bg-emerald-500/20 text-emerald-400 border border-emerald-500/30 text-xs font-bold rounded-full">CURRENT POOL</div>
            </div>
            <div class="grid grid-cols-4 gap-4">
              <div>
                <div class="text-[10px] font-bold text-slate-400 uppercase tracking-widest mb-1">Views</div>
                <div class="text-lg font-bold text-white font-mono">34</div>
              </div>
              <div>
                <div class="text-[10px] font-bold text-slate-400 uppercase tracking-widest mb-1">Target Monthly</div>
                <div class="text-lg font-bold text-white font-mono">51</div>
              </div>
              <div>
                <div class="text-[10px] font-bold text-slate-400 uppercase tracking-widest mb-1">Qualified Research</div>
                <div class="text-lg font-bold text-white font-mono">37</div>
              </div>
              <div>
                <div class="text-[10px] font-bold text-slate-400 uppercase tracking-widest mb-1">Share</div>
                <div class="text-lg font-bold text-emerald-400 font-mono">100.0%</div>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- Top 10 Lists -->
      <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <!-- Top 10 Research -->
        <div class="bg-[#121614] border border-emerald-950/30 rounded-2xl p-4 sm:p-6 shadow-xl flex flex-col">
          <div>
            <h3 class="text-base sm:text-lg font-bold text-white">Top 10 Riset Paling Banyak Dilihat</h3>
            <p class="text-xs text-slate-500">RANKING · Berdasarkan unique views · Excluded Tim Avenir</p>
          </div>
          
          <div class="mt-6 space-y-3.5 sm:space-y-4 flex-1">
            <div v-if="filteredResearch.length === 0" class="text-sm text-slate-500">Belum ada data views.</div>
            <div v-for="(item, i) in filteredResearch" :key="item.id" class="flex items-center gap-3 sm:gap-4">
              <div class="w-6 h-6 rounded bg-[#090b0a] border border-emerald-950/50 flex items-center justify-center text-xs font-bold text-slate-400 shrink-0">{{ i + 1 }}</div>
              <div class="flex-1 min-w-0">
                <div class="flex items-center justify-between mb-1.5 gap-2">
                  <div class="flex items-center gap-2 min-w-0 flex-1">
                    <span class="text-xs sm:text-sm font-bold text-white truncate" :title="$formatEditorialTitle(item.title || item.ticker)">{{ $formatEditorialTitle(item.title || item.ticker) }}</span>
                    <span v-if="item.author_type" class="text-[10px] font-bold px-1.5 py-0.5 rounded bg-emerald-500/10 text-emerald-400 border border-emerald-500/20 shrink-0 truncate max-w-[110px]">{{ item.author_type }}</span>
                  </div>
                  <div class="text-xs sm:text-sm font-bold font-mono text-white shrink-0">{{ item.views_count.toLocaleString('id-ID') }} <span class="text-[10px] text-slate-500 font-normal sm:hidden">views</span></div>
                </div>
                <div class="w-full bg-[#090b0a] h-1.5 rounded overflow-hidden">
                  <div class="bg-emerald-500 h-full rounded transition-all duration-500" :style="{ width: ((item.views_count / maxResearchViews) * 100) + '%' }"></div>
                </div>
              </div>
              <div class="hidden sm:block w-16 text-right text-[10px] text-slate-500 font-semibold shrink-0">{{ item.views_count.toLocaleString('id-ID') }} views</div>
            </div>
          </div>
        </div>

        <!-- Top 10 Articles -->
        <div class="bg-[#121614] border border-emerald-950/30 rounded-2xl p-4 sm:p-6 shadow-xl flex flex-col">
          <div>
            <h3 class="text-base sm:text-lg font-bold text-white">Top 10 Artikel Paling Banyak Dilihat</h3>
            <p class="text-xs text-slate-500">RANKING · Berdasarkan unique views · Excluded Tim Avenir</p>
          </div>
          
          <div class="mt-6 space-y-3.5 sm:space-y-4 flex-1">
            <div v-if="topArticles.length === 0" class="text-sm text-slate-500">Belum ada data views.</div>
            <div v-for="(item, i) in topArticles" :key="item.id" class="flex items-center gap-3 sm:gap-4">
              <div class="w-6 h-6 rounded bg-[#090b0a] border border-emerald-950/50 flex items-center justify-center text-xs font-bold text-slate-400 shrink-0">{{ i + 1 }}</div>
              <div class="flex-1 min-w-0">
                <div class="flex items-center justify-between mb-1.5 gap-2">
                  <div class="flex items-center gap-2 min-w-0 flex-1">
                    <span class="text-xs sm:text-sm font-bold text-white truncate" :title="$formatEditorialTitle(item.title || item.ticker)">{{ $formatEditorialTitle(item.title || item.ticker) }}</span>
                    <span v-if="item.author_type" class="text-[10px] font-bold px-1.5 py-0.5 rounded bg-emerald-500/10 text-emerald-400 border border-emerald-500/20 shrink-0 truncate max-w-[110px]">{{ item.author_type }}</span>
                  </div>
                  <div class="text-xs sm:text-sm font-bold font-mono text-white shrink-0">{{ item.views_count.toLocaleString('id-ID') }} <span class="text-[10px] text-slate-500 font-normal sm:hidden">views</span></div>
                </div>
                <div class="w-full bg-[#090b0a] h-1.5 rounded overflow-hidden">
                  <div class="bg-emerald-500 h-full rounded transition-all duration-500" :style="{ width: ((item.views_count / maxArticleViews) * 100) + '%' }"></div>
                </div>
              </div>
              <div class="hidden sm:block w-16 text-right text-[10px] text-slate-500 font-semibold shrink-0">{{ item.views_count.toLocaleString('id-ID') }} views</div>
            </div>
          </div>
        </div>
      </div>

      <!-- Heatmap -->
      <div class="bg-[#121614] border border-emerald-950/30 rounded-2xl p-6 shadow-xl">
        <div>
          <h3 class="text-lg font-bold text-white">Heatmap Aktivitas — Hari × Jam</h3>
          <p class="text-xs text-slate-500">30 HARI · WIB · Excluded Tim Avenir</p>
        </div>
        
        <div class="mt-6 overflow-x-auto pb-4">
          <div class="min-w-[700px] flex gap-1">
            <!-- 0 to 23 for hours -->
            <div v-for="hour in 24" :key="hour" class="flex flex-col gap-1">
              <!-- MySQL DAYOFWEEK: 1=Sunday to 7=Saturday -->
              <div v-for="day in 7" :key="day" 
                class="w-4 h-4 rounded-sm border border-[#090b0a]" 
                :class="getHeatmapClass(day, hour - 1)"
              ></div>
            </div>
          </div>
          <div class="flex justify-between items-center mt-4">
            <div class="text-xs font-bold text-white">Minggu s.d. Sabtu <span class="text-slate-500 font-normal block">Hari</span></div>
            <div class="text-xs font-bold text-white">00:00 - 23:00 <span class="text-slate-500 font-normal block">Jam</span></div>
            <div class="text-xs font-bold text-white"><span class="w-3 h-3 inline-block rounded-sm bg-emerald-500 mr-1"></span> Tinggi <span class="w-3 h-3 inline-block rounded-sm bg-emerald-900 mx-1"></span> Rendah</div>
          </div>
        </div>
      </div>

      <!-- Engagement Score Widget -->
      <div class="bg-[#121614] border border-emerald-950/30 rounded-2xl p-6 shadow-xl">
         <div>
            <h3 class="text-lg font-bold text-white">Engagement Score</h3>
            <p class="text-xs text-slate-500">INTERACTION · Likes & Comments Accumulation</p>
         </div>
         
         <div class="mt-6 grid grid-cols-1 md:grid-cols-3 gap-4">
            <div class="p-4 bg-[#090b0a] border border-emerald-950/30 rounded-xl flex items-center justify-between transition hover:border-emerald-500/30">
              <div>
                <div class="text-[10px] font-bold text-slate-500 uppercase tracking-widest mb-1">Total Likes</div>
                <div class="admin-dashboard-summary-value text-[28px] sm:text-[32px] font-black text-emerald-500 font-mono tabular-nums">{{ totalLikes.toLocaleString('id-ID') }}</div>
              </div>
              <div class="w-10 h-10 rounded-full bg-emerald-500/10 border border-emerald-500/20 flex items-center justify-center">
                 <span class="text-emerald-500 text-sm">👍</span>
              </div>
            </div>
            <div class="p-4 bg-[#090b0a] border border-emerald-950/30 rounded-xl flex items-center justify-between transition hover:border-blue-500/30">
              <div>
                <div class="text-[10px] font-bold text-slate-500 uppercase tracking-widest mb-1">Total Comments</div>
                <div class="admin-dashboard-summary-value text-[28px] sm:text-[32px] font-black text-blue-500 font-mono tabular-nums">{{ totalComments.toLocaleString('id-ID') }}</div>
              </div>
              <div class="w-10 h-10 rounded-full bg-blue-500/10 border border-blue-500/20 flex items-center justify-center">
                 <span class="text-blue-500 text-sm">💬</span>
              </div>
            </div>
            <div class="p-4 bg-gradient-to-br from-[#0f3823] to-[#090b0a] border border-emerald-500/40 rounded-xl flex items-center justify-between shadow-[0_0_20px_rgba(16,185,129,0.15)]">
              <div>
                <div class="text-[10px] font-bold text-emerald-400 uppercase tracking-widest mb-1 flex items-center gap-1">
                  <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
                  Overall Score
                </div>
                <div class="admin-dashboard-summary-value text-3xl font-black text-white font-mono">{{ totalEngagement.toLocaleString('id-ID') }}</div>
              </div>
              <div class="w-12 h-12 rounded-full bg-emerald-500 flex items-center justify-center shadow-lg shadow-emerald-500/40 border-2 border-emerald-300/20">
                 <span class="text-white font-bold text-lg">⚡</span>
              </div>
            </div>
         </div>
      </div>

      <!-- Engagement & Subscription Status -->
      <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mt-6">
        <div class="bg-[#121614] border border-emerald-950/30 rounded-2xl p-6 shadow-xl space-y-6">
          <div>
            <h3 class="text-lg font-bold text-white">Subscriber Funnel</h3>
            <p class="text-xs text-slate-500">CONVERSION · Account → Trial → Subscribe</p>
          </div>

          <div class="space-y-3 mt-4">
            <div class="relative w-full bg-[#090b0a] h-10 rounded overflow-hidden flex items-center px-3 border border-emerald-950/20">
              <div class="absolute top-0 left-0 bottom-0 bg-emerald-900/40 border-r border-emerald-500/30" style="width: 100%"></div>
              <div class="relative z-10 flex justify-between w-full text-xs font-bold text-white">
                <span>Total Users</span>
                <span class="font-mono">{{ totalAccounts.toLocaleString('id-ID') }}</span>
              </div>
            </div>
            <div class="relative w-full bg-[#090b0a] h-10 rounded overflow-hidden flex items-center px-3 border border-emerald-950/20">
              <div class="absolute top-0 left-0 bottom-0 bg-emerald-700/40 border-r border-emerald-500/50" :style="{ width: totalAccounts > 0 ? ((activeSubscribers / totalAccounts) * 100).toFixed(1) + '%' : '0%' }"></div>
              <div class="relative z-10 flex justify-between w-full text-xs font-bold text-white">
                <span>Total Subscribers</span>
                <span class="font-mono">{{ activeSubscribers.toLocaleString('id-ID') }}</span>
              </div>
            </div>
          </div>

            <div class="grid grid-cols-2 gap-4 mt-6">
              <div class="p-4 bg-[#090b0a] border border-emerald-950/30 rounded-xl">
                <div class="text-[10px] font-bold text-slate-500 uppercase tracking-widest mb-1">Conversion Rate</div>
                <div class="admin-dashboard-financial-value text-[28px] sm:text-[32px] font-black text-white font-mono tabular-nums">{{ conversionRate }}<span class="text-slate-400">%</span></div>
              </div>
              <div class="p-4 bg-[#090b0a] border border-emerald-950/30 rounded-xl">
                <div class="text-[10px] font-bold text-slate-500 uppercase tracking-widest mb-1">MRR (30 Hari)</div>
                <div class="admin-dashboard-financial-value text-[28px] sm:text-[32px] font-black text-white font-mono tabular-nums">Rp {{ mrr.toLocaleString('id-ID') }}</div>
              </div>
            </div>
        </div>

        <div class="bg-[#121614] border border-emerald-950/30 rounded-2xl p-6 shadow-xl">
          <div>
            <h3 class="text-lg font-bold text-white">Status Subscription</h3>
            <p class="text-xs text-slate-500">DISTRIBUSI · Akun aktif vs expired/guest</p>
            <div class="mt-8 space-y-6">
              <div>
                <div class="flex justify-between text-xs font-bold text-white mb-2">
                  <span>Active Subs</span>
                  <span>{{ activeSubscribers }} <span class="text-slate-500 font-normal ml-1">{{ totalAccounts > 0 ? ((activeSubscribers / totalAccounts) * 100).toFixed(1) : 0 }}%</span></span>
                </div>
                <div class="w-full bg-[#090b0a] h-2 rounded-full overflow-hidden border border-emerald-950/20">
                  <div class="bg-emerald-500 h-full rounded-full" :style="{ width: (totalAccounts > 0 ? (activeSubscribers / totalAccounts) * 100 : 0) + '%' }"></div>
                </div>
              </div>
              <div>
                <div class="flex justify-between text-xs font-bold text-white mb-2">
                  <span>Trial Aktif</span>
                  <span>{{ activeTrials }} <span class="text-slate-500 font-normal ml-1">{{ totalAccounts > 0 ? ((activeTrials / totalAccounts) * 100).toFixed(1) : 0 }}%</span></span>
                </div>
                <div class="w-full bg-[#090b0a] h-2 rounded-full overflow-hidden border border-emerald-950/20">
                  <div class="bg-emerald-500 h-full rounded-full" :style="{ width: (totalAccounts > 0 ? (activeTrials / totalAccounts) * 100 : 0) + '%' }"></div>
                </div>
              </div>
              <div>
                <div class="flex justify-between text-xs font-bold text-white mb-2">
                  <span>Inactive/Guest</span>
                  <span>{{ Math.max(0, totalAccounts - activeSubscribers - activeTrials) }} <span class="text-slate-500 font-normal ml-1">{{ totalAccounts > 0 ? ((Math.max(0, totalAccounts - activeSubscribers - activeTrials) / totalAccounts) * 100).toFixed(1) : 0 }}%</span></span>
                </div>
                <div class="w-full bg-[#090b0a] h-2 rounded-full overflow-hidden border border-emerald-950/20">
                  <div class="bg-slate-700 h-full rounded-full" :style="{ width: (totalAccounts > 0 ? (Math.max(0, totalAccounts - activeSubscribers - activeTrials) / totalAccounts) * 100 : 0) + '%' }"></div>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- Top Authors -->
      <div class="bg-[#121614] border border-emerald-950/30 rounded-2xl p-6 shadow-xl">
        <div>
          <h3 class="text-lg font-bold text-white">Top Authors — Share of Views</h3>
          <p class="text-xs text-slate-500">LEADERBOARD · {{ new Date().toLocaleString('id-ID', {month: 'long', year: 'numeric'}) }} · % share dari total views bulan ini</p>
        </div>
          <div class="mt-8 space-y-4">
            <div v-if="topAuthors.length === 0" class="text-sm text-slate-500">Belum ada data views.</div>
            <div v-for="author in topAuthors" :key="author.author_display_name" class="flex items-center gap-4">
              <span class="text-xs font-bold text-white w-20 truncate" :title="author.author_display_name">{{ author.author_display_name || 'Tim Avenir' }}</span>
              <div class="flex-1 bg-[#090b0a] h-4 rounded-full overflow-hidden border border-emerald-950/20">
                <div class="bg-emerald-600 h-full" :style="{ width: ((author.views_count / totalAuthorViews) * 100) + '%' }"></div>
              </div>
              <span class="text-xs font-bold font-mono text-emerald-400 w-12 text-right">{{ ((author.views_count / totalAuthorViews) * 100).toFixed(1) }}%</span>
            </div>
          </div>
      </div>

      <!-- Quick Insights -->
      <div class="bg-[#0b291a] border border-[#0f3823] rounded-2xl p-6 shadow-xl">
        <div class="flex items-center justify-between border-b border-emerald-900/30 pb-4 mb-5">
          <div>
            <h3 class="text-lg font-bold text-white">Quick Insights</h3>
            <p class="text-xs text-emerald-400">SUMMARY · {{ new Date().toLocaleString('id-ID', {month: 'long', year: 'numeric'}) }}</p>
          </div>
        </div>
        <div class="grid grid-cols-2 md:grid-cols-5 gap-4">
          <div class="bg-[#090b0a]/20 border-l-2 border-emerald-400 p-4 rounded-lg">
            <div class="text-[10px] font-bold text-emerald-400 uppercase tracking-widest mb-2 font-mono">Total Accounts</div>
            <div class="admin-dashboard-summary-value text-[28px] sm:text-[32px] font-bold font-mono tabular-nums text-white">{{ totalAccounts.toLocaleString('id-ID') }}</div>
          </div>
          <div class="bg-[#090b0a]/20 border-l-2 border-amber-400 p-4 rounded-lg">
            <div class="text-[10px] font-bold text-amber-400 uppercase tracking-widest mb-2 font-mono">Active Mitra</div>
            <div class="admin-dashboard-summary-value text-[28px] sm:text-[32px] font-bold font-mono tabular-nums text-white">{{ totalMitra }}</div>
          </div>
          <div class="bg-[#090b0a]/20 border-l-2 border-emerald-400 p-4 rounded-lg">
            <div class="text-[10px] font-bold text-emerald-400 uppercase tracking-widest mb-2 font-mono">Full Access</div>
            <div class="admin-dashboard-summary-value text-[28px] sm:text-[32px] font-bold font-mono tabular-nums text-white">{{ activeSubscribers + activeTrials }} <span class="text-xs font-normal text-emerald-600">({{activeTrials}}T+{{activeSubscribers}}S)</span></div>
          </div>
          <div class="bg-[#090b0a]/20 border-l-2 border-emerald-400 p-4 rounded-lg">
            <div class="text-[10px] font-bold text-emerald-400 uppercase tracking-widest mb-2 font-mono">Research Views</div>
            <div class="admin-dashboard-summary-value text-[28px] sm:text-[32px] font-bold font-mono tabular-nums text-white">{{ totalViews.toLocaleString('id-ID') }}</div>
          </div>
          <div class="bg-[#090b0a]/20 border-l-2 border-emerald-400 p-4 rounded-lg">
            <div class="text-[10px] font-bold text-emerald-400 uppercase tracking-widest mb-2 font-mono">Engagement</div>
            <div class="admin-dashboard-summary-value text-[28px] sm:text-[32px] font-bold font-mono tabular-nums text-white">{{ totalEngagement.toLocaleString('id-ID') }}</div>
          </div>
        </div>
      </div>

      <!-- Proposal Ads: Audiens GA4, Search Console & Performa Iklan -->
      <ProposalAdsAnalyticsSection
        :initial-audience="google_audience"
        :initial-search-console="google_search_console"
        :initial-ad-performance="ad_performance"
      />

    </div>
  </AdminLayout>
</template>

<style scoped>
@media (max-width: 767px) {
  #admin-dashboard > div:first-child h2 {
    font-size: 24px !important;
  }

  #admin-dashboard h3 {
    font-size: 18px !important;
  }

  #admin-dashboard .admin-stat-grid h3,
  #admin-dashboard .admin-dashboard-summary-value {
    font-size: 15px !important;
  }

  #admin-dashboard .admin-dashboard-financial-value {
    font-size: 18px !important;
  }

  #admin-dashboard .admin-stat-grid > div > div:first-child {
    font-size: 12px !important;
  }

  #admin-dashboard .admin-dashboard-description {
    font-size: 10.5px !important;
  }

  #admin-dashboard .admin-dashboard-filter-label,
  #admin-dashboard .admin-dashboard-filter {
    font-size: 9px !important;
  }

  #admin-dashboard table,
  #admin-dashboard table td {
    font-size: 9px !important;
  }

  #admin-dashboard table th {
    font-size: 8px !important;
  }
}
</style>
