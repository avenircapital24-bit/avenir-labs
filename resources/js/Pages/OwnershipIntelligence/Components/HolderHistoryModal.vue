<script setup>
import { ref, computed, watch } from 'vue';
import OwnershipDetailModal from './OwnershipDetailModal.vue';
import { rawOwnershipData, historyOwnershipData } from '@/Composables/useOwnershipLogic';
import { OI_COLORS, fmtNum, fmtPct, fmtSharesShort, normalizeInvestorName, parseDateSortable } from '@/Composables/useOwnershipV2Helpers';

const props = defineProps({
  open: { type: Boolean, default: false },
  ticker: { type: String, default: '' },
  investorName: { type: String, default: '' },
  verifiedRole: { type: String, default: '' },
});

const emit = defineEmits(['close']);
const unitMode = ref('pct'); // 'pct' | 'shares'

watch(() => props.open, (v) => {
  if (v) unitMode.value = 'pct';
});

const historyPoints = computed(() => {
  const tkr = String(props.ticker || '').toUpperCase();
  const targetNorm = normalizeInvestorName(props.investorName);
  if (!tkr || !targetNorm) return [];

  const data = rawOwnershipData.value || {};
  const satu = data.monthlyData?.satu || historyOwnershipData.value?.monthlyData?.satu || [];

  const points = satu.map((s) => {
    const rows = ((s.issuers || {})[tkr] || []).filter(
      (x) => normalizeInvestorName(x.investor) === targetNorm
    );
    const shares = rows.length ? rows.reduce((a, b) => a + (Number(b.shares) || 0), 0) : null;
    const pct = rows.length ? rows.reduce((a, b) => a + (Number(b.pct) || 0), 0) : null;
    return {
      date: String(s.date || ''),
      shares,
      pct,
      observed: rows.length > 0,
      source: rows.length > 0 ? 'KSEI ≥1%' : 'Tidak masuk cakupan ≥1%',
    };
  });

  // Gabungkan observasi resmi Laporan IDX (termasuk kepemilikan manajemen <1%)
  const idxChanges = (data.changes || []).filter(
    (c) => String(c.ticker || '').toUpperCase() === tkr
      && (c.source === 'Laporan IDX' || c.pdfUrl)
      && normalizeInvestorName(c.investor) === targetNorm
  );
  idxChanges.forEach((c) => {
    const parsed = parseDateSortable(c.date || '');
    const isoDate = parsed.urut
      ? `${String(parsed.urut).slice(0, 4)}-${String(parsed.urut).slice(4, 6)}-${String(parsed.urut).slice(6, 8)}`
      : String(c.date || '');
    if (!isoDate) return;
    const sh = c.latestShares != null ? Number(c.latestShares) : null;
    const pc = c.latestPct != null ? Number(c.latestPct) : null;
    const obs = sh != null || pc != null;
    const idx = points.findIndex((p) => p.date === isoDate);
    if (idx < 0) {
      points.push({
        date: isoDate,
        shares: sh,
        pct: pc,
        observed: obs,
        source: 'Laporan IDX',
      });
    } else if (!points[idx].observed && obs) {
      points[idx] = { date: isoDate, shares: sh, pct: pc, observed: true, source: 'Laporan IDX' };
    }
  });

  return points.sort((a, b) => String(a.date).localeCompare(String(b.date)));
});

const summary = computed(() => {
  const pts = historyPoints.value;
  const obs = pts.filter((x) => x.observed);
  const firstObs = obs[0] || null;
  const lastObs = obs[obs.length - 1] || null;
  const deltaPct = firstObs && lastObs && obs.length >= 2 && firstObs.pct != null && lastObs.pct != null
    ? lastObs.pct - firstObs.pct
    : null;
  const duration = pts.length ? `${pts[0].date} s.d. ${pts[pts.length - 1].date}` : '—';
  return {
    totalCount: pts.length,
    observedCount: obs.length,
    firstObs,
    lastObs,
    deltaPct,
    duration,
  };
});

