<script setup>
import { ref, computed, watch } from 'vue';
import { rawOwnershipData, historyOwnershipData, eodData, kongloData } from '@/Composables/useOwnershipLogic';
import {
  OI_COLORS,
  fmtNum,
  fmtRupiahShort,
  fmtSharesShort,
  GROUP_SUBTITLES,
  PIN_GROUPS,
  getGroupPhoto,
  getGroupInitials,
  buildKongloDirectory,
  computeKongloMove1,
  computeKongloMove5,
  fmtDateShortId,
} from '@/Composables/useOwnershipV2Helpers';

const props = defineProps({
  mode: {
    type: String,
    default: '1pct', // '1pct' | '5pct'
  },
});

const searchQuery = ref('');
const showAll = ref(false);
const openCards = ref({});
const selectedPeriod = ref({ a: 0, b: 0 });

const is5Pct = computed(() => props.mode === '5pct');

const satuSeries = computed(
  () => rawOwnershipData.value?.monthlyData?.satu || historyOwnershipData.value?.monthlyData?.satu || []
);

const snapshots5 = computed(
  () =>
    rawOwnershipData.value?.insiderData?.snapshots ||
    historyOwnershipData.value?.insiderData?.snapshots ||
    historyOwnershipData.value?.snapshots ||
    []
);

const periodChips = computed(() => {
  const out = [];
  if (is5Pct.value) {
    const sn = snapshots5.value;
    for (let i = sn.length - 1; i >= 0; i--) {
      const rawDate = sn[i].dateNow || sn[i].date || `Posisi ${i + 1}`;
      const shortLbl = String(rawDate)
        .replace(/-\d{4}$/, '')
        .replace(/^(\d+)-([A-Za-z])([A-Za-z]+)/, (_, d, x, y) => `${d} ${x}${y.toLowerCase()}`);
      out.push({ a: i, b: i, label: shortLbl, tip: rawDate });
    }
    if (sn.length > 1) {
      out.push({
        a: 0,
        b: sn.length - 1,
        label: 'Semua hari',
        tip: `${sn[0].dateNow || sn[0].date} → ${sn[sn.length - 1].dateNow || sn[sn.length - 1].date}`,
      });
    }
  } else {
    const s = satuSeries.value;
    for (let i = s.length - 1; i > 0; i--) {
      out.push({
        a: i - 1,
        b: i,
        label: `${fmtDateShortId(s[i - 1].date)} → ${fmtDateShortId(s[i].date)}`,
        tip: `${s[i - 1].date} → ${s[i].date}`,
      });
    }
    if (s.length > 2) {
      out.push({
        a: 0,
        b: s.length - 1,
        label: 'Semua periode',
        tip: `${s[0].date} → ${s[s.length - 1].date}`,
      });
    }
  }
  return out;
});

watch(
  periodChips,
  (chips) => {
    if (!chips.length) {
      selectedPeriod.value = { a: 0, b: 0 };
      return;
    }
    const exists = chips.some((c) => c.a === selectedPeriod.value.a && c.b === selectedPeriod.value.b);
    if (!exists) {
      selectedPeriod.value = { a: chips[0].a, b: chips[0].b };
    }
  },
  { immediate: true }
);

const kongloDir = computed(() =>
  buildKongloDirectory(kongloData.value, rawOwnershipData.value?.entities || {})
);

const movementData = computed(() => {
  const { a, b } = selectedPeriod.value;
  if (is5Pct.value) {
    return computeKongloMove5(snapshots5.value, a, b, kongloDir.value, eodData.value);
  }
  return computeKongloMove1(satuSeries.value, a, b, kongloDir.value, eodData.value);
});

const activeGroups = computed(() => movementData.value.groups.filter((o) => o.rows.length > 0));
const totalBeli = computed(() => activeGroups.value.reduce((acc, o) => acc + o.beli, 0));
const totalJual = computed(() => activeGroups.value.reduce((acc, o) => acc + o.jual, 0));

const visibleGroups = computed(() => {
  const q = searchQuery.value.trim().toLowerCase();
  return movementData.value.groups.filter((o) => {
    if (q) {
      const hay = `${o.g.label} ${GROUP_SUBTITLES[o.g.label] || ''} ${Object.keys(o.g.tk).join(' ')}`.toLowerCase();
      if (!hay.includes(q)) return false;
    }
    return showAll.value || o.rows.length > 0 || PIN_GROUPS.includes(o.g.label);
  });
});

