<!--
  WatchlistPicks.vue
  Tab "Avenir Picks": Simulasi Portofolio Konsensus & Teknikal dengan Risk Management,
  Benchmark IHSG/LQ45, Grafik Kinerja/P/L/Drawdown, Order Activity Bars,
  4 Tab Jurnal (Portofolio, Realized, Trading plan, Riwayat order), Ekspor CSV,
  dan 6 Dialog Native (<dialog>: P1 Konsensus, P2 Atur SL/TP, P3 Chart saham,
  P4 Trade, P5 Aturan trading, P6 Periksa benchmark).
  Disinkronkan 1:1 dengan PRD-Avenir-AI-Avenir-Picks & Avenir · Watchlist.html.
-->
<template>
  <div>
    <!-- Sub-tab switcher: Avenir Picks | Avenir Investing (1:1 HTML acuan) -->
    <div class="ap-subtabs" role="tablist" aria-label="Pilih portofolio Avenir Picks">
      <button type="button" role="tab" :class="{ on: subTab === 'picks' }" :aria-selected="subTab === 'picks'" @click="subTab = 'picks'">
        Avenir Picks
      </button>
      <button type="button" role="tab" :class="{ on: subTab === 'invest' }" :aria-selected="subTab === 'invest'" @click="subTab = 'invest'">
        Avenir Investing
      </button>
    </div>

    <div v-show="subTab === 'picks'">
    <!-- Switcher Sumber Portofolio: Portofolio Aktual (Order Desk) | Simulasi Model -->
    <div v-if="combinedPortfolio?.seeded" class="avc-sw">
      <div class="avc-seg" role="tablist" aria-label="Sumber portofolio Avenir Picks">
        <button type="button" role="tab" :class="{ on: picksSource === 'actual' }" :aria-selected="picksSource === 'actual'" @click="picksSource = 'actual'">
          Portofolio Aktual (Order Desk)
        </button>
        <button type="button" role="tab" :class="{ on: picksSource === 'model' }" :aria-selected="picksSource === 'model'" @click="picksSource = 'model'">
          Simulasi Model
        </button>
      </div>
      <span class="avc-status">
        <i class="avc-dot"></i>
        Terhubung ke Order Desk · EOD {{ combinedPortfolio.asof }}
      </span>
    </div>

    <!-- F4 & F5: Tampilan Portofolio Gabungan & Riwayat Trading Plan bila sudah di-seed di Order Desk -->
    <div v-if="combinedPortfolio?.seeded && picksSource === 'actual'" class="ap at od-combined-wrap">
      <div class="at-head">
        <div>
          <div class="at-eyebrow">AVENIR / PORTOFOLIO AKTUAL · ORDER DESK</div>
          <h1>Avenir Picks</h1>
          <p>Dihitung otomatis dari basis portofolio + order yang langsung match di Order Desk.</p>
        </div>
        <div class="at-head-right">
          <div id="apDateCombined">
            <span>EOD {{ combinedPortfolio.asof }}</span>
          </div>
        </div>
      </div>

      <div class="at-metrics">
        <div class="at-metric at-nav">
          <span>Nilai portofolio (NAV)</span>
          <strong>{{ fmtRp(combinedPortfolio.nav) }}</strong>
          <small>Modal {{ fmtRp(combinedPortfolio.modal) }}</small>
        </div>
        <div class="at-metric">
          <span>Return total</span>
          <strong :class="combinedReturn >= 0 ? 'up' : 'dn'">{{ fmtPct(combinedReturnPct) }}</strong>
          <small>{{ combinedReturn >= 0 ? '+' : '' }}{{ fmtRp(combinedReturn) }}</small>
        </div>
        <div class="at-metric">
          <span>Realized P/L</span>
          <strong :class="combinedPortfolio.realized >= 0 ? 'up' : 'dn'">{{ fmtRp(combinedPortfolio.realized) }}</strong>
          <small>{{ combinedPortfolio.realizedList?.length || 0 }} transaksi jual</small>
        </div>
        <div class="at-metric">
          <span>Floating P/L</span>
          <strong :class="combinedPortfolio.floating >= 0 ? 'up' : 'dn'">{{ fmtRp(combinedPortfolio.floating) }}</strong>
          <small>{{ combinedPortfolio.holdings?.length || 0 }} posisi aktif</small>
        </div>
        <div class="at-metric">
          <span>Kas bebas</span>
          <strong>{{ fmtRp(combinedPortfolio.freeCash) }}</strong>
          <small>Porsi saham {{ fmtNum(combinedPortfolio.equityPct, 1) }}%</small>
        </div>
      </div>

      <!-- Grafik Kinerja Portofolio Aktual vs IHSG & LQ45 -->
      <section class="ap-card at-chart-card" v-if="combinedComparison">
        <div class="at-chart-head">
          <div>
            <h2>Kinerja portofolio aktual</h2>
            <p>{{ combinedComparison.firstDate }} – {{ combinedComparison.lastDate }} · {{ combinedComparison.rows.length }} penutupan</p>
          </div>
          <div class="ap-toggle" role="group" aria-label="Rentang waktu">
            <button v-for="r in [['1m','1B'],['3m','3B'],['6m','6B'],['ytd','YTD'],['all','Max']]" :key="r[0]" type="button" :class="{ on: actualRange === r[0] }" @click="actualRange = r[0]">{{ r[1] }}</button>
          </div>
        </div>
        <div class="at-chart-topline">
          <div class="ap-chart-legend" style="margin-bottom:8px">
            <span><i style="background:#46C46E"></i>Order Desk <b :class="combinedComparison.stats.portfolio.returnPct >= 0 ? 'up' : 'dn'">{{ fmtPct(combinedComparison.stats.portfolio.returnPct) }}</b></span>
            <span v-if="combinedComparison.stats.ihsg?.returnPct != null"><i style="background:#A3A39D"></i>IHSG <b :class="combinedComparison.stats.ihsg.returnPct >= 0 ? 'up' : 'dn'">{{ fmtPct(combinedComparison.stats.ihsg.returnPct) }}</b></span>
            <span v-if="combinedComparison.stats.lq45?.returnPct != null"><i style="background:#D99B3E"></i>LQ45 <b :class="combinedComparison.stats.lq45.returnPct >= 0 ? 'up' : 'dn'">{{ fmtPct(combinedComparison.stats.lq45.returnPct) }}</b></span>
          </div>
        </div>
        <div ref="actualChartEl" class="ap-chart" style="min-height:280px;padding-bottom:14px"></div>
      </section>

      <!-- Tabs Portofolio Aktual -->
      <div class="at-view-tabs" style="margin: 18px 0 12px" role="tablist">
        <button type="button" :class="{ on: actualTab === 'holdings' }" @click="actualTab = 'holdings'">Portofolio ({{ combinedPortfolio.holdings?.length || 0 }})</button>
        <button type="button" :class="{ on: actualTab === 'realized' }" @click="actualTab = 'realized'">Realized ({{ combinedPortfolio.realizedList?.length || 0 }})</button>
        <button type="button" :class="{ on: actualTab === 'plans' }" @click="actualTab = 'plans'">Trading Plan ({{ planDates.length }})</button>
        <button type="button" :class="{ on: actualTab === 'orders' }" @click="actualTab = 'orders'">Riwayat Order ({{ (plansPayload.orders || []).length }})</button>
      </div>

      <!-- Holdings Table -->
      <section v-if="actualTab === 'holdings'" class="ap-card at-journal">
        <div class="at-journal-head">
          <h2>Portofolio Aktual ({{ combinedPortfolio.holdings?.length || 0 }} emiten)</h2>
        </div>
        <div class="ap-table-wrap">
          <table class="ap-daily-table" v-if="combinedPortfolio.holdings?.length">
            <thead>
              <tr>
                <th>Saham</th><th>Lot</th><th>Avg</th><th>Close</th><th>Nilai</th>
                <th>Bobot</th><th>P/L</th><th>SL / TP</th><th>Sejak</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="h in combinedPortfolio.holdings" :key="h.s">
                <td>
                  <div class="ap-ticker-cell">
                    <span class="ap-logo-wrap">
                      <img :src="`https://assets.stockbit.com/logos/companies/${h.s}.png`" class="ap-logo-img" :alt="h.s" @error="$event.target.style.display='none'" />
                    </span>
                    <b>{{ h.s }}</b>
                  </div>
                </td>
                <td>{{ fmtNum(h.lot, 0) }}</td>
                <td>{{ fmtNum(h.avg, 1) }}</td>
                <td>{{ fmtNum(h.last, 0) }}</td>
                <td>{{ fmtRp(h.value) }}</td>
                <td>{{ fmtNum(h.weight, 1) }}%</td>
                <td :class="h.pl >= 0 ? 'up' : 'dn'">{{ fmtRp(h.pl) }} ({{ fmtPct(h.plPct) }})</td>
                <td>{{ h.sl ? `${fmtNum(h.sl, 0)} / ${fmtNum(h.tp, 0)}` : '—' }}</td>
                <td>{{ h.since }}</td>
              </tr>
            </tbody>
          </table>
          <p v-else class="ap-muted" style="padding:18px">Belum ada posisi saham aktif (100% kas).</p>
        </div>
      </section>

      <!-- Realized Table -->
      <section v-else-if="actualTab === 'realized'" class="ap-card at-journal">
        <div class="at-journal-head">
          <h2>Realized P/L ({{ combinedPortfolio.realizedList?.length || 0 }} transaksi)</h2>
        </div>
        <div class="ap-table-wrap">
          <table class="ap-daily-table" v-if="combinedPortfolio.realizedList?.length">
            <thead>
              <tr><th>Tanggal</th><th>Saham</th><th>Lot</th><th>Avg Beli</th><th>Harga Jual</th><th>Realized P/L</th><th>Sumber</th></tr>
            </thead>
            <tbody>
              <tr v-for="(r, idx) in combinedPortfolio.realizedList" :key="idx">
                <td>{{ r.date }}</td>
                <td><b>{{ r.s }}</b></td>
                <td>{{ fmtNum(r.lot, 0) }}</td>
                <td>{{ fmtNum(r.avg, 1) }}</td>
                <td>{{ fmtNum(r.px, 0) }}</td>
                <td :class="r.pnl >= 0 ? 'up' : 'dn'">{{ fmtRp(r.pnl) }} ({{ fmtPct(r.pnlPct) }})</td>
                <td>{{ r.src }}</td>
              </tr>
            </tbody>
          </table>
          <p v-else class="ap-muted" style="padding:18px">Belum ada transaksi jual terisi.</p>
        </div>
      </section>

      <!-- F5: Kartu Riwayat Trading Plan -->
      <section v-else-if="actualTab === 'plans'" class="ap-card at-journal">
        <template v-if="planDates.length">
          <div class="at-journal-head" style="justify-content:space-between;align-items:center">
            <div>
              <h2>Riwayat Trading Plan</h2>
              <p class="ap-muted" style="font-size:12.5px">
                Sinyal {{ activePlanSig }} · {{ activePlanStats.buy }} Beli · {{ activePlanStats.sell }} Jual · {{ activePlanStats.skip }} Skip
              </p>
            </div>
            <div style="display:flex;gap:6px;align-items:center">
              <button type="button" class="ap-btn subtle" :disabled="planIdx >= planDates.length - 1" @click="planIdx++">‹</button>
              <select v-model="planIdx" style="background:#1A1A1A;border:1px solid #2E2E2E;border-radius:8px;padding:6px 10px;color:#EAEAE7">
                <option v-for="(d, idx) in planDates" :key="d" :value="idx">{{ d }}</option>
              </select>
              <button type="button" class="ap-btn subtle" :disabled="planIdx <= 0" @click="planIdx--">›</button>
            </div>
          </div>
          <div class="ap-table-wrap">
            <table class="ap-daily-table">
              <thead>
                <tr><th>Saham</th><th>Usulan</th><th>Order</th><th>Lot</th><th>Harga</th><th>Status Keputusan Tim</th></tr>
              </thead>
              <tbody>
                <tr v-for="(it, idx) in activePlanRows" :key="idx">
                  <td><b>{{ it.s }}</b> <small class="ap-muted">{{ it.note }}</small></td>
                  <td>{{ it.a }}</td>
                  <td>{{ it.side === 'B' ? 'Beli' : it.side === 'S' ? 'Jual' : 'Skip' }}</td>
                  <td>{{ it.lot ?? '—' }}</td>
                  <td>{{ it.px ? fmtNum(it.px, 0) : '—' }}</td>
                  <td><b>{{ it.statusLabel }}</b></td>
                </tr>
              </tbody>
            </table>
          </div>
        </template>
        <p v-else class="ap-muted" style="padding:18px">Belum ada riwayat trading plan.</p>
      </section>

      <!-- Riwayat Order Order Desk -->
      <section v-else-if="actualTab === 'orders'" class="ap-card at-journal">
        <div class="at-journal-head">
          <h2>Riwayat Order Desk ({{ (plansPayload.orders || []).length }})</h2>
        </div>
        <div class="ap-table-wrap">
          <table class="ap-daily-table" v-if="(plansPayload.orders || []).length">
            <thead>
              <tr><th>Tanggal</th><th>Saham</th><th>Aksi</th><th>Lot</th><th>Harga Fill</th><th>Status</th><th>Sumber</th></tr>
            </thead>
            <tbody>
              <tr v-for="o in plansPayload.orders" :key="o.id">
                <td>{{ o.fillDate || o.date }}</td>
                <td><b>{{ o.s }}</b></td>
                <td>{{ o.side === 'B' ? 'Beli' : 'Jual' }}</td>
                <td>{{ fmtNum(o.fillLot || o.lot, 0) }}</td>
                <td>{{ fmtNum(o.fillPx || o.px, 0) }}</td>
                <td><b>{{ o.status === 'isi' ? 'Match' : o.status }}</b></td>
                <td>{{ o.src }}</td>
              </tr>
            </tbody>
          </table>
          <p v-else class="ap-muted" style="padding:18px">Belum ada order di Order Desk.</p>
        </div>
      </section>
    </div>

    <!-- Mode Mesin Model -->
    <div v-show="!combinedPortfolio?.seeded || picksSource === 'model'" ref="hostEl" id="avenirPicks" class="ap at"></div>
    </div>

    <AvenirInvestingPane
      v-if="subTab === 'invest' && resolvedInvestingIndex"
      :investing-index="resolvedInvestingIndex"
      :benchmarks="benchmarks"
    />
  </div>
