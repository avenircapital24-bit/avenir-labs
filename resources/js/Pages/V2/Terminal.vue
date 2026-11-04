<script setup>
import PublicLayout from '@/Layouts/PublicLayout.vue';
import AvenirTerminalIndex from '@/Pages/AvenirTerminal/Index.vue';

defineProps({
  symbol: { type: String, default: '' },
});
</script>

<template>
  <PublicLayout active="terminal">
    <section
      aria-label="Avenir Terminal"
      class="mx-auto min-w-0 w-full max-w-[1440px] overflow-x-clip border-x border-brand-border bg-brand-paper text-brand-ink"
    >
      <AvenirTerminalIndex :symbol="symbol" bare />
    </section>
  </PublicLayout>
</template>