function toggleCard(label) {
  openCards.value = { ...openCards.value, [label]: !openCards.value[label] };
}

function fmtSignedPct(v) {
  if (v == null) return '—';
  const sign = v > 0 ? '+' : v < 0 ? '−' : '';
  return `${sign}${Math.abs(v).toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}%`;
}

function fmtPctVal(v) {
  if (v == null) return '—';
  return `${Number(v).toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}%`;
}

function fmtSignedRp(v) {
  if (!v) return 'Rp 0';
  return `${v > 0 ? '+' : '−'}${fmtRupiahShort(Math.abs(v))}`;
}

function fmtSignedShares(v) {
  if (!v) return '0';
  return `${v > 0 ? '+' : '−'}${fmtSharesShort(Math.abs(v))}`;
}

function fmtSignedSharesExact(v) {
  if (!v) return '0';
  return `${v > 0 ? '+' : '−'}${Math.round(Math.abs(v)).toLocaleString('id-ID')}`;
}
</script>

<template>
  <div class="kmWrap">
    <!-- Period Chips -->
    <div class="kmPer">
      <!-- <span class="kmPL">{{ is5Pct ? 'Tanggal posisi (perubahan harian)' : 'Periode (perubahan bulanan)' }}</span> -->
      <div class="kmChips">
        <button
          v-for="ch in periodChips"
          :key="`${ch.a}>${ch.b}`"
          type="button"
          class="kmChip"
          :class="{ on: selectedPeriod.a === ch.a && selectedPeriod.b === ch.b }"
          :title="ch.tip"
          @click="selectedPeriod = { a: ch.a, b: ch.b }"
        >
          {{ ch.label }}
        </button>
      </div>
    </div>

    <!-- Summary Strip -->
    <div class="kmSum">
      <b>{{ activeGroups.length }}</b> dari {{ movementData.groups.length }} grup bergerak ·
      beli <span :style="{ color: OI_COLORS.green }">{{ fmtRupiahShort(totalBeli) }}</span> ·
      jual <span :style="{ color: OI_COLORS.red }">{{ totalJual ? `−${fmtRupiahShort(Math.abs(totalJual))}` : 'Rp 0' }}</span> ·
      periode {{ movementData.ket }}
      <!-- <div class="kmNote">
        Nilai ≈ Δ saham × harga EOD terakhir, bukan harga transaksi.
        {{ is5Pct ? 'Pergerakan harian KSEI ≥5% dijumlah dalam rentang terpilih.' : 'Selisih dua posisi bulanan KSEI ≥1%.' }}
        Hanya pergerakan yang dilakukan grup dan afiliasinya (dicocokkan lewat nama entitas di data konglomerasi), bukan pemegang lain di emiten yang sama.
      </div> -->
    </div>

    <!-- Search & Show All -->
    <div class="kmCtl">
      <input
        v-model="searchQuery"
        type="text"
        class="kmQ"
        placeholder="Cari grup atau kode emiten…"
      />
      <button
        type="button"
        class="kmAll"
        :class="{ on: showAll }"
        @click="showAll = !showAll"
      >
        {{ showAll ? 'Hanya yang bergerak' : `Tampilkan semua ${movementData.groups.length} grup` }}
      </button>
    </div>

    <!-- Group Cards Grid -->
    <div v-if="!visibleGroups.length" class="kmEmpty">
      Tidak ada grup yang cocok.
    </div>
    <div v-else class="kmGrid">
      <div
        v-for="o in visibleGroups"
        :key="o.g.label"
        class="kmCard"
        :class="{ kmDiam: !o.rows.length, on: !!openCards[o.g.label] }"
        @click="o.rows.length ? toggleCard(o.g.label) : null"
      >
        <div class="kmHead">
          <img
            v-if="getGroupPhoto(o.g.label)"
            class="kmAv"
            :src="getGroupPhoto(o.g.label)"
            :alt="GROUP_SUBTITLES[o.g.label] || o.g.label"
          />
          <span v-else class="kmAv kmIni">{{ getGroupInitials(o.g.label) }}</span>

          <div class="kmNm">
            <div class="kmT">{{ o.g.label }}</div>
            <div class="kmS">
              <template v-if="GROUP_SUBTITLES[o.g.label]">{{ GROUP_SUBTITLES[o.g.label] }} · </template>
              <template v-if="o.rows.length">
                {{ o.nEmiten }} emiten · {{ o.rows.length }} pergerakan
              </template>
              <template v-else>
                tidak ada pergerakan di periode ini
              </template>
            </div>
          </div>

          <span v-if="o.rows.length" class="kmCv">{{ openCards[o.g.label] ? '▾' : '▸' }}</span>
        </div>

        <template v-if="o.rows.length">
          <div class="kmSt">
            <div>
              <span>Beli / tambah</span>
              <b :style="{ color: OI_COLORS.green }">{{ fmtRupiahShort(o.beli) }}</b>
              <em>{{ o.nBeli }} posisi</em>
            </div>
            <div>
              <span>Jual / kurangi</span>
              <b :style="{ color: OI_COLORS.red }">{{ o.jual ? `−${fmtRupiahShort(Math.abs(o.jual))}` : 'Rp 0' }}</b>
              <em>{{ o.nJual }} posisi</em>
            </div>
            <div>
              <span>Net</span>
              <b :style="{ color: o.net > 0 ? OI_COLORS.green : o.net < 0 ? OI_COLORS.red : '#7C8B84' }">
                {{ fmtSignedRp(o.net) }}
              </b>
              <em>{{ o.nBeli + o.nJual }} posisi</em>
            </div>
          </div>

          <!-- Top 3 movements when collapsed -->
          <div v-if="!openCards[o.g.label]" class="kmTops">
            <div v-for="(r, idx) in o.rows.slice(0, 3)" :key="idx" class="kmTop">
              <b>{{ r.t }}</b>
              <span class="kmInv">{{ String(r.inv || '').replace(/^PT\.?\s+/i, '').slice(0, 32) }}</span>
              <span class="num" :style="{ color: r.ds > 0 ? OI_COLORS.green : OI_COLORS.red }">
                {{ is5Pct ? fmtSignedShares(r.ds) : fmtSignedPct(r.dp) }}
              </span>
            </div>
          </div>

          <!-- Expanded Table -->
          <div v-else class="kmTbl" @click.stop>
            <table>
              <thead>
                <tr>
                  <th>Emiten</th>
                  <th>Pemegang</th>
                  <th>Aksi</th>
                  <th style="text-align:right">Dari → ke</th>
                  <th style="text-align:right">Δ saham</th>
                  <th style="text-align:right">≈ Nilai</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(r, idx) in o.rows" :key="idx">
                  <td><b>{{ r.t }}</b></td>
                  <td>{{ String(r.inv || '').slice(0, 44) }}</td>
                  <td>{{ r.jenis }}{{ r.hari > 1 ? ` · ${r.hari} hari` : '' }}</td>
                  <td style="text-align:right" class="num">{{ fmtPctVal(r.dari) }} → <b>{{ fmtPctVal(r.ke) }}</b></td>
                  <td style="text-align:right" class="num" :style="{ color: r.ds > 0 ? OI_COLORS.green : OI_COLORS.red }">
                    {{ fmtSignedSharesExact(r.ds) }}
                  </td>
                  <td style="text-align:right" class="num" :style="{ color: r.ds > 0 ? OI_COLORS.green : OI_COLORS.red }">
                    {{ r.rp ? fmtSignedRp(r.rp) : '—' }}
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </template>
      </div>
    </div>
  </div>