</template>

<script setup>
import { ref, computed, onMounted, onUnmounted, watch, nextTick } from 'vue';
import axios from 'axios';
import AvenirInvestingPane from './AvenirInvestingPane.vue';
import defaultInvestingIndex from '../../../../data/avenir_investing_index.json';
import {
  createAvenirPicksEngine,
  createAvenirBenchmarks,
  createAvenirTradingEngine,
  AvenirPicksChart,
} from '@/Composables/Watchlist/avenirPicksEngine';

const props = defineProps({
  uni: { type: Object, required: true },
  benchmarks: { type: Object, required: true },
  investingIndex: { type: Object, default: null },
});

const subTab = ref('picks');
const resolvedInvestingIndex = computed(() => props.investingIndex || defaultInvestingIndex);

const hostEl = ref(null);
const dialogIds = ['apLevelDialog', 'apProofDialog', 'apStockDialog', 'atSettings', 'atTradeDialog', 'atBenchmarkDialog'];

// F4 & F5 state
const picksSource = ref('model');
const actualTab = ref('holdings');
const actualRange = ref('all');
const actualChartEl = ref(null);
const combinedPortfolio = ref(null);
const plansPayload = ref({ plans: [], orders: [] });
const planIdx = ref(0);

async function loadCombinedState() {
  try {
    const [portRes, plansRes] = await Promise.all([
      axios.get('/api/portfolio/picks'),
      axios.get('/api/plans/picks'),
    ]);
    if (portRes.data?.seeded) {
      combinedPortfolio.value = portRes.data;
      picksSource.value = 'actual';
    }
    if (plansRes.data) {
      plansPayload.value = plansRes.data;
    }
  } catch {
    // Fallback ke mode mesin model bila API belum tersedia
  }
}

const combinedComparison = computed(() => {
  const pts = combinedPortfolio.value?.navSeries || [];
  if (!pts.length) return null;
  try {
    const b = createAvenirBenchmarks(props.benchmarks || { ihsg: { d: [], c: [] }, lq45: { d: [], c: [] } });
    const formatted = pts.map((p) => ({ date: p[0], nav: Number(p[1]) }));
    return b.analyze(formatted, { range: actualRange.value, asOf: combinedPortfolio.value?.asof });
  } catch {
    return null;
  }
});

function renderActualChart() {
  if (!actualChartEl.value || !combinedComparison.value) return;
  const cmp = combinedComparison.value;
  const series = [
    { key: 'portfolioReturn', name: 'Order Desk', color: '#46C46E', width: 2.8 },
  ];
  if (cmp.stats.ihsg?.returnPct != null) {
    series.push({ key: 'ihsgReturn', name: 'IHSG', color: '#A3A39D', width: 1.7, dash: '6 4', smooth: false });
  }
  if (cmp.stats.lq45?.returnPct != null) {
    series.push({ key: 'lq45Return', name: 'LQ45', color: '#D99B3E', width: 1.7, dash: '2 4', smooth: false });
  }
  AvenirPicksChart.mount(actualChartEl.value, {
    points: cmp.rows,
    series,
    percent: true,
    area: true,
    height: 280,
    label: `Portofolio Aktual Order Desk (${cmp.firstDate} – ${cmp.lastDate})`,
  });
}

watch([combinedComparison, picksSource, actualChartEl], () => {
  if (picksSource.value === 'actual' && combinedComparison.value) {
    setTimeout(renderActualChart, 30);
  }
});

const combinedReturn = computed(() => (combinedPortfolio.value ? combinedPortfolio.value.nav - combinedPortfolio.value.modal : 0));
const combinedReturnPct = computed(() => (combinedPortfolio.value?.modal > 0 ? (combinedReturn.value / combinedPortfolio.value.modal) * 100 : 0));

const planDates = computed(() => (plansPayload.value.plans || []).map((p) => p.date));
const activePlanSig = computed(() => planDates.value[planIdx.value] || '');
const activePlanRows = computed(() => {
  const sig = activePlanSig.value;
  const planObj = (plansPayload.value.plans || []).find((p) => p.date === sig);
  if (!planObj) return [];
  const sigOrders = (plansPayload.value.orders || []).filter((o) => o.signal === sig);
  return (planObj.items || []).map((it) => {
    let statusLabel = 'Diabaikan';
    if (!it.side) {
      statusLabel = 'Skip model';
    } else {
      const match = sigOrders.find((o) => o.s === it.s && o.side === it.side && o.status !== 'batal');
      if (match) {
        statusLabel = String(match.src || '').startsWith('model') && Number(match.lot) === Number(it.lot)
          ? 'Diterima'
          : 'Diubah';
      }
    }
    return { ...it, statusLabel };
  });
});
const activePlanStats = computed(() => ({
  buy: activePlanRows.value.filter((r) => r.side === 'B').length,
  sell: activePlanRows.value.filter((r) => r.side === 'S').length,
  skip: activePlanRows.value.filter((r) => !r.side).length,
}));

const fmtNum = (v, d = 2) => (v == null || !Number.isFinite(+v) ? '—' : Number(v).toLocaleString('id-ID', { minimumFractionDigits: d, maximumFractionDigits: d }));
const fmtPct = (v, d = 2) => (v == null || !Number.isFinite(+v) ? '—' : `${v > 0 ? '+' : ''}${fmtNum(v, d)}%`);
const fmtRp = (v) => (v == null ? '—' : `${v < 0 ? '-' : ''}Rp${fmtNum(Math.abs(v), 0)}`);

