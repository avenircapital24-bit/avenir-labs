<script setup>
import { ref, computed, watch } from 'vue';
import {
  rawOwnershipData,
  historyOwnershipData,
  eodData,
  viaData,
  kongloData,
  masterStocks,
  setSelected,
} from '@/Composables/useOwnershipLogic';
import {
  OI_COLORS,
  PF_COLORS,
  JENIS_COLORS,
  fmtNum,
  fmtPct,
  fmtRupiahShort,
  truncateText,
  buildGroupTotalSharesMap,
  buildGroupPortfolio,
  buildKongloGroupPortfolio,
  pfLangkahForGroup,
  getGroupPhoto,
  getTickerLogoUrl,
  buildKongloDirectory,
  isMemberOfKongloGroup,
  computeKongloMove1,
  computePrdReturn,
  fmtDateShortId,
} from '@/Composables/useOwnershipV2Helpers';
import BidirectionalBar from './BidirectionalBar.vue';
import OwnershipDetailModal from './OwnershipDetailModal.vue';
import PortfolioValueChart from './PortfolioValueChart.vue';
import PortfolioDetailPage from './PortfolioDetailPage.vue';

const emit = defineEmits(['navigate-issuer']);

const searchQuery = ref('');
const sortBy = ref('nilai'); // 'nilai' | 'emiten' | 'nama'
const calcMode = ref('L'); // 'L' = Nilai Langsung (tanpa hitung ganda) | 'T' = Look-Through
const openGroups = ref({});
const showAll = ref(false);
const activeModalGroup = ref(null);
const selectedGroupEntity = ref(null);

const GOV_CANONICAL_LABEL = 'Pemerintah Republik Indonesia – BUMN & Danantara';
const GROUP_CANONICAL_NAMES = {
  'PEMERINTAH REPUBLIK INDONESIA': GOV_CANONICAL_LABEL,
  'PEMERINTAH REPUBLIK INDONESIA – BUMN': GOV_CANONICAL_LABEL,
  'PEMERINTAH REPUBLIK INDONESIA - BUMN': GOV_CANONICAL_LABEL,
  'PEMERINTAH REPUBLIK INDONESIA – BUMN & DANANTARA': GOV_CANONICAL_LABEL,
  'PEMERINTAH REPUBLIK INDONESIA - BUMN & DANANTARA': GOV_CANONICAL_LABEL,
  'PEMERINTAH RI / BUMN': GOV_CANONICAL_LABEL,
  'PEMERINTAH RI': GOV_CANONICAL_LABEL,
  'BUMN': GOV_CANONICAL_LABEL,
};

function getCanonicalGroupLabel(label) {
  const norm = String(label || '').trim();
  const up = norm.toUpperCase();
  if (GROUP_CANONICAL_NAMES[up]) return GROUP_CANONICAL_NAMES[up];
  if (up.startsWith('PEMERINTAH REPUBLIK INDONESIA') || up.includes('DANANTARA') || (up.includes('PEMERINTAH') && up.includes('BUMN'))) {
    return GOV_CANONICAL_LABEL;
  }
  return norm;
}

const kongloDir = computed(() =>
  buildKongloDirectory(kongloData.value, rawOwnershipData.value?.entities || {})
);

function findCanonicalDirEntry(label) {
  const target = getCanonicalGroupLabel(label);
  const matches = kongloDir.value.filter(
    (d) => d.label === label || getCanonicalGroupLabel(d.label) === target
  );
  if (!matches.length) return null;
  if (matches.length === 1) return matches[0];
  const tk = {};
  const entSet = new Set();
  const kwSet = new Set();
  matches.forEach((m) => {
    Object.assign(tk, m.tk || {});
    (m.ent || []).forEach((x) => entSet.add(x));
    (m.kw || []).forEach((x) => kwSet.add(x));
  });
  return {
    label: target,
    tk,
    ent: Array.from(entSet),
    kw: Array.from(kwSet),
  };
}

const latestMoveMap = computed(() => {
  const s = rawOwnershipData.value?.monthlyData?.satu || historyOwnershipData.value?.monthlyData?.satu || [];
  if (s.length < 2) return {};
  const res = computeKongloMove1(s, s.length - 2, s.length - 1, kongloDir.value, eodData.value);
  const map = {};
  (res.groups || []).forEach((o) => {
    const canon = getCanonicalGroupLabel(o.g.label);
    if (!map[canon]) {
      map[canon] = { ...o, rows: [...(o.rows || [])] };
    } else {
      map[canon].rows = [...map[canon].rows, ...(o.rows || [])];
    }
    if (canon !== o.g.label) {
      map[o.g.label] = o;
    }
  });
  return map;
});

const latestDateShort = computed(() => {
  const d = rawOwnershipData.value?.stats?.latestDate || '';
  return d ? fmtDateShortId(d) : '';
});

function openGroupDetail(g) {
  const rows = (g?.portfolio?.activeRows || g?.portfolio?.rows || []).filter((r) => r.nilai > 0 && r.saham > 0);
  const dirEntry = findCanonicalDirEntry(g.label);
  selectedGroupEntity.value = {
    key: `G:${g.label}|${calcMode.value}`,
    name: g.label,
    isGroup: true,
    rows,
    tikMap: dirEntry?.tk || null,
    matchFn: dirEntry ? (n) => isMemberOfKongloGroup(dirEntry, n) : null,
  };
}

