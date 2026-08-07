<script setup>
import { ref } from 'vue';
import { Head, useForm, router } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { 
    Upload, 
    FileText, 
    CheckCircle, 
    AlertCircle, 
    Clock, 
    Trash2, 
    Search, 
    Filter, 
    RefreshCw,
    Database,
    BarChart3
} from 'lucide-vue-next';

const props = defineProps({
    uploads: Object,
    stats: Object,
    filters: Object,
});

const uploadForm = useForm({
    files: [],
    upload_type: 'financial_ratios',
});
const uploadError = ref(null);

const handleFileChange = (e) => {
    uploadForm.files = Array.from(e.target.files);
};

const submitUpload = () => {
    uploadError.value = null;
    if (uploadForm.files.length === 0) {
        uploadError.value = 'Silakan pilih setidaknya 1 file Excel.';
        return;
    }

    uploadForm.post(route('admin.financial-ratios.store'), {
        preserveScroll: true,
        onSuccess: () => {
            uploadForm.reset();
            const fileInput = document.getElementById('file-upload');
            if (fileInput) fileInput.value = '';
        },
        onError: (errors) => {
            console.error(errors);
            uploadError.value = errors.message || 'Gagal mengunggah file. Pastikan format file .xlsx/.xls valid.';
        }
    });
};

const search = ref(props.filters?.search || '');
const statusFilter = ref(props.filters?.status || 'all');

const applyFilter = () => {
    router.get(route('admin.financial-ratios.index'), {
        search: search.value,
        status: statusFilter.value,
    }, {
        preserveState: true,
        replace: true,
    });
};

const resetFilter = () => {
    search.value = '';
    statusFilter.value = 'all';
    applyFilter();
};

const deleteUpload = (id) => {
    if (confirm('Apakah Anda yakin ingin menghapus data riwayat upload ini?')) {
        router.delete(route('admin.financial-ratios.destroy', id), {
            preserveScroll: true,
        });
    }
};

