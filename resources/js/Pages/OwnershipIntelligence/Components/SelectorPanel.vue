<script setup>
import { computed } from 'vue';
import { rawOwnershipData, selectedKey, setSelected } from '@/Composables/useOwnershipLogic';

const quickTickers = ['E:BREN', 'E:BRPT', 'E:BBCA', 'E:TPIA', 'E:ADRO', 'E:BBRI', 'E:TLKM', 'E:ASII'];

const availableChips = computed(() => {
  const entities = rawOwnershipData.value?.entities || {};
  return quickTickers
    .filter((k) => entities[k])
    .map((k) => ({
      key: k,
      label: entities[k].ticker || entities[k].label || k,
    }));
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
            src=""
            style="width: 16px; height: 16px; border-radius: 50%; margin-right: 7px; display: none; object-fit: contain;"
          />
          <span
            id="selectedDisplay"
            style="color: var(--ink); font-size: 12.5px; font-weight: 600; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; outline: none;"
            contenteditable="false"
          >—</span>
        </div>
      </div>

      <div class="field">
        <label>Network depth</label>
        <select id="depthSel">
          <option value="1">1-hop</option>
          <option value="2" selected>2-hop</option>
          <option value="3">3-hop</option>
          <option value="4">4-hop</option>
        </select>
      </div>

      <div class="field">
        <label>Minimum stake</label>
        <select id="minPctSel">
          <option value="0">All</option>
          <option value="1" selected>&ge; 1%</option>
          <option value="3">&ge; 3%</option>
          <option value="5">&ge; 5%</option>
          <option value="10">&ge; 10%</option>
        </select>
      </div>

      <div class="field">
        <label>Direction</label>
        <select id="dirSel">
          <option value="both" selected>Owners + holdings</option>
          <option value="up">Owners only</option>
          <option value="down">Holdings only</option>
        </select>
      </div>
    </div>

    <div v-if="availableChips.length" class="chips" id="quickChips">
      <span
        v-for="ch in availableChips"
        :key="ch.key"
        class="chip"
        :class="{ on: selectedKey === ch.key }"
        @click="setSelected(ch.key)"
      >
        {{ ch.label }}
      </span>
    </div>
  </section>
</template>
