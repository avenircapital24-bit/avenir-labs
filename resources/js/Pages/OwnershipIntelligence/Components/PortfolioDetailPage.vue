<script setup>
import { ref, computed, watch, onMounted, onUnmounted } from 'vue';
import {
  rawOwnershipData,
  historyOwnershipData,
  eodData,
  masterStocks,
  setSelected,
} from '@/Composables/useOwnershipLogic';
import {
  OI_COLORS,
  fmtRupiahShort,
  getGroupPhoto,
  getGroupInitials,
  buildPrdAktivitas,
  porsiAtMonth,
  computePrdReturn,
  computeTimeWeightedVsIhsg,
  fmtDateLongId,
  getTickerLogoUrl,
} from '@/Composables/useOwnershipV2Helpers';
import PortfolioValueChart from './PortfolioValueChart.vue';

const props = defineProps({
  entity: { type: Object, default: null },
});

const emit = defineEmits(['close', 'navigate-issuer']);

const activeTab = ref('akt'); // 'akt' | 'hold' | 'ov'
const actFilter = ref('all'); // 'all' | 'buy' | 'sell'
const actSort = ref('v-1'); // 'v-1' | 'v1' | 'p-1' | 'p1' | 'd-1' | 'd1'
const selectedTicker = ref(null);
const holdSearch = ref('');
const holdSort = ref('p-1'); // 'p-1' | 'p1' | 's-1' | 's1'
const tabStateByKey = ref({});
const priceHoverIdx = ref(null);
const ovHoverIdx = ref(null);
const priceSvgRef = ref(null);
const ovSvgRef = ref(null);

function getScrubIdx(e, svgEl, chartObj) {
  if (!svgEl || !chartObj?.pts?.length) return null;
  const rect = svgEl.getBoundingClientRect();
  if (!rect.width) return null;
  const clientX = e.touches?.[0]?.clientX ?? e.changedTouches?.[0]?.clientX ?? e.clientX;
  if (clientX == null) return null;
  const xSvg = ((clientX - rect.left) / rect.width) * chartObj.w;
  let best = 0;
  let bestDist = Infinity;
  for (let i = 0; i < chartObj.pts.length; i++) {
    const dist = Math.abs(chartObj.pts[i].x - xSvg);
    if (dist < bestDist) {
      bestDist = dist;
      best = i;
    }
  }
  return best;
}

const DONUT_COLORS = ['#3B82F6', '#EF4444', '#F97316', '#6089C9', '#C76B6B', '#CC8854', '#8CA7D6', '#D49494', '#D9AA82'];

let savedScrollY = 0;

watch(
  () => props.entity?.key,
  (newKey, oldKey) => {
    if (oldKey) {
      tabStateByKey.value[oldKey] = {
        activeTab: activeTab.value,
        actFilter: actFilter.value,
        actSort: actSort.value,
        selectedTicker: selectedTicker.value,
        holdSearch: holdSearch.value,
        holdSort: holdSort.value,
      };
    }
    if (newKey) {
      if (!oldKey && typeof window !== 'undefined') {
        savedScrollY = window.scrollY || 0;
      }
      const saved = tabStateByKey.value[newKey];
      activeTab.value = saved?.activeTab || 'akt';
      actFilter.value = saved?.actFilter || 'all';
      actSort.value = saved?.actSort || 'v-1';
      selectedTicker.value = saved?.selectedTicker || null;
      holdSearch.value = saved?.holdSearch || '';
      holdSort.value = saved?.holdSort || 'p-1';

      if (typeof document !== 'undefined') {
        document.documentElement.classList.add('smLock');
      }
    } else if (typeof document !== 'undefined') {
      document.documentElement.classList.remove('smLock');
      if (typeof window !== 'undefined' && savedScrollY > 0) {
        requestAnimationFrame(() => window.scrollTo(0, savedScrollY));
      }
    }
  },
  { immediate: true }
);

function closePage() {
  emit('close');
}

function handleKeyDown(e) {
  if (e.key === 'Escape' && props.entity) {
    closePage();
  }
}

const winW = ref(typeof window !== 'undefined' ? window.innerWidth : 1024);

function onResize() {
  if (typeof window !== 'undefined') winW.value = window.innerWidth;
}

function beiTick(px) {
  if (px < 200) return 1;
  if (px < 500) return 2;
  if (px < 2000) return 5;
  if (px < 5000) return 10;
  return 25;
}

function buildNicePriceScale(minRaw, maxRaw) {
  const span = Math.max(1, maxRaw - minRaw);
  const mid = (minRaw + maxRaw) / 2;
  const tick = beiTick(mid);
  const targetStep = span / 4;
  const pow10 = Math.pow(10, Math.floor(Math.log10(Math.max(1, targetStep))));
  const candidates = [1, 2, 2.5, 5, 10].map((m) => m * pow10);
  let step = candidates.find((c) => c >= targetStep) || (10 * pow10);
  step = Math.max(tick, Math.ceil(step / tick) * tick);
  let mn = Math.floor(minRaw / step) * step;
  let mx = Math.ceil(maxRaw / step) * step;
  if (mn === mx) {
    mn = Math.max(0, mn - step);
    mx += step;
  }
  const ticks = [];
  for (let v = mn; v <= mx + step * 0.001; v += step) {
    ticks.push(Math.round(v));
  }
  return { mn, mx, ticks };
}

function buildMonthlyXTicks(dates, XFn, maxLabels = 6) {
  if (!dates.length) return [];
  const bln = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
  const multiYear = dates[0].slice(0, 4) !== dates[dates.length - 1].slice(0, 4);
  const monthFirsts = [];
  let prevYm = '';
  dates.forEach((d) => {
    const ym = d.slice(0, 7);
    if (ym !== prevYm) {
      prevYm = ym;
      monthFirsts.push(d);
    }
  });
  const stride = Math.max(1, Math.ceil(monthFirsts.length / maxLabels));
  const picked = monthFirsts.filter((_, i) => i % stride === 0);
  const lastD = dates[dates.length - 1];
  if (picked.length && Date.parse(lastD) - Date.parse(picked[picked.length - 1]) > 18 * 864e5) {
    // Biarkan sumbu kanan tetap bersih tanpa bertabrakan
  }
  return picked.map((d) => {
    const [y, m] = d.split('-');
    const lbl = multiYear ? `${bln[Number(m) - 1]} '${y.slice(2)}` : bln[Number(m) - 1];
    return { x: XFn(d), label: lbl, anchor: 'middle' };
  });
}

onMounted(() => {
  if (typeof window !== 'undefined') {
    window.addEventListener('keydown', handleKeyDown);
    window.addEventListener('resize', onResize);
  }
});

onUnmounted(() => {
  if (typeof window !== 'undefined') {
    window.removeEventListener('keydown', handleKeyDown);
    window.removeEventListener('resize', onResize);
  }
  if (typeof document !== 'undefined') {
    document.documentElement.classList.remove('smLock');
  }
});

