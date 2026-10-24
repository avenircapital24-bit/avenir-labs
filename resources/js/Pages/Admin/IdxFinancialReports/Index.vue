<script setup>
import { ref, computed, watchEffect } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import {
  FileSpreadsheet,
  RefreshCw,
  Search,
  CheckCircle2,
  Clock,
  ExternalLink,
  Download,
  Building2,
  CheckCheck,
  AlertCircle,
  Calendar,
  Sparkles,
  CheckSquare,
  X,
  Copy,
  Check,
  SlidersHorizontal,
  Filter,
  Send,
} from 'lucide-vue-next';
import Swal from 'sweetalert2';

const props = defineProps({
  reports: Object,
  filters: Object,
  availableYears: Array,
  availablePeriods: Array,
  stats: Object,
});

watchEffect(() => {
  if (props.reports?.data && props.reports.data.length > 0) {
    console.log('--- [IDX Financial Reports] Period & Year Logs ---');
    props.reports.data.forEach((item, index) => {
      console.log(`[Item #${index + 1}] Ticker: ${item.ticker} | Period: "${item.period}" | Year: "${item.year}"`, {
        id: item.id,
        ticker: item.ticker,
        period: item.period,
        year: item.year,
        raw_report: item
      });
    });
  }
});

const isChecking = ref(false);
const isMarkingBatch = ref(false);
const isTestingTelegram = ref(false);
const copiedTicker = ref(null);

const search = ref(props.filters.search || '');
const selectedYear = ref(props.filters.year || '');
const selectedPeriod = ref(props.filters.period || '');
const selectedStatus = ref(props.filters.status || 'all');

const copyTicker = (ticker) => {
  if (!ticker) return;
  navigator.clipboard.writeText(ticker);
  copiedTicker.value = ticker;
  setTimeout(() => {
    if (copiedTicker.value === ticker) {
      copiedTicker.value = null;
    }
  }, 2000);
};

const filterByTicker = (ticker) => {
  search.value = ticker;
  applyFilter();
};

// Multiple selection state
const selectedIds = ref([]);

const isAllSelected = computed(() => {
  if (!props.reports?.data || props.reports.data.length === 0) return false;
  return props.reports.data.every((r) => selectedIds.value.includes(r.id));
});

const isSomeSelected = computed(() => {
  if (!props.reports?.data || props.reports.data.length === 0) return false;
  const count = props.reports.data.filter((r) => selectedIds.value.includes(r.id)).length;
  return count > 0 && count < props.reports.data.length;
});

const toggleSelectAll = () => {
  if (isAllSelected.value) {
    // Deselect all items present in current page
    const currentPageIds = props.reports.data.map((r) => r.id);
    selectedIds.value = selectedIds.value.filter((id) => !currentPageIds.includes(id));
  } else {
    // Select all items in current page
    const newIds = new Set([...selectedIds.value, ...props.reports.data.map((r) => r.id)]);
    selectedIds.value = Array.from(newIds);
  }
};

const toggleSelect = (id) => {
  if (selectedIds.value.includes(id)) {
    selectedIds.value = selectedIds.value.filter((item) => item !== id);
  } else {
    selectedIds.value.push(id);
  }
};

const clearSelection = () => {
  selectedIds.value = [];
};

const applyFilter = () => {
  selectedIds.value = [];
  router.get(
    route('admin.idx-financial-reports.index'),
    {
      search: search.value || undefined,
      year: selectedYear.value || undefined,
      period: selectedPeriod.value || undefined,
      status: selectedStatus.value !== 'all' ? selectedStatus.value : undefined,
    },
    {
      preserveState: true,
      replace: true,
      preserveScroll: true,
    }
  );
};

const resetFilter = () => {
  search.value = '';
  selectedYear.value = '';
  selectedPeriod.value = '';
  selectedStatus.value = 'all';
  applyFilter();
};

const triggerFetch = (force = false) => {
  isChecking.value = true;
  router.post(
    route('admin.idx-financial-reports.fetch'),
    { force: force },
    {
      preserveScroll: true,
      onFinish: () => {
        isChecking.value = false;
      },
    }
  );
};

const markAsRead = (id) => {
  router.patch(
    route('admin.idx-financial-reports.mark-read', id),
    {},
    {
      preserveScroll: true,
      onSuccess: () => {
        selectedIds.value = selectedIds.value.filter((item) => item !== id);
      },
    }
  );
};

