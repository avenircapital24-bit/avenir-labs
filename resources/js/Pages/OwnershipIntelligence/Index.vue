<script setup>
import { ref, computed, watch, onMounted, onUnmounted, nextTick } from 'vue';
import { Head } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import AppLoader from '@/Components/AppLoader.vue';

import {
  loadOwnershipData,
  dataLoaded,
  loadError,
  dataEmpty,
  rawOwnershipData,
  selectedKey,
  setSelected,
} from '@/Composables/useOwnershipLogic';
import { OI_COLORS, fmtNum, fmtPct, parseDateSortable } from '@/Composables/useOwnershipV2Helpers';

import SelectorPanel from './Components/SelectorPanel.vue';
import PemegangSahamPane from './Components/PemegangSahamPane.vue';
import GroupPaneV2 from './Components/GroupPaneV2.vue';
import InsiderPaneV2 from './Components/InsiderPaneV2.vue';
import Perubahan1PctPane from './Components/Perubahan1PctPane.vue';
import Perubahan5PctPane from './Components/Perubahan5PctPane.vue';
import RadarKepemilikanGlobal from './Components/RadarKepemilikanGlobal.vue';
import OwnershipDetailModal from './Components/OwnershipDetailModal.vue';

const props = defineProps({
  dataUrl: String,
  historyUrl: String,
  lbreUrl: String,
  eodUrl: String,
  bare: { type: Boolean, default: false },
});

const currentTab = ref('shPane'); // 'shPane' | 'groupPane' | 'insPane' | 'ch1Pane' | 'ch5Pane'
const shPaneRef = ref(null);
const loadProgress = ref(15);
const showSumberModal = ref(false);
let progressInterval = null;

const sumberSummary = computed(() => {
  const data = rawOwnershipData.value || {};
  const stats = data.stats || {};
  const auditsObj = data.audits || {};
  const auditList = Object.entries(auditsObj).map(([k, a]) => ({
    ticker: k.replace(/^E:/, ''),
    issuer: (data.entities || {})[k]?.name || k.replace(/^E:/, ''),
    coverage: a?.coverage ?? 0,
    residual: a?.residual ?? 0,
    hhi: a?.hhi ?? 0,
    floatProxy: a?.floatProxy ?? 0,
    controlLabel: a?.controlLabel || '—',
  }));
  const count = auditList.length || 1;
  const avgCoverage = auditList.reduce((s, x) => s + Number(x.coverage || 0), 0) / count;
  const avgResidual = auditList.reduce((s, x) => s + Number(x.residual || 0), 0) / count;
  const avgHhi = auditList.reduce((s, x) => s + Number(x.hhi || 0), 0) / count;
  const highResidualAudits = [...auditList]
    .sort((a, b) => b.residual - a.residual)
    .slice(0, 12);

  const groupsObj = data.groups || {};
  const chainRows = Object.entries(groupsObj)
    .map(([id, g]) => ({
      id,
      label: g.label || id,
      tier: g.tier || 'D',
      jenis: g.jenis || '—',
      jangkar: g.jangkar || (g.tickers || [])[0] || '—',
      emitenCount: (g.tickers || []).length,
      sumberUbo: g.sumberUbo || 'Master Konglomerasi Avenir',
      rantai: g.rantai || g.klaim || '—',
    }))
    .sort((a, b) => a.tier.localeCompare(b.tier) || b.emitenCount - a.emitenCount)
    .slice(0, 25);

  const kseiDate = stats.latestDate || '—';
  let bestDate = kseiDate;
  let bestUrut = parseDateSortable(kseiDate).urut || 0;
  (data.changes || []).forEach((c) => {
    if (!c?.date) return;
    const u = parseDateSortable(c.date);
    if (u.urut > bestUrut) {
      bestUrut = u.urut;
      bestDate = u.label.toUpperCase().replace(/\s+/g, '-');
    }
  });

  return {
    latestDate: bestDate,
    kseiLatestDate: kseiDate,
    prevDate: stats.prevDate || '—',
    issuerCount: stats.issuers || auditList.length || 0,
    investorCount: stats.investors || Object.keys(data.investorSummaries || {}).length || 0,
    edgeCount: (data.edges || []).length,
    changeCount: (data.changes || []).length,
    avgCoverage,
    avgResidual,
    avgHhi,
    highResidualAudits,
    chainRows,
  };
});

const navItems = [
  { id: 'shPane', icon: '◍', label: 'Pemegang Saham', group: 'detail' },
  { id: 'groupPane', icon: '◈', label: 'Grup Konglomerasi', group: 'global' },
  { id: 'insPane', icon: '⚡', label: 'Insider Activity', group: 'global' },
  { id: 'ch1Pane', icon: '⇅', label: 'Perubahan 1%', group: 'global' },
  { id: 'ch5Pane', icon: '⇈', label: 'Perubahan 5%', group: 'global' },
  { id: 'lbrePane', icon: '▤', label: 'Radar Kepemilikan', group: 'global' },
];

