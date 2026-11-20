<script setup>
import { defineProps, defineEmits } from 'vue';

const props = defineProps({
  modelValue: {
    type: String,
    default: 'quarterly', // 'ttm' | 'quarterly'
  },
  options: {
    type: Array,
    default: () => [
      { key: 'ttm', label: 'TTM' },
      { key: 'quarterly', label: 'Per kuartal' },
    ],
  },
});

const emit = defineEmits(['update:modelValue', 'change']);

function selectPeriod(key) {
  if (props.modelValue !== key) {
    emit('update:modelValue', key);
    emit('change', key);
  }
}

function handleKeyDown(event, key) {
  if (event.key === 'Enter' || event.key === ' ') {
    event.preventDefault();
    selectPeriod(key);
  }
}
</script>

<template>
  <div
    class="bg-[#141E1B] p-1 rounded-full border border-white/5 inline-flex items-center gap-0.5 select-none focus:outline-none"
    role="radiogroup"
    aria-label="Financial Period Selection"
  >
    <button
      v-for="option in options"
      :key="option.key"
      type="button"
      role="radio"
      :aria-checked="modelValue === option.key"
      :tabindex="modelValue === option.key ? 0 : -1"
      @click="selectPeriod(option.key)"
      @keydown="handleKeyDown($event, option.key)"
      class="px-3.5 py-1.5 rounded-full text-xs font-semibold transition-all duration-200 shrink-0 cursor-pointer min-h-[34px] flex items-center justify-center focus:outline-none focus-visible:ring-2 focus-visible:ring-[#F5AE28]/50"
      :class="[
        modelValue === option.key
          ? 'bg-[#F5AE28] text-[#0D1513] font-semibold shadow-[0_0_10px_rgba(245,174,40,0.35)]'
          : 'bg-transparent text-[#7E8B87] hover:text-[#F5F7F6] font-medium'
      ]"
    >
      {{ option.label }}
    </button>
  </div>
</template>
