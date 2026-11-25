<script setup>
import { ref, computed, watch, nextTick } from 'vue';
import {
  rawOwnershipData,
  historyOwnershipData,
  lbreData,
  eodData,
  selectedKey,
  setSelected,
} from '@/Composables/useOwnershipLogic';
import {
  OI_COLORS,
  isInstitutionalClass,
  fmtNum,
  fmtPct,
  fmtDeltaPct,
  fmtSharesShort,
  truncateText,
  normalizeInvestorName,
  koleksiInsider,
  getHoldingsByEntity,
  getEodClose,
  fmtRupiahShort,
  fmtDeltaRupiahShort,
  posisiManajemen,
  perLbreLabel,
  perLbreShort,
} from '@/Composables/useOwnershipV2Helpers';
import NetworkPane from './NetworkPane.vue';
import HolderHistoryModal from './HolderHistoryModal.vue';
import RadarKepemilikanSubTab from './RadarKepemilikanSubTab.vue';
import PortofolioPane from './PortofolioPane.vue';
import InvestorPortfolioModal from './InvestorPortfolioModal.vue';

const activeSubTab = ref('net'); // 'net' | 'sh' | 'inst' | 'ins' | 'holding' | 'port' | 'lbre'
const insScope = ref('all'); // 'all' | 'ctrl' | 'mgmt'
const insFilter = ref('all'); // 'all' | 'Buy' | 'Sell'
const histModalOpen = ref(false);
const histModalInvestor = ref('');
const histModalRole = ref('');
const pfModalOpen = ref(false);
const pfModalInvestor = ref('');
const pfModalKey = ref('');
const forceInvestorNetwork = ref(false);

const isInvestorSelected = computed(() => {
  const k = String(selectedKey.value || '');
  return !!k && !k.startsWith('E:');
});

watch(selectedKey, () => {
  forceInvestorNetwork.value = false;
});

function openHolderHistory(name, role = '') {
  if (!name) return;
  histModalInvestor.value = String(name);
  histModalRole.value = String(role || '');
  histModalOpen.value = true;
}

function openInvestorPortfolio(name, key = '') {
  if (!name) return;
  pfModalInvestor.value = String(name);
  pfModalKey.value = String(key || '');
  pfModalOpen.value = true;
}

function switchSubTab(t) {
  activeSubTab.value = t;
  if (t === 'net') {
    nextTick(() => {
      if (window.renderNetwork) window.renderNetwork(true);
    });
  }
}

const activeTicker = computed(() => {
  const data = rawOwnershipData.value;
  if (!data) return '';
  const k = selectedKey.value || data.stats?.defaultKey || '';
  if (k.startsWith('E:')) return k.slice(2);
  const inv = (data.investorSummaries || {})[k];
  if (inv?.largestTicker) return inv.largestTicker;
  return (data.stats?.defaultKey || '').replace(/^E:/, '') || 'BRPT';
});

const lbreMgmtRows = computed(() => {
  return posisiManajemen(lbreData.value, activeTicker.value, historyOwnershipData.value);
});

const lbreMgmtIdxCount = computed(() => {
  return lbreMgmtRows.value.filter((m) => m.idx && m.idx.length > 0).length;
});

const issuerEntity = computed(() => {
  const data = rawOwnershipData.value;
  if (!data || !activeTicker.value) return {};
  return (data.entities || {})[`E:${activeTicker.value}`] || {};
});

const issuerAudit = computed(() => {
  const data = rawOwnershipData.value;
  if (!data || !activeTicker.value) return null;
  return (data.audits || {})[`E:${activeTicker.value}`] || null;
});

const latestDate = computed(() => rawOwnershipData.value?.stats?.latestDate || '—');
const prevDate = computed(() => rawOwnershipData.value?.stats?.prevDate || '—');

const activeTickerEod = computed(() => {
  return getEodClose(activeTicker.value, null, eodData.value);
});

function getActiveEstVal(shares) {
  const p = activeTickerEod.value?.price;
  if (!p || shares == null) return null;
  return Number(shares) * p;
}

// Edges for this ticker sorted descending by pct
const issuerEdges = computed(() => {
  const data = rawOwnershipData.value;
  if (!data || !activeTicker.value) return [];
  return (data.edges || [])
    .filter((e) => e.ticker === activeTicker.value)
    .sort((a, b) => (b.pct || 0) - (a.pct || 0));
});

// Kepemilikan yang dimiliki oleh entitas/emiten ini di emiten lain (Holding by Entity)
const holdingByEntityRows = computed(() => {
  const data = rawOwnershipData.value;
  if (!data || !activeTicker.value) return [];
  const masterStocks = typeof window !== 'undefined' ? (window.MASTER_STOCKS || {}) : {};
  return getHoldingsByEntity(
    selectedKey.value || `E:${activeTicker.value}`,
    data.edges || [],
    data.entities || {},
    masterStocks
  );
});

// Donut data untuk Holding by Entity
const holdingDonutData = computed(() => {
  const rows = holdingByEntityRows.value;
  if (!rows.length) return { segments: [], totalPct: 0 };
  const top7 = rows.slice(0, 7);
  const restSum = rows.slice(7).reduce((acc, r) => acc + (r.pct || 0), 0);
  const total = rows.reduce((acc, r) => acc + (r.pct || 0), 0);

  const segments = top7.map((r, i) => ({
    label: `${r.ticker} · ${r.issuerName}`,
    nilai: r.pct || 0,
    warna: OI_COLORS.wheel[i % OI_COLORS.wheel.length],
    row: r,
  }));

  if (restSum > 0.01) {
    segments.push({
      label: 'Saham Lainnya',
      nilai: restSum,
      warna: '#E8742C',
    });
  }

  return { segments, totalPct: total };
});

const holdingDonutPaths = computed(() => {
  const segs = holdingDonutData.value.segments;
  const S = 196;
  const R = 86;
  const r = 50;
  const cx = S / 2;
  const cy = S / 2;
  const total = segs.reduce((acc, s) => acc + s.nilai, 0) || 1;

  let angle = -Math.PI / 2;
  const shapes = [];

  for (const s of segs) {
    const ratio = s.nilai / total;
    const sweep = ratio * Math.PI * 2;
    const a2 = angle + sweep;

    if (ratio > 0.9999) {
      shapes.push({
        type: 'circle',
        cx,
        cy,
        r: (R + r) / 2,
        strokeWidth: R - r,
        warna: s.warna,
      });
    } else if (sweep > 0.0001) {
      const x1 = cx + R * Math.cos(angle);
      const y1 = cy + R * Math.sin(angle);
      const x2 = cx + R * Math.cos(a2);
      const y2 = cy + R * Math.sin(a2);
      const x3 = cx + r * Math.cos(a2);
      const y3 = cy + r * Math.sin(a2);
      const x4 = cx + r * Math.cos(angle);
      const y4 = cy + r * Math.sin(angle);
      const large = sweep > Math.PI ? 1 : 0;
      shapes.push({
        type: 'path',
        d: `M ${x1} ${y1} A ${R} ${R} 0 ${large} 1 ${x2} ${y2} L ${x3} ${y3} A ${r} ${r} 0 ${large} 0 ${x4} ${y4} Z`,
        warna: s.warna,
      });
    }
    angle = a2;
  }
  return shapes;
});