function focusByGroupName(name) {
  if (!name) return;
  searchQuery.value = name;
  const canon = getCanonicalGroupLabel(name);
  const g = allGroupsList.value.find((x) => x.label === name || x.label === canon);
  if (g) openGroupDetail(g);
}

defineExpose({ focusByGroupName });

const totalSharesMap = computed(() => {
  return buildGroupTotalSharesMap(rawOwnershipData.value);
});

const allGroupsList = computed(() => {
  const data = rawOwnershipData.value;
  if (!data) return [];
  const audits = data.audits || {};
  const entities = data.entities || {};
  const totMap = totalSharesMap.value;
  const kgGroups = kongloData.value?.groups;
  const groupsMeta = data.groups || {};

  let resultList = [];
  if (Array.isArray(kgGroups) && kgGroups.length > 0) {
    resultList = kgGroups.map((kg) => {
      const g = groupsMeta[kg.label] || {};
      const portfolio = buildKongloGroupPortfolio(data, eodData.value, kg, calcMode.value, totMap);
      const issuers = (kg.issuers || []).map((iss) => {
        const ent = entities[`E:${iss.t}`] || {};
        return {
          ticker: iss.t,
          issuer: ent.companyName || ent.name || ent.label || iss.t,
          controllerPct: Number(iss.p) || 0,
          controlLabel: iss.jenis || '—',
          jenis: iss.jenis || '',
        };
      }).sort((a, b) => b.controllerPct - a.controllerPct);

      const uboFallback = kg.label.includes('–')
        ? kg.label.split('–')[1].trim()
        : kg.label.includes('/')
          ? kg.label.split('/')[1].trim()
          : '';
      const tier = g.tier || (g.ubo || uboFallback ? 'A' : 'B');

      return {
        id: g.id || kg.label,
        nama: kg.label,
        label: kg.label,
        ubo: g.ubo || uboFallback || kg.label,
        tier,
        statusUbo: g.statusUbo || 'Master Konglomerasi',
        jenisUbo: g.jenisUbo || 'Konglomerasi / Pengendali',
        jangkar: g.jangkar || (portfolio.activeRows[0]?.t || issuers[0]?.ticker || ''),
        kategori: g.kategori || '',
        prioritas: g.prioritas || '—',
        catatanUbo: g.catatanUbo || '',
        sumberUbo: g.sumberUbo || '',
        issuers,
        jumlah: issuers.length,
        holdings: Array.isArray(g.holdings) ? g.holdings : [],
        manualIssuers: [],
        claims: Array.isArray(g.claims) && g.claims.length
          ? g.claims
          : (kg.rows || []).map((r) => ({
              ticker: r.t,
              holder: r.h,
              legalHolder: r.h,
              pct: r.p,
              directPct: r.ld,
              viaTag: r.viaTag,
            })),
        rantai: Array.isArray(g.rantai) ? g.rantai : [],
        portfolio,
      };
    });
  } else if (data.groups) {
    resultList = Object.entries(data.groups).map(([name, g]) => {
      const rawIssuers = Array.isArray(g.issuers) ? g.issuers : [];
      const issuers = rawIssuers.map((it) => {
        const tkr = typeof it === 'string' ? it : (it.ticker || it.code || '');
        const aud = audits[`E:${tkr}`] || {};
        const ent = entities[`E:${tkr}`] || {};
        const pct = typeof it === 'object' && it.controllerPct != null ? it.controllerPct : (aud.top1 || 0);
        return {
          ticker: tkr,
          issuer: (typeof it === 'object' && it.issuer) || ent.label || tkr,
          controllerPct: Number(pct) || 0,
          controlLabel: (typeof it === 'object' && it.controlLabel) || aud.controlLabel || '—',
          jenis: (typeof it === 'object' && it.jenis) || '',
        };
      }).sort((a, b) => b.controllerPct - a.controllerPct);

      const tier = g.tier || (g.ubo ? 'A' : 'C');
      const groupObj = {
        id: g.id || name,
        nama: name,
        label: g.label || name,
        ubo: g.ubo || g.controller || 'Belum diverifikasi',
        tier,
        statusUbo: g.statusUbo || (tier === 'A' ? 'UBO eksplisit' : 'Induk korporasi / tokoh terkait'),
        jenisUbo: g.jenisUbo || '—',
        jangkar: g.jangkar || (issuers[0]?.ticker || ''),
        kategori: g.kategori || g.sector || '',
        prioritas: g.prioritas || '—',
        catatanUbo: g.catatanUbo || g.note || '',
        sumberUbo: g.sumberUbo || '',
        issuers,
        jumlah: issuers.length,
        holdings: Array.isArray(g.holdings) ? g.holdings : [],
        manualIssuers: Array.isArray(g.manualIssuers) ? g.manualIssuers : [],
        claims: Array.isArray(g.claims) ? g.claims : (Array.isArray(g.holdings) ? g.holdings : []),
        rantai: Array.isArray(g.rantai) ? g.rantai : [],
      };

      const basePf = buildGroupPortfolio(data, eodData.value, viaData.value, groupObj, totMap);
      const activeRows = basePf.rows.filter((r) => r.pct != null && r.pct > 0);
      return {
        ...groupObj,
        portfolio: {
          ...basePf,
          activeRows,
          terkendaliCount: activeRows.filter((r) => r.jenis === 'Terkendali').length,
          terkendaliTotal: activeRows.filter((r) => r.jenis === 'Terkendali').reduce((a, r) => a + (r.nilai || 0), 0),
        },
      };
    });
  }

  // Konsolidasi grup duplikat / alias kanonikal (misal Pemerintah RI / BUMN)
  // dan kecualikan Lo Kheng Hong (dipindahkan ke Smart Money)
  const mergedMap = new Map();
  resultList.forEach((item) => {
    const canonLabel = getCanonicalGroupLabel(item.label || item.nama);
    if (/^lo\s+kheng\s+hong$/i.test(canonLabel)) return;
    if (!mergedMap.has(canonLabel)) {
      mergedMap.set(canonLabel, {
        ...item,
        nama: canonLabel,
        label: canonLabel,
      });
      return;
    }

    // Gabungkan emiten & portofolio jika label kanonikal sama
    const existing = mergedMap.get(canonLabel);
    const existingTickers = new Set(existing.issuers.map((i) => i.ticker));
    item.issuers.forEach((iss) => {
      if (!existingTickers.has(iss.ticker)) {
        existing.issuers.push(iss);
        existingTickers.add(iss.ticker);
      }
    });
    existing.jumlah = existing.issuers.length;

    // Gabungkan activeRows portofolio
    const pfRowsMap = new Map();
    (existing.portfolio.rows || []).forEach((r) => pfRowsMap.set(r.t, { ...r }));
    (item.portfolio.rows || []).forEach((r) => {
      if (!pfRowsMap.has(r.t)) {
        pfRowsMap.set(r.t, { ...r });
      } else {
        const prev = pfRowsMap.get(r.t);
        const pEff = Math.min(100, (prev.pctEffective || prev.pct || 0) + (r.pctEffective || r.pct || 0));
        const pDir = Math.min(pEff, (prev.pctDirect || 0) + (r.pctDirect || 0));
        prev.pctEffective = pEff;
        prev.pctDirect = pDir;
        prev.pct = calcMode.value === 'L' ? pDir : pEff;
        const tot = totMap[r.t]?.v || null;
        if (tot && prev.px) {
          prev.saham = (tot * prev.pct) / 100;
          prev.nilai = prev.saham * prev.px;
        }
      }
    });

    const combinedRows = Array.from(pfRowsMap.values());
    const combinedActive = combinedRows.filter((r) => r.pct > 0).sort((a, b) => (b.nilai || 0) - (a.nilai || 0));
    const combinedTotal = combinedActive.reduce((a, r) => a + (r.nilai || 0), 0);
    const combinedTerkendali = combinedActive.filter((r) => r.jenis === 'Terkendali');

    existing.portfolio = {
      ...existing.portfolio,
      rows: combinedRows,
      activeRows: combinedActive,
      total: combinedTotal,
      terkendaliCount: combinedTerkendali.length,
      terkendaliTotal: combinedTerkendali.reduce((a, r) => a + (r.nilai || 0), 0),
      n: combinedActive.length,
    };
  });

  return Array.from(mergedMap.values());
});

