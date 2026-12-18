<script setup>
import { ref, computed } from 'vue';
import {
  OI_COLORS,
  fmtRupiahShort,
  fmtDeltaRupiahShort,
  pfSeri,
  fmtIdDateFull,
} from '@/Composables/useOwnershipV2Helpers';

const props = defineProps({
  activeRows: { type: Array, default: () => [] },
  steps: { type: Array, default: () => [] },
  eodData: { type: Object, default: null },
  navPoints: { type: Array, default: null },
  currentValue: { type: Number, default: 0 },
  title: { type: String, default: 'Nilai portofolio (est.)' },
});

const RANGES = ['1B', '3B', '6B', 'YTD', '1Y'];
const selectedRange = ref('1Y');
const hoverIdx = ref(null);
const svgRef = ref(null);

const gradId = `pfGrad_${Math.random().toString(36).slice(2, 9)}`;

function calcCutoffIso(lastIso, rangeKey) {
  if (!lastIso) return '';
  if (rangeKey === 'YTD') return `${lastIso.slice(0, 4)}-01-01`;
  const [y, m, d] = lastIso.split('-').map(Number);
  const dt = new Date(Date.UTC(y, m - 1, d));
  if (rangeKey === '1B') dt.setUTCMonth(dt.getUTCMonth() - 1);
  else if (rangeKey === '3B') dt.setUTCMonth(dt.getUTCMonth() - 3);
  else if (rangeKey === '6B') dt.setUTCMonth(dt.getUTCMonth() - 6);
  else if (rangeKey === '1Y') dt.setUTCFullYear(dt.getUTCFullYear() - 1);
  return dt.toISOString().slice(0, 10);
}

const series = computed(() => {
  if (Array.isArray(props.navPoints) && props.navPoints.length >= 2 && props.currentValue > 0) {
    const raw = props.navPoints;
    const lastIso = raw[raw.length - 1][0];
    const cutoff = calcCutoffIso(lastIso, selectedRange.value);
    let idx0 = cutoff ? raw.findIndex((p) => p[0] >= cutoff) : 0;
    if (idx0 < 0) idx0 = 0;
    if (raw.length - idx0 < 2) idx0 = Math.max(0, raw.length - 2);

    const lastFactor = Math.max(1e-6, 1 + Number(raw[raw.length - 1][1] || 0) / 100);
    const points = [];
    let maxPoint = null;
    let minPoint = null;
    for (let i = idx0; i < raw.length; i++) {
      const [date, retPct] = raw[i];
      const factor = Math.max(1e-6, 1 + Number(retPct || 0) / 100);
      const value = props.currentValue * (factor / lastFactor);
      const pt = { date, label: fmtIdDateFull(date), value };
      points.push(pt);
      if (!maxPoint || value > maxPoint.value) maxPoint = pt;
      if (!minPoint || value < minPoint.value) minPoint = pt;
    }
    const first = points[0];
    const last = points[points.length - 1];
    const deltaRp = last.value - first.value;
    const deltaPct = first.value > 0 ? (deltaRp / first.value) * 100 : 0;
    return {
      points,
      first,
      last,
      deltaRp,
      deltaPct,
      maxPoint,
      minPoint,
      visibleSteps: [],
    };
  }
  return pfSeri(props.activeRows, props.steps, props.eodData, selectedRange.value);
});

const chartGeom = computed(() => {
  const s = series.value;
  if (!s || s.points.length < 2) return null;

  const W = 720;
  const H = 320;
  const padL = 6;
  const padR = 8;
  const padT = 14;
  const padB = 10;
  const pw = W - padL - padR;
  const ph = H - padT - padB;

  const vals = s.points.map((p) => p.value);
  let mn = Math.min(...vals);
  let mx = Math.max(...vals);
  if (mn === mx) {
    mn = Math.max(0, mn * 0.95);
    mx = mx * 1.05 || 1;
  } else {
    const pad = (mx - mn) * 0.08;
    mn = Math.max(0, mn - pad);
    mx = mx + pad;
  }

  const n = s.points.length;
  const getX = (i) => padL + (i / (n - 1)) * pw;
  const getY = (v) => padT + ph - ((v - mn) / (mx - mn || 1)) * ph;

  const coords = s.points.map((p, i) => ({
    x: getX(i),
    y: getY(p.value),
    date: p.date,
    label: p.label,
    value: p.value,
  }));

  const linePath = coords
    .map((c, i) => `${i === 0 ? 'M' : 'L'}${c.x.toFixed(1)},${c.y.toFixed(1)}`)
    .join(' ');
  const areaPath = `${linePath} L${coords[n - 1].x.toFixed(1)},${(padT + ph).toFixed(1)} L${coords[0].x.toFixed(1)},${(padT + ph).toFixed(1)} Z`;

  const isPositive = s.deltaRp >= 0;
  const color = isPositive ? OI_COLORS.green : OI_COLORS.red;

  const midIdx = Math.floor((n - 1) / 2);
  const stepLines = s.visibleSteps.map((st) => ({
    ...st,
    x: coords[st.pointIdx]?.x ?? 0,
  }));

  return {
    W,
    H,
    padT,
    padB,
    ph,
    coords,
    linePath,
    areaPath,
    color,
    isPositive,
    lastPt: coords[n - 1],
    midPt: coords[midIdx],
    stepLines,
  };
});

