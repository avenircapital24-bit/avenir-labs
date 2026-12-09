  <script setup>
import { computed, ref, onMounted, onUnmounted } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import AppLoader from '@/Components/AppLoader.vue';
import IhsgChart from './Partials/IhsgChart.vue';
import DeskBriefHeatmap from './Partials/DeskBriefHeatmap.vue';
import DeskBriefPanel4 from './Partials/DeskBriefPanel4.vue';
import DeskBriefPanel5 from './Partials/DeskBriefPanel5.vue';
import DeskBriefPanel6 from './Partials/DeskBriefPanel6.vue';
import DeskBriefPanel7 from './Partials/DeskBriefPanel7.vue';
import DeskBriefCalendar from './Partials/DeskBriefCalendar.vue';
import DeskBriefPanel9 from './Partials/DeskBriefPanel9.vue';
import DeskBriefTopMovers from './Partials/DeskBriefTopMovers.vue';


const props = defineProps({
  date:        { type: String, default: null },
  isPreview:   { type: Boolean, default: false },
  deskBrief:   { type: Object, default: null },
  snapshots:   { type: Array,  default: () => [] },
  topMovers:   { type: Object, default: () => ({ gainers: [], losers: [] }) },
  mostTraded:  { type: Array,  default: () => [] },
  apiStatus:   { type: Object, default: null },
  sectorBias:  { type: Array, default: () => [] },
  riskAlerts:  { type: Array,  default: () => [] },
  smartMoney:  { type: Object, default: null },
  internals:   { type: Object, default: null },
  events:      { type: Array,  default: () => [] },
  macroCards:  { type: Array,  default: () => [] },
  delta:       { type: Object, default: () => ({}) },
  todayStance: { type: Object, default: null },
  yesterdayStance: { type: Object, default: null },
  periodConclusion: { type: String, default: null },
  historicalScores: { type: Array, default: () => [] },
  ihsgHistory: { type: Array, default: () => [] },
  ffd:         { type: Object, default: null },
  conf:        { type: Object, default: null },
  rrgSector:   { type: Object, default: null },
  rrgStocks:   { type: Object, default: null },
  sectorStocks: { type: Object, default: () => ({}) },
  macroHistory: { type: Object, default: () => ({}) },
  macroCycle: { type: Object, default: null },
  fearGreed: { type: Object, default: null },
  riskData: { type: Object, default: () => ({}) },
  processingStatus: { type: Object, default: () => ({ is_processing: false }) },
  bare: { type: Boolean, default: false },
});

// ──────────────────────────────────────────────
// Mock / fallback data (dipakai jika belum ada DeskBrief record published di DB)
// ──────────────────────────────────────────────
const mockData = {
  date: '27 Jul 2026',
  lastUpdate: '27 Jul 2026 17:00 WIB',
  marketStance: {
    label: 'DEFENSIVE NEUTRAL',
    score: 50,
    prevScore: 78.5,
    prevDate: '21 Jul 2026',
    view: 'Defensive Neutral',
    horizon: '1-4 weeks',
  },
  headline: 'Rebound taktis mereda, Sector Rotation dan Flow jadi penyeret utama.',
  subHeadline: 'Pasar bergerak dari kondisi stress akhir Juni (trough 30 Jun, skor 20,3) menuju puncak rebound 21 Juli (skor 78,5), didorong oleh Sector Rotation dan Flow yang sempat pulih. Namun momentum itu mereda — skor regime turun kembali ke 50,3 pada 27 Juli karena rotasi sektoral melambat (46) dan aliran dana asing kembali tertekan (36). Price Trend dan Liquidity masih bertahan di area positif.',
  macroCards: [
    { key: 'growth', title: 'Growth (Indonesia)', status: 'Solid', value: '+5.61%', desc: 'GDP Q1 2026 YoY (BPS)', icon: '📈', warn: false },
    { key: 'inflation', title: 'Inflation (Indonesia)', status: 'Naik', value: '3.34%', desc: 'IHK Jun 2026 YoY (BI)', icon: '📊', warn: false },
    { key: 'm2', title: 'Liquidity (M2)', status: 'Ekspansif', value: '+10.8%', desc: 'M2 growth May 2026 YoY (BI)', icon: '💧', warn: true, warnTitle: 'Ada gap data di histori' },
    { key: 'fxflow', title: 'FX & Flow', status: 'Terjaga', value: '$145.6B', desc: 'Cadangan Devisa Jun 2026 · Portfolio inflow +$0.70M (30d)', icon: '💵', warn: true, warnTitle: 'Ada gap data di histori' },
  ],
  regimeText: 'Pasar bergerak dari kondisi stress akhir Juni menuju rebound taktis pertengahan-akhir Juli yang sempat mencapai puncak 78,5 pada 21 Juli. Namun momentum itu tidak bertahan — skor turun kembali ke 50,3 pada 27 Juli, didorong oleh Sector Rotation dan Flow yang melemah tajam, sementara Price Trend dan Vol/Liquidity masih relatif solid. Regime saat ini: Defensive Neutral.',
  drivers: [
    { rank: 1, title: 'US Rates & Dollar Direction',   impact: 'High',   dots: 3, category: 'Macro / Rate',   explanation: 'Yield & USD escalation.' },
    { rank: 2, title: 'Global Growth & China Demand', impact: 'High',   dots: 3, category: 'Flow',           explanation: 'Permintaan global & China.' },
    { rank: 3, title: 'Indonesia Earnings Outlook',     impact: 'Medium', dots: 2, category: 'Earnings',       explanation: 'Proyeksi laba emiten domestik.' },
    { rank: 4, title: 'Liquidity & Foreign Flows',     impact: 'Medium', dots: 2, category: 'Flow',           explanation: 'Aliran dana asing & likuiditas.' },
    { rank: 5, title: 'Commodity Prices',              impact: 'Low',    dots: 1, category: 'Commodity',      explanation: 'Pergerakan harga komoditas.' },
    { rank: 6, title: 'Domestic Politics & Policy',    impact: 'Low',    dots: 1, category: 'Policy',         explanation: 'Stabilitas politik & kebijakan domestik.' },
  ],
  sectors: [
    { name: 'Financials',             change: 0.33, color: '#16a34a' },
    { name: 'Basic Materials',        change: -0.52, color: '#f87171' },
    { name: 'Energy',                 change: -0.25, color: '#fca5a5' },
    { name: 'Infrastructure',         change: -1.40, color: '#ef4444' },
    { name: 'Consumer Non-Cyclicals', change: -0.50, color: '#f87171' },
  ],
  catalysts: [
    { date: '27 Jul', event: 'US Durable Goods Orders',       impact: 'Medium', region: 'US', isPast: false },
    { date: '30 Jul', event: 'Indonesia Inflation Jul',         impact: 'High',   region: 'ID', isPast: false },
    { date: '1 Aug',  event: 'China Caixin Manufacturing PMI', impact: 'Medium', region: 'CN', isPast: false },
    { date: '3 Aug',  event: 'Indonesia FX Reserves Jul',      impact: 'Low',    region: 'ID', isPast: false },
    { date: '8 Aug',  event: 'BI Board of Governors Meeting',  impact: 'High',   region: 'ID', isPast: false },
  ],
  risks: [
    { risk: 'US Policy / Rates Shock',       level: 'High'   },
    { risk: 'Global Recession Risk',        level: 'Medium' },
    { risk: 'Geopolitical Tension',         level: 'High'   },
    { risk: 'China Growth Slowdown',        level: 'Medium' },
    { risk: 'Commodity Price Shock',        level: 'Medium' },
    { risk: 'IDR Volatility',              level: 'Low'    },
  ],
  riskIndex: 55,
  smartMoney: {
    cumulativeNet: '+28.4 Tn',
    cumulativeVs: '+12.6 Tn',
    costBasis: '6,812',
    priceVsCost: '+5.9%',
  },
  internals: {
    advances: 314,
    declines: 358,
    unchanged: 287,
    above200dma: '58%',
    newHighs: 12,
    newLows: 9,
  },
  analyst: {
    quote: 'Pasar bergerak dari kondisi stress akhir Juni menuju rebound taktis pertengahan-akhir Juli yang sempat mencapai puncak 78,5 pada 21 Juli. Namun momentum itu tidak bertahan — skor turun kembali ke 50,3 pada 27 Juli, didorong oleh Sector Rotation dan Flow yang melemah tajam.',
    author: 'Riset Avenir Research',
    role: 'Head of Market Intelligence · auto',
    topPicks: ['BBCA', 'TLKM', 'UNVR', 'AMMN', 'PGAS'],
  },
};

