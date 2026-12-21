<script setup>
import { ref, computed, watch } from 'vue';
import {
  rawOwnershipData,
  historyOwnershipData,
  lbreData,
  eodData,
  viaData,
  kongloData,
  outEdges as outEdgesRef,
  setSelected,
} from '@/Composables/useOwnershipLogic';
import {
  OI_COLORS,
  PF_COLORS,
  JENIS_COLORS,
  fmtNum,
  fmtPct,
  fmtRupiahShort,
  fmtDeltaRupiahShort,
  truncateText,
  getEodClose,
  pfKumpul,
  findGroupForEntity,
  buildGroupPortfolio,
  buildKongloGroupPortfolio,
  pfLangkahForGroup,
  pfLangkahForEntity,
} from '@/Composables/useOwnershipV2Helpers';
import PortfolioValueChart from './PortfolioValueChart.vue';

const props = defineProps({
  entityKey: { type: String, required: true },
  subTab: { type: Boolean, default: false },
});

const emit = defineEmits(['navigate-issuer', 'open-network', 'open-group-detail']);

// Toggle antara 'e' (Emiten/Pemegang ini) dan 'g' (Grup konglomerasi)
const switchMode = ref('e');
const calcMode = ref('L'); // 'L' = Nilai Langsung | 'T' = Look-Through

watch(() => props.entityKey, () => {
  switchMode.value = 'e';
});

const ARAH_MAP = {
  NEW: ['Baru', OI_COLORS.green],
  INCREASE: ['Naik', OI_COLORS.green],
  DECREASE: ['Turun', OI_COLORS.red],
  EXIT: ['Keluar', OI_COLORS.red],
  FLAT: ['Tetap', OI_COLORS.muted],
  UNCHANGED: ['Tetap', OI_COLORS.muted],
};

const entityInfo = computed(() => {
  const data = rawOwnershipData.value || {};
  const en = (data.entities || {})[props.entityKey] || {};
  const ticker = props.entityKey.startsWith('E:') ? props.entityKey.slice(2).toUpperCase() : '';
  const msName = ticker && typeof window !== 'undefined' && window.MASTER_STOCKS?.[ticker]?.name;
  const nama = en.name || msName || en.label || props.entityKey.slice(2);
  const sm = (data.investorSummaries || {})[props.entityKey] || {};
  const outEdges = (outEdgesRef.value || {})[props.entityKey] || [];
  const asing = sm.foreign || outEdges.some((e) => e.local_foreign === 'F');
  const klas = (sm.classifications || []).join(', ');
  const dom = (sm.domiciles || []).join(', ');
  const grp = (data.entityGroup || {})[props.entityKey];
  const grpLabel = grp ? (typeof grp === 'string' ? grp : (grp.group || grp.name || '')) : '';
  return {
    nama,
    asing,
    klas,
    dom,
    grpLabel,
    latestDate: data.stats?.latestDate || '—',
  };
});

