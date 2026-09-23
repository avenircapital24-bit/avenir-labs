<script setup>
import { ref } from 'vue';
import { 
  Send, 
  Clock, 
  Save, 
  Users, 
  Mail, 
  ShieldCheck, 
  Paperclip, 
  CheckCircle2, 
  AlertCircle, 
  AlertTriangle 
} from '@lucide/vue';

const props = defineProps({
  form: {
    type: Object,
    required: true
  },
  currentCategoryObject: {
    type: Object,
    required: true
  },
  estimatedAudienceCount: {
    type: Number,
    default: 0
  },
  spamReport: {
    type: Object,
    required: true
  },
  processing: {
    type: Boolean,
    default: false
  },
  isEditMode: {
    type: Boolean,
    default: false
  }
});

const emit = defineEmits(['submitForm']);

const sendMode = ref(props.form.scheduled_at ? 'schedule' : 'now');

const onSendModeChange = (mode) => {
  sendMode.value = mode;
  if (mode === 'now') {
    props.form.scheduled_at = '';
  }
};
</script>

<template>
  <div class="space-y-6">
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
      <!-- Left: Summary Details (7 cols) -->
      <div class="lg:col-span-7 space-y-5">
        <!-- Summary Card -->
        <div class="bg-[#121815] border border-[#1f2e26] rounded-2xl p-5 sm:p-6 shadow-xl space-y-4">
          <div>
            <span class="text-[11px] font-bold uppercase tracking-wider text-emerald-400">Ringkasan Siaran</span>
            <h3 class="text-base sm:text-lg font-bold text-white">Tinjau Detail Pengiriman Broadcast</h3>
          </div>

          <div class="space-y-3 pt-2 border-t border-[#1f2e26] text-xs">
            <div class="flex items-center justify-between p-3 rounded-xl bg-[#090d0b] border border-[#1f2e26]">
              <span class="text-gray-400">Kategori Email:</span>
              <span class="font-bold text-emerald-400">{{ currentCategoryObject.title }}</span>
            </div>

            <div class="flex items-center justify-between p-3 rounded-xl bg-[#090d0b] border border-[#1f2e26]">
              <span class="text-gray-400">Subjek Email:</span>
              <span class="font-bold text-white truncate max-w-xs">{{ form.subject || '(Tanpa Subjek)' }}</span>
            </div>

            <div class="flex items-center justify-between p-3 rounded-xl bg-[#090d0b] border border-[#1f2e26]">
              <span class="text-gray-400">Pengirim:</span>
              <span class="font-medium text-gray-200">{{ form.sender_name }} &lt;{{ form.sender_email }}&gt;</span>
            </div>

            <div class="flex items-center justify-between p-3 rounded-xl bg-[#090d0b] border border-[#1f2e26]">
              <span class="text-gray-400">Estimasi Penerima:</span>
              <span class="font-bold text-emerald-400">{{ estimatedAudienceCount }} Alamat Email</span>
            </div>

            <div class="flex items-center justify-between p-3 rounded-xl bg-[#090d0b] border border-[#1f2e26]">
              <span class="text-gray-400">Jumlah Lampiran:</span>
              <span class="font-semibold text-gray-300">{{ (form.attachments || []).length }} File</span>
            </div>

            <div class="flex items-center justify-between p-3 rounded-xl bg-[#090d0b] border border-[#1f2e26]">
              <span class="text-gray-400">Deliverability Score:</span>
              <div :class="['px-2 py-0.5 rounded-full text-[11px] font-bold border', spamReport.levelColor]">
                {{ spamReport.score }} / 100 ({{ spamReport.levelLabel }})
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- Right: Scheduling & Action Options (5 cols) -->
      <div class="lg:col-span-5 space-y-5">
        <!-- Schedule Options Card -->
        <div class="bg-[#121815] border border-[#1f2e26] rounded-2xl p-5 sm:p-6 shadow-xl space-y-4">
          <div>
            <span class="text-[11px] font-bold uppercase tracking-wider text-emerald-400">Waktu Eksekusi</span>
            <h3 class="text-base font-bold text-white">Pilih Waktu Pengiriman</h3>
          </div>

          <div class="space-y-3">
            <label 
              @click="onSendModeChange('now')"
              :class="[
                'p-3.5 rounded-xl border cursor-pointer transition flex items-start gap-3',
                sendMode === 'now' ? 'bg-emerald-500/10 border-emerald-500/40 text-white' : 'bg-[#090d0b] border-[#1f2e26] text-gray-400 hover:text-white'
              ]"
            >
              <input type="radio" name="send_mode" :checked="sendMode === 'now'" class="mt-0.5 accent-emerald-500" />
              <div>
                <span class="text-xs font-bold block">Kirim Langsung Sekarang</span>
                <p class="text-[11px] text-gray-400 mt-0.5">Email akan segera diproses dan dikirim via Brevo API secara realtime.</p>
              </div>
            </label>

            <label 
              @click="onSendModeChange('schedule')"
              :class="[
                'p-3.5 rounded-xl border cursor-pointer transition flex items-start gap-3',
                sendMode === 'schedule' ? 'bg-emerald-500/10 border-emerald-500/40 text-white' : 'bg-[#090d0b] border-[#1f2e26] text-gray-400 hover:text-white'
              ]"
            >
              <input type="radio" name="send_mode" :checked="sendMode === 'schedule'" class="mt-0.5 accent-emerald-500" />
              <div>
                <span class="text-xs font-bold block">Jadwalkan Waktu Tertentu</span>
                <p class="text-[11px] text-gray-400 mt-0.5">Simpan jadwal dan sistem akan otomatis mengirimkannya sesuai waktu yang ditentukan.</p>
              </div>
            </label>
          </div>

          <!-- Date Time Picker for Scheduling -->
          <div v-if="sendMode === 'schedule'" class="p-3.5 bg-[#090d0b] rounded-xl border border-[#1f2e26] space-y-2">
            <label class="block text-xs font-semibold text-gray-300">Tentukan Tanggal & Jam Pengiriman:</label>
            <input 
              v-model="form.scheduled_at" 
              type="datetime-local" 
              class="w-full bg-[#121815] border border-[#1f2e26] rounded-lg px-3 py-2 text-xs text-white focus:outline-none focus:border-emerald-500"
            />
          </div>

          <!-- Action Buttons -->
          <div class="pt-3 border-t border-[#1f2e26] space-y-2">
            <button 
              type="button" 
              @click="emit('submitForm', sendMode === 'schedule' ? 'schedule' : 'send_now')"
              :disabled="processing"
              class="w-full py-3 bg-emerald-500 hover:bg-emerald-400 disabled:opacity-50 text-[#06120d] rounded-xl font-bold text-xs flex items-center justify-center gap-2 shadow-lg shadow-emerald-500/10 transition cursor-pointer"
            >
              <component :is="sendMode === 'schedule' ? Clock : Send" class="w-4 h-4" />
              <span>{{ sendMode === 'schedule' ? 'Jadwalkan Pengiriman' : 'Kirim Siaran Sekarang' }}</span>
            </button>

            <button 
              type="button" 
              @click="emit('submitForm', 'save_draft')"
              :disabled="processing"
              class="w-full py-2.5 bg-[#090d0b] hover:bg-gray-800 disabled:opacity-50 text-gray-300 hover:text-white border border-[#1f2e26] rounded-xl font-semibold text-xs flex items-center justify-center gap-2 transition cursor-pointer"
            >
              <Save class="w-3.5 h-3.5 text-gray-400" />
              <span>Simpan Sebagai Draf</span>
            </button>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>
