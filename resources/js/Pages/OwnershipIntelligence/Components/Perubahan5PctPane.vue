<script setup>
import { ref, computed, watch } from 'vue';
import { rawOwnershipData, historyOwnershipData } from '@/Composables/useOwnershipLogic';
import {
  OI_COLORS,
  fmtNum,
  fmtPct,
  fmtSharesShort,
  truncateText,
  normalizeInvestorName,
} from '@/Composables/useOwnershipV2Helpers';
import BidirectionalBar from './BidirectionalBar.vue';
import OwnershipDetailModal from './OwnershipDetailModal.vue';
import SnapshotRangePickerModal from '@/Components/SnapshotRangePickerModal.vue';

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
  (rawOwnershipData.value?.changes || []).forEach((c) => {
    const k = normalizeInvestorName(c.investor);
    if (!ch1[k]) ch1[k] = { net: 0, n: 0, nama: c.investor };
    ch1[k].net += c.deltaShares || 0;
    ch1[k].n++;
  });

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
</script>

<template>
  <div>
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
      Semua pemegang pada rentang posisi ini tidak ada yang melintas batas 5%.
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
            <td>{{ truncateText(x.investor, 36) }}</td>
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
            <td>{{ truncateText(o.investor, 36) }}</td>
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
            <td><b>{{ truncateText(s.nama, 40) }}</b></td>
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
        <div class="tableWrap">
          <table class="tbl">
            <thead>
              <tr>
                <th>Tanggal</th>
                <th style="text-align: right;">Porsi Kepemilikan</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="(pt, pi) in activeKonsRow.seri" :key="pi">
                <td>{{ pt.x }}</td>
                <td class="num" style="text-align: right; font-weight: 700;">{{ fmtPct(pt.y) }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </template>
    </OwnershipDetailModal>
  </div>
</template>

