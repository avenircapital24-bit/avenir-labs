<script setup>
import { ref, computed } from 'vue';
import {
  lbreData,
  eodData,
} from '@/Composables/useOwnershipLogic';
import {
  OI_COLORS,
  fmtNum,
  fmtPct,
  fmtDeltaPct,
  fmtSharesShort,
  truncateText,
  getLbrePeriods,
  getLbreRecord,
  getEodClose,
  fmtRupiahShort,
  fmtDeltaRupiahShort,
  jabD,
  namaD,
  perLbreLabel,
} from '@/Composables/useOwnershipV2Helpers';

const props = defineProps({
  ticker: { type: String, required: true },
});

const emit = defineEmits(['open-holder-history']);

// Periode dan Riwayat LBRE untuk emiten ini
const allPeriods = computed(() => getLbrePeriods(lbreData.value));

const issuerHistory = computed(() => {
  const data = lbreData.value;
  if (!data) return [];
  const t = String(props.ticker || '').toUpperCase().trim();
  const res = [];
  allPeriods.value.forEach((p) => {
    if (data[p] && data[p][t]) {
      res.push(data[p][t]);
    }
  });
  return res.sort((a, b) => (a.period || '').localeCompare(b.period || ''));
});

// Rekaman terbaru emiten
const latestRecord = computed(() => {
  const h = issuerHistory.value;
  return h.length ? h[h.length - 1] : null;
});

// Rentang Periode Pilihan (1B, 3B, 6B, 1Y)
const selectedRange = ref(12); // 1, 3, 6, 12

const rangedHistory = computed(() => {
  const h = issuerHistory.value;
  const n = selectedRange.value;
  return h.slice(Math.max(0, h.length - n));
});

// Harga EOD harian & Market Cap terkini
const eodInfo = computed(() => {
  return getEodClose(props.ticker, null, eodData.value);
});

const marketCapEst = computed(() => {
  const price = eodInfo.value?.price;
  if (!price || !latestRecord.value) return null;
  // Cari total saham dari freefloat atau lt5
  const ffRow = (latestRecord.value.freefloat || []).find((x) => x && x.ket && x.ket.includes('tercatat di Bursa'));
  const totalShares = ffRow?.now || (latestRecord.value.lt5 || []).find((x) => x.ket === 'Total')?.now;
  return totalShares ? (Number(totalShares) * price) : null;
});

// Helper nilai EOD per saham
function getEstVal(shares) {
  const p = eodInfo.value?.price;
  if (!p || shares == null) return null;
  return Number(shares) * p;
}

const baeKomposisi = computed(() => {
  const lamp = latestRecord.value?.baeLamp;
  const rows = lamp?.komposisi || [];
  if (!rows.length) return null;
  const grupMap = {};
  let totPs = 0;
  let totSaham = 0;
  let totPct = 0;
  rows.forEach((x) => {
    const gName = x.grup || 'Lainnya';
    if (!grupMap[gName]) grupMap[gName] = { ps: 0, saham: 0, pct: 0 };
    grupMap[gName].ps += Number(x.ps || 0);
    grupMap[gName].saham += Number(x.saham || 0);
    grupMap[gName].pct += Number(x.pct || 0);
    totPs += Number(x.ps || 0);
    totSaham += Number(x.saham || 0);
    totPct += Number(x.pct || 0);
  });
  return {
    period: lamp.period || latestRecord.value?.period,
    grupMap,
    totPs,
    totSaham,
    totPct,
    rows: rows.slice().sort((a, b) => (b.pct || 0) - (a.pct || 0)),
  };
});

