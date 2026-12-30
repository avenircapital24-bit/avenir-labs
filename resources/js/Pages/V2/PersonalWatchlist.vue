<script setup>
import PublicLayout from '@/Layouts/PublicLayout.vue';
import PersonalWatchlist from '@/Pages/Watchlist/Personal.vue';

defineProps({
  watchlists: { type: Array, default: () => [] },
});
</script>

<template>
  <PublicLayout active="watchlist-saya">
    <section
      aria-label="Personal Watchlist"
      class="mx-auto min-w-0 w-full max-w-[1440px] overflow-x-clip border-x border-brand-border bg-brand-paper text-brand-ink"
    >
      <PersonalWatchlist v-bind="$attrs" bare />
    </section>
  </PublicLayout>
</template>
