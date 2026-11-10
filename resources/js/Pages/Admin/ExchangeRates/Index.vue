<script setup>
import { ref, computed } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { 
    Coins, 
    RefreshCw, 
    Plus, 
    Edit, 
    TrendingUp, 
    Calendar, 
    Info, 
    Check, 
    X,
    ExternalLink
} from 'lucide-vue-next';
import Swal from 'sweetalert2';

const props = defineProps({
    rates: {
        type: Array,
        default: () => []
    },
    liveRate: {
        type: Object,
        default: null
    }
});

const isSyncing = ref(false);
const searchQuery = ref('');

// Modals
const showEditModal = ref(false);
const showAddModal = ref(false);
const activeItem = ref(null);

const editForm = useForm({
    rate_closing: '',
    rate_avg: '',
    source: 'Manual (Admin)',
});

const addForm = useForm({
    year: new Date().getFullYear(),
    quarter: Math.ceil((new Date().getMonth() + 1) / 3),
    rate_closing: '',
    rate_avg: '',
    source: 'Manual (Admin)',
});

const filteredRates = computed(() => {
    if (!searchQuery.value) return props.rates;
    const q = searchQuery.value.toLowerCase();
    return props.rates.filter(r => 
        String(r.year).includes(q) ||
        `q${r.quarter}`.includes(q) ||
        (r.period_date && r.period_date.includes(q)) ||
        (r.source && r.source.toLowerCase().includes(q))
    );
});

function formatNumber(val) {
    if (val === null || val === undefined) return '—';
    return Number(val).toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function syncFromApi() {
    Swal.fire({
        title: 'Sinkronkan Kurs dari Frankfurter API?',
        text: 'Sistem akan mengambil kurs penutupan dan menghitung kurs rata-rata per kuartal langsung dari https://api.frankfurter.app/ (ECB).',
        icon: 'question',
        showCancelButton: true,
        confirmButtonColor: '#10b981',
        cancelButtonColor: '#64748b',
        confirmButtonText: 'Ya, Sinkronkan Sekarang',
        cancelButtonText: 'Batal'
    }).then((res) => {
        if (res.isConfirmed) {
            isSyncing.value = true;
            editForm.post(route('admin.exchange-rates.sync'), {
                preserveScroll: true,
                onSuccess: () => {
                    isSyncing.value = false;
                    Swal.fire({
                        title: 'Sinkronisasi Berhasil!',
                        text: 'Kurs penutupan dan rata-rata kuartal telah diperbarui.',
                        icon: 'success',
                        confirmButtonColor: '#10b981',
                    });
                },
                onError: () => {
                    isSyncing.value = false;
                    Swal.fire('Gagal!', 'Terjadi kendala saat menyinkronkan dari API Frankfurter.', 'error');
                }
            });
        }
    });
}

function openEdit(r) {
    activeItem.value = r;
    editForm.rate_closing = r.rate_closing;
    editForm.rate_avg = r.rate_avg;
    editForm.source = r.source || 'Manual (Admin)';
    showEditModal.value = true;
}

function submitEdit() {
    if (!activeItem.value) return;
    editForm.put(route('admin.exchange-rates.update', activeItem.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            showEditModal.value = false;
            Swal.fire({
                toast: true,
                position: 'top-end',
                icon: 'success',
                title: 'Kurs berhasil disimpan',
                showConfirmButton: false,
                timer: 2000
            });
        }
    });
}

function openAdd() {
    addForm.reset();
    addForm.year = new Date().getFullYear();
    addForm.quarter = Math.ceil((new Date().getMonth() + 1) / 3);
    addForm.source = 'Manual (Admin)';
    showAddModal.value = true;
}

function submitAdd() {
    addForm.post(route('admin.exchange-rates.store'), {
        preserveScroll: true,
        onSuccess: () => {
            showAddModal.value = false;
            Swal.fire({
                toast: true,
                position: 'top-end',
                icon: 'success',
                title: 'Kuartal kurs berhasil ditambahkan',
                showConfirmButton: false,
                timer: 2000
            });
        }
    });
}
</script>

