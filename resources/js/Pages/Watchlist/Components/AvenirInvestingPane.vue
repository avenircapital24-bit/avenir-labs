<template>
  <div v-if="X" class="ap at sv-root">
    <!-- Toolbar Tanggal Evaluasi -->
    <div class="at-toolbar sv-idxdate">
      <label>
        Tanggal evaluasi
        <select v-model="atD" aria-label="Tanggal evaluasi">
          <option v-for="d in evalDates" :key="d" :value="d">{{ longDate(d) }}</option>
        </select>
      </label>
    </div>

    <!-- Hero -->
    <section class="sv-hero">
      <div class="sv-top">
        <span class="sv-label">
          <b class="sv-pname">{{ X.name }}</b> bobot dividend yield
        </span>
        <button type="button" class="sv-icon" @click="showRules = true" :aria-label="`Rule ${X.name}`" :title="`Rule ${X.name}`">
          <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round">
            <path d="M4 7h10M18 7h2M4 17h4M12 17h8" />
            <circle cx="16" cy="7" r="2" />
            <circle cx="10" cy="17" r="2" />
          </svg>
        </button>
      </div>

      <div class="sv-hero-grid">
        <div class="sv-hero-left">
          <div class="sv-big">{{ cp(X.nav) }}</div>
          <div class="sv-gain" :class="gain >= 0 ? 'up' : 'dn'">
            {{ gain >= 0 ? '+' : '' }}{{ cp(gain) }} ({{ pc(X.ret) }})
            <span>sejak {{ dd(X.start) }}</span>
          </div>
        </div>

        <div class="sv-grid">
          <div><b>{{ cp(X.initial) }}</b><span>Modal</span></div>
          <div><b>{{ cp(X.cash) }}</b><span>Cash · {{ nf((100 * X.cash) / X.nav, 1) }}%</span></div>
          <div><b>{{ X.holdings.length }}</b><span>Saham</span></div>
          <div><b>{{ dd(X.next) }}</b><span>Rebalance berikutnya</span></div>
          <div><b class="dn">{{ pc(X.mdd) }}</b><span>Max drawdown</span></div>
          <div><b class="up">{{ cp(D.net) }}</b><span>Dividen cair</span></div>
        </div>
      </div>
    </section>

    <!-- Interactive SVG Chart vs IHSG & LQ45 -->
    <div class="svc" v-if="chartData">
      <div class="svc-read" aria-live="polite">
        <span class="svc-val" :class="chartData.chg >= 0 ? 'up' : 'dn'">
          {{ hoverPt ? `${cp(hoverPt.val)} · ${pc(hoverPt.port)}` : pc(chartData.chg) }}
        </span>
        <span class="svc-date">
          {{ hoverPt ? dd(hoverPt.date) : `${dd(chartData.pts[0][0])} – ${dd(chartData.pts.at(-1)[0])}` }}
        </span>
      </div>

      <div class="svc-legend">
        <button type="button" class="svc-chip" disabled>
          <i :style="{ background: chartData.col }"></i>
          {{ X.name }}
          <b :class="(hoverPt ? hoverPt.port : chartData.chg) >= 0 ? 'up' : 'dn'">
            {{ pc(hoverPt ? hoverPt.port : chartData.chg) }}
          </b>
        </button>
        <button
          type="button"
          class="svc-chip"
          :class="{ off: !vis.ihsg }"
          @click="vis.ihsg = !vis.ihsg"
        >
          <i style="background:#91A799"></i>
          IHSG
          <b :class="(hoverPt ? hoverPt.ihsg : chartData.lastIhsg) >= 0 ? 'up' : 'dn'">
            {{ (hoverPt ? hoverPt.ihsg : chartData.lastIhsg) == null ? '—' : pc(hoverPt ? hoverPt.ihsg : chartData.lastIhsg) }}
          </b>
        </button>
        <button
          type="button"
          class="svc-chip"
          :class="{ off: !vis.lq45 }"
          @click="vis.lq45 = !vis.lq45"
        >
          <i style="background:#e0a84a"></i>
          LQ45
          <b :class="(hoverPt ? hoverPt.lq45 : chartData.lastLq45) >= 0 ? 'up' : 'dn'">
            {{ (hoverPt ? hoverPt.lq45 : chartData.lastLq45) == null ? '—' : pc(hoverPt ? hoverPt.lq45 : chartData.lastLq45) }}
          </b>
        </button>
      </div>

      <div class="svc-plot">
        <svg
          ref="svgEl"
          :viewBox="`0 0 ${chartData.W} ${chartData.H}`"
          preserveAspectRatio="none"
          @pointermove="onHover"
          @pointerdown="onHover"
          @pointerleave="hoverIdx = null"
        >
          <defs>
            <linearGradient id="svIdxGrad" x1="0" y1="0" x2="0" y2="1">
              <stop offset="0%" :stop-color="chartData.col" stop-opacity="0.22" />
              <stop offset="75%" :stop-color="chartData.col" stop-opacity="0.03" />
              <stop offset="100%" :stop-color="chartData.col" stop-opacity="0" />
            </linearGradient>
          </defs>
          <line
            x1="0"
            :x2="chartData.W"
            :y1="chartData.yZero"
            :y2="chartData.yZero"
            stroke="#2C4838"
            stroke-width="1"
            stroke-dasharray="2 5"
            vector-effect="non-scaling-stroke"
          />
          <path :d="chartData.areaPath" fill="url(#svIdxGrad)" />
          <path
            v-if="vis.ihsg && chartData.ihsgPath"
            :d="chartData.ihsgPath"
            fill="none"
            stroke="#91A799"
            stroke-width="1.5"
            stroke-dasharray="5 4"
            stroke-linecap="round"
            vector-effect="non-scaling-stroke"
            opacity="0.9"
          />
          <path
            v-if="vis.lq45 && chartData.lq45Path"
            :d="chartData.lq45Path"
            fill="none"
            stroke="#e0a84a"
            stroke-width="1.5"
            stroke-dasharray="5 4"
            stroke-linecap="round"
            vector-effect="non-scaling-stroke"
            opacity="0.9"
          />
          <path
            :d="chartData.linePath"
            fill="none"
            :stroke="chartData.col"
            stroke-width="2.6"
            stroke-linejoin="round"
            stroke-linecap="round"
            vector-effect="non-scaling-stroke"
          />
          <line
            v-if="hoverPt"
            :x1="hoverPt.x"
            :x2="hoverPt.x"
            y1="0"
            :y2="chartData.H"
            stroke="#5F6E65"
            stroke-width="1"
            vector-effect="non-scaling-stroke"
          />
        </svg>
        <i
          class="svc-dot"
          :style="{
            left: `${(100 * chartData.lastPt[0]) / chartData.W}%`,
            top: `${(100 * chartData.lastPt[1]) / chartData.H}%`,
            background: chartData.col,
            boxShadow: `0 0 0 5px ${chartData.col}33`,
          }"
        ></i>
        <i
          v-if="hoverPt"
          class="svc-dot"
          :style="{
            left: `${(100 * hoverPt.x) / chartData.W}%`,
            top: `${(100 * hoverPt.y) / chartData.H}%`,
            background: chartData.col,
          }"
        ></i>
      </div>

      <div class="svc-seg" role="group" aria-label="Rentang grafik">
        <button
          v-for="[k, l] in [['1m', '1B'], ['3m', '3B'], ['6m', '6B'], ['1y', '1Y'], ['all', 'Semua']]"
          :key="k"
          type="button"
          :class="{ on: range === k }"
          @click="range = k"
        >
          {{ l }}
        </button>
      </div>
    </div>

    <!-- 5 Journal Tabs -->
    <div class="at-journal-tabs sv-idxtabs" role="tablist" style="margin-top:26px">
      <button type="button" role="tab" :class="{ on: tab === 'hold' }" @click="tab = 'hold'">Portofolio</button>
      <button type="button" role="tab" :class="{ on: tab === 'div' }" @click="tab = 'div'">Dividen</button>
      <button type="button" role="tab" :class="{ on: tab === 'real' }" @click="tab = 'real'">Realized</button>
      <button type="button" role="tab" :class="{ on: tab === 'reb' }" @click="tab = 'reb'">Rebalance</button>
      <button type="button" role="tab" :class="{ on: tab === 'tr' }" @click="tab = 'tr'">
        Transaksi <span v-if="tradeLogRows.length" style="opacity:.7">({{ tradeLogRows.length }})</span>
      </button>
    </div>

    <!-- Combined Order Desk Banner (F4) jika sudah di-seed -->
    <div v-if="deskPortfolio?.seeded" class="sv-reb" style="margin: 12px 0; border-color: rgba(70,196,110,.35);">
      <div>
        <b>Portofolio Gabungan Order Desk</b>
        <span style="margin-left:8px;color:#46C46E;font-weight:600">{{ cp(deskPortfolio.nav) }}</span>
        <span style="margin-left:8px;opacity:.8">Kas {{ cp(deskPortfolio.cash) }} · {{ (deskPortfolio.holdings || []).length }} saham</span>
      </div>
    </div>

    <!-- Tab 1: Portofolio -->
    <template v-if="tab === 'hold'">
      <div class="sv-listhead"><b>Saham</b><span>{{ X.holdings.length }} saham</span></div>
      <div class="sv-list">
        <div v-for="h in X.holdings" :key="h.symbol" class="sv-row">
          <div class="sv-l flex items-center gap-2">
            <img 
              v-if="!failedLogos[h.symbol]" 
              :src="getLogoUrl(h.symbol)" 
              :alt="h.symbol" 
              class="w-5 h-5 rounded object-contain bg-white/5 shrink-0" 
              @error="onLogoError(h.symbol)" 
            />
            <div v-else class="w-5 h-5 rounded bg-emerald-500/20 text-emerald-400 font-bold text-[9px] flex items-center justify-center shrink-0 uppercase">
              {{ (h.symbol || '').slice(0, 2) }}
            </div>
            <div>
              <b>{{ h.symbol }}</b>
              <span>{{ nf(h.lots) }} lot · avg {{ nf(h.avg) }}</span>
              <small>Bobot {{ nf(h.weight, 1) }}% · Yield {{ h.yld != null ? nf(h.yld, 1) + '%' : '—' }}</small>
            </div>
          </div>
          <div class="sv-r">
            <b>{{ cp(h.value) }}</b>
            <span :class="h.pnl >= 0 ? 'up' : 'dn'">{{ h.pnl >= 0 ? '+' : '' }}{{ cp(h.pnl) }} ({{ pc(h.pnlPct) }})</span>
            <small>ROE {{ h.roe != null ? nf(h.roe, 1) + '%' : '—' }} · PER {{ h.per != null ? nf(h.per, 1) : '—' }}</small>
          </div>
        </div>
      </div>
    </template>

    <!-- Tab 2: Dividen -->
    <template v-else-if="tab === 'div'">
      <div class="sv-grid sv-divsum">
        <div><b class="up">{{ cp(D.net) }}</b><span>Cair</span></div>
        <div><b>{{ cp(D.pending) }}</b><span>Belum cair</span></div>
        <div><b>{{ nf(D.yieldPct, 2) }}%</b><span>Yield on modal</span></div>
        <div><b>{{ D.n }}×</b><span>Dapat dividen</span></div>
      </div>
      <div class="sv-listhead"><b>Dividen</b><span>net PPh {{ D.tax || 10 }}%</span></div>
      <div class="sv-divfilter">
        <button type="button" :class="{ on: divShow !== 'all' }" @click="divShow = 'got'">Diterima {{ D.n }}</button>
        <button type="button" :class="{ on: divShow === 'all' }" @click="divShow = 'all'">Semua emiten {{ D.n + (D.missed || 0) }}</button>
      </div>
      <div class="sv-list">
        <div v-for="(v, idx) in filteredDivs" :key="idx" class="sv-row" :class="{ 'sv-miss': v.status === 'lewat' }">
          <div class="sv-l flex items-center gap-2">
            <img 
              v-if="!failedLogos[v.symbol]" 
              :src="getLogoUrl(v.symbol)" 
              :alt="v.symbol" 
              class="w-5 h-5 rounded object-contain bg-white/5 shrink-0" 
              @error="onLogoError(v.symbol)" 
            />
            <div v-else class="w-5 h-5 rounded bg-emerald-500/20 text-emerald-400 font-bold text-[9px] flex items-center justify-center shrink-0 uppercase">
              {{ (v.symbol || '').slice(0, 2) }}
            </div>
            <div>
              <b>{{ v.symbol }}</b>
              <span>{{ v.typ ? v.typ + ' · ' : '' }}Rp{{ nf(v.dps, v.dps % 1 ? 2 : 0) }}/lbr<template v-if="v.status !== 'lewat'"> · {{ nf(v.lots) }} lot</template></span>
              <small>
                Cum {{ dd(v.cum) }}
                <template v-if="v.status === 'lewat' && v.why"> · {{ v.why }}</template>
                <template v-else-if="v.pay"> · bayar {{ dd(v.pay) }}</template>
              </small>
            </div>
          </div>
          <div class="sv-r">
            <template v-if="v.status === 'lewat'">
              <b>—</b>
              <small><i class="sv-tag">Tidak dapat</i></small>
            </template>
            <template v-else>
              <b :class="v.status === 'cair' ? 'up' : ''">{{ cp(v.net) }}</b>
              <small><i class="sv-tag" :class="{ in: v.status === 'cair' }">{{ v.status === 'cair' ? 'Cair' : 'Belum cair' }}</i></small>
            </template>
          </div>
        </div>
      </div>
    </template>

    <!-- Tab 3: Realized -->
    <template v-else-if="tab === 'real'">
      <div class="sv-grid sv-divsum">
        <div><b :class="R.total >= 0 ? 'up' : 'dn'">{{ R.total >= 0 ? '+' : '' }}{{ cp(R.total) }}</b><span>Realized P/L</span></div>
        <div><b>{{ R.n ? nf((100 * R.win) / R.n, 0) + '%' : '—' }}</b><span>Win rate · {{ R.win }}/{{ R.n }}</span></div>
      </div>
      <div class="sv-listhead"><b>Realized</b><span>jual saat rebalance</span></div>
      <div class="sv-list" v-if="X.realized.length">
        <div v-for="(x, idx) in X.realized" :key="idx" class="sv-row">
          <div class="sv-l flex items-center gap-2">
            <img 
              v-if="!failedLogos[x.symbol]" 
              :src="getLogoUrl(x.symbol)" 
              :alt="x.symbol" 
              class="w-5 h-5 rounded object-contain bg-white/5 shrink-0" 
              @error="onLogoError(x.symbol)" 
            />
            <div v-else class="w-5 h-5 rounded bg-emerald-500/20 text-emerald-400 font-bold text-[9px] flex items-center justify-center shrink-0 uppercase">
              {{ (x.symbol || '').slice(0, 2) }}
            </div>
            <div>
              <b>{{ x.symbol }}</b>
              <span>{{ nf(x.lots) }} lot · avg {{ nf(x.avg) }} → {{ nf(x.px) }}</span>
              <small>{{ dd(x.date) }} · {{ x.full ? 'jual semua' : 'kurangi bobot' }}</small>
            </div>
          </div>
          <div class="sv-r">
            <b :class="x.pnl >= 0 ? 'up' : 'dn'">{{ x.pnl >= 0 ? '+' : '' }}{{ cp(x.pnl) }}</b>
            <span :class="x.pnl >= 0 ? 'up' : 'dn'">{{ pc(x.pnlPct) }}</span>
          </div>
        </div>
      </div>
      <div v-else class="sv-hint">Belum ada penjualan</div>
    </template>

    <!-- Tab 4: Rebalance -->
    <template v-else-if="tab === 'reb'">
      <div class="sv-listhead"><b>Riwayat rebalance</b><span>bulanan</span></div>
      <div class="sv-reb-list">
        <div v-for="(r, idx) in X.rebal.slice().reverse()" :key="idx" class="sv-reb">
          <b>{{ dd(r.date) }}</b>
          <span>{{ r.n }} saham</span>
          <div class="sv-tags">
            <i v-for="t in r.masuk" :key="'in-' + t" class="sv-tag in">+{{ t }}</i>
            <i v-for="t in r.keluar" :key="'out-' + t" class="sv-tag out">−{{ t }}</i>
            <i v-if="!r.masuk.length && !r.keluar.length" class="sv-tag">Tidak ada perubahan</i>
          </div>
        </div>
      </div>
    </template>

    <!-- Tab 5: Log Transaksi (F7 tradeLog) -->
    <template v-else>
      <div class="sv-listhead"><b>Log transaksi</b><span>{{ tradeLogRows.length }} transaksi</span></div>
      <div class="sv-list" v-if="tradeLogRows.length">
        <div v-for="(tr, idx) in tradeLogRows" :key="idx" class="sv-row">
          <div class="sv-l flex items-center gap-2">
            <img 
              v-if="!failedLogos[tr.symbol]" 
              :src="getLogoUrl(tr.symbol)" 
              :alt="tr.symbol" 
              class="w-5 h-5 rounded object-contain bg-white/5 shrink-0" 
              @error="onLogoError(tr.symbol)" 
            />
            <div v-else class="w-5 h-5 rounded bg-emerald-500/20 text-emerald-400 font-bold text-[9px] flex items-center justify-center shrink-0 uppercase">
              {{ (tr.symbol || '').slice(0, 2) }}
            </div>
            <div>
              <b>{{ tr.symbol }}</b>
              <span :class="tr.side === 'B' ? 'up' : 'dn'">{{ tr.side === 'B' ? 'Beli' : 'Jual' }} · {{ nf(tr.lots) }} lot</span>
              <small>{{ dd(tr.date) }}</small>
            </div>
          </div>
          <div class="sv-r">
            <b>{{ cp(tr.lots * 100 * tr.px) }}</b>
            <span>@ Rp{{ nf(tr.px, tr.px % 1 ? 1 : 0) }}</span>
          </div>
        </div>
      </div>
      <div v-else class="sv-hint">Belum ada log transaksi</div>
    </template>

    <p class="sv-note">
      Simulasi Rp100 jt sejak {{ dd(X.start) }}, net fee, termasuk dividen net. Data {{ dd(X.asof) }}.
    </p>

    <!-- Rules Modal -->
    <div v-if="showRules" class="sv-modal-bg" @click.self="showRules = false">
      <div class="sv-modal">
        <div class="ap-dhead">
          <div>
            <h2>Rule {{ X.name }}</h2>
            <p class="ap-muted">{{ X.fullName }}</p>
          </div>
          <button type="button" class="ap-close" @click="showRules = false">×</button>
        </div>
        <dl class="sv-rules-dl">
          <template v-for="(r, idx) in X.rules" :key="idx">
            <dt>{{ r[0] }}</dt>
            <dd>{{ r[1] }}</dd>
          </template>
        </dl>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue';
