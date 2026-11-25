<script setup>
import { ref } from 'vue';
import { Head, Link, useForm, router } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import axios from 'axios';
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
    BarChart3,
    Eye,
    Zap,
    Layers,
    CheckCircle2,
    XCircle,
    X,
    ExternalLink,
    Copy,
    Check,
    Download
} from 'lucide-vue-next';
import Swal from 'sweetalert2';

const props = defineProps({
    uploads: Object,
    quarter_matrix: {
        type: Object,
        default: () => ({ years: [2022, 2023, 2024, 2025, 2026], quarters: ['Q1', 'Q2', 'Q3', 'Q4'], data: [], pagination: {} })
    },
    stats: Object,
    filters: Object,
    active_tab: {
        type: String,
        default: 'ratios',
    },
    db_audit_data: {
        type: Object,
        default: () => ({ stats: {}, emitens: {} }),
    },
    sectors_data: {
        type: Object,
        default: () => ({ stats: {}, emitens: {}, sector_list: [] }),
    },
    searched_emiten_info: {
        type: Object,
        default: null,
    },
});

const activeTab = ref(props.active_tab || 'ratios');

const switchTab = (tabName) => {
    activeTab.value = tabName;
    router.get(route('admin.financial-ratios.index'), {
        active_tab: tabName,
        search: '',
        status: 'all',
        sector: 'all',
        sync_status: 'all',
    }, {
        preserveState: true,
        replace: true,
    });
};

