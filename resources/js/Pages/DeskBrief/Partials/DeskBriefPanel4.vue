<template>
  <div class="card span12" id="p4Card">
    <!-- HEADER & DROPDOWN -->
    <div class="chd">
      <div class="t"><b>4.</b>REGIME &amp; FLOW</div>
      <div class="p4dd" :class="{ open: ddOpen }" @click.stop="ddOpen = !ddOpen">
        <button class="p4dd-btn">
          <span>{{ SHORT[cur] }}</span>
          <span class="p4dd-arw">▾</span>
        </button>
        <div class="p4dd-menu">
          <div 
            v-for="(meta, key) in META" 
            :key="key"
            class="p4dd-item"
            :class="{ on: key === cur }"
            @click.stop="selectChart(key)"
          >
            <span style="display:flex;align-items:center;gap:8px">
              <span class="p4dd-dot" :style="{ background: meta.color }"></span>
              {{ SHORT[key] }}
            </span>
            <span class="p4dd-check">✓</span>
          </div>
        </div>
      </div>
    </div>

    <!-- SUBTITLE -->
    <div style="font-size:9px;color:var(--muted,#888888);margin-bottom:8px">
      {{ activeMeta.title }}
    </div>

    <!-- STATS CARDS (3 CARDS HORIZONTAL GRID) -->
    <div class="smstats">
      <div class="sms">
        <div class="k">CURRENT</div>
        <div :class="['v', stats.lvlColor]" :style="stats.lvlColor === '' ? { color: activeMeta.color } : {}">
          {{ stats.current }}
        </div>
        <div class="s">{{ stats.lvl }}</div>
      </div>
      <div class="sms">
        <div class="k">AVG {{ stats.period }}</div>
        <div class="v">{{ stats.avg }}</div>
        <div class="s">rata-rata</div>
      </div>
      <div class="sms">
        <div class="k">RANGE</div>
        <div class="v">{{ stats.vmin }}–{{ stats.vmax }}</div>
        <div class="s">min–max (tampil)</div>
      </div>
    </div>

    <!-- TOOLBAR (ZOOM CONTROLS & RANGE INDICATOR) -->
    <div class="p4toolbar">
      <button class="p4zbtn" @click="zoomOut" title="Zoom Out">−</button>
      <button class="p4zbtn" @click="zoomIn" title="Zoom In">+</button>
      <button class="p4zbtn" @click="resetView" title="Reset View">Reset</button>
      <span class="p4range">{{ rangeText }}</span>
    </div>

    <!-- INTERACTIVE SVG CHART WRAPPER -->
    <div 
      class="p4wrap" 
      ref="p4WrapRef"
      @mousedown="onMouseDown"
      @mousemove="onMouseMove"
      @mouseup="onMouseUp"
      @mouseleave="onMouseLeave"
      @wheel.prevent="onWheel"
      @touchstart="onTouchStart"
      @touchmove="onTouchMove"
      @touchend="onTouchEnd"
    >
      <!-- TOOLTIP POPUP -->
      <div 
        class="p4tip" 
        :class="{ show: showTip, pinned: pinned }"
        :style="tipStyle"
      >
        <template v-if="activePoint">
          <div class="td">{{ activePoint.date }}</div>
          <div class="tr">
            <span class="lb">{{ chartTypeLabel }}</span>
            <span class="vl">{{ activePoint.val }}</span>
          </div>
          <template v-if="cur === 'foreign_momentum'">
            <div class="tr" v-if="activePoint.exh !== null">
              <span class="lb">Exhaustion</span>
              <span class="vl">{{ fmtNum(activePoint.exh) }}</span>
            </div>
            <div class="tr" v-if="activePoint.rev !== null">
              <span class="lb">Reversal</span>
              <span class="vl">{{ activePoint.rev.toFixed(1) }}%</span>
            </div>
          </template>
          <template v-else-if="cur === 'market_stress'">
            <div class="tr" v-if="activePoint.mac !== null">
              <span class="lb">Macro</span>
              <span class="vl">{{ fmtNum(activePoint.mac) }}</span>
            </div>
            <div class="tr" v-if="activePoint.fli !== null">
              <span class="lb">Flow/Int</span>
              <span class="vl">{{ fmtNum(activePoint.fli) }}</span>
            </div>
          </template>
          <div class="tr">
            <span class="lb">IHSG</span>
            <span class="vl">{{ activePoint.ihsg != null ? activePoint.ihsg.toLocaleString('id-ID') : '—' }}</span>
          </div>
          <div v-if="pinned" style="color:var(--muted,#888888);font-size:8px;margin-top:3px">
            diklik · klik lagi untuk lepas
          </div>
        </template>
      </div>

      <!-- MAIN SVG CANVAS -->
      <svg 
        ref="p4SvgRef" 
        viewBox="0 0 1000 260" 
        style="width:100%;height:auto;display:block"
      >
        <defs>
          <linearGradient id="p4grad" x1="0" y1="0" x2="0" y2="1">
            <stop offset="0%" :stop-color="activeMeta.color" stop-opacity="0.24"/>
            <stop offset="100%" :stop-color="activeMeta.color" stop-opacity="0"/>
          </linearGradient>
        </defs>

        <!-- NEUTRAL 50 DASHED LINE -->
        <line 
          v-if="showMidLine" 
          :x1="PL" 
          :y1="midY" 
          :x2="W - PR" 
          :y2="midY" 
          stroke="#2E2E2E" 
          stroke-dasharray="3 4"
        />

        <!-- AREA GRADIENT FILL -->
        <path v-if="areaPath" :d="areaPath" fill="url(#p4grad)"/>

        <!-- MAIN CHART LINE -->
        <path 
          v-if="linePath" 
          :d="linePath" 
          fill="none" 
          :stroke="activeMeta.color" 
          stroke-width="2" 
          stroke-linejoin="round" 
          stroke-linecap="round"
        />

        <!-- LATEST VISIBLE POINT DOT -->
        <circle 
          v-if="lastVisPoint" 
          :cx="lastVisPoint.x" 
          :cy="lastVisPoint.y" 
          r="3.5" 
          :fill="activeMeta.color"
        />

        <!-- Y-AXIS GRID LINES AND LABELS (5 GRID LINES) -->
        <g v-for="(g, idx) in yGridLines" :key="idx">
          <line 
            :x1="PL" 
            :y1="g.gy" 
            :x2="W - PR" 
            :y2="g.gy" 
            stroke="#1D1D1D" 
            stroke-width="1"
          />
          <text 
            class="p4axislbl" 
            :x="W - PR + 5" 
            :y="g.gy + 3"
          >
            {{ g.label }}
          </text>
        </g>

        <!-- CROSSHAIR OVERLAY (HOVER & PINNED) -->
        <g v-if="showTip && activePoint">
          <line 
            :x1="activePoint.x" 
            :y1="16" 
            :x2="activePoint.x" 
            :y2="246" 
            :stroke="activeMeta.color" 
            stroke-width="1" 
            stroke-dasharray="3 3" 
            opacity="0.6"
          />
          <circle 
            :cx="activePoint.x" 
            :cy="activePoint.y" 
            r="3.5" 
            :fill="activeMeta.color" 
            stroke="#0A0A0A" 
            stroke-width="1.5"
          />
        </g>

        <!-- TRANSPARENT INTERACTION HIT RECT -->
        <rect 
          :x="PL" 
          y="0" 
          :width="W - PL - PR" 
          height="260" 
          fill="transparent"
        />
      </svg>

      <!-- BOTTOM X-AXIS DATES BAR -->
      <svg 
        viewBox="0 0 1000 20" 
        style="width:100%;height:20px;display:block;background:var(--card,#121212);border-top:1px solid var(--line,#262626)"
      >
        <text 
          v-for="(lbl, idx) in xLabels" 
          :key="idx" 
          class="p4axislbl" 
          :x="lbl.x" 
          y="14" 
          :text-anchor="lbl.anchor"
        >
          {{ lbl.date }}
        </text>
      </svg>
    </div>

    <!-- SOURCE FOOTER -->
    <div class="note" id="p4Src">
      Source: Avenir Research · {{ activeMeta.desc }} · EOD · seret untuk geser waktu, scroll untuk zoom, klik untuk mengunci nilai harian
    </div>
  </div>