import axios from 'axios';

const props = defineProps({
  investingIndex: { type: Object, required: true },
  benchmarks: { type: Object, required: true },
});

const X0 = props.investingIndex;
const deskPortfolio = ref(null);
const failedLogos = ref({});
const getLogoUrl = (sym) => (sym ? `https://assets.stockbit.com/logos/companies/${sym.toUpperCase()}.png` : '');
const onLogoError = (sym) => {
  if (sym) failedLogos.value[sym] = true;
};

onMounted(async () => {
  try {
    const res = await axios.get('/api/portfolio/invest');
    if (res.data) deskPortfolio.value = res.data;
  } catch {
    // fallback ke model backtest
  }
});

const tradeLogRows = computed(() => {
  const raw = X0?.tradeLog || [];
  const cut = atD.value;
  return raw
    .filter((t) => !cut || t[0] <= cut)
    .map((t) => ({ date: t[0], symbol: t[1], side: t[2], lots: Number(t[3] || 0), px: Number(t[4] || 0) }))
    .slice()
    .reverse();
});
const evalDates = computed(() => (X0?.navs || []).map((p) => p[0]).slice().reverse());
const atD = ref(X0?.navs?.at(-1)?.[0] || '');
const range = ref('all');
const tab = ref('hold');
const divShow = ref('all');
const vis = ref({ ihsg: true, lq45: true });
const hoverIdx = ref(null);
const svgEl = ref(null);
const showRules = ref(false);