const markSelectedAsRead = () => {
  if (selectedIds.value.length === 0) return;

  Swal.fire({
    title: 'Tandai Laporan Terpilih?',
    text: `${selectedIds.value.length} laporan terpilih akan ditandai sebagai sudah dibaca.`,
    icon: 'question',
    showCancelButton: true,
    confirmButtonColor: '#10b981',
    cancelButtonColor: '#334155',
    confirmButtonText: 'Ya, Tandai Dibaca',
    cancelButtonText: 'Batal',
    background: '#121614',
    color: '#f1f5f9',
  }).then((result) => {
    if (result.isConfirmed) {
      isMarkingBatch.value = true;
      router.post(
        route('admin.idx-financial-reports.mark-selected-read'),
        { ids: selectedIds.value },
        {
          preserveScroll: true,
          onSuccess: () => {
            selectedIds.value = [];
          },
          onFinish: () => {
            isMarkingBatch.value = false;
          },
        }
      );
    }
  });
};

const markAllAsRead = () => {
  Swal.fire({
    title: 'Tandai Semua Sudah Dibaca?',
    text: 'Semua notifikasi laporan keuangan baru akan ditandai sebagai sudah dibaca.',
    icon: 'question',
    showCancelButton: true,
    confirmButtonColor: '#10b981',
    cancelButtonColor: '#334155',
    confirmButtonText: 'Ya, Tandai Semua',
    cancelButtonText: 'Batal',
    background: '#121614',
    color: '#f1f5f9',
  }).then((result) => {
    if (result.isConfirmed) {
      router.post(
        route('admin.idx-financial-reports.mark-all-read'),
        {},
        {
          preserveScroll: true,
          onSuccess: () => {
            selectedIds.value = [];
          },
        }
      );
    }
  });
};

const formatDate = (dateString) => {
  if (!dateString) return '-';
  const date = new Date(dateString);
  if (isNaN(date.getTime())) return dateString;
  return (
    new Intl.DateTimeFormat('id-ID', {
      day: 'numeric',
      month: 'short',
      year: 'numeric',
      hour: '2-digit',
      minute: '2-digit',
    }).format(date) + ' WIB'
  );
};

const testTelegram = () => {
  isTestingTelegram.value = true;
  router.post(
    route('admin.idx-financial-reports.test-telegram'),
    {},
    {
      preserveScroll: true,
      onFinish: () => {
        isTestingTelegram.value = false;
      },
    }
  );
};
</script>

