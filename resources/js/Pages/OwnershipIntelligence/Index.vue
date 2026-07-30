<script setup>
import { ref, onMounted, onUnmounted, nextTick } from 'vue';
import { Head } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';

import { loadOwnershipData, dataLoaded, activeTab, activeMode } from '../../Composables/useOwnershipLogic';

import SelectorPanel from './Components/SelectorPanel.vue';
import KpiGrid from './Components/KpiGrid.vue';
import NetworkPane from './Components/NetworkPane.vue';
import IssuerAuditPane from './Components/IssuerAuditPane.vue';
import GroupPane from './Components/GroupPane.vue';
import GovPane from './Components/GovPane.vue';
import InstitutionalPane from './Components/InstitutionalPane.vue';
import ShadowPane from './Components/ShadowPane.vue';
import InsiderPane from './Components/InsiderPane.vue';
import KomposisiPane from './Components/KomposisiPane.vue';
import KlasifikasiPane from './Components/KlasifikasiPane.vue';
import TipePane from './Components/TipePane.vue';
import ProxyExplorerPane from './Components/ProxyExplorerPane.vue';
import MethodologyPane from './Components/MethodologyPane.vue';

const currentMode = ref('detail');
const currentTab = ref('networkPane');

const TAB_MODES = {
  networkPane: 'detail',
  auditPane: 'detail',
  groupPane: 'global',
  govPane: 'global',
  instPane: 'global',
  shadowPane: 'global',
  insiderPane: 'global',
  komposisiPane: 'global',
  klasifikasiPane: 'global',
  tipePane: 'global',
  proxyPane: 'global',
  methodPane: 'global'
};

// Call vanilla's switchTab — handles visibility + renders the pane
function vSwitchTab(tab) {
    const targetMode = TAB_MODES[tab] || 'global';
    if (currentMode.value !== targetMode) {
        currentMode.value = targetMode;
        activeMode.value = targetMode;
    }
    currentTab.value = tab;
    activeTab.value = tab;
    nextTick(() => {
        if (window.switchTab) {
            window.switchTab(tab);
        }
        if (tab === 'auditPane' && window.renderAudit) {
            window.renderAudit();
        }
    });
}

// Call vanilla's switchMode
function vSwitchMode(mode) {
    currentMode.value = mode;
    activeMode.value = mode;
    const targetTab = mode === 'detail' ? 'networkPane' : 'groupPane';
    currentTab.value = targetTab;
    activeTab.value = targetTab;
    nextTick(() => {
        if (window.switchMode) {
            window.switchMode(mode);
        }
    });
}

onMounted(() => {
    const link = document.createElement('link');
    link.rel = 'stylesheet';
    link.href = '/css/ownership-intelligence.css';
    link.id = 'ownership-css';
    document.head.appendChild(link);

    // Load real data
    loadOwnershipData();
});

onUnmounted(() => {
    const link = document.getElementById('ownership-css');
    if (link) document.head.removeChild(link);
});
</script>