// -------------------------------
// TAB 1: UPLOAD FILE RATIOS FORM
// -------------------------------
const uploadForm = useForm({
    files: [],
    upload_type: 'auto',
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
const matrixSearch = ref(props.filters?.matrix_search || '');
const historySubTab = ref(props.filters?.history_sub_tab || 'files');
const statusFilter = ref(props.filters?.status || 'all');
const uploadTypeFilter = ref(props.filters?.upload_type || 'all');
const sectorFilter = ref(props.filters?.sector || 'all');
const syncStatusFilter = ref(props.filters?.sync_status || 'all');
const auditStatusFilter = ref(props.filters?.audit_status || 'all');
const singleTickerInput = ref('');

const applyMatrixFilter = () => {
    router.get(route('admin.financial-ratios.index'), {
        active_tab: 'ratios',
        history_sub_tab: 'matrix',
        matrix_search: matrixSearch.value,
        search: search.value,
        status: statusFilter.value,
        upload_type: uploadTypeFilter.value,
    }, {
        preserveState: true,
        replace: true,
    });
};

const switchHistorySubTab = (tab) => {
    historySubTab.value = tab;
};

const isAuditModalOpen = ref(false);
const selectedAuditEmiten = ref(null);

const isLogModalOpen = ref(false);
const selectedLogItem = ref(null);
const copiedLog = ref(false);

const openLogModal = (item) => {
    selectedLogItem.value = item;
    isLogModalOpen.value = true;
    copiedLog.value = false;
};

const copyLogText = () => {
    if (!selectedLogItem.value?.log_message) return;
    navigator.clipboard.writeText(selectedLogItem.value.log_message);
    copiedLog.value = true;
    setTimeout(() => {
        copiedLog.value = false;
    }, 2000);
};

const openAuditModal = (emiten) => {
    selectedAuditEmiten.value = emiten;
    isAuditModalOpen.value = true;
};

const applyFilter = () => {
    router.get(route('admin.financial-ratios.index'), {
        active_tab: activeTab.value,
        history_sub_tab: historySubTab.value,
        search: search.value,
        matrix_search: matrixSearch.value,
        status: statusFilter.value,
        upload_type: uploadTypeFilter.value,
        sector: sectorFilter.value,
        sync_status: syncStatusFilter.value,
        audit_status: auditStatusFilter.value,
    }, {
        preserveState: true,
        replace: true,
    });
};

const resetFilter = () => {
    search.value = '';
    matrixSearch.value = '';
    statusFilter.value = 'all';
    uploadTypeFilter.value = 'all';
    sectorFilter.value = 'all';
    syncStatusFilter.value = 'all';
    auditStatusFilter.value = 'all';
    applyFilter();
};

const retryUpload = (item) => {
    Swal.fire({
        title: 'Proses Ulang File?',
        text: `Sistem akan mencoba memproses ulang file ${item.filename} (pastikan fisik file-nya masih ada di server).`,
        icon: 'question',
        showCancelButton: true,
        confirmButtonColor: '#10b981',
        cancelButtonColor: '#374151',
        confirmButtonText: 'Ya, Proses Ulang!',
        cancelButtonText: 'Batal',
        background: '#121c19',
        color: '#ffffff',
    }).then((result) => {
        if (result.isConfirmed) {
            router.post(route('admin.financial-ratios.retry', item.id), {}, {
                preserveScroll: true,
                onSuccess: (page) => {
                    if (page.props.flash && page.props.flash.success) {
                        Swal.fire({
                            title: 'Berhasil!',
                            text: page.props.flash.success,
                            icon: 'success',
                            background: '#121c19',
                            color: '#ffffff',
                        });
                    }
                },
                onError: (err) => {
                    Swal.fire({
                        title: 'Gagal!',
                        text: 'Terjadi kesalahan saat memproses ulang.',
                        icon: 'error',
                        background: '#121c19',
                        color: '#ffffff',
                    });
                }
            });
        }
    });
};

const retryAllFailed = () => {
    Swal.fire({
        title: 'Proses Ulang Semua File Gagal?',
        text: 'Sistem akan mencoba memproses ulang semua file yang berstatus Failed di background.',
        icon: 'question',
        showCancelButton: true,
        confirmButtonColor: '#f59e0b',
        cancelButtonColor: '#374151',
        confirmButtonText: 'Ya, Proses Ulang Semua!',
        cancelButtonText: 'Batal',
        background: '#121c19',
        color: '#ffffff',
    }).then((result) => {
        if (result.isConfirmed) {
            router.post(route('admin.financial-ratios.retry-all-failed'), {}, {
                preserveScroll: true,
                onSuccess: (page) => {
                    if (page.props.flash && page.props.flash.success) {
                        Swal.fire({
                            title: 'Berhasil!',
                            text: page.props.flash.success,
                            icon: 'success',
                            background: '#121c19',
                            color: '#ffffff',
                        });
                    }
                },
                onError: () => {
                    Swal.fire({
                        title: 'Gagal!',
                        text: 'Terjadi kesalahan saat memproses ulang file.',
                        icon: 'error',
                        background: '#121c19',
                        color: '#ffffff',
                    });
                }
            });
        }
    });
};

// Trigger Single Ticker Sync
const triggerSingleSync = (tickerToSync = null) => {
    const targetTicker = (tickerToSync || singleTickerInput.value).toUpperCase().trim();
    if (!targetTicker) {
        Swal.fire({
            title: 'Peringatan',
            text: 'Kode ticker emiten wajib diisi!',
            icon: 'warning',
            background: '#121c19',
            color: '#ffffff',
        });
        return;
    }

    Swal.fire({
        title: `Sync API Emiten ${targetTicker}?`,
        text: `Sistem akan menarik data laporan keuangan 5 tahun (FY + Quarterly) untuk ${targetTicker} dari Sectors API.`,
        icon: 'question',
        showCancelButton: true,
        confirmButtonColor: '#10b981',
        cancelButtonColor: '#374151',
        confirmButtonText: 'Ya, Sync Sekarang!',
        cancelButtonText: 'Batal',
        background: '#121c19',
        color: '#ffffff',
    }).then((result) => {
        if (result.isConfirmed) {
            router.post(route('admin.financial-ratios.sectors-sync'), {
                type: 'single',
                ticker: targetTicker
            }, {
                preserveScroll: true,
                onSuccess: () => {
                    singleTickerInput.value = '';
                }
            });
        }
    });
};

// Trigger Batch Sync Missing Only (Token Saver)
const triggerBatchSyncMissing = () => {
    Swal.fire({
        title: 'Batch Sync Hemat Token (Emiten Belum Di-sync)?',
        text: 'Sistem akan secara otomatis HANYA memproses emiten yang BELUM PERNAH di-sync (0 data keuangan di DB) untuk menghemat kuota token API client.',
        icon: 'info',
        showCancelButton: true,
        confirmButtonColor: '#10b981',
        cancelButtonColor: '#374151',
        confirmButtonText: 'Proses Sync Batch 50 Emiten',
        cancelButtonText: 'Batal',
        background: '#121c19',
        color: '#ffffff',
    }).then((result) => {
        if (result.isConfirmed) {
            router.post(route('admin.financial-ratios.sectors-sync'), {
                type: 'batch_missing',
                limit: 50
            }, {
                preserveScroll: true,
            });
        }
    });
};

// Modal Detail Data Emiten
const isDetailModalOpen = ref(false);
const detailLoading = ref(false);
const selectedDetailData = ref(null);
const modalSubTab = ref('annual'); // 'annual', 'quarterly', 'logs'

const openDetailModal = async (code) => {
    isDetailModalOpen.value = true;
    detailLoading.value = true;
    selectedDetailData.value = null;
    modalSubTab.value = 'annual';

    try {
        const response = await axios.get(route('admin.financial-ratios.sectors-detail', code));
        selectedDetailData.value = response.data;
    } catch (err) {
        console.error('Error fetching emiten detail:', err);
        Swal.fire({
            title: 'Gagal Memuat Detail',
            text: 'Terjadi kesalahan saat mengambil detail data emiten dari server.',
            icon: 'error',
            background: '#121c19',
            color: '#ffffff',
        });
        isDetailModalOpen.value = false;
    } finally {
        detailLoading.value = false;
    }
};

const closeDetailModal = () => {
    isDetailModalOpen.value = false;
    selectedDetailData.value = null;
};

const isSyncingSingle = ref(false);

const syncSingleEmiten = async (code) => {
    if (!code || isSyncingSingle.value) return;
    isSyncingSingle.value = true;
    try {
        const res = await axios.post(route('admin.financial-ratios.sectors-sync'), {
            type: 'single',
            ticker: code
        });
        if (res.data && res.data.detail) {
            selectedDetailData.value = res.data.detail;
        } else {
            const response = await axios.get(route('admin.financial-ratios.sectors-detail', code));
            selectedDetailData.value = response.data;
        }
        Swal.fire({
            title: 'Sync Berhasil',
            text: res.data?.message || `Data laporan keuangan untuk ${code} berhasil diperbarui dari API!`,
            icon: 'success',
            background: '#121c19',
            color: '#ffffff',
            timer: 2000,
            showConfirmButton: false,
        });
    } catch (err) {
        console.error(err);
        Swal.fire({
            title: 'Sync Gagal',
            text: err.response?.data?.message || 'Terjadi kesalahan saat menarik data dari API.',
            icon: 'error',
            background: '#121c19',
            color: '#ffffff',
        });
    } finally {
        isSyncingSingle.value = false;
    }
};

// Helper Currency/Number Format
const formatCurrency = (val) => {
    if (val === null || val === undefined || isNaN(val)) return '-';
    const num = Number(val);
    if (Math.abs(num) >= 1e12) return (num / 1e12).toFixed(2) + ' T';
    if (Math.abs(num) >= 1e9) return (num / 1e9).toFixed(2) + ' M';
    if (Math.abs(num) >= 1e6) return (num / 1e6).toFixed(2) + ' Jt';
    return num.toLocaleString('id-ID');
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
            Financial Ratios &amp; Sectors CMS
          </h1>
          <p class="text-slate-400 text-sm mt-1">
            Unggah file Excel rasio &amp; laporan keuangan emiten (Q1 2022 - Q2 2026) sebagai acuan utama kelengkapan database.
          </p>
        </div>
      </div>

      <!-- Tab Navigation -->
      <div class="flex border-b border-slate-800 gap-2 overflow-x-auto">
        <button
          @click="switchTab('ratios')"
          :class="[
            'flex items-center gap-2 px-5 py-3 text-sm font-semibold border-b-2 transition-all cursor-pointer whitespace-nowrap',
            activeTab === 'ratios'
              ? 'border-emerald-500 text-emerald-400 bg-emerald-500/5 rounded-t-lg'
              : 'border-transparent text-slate-400 hover:text-slate-200 hover:bg-slate-800/30'
          ]"
        >
          <Upload class="w-4 h-4" />
          Upload Excel Rasio Keuangan
          <span class="ml-1 px-2 py-0.5 text-xs rounded-full bg-slate-800 text-slate-300 font-mono">
            {{ uploads?.total || 0 }}
          </span>
        </button>

        <button
          @click="switchTab('db_audit')"
          :class="[
            'flex items-center gap-2 px-5 py-3 text-sm font-semibold border-b-2 transition-all cursor-pointer whitespace-nowrap',
            activeTab === 'db_audit'
              ? 'border-emerald-500 text-emerald-400 bg-emerald-500/5 rounded-t-lg'
              : 'border-transparent text-slate-400 hover:text-slate-200 hover:bg-slate-800/30'
          ]"
        >
          <CheckCircle2 class="w-4 h-4 text-emerald-400" />
          Audit Keuangan DB Emiten (Q1 2022 - Q2 2026)
          <span class="ml-1 px-2 py-0.5 text-xs rounded-full bg-emerald-500/20 text-emerald-400 font-mono">
            {{ db_audit_data?.stats?.complete_emitens || 0 }} / {{ db_audit_data?.stats?.total_emitens || 0 }} Lengkap
          </span>
        </button>

        <button
          @click="switchTab('sectors')"
          :class="[
            'flex items-center gap-2 px-5 py-3 text-sm font-semibold border-b-2 transition-all cursor-pointer whitespace-nowrap',
            activeTab === 'sectors'
              ? 'border-emerald-500 text-emerald-400 bg-emerald-500/5 rounded-t-lg'
              : 'border-transparent text-slate-400 hover:text-slate-200 hover:bg-slate-800/30'
          ]"
        >
          <Database class="w-4 h-4" />
          Data Emiten Sectors API
          <span class="ml-1 px-2 py-0.5 text-xs rounded-full bg-slate-800 text-slate-300 font-mono">
            {{ sectors_data?.stats?.synced_stocks || 0 }} / {{ sectors_data?.stats?.total_stocks || 0 }} Ter-sync
          </span>
        </button>
      </div>

      <!-- =================================================== -->
      <!-- TAB 1: UPLOAD FILE EXCEL RASIO                     -->
      <!-- =================================================== -->
      <template v-if="activeTab === 'ratios'">
        <!-- Stats Grid -->
        <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-4 gap-4">
          <div class="bg-[#121614] border border-slate-800 rounded-xl p-5 shadow-sm flex items-center gap-4">
            <div class="p-3 bg-emerald-500/10 rounded-lg text-emerald-500">
              <FileText class="w-6 h-6" />
            </div>
            <div>
              <p class="text-xs text-slate-400 font-medium">Total File Upload</p>
              <h3 class="text-xl font-bold text-white mt-0.5 font-mono">{{ stats.total_uploads }}</h3>
            </div>
          </div>

          <div class="bg-[#121614] border border-slate-800 rounded-xl p-5 shadow-sm flex items-center gap-4">
            <div class="p-3 bg-blue-500/10 rounded-lg text-blue-500">
              <BarChart3 class="w-6 h-6" />
            </div>
            <div>
              <p class="text-xs text-slate-400 font-medium font-sans">Total Record Ter-import</p>
              <h3 class="text-xl font-bold text-white mt-0.5 font-mono">{{ (stats.total_records || 0).toLocaleString('id-ID') }}</h3>
            </div>
          </div>

          <div class="bg-[#121614] border border-slate-800 rounded-xl p-5 shadow-sm flex items-center gap-4">
            <div class="p-3 bg-amber-500/10 rounded-lg text-amber-500">
              <Database class="w-6 h-6" />
            </div>
            <div>
              <p class="text-xs text-slate-400 font-medium">Total Emiten Terdaftar</p>
              <h3 class="text-xl font-bold text-white mt-0.5 font-mono">{{ stats.total_emitens }} Emiten</h3>
            </div>
          </div>

          <div class="bg-[#121614] border border-slate-800 rounded-xl p-5 shadow-sm flex items-center justify-between">
            <div class="flex items-center gap-4">
              <div class="p-3 bg-rose-500/10 rounded-lg text-rose-500">
                <AlertCircle class="w-6 h-6" />
              </div>
              <div>
                <p class="text-xs text-slate-400 font-medium">Upload Gagal (Failed)</p>
                <h3 class="text-xl font-bold text-rose-400 mt-0.5 font-mono">{{ stats.total_failed || 0 }}</h3>
              </div>
            </div>
          </div>
        </div>

        <!-- Upload Form Card -->
        <div class="bg-[#121614] border border-slate-800 rounded-xl p-6 shadow-sm">
          <h2 class="text-lg font-bold text-white mb-1 flex items-center gap-2">
            <Upload class="w-5 h-5 text-emerald-500" />
            Unggah File Excel Rasio Keuangan
          </h2>
          <p class="text-slate-400 text-xs mb-4">
            Pilih file format <code>.xlsx</code> atau <code>.xls</code> (Laporan Keuangan Official IDX XBRL <code>FinancialStatement-*.xlsx</code> / Rasio Emiten / Industry Baseline).
          </p>

          <form @submit.prevent="submitUpload" class="space-y-4">
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
              <div>
                <label class="block text-xs font-semibold text-slate-300 mb-1.5">Tipe Data Upload</label>
                <select
                  v-model="uploadForm.upload_type"
                  class="w-full bg-[#18221f] border border-slate-700 text-slate-200 rounded-lg px-3 py-2 text-sm focus:outline-none focus:border-emerald-500"
                >
                  <option value="auto">⚡ Otomatis Deteksi Tipe File (Auto-Detect)</option>
                  <option value="laporan_keuangan">📄 Laporan Keuangan Official IDX XBRL (Kuartalan / Per Emiten)</option>
                  <option value="summary_financial_ratio">📊 Summary Financial Data &amp; Ratio by Industry (Rata-rata Sektor)</option>
                </select>
              </div>

              <div class="md:col-span-2">
                <label class="block text-xs font-semibold text-slate-300 mb-1.5">
                  Pilih File Excel (.xlsx / .xls)
                  <span class="ml-2 text-[11px] font-normal text-emerald-400 bg-emerald-500/10 border border-emerald-500/20 px-2 py-0.5 rounded">
                    ⚡ Otomatis Deteksi Kode Emiten, Tahun &amp; Kuartal dari File
                  </span>
                </label>
                <input
                  id="file-upload"
                  type="file"
                  multiple
                  accept=".xlsx,.xls,.csv"
                  @change="handleFileChange"
                  class="w-full bg-[#18221f] border border-slate-700 text-slate-300 rounded-lg px-3 py-1.5 text-sm file:mr-4 file:py-1 file:px-3 file:rounded-md file:border-0 file:text-xs file:font-semibold file:bg-emerald-600 file:text-white hover:file:bg-emerald-500 cursor-pointer"
                />
              </div>
            </div>

            <div v-if="uploadError" class="p-3 bg-red-500/10 border border-red-500/20 rounded-lg text-red-400 text-xs flex items-center gap-2">
              <AlertCircle class="w-4 h-4 shrink-0" />
              <span>{{ uploadError }}</span>
            </div>

            <div class="flex justify-end">
              <button
                type="submit"
                :disabled="uploadForm.processing"
                class="px-5 py-2.5 bg-emerald-600 hover:bg-emerald-500 text-white font-medium text-sm rounded-lg transition-all shadow-sm flex items-center gap-2 cursor-pointer disabled:opacity-50"
              >
                <Upload v-if="!uploadForm.processing" class="w-4 h-4" />
                <RefreshCw v-else class="w-4 h-4 animate-spin" />
                <span>{{ uploadForm.processing ? 'Memproses File...' : 'Mulai Upload & Process' }}</span>
              </button>
            </div>
          </form>
        </div>

        <!-- History Card with Sub-Tabs -->
        <div class="bg-[#121614] border border-slate-800 rounded-xl overflow-hidden shadow-sm">
          <!-- Sub-Tab Header Bar -->
          <div class="px-4 pt-3 border-b border-slate-800 bg-[#151c19] flex items-center justify-between flex-wrap gap-2">
            <div class="flex items-center gap-1">
              <button
                @click="switchHistorySubTab('files')"
                :class="[
                  'px-4 py-2.5 text-xs font-semibold rounded-t-lg transition-all flex items-center gap-2 border-b-2 cursor-pointer',
                  historySubTab === 'files'
                    ? 'border-emerald-500 text-emerald-400 bg-[#121614]'
                    : 'border-transparent text-slate-400 hover:text-slate-200 hover:bg-slate-800/40'
                ]"
              >
                <Clock class="w-4 h-4" />
                <span>Riwayat Upload File</span>
                <span class="px-1.5 py-0.5 rounded-full bg-slate-800 text-[10px] text-slate-400 font-mono">
                  {{ uploads?.total || 0 }}
                </span>
              </button>

              <button
                @click="switchHistorySubTab('matrix')"
                :class="[
                  'px-4 py-2.5 text-xs font-semibold rounded-t-lg transition-all flex items-center gap-2 border-b-2 cursor-pointer',
                  historySubTab === 'matrix'
                    ? 'border-emerald-500 text-emerald-400 bg-[#121614]'
                    : 'border-transparent text-slate-400 hover:text-slate-200 hover:bg-slate-800/40'
                ]"
              >
                <Layers class="w-4 h-4 text-emerald-400" />
                <span>Matriks Kelengkapan Kuartal</span>
                <span class="px-1.5 py-0.5 rounded-full bg-emerald-500/20 text-[10px] text-emerald-400 font-mono">
                  2022 - 2026
                </span>
              </button>
            </div>

            <!-- Legend info for Matrix -->
            <div v-if="historySubTab === 'matrix'" class="hidden sm:flex items-center gap-3 text-[11px] pb-2 text-slate-400">
              <div class="flex items-center gap-1">
                <span class="w-4 h-4 rounded bg-emerald-500/20 text-emerald-400 flex items-center justify-center font-bold text-xs">✓</span>
                <span>Sudah Di-upload</span>
              </div>
              <div class="flex items-center gap-1">
                <span class="w-4 h-4 rounded bg-rose-500/20 text-rose-500 flex items-center justify-center font-bold text-xs">✗</span>
                <span>Belum Di-upload</span>
              </div>
            </div>
          </div>

          <!-- SUB-VIEW 1: TABEL LOG RIWAYAT FILE -->
          <div v-show="historySubTab === 'files'">
            <div class="p-4 border-b border-slate-800 flex flex-col md:flex-row md:items-center justify-between gap-3">
              <h3 class="text-sm font-bold text-white flex items-center gap-2">
                <Clock class="w-4 h-4 text-slate-400" />
                Daftar File Excel & XBRL
              </h3>

              <div class="flex flex-wrap items-center gap-2">
                <div class="flex items-center gap-1.5">
                  <div class="relative">
                    <Search class="w-4 h-4 text-slate-500 absolute left-3 top-2.5" />
                    <input
                      v-model="search"
                      @keyup.enter="applyFilter"
                      type="text"
                      placeholder="Cari file / ticker (misal: JECX)..."
                      class="bg-[#18221f] border border-slate-700 text-slate-200 text-xs rounded-lg pl-9 pr-3 py-2 w-52 focus:outline-none focus:border-emerald-500"
                    />
                  </div>
                  <button
                    @click="applyFilter"
                    class="px-3 py-2 bg-emerald-600 hover:bg-emerald-500 text-white rounded-lg text-xs font-semibold transition-colors cursor-pointer flex items-center gap-1"
                    title="Cari"
                  >
                    <Search class="w-3.5 h-3.5" />
                    <span class="hidden sm:inline">Cari</span>
                  </button>
                </div>

                <select
                  v-model="uploadTypeFilter"
                  @change="applyFilter"
                  class="bg-[#18221f] border border-slate-700 text-slate-200 text-xs rounded-lg px-3 py-2 focus:outline-none focus:border-emerald-500"
                >
                  <option value="all">Semua Tipe Upload</option>
                  <option value="laporan_keuangan">Laporan Keuangan (XBRL)</option>
                  <option value="summary_financial_ratio">Summary Financial Ratio</option>
                </select>

                <select
                  v-model="statusFilter"
                  @change="applyFilter"
                  class="bg-[#18221f] border border-slate-700 text-slate-200 text-xs rounded-lg px-3 py-2 focus:outline-none focus:border-emerald-500"
                >
                  <option value="all">Semua Status</option>
                  <option value="completed">Completed</option>
                  <option value="processing">Processing</option>
                  <option value="failed">Failed</option>
                </select>

                <button
                  @click="resetFilter"
                  class="p-2 bg-slate-800 hover:bg-slate-700 text-slate-300 rounded-lg text-xs transition-colors cursor-pointer"
                  title="Reset Filter"
                >
                  <RefreshCw class="w-3.5 h-3.5" />
                </button>

                <button
                  v-if="(stats?.total_failed || 0) > 0 || statusFilter === 'failed'"
                  @click="retryAllFailed"
                  class="px-3 py-2 bg-amber-500/20 hover:bg-amber-500 text-amber-300 hover:text-black border border-amber-500/30 rounded-lg text-xs font-semibold transition-all flex items-center gap-1.5 cursor-pointer shadow-sm ml-1"
                  title="Proses ulang semua file yang berstatus failed"
                >
                  <RefreshCw class="w-3.5 h-3.5" />
                  <span>Proses Ulang Semua Failed {{ stats?.total_failed ? `(${stats.total_failed})` : '' }}</span>
                </button>
              </div>
            </div>

            <!-- Banner Status Emiten di Database Jika Admin Mencari Ticker -->
            <div v-if="searched_emiten_info" class="mx-4 my-3 p-3.5 bg-emerald-950/40 border border-emerald-500/30 rounded-xl flex flex-col md:flex-row md:items-center justify-between gap-3 text-xs">
              <div class="flex items-start sm:items-center gap-3">
                <div class="p-2 bg-emerald-500/20 text-emerald-400 rounded-lg shrink-0 mt-0.5 sm:mt-0">
                  <Database class="w-4 h-4" />
                </div>
                <div>
                  <div class="flex items-center gap-2 flex-wrap">
                    <span class="font-bold text-white uppercase text-sm tracking-wide">{{ searched_emiten_info.code }}</span>
                    <span class="text-slate-400">({{ searched_emiten_info.name }})</span>
                    <span class="px-2 py-0.5 rounded-full text-xxs font-semibold bg-emerald-500/20 text-emerald-400 border border-emerald-500/30">
                      🟢 Database: {{ searched_emiten_info.total_records }} Kuartal Terdata
                    </span>
                  </div>
                  <div class="text-[11px] text-slate-400 mt-1 flex items-center gap-1.5 flex-wrap">
                    <span>Periode di DB:</span>
                    <span 
                      v-for="q in searched_emiten_info.sample_quarters" 
                      :key="q.period"
                      class="px-1.5 py-0.5 bg-slate-800 text-slate-300 rounded font-mono text-[10px]"
                    >
                      {{ q.year }} {{ q.quarter || q.period }}
                    </span>
                  </div>
                </div>
              </div>
              <button
                @click="switchTab('db_audit')"
                class="px-3.5 py-1.5 bg-emerald-600 hover:bg-emerald-500 text-white rounded-lg text-xs font-semibold transition-colors flex items-center gap-1.5 shrink-0 self-start sm:self-auto cursor-pointer"
              >
                <CheckCircle2 class="w-3.5 h-3.5" />
                Buka Tab Audit Emiten
              </button>
            </div>

            <div class="overflow-x-auto">
              <table class="w-full text-left text-xs text-slate-300">
                <thead class="bg-[#18221f] text-slate-400 uppercase tracking-wider font-semibold border-b border-slate-800">
                  <tr>
                    <th class="px-4 py-3">Nama File</th>
                    <th class="px-4 py-3">Tipe Upload</th>
                    <th class="px-4 py-3 text-center">Records</th>
                    <th class="px-4 py-3 text-center">Status</th>
                    <th class="px-4 py-3">Log / Pesan</th>
                    <th class="px-4 py-3">Waktu Upload</th>
                    <th class="px-4 py-3 text-right">Aksi</th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-slate-800/60">
                  <tr v-if="uploads.data.length === 0">
                    <td colspan="7" class="px-4 py-8 text-center text-slate-500">
                      Belum ada riwayat upload file rasio keuangan.
                    </td>
                  </tr>
                  <tr v-for="item in uploads.data" :key="item.id" class="hover:bg-slate-800/20 transition-colors">
                    <td class="px-4 py-3 font-medium text-white flex items-center gap-2">
                      <FileText class="w-4 h-4 text-emerald-500 shrink-0" />
                      <span class="truncate max-w-xs" :title="item.filename">{{ item.filename }}</span>
                    </td>
                    <td class="px-4 py-3 font-medium">
                      <span v-if="item.upload_type === 'laporan_keuangan' || item.upload_type === 'idx_xbrl'" class="px-2 py-0.5 text-xxs font-semibold rounded-full bg-blue-500/10 text-blue-400 border border-blue-500/20">
                        Laporan Keuangan (XBRL)
                      </span>
                      <span v-else-if="item.upload_type === 'summary_financial_ratio' || item.upload_type === 'industry_ratios'" class="px-2 py-0.5 text-xxs font-semibold rounded-full bg-amber-500/10 text-amber-400 border border-amber-500/20">
                        Summary Financial Ratio
                      </span>
                      <span v-else class="px-2 py-0.5 text-xxs font-semibold rounded-full bg-emerald-500/10 text-emerald-400 border border-emerald-500/20">
                        Rasio Keuangan
                      </span>
                    </td>
                    <td class="px-4 py-3 text-center font-mono font-medium text-emerald-400">
                      {{ item.total_records?.toLocaleString('id-ID') || 0 }}
                    </td>
                    <td class="px-4 py-3 text-center">
                      <span :class="['px-2 py-0.5 text-xxs font-semibold rounded-full border capitalize', getStatusBadgeClass(item.status)]">
                        {{ item.status }}
                      </span>
                    </td>
                    <td class="px-4 py-3 text-slate-400 max-w-xs">
                      <div 
                        v-if="item.log_message"
                        @click="openLogModal(item)"
                        class="flex items-center gap-1.5 cursor-pointer group hover:text-emerald-400 transition-colors"
                        title="Klik untuk lihat detail pesan/log"
                      >
                        <span class="truncate max-w-[220px] inline-block font-mono text-[11px]">{{ item.log_message }}</span>
                        <Eye class="w-3.5 h-3.5 text-slate-500 group-hover:text-emerald-400 shrink-0 transition-colors" />
                      </div>
                      <span v-else class="text-slate-600">-</span>
                    </td>
                    <td class="px-4 py-3 text-slate-400 whitespace-nowrap">
                      {{ formatDate(item.updated_at || item.created_at) }}
                    </td>
                    <td class="px-4 py-3 text-right">
                      <div class="flex items-center justify-end gap-1">
                        <button
                          v-if="item.status === 'failed'"
                          @click="retryUpload(item)"
                          class="px-2 py-1 text-amber-400 hover:text-black hover:bg-amber-500 bg-amber-500/10 border border-amber-500/20 rounded transition-colors cursor-pointer flex items-center gap-1 text-xxs font-semibold"
                          title="Proses Ulang (Retry)"
                        >
                          <RefreshCw class="w-3 h-3" />
                          <span>Proses Ulang</span>
                        </button>
                        <span v-else class="text-slate-600 text-xxs">-</span>
                      </div>
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>

            <!-- Pagination Files -->
            <div class="p-4 border-t border-slate-800 flex items-center justify-center gap-1" v-if="uploads.links && uploads.links.length > 3">
              <template v-for="(link, index) in uploads.links" :key="index">
                <Link 
                  v-if="link.url"
                  :href="link.url" 
                  v-html="link.label"
                  class="px-3 py-1 rounded text-xs transition-colors"
                  :class="link.active ? 'bg-emerald-500/20 text-emerald-400 font-medium' : 'text-slate-400 hover:bg-slate-800 hover:text-slate-200'"
                />
                <span 
                  v-else 
                  v-html="link.label"
                  class="px-3 py-1 rounded text-xs text-slate-600"
                ></span>
              </template>
            </div>
          </div>

          <!-- SUB-VIEW 2: MATRIKS KELENGKAPAN KUARTAL (SKETSA USER) -->
          <div v-show="historySubTab === 'matrix'">
            <div class="p-4 border-b border-slate-800 flex flex-col md:flex-row md:items-center justify-between gap-3">
              <div>
                <h3 class="text-sm font-bold text-white flex items-center gap-2">
                  <Layers class="w-4 h-4 text-emerald-400" />
                  Matriks Status Upload Emiten per Kuartal
                </h3>
                <p class="text-[11px] text-slate-400 mt-0.5">
                  Tabel pemantauan kelengkapan file laporan keuangan & rasio kuartal (2022 - 2026).
                </p>
              </div>

              <!-- Search Matrix Emiten -->
              <div class="flex items-center gap-2">
                <div class="relative">
                  <Search class="w-4 h-4 text-slate-500 absolute left-3 top-2.5" />
                  <input
                    v-model="matrixSearch"
                    @keyup.enter="applyMatrixFilter"
                    type="text"
                    placeholder="Cari kode / nama emiten (mis: AADI)..."
                    class="bg-[#18221f] border border-slate-700 text-slate-200 text-xs rounded-lg pl-9 pr-3 py-2 w-64 focus:outline-none focus:border-emerald-500"
                  />
                </div>
                <button
                  @click="applyMatrixFilter"
                  class="px-3 py-2 bg-emerald-600 hover:bg-emerald-500 text-white rounded-lg text-xs font-semibold transition-colors cursor-pointer flex items-center gap-1"
                >
                  <Search class="w-3.5 h-3.5" />
                  <span>Cari</span>
                </button>
              </div>
            </div>

            <!-- Matrix Table -->
            <div class="overflow-x-auto">
              <table class="w-full text-center text-xs text-slate-300 border-collapse">
                <thead class="bg-[#18221f] text-slate-400 font-semibold border-b border-slate-800">
                  <!-- Row 1: Years Group -->
                  <tr class="border-b border-slate-800/80">
                    <th rowspan="2" class="px-4 py-3 text-left sticky left-0 bg-[#18221f] z-10 min-w-[180px] border-r border-slate-800">
                      Emiten
                    </th>
                    <th 
                      v-for="year in quarter_matrix.years" 
                      :key="year"
                      colspan="4" 
                      class="px-3 py-2 border-r border-slate-800 text-white font-mono font-bold tracking-wider text-xs"
                      :class="year === 2026 ? 'bg-emerald-950/20 text-emerald-400' : ''"
                    >
                      Tahun {{ year }}
                    </th>
                    <th rowspan="2" class="px-4 py-3 text-center min-w-[120px]">
                      Kelengkapan
                    </th>
                  </tr>
                  <!-- Row 2: Quarters (Q1 - Q4) -->
                  <tr class="text-[11px] text-slate-400">
                    <template v-for="year in quarter_matrix.years" :key="'sub-' + year">
                      <th 
                        v-for="q in quarter_matrix.quarters" 
                        :key="year + '-' + q"
                        class="px-2 py-1.5 font-mono border-r border-slate-800/60 min-w-[44px]"
                        :class="q === 'Q4' ? 'border-r-slate-700' : ''"
                      >
                        {{ q === 'Q4' ? 'FY/Q4' : q }}
                      </th>
                    </template>
                  </tr>
                </thead>
                <tbody class="divide-y divide-slate-800/60 font-sans">
                  <tr v-if="!quarter_matrix.data || quarter_matrix.data.length === 0">
                    <td colspan="14" class="px-4 py-8 text-center text-slate-500">
                      Tidak ada data emiten yang cocok dengan pencarian.
                    </td>
                  </tr>
                  <tr 
                    v-for="row in quarter_matrix.data" 
                    :key="row.code"
                    class="hover:bg-slate-800/20 transition-colors"
                  >
                    <!-- Emiten Code & Name (Sticky Column) -->
                    <td class="px-4 py-2.5 text-left sticky left-0 bg-[#121614] z-10 border-r border-slate-800">
                      <div class="flex items-center gap-2">
                        <span class="font-bold text-white font-mono text-sm tracking-wide">{{ row.code }}</span>
                        <span class="text-[11px] text-slate-400 truncate max-w-[120px]" :title="row.name">{{ row.name }}</span>
                      </div>
                    </td>

                    <!-- Cells for each Year and Quarter -->
                    <template v-for="year in quarter_matrix.years" :key="row.code + '-' + year">
                      <td 
                        v-for="q in quarter_matrix.quarters" 
                        :key="row.code + '-' + year + '-' + q"
                        class="px-2 py-2 border-r border-slate-800/50"
                        :class="q === 'Q4' ? 'border-r-slate-700' : ''"
                      >
                        <!-- Checked Green (Sudah Ada) -->
                        <span 
                          v-if="row.years[year] && row.years[year][q]" 
                          class="inline-flex items-center justify-center w-6 h-6 rounded-md bg-emerald-500/15 text-emerald-400 font-bold text-xs shadow-sm hover:scale-110 transition-transform cursor-help"
                          :title="`${row.code} ${year} ${q}: SUDAH DI-UPLOAD`"
                        >
                          ✓
                        </span>
                        <!-- Cross Red (Belum Ada) -->
                        <span 
                          v-else 
                          class="inline-flex items-center justify-center w-6 h-6 rounded-md bg-rose-500/10 text-rose-500 font-bold text-xs hover:scale-110 transition-transform cursor-help"
                          :title="`${row.code} ${year} ${q}: BELUM DI-UPLOAD`"
                        >
                          ✗
                        </span>
                      </td>
                    </template>

                    <!-- Summary Column -->
                    <td class="px-4 py-2.5 text-center">
                      <div class="flex items-center justify-center gap-1.5">
                        <span 
                          class="px-2 py-0.5 rounded-full text-[11px] font-mono font-semibold"
                          :class="row.completed_count === row.total_count ? 'bg-emerald-500/20 text-emerald-400 border border-emerald-500/30' : (row.completed_count > 0 ? 'bg-amber-500/20 text-amber-400 border border-amber-500/30' : 'bg-slate-800 text-slate-500')"
                        >
                          {{ row.completed_count }} / {{ row.total_count }}
                        </span>
                      </div>
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>

            <!-- Pagination Matrix -->
            <div class="p-4 border-t border-slate-800 flex items-center justify-center gap-1" v-if="quarter_matrix.pagination?.links && quarter_matrix.pagination.links.length > 3">
              <template v-for="(link, index) in quarter_matrix.pagination.links" :key="'matrix-pg-' + index">
                <Link 
                  v-if="link.url"
                  :href="link.url" 
                  v-html="link.label"
                  class="px-3 py-1 rounded text-xs transition-colors"
                  :class="link.active ? 'bg-emerald-500/20 text-emerald-400 font-medium' : 'text-slate-400 hover:bg-slate-800 hover:text-slate-200'"
                />
                <span 
                  v-else 
                  v-html="link.label"
                  class="px-3 py-1 rounded text-xs text-slate-600"
                ></span>
              </template>
            </div>
          </div>
        </div>
      </template>

      <!-- =================================================== -->
      <!-- TAB 2: AUDIT DATABASE KEUANGAN EMITEN (Q1 2022 - Q2 2026) -->
      <!-- =================================================== -->
      <template v-else-if="activeTab === 'db_audit'">
        <!-- Stats Bar -->
        <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
          <div class="bg-[#121614] border border-slate-800 rounded-xl p-5 shadow-sm flex items-center gap-4">
            <div class="p-3 bg-emerald-500/10 rounded-lg text-emerald-500">
              <CheckCircle2 class="w-6 h-6" />
            </div>
            <div>
              <p class="text-xs text-slate-400 font-medium uppercase tracking-wider">🟢 Data Lengkap (18/18 Q)</p>
              <h3 class="text-2xl font-bold text-emerald-400 mt-0.5 font-mono">{{ db_audit_data?.stats?.complete_emitens || 0 }}</h3>
              <p class="text-[11px] text-slate-500 mt-0.5">Semua 18 Kuartal (Q1 2022-Q2 2026) Ada</p>
            </div>
          </div>

          <div class="bg-[#121614] border border-slate-800 rounded-xl p-5 shadow-sm flex items-center gap-4">
            <div class="p-3 bg-amber-500/10 rounded-lg text-amber-500">
              <AlertCircle class="w-6 h-6" />
            </div>
            <div>
              <p class="text-xs text-slate-400 font-medium uppercase tracking-wider">🟡 Belum Lengkap (&lt;18 Q)</p>
              <h3 class="text-2xl font-bold text-amber-400 mt-0.5 font-mono">{{ db_audit_data?.stats?.incomplete_emitens || 0 }}</h3>
              <p class="text-[11px] text-slate-500 mt-0.5">Ada Data Tapi &lt; 18 Kuartal</p>
            </div>
          </div>

          <div class="bg-[#121614] border border-slate-800 rounded-xl p-5 shadow-sm flex items-center gap-4">
            <div class="p-3 bg-red-500/10 rounded-lg text-red-500">
              <XCircle class="w-6 h-6" />
            </div>
            <div>
              <p class="text-xs text-slate-400 font-medium uppercase tracking-wider">🔴 Belum Ada Data (0 Q)</p>
              <h3 class="text-2xl font-bold text-red-400 mt-0.5 font-mono">{{ db_audit_data?.stats?.empty_emitens || 0 }}</h3>
              <p class="text-[11px] text-slate-500 mt-0.5">0 Data Lap. Keuangan Ter-load</p>
            </div>
          </div>

          <div class="bg-[#121614] border border-slate-800 rounded-xl p-5 shadow-sm flex items-center gap-4">
            <div class="p-3 bg-cyan-500/10 rounded-lg text-cyan-400">
              <Database class="w-6 h-6" />
            </div>
            <div>
              <p class="text-xs text-slate-400 font-medium uppercase tracking-wider">Total Rekaman Database</p>
              <h3 class="text-2xl font-bold text-white mt-0.5 font-mono">{{ (db_audit_data?.stats?.total_db_records || 0).toLocaleString('id-ID') }}</h3>
              <p class="text-[11px] text-slate-500 mt-0.5">Dari {{ db_audit_data?.stats?.total_emitens || 0 }} Emiten Master</p>
            </div>
          </div>
        </div>

        <!-- Filter & Search Bar -->
        <div class="bg-[#121614] border border-slate-800 rounded-xl p-4 flex flex-col md:flex-row md:items-center justify-between gap-4">
          <div class="flex flex-col sm:flex-row items-center gap-3 flex-1">
            <div class="relative w-full sm:w-64">
              <Search class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-slate-500" />
              <input
                v-model="search"
                type="text"
                placeholder="Cari Kode / Nama Emiten..."
                class="w-full bg-[#18221f] border border-slate-700 text-slate-200 text-xs rounded-lg pl-9 pr-3 py-2 focus:outline-none focus:border-emerald-500"
                @keyup.enter="applyFilter"
              />
            </div>

            <select
              v-model="auditStatusFilter"
              @change="applyFilter"
              class="w-full sm:w-56 bg-[#18221f] border border-slate-700 text-slate-200 text-xs rounded-lg px-3 py-2 focus:outline-none focus:border-emerald-500"
            >
              <option value="all">Semua Status Audit Baseline</option>
              <option value="complete">🟢 Lengkap (18/18 Q1 2022 - Q2 2026)</option>
              <option value="incomplete">🟡 Belum Lengkap (1–17 Kuartal)</option>
              <option value="empty">🔴 Belum Ada Data (0 Kuartal)</option>
            </select>

            <select
              v-model="sectorFilter"
              @change="applyFilter"
              class="w-full sm:w-48 bg-[#18221f] border border-slate-700 text-slate-200 text-xs rounded-lg px-3 py-2 focus:outline-none focus:border-emerald-500"
            >
              <option value="all">Semua Sektor</option>
              <option v-for="sec in sectors_data?.sector_list || []" :key="sec" :value="sec">{{ sec }}</option>
            </select>
          </div>

          <div class="flex items-center gap-2">
            <button
              @click="applyFilter"
              class="px-4 py-2 bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-semibold rounded-lg flex items-center gap-1.5 transition-colors cursor-pointer"
            >
              <Filter class="w-3.5 h-3.5" /> Filter
            </button>
            <button
              @click="resetFilter"
              class="px-3 py-2 bg-slate-800 hover:bg-slate-700 text-slate-300 text-xs font-medium rounded-lg flex items-center gap-1 transition-colors cursor-pointer"
            >
              <RefreshCw class="w-3.5 h-3.5" /> Reset
            </button>
            <a
              href="/admin/financial-ratios/export-missing"
              target="_blank"
              class="px-3.5 py-2 bg-emerald-950/80 border border-emerald-700/60 hover:bg-emerald-900 text-emerald-300 text-xs font-semibold rounded-lg flex items-center gap-1.5 transition-colors cursor-pointer"
              title="Download rekap Excel semua emiten dan kuartal yang belum diunggah"
            >
              <Download class="w-3.5 h-3.5" /> Download Rekap Missing (Excel)
            </a>
          </div>
        </div>

        <!-- Table Audit Emiten DB -->
        <div class="bg-[#121614] border border-slate-800 rounded-xl overflow-hidden shadow-sm">
          <div class="overflow-x-auto">
            <table class="w-full text-left text-xs text-slate-300">
              <thead class="bg-[#18221f] text-slate-400 uppercase font-semibold border-b border-slate-800">
                <tr>
                  <th class="px-4 py-3">Emiten</th>
                  <th class="px-4 py-3">Sektor</th>
                  <th class="px-4 py-3 text-center">Status Kelengkapan</th>
                  <th class="px-4 py-3 text-center">Terisi (Baseline)</th>
                  <th class="px-4 py-3 text-center">Total Rekaman DB</th>
                  <th class="px-4 py-3">Periode Belum Ada (Missing)</th>
                  <th class="px-4 py-3 text-right">Aksi Audit</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-slate-800/60 font-sans">
                <tr v-if="!db_audit_data?.emitens?.data || db_audit_data.emitens.data.length === 0">
                  <td colspan="7" class="px-4 py-8 text-center text-slate-500 italic">
                    Tidak ada data emiten audit yang sesuai dengan filter.
                  </td>
                </tr>
                <tr
                  v-for="item in db_audit_data?.emitens?.data || []"
                  :key="item.code"
                  class="hover:bg-slate-800/30 transition-colors"
                >
                  <td class="px-4 py-3">
                    <div class="flex items-center gap-2.5">
                      <img
                        v-if="item.logo_url"
                        :src="item.logo_url"
                        :alt="item.code"
                        class="w-7 h-7 rounded object-contain bg-white/5 p-0.5"
                        @error="item.logo_url = null"
                      />
                      <div v-else class="w-7 h-7 rounded bg-slate-800 flex items-center justify-center text-[10px] text-slate-400 font-bold font-mono">
                        {{ item.code?.slice(0, 2) }}
                      </div>
                      <div>
                        <span class="font-mono font-bold text-emerald-400 text-sm block">{{ item.code }}</span>
                        <span class="text-[11px] text-slate-400 max-w-[180px] truncate block" :title="item.name">{{ item.name }}</span>
                      </div>
                    </div>
                  </td>
                  <td class="px-4 py-3 text-slate-300 text-xs">
                    <span>{{ item.sector || '-' }}</span>
                    <span class="block text-[10px] text-slate-500 truncate max-w-[150px]">{{ item.sub_industry }}</span>
                  </td>
                  <td class="px-4 py-3 text-center">
                    <span
                      v-if="item.status === 'complete'"
                      class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[11px] font-semibold bg-emerald-950/80 text-emerald-400 border border-emerald-800/60"
                    >
                      🟢 Lengkap (18/18)
                    </span>
                    <span
                      v-else-if="item.status === 'incomplete'"
                      class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[11px] font-semibold bg-amber-950/80 text-amber-400 border border-amber-800/60"
                    >
                      🟡 Belum Lengkap ({{ item.found_count }}/18)
                    </span>
                    <span
                      v-else
                      class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[11px] font-semibold bg-rose-950/80 text-rose-400 border border-rose-800/60"
                    >
                      🔴 Belum Ada Data (0/18)
                    </span>
                  </td>
                  <td class="px-4 py-3 text-center font-mono text-xs font-bold text-white">
                    {{ item.found_count }} / 18 Q
                  </td>
                  <td class="px-4 py-3 text-center font-mono text-xs text-slate-400">
                    {{ item.total_db_records }} Lap.
                  </td>
                  <td class="px-4 py-3 max-w-[220px]">
                    <span v-if="item.missing_periods?.length === 0" class="text-xs text-emerald-400 font-medium">✓ Lengkap</span>
                    <span v-else class="text-[11px] font-mono text-amber-300/80 line-clamp-2" :title="item.missing_periods.join(', ')">
                      {{ item.missing_periods.join(', ') }}
                    </span>
                  </td>
                  <td class="px-4 py-3 text-right">
                    <div class="flex items-center justify-end gap-1.5">
                      <button
                        @click="openAuditModal(item)"
                        class="px-2.5 py-1 bg-emerald-950/40 hover:bg-emerald-900/60 text-emerald-300 border border-emerald-800/50 rounded text-xs flex items-center gap-1 transition-colors cursor-pointer"
                        title="Buka rincian 18 kuartal baseline"
                      >
                        <Eye class="w-3.5 h-3.5" /> Detail Audit
                      </button>
                      <button
                        @click="openDetailModal(item.code)"
                        class="px-2 py-1 bg-slate-800 hover:bg-slate-700 text-slate-300 rounded text-xs flex items-center gap-1 transition-colors cursor-pointer"
                        title="Lihat isi tabel database & log"
                      >
                        <FileText class="w-3.5 h-3.5" /> DB View
                      </button>
                      <a
                        :href="`/desk-brief/terminal?symbol=${item.code}`"
                        target="_blank"
                        class="px-2 py-1 bg-cyan-950/50 hover:bg-cyan-900/70 text-cyan-300 border border-cyan-800/60 rounded text-xs flex items-center gap-1 transition-colors cursor-pointer"
                        title="Buka Avenir Terminal emiten di Tab Baru"
                      >
                        <ExternalLink class="w-3.5 h-3.5" /> Terminal
                      </a>
                    </div>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>

          <!-- Pagination DB Audit -->
          <div v-if="db_audit_data?.emitens?.links" class="p-4 border-t border-slate-800 flex items-center justify-between">
            <span class="text-xs text-slate-400">
              Menampilkan {{ db_audit_data.emitens.from || 0 }} - {{ db_audit_data.emitens.to || 0 }} dari {{ db_audit_data.emitens.total || 0 }} emiten
            </span>
            <div class="flex gap-1">
              <Link
                v-for="(link, i) in db_audit_data.emitens.links"
                :key="i"
                :href="link.url || '#'"
                v-html="link.label"
                :class="[
                  'px-3 py-1 text-xs rounded transition-colors',
                  link.active
                    ? 'bg-emerald-600 text-white font-bold'
                    : link.url
                    ? 'bg-slate-800 text-slate-300 hover:bg-slate-700'
                    : 'bg-slate-900 text-slate-600 cursor-not-allowed'
                ]"
                preserve-scroll
                preserve-state
              />
            </div>
          </div>
        </div>
      </template>

      <!-- =================================================== -->
      <!-- TAB 3: DATA EMITEN SECTORS API                     -->
      <!-- =================================================== -->
      <template v-else-if="activeTab === 'sectors'">
        <!-- Stats Grid Sectors -->
        <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
          <div class="bg-[#121614] border border-slate-800 rounded-xl p-5 shadow-sm flex items-center gap-4">
            <div class="p-3 bg-blue-500/10 rounded-lg text-blue-500">
              <Database class="w-6 h-6" />
            </div>
            <div>
              <p class="text-xs text-slate-400 font-medium">Total Master Emiten</p>
              <h3 class="text-xl font-bold text-white mt-0.5 font-mono">{{ sectors_data?.stats?.total_stocks || 0 }}</h3>
            </div>
          </div>

          <div class="bg-[#121614] border border-slate-800 rounded-xl p-5 shadow-sm flex items-center gap-4">
            <div class="p-3 bg-emerald-500/10 rounded-lg text-emerald-500">
              <CheckCircle2 class="w-6 h-6" />
            </div>
            <div>
              <p class="text-xs text-slate-400 font-medium">Data Keuangan Ter-sync</p>
              <h3 class="text-xl font-bold text-emerald-400 mt-0.5 font-mono">{{ sectors_data?.stats?.synced_stocks || 0 }}</h3>
            </div>
          </div>

          <div class="bg-[#121614] border border-slate-800 rounded-xl p-5 shadow-sm flex items-center gap-4">
            <div class="p-3 bg-amber-500/10 rounded-lg text-amber-500">
              <XCircle class="w-6 h-6" />
            </div>
            <div>
              <p class="text-xs text-slate-400 font-medium">Emiten Belum Di-sync</p>
              <h3 class="text-xl font-bold text-amber-400 mt-0.5 font-mono">{{ sectors_data?.stats?.unsynced_stocks || 0 }}</h3>
            </div>
          </div>

          <div class="bg-[#121614] border border-slate-800 rounded-xl p-5 shadow-sm flex items-center gap-4">
            <div class="p-3 bg-purple-500/10 rounded-lg text-purple-500">
              <Zap class="w-6 h-6" />
            </div>
            <div>
              <p class="text-xs text-slate-400 font-medium">Akumulasi Credit Token</p>
              <h3 class="text-xl font-bold text-purple-400 mt-0.5 font-mono">{{ sectors_data?.stats?.total_credits?.toLocaleString('id-ID') || 0 }}</h3>
            </div>
          </div>
        </div>

        <!-- Sync Control Panel -->
        <div class="bg-[#121614] border border-slate-800 rounded-xl p-6 shadow-sm flex flex-col md:flex-row items-center justify-between gap-4">
          <div class="space-y-1">
            <h3 class="text-sm font-bold text-white flex items-center gap-2">
              <Zap class="w-4 h-4 text-emerald-500" />
              Penarikan Data Keuangan dari Sectors API
            </h3>
            <p class="text-xs text-slate-400">
              Tarik laporan keuangan (Annual 5 Tahun + Quarterly 20 Kuartal) per-emiten secara otomatis.
            </p>
          </div>

          <!-- Hidden: Sectors API Sync (Data 100% 1-Direction from Excel Upload)
          <div v-if="false" class="flex flex-col sm:flex-row items-center gap-3 w-full md:w-auto">
            <div class="flex items-center gap-2 w-full sm:w-auto">
              <input
                v-model="singleTickerInput"
                @keyup.enter="triggerSingleSync()"
                type="text"
                placeholder="KODE TICKER (MISAL: BBCA)"
                class="bg-[#18221f] border border-slate-700 text-slate-200 text-xs uppercase font-mono rounded-lg px-3 py-2 w-full sm:w-48 focus:outline-none focus:border-emerald-500"
              />
              <button
                @click="triggerSingleSync()"
                class="px-4 py-2 bg-emerald-600 hover:bg-emerald-500 text-white font-medium text-xs rounded-lg transition-colors shadow-sm whitespace-nowrap cursor-pointer"
              >
                Sync Single
              </button>
            </div>
            <div class="h-6 w-px bg-slate-800 hidden sm:block"></div>
            <button
              @click="triggerBatchSyncMissing()"
              class="w-full sm:w-auto px-4 py-2 bg-slate-800 hover:bg-slate-700 text-emerald-400 border border-emerald-500/30 font-medium text-xs rounded-lg transition-colors flex items-center justify-center gap-2 cursor-pointer"
            >
              <Zap class="w-3.5 h-3.5" />
              Batch Sync (50 Missing Emiten)
            </button>
          </div>
          -->
        </div>

        <!-- Table Data Emiten Sectors -->
        <div class="bg-[#121614] border border-slate-800 rounded-xl overflow-hidden shadow-sm">
          <!-- Filter Bar -->
          <div class="p-4 border-b border-slate-800 flex flex-col md:flex-row md:items-center justify-between gap-3">
            <h3 class="text-sm font-bold text-white flex items-center gap-2">
              <Layers class="w-4 h-4 text-emerald-500" />
              Daftar Emiten &amp; Status Laporan Keuangan
            </h3>

            <div class="flex items-center gap-2 flex-wrap">
              <div class="relative">
                <Search class="w-4 h-4 text-slate-500 absolute left-3 top-2.5" />
                <input
                  v-model="search"
                  @keyup.enter="applyFilter"
                  type="text"
                  placeholder="Cari kode / nama emiten..."
                  class="bg-[#18221f] border border-slate-700 text-slate-200 text-xs rounded-lg pl-9 pr-3 py-2 w-48 focus:outline-none focus:border-emerald-500"
                />
              </div>

              <!-- Filter Sector -->
              <select
                v-model="sectorFilter"
                @change="applyFilter"
                class="bg-[#18221f] border border-slate-700 text-slate-200 text-xs rounded-lg px-3 py-2 focus:outline-none focus:border-emerald-500"
              >
                <option value="all">Semua Sektor</option>
                <option v-for="sec in sectors_data?.sector_list" :key="sec" :value="sec">{{ sec }}</option>
              </select>

              <!-- Filter Sync Status -->
              <select
                v-model="syncStatusFilter"
                @change="applyFilter"
                class="bg-[#18221f] border border-slate-700 text-slate-200 text-xs rounded-lg px-3 py-2 focus:outline-none focus:border-emerald-500"
              >
                <option value="all">Semua Status Sync</option>
                <option value="synced">Sudah Ter-sync (Ada Data)</option>
                <option value="unsynced">Belum Ter-sync (0 Data)</option>
              </select>

              <button
                @click="resetFilter"
                class="p-2 bg-slate-800 hover:bg-slate-700 text-slate-300 rounded-lg text-xs transition-colors cursor-pointer"
                title="Reset Filter"
              >
                <RefreshCw class="w-3.5 h-3.5" />
              </button>
            </div>
          </div>

          <!-- Table -->
          <div class="overflow-x-auto">
            <table class="w-full text-left text-xs text-slate-300">
              <thead class="bg-[#18221f] text-slate-400 uppercase tracking-wider font-semibold border-b border-slate-800">
                <tr>
                  <th class="px-4 py-3">Emiten</th>
                  <th class="px-4 py-3">Sektor &amp; Sub-Industri</th>
                  <th class="px-4 py-3 text-center">Status Sync</th>
                  <th class="px-4 py-3 text-right">EPS &amp; BVPS</th>
                  <th class="px-4 py-3">Sync Terakhir</th>
                  <th class="px-4 py-3 text-right">Aksi</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-slate-800/60">
                <tr v-if="!sectors_data?.emitens?.data || sectors_data.emitens.data.length === 0">
                  <td colspan="6" class="px-4 py-8 text-center text-slate-500">
                    Tidak ada data emiten yang cocok dengan filter.
                  </td>
                </tr>
                <tr v-for="item in sectors_data?.emitens?.data" :key="item.code" class="hover:bg-slate-800/20 transition-colors">
                  <td class="px-4 py-3 font-medium text-white">
                    <div class="flex items-center gap-2.5">
                      <div class="w-7 h-7 rounded-full bg-slate-800 border border-slate-700 flex items-center justify-center text-xxs font-bold text-emerald-400 overflow-hidden shrink-0">
                        <img v-if="item.logo_url" :src="item.logo_url" :alt="item.code" class="w-full h-full object-cover" />
                        <span v-else>{{ item.code?.substring(0, 2) }}</span>
                      </div>
                      <div>
                        <div class="font-bold text-white font-mono flex items-center gap-1.5">
                          {{ item.code }}
                        </div>
                        <div class="text-xxs text-slate-400 truncate max-w-[200px]">{{ item.name || '-' }}</div>
                      </div>
                    </div>
                  </td>

                  <td class="px-4 py-3 text-slate-300">
                    <div>{{ item.sector || 'General' }}</div>
                    <div class="text-xxs text-slate-500">{{ item.sub_industry || '-' }}</div>
                  </td>

                  <td class="px-4 py-3 text-center">
                    <div class="flex items-center justify-center gap-1.5">
                      <span v-if="item.annual_count > 0 || item.quarterly_count > 0" class="inline-flex items-center gap-1 px-2 py-0.5 text-xxs font-semibold rounded-full bg-emerald-500/10 text-emerald-400 border border-emerald-500/20">
                        <CheckCircle2 class="w-3 h-3" />
                        Ter-sync
                      </span>
                      <span v-else class="inline-flex items-center gap-1 px-2 py-0.5 text-xxs font-semibold rounded-full bg-slate-800 text-slate-400 border border-slate-700">
                        Belum sync
                      </span>
                    </div>
                    <div class="text-xxs text-slate-500 mt-1 font-mono">
                      {{ item.annual_count || 0 }} Annual / {{ item.quarterly_count || 0 }} Quarterly
                    </div>
                  </td>

                  <td class="px-4 py-3 text-right font-mono">
                    <div class="text-emerald-400 font-medium">EPS: {{ item.eps !== null ? Number(item.eps).toFixed(2) : '-' }}</div>
                    <div class="text-slate-400 text-xxs">BVPS: {{ item.book_value !== null ? Number(item.book_value).toFixed(2) : '-' }}</div>
                  </td>

                  <td class="px-4 py-3 text-slate-400 text-xxs whitespace-nowrap">
                    {{ formatDate(item.last_synced_at || item.updated_at) }}
                  </td>

                  <td class="px-4 py-3 text-right">
                    <div class="flex items-center justify-end gap-1.5">
                      <!-- Hidden: Zap Sync Single Emiten
                      <button
                        @click="triggerSingleSync(item.code)"
                        class="p-1.5 text-emerald-400 hover:bg-emerald-500/10 rounded transition-colors cursor-pointer"
                        title="Sync Emiten Ini"
                      >
                        <Zap class="w-4 h-4" />
                      </button>
                      -->

                      <button
                        @click="openDetailModal(item.code)"
                        class="p-1.5 text-slate-400 hover:text-white hover:bg-slate-800 rounded transition-colors cursor-pointer"
                        title="Lihat Detail Laporan Keuangan"
                      >
                        <Eye class="w-4 h-4" />
                      </button>

                      <a
                        :href="`/desk-brief/terminal?symbol=${item.code}`"
                        target="_blank"
                        class="p-1.5 text-cyan-400 hover:bg-cyan-500/10 rounded transition-colors cursor-pointer"
                        title="Buka Avenir Terminal di Tab Baru"
                      >
                        <ExternalLink class="w-4 h-4" />
                      </a>
                    </div>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </template>

      <!-- =================================================== -->
      <!-- MODAL DETAIL DATA EMITEN SECTORS                   -->
      <!-- =================================================== -->
      <div v-if="isDetailModalOpen" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/80 backdrop-blur-xs">
        <div class="bg-[#121614] border border-slate-800 rounded-2xl w-full max-w-4xl max-h-[90vh] flex flex-col overflow-hidden shadow-2xl">
          <!-- Modal Header -->
          <div class="p-5 border-b border-slate-800 flex items-center justify-between bg-[#18221f]">
            <div class="flex items-center gap-3" v-if="selectedDetailData?.stock">
              <div class="w-10 h-10 rounded-xl bg-slate-800 border border-slate-700 flex items-center justify-center text-sm font-bold text-emerald-400 overflow-hidden shrink-0">
                <img v-if="selectedDetailData.stock.logo_url" :src="selectedDetailData.stock.logo_url" :alt="selectedDetailData.stock.code" class="w-full h-full object-cover" />
                <span v-else>{{ selectedDetailData.stock.code?.substring(0, 2) }}</span>
              </div>
              <div>
                <h3 class="text-base font-bold text-white font-mono flex items-center gap-2">
                  {{ selectedDetailData.stock.code }}
                  <span class="text-xs font-normal text-slate-400 font-sans">- {{ selectedDetailData.stock.name }}</span>
                </h3>
                <p class="text-xs text-slate-400 mt-0.5">
                  Sektor: <span class="text-emerald-400">{{ selectedDetailData.stock.sector }}</span> | Sub-Industri: {{ selectedDetailData.stock.sub_industry }}
                </p>
              </div>
            </div>
            <div v-else class="text-white font-bold">Memuat Detail Emiten...</div>

            <div class="flex items-center gap-2">
              <button @click="closeDetailModal" class="p-2 text-slate-400 hover:text-white rounded-lg hover:bg-slate-800 transition-colors cursor-pointer">
                <X class="w-5 h-5" />
              </button>
            </div>
          </div>

          <!-- Modal Nav Sub-Tabs -->
          <div class="flex border-b border-slate-800 px-5 bg-[#141b18]">
            <button
              @click="modalSubTab = 'annual'"
              :class="['px-4 py-2.5 text-xs font-semibold border-b-2 transition-all cursor-pointer', modalSubTab === 'annual' ? 'border-emerald-500 text-emerald-400' : 'border-transparent text-slate-400 hover:text-slate-200']"
            >
              Laporan Keuangan Annual (FY 5 Tahun) ({{ selectedDetailData?.annual_financials?.length || 0 }})
            </button>
            <button
              @click="modalSubTab = 'quarterly'"
              :class="['px-4 py-2.5 text-xs font-semibold border-b-2 transition-all cursor-pointer', modalSubTab === 'quarterly' ? 'border-emerald-500 text-emerald-400' : 'border-transparent text-slate-400 hover:text-slate-200']"
            >
              Laporan Keuangan Kuartalan ({{ selectedDetailData?.quarterly_financials?.length || 0 }})
            </button>
            <button
              @click="modalSubTab = 'logs'"
              :class="['px-4 py-2.5 text-xs font-semibold border-b-2 transition-all cursor-pointer', modalSubTab === 'logs' ? 'border-emerald-500 text-emerald-400' : 'border-transparent text-slate-400 hover:text-slate-200']"
            >
              Log Penarikan API ({{ selectedDetailData?.logs?.length || 0 }})
            </button>
          </div>

          <!-- Modal Body Content -->
          <div class="p-5 overflow-y-auto flex-1 space-y-4">
            <div v-if="detailLoading" class="p-12 text-center text-slate-400">
              <RefreshCw class="w-8 h-8 animate-spin mx-auto text-emerald-500 mb-2" />
              Memuat data laporan keuangan dari database...
            </div>

            <template v-else-if="selectedDetailData">
              <!-- Info Data Keuangan Alert Banner -->
              <div class="p-3.5 bg-emerald-950/40 border border-emerald-500/30 rounded-xl text-xs text-slate-300 flex items-start gap-3 shadow-inner">
                <Info class="w-4 h-4 text-emerald-400 shrink-0 mt-0.5" />
                <div class="space-y-0.5">
                  <p class="font-bold text-emerald-400 flex items-center gap-1.5">
                    Catatan Kelengkapan Data & Kuartal Pre-IPO
                  </p>
                  <p class="text-slate-400 text-[11px] leading-relaxed">
                    Nilai <code class="text-emerald-400 font-bold bg-slate-900 border border-slate-800 px-1.5 py-0.5 rounded">-</code> menandakan kuartal historis yang <strong>belum dirilis / sebelum IPO</strong> (misal emiten baru melantai di BEI belum rilis laporan kuartal pre-IPO) atau indikator spesifik yang tidak dipublikasikan Bursa/API. Anda dapat melengkapi baris & kolom ini kapan saja melalui menu <strong>Upload Rasio Keuangan (Excel)</strong>.
                  </p>
                </div>
              </div>

              <!-- Sub Tab: Annual -->
              <div v-if="modalSubTab === 'annual'">
                <div class="overflow-x-auto border border-slate-800 rounded-xl">
                  <table class="w-full text-left text-xs text-slate-300 whitespace-nowrap">
                    <thead class="bg-[#18221f] text-slate-400 uppercase font-semibold">
                      <tr>
                        <th class="px-4 py-2.5 sticky left-0 bg-[#18221f]">Tahun</th>
                        <th class="px-4 py-2.5 text-right">Revenue</th>
                        <th class="px-4 py-2.5 text-right">Gross Profit</th>
                        <th class="px-4 py-2.5 text-right">Operating PnL</th>
                        <th class="px-4 py-2.5 text-right bg-emerald-950/60 text-emerald-400 font-bold border-b border-emerald-500/30">EBITDA</th>
                        <th class="px-4 py-2.5 text-right bg-cyan-950/60 text-cyan-400 font-bold border-b border-cyan-500/30">Depresiasi (D&A)</th>
                        <th class="px-4 py-2.5 text-right">Laba Sblm Pajak</th>
                        <th class="px-4 py-2.5 text-right">Net Profit</th>
                        <th class="px-4 py-2.5 text-right">Laba Induk</th>
                        <th class="px-4 py-2.5 text-right">EPS</th>
                        <th class="px-4 py-2.5 text-right">Total Assets</th>
                        <th class="px-4 py-2.5 text-right">Kas & Setara Kas</th>
                        <th class="px-4 py-2.5 text-right">Persediaan</th>
                        <th class="px-4 py-2.5 text-right">Total Liabilitas</th>
                        <th class="px-4 py-2.5 text-right">Utang Bunga</th>
                        <th class="px-4 py-2.5 text-right">Total Equity</th>
                        <th class="px-4 py-2.5 text-right">BVPS</th>
                        <th class="px-4 py-2.5 text-right">CFO (Operasi)</th>
                        <th class="px-4 py-2.5 text-right">CFI (Investasi)</th>
                        <th class="px-4 py-2.5 text-right">CFF (Pendanaan)</th>
                        <th class="px-4 py-2.5 text-right">Capex</th>
                        <th class="px-4 py-2.5 text-right">Free Cash Flow</th>
                        <th class="px-4 py-2.5 text-right">Lembar Saham</th>
                      </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800 font-mono">
                      <tr v-if="!selectedDetailData.annual_financials || selectedDetailData.annual_financials.length === 0">
                        <td colspan="23" class="px-4 py-6 text-center text-slate-500 font-sans">Belum ada data laporan keuangan annual untuk emiten ini.</td>
                      </tr>
                      <tr v-for="row in selectedDetailData.annual_financials" :key="row.id" class="hover:bg-slate-800/30">
                        <td class="px-4 py-2.5 font-bold text-emerald-400 sticky left-0 bg-[#121614]">{{ row.year }} (FY)</td>
                        <td class="px-4 py-2.5 text-right">{{ formatCurrency(row.revenue) }}</td>
                        <td class="px-4 py-2.5 text-right">{{ formatCurrency(row.gross_profit) }}</td>
                        <td class="px-4 py-2.5 text-right">{{ formatCurrency(row.operating_profit) }}</td>
                        <td class="px-4 py-2.5 text-right font-bold bg-emerald-950/20" :class="row.ebitda !== null && Number(row.ebitda) !== 0 ? 'text-emerald-400' : 'text-amber-400/80'">
                          <span v-if="row.ebitda !== null && Number(row.ebitda) !== 0">{{ formatCurrency(row.ebitda) }}</span>
                          <span v-else class="text-xxs px-1.5 py-0.5 rounded bg-amber-500/10 text-amber-400 border border-amber-500/30">Belum Terisi</span>
                        </td>
                        <td class="px-4 py-2.5 text-right font-bold bg-cyan-950/20" :class="row.depreciation !== null && Number(row.depreciation) !== 0 ? 'text-cyan-400' : 'text-amber-400/80'">
                          <span v-if="row.depreciation !== null && Number(row.depreciation) !== 0">{{ formatCurrency(row.depreciation) }}</span>
                          <span v-else class="text-xxs px-1.5 py-0.5 rounded bg-amber-500/10 text-amber-400 border border-amber-500/30">Belum Terisi</span>
                        </td>
                        <td class="px-4 py-2.5 text-right">{{ formatCurrency(row.profit_before_tax) }}</td>
                        <td class="px-4 py-2.5 text-right font-bold text-emerald-400">{{ formatCurrency(row.net_profit) }}</td>
                        <td class="px-4 py-2.5 text-right">{{ formatCurrency(row.net_profit_parent) }}</td>
                        <td class="px-4 py-2.5 text-right font-bold text-white">{{ row.eps ? Number(row.eps).toFixed(2) : '-' }}</td>
                        <td class="px-4 py-2.5 text-right">{{ formatCurrency(row.total_assets) }}</td>
                        <td class="px-4 py-2.5 text-right">{{ formatCurrency(row.cash_and_equivalents) }}</td>
                        <td class="px-4 py-2.5 text-right">{{ formatCurrency(row.inventory) }}</td>
                        <td class="px-4 py-2.5 text-right">{{ formatCurrency(row.total_liabilities) }}</td>
                        <td class="px-4 py-2.5 text-right">{{ formatCurrency(row.interest_bearing_debt) }}</td>
                        <td class="px-4 py-2.5 text-right">{{ formatCurrency(row.total_equity) }}</td>
                        <td class="px-4 py-2.5 text-right">{{ row.bvps ? Number(row.bvps).toFixed(2) : '-' }}</td>
                        <td class="px-4 py-2.5 text-right">{{ formatCurrency(row.operating_cash_flow) }}</td>
                        <td class="px-4 py-2.5 text-right">{{ formatCurrency(row.investing_cash_flow) }}</td>
                        <td class="px-4 py-2.5 text-right">{{ formatCurrency(row.financing_cash_flow) }}</td>
                        <td class="px-4 py-2.5 text-right">{{ formatCurrency(row.capex) }}</td>
                        <td class="px-4 py-2.5 text-right">{{ formatCurrency(row.free_cash_flow) }}</td>
                        <td class="px-4 py-2.5 text-right text-slate-400">{{ row.shares_outstanding ? Number(row.shares_outstanding).toLocaleString('id-ID') : '-' }}</td>
                      </tr>
                    </tbody>
                  </table>
                </div>
              </div>

              <!-- Sub Tab: Quarterly -->
              <div v-else-if="modalSubTab === 'quarterly'">
                <div class="overflow-x-auto border border-slate-800 rounded-xl">
                  <table class="w-full text-left text-xs text-slate-300 whitespace-nowrap">
                    <thead class="bg-[#18221f] text-slate-400 uppercase font-semibold">
                      <tr>
                        <th class="px-4 py-2.5 sticky left-0 bg-[#18221f]">Kuartal</th>
                        <th class="px-4 py-2.5 text-right">Revenue</th>
                        <th class="px-4 py-2.5 text-right">Gross Profit</th>
                        <th class="px-4 py-2.5 text-right">Operating PnL</th>
                        <th class="px-4 py-2.5 text-right bg-emerald-950/60 text-emerald-400 font-bold border-b border-emerald-500/30">EBITDA</th>
                        <th class="px-4 py-2.5 text-right bg-cyan-950/60 text-cyan-400 font-bold border-b border-cyan-500/30">Depresiasi (D&A)</th>
                        <th class="px-4 py-2.5 text-right">Laba Sblm Pajak</th>
                        <th class="px-4 py-2.5 text-right">Net Profit</th>
                        <th class="px-4 py-2.5 text-right">Laba Induk</th>
                        <th class="px-4 py-2.5 text-right">EPS</th>
                        <th class="px-4 py-2.5 text-right">Total Assets</th>
                        <th class="px-4 py-2.5 text-right">Kas & Setara Kas</th>
                        <th class="px-4 py-2.5 text-right">Persediaan</th>
                        <th class="px-4 py-2.5 text-right">Total Liabilitas</th>
                        <th class="px-4 py-2.5 text-right">Utang Bunga</th>
                        <th class="px-4 py-2.5 text-right">Total Equity</th>
                        <th class="px-4 py-2.5 text-right">BVPS</th>
                        <th class="px-4 py-2.5 text-right">CFO (Operasi)</th>
                        <th class="px-4 py-2.5 text-right">CFI (Investasi)</th>
                        <th class="px-4 py-2.5 text-right">CFF (Pendanaan)</th>
                        <th class="px-4 py-2.5 text-right">Capex</th>
                        <th class="px-4 py-2.5 text-right">Free Cash Flow</th>
                        <th class="px-4 py-2.5 text-right">Lembar Saham</th>
                      </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800 font-mono">
                      <tr v-if="!selectedDetailData.quarterly_financials || selectedDetailData.quarterly_financials.length === 0">
                        <td colspan="23" class="px-4 py-6 text-center text-slate-500 font-sans">Belum ada data laporan keuangan kuartalan untuk emiten ini.</td>
                      </tr>
                      <tr v-for="row in selectedDetailData.quarterly_financials" :key="row.id" class="hover:bg-slate-800/30">
                        <td class="px-4 py-2.5 font-bold text-emerald-400 sticky left-0 bg-[#121614]">{{ row.year }} {{ row.period || row.quarter }}</td>
                        <td class="px-4 py-2.5 text-right">{{ formatCurrency(row.revenue) }}</td>
                        <td class="px-4 py-2.5 text-right">{{ formatCurrency(row.gross_profit) }}</td>
                        <td class="px-4 py-2.5 text-right">{{ formatCurrency(row.operating_profit) }}</td>
                        <td class="px-4 py-2.5 text-right font-bold bg-emerald-950/20" :class="row.ebitda !== null && Number(row.ebitda) !== 0 ? 'text-emerald-400' : 'text-amber-400/80'">
                          <span v-if="row.ebitda !== null && Number(row.ebitda) !== 0">{{ formatCurrency(row.ebitda) }}</span>
                          <span v-else class="text-xxs px-1.5 py-0.5 rounded bg-amber-500/10 text-amber-400 border border-amber-500/30">Belum Terisi</span>
                        </td>
                        <td class="px-4 py-2.5 text-right font-bold bg-cyan-950/20" :class="row.depreciation !== null && Number(row.depreciation) !== 0 ? 'text-cyan-400' : 'text-amber-400/80'">
                          <span v-if="row.depreciation !== null && Number(row.depreciation) !== 0">{{ formatCurrency(row.depreciation) }}</span>
                          <span v-else class="text-xxs px-1.5 py-0.5 rounded bg-amber-500/10 text-amber-400 border border-amber-500/30">Belum Terisi</span>
                        </td>
                        <td class="px-4 py-2.5 text-right">{{ formatCurrency(row.profit_before_tax) }}</td>
                        <td class="px-4 py-2.5 text-right font-bold text-emerald-400">{{ formatCurrency(row.net_profit) }}</td>
                        <td class="px-4 py-2.5 text-right">{{ formatCurrency(row.net_profit_parent) }}</td>
                        <td class="px-4 py-2.5 text-right font-bold text-white">{{ row.eps ? Number(row.eps).toFixed(2) : '-' }}</td>
                        <td class="px-4 py-2.5 text-right">{{ formatCurrency(row.total_assets) }}</td>
                        <td class="px-4 py-2.5 text-right">{{ formatCurrency(row.cash_and_equivalents) }}</td>
                        <td class="px-4 py-2.5 text-right">{{ formatCurrency(row.inventory) }}</td>
                        <td class="px-4 py-2.5 text-right">{{ formatCurrency(row.total_liabilities) }}</td>
                        <td class="px-4 py-2.5 text-right">{{ formatCurrency(row.interest_bearing_debt) }}</td>
                        <td class="px-4 py-2.5 text-right">{{ formatCurrency(row.total_equity) }}</td>
                        <td class="px-4 py-2.5 text-right">{{ row.bvps ? Number(row.bvps).toFixed(2) : '-' }}</td>
                        <td class="px-4 py-2.5 text-right">{{ formatCurrency(row.operating_cash_flow) }}</td>
                        <td class="px-4 py-2.5 text-right">{{ formatCurrency(row.investing_cash_flow) }}</td>
                        <td class="px-4 py-2.5 text-right">{{ formatCurrency(row.financing_cash_flow) }}</td>
                        <td class="px-4 py-2.5 text-right">{{ formatCurrency(row.capex) }}</td>
                        <td class="px-4 py-2.5 text-right">{{ formatCurrency(row.free_cash_flow) }}</td>
                        <td class="px-4 py-2.5 text-right text-slate-400">{{ row.shares_outstanding ? Number(row.shares_outstanding).toLocaleString('id-ID') : '-' }}</td>
                      </tr>
                    </tbody>
                  </table>
                </div>
              </div>

              <!-- Sub Tab: Logs -->
              <div v-else-if="modalSubTab === 'logs'">
                <div class="overflow-x-auto border border-slate-800 rounded-xl">
                  <table class="w-full text-left text-xs text-slate-300">
                    <thead class="bg-[#18221f] text-slate-400 uppercase font-semibold">
                      <tr>
                        <th class="px-4 py-2.5">Provider API</th>
                        <th class="px-4 py-2.5">Endpoint / Symbol</th>
                        <th class="px-4 py-2.5 text-center">Status</th>
                        <th class="px-4 py-2.5 text-center">Credits</th>
                        <th class="px-4 py-2.5">Detail Catatan / Status Log</th>
                        <th class="px-4 py-2.5">Waktu Exec</th>
                      </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-800 font-mono">
                      <tr v-if="!selectedDetailData.logs || selectedDetailData.logs.length === 0">
                        <td colspan="6" class="px-4 py-6 text-center text-slate-500 font-sans">Belum ada log penarikan API untuk emiten ini.</td>
                      </tr>
                      <tr v-for="log in selectedDetailData.logs" :key="log.id" class="hover:bg-slate-800/30">
                        <td class="px-4 py-2.5 font-bold">
                          <span :class="['px-2 py-0.5 rounded text-[10px] uppercase font-mono tracking-wider', log.provider === 'sectors_app' ? 'bg-emerald-950 text-emerald-300 border border-emerald-800/60' : 'bg-cyan-950 text-cyan-300 border border-cyan-800/60']">
                            {{ log.provider || 'SECTORS_APP' }}
                          </span>
                        </td>
                        <td class="px-4 py-2.5 text-slate-200 font-mono max-w-[200px] truncate" :title="log.endpoint">{{ log.endpoint }}</td>
                        <td class="px-4 py-2.5 text-center">
                          <span :class="['px-2 py-0.5 rounded-full text-xxs font-semibold', log.status === 'success' ? 'bg-emerald-500/10 text-emerald-400' : log.status === 'warning' ? 'bg-amber-500/10 text-amber-400' : 'bg-red-500/10 text-red-400']">
                            {{ log.status }}
                          </span>
                        </td>
                        <td class="px-4 py-2.5 text-center font-bold text-purple-400">{{ log.credits_used || 0 }}</td>
                        <td class="px-4 py-2.5 font-sans text-xs text-slate-300">
                          {{ log.error_message || (log.status === 'success' ? 'Berhasil menarik data' : '-') }}
                        </td>
                        <td class="px-4 py-2.5 text-slate-400 font-sans text-xxs whitespace-nowrap">{{ formatDate(log.created_at || log.started_at) }}</td>
                      </tr>
                    </tbody>
                  </table>
                </div>
              </div>
            </template>
          </div>

          <!-- Modal Footer -->
          <div class="p-4 border-t border-slate-800 bg-[#18221f] flex items-center justify-between">
            <div class="text-xs text-slate-400">
              Ticker Symbol: <span class="font-mono text-emerald-400 font-bold">{{ selectedDetailData?.stock?.code || '-' }}</span>
            </div>
            <button @click="closeDetailModal" class="px-4 py-2 bg-slate-800 hover:bg-slate-700 text-white font-medium text-xs rounded-lg transition-colors cursor-pointer">
              Tutup Modal
            </button>
          </div>
        </div>
      </div>

    <!-- Audit Detail Modal (Q1 2022 - Q2 2026) -->
    <Teleport to="body">
      <div v-if="isAuditModalOpen" class="fixed inset-0 z-50 bg-black/80 backdrop-blur-sm flex items-center justify-center p-4" @click.self="isAuditModalOpen = false">
        <div class="bg-[#121614] border border-slate-800 rounded-xl max-w-2xl w-full p-6 space-y-4 shadow-2xl">
          <div class="flex items-center justify-between border-b border-slate-800 pb-3">
            <div class="flex items-center gap-2">
              <CheckCircle2 class="w-5 h-5 text-emerald-400" />
              <h3 class="text-base font-bold text-white">
                Rincian Audit Financials — <span class="font-mono text-emerald-400">{{ selectedAuditEmiten?.code }}</span> ({{ selectedAuditEmiten?.name }})
              </h3>
            </div>
            <button @click="isAuditModalOpen = false" class="text-slate-400 hover:text-white p-1">
              <X class="w-5 h-5" />
            </button>
          </div>

          <div class="space-y-4">
            <div class="p-3.5 bg-slate-900/80 border border-slate-800 rounded-lg text-xs space-y-1">
              <div class="flex justify-between items-center flex-wrap gap-1">
                <span class="text-slate-400">Sektor: <b class="text-white">{{ selectedAuditEmiten?.sector }}</b></span>
                <span class="text-slate-400">Status Baseline: 
                  <b :class="selectedAuditEmiten?.status === 'complete' ? 'text-emerald-400' : selectedAuditEmiten?.status === 'incomplete' ? 'text-amber-400' : 'text-rose-400'">
                    {{ selectedAuditEmiten?.status === 'complete' ? 'Lengkap (18/18)' : selectedAuditEmiten?.status === 'incomplete' ? `Belum Lengkap (${selectedAuditEmiten?.found_count}/18)` : 'Belum Ada Data (0/18)' }}
                  </b>
                </span>
              </div>
              <div class="text-slate-400 text-[11px]">
                Target Baseline: <span class="text-emerald-300 font-mono font-bold">18 Kuartal (Q1 2022 s/d Q2 2026)</span>. Emiten terisi {{ selectedAuditEmiten?.found_count }} kuartal.
              </div>
            </div>

            <!-- Missing list warning if incomplete -->
            <div v-if="selectedAuditEmiten?.missing_periods?.length" class="p-3 bg-amber-950/40 border border-amber-500/30 rounded-lg text-xs text-amber-300 space-y-1">
              <div class="font-bold text-amber-400 flex items-center gap-1.5">
                <AlertCircle class="w-4 h-4 shrink-0" />
                Periode Belum Ada di Database ({{ selectedAuditEmiten.missing_periods.length }} Kuartal):
              </div>
              <p class="font-mono text-[11px] text-amber-200/80 leading-relaxed">
                {{ selectedAuditEmiten.missing_periods.join(', ') }}
              </p>
            </div>

            <div v-else class="p-3 bg-emerald-950/40 border border-emerald-500/30 rounded-lg text-xs text-emerald-300">
              <span class="font-bold text-emerald-400">✓ Data Lengkap!</span> Semua 18 kuartal dari Q1 2022 hingga Q2 2026 sudah ter-load di database.
            </div>

            <!-- Actions -->
            <div class="flex justify-between items-center pt-2 border-t border-slate-800">
              <div class="flex items-center gap-2">
                <button
                  @click="isAuditModalOpen = false; openDetailModal(selectedAuditEmiten.code)"
                  class="px-4 py-2 bg-emerald-600 hover:bg-emerald-500 text-white font-semibold text-xs rounded-lg flex items-center gap-1.5 transition-colors cursor-pointer"
                >
                  <FileText class="w-4 h-4" /> Buka Laporan Keuangan DB
                </button>
                <a
                  :href="`/desk-brief/terminal?symbol=${selectedAuditEmiten?.code}`"
                  target="_blank"
                  class="px-4 py-2 bg-cyan-950/60 hover:bg-cyan-900/80 text-cyan-300 border border-cyan-800/60 text-xs font-semibold rounded-lg flex items-center gap-1.5 transition-colors cursor-pointer"
                >
                  <ExternalLink class="w-4 h-4" /> Terminal ↗
                </a>
              </div>
              <button
                @click="isAuditModalOpen = false"
                class="px-4 py-2 bg-slate-800 hover:bg-slate-700 text-slate-300 text-xs rounded-lg transition-colors cursor-pointer"
              >
                Tutup
              </button>
            </div>
          </div>
        </div>
      </div>
    </Teleport>

    <!-- =================================================== -->
    <!-- MODAL DETAIL LOG PESAN UPLOAD -->
    <!-- =================================================== -->
    <Teleport to="body">
      <div 
        v-if="isLogModalOpen && selectedLogItem" 
        class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/70 backdrop-blur-sm transition-opacity"
        @click.self="isLogModalOpen = false"
      >
        <div class="bg-[#121614] border border-slate-800 rounded-2xl max-w-2xl w-full p-6 shadow-2xl space-y-5 animate-in fade-in zoom-in-95 duration-150">
          <!-- Header -->
          <div class="flex items-start justify-between border-b border-slate-800 pb-4">
            <div class="space-y-1">
              <div class="flex items-center gap-2">
                <FileText class="w-5 h-5 text-emerald-500" />
                <h3 class="text-base font-bold text-white truncate max-w-md" :title="selectedLogItem.filename">
                  {{ selectedLogItem.filename }}
                </h3>
              </div>
              <p class="text-xs text-slate-400">Detail Log & Status Upload File</p>
            </div>
            <button 
              @click="isLogModalOpen = false"
              class="p-1 text-slate-400 hover:text-white rounded-lg hover:bg-slate-800 transition-colors cursor-pointer"
            >
              <X class="w-5 h-5" />
            </button>
          </div>

          <!-- Metadata info cards -->
          <div class="grid grid-cols-2 md:grid-cols-4 gap-3 text-xs">
            <div class="p-3 bg-slate-900/60 border border-slate-800 rounded-xl space-y-0.5">
              <span class="text-slate-500 text-[10px] uppercase font-semibold">Status</span>
              <div>
                <span :class="['px-2 py-0.5 text-xxs font-semibold rounded-full border capitalize inline-block', getStatusBadgeClass(selectedLogItem.status)]">
                  {{ selectedLogItem.status }}
                </span>
              </div>
            </div>
            <div class="p-3 bg-slate-900/60 border border-slate-800 rounded-xl space-y-0.5">
              <span class="text-slate-500 text-[10px] uppercase font-semibold">Tipe Upload</span>
              <div class="text-slate-200 font-medium truncate">
                {{ selectedLogItem.upload_type }}
              </div>
            </div>
            <div class="p-3 bg-slate-900/60 border border-slate-800 rounded-xl space-y-0.5">
              <span class="text-slate-500 text-[10px] uppercase font-semibold">Total Records</span>
              <div class="text-emerald-400 font-mono font-bold">
                {{ selectedLogItem.total_records || 0 }}
              </div>
            </div>
            <div class="p-3 bg-slate-900/60 border border-slate-800 rounded-xl space-y-0.5">
              <span class="text-slate-500 text-[10px] uppercase font-semibold">Waktu Upload</span>
              <div class="text-slate-300 font-mono text-[11px] truncate">
                {{ formatDate(selectedLogItem.created_at) }}
              </div>
            </div>
          </div>

          <!-- Log Content Box -->
          <div class="space-y-2">
            <div class="flex items-center justify-between">
              <span class="text-xs font-semibold text-slate-300 flex items-center gap-1.5">
                <AlertCircle class="w-4 h-4" :class="selectedLogItem.status === 'failed' ? 'text-rose-400' : 'text-emerald-400'" />
                Log Detail & Pesan Error:
              </span>
              <button
                @click="copyLogText"
                class="px-2.5 py-1 text-xs bg-slate-800 hover:bg-slate-700 text-slate-300 rounded-lg border border-slate-700 flex items-center gap-1.5 transition-colors cursor-pointer"
              >
                <Check v-if="copiedLog" class="w-3.5 h-3.5 text-emerald-400" />
                <Copy v-else class="w-3.5 h-3.5 text-slate-400" />
                <span>{{ copiedLog ? 'Tersalin!' : 'Salin Log' }}</span>
              </button>
            </div>
            <div 
              class="p-4 bg-black/60 border rounded-xl font-mono text-xs leading-relaxed max-h-60 overflow-y-auto whitespace-pre-wrap select-all" 
              :class="selectedLogItem.status === 'failed' ? 'text-rose-300 border-rose-900/40' : 'text-emerald-300 border-emerald-900/40'"
            >
              {{ selectedLogItem.log_message || 'Tidak ada pesan log tambahan.' }}
            </div>
          </div>

          <!-- Footer -->
          <div class="flex justify-end pt-2 border-t border-slate-800">
            <button
              @click="isLogModalOpen = false"
              class="px-4 py-2 bg-slate-800 hover:bg-slate-700 text-slate-300 text-xs rounded-lg font-medium transition-colors cursor-pointer"
            >
              Tutup
            </button>
          </div>
        </div>
      </div>
    </Teleport>

    </div>
  </AdminLayout>
</template>
