<script setup>
import PublicLayout from '@/Layouts/PublicLayout.vue';
import EmitenHubShow from '@/Pages/EmitenHub/Show.vue';

const props = defineProps({
  ticker: { type: Object, required: true },
  articles: { type: Array, default: () => [] },
  disclosures: { type: Array, default: () => [] },
  realtimePrice: { type: [Number, String], default: 0 },
  isWatchlisted: { type: Boolean, default: false },
});
</script>

<template>
  <PublicLayout active="emiten">
    <section
      aria-label="Detail Emiten"
      class="mx-auto min-w-0 w-full max-w-[1440px] overflow-x-clip border-x border-brand-border bg-[#090b0a]"
    >
      <EmitenHubShow v-bind="props" bare />
    </section>
  </PublicLayout>
</template>