<template>
    <AdminLayout>
        <Head title="Manajemen Kurs Valuta (USD/IDR)" />

        <div class="space-y-6">
            <!-- Header Title -->
            <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4 bg-[#121614] p-6 rounded-2xl border border-emerald-950/40 shadow-xl">
                <div>
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 rounded-xl bg-emerald-500/10 border border-emerald-500/20 flex items-center justify-center text-emerald-400">
                            <Coins class="w-5 h-5" />
                        </div>
                        <div>
                            <h1 class="text-xl font-bold text-white tracking-wide">Kurs Valuta (USD / IDR)</h1>
                            <p class="text-xs text-slate-400 mt-0.5">
                                Standar Akuntansi Laporan Keuangan: 
                                <span class="text-emerald-400 font-semibold">Kurs Penutupan</span> untuk Neraca, dan 
                                <span class="text-sky-400 font-semibold">Kurs Rata-Rata</span> untuk Laba Rugi & Arus Kas.
                            </p>
                        </div>
                    </div>
                </div>

                <div class="flex items-center gap-3 w-full sm:w-auto">
                    <button 
                        @click="syncFromApi" 
                        :disabled="isSyncing"
                        class="flex-1 sm:flex-initial inline-flex items-center justify-center gap-2 px-4 py-2.5 bg-emerald-600 hover:bg-emerald-500 disabled:opacity-50 text-white rounded-xl text-xs font-semibold shadow-lg shadow-emerald-900/30 transition-all cursor-pointer"
                    >
                        <RefreshCw class="w-4 h-4" :class="{ 'animate-spin': isSyncing }" />
                        <span>{{ isSyncing ? 'Menyinkronkan...' : 'Sync dari Frankfurter API' }}</span>
                    </button>

                    <button 
                        @click="openAdd"
                        class="flex-1 sm:flex-initial inline-flex items-center justify-center gap-2 px-4 py-2.5 bg-[#1a231f] hover:bg-[#22302a] text-slate-200 border border-emerald-900/40 rounded-xl text-xs font-semibold transition-all cursor-pointer"
                    >
                        <Plus class="w-4 h-4 text-emerald-400" />
                        <span>Tambah Kuartal</span>
                    </button>
                </div>
            </div>

            <!-- Live Ticker Info Card -->
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div class="bg-gradient-to-br from-[#121b16] to-[#0f1412] p-5 rounded-2xl border border-emerald-800/30 shadow-lg relative overflow-hidden">
                    <div class="flex justify-between items-start">
                        <div>
                            <span class="text-[11px] font-semibold text-emerald-400 tracking-wider uppercase">Live Rate Hari Ini</span>
                            <div class="text-2xl font-black text-white mt-1">
                                Rp {{ formatNumber(liveRate?.rate || 18077) }}
                            </div>
                            <div class="text-[11px] text-slate-400 mt-1 flex items-center gap-1.5">
                                <Calendar class="w-3.5 h-3.5 text-slate-500" />
                                <span>Per tanggal: {{ liveRate?.date || 'Hari ini' }}</span>
                            </div>
                        </div>
                        <div class="p-2.5 rounded-xl bg-emerald-500/10 border border-emerald-500/20 text-emerald-400">
                            <TrendingUp class="w-5 h-5" />
                        </div>
                    </div>
                    <div class="mt-3 pt-3 border-t border-emerald-900/30 flex items-center justify-between text-[11px]">
                        <span class="text-slate-400">Sumber: <b class="text-slate-200">{{ liveRate?.source || 'Frankfurter (ECB)' }}</b></span>
                        <a href="https://api.frankfurter.app/latest?from=USD&to=IDR" target="_blank" class="text-emerald-400 hover:underline inline-flex items-center gap-1">
                            Endpoint <ExternalLink class="w-3 h-3" />
                        </a>
                    </div>
                </div>

                <div class="bg-[#121614] p-5 rounded-2xl border border-emerald-950/40 shadow-lg">
                    <span class="text-[11px] font-semibold text-emerald-400 tracking-wider uppercase">Aturan Neraca (Balance Sheet)</span>
                    <div class="text-sm font-semibold text-white mt-1">
                        Kurs Penutupan (Closing Rate)
                    </div>
                    <p class="text-[11px] text-slate-400 mt-2 leading-relaxed">
                        Menggunakan kurs transaksi penutupan pada tanggal akhir kuartal (misal 30 September untuk Q3). Berlaku untuk Aset, Liabilitas, dan Ekuitas.
                    </p>
                </div>

                <div class="bg-[#121614] p-5 rounded-2xl border border-emerald-950/40 shadow-lg">
                    <span class="text-[11px] font-semibold text-sky-400 tracking-wider uppercase">Aturan Laba Rugi & Arus Kas</span>
                    <div class="text-sm font-semibold text-white mt-1">
                        Kurs Rata-Rata (Average Rate)
                    </div>
                    <p class="text-[11px] text-slate-400 mt-2 leading-relaxed">
                        Sesuai standar PSAK 10 / IAS 21, pos transaksi periode berjalan dijabarkan menggunakan kurs rata-rata tertimbang selama kuartal tersebut.
                    </p>
                </div>
            </div>

            <!-- Table Card -->
            <div class="bg-[#121614] rounded-2xl border border-emerald-950/40 shadow-xl overflow-hidden">
                <div class="p-5 border-b border-emerald-950/30 flex flex-col sm:flex-row justify-between items-start sm:items-center gap-3">
                    <div class="flex items-center gap-2">
                        <span class="text-sm font-bold text-white">Daftar Kurs Historis per Kuartal</span>
                        <span class="px-2 py-0.5 text-[10px] rounded-full bg-emerald-500/10 text-emerald-400 border border-emerald-500/20 font-semibold">
                            {{ filteredRates.length }} Kuartal
                        </span>
                    </div>

                    <div class="w-full sm:w-64">
                        <input 
                            v-model="searchQuery" 
                            type="text" 
                            placeholder="Cari tahun / kuartal..." 
                            class="w-full bg-[#181f1b] border border-emerald-900/30 text-xs rounded-xl px-3.5 py-2 text-slate-200 placeholder-slate-500 focus:outline-none focus:border-emerald-500/60 transition-colors"
                        />
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse text-xs">
                        <thead>
                            <tr class="bg-[#0e1210] border-b border-emerald-950/40 text-slate-400 uppercase text-[10px] font-semibold tracking-wider">
                                <th class="py-3.5 px-4">Kuartal / Tahun</th>
                                <th class="py-3.5 px-4">Tanggal Periode</th>
                                <th class="py-3.5 px-4">Kurs Penutupan (Neraca)</th>
                                <th class="py-3.5 px-4">Kurs Rata-Rata (Laba Rugi & CFO)</th>
                                <th class="py-3.5 px-4">Sumber Kurs</th>
                                <th class="py-3.5 px-4">Terakhir Diperbarui</th>
                                <th class="py-3.5 px-4 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-emerald-950/20 text-slate-200">
                            <tr v-if="filteredRates.length === 0">
                                <td colspan="7" class="text-center py-8 text-slate-500">
                                    Belum ada data kurs tersimpan. Klik tombol <b>Sync dari Frankfurter API</b> untuk mengimpor kurs otomatis.
                                </td>
                            </tr>
                            <tr 
                                v-for="r in filteredRates" 
                                :key="r.id"
                                class="hover:bg-emerald-950/10 transition-colors group"
                            >
                                <td class="py-3.5 px-4 font-semibold text-white">
                                    <span class="px-2.5 py-1 rounded-lg bg-emerald-500/10 text-emerald-400 border border-emerald-500/20 font-mono text-[11px]">
                                        {{ r.year }} Q{{ r.quarter }}
                                    </span>
                                </td>
                                <td class="py-3.5 px-4 text-slate-400 font-mono">
                                    {{ r.period_date }}
                                </td>
                                <td class="py-3.5 px-4">
                                    <div class="font-mono font-bold text-emerald-300">
                                        Rp {{ formatNumber(r.rate_closing) }}
                                    </div>
                                    <span class="text-[10px] text-emerald-500/70">Closing Rate</span>
                                </td>
                                <td class="py-3.5 px-4">
                                    <div class="font-mono font-bold text-sky-300">
                                        Rp {{ formatNumber(r.rate_avg) }}
                                    </div>
                                    <span class="text-[10px] text-sky-500/70">Average Rate</span>
                                </td>
                                <td class="py-3.5 px-4">
                                    <span class="px-2 py-0.5 rounded text-[10px] bg-slate-800/60 text-slate-300 border border-slate-700/50">
                                        {{ r.source }}
                                    </span>
                                </td>
                                <td class="py-3.5 px-4 text-slate-400 text-[11px]">
                                    {{ r.updated_at || '—' }}
                                </td>
                                <td class="py-3.5 px-4 text-right">
                                    <button 
                                        @click="openEdit(r)"
                                        class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-[#1b2520] hover:bg-emerald-600 hover:text-white text-emerald-400 rounded-lg text-xs font-semibold border border-emerald-900/40 transition-colors cursor-pointer"
                                    >
                                        <Edit class="w-3.5 h-3.5" />
                                        <span>Edit</span>
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Modal Edit Kurs -->
        <div v-if="showEditModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/70 backdrop-blur-xs">
            <div class="bg-[#121614] border border-emerald-800/40 rounded-2xl w-full max-w-md p-6 shadow-2xl text-slate-100">
                <div class="flex justify-between items-center pb-4 border-b border-emerald-950/40">
                    <h3 class="text-base font-bold text-white flex items-center gap-2">
                        <Edit class="w-4 h-4 text-emerald-400" />
                        <span>Edit Kurs {{ activeItem?.year }} Q{{ activeItem?.quarter }}</span>
                    </h3>
                    <button @click="showEditModal = false" class="text-slate-400 hover:text-white p-1">
                        <X class="w-5 h-5" />
                    </button>
                </div>

                <form @submit.prevent="submitEdit" class="space-y-4 mt-5">
                    <div>
                        <label class="block text-xs font-semibold text-emerald-400 uppercase tracking-wider mb-1.5">
                            Kurs Penutupan / Closing (Neraca)
                        </label>
                        <div class="relative">
                            <span class="absolute inset-y-0 left-0 pl-3 flex items-center text-slate-400 text-xs">Rp</span>
                            <input 
                                v-model="editForm.rate_closing" 
                                type="number" 
                                step="0.01" 
                                required 
                                class="w-full bg-[#18211d] border border-emerald-900/40 rounded-xl pl-9 pr-3 py-2.5 text-sm text-white font-mono focus:outline-none focus:border-emerald-500"
                            />
                        </div>
                        <span class="text-[10px] text-slate-500 mt-1 block">Digunakan mengonversi Aset, Liabilitas, dan Ekuitas.</span>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-sky-400 uppercase tracking-wider mb-1.5">
                            Kurs Rata-Rata / Average (Laba Rugi & CFO)
                        </label>
                        <div class="relative">
                            <span class="absolute inset-y-0 left-0 pl-3 flex items-center text-slate-400 text-xs">Rp</span>
                            <input 
                                v-model="editForm.rate_avg" 
                                type="number" 
                                step="0.01" 
                                required 
                                class="w-full bg-[#18211d] border border-emerald-900/40 rounded-xl pl-9 pr-3 py-2.5 text-sm text-white font-mono focus:outline-none focus:border-emerald-500"
                            />
                        </div>
                        <span class="text-[10px] text-slate-500 mt-1 block">Digunakan mengonversi Pendapatan, Laba Bersih, Beban, dan Arus Kas.</span>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-300 uppercase tracking-wider mb-1.5">
                            Label Sumber / Keterangan
                        </label>
                        <input 
                            v-model="editForm.source" 
                            type="text" 
                            required 
                            class="w-full bg-[#18211d] border border-emerald-900/40 rounded-xl px-3 py-2 text-xs text-white focus:outline-none focus:border-emerald-500"
                        />
                    </div>

                    <div class="flex justify-end gap-3 pt-4 border-t border-emerald-950/40">
                        <button 
                            type="button" 
                            @click="showEditModal = false" 
                            class="px-4 py-2 rounded-xl bg-slate-800 hover:bg-slate-700 text-xs font-semibold text-slate-300 transition-colors"
                        >
                            Batal
                        </button>
                        <button 
                            type="submit" 
                            :disabled="editForm.processing"
                            class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-xs font-semibold text-white shadow-lg shadow-emerald-900/30 transition-colors"
                        >
                            {{ editForm.processing ? 'Menyimpan...' : 'Simpan Perubahan' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Modal Tambah Kuartal Manual -->
        <div v-if="showAddModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/70 backdrop-blur-xs">
            <div class="bg-[#121614] border border-emerald-800/40 rounded-2xl w-full max-w-md p-6 shadow-2xl text-slate-100">
                <div class="flex justify-between items-center pb-4 border-b border-emerald-950/40">
                    <h3 class="text-base font-bold text-white flex items-center gap-2">
                        <Plus class="w-4 h-4 text-emerald-400" />
                        <span>Tambah Kuartal Kurs Manual</span>
                    </h3>
                    <button @click="showAddModal = false" class="text-slate-400 hover:text-white p-1">
                        <X class="w-5 h-5" />
                    </button>
                </div>

                <form @submit.prevent="submitAdd" class="space-y-4 mt-5">
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-semibold text-slate-300 mb-1">Tahun</label>
                            <input 
                                v-model="addForm.year" 
                                type="number" 
                                min="2000" 
                                max="2099" 
                                required 
                                class="w-full bg-[#18211d] border border-emerald-900/40 rounded-xl px-3 py-2 text-xs text-white font-mono focus:outline-none focus:border-emerald-500"
                            />
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-300 mb-1">Kuartal</label>
                            <select 
                                v-model="addForm.quarter" 
                                required 
                                class="w-full bg-[#18211d] border border-emerald-900/40 rounded-xl px-3 py-2 text-xs text-white font-mono focus:outline-none focus:border-emerald-500"
                            >
                                <option :value="1">Q1 (Jan - Mar)</option>
                                <option :value="2">Q2 (Apr - Jun)</option>
                                <option :value="3">Q3 (Jul - Sep)</option>
                                <option :value="4">Q4 (Okt - Des / FY)</option>
                            </select>
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-emerald-400 uppercase tracking-wider mb-1.5">
                            Kurs Penutupan (Neraca)
                        </label>
                        <div class="relative">
                            <span class="absolute inset-y-0 left-0 pl-3 flex items-center text-slate-400 text-xs">Rp</span>
                            <input 
                                v-model="addForm.rate_closing" 
                                type="number" 
                                step="0.01" 
                                placeholder="17891.00" 
                                required 
                                class="w-full bg-[#18211d] border border-emerald-900/40 rounded-xl pl-9 pr-3 py-2.5 text-sm text-white font-mono focus:outline-none focus:border-emerald-500"
                            />
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-sky-400 uppercase tracking-wider mb-1.5">
                            Kurs Rata-Rata (Laba Rugi & CFO)
                        </label>
                        <div class="relative">
                            <span class="absolute inset-y-0 left-0 pl-3 flex items-center text-slate-400 text-xs">Rp</span>
                            <input 
                                v-model="addForm.rate_avg" 
                                type="number" 
                                step="0.01" 
                                placeholder="17856.00" 
                                required 
                                class="w-full bg-[#18211d] border border-emerald-900/40 rounded-xl pl-9 pr-3 py-2.5 text-sm text-white font-mono focus:outline-none focus:border-emerald-500"
                            />
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-300 uppercase tracking-wider mb-1.5">
                            Label Sumber / Keterangan
                        </label>
                        <input 
                            v-model="addForm.source" 
                            type="text" 
                            required 
                            class="w-full bg-[#18211d] border border-emerald-900/40 rounded-xl px-3 py-2 text-xs text-white focus:outline-none focus:border-emerald-500"
                        />
                    </div>

                    <div class="flex justify-end gap-3 pt-4 border-t border-emerald-950/40">
                        <button 
                            type="button" 
                            @click="showAddModal = false" 
                            class="px-4 py-2 rounded-xl bg-slate-800 hover:bg-slate-700 text-xs font-semibold text-slate-300 transition-colors"
                        >
                            Batal
                        </button>
                        <button 
                            type="submit" 
                            :disabled="addForm.processing"
                            class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-xs font-semibold text-white shadow-lg shadow-emerald-900/30 transition-colors"
                        >
                            {{ addForm.processing ? 'Menyimpan...' : 'Tambahkan Kurs' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </AdminLayout>
</template>

