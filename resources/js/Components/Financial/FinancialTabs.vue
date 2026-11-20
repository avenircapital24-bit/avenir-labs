<script setup>
import { defineProps, defineEmits } from 'vue';

const props = defineProps({
  modelValue: {
    type: String,
    default: 'revenue',
  },
  tabs: {
    type: Array,
    default: () => [
      { key: 'revenue', label: 'Pendapatan' },
      { key: 'pretax_profit', label: 'Laba sebelum pajak' },
      { key: 'net_income', label: 'Laba bersih' },
    ],
  },
});

const emit = defineEmits(['update:modelValue', 'change']);

function selectTab(key) {
  if (props.modelValue !== key) {
    emit('update:modelValue', key);
    emit('change', key);
  }
}

function handleKeyDown(event, key) {
  if (event.key === 'Enter' || event.key === ' ') {
    event.preventDefault();
    selectTab(key);
  }
}
</script>

<template>
  <div
    class="w-full overflow-x-auto scrollbar-none flex items-center gap-1.5 py-1 select-none focus:outline-none"
    role="tablist"
    aria-label="Financial Metric Tabs"
  >
    <button
      v-for="tab in tabs"
      :key="tab.key"
      type="button"
      role="tab"
      :aria-selected="modelValue === tab.key"
      :tabindex="modelValue === tab.key ? 0 : -1"
      @click="selectTab(tab.key)"
      @keydown="handleKeyDown($event, tab.key)"
      class="px-4 py-2.5 rounded-full text-xs sm:text-sm font-medium transition-all duration-200 shrink-0 whitespace-nowrap min-h-[44px] flex items-center justify-center cursor-pointer border focus:outline-none focus-visible:ring-2 focus-visible:ring-[#20D878]/50"
      :class="[
        modelValue === tab.key
          ? 'bg-[#0D3824] text-[#20D878] border-[#20D878]/35 shadow-[0_0_12px_rgba(32,216,120,0.22)] font-semibold'
          : 'bg-transparent text-[#7E8B87] hover:text-[#F5F7F6] hover:bg-white/[0.04] border-transparent font-normal'
      ]"
    >
      {{ tab.label }}
    </button>
  </div>
</template>

<style scoped>
.scrollbar-none::-webkit-scrollbar {
  display: none;
}
.scrollbar-none {
  -ms-overflow-style: none;
  scrollbar-width: none;
}
</style>
