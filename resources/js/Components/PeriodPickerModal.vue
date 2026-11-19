<script setup>
import { ref, computed, watch, nextTick } from 'vue';
import { Calendar, ChevronDown, ChevronLeft, Check, X } from 'lucide-vue-next';

const props = defineProps({
  modelValue: {
    type: Object,
    default: () => ({ preset: 'all', start: '', end: '' }),
  },
  anchorDate: {
    type: String,
    default: '', // YYYY-MM-DD
  },
  buttonClass: {
    type: String,
    default: '',
  },
});

const emit = defineEmits(['update:modelValue', 'apply']);

const isOpen = ref(false);
const draftPreset = ref(props.modelValue?.preset || 'all');
const draftStart = ref(props.modelValue?.start || '');
const draftEnd = ref(props.modelValue?.end || '');

// Sub-sheet Wheel Date Picker state (Start Date / End Date — Gambar 3)
const wheelTarget = ref(null); // null | 'start' | 'end'
const wheelDay = ref(1);
const wheelMonth = ref(1);
const wheelYear = ref(new Date().getFullYear());
const wheelInputText = ref('');

const dayWheelRef = ref(null);
const monthWheelRef = ref(null);
const yearWheelRef = ref(null);

const BULAN_SHORT = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
const BULAN_LONG = [
  'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
  'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
];

const presets = [
  { id: 'all', label: 'Semua Periode' },
  { id: '1d', label: 'Last 1 Day' },
  { id: '3d', label: 'Last 3 Days' },
  { id: '7d', label: 'Last 7 Days' },
  { id: '1m', label: 'Last 1 Month' },
  { id: 'ytd', label: 'Year to Date' },
  { id: '1y', label: 'Last 1 Year' },
];

const wheelYears = computed(() => {
  const curY = new Date().getFullYear();
  const minY = 2020;
  const maxY = Math.max(curY + 2, wheelYear.value + 2);
  const arr = [];
  for (let y = minY; y <= maxY; y++) arr.push(y);
  return arr;
});

const daysInSelectedMonth = computed(() => {
  return new Date(wheelYear.value, wheelMonth.value, 0).getDate();
});

const wheelDays = computed(() => {
  const count = daysInSelectedMonth.value;
  const arr = [];
  for (let d = 1; d <= count; d++) arr.push(d);
  return arr;
});

watch(daysInSelectedMonth, (maxD) => {
  if (wheelDay.value > maxD) {
    wheelDay.value = maxD;
  }
});

function syncWheelInputText() {
  const dd = String(wheelDay.value).padStart(2, '0');
  const mm = String(wheelMonth.value).padStart(2, '0');
  wheelInputText.value = `${dd}/${mm}/${wheelYear.value}`;
}

watch([wheelDay, wheelMonth, wheelYear], () => {
  if (wheelTarget.value) syncWheelInputText();
});

function getAnchorIso() {
  if (props.anchorDate && /^\d{4}-\d{2}-\d{2}$/.test(props.anchorDate)) {
    return props.anchorDate;
  }
  const now = new Date();
  const y = now.getFullYear();
  const m = String(now.getMonth() + 1).padStart(2, '0');
  const d = String(now.getDate()).padStart(2, '0');
  return `${y}-${m}-${d}`;
}

function addDaysIso(iso, deltaDays) {
  const [y, m, d] = iso.split('-').map(Number);
  const dt = new Date(y, m - 1, d);
  dt.setDate(dt.getDate() + deltaDays);
  return `${dt.getFullYear()}-${String(dt.getMonth() + 1).padStart(2, '0')}-${String(dt.getDate()).padStart(2, '0')}`;
}

function addMonthsIso(iso, deltaMonths) {
  const [y, m, d] = iso.split('-').map(Number);
  const dt = new Date(y, m - 1 + deltaMonths, d);
  return `${dt.getFullYear()}-${String(dt.getMonth() + 1).padStart(2, '0')}-${String(dt.getDate()).padStart(2, '0')}`;
}

function calcRangeForPreset(presetId) {
  const end = getAnchorIso();
  if (presetId === 'all') return { start: '', end: '' };
  if (presetId === '1d') return { start: end, end };
  if (presetId === '3d') return { start: addDaysIso(end, -2), end };
  if (presetId === '7d') return { start: addDaysIso(end, -6), end };
  if (presetId === '1m') return { start: addMonthsIso(end, -1), end };
  if (presetId === 'ytd') return { start: `${end.slice(0, 4)}-01-01`, end };
  if (presetId === '1y') return { start: addMonthsIso(end, -12), end };
  return { start: draftStart.value, end: draftEnd.value };
}

