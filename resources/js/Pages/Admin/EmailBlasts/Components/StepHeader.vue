<script setup>
import { Check, Sparkles, FileText, Send } from '@lucide/vue';

const props = defineProps({
  currentStep: {
    type: Number,
    required: true,
  },
  steps: {
    type: Array,
    default: () => [
      { number: 1, title: 'Tujuan & Kategori', subtitle: 'Target audiens & format', icon: Sparkles },
      { number: 2, title: 'Konten & Editor', subtitle: 'Tulis subjek & isi email', icon: FileText },
      { number: 3, title: 'Jadwal & Kirim', subtitle: 'Tinjau & konfirmasi', icon: Send },
    ]
  }
});

const emit = defineEmits(['goToStep']);
</script>

<template>
  <div class="bg-[#121815] border border-[#1f2e26] rounded-2xl p-4 sm:p-5 shadow-xl">
    <div class="grid grid-cols-3 gap-2 sm:gap-4 relative">
      <div 
        v-for="(step, index) in steps" 
        :key="step.number"
        @click="step.number < currentStep && emit('goToStep', step.number)"
        :class="[
          'relative flex items-center gap-3 p-2.5 sm:p-3.5 rounded-xl border transition-all text-left select-none',
          currentStep === step.number 
            ? 'bg-emerald-500/10 border-emerald-500/40 text-emerald-400 shadow-lg shadow-emerald-500/5' 
            : currentStep > step.number
              ? 'bg-[#0e1411] border-emerald-500/20 text-emerald-300 hover:border-emerald-500/40 cursor-pointer'
              : 'bg-[#090d0b]/40 border-gray-800/60 text-gray-400 opacity-60'
        ]"
      >
        <div 
          :class="[
            'w-7 h-7 sm:w-8 sm:h-8 rounded-lg flex items-center justify-center font-bold text-xs sm:text-sm shrink-0 border transition',
            currentStep === step.number
              ? 'bg-emerald-500 text-[#06120d] border-emerald-400 shadow-md shadow-emerald-500/20'
              : currentStep > step.number
                ? 'bg-emerald-500/20 text-emerald-400 border-emerald-500/40'
                : 'bg-gray-800/80 text-gray-400 border-gray-700'
          ]"
        >
          <Check v-if="currentStep > step.number" class="w-4 h-4 text-emerald-400 stroke-[3]" />
          <span v-else>{{ step.number }}</span>
        </div>

        <div class="min-w-0 flex-1 hidden sm:block">
          <div class="flex items-center gap-1.5">
            <span class="text-xs font-bold truncate">{{ step.title }}</span>
          </div>
          <p class="text-[11px] text-gray-400 truncate mt-0.5">{{ step.subtitle }}</p>
        </div>

        <div class="block sm:hidden text-left flex-1 min-w-0">
          <span class="text-[11px] font-bold truncate block">{{ step.title }}</span>
        </div>
      </div>
    </div>
  </div>
</template>
