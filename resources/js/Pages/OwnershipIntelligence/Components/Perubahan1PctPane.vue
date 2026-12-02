<script setup>
import { ref, computed, watch } from 'vue';
import { rawOwnershipData, historyOwnershipData } from '@/Composables/useOwnershipLogic';
import {
  OI_COLORS,
  fmtNum,
  fmtPct,
  fmtDeltaPp,
  fmtSharesShort,
  truncateText,
  normalizeInvestorName,
  computeNakamoto50,
  getControlLabel,
} from '@/Composables/useOwnershipV2Helpers';
import BidirectionalBar from './BidirectionalBar.vue';
import OwnershipDetailModal from './OwnershipDetailModal.vue';
import SnapshotRangePickerModal from '@/Components/SnapshotRangePickerModal.vue';
import KongloMovementPane from './KongloMovementPane.vue';

const viewMode = ref('K'); // 'K' (Per Konglomerasi) | 'S' (Ringkasan pasar)
const satuSeries = computed(() => rawOwnershipData.value?.monthlyData?.satu || historyOwnershipData.value?.monthlyData?.satu || []);

const selectedPair = ref('0>1');

watch(
  satuSeries,
  (s) => {
    if (s.length >= 2) {
      selectedPair.value = `${s.length - 2}>${s.length - 1}`;
    } else {
      selectedPair.value = '0>0';
    }
  },
  { immediate: true }
);

const periodOptions = computed(() => {
  const s = satuSeries.value;
  const opts = [];
  for (let i = 0; i < s.length; i++) {
    for (let j = i + 1; j < s.length; j++) {
      opts.push({ value: `${i}>${j}`, label: `${s[i].date} → ${s[j].date}` });
    }
  }
  return opts;
});

function summarizePositions(snapshot) {
  const out = {};
  if (!snapshot?.issuers) return out;
  Object.keys(snapshot.issuers).forEach((t) => {
    const pcts = (snapshot.issuers[t] || []).map((x) => Number(x.pct) || 0).sort((a, b) => b - a);
    out[t] = {
      top1: pcts[0] || 0,
      nak: computeNakamoto50(pcts),
      n: pcts.length,
      cov: pcts.reduce((a, b) => a + b, 0),
      hhi: pcts.reduce((a, b) => a + b * b, 0),
    };
  });
  return out;
}

function computeChangesBetween(ia, ib) {
  const s = satuSeries.value;
  const A = s[ia];
  const B = s[ib];
  if (!A || !B) return [];
  const out = [];
  const tickers = new Set([...Object.keys(A.issuers || {}), ...Object.keys(B.issuers || {})]);

  tickers.forEach((t) => {
    const la = {};
    const ki = {};
    (A.issuers[t] || []).forEach((x) => {
      const k = normalizeInvestorName(x.investor);
      if (!la[k]) la[k] = { shares: 0, pct: 0, x };
      la[k].shares += x.shares || 0;
      la[k].pct += x.pct || 0;
    });
    (B.issuers[t] || []).forEach((x) => {
      const k = normalizeInvestorName(x.investor);
      if (!ki[k]) ki[k] = { shares: 0, pct: 0, x };
      ki[k].shares += x.shares || 0;
      ki[k].pct += x.pct || 0;
    });

    Object.keys(ki).forEach((k) => {
      const n = ki[k];
      const p = la[k];
      const ds = n.shares - (p ? p.shares : 0);
      const dp = n.pct - (p ? p.pct : 0);
      if (!ds) return;
      out.push({
        from: `I:${k}`,
        ticker: t,
        investor: n.x.investor,
        classification: n.x.cls || '',
        localForeign: n.x.lf || '',
        prevPct: p ? p.pct : null,
        latestPct: n.pct,
        deltaPct: dp,
        deltaShares: ds,
        direction: p ? (ds > 0 ? 'INCREASE' : 'DECREASE') : 'NEW',
      });
    });

    Object.keys(la).forEach((k) => {
      if (ki[k]) return;
      const p = la[k];
      out.push({
        from: `I:${k}`,
        ticker: t,
        investor: p.x.investor,
        classification: p.x.cls || '',
        localForeign: p.x.lf || '',
        prevPct: p.pct,
        latestPct: null,
        deltaPct: -p.pct,
        deltaShares: -p.shares,
        direction: 'EXIT',
      });
    });
  });

  return out;
}

