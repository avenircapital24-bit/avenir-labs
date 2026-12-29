<script setup>
import PublicLayout from '@/Layouts/PublicLayout.vue';
import WhatChangedIndex from '@/Pages/DeskBrief/WhatChanged.vue';

defineProps({
  delta: Object,
  todayStance: Object,
  yesterdayStance: Object,
});
</script>

<template>
  <PublicLayout active="desk-brief">
    <section
      aria-label="What Changed"
      class="mx-auto min-w-0 w-full max-w-[1440px] overflow-x-clip border-x border-brand-border bg-brand-paper dark:bg-[#090B0A]"
    >
      <WhatChangedIndex v-bind="$attrs" bare />
    </section>
  </PublicLayout>
</template>