function fmtShort(iso) {
  if (!iso || !/^\d{4}-\d{2}-\d{2}$/.test(iso)) return '—';
  const [y, m, d] = iso.split('-').map(Number);
  return `${d} ${BULAN_SHORT[m - 1]} ${String(y).slice(2)}`;
}

function fmtLong(iso) {
  if (!iso || !/^\d{4}-\d{2}-\d{2}$/.test(iso)) return 'Semua';
  const [y, m, d] = iso.split('-').map(Number);
  return `${d} ${BULAN_SHORT[m - 1]} ${y}`;
}

const triggerLabel = computed(() => {
  const cur = props.modelValue || {};
  if (!cur.start && !cur.end) return 'Semua Periode';
  if (cur.start && cur.end && cur.start === cur.end) return fmtShort(cur.end);
  return `${fmtShort(cur.start)} - ${fmtShort(cur.end)}`;
});

watch(
  () => props.modelValue,
  (val) => {
    if (!val) return;
    draftPreset.value = val.preset || 'all';
    draftStart.value = val.start || '';
    draftEnd.value = val.end || '';
  },
  { deep: true }
);

function openModal() {
  const cur = props.modelValue || {};
  draftPreset.value = cur.preset || 'all';
  if (cur.start || cur.end) {
    draftStart.value = cur.start || '';
    draftEnd.value = cur.end || '';
  } else {
    const r = calcRangeForPreset(draftPreset.value);
    draftStart.value = r.start;
    draftEnd.value = r.end;
  }
  wheelTarget.value = null;
  isOpen.value = true;
}

function selectPreset(id) {
  draftPreset.value = id;
  const r = calcRangeForPreset(id);
  draftStart.value = r.start;
  draftEnd.value = r.end;
}

function scrollWheelToValues(smooth = false) {
  const itemH = 44;
  const behavior = smooth ? 'smooth' : 'auto';
  if (dayWheelRef.value) {
    dayWheelRef.value.scrollTo({ top: (wheelDay.value - 1) * itemH, behavior });
  }
  if (monthWheelRef.value) {
    monthWheelRef.value.scrollTo({ top: (wheelMonth.value - 1) * itemH, behavior });
  }
  if (yearWheelRef.value) {
    const yIdx = Math.max(0, wheelYears.value.indexOf(wheelYear.value));
    yearWheelRef.value.scrollTo({ top: yIdx * itemH, behavior });
  }
}

function openWheelPicker(target) {
  const currentIso = target === 'start' ? draftStart.value : draftEnd.value;
  const seedIso = (currentIso && /^\d{4}-\d{2}-\d{2}$/.test(currentIso)) ? currentIso : getAnchorIso();
  const [y, m, d] = seedIso.split('-').map(Number);
  wheelYear.value = y;
  wheelMonth.value = m;
  wheelDay.value = d;
  wheelTarget.value = target;
  syncWheelInputText();
  nextTick(() => scrollWheelToValues(false));
}

let wheelTimers = {};
function onWheelScroll(type, el) {
  if (!el) return;
  clearTimeout(wheelTimers[type]);
  wheelTimers[type] = setTimeout(() => {
    const idx = Math.round(el.scrollTop / 44);
    if (type === 'day') {
      const clamped = Math.max(0, Math.min(wheelDays.value.length - 1, idx));
      wheelDay.value = wheelDays.value[clamped];
    } else if (type === 'month') {
      const clamped = Math.max(0, Math.min(11, idx));
      wheelMonth.value = clamped + 1;
    } else if (type === 'year') {
      const clamped = Math.max(0, Math.min(wheelYears.value.length - 1, idx));
      wheelYear.value = wheelYears.value[clamped];
    }
  }, 60);
}

function pickWheelItem(type, val) {
  if (type === 'day') wheelDay.value = val;
  else if (type === 'month') wheelMonth.value = val;
  else if (type === 'year') wheelYear.value = val;
  nextTick(() => scrollWheelToValues(true));
}

