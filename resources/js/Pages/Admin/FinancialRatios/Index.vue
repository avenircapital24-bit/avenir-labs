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
import Swal from 'sweetalert2';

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
            const firstErrKey = Object.keys(errors)[0];
            const errText = firstErrKey ? errors[firstErrKey] : 'Gagal mengunggah file. Pastikan format file .xlsx/.xls valid.';
            uploadError.value = Array.isArray(errText) ? errText.join(', ') : errText;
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
    Swal.fire({
        title: 'Hapus Riwayat Upload?',
        text: 'Apakah Anda yakin ingin menghapus data riwayat upload ini?',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#ef4444',
        cancelButtonColor: '#374151',
        confirmButtonText: 'Ya, Hapus!',
        cancelButtonText: 'Batal',
        background: '#121c19',
        color: '#ffffff',
    }).then((result) => {
        if (result.isConfirmed) {
            router.delete(route('admin.financial-ratios.destroy', id), {
                preserveScroll: true,
                onSuccess: () => {
                    Swal.fire({
                        title: 'Berhasil!',
                        text: 'Riwayat upload berhasil dihapus.',
                        icon: 'success',
                        timer: 1500,
                        showConfirmButton: false,
                        background: '#121c19',
                        color: '#ffffff',
                    });
                }
            });
        }
    });
};

