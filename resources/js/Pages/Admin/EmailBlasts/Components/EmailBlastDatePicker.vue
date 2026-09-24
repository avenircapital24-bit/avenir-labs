<script setup>
import { ref, computed, watch } from 'vue';
import { 
  Calendar as CalendarIcon, 
  Clock, 
  ChevronLeft, 
  ChevronRight, 
  Zap,
  Check
} from '@lucide/vue';

const props = defineProps({
  modelValue: {
    type: String,
    default: ''
  }
});

const emit = defineEmits(['update:modelValue']);

// Indonesian Month & Day names
const MONTH_NAMES = [
  'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
  'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'
];

const DAY_NAMES = ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'];

const now = new Date();

// Active calendar view (Year & Month)
const viewYear = ref(now.getFullYear());
const viewMonth = ref(now.getMonth()); // 0 - 11

// Selected date and time components
const selectedDate = ref(''); // 'YYYY-MM-DD'
const selectedHour = ref('09'); // '00' - '23'
const selectedMinute = ref('00'); // '00' - '59'

// Initialize state
const initFromValue = (val) => {
  if (val && val.includes('T')) {
    const [d, t] = val.split('T');
    selectedDate.value = d;
    if (t) {
      const [h, m] = t.split(':');
      selectedHour.value = (h || '09').padStart(2, '0');
      selectedMinute.value = (m || '00').substring(0, 2).padStart(2, '0');
    }
    const parsed = new Date(d);
    if (!isNaN(parsed.getTime())) {
      viewYear.value = parsed.getFullYear();
      viewMonth.value = parsed.getMonth();
    }
  } else {
    // Default to tomorrow at 09:00
    const tomorrow = new Date();
    tomorrow.setDate(tomorrow.getDate() + 1);
    const yyyy = tomorrow.getFullYear();
    const mm = String(tomorrow.getMonth() + 1).padStart(2, '0');
    const dd = String(tomorrow.getDate()).padStart(2, '0');
    selectedDate.value = `${yyyy}-${mm}-${dd}`;
    selectedHour.value = '09';
    selectedMinute.value = '00';
    viewYear.value = tomorrow.getFullYear();
    viewMonth.value = tomorrow.getMonth();
    emitUpdate();
  }
};

watch(() => props.modelValue, (newVal) => {
  if (newVal && newVal !== currentIsoString.value) {
    initFromValue(newVal);
  }
}, { immediate: true });

function emitUpdate() {
  if (selectedDate.value) {
    const val = `${selectedDate.value}T${selectedHour.value}:${selectedMinute.value}`;
    emit('update:modelValue', val);
  }
}

const currentIsoString = computed(() => {
  if (!selectedDate.value) return '';
  return `${selectedDate.value}T${selectedHour.value}:${selectedMinute.value}`;
});

// Month navigation
const prevMonth = (e) => {
  if (e) e.stopPropagation();
  if (viewMonth.value === 0) {
    viewMonth.value = 11;
    viewYear.value--;
  } else {
    viewMonth.value--;
  }
};

const nextMonth = (e) => {
  if (e) e.stopPropagation();
  if (viewMonth.value === 11) {
    viewMonth.value = 0;
    viewYear.value++;
  } else {
    viewMonth.value++;
  }
};

// Calendar grid days
const calendarDays = computed(() => {
  const year = viewYear.value;
  const month = viewMonth.value;

  const firstDayIndex = new Date(year, month, 1).getDay(); // 0 = Sun
  const startOffset = (firstDayIndex + 6) % 7; // Monday = 0

  const daysInMonth = new Date(year, month + 1, 0).getDate();
  const daysInPrevMonth = new Date(year, month, 0).getDate();

  const todayStr = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;

  const days = [];

  // Padding previous month
  for (let i = startOffset - 1; i >= 0; i--) {
    days.push({
      day: daysInPrevMonth - i,
      dateString: '',
      isCurrentMonth: false,
      isPast: true,
      isToday: false,
      isSelected: false
    });
  }

  // Current month days
  for (let d = 1; d <= daysInMonth; d++) {
    const dateStr = `${year}-${String(month + 1).padStart(2, '0')}-${String(d).padStart(2, '0')}`;
    const dateObj = new Date(year, month, d, 23, 59, 59);
    const isPast = dateObj.getTime() < now.getTime() && dateStr !== todayStr;
    const isToday = dateStr === todayStr;
    const isSelected = dateStr === selectedDate.value;

    days.push({
      day: d,
      dateString: dateStr,
      isCurrentMonth: true,
      isPast,
      isToday,
      isSelected
    });
  }

  // Padding next month
  const remaining = (7 - (days.length % 7)) % 7;
  for (let i = 1; i <= remaining; i++) {
    days.push({
      day: i,
      dateString: '',
      isCurrentMonth: false,
      isPast: false,
      isToday: false,
      isSelected: false
    });
  }

  return days;
});