const portfolioData = computed(() => {
  const data = rawOwnershipData.value;
  if (!data) return { rows: [], tidak: [], total: 0, naik: 0, turun: 0, ctl: 0, keluar: [], eodDate: '' };

  const collected = pfKumpul(data, lbreData.value, historyOwnershipData.value, entityInfo.value.nama, props.entityKey);
  const outEdges = (outEdgesRef.value || {})[props.entityKey] || [];
  const ed = {};
  outEdges.forEach((e) => {
    if (!ed[e.ticker]) ed[e.ticker] = { delta: 0, dir: e.direction, ctl: e.controller };
    ed[e.ticker].delta += e.delta_shares || 0;
    ed[e.ticker].ctl = ed[e.ticker].ctl || e.controller;
    if (e.direction !== 'FLAT') ed[e.ticker].dir = e.direction;
  });

  const rows = collected.rows.map((r) => {
    const eod = getEodClose(r.t, null, eodData.value);
    const x = ed[r.t] || {};
    const px = eod ? eod.price : null;
    const nilai = eod && r.saham != null ? r.saham * eod.price : null;
    return {
      ...r,
      px,
      eodDate: eod?.date || '',
      nilai,
      delta: x.delta || 0,
      dir: x.dir || 'FLAT',
      ctl: x.ctl || '',
    };
  }).sort((a, b) => (b.nilai || 0) - (a.nilai || 0));

  const total = rows.reduce((a, r) => a + (r.nilai || 0), 0);
  const naik = rows.filter((r) => r.dir === 'INCREASE' || r.dir === 'NEW').length;
  const turun = rows.filter((r) => r.dir === 'DECREASE').length;
  const ctl = rows.filter((r) => r.ctl === 'CONTROLLER').length;
  const keluar = (data.changes || []).filter((c) => c.from === props.entityKey && c.direction === 'EXIT').map((c) => {
    const eod = getEodClose(c.ticker, null, eodData.value);
    return {
      ...c,
      estNilai: eod && c.prevShares ? c.prevShares * eod.price : null,
    };
  });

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
    naik,
    turun,
    ctl,
    keluar,
    eodDate: rows[0]?.eodDate || '',
  };
});

const compositionSegments = computed(() => {
  const { rows, total } = portfolioData.value;
  if (!rows.length || !total) return [];
  const top = rows.slice(0, 7);
  const topSum = top.reduce((a, r) => a + (r.nilai || 0), 0);
  const lain = total - topSum;
  const bag = top.map((r, i) => ({
    label: r.t,
    nilai: r.nilai || 0,
    pct: (100 * (r.nilai || 0)) / total,
    color: PF_COLORS[i % PF_COLORS.length],
  }));
  if (lain > 0.5) {
    bag.push({
      label: 'Lainnya',
      nilai: lain,
      pct: (100 * lain) / total,
      color: '#6E7B73',
    });
  }
  return bag;
});

// Deteksi grup konglomerasi terkait untuk tombol switch
const matchedGroup = computed(() => {
  const data = rawOwnershipData.value;
  if (!data) return null;
  const kgList = kongloData.value?.groups || [];
  if (kgList.length) {
    if (props.entityKey.startsWith('E:')) {
      const t = props.entityKey.slice(2).toUpperCase();
      let bestKg = null;
      kgList.forEach((kg) => {
        const iss = (kg.issuers || []).find((x) => x.t === t);
        if (iss && iss.p > 0 && (!bestKg || iss.p > bestKg.p)) {
          bestKg = { kg, p: iss.p };
        }
      });
      if (bestKg) {
        const meta = (data.groups || {})[bestKg.kg.label] || {};
        return { ...meta, label: bestKg.kg.label, nama: bestKg.kg.label, _kg: bestKg.kg };
      }
    }
  }
  const found = findGroupForEntity(data, viaData.value, props.entityKey, portfolioData.value.rows, entityInfo.value.nama);
  if (found && kgList.length) {
    const kg = kgList.find((x) => x.label === found.label);
    if (kg) return { ...found, _kg: kg };
  }
  return found;
});

const groupPortfolio = computed(() => {
  if (switchMode.value !== 'g' || !matchedGroup.value || !rawOwnershipData.value) return null;
  if (matchedGroup.value._kg) {
    return buildKongloGroupPortfolio(rawOwnershipData.value, eodData.value, matchedGroup.value._kg, calcMode.value);
  }
  const base = buildGroupPortfolio(rawOwnershipData.value, eodData.value, viaData.value, matchedGroup.value);
  return { ...base, activeRows: base.rows.filter((r) => r.pct != null && r.pct > 0) };
});

const groupSteps = computed(() => {
  if (!groupPortfolio.value || !rawOwnershipData.value) return [];
  return pfLangkahForGroup(rawOwnershipData.value, groupPortfolio.value);
});