const analysis = computed(() => {
  const data = rawOwnershipData.value;
  if (!data) return null;

  const sr = satuSeries.value;
  const parts = selectedPair.value.split('>').map(Number);
  const ia = parts[0] || 0;
  const ib = parts[1] || 0;

  const ch = sr.length >= 2 && ia !== ib ? computeChangesBetween(ia, ib) : (data.changes || []);
  const dari = sr.length >= 2 && ia !== ib ? sr[ia]?.date : (data.stats?.prevDate || '—');
  const ke = sr.length >= 2 && ia !== ib ? sr[ib]?.date : (data.stats?.latestDate || '—');

  // 1. Rotasi kelas investor & asal dana
  const kelas = {};
  const asal = { L: { net: 0, n: 0 }, F: { net: 0, n: 0 } };
  ch.forEach((c) => {
    const k = c.classification || 'Tanpa klasifikasi';
    if (!kelas[k]) kelas[k] = { net: 0, beli: 0, jual: 0, n: 0, emiten: new Set() };
    const ds = Number(c.deltaShares) || 0;
    kelas[k].net += ds;
    kelas[k].n++;
    kelas[k].emiten.add(c.ticker);
    if (ds > 0) kelas[k].beli += ds;
    else kelas[k].jual += ds;
    if (asal[c.localForeign]) {
      asal[c.localForeign].net += ds;
      asal[c.localForeign].n++;
    }
  });

  const rotasi = Object.keys(kelas)
    .map((k) => ({
      kelas: k,
      net: kelas[k].net,
      beli: kelas[k].beli,
      jual: kelas[k].jual,
      n: kelas[k].n,
      emiten: kelas[k].emiten.size,
    }))
    .sort((a, b) => Math.abs(b.net) - Math.abs(a.net));

  // 2. Pergeseran kendali & akumulasi senyap
  const entities = data.entities || {};
  const geser = [];
  const senyap = [];

  if (sr.length >= 2 && ia !== ib) {
    const lamaTop = summarizePositions(sr[ia]);
    const kiniTop = summarizePositions(sr[ib]);
    Object.keys(kiniTop).forEach((t) => {
      const a = kiniTop[t];
      const l = lamaTop[t];
      if (!l) return;
      const nm = entities[`E:${t}`]?.label || t;
      const d1 = a.top1 - l.top1;
      const lb = getControlLabel(l.top1, l.nak);
      const lk = getControlLabel(a.top1, a.nak);
      if (Math.abs(d1) >= 1 || lb !== lk) {
        geser.push({
          ticker: t,
          issuer: nm,
          dulu: l.top1,
          kini: a.top1,
          d: d1,
          labelDulu: lb,
          labelKini: lk,
          ganti: lb !== lk,
          holders: a.n,
          dHolders: a.n - l.n,
        });
      }
      const dCov = a.cov - l.cov;
      const dH = a.n - l.n;
      if (dCov >= 1 && dH <= 0) {
        senyap.push({
          ticker: t,
          issuer: nm,
          dCov,
          dH,
          cov: a.cov,
          holders: a.n,
          top1: a.top1,
          hhi: a.hhi,
          label: lk,
        });
      }
    });
    geser.sort((a, b) => Math.abs(b.d) - Math.abs(a.d));
    senyap.sort((a, b) => b.dCov - a.dCov);
  }

  // 3. Pemain lintas emiten (>= 3 emiten bergerak searah)
  const per = {};
  ch.forEach((c) => {
    const key = c.from || `I:${normalizeInvestorName(c.investor)}`;
    if (!per[key]) {
      per[key] = {
        nama: c.investor,
        naik: [],
        turun: [],
        cls: c.classification,
        lf: c.localForeign,
      };
    }
    const item = { ticker: c.ticker, d: c.deltaPct, ds: c.deltaShares, arah: c.direction };
    if ((c.deltaShares || 0) > 0) per[key].naik.push(item);
    else per[key].turun.push(item);
  });

  const lintas = [];
  Object.keys(per).forEach((k) => {
    const o = per[k];
    if (o.naik.length >= 3) {
      lintas.push({
        key: k,
        nama: o.nama,
        cls: o.cls,
        lf: o.lf,
        arah: 'Akumulasi',
        n: o.naik.length,
        pos: o.naik,
        poin: o.naik.reduce((a, b) => a + (b.d || 0), 0),
      });
    }
    if (o.turun.length >= 3) {
      lintas.push({
        key: k,
        nama: o.nama,
        cls: o.cls,
        lf: o.lf,
        arah: 'Distribusi',
        n: o.turun.length,
        pos: o.turun,
        poin: o.turun.reduce((a, b) => a + (b.d || 0), 0),
      });
    }
  });
  lintas.sort((a, b) => b.n - a.n || Math.abs(b.poin) - Math.abs(a.poin));

  return {
    dari,
    ke,
    rotasi,
    asal,
    geser,
    senyap,
    lintas,
    ch,
    gantiKendali: geser.filter((g) => g.ganti).length,
  };
});

