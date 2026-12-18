<script setup>
import { ref, computed, watch } from 'vue';
import { rawOwnershipData, historyOwnershipData, historyLoading } from '@/Composables/useOwnershipLogic';
import {
  OI_COLORS,
  fmtNum,
  fmtPct,
  fmtSharesShort,
  truncateText,
  normalizeInvestorName,
  parseDateSortable,
} from '@/Composables/useOwnershipV2Helpers';
import BidirectionalBar from './BidirectionalBar.vue';
import OwnershipDetailModal from './OwnershipDetailModal.vue';
import SnapshotRangePickerModal from '@/Components/SnapshotRangePickerModal.vue';
import KongloMovementPane from './KongloMovementPane.vue';

const viewMode = ref('K'); // 'K' (Per Konglomerasi) | 'S' (Ringkasan pasar)
const snapshots5 = computed(() => {
  return rawOwnershipData.value?.insiderData?.snapshots || historyOwnershipData.value?.insiderData?.snapshots || historyOwnershipData.value?.snapshots || [];
});

const selectedRange = ref('0>0');

watch(
  snapshots5,
  (sn) => {
    if (sn.length > 0) {
      selectedRange.value = `0>${sn.length - 1}`;
    } else {
      selectedRange.value = '0>0';
    }
  },
  { immediate: true }
);

const rangeOptions = computed(() => {
  const sn = snapshots5.value;
  const opts = [];
  for (let i = 0; i < sn.length; i++) {
    for (let j = i; j < sn.length; j++) {
      const label = i === j ? (sn[j].dateNow || sn[j].date || `Posisi ${j + 1}`) : `${sn[i].dateNow || sn[i].date} → ${sn[j].dateNow || sn[j].date}`;
      opts.push({ value: `${i}>${j}`, label });
    }
  }
  return opts;
});