function onWheelInputChange() {
  const raw = wheelInputText.value.trim();
  let y, m, d;
  let match = raw.match(/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{4})$/);
  if (match) {
    d = Number(match[1]);
    m = Number(match[2]);
    y = Number(match[3]);
  } else if ((match = raw.match(/^(\d{4})[\/\-](\d{1,2})[\/\-](\d{1,2})$/))) {
    y = Number(match[1]);
    m = Number(match[2]);
    d = Number(match[3]);
  }
  if (y && m >= 1 && m <= 12 && d >= 1 && d <= 31) {
    wheelYear.value = y;
    wheelMonth.value = m;
    const maxD = new Date(y, m, 0).getDate();
    wheelDay.value = Math.min(d, maxD);
    nextTick(() => scrollWheelToValues(true));
  }
}

function confirmWheelDate() {
  const dd = String(wheelDay.value).padStart(2, '0');
  const mm = String(wheelMonth.value).padStart(2, '0');
  const pickedIso = `${wheelYear.value}-${mm}-${dd}`;
  if (wheelTarget.value === 'start') {
    draftStart.value = pickedIso;
    if (!draftEnd.value) draftEnd.value = getAnchorIso();
  } else {
    draftEnd.value = pickedIso;
    if (!draftStart.value) draftStart.value = pickedIso;
  }
  draftPreset.value = 'custom';
  if (draftStart.value && draftEnd.value && draftStart.value > draftEnd.value) {
    const tmp = draftStart.value;
    draftStart.value = draftEnd.value;
    draftEnd.value = tmp;
  }
  wheelTarget.value = null;
}

function applySelection() {
  const payload = {
    preset: draftPreset.value,
    start: draftStart.value || '',
    end: draftEnd.value || '',
  };
  emit('update:modelValue', payload);
  emit('apply', payload);
  isOpen.value = false;
}
</script>