const selectDay = (dayObj, e) => {
  if (e) e.stopPropagation();
  if (!dayObj.isCurrentMonth || dayObj.isPast) return;
  selectedDate.value = dayObj.dateString;
  emitUpdate();
};

// Preset Shortcuts
const applyPreset = (type, e) => {
  if (e) e.stopPropagation();
  const target = new Date();
  
  if (type === 'today_night') {
    selectedHour.value = '19';
    selectedMinute.value = '00';
  } else if (type === 'tomorrow_morning') {
    target.setDate(target.getDate() + 1);
    selectedHour.value = '08';
    selectedMinute.value = '30';
  } else if (type === 'tomorrow_noon') {
    target.setDate(target.getDate() + 1);
    selectedHour.value = '12';
    selectedMinute.value = '00';
  } else if (type === 'next_monday') {
    const day = target.getDay();
    const daysUntilMonday = ((1 - day + 7) % 7) || 7;
    target.setDate(target.getDate() + daysUntilMonday);
    selectedHour.value = '08';
    selectedMinute.value = '00';
  }

  const yyyy = target.getFullYear();
  const mm = String(target.getMonth() + 1).padStart(2, '0');
  const dd = String(target.getDate()).padStart(2, '0');
  selectedDate.value = `${yyyy}-${mm}-${dd}`;
  viewYear.value = target.getFullYear();
  viewMonth.value = target.getMonth();
  emitUpdate();
};

// Formatted Header Preview
const formattedDisplayLabel = computed(() => {
  if (!selectedDate.value) return 'Pilih Tanggal & Jam';
  
  const [yyyy, mm, dd] = selectedDate.value.split('-');
  const dateObj = new Date(Number(yyyy), Number(mm) - 1, Number(dd));
  
  const dayNameList = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
  const dayName = dayNameList[dateObj.getDay()] || 'Hari';
  const monthName = MONTH_NAMES[dateObj.getMonth()] || '';

  return `${dayName}, ${dd} ${monthName} ${yyyy} &bull; ${selectedHour.value}:${selectedMinute.value} WIB`;
});

// Relative timing badge
const relativeBadge = computed(() => {
  if (!selectedDate.value) return null;
  const target = new Date(`${selectedDate.value}T${selectedHour.value}:${selectedMinute.value}:00`);
  const diffMs = target.getTime() - new Date().getTime();
  if (diffMs < 0) return { label: 'Waktu Telah Lewat', color: 'bg-rose-500/10 text-rose-400 border-rose-500/20' };
  
  const diffHours = Math.round(diffMs / (1000 * 60 * 60));
  if (diffHours < 24) {
    return { label: `Dalam ${diffHours} jam lagi`, color: 'bg-emerald-500/10 text-emerald-400 border-emerald-500/20' };
  }
  const diffDays = Math.ceil(diffHours / 24);
  return { label: `${diffDays} hari lagi`, color: 'bg-sky-500/10 text-sky-400 border-sky-500/20' };
});
</script>