const getStatusBadgeClass = (status) => {
    switch(status) {
        case 'completed': return 'bg-emerald-500/10 text-emerald-500 border-emerald-500/20';
        case 'processing': return 'bg-blue-500/10 text-blue-500 border-blue-500/20';
        case 'failed': return 'bg-red-500/10 text-red-500 border-red-500/20';
        default: return 'bg-slate-500/10 text-slate-400 border-slate-500/20';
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
    <div class="p-6 max-w-7xl mx-auto space-y-6">
      
      <!-- Page Header -->
      <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
        <div>
          <h1 class="text-2xl font-bold text-white flex items-center gap-2">
            <Database class="w-6 h-6 text-emerald-500" />
            Financial Ratios CMS
          </h1>
          <p class="text-slate-400 text-sm mt-1">
            Unggah dan kelola data rasio keuangan historis emiten (Financial Data and Ratio) &amp; baseline rata-rata rasio industri.
          </p>
        </div>
      </div>

      <!-- Stats Grid -->
      <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
        <div class="bg-[#121614] border border-slate-800 rounded-xl p-5 flex items-center gap-4 shadow-sm">
          <div class="w-12 h-12 rounded-lg bg-emerald-500/10 border border-emerald-500/20 flex items-center justify-center text-emerald-500">
            <FileText class="w-6 h-6" />
          </div>
          <div>
            <div class="text-xs font-medium text-slate-400 uppercase tracking-wider">Total Files Uploaded</div>
            <div class="text-2xl font-bold text-white mt-1">{{ props.stats?.total_uploads ?? 0 }}</div>
          </div>
        </div>

        <div class="bg-[#121614] border border-slate-800 rounded-xl p-5 flex items-center gap-4 shadow-sm">
          <div class="w-12 h-12 rounded-lg bg-blue-500/10 border border-blue-500/20 flex items-center justify-center text-blue-400">
            <BarChart3 class="w-6 h-6" />
          </div>
          <div>
            <div class="text-xs font-medium text-slate-400 uppercase tracking-wider">Total Records Processed</div>
            <div class="text-2xl font-bold text-white mt-1">{{ props.stats?.total_records ?? 0 }}</div>
          </div>
        </div>

        <div class="bg-[#121614] border border-slate-800 rounded-xl p-5 flex items-center gap-4 shadow-sm">
          <div class="w-12 h-12 rounded-lg bg-amber-500/10 border border-amber-500/20 flex items-center justify-center text-amber-400">
            <CheckCircle class="w-6 h-6" />
          </div>
          <div>
            <div class="text-xs font-medium text-slate-400 uppercase tracking-wider">Total Emiten Ter-update</div>
            <div class="text-2xl font-bold text-white mt-1">{{ props.stats?.total_emitens ?? 0 }}</div>
          </div>
        </div>
      </div>

      <!-- Upload Form Card (UI/UX Matching /admin/eod-uploads) -->
      <div class="bg-[#121614] border border-slate-800 rounded-xl p-6 shadow-sm">
        <div v-if="uploadError" class="mb-4 bg-red-500/10 border border-red-500/20 text-red-500 px-4 py-3 rounded-lg text-sm flex items-center gap-2">
          <AlertCircle class="w-5 h-5 shrink-0" />
          {{ uploadError }}
        </div>

        <form @submit.prevent="submitUpload" class="flex flex-col md:flex-row gap-4 items-end">
          <div class="w-full md:w-1/3">
            <label class="block text-sm font-medium text-slate-300 mb-2">Tipe Data Excel</label>
            <select 
              v-model="uploadForm.upload_type" 
              class="w-full bg-[#0a0d0b] border border-slate-800 rounded-lg px-4 py-2 text-slate-200 focus:outline-none focus:border-emerald-500/50"
            >
              <option value="financial_ratios">Financial Data &amp; Ratios (Financial Data and Ratio.xlsx)</option>
              <option value="industry_ratios">Summary Financial Ratio by Industry (Summary Financial Ratio by Industry.xlsx)</option>
            </select>
          </div>

          <div class="w-full md:flex-1">
            <label class="block text-sm font-medium text-slate-300 mb-2">Unggah File Excel (.xlsx, .csv)</label>
            <input 
              id="file-upload" 
              type="file" 
              multiple 
              accept=".xlsx,.xls,.csv"
              @change="handleFileChange"
              required
              class="w-full bg-[#0a0d0b] border border-slate-800 rounded-lg px-4 py-2 text-slate-200 focus:outline-none focus:border-emerald-500/50 file:mr-4 file:py-1 file:px-4 file:rounded-full file:border-0 file:text-sm file:font-semibold file:bg-emerald-500/10 file:text-emerald-500 hover:file:bg-emerald-500/20 cursor-pointer"
            />
          </div>

          <div class="w-full md:w-auto">
            <button 
              type="submit" 
              :disabled="uploadForm.processing || uploadForm.files.length === 0"
              class="w-full md:w-auto bg-emerald-600 hover:bg-emerald-500 text-white px-6 py-2.5 rounded-lg font-medium transition-colors disabled:opacity-50 flex items-center justify-center gap-2"
            >
              <Upload class="w-4 h-4" />
              {{ uploadForm.processing ? 'Uploading...' : `Upload ${uploadForm.files.length > 0 ? uploadForm.files.length + ' File(s)' : 'Data'}` }}
            </button>
          </div>
        </form>
      </div>

      <!-- History Table with Filter Bar (UI/UX Matching /admin/eod-uploads) -->
      <div class="bg-[#121614] border border-slate-800 rounded-xl overflow-hidden shadow-sm">
        <div class="p-6 border-b border-slate-800 flex flex-col md:flex-row md:items-center justify-between gap-4">
          <h2 class="text-lg font-semibold text-white">Riwayat Upload</h2>

          <!-- Search & Filter Controls -->
          <div class="flex flex-col sm:flex-row items-center gap-3">
            <div class="relative w-full sm:w-64">
              <Search class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-slate-500" />
              <input 
                v-model="search" 
                type="text" 
                placeholder="Cari nama file / status..." 
                @keyup.enter="applyFilter"
                class="w-full bg-[#0a0d0b] border border-slate-800 rounded-lg pl-9 pr-4 py-2 text-sm text-slate-200 focus:outline-none focus:border-emerald-500/50"
              />
            </div>

            <select 
              v-model="statusFilter" 
              @change="applyFilter"
              class="w-full sm:w-auto bg-[#0a0d0b] border border-slate-800 rounded-lg px-4 py-2 text-sm text-slate-200 focus:outline-none focus:border-emerald-500/50"
            >
              <option value="all">Semua Status</option>
              <option value="completed">Completed</option>
              <option value="processing">Processing</option>
              <option value="failed">Failed</option>
            </select>

            <button 
              @click="applyFilter" 
              class="w-full sm:w-auto bg-slate-800 hover:bg-slate-700 text-slate-200 px-4 py-2 rounded-lg text-sm font-medium transition-colors flex items-center justify-center gap-2"
            >
              <Filter class="w-4 h-4" />
              Filter
            </button>
          </div>
        </div>

        <div class="overflow-x-auto">
          <table class="w-full text-left text-sm text-slate-300">
            <thead class="bg-[#0a0d0b] border-b border-slate-800 text-slate-400 text-xs font-semibold uppercase tracking-wider">
              <tr>
                <th class="px-6 py-4">Nama File</th>
                <th class="px-6 py-4">Tipe Data</th>
                <th class="px-6 py-4">Status</th>
                <th class="px-6 py-4">Rows Processed</th>
                <th class="px-6 py-4">Uploader</th>
                <th class="px-6 py-4">Uploaded At</th>
                <th class="px-6 py-4 text-right">Aksi</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-800/60">
              <tr v-if="!props.uploads?.data || props.uploads.data.length === 0">
                <td colspan="7" class="px-6 py-8 text-center text-slate-500 text-sm">
                  Belum ada data riwayat upload financial ratios.
                </td>
              </tr>

              <tr v-for="upload in props.uploads?.data" :key="upload.id" class="hover:bg-slate-800/30 transition-colors">
                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-slate-200 flex items-center gap-2">
                  <FileText class="w-4 h-4 text-slate-400 shrink-0" />
                  <div>
                    <span>{{ upload.filename }}</span>
                    <div v-if="upload.log_message" class="text-xs text-slate-500 font-normal mt-0.5 truncate max-w-xs">
                      {{ upload.log_message }}
                    </div>
                  </div>
                </td>
                <td class="px-6 py-4 whitespace-nowrap text-sm">
                  <span 
                    class="px-2.5 py-1 rounded-full text-xs font-medium border"
                    :class="upload.upload_type === 'industry_ratios' ? 'bg-purple-500/10 text-purple-400 border-purple-500/20' : 'bg-blue-500/10 text-blue-400 border-blue-500/20'"
                  >
                    {{ upload.upload_type === 'industry_ratios' ? 'Industry Baselines' : 'Stock Ratios' }}
                  </span>
                </td>
                <td class="px-6 py-4 whitespace-nowrap text-sm">
                  <span 
                    class="px-2.5 py-1 rounded-full text-xs font-medium border flex items-center gap-1.5 w-fit"
                    :class="getStatusBadgeClass(upload.status)"
                  >
                    <CheckCircle v-if="upload.status === 'completed'" class="w-3.5 h-3.5" />
                    <Clock v-else-if="upload.status === 'processing'" class="w-3.5 h-3.5 animate-spin" />
                    <AlertCircle v-else class="w-3.5 h-3.5" />
                    {{ upload.status }}
                  </span>
                </td>
                <td class="px-6 py-4 whitespace-nowrap text-sm text-slate-300 font-mono">
                  {{ upload.total_records }}
                </td>
                <td class="px-6 py-4 whitespace-nowrap text-sm text-slate-400">
                  {{ upload.user?.name ?? 'Admin' }}
                </td>
                <td class="px-6 py-4 whitespace-nowrap text-sm text-slate-400">
                  {{ formatDate(upload.created_at) }}
                </td>
                <td class="px-6 py-4 whitespace-nowrap text-sm text-right">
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
                :class="link.active ? 'bg-emerald-600 text-white font-semibold' : 'bg-[#0a0d0b] text-slate-400 hover:bg-slate-800 hover:text-slate-200'"
              ></button>
              <span v-else v-html="link.label" class="px-3 py-1 text-xs text-slate-600"></span>
            </template>
          </div>
        </div>
      </div>

    </div>
  </AdminLayout>
</template>