const hoveredPoint = computed(() => {
  const s = series.value;
  const g = chartGeom.value;
  if (!s || !g || hoverIdx.value == null) return null;
  const idx = Math.max(0, Math.min(g.coords.length - 1, hoverIdx.value));
  const pt = g.coords[idx];
  const dRp = pt.value - s.first.value;
  const dPct = s.first.value > 0 ? (dRp / s.first.value) * 100 : 0;
  const nearStep = g.stepLines.find((st) => Math.abs(st.pointIdx - idx) <= 1) || null;
  return {
    ...pt,
    dRp,
    dPct,
    nearStep,
  };
});

function handlePointerMove(ev) {
  const g = chartGeom.value;
  const el = svgRef.value;
  if (!g || !el) return;
  const rect = el.getBoundingClientRect();
  if (!rect.width) return;
  const clientX = ev.touches?.[0]?.clientX ?? ev.clientX;
  const relX = ((clientX - rect.left) / rect.width) * g.W;
  const ratio = Math.max(0, Math.min(1, (relX - 6) / (g.W - 14)));
  hoverIdx.value = Math.round(ratio * (g.coords.length - 1));
}

function handlePointerLeave() {
  hoverIdx.value = null;
}

function fmtSignedPct(v) {
  if (v == null || !isFinite(v)) return '0,0%';
  const s = v >= 0 ? '+' : '';
  return `${s}${v.toFixed(1).replace('.', ',')}%`;
}
</script>

<template>
  <div v-if="series && chartGeom" class="lbBox pfValBox" style="margin-top: 10px; margin-bottom: 12px;">
    <div class="pfValTop">
      <div>
        <div class="pfValLbl">{{ title }}</div>
        <div class="pfValMain num">
          <b class="pfValBig">{{ fmtRupiahShort(hoveredPoint ? hoveredPoint.value : series.last.value) }}</b>
          <span
            class="pfValPct"
            :style="{ color: (hoveredPoint ? hoveredPoint.dRp : series.deltaRp) >= 0 ? 'var(--green)' : 'var(--red)' }"
          >
            {{ fmtSignedPct(hoveredPoint ? hoveredPoint.dPct : series.deltaPct) }}
          </span>
          <span class="pfValSub">
            {{ fmtDeltaRupiahShort(hoveredPoint ? hoveredPoint.dRp : series.deltaRp) }}
            <template v-if="hoveredPoint">
              · {{ hoveredPoint.label }}
            </template>
            <template v-else>
              sejak {{ series.first.label }}
            </template>
          </span>
        </div>
      </div>

      <div class="pfRangeSeg" role="tablist" aria-label="Rentang waktu grafik">
        <button
          v-for="rk in RANGES"
          :key="rk"
          type="button"
          :class="{ on: selectedRange === rk }"
          @click.stop="selectedRange = rk"
        >
          {{ rk }}
        </button>
      </div>
    </div>

    <div class="pfSvgWrap">
      <svg
        ref="svgRef"
        :viewBox="`0 0 ${chartGeom.W} ${chartGeom.H}`"
        class="pfSvg"
        @mousemove="handlePointerMove"
        @touchstart.passive="handlePointerMove"
        @touchmove.passive="handlePointerMove"
        @mouseleave="handlePointerLeave"
        @touchend="handlePointerLeave"
      >
        <defs>
          <linearGradient :id="gradId" x1="0" y1="0" x2="0" y2="1">
            <stop offset="0%" :stop-color="chartGeom.color" stop-opacity="0.24" />
            <stop offset="100%" :stop-color="chartGeom.color" stop-opacity="0.0" />
          </linearGradient>
        </defs>

        <path :d="chartGeom.areaPath" :fill="`url(#${gradId})`" />
        <path
          :d="chartGeom.linePath"
          fill="none"
          :stroke="chartGeom.color"
          stroke-width="2"
          stroke-linejoin="round"
          stroke-linecap="round"
        />

        <!-- Titik akhir -->
        <circle
          v-if="!hoveredPoint"
          :cx="chartGeom.lastPt.x"
          :cy="chartGeom.lastPt.y"
          r="3.2"
          :fill="chartGeom.color"
        />

        <!-- Crosshair interaktif -->
        <g v-if="hoveredPoint">
          <line
            :x1="hoveredPoint.x"
            :x2="hoveredPoint.x"
            :y1="chartGeom.padT - 4"
            :y2="chartGeom.padT + chartGeom.ph"
            stroke="var(--sm-crosshair, rgba(230,239,233,0.35))"
            stroke-width="1"
            stroke-dasharray="2 2"
          />
          <circle
            :cx="hoveredPoint.x"
            :cy="hoveredPoint.y"
            r="4"
            :fill="chartGeom.color"
            stroke="var(--sm-dot-stroke, #070E0B)"
            stroke-width="1.6"
          />
        </g>
      </svg>
    </div>

    <div class="pfAxisRow num">
      <span>{{ series.first.label }}</span>
      <span>{{ chartGeom.midPt.label }}</span>
      <span>{{ series.last.label }}</span>
    </div>

    <div class="pfHiLo num">
      Tertinggi {{ fmtRupiahShort(series.maxPoint.value) }} ({{ series.maxPoint.label }}) ·
      terendah {{ fmtRupiahShort(series.minPoint.value) }} ({{ series.minPoint.label }})
    </div>
  </div>
