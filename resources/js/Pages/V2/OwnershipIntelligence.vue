<script setup>
import PublicLayout from '@/Layouts/PublicLayout.vue';
import OwnershipIntelligenceIndex from '@/Pages/OwnershipIntelligence/Index.vue';

const props = defineProps({
  dataUrl: { type: String, default: null },
  historyUrl: { type: String, default: null },
  lbreUrl: { type: String, default: null },
  eodUrl: { type: String, default: null },
  kongloUrl: { type: String, default: null },
  manualInputs: { type: Object, default: () => ({}) },
});
</script>

<template>
  <PublicLayout active="ownership">
    <section
      aria-label="Ownership Intelligence"
      class="min-w-0 w-full overflow-x-clip bg-brand-paper"
    >
      <OwnershipIntelligenceIndex v-bind="props" bare />
    </section>
  </PublicLayout>
</template>
