<script setup>
import PublicLayout from '@/Layouts/PublicLayout.vue';
import WatchlistIndex from '@/Pages/Watchlist/Index.vue';

const props = defineProps({
  watchlist: {
    type: Object,
    default: () => ({}),
  },
  tesisComingSoon: {
    type: Boolean,
    default: false,
  },
});
</script>

<template>
  <PublicLayout active="watchlist">
    <section
      aria-label="Watchlist Screener Harian"
      class="mx-auto min-w-0 w-full max-w-[1440px] overflow-x-clip border-x border-brand-border bg-brand-paper"
    >
      <WatchlistIndex v-bind="props" bare />
    </section>
  </PublicLayout>
</template>
