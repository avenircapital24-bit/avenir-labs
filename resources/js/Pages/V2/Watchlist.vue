<script setup>
import { Head } from '@inertiajs/vue3';
import PublicLayout from '@/Layouts/PublicLayout.vue';
import WatchlistIndex from '@/Pages/Watchlist/Index.vue';

const props = defineProps({
  watchlist: {
    type: Object,
    default: () => ({}),
  },
});
</script>

<template>
  <Head title="Technical Labs">
    <meta name="description" content="Screener harian saham Bursa Efek Indonesia (BEI) berbasis 29 strategi teknikal dan fundamental laporan keuangan kuartalan oleh Avenir Research." />
  </Head>
  <PublicLayout active="watchlist">
    <section
      aria-label="Watchlist Screener Harian"
      class="mx-auto min-w-0 w-full max-w-[1440px] overflow-x-clip border-x border-brand-border bg-brand-paper"
    >
      <WatchlistIndex v-bind="props" bare />
    </section>
  </PublicLayout>
</template>