const analysis = computed(() => {
  const semua = snapshots5.value;
  const parts = selectedRange.value.split('>').map(Number);
  const ia = parts[0] || 0;
  const ib = parts[1] ?? Math.max(0, semua.length - 1);
  const snaps = semua.slice(ia, ib + 1);

  const lintas = [];
  const runtun = {};
  const broker = {};
  const perPasangan = {};

  snaps.forEach((s) => {
    const tgl = s.dateNow || s.date || '—';
    Object.keys(s.issuers || {}).forEach((tkr) => {
      (s.issuers[tkr] || []).forEach((r) => {
        if (r.source === 'Laporan IDX' || r.pdfUrl) return;
        const key = `${tkr}|${normalizeInvestorName(r.investor)}`;
        if (r.pctPrev != null && r.pctNow != null && r.change) {
          if (r.pctPrev < 5 && r.pctNow >= 5) {
            lintas.push({
              arah: 'Masuk',
              tanggal: tgl,
              ticker: tkr,
              investor: r.investor,
              dari: r.pctPrev,
              ke: r.pctNow,
              saham: r.change,
              broker: r.broker,
            });
          } else if (r.pctPrev >= 5 && r.pctNow < 5) {
            lintas.push({
              arah: 'Keluar',
              tanggal: tgl,
              ticker: tkr,
              investor: r.investor,
              dari: r.pctPrev,
              ke: r.pctNow,
              saham: r.change,
              broker: r.broker,
            });
          }
        }
        if (!r.change) return;

        if (!runtun[key]) {
          runtun[key] = {
            ticker: tkr,
            investor: r.investor,
            naik: 0,
            turun: 0,
            net: 0,
            hari: 0,
            akhir: '',
            pct: r.pctNow,
            seri: [],
          };
        }
        const o = runtun[key];
        o.hari++;
        o.net += r.change;
        o.akhir = tgl;
        o.pct = r.pctNow;
        o.seri.push({ x: String(tgl).replace(/-\d{4}$/, ''), y: r.pctNow });
        if (r.change > 0) o.naik++;
        else o.turun++;

        if (r.broker) {
          if (!broker[r.broker]) broker[r.broker] = { net: 0, abs: 0, n: 0, emiten: new Set() };
          broker[r.broker].net += r.change;
          broker[r.broker].abs += Math.abs(r.change);
          broker[r.broker].n++;
          broker[r.broker].emiten.add(tkr);
        }

        const invKey = normalizeInvestorName(r.investor);
        if (!perPasangan[invKey]) perPasangan[invKey] = { n: 0, net: 0 };
        perPasangan[invKey].n++;
        perPasangan[invKey].net += r.change;
      });
    });
  });

  lintas.sort((a, b) =>
    parseDateSortable(b.tanggal).urut - parseDateSortable(a.tanggal).urut
    || a.ticker.localeCompare(b.ticker)
    || a.investor.localeCompare(b.investor)
  );

  const konsisten = Object.values(runtun)
    .filter((o) => o.hari >= 2 && (o.naik === 0 || o.turun === 0))
    .sort((a, b) => b.hari - a.hari || Math.abs(b.net) - Math.abs(a.net));

  const brokerArr = Object.keys(broker)
    .map((k) => ({
      broker: k,
      net: broker[k].net,
      abs: broker[k].abs,
      n: broker[k].n,
      emiten: broker[k].emiten.size,
    }))
    .sort((a, b) => b.abs - a.abs);

  const ch1 = {};
  const satuSeries = rawOwnershipData.value?.monthlyData?.satu || historyOwnershipData.value?.monthlyData?.satu || [];
  if (satuSeries.length >= 2) {
    const prevSnap = satuSeries[satuSeries.length - 2];
    const curSnap = satuSeries[satuSeries.length - 1];
    const mapByKey = {};
    Object.keys(prevSnap.issuers || {}).forEach((tkr) => {
      (prevSnap.issuers[tkr] || []).forEach((x) => {
        const k = `${tkr}|${normalizeInvestorName(x.investor)}`;
        if (!mapByKey[k]) mapByKey[k] = { nama: x.investor, prev: 0, now: 0 };
        mapByKey[k].prev += Number(x.shares) || 0;
      });
    });
    Object.keys(curSnap.issuers || {}).forEach((tkr) => {
      (curSnap.issuers[tkr] || []).forEach((x) => {
        const k = `${tkr}|${normalizeInvestorName(x.investor)}`;
        if (!mapByKey[k]) mapByKey[k] = { nama: x.investor, prev: 0, now: 0 };
        mapByKey[k].now += Number(x.shares) || 0;
      });
    });
    Object.values(mapByKey).forEach((row) => {
      const delta = row.now - row.prev;
      if (!delta) return;
      const invK = normalizeInvestorName(row.nama);
      if (!ch1[invK]) ch1[invK] = { net: 0, n: 0, nama: row.nama };
      ch1[invK].net += delta;
      ch1[invK].n++;
    });
  }

  const silang = [];
  Object.keys(perPasangan).forEach((k) => {
    const b = ch1[k];
    if (!b) return;
    const a = perPasangan[k];
    silang.push({
      nama: b.nama,
      net5: a.net,
      n5: a.n,
      net1: b.net,
      n1: b.n,
      sama: (a.net >= 0) === (b.net >= 0),
    });
  });
  silang.sort((x, y) => Number(y.sama) - Number(x.sama) || Math.abs(y.net5) - Math.abs(x.net5));

  const masuk = lintas.filter((x) => x.arah === 'Masuk').length;
  const keluar = lintas.length - masuk;

  return {
    lintas,
    masuk,
    keluar,
    konsisten,
    akumulasiCount: konsisten.filter((o) => o.turun === 0).length,
    distribusiCount: konsisten.filter((o) => o.naik === 0).length,
    brokerArr,
    silang,
    silangSamaCount: silang.filter((s) => s.sama).length,
    snapsCount: snaps.length,
  };
});

const brokerBarItems = computed(() => {
  return analysis.value.brokerArr.map((b) => ({
    label: b.broker.replace(/^PT\.?\s+/i, ''),
    sub: `${b.emiten} emiten · ${b.n} baris`,
    value: b.net,
    teks: fmtSharesShort(b.net),
    info: `Pergerakan kotor ${fmtSharesShort(b.abs)}`,
  }));
});

const activeKonsRow = ref(null);