function navigateToTicker(tkr) {
  if (!tkr) return;
  const targetKey = `E:${String(tkr).toUpperCase().trim()}`;
  setSelected(targetKey);
  switchSubTab('net');
}

// Donut segments for Pemegang Saham tab
const donutData = computed(() => {
  const d = issuerEdges.value;
  const a = issuerAudit.value;
  if (!d.length) return { segments: [], totalDisclosed: 0 };

  const top7 = d.slice(0, 7);
  const restDisclosed = d.slice(7).reduce((acc, e) => acc + (e.pct || 0), 0);
  const disclosedSum = d.reduce((acc, e) => acc + (e.pct || 0), 0);
  const residual = a?.residual != null ? a.residual : Math.max(0, 100 - disclosedSum);

  const segments = top7.map((e, i) => ({
    label: e.investor,
    nilai: e.pct || 0,
    warna: OI_COLORS.wheel[i % OI_COLORS.wheel.length],
    edge: e,
  }));

  const other = restDisclosed + residual;
  if (other > 0.01) {
    segments.push({
      label: 'Lainnya dan tidak terdisclose',
      nilai: other,
      warna: '#E8742C',
    });
  }

  return {
    segments,
    totalDisclosed: a?.coverage != null ? a.coverage : disclosedSum,
  };
});

// Compute SVG donut arc paths
const donutPaths = computed(() => {
  const segs = donutData.value.segments;
  const S = 196;
  const R = 86;
  const r = 50;
  const cx = S / 2;
  const cy = S / 2;
  const total = segs.reduce((acc, s) => acc + s.nilai, 0) || 1;

  let angle = -Math.PI / 2;
  const shapes = [];

  for (const s of segs) {
    const ratio = s.nilai / total;
    const sweep = ratio * Math.PI * 2;
    const a2 = angle + sweep;

    if (ratio > 0.9999) {
      shapes.push({
        type: 'circle',
        cx,
        cy,
        r: (R + r) / 2,
        strokeWidth: R - r,
        warna: s.warna,
      });
    } else if (sweep > 0.0001) {
      const large = sweep > Math.PI ? 1 : 0;
      const x1 = cx + R * Math.cos(angle);
      const y1 = cy + R * Math.sin(angle);
      const x2 = cx + R * Math.cos(a2);
      const y2 = cy + R * Math.sin(a2);
      const x3 = cx + r * Math.cos(a2);
      const y3 = cy + r * Math.sin(a2);
      const x4 = cx + r * Math.cos(angle);
      const y4 = cy + r * Math.sin(angle);
      shapes.push({
        type: 'path',
        d: `M${x1.toFixed(1)},${y1.toFixed(1)} A${R},${R} 0 ${large} 1 ${x2.toFixed(1)},${y2.toFixed(1)} L${x3.toFixed(1)},${y3.toFixed(1)} A${r},${r} 0 ${large} 0 ${x4.toFixed(1)},${y4.toFixed(1)} Z`,
        warna: s.warna,
      });
    }
    angle = a2;
  }
  return shapes;
});

// Institutional Analysis (from monthlyData.klas)
const instAnalysis = computed(() => {
  const data = rawOwnershipData.value;
  const klasSeries = data?.monthlyData?.klas || historyOwnershipData.value?.monthlyData?.klas || [];
  const tkr = activeTicker.value;
  if (!klasSeries.length || !(klasSeries[klasSeries.length - 1]?.issuers || {})[tkr]) {
    return null;
  }

  const summarizeKlas = (rec) => {
    const comp = rec?.comp || {};
    let total = rec?.total || comp['Total Scripless'] || comp['TOTAL SCRIPLESS'] || 0;
    if (!total) {
      for (const k of Object.keys(comp)) {
        if (/total\s*scripless/i.test(k)) continue;
        total += Number(comp[k]) || 0;
      }
    }
    const out = { total, inst: 0, instF: 0, jenis: 0, rinci: [] };
    if (!rec?.comp) return out;
    const grouped = {};
    for (const k of Object.keys(comp)) {
      if (/total\s*scripless/i.test(k)) continue;
      if (!isInstitutionalClass(k)) continue;
      const v = Number(comp[k]) || 0;
      if (v <= 0) continue;
      const base = k.replace(/^(Local|Foreign)_/i, '').trim().toUpperCase();
      let f = 0;
      if (/^Foreign_/i.test(k)) {
        f = v;
      } else if (/^Local_/i.test(k)) {
        f = 0;
      } else {
        f = Number((rec.compF || {})[k]) || 0;
      }
      if (!grouped[base]) grouped[base] = { k: base, v: 0, f: 0, l: 0 };
      grouped[base].v += v;
      grouped[base].f += f;
      grouped[base].l += (v - f);
      out.inst += v;
      out.instF += f;
    }
    out.rinci = Object.values(grouped).sort((a, b) => b.v - a.v);
    out.jenis = out.rinci.length;
    return out;
  };

  const deret = klasSeries.map((s) => {
    const r = summarizeKlas((s.issuers || {})[tkr]);
    return {
      x: String(s.date || '').slice(2).replace(/-/g, '/'),
      a: r.total ? (r.inst / r.total) * 100 : 0,
      b: r.inst,
      n: r.jenis,
      total: r.total,
      instF: r.instF,
    };
  });

  const kini = deret[deret.length - 1];
  const lalu = deret.length > 1 ? deret[deret.length - 2] : null;
  const rr = summarizeKlas((klasSeries[klasSeries.length - 1].issuers || {})[tkr]);

  const prevMap = {};
  if (klasSeries.length > 1) {
    summarizeKlas((klasSeries[klasSeries.length - 2].issuers || {})[tkr]).rinci.forEach((x) => {
      prevMap[x.k] = x.v;
    });
  }

  const rows = rr.rinci.map((x) => ({
    ...x,
    name: x.k.replace(/\s*\([A-Z]+\)\s*$/, ''),
    pct: kini.total ? (x.v / kini.total) * 100 : null,
    delta: prevMap[x.k] == null ? null : x.v - prevMap[x.k],
  }));

  return { deret, kini, lalu, rows };
});