</template>

<script setup>
import { ref, computed, watch, onMounted, onUnmounted } from 'vue';
import { CHARTS } from './MockDataPanel567.js';

const props = defineProps({
  historicalScores: { type: Array, default: () => [] },
});

// META CONFIGURATION MATCHING SCRIPT 5
const META = {
  regime_flow:      { title: 'Regime Score · 19 Jun-27 Jul', color: '#46C46E', invert: false, period: '28D', desc: 'engine Avenir · 5-komponen (0-100)' },
  foreign_momentum: { title: 'Foreign Flow Momentum v2 · Jul 2025-Jul 2026', color: '#5FA0D8', invert: false, period: '12M', desc: 'momentum asing (0-100)' },
  market_stress:    { title: 'Market Stress Composite · Jul 2025-Jul 2026', color: '#E2705C', invert: true, period: '12M', desc: 'tekanan pasar (0-100)' }
};

const SHORT = { regime_flow: 'Regime', foreign_momentum: 'Foreign', market_stress: 'Stress' };

const cur = ref('regime_flow');
const ddOpen = ref(false);
const viewStart = ref(0);
const viewSpan = ref(1);
const pinned = ref(false);
const pinnedK = ref(null);
const activeK = ref(null);
const isHovering = ref(false);

const p4WrapRef = ref(null);
const p4SvgRef = ref(null);