const rotasiBarItems = computed(() => {
  const a = analysis.value;
  if (!a) return [];
  const total = a.rotasi.reduce((acc, r) => acc + Math.abs(r.net), 0) || 1;
  return a.rotasi.map((r) => ({
    label: r.kelas,
    sub: `${((Math.abs(r.net) / total) * 100).toFixed(1)}% arus · ${r.emiten} emiten · ${r.n} baris`,
    value: r.net,
    teks: fmtSharesShort(r.net),
    info: `Beli ${fmtSharesShort(r.beli)} · jual ${fmtSharesShort(r.jual)}`,
    meta: r,
  }));
});

// Modal State
const modalState = ref(null);

function openKelasModal(r) {
  const a = analysis.value;
  if (!a || !r) return;
  const per = {};
  a.ch.forEach((c) => {
    if ((c.classification || 'Tanpa klasifikasi') !== r.kelas) return;
    if (!per[c.ticker]) per[c.ticker] = { net: 0, n: 0 };
    per[c.ticker].net += c.deltaShares || 0;
    per[c.ticker].n++;
  });
  const items = Object.keys(per)
    .map((t) => ({
      label: t,
      value: per[t].net,
      teks: fmtSharesShort(per[t].net),
      sub: `${per[t].n} pemegang berubah`,
    }))
    .sort((x, y) => Math.abs(y.value) - Math.abs(x.value));

  modalState.value = {
    type: 'kelas',
    title: r.kelas,
    badge: r.net >= 0 ? 'Akumulasi' : 'Distribusi',
    badgeClass: r.net >= 0 ? 't-INCREASE' : 't-DECREASE',
    metrics: [
      { k: 'Net saham', v: fmtSharesShort(r.net) },
      { k: 'Dibeli', v: fmtSharesShort(r.beli) },
      { k: 'Dijual', v: fmtSharesShort(r.jual) },
      { k: 'Emiten tersentuh', v: fmtNum(r.emiten) },
      { k: 'Baris berubah', v: fmtNum(r.n) },
    ],
    chartTitle: 'Sebaran per emiten',
    chartSub: 'net saham kelas ini',
    items,
  };
}

function openLintasModal(l) {
  const items = [...l.pos]
    .sort((x, y) => Math.abs(y.d) - Math.abs(x.d))
    .map((p) => ({ label: p.ticker, value: p.d || 0, teks: fmtDeltaPp(p.d) }));

  modalState.value = {
    type: 'lintas',
    title: truncateText(l.nama, 40),
    badge: l.arah,
    badgeClass: l.arah === 'Akumulasi' ? 't-INCREASE' : 't-DECREASE',
    metrics: [
      { k: 'Klasifikasi', v: l.cls || '—' },
      { k: 'Asal', v: l.lf === 'F' ? 'Asing' : 'Lokal' },
      { k: 'Jumlah emiten', v: fmtNum(l.n) },
      { k: 'Total poin', v: fmtDeltaPp(l.poin) },
    ],
    chartTitle: 'Perubahan porsi per emiten',
    chartSub: `poin persentase · ${items.length} emiten`,
    items,
  };
}

