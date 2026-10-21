<script setup>
import { ref, computed } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import DataTable from '@/Components/DataTable.vue';
import { 
  Plus, Trash2, FileText, CheckCircle, XCircle, Eye, Edit2, Search, Filter, 
  ShieldCheck, AlertTriangle, ExternalLink, Download, FileCode, Crown, Star, X
} from 'lucide-vue-next';
import Swal from 'sweetalert2';

const props = defineProps({
  researches: {
    type: Object,
    required: true
  },
  filters: {
    type: Object,
    default: () => ({ search: '', status: 'all', author_type: 'all' })
  },
  statusCounts: {
    type: Object,
    default: () => ({ all: 0, published: 0, pending: 0, draft: 0, rejected: 0 })
  }
});

const headers = [
  { text: 'Judul Riset', value: 'title' },
  { text: 'Penulis', value: 'author' },
  { text: 'Ticker', value: 'ticker' },
  { text: 'Rekomendasi', value: 'recommendation' },
  { text: 'Tipe', value: 'report_type' },
  { text: 'Status', value: 'status' },
  { text: 'Tanggal', value: 'created_at', type: 'date' }
];

const selectedItems = ref([]);
const reviewingItem = ref(null);
const activeTab = ref(props.filters.status || 'all');
const authorTypeFilter = ref(props.filters.author_type || 'all');
const searchInput = ref(props.filters.search || '');

const isMitra = (item) => {
  if (!item) return false;
  const authorObj = typeof item.author === 'object' ? item.author : null;
  if (authorObj && authorObj.roles) {
    return authorObj.roles.some(r => r.name === 'mitra');
  }
  const roleStr = item.author_role || '';
  return roleStr.toLowerCase().includes('mitra') || roleStr.toLowerCase().includes('partner');
};

const filterByStatus = (statusKey) => {
  activeTab.value = statusKey;
  applyFilters();
};

const applyFilters = () => {
  router.get(route('admin.katalog-riset.index'), {
    search: searchInput.value,
    status: activeTab.value,
    author_type: authorTypeFilter.value
  }, {
    preserveState: true,
    preserveScroll: true
  });
};

const openReviewModal = (item) => {
  reviewingItem.value = item;
};

const closeReviewModal = () => {
  reviewingItem.value = null;
};

const handleEdit = (item) => {
  router.get(route('admin.katalog-riset.edit', item.id));
};

const handleApprove = async (item) => {
  const result = await Swal.fire({
    title: 'Approve Katalog Riset',
    text: `Apakah Anda yakin ingin menyetujui dan mempublikasikan katalog riset "${item.title}"?`,
    icon: 'question',
    showCancelButton: true,
    confirmButtonColor: '#10b981',
    cancelButtonColor: '#64748b',
    confirmButtonText: 'Ya, Approve & Publish!',
    cancelButtonText: 'Batal',
    background: '#121614',
    color: '#cbd5e1'
  });

  if (result.isConfirmed) {
    if (reviewingItem.value?.id === item.id) {
      closeReviewModal();
    }
    router.post(route('admin.katalog-riset.approve', item.id));
  }
};

const handleReject = async (item) => {
  const { value: text } = await Swal.fire({
    title: 'Kirim Catatan Revisi / Tolak Riset',
    input: 'textarea',
    inputLabel: `Berikan catatan revisi detail untuk penulisan "${item.title}"`,
    inputPlaceholder: 'Tuliskan catatan revisi di sini (misal: Harap lengkapi sumber data valuasi dan perbaiki analisis rasio)...',
    inputAttributes: {
      'aria-label': 'Catatan revisi katalog riset'
    },
    showCancelButton: true,
    confirmButtonColor: '#f43f5e',
    cancelButtonColor: '#64748b',
    confirmButtonText: 'Kirim Catatan Revisi & Email',
    cancelButtonText: 'Batal',
    background: '#121614',
    color: '#cbd5e1',
    inputValidator: (value) => {
      if (!value || !value.trim()) {
        return 'Catatan revisi wajib diisi agar penulis paham perbaikan yang harus dilakukan!';
      }
    }
  });

  if (text) {
    if (reviewingItem.value?.id === item.id) {
      closeReviewModal();
    }
    router.post(route('admin.katalog-riset.reject', item.id), {
      rejection_reason: text
    });
  }
};