const W = 1000, PL = 10, PR = 46, H = 260, pt = 16, pb = 14;

// DATASET COMPUTATION
const activeChartData = computed(() => {
  return CHARTS?.[cur.value] || { dates: [], values: [], last: 0 };
});

const activeMeta = computed(() => META[cur.value]);

const chartTypeLabel = computed(() => {
  if (cur.value === 'market_stress') return 'Stress';
  if (cur.value === 'foreign_momentum') return 'Momentum';
  return 'Regime';
});

function selectChart(key) {
  cur.value = key;
  ddOpen.value = false;
  pinned.value = false;
  pinnedK.value = null;
  resetView();
}

function resetView() {
  const c = activeChartData.value;
  viewSpan.value = c.dates ? c.dates.length : 1;
  viewStart.value = 0;
}

function clampView() {
  const c = activeChartData.value;
  const N = c.dates ? c.dates.length : 1;
  viewSpan.value = Math.max(10, Math.min(N, Math.round(viewSpan.value)));
  viewStart.value = Math.max(0, Math.min(N - viewSpan.value, Math.round(viewStart.value)));
}

watch(cur, () => {
  resetView();
});

onMounted(() => {
  resetView();
  document.addEventListener('click', closeDd);
});

onUnmounted(() => {
  document.removeEventListener('click', closeDd);
});

function closeDd(e) {
  if (!e.target.closest('.p4dd')) {
    ddOpen.value = false;
  }
}

// SCALING & GEOMETRY
const tx = (k) => PL + k * (W - PL - PR) / Math.max(1, viewSpan.value - 1);

const yBounds = computed(() => {
  const c = activeChartData.value;
  const vals = c.values || [];
  let lo = Infinity, hi = -Infinity;
  const sp = viewSpan.value;
  const st = viewStart.value;

  for (let k = 0; k < sp; k++) {
    const v = vals[st + k];
    if (v !== null && v !== undefined) {
      if (v < lo) lo = v;
      if (v > hi) hi = v;
    }
  }

  if (lo === Infinity) { lo = 0; hi = 100; }
  let pad = (hi - lo) * 0.12 || 5;
  let ylo = Math.max(0, lo - pad);
  let yhi = Math.min(100, hi + pad);
  if (yhi - ylo < 10) {
    ylo = Math.max(0, ylo - 5);
    yhi = Math.min(100, yhi + 5);
  }
  return { ylo, yhi };
});

