<script setup>
import { computed } from 'vue';
import { formatFinancialValue, formatPercentage } from '@/Utils/financialFormatter';

const props = defineProps({
  value: {
    type: [Number, String],
    default: 2070,
  },
  yoy: {
    type: [Number, String],
    default: -90.9,
  },
  periodLabel: {
    type: String,
    default: '26 Q1',
  },
  unit: {
    type: String,
    default: 'miliar',
  },
});

const formattedValue = computed(() => {
  if (typeof props.value === 'string' && (props.value.endsWith('T') || props.value.endsWith('M'))) {
    return props.value;
  }
  return formatFinancialValue(props.value, props.unit);
});

const formattedYoY = computed(() => {
  return formatPercentage(props.yoy);
});

const yoyNum = computed(() => {
  if (props.yoy === null || props.yoy === undefined || props.yoy === '') return 0;
  return Number(props.yoy);
});
</script>

<template>
  <div class="flex items-center justify-between gap-2 flex-wrap sm:flex-nowrap my-3 sm:my-4 select-none">
    <!-- Left: Value and YoY Badge -->
    <div class="flex items-center gap-2.5 sm:gap-3 shrink-0 flex-wrap">
      <span class="text-2xl sm:text-3xl font-bold text-[#F5F7F6] tracking-tight leading-none">
        {{ formattedValue }}
      </span>

      <div
        v-if="yoy !== null && yoy !== undefined && yoy !== ''"
        class="inline-flex items-center px-2.5 py-1 rounded-md text-xs font-semibold tracking-wide border"
        :class="[
          yoyNum < 0
            ? 'bg-[#F05A67]/15 text-[#F05A67] border-[#F05A67]/25'
            : yoyNum > 0
            ? 'bg-[#20D878]/15 text-[#20D878] border-[#20D878]/25'
            : 'bg-white/10 text-[#7E8B87] border-white/10'
        ]"
      >
        <span>{{ formattedYoY }} YoY</span>
      </div>
    </div>

    <!-- Right: Period Badge -->
    <div class="inline-flex items-center px-3 py-1.5 rounded-md text-xs sm:text-sm font-semibold tracking-wide bg-[#20D878]/15 text-[#20D878] border border-[#20D878]/30 shrink-0 shadow-[0_0_8px_rgba(32,216,120,0.15)]">
      {{ periodLabel }}
    </div>
  </div>
</template>