const X = computed(() => {
  if (!X0) return null;
  const d = atD.value;
  if (!d || !X0.snap || !X0.snap[d] || d === X0.navs.at(-1)?.[0]) return X0;
  const sn = X0.snap[d];
  const nav = sn[0];
  const cash = sn[1];
  const cur = new Map((X0.holdings || []).map((h) => [h.symbol, h]));
  const holdings = sn[2].map(([sym, lots, avg, close, yld]) => {
    const v = lots * 100 * close;
    const c = lots * 100 * avg;
    const m = cur.get(sym);
    return {
      symbol: sym, lots, avg, last: close, value: v, pnl: v - c, pnlPct: c ? 100 * (v / c - 1) : 0,
      weight: (100 * v) / nav, yld, roe: m ? m.roe : null,
      per: m && m.per != null && m.last ? (m.per * close) / m.last : null, sector: m ? m.sector : '',
    };
  });
  const navs = X0.navs.filter((p) => p[0] <= d);
  let pk = 0;
  let mdd = 0;
  for (const p of navs) {
    pk = Math.max(pk, p[1]);
    mdd = Math.min(mdd, p[1] / pk - 1);
  }
  const div = (X0.div || []).filter((v) => v.cum <= d).map((v) => (v.status === 'lewat' ? v : { ...v, status: v.pay && v.pay <= d ? 'cair' : 'belum' }));
  const ok = div.filter((v) => v.status !== 'lewat');
  const net = ok.filter((v) => v.status === 'cair').reduce((a, v) => a + v.net, 0);
  const pend = ok.filter((v) => v.status === 'belum').reduce((a, v) => a + v.net, 0);
  const realized = (X0.realized || []).filter((x) => x.date <= d);
  const rebal = X0.rebal.filter((r) => r.date <= d);
  const nx = X0.rebal.find((r) => r.date > d);
  return {
    ...X0, nav, cash, ret: 100 * (nav / X0.initial - 1), navs, holdings, mdd: 100 * mdd,
    div, divSum: { ...X0.divSum, net, pending: pend, n: ok.length, missed: div.length - ok.length, yieldPct: (100 * (net + pend)) / X0.initial },
    realized, realSum: { total: realized.reduce((a, x) => a + x.pnl, 0), n: realized.length, win: realized.filter((x) => x.pnl > 0).length },
    rebal, next: nx ? nx.date : X0.next, asof: d,
  };
});