<template>
  <div class="mt-3 p-4 bg-[#090d0b] border border-emerald-500/30 rounded-2xl shadow-xl space-y-4 select-none">
    
    <!-- Top Active Schedule Preview Banner -->
    <div class="p-3 bg-[#121815] border border-[#1f2e26] rounded-xl flex items-center justify-between gap-2">
      <div class="flex items-center gap-2.5 min-w-0">
        <div class="w-8 h-8 rounded-lg bg-emerald-500/10 border border-emerald-500/30 flex items-center justify-center text-emerald-400 shrink-0">
          <CalendarIcon class="w-4 h-4" />
        </div>
        <div class="min-w-0">
          <span class="text-[10px] font-bold uppercase tracking-wider text-gray-400 block">Jadwal Pengiriman Terpilih</span>
          <p class="text-xs font-bold text-white truncate" v-html="formattedDisplayLabel"></p>
        </div>
      </div>

      <span v-if="relativeBadge" :class="['text-[10px] font-bold px-2 py-0.5 rounded-full border shrink-0', relativeBadge.color]">
        {{ relativeBadge.label }}
      </span>
    </div>

    <!-- Quick 1-Click Shortcuts -->
    <div>
      <div class="flex items-center gap-1.5 mb-1.5">
        <Zap class="w-3 h-3 text-amber-400" />
        <span class="text-[10px] font-bold uppercase text-gray-400">Pilihan Cepat Waktu:</span>
      </div>
      <div class="grid grid-cols-2 sm:grid-cols-4 gap-1.5">
        <button 
          type="button" 
          @click="applyPreset('today_night', $event)"
          class="p-2 rounded-lg bg-[#121815] border border-[#1f2e26] hover:border-emerald-500/50 hover:bg-[#16221c] text-left transition cursor-pointer"
        >
          <span class="text-[11px] font-bold text-gray-200 block">Malam Ini</span>
          <span class="text-[10px] text-emerald-400 font-mono">19:00 WIB</span>
        </button>
        <button 
          type="button" 
          @click="applyPreset('tomorrow_morning', $event)"
          class="p-2 rounded-lg bg-[#121815] border border-[#1f2e26] hover:border-emerald-500/50 hover:bg-[#16221c] text-left transition cursor-pointer"
        >
          <span class="text-[11px] font-bold text-gray-200 block">Besok Pagi</span>
          <span class="text-[10px] text-emerald-400 font-mono">08:30 WIB</span>
        </button>
        <button 
          type="button" 
          @click="applyPreset('tomorrow_noon', $event)"
          class="p-2 rounded-lg bg-[#121815] border border-[#1f2e26] hover:border-emerald-500/50 hover:bg-[#16221c] text-left transition cursor-pointer"
        >
          <span class="text-[11px] font-bold text-gray-200 block">Besok Siang</span>
          <span class="text-[10px] text-emerald-400 font-mono">12:00 WIB</span>
        </button>
        <button 
          type="button" 
          @click="applyPreset('next_monday', $event)"
          class="p-2 rounded-lg bg-[#121815] border border-[#1f2e26] hover:border-emerald-500/50 hover:bg-[#16221c] text-left transition cursor-pointer"
        >
          <span class="text-[11px] font-bold text-gray-200 block">Senin Depan</span>
          <span class="text-[10px] text-emerald-400 font-mono">08:00 WIB</span>
        </button>
      </div>
    </div>

    <!-- Calendar Grid & Time Selector Container -->
    <div class="grid grid-cols-1 sm:grid-cols-12 gap-3 pt-1">
      
      <!-- Left: Interactive Calendar (7 cols) -->
      <div class="sm:col-span-7 p-3 rounded-xl bg-[#121815] border border-[#1f2e26] space-y-2">
        <div class="flex items-center justify-between pb-1 border-b border-[#1f2e26]">
          <h5 class="text-xs font-bold text-white">
            {{ MONTH_NAMES[viewMonth] }} {{ viewYear }}
          </h5>
          <div class="flex items-center gap-1">
            <button 
              type="button" 
              @click="prevMonth($event)"
              class="p-1 rounded-lg hover:bg-[#090d0b] text-gray-400 hover:text-white border border-[#1f2e26] cursor-pointer"
              title="Bulan Sebelumnya"
            >
              <ChevronLeft class="w-3.5 h-3.5" />
            </button>
            <button 
              type="button" 
              @click="nextMonth($event)"
              class="p-1 rounded-lg hover:bg-[#090d0b] text-gray-400 hover:text-white border border-[#1f2e26] cursor-pointer"
              title="Bulan Berikutnya"
            >
              <ChevronRight class="w-3.5 h-3.5" />
            </button>
          </div>
        </div>

        <!-- Weekday Headers -->
        <div class="grid grid-cols-7 gap-1 text-center text-[10px] font-bold text-gray-500">
          <span v-for="dw in DAY_NAMES" :key="dw">{{ dw }}</span>
        </div>

        <!-- Calendar Days Grid -->
        <div class="grid grid-cols-7 gap-1 text-center">
          <button 
            v-for="(cell, cIdx) in calendarDays" 
            :key="cIdx"
            type="button"
            :disabled="!cell.isCurrentMonth || cell.isPast"
            @click="selectDay(cell, $event)"
            :class="[
              'h-7 rounded-lg text-xs font-semibold flex items-center justify-center transition cursor-pointer relative',
              !cell.isCurrentMonth ? 'opacity-0 pointer-events-none' : '',
              cell.isPast ? 'text-gray-600 cursor-not-allowed line-through' : '',
              cell.isSelected ? 'bg-emerald-500 text-black font-extrabold shadow-md shadow-emerald-500/20' : '',
              !cell.isSelected && cell.isCurrentMonth && !cell.isPast ? 'text-gray-300 hover:bg-[#090d0b] hover:text-white' : '',
              cell.isToday && !cell.isSelected ? 'border border-emerald-500/50 text-emerald-400 font-bold' : ''
            ]"
          >
            {{ cell.day }}
          </button>
        </div>
      </div>

      <!-- Right: Time Selector (5 cols) -->
      <div class="sm:col-span-5 p-3 rounded-xl bg-[#121815] border border-[#1f2e26] flex flex-col justify-between space-y-3">
        <div>
          <div class="flex items-center gap-1.5 mb-2 pb-1 border-b border-[#1f2e26]">
            <Clock class="w-3.5 h-3.5 text-emerald-400" />
            <span class="text-[10px] font-bold uppercase text-gray-400">Jam & Menit (WIB)</span>
          </div>

          <div class="grid grid-cols-2 gap-2">
            <div>
              <label class="block text-[10px] text-gray-400 mb-1 font-semibold">Jam</label>
              <select 
                v-model="selectedHour" 
                @change="emitUpdate"
                class="w-full bg-[#090d0b] border border-[#1f2e26] rounded-xl px-2.5 py-1.5 text-xs font-mono text-white focus:outline-none focus:border-emerald-500"
              >
                <option v-for="h in 24" :key="h" :value="String(h - 1).padStart(2, '0')">
                  {{ String(h - 1).padStart(2, '0') }}
                </option>
              </select>
            </div>

            <div>
              <label class="block text-[10px] text-gray-400 mb-1 font-semibold">Menit</label>
              <select 
                v-model="selectedMinute" 
                @change="emitUpdate"
                class="w-full bg-[#090d0b] border border-[#1f2e26] rounded-xl px-2.5 py-1.5 text-xs font-mono text-white focus:outline-none focus:border-emerald-500"
              >
                <option value="00">00</option>
                <option value="15">15</option>
                <option value="30">30</option>
                <option value="45">45</option>
              </select>
            </div>
          </div>

          <!-- Quick Minute Steps -->
          <div class="mt-2.5 flex items-center justify-between gap-1">
            <button 
              v-for="m in ['00', '15', '30', '45']" 
              :key="m"
              type="button" 
              @click="selectedMinute = m; emitUpdate();"
              :class="[
                'flex-1 py-1 rounded-md text-[10px] font-mono border transition cursor-pointer text-center',
                selectedMinute === m 
                  ? 'bg-emerald-500/20 text-emerald-300 border-emerald-500/40 font-bold' 
                  : 'bg-[#090d0b] text-gray-400 border-[#1f2e26] hover:text-white'
              ]"
            >
              :{{ m }}
            </button>
          </div>
        </div>

        <div class="pt-2 border-t border-[#1f2e26] text-[10px] text-gray-400 flex items-center gap-1.5">
          <Check class="w-3.5 h-3.5 text-emerald-400 shrink-0" />
          <span>Tersimpan otomatis</span>
        </div>
      </div>

    </div>

  </div>
</template>


