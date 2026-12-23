<script setup>
import { ref, computed } from 'vue';
import { Head, useForm, router } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import InputError from '@/Components/InputError.vue';
import { 
    Upload, 
    Trash2, 
    Edit, 
    FileText, 
    Image as ImageIcon, 
    Download, 
    Plus, 
    RefreshCw, 
    Database, 
    Layers, 
    ShieldAlert, 
    CheckCircle2, 
    X,
    Search,
    Check
} from '@lucide/vue';
import Swal from 'sweetalert2';
import { QuillEditor } from '@vueup/vue-quill';
import '@vueup/vue-quill/dist/vue-quill.snow.css';

const props = defineProps({
    recentSnapshots: { type: [Object, Array], default: () => ({ data: [], links: [], total: 0 }) },
    snapshotCounts: { type: Object, default: () => ({ all: 0 }) },
    filters: { type: Object, default: () => ({ search: '', type: 'all' }) },
    issuers: { type: Array, default: () => [] },
    manualInputs: { type: Array, default: () => [] },
    kongloMeta: { type: Object, default: null },
    lbreMatrix: { type: Object, default: () => ({ years: ['2026'], months: {} }) },
});

const snapSearch = ref(props.filters?.search || '');
const snapType = ref(props.filters?.type || 'all');
const expandedSnapFiles = ref({});

const snapshotList = computed(() => {
    if (Array.isArray(props.recentSnapshots)) return props.recentSnapshots;
    return props.recentSnapshots?.data || [];
});
const snapshotLinks = computed(() => (Array.isArray(props.recentSnapshots) ? [] : (props.recentSnapshots?.links || [])));
const snapshotTotal = computed(() => (Array.isArray(props.recentSnapshots) ? props.recentSnapshots.length : (props.recentSnapshots?.total ?? 0)));

const classificationTabs = [
    { key: 'all', label: 'Semua' },
    { key: 'Harian (≥5%)', label: 'Harian (≥5%)' },
    { key: 'Bulanan (1%)', label: 'Bulanan (1%)' },
    { key: 'Bulanan', label: 'Bulanan' },
    { key: 'Registrasi', label: 'Registrasi' },
    { key: 'Laporan IDX (PDF)', label: 'Laporan IDX (PDF)' },
    { key: 'Master Konglo', label: 'Master Konglo' },
    { key: 'Kombinasi', label: 'Kombinasi' },
];

