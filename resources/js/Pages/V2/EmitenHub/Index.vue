<script setup>
import PublicLayout from '@/Layouts/PublicLayout.vue';
import EmitenHubIndex from '@/Pages/EmitenHub/Index.vue';

const props = defineProps({
  tickers: { type: Object, required: true },
  sectors: { type: Array, required: true },
  filters: { type: Object, required: true },
  sectorApiKey: { type: String, default: null },
});
</script>

<template>
  <PublicLayout active="emiten">
    <section
      aria-label="Emiten Hub"
      class="mx-auto min-w-0 w-full max-w-[1440px] overflow-x-clip border-x border-brand-border bg-[#090b0a]"
    >
      <EmitenHubIndex v-bind="props" bare />
    </section>
  </PublicLayout>
</template>