// ──────────────────────────────────────────────
// State / Reactive
// ──────────────────────────────────────────────
const brief = computed(() => {
  const data = props.deskBrief || mockData;
  return {
    ...data,
    marketStance: (data && data.market_stance && data.market_stance.score !== undefined) 
      ? data.market_stance 
      : (props.todayStance ? {
          score: props.todayStance.score,
          label: props.todayStance.label,
          view: 'Constructive',
          horizon: '1-4 weeks',
        } : mockData.marketStance),
    drivers: (data && data.drivers && data.drivers.length) ? data.drivers : mockData.drivers,
    lastUpdate: data.updated_at 
        ? new Date(data.updated_at).toLocaleDateString('id-ID', { day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' }).replace('.', ':') + ' WIB' 
        : (props.date ? new Date(props.date).toLocaleDateString('id-ID', { day: '2-digit', month: 'short', year: 'numeric' }) + ' 17:00 WIB' : mockData.lastUpdate),
    headline: data.title || mockData.headline,
    subHeadline: data.market_read || props.periodConclusion || data.so_what || mockData.subHeadline,
    regimeText: data.so_what || mockData.regimeText,
    macroCards: props.macroCards?.length ? props.macroCards.map(mc => {
      const rawKey = String(mc.key || mc.title || '').toLowerCase();
      let key = 'growth';
      if (rawKey.includes('growth')) key = 'growth';
      else if (rawKey.includes('inf')) key = 'inflation';
      else if (rawKey.includes('m2') || rawKey.includes('liq')) key = 'm2';
      else if (rawKey.includes('fx') || rawKey.includes('flow')) key = 'fxflow';

      return {
        key: key,
        title: mc.title || 'MACRO',
        status: mc.status || (mc.change_abs > 0 ? 'Rising' : (mc.change_abs < 0 ? 'Cooling' : 'Stable')),
        value: mc.value || '—',
        desc: mc.desc || mc.source || '',
        icon: mc.icon || '📊',
        warn: mc.warn !== undefined ? mc.warn : (key === 'm2' || key === 'fxflow'),
        warnTitle: mc.warnTitle || 'Ada gap data di histori'
      };
    }) : mockData.macroCards,
    sectors: props.sectorBias?.length ? props.sectorBias.map(sb => ({
      name: sb.sector,
      change: Number(sb.return_1d),
    })) : mockData.sectors,
    sectorBiases: props.sectorBias?.length ? props.sectorBias : [],
    catalysts: props.events?.length ? props.events : mockData.catalysts,
    risks: props.riskAlerts?.length ? props.riskAlerts.map(r => ({
      risk: r.risk_type,
      level: r.severity,
    })) : mockData.risks,
    smartMoney: props.smartMoney ? {
      cumulativeNet: props.smartMoney.cumulative_net,
      cumulativeVs: props.smartMoney.cumulative_vs,
      costBasis: props.smartMoney.cost_basis,
      priceVsCost: props.smartMoney.price_vs_cost,
    } : mockData.smartMoney,
    internals: props.internals || mockData.internals,
    analyst: {
      quote: data.what_to_do || mockData.analyst.quote,
      author: data.analyst_id ? 'Analyst' : mockData.analyst.author,
      role: 'Research',
      topPicks: (data.radar_stocks && data.radar_stocks.length > 0) ? data.radar_stocks.map(r => r.ticker) : mockData.analyst.topPicks,
    }
  };
});
const catalystTab  = ref('upcoming');   // 'upcoming' | 'past'
const smPeriod     = ref('6M');         // '6M' | '1Y' | '3Y'
const hoveredSector = ref(null);
const tooltipPos   = ref({ x: 0, y: 0 });
const animatedScore = ref(0);
const shared       = ref(false);

const regimeComponents = computed(() => {
  const ts = props.todayStance;
  if (!ts) return [
    { name: 'Price Trend', score: 50 },
    { name: 'Breadth', score: 50 },
    { name: 'Flow', score: 50 },
    { name: 'Rotasi', score: 50 },
    { name: 'Vol/Liq', score: 50 },
  ];
  return [
    { name: 'Price Trend', score: ts.momentum_score },
    { name: 'Breadth', score: ts.breadth_score },
    { name: 'Flow', score: ts.foreign_score },
    { name: 'Rotasi', score: ts.sector_score },
    { name: 'Vol/Liq', score: ts.rupiah_score },
  ];
});

const positiveComponentsCount = computed(() => {
  return regimeComponents.value.filter(c => c.score >= 50).length;
});

const showCalendarModal = ref(false);
const showRegimeModal = ref(false);

// ──────────────────────────────────────────────
// Macro Modal State & Dataset
// ──────────────────────────────────────────────
const isMacroModalOpen = ref(false);
const activeMetric = ref('growth');
const activeRange = ref('5y');
const tipVisible = ref(false);
const tipContent = ref('');
const tipStyle = ref({ display: 'none', left: '0%', top: '0%' });

const MACRO_DUMMY = {
  growth: {
    '10y': [{"l":"Q2'16","v":6.4},{"l":"Q3'16","v":6.13},{"l":"Q4'16","v":6.15},{"l":"Q1'17","v":5.09},{"l":"Q2'17","v":5.02},{"l":"Q3'17","v":5.27},{"l":"Q4'17","v":5.27},{"l":"Q1'18","v":5.74},{"l":"Q2'18","v":5.8},{"l":"Q3'18","v":6.25},{"l":"Q4'18","v":6.03},{"l":"Q1'19","v":6.6},{"l":"Q2'19","v":6.53},{"l":"Q3'19","v":6.18},{"l":"Q4'19","v":5.96},{"l":"Q1'20","v":5.87},{"l":"Q2'20","v":5.89},{"l":"Q3'20","v":6.0},{"l":"Q4'20","v":5.96},{"l":"Q1'21","v":5.93},{"l":"Q2'21","v":6.29},{"l":"Q3'21","v":6.54},{"l":"Q4'21","v":6.63},{"l":"Q1'22","v":5.81},{"l":"Q2'22","v":5.9},{"l":"Q3'22","v":5.93},{"l":"Q4'22","v":5.62},{"l":"Q1'23","v":5.13},{"l":"Q2'23","v":4.97},{"l":"Q3'23","v":4.75},{"l":"Q4'23","v":5.16},{"l":"Q1'24","v":5.55},{"l":"Q2'24","v":5.2},{"l":"Q3'24","v":5.05},{"l":"Q4'24","v":5.07},{"l":"Q1'25","v":5.49},{"l":"Q2'25","v":5.66},{"l":"Q3'25","v":5.34},{"l":"Q4'25","v":5.22},{"l":"Q1'26","v":5.61}],
    '5y': [{"l":"Q2'21","v":6.29},{"l":"Q3'21","v":6.54},{"l":"Q4'21","v":6.63},{"l":"Q1'22","v":5.81},{"l":"Q2'22","v":5.9},{"l":"Q3'22","v":5.93},{"l":"Q4'22","v":5.62},{"l":"Q1'23","v":5.13},{"l":"Q2'23","v":4.97},{"l":"Q3'23","v":4.75},{"l":"Q4'23","v":5.16},{"l":"Q1'24","v":5.55},{"l":"Q2'24","v":5.2},{"l":"Q3'24","v":5.05},{"l":"Q4'24","v":5.07},{"l":"Q1'25","v":5.49},{"l":"Q2'25","v":5.66},{"l":"Q3'25","v":5.34},{"l":"Q4'25","v":5.22},{"l":"Q1'26","v":5.61}]
  },
  inflation: {
    '10y': [{"l":"07/16","v":5.15},{"l":"08/16","v":5.45},{"l":"09/16","v":5.25},{"l":"10/16","v":5.28},{"l":"11/16","v":5.49},{"l":"12/16","v":5.31},{"l":"01/17","v":4.97},{"l":"02/17","v":4.9},{"l":"03/17","v":4.71},{"l":"04/17","v":4.85},{"l":"05/17","v":4.54},{"l":"06/17","v":3.41},{"l":"07/17","v":3.27},{"l":"08/17","v":3.59},{"l":"09/17","v":2.98},{"l":"10/17","v":2.66},{"l":"11/17","v":2.96},{"l":"12/17","v":3.24},{"l":"01/18","v":3.18},{"l":"02/18","v":2.65},{"l":"03/18","v":3.33},{"l":"04/18","v":4.16},{"l":"05/18","v":4.98},{"l":"06/18","v":4.8},{"l":"07/18","v":5.13},{"l":"08/18","v":5.39},{"l":"09/18","v":5.27},{"l":"10/18","v":5.98},{"l":"11/18","v":6.02},{"l":"12/18","v":5.28},{"l":"01/19","v":5.37},{"l":"02/19","v":5.96},{"l":"03/19","v":6.4},{"l":"04/19","v":6.09},{"l":"05/19","v":6.33},{"l":"06/19","v":5.89},{"l":"07/19","v":5.44},{"l":"08/19","v":6.16},{"l":"09/19","v":6.3},{"l":"10/19","v":6.35},{"l":"11/19","v":6.59},{"l":"12/19","v":6.77},{"l":"01/20","v":6.95},{"l":"02/20","v":7.73},{"l":"03/20","v":7.62},{"l":"04/20","v":7.57},{"l":"05/20","v":7.2},{"l":"06/20","v":7.4},{"l":"07/20","v":7.52},{"l":"08/20","v":7.92},{"l":"09/20","v":8.09},{"l":"10/20","v":7.87},{"l":"11/20","v":7.75},{"l":"12/20","v":7.91},{"l":"01/21","v":8.07},{"l":"02/21","v":7.56},{"l":"03/21","v":6.96},{"l":"04/21","v":7.81},{"l":"05/21","v":7.44},{"l":"06/21","v":7.73},{"l":"07/21","v":6.94},{"l":"08/21","v":5.65},{"l":"09/21","v":6.14},{"l":"10/21","v":6.39},{"l":"11/21","v":6.52},{"l":"12/21","v":6.98},{"l":"01/22","v":6.4},{"l":"02/22","v":6.58},{"l":"03/22","v":6.16},{"l":"04/22","v":6.58},{"l":"05/22","v":6.77},{"l":"06/22","v":6.44},{"l":"07/22","v":6.08},{"l":"08/22","v":6.64},{"l":"09/22","v":6.66},{"l":"10/22","v":7.2},{"l":"11/22","v":6.99},{"l":"12/22","v":5.99},{"l":"01/23","v":5.82},{"l":"02/23","v":5.29},{"l":"03/23","v":5.54},{"l":"04/23","v":5.69},{"l":"05/23","v":5.03},{"l":"06/23","v":4.51},{"l":"07/23","v":4.69},{"l":"08/23","v":4.06},{"l":"09/23","v":3.34},{"l":"10/23","v":3.64},{"l":"11/23","v":2.51},{"l":"12/23","v":2.57},{"l":"01/24","v":3.16},{"l":"02/24","v":3.36},{"l":"03/24","v":3.5},{"l":"04/24","v":2.93},{"l":"05/24","v":3.23},{"l":"06/24","v":2.51},{"l":"07/24","v":2.99},{"l":"08/24","v":2.64},{"l":"09/24","v":2.37},{"l":"10/24","v":2.48},{"l":"11/24","v":2.89},{"l":"12/24","v":2.44},{"l":"01/25","v":2.58},{"l":"02/25","v":2.62},{"l":"03/25","v":3.56},{"l":"04/25","v":3.96},{"l":"05/25","v":4.58},{"l":"06/25","v":5.42},{"l":"07/25","v":5.52},{"l":"08/25","v":5.14},{"l":"09/25","v":5.35},{"l":"10/25","v":5.09},{"l":"11/25","v":5.43},{"l":"12/25","v":5.67},{"l":"01/26","v":5.46},{"l":"02/26","v":5.37},{"l":"03/26","v":5.13},{"l":"04/26","v":3.51},{"l":"05/26","v":3.58},{"l":"06/26","v":3.34}],
    '5y': [{"l":"07/21","v":6.94},{"l":"08/21","v":5.65},{"l":"09/21","v":6.14},{"l":"10/21","v":6.39},{"l":"11/21","v":6.52},{"l":"12/21","v":6.98},{"l":"01/22","v":6.4},{"l":"02/22","v":6.58},{"l":"03/22","v":6.16},{"l":"04/22","v":6.58},{"l":"05/22","v":6.77},{"l":"06/22","v":6.44},{"l":"07/22","v":6.08},{"l":"08/22","v":6.64},{"l":"09/22","v":6.66},{"l":"10/22","v":7.2},{"l":"11/22","v":6.99},{"l":"12/22","v":5.99},{"l":"01/23","v":5.82},{"l":"02/23","v":5.29},{"l":"03/23","v":5.54},{"l":"04/23","v":5.69},{"l":"05/23","v":5.03},{"l":"06/23","v":4.51},{"l":"07/23","v":4.69},{"l":"08/23","v":4.06},{"l":"09/23","v":3.34},{"l":"10/23","v":3.64},{"l":"11/23","v":2.51},{"l":"12/23","v":2.57},{"l":"01/24","v":3.16},{"l":"02/24","v":3.36},{"l":"03/24","v":3.5},{"l":"04/24","v":2.93},{"l":"05/24","v":3.23},{"l":"06/24","v":2.51},{"l":"07/24","v":2.99},{"l":"08/24","v":2.64},{"l":"09/24","v":2.37},{"l":"10/24","v":2.48},{"l":"11/24","v":2.89},{"l":"12/24","v":2.44},{"l":"01/25","v":2.58},{"l":"02/25","v":2.62},{"l":"03/25","v":3.56},{"l":"04/25","v":3.96},{"l":"05/25","v":4.58},{"l":"06/25","v":5.42},{"l":"07/25","v":5.52},{"l":"08/25","v":5.14},{"l":"09/25","v":5.35},{"l":"10/25","v":5.09},{"l":"11/25","v":5.43},{"l":"12/25","v":5.67},{"l":"01/26","v":5.46},{"l":"02/26","v":5.37},{"l":"03/26","v":5.13},{"l":"04/26","v":3.51},{"l":"05/26","v":3.58},{"l":"06/26","v":3.34}]
  },
  m2: {
    '10y': [{"l":"06/16","v":2.92},{"l":"07/16","v":2.41},{"l":"08/16","v":2.57},{"l":"09/16","v":2.9},{"l":"10/16","v":2.18},{"l":"11/16","v":2.27},{"l":"12/16","v":2.03},{"l":"01/17","v":2},{"l":"02/17","v":2.51},{"l":"03/17","v":3.13},{"l":"04/17","v":3.21},{"l":"05/17","v":4.28},{"l":"06/17","v":5.01},{"l":"07/17","v":5.01},{"l":"08/17","v":5.51},{"l":"09/17","v":4.52},{"l":"10/17","v":4.12},{"l":"11/17","v":5.03},{"l":"12/17","v":5.25},{"l":"01/18","v":4.24},{"l":"02/18","v":4.89},{"l":"03/18","v":5.55},{"l":"04/18","v":5.87},{"l":"05/18","v":6.19},{"l":"06/18","v":5.4},{"l":"07/18","v":5.05},{"l":"08/18","v":4.82},{"l":"09/18","v":4.94},{"l":"10/18","v":4.34},{"l":"11/18","v":5.13},{"l":"12/18","v":5.12},{"l":"01/19","v":5.23},{"l":"02/19","v":6.22},{"l":"03/19","v":5.21},{"l":"04/19","v":5.23},{"l":"05/19","v":5.66},{"l":"06/19","v":5.53},{"l":"07/19","v":6.09},{"l":"08/19","v":6.62},{"l":"09/19","v":7.33},{"l":"10/19","v":7.28},{"l":"11/19","v":7.05},{"l":"12/19","v":7.03},{"l":"01/20","v":7.78},{"l":"02/20","v":8.1},{"l":"03/20","v":8.19},{"l":"04/20","v":7.14},{"l":"05/20","v":7.6},{"l":"06/20","v":7.75},{"l":"07/20","v":8.33},{"l":"08/20","v":8.4},{"l":"09/20","v":8.33},{"l":"10/20","v":8.59},{"l":"11/20","v":8.54},{"l":"12/20","v":8.48},{"l":"01/21","v":9.01},{"l":"02/21","v":8.82},{"l":"03/21","v":8.89},{"l":"04/21","v":9.12},{"l":"05/21","v":10.06},{"l":"06/21","v":9.97},{"l":"07/21","v":10.48},{"l":"08/21","v":10.99},{"l":"09/21","v":11.33},{"l":"10/21","v":10.99},{"l":"11/21","v":10.88},{"l":"12/21","v":10.73},{"l":"01/22","v":10.31},{"l":"02/22","v":9.98},{"l":"03/22","v":9.63},{"l":"04/22","v":9.42},{"l":"05/22","v":9.19},{"l":"06/22","v":9.9},{"l":"07/22","v":9.91},{"l":"08/22","v":9.68},{"l":"09/22","v":8.59},{"l":"10/22","v":8.34},{"l":"11/22","v":8.24},{"l":"12/22","v":7.72},{"l":"01/23","v":7.9},{"l":"02/23","v":7.88},{"l":"03/23","v":7.21},{"l":"04/23","v":6.77},{"l":"05/23","v":6.75},{"l":"06/23","v":6.41},{"l":"07/23","v":6.06},{"l":"08/23","v":6.62},{"l":"09/23","v":5.89},{"l":"10/23","v":5.51},{"l":"11/23","v":5.6},{"l":"12/23","v":5.07},{"l":"01/24","v":3.62},{"l":"02/24","v":3.87},{"l":"03/24","v":3.99},{"l":"04/24","v":4.29},{"l":"05/24","v":3.66},{"l":"06/24","v":3.19},{"l":"07/24","v":4.14},{"l":"08/24","v":4.7},{"l":"09/24","v":5.4},{"l":"10/24","v":5.39},{"l":"11/24","v":5.58},{"l":"12/24","v":5.13},{"l":"01/25","v":5.28},{"l":"02/25","v":5.55},{"l":"03/25","v":4.81},{"l":"04/25","v":4.92},{"l":"05/25","v":5.51},{"l":"06/25","v":5.54},{"l":"07/25","v":6.97},{"l":"08/25","v":7.59},{"l":"09/25","v":8.03},{"l":"10/25","v":8.22},{"l":"11/25","v":7.93},{"l":"12/25","v":8.87},{"l":"01/26","v":9.54},{"l":"02/26","v":9.95},{"l":"03/26","v":9.76},{"l":"04/26","v":10.1},{"l":"05/26","v":10.8}],
    '5y': [{"l":"06/21","v":9.97},{"l":"07/21","v":10.48},{"l":"08/21","v":10.99},{"l":"09/21","v":11.33},{"l":"10/21","v":10.99},{"l":"11/21","v":10.88},{"l":"12/21","v":10.73},{"l":"01/22","v":10.31},{"l":"02/22","v":9.98},{"l":"03/22","v":9.63},{"l":"04/22","v":9.42},{"l":"05/22","v":9.19},{"l":"06/22","v":9.9},{"l":"07/22","v":9.91},{"l":"08/22","v":9.68},{"l":"09/22","v":8.59},{"l":"10/22","v":8.34},{"l":"11/22","v":8.24},{"l":"12/22","v":7.72},{"l":"01/23","v":7.9},{"l":"02/23","v":7.88},{"l":"03/23","v":7.21},{"l":"04/23","v":6.77},{"l":"05/23","v":6.75},{"l":"06/23","v":6.41},{"l":"07/23","v":6.06},{"l":"08/23","v":6.62},{"l":"09/23","v":5.89},{"l":"10/23","v":5.51},{"l":"11/23","v":5.6},{"l":"12/23","v":5.07},{"l":"01/24","v":3.62},{"l":"02/24","v":3.87},{"l":"03/24","v":3.99},{"l":"04/24","v":4.29},{"l":"05/24","v":3.66},{"l":"06/24","v":3.19},{"l":"07/24","v":4.14},{"l":"08/24","v":4.7},{"l":"09/24","v":5.4},{"l":"10/24","v":5.39},{"l":"11/24","v":5.58},{"l":"12/24","v":5.13},{"l":"01/25","v":5.28},{"l":"02/25","v":5.55},{"l":"03/25","v":4.81},{"l":"04/25","v":4.92},{"l":"05/25","v":5.51},{"l":"06/25","v":5.54},{"l":"07/25","v":6.97},{"l":"08/25","v":7.59},{"l":"09/25","v":8.03},{"l":"10/25","v":8.22},{"l":"11/25","v":7.93},{"l":"12/25","v":8.87},{"l":"01/26","v":9.54},{"l":"02/26","v":9.95},{"l":"03/26","v":9.76},{"l":"04/26","v":10.1},{"l":"05/26","v":10.8}]
  },
  fxflow: {
    '10y': [{"l":"07/16","v":119.81},{"l":"08/16","v":120.3},{"l":"09/16","v":120.8},{"l":"10/16","v":122.07},{"l":"11/16","v":116.63},{"l":"12/16","v":116.4},{"l":"01/17","v":117.76},{"l":"02/17","v":124.16},{"l":"03/17","v":126.96},{"l":"04/17","v":126.59},{"l":"05/17","v":122.78},{"l":"06/17","v":116.27},{"l":"07/17","v":122.54},{"l":"08/17","v":127.03},{"l":"09/17","v":125.33},{"l":"10/17","v":121.96},{"l":"11/17","v":123.74},{"l":"12/17","v":118.94},{"l":"01/18","v":117.76},{"l":"02/18","v":115.36},{"l":"03/18","v":117.81},{"l":"04/18","v":125.82},{"l":"05/18","v":122.43},{"l":"06/18","v":123.53},{"l":"07/18","v":123.31},{"l":"08/18","v":126.16},{"l":"09/18","v":128.74},{"l":"10/18","v":132.31},{"l":"11/18","v":132.84},{"l":"12/18","v":139.83},{"l":"01/19","v":138.55},{"l":"02/19","v":138.65},{"l":"03/19","v":129.89},{"l":"04/19","v":131.52},{"l":"05/19","v":137.08},{"l":"06/19","v":133.52},{"l":"07/19","v":135.16},{"l":"08/19","v":136.76},{"l":"09/19","v":131.48},{"l":"10/19","v":132.28},{"l":"11/19","v":131.87},{"l":"12/19","v":131.93},{"l":"01/20","v":127.08},{"l":"02/20","v":128.45},{"l":"03/20","v":132.63},{"l":"04/20","v":130.13},{"l":"05/20","v":125.6},{"l":"06/20","v":123.45},{"l":"07/20","v":124.7},{"l":"08/20","v":125.98},{"l":"09/20","v":125.53},{"l":"10/20","v":126.53},{"l":"11/20","v":127.29},{"l":"12/20","v":128.25},{"l":"01/21","v":122.62},{"l":"02/21","v":126.2},{"l":"03/21","v":124.58},{"l":"04/21","v":124.05},{"l":"05/21","v":124.16},{"l":"06/21","v":120.87},{"l":"07/21","v":124.36},{"l":"08/21","v":127.01},{"l":"09/21","v":126.47},{"l":"10/21","v":120.64},{"l":"11/21","v":118.56},{"l":"12/21","v":117.2},{"l":"01/22","v":118.08},{"l":"02/22","v":117.52},{"l":"03/22","v":112.19},{"l":"04/22","v":115.86},{"l":"05/22","v":120.97},{"l":"06/22","v":119.52},{"l":"07/22","v":115.68},{"l":"08/22","v":115.27},{"l":"09/22","v":117.61},{"l":"10/22","v":121.3},{"l":"11/22","v":125.62},{"l":"12/22","v":123.23},{"l":"01/23","v":125.79},{"l":"02/23","v":127.57},{"l":"03/23","v":133.15},{"l":"04/23","v":134.44},{"l":"05/23","v":134.06},{"l":"06/23","v":134.96},{"l":"07/23","v":140.68},{"l":"08/23","v":143.65},{"l":"09/23","v":142.54},{"l":"10/23","v":142.53},{"l":"11/23","v":140.02},{"l":"12/23","v":139.0},{"l":"01/24","v":137.89},{"l":"02/24","v":145.62},{"l":"03/24","v":144.87},{"l":"04/24","v":141.49},{"l":"05/24","v":148.05},{"l":"06/24","v":154.57},{"l":"07/24","v":155},{"l":"08/24","v":154.67},{"l":"09/24","v":154.0},{"l":"10/24","v":152.59},{"l":"11/24","v":153.74},{"l":"12/24","v":155},{"l":"01/25","v":155},{"l":"02/25","v":150.51},{"l":"03/25","v":153.42},{"l":"04/25","v":154.54},{"l":"05/25","v":152.07},{"l":"06/25","v":154.64},{"l":"07/25","v":155},{"l":"08/25","v":151.51},{"l":"09/25","v":148.01},{"l":"10/25","v":145.69},{"l":"11/25","v":145.37},{"l":"12/25","v":145.03},{"l":"01/26","v":144.19},{"l":"02/26","v":144.06},{"l":"03/26","v":145.72},{"l":"04/26","v":144.31},{"l":"05/26","v":141.93},{"l":"06/26","v":145.6}],
    '5y': [{"l":"07/21","v":124.36},{"l":"08/21","v":127.01},{"l":"09/21","v":126.47},{"l":"10/21","v":120.64},{"l":"11/21","v":118.56},{"l":"12/21","v":117.2},{"l":"01/22","v":118.08},{"l":"02/22","v":117.52},{"l":"03/22","v":112.19},{"l":"04/22","v":115.86},{"l":"05/22","v":120.97},{"l":"06/22","v":119.52},{"l":"07/22","v":115.68},{"l":"08/22","v":115.27},{"l":"09/22","v":117.61},{"l":"10/22","v":121.3},{"l":"11/22","v":125.62},{"l":"12/22","v":123.23},{"l":"01/23","v":125.79},{"l":"02/23","v":127.57},{"l":"03/23","v":133.15},{"l":"04/23","v":134.44},{"l":"05/23","v":134.06},{"l":"06/23","v":134.96},{"l":"07/23","v":140.68},{"l":"08/23","v":143.65},{"l":"09/23","v":142.54},{"l":"10/23","v":142.53},{"l":"11/23","v":140.02},{"l":"12/23","v":139.0},{"l":"01/24","v":137.89},{"l":"02/24","v":145.62},{"l":"03/24","v":144.87},{"l":"04/24","v":141.49},{"l":"05/24","v":148.05},{"l":"06/24","v":154.57},{"l":"07/24","v":155},{"l":"08/24","v":154.67},{"l":"09/24","v":154.0},{"l":"10/24","v":152.59},{"l":"11/24","v":153.74},{"l":"12/24","v":155},{"l":"01/25","v":155},{"l":"02/25","v":150.51},{"l":"03/25","v":153.42},{"l":"04/25","v":154.54},{"l":"05/25","v":152.07},{"l":"06/25","v":154.64},{"l":"07/25","v":155},{"l":"08/25","v":151.51},{"l":"09/25","v":148.01},{"l":"10/25","v":145.69},{"l":"11/25","v":145.37},{"l":"12/25","v":145.03},{"l":"01/26","v":144.19},{"l":"02/26","v":144.06},{"l":"03/26","v":145.72},{"l":"04/26","v":144.31},{"l":"05/26","v":141.93},{"l":"06/26","v":145.6}]
  }
};

const MACRO_META = {
  growth: {
    title: 'Growth (Indonesia) — GDP YoY',
    unit: '%', sign: '+',
    source: 'BPS-Statistics Indonesia, rilis kuartalan ~tgl 5 bulan setelah kuartal berakhir. Q2 2026 rilis 5 Agu 2026.',
  },
  inflation: {
    title: 'Inflation (Indonesia) — IHK YoY',
    unit: '%', sign: '',
    source: 'Bank Indonesia / BPS, rilis bulanan ~tgl 1-7 bulan berikutnya.',
  },
  m2: {
    title: 'Liquidity (M2) — Money Supply (T)',
    unit: ' T', sign: '',
    source: 'Bank Indonesia, rilis bulanan ~tgl 20-23 bulan berikutnya.',
  },
  fxflow: {
    title: 'FX & Flow — Cadangan Devisa',
    unit: 'B', sign: '$',
    source: 'Bank Indonesia, rilis bulanan ~tgl 7 bulan berikutnya. Portfolio inflow: LPEM FEB UI (rolling 30 hari).',
  },
};

const currentMacroMeta = computed(() => MACRO_META[activeMetric.value] || MACRO_META.growth);

const hasRealMacroHistory = computed(() => {
  return props.macroHistory && props.macroHistory[activeMetric.value] && props.macroHistory[activeMetric.value].length > 0;
});

const macroPoints = computed(() => {
  const metricData = (props.macroHistory && props.macroHistory[activeMetric.value] && props.macroHistory[activeMetric.value].length > 0)
    ? props.macroHistory[activeMetric.value]
    : ((MACRO_DUMMY[activeMetric.value] && MACRO_DUMMY[activeMetric.value]['10y']) || []);

  if (!metricData.length) return [];

  if (activeRange.value === '5y') {
    const limit = activeMetric.value === 'growth' ? 20 : 60;
    return metricData.slice(-limit);
  }

  return metricData;
});

const macroCoords = computed(() => {
  const pts = macroPoints.value;
  if (!pts.length) return [];
  const vals = pts.map(p => p.v);
  const mn = Math.min(...vals), mx = Math.max(...vals);
  const rng = (mx - mn) || 1;
  const W = 656, H = 220, PAD = 8;
  return pts.map((p, i) => {
    const x = (i / (pts.length - 1)) * (W - PAD * 2) + PAD;
    const y = H - PAD - ((p.v - mn) / rng) * (H - PAD * 2);
    return { x: Number(x.toFixed(1)), y: Number(y.toFixed(1)), v: p.v, l: p.l };
  });
});

const macroLinePath = computed(() => {
  const coords = macroCoords.value;
  if (!coords.length) return '';
  return coords.map((c, i) => (i === 0 ? 'M' : 'L') + c.x + ',' + c.y).join(' ');
});

const macroAreaPath = computed(() => {
  const coords = macroCoords.value;
  if (!coords.length) return '';
  const line = macroLinePath.value;
  const H = 220, PAD = 8;
  return `${line} L${coords[coords.length - 1].x},${H - PAD} L${coords[0].x},${H - PAD} Z`;
});

const macroAxisLabels = computed(() => {
  const pts = macroPoints.value;
  if (!pts.length) return [];
  const nShow = Math.min(6, pts.length);
  const step = Math.max(1, Math.floor((pts.length - 1) / (nShow - 1)));
  const labels = [];
  for (let i = 0; i < pts.length; i += step) labels.push(pts[i].l);
  if (labels[labels.length - 1] !== pts[pts.length - 1].l) {
    labels.push(pts[pts.length - 1].l);
  }
  return labels;
});

function openMacroModal(metricKey) {
  if (metricKey) {
    const k = String(metricKey).toLowerCase();
    if (k.includes('growth')) activeMetric.value = 'growth';
    else if (k.includes('inf')) activeMetric.value = 'inflation';
    else if (k.includes('m2') || k.includes('liq')) activeMetric.value = 'm2';
    else if (k.includes('fx') || k.includes('flow')) activeMetric.value = 'fxflow';
    else activeMetric.value = k;
  }
  isMacroModalOpen.value = true;
}

function closeMacroModal() {
  isMacroModalOpen.value = false;
  tipVisible.value = false;
}

function showTip(event, coord) {
  const meta = currentMacroMeta.value;
  tipVisible.value = true;
  tipStyle.value = {
    display: 'block',
    left: (coord.x / 656 * 100) + '%',
    top: (coord.y / 220 * 100) + '%'
  };
  tipContent.value = `<b>${meta.sign}${coord.v}${meta.unit}</b> &middot; ${coord.l}`;
}

function hideTip() {
  tipVisible.value = false;
}

const isDeskBriefLoading = ref(true);
const loadProgress = ref(15);
const loadError = ref(null);
let progressInterval = null;

function reloadPage() {
  window.location.reload();
}

// Animated score & AppLoader transition on mount
onMounted(() => {
  const safetyTimer = setTimeout(() => {
    isDeskBriefLoading.value = false;
  }, 500);

  try {
    progressInterval = setInterval(() => {
      if (loadProgress.value < 90) {
        loadProgress.value += Math.min(20, (90 - loadProgress.value) * 0.35);
      }
    }, 100);

    setTimeout(() => {
      loadProgress.value = 100;
      if (progressInterval) clearInterval(progressInterval);
      isDeskBriefLoading.value = false;
      clearTimeout(safetyTimer);
    }, 250);

    const target = brief.value?.marketStance?.score ?? 50;
    const duration = 1200;
    const step = 16;
    const increment = target / (duration / step);
    let current = 0;
    const timer = setInterval(() => {
      current = Math.min(current + increment, target);
      animatedScore.value = Math.round(current);
      if (current >= target) clearInterval(timer);
    }, step);
  } catch (e) {
    console.error('DeskBrief mount error:', e);
    isDeskBriefLoading.value = false;
  }
});

onUnmounted(() => {
  if (progressInterval) clearInterval(progressInterval);
});

// ──────────────────────────────────────────────
// Snapshots: real data dari DB, fallback placeholder
// ──────────────────────────────────────────────
const idxSnapshots = computed(() => {
  const fromDb = props.snapshots.filter(s => ['IHSG', 'LQ45', 'IDX30'].includes(s.symbol));
  if (fromDb.length > 0) return fromDb;
  return [
    { symbol: 'IHSG',  value: '7,142.50', change: '+0.54%', isUp: true, sparkline: [7100, 7120, 7110, 7135, 7142], isLive: true },
    { symbol: 'LQ45',  value: '892.15',   change: '+0.82%', isUp: true, sparkline: [885, 888, 890, 889, 892], isLive: true },
    { symbol: 'IDX30', value: '451.80',   change: '+0.95%', isUp: true, sparkline: [448, 449, 451, 450, 451.8], isLive: true },
  ];
});

const otherSnapshots = computed(() =>
  props.snapshots.filter(s => !['IHSG', 'LQ45', 'IDX30'].includes(s.symbol))
);

const adLineData = computed(() => {
  const intl = brief.value?.internals || {};
  const adv = Number(intl.advances ?? intl.advancers ?? 458);
  const dec = Number(intl.declines ?? intl.decliners ?? 220);
  const mcVal = intl.mcclellan != null ? Number(intl.mcclellan) : Number(((adv - dec) * 0.1).toFixed(1));
  const rawVals = Array.isArray(intl.ad_line) && intl.ad_line.length >= 2
    ? intl.ad_line.map(Number)
    : [-244, -348, -891, -477, -937, -1176, -1634, -1506, -1318, -957, -605, -926, -890, -757, -631, -410, -352, -217, -122, 82, 299, 215, 252, -249, -293, -396, -700, -360, -116, -190, -4];
  const rawDates = Array.isArray(intl.dates) && intl.dates.length === rawVals.length
    ? intl.dates
    : rawVals.map((_, idx) => `S-${rawVals.length - idx}`);

  const W = 300;
  const H = 64;
  const PAD = 4;
  const mn = Math.min(...rawVals);
  const mx = Math.max(...rawVals);
  const rng = (mx - mn) || 1;

  const coords = rawVals.map((v, i) => ({
    x: (i / Math.max(1, rawVals.length - 1)) * (W - PAD * 2) + PAD,
    y: H - PAD - ((v - mn) / rng) * (H - PAD * 2),
    v,
  }));

  const zeroY = Math.max(PAD, Math.min(H - PAD, H - PAD - ((0 - mn) / rng) * (H - PAD * 2)));
  const path = coords.map((c, i) => `${i === 0 ? 'M' : 'L'}${c.x.toFixed(1)},${c.y.toFixed(1)}`).join(' ');
  const area = `${path} L${coords[coords.length - 1].x.toFixed(1)},${H - PAD} L${coords[0].x.toFixed(1)},${H - PAD} Z`;
  const lastVal = rawVals[rawVals.length - 1];
  const color = lastVal >= 0 ? '#35d68f' : '#f2596e';

  const nShow = 5;
  const step = Math.max(1, Math.floor((rawDates.length - 1) / (nShow - 1)));
  const axisLabels = [];
  for (let i = 0; i < rawDates.length; i += step) {
    axisLabels.push(String(rawDates[i]).length >= 10 ? String(rawDates[i]).slice(5) : String(rawDates[i]));
  }
  const lastDateLbl = String(rawDates[rawDates.length - 1]).length >= 10
    ? String(rawDates[rawDates.length - 1]).slice(5)
    : String(rawDates[rawDates.length - 1]);
  if (axisLabels[axisLabels.length - 1] !== lastDateLbl) {
    axisLabels.push(lastDateLbl);
  }

  const troughVal = intl.trough_value != null ? Number(intl.trough_value) : mn;
  const troughDate = intl.trough_date || rawDates[rawVals.indexOf(mn)] || '';
  const chgFromTrough = lastVal - troughVal;
  const adLatest = intl.ad_line_latest != null ? Number(intl.ad_line_latest) : lastVal;

  return {
    adv,
    dec,
    above200dma: intl.above_200dma ?? '58%',
    mcclellan: mcVal,
    mcclellanText: `${mcVal >= 0 ? '+' : ''}${mcVal.toFixed(1)}`,
    adLatest,
    troughVal,
    troughDate,
    chgFromTrough,
    W,
    H,
    zeroY: zeroY.toFixed(1),
    path,
    area,
    color,
    lastX: coords[coords.length - 1].x.toFixed(1),
    lastY: coords[coords.length - 1].y.toFixed(1),
    axisLabels,
  };
});

// Buat sparkline SVG points dari array harga
function buildSparklinePoints(data) {
  if (!Array.isArray(data) || data.length < 2) return null;
  const min = Math.min(...data);
  const max = Math.max(...data);
  const range = max - min || 1;
  return data.map((v, i) => {
    const x = (i / (data.length - 1)) * 100;
    const y = 20 - ((v - min) / range) * 18; // 18px height, 1px padding
    return `${x.toFixed(1)},${y.toFixed(1)}`;
  }).join(' ');
}

// Data min/max IHSG untuk chart Smart Money (Simulasi dinamis sesuai periode)
const simulatedChartStats = computed(() => {
  const period = smPeriod.value;
  let pointsCount = 20;
  let volatility = 0;
  let trend = 0; // positive is up, negative is down
  let basePrice = 7000;
  let labels = [];

  // Konfigurasi mock trend per periode
  switch(period) {
    case '1D':  pointsCount = 10; volatility = 20;  trend = 10;   labels = ['09:00', '11:00', '14:00', '16:00']; break;
    case '1W':  pointsCount = 5;  volatility = 50;  trend = -20;  labels = ['Mon', 'Wed', 'Fri']; break;
    case '1M':  pointsCount = 20; volatility = 80;  trend = 40;   labels = ['Week 1', 'Week 2', 'Week 3', 'Week 4']; break;
    case '3M':  pointsCount = 30; volatility = 120; trend = -100; labels = ['Month 1', 'Month 2', 'Month 3']; break;
    case 'YTD': pointsCount = 40; volatility = 150; trend = 250;  labels = ['Jan', 'Mar', 'May', 'Now']; break;
    case '1Y':  pointsCount = 50; volatility = 250; trend = 400;  labels = ['Q3', 'Q4', 'Q1', 'Q2']; break;
    case '3Y':  pointsCount = 60; volatility = 500; trend = 800;  labels = ['2023', '2024', '2025', '2026']; break;
    case '5Y':  pointsCount = 80; volatility = 800; trend = 1200; labels = ['2021', '2023', '2025', '2026']; break;
    default:    pointsCount = 20; volatility = 100; trend = 0;    labels = ['Start', 'Mid', 'End'];
  }

  // Generate random walk
  let data = [basePrice];
  let currentPrice = basePrice;
  for (let i = 1; i < pointsCount; i++) {
    // Add trend component + random volatility
    const trendStep = trend / pointsCount;
    const noise = (Math.random() - 0.5) * volatility;
    currentPrice += trendStep + noise;
    data.push(currentPrice);
  }

  const min = Math.min(...data);
  const max = Math.max(...data);
  const minIdx = data.indexOf(min);
  const maxIdx = data.indexOf(max);
  
  // Calculate SVG points (0 to 100 on X, 90 to 10 on Y to leave padding)
  const range = max - min || 1;
  const svgPoints = data.map((v, i) => {
    const x = (i / (pointsCount - 1)) * 100;
    const y = 90 - ((v - min) / range) * 80; 
    return `${x.toFixed(1)},${y.toFixed(1)}`;
  }).join(' ');

  return {
    min, max,
    minX: (minIdx / (pointsCount - 1)) * 100,
    maxX: (maxIdx / (pointsCount - 1)) * 100,
    svgPoints,
    isUp: data[data.length - 1] >= data[0],
    labels
  };
});


// ──────────────────────────────────────────────
// API Status
// ──────────────────────────────────────────────
const apiStatus = computed(() => props.apiStatus);

const apiStatusDot = computed(() => ({
  fresh:   'bg-green-400',
  stale:   'bg-orange-400',
  no_data: 'bg-gray-500',
}[apiStatus.value?.status] ?? 'bg-gray-600'));

const apiStatusText = computed(() => ({
  fresh:   '● Live EOD',
  stale:   '⚠ Data Stale',
  no_data: '○ No Sync Yet',
}[apiStatus.value?.status] ?? '○ Offline'));

const apiStatusColor = computed(() => ({
  fresh:   'text-green-400',
  stale:   'text-orange-400',
  no_data: 'text-gray-500',
}[apiStatus.value?.status] ?? 'text-gray-600'));

// ──────────────────────────────────────────────
// Market Stance helpers
// ──────────────────────────────────────────────
const scoreColor = computed(() => {
  const s = brief.value.marketStance.score;
  if (s >= 40) return { text: 'text-green-400', stroke: '#4ade80', label: 'text-green-400' };
  if (s >= 10) return { text: 'text-emerald-400', stroke: '#34d399', label: 'text-emerald-400' };
  if (s >= -9) return { text: 'text-yellow-400', stroke: '#facc15', label: 'text-yellow-400' };
  if (s >= -39) return { text: 'text-orange-400', stroke: '#fb923c', label: 'text-orange-400' };
  return { text: 'text-red-400', stroke: '#f87171', label: 'text-red-400' };
});

// Circle progress: r=38 → circumference ≈ 238.76
const circumference = 238.76;
const dashOffset = computed(() =>
  circumference - (circumference * Math.abs(animatedScore.value)) / 100
);

// ──────────────────────────────────────────────
// Catalyst Calendar
// ──────────────────────────────────────────────
const filteredCatalysts = computed(() =>
  (brief.value.catalysts || []).filter(c =>
    catalystTab.value === 'upcoming' ? !c.isPast : c.isPast
  )
);

const impactStyle = (impact) => ({
  High:   { text: 'text-red-400',    dot: 'bg-red-400' },
  Medium: { text: 'text-yellow-400', dot: 'bg-yellow-400' },
  Low:    { text: 'text-green-400',  dot: 'bg-green-400' },
}[impact] ?? { text: 'text-gray-400', dot: 'bg-gray-400' });

// ──────────────────────────────────────────────
// Risk Monitor
// ──────────────────────────────────────────────
const riskLevelStyle = (level) => ({
  High:   { text: 'text-red-400',    dot: 'bg-red-500' },
  Medium: { text: 'text-yellow-400', dot: 'bg-yellow-400' },
  Low:    { text: 'text-green-400',  dot: 'bg-green-500' },
}[level] ?? { text: 'text-gray-400', dot: 'bg-gray-500' });

const riskIndex = computed(() => brief.value.riskIndex ?? 55);

const riskIndexColor = computed(() => {
  const r = riskIndex.value;
  if (r >= 70) return 'text-red-400';
  if (r >= 40) return 'text-yellow-400';
  return 'text-green-400';
});

// ──────────────────────────────────────────────
// Top Movers
// ──────────────────────────────────────────────
const expandMovers = ref(false);
const gainers = computed(() => {
  const all = props.topMovers?.gainers || [];
  return expandMovers.value ? all.slice(0, 20) : all.slice(0, 5);
});
const losers  = computed(() => {
  const all = props.topMovers?.losers || [];
  return expandMovers.value ? all.slice(0, 20) : all.slice(0, 5);
});
const volumes  = computed(() => {
  const all = props.topMovers?.volumes || [];
  return expandMovers.value ? all.slice(0, 20) : all.slice(0, 5);
});
const valuesList  = computed(() => {
  const all = props.topMovers?.values || [];
  return expandMovers.value ? all.slice(0, 20) : all.slice(0, 5);
});
const frequencies  = computed(() => {
  const all = props.topMovers?.frequencies || [];
  return expandMovers.value ? all.slice(0, 20) : all.slice(0, 5);
});
const hasMovers = computed(() => gainers.value.length > 0 || losers.value.length > 0 || volumes.value.length > 0 || valuesList.value.length > 0 || frequencies.value.length > 0);
const canExpandMovers = computed(() => {
  const gLen = props.topMovers?.gainers?.length || 0;
  const lLen = props.topMovers?.losers?.length || 0;
  const vLen = props.topMovers?.volumes?.length || 0;
  const valLen = props.topMovers?.values?.length || 0;
  const fLen = props.topMovers?.frequencies?.length || 0;
  return gLen > 5 || lLen > 5 || vLen > 5 || valLen > 5 || fLen > 5;
});

// ──────────────────────────────────────────────
// Historical Regime Chart
// ──────────────────────────────────────────────
const hoveredScore = ref(null);
const regimeTimeframe = ref('6M');
const regimeTimeframes = ['1M', '6M', '1Y'];

const filteredHistoricalScores = computed(() => {
  const scores = props.historicalScores;
  if (!scores || scores.length === 0) return [];
  
  const tf = regimeTimeframe.value;
  const cutoff = new Date(scores[scores.length - 1].date);
  if (tf === '1M') cutoff.setMonth(cutoff.getMonth() - 1);
  else if (tf === '6M') cutoff.setMonth(cutoff.getMonth() - 6);
  else if (tf === '1Y') cutoff.setFullYear(cutoff.getFullYear() - 1);
  
  return scores.filter(s => new Date(s.date) >= cutoff);
});

const activeScore = computed(() => {
  if (hoveredScore.value) return hoveredScore.value;
  return props.todayStance || { score: 67, label: 'Constructive', date: '2026-06-27' };
});

const chartData = computed(() => {
  const scores = filteredHistoricalScores.value;
  if (scores.length === 0) {
    return { 
      raw: [], 
      points: '14,80 50,75 86,50 122,55 158,90 194,60 230,40 266,45 300,35', 
      lastPoint: {x: 300, y: 35},
      isUp: true,
      firstY: 80
    };
  }
  
  const stepX = (300 - 14) / Math.max(1, scores.length - 1);
  
  const pts = scores.map((s, i) => {
    const x = 14 + (i * stepX);
    const y = 100 - (s.score / 100) * 80;
    return { x, y, data: s };
  });
  
  const isUp = scores[scores.length - 1].score >= scores[0].score;
  const firstY = pts[0].y;
  
  return {
    raw: pts,
    points: pts.map(p => `${p.x.toFixed(1)},${p.y.toFixed(1)}`).join(' '),
    lastPoint: pts[pts.length - 1],
    isUp,
    firstY
  };
});

const avgScore = computed(() => {
  const scores = filteredHistoricalScores.value;
  if (scores.length === 0) return 58;
  const sum = scores.reduce((acc, s) => acc + parseFloat(s.score), 0);
  return Math.round(sum / scores.length);
});

const trendLabel = computed(() => {
  const scores = filteredHistoricalScores.value;
  if (scores.length < 2) return 'Warming';
  const recent = scores[scores.length - 1].score;
  const old = scores[0].score;
  return recent >= old ? 'Warming' : 'Cooling';
});

// ──────────────────────────────────────────────
// Actions

// ──────────────────────────────────────────────
function shareLink() {
  navigator.clipboard?.writeText(window.location.href).then(() => {
    shared.value = true;
    setTimeout(() => (shared.value = false), 2000);
  });
}

function printPage() {
  window.print();
}

// Sector heatmap hover
function onSectorHover(sec, e) {
  hoveredSector.value = sec;
  tooltipPos.value = { x: e.clientX, y: e.clientY };
}
function onSectorLeave() {
  hoveredSector.value = null;
}

// Sector heatmap color dari change value
function sectorBg(change) {
  if (change >= 4)   return '#15803d';
  if (change >= 2)   return '#16a34a';
  if (change >= 0.5) return '#22c55e';
  if (change >= 0)   return '#4ade80';
  if (change >= -0.5) return '#fca5a5';
  if (change >= -2)  return '#f87171';
  if (change >= -4)  return '#ef4444';
  return '#dc2626';
}

function getSigClass(val) {
  if (val > 0) return 'sig-up';
  if (val < 0) return 'sig-dn';
  return 'sig-neu';
}
function getSigIcon(val) {
  if (val > 0) return '▲';
  if (val < 0) return '▼';
  return '●';
}
function getConfClass(label) {
  if (label === 'Strong') return 'cs-strong';
  if (label === 'Building') return 'cs-strong';
  if (label === 'Watch') return 'cs-mod';
  return 'cs-avoid';
}

// ──────────────────────────────────────────────
// PERBAIKAN: PEMBERSIH WARNA DARI BACKEND (AI)
// ──────────────────────────────────────────────
const stripStyle = (html) => {
  if (!html) return '';
  return String(html)
    .replace(/\s+style\s*=\s*(?:"[^"]*"|'[^']*')/gi, '')
    .replace(/\s+bgcolor\s*=\s*(?:"[^"]*"|'[^']*'|[^\s>]+)/gi, '')
    .replace(/\bql-(?:bg|color)-[^\s"']+/gi, '');
};


const cleanSubHeadline = computed(() => stripStyle(brief.value?.subHeadline));
const cleanRegimeText = computed(() => stripStyle(brief.value?.regimeText));
const cleanAnalystQuote = computed(() => stripStyle(brief.value?.analyst?.quote));

</script>


<template>
    <Head>
        <title>Desk Brief | Avenir</title>
        <meta name="description" content="Desk Brief - Avenir Research Market Intelligence." />
        <meta property="og:title" content="Desk Brief | Avenir" />
        <meta property="og:description" content="Desk Brief - Avenir Research Market Intelligence." />
        <meta property="og:type" content="website" />
        <meta name="twitter:card" content="summary_large_image" />
        
        <!-- GEO Tags -->
        <meta name="geo.region" content="ID" />
        <meta name="geo.placename" content="Indonesia" />
        <meta name="geo.position" content="-0.789275;113.921327" />
        <meta name="ICBM" content="-0.789275, 113.921327" />
        <meta name="language" content="id-ID" />
    </Head>
  <component :is="bare ? 'div' : AppLayout">
    <Head title="Desk Brief - Avenir" />
    
    <!-- Professional Full-Screen App Loader -->
    <AppLoader 
      :show="isDeskBriefLoading" 
      title="Memuat Intelligence Desk Brief..."
      subtitle="Menyiapkan Radar Pasar 7 Panel, Matriks Rotasi Sektoral, & Engine Regime"
      :progress="loadProgress"
      :error="loadError"
      @retry="reloadPage"
    />

    <div class="deskbrief-page ">

<div v-if="isPreview" class="preview-banner">
  ⚠️ PREVIEW MODE: You are viewing an unpublished draft.
</div>

<div v-if="processingStatus?.is_processing" class="sys-calc-banner">
  <div class="sys-calc-inner">
    <span class="sys-calc-spin">⚙️</span>
    <div class="sys-calc-text">
      <div class="sys-calc-title">MODE PERHITUNGAN SISTEM — DATA EOD SEDANG DIPROSES</div>
      <div class="sys-calc-desc">
        Dokumen & Data EOD per <b>{{ processingStatus.latest_eod_date }}</b> sedang diunggah & dikalkulasi oleh engine sistem. Menampilkan riset resmi terpublikasi per <b>{{ processingStatus.published_date }}</b>.
      </div>
    </div>
  </div>
</div>

<!-- PAGE HEADER -->
<div class="phead">
  <div>
    <div class="ptitle">Desk Brief <span class="star">☆</span></div>
    <div class="psub">Avenir Research Market Intelligence</div>
  </div>
  <div class="right">
    <div class="lastupd">Last Update: <b>{{ brief.lastUpdate }}</b><br><span style="font-size:8.5px;font-weight:normal;color:var(--faint);letter-spacing:0">(Updated daily at EOD)</span></div>
 
    <!-- <div class="pbtns">
      <div class="btn green">⤴ Share Desk Brief</div>
      <div class="btn ghost" @click="printPage">⎙ Print / PDF</div>
      <div class="btn dots">⋮</div>
    </div>
     -->
  </div>
</div>

<div class="wrap">
  <IhsgChart :history="ihsgHistory" />

  <!-- HERO -->
  <div class="hero dh">
    <div class="mstance">
      <div class="lab">Market Stance</div>
      <div class="big" :class="scoreColor.text">{{ brief.marketStance.label }}</div>
      <div class="meta">
        <!-- <div class="m"><span class="k">Tactical view</span><span class="v">{{ brief.marketStance.view }}</span></div>
        <div class="m"><span class="k">Time horizon</span><span class="v">{{ brief.marketStance.horizon }}</span></div> -->
        <div class="m"><span class="k">Regime score</span><span class="v pos" :class="scoreColor.text">{{ brief.marketStance.score }} <span class="v-denom">/ 100</span></span></div>
      </div>
    </div>
    <div class="hero-head">
      <div class="eye">Desk Brief Headline</div>
      <h2>{{ brief.headline }}</h2>
      <div class="rich-text-content hero-subheadline" style="font-size:12.5px;line-height:1.6;color:var(--ink2);margin-top:6px;" v-html="cleanSubHeadline"></div>
      

      <div class="chips">
        <span class="kchip">Disinflation + Growth</span>
        <span class="kchip">Foreign inflow</span>
        <span class="kchip">Domestic-revenue tilt</span>
        <span class="kchip">Quality + dividend</span>
      </div>
    </div>
    <div class="macros">
      <div 
        class="macro" 
        v-for="m in brief.macroCards" 
        :key="m.title"
        :data-metric="m.key"
        @click="openMacroModal(m.key)"
      >
        <div class="l">
          <div class="k"><span class="ic"></span>{{ $formatEditorialTitle(m.title) }} &middot; {{ m.status }}</div>
          <div class="s">{{ m.desc }}</div>
        </div>
        <div class="r">
          <span class="macro-warn" v-if="m.warn" :title="m.warnTitle || 'Ada gap data di histori'">!</span>
          <div class="v">{{ m.value }}</div>
          <span class="macro-chev">›</span>
        </div>
      </div>
    </div>
  </div>

  <!-- Modal histori lengkap Key Drivers -->
  <div class="macro-modal-bg" :class="{ open: isMacroModalOpen }" @click="closeMacroModal">
    <div class="macro-modal" @click.stop>
      <span class="macro-modal-close" @click="closeMacroModal">✕</span>
      <h3>{{ $formatEditorialTitle(currentMacroMeta.title) }}</h3>
      <span v-if="hasRealMacroHistory" class="macro-dummy-tag" style="background:rgba(70,196,110,0.15);color:#46C46E;border-color:rgba(70,196,110,0.3);">DATA RESMI</span>
      <span v-else class="macro-dummy-tag">DATA DUMMY</span>
      <div class="sub">{{ currentMacroMeta.source }}</div>
      <div class="macro-range-toggle">
        <button :class="{ on: activeRange === '5y' }" @click="activeRange = '5y'">5 Tahun</button>
        <button :class="{ on: activeRange === '10y' }" @click="activeRange = '10y'">10 Tahun</button>
      </div>
      <div class="macro-linechart">
        <svg viewBox="0 0 656 220" preserveAspectRatio="none">
          <defs>
            <linearGradient id="macroGrad" x1="0" y1="0" x2="0" y2="1">
              <stop offset="0%" stop-color="var(--green)" stop-opacity="0.25"/>
              <stop offset="100%" stop-color="var(--green)" stop-opacity="0"/>
            </linearGradient>
          </defs>
          <path :d="macroAreaPath" fill="url(#macroGrad)" stroke="none"/>
          <path :d="macroLinePath" fill="none" stroke="var(--green)" stroke-width="1.8"/>
          <circle 
            v-for="(c, i) in macroCoords" 
            :key="i"
            :cx="c.x" 
            :cy="c.y"
            :r="i === macroCoords.length - 1 ? 4 : 2.5"
            :fill="i === macroCoords.length - 1 ? 'var(--green)' : 'var(--track)'"
            stroke="var(--green)"
            stroke-width="1"
            class="macro-pt" 
            style="cursor:pointer"
            @mousemove="showTip($event, c)"
            @mouseleave="hideTip"
          />
        </svg>
        <div class="macro-lc-tip" :style="tipStyle" v-show="tipVisible" v-html="tipContent"></div>
      </div>
      <div class="macro-lc-axis">
        <span v-for="(lbl, idx) in macroAxisLabels" :key="idx">{{ lbl }}</span>
      </div>
      <div class="macro-modal-note">
        <template v-if="hasRealMacroHistory">
          <b>✅ Data Resmi</b> — histori {{ activeRange === '5y' ? '5 Tahun' : '10 Tahun' }} di atas di-import langsung dari Excel Data Makro (BPS/BI). Sumber: {{ currentMacroMeta.source }}
        </template>
        <template v-else>
          <b>⚠️ Data dummy</b> — histori 5/10 tahun di atas adalah data placeholder untuk demonstrasi tampilan, BUKAN angka resmi BPS/BI. Nilai periode terakhir (titik paling kanan) dikunci ke angka riil yang sudah diverifikasi; titik-titik sebelumnya acak. Ganti dengan data resmi sebelum dipakai untuk analisis nyata. Sumber (utk data riil nanti): {{ currentMacroMeta.source }}
        </template>
      </div>
    </div>
  </div>

  <div class="grid">
    <!-- WHAT CHANGED RIBBON -->
    <div class="span12 changed-card">
      <div class="changed" v-if="delta && Object.keys(delta).length > 0">
        <div class="lab"><span class="pulse"></span>What Changed<br>vs {{ yesterdayStance ? new Date(yesterdayStance.date).toLocaleDateString('id-ID', { day: '2-digit', month: 'short' }) + ' close' : 'prev close' }}</div>
        
        <div class="chg">
          <div class="k">Regime score</div>
          <div class="v">
            {{ yesterdayStance ? yesterdayStance.score : '-' }} &rarr; {{ todayStance ? todayStance.score : '-' }}
            <span v-if="delta.regime > 0" class="ar pos">&#9650; warming</span>
            <span v-else-if="delta.regime < 0" class="ar neg">&#9660; cooling</span>
            <span v-else class="ar" style="color:var(--muted)">· neutral</span>
          </div>
        </div>

        <div class="chg">
          <div class="k">Stance</div>
          <div class="v">
            {{ todayStance ? todayStance.label.toUpperCase() : brief.marketStance.label }}
            <span v-if="delta.stance_changed" style="color:var(--muted);font-weight:500;margin-left:4px">· changed</span>
            <span v-else style="color:var(--muted);font-weight:500;margin-left:4px">· unchanged</span>
          </div>
        </div>

        <div class="chg" v-if="delta.driver_escalated">
          <div class="k">Driver escalated</div>
          <div class="v">{{ $formatEditorialTitle(delta.driver_escalated.title) }} <span class="ar neg">&#9650; to High</span></div>
        </div>
        <div class="chg" v-if="delta.foreign_flow_text">
          <div class="k">Foreign flow</div>
          <div class="v" v-html="delta.foreign_flow_text"></div>
        </div>
        <div class="chg" v-if="delta.new_risk_flag">
          <div class="k">New risk flag</div>
          <div class="v" :class="delta.new_risk_flag.badge === 'ESCALATED' ? 'neg' : 'amb'">
            {{ delta.new_risk_flag.badge }} &middot; {{ $formatEditorialTitle(delta.new_risk_flag.title) }}
          </div>
        </div>
        <div class="chg" v-if="delta.breadth">
          <div class="k">Breadth</div>
          <div class="v"><span :class="delta.breadth.state === 'Positif' ? 'pos' : (delta.breadth.state === 'Negatif' ? 'neg' : '')">{{ delta.breadth.state }}</span> <span style="color:var(--muted);font-weight:500">({{ delta.breadth.advancers }}&#9650;/{{ delta.breadth.decliners }}&#9660;)</span></div>
        </div>
        <div class="chg" v-if="delta.confluence_sectors && delta.confluence_sectors.length > 0">
          <div class="k">Confluence</div>
          <div class="v pos">{{ delta.confluence_sectors.join(', ') }} &#9650;</div>
        </div>
      </div>
    </div>
    <div class="grid span12">
    <!-- 1. REGIME SUMMARY -->
    <div class="card span4">
      <div class="chd"><div class="t"><b>1.</b>REGIME SUMMARY</div></div>
      <div class="regime-ring" style="align-self:center; display:flex; flex-direction:column; align-items:center; position:relative; margin-top:8px">
        <div class="rw" style="position:relative; width:120px; height:70px; display:flex; justify-content:center">
          <svg width="120" height="70" viewBox="0 0 96 60" style="overflow:visible">
            <circle cx="48" cy="48" r="40" fill="none" stroke="var(--track)" stroke-width="8" stroke-dasharray="125.66 251.32" transform="rotate(180 48 48)"/>
            <circle cx="48" cy="48" r="40" fill="none" :stroke="todayStance && todayStance.score < 40 ? 'var(--red)' : (todayStance && todayStance.score < 60 ? 'var(--amber)' : 'var(--green)')" stroke-width="8" stroke-linecap="round" stroke-dasharray="125.66 251.32" :stroke-dashoffset="125.66 - ((todayStance ? todayStance.score : 0) / 100 * 125.66)" transform="rotate(180 48 48)"/>
          </svg>
          <div class="rv" style="position:absolute; bottom:0; left:0; right:0; text-align:center; display:flex; flex-direction:column; align-items:center; justify-content:flex-end; padding-bottom:4px">
            <div class="n" style="font-size:24px; font-weight:700; color:var(--ink); line-height:1">{{ todayStance ? todayStance.score : 0 }}</div>
            <div class="o" style="font-size:10px; color:var(--muted); font-weight:600">/100</div>
          </div>
        </div>
        <div class="rl pos" :style="{ color: todayStance && todayStance.score < 40 ? 'var(--red)' : (todayStance && todayStance.score < 60 ? 'var(--amber)' : 'var(--green)'), marginTop: '4px', fontSize: '12.5px', fontWeight: '700', letterSpacing: '0.5px', display: 'flex', alignItems: 'center', justifyContent: 'center', gap: '6px' }">
          {{ todayStance ? todayStance.label.toUpperCase() : 'UNKNOWN' }}
          <svg @click="showRegimeModal = true" style="cursor:pointer; width:16px; height:16px; fill:currentColor" viewBox="0 0 24 24"><path d="M11 7h2v2h-2zm0 4h2v6h-2zm1-9C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm0 18c-4.41 0-8-3.59-8-8s3.59-8 8-8 8 3.59 8 8-3.59 8-8 8z"/></svg>
        </div>
      </div>
      <div style="font-size:10px;color:var(--faint);text-transform:uppercase;letter-spacing:.08em;margin-top:14px;font-weight:600">Komponen skor</div>
      <div class="rcomp">
        <span v-for="c in regimeComponents" :key="c.name" :class="['rc', c.score >= 50 ? 'up' : 'dn']">
          {{ c.name }} {{ c.score >= 50 ? '▲' : '▼' }}
        </span>
      </div>
      <div class="traj" style="font-size:12px;color:var(--ink2);line-height:1.45">
        Trajectory: <span :class="delta && delta.regime > 0 ? 'pos' : (delta && delta.regime < 0 ? 'neg' : '')"><b>{{ delta && delta.regime_trend ? delta.regime_trend : 'neutral' }}</b></span> · {{ yesterdayStance ? yesterdayStance.score : '-' }} → {{ todayStance ? todayStance.score : '-' }} ({{ positiveComponentsCount }} dari 5 komponen positif)
      </div>
      <div class="csrc" v-if="yesterdayStance" style="font-size:10.5px;color:var(--muted);margin-top:12px">Prev. Score: {{ yesterdayStance.score }} ({{ new Date(yesterdayStance.date).toLocaleDateString('id-ID', { day: '2-digit', month: 'short', year: 'numeric' }) }})</div>
      <div v-if="cleanRegimeText" class="rich-text-content regime-explanation-content" style="font-size:12.5px;line-height:1.55;color:var(--ink2);margin-top:12px;padding-top:10px;border-top:1px solid var(--line)" v-html="cleanRegimeText"></div>
    </div>

    <!-- 2. KEY DRIVERS -->
    <div class="card span4">
      <div class="chd"><div class="t"><b>2.</b>KEY DRIVERS</div><div class="meta">Ranked by impact</div></div>
      <div class="kd table-scroll-wrapper">
        <div class="kdr" v-for="driver in brief.drivers" :key="driver.id || driver.rank || driver.title">
          <span class="rk">{{ driver.rank }}</span>
          <div class="bd">
            <div class="t">
              {{ $formatEditorialTitle(driver.title) }}
              <span v-if="driver.explanation" :class="['ctag', driver.explanation.includes('▼') ? 'ct-dn' : 'ct-up']">
                {{ driver.explanation }}
              </span>
            </div>
            <div class="c">{{ driver.category }}</div>
          </div>
          <div class="imp">
            <span class="idots3">
              <i v-for="n in 3" :key="n" :style="{ background: n <= (driver.impact_level === 'HIGH' || driver.impact === 'High' ? 3 : ((driver.impact_level === 'MEDIUM' || driver.impact === 'Medium') ? 2 : 1)) ? ((driver.impact_level === 'HIGH' || driver.impact === 'High') ? 'var(--red)' : ((driver.impact_level === 'MEDIUM' || driver.impact === 'Medium') ? 'var(--amber)' : 'var(--green)')) : 'var(--track)' }"></i>
            </span>
            <span :class="['lvl', (driver.impact_level === 'HIGH' || driver.impact === 'High') ? 'lvl-high' : ((driver.impact_level === 'MEDIUM' || driver.impact === 'Medium') ? 'lvl-med' : 'lvl-low')]">
              {{ (driver.impact_level === 'HIGH' || driver.impact === 'High') ? 'High' : ((driver.impact_level === 'MEDIUM' || driver.impact === 'Medium') ? 'Medium' : 'Low') }}
            </span>
          </div>
        </div>
      </div>
    </div>

    <!-- 3. CROSS-ASSET SNAPSHOT + INTERNALS -->
    <div class="card span4">
      <div class="chd"><div class="t"><b>3.</b>CROSS-ASSET &amp; INTERNALS</div><div class="meta"><span class="live"><span class="d"></span>Live EOD</span></div></div>
      <div class="idx3">
        <div class="idxc" v-for="s in idxSnapshots" :key="s.symbol">
          <div class="k">{{ s.symbol }}</div>
          <div class="v">{{ s.price }}</div>
          <div class="c" :class="parseFloat(s.change) > 0 ? 'pos' : (parseFloat(s.change) < 0 ? 'neg' : 'amb')">{{ s.change }}</div>
        </div>
      </div>
      <div class="oalbl">Other Assets <span style="color:var(--faint);font-weight:600;letter-spacing:0;text-transform:none">&middot; tanggal per baris</span></div>
      <div class="oa">
        <div v-for="s in otherSnapshots" :key="s.symbol">
          <div class="k">{{ s.symbol }}</div>
          <div class="v">{{ s.price }}</div>
          <div class="c" :class="parseFloat(s.change) > 0 ? 'pos' : (parseFloat(s.change) < 0 ? 'neg' : 'amb')">{{ s.change }}</div>
        </div>
      </div>
      <div class="oalbl">Market Internals <span style="color:var(--green);font-weight:600;letter-spacing:0;text-transform:none">&middot; {{ props.date || 'EOD' }}</span></div>
      <div class="intern">
        <div class="it">
          <div class="k">Breadth A/D <span style="color:var(--green);font-weight:700">●</span></div>
          <div class="v" :style="{ color: adLineData.adv >= adLineData.dec ? 'var(--green)' : 'var(--red)' }">{{ adLineData.adv }} / {{ adLineData.dec }}</div>
        </div>
        <div class="it">
          <div class="k">% &gt; 200DMA</div>
          <div class="v">{{ typeof adLineData.above200dma === 'number' ? adLineData.above200dma + '%' : adLineData.above200dma }}</div>
        </div>
        <div class="it">
          <div class="k">McClellan Osc <span style="color:var(--green);font-weight:700">●</span></div>
          <div class="v" :style="{ color: adLineData.mcclellan >= 0 ? 'var(--green)' : 'var(--red)' }">{{ adLineData.mcclellanText }}</div>
        </div>
      </div>
      <div class="adline-wrap">
        <div class="adline-lab">AD Line Kumulatif (net advance-decline, akumulasi 22 sesi) <span style="color:var(--green)">● live</span></div>
        <div class="adline-chart">
          <svg :viewBox="`0 0 ${adLineData.W} ${adLineData.H}`" preserveAspectRatio="none">
            <line x1="0" :y1="adLineData.zeroY" :x2="adLineData.W" :y2="adLineData.zeroY" stroke="#2c4035" stroke-width="1" stroke-dasharray="3,3" />
            <path :d="adLineData.area" :fill="adLineData.color" opacity="0.12" stroke="none" />
            <path :d="adLineData.path" fill="none" :stroke="adLineData.color" stroke-width="1.6" />
            <circle :cx="adLineData.lastX" :cy="adLineData.lastY" r="3" :fill="adLineData.color" />
          </svg>
        </div>
        <div class="adline-axis">
          <span v-for="(lbl, i) in adLineData.axisLabels" :key="i">{{ lbl }}</span>
        </div>
      </div>
      <div class="csrc">
        AD Line {{ adLineData.adLatest >= 0 ? 'positif' : 'masih negatif' }} ({{ adLineData.adLatest >= 0 ? '+' : '' }}{{ adLineData.adLatest }}) — pulih {{ adLineData.chgFromTrough >= 0 ? '+' : '' }}{{ adLineData.chgFromTrough }} poin dari trough {{ adLineData.troughDate }} ({{ adLineData.troughVal }}). McClellan {{ adLineData.mcclellan >= 0 ? 'positif' : 'negatif' }} &rarr; momentum breadth {{ adLineData.mcclellan >= 0 ? 'mendukung' : 'melemahkan' }} pergerakan index saat ini.
      </div>
    </div>
    </div>
    <!-- 4. REGIME TREND CHART -->
    <DeskBriefPanel4 :macro-cycle="props.macroCycle" :fear-greed="props.fearGreed" :historical-scores="props.historicalScores" :ihsg-history="props.ihsgHistory" />
    <div class="grid span12">
    <!-- 5. SIGNAL CONFLUENCE -->
    <DeskBriefPanel5 :date="props.date" :conf-data="props.conf" />

    <!-- 6. SMART MONEY LENS -->
    <DeskBriefPanel6 :ffd="props.ffd" />
    </div>
    <!-- 7. SECTOR ROTATION -->
    <DeskBriefPanel7 :rrg-sector="props.rrgSector" :rrg-stocks="props.rrgStocks" />
    <div class="grid span12">
      <!-- 8. CATALYST CALENDAR (LEFT COLUMN) -->
      <DeskBriefCalendar class="span6" :catalysts="brief.catalysts" />

      <!-- 9. RISK MONITOR (RIGHT COLUMN) -->
      <DeskBriefPanel9 class="span6" :risk-data="props.riskData" />
    </div>
    <!-- 10. ANALYST TAKEAWAY (FULL WIDTH) -->
    <div class="card span12">
      <div class="chd"><div class="t"><b>10.</b>ANALYST TAKEAWAY</div></div>
      <div class="analyst-takeaway-content rich-text-content" style="font-size:12.5px;line-height:1.65;color:var(--ink2);text-align:justify;" v-html="cleanAnalystQuote"></div>
      <div class="byline" style="margin-top:16px">
        <img src="/favicon.png" alt="Avenir" style="width:32px;height:32px;border-radius:50%;object-fit:contain;background:#fff;" />
        <div><div class="nm">{{ brief.analyst.author }}</div><div class="rl">{{ brief.analyst.role }} · reviewed</div></div>
      </div>
      <div class="picks" v-if="brief.analyst.topPicks && brief.analyst.topPicks.length">
        <span class="pl">Top Picks</span>
        <span class="pk" v-for="t in brief.analyst.topPicks" :key="t">{{ t }}</span>
      </div>
    </div>

    <!-- 11. STOCK HEATMAP -->
    <DeskBriefHeatmap :sectors="brief.sectors" :sector-stocks="sectorStocks" />

    <!-- TOP MOVERS -->
    <DeskBriefTopMovers :top-movers="props.topMovers" />
  </div>
</div>





  </div>

  <!-- Regime Modal Popup -->
  <div v-if="showRegimeModal" class="db-modal-overlay" @click.self="showRegimeModal = false">
    <div class="db-modal">
      <h3 style="text-align:center;font-size:16px;margin-bottom:20px;font-weight:700">Breakdown Perhitungan Regime</h3>
      
      <div class="db-modal-item">
        <b>1. Price Trend (Momentum):</b> Skor <span :class="todayStance && todayStance.momentum_score >= 50 ? 'su' : 'sd'">{{ todayStance ? todayStance.momentum_score : 50 }}</span> Bobot 30% &rarr; {{ todayStance ? todayStance.momentum_score : 50 }} &times; 30% = <b>{{ ((todayStance ? todayStance.momentum_score : 50) * 0.3).toFixed(2) }}</b><br>
        <small>(Skor moderat, tren harga IHSG berada dalam fase konsolidasi atau transisi).</small>
      </div>
      
      <div class="db-modal-item">
        <b>2. Market Breadth:</b> Skor <span :class="todayStance && todayStance.breadth_score >= 50 ? 'su' : 'sd'">{{ todayStance ? todayStance.breadth_score : 50 }}</span> Bobot 25% &rarr; {{ todayStance ? todayStance.breadth_score : 50 }} &times; 25% = <b>{{ ((todayStance ? todayStance.breadth_score : 50) * 0.25).toFixed(2) }}</b><br>
        <small>(Perbandingan saham naik dan turun relatif seimbang di pasar).</small>
      </div>
      
      <div class="db-modal-item">
        <b>3. Flow (Foreign):</b> Skor <span :class="todayStance && todayStance.foreign_score >= 50 ? 'su' : 'sd'">{{ todayStance ? todayStance.foreign_score : 50 }}</span> Bobot 20% &rarr; {{ todayStance ? todayStance.foreign_score : 50 }} &times; 20% = <b>{{ ((todayStance ? todayStance.foreign_score : 50) * 0.2).toFixed(2) }}</b><br>
        <small>(Aliran dana asing cenderung netral atau mixed).</small>
      </div>
      
      <div class="db-modal-item">
        <b>4. Sector Rotation:</b> Skor <span :class="todayStance && todayStance.sector_score >= 50 ? 'su' : 'sd'">{{ todayStance ? todayStance.sector_score : 50 }}</span> Bobot 15% &rarr; {{ todayStance ? todayStance.sector_score : 50 }} &times; 15% = <b>{{ ((todayStance ? todayStance.sector_score : 50) * 0.15).toFixed(2) }}</b><br>
        <small>(Rotasi sektor berjalan mulus dengan partisipasi merata dari berbagai sektor).</small>
      </div>
      
      <div class="db-modal-item">
        <b>5. Volatility &amp; Liquidity:</b> Skor <span :class="todayStance && todayStance.rupiah_score >= 50 ? 'su' : 'sd'">{{ todayStance ? todayStance.rupiah_score : 50 }}</span> Bobot 10% &rarr; {{ todayStance ? todayStance.rupiah_score : 50 }} &times; 10% = <b>{{ ((todayStance ? todayStance.rupiah_score : 50) * 0.1).toFixed(2) }}</b><br>
        <small>(Kondisi likuiditas pasar dan volatilitas pada batas wajar).</small>
      </div>
      
      <div style="border-top:1px solid var(--line2); margin-top:15px; padding-top:15px; font-size:15px">
        <b>Total Final Score: <span style="color:var(--blue)">{{ todayStance ? todayStance.score.toFixed(2) : '50.00' }}</span></b>
      </div>
      
      <div style="text-align:right; margin-top:20px">
        <button @click="showRegimeModal = false" style="background:var(--blue); color:#fff; border:none; padding:8px 16px; border-radius:4px; font-weight:600; cursor:pointer">Tutup</button>
      </div>
    </div>
  </div>
  </component>
</template>

<style scoped>
.deskbrief-page {
  --bg:#070E0B; --bg2:#0B1310; --card:var(--bg); --card2:#13201B; --inset:#0B1310;
  --line:#1D2E26; --line2:#24382D; --line3:#2C4435;
  --ink:#E6EFE9; --ink2:#A3BBAE; --muted:#8DA79A; --faint:#5A7268;
  --green:#35D68F; --green2:#2BBF7E; --greend:#1F9E68; --greensoft:rgba(53,214,143,.12);
  --red:#F2596E; --redsoft:rgba(242,89,110,.12); --reddim:#A32F43;
  --amber:#E9B44C; --gold:#C9A227; --blue:#4EA8C9;
  --surface-control:#13201B; --surface-selected:#192A23; --track:#1D2E26;
  --ribbon-start:#13201B; --ribbon-end:#0E1714;
  --sans:'Inter','Segoe UI',system-ui,-apple-system,'Helvetica Neue',Arial,sans-serif;
  --mono:'Inter','Segoe UI',system-ui,-apple-system,'Helvetica Neue',Arial,sans-serif;
  --border: var(--line);
}
:global(html[data-theme='light'] .deskbrief-page) {
  --bg:#F5F7F5; --bg2:#FFFFFF; --card:#FFFFFF; --card2:#F8FAF8; --inset:#F0F4F0;
  --line:#E1E7E1; --line2:#D3DDD4; --line3:#B7C6B9;
  --ink:#17211A; --ink2:#36433A; --muted:#536157; --faint:#647168;
  --green:#16723A; --green2:#176333; --greend:#14532D; --greensoft:rgba(22,114,58,.10);
  --red:#B83A2B; --redsoft:rgba(184,58,43,.10); --reddim:#8F3025;
  --amber:#875400; --gold:#805D00; --blue:#1769AA;
  --surface-control:#F1F4F1; --surface-selected:#E5ECE6; --track:#D9E1DA;
  --ribbon-start:#EAF3EC; --ribbon-end:#F5F7F5;
}
*{margin:0;padding:0;box-sizing:border-box}
.deskbrief-page{--sans:'Inter','Segoe UI',system-ui,-apple-system,'Helvetica Neue',Arial,sans-serif;--mono:'Inter','Segoe UI',system-ui,-apple-system,'Helvetica Neue',Arial,sans-serif;background:var(--bg);font-family:var(--sans);font-size:13px;color:var(--ink);-webkit-font-smoothing:antialiased;width:100%;min-height:100vh;overflow-x:hidden;}
.num{font-variant-numeric:tabular-nums}
.pos{color:var(--green)}.neg{color:var(--red)}.amb{color:var(--amber)}
.dotr{width:6px;height:6px;border-radius:50%;display:inline-block}

.preview-banner {
  background: #facc15;
  color: #000;
  text-align: center;
  padding: 8px;
  font-weight: 700;
  font-size: 13px;
  letter-spacing: 0.05em;
}

/* ---------------- top nav ---------------- */
.nav{height:58px;background:var(--bg2);border-bottom:1px solid var(--line);display:flex;align-items:center;padding:0 26px;gap:30px}
.logo{display:flex;align-items:center;gap:9px;font-weight:700;font-size:18px;letter-spacing:.06em;color:var(--ink)}
.logo .mk{width:0;height:0;border-left:7px solid transparent;border-right:7px solid transparent;border-bottom:13px solid var(--green)}
.logo b{color:var(--green);font-weight:700}
.navlinks{display:flex;gap:22px;align-items:center}
.navlinks a{font-size:13px;color:var(--ink2);text-decoration:none;display:flex;align-items:center;gap:5px}
.navlinks a.active{color:var(--green);font-weight:600;position:relative}
.navlinks a.active::after{content:"";position:absolute;left:0;right:0;bottom:-19px;height:2px;background:var(--green)}
.navlinks .car{font-size:9px;color:var(--muted)}
.navright{margin-left:auto;display:flex;align-items:center;gap:14px}
.search{background:var(--surface-control);border:1px solid var(--line2);border-radius:18px;height:32px;width:128px;display:flex;align-items:center;gap:8px;padding:0 13px;font-size:12px;color:var(--muted)}
.userpill{background:var(--surface-control);border:1px solid var(--line2);border-radius:18px;height:32px;display:flex;align-items:center;gap:8px;padding:0 12px;font-size:12px;color:var(--ink2)}
.userpill .av{width:16px;height:16px;border-radius:50%;background:var(--blue)}
.bell{width:18px;height:18px;border:1.6px solid var(--muted);border-radius:6px 6px 0 0}

/* ---------------- page header ---------------- */
.phead {
  margin: 0 auto;
  padding: 18px 16px;
  background: var(--card);
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  border-bottom: 1px solid var(--line);
}
.crumb{font-size:11px;color:var(--muted);margin-bottom:7px}
.crumb b{color:var(--green)}
.ptitle{font-size:22px;font-weight:700;letter-spacing:-.01em;display:flex;align-items:center;gap:10px}
.ptitle .star{color:var(--faint);font-size:16px}
.ptitle .tk{font-size:11.5px;font-weight:700;color:var(--green);background:var(--greensoft);border:1px solid rgba(70,196,110,.3);padding:3px 9px;border-radius:5px;letter-spacing:.04em}
.psub{font-size:12px;color:var(--muted);margin-top:6px}
.phead .right{text-align:right;display:flex;flex-direction:column;align-items:flex-end;gap:11px}
.lastupd{font-size:11.5px;color:var(--muted)}.lastupd b{color:var(--ink2)}
.pbtns{display:flex;gap:9px}
.btn{font-size:12px;font-weight:600;border-radius:7px;padding:8px 13px;display:inline-flex;align-items:center;gap:7px;cursor:default}
.btn.green{background:transparent;border:1px solid var(--green2);color:var(--green)}
.btn.ghost{background:var(--surface-control);border:1px solid var(--line2);color:var(--ink2)}
.btn.dots{background:var(--surface-control);border:1px solid var(--line2);color:var(--muted);padding:8px 11px}

/* ---------------- hero band ---------------- */
.wrap {
  max-width: 1440px;
  margin: 0 auto;
  padding: 0 0 30px;
  margin-top: 18px;
}
.hero,
.hero.dh {
  background: var(--card);
  padding: 12px 14px;
  margin: 0 0 10px;
  display: grid;
  grid-template-columns: minmax(0, 220px) minmax(0, 1fr) minmax(0, 340px) !important;
  gap: 18px;
  position: relative;
  overflow: hidden;
  border: 1px solid var(--border);
  border-radius: 4px;
}

.hero::after {
  display: none
}
.vlab-verdict .lab{font-size:10px;letter-spacing:.18em;text-transform:uppercase;color:var(--muted);font-weight:600}
.vlab-verdict .big{font-size:34px;font-weight:700;color:var(--green);letter-spacing:-.01em;line-height:1.05;margin-top:8px}
.vlab-verdict .rev{display:inline-flex;align-items:center;gap:6px;margin-top:11px;font-size:10px;font-weight:600;color:var(--green);background:var(--greensoft);border:1px solid rgba(53,214,143,.3);padding:4px 9px;border-radius:20px}
.vlab-verdict .meta{margin-top:14px;display:flex;flex-direction:column;gap:7px}
.vlab-verdict .meta .m{display:flex;justify-content:space-between;font-size:11.5px;border-bottom:1px solid var(--line);padding-bottom:6px}
.vlab-verdict .meta .m:last-child{border-bottom:none}
.vlab-verdict .meta .k{color:var(--muted)}.vlab-verdict .meta .v{color:var(--ink);font-weight:600}
.hero-head .eye{font-size:10px;letter-spacing:.14em;text-transform:uppercase;color:var(--muted);font-weight:600}
.hero-head h2{font-size:16px;font-weight:700;color:var(--ink);margin-top:7px;line-height:1.35;letter-spacing:-.01em;max-width:none}
.hero-head p{font-size:12.5px;color:var(--ink2);line-height:1.6;margin-top:9px;max-width:none;text-align:justify;text-justify:inter-word;}
.hero-head .chips{display:flex;gap:7px;margin-top:14px;flex-wrap:wrap}
.kchip{font-size:10.5px;font-weight:600;color:var(--ink2);background:var(--surface-control);border:1px solid var(--line2);padding:5px 10px;border-radius:5px}
.hero-stats{display:flex;flex-direction:column;gap:11px;border-left:1px solid var(--line);padding-left:16px}
.hstat{display:flex;align-items:center;justify-content:space-between}
.hstat .l{display:flex;flex-direction:column}
.hstat .l .k{font-size:9.5px;letter-spacing:.1em;text-transform:uppercase;color:var(--muted);font-weight:600}
.hstat .l .s{font-size:10px;color:var(--faint);margin-top:2px}
.hstat .v{font-size:26px;font-weight:700;letter-spacing:-.01em}

/* ---------------- grid + cards ---------------- */
.grid{display:grid;grid-template-columns:repeat(12,1fr);gap:10px;background:transparent;margin-top:0}
.grid .grid{margin-top:0}
.card,.deskbrief-page :deep(.card){background:var(--card);
    border: 1px solid var(--border) !important;border-radius:4px !important;box-shadow:none !important;padding:12px !important;min-width:0;display:flex;flex-direction:column}
.span3{grid-column:span 4}.span4{grid-column:span 4}.span5{grid-column:span 5}
.span6{grid-column:span 6}.span7{grid-column:span 7}.span8{grid-column:span 8}.span12{grid-column:span 12}
.chd,.deskbrief-page :deep(.chd){display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px;margin-bottom:12px}
.chd-left,.deskbrief-page :deep(.chd-left){display:flex;flex-direction:column;gap:2px;flex:1;min-width:0}
.chd .t,.deskbrief-page :deep(.chd .t){font-size:12px;letter-spacing:.08em;text-transform:uppercase;color:var(--ink2);font-weight:700}
.chd .t b,.deskbrief-page :deep(.chd .t b){color:var(--muted);font-weight:700;margin-right:5px}
.chd .meta,.deskbrief-page :deep(.chd .meta){font-size:10.5px;color:var(--muted);display:flex;align-items:center;gap:6px}
.chd-scroll-arrows,.deskbrief-page :deep(.chd-scroll-arrows){display:inline-flex;align-items:center;gap:5px;margin-left:auto;flex-shrink:0}
.card-arrow-btn,.deskbrief-page :deep(.card-arrow-btn){width:26px;height:26px;border-radius:4px !important;background:var(--surface-control);border:1px solid var(--border);color:var(--muted);font-size:15px;font-weight:bold;line-height:1;display:inline-flex;align-items:center;justify-content:center;cursor:pointer;transition:all 0.18s ease;user-select:none}
.card-arrow-btn:hover:not(:disabled),.deskbrief-page :deep(.card-arrow-btn:hover:not(:disabled)){background:var(--green);color:var(--bg);border-color:var(--green)}
.card-arrow-btn:disabled,.deskbrief-page :deep(.card-arrow-btn:disabled){opacity:0.35;cursor:default}
.live{display:inline-flex;align-items:center;gap:5px;font-size:10.5px;color:var(--green);font-weight:600}
.live .d{width:6px;height:6px;border-radius:50%;background:var(--green)}
.toggles{display:flex;gap:4px}
.tg{font-size:10px;font-weight:600;color:var(--muted);padding:3px 7px;border-radius:4px;border:1px solid transparent}
.tg.on{background:var(--surface-selected);color:var(--ink);border-color:var(--line3)}
.csrc,.deskbrief-page :deep(.csrc){font-size:10.5px;color:var(--faint);margin-top:auto;padding-top:9px}

/* twin rings */
.regime-rings{display:flex;gap:10px;justify-content:space-between}
.regime-ring{flex:1;display:flex;flex-direction:column;align-items:center;gap:7px}
.regime-ring .rw{position:relative;width:96px;height:96px}
.regime-ring .rv{position:absolute;inset:0;display:flex;flex-direction:column;align-items:center;justify-content:center}
.regime-ring .rv .n{font-size:24px;font-weight:700;line-height:1}
.regime-ring .rv .o{font-size:9px;color:var(--muted)}
.regime-ring .rl{font-size:10px;letter-spacing:.08em;text-transform:uppercase;color:var(--muted);font-weight:700 !important;text-align:center}
.compbars{display:flex;flex-direction:column;gap:7px;margin-top:14px}
.cb{display:grid;grid-template-columns:96px 1fr 30px;align-items:center;gap:9px;font-size:10px}
.cb .n{color:var(--ink2)}
.cb .tr{height:5px;background:var(--track);border-radius:3px;overflow:hidden}
.cb .tr i{display:block;height:100%;border-radius:3px}
.cb .vv{text-align:right;color:var(--ink);font-weight:600}

/* snapshot multiples tiles */
.mtiles{display:grid;grid-template-columns:repeat(4,1fr);gap:9px}
.mt{background:var(--inset);border:1px solid var(--line);border-radius:8px;padding:11px 12px;position:relative}
.mt .k{font-size:9.5px;letter-spacing:.04em;text-transform:uppercase;color:var(--muted);font-weight:600}
.mt .v{font-size:19px;font-weight:700;margin-top:6px;color:var(--ink)}
.mt .s{font-size:9.5px;color:var(--faint);margin-top:3px}
.mt .dots{position:absolute;top:11px;right:11px;display:flex;gap:2px}
.mt .dots i{width:5px;height:5px;border-radius:50%}
.mt .tag{font-size:8px;font-weight:700;letter-spacing:.04em;text-transform:uppercase;margin-top:6px;display:inline-block}
.t-cheap{color:var(--green)}.t-fair{color:var(--amber)}.t-rich{color:var(--red)}

/* matrix scatter */
.scatterwrap{flex:1;display:flex;flex-direction:column}
.qlegend{display:flex;flex-wrap:wrap;gap:6px 12px;margin-top:8px;font-size:10px;color:var(--ink2)}
.qlegend span{display:flex;align-items:center;gap:5px}
.qlegend i{width:8px;height:8px;border-radius:50%}

/* tables (peer / movers style) */
.tbl{width:100%;border-collapse:collapse;font-size:12px}
.tbl th{text-align:right;font-size:9px;letter-spacing:.06em;text-transform:uppercase;color:var(--muted);font-weight:600;padding:7px 8px;border-bottom:1px solid var(--line2)}
.tbl th:first-child,.tbl td:first-child{text-align:left}
.tbl td{text-align:right;padding:8px 8px;border-bottom:1px solid var(--line);color:var(--ink2)}
.tbl tr:last-child td{border-bottom:none}
.tbl .tk{font-weight:700;color:var(--ink)}
.tbl tr.me td{background:rgba(70,196,110,.06)}
.tbl tr.me .tk{color:var(--green)}
.heat{border-radius:4px;padding:3px 7px;font-weight:600;color:#0A0A0A;display:inline-block;min-width:40px}

/* dupont */
.dupont{display:flex;align-items:stretch;gap:6px}
.dp{flex:1;background:var(--inset);border:1px solid var(--line);border-radius:7px;padding:9px 6px;text-align:center}
.dp .k{font-size:8px;letter-spacing:.03em;text-transform:uppercase;color:var(--muted);font-weight:600;line-height:1.2}
.dp .v{font-size:17px;font-weight:700;margin-top:5px}
.dp .nn{font-size:8px;color:var(--faint);margin-top:2px}
.dpop{display:flex;align-items:center;color:var(--muted);font-size:14px;font-weight:700}

/* ledger / rows */
.rows{display:flex;flex-direction:column}
.rw2{display:flex;align-items:center;justify-content:space-between;gap:10px;padding:7px 0;border-bottom:1px solid var(--line);font-size:11.5px}
.rw2:last-child{border-bottom:none}
.rw2 .k{color:var(--ink2)}.rw2 .k small{display:block;color:var(--faint);font-size:9px;margin-top:1px}
.rw2 .v{font-weight:600;color:var(--ink);white-space:nowrap}
.flagchip{font-size:8.5px;font-weight:700;letter-spacing:.03em;text-transform:uppercase;padding:3px 8px;border-radius:4px}
.fc-ok{background:var(--greensoft);color:var(--green)}.fc-watch{background:rgba(217,155,62,.14);color:var(--amber)}.fc-risk{background:var(--redsoft);color:var(--red)}

/* impact dots */
.idots{display:inline-flex;gap:3px;align-items:center}
.idots i{width:5px;height:5px;border-radius:50%}

/* note strip */
.note,.deskbrief-page :deep(.note){background:var(--greensoft);border:1px solid rgba(53,214,143,.2);border-radius:0;padding:9px 11px;font-size:11px;line-height:1.5;color:var(--ink2);margin-top:12px}
.note b,.deskbrief-page :deep(.note b){color:var(--green)}
.note.warn,.deskbrief-page :deep(.note.warn){background:var(--redsoft);border-color:rgba(242,89,110,.2)}
.note.warn b,.deskbrief-page :deep(.note.warn b){color:var(--red)}

/* mini bars */
.minibars{display:flex;align-items:flex-end;gap:8px;height:74px;margin-top:4px}
.minibars .b{flex:1;display:flex;flex-direction:column;align-items:center;gap:5px;justify-content:flex-end;height:100%}
.minibars .b .bar{width:62%;border-radius:3px 3px 0 0}
.minibars .b .lb{font-size:8.5px;color:var(--muted)}
.minibars .b .vv{font-size:8.5px;color:var(--ink2);font-weight:600}

/* heat grid (reverse dcf) */
.hgrid{display:grid;grid-template-columns:auto repeat(4,1fr);gap:4px;font-size:10px;margin-top:4px}
.hgrid .hh{text-align:center;color:var(--muted);font-weight:600;font-size:9px;padding:3px 0}
.hgrid .hl{display:flex;align-items:center;color:var(--muted);font-weight:600;font-size:9px}
.hgrid .hc{text-align:center;padding:7px 2px;border-radius:4px;font-weight:700;color:#0A0A0A}

/* implied rows */
.imp{display:flex;flex-direction:column}
.impr{display:grid;grid-template-columns:1fr auto;gap:6px;align-items:baseline;padding:8px 0;border-bottom:1px solid var(--line)}
.impr:last-child{border-bottom:none}
.impr .il{font-size:11px;color:var(--ink2)}.impr .il small{display:block;color:var(--faint);font-size:9px;margin-top:1px}
.impr .iv{text-align:right;font-size:15px;font-weight:700;color:var(--ink)}
.impr .iv span{display:block;font-size:9px;font-weight:600;margin-top:1px}

/* scenario */
.scen{display:flex;flex-direction:column;gap:10px}
.sc{display:grid;grid-template-columns:54px 1fr 84px;align-items:center;gap:10px}
.sc .nm{font-size:10px;font-weight:700;letter-spacing:.04em;text-transform:uppercase}
.sc .track{height:26px;background:var(--inset);border-radius:6px;position:relative;overflow:hidden}
.sc .fill{position:absolute;top:0;bottom:0;border-radius:6px;display:flex;align-items:center;padding:0 9px;font-size:10px;font-weight:600;color:#0A0A0A}
.sc .tp{text-align:right;font-size:13px;font-weight:700;color:var(--ink)}
.sc .tp small{display:block;font-size:9px;font-weight:600;color:var(--muted);margin-top:1px}

/* verdict full */
.vfull{display:grid;grid-template-columns:1.5fr 1fr 1fr;gap:22px}
.vfull .lead{font-size:15px;line-height:1.6;color:var(--ink2)}
.vfull .lead b{color:var(--ink)}
.vfull h4{font-size:10px;letter-spacing:.12em;text-transform:uppercase;color:var(--muted);font-weight:700;margin-bottom:11px}
.vlist{display:flex;flex-direction:column;gap:9px}
.vli{display:flex;gap:9px;font-size:11.5px;color:var(--ink2);line-height:1.4}
.vli .mk{width:5px;height:5px;border-radius:50%;background:var(--green);margin-top:6px;flex-shrink:0}
.vli.w .mk{background:var(--red)}
.byline{display:flex;align-items:center;gap:10px;margin-top:16px;padding-top:14px;border-top:1px solid var(--line)}
.byline .av{width:32px;height:32px;border-radius:50%;background:var(--green2);color:#0A0A0A;display:flex;align-items:center;justify-content:center;font-size:11px;font-weight:700}
.byline .nm{font-size:12px;font-weight:600;color:var(--ink)}.byline .rl{font-size:10px;color:var(--muted)}
.picks{display:flex;align-items:center;gap:7px;margin-top:14px;flex-wrap:wrap}
.picks .pl{font-size:9px;letter-spacing:.1em;text-transform:uppercase;color:var(--muted);font-weight:700;margin-right:4px}
.picks .pk{font-size:11px;font-weight:700;color:var(--green);background:var(--greensoft);border:1px solid rgba(70,196,110,.25);padding:4px 10px;border-radius:5px}

/* footer */
.foot{padding:18px 26px 30px;border-top:1px solid var(--line);display:flex;justify-content:space-between;align-items:flex-end;margin-top:8px}
.foot .dis{font-size:10px;color:var(--faint);line-height:1.6;max-width:620px}
.foot .src{font-size:10.5px;color:var(--muted);display:flex;align-items:center;gap:9px}
.foot .src b{color:var(--green);font-weight:700}
.foot .src .d{width:6px;height:6px;border-radius:50%;background:var(--green)}

/* ===== nav dropdown (Market Intelligence) ===== */
.dropdown{position:absolute;top:56px;left:150px;width:278px;background:var(--card2);border:1px solid var(--line2);border-radius:10px;padding:7px;box-shadow:0 24px 60px rgba(0,0,0,.2);z-index:60}
.dditem{padding:10px 12px;border-radius:8px}
.dditem.active{background:var(--surface-selected)}
.dditem .t{font-size:13px;font-weight:600;color:var(--ink);display:flex;align-items:center}
.dditem.active .t{color:var(--green)}
.dditem .d{font-size:10.5px;color:var(--muted);margin-top:2px}
.soon{font-size:8px;color:var(--amber);font-weight:700;letter-spacing:.06em;text-transform:uppercase;margin-left:auto;border:1px solid rgba(217,155,62,.35);padding:2px 6px;border-radius:4px}

/* ===== hero (stance / headline / macro) ===== */
.mstance .lab{font-size:10px;letter-spacing:.14em;text-transform:uppercase;color:var(--muted);font-weight:600}
.mstance .big{font-size:20px;font-weight:700;color:var(--green);margin-top:8px;line-height:1.15;letter-spacing:-.01em}
.mstance .meta{margin-top:14px;display:flex;flex-direction:column;gap:8px}
.mstance .m{display:flex;flex-direction:column;gap:4px;font-size:12px;border-bottom:none;padding-bottom:0}
.mstance .k{font-size:10px;letter-spacing:.12em;text-transform:uppercase;color:var(--muted);font-weight:600}
.mstance .v{font-size:26px;font-weight:700;line-height:1.1;font-variant-numeric:tabular-nums}
.mstance .v-denom{font-size:13px;font-weight:600;color:var(--muted)}
.macros{display:flex;flex-direction:column;border-left:1px solid var(--line);padding-left:16px;justify-content:flex-start}
.macro{display:flex;align-items:center;justify-content:space-between;padding:10px 0;border-bottom:1px solid var(--line);gap:14px;cursor:pointer;transition:background .12s}
.macro:hover{background:rgba(255,255,255,.02)}
.macro:last-child{border-bottom:none}
.macro .l{flex:1;min-width:0}
.macro .r{display:flex;align-items:center;gap:8px;flex-shrink:0}
.macro-warn{display:inline-flex;align-items:center;justify-content:center;width:16px;height:16px;border-radius:50%;
  background:rgba(217,155,62,.16);color:var(--amber);font-size:10px;font-weight:700;border:1px solid rgba(217,155,62,.4)}
.macro-chev{color:var(--faint);font-size:11px}

/* Modal histori macro */
.macro-modal-bg{display:none;position:fixed;inset:0;background:rgba(0,0,0,.7);z-index:200;align-items:center;justify-content:center}
.macro-modal-bg.open{display:flex}
.macro-modal{background:var(--card);border:1px solid var(--line2);border-radius:12px;padding:22px;width:700px;max-width:94vw;max-height:85vh;overflow-y:auto}
.macro-modal h3{font-size:14px;font-weight:700;color:var(--ink);margin:0 0 4px;display:inline-block}
.macro-modal .sub{font-size:11px;color:var(--faint);margin-bottom:14px}
.macro-modal-close{float:right;cursor:pointer;color:var(--faint);font-size:18px;line-height:1}
.macro-modal-close:hover{color:var(--ink)}
.macro-dummy-tag{display:inline-block;font-size:9px;font-weight:700;letter-spacing:.06em;color:#0A0A0A;
  background:var(--amber);padding:2px 7px;border-radius:4px;margin-left:8px;vertical-align:middle}
.macro-range-toggle{display:flex;gap:6px;margin-bottom:14px}
.macro-range-toggle button{background:var(--surface-control);border:1px solid var(--line3);color:var(--ink2);
  padding:5px 13px;border-radius:6px;font-size:11px;font-weight:600;cursor:pointer;font-family:var(--sans)}
.macro-range-toggle button.on{background:var(--surface-selected);color:var(--green);border-color:var(--green2)}
.macro-linechart{position:relative;height:220px;margin:6px 0 4px}
.macro-linechart svg{width:100%;height:100%;overflow:visible}
.macro-lc-tip{position:absolute;background:var(--card2);border:1px solid var(--line2);border-radius:6px;
  padding:6px 9px;font-size:10.5px;color:var(--ink2);pointer-events:none;white-space:nowrap;
  transform:translate(-50%,-115%);display:none;z-index:10}
.macro-lc-tip b{color:var(--ink)}
.macro-lc-axis{display:flex;justify-content:space-between;font-size:9px;color:var(--faint);margin-top:6px}
.macro-modal-note{font-size:10px;color:var(--faint);line-height:1.5;border-top:1px solid var(--line);padding-top:12px;margin-top:14px}
.macro-modal-note b{color:var(--amber)}
.macro .l .k{font-size:10px;letter-spacing:.08em;text-transform:uppercase;color:var(--muted);font-weight:600;display:flex;align-items:center;gap:7px}
.macro .l .k .ic{width:13px;height:13px;border:1.4px solid var(--muted);border-radius:3px}
.macro .l .s{font-size:10.5px;color:var(--faint);margin-top:3px}
.macro .v{font-size:18px;font-weight:700}

/* ===== key drivers ===== */
.kd{display:flex;flex-direction:column}
.kdr{display:flex;align-items:center;gap:11px;padding:8.5px 0;border-bottom:1px solid var(--line)}
.kdr:last-child{border-bottom:none}
.kdr .rk{font-size:11.5px;color:var(--faint);font-weight:700;width:13px;flex-shrink:0}
.kdr .bd{flex:1;min-width:0}
.kdr .t{font-size:12.5px;font-weight:600;color:var(--ink);line-height:1.25}
.kdr .c{font-size:10px;color:var(--muted);text-transform:uppercase;letter-spacing:.05em;margin-top:3px}
.kdr .imp{display:flex;align-items:center;gap:8px;flex-shrink:0}
.kdr .lvl{font-size:10px;font-weight:700;text-transform:uppercase;width:54px;text-align:right}
.idots3{display:inline-flex;gap:2px}.idots3 i{width:6px;height:6px;border-radius:50%}

/* ===== cross-asset ===== */
.idx3{display:grid;grid-template-columns:repeat(3,1fr);gap:8px}
.idxc{background:var(--bg);border:1px solid var(--border);border-radius:4px;padding:10px 11px}
.idxc .k{font-size:10px;color:var(--muted);font-weight:600;display:flex;align-items:center;gap:5px}
.idxc .v{font-size:15.5px;font-weight:700;margin-top:5px}
.idxc .c{font-size:10px;font-weight:600;margin-top:1px}
.oalbl{font-size:10px;color:var(--faint);text-transform:uppercase;letter-spacing:.08em;margin:13px 0 8px;font-weight:600}
.oa{display:grid;grid-template-columns:repeat(4,1fr);gap:8px}
.oa .k{font-size:10px;color:var(--muted);text-transform:uppercase;letter-spacing:.03em;font-weight:600}
.oa .v{font-size:13px;font-weight:700;margin-top:4px}
.oa .c{font-size:10px;font-weight:600;margin-top:1px}

/* ===== smart money ===== */
.smstats{display:grid;grid-template-columns:repeat(3,1fr);gap:8px;margin-top:11px}
.sms{background:var(--inset);border:1px solid var(--line);border-radius:8px;padding:9px 10px}
.sms .k{font-size:10px;color:var(--muted);text-transform:uppercase;letter-spacing:.03em;font-weight:600}
.sms .v{font-size:15px;font-weight:700;margin-top:4px}
.sms .s{font-size:10px;color:var(--faint);margin-top:1px}

/* ===== sector heatmap ===== */
.sheat{display:grid;grid-template-columns:repeat(auto-fit,minmax(70px,1fr));gap:6px}
.sh{border-radius:6px;padding:9px 9px}
.sh .n{font-size:9.5px;font-weight:600;color:#0A0A0A;line-height:1.15;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.sh .p{font-size:12px;font-weight:700;color:#0A0A0A;margin-top:3px}
.scale{display:flex;justify-content:space-between;font-size:9px;color:var(--muted);margin-top:11px}

/* ===== calendar ===== */
.caltabs{display:flex;gap:16px;border-bottom:1px solid var(--line);margin-bottom:6px}
.caltab{font-size:11px;font-weight:600;color:var(--muted);padding-bottom:8px}
.caltab.on{color:var(--green);border-bottom:2px solid var(--green)}
.cal2{width:100%;border-collapse:collapse;font-size:11px}
.cal2-wrap{width:100%;overflow-x:auto;-webkit-overflow-scrolling:touch}
.cal2 th{text-align:left;font-size:8px;color:var(--muted);text-transform:uppercase;letter-spacing:.06em;font-weight:600;padding:6px 5px}
.cal2 th:last-child,.cal2 td:last-child{text-align:right}
.cal2 td{padding:8px 5px;border-top:1px solid var(--line);color:var(--ink2)}
.cal2 .dt{color:var(--muted);white-space:nowrap;font-size:10px}
.cal2 .ev{color:var(--ink);font-weight:500}
.viewall{font-size:11px;color:var(--green);font-weight:600;margin-top:11px}

/* ===== risk monitor ===== */
.risk{display:flex;flex-direction:column}
.rkr{display:flex;align-items:center;justify-content:space-between;padding:7px 0;border-bottom:1px solid var(--line);font-size:11.5px}
.rkr:last-child{border-bottom:none}
.rkr .n{color:var(--ink2)}
.rkr .lvl{display:flex;align-items:center;gap:7px;font-size:10px;font-weight:700;text-transform:uppercase}
.lvl-low .dt,.lvl-med .dt,.lvl-high .dt{width:7px;height:7px;border-radius:50%;display:inline-block}
.lvl-low{color:var(--green)}.lvl-low .dt{background:var(--green)}
.lvl-med{color:var(--amber)}.lvl-med .dt{background:var(--amber)}
.lvl-high{color:var(--red)}.lvl-high .dt{background:var(--red)}
.rkidx{display:flex;align-items:flex-end;justify-content:space-between;margin-top:13px;padding-top:12px;border-top:1px solid var(--line2)}
.rkidx .lab{font-size:9.5px;color:var(--muted);text-transform:uppercase;letter-spacing:.06em;font-weight:600}
.rkidx .v{font-size:24px;font-weight:700;color:var(--gold)}
.rkbar{height:6px;background:var(--inset);border-radius:4px;margin-top:9px;overflow:hidden}
.rkbar i{display:block;height:100%;background:var(--gold);border-radius:4px}

/* ===== top movers ===== */
.movers{display:grid;grid-template-columns:1fr 1fr;gap:28px}
.movers > div {min-width: 0;}
.movhd{font-size:10px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;margin-bottom:8px;display:flex;align-items:center;gap:7px}
.mvr{display:flex;align-items:center;gap:10px;padding:7px 0;border-bottom:1px solid var(--line);font-size:11.5px}
.mvr:last-child{border-bottom:none}
.mvr .rk{font-size:10px;color:var(--faint);width:12px;flex-shrink:0}
.mvr .tk{font-weight:700;color:var(--ink);width:46px;flex-shrink:0}
.mvr .nm{color:var(--muted);font-size:10px;flex:1;overflow:hidden;white-space:nowrap;text-overflow:ellipsis;min-width:0}
.mvr .pr{color:var(--ink2);font-variant-numeric:tabular-nums;width:54px;text-align:right;flex-shrink:0}
.mvr .ch{font-weight:700;width:62px;text-align:right;flex-shrink:0}

/* what changed ribbon */
.changed-card{background:var(--card);border:1px solid var(--border);border-radius:4px;overflow:hidden}
.changed{display:flex;align-items:stretch;background:var(--card);border:none;border-radius:0;padding:11px 4px;overflow-x:auto;-webkit-overflow-scrolling:touch}
.changed .lab{font-size:9px;letter-spacing:.13em;text-transform:uppercase;color:var(--green);font-weight:700;padding:0 16px;border-right:1px solid var(--line);white-space:nowrap;display:flex;align-items:center;gap:7px}
.changed .lab .pulse{width:7px;height:7px;border-radius:50%;background:var(--green)}
.chg{display:flex;flex-direction:column;gap:3px;padding:0 17px;border-right:1px solid var(--line);justify-content:center}
.chg:last-child{border-right:none}
.chg .k{font-size:8.5px;color:var(--muted);text-transform:uppercase;letter-spacing:.04em}
.chg .v{font-size:12px;font-weight:700;color:var(--ink);display:flex;align-items:center;gap:6px;white-space:nowrap}
.chg .v .ar{font-size:12px}

/* regime components */
.rcomp{display:flex;flex-wrap:wrap;gap:5px;margin-top:12px}
.rc{font-size:9px;font-weight:700;padding:3px 7px;border-radius:4px;display:flex;align-items:center;gap:4px;background:var(--inset);border:1px solid var(--line)}
.rc.up{color:var(--green)}.rc.dn{color:var(--amber)}
.traj{font-size:10px;color:var(--muted);margin-top:10px}.traj b{color:var(--green)}

/* change tag on drivers */
.ctag{font-size:7.5px;font-weight:700;letter-spacing:.03em;text-transform:uppercase;padding:2px 5px;border-radius:3px;margin-left:7px;vertical-align:middle}
.ct-up{background:var(--redsoft);color:var(--red)}
.ct-flip{background:var(--greensoft);color:var(--green)}

/* internals */
.intern{display:grid;grid-template-columns:repeat(3,1fr);gap:7px;margin-top:10px}
.adline-wrap{margin-top:12px;padding-top:12px;border-top:1px solid var(--line)}
.adline-lab{font-size:9px;letter-spacing:.06em;text-transform:uppercase;color:var(--faint);font-weight:700;margin-bottom:6px}
.adline-chart{height:64px;position:relative}
.adline-chart svg{width:100%;height:100%;overflow:visible}
.adline-axis{display:flex;justify-content:space-between;font-size:8px;color:var(--faint);margin-top:4px}
.intern .it{background:var(--bg);border:1px solid var(--border);border-radius:4px;padding:8px 9px}
.intern .k{font-size:7.5px;color:var(--muted);text-transform:uppercase;letter-spacing:.03em;font-weight:600}
.intern .v{font-size:12.5px;font-weight:700;margin-top:3px}

/* confluence matrix */
.conf{width:100%;border-collapse:collapse;font-size:11.5px}
.conf th{text-align:center;font-size:8.5px;letter-spacing:.03em;text-transform:uppercase;color:var(--muted);font-weight:600;padding:7px 5px;border-bottom:1px solid var(--line2)}
.conf th:first-child{text-align:left}
.conf td{text-align:center;padding:9px 5px;border-bottom:1px solid var(--line)}
.conf tr:last-child td{border-bottom:none}
.conf .sct{text-align:left;font-weight:600;color:var(--ink)}
.conf .sct small{display:block;color:var(--faint);font-size:9px;font-weight:400}
.conf .sig{font-size:12px;font-weight:700}
.sig-up{color:var(--green)}.sig-dn{color:var(--red)}.sig-neu{color:var(--muted)}
.confscore{font-size:8.5px;font-weight:700;letter-spacing:.03em;text-transform:uppercase;padding:4px 8px;border-radius:5px;white-space:nowrap}
.cs-strong{background:var(--greensoft);color:var(--green)}
.cs-mod{background:rgba(217,155,62,.14);color:var(--amber)}
.cs-avoid{background:var(--redsoft);color:var(--red)}

/* smart money lens */
.smlens{display:flex;flex-direction:column;gap:13px}
.smlblock .h{font-size:9.5px;font-weight:700;letter-spacing:.03em;text-transform:uppercase;margin-bottom:7px;display:flex;align-items:center;gap:7px}
.smlrow{display:flex;align-items:center;gap:9px;padding:7px 0;border-bottom:1px solid var(--line);font-size:11.5px}
.smlrow:last-child{border-bottom:none}
.smlrow .tk{font-weight:700;color:var(--ink);width:46px}
.smlrow .px{width:56px;text-align:right;font-variant-numeric:tabular-nums;font-size:11px}
.smlrow .fl{flex:1;text-align:right;font-size:10.5px;font-weight:600}
.smlrow .nt{font-size:9px;color:var(--muted);width:84px;text-align:right}

/* mover flow flag */
.mvr .ff{font-size:10px;font-weight:700;width:14px;text-align:center;flex-shrink:0}
.ff-ok{color:var(--green)}.ff-warn{color:var(--amber)}

.phead {
  margin: 0 auto;
  padding: 18px 16px;
  background: var(--bg);
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  border-bottom: 1px solid var(--line);
}
.phead .ptitle {
  font-size: 20px;
  font-weight: 800;
  color: var(--ink);
  letter-spacing: -0.02em;
  display: flex;
  align-items: center;
  gap: 8px;
}
.phead .psub {
  font-size: 11px;
  color: var(--ink2);
  margin-top: 4px;
}
.wrap {
  max-width: 1360px;
  margin-top: 18px;
  padding: 0 16px 30px;
}

/* tabel dirapatkan, selaras dengan terminal */
.deskbrief-page :deep(table){font-size:11.5px}
.deskbrief-page :deep(table th){font-size:9.5px;letter-spacing:.07em}
.deskbrief-page :deep(table td),.deskbrief-page :deep(table th){padding:5px 8px}

/* scroll dalam card & scrollbar tipis selaras Avenir Terminal */
.deskbrief-page :deep(.table-scroll-wrapper),
.deskbrief-page :deep(.qt-scroll) {
  width: 100%;
  max-height: 350px;
  overflow-y: auto;
  overflow-x: auto;
  scrollbar-width: thin;
  scrollbar-color: color-mix(in srgb, var(--green) 30%, transparent) transparent;
  -webkit-overflow-scrolling: touch;
  margin-bottom: 4px;
  box-sizing: border-box;
}
.deskbrief-page :deep(.table-scroll-wrapper::-webkit-scrollbar),
.deskbrief-page :deep(.qt-scroll::-webkit-scrollbar) {
  width: 5px;
  height: 5px;
}
.deskbrief-page :deep(.table-scroll-wrapper::-webkit-scrollbar-thumb),
.deskbrief-page :deep(.qt-scroll::-webkit-scrollbar-thumb) {
  background: color-mix(in srgb, var(--green) 30%, transparent);
  border-radius: 4px !important;
}
.deskbrief-page :deep(.table-scroll-wrapper::-webkit-scrollbar-track),
.deskbrief-page :deep(.qt-scroll::-webkit-scrollbar-track) {
  background: transparent;
}
.deskbrief-page :deep(.card),
.deskbrief-page :deep(.rrglegend),
.deskbrief-page :deep(.p4dd-menu),
.deskbrief-page :deep(.stmap-list-wrap),
.deskbrief-page :deep(.stmap-table-responsive),
.deskbrief-page :deep(.changed) {
  scrollbar-width: thin;
  scrollbar-color: var(--border, #24362C) transparent;
}
.deskbrief-page :deep(*::-webkit-scrollbar){width:7px;height:7px}
.deskbrief-page :deep(*::-webkit-scrollbar-thumb){background:var(--border, #24362C);border-radius:4px}
.deskbrief-page :deep(*::-webkit-scrollbar-track){background:transparent}

/* calendar impact subline */
.imp-sub{font-size:9px;color:var(--muted);margin-top:3px;line-height:1.35}
.imp-sub b{color:var(--green);font-weight:600}

@media screen and (max-width: 1280px) {
  .span3, .span4 {
    grid-column: span 6;
  }
}

@media screen and (max-width: 1250px) {
  .hero, .hero.dh {
    grid-template-columns: minmax(0,200px) minmax(0,1fr) !important;
  }
  .macros {
    grid-column: 1 / -1;
    border-left: none;
    padding-left: 0;
    border-top: 1px solid var(--line);
    padding-top: 12px;
    margin-top: 4px;
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(168px, 1fr));
    gap: 0 18px;
  }
}


@media screen and (max-width: 1024px) {
  .span3, .span4, .span5, .span6, .span7, .span8, .span12 {
    grid-column: 1 / -1;
    width: 100%;
  }
  .movers {
    grid-template-columns: 1fr;
  }
  .cal2 {
    display: block;
    width: 100%;
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
    white-space: nowrap;
  }
}

@media screen and (max-width: 859px) {
  .span3, .span4, .span5, .span6, .span7, .span8, .span12 {
    grid-column: 1 / -1;
    width: 100%;
  }
  .phead {
    padding: 10px 12px;
    flex-direction: column;
    gap: 10px;
  }
  .phead .right {
    text-align: left;
    align-items: flex-start;
  }
  .hero, .hero.dh {
    display: block !important;
    padding: 12px !important;
  }
  .hero-stats, .macros {
    border-left: none;
    padding-left: 0;
    margin-top: 12px;
    border-top: 1px solid var(--line);
    padding-top: 12px;
  }
  .macros {
    display: block;
  }
  .ptitle {
    font-size: 18px;
  }
  .mstance .big {
    font-size: 18px;
  }
  .macro .v {
    font-size: 16px;
  }
  .hero-head h2 {
    font-size: 15px;
  }
  .hero-head p,
  .hero-subheadline {
    font-size: 12px !important;
  }
  .chd .t, .deskbrief-page :deep(.chd .t) {
    font-size: 11.5px;
  }
  .mstance .m {
    display: block;
  }
  .mstance .m .v {
    display: block;
    text-align: left;
    font-size: 24px;
    margin-top: 2px;
  }
  .idx3, .oa, .intern, .smstats, .sheat {
    grid-template-columns: repeat(2, 1fr);
  }
  .deskbrief-page :deep(.stmap-head),
  .deskbrief-page :deep(.p6bar),
  .deskbrief-page :deep(.p4range-sel) {
    flex-wrap: wrap;
  }
  .deskbrief-page :deep(.stmap-head .seg),
  .deskbrief-page :deep(.p6range) {
    margin-left: 0;
    text-align: left;
  }
}

/* Regime Modal CSS */
.db-modal-overlay {
  position: fixed;
  top: 0; left: 0; right: 0; bottom: 0;
  background: rgba(0,0,0,0.7);
  z-index: 9999;
  display: flex;
  align-items: center;
  justify-content: center;
}
.db-modal {
  background: var(--card);
  border: 1px solid var(--line2);
  border-radius: 8px;
  width: 90%;
  max-width: 500px;
  padding: 24px;
  color: var(--ink);
  box-shadow: 0 10px 25px rgba(0,0,0,0.5);
}
.db-modal-item {
  margin-bottom: 12px;
  font-size: 13px;
  line-height: 1.5;
}
.db-modal-item b {
  color: var(--ink);
}
.db-modal-item small {
  color: var(--muted);
  display: block;
  margin-top: 2px;
}
.su { color: var(--green); font-weight: 700; }
.sd { color: var(--amber); font-weight: 700; }

.deskbrief-page .num,
.deskbrief-page .tk,
.deskbrief-page .ticker,
.deskbrief-page .price { font-family: var(--mono); font-variant-numeric: tabular-nums; }

/* Hanya untuk merapikan jarak antar paragraf dari AI */
:deep(.hero-subheadline p),
:deep(.regime-explanation-content p),
:deep(.analyst-takeaway-content p) {
  margin-bottom: 12px; /* Beri jarak antar paragraf */
}

/* Menghilangkan margin di paragraf terakhir agar tidak ada ruang kosong berlebih di bawah */
:deep(.hero-subheadline p:last-child),
:deep(.regime-explanation-content p:last-child),
:deep(.analyst-takeaway-content p:last-child) {
  margin-bottom: 0; 
}

/* Responsive typography: Desk Brief only */
@media screen and (max-width: 767px) {
  .wrap {
    padding: 0 10px 30px;
  }
  .card, .deskbrief-page :deep(.card) {
    padding: 14px 14px 16px !important;
  }
  .deskbrief-page {
    font-size: 13px;
  }
  .deskbrief-page h1 {
    font-size: 25px !important;
  }
  .deskbrief-page h2 {
    font-size: 20px !important;
  }
  .deskbrief-page h3 {
    font-size: 16px !important;
  }
}

@media screen and (min-width: 768px) and (max-width: 1024px) {
  .deskbrief-page {
    font-size: 14px;
  }
  .deskbrief-page h1 {
    font-size: 28px !important;
  }
  .deskbrief-page h2 {
    font-size: 22px !important;
  }
  .deskbrief-page h3 {
    font-size: 18px !important;
  }
}

@media screen and (min-width: 1025px) {
  .deskbrief-page {
    font-size: 14px;
  }
  .deskbrief-page h1 {
    font-size: 31px !important;
  }
  .deskbrief-page h2 {
    font-size: 25px !important;
  }
  .deskbrief-page h3 {
    font-size: 20px !important;
  }
}

</style>

<style>
@media print {
  nav, header, footer, [class*="footer"], .nav, .foot, .pbtns, .dropdown, .phead { display: none !important; }
  .deskbrief-page { 
    width: 100% !important; 
    background: var(--bg) !important; 
    color: var(--ink) !important;
  }
  .wrap { padding: 0 !important; }
  
  * {
    -webkit-print-color-adjust: exact !important;
    print-color-adjust: exact !important;
    color-adjust: exact !important;
  }
  
  /* Prevent awkward page breaks */
  .hero, .card, .phead { 
    page-break-inside: avoid !important; 
    break-inside: avoid !important; 
  }
}

b, strong { font-weight: 700 !important; }
.deskbrief-page .rich-text-content,
.deskbrief-page .rich-text-content *,
.deskbrief-page .analyst-takeaway-content,
.deskbrief-page .analyst-takeaway-content * {
  background: transparent !important;
  background-color: transparent !important;
}
.deskbrief-page .rich-text-content p,
.deskbrief-page .analyst-takeaway-content p { margin-bottom: 0.75rem !important; line-height: 1.6 !important; }
.deskbrief-page .rich-text-content p:last-child,
.deskbrief-page .analyst-takeaway-content p:last-child { margin-bottom: 0 !important; }
.deskbrief-page .rich-text-content ul,
.deskbrief-page .analyst-takeaway-content ul { list-style-type: disc !important; margin-left: 1.25rem !important; margin-bottom: 0.75rem !important; }
.deskbrief-page .rich-text-content ol,
.deskbrief-page .analyst-takeaway-content ol { list-style-type: decimal !important; margin-left: 1.25rem !important; margin-bottom: 0.75rem !important; }
.deskbrief-page .rich-text-content li,
.deskbrief-page .analyst-takeaway-content li { margin-bottom: 0.25rem !important; }
.deskbrief-page .rich-text-content,
.deskbrief-page .rich-text-content :where(p, span, div, li, em, i, u, mark),
.deskbrief-page .analyst-takeaway-content,
.deskbrief-page .analyst-takeaway-content :where(p, span, div, li, em, i, u, mark) {
  color: var(--ink2) !important;
}
.deskbrief-page .rich-text-content :where(b, strong),
.deskbrief-page .rich-text-content :where(b, strong) :where(span, em, i, u, mark),
.deskbrief-page .analyst-takeaway-content :where(b, strong),
.deskbrief-page .analyst-takeaway-content :where(b, strong) :where(span, em, i, u, mark) {
  font-weight: 700 !important;
  color: var(--ink) !important;
}
.deskbrief-page .rich-text-content a,
.deskbrief-page .analyst-takeaway-content a { color: var(--green) !important; text-decoration: underline !important; }

.sys-calc-banner {
  background: rgba(245, 158, 11, 0.1);
  border: 1px solid rgba(245, 158, 11, 0.35);
  border-radius: 8px;
  padding: 12px 18px;
  margin: 16px 24px 0 24px;
}
.sys-calc-inner {
  display: flex;
  align-items: center;
  gap: 14px;
}
.sys-calc-spin {
  font-size: 20px;
  animation: sysSpin 6s linear infinite;
}
@keyframes sysSpin {
  from { transform: rotate(0deg); }
  to { transform: rotate(360deg); }
}
.sys-calc-title {
  font-size: 11px;
  font-weight: 800;
  letter-spacing: 0.08em;
  color: #f59e0b;
  text-transform: uppercase;
}
.sys-calc-desc {
  font-size: 12px;
  color: #d1d5db;
  margin-top: 2px;
  line-height: 1.4;
}

/* ==========================================
   OVERRIDE NAVBAR KHUSUS HALAMAN DESK BRIEF
   ========================================== */
body:has(.deskbrief-page) [data-app-topbar] {
  max-width: none !important;   /* Hilangkan batas maksimal 1440px */
  margin-left: 0 !important;    /* Hilangkan posisi tengah (mx-auto) */
  margin-right: 0 !important;   /* Hilangkan posisi tengah (mx-auto) */
  width: 100% !important;       /* Paksa selebar layar */
  
  /* Atur jarak (gutter) agar tulisan tidak menempel di ujung layar */
  padding-left: 18px !important; 
  padding-right: 18px !important;
}
</style>