</template>

<style scoped>
.kmWrap { display: flex; flex-direction: column; gap: 10px; }
.kmPer { display: flex; flex-direction: column; gap: 6px; }
.kmPL { font-size: 11px; color: var(--muted, #7C8B84); font-weight: 500; }
.kmChips {
  display: flex;
  flex-wrap: nowrap;
  gap: 6px;
  overflow-x: auto;
  padding-bottom: 4px;
  scrollbar-width: thin;
  -webkit-overflow-scrolling: touch;
}
.kmChip {
  padding: 5px 11px;
  border-radius: 999px;
  font-size: 11px;
  font-weight: 600;
  white-space: nowrap;
  flex-shrink: 0;
  border: 1px solid var(--line2, #22392d);
  background: var(--inset, rgba(255, 255, 255, 0.02));
  color: var(--ink2, #9ab3a5);
  cursor: pointer;
}
.kmChip.on {
  background: var(--greensoft, rgba(53, 214, 143, 0.14));
  border-color: var(--green, rgba(53, 214, 143, 0.55));
  color: var(--green, #35d68f);
}
.kmSum { font-size: 12px; color: var(--ink2, #c7d6cd); line-height: 1.5; }
.kmNote { font-size: 11px; color: var(--muted, #7C8B84); margin-top: 3px; }
.kmCtl { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; justify-content: space-between; }
.kmQ {
  flex: 1;
  min-width: 220px;
  background: var(--card, #0b1410);
  border: 1px solid var(--line, #1d2e26);
  border-radius: 8px;
  padding: 7px 11px;
  color: var(--ink, #e6efe9);
  font-size: 12px;
  outline: none;
}
.kmQ::placeholder { color: var(--muted, #7C8B84); }
.kmQ:focus { border-color: var(--green, #35d68f); }
.kmAll {
  padding: 7px 12px;
  border-radius: 8px;
  font-size: 11.5px;
  font-weight: 600;
  border: 1px solid var(--line2, #22392d);
  background: var(--inset, rgba(255, 255, 255, 0.02));
  color: var(--ink2, #9ab3a5);
  cursor: pointer;
}
.kmAll.on { border-color: var(--green, #35d68f); color: var(--green, #35d68f); }
.kmEmpty { padding: 28px; text-align: center; color: var(--muted, #7C8B84); font-size: 12px; }
.kmGrid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; align-items: start; }
@media (max-width: 720px) { .kmGrid { grid-template-columns: 1fr; } }
.kmCard {
  background: var(--card, #0d1712);
  border: 1px solid var(--line, #1d2e26);
  border-radius: 12px;
  padding: 13px 14px;
  min-width: 0;
  overflow: hidden;
  cursor: pointer;
  transition: border-color 0.15s;
}
.kmCard:hover:not(.kmDiam) { border-color: var(--line2, #2f5442); }
.kmCard.kmDiam { opacity: 0.48; cursor: default; }
.kmHead { display: flex; align-items: center; gap: 11px; }
.kmAv { width: 38px; height: 38px; border-radius: 999px; object-fit: cover; object-position: center 20%; flex-shrink: 0; border: 1px solid var(--line2, #263d31); background: #fff; }
.kmAv.kmIni {
  display: flex;
  align-items: center;
  justify-content: center;
  background: var(--card2, #13231b);
  border: 1px solid var(--line, #263d31);
  color: var(--green, #35d68f);
  font-size: 12px;
  font-weight: 700;
}
.kmNm { flex: 1; min-width: 0; }
.kmT { font-size: 13px; font-weight: 700; color: var(--ink, #e6efe9); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.kmS { font-size: 11px; color: var(--muted, #7C8B84); margin-top: 2px; }
.kmCv { color: var(--muted, #7C8B84); font-size: 12px; }
.kmSt {
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  gap: 8px;
  margin-top: 11px;
}
.kmSt > div {
  background: var(--inset, rgba(255, 255, 255, 0.02));
  border: 1px solid var(--line, #17271f);
  border-radius: 8px;
  padding: 7px 9px;
  display: flex;
  flex-direction: column;
  gap: 2px;
}
.kmSt span { font-size: 10px; color: var(--muted, #7C8B84); }
.kmSt b { font-size: 12.5px; font-variant-numeric: tabular-nums; color: var(--ink, #e6efe9); }
.kmSt em { font-style: normal; font-size: 10px; color: var(--muted, #677b72); }
.kmTops { display: flex; flex-direction: column; gap: 5px; margin-top: 10px; padding-top: 8px; border-top: 1px solid var(--line, #16241d); }
.kmTop { display: grid; grid-template-columns: 48px 1fr auto; gap: 8px; align-items: center; font-size: 11.5px; }
.kmTop b { color: var(--ink, #e6efe9); }
.kmInv { color: var(--muted, #8da196); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.kmTbl { margin-top: 10px; overflow-x: auto; -webkit-overflow-scrolling: touch; border-top: 1px solid var(--line, #16241d); padding-top: 8px; }
.kmTbl table { width: 100%; border-collapse: collapse; font-size: 11px; }
.kmTbl th { text-align: left; color: var(--muted, #7C8B84); font-weight: 600; padding: 5px 8px; border-bottom: 1px solid var(--line, #1d2e26); white-space: nowrap; }
.kmTbl td { padding: 6px 8px; border-bottom: 1px solid var(--line, #14211b); color: var(--ink2, #d5e2da); white-space: nowrap; }
.kmTbl td:nth-child(2) { white-space: normal; min-width: 110px; max-width: 200px; }
.num { font-variant-numeric: tabular-nums; }
</style>
