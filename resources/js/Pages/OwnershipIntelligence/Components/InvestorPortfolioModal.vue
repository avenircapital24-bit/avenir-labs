<script setup>
import { computed, onMounted, onUnmounted } from 'vue';
import {
  rawOwnershipData,
  historyOwnershipData,
  lbreData,
  eodData,
  setSelected,
} from '@/Composables/useOwnershipLogic';
import {
  fmtNum,
  fmtPct,
  fmtRupiahShort,
  truncateText,
  getEodClose,
  pfKumpul,
  pfLangkahForEntity,
} from '@/Composables/useOwnershipV2Helpers';
import PortfolioValueChart from './PortfolioValueChart.vue';

const props = defineProps({
  open: { type: Boolean, default: false },
  investorName: { type: String, default: '' },
  entityKey: { type: String, default: '' },
});

const emit = defineEmits(['close', 'navigate-issuer']);

const result = computed(() => {
  if (!props.open || !props.investorName || !rawOwnershipData.value) {
    return { rows: [], tidak: [], total: 0, maks: 1, eodDate: '' };
  }
  const collected = pfKumpul(
    rawOwnershipData.value,
    lbreData.value,
    historyOwnershipData.value,
    props.investorName,
    props.entityKey
  );

  const rows = collected.rows.map((r) => {
    const eod = getEodClose(r.t, null, eodData.value);
    return {
      ...r,
      px: eod ? eod.price : null,
      eodDate: eod?.date || '',
      nilai: eod && r.saham != null ? r.saham * eod.price : null,
    };
  }).sort((a, b) => (b.nilai || 0) - (a.nilai || 0));

  const total = rows.reduce((a, r) => a + (r.nilai || 0), 0);
  const maks = rows.length ? (rows[0].nilai || 1) : 1;

  const tidak = collected.tidak.map((u) => {
    const eod = getEodClose(u.t, null, eodData.value);
    return {
      ...u,
      estNilai: eod && u.saham ? u.saham * eod.price : null,
    };
  });

  return {
    rows,
    tidak,
    total,
    maks,
    eodDate: rows[0]?.eodDate || '',
  };
});

const modalSteps = computed(() => {
  if (!props.open || !rawOwnershipData.value || !result.value.rows.length) return [];
  return pfLangkahForEntity(
    rawOwnershipData.value,
    result.value.rows,
    [],
    props.entityKey,
    props.investorName
  );
});

function onKeyDown(ev) {
  if (ev.key === 'Escape' && props.open) {
    emit('close');
  }
}

onMounted(() => window.addEventListener('keydown', onKeyDown));
onUnmounted(() => window.removeEventListener('keydown', onKeyDown));

function goToTicker(ticker) {
  emit('close');
  setSelected(`E:${ticker}`);
  emit('navigate-issuer', ticker);
}
</script>