<template>
  <Head title="Monitoring Lapkeu IDX - Admin Panel" />

  <AdminLayout>
    <div class="space-y-6 pb-12">
      <!-- Top Title & Quick Actions Banner -->
      <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between border-b border-emerald-950/30 pb-5">
        <div>
          <div class="flex items-center gap-2.5">
            <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-black tracking-wider uppercase bg-emerald-500/10 text-emerald-400 border border-emerald-500/20">
              <span class="h-1.5 w-1.5 rounded-full bg-emerald-400 animate-pulse"></span>
              Live Feed
            </span>
            <h1 class="text-2xl font-black tracking-tight text-white">Monitoring Laporan Keuangan IDX</h1>
          </div>
          <p class="mt-1 text-xs text-slate-400">
            Pemberitahuan otomatis saat emiten mengunggah laporan keuangan terbaru di website resmi Bursa Efek Indonesia.
          </p>
        </div>

        <div class="flex flex-wrap items-center gap-2.5">
          <button
            @click="testTelegram"
            :disabled="isTestingTelegram"
            type="button"
            class="inline-flex items-center gap-2 rounded-xl border border-sky-800/60 bg-sky-950/40 px-3.5 py-2.5 text-xs font-bold text-sky-300 transition-all hover:bg-sky-900/50 hover:text-white cursor-pointer active:scale-[0.98] disabled:opacity-50"
            title="Kirim Pesan Uji Coba ke Grup Telegram AVENIR MONITORING"
          >
            <Send :class="['h-4 w-4 text-sky-400', isTestingTelegram ? 'animate-bounce' : '']" />
            <span>{{ isTestingTelegram ? 'Mengirim...' : 'Test Telegram' }}</span>
          </button>

          <a
            href="https://idx.co.id/id/perusahaan-tercatat/laporan-keuangan-dan-tahunan/"
            target="_blank"
            rel="noopener noreferrer"
            class="inline-flex items-center gap-2 rounded-xl border border-slate-700 bg-slate-800/80 px-3.5 py-2.5 text-xs font-bold text-slate-200 transition-all hover:bg-slate-700 hover:text-white cursor-pointer active:scale-[0.98]"
            title="Buka Website Resmi Laporan Keuangan IDX"
          >
            <ExternalLink class="h-4 w-4 text-slate-400" />
            <span>Buka Web IDX</span>
          </a>

          <button
            v-if="stats.unread_count > 0"
            @click="markAllAsRead"
            type="button"
            class="inline-flex items-center gap-2 rounded-xl border border-slate-700 bg-slate-800/80 px-3.5 py-2.5 text-xs font-bold text-slate-200 transition-all hover:bg-slate-700 hover:text-white cursor-pointer active:scale-[0.98]"
          >
            <CheckCheck class="h-4 w-4 text-emerald-400" />
            Tandai Semua Dibaca
          </button>

          <button
            @click="triggerFetch(false)"
            :disabled="isChecking"
            type="button"
            class="inline-flex items-center gap-2 rounded-xl bg-gradient-to-r from-emerald-600 to-emerald-500 px-4 py-2.5 text-xs font-black text-white shadow-lg shadow-emerald-950/50 transition-all hover:from-emerald-500 hover:to-emerald-400 hover:shadow-emerald-900/60 disabled:opacity-50 cursor-pointer active:scale-[0.98]"
          >
            <RefreshCw :class="['h-4 w-4', isChecking ? 'animate-spin' : '']" />
            <span>{{ isChecking ? 'Sedang Memeriksa IDX...' : 'Cek Laporan Terbaru' }}</span>
          </button>
        </div>
      </div>

      <!-- Stat Cards -->
      <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <div class="rounded-2xl border border-emerald-950/30 bg-[#121614] p-5">
          <div class="flex items-center justify-between">
            <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Belum Dibaca (Baru)</span>
            <span class="flex h-7 w-7 items-center justify-center rounded-lg bg-amber-500/10 text-amber-400">
              <AlertCircle class="h-4 w-4" />
            </span>
          </div>
          <p class="mt-3 text-3xl font-black tabular-nums text-amber-400">{{ stats.unread_count || 0 }}</p>
          <p class="mt-1 text-[11px] text-slate-500">Laporan baru perlu ditinjau</p>
        </div>

        <div class="rounded-2xl border border-emerald-950/30 bg-[#121614] p-5">
          <div class="flex items-center justify-between">
            <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Total Terdeteksi</span>
            <span class="flex h-7 w-7 items-center justify-center rounded-lg bg-emerald-500/10 text-emerald-400">
              <Building2 class="h-4 w-4" />
            </span>
          </div>
          <p class="mt-3 text-3xl font-black tabular-nums text-white">{{ stats.total_reports || 0 }}</p>
          <p class="mt-1 text-[11px] text-slate-500">Total riwayat laporan tersimpan</p>
        </div>

        <div class="rounded-2xl border border-emerald-950/30 bg-[#121614] p-5">
          <div class="flex items-center justify-between">
            <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Pemeriksaan Terakhir</span>
            <span class="flex h-7 w-7 items-center justify-center rounded-lg bg-blue-500/10 text-blue-400">
              <Clock class="h-4 w-4" />
            </span>
          </div>
          <p class="mt-3 text-sm font-bold text-slate-200">
            {{ stats.last_checked_info?.last_checked_at || 'Belum pernah' }}
          </p>
          <p class="mt-1 text-[11px]" :class="stats.last_checked_info?.can_check_now ? 'text-emerald-400' : 'text-slate-500'">
            {{ stats.last_checked_info?.can_check_now ? '✓ Siap diperiksa kapan saja' : `Cooldown aktif (${Math.ceil(stats.last_checked_info.cooldown_seconds / 60)} mnt)` }}
          </p>
        </div>

        <div class="rounded-2xl border border-emerald-950/30 bg-[#121614] p-5">
          <div class="flex items-center justify-between">
            <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Jadwal Cron Otomatis</span>
            <span class="flex h-7 w-7 items-center justify-center rounded-lg bg-teal-500/10 text-teal-400">
              <Calendar class="h-4 w-4" />
            </span>
          </div>
          <p class="mt-3 text-sm font-bold text-slate-200">Setiap Hari Kerja 19:00 WIB</p>
          <p class="mt-1 text-[11px] text-slate-500">Maks. 1x hit/hari setelah bursa tutup</p>
        </div>
      </div>

      <!-- Search & Filters Strip -->
      <div class="rounded-2xl border border-emerald-950/30 bg-[#121614] p-4">
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-5">
          <div class="relative lg:col-span-2">
            <Search class="absolute left-3.5 top-1/2 -translate-y-1/2 h-4 w-4 text-slate-500" />
            <input
              v-model="search"
              @keyup.enter="applyFilter"
              type="text"
              placeholder="Cari kode ticker atau nama emiten..."
              class="h-10 w-full rounded-xl border border-slate-800 bg-[#090b0a] pl-10 pr-4 text-xs text-slate-200 placeholder-slate-500 transition-colors focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
            />
          </div>

          <div>
            <select
              v-model="selectedYear"
              @change="applyFilter"
              class="h-10 w-full rounded-xl border border-slate-800 bg-[#090b0a] px-3 text-xs font-semibold text-slate-200 transition-colors focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
            >
              <option value="">Semua Tahun</option>
              <option v-for="yr in availableYears" :key="yr" :value="yr">Tahun {{ yr }}</option>
            </select>
          </div>

          <div>
            <select
              v-model="selectedPeriod"
              @change="applyFilter"
              class="h-10 w-full rounded-xl border border-slate-800 bg-[#090b0a] px-3 text-xs font-semibold text-slate-200 transition-colors focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
            >
              <option value="">Semua Periode</option>
              <option v-for="p in availablePeriods" :key="p" :value="p">{{ p }}</option>
            </select>
          </div>

          <div>
            <select
              v-model="selectedStatus"
              @change="applyFilter"
              class="h-10 w-full rounded-xl border border-slate-800 bg-[#090b0a] px-3 text-xs font-semibold text-slate-200 transition-colors focus:border-emerald-500 focus:outline-none focus:ring-1 focus:ring-emerald-500"
            >
              <option value="all">Semua Status</option>
              <option value="unread">Hanya Belum Dibaca</option>
              <option value="read">Sudah Dibaca</option>
            </select>
          </div>
        </div>

        <div class="mt-3 flex items-center justify-between border-t border-emerald-950/20 pt-3 text-xs">
          <span class="text-slate-400 font-medium">
            Menampilkan <strong class="text-white">{{ reports.data.length }}</strong> dari <strong class="text-white">{{ reports.total }}</strong> laporan
          </span>
          <button
            v-if="search || selectedYear || selectedPeriod || selectedStatus !== 'all'"
            @click="resetFilter"
            type="button"
            class="text-xs font-semibold text-rose-400 hover:text-rose-300 transition-colors cursor-pointer"
          >
            Reset Filter
          </button>
        </div>
      </div>

      <!-- Multiple Selection Floating Toolbar -->
      <transition
        enter-active-class="transition duration-200 ease-out"
        enter-from-class="transform -translate-y-2 opacity-0"
        enter-to-class="transform translate-y-0 opacity-100"
        leave-active-class="transition duration-150 ease-in"
        leave-from-class="transform translate-y-0 opacity-100"
        leave-to-class="transform -translate-y-2 opacity-0"
      >
        <div
          v-if="selectedIds.length > 0"
          class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-emerald-500/30 bg-emerald-950/40 px-5 py-3 shadow-xl backdrop-blur-md"
        >
          <div class="flex items-center gap-3">
            <span class="flex h-7 w-7 items-center justify-center rounded-lg bg-emerald-500/20 text-emerald-400">
              <CheckSquare class="h-4 w-4" />
            </span>
            <div>
              <p class="text-xs font-bold text-slate-100">
                <span class="text-emerald-400 font-mono">{{ selectedIds.length }}</span> laporan dipilih
              </p>
              <p class="text-[10px] text-slate-400">Pilih aksi massal untuk laporan yang ditandai</p>
            </div>
          </div>

          <div class="flex items-center gap-2">
            <button
              @click="clearSelection"
              type="button"
              class="inline-flex items-center gap-1.5 rounded-xl border border-slate-700 bg-slate-800/80 px-3 py-1.5 text-xs font-semibold text-slate-300 hover:bg-slate-700 hover:text-white transition-all cursor-pointer"
            >
              <X class="h-3.5 w-3.5" />
              <span>Batal</span>
            </button>

            <button
              @click="markSelectedAsRead"
              :disabled="isMarkingBatch"
              type="button"
              class="inline-flex items-center gap-2 rounded-xl bg-emerald-600 px-4 py-1.5 text-xs font-bold text-white shadow-md shadow-emerald-950/40 transition hover:bg-emerald-500 cursor-pointer disabled:opacity-50"
            >
              <CheckCircle2 class="h-4 w-4" />
              <span>Tandai {{ selectedIds.length }} Terpilih Dibaca</span>
            </button>
          </div>
        </div>
      </transition>

      <!-- Financial Reports Table -->
      <div class="overflow-hidden rounded-2xl border border-emerald-950/30 bg-[#121614]">
        <div class="overflow-x-auto">
          <table class="w-full text-left text-xs text-slate-300">
            <thead class="border-b border-emerald-950/30 bg-[#0c0f0d] text-[10px] font-black uppercase tracking-wider text-slate-400">
              <tr>
                <th scope="col" class="py-3.5 px-4 w-10 text-center">
                  <input
                    type="checkbox"
                    :checked="isAllSelected"
                    :indeterminate.prop="isSomeSelected"
                    @change="toggleSelectAll"
                    class="h-4 w-4 rounded border-slate-700 bg-slate-900 text-emerald-500 focus:ring-emerald-500 focus:ring-offset-0 cursor-pointer"
                    title="Pilih / Batalkan Semua di Halaman Ini"
                  />
                </th>
                <th scope="col" class="py-3.5 px-4">Emiten</th>
                <th scope="col" class="py-3.5 px-4">Periode / Tahun</th>
                <th scope="col" class="py-3.5 px-4">Tanggal Rilis IDX</th>
                <th scope="col" class="py-3.5 px-4">File XLSX (Excel)</th>
                <th scope="col" class="py-3.5 px-4 text-right">Aksi</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-emerald-950/20">
              <tr
                v-for="item in reports.data"
                :key="item.id"
                :class="[
                  selectedIds.includes(item.id)
                    ? 'bg-emerald-900/25'
                    : !item.is_read
                    ? 'bg-emerald-950/15'
                    : 'hover:bg-slate-900/40',
                  'transition-colors'
                ]"
              >
                <!-- Row Checkbox for Multiple Selection -->
                <td class="py-4 px-4 text-center">
                  <input
                    type="checkbox"
                    :checked="selectedIds.includes(item.id)"
                    @change="toggleSelect(item.id)"
                    class="h-4 w-4 rounded border-slate-700 bg-slate-900 text-emerald-500 focus:ring-emerald-500 focus:ring-offset-0 cursor-pointer"
                  />
                </td>

            

                <!-- Emiten -->
                <td class="py-4 px-4">
                  <div class="flex items-start gap-3">
                    <div class="flex flex-col items-center gap-1 shrink-0">
                      <span class="inline-flex items-center justify-center font-mono text-xs font-black px-2.5 py-1 rounded bg-emerald-500/10 text-emerald-400 border border-emerald-500/25 shadow-sm">
                        {{ item.ticker }}
                      </span>
                      <!-- Quick action shortcuts -->
                      <div class="flex items-center gap-1 mt-0.5">
                        <button
                          type="button"
                          @click.stop="copyTicker(item.ticker)"
                          class="p-1 rounded text-slate-500 hover:text-emerald-400 hover:bg-slate-800 transition-colors cursor-pointer"
                          :title="copiedTicker === item.ticker ? 'Tersalin!' : 'Salin Kode Ticker'"
                        >
                          <Check v-if="copiedTicker === item.ticker" class="w-3 h-3 text-emerald-400" />
                          <Copy v-else class="w-3 h-3" />
                        </button>
                        <button
                          type="button"
                          @click.stop="filterByTicker(item.ticker)"
                          class="p-1 rounded text-slate-500 hover:text-emerald-400 hover:bg-slate-800 transition-colors cursor-pointer"
                          title="Filter Hanya Emiten Ini"
                        >
                          <Filter class="w-3 h-3" />
                        </button>
                      </div>
                    </div>
                    <div class="min-w-0 pt-0.5">
                      <div class="flex items-center gap-2">
                        <p class="font-bold text-slate-100 truncate max-w-xs sm:max-w-md">{{ item.emiten_name }}</p>
                        <span
                          v-if="!item.is_read"
                          class="inline-flex items-center px-1.5 py-0.5 rounded text-[9px] font-black uppercase tracking-wider bg-amber-500/15 text-amber-400 border border-amber-500/30 shrink-0"
                        >
                          Baru
                        </span>
                      </div>
                      <p v-if="item.report_title" class="text-[11px] text-slate-400 truncate max-w-xs sm:max-w-md mt-0.5">{{ item.report_title }}</p>
                    </div>
                  </div>
                </td>

                <!-- Period / Year -->
                <td class="py-4 px-4 whitespace-nowrap">
                  <span class="inline-flex items-center gap-1.5 rounded-md border border-slate-700 bg-slate-800/80 px-2.5 py-1 text-[11px] font-bold text-slate-200">
                    {{ item.period }} {{ item.year }}
                  </span>
                </td>

                <!-- Published At -->
                <td class="py-4 px-4 whitespace-nowrap text-slate-400 font-mono text-[11px]">
                  {{ formatDate(item.published_at) }}
                </td>

                <!-- XLSX File Download Action -->
                <td class="py-4 px-4 whitespace-nowrap">
                  <a
                    v-if="item.xlsx_file_url"
                    :href="item.xlsx_file_url"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="inline-flex items-center gap-1.5 rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-3 py-1.5 text-xs font-bold text-emerald-400 transition-all hover:bg-emerald-500 hover:text-white"
                    title="Download Full File XLSX Resmi dari IDX"
                  >
                    <FileSpreadsheet class="h-3.5 w-3.5" />
                    <span>Download Full XLSX</span>
                    <Download class="h-3 w-3 ml-0.5 opacity-70" />
                  </a>
                  <span v-else class="text-[11px] text-slate-600 font-mono">-</span>
                </td>

                <!-- Mark Read Action -->
                <td class="py-4 px-4 whitespace-nowrap text-right">
                  <button
                    v-if="!item.is_read"
                    @click="markAsRead(item.id)"
                    type="button"
                    class="inline-flex items-center gap-1 text-[11px] font-semibold text-emerald-400 hover:text-emerald-300 transition-colors cursor-pointer"
                    title="Tandai Sudah Dibaca"
                  >
                    <CheckCircle2 class="h-3.5 w-3.5" />
                    <span>Tandai Dibaca</span>
                  </button>
                  <span v-else class="text-[11px] text-slate-500 font-medium">Sudah Dibaca</span>
                </td>
              </tr>

              <!-- Empty State -->
              <tr v-if="reports.data.length === 0">
                <td colspan="7" class="py-12 text-center">
                  <div class="mx-auto max-w-sm">
                    <FileSpreadsheet class="mx-auto h-12 w-12 text-slate-600 mb-3" />
                    <h3 class="text-sm font-bold text-slate-200">Belum Ada Laporan Keuangan Ditemukan</h3>
                    <p class="mt-1 text-xs text-slate-500">
                      Klik tombol "Cek Laporan Terbaru" di atas untuk memeriksa dan mengambil rilis lapkeu terkini dari IDX.
                    </p>
                    <button
                      @click="triggerFetch(true)"
                      :disabled="isChecking"
                      type="button"
                      class="mt-4 inline-flex items-center gap-2 rounded-xl bg-emerald-600 px-4 py-2 text-xs font-bold text-white transition hover:bg-emerald-500 cursor-pointer"
                    >
                      <RefreshCw :class="['h-3.5 w-3.5', isChecking ? 'animate-spin' : '']" />
                      Tarik Data dari IDX Sekarang
                    </button>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <!-- Pagination -->
        <div v-if="reports.links && reports.links.length > 3" class="flex items-center justify-between border-t border-emerald-950/30 bg-[#0c0f0d] px-4 py-3">
          <span class="text-xs text-slate-400">
            Halaman <strong class="text-white">{{ reports.current_page }}</strong> dari <strong class="text-white">{{ reports.last_page }}</strong>
          </span>
          <div class="flex items-center gap-1">
            <Link
              v-for="(link, i) in reports.links"
              :key="i"
              :href="link.url || '#'"
              :class="[
                link.active ? 'bg-emerald-600 text-white font-bold' : 'text-slate-400 hover:bg-slate-800 hover:text-slate-200',
                !link.url ? 'opacity-30 pointer-events-none' : '',
                'px-3 py-1.5 text-xs rounded-lg transition-colors'
              ]"
              v-html="link.label"
            />
          </div>
        </div>
      </div>
    </div>
  </AdminLayout>
</template>