function openTickerModal(jenis, r) {
  const a = analysis.value;
  if (!a || !r) return;
  const ch = a.ch
    .filter((c) => c.ticker === r.ticker)
    .sort((x, y) => Math.abs(y.deltaPct || 0) - Math.abs(x.deltaPct || 0));

  const items = ch.slice(0, 12).map((c) => ({
    label: truncateText(c.investor, 22),
    sub: c.direction,
    value: c.deltaPct || 0,
    teks: fmtDeltaPp(c.deltaPct),
  }));

  modalState.value = {
    type: jenis,
    title: `${r.ticker} · ${truncateText(r.issuer, 36)}`,
    badge: '',
    badgeClass: '',
    metrics:
      jenis === 'geser'
        ? [
            { k: 'Pemegang terbesar', v: `${fmtPct(r.dulu)} → ${fmtPct(r.kini)}` },
            { k: 'Pergeseran', v: fmtDeltaPp(r.d) },
            { k: 'Struktur kendali', v: `${r.labelDulu} → ${r.labelKini}` },
            { k: 'Jumlah pemegang', v: `${r.holders}` },
          ]
        : [
            { k: 'Cakupan', v: fmtPct(r.cov) },
            { k: 'Δ cakupan', v: fmtDeltaPp(r.dCov) },
            { k: 'Herfindahl', v: fmtNum(Math.round(r.hhi)) },
            { k: 'Jumlah pemegang', v: `${r.holders} (${r.dH > 0 ? '+' : ''}${r.dH})` },
          ],
    chartTitle: 'Siapa yang bergerak',
    chartSub: `${ch.length} pemegang berubah`,
    items,
  };
}
</script>