<template>
  <div v-if="open" class="pfOv" @click.self="emit('close')">
    <div class="pfBox">
      <div class="pfHead">
        <div>
          <div class="pfT">{{ investorName }}</div>
          <div class="pfS">
            Portofolio terungkap · {{ result.rows.length }} emiten
            <template v-if="result.eodDate"> · harga EOD {{ result.eodDate }}</template>
          </div>
        </div>
        <button type="button" class="pfX" aria-label="Tutup" @click="emit('close')">×</button>
      </div>

      <div class="ovStrip">
        <div class="ovKotak">
          <div class="k">Total nilai (est.)</div>
          <div class="v">{{ fmtRupiahShort(result.total) }}</div>
          <div class="n">saham × harga EOD, semua emiten di bawah</div>
        </div>
        <div class="ovKotak">
          <div class="k">Emiten</div>
          <div class="v">{{ result.rows.length }}</div>
          <div class="n">
            <template v-if="result.rows[0]">
              terbesar {{ result.rows[0].t }} · {{ Math.round((100 * (result.rows[0].nilai || 0)) / (result.total || 1)) }}%
            </template>
          </div>
        </div>
      </div>

      <PortfolioValueChart
        v-if="result.rows.length"
        :active-rows="result.rows"
        :steps="modalSteps"
        :eod-data="eodData"
      />

      <div v-if="result.rows.length" class="tableWrap">
        <table class="tbl">
          <thead>
            <tr>
              <th>Emiten</th>
              <th style="text-align: right;">Saham</th>
              <th style="text-align: right;">Porsi</th>
              <th style="text-align: right;">Harga EOD</th>
              <th style="text-align: right;">Nilai (est.)</th>
              <th style="text-align: right;">% portofolio</th>
              <th>Sumber</th>
            </tr>
          </thead>
          <tbody>
            <tr
              v-for="(r, idx) in result.rows"
              :key="idx"
              class="pfGo"
              style="cursor: pointer;"
              @click="goToTicker(r.t)"
            >
              <td>
                <b>{{ r.t }}</b>
                <div class="shSub">{{ truncateText(r.emiten, 30) }}</div>
              </td>
              <td class="num" style="text-align: right;">{{ fmtNum(r.saham) }}</td>
              <td class="num" style="text-align: right;">{{ fmtPct(r.pct, 2) }}</td>
              <td class="num" style="text-align: right;">{{ r.px ? fmtNum(r.px) : '—' }}</td>
              <td class="num" style="text-align: right;"><b>{{ r.nilai != null ? fmtRupiahShort(r.nilai) : '—' }}</b></td>
              <td style="text-align: right;">
                <div class="pfBar"><i :style="{ width: `${Math.max(2, (100 * (r.nilai || 0)) / result.maks)}%` }"></i></div>
                <div class="shSub" style="text-align: right;">{{ fmtPct(result.total ? (100 * (r.nilai || 0)) / result.total : 0, 1) }}</div>
              </td>
              <td><span class="shSub">{{ r.src }}</span></td>
            </tr>
            <tr class="pfTot">
              <td><b>Total</b></td>
              <td></td>
              <td></td>
              <td></td>
              <td class="num" style="text-align: right;"><b>{{ fmtRupiahShort(result.total) }}</b></td>
              <td class="num" style="text-align: right;"><b>100%</b></td>
              <td></td>
            </tr>
          </tbody>
        </table>
      </div>
      <div v-else class="kosongGrafik">Belum ada kepemilikan terungkap untuk nama ini.</div>

      <template v-if="result.tidak.length">
        <div class="lbBT" style="margin: 14px 0 6px;">Pemilik manfaat (tidak langsung), tidak masuk total</div>
        <div class="tableWrap">
          <table class="tbl">
            <thead>
              <tr>
                <th>Emiten</th>
                <th>Lewat</th>
                <th style="text-align: right;">Kepemilikan</th>
                <th style="text-align: right;">Saham setara</th>
                <th style="text-align: right;">Nilai (est.)</th>
              </tr>
            </thead>
            <tbody>
              <tr
                v-for="(u, idx) in result.tidak"
                :key="idx"
                class="pfGo"
                style="cursor: pointer;"
                @click="goToTicker(u.t)"
              >
                <td><b>{{ u.t }}</b></td>
                <td>{{ u.lewat }}</td>
                <td class="num" style="text-align: right;">{{ fmtPct(u.pct, 2) }}</td>
                <td class="num" style="text-align: right;">{{ fmtNum(Math.round(u.saham)) }}</td>
                <td class="num" style="text-align: right;">{{ u.estNilai != null ? fmtRupiahShort(u.estNilai) : '—' }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </template>

      <div class="ovNote">
        Hanya dari data yang tersedia: pemegang ≥1% (KSEI), direksi/komisaris dan pemegang ≥5% dari laporan registrasi bulanan (diperbarui laporan IDX harian bila ada). Pemegang di bawah 1% yang bukan manajemen tidak terlihat, jadi portofolio ini batas bawah, bukan total kekayaan. Nilai = saham × harga penutupan EOD terakhir. Klik baris untuk membuka emitennya.
      </div>
    </div>
  </div>
</template>