function applySnapshotFilter(newType = null) {
    if (newType !== null) {
        snapType.value = newType;
    }
    router.get(route('admin.desk-brief.ownership.index'), {
        search: snapSearch.value || undefined,
        type: snapType.value !== 'all' ? snapType.value : undefined,
    }, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}

function goToSnapshotPage(url) {
    if (!url) return;
    router.visit(url, { preserveState: true, preserveScroll: true });
}

function parseFilesList(summary) {
    if (!summary) return [];
    return summary.split(',').map(s => s.trim()).filter(Boolean);
}

function toggleSnapFiles(id) {
    expandedSnapFiles.value[id] = !expandedSnapFiles.value[id];
}

const activeTab = ref('excel'); // 'excel' | 'manual' | 'backup' | 'matrix'
const searchIssuer = ref('');
const filterGroup = ref('');
const matrixSearch = ref('');

const MATRIX_MONTHS = [
    { num: '01', label: 'Jan' },
    { num: '02', label: 'Feb' },
    { num: '03', label: 'Mar' },
    { num: '04', label: 'Apr' },
    { num: '05', label: 'Mei' },
    { num: '06', label: 'Jun' },
    { num: '07', label: 'Jul' },
    { num: '08', label: 'Agu' },
    { num: '09', label: 'Sep' },
    { num: '10', label: 'Okt' },
    { num: '11', label: 'Nov' },
    { num: '12', label: 'Des' },
];

const lbreMonthSets = computed(() => {
    const out = {};
    const months = props.lbreMatrix?.months || {};
    for (const [ym, arr] of Object.entries(months)) {
        out[ym] = new Set(Array.isArray(arr) ? arr : []);
    }
    return out;
});

const matrixYears = computed(() => props.lbreMatrix?.years?.length ? props.lbreMatrix.years : ['2026']);
const matrixYearLabel = computed(() => matrixYears.value.length === 1
    ? matrixYears.value[0]
    : `${matrixYears.value[0]} - ${matrixYears.value[matrixYears.value.length - 1]}`);

const matrixIssuers = computed(() => props.issuers.filter(stock => stock.code?.trim().toUpperCase() !== '^JKSE'));

const filteredMatrixIssuers = computed(() => {
    const q = matrixSearch.value.trim().toLowerCase();
    if (!q) return matrixIssuers.value;
    return matrixIssuers.value.filter(s =>
        (s.code || '').toLowerCase().includes(q) || (s.name || '').toLowerCase().includes(q)
    );
});

const hasLbreMonth = (code, year, monthNum) => {
    const set = lbreMonthSets.value[`${year}-${monthNum}`];
    return set ? set.has(code.trim().toUpperCase()) : false;
};

// Daily Excel Upload Form
const formDaily = useForm({
    date_current: new Date().toISOString().substring(0, 10),
    files_daily_5pct: [],
});

// Monthly Excel Upload Form
const formMonthly = useForm({
    date_current: new Date().toISOString().substring(0, 10),
    file_monthly_type: null,
    file_monthly_classification: null,
    file_monthly_1pct: null,
});

// IDX PDF Disclosures Upload Form
const formPdf = useForm({
    files_idx_pdf: [],
});

// Master Konglomerasi Excel Upload Form
const formKonglo = useForm({
    file_master_konglo: null,
});

const isDraggingDaily = ref(false);
const isDraggingType = ref(false);
const isDraggingClass = ref(false);
const isDragging1Pct = ref(false);
const isDraggingPdf = ref(false);
const isDraggingKonglo = ref(false);

const handleDrop = (e, field, target = 'daily') => {
    isDraggingDaily.value = false;
    isDraggingType.value = false;
    isDraggingClass.value = false;
    isDragging1Pct.value = false;
    isDraggingPdf.value = false;
    isDraggingKonglo.value = false;
    
    if (e.dataTransfer.files && e.dataTransfer.files.length) {
        if (target === 'daily') {
            const added = Array.from(e.dataTransfer.files);
            const combined = [...formDaily.files_daily_5pct, ...added];
            if (combined.length > 10) {
                Swal.fire({
                    icon: 'warning',
                    title: 'Maksimal 10 File',
                    text: 'Anda memilih ' + combined.length + ' file. Maksimal 10 file yang diizinkan sekaligus.',
                    background: '#121614', color: '#fff', confirmButtonColor: '#eab308'
                });
                formDaily.files_daily_5pct = combined.slice(0, 10);
            } else {
                formDaily.files_daily_5pct = combined;
            }
        } else if (target === 'pdf') {
            const added = Array.from(e.dataTransfer.files).filter(f => f.name.toLowerCase().endsWith('.pdf'));
            formPdf.files_idx_pdf = [...formPdf.files_idx_pdf, ...added];
        } else if (target === 'konglo') {
            formKonglo.file_master_konglo = e.dataTransfer.files[0];
        } else {
            formMonthly[field] = e.dataTransfer.files[0];
        }
    }
};

const handleFileSelect = (e, field, target = 'daily') => {
    if (e.target.files && e.target.files.length) {
        if (target === 'daily') {
            const added = Array.from(e.target.files);
            const combined = [...formDaily.files_daily_5pct, ...added];
            if (combined.length > 10) {
                Swal.fire({
                    icon: 'warning',
                    title: 'Maksimal 10 File',
                    text: 'Anda memilih ' + combined.length + ' file. Maksimal 10 file yang diizinkan sekaligus.',
                    background: '#121614', color: '#fff', confirmButtonColor: '#eab308'
                });
                formDaily.files_daily_5pct = combined.slice(0, 10);
            } else {
                formDaily.files_daily_5pct = combined;
            }
        } else if (target === 'pdf') {
            const added = Array.from(e.target.files).filter(f => f.name.toLowerCase().endsWith('.pdf'));
            formPdf.files_idx_pdf = [...formPdf.files_idx_pdf, ...added];
        } else if (target === 'konglo') {
            formKonglo.file_master_konglo = e.target.files[0];
        } else {
            formMonthly[field] = e.target.files[0];
        }
    }
};

const removeDailyFile = (index) => {
    formDaily.files_daily_5pct.splice(index, 1);
};

const removePdfFile = (index) => {
    formPdf.files_idx_pdf.splice(index, 1);
};

const submitDaily = () => {
    if (!formDaily.files_daily_5pct || formDaily.files_daily_5pct.length === 0) {
        Swal.fire({
            icon: 'error',
            title: 'File Kosong',
            text: 'Silakan pilih minimal 1 file Excel KSEI Harian (≥5%).',
            background: '#121614',
            color: '#fff',
            confirmButtonColor: '#dc2626'
        });
        return;
    }
    formDaily.post(route('admin.desk-brief.ownership.upload'), {
        preserveScroll: true,
        onSuccess: (page) => {
            if (page.props.flash && page.props.flash.success) {
                Swal.fire({
                    icon: 'success',
                    title: 'Berhasil!',
                    text: page.props.flash.success,
                    background: '#121614',
                    color: '#fff',
                    confirmButtonColor: '#10b981'
                });
            }
            formDaily.reset('files_daily_5pct');
        },
        onError: (errors) => {
            Swal.fire({
                icon: 'error',
                title: 'Upload Gagal!',
                text: errors.message || 'Gagal mengunggah file Harian KSEI.',
                background: '#121614',
                color: '#fff',
                confirmButtonColor: '#dc2626'
            });
        }
    });
};

const submitMonthly = () => {
    if (!formMonthly.file_monthly_1pct && !formMonthly.file_monthly_classification && !formMonthly.file_monthly_type) {
        Swal.fire({
            icon: 'error',
            title: 'File Kosong',
            text: 'Silakan pilih minimal satu file Excel Bulanan KSEI.',
            background: '#121614',
            color: '#fff',
            confirmButtonColor: '#dc2626'
        });
        return;
    }
    formMonthly.post(route('admin.desk-brief.ownership.upload'), {
        preserveScroll: true,
        onSuccess: (page) => {
            if (page.props.flash && page.props.flash.success) {
                Swal.fire({
                    icon: 'success',
                    title: 'Berhasil!',
                    text: page.props.flash.success,
                    background: '#121614',
                    color: '#fff',
                    confirmButtonColor: '#10b981'
                });
            }
            formMonthly.reset('file_monthly_type', 'file_monthly_classification', 'file_monthly_1pct');
        },
        onError: (errors) => {
            Swal.fire({
                icon: 'error',
                title: 'Upload Gagal!',
                text: errors.message || 'Gagal mengunggah file Bulanan KSEI.',
                background: '#121614',
                color: '#fff',
                confirmButtonColor: '#dc2626'
            });
        }
    });
};

const submitIdxPdf = () => {
    if (!formPdf.files_idx_pdf || formPdf.files_idx_pdf.length === 0) {
        Swal.fire({
            icon: 'error',
            title: 'Berkas Kosong',
            text: 'Silakan pilih minimal 1 file PDF Laporan Keterbukaan Informasi IDX.',
            background: '#121614',
            color: '#fff',
            confirmButtonColor: '#dc2626'
        });
        return;
    }
    formPdf.post(route('admin.desk-brief.ownership.upload'), {
        preserveScroll: true,
        onSuccess: (page) => {
            if (page.props.flash && page.props.flash.success) {
                Swal.fire({
                    icon: 'success',
                    title: 'Berhasil Diekstrak!',
                    text: page.props.flash.success,
                    background: '#121614',
                    color: '#fff',
                    confirmButtonColor: '#10b981'
                });
            }
            formPdf.reset('files_idx_pdf');
        },
        onError: (errors) => {
            Swal.fire({
                icon: 'error',
                title: 'Upload Gagal!',
                text: errors.message || 'Gagal memproses berkas PDF IDX.',
                background: '#121614',
                color: '#fff',
                confirmButtonColor: '#dc2626'
            });
        }
    });
};

const submitMasterKonglo = () => {
    if (!formKonglo.file_master_konglo) {
        Swal.fire({
            icon: 'error',
            title: 'Berkas Kosong',
            text: 'Silakan pilih file Excel Master Konglomerasi (.xlsx).',
            background: '#121614',
            color: '#fff',
            confirmButtonColor: '#dc2626'
        });
        return;
    }
    formKonglo.post(route('admin.desk-brief.ownership.upload'), {
        preserveScroll: true,
        onSuccess: (page) => {
            if (page.props.flash && page.props.flash.success) {
                Swal.fire({
                    icon: 'success',
                    title: 'Master Konglomerasi Diperbarui!',
                    text: page.props.flash.success,
                    background: '#121614',
                    color: '#fff',
                    confirmButtonColor: '#10b981'
                });
            }
            formKonglo.reset('file_master_konglo');
        },
        onError: (errors) => {
            Swal.fire({
                icon: 'error',
                title: 'Upload Gagal!',
                text: errors.message || 'Gagal memproses Master Konglomerasi (.xlsx).',
                background: '#121614',
                color: '#fff',
                confirmButtonColor: '#dc2626'
            });
        }
    });
};

const deleteSnapshot = (id) => {
    Swal.fire({
        title: 'Hapus Snapshot?',
        text: "Semua data kepemilikan dan relasi (edges) yang terikat dengan snapshot ini akan dihapus permanen!",
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#dc2626',
        cancelButtonColor: '#2c3c34',
        confirmButtonText: 'Ya, Hapus!',
        cancelButtonText: 'Batal',
        background: '#121614',
        color: '#fff',
    }).then((result) => {
        if (result.isConfirmed) {
            router.delete(route('admin.desk-brief.ownership.destroy', id), {
                preserveScroll: true,
            });
        }
    });
};

// Manual Input Override Form
const editingId = ref(null);
const formManual = useForm({
    ticker: '',
    ubo: '',
    ubo_pct: '',
    group_override: '',
    ubo_source: '',
    note: '',
    ubo_image: null,
    pdf_file: null,
});

const presetGroups = [
    'Bakrie Group',
    'Salim Group',
    'Djarum Group',
    'Barito Pacific / Prajogo Pangestu',
    'Sinar Mas',
    'Astra International / Jardine',
    'Adaro Group / Boy Thohir',
    'Medea / Garibaldi Thohir',
    'MIND ID / BUMN',
    'Saratoga / Sandiaga-Seryatmadja',
    'Lippo Group',
    'CT Corp',
    'Panin Group',
    'Emtek Group',
    'MNC Group',
    'TOWR / Protelindo / Iforte',
];

const filteredIssuers = computed(() => {
    if (!searchIssuer.value) return props.issuers.slice(0, 50);
    const q = searchIssuer.value.toUpperCase();
    return props.issuers.filter(i => i.code.includes(q) || (i.name && i.name.toUpperCase().includes(q))).slice(0, 50);
});

const editManual = (item) => {
    editingId.value = item.id;
    formManual.ticker = item.ticker;
    formManual.ubo = item.ubo || '';
    formManual.ubo_pct = item.ubo_pct != null ? item.ubo_pct : '';
    formManual.group_override = item.group_override || '';
    formManual.ubo_source = item.ubo_source || '';
    formManual.note = item.note || '';
    formManual.ubo_image = null;
    formManual.pdf_file = null;
    activeTab.value = 'manual';
    window.scrollTo({ top: 300, behavior: 'smooth' });
};

const resetManualForm = () => {
    editingId.value = null;
    formManual.reset();
};

const submitManual = () => {
    if (!formManual.ticker) {
        Swal.fire({
            icon: 'error',
            title: 'Ticker Wajib Isi',
            text: 'Silakan pilih atau masukkan ticker emiten.',
            background: '#121614', color: '#fff', confirmButtonColor: '#dc2626'
        });
        return;
    }
    formManual.post(route('admin.desk-brief.ownership.manual.store'), {
        preserveScroll: true,
        onSuccess: () => {
            Swal.fire({
                icon: 'success',
                title: 'Tersimpan!',
                text: `Data manual override untuk ${formManual.ticker} berhasil disimpan.`,
                background: '#121614', color: '#fff', confirmButtonColor: '#10b981'
            });
            resetManualForm();
        },
        onError: (errors) => {
            Swal.fire({
                icon: 'error',
                title: 'Gagal Menyimpan',
                text: errors.message || 'Terjadi kesalahan saat menyimpan data.',
                background: '#121614', color: '#fff', confirmButtonColor: '#dc2626'
            });
        }
    });
};

const deleteManual = (id, ticker) => {
    Swal.fire({
        title: `Hapus Override ${ticker}?`,
        text: 'Data manual override ini akan dihapus dari sistem.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#dc2626',
        cancelButtonColor: '#374151',
        confirmButtonText: 'Ya, Hapus',
        cancelButtonText: 'Batal',
        background: '#121614',
        color: '#fff',
    }).then((result) => {
        if (result.isConfirmed) {
            router.delete(route('admin.desk-brief.ownership.manual.destroy', id), {
                preserveScroll: true,
                onSuccess: () => {
                    if (editingId.value === id) resetManualForm();
                }
            });
        }
    });
};

// JSON Import / Export
const formJsonImport = useForm({
    json_file: null,
});

const handleJsonImport = (e) => {
    if (e.target.files && e.target.files[0]) {
        formJsonImport.json_file = e.target.files[0];
        formJsonImport.post(route('admin.desk-brief.ownership.manual.import'), {
            preserveScroll: true,
            onSuccess: () => {
                Swal.fire({
                    icon: 'success',
                    title: 'Import Berhasil!',
                    text: 'Data manual override berhasil diimpor.',
                    background: '#121614', color: '#fff', confirmButtonColor: '#10b981'
                });
                formJsonImport.reset();
            },
            onError: (err) => {
                Swal.fire({
                    icon: 'error',
                    title: 'Import Gagal',
                    text: err.message || 'File JSON tidak valid.',
                    background: '#121614', color: '#fff', confirmButtonColor: '#dc2626'
                });
            }
        });
    }
};

const exportJsonManual = () => {
    const exportData = {};
    props.manualInputs.forEach(item => {
        const key = 'E:' + item.ticker;
        exportData[key] = {
            ticker: item.ticker,
            ubo: item.ubo,
            uboPct: item.ubo_pct ? parseFloat(item.ubo_pct) : null,
            group: item.group_override,
            uboSource: item.ubo_source,
            note: item.note,
            chartImage: item.ubo_image_path ? '/storage/' + item.ubo_image_path : null,
            pdfFile: item.pdf_path ? '/storage/' + item.pdf_path : null,
            pdfName: item.pdf_name,
            updatedAt: item.updated_at
        };
    });

    const blob = new Blob([JSON.stringify(exportData, null, 2)], { type: 'application/json' });
    const a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = `avenir_manual_overrides_${new Date().toISOString().substring(0, 10)}.json`;
    a.click();
};

const loadBumiExample = () => {
    formManual.ticker = 'BUMI';
    formManual.ubo = 'Nirwan D. Bakrie dan Anthony Salim (pemilik manfaat akhir resmi)';
    formManual.ubo_pct = '45.78';
    formManual.group_override = 'Bakrie Group';
    formManual.ubo_source = 'Laporan Tahunan Bumi Resources 2025 — Informasi Pemilik Manfaat Akhir';
    formManual.note = 'Struktur resmi dari bagan laporan tahunan: AS (Anthony Salim) → Mach Energy (Singapore) Pte Ltd → Mach Energy (HK) Ltd. NDB (Nirwan D. Bakrie) → PT Bakrie Capital Indonesia → Mach Energy (HK) Ltd.';
};
</script>

<template>
    <Head title="Ownership Intelligence Admin" />

    <AdminLayout>
        <template #header>
            <div class="flex justify-between items-center">
                <div>
                    <h2 class="font-semibold text-xl text-white leading-tight flex items-center gap-2">
                        <Layers class="w-6 h-6 text-emerald-400" />
                        Ownership Intelligence Admin
                    </h2>
                    <p class="text-xs text-gray-400 mt-1">Kelola data kepemilikan KSEI, snapshot harian/bulanan, dan override UBO/grup manual</p>
                </div>
            </div>
        </template>

        <div class="max-w-7xl mx-auto py-6 space-y-6">
            
            <!-- Banner Penjelasan -->
            <div class="bg-[#18201c] border border-emerald-800/40 rounded-xl p-5 shadow-lg relative overflow-hidden">
                <div class="absolute top-0 right-0 p-8 opacity-10 pointer-events-none">
                    <Database class="w-32 h-32 text-emerald-400" />
                </div>
                <h4 class="text-base font-bold text-white mb-2 flex items-center gap-2">
                    <ShieldAlert class="w-5 h-5 text-emerald-400" />
                    Kenapa perlu input manual?
                </h4>
                <p class="text-xs text-gray-300 leading-relaxed max-w-4xl">
                    Data KSEI hanya mencatat pemegang saham langsung emiten tercatat. Rantai kepemilikan di balik entitas <b>offshore atau holdco privat yang tidak listed</b> (mis. Mach Energy pemegang BUMI) tidak tersedia di CSV — informasi itu ada di prospektus, laporan tahunan, RUPS, atau investigasi pihak ketiga.
                </p>
                <div class="mt-3 text-xs text-gray-400 flex flex-wrap gap-4">
                    <span><b>(1) Data Harian & Bulanan KSEI:</b> Mengunggah file Excel KSEI untuk memantau pergerakan saham & komposisi.</span>
                    <span><b>(2) Override UBO & Grup:</b> Melengkapi pengendali akhir & struktur grup yang tidak terbaca dari Excel.</span>
                </div>
            </div>

            <!-- Tab Switcher Panel -->
            <div class="flex border-b border-gray-800 space-x-4">
                <button @click="activeTab = 'excel'" 
                        :class="[activeTab === 'excel' ? 'border-emerald-500 text-emerald-400 font-bold' : 'border-transparent text-gray-400 hover:text-gray-200']"
                        class="py-3 px-4 text-sm border-b-2 transition-colors flex items-center gap-2">
                    <Upload class="w-4 h-4" />
                    Unggah Data Excel KSEI
                </button>

                <button @click="activeTab = 'manual'" 
                        :class="[activeTab === 'manual' ? 'border-emerald-500 text-emerald-400 font-bold' : 'border-transparent text-gray-400 hover:text-gray-200']"
                        class="py-3 px-4 text-sm border-b-2 transition-colors flex items-center gap-2">
                    <Edit class="w-4 h-4" />
                    Input Data Manual UBO & Grup ({{ props.manualInputs.length }})
                </button>

                <button @click="activeTab = 'backup'" 
                        :class="[activeTab === 'backup' ? 'border-emerald-500 text-emerald-400 font-bold' : 'border-transparent text-gray-400 hover:text-gray-200']"
                        class="py-3 px-4 text-sm border-b-2 transition-colors flex items-center gap-2">
                    <Download class="w-4 h-4" />
                    Backup & Migration JSON
                </button>

                <button @click="activeTab = 'matrix'" 
                        :class="[activeTab === 'matrix' ? 'border-emerald-500 text-emerald-400 font-bold' : 'border-transparent text-gray-400 hover:text-gray-200']"
                        class="py-3 px-4 text-sm border-b-2 transition-colors flex items-center gap-2">
                    <Layers class="w-4 h-4" />
                    Matriks Kelengkapan Bulanan
                    <span class="px-2 py-0.5 text-[11px] rounded-full bg-emerald-500/10 border border-emerald-500/30 text-emerald-400 font-semibold">
                        {{ matrixYearLabel }}
                    </span>
                    <span class="px-2 py-0.5 text-[11px] rounded-full bg-gray-800 text-gray-300 font-semibold">
                        {{ matrixIssuers.length }} Emiten
                    </span>
                </button>
            </div>

            <!-- TAB 1: EXCEL KSEI UPLOAD -->
            <div v-show="activeTab === 'excel'" class="space-y-6">
                <!-- Daily 5% Card Form -->
                <form @submit.prevent="submitDaily">
                    <div class="bg-[#1A1A1A] rounded-xl border border-gray-800 p-6 shadow-md mb-6">
                        <div class="flex justify-between items-start mb-4">
                            <div>
                                <h3 class="text-base font-bold text-white flex items-center gap-2">
                                    <FileText class="w-5 h-5 text-emerald-400" />
                                    Data Pergerakan Harian (KSEI ≥5%)
                                </h3>
                                <p class="text-xs text-gray-400 mt-1">Unggah file Excel "Kepemilikan Efek ≥5%" (Balance_SID) dari KSEI setiap hari. Sistem membaca perbandingan dua tanggal & kolom perubahan.</p>
                            </div>
                            <div>
                                <label class="text-xs text-gray-400 block mb-1">Tanggal Snapshot</label>
                                <input type="date" v-model="formDaily.date_current" class="bg-[#111] border border-gray-700 rounded-lg text-white px-3 py-1.5 text-xs focus:border-emerald-500 focus:ring-1 focus:ring-emerald-500">
                            </div>
                        </div>

                        <label for="dailyFile" 
                               class="border-2 border-dashed border-gray-700 rounded-xl p-6 text-center block cursor-pointer transition-colors bg-[#141414] hover:bg-[#1f2923] hover:border-emerald-500"
                               :class="{ 'border-emerald-500 bg-emerald-950/20': isDraggingDaily }"
                               @dragover.prevent="isDraggingDaily = true"
                               @dragleave.prevent="isDraggingDaily = false"
                               @drop.prevent="handleDrop($event, 'files_daily_5pct', 'daily')">
                            <div class="text-3xl text-gray-500 mb-2">▤</div>
                            <div class="text-xs text-gray-300">
                                <span v-if="formDaily.files_daily_5pct.length" class="text-emerald-400 font-bold text-sm block mb-1">
                                    {{ formDaily.files_daily_5pct.length }} File Dipilih (Maksimal 10)
                                </span>
                                <span v-else><b>Klik untuk upload (bisa pilih sekaligus 1 - 10 file)</b> atau tarik file Excel KSEI Harian ke sini (.xlsx)</span>
                            </div>
                            <input type="file" id="dailyFile" @change="handleFileSelect($event, 'files_daily_5pct', 'daily')" accept=".xlsx,.xls" multiple class="hidden" />
                        </label>

                        <div v-if="formDaily.files_daily_5pct.length > 0" class="mt-3 space-y-1.5">
                            <div v-for="(file, idx) in formDaily.files_daily_5pct" :key="idx" 
                                 class="flex items-center justify-between bg-[#111] border border-gray-800 rounded-lg px-3 py-1.5 text-xs">
                                <div class="flex items-center gap-2 truncate">
                                    <span class="text-emerald-400 font-bold">#{{ idx + 1 }}</span>
                                    <span class="text-gray-200 truncate">{{ file.name }}</span>
                                    <span class="text-gray-500 text-[10px]">({{ (file.size / 1024 / 1024).toFixed(2) }} MB)</span>
                                </div>
                                <button type="button" @click="removeDailyFile(idx)" class="text-gray-400 hover:text-red-400 p-1">
                                    <X class="w-3.5 h-3.5" />
                                </button>
                            </div>
                        </div>

                        <div class="flex justify-end mt-4 pt-4 border-t border-gray-800">
                            <button type="submit" :disabled="formDaily.processing" class="bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold py-2.5 px-6 rounded-lg transition-colors flex items-center gap-2 disabled:opacity-50">
                                <Upload v-if="!formDaily.processing" class="w-4 h-4" />
                                <span v-else class="w-4 h-4 rounded-full border-2 border-white/20 border-t-white animate-spin"></span>
                                {{ formDaily.processing ? 'Memproses Data Harian...' : 'Upload & Proses Data Harian (≥5%)' }}
                            </button>
                        </div>
                    </div>
                </form>

                <!-- Monthly Files Card Form -->
                <form @submit.prevent="submitMonthly">
                    <div class="bg-[#1A1A1A] rounded-xl border border-gray-800 p-6 shadow-md mb-6">
                        <h3 class="text-base font-bold text-white mb-1 flex items-center gap-2">
                            <Database class="w-5 h-5 text-emerald-400" />
                            Data Bulanan KSEI
                        </h3>
                        <p class="text-xs text-gray-400 mb-4">Unggah file Excel bulanan dari KSEI (Komposisi 1%, Klasifikasi, Tipe Domestik/Asing) untuk melengkapi visualisasi analisis global.</p>

                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                            <label for="monthly1Pct" 
                                   class="border border-gray-700 border-dashed rounded-lg p-4 text-center block cursor-pointer bg-[#141414] hover:border-emerald-500 hover:bg-[#1f2923] transition-colors"
                                   :class="{ 'border-emerald-500 bg-emerald-950/20': isDragging1Pct }"
                                   @dragover.prevent="isDragging1Pct = true"
                                   @dragleave.prevent="isDragging1Pct = false"
                                   @drop.prevent="handleDrop($event, 'file_monthly_1pct', 'monthly')">
                                <div class="text-xl text-gray-400 mb-1">▦</div>
                                <div class="text-xs text-gray-300">
                                    <span v-if="formMonthly.file_monthly_1pct" class="text-emerald-400 font-bold truncate block" :title="formMonthly.file_monthly_1pct.name">{{ formMonthly.file_monthly_1pct.name }}</span>
                                    <span v-else><b>Satu Persen</b> (.xlsx)</span>
                                </div>
                                <input type="file" id="monthly1Pct" @change="handleFileSelect($event, 'file_monthly_1pct', 'monthly')" accept=".xlsx,.xls" class="hidden" />
                            </label>

                            <label for="monthlyClass" 
                                   class="border border-gray-700 border-dashed rounded-lg p-4 text-center block cursor-pointer bg-[#141414] hover:border-emerald-500 hover:bg-[#1f2923] transition-colors"
                                   :class="{ 'border-emerald-500 bg-emerald-950/20': isDraggingClass }"
                                   @dragover.prevent="isDraggingClass = true"
                                   @dragleave.prevent="isDraggingClass = false"
                                   @drop.prevent="handleDrop($event, 'file_monthly_classification', 'monthly')">
                                <div class="text-xl text-gray-400 mb-1">▦</div>
                                <div class="text-xs text-gray-300">
                                    <span v-if="formMonthly.file_monthly_classification" class="text-emerald-400 font-bold truncate block" :title="formMonthly.file_monthly_classification.name">{{ formMonthly.file_monthly_classification.name }}</span>
                                    <span v-else><b>Klasifikasi Investor</b> (.xlsx)</span>
                                </div>
                                <input type="file" id="monthlyClass" @change="handleFileSelect($event, 'file_monthly_classification', 'monthly')" accept=".xlsx,.xls" class="hidden" />
                            </label>

                            <label for="monthlyType" 
                                   class="border border-gray-700 border-dashed rounded-lg p-4 text-center block cursor-pointer bg-[#141414] hover:border-emerald-500 hover:bg-[#1f2923] transition-colors"
                                   :class="{ 'border-emerald-500 bg-emerald-950/20': isDraggingType }"
                                   @dragover.prevent="isDraggingType = true"
                                   @dragleave.prevent="isDraggingType = false"
                                   @drop.prevent="handleDrop($event, 'file_monthly_type', 'monthly')">
                                <div class="text-xl text-gray-400 mb-1">▦</div>
                                <div class="text-xs text-gray-300">
                                    <span v-if="formMonthly.file_monthly_type" class="text-emerald-400 font-bold truncate block" :title="formMonthly.file_monthly_type.name">{{ formMonthly.file_monthly_type.name }}</span>
                                    <span v-else><b>Tipe Domestik vs Asing</b> (.xlsx)</span>
                                </div>
                                <input type="file" id="monthlyType" @change="handleFileSelect($event, 'file_monthly_type', 'monthly')" accept=".xlsx,.xls" class="hidden" />
                            </label>
                        </div>

                        <div class="flex justify-end mt-6 pt-4 border-t border-gray-800">
                            <button type="submit" :disabled="formMonthly.processing" class="bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold py-2.5 px-6 rounded-lg transition-colors flex items-center gap-2 disabled:opacity-50">
                                <Upload v-if="!formMonthly.processing" class="w-4 h-4" />
                                <span v-else class="w-4 h-4 rounded-full border-2 border-white/20 border-t-white animate-spin"></span>
                                {{ formMonthly.processing ? 'Memproses Data Bulanan...' : 'Upload & Proses Data Bulanan KSEI' }}
                            </button>
                        </div>
                    </div>
                </form>

                <!-- IDX PDF Disclosures Upload Card Form -->
                <form @submit.prevent="submitIdxPdf">
                    <div class="bg-[#1A1A1A] rounded-xl border border-gray-800 p-6 shadow-md mb-6">
                        <h3 class="text-base font-bold text-white mb-1 flex items-center gap-2">
                            <FileText class="w-5 h-5 text-amber-400" />
                            Laporan IDX PDF (Registrasi Pemegang Efek / LBRE &amp; Keterbukaan Informasi Transaksi)
                        </h3>
                        <p class="text-xs text-gray-400 mb-4">
                            Unggah berkas PDF resmi dari IDX: <b>(1) Laporan Registrasi Pemegang Efek (LBRE) bulanan</b> (kata kunci IDX: <i>registrasi</i>) untuk mengisi data Radar Kepemilikan (SID, Free Float, Direksi/Komisaris, BAE, KSEI scripless, UBO), dan <b>(2) Keterbukaan Informasi Transaksi Insider / Perubahan Saham &ge;5%</b> (kata kunci IDX: <i>kepemilikan</i>). Sistem otomatis membedakan jenis PDF dan memperbarui data intelijen kepemilikan.
                        </p>

                        <!-- Drag & Drop Zone -->
                        <label for="pdfUploadInput"
                             class="border-2 border-dashed rounded-xl p-8 text-center transition-colors block cursor-pointer"
                             :class="isDraggingPdf ? 'border-amber-500 bg-amber-950/20' : 'border-gray-800 hover:border-gray-700 bg-[#141414]'"
                             @dragover.prevent="isDraggingPdf = true"
                             @dragleave.prevent="isDraggingPdf = false"
                             @drop.prevent="handleDrop($event, 'files_idx_pdf', 'pdf')">
                            <input type="file" id="pdfUploadInput" multiple accept=".pdf" class="hidden" @change="handleFileSelect($event, 'files_idx_pdf', 'pdf')" />
                            <div class="flex flex-col items-center justify-center pointer-events-none">
                                <FileText class="w-8 h-8 text-gray-500 mb-2" />
                                <p class="text-sm font-semibold text-gray-300">
                                    Klik untuk pilih berkas atau tarik &amp; lepas file PDF ke sini
                                </p>
                                <p class="text-xs text-gray-500 mt-1">Mendukung banyak file PDF sekaligus (Format resmi .pdf dari IDX)</p>
                            </div>
                        </label>

                        <!-- Selected PDF Files List -->
                        <div v-if="formPdf.files_idx_pdf.length > 0" class="mt-4 space-y-2">
                            <div class="flex justify-between items-center text-xs text-gray-400 px-1">
                                <span>{{ formPdf.files_idx_pdf.length }} Berkas PDF Dipilih</span>
                                <button type="button" @click="formPdf.files_idx_pdf = []" class="text-red-400 hover:underline">Hapus Semua</button>
                            </div>
                            <div v-for="(file, idx) in formPdf.files_idx_pdf" :key="idx" class="flex items-center justify-between bg-[#141414] border border-gray-800 px-3 py-2 rounded-lg text-xs">
                                <div class="flex items-center gap-2 truncate">
                                    <span class="text-amber-400 font-mono">#{{ idx + 1 }}</span>
                                    <span class="text-gray-300 truncate font-medium">{{ file.name }}</span>
                                    <span class="text-gray-500 font-mono">({{ (file.size / 1024 / 1024).toFixed(2) }} MB)</span>
                                </div>
                                <button type="button" @click="removePdfFile(idx)" class="text-gray-400 hover:text-red-400 p-1">
                                    <X class="w-3.5 h-3.5" />
                                </button>
                            </div>
                        </div>

                        <div class="flex justify-end mt-4 pt-4 border-t border-gray-800">
                            <button type="submit" :disabled="formPdf.processing" class="bg-amber-600 hover:bg-amber-500 text-white text-xs font-bold py-2.5 px-6 rounded-lg transition-colors flex items-center gap-2 disabled:opacity-50">
                                <Upload v-if="!formPdf.processing" class="w-4 h-4" />
                                <span v-else class="w-4 h-4 rounded-full border-2 border-white/20 border-t-white animate-spin"></span>
                                {{ formPdf.processing ? 'Memproses Berkas PDF...' : 'Upload & Ekstrak Laporan IDX (PDF)' }}
                            </button>
                        </div>
                    </div>
                </form>

                <!-- Master Konglomerasi (.xlsx) Upload Card Form -->
                <form @submit.prevent="submitMasterKonglo">
                    <div class="bg-[#1A1A1A] rounded-xl border border-emerald-700/40 p-6 shadow-md mb-6">
                        <div class="flex flex-col md:flex-row md:items-start md:justify-between gap-4 mb-4">
                            <div>
                                <h3 class="text-base font-bold text-white flex items-center gap-2">
                                    <Layers class="w-5 h-5 text-emerald-400" />
                                    Master Konglomerasi (.xlsx)
                                </h3>
                                <p class="text-xs text-gray-400 mt-1 max-w-3xl">
                                    Unggah file <b>Master Konglomerasi.xlsx</b> (sheet <i>Ownership</i> &amp; <i>Per Konglo</i>) kapan saja ada pembaruan riset rantai kepemilikan grup. Sistem langsung memperbarui <b>Grup Konglomerasi</b> &amp; <b>Portofolio</b> secara instan tanpa perlu unggah ulang Excel KSEI.
                                </p>
                            </div>
                            <div v-if="props.kongloMeta" class="flex flex-col items-start md:items-end gap-1.5 shrink-0">
                                <span class="inline-flex items-center gap-1.5 text-[11px] bg-emerald-500/15 text-emerald-300 border border-emerald-500/30 px-2.5 py-1 rounded-md font-mono">
                                    <CheckCircle2 class="w-3.5 h-3.5" />
                                    Aktif: {{ props.kongloMeta.groupCount }} grup · {{ props.kongloMeta.rowCount }} baris
                                </span>
                                <div class="flex items-center gap-3 text-[11px] text-gray-400">
                                    <span>Update: {{ props.kongloMeta.updatedAt }}</span>
                                    <a
                                        v-if="props.kongloMeta.hasExcel"
                                        :href="route('admin.desk-brief.ownership.download-konglo')"
                                        class="inline-flex items-center gap-1 text-emerald-400 hover:text-emerald-300 underline font-medium"
                                    >
                                        <Download class="w-3 h-3" />
                                        Unduh File Aktif
                                    </a>
                                </div>
                            </div>
                        </div>

                        <label
                            for="masterKongloInput"
                            class="border-2 border-dashed rounded-xl p-6 text-center transition-colors block cursor-pointer"
                            :class="isDraggingKonglo ? 'border-emerald-500 bg-emerald-950/20' : 'border-gray-700 hover:border-emerald-500 bg-[#141414] hover:bg-[#1f2923]'"
                            @dragover.prevent="isDraggingKonglo = true"
                            @dragleave.prevent="isDraggingKonglo = false"
                            @drop.prevent="handleDrop($event, 'file_master_konglo', 'konglo')"
                        >
                            <input
                                id="masterKongloInput"
                                type="file"
                                accept=".xlsx,.xls"
                                class="hidden"
                                @change="handleFileSelect($event, 'file_master_konglo', 'konglo')"
                            />
                            <div class="flex flex-col items-center justify-center pointer-events-none">
                                <Layers class="w-7 h-7 text-emerald-400/80 mb-2" />
                                <p v-if="formKonglo.file_master_konglo" class="text-sm font-bold text-emerald-400">
                                    {{ formKonglo.file_master_konglo.name }}
                                    <span class="text-xs font-normal text-gray-400 ml-1">
                                        ({{ (formKonglo.file_master_konglo.size / 1024).toFixed(1) }} KB)
                                    </span>
                                </p>
                                <p v-else class="text-xs text-gray-300">
                                    <b>Klik untuk pilih Master Konglomerasi.xlsx</b> atau tarik &amp; lepas file ke sini
                                </p>
                            </div>
                        </label>

                        <div class="flex justify-end mt-4 pt-4 border-t border-gray-800">
                            <button
                                type="submit"
                                :disabled="formKonglo.processing"
                                class="bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold py-2.5 px-6 rounded-lg transition-colors flex items-center gap-2 disabled:opacity-50"
                            >
                                <Upload v-if="!formKonglo.processing" class="w-4 h-4" />
                                <span v-else class="w-4 h-4 rounded-full border-2 border-white/20 border-t-white animate-spin"></span>
                                {{ formKonglo.processing ? 'Memproses Master Konglomerasi...' : 'Upload & Terapkan Master Konglomerasi' }}
                            </button>
                        </div>
                    </div>
                </form>

                <!-- Snapshot History Table -->
                <div class="bg-[#1A1A1A] rounded-xl border border-gray-800 overflow-hidden shadow-md">
                    <div class="p-4 bg-[#222] border-b border-gray-800 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                        <h4 class="text-sm font-bold text-white uppercase tracking-wider">
                            Snapshot Tersimpan ({{ snapshotTotal }})
                        </h4>
                        <div class="flex items-center gap-2">
                            <input
                                v-model="snapSearch"
                                @keyup.enter="applySnapshotFilter()"
                                type="text"
                                placeholder="Cari tanggal / nama file..."
                                class="bg-[#141414] border border-gray-700 text-gray-200 text-xs rounded-lg px-3 py-1.5 w-56 focus:border-emerald-500 focus:outline-none"
                            />
                            <button
                                @click="applySnapshotFilter()"
                                type="button"
                                class="px-3 py-1.5 bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-semibold rounded-lg transition-colors"
                            >
                                Cari
                            </button>
                            <button
                                v-if="snapSearch || snapType !== 'all'"
                                @click="snapSearch = ''; applySnapshotFilter('all')"
                                type="button"
                                class="px-2.5 py-1.5 bg-gray-800 hover:bg-gray-700 text-gray-300 text-xs rounded-lg transition-colors"
                            >
                                Reset
                            </button>
                        </div>
                    </div>

                    <!-- Classification Filter Tabs -->
                    <div class="px-4 py-2.5 bg-[#181818] border-b border-gray-800 flex flex-wrap gap-2">
                        <button
                            v-for="tab in classificationTabs"
                            :key="tab.key"
                            type="button"
                            @click="applySnapshotFilter(tab.key)"
                            class="px-3 py-1.5 rounded-lg text-xs font-semibold transition-colors flex items-center gap-1.5 border"
                            :class="snapType === tab.key
                                ? 'bg-emerald-500/15 text-emerald-300 border-emerald-500/40'
                                : 'bg-[#222] text-gray-400 border-gray-700/70 hover:text-gray-200'"
                        >
                            <span>{{ tab.label }}</span>
                            <span class="px-1.5 py-0.5 rounded bg-black/30 text-[10px] font-mono">
                                {{ props.snapshotCounts?.[tab.key] ?? 0 }}
                            </span>
                        </button>
                    </div>

                    <div class="divide-y divide-gray-800">
                        <div v-for="snap in snapshotList" :key="snap.id" class="p-4 flex items-start justify-between gap-4 hover:bg-white/5 transition-colors">
                            <div class="min-w-0 flex-1">
                                <div class="text-sm font-bold text-white flex flex-wrap items-center gap-2">
                                    <span>{{ snap.period_date }}</span>
                                    <span v-if="snap.snapshot_type === 'Bulanan (1%)'" class="text-[10px] bg-cyan-500/10 text-cyan-400 border border-cyan-500/20 px-2 py-0.5 rounded font-mono">Bulanan (1%)</span>
                                    <span v-else-if="snap.snapshot_type === 'Bulanan'" class="text-[10px] bg-blue-500/10 text-blue-400 border border-blue-500/20 px-2 py-0.5 rounded font-mono">Bulanan</span>
                                    <span v-else-if="snap.snapshot_type === 'Registrasi' || snap.snapshot_type === 'Laporan Registrasi'" class="text-[10px] bg-teal-500/10 text-teal-400 border border-teal-500/20 px-2 py-0.5 rounded font-mono">Registrasi (LBRE)</span>
                                    <span v-else-if="snap.snapshot_type === 'Kombinasi'" class="text-[10px] bg-purple-500/10 text-purple-400 border border-purple-500/20 px-2 py-0.5 rounded font-mono">Kombinasi (Harian &amp; Bulanan)</span>
                                    <span v-else-if="snap.snapshot_type === 'Laporan IDX (PDF)'" class="text-[10px] bg-amber-500/10 text-amber-400 border border-amber-500/20 px-2 py-0.5 rounded font-mono">Laporan IDX (PDF)</span>
                                    <span v-else-if="snap.snapshot_type === 'Master Konglo'" class="text-[10px] bg-emerald-500/15 text-emerald-300 border border-emerald-500/30 px-2 py-0.5 rounded font-mono">Master Konglomerasi</span>
                                    <span v-else class="text-[10px] bg-emerald-500/10 text-emerald-400 border border-emerald-500/20 px-2 py-0.5 rounded font-mono">{{ snap.snapshot_type || 'Harian (≥5%)' }}</span>
                                </div>

                                <div v-if="parseFilesList(snap.files_summary).length" class="mt-2 flex flex-wrap gap-1.5">
                                    <span
                                        v-for="(fname, fIdx) in (expandedSnapFiles[snap.id] ? parseFilesList(snap.files_summary) : parseFilesList(snap.files_summary).slice(0, 3))"
                                        :key="fIdx"
                                        class="text-[11px] text-gray-300 bg-[#252525] border border-gray-700/80 px-2 py-0.5 rounded font-mono break-all"
                                    >
                                        {{ fname }}
                                    </span>
                                    <button
                                        v-if="parseFilesList(snap.files_summary).length > 3"
                                        type="button"
                                        @click="toggleSnapFiles(snap.id)"
                                        class="text-[11px] text-emerald-400 hover:text-emerald-300 underline px-1.5 py-0.5"
                                    >
                                        {{ expandedSnapFiles[snap.id] ? 'Tutup' : `+${parseFilesList(snap.files_summary).length - 3} file lainnya` }}
                                    </button>
                                </div>

                                <div class="text-xs text-gray-500 mt-1.5">Diunggah: {{ new Date(snap.created_at).toLocaleString('id-ID') }}</div>
                            </div>
                            <button @click="deleteSnapshot(snap.id)" class="shrink-0 text-xs text-gray-400 hover:text-red-400 border border-gray-700 hover:border-red-500 px-3 py-1.5 rounded-md transition-colors flex items-center gap-1">
                                <Trash2 class="w-3.5 h-3.5" />
                                Hapus
                            </button>
                        </div>
                        <div v-if="!snapshotList.length" class="p-8 text-center text-xs text-gray-500 italic">
                            Tidak ada snapshot yang cocok dengan filter.
                        </div>
                    </div>

                    <!-- Pagination -->
                    <div v-if="snapshotLinks.length > 3" class="p-3 bg-[#181818] border-t border-gray-800 flex flex-wrap items-center justify-between gap-2">
                        <div class="text-xs text-gray-400">
                            Menampilkan {{ props.recentSnapshots?.from || 0 }}–{{ props.recentSnapshots?.to || 0 }} dari {{ snapshotTotal }} snapshot
                        </div>
                        <div class="flex flex-wrap gap-1">
                            <button
                                v-for="(link, idx) in snapshotLinks"
                                :key="idx"
                                type="button"
                                :disabled="!link.url"
                                @click="goToSnapshotPage(link.url)"
                                class="px-2.5 py-1 rounded text-xs border transition-colors"
                                :class="link.active
                                    ? 'bg-emerald-600 text-white border-emerald-500 font-bold'
                                    : (link.url ? 'bg-[#222] text-gray-300 border-gray-700 hover:bg-gray-800' : 'bg-[#1a1a1a] text-gray-600 border-gray-800 cursor-not-allowed')"
                                v-html="link.label"
                            />
                        </div>
                    </div>
                </div>
            </div>

            <!-- TAB 2: MANUAL INPUT OVERRIDE -->
            <div v-show="activeTab === 'manual'" class="space-y-6">
                <!-- Form Input / Edit Override -->
                <div class="bg-[#1A1A1A] rounded-xl border border-gray-800 p-6 shadow-md">
                    <div class="flex justify-between items-center mb-4 pb-3 border-b border-gray-800">
                        <div>
                            <h3 class="text-base font-bold text-white flex items-center gap-2">
                                <Edit class="w-5 h-5 text-emerald-400" />
                                {{ editingId ? 'Edit Manual Override' : 'Form Input Manual Override UBO & Grup' }}
                            </h3>
                            <p class="text-xs text-gray-400 mt-1">Lengkapi informasi pengendali akhir (UBO), persentase stake, grup konglomerat, dan bagan/PDF prospektus per emiten.</p>
                        </div>
                        <div class="flex gap-2">
                            <button type="button" @click="loadBumiExample" class="text-xs bg-gray-800 hover:bg-gray-700 text-gray-300 px-3 py-1.5 rounded-lg border border-gray-700 transition-colors">
                                Lihat Contoh (BUMI)
                            </button>
                            <button v-if="editingId" type="button" @click="resetManualForm" class="text-xs bg-gray-800 hover:bg-gray-700 text-red-400 px-3 py-1.5 rounded-lg border border-gray-700 transition-colors flex items-center gap-1">
                                <X class="w-3.5 h-3.5" />
                                Batal Edit
                            </button>
                        </div>
                    </div>

                    <form @submit.prevent="submitManual" class="space-y-4">
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                            <!-- Ticker Selector -->
                            <div>
                                <label class="block text-xs font-medium text-gray-300 mb-1">Ticker Emiten <span class="text-red-400">*</span></label>
                                <div class="relative">
                                    <input type="text" v-model="formManual.ticker" placeholder="mis. BUMI" class="w-full bg-[#111] border border-gray-700 rounded-lg text-white text-xs px-3 py-2 uppercase focus:border-emerald-500 focus:ring-1 focus:ring-emerald-500">
                                </div>
                                <InputError :message="formManual.errors.ticker" class="mt-1" />
                            </div>

                            <!-- UBO Name -->
                            <div>
                                <label class="block text-xs font-medium text-gray-300 mb-1">Pengendali Akhir / UBO (Nama Entitas)</label>
                                <input type="text" v-model="formManual.ubo" placeholder="mis. Anthony Salim & Nirwan Bakrie" class="w-full bg-[#111] border border-gray-700 rounded-lg text-white text-xs px-3 py-2 focus:border-emerald-500 focus:ring-1 focus:ring-emerald-500">
                            </div>

                            <!-- UBO Stake % -->
                            <div>
                                <label class="block text-xs font-medium text-gray-300 mb-1">Perkiraan Stake UBO (%)</label>
                                <input type="number" step="0.01" min="0" max="100" v-model="formManual.ubo_pct" placeholder="mis. 45.78" class="w-full bg-[#111] border border-gray-700 rounded-lg text-white text-xs px-3 py-2 focus:border-emerald-500 focus:ring-1 focus:ring-emerald-500">
                            </div>
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <!-- Group Override -->
                            <div>
                                <label class="block text-xs font-medium text-gray-300 mb-1">Grup Konglomerat (Override)</label>
                                <select v-model="formManual.group_override" class="w-full bg-[#111] border border-gray-700 rounded-lg text-white text-xs px-3 py-2 focus:border-emerald-500 focus:ring-1 focus:ring-emerald-500">
                                    <option value="">-- Tidak Diubah / Tidak Bergrup --</option>
                                    <option v-for="g in presetGroups" :key="g" :value="g">{{ g }}</option>
                                </select>
                            </div>

                            <!-- UBO Source -->
                            <div>
                                <label class="block text-xs font-medium text-gray-300 mb-1">Sumber Data / Referensi</label>
                                <input type="text" v-model="formManual.ubo_source" placeholder="mis. Laporan Tahunan 2025, Prospektus RUPS, Keterbukaan Informasi" class="w-full bg-[#111] border border-gray-700 rounded-lg text-white text-xs px-3 py-2 focus:border-emerald-500 focus:ring-1 focus:ring-emerald-500">
                            </div>
                        </div>

                        <!-- Notes / Explanation -->
                        <div>
                            <label class="block text-xs font-medium text-gray-300 mb-1">Catatan / Penjelasan Rantai Kepemilikan</label>
                            <div class="bg-[#111] border border-gray-700 rounded-lg overflow-hidden quill-wrapper">
                                <QuillEditor 
                                    theme="snow" 
                                    v-model:content="formManual.note" 
                                    contentType="html"
                                    style="min-height: 150px; color: white;" 
                                    placeholder="Jelaskan alur entitas holding offshore atau informasi pendukung lainnya..."
                                />
                            </div>
                        </div>

                        <!-- Upload Image & PDF -->
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 pt-2">
                            <div>
                                <label class="block text-xs font-medium text-gray-300 mb-1">Upload Gambar Bagan Struktur (.png, .jpg)</label>
                                <input type="file" @change="e => formManual.ubo_image = e.target.files[0]" accept="image/*" class="block w-full text-xs text-gray-400 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-emerald-600/20 file:text-emerald-400 hover:file:bg-emerald-600/30">
                            </div>

                            <div>
                                <label class="block text-xs font-medium text-gray-300 mb-1">Upload Lampiran Dokumen PDF Prospektus (.pdf)</label>
                                <input type="file" @change="e => formManual.pdf_file = e.target.files[0]" accept=".pdf" class="block w-full text-xs text-gray-400 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-emerald-600/20 file:text-emerald-400 hover:file:bg-emerald-600/30">
                            </div>
                        </div>

                        <div class="flex justify-end gap-3 pt-4 border-t border-gray-800">
                            <button type="button" @click="resetManualForm" class="px-4 py-2 text-xs bg-gray-800 text-gray-300 rounded-lg hover:bg-gray-700 transition-colors">
                                Reset
                            </button>
                            <button type="submit" :disabled="formManual.processing" class="bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold py-2 px-6 rounded-lg transition-colors flex items-center gap-2 disabled:opacity-50">
                                <Plus class="w-4 h-4" />
                                {{ editingId ? 'Simpan Perubahan' : 'Simpan Override' }}
                            </button>
                        </div>
                    </form>
                </div>

                <!-- Table of Manual Override Entries -->
                <div class="bg-[#1A1A1A] rounded-xl border border-gray-800 overflow-hidden shadow-md">
                    <div class="p-4 bg-[#222] border-b border-gray-800 flex justify-between items-center">
                        <h4 class="text-sm font-bold text-white uppercase tracking-wider">Daftar Manual Override Tersimpan ({{ props.manualInputs.length }})</h4>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full text-xs text-left text-gray-300">
                            <thead class="bg-[#161616] text-gray-400 uppercase font-mono border-b border-gray-800">
                                <tr>
                                    <th class="px-4 py-3">Ticker</th>
                                    <th class="px-4 py-3">Pengendali Akhir / UBO</th>
                                    <th class="px-4 py-3">Stake (%)</th>
                                    <th class="px-4 py-3">Grup Konglomerat</th>
                                    <th class="px-4 py-3">Sumber Data</th>
                                    <th class="px-4 py-3">Lampiran</th>
                                    <th class="px-4 py-3 text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-800">
                                <tr v-for="item in props.manualInputs" :key="item.id" class="hover:bg-white/5 transition-colors">
                                    <td class="px-4 py-3 font-bold text-emerald-400">{{ item.ticker }}</td>
                                    <td class="px-4 py-3">{{ item.ubo || '—' }}</td>
                                    <td class="px-4 py-3 font-mono">{{ item.ubo_pct ? item.ubo_pct + '%' : '—' }}</td>
                                    <td class="px-4 py-3">
                                        <span v-if="item.group_override" class="bg-gray-800 text-gray-200 px-2 py-0.5 rounded text-[10px]">{{ item.group_override }}</span>
                                        <span v-else class="text-gray-600">—</span>
                                    </td>
                                    <td class="px-4 py-3 text-gray-400 max-w-xs truncate" :title="item.ubo_source">{{ item.ubo_source || '—' }}</td>
                                    <td class="px-4 py-3">
                                        <div class="flex items-center gap-2">
                                            <a v-if="item.ubo_image_path" :href="'/storage/' + item.ubo_image_path" target="_blank" class="text-emerald-400 hover:underline flex items-center gap-1">
                                                <ImageIcon class="w-3.5 h-3.5" /> Gambar
                                            </a>
                                            <a v-if="item.pdf_path" :href="'/storage/' + item.pdf_path" target="_blank" class="text-blue-400 hover:underline flex items-center gap-1">
                                                <FileText class="w-3.5 h-3.5" /> PDF
                                            </a>
                                            <span v-if="!item.ubo_image_path && !item.pdf_path" class="text-gray-600">—</span>
                                        </div>
                                    </td>
                                    <td class="px-4 py-3 text-right">
                                        <div class="flex justify-end gap-2">
                                            <button @click="editManual(item)" class="text-gray-400 hover:text-emerald-400 p-1 transition-colors" title="Edit">
                                                <Edit class="w-4 h-4" />
                                            </button>
                                            <button @click="deleteManual(item.id, item.ticker)" class="text-gray-400 hover:text-red-400 p-1 transition-colors" title="Hapus">
                                                <Trash2 class="w-4 h-4" />
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                                <tr v-if="!props.manualInputs.length">
                                    <td colspan="7" class="px-4 py-8 text-center text-gray-500 italic">
                                        Belum ada data override manual yang tersimpan.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- TAB 3: BACKUP & MIGRATION JSON -->
            <div v-show="activeTab === 'backup'" class="space-y-6">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <!-- Export Box -->
                    <div class="bg-[#1A1A1A] rounded-xl border border-gray-800 p-6 shadow-md">
                        <h3 class="text-base font-bold text-white mb-2 flex items-center gap-2">
                            <Download class="w-5 h-5 text-emerald-400" />
                            Export Data JSON Manual Override
                        </h3>
                        <p class="text-xs text-gray-400 mb-4">Unduh seluruh entri override UBO & grup dalam format file `.json` untuk cadangan (backup) atau migrasi antar lingkungan.</p>
                        <button @click="exportJsonManual" class="bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold py-2.5 px-5 rounded-lg transition-colors flex items-center gap-2">
                            <Download class="w-4 h-4" />
                            Export {{ props.manualInputs.length }} Override ke JSON
                        </button>
                    </div>

                    <!-- Import Box -->
                    <div class="bg-[#1A1A1A] rounded-xl border border-gray-800 p-6 shadow-md">
                        <h3 class="text-base font-bold text-white mb-2 flex items-center gap-2">
                            <Upload class="w-5 h-5 text-emerald-400" />
                            Import Data JSON Manual Override
                        </h3>
                        <p class="text-xs text-gray-400 mb-4">Unggah file `avenir_manual_overrides.json` untuk memasukkan banyak data override manual secara kolektif sekaligus.</p>
                        
                        <label for="importJsonFile" class="bg-gray-800 hover:bg-gray-700 text-gray-200 text-xs font-bold py-2.5 px-5 rounded-lg cursor-pointer inline-flex items-center gap-2 border border-gray-700 transition-colors">
                            <Upload class="w-4 h-4 text-emerald-400" />
                            Pilih File JSON untuk Import
                            <input type="file" id="importJsonFile" @change="handleJsonImport" accept=".json" class="hidden">
                        </label>
                    </div>
                </div>
            </div>

            <!-- TAB 4: MATRIKS KELENGKAPAN BULANAN (REGISTRASI / LBRE) -->
            <div v-show="activeTab === 'matrix'" class="bg-[#1A1A1A] rounded-xl border border-gray-800 shadow-md overflow-hidden">
                <div class="p-5 border-b border-gray-800 flex flex-col md:flex-row md:items-center md:justify-between gap-4">
                    <div>
                        <h3 class="text-base font-bold text-white flex items-center gap-2">
                            <Layers class="w-4 h-4 text-emerald-400" />
                            Matriks Kelengkapan LBRE per Bulan Kirim IDX
                        </h3>
                        <p class="text-xs text-gray-400 mt-1">
                            Kelengkapan laporan Registrasi / LBRE {{ matrixYearLabel }}, berdasarkan field Tanggal dan Waktu pengiriman IDX pada PDF, bukan periode laporan atau tanggal unggah ke Avenir.
                        </p>
                    </div>
                    <div class="flex flex-wrap items-center gap-3">
                        <div class="flex items-center gap-3 text-xs text-gray-300 mr-2">
                            <span class="inline-flex items-center gap-1.5">
                                <span class="w-4 h-4 rounded bg-emerald-500/15 border border-emerald-500/40 text-emerald-400 inline-flex items-center justify-center"><Check class="w-3 h-3" /></span>
                                Pengiriman tercatat
                            </span>
                            <span class="inline-flex items-center gap-1.5">
                                <span class="w-4 h-4 rounded bg-rose-500/15 border border-rose-500/40 text-rose-400 inline-flex items-center justify-center"><X class="w-3 h-3" /></span>
                                Pengiriman belum tercatat
                            </span>
                        </div>
                        <div class="relative">
                            <Search class="w-3.5 h-3.5 text-gray-400 absolute left-3 top-1/2 -translate-y-1/2" />
                            <input
                                v-model="matrixSearch"
                                type="text"
                                placeholder="Cari kode / nama emiten (mis: AADI)"
                                class="pl-8 pr-3 py-1.5 bg-[#111111] border border-gray-700 rounded-lg text-xs text-white placeholder-gray-500 focus:border-emerald-500 focus:ring-0 w-64"
                            />
                        </div>
                    </div>
                </div>

                <div class="max-h-[65vh] overflow-auto">
                    <table class="w-full text-left border-collapse text-xs">
                        <thead class="sticky top-0 z-30 bg-[#141A16]">
                            <tr class="border-b border-gray-800">
                                <th rowspan="2" class="sticky left-0 z-40 bg-[#141A16] px-2.5 sm:px-4 py-3 font-bold text-gray-300 uppercase tracking-wider min-w-[150px] sm:min-w-[240px] border-r border-gray-800">
                                    EMITEN
                                </th>
                                <th
                                    v-for="yr in matrixYears"
                                    :key="`yr-${yr}`"
                                    colspan="12"
                                    class="px-3 py-2 text-center font-bold text-gray-200 uppercase tracking-wider border-r border-gray-800"
                                >
                                    TAHUN {{ yr }}
                                </th>
                            </tr>
                            <tr class="border-b border-gray-800 bg-[#111613]">
                                <template v-for="yr in matrixYears" :key="`mos-${yr}`">
                                    <th
                                        v-for="mo in MATRIX_MONTHS"
                                        :key="`${yr}-${mo.num}`"
                                        class="px-2 py-2 text-center font-semibold text-gray-400 min-w-[44px] border-r border-gray-800/60"
                                    >
                                        {{ mo.label }}
                                    </th>
                                </template>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-800/70">
                            <tr v-for="stock in filteredMatrixIssuers" :key="stock.code" class="hover:bg-[#1E2420] transition-colors">
                                <td class="sticky left-0 z-20 bg-[#1A1A1A] px-2.5 sm:px-4 py-2.5 border-r border-gray-800 whitespace-nowrap">
                                    <span class="font-bold text-white">{{ stock.code }}</span>
                                    <span class="text-gray-400 ml-1.5 sm:ml-2 text-[11px] truncate inline-block max-w-[85px] sm:max-w-[155px] align-bottom">{{ stock.name }}</span>
                                </td>
                                <template v-for="yr in matrixYears" :key="`${stock.code}-${yr}`">
                                    <td
                                        v-for="mo in MATRIX_MONTHS"
                                        :key="`${stock.code}-${yr}-${mo.num}`"
                                        class="px-1.5 py-2 text-center border-r border-gray-800/40"
                                    >
                                        <span
                                            v-if="hasLbreMonth(stock.code, yr, mo.num)"
                                            :title="`${stock.code} · ${mo.label} ${yr}: Pengiriman IDX tercatat`"
                                            class="inline-flex w-5 h-5 rounded bg-emerald-500/15 border border-emerald-500/40 text-emerald-400 items-center justify-center"
                                        >
                                            <Check class="w-3 h-3" />
                                        </span>
                                        <span
                                            v-else
                                            :title="`${stock.code} · ${mo.label} ${yr}: Pengiriman IDX belum tercatat`"
                                            class="inline-flex w-5 h-5 rounded bg-rose-500/10 border border-rose-500/30 text-rose-400 items-center justify-center"
                                        >
                                            <X class="w-3 h-3" />
                                        </span>
                                    </td>
                                </template>
                            </tr>
                            <tr v-if="filteredMatrixIssuers.length === 0">
                                <td :colspan="1 + matrixYears.length * 12" class="px-4 py-8 text-center text-gray-500">
                                    Tidak ada emiten yang cocok dengan pencarian "{{ matrixSearch }}".
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

        </div>
    </AdminLayout>
</template>

<style>
/* Adjusting quill editor dark theme */
.quill-wrapper .ql-toolbar {
  background: #111111 !important;
  border: none !important;
  border-bottom: 1px solid rgba(255, 255, 255, 0.1) !important;
}
.quill-wrapper .ql-container {
  border: none !important;
  font-family: inherit !important;
  font-size: 13px !important;
}
.quill-wrapper .ql-editor {
  min-height: 150px;
  color: #fff !important;
}
.quill-wrapper .ql-stroke {
  stroke: #94a3b8 !important;
}
.quill-wrapper .ql-fill {
  fill: #94a3b8 !important;
}
.quill-wrapper .ql-picker-label {
  color: #94a3b8 !important;
}
</style>