const gain = computed(() => (X.value ? X.value.nav - X.value.initial : 0));
const D = computed(() => X.value?.divSum || { net: 0, pending: 0, yieldPct: 0, n: 0 });
const R = computed(() => X.value?.realSum || { total: 0, n: 0, win: 0 });
const filteredDivs = computed(() => (X.value?.div || []).slice().reverse().filter((v) => divShow.value === 'all' || v.status !== 'lewat'));

function smooth(P) {
  if (P.length < 3) return 'M' + P.map((p) => `${p[0].toFixed(1)} ${p[1].toFixed(1)}`).join('L');
  let d = `M${P[0][0].toFixed(1)} ${P[0][1].toFixed(1)}`;
  const t = 0.17;
  for (let i = 0; i < P.length - 1; i++) {
    const p0 = P[i - 1] || P[i];
    const p1 = P[i];
    const p2 = P[i + 1];
    const p3 = P[i + 2] || p2;
    let c1y = p1[1] + (p2[1] - p0[1]) * t;
    let c2y = p2[1] - (p3[1] - p1[1]) * t;
    const lo = Math.min(p1[1], p2[1]);
    const hi = Math.max(p1[1], p2[1]);
    c1y = Math.max(lo, Math.min(hi, c1y));
    c2y = Math.max(lo, Math.min(hi, c2y));
    d += `C${(p1[0] + (p2[0] - p0[0]) * t).toFixed(1)} ${c1y.toFixed(1)} ${(p2[0] - (p3[0] - p1[0]) * t).toFixed(1)} ${c2y.toFixed(1)} ${p2[0].toFixed(1)} ${p2[1].toFixed(1)}`;
  }
  return d;
}

