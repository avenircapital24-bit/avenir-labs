<script setup>
import PublicLayout from '@/Layouts/PublicLayout.vue';
import OwnershipIntelligenceIndex from '@/Pages/OwnershipIntelligence/Index.vue';

const props = defineProps({
  dataUrl: { type: String, default: null },
  historyUrl: { type: String, default: null },
  manualInputs: { type: Object, default: () => ({}) },
});
</script>

<template>
  <PublicLayout active="ownership">
    <section
      aria-label="Ownership Intelligence"
      class="mx-auto min-w-0 w-full max-w-[1440px] overflow-x-clip border-x border-brand-border bg-[#070b0a]"
    >
      <OwnershipIntelligenceIndex v-bind="props" bare />
    </section>
  </PublicLayout>
</template>
