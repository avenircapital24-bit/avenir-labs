<script setup>
import { ref, watch, computed } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { 
    Download, 
    Search, 
    Filter, 
    RotateCcw, 
    TrendingUp, 
    AlertTriangle, 
    CheckCircle2, 
    Clock, 
    ArrowUpRight,
    ArrowDownRight,
    Calendar,
    ChevronLeft,
    ChevronRight,
    Target,
    ShieldAlert
} from 'lucide-vue-next';

const props = defineProps({
    trades: {
        type: Array,
        default: () => []
    },
    metrics: {
        type: Object,
        default: () => ({})
    },
    pagination: {
        type: Object,
        default: () => ({})
    },
    filters: {
        type: Object,
        default: () => ({})
    }
});

const failedLogos = ref({});
const onLogoError = (sym) => {
    if (sym) failedLogos.value[sym] = true;
};
const getLogoUrl = (sym) => sym ? `https://assets.stockbit.com/logos/companies/${sym.toUpperCase()}.png` : '';

// Local filter state
const currentPreset = ref(props.filters.preset || 'utama');
const currentStatus = ref(props.filters.status || 'all');
const currentSearch = ref(props.filters.search || '');
const currentDateFrom = ref(props.filters.date_from || '');
const currentDateTo = ref(props.filters.date_to || '');

// Apply filters
const applyFilters = (newPage = 1) => {
    router.get(route('admin.watchlist-recap.index'), {
        preset: currentPreset.value,
        status: currentStatus.value,
        search: currentSearch.value,
        date_from: currentDateFrom.value,
        date_to: currentDateTo.value,
        page: newPage
    }, {
        preserveState: true,
        preserveScroll: true
    });
};

const setPreset = (preset) => {
    currentPreset.value = preset;
    applyFilters(1);
};

const resetFilters = () => {
    currentPreset.value = 'utama';
    currentStatus.value = 'all';
    currentSearch.value = '';
    currentDateFrom.value = '';
    currentDateTo.value = '';
    applyFilters(1);
};

const exportCsv = () => {
    const params = new URLSearchParams({
        preset: currentPreset.value,
        status: currentStatus.value,
        search: currentSearch.value,
        date_from: currentDateFrom.value,
        date_to: currentDateTo.value,
    });
    window.location.href = route('admin.watchlist-recap.export') + '?' + params.toString();
};

const formatRp = (val) => {
    if (val == null || isNaN(val)) return '—';
    return 'Rp' + Math.round(val).toLocaleString('id-ID');
};

const formatPct = (val) => {
    if (val == null || isNaN(val)) return '—';
    const sign = val > 0 ? '+' : '';
    return sign + Number(val).toFixed(2).replace('.', ',') + '%';
};

const formatDate = (d) => {
    if (!d) return '—';
    const parts = d.split('-');
    if (parts.length !== 3) return d;
    const months = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Ags', 'Sep', 'Okt', 'Nov', 'Des'];
    return `${parseInt(parts[2], 10)} ${months[parseInt(parts[1], 10) - 1]} ${parts[0]}`;
};

const statusBadgeClass = (status) => {
    switch (status) {
        case 'TP 2':
            return 'bg-emerald-500/20 text-emerald-400 border-emerald-500/30';
        case 'TP 1':
            return 'bg-emerald-950/60 text-emerald-300 border-emerald-800/40';
        case 'Stop Loss':
            return 'bg-rose-950/60 text-rose-400 border-rose-800/40';
        case 'Time-Out':
            return 'bg-amber-950/60 text-amber-300 border-amber-800/40';
        case 'Active':
            return 'bg-cyan-950/60 text-cyan-300 border-cyan-800/40 animate-pulse';
        default:
            return 'bg-zinc-800 text-zinc-300 border-zinc-700';
    }
};
</script>

