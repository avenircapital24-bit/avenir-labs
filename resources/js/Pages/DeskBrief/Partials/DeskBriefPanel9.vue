<template>
  <div class="card w-full">
    <div class="chd">
      <div class="t"><b>9.</b>RISK MONITOR</div>
      <div class="meta" :class="riskTrendClass">
        {{ riskTrendIcon }} {{ riskTrendText }}
      </div>
    </div>
    
    <div class="risk table-scroll-wrapper space-y-1.5 py-1">
      <div 
        v-for="(r, idx) in riskItems" 
        :key="idx" 
        class="rkr flex items-center justify-between py-1 border-b border-[var(--line)] last:border-none"
      >
        <span class="n text-xs text-[var(--ink2)] font-medium">{{ r.name }}</span>
        <span 
          class="lvl px-2 py-0.5 rounded text-[10px] font-bold flex items-center gap-1"
          :class="getSeverityClass(r.severity)"
        >
          <span class="dt w-1.5 h-1.5 rounded-full inline-block" :class="getDotClass(r.severity)"></span>
          {{ r.severity }} <span v-if="r.trend" class="text-[9px] ml-0.5">{{ r.trend }}</span>
        </span>
      </div>
    </div>

    <div class="rkidx mt-3 pt-2 border-t border-white/10 flex items-center justify-between">
      <div class="flex-1 mr-3">
        <div class="lab text-[10px] font-bold text-[var(--muted)] uppercase tracking-wider mb-1">
          Risk Index (Composite)
        </div>
        <div class="rkbar bg-[var(--brand-border)] rounded-full h-2 overflow-hidden w-full max-w-[180px]">
          <i 
            class="h-full block transition-all duration-500 rounded-full" 
            :class="riskBarColor"
            :style="{ width: riskIndex + '%' }"
          ></i>
        </div>
      </div>
      <div class="v text-lg font-black text-[var(--ink)] font-mono">
        {{ riskIndex }}<span class="text-xs text-[var(--muted)] font-normal">/100</span>
      </div>
    </div>

    <div class="csrc mt-2 text-[11px] text-[var(--muted)] italic bg-[var(--inset)] p-2 rounded-[4px] border border-[var(--line)]">
      {{ transitionWatch }}
    </div>
  </div>
</template>

<script setup>
import { computed } from 'vue';

const props = defineProps({
  riskData: {
    type: Object,
    default: () => ({})
  }
});

const defaultItems = [
  { name: 'US Policy / Rates Shock', severity: 'High', trend: '▲' },
  { name: 'Geopolitical Tension', severity: 'High', trend: '' },
  { name: 'Global Recession Risk', severity: 'Medium', trend: '' },
  { name: 'China Growth Slowdown', severity: 'Medium', trend: '' },
  { name: 'Commodity Price Shock', severity: 'Medium', trend: '' },
  { name: 'IDR Volatility', severity: 'Low', trend: '▲' },
  { name: 'Domestic Policy Risk', severity: 'Low', trend: '' },
];

const riskItems = computed(() => {
  if (props.riskData && props.riskData.items && props.riskData.items.length > 0) {
    return props.riskData.items;
  }
  return defaultItems;
});

const riskIndex = computed(() => {
  if (props.riskData && typeof props.riskData.riskIndex === 'number') {
    return props.riskData.riskIndex;
  }
  return 55;
});

const riskTrendText = computed(() => {
  return props.riskData?.trend || 'rising';
});

const riskTrendIcon = computed(() => {
  const t = (riskTrendText.value || '').toLowerCase();
  if (t.includes('rising') || t.includes('up')) return '↑';
  if (t.includes('easing') || t.includes('down')) return '↓';
  return '→';
});

const riskTrendClass = computed(() => {
  const t = (riskTrendText.value || '').toLowerCase();
  if (t.includes('rising') || t.includes('high')) return 'amb';
  if (t.includes('easing') || t.includes('low')) return 'grn';
  return 'neu';
});

const transitionWatch = computed(() => {
  return props.riskData?.transitionWatch || 'Transition watch: yield SBN > 7.0% atau DXY break → naikkan ke Defensive.';
});

const riskBarColor = computed(() => {
  const v = riskIndex.value;
  if (v >= 70) return 'bg-rose-500';
  if (v >= 50) return 'bg-amber-500';
  return 'bg-emerald-500';
});

function getSeverityClass(sev) {
  const s = (sev || '').toLowerCase();
  if (s === 'high') return 'lvl-high text-rose-400 bg-rose-500/10 border border-rose-500/30';
  if (s === 'medium' || s === 'med') return 'lvl-med text-amber-400 bg-amber-500/10 border border-amber-500/30';
  return 'lvl-low text-emerald-400 bg-emerald-500/10 border border-emerald-500/30';
}

function getDotClass(sev) {
  const s = (sev || '').toLowerCase();
  if (s === 'high') return 'bg-rose-500 animate-pulse';
  if (s === 'medium' || s === 'med') return 'bg-amber-500';
  return 'bg-emerald-500';
}
</script>