const satuSeries = computed(
  () => rawOwnershipData.value?.monthlyData?.satu || historyOwnershipData.value?.monthlyData?.satu || []
);

const entitiesMap = computed(() => rawOwnershipData.value?.entities || {});
const latestDate = computed(() => rawOwnershipData.value?.stats?.latestDate || '');

const holdList = computed(() => {
  if (!props.entity) return [];
  return (props.entity.rows || []).map((r) => {
    const sh = Number(r.shares ?? r.sh ?? r.saham ?? 0);
    return {
      t: String(r.ticker || r.t || '').toUpperCase(),
      sh,
      saham: sh,
      v: Number(r.val ?? r.nilai ?? 0),
      pct: Number(r.pct ?? 0),
      via: r.via || '',
      jenis: r.jenis || '',
    };
  }).filter((h) => h.sh > 0 && h.v > 0);
});

const totalVal = computed(() => holdList.value.reduce((s, h) => s + h.v, 0));

const aktivitasRows = computed(() => {
  if (!props.entity) return [];
  return buildPrdAktivitas(props.entity, rawOwnershipData.value, historyOwnershipData.value, eodData.value);
});

const prdReturn = computed(() => {
  if (!props.entity) return null;
  const computedRet = computePrdReturn(
    props.entity,
    holdList.value,
    rawOwnershipData.value,
    historyOwnershipData.value,
    eodData.value,
    aktivitasRows.value
  );
  return computedRet != null ? computedRet : (props.entity.retPct ?? null);
});

