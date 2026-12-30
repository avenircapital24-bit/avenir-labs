<script setup>
import { ref, watch, computed } from 'vue';
import { Head, useForm, Link, router } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { 
    Upload, 
    FileText, 
    CheckCircle, 
    AlertCircle, 
    Clock, 
    Trash2, 
    Edit, 
    RotateCw, 
    Search, 
    Filter, 
    RefreshCw,
    X,
    Database,
    Layers,
    Eye,
    Zap,
    Building2,
    Check,
    AlertTriangle,
    TrendingUp,
    BarChart3,
    ChevronDown,
    ChevronUp
} from 'lucide-vue-next';
import Swal from 'sweetalert2';
import axios from 'axios';

const props = defineProps({
    uploads: Object,
    active_tab: {
        type: String,
        default: 'eod'
    },
    filters: Object,
    sectors_data: Object,
    broker_data: Object,
    broker_stats: Object,
});

// Tab Management
const activeTab = ref(props.active_tab || 'eod');

const switchTab = (tab) => {
    isDetailModalOpen.value = false;
    isBrokerEmitenModalOpen.value = false;
    isBrokerModalOpen.value = false;
    activeTab.value = tab;
    router.get(route('admin.eod-uploads.index'), {
        active_tab: tab,
    }, {
        preserveState: true,
        replace: true,
    });
};

// --- TAB 1: EOD UPLOADS LOGIC ---
const uploadForm = useForm({
    files: [],
});
const uploadError = ref(null);

const handleFileChange = (e) => {
    uploadForm.files = Array.from(e.target.files);
};

const submitUpload = () => {
    uploadError.value = null;
    if (uploadForm.files.length > 20) {
        uploadError.value = "Maksimal upload 20 file sekaligus (Limit Server).";
        return;
    }

    uploadForm.post(route('admin.eod-uploads.store'), {
        preserveScroll: true,
        onSuccess: () => {
            uploadForm.reset();
            const fileInput = document.getElementById('file-upload');
            if (fileInput) fileInput.value = '';
        },
        onError: (errors) => {
            console.error(errors);
            if (Object.keys(errors).length === 0) {
                uploadError.value = "Gagal mengunggah file. Ukuran file terlalu besar atau melebihi batas server.";
            }
        }
    });
};

// --- TAB BROKER SUMMARY LOGIC ---
const brokerForm = useForm({
    file: null,
    date: '',
    market: 'RG',
});
const brokerUploadError = ref(null);

const handleBrokerFileChange = (e) => {
    brokerForm.file = e.target.files[0] || null;
};

const submitBrokerUpload = () => {
    brokerUploadError.value = null;
    if (!brokerForm.file) {
        brokerUploadError.value = "Pilih file Excel / CSV Broker Summary terlebih dahulu.";
        return;
    }

    brokerForm.post(route('admin.eod-uploads.upload-broker-summary'), {
        preserveScroll: true,
        onSuccess: () => {
            brokerForm.reset();
            const input = document.getElementById('broker-file-upload');
            if (input) input.value = '';
            Swal.fire('Berhasil', 'File Broker Summary berhasil diunggah & diproses ke Avenir Terminal!', 'success');
        },
        onError: (err) => {
            console.error(err);
            brokerUploadError.value = "Gagal mengunggah file Broker Summary.";
        }
    });
};

const fmtVal = (val) => {
    if (!val || val === 0) return '—';
    const n = Number(val);
    if (Math.abs(n) >= 1e9) return (n / 1e9).toFixed(2) + ' B';
    if (Math.abs(n) >= 1e6) return (n / 1e6).toFixed(2) + ' M';
    if (Math.abs(n) >= 1e3) return (n / 1e3).toFixed(2) + ' K';
    return n.toLocaleString('id-ID');
};

// --- BROKER SYNC via SECTORS API ---
const apiSyncForm = useForm({
    ticker: '',
    start: '',
    end: '',
    market: 'RG',
    fresh: false,
});
const apiSyncLoading = ref(false);
const estimatingTokens = ref(false);
const tokenEstimation = ref(null);
const isExcelFallbackOpen = ref(false);

const calculateToken = async () => {
    estimatingTokens.value = true;
    tokenEstimation.value = null;
    try {
        const res = await axios.post(route('admin.eod-uploads.estimate-broker-tokens'), {
            ticker: apiSyncForm.ticker,
            start: apiSyncForm.start,
            end: apiSyncForm.end,
            market: apiSyncForm.market,
            fresh: apiSyncForm.fresh,
        });
        tokenEstimation.value = res.data;
    } catch (e) {
        Swal.fire('Gagal', 'Terjadi error saat menghitung estimasi token', 'error');
    } finally {
        estimatingTokens.value = false;
    }
};

const submitApiSync = async () => {
    if (estimatingTokens.value) return;
    // Tarikan semua emiten: hitung dulu, lalu minta persetujuan dengan angka tokennya
    if (!apiSyncForm.ticker) {
        await calculateToken();
        const est = tokenEstimation.value;
        if (!est) return;
        const n = Number(est.total_token_cost);
        if (n === 0) {
            Swal.fire('Sudah lengkap', 'Tidak ada emiten yang kurang di tanggal itu, jadi tidak ada yang ditarik.', 'info');
            return;
        }
        const angka = (v) => Number(v).toLocaleString('id-ID');
        const { isConfirmed } = await Swal.fire({
            title: `Pakai paling banyak ${angka(n)} token?`,
            text: apiSyncForm.fresh
                ? `Semua emiten di tanggal itu ditarik ulang. Perkiraan sisa kuota ${angka(est.token_remaining)} token.`
                : `Yang ditarik hanya emiten yang belum ada datanya, termasuk yang tadi masih kosong. Perkiraan sisa kuota ${angka(est.token_remaining)} token.`,
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: 'Tarik sekarang',
            cancelButtonText: 'Batal',
        });
        if (!isConfirmed) return;
    }
    apiSyncLoading.value = true;
    apiSyncForm.post(route('admin.eod-uploads.sync-broker-api'), {
        preserveScroll: true,
        onSuccess: () => {
            apiSyncLoading.value = false;
            tokenEstimation.value = null; // reset token estimation
            const msg = apiSyncForm.ticker
                ? `Sync broker summary ${apiSyncForm.ticker} selesai!`
                : 'Sync broker summary semua emiten berjalan di background.';
            Swal.fire('✅ Berhasil', msg, 'success');
        },
        onError: (err) => {
            apiSyncLoading.value = false;
            Swal.fire('Gagal', 'Terjadi error saat sync dari Invezgo API. Cek log Laravel.', 'error');
            console.error('API Sync error:', err);
        },
    });
};

// Search & Filtering Tab 1
const search = ref(props.filters?.search || '');
const statusFilter = ref(props.filters?.status || 'all');

const applyFilter = () => {
    router.get(route('admin.eod-uploads.index'), {
        active_tab: 'eod',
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

// Bulk Delete Tab 1
const selectedIds = ref([]);
const selectAll = ref(false);

const toggleSelectAll = () => {
    if (selectAll.value) {
        selectedIds.value = props.uploads.data.map(u => u.id);
    } else {
        selectedIds.value = [];
    }
};

const bulkDeleteForm = useForm({
    ids: []
});

const executeBulkDelete = () => {
    if (selectedIds.value.length === 0) return;
    Swal.fire({
        title: 'Hapus Data Terpilih?',
        text: `Apakah Anda yakin ingin menghapus ${selectedIds.value.length} data riwayat upload terpilih?`,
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
            bulkDeleteForm.ids = selectedIds.value;
            bulkDeleteForm.delete(route('admin.eod-uploads.bulk-destroy'), {
                preserveScroll: true,
                onSuccess: () => {
                    selectedIds.value = [];
                    selectAll.value = false;
                }
            });
        }
    });
};

// Edit & Actions Tab 1
const isEditModalOpen = ref(false);
const editingItem = ref(null);
const editForm = useForm({
    trading_date: '',
    status: '',
});

const openEditModal = (item) => {
    editingItem.value = item;
    const dateObj = new Date(item.trading_date);
    const dateStr = !isNaN(dateObj.getTime()) 
        ? dateObj.toISOString().split('T')[0] 
        : item.trading_date;

    editForm.trading_date = dateStr;
    editForm.status = item.status;
    isEditModalOpen.value = true;
};

const closeEditModal = () => {
    isEditModalOpen.value = false;
    editingItem.value = null;
    editForm.reset();
};

const submitEdit = () => {
    if (!editingItem.value) return;
    editForm.put(route('admin.eod-uploads.update', editingItem.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            closeEditModal();
        }
    });
};

const deleteItem = (item) => {
    Swal.fire({
        title: 'Hapus Riwayat Upload?',
        text: `Hapus riwayat upload file "${item.filename}"?`,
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
            router.delete(route('admin.eod-uploads.destroy', item.id), {
                preserveScroll: true,
            });
        }
    });
};

const reprocessItem = (item) => {
    Swal.fire({
        title: 'Proses Ulang File?',
        text: `Proses ulang data dari file "${item.filename}"?`,
        icon: 'info',
        showCancelButton: true,
        confirmButtonColor: '#3b82f6',
        cancelButtonColor: '#374151',
        confirmButtonText: 'Ya, Proses Ulang!',
        cancelButtonText: 'Batal',
        background: '#121c19',
        color: '#ffffff',
    }).then((result) => {
        if (result.isConfirmed) {
            router.post(route('admin.eod-uploads.reprocess', item.id), {}, {
                preserveScroll: true,
            });
        }
    });
};

const getStatusBadgeClass = (upload) => {
    if (typeof upload === 'string') {
        switch(upload) {
            case 'completed': return 'bg-emerald-500/10 text-emerald-500 border-emerald-500/20';
            case 'processing': return 'bg-blue-500/10 text-blue-500 border-blue-500/20';
            case 'failed': return 'bg-red-500/10 text-red-500 border-red-500/20';
            default: return 'bg-slate-500/10 text-slate-400 border-slate-500/20';
        }
    }
    const status = upload?.status;
    const rows = upload?.processed_rows ?? 0;
    if (status === 'failed' || (status === 'completed' && rows === 0)) {
        return 'bg-red-500/10 text-red-400 border-red-500/30';
    }
    if (status === 'processing' && rows === 0) {
        return 'bg-amber-500/10 text-amber-400 border-amber-500/30';
    }
    switch(status) {
        case 'completed': return 'bg-emerald-500/10 text-emerald-500 border-emerald-500/20';
        case 'processing': return 'bg-blue-500/10 text-blue-500 border-blue-500/20';
        default: return 'bg-slate-500/10 text-slate-400 border-slate-500/20';
    }
};

const getStatusIcon = (upload) => {
    const status = typeof upload === 'string' ? upload : upload?.status;
    const rows = typeof upload === 'object' ? (upload?.processed_rows ?? 0) : 1;
    if (status === 'failed' || (status === 'completed' && rows === 0)) return AlertCircle;
    if (status === 'processing' && rows === 0) return AlertCircle;
    switch(status) {
        case 'completed': return CheckCircle;
        case 'processing': return Clock;
        default: return Clock;
    }
};

const getStatusText = (upload) => {
    const status = upload?.status;
    const rows = upload?.processed_rows ?? 0;
    if (status === 'completed' && rows === 0) return 'failed (0 baris)';
    if (status === 'processing' && rows === 0) return 'processing (macet)';
    return status;
};

// --- TAB 2: SECTORS API EMITEN DATA LOGIC ---
const sectorsSearch = ref(props.filters?.search || '');
const sectorsSectorFilter = ref(props.filters?.sector || 'all');
const sectorsSyncStatusFilter = ref(props.filters?.sync_status || 'all');
const sectorsDataStatusFilter = ref(props.filters?.data_status || 'all');
const singleTickerInput = ref('');

const applySectorsFilter = () => {
    router.get(route('admin.eod-uploads.index'), {
        active_tab: activeTab.value,
        search: sectorsSearch.value,
        sector: sectorsSectorFilter.value,
        sync_status: sectorsSyncStatusFilter.value,
        data_status: sectorsDataStatusFilter.value,
    }, {
        preserveState: true,
        replace: true,
    });
};

const resetSectorsFilter = () => {
    sectorsSearch.value = '';
    sectorsSectorFilter.value = 'all';
    sectorsSyncStatusFilter.value = 'all';
    sectorsDataStatusFilter.value = 'all';
    applySectorsFilter();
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
            router.post(route('admin.eod-uploads.sectors-sync'), {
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
            router.post(route('admin.eod-uploads.sectors-sync'), {
                type: 'batch_missing',
                limit: 50
            }, {
                preserveScroll: true,
            });
        }
    });
};

// Modal Upload KSEI Data Kepemilikan (Direct Upload Center)
const isKseiModalOpen = ref(false);
const kseiForm = useForm({
    ksei_file: null,
    period_date: new Date().toISOString().split('T')[0],
});

