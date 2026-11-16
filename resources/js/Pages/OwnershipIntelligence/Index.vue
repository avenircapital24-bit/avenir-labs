<script setup>
import { ref, watch, onMounted, onUnmounted, nextTick } from 'vue';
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

import SelectorPanel from './Components/SelectorPanel.vue';
import PemegangSahamPane from './Components/PemegangSahamPane.vue';
import GroupPaneV2 from './Components/GroupPaneV2.vue';
import InsiderPaneV2 from './Components/InsiderPaneV2.vue';
import Perubahan1PctPane from './Components/Perubahan1PctPane.vue';
import Perubahan5PctPane from './Components/Perubahan5PctPane.vue';

const props = defineProps({
  dataUrl: String,
  historyUrl: String,
  bare: { type: Boolean, default: false },
});

const currentTab = ref('shPane'); // 'shPane' | 'groupPane' | 'insPane' | 'ch1Pane' | 'ch5Pane'
const loadProgress = ref(15);
let progressInterval = null;

const navItems = [
  { id: 'shPane', icon: '◍', label: 'Pemegang Saham', group: 'detail' },
  { id: 'groupPane', icon: '◈', label: 'Grup Konglomerasi', group: 'global' },
  { id: 'insPane', icon: '⚡', label: 'Insider Activity', group: 'global' },
  { id: 'ch1Pane', icon: '⇅', label: 'Perubahan 1%', group: 'global' },
  { id: 'ch5Pane', icon: '⇈', label: 'Perubahan 5%', group: 'global' },
];

function switchNavTab(tabId) {
  currentTab.value = tabId;
  nextTick(() => {
    if (tabId === 'shPane' && window.renderNetwork) {
      window.renderNetwork(true);
    }
  });
}

function handleNavigateIssuer() {
  switchNavTab('shPane');
}

function handleReset() {
  const defKey = rawOwnershipData.value?.stats?.defaultKey || 'E:BRPT';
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
  loadOwnershipData(props.dataUrl, props.historyUrl);

  progressInterval = setInterval(() => {
    if (loadProgress.value < 90) {
      loadProgress.value += Math.min(15, (90 - loadProgress.value) * 0.35);
    }
  }, 150);

  const link = document.createElement('link');
  link.rel = 'stylesheet';
  link.href = '/css/ownership-v2.css';
  link.id = 'ownership-v2-css';
  document.head.appendChild(link);
});

onUnmounted(() => {
  if (progressInterval) clearInterval(progressInterval);
  const link = document.getElementById('ownership-v2-css');
  if (link) document.head.removeChild(link);
});
</script>

<template>
  <Head>
    <title>Avenir Ownership Intelligence</title>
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
              <div class="lastupd">Latest source: <b id="sideDate">-</b></div>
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
                <PemegangSahamPane />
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
            </div>

            <div class="oi-footerNote">
              Source: KSEI/BEI ownership disclosure data. Avenir calculations are analytical proxies and should be verified against issuer filings and official free-float data before investment use.
            </div>
          </div>
        </div>
      </div>
    </div>
  </component>
</template>
