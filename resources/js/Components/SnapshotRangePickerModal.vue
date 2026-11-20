<script setup>
import { ref, computed, watch } from 'vue';
import { Calendar, ChevronDown, Check, X } from 'lucide-vue-next';

const props = defineProps({
  modelValue: {
    type: String,
    default: '0>0',
  },
  dates: {
    type: Array,
    default: () => [], // array of date strings ordered oldest -> newest
  },
  mode: {
    type: String,
    default: 'daily', // 'daily' | 'monthly'
  },
});

const emit = defineEmits(['update:modelValue']);

const isOpen = ref(false);
const draftStartIdx = ref(0);
const draftEndIdx = ref(0);

const parsedCurrent = computed(() => {
  const maxIdx = Math.max(0, props.dates.length - 1);
  const parts = String(props.modelValue || '0>0').split('>').map(Number);
  const s = Math.max(0, Math.min(maxIdx, Number.isFinite(parts[0]) ? parts[0] : 0));
  const e = Math.max(s, Math.min(maxIdx, Number.isFinite(parts[1]) ? parts[1] : maxIdx));
  return { s, e };
});

const triggerLabel = computed(() => {
  if (!props.dates.length) return '—';
  const { s, e } = parsedCurrent.value;
  if (s === e) return props.dates[e] || '—';
  return `${props.dates[s] || '—'} → ${props.dates[e] || '—'}`;
});

const presets = computed(() => {
  const n = props.dates.length;
  const last = Math.max(0, n - 1);
  if (n <= 1) return [{ id: 'all', label: 'Semua Rentang', s: 0, e: 0 }];

  const getYear = (d) => {
    const str = String(d || '');
    const m = str.match(/\b(20\d{2})\b/);
    return m ? m[1] : '';
  };
  const lastYear = getYear(props.dates[last]);
  let ytdStart = 0;
  if (lastYear) {
    const idx = props.dates.findIndex((d) => getYear(d) === lastYear);
    if (idx >= 0) ytdStart = idx;
  }

  if (props.mode === 'monthly') {
    return [
      { id: 'latest', label: 'Periode Terakhir (1 Bulan)', s: Math.max(0, last - 1), e: last },
      { id: 'last_3', label: 'Last 3 Positions', s: Math.max(0, last - 2), e: last },
      { id: 'ytd', label: 'Year to Date', s: ytdStart, e: last },
      { id: 'all', label: 'Semua Rentang', s: 0, e: last },
    ];
  }

  return [
    { id: 'all', label: 'Semua Rentang', s: 0, e: last },
    { id: '1d', label: 'Last 1 Day', s: last, e: last },
    { id: '3d', label: 'Last 3 Days', s: Math.max(0, last - 2), e: last },
    { id: '7d', label: 'Last 7 Days', s: Math.max(0, last - 4), e: last },
    { id: '1m', label: 'Last 1 Month', s: Math.max(0, last - 19), e: last },
    { id: 'ytd', label: 'Year to Date', s: ytdStart, e: last },
    { id: '1y', label: 'Last 1 Year', s: Math.max(0, last - 249), e: last },
  ];
});

const activePresetId = computed(() => {
  const match = presets.value.find((p) => p.s === draftStartIdx.value && p.e === draftEndIdx.value);
  return match ? match.id : 'custom';
});

watch(
  () => props.modelValue,
  () => {
    draftStartIdx.value = parsedCurrent.value.s;
    draftEndIdx.value = parsedCurrent.value.e;
  },
  { immediate: true }
);

function openModal() {
  draftStartIdx.value = parsedCurrent.value.s;
  draftEndIdx.value = parsedCurrent.value.e;
  isOpen.value = true;
}

function selectPreset(p) {
  draftStartIdx.value = p.s;
  draftEndIdx.value = p.e;
}

function onStartChange() {
  const minGap = props.mode === 'monthly' && props.dates.length >= 2 ? 1 : 0;
  if (draftStartIdx.value > draftEndIdx.value - minGap) {
    draftEndIdx.value = Math.min(props.dates.length - 1, draftStartIdx.value + minGap);
  }
}

