<script setup>
import PublicLayout from '@/Layouts/PublicLayout.vue';
import DeskBriefIndex from '@/Pages/DeskBrief/Index.vue';

const props = defineProps({
  date: { type: String, default: null },
  isPreview: { type: Boolean, default: false },
  deskBrief: { type: Object, default: null },
  snapshots: { type: Array, default: () => [] },
  topMovers: { type: Object, default: () => ({ gainers: [], losers: [] }) },
  mostTraded: { type: Array, default: () => [] },
  apiStatus: { type: Object, default: null },
  sectorBias: { type: Array, default: () => [] },
  riskAlerts: { type: Array, default: () => [] },
  smartMoney: { type: Object, default: null },
  internals: { type: Object, default: null },
  events: { type: Array, default: () => [] },
  macroCards: { type: Array, default: () => [] },
  delta: { type: Object, default: () => ({}) },
  todayStance: { type: Object, default: null },
  yesterdayStance: { type: Object, default: null },
  periodConclusion: { type: String, default: null },
  historicalScores: { type: Array, default: () => [] },
  ihsgHistory: { type: Array, default: () => [] },
  ffd: { type: Object, default: null },
  conf: { type: Object, default: null },
  rrgSector: { type: Object, default: null },
  rrgStocks: { type: Object, default: null },
  sectorStocks: { type: Object, default: () => ({}) },
  macroHistory: { type: Object, default: () => ({}) },
  macroCycle: { type: Object, default: null },
  fearGreed: { type: Object, default: null },
  riskData: { type: Object, default: () => ({}) },
  processingStatus: { type: Object, default: () => ({ is_processing: false }) },
});
</script>

<template>
  <PublicLayout active="desk-brief">
    <section
      aria-label="Desk Brief"
      class="mx-auto min-w-0 w-full max-w-[1440px] overflow-x-clip border-x border-brand-border bg-brand-paper"
    >
      <DeskBriefIndex v-bind="props" bare />
    </section>
  </PublicLayout>
</template>
