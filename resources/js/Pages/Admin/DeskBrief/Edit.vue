<script setup>
import { ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { ArrowLeft, Save } from '@lucide/vue';
import Swal from 'sweetalert2';
import { QuillEditor } from '@vueup/vue-quill';
import '@vueup/vue-quill/dist/vue-quill.snow.css';

const props = defineProps({
  deskBrief: {
    type: Object,
    required: true
  }
});

const form = useForm({
  title: props.deskBrief.title || '',
  market_read: props.deskBrief.market_read || '',
  so_what: props.deskBrief.so_what || '',
  what_to_do: props.deskBrief.what_to_do || '',
  momentum_score: props.deskBrief.market_stance?.momentum_score || 0,
  breadth_score: props.deskBrief.market_stance?.breadth_score || 0,
  foreign_score: props.deskBrief.market_stance?.foreign_score || 0,
  sector_score: props.deskBrief.market_stance?.sector_score || 0,
  rupiah_score: props.deskBrief.market_stance?.rupiah_score || 0,
  flow_momentum_v2_score: props.deskBrief.market_stance?.flow_momentum_v2_score ?? '',
  flow_exhaustion_score: props.deskBrief.market_stance?.flow_exhaustion_score ?? '',
  reversal_probability: props.deskBrief.market_stance?.reversal_probability ?? '',
  market_stress_composite: props.deskBrief.market_stance?.market_stress_composite ?? '',
  macro_stress: props.deskBrief.market_stance?.macro_stress ?? '',
  flow_internal_stress: props.deskBrief.market_stance?.flow_internal_stress ?? '',
});

const submit = () => {
  form.put(route('admin.desk-brief.update', props.deskBrief.id), {
    preserveScroll: true,
    onSuccess: () => {
      Swal.fire({
        toast: true,
        position: 'top-end',
        showConfirmButton: false,
        timer: 3000,
        icon: 'success',
        title: 'Berhasil menyimpan narasi'
      });
    },
    onError: () => {
      Swal.fire({
        toast: true,
        position: 'top-end',
        showConfirmButton: false,
        timer: 3000,
        icon: 'error',
        title: 'Gagal menyimpan, periksa inputan'
      });
    }
  });
};
</script>

<template>
  <AdminLayout>
    <Head title="Edit Desk Brief" />

    <div class="mb-6 flex items-center justify-between">
      <div class="flex items-center gap-4">
        <Link
          :href="route('admin.desk-brief.index')"
          class="p-2 text-gray-400 hover:text-white hover:bg-gray-800 rounded-lg transition-colors"
        >
          <ArrowLeft class="w-5 h-5" />
        </Link>
        <div>
          <h2 class="text-2xl font-bold text-white">Edit Narasi Desk Brief</h2>
          <p class="text-gray-400 mt-1">Tanggal: {{ deskBrief.date }} | Status: {{ deskBrief.status }}</p>
        </div>
      </div>
      
      <button
        @click="submit"
        :disabled="form.processing"
        class="flex items-center gap-2 px-4 py-2 bg-green-500 hover:bg-green-600 text-white rounded-lg transition-colors disabled:opacity-50"
      >
        <Save class="w-4 h-4" />
        Simpan Narasi
      </button>
    </div>

    <div class="bg-[#1A1A1A] rounded-xl border border-gray-800 p-6 space-y-6">
      <!-- Headline (Title) -->
      <div>
        <label class="block text-sm font-medium text-gray-300 mb-2">
          Headline (Title)
        </label>
        <textarea
          v-model="form.title"
          rows="2"
          class="w-full bg-[#0F0F0F] border border-gray-800 rounded-lg px-4 py-3 text-white placeholder-gray-500 focus:outline-none focus:border-green-500 focus:ring-1 focus:ring-green-500 transition-colors"
          placeholder="Contoh: Pasar konstruktif di tengah perbaikan global..."
        ></textarea>
        <div v-if="form.errors.title" class="text-red-500 text-sm mt-1">{{ form.errors.title }}</div>
      </div>

      <!-- Sub-headline (Market Read) -->
      <div>
        <label class="block text-sm font-medium text-gray-300 mb-2">
          Sub-headline (Market Read)
        </label>
        <div class="quill-dark-wrapper bg-[#0F0F0F] rounded-lg border border-gray-800">
          <QuillEditor
            v-model:content="form.market_read"
            contentType="html"
            theme="snow"
            placeholder="Penjelasan ringkas market hari ini..."
          />
        </div>
        <div v-if="form.errors.market_read" class="text-red-500 text-sm mt-1">{{ form.errors.market_read }}</div>
      </div>

      <!-- Regime Text (So What) -->
      <div>
        <label class="block text-sm font-medium text-gray-300 mb-2">
          Regime Explanation (So What)
        </label>
        <div class="quill-dark-wrapper bg-[#0F0F0F] rounded-lg border border-gray-800">
          <QuillEditor
            v-model:content="form.so_what"
            contentType="html"
            theme="snow"
            placeholder="Penjelasan mengapa skor rejim ada di posisi saat ini..."
          />
        </div>
        <div v-if="form.errors.so_what" class="text-red-500 text-sm mt-1">{{ form.errors.so_what }}</div>
      </div>

      <!-- Analyst Takeaway (What to Do) -->
      <div>
        <label class="block text-sm font-medium text-gray-300 mb-2">
          Analyst Takeaway (What to Do) — Rich Text Editor
        </label>
        <div class="quill-dark-wrapper bg-[#0F0F0F] rounded-lg border border-gray-800">
          <QuillEditor
            v-model:content="form.what_to_do"
            contentType="html"
            theme="snow"
            placeholder="Rekomendasi spesifik / Takeaway analis..."
          />
        </div>
        <div v-if="form.errors.what_to_do" class="text-red-500 text-sm mt-1">{{ form.errors.what_to_do }}</div>
      </div>
    </div>

    <!-- Manual Overrides for Market Stance -->
    <div v-if="deskBrief.market_stance" class="bg-[#1A1A1A] rounded-xl border border-gray-800 p-6 space-y-6 mt-6">
      <h3 class="text-lg font-bold text-white mb-4">Manual Override: Skor Market Stance</h3>
      <p class="text-sm text-gray-400 mb-6">Jika data API kosong atau bermasalah, Anda bisa mengisi nilai komponen skor (0 - 100) secara manual di bawah ini. Total skor otomatis dihitung saat Anda menekan tombol "Simpan Narasi".</p>
      
      <div class="grid grid-cols-2 md:grid-cols-5 gap-4">
        <div>
          <label class="block text-xs font-medium text-gray-300 mb-1">Momentum (30%)</label>
          <input type="number" min="0" max="100" v-model="form.momentum_score" class="w-full bg-[#0F0F0F] border border-gray-800 rounded-lg px-3 py-2 text-white placeholder-gray-500 focus:outline-none focus:border-green-500 focus:ring-1 focus:ring-green-500 transition-colors" />
        </div>
        <div>
          <label class="block text-xs font-medium text-gray-300 mb-1">Breadth (25%)</label>
          <input type="number" min="0" max="100" v-model="form.breadth_score" class="w-full bg-[#0F0F0F] border border-gray-800 rounded-lg px-3 py-2 text-white placeholder-gray-500 focus:outline-none focus:border-green-500 focus:ring-1 focus:ring-green-500 transition-colors" />
        </div>
        <div>
          <label class="block text-xs font-medium text-gray-300 mb-1">Foreign Flow (20%)</label>
          <input type="number" min="0" max="100" v-model="form.foreign_score" class="w-full bg-[#0F0F0F] border border-gray-800 rounded-lg px-3 py-2 text-white placeholder-gray-500 focus:outline-none focus:border-green-500 focus:ring-1 focus:ring-green-500 transition-colors" />
        </div>
        <div>
          <label class="block text-xs font-medium text-gray-300 mb-1">Sector (15%)</label>
          <input type="number" min="0" max="100" v-model="form.sector_score" class="w-full bg-[#0F0F0F] border border-gray-800 rounded-lg px-3 py-2 text-white placeholder-gray-500 focus:outline-none focus:border-green-500 focus:ring-1 focus:ring-green-500 transition-colors" />
        </div>
        <div>
          <label class="block text-xs font-medium text-gray-300 mb-1">Volatility (10%)</label>
          <input type="number" min="0" max="100" v-model="form.rupiah_score" class="w-full bg-[#0F0F0F] border border-gray-800 rounded-lg px-3 py-2 text-white placeholder-gray-500 focus:outline-none focus:border-green-500 focus:ring-1 focus:ring-green-500 transition-colors" />
        </div>
      </div>
    </div>

    <!-- Manual Overrides for Panel 4 (Client Custom Logic) -->
    <div v-if="deskBrief.market_stance" class="bg-[#1A1A1A] rounded-xl border border-gray-800 p-6 space-y-6 mt-6">
      <h3 class="text-lg font-bold text-white mb-4">Manual Override: Panel 4 (Flow & Stress)</h3>
      <p class="text-sm text-gray-400 mb-6">Kosongkan jika ingin menggunakan nilai standar sistem. Nilai ini dihitung secara offline oleh analis menggunakan Avenir Research Flow Momentum v2.</p>
      
      <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
        <div>
          <label class="block text-xs font-medium text-gray-300 mb-1">Flow Momentum V2 (0-100)</label>
          <input type="number" min="0" max="100" step="0.1" v-model="form.flow_momentum_v2_score" class="w-full bg-[#0F0F0F] border border-gray-800 rounded-lg px-3 py-2 text-white placeholder-gray-500 focus:outline-none focus:border-green-500 focus:ring-1 focus:ring-green-500 transition-colors" placeholder="Auto" />
        </div>
        <div>
          <label class="block text-xs font-medium text-gray-300 mb-1">Flow Exhaustion (0-100)</label>
          <input type="number" min="0" max="100" step="0.1" v-model="form.flow_exhaustion_score" class="w-full bg-[#0F0F0F] border border-gray-800 rounded-lg px-3 py-2 text-white placeholder-gray-500 focus:outline-none focus:border-green-500 focus:ring-1 focus:ring-green-500 transition-colors" placeholder="Auto" />
        </div>
        <div>
          <label class="block text-xs font-medium text-gray-300 mb-1">Reversal Probability (0-100)</label>
          <input type="number" min="0" max="100" step="0.1" v-model="form.reversal_probability" class="w-full bg-[#0F0F0F] border border-gray-800 rounded-lg px-3 py-2 text-white placeholder-gray-500 focus:outline-none focus:border-green-500 focus:ring-1 focus:ring-green-500 transition-colors" placeholder="Auto" />
        </div>
        <div>
          <label class="block text-xs font-medium text-gray-300 mb-1">Market Stress Composite (0-100)</label>
          <input type="number" min="0" max="100" step="0.1" v-model="form.market_stress_composite" class="w-full bg-[#0F0F0F] border border-gray-800 rounded-lg px-3 py-2 text-white placeholder-gray-500 focus:outline-none focus:border-green-500 focus:ring-1 focus:ring-green-500 transition-colors" placeholder="Auto" />
        </div>
        <div>
          <label class="block text-xs font-medium text-gray-300 mb-1">Macro Stress (0-100)</label>
          <input type="number" min="0" max="100" step="0.1" v-model="form.macro_stress" class="w-full bg-[#0F0F0F] border border-gray-800 rounded-lg px-3 py-2 text-white placeholder-gray-500 focus:outline-none focus:border-green-500 focus:ring-1 focus:ring-green-500 transition-colors" placeholder="Auto" />
        </div>
        <div>
          <label class="block text-xs font-medium text-gray-300 mb-1">Flow &amp; Internal Stress (0-100)</label>
          <input type="number" min="0" max="100" step="0.1" v-model="form.flow_internal_stress" class="w-full bg-[#0F0F0F] border border-gray-800 rounded-lg px-3 py-2 text-white placeholder-gray-500 focus:outline-none focus:border-green-500 focus:ring-1 focus:ring-green-500 transition-colors" placeholder="Auto" />
        </div>
      </div>
    </div>
  </AdminLayout>
</template>

<style scoped>
:deep(.quill-dark-wrapper .ql-toolbar) {
  border-color: #1f2937;
  background-color: #161616;
  border-top-left-radius: 0.5rem;
  border-top-right-radius: 0.5rem;
}
:deep(.quill-dark-wrapper .ql-container) {
  border-color: #1f2937;
  background-color: #0f0f0f;
  color: #f3f4f6;
  min-height: 140px;
  border-bottom-left-radius: 0.5rem;
  border-bottom-right-radius: 0.5rem;
}
:deep(.quill-dark-wrapper .ql-stroke) {
  stroke: #9ca3af !important;
}
:deep(.quill-dark-wrapper .ql-fill) {
  fill: #9ca3af !important;
}
:deep(.quill-dark-wrapper .ql-picker) {
  color: #9ca3af !important;
}
</style>