function switchNavTab(tabId) {
  currentTab.value = tabId;
  nextTick(() => {
    if (tabId === 'shPane' && window.renderNetwork) {
      window.renderNetwork(true);
    }
  });
}

function handleNavigateIssuer(payload) {
  switchNavTab('shPane');
  if (payload && typeof payload === 'object' && payload.subTab) {
    nextTick(() => {
      if (shPaneRef.value && typeof shPaneRef.value.switchSubTab === 'function') {
        shPaneRef.value.switchSubTab(payload.subTab);
      }
    });
  }
}

function handleReset() {
  const entities = rawOwnershipData.value?.entities || {};
  const defKey = entities['E:BREN'] ? 'E:BREN' : (rawOwnershipData.value?.stats?.defaultKey || 'E:BRPT');
  setSelected(defKey);
  switchNavTab('shPane');
}

watch(dataLoaded, (isLoaded) => {
  if (isLoaded) {
    loadProgress.value = 100;
    if (progressInterval) clearInterval(progressInterval);
  }
});

onMounted(() => {
  loadOwnershipData(props.dataUrl, props.historyUrl, false, props.lbreUrl, props.eodUrl);

  progressInterval = setInterval(() => {
    if (loadProgress.value < 90) {
      loadProgress.value += Math.min(15, (90 - loadProgress.value) * 0.35);
    }
  }, 150);

  const existingV2Css = document.getElementById('ownership-v2-css');
  if (existingV2Css && !existingV2Css.href.includes('v=20261126b')) {
    existingV2Css.remove();
  }
  if (!document.getElementById('ownership-v2-css')) {
    const link = document.createElement('link');
    link.rel = 'stylesheet';
    link.href = '/css/ownership-v2.css?v=20261126b';
    link.id = 'ownership-v2-css';
    document.head.appendChild(link);
  }

  const lbreLink = document.createElement('link');
  lbreLink.rel = 'stylesheet';
  lbreLink.href = '/css/lbre-radar.css?v=20261124b';
  lbreLink.id = 'lbre-radar-css';
  document.head.appendChild(lbreLink);

  const existingLbreScript = document.getElementById('lbre-radar-engine-js');
  if (existingLbreScript && !existingLbreScript.src.includes('v=20261126b')) {
    existingLbreScript.remove();
  }
  if (!document.getElementById('lbre-radar-engine-js')) {
    const lbreScript = document.createElement('script');
    lbreScript.src = '/js/lbre-radar-engine.js?v=20261126b';
    lbreScript.id = 'lbre-radar-engine-js';
    lbreScript.onload = () => {
      if (window.LBRE && typeof window.setLbreData === 'function') {
        window.setLbreData(window.LBRE);
      }
    };
    document.body.appendChild(lbreScript);
  }
});

onUnmounted(() => {
  if (progressInterval) clearInterval(progressInterval);
  const link = document.getElementById('ownership-v2-css');
  if (link) document.head.removeChild(link);
  const lbreLink = document.getElementById('lbre-radar-css');
  if (lbreLink) document.head.removeChild(lbreLink);
  const lbreScript = document.getElementById('lbre-radar-engine-js');
  if (lbreScript) document.body.removeChild(lbreScript);
});
</script>