function cleanupDialogs() {
  dialogIds.forEach((id) => {
    const d = document.getElementById(id);
    if (d) d.remove();
  });
}


  // PRD 24 Nov: Metrik ketahanan (window.__apRobust)
  window.__apRobust = function(h) {
    if (!h) return null;
    const initial = h.config?.initial || 100000000;
    const finalNav = h.nav || initial;
    // P&L per trade: pnl completed cycles + (marketValue - cost) active positions
    const pnls = (h.completed || []).map((c) => c.pnl || 0);
    (h.active || []).forEach((pos) => {
      const pnl = (pos.marketValue || 0) - (pos.cost || 0);
      pnls.push(pnl);
    });
    // Sort descending
    pnls.sort((a, b) => b - a);
    const top5Gain = pnls.slice(0, 5).reduce((sum, p) => sum + Math.max(0, p), 0);
    const ex5 = (100 * ((finalNav - initial) - top5Gain)) / initial;

    // Bulan positif: NAV terakhir tiap bulan kalender dibanding NAV terakhir bulan sebelumnya
    const monthlyLastNav = new Map();
    (h.timeline || []).forEach((pt) => {
      if (pt.date && pt.nav != null) {
        const mKey = pt.date.slice(0, 7); // YYYY-MM
        monthlyLastNav.set(mKey, pt.nav);
      }
    });
    const months = Array.from(monthlyLastNav.keys()).sort();
    let posMonths = 0;
    let prevNav = initial;
    months.forEach((m) => {
      const curNav = monthlyLastNav.get(m);
      if (curNav > prevNav) posMonths++;
      prevNav = curNav;
    });
    return {
      ex5,
      posMonths,
      totMonths: months.length || 1,
    };
  };

  function initModule() {
  const host = hostEl.value;
  if (!host || !props.uni || !props.uni.days || props.uni.days.length < 26) return;

  cleanupDialogs();
  const _UNI = props.uni;
  const BENCH = props.benchmarks || { ihsg: { d: [], c: [] }, lq45: { d: [], c: [] } };
  const E = createAvenirPicksEngine(_UNI, BENCH);
  const B = createAvenirBenchmarks(BENCH);
  const T = createAvenirTradingEngine(_UNI, BENCH, E);
  const C = AvenirPicksChart;

  const el = (id) => document.getElementById(id);
  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const num = (v, d = 2) => (v == null || !Number.isFinite(+v) ? '—' : Number(v).toLocaleString('id-ID', { minimumFractionDigits: d, maximumFractionDigits: d }));
  const pct = (v, d = 2) => (v == null || !Number.isFinite(+v) ? '—' : `${v > 0 ? '+' : ''}${num(v, d)}%`);
  const dt = (d) => (d ? new Date(`${d}T00:00:00`).toLocaleDateString('id-ID', { day: 'numeric', month: 'long', year: 'numeric' }) : '—');
  const short = (d) => (d ? new Date(`${d}T00:00:00`).toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' }) : '—');
  const tone = (v) => (v == null ? 'ap-muted' : v >= 0 ? 'up' : 'dn');
  const rp = (v) => (v == null ? '—' : `${v < 0 ? '-' : ''}Rp${num(Math.abs(v), 0)}`);
  const compact = (v) => (v == null ? '—' : `${v < 0 ? '-' : ''}Rp${Math.abs(v) >= 1e6 ? `${num(Math.abs(v) / 1e6)} jt` : `${num(Math.abs(v) / 1000)} rb`}`);

  const reason = {
    RANK_EXIT: 'Sell · peringkat turun', ENTRY: 'Buy', ADD: 'Add',
    CONSENSUS_EXIT: 'Sell · keluar konsensus', CONSENSUS_EXIT_ARB: 'Sell · keluar konsensus (ARB)',
    STOP: 'Cut loss', STOP_ARB: 'Cut loss (ARB)', STOP_GAP: 'Cut loss · gap down',
    STOP_GAP_ARB: 'Cut loss · gap down (ARB)', STOP_AMBIGUOUS: 'Cut loss',
    STOP_AMBIGUOUS_ARB: 'Cut loss (ARB)', STOP_ARB_QUEUE: 'Cut loss · antre ARB',
    TARGET: 'Take profit', TARGET_GAP: 'Take profit · gap up',
    TIME_EXIT: 'Sell · time stop', TIME_EXIT_ARB: 'Sell · time stop (ARB)',
    REBALANCE: 'Trim', REBALANCE_ARB: 'Trim (ARB)',
    RISK_REDUCE: 'Trim · risiko', RISK_REDUCE_ARB: 'Trim · risiko (ARB)',
  };

  const KEY = 'avenir.picks.levels.v1';
  const RULEKEY = 'avenir.picks.trading.v24';
  const state = {
    at: _UNI.days.length - 1, cap: 20, minScore: 3, range: 'all', chartMode: 'return',
    benchmarkChoice: 'both', comparison: null, stockMode: 'price', tab: 'active',
    page: 1, pages: 1, pageSize: 12, search: '', reasonFilter: 'all', ledgerDate: '',
    rules: { ...T.DEFAULTS }, overrides: {}, plan: null, history: null, regime: null,
    chased: [], held: [], slots: null, token: 0,
  };
  let storageNotice = '';
  let lastTrigger = null;

  try {
    const raw = JSON.parse(localStorage.getItem(KEY) || '{}');
    if (raw && typeof raw === 'object' && !Array.isArray(raw)) {
      for (const [day, records] of Object.entries(raw)) {
        if (!_UNI.days.includes(day) || !records || typeof records !== 'object') continue;
        const clean = {};
        for (const [s, v] of Object.entries(records)) {
          if (/^[A-Z0-9]{3,7}$/.test(s) && E.risk(v).valid) clean[s] = { entry: v.entry, stop: v.stop, target: v.target };
        }
        state.overrides[day] = clean;
      }
    }
  } catch {
    storageNotice = 'Pengaturan berlaku di sesi ini; penyimpanan browser tidak tersedia.';
  }

  const overrides = () => state.overrides[_UNI.days[state.at]] || {};
  const store = () => {
    try {
      localStorage.setItem(KEY, JSON.stringify(state.overrides));
      localStorage.setItem(RULEKEY, JSON.stringify(state.rules));
    } catch {
      storageNotice = 'Pengaturan belum tersimpan ke browser.';
    }
  };
  const config = () => {
    state.rules = T.settings(T.DEFAULTS);
    state.cap = T.DEFAULTS.cap;
    state.minScore = T.DEFAULTS.minScore;
    return { ...T.DEFAULTS };
  };

  function stockRow(symbol) {
    const c = state.plan?.rows.find((p) => p.symbol === symbol);
    if (c) {
      const a = state.history?.active.find((p) => p.symbol === symbol);
      return { ...c, entryDate: a?.entryDate || c.entryDate };
    }
    const p = state.history?.active.find((p2) => p2.symbol === symbol);
    const u = _UNI.e[symbol];
    if (!u) return null;
    return {
      symbol, name: u.n, price: u.c[state.at], entryDate: p?.entryDate || _UNI.days[state.at],
      hold: p?.holdLimit || state.rules.maxHold, age: p?.age || 0, count: 0, net: 0,
      positive: [], warnings: [], full: 0, weight: p?.weight || 0,
      level: p ? { entry: p.avgEntry, stop: p.stop, target: p.target } : null,
      risk: p ? E.risk({ entry: p.avgEntry, stop: p.stop, target: p.target }) : { valid: false, factor: 0 },
    };
  }

  const willExit = (p, h) => {
    if (state.plan.rows.some((r) => r.symbol === p.symbol)) return false;
    const cf = h.config;
    if (p.age + 1 < cf.minHold) return false;
    if (p.age + 1 >= p.holdLimit) return true;
    if (cf.mode === 'rank') {
      const x = E.ranking(state.at, cf).bySymbol.get(p.symbol);
      return !(x && x.score > 0 && x.pick != null && x.pick <= cf.keepN);
    }
    const u = E.universe(state.at).byCode.get(p.symbol);
    if (u && u.net >= cf.minScore) return false;
    if (cf.holdTrend) {
      const t = E.tech(p.symbol, state.at);
      if (t && t.trend && t.macdUp && t.aboveMa5) return false;
    }
    return true;
  };

  const getActions = (h) => {
    const band = (h.config.band ?? 25) / 100;
    const act = new Map(h.active.map((p) => [p.symbol, p]));
    const out = [];
    for (const r of state.plan.rows) {
      const p = act.get(r.symbol);
      const cur = p ? p.weight : 0;
      const tgt = r.weight;
      const a = !p ? 'Buy' : tgt > cur * (1 + band) ? 'Add' : tgt < cur * (1 - band) ? 'Trim' : 'Hold';
      if (!p && !(tgt > 0)) continue;
      out.push({ symbol: r.symbol, name: r.name, action: a, cur, tgt, last: r.price, sl: r.level?.stop, tp: r.level?.target, rr: r.risk?.valid ? r.risk.rr : null, screen: r.screeners ?? r.count, net: r.net, tech: r.tech, row: r });
    }
    for (const p of h.active) {
      if (out.some((x) => x.symbol === p.symbol)) continue;
      const ex = willExit(p, h);
      out.push({ symbol: p.symbol, name: p.name, action: ex ? 'Sell' : 'Hold', cur: p.weight, tgt: ex ? 0 : p.weight, last: p.close, sl: p.stop, tp: p.target, rr: null, screen: null, net: null, tech: E.tech(p.symbol, state.at), row: null });
    }
    const ord = { Sell: 0, Trim: 1, Buy: 2, Add: 3, Hold: 4 };
    return out.sort((a, b) => ord[a.action] - ord[b.action] || b.tgt - a.tgt);
  };

  const logoHTML = (symbol) => {
    const cleanSym = esc(symbol).toUpperCase();
    const fallback = cleanSym.slice(0, 2);
    return `<span class="ap-logo-wrap"><img src="https://assets.stockbit.com/logos/companies/${cleanSym}.png" class="ap-logo-img" alt="${cleanSym}" onerror="this.style.display='none';this.nextElementSibling.style.display='inline-flex'" /><span class="ap-logo-fallback" style="display:none">${fallback}</span></span>`;
  };

  const tickerHTML = (symbol, name, sub = '') => `<div class="ap-ticker-cell">${logoHTML(symbol)}<div class="ap-ticker-info"><button class="ap-symbol" data-ap-history="${esc(symbol)}" aria-label="Riwayat harian ${esc(symbol)}">${esc(symbol)}</button><span class="ap-name">${esc(name)}</span>${sub ? `<span class="ap-row-sub">${sub}</span>` : ''}</div></div>`;

  function drawChart() {
    const h = state.history;
    if (!h) return;
    const comparison = B.analyze(h.points, { range: state.range, asOf: _UNI.days[state.at] });
    state.comparison = comparison;
    const points = comparison.rows;
    const first = points[0];
    const last = points.at(-1);
    if (!first) return;
    host.querySelectorAll('[data-ap-range],[data-ap-chart]').forEach((b) => {
      const on = b.dataset.apRange ? b.dataset.apRange === state.range : b.dataset.apChart === state.chartMode;
      b.classList.toggle('on', on);
      b.setAttribute('aria-pressed', String(on));
    });
    const LBL = { '1m': '1B', '3m': '3B', '6m': '6B', '1y': '1Y', ytd: 'YTD', all: 'Max' };
    el('atReturnLabel').textContent = `Return ${LBL[state.range] || 'Max'}`;
    const first0 = h.points[0]?.date;
    host.querySelectorAll('[data-ap-range]').forEach((b) => {
      const r = b.dataset.apRange;
      let short_ = false;
      if (r === 'ytd') {
        const lastYr = h.points.at(-1)?.date?.split('-')[0];
        const firstYr = first0?.split('-')[0];
        short_ = !firstYr || firstYr > lastYr;
      } else {
        const n = B.RANGE_MONTHS[r];
        short_ = n && first0 && B.monthsBefore(h.points.at(-1).date, n) < first0;
      }
      b.disabled = !!short_;
      b.title = short_ ? `Arsip baru tersedia sejak ${short(first0)}` : '';
    });
    el('atReturn').textContent = pct(comparison.stats.portfolio.returnPct);
    el('atReturn').className = tone(comparison.stats.portfolio.returnPct);
    el('atNet').textContent = `${compact(last.nav - first.nav)} · ${short(first.date)} – ${short(last.date)}`;
    el('apChartDates').textContent = `${short(first.date)} – ${short(last.date)} · ${points.length} penutupan`;
    el('atBenchChoice').disabled = state.chartMode !== 'return';

    let view; let series; let percent = true; let label = '';
    if (state.chartMode === 'return') {
      view = points;
      series = [{ key: 'portfolioReturn', name: 'Avenir Picks', color: '#46C46E', width: 2.8 }];
      if (['both', 'ihsg'].includes(state.benchmarkChoice)) series.push({ key: 'ihsgReturn', name: 'IHSG', color: '#A3A39D', width: 1.7, dash: '6 4', smooth: false });
      if (['both', 'lq45'].includes(state.benchmarkChoice)) series.push({ key: 'lq45Return', name: 'LQ45', color: '#D99B3E', width: 1.7, dash: '2 4', smooth: false });
      label = `Semua kurva mulai 0% pada ${short(first.date)}. Periode dan tanggal penutupan sama.`;
    } else if (state.chartMode === 'pnl') {
      percent = false;
      view = points.map((p) => ({ ...p, realizedPlot: p.realized / 1e6, floatingPlot: p.unrealized / 1e6 }));
      series = [{ key: 'realizedPlot', name: 'Terealisasi', color: '#46C46E', width: 2.8 }, { key: 'floatingPlot', name: 'Posisi aktif', color: '#D99B3E', width: 1.8, dash: true }];
      label = `Saldo laba/rugi kumulatif sejak ${short(h.first)} · Rp juta`;
    } else {
      view = points.map((p) => ({ ...p, dd: p.drawdown }));
      series = [{ key: 'dd', name: 'Drawdown', color: '#E2705C', width: 2.5 }];
      label = 'Penurunan dari puncak NAV sebelumnya';
    }
    const tail = view.at(-1);
    el('atChartLegend').innerHTML = series.map((s) => `<span><i style="background:${s.color}"></i>${esc(s.name)} <b>${percent ? pct(tail[s.key]) : `${num(tail[s.key])} jt`}</b></span>`).join('');
    C.mount(el('apChart'), {
      points: view, series, percent, suffix: state.chartMode === 'pnl' ? ' jt' : '',
      area: state.chartMode !== 'pnl', fillZero: state.chartMode === 'drawdown', height: 320,
      label: `Portofolio trading — ${label}`,
      detail: (p) => `${p.buyCount} buy · ${p.sellCount} sell · Cash ${num((100 * p.cash) / p.nav, 1)}%`,
    });
    el('apChartWindowNote').textContent = (state.range !== 'all' && !comparison.monthComplete ? 'Arsip belum mencakup periode penuh. ' : '') + label;
    const sources = B.sources;
    const missing = comparison.quality.missing.ihsg.length + comparison.quality.missing.lq45.length;
    el('atBenchmarkSource').innerHTML = `<b>Benchmark: IHSG & LQ45.</b> Data tersedia hingga ${short(sources.ihsg.last_date)}; grafik mengikuti arsip portofolio hingga ${short(h.asOf)}.${missing ? `<br><span class="at-benchmark-error">${missing} harga benchmark tidak tersedia.</span>` : ''}`;
    const max = Math.max(1, ...points.map((p) => Math.max(p.buyCount, p.sellCount)));
    el('atActivity').innerHTML = points.map((p) => `<button data-at-day="${p.date}" title="${esc(short(p.date))} · ${p.buyCount} beli / ${p.sellCount} jual"><i class="at-buy-bar" style="height:${3 + (28 * p.buyCount) / max}px;opacity:${p.buyCount ? 1 : 0.1}"></i><i class="at-sell-bar" style="height:${3 + (28 * p.sellCount) / max}px;opacity:${p.sellCount ? 1 : 0.1}"></i></button>`).join('');
    el('atActivity').querySelectorAll('button').forEach((b, k) => {
      b.addEventListener('mouseenter', () => C._show && C._show(el('apChart'), k));
    });
  }

  function renderTable() {
    const h = state.history;
    if (!h) return;
    for (const [id, v] of [['atActiveCount', h.active.length], ['atRealizedCount', h.realizations.length], ['atConsensusCount', getActions(h).filter((x) => x.action !== 'Hold').length], ['atOrderCount', h.orders.length]]) {
      el(id).textContent = v;
    }
    host.querySelectorAll('[data-at-tab]').forEach((b) => {
      const on = b.dataset.atTab === state.tab;
      b.classList.toggle('on', on);
      b.setAttribute('aria-selected', String(on));
      b.tabIndex = on ? 0 : -1;
    });
    el('atReason').hidden = !['realized', 'orders'].includes(state.tab);
    el('atClearDate').hidden = !state.ledgerDate || !['realized', 'orders'].includes(state.tab);
    const match = (r) => !state.search || r.symbol.includes(state.search);
    const filterReason = (r) => state.reasonFilter === 'all' || (state.reasonFilter === 'stop' && r.reason.startsWith('STOP')) || (state.reasonFilter === 'target' && r.reason.startsWith('TARGET')) || (state.reasonFilter === 'rebalance' && ['REBALANCE', 'RISK_REDUCE'].includes(r.reason)) || r.reason === state.reasonFilter;
    let head; let body; let count = 0;
    const paginate = (list) => {
      count = list.length;
      state.pages = Math.max(1, Math.ceil(count / state.pageSize));
      state.page = Math.max(1, Math.min(state.page, state.pages));
      return list.slice((state.page - 1) * state.pageSize, state.page * state.pageSize);
    };

    if (state.tab === 'active') {
      const list = h.active.filter(match).sort((a, b) => b.weight - a.weight);
      count = list.length;
      el('apTableNote').textContent = `Portofolio per close ${short(h.asOf)}. Avg sudah termasuk slippage; return dihitung setelah fee beli.`;
      head = ['Saham', 'Tgl beli', 'Hari', 'Lot', 'Avg', 'Last', 'SL', 'TP', 'Bobot', 'Floating P/L', 'Return', 'Aksi besok'];
      const actions = getActions(h);
      body = list.map((p) => {
        const out = willExit(p, h);
        const status = (actions.find((x) => x.symbol === p.symbol) || { action: out ? 'Sell' : 'Hold' }).action;
        return `<tr><td>${tickerHTML(p.symbol, p.name)}</td><td>${short(p.entryDate)}</td><td>${p.age}</td><td>${num(p.qty / h.config.lot, 0)}</td><td>${num(p.avgEntry, 0)}</td><td>${num(p.close, 0)}</td><td class="dn">${num(p.stop, 0)}</td><td>${num(p.target, 0)}</td><td><b>${num(p.weight)}%</b></td><td class="${tone(p.unrealized)}"><b>${rp(p.unrealized)}</b></td><td class="${tone(p.returnPct)}">${pct(p.returnPct)}</td><td><span class="at-act ${status.toLowerCase()}">${status}</span><button class="at-link" data-at-cycle="${p.cycle.id}">Order</button></td></tr>`;
      }).join('');
      el('apTableFoot').innerHTML = `Nilai saham ${rp(h.nav - h.cash)} + kas ${rp(h.cash)} = NAV <b>${rp(h.nav)}</b>.`;
    } else if (state.tab === 'realized') {
      const all = h.realizations.filter(match).filter(filterReason).filter((r) => !state.ledgerDate || r.date === state.ledgerDate).slice().reverse();
      const list = paginate(all);
      el('apTableNote').textContent = `Setiap penjualan, termasuk pengurangan bobot. Realisasi kumulatif ${rp(h.realized)}; ${h.completed.length} siklus ditutup.${state.ledgerDate ? ` Filter ${short(state.ledgerDate)}.` : ''}`;
      head = ['Saham', 'Masuk / jual', 'Lot dijual', 'Avg. beli / jual', 'Alasan keluar', 'Laba/rugi bersih', 'Return', 'Siklus'];
      body = list.map((r) => `<tr><td>${tickerHTML(r.symbol, r.name)}</td><td>${short(r.entryDate)}<span class="ap-row-sub">Jual ${short(r.date)} · ${r.age} sesi</span></td><td>${num(r.lots, 0)}</td><td>${num(r.entryPrice)}<span class="ap-row-sub">Jual ${num(r.price)}</span></td><td><span class="at-status ${r.reason.startsWith('STOP') ? 'exit' : ''}">${reason[r.reason] || r.reason}</span><span class="ap-row-sub">${r.partial ? 'Penjualan sebagian' : 'Sisa posisi ditutup'}</span></td><td class="${tone(r.pnl)}"><b>${rp(r.pnl)}</b></td><td class="${tone(r.returnPct)}">${pct(r.returnPct)}</td><td><button class="at-link" data-at-cycle="${r.cycleId}">#${r.cycleId} · rincian</button></td></tr>`).join('');
      const sum = all.reduce((s, r) => s + r.pnl, 0);
      el('apTableFoot').innerHTML = `${all.length} penjualan sesuai filter · total laba/rugi bersih <b class="${tone(sum)}">${rp(sum)}</b>.`;
    } else if (state.tab === 'orders') {
      const all = h.orders.filter(match).filter(filterReason).filter((r) => !state.ledgerDate || r.date === state.ledgerDate).slice().reverse();
      const list = paginate(all);
      el('apTableNote').textContent = `Jurnal transaksi simulasi. Sinyal penutupan sebelumnya diisi pada pembukaan sesi berikutnya.${state.ledgerDate ? ` Filter ${short(state.ledgerDate)}.` : ''}`;
      head = ['Saham / tanggal', 'Aksi', 'Lot', 'Harga isi', 'Biaya', 'Arus kas bersih', 'Alasan', 'Siklus'];
      body = list.map((r) => `<tr><td>${tickerHTML(r.symbol, short(r.date), r.signalDate ? `Sinyal ${short(r.signalDate)}` : 'Pemicu intraday / gap')}</td><td><span class="at-status ${r.side === 'SELL' ? 'sell' : ''}">${r.side === 'BUY' ? 'BELI' : 'JUAL'}</span></td><td>${num(r.lots, 0)}</td><td>${num(r.price)}</td><td>${rp(r.fee)}</td><td class="${r.cashFlow >= 0 ? 'up' : 'dn'}">${rp(r.cashFlow)}</td><td>${esc(reason[r.reason] || r.reason)}</td><td><button class="at-link" data-at-cycle="${r.cycleId}">#${r.cycleId} · rincian</button></td></tr>`).join('');
      el('apTableFoot').textContent = 'Beli, tambah, kurangi dan keluar menggunakan ledger yang sama.';
    } else {
      const list = getActions(h).filter(match);
      count = list.length;
      const n = (k) => list.filter((x) => x.action === k).length;
      el('apTableNote').textContent = `Trading plan untuk open ${_UNI.days[state.at + 1] ? short(_UNI.days[state.at + 1]) : 'sesi berikutnya'} dari sinyal EOD ${short(_UNI.days[state.at])}. ${['Buy', 'Add', 'Trim', 'Sell', 'Hold'].filter((k) => n(k)).map((k) => `${n(k)} ${k}`).join(' · ')}.${state.chased?.length ? ` Skip (naik ≥${num(state.rules.maxChg, 0)}%): ${state.chased.join(', ')}.` : ''}`;
      head = ['Saham', 'Aksi', 'Limit beli', 'Bobot kini', 'Bobot target', 'Last', 'SL', 'TP', 'RR', 'Skor', 'Teknikal'];
      body = list.map((x) => {
        const limitBeli = x.last ? Math.round(x.last * 0.98) : null;
        return `<tr><td>${tickerHTML(x.symbol, x.name)}</td><td><span class="at-act ${x.action.toLowerCase()}">${x.action}</span></td><td>${x.action === 'Buy' || x.action === 'Add' ? `<b>Rp${num(limitBeli, 0)}</b>` : '—'}</td><td>${x.cur ? `${num(x.cur)}%` : '—'}</td><td><b>${x.tgt ? `${num(x.tgt)}%` : '0%'}</b></td><td>${num(x.last, 0)}</td><td class="dn">${x.sl ? num(x.sl, 0) : '—'}</td><td>${x.tp ? num(x.tp, 0) : '—'}</td><td>${x.rr != null ? num(x.rr) : '—'}</td><td>${x.screen != null ? `<button class="ap-hits" data-ap-proof="${x.symbol}">+${x.net}</button>` : '—'}</td><td>${x.tech ? `${x.tech.score}/4` : '—'}</td></tr>`;
      }).join('');
      el('apTableFoot').textContent = `Universe: semua saham konsensus skor +${h.config.minScore}. SL maksimal ${num(h.config.maxStop, 0)}% dari harga beli.`;
    }

    const paginated = ['realized', 'orders'].includes(state.tab);
    el('atPager').hidden = !paginated || count <= state.pageSize;
    el('atPager').innerHTML = paginated ? `<span>${count ? (state.page - 1) * state.pageSize + 1 : 0}–${Math.min(count, state.page * state.pageSize)} dari ${count} transaksi</span><div><button class="ap-btn subtle" data-at-page="${state.page - 1}" ${state.page <= 1 ? 'disabled' : ''}>Sebelumnya</button><span>${state.page} / ${state.pages}</span><button class="ap-btn subtle" data-at-page="${state.page + 1}" ${state.page >= state.pages ? 'disabled' : ''}>Berikutnya</button></div>` : '';
    el('apTable').innerHTML = count ? `<table class="ap-table"><thead><tr>${head.map((t) => `<th scope="col">${esc(t)}</th>`).join('')}</tr></thead><tbody>${body}</tbody></table>` : '<div class="ap-empty"><b>Belum ada data pada tampilan ini.</b>Ubah filter atau tanggal evaluasi.</div>';
  }

  function render() {
    const h = state.history;
    if (!h) return;
    const asof = _UNI.days[state.at];
    const manual = Object.keys(overrides()).length;
    el('apDate').innerHTML = `<span class="at-archive">Arsip simulasi</span><b>${esc(short(asof))}</b>`;
    el('apIndex').textContent = compact(h.nav);
    el('apIndex').title = rp(h.nav);
    el('atCapital').textContent = `Modal awal ${compact(h.config.initial)} · ${short(h.first)}`;
    el('atReturn').textContent = pct(h.totalReturn);
    el('atReturn').className = tone(h.totalReturn);
    el('atNet').textContent = `${rp(h.nav - h.config.initial)} sejak ${short(h.first)}`;
    el('atRealized').textContent = compact(h.realized);
    el('atRealized').className = tone(h.realized);
    el('atRealizedSub').textContent = `Sejak ${short(h.first)} · ${h.realizations.length} penjualan`;
    el('atFloating').textContent = compact(h.unrealized);
    el('atFloating').className = tone(h.unrealized);
    el('atFloatingSub').textContent = `${h.active.length} posisi · ${short(h.asOf)}`;
    el('atCash').textContent = compact(h.cash);
    el('atCashSub').textContent = `${num((100 * h.cash) / h.nav)}% dari ekuitas`;
    el('atPositionN').textContent = `${h.active.length} saham`;
    el('atCycleN').textContent = `${h.completed.length} trade`;
    el('atWin').textContent = h.winRate == null ? '—' : `${num(h.winRate, 1)}%`;
    el('atDD').textContent = pct(h.maxDrawdown);
    el('atRisk').textContent = `${num(h.risk)}% / ${num(h.config.portfolioRisk, 0)}%`;
    el('atRisk').className = h.risk > h.config.portfolioRisk ? 'dn' : '';
    el('atFees').textContent = compact(h.fees);

    const robust = window.__apRobust ? window.__apRobust(h) : null;
    if (robust) {
      if (el('atEx5')) {
        el('atEx5').textContent = pct(robust.ex5);
        el('atEx5').className = robust.ex5 >= 0 ? 'up' : 'dn';
      }
      if (el('atPosMonths')) {
        el('atPosMonths').textContent = `${robust.posMonths}/${robust.totMonths} bulan`;
      }
    }

    const g = state.regime || E.regime(state.at);
    el('atRegime').className = `at-regime ${g.level}`;
    const flowText = g.flowScore != null ? ` · Flow Asing v2: ${g.flowScore.toFixed(1)}` : '';
    const topSec = g.sectorRotation?.topSectors?.length ? ` · Sektor kuat 20 sesi: ${g.sectorRotation.topSectors.join(', ')}` : '';
    const botSec = g.sectorRotation?.bottomSectors?.length ? ` · Lemah: ${g.sectorRotation.bottomSectors.join(', ')}` : '';
    el('atRegime').innerHTML = `<span>Kondisi pasar</span><b>${{ normal: 'Normal', waspada: 'Waspada', buruk: 'Buruk' }[g.level]}</b><em>Target saham ${num(g.exposure, 0)}% · kas ${num(100 - g.exposure, 0)}%${flowText}</em><small>${g.signs.length ? esc(g.signs.join(' · ')) : 'Tidak ada tanda pelemahan'}${topSec}${botSec}</small>`;
    el('atRuleSummary').innerHTML = `Risiko <b>${num(h.config.riskPerTrade, 1)}%</b> / posisi <span>·</span> Maks. <b>${h.config.maxHold} sesi</b>`;
    el('atRiskRule').textContent = `${num(h.config.riskPerTrade, 1)}% per posisi · ${num(h.config.portfolioRisk, 0)}% total`;
    const A = getActions(h);
    const c = (k) => A.filter((x) => x.action === k).length;
    el('atNextTitle').textContent = ['Buy', 'Add', 'Trim', 'Sell'].map((k) => `${c(k)} ${k}`).join(' · ');
    el('atNextText').textContent = `Sinyal EOD ${short(asof)}, eksekusi di open besok. Target equity ${num((state.regime || {}).exposure ?? 80, 0)}% (market ${(state.regime || {}).level || 'normal'}).${manual ? ` ${manual} level rencana diedit manual.` : ''}`;
    el('atDataIssue').hidden = h.complete;
    el('atDataIssue').textContent = h.complete ? '' : `Simulasi berhenti pada ${short(h.asOf)}: ${h.problem?.symbol} — ${h.problem?.reason}.`;
    el('apStorage').hidden = !storageNotice;
    el('apStorage').textContent = storageNotice;
    el('atMethodBody').innerHTML = `<div class="ap-formula"><b>Rekonsiliasi ekuitas</b><br>${rp(h.config.initial)} modal + ${rp(h.realized)} terealisasi + ${rp(h.unrealized)} posisi aktif = <b>${rp(h.nav)}</b>.</div><div class="ap-method-grid"><div><p><b>Sinyal dan waktu transaksi.</b> Simulasi dimulai seluruhnya dalam kas pada ${esc(short(h.first))}. Hanya konsensus penutupan sesi sebelumnya yang boleh menjadi order pembukaan sesi berjalan.</p></div><div><p><b>Biaya dan batas model.</b> Biaya beli ${num(h.config.buyFee)}%, jual ${num(h.config.sellFee)}%, slippage ${num(h.config.slippage)}% per sisi. Ini simulasi historis, bukan bukti transaksi aktual.</p></div></div>`;
    drawChart();
    renderTable();
  }

  function update(recalc = true) {
    state.regime = E.regime(state.at, config());
    const cf = T.settings(config());
    const g = state.regime;
    const all = E.consensus(state.at, state.minScore);
    const ok = E.candidates(state.at, cf).map((p) => ({
      ...p,
      techTilt: cf.techTilt,
      defaultLevels: cf.maxStop > 0 && p.defaultLevels ? { ...p.defaultLevels, stop: Math.max(p.defaultLevels.stop, p.price * (1 - cf.maxStop / 100)) } : p.defaultLevels,
    }));
    const okS = new Set(ok.map((p) => p.symbol));
    state.chased = all.filter((p) => !okS.has(p.symbol) && cf.maxChg > 0 && p.change >= cf.maxChg).map((p) => p.symbol);
    state.held = all.filter((p) => !okS.has(p.symbol) && !state.chased.includes(p.symbol)).map((p) => p.symbol);
    state.plan = E.allocate(ok, state.cap, overrides(), g.exposure, g.sectorRotation?.multipliers || {});
    if (recalc) {
      try {
        state.history = T.run(state.at, config());
      } catch (err) {
        el('atDataIssue').hidden = false;
        el('atDataIssue').textContent = `Simulasi belum dapat dihitung: ${err.message}`;
        el('apIndex').textContent = '—';
        return;
      }
    }
    render();
  }

  function showProof(symbol, triggerBtn) {
    const r = state.plan.rows.find((x) => x.symbol === symbol);
    if (!r) return;
    lastTrigger = triggerBtn;
    const d = el('apProofDialog');
    const proof = (arr, cls = '') => `<div class="ap-proof ${cls}">${arr.map((f) => `<div>${esc(f.name)}<small>${esc(f.group)}</small></div>`).join('')}</div>`;
    d.innerHTML = `<div class="ap-dhead"><div><div class="ap-label">Konsensus · EOD ${esc(dt(_UNI.days[state.at]))}</div><div class="flex items-center gap-2"><span class="ap-logo-wrap">${logoHTML(symbol)}</span><h2 id="apProofTitle">${esc(symbol)} · skor +${r.net}</h2></div></div><button class="ap-close" id="apProofClose" aria-label="Tutup">×</button></div><p>${esc(r.name)}<br>${r.positive.length} screener positif − ${r.warnings.length} peringatan = skor +${r.net}. Masuk konsensus ${esc(dt(r.entryDate))}, hari ke-${r.age + 1}.</p><h3>Screener positif</h3>${proof(r.positive)}${r.warnings.length ? `<h3>Screener peringatan</h3>${proof(r.warnings, 'warn')}` : ''}<div class="ap-preview ap-split">Teknikal ${r.tech ? r.tech.score : 0}/4${r.tech && r.tech.tags.length ? ` · ${esc(r.tech.tags.join(' · '))}` : ''}<br>RR ${r.risk.valid ? `1 : ${num(r.risk.rr)}` : '—'} · SL ${num(r.level?.stop, 0)} · TP ${num(r.level?.target, 0)}<br>Bobot target <b>${num(r.weight)}%</b></div><div class="ap-actions"><button class="ap-btn primary" id="apProofCloseBtn">Tutup</button></div>`;
    el('apProofClose').onclick = () => d.close();
    el('apProofCloseBtn').onclick = () => d.close();
    d.showModal();
  }

  function showLevels(symbol, triggerBtn) {
    const r = state.plan.rows.find((x) => x.symbol === symbol);
    if (!r) return;
    lastTrigger = triggerBtn;
    const d = el('apLevelDialog');
    const v = r.level || { entry: r.price, stop: null, target: null };
    d.innerHTML = `<div class="ap-dhead"><div><div class="ap-label">Trading plan · ${esc(dt(_UNI.days[state.at]))}</div><h2 id="apDialogTitle">Atur SL/TP ${esc(symbol)}</h2></div><button class="ap-close" id="apCancelX" aria-label="Tutup">×</button></div><p>Bobot target saat ini ${num(r.weight)}%. SL dan TP di bawah dipakai untuk menghitung RR dan bobot.</p><form id="apLevelForm"><div class="ap-form"><label>Entry (Rp)<input id="apEntry" type="number" step="any" min="0.000001" required value="${v.entry ?? ''}"></label><label>SL (Rp)<input id="apStop" type="number" step="any" min="0.000001" required value="${v.stop ?? ''}"></label><label>TP (Rp)<input id="apTarget" type="number" step="any" min="0.000001" required value="${v.target ?? ''}"></label></div><div class="ap-preview" id="apRRPreview" aria-live="polite"></div><p>RR dihitung sebelum fee dan slippage. Level manual hanya berlaku untuk plan tanggal ini.</p><div class="ap-actions"><button class="ap-btn subtle" type="button" id="apUseDefault">Reset otomatis</button><button class="ap-btn primary" type="submit" id="apApply">Simpan</button></div></form>`;
    const read = () => ({ entry: +el('apEntry').value, stop: +el('apStop').value, target: +el('apTarget').value });
    const preview = () => {
      const riskObj = E.risk(read());
      el('apApply').disabled = !riskObj.valid;
      el('apRRPreview').innerHTML = riskObj.valid
        ? `<div class="v">1 : ${num(riskObj.rr)}</div><div>Faktor RR ${num(riskObj.factor * 100, 1)}% · bobot dihitung ulang setelah disimpan</div><div class="s">TP untuk RR 1:3: Rp${num(riskObj.threshold)}.</div>`
        : `<span class="dn">${esc(riskObj.reason)}</span>`;
    };
    ['apEntry', 'apStop', 'apTarget'].forEach((id) => el(id).addEventListener('input', preview));
    el('apCancelX').onclick = () => d.close();
    el('apUseDefault').onclick = () => { const records = state.overrides[_UNI.days[state.at]]; if (records) delete records[symbol]; store(); d.close(); update(false); };
    el('apLevelForm').addEventListener('submit', (ev) => {
      ev.preventDefault();
      const level = read();
      if (!E.risk(level).valid) return;
      const date = _UNI.days[state.at];
      state.overrides[date] ||= {};
      state.overrides[date][symbol] = level;
      store();
      d.close();
      update(false);
    });
    preview();
    d.showModal();
  }

  function showHistory(symbol, triggerBtn) {
    const r = stockRow(symbol);
    if (!r) return;
    lastTrigger = triggerBtn;
    state.stockMode = 'price';
    const d = el('apStockDialog');
    const h = E.instrumentHistory(symbol, state.at);
    const m = E.instrumentMetrics(symbol, state.at, r.entryDate);
    const active = state.history?.active.find((p) => p.symbol === symbol);
    if (active) m.sinceEntry = active.returnPct;
    d.innerHTML = `<header class="ap-stock-head"><div class="ap-dhead"><div><div class="ap-label">CHART SAHAM · DATA ARSIP</div><div class="ap-stock-title"><span class="ap-logo-wrap">${logoHTML(symbol)}</span><h2 id="apStockTitle">${esc(symbol)}</h2><span>Last ${num(r.price, 0)}</span></div><div class="ap-stock-name">${esc(r.name)}</div></div><button class="ap-close" id="apStockClose" aria-label="Tutup">×</button></div><div class="ap-stock-asof">${esc(dt(_UNI.days[state.at]))}</div></header>
      <div class="ap-stock-metrics"><div><small>1 hari</small><b class="${tone(m.oneDay)}">${pct(m.oneDay)}</b><em>Terhadap sesi sebelumnya</em></div><div><small>1 minggu</small><b class="${tone(m.oneWeek)}">${pct(m.oneWeek)}</b><em>5 sesi</em></div><div><small>1 bulan</small><b class="${tone(m.oneMonth)}">${pct(m.oneMonth)}</b><em>${short(h.baseDate)} – ${short(h.endDate)}</em></div><div><small>${active ? 'Floating P/L' : 'Sejak masuk konsensus'}</small><b class="${tone(m.sinceEntry)}">${pct(m.sinceEntry)}</b><em>Sejak ${short(r.entryDate)}</em></div></div>
      <div class="ap-stock-toolbar"><div>Pergerakan satu bulan<small>${short(h.baseDate || h.points[0]?.date)} – ${short(h.endDate)} · ${h.points.length} observasi</small></div><div class="ap-toggle"><button data-stock-mode="price" class="on">Harga</button><button data-stock-mode="return">Return</button></div></div><div class="ap-chart ap-stock-chart" id="apStockChart"></div>
      <details class="ap-stock-history" open><summary>Riwayat harian · ${h.points.length} observasi</summary><div class="ap-daily-wrap"><table class="ap-daily-table"><thead><tr><th>Tanggal</th><th>Close</th><th>Return harian</th><th>Return kumulatif</th></tr></thead><tbody>${h.points.slice().reverse().map((p) => `<tr><td>${short(p.date)}</td><td>${num(p.close, 0)}</td><td class="${tone(p.dayReturn)}">${pct(p.dayReturn)}</td><td class="${tone(p.cumulative)}">${pct(p.cumulative)}</td></tr>`).join('')}</tbody></table></div></details>
      <footer class="ap-stock-foot"><div class="ap-actions"><button class="ap-btn subtle" id="apStockProof" ${state.plan.rows.some((p) => p.symbol === symbol) ? '' : 'disabled'}>Lihat screener</button></div></footer>`;
    const draw = () => {
      const returns = state.stockMode === 'return';
      d.querySelectorAll('[data-stock-mode]').forEach((b) => { b.classList.toggle('on', b.dataset.stockMode === state.stockMode); });
      C.mount(el('apStockChart'), { points: h.points, series: [{ key: returns ? 'cumulative' : 'close', name: returns ? `Return ${symbol}` : symbol, color: m.oneMonth == null || m.oneMonth >= 0 ? '#46C46E' : '#E2705C', width: 2.5 }], percent: returns, decimals: returns ? 2 : 0, area: true, height: 270, label: `Riwayat ${symbol}`, detail: (p) => (returns ? `Harga tutup Rp${num(p.close, 0)}` : `Return harian ${pct(p.dayReturn)}`) });
    };
    el('apStockClose').onclick = () => d.close();
    d.querySelectorAll('[data-stock-mode]').forEach((b) => { b.onclick = () => { state.stockMode = b.dataset.stockMode; draw(); }; });
    el('apStockProof').onclick = () => { d.close(); showProof(symbol, triggerBtn); };
    d.showModal();
    draw();
  }

  function showTrade(cycleId, triggerBtn) {
    lastTrigger = triggerBtn;
    const orders = state.history.orders.filter((r) => r.cycleId === cycleId);
    const closed = state.history.completed.find((c) => c.id === cycleId);
    const active = state.history.active.find((p) => p.cycle.id === cycleId);
    if (!orders.length) return;
    const realized = orders.reduce((s, r) => s + (r.pnl || 0), 0);
    const d = el('atTradeDialog');
    const p = orders[0];
    d.innerHTML = `<div class="ap-stock-head"><div class="ap-dhead"><div><div class="ap-label">TRADE #${cycleId} · ${closed ? 'CLOSED' : 'OPEN'}</div><div class="flex items-center gap-2"><span class="ap-logo-wrap">${logoHTML(p.symbol)}</span><h2 id="atTradeTitle">${esc(p.symbol)}</h2></div><div class="ap-stock-name">${esc(p.name)}</div></div><button class="ap-close" id="atTradeClose" aria-label="Tutup">×</button></div></div><div class="ap-stock-metrics"><div><small>Entry</small><b class="at-date-value">${short(p.entryDate)}</b></div><div><small>Exit</small><b class="at-date-value">${closed ? short(closed.exitDate) : 'Masih hold'}</b></div><div><small>Realized P/L</small><b class="${tone(realized)}">${compact(realized)}</b></div><div><small>Floating P/L</small><b class="${tone(active?.unrealized)}">${active ? compact(active.unrealized) : 'Rp0'}</b></div></div><div class="ap-table-wrap"><table class="ap-daily-table"><thead><tr><th>Tanggal</th><th>Aksi</th><th>Lot</th><th>Harga fill</th><th>Fee</th><th>Realized P/L</th></tr></thead><tbody>${orders.map((r) => `<tr><td>${short(r.date)}</td><td>${reason[r.reason] || r.reason}</td><td>${num(r.lots, 0)}</td><td>${num(r.price)}</td><td>${rp(r.fee)}</td><td class="${tone(r.pnl)}">${r.pnl == null ? '—' : rp(r.pnl)}</td></tr>`).join('')}</tbody></table></div><div class="ap-stock-foot">SL ${num(p.stop, 0)} · TP ${num(p.target, 0)}, dikunci sejak entry.</div>`;
    el('atTradeClose').onclick = () => d.close();
    d.showModal();
  }

  function showSettings() {
    lastTrigger = el('atRulesBtn');
    const d = el('atSettings');
    d.innerHTML = `<div class="ap-dhead"><div><div class="ap-label">OTOMATIS · TIDAK BISA DIUBAH</div><h2 id="atSettingsTitle">Aturan portofolio</h2></div><button class="ap-close" id="atSettingsClose" aria-label="Tutup">×</button></div>
    <p>Seperti indeks, bobot dan isi portofolio dihitung otomatis dari aturan di bawah. Pengguna tidak bisa mengubah bobot, SL, atau TP.</p>
    <div class="at-rules-static-list">
      <div class="at-rule-item"><span>Universe</span> <b>Konsensus screener skor +3</b></div>
      <div class="at-rule-item"><span>Urutan pengisian</span> <b>Teknikal 4/4 → 3/4 → konsensus lain</b></div>
      <div class="at-rule-item"><span>Kondisi pasar</span> <b>Teknikal IHSG vs MA20 (buruk jika IHSG &lt; MA20, normal jika IHSG ≥ MA20)</b></div>
      <div class="at-rule-item"><span>Target equity (normal / buruk)</span> <b>80% / 40%</b></div>
      <div class="at-rule-item"><span>Bobot maksimal per saham</span> <b>20%</b></div>
      <div class="at-rule-item"><span>Risk per posisi / total</span> <b>3% / 18% NAV</b></div>
      <div class="at-rule-item"><span>SL</span> <b>Level screener, maks 10% di bawah entry</b></div>
      <div class="at-rule-item"><span>TP</span> <b>Level screener (TP2)</b></div>
      <div class="at-rule-item"><span>Skip jika naik di hari sinyal</span> <b>≥ 13%</b></div>
      <div class="at-rule-item"><span>Min hold / max hold</span> <b>5 / 10 sesi</b></div>
      <div class="at-rule-item"><span>Eksekusi buy</span> <b>Pre-opening: antre limit 2% di bawah close kemarin. Bila harga pembukaan (IEP) tidak sampai ke limit, haka di open. Di lelang pembukaan semua order terisi di satu harga open, jadi harga beli = open</b></div>
      <div class="at-rule-item"><span>Eksekusi sell</span> <b>Open sesi berikutnya; SL/TP saat tersentuh</b></div>
      <div class="at-rule-item"><span>Fee beli / jual · slippage</span> <b>0,15% / 0,25% · 0,05%</b></div>
      <div class="at-rule-item"><span>Cooldown setelah sell</span> <b>1 sesi</b></div>
      <div class="at-rule-item"><span>Arus asing</span> <b>Tidak dipakai untuk skip; net jual asing hanya ditampilkan sebagai informasi</b></div>
    </div>
    <div class="ap-actions"><button class="ap-btn primary" id="atSettingsOk" type="button">Tutup</button></div>`;
    el('atSettingsClose').onclick = () => d.close();
    el('atSettingsOk').onclick = () => d.close();
    d.showModal();
  }

  function showBenchmarkAudit() {
    const a = state.comparison;
    if (!a?.rows.length) return;
    lastTrigger = el('atAuditBenchmark');
    const d = el('atBenchmarkDialog');
    const stats = a.stats;
    d.innerHTML = `<header class="ap-stock-head"><div class="ap-dhead"><div><div class="ap-label">HARGA PENUTUPAN · BASIS TANGGAL SAMA</div><h2 id="atBenchmarkTitle">Periksa benchmark</h2><div class="ap-stock-name">${short(a.firstDate)} – ${short(a.lastDate)} · ${a.rows.length} observasi</div></div><button class="ap-close" id="atBenchmarkClose" aria-label="Tutup">×</button></div></header><div class="at-benchmark-audit"><div class="at-benchmark-start">${['portfolio', 'ihsg', 'lq45'].map((k) => `<div><span>${k === 'portfolio' ? 'Avenir Picks' : k === 'ihsg' ? 'IHSG' : 'LQ45'}</span><b>${pct(stats[k].returnPct)}</b><span>${k === 'portfolio' ? rp(stats[k].start) : num(stats[k].start)} → ${k === 'portfolio' ? rp(stats[k].end) : num(stats[k].end)}</span></div>`).join('')}</div><p class="at-benchmark-notice">Selisih return Picks terhadap IHSG <b>${a.excess.ihsg == null ? '—' : `${num(a.excess.ihsg)} pp`}</b>; terhadap LQ45 <b>${a.excess.lq45 == null ? '—' : `${num(a.excess.lq45)} pp`}</b>.</p><div class="at-benchmark-table-wrap"><table class="ap-daily-table"><thead><tr><th>Tanggal</th><th>NAV Picks (Rp)</th><th>IHSG</th><th>LQ45</th><th>Picks (%)</th><th>IHSG (%)</th><th>LQ45 (%)</th></tr></thead><tbody>${a.rows.map((p) => `<tr><td>${short(p.date)}</td><td>${num(p.nav, 0)}</td><td>${num(p.ihsgClose)}</td><td>${num(p.lq45Close)}</td><td>${pct(p.portfolioReturn)}</td><td>${pct(p.ihsgReturn)}</td><td>${pct(p.lq45Return)}</td></tr>`).join('')}</tbody></table></div><div class="ap-actions"><button class="ap-btn" id="atExportBenchmark">Ekspor perbandingan CSV</button></div></div>`;
    el('atBenchmarkClose').onclick = () => d.close();
    el('atExportBenchmark').onclick = () => {
      const header = ['date', 'portfolio_nav', 'ihsg_close', 'lq45_close', 'portfolio_return_pct', 'ihsg_return_pct', 'lq45_return_pct'];
      const rows = a.rows.map((p) => [p.date, p.nav, p.ihsgClose, p.lq45Close, p.portfolioReturn, p.ihsgReturn, p.lq45Return]);
      const cell = (v) => `"${String(v ?? '').replace(/"/g, '""')}"`;
      const blob = new Blob([`\ufeff${[header, ...rows].map((r) => r.map(cell).join(',')).join('\r\n')}`], { type: 'text/csv;charset=utf-8;' });
      const url = URL.createObjectURL(blob);
      const link = document.createElement('a');
      link.href = url;
      link.download = `Avenir_Picks_Benchmark_${a.firstDate}_${a.lastDate}.csv`;
      document.body.appendChild(link);
      link.click();
      link.remove();
      setTimeout(() => URL.revokeObjectURL(url), 1000);
    };
    d.showModal();
  }

  function exportCSV() {
    const h = state.history;
    if (!h) return;
    let header; let rows;
    if (state.tab === 'active') {
      header = ['as_of', 'symbol', 'name', 'cycle_id', 'entry_date', 'age_sessions', 'shares', 'lots', 'avg_buy_price', 'close', 'stop', 'target', 'weight_pct', 'unrealized_pnl', 'return_pct'];
      rows = h.active.map((p) => [h.asOf, p.symbol, p.name, p.cycle.id, p.entryDate, p.age, p.qty, p.qty / h.config.lot, p.avgEntry, p.close, p.stop, p.target, p.weight, p.unrealized, p.returnPct]);
    } else if (state.tab === 'consensus') {
      header = ['as_of', 'symbol', 'name', 'positive_screeners', 'net_score', 'entry_plan', 'stop_plan', 'target_plan', 'rr_plan', 'planned_weight_pct'];
      rows = state.plan.rows.map((r) => [_UNI.days[state.at], r.symbol, r.name, r.count, r.net, r.level?.entry, r.level?.stop, r.level?.target, r.risk.rr, r.weight]);
    } else {
      header = ['date', 'symbol', 'cycle_id', 'signal_date', 'entry_date', 'side', 'shares', 'lots', 'fill_price', 'fee', 'cash_flow', 'realized_pnl_net', 'realized_return_pct', 'reason'];
      const list = (state.tab === 'realized' ? h.realizations : h.orders).filter((r) => !state.search || r.symbol.includes(state.search));
      rows = list.map((r) => [r.date, r.symbol, r.cycleId, r.signalDate, r.entryDate, r.side, r.qty, r.lots, r.price, r.fee, r.cashFlow, r.pnl, r.returnPct, r.reason]);
    }
    const cell = (v) => { let s = String(v ?? ''); if (typeof v === 'string' && /^[=+@\t\r-]/.test(s)) s = `'${s}`; return `"${s.replace(/"/g, '""')}"`; };
    const blob = new Blob([`\ufeff${[header, ...rows].map((r) => r.map(cell).join(',')).join('\r\n')}`], { type: 'text/csv;charset=utf-8;' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = `Avenir_Picks_${state.tab}_${_UNI.days[state.at]}.csv`;
    document.body.appendChild(a);
    a.click();
    a.remove();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
  }

  // Render Shell
  host.innerHTML = `<header class="at-head"><div><div class="at-eyebrow">AVENIR / MODEL PORTFOLIO</div><h1>Avenir Picks</h1><p>Konsensus bergerak. Portofolio ikut berubah.</p></div><div class="at-head-right"><div id="apDate"></div><button class="ap-btn subtle" id="atRulesBtn">Aturan portofolio</button></div></header>
  <div class="at-toolbar"><label>Tanggal evaluasi<select id="apSession" aria-label="Tanggal evaluasi">${_UNI.days.map((d, i) => (i >= 25 ? `<option value="${i}" ${i === state.at ? 'selected' : ''}>${esc(dt(d))}</option>` : '')).reverse().join('')}</select></label><div class="at-toolbar-info" id="atRuleSummary"></div><button class="ap-btn" id="apExport">Ekspor CSV</button></div>
  <div class="at-regime" id="atRegime" role="status"></div>
  <div class="ap-message" id="apStorage" role="status" hidden></div><div class="ap-message" id="atDataIssue" role="status" hidden></div>
  <div class="at-metrics"><div class="at-metric at-nav"><span>Nilai portofolio</span><strong id="apIndex">—</strong><small id="atCapital"></small></div><div class="at-metric"><span id="atReturnLabel">Return periode</span><strong id="atReturn">—</strong><small id="atNet"></small></div><div class="at-metric"><span>Realized P/L</span><strong id="atRealized">—</strong><small id="atRealizedSub"></small></div><div class="at-metric"><span>Floating P/L</span><strong id="atFloating">—</strong><small id="atFloatingSub"></small></div><div class="at-metric"><span>Cash</span><strong id="atCash">—</strong><small id="atCashSub"></small></div></div>
  <section class="ap-card at-chart-card"><div class="at-chart-head"><div><h2>Kinerja portofolio</h2><p id="apChartDates"></p></div><div class="ap-toggle" role="group" aria-label="Rentang grafik"><button data-ap-range="1m" class="on" aria-pressed="true">1B</button><button data-ap-range="3m" aria-pressed="false">3B</button><button data-ap-range="6m" aria-pressed="false">6B</button><button data-ap-range="ytd" aria-pressed="false">YTD</button><button data-ap-range="1y" aria-pressed="false">1Y</button><button data-ap-range="all" aria-pressed="false">Max</button></div></div><div class="at-chart-topline"><div class="at-view-tabs" role="group" aria-label="Jenis grafik"><button data-ap-chart="return" class="on" aria-pressed="true">Kinerja</button><button data-ap-chart="pnl" aria-pressed="false">P/L</button><button data-ap-chart="drawdown" aria-pressed="false">Drawdown</button></div><div class="at-benchmark-controls"><label><span class="ap-sr-only">Pembanding</span><select id="atBenchChoice" aria-label="Pembanding"><option value="both">IHSG + LQ45</option><option value="ihsg">IHSG</option><option value="lq45">LQ45</option></select></label><div class="ap-chart-legend" id="atChartLegend"></div></div></div><div class="ap-chart" id="apChart"><div class="ap-loading">Merekonstruksi transaksi setiap sesi…</div></div><div class="at-activity-head"><span>Aktivitas order <small>klik untuk detail</small></span><span><i class="at-buy-dot"></i>Buy <i class="at-sell-dot"></i>Sell</span></div><div id="atActivity" class="at-activity"></div><div class="at-chart-footer"><span id="apChartWindowNote"></span><span>Picks bersih biaya · indeks harga tanpa dividen</span></div><div class="at-benchmark-source"><div id="atBenchmarkSource"></div><button class="at-link" id="atAuditBenchmark">Periksa angka benchmark</button></div></section>
  <div class="at-health"><div><span>Saham dipegang</span><b id="atPositionN">—</b></div><div><span>Trade selesai</span><b id="atCycleN">—</b></div><div><span>Win rate</span><b id="atWin">—</b></div><div><span>Max drawdown</span><b class="dn" id="atDD">—</b></div><div><span>Tanpa 5 trade terbaik</span><b id="atEx5">—</b></div><div><span>Bulan positif</span><b id="atPosMonths">—</b></div><div><span>Risiko ke SL</span><b id="atRisk">—</b></div><div><span>Total fee</span><b id="atFees">—</b></div></div>
  <section class="ap-card at-journal"><div class="at-journal-head"><div class="at-journal-tabs" role="tablist" aria-label="Isi portofolio"><button role="tab" data-at-tab="active" aria-selected="true">Portofolio <span id="atActiveCount"></span></button><button role="tab" data-at-tab="realized" aria-selected="false">Realized <span id="atRealizedCount"></span></button><button role="tab" data-at-tab="consensus" aria-selected="false">Trading plan <span id="atConsensusCount"></span></button><button role="tab" data-at-tab="orders" aria-selected="false">Riwayat order <span id="atOrderCount"></span></button></div><div class="at-table-tools"><label class="at-search"><span class="ap-sr-only">Cari saham</span><input id="atSearch" type="search" placeholder="Cari kode saham" autocomplete="off" aria-label="Cari saham"></label><select id="atReason" aria-label="Filter alasan keluar"><option value="all">Semua alasan</option><option value="stop">Cut loss</option><option value="target">Take profit</option><option value="CONSENSUS_EXIT">Sell (keluar konsensus)</option><option value="TIME_EXIT">Batas waktu</option><option value="rebalance">Kurangi bobot / risiko</option></select></div></div><div class="at-table-description"><p id="apTableNote"></p><button id="atClearDate" class="at-link" hidden>Semua tanggal</button></div><div class="ap-table-wrap" id="apTable" role="tabpanel"></div><div id="atPager" class="at-pager" hidden></div><div class="ap-note" id="apTableFoot"></div></section>
  <section class="at-rules-strip"><div><span class="at-eyebrow">EXIT OTOMATIS</span><h3>Selalu ada jalan keluar</h3><p>Stop, target, konsensus gugur, atau batas waktu. Penjualan sebagian juga masuk realisasi.</p></div><div><span class="at-eyebrow">RISIKO DIBATASI</span><h3 id="atRiskRule">—</h3><p>Jumlah lot mengikuti batas risiko, bobot, dan kas. Stop & target posisi dikunci saat masuk.</p></div><div><span class="at-eyebrow">SESI BERIKUTNYA</span><h3 id="atNextTitle">—</h3><p id="atNextText"></p></div></section>
  <details class="ap-method" id="apMethod"><summary>Asumsi simulasi, perhitungan, dan sumber data</summary><div id="atMethodBody"></div></details>`;

  document.body.insertAdjacentHTML('beforeend', `<dialog class="ap-dialog" id="apLevelDialog" aria-labelledby="apDialogTitle"></dialog><dialog class="ap-dialog" id="apProofDialog" aria-labelledby="apProofTitle"></dialog><dialog class="ap-dialog ap-stock-dialog" id="apStockDialog" aria-labelledby="apStockTitle"></dialog><dialog class="ap-dialog at-settings-dialog" id="atSettings" aria-labelledby="atSettingsTitle"></dialog><dialog class="ap-dialog ap-stock-dialog" id="atTradeDialog" aria-labelledby="atTradeTitle"></dialog><dialog class="ap-dialog ap-stock-dialog" id="atBenchmarkDialog" aria-labelledby="atBenchmarkTitle"></dialog>`);

  el('apSession').addEventListener('change', () => { state.at = +el('apSession').value; state.ledgerDate = ''; state.page = 1; update(); });
  el('apExport').addEventListener('click', exportCSV);
  el('atRulesBtn').addEventListener('click', showSettings);
  el('atBenchChoice').addEventListener('change', () => { state.benchmarkChoice = el('atBenchChoice').value; drawChart(); });
  el('atAuditBenchmark').addEventListener('click', showBenchmarkAudit);
  el('atSearch').addEventListener('input', () => { state.search = el('atSearch').value.toUpperCase().trim(); state.page = 1; renderTable(); });
  el('atReason').addEventListener('change', () => { state.reasonFilter = el('atReason').value; state.page = 1; renderTable(); });
  el('atClearDate').addEventListener('click', () => { state.ledgerDate = ''; state.page = 1; renderTable(); });

  host.onclick = (e) => {
    const b = e.target.closest('button');
    if (!b) return;
    if (b.hasAttribute('data-ap-range')) { state.range = b.dataset.apRange; drawChart(); }
    else if (b.dataset.apChart) { state.chartMode = b.dataset.apChart; drawChart(); }
    else if (b.dataset.atPage) { state.page = +b.dataset.atPage; renderTable(); }
    else if (b.dataset.atTab) { state.page = 1; state.tab = b.dataset.atTab; state.reasonFilter = 'all'; el('atReason').value = 'all'; renderTable(); }
    else if (b.dataset.apHistory) { showHistory(b.dataset.apHistory, b); }
    else if (b.dataset.apProof) { showProof(b.dataset.apProof, b); }
    else if (b.dataset.apEdit) { showLevels(b.dataset.apEdit, b); }
    else if (b.dataset.atCycle) { showTrade(+b.dataset.atCycle, b); }
    else if (b.dataset.atDay) { state.page = 1; state.search = ''; el('atSearch').value = ''; state.reasonFilter = 'all'; el('atReason').value = 'all'; state.ledgerDate = b.dataset.atDay; state.tab = 'orders'; renderTable(); el('apTableNote').scrollIntoView({ block: 'center', behavior: 'smooth' }); }
  };

  for (const id of dialogIds) {
    const d = el(id);
    d.addEventListener('close', () => {
      if (id === 'apStockDialog' && el('apStockChart')) C.clear(el('apStockChart'));
      if (lastTrigger && document.contains(lastTrigger)) lastTrigger.focus({ preventScroll: true });
    });
    d.addEventListener('click', (e) => {
      if (e.target === d) {
        const r = d.getBoundingClientRect();
        if (e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom) d.close();
      }
    });
  }

  update();
}

let modelInitialized = false;

function startModelModule() {
  if (!hostEl.value) return;
  cleanupDialogs();
  modelInitialized = true;
  hostEl.value.innerHTML = '<div style="padding:32px;text-align:center;color:#8a94a6;font-size:13px;">Menyiapkan simulasi portofolio Avenir Picks…</div>';
  requestAnimationFrame(() => {
    setTimeout(() => {
      initModule();
    }, 0);
  });
}

onMounted(async () => {
  await loadCombinedState();
  if (!combinedPortfolio.value?.seeded) {
    startModelModule();
  }
});

watch(picksSource, async (val) => {
  if (val === 'model') {
    await nextTick();
    if (!modelInitialized) {
      startModelModule();
    } else {
      window.dispatchEvent(new Event('resize'));
    }
  }
});

watch(() => [props.uni, props.benchmarks], () => {
  if (!combinedPortfolio.value?.seeded || picksSource.value === 'model') {
    startModelModule();
  } else {
    modelInitialized = false;
  }
});
onUnmounted(cleanupDialogs);
</script>

<style>
.avc-sw {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  max-width: 1460px;
  margin: 12px auto 8px;
}
.avc-seg {
  display: inline-flex;
  gap: 4px;
  padding: 4px;
  background: #141715;
  border: 1px solid #262a27;
  border-radius: 10px;
}
.avc-seg button {
  border: 0;
  background: transparent;
  color: #8E9B92;
  font-size: 13px;
  font-weight: 500;
  padding: 7px 14px;
  border-radius: 7px;
  cursor: pointer;
  transition: all .15s;
}
.avc-seg button.on {
  background: #1d6848;
  color: #fff;
  font-weight: 600;
}
.avc-status {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  font-size: 12px;
  color: #46C46E;
  background: rgba(70, 196, 110, 0.08);
  border: 1px solid rgba(70, 196, 110, 0.25);
  padding: 5px 11px;
  border-radius: 999px;
}
.avc-dot {
  width: 7px;
  height: 7px;
  border-radius: 50%;
  background: #46C46E;
  display: inline-block;
}
.ap-subtabs {
  display: flex;
  max-width: 1460px;
  margin: 12px auto 4px;
  border-bottom: 1px solid #22252c;
}
.ap-subtabs button {
  flex: 1;
  border: 0;
  background: transparent;
  padding: 12px 8px 10px;
  font-size: 13.5px;
  font-weight: 500;
  color: #7E9285;
  cursor: pointer;
  border-bottom: 2px solid transparent;
  margin-bottom: -1px;
  transition: color .15s, border-color .15s;
}
.ap-subtabs button:hover { color: #CFE0D5; }
.ap-subtabs button.on {
  color: #EAF4ED;
  font-weight: 600;
  border-bottom-color: #EAF4ED;
}
.ap.at {
  --ap-green: #46C46E; --ap-red: #E2705C; --ap-ink: #EAEAE7; --ap-muted: #8E8E88; --ap-line: #2E2E2E;
  --sans: Arial, Arimo, 'Liberation Sans', 'DejaVu Sans', sans-serif;
  font-family: var(--sans); font-size: 16px; line-height: 1.55; color: var(--ap-ink);
  max-width: 1460px; margin: 8px auto 0; padding: 28px; background: #121212; border: 1px solid #2E2E2E; border-radius: 18px;
}
.ap [hidden], .ap-dialog [hidden] { display: none !important; }
.ap button, .ap select, .ap input, .ap-dialog button, .ap-dialog select, .ap-dialog input { font: inherit; line-height: 1.4; }
.ap button, .ap-dialog button { cursor: pointer; }
.ap button:disabled, .ap-dialog button:disabled { opacity: .4; cursor: not-allowed; }
.ap h1 { font-size: 34px; line-height: 1.1; font-weight: 650; letter-spacing: -.045em; }
.ap h2 { font-size: 19px; font-weight: 600; letter-spacing: -.025em; line-height: 1.4; }
.ap h3 { font-size: 17px; line-height: 1.5; font-weight: 600; letter-spacing: -.02em; }
.at-eyebrow { display: block; font-size: 12px; letter-spacing: .11em; font-weight: 600; color: #B6B6B0; margin-bottom: 9px; }
.at-head { display: flex; justify-content: space-between; align-items: center; gap: 24px; margin-bottom: 26px; }
.at-head p { margin-top: 9px; font-size: 16px; color: #8E8E88; }
.at-head-right { display: flex; align-items: center; gap: 20px; }
.at-head #apDate { text-align: right; display: flex; flex-direction: column; gap: 4px; font-size: 14px; white-space: nowrap; }
.at-archive { font-size: 12px; color: #8E8E88; }
.at-toolbar { display: flex; flex-wrap: wrap; gap: 14px; align-items: flex-end; padding: 18px 0 22px; border-top: 1px solid #2E2E2E; border-bottom: 1px solid #2E2E2E; margin-bottom: 25px; }
.at-toolbar label { display: grid; gap: 7px; color: #B6B6B0; font-size: 14px; min-width: 155px; }
.at-toolbar label:first-child { min-width: 210px; }
.at-toolbar select, .at-table-tools select, .ap-dialog select { min-height: 42px; background-color: #151515; color: #CFCFCA; border: 1px solid #383838; border-radius: 10px; padding: 10px 36px 10px 12px; font-size: 14px; }
.at-toolbar-info { margin-left: auto; align-self: center; font-size: 13px; color: #8E8E88; display: flex; gap: 7px; flex-wrap: wrap; max-width: 255px; padding-top: 22px; }
.ap-btn { min-height: 42px; border-radius: 10px; padding: 10px 15px; font-size: 14px !important; font-weight: 500; display: inline-flex; align-items: center; justify-content: center; gap: 6px; white-space: nowrap; border: 1px solid #1e6a48; background: #1d6848; color: #fff; }
.ap-btn:hover { background: #104d32; border-color: #104d32; }
.ap-btn.subtle { background: #151515; color: #CFCFCA; border-color: #383838; }
.ap-btn.subtle:hover { background: #15251b; border-color: #2E9E55; }
.ap-btn.primary { background: #155d3e; color: #fff; border-color: #155d3e; }
.ap-message { border: 1px solid rgba(217, 155, 62, .32); background: #2a2214; padding: 13px 16px; border-radius: 8px; margin: 0 0 20px; color: #D99B3E; font-size: 14px; }
.at-regime { display: grid; grid-template-columns: auto auto 1fr; align-items: center; gap: 4px 14px; margin: 0 0 14px; padding: 10px 14px; border: 1px solid #26303d; border-left: 3px solid #22c55e; border-radius: 14px; background: rgba(34, 197, 94, .06); font-size: 12.5px; }
.at-regime span { color: #8b97a8; text-transform: uppercase; letter-spacing: .06em; font-size: 10.5px; }
.at-regime b { font-size: 14px; color: #22c55e; }
.at-regime em { font-style: normal; font-weight: 600; color: #e6edf5; }
.at-regime small { grid-column: 1 / -1; color: #8b97a8; font-size: 11.5px; }
.at-regime.waspada { border-left-color: #f59e0b; background: rgba(245, 158, 11, .07); }
.at-regime.waspada b { color: #f59e0b; }
.at-regime.buruk { border-left-color: #ef4444; background: rgba(239, 68, 68, .07); }
.at-regime.buruk b { color: #ef4444; }
.at-metrics { display: grid; grid-template-columns: 1.15fr repeat(4, 1fr); margin-bottom: 24px; border-radius: 18px; background: linear-gradient(180deg, #171a18 0%, #141514 100%); border: 1px solid #262a27; overflow: hidden; }
.at-metric { padding: 23px 18px; border-right: 1px solid #232624; min-width: 0; }
.at-metric:last-child { border-right: 0; }
.at-metric > span { display: block; color: #8f968f; font-size: 12px; min-height: 22px; }
.at-metric strong { display: block; font-size: 27px; font-weight: 600; letter-spacing: -.01em; line-height: 1.3; margin-top: 9px; white-space: nowrap; font-variant-numeric: tabular-nums; }
.at-metric small { display: block; font-size: 12px; color: #8E8E88; line-height: 1.6; margin-top: 8px; }
.at-nav { background: #15251b; }
.at-nav strong { color: #46C46E; font-size: 29px; }
.ap-card { border: 1px solid #262a27; border-radius: 18px; background: linear-gradient(180deg, #171a18 0%, #141514 100%); margin-bottom: 22px; overflow: hidden; }
.at-chart-card { padding: 20px 23px 0; }
.at-chart-head { display: flex; align-items: center; justify-content: space-between; gap: 20px; margin-bottom: 22px; }
.at-chart-head p { font-size: 13px; color: #8E8E88; margin-top: 5px; }
.ap-toggle { display: inline-flex; gap: 2px; padding: 3px; border: 1px solid #2E2E2E; background: #121212; border-radius: 7px; }
.ap-toggle button { font-size: 14px; border: 0; background: transparent; color: #8E8E88; min-width: 44px; padding: 7px 10px; font-weight: 600; border-radius: 5px; }
.ap-toggle button.on { background: #151515; color: #CFCFCA; }
.at-chart-topline { display: flex; align-items: center; justify-content: space-between; gap: 18px; margin-bottom: 18px; flex-wrap: wrap; }
.at-view-tabs { display: flex; align-items: center; gap: 23px; border-bottom: 1px solid #2E2E2E; }
.at-view-tabs button { font-size: 14px; background: none; border: 0; border-bottom: 2px solid transparent; color: #8E8E88; padding: 0 0 11px; white-space: nowrap; }
.at-view-tabs button.on { color: #46C46E; border-bottom-color: #2E9E55; font-weight: 600; }
.at-benchmark-controls { display: flex; align-items: center; gap: 15px; flex-wrap: wrap; }
.at-benchmark-controls select { min-height: 34px; border: 1px solid #383838; border-radius: 6px; background: #151515; color: #B6B6B0; padding: 7px 14px; font-size: 13px; }
.ap-chart-legend { display: flex; align-items: center; gap: 20px; flex-wrap: wrap; font-size: 13px; color: #8E8E88; }
.ap-chart-legend > span { display: inline-flex; align-items: center; gap: 7px; }
.ap-chart-legend i { width: 14px; height: 3px; display: inline-block; border-radius: 2px; }
.apx-read { display: flex; flex-wrap: wrap; align-items: center; gap: 8px 10px; padding: 12px 14px; margin: 0 0 10px; background: #101010; border: 1px solid #242424; border-radius: 10px; }
.apx-date { background: none; border: 0; padding: 0 6px 0 0; margin-right: 4px; text-align: left; color: #EAEAE7; font-size: 13px !important; font-weight: 600; min-width: 128px; cursor: pointer; }
.apx-date span { display: block; margin-bottom: 2px; font-size: 10.5px; font-weight: 500; letter-spacing: .06em; text-transform: uppercase; color: #7C7C76; }
.apx-chips { display: flex; flex-wrap: wrap; gap: 6px; flex: 1; }
.apx-chip { display: inline-flex; align-items: center; gap: 7px; background: #171717; border: 1px solid #2a2a2a; border-radius: 999px; padding: 5px 11px 5px 9px; color: #B6B6B0; font-size: 12.5px !important; }
.apx-chip i { width: 9px; height: 9px; border-radius: 50%; display: inline-block; }
.apx-chip b { color: #EAEAE7; font-weight: 700; }
.apx-chip.off { opacity: .38; }
.apx-detail { width: 100%; font-size: 12px; color: #7C7C76; }
.apx-hint { font-size: 11.5px; color: #5f5f5a; margin: 2px 0 6px; }
.at-activity-head { display: flex; justify-content: space-between; align-items: center; gap: 15px; margin: 4px 0 9px; color: #8E8E88; font-size: 12px; }
.at-buy-dot, .at-sell-dot { display: inline-block; width: 6px; height: 6px; border-radius: 1px; background: #2E9E55; }
.at-sell-dot { background: #C9843A; margin-left: 8px; }
.at-activity { display: flex; gap: 4px; padding: 0 66px 9px 4px; height: 48px; align-items: flex-end; border-bottom: 1px solid #2E2E2E; overflow: hidden; }
.at-activity button { flex: 1; min-width: 0; display: flex; align-items: flex-end; justify-content: center; gap: 2px; height: 37px; padding: 3px 1px; background: transparent; border: 0; }
.at-activity i { display: block; width: 34%; max-width: 15px; min-width: 2px; border-radius: 2px 2px 0 0; }
.at-buy-bar { background: #2E9E55; }
.at-sell-bar { background: #C9843A; }
.at-chart-footer { display: flex; justify-content: space-between; gap: 16px; flex-wrap: wrap; padding: 15px 0 18px; font-size: 12px; color: #8E8E88; }
.at-benchmark-source { display: flex; align-items: center; justify-content: space-between; gap: 16px; border-top: 1px solid #2E2E2E; padding: 14px 0 18px; font-size: 12px; color: #8E8E88; }
.at-health { display: grid; grid-template-columns: repeat(8, 1fr); gap: 10px; padding: 0 0 22px; }
.at-health > div { background: #161816; border: 1px solid #232624; border-radius: 14px; padding: 12px 14px; display: flex; flex-direction: column; gap: 5px; }
.at-health span { color: #8E8E88; font-size: 12px; }
.at-health b { font-size: 15px; font-weight: 500; color: #CFCFCA; }
.at-journal-head { padding: 0 20px; border-bottom: 1px solid #2E2E2E; display: flex; align-items: center; gap: 12px; flex-wrap: wrap; justify-content: space-between; }
.at-journal-tabs { display: flex; gap: 6px; align-items: center; flex-wrap: wrap; padding: 10px 0; }
.at-journal-tabs > button { background: none; border: 1px solid transparent; border-radius: 999px; padding: 8px 14px; font-size: 14px; color: #8E8E88; display: inline-flex; gap: 7px; align-items: center; white-space: nowrap; }
.at-journal-tabs > button.on { background: #1d2a21; border-color: #2c4a35; color: #7ddc97; font-weight: 600; }
.at-journal-tabs span { font-size: 12px; font-weight: 500; background: #15251b; padding: 1px 6px; border-radius: 4px; color: #8E8E88; }
.at-table-tools { display: flex; align-items: center; gap: 8px; margin: 10px 0; }
.at-search input { border: 1px solid #2E2E2E; border-radius: 10px; padding: 9px 12px; color: #CFCFCA; background: #151515; font-size: 14px; width: 175px; min-height: 38px; }
.at-table-description { display: flex; justify-content: space-between; align-items: center; gap: 12px; padding: 15px 20px; color: #8E8E88; font-size: 13px; }
.at-link { display: inline-block; color: #B6B6B0; border: 0; background: none; font-size: 13px !important; padding: 0; margin-top: 7px; text-decoration: underline; }
.ap-table-wrap { overflow-x: auto; }
.ap-table { width: 100%; border-collapse: collapse; font-size: 14px; white-space: nowrap; font-variant-numeric: tabular-nums; }
.ap-table th { font-size: 11.5px; font-weight: 500; text-align: right; color: #7f857f; padding: 13px 15px; border-bottom: 1px solid #2E2E2E; }
.ap-table td { text-align: right; padding: 14px 15px; border-bottom: 1px solid #212321; color: #B6B6B0; vertical-align: middle; }
.ap-table th:first-child, .ap-table td:first-child { text-align: left; min-width: 170px; padding-left: 20px; position: sticky; left: 0; z-index: 1; background: #151515; }
.ap-table tbody tr:hover td { background: #1a1d1b; }
.ap-ticker-cell { display: inline-flex; align-items: flex-start; gap: 9px; text-align: left; }
.ap-ticker-info { display: flex; flex-direction: column; align-items: flex-start; }
.ap-logo-wrap { width: 22px; height: 22px; margin-top: 1px; flex-shrink: 0; display: inline-flex; align-items: center; justify-content: center; }
.ap-logo-img { width: 22px; height: 22px; border-radius: 4px; object-fit: contain; background: rgba(255, 255, 255, 0.05); }
.ap-logo-fallback { width: 22px; height: 22px; border-radius: 4px; background: rgba(16, 185, 129, 0.2); color: #34d399; font-weight: 700; font-size: 10px; display: inline-flex; align-items: center; justify-content: center; text-transform: uppercase; }
.ap-symbol { border: 0; background: none; padding: 0; font-size: 16px !important; font-weight: 650; color: #CFCFCA; }
.ap-name { display: block; margin-top: 4px; font-size: 12px; color: #8E8E88; max-width: 180px; white-space: normal; }
.ap-row-sub { display: block; margin-top: 5px; font-size: 12px; color: #8E8E88; }
.ap-hits { font-size: 13px !important; color: #B6B6B0; background: #121212; border: 1px solid #383838; border-radius: 6px; padding: 5px 9px; }
.at-status { display: inline-flex; background: #121212; color: #B6B6B0; font-size: 12px; border-radius: 5px; padding: 4px 7px; }
.at-status.exit { background: #2a1a17; color: #E2705C; }
.at-status.sell { background: #2a2214; color: #D99B3E; }
.at-act { display: inline-block; min-width: 44px; text-align: center; font-size: 11.5px; font-weight: 600; border-radius: 999px; padding: 3px 10px; margin-right: 6px; background: #202320; color: #a9b0a9; }
.at-act.buy { background: #163b24; color: #6fe08f; }
.at-act.add { background: #14302a; color: #6ccfb4; }
.at-act.trim { background: #3a2f14; color: #e3b955; }
.at-act.sell { background: #3d1d19; color: #f08a78; }
.ap-note { font-size: 12px; line-height: 1.8; color: #8E8E88; padding: 14px 20px; border-top: 1px solid #2E2E2E; background: #151515; }
.at-pager { padding: 15px 20px; display: flex; align-items: center; justify-content: space-between; gap: 15px; border-top: 1px solid #2E2E2E; font-size: 13px; color: #8E8E88; }
.at-pager > div { display: flex; align-items: center; gap: 15px; }
.at-rules-strip { display: grid; grid-template-columns: repeat(3, 1fr); gap: 28px; padding: 6px 2px 22px; }
.at-rules-strip > div { padding-right: 22px; border-right: 1px solid #2E2E2E; }
.at-rules-strip > div:last-child { padding-right: 0; border: 0; }
.ap-method { border-top: 1px solid #2E2E2E; padding-top: 17px; }
.ap-method summary { font-size: 14px; color: #8E8E88; cursor: pointer; }
.ap-formula { background: #15251b; border: 1px solid #2E2E2E; padding: 18px 20px; border-radius: 9px; font-size: 14px; margin: 20px 0; color: #B6B6B0; }
.ap-method-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 30px; font-size: 14px; color: #8E8E88; }
.ap .up, .ap-dialog .up { color: #46C46E !important; }
.ap .dn, .ap-dialog .dn { color: #E2705C !important; }
.ap-muted { color: #8E8E88 !important; }
.ap-empty { padding: 40px 25px; text-align: center; color: #8E8E88; font-size: 14px; }
.ap-dialog { font-family: var(--sans); font-size: 16px; line-height: 1.6; margin: auto; width: 680px; max-width: calc(100vw - 32px); max-height: calc(100dvh - 48px); overflow: auto; background: #151515; color: #CFCFCA; border: 1px solid #383838; border-radius: 15px; padding: 26px; color-scheme: dark; }
.ap-dialog::backdrop { background: #071e16a8; backdrop-filter: blur(6px); }
.ap-dhead { display: flex; justify-content: space-between; align-items: flex-start; gap: 18px; }
.ap-label { font-size: 12px; color: #8E8E88; letter-spacing: .04em; }
.ap-dialog h2 { font-size: 26px; font-weight: 600; color: #CFCFCA; margin-top: 6px; }
.ap-close { display: inline-flex; align-items: center; justify-content: center; background: #121212; border: 1px solid #2E2E2E; border-radius: 8px; width: 38px; height: 38px; color: #8E8E88; font-size: 24px !important; }
.ap-form, .at-settings-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 13px; margin: 23px 0 18px; }
.at-settings-grid { grid-template-columns: repeat(2, 1fr); gap: 18px; }
.ap-form label, .at-settings-grid label { display: grid; gap: 8px; color: #8E8E88; font-size: 14px; }
.ap-form input, .at-settings-grid input { font-size: 16px; color: #CFCFCA; background: #151515; border: 1px solid #383838; border-radius: 7px; padding: 11px 12px; width: 100%; }
.ap-preview { padding: 17px 19px; background: #121212; border: 1px solid #2E2E2E; border-radius: 9px; font-size: 14px; color: #8E8E88; }
.ap-preview .v { font-size: 26px; color: #B6B6B0; font-weight: 600; }
.ap-proof { display: grid; gap: 8px; margin-top: 10px; }
.ap-proof > div { padding: 11px 14px; background: #121212; border: 1px solid #2E2E2E; border-radius: 7px; color: #8E8E88; font-size: 14px; }
.ap-proof small { display: block; font-size: 12px; margin-top: 4px; }
.ap-proof.warn > div { background: #2a2214; border-color: rgba(217, 155, 62, .32); color: #D99B3E; }
.ap-actions { display: flex; flex-wrap: wrap; justify-content: flex-end; gap: 10px; margin-top: 23px; }
.ap-stock-dialog { width: 1060px; padding: 0; }
.ap-stock-head { padding: 24px 26px 20px; border-bottom: 1px solid #2E2E2E; }
.ap-stock-metrics { display: grid; grid-template-columns: repeat(4, 1fr); padding: 20px 26px; gap: 20px; }
.ap-stock-metrics > div { border-right: 1px solid #2E2E2E; padding-right: 14px; }
.ap-stock-metrics > div:last-child { border: 0; }
.ap-stock-metrics small { display: block; color: #8E8E88; font-size: 12px; }
.ap-stock-metrics b { display: block; font-size: 24px; font-weight: 500; color: #B6B6B0; margin-top: 5px; }
.ap-stock-toolbar { display: flex; justify-content: space-between; align-items: center; gap: 16px; padding: 9px 26px 5px; color: #8E8E88; font-size: 14px; }
.ap-stock-chart { margin: 0 20px; }
.ap-daily-wrap { max-height: 300px; overflow: auto; }
.ap-daily-table { width: 100%; border-collapse: collapse; font-size: 14px; white-space: nowrap; color: #8E8E88; }
.ap-daily-table th { position: sticky; top: 0; background: #121212; font-size: 12px; padding: 12px 24px; text-align: right; border-bottom: 1px solid #2E2E2E; }
.ap-daily-table td { padding: 12px 24px; text-align: right; border-bottom: 1px solid #2E2E2E; }
.ap-daily-table th:first-child, .ap-daily-table td:first-child { text-align: left; }
.ap-stock-foot { padding: 18px 26px 22px; border-top: 1px solid #2E2E2E; font-size: 12px; color: #8E8E88; }
.at-benchmark-audit { padding: 22px 26px; }
.at-benchmark-start { display: grid; grid-template-columns: repeat(3, 1fr); gap: 14px; margin-bottom: 22px; }
.at-benchmark-start > div { padding: 14px 16px; border: 1px solid #2E2E2E; background: #121212; border-radius: 8px; font-size: 13px; }
.at-benchmark-start b { display: block; font-size: 19px; color: #B6B6B0; }
.at-benchmark-table-wrap { max-height: 300px; overflow: auto; }
.at-rules-static-list { display: grid; gap: 0; margin: 16px 0; max-height: 440px; overflow-y: auto; padding-right: 6px; }
.at-rule-item { display: flex; justify-content: space-between; align-items: flex-start; gap: 20px; padding: 11px 4px; border-bottom: 1px solid #242424; font-size: 13.5px; line-height: 1.45; }
.at-rule-item:last-child { border-bottom: 0; }
.at-rule-item span { color: #8E8E88; flex: 0 0 38%; }
.at-rule-item b { color: #EAEAE7; font-weight: 600; text-align: right; flex: 1; }
@media (max-width: 1000px) {
  .at-metrics { grid-template-columns: repeat(2, 1fr); }
  .at-nav { grid-column: 1 / -1; }
  .at-health { grid-template-columns: repeat(4, 1fr); }
}
@media (max-width: 760px) {
  .ap.at { padding: 16px 13px; border-radius: 13px; }
  .at-head { display: block; }
  .at-head-right { margin-top: 14px; justify-content: space-between; }
  .at-health { grid-template-columns: repeat(2, 1fr); }
  .at-rules-strip { grid-template-columns: 1fr; }
  .at-rules-strip > div { border-right: 0; border-bottom: 1px solid #2E2E2E; padding: 0 0 16px; }
  .ap-method-grid, .ap-form, .at-settings-grid, .at-benchmark-start { grid-template-columns: 1fr; }
  .ap-stock-metrics { grid-template-columns: repeat(2, 1fr); }
}
</style>