function onEndChange() {
  const minGap = props.mode === 'monthly' && props.dates.length >= 2 ? 1 : 0;
  if (draftEndIdx.value < draftStartIdx.value + minGap) {
    draftStartIdx.value = Math.max(0, draftEndIdx.value - minGap);
  }
}

function applySelection() {
  emit('update:modelValue', `${draftStartIdx.value}>${draftEndIdx.value}`);
  isOpen.value = false;
}
</script>

<template>
  <div class="av-period-wrap">
    <button
      type="button"
      class="av-period-trigger active"
      @click="openModal"
    >
      <span class="num">{{ triggerLabel }}</span>
      <ChevronDown class="w-3.5 h-3.5 opacity-75" />
    </button>

    <Teleport to="body">
      <div v-if="isOpen" class="av-pm-overlay" @click.self="isOpen = false">
        <div class="av-pm-sheet" role="dialog" aria-modal="true" aria-label="Pilih Periode">
          <div class="av-pm-handle"></div>
          <div class="av-pm-header">
            <span class="av-pm-spacer"></span>
            <h3 class="av-pm-title">Periode</h3>
            <button type="button" class="av-pm-close" @click="isOpen = false" aria-label="Tutup">
              <X class="w-4 h-4" />
            </button>
          </div>

          <div class="av-pm-list">
            <button
              v-for="p in presets"
              :key="p.id"
              type="button"
              class="av-pm-item"
              :class="{ selected: activePresetId === p.id }"
              @click="selectPreset(p)"
            >
              <span>{{ p.label }}</span>
              <span class="av-pm-radio">
                <Check v-if="activePresetId === p.id" class="w-3 h-3 text-[#0b0f14]" :stroke-width="3" />
              </span>
            </button>
          </div>

          <div class="av-pm-bottom">
            <div class="av-pm-range">
              <div class="av-pm-col">
                <div class="av-pm-lbl">Start</div>
                <div class="av-pm-datebox">
                  <select v-model.number="draftStartIdx" class="av-pm-select" @change="onStartChange">
                    <option
                      v-for="(dt, idx) in dates"
                      :key="`s-${idx}`"
                      :value="idx"
                      :disabled="mode === 'monthly' && dates.length >= 2 && idx >= dates.length - 1"
                    >
                      {{ dt }}
                    </option>
                  </select>
                  <Calendar class="w-4 h-4 text-slate-400 shrink-0 pointer-events-none" />
                </div>
              </div>
              <span class="av-pm-dash">-</span>
              <div class="av-pm-col">
                <div class="av-pm-lbl">End</div>
                <div class="av-pm-datebox">
                  <select v-model.number="draftEndIdx" class="av-pm-select" @change="onEndChange">
                    <option
                      v-for="(dt, idx) in dates"
                      :key="`e-${idx}`"
                      :value="idx"
                      :disabled="mode === 'monthly' && dates.length >= 2 && idx <= 0"
                    >
                      {{ dt }}
                    </option>
                  </select>
                  <Calendar class="w-4 h-4 text-slate-400 shrink-0 pointer-events-none" />
                </div>
              </div>
            </div>

            <button type="button" class="av-pm-apply" @click="applySelection">
              Apply
            </button>
          </div>
        </div>
      </div>
    </Teleport>
  </div>
</template>

<style scoped>
.av-period-wrap {
  display: inline-flex;
}
.av-period-trigger {
  display: inline-flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
  padding: 6px 12px;
  border-radius: 8px;
  border: 1px solid rgba(34, 201, 141, 0.45);
  background: rgba(34, 201, 141, 0.08);
  color: #e2e8f0;
  font-size: 12px;
  font-weight: 600;
  cursor: pointer;
  white-space: nowrap;
  transition: all 0.15s ease;
}
.av-period-trigger:hover {
  border-color: rgba(34, 201, 141, 0.75);
  background: rgba(34, 201, 141, 0.14);
}