// Tab 1: Aktivitas Trading (aggregated per ticker sepanjang 2026; persentase porsi per bulan terakhir transaksi)
const aggAktRows = computed(() => {
  const sr = satuSeries.value;
  const map = new Map();
  aktivitasRows.value.forEach((r) => {
    if (!map.has(r.t)) {
      map.set(r.t, {
        t: r.t,
        ds: 0,
        beli: 0,
        jual: 0,
        n: 0,
        d0: r.d,
        d1: r.d,
        srcSet: new Set(),
      });
    }
    const x = map.get(r.t);
    x.ds += r.ds;
    x.n++;
    if (r.beli) x.beli += r.v;
    else x.jual += r.v;
    if (r.d < x.d0) x.d0 = r.d;
    if (r.d > x.d1) x.d1 = r.d;
    const sumStr = String(r.sum || '');
    const srcShort = sumStr.startsWith('KSEI')
      ? sumStr.replace(/,.*$|\s*\(.*$/, '')
      : sumStr.split(' · ')[0];
    x.srcSet.add(srcShort);
  });

  return Array.from(map.values()).map((x) => {
    let idx1 = sr.length - 1;
    if (sr.length && x.d1) {
      const found = sr.findIndex((s) => s.date >= x.d1);
      idx1 = found >= 0 ? found : sr.length - 1;
    }
    const idx0 = Math.max(0, idx1 - 1);
    const p0 = sr.length ? porsiAtMonth(props.entity, x.t, idx0, rawOwnershipData.value, historyOwnershipData.value) : null;
    const p1 = sr.length ? porsiAtMonth(props.entity, x.t, idx1, rawOwnershipData.value, historyOwnershipData.value) : null;
    const dp = p1 != null && p0 != null ? p1 - p0 : null;
    const net = x.beli - x.jual;
    const rel = x.ds && p0 > 0 && dp != null ? (100 * dp) / p0 : null;
    const jenis = p0 === 0 && p1 > 0 ? 'Baru' : p1 === 0 && p0 > 0 ? 'Keluar' : x.ds > 0 ? 'Tambah' : 'Kurangi';
    return {
      ...x,
      p0,
      p1,
      dp,
      net,
      rel,
      jenis,
      naik: x.ds > 0,
      srcLabel: Array.from(x.srcSet).join(', '),
    };
  });
});

const aktSummary = computed(() => {
  const tb = aggAktRows.value.reduce((a, r) => a + r.beli, 0);
  const tj = aggAktRows.value.reduce((a, r) => a + r.jual, 0);
  const sr = satuSeries.value;
  const periode = sr.length ? `${fmtDateLongId(sr[0].date)} – ${fmtDateLongId(sr[sr.length - 1].date)}` : '—';
  return { periode, tb, tj, net: tb - tj };
});

const filteredAggRows = computed(() => {
  const rows = aggAktRows.value.filter((r) => actFilter.value === 'all' || (actFilter.value === 'buy') === r.naik);
  const field = actSort.value[0];
  const dir = actSort.value.slice(1) === '-1' ? 1 : -1;
  const getter =
    field === 'p'
      ? (r) => (r.dp == null ? -1e9 : r.dp)
      : field === 'd'
        ? (r) => Date.parse(r.d1) || 0
        : (r) => Math.abs(r.net);
  return rows.slice().sort((a, b) => dir * (getter(b) - getter(a)));
});

const activeTicker = computed(() => {
  const rows = filteredAggRows.value;
  if (selectedTicker.value && rows.some((r) => r.t === selectedTicker.value)) return selectedTicker.value;
  return null;
});

function toggleTickerChart(tkr) {
  priceHoverIdx.value = null;
  selectedTicker.value = selectedTicker.value === tkr ? null : tkr;
}

function toggleActSort(col) {
  const cur = actSort.value;
  actSort.value = cur.startsWith(col) && cur.endsWith('-1') ? `${col}1` : `${col}-1`;
}

// Selected Ticker YTD Price Chart with B/S Markers
const priceChartSvg = computed(() => {
  const tkr = activeTicker.value;
  const E = eodData.value;
  if (!tkr || !E || !Array.isArray(E.days) || !Array.isArray(E.c?.[tkr])) return null;
  const yearStart = `${E.days[E.days.length - 1].slice(0, 4)}-01-01`;
  const serie = [];
  E.days.forEach((d, i) => {
    const px = Number(E.c[tkr][i] || 0);
    if (px > 0 && d >= yearStart) serie.push([d, px]);
  });
  if (serie.length < 2) return null;

  const last = serie[serie.length - 1][1];
  const prev = serie[serie.length - 2][1];
  const df = last - prev;
  const pct = prev > 0 ? (df / prev) * 100 : 0;

  const mnRaw = Math.min(...serie.map((x) => x[1]));
  const mxRaw = Math.max(...serie.map((x) => x[1]));
  const { mn, mx, ticks } = buildNicePriceScale(mnRaw, mxRaw);

  const isMob = winW.value < 640;
  const w = isMob ? 380 : 720;
  const h = isMob ? 250 : 340;
  const L = isMob ? 42 : 52;
  const R = 14;
  const T = 28;
  const B = 24;
  const t0 = Date.parse(serie[0][0]);
  const t1 = Date.parse(serie[serie.length - 1][0]);
  const X = (d) => L + ((Date.parse(d) - t0) / (t1 - t0 || 1)) * (w - L - R);
  const Y = (v) => T + (1 - (v - mn) / (mx - mn)) * (h - T - B);

  const linePath = serie.map((x, i) => `${i ? 'L' : 'M'}${X(x[0]).toFixed(1)},${Y(x[1]).toFixed(1)}`).join(' ');
  const areaPath = `${linePath} L${X(serie[serie.length - 1][0]).toFixed(1)},${h - B} L${L},${h - B} Z`;

  const yTicks = ticks.map((v) => ({
    y: Y(v),
    label: v.toLocaleString('id-ID'),
  }));
  const xTicks = buildMonthlyXTicks(serie.map((x) => x[0]), X, isMob ? 5 : 8);

  const pts = serie.map((x, idx) => ({
    idx,
    d: x[0],
    label: fmtDateLongId(x[0]),
    v: x[1],
    x: X(x[0]),
    y: Y(x[1]),
  }));

  const marks = aktivitasRows.value
    .filter((r) => r.t === tkr)
    .map((m) => {
      // Data KSEI 1% bulanan tidak punya tanggal pasti -> letakkan marker B/S di tanggal 15 bulan tsb
      let d = m.d0 ? `${m.d.slice(0, 7)}-15` : m.d;
      if (d < serie[0][0]) return null;
      if (d > serie[serie.length - 1][0]) d = serie[serie.length - 1][0];
      let ptIdx = 0;
      for (let i = serie.length - 1; i >= 0; i--) {
        if (serie[i][0] <= d) {
          ptIdx = i;
          break;
        }
      }
      return {
        ptIdx,
        d: m.d,
        x: X(d),
        y: Y(serie[ptIdx][1]),
        beli: m.beli,
        ds: m.ds,
        v: m.v,
        sum: m.sum,
        color: m.beli ? OI_COLORS.green : OI_COLORS.red,
        tip: `${fmtDateLongId(m.d)} · ${m.beli ? 'Beli' : 'Jual'} ${Math.round(Math.abs(m.ds || 0)).toLocaleString('id-ID')} saham (${fmtRupiahShort(m.v || 0)}) · ${m.sum}`,
      };
    })
    .filter(Boolean);

  return { w, h, L, R, T, B, last, df, pct, linePath, areaPath, yTicks, xTicks, pts, marks };
});

const priceHoverInfo = computed(() => {
  const ch = priceChartSvg.value;
  if (!ch || priceHoverIdx.value == null) return null;
  const pt = ch.pts[priceHoverIdx.value];
  if (!pt) return null;
  const txs = ch.marks.filter((m) => m.ptIdx === pt.idx || m.d === pt.d);
  return { pt, txs };
});

// Tab 2: Holdings (6 + Lainnya)
const holdDonut = computed(() => {
  const tot = totalVal.value || 1;
  const top = holdList.value.slice(0, 6).map((h) => ({ t: h.t, v: h.v }));
  const topSum = top.reduce((a, s) => a + s.v, 0);
  const lain = tot - topSum;
  if (lain > tot * 0.004) top.push({ t: 'Lainnya', v: lain });

  const R = 44;
  const C = 2 * Math.PI * R;
  let acc = 0;
  return top.map((s, i) => {
    const f = s.v / tot;
    const len = Math.max(0, f * C - 1.2);
    const item = {
      t: s.t,
      pct: (100 * s.v) / tot,
      color: DONUT_COLORS[i % DONUT_COLORS.length],
      dashArray: `${len.toFixed(2)} ${(C - len).toFixed(2)}`,
      dashOffset: (-acc * C).toFixed(2),
    };
    acc += f;
    return item;
  });
});

const filteredHoldRows = computed(() => {
  const q = holdSearch.value.trim().toLowerCase();
  const rows = holdList.value.filter((h) => {
    if (!q) return true;
    const lbl = entitiesMap.value[`E:${h.t}`]?.label || '';
    return `${h.t} ${lbl}`.toLowerCase().includes(q);
  });
  const col = holdSort.value[0];
  const desc = holdSort.value.endsWith('-1');
  return rows.slice().sort((a, b) => {
    const x = col === 'p' ? a.v : a.sh;
    const y = col === 'p' ? b.v : b.sh;
    return desc ? y - x : x - y;
  });
});

function toggleHoldSort(col) {
  const cur = holdSort.value;
  holdSort.value = cur.startsWith(col) && cur.endsWith('-1') ? `${col}1` : `${col}-1`;
}

// Tab 3: Ringkasan (Time-weighted Return YTD vs IHSG)
const twIhsg = computed(() => {
  if (!props.entity || activeTab.value !== 'ov') return null;
  return computeTimeWeightedVsIhsg(props.entity, holdList.value, aktivitasRows.value, eodData.value);
});

const ovChartSvg = computed(() => {
  const tw = twIhsg.value;
  if (!tw || tw.portPoints.length < 2) return null;
  const A = tw.portPoints;
  const B = tw.ihsgPoints;
  const allVals = [...A.map((x) => x[1]), ...B.map((x) => x[1])];
  const mnRaw = Math.min(...allVals);
  const mxRaw = Math.max(...allVals);
  const pad = (mxRaw - mnRaw) * 0.1 || 1;
  const mn = mnRaw - pad;
  const mx = mxRaw + pad;

  const isMob = winW.value < 640;
  const w = isMob ? 380 : 720;
  const h = isMob ? 240 : 320;
  const L = isMob ? 46 : 54;
  const R = 14;
  const T = 14;
  const Bt = 24;
  const t0 = Date.parse(A[0][0]);
  const t1 = Date.parse(A[A.length - 1][0]);
  const X = (d) => L + ((Date.parse(d) - t0) / (t1 - t0 || 1)) * (w - L - R);
  const Y = (v) => T + (1 - (v - mn) / (mx - mn)) * (h - T - Bt);
  const buildPath = (pts) => pts.map((x, i) => `${i ? 'L' : 'M'}${X(x[0]).toFixed(1)},${Y(x[1]).toFixed(1)}`).join(' ');

  const yTicks = [mx - pad, (mx + mn) / 2, mn + pad].map((v) => ({
    y: Y(v),
    label: `${Math.round(v).toLocaleString('id-ID')}%`,
  }));
  const xTicks = buildMonthlyXTicks(A.map((x) => x[0]), X, isMob ? 5 : 7);

  const pts = A.map((a, idx) => ({
    idx,
    d: a[0],
    label: fmtDateLongId(a[0]),
    vA: a[1],
    vB: B[idx]?.[1] ?? 0,
    x: X(a[0]),
    yA: Y(a[1]),
    yB: Y(B[idx]?.[1] ?? 0),
  }));

  return {
    w,
    h,
    L,
    R,
    T,
    Bt,
    zeroY: mn < 0 && mx > 0 ? Y(0) : null,
    pathA: buildPath(A),
    pathB: buildPath(B),
    yTicks,
    xTicks,
    pts,
    startLabel: fmtDateLongId(A[0][0]),
    portRet: tw.portRet,
    ihsgRet: tw.ihsgRet,
  };
});

const ovHoverPoint = computed(() => {
  const ch = ovChartSvg.value;
  if (!ch || ovHoverIdx.value == null) return null;
  return ch.pts[ovHoverIdx.value] || null;
});

const ringkasanDesc = computed(() => {
  if (!props.entity) return '';
  const top3 = holdList.value.slice(0, 3).map((h) => h.t).join(', ');
  const tglStr = latestDate.value ? fmtDateLongId(latestDate.value) : '—';
  if (props.entity.isGroup) {
    return `${props.entity.name} memiliki kepemilikan di ${holdList.value.length} emiten per posisi KSEI ${tglStr}, dengan nilai estimasi ${fmtRupiahShort(totalVal.value)}. Posisi terbesar menurut nilai: ${top3}. Nilai memakai porsi kepemilikan efektif grup (termasuk lewat anak usaha). Aktivitas hanya mencakup transaksi grup dan afiliasinya.`;
  }
  return `${props.entity.name} tercatat sebagai pemegang saham ≥1% di ${holdList.value.length} emiten per posisi KSEI ${tglStr}, dengan nilai estimasi ${fmtRupiahShort(totalVal.value)}. Posisi terbesar menurut nilai: ${top3}. Tidak tercatat sebagai pengendali atau afiliasi pengendali di emiten mana pun.`;
});

function getLogoSrc(tkr) {
  return getTickerLogoUrl(tkr, masterStocks.value);
}

function fmtSignedPct(v) {
  if (v == null) return '—';
  const sign = v > 0 ? '+' : v < 0 ? '−' : '';
  const abs = Math.abs(v);
  const txt = abs < 0.01 && v !== 0 ? '<0,01' : abs.toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  return `${sign}${txt}%`;
}

function fmt2(v) {
  return Number(v || 0).toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function fmtShK(v) {
  if (v >= 1e9) return `${fmt2(v / 1e9)}M`;
  if (v >= 1e6) return `${fmt2(v / 1e6)}jt`;
  if (v >= 1e3) return `${fmt2(v / 1e3)}rb`;
  return Math.round(v).toLocaleString('id-ID');
}

function fmtDate2(d) {
  const a = String(d || '').split('-');
  const bln = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
  if (a.length !== 3) return d;
  return `${bln[Number(a[1]) - 1] || a[1]} ${Number(a[2])}, ${a[0]}`;
}

function jumpIssuer(tkr) {
  if (typeof window !== 'undefined' && window.history.state && window.history.state.smPage) {
    try {
      const nextState = { ...window.history.state };
      delete nextState.smPage;
      window.history.replaceState(nextState, '');
    } catch {
      // ignore
    }
  }
  setSelected(`E:${tkr}`);
  emit('navigate-issuer', tkr);
  emit('close');
}
</script>

<template>
  <Teleport to="body">
    <div v-if="entity" id="smPage" class="smPage on">
      <!-- Top Bar -->
      <div class="smPgTop">
        <button type="button" class="smBack" aria-label="Kembali" @click="closePage">‹</button>
        <img
          v-if="getGroupPhoto(entity.name)"
          class="smPgAvImg"
          :src="getGroupPhoto(entity.name)"
          :alt="entity.name"
        />
        <span v-else class="smPgAvIni">{{ getGroupInitials(entity.name) }}</span>
        <div class="smPgT">Portofolio {{ entity.name }}</div>
      </div>

      <div class="smPgIn">
        <!-- Tabs -->
        <div class="smTabs">
          <button type="button" class="smTab" :class="{ on: activeTab === 'akt' }" @click="activeTab = 'akt'">
            Aktivitas Trading
          </button>
          <button type="button" class="smTab" :class="{ on: activeTab === 'hold' }" @click="activeTab = 'hold'">
            Holdings
          </button>
          <button type="button" class="smTab" :class="{ on: activeTab === 'ov' }" @click="activeTab = 'ov'">
            Ringkasan
          </button>
        </div>

        <!-- Tab 1: Aktivitas Trading -->
        <div v-if="activeTab === 'akt'" class="smTabBody">
          <div class="smAgS">
            <div><span>Periode</span><b>{{ aktSummary.periode }}</b></div>
            <div><span>Total beli</span><b style="color: var(--green);">{{ fmtRupiahShort(aktSummary.tb) }}</b></div>
            <div><span>Total jual</span><b style="color: var(--red);">{{ aktSummary.tj ? `−${fmtRupiahShort(aktSummary.tj)}` : 'Rp 0' }}</b></div>
            <div>
              <span>Net</span>
              <b :style="{ color: aktSummary.net >= 0 ? 'var(--green)' : 'var(--red)' }">
                {{ aktSummary.net >= 0 ? '+' : '−' }}{{ fmtRupiahShort(Math.abs(aktSummary.net)) }}
              </b>
            </div>
          </div>

          <div class="smPills">
            <button type="button" class="smPil" :class="{ on: actFilter === 'all' }" @click="actFilter = 'all'">Semua</button>
            <button type="button" class="smPil" :class="{ on: actFilter === 'buy' }" @click="actFilter = 'buy'">Beli</button>
            <button type="button" class="smPil" :class="{ on: actFilter === 'sell' }" @click="actFilter = 'sell'">Jual</button>
          </div>

          <!-- Aggregated Issuer List (grafik Harga YTD muncul inline di dalam kartu yang diklik) -->
          <div class="smAgL">
            <template v-if="filteredAggRows.length">
              <div class="smAgH">
                <span>Emiten</span>
                <button type="button" class="smSh" :class="{ on: actSort.startsWith('v') }" @click="toggleActSort('v')">
                  Nilai {{ actSort.startsWith('v') ? (actSort.endsWith('-1') ? '↓' : '↑') : '' }}
                </button>
                <button type="button" class="smSh" :class="{ on: actSort.startsWith('p') }" @click="toggleActSort('p')">
                  Perubahan porsi {{ actSort.startsWith('p') ? (actSort.endsWith('-1') ? '↓' : '↑') : '' }}
                </button>
                <button type="button" class="smSh" :class="{ on: actSort.startsWith('d') }" @click="toggleActSort('d')">
                  Terakhir {{ actSort.startsWith('d') ? (actSort.endsWith('-1') ? '↓' : '↑') : '' }}
                </button>
              </div>
              <div
                v-for="r in filteredAggRows"
                :key="r.t"
                class="smAgCard"
                :class="{ on: r.t === activeTicker }"
              >
                <div class="smAg" @click="toggleTickerChart(r.t)">
                  <div class="smAgN">
                    <span class="smLo">
                      <img :src="getLogoSrc(r.t)" :alt="r.t" @error="$event.target.style.display='none'" />
                    </span>
                    <div>
                      <div style="display:flex;align-items:center;gap:6px">
                        <b>{{ r.t }}</b>
                        <span class="smAgCaret">{{ r.t === activeTicker ? '▾' : '▸' }}</span>
                      </div>
                      <div class="shSub">{{ (entitiesMap[`E:${r.t}`]?.label || '').slice(0, 28) }}</div>
                    </div>
                  </div>
                  <div class="smAgV">
                    <div :style="{ color: r.naik ? 'var(--green)' : 'var(--red)' }">
                      {{ r.jenis === 'Baru' ? 'Beli · posisi baru' : r.jenis === 'Keluar' ? 'Jual · keluar' : r.naik ? 'Beli' : 'Jual' }}
                    </div>
                    <b class="num">{{ r.net >= 0 ? '+' : '−' }}{{ fmtRupiahShort(Math.abs(r.net)) }}</b>
                    <div class="shSub num">{{ r.ds > 0 ? '+' : '−' }}{{ Math.round(Math.abs(r.ds)).toLocaleString('id-ID') }} saham</div>
                  </div>
                  <div class="smAgP">
                    <b class="num" :style="{ color: r.naik ? 'var(--green)' : 'var(--red)' }">{{ fmtSignedPct(r.dp) }}</b>
                    <div class="shSub num">
                      <template v-if="r.p0 != null">{{ fmt2(r.p0) }}% → {{ fmt2(r.p1) }}%</template>
                      <template v-if="r.rel != null && r.jenis !== 'Keluar'"> · {{ r.rel > 0 ? '+' : '−' }}{{ fmt2(Math.abs(r.rel)) }}% posisi</template>
                    </div>
                  </div>
                  <div class="smAgD">
                    {{ fmtDate2(r.d1) }}
                    <div class="shSub">{{ r.n }} transaksi · {{ r.srcLabel }}</div>
                  </div>
                </div>

                <!-- Inline YTD Price Chart when card is clicked -->
                <div v-if="r.t === activeTicker" class="smAgChartWrap" @click.stop>
                  <div class="smSelH" style="padding: 4px 0 6px;">
                    <div style="flex:1;min-width:0;">
                      <span class="smTk" style="cursor:pointer;font-size:13px" @click="jumpIssuer(r.t)">{{ r.t }} · Lihat detail emiten ↗</span>
                    </div>
                    <div v-if="priceChartSvg" class="smPx" :style="{ color: priceChartSvg.df >= 0 ? 'var(--green)' : 'var(--red)' }">
                      {{ Math.round(priceChartSvg.last).toLocaleString('id-ID') }}
                      <span>{{ priceChartSvg.df >= 0 ? '▲' : '▼' }} {{ fmtSignedPct(priceChartSvg.pct) }}</span>
                    </div>
                  </div>

                  <div class="kmPL" style="margin: 4px 0; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 6px;">
                    <span>Harga YTD</span>
                    <span v-if="priceHoverInfo" class="smHoverBar">
                      <b>{{ priceHoverInfo.pt.label }}</b> · Rp {{ Math.round(priceHoverInfo.pt.v).toLocaleString('id-ID') }}
                      <template v-for="(tx, ti) in priceHoverInfo.txs.slice(0, 2)" :key="ti">
                        · <span :style="{ color: tx.beli ? 'var(--green)' : 'var(--red)', fontWeight: 700 }">{{ tx.beli ? 'Beli' : 'Jual' }} {{ Math.round(Math.abs(tx.ds || 0)).toLocaleString('id-ID') }} ({{ fmtRupiahShort(tx.v || 0) }})</span>
                      </template>
                    </span>
                    <span v-else style="font-size: 10.5px; color: var(--muted, #5f7169);">Geser kursor / sentuh grafik untuk melihat harga &amp; transaksi</span>
                  </div>
                  <div class="smChart">
                    <svg
                      v-if="priceChartSvg"
                      :ref="(el) => { if (el) priceSvgRef = el; }"
                      class="smLn"
                      :viewBox="`0 0 ${priceChartSvg.w} ${priceChartSvg.h}`"
                      @mousemove="priceHoverIdx = getScrubIdx($event, priceSvgRef, priceChartSvg)"
                      @touchstart.passive="priceHoverIdx = getScrubIdx($event, priceSvgRef, priceChartSvg)"
                      @touchmove.passive="priceHoverIdx = getScrubIdx($event, priceSvgRef, priceChartSvg)"
                      @click="priceHoverIdx = getScrubIdx($event, priceSvgRef, priceChartSvg)"
                      @mouseleave="priceHoverIdx = null"
                    >
                      <g fill="var(--muted, #7C8B84)" font-size="10">
                        <template v-for="(yt, yi) in priceChartSvg.yTicks" :key="yi">
                          <text :x="priceChartSvg.L - 6" :y="yt.y + 4" text-anchor="end">{{ yt.label }}</text>
                          <line :x1="priceChartSvg.L" :x2="priceChartSvg.w - priceChartSvg.R" :y1="yt.y" :y2="yt.y" stroke="var(--sm-grid-line, #1d2824)" stroke-dasharray="2 4" />
                        </template>
                        <text v-for="(xt, xi) in priceChartSvg.xTicks" :key="xi" :x="xt.x" :y="priceChartSvg.h - 5" :text-anchor="xt.anchor">{{ xt.label }}</text>
                      </g>
                      <path :d="priceChartSvg.areaPath" fill="rgba(75,107,251,.10)" />
                      <path :d="priceChartSvg.linePath" fill="none" stroke="#4B6BFB" stroke-width="1.6" />
                      <g v-if="priceHoverInfo" pointer-events="none">
                        <line :x1="priceHoverInfo.pt.x" :x2="priceHoverInfo.pt.x" :y1="priceChartSvg.T" :y2="priceChartSvg.h - priceChartSvg.B" stroke="var(--sm-crosshair, rgba(255,255,255,0.28))" stroke-dasharray="3 3" />
                        <circle :cx="priceHoverInfo.pt.x" :cy="priceHoverInfo.pt.y" r="5" fill="#4B6BFB" stroke="var(--sm-dot-stroke, #070e0b)" stroke-width="2" />
                      </g>
                      <g v-for="(mk, mi) in priceChartSvg.marks" :key="mi" style="cursor:pointer" @mouseenter="priceHoverIdx = mk.ptIdx" @click.stop="priceHoverIdx = mk.ptIdx">
                        <title>{{ mk.tip }}</title>
                        <circle :cx="mk.x" :cy="mk.y" r="4" :fill="mk.color" />
                        <rect :x="mk.x - 8" :y="mk.y - 26" width="16" height="16" rx="3" :fill="mk.color" />
                        <text :x="mk.x" :y="mk.y - 14" text-anchor="middle" fill="#ffffff" font-weight="700" font-size="11">{{ mk.beli ? 'B' : 'S' }}</text>
                      </g>
                    </svg>
                    <div v-else class="kosongGrafik">Data harga YTD belum tersedia.</div>
                  </div>
                </div>
              </div>
            </template>
            <div v-else class="kosongGrafik">Belum ada pergerakan posisi yang tercatat.</div>
          </div>

          <div class="smNote">
            Nilai = total sepanjang periode (beli − jual), saham berubah × harga EOD pada tanggal transaksi. Perubahan porsi = selisih kepemilikan terhadap total saham beredar dari awal ke akhir periode; “% posisi” = perubahan relatif terhadap posisi awal. Sumber berurutan: laporan IDX, riset Perpindahan Kepemilikan Avenir, KSEI ≥5% harian, lalu sisa selisih KSEI 1% bulanan.
          </div>
        </div>

        <!-- Tab 2: Holdings -->
        <div v-else-if="activeTab === 'hold'" class="smTabBody">
          <input v-model="holdSearch" type="text" class="smHq" placeholder="Cari emiten…" />

          <div class="smHd">
            <svg viewBox="0 0 120 120" class="smDb">
              <circle
                v-for="arc in holdDonut"
                :key="arc.t"
                r="44"
                cx="60"
                cy="60"
                fill="none"
                :stroke="arc.color"
                stroke-width="22"
                :stroke-dasharray="arc.dashArray"
                :stroke-dashoffset="arc.dashOffset"
                transform="rotate(-90 60 60)"
              />
            </svg>
            <div class="smLgd">
              <div v-for="arc in holdDonut" :key="arc.t">
                <i :style="{ background: arc.color }"></i>
                <span>{{ arc.t }}</span>
                <b class="num">{{ fmt2(arc.pct) }}%</b>
              </div>
            </div>
          </div>

          <div class="tableWrap">
            <table class="tbl smHold">
              <thead>
                <tr>
                  <th>Emiten</th>
                  <th class="smSrt" style="text-align:right" @click="toggleHoldSort('p')">
                    {{ entity?.isGroup || entity?.kind === 'group' ? 'Porsi grup' : 'Porsi' }}
                  </th>
                  <th class="smSrt" style="text-align:right" @click="toggleHoldSort('s')">
                    Nilai (est.) {{ holdSort.startsWith('s') ? (holdSort.endsWith('-1') ? '▼' : '▲') : '⇅' }}
                  </th>
                  <th class="smSrt" style="text-align:right" @click="toggleHoldSort('p')">
                    % portofolio {{ holdSort.startsWith('p') ? (holdSort.endsWith('-1') ? '▼' : '▲') : '⇅' }}
                  </th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="h in filteredHoldRows" :key="h.t" class="smHoldRow" @click="jumpIssuer(h.t)">
                  <td>
                    <div class="smNm">
                      <span class="smLo smLoSm">
                        <img :src="getLogoSrc(h.t)" :alt="h.t" @error="$event.target.style.display='none'" />
                      </span>
                      <div style="min-width:0;">
                        <div class="smHoldTop">
                          <b>{{ h.t }}</b>
                          <span v-if="h.jenis" class="smHoldBadge" :class="h.jenis === 'Terkendali' ? 'ctrl' : 'aff'">{{ h.jenis }}</span>
                        </div>
                        <div class="smHoldCo">{{ (entitiesMap[`E:${h.t}`]?.label || h.t).slice(0, 36) }}</div>
                        <div v-if="h.via" class="smHoldVia">via {{ h.via }}</div>
                      </div>
                    </div>
                  </td>
                  <td style="text-align:right" class="num smHoldNum">{{ fmt2(h.pct) }}%</td>
                  <td style="text-align:right" class="num smHoldNum"><b>{{ fmtRupiahShort(h.v) }}</b></td>
                  <td style="text-align:right" class="num smHoldNum">{{ fmt2((100 * h.v) / (totalVal || 1)) }}%</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <!-- Tab 3: Ringkasan -->
        <div v-else class="smTabBody">
          <div class="smOvH">
            <img
              v-if="getGroupPhoto(entity.name)"
              class="smPgAvImg"
              :src="getGroupPhoto(entity.name)"
              :alt="entity.name"
            />
            <span v-else class="smPgAvIni">{{ getGroupInitials(entity.name) }}</span>
            <b>Portofolio {{ entity.name }}</b>
          </div>
          <p class="smDesc">{{ ringkasanDesc }}</p>

          <div class="smOv3">
            <div><span>Nilai kepemilikan</span><b>{{ fmtRupiahShort(totalVal) }}</b></div>
            <div><span>Jumlah emiten</span><b>{{ holdList.length }}</b></div>
            <div>
              <span>Return 1 Thn</span>
              <b :style="{ color: (twIhsg?.portRet ?? prdReturn) == null ? 'var(--ink)' : (twIhsg?.portRet ?? prdReturn) >= 0 ? 'var(--green)' : 'var(--red)' }">
                {{ fmtSignedPct(twIhsg?.portRet ?? prdReturn) }}
              </b>
            </div>
          </div>

          <!-- Return YTD vs IHSG (Time-Weighted) -->
          <div v-if="ovChartSvg" class="smChart">
            <div class="kmPL" style="margin-top: 6px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 6px;">
              <span>Return 1 Thn sejak {{ ovChartSvg.startLabel }} · time-weighted (posisi baru dihitung sejak dibeli) vs IHSG</span>
              <span v-if="ovHoverPoint" class="smHoverBar">
                <b>{{ ovHoverPoint.label }}</b> · Portofolio <b :style="{ color: '#4B6BFB' }">{{ fmtSignedPct(ovHoverPoint.vA) }}</b> · IHSG <b :style="{ color: '#E8742C' }">{{ fmtSignedPct(ovHoverPoint.vB) }}</b>
              </span>
            </div>
            <svg
              ref="ovSvgRef"
              class="smLn"
              :viewBox="`0 0 ${ovChartSvg.w} ${ovChartSvg.h}`"
              @mousemove="ovHoverIdx = getScrubIdx($event, ovSvgRef, ovChartSvg)"
              @touchstart.passive="ovHoverIdx = getScrubIdx($event, ovSvgRef, ovChartSvg)"
              @touchmove.passive="ovHoverIdx = getScrubIdx($event, ovSvgRef, ovChartSvg)"
              @click="ovHoverIdx = getScrubIdx($event, ovSvgRef, ovChartSvg)"
              @mouseleave="ovHoverIdx = null"
            >
              <g fill="var(--muted, #7C8B84)" font-size="10">
                <template v-for="(yt, yi) in ovChartSvg.yTicks" :key="yi">
                  <text :x="ovChartSvg.L - 6" :y="yt.y + 4" text-anchor="end">{{ yt.label }}</text>
                  <line :x1="ovChartSvg.L" :x2="ovChartSvg.w - ovChartSvg.R" :y1="yt.y" :y2="yt.y" stroke="var(--sm-grid-line, #1d2824)" stroke-dasharray="2 4" />
                </template>
                <text v-for="(xt, xi) in ovChartSvg.xTicks" :key="xi" :x="xt.x" :y="ovChartSvg.h - 5" :text-anchor="xt.anchor">{{ xt.label }}</text>
              </g>
              <line v-if="ovChartSvg.zeroY != null" :x1="ovChartSvg.L" :x2="ovChartSvg.w - ovChartSvg.R" :y1="ovChartSvg.zeroY" :y2="ovChartSvg.zeroY" stroke="var(--line2, #2a3733)" />
              <path :d="ovChartSvg.pathB" fill="none" stroke="#E8742C" stroke-width="1.5" />
              <path :d="ovChartSvg.pathA" fill="none" stroke="#4B6BFB" stroke-width="1.8" />
              <g v-if="ovHoverPoint" pointer-events="none">
                <line :x1="ovHoverPoint.x" :x2="ovHoverPoint.x" :y1="ovChartSvg.T" :y2="ovChartSvg.h - ovChartSvg.Bt" stroke="var(--sm-crosshair, rgba(255,255,255,0.28))" stroke-dasharray="3 3" />
                <circle :cx="ovHoverPoint.x" :cy="ovHoverPoint.yB" r="4.5" fill="#E8742C" stroke="var(--sm-dot-stroke, #070e0b)" stroke-width="1.5" />
                <circle :cx="ovHoverPoint.x" :cy="ovHoverPoint.yA" r="5" fill="#4B6BFB" stroke="var(--sm-dot-stroke, #070e0b)" stroke-width="1.5" />
              </g>
            </svg>
            <div class="smLegC">
              <span><i style="background:#4B6BFB"></i>Portofolio {{ entity.name }} <b>{{ fmtSignedPct(ovChartSvg.portRet) }}</b></span>
              <span><i style="background:#E8742C"></i>IHSG <b>{{ fmtSignedPct(ovChartSvg.ihsgRet) }}</b></span>
            </div>
          </div>

          <!-- Portfolio Value Chart (1B-3Y) -->
          <PortfolioValueChart
            :active-rows="holdList"
            :steps="aktivitasRows.map(r => ({ date: r.d, ticker: r.t, effDelta: r.ds, exactDate: !r.d0 }))"
            :nav-points="twIhsg?.portPoints || null"
            :current-value="totalVal"
            :entity-name="entity.name"
          />
        </div>
      </div>
    </div>
  </Teleport>
</template>

<style scoped>
.smPage {
  position: fixed;
  inset: 0;
  height: 100dvh;
  z-index: 9600;
  background: var(--bg, #08110D);
  overflow-y: auto;
  -webkit-overflow-scrolling: touch;
  color: var(--ink, #ECF3EE);
}
.smPgTop {
  position: sticky;
  top: 0;
  z-index: 10;
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 12px 20px;
  background: var(--sm-top-bg, rgba(8, 17, 13, 0.94));
  backdrop-filter: blur(8px);
  border-bottom: 1px solid var(--line, #233B2F);
}
.smBack {
  width: 34px;
  height: 34px;
  flex-shrink: 0;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  border-radius: 999px;
  border: 1px solid var(--line2, #2B4739);
  background: var(--card, #14241C);
  color: var(--ink, #ECF3EE);
  font-size: 20px;
  line-height: 1;
  cursor: pointer;
}
.smBack:hover { border-color: var(--green, #34D399); color: var(--green, #34D399); }
.smPgAvImg { width: 34px; height: 34px; border-radius: 999px; object-fit: cover; object-position: center 20%; border: 1px solid var(--line2, #2B4739); flex-shrink: 0; background: #fff; }
.smPgAvIni {
  width: 34px;
  height: 34px;
  border-radius: 999px;
  background: var(--card2, #1C3327);
  color: var(--green, #34D399);
  font-size: 12px;
  font-weight: 700;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
  border: 1px solid var(--line2, #2B4739);
}
.smPgT { font-size: 16px; font-weight: 700; color: var(--ink, #ECF3EE); min-width: 0; line-height: 1.25; }
.smPgIn { max-width: 980px; margin: 0 auto; padding: 18px 20px calc(72px + env(safe-area-inset-bottom, 0px)); }
@media (max-width: 600px) {
  .smPgTop { padding: 10px 14px; gap: 10px; }
  .smPgT { font-size: 14.5px; }
  .smPgIn { padding: 14px 12px calc(72px + env(safe-area-inset-bottom, 0px)); }
}
.smTabs { display: flex; gap: 22px; border-bottom: 1px solid var(--line, #233B2F); margin-bottom: 16px; overflow-x: auto; }
.smTab {
  background: transparent;
  border: none;
  border-bottom: 2px solid transparent;
  padding: 8px 2px 10px;
  font-size: 13px;
  font-weight: 600;
  color: var(--muted, #97AEA1);
  white-space: nowrap;
  cursor: pointer;
}
.smTab.on { color: var(--ink, #ECF3EE); border-bottom-color: #e8742c; }
.smTabBody { display: flex; flex-direction: column; gap: 14px; }
.smAgS { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 10px; }
@media (max-width: 720px) { .smAgS { grid-template-columns: repeat(2, 1fr); } }
.smAgS > div {
  background: var(--card, #14241C);
  border: 1px solid var(--line, #233B2F);
  border-radius: 10px;
  padding: 10px 12px;
  display: flex;
  flex-direction: column;
  gap: 3px;
}
.smAgS span { font-size: 10.5px; color: var(--muted, #97AEA1); }
.smAgS b { font-size: 14px; font-variant-numeric: tabular-nums; color: var(--ink, #ECF3EE); }
.smPills { display: flex; gap: 6px; }
.smPil {
  padding: 5px 12px;
  border-radius: 999px;
  font-size: 11.5px;
  font-weight: 600;
  border: 1px solid var(--line2, #2B4739);
  background: transparent;
  color: var(--ink2, #B4C8BC);
  cursor: pointer;
}
.smPil.on { background: var(--greensoft, rgba(52, 211, 153, 0.14)); border-color: var(--green, #34D399); color: var(--green, #34D399); }
.smSelH { display: flex; align-items: center; gap: 10px; padding: 8px 0; }
.smLo {
  width: 30px;
  height: 30px;
  border-radius: 999px;
  background: var(--card2, #1C3327);
  border: 1px solid var(--line2, #2B4739);
  overflow: hidden;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
}
.smLo img { width: 100%; height: 100%; object-fit: cover; }
.smTk { font-size: 14px; font-weight: 700; color: var(--ink, #ECF3EE); }
.shSub { font-size: 11px; color: var(--muted, #97AEA1); }
.smPx { font-size: 14px; font-weight: 700; font-variant-numeric: tabular-nums; }
.smPx span { font-size: 11.5px; margin-left: 4px; }
.kmPL { font-size: 11px; color: var(--muted, #97AEA1); }
.smChart { background: var(--sm-chart-bg, #0D1913); border: 1px solid var(--line, #233B2F); border-radius: 10px; padding: 10px 12px; }
.smLn { width: 100%; height: auto; display: block; cursor: crosshair; touch-action: pan-y; }
.smHoverBar { font-size: 11px; color: var(--ink2, #B4C8BC); background: var(--card, #14241C); border: 1px solid var(--line, #233B2F); border-radius: 6px; padding: 3px 8px; font-variant-numeric: tabular-nums; }
.smLoSm { width: 24px; height: 24px; }
.tableWrap { width: 100%; max-width: 100%; overflow-x: auto; -webkit-overflow-scrolling: touch; }
.smHold { width: 100%; border-collapse: collapse; }
@media (max-width: 600px) {
  .smHold thead th { padding: 7px 4px; font-size: 10px; }
  .smHoldRow td { padding: 8px 4px !important; }
  .smHoldNum { font-size: 11px !important; }
}
.smHold thead th {
  text-align: left;
  padding: 8px 10px;
  font-size: 11px;
  font-weight: 600;
  color: var(--muted, #97AEA1);
  border-bottom: 1px solid var(--line, #233B2F);
  white-space: nowrap;
}
.smHold thead th.smSrt:hover { color: var(--green, #34D399); }
.smHoldRow { cursor: pointer; }
.smHoldRow:hover { background: var(--sm-hover-bg, rgba(52, 211, 153, 0.06)); }
.smHoldRow td { padding: 9px 10px !important; vertical-align: top; border-bottom: 1px solid var(--line, #233B2F); color: var(--ink, #ECF3EE); }
.smHoldTop { display: flex; align-items: center; gap: 5px; flex-wrap: wrap; font-size: 12px; color: var(--ink, #ECF3EE); }
.smHoldCo { font-size: 11px; color: var(--muted, #97AEA1); line-height: 1.25; margin-top: 1px; }
.smHoldMeta { font-size: 10.5px; color: var(--faint, #677A70); margin-top: 1px; }
.smHoldNum { font-size: 11.5px; white-space: nowrap; }
.smHoldBadge { font-size: 9.5px; font-weight: 700; padding: 1px 5px; border-radius: 999px; line-height: 1.3; }
.smHoldBadge.ctrl { background: var(--greensoft, rgba(52, 211, 153, 0.14)); color: var(--green, #34D399); border: 1px solid var(--line2, #2B4739); }
.smHoldBadge.aff { background: rgba(233, 180, 76, 0.14); color: var(--amber, #FBBF24); border: 1px solid rgba(233, 180, 76, 0.35); }
.smHoldVia { font-size: 10.5px; color: var(--green, #34D399); margin-top: 1px; line-height: 1.25; }
.smAgL { display: flex; flex-direction: column; gap: 6px; }
.smAgH {
  display: grid;
  grid-template-columns: 1.4fr 1.2fr 1.2fr 1fr;
  gap: 10px;
  padding: 6px 10px;
  font-size: 11px;
  color: var(--muted, #97AEA1);
  border-bottom: 1px solid var(--line, #233B2F);
}
.smSh { background: transparent; border: none; color: inherit; font-size: inherit; font-weight: 600; text-align: left; cursor: pointer; padding: 0; }
.smSh.on { color: var(--green, #34D399); }
.smAgCard {
  border-radius: 10px;
  border: 1px solid var(--line, #233B2F);
  background: var(--card, #14241C);
  overflow: hidden;
}
.smAgCard.on { border-color: var(--green, #34D399); }
.smAg {
  display: grid;
  grid-template-columns: 1.4fr 1.2fr 1.2fr 1fr;
  gap: 10px;
  align-items: center;
  padding: 10px;
  cursor: pointer;
}
.smAg:hover { background: var(--sm-hover-bg, rgba(52, 211, 153, 0.06)); }
.smAgCard.on .smAg { background: var(--greensoft, rgba(52, 211, 153, 0.14)); }
.smAgCaret { font-size: 11px; color: var(--muted, #97AEA1); }
.smAgCard.on .smAgCaret { color: var(--green, #34D399); }
.smAgChartWrap {
  padding: 6px 12px 12px;
  border-top: 1px solid var(--line, #233B2F);
  background: var(--inset, #0E1B15);
}
@media (max-width: 720px) {
  .smAgH { display: none; }
  .smAg { grid-template-columns: 1fr 1fr; }
}
.smAgN { display: flex; align-items: center; gap: 8px; }
.smAgV, .smAgP, .smAgD { font-size: 12px; color: var(--ink, #ECF3EE); }
.smNote { font-size: 11px; color: var(--muted, #97AEA1); line-height: 1.5; }
.smHq {
  width: 100%;
  background: var(--card, #14241C);
  border: 1px solid var(--line, #233B2F);
  border-radius: 8px;
  padding: 8px 12px;
  color: var(--ink, #ECF3EE);
  font-size: 12.5px;
  outline: none;
}
.smHq::placeholder { color: var(--muted, #97AEA1); }
.smHd { display: flex; align-items: center; gap: 24px; flex-wrap: wrap; background: var(--card, #14241C); border: 1px solid var(--line, #233B2F); border-radius: 12px; padding: 14px; }
.smDb { width: 120px; height: 120px; flex-shrink: 0; }
.smLgd { flex: 1; display: grid; grid-template-columns: repeat(auto-fill, minmax(170px, 1fr)); gap: 8px; font-size: 12px; }
.smLgd > div { display: flex; align-items: center; gap: 8px; }
.smLgd i { width: 9px; height: 9px; border-radius: 999px; flex-shrink: 0; }
.smLgd span { flex: 1; color: var(--ink2, #B4C8BC); }
.smLgd b { color: var(--ink, #ECF3EE); }
.smNm { display: flex; align-items: center; gap: 8px; }
.smSrt { cursor: pointer; }
.smOvH { display: flex; align-items: center; gap: 10px; font-size: 15px; color: var(--ink, #ECF3EE); }
.smDesc { font-size: 12.5px; color: var(--ink2, #B4C8BC); line-height: 1.55; margin: 0; }
.smOv3 { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 10px; }
@media (max-width: 600px) { .smOv3 { grid-template-columns: 1fr; } }
.smOv3 > div { background: var(--card, #14241C); border: 1px solid var(--line, #233B2F); border-radius: 10px; padding: 11px 13px; display: flex; flex-direction: column; gap: 4px; }
.smOv3 span { font-size: 11px; color: var(--muted, #97AEA1); }
.smOv3 b { font-size: 15px; font-variant-numeric: tabular-nums; color: var(--ink, #ECF3EE); }
.smLegC { display: flex; gap: 18px; flex-wrap: wrap; font-size: 11.5px; color: var(--ink2, #B4C8BC); margin-top: 8px; }
.smLegC i { display: inline-block; width: 10px; height: 3px; margin-right: 6px; vertical-align: middle; }
.num { font-variant-numeric: tabular-nums; }
.kosongGrafik { font-size: 12px; color: var(--muted, #97AEA1); padding: 14px 4px; text-align: center; }
</style>