const chartSvg = computed(() => {
  const pts = historyPoints.value;
  const key = unitMode.value;
  const valid = pts.map((p) => p[key]).filter((v) => v != null && Number.isFinite(v));
  if (!valid.length) return null;

  const W = 790, H = 240, L = 68, R = 24, T = 22, B = 44;
  const pw = W - L - R;
  const ph = H - T - B;
  let maks = Math.max(...valid);
  if (maks <= 0) maks = 1;
  maks *= 1.12;

  const X = (i) => L + (pts.length === 1 ? pw / 2 : (i * pw) / (pts.length - 1));
  const Y = (v) => T + ph - (v / maks) * ph;

  const grid = [0, 1, 2, 3, 4].map((j) => {
    const yy = T + (ph * j) / 4;
    const vv = maks * (1 - j / 4);
    return {
      y: yy,
      label: key === 'pct' ? `${vv.toFixed(1)}%` : fmtSharesShort(vv),
    };
  });

  // Hubungkan hanya segmen yang teramati berurutan (titik hilang memutus garis, bukan turun ke 0)
  const polylines = [];
  let curSeg = [];
  pts.forEach((p, i) => {
    const val = p[key];
    if (val == null || !Number.isFinite(val)) {
      if (curSeg.length > 1) polylines.push(curSeg.join(' '));
      curSeg = [];
    } else {
      curSeg.push(`${X(i).toFixed(1)},${Y(val).toFixed(1)}`);
    }
  });
  if (curSeg.length > 1) polylines.push(curSeg.join(' '));

  const dots = pts.map((p, i) => {
    const val = p[key];
    const hasVal = val != null && Number.isFinite(val);
    return {
      x: X(i),
      y: hasVal ? Y(val) : T + ph / 2,
      hasVal,
      dateShort: String(p.date).slice(5),
      title: hasVal
        ? `${p.date} · ${key === 'pct' ? fmtPct(val) : fmtNum(val)}`
        : `${p.date} · Tidak muncul dalam file ≥1%: bukan bukti kepemilikan nol`,
    };
  });

  const thresholdY = key === 'pct' ? Y(1) : null;
  const showThreshold = thresholdY != null && thresholdY >= T && thresholdY <= T + ph;

  return { W, H, L, R, T, ph, grid, polylines, dots, thresholdY, showThreshold };
});
</script>

