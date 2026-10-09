<script setup>
import { ref, computed } from 'vue';
import { Head, useForm, router } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { Upload, Trash2, Pencil, X, Search, Building2, RefreshCw, FileText, BarChart3, ChevronRight, ExternalLink } from '@lucide/vue';
import Swal from 'sweetalert2';

const props = defineProps({
    stocks: Array,
    stats: Object,
});

/* ── Financial Detail Modal ── */
const detailModal = ref(false);
const detailLoading = ref(false);
const selectedStock = ref(null);
const financialRecords = ref([]);
const apiLogs = ref([]);
const activeModalTab = ref('financials');

const openDetailModal = async (stock) => {
    selectedStock.value = stock;
    detailModal.value = true;
    detailLoading.value = true;
    financialRecords.value = [];
    apiLogs.value = [];
    activeModalTab.value = 'financials';

    try {
        const res = await fetch(route('admin.master-stock.financials', stock.code));
        const json = await res.json();
        if (json.status === 'success') {
            financialRecords.value = json.records || [];
            apiLogs.value = json.logs || [];
            if (json.audit) {
                selectedStock.value = { ...selectedStock.value, audit: json.audit };
            }
        }
    } catch (err) {
        console.error('Failed to load financial records:', err);
    } finally {
        detailLoading.value = false;
    }
};

const formatAmount = (val) => {
    if (val === null || val === undefined || isNaN(val)) return '-';
    const num = Number(val);
    const absVal = Math.abs(num);
    if (absVal >= 1e12) {
        return (num / 1e12).toFixed(2) + ' T';
    } else if (absVal >= 1e9) {
        return (num / 1e9).toFixed(2) + ' B';
    } else if (absVal >= 1e6) {
        return (num / 1e6).toFixed(2) + ' M';
    }
    return num.toLocaleString('id-ID');
};

/* ── Import Excel Form ── */
const importForm = useForm({ file: null });
const isDragging = ref(false);

const handleDrop = (e) => {
    isDragging.value = false;
    if (e.dataTransfer.files?.[0]) importForm.file = e.dataTransfer.files[0];
};
const handleFileSelect = (e) => {
    if (e.target.files?.[0]) importForm.file = e.target.files[0];
};

const submitImport = () => {
    if (!importForm.file) {
        Swal.fire({ icon: 'warning', title: 'Pilih file dulu', background: '#0b1210', color: '#fff', confirmButtonColor: '#1ea95b' });
        return;
    }
    importForm.post(route('admin.master-stock.import'), {
        preserveScroll: true,
        onSuccess: (page) => {
            Swal.fire({ icon: 'success', title: 'Import Berhasil!', text: page.props.flash?.success, background: '#0b1210', color: '#fff', confirmButtonColor: '#1ea95b' });
            importForm.reset('file');
        },
        onError: (errors) => {
            Swal.fire({ icon: 'error', title: 'Import Gagal', text: errors.message || 'Periksa format file.', background: '#0b1210', color: '#fff', confirmButtonColor: '#dc2626' });
        },
    });
};

/* ── Sync Logos ── */
const syncingLogos = ref(false);
const syncLogos = () => {
    Swal.fire({
        title: 'Sync Logo dari IDX?',
        text: 'Akan mengisi kolom logo_url untuk semua emiten yang belum memiliki logo.',
        icon: 'question',
        showCancelButton: true,
        confirmButtonColor: '#1ea95b',
        cancelButtonColor: '#374151',
        confirmButtonText: 'Ya, Sync!',
        cancelButtonText: 'Batal',
        background: '#0b1210',
        color: '#fff',
    }).then((result) => {
        if (result.isConfirmed) {
            syncingLogos.value = true;
            router.post(route('admin.master-stock.sync-logos'), {}, {
                preserveScroll: true,
                onSuccess: (page) => {
                    syncingLogos.value = false;
                    Swal.fire({ icon: 'success', title: 'Sync Selesai!', text: page.props.flash?.success, background: '#0b1210', color: '#fff', confirmButtonColor: '#1ea95b' });
                },
                onFinish: () => { syncingLogos.value = false; },
            });
        }
    });
};

/* ── Sync Financials (Sectors API) ── */
const syncingFinancials = ref(false);
const syncFinancials = (code = null) => {
    const isSingle = !!code;
    Swal.fire({
        title: isSingle ? `Sync Data Keuangan ${code}?` : 'Sync Data Keuangan Emiten (5 Tahun)?',
        text: isSingle 
            ? `Panggil laporan keuangan 5 tahunan emiten ${code} dari Sectors API.`
            : 'Menarik data laporan keuangan 5 tahun untuk batch emiten dari Sectors API.',
        icon: 'question',
        showCancelButton: true,
        confirmButtonColor: '#1ea95b',
        cancelButtonColor: '#374151',
        confirmButtonText: 'Ya, Sync Sekarang!',
        cancelButtonText: 'Batal',
        background: '#0b1210',
        color: '#fff',
    }).then((result) => {
        if (result.isConfirmed) {
            syncingFinancials.value = true;
            router.post(route('admin.master-stock.sync-financials'), { code }, {
                preserveScroll: true,
                onSuccess: (page) => {
                    syncingFinancials.value = false;
                    Swal.fire({ icon: 'success', title: 'Sync Berhasil!', text: page.props.flash?.success, background: '#0b1210', color: '#fff', confirmButtonColor: '#1ea95b' });
                },
                onError: (errors) => {
                    syncingFinancials.value = false;
                    Swal.fire({ icon: 'error', title: 'Sync Gagal', text: errors.message || 'Gagal menarik data dari Sectors API.', background: '#0b1210', color: '#fff', confirmButtonColor: '#dc2626' });
                },
                onFinish: () => { syncingFinancials.value = false; },
            });
        }
    });
};

