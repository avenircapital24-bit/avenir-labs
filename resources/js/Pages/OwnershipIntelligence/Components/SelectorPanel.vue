<script setup>
import { computed } from 'vue';
import {
  selectedKey,
  entities,
  masterStocks,
  depth,
  minPct,
  directionMode,
} from '@/Composables/useOwnershipLogic';

const selectedInfo = computed(() => {
  const k = String(selectedKey.value || '');
  if (!k) return { text: '—', logo: '' };
  const e = (entities.value || {})[k] || {};
  const msMap = masterStocks.value || (typeof window !== 'undefined' ? window.MASTER_STOCKS : null) || {};
  if (k.startsWith('E:')) {
    const tkr = k.slice(2).toUpperCase().trim();
    const ms = msMap[tkr] || {};
    const compName = ms.name || e.companyName || (e.label && e.label.toUpperCase() !== tkr ? e.label : tkr);
    const logo = ms.logo_url || e.logo_url || '';
    return {
      text: `${tkr} - ${compName}`,
      logo,
    };
  }
  const lbl = e.label || k.replace(/^[EIUBO]+:/, '');
  return {
    text: e.ticker ? `${e.ticker} - ${lbl}` : lbl,
    logo: e.logo_url || '',
  };
});
</script>

<template>
  <section class="selectorPanel" id="selectorPanel">
    <div class="selectorGrid">
      <div class="field">
        <label>Selected entity</label>
        <div
          id="selectedDisplayContainer"
          style="display:flex; align-items:center; height: 21px; width: 100%; cursor:default;"
        >
          <img
            id="selectedLogo"
            :src="selectedInfo.logo || ''"
            :style="{
              width: '16px',
              height: '16px',
              borderRadius: '50%',
              marginRight: '7px',
              display: selectedInfo.logo ? 'block' : 'none',
              objectFit: 'contain',
            }"
          />
          <span
            id="selectedDisplay"
            style="color: var(--ink); font-size: 12.5px; font-weight: 600; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; outline: none;"
            contenteditable="false"
          >{{ selectedInfo.text }}</span>
        </div>
      </div>

      <div class="field">
        <label>Network depth</label>
        <select id="depthSel" v-model.number="depth">
          <option :value="1">1-hop</option>
          <option :value="2">2-hop</option>
          <option :value="3">3-hop</option>
          <option :value="4">4-hop</option>
        </select>
      </div>

      <div class="field">
        <label>Minimum stake</label>
        <select id="minPctSel" v-model.number="minPct">
          <option :value="0">All</option>
          <option :value="1">&ge; 1%</option>
          <option :value="3">&ge; 3%</option>
          <option :value="5">&ge; 5%</option>
          <option :value="10">&ge; 10%</option>
        </select>
      </div>

      <div class="field">
        <label>Direction</label>
        <select id="dirSel" v-model="directionMode">
          <option value="both">Owners + holdings</option>
          <option value="up">Owners only</option>
          <option value="down">Holdings only</option>
        </select>
      </div>
    </div>
  </section>
</template>