function getGroupSteps(g) {
  return pfLangkahForGroup(rawOwnershipData.value, g.portfolio);
}

const GP_DONUT_COLORS = ['#3B82F6', '#EF4444', '#F97316', '#6089C9', '#C76B6B', '#CC8854', '#8CA7D6', '#D49494', '#D9AA82'];

function getGroupInitials(label) {
  const parts = String(label || '')
    .replace(/\b(Group|Keluarga|Family|PT|Tbk)\b/gi, ' ')
    .replace(/[^A-Za-z0-9\s]/g, ' ')
    .trim()
    .split(/\s+/)
    .filter(Boolean);
  if (!parts.length) return 'GR';
  if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase();
  return (parts[0][0] + parts[1][0]).toUpperCase();
}

function getGroupDonutArcs(g) {
  const raw = g?.portfolio?.activeRows || g?.portfolio?.rows || [];
  const rows = [...raw].sort((a, b) => (b.nilai || 0) - (a.nilai || 0));
  const tot = g?.portfolio?.total || 0;
  if (!rows.length || !tot) return [];
  const R = 44;
  const C = 2 * Math.PI * R;
  let offset = 0;
  return rows.slice(0, 7).map((r, i) => {
    const frac = Math.max(0.01, (r.nilai || 0) / tot);
    const len = frac * C;
    const arc = {
      ticker: r.t,
      color: GP_DONUT_COLORS[i % GP_DONUT_COLORS.length],
      dashArray: `${len.toFixed(2)} ${(C - len).toFixed(2)}`,
      dashOffset: (-offset).toFixed(2),
    };
    offset += len;
    return arc;
  });
}

const failedLogos = ref({});

function getGroupDonutLogos(g) {
  const rows = g?.portfolio?.activeRows || g?.portfolio?.rows || [];
  const tot = g?.portfolio?.total || 0;
  if (!rows.length || !tot) return [];
  const ms = masterStocks.value || {};
  let cum = 0;
  return rows.slice(0, 6).map((r) => {
    const frac = Math.max(0.01, (r.nilai || 0) / tot);
    const mid = cum + frac / 2;
    cum += frac;
    if (frac < 0.05) return null;
    const ang = mid * 2 * Math.PI - Math.PI / 2;
    const radPct = 40;
    return {
      ticker: r.t,
      logo: getTickerLogoUrl(r.t, ms),
      left: `${(50 + Math.cos(ang) * radPct).toFixed(1)}%`,
      top: `${(50 + Math.sin(ang) * radPct).toFixed(1)}%`,
    };
  }).filter(Boolean);
}