/* ── Edit Modal ── */
const editModal = ref(false);
const editForm = useForm({ code: '', name: '', sector: '', sub_industry_code: '', sub_industry: '', is_sharia: false, logo_url: '', fs_date: '', fiscal_year_end: '' });

const openEdit = (stock) => {
    editForm.code = stock.code;
    editForm.name = stock.name ?? '';
    editForm.sector = stock.sector ?? '';
    editForm.sub_industry_code = stock.sub_industry_code ?? '';
    editForm.sub_industry = stock.sub_industry ?? '';
    editForm.is_sharia = !!stock.is_sharia;
    editForm.logo_url = stock.logo_url ?? '';
    editForm.fs_date = stock.fs_date ?? '';
    editForm.fiscal_year_end = stock.fiscal_year_end ?? '';
    editModal.value = true;
};

const submitEdit = () => {
    editForm.put(route('admin.master-stock.update', editForm.code), {
        preserveScroll: true,
        onSuccess: () => {
            editModal.value = false;
            Swal.fire({ icon: 'success', title: 'Disimpan!', background: '#0b1210', color: '#fff', confirmButtonColor: '#1ea95b', timer: 1500, showConfirmButton: false });
        },
        onError: (e) => {
            Swal.fire({ icon: 'error', title: 'Gagal', text: e.message, background: '#0b1210', color: '#fff', confirmButtonColor: '#dc2626' });
        },
    });
};

/* ── Delete ── */
const deleteStock = (code) => {
    Swal.fire({
        title: `Hapus ${code}?`,
        text: 'Data emiten ini akan dihapus dari master list.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#dc2626',
        cancelButtonColor: '#374151',
        confirmButtonText: 'Ya, Hapus!',
        cancelButtonText: 'Batal',
        background: '#0b1210',
        color: '#fff',
    }).then((result) => {
        if (result.isConfirmed) {
            router.delete(route('admin.master-stock.destroy', code), { preserveScroll: true });
        }
    });
};

/* ── Table Filters ── */
const search = ref('');
const sectorFilter = ref('');
const completenessFilter = ref('');

const sectorOptions = computed(() => {
    const s = new Set(props.stocks.map(s => s.sector).filter(Boolean));
    return [...s].sort();
});

const filtered = computed(() => {
    let list = props.stocks;
    if (sectorFilter.value) list = list.filter(s => s.sector === sectorFilter.value);
    if (completenessFilter.value) list = list.filter(s => s.completeness_status === completenessFilter.value);
    if (search.value.trim()) {
        const q = search.value.trim().toUpperCase();
        list = list.filter(s =>
            s.code?.toUpperCase().includes(q) ||
            s.name?.toUpperCase().includes(q) ||
            s.sub_industry?.toUpperCase().includes(q)
        );
    }
    return list;
});

/* ── Pagination ── */
const page = ref(1);
const perPage = 20;
const totalPages = computed(() => Math.ceil(filtered.value.length / perPage));
const paginated = computed(() => {
    const start = (page.value - 1) * perPage;
    return filtered.value.slice(start, start + perPage);
});
const goPage = (p) => { page.value = Math.max(1, Math.min(p, totalPages.value)); };
</script>