const formatDate = (dateString) => {
    if (!dateString) return '-';
    return new Date(dateString).toLocaleString('id-ID', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
};
</script>

<template>
  <Head title="Financial Ratios Management" />

  <AdminLayout>
    <div class="p-6 space-y-6">
      
      <!-- Page Header -->
      <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
        <div>
          <h1 class="text-2xl font-bold text-slate-100 flex items-center gap-2">
            <Database class="w-7 h-7 text-emerald-400" />
            Financial Ratios CMS
          </h1>
          <p class="text-sm text-slate-400 mt-1">
            Unggah dan kelola data rasio keuangan historis emiten (Financial Data and Ratio) &amp; baseline rata-rata rasio industri.
          </p>
        </div>
      </div>

      <!-- Stats Grid -->
      <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
        <div class="bg-slate-900/60 border border-slate-800 rounded-xl p-5 flex items-center gap-4">
          <div class="w-12 h-12 rounded-lg bg-emerald-500/10 border border-emerald-500/20 flex items-center justify-center text-emerald-400">
            <FileText class="w-6 h-6" />
          </div>
          <div>
            <div class="text-xs font-medium text-slate-400 uppercase tracking-wider">Total Files Uploaded</div>
            <div class="text-2xl font-bold text-slate-100 mt-1">{{ props.stats?.total_uploads ?? 0 }}</div>
          </div>
        </div>

        <div class="bg-slate-900/60 border border-slate-800 rounded-xl p-5 flex items-center gap-4">
          <div class="w-12 h-12 rounded-lg bg-blue-500/10 border border-blue-500/20 flex items-center justify-center text-blue-400">
            <BarChart3 class="w-6 h-6" />
          </div>
          <div>
            <div class="text-xs font-medium text-slate-400 uppercase tracking-wider">Total Records Processed</div>
            <div class="text-2xl font-bold text-slate-100 mt-1">{{ props.stats?.total_records ?? 0 }}</div>
          </div>
        </div>

        <div class="bg-slate-900/60 border border-slate-800 rounded-xl p-5 flex items-center gap-4">
          <div class="w-12 h-12 rounded-lg bg-amber-500/10 border border-amber-500/20 flex items-center justify-center text-amber-400">
            <CheckCircle class="w-6 h-6" />
          </div>
          <div>
            <div class="text-xs font-medium text-slate-400 uppercase tracking-wider">Total Emiten Ter-update</div>
            <div class="text-2xl font-bold text-slate-100 mt-1">{{ props.stats?.total_emitens ?? 0 }}</div>
          </div>
        </div>
      </div>

      <!-- Upload Form Card -->
      <div class="bg-slate-900/80 border border-slate-800 rounded-xl p-6">
        <h2 class="text-lg font-semibold text-slate-200 mb-4 flex items-center gap-2">
          <Upload class="w-5 h-5 text-emerald-400" />
          Upload Excel Financial Data &amp; Ratios
        </h2>

        <form @submit.prevent="submitUpload" class="space-y-4">
          <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
              <label class="block text-xs font-medium text-slate-400 mb-2 uppercase">Tipe Data Excel</label>
              <select 
                v-model="uploadForm.upload_type" 
                class="w-full bg-slate-950 border border-slate-800 rounded-lg px-3 py-2 text-sm text-slate-200 focus:outline-none focus:border-emerald-500"
              >
                <option value="financial_ratios">Financial Data &amp; Ratios per Stock (Financial Data and Ratio.xlsx)</option>
                <option value="industry_ratios">Summary Financial Ratio by Industry (Summary Financial Ratio by Industry.xlsx)</option>
              </select>
            </div>

            <div>
              <label class="block text-xs font-medium text-slate-400 mb-2 uppercase">Pilih File (.xlsx / .xls)</label>
              <input 
                id="file-upload" 
                type="file" 
                multiple 
                accept=".xlsx,.xls"
                @change="handleFileChange"
                class="w-full bg-slate-950 border border-slate-800 rounded-lg px-3 py-1.5 text-sm text-slate-300 file:mr-4 file:py-1 file:px-3 file:rounded-md file:border-0 file:text-xs file:font-semibold file:bg-emerald-500/10 file:text-emerald-400 hover:file:bg-emerald-500/20"
              />
            </div>
          </div>

          <div v-if="uploadError" class="p-3 bg-red-500/10 border border-red-500/20 rounded-lg text-xs text-red-400">
            ⚠ {{ uploadError }}
          </div>

          <div class="flex justify-end">
            <button 
              type="submit" 
              :disabled="uploadForm.processing || uploadForm.files.length === 0"
              class="px-5 py-2.5 bg-emerald-600 hover:bg-emerald-500 disabled:opacity-50 disabled:cursor-not-allowed text-white font-medium text-sm rounded-lg flex items-center gap-2 transition-colors"
            >
              <RefreshCw v-if="uploadForm.processing" class="w-4 h-4 animate-spin" />
              <Upload v-else class="w-4 h-4" />
              Upload &amp; Process Data
            </button>
          </div>
        </form>
      </div>

      <!-- Upload History Table -->
      <div class="bg-slate-900/80 border border-slate-800 rounded-xl overflow-hidden">
        <div class="p-4 border-b border-slate-800 flex flex-col md:flex-row md:items-center justify-between gap-4">
          <h3 class="text-base font-semibold text-slate-200">Riwayat Upload</h3>

          <!-- Filters -->
          <div class="flex flex-wrap items-center gap-3">
            <div class="relative">
              <Search class="w-4 h-4 absolute left-3 top-2.5 text-slate-500" />
              <input 
                v-model="search" 
                type="text" 
                placeholder="Cari file..." 
                @keyup.enter="applyFilter"
                class="bg-slate-950 border border-slate-800 rounded-lg pl-9 pr-3 py-1.5 text-xs text-slate-200 focus:outline-none focus:border-emerald-500 w-48"
              />
            </div>

            <select 
              v-model="statusFilter" 
              @change="applyFilter"
              class="bg-slate-950 border border-slate-800 rounded-lg px-3 py-1.5 text-xs text-slate-200 focus:outline-none focus:border-emerald-500"
            >
              <option value="all">Semua Status</option>
              <option value="completed">Completed</option>
              <option value="processing">Processing</option>
              <option value="failed">Failed</option>
            </select>

            <button 
              @click="resetFilter" 
              class="p-1.5 bg-slate-800 hover:bg-slate-700 text-slate-400 hover:text-slate-200 rounded-lg transition-colors"
              title="Reset Filter"
            >
              <RefreshCw class="w-4 h-4" />
            </button>
          </div>
        </div>

        <div class="overflow-x-auto">
          <table class="w-full text-left text-sm text-slate-300">
            <thead class="bg-slate-950 text-xs font-semibold text-slate-400 uppercase border-b border-slate-800">
              <tr>
                <th class="px-4 py-3">Nama File</th>
                <th class="px-4 py-3">Pengunggah</th>
                <th class="px-4 py-3">Tipe Data</th>
                <th class="px-4 py-3">Status</th>
                <th class="px-4 py-3">Records</th>
                <th class="px-4 py-3">Tanggal Upload</th>
                <th class="px-4 py-3 text-right">Aksi</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-800/60">
              <tr v-if="!props.uploads?.data || props.uploads.data.length === 0">
                <td colspan="7" class="px-4 py-8 text-center text-slate-500 text-sm">
                  Belum ada data riwayat upload financial ratios.
                </td>
              </tr>

              <tr v-for="upload in props.uploads?.data" :key="upload.id" class="hover:bg-slate-800/30 transition-colors">
                <td class="px-4 py-3 font-mono text-xs text-slate-200 font-medium">
                  {{ upload.filename }}
                  <div v-if="upload.log_message" class="text-[11px] text-slate-400 font-sans mt-0.5 truncate max-w-xs">
                    {{ upload.log_message }}
                  </div>
                </td>
                <td class="px-4 py-3 text-xs text-slate-400">
                  {{ upload.user?.name ?? 'Admin' }}
                </td>
                <td class="px-4 py-3 text-xs">
                  <span 
                    class="px-2 py-0.5 rounded text-[11px] font-medium"
                    :class="upload.upload_type === 'industry_ratios' ? 'bg-purple-500/10 text-purple-400 border border-purple-500/20' : 'bg-blue-500/10 text-blue-400 border border-blue-500/20'"
                  >
                    {{ upload.upload_type === 'industry_ratios' ? 'Industry Baselines' : 'Stock Ratios' }}
                  </span>
                </td>
                <td class="px-4 py-3 text-xs">
                  <span 
                    class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-medium"
                    :class="{
                      'bg-emerald-500/10 text-emerald-400 border border-emerald-500/20': upload.status === 'completed',
                      'bg-amber-500/10 text-amber-400 border border-amber-500/20': upload.status === 'processing',
                      'bg-red-500/10 text-red-400 border border-red-500/20': upload.status === 'failed',
                    }"
                  >
                    <CheckCircle v-if="upload.status === 'completed'" class="w-3 h-3" />
                    <Clock v-else-if="upload.status === 'processing'" class="w-3 h-3 animate-spin" />
                    <AlertCircle v-else class="w-3 h-3" />
                    {{ upload.status }}
                  </span>
                </td>
                <td class="px-4 py-3 text-xs font-mono text-slate-300">
                  {{ upload.total_records }}
                </td>
                <td class="px-4 py-3 text-xs text-slate-400 whitespace-nowrap">
                  {{ formatDate(upload.created_at) }}
                </td>
                <td class="px-4 py-3 text-right">
                  <button 
                    @click="deleteUpload(upload.id)" 
                    class="p-1.5 text-slate-400 hover:text-red-400 hover:bg-red-500/10 rounded-lg transition-colors"
                    title="Hapus"
                  >
                    <Trash2 class="w-4 h-4" />
                  </button>
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <!-- Pagination -->
        <div v-if="props.uploads?.links && props.uploads.links.length > 3" class="p-4 border-t border-slate-800 flex justify-end">
          <div class="flex items-center gap-1">
            <template v-for="(link, key) in props.uploads.links" :key="key">
              <button 
                v-if="link.url" 
                @click="router.get(link.url)" 
                v-html="link.label"
                class="px-3 py-1 rounded text-xs transition-colors"
                :class="link.active ? 'bg-emerald-600 text-white font-semibold' : 'bg-slate-950 text-slate-400 hover:bg-slate-800 hover:text-slate-200'"
              ></button>
              <span v-else v-html="link.label" class="px-3 py-1 text-xs text-slate-600"></span>
            </template>
          </div>
        </div>
      </div>

    </div>
  </AdminLayout>
</template>