<template>
    <AdminLayout>
        <Head title="Rekapitulasi Sinyal Konsensus Trading - Admin" />

        <div class="space-y-6">
            <!-- Header Section -->
            <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4 bg-[#111413] border border-[#232925] p-6 rounded-2xl">
                <div>
                    <div class="flex items-center gap-2 text-emerald-400 text-xs font-semibold uppercase tracking-wider mb-1">
                        <TrendingUp class="w-4 h-4" />
                        Watchlist Intelligence
                    </div>
                    <h1 class="text-2xl font-bold text-white tracking-tight">Rekap Sinyal Konsensus Trading</h1>
                    <p class="text-sm text-zinc-400 mt-1">
                        Pencatatan riwayat eksekusi sinyal konsensus otomatis, verifikasi target (TP1/TP2), batas risiko (SL), dan kinerja historis 92+ hari bursa.
                    </p>
                </div>
                <div class="flex items-center gap-3">
                    <button 
                        @click="exportCsv"
                        class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-emerald-500 text-zinc-950 font-semibold text-sm hover:bg-emerald-400 transition shadow-lg shadow-emerald-500/10 cursor-pointer"
                    >
                        <Download class="w-4 h-4" />
                        Export Excel / CSV
                    </button>
                </div>
            </div>

            <!-- Summary Metric Cards -->
            <div class="grid grid-cols-2 lg:grid-cols-5 gap-4">
                <div class="bg-[#121614] border border-[#232925] p-5 rounded-2xl relative overflow-hidden">
                    <div class="text-xs font-medium text-zinc-400 uppercase tracking-wider">Total Sinyal</div>
                    <div class="text-2xl font-bold text-white mt-1">{{ metrics.total || 0 }}</div>
                    <div class="text-[11px] text-zinc-500 mt-1">Hasil filter aktif</div>
                </div>

                <div class="bg-[#121614] border border-[#232925] p-5 rounded-2xl relative overflow-hidden">
                    <div class="text-xs font-medium text-zinc-400 uppercase tracking-wider">Win Rate</div>
                    <div class="text-2xl font-bold text-emerald-400 mt-1">{{ metrics.win_rate || 0 }}%</div>
                    <div class="text-[11px] text-zinc-500 mt-1">{{ metrics.wins || 0 }} menang · {{ metrics.losses || 0 }} kalah</div>
                </div>

                <div class="bg-[#121614] border border-[#232925] p-5 rounded-2xl relative overflow-hidden">
                    <div class="text-xs font-medium text-zinc-400 uppercase tracking-wider">Rata-rata Return</div>
                    <div :class="['text-2xl font-bold mt-1', (metrics.avg_return || 0) >= 0 ? 'text-emerald-400' : 'text-rose-400']">
                        {{ formatPct(metrics.avg_return) }}
                    </div>
                    <div class="text-[11px] text-zinc-500 mt-1">Per trade (tahan 2-3 sesi)</div>
                </div>

                <div class="bg-[#121614] border border-[#232925] p-5 rounded-2xl relative overflow-hidden">
                    <div class="text-xs font-medium text-zinc-400 uppercase tracking-wider">Target TP Tercapai</div>
                    <div class="text-2xl font-bold text-emerald-400 mt-1">{{ (metrics.tp1 || 0) + (metrics.tp2 || 0) }}</div>
                    <div class="text-[11px] text-zinc-500 mt-1">TP1: {{ metrics.tp1 || 0 }} · TP2: {{ metrics.tp2 || 0 }}</div>
                </div>

                <div class="bg-[#121614] border border-[#232925] p-5 rounded-2xl relative overflow-hidden">
                    <div class="text-xs font-medium text-zinc-400 uppercase tracking-wider">Stop Loss / Timeout</div>
                    <div class="text-2xl font-bold text-rose-400 mt-1">{{ metrics.sl || 0 }} <span class="text-sm font-normal text-zinc-400">/ {{ metrics.timeout || 0 }}</span></div>
                    <div class="text-[11px] text-zinc-500 mt-1">SL: {{ metrics.sl || 0 }} · Timeout: {{ metrics.timeout || 0 }}</div>
                </div>
            </div>

            <!-- Filter Controls -->
            <div class="bg-[#111413] border border-[#232925] p-5 rounded-2xl space-y-4">
                <!-- Preset Switcher -->
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-[#232925] pb-4">
                    <div class="flex items-center gap-2">
                        <span class="text-xs font-semibold text-zinc-400 uppercase mr-2">Preset Pilihan:</span>
                        <button
                            type="button"
                            @click="setPreset('utama')"
                            :class="[
                                'px-3.5 py-1.5 rounded-lg text-xs font-medium transition cursor-pointer',
                                currentPreset === 'utama'
                                    ? 'bg-emerald-500/20 text-emerald-300 border border-emerald-500/40 shadow-sm'
                                    : 'bg-[#181c1a] text-zinc-400 border border-transparent hover:text-white'
                            ]"
                        >
                            Kelompok Utama (Poin ≥ 4, Peringatan ≤ 2)
                        </button>
                        <button
                            type="button"
                            @click="setPreset('kedua')"
                            :class="[
                                'px-3.5 py-1.5 rounded-lg text-xs font-medium transition cursor-pointer',
                                currentPreset === 'kedua'
                                    ? 'bg-emerald-500/20 text-emerald-300 border border-emerald-500/40 shadow-sm'
                                    : 'bg-[#181c1a] text-zinc-400 border border-transparent hover:text-white'
                            ]"
                        >
                            Kelompok Kedua (Poin +3)
                        </button>
                        <button
                            type="button"
                            @click="setPreset('all')"
                            :class="[
                                'px-3.5 py-1.5 rounded-lg text-xs font-medium transition cursor-pointer',
                                currentPreset === 'all'
                                    ? 'bg-emerald-500/20 text-emerald-300 border border-emerald-500/40 shadow-sm'
                                    : 'bg-[#181c1a] text-zinc-400 border border-transparent hover:text-white'
                            ]"
                        >
                            Semua Konsensus (Skor ≥ 3)
                        </button>
                    </div>

                    <div class="text-xs text-zinc-500">
                        Menampilkan {{ trades.length }} dari total {{ pagination.total || 0 }} entri
                    </div>
                </div>

                <!-- Input Controls -->
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
                    <!-- Search Ticker -->
                    <div class="relative">
                        <Search class="w-4 h-4 text-zinc-500 absolute left-3 top-1/2 -translate-y-1/2" />
                        <input
                            v-model="currentSearch"
                            @keyup.enter="applyFilters(1)"
                            type="text"
                            placeholder="Cari Ticker / Nama..."
                            class="w-full bg-[#181c1a] border border-[#2a322d] rounded-xl pl-9 pr-3 py-2 text-xs text-white placeholder-zinc-500 focus:outline-none focus:border-emerald-500/50"
                        />
                    </div>

                    <!-- Filter Status -->
                    <div>
                        <select
                            v-model="currentStatus"
                            @change="applyFilters(1)"
                            class="w-full bg-[#181c1a] border border-[#2a322d] rounded-xl px-3 py-2 text-xs text-zinc-300 focus:outline-none focus:border-emerald-500/50"
                        >
                            <option value="all">Semua Status Eksekusi</option>
                            <option value="TP 1">TP 1 (Target 1)</option>
                            <option value="TP 2">TP 2 (Target 2)</option>
                            <option value="Stop Loss">Stop Loss</option>
                            <option value="Time-Out">Time-Out (Sesi ke-3)</option>
                            <option value="Active">Active (Sedang Berjalan)</option>
                        </select>
                    </div>

                    <!-- Date From -->
                    <div class="relative">
                        <input
                            v-model="currentDateFrom"
                            @change="applyFilters(1)"
                            type="date"
                            class="w-full bg-[#181c1a] border border-[#2a322d] rounded-xl px-3 py-2 text-xs text-zinc-300 focus:outline-none focus:border-emerald-500/50"
                        />
                    </div>

                    <!-- Date To -->
                    <div class="relative">
                        <input
                            v-model="currentDateTo"
                            @change="applyFilters(1)"
                            type="date"
                            class="w-full bg-[#181c1a] border border-[#2a322d] rounded-xl px-3 py-2 text-xs text-zinc-300 focus:outline-none focus:border-emerald-500/50"
                        />
                    </div>

                    <!-- Action Buttons -->
                    <div class="flex items-center gap-2">
                        <button
                            type="button"
                            @click="applyFilters(1)"
                            class="flex-1 bg-emerald-500/20 text-emerald-300 border border-emerald-500/30 rounded-xl py-2 text-xs font-semibold hover:bg-emerald-500/30 transition cursor-pointer"
                        >
                            Terapkan
                        </button>
                        <button
                            type="button"
                            @click="resetFilters"
                            title="Reset Filter"
                            class="p-2 bg-[#181c1a] border border-[#2a322d] rounded-xl text-zinc-400 hover:text-white transition cursor-pointer"
                        >
                            <RotateCcw class="w-4 h-4" />
                        </button>
                    </div>
                </div>
            </div>

            <!-- Main Data Table -->
            <div class="bg-[#111413] border border-[#232925] rounded-2xl overflow-hidden shadow-xl">
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse text-xs">
                        <thead>
                            <tr class="bg-[#141816] border-b border-[#232925] text-zinc-400 uppercase tracking-wider text-[11px]">
                                <th class="py-3.5 px-4 font-semibold">Tgl Sinyal</th>
                                <th class="py-3.5 px-4 font-semibold">Ticker / Emiten</th>
                                <th class="py-3.5 px-4 font-semibold text-center">Skor (Net)</th>
                                <th class="py-3.5 px-4 font-semibold text-right">Entry (Rp)</th>
                                <th class="py-3.5 px-4 font-semibold text-right">Target 1</th>
                                <th class="py-3.5 px-4 font-semibold text-right">Target 2</th>
                                <th class="py-3.5 px-4 font-semibold text-right">Stop Loss</th>
                                <th class="py-3.5 px-4 font-semibold text-center">Status</th>
                                <th class="py-3.5 px-4 font-semibold text-right">Exit / Tgl</th>
                                <th class="py-3.5 px-4 font-semibold text-right">Return (%)</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#1d2320]">
                            <tr 
                                v-for="t in trades" 
                                :key="t.symbol + '-' + t.signal_date"
                                class="hover:bg-[#151a17] transition"
                            >
                                <!-- Tanggal Sinyal -->
                                <td class="py-3.5 px-4 text-zinc-400 font-mono">
                                    {{ formatDate(t.signal_date) }}
                                </td>

                                <!-- Ticker & Nama -->
                                <td class="py-3.5 px-4">
                                    <div class="flex items-center gap-2.5">
                                        <img 
                                            v-if="!failedLogos[t.symbol]"
                                            :src="getLogoUrl(t.symbol)" 
                                            :alt="t.symbol" 
                                            class="w-6 h-6 rounded object-contain bg-white/5 shrink-0" 
                                            @error="onLogoError(t.symbol)"
                                        />
                                        <div v-else class="w-6 h-6 rounded bg-emerald-500/20 text-emerald-400 font-bold text-[10px] flex items-center justify-center shrink-0 uppercase">
                                            {{ (t.symbol || '').slice(0, 2) }}
                                        </div>
                                        <div>
                                            <div class="font-bold text-white text-sm tracking-wide">{{ t.symbol }}</div>
                                            <div class="text-[11px] text-zinc-400 max-w-[170px] truncate" :title="t.name">{{ t.name }}</div>
                                        </div>
                                    </div>
                                </td>

                                <!-- Skor & Peringatan -->
                                <td class="py-3.5 px-4 text-center">
                                    <div class="inline-flex items-center gap-1.5">
                                        <span class="px-2 py-0.5 rounded font-bold text-xs bg-emerald-500/20 text-emerald-400 border border-emerald-500/30">
                                            +{{ t.score }}
                                        </span>
                                        <span 
                                            v-if="t.warn_count > 0"
                                            class="px-1.5 py-0.5 rounded text-[10px] bg-rose-500/20 text-rose-300 border border-rose-500/30"
                                            :title="t.warn_count + ' Peringatan'"
                                        >
                                            {{ t.warn_count }} ⚠
                                        </span>
                                    </div>
                                </td>

                                <!-- Entry -->
                                <td class="py-3.5 px-4 text-right font-mono text-zinc-200">
                                    <div>{{ formatRp(t.entry_price) }}</div>
                                    <div class="text-[10px] text-zinc-500" v-if="t.entry_date">{{ formatDate(t.entry_date) }}</div>
                                </td>

                                <!-- Target 1 -->
                                <td class="py-3.5 px-4 text-right font-mono text-emerald-400/90">
                                    <div>{{ formatRp(t.tp1) }}</div>
                                    <div class="text-[10px] text-emerald-500/70" v-if="t.entry_price && t.tp1">
                                        +{{ (((t.tp1 / t.entry_price) - 1) * 100).toFixed(1) }}%
                                    </div>
                                </td>

                                <!-- Target 2 -->
                                <td class="py-3.5 px-4 text-right font-mono text-emerald-300">
                                    <div>{{ formatRp(t.tp2) }}</div>
                                    <div class="text-[10px] text-emerald-400/70" v-if="t.entry_price && t.tp2">
                                        +{{ (((t.tp2 / t.entry_price) - 1) * 100).toFixed(1) }}%
                                    </div>
                                </td>

                                <!-- Stop Loss -->
                                <td class="py-3.5 px-4 text-right font-mono text-rose-400">
                                    <div>{{ formatRp(t.stop_loss) }}</div>
                                    <div class="text-[10px] text-rose-500/70" v-if="t.entry_price && t.stop_loss">
                                        -{{ Math.abs(((t.stop_loss / t.entry_price) - 1) * 100).toFixed(1) }}%
                                    </div>
                                </td>

                                <!-- Status Badge -->
                                <td class="py-3.5 px-4 text-center">
                                    <span :class="['px-2.5 py-1 rounded-full text-[11px] font-semibold border inline-block whitespace-nowrap', statusBadgeClass(t.status)]">
                                        {{ t.status }}
                                    </span>
                                </td>

                                <!-- Exit & Date -->
                                <td class="py-3.5 px-4 text-right font-mono text-zinc-300">
                                    <div>{{ formatRp(t.exit_price) }}</div>
                                    <div class="text-[10px] text-zinc-500" v-if="t.exit_date">
                                        {{ formatDate(t.exit_date) }} · {{ t.hold_sesi }} sesi
                                    </div>
                                </td>

                                <!-- Return % -->
                                <td class="py-3.5 px-4 text-right font-mono font-bold text-sm">
                                    <span :class="(t.return_pct || 0) >= 0 ? 'text-emerald-400' : 'text-rose-400'">
                                        {{ formatPct(t.return_pct) }}
                                    </span>
                                </td>
                            </tr>

                            <!-- Empty State -->
                            <tr v-if="!trades.length">
                                <td colspan="10" class="py-12 text-center text-zinc-500">
                                    <AlertTriangle class="w-8 h-8 text-zinc-600 mx-auto mb-2" />
                                    <div>Tidak ada sinyal yang cocok dengan filter saat ini.</div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination Footer -->
                <div class="p-4 border-t border-[#232925] bg-[#141816] flex flex-col sm:flex-row items-center justify-between gap-3 text-xs text-zinc-400">
                    <div>
                        Menampilkan halaman <b>{{ pagination.current_page || 1 }}</b> dari <b>{{ pagination.total_pages || 1 }}</b> (Total: {{ pagination.total || 0 }} data)
                    </div>

                    <div class="flex items-center gap-1.5" v-if="(pagination.total_pages || 1) > 1">
                        <button
                            type="button"
                            :disabled="pagination.current_page <= 1"
                            @click="applyFilters(pagination.current_page - 1)"
                            class="px-2.5 py-1.5 rounded-lg bg-[#181c1a] border border-[#2a322d] disabled:opacity-30 disabled:cursor-not-allowed hover:bg-[#202623] transition cursor-pointer"
                        >
                            <ChevronLeft class="w-4 h-4" />
                        </button>
                        
                        <span class="px-3 py-1 font-mono text-zinc-300">
                            {{ pagination.current_page }} / {{ pagination.total_pages }}
                        </span>

                        <button
                            type="button"
                            :disabled="pagination.current_page >= pagination.total_pages"
                            @click="applyFilters(pagination.current_page + 1)"
                            class="px-2.5 py-1.5 rounded-lg bg-[#181c1a] border border-[#2a322d] disabled:opacity-30 disabled:cursor-not-allowed hover:bg-[#202623] transition cursor-pointer"
                        >
                            <ChevronRight class="w-4 h-4" />
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </AdminLayout>
</template>