<template>
  <OwnershipDetailModal
    :open="open"
    :title="`Riwayat Kepemilikan · ${ticker} · ${investorName}`"
    :badge="verifiedRole || ''"
    badge-class="t-NEW"
    @close="emit('close')"
  >
    <div class="ovModalGrid" style="margin-bottom: 14px;">
      <div class="ovModalCell">
        <div class="k">Emiten</div>
        <div class="v"><b>{{ ticker }}</b></div>
      </div>
      <div class="ovModalCell">
        <div class="k">Investor</div>
        <div class="v"><b>{{ investorName }}</b></div>
      </div>
      <div class="ovModalCell">
        <div class="k">Periode observasi</div>
        <div class="v">{{ summary.duration }}</div>
      </div>
      <div class="ovModalCell">
        <div class="k">Snapshot teramati</div>
        <div class="v num">{{ summary.observedCount }} / {{ summary.totalCount }}</div>
      </div>
      <div class="ovModalCell">
        <div class="k">Posisi pertama</div>
        <div class="v num">
          {{ summary.firstObs ? `${fmtNum(summary.firstObs.shares)} saham · ${fmtPct(summary.firstObs.pct)}` : '—' }}
        </div>
      </div>
      <div class="ovModalCell">
        <div class="k">Posisi terakhir</div>
        <div class="v num">
          {{ summary.lastObs ? `${fmtNum(summary.lastObs.shares)} saham · ${fmtPct(summary.lastObs.pct)}` : '—' }}
        </div>
      </div>
      <div class="ovModalCell">
        <div class="k">Perubahan porsi teramati</div>
        <div
          class="v num"
          :style="{
            color: summary.deltaPct == null ? OI_COLORS.muted : summary.deltaPct > 0 ? OI_COLORS.green : summary.deltaPct < 0 ? OI_COLORS.red : OI_COLORS.muted,
          }"
        >
          {{ summary.deltaPct == null ? '—' : `${summary.deltaPct > 0 ? '+' : ''}${summary.deltaPct.toFixed(2)} pp` }}
        </div>
      </div>
    </div>

    <div class="shFilter" style="margin: 4px 0 10px;">
      <button
        type="button"
        class="ovPil"
        :class="{ on: unitMode === 'pct' }"
        @click="unitMode = 'pct'"
      >
        Persentase (%)
      </button>
      <button
        type="button"
        class="ovPil"
        :class="{ on: unitMode === 'shares' }"
        @click="unitMode = 'shares'"
      >
        Jumlah saham
      </button>
    </div>

    <div class="ovChart" style="margin-bottom: 14px;">
      <div class="ovChartHead">
        Riwayat Kepemilikan
        <span>{{ unitMode === 'pct' ? 'Persentase (%)' : 'Jumlah saham' }}</span>
      </div>
      <div v-if="!chartSvg" class="kosongGrafik">
        Belum ada observasi posisi yang dapat digrafikkan.
      </div>
      <svg v-else :viewBox="`0 0 ${chartSvg.W} ${chartSvg.H}`" width="100%" :height="chartSvg.H" role="img" aria-label="Grafik kepemilikan historis">
        <g v-for="(g, gi) in chartSvg.grid" :key="gi">
          <line :x1="chartSvg.L" :y1="g.y" :x2="chartSvg.W - chartSvg.R" :y2="g.y" stroke="#24382D" stroke-width="1" />
          <text :x="chartSvg.L - 8" :y="g.y + 4" text-anchor="end" fill="#8DA79A" font-size="10">{{ g.label }}</text>
        </g>
        <g v-if="chartSvg.showThreshold">
          <line :x1="chartSvg.L" :y1="chartSvg.thresholdY" :x2="chartSvg.W - chartSvg.R" :y2="chartSvg.thresholdY" stroke="#E9B44C" stroke-width="1" stroke-dasharray="5 5" />
          <text :x="chartSvg.W - chartSvg.R - 6" :y="chartSvg.thresholdY - 7" text-anchor="end" font-size="9" fill="#E9B44C">Ambang 1%</text>
        </g>
        <polyline
          v-for="(pts, pi) in chartSvg.polylines"
          :key="`pl-${pi}`"
          :points="pts"
          fill="none"
          stroke="#35D68F"
          stroke-width="2.5"
        />
        <g v-for="(d, di) in chartSvg.dots" :key="`dt-${di}`">
          <circle v-if="d.hasVal" :cx="d.x" :cy="d.y" r="4" fill="#35D68F">
            <title>{{ d.title }}</title>
          </circle>
          <circle v-else :cx="d.x" :cy="d.y" r="3.5" fill="none" stroke="#E9B44C" stroke-dasharray="2 2">
            <title>{{ d.title }}</title>
          </circle>
          <text :x="d.x" :y="chartSvg.H - 18" text-anchor="middle" fill="#8DA79A" font-size="10">{{ d.dateShort }}</text>
        </g>
      </svg>
    </div>

    <div class="tableWrap">
      <table class="tbl">
        <thead>
          <tr>
            <th>Posisi</th>
            <th style="text-align: right;">Jumlah saham</th>
            <th style="text-align: right;">Porsi</th>
            <th>Status sumber</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="(pt, idx) in historyPoints" :key="idx">
            <td>{{ pt.date }}</td>
            <td class="num" style="text-align: right;">{{ pt.shares != null ? fmtNum(pt.shares) : '—' }}</td>
            <td class="num" style="text-align: right; font-weight: 700;">{{ pt.pct != null ? fmtPct(pt.pct) : '—' }}</td>
            <td :style="{ color: pt.observed ? OI_COLORS.green : OI_COLORS.muted }">{{ pt.source }}</td>
          </tr>
        </tbody>
      </table>
    </div>

    <div class="ovNote" style="margin-top: 12px;">
      Sumber grafik: snapshot bulanan KSEI ≥1% &amp; pelaporan resmi IDX. Tidak muncul pada suatu tanggal tidak otomatis berarti nol atau telah menjual. Selisih posisi tidak otomatis transaksi beli/jual; periksa corporate action dan laporan perubahan kepemilikan resmi.
    </div>
  </OwnershipDetailModal>
</template>
