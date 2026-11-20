<script setup>
import { ref } from 'vue';
import { Monitor, Smartphone, X, ShieldCheck, Mail, Send } from '@lucide/vue';

const props = defineProps({
  isOpen: Boolean,
  subject: {
    type: String,
    default: 'Tanpa Subjek'
  },
  senderName: {
    type: String,
    default: 'Avenir'
  },
  senderEmail: {
    type: String,
    default: 'noreply@avenir.co.id'
  },
  renderedHtml: {
    type: String,
    default: ''
  }
});

const emit = defineEmits(['close']);

const previewDevice = ref('desktop'); // 'desktop' | 'mobile'
</script>

<template>
  <div v-if="isOpen" class="fixed inset-0 z-50 flex items-center justify-center p-2 sm:p-4 bg-black/85 backdrop-blur-md">
    <div class="bg-[#121815] border border-[#1f2e26] rounded-2xl w-full max-w-5xl h-[92vh] flex flex-col shadow-2xl overflow-hidden">
      <!-- Modal Top Bar -->
      <div class="px-5 py-3.5 bg-[#090d0b] border-b border-[#1f2e26] flex items-center justify-between shrink-0">
        <div class="flex items-center gap-3">
          <div class="p-2 rounded-xl bg-emerald-500/10 text-emerald-400 border border-emerald-500/20">
            <Mail class="w-4 h-4" />
          </div>
          <div>
            <h3 class="text-sm font-bold text-white">Simulasi Pratinjau Email Penerima</h3>
            <p class="text-[11px] text-gray-400">Pratinjau tampilan email asli sebagaimana akan diterima oleh user di inbox Gmail / Apple Mail.</p>
          </div>
        </div>

        <div class="flex items-center gap-3">
          <!-- Viewport Switcher -->
          <div class="flex items-center bg-[#121815] p-1 rounded-xl border border-[#1f2e26]">
            <button 
              type="button" 
              @click="previewDevice = 'desktop'"
              :class="[
                'flex items-center gap-1.5 px-3 py-1 rounded-lg text-xs font-semibold transition',
                previewDevice === 'desktop' ? 'bg-emerald-500/20 text-emerald-300 border border-emerald-500/30' : 'text-gray-400 hover:text-white'
              ]"
            >
              <Monitor class="w-3.5 h-3.5" />
              <span>Desktop</span>
            </button>
            <button 
              type="button" 
              @click="previewDevice = 'mobile'"
              :class="[
                'flex items-center gap-1.5 px-3 py-1 rounded-lg text-xs font-semibold transition',
                previewDevice === 'mobile' ? 'bg-emerald-500/20 text-emerald-300 border border-emerald-500/30' : 'text-gray-400 hover:text-white'
              ]"
            >
              <Smartphone class="w-3.5 h-3.5" />
              <span>Mobile (375px)</span>
            </button>
          </div>

          <button 
            type="button" 
            @click="emit('close')"
            class="p-1.5 rounded-lg text-gray-400 hover:text-white hover:bg-gray-800 transition"
          >
            <X class="w-5 h-5" />
          </button>
        </div>
      </div>

      <!-- Email Client Simulator Header Bar -->
      <div class="px-5 py-3 bg-[#0e1411] border-b border-[#1f2e26] space-y-1.5 shrink-0 text-xs">
        <div class="flex items-center gap-2">
          <span class="text-gray-400 font-semibold w-16">Dari:</span>
          <span class="text-white font-medium">{{ senderName }} &lt;{{ senderEmail }}&gt;</span>
        </div>
        <div class="flex items-center gap-2">
          <span class="text-gray-400 font-semibold w-16">Subjek:</span>
          <span class="text-emerald-400 font-bold truncate">{{ subject || '(Tanpa Subjek)' }}</span>
        </div>
      </div>

      <!-- Simulator Body Frame -->
      <div class="flex-1 bg-[#0b0f0d] p-4 overflow-y-auto flex items-start justify-center custom-scrollbar">
        <div 
          :class="[
            'transition-all duration-300 bg-[#0b0f0d] shadow-2xl rounded-lg overflow-hidden border border-[#1f2e26]',
            previewDevice === 'mobile' ? 'w-[390px] min-h-[600px] my-2' : 'w-full max-w-[680px] min-h-[500px]'
          ]"
        >
          <iframe 
            :srcdoc="renderedHtml" 
            class="w-full h-[700px] border-none bg-[#0b0f0d]" 
            sandbox="allow-same-origin allow-popups"
            title="Pratinjau Email"
          ></iframe>
        </div>
      </div>

      <!-- Footer -->
      <div class="px-5 py-2.5 bg-[#090d0b] border-t border-[#1f2e26] flex items-center justify-between shrink-0 text-[11px] text-gray-400">
        <div class="flex items-center gap-2">
          <ShieldCheck class="w-3.5 h-3.5 text-emerald-400" />
          <span>Format responsif standar (600px table max-width).</span>
        </div>
        <button 
          type="button" 
          @click="emit('close')" 
          class="px-4 py-1.5 bg-gray-800 hover:bg-gray-700 text-white rounded-lg text-xs font-semibold transition"
        >
          Tutup Pratinjau
        </button>
      </div>
    </div>
  </div>
</template>