const entitySteps = computed(() => {
  if (!rawOwnershipData.value || !portfolioData.value.rows.length) return [];
  return pfLangkahForEntity(
    rawOwnershipData.value,
    portfolioData.value.rows,
    portfolioData.value.keluar,
    props.entityKey,
    entityInfo.value.nama
  );
});

const groupSegments = computed(() => {
  const gp = groupPortfolio.value;
  if (!gp || !gp.total) return [];
  const srcRows = gp.activeRows || gp.rows.filter((r) => (r.nilai || 0) > 0);
  const top = srcRows.slice(0, 7);
  const topSum = top.reduce((a, r) => a + (r.nilai || 0), 0);
  const lain = gp.total - topSum;
  const bag = top.map((r, i) => ({
    label: r.t,
    nilai: r.nilai || 0,
    pct: (100 * (r.nilai || 0)) / gp.total,
    color: PF_COLORS[i % PF_COLORS.length],
  }));
  if (lain > 0.5) {
    bag.push({ label: 'Lainnya', nilai: lain, pct: (100 * lain) / gp.total, color: '#6E7B73' });
  }
  return bag;
});

function goToTicker(ticker) {
  if (!ticker) return;
  setSelected(`E:${ticker}`);
  emit('navigate-issuer', ticker);
}
</script>