const konsChartSvg = computed(() => {
  const row = activeKonsRow.value;
  const pts = row?.seri || [];
  if (!pts.length) return null;
  const W = 540, H = 180, left = 44, right = 18, top = 16, bottom = 30;
  const pw = W - left - right;
  const ph = H - top - bottom;
  const ys = pts.map((p) => Number(p.y) || 0);
  let mn = Math.min(...ys);
  let mx = Math.max(...ys);
  if (mn === mx) {
    mn = Math.max(0, mn - 1);
    mx += 1;
  } else {
    const pad = (mx - mn) * 0.15;
    mn = Math.max(0, mn - pad);
    mx += pad;
  }
  const X = (i) => (pts.length === 1 ? left + pw / 2 : left + (i / (pts.length - 1)) * pw);
  const Y = (v) => top + ph - ((v - mn) / (mx - mn || 1)) * ph;
  const color = row.turun === 0 ? OI_COLORS.green : OI_COLORS.red;

  const grid = [0, 1, 2, 3].map((g) => {
    const val = mn + ((mx - mn) * g) / 3;
    return { y: Y(val), label: `${val.toFixed(2)}%` };
  });
  const coords = pts.map((p, i) => ({
    x: X(i),
    y: Y(Number(p.y) || 0),
    label: p.x,
    val: Number(p.y) || 0,
  }));
  const linePath = coords.map((c, i) => `${i === 0 ? 'M' : 'L'}${c.x.toFixed(1)},${c.y.toFixed(1)}`).join(' ');
  const areaPath = coords.length > 1
    ? `${linePath} L${coords[coords.length - 1].x.toFixed(1)},${(top + ph).toFixed(1)} L${coords[0].x.toFixed(1)},${(top + ph).toFixed(1)} Z`
    : '';
  return { W, H, left, right, top, ph, color, grid, coords, linePath, areaPath };
});
</script>