</template>

<style scoped>
.pfValBox {
  padding: 14px 16px 12px;
}
.pfValTop {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 12px;
  flex-wrap: wrap;
}
.pfValLbl {
  font-size: 11.5px;
  color: var(--muted, #8fa39b);
  margin-bottom: 3px;
}
.pfValMain {
  display: flex;
  align-items: baseline;
  flex-wrap: wrap;
  gap: 8px;
}
.pfValBig {
  font-size: 17px;
  font-weight: 700;
  color: var(--ink, #f1f7f4);
}
.pfValPct {
  font-size: 12.5px;
  font-weight: 700;
}
.pfValSub {
  font-size: 12px;
  color: var(--muted, #8fa39b);
}
.pfRangeSeg {
  display: inline-flex;
  background: var(--inset, rgba(255, 255, 255, 0.03));
  border: 1px solid var(--line, rgba(255, 255, 255, 0.08));
  border-radius: 7px;
  padding: 2px;
  gap: 2px;
}
.pfRangeSeg button {
  background: transparent;
  border: none;
  color: var(--muted, #8fa39b);
  font-size: 11px;
  font-weight: 600;
  padding: 4px 9px;
  border-radius: 5px;
  cursor: pointer;
  transition: all 0.14s ease;
}
.pfRangeSeg button:hover {
  color: var(--ink, #e6efe9);
}
.pfRangeSeg button.on {
  background: var(--greensoft, rgba(53, 214, 143, 0.14));
  color: var(--green, #35d68f);
}
.pfSvgWrap {
  margin-top: 8px;
  width: 100%;
}
.pfSvg {
  width: 100%;
  height: auto;
  min-height: 220px;
  display: block;
  cursor: crosshair;
  touch-action: pan-y;
}
.pfAxisRow {
  display: flex;
  justify-content: space-between;
  font-size: 10.5px;
  color: var(--muted, #7d8f86);
  margin-top: 4px;
}
.pfHiLo {
  font-size: 11px;
  color: var(--muted, #7d8f86);
  margin-top: 5px;
}
.pfStepNotes {
  margin-top: 7px;
  padding-top: 6px;
  border-top: 1px dashed rgba(233, 180, 76, 0.2);
  display: flex;
  flex-direction: column;
  gap: 3px;
}
.pfStepItem {
  font-size: 11px;
  color: var(--amber, #c8b273);
  display: flex;
  align-items: baseline;
  gap: 6px;
}
.pfDashIcon {
  color: var(--amber, #e9b44c);
  font-weight: 700;
}
</style>
