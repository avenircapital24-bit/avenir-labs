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
        class="rkr flex items-center justify-between py-1.5 border-b border-[var(--border)] last:border-none"
      >
        <span class="n text-xs text-[var(--ink)] font-medium">{{ r.name }}</span>
        <span
          class="lvl px-2 py-0.5 rounded text-[10px] font-bold flex items-center gap-1"
          :class="getSeverityClass(r.severity)"
        >
          <span class="dt w-1.5 h-1.5 rounded-full inline-block" :class="getDotClass(r.severity)"></span>
          {{ r.severity }} <span v-if="r.trend" class="text-[9px] ml-0.5">{{ r.trend }}</span>
        </span>
      </div>
    </div>

    <div class="rkidx mt-3 pt-2.5 border-t border-[var(--border)] flex items-center justify-between">
      <div class="flex-1 mr-3">
        <div class="lab text-[10px] font-bold text-[var(--muted)] uppercase tracking-wider mb-1">
          Risk Index (Composite)
        </div>
        <div class="rkbar bg-[var(--border)] rounded-full h-2 overflow-hidden w-full max-w-[180px]">
          <i
            class="h-full block transition-all duration-500 rounded-full"
            :class="riskBarColor"
            :style="{ width: (riskIndex ?? 0) + '%' }"
          ></i>
        </div>
      </div>
      <div class="v text-lg font-black text-[var(--ink)] font-mono">
        {{ riskIndex !== null ? riskIndex : '—' }}<span class="text-xs text-[var(--muted)] font-normal">/100</span>
      </div>
    </div>

    <div class="csrc mt-2.5 text-[11px] text-[var(--muted)] italic bg-[var(--inset)] p-2 rounded-[4px] border border-[var(--border)]">
      {{ transitionWatch }}
    </div>
  </div>
</template>

<script setup>
import { computed } from 'vue';

const props = defineProps({
  riskData: {
    type: Object,
    default: () => ({}),
  },
});

const riskItems = computed(() => {
  if (props.riskData && Array.isArray(props.riskData.items) && props.riskData.items.length > 0) {
    return props.riskData.items;
  }
  return [];
});

const riskIndex = computed(() => {
  const raw = props.riskData?.riskIndex;
  if (raw === null || raw === undefined || raw === '') return null;
  const num = Number(raw);
  if (!Number.isFinite(num)) return null;
  return Math.round(Math.min(100, Math.max(0, num)));
});

const riskTrendText = computed(() => props.riskData?.trend || 'stable');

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

const transitionWatch = computed(() => props.riskData?.transitionWatch || 'Data Risk Monitor belum tersedia.');

const riskBarColor = computed(() => {
  if (riskIndex.value === null) return 'bg-[var(--muted)]';
  if (riskIndex.value >= 60) return 'bg-[var(--status-down)]';
  if (riskIndex.value > 40) return 'bg-[var(--status-warn)]';
  return 'bg-[var(--status-up)]';
});

function getSeverityClass(sev) {
  const s = (sev || '').toLowerCase();
  if (s === 'high') return 'lvl-high sev-high';
  if (s === 'medium' || s === 'med') return 'lvl-med sev-med';
  return 'lvl-low sev-low';
}

function getDotClass(sev) {
  const s = (sev || '').toLowerCase();
  if (s === 'high') return 'dot-high animate-pulse';
  if (s === 'medium' || s === 'med') return 'dot-med';
  return 'dot-low';
}
</script>

<style scoped>
.card .chd .meta.amb {
  color: var(--status-warn);
  font-weight: 600;
}
.card .chd .meta.grn {
  color: var(--status-up);
  font-weight: 600;
}
.card .chd .meta.neu {
  color: var(--muted);
  font-weight: 600;
}
.sev-high {
  color: var(--status-down);
  background: var(--status-down-soft);
  border: 1px solid color-mix(in srgb, var(--status-down) 32%, transparent);
}
.sev-med {
  color: var(--status-warn);
  background: var(--status-warn-soft);
  border: 1px solid color-mix(in srgb, var(--status-warn) 32%, transparent);
}
.sev-low {
  color: var(--status-up);
  background: var(--status-up-soft);
  border: 1px solid color-mix(in srgb, var(--status-up) 32%, transparent);
}
.dot-high {
  background: var(--status-down);
}
.dot-med {
  background: var(--status-warn);
}
.dot-low {
  background: var(--status-up);
}
</style>