const openKseiModal = () => {
    isKseiModalOpen.value = true;
};
const closeKseiModal = () => {
    isKseiModalOpen.value = false;
    kseiForm.reset();
};
const handleKseiFileChange = (e) => {
    if (e.target.files && e.target.files[0]) {
        kseiForm.ksei_file = e.target.files[0];
    }
};
const submitKseiUpload = () => {
    if (!kseiForm.ksei_file) {
        Swal.fire({
            title: 'Pilih File KSEI',
            text: 'Silakan pilih file KSEI (.txt / .csv / .xlsx / .zip) terlebih dahulu.',
            icon: 'warning',
            background: '#121c19',
            color: '#ffffff',
        });
        return;
    }
    kseiForm.post(route('admin.eod-uploads.upload-ksei'), {
        preserveScroll: true,
        onSuccess: () => {
            closeKseiModal();
            Swal.fire({
                title: 'Upload File KSEI Berhasil!',
                text: 'File KSEI sedang diproses oleh sistem di latar belakang. Data kepemilikan emiten & status audit akan ter-update otomatis.',
                icon: 'success',
                background: '#121c19',
                color: '#ffffff',
            });
        },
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
        const response = await axios.get(route('admin.eod-uploads.sectors-detail', code));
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

// Broker Summary Filters & Detail Modal Logic
const isGuideOpen = ref(false);
const brokerSearch = ref(props.filters?.search || '');
const brokerStatusFilter = ref(props.filters?.broker_status || 'all');
const brokerSectorFilter = ref(props.filters?.sector || 'all');

const applyBrokerFilter = () => {
    router.get(route('admin.eod-uploads.index'), {
        active_tab: 'broker',
        search: brokerSearch.value,
        broker_status: brokerStatusFilter.value,
        sector: brokerSectorFilter.value,
    }, {
        preserveState: true,
        replace: true,
    });
};

const resetBrokerFilter = () => {
    brokerSearch.value = '';
    brokerStatusFilter.value = 'all';
    brokerSectorFilter.value = 'all';
    applyBrokerFilter();
};

// Modal Detail Emiten (Base Emiten View)
const isBrokerEmitenModalOpen = ref(false);
const isLoadingBrokerEmiten = ref(false);
const selectedBrokerEmiten = ref(null);

const openBrokerEmitenModal = async (code) => {
    isBrokerEmitenModalOpen.value = true;
    isLoadingBrokerEmiten.value = true;
    selectedBrokerEmiten.value = null;

    try {
        const response = await axios.get(route('admin.eod-uploads.broker-emiten-detail', { code }));
        selectedBrokerEmiten.value = response.data;
    } catch (err) {
        console.error('Error fetching broker emiten detail:', err);
        Swal.fire({
            title: 'Gagal Memuat Detail',
            text: 'Terjadi kesalahan saat mengambil detail Broker Summary emiten.',
            icon: 'error',
            background: '#121c19',
            color: '#ffffff',
        });
        isBrokerEmitenModalOpen.value = false;
    } finally {
        isLoadingBrokerEmiten.value = false;
    }
};

const closeBrokerEmitenModal = () => {
    isBrokerEmitenModalOpen.value = false;
    selectedBrokerEmiten.value = null;
};

// Modal Detail Transaksi Harian (Sub-modal)
const isBrokerModalOpen = ref(false);
const isLoadingBrokerDetail = ref(false);
const selectedBrokerDetail = ref(null);

const openBrokerModal = async (code, date) => {
    isBrokerModalOpen.value = true;
    isLoadingBrokerDetail.value = true;
    selectedBrokerDetail.value = null;

    try {
        const response = await axios.get(route('admin.eod-uploads.broker-detail', { code, date }));
        selectedBrokerDetail.value = response.data;
    } catch (err) {
        console.error('Error fetching broker summary detail:', err);
        Swal.fire({
            title: 'Gagal Memuat Detail Harian',
            text: 'Terjadi kesalahan saat mengambil data broker tanggal tersebut.',
            icon: 'error',
            background: '#121c19',
            color: '#ffffff',
        });
        isBrokerModalOpen.value = false;
    } finally {
        isLoadingBrokerDetail.value = false;
    }
};

const closeBrokerModal = () => {
    isBrokerModalOpen.value = false;
    selectedBrokerDetail.value = null;
};

const confirmDeleteBrokerSummary = (code, date) => {
    Swal.fire({
        title: `Hapus Broker Summary ${code}?`,
        text: `Data transaksi broker ${code} pada tanggal ${date} akan dihapus dari database.`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#ef4444',
        cancelButtonColor: '#374151',
        confirmButtonText: 'Ya, Hapus',
        cancelButtonText: 'Batal',
        background: '#121c19',
        color: '#ffffff',
    }).then((result) => {
        if (result.isConfirmed) {
            router.delete(route('admin.eod-uploads.broker-delete'), {
                data: { kode: code, date: date },
                preserveScroll: true,
                onSuccess: () => {
                    if (isBrokerEmitenModalOpen.value && selectedBrokerEmiten.value?.emiten?.code === code) {
                        openBrokerEmitenModal(code);
                    }
                    closeBrokerModal();
                    Swal.fire({
                        title: 'Terhapus!',
                        text: `Data Broker Summary ${code} (${date}) berhasil dihapus.`,
                        icon: 'success',
                        background: '#121c19',
                        color: '#ffffff',
                    });
                }
            });
        }
    });
};

const confirmDeleteAllBrokerSummary = (code) => {
    Swal.fire({
        title: `Hapus SEMUA Data Broker ${code}?`,
        text: `Seluruh riwayat Broker Summary untuk emiten ${code} akan dihapus dari database.`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#ef4444',
        cancelButtonColor: '#374151',
        confirmButtonText: 'Ya, Hapus Semua',
        cancelButtonText: 'Batal',
        background: '#121c19',
        color: '#ffffff',
    }).then((result) => {
        if (result.isConfirmed) {
            router.delete(route('admin.eod-uploads.broker-delete'), {
                data: { kode: code, date: 'all' },
                preserveScroll: true,
                onSuccess: () => {
                    closeBrokerEmitenModal();
                    closeBrokerModal();
                    Swal.fire({
                        title: 'Terhapus!',
                        text: `Seluruh data Broker Summary ${code} berhasil dihapus.`,
                        icon: 'success',
                        background: '#121c19',
                        color: '#ffffff',
                    });
                }
            });
        }
    });
};

// Helper Currency/Number Format
const formatCurrency = (val) => {
    if (val === null || val === undefined || isNaN(val)) return '-';
    const num = Number(val);
    if (Math.abs(num) >= 1e12) return (num / 1e12).toFixed(2) + ' T';
    if (Math.abs(num) >= 1e9) return (num / 1e9).toFixed(2) + ' B';
    if (Math.abs(num) >= 1e6) return (num / 1e6).toFixed(2) + ' M';
    return num.toLocaleString('id-ID');
};
</script>

<template>
    <Head title="EOD & Sectors API Uploads" />

    <AdminLayout>
        <div class="p-6 max-w-7xl mx-auto space-y-6">
            <!-- Header section -->
            <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-bold text-white flex items-center gap-2">
                        <Layers class="w-6 h-6 text-emerald-500" />
                        Pusat Koleksi & Upload Data Emiten
                    </h1>
                    <p class="text-slate-400 text-sm mt-1">Kelola upload data EOD Stock Summary Excel, Laporan Keuangan XBRL, dan data kepemilikan KSEI per emiten.</p>
                </div>
                <div class="flex flex-wrap items-center gap-2.5">
                    <button
                        @click="openKseiModal"
                        class="inline-flex items-center gap-2 px-4 py-2.5 bg-purple-600 hover:bg-purple-500 text-white font-medium text-sm rounded-lg transition-colors shadow-sm cursor-pointer"
                    >
                        <Layers class="w-4 h-4" />
                        Upload File KSEI (.txt/.xlsx)
                    </button>

                    <Link
                        :href="route('admin.eod-uploads.rebuild-terminal')"
                        method="post"
                        as="button"
                        class="inline-flex items-center gap-2 px-4 py-2.5 bg-blue-600 hover:bg-blue-500 text-white font-medium text-sm rounded-lg transition-colors shadow-sm cursor-pointer"
                        title="Rebuild dataset Avenir Terminal dari database emiten_financials & stock_prices (100% Sync)"
                    >
                        <Database class="w-4 h-4" />
                        Refresh Dataset Terminal (100% DB Sync)
                    </Link>

                    <Link
                        :href="route('admin.eod-uploads.recalculate-watchlist')"
                        method="post"
                        as="button"
                        class="inline-flex items-center gap-2 px-4 py-2.5 bg-emerald-600 hover:bg-emerald-500 text-white font-medium text-sm rounded-lg transition-colors shadow-sm cursor-pointer"
                    >
                        <RefreshCw class="w-4 h-4" />
                        Hitung ulang Technical Labs
                    </Link>
                </div>
            </div>

            <!-- Tab Header Navigation (3 Tabs) -->
            <div class="flex border-b border-slate-800 gap-2 overflow-x-auto">
                <button
                    @click="switchTab('eod')"
                    :class="[
                        'flex items-center gap-2 px-5 py-3 text-sm font-semibold border-b-2 transition-all cursor-pointer whitespace-nowrap',
                        activeTab === 'eod'
                            ? 'border-emerald-500 text-emerald-400 bg-emerald-500/5 rounded-t-lg'
                            : 'border-transparent text-slate-400 hover:text-slate-200 hover:bg-slate-800/30'
                    ]"
                >
                    <Upload class="w-4 h-4" />
                    1. Upload Stock Summary (EOD)
                    <span class="ml-1 px-2 py-0.5 text-xs rounded-full bg-slate-800 text-slate-300 font-mono">
                        {{ uploads?.total || 0 }} File
                    </span>
                </button>

                <button
                    @click="switchTab('excel')"
                    :class="[
                        'flex items-center gap-2 px-5 py-3 text-sm font-semibold border-b-2 transition-all cursor-pointer whitespace-nowrap',
                        activeTab === 'excel'
                            ? 'border-emerald-500 text-emerald-400 bg-emerald-500/5 rounded-t-lg'
                            : 'border-transparent text-slate-400 hover:text-slate-200 hover:bg-slate-800/30'
                    ]"
                >
                    <Database class="w-4 h-4 text-emerald-400" />
                    2. Data Emiten (Excel Data Lake)
                    <span class="ml-1 px-2 py-0.5 text-xs rounded-full bg-emerald-500/20 text-emerald-400 font-mono font-bold">
                        1.08M+ Baris DB
                    </span>
                </button>

                <button
                    @click="switchTab('broker')"
                    :class="[
                        'flex items-center gap-2 px-5 py-3 text-sm font-semibold border-b-2 transition-all cursor-pointer whitespace-nowrap',
                        activeTab === 'broker'
                            ? 'border-emerald-500 text-emerald-400 bg-emerald-500/5 rounded-t-lg'
                            : 'border-transparent text-slate-400 hover:text-slate-200 hover:bg-slate-800/30'
                    ]"
                >
                    <Layers class="w-4 h-4 text-cyan-400" />
                    3. Upload Broker Summary (Tab FLOW)
                    <span class="ml-1 px-2 py-0.5 text-xs rounded-full bg-cyan-500/20 text-cyan-400 font-mono font-bold">
                        Baru
                    </span>
                </button>

                <button
                    @click="switchTab('api')"
                    :class="[
                        'flex items-center gap-2 px-5 py-3 text-sm font-semibold border-b-2 transition-all cursor-pointer whitespace-nowrap',
                        activeTab === 'api' || activeTab === 'sectors'
                            ? 'border-emerald-500 text-emerald-400 bg-emerald-500/5 rounded-t-lg'
                            : 'border-transparent text-slate-400 hover:text-slate-200 hover:bg-slate-800/30'
                    ]"
                >
                    <Zap class="w-4 h-4 text-amber-400" />
                    4. Sync Data Emiten (API Sectors)
                    <span class="ml-1 px-2 py-0.5 text-xs rounded-full bg-amber-500/20 text-amber-400 font-mono">
                        {{ sectors_data?.stats?.synced_stocks || 0 }} / {{ sectors_data?.stats?.total_stocks || 0 }} Ter-sync
                    </span>
                </button>
            </div>

            <!-- =================================================== -->
            <!-- TAB 1: EOD STOCK SUMMARY UPLOADS                   -->
            <!-- =================================================== -->
            <template v-if="activeTab === 'eod'">
                <!-- Upload Form -->
                <div class="bg-[#121614] border border-slate-800 rounded-xl p-6 shadow-sm">
                    <div v-if="uploadError" class="mb-4 bg-red-500/10 border border-red-500/20 text-red-500 px-4 py-3 rounded-lg text-sm flex items-center gap-2">
                        <AlertCircle class="w-5 h-5 shrink-0" />
                        {{ uploadError }}
                    </div>

                    <form @submit.prevent="submitUpload" class="space-y-4">
                        <div>
                            <label class="block text-sm font-semibold text-white mb-2">Unggah File Stock Summary EOD (Excel / CSV)</label>
                            <div class="border-2 border-dashed border-slate-700 hover:border-emerald-500/50 rounded-xl p-6 text-center transition-colors bg-[#0a0d0b]">
                                <input 
                                    type="file" 
                                    id="file-upload" 
                                    multiple 
                                    accept=".xlsx,.xls,.csv" 
                                    @change="handleFileChange" 
                                    class="hidden" 
                                />
                                <label for="file-upload" class="cursor-pointer flex flex-col items-center justify-center">
                                    <Upload class="w-10 h-10 text-emerald-500 mb-2 animate-bounce" />
                                    <span class="text-sm font-medium text-slate-200">Klik di sini untuk memilih file Excel EOD</span>
                                    <span class="text-xs text-slate-500 mt-1">Format file harus mengandung YYYYMMDD (misal: 20260901_stock_summary.xlsx). Maksimal 20 file sekaligus.</span>
                                </label>
                            </div>
                        </div>

                        <div v-if="uploadForm.files.length > 0" class="space-y-2">
                            <div class="text-xs font-semibold text-emerald-400">File Terpilih ({{ uploadForm.files.length }} file):</div>
                            <div class="max-h-36 overflow-y-auto space-y-1 bg-[#0a0d0b] p-3 rounded-lg border border-slate-800 text-xs">
                                <div v-for="(file, idx) in uploadForm.files" :key="idx" class="flex items-center justify-between text-slate-300">
                                    <span class="truncate">{{ file.name }}</span>
                                    <span class="text-slate-500 font-mono">{{ (file.size / 1024).toFixed(1) }} KB</span>
                                </div>
                            </div>
                        </div>

                        <div class="flex justify-end">
                            <button 
                                type="submit" 
                                :disabled="uploadForm.processing || uploadForm.files.length === 0"
                                class="px-5 py-2.5 bg-emerald-600 hover:bg-emerald-500 text-white font-medium text-sm rounded-lg transition-colors shadow-sm disabled:opacity-50 flex items-center gap-2 cursor-pointer"
                            >
                                <Upload class="w-4 h-4" />
                                {{ uploadForm.processing ? 'Mengunggah & Memproses...' : 'Mulai Upload Stock Summary' }}
                            </button>
                        </div>
                    </form>
                </div>

                <!-- Table Section & Log Upload -->
                <div class="bg-[#121614] border border-slate-800 rounded-xl overflow-hidden shadow-sm">
                    <div class="p-6 border-b border-slate-800 flex flex-col md:flex-row md:items-center justify-between gap-4">
                        <h2 class="text-lg font-semibold text-white flex items-center gap-2">
                            <FileText class="w-5 h-5 text-emerald-500" />
                            Riwayat Upload File Stock Summary EOD
                        </h2>

                        <!-- Bulk Actions & Search -->
                        <div class="flex flex-wrap items-center gap-3">
                            <button 
                                v-if="selectedIds.length > 0"
                                @click="executeBulkDelete" 
                                class="bg-red-500/10 hover:bg-red-500/20 text-red-400 border border-red-500/20 px-3 py-1.5 rounded-lg text-xs font-medium transition-colors flex items-center gap-1 cursor-pointer"
                            >
                                <Trash2 class="w-3.5 h-3.5" />
                                Hapus Terpilih ({{ selectedIds.length }})
                            </button>

                            <div class="relative w-full sm:w-56">
                                <Search class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-slate-500" />
                                <input 
                                    v-model="search" 
                                    type="text" 
                                    placeholder="Cari nama file / tanggal..."
                                    @keyup.enter="applyFilter"
                                    class="w-full bg-[#0a0d0b] border border-slate-800 rounded-lg pl-9 pr-4 py-1.5 text-xs text-slate-200 focus:outline-none focus:border-emerald-500/50"
                                />
                            </div>

                            <select 
                                v-model="statusFilter" 
                                @change="applyFilter"
                                class="bg-[#0a0d0b] border border-slate-800 rounded-lg px-3 py-1.5 text-xs text-slate-200 focus:outline-none focus:border-emerald-500/50"
                            >
                                <option value="all">Semua Status</option>
                                <option value="completed">Completed</option>
                                <option value="processing">Processing</option>
                                <option value="failed">Failed</option>
                            </select>

                            <button 
                                @click="applyFilter" 
                                class="bg-slate-800 hover:bg-slate-700 text-slate-200 px-3 py-1.5 rounded-lg text-xs font-medium transition-colors flex items-center gap-1 cursor-pointer"
                            >
                                <Filter class="w-3.5 h-3.5" />
                                Filter
                            </button>

                            <button 
                                v-if="search || statusFilter !== 'all'"
                                @click="resetFilter" 
                                class="text-slate-400 hover:text-slate-200 text-xs underline cursor-pointer"
                            >
                                Reset
                            </button>
                        </div>
                    </div>

                    <!-- Table -->
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm text-slate-400">
                            <thead class="text-xs uppercase bg-[#0a0d0b] text-slate-500 border-b border-slate-800">
                                <tr>
                                    <th scope="col" class="p-4 w-4">
                                        <input 
                                            type="checkbox" 
                                            v-model="selectAll" 
                                            @change="toggleSelectAll"
                                            class="rounded bg-[#121614] border-slate-700 text-emerald-600 focus:ring-emerald-500 focus:ring-offset-0 cursor-pointer"
                                        />
                                    </th>
                                    <th scope="col" class="px-6 py-4 font-medium">Trading Date</th>
                                    <th scope="col" class="px-6 py-4 font-medium">File Name</th>
                                    <th scope="col" class="px-6 py-4 font-medium">Status</th>
                                    <th scope="col" class="px-6 py-4 font-medium">Baris Diproses</th>
                                    <th scope="col" class="px-6 py-4 font-medium">Uploader</th>
                                    <th scope="col" class="px-6 py-4 font-medium">Uploaded At</th>
                                    <th scope="col" class="px-6 py-4 font-medium text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-800">
                                <tr v-for="upload in uploads.data" :key="upload.id" class="hover:bg-slate-800/30 transition-colors">
                                    <td class="p-4 w-4">
                                        <input 
                                            type="checkbox" 
                                            :value="upload.id" 
                                            v-model="selectedIds"
                                            class="rounded bg-[#121614] border-slate-700 text-emerald-600 focus:ring-emerald-500 focus:ring-offset-0 cursor-pointer"
                                        />
                                    </td>
                                    <td class="px-6 py-4 font-medium text-slate-300 whitespace-nowrap">
                                        {{ upload.trading_date ? new Date(upload.trading_date).toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' }) : '-' }}
                                    </td>
                                    <td class="px-6 py-4 flex items-center gap-2">
                                        <FileText class="w-4 h-4 text-slate-500 shrink-0" />
                                        <span class="truncate max-w-[220px]" :title="upload.filename">{{ upload.filename }}</span>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <span :class="['inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-medium border', getStatusBadgeClass(upload)]">
                                            <component :is="getStatusIcon(upload)" class="w-3 h-3" />
                                            {{ getStatusText(upload) }}
                                        </span>
                                        <div v-if="upload.error_message" class="text-xs text-red-400 mt-1 truncate max-w-[220px]" :title="upload.error_message">
                                            {{ upload.error_message }}
                                        </div>
                                        <div v-else-if="upload.processed_rows === 0 && upload.status !== 'pending'" class="text-xs text-red-400/90 mt-1 truncate max-w-[220px]" title="0 baris data ter-import (File kosong / header tidak cocok / queue terhenti)">
                                            ⚠️ 0 baris di-import (gagal)
                                        </div>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap font-mono text-slate-300">
                                        {{ upload.processed_rows }}
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        {{ upload.user?.name || '-' }}
                                    </td>
                                    <td class="px-6 py-4 text-slate-500 whitespace-nowrap text-xs">
                                        {{ new Date(upload.created_at).toLocaleString('id-ID') }}
                                    </td>
                                    <td class="px-6 py-4 text-right whitespace-nowrap">
                                        <div class="flex items-center justify-end gap-2">
                                            <button 
                                                @click="reprocessItem(upload)" 
                                                title="Proses Ulang File"
                                                class="p-1.5 hover:bg-blue-500/10 text-slate-400 hover:text-blue-400 rounded transition-colors cursor-pointer"
                                            >
                                                <RotateCw class="w-4 h-4" />
                                            </button>
                                            <button 
                                                @click="openEditModal(upload)" 
                                                title="Edit Data"
                                                class="p-1.5 hover:bg-emerald-500/10 text-slate-400 hover:text-emerald-400 rounded transition-colors cursor-pointer"
                                            >
                                                <Edit class="w-4 h-4" />
                                            </button>
                                            <button 
                                                @click="deleteItem(upload)" 
                                                title="Hapus"
                                                class="p-1.5 hover:bg-red-500/10 text-slate-400 hover:text-red-400 rounded transition-colors cursor-pointer"
                                            >
                                                <Trash2 class="w-4 h-4" />
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                                <tr v-if="uploads.data.length === 0">
                                    <td colspan="8" class="px-6 py-12 text-center text-slate-500">
                                        <FileText class="w-12 h-12 mx-auto mb-3 opacity-20" />
                                        Belum ada data riwayat upload.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    
                    <!-- Pagination -->
                    <div class="p-4 border-t border-slate-800 flex items-center justify-center gap-1" v-if="uploads.links && uploads.links.length > 3">
                        <template v-for="(link, index) in uploads.links" :key="index">
                            <Link 
                                v-if="link.url"
                                :href="link.url" 
                                v-html="link.label"
                                class="px-3 py-1 rounded text-sm transition-colors"
                                :class="link.active ? 'bg-emerald-500/20 text-emerald-500 font-medium' : 'text-slate-400 hover:bg-slate-800 hover:text-slate-200'"
                            />
                            <span 
                                v-else 
                                v-html="link.label"
                                class="px-3 py-1 rounded text-sm text-slate-600"
                            ></span>
                        </template>
                    </div>
                </div>
            </template>

            <!-- =================================================== -->
            <!-- TAB 2: DATA EMITEN (EXCEL DATA LAKE & DATA AUDIT)   -->
            <!-- =================================================== -->
            <template v-else-if="activeTab === 'excel'">
                <!-- Excel Data Lake Audit & Stats Cards -->
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4">
                    <div class="bg-[#121614] border border-slate-800 rounded-xl p-4 shadow-sm">
                        <div class="flex items-center justify-between text-slate-400 mb-1.5">
                            <span class="text-[11px] font-semibold uppercase tracking-wider">Total Emiten Master</span>
                            <Building2 class="w-4 h-4 text-blue-400" />
                        </div>
                        <div class="text-xl font-bold text-white font-mono">
                            {{ sectors_data?.stats?.total_stocks || 0 }}
                        </div>
                        <p class="text-[11px] text-slate-500 mt-0.5">Emiten terdaftar di DB</p>
                    </div>

                    <div class="bg-[#121614] border border-slate-800 rounded-xl p-4 shadow-sm">
                        <div class="flex items-center justify-between text-emerald-400 mb-1.5">
                            <span class="text-[11px] font-semibold uppercase tracking-wider">Stock Summary EOD</span>
                            <CheckCircle class="w-4 h-4 text-emerald-400" />
                        </div>
                        <div class="text-xl font-bold text-emerald-400 font-mono">
                            {{ sectors_data?.stats?.stocks_with_eod || 0 }}
                        </div>
                        <p class="text-[11px] text-slate-500 mt-0.5">Ada data di stock_prices</p>
                    </div>

                    <div class="bg-[#121614] border border-slate-800 rounded-xl p-4 shadow-sm">
                        <div class="flex items-center justify-between text-purple-400 mb-1.5">
                            <span class="text-[11px] font-semibold uppercase tracking-wider">Laporan Keuangan XBRL</span>
                            <Database class="w-4 h-4 text-purple-400" />
                        </div>
                        <div class="text-xl font-bold text-purple-400 font-mono">
                            {{ sectors_data?.stats?.synced_stocks || 0 }}
                        </div>
                        <p class="text-[11px] text-slate-500 mt-0.5">Ada data di emiten_financials</p>
                    </div>

                    <div class="bg-[#121614] border border-slate-800 rounded-xl p-4 shadow-sm">
                        <div class="flex items-center justify-between text-blue-400 mb-1.5">
                            <span class="text-[11px] font-semibold uppercase tracking-wider">Kepemilikan KSEI</span>
                            <Layers class="w-4 h-4 text-blue-400" />
                        </div>
                        <div class="text-xl font-bold text-blue-400 font-mono">
                            {{ sectors_data?.stats?.stocks_with_ownership || 0 }}
                        </div>
                        <p class="text-[11px] text-slate-500 mt-0.5">Ada data di ownership_data</p>
                    </div>

                    <div class="bg-[#121614] border border-slate-800 rounded-xl p-4 shadow-sm">
                        <div class="flex items-center justify-between text-amber-400 mb-1.5">
                            <span class="text-[11px] font-semibold uppercase tracking-wider">Audit Kelengkapan</span>
                            <AlertTriangle class="w-4 h-4 text-amber-400" />
                        </div>
                        <div class="text-xl font-bold text-white font-mono flex items-center gap-2">
                            <span class="text-emerald-400">{{ sectors_data?.stats?.complete_stocks || 0 }}</span>
                            <span class="text-slate-600 text-xs">/</span>
                            <span class="text-amber-400 text-sm font-semibold" title="Kurang / Belum Lengkap">{{ sectors_data?.stats?.incomplete_stocks || 0 }} Kurang</span>
                        </div>
                        <p class="text-[11px] text-slate-500 mt-0.5">Lengkap vs Parsial/Kosong</p>
                    </div>
                </div>

                <!-- Table Section & Search/Filter Controls -->
                <div class="bg-[#121614] border border-slate-800 rounded-xl overflow-hidden shadow-sm">
                    <div class="p-6 border-b border-slate-800 flex flex-col md:flex-row md:items-center justify-between gap-4">
                        <div>
                            <h2 class="text-lg font-semibold text-white flex items-center gap-2">
                                <Database class="w-5 h-5 text-emerald-500" />
                                Audit Inspeksi Excel Data Lake & Fitur Halaman Depan
                            </h2>
                            <p class="text-xs text-slate-400 mt-1">
                                Analisa status kelengkapan data EOD, Laporan Keuangan, & KSEI agar semua komponen di 4 halaman depan (<Link href="/desk-brief/terminal" target="_blank" class="text-emerald-400 underline">Terminal</Link>, <Link href="/desk-brief/watchlist" target="_blank" class="text-emerald-400 underline">Technical Labs</Link>, <Link href="/desk-brief" target="_blank" class="text-emerald-400 underline">Desk Brief</Link>, <Link href="/desk-brief/ownership-intelligence" target="_blank" class="text-emerald-400 underline">Ownership</Link>) ter-load sempurna.
                            </p>
                        </div>

                        <!-- Search & Filters -->
                        <div class="flex flex-wrap items-center gap-2.5">
                            <div class="relative w-full sm:w-48">
                                <Search class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-slate-500" />
                                <input 
                                    v-model="sectorsSearch" 
                                    type="text" 
                                    placeholder="Cari Ticker / Nama..."
                                    @keyup.enter="applySectorsFilter"
                                    class="w-full bg-[#0a0d0b] border border-slate-800 rounded-lg pl-9 pr-3 py-1.5 text-xs text-slate-200 focus:outline-none focus:border-emerald-500/50"
                                />
                            </div>

                            <select 
                                v-model="sectorsDataStatusFilter" 
                                @change="applySectorsFilter"
                                class="bg-[#0a0d0b] border border-slate-800 rounded-lg px-3 py-1.5 text-xs text-slate-200 focus:outline-none focus:border-emerald-500/50 font-semibold"
                            >
                                <option value="all">🔍 Semua Status Audit Data</option>
                                <option value="complete">🟢 Data Lengkap (EOD + Lapkeu)</option>
                                <option value="incomplete">🟡 Data Parsial / Belum Lengkap</option>
                                <option value="missing_eod">🔴 Kurang EOD Stock Summary</option>
                                <option value="missing_financials">🔴 Kurang Laporan Keuangan</option>
                                <option value="missing_ownership">🔴 Kurang Data Kepemilikan KSEI</option>
                            </select>

                            <select 
                                v-model="sectorsSectorFilter" 
                                @change="applySectorsFilter"
                                class="bg-[#0a0d0b] border border-slate-800 rounded-lg px-3 py-1.5 text-xs text-slate-200 focus:outline-none focus:border-emerald-500/50 max-w-[150px]"
                            >
                                <option value="all">Semua Sektor</option>
                                <option v-for="sec in sectors_data?.sector_list" :key="sec" :value="sec">
                                    {{ sec }}
                                </option>
                            </select>

                            <button 
                                @click="applySectorsFilter" 
                                class="bg-slate-800 hover:bg-slate-700 text-slate-200 px-3 py-1.5 rounded-lg text-xs font-medium transition-colors flex items-center gap-1 cursor-pointer"
                            >
                                <Filter class="w-3.5 h-3.5" />
                                Filter
                            </button>

                            <button 
                                v-if="sectorsSearch || sectorsSectorFilter !== 'all' || sectorsDataStatusFilter !== 'all'"
                                @click="resetSectorsFilter" 
                                class="text-slate-400 hover:text-slate-200 text-xs underline cursor-pointer"
                            >
                                Reset
                            </button>
                        </div>
                    </div>

                    <!-- Table -->
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm text-slate-400">
                            <thead class="text-xs uppercase bg-[#0a0d0b] text-slate-500 border-b border-slate-800">
                                <tr>
                                    <th scope="col" class="px-5 py-4 font-medium">Emiten</th>
                                    <th scope="col" class="px-5 py-4 font-medium">Sektor & Sub-Industri</th>
                                    <th scope="col" class="px-5 py-4 font-medium">Status Audit Data Lake</th>
                                    <th scope="col" class="px-5 py-4 font-medium">EOD Stock Summary (DB)</th>
                                    <th scope="col" class="px-5 py-4 font-medium">Laporan Keuangan (XBRL)</th>
                                    <th scope="col" class="px-5 py-4 font-medium">Kepemilikan KSEI</th>
                                    <th scope="col" class="px-5 py-4 font-medium text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-800">
                                <tr v-for="stock in sectors_data?.emitens?.data" :key="stock.code" class="hover:bg-slate-800/30 transition-colors">
                                    <!-- Emiten Logo & Code -->
                                    <td class="px-5 py-4">
                                        <div class="flex items-center gap-3">
                                            <div class="w-8 h-8 rounded-lg bg-slate-800 border border-slate-700 flex items-center justify-center font-bold text-xs text-emerald-400 shrink-0 overflow-hidden">
                                                <img 
                                                    v-if="stock.logo_url" 
                                                    :src="stock.logo_url" 
                                                    :alt="stock.code" 
                                                    class="w-full h-full object-contain p-0.5"
                                                    @error="(e) => e.target.style.display = 'none'"
                                                />
                                                <span v-else>{{ stock.code.substring(0, 3) }}</span>
                                            </div>
                                            <div>
                                                <div class="font-bold text-white font-mono flex items-center gap-1.5">
                                                    {{ stock.code }}
                                                </div>
                                                <div class="text-xs text-slate-400 truncate max-w-[160px]" :title="stock.name">
                                                    {{ stock.name }}
                                                </div>
                                            </div>
                                        </div>
                                    </td>

                                    <!-- Sector -->
                                    <td class="px-5 py-4 text-xs">
                                        <div class="font-medium text-slate-300">{{ stock.sector || '-' }}</div>
                                        <div class="text-slate-500 truncate max-w-[140px] mt-0.5" :title="stock.sub_industry">
                                            {{ stock.sub_industry || '-' }}
                                        </div>
                                    </td>

                                    <!-- Audit Status Column -->
                                    <td class="px-5 py-4 whitespace-nowrap text-xs">
                                        <div v-if="stock.eod_rows_count > 0 && (stock.annual_count + stock.quarterly_count) > 0">
                                            <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-bold bg-emerald-500/10 text-emerald-400 border border-emerald-500/20">
                                                <CheckCircle class="w-3.5 h-3.5" />
                                                LENGKAP
                                            </span>
                                            <div v-if="!stock.ownership_count" class="text-[10px] text-amber-400/90 mt-1">
                                                ⚠️ Opsional: Belum ada KSEI
                                            </div>
                                        </div>
                                        <div v-else-if="stock.eod_rows_count > 0 || (stock.annual_count + stock.quarterly_count) > 0">
                                            <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-bold bg-amber-500/10 text-amber-400 border border-amber-500/20">
                                                <AlertTriangle class="w-3.5 h-3.5" />
                                                PARSIAL / KURANG
                                            </span>
                                            <div class="text-[10px] text-red-400 mt-1 font-medium">
                                                <span v-if="stock.eod_rows_count === 0">⚠️ Kurang EOD Excel </span>
                                                <span v-if="(stock.annual_count + stock.quarterly_count) === 0">⚠️ Kurang Laporan Keuangan</span>
                                            </div>
                                        </div>
                                        <div v-else>
                                            <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-bold bg-red-500/10 text-red-400 border border-red-500/20">
                                                <AlertCircle class="w-3.5 h-3.5" />
                                                KOSONG / RE-UPLOAD
                                            </span>
                                            <div class="text-[10px] text-red-400 mt-1">
                                                Perlu Sync / Upload File EOD
                                            </div>
                                        </div>
                                    </td>

                                    <!-- Date & Row Counts from EOD Excel -->
                                    <td class="px-5 py-4 whitespace-nowrap text-xs font-mono">
                                        <div class="flex items-center gap-1.5" v-if="stock.eod_rows_count > 0">
                                            <span class="text-emerald-400 font-bold">{{ new Date(stock.last_eod_date).toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' }) }}</span>
                                            <span class="px-1.5 py-0.5 rounded text-[10px] bg-slate-800 text-slate-300 border border-slate-700">
                                                {{ (stock.eod_rows_count || 0).toLocaleString('id-ID') }} baris
                                            </span>
                                        </div>
                                        <div v-else class="text-red-400 text-xs font-sans flex items-center gap-1">
                                            <AlertCircle class="w-3.5 h-3.5" />
                                            0 Baris (Belum Ada Data)
                                        </div>
                                    </td>

                                    <!-- Financial Records Count -->
                                    <td class="px-5 py-4 whitespace-nowrap text-xs">
                                        <div class="flex items-center gap-1.5" v-if="(stock.annual_count + stock.quarterly_count) > 0">
                                            <span class="px-2 py-0.5 rounded bg-blue-500/10 border border-blue-500/20 text-blue-400 font-mono font-medium">
                                                {{ stock.annual_count || 0 }} FY
                                            </span>
                                            <span class="px-2 py-0.5 rounded bg-purple-500/10 border border-purple-500/20 text-purple-400 font-mono font-medium">
                                                {{ stock.quarterly_count || 0 }} Q
                                            </span>
                                            <span class="text-[10px] text-slate-400 font-mono">({{ stock.last_financial_period || '-' }})</span>
                                        </div>
                                        <div v-else class="text-amber-400 text-xs flex items-center gap-1">
                                            <AlertTriangle class="w-3.5 h-3.5" />
                                            Belum Di-sync / Upload
                                        </div>
                                    </td>

                                    <!-- KSEI Ownership Data Count -->
                                    <td class="px-5 py-4 whitespace-nowrap text-xs">
                                        <div v-if="stock.ownership_count > 0" class="flex items-center gap-1 font-mono text-purple-300">
                                            <span class="px-2 py-0.5 rounded bg-purple-500/10 border border-purple-500/20 text-purple-400 font-bold">
                                                {{ stock.ownership_count }} Record
                                            </span>
                                        </div>
                                        <div v-else class="text-slate-500 text-xs">
                                            - (Belum Ada KSEI)
                                        </div>
                                    </td>

                                    <!-- Actions -->
                                    <td class="px-5 py-4 text-right whitespace-nowrap">
                                        <div class="flex items-center justify-end gap-1.5">
                                            <button 
                                                @click="openDetailModal(stock.code)" 
                                                title="Lihat Detail Isi Tabel Data Excel & Audit Kelengkapan"
                                                class="px-2.5 py-1 bg-emerald-500/10 hover:bg-emerald-500/20 text-emerald-400 border border-emerald-500/20 rounded text-xs font-medium transition-colors flex items-center gap-1 cursor-pointer"
                                            >
                                                <Eye class="w-3.5 h-3.5" />
                                                Detail Data
                                            </button>

                                            <!-- Hidden: Sync Lapkeu (Sectors API)
                                            <button 
                                                v-if="(stock.annual_count + stock.quarterly_count) === 0"
                                                @click="triggerSingleSync(stock.code)" 
                                                title="Sync API Sectors untuk ambil laporan keuangan"
                                                class="px-2 py-1 bg-amber-500/10 hover:bg-amber-500/20 text-amber-400 border border-amber-500/20 rounded text-xs font-medium transition-colors flex items-center gap-1 cursor-pointer"
                                            >
                                                <Zap class="w-3.5 h-3.5" />
                                                Sync Lapkeu
                                            </button>
                                            -->
                                        </div>
                                    </td>
                                </tr>

                                <tr v-if="!sectors_data?.emitens?.data || sectors_data.emitens.data.length === 0">
                                    <td colspan="7" class="px-6 py-12 text-center text-slate-500">
                                        <Database class="w-12 h-12 mx-auto mb-3 opacity-20" />
                                        Tidak ada data emiten yang cocok dengan filter audit.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <!-- Pagination -->
                    <div class="p-4 border-t border-slate-800 flex items-center justify-center gap-1" v-if="sectors_data?.emitens?.links && sectors_data.emitens.links.length > 3">
                        <template v-for="(link, index) in sectors_data.emitens.links" :key="index">
                            <Link 
                                v-if="link.url"
                                :href="link.url" 
                                v-html="link.label"
                                class="px-3 py-1 rounded text-xs transition-colors"
                                :class="link.active ? 'bg-emerald-500/20 text-emerald-500 font-medium' : 'text-slate-400 hover:bg-slate-800 hover:text-slate-200'"
                            />
                            <span 
                                v-else 
                                v-html="link.label"
                                class="px-3 py-1 rounded text-xs text-slate-600"
                            ></span>
                        </template>
                    </div>
                </div>
            </template>

            <!-- =================================================== -->
            <!-- TAB 3: UPLOAD BROKER SUMMARY (TAB FLOW DATA)       -->
            <!-- =================================================== -->
            <template v-else-if="activeTab === 'broker'">
                <div class="space-y-6">

                    <!-- ═══════════════════════════════════════════════════════════════ -->
                    <!-- PRIMARY: Sectors API Sync Card -->
                    <!-- ═══════════════════════════════════════════════════════════════ -->
                    <div class="bg-[#121614] border border-emerald-600/30 rounded-xl p-6 shadow-sm ring-1 ring-emerald-500/10">
                        <div class="flex items-center gap-3 mb-5 pb-4 border-b border-slate-800/80">
                            <div class="p-2.5 rounded-lg bg-emerald-500/15 text-emerald-400">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" /></svg>
                            </div>
                            <div class="flex-1">
                                <div class="flex items-center gap-2">
                                    <h3 class="text-base font-bold text-white">Sync Broker Summary — Invezgo API</h3>
                                    <span class="px-2 py-0.5 text-xs font-bold rounded-full bg-emerald-500/20 text-emerald-300 border border-emerald-500/30">FLOW UTAMA</span>
                                </div>
                                <p class="text-xs text-slate-400 mt-0.5">Ambil data broker summary otomatis dari <span class="text-emerald-400 font-medium">api.invezgo.com/analysis/summary/stock/</span> untuk semua ~900 emiten atau per-ticker. Scheduler harian aktif jam 18:30 WIB.</p>
                            </div>
                        </div>

                        <!-- Info bar -->
                        <div class="flex flex-wrap gap-3 mb-5">
                            <div class="flex items-center gap-2 text-xs bg-slate-800/60 rounded-lg px-3 py-2 border border-slate-700/50">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 text-emerald-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                                <span class="text-slate-300">Invezgo API Key Terkonfigurasi</span>
                            </div>
                            <div class="flex items-center gap-2 text-xs bg-slate-800/60 rounded-lg px-3 py-2 border border-slate-700/50">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 text-cyan-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" /></svg>
                                <span class="text-slate-300">Estimasi Sisa Kuota Invezgo:</span>
                                <span class="text-emerald-400 font-bold font-mono">{{ broker_stats?.invezgo_remaining == null ? '—' : Number(broker_stats.invezgo_remaining).toLocaleString('id-ID') }}</span>
                                <span class="text-slate-500 font-normal">/ {{ broker_stats?.invezgo_monthly_limit == null ? '—' : Number(broker_stats.invezgo_monthly_limit).toLocaleString('id-ID') }} (Estimasi terpakai: {{ broker_stats?.invezgo_used_this_month == null ? '—' : Number(broker_stats.invezgo_used_this_month).toLocaleString('id-ID') }})</span>
                            </div>
                            <div class="flex items-center gap-2 text-xs bg-slate-800/60 rounded-lg px-3 py-2 border border-slate-700/50">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 text-violet-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                                <span class="text-slate-300">Scheduler otomatis 18:30 WIB (hari kerja)</span>
                            </div>
                            <div class="flex items-center gap-2 text-xs bg-slate-800/60 rounded-lg px-3 py-2 border border-slate-700/50">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 text-amber-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M13 10V3L4 14h7v7l9-11h-7z" /></svg>
                                <span class="text-slate-300">Market Collected:</span>
                                <span class="text-emerald-400 font-bold" title="All Market (RG+NG+TN)">ALL: {{ Number(broker_stats?.all_market_rows ?? 0).toLocaleString('id-ID') }}</span>
                                <span class="text-slate-600">|</span>
                                <span class="text-blue-400 font-bold" title="Reguler">RG: {{ Number(broker_stats?.rg_market_rows ?? 0).toLocaleString('id-ID') }}</span>
                                <span class="text-slate-600">|</span>
                                <span class="text-amber-400 font-bold" title="Nego">NG: {{ Number(broker_stats?.ng_market_rows ?? 0).toLocaleString('id-ID') }}</span>
                                <span class="text-slate-600">|</span>
                                <span class="text-purple-400 font-bold" title="Tunai">TN: {{ Number(broker_stats?.tn_market_rows ?? 0).toLocaleString('id-ID') }}</span>
                            </div>
                        </div>

                        <form @submit.prevent="submitApiSync" class="space-y-4">
                            <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                                <div>
                                    <label class="block text-xs font-semibold text-slate-300 mb-1.5">
                                        Ticker Spesifik
                                        <span class="text-slate-500 font-normal ml-1">(kosong = semua)</span>
                                    </label>
                                    <input
                                        type="text"
                                        id="api-sync-ticker"
                                        v-model="apiSyncForm.ticker"
                                        placeholder="Contoh: ACES"
                                        maxlength="10"
                                        class="w-full bg-[#181d1a] border border-slate-700/80 rounded-lg px-3 py-2 text-sm text-white placeholder-slate-600 uppercase focus:outline-none focus:border-emerald-500 transition-colors"
                                    />
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-slate-300 mb-1.5">Pasar (Market)</label>
                                    <select
                                        id="api-sync-market"
                                        v-model="apiSyncForm.market"
                                        class="w-full bg-[#181d1a] border border-slate-700/80 rounded-lg px-3 py-2 text-sm text-white focus:outline-none focus:border-emerald-500 transition-colors"
                                    >
                                        <option value="RG">RG (Pasar Reguler - 1 Token/Emiten)</option>
                                        <option value="NG">NG (Pasar Nego - 1 Token/Emiten)</option>
                                        <option value="TN">TN (Pasar Tunai - 1 Token/Emiten)</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-slate-300 mb-1.5">Tanggal Mulai</label>
                                    <input
                                        type="date"
                                        id="api-sync-start"
                                        v-model="apiSyncForm.start"
                                        class="w-full bg-[#181d1a] border border-slate-700/80 rounded-lg px-3 py-2 text-sm text-white focus:outline-none focus:border-emerald-500 transition-colors"
                                    />
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-slate-300 mb-1.5">Tanggal Akhir</label>
                                    <input
                                        type="date"
                                        id="api-sync-end"
                                        v-model="apiSyncForm.end"
                                        class="w-full bg-[#181d1a] border border-slate-700/80 rounded-lg px-3 py-2 text-sm text-white focus:outline-none focus:border-emerald-500 transition-colors"
                                    />
                                </div>
                            </div>

                            <div class="flex flex-col sm:flex-row gap-4 items-start sm:items-center">
                                <label class="flex items-center gap-2.5 cursor-pointer select-none">
                                    <input
                                        type="checkbox"
                                        id="api-sync-fresh"
                                        v-model="apiSyncForm.fresh"
                                        class="w-4 h-4 rounded border-slate-600 bg-slate-800 text-emerald-500 focus:ring-emerald-500 focus:ring-offset-slate-900"
                                    />
                                    <span class="text-xs text-slate-300"><span class="text-amber-400 font-semibold">--fresh</span>: Hapus data lama untuk range yang dipilih sebelum re-fetch (untuk re-sync/koreksi data)</span>
                                </label>

                                <div class="flex gap-2 sm:ml-auto">
                                    <button
                                        type="button"
                                        @click="calculateToken"
                                        :disabled="estimatingTokens"
                                        class="px-4 py-2.5 bg-blue-600 hover:bg-blue-500 text-white font-medium rounded-lg transition-colors flex items-center gap-2 text-sm shadow-md"
                                    >
                                        <svg v-if="estimatingTokens" xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" /></svg>
                                        <svg v-else xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 14h.01M12 14h.01M15 11h.01M12 11h.01M9 11h.01M7 21h10a2 2 0 002-2V5a2 2 0 00-2-2H7a2 2 0 00-2 2v14a2 2 0 002 2z" /></svg>
                                        {{ estimatingTokens ? 'Menghitung...' : 'Cek Estimasi Token' }}
                                    </button>
                                    <button
                                        type="button"
                                        @click="apiSyncForm.ticker = ''; apiSyncForm.start = ''; apiSyncForm.end = ''; apiSyncForm.fresh = false; tokenEstimation = null;"
                                        class="px-4 py-2.5 bg-slate-800 hover:bg-slate-700 text-slate-300 font-medium rounded-lg transition-colors flex items-center gap-2 text-sm"
                                    >
                                        Reset
                                    </button>
                                    <button
                                        type="submit"
                                        :disabled="apiSyncForm.processing || apiSyncLoading"
                                        id="btn-api-sync-broker"
                                        class="px-6 py-2.5 bg-emerald-600 hover:bg-emerald-500 text-white font-bold rounded-lg transition-colors flex items-center gap-2 disabled:opacity-50 text-sm shadow-md"
                                    >
                                        <svg v-if="apiSyncForm.processing || apiSyncLoading" xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" /></svg>
                                        <svg v-else xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" /></svg>
                                        {{ (apiSyncForm.processing || apiSyncLoading) ? 'Proses Sync...' : (apiSyncForm.ticker ? `Sync ${apiSyncForm.ticker || 'Ticker'}` : 'Sync Semua Emiten (Background)') }}
                                    </button>
                                </div>
                            </div>

                            <!-- Token Estimation Result -->
                            <div v-if="tokenEstimation" class="mt-4 p-4 bg-slate-800/80 border border-slate-700 rounded-lg text-sm">
                                <div class="flex items-center justify-between mb-3">
                                    <h4 class="font-bold text-slate-200">Hasil Estimasi Penarikan API</h4>
                                    <span v-if="tokenEstimation.total_token_cost <= tokenEstimation.token_remaining" class="px-2 py-0.5 bg-emerald-500/20 text-emerald-400 border border-emerald-500/30 rounded text-xs font-bold">Estimasi Kuota Cukup</span>
                                    <span v-else class="px-2 py-0.5 bg-red-500/20 text-red-400 border border-red-500/30 rounded text-xs font-bold">Estimasi Kuota Tidak Cukup</span>
                                </div>
                                <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
                                    <div>
                                        <div class="text-xs text-slate-400 mb-1">Total Target Hari</div>
                                        <div class="font-semibold text-slate-200">{{ Number(tokenEstimation.total_tasks).toLocaleString('id-ID') }} <span class="text-xs font-normal text-slate-500">task</span></div>
                                    </div>
                                    <div>
                                        <div class="text-xs text-slate-400 mb-1">Data Kosong (Ditarik)</div>
                                        <div class="font-semibold text-emerald-400">{{ Number(tokenEstimation.missing_tasks).toLocaleString('id-ID') }} <span class="text-xs font-normal text-slate-500">task</span></div>
                                    </div>
                                    <div>
                                        <div class="text-xs text-slate-400 mb-1">Token Cost (Per Task)</div>
                                        <div class="font-semibold text-amber-400">{{ tokenEstimation.cost_per_task }} <span class="text-xs font-normal text-slate-500">token</span></div>
                                    </div>
                                    <div class="bg-slate-900/50 p-2 rounded border border-slate-800 -mt-2">
                                        <div class="text-xs text-slate-400 mb-1">Total Biaya Token</div>
                                        <div class="font-bold text-lg text-white">{{ Number(tokenEstimation.total_token_cost).toLocaleString('id-ID') }}</div>
                                    </div>
                                </div>
                            </div>

                            <!-- Backfill Hint -->
                            <div class="mt-2 p-3 rounded-lg bg-violet-500/10 border border-violet-500/20 text-xs text-violet-300">
                                <span class="font-semibold text-violet-200">💡 Info Tambahan:</span>
                                Tarik data panjang (misal 1 tahun) ke belakang, sistem secara cerdas akan menskip data yang sudah ada di lokal dan hanya menggunakan token untuk mengisi yang bolong saja. Gunakan tombol "Cek Estimasi Token" untuk menghitung biayanya secara akurat sebelum menekan "Sync".
                            </div>
                        </form>
                    </div>

                    <!-- Fallback: Upload Excel Manual (Collapsible) -->
                    <div class="bg-[#121614] border border-slate-700/50 rounded-xl overflow-hidden shadow-sm">
                        <button
                            @click="isExcelFallbackOpen = !isExcelFallbackOpen"
                            class="w-full flex items-center justify-between p-4 bg-[#151a17] hover:bg-[#191f1b] transition-colors text-left"
                        >
                            <div class="flex items-center gap-2 text-slate-400 font-medium text-sm">
                                <Upload class="w-4 h-4" />
                                Upload Excel Manual (Fallback — Stockbit Format)
                                <span class="px-2 py-0.5 text-xs font-semibold rounded-full bg-slate-700/60 text-slate-400 border border-slate-600/40">FALLBACK</span>
                            </div>
                            <div class="flex items-center gap-1 text-xs text-slate-500">
                                <span>{{ isExcelFallbackOpen ? 'Tutup' : 'Tampilkan' }}</span>
                                <ChevronDown v-if="!isExcelFallbackOpen" class="w-4 h-4" />
                                <ChevronUp v-else class="w-4 h-4" />
                            </div>
                        </button>

                        <div v-if="isExcelFallbackOpen" class="p-6 border-t border-slate-800/80">
                            <p class="text-xs text-slate-500 mb-4">Gunakan ini hanya jika Sectors API down atau data tidak tersedia. File Excel format Stockbit (.xlsx, .csv) per-emiten per-tanggal.</p>

                            <div v-if="brokerUploadError" class="mb-4 bg-red-500/10 border border-red-500/20 text-red-500 px-4 py-3 rounded-lg text-sm flex items-center gap-2">
                                <AlertCircle class="w-5 h-5 shrink-0" />
                                {{ brokerUploadError }}
                            </div>

                            <form @submit.prevent="submitBrokerUpload" class="flex flex-col md:flex-row gap-4 items-end">
                                <div class="w-full md:w-1/4">
                                    <label class="block text-xs font-semibold text-slate-300 mb-2">Tanggal Default</label>
                                    <input
                                        type="date"
                                        v-model="brokerForm.date"
                                        class="w-full bg-[#181d1a] border border-slate-700/80 rounded-lg px-3 py-2 text-sm text-white focus:outline-none focus:border-cyan-500"
                                    />
                                </div>
                                <div class="w-full md:w-1/4">
                                    <label class="block text-xs font-semibold text-slate-300 mb-2">Pasar (Market)</label>
                                    <select
                                        v-model="brokerForm.market"
                                        class="w-full bg-[#181d1a] border border-slate-700/80 rounded-lg px-3 py-2 text-sm text-white focus:outline-none focus:border-cyan-500"
                                    >
                                        <option value="RG">RG (Reguler Only)</option>
                                        <option value="NG">NG (Nego Only)</option>
                                        <option value="TN">TN (Tunai Only)</option>
                                    </select>
                                </div>
                                <div class="w-full md:flex-1">
                                    <label class="block text-xs font-semibold text-slate-300 mb-2">File Excel / CSV</label>
                                    <input
                                        type="file"
                                        id="broker-file-upload"
                                        @change="handleBrokerFileChange"
                                        accept=".xlsx,.xls,.csv"
                                        class="w-full bg-[#181d1a] border border-slate-700/80 rounded-lg px-3 py-1.5 text-sm text-slate-300 file:mr-4 file:py-1 file:px-3 file:rounded-md file:border-0 file:text-xs file:font-semibold file:bg-cyan-500/20 file:text-cyan-400 hover:file:bg-cyan-500/30 cursor-pointer"
                                    />
                                </div>
                                <button
                                    type="submit"
                                    :disabled="brokerForm.processing"
                                    class="w-full md:w-auto px-6 py-2.5 bg-cyan-600 hover:bg-cyan-500 text-white font-bold rounded-lg transition-colors flex items-center justify-center gap-2 disabled:opacity-50 text-sm shadow-md whitespace-nowrap"
                                >
                                    <Upload class="w-4 h-4 shrink-0" />
                                    {{ brokerForm.processing ? 'Proses...' : 'Upload Excel' }}
                                </button>
                            </form>
                        </div>
                    </div>

                    <!-- Petunjuk & Format Kolom Broker Summary Card (Toggleable) -->
                    <div class="bg-[#121614] border border-slate-800 rounded-xl overflow-hidden shadow-sm">
                        <button

                            @click="isGuideOpen = !isGuideOpen"
                            class="w-full flex items-center justify-between p-4 bg-[#151a17] hover:bg-[#191f1b] transition-colors text-left"
                        >
                            <div class="flex items-center gap-2 text-emerald-400 font-bold text-sm">
                                <CheckCircle class="w-4 h-4" />
                                Format & Nama Kolom Header Excel Broker Summary Yang Didukung
                            </div>
                            <div class="flex items-center gap-2 text-xs text-slate-400 font-medium">
                                <span>{{ isGuideOpen ? 'Tutup Petunjuk' : 'Lihat Petunjuk Format Kolom' }}</span>
                                <ChevronDown v-if="!isGuideOpen" class="w-4 h-4 text-slate-400" />
                                <ChevronUp v-else class="w-4 h-4 text-emerald-400" />
                            </div>
                        </button>
                        
                        <div v-if="isGuideOpen" class="p-6 border-t border-slate-800/80 bg-[#121614]">
                            <p class="text-xs text-slate-400 mb-4">Sistem mendukung berbagai nama variabel header kolom di bawah ini secara otomatis (case-insensitive):</p>
                            
                            <div class="overflow-x-auto">
                                <table class="w-full text-left text-xs border-collapse">
                                    <thead>
                                        <tr class="bg-[#181d1a] border-b border-slate-800 text-slate-300">
                                            <th class="p-3 font-semibold">Nama Kolom (Database)</th>
                                            <th class="p-3 font-semibold">Variabel Header Kolom Excel Yang Diterima</th>
                                            <th class="p-3 font-semibold">Deskripsi / Contoh Isi</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-800/60 text-slate-300">
                                        <tr>
                                            <td class="p-3 font-mono font-bold text-cyan-400">kode</td>
                                            <td class="p-3 font-mono text-slate-400">kode, stock_code, kode_saham, ticker, emiten</td>
                                            <td class="p-3">Kode ticker emiten (contoh: <code class="text-amber-300">ACES</code>)</td>
                                        </tr>
                                        <tr>
                                            <td class="p-3 font-mono font-bold text-cyan-400">date</td>
                                            <td class="p-3 font-mono text-slate-400">date, tanggal, tanggal_perdagangan, last_trading_date</td>
                                            <td class="p-3">Tanggal perdagangan (contoh: <code class="text-amber-300">2026-09-15</code>)</td>
                                        </tr>
                                        <tr>
                                            <td class="p-3 font-mono font-bold text-cyan-400">broker_code</td>
                                            <td class="p-3 font-mono text-slate-400">broker_code, broker, kode_broker, by, sl, buy, sell</td>
                                            <td class="p-3">Kode 2 huruf Broker (contoh: <code class="text-amber-300">KZ, BR, BK, BB</code>)</td>
                                        </tr>
                                        <tr>
                                            <td class="p-3 font-mono font-bold text-emerald-400">buy_value</td>
                                            <td class="p-3 font-mono text-slate-400">buy_value, b_val, bval, buy_val, nilai_beli</td>
                                            <td class="p-3">Nilai beli broker dalam Rupiah / format Stockbit (<code class="text-amber-300">1.5B</code> / <code class="text-amber-300">585.5M</code>)</td>
                                        </tr>
                                        <tr>
                                            <td class="p-3 font-mono font-bold text-emerald-400">buy_lot</td>
                                            <td class="p-3 font-mono text-slate-400">buy_lot, b_lot, blot, lot_beli</td>
                                            <td class="p-3">Volume lot beli broker / format Stockbit (<code class="text-amber-300">43.8K</code> / <code class="text-amber-300">16.6K</code>)</td>
                                        </tr>
                                        <tr>
                                            <td class="p-3 font-mono font-bold text-emerald-400">buy_freq</td>
                                            <td class="p-3 font-mono text-slate-400">buy_freq, b_freq, bfreq, frekuensi_beli</td>
                                            <td class="p-3">Frekuensi transaksi beli (contoh: <code class="text-amber-300">365</code>)</td>
                                        </tr>
                                        <tr>
                                            <td class="p-3 font-mono font-bold text-emerald-400">buy_avg</td>
                                            <td class="p-3 font-mono text-slate-400">buy_avg, b_avg, bavg, harga_beli</td>
                                            <td class="p-3">Harga rata-rata beli (contoh: <code class="text-amber-300">353</code>)</td>
                                        </tr>
                                        <tr>
                                            <td class="p-3 font-mono font-bold text-rose-400">sell_value</td>
                                            <td class="p-3 font-mono text-slate-400">sell_value, s_val, sval, sell_val, nilai_jual</td>
                                            <td class="p-3">Nilai jual broker dalam Rupiah / format Stockbit (<code class="text-amber-300">2.2B</code> / <code class="text-amber-300">477.6M</code>)</td>
                                        </tr>
                                        <tr>
                                            <td class="p-3 font-mono font-bold text-rose-400">sell_lot</td>
                                            <td class="p-3 font-mono text-slate-400">sell_lot, s_lot, slot, lot_jual</td>
                                            <td class="p-3">Volume lot jual broker / format Stockbit (<code class="text-amber-300">62K</code> / <code class="text-amber-300">13.4K</code>)</td>
                                        </tr>
                                        <tr>
                                            <td class="p-3 font-mono font-bold text-rose-400">sell_freq</td>
                                            <td class="p-3 font-mono text-slate-400">sell_freq, s_freq, sfreq, frekuensi_jual</td>
                                            <td class="p-3">Frekuensi transaksi jual (contoh: <code class="text-amber-300">300</code>)</td>
                                        </tr>
                                        <tr>
                                            <td class="p-3 font-mono font-bold text-rose-400">sell_avg</td>
                                            <td class="p-3 font-mono text-slate-400">sell_avg, s_avg, savg, harga_jual</td>
                                            <td class="p-3">Harga rata-rata jual (contoh: <code class="text-amber-300">355</code>)</td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <!-- KPI Stats Cards for Broker Summary -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                        <div class="bg-[#121614] border border-slate-800 rounded-xl p-5 shadow-sm flex items-center gap-4">
                            <div class="p-3 bg-blue-500/10 rounded-lg text-blue-400">
                                <Database class="w-6 h-6" />
                            </div>
                            <div>
                                <p class="text-xs text-slate-400 font-medium">Total Master Emiten</p>
                                <h3 class="text-xl font-bold text-white mt-0.5 font-mono">{{ broker_stats?.total_stocks || 0 }}</h3>
                                <p class="text-[11px] text-slate-500 mt-0.5">Seluruh emiten terdaftar</p>
                            </div>
                        </div>

                        <div class="bg-[#121614] border border-slate-800 rounded-xl p-5 shadow-sm flex items-center gap-4">
                            <div class="p-3 bg-emerald-500/10 rounded-lg text-emerald-400">
                                <CheckCircle class="w-6 h-6" />
                            </div>
                            <div>
                                <p class="text-xs text-slate-400 font-medium">Lengkap 1 Tahun (≥200 Hari)</p>
                                <h3 class="text-xl font-bold text-emerald-400 mt-0.5 font-mono">{{ broker_stats?.complete_stocks || 0 }}</h3>
                                <p class="text-[11px] text-emerald-500/80 mt-0.5">Siap diuji & sinkron</p>
                            </div>
                        </div>

                        <div class="bg-[#121614] border border-slate-800 rounded-xl p-5 shadow-sm flex items-center gap-4">
                            <div class="p-3 bg-amber-500/10 rounded-lg text-amber-400">
                                <Clock class="w-6 h-6" />
                            </div>
                            <div>
                                <p class="text-xs text-slate-400 font-medium">Parsial (1 - 199 Hari)</p>
                                <h3 class="text-xl font-bold text-amber-400 mt-0.5 font-mono">{{ broker_stats?.partial_stocks || 0 }}</h3>
                                <p class="text-[11px] text-amber-500/80 mt-0.5">Perlu backfill lanjutan</p>
                            </div>
                        </div>

                        <div class="bg-[#121614] border border-slate-800 rounded-xl p-5 shadow-sm flex items-center gap-4">
                            <div class="p-3 bg-rose-500/10 rounded-lg text-rose-400">
                                <AlertTriangle class="w-6 h-6" />
                            </div>
                            <div>
                                <p class="text-xs text-slate-400 font-medium">Belum Ada Data (0 Hari)</p>
                                <h3 class="text-xl font-bold text-rose-400 mt-0.5 font-mono">{{ broker_stats?.empty_stocks || 0 }}</h3>
                                <p class="text-[11px] text-rose-500/80 mt-0.5">Menunggu penarikan API</p>
                            </div>
                        </div>
                    </div>

                    <!-- Data Table Preview Hasil Upload Broker Summary (Base Emiten) Card -->
                    <div class="bg-[#121614] border border-slate-800 rounded-xl p-6 shadow-sm space-y-4">
                        <div class="flex flex-col md:flex-row items-start md:items-center justify-between gap-4 pb-4 border-b border-slate-800/80">
                            <div>
                                <h4 class="text-sm font-bold text-white flex items-center gap-2">
                                    <Database class="w-4 h-4 text-cyan-400" />
                                    Daftar Kelengkapan Broker Summary Per Emiten
                                </h4>
                                <p class="text-xs text-slate-400">Status kelengkapan riwayat transaksi Broker Summary per-emiten di database.</p>
                            </div>
                            
                            <!-- Search & Filters Bar -->
                            <div class="flex flex-wrap items-center gap-2 w-full md:w-auto">
                                <div class="relative flex-1 sm:w-56">
                                    <Search class="w-4 h-4 absolute left-3 top-2.5 text-slate-500" />
                                    <input 
                                        type="text" 
                                        v-model="brokerSearch" 
                                        @keyup.enter="applyBrokerFilter"
                                        placeholder="Cari Ticker / Nama..." 
                                        class="w-full bg-[#181d1a] border border-slate-700/80 rounded-lg pl-9 pr-3 py-1.5 text-xs text-white focus:outline-none focus:border-cyan-500"
                                    />
                                </div>

                                <select
                                    v-model="brokerStatusFilter"
                                    @change="applyBrokerFilter"
                                    class="bg-[#181d1a] border border-slate-700/80 rounded-lg px-2.5 py-1.5 text-xs text-slate-300 focus:outline-none focus:border-cyan-500"
                                >
                                    <option value="all">Semua Status</option>
                                    <option value="complete">Lengkap 1 Tahun (≥200 Hari)</option>
                                    <option value="partial">Parsial (1 - 199 Hari)</option>
                                    <option value="empty">Belum Ada Data (0 Hari)</option>
                                </select>

                                <select
                                    v-model="brokerSectorFilter"
                                    @change="applyBrokerFilter"
                                    class="bg-[#181d1a] border border-slate-700/80 rounded-lg px-2.5 py-1.5 text-xs text-slate-300 focus:outline-none focus:border-cyan-500 max-w-[140px]"
                                >
                                    <option value="all">Semua Sektor</option>
                                    <option v-for="sec in (sectors_data?.sector_list || [])" :key="sec" :value="sec">{{ sec }}</option>
                                </select>

                                <button 
                                    @click="applyBrokerFilter"
                                    class="px-3 py-1.5 bg-cyan-600 hover:bg-cyan-500 text-white text-xs font-semibold rounded-lg transition-colors flex items-center gap-1"
                                >
                                    Filter
                                </button>
                                <button 
                                    @click="resetBrokerFilter"
                                    class="px-2.5 py-1.5 bg-slate-800 hover:bg-slate-700 text-slate-400 hover:text-white text-xs rounded-lg transition-colors"
                                    title="Reset Filter"
                                >
                                    Reset
                                </button>
                            </div>
                        </div>

                        <!-- Table Base Emiten -->
                        <div class="overflow-x-auto">
                            <table class="w-full text-left text-xs border-collapse">
                                <thead>
                                    <tr class="bg-[#181d1a] border-b border-slate-800 text-slate-400 font-mono uppercase text-[11px]">
                                        <th class="p-3 w-10 text-center">#</th>
                                        <th class="p-3">Emiten</th>
                                        <th class="p-3">Sektor</th>
                                        <th class="p-3 text-center">Status Kelengkapan</th>
                                        <th class="p-3 text-center">Rentang Tanggal Data</th>
                                        <th class="p-3 text-center">Hari Bursa</th>
                                        <th class="p-3 text-right">Total Baris Broker</th>
                                        <th class="p-3 text-center">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-800/60 font-mono text-slate-300">
                                    <tr v-for="(b, idx) in (broker_data?.data || [])" :key="b.code" class="hover:bg-slate-800/30 transition-colors">
                                        <td class="p-3 text-slate-500 text-center">{{ ((broker_data?.current_page || 1) - 1) * (broker_data?.per_page || 15) + idx + 1 }}</td>
                                        <td class="p-3 font-sans">
                                            <div class="flex items-center gap-2.5">
                                                <div class="w-7 h-7 rounded-lg bg-[#1a211d] border border-slate-700/50 flex items-center justify-center overflow-hidden shrink-0">
                                                    <img v-if="b.logo_url" :src="b.logo_url" :alt="b.code" class="w-full h-full object-contain p-0.5" @error="$event.target.style.display='none'" />
                                                    <span v-else class="text-[10px] font-bold text-slate-400 font-mono">{{ b.code ? b.code.substring(0, 2) : '??' }}</span>
                                                </div>
                                                <div>
                                                    <div class="font-bold font-mono text-amber-300 text-sm flex items-center gap-1.5">
                                                        {{ b.code }}
                                                    </div>
                                                    <div class="text-xs text-slate-200 font-medium line-clamp-1">{{ b.stock_name || b.code }}</div>
                                                    <div class="text-[10px] text-slate-400">{{ b.sub_industry || '—' }}</div>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="p-3 font-sans">
                                            <span class="px-2 py-0.5 rounded text-[11px] bg-slate-800/80 text-slate-300 border border-slate-700/50">
                                                {{ b.stock_sector || 'General' }}
                                            </span>
                                        </td>
                                        <td class="p-3 text-center">
                                            <span 
                                                v-if="b.status_kelengkapan === 'complete'" 
                                                class="px-2.5 py-1 rounded-full text-[11px] font-bold bg-emerald-500/20 text-emerald-400 border border-emerald-500/30 inline-flex items-center gap-1"
                                            >
                                                <CheckCircle class="w-3 h-3" />
                                                Lengkap 1 Tahun
                                            </span>
                                            <span 
                                                v-else-if="b.status_kelengkapan === 'partial'" 
                                                class="px-2.5 py-1 rounded-full text-[11px] font-bold bg-amber-500/20 text-amber-400 border border-amber-500/30 inline-flex items-center gap-1"
                                            >
                                                <Clock class="w-3 h-3" />
                                                Parsial ({{ b.trading_days }} Hari)
                                            </span>
                                            <span 
                                                v-else 
                                                class="px-2.5 py-1 rounded-full text-[11px] font-medium bg-slate-800 text-slate-500 border border-slate-700/50 inline-flex items-center gap-1"
                                            >
                                                <AlertCircle class="w-3 h-3" />
                                                Belum Ada Data
                                            </span>
                                        </td>
                                        <td class="p-3 text-center whitespace-nowrap">
                                            <span v-if="b.min_date && b.max_date" class="text-slate-300 text-xs font-mono">
                                                {{ String(b.min_date).substring(0, 10) }} <span class="text-slate-500">→</span> {{ String(b.max_date).substring(0, 10) }}
                                            </span>
                                            <span v-else class="text-slate-600">—</span>
                                        </td>
                                        <td class="p-3 text-center">
                                            <span :class="b.trading_days > 0 ? 'text-white font-bold' : 'text-slate-600'">
                                                {{ b.trading_days ? b.trading_days + ' Hari' : '0' }}
                                            </span>
                                        </td>
                                        <td class="p-3 text-right">
                                            <span :class="b.total_rows > 0 ? 'text-cyan-300 font-bold' : 'text-slate-600'">
                                                {{ b.total_rows ? Number(b.total_rows).toLocaleString('id-ID') + ' baris' : '—' }}
                                            </span>
                                        </td>
                                        <td class="p-3 text-center whitespace-nowrap">
                                            <div class="flex items-center justify-center gap-2">
                                                <button 
                                                    @click="openBrokerEmitenModal(b.code)"
                                                    class="px-3 py-1.5 bg-cyan-500/20 hover:bg-cyan-500/30 text-cyan-400 text-xs font-bold rounded-lg transition-colors flex items-center gap-1.5 border border-cyan-500/30 shadow-sm"
                                                    title="Lihat Rincian Riwayat Transaksi Broker Emiten Ini"
                                                >
                                                    <Eye class="w-3.5 h-3.5" />
                                                    Rincian Data
                                                </button>
                                                <button 
                                                    v-if="b.total_rows > 0"
                                                    @click="confirmDeleteAllBrokerSummary(b.code)"
                                                    class="p-1.5 bg-red-500/10 hover:bg-red-500/20 text-red-400 rounded-lg transition-colors border border-red-500/20"
                                                    title="Hapus Seluruh Data Broker Emiten Ini"
                                                >
                                                    <Trash2 class="w-3.5 h-3.5" />
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                    <tr v-if="!broker_data?.data || broker_data.data.length === 0">
                                        <td colspan="8" class="p-8 text-center text-slate-500 italic">Tidak ada data emiten yang cocok dengan filter.</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        <!-- Pagination Links -->
                        <div class="mt-4 pt-4 border-t border-slate-800 flex items-center justify-center gap-1" v-if="broker_data?.links && broker_data.links.length > 3">
                            <template v-for="(link, idx) in broker_data.links" :key="idx">
                                <Link 
                                    v-if="link.url"
                                    :href="link.url" 
                                    v-html="link.label"
                                    class="px-3 py-1 rounded text-xs transition-colors"
                                    :class="link.active ? 'bg-cyan-500/20 text-cyan-400 font-medium' : 'text-slate-400 hover:bg-slate-800 hover:text-slate-200'"
                                />
                                <span 
                                    v-else 
                                    v-html="link.label"
                                    class="px-3 py-1 rounded text-xs text-slate-600"
                                ></span>
                            </template>
                        </div>
                    </div>

                    <!-- =================================================== -->
                    <!-- MODAL DETAIL EMITEN BROKER SUMMARY (BASE EMITEN)    -->
                    <!-- =================================================== -->
                    <div v-if="isBrokerEmitenModalOpen" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/80 backdrop-blur-sm overflow-y-auto">
                        <div class="bg-[#121614] border border-slate-800 rounded-2xl w-full max-w-5xl overflow-hidden shadow-2xl my-8">
                            <!-- Modal Header -->
                            <div class="p-6 border-b border-slate-800/80 bg-[#161b18] flex items-center justify-between">
                                <div class="flex items-center gap-3">
                                    <div class="w-10 h-10 rounded-xl bg-cyan-500/10 border border-cyan-500/30 flex items-center justify-center text-cyan-400 font-mono font-bold text-base">
                                        {{ selectedBrokerEmiten?.emiten?.code || '...' }}
                                    </div>
                                    <div>
                                        <h3 class="text-lg font-bold text-white flex items-center gap-2">
                                            Rincian Broker Summary: {{ selectedBrokerEmiten?.emiten?.code }}
                                            <span 
                                                v-if="selectedBrokerEmiten?.stats?.status_kelengkapan === 'complete'" 
                                                class="text-xs px-2.5 py-0.5 rounded-full bg-emerald-500/20 text-emerald-400 font-sans font-bold"
                                            >
                                                Lengkap 1 Tahun
                                            </span>
                                            <span 
                                                v-else-if="selectedBrokerEmiten?.stats?.status_kelengkapan === 'partial'" 
                                                class="text-xs px-2.5 py-0.5 rounded-full bg-amber-500/20 text-amber-400 font-sans font-bold"
                                            >
                                                Parsial ({{ selectedBrokerEmiten?.stats?.trading_days }} Hari)
                                            </span>
                                            <span 
                                                v-else 
                                                class="text-xs px-2.5 py-0.5 rounded-full bg-slate-800 text-slate-500 font-sans font-medium"
                                            >
                                                Belum Ada Data
                                            </span>
                                        </h3>
                                        <p class="text-xs text-slate-400">{{ selectedBrokerEmiten?.emiten?.name }} · {{ selectedBrokerEmiten?.emiten?.sector }} ({{ selectedBrokerEmiten?.emiten?.sub_industry }})</p>
                                    </div>
                                </div>

                                <button 
                                    @click="closeBrokerEmitenModal"
                                    class="p-2 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-400 hover:text-white transition-colors"
                                >
                                    <X class="w-5 h-5" />
                                </button>
                            </div>

                            <!-- Modal Body -->
                            <div class="p-6 max-h-[75vh] overflow-y-auto space-y-6">
                                <div v-if="isLoadingBrokerEmiten" class="py-12 text-center text-slate-400 flex flex-col items-center justify-center gap-3">
                                    <RefreshCw class="w-8 h-8 animate-spin text-cyan-400" />
                                    <p class="text-sm font-semibold">Memuat rincian data emiten...</p>
                                </div>

                                <div v-else-if="selectedBrokerEmiten" class="space-y-6">
                                    <!-- Stats Overview Grid in Modal -->
                                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 font-mono">
                                        <div class="bg-[#181d1a] border border-slate-800 rounded-xl p-3.5">
                                            <p class="text-[11px] text-slate-400 font-sans">Total Hari Bursa</p>
                                            <p class="text-lg font-bold text-white mt-1">{{ selectedBrokerEmiten.stats?.trading_days || 0 }} Hari</p>
                                        </div>
                                        <div class="bg-[#181d1a] border border-slate-800 rounded-xl p-3.5">
                                            <p class="text-[11px] text-slate-400 font-sans">Total Baris Data</p>
                                            <p class="text-lg font-bold text-cyan-400 mt-1">{{ Number(selectedBrokerEmiten.stats?.total_rows || 0).toLocaleString('id-ID') }}</p>
                                        </div>
                                        <div class="bg-[#181d1a] border border-slate-800 rounded-xl p-3.5">
                                            <p class="text-[11px] text-slate-400 font-sans">Rentang Tanggal</p>
                                            <p class="text-xs font-bold text-amber-300 mt-1.5 truncate">
                                                {{ selectedBrokerEmiten.stats?.min_date ? String(selectedBrokerEmiten.stats.min_date).substring(0, 10) : '—' }} → {{ selectedBrokerEmiten.stats?.max_date ? String(selectedBrokerEmiten.stats.max_date).substring(0, 10) : '—' }}
                                            </p>
                                        </div>
                                        <div class="bg-[#181d1a] border border-slate-800 rounded-xl p-3.5">
                                            <p class="text-[11px] text-slate-400 font-sans">Total Nilai Akumulasi</p>
                                            <p class="text-sm font-bold text-emerald-400 mt-1.5">{{ fmtVal(selectedBrokerEmiten.stats?.total_buy_val) }}</p>
                                        </div>
                                    </div>

                                    <!-- Riwayat Tanggal Transaksi Table -->
                                    <div class="border border-slate-800 rounded-xl overflow-hidden bg-[#181d1a]">
                                        <div class="p-3.5 border-b border-slate-800 bg-[#151a17] flex items-center justify-between">
                                            <span class="text-xs font-bold text-slate-300 flex items-center gap-2">
                                                <Layers class="w-4 h-4 text-cyan-400" />
                                                Riwayat Sesi Bursa ({{ selectedBrokerEmiten.history?.length || 0 }} Tanggal)
                                            </span>
                                            <span class="text-[11px] text-slate-500">Klik "Lihat Detail" untuk memeriksa Top Buyer / Seller</span>
                                        </div>

                                        <div class="max-h-[350px] overflow-y-auto">
                                            <table class="w-full text-xs font-mono text-left">
                                                <thead class="sticky top-0 bg-[#161b18] border-b border-slate-800 text-slate-400 uppercase text-[10px]">
                                                    <tr>
                                                        <th class="p-2.5">Tanggal</th>
                                                        <th class="p-2.5 text-center">Broker Aktif</th>
                                                        <th class="p-2.5 text-right text-emerald-400">Total Beli</th>
                                                        <th class="p-2.5 text-right text-rose-400">Total Jual</th>
                                                        <th class="p-2.5 text-right text-slate-300">Volume Lot Beli</th>
                                                        <th class="p-2.5 text-center">Aksi</th>
                                                    </tr>
                                                </thead>
                                                <tbody class="divide-y divide-slate-800/60 text-slate-300">
                                                    <tr v-for="h in (selectedBrokerEmiten.history || [])" :key="h.date" class="hover:bg-slate-800/40">
                                                        <td class="p-2.5 font-bold text-white">{{ String(h.date).substring(0, 10) }}</td>
                                                        <td class="p-2.5 text-center">
                                                            <span class="px-2 py-0.5 rounded bg-cyan-500/20 text-cyan-400 font-bold text-[11px]">
                                                                {{ h.total_brokers }} Broker
                                                            </span>
                                                        </td>
                                                        <td class="p-2.5 text-right text-emerald-400 font-bold">{{ fmtVal(h.total_buy_val) }}</td>
                                                        <td class="p-2.5 text-right text-rose-400 font-bold">{{ fmtVal(h.total_sell_val) }}</td>
                                                        <td class="p-2.5 text-right text-slate-400">{{ fmtVal(h.total_buy_lot) }} Lot</td>
                                                        <td class="p-2.5 text-center whitespace-nowrap">
                                                            <div class="flex items-center justify-center gap-1.5">
                                                                <button 
                                                                    @click="openBrokerModal(selectedBrokerEmiten.emiten.code, h.date)"
                                                                    class="px-2.5 py-1 bg-cyan-500/20 hover:bg-cyan-500/30 text-cyan-400 rounded text-[11px] font-bold transition-colors flex items-center gap-1"
                                                                >
                                                                    <Eye class="w-3 h-3" />
                                                                    Top Broker
                                                                </button>
                                                                <button 
                                                                    @click="confirmDeleteBrokerSummary(selectedBrokerEmiten.emiten.code, h.date)"
                                                                    class="p-1 bg-red-500/10 hover:bg-red-500/20 text-red-400 rounded transition-colors"
                                                                    title="Hapus Tanggal Ini"
                                                                >
                                                                    <Trash2 class="w-3 h-3" />
                                                                </button>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                    <tr v-if="!selectedBrokerEmiten.history || selectedBrokerEmiten.history.length === 0">
                                                        <td colspan="6" class="p-6 text-center text-slate-500 italic">Belum ada riwayat transaksi broker untuk emiten ini.</td>
                                                    </tr>
                                                </tbody>
                                            </table>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Modal Footer -->
                            <div class="p-4 border-t border-slate-800 bg-[#161b18] flex items-center justify-between">
                                <button 
                                    v-if="selectedBrokerEmiten?.stats?.total_rows > 0"
                                    @click="confirmDeleteAllBrokerSummary(selectedBrokerEmiten.emiten.code)"
                                    class="px-4 py-2 bg-red-500/10 hover:bg-red-500/20 text-red-400 font-semibold text-xs rounded-lg transition-colors flex items-center gap-1.5 border border-red-500/20"
                                >
                                    <Trash2 class="w-3.5 h-3.5" />
                                    Hapus Semua Riwayat {{ selectedBrokerEmiten.emiten.code }}
                                </button>
                                <div v-else></div>

                                <button 
                                    @click="closeBrokerEmitenModal"
                                    class="px-5 py-2 bg-slate-800 hover:bg-slate-700 text-slate-200 font-semibold text-xs rounded-lg transition-colors"
                                >
                                    Tutup
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- =================================================== -->
                    <!-- SUB-MODAL DETAIL TOP BUYERS & SELLERS HARIAN        -->
                    <!-- =================================================== -->
                    <div v-if="isBrokerModalOpen" class="fixed inset-0 z-[60] flex items-center justify-center p-4 bg-black/85 backdrop-blur-md overflow-y-auto">
                        <div class="bg-[#121614] border border-cyan-500/30 rounded-2xl w-full max-w-4xl overflow-hidden shadow-2xl my-8">
                            <!-- Modal Header -->
                            <div class="p-5 border-b border-slate-800/80 bg-[#161b18] flex items-center justify-between">
                                <div class="flex items-center gap-3">
                                    <div class="p-2 rounded-xl bg-cyan-500/10 text-cyan-400">
                                        <Layers class="w-5 h-5" />
                                    </div>
                                    <div>
                                        <h3 class="text-base font-bold text-white flex items-center gap-2">
                                            Top Broker {{ selectedBrokerDetail?.kode || '...' }}
                                            <span class="text-xs px-2.5 py-0.5 rounded-full bg-cyan-500/20 text-cyan-400 font-mono font-bold">
                                                {{ selectedBrokerDetail?.date || '...' }}
                                            </span>
                                        </h3>
                                        <p class="text-xs text-slate-400">{{ selectedBrokerDetail?.name || '' }} · {{ selectedBrokerDetail?.sector || '' }}</p>
                                    </div>
                                </div>

                                <button 
                                    @click="closeBrokerModal"
                                    class="p-2 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-400 hover:text-white transition-colors"
                                >
                                    <X class="w-5 h-5" />
                                </button>
                            </div>

                            <!-- Modal Body -->
                            <div class="p-5 max-h-[70vh] overflow-y-auto">
                                <div v-if="isLoadingBrokerDetail" class="py-12 text-center text-slate-400 flex flex-col items-center justify-center gap-3">
                                    <RefreshCw class="w-8 h-8 animate-spin text-cyan-400" />
                                    <p class="text-sm font-semibold">Memuat rincian transaksi broker...</p>
                                </div>

                                <div v-else-if="selectedBrokerDetail" class="space-y-4">
                                    <!-- Side-by-side Broker Summary Table -->
                                    <div class="border border-slate-800 rounded-xl overflow-hidden bg-[#181d1a]">
                                        <div class="grid grid-cols-1 md:grid-cols-2 divide-y md:divide-y-0 md:divide-x divide-slate-800">
                                            <!-- Left Side: Top Buyers -->
                                            <div class="p-4">
                                                <div class="flex items-center justify-between mb-3 pb-2 border-b border-slate-800/80">
                                                    <span class="text-xs font-bold text-emerald-400 uppercase tracking-wider flex items-center gap-1.5">
                                                        <TrendingUp class="w-4 h-4" />
                                                        TOP BUYERS (PEMBELIAN)
                                                    </span>
                                                    <span class="text-xs font-mono text-slate-400">{{ selectedBrokerDetail.buyers?.length || 0 }} Broker</span>
                                                </div>

                                                <table class="w-full text-xs font-mono">
                                                    <thead>
                                                        <tr class="text-slate-500 text-[11px] border-b border-slate-800">
                                                            <th class="py-1.5 text-left">#</th>
                                                            <th class="py-1.5 text-left text-emerald-400">BROKER</th>
                                                            <th class="py-1.5 text-right">VALUE</th>
                                                            <th class="py-1.5 text-right">LOT</th>
                                                            <th class="py-1.5 text-right">FREQ</th>
                                                            <th class="py-1.5 text-right">AVG</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody class="divide-y divide-slate-800/50 text-slate-300">
                                                        <tr v-for="(b, i) in (selectedBrokerDetail.buyers || [])" :key="'buy_'+i" class="hover:bg-slate-800/40">
                                                            <td class="py-2 text-slate-500">{{ i + 1 }}</td>
                                                            <td class="py-2 font-bold text-emerald-400">{{ b.code }}</td>
                                                            <td class="py-2 text-right font-bold text-white">{{ fmtVal(b.val) }}</td>
                                                            <td class="py-2 text-right text-slate-300">{{ fmtVal(b.lot) }}</td>
                                                            <td class="py-2 text-right text-slate-400">{{ b.freq || '—' }}</td>
                                                            <td class="py-2 text-right text-emerald-300 font-semibold">{{ b.avg ? Number(b.avg).toFixed(0) : '—' }}</td>
                                                        </tr>
                                                        <tr v-if="!selectedBrokerDetail.buyers || selectedBrokerDetail.buyers.length === 0">
                                                            <td colspan="6" class="py-4 text-center text-slate-500 italic">Tidak ada data buyer</td>
                                                        </tr>
                                                    </tbody>
                                                </table>
                                            </div>

                                            <!-- Right Side: Top Sellers -->
                                            <div class="p-4">
                                                <div class="flex items-center justify-between mb-3 pb-2 border-b border-slate-800/80">
                                                    <span class="text-xs font-bold text-rose-400 uppercase tracking-wider flex items-center gap-1.5">
                                                        <TrendingUp class="w-4 h-4 rotate-180" />
                                                        TOP SELLERS (PENJUALAN)
                                                    </span>
                                                    <span class="text-xs font-mono text-slate-400">{{ selectedBrokerDetail.sellers?.length || 0 }} Broker</span>
                                                </div>

                                                <table class="w-full text-xs font-mono">
                                                    <thead>
                                                        <tr class="text-slate-500 text-[11px] border-b border-slate-800">
                                                            <th class="py-1.5 text-left">#</th>
                                                            <th class="py-1.5 text-left text-rose-400">BROKER</th>
                                                            <th class="py-1.5 text-right">VALUE</th>
                                                            <th class="py-1.5 text-right">LOT</th>
                                                            <th class="py-1.5 text-right">FREQ</th>
                                                            <th class="py-1.5 text-right">AVG</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody class="divide-y divide-slate-800/50 text-slate-300">
                                                        <tr v-for="(s, i) in (selectedBrokerDetail.sellers || [])" :key="'sell_'+i" class="hover:bg-slate-800/40">
                                                            <td class="py-2 text-slate-500">{{ i + 1 }}</td>
                                                            <td class="py-2 font-bold text-rose-400">{{ s.code }}</td>
                                                            <td class="py-2 text-right font-bold text-white">{{ fmtVal(s.val) }}</td>
                                                            <td class="py-2 text-right text-slate-300">{{ fmtVal(s.lot) }}</td>
                                                            <td class="py-2 text-right text-slate-400">{{ s.freq || '—' }}</td>
                                                            <td class="py-2 text-right text-rose-300 font-semibold">{{ s.avg ? Number(s.avg).toFixed(0) : '—' }}</td>
                                                        </tr>
                                                        <tr v-if="!selectedBrokerDetail.sellers || selectedBrokerDetail.sellers.length === 0">
                                                            <td colspan="6" class="py-4 text-center text-slate-500 italic">Tidak ada data seller</td>
                                                        </tr>
                                                    </tbody>
                                                </table>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Modal Footer -->
                            <div class="p-4 border-t border-slate-800 bg-[#161b18] flex items-center justify-between">
                                <button 
                                    v-if="selectedBrokerDetail"
                                    @click="confirmDeleteBrokerSummary(selectedBrokerDetail.kode, selectedBrokerDetail.date)"
                                    class="px-4 py-2 bg-red-500/10 hover:bg-red-500/20 text-red-400 font-semibold text-xs rounded-lg transition-colors flex items-center gap-1.5 border border-red-500/20"
                                >
                                    <Trash2 class="w-3.5 h-3.5" />
                                    Hapus Tanggal Ini
                                </button>
                                <div v-else></div>

                                <button 
                                    @click="closeBrokerModal"
                                    class="px-5 py-2 bg-slate-800 hover:bg-slate-700 text-slate-200 font-semibold text-xs rounded-lg transition-colors"
                                >
                                    Kembali
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </template>

            <!-- =================================================== -->
            <!-- TAB 4: SYNC DATA EMITEN (API SECTORS)              -->
            <!-- =================================================== -->
            <template v-else-if="activeTab === 'api' || activeTab === 'sectors'">
                <!-- API Stats Cards -->
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                    <div class="bg-[#121614] border border-slate-800 rounded-xl p-5 shadow-sm">
                        <div class="flex items-center justify-between text-slate-400 mb-2">
                            <span class="text-xs font-semibold uppercase tracking-wider">Total Emiten Master</span>
                            <Building2 class="w-4 h-4 text-blue-400" />
                        </div>
                        <div class="text-2xl font-bold text-white font-mono">
                            {{ sectors_data?.stats?.total_stocks || 0 }}
                        </div>
                        <p class="text-xs text-slate-500 mt-1">Emiten terdaftar di master_stocks</p>
                    </div>

                    <div class="bg-[#121614] border border-slate-800 rounded-xl p-5 shadow-sm">
                        <div class="flex items-center justify-between text-emerald-400 mb-2">
                            <span class="text-xs font-semibold uppercase tracking-wider">Sudah Di-sync API</span>
                            <CheckCircle class="w-4 h-4 text-emerald-400" />
                        </div>
                        <div class="text-2xl font-bold text-emerald-400 font-mono">
                            {{ sectors_data?.stats?.synced_stocks || 0 }}
                        </div>
                        <p class="text-xs text-slate-500 mt-1">Punya data di emiten_financials</p>
                    </div>

                    <div class="bg-[#121614] border border-slate-800 rounded-xl p-5 shadow-sm">
                        <div class="flex items-center justify-between text-amber-400 mb-2">
                            <span class="text-xs font-semibold uppercase tracking-wider">Belum Di-sync API</span>
                            <AlertTriangle class="w-4 h-4 text-amber-400" />
                        </div>
                        <div class="text-2xl font-bold text-amber-400 font-mono">
                            {{ sectors_data?.stats?.unsynced_stocks || 0 }}
                        </div>
                        <p class="text-xs text-slate-500 mt-1">Siap di-sync (Target Token)</p>
                    </div>

                    <div class="bg-[#121614] border border-slate-800 rounded-xl p-5 shadow-sm">
                        <div class="flex items-center justify-between text-purple-400 mb-2">
                            <span class="text-xs font-semibold uppercase tracking-wider">Token Credit Used</span>
                            <Zap class="w-4 h-4 text-purple-400" />
                        </div>
                        <div class="text-2xl font-bold text-purple-300 font-mono">
                            {{ (sectors_data?.stats?.total_credits || 0).toLocaleString('id-ID') }}
                        </div>
                        <p class="text-xs text-slate-500 mt-1">Akumulasi penggunaan API Sectors</p>
                    </div>
                </div>

                <!-- Hidden: API Sync Control Bar (100% 1-Direction from Excel Upload)
                <div v-if="false" class="bg-[#121614] border border-slate-800 rounded-xl p-6 shadow-sm space-y-4">
                    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
                        <div>
                            <h3 class="text-base font-semibold text-white flex items-center gap-2">
                                <Zap class="w-4 h-4 text-amber-400" />
                                Smart API Sync (Optimasi Hemat Token)
                            </h3>
                            <p class="text-xs text-slate-400 mt-0.5">
                                Prioritaskan penarikan emiten yang <span class="text-amber-400 font-semibold">belum pernah di-sync</span> untuk menghemat kuota token client.
                            </p>
                        </div>

                        <div class="flex flex-wrap items-center gap-3">
                            <button
                                @click="triggerBatchSyncMissing"
                                class="inline-flex items-center gap-2 px-4 py-2 bg-amber-600 hover:bg-amber-500 text-white font-medium text-xs rounded-lg transition-colors shadow-sm cursor-pointer"
                            >
                                <Zap class="w-3.5 h-3.5" />
                                Sync Emiten Belum Diambil (Batch 50)
                            </button>
                        </div>
                    </div>
                </div>
                -->

                <!-- Table Section & Search/Filter Controls -->
                <div class="bg-[#121614] border border-slate-800 rounded-xl overflow-hidden shadow-sm">
                    <div class="p-6 border-b border-slate-800 flex flex-col md:flex-row md:items-center justify-between gap-4">
                        <h2 class="text-lg font-semibold text-white flex items-center gap-2">
                            <Zap class="w-5 h-5 text-amber-400" />
                            Daftar Emiten & Status Sync API Sectors
                        </h2>

                        <!-- Search & Filters -->
                        <div class="flex flex-wrap items-center gap-3">
                            <div class="relative w-full sm:w-56">
                                <Search class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-slate-500" />
                                <input 
                                    v-model="sectorsSearch" 
                                    type="text" 
                                    placeholder="Cari Ticker / Nama..."
                                    @keyup.enter="applySectorsFilter"
                                    class="w-full bg-[#0a0d0b] border border-slate-800 rounded-lg pl-9 pr-4 py-1.5 text-xs text-slate-200 focus:outline-none focus:border-emerald-500/50"
                                />
                            </div>

                            <select 
                                v-model="sectorsSectorFilter" 
                                @change="applySectorsFilter"
                                class="bg-[#0a0d0b] border border-slate-800 rounded-lg px-3 py-1.5 text-xs text-slate-200 focus:outline-none focus:border-emerald-500/50 max-w-[180px]"
                            >
                                <option value="all">Semua Sektor</option>
                                <option v-for="sec in sectors_data?.sector_list" :key="sec" :value="sec">
                                    {{ sec }}
                                </option>
                            </select>

                            <select 
                                v-model="sectorsSyncStatusFilter" 
                                @change="applySectorsFilter"
                                class="bg-[#0a0d0b] border border-slate-800 rounded-lg px-3 py-1.5 text-xs text-slate-200 focus:outline-none focus:border-emerald-500/50"
                            >
                                <option value="all">Semua Status Sync</option>
                                <option value="synced">Sudah Sync</option>
                                <option value="unsynced">Belum Sync</option>
                            </select>

                            <button 
                                @click="applySectorsFilter" 
                                class="bg-slate-800 hover:bg-slate-700 text-slate-200 px-3 py-1.5 rounded-lg text-xs font-medium transition-colors flex items-center gap-1 cursor-pointer"
                            >
                                <Filter class="w-3.5 h-3.5" />
                                Filter
                            </button>

                            <button 
                                v-if="sectorsSearch || sectorsSectorFilter !== 'all' || sectorsSyncStatusFilter !== 'all'"
                                @click="resetSectorsFilter" 
                                class="text-slate-400 hover:text-slate-200 text-xs underline cursor-pointer"
                            >
                                Reset
                            </button>
                        </div>
                    </div>

                    <!-- Table -->
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm text-slate-400">
                            <thead class="text-xs uppercase bg-[#0a0d0b] text-slate-500 border-b border-slate-800">
                                <tr>
                                    <th scope="col" class="px-6 py-4 font-medium">Emiten</th>
                                    <th scope="col" class="px-6 py-4 font-medium">Sektor & Sub-Industri</th>
                                    <th scope="col" class="px-6 py-4 font-medium">Data Keuangan di DB</th>
                                    <th scope="col" class="px-6 py-4 font-medium">Metrik Kunci</th>
                                    <th scope="col" class="px-6 py-4 font-medium">Status Sync API</th>
                                    <th scope="col" class="px-6 py-4 font-medium">Sync Terakhir</th>
                                    <th scope="col" class="px-6 py-4 font-medium text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-800">
                                <tr v-for="stock in sectors_data?.emitens?.data" :key="stock.code" class="hover:bg-slate-800/30 transition-colors">
                                    <!-- Emiten Logo & Code -->
                                    <td class="px-6 py-4">
                                        <div class="flex items-center gap-3">
                                            <div class="w-8 h-8 rounded-lg bg-slate-800 border border-slate-700 flex items-center justify-center font-bold text-xs text-emerald-400 shrink-0 overflow-hidden">
                                                <img 
                                                    v-if="stock.logo_url" 
                                                    :src="stock.logo_url" 
                                                    :alt="stock.code" 
                                                    class="w-full h-full object-contain p-0.5"
                                                    @error="(e) => e.target.style.display = 'none'"
                                                />
                                                <span v-else>{{ stock.code.substring(0, 3) }}</span>
                                            </div>
                                            <div>
                                                <div class="font-bold text-white font-mono flex items-center gap-1.5">
                                                    {{ stock.code }}
                                                </div>
                                                <div class="text-xs text-slate-400 truncate max-w-[180px]" :title="stock.name">
                                                    {{ stock.name }}
                                                </div>
                                            </div>
                                        </div>
                                    </td>

                                    <!-- Sector -->
                                    <td class="px-6 py-4 text-xs">
                                        <div class="font-medium text-slate-300">{{ stock.sector || '-' }}</div>
                                        <div class="text-slate-500 truncate max-w-[160px] mt-0.5" :title="stock.sub_industry">
                                            {{ stock.sub_industry || '-' }}
                                        </div>
                                    </td>

                                    <!-- Financial Records Count -->
                                    <td class="px-6 py-4 whitespace-nowrap text-xs">
                                        <div class="flex items-center gap-1.5">
                                            <span class="px-2 py-0.5 rounded bg-blue-500/10 border border-blue-500/20 text-blue-400 font-mono font-medium">
                                                {{ stock.annual_count || 0 }} Annual
                                            </span>
                                            <span class="px-2 py-0.5 rounded bg-purple-500/10 border border-purple-500/20 text-purple-400 font-mono font-medium">
                                                {{ stock.quarterly_count || 0 }} Quarterly
                                            </span>
                                        </div>
                                    </td>

                                    <!-- Key Metrics -->
                                    <td class="px-6 py-4 whitespace-nowrap text-xs font-mono">
                                        <div class="text-slate-300">
                                            EPS: <span class="text-emerald-400 font-bold">{{ stock.eps !== null ? stock.eps : '-' }}</span>
                                        </div>
                                        <div class="text-slate-500 text-[11px] mt-0.5">
                                            BVPS: {{ stock.book_value !== null ? Number(stock.book_value).toFixed(2) : '-' }}
                                        </div>
                                    </td>

                                    <!-- Status Sync API -->
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <span 
                                            v-if="(stock.annual_count + stock.quarterly_count) > 0"
                                            class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-medium bg-emerald-500/10 text-emerald-400 border border-emerald-500/20"
                                        >
                                            <CheckCircle class="w-3 h-3" />
                                            Ter-sync
                                        </span>
                                        <span 
                                            v-else
                                            class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-medium bg-amber-500/10 text-amber-400 border border-amber-500/20"
                                        >
                                            <AlertTriangle class="w-3 h-3" />
                                            Belum Sync
                                        </span>
                                    </td>

                                    <!-- Last Synced Date -->
                                    <td class="px-6 py-4 whitespace-nowrap text-xs text-slate-500 font-mono">
                                        {{ stock.last_synced_at ? new Date(stock.last_synced_at).toLocaleString('id-ID') : '-' }}
                                    </td>

                                    <!-- Actions -->
                                    <td class="px-6 py-4 text-right whitespace-nowrap">
                                        <div class="flex items-center justify-end gap-2">
                                            <button 
                                                @click="openDetailModal(stock.code)" 
                                                title="Lihat Detail Isi Tabel Data"
                                                class="px-2.5 py-1 bg-emerald-500/10 hover:bg-emerald-500/20 text-emerald-400 border border-emerald-500/20 rounded text-xs font-medium transition-colors flex items-center gap-1 cursor-pointer"
                                            >
                                                <Eye class="w-3.5 h-3.5" />
                                                Detail Data
                                            </button>

                                            <!-- Hidden: Refresh Sync API
                                            <button 
                                                @click="triggerSingleSync(stock.code)" 
                                                title="Sync API Sectors"
                                                class="p-1.5 hover:bg-blue-500/10 text-slate-400 hover:text-blue-400 rounded transition-colors cursor-pointer"
                                            >
                                                <RefreshCw class="w-3.5 h-3.5" />
                                            </button>
                                            -->
                                        </div>
                                    </td>
                                </tr>

                                <tr v-if="!sectors_data?.emitens?.data || sectors_data.emitens.data.length === 0">
                                    <td colspan="7" class="px-6 py-12 text-center text-slate-500">
                                        <Database class="w-12 h-12 mx-auto mb-3 opacity-20" />
                                        Tidak ada data emiten yang cocok dengan filter.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <!-- Sectors Pagination -->
                    <div class="p-4 border-t border-slate-800 flex items-center justify-center gap-1" v-if="sectors_data?.emitens?.links && sectors_data.emitens.links.length > 3">
                        <template v-for="(link, index) in sectors_data.emitens.links" :key="index">
                            <Link 
                                v-if="link.url"
                                :href="link.url" 
                                v-html="link.label"
                                class="px-3 py-1 rounded text-xs transition-colors"
                                :class="link.active ? 'bg-emerald-500/20 text-emerald-500 font-medium' : 'text-slate-400 hover:bg-slate-800 hover:text-slate-200'"
                            />
                            <span 
                                v-else 
                                v-html="link.label"
                                class="px-3 py-1 rounded text-xs text-slate-600"
                            ></span>
                        </template>
                    </div>
                </div>
            </template>

            <!-- =================================================== -->
            <!-- TAB 1: EOD STOCK SUMMARY UPLOADS                   -->
            <!-- =================================================== -->
            <template v-if="activeTab === 'eod'">
                <!-- Upload Form -->
                <div class="bg-[#121614] border border-slate-800 rounded-xl p-6 shadow-sm">
                    <div v-if="uploadError" class="mb-4 bg-red-500/10 border border-red-500/20 text-red-500 px-4 py-3 rounded-lg text-sm flex items-center gap-2">
                        <AlertCircle class="w-5 h-5 shrink-0" />
                        {{ uploadError }}
                    </div>
                    
                    <form @submit.prevent="submitUpload" class="flex flex-col md:flex-row gap-4 items-end">
                        <div class="w-full md:flex-1">
                            <label class="block text-sm font-medium text-slate-300 mb-2">Unggah File Excel Stock Summary (.xlsx, .csv)</label>
                            <input 
                                type="file" 
                                id="file-upload" 
                                @change="handleFileChange" 
                                accept=".xlsx,.xls,.csv" 
                                multiple 
                                required 
                                class="w-full bg-[#0a0d0b] border border-slate-800 rounded-lg px-4 py-2 text-slate-200 focus:outline-none focus:border-emerald-500/50 file:mr-4 file:py-1 file:px-4 file:rounded-full file:border-0 file:text-sm file:font-semibold file:bg-emerald-500/10 file:text-emerald-500 hover:file:bg-emerald-500/20 cursor-pointer"
                            />
                            <div v-if="uploadForm.errors.files" class="text-red-500 text-xs mt-1">{{ uploadForm.errors.files }}</div>
                        </div>
                        <div class="w-full md:w-auto">
                            <button 
                                type="submit" 
                                :disabled="uploadForm.processing || uploadForm.files.length === 0" 
                                class="w-full md:w-auto bg-emerald-600 hover:bg-emerald-500 text-white px-6 py-2.5 rounded-lg font-medium transition-colors disabled:opacity-50 flex items-center justify-center gap-2 cursor-pointer"
                            >
                                <Upload class="w-4 h-4" />
                                {{ uploadForm.processing ? 'Uploading...' : `Upload ${uploadForm.files.length > 0 ? uploadForm.files.length + ' File(s)' : 'Data'}` }}
                            </button>
                        </div>
                    </form>
                </div>

                <!-- Table Section with Search & Action Controls -->
                <div class="bg-[#121614] border border-slate-800 rounded-xl overflow-hidden shadow-sm">
                    <div class="p-6 border-b border-slate-800 flex flex-col md:flex-row md:items-center justify-between gap-4">
                        <div class="flex items-center gap-4">
                            <h2 class="text-lg font-semibold text-white">Riwayat Upload Stock Summary</h2>
                            <button 
                                v-if="selectedIds.length > 0"
                                @click="executeBulkDelete" 
                                class="bg-red-500/10 hover:bg-red-500/20 text-red-400 border border-red-500/20 px-3 py-1.5 rounded-lg text-xs font-medium transition-colors flex items-center gap-1.5 cursor-pointer"
                            >
                                <Trash2 class="w-3.5 h-3.5" />
                                Hapus Terpilih ({{ selectedIds.length }})
                            </button>
                        </div>

                        <!-- Search & Filter Inputs -->
                        <div class="flex flex-col sm:flex-row items-center gap-3">
                            <div class="relative w-full sm:w-64">
                                <Search class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-slate-500" />
                                <input 
                                    v-model="search" 
                                    type="text" 
                                    placeholder="Cari nama file / tanggal..."
                                    @keyup.enter="applyFilter"
                                    class="w-full bg-[#0a0d0b] border border-slate-800 rounded-lg pl-9 pr-4 py-1.5 text-sm text-slate-200 focus:outline-none focus:border-emerald-500/50"
                                />
                            </div>

                            <select 
                                v-model="statusFilter" 
                                @change="applyFilter"
                                class="w-full sm:w-auto bg-[#0a0d0b] border border-slate-800 rounded-lg px-3 py-1.5 text-sm text-slate-200 focus:outline-none focus:border-emerald-500/50"
                            >
                                <option value="all">Semua Status</option>
                                <option value="completed">Completed</option>
                                <option value="processing">Processing</option>
                                <option value="failed">Failed</option>
                                <option value="pending">Pending</option>
                            </select>

                            <button 
                                @click="applyFilter" 
                                class="bg-slate-800 hover:bg-slate-700 text-slate-200 px-3 py-1.5 rounded-lg text-sm font-medium transition-colors flex items-center gap-1 cursor-pointer"
                            >
                                <Filter class="w-3.5 h-3.5" />
                                Filter
                            </button>

                            <button 
                                v-if="search || statusFilter !== 'all'"
                                @click="resetFilter" 
                                class="text-slate-400 hover:text-slate-200 text-xs underline cursor-pointer"
                            >
                                Reset
                            </button>
                        </div>
                    </div>
                    
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm text-slate-400">
                            <thead class="text-xs uppercase bg-[#0a0d0b] text-slate-500 border-b border-slate-800">
                                <tr>
                                    <th scope="col" class="p-4 w-4">
                                        <input 
                                            type="checkbox" 
                                            v-model="selectAll" 
                                            @change="toggleSelectAll"
                                            class="rounded bg-[#121614] border-slate-700 text-emerald-600 focus:ring-emerald-500 focus:ring-offset-0 cursor-pointer"
                                        />
                                    </th>
                                    <th scope="col" class="px-6 py-4 font-medium">Trading Date</th>
                                    <th scope="col" class="px-6 py-4 font-medium">File Name</th>
                                    <th scope="col" class="px-6 py-4 font-medium">Status</th>
                                    <th scope="col" class="px-6 py-4 font-medium">Baris Diproses</th>
                                    <th scope="col" class="px-6 py-4 font-medium">Uploader</th>
                                    <th scope="col" class="px-6 py-4 font-medium">Uploaded At</th>
                                    <th scope="col" class="px-6 py-4 font-medium text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-800">
                                <tr v-for="upload in uploads.data" :key="upload.id" class="hover:bg-slate-800/30 transition-colors">
                                    <td class="p-4 w-4">
                                        <input 
                                            type="checkbox" 
                                            :value="upload.id" 
                                            v-model="selectedIds"
                                            class="rounded bg-[#121614] border-slate-700 text-emerald-600 focus:ring-emerald-500 focus:ring-offset-0 cursor-pointer"
                                        />
                                    </td>
                                    <td class="px-6 py-4 font-medium text-slate-300 whitespace-nowrap">
                                        {{ upload.trading_date ? new Date(upload.trading_date).toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' }) : '-' }}
                                    </td>
                                    <td class="px-6 py-4 flex items-center gap-2">
                                        <FileText class="w-4 h-4 text-slate-500 shrink-0" />
                                        <span class="truncate max-w-[220px]" :title="upload.filename">{{ upload.filename }}</span>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <span :class="['inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-medium border', getStatusBadgeClass(upload)]">
                                            <component :is="getStatusIcon(upload)" class="w-3 h-3" />
                                            {{ getStatusText(upload) }}
                                        </span>
                                        <div v-if="upload.error_message" class="text-xs text-red-400 mt-1 truncate max-w-[220px]" :title="upload.error_message">
                                            {{ upload.error_message }}
                                        </div>
                                        <div v-else-if="upload.processed_rows === 0 && upload.status !== 'pending'" class="text-xs text-red-400/90 mt-1 truncate max-w-[220px]" title="0 baris data ter-import (File kosong / header tidak cocok / queue terhenti)">
                                            ⚠️ 0 baris di-import (gagal)
                                        </div>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap font-mono text-slate-300">
                                        {{ upload.processed_rows }}
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        {{ upload.user?.name || '-' }}
                                    </td>
                                    <td class="px-6 py-4 text-slate-500 whitespace-nowrap text-xs">
                                        {{ new Date(upload.created_at).toLocaleString('id-ID') }}
                                    </td>
                                    <td class="px-6 py-4 text-right whitespace-nowrap">
                                        <div class="flex items-center justify-end gap-2">
                                            <button 
                                                @click="reprocessItem(upload)" 
                                                title="Proses Ulang File"
                                                class="p-1.5 hover:bg-blue-500/10 text-slate-400 hover:text-blue-400 rounded transition-colors cursor-pointer"
                                            >
                                                <RotateCw class="w-4 h-4" />
                                            </button>
                                            <button 
                                                @click="openEditModal(upload)" 
                                                title="Edit Data"
                                                class="p-1.5 hover:bg-emerald-500/10 text-slate-400 hover:text-emerald-400 rounded transition-colors cursor-pointer"
                                            >
                                                <Edit class="w-4 h-4" />
                                            </button>
                                            <button 
                                                @click="deleteItem(upload)" 
                                                title="Hapus"
                                                class="p-1.5 hover:bg-red-500/10 text-slate-400 hover:text-red-400 rounded transition-colors cursor-pointer"
                                            >
                                                <Trash2 class="w-4 h-4" />
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                                <tr v-if="uploads.data.length === 0">
                                    <td colspan="8" class="px-6 py-12 text-center text-slate-500">
                                        <FileText class="w-12 h-12 mx-auto mb-3 opacity-20" />
                                        Belum ada data riwayat upload.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    
                    <!-- Pagination -->
                    <div class="p-4 border-t border-slate-800 flex items-center justify-center gap-1" v-if="uploads.links && uploads.links.length > 3">
                        <template v-for="(link, index) in uploads.links" :key="index">
                            <Link 
                                v-if="link.url"
                                :href="link.url" 
                                v-html="link.label"
                                class="px-3 py-1 rounded text-sm transition-colors"
                                :class="link.active ? 'bg-emerald-500/20 text-emerald-500 font-medium' : 'text-slate-400 hover:bg-slate-800 hover:text-slate-200'"
                            />
                            <span 
                                v-else 
                                v-html="link.label"
                                class="px-3 py-1 rounded text-sm text-slate-600"
                            ></span>
                        </template>
                    </div>
                </div>
            </template>

            <!-- =================================================== -->
            <!-- TAB 2: SECTORS API EMITEN DATA                     -->
            <!-- =================================================== -->
            <template v-else-if="activeTab === 'sectors'">
                <!-- Summary Stats Cards -->
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                    <div class="bg-[#121614] border border-slate-800 rounded-xl p-5 shadow-sm">
                        <div class="flex items-center justify-between text-slate-400 mb-2">
                            <span class="text-xs font-semibold uppercase tracking-wider">Total Emiten Master</span>
                            <Building2 class="w-4 h-4 text-blue-400" />
                        </div>
                        <div class="text-2xl font-bold text-white font-mono">
                            {{ sectors_data?.stats?.total_stocks || 0 }}
                        </div>
                        <p class="text-xs text-slate-500 mt-1">Emiten terdaftar di master_stocks</p>
                    </div>

                    <div class="bg-[#121614] border border-slate-800 rounded-xl p-5 shadow-sm">
                        <div class="flex items-center justify-between text-emerald-400 mb-2">
                            <span class="text-xs font-semibold uppercase tracking-wider">Sudah Di-sync</span>
                            <CheckCircle class="w-4 h-4 text-emerald-400" />
                        </div>
                        <div class="text-2xl font-bold text-emerald-400 font-mono">
                            {{ sectors_data?.stats?.synced_stocks || 0 }}
                        </div>
                        <p class="text-xs text-slate-500 mt-1">Punya data di emiten_financials</p>
                    </div>

                    <div class="bg-[#121614] border border-slate-800 rounded-xl p-5 shadow-sm">
                        <div class="flex items-center justify-between text-amber-400 mb-2">
                            <span class="text-xs font-semibold uppercase tracking-wider">Belum Di-sync</span>
                            <AlertTriangle class="w-4 h-4 text-amber-400" />
                        </div>
                        <div class="text-2xl font-bold text-amber-400 font-mono">
                            {{ sectors_data?.stats?.unsynced_stocks || 0 }}
                        </div>
                        <p class="text-xs text-slate-500 mt-1">Siap di-sync (Target Token)</p>
                    </div>

                    <div class="bg-[#121614] border border-slate-800 rounded-xl p-5 shadow-sm">
                        <div class="flex items-center justify-between text-purple-400 mb-2">
                            <span class="text-xs font-semibold uppercase tracking-wider">Token Credit Used</span>
                            <Zap class="w-4 h-4 text-purple-400" />
                        </div>
                        <div class="text-2xl font-bold text-purple-300 font-mono">
                            {{ (sectors_data?.stats?.total_credits || 0).toLocaleString('id-ID') }}
                        </div>
                        <p class="text-xs text-slate-500 mt-1">Akumulasi penggunaan API Sectors</p>
                    </div>
                </div>

                <!-- Hidden: API Sync Control Bar 2
                <div v-if="false" class="bg-[#121614] border border-slate-800 rounded-xl p-6 shadow-sm space-y-4">
                    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
                        <div>
                            <h3 class="text-base font-semibold text-white flex items-center gap-2">
                                <Zap class="w-4 h-4 text-amber-400" />
                                Smart API Sync (Optimasi Hemat Token)
                            </h3>
                            <p class="text-xs text-slate-400 mt-0.5">
                                Prioritaskan penarikan emiten yang <span class="text-amber-400 font-semibold">belum pernah di-sync</span> untuk menghemat kuota token client.
                            </p>
                        </div>

                        <div class="flex flex-wrap items-center gap-3">
                            <button
                                @click="triggerBatchSyncMissing"
                                class="inline-flex items-center gap-2 px-4 py-2 bg-amber-600 hover:bg-amber-500 text-white font-medium text-xs rounded-lg transition-colors shadow-sm cursor-pointer"
                            >
                                <Zap class="w-3.5 h-3.5" />
                                Sync Emiten Belum Diambil (Batch 50)
                            </button>
                        </div>
                    </div>
                </div>
                -->

                <!-- Table Section & Search/Filter Controls -->
                <div class="bg-[#121614] border border-slate-800 rounded-xl overflow-hidden shadow-sm">
                    <div class="p-6 border-b border-slate-800 flex flex-col md:flex-row md:items-center justify-between gap-4">
                        <h2 class="text-lg font-semibold text-white flex items-center gap-2">
                            <Database class="w-5 h-5 text-emerald-500" />
                            Daftar Emiten & Status Sync API
                        </h2>

                        <!-- Search & Filters -->
                        <div class="flex flex-wrap items-center gap-3">
                            <div class="relative w-full sm:w-56">
                                <Search class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-slate-500" />
                                <input 
                                    v-model="sectorsSearch" 
                                    type="text" 
                                    placeholder="Cari Ticker / Nama..."
                                    @keyup.enter="applySectorsFilter"
                                    class="w-full bg-[#0a0d0b] border border-slate-800 rounded-lg pl-9 pr-4 py-1.5 text-xs text-slate-200 focus:outline-none focus:border-emerald-500/50"
                                />
                            </div>

                            <select 
                                v-model="sectorsSectorFilter" 
                                @change="applySectorsFilter"
                                class="bg-[#0a0d0b] border border-slate-800 rounded-lg px-3 py-1.5 text-xs text-slate-200 focus:outline-none focus:border-emerald-500/50 max-w-[180px]"
                            >
                                <option value="all">Semua Sektor</option>
                                <option v-for="sec in sectors_data?.sector_list" :key="sec" :value="sec">
                                    {{ sec }}
                                </option>
                            </select>

                            <select 
                                v-model="sectorsSyncStatusFilter" 
                                @change="applySectorsFilter"
                                class="bg-[#0a0d0b] border border-slate-800 rounded-lg px-3 py-1.5 text-xs text-slate-200 focus:outline-none focus:border-emerald-500/50"
                            >
                                <option value="all">Semua Status Sync</option>
                                <option value="synced">Sudah Sync</option>
                                <option value="unsynced">Belum Sync</option>
                            </select>

                            <button 
                                @click="applySectorsFilter" 
                                class="bg-slate-800 hover:bg-slate-700 text-slate-200 px-3 py-1.5 rounded-lg text-xs font-medium transition-colors flex items-center gap-1 cursor-pointer"
                            >
                                <Filter class="w-3.5 h-3.5" />
                                Filter
                            </button>

                            <button 
                                v-if="sectorsSearch || sectorsSectorFilter !== 'all' || sectorsSyncStatusFilter !== 'all'"
                                @click="resetSectorsFilter" 
                                class="text-slate-400 hover:text-slate-200 text-xs underline cursor-pointer"
                            >
                                Reset
                            </button>
                        </div>
                    </div>

                    <!-- Table -->
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm text-slate-400">
                            <thead class="text-xs uppercase bg-[#0a0d0b] text-slate-500 border-b border-slate-800">
                                <tr>
                                    <th scope="col" class="px-6 py-4 font-medium">Emiten</th>
                                    <th scope="col" class="px-6 py-4 font-medium">Sektor & Sub-Industri</th>
                                    <th scope="col" class="px-6 py-4 font-medium">Tanggal & Baris Excel (DB)</th>
                                    <th scope="col" class="px-6 py-4 font-medium">Data Keuangan di DB</th>
                                    <th scope="col" class="px-6 py-4 font-medium">Metrik Kunci</th>
                                    <th scope="col" class="px-6 py-4 font-medium">Penerapan Halaman Depan</th>
                                    <th scope="col" class="px-6 py-4 font-medium text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-800">
                                <tr v-for="stock in sectors_data?.emitens?.data" :key="stock.code" class="hover:bg-slate-800/30 transition-colors">
                                    <!-- Emiten Logo & Code -->
                                    <td class="px-6 py-4">
                                        <div class="flex items-center gap-3">
                                            <div class="w-8 h-8 rounded-lg bg-slate-800 border border-slate-700 flex items-center justify-center font-bold text-xs text-emerald-400 shrink-0 overflow-hidden">
                                                <img 
                                                    v-if="stock.logo_url" 
                                                    :src="stock.logo_url" 
                                                    :alt="stock.code" 
                                                    class="w-full h-full object-contain p-0.5"
                                                    @error="(e) => e.target.style.display = 'none'"
                                                />
                                                <span v-else>{{ stock.code.substring(0, 3) }}</span>
                                            </div>
                                            <div>
                                                <div class="font-bold text-white font-mono flex items-center gap-1.5">
                                                    {{ stock.code }}
                                                </div>
                                                <div class="text-xs text-slate-400 truncate max-w-[180px]" :title="stock.name">
                                                    {{ stock.name }}
                                                </div>
                                            </div>
                                        </div>
                                    </td>

                                    <!-- Sector -->
                                    <td class="px-6 py-4 text-xs">
                                        <div class="font-medium text-slate-300">{{ stock.sector || '-' }}</div>
                                        <div class="text-slate-500 truncate max-w-[160px] mt-0.5" :title="stock.sub_industry">
                                            {{ stock.sub_industry || '-' }}
                                        </div>
                                    </td>

                                    <!-- Date & Row Counts from Excel -->
                                    <td class="px-6 py-4 whitespace-nowrap text-xs font-mono">
                                        <div class="flex items-center gap-1.5">
                                            <span class="text-slate-300 font-bold">EOD:</span>
                                            <span class="text-emerald-400 font-semibold">{{ stock.last_eod_date ? new Date(stock.last_eod_date).toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' }) : '-' }}</span>
                                            <span v-if="stock.eod_rows_count" class="px-1.5 py-0.5 rounded text-[10px] bg-slate-800 text-slate-300 border border-slate-700">
                                                {{ (stock.eod_rows_count || 0).toLocaleString('id-ID') }} baris
                                            </span>
                                        </div>
                                        <div class="text-slate-500 text-[11px] mt-1 flex items-center gap-1.5">
                                            <span>Financial Period:</span>
                                            <span class="text-purple-300 font-medium">{{ stock.last_financial_period || '-' }}</span>
                                        </div>
                                    </td>

                                    <!-- Financial Records Count -->
                                    <td class="px-6 py-4 whitespace-nowrap text-xs">
                                        <div class="flex items-center gap-1.5">
                                            <span class="px-2 py-0.5 rounded bg-blue-500/10 border border-blue-500/20 text-blue-400 font-mono font-medium">
                                                {{ stock.annual_count || 0 }} Annual
                                            </span>
                                            <span class="px-2 py-0.5 rounded bg-purple-500/10 border border-purple-500/20 text-purple-400 font-mono font-medium">
                                                {{ stock.quarterly_count || 0 }} Quarterly
                                            </span>
                                        </div>
                                    </td>

                                    <!-- Key Metrics -->
                                    <td class="px-6 py-4 whitespace-nowrap text-xs font-mono">
                                        <div class="text-slate-300">
                                            EPS: <span class="text-emerald-400 font-bold">{{ stock.eps !== null ? stock.eps : '-' }}</span>
                                        </div>
                                        <div class="text-slate-500 text-[11px] mt-0.5">
                                            BVPS: {{ stock.book_value !== null ? Number(stock.book_value).toFixed(2) : '-' }}
                                        </div>
                                    </td>

                                    <!-- Applied Frontend Pages Badges -->
                                    <td class="px-6 py-4 whitespace-nowrap text-xs">
                                        <div class="flex flex-wrap gap-1 max-w-[240px]">
                                            <span class="px-2 py-0.5 rounded text-[10px] font-semibold bg-emerald-500/10 border border-emerald-500/20 text-emerald-400" title="Terminal Modul FA, FS, TA, TX, FL">
                                                Terminal FA & FS
                                            </span>
                                            <span class="px-2 py-0.5 rounded text-[10px] font-semibold bg-blue-500/10 border border-blue-500/20 text-blue-400" title="Technical Labs">
                                                Technical Labs
                                            </span>
                                            <span class="px-2 py-0.5 rounded text-[10px] font-semibold bg-amber-500/10 border border-amber-500/20 text-amber-400" title="Desk Brief Panel 4, 5, 6 & 7 RRG">
                                                Desk Brief
                                            </span>
                                            <span class="px-2 py-0.5 rounded text-[10px] font-semibold bg-purple-500/10 border border-purple-500/20 text-purple-400" title="Ownership Intelligence KSEI">
                                                Ownership
                                            </span>
                                        </div>
                                    </td>

                                    <!-- Actions -->
                                    <td class="px-6 py-4 text-right whitespace-nowrap">
                                        <div class="flex items-center justify-end gap-2">
                                            <button 
                                                @click="openDetailModal(stock.code)" 
                                                title="Lihat Detail Isi Tabel Data Excel & Financials"
                                                class="px-2.5 py-1 bg-emerald-500/10 hover:bg-emerald-500/20 text-emerald-400 border border-emerald-500/20 rounded text-xs font-medium transition-colors flex items-center gap-1 cursor-pointer"
                                            >
                                                <Eye class="w-3.5 h-3.5" />
                                                Detail Data
                                            </button>

                                            <!-- Hidden: Refresh Sync API
                                            <button 
                                                @click="triggerSingleSync(stock.code)" 
                                                title="Sync API Sectors"
                                                class="p-1.5 hover:bg-blue-500/10 text-slate-400 hover:text-blue-400 rounded transition-colors cursor-pointer"
                                            >
                                                <RefreshCw class="w-3.5 h-3.5" />
                                            </button>
                                            -->
                                        </div>
                                    </td>
                                </tr>

                                <tr v-if="!sectors_data?.emitens?.data || sectors_data.emitens.data.length === 0">
                                    <td colspan="7" class="px-6 py-12 text-center text-slate-500">
                                        <Database class="w-12 h-12 mx-auto mb-3 opacity-20" />
                                        Tidak ada data emiten yang cocok dengan filter.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <!-- Sectors Pagination -->
                    <div class="p-4 border-t border-slate-800 flex items-center justify-center gap-1" v-if="sectors_data?.emitens?.links && sectors_data.emitens.links.length > 3">
                        <template v-for="(link, index) in sectors_data.emitens.links" :key="index">
                            <Link 
                                v-if="link.url"
                                :href="link.url" 
                                v-html="link.label"
                                class="px-3 py-1 rounded text-xs transition-colors"
                                :class="link.active ? 'bg-emerald-500/20 text-emerald-500 font-medium' : 'text-slate-400 hover:bg-slate-800 hover:text-slate-200'"
                            />
                            <span 
                                v-else 
                                v-html="link.label"
                                class="px-3 py-1 rounded text-xs text-slate-600"
                            ></span>
                        </template>
                    </div>
                </div>
            </template>
        </div>

        <!-- =================================================== -->
        <!-- MODAL EDIT EOD UPLOAD (TAB 1)                      -->
        <!-- =================================================== -->
        <div v-if="isEditModalOpen" class="fixed inset-0 z-50 flex items-center justify-center bg-black/70 p-4">
            <div class="bg-[#121614] border border-slate-800 rounded-xl w-full max-w-md overflow-hidden shadow-2xl">
                <div class="p-5 border-b border-slate-800 flex justify-between items-center">
                    <h3 class="font-semibold text-white">Edit Riwayat Upload EOD</h3>
                    <button @click="closeEditModal" class="text-slate-400 hover:text-white cursor-pointer">
                        <X class="w-5 h-5" />
                    </button>
                </div>
                <form @submit.prevent="submitEdit" class="p-5 space-y-4">
                    <div>
                        <label class="block text-xs font-medium text-slate-400 mb-1">Nama File</label>
                        <input type="text" :value="editingItem?.filename" disabled class="w-full bg-[#0a0d0b] border border-slate-800 rounded-lg px-3 py-2 text-sm text-slate-500" />
                    </div>

                    <div>
                        <label class="block text-xs font-medium text-slate-300 mb-1">Trading Date</label>
                        <input 
                            type="date" 
                            v-model="editForm.trading_date" 
                            required 
                            class="w-full bg-[#0a0d0b] border border-slate-800 rounded-lg px-3 py-2 text-sm text-slate-200 focus:outline-none focus:border-emerald-500/50"
                        />
                        <div v-if="editForm.errors.trading_date" class="text-red-500 text-xs mt-1">{{ editForm.errors.trading_date }}</div>
                    </div>

                    <div>
                        <label class="block text-xs font-medium text-slate-300 mb-1">Status</label>
                        <select 
                            v-model="editForm.status" 
                            required 
                            class="w-full bg-[#0a0d0b] border border-slate-800 rounded-lg px-3 py-2 text-sm text-slate-200 focus:outline-none focus:border-emerald-500/50"
                        >
                            <option value="pending">Pending</option>
                            <option value="processing">Processing</option>
                            <option value="completed">Completed</option>
                            <option value="failed">Failed</option>
                        </select>
                        <div v-if="editForm.errors.status" class="text-red-500 text-xs mt-1">{{ editForm.errors.status }}</div>
                    </div>

                    <div class="flex justify-end gap-3 pt-3 border-t border-slate-800">
                        <button 
                            type="button" 
                            @click="closeEditModal" 
                            class="px-4 py-2 bg-slate-800 hover:bg-slate-700 text-slate-300 rounded-lg text-sm font-medium transition-colors cursor-pointer"
                        >
                            Batal
                        </button>
                        <button 
                            type="submit" 
                            :disabled="editForm.processing" 
                            class="px-4 py-2 bg-emerald-600 hover:bg-emerald-500 text-white rounded-lg text-sm font-medium transition-colors disabled:opacity-50 cursor-pointer"
                        >
                            {{ editForm.processing ? 'Menyimpan...' : 'Simpan Perubahan' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- =================================================== -->
        <!-- MODAL DETAIL DATA EMITEN SECTORS API (TAB 2)       -->
        <!-- =================================================== -->
        <div v-if="isDetailModalOpen" class="fixed inset-0 z-50 flex items-center justify-center bg-black/80 p-4">
            <div class="bg-[#121614] border border-slate-800 rounded-xl w-full max-w-4xl max-h-[90vh] flex flex-col overflow-hidden shadow-2xl">
                <!-- Header -->
                <div class="p-5 border-b border-slate-800 flex items-center justify-between bg-[#0a0d0b]">
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 rounded-lg bg-slate-800 border border-slate-700 flex items-center justify-center font-bold text-sm text-emerald-400 overflow-hidden">
                            <img 
                                v-if="selectedDetailData?.stock?.logo_url" 
                                :src="selectedDetailData.stock.logo_url" 
                                :alt="selectedDetailData?.stock?.code"
                                class="w-full h-full object-contain p-0.5" 
                                @error="(e) => e.target.style.display = 'none'"
                            />
                            <span v-else>{{ (selectedDetailData?.stock?.code || '---').substring(0, 3) }}</span>
                        </div>
                        <div>
                            <h3 class="font-bold text-white text-base flex items-center gap-2 font-mono">
                                {{ selectedDetailData?.stock?.code }}
                                <span class="text-xs font-normal text-slate-400 font-sans">
                                    - {{ selectedDetailData?.stock?.name }}
                                </span>
                            </h3>
                            <p class="text-xs text-slate-500 mt-0.5">
                                Sektor: {{ selectedDetailData?.stock?.sector || '-' }} | Sub-Industri: {{ selectedDetailData?.stock?.sub_industry || '-' }}
                            </p>
                        </div>
                    </div>

                    <button @click="closeDetailModal" class="text-slate-400 hover:text-white p-1 rounded-lg hover:bg-slate-800 transition-colors cursor-pointer">
                        <X class="w-5 h-5" />
                    </button>
                </div>

                <!-- Audit Alert Banner in Modal -->
                <div v-if="selectedDetailData?.audit_summary && !detailLoading" class="px-5 py-2.5 bg-[#0a0d0b] border-b border-slate-800 flex flex-wrap items-center justify-between gap-2 text-xs">
                    <div class="flex items-center gap-2">
                        <span class="font-bold text-slate-400">Hasil Audit Data Emiten:</span>
                        <span 
                            v-if="selectedDetailData.audit_summary.is_overall_complete"
                            class="px-2.5 py-0.5 rounded-full text-xs font-bold bg-emerald-500/10 text-emerald-400 border border-emerald-500/30 flex items-center gap-1"
                        >
                            <CheckCircle class="w-3.5 h-3.5" />
                            Data Lengkap (Siap 100% di Halaman Depan)
                        </span>
                        <span 
                            v-else
                            class="px-2.5 py-0.5 rounded-full text-xs font-bold bg-amber-500/10 text-amber-400 border border-amber-500/30 flex items-center gap-1"
                        >
                            <AlertTriangle class="w-3.5 h-3.5" />
                            Data Belum Lengkap ({{ selectedDetailData.audit_summary.missing_components.join(', ') }})
                        </span>
                    </div>

                    <div class="flex items-center gap-2">
                        <button 
                            v-if="!selectedDetailData.audit_summary.is_financial_complete"
                            @click="triggerSingleSync(selectedDetailData.stock.code)"
                            class="px-2.5 py-1 bg-amber-500/20 text-amber-300 hover:bg-amber-500/30 border border-amber-500/40 rounded text-xs font-semibold flex items-center gap-1 transition-all cursor-pointer"
                        >
                            <Zap class="w-3.5 h-3.5" />
                            Sync Lapkeu Sekarang
                        </button>

                        <button 
                            @click="switchTab('eod')"
                            class="px-2.5 py-1 bg-slate-800 hover:bg-slate-700 text-slate-300 rounded text-xs font-semibold flex items-center gap-1 transition-all cursor-pointer"
                        >
                            <Upload class="w-3.5 h-3.5" />
                            Upload File EOD
                        </button>
                    </div>
                </div>

                <!-- Top KPI Summary Cards in Modal -->
                <div v-if="selectedDetailData && !detailLoading" class="p-5 border-b border-slate-800 bg-[#0e1210] grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                    <div class="bg-[#121614] border border-slate-800 rounded-lg p-3">
                        <div class="text-[11px] text-slate-400 font-semibold uppercase tracking-wider flex items-center justify-between">
                            <span>Deret Harga EOD Excel</span>
                            <span :class="selectedDetailData?.audit_summary?.is_eod_complete ? 'text-emerald-400 font-bold' : 'text-red-400 font-bold'">
                                {{ selectedDetailData?.audit_summary?.is_eod_complete ? '✓ Ada' : '✗ Kosong' }}
                            </span>
                        </div>
                        <div class="text-lg font-bold text-emerald-400 font-mono mt-0.5">
                            {{ (selectedDetailData?.eod_summary?.total_rows || 0).toLocaleString('id-ID') }} Baris
                        </div>
                        <div class="text-[11px] text-slate-500 font-mono mt-0.5">
                            {{ selectedDetailData?.eod_summary?.earliest_date || '-' }} s/d {{ selectedDetailData?.eod_summary?.latest_date || '-' }}
                        </div>
                    </div>

                    <div class="bg-[#121614] border border-slate-800 rounded-lg p-3">
                        <div class="text-[11px] text-slate-400 font-semibold uppercase tracking-wider flex items-center justify-between">
                            <span>Laporan Keuangan</span>
                            <span :class="selectedDetailData?.audit_summary?.is_financial_complete ? 'text-emerald-400 font-bold' : 'text-amber-400 font-bold'">
                                {{ selectedDetailData?.audit_summary?.is_financial_complete ? '✓ Ada' : '✗ Kosong' }}
                            </span>
                        </div>
                        <div class="text-lg font-bold text-blue-400 font-mono mt-0.5">
                            {{ selectedDetailData?.annual_financials?.length || 0 }} FY | {{ selectedDetailData?.quarterly_financials?.length || 0 }} Q
                        </div>
                        <div class="text-[11px] text-slate-500 font-mono mt-0.5">
                            Period: {{ selectedDetailData?.stock?.last_financial_period || 'Terbaru' }}
                        </div>
                    </div>

                    <div class="bg-[#121614] border border-slate-800 rounded-lg p-3">
                        <div class="text-[11px] text-slate-400 font-semibold uppercase tracking-wider flex items-center justify-between">
                            <span>Data Kepemilikan KSEI</span>
                            <span :class="selectedDetailData?.audit_summary?.is_ownership_complete ? 'text-emerald-400 font-bold' : 'text-slate-500'">
                                {{ selectedDetailData?.audit_summary?.is_ownership_complete ? '✓ Ada' : 'Belum Ada' }}
                            </span>
                        </div>
                        <div class="text-lg font-bold text-purple-400 font-mono mt-0.5">
                            {{ (selectedDetailData?.ownership_summary?.total_rows || 0).toLocaleString('id-ID') }} Record
                        </div>
                        <div class="text-[11px] text-slate-500 font-mono mt-0.5">
                            As of: {{ selectedDetailData?.ownership_summary?.latest_date || '-' }}
                        </div>
                    </div>

                    <div class="bg-[#121614] border border-slate-800 rounded-lg p-3">
                        <div class="text-[11px] text-slate-400 font-semibold uppercase tracking-wider">Penerapan Frontend</div>
                        <div class="text-sm font-bold text-amber-400 mt-1 flex flex-wrap gap-1">
                            <span class="px-1.5 py-0.5 rounded text-[10px] bg-emerald-500/10 text-emerald-400 border border-emerald-500/20">Terminal</span>
                            <span class="px-1.5 py-0.5 rounded text-[10px] bg-blue-500/10 text-blue-400 border border-blue-500/20">Technical Labs</span>
                            <span class="px-1.5 py-0.5 rounded text-[10px] bg-amber-500/10 text-amber-400 border border-amber-500/20">Desk Brief</span>
                            <span class="px-1.5 py-0.5 rounded text-[10px] bg-purple-500/10 text-purple-400 border border-purple-500/20">Ownership</span>
                        </div>
                    </div>
                </div>

                <!-- Modal Sub-Tabs -->
                <div class="flex border-b border-slate-800 px-5 bg-[#0e1210] overflow-x-auto">
                    <button
                        @click="modalSubTab = 'annual'"
                        :class="[
                            'px-4 py-2.5 text-xs font-semibold border-b-2 transition-all cursor-pointer whitespace-nowrap',
                            modalSubTab === 'annual'
                                ? 'border-emerald-500 text-emerald-400'
                                : 'border-transparent text-slate-400 hover:text-slate-200'
                        ]"
                    >
                        Laporan Keuangan Annual (FY)
                        <span class="ml-1 text-slate-500">({{ selectedDetailData?.annual_financials?.length || 0 }})</span>
                    </button>

                    <button
                        @click="modalSubTab = 'quarterly'"
                        :class="[
                            'px-4 py-2.5 text-xs font-semibold border-b-2 transition-all cursor-pointer whitespace-nowrap',
                            modalSubTab === 'quarterly'
                                ? 'border-emerald-500 text-emerald-400'
                                : 'border-transparent text-slate-400 hover:text-slate-200'
                        ]"
                    >
                        Laporan Keuangan Kuartalan
                        <span class="ml-1 text-slate-500">({{ selectedDetailData?.quarterly_financials?.length || 0 }})</span>
                    </button>

                    <button
                        @click="modalSubTab = 'eod'"
                        :class="[
                            'px-4 py-2.5 text-xs font-semibold border-b-2 transition-all cursor-pointer whitespace-nowrap',
                            modalSubTab === 'eod'
                                ? 'border-emerald-500 text-emerald-400'
                                : 'border-transparent text-slate-400 hover:text-slate-200'
                        ]"
                    >
                        Deret Harga EOD Excel (stock_prices)
                        <span class="ml-1 text-slate-500">({{ selectedDetailData?.eod_summary?.total_rows || 0 }})</span>
                    </button>

                    <button
                        @click="modalSubTab = 'applied_pages'"
                        :class="[
                            'px-4 py-2.5 text-xs font-semibold border-b-2 transition-all cursor-pointer whitespace-nowrap',
                            modalSubTab === 'applied_pages'
                                ? 'border-emerald-500 text-emerald-400'
                                : 'border-transparent text-slate-400 hover:text-slate-200'
                        ]"
                    >
                        Lokasi Penerapan Halaman Depan
                        <span class="ml-1 text-emerald-400 font-bold">(4 Fitur)</span>
                    </button>

                    <button
                        @click="modalSubTab = 'logs'"
                        :class="[
                            'px-4 py-2.5 text-xs font-semibold border-b-2 transition-all cursor-pointer whitespace-nowrap',
                            modalSubTab === 'logs'
                                ? 'border-emerald-500 text-emerald-400'
                                : 'border-transparent text-slate-400 hover:text-slate-200'
                        ]"
                    >
                        Log Penarikan API
                        <span class="ml-1 text-slate-500">({{ selectedDetailData?.logs?.length || 0 }})</span>
                    </button>
                </div>

                <!-- Modal Body Content -->
                <div class="p-6 overflow-y-auto flex-1">
                    <div v-if="detailLoading" class="py-16 text-center text-slate-400">
                        <RefreshCw class="w-8 h-8 animate-spin mx-auto mb-3 text-emerald-500" />
                        Memuat data detail emiten...
                    </div>

                    <template v-else>
                        <!-- SUB-TAB 1: ANNUAL FINANCIALS -->
                        <div v-if="modalSubTab === 'annual'">
                            <div v-if="selectedDetailData?.annual_financials?.length > 0" class="overflow-x-auto border border-slate-800 rounded-lg">
                                <table class="w-full text-left text-xs text-slate-300 whitespace-nowrap">
                                    <thead class="bg-[#0a0d0b] text-slate-400 uppercase border-b border-slate-800 font-mono">
                                        <tr>
                                            <th class="px-4 py-3 font-semibold sticky left-0 bg-[#0a0d0b]">Tahun</th>
                                            <th class="px-4 py-3 font-semibold text-right">Revenue</th>
                                            <th class="px-4 py-3 font-semibold text-right">Gross Profit</th>
                                            <th class="px-4 py-3 font-semibold text-right">Operating PnL</th>
                                            <th class="px-4 py-3 font-semibold text-right bg-emerald-950/60 text-emerald-400 font-bold border-b border-emerald-500/30">EBITDA</th>
                                            <th class="px-4 py-3 font-semibold text-right bg-cyan-950/60 text-cyan-400 font-bold border-b border-cyan-500/30">Depresiasi (D&A)</th>
                                            <th class="px-4 py-3 font-semibold text-right">Laba Sblm Pajak</th>
                                            <th class="px-4 py-3 font-semibold text-right">Net Profit</th>
                                            <th class="px-4 py-3 font-semibold text-right">Laba Induk</th>
                                            <th class="px-4 py-3 font-semibold text-right">EPS</th>
                                            <th class="px-4 py-3 font-semibold text-right">Total Assets</th>
                                            <th class="px-4 py-3 font-semibold text-right">Kas & Setara Kas</th>
                                            <th class="px-4 py-3 font-semibold text-right">Persediaan</th>
                                            <th class="px-4 py-3 font-semibold text-right">Total Liabilitas</th>
                                            <th class="px-4 py-3 font-semibold text-right">Utang Bunga</th>
                                            <th class="px-4 py-3 font-semibold text-right">Total Equity</th>
                                            <th class="px-4 py-3 font-semibold text-right">BVPS</th>
                                            <th class="px-4 py-3 font-semibold text-right">CFO (Operasi)</th>
                                            <th class="px-4 py-3 font-semibold text-right">CFI (Investasi)</th>
                                            <th class="px-4 py-3 font-semibold text-right">CFF (Pendanaan)</th>
                                            <th class="px-4 py-3 font-semibold text-right">Capex</th>
                                            <th class="px-4 py-3 font-semibold text-right">Free Cash Flow</th>
                                            <th class="px-4 py-3 font-semibold text-right">Lembar Saham</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-800 font-mono">
                                        <tr v-for="fin in selectedDetailData.annual_financials" :key="fin.id" class="hover:bg-slate-800/40">
                                            <td class="px-4 py-3 font-bold text-emerald-400 sticky left-0 bg-[#0e1210]">{{ fin.year }} (FY)</td>
                                            <td class="px-4 py-3 text-right">{{ formatCurrency(fin.revenue) }}</td>
                                            <td class="px-4 py-3 text-right">{{ formatCurrency(fin.gross_profit) }}</td>
                                            <td class="px-4 py-3 text-right">{{ formatCurrency(fin.operating_profit) }}</td>
                                            <td class="px-4 py-3 text-right font-bold bg-emerald-950/20" :class="fin.ebitda !== null && Number(fin.ebitda) !== 0 ? 'text-emerald-400' : 'text-amber-400/80'">
                                                <span v-if="fin.ebitda !== null && Number(fin.ebitda) !== 0">{{ formatCurrency(fin.ebitda) }}</span>
                                                <span v-else class="text-xs px-1.5 py-0.5 rounded bg-amber-500/10 text-amber-400 border border-amber-500/30">Belum Terisi</span>
                                            </td>
                                            <td class="px-4 py-3 text-right font-bold bg-cyan-950/20" :class="fin.depreciation !== null && Number(fin.depreciation) !== 0 ? 'text-cyan-400' : 'text-amber-400/80'">
                                                <span v-if="fin.depreciation !== null && Number(fin.depreciation) !== 0">{{ formatCurrency(fin.depreciation) }}</span>
                                                <span v-else class="text-xs px-1.5 py-0.5 rounded bg-amber-500/10 text-amber-400 border border-amber-500/30">Belum Terisi</span>
                                            </td>
                                            <td class="px-4 py-3 text-right">{{ formatCurrency(fin.profit_before_tax) }}</td>
                                            <td class="px-4 py-3 text-right font-semibold" :class="Number(fin.net_profit) >= 0 ? 'text-emerald-400' : 'text-red-400'">
                                                {{ formatCurrency(fin.net_profit) }}
                                            </td>
                                            <td class="px-4 py-3 text-right">{{ formatCurrency(fin.net_profit_parent) }}</td>
                                            <td class="px-4 py-3 text-right font-bold text-white">{{ fin.eps !== null ? fin.eps : '-' }}</td>
                                            <td class="px-4 py-3 text-right">{{ formatCurrency(fin.total_assets) }}</td>
                                            <td class="px-4 py-3 text-right">{{ formatCurrency(fin.cash_and_equivalents) }}</td>
                                            <td class="px-4 py-3 text-right">{{ formatCurrency(fin.inventory) }}</td>
                                            <td class="px-4 py-3 text-right">{{ formatCurrency(fin.total_liabilities) }}</td>
                                            <td class="px-4 py-3 text-right">{{ formatCurrency(fin.interest_bearing_debt) }}</td>
                                            <td class="px-4 py-3 text-right">{{ formatCurrency(fin.total_equity) }}</td>
                                            <td class="px-4 py-3 text-right">{{ fin.bvps ? Number(fin.bvps).toFixed(2) : '-' }}</td>
                                            <td class="px-4 py-3 text-right">{{ formatCurrency(fin.operating_cash_flow) }}</td>
                                            <td class="px-4 py-3 text-right">{{ formatCurrency(fin.investing_cash_flow) }}</td>
                                            <td class="px-4 py-3 text-right">{{ formatCurrency(fin.financing_cash_flow) }}</td>
                                            <td class="px-4 py-3 text-right">{{ formatCurrency(fin.capex) }}</td>
                                            <td class="px-4 py-3 text-right">{{ formatCurrency(fin.free_cash_flow) }}</td>
                                            <td class="px-4 py-3 text-right text-slate-400">{{ fin.shares_outstanding ? Number(fin.shares_outstanding).toLocaleString('id-ID') : '-' }}</td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                            <div v-else class="py-12 text-center text-slate-500">
                                Belum ada data laporan keuangan tahunan di database.
                            </div>
                        </div>

                        <!-- SUB-TAB 2: QUARTERLY FINANCIALS -->
                        <div v-if="modalSubTab === 'quarterly'">
                            <div v-if="selectedDetailData?.quarterly_financials?.length > 0" class="overflow-x-auto border border-slate-800 rounded-lg">
                                <table class="w-full text-left text-xs text-slate-300 whitespace-nowrap">
                                    <thead class="bg-[#0a0d0b] text-slate-400 uppercase border-b border-slate-800 font-mono">
                                        <tr>
                                            <th class="px-4 py-3 font-semibold sticky left-0 bg-[#0a0d0b]">Periode</th>
                                            <th class="px-4 py-3 font-semibold text-right">Revenue</th>
                                            <th class="px-4 py-3 font-semibold text-right">Gross Profit</th>
                                            <th class="px-4 py-3 font-semibold text-right">Operating PnL</th>
                                            <th class="px-4 py-3 font-semibold text-right bg-emerald-950/60 text-emerald-400 font-bold border-b border-emerald-500/30">EBITDA</th>
                                            <th class="px-4 py-3 font-semibold text-right bg-cyan-950/60 text-cyan-400 font-bold border-b border-cyan-500/30">Depresiasi (D&A)</th>
                                            <th class="px-4 py-3 font-semibold text-right">Laba Sblm Pajak</th>
                                            <th class="px-4 py-3 font-semibold text-right">Net Profit</th>
                                            <th class="px-4 py-3 font-semibold text-right">Laba Induk</th>
                                            <th class="px-4 py-3 font-semibold text-right">EPS</th>
                                            <th class="px-4 py-3 font-semibold text-right">Total Assets</th>
                                            <th class="px-4 py-3 font-semibold text-right">Kas & Setara Kas</th>
                                            <th class="px-4 py-3 font-semibold text-right">Persediaan</th>
                                            <th class="px-4 py-3 font-semibold text-right">Total Liabilitas</th>
                                            <th class="px-4 py-3 font-semibold text-right">Utang Bunga</th>
                                            <th class="px-4 py-3 font-semibold text-right">Total Equity</th>
                                            <th class="px-4 py-3 font-semibold text-right">BVPS</th>
                                            <th class="px-4 py-3 font-semibold text-right">CFO (Operasi)</th>
                                            <th class="px-4 py-3 font-semibold text-right">CFI (Investasi)</th>
                                            <th class="px-4 py-3 font-semibold text-right">CFF (Pendanaan)</th>
                                            <th class="px-4 py-3 font-semibold text-right">Capex</th>
                                            <th class="px-4 py-3 font-semibold text-right">Free Cash Flow</th>
                                            <th class="px-4 py-3 font-semibold text-right">Lembar Saham</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-800 font-mono">
                                        <tr v-for="qFin in selectedDetailData.quarterly_financials" :key="qFin.id" class="hover:bg-slate-800/40">
                                            <td class="px-4 py-3 font-bold text-purple-400 sticky left-0 bg-[#0e1210]">{{ qFin.year }} {{ qFin.period || qFin.quarter }}</td>
                                            <td class="px-4 py-3 text-right">{{ formatCurrency(qFin.revenue) }}</td>
                                            <td class="px-4 py-3 text-right">{{ formatCurrency(qFin.gross_profit) }}</td>
                                            <td class="px-4 py-3 text-right">{{ formatCurrency(qFin.operating_profit) }}</td>
                                            <td class="px-4 py-3 text-right font-bold bg-emerald-950/20" :class="qFin.ebitda !== null && Number(qFin.ebitda) !== 0 ? 'text-emerald-400' : 'text-amber-400/80'">
                                                <span v-if="qFin.ebitda !== null && Number(qFin.ebitda) !== 0">{{ formatCurrency(qFin.ebitda) }}</span>
                                                <span v-else class="text-xs px-1.5 py-0.5 rounded bg-amber-500/10 text-amber-400 border border-amber-500/30">Belum Terisi</span>
                                            </td>
                                            <td class="px-4 py-3 text-right font-bold bg-cyan-950/20" :class="qFin.depreciation !== null && Number(qFin.depreciation) !== 0 ? 'text-cyan-400' : 'text-amber-400/80'">
                                                <span v-if="qFin.depreciation !== null && Number(qFin.depreciation) !== 0">{{ formatCurrency(qFin.depreciation) }}</span>
                                                <span v-else class="text-xs px-1.5 py-0.5 rounded bg-amber-500/10 text-amber-400 border border-amber-500/30">Belum Terisi</span>
                                            </td>
                                            <td class="px-4 py-3 text-right">{{ formatCurrency(qFin.profit_before_tax) }}</td>
                                            <td class="px-4 py-3 text-right font-semibold" :class="Number(qFin.net_profit) >= 0 ? 'text-emerald-400' : 'text-red-400'">
                                                {{ formatCurrency(qFin.net_profit) }}
                                            </td>
                                            <td class="px-4 py-3 text-right">{{ formatCurrency(qFin.net_profit_parent) }}</td>
                                            <td class="px-4 py-3 text-right font-bold text-white">{{ qFin.eps !== null ? qFin.eps : '-' }}</td>
                                            <td class="px-4 py-3 text-right">{{ formatCurrency(qFin.total_assets) }}</td>
                                            <td class="px-4 py-3 text-right">{{ formatCurrency(qFin.cash_and_equivalents) }}</td>
                                            <td class="px-4 py-3 text-right">{{ formatCurrency(qFin.inventory) }}</td>
                                            <td class="px-4 py-3 text-right">{{ formatCurrency(qFin.total_liabilities) }}</td>
                                            <td class="px-4 py-3 text-right">{{ formatCurrency(qFin.interest_bearing_debt) }}</td>
                                            <td class="px-4 py-3 text-right">{{ formatCurrency(qFin.total_equity) }}</td>
                                            <td class="px-4 py-3 text-right">{{ qFin.bvps ? Number(qFin.bvps).toFixed(2) : '-' }}</td>
                                            <td class="px-4 py-3 text-right">{{ formatCurrency(qFin.operating_cash_flow) }}</td>
                                            <td class="px-4 py-3 text-right">{{ formatCurrency(qFin.investing_cash_flow) }}</td>
                                            <td class="px-4 py-3 text-right">{{ formatCurrency(qFin.financing_cash_flow) }}</td>
                                            <td class="px-4 py-3 text-right">{{ formatCurrency(qFin.capex) }}</td>
                                            <td class="px-4 py-3 text-right">{{ formatCurrency(qFin.free_cash_flow) }}</td>
                                            <td class="px-4 py-3 text-right text-slate-400">{{ qFin.shares_outstanding ? Number(qFin.shares_outstanding).toLocaleString('id-ID') : '-' }}</td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                            <div v-else class="py-12 text-center text-slate-500">
                                Belum ada data laporan keuangan kuartalan di database.
                            </div>
                        </div>

                        <!-- SUB-TAB 3: EOD EXCEL PRICES (stock_prices) -->
                        <div v-if="modalSubTab === 'eod'">
                            <div v-if="selectedDetailData?.eod_summary?.recent_prices?.length > 0" class="space-y-3">
                                <div class="text-xs text-slate-400 flex items-center justify-between">
                                    <span>Menampilkan <strong class="text-emerald-400">{{ selectedDetailData.eod_summary.recent_prices.length }} baris terbaru</strong> dari total {{ selectedDetailData.eod_summary.total_rows }} baris data EOD Stock Summary Excel:</span>
                                    <span class="font-mono text-slate-500">Range: {{ selectedDetailData.eod_summary.earliest_date }} s/d {{ selectedDetailData.eod_summary.latest_date }}</span>
                                </div>
                                <div class="overflow-x-auto border border-slate-800 rounded-lg">
                                    <table class="w-full text-left text-xs text-slate-300 whitespace-nowrap">
                                        <thead class="bg-[#0a0d0b] text-slate-400 uppercase border-b border-slate-800 font-mono">
                                            <tr>
                                                <th class="px-4 py-2.5 font-semibold">Tanggal Bursa</th>
                                                <th class="px-4 py-2.5 font-semibold text-right">Open</th>
                                                <th class="px-4 py-2.5 font-semibold text-right">High</th>
                                                <th class="px-4 py-2.5 font-semibold text-right">Low</th>
                                                <th class="px-4 py-2.5 font-semibold text-right">Close</th>
                                                <th class="px-4 py-2.5 font-semibold text-right">Volume</th>
                                                <th class="px-4 py-2.5 font-semibold text-right">Foreign Buy</th>
                                                <th class="px-4 py-2.5 font-semibold text-right">Foreign Sell</th>
                                                <th class="px-4 py-2.5 font-semibold text-right">Net Foreign</th>
                                                <th class="px-4 py-2.5 font-semibold">Sumber Upload</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-slate-800 font-mono">
                                            <tr v-for="p in selectedDetailData.eod_summary.recent_prices" :key="p.date" class="hover:bg-slate-800/40">
                                                <td class="px-4 py-2.5 font-bold text-emerald-400">{{ p.date }}</td>
                                                <td class="px-4 py-2.5 text-right">{{ Number(p.open).toLocaleString('id-ID') }}</td>
                                                <td class="px-4 py-2.5 text-right">{{ Number(p.high).toLocaleString('id-ID') }}</td>
                                                <td class="px-4 py-2.5 text-right">{{ Number(p.low).toLocaleString('id-ID') }}</td>
                                                <td class="px-4 py-2.5 text-right font-bold text-white">{{ Number(p.close).toLocaleString('id-ID') }}</td>
                                                <td class="px-4 py-2.5 text-right text-slate-400">{{ Number(p.volume).toLocaleString('id-ID') }}</td>
                                                <td class="px-4 py-2.5 text-right text-blue-400">{{ Number(p.foreign_buy).toLocaleString('id-ID') }}</td>
                                                <td class="px-4 py-2.5 text-right text-amber-400">{{ Number(p.foreign_sell).toLocaleString('id-ID') }}</td>
                                                <td class="px-4 py-2.5 text-right font-bold" :class="Number(p.foreign_net) >= 0 ? 'text-emerald-400' : 'text-red-400'">
                                                    {{ (Number(p.foreign_net) >= 0 ? '+' : '') + Number(p.foreign_net).toLocaleString('id-ID') }}
                                                </td>
                                                <td class="px-4 py-2.5 text-slate-500 font-sans text-[11px]">{{ p.source || 'excel_eod' }}</td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                            <div v-else class="py-12 text-center text-slate-500">
                                Belum ada data transaksi harian Excel (stock_prices) untuk emiten ini.
                            </div>
                        </div>

                        <!-- SUB-TAB 4: APPLIED FRONTEND PAGES -->
                        <div v-if="modalSubTab === 'applied_pages'" class="space-y-4">
                            <div class="text-xs text-slate-400 bg-emerald-500/10 border border-emerald-500/20 p-3 rounded-lg flex items-center gap-2">
                                <CheckCircle class="w-4 h-4 text-emerald-400 shrink-0" />
                                Data dari file Excel (EOD Stock Summary & XBRL) secara langsung digunakan pada 4 fitur utama platform frontend berikut:
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <div 
                                    v-for="page in selectedDetailData?.applied_frontend_pages" 
                                    :key="page.name"
                                    class="bg-[#0e1210] border border-slate-800 rounded-xl p-4 flex flex-col justify-between space-y-3"
                                >
                                    <div>
                                        <div class="flex items-center justify-between">
                                            <span class="font-bold text-white text-sm font-mono flex items-center gap-2">
                                                <Database class="w-4 h-4 text-emerald-400" />
                                                {{ page.name }}
                                            </span>
                                            <span class="px-2 py-0.5 rounded text-[10px] font-semibold bg-emerald-500/10 border border-emerald-500/20 text-emerald-400">
                                                {{ page.badge }}
                                            </span>
                                        </div>
                                        <p class="text-xs text-slate-400 mt-2 leading-relaxed">
                                            {{ page.description }}
                                        </p>
                                    </div>
                                    <div class="pt-2 border-t border-slate-800/60 flex items-center justify-between">
                                        <span class="text-[11px] text-slate-500 font-mono">Route: {{ page.route_path }}</span>
                                        <a 
                                            :href="page.route_path" 
                                            target="_blank"
                                            class="inline-flex items-center gap-1 text-xs text-emerald-400 hover:text-emerald-300 font-medium underline"
                                        >
                                            Buka Halaman <Eye class="w-3 h-3" />
                                        </a>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- SUB-TAB 5: API LOGS -->
                        <div v-if="modalSubTab === 'logs'">
                            <div v-if="selectedDetailData?.logs?.length > 0" class="overflow-x-auto border border-slate-800 rounded-lg">
                                <table class="w-full text-left text-xs text-slate-300">
                                    <thead class="bg-[#0a0d0b] text-slate-400 uppercase border-b border-slate-800 font-mono">
                                        <tr>
                                            <th class="px-4 py-3 font-semibold">Endpoint</th>
                                            <th class="px-4 py-3 font-semibold">Status</th>
                                            <th class="px-4 py-3 font-semibold">Credits Used</th>
                                            <th class="px-4 py-3 font-semibold">Waktu Eksekusi</th>
                                            <th class="px-4 py-3 font-semibold">Error Message</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-800 font-mono">
                                        <tr v-for="log in selectedDetailData.logs" :key="log.id" class="hover:bg-slate-800/40">
                                            <td class="px-4 py-3 font-semibold text-slate-200">{{ log.endpoint }}</td>
                                            <td class="px-4 py-3">
                                                <span 
                                                    :class="[
                                                        'px-2 py-0.5 rounded text-[11px] font-bold uppercase',
                                                        log.status === 'success' ? 'bg-emerald-500/10 text-emerald-400' : 'bg-red-500/10 text-red-400'
                                                    ]"
                                                >
                                                    {{ log.status }}
                                                </span>
                                            </td>
                                            <td class="px-4 py-3 font-bold text-amber-400">{{ log.credits_used }} token</td>
                                            <td class="px-4 py-3 text-slate-400 text-[11px]">{{ new Date(log.started_at).toLocaleString('id-ID') }}</td>
                                            <td class="px-4 py-3 text-red-400 text-[11px] max-w-[200px] truncate" :title="log.error_message">
                                                {{ log.error_message || '-' }}
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                            <div v-else class="py-12 text-center text-slate-500">
                                Belum ada log penarikan API khusus emiten ini.
                            </div>
                        </div>
                    </template>
                </div>

                <!-- Footer -->
                <div class="p-4 border-t border-slate-800 bg-[#0a0d0b] flex items-center justify-between">
                    <span class="text-xs text-slate-500 font-mono">
                        Ticker Symbol: {{ selectedDetailData?.stock?.code }}
                    </span>
                    <div class="flex items-center gap-2">
                        <button
                            @click="openKseiModal"
                            class="px-3 py-1.5 bg-purple-600 hover:bg-purple-500 text-white rounded-lg text-xs font-semibold transition-colors cursor-pointer flex items-center gap-1"
                        >
                            <Layers class="w-3.5 h-3.5" />
                            Upload File KSEI
                        </button>
                        <button
                            @click="closeDetailModal"
                            class="px-4 py-2 bg-slate-800 hover:bg-slate-700 text-slate-300 rounded-lg text-xs font-semibold transition-colors cursor-pointer"
                        >
                            Tutup Modal
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- =================================================== -->
        <!-- MODAL DIRECT UPLOAD FILE KSEI (.txt / .csv / .xlsx)-->
        <!-- =================================================== -->
        <div v-if="isKseiModalOpen" class="fixed inset-0 z-50 flex items-center justify-center bg-black/80 p-4">
            <div class="bg-[#121614] border border-slate-800 rounded-xl w-full max-w-lg overflow-hidden shadow-2xl">
                <div class="p-5 border-b border-slate-800 flex items-center justify-between bg-[#0a0d0b]">
                    <h3 class="font-bold text-white text-base flex items-center gap-2">
                        <Layers class="w-5 h-5 text-purple-400" />
                        Upload Data Kepemilikan KSEI
                    </h3>
                    <button @click="closeKseiModal" class="text-slate-400 hover:text-white p-1 rounded-lg hover:bg-slate-800 transition-colors cursor-pointer">
                        <X class="w-5 h-5" />
                    </button>
                </div>

                <form @submit.prevent="submitKseiUpload" class="p-5 space-y-4">
                    <div class="bg-purple-500/10 border border-purple-500/20 rounded-lg p-3 text-xs text-purple-300">
                        💡 <strong>Format File KSEI:</strong> Anda dapat langsung mengunggah file Teks KSEI asli (seperti <code>Balancepos20260831.txt</code>), file CSV, Excel (<code>.xlsx</code>), atau archive <code>.zip</code> hasil download dari KSEI.
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-300 mb-1.5">Tanggal Periode Laporan (Optional)</label>
                        <input 
                            type="date" 
                            v-model="kseiForm.period_date" 
                            class="w-full bg-[#0a0d0b] border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-200 focus:outline-none focus:border-purple-500/50"
                        />
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-300 mb-1.5">File Kepemilikan KSEI (.txt / .csv / .xlsx / .zip)</label>
                        <input 
                            type="file" 
                            @change="handleKseiFileChange"
                            accept=".txt,.csv,.xlsx,.xls,.zip"
                            required
                            class="w-full bg-[#0a0d0b] border border-slate-800 rounded-lg px-3 py-2 text-xs text-slate-300 file:mr-3 file:py-1 file:px-2.5 file:rounded-md file:border-0 file:text-xs file:font-semibold file:bg-purple-600 file:text-white hover:file:bg-purple-500 cursor-pointer"
                        />
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-3 border-t border-slate-800">
                        <button 
                            type="button" 
                            @click="closeKseiModal" 
                            class="px-4 py-2 bg-slate-800 hover:bg-slate-700 text-slate-300 rounded-lg text-xs font-semibold transition-colors cursor-pointer"
                        >
                            Batal
                        </button>
                        <button 
                            type="submit" 
                            :disabled="kseiForm.processing" 
                            class="px-4 py-2 bg-purple-600 hover:bg-purple-500 text-white rounded-lg text-xs font-semibold transition-colors disabled:opacity-50 flex items-center gap-1.5 cursor-pointer"
                        >
                            <Upload class="w-3.5 h-3.5" />
                            {{ kseiForm.processing ? 'Mengunggah & Memproses...' : 'Unggah File KSEI' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </AdminLayout>
</template>