const y = (v) => {
  const { ylo, yhi } = yBounds.value;
  return pt + (1 - (v - ylo) / (yhi - ylo)) * (H - pt - pb);
};

const showMidLine = computed(() => {
  const { ylo, yhi } = yBounds.value;
  return ylo < 50 && yhi > 50;
});

const midY = computed(() => y(50));

const yGridLines = computed(() => {
  const { ylo, yhi } = yBounds.value;
  const lines = [];
  for (let g = 0; g <= 4; g++) {
    const gv = ylo + (yhi - ylo) * g / 4;
    lines.push({ gv, gy: y(gv), label: fmtNum(gv) });
  }
  return lines;
});

const linePath = computed(() => {
  const c = activeChartData.value;
  const vals = c.values || [];
  let d = '', started = false;
  const sp = viewSpan.value;
  const st = viewStart.value;

  for (let k = 0; k < sp; k++) {
    const vv = vals[st + k];
    if (vv === null || vv === undefined) continue;
    d += (started ? ' L' : 'M') + tx(k).toFixed(1) + ',' + y(vv).toFixed(1);
    started = true;
  }
  return d;
});

const areaPath = computed(() => {
  if (!linePath.value) return '';
  const sp = viewSpan.value;
  return linePath.value + ` L${tx(sp - 1).toFixed(1)},${H - pb} L${tx(0).toFixed(1)},${H - pb} Z`;
});

const lastVisPoint = computed(() => {
  const c = activeChartData.value;
  const vals = c.values || [];
  const sp = viewSpan.value;
  const st = viewStart.value;

  for (let k = sp - 1; k >= 0; k--) {
    const vv = vals[st + k];
    if (vv !== null && vv !== undefined) {
      return { x: tx(k), y: y(vv), v: vv };
    }
  }
  return null;
});

const xLabels = computed(() => {
  const c = activeChartData.value;
  const dates = c.dates || [];
  const nT = 6;
  const sp = viewSpan.value;
  const st = viewStart.value;
  const labels = [];

  for (let g = 0; g <= nT; g++) {
    const k = Math.round((sp - 1) * g / nT);
    const idx = st + k;
    const anchor = (g === 0) ? 'start' : (g === nT ? 'end' : 'middle');
    labels.push({ x: tx(k), date: dates[idx] || '', anchor });
  }
  return labels;
});

// STATS CALCULATION
const stats = computed(() => {
  const c = activeChartData.value;
  const m = activeMeta.value;
  const vals = c.values || [];
  const sp = viewSpan.value;
  const st = viewStart.value;

  const visVals = [];
  for (let k = 0; k < sp; k++) {
    const v = vals[st + k];
    if (v !== null && v !== undefined) visVals.push(v);
  }

  const avg = visVals.length ? (visVals.reduce((a, b) => a + b, 0) / visVals.length) : 0;
  const vmin = visVals.length ? Math.min(...visVals) : 0;
  const vmax = visVals.length ? Math.max(...visVals) : 0;

  const lastVal = c.last ?? (visVals.length ? visVals[visVals.length - 1] : 0);

  const lvl = (cur.value === 'market_stress')
    ? (lastVal >= 67 ? 'High' : lastVal >= 34 ? 'Elevated' : 'Low')
    : (lastVal >= 67 ? 'Strong' : lastVal >= 34 ? 'Neutral' : 'Weak');

  const lvlColor = m.invert
    ? (lastVal >= 67 ? 'neg' : lastVal >= 34 ? '' : 'pos')
    : (lastVal >= 67 ? 'pos' : lastVal >= 34 ? '' : 'neg');

  return {
    current: lastVal,
    lvl,
    lvlColor,
    avg: avg.toFixed(1),
    vmin: vmin.toFixed(0),
    vmax: vmax.toFixed(0),
    period: m.period || '6M'
  };
});