const chartData = computed(() => {
  const N = X.value?.navs || [];
  if (N.length < 2) return null;
  const months = { '1m': 1, '3m': 3, '6m': 6, '1y': 12 }[range.value];
  let pts = N;
  if (months) {
    const end = new Date(`${N.at(-1)[0]}T00:00:00`);
    end.setMonth(end.getMonth() - months);
    const cut = end.toISOString().slice(0, 10);
    const i = N.findLastIndex((p) => p[0] <= cut);
    pts = N.slice(Math.max(0, i));
    if (pts.length < 2) pts = N;
  } else if (X.value.initial != null) {
    const ihsgDates = props.benchmarks?.ihsg?.d || [];
    const pd = ihsgDates.filter((d) => d < N[0][0]).at(-1) || N[0][0];
    pts = [[pd, X.value.initial], ...N];
  }
  const v0 = pts[0][1];
  const port = pts.map((p) => 100 * (p[1] / v0 - 1));
  const chg = port.at(-1);
  const col = chg >= 0 ? '#35D68F' : '#f07b72';

  const bs = { ihsg: [], lq45: [] };
  for (const k of ['ihsg', 'lq45']) {
    const bObj = props.benchmarks?.[k];
    if (!bObj?.d?.length) { bs[k] = pts.map(() => null); continue; }
    const m = new Map(bObj.d.map((d, idx) => [d, bObj.c[idx]]));
    const ks = [...m.keys()].sort();
    let j = -1;
    const at = (d) => {
      while (j + 1 < ks.length && ks[j + 1] <= d) j++;
      return j >= 0 ? m.get(ks[j]) : null;
    };
    const raw = pts.map((p) => at(p[0]));
    const b0 = raw[0];
    bs[k] = raw.map((v) => (v != null && b0 ? 100 * (v / b0 - 1) : null));
  }

  const all = port
    .concat(vis.value.ihsg ? bs.ihsg.filter((v) => v != null) : [])
    .concat(vis.value.lq45 ? bs.lq45.filter((v) => v != null) : []);
  const W = 640; const H = 230; const PT = 14; const PB = 10;
  const lo = Math.min(0, ...all);
  const hi = Math.max(0, ...all);
  const pad = (hi - lo) * 0.08 || 1;
  const x = (i) => 8 + (i * (W - 16)) / (pts.length - 1);
  const y = (v) => PT + ((hi + pad - v) * (H - PT - PB)) / (hi - lo + 2 * pad);
  const P = port.map((v, i) => [x(i), y(v)]);
  const linePath = smooth(P);
  const areaPath = `${linePath}L${P.at(-1)[0].toFixed(1)} ${H}L${P[0][0].toFixed(1)} ${H}Z`;
  const bl = (k) => {
    const arr = bs[k].map((v, i) => (v == null ? null : [x(i), y(v)])).filter(Boolean);
    return arr.length > 1 ? smooth(arr) : '';
  };

  return {
    W, H, pts, port, bs, P, chg, col, yZero: y(0),
    linePath, areaPath,
    ihsgPath: bl('ihsg'), lq45Path: bl('lq45'),
    lastPt: P.at(-1),
    lastIhsg: bs.ihsg.filter((v) => v != null).at(-1) ?? null,
    lastLq45: bs.lq45.filter((v) => v != null).at(-1) ?? null,
  };
});

