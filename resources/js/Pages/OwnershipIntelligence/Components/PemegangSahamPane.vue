<script setup>
import { ref, computed, nextTick } from 'vue';
import {
  rawOwnershipData,
  historyOwnershipData,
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
} from '@/Composables/useOwnershipV2Helpers';
import NetworkPane from './NetworkPane.vue';

const activeSubTab = ref('net'); // 'net' | 'sh' | 'inst' | 'ins'
const insFilter = ref('all'); // 'all' | 'Buy' | 'Sell'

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

// Edges for this ticker sorted descending by pct
const issuerEdges = computed(() => {
  const data = rawOwnershipData.value;
  if (!data || !activeTicker.value) return [];
  return (data.edges || [])
    .filter((e) => e.ticker === activeTicker.value)
    .sort((a, b) => (b.pct || 0) - (a.pct || 0));
});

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

// Insider Controller / Affiliate analysis for selected issuer
const issuerInsider = computed(() => {
  const data = rawOwnershipData.value;
  const tkr = activeTicker.value;
  const satu = data?.monthlyData?.satu || historyOwnershipData.value?.monthlyData?.satu || [];

  // 1. Prefer explicit controller flag if present; otherwise infer controlling/major (>=20% or top holder >=10%) + IDX insider names
  let insEdges = issuerEdges.value.filter((e) => e.controller);
  if (!insEdges.length && issuerEdges.value.length) {
    const idxRows = (data?.insiderData?.idxRows || historyOwnershipData.value?.insiderData?.idxRows || [])
      .filter((r) => String(r.ticker || '').toUpperCase() === tkr);
    const idxNames = new Set(idxRows.map((r) => normalizeInvestorName(r.investor || r.nama || '')));
    insEdges = issuerEdges.value.filter((e, idx) =>
      (e.pct || 0) >= 20
      || (idx === 0 && (e.pct || 0) >= 10)
      || idxNames.has(normalizeInvestorName(e.investor))
    );
  }
  if (!insEdges.length) return { insEdges: [], rows: [], arus: [], net: 0 };

  const names = new Set(insEdges.map((e) => normalizeInvestorName(e.investor)));
  const arus = [];
  const latestDeltaByName = {};
  const lastNonZeroDeltaByName = {};
  const totalBuyByName = {};
  const totalSellByName = {};

  for (let i = 1; i < satu.length; i++) {
    const lalu = {};
    const kini = {};
    ((satu[i - 1].issuers || {})[tkr] || []).forEach((x) => {
      const k = normalizeInvestorName(x.investor);
      if (names.has(k)) lalu[k] = (lalu[k] || 0) + (x.shares || 0);
    });
    ((satu[i].issuers || {})[tkr] || []).forEach((x) => {
      const k = normalizeInvestorName(x.investor);
      if (names.has(k)) kini[k] = (kini[k] || 0) + (x.shares || 0);
    });
    const allKeys = new Set([...Object.keys(kini), ...Object.keys(lalu)]);
    let beli = 0;
    let jual = 0;
    allKeys.forEach((k) => {
      const d = (kini[k] || 0) - (lalu[k] || 0);
      if (d > 0) {
        beli += d;
        totalBuyByName[k] = (totalBuyByName[k] || 0) + d;
      } else {
        jual += d;
        if (d < 0) totalSellByName[k] = (totalSellByName[k] || 0) + d;
      }
      if (d !== 0) lastNonZeroDeltaByName[k] = d;
      if (i === satu.length - 1) {
        latestDeltaByName[k] = d;
      }
    });
    arus.push({
      label: `${String(satu[i - 1].date || '').slice(5)}→${String(satu[i].date || '').slice(5)}`,
      beli,
      jual,
      net: beli + jual,
    });
  }

  const netBase = arus.reduce((acc, a) => acc + a.net, 0);

  // 2. Sinkronkan dengan transaksi Laporan IDX resmi terbaru di data.changes
  const idxChanges = (data?.changes || []).filter(
    (c) => String(c.ticker || '').toUpperCase() === tkr && (c.source === 'Laporan IDX' || c.pdfUrl)
  );
  const latestIdxByName = {};
  let idxNetDelta = 0;
  idxChanges.forEach((c) => {
    const norm = normalizeInvestorName(c.investor);
    const rawDelta = Math.abs(Number(c.deltaShares ?? c.magnitude ?? 0));
    if (!rawDelta) return;
    const signedDelta = String(c.direction || '').toUpperCase() === 'SELL' ? -rawDelta : rawDelta;
    // Ambil transaksi IDX terbaru per investor (data.changes diurutkan terbaru di depan)
    if (!latestIdxByName[norm]) {
      latestIdxByName[norm] = {
        delta: signedDelta,
        latestShares: c.latestShares != null ? Number(c.latestShares) : null,
        latestPct: c.latestPct != null ? Number(c.latestPct) : null,
        date: c.date || '',
      };
    }
    if (signedDelta > 0) totalBuyByName[norm] = (totalBuyByName[norm] || 0) + signedDelta;
    else totalSellByName[norm] = (totalSellByName[norm] || 0) + signedDelta;
    idxNetDelta += signedDelta;
  });

  if (idxChanges.length && idxNetDelta !== 0) {
    const idxBeli = idxNetDelta > 0 ? idxNetDelta : 0;
    const idxJual = idxNetDelta < 0 ? idxNetDelta : 0;
    arus.push({
      label: `IDX (${idxChanges[0]?.date || 'Terbaru'})`,
      beli: idxBeli,
      jual: idxJual,
      net: idxNetDelta,
    });
  }

  const net = netBase + idxNetDelta;
  const rows = insEdges.map((e) => {
    const norm = normalizeInvestorName(e.investor);
    const idxOverride = latestIdxByName[norm];
    const latestD = latestDeltaByName[norm] || 0;
    const ds = idxOverride
      ? idxOverride.delta
      : (e.delta_shares != null ? e.delta_shares : (latestD !== 0 ? latestD : (lastNonZeroDeltaByName[norm] || 0)));
    const aksi = ds > 0 ? 'Buy' : ds < 0 ? 'Sell' : 'Tetap';
    const warna = ds > 0 ? OI_COLORS.green : ds < 0 ? OI_COLORS.red : OI_COLORS.muted;
    const updatedShares = idxOverride?.latestShares != null ? idxOverride.latestShares : e.shares;
    const updatedPct = idxOverride?.latestPct != null ? idxOverride.latestPct : e.pct;
    return {
      e: { ...e, shares: updatedShares, pct: updatedPct, delta_shares: ds },
      aksi,
      warna,
      totalBuy: totalBuyByName[norm] || 0,
      totalSell: totalSellByName[norm] || 0,
    };
  });

  return {
    insEdges,
    rows,
    arus,
    net,
    combinedPct: rows.reduce((acc, r) => acc + (r.e.pct || 0), 0),
    firstDate: satu.length ? satu[0].date : prevDate.value,
  };
});