<template>
  <div>
    <!-- Segmen Per Konglomerasi (default) | Ringkasan pasar -->
    <div class="kmBar">
      <div class="lbSeg">
        <button type="button" :class="{ on: viewMode === 'K' }" @click="viewMode = 'K'">Per Konglomerasi</button>
        <button type="button" :class="{ on: viewMode === 'S' }" @click="viewMode = 'S'">Ringkasan pasar</button>
      </div>
    </div>

    <KongloMovementPane v-if="viewMode === 'K'" mode="1pct" />

    <div v-else-if="analysis">
    <!-- Pemilih Periode -->
    <div v-if="satuSeries.length >= 2" class="ovBar" style="border-top: none; padding-top: 0;">
      <span class="inLbl">Periode pembanding</span>
      <SnapshotRangePickerModal
        v-model="selectedPair"
        :dates="satuSeries.map((s) => s.date)"
        mode="monthly"
      />
      <span class="ovHasil">{{ satuSeries.length }} posisi berkas 1% tersedia</span>
    </div>

    <!-- Bilah Ringkasan 5 Kotak -->
    <div class="ovStrip">
      <div class="ovKotak">
        <div class="k">Emiten bergeser kendali</div>
        <div class="v num" :style="{ color: OI_COLORS.amber }">{{ fmtNum(analysis.gantiKendali) }}</div>
        <div class="n">label struktur kendalinya berubah</div>
      </div>
      <div class="ovKotak">
        <div class="k">Konsentrasi menguat</div>
        <div class="v num" :style="{ color: OI_COLORS.green }">{{ fmtNum(analysis.senyap.length) }}</div>
        <div class="n">porsi naik, pemegang tidak bertambah</div>
      </div>
      <div class="ovKotak">
        <div class="k">Pemain lintas emiten</div>
        <div class="v num" :style="{ color: OI_COLORS.blue }">{{ fmtNum(analysis.lintas.length) }}</div>
        <div class="n">bergerak searah di ≥3 emiten</div>
      </div>
      <div class="ovKotak">
        <div class="k">Net asing</div>
        <div class="v num" :style="{ color: analysis.asal.F.net >= 0 ? OI_COLORS.green : OI_COLORS.red }">
          {{ fmtSharesShort(analysis.asal.F.net) }}
        </div>
        <div class="n">{{ fmtNum(analysis.asal.F.n) }} baris berubah</div>
      </div>
      <div class="ovKotak">
        <div class="k">Net lokal</div>
        <div class="v num" :style="{ color: analysis.asal.L.net >= 0 ? OI_COLORS.green : OI_COLORS.red }">
          {{ fmtSharesShort(analysis.asal.L.net) }}
        </div>
        <div class="n">{{ fmtNum(analysis.asal.L.n) }} baris berubah</div>
      </div>
    </div>

    <!-- Grafik Rotasi Kelas Investor -->
    <div class="ovChart">
      <div class="ovChartHead">
        Rotasi kelas investor
        <span>net saham {{ analysis.dari }} → {{ analysis.ke }}</span>
      </div>
      <BidirectionalBar
        :items="rotasiBarItems"
        :limit="12"
        :clickable="true"
        @select="(item) => openKelasModal(item.meta)"
      />
    </div>

    <!-- Tabel 1: Pergeseran Kendali -->
    <template v-if="analysis.geser.length">
      <div class="ovChartHead" style="margin-top: 16px;">
        Pergeseran kendali
        <span>{{ analysis.geser.length }} emiten bergerak ≥1%</span>
      </div>
      <div class="tableWrap">
        <table class="tbl">
          <thead>
            <tr>
              <th>Emiten</th>
              <th style="text-align: right;">Pemegang terbesar</th>
              <th style="text-align: right;">Δ</th>
              <th>Struktur kendali</th>
              <th style="text-align: right;">Pemegang</th>
            </tr>
          </thead>
          <tbody>
            <tr
              v-for="(g, i) in analysis.geser.slice(0, 40)"
              :key="i"
              class="inRow"
              data-t="geser"
              @click="openTickerModal('geser', g)"
            >
              <td>
                <b>{{ g.ticker }}</b><br />
                <span class="shSub">{{ truncateText(g.issuer, 32) }}</span>
              </td>
              <td class="num" style="text-align: right;">{{ fmtPct(g.dulu) }} → <b>{{ fmtPct(g.kini) }}</b></td>
              <td class="num" style="text-align: right; font-weight: 700;" :style="{ color: g.d > 0 ? OI_COLORS.green : OI_COLORS.red }">
                {{ fmtDeltaPp(g.d) }}
              </td>
              <td>
                <span v-if="g.ganti" class="ovTag t-NEW">{{ g.labelDulu }} → {{ g.labelKini }}</span>
                <template v-else>{{ g.labelKini }}</template>
              </td>
              <td class="num" style="text-align: right;">
                {{ g.holders }}
                <span v-if="g.dHolders" :style="{ color: g.dHolders > 0 ? OI_COLORS.green : OI_COLORS.red }">
                  ({{ g.dHolders > 0 ? '+' : '' }}{{ g.dHolders }})
                </span>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </template>

    <!-- Tabel 2: Akumulasi Senyap -->
    <template v-if="analysis.senyap.length">
      <div class="ovChartHead" style="margin-top: 16px;">
        Akumulasi senyap
        <span>porsi terdisclose naik sementara jumlah pemegang tetap atau menyusut</span>
      </div>
      <div class="tableWrap">
        <table class="tbl">
          <thead>
            <tr>
              <th>Emiten</th>
              <th style="text-align: right;">Δ cakupan</th>
              <th style="text-align: right;">Δ pemegang</th>
              <th style="text-align: right;">Cakupan</th>
              <th style="text-align: right;">Terbesar</th>
              <th>Struktur</th>
            </tr>
          </thead>
          <tbody>
            <tr
              v-for="(s, i) in analysis.senyap.slice(0, 30)"
              :key="i"
              class="inRow"
              data-t="senyap"
              @click="openTickerModal('senyap', s)"
            >
              <td>
                <b>{{ s.ticker }}</b><br />
                <span class="shSub">{{ truncateText(s.issuer, 32) }}</span>
              </td>
              <td class="num" style="text-align: right; font-weight: 700;" :style="{ color: OI_COLORS.green }">
                {{ fmtDeltaPp(s.dCov) }}
              </td>
              <td class="num" style="text-align: right;" :style="{ color: s.dH < 0 ? OI_COLORS.red : OI_COLORS.muted }">
                {{ s.dH > 0 ? '+' : '' }}{{ s.dH }}
              </td>
              <td class="num" style="text-align: right;">{{ fmtPct(s.cov) }}</td>
              <td class="num" style="text-align: right;">{{ fmtPct(s.top1) }}</td>
              <td>{{ s.label }}</td>
            </tr>
          </tbody>
        </table>
      </div>
    </template>

    <!-- Tabel 3: Pemain Lintas Emiten -->
    <div class="ovChartHead" style="margin-top: 16px;">
      Pemain lintas emiten
      <span>pemegang yang bergerak searah di tiga emiten atau lebih</span>
    </div>
    <div v-if="!analysis.lintas.length" class="kosongGrafik">
      Belum ada pemain lintas ≥3 emiten pada rentang posisi ini.
    </div>
    <div v-else class="tableWrap">
      <table class="tbl">
        <thead>
          <tr>
            <th>Pemegang saham</th>
            <th>Arah</th>
            <th style="text-align: right;">Emiten</th>
            <th style="text-align: right;">Total poin</th>
            <th>Posisi</th>
          </tr>
        </thead>
        <tbody>
          <tr
            v-for="(l, i) in analysis.lintas.slice(0, 30)"
            :key="i"
            class="inRow"
            data-t="lintas"
            @click="openLintasModal(l)"
          >
            <td>
              <b>{{ truncateText(l.nama, 38) }}</b><br />
              <span class="shSub">{{ l.cls || '—' }} · {{ l.lf === 'F' ? 'Asing' : 'Lokal' }}</span>
            </td>
            <td style="font-weight: 700;" :style="{ color: l.arah === 'Akumulasi' ? OI_COLORS.green : OI_COLORS.red }">
              {{ l.arah }}
            </td>
            <td class="num" style="text-align: right; font-weight: 700;">{{ l.n }}</td>
            <td class="num" style="text-align: right;" :style="{ color: l.arah === 'Akumulasi' ? OI_COLORS.green : OI_COLORS.red }">
              {{ fmtDeltaPp(l.poin) }}
            </td>
            <td>
              <span v-for="p in l.pos.slice(0, 7)" :key="p.ticker" class="inChip">{{ p.ticker }}</span>
              <span v-if="l.pos.length > 7" class="inChip more">+{{ l.pos.length - 7 }}</span>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <div class="ovNote">
      Semua turunan di sini membandingkan posisi {{ analysis.dari }} dengan {{ analysis.ke }} pada berkas 1%. Cakupan adalah jumlah porsi pemegang di atas 1%.
    </div>

    <!-- Modal Rincian -->
    <OwnershipDetailModal
      :open="!!modalState"
      :title="modalState?.title || ''"
      :badge="modalState?.badge || ''"
      :badge-class="modalState?.badgeClass || ''"
      @close="modalState = null"
    >
      <template v-if="modalState">
        <div class="ovModalGrid">
          <div v-for="(m, mi) in modalState.metrics" :key="mi" class="ovRinci">
            <div class="k">{{ m.k }}</div>
            <div class="v">{{ m.v }}</div>
          </div>
        </div>
        <div class="ovChart">
          <div class="ovChartHead">
            {{ modalState.chartTitle }}
            <span>{{ modalState.chartSub }}</span>
          </div>
          <BidirectionalBar :items="modalState.items" :limit="15" />
        </div>
      </template>
    </OwnershipDetailModal>
    </div>
  </div>
</template>

<style scoped>
.kmBar { margin-bottom: 12px; }
</style>