const rangeText = computed(() => {
  const c = activeChartData.value;
  const dates = c.dates || [];
  if (!dates.length) return '';
  const d0 = dates[viewStart.value] || '';
  const d1 = dates[viewStart.value + viewSpan.value - 1] || '';
  return `${d0} — ${d1} · ${viewSpan.value} titik`;
});

// TOOLTIP & INTERACTION LOGIC
const showTip = computed(() => {
  return (isHovering.value || pinned.value) && activePoint.value !== null;
});

const activePoint = computed(() => {
  const k = pinned.value ? pinnedK.value : activeK.value;
  if (k === null || k === undefined || k < 0 || k >= viewSpan.value) return null;

  const c = activeChartData.value;
  const idx = viewStart.value + k;
  const v = c.values?.[idx];
  if (v === null || v === undefined) return null;

  const xx = tx(k);
  const yy = y(v);

  return {
    k,
    idx,
    x: xx,
    y: yy,
    val: v,
    date: c.dates?.[idx] || '',
    ihsg: c.ihsg?.[idx] ?? null,
    exh: c.exhaustion?.[idx] ?? null,
    rev: c.reversal?.[idx] ?? null,
    mac: c.macro?.[idx] ?? null,
    fli: c.flowint?.[idx] ?? null
  };
});

const tipStyle = computed(() => {
  if (!activePoint.value || !p4WrapRef.value || !p4SvgRef.value) return { display: 'none' };
  const wrap = p4WrapRef.value;
  const svgEl = p4SvgRef.value;
  const rect = svgEl.getBoundingClientRect();
  const pxPix = activePoint.value.x / W * rect.width;
  const tw = 120; // approximate width
  let left = pxPix - tw / 2;
  left = Math.max(2, Math.min(wrap.clientWidth - tw - 2, left));
  return {
    left: left + 'px',
    top: '2px'
  };
});

function fmtNum(v) {
  if (v === null || v === undefined) return '—';
  return v.toLocaleString('id-ID', { maximumFractionDigits: (Math.abs(v) < 100 ? 1 : 0) });
}

// DRAG & ZOOM EVENT HANDLERS
let dragging = false;
let dragStartX = 0;
let dragStartView = 0;
let mouseDownX = 0;
let mouseDownY = 0;
let movedFar = false;

function idxFromClientX(clientX) {
  if (!p4SvgRef.value) return 0;
  const r = p4SvgRef.value.getBoundingClientRect();
  const vx = (clientX - r.left) / r.width * W;
  const k = Math.round((vx - PL) / ((W - PL - PR) / Math.max(1, viewSpan.value - 1)));
  return Math.max(0, Math.min(viewSpan.value - 1, k));
}

function onMouseDown(e) {
  dragging = true;
  dragStartX = e.clientX;
  dragStartView = viewStart.value;
  mouseDownX = e.clientX;
  mouseDownY = e.clientY;
  movedFar = false;
  e.preventDefault();
}

function onMouseMove(e) {
  if (dragging) {
    if (Math.abs(e.clientX - mouseDownX) > 4 || Math.abs(e.clientY - mouseDownY) > 4) {
      movedFar = true;
    }
    const r = p4SvgRef.value.getBoundingClientRect();
    const vdx = (e.clientX - dragStartX) / r.width * W;
    const deltaK = vdx / ((W - PL - PR) / Math.max(1, viewSpan.value - 1));
    viewStart.value = dragStartView - Math.round(deltaK);
    clampView();
    if (movedFar && pinned.value) pinned.value = false;
  } else if (!pinned.value) {
    const k = idxFromClientX(e.clientX);
    activeK.value = k;
    isHovering.value = true;
  }
}

function onMouseUp(e) {
  dragging = false;
  if (!movedFar) {
    const k = idxFromClientX(e.clientX);
    if (pinned.value && pinnedK.value === k) {
      pinned.value = false;
      pinnedK.value = null;
      isHovering.value = false;
    } else {
      pinned.value = true;
      pinnedK.value = k;
      activeK.value = k;
      isHovering.value = true;
    }
  }
}