const handleDelete = async (item) => {
  const result = await Swal.fire({
    title: 'Konfirmasi Hapus',
    text: `Apakah Anda yakin ingin menghapus riset "${item.title}"?`,
    icon: 'warning',
    showCancelButton: true,
    confirmButtonColor: '#10b981',
    cancelButtonColor: '#ef4444',
    confirmButtonText: 'Ya, hapus!',
    cancelButtonText: 'Batal',
    background: '#121614',
    color: '#cbd5e1'
  });

  if (result.isConfirmed) {
    if (reviewingItem.value?.id === item.id) {
      closeReviewModal();
    }
    router.delete(route('admin.katalog-riset.destroy', item.id));
  }
};

const handleBulkDelete = async () => {
  if (selectedItems.value.length === 0) return;
  const result = await Swal.fire({
    title: 'Konfirmasi Hapus Massal',
    text: `Apakah Anda yakin ingin menghapus ${selectedItems.value.length} riset yang dipilih?`,
    icon: 'warning',
    showCancelButton: true,
    confirmButtonColor: '#10b981',
    cancelButtonColor: '#ef4444',
    confirmButtonText: 'Ya, hapus!',
    cancelButtonText: 'Batal',
    background: '#121614',
    color: '#cbd5e1'
  });

  if (result.isConfirmed) {
    router.delete(route('admin.katalog-riset.bulk-destroy'), {
      data: { ids: selectedItems.value },
      onSuccess: () => {
        selectedItems.value = [];
      }
    });
  }
};
</script>