// Chart SVG Pemegang Saham (SID) dan Free Float
const chartSvg = computed(() => {
  const rows = rangedHistory.value;
  if (!rows.length) return null;

  const W = 520;
  const H = 140;
  const padL = 45;
  const padR = 45;
  const padT = 20;
  const padB = 25;
  const chartW = W - padL - padR;
  const chartH = H - padT - padB;

  const sidVals = rows.map((r) => Number(r.sid?.now) || 0).filter((v) => v > 0);
  const ffVals = rows.map((r) => {
    const f = (r.freefloat || []).find((x) => x && x.ket && x.ket.startsWith('% Saham Free Float'));
    return f ? Number(f.now) : null;
  }).filter((v) => v != null);

  const maxSid = sidVals.length ? Math.max(...sidVals) * 1.1 : 1000;
  const minSid = sidVals.length ? Math.min(...sidVals) * 0.9 : 0;
  const maxFf = ffVals.length ? Math.max(100, Math.max(...ffVals) * 1.05) : 100;

  const n = rows.length;
  const barWidth = Math.max(12, Math.min(32, (chartW / n) * 0.5));

  const items = rows.map((r, i) => {
    const cx = padL + (i + 0.5) * (chartW / n);
    const sid = Number(r.sid?.now) || 0;
    const fRow = (r.freefloat || []).find((x) => x && x.ket && x.ket.startsWith('% Saham Free Float'));
    const ff = fRow ? Number(fRow.now) : null;

    const barH = sid > 0 ? ((sid - minSid) / (maxSid - minSid || 1)) * chartH : 0;
    const barY = padT + (chartH - barH);

    const lineY = ff != null ? padT + (1 - ff / maxFf) * chartH : null;

    return {
      period: r.period,
      sid,
      ff,
      cx,
      barX: cx - barWidth / 2,
      barY,
      barW: barWidth,
      barH,
      lineY,
    };
  });

  return { W, H, padL, padR, padT, padB, items, maxSid, minSid, maxFf };
});
</script>