.av-pm-overlay {
  position: fixed;
  inset: 0;
  z-index: 9999;
  display: flex;
  align-items: flex-end;
  justify-content: center;
  background: rgba(0, 0, 0, 0.68);
  backdrop-filter: blur(4px);
}
@media (min-width: 640px) {
  .av-pm-overlay {
    align-items: center;
    padding: 16px;
  }
}

.av-pm-sheet {
  width: 100%;
  max-width: 440px;
  max-height: 85vh;
  background: #1b1d21;
  border: 1px solid rgba(255, 255, 255, 0.1);
  border-radius: 20px 20px 0 0;
  display: flex;
  flex-direction: column;
  overflow: hidden;
  box-shadow: 0 -10px 40px rgba(0, 0, 0, 0.65);
}
@media (min-width: 640px) {
  .av-pm-sheet {
    border-radius: 16px;
  }
}

.av-pm-handle {
  width: 38px;
  height: 4px;
  border-radius: 999px;
  background: rgba(255, 255, 255, 0.22);
  margin: 10px auto 2px;
}
.av-pm-header {
  display: grid;
  grid-template-columns: 32px 1fr 32px;
  align-items: center;
  padding: 6px 16px 10px;
}
.av-pm-title {
  text-align: center;
  font-size: 14px;
  font-weight: 700;
  color: #f8fafc;
  margin: 0;
}
.av-pm-close {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  background: transparent;
  border: none;
  color: #94a3b8;
  cursor: pointer;
  padding: 4px;
  border-radius: 6px;
}
.av-pm-close:hover {
  background: rgba(255, 255, 255, 0.08);
  color: #fff;
}

.av-pm-list {
  flex: 1;
  overflow-y: auto;
  padding: 4px 16px 10px;
  display: flex;
  flex-direction: column;
  gap: 2px;
}
.av-pm-item {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 11px 6px;
  background: transparent;
  border: none;
  color: #cbd5e1;
  font-size: 13.5px;
  cursor: pointer;
  border-radius: 8px;
  transition: background 0.12s ease, color 0.12s ease;
}
.av-pm-item:hover {
  background: rgba(255, 255, 255, 0.04);
  color: #fff;
}
.av-pm-item.selected {
  color: #fff;
  font-weight: 600;
}
.av-pm-radio {
  width: 20px;
  height: 20px;
  border-radius: 50%;
  border: 1.5px solid #475569;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  transition: all 0.15s ease;
}
.av-pm-item.selected .av-pm-radio {
  background: #22c98d;
  border-color: #22c98d;
}

.av-pm-bottom {
  padding: 14px 16px 18px;
  border-top: 1px solid rgba(255, 255, 255, 0.08);
  background: #17191d;
  display: flex;
  flex-direction: column;
  gap: 14px;
}
.av-pm-range {
  display: grid;
  grid-template-columns: 1fr auto 1fr;
  align-items: end;
  gap: 10px;
}
.av-pm-lbl {
  font-size: 11.5px;
  color: #94a3b8;
  font-weight: 600;
  margin-bottom: 6px;
}
.av-pm-dash {
  color: #64748b;
  padding-bottom: 10px;
  font-weight: 600;
}
.av-pm-datebox {
  position: relative;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 6px;
  padding: 6px 4px;
  border-bottom: 1px solid rgba(255, 255, 255, 0.16);
}
.av-pm-datebox:hover {
  border-bottom-color: #22c98d;
}
.av-pm-select {
  appearance: none;
  -webkit-appearance: none;
  background: transparent;
  border: none;
  outline: none;
  color: #f1f5f9;
  font-size: 12.5px;
  font-weight: 500;
  width: 100%;
  cursor: pointer;
}
.av-pm-select option {
  background: #1b1d21;
  color: #f1f5f9;
}
.av-pm-apply {
  width: 100%;
  padding: 11px 0;
  background: #10b981;
  border: none;
  border-radius: 10px;
  color: #07130e;
  font-weight: 700;
  font-size: 14px;
  cursor: pointer;
  transition: background 0.15s ease;
}
.av-pm-apply:hover {
  background: #0ea572;
}
</style>