<template>
  <div class="p-4">
    <div
      v-if="!snapshots5.length && historyLoading"
      class="kosongGrafik"
      style="padding: 36px 18px; color: var(--amber);"
    >
      ⏳ Memuat riwayat posisi harian KSEI ≥5%…
    </div>
    <template v-else>
      <div class="kmBar">
        <div class="lbSeg">
          <button type="button" :class="{ on: viewMode === 'K' }" @click="viewMode = 'K'">Per Konglomerasi</button>
          <button type="button" :class="{ on: viewMode === 'S' }" @click="viewMode = 'S'">Ringkasan pasar</button>
        </div>
      </div>

      <KongloMovementPane v-if="viewMode === 'K'" mode="5pct" />

      <template v-else>
    <!-- Rentang Posisi -->
    <div v-if="snapshots5.length" class="ovBar" style="border-top: none; padding-top: 0;">
      <span class="inLbl">Rentang posisi</span>
      <SnapshotRangePickerModal
        v-model="selectedRange"
        :dates="snapshots5.map((s, idx) => s.dateNow || s.date || `Posisi ${idx + 1}`)"
        mode="daily"
      />
      <span class="ovHasil">{{ snapshots5.length }} posisi harian tersedia</span>
    </div>

    <!-- Bilah Ringkasan 5 Kotak -->
    <div class="ovStrip">
      <div class="ovKotak">
        <div class="k">Lintas ambang 5%</div>
        <div class="v num" :style="{ color: OI_COLORS.amber }">{{ fmtNum(analysis.lintas.length) }}</div>
        <div class="n">{{ analysis.masuk }} masuk · {{ analysis.keluar }} keluar</div>
      </div>
      <div class="ovKotak">
        <div class="k">Akumulasi konsisten</div>
        <div class="v num" :style="{ color: OI_COLORS.green }">{{ fmtNum(analysis.akumulasiCount) }}</div>
        <div class="n">naik tanpa sekali pun turun</div>
      </div>
      <div class="ovKotak">
        <div class="k">Distribusi konsisten</div>
        <div class="v num" :style="{ color: OI_COLORS.red }">{{ fmtNum(analysis.distribusiCount) }}</div>
        <div class="n">turun tanpa sekali pun naik</div>
      </div>
      <div class="ovKotak">
        <div class="k">Rekening efek aktif</div>
        <div class="v num" :style="{ color: OI_COLORS.blue }">{{ fmtNum(analysis.brokerArr.length) }}</div>
        <div class="n">memuat pergerakan</div>
      </div>
      <div class="ovKotak">
        <div class="k">Terkonfirmasi berkas 1%</div>
        <div class="v num">{{ fmtNum(analysis.silangSamaCount) }}</div>
        <div class="n">arah sama di dua berkas</div>
      </div>
    </div>

    <!-- Grafik Rekening Efek -->
    <div class="ovChart">
      <div class="ovChartHead">
        Net pergerakan per rekening efek
        <span>12 teratas menurut besaran</span>
      </div>
      <BidirectionalBar :items="brokerBarItems" :limit="10" :limit-options="[10, 25]" :allow-name-sort="true" />
    </div>

    <!-- Tabel 1: Lintas Ambang 5% -->
    <div class="ovChartHead" style="margin-top: 16px;">
      Lintas ambang 5%
      <span>kepemilikan yang melewati batas wajib lapor</span>
    </div>
    <div v-if="!analysis.lintas.length" class="kosongGrafik">
      {{ analysis.snapsCount <= 1 ? 'Rentang hanya memuat satu posisi; belum ada pergerakan lintas ambang yang dapat dibandingkan.' : 'Belum ada pemegang pada rentang posisi ini yang melintas batas 5%.' }}
    </div>
    <div v-else class="tableWrap">
      <table class="tbl">
        <thead>
          <tr>
            <th>Posisi</th>
            <th>Emiten</th>
            <th>Pemegang saham</th>
            <th>Arah</th>
            <th style="text-align: right;">Dari → ke</th>
            <th style="text-align: right;">Saham</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="(x, i) in analysis.lintas" :key="i">
            <td>{{ x.tanggal }}</td>
            <td><b>{{ x.ticker }}</b></td>
            <td :title="x.investor">{{ truncateText(x.investor, 36) }}</td>
            <td style="font-weight: 700;" :style="{ color: x.arah === 'Masuk' ? OI_COLORS.green : OI_COLORS.red }">
              {{ x.arah }}
            </td>
            <td class="num" style="text-align: right;">{{ fmtPct(x.dari) }} → <b>{{ fmtPct(x.ke) }}</b></td>
            <td class="num" style="text-align: right;" :style="{ color: x.arah === 'Masuk' ? OI_COLORS.green : OI_COLORS.red }">
              {{ fmtSharesShort(x.saham) }}
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <!-- Tabel 2: Konsistensi Arah -->
    <div class="ovChartHead" style="margin-top: 16px;">
      Konsistensi arah
      <span>bergerak searah pada beberapa posisi berturut tanpa berbalik</span>
    </div>
    <div v-if="!analysis.konsisten.length" class="kosongGrafik">
      Belum ada pemegang yang bergerak searah pada ≥2 posisi harian berturut-turut.
    </div>
    <div v-else class="tableWrap">
      <table class="tbl">
        <thead>
          <tr>
            <th>Emiten</th>
            <th>Pemegang saham</th>
            <th style="text-align: right;">Posisi bergerak</th>
            <th>Arah</th>
            <th style="text-align: right;">Net saham</th>
            <th style="text-align: right;">Porsi kini</th>
          </tr>
        </thead>
        <tbody>
          <tr
            v-for="(o, i) in analysis.konsisten.slice(0, 30)"
            :key="i"
            class="in5Row"
            @click="activeKonsRow = o"
          >
            <td><b>{{ o.ticker }}</b></td>
            <td :title="o.investor">{{ truncateText(o.investor, 36) }}</td>
            <td class="num" style="text-align: right; font-weight: 700;">{{ o.hari }}</td>
            <td style="font-weight: 700;" :style="{ color: o.turun === 0 ? OI_COLORS.green : OI_COLORS.red }">
              {{ o.turun === 0 ? 'Akumulasi' : 'Distribusi' }}
            </td>
            <td class="num" style="text-align: right;" :style="{ color: o.turun === 0 ? OI_COLORS.green : OI_COLORS.red }">
              {{ fmtSharesShort(o.net) }}
            </td>
            <td class="num" style="text-align: right;">{{ fmtPct(o.pct) }}</td>
          </tr>
        </tbody>
      </table>
    </div>

    <!-- Tabel 3: Konfirmasi Silang Dua Berkas -->
    <div class="ovChartHead" style="margin-top: 16px;">
      Konfirmasi silang dua berkas
      <span>pemegang yang bergerak di berkas 5% harian dan berkas 1% bulanan</span>
    </div>
    <div v-if="!analysis.silang.length" class="kosongGrafik">
      Belum ada irisan pemegang yang bergerak di kedua berkas pada periode ini.
    </div>
    <div v-else class="tableWrap">
      <table class="tbl">
        <thead>
          <tr>
            <th>Pemegang saham</th>
            <th style="text-align: right;">Net di 5%</th>
            <th style="text-align: right;">Net di 1%</th>
            <th>Status</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="(s, i) in analysis.silang.slice(0, 25)" :key="i">
            <td :title="s.nama"><b>{{ truncateText(s.nama, 40) }}</b></td>
            <td class="num" style="text-align: right;" :style="{ color: s.net5 >= 0 ? OI_COLORS.green : OI_COLORS.red }">
              {{ fmtSharesShort(s.net5) }} <span class="shSub">· {{ s.n5 }} baris</span>
            </td>
            <td class="num" style="text-align: right;" :style="{ color: s.net1 >= 0 ? OI_COLORS.green : OI_COLORS.red }">
              {{ fmtSharesShort(s.net1) }} <span class="shSub">· {{ s.n1 }} baris</span>
            </td>
            <td>
              <span class="ovTag" :class="s.sama ? 't-INCREASE' : 't-EXIT'">
                {{ s.sama ? 'Searah' : 'Berlawanan' }}
              </span>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <div class="ovNote">
      Berkas 5% memuat {{ analysis.snapsCount }} posisi harian. Konfirmasi silang mencocokkan nama pemegang setelah dibakukan di berkas 5% harian dan 1% bulanan.
    </div>

    <!-- Modal Rincian Konsistensi -->
    <OwnershipDetailModal
      :open="!!activeKonsRow"
      :title="activeKonsRow ? `${activeKonsRow.ticker} · ${truncateText(activeKonsRow.investor, 36)}` : ''"
      :badge="activeKonsRow ? (activeKonsRow.turun === 0 ? 'Akumulasi' : 'Distribusi') : ''"
      :badge-class="activeKonsRow ? (activeKonsRow.turun === 0 ? 't-INCREASE' : 't-DECREASE') : ''"
      @close="activeKonsRow = null"
    >
      <template v-if="activeKonsRow">
        <div class="ovModalGrid">
          <div class="ovRinci"><div class="k">Posisi bergerak</div><div class="v">{{ activeKonsRow.hari }}</div></div>
          <div class="ovRinci"><div class="k">Net saham</div><div class="v">{{ fmtSharesShort(activeKonsRow.net) }}</div></div>
          <div class="ovRinci"><div class="k">Porsi terakhir</div><div class="v">{{ fmtPct(activeKonsRow.pct) }}</div></div>
          <div class="ovRinci"><div class="k">Posisi terakhir</div><div class="v">{{ activeKonsRow.akhir }}</div></div>
        </div>
        <div v-if="konsChartSvg" class="ovChart" style="margin-bottom: 4px;">
          <div class="ovChartHead">
            Porsi Antarposisi
            <span>{{ activeKonsRow.seri.length }} titik</span>
          </div>
          <svg :viewBox="`0 0 ${konsChartSvg.W} ${konsChartSvg.H}`" style="width: 100%; height: auto; display: block;">
            <g v-for="(g, gi) in konsChartSvg.grid" :key="gi">
              <line
                :x1="konsChartSvg.left"
                :x2="konsChartSvg.W - konsChartSvg.right"
                :y1="g.y"
                :y2="g.y"
                stroke="rgba(255,255,255,0.07)"
                stroke-dasharray="2 3"
              />
              <text
                :x="konsChartSvg.left - 6"
                :y="g.y + 3"
                text-anchor="end"
                fill="#7d8f86"
                font-size="9.5"
                class="num"
              >{{ g.label }}</text>
            </g>
            <path v-if="konsChartSvg.areaPath" :d="konsChartSvg.areaPath" :fill="konsChartSvg.color" fill-opacity="0.12" />
            <path :d="konsChartSvg.linePath" fill="none" :stroke="konsChartSvg.color" stroke-width="2.2" />
            <g v-for="(c, ci) in konsChartSvg.coords" :key="ci">
              <circle :cx="c.x" :cy="c.y" r="3.5" :fill="konsChartSvg.color" stroke="var(--card, #070E0B)" stroke-width="1.5">
                <title>{{ c.label }}: {{ fmtPct(c.val) }}</title>
              </circle>
              <text
                v-if="konsChartSvg.coords.length <= 12 || ci === 0 || ci === konsChartSvg.coords.length - 1 || ci % Math.ceil(konsChartSvg.coords.length / 8) === 0"
                :x="c.x"
                :y="c.y - 8"
                :text-anchor="ci === 0 ? 'start' : ci === konsChartSvg.coords.length - 1 ? 'end' : 'middle'"
                fill="var(--ink, #e2e8f0)"
                font-size="9"
                font-weight="600"
                class="num"
              >{{ fmtPct(c.val) }}</text>
              <text
                v-if="konsChartSvg.coords.length <= 12 || ci === 0 || ci === konsChartSvg.coords.length - 1 || ci % Math.ceil(konsChartSvg.coords.length / 8) === 0"
                :x="c.x"
                :y="konsChartSvg.H - 8"
                :text-anchor="ci === 0 ? 'start' : ci === konsChartSvg.coords.length - 1 ? 'end' : 'middle'"
                fill="#7d8f86"
                font-size="8.5"
                class="num"
              >{{ c.label }}</text>
            </g>
          </svg>
        </div>
      </template>
    </OwnershipDetailModal>
      </template>
    </template>
  </div>
</template>

<style scoped>
.kmBar { margin-bottom: 12px; }
</style>

