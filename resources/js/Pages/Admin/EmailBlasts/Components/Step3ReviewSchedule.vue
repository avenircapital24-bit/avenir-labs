<script setup>
import { computed, ref } from 'vue';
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
import EmailBlastDatePicker from './EmailBlastDatePicker.vue';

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
  },
  brevoQuota: {
    type: Object,
    default: () => ({ credits: null, available: null })
  }
});

const emit = defineEmits(['submitForm']);

const sendMode = ref(props.form.scheduled_at ? 'schedule' : 'now');
const isImmediateSendBlocked = computed(() => sendMode.value === 'now' && props.brevoQuota?.available === false);

const initScheduledDate = () => {
  if (!props.form.scheduled_at) {
    const tomorrow = new Date();
    tomorrow.setDate(tomorrow.getDate() + 1);
    const yyyy = tomorrow.getFullYear();
    const mm = String(tomorrow.getMonth() + 1).padStart(2, '0');
    const dd = String(tomorrow.getDate()).padStart(2, '0');
    props.form.scheduled_at = `${yyyy}-${mm}-${dd}T09:00`;
  }
};

const setSendMode = (mode) => {
  sendMode.value = mode;
  if (mode === 'now') {
    props.form.scheduled_at = '';
  } else if (mode === 'schedule') {
    initScheduledDate();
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
              <span class="text-gray-400">Waktu Eksekusi:</span>
              <span v-if="sendMode === 'now'" class="font-bold text-emerald-400 flex items-center gap-1">
                <Send class="w-3.5 h-3.5" /> Langsung Sekarang
              </span>
              <span v-else class="font-bold text-sky-400 flex items-center gap-1 truncate max-w-[220px]">
                <Clock class="w-3.5 h-3.5 shrink-0" /> {{ form.scheduled_at ? form.scheduled_at.replace('T', ' ') + ' WIB' : 'Pilih Waktu' }}
              </span>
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
            <div
              v-if="brevoQuota?.available === false"
              class="rounded-xl border border-rose-500/40 bg-rose-500/10 p-3 text-[11px] leading-relaxed text-rose-200"
            >
              <div class="mb-1 flex items-center gap-1.5 font-bold text-rose-300">
                <AlertCircle class="h-3.5 w-3.5" />
                Kuota email Brevo habis
              </div>
              Pengiriman langsung dinonaktifkan. Anda masih dapat menyimpan draf atau menjadwalkan siaran untuk dikirim setelah kuota tersedia.
            </div>

            <!-- Option 1: Kirim Langsung -->
            <label 
              :class="[
                'p-3.5 rounded-xl border transition flex items-start gap-3 block',
                brevoQuota?.available === false ? 'cursor-not-allowed opacity-50' : 'cursor-pointer',
                sendMode === 'now' ? 'bg-emerald-500/10 border-emerald-500/40 text-white ring-1 ring-emerald-500/30' : 'bg-[#090d0b] border-[#1f2e26] text-gray-400 hover:text-white'
              ]"
            >
              <input 
                type="radio" 
                name="send_mode" 
                value="now" 
                v-model="sendMode" 
                @change="setSendMode('now')" 
                :disabled="brevoQuota?.available === false"
                class="mt-0.5 accent-emerald-500 cursor-pointer" 
              />
              <div class="flex-1">
                <span class="text-xs font-bold block text-gray-100">Kirim Langsung Sekarang</span>
                <p class="text-[11px] text-gray-400 mt-0.5">Email akan segera diproses dan dikirim via Brevo API secara realtime.</p>
              </div>
            </label>

            <!-- Option 2: Jadwalkan Waktu Tertentu -->
            <div 
              :class="[
                'p-3.5 rounded-xl border transition',
                sendMode === 'schedule' ? 'bg-[#090d0b] border-emerald-500/50 ring-1 ring-emerald-500/30 text-white' : 'bg-[#090d0b] border-[#1f2e26] text-gray-400 hover:text-white'
              ]"
            >
              <label class="flex items-start gap-3 cursor-pointer">
                <input 
                  type="radio" 
                  name="send_mode" 
                  value="schedule" 
                  v-model="sendMode" 
                  @change="setSendMode('schedule')" 
                  class="mt-0.5 accent-emerald-500 cursor-pointer" 
                />
                <div class="flex-1">
                  <div class="flex items-center justify-between">
                    <span class="text-xs font-bold block text-gray-100">Jadwalkan Waktu Tertentu</span>
                    <span v-if="sendMode === 'schedule'" class="text-[10px] font-bold text-emerald-400 bg-emerald-500/10 px-2 py-0.5 rounded-md border border-emerald-500/20">
                      Aktif
                    </span>
                  </div>
                  <p class="text-[11px] text-gray-400 mt-0.5">Tentukan tanggal dan jam pengiriman email otomatis.</p>
                </div>
              </label>

              <!-- Date & Time Picker Component -->
              <div v-if="sendMode === 'schedule'" class="mt-2">
                <EmailBlastDatePicker v-model="form.scheduled_at" />
              </div>
            </div>
          </div>

          <!-- Action Buttons -->
          <div class="pt-3 border-t border-[#1f2e26] space-y-2">
            <button 
              type="button" 
              @click="emit('submitForm', sendMode === 'schedule' ? 'schedule' : 'send_now')"
              :disabled="processing || isImmediateSendBlocked"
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