function onMouseLeave() {
  dragging = false;
  if (!pinned.value) isHovering.value = false;
}

function onWheel(e) {
  const k = idxFromClientX(e.clientX);
  const anchor = viewStart.value + k;
  const factor = e.deltaY > 0 ? 1.15 : 0.87;
  const c = activeChartData.value;
  const N = c.dates ? c.dates.length : 1;
  const newSpan = Math.max(10, Math.min(N, Math.round(viewSpan.value * factor)));
  const rel = k / Math.max(1, viewSpan.value);
  viewSpan.value = newSpan;
  viewStart.value = Math.round(anchor - rel * newSpan);
  clampView();
}

let touchMoved = false;
function onTouchStart(e) {
  if (e.touches[0]) {
    dragging = true;
    dragStartX = e.touches[0].clientX;
    dragStartView = viewStart.value;
    touchMoved = false;
  }
}

function onTouchMove(e) {
  if (!e.touches[0]) return;
  touchMoved = true;
  const r = p4SvgRef.value.getBoundingClientRect();
  const vdx = (e.touches[0].clientX - dragStartX) / r.width * W;
  const deltaK = vdx / ((W - PL - PR) / Math.max(1, viewSpan.value - 1));
  viewStart.value = dragStartView - Math.round(deltaK);
  clampView();
}

function onTouchEnd(e) {
  dragging = false;
  if (!touchMoved && e.changedTouches[0]) {
    const k = idxFromClientX(e.changedTouches[0].clientX);
    if (pinned.value && pinnedK.value === k) {
      pinned.value = false;
      pinnedK.value = null;
      isHovering.value = false;
    } else {
      pinned.value = true;
      pinnedK.value = k;
      activeK.value = k;
      isHovering.value = true;
    }
  }
}

function zoomIn() {
  const c = activeChartData.value;
  const N = c.dates ? c.dates.length : 1;
  const center = viewStart.value + viewSpan.value / 2;
  viewSpan.value = Math.max(10, Math.round(viewSpan.value * 0.7));
  viewStart.value = Math.round(center - viewSpan.value / 2);
  clampView();
}

function zoomOut() {
  const c = activeChartData.value;
  const N = c.dates ? c.dates.length : 1;
  const center = viewStart.value + viewSpan.value / 2;
  viewSpan.value = Math.min(N, Math.round(viewSpan.value * 1.4));
  viewStart.value = Math.round(center - viewSpan.value / 2);
  clampView();
}
</script>

