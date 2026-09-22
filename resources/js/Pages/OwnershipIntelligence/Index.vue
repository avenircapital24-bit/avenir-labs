<script setup>
import { ref, watch, onMounted, onUnmounted, nextTick } from 'vue';
import { Head } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import AppLoader from '@/Components/AppLoader.vue';

import { loadOwnershipData, dataLoaded, loadError, dataEmpty, activeTab, activeMode } from '../../Composables/useOwnershipLogic';

import SelectorPanel from './Components/SelectorPanel.vue';
import KpiGrid from './Components/KpiGrid.vue';
import NetworkPane from './Components/NetworkPane.vue';
import GroupPane from './Components/GroupPane.vue';
import InsiderPane from './Components/InsiderPane.vue';

const props = defineProps({
  dataUrl: String,
  historyUrl: String,
  bare: { type: Boolean, default: false },
});

const currentTab = ref('networkPane');
const loadProgress = ref(15);
let progressInterval = null;

// Call vanilla's switchTab — handles visibility + renders the pane
function vSwitchTab(tab) {
    currentTab.value = tab;
    activeTab.value = tab;
    nextTick(() => {
        if (window.switchTab) {
            window.switchTab(tab);
        }
    });
}

watch(activeTab, (newTab) => {
    if (currentTab.value !== newTab) {
        currentTab.value = newTab;
    }
});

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
    link.href = '/css/ownership-intelligence.css';
    link.id = 'ownership-css';
    document.head.appendChild(link);
});

onUnmounted(() => {
    if (progressInterval) clearInterval(progressInterval);
    const link = document.getElementById('ownership-css');
    if (link) document.head.removeChild(link);
});
</script>

<template>
  <Head>
    <title>Avenir Ownership Intelligence</title>
    <meta name="description" content="Pemetaan kepemilikan lintas emiten: jaringan investor, transaksi insider & pemegang saham besar, serta pemetaan grup konglomerasi." />
    <meta property="og:title" content="Avenir Ownership Intelligence" />
    <meta property="og:description" content="Pemetaan kepemilikan lintas emiten: jaringan investor, transaksi insider & pemegang saham besar, serta pemetaan grup konglomerasi." />
    <meta property="og:type" content="website" />
  </Head>

  <component :is="bare ? 'div' : AppLayout">
    <!-- Professional Full-Screen App Loader -->
    <AppLoader 
      :show="!dataLoaded" 
      title="Memuat Ownership Intelligence..."
      subtitle="Menghubungkan visualisasi jaringan kepemilikan KSEI & pemetaan grup"
      :progress="loadProgress"
      :error="loadError"
      @retry="loadOwnershipData('/desk-brief/ownership-intelligence/data', true)"
    />

    <div v-if="dataEmpty" style="display:flex; flex-direction:column; justify-content:center; align-items:center; min-height:80vh; gap:12px;">
      <h3 style="color:#f6c247; font-weight:600;">⏳ Data sedang diproses</h3>
      <p style="color:var(--text-muted); font-size:0.9rem;">Sistem sedang membangun jaringan kepemilikan dari file Excel yang baru diunggah.</p>
      <p style="color:var(--text-muted); font-size:0.85rem;">Silakan refresh halaman dalam beberapa menit. Pastikan <code>php artisan queue:work</code> berjalan di server.</p>
    </div>

    <div v-else-if="dataLoaded">
      <div class="phead">
        <div>
          <div class="crumb">Desk Brief › <b>Ownership Intelligence</b></div>
          <div class="ptitle">Avenir Ownership Intelligence</div>
        </div>
        <div class="right">
          <div class="lastupd">Latest source: <b id="sideDate">-</b></div>
          <div class="searchBox">
            <input type="text" id="globalSearch" placeholder="Cari emiten, investor, atau grup..." list="entityList" autocomplete="off" />
            <button id="goSearch" type="button">Cari</button>
            <datalist id="entityList"></datalist>
          </div>
        </div>
      </div>

      <component :is="bare ? 'div' : 'main'" class="main">
        <div class="tabbar" style="margin-bottom: 16px;">
          <button :class="{ on: currentTab === 'networkPane' }" data-tab="networkPane" @click="vSwitchTab('networkPane')">Investor Networking</button>
          <button :class="{ on: currentTab === 'insiderPane' }" data-tab="insiderPane" @click="vSwitchTab('insiderPane')">Insider</button>
          <button :class="{ on: currentTab === 'groupPane' }" data-tab="groupPane" @click="vSwitchTab('groupPane')">Grup Konglomerasi</button>
        </div>

        <SelectorPanel v-show="currentTab === 'networkPane'" />
        <KpiGrid v-show="currentTab === 'networkPane'" />

        <section class="panel" style="background: transparent; border: none; padding: 0; box-shadow: none;">
          <div class="tabpane" :class="{ on: currentTab === 'networkPane' }" id="networkPane" v-show="currentTab === 'networkPane'"><NetworkPane /></div>
          <div class="tabpane" :class="{ on: currentTab === 'insiderPane' }" id="insiderPane" v-show="currentTab === 'insiderPane'"><InsiderPane /></div>
          <div class="tabpane" :class="{ on: currentTab === 'groupPane' }" id="groupPane" v-show="currentTab === 'groupPane'"><GroupPane /></div>
        </section>

        <div class="footerNote">Source: KSEI/BEI ownership disclosure data. Avenir calculations are analytical proxies and should be verified against issuer filings and official free-float data before investment use.</div>
      </component>
    </div>
  </component>
</template>