<template>
  <Head title="Katalog Riset" />

  <AdminLayout>
    <div class="space-y-6">
      <!-- Header Title Page -->
      <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
          <h2 class="text-3xl font-extrabold tracking-tight text-white flex items-center gap-3">
            <FileText class="w-8 h-8 text-emerald-500" />
            Katalog Riset
          </h2>
          <p class="text-sm text-slate-400 mt-1">Kelola, review, dan filter laporan riset saham dari mitra maupun tim internal.</p>
        </div>
        <div class="flex items-center gap-3">
          <button 
            v-if="selectedItems.length > 0"
            @click="handleBulkDelete"
            class="inline-flex items-center px-4 py-2.5 bg-rose-600 hover:bg-rose-700 text-sm font-semibold text-white rounded-xl shadow-lg shadow-rose-600/20 transition-all cursor-pointer"
          >
            <Trash2 class="w-4.5 h-4.5 mr-1.5" />
            Hapus {{ selectedItems.length }}
          </button>
          <Link 
            :href="route('admin.katalog-riset.create')"
            class="inline-flex items-center px-4 py-2.5 bg-emerald-600 hover:bg-emerald-700 text-sm font-semibold text-white rounded-xl shadow-lg shadow-emerald-600/20 transition-all cursor-pointer"
          >
            <Plus class="w-4.5 h-4.5 mr-1.5" />
            Tambah Riset
          </Link>
        </div>
      </div>

      <!-- Filter Controls Row (Tabs Status + Filter Penulis) -->
      <div class="bg-[#101513] border border-slate-800/80 rounded-2xl p-4 space-y-4 shadow-xl">
        <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 border-b border-slate-800/60 pb-3">
          <!-- Status Tabs -->
          <div class="flex items-center gap-2 overflow-x-auto pb-1 scrollbar-thin scrollbar-thumb-slate-700">
            <button 
              @click="filterByStatus('all')" 
              :class="['px-3.5 py-1.5 rounded-xl text-xs font-bold transition-all flex items-center gap-2 cursor-pointer', activeTab === 'all' ? 'bg-emerald-500/20 text-emerald-300 border border-emerald-500/40 shadow-sm' : 'text-slate-400 hover:bg-slate-800/60 hover:text-slate-200']"
            >
              <span>Semua</span>
              <span class="px-1.5 py-0.5 rounded-full text-[10px] bg-slate-800 text-slate-300 font-mono">{{ statusCounts.all }}</span>
            </button>
            <button 
              @click="filterByStatus('pending')" 
              :class="['px-3.5 py-1.5 rounded-xl text-xs font-bold transition-all flex items-center gap-2 cursor-pointer', activeTab === 'pending' ? 'bg-amber-500/20 text-amber-300 border border-amber-500/40 shadow-sm' : 'text-slate-400 hover:bg-slate-800/60 hover:text-slate-200']"
            >
              <span>Menunggu Approval</span>
              <span class="px-1.5 py-0.5 rounded-full text-[10px] bg-amber-500/30 text-amber-200 font-mono">{{ statusCounts.pending }}</span>
            </button>
            <button 
              @click="filterByStatus('published')" 
              :class="['px-3.5 py-1.5 rounded-xl text-xs font-bold transition-all flex items-center gap-2 cursor-pointer', activeTab === 'published' ? 'bg-emerald-500/20 text-emerald-300 border border-emerald-500/40 shadow-sm' : 'text-slate-400 hover:bg-slate-800/60 hover:text-slate-200']"
            >
              <span>Published</span>
              <span class="px-1.5 py-0.5 rounded-full text-[10px] bg-emerald-500/30 text-emerald-200 font-mono">{{ statusCounts.published }}</span>
            </button>
            <button 
              @click="filterByStatus('rejected')" 
              :class="['px-3.5 py-1.5 rounded-xl text-xs font-bold transition-all flex items-center gap-2 cursor-pointer', activeTab === 'rejected' ? 'bg-rose-500/20 text-rose-300 border border-rose-500/40 shadow-sm' : 'text-slate-400 hover:bg-slate-800/60 hover:text-slate-200']"
            >
              <span>Perlu Revisi</span>
              <span class="px-1.5 py-0.5 rounded-full text-[10px] bg-rose-500/30 text-rose-200 font-mono">{{ statusCounts.rejected }}</span>
            </button>
            <button 
              @click="filterByStatus('draft')" 
              :class="['px-3.5 py-1.5 rounded-xl text-xs font-bold transition-all flex items-center gap-2 cursor-pointer', activeTab === 'draft' ? 'bg-slate-700/50 text-slate-200 border border-slate-600/40 shadow-sm' : 'text-slate-400 hover:bg-slate-800/60 hover:text-slate-200']"
            >
              <span>Draft</span>
              <span class="px-1.5 py-0.5 rounded-full text-[10px] bg-slate-700 text-slate-300 font-mono">{{ statusCounts.draft }}</span>
            </button>
          </div>

          <!-- Author Filter Select -->
          <div class="flex items-center gap-2 shrink-0">
            <span class="text-xs font-medium text-slate-400 flex items-center gap-1">
              <Filter class="w-3.5 h-3.5 text-slate-400" />
              Penulis:
            </span>
            <select 
              v-model="authorTypeFilter" 
              @change="applyFilters"
              class="bg-[#161c19] text-xs font-semibold text-slate-200 border border-slate-700 rounded-xl px-3 py-1.5 focus:border-emerald-500 focus:outline-none cursor-pointer"
            >
              <option value="all">Semua Penulis</option>
              <option value="mitra">Khusus Mitra / Research Partner</option>
              <option value="internal">Khusus Tim Internal / Admin</option>
            </select>
          </div>
        </div>
      </div>

      <!-- Researches Table -->
      <div>
        <DataTable 
          :items="researches.data" 
          :headers="headers" 
          :pagination="researches.links"
          selectable
          v-model:selectedItems="selectedItems"
          search-placeholder="Cari judul riset, ticker, atau nama penulis..."
          search-key="title"
          @edit="handleEdit"
          @delete="handleDelete"
        >
          <!-- Custom Title Cell -->
          <template #cell(title)="{ item }">
            <div class="flex items-start gap-2">
              <div>
                <div class="font-bold text-white group-hover:text-emerald-400 transition-colors">
                  {{ $formatEditorialTitle(item.title) }}
                </div>
                <div class="flex items-center gap-2 mt-1 flex-wrap">
                  <span v-if="item.format_type === 'html'" class="px-1.5 py-0.5 text-[10px] font-mono font-bold bg-cyan-500/20 text-cyan-300 border border-cyan-500/30 rounded">
                    HTML Interaktif
                  </span>
                  <span v-else class="px-1.5 py-0.5 text-[10px] font-mono font-bold bg-purple-500/20 text-purple-300 border border-purple-500/30 rounded">
                    PDF Document
                  </span>
                  <span v-if="item.is_premium" class="px-1.5 py-0.5 text-[10px] font-mono font-bold bg-amber-500/20 text-amber-300 border border-amber-500/30 rounded flex items-center gap-0.5">
                    <Crown class="w-3 h-3 text-amber-400" /> VIP
                  </span>
                </div>
              </div>
            </div>
          </template>

          <!-- Custom Author Cell -->
          <template #cell(author)="{ item }">
            <div class="flex items-center gap-2">
              <span class="font-semibold text-slate-200">
                {{ typeof item.author === 'object' && item.author !== null ? item.author.name : item.author }}
              </span>
              <span 
                v-if="isMitra(item)" 
                class="px-2 py-0.5 rounded text-[10px] font-mono font-bold bg-orange-500/20 text-orange-300 border border-orange-500/30"
              >
                Mitra
              </span>
              <span 
                v-else 
                class="px-2 py-0.5 rounded text-[10px] font-mono font-bold bg-slate-800 text-slate-400 border border-slate-700"
              >
                Internal
              </span>
            </div>
          </template>

          <!-- Custom Recommendation Cell -->
          <template #cell(recommendation)="{ item }">
            <span 
              v-if="item.recommendation"
              :class="[
                'px-2.5 py-0.5 rounded-full text-xs font-extrabold uppercase font-mono border',
                item.recommendation.toUpperCase() === 'BUY' ? 'bg-emerald-500/10 text-emerald-400 border-emerald-500/30' :
                item.recommendation.toUpperCase() === 'SELL' ? 'bg-rose-500/10 text-rose-400 border-rose-500/30' :
                'bg-amber-500/10 text-amber-400 border-amber-500/30'
              ]"
            >
              {{ item.recommendation }}
            </span>
            <span v-else class="text-slate-500 text-xs">—</span>
          </template>

          <!-- Custom Status Cell with Actions -->
          <template #cell(status)="{ item }">
            <div class="flex items-center gap-2 flex-wrap">
              <span 
                v-if="item.status === 'published'" 
                class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-500/10 text-emerald-400 border border-emerald-500/20"
              >
                Published
              </span>
              <span 
                v-else-if="item.status === 'pending_approval' || item.status === 'pending' || item.status === 'menunggu_approval'" 
                class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-amber-500/10 text-amber-400 border border-amber-500/20"
              >
                Menunggu Approval
              </span>
              <span 
                v-else-if="item.status === 'rejected'" 
                class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-rose-500/10 text-rose-400 border border-rose-500/20"
                :title="item.rejection_reason ? 'Catatan Revisi: ' + item.rejection_reason : 'Perlu Revisi'"
              >
                Perlu Revisi
              </span>
              <span 
                v-else 
                class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-slate-800 text-slate-400 border border-slate-700"
              >
                Draft
              </span>

              <!-- Review Isian Button -->
              <button 
                @click="openReviewModal(item)"
                class="inline-flex items-center gap-1 px-2.5 py-1 bg-slate-800 hover:bg-slate-700 text-cyan-300 border border-cyan-500/30 rounded-lg text-xs font-semibold shadow-sm transition-all cursor-pointer"
                title="Review Isian & Konten Lengkap Riset Ini"
              >
                <Eye class="w-3.5 h-3.5" />
                Review Isian
              </button>

              <!-- Action Buttons: Approve & Reject (Minta Revisi) -->
              <div v-if="item.status === 'pending_approval' || item.status === 'pending' || item.status === 'menunggu_approval' || item.status === 'rejected'" class="flex items-center gap-1.5">
                <button 
                  @click="handleApprove(item)"
                  class="inline-flex items-center gap-1 px-2.5 py-1 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg text-xs font-semibold shadow-sm transition-all cursor-pointer"
                  title="Approve & Publish Riset Ini"
                >
                  <CheckCircle class="w-3.5 h-3.5" />
                  Approve
                </button>

                <button 
                  @click="handleReject(item)"
                  class="inline-flex items-center gap-1 px-2.5 py-1 bg-rose-600/90 hover:bg-rose-700 text-white rounded-lg text-xs font-semibold shadow-sm transition-all cursor-pointer"
                  title="Tolak & Kirim Catatan Revisi via Email ke Penulis"
                >
                  <XCircle class="w-3.5 h-3.5" />
                  Tolak / Revisi
                </button>
              </div>
            </div>
          </template>

          <!-- Custom Actions Slot -->
          <template #actions="{ item }">
            <div class="flex items-center justify-end gap-1">
              <button 
                @click="openReviewModal(item)" 
                class="p-2 text-cyan-400 hover:bg-cyan-950/40 rounded-lg transition-colors"
                title="Review Isian Riset"
              >
                <Eye class="w-4 h-4" />
              </button>
              <button 
                @click="handleEdit(item)" 
                class="p-2 text-emerald-400 hover:bg-emerald-600/10 rounded-lg transition-colors"
                title="Edit Riset"
              >
                <Edit2 class="w-4 h-4" />
              </button>
              <button 
                @click="handleDelete(item)" 
                class="p-2 text-rose-400 hover:bg-rose-600/10 rounded-lg transition-colors"
                title="Hapus Riset"
              >
                <Trash2 class="w-4 h-4" />
              </button>
            </div>
          </template>
        </DataTable>
      </div>

    </div>

    <!-- Modal Review Isian Katalog Riset -->
    <div 
      v-if="reviewingItem" 
      class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/80 backdrop-blur-sm overflow-y-auto"
    >
      <div class="relative w-full max-w-4xl bg-[#101513] border border-slate-700/80 rounded-2xl shadow-2xl overflow-hidden my-8 max-h-[90vh] flex flex-col">
        <!-- Modal Header -->
        <div class="p-5 border-b border-slate-800 flex items-center justify-between bg-[#151c19]">
          <div class="flex items-center gap-3">
            <div class="p-2 bg-emerald-500/10 border border-emerald-500/30 rounded-xl text-emerald-400">
              <FileText class="w-6 h-6" />
            </div>
            <div>
              <h3 class="text-lg font-bold text-white">Review Isian Katalog Riset</h3>
              <p class="text-xs text-slate-400">Pemeriksaan detail kelengkapan isian &amp; status verifikasi tim editorial.</p>
            </div>
          </div>
          <button 
            @click="closeReviewModal"
            class="p-2 text-slate-400 hover:text-white hover:bg-slate-800 rounded-xl transition-colors cursor-pointer"
          >
            <X class="w-5 h-5" />
          </button>
        </div>

        <!-- Modal Body Content -->
        <div class="p-6 space-y-6 overflow-y-auto flex-1 text-slate-300 text-sm">
          <!-- Rejection Warning Banner if rejected -->
          <div v-if="reviewingItem.rejection_reason" class="p-4 bg-rose-500/10 border border-rose-500/30 rounded-xl text-rose-300 space-y-1">
            <div class="flex items-center gap-2 font-bold text-rose-200">
              <AlertTriangle class="w-4 h-4" />
              Catatan Revisi Terakhir:
            </div>
            <p class="text-xs italic">{{ reviewingItem.rejection_reason }}</p>
          </div>

          <!-- Main Info Header -->
          <div class="bg-[#171e1a] p-4 rounded-xl border border-slate-800 space-y-3">
            <div class="flex items-center justify-between flex-wrap gap-2">
              <span class="text-xs font-mono font-bold px-2.5 py-0.5 rounded bg-emerald-500/20 text-emerald-300 border border-emerald-500/30">
                Ticker: {{ reviewingItem.ticker || '—' }}
              </span>
              <span class="text-xs text-slate-400">
                Tanggal Report: {{ reviewingItem.date || reviewingItem.created_at }}
              </span>
            </div>

            <h2 class="text-xl font-extrabold text-white leading-snug">
              {{ $formatEditorialTitle(reviewingItem.title) }}
            </h2>

            <div class="flex items-center gap-3 text-xs flex-wrap pt-1">
              <span class="text-slate-400">Penulis: <b class="text-slate-200">{{ typeof reviewingItem.author === 'object' && reviewingItem.author !== null ? reviewingItem.author.name : reviewingItem.author }}</b></span>
              <span class="text-slate-600">|</span>
              <span class="text-slate-400">Role: <b class="text-slate-200">{{ reviewingItem.author_role || 'Research Partner' }}</b></span>
              <span class="text-slate-600">|</span>
              <span class="text-slate-400">Sektor: <b class="text-slate-200">{{ reviewingItem.sector || '—' }}</b></span>
            </div>
          </div>

          <!-- Financial Target Badges Grid -->
          <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
            <div class="p-3 bg-[#171e1a] border border-slate-800 rounded-xl">
              <div class="text-[11px] text-slate-400 uppercase font-mono font-bold">Rekomendasi</div>
              <div class="text-base font-extrabold text-emerald-400 mt-0.5">{{ reviewingItem.recommendation || '—' }}</div>
            </div>
            <div class="p-3 bg-[#171e1a] border border-slate-800 rounded-xl">
              <div class="text-[11px] text-slate-400 uppercase font-mono font-bold">Harga Terbaru</div>
              <div class="text-base font-extrabold text-white mt-0.5">{{ reviewingItem.price ? 'Rp ' + reviewingItem.price : '—' }}</div>
            </div>
            <div class="p-3 bg-[#171e1a] border border-slate-800 rounded-xl">
              <div class="text-[11px] text-slate-400 uppercase font-mono font-bold">Target Price</div>
              <div class="text-base font-extrabold text-cyan-400 mt-0.5">{{ reviewingItem.target_price ? 'Rp ' + reviewingItem.target_price : '—' }}</div>
            </div>
            <div class="p-3 bg-[#171e1a] border border-slate-800 rounded-xl">
              <div class="text-[11px] text-slate-400 uppercase font-mono font-bold">Upside / Downside</div>
              <div class="text-base font-extrabold text-amber-400 mt-0.5">{{ reviewingItem.upside || '—' }}</div>
            </div>
          </div>

          <!-- Subtitle / Executive Summary -->
          <div v-if="reviewingItem.subtitle" class="space-y-1.5">
            <label class="text-xs font-bold text-slate-400 uppercase font-mono">Executive Summary / Subtitle</label>
            <div class="p-3 bg-[#141a17] border border-slate-800 rounded-xl text-slate-300 text-xs leading-relaxed">
              {{ reviewingItem.subtitle }}
            </div>
          </div>

          <!-- PDF or HTML Content Preview -->
          <div class="space-y-2">
            <label class="text-xs font-bold text-slate-400 uppercase font-mono">Format &amp; File Lampiran</label>
            <div v-if="reviewingItem.pdf_path" class="p-4 bg-[#141a17] border border-slate-800 rounded-xl flex items-center justify-between">
              <div class="flex items-center gap-3">
                <FileText class="w-8 h-8 text-purple-400" />
                <div>
                  <div class="font-bold text-white text-xs">Dokumen Laporan PDF</div>
                  <div class="text-[11px] text-slate-400 truncate max-w-md">{{ reviewingItem.pdf_path }}</div>
                </div>
              </div>
              <a 
                :href="reviewingItem.pdf_path" 
                target="_blank"
                class="px-3.5 py-1.5 bg-purple-600/30 hover:bg-purple-600/50 text-purple-200 border border-purple-500/40 rounded-lg text-xs font-bold flex items-center gap-1.5 transition-all"
              >
                <Download class="w-3.5 h-3.5" />
                Buka PDF
              </a>
            </div>
            
            <div v-if="reviewingItem.content" class="space-y-1">
              <div class="text-xs font-semibold text-slate-400">Pratinjau Isi Konten:</div>
              <div class="p-4 bg-[#141a17] border border-slate-800 rounded-xl text-xs leading-relaxed max-h-60 overflow-y-auto prose prose-invert max-w-none" v-html="reviewingItem.content"></div>
            </div>
          </div>

          <!-- SEO Meta Preview -->
          <div class="space-y-2 pt-2 border-t border-slate-800">
            <label class="text-xs font-bold text-slate-400 uppercase font-mono">Pratinjau SEO &amp; Open Graph</label>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
              <div class="p-3 bg-[#141a17] border border-slate-800 rounded-xl">
                <span class="text-slate-500">SEO Title:</span>
                <div class="font-semibold text-slate-200 mt-0.5">{{ $formatEditorialTitle(reviewingItem.seo_title || reviewingItem.title) }}</div>
              </div>
              <div class="p-3 bg-[#141a17] border border-slate-800 rounded-xl">
                <span class="text-slate-500">Meta Description:</span>
                <div class="font-semibold text-slate-200 mt-0.5 truncate">{{ reviewingItem.meta_description || reviewingItem.subtitle || '—' }}</div>
              </div>
            </div>
          </div>
        </div>

        <!-- Modal Footer Actions -->
        <div class="p-4 border-t border-slate-800 bg-[#151c19] flex items-center justify-between gap-3">
          <button 
            @click="closeReviewModal"
            class="px-4 py-2 bg-slate-800 hover:bg-slate-700 text-slate-300 rounded-xl text-xs font-bold transition-all cursor-pointer"
          >
            Tutup
          </button>

          <div class="flex items-center gap-2">
            <button 
              @click="handleEdit(reviewingItem)"
              class="px-4 py-2 bg-slate-800 hover:bg-slate-700 text-cyan-300 border border-cyan-500/30 rounded-xl text-xs font-bold flex items-center gap-1.5 transition-all cursor-pointer"
            >
              <Edit2 class="w-3.5 h-3.5" />
              Edit Riset
            </button>

            <button 
              v-if="reviewingItem.status !== 'published'"
              @click="handleApprove(reviewingItem)"
              class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold flex items-center gap-1.5 shadow-lg shadow-emerald-600/20 transition-all cursor-pointer"
            >
              <CheckCircle class="w-3.5 h-3.5" />
              Approve &amp; Publish
            </button>

            <button 
              v-if="reviewingItem.status !== 'rejected'"
              @click="handleReject(reviewingItem)"
              class="px-4 py-2 bg-rose-600/90 hover:bg-rose-700 text-white rounded-xl text-xs font-bold flex items-center gap-1.5 shadow-lg shadow-rose-600/20 transition-all cursor-pointer"
            >
              <XCircle class="w-3.5 h-3.5" />
              Tolak / Minta Revisi
            </button>
          </div>
        </div>
      </div>
    </div>
  </AdminLayout>
</template>