<style scoped>
.card {
  background: var(--card, #121212);
  border: 1px solid var(--line, #262626);
  border-radius: 10px;
  padding: 16px;
}
.chd {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  margin-bottom: 4px;
}
.chd .t {
  font-size: 13px;
  font-weight: 700;
  color: var(--ink, #F0F0F0);
  display: flex;
  align-items: center;
  gap: 6px;
  letter-spacing: 0.02em;
}
.chd .t b {
  color: var(--muted, #888888);
  font-weight: 700;
  margin-right: 4px;
}

.p4dd { position: relative; }
.p4dd-btn {
  display: flex; align-items: center; gap: 8px; background: transparent;
  border: 1px solid var(--green2, rgba(70,196,110,.3)); color: var(--green, #46C46E);
  font-size: 11px; font-weight: 600; padding: 5px 12px; border-radius: 20px;
  cursor: pointer; transition: background .12s;
}
.p4dd-btn:hover { background: rgba(70,196,110,.08); }
.p4dd-arw { font-size: 9px; transition: transform .18s; }
.p4dd.open .p4dd-arw { transform: rotate(180deg); }
.p4dd-menu {
  position: absolute; top: calc(100% + 6px); right: 0; min-width: 150px;
  background: #161616; border: 1px solid var(--line3, #404040);
  border-radius: 10px; padding: 5px; z-index: 40; opacity: 0; visibility: hidden;
  transform: translateY(-6px); transition: opacity .14s, transform .14s;
  box-shadow: 0 14px 40px rgba(0,0,0,.6);
}
.p4dd.open .p4dd-menu { opacity: 1; visibility: visible; transform: translateY(0); }
.p4dd-item {
  display: flex; align-items: center; justify-content: space-between; gap: 10px;
  padding: 8px 11px; border-radius: 7px; font-size: 11.5px; color: var(--ink2, #D0D0D0); cursor: pointer;
}
.p4dd-item:hover { background: #1F1F1F; color: var(--ink, #F0F0F0); }
.p4dd-item.on { color: var(--green, #46C46E); }
.p4dd-item .p4dd-dot { width: 7px; height: 7px; border-radius: 50%; flex-shrink: 0; }
.p4dd-item .p4dd-check { font-size: 11px; opacity: 0; }
.p4dd-item.on .p4dd-check { opacity: 1; }

.smstats {
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  gap: 8px;
  margin-top: 8px;
  margin-bottom: 12px;
}
.sms {
  background: var(--inset, #0A0A0A);
  border: 1px solid var(--line, #262626);
  border-radius: 8px;
  padding: 9px 10px;
}
.sms .k {
  font-size: 8px;
  color: var(--muted, #888888);
  text-transform: uppercase;
  letter-spacing: 0.03em;
  font-weight: 600;
}
.sms .v {
  font-size: 14px;
  font-weight: 700;
  margin-top: 4px;
  color: var(--ink, #F0F0F0);
  font-family: var(--mono, monospace);
}
.sms .v.pos {
  color: var(--green, #46C46E);
}
.sms .v.neg {
  color: var(--red, #E2705C);
}
.sms .s {
  font-size: 8.5px;
  color: var(--faint, #555555);
  margin-top: 1px;
}

.p4wrap {
  position: relative; touch-action: none; border: 1px solid var(--line, #262626);
  border-radius: 8px; overflow: hidden; background: var(--inset, #0A0A0A); user-select: none;
}
.p4tip {
  position: absolute; pointer-events: none; opacity: 0; transition: opacity .1s;
  background: #1A1A1A; border: 1px solid var(--line3, #404040); border-radius: 8px;
  padding: 7px 9px; font-size: 9px; z-index: 20; min-width: 96px;
  box-shadow: 0 8px 24px rgba(0,0,0,.55);
}
.p4tip.show { opacity: 1; }
.p4tip.pinned {
  border-color: var(--green2, rgba(70,196,110,.3)); box-shadow: 0 8px 24px rgba(0,0,0,.55), 0 0 0 1px rgba(70,196,110,.35);
}
.p4tip .td { color: var(--muted, #888888); font-family: var(--mono, monospace); font-size: 8.5px; margin-bottom: 4px; }
.p4tip .tr { display: flex; justify-content: space-between; gap: 12px; line-height: 1.5; }
.p4tip .tr .lb { color: var(--faint, #555555); }
.p4tip .tr .vl { color: var(--ink, #F0F0F0); font-weight: 700; font-family: var(--mono, monospace); }

.p4toolbar { display: flex; align-items: center; gap: 7px; margin-bottom: 8px; flex-wrap: wrap; }
.p4zbtn {
  background: var(--card2, #1E1E1E); border: 1px solid var(--line2, #333333); color: var(--ink2, #D0D0D0);
  font-size: 11px; font-weight: 700; min-width: 24px; height: 24px; padding: 0 9px;
  border-radius: 5px; cursor: pointer; font-family: var(--sans, sans-serif);
}
.p4zbtn:hover { border-color: var(--green2, rgba(70,196,110,.3)); color: var(--green, #46C46E); }
.p4range { font-family: var(--mono, monospace); font-size: 9.5px; color: var(--muted, #888888); margin-left: 4px; }
.p4axislbl { font-family: var(--mono, monospace); font-size: 8.5px; fill: var(--faint, #555555); }

.note {
  font-size: 9px;
  color: var(--faint, #555555);
  margin-top: 8px;
  line-height: 1.4;
}
</style>