const gpRetCache = new Map();
watch([rawOwnershipData, historyOwnershipData, eodData], () => {
  gpRetCache.clear();
});
function getGroupReturnPct(g) {
  const rows = g?.portfolio?.activeRows || g?.portfolio?.rows || [];
  const tot = g?.portfolio?.total || 0;
  if (!rows.length || !tot || !eodData.value?.days?.length) return null;
  const cKey = `${g.label}|${calcMode.value}|${tot}`;
  if (gpRetCache.has(cKey)) return gpRetCache.get(cKey);
  const dirEntry = findCanonicalDirEntry(g.label);
  const entityObj = {
    key: `G:${g.label}`,
    name: g.label,
    isGroup: true,
    tikMap: dirEntry?.tk || null,
    matchFn: dirEntry ? (n) => isMemberOfKongloGroup(dirEntry, n) : null,
  };
  const r = computePrdReturn(entityObj, rows, rawOwnershipData.value, historyOwnershipData.value, eodData.value);
  gpRetCache.set(cKey, r);
  return r;
}

const totalAllGroupsValue = computed(() => {
  return allGroupsList.value.reduce((a, g) => a + (g.portfolio.total || 0), 0);
});

const filteredGroups = computed(() => {
  const q = searchQuery.value.trim().toLowerCase();
  let list = allGroupsList.value;

  if (q) {
    list = list.filter((g) => {
      const hay = `${g.label} ${g.ubo} ${g.portfolio.rows.map((r) => `${r.t} ${r.nama}`).join(' ')}`.toLowerCase();
      return hay.includes(q);
    });
  }

  const sorted = [...list];
  if (sortBy.value === 'emiten') {
    sorted.sort((a, b) => b.portfolio.n - a.portfolio.n || b.portfolio.total - a.portfolio.total);
  } else if (sortBy.value === 'nama') {
    sorted.sort((a, b) => a.label.localeCompare(b.label));
  } else {
    sorted.sort((a, b) => b.portfolio.total - a.portfolio.total || b.portfolio.n - a.portfolio.n);
  }
  return sorted;
});

const visibleGroups = computed(() => {
  return showAll.value ? filteredGroups.value : filteredGroups.value.slice(0, 30);
});

const modalBarItems = computed(() => {
  const g = activeModalGroup.value;
  if (!g) return [];
  return g.issuers.slice(0, 18).map((i) => ({
    label: i.ticker,
    sub: truncateText(i.issuer, 28),
    value: i.controllerPct || 0,
    teks: `${(i.controllerPct || 0).toFixed(2)}%`,
    warna: i.controllerPct >= 50 ? OI_COLORS.green : i.controllerPct >= 20 ? OI_COLORS.amber : OI_COLORS.blue,
    meta: i,
  }));
});

function toggleGroup(label) {
  openGroups.value = {
    ...openGroups.value,
    [label]: !openGroups.value[label],
  };
}

function getCompositionSegments(portfolio) {
  const tot = portfolio.total;
  if (!tot) return [];
  const srcRows = portfolio.activeRows || portfolio.rows.filter((r) => (r.nilai || 0) > 0);
  const top = srcRows.slice(0, 7);
  const topSum = top.reduce((a, r) => a + (r.nilai || 0), 0);
  const lain = tot - topSum;
  const bag = top.map((r, i) => ({
    label: r.t,
    nilai: r.nilai || 0,
    pct: (100 * (r.nilai || 0)) / tot,
    color: PF_COLORS[i % PF_COLORS.length],
  }));
  if (lain > 0.5) {
    bag.push({ label: 'Lainnya', nilai: lain, pct: (100 * lain) / tot, color: '#6E7B73' });
  }
  return bag;
}

function jumpToIssuer(ticker) {
  activeModalGroup.value = null;
  setSelected(`E:${ticker}`);
  emit('navigate-issuer', ticker);
}
</script>