<template>
  <div class="av-period-wrap">
    <button
      type="button"
      class="av-period-trigger"
      :class="[{ active: Boolean(modelValue?.start || modelValue?.end) }, buttonClass]"
      @click="openModal"
    >
      <span>{{ triggerLabel }}</span>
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
              :class="{ selected: draftPreset === p.id }"
              @click="selectPreset(p.id)"
            >
              <span>{{ p.label }}</span>
              <span class="av-pm-radio">
                <Check v-if="draftPreset === p.id" class="w-3 h-3 text-[#0b0f14]" :stroke-width="3" />
              </span>
            </button>
          </div>

          <div class="av-pm-bottom">
            <div class="av-pm-range">
              <div class="av-pm-col">
                <div class="av-pm-lbl">Start</div>
                <button type="button" class="av-pm-datebox" @click="openWheelPicker('start')">
                  <span class="av-pm-dateval">{{ fmtLong(draftStart) }}</span>
                  <Calendar class="w-4 h-4 text-slate-400 shrink-0" />
                </button>
              </div>
              <span class="av-pm-dash">-</span>
              <div class="av-pm-col">
                <div class="av-pm-lbl">End</div>
                <button type="button" class="av-pm-datebox" @click="openWheelPicker('end')">
                  <span class="av-pm-dateval">{{ fmtLong(draftEnd) }}</span>
                  <Calendar class="w-4 h-4 text-slate-400 shrink-0" />
                </button>
              </div>
            </div>

            <button type="button" class="av-pm-apply" @click="applySelection">
              Apply
            </button>
          </div>
        </div>

        <!-- Wheel Date Picker Sub-Sheet (Gambar 3 Stockbit Style) -->
        <div v-if="wheelTarget" class="av-pm-wheel-sheet" role="dialog" aria-modal="true" :aria-label="wheelTarget === 'start' ? 'Start Date' : 'End Date'">
          <div class="av-pm-handle"></div>
          <div class="av-pm-header">
            <button type="button" class="av-pm-close" @click="wheelTarget = null" aria-label="Kembali">
              <ChevronLeft class="w-5 h-5" />
            </button>
            <h3 class="av-pm-title">{{ wheelTarget === 'start' ? 'Start Date' : 'End Date' }}</h3>
            <span class="av-pm-spacer"></span>
          </div>

          <div class="av-pm-wheel-input-wrap">
            <input
              v-model="wheelInputText"
              type="text"
              placeholder="DD/MM/YYYY"
              class="av-pm-wheel-input"
              @change="onWheelInputChange"
              @keyup.enter="onWheelInputChange"
            />
            <Calendar class="w-4 h-4 text-[#22c98d] shrink-0" />
          </div>

          <div class="av-pm-wheels">
            <div class="av-pm-hl"></div>
            <div ref="dayWheelRef" class="av-pm-wheel" @scroll="onWheelScroll('day', dayWheelRef)">
              <div class="av-pm-pad"></div>
              <button
                v-for="d in wheelDays"
                :key="d"
                type="button"
                class="av-pm-witem"
                :class="{ on: d === wheelDay }"
                @click="pickWheelItem('day', d)"
              >
                {{ d }}
              </button>
              <div class="av-pm-pad"></div>
            </div>
            <div ref="monthWheelRef" class="av-pm-wheel" @scroll="onWheelScroll('month', monthWheelRef)">
              <div class="av-pm-pad"></div>
              <button
                v-for="(mName, idx) in BULAN_LONG"
                :key="mName"
                type="button"
                class="av-pm-witem"
                :class="{ on: idx + 1 === wheelMonth }"
                @click="pickWheelItem('month', idx + 1)"
              >
                {{ mName }}
              </button>
              <div class="av-pm-pad"></div>
            </div>
            <div ref="yearWheelRef" class="av-pm-wheel" @scroll="onWheelScroll('year', yearWheelRef)">
              <div class="av-pm-pad"></div>
              <button
                v-for="y in wheelYears"
                :key="y"
                type="button"
                class="av-pm-witem"
                :class="{ on: y === wheelYear }"
                @click="pickWheelItem('year', y)"
              >
                {{ y }}
              </button>
              <div class="av-pm-pad"></div>
            </div>
          </div>

          <button type="button" class="av-pm-apply" @click="confirmWheelDate">
            Selesai
          </button>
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
  border: 1px solid rgba(255, 255, 255, 0.12);
  background: rgba(255, 255, 255, 0.04);
  color: #e2e8f0;
  font-size: 12px;
  font-weight: 500;
  cursor: pointer;
  white-space: nowrap;
  transition: all 0.15s ease;
}
.av-period-trigger:hover {
  border-color: rgba(34, 201, 141, 0.6);
  background: rgba(34, 201, 141, 0.08);
}
.av-period-trigger.active {
  border-color: rgba(34, 201, 141, 0.55);
  color: #35d68f;
  background: rgba(34, 201, 141, 0.1);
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
  width: 100%;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
  padding: 8px 4px;
  background: transparent;
  border: none;
  border-bottom: 1px solid rgba(255, 255, 255, 0.16);
  cursor: pointer;
  text-align: left;
}
.av-pm-datebox:hover {
  border-bottom-color: #22c98d;
}
.av-pm-dateval {
  font-size: 13px;
  color: #f1f5f9;
  font-weight: 500;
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
.av-pm-wheel-sheet {
  position: fixed;
  z-index: 10002;
  width: min(440px, 100vw);
  background: #1f2228;
  border: 1px solid rgba(255, 255, 255, 0.08);
  border-radius: 18px 18px 14px 14px;
  padding: 10px 18px 18px;
  box-shadow: 0 24px 60px rgba(0, 0, 0, 0.72);
  display: flex;
  flex-direction: column;
  gap: 14px;
}
.av-pm-wheel-input-wrap {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
  padding: 9px 14px;
  background: rgba(255, 255, 255, 0.03);
  border: 1px solid rgba(255, 255, 255, 0.14);
  border-radius: 8px;
}
.av-pm-wheel-input {
  flex: 1;
  min-width: 0;
  background: transparent;
  border: none;
  outline: none;
  color: #f1f5f9;
  font-size: 13px;
  font-weight: 500;
  text-align: center;
}
.av-pm-wheels {
  position: relative;
  display: grid;
  grid-template-columns: 0.9fr 1.4fr 1fr;
  height: 220px;
  overflow: hidden;
  user-select: none;
}
.av-pm-hl {
  position: absolute;
  left: 0;
  right: 0;
  top: 88px;
  height: 44px;
  background: rgba(255, 255, 255, 0.07);
  border-radius: 999px;
  pointer-events: none;
}
.av-pm-wheel {
  height: 220px;
  overflow-y: auto;
  scroll-snap-type: y mandatory;
  scrollbar-width: none;
  position: relative;
  z-index: 1;
}
.av-pm-wheel::-webkit-scrollbar {
  display: none;
}
.av-pm-pad {
  height: 88px;
}
.av-pm-witem {
  width: 100%;
  height: 44px;
  display: flex;
  align-items: center;
  justify-content: center;
  scroll-snap-align: center;
  background: transparent;
  border: none;
  color: #64748b;
  font-size: 14.5px;
  font-weight: 500;
  cursor: pointer;
  transition: color 0.12s ease, font-size 0.12s ease;
}
.av-pm-witem.on {
  color: #ffffff;
  font-weight: 700;
  font-size: 16px;
}
</style>