<template>
  <div class="shPanel">
    <!-- Header Investor jika bukan subTab -->
    <div v-if="!subTab" class="shHead">
      <div class="shTkr" style="font-size: 20px; line-height: 1.25;">{{ entityInfo.nama }}</div>
      <div class="shNama">
        {{ [entityInfo.klas, entityInfo.asing ? 'Asing' : 'Lokal', entityInfo.dom].filter(Boolean).join(' · ') }}
      </div>
      <div class="shTgl">
        Pemegang saham · posisi {{ entityInfo.latestDate }} · berkas KSEI 1% + registrasi bulanan
        <template v-if="entityInfo.grpLabel"> · grup {{ entityInfo.grpLabel }}</template>
      </div>
    </div>

    <!-- Segmented Switch: Emiten/Pemegang ini <-> Grup -->
    <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 8px; margin-bottom: 10px;">
      <div class="lbSeg gpSw">
        <button type="button" :class="{ on: switchMode !== 'g' }" @click="switchMode = 'e'">
          {{ entityKey.startsWith('E:') ? 'Emiten ini' : 'Pemegang ini' }}
        </button>
        <button
          v-if="matchedGroup"
          type="button"
          :class="{ on: switchMode === 'g' }"
          title="Portofolio seluruh grup"
          @click="switchMode = 'g'"
        >
          Grup {{ truncateText(matchedGroup.label, 26) }}
        </button>
        <button v-else type="button" disabled title="Tidak terdeteksi masuk grup konglomerasi">
          Grup konglo —
        </button>
      </div>

      <div v-if="switchMode === 'g'" class="shFilter" style="margin: 0; display: flex; gap: 6px;">
        <button type="button" class="ovPil" :class="{ on: calcMode === 'L' }" @click="calcMode = 'L'">
          Nilai Langsung
        </button>
        <button type="button" class="ovPil" :class="{ on: calcMode === 'T' }" @click="calcMode = 'T'">
          Look-Through
        </button>
      </div>
      <button
        v-else-if="!subTab"
        type="button"
        class="ovPil"
        @click="emit('open-network')"
      >
        Peta jaringan pemegang ↗
      </button>
    </div>

    <!-- MODE GRUP KONGLOMERASI -->
    <template v-if="switchMode === 'g' && matchedGroup && groupPortfolio">
      <div class="lbMeta" style="margin: 8px 0 10px;">
        Portofolio seluruh grup <b>{{ matchedGroup.label }}</b>
        <template v-if="matchedGroup.ubo"> · UBO {{ matchedGroup.ubo }}</template>
        · {{ groupPortfolio.n }} emiten, bukan hanya milik {{ entityKey.slice(2) }}
      </div>

      <div class="ovStrip">
        <div class="ovKotak">
          <div class="k">Total nilai kepemilikan (est.)</div>
          <div class="v">{{ fmtRupiahShort(groupPortfolio.total) }}</div>
          <div class="n">
            <template v-if="calcMode === 'L' && groupPortfolio.totalLookThrough && Math.abs(groupPortfolio.totalLookThrough - groupPortfolio.total) > 1e8">
              langsung · look-through {{ fmtRupiahShort(groupPortfolio.totalLookThrough) }}
            </template>
            <template v-else>
              stake grup × harga EOD
            </template>
          </div>
        </div>
        <div class="ovKotak">
          <div class="k">Emiten</div>
          <div class="v">{{ groupPortfolio.n }}</div>
          <div class="n">
            {{ groupPortfolio.terkendaliCount ?? groupPortfolio.rows.filter((r) => r.jenis === 'Terkendali').length }} terkendali ·
            {{ (groupPortfolio.activeRows || groupPortfolio.rows).filter((r) => r.jenis === 'Signifikan').length }} signifikan
            <template v-if="groupPortfolio.relasi"> · +{{ groupPortfolio.relasi }} tercermin di induk</template>
          </div>
        </div>
        <div class="ovKotak">
          <div class="k">Nilai emiten terkendali</div>
          <div class="v">
            {{ fmtRupiahShort(groupPortfolio.terkendaliTotal ?? groupPortfolio.rows.filter((r) => r.jenis === 'Terkendali').reduce((a, r) => a + (r.nilai || 0), 0)) }}
          </div>
          <div class="n">
            {{
              groupPortfolio.total
                ? `${Math.round((100 * (groupPortfolio.terkendaliTotal ?? groupPortfolio.rows.filter((r) => r.jenis === 'Terkendali').reduce((a, r) => a + (r.nilai || 0), 0))) / groupPortfolio.total)}%`
                : '0%'
            }} dari total
          </div>
        </div>
        <div class="ovKotak">
          <div class="k">Posisi terbesar</div>
          <div class="v">{{ (groupPortfolio.activeRows || groupPortfolio.rows)[0]?.t || '—' }}</div>
          <div class="n">
            <template v-if="(groupPortfolio.activeRows || groupPortfolio.rows)[0] && groupPortfolio.total">
              {{ Math.round((100 * ((groupPortfolio.activeRows || groupPortfolio.rows)[0].nilai || 0)) / groupPortfolio.total) }}% dari total
            </template>
          </div>
        </div>
      </div>

      <PortfolioValueChart
        v-if="(groupPortfolio.activeRows || groupPortfolio.rows).length"
        :active-rows="groupPortfolio.activeRows || groupPortfolio.rows"
        :steps="groupSteps"
        :eod-data="eodData"
      />

      <div v-if="groupSegments.length" class="lbBox" style="margin-top: 10px;">
        <div class="lbBT">Komposisi menurut nilai</div>
        <div class="lbBar" style="height: 16px;">
          <i
            v-for="(seg, idx) in groupSegments"
            :key="idx"
            :style="{ width: `${seg.pct}%`, background: seg.color }"
            :title="`${seg.label} ${seg.pct.toFixed(1)}%`"
          ></i>
        </div>
        <div class="lbLeg">
          <span v-for="(seg, idx) in groupSegments" :key="idx">
            <i :style="{ background: seg.color }"></i>{{ seg.label }} <b>{{ seg.pct.toFixed(1) }}%</b>
          </span>
        </div>
      </div>

      <div v-if="groupPortfolio.rows.length" class="tableWrap" style="margin-top: 12px;">
        <table class="tbl pfTbl">
          <thead>
            <tr>
              <th>Emiten</th>
              <th style="text-align: right;">Porsi efektif</th>
              <th style="text-align: right;">Saham (est.)</th>
              <th style="text-align: right;">Harga EOD</th>
              <th style="text-align: right;">Nilai (est.)</th>
              <th style="text-align: right;">% portofolio</th>
            </tr>
          </thead>
          <tbody>
            <tr
              v-for="(r, idx) in groupPortfolio.rows"
              :key="idx"
              class="pfGo2"
              style="cursor: pointer;"
              :style="{ opacity: r.pct <= 0 && r.pctEffective > 0 ? 0.65 : 1 }"
              @click="goToTicker(r.t)"
            >
              <td>
                <b>{{ r.t }}</b>
                <span
                  class="shBadge"
                  style="margin-left: 6px; background: var(--inset);"
                  :style="{ color: JENIS_COLORS[r.jenis] || OI_COLORS.muted }"
                >
                  {{ r.jenis === 'Relasi' ? 'Relasi · stake ?' : r.jenis }}
                </span>
                <div class="shSub">{{ truncateText(r.nama, 34) }}</div>
                <div v-if="r.via" class="shSub gpVia">
                  via <b style="color: var(--green);">{{ truncateText(r.via, 78) }}</b>
                  <template v-if="/^Indikatif/.test(r.st)"> · indikatif</template>
                </div>
                <div v-if="r.viaTag" class="shSub" style="color: var(--amber); margin-top: 2px;">
                  {{ r.viaTag }}
                </div>
              </td>
              <td class="num" style="text-align: right;">
                <div>{{ r.pct != null && r.pct > 0 ? fmtPct(r.pct, 2) : '0,00%' }}</div>
                <div
                  v-if="r.pctEffective != null && Math.abs(r.pctEffective - (r.pct || 0)) >= 0.05"
                  class="shSub"
                  style="text-align: right;"
                >
                  efektif total {{ fmtPct(r.pctEffective, 2) }}
                </div>
              </td>
              <td class="num" style="text-align: right;">{{ r.saham ? fmtNum(Math.round(r.saham)) : '—' }}</td>
              <td class="num" style="text-align: right;">{{ r.px ? fmtNum(r.px) : '—' }}</td>
              <td class="num" style="text-align: right;"><b>{{ r.nilai != null ? fmtRupiahShort(r.nilai) : '—' }}</b></td>
              <td style="text-align: right;">
                <template v-if="r.nilai != null">
                  <div class="pfBar"><i :style="{ width: `${Math.max(2, groupPortfolio.total ? (100 * r.nilai) / groupPortfolio.total : 0)}%` }"></i></div>
                  <div class="shSub" style="text-align: right;">{{ fmtPct(groupPortfolio.total ? (100 * r.nilai) / groupPortfolio.total : 0, 1) }}</div>
                </template>
              </td>
            </tr>
            <tr class="pfTot">
              <td><b>Total {{ groupPortfolio.n }} emiten</b></td>
              <td></td>
              <td></td>
              <td></td>
              <td class="num" style="text-align: right;"><b>{{ fmtRupiahShort(groupPortfolio.total) }}</b></td>
              <td class="num" style="text-align: right;"><b>100%</b></td>
            </tr>
          </tbody>
        </table>
      </div>
      <div v-else class="kosongGrafik">Belum ada kepemilikan yang bisa dinilai.</div>

      <div class="shFilter" style="margin: 10px 0 0;">
        <button type="button" class="ovPil" @click="emit('open-group-detail', matchedGroup)">
          Detail &amp; chain of control ↗
        </button>
      </div>
    </template>

    <!-- MODE PORTOFOLIO PEMEGANG / EMITEN -->
    <template v-else>
      <div v-if="subTab && !portfolioData.rows.length" class="kosongGrafik">
        {{ entityInfo.nama }} tidak tercatat memegang ≥1% saham emiten lain pada berkas KSEI.
      </div>
      <template v-else>
        <div class="ovStrip">
          <div class="ovKotak">
            <div class="k">Total nilai portofolio (est.)</div>
            <div class="v">{{ fmtRupiahShort(portfolioData.total) }}</div>
            <div class="n">saham × harga EOD {{ portfolioData.eodDate || '' }}</div>
          </div>
          <div class="ovKotak">
            <div class="k">Emiten dipegang</div>
            <div class="v">{{ portfolioData.rows.length }}</div>
            <div class="n">{{ portfolioData.ctl ? `${portfolioData.ctl} sebagai pengendali` : 'tanpa status pengendali' }}</div>
          </div>
          <div class="ovKotak">
            <div class="k">Posisi terbesar</div>
            <div class="v">{{ portfolioData.rows[0]?.t || '—' }}</div>
            <div class="n">
              <template v-if="portfolioData.rows[0] && portfolioData.total">
                {{ Math.round((100 * (portfolioData.rows[0].nilai || 0)) / portfolioData.total) }}% dari nilai portofolio
              </template>
            </div>
          </div>
          <div class="ovKotak">
            <div class="k">Perubahan posisi</div>
            <div class="v">
              <span :style="{ color: OI_COLORS.green }">{{ portfolioData.naik }}↑</span>
              <span :style="{ color: OI_COLORS.red, marginLeft: '6px' }">{{ portfolioData.turun }}↓</span>
            </div>
            <div class="n">dibanding snapshot sebelumnya</div>
          </div>
        </div>

        <PortfolioValueChart
          v-if="portfolioData.rows.length"
          :active-rows="portfolioData.rows"
          :steps="entitySteps"
          :eod-data="eodData"
        />

        <div v-if="compositionSegments.length" class="lbBox" style="margin-bottom: 14px;">
          <div class="lbBT">Portofolio · komposisi menurut nilai</div>
          <div class="lbBar" style="height: 16px;">
            <i
              v-for="(seg, idx) in compositionSegments"
              :key="idx"
              :style="{ width: `${seg.pct}%`, background: seg.color }"
              :title="`${seg.label} ${seg.pct.toFixed(1)}%`"
            ></i>
          </div>
          <div class="lbLeg">
            <span v-for="(seg, idx) in compositionSegments" :key="idx">
              <i :style="{ background: seg.color }"></i>{{ seg.label }} <b>{{ seg.pct.toFixed(1) }}%</b>
            </span>
          </div>
        </div>

        <div class="lbBox" style="margin-bottom: 14px;">
          <div class="lbBT">Daftar kepemilikan</div>
          <div v-if="!portfolioData.rows.length" class="kosongGrafik">
            Belum ada kepemilikan terungkap untuk pemegang ini.
          </div>
          <div v-else class="tableWrap">
            <table class="tbl pfTbl">
              <thead>
                <tr>
                  <th>Emiten</th>
                  <th style="text-align: right;">Porsi</th>
                  <th style="text-align: right;">Saham</th>
                  <th style="text-align: right;">Harga EOD</th>
                  <th style="text-align: right;">Nilai (est.)</th>
                  <th style="text-align: right;">% portofolio</th>
                  <th style="text-align: right;">Perubahan</th>
                </tr>
              </thead>
              <tbody>
                <tr
                  v-for="(r, idx) in portfolioData.rows"
                  :key="idx"
                  class="pfGo2"
                  style="cursor: pointer;"
                  @click="goToTicker(r.t)"
                >
                  <td>
                    <b>{{ r.t }}</b>
                    <span v-if="r.ctl === 'CONTROLLER'" class="shBadge" style="margin-left: 6px;">Pengendali</span>
                    <span v-else-if="r.ctl" class="shBadge" style="margin-left: 6px; background: var(--amberSoft); color: var(--amber);">Afiliasi</span>
                    <div class="shSub">{{ truncateText(r.emiten, 34) }} · {{ String(r.src || '').replace(/ · \d{4}-\d{2}-\d{2}/, '') }}</div>
                  </td>
                  <td class="num" style="text-align: right;">{{ fmtPct(r.pct, 2) }}</td>
                  <td class="num" style="text-align: right;">{{ fmtNum(r.saham) }}</td>
                  <td class="num" style="text-align: right;">{{ r.px ? fmtNum(r.px) : '—' }}</td>
                  <td class="num" style="text-align: right;"><b>{{ r.nilai != null ? fmtRupiahShort(r.nilai) : '—' }}</b></td>
                  <td style="text-align: right;">
                    <div class="pfBar"><i :style="{ width: `${Math.max(2, portfolioData.total ? (100 * (r.nilai || 0)) / portfolioData.total : 0)}%` }"></i></div>
                    <div class="shSub" style="text-align: right;">{{ fmtPct(portfolioData.total ? (100 * (r.nilai || 0)) / portfolioData.total : 0, 1) }}</div>
                  </td>
                  <td class="num" style="text-align: right;">
                    <span :style="{ color: (ARAH_MAP[r.dir] || ARAH_MAP.FLAT)[1] }">
                      {{ (ARAH_MAP[r.dir] || ARAH_MAP.FLAT)[0] }}
                      <template v-if="r.delta"> {{ r.delta > 0 ? '+' : '−' }}{{ fmtNum(Math.abs(r.delta)) }}</template>
                    </span>
                    <div v-if="r.delta && r.px" class="shSub">
                      {{ fmtDeltaRupiahShort(r.delta * r.px) }}
                    </div>
                  </td>
                </tr>
                <tr class="pfTot">
                  <td><b>Total {{ portfolioData.rows.length }} emiten</b></td>
                  <td></td>
                  <td></td>
                  <td></td>
                  <td class="num" style="text-align: right;"><b>{{ fmtRupiahShort(portfolioData.total) }}</b></td>
                  <td class="num" style="text-align: right;"><b>100%</b></td>
                  <td></td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <div v-if="portfolioData.keluar.length" class="lbBox" style="margin-bottom: 14px;">
          <div class="lbBT">Keluar dari posisi ≥1%</div>
          <div v-for="(c, idx) in portfolioData.keluar" :key="idx" class="lbTem">
            <b>{{ c.ticker }}</b>
            <span style="color: var(--red);">●</span>
            <span>
              menjual hingga di bawah 1% · sebelumnya {{ fmtNum(c.prevShares) }} saham ({{ fmtPct(c.prevPct, 2) }}) ≈
              {{ c.estNilai != null ? fmtRupiahShort(c.estNilai) : '—' }}
            </span>
          </div>
        </div>

        <div v-if="portfolioData.tidak.length" class="lbBox" style="margin-bottom: 14px;">
          <div class="lbBT">Pemilik manfaat (tidak langsung) · tidak masuk total</div>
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
                  v-for="(u, idx) in portfolioData.tidak"
                  :key="idx"
                  class="pfGo2"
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
        </div>

        <div class="ovNote">
          Portofolio hanya mencakup yang terungkap: posisi ≥1% (KSEI) dan direksi/komisaris atau ≥5% di laporan registrasi bulanan. Posisi di bawah 1% tidak terlihat, jadi total adalah batas bawah. Klik baris untuk membuka emitennya.
        </div>
      </template>
    </template>
  </div>
</template>

<style>
.lbSeg { display: inline-flex; background: var(--inset, var(--brand-soft)); border: 1px solid var(--line, var(--brand-border)); border-radius: 7px; overflow: hidden; }
.lbSeg button { background: none; border: 0; color: var(--muted, var(--brand-muted)); font: 600 11.5px var(--sans, inherit); padding: 6px 12px; cursor: pointer; transition: background-color 0.15s ease, color 0.15s ease; }
.lbSeg button:hover:not(:disabled):not(.on) { color: var(--ink, var(--brand-ink)); }
.lbSeg button.on { background: var(--greensoft, var(--status-up-soft)); color: var(--green, var(--status-up)); }
.lbSeg button:disabled { opacity: 0.45; cursor: not-allowed; }
</style>