<template>
    <Head title="Master Emiten Admin" />

    <AdminLayout>
        <div class="admin-theme max-w-7xl mx-auto py-6">

            <!-- Title & Actions -->
            <div class="flex justify-between items-center mb-6 px-1">
                <h2 class="font-semibold text-xl leading-tight" style="color: #6dff9d">
                    Master Emiten
                </h2>
                <div class="flex items-center gap-2">
                    <button @click="syncLogos" :disabled="syncingLogos"
                        class="btn flex items-center gap-2 text-sm">
                        <RefreshCw :class="['w-4 h-4', syncingLogos && 'animate-spin']" />
                        Sync Logo IDX
                    </button>
                    <!-- Hidden: Sync Sectors API (100% 1-Direction from Excel Upload)
                    <button @click="syncFinancials()" :disabled="syncingFinancials"
                        class="btn flex items-center gap-2 text-sm bg-emerald-600/30 text-emerald-300 border border-emerald-500/40 hover:bg-emerald-600/50">
                        <RefreshCw :class="['w-4 h-4', syncingFinancials && 'animate-spin']" />
                        Sync Keuangan (Sectors API)
                    </button>
                    -->
                </div>
            </div>

            <!-- Stats -->

            <!-- Data Completeness Dashboard Cards -->
            <div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-6">
                <div class="statCard cursor-pointer hover:border-emerald-500/50 transition-all"
                    :class="{ 'border-emerald-500 bg-emerald-950/20': completenessFilter === '' }"
                    @click="completenessFilter = ''; page = 1">
                    <div class="statLabel text-xs text-[var(--muted)] uppercase font-semibold">Total Emiten Master</div>
                    <div class="statNum text-2xl font-bold text-white mt-1">{{ stats.total }}</div>
                    <div class="text-[11px] text-[var(--muted)] mt-1">EOD Terbaru: <span class="text-[#6dff9d] font-mono">{{ stats.latest_global_eod }}</span></div>
                </div>

                <div class="statCard cursor-pointer hover:border-emerald-500/50 transition-all"
                    :class="{ 'border-emerald-500 bg-emerald-950/20': completenessFilter === 'complete' }"
                    @click="completenessFilter = 'complete'; page = 1">
                    <div class="statLabel text-xs text-emerald-400 uppercase font-semibold flex items-center gap-1">
                        <span>🟢</span> Data Lengkap (18/18 Q)
                    </div>
                    <div class="statNum text-2xl font-bold text-emerald-400 mt-1">
                        {{ stocks.filter(s => s.completeness_status === 'complete').length }}
                    </div>
                    <div class="text-[11px] text-emerald-300/70 mt-1">Q1 2022 - Q2 2026 (18 Periode)</div>
                </div>

                <div class="statCard cursor-pointer hover:border-amber-500/50 transition-all"
                    :class="{ 'border-amber-500 bg-amber-950/20': completenessFilter === 'incomplete' }"
                    @click="completenessFilter = 'incomplete'; page = 1">
                    <div class="statLabel text-xs text-amber-400 uppercase font-semibold flex items-center gap-1">
                        <span>🟡</span> Belum Lengkap (&lt;18 Q)
                    </div>
                    <div class="statNum text-2xl font-bold text-amber-400 mt-1">
                        {{ stocks.filter(s => s.completeness_status === 'incomplete').length }}
                    </div>
                    <div class="text-[11px] text-amber-300/70 mt-1">Ada Data tapi &lt;18 Periode</div>
                </div>

                <div class="statCard cursor-pointer hover:border-rose-500/50 transition-all"
                    :class="{ 'border-rose-500 bg-rose-950/20': completenessFilter === 'needs_financials' }"
                    @click="completenessFilter = 'needs_financials'; page = 1">
                    <div class="statLabel text-xs text-rose-400 uppercase font-semibold flex items-center gap-1">
                        <span>🔴</span> Belum Ada Data (0 Q)
                    </div>
                    <div class="statNum text-2xl font-bold text-rose-400 mt-1">
                        {{ stocks.filter(s => s.completeness_status === 'needs_financials').length }}
                    </div>
                    <div class="text-[11px] text-rose-300/70 mt-1">Belum Ada Keuangan Ter-load</div>
                </div>
            </div>

            <!-- Import Section -->
            <div class="adminForm">
                <h3>Import Master Emiten</h3>
                <p class="adminHint">Upload file "Financial Data and Ratio" Excel (kolom A–H). Data akan di-upsert berdasarkan kode saham — aman untuk re-upload.</p>

                <label for="masterFile"
                    class="admUpload block mt-4"
                    :class="{ drag: isDragging }"
                    @dragover.prevent="isDragging = true"
                    @dragleave.prevent="isDragging = false"
                    @drop.prevent="handleDrop">
                    <div class="ic">📊</div>
                    <div class="tx">
                        <span v-if="importForm.file" class="text-[#6dff9d] font-bold">{{ importForm.file.name }}</span>
                        <span v-else><b>Klik atau seret file Excel</b> ke sini — Financial Data and Ratio (.xlsx)</span>
                    </div>
                    <input type="file" id="masterFile" @change="handleFileSelect" accept=".xlsx,.xls" class="hidden" />
                </label>

                <div class="flex justify-end mt-4">
                    <button type="button" @click="submitImport" :disabled="importForm.processing"
                        class="btn primary flex items-center gap-2">
                        <Upload v-if="!importForm.processing" class="w-4 h-4" />
                        <span v-else class="w-4 h-4 rounded-full border-2 border-white/20 border-t-transparent animate-spin"></span>
                        {{ importForm.processing ? 'Memproses...' : 'Import Excel' }}
                    </button>
                </div>
            </div>

            <!-- Table -->
            <div class="adminForm !p-0 overflow-hidden">
                <!-- Table Header / Filters -->
                <div class="flex flex-wrap items-center gap-3 p-4 border-b border-[var(--line)]">
                    <div class="relative flex-1 min-w-[200px] max-w-sm">
                        <Search class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-[var(--muted)]" />
                        <input
                            v-model="search"
                            placeholder="Cari kode, nama, sub-industri..."
                            class="w-full bg-[#111] border border-[var(--line)] rounded-lg text-sm text-white pl-9 pr-3 py-2 focus:border-[#42e579] outline-none"
                            @input="page = 1"
                        />
                    </div>
                    <select v-model="completenessFilter" @change="page = 1"
                        class="bg-[#111] border border-[var(--line)] rounded-lg text-sm text-white px-3 py-2 focus:border-[#42e579] outline-none">
                        <option value="">Semua Status Kelengkapan</option>
                        <option value="complete">🟢 Lengkap (18/18 Q1 2022 - Q2 2026)</option>
                        <option value="incomplete">🟡 Belum Lengkap (1–17 Kuartal)</option>
                        <option value="needs_financials">🔴 Belum Ada Data (0 Kuartal)</option>
                    </select>
                    <select v-model="sectorFilter" @change="page = 1"
                        class="bg-[#111] border border-[var(--line)] rounded-lg text-sm text-white px-3 py-2 focus:border-[#42e579] outline-none">
                        <option value="">Semua Sektor</option>
                        <option v-for="s in sectorOptions" :key="s" :value="s">{{ s }}</option>
                    </select>
                    <span class="text-xs text-[var(--muted)] ml-auto whitespace-nowrap">
                        {{ filtered.length }} dari {{ stocks.length }} emiten
                    </span>
                </div>

                <!-- Table Body -->
                <div class="overflow-x-auto">
                    <table class="admTable">
                        <thead>
                            <tr>
                                <th>Logo</th>
                                <th>Kode</th>
                                <th>Nama</th>
                                <th>Sektor</th>
                                <th>Kelengkapan</th>
                                <th>Periode LK</th>
                                <th>Revenue</th>
                                <th>Laba Bersih</th>
                                <th>Ekuitas</th>
                                <th>EPS / BVPS</th>
                                <th>Histori EOD</th>
                                <th class="text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="stock in paginated" :key="stock.code">
                                <td>
                                    <img
                                        v-if="stock.logo_url && !stock.imgError"
                                        :src="stock.logo_url"
                                        :alt="stock.code"
                                        class="w-8 h-8 rounded object-contain bg-white/5"
                                        @error="stock.imgError = true"
                                    />
                                    <div v-else class="w-8 h-8 rounded bg-[#26352f] flex items-center justify-center text-[10px] text-[var(--muted)] font-bold">{{ stock.code.slice(0,2) }}</div>
                                </td>
                                <td><span class="font-mono font-bold text-[#6dff9d]">{{ stock.code }}</span></td>
                                <td class="max-w-[180px] truncate" :title="stock.name">{{ stock.name }}</td>
                                <td>
                                    <span class="text-[var(--text2)] text-xs block max-w-[130px] truncate">{{ stock.sector }}</span>
                                    <span class="text-[10px] text-[var(--muted)] block truncate max-w-[130px]">{{ stock.sub_industry }}</span>
                                </td>
                                <td>
                                    <span v-if="stock.completeness_status === 'complete'"
                                        class="inline-flex items-center gap-1 text-[11px] px-2 py-0.5 rounded bg-emerald-950/80 text-emerald-400 border border-emerald-800/60 font-medium"
                                        title="Lengkap 18/18 periode (Q1 2022 - Q2 2026)">
                                        🟢 Lengkap (18/18)
                                    </span>
                                    <span v-else-if="stock.completeness_status === 'incomplete'"
                                        class="inline-flex items-center gap-1 text-[11px] px-2 py-0.5 rounded bg-amber-950/80 text-amber-400 border border-amber-800/60 font-medium"
                                        :title="`Terisi ${stock.fin_q_count || 0} dari 18 periode baseline`">
                                        🟡 Belum Lengkap ({{ stock.fin_q_count || 0 }}/18)
                                    </span>
                                    <span v-else
                                        class="inline-flex items-center gap-1 text-[11px] px-2 py-0.5 rounded bg-rose-950/80 text-rose-400 border border-rose-800/60 font-medium">
                                        🔴 Belum Ada Data (0/18)
                                    </span>
                                </td>
                                <!-- Periode LK -->
                                <td>
                                    <div class="text-xs font-mono">
                                        <span v-if="stock.latest_fin" class="text-emerald-300 font-semibold">
                                            {{ stock.latest_fin.year }} {{ stock.latest_fin.quarter || stock.latest_fin.period }}
                                        </span>
                                        <span v-else-if="stock.fin_count > 0" class="text-amber-300">
                                            {{ stock.max_fin_year }} ({{ stock.fin_count }}Q)
                                        </span>
                                        <span v-else class="text-amber-400/70 text-[11px] italic">Belum Sync</span>
                                    </div>
                                </td>
                                <!-- Revenue -->
                                <td>
                                    <span class="text-xs font-mono text-white">
                                        {{ formatAmount(stock.latest_fin?.revenue) }}
                                    </span>
                                </td>
                                <!-- Net Profit -->
                                <td>
                                    <span :class="['text-xs font-mono font-semibold', (stock.latest_fin?.net_profit || 0) >= 0 ? 'text-emerald-400' : 'text-rose-400']">
                                        {{ formatAmount(stock.latest_fin?.net_profit) }}
                                    </span>
                                </td>
                                <!-- Equity -->
                                <td>
                                    <span class="text-xs font-mono text-[var(--text2)]">
                                        {{ formatAmount(stock.latest_fin?.total_equity) }}
                                    </span>
                                </td>
                                <!-- EPS / BVPS -->
                                <td>
                                    <div class="text-[11px] font-mono text-cyan-300/90">
                                        <span>EPS: {{ stock.latest_fin?.eps !== null && stock.latest_fin?.eps !== undefined ? stock.latest_fin.eps : '-' }}</span>
                                        <span class="block text-[10px] text-[var(--muted)]">BVPS: {{ stock.latest_fin?.bvps !== null && stock.latest_fin?.bvps !== undefined ? stock.latest_fin.bvps : '-' }}</span>
                                    </div>
                                </td>
                                <!-- Histori EOD -->
                                <td>
                                    <div class="text-xs font-mono">
                                        <span v-if="stock.latest_eod" class="text-white">{{ stock.latest_eod }}</span>
                                        <span v-else class="text-rose-400">Tidak ada</span>
                                        <span class="text-[10px] text-[var(--muted)] block">({{ stock.eod_count }} sesi)</span>
                                    </div>
                                </td>
                                <!-- Aksi -->
                                <td>
                                    <div class="flex justify-end gap-1">
                                        <a :href="`/desk-brief/terminal?symbol=${stock.code}`" target="_blank" class="miniBtn flex items-center gap-1 bg-[#182a22] text-[#6dff9d] border-[#1ea95b]/40 hover:bg-[#1ea95b]/20" title="Buka Avenir Terminal di Tab Baru">
                                            <ExternalLink class="w-3 h-3" /> Terminal
                                        </a>
                                        <button @click="openDetailModal(stock)" class="miniBtn flex items-center gap-1 bg-cyan-950/40 text-cyan-300 border-cyan-800/50 hover:bg-cyan-900/60" title="Buka Detail LK 5-Tahun untuk pencocokan data">
                                            <FileText class="w-3 h-3" /> Detail LK
                                        </button>
                                        <!-- Hidden: Sync FS (Sectors API)
                                        <button @click="syncFinancials(stock.code)" class="miniBtn flex items-center gap-1 bg-emerald-950/40 text-emerald-300 border-emerald-800/50 hover:bg-emerald-900/60" title="Sync data keuangan 5 tahun dari Sectors API">
                                            <RefreshCw class="w-3 h-3" /> Sync FS
                                        </button>
                                        -->
                                        <button @click="openEdit(stock)" class="miniBtn flex items-center gap-1">
                                            <Pencil class="w-3 h-3" /> Edit
                                        </button>
                                        <button @click="deleteStock(stock.code)" class="miniBtn danger flex items-center gap-1">
                                            <Trash2 class="w-3 h-3" /> Hapus
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="!paginated.length">
                                <td colspan="12" class="text-center py-10 text-[var(--muted)] italic">Tidak ada data ditemukan.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination -->
                <div v-if="totalPages > 1" class="flex items-center justify-between px-4 py-3 border-t border-[var(--line)]">
                    <span class="text-xs text-[var(--muted)]">Halaman {{ page }} / {{ totalPages }}</span>
                    <div class="flex gap-1">
                        <button @click="goPage(1)" :disabled="page === 1" class="pageBtn">«</button>
                        <button @click="goPage(page - 1)" :disabled="page === 1" class="pageBtn">‹</button>
                        <button
                            v-for="p in Math.min(5, totalPages)"
                            :key="p"
                            @click="goPage(p)"
                            :class="['pageBtn', page === p && 'active']">{{ p }}</button>
                        <button @click="goPage(page + 1)" :disabled="page === totalPages" class="pageBtn">›</button>
                        <button @click="goPage(totalPages)" :disabled="page === totalPages" class="pageBtn">»</button>
                    </div>
                </div>
            </div>
        </div>
    </AdminLayout>

    <!-- Edit Modal -->
    <Teleport to="body">
        <div v-if="editModal" class="modalOverlay" @click.self="editModal = false">
            <div class="modalBox">
                <div class="modalHead">
                    <h3>Edit Emiten — <span class="text-[#6dff9d]">{{ editForm.code }}</span></h3>
                    <button @click="editModal = false" class="modalClose"><X class="w-5 h-5"/></button>
                </div>

                <form @submit.prevent="submitEdit" class="modalBody">
                    <div class="grid grid-cols-2 gap-4">
                        <div class="formGroup col-span-2">
                            <label>Nama Perusahaan</label>
                            <input v-model="editForm.name" type="text" class="formInput" />
                        </div>
                        <div class="formGroup">
                            <label>Sektor</label>
                            <input v-model="editForm.sector" type="text" class="formInput" />
                        </div>
                        <div class="formGroup">
                            <label>Kode Sub Industri</label>
                            <input v-model="editForm.sub_industry_code" type="text" class="formInput font-mono" maxlength="10" />
                        </div>
                        <div class="formGroup col-span-2">
                            <label>Sub Industri</label>
                            <input v-model="editForm.sub_industry" type="text" class="formInput" />
                        </div>
                        <div class="formGroup col-span-2">
                            <label>Logo URL</label>
                            <input v-model="editForm.logo_url" type="url" class="formInput font-mono text-xs" placeholder="https://..." />
                        </div>
                        <div class="formGroup">
                            <label>FS Date</label>
                            <input v-model="editForm.fs_date" type="text" class="formInput" placeholder="03/31/2026" />
                        </div>
                        <div class="formGroup">
                            <label>Fiscal Year End</label>
                            <input v-model="editForm.fiscal_year_end" type="text" class="formInput" placeholder="Dec" />
                        </div>
                        <div class="formGroup">
                            <label class="flex items-center gap-2 cursor-pointer">
                                <input v-model="editForm.is_sharia" type="checkbox" class="accent-[#42e579] w-4 h-4" />
                                <span>Saham Syariah</span>
                            </label>
                        </div>
                    </div>

                    <div class="flex justify-end gap-3 mt-6 pt-4 border-t border-[var(--line)]">
                        <button type="button" @click="editModal = false" class="btn">Batal</button>
                        <button type="submit" :disabled="editForm.processing" class="btn primary flex items-center gap-2">
                            <span v-if="editForm.processing" class="w-4 h-4 rounded-full border-2 border-white/30 border-t-transparent animate-spin"></span>
                            Simpan Perubahan
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </Teleport>

    <!-- Detail LK 5-Tahun Modal -->
    <Teleport to="body">
        <div v-if="detailModal" class="modalOverlay" @click.self="detailModal = false">
            <div class="modalBox !max-w-4xl">
                <div class="modalHead">
                    <div class="flex items-center gap-2">
                        <FileText class="w-5 h-5 text-cyan-400" />
                        <h3>Detail Laporan Keuangan Multi-Tahun — <span class="text-[#6dff9d] font-mono">{{ selectedStock?.code }}</span> ({{ selectedStock?.name }})</h3>
                    </div>
                    <button @click="detailModal = false" class="modalClose"><X class="w-5 h-5"/></button>
                </div>

                <!-- Modal Sub-Tabs -->
                <div class="flex border-b border-[var(--line)] px-6 bg-[#0b1210]">
                    <button
                        @click="activeModalTab = 'financials'"
                        :class="['px-4 py-2.5 text-xs font-semibold border-b-2 transition-all cursor-pointer', activeModalTab === 'financials' ? 'border-[#42e579] text-[#6dff9d]' : 'border-transparent text-[var(--muted)] hover:text-white']"
                    >
                        Laporan Keuangan Multi-Tahun ({{ financialRecords.length }})
                    </button>
                    <button
                        @click="activeModalTab = 'logs'"
                        :class="['px-4 py-2.5 text-xs font-semibold border-b-2 transition-all cursor-pointer', activeModalTab === 'logs' ? 'border-[#42e579] text-[#6dff9d]' : 'border-transparent text-[var(--muted)] hover:text-white']"
                    >
                        Log Penarikan API ({{ apiLogs.length }})
                    </button>
                </div>

                <div class="modalBody max-h-[70vh] overflow-y-auto">
                    <div v-if="detailLoading" class="py-12 text-center">
                        <div class="inline-block w-8 h-8 rounded-full border-3 border-emerald-500/20 border-t-emerald-400 animate-spin"></div>
                        <p class="text-xs text-[var(--muted)] mt-2">Memuat rekaman data {{ selectedStock?.code }}...</p>
                    </div>

                    <!-- TAB 1: FINANCIALS -->
                    <div v-else-if="activeModalTab === 'financials'">
                        <!-- Audit Baseline Card Q1 2022 - Q2 2026 -->
                        <div v-if="selectedStock?.audit" class="p-4 rounded-xl bg-[#08100d] border border-emerald-500/20 space-y-3 mb-4">
                            <div class="flex items-center justify-between flex-wrap gap-2">
                                <div class="flex items-center gap-2">
                                    <h4 class="text-xs font-bold uppercase tracking-wider text-emerald-400">
                                        Audit Kelengkapan Keuangan (Q1 2022 – Q2 2026)
                                    </h4>
                                    <span :class="[
                                        'text-[10px] px-2 py-0.5 rounded font-bold uppercase tracking-wider',
                                        selectedStock.audit.status === 'complete' ? 'bg-emerald-950 text-emerald-300 border border-emerald-800' :
                                        selectedStock.audit.status === 'incomplete' ? 'bg-amber-950 text-amber-300 border border-amber-800' :
                                        'bg-rose-950 text-rose-300 border border-rose-800'
                                    ]">
                                        {{ selectedStock.audit.status === 'complete' ? 'Lengkap (18/18)' : selectedStock.audit.status === 'incomplete' ? `Belum Lengkap (${selectedStock.audit.found_count}/18)` : 'Belum Ada Data (0/18)' }}
                                    </span>
                                </div>
                                <div class="text-xs text-[var(--muted)] font-mono">
                                    Acuan: <b class="text-white">18 Kuartal Baseline</b>
                                </div>
                            </div>

                            <!-- 18 Period Badge Grid -->
                            <div class="grid grid-cols-6 sm:grid-cols-9 gap-1.5 pt-1">
                                <div
                                    v-for="p in selectedStock.audit.details"
                                    :key="p.key"
                                    :class="[
                                        'p-1.5 rounded text-center text-[10px] font-mono font-semibold border flex flex-col items-center justify-center transition-all',
                                        p.exists 
                                            ? 'bg-emerald-950/60 border-emerald-700/60 text-emerald-300' 
                                            : 'bg-rose-950/40 border-rose-900/60 text-rose-400 opacity-80'
                                    ]"
                                    :title="p.exists ? `Ada di database: ${p.label}` : `BELUM UPLOAD / KOSONG: ${p.label}`"
                                >
                                    <span class="text-[10px] text-[var(--muted)]">{{ p.year }}</span>
                                    <span class="font-bold flex items-center gap-0.5">
                                        <span v-if="p.exists" class="text-emerald-400">✓</span>
                                        <span v-else class="text-rose-500">✗</span>
                                        Q{{ p.quarter }}
                                    </span>
                                </div>
                            </div>

                            <div v-if="selectedStock.audit.missing_periods?.length" class="text-[11px] text-amber-300/90 pt-1 flex items-start gap-1">
                                <span class="font-semibold text-amber-400 flex-shrink-0">Periode Belum Ada ({{ selectedStock.audit.missing_periods.length }}):</span>
                                <span class="font-mono text-amber-200/70">{{ selectedStock.audit.missing_periods.join(', ') }}</span>
                            </div>
                        </div>

                        <div v-if="!financialRecords.length" class="py-12 text-center">
                            <p class="text-amber-400 font-semibold">Belum ada rekaman laporan keuangan di database.</p>
                            <p class="text-xs text-[var(--muted)] mt-1">Unggah file Excel Laporan Keuangan di menu <b class="text-emerald-400">Upload Excel Rasio Keuangan</b> (/admin/financial-ratios) untuk mengisikan data emiten ini.</p>
                        </div>

                        <div v-else class="space-y-4">
                            <div class="text-xs text-[var(--muted)] flex justify-between items-center bg-[#0b1210] p-3 rounded-lg border border-[var(--line)]">
                                <span>Total Rekaman DB: <b class="text-emerald-400">{{ financialRecords.length }} Laporan Periode</b></span>
                                <span>Sektor: <b class="text-white">{{ selectedStock?.sector }}</b></span>
                            </div>

                            <div class="overflow-x-auto rounded-lg border border-[var(--line)]">
                                <table class="admTable !text-xs">
                                    <thead>
                                        <tr>
                                            <th>Tahun</th>
                                            <th>Periode</th>
                                            <th>Revenue</th>
                                            <th>Laba Bersih</th>
                                            <th>Total Aset</th>
                                            <th>Total Ekuitas</th>
                                            <th>Kas Operasi (CFO)</th>
                                            <th>EPS</th>
                                            <th>BVPS</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr v-for="rec in financialRecords" :key="rec.id">
                                            <td class="font-bold text-white font-mono">{{ rec.year }}</td>
                                            <td>
                                                <span class="px-2 py-0.5 rounded bg-emerald-950/80 text-emerald-300 font-mono text-[11px]">
                                                    {{ rec.quarter || rec.period || rec.period_type }}
                                                </span>
                                            </td>
                                            <td class="font-mono text-white">{{ formatAmount(rec.revenue) }}</td>
                                            <td class="font-mono font-semibold" :class="(rec.net_profit || 0) >= 0 ? 'text-emerald-400' : 'text-rose-400'">
                                                {{ formatAmount(rec.net_profit) }}
                                            </td>
                                            <td class="font-mono text-[var(--text2)]">{{ formatAmount(rec.total_assets) }}</td>
                                            <td class="font-mono text-[var(--text2)]">{{ formatAmount(rec.total_equity) }}</td>
                                            <td class="font-mono text-cyan-300">{{ formatAmount(rec.operating_cash_flow) }}</td>
                                            <td class="font-mono text-amber-300">{{ rec.eps !== null ? rec.eps : '-' }}</td>
                                            <td class="font-mono text-amber-300">{{ rec.bvps !== null ? rec.bvps : '-' }}</td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <!-- TAB 2: API SYNC LOGS -->
                    <div v-else-if="activeModalTab === 'logs'">
                        <div v-if="!apiLogs.length" class="py-12 text-center text-[var(--muted)] italic">
                            Belum ada catatan log penarikan API (Sectors API / RapidAPI Yahoo Finance) untuk emiten ini.
                        </div>
                        <div v-else class="overflow-x-auto rounded-lg border border-[var(--line)]">
                            <table class="admTable !text-xs">
                                <thead>
                                    <tr>
                                        <th>Provider API</th>
                                        <th>Endpoint / Symbol</th>
                                        <th>Status</th>
                                        <th>Credits</th>
                                        <th>Detail Catatan / Log Status</th>
                                        <th>Waktu</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="log in apiLogs" :key="log.id">
                                        <td class="font-bold font-mono">
                                            <span :class="['px-2 py-0.5 rounded text-[10px] uppercase font-mono tracking-wider', log.provider === 'sectors_app' ? 'bg-emerald-950 text-emerald-300 border border-emerald-800/60' : 'bg-cyan-950 text-cyan-300 border border-cyan-800/60']">
                                                {{ log.provider || 'SECTORS_APP' }}
                                            </span>
                                        </td>
                                        <td class="font-mono text-white max-w-[180px] truncate" :title="log.endpoint">{{ log.endpoint }}</td>
                                        <td>
                                            <span :class="['px-2 py-0.5 rounded-full text-[10px] font-semibold', log.status === 'success' ? 'bg-emerald-950 text-emerald-400 border border-emerald-800/60' : log.status === 'warning' ? 'bg-amber-950 text-amber-400 border border-amber-800/60' : 'bg-rose-950 text-rose-400 border border-rose-800/60']">
                                                {{ log.status }}
                                            </span>
                                        </td>
                                        <td class="font-mono font-bold text-purple-300">{{ log.credits_used || 0 }}</td>
                                        <td class="text-xs text-[var(--text2)] max-w-[280px]">
                                            {{ log.error_message || (log.status === 'success' ? 'Berhasil menarik data' : '-') }}
                                        </td>
                                        <td class="text-[10px] text-[var(--muted)] font-mono whitespace-nowrap">{{ log.created_at || log.started_at }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div class="flex justify-end mt-6 pt-4 border-t border-[var(--line)]">
                        <button type="button" @click="detailModal = false" class="btn">Tutup</button>
                    </div>
                </div>
            </div>
        </div>
    </Teleport>
</template>

<style scoped>
.admin-theme {
    --bg: #0b1210;
    --surface: #111a16;
    --line: #1f2f28;
    --text: #ffffff;
    --text2: #9ca3af;
    --green: #1ea95b;
    --green2: #42e579;
    --greenSoft: rgba(66, 229, 121, 0.08);
    --muted: #4b6358;
    color: var(--text);
}

/* Stats */
.statsGrid {
    display: flex;
    gap: 12px;
    flex-wrap: wrap;
    margin-bottom: 24px;
}
.statCard {
    background: var(--surface);
    border: 1px solid var(--line);
    border-radius: 10px;
    padding: 12px 18px;
    min-width: 110px;
}
.statLabel { font-size: 10px; color: var(--muted); text-transform: uppercase; letter-spacing: 0.05em; margin-bottom: 4px; }
.statNum { font-size: 22px; font-weight: 800; color: var(--green2); }

/* Card / Form */
.adminForm {
    border: 1px solid var(--line);
    border-radius: 12px;
    padding: 24px;
    background: var(--surface);
    margin-bottom: 20px;
}
.adminForm h3 { margin: 0 0 6px; font-size: 15px; font-weight: 700; color: #fff; }
.adminHint { font-size: 13px; color: var(--muted); margin: 0 0 4px; line-height: 1.5; }

/* Upload area */
.admUpload {
    border: 1.5px dashed var(--line);
    border-radius: 12px;
    padding: 24px;
    text-align: center;
    cursor: pointer;
    transition: all 0.2s;
    background: rgba(0,0,0,0.3);
}
.admUpload:hover { border-color: var(--green2); }
.admUpload.drag { border-color: var(--green); background: var(--greenSoft); }
.admUpload .ic { font-size: 28px; margin-bottom: 8px; }
.admUpload .tx { font-size: 13px; color: var(--text2); }
.admUpload .tx b { color: var(--green2); }

/* Buttons */
.btn {
    background: #111a16;
    border: 1px solid var(--line);
    color: var(--text2);
    padding: 8px 14px;
    border-radius: 8px;
    font-size: 13px;
    cursor: pointer;
    transition: all 0.2s;
}
.btn:hover { border-color: var(--green2); color: #fff; }
.btn.primary { background: var(--green); color: #fff; border: none; font-weight: 700; }
.btn.primary:hover { filter: brightness(1.1); }
.btn:disabled { opacity: 0.4; cursor: not-allowed; }

/* Table */
.admTable {
    width: 100%;
    border-collapse: collapse;
    font-size: 13px;
}
.admTable thead tr {
    border-bottom: 1px solid var(--line);
    background: rgba(0,0,0,0.3);
}
.admTable th {
    padding: 10px 14px;
    text-align: left;
    font-size: 10px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.05em;
    color: var(--muted);
    white-space: nowrap;
}
.admTable td {
    padding: 10px 14px;
    border-bottom: 1px solid var(--line);
    color: var(--text2);
    vertical-align: middle;
}
.admTable tbody tr:last-child td { border-bottom: none; }
.admTable tbody tr:hover { background: rgba(66, 229, 121, 0.03); }

/* Badges */
.badge {
    background: rgba(66, 229, 121, 0.1);
    color: var(--green2);
    border: 1px solid rgba(66, 229, 121, 0.2);
    padding: 2px 7px;
    border-radius: 4px;
    font-size: 10px;
    font-weight: 700;
    white-space: nowrap;
}
.badge-sharia {
    background: rgba(251, 191, 36, 0.1);
    color: #fbbf24;
    border: 1px solid rgba(251, 191, 36, 0.2);
    padding: 2px 7px;
    border-radius: 4px;
    font-size: 10px;
    font-weight: 700;
}

/* Mini buttons */
.miniBtn {
    background: transparent;
    border: 1px solid var(--line);
    color: var(--text2);
    padding: 5px 10px;
    border-radius: 6px;
    font-size: 11px;
    cursor: pointer;
    transition: 0.2s;
    white-space: nowrap;
}
.miniBtn:hover { border-color: var(--green2); color: var(--green2); }
.miniBtn.danger:hover { border-color: #ef4444; color: #ef4444; background: rgba(239,68,68,0.08); }

/* Pagination */
.pageBtn {
    background: transparent;
    border: 1px solid var(--line);
    color: var(--text2);
    padding: 4px 10px;
    border-radius: 6px;
    font-size: 12px;
    cursor: pointer;
    transition: 0.2s;
    min-width: 32px;
}
.pageBtn:hover { border-color: var(--green2); color: var(--green2); }
.pageBtn.active { background: var(--green); border-color: var(--green); color: #fff; font-weight: 700; }
.pageBtn:disabled { opacity: 0.3; cursor: not-allowed; }

/* Modal */
.modalOverlay {
    position: fixed;
    inset: 0;
    background: rgba(0,0,0,0.75);
    backdrop-filter: blur(4px);
    z-index: 50;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 20px;
}
.modalBox {
    background: #111a16;
    border: 1px solid var(--line);
    border-radius: 16px;
    width: 100%;
    max-width: 560px;
    max-height: 90vh;
    overflow-y: auto;
    box-shadow: 0 25px 50px rgba(0,0,0,0.5);
}
.modalHead {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 18px 24px;
    border-bottom: 1px solid var(--line);
}
.modalHead h3 { margin: 0; font-size: 15px; font-weight: 700; color: #fff; }
.modalClose { background: none; border: none; color: var(--muted); cursor: pointer; padding: 4px; border-radius: 6px; transition: 0.2s; }
.modalClose:hover { color: #fff; background: rgba(255,255,255,0.05); }
.modalBody { padding: 20px 24px; }

.formGroup { display: flex; flex-direction: column; gap: 6px; }
.formGroup label { font-size: 12px; color: var(--muted); font-weight: 600; text-transform: uppercase; letter-spacing: 0.04em; }
.formInput {
    background: #0b1210;
    border: 1px solid var(--line);
    border-radius: 8px;
    color: #fff;
    padding: 9px 12px;
    font-size: 13px;
    outline: none;
    transition: border-color 0.2s;
    width: 100%;
}
.formInput:focus { border-color: var(--green2); }
</style>