<template>
  <Head>
    <title>Avenir Ownership Intelligence</title>
    <meta name="description" content="Pemetaan kepemilikan lintas emiten: siapa memiliki siapa, perubahan saham, kepemilikan pemerintah, domisili & klasifikasi investor, proxy UBO, dan audit konsentrasi per issuer." />
    <meta property="og:title" content="Avenir Ownership Intelligence" />
    <meta property="og:description" content="Pemetaan kepemilikan lintas emiten: siapa memiliki siapa, perubahan saham, kepemilikan pemerintah, domisili & klasifikasi investor, proxy UBO, dan audit konsentrasi per issuer." />
    <meta property="og:type" content="website" />
  </Head>

  <AppLayout>
    <div v-if="!dataLoaded" style="display:flex; justify-content:center; align-items:center; min-height:80vh;">
      <h3 style="color:var(--text); font-weight:600;">Memuat data Ownership Intelligence...</h3>
    </div>

    <div v-else>
      <!-- PAGE HEADER (selaras Desk Brief) -->
      <div class="phead">
        <div>
          <div class="crumb">Desk Brief › <b>Ownership Intelligence</b></div>
          <div class="ptitle">Avenir Ownership Intelligence</div>
          <div class="psub">Pemetaan kepemilikan lintas emiten: siapa memiliki siapa, perubahan saham, kepemilikan pemerintah, domisili &amp; klasifikasi investor, proxy UBO, dan audit konsentrasi per issuer.</div>
        </div>
        <div class="right">
          <div class="lastupd">Latest source: <b id="sideDate">-</b></div>
          <div class="pbtns">
            <button class="btn" id="exportCsv">Export Changes</button>
            <button class="btn green" id="resetBtn">Reset View</button>
          </div>
        </div>
      </div>

      <!-- SUB NAV: 13 menu Ownership Intelligence -->
      <nav class="subnav nav-oi">
        <span class="grp gDetail" v-show="currentMode === 'detail'">Detail</span>
        <a :class="{ active: currentTab === 'networkPane' }" data-nav="networkPane" data-mode="detail" v-show="currentMode === 'detail'" @click="vSwitchTab('networkPane')"><span class="ic">◎</span> Jaringan Kepemilikan</a>
        <a :class="{ active: currentTab === 'auditPane' }" data-nav="auditPane" data-mode="detail" v-show="currentMode === 'detail'" @click="vSwitchTab('auditPane')"><span class="ic">◌</span> Profil Emiten</a>
        
        <span class="sep" v-show="currentMode === 'global'"></span>
        <span class="grp gGlobal" v-show="currentMode === 'global'">Analisis Global</span>
        <a :class="{ active: currentTab === 'groupPane' }" data-nav="groupPane" data-mode="global" v-show="currentMode === 'global'" @click="vSwitchTab('groupPane')"><span class="ic">◈</span> Grup Konglomerat</a>
        <a :class="{ active: currentTab === 'govPane' }" data-nav="govPane" data-mode="global" v-show="currentMode === 'global'" @click="vSwitchTab('govPane')"><span class="ic">🏛</span> Kepemilikan Negara</a>
        <a :class="{ active: currentTab === 'instPane' }" data-nav="instPane" data-mode="global" v-show="currentMode === 'global'" @click="vSwitchTab('instPane')"><span class="ic">▤</span> Investor Institusi</a>
        <a :class="{ active: currentTab === 'shadowPane' }" data-nav="shadowPane" data-mode="global" v-show="currentMode === 'global'" @click="vSwitchTab('shadowPane')"><span class="ic">◇</span> Jaringan Tersembunyi</a>
        <a :class="{ active: currentTab === 'insiderPane' }" data-nav="insiderPane" data-mode="global" v-show="currentMode === 'global'" @click="vSwitchTab('insiderPane')"><span class="ic">⇅</span> Pergerakan ≥5%</a>
        <a :class="{ active: currentTab === 'komposisiPane' }" data-nav="komposisiPane" data-mode="global" v-show="currentMode === 'global'" @click="vSwitchTab('komposisiPane')"><span class="ic">◧</span> Komposisi Pemegang</a>
        <a :class="{ active: currentTab === 'klasifikasiPane' }" data-nav="klasifikasiPane" data-mode="global" v-show="currentMode === 'global'" @click="vSwitchTab('klasifikasiPane')"><span class="ic">▦</span> Klasifikasi</a>
        <a :class="{ active: currentTab === 'tipePane' }" data-nav="tipePane" data-mode="global" v-show="currentMode === 'global'" @click="vSwitchTab('tipePane')"><span class="ic">◐</span> Domestik vs Asing</a>
        <a :class="{ active: currentTab === 'proxyPane' }" data-nav="proxyPane" data-mode="global" v-show="currentMode === 'global'" @click="vSwitchTab('proxyPane')"><span class="ic">⛓</span> Penelusuran Proxy</a>
        <a :class="{ active: currentTab === 'methodPane' }" data-nav="methodPane" data-mode="global" v-show="currentMode === 'global'" @click="vSwitchTab('methodPane')"><span class="ic">ⓘ</span> Metodologi</a>
      </nav>

      <main class="main">
        <!-- meta ringkas (pengganti dataCard sidebar) -->
        <div class="metaRow">
          <div class="metaCard"><div class="k">Coverage</div><div class="v"><span id="sideIssuers">0</span> issuers</div></div>
          <div class="metaCard"><div class="k">Government-held</div><div class="v"><span id="sideGov">0</span> issuers</div></div>
          <div class="metaCard info"><div class="k">Proxy note</div><p>Residual dan float metrics adalah proxy dari holder terdisclose, bukan free-float resmi. Scrip dan akun tak terklasifikasi menurunkan confidence.</p></div>
        </div>

        <section class="modeToggle">
          <button class="modeBtn" :class="{ on: currentMode === 'detail' }" data-mode="detail" @click="vSwitchMode('detail')">🔍 Detail Emiten</button>
          <button class="modeBtn" :class="{ on: currentMode === 'global' }" data-mode="global" @click="vSwitchMode('global')">🌐 Analisis Global</button>
          <span class="modeHint" id="modeHint">{{ currentMode === 'detail' ? '— fokus pada satu emiten terpilih' : '— analisis lintas seluruh emiten' }}</span>
        </section>

        <!-- SelectorPanel & KpiGrid -->
        <SelectorPanel v-show="currentMode === 'detail'" />
        <KpiGrid v-show="currentMode === 'detail'" />

        <section class="panel">
          <!-- Tabbar — 13 tab buttons -->
          <div class="tabbar">
            <button :class="{ on: currentTab === 'networkPane' }" data-tab="networkPane" data-mode="detail" v-show="currentMode === 'detail'" @click="vSwitchTab('networkPane')">Jaringan Kepemilikan</button>
            <button :class="{ on: currentTab === 'auditPane' }" data-tab="auditPane" data-mode="detail" v-show="currentMode === 'detail'" @click="vSwitchTab('auditPane')">Profil Emiten</button>
            
            <button :class="{ on: currentTab === 'groupPane' }" data-tab="groupPane" data-mode="global" v-show="currentMode === 'global'" @click="vSwitchTab('groupPane')">Grup Konglomerat</button>
            <button :class="{ on: currentTab === 'govPane' }" data-tab="govPane" data-mode="global" v-show="currentMode === 'global'" @click="vSwitchTab('govPane')">Kepemilikan Negara</button>
            <button :class="{ on: currentTab === 'instPane' }" data-tab="instPane" data-mode="global" v-show="currentMode === 'global'" @click="vSwitchTab('instPane')">Investor Institusi</button>
            <button :class="{ on: currentTab === 'shadowPane' }" data-tab="shadowPane" data-mode="global" v-show="currentMode === 'global'" @click="vSwitchTab('shadowPane')">Jaringan Tersembunyi</button>
            <button :class="{ on: currentTab === 'insiderPane' }" data-tab="insiderPane" data-mode="global" v-show="currentMode === 'global'" @click="vSwitchTab('insiderPane')">Pergerakan ≥5%</button>
            <button :class="{ on: currentTab === 'komposisiPane' }" data-tab="komposisiPane" data-mode="global" v-show="currentMode === 'global'" @click="vSwitchTab('komposisiPane')">Komposisi Pemegang</button>
            <button :class="{ on: currentTab === 'klasifikasiPane' }" data-tab="klasifikasiPane" data-mode="global" v-show="currentMode === 'global'" @click="vSwitchTab('klasifikasiPane')">Klasifikasi Investor</button>
            <button :class="{ on: currentTab === 'tipePane' }" data-tab="tipePane" data-mode="global" v-show="currentMode === 'global'" @click="vSwitchTab('tipePane')">Domestik vs Asing</button>
            <button :class="{ on: currentTab === 'proxyPane' }" data-tab="proxyPane" data-mode="global" v-show="currentMode === 'global'" @click="vSwitchTab('proxyPane')">Penelusuran Proxy</button>
            <button :class="{ on: currentTab === 'methodPane' }" data-tab="methodPane" data-mode="global" v-show="currentMode === 'global'" @click="vSwitchTab('methodPane')">Metodologi</button>
          </div>

          <!-- Tab Panes -->
          <div class="tabpane" :class="{ on: currentTab === 'networkPane' }" id="networkPane" v-show="currentTab === 'networkPane'"><NetworkPane /></div>
          <div class="tabpane" :class="{ on: currentTab === 'auditPane' }" id="auditPane" v-show="currentTab === 'auditPane'"><IssuerAuditPane /></div>
          <div class="tabpane" :class="{ on: currentTab === 'groupPane' }" id="groupPane" v-show="currentTab === 'groupPane'"><GroupPane /></div>
          <div class="tabpane" :class="{ on: currentTab === 'govPane' }" id="govPane" v-show="currentTab === 'govPane'"><GovPane /></div>
          <div class="tabpane" :class="{ on: currentTab === 'instPane' }" id="instPane" v-show="currentTab === 'instPane'"><InstitutionalPane /></div>
          <div class="tabpane" :class="{ on: currentTab === 'shadowPane' }" id="shadowPane" v-show="currentTab === 'shadowPane'"><ShadowPane /></div>
          <div class="tabpane" :class="{ on: currentTab === 'insiderPane' }" id="insiderPane" v-show="currentTab === 'insiderPane'"><InsiderPane /></div>
          <div class="tabpane" :class="{ on: currentTab === 'komposisiPane' }" id="komposisiPane" v-show="currentTab === 'komposisiPane'"><KomposisiPane /></div>
          <div class="tabpane" :class="{ on: currentTab === 'klasifikasiPane' }" id="klasifikasiPane" v-show="currentTab === 'klasifikasiPane'"><KlasifikasiPane /></div>
          <div class="tabpane" :class="{ on: currentTab === 'tipePane' }" id="tipePane" v-show="currentTab === 'tipePane'"><TipePane /></div>
          <div class="tabpane" :class="{ on: currentTab === 'proxyPane' }" id="proxyPane" v-show="currentTab === 'proxyPane'"><ProxyExplorerPane /></div>
          <div class="tabpane" :class="{ on: currentTab === 'methodPane' }" id="methodPane" v-show="currentTab === 'methodPane'"><MethodologyPane /></div>
        </section>

        <div class="footerNote">Source: KSEI/BEI ownership disclosure data. Avenir calculations are analytical proxies and should be verified against issuer filings and official free-float data before investment use.</div>
      </main>
    </div>
  </AppLayout>
</template>