<template>
  <div class="p-4">
    <!-- Header Bergaya Portofolio -->
    <div class="lbHead">
      <div>
        <div class="lbT">Grup Konglomerasi</div>
        <!-- <div class="lbS">
          {{ fmtNum(allGroupsList.length) }} grup · portofolio stake grup di emiten (terkendali ≥20%, diduga afiliasi, minor 1–20%, manual) · nilai = stake × harga EOD terakhir
        </div> -->
      </div>
    </div>

    <!-- Search & Sort Bar -->
    <div class="gpBar">
      <input
        v-model="searchQuery"
        class="gpIn"
        placeholder="Cari grup, UBO, atau kode emiten…"
        @input="showAll = false"
      />
      <div class="shFilter" style="margin: 0; display: flex; gap: 6px; flex-wrap: wrap;">
        <button type="button" class="ovPil" :class="{ on: sortBy === 'nilai' }" @click="sortBy = 'nilai'">
          Nilai terbesar
        </button>
        <button type="button" class="ovPil" :class="{ on: sortBy === 'emiten' }" @click="sortBy = 'emiten'">
          Emiten terbanyak
        </button>
        <span style="width: 1px; background: var(--line, rgba(255,255,255,0.1)); margin: 2px 2px;"></span>
        <button
          type="button"
          class="ovPil"
          :class="{ on: calcMode === 'L' }"
          title="Tanpa hitung ganda kepemilikan lewat anak usaha tercatat"
          @click="calcMode = 'L'"
        >
          Nilai Langsung
        </button>
        <button
          type="button"
          class="ovPil"
          :class="{ on: calcMode === 'T' }"
          title="Hitung penuh kepemilikan efektif berjenjang"
          @click="calcMode = 'T'"
        >
          Look-Through
        </button>
      </div>
    </div>

    <div class="ovNote" style="margin: 0 0 12px;">
      Jumlah seluruh grup ≈ <b>{{ fmtRupiahShort(totalAllGroupsValue) }}</b>
      ({{ calcMode === 'L' ? 'mode Nilai Langsung tanpa hitung ganda anak tercatat' : 'mode Look-Through efektif penuh' }}).
      Saham setara = porsi × total saham emiten (turunan KSEI) × harga penutupan EOD. Klik grup untuk membuka grafik &amp; portofolionya, klik emiten untuk membuka kartunya.
    </div>

    <!-- Daftar Kartu Konglomerasi: 4 Kolom -->
    <div v-if="!visibleGroups.length" class="kosongGrafik">
      Tidak ada grup yang cocok.
    </div>
    <div v-else class="gpGrid">
      <div
        v-for="g in visibleGroups"
        :key="g.id"
        class="groupCard gpCard"
        :class="{ open: !!openGroups[g.label] }"
      >
        <div class="gpSmCard" @click="openGroupDetail(g)">
          <div class="gpSmL">
            <div class="gpSmT">Portofolio {{ g.label }}</div>
            <div v-if="getGroupReturnPct(g) != null" class="gpSmRetRow">
              <span class="gpSmRet num" :style="{ color: getGroupReturnPct(g) >= 0 ? 'var(--green)' : 'var(--red)' }">
                {{ getGroupReturnPct(g) >= 0 ? '+' : '' }}{{ getGroupReturnPct(g).toFixed(2).replace('.', ',') }}%
              </span>
              <span class="gpSmRl">Return 1 Thn</span>
            </div>
            <div class="gpSmSub">
              {{ g.portfolio.n }} emiten ·
              <b class="gpSmVal">{{ g.portfolio.total ? fmtRupiahShort(g.portfolio.total) : '—' }}</b>
              <template v-if="g.ubo"> · {{ g.ubo }}</template>
            </div>
            <div v-if="latestMoveMap[g.label]?.rows?.length" class="gpChs">
              <div v-for="(mv, mIdx) in latestMoveMap[g.label].rows.slice(0, 2)" :key="mIdx" class="gpCh">
                <b>{{ mv.t }}</b>
                <span class="num">{{ mv.dp != null ? `${mv.dp > 0 ? '+' : '−'}${Math.abs(mv.dp).toFixed(2).replace('.', ',')}%` : '—' }}</span>
                <span :style="{ color: mv.ds > 0 ? 'var(--green)' : 'var(--red)', fontWeight: 600 }">{{ mv.jenis }}</span>
              </div>
            </div>
            <div v-else class="gpSmSub" style="margin-top: 8px;">
              Tidak ada perubahan di periode terakhir
            </div>
            <div v-if="latestDateShort" class="gpUpd">Diperbarui {{ latestDateShort }}</div>
          </div>
          <div class="gpSmDn">
            <svg viewBox="0 0 120 120">
              <circle cx="60" cy="60" r="44" fill="none" stroke="var(--card2, #16241d)" stroke-width="20" />
              <circle
                v-for="arc in getGroupDonutArcs(g)"
                :key="arc.ticker"
                cx="60"
                cy="60"
                r="44"
                fill="none"
                :stroke="arc.color"
                stroke-width="20"
                :stroke-dasharray="arc.dashArray"
                :stroke-dashoffset="arc.dashOffset"
                transform="rotate(-90 60 60)"
              />
            </svg>
            <img
              v-if="getGroupPhoto(g.label)"
              class="gpSmAvImg"
              :src="getGroupPhoto(g.label)"
              :alt="g.label"
            />
            <div v-else class="gpSmAvC">{{ getGroupInitials(g.label) }}</div>
            <div
              v-for="lg in getGroupDonutLogos(g)"
              :key="lg.ticker"
              class="gpSmLg"
              :style="{ left: lg.left, top: lg.top }"
              :title="lg.ticker"
            >
              <img
                v-if="lg.logo && !failedLogos[lg.ticker]"
                :src="lg.logo"
                :alt="lg.ticker"
                @error="failedLogos[lg.ticker] = true"
              />
              <span v-else>{{ lg.ticker.slice(0, 2) }}</span>
            </div>
          </div>
        </div>

        <!-- Expanded Body -->
        <div v-if="openGroups[g.label]" class="gpBody">
          <div class="ovStrip">
            <div class="ovKotak">
              <div class="k">Total nilai kepemilikan (est.)</div>
              <div class="v">{{ fmtRupiahShort(g.portfolio.total) }}</div>
              <div class="n">
                <template v-if="calcMode === 'L' && g.portfolio.totalLookThrough && Math.abs(g.portfolio.totalLookThrough - g.portfolio.total) > 1e8">
                  langsung · look-through {{ fmtRupiahShort(g.portfolio.totalLookThrough) }}
                </template>
                <template v-else>
                  stake grup × harga EOD
                </template>
              </div>
            </div>
            <div class="ovKotak">
              <div class="k">Emiten</div>
              <div class="v">{{ g.portfolio.n }}</div>
              <div class="n">
                {{ g.portfolio.terkendaliCount ?? g.portfolio.rows.filter((r) => r.jenis === 'Terkendali').length }} terkendali ·
                {{ (g.portfolio.activeRows || g.portfolio.rows).filter((r) => r.jenis === 'Signifikan').length }} signifikan
                <template v-if="g.portfolio.relasi">
                  · +{{ g.portfolio.relasi }} tercermin di induk
                </template>
              </div>
            </div>
            <div class="ovKotak">
              <div class="k">Nilai emiten terkendali</div>
              <div class="v">
                {{ fmtRupiahShort(g.portfolio.terkendaliTotal ?? g.portfolio.rows.filter((r) => r.jenis === 'Terkendali').reduce((a, r) => a + (r.nilai || 0), 0)) }}
              </div>
              <div class="n">
                {{
                  g.portfolio.total
                    ? `${Math.round((100 * (g.portfolio.terkendaliTotal ?? g.portfolio.rows.filter((r) => r.jenis === 'Terkendali').reduce((a, r) => a + (r.nilai || 0), 0))) / g.portfolio.total)}%`
                    : '0%'
                }} dari total
              </div>
            </div>
            <div class="ovKotak">
              <div class="k">Posisi terbesar</div>
              <div class="v">{{ (g.portfolio.activeRows || g.portfolio.rows)[0]?.t || '—' }}</div>
              <div class="n">
                <template v-if="(g.portfolio.activeRows || g.portfolio.rows)[0] && g.portfolio.total">
                  {{ Math.round((100 * ((g.portfolio.activeRows || g.portfolio.rows)[0].nilai || 0)) / g.portfolio.total) }}% dari total
                </template>
              </div>
            </div>
          </div>

          <PortfolioValueChart
            v-if="(g.portfolio.activeRows || g.portfolio.rows).length"
            :active-rows="g.portfolio.activeRows || g.portfolio.rows"
            :steps="getGroupSteps(g)"
            :eod-data="eodData"
          />

          <div v-if="g.portfolio.total" class="lbBox" style="margin-top: 10px;">
            <div class="lbBT">Komposisi menurut nilai</div>
            <div class="lbBar" style="height: 16px;">
              <i
                v-for="(seg, idx) in getCompositionSegments(g.portfolio)"
                :key="idx"
                :style="{ width: `${seg.pct}%`, background: seg.color }"
                :title="`${seg.label} ${seg.pct.toFixed(1)}%`"
              ></i>
            </div>
            <div class="lbLeg">
              <span v-for="(seg, idx) in getCompositionSegments(g.portfolio)" :key="idx">
                <i :style="{ background: seg.color }"></i>{{ seg.label }} <b>{{ seg.pct.toFixed(1) }}%</b>
              </span>
            </div>
          </div>

          <div v-if="g.portfolio.rows.length" class="tableWrap" style="margin-top: 12px;">
            <table class="tbl pfTbl">
              <thead>
                <tr>
                  <th>Emiten</th>
                  <th style="text-align: right;">Porsi grup</th>
                  <th style="text-align: right;">Nilai (est.)</th>
                  <th style="text-align: right;">% portofolio</th>
                </tr>
              </thead>
              <tbody>
                <tr
                  v-for="(r, idx) in g.portfolio.rows"
                  :key="idx"
                  class="pfGo2"
                  style="cursor: pointer;"
                  :style="{ opacity: r.pct <= 0 && r.pctEffective > 0 ? 0.65 : 1 }"
                  @click="jumpToIssuer(r.t)"
                >
                  <td>
                    <b>{{ r.t }}</b>
                    <span
                      class="shBadge"
                      style="margin-left: 6px; background: var(--inset, rgba(255, 255, 255, 0.05));"
                      :style="{ color: JENIS_COLORS[r.jenis] || 'var(--muted)' }"
                    >
                      {{ r.jenis === 'Relasi' ? 'Relasi · stake ?' : r.jenis }}
                    </span>
                    <div class="shSub">{{ truncateText(r.nama, 34) }}</div>
                    <div v-if="r.via" class="shSub gpVia">
                      via <b style="color: var(--green, #35D68F);">{{ truncateText(r.via, 78) }}</b>
                      <template v-if="/^Indikatif/.test(r.st)"> · indikatif</template>
                    </div>
                    <div v-if="r.viaTag" class="shSub" style="color: var(--amber, #E9B44C); margin-top: 2px;">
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
                      <div class="pfBar">
                        <i :style="{ width: `${Math.max(2, g.portfolio.total ? (100 * r.nilai) / g.portfolio.total : 0)}%` }"></i>
                      </div>
                      <div class="shSub" style="text-align: right;">
                        {{ fmtPct(g.portfolio.total ? (100 * r.nilai) / g.portfolio.total : 0, 1) }}
                      </div>
                    </template>
                  </td>
                </tr>
                <tr class="pfTot">
                  <td><b>Total {{ g.portfolio.n }} emiten</b></td>
                  <td></td>
                  <td></td>
                  <td></td>
                  <td class="num" style="text-align: right;"><b>{{ fmtRupiahShort(g.portfolio.total) }}</b></td>
                  <td class="num" style="text-align: right;"><b>100%</b></td>
                </tr>
              </tbody>
            </table>
          </div>
          <div v-else class="kosongGrafik">Belum ada kepemilikan yang bisa dinilai.</div>

          <div class="shFilter" style="margin: 10px 0 0;">
            <button type="button" class="ovPil" @click.stop="activeModalGroup = g">
              Detail &amp; chain of control ↗
            </button>
          </div>
          <div class="lbMeta" style="margin: 10px 0 0;">
            <span v-if="g.ubo">UBO: <b>{{ g.ubo }}</b></span>
            <span v-if="g.statusUbo"> · {{ g.statusUbo }}</span>
            <span v-if="g.catatanUbo"> · {{ g.catatanUbo }}</span>
            <span v-if="g.sumberUbo">
              · <a :href="g.sumberUbo" target="_blank" rel="noopener" style="color: var(--green);">sumber UBO ↗</a>
            </span>
          </div>
        </div>
      </div>

      <button
        v-if="!showAll && filteredGroups.length > visibleGroups.length"
        type="button"
        class="ovPil"
        style="margin: 10px 0;"
        @click="showAll = true"
      >
        Tampilkan semua {{ filteredGroups.length }} grup
      </button>
    </div>

    <!-- Modal Rincian Grup (Detail & chain of control) -->
    <OwnershipDetailModal
      :open="!!activeModalGroup"
      :title="activeModalGroup?.label || ''"
      @close="activeModalGroup = null"
    >
      <template v-if="activeModalGroup">
        <div class="ovModalGrid">
          <div class="ovRinci"><div class="k">Identitas terkait</div><div class="v">{{ activeModalGroup.ubo }}</div></div>
          <div class="ovRinci"><div class="k">Tingkat bukti</div><div class="v">{{ activeModalGroup.statusUbo }}</div></div>
          <div class="ovRinci"><div class="k">Jenis</div><div class="v">{{ activeModalGroup.jenisUbo || '—' }}</div></div>
          <div class="ovRinci"><div class="k">Emiten jangkar</div><div class="v">{{ activeModalGroup.jangkar || '—' }}</div></div>
          <div class="ovRinci"><div class="k">Kategori</div><div class="v">{{ activeModalGroup.kategori || '—' }}</div></div>
          <div class="ovRinci"><div class="k">Prioritas verifikasi</div><div class="v">{{ activeModalGroup.prioritas || '—' }}</div></div>
          <div v-if="activeModalGroup.catatanUbo" class="ovRinci" style="grid-column: 1 / -1;">
            <div class="k">Catatan UBO / Rantai</div>
            <div class="v" style="font-weight: 400; font-size: 12px;">{{ activeModalGroup.catatanUbo }}</div>
          </div>
        </div>

        <div class="ovChart">
          <div class="ovChartHead">
            Porsi pemegang terbesar tiap emiten
            <span>klik baris untuk buka emiten</span>
          </div>
          <BidirectionalBar
            :items="modalBarItems"
            :limit="18"
            :clickable="true"
            @select="(item) => { if (item.meta) jumpToIssuer(item.meta.ticker); }"
          />
        </div>

        <div v-if="activeModalGroup.claims && activeModalGroup.claims.length" class="ovChart" style="margin-top: 12px;">
          <div class="ovChartHead">
            Klaim kepemilikan bersumber &amp; chain of control
            <span>{{ activeModalGroup.claims.length }} catatan riset</span>
          </div>
          <div style="display: flex; flex-direction: column; gap: 6px; padding: 6px 0;">
            <div
              v-for="(c, cIdx) in activeModalGroup.claims"
              :key="cIdx"
              style="display: grid; grid-template-columns: 64px minmax(140px, 1.4fr) 74px 92px minmax(110px, 1fr) minmax(160px, 1.5fr); gap: 8px; align-items: center; padding: 8px 10px; border-radius: 6px; background: var(--inset, rgba(255,255,255,0.025)); border: 1px solid var(--line, rgba(255,255,255,0.06)); font-size: 11px; cursor: pointer;"
              @click="jumpToIssuer(c.ticker)"
            >
              <b style="color: var(--green);">{{ c.ticker }}</b>
              <span style="color: var(--ink); overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                {{ c.legalHolder || c.holder || '—' }}
              </span>
              <span class="num" style="text-align: right; font-weight: 700; color: var(--ink);">
                {{ c.pct != null ? fmtPct(c.pct) : '—' }}
              </span>
              <span class="num" style="color: var(--muted); font-size: 10px;">
                {{ c.date || '—' }}
              </span>
              <span style="color: var(--ink2);">
                {{ c.relationType || '—' }}
              </span>
              <span style="color: var(--muted); font-size: 10px; line-height: 1.3;">
                {{ truncateText(c.auditStatus || c.chainNote || c.sourceSheet || '—', 72) }}
              </span>
            </div>
          </div>
        </div>

        <div class="tableWrap">
          <table class="tbl">
            <thead>
              <tr>
                <th>Emiten</th>
                <th>Nama</th>
                <th style="text-align: right;">Pemegang terbesar</th>
                <th>Struktur kendali</th>
              </tr>
            </thead>
            <tbody>
              <tr
                v-for="it in activeModalGroup.issuers"
                :key="it.ticker"
                style="cursor: pointer;"
                @click="jumpToIssuer(it.ticker)"
              >
                <td><b :style="{ color: OI_COLORS.green }">{{ it.ticker }}</b></td>
                <td>{{ truncateText(it.issuer, 44) }}</td>
                <td class="num" style="text-align: right; font-weight: 700;">
                  {{ it.controllerPct ? fmtPct(it.controllerPct) : '—' }}
                </td>
                <td>{{ it.controlLabel || '—' }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </template>
    </OwnershipDetailModal>

    <PortfolioDetailPage
      :entity="selectedGroupEntity"
      @close="selectedGroupEntity = null"
      @navigate-issuer="jumpToIssuer"
    />
  </div>
</template>

<style>
.gpBar { display: flex; gap: 10px; align-items: center; flex-wrap: wrap; margin: 10px 0; }
.gpIn { flex: 1 1 220px; min-width: 0; background: var(--card, #0C1511); border: 1px solid var(--line, #1E2925); color: var(--ink, #E8F2EB); border-radius: 9px; padding: 9px 12px; font-size: 13px; }
.gpIn::placeholder { color: var(--muted, #7c8b84); }
.gpGrid { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 12px; align-items: start; }
.gpChs { margin-top: 10px; display: flex; flex-direction: column; gap: 4px; }
.gpCh { display: flex; align-items: center; gap: 8px; font-size: 11.5px; color: var(--ink2, #c7d6cd); }
.gpCh b { color: var(--ink, #ECF3EE); }
.gpUpd { margin-top: 10px; font-size: 11px; color: var(--muted, #6b7d75); }
.gpSmAvImg { position: absolute; left: 50%; top: 50%; width: 56px; height: 56px; margin: -28px 0 0 -28px; border-radius: 50%; object-fit: cover; object-position: center 20%; border: 1px solid var(--line2, #263d31); background: #fff; }
@media (max-width: 1024px) { .gpGrid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
@media (max-width: 600px) { .gpGrid { grid-template-columns: 1fr; } }
.gpCard { background: var(--card, #0f1513); border: 1px solid var(--line, #1E2925); border-radius: 14px; padding: 0; overflow: hidden; }
.gpCard.open { grid-column: 1 / -1; border-color: var(--green2, rgba(70, 196, 110, .4)); }
.gpSmCard { display: flex; justify-content: space-between; gap: 12px; padding: 18px 18px 16px; cursor: pointer; }
.gpSmCard:hover { background: var(--greensoft, rgba(70, 196, 110, 0.03)); }
.gpSmL { min-width: 0; flex: 1; display: flex; flex-direction: column; }
.gpSmT { font-weight: 700; font-size: 16px; color: var(--ink, #edede8); line-height: 1.25; }
.gpSmRetRow { margin-top: 6px; display: flex; align-items: baseline; gap: 6px; }
.gpSmRet { font-weight: 700; font-size: 20px; }
.gpSmRl { font-size: 12.5px; color: var(--muted, #7c8b84); }
.gpSmSub { font-size: 11.5px; color: var(--muted, #6b8077); margin-top: 4px; }
.gpSmVal {
  color: var(--ink, #e8f2eb);
  font-weight: 700;
  font-size: 12px;
  background: var(--greensoft, rgba(53, 214, 143, 0.13));
  border: 1px solid var(--line2, rgba(53, 214, 143, 0.28));
  padding: 1px 6px;
  border-radius: 5px;
}
.gpSmDn { position: relative; width: 120px; height: 120px; flex: none; align-self: center; }
.gpSmDn svg { width: 100%; height: 100%; display: block; }
.gpSmAvC { position: absolute; left: 50%; top: 50%; width: 56px; height: 56px; margin: -28px 0 0 -28px; border-radius: 50%; background: var(--card2, #101a16); border: 1px solid var(--line, #263d31); display: flex; align-items: center; justify-content: center; color: var(--green, #46c46e); font-weight: 700; font-size: 16px; }
.gpSmLg { position: absolute; width: 21px; height: 21px; margin: -10.5px 0 0 -10.5px; border-radius: 50%; background: #fff; display: flex; align-items: center; justify-content: center; overflow: hidden; font-weight: 700; font-size: 8px; color: #16201c; border: 1px solid var(--line2, #0b1210); }
.gpSmLg img { width: 100%; height: 100%; object-fit: contain; }
.gpHead { display: flex; align-items: center; gap: 12px; cursor: pointer; }
.gpNm { flex: 1; min-width: 0; }
.gpT { font-size: 14.5px; font-weight: 700; color: var(--ink, #E8F2EB); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.gpNum { text-align: right; flex-shrink: 0; }
.gpV { font-size: 15px; font-weight: 700; color: var(--green, #46C46E); }
.gpMini { height: 6px !important; margin: 10px 0 0; }
.gpBody { margin-top: 12px; border-top: 1px solid var(--line, #1E2925); padding: 12px 16px 16px; min-width: 0; }
.gpBody .tableWrap { width: 100%; max-width: 100%; overflow-x: auto; -webkit-overflow-scrolling: touch; }
.gpVia { margin-top: 2px; line-height: 1.35; white-space: normal; }
.gpVia b { color: var(--green, #46C46E); font-weight: 600; }
.lbBar { display: flex; height: 10px; border-radius: 5px; overflow: hidden; background: var(--card2, #131c18); gap: 1px; }
.lbBar i { display: block; height: 100%; }
.lbLeg { display: flex; flex-wrap: wrap; gap: 10px 14px; margin-top: 8px; font-size: 11.5px; color: var(--muted, #9fb0a8); }
.lbLeg span { display: inline-flex; align-items: center; gap: 6px; }
.lbLeg i { display: inline-block; width: 8px; height: 8px; border-radius: 2px; }
.pfBar { height: 6px; background: var(--card2, #1a2320); border-radius: 3px; overflow: hidden; min-width: 70px; }
.pfBar i { display: block; height: 100%; background: var(--green, #46C46E); }
.pfTot td { border-top: 1px solid var(--line2, #2a3733); background: var(--inset, rgba(255, 255, 255, .02)); }
</style>