// Dual-axis SVG chart geometry for Institutional tab
const instChartSvg = computed(() => {
  const info = instAnalysis.value;
  if (!info || !info.deret.length) return null;
  const points = info.deret;
  const W = 620, H = 210, left = 50, right = 56, top = 20, bottom = 36;
  const pw = W - left - right;
  const ph = H - top - bottom;

  const getRange = (arr) => {
    let mx = Math.max(...arr);
    let mn = Math.min(...arr);
    if (mx === mn) {
      mx += 1;
      mn = Math.max(0, mn - 1);
    }
    const pad = (mx - mn) * 0.12;
    return [mn - pad, mx + pad];
  };

  const ra = getRange(points.map((p) => p.a));
  const rb = getRange(points.map((p) => p.b));

  const X = (i) => (points.length === 1 ? left + pw / 2 : left + (i / (points.length - 1)) * pw);
  const YA = (v) => top + ph - ((v - ra[0]) / (ra[1] - ra[0])) * ph;
  const YB = (v) => top + ph - ((v - rb[0]) / (rb[1] - rb[0])) * ph;

  const grid = [0, 1, 2, 3].map((g) => {
    const y = top + ph - (g / 3) * ph;
    return {
      y,
      labelA: `${(ra[0] + ((ra[1] - ra[0]) * g) / 3).toFixed(1)}%`,
      labelB: fmtSharesShort(rb[0] + ((rb[1] - rb[0]) * g) / 3),
    };
  });

  const pathA = points.map((p, i) => `${i ? 'L' : 'M'}${X(i).toFixed(1)},${YA(p.a).toFixed(1)}`).join(' ');
  const pathB = points.map((p, i) => `${i ? 'L' : 'M'}${X(i).toFixed(1)},${YB(p.b).toFixed(1)}`).join(' ');

  const dots = points.map((p, i) => ({
    x: X(i),
    ya: YA(p.a),
    yb: YB(p.b),
    label: p.x,
    valA: `${p.a.toFixed(2)}%`,
    anchor: i === 0 ? 'start' : i === points.length - 1 ? 'end' : 'middle',
    dx: i === 0 ? 4 : i === points.length - 1 ? -4 : 0,
  }));

  return { W, H, left, right, grid, pathA, pathB, dots };
});

// Insider KSEI >=1% + Manajemen Terverifikasi (Laporan IDX & Roster) + Kartu Terpisah POJK 4/2024
const issuerIdxDisclosures = computed(() => {
  const data = rawOwnershipData.value;
  const tkr = activeTicker.value;
  if (!data || !tkr) return [];
  return (data.changes || []).filter(
    (c) => String(c.ticker || '').toUpperCase() === tkr && (c.source === 'Laporan IDX' || c.pdfUrl)
  );
});

const issuerInsider = computed(() => {
  const data = rawOwnershipData.value;
  const tkr = activeTicker.value;
  const satu = data?.monthlyData?.satu || historyOwnershipData.value?.monthlyData?.satu || [];

  // Gunakan helper koleksiInsider sesuai prototype untuk menggabungkan KSEI >=1% dan Manajemen
  const rows = koleksiInsider(tkr, data?.edges || [], issuerIdxDisclosures.value, latestDate.value, satu);

  // Grafik arus antarposisi HANYA membandingkan investor yang teramati di KEDUA snapshot (hilang != 0)
  const arus = [];
  for (let i = 1; i < satu.length; i++) {
    const m1 = {};
    const m2 = {};
    ((satu[i - 1].issuers || {})[tkr] || []).forEach((x) => {
      const k = normalizeInvestorName(x.investor);
      m1[k] = (m1[k] || 0) + (Number(x.shares) || 0);
    });
    ((satu[i].issuers || {})[tkr] || []).forEach((x) => {
      const k = normalizeInvestorName(x.investor);
      m2[k] = (m2[k] || 0) + (Number(x.shares) || 0);
    });
    let beli = 0;
    let jual = 0;
    Object.keys(m1).forEach((k) => {
      if (!Object.prototype.hasOwnProperty.call(m2, k)) return;
      const d = m2[k] - m1[k];
      if (d > 0) beli += d;
      else if (d < 0) jual += d;
    });
    arus.push({
      label: `${String(satu[i - 1].date || '').slice(5)}→${String(satu[i].date || '').slice(5)}`,
      beli,
      jual,
      net: beli + jual,
    });
  }

  return {
    rows,
    arus,
    pct1Count: rows.filter((x) => x.pct != null && x.pct >= 1).length,
    ctrlCount: rows.filter((x) => !!x.status).length,
    mgmtCount: rows.filter((x) => x.verifiedRole).length,
    firstDate: satu.length ? satu[0].date : prevDate.value,
  };
});

const filteredInsiderRows = computed(() => {
  return issuerInsider.value.rows
    .filter((e) => insScope.value === 'all' || (insScope.value === 'ctrl' && !!e.status) || (insScope.value === 'mgmt' && e.verifiedRole))
    .filter((e) => {
      if (insFilter.value === 'all') return true;
      if (insFilter.value === 'Buy') return (e.delta || 0) > 0;
      if (insFilter.value === 'Sell') return (e.delta || 0) < 0;
      if (insFilter.value === 'Tetap') return e.delta === 0;
      return true;
    });
});

const arusSvg = computed(() => {
  const data = issuerInsider.value.arus;
  if (!data.length) return null;
  const W = 620, H = 212, left = 56, right = 18, top = 18, bottom = 40;
  const pw = W - left - right;
  const ph = H - top - bottom;
  const zeroY = top + ph / 2;
  const maxVal = Math.max(1, ...data.map((d) => Math.max(Math.abs(d.beli), Math.abs(d.jual))));
  const barW = Math.min(44, (pw / data.length) * 0.42);

  const bars = data.map((d, i) => {
    const cx = left + ((i + 0.5) / data.length) * pw;
    const hb = Math.max(1, (Math.abs(d.beli) / maxVal) * (ph / 2));
    const hj = Math.max(1, (Math.abs(d.jual) / maxVal) * (ph / 2));
    return {
      cx,
      barW,
      buyY: zeroY - hb,
      buyH: hb,
      sellY: zeroY,
      sellH: hj,
      label: d.label,
      net: d.net,
      netText: `${d.net >= 0 ? '+' : ''}${fmtSharesShort(d.net)}`,
      netColor: d.net >= 0 ? OI_COLORS.green : OI_COLORS.red,
    };
  });

  return { W, H, left, right, top, ph, zeroY, maxVal, bars };
});
</script>