<template>
  <div class="lbreSubTabWrap">
    <div v-if="!latestRecord" class="kosongGrafik">
      Emiten <b>{{ ticker }}</b> belum memiliki Laporan Bulanan Registrasi Pemegang Efek (LBRE) yang terunggah di sistem.
    </div>

    <template v-else>
      <!-- Kepala Kartu: EOD & Market Cap -->
      <div class="ovStrip" style="margin-bottom: 12px;">
        <div class="ovKotak">
          <div class="k">Posisi Laporan Terakhir</div>
          <div class="v num" style="color: var(--green);">{{ latestRecord.period }}</div>
          <div class="n">{{ latestRecord.koreksi ? 'Laporan Koreksi Resmi' : 'Laporan Final' }} · {{ latestRecord.bae || 'BAE' }}</div>
        </div>
        <div class="ovKotak">
          <div class="k">Harga Penutupan EOD</div>
          <div class="v num">
            {{ eodInfo ? `Rp ${eodInfo.price.toLocaleString('id-ID')}` : '—' }}
          </div>
          <div class="n">{{ eodInfo ? `Per ${eodInfo.date}` : 'Harga belum tersedia' }}</div>
        </div>
        <div class="ovKotak">
          <div class="k">Taksiran Kapitalisasi Pasar</div>
          <div class="v num" :style="{ color: OI_COLORS.amber }">
            {{ marketCapEst ? fmtRupiahShort(marketCapEst) : '—' }}
          </div>
          <div class="n">total saham tercatat × harga EOD</div>
        </div>
        <div class="ovKotak">
          <div class="k">Jumlah Pemegang Saham (SID)</div>
          <div class="v num" :style="{ color: OI_COLORS.blue }">
            {{ latestRecord.sid?.now ? fmtNum(latestRecord.sid.now) : '—' }}
          </div>
          <div class="n">
            {{ latestRecord.sid?.chg ? `${latestRecord.sid.chg > 0 ? '+' : ''}${fmtNum(latestRecord.sid.chg)} dari bulan lalu` : 'stabil' }}
          </div>
        </div>
      </div>

      <!-- Kotak Grafik Tren & Rentang Periode -->
      <div class="lbBox" style="margin-bottom: 14px;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
          <div class="lbBT" style="margin-bottom: 0;">Tren Pemegang Saham (SID) & Free Float</div>
          <div class="lbSeg">
            <button
              v-for="opt in [[1, '1B'], [3, '3B'], [6, '6B'], [12, '1Y']]"
              :key="opt[0]"
              type="button"
              :class="{ on: selectedRange === opt[0] }"
              @click="selectedRange = opt[0]"
            >
              {{ opt[1] }}
            </button>
          </div>
        </div>

        <div v-if="chartSvg" class="lbSvg">
          <svg :viewBox="`0 0 ${chartSvg.W} ${chartSvg.H}`" width="100%" height="140">
            <!-- Grid lines & labels -->
            <g v-for="(it, idx) in chartSvg.items" :key="idx">
              <!-- Bar (SID) -->
              <rect
                :x="it.barX"
                :y="it.barY"
                :width="it.barW"
                :height="it.barH"
                fill="#35D68F"
                opacity="0.85"
                rx="2"
              />
              <!-- Value text on top of bar -->
              <text
                :x="it.cx"
                :y="it.barY - 4"
                fill="#E6EFE9"
                font-size="9"
                font-weight="700"
                text-anchor="middle"
              >
                {{ fmtSharesShort(it.sid) }}
              </text>
              <!-- Period label at bottom -->
              <text
                :x="it.cx"
                :y="chartSvg.H - 6"
                fill="#7C8A84"
                font-size="9.5"
                text-anchor="middle"
              >
                {{ it.period }}
              </text>
            </g>
          </svg>
        </div>
      </div>

      <!-- Tabel 1: Direksi dan Dewan Komisaris (Termasuk <1%) -->
      <div class="lbBox" style="margin-bottom: 14px;">
        <div class="lbBT">Kepemilikan Direksi dan Dewan Komisaris (LBRE Resmi)</div>
        <div class="tableWrap">
          <table class="tbl">
            <thead>
              <tr>
                <th>Nama Direksi / Komisaris</th>
                <th>Jabatan</th>
                <th style="text-align: right;">Saham</th>
                <th style="text-align: right;">Nilai (est.)</th>
                <th style="text-align: right;">Porsi (%)</th>
                <th style="text-align: right;">Δ Saham</th>
                <th style="text-align: right;">Δ Nilai (est.)</th>
                <th style="text-align: center;">Status</th>
              </tr>
            </thead>
            <tbody>
              <tr
                v-for="(m, idx) in (latestRecord.mgmt || [])"
                :key="idx"
                style="cursor: pointer;"
                title="Klik untuk melihat riwayat kepemilikan"
                @click="emit('open-holder-history', { name: namaD(latestRecord, m), role: jabD(latestRecord, m) })"
              >
                <td>
                  <b style="color: var(--green);">{{ namaD(latestRecord, m) }}</b>
                  <span v-if="m.pengendali" class="shBadge" style="margin-left: 6px;">Pengendali</span>
                  <span v-else-if="m.afiliasi" class="shBadge" style="margin-left: 6px; background: rgba(78, 168, 201, 0.2); color: #4EA8C9;">Afiliasi</span>
                </td>
                <td>{{ jabD(latestRecord, m) }}</td>
                <td class="num" style="text-align: right;">{{ fmtNum(m.now) }}</td>
                <td class="num" style="text-align: right; color: var(--text);">
                  {{ fmtRupiahShort(getEstVal(m.now)) }}
                </td>
                <td class="num" style="text-align: right; font-weight: 700;">{{ fmtPct(m.nowPct, 4) }}</td>
                <td
                  class="num"
                  style="text-align: right;"
                  :style="{ color: (m.now - m.prev) > 0 ? OI_COLORS.green : (m.now - m.prev) < 0 ? OI_COLORS.red : OI_COLORS.muted }"
                >
                  {{ (m.now - m.prev) === 0 ? '0' : `${(m.now - m.prev) > 0 ? '+' : ''}${fmtNum(m.now - m.prev)}` }}
                </td>
                <td
                  class="num"
                  style="text-align: right;"
                  :style="{ color: (m.now - m.prev) > 0 ? OI_COLORS.green : (m.now - m.prev) < 0 ? OI_COLORS.red : OI_COLORS.muted }"
                >
                  {{ (m.now - m.prev) === 0 ? '—' : fmtDeltaRupiahShort(getEstVal(m.now - m.prev)) }}
                </td>
                <td style="text-align: center;">
                  <span v-if="m.now > m.prev" class="shBadge" style="background: rgba(53, 214, 143, 0.2); color: var(--green);">Buy</span>
                  <span v-else-if="m.now < m.prev" class="shBadge" style="background: rgba(242, 89, 110, 0.2); color: var(--red);">Sell</span>
                  <span v-else style="color: var(--muted); font-size: 11px;">Tetap</span>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <!-- Tabel 2: Pemegang Saham >= 5% -->
      <div class="lbBox" style="margin-bottom: 14px;">
        <div class="lbBT">Pemegang Saham &ge; 5% (Laporan Registrasi Resmi)</div>
        <div class="tableWrap">
          <table class="tbl">
            <thead>
              <tr>
                <th>Nama Pemegang Saham</th>
                <th style="text-align: right;">Saham Bulan Ini</th>
                <th style="text-align: right;">Nilai (est.)</th>
                <th style="text-align: right;">Porsi (%)</th>
                <th style="text-align: right;">Δ Saham</th>
                <th style="text-align: right;">Δ Nilai (est.)</th>
                <th style="text-align: center;">Afiliasi Pengendali</th>
              </tr>
            </thead>
            <tbody>
              <tr
                v-for="(b, idx) in (latestRecord.big || [])"
                :key="idx"
                style="cursor: pointer;"
                title="Klik untuk melihat riwayat kepemilikan"
                @click="emit('open-holder-history', { name: b.nama, role: 'Pemegang ≥5%' })"
              >
                <td>
                  <b style="color: var(--green);">{{ b.nama }}</b>
                </td>
                <td class="num" style="text-align: right;">{{ fmtNum(b.now) }}</td>
                <td class="num" style="text-align: right; color: var(--text);">
                  {{ fmtRupiahShort(getEstVal(b.now)) }}
                </td>
                <td class="num" style="text-align: right; font-weight: 700;">{{ fmtPct(b.nowPct) }}</td>
                <td
                  class="num"
                  style="text-align: right;"
                  :style="{ color: (b.now - b.prev) > 0 ? OI_COLORS.green : (b.now - b.prev) < 0 ? OI_COLORS.red : OI_COLORS.muted }"
                >
                  {{ (b.now - b.prev) === 0 ? '0' : `${(b.now - b.prev) > 0 ? '+' : ''}${fmtNum(b.now - b.prev)}` }}
                </td>
                <td
                  class="num"
                  style="text-align: right;"
                  :style="{ color: (b.now - b.prev) > 0 ? OI_COLORS.green : (b.now - b.prev) < 0 ? OI_COLORS.red : OI_COLORS.muted }"
                >
                  {{ (b.now - b.prev) === 0 ? '—' : fmtDeltaRupiahShort(getEstVal(b.now - b.prev)) }}
                </td>
                <td style="text-align: center;">
                  <span v-if="b.afiliasi" class="shBadge">Afiliasi</span>
                  <span v-else style="color: var(--muted); font-size: 11px;">Tidak</span>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <!-- Tabel 2b: Komposisi Pemilik Menurut Status (Lampiran BAE) -->
      <div v-if="baeKomposisi" class="lbBox" style="margin-bottom: 14px;">
        <div class="lbBT">Komposisi pemilik menurut status · lampiran BAE {{ perLbreLabel(baeKomposisi.period) }}</div>
        <div class="lbBar" style="margin-bottom: 6px;">
          <i
            v-if="baeKomposisi.grupMap.Nasional"
            :style="{ width: `${baeKomposisi.grupMap.Nasional.pct}%`, background: '#46C46E' }"
            :title="`Nasional ${fmtPct(baeKomposisi.grupMap.Nasional.pct)}`"
          ></i>
          <i
            v-if="baeKomposisi.grupMap.Asing"
            :style="{ width: `${baeKomposisi.grupMap.Asing.pct}%`, background: '#5B8DEF' }"
            :title="`Asing ${fmtPct(baeKomposisi.grupMap.Asing.pct)}`"
          ></i>
        </div>
        <div class="lbLeg" style="margin-bottom: 10px;">
          <span><i style="background: #46C46E;"></i>Nasional {{ fmtPct(baeKomposisi.grupMap.Nasional?.pct) }}</span>
          <span><i style="background: #5B8DEF;"></i>Asing {{ fmtPct(baeKomposisi.grupMap.Asing?.pct) }}</span>
        </div>
        <div class="tableWrap">
          <table class="tbl">
            <thead>
              <tr>
                <th>Status pemilik</th>
                <th>Kelompok</th>
                <th style="text-align: right;">Pemegang</th>
                <th style="text-align: right;">Saham</th>
                <th style="text-align: right;">Porsi</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="(kRow, idx) in baeKomposisi.rows" :key="idx">
                <td><b>{{ kRow.status }}</b></td>
                <td><span class="shSub">{{ kRow.grup }}</span></td>
                <td class="num" style="text-align: right;">{{ fmtNum(kRow.ps) }}</td>
                <td class="num" style="text-align: right;">{{ fmtNum(kRow.saham) }}</td>
                <td class="num" style="text-align: right;">{{ fmtPct(kRow.pct, 3) }}</td>
              </tr>
              <tr>
                <td><b>Total</b></td>
                <td></td>
                <td class="num" style="text-align: right;"><b>{{ fmtNum(baeKomposisi.totPs) }}</b></td>
                <td class="num" style="text-align: right;"><b>{{ fmtNum(baeKomposisi.totSaham) }}</b></td>
                <td class="num" style="text-align: right;"><b>{{ fmtPct(baeKomposisi.totPct, 2) }}</b></td>
              </tr>
            </tbody>
          </table>
        </div>
        <div class="shSub" style="margin-top: 6px;">
          Jumlah pemegang di lampiran BAE dihitung per rekening/pemilik, jadi bisa berbeda dari jumlah SID di laporan registrasi.
        </div>
      </div>

      <!-- Tabel 3: Rincian Free Float & Aturan Pencatatan BEI -->
      <div class="lbBox" style="margin-bottom: 14px;">
        <div class="lbBT">Rincian Perhitungan Free Float Resmi BEI</div>
        <div class="tableWrap">
          <table class="tbl">
            <thead>
              <tr>
                <th>Keterangan Komponen Free Float</th>
                <th style="text-align: right;">Bulan Lalu</th>
                <th style="text-align: right;">Bulan Ini</th>
                <th style="text-align: right;">Perubahan</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="(f, idx) in (latestRecord.freefloat || [])" :key="idx">
                <td>
                  <span :style="{ fontWeight: f.ket?.startsWith('%') ? 700 : 400, color: f.ket?.startsWith('%') ? 'var(--green)' : 'inherit' }">
                    {{ f.ket }}
                  </span>
                </td>
                <td class="num" style="text-align: right;">
                  {{ f.ket?.startsWith('%') ? fmtPct(f.prev) : fmtNum(f.prev) }}
                </td>
                <td class="num" style="text-align: right;" :style="{ fontWeight: f.ket?.startsWith('%') ? 700 : 400 }">
                  {{ f.ket?.startsWith('%') ? fmtPct(f.now) : fmtNum(f.now) }}
                </td>
                <td
                  class="num"
                  style="text-align: right;"
                  :style="{ color: (f.now - f.prev) > 0 ? OI_COLORS.green : (f.now - f.prev) < 0 ? OI_COLORS.red : OI_COLORS.muted }"
                >
                  {{ f.now != null && f.prev != null ? (f.ket?.startsWith('%') ? `${(f.now - f.prev) > 0 ? '+' : ''}${(f.now - f.prev).toFixed(2)} poin` : `${(f.now - f.prev) > 0 ? '+' : ''}${fmtNum(f.now - f.prev)}`) : '—' }}
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <!-- Footer Catatan EOD -->
      <div class="ovNote">
        Nilai (est.) = jumlah saham × harga penutupan EOD {{ eodInfo?.date || '' }}. Estimasi nilai ini bergerak mengikuti harga bursa harian, sedangkan data kepemilikan mengacu pada Laporan Registrasi Pemegang Efek (LBRE) bulanan resmi.
      </div>
    </template>
  </div>
</template>

<style scoped>
.lbreSubTabWrap {
  padding: 4px 0;
}
</style>