<template>
  <Head title="Ownership Intelligence" />
  <Head>
    <meta
      name="description"
      content="Pemetaan kepemilikan lintas emiten: pemegang saham, grup konglomerasi, insider activity, serta intelijen pergeseran 1% dan 5% KSEI."
    />
    <meta property="og:title" content="Avenir Ownership Intelligence" />
    <meta
      property="og:description"
      content="Pemetaan kepemilikan lintas emiten: pemegang saham, grup konglomerasi, insider activity, serta intelijen pergeseran 1% dan 5% KSEI."
    />
    <meta property="og:type" content="website" />
  </Head>

  <component :is="bare ? 'div' : AppLayout">
    <AppLoader
      :show="!dataLoaded"
      title="Memuat Ownership Intelligence..."
      subtitle="Menghubungkan visualisasi jaringan kepemilikan KSEI & pemetaan grup"
      :progress="loadProgress"
      :error="loadError"
      @retry="loadOwnershipData(props.dataUrl || '/desk-brief/ownership-intelligence/data', props.historyUrl, true)"
    />

    <div
      v-if="dataEmpty"
      style="display:flex; flex-direction:column; justify-content:center; align-items:center; min-height:80vh; gap:12px; background:#070E0B; color:#E6EFE9;"
    >
      <h3 style="color:#E9B44C; font-weight:600;">⏳ Data sedang diproses</h3>
      <p style="color:#8DA79A; font-size:0.9rem;">
        Sistem sedang membangun jaringan kepemilikan dari file Excel yang baru diunggah.
      </p>
      <p style="color:#5A7268; font-size:0.85rem;">
        Silakan refresh halaman dalam beberapa menit. Pastikan <code>php artisan queue:work</code> berjalan di server.
      </p>
    </div>

    <div v-else-if="dataLoaded" class="oi-root">
      <div class="oi-shell">
        <!-- Lajur Navigasi Samping Kiri 196px (Responsif horizontal di mobile) -->
        <aside class="oi-rail">
          <nav class="subnav nav-oi" aria-label="Menu Ownership Intelligence">
            <div class="grp">Analisis Emiten</div>
            <button
              v-for="item in navItems.filter((n) => n.group === 'detail')"
              :key="item.id"
              type="button"
              class="oi-nav-btn"
              :class="{ active: currentTab === item.id }"
              @click="switchNavTab(item.id)"
            >
              <span class="ic">{{ item.icon }}</span>
              <span>{{ item.label }}</span>
            </button>

            <div class="sep"></div>
            <div class="grp">Intelijen Bursa</div>
            <button
              v-for="item in navItems.filter((n) => n.group === 'global')"
              :key="item.id"
              type="button"
              class="oi-nav-btn"
              :class="{ active: currentTab === item.id }"
              @click="switchNavTab(item.id)"
            >
              <span class="ic">{{ item.icon }}</span>
              <span>{{ item.label }}</span>
            </button>
          </nav>
        </aside>

        <!-- Konten Utama -->
        <div class="oi-content">
          <!-- Page Header -->
          <div class="phead">
            <div>
              <div class="crumb">Desk Brief › <b>Ownership Intelligence</b></div>
              <div class="ptitle">Ownership Intelligence</div>
            </div>
            <div class="right">
              <div class="lastupd">Latest source: <b id="sideDate">{{ sumberSummary.latestDate }}</b></div>
              <div class="pbtns">
                <div class="oi-search-inline">
                  <span style="color: var(--muted); font-size: 12px;">⌕</span>
                  <input
                    id="globalSearch"
                    type="text"
                    placeholder="Cari emiten, investor, grup…"
                    list="entityList"
                    autocomplete="off"
                  />
                  <datalist id="entityList"></datalist>
                </div>
                <button type="button" class="btn" id="goSearch" @click="switchNavTab('shPane')">Cari</button>
                <button type="button" class="btn" id="exportCsv">Export Changes</button>
                <button type="button" class="btn" id="btnSumber" @click="showSumberModal = true">Sumber IDX</button>
                <button type="button" class="btn green" id="resetBtn" @click="handleReset">Reset</button>
              </div>
            </div>
          </div>

          <!-- Selector Panel (Hanya di Tab Pemegang Saham) -->
          <SelectorPanel v-show="currentTab === 'shPane'" />

          <!-- Area Konten Tab Aktif -->
          <div class="oi-main">
            <div class="oi-pane-body">
              <div v-show="currentTab === 'shPane'">
                <PemegangSahamPane ref="shPaneRef" />
              </div>
              <div v-if="currentTab === 'groupPane'">
                <GroupPaneV2 @navigate-issuer="handleNavigateIssuer" />
              </div>
              <div v-if="currentTab === 'insPane'">
                <InsiderPaneV2 @navigate-issuer="handleNavigateIssuer" />
              </div>
              <div v-if="currentTab === 'ch1Pane'">
                <Perubahan1PctPane />
              </div>
              <div v-if="currentTab === 'ch5Pane'">
                <Perubahan5PctPane />
              </div>
              <div v-if="currentTab === 'lbrePane'">
                <RadarKepemilikanGlobal @navigate-issuer="handleNavigateIssuer" />
              </div>
            </div>

            <div class="oi-footerNote">
              Source: KSEI/BEI ownership disclosure data. Avenir calculations are analytical proxies and should be verified against issuer filings and official free-float data before investment use.
            </div>
          </div>
        </div>
      </div>

      <!-- Modal Sumber Dokumen IDX (PRD v8.0: #btnSumber -> modalSumber) -->
      <OwnershipDetailModal
        :open="showSumberModal"
        title="Sumber dokumen IDX"
        :badge="`Latest ${sumberSummary.latestDate}`"
        badge-class="t-NEW"
        @close="showSumberModal = false"
      >
        <div class="ovModalGrid">
          <div class="ovModalBox">
            <div class="k">Total Emiten</div>
            <div class="v num">{{ fmtNum(sumberSummary.issuerCount) }}</div>
          </div>
          <div class="ovModalBox">
            <div class="k">Pemegang Saham</div>
            <div class="v num">{{ fmtNum(sumberSummary.investorCount) }}</div>
          </div>
          <div class="ovModalBox">
            <div class="k">Relasi Kepemilikan</div>
            <div class="v num">{{ fmtNum(sumberSummary.edgeCount) }}</div>
          </div>
          <div class="ovModalBox">
            <div class="k">Aktivitas Perubahan</div>
            <div class="v num" :style="{ color: OI_COLORS.amber }">{{ fmtNum(sumberSummary.changeCount) }}</div>
          </div>
        </div>

        <div class="ovModalSec">
          <h4>Ringkasan Dokumen</h4>
          <div class="tableWrap">
            <table class="tbl">
              <thead>
                <tr>
                  <th>Sumber Data</th>
                  <th>Cakupan</th>
                  <th>Peran di Terminal</th>
                </tr>
              </thead>
              <tbody>
                <tr>
                  <td><b>KSEI 1%</b></td>
                  <td>Snapshot bulanan investor ≥ 1%</td>
                  <td>Baseline Perubahan 1% &amp; Pemegang Saham ({{ sumberSummary.prevDate }} → {{ sumberSummary.latestDate }})</td>
                </tr>
                <tr>
                  <td><b>KSEI 5%</b></td>
                  <td>Posisi harian ≥ 5% / rekening efek</td>
                  <td>Baseline Perubahan 5% &amp; Insider Activity</td>
                </tr>
                <tr>
                  <td><b>Investor Type &amp; Class</b></td>
                  <td>Tipe &amp; klasifikasi investor</td>
                  <td>Rotasi kelas investor pada Perubahan 1% &amp; tab Institusi</td>
                </tr>
                <tr>
                  <td><b>Kepemilikan IDX</b></td>
                  <td>Keterbukaan transaksi terlapor (PDF)</td>
                  <td>Dibedakan eksplisit dari perubahan saldo KSEI</td>
                </tr>
                <tr>
                  <td><b>Master Groups</b></td>
                  <td>Master Konglomerasi Avenir</td>
                  <td>Afiliasi grup, emiten jangkar, dan tingkat bukti (Tier A–E)</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <div class="ovModalSec">
          <h4>Integritas Data</h4>
          <div class="ovModalGrid">
            <div class="ovModalBox">
              <div class="k">Rata-rata Cakupan Disklosur</div>
              <div class="v num" :style="{ color: OI_COLORS.green }">{{ fmtPct(sumberSummary.avgCoverage) }}</div>
            </div>
            <div class="ovModalBox">
              <div class="k">Rata-rata Residual Proxy</div>
              <div class="v num" :style="{ color: OI_COLORS.amber }">{{ fmtPct(sumberSummary.avgResidual) }}</div>
            </div>
            <div class="ovModalBox">
              <div class="k">Rata-rata HHI Konsentrasi</div>
              <div class="v num">{{ fmtNum(Math.round(sumberSummary.avgHhi)) }}</div>
            </div>
          </div>
        </div>

        <div v-if="sumberSummary.highResidualAudits.length" class="ovModalSec">
          <h4>Temuan Audit (Residual Terbesar)</h4>
          <div class="tableWrap">
            <table class="tbl">
              <thead>
                <tr>
                  <th>Emiten</th>
                  <th style="text-align: right;">Cakupan</th>
                  <th style="text-align: right;">Residual</th>
                  <th style="text-align: right;">HHI</th>
                  <th>Kontrol</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="a in sumberSummary.highResidualAudits" :key="a.ticker">
                  <td><b>{{ a.ticker }}</b></td>
                  <td class="num" style="text-align: right;">{{ fmtPct(a.coverage) }}</td>
                  <td class="num" style="text-align: right;" :style="{ color: a.residual >= 25 ? OI_COLORS.red : OI_COLORS.amber }">{{ fmtPct(a.residual) }}</td>
                  <td class="num" style="text-align: right;">{{ fmtNum(Math.round(a.hhi)) }}</td>
                  <td>{{ a.controlLabel }}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <div v-if="sumberSummary.chainRows.length" class="ovModalSec">
          <h4>Chain of Control (Master Grup &amp; UBO)</h4>
          <div class="tableWrap">
            <table class="tbl">
              <thead>
                <tr>
                  <th>Grup</th>
                  <th>Tier</th>
                  <th>Jangkar</th>
                  <th style="text-align: right;">Emiten</th>
                  <th>Sumber &amp; Rantai Kendali</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="c in sumberSummary.chainRows" :key="c.id">
                  <td><b>{{ c.label }}</b></td>
                  <td><span class="ovTag t-NEW">{{ c.tier }}</span></td>
                  <td><b>{{ c.jangkar }}</b></td>
                  <td class="num" style="text-align: right;">{{ c.emitenCount }}</td>
                  <td style="font-size: 11px; color: var(--muted);">{{ c.sumberUbo }}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </OwnershipDetailModal>
    </div>
  </component>
</template>