<template>
  <div>
    <!-- Mode Khusus Pemegang Saham (selectedKey = I:...) -->
    <template v-if="isInvestorSelected">
      <div v-if="forceInvestorNetwork">
        <div style="margin-bottom: 10px;">
          <button type="button" class="ovPil" @click="forceInvestorNetwork = false">
            ← Kembali ke Portofolio Pemegang Saham
          </button>
        </div>
        <NetworkPane />
      </div>
      <PortofolioPane
        v-else
        :entity-key="selectedKey"
        :sub-tab="false"
        @navigate-issuer="(tkr) => { forceInvestorNetwork = false; switchSubTab('sh'); }"
        @open-network="() => { forceInvestorNetwork = true; nextTick(() => { if (window.renderNetwork) window.renderNetwork(true); }); }"
      />
    </template>

    <!-- Mode Emiten (selectedKey = E:...) -->
    <template v-else>
    <!-- Sub-tabbar: Peta Jaringan | Pemegang Saham | Institusi | Insider | Radar Kepemilikan (1:1 referensi HTML) -->
    <div class="shTabs">
      <button type="button" class="shTab" :class="{ on: activeSubTab === 'net' }" @click="switchSubTab('net')">
        Peta Jaringan
      </button>
      <button type="button" class="shTab" :class="{ on: activeSubTab === 'sh' }" @click="switchSubTab('sh')">
        Pemegang Saham
      </button>
      <button type="button" class="shTab" :class="{ on: activeSubTab === 'inst' }" @click="switchSubTab('inst')">
        Institusi
      </button>
      <button type="button" class="shTab" :class="{ on: activeSubTab === 'ins' }" @click="switchSubTab('ins')">
        Insider
      </button>
      <button type="button" class="shTab" :class="{ on: activeSubTab === 'holding' }" @click="switchSubTab('holding')">
        Holding By Entity
        <span v-if="holdingByEntityRows.length" class="shBadge" style="margin-left: 6px; padding: 1px 6px; font-size: 10px; background: rgba(53, 214, 143, 0.2); color: var(--green);">
          {{ holdingByEntityRows.length }}
        </span>
      </button>
      <button type="button" class="shTab" :class="{ on: activeSubTab === 'port' }" @click="switchSubTab('port')">
        Portofolio
      </button>
      <button type="button" class="shTab" :class="{ on: activeSubTab === 'lbre' }" @click="switchSubTab('lbre')">
        Radar Kepemilikan
      </button>
    </div>

    <!-- Sub-tab 1: Peta Jaringan -->
    <div v-show="activeSubTab === 'net'">
      <NetworkPane />
    </div>

    <!-- Sub-tab 2: Pemegang Saham (Donut + Tabel) -->
    <div v-if="activeSubTab === 'sh'" class="shPanel">
      <div v-if="!issuerEdges.length" class="kosongGrafik">
        Emiten ini tidak memiliki pemegang ≥1% yang terdisclose.
      </div>
      <template v-else>
        <div class="shDonutRow">
          <div class="shDonut">
            <svg viewBox="0 0 196 196" width="196" height="196" role="img">
              <template v-for="(s, idx) in donutPaths" :key="idx">
                <circle
                  v-if="s.type === 'circle'"
                  :cx="s.cx"
                  :cy="s.cy"
                  :r="s.r"
                  fill="none"
                  :stroke="s.warna"
                  :stroke-width="s.strokeWidth"
                />
                <path
                  v-else
                  :d="s.d"
                  :fill="s.warna"
                  stroke="#070E0B"
                  stroke-width="1.4"
                />
              </template>
              <text x="98" y="96" :fill="OI_COLORS.text" font-size="17" font-weight="700" text-anchor="middle">
                {{ fmtPct(donutData.totalDisclosed, 1) }}
              </text>
              <text x="98" y="111" :fill="OI_COLORS.muted" font-size="8.5" text-anchor="middle" letter-spacing=".08em">
                TERDISCLOSE
              </text>
            </svg>
          </div>
          <div class="shLegend">
            <div v-for="(seg, idx) in donutData.segments" :key="idx" class="shLegRow">
              <span class="dot" :style="{ background: seg.warna }"></span>
              <span class="nm">{{ truncateText(seg.label, 36) }}</span>
              <span class="vl num">{{ fmtPct(seg.nilai) }}</span>
            </div>
          </div>
        </div>

        <div class="tableWrap" style="margin-top: 14px;">
          <table class="tbl">
            <thead>
              <tr>
                <th>Pemegang saham</th>
                <th>Klasifikasi</th>
                <th>Asal</th>
                <th style="text-align: right;">Saham</th>
                <th style="text-align: right;">Nilai (est.)</th>
                <th style="text-align: right;">Porsi</th>
                <th style="text-align: right;">Δ sejak {{ prevDate }}</th>
              </tr>
            </thead>
            <tbody>
              <tr
                v-for="(e, idx) in issuerEdges"
                :key="idx"
                style="cursor: pointer;"
                title="Klik untuk melihat riwayat kepemilikan"
                @click="openHolderHistory(e.investor, e.controller === 'CONTROLLER' ? 'Pengendali' : (e.controller ? 'Afiliasi' : ''))"
              >
                <td>
                  <b class="pfL" style="color: var(--green);" title="Klik untuk portofolio" @click.stop="openInvestorPortfolio(e.investor, e.from || '')">{{ truncateText(e.investor, 42) }}</b>
                  <span v-if="e.controller" class="shBadge">
                    {{ e.controller === 'CONTROLLER' ? 'Pengendali' : 'Afiliasi' }}
                  </span>
                </td>
                <td>{{ e.classification || '—' }}</td>
                <td>{{ e.local_foreign === 'F' ? 'Asing' : e.local_foreign === 'L' ? 'Lokal' : '—' }}</td>
                <td class="num" style="text-align: right;">{{ fmtNum(e.shares) }}</td>
                <td class="num" style="text-align: right; color: var(--text);">
                  {{ fmtRupiahShort(getActiveEstVal(e.shares)) }}
                </td>
                <td class="num" style="text-align: right; font-weight: 700;">{{ fmtPct(e.pct) }}</td>
                <td
                  class="num"
                  style="text-align: right;"
                  :style="{ color: e.delta_pct > 0 ? OI_COLORS.green : e.delta_pct < 0 ? OI_COLORS.red : OI_COLORS.muted }"
                >
                  {{ fmtDeltaPct(e.delta_pct) }}
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <!-- Kepemilikan Direksi & Komisaris (LBRE + Laporan IDX Harian) -->
        <div class="ovChartHead" style="margin-top: 18px;">
          Kepemilikan direksi &amp; komisaris
          <span v-if="lbreMgmtRows.length">
            registrasi {{ perLbreLabel(lbreMgmtRows[0].periode) }}
            {{ lbreMgmtIdxCount ? `· ${lbreMgmtIdxCount} diperbarui laporan IDX harian` : '· belum ada laporan IDX sesudahnya' }}
          </span>
          <span v-else>laporan registrasi bulanan</span>
        </div>
        <div v-if="!lbreMgmtRows.length" class="kosongGrafik">
          Belum ada Laporan Bulanan Registrasi Pemegang Efek untuk {{ activeTicker }}.
        </div>
        <template v-else>
          <div class="tableWrap" style="margin-top: 8px;">
            <table class="tbl">
              <thead>
                <tr>
                  <th>Nama</th>
                  <th>Jabatan</th>
                  <th style="text-align: right;">Saham</th>
                  <th style="text-align: right;">Nilai (est.)</th>
                  <th style="text-align: right;">Porsi</th>
                  <th style="text-align: right;">Δ saham</th>
                  <th>Sumber posisi</th>
                </tr>
              </thead>
              <tbody>
                <tr
                  v-for="(m, idx) in lbreMgmtRows"
                  :key="idx"
                  style="cursor: pointer;"
                  title="Klik untuk riwayat"
                  @click="openHolderHistory(m.nama, m.jabatan)"
                >
                  <td>
                    <b class="pfL" style="color: var(--green);" title="Klik untuk portofolio" @click.stop="openInvestorPortfolio(m.nama)">{{ m.nama }}</b>
                    <span v-if="m.status" class="shBadge" style="margin-left: 6px;">
                      {{ m.status === 'Pengendali' ? 'Pengendali' : 'Afiliasi' }}
                    </span>
                  </td>
                  <td>{{ m.jabatan }}</td>
                  <td class="num" style="text-align: right;">{{ fmtNum(m.shares) }}</td>
                  <td class="num" style="text-align: right;">{{ fmtRupiahShort(getActiveEstVal(m.shares)) }}</td>
                  <td class="num" style="text-align: right; font-weight: 700;">{{ fmtPct(m.pct, 4) }}</td>
                  <td
                    class="num"
                    style="text-align: right;"
                    :style="{ color: m.delta > 0 ? OI_COLORS.green : m.delta < 0 ? OI_COLORS.red : OI_COLORS.muted }"
                  >
                    <div>{{ m.delta == null || m.delta === 0 ? '0' : `${m.delta > 0 ? '+' : ''}${fmtNum(m.delta)}` }}</div>
                    <div v-if="m.delta" class="shSub">{{ fmtDeltaRupiahShort(getActiveEstVal(m.delta)) }}</div>
                  </td>
                  <td>
                    <span v-if="m.idx && m.idx.length" :style="{ color: OI_COLORS.green }">{{ m.sumber }}</span>
                    <span v-else>{{ m.sumber }}</span>
                    <div v-if="m.idx && m.idx.length" class="shSub">
                      registrasi {{ perLbreShort(m.periode) }}: {{ fmtNum(m.lbre) }}
                    </div>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
          <div class="ovNote">
            Posisi dari Laporan Bulanan Registrasi Pemegang Efek; bila ada laporan perubahan kepemilikan IDX sesudah akhir bulan itu, posisi diganti saldo sesudah transaksi terakhir dan Δ dihitung terhadap posisi registrasi.
          </div>
        </template>
      </template>
    </div>

    <!-- Sub-tab 3: Institusi -->
    <div v-if="activeSubTab === 'inst'" class="shPanel">
      <div v-if="!instAnalysis" class="kosongGrafik">
        Data klasifikasi institusi KSEI belum tersedia untuk emiten {{ activeTicker }}.
      </div>
      <template v-else>
        <div class="ovStrip">
          <div class="ovKotak">
            <div class="k">Rasio institusi</div>
            <div class="v num">{{ fmtPct(instAnalysis.kini.a) }}</div>
            <div v-if="instAnalysis.lalu" class="n" :style="{ color: instAnalysis.kini.a - instAnalysis.lalu.a >= 0 ? OI_COLORS.green : OI_COLORS.red }">
              {{ fmtDeltaPct(instAnalysis.kini.a - instAnalysis.lalu.a) }}
            </div>
            <div class="n">dari saham tanpa warkat</div>
          </div>
          <div class="ovKotak">
            <div class="k">Saham dipegang</div>
            <div class="v num">{{ fmtSharesShort(instAnalysis.kini.b) }}</div>
            <div v-if="instAnalysis.lalu" class="n" :style="{ color: instAnalysis.kini.b - instAnalysis.lalu.b >= 0 ? OI_COLORS.green : OI_COLORS.red }">
              {{ instAnalysis.kini.b - instAnalysis.lalu.b >= 0 ? '+' : '' }}{{ fmtSharesShort(instAnalysis.kini.b - instAnalysis.lalu.b) }}
            </div>
            <div class="n">oleh investor institusi</div>
          </div>
          <div class="ovKotak">
            <div class="k">Jenis institusi</div>
            <div class="v num">{{ fmtNum(instAnalysis.kini.n) }}</div>
            <div class="n">kelas institusi aktif</div>
          </div>
          <div class="ovKotak">
            <div class="k">Porsi asing</div>
            <div class="v num" :style="{ color: OI_COLORS.blue }">
              {{ instAnalysis.kini.b ? fmtPct((instAnalysis.kini.instF / instAnalysis.kini.b) * 100) : '—' }}
            </div>
            <div class="n">dari saham institusi</div>
          </div>
        </div>

        <div v-if="instChartSvg" class="ovChart">
          <div class="ovChartHead">
            Rasio dan saham institusi antarposisi
            <span>{{ instAnalysis.deret.length }} posisi berkas klasifikasi</span>
          </div>
          <svg :viewBox="`0 0 ${instChartSvg.W} ${instChartSvg.H}`" width="100%" :height="instChartSvg.H">
            <g v-for="(g, gi) in instChartSvg.grid" :key="gi">
              <line :x1="instChartSvg.left" :y1="g.y" :x2="instChartSvg.W - instChartSvg.right" :y2="g.y" :stroke="OI_COLORS.line" stroke-width="1" />
              <text :x="instChartSvg.left - 7" :y="g.y + 3" :fill="OI_COLORS.blue" font-size="8.5" text-anchor="end">{{ g.labelA }}</text>
              <text :x="instChartSvg.W - instChartSvg.right + 7" :y="g.y + 3" :fill="OI_COLORS.amber" font-size="8.5" text-anchor="start">{{ g.labelB }}</text>
            </g>
            <path :d="instChartSvg.pathB" fill="none" :stroke="OI_COLORS.amber" stroke-width="1.8" stroke-linejoin="round" opacity=".85" />
            <path :d="instChartSvg.pathA" fill="none" :stroke="OI_COLORS.blue" stroke-width="2.2" stroke-linejoin="round" />
            <g v-for="(pt, pi) in instChartSvg.dots" :key="pi">
              <circle :cx="pt.x" :cy="pt.yb" r="3" :fill="OI_COLORS.amber" />
              <circle :cx="pt.x" :cy="pt.ya" r="3.5" :fill="OI_COLORS.blue" />
              <text :x="pt.x + pt.dx" :y="pt.ya - 9" :fill="OI_COLORS.text" font-size="9.5" font-weight="700" :text-anchor="pt.anchor">{{ pt.valA }}</text>
              <text :x="pt.x" :y="instChartSvg.H - 12" :fill="OI_COLORS.muted" font-size="8.5" text-anchor="middle">{{ pt.label }}</text>
            </g>
          </svg>
          <div class="shLeg">
            <span><i :style="{ background: OI_COLORS.blue }"></i>Rasio institusi</span>
            <span><i :style="{ background: OI_COLORS.amber }"></i>Saham dipegang</span>
          </div>
        </div>

        <div class="tableWrap">
          <table class="tbl">
            <thead>
              <tr>
                <th>Kelas institusi</th>
                <th style="text-align: right;">Saham</th>
                <th style="text-align: right;">Porsi</th>
                <th style="text-align: right;">Lokal</th>
                <th style="text-align: right;">Asing</th>
                <th style="text-align: right;">Δ saham</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="(r, idx) in instAnalysis.rows" :key="idx">
                <td><b>{{ r.name }}</b></td>
                <td class="num" style="text-align: right;">{{ fmtNum(r.v) }}</td>
                <td class="num" style="text-align: right; font-weight: 700;">{{ fmtPct(r.pct) }}</td>
                <td class="num" style="text-align: right;">{{ fmtSharesShort(r.l) }}</td>
                <td class="num" style="text-align: right;">{{ fmtSharesShort(r.f) }}</td>
                <td
                  class="num"
                  style="text-align: right;"
                  :style="{ color: r.delta > 0 ? OI_COLORS.green : r.delta < 0 ? OI_COLORS.red : OI_COLORS.muted }"
                >
                  {{ r.delta == null ? '—' : (r.delta > 0 ? '+' : '') + fmtSharesShort(r.delta) }}
                </td>
              </tr>
            </tbody>
          </table>
        </div>
        <div class="ovNote">
          Sumbernya berkas klasifikasi KSEI, bukan berkas 1%. Angkanya mencakup seluruh saham tanpa warkat, termasuk pemegang di bawah 1%.
        </div>
      </template>
    </div>

    <!-- Sub-tab 4: Insider per emiten (KSEI >=1% + Manajemen Terverifikasi + Kartu Laporan IDX Terpisah) -->
    <div v-if="activeSubTab === 'ins'" class="shPanel">
      <!-- Kartu terpisah Laporan IDX (POJK 4/2024) -->
      <div v-if="issuerIdxDisclosures.length" class="ovChart" style="margin-bottom: 14px;">
        <div class="ovChartHead">
          Laporan Perubahan Kepemilikan IDX (POJK 4/2024)
          <span>{{ issuerIdxDisclosures.length }} dokumen resmi · terpisah dari arus KSEI</span>
        </div>
        <div class="tableWrap">
          <table class="tbl">
            <thead>
              <tr>
                <th>Tanggal</th>
                <th>Pelapor / Jabatan</th>
                <th>Aksi</th>
                <th style="text-align: right;">Δ Saham</th>
                <th style="text-align: right;">Porsi Akhir</th>
                <th>Tujuan</th>
                <th style="text-align: right;">Dokumen</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="(c, ci) in issuerIdxDisclosures" :key="ci">
                <td>{{ c.date || '—' }}</td>
                <td>
                  <b style="color: var(--green); cursor: pointer;" @click="openHolderHistory(c.investor, c.position || '')">{{ truncateText(c.investor, 36) }}</b>
                  <br />
                  <span class="shSub">{{ c.position || 'Pemegang Saham / Pelapor' }}</span>
                </td>
                <td :style="{ color: String(c.direction).toUpperCase() === 'SELL' ? OI_COLORS.red : OI_COLORS.green, fontWeight: 700 }">
                  {{ String(c.direction || 'BUY').toUpperCase() === 'SELL' ? 'Sell' : 'Buy' }}
                </td>
                <td class="num" style="text-align: right;" :style="{ color: String(c.direction).toUpperCase() === 'SELL' ? OI_COLORS.red : OI_COLORS.green }">
                  {{ String(c.direction).toUpperCase() === 'SELL' ? '-' : '+' }}{{ fmtNum(Math.abs(c.deltaShares ?? c.magnitude ?? 0)) }}
                </td>
                <td class="num" style="text-align: right;">{{ c.latestPct != null ? fmtPct(c.latestPct) : '—' }}</td>
                <td>{{ c.purpose || '—' }}</td>
                <td style="text-align: right;">
                  <a v-if="c.pdfUrl" :href="c.pdfUrl" target="_blank" rel="noopener" class="ovPil" style="text-decoration: none;">PDF IDX ↗</a>
                  <span v-else>—</span>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <div v-if="!issuerInsider.rows.length" class="kosongGrafik">
        Belum ada pemegang ≥1% atau manajemen terverifikasi pada laporan untuk emiten {{ activeTicker }}.
      </div>
      <template v-else>
        <div class="ovStrip">
          <div class="ovKotak">
            <div class="k">Pemegang ≥1%</div>
            <div class="v num">{{ fmtNum(issuerInsider.pct1Count) }}</div>
            <div class="n">snapshot terpilih</div>
          </div>
          <div class="ovKotak">
            <div class="k">Pengendali / afiliasi</div>
            <div class="v num">{{ fmtNum(issuerInsider.ctrlCount) }}</div>
            <div class="n">status KSEI</div>
          </div>
          <div class="ovKotak">
            <div class="k">Manajemen terverifikasi</div>
            <div class="v num">{{ fmtNum(issuerInsider.mgmtCount) }}</div>
            <div class="n">{{ issuerInsider.mgmtCount ? 'bersumber Laporan IDX' : 'belum ada pelaporan IDX' }}</div>
          </div>
          <div class="ovKotak">
            <div class="k">Posisi dibandingkan</div>
            <div class="v num">{{ fmtNum(issuerInsider.arus.length) }}</div>
            <div class="n">transisi antarberkas</div>
          </div>
        </div>

        <div v-if="arusSvg" class="ovChart">
          <div class="ovChartHead">
            Arus pemegang ≥1% antarposisi
            <span>hanya investor yang teramati pada kedua posisi</span>
          </div>
          <svg :viewBox="`0 0 ${arusSvg.W} ${arusSvg.H}`" width="100%" :height="arusSvg.H">
            <line :x1="arusSvg.left" :y1="arusSvg.zeroY" :x2="arusSvg.W - arusSvg.right" :y2="arusSvg.zeroY" :stroke="OI_COLORS.line" stroke-width="1" stroke-dasharray="2 3" />
            <text :x="arusSvg.left - 7" :y="arusSvg.zeroY + 3" :fill="OI_COLORS.muted" font-size="8.5" text-anchor="end">0</text>
            <text :x="arusSvg.left - 7" :y="arusSvg.top + 4" :fill="OI_COLORS.muted" font-size="8.5" text-anchor="end">{{ fmtSharesShort(arusSvg.maxVal) }}</text>
            <text :x="arusSvg.left - 7" :y="arusSvg.top + arusSvg.ph" :fill="OI_COLORS.muted" font-size="8.5" text-anchor="end">−{{ fmtSharesShort(arusSvg.maxVal) }}</text>
            <g v-for="(b, bi) in arusSvg.bars" :key="bi">
              <rect :x="b.cx - b.barW / 2" :y="b.buyY" :width="b.barW" :height="b.buyH" :fill="OI_COLORS.green" opacity=".9" />
              <rect :x="b.cx - b.barW / 2" :y="b.sellY" :width="b.barW" :height="b.sellH" :fill="OI_COLORS.red" opacity=".9" />
              <text :x="b.cx" :y="arusSvg.H - 20" :fill="OI_COLORS.text" font-size="9" text-anchor="middle">{{ b.label }}</text>
              <text :x="b.cx" :y="arusSvg.H - 8" :fill="b.netColor" font-size="9" font-weight="700" text-anchor="middle">{{ b.netText }}</text>
            </g>
          </svg>
          <div class="shLeg">
            <span><i :style="{ background: OI_COLORS.green }"></i>Beli</span>
            <span><i :style="{ background: OI_COLORS.red }"></i>Jual</span>
            <span style="color: var(--faint);">angka bawah = net</span>
          </div>
        </div>

        <div class="shFilter">
          <button
            v-for="opt in [['all', 'Seluruh ≥1% + manajemen'], ['ctrl', 'Pengendali / afiliasi'], ['mgmt', 'Manajemen']]"
            :key="opt[0]"
            type="button"
            class="ovPil"
            :class="{ on: insScope === opt[0] }"
            @click="insScope = opt[0]"
          >
            {{ opt[1] }}
          </button>
        </div>

        <div class="shFilter">
          <button
            v-for="opt in [
              ['all', `Semua (${issuerInsider.rows.length})`],
              ['Buy', `Buy (${issuerInsider.rows.filter((e) => (e.delta || 0) > 0).length})`],
              ['Sell', `Sell (${issuerInsider.rows.filter((e) => (e.delta || 0) < 0).length})`],
              ['Tetap', `Tetap (${issuerInsider.rows.filter((e) => e.delta === 0).length})`]
            ]"
            :key="opt[0]"
            type="button"
            class="ovPil"
            :class="{ on: insFilter === opt[0] }"
            @click="insFilter = opt[0]"
          >
            {{ opt[1] }}
          </button>
        </div>

        <div class="tableWrap">
          <table class="tbl">
            <thead>
              <tr>
                <th>Pemegang saham / Nama</th>
                <th>Status / Jabatan</th>
                <th style="text-align: right;">Saham</th>
                <th style="text-align: right;">Porsi</th>
                <th style="text-align: right;">Δ Saham</th>
                <th style="text-align: right;">Riwayat</th>
              </tr>
            </thead>
            <tbody>
              <tr
                v-for="(row, idx) in filteredInsiderRows"
                :key="idx"
                style="cursor: pointer;"
                title="Klik untuk melihat riwayat kepemilikan"
                @click="openHolderHistory(row.name, [row.status, row.role].filter(Boolean).join(' · '))"
              >
                <td>
                  <b style="color: var(--green);">{{ truncateText(row.name, 42) }}</b>
                  <br />
                  <span class="shSub">
                    {{ row.classification || '—' }}
                    <template v-if="row.domicile"> · {{ row.domicile }}</template>
                  </span>
                </td>
                <td>{{ [row.status, row.role].filter(Boolean).join(' · ') || 'Pemegang ≥1%' }}</td>
                <td class="num" style="text-align: right;">{{ row.shares != null ? fmtNum(row.shares) : '—' }}</td>
                <td class="num" style="text-align: right; font-weight: 700;">{{ row.pct != null ? fmtPct(row.pct) : '—' }}</td>
                <td class="num" style="text-align: right;" :style="{ color: row.warna }">
                  {{ row.delta == null ? '—' : `${row.delta > 0 ? '+' : ''}${fmtNum(row.delta)}` }}
                </td>
                <td style="text-align: right; font-weight: 700;" :style="{ color: row.warna }">
                  {{ row.aksi }} ↗
                </td>
              </tr>
            </tbody>
          </table>
        </div>
        <div v-if="!filteredInsiderRows.length" class="ovNote">
          Tidak ada pemegang pada filter ini. Roster direksi/komisaris bersumber dari Laporan IDX resmi (nihil baris bukan berarti nihil kepemilikan).
        </div>
        <div class="ovNote">
          Basis: seluruh pemegang saham dengan porsi ≥1% dari KSEI ditambah manajemen terverifikasi (direksi/komisaris dari Laporan IDX, termasuk kepemilikan &lt;1%). Klik nama pemegang untuk melihat riwayat kepemilikan; titik hilang bukan nol. Buy/Sell pada tabel hanya proksi perubahan saldo, bukan transaksi terbukti.
        </div>
      </template>
    </div>

    <!-- Sub-tab 5: Holding By Entity (Kepemilikan emiten/entitas ini di emiten lain) -->
    <div v-if="activeSubTab === 'holding'" class="shPanel">
      <div v-if="!holdingByEntityRows.length" class="kosongGrafik">
        Emiten / entitas <b>{{ activeTicker }}</b> tidak memiliki kepemilikan portofolio &ge;1% di emiten lain yang terdisclose di KSEI.
      </div>
      <template v-else>
        <!-- Ringkasan Kartu -->
        <div class="ovStrip">
          <div class="ovKotak">
            <div class="k">Total Portofolio Holding</div>
            <div class="v num" style="color: var(--green);">{{ holdingByEntityRows.length }} emiten</div>
            <div class="n">perusahaan publik yang dimiliki</div>
          </div>
          <div class="ovKotak">
            <div class="k">Saham Mayoritas / Pengendali (&ge;20%)</div>
            <div class="v num" :style="{ color: OI_COLORS.amber }">
              {{ holdingByEntityRows.filter(r => r.pct >= 20).length }} emiten
            </div>
            <div class="n">kepemilikan signifikan</div>
          </div>
          <div class="ovKotak">
            <div class="k">Entitas Pemilik / Pelapor</div>
            <div class="v" style="font-size: 13px; font-weight: 600; color: #fff; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
              {{ holdingByEntityRows[0]?.investor || activeTicker }}
            </div>
            <div class="n">tercatat di kustodian KSEI</div>
          </div>
          <div class="ovKotak">
            <div class="k">Rata-rata Porsi Kepemilikan</div>
            <div class="v num" :style="{ color: OI_COLORS.blue }">
              {{ fmtPct(holdingByEntityRows.reduce((acc, r) => acc + (r.pct || 0), 0) / (holdingByEntityRows.length || 1)) }}
            </div>
            <div class="n">dari seluruh holding tercatat</div>
          </div>
        </div>

        <!-- Donut & Legend -->
        <div class="shDonutRow" style="margin-top: 14px;">
          <div class="shDonut">
            <svg viewBox="0 0 196 196" width="196" height="196" role="img">
              <template v-for="(s, idx) in holdingDonutPaths" :key="idx">
                <circle
                  v-if="s.type === 'circle'"
                  :cx="s.cx"
                  :cy="s.cy"
                  :r="s.r"
                  fill="none"
                  :stroke="s.warna"
                  :stroke-width="s.strokeWidth"
                />
                <path
                  v-else
                  :d="s.d"
                  :fill="s.warna"
                  stroke="#070E0B"
                  stroke-width="1.4"
                />
              </template>
              <text x="98" y="96" :fill="OI_COLORS.text" font-size="17" font-weight="700" text-anchor="middle">
                {{ holdingByEntityRows.length }}
              </text>
              <text x="98" y="111" :fill="OI_COLORS.muted" font-size="8.5" text-anchor="middle" letter-spacing=".08em">
                EMITEN DIMILIKI
              </text>
            </svg>
          </div>
          <div class="shLegend">
            <div v-for="(seg, idx) in holdingDonutData.segments" :key="idx" class="shLegRow">
              <span class="dot" :style="{ background: seg.warna }"></span>
              <span class="nm">{{ truncateText(seg.label, 36) }}</span>
              <span class="vl num">{{ fmtPct(seg.nilai) }}</span>
            </div>
          </div>
        </div>

        <!-- Tabel Daftar Kepemilikan -->
        <div class="tableWrap" style="margin-top: 14px;">
          <table class="tbl">
            <thead>
              <tr>
                <th>Emiten yang Dimiliki</th>
                <th>Sektor / Industri</th>
                <th>Klasifikasi / Asal</th>
                <th style="text-align: right;">Jumlah Saham</th>
                <th style="text-align: right;">Porsi Saham (%)</th>
                <th style="text-align: center;">Aksi</th>
              </tr>
            </thead>
            <tbody>
              <tr
                v-for="(row, idx) in holdingByEntityRows"
                :key="idx"
              >
                <td>
                  <div style="display: flex; align-items: center; gap: 8px;">
                    <img
                      v-if="row.logoUrl"
                      :src="row.logoUrl"
                      :alt="row.ticker"
                      style="width: 22px; height: 22px; border-radius: 50%; object-fit: contain; background: #fff;"
                    />
                    <div>
                      <b style="color: var(--green); font-size: 13px;">{{ row.ticker }}</b>
                      <span v-if="row.isSelf" class="shBadge" style="margin-left: 6px; background: rgba(78, 168, 201, 0.2); color: #4EA8C9;">
                        Treasury / Saham Sendiri
                      </span>
                      <br />
                      <span class="shSub">{{ truncateText(row.issuerName, 36) }}</span>
                    </div>
                  </div>
                </td>
                <td>{{ row.sector || '—' }}</td>
                <td>{{ row.classification }} ({{ row.localForeign }})</td>
                <td class="num" style="text-align: right;">{{ fmtNum(row.shares) }}</td>
                <td class="num" style="text-align: right; font-weight: 700;" :style="{ color: row.pct >= 20 ? OI_COLORS.amber : OI_COLORS.green }">
                  {{ fmtPct(row.pct) }}
                </td>
                <td style="text-align: center;">
                  <button
                    type="button"
                    class="ovPil"
                    style="padding: 3px 8px; font-size: 11px; cursor: pointer;"
                    title="Buka graf jaringan emiten ini"
                    @click="navigateToTicker(row.ticker)"
                  >
                    Buka {{ row.ticker }} ↗
                  </button>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
        <div class="ovNote">
          Basis data: Daftar kepemilikan saham &ge;1% yang dicatat KSEI di mana emiten atau entitas holding ini terdaftar sebagai pemegang saham langsung. Klik "Buka" untuk langsung menganalisis emiten target.
        </div>
      </template>
    </div>

    <!-- Sub-tab 6: Portofolio -->
    <div v-if="activeSubTab === 'port'" class="shPanel">
      <PortofolioPane
        :entity-key="selectedKey || `E:${activeTicker}`"
        :sub-tab="true"
        @navigate-issuer="() => switchSubTab('sh')"
      />
    </div>

    <!-- Sub-tab 7: Radar Kepemilikan (Laporan Bulanan Registrasi Pemegang Efek / LBRE) -->
    <div v-if="activeSubTab === 'lbre'" class="shPanel">
      <RadarKepemilikanSubTab
        :ticker="activeTicker"
        @open-holder-history="(payload) => openHolderHistory(payload.name, payload.role)"
      />
    </div>
    </template>

    <HolderHistoryModal
      :open="histModalOpen"
      :ticker="activeTicker"
      :investor-name="histModalInvestor"
      :verified-role="histModalRole"
      @close="histModalOpen = false"
    />

    <InvestorPortfolioModal
      :open="pfModalOpen"
      :investor-name="pfModalInvestor"
      :entity-key="pfModalKey"
      @close="pfModalOpen = false"
      @navigate-issuer="() => { forceInvestorNetwork = false; switchSubTab('sh'); }"
    />
  </div>
</template>