const filteredInsiderRows = computed(() => {
  if (insFilter.value === 'all') return issuerInsider.value.rows;
  if (insFilter.value === 'Buy') {
    return issuerInsider.value.rows
      .filter((r) => r.aksi === 'Buy' || r.totalBuy > 0)
      .map((r) => (r.aksi === 'Buy' ? r : { ...r, aksi: 'Buy', warna: OI_COLORS.green, e: { ...r.e, delta_shares: r.totalBuy } }));
  }
  if (insFilter.value === 'Sell') {
    return issuerInsider.value.rows
      .filter((r) => r.aksi === 'Sell' || r.totalSell < 0)
      .map((r) => (r.aksi === 'Sell' ? r : { ...r, aksi: 'Sell', warna: OI_COLORS.red, e: { ...r.e, delta_shares: r.totalSell } }));
  }
  return issuerInsider.value.rows.filter((r) => r.aksi === insFilter.value);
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
    <!-- Sub-tabbar: Peta Jaringan | Pemegang Saham | Institusi | Insider -->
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
                <th style="text-align: right;">Porsi</th>
                <th style="text-align: right;">Δ sejak {{ prevDate }}</th>
              </tr>
            </thead>
            <tbody>
              <tr
                v-for="(e, idx) in issuerEdges"
                :key="idx"
                style="cursor: pointer;"
                @click="e.from && setSelected(e.from)"
              >
                <td>
                  <b>{{ truncateText(e.investor, 42) }}</b>
                  <span v-if="e.controller" class="shBadge">
                    {{ e.controller === 'CONTROLLER' ? 'Pengendali' : 'Afiliasi' }}
                  </span>
                </td>
                <td>{{ e.classification || '—' }}</td>
                <td>{{ e.local_foreign === 'F' ? 'Asing' : e.local_foreign === 'L' ? 'Lokal' : '—' }}</td>
                <td class="num" style="text-align: right;">{{ fmtNum(e.shares) }}</td>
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

    <!-- Sub-tab 4: Insider per emiten -->
    <div v-if="activeSubTab === 'ins'" class="shPanel">
      <div v-if="!issuerInsider.insEdges.length" class="kosongGrafik">
        Tidak ada pemegang berstatus pengendali atau afiliasi pengendali pada berkas 1% untuk emiten {{ activeTicker }}.
      </div>
      <template v-else>
        <div class="ovStrip">
          <div class="ovKotak">
            <div class="k">Insider tercatat</div>
            <div class="v num">{{ fmtNum(issuerInsider.insEdges.length) }}</div>
            <div class="n">pengendali dan afiliasinya</div>
          </div>
          <div class="ovKotak">
            <div class="k">Porsi gabungan</div>
            <div class="v num">{{ fmtPct(issuerInsider.combinedPct) }}</div>
            <div class="n">dari saham terdisclose</div>
          </div>
          <div class="ovKotak">
            <div class="k">Net sejak {{ issuerInsider.firstDate }}</div>
            <div class="v num" :style="{ color: issuerInsider.net >= 0 ? OI_COLORS.green : OI_COLORS.red }">
              {{ issuerInsider.net >= 0 ? '+' : '' }}{{ fmtSharesShort(issuerInsider.net) }}
            </div>
            <div class="n">{{ issuerInsider.net >= 0 ? 'akumulasi bersih' : 'distribusi bersih' }}</div>
          </div>
          <div class="ovKotak">
            <div class="k">Posisi dibandingkan</div>
            <div class="v num">{{ fmtNum(issuerInsider.arus.length) }}</div>
            <div class="n">transisi antarberkas</div>
          </div>
        </div>

        <div v-if="arusSvg" class="ovChart">
          <div class="ovChartHead">
            Arus insider antarposisi
            <span>saham bertambah dan berkurang</span>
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
            v-for="opt in [['all', 'Semua'], ['Buy', 'Buy'], ['Sell', 'Sell']]"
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
                <th>Insider / Nama</th>
                <th>Status</th>
                <th style="text-align: right;">Saham</th>
                <th style="text-align: right;">Porsi</th>
                <th style="text-align: right;">Δ saham</th>
                <th style="text-align: right;">Aksi</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="(row, idx) in filteredInsiderRows" :key="idx">
                <td>
                  <b>{{ truncateText(row.e.investor, 42) }}</b>
                  <br />
                  <span class="shSub">
                    {{ row.e.classification || '—' }}
                    <template v-if="row.e.domicile"> · {{ row.e.domicile }}</template>
                  </span>
                </td>
                <td>{{ row.e.controller === 'CONTROLLER' ? 'Pengendali' : 'Afiliasi pengendali' }}</td>
                <td class="num" style="text-align: right;">{{ fmtNum(row.e.shares) }}</td>
                <td class="num" style="text-align: right; font-weight: 700;">{{ fmtPct(row.e.pct) }}</td>
                <td class="num" style="text-align: right;" :style="{ color: row.warna }">
                  {{ (row.e.delta_shares || 0) > 0 ? '+' : '' }}{{ fmtNum(row.e.delta_shares || 0) }}
                </td>
                <td style="text-align: right; font-weight: 700;" :style="{ color: row.warna }">
                  {{ row.aksi }}
                </td>
              </tr>
            </tbody>
          </table>
        </div>
        <div class="ovNote">
          Insider di sini adalah pemegang pada berkas 1% KSEI yang ditandai sebagai CONTROLLER atau AFFILIATE OF THE CONTROLLER. Buy dan Sell menunjukkan perubahan posisi antara {{ prevDate }} dan {{ latestDate }}.
        </div>
      </template>
    </div>
  </div>
</template>

