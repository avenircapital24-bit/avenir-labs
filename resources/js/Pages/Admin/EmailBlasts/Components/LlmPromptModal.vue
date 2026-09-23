<script setup>
import { ref, computed } from 'vue';
import { Bot, Copy, CheckCheck, X, Sparkles, ExternalLink } from '@lucide/vue';
import { generateLlmPromptInstruction } from '@/Utils/emailTemplates';

const props = defineProps({
  isOpen: Boolean,
  currentCategory: {
    type: Object,
    default: () => ({ title: 'Riset Emiten & Pasar Modal' })
  },
  currentSubject: {
    type: String,
    default: ''
  }
});

const emit = defineEmits(['close']);

const promptForm = ref({
  topic: '',
  targetAudience: 'Investor Saham & Member Pro Avenir',
  keyHighlights: '',
  ctaGoal: 'Membaca analisis lengkap di platform Avenir Research'
});

const isPromptCopied = ref(false);

const generatedPromptText = computed(() => {
  return generateLlmPromptInstruction({
    category: props.currentCategory?.title || 'Riset Emiten & Pasar Modal',
    topic: promptForm.value.topic || props.currentSubject || 'Analisis Fundamental & Valuasi Terkini',
    targetAudience: promptForm.value.targetAudience,
    keyHighlights: promptForm.value.keyHighlights,
    ctaGoal: promptForm.value.ctaGoal
  });
});

const copyPromptToClipboard = async () => {
  try {
    await navigator.clipboard.writeText(generatedPromptText.value);
    isPromptCopied.value = true;
    setTimeout(() => {
      isPromptCopied.value = false;
    }, 2500);
  } catch (err) {
    console.error('Failed to copy prompt:', err);
  }
};
</script>

<template>
  <div v-if="isOpen" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/80 backdrop-blur-sm">
    <div class="bg-[#121815] border border-emerald-500/30 rounded-2xl max-w-2xl w-full p-6 shadow-2xl space-y-5 text-white max-h-[90vh] flex flex-col">
      <!-- Header -->
      <div class="flex items-center justify-between pb-4 border-b border-[#1f2e26] shrink-0">
        <div class="flex items-center gap-3">
          <div class="p-2.5 rounded-xl bg-emerald-500/10 text-emerald-400 border border-emerald-500/20">
            <Bot class="w-5 h-5" />
          </div>
          <div>
            <h3 class="text-base font-bold text-white">Instruksi Prompt AI (Claude / ChatGPT)</h3>
            <p class="text-xs text-gray-400">Salin instruksi standar Avenir ini untuk meminta AI menyusun HTML email profesional bebas emoji.</p>
          </div>
        </div>
        <button 
          type="button" 
          @click="emit('close')"
          class="p-1.5 rounded-lg text-gray-400 hover:text-white hover:bg-gray-800 transition"
        >
          <X class="w-5 h-5" />
        </button>
      </div>

      <!-- Body / Form -->
      <div class="space-y-4 overflow-y-auto flex-1 pr-1 custom-scrollbar text-xs">
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
          <div>
            <label class="block font-semibold text-gray-300 mb-1">Topik / Judul Email</label>
            <input 
              v-model="promptForm.topic" 
              type="text" 
              placeholder="Contoh: Analisis Kinerja BBCA Q3"
              class="w-full bg-[#090d0b] border border-[#1f2e26] rounded-xl px-3 py-2 text-white focus:outline-none focus:border-emerald-500 text-xs"
            />
          </div>
          <div>
            <label class="block font-semibold text-gray-300 mb-1">Target Audiens</label>
            <input 
              v-model="promptForm.targetAudience" 
              type="text" 
              class="w-full bg-[#090d0b] border border-[#1f2e26] rounded-xl px-3 py-2 text-white focus:outline-none focus:border-emerald-500 text-xs"
            />
          </div>
        </div>

        <div>
          <label class="block font-semibold text-gray-300 mb-1">Poin-Poin Utama / Sorotan Riset (Opsional)</label>
          <textarea 
            v-model="promptForm.keyHighlights" 
            rows="2"
            placeholder="- Valuasi DCF Rp 11.200 per saham&#10;- Pertumbuhan laba bersih +14% YoY"
            class="w-full bg-[#090d0b] border border-[#1f2e26] rounded-xl px-3 py-2 text-white focus:outline-none focus:border-emerald-500 text-xs resize-none"
          ></textarea>
        </div>

        <!-- Generated Prompt Box -->
        <div>
          <div class="flex items-center justify-between mb-1.5">
            <span class="font-bold text-emerald-400 flex items-center gap-1.5">
              <Sparkles class="w-3.5 h-3.5" />
              Teks Prompt Siap Salin
            </span>
            <span class="text-[10px] text-gray-400">Termasuk aturan anti-spam & zero emoji</span>
          </div>
          <div class="bg-[#090d0b] border border-[#1f2e26] rounded-xl p-3 max-h-48 overflow-y-auto font-mono text-[11px] text-gray-300 whitespace-pre-wrap leading-relaxed select-all">
            {{ generatedPromptText }}
          </div>
        </div>
      </div>

      <!-- Footer Actions -->
      <div class="pt-4 border-t border-[#1f2e26] flex items-center justify-between shrink-0">
        <div class="text-[11px] text-gray-400 flex items-center gap-2">
          <span>Setelah AI membuat kode HTML, paste ke mode <strong>"Kode HTML"</strong> di editor.</span>
        </div>
        <div class="flex items-center gap-2">
          <button 
            type="button" 
            @click="emit('close')"
            class="px-3.5 py-2 bg-gray-800 hover:bg-gray-700 text-gray-300 rounded-xl font-medium text-xs transition"
          >
            Tutup
          </button>
          <button 
            type="button" 
            @click="copyPromptToClipboard"
            :class="[
              'px-4 py-2 rounded-xl font-bold text-xs flex items-center gap-1.5 transition',
              isPromptCopied 
                ? 'bg-emerald-600 text-white' 
                : 'bg-emerald-500 hover:bg-emerald-400 text-[#06120d]'
            ]"
          >
            <component :is="isPromptCopied ? CheckCheck : Copy" class="w-4 h-4" />
            <span>{{ isPromptCopied ? 'Tersalin ke Clipboard!' : 'Salin Seluruh Prompt' }}</span>
          </button>
        </div>
      </div>
    </div>
  </div>
</template>