const hoverPt = computed(() => {
  if (hoverIdx.value == null || !chartData.value) return null;
  const i = hoverIdx.value;
  const c = chartData.value;
  return {
    x: c.P[i][0], y: c.P[i][1], date: c.pts[i][0], val: c.pts[i][1],
    port: c.port[i], ihsg: c.bs.ihsg[i], lq45: c.bs.lq45[i],
  };
});

function onHover(ev) {
  if (!svgEl.value || !chartData.value) return;
  const r = svgEl.value.getBoundingClientRect();
  const cx = (ev.touches ? ev.touches[0].clientX : ev.clientX) - r.left;
  const c = chartData.value;
  const i = Math.max(0, Math.min(c.pts.length - 1, Math.round(((cx / r.width) * c.W - 8) / ((c.W - 16) / (c.pts.length - 1)))));
  hoverIdx.value = i;
}

const nf = (v, d = 0) => Number(v).toLocaleString('id-ID', { minimumFractionDigits: d, maximumFractionDigits: d });
const cp = (v) => (v < 0 ? '-' : '') + 'Rp' + (Math.abs(v) >= 1e9 ? nf(Math.abs(v) / 1e9, 2) + ' M' : Math.abs(v) >= 1e6 ? nf(Math.abs(v) / 1e6, 2) + ' jt' : nf(Math.abs(v) / 1e3, 0) + ' rb');
const pc = (v) => (v > 0 ? '+' : v < 0 ? '−' : '') + nf(Math.abs(v), 2) + '%';
const dd = (d) => (d ? new Date(`${d}T00:00:00`).toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' }) : '—');
const longDate = (d) => (d ? new Date(`${d}T00:00:00`).toLocaleDateString('id-ID', { day: 'numeric', month: 'long', year: 'numeric' }) : '—');
</script>

<style scoped>
.sv-root { max-width: 1460px; margin: 8px auto 0; padding: 24px 28px; background: #121212; border: 1px solid #2E2E2E; border-radius: 18px; color: #EAEAE7; }
.sv-top { display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px; }
.sv-pname { color: #E8F2EB; font-weight: 700; margin-right: 6px; }
.sv-label { font-size: 13px; color: #8BA092; }
.sv-icon { background: transparent; border: 1px solid #2E2E2E; border-radius: 8px; padding: 6px; color: #8BA092; cursor: pointer; }
.sv-hero-grid { display: grid; grid-template-columns: 1fr 2fr; gap: 24px; align-items: start; margin-bottom: 20px; }
.sv-big { font-size: 34px; font-weight: 700; color: #ECF6EF; }
.sv-gain { font-size: 13px; margin-top: 4px; }
.sv-gain span { color: #8BA092; margin-left: 4px; }
.sv-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 16px 20px; }
.sv-grid b { display: block; font-size: 14px; }
.sv-grid span { font-size: 11.5px; color: #8BA092; }
.up { color: #35D68F; } .dn { color: #f07b72; }
.svc { margin: 16px 0; }
.svc-read { display: flex; justify-content: space-between; margin-bottom: 8px; }
.svc-val { font-size: 15px; font-weight: 600; }
.svc-date { color: #7C9083; font-size: 13px; }
.svc-legend { display: flex; flex-wrap: wrap; gap: 6px; margin-bottom: 10px; }
.svc-chip { display: inline-flex; align-items: center; gap: 6px; background: #15241C; border: 1px solid #21372B; color: #C7CFC9; border-radius: 999px; padding: 6px 10px; font-size: 12.5px; cursor: pointer; }
.svc-chip.off { opacity: 0.45; }
.svc-chip i { width: 10px; height: 3px; display: inline-block; }
.svc-plot { position: relative; height: clamp(180px, 40vw, 240px); }
.svc-plot svg { width: 100%; height: 100%; display: block; overflow: visible; }
.svc-dot { position: absolute; width: 9px; height: 9px; border-radius: 50%; transform: translate(-50%, -50%); pointer-events: none; }
.svc-seg { display: flex; gap: 4px; margin-top: 14px; max-width: 420px; }
.svc-seg button { flex: 1; background: none; border: 0; color: #8BA092; font-weight: 600; padding: 8px 0; border-radius: 999px; cursor: pointer; }
.svc-seg button.on { background: #1C3025; color: #E8F2EB; }
.sv-listhead { display: flex; justify-content: space-between; padding: 14px 0 8px; border-bottom: 1px solid #242424; font-size: 13px; }
.sv-list { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 0 24px; }
.sv-row { display: flex; justify-content: space-between; gap: 10px; padding: 12px 0; border-bottom: 1px solid #222; }
.sv-l b, .sv-r b { display: block; font-size: 13.5px; }
.sv-l span, .sv-l small, .sv-r small { display: block; font-size: 11.5px; color: #8BA092; }
.sv-r { text-align: right; }
.sv-divfilter { display: flex; gap: 6px; margin: 10px 0; }
.sv-divfilter button { border: 1px solid #2E2E2E; background: transparent; color: #8BA092; border-radius: 999px; padding: 5px 12px; font-size: 12px; cursor: pointer; }
.sv-divfilter button.on { background: #1C3025; color: #E8F2EB; }
.sv-reb { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; padding: 12px 0; border-bottom: 1px solid #222; }
.sv-tags { display: flex; flex-wrap: wrap; gap: 6px; }
.sv-tag { font-style: normal; font-size: 11px; padding: 2px 8px; border-radius: 999px; background: #1E2420; color: #A9B0A9; }
.sv-tag.in { background: #1E4A31; color: #7FE0A6; }
.sv-tag.out { background: #4A231E; color: #F3A69B; }
.sv-note { font-size: 11.5px; color: #7C9083; margin-top: 16px; }
.sv-hint { padding: 20px 0; color: #8BA092; }
.sv-modal-bg { position: fixed; inset: 0; background: rgba(0,0,0,.65); display: flex; align-items: center; justify-content: center; z-index: 60; }
.sv-modal { background: #141816; border: 1px solid #2E2E2E; border-radius: 14px; padding: 20px; width: min(560px, 92vw); max-height: 82vh; overflow: auto; }
.sv-rules-dl { display: grid; gap: 8px; margin-top: 14px; }
.sv-rules-dl dt { font-size: 11.5px; color: #8BA092; }
.sv-rules-dl dd { margin: 0 0 6px; font-size: 13px; color: #EAEAE7; }
@media (max-width: 900px) {
  .sv-hero-grid, .sv-list { grid-template-columns: 1fr; }
}
</style>
