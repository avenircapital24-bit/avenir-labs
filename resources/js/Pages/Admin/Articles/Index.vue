<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import DataTable from '@/Components/DataTable.vue';
import { 
  Plus, Trash2, LibraryBig, Crown, Star, CheckCircle, 
  Eye, X, Edit2, FileText, Search, Code, Image as ImageIcon, ShieldCheck,
  XCircle, AlertTriangle, Filter, Tag, Save
} from '@lucide/vue';
import Swal from 'sweetalert2';

const props = defineProps({
  articles: {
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
  },
  categoryOptions: {
    type: Array,
    default: () => [
      'Analisis Saham',
      'Makro & Ekonomi',
      'Sektor & Industri',
      'Edukasi',
      'Strategi Investasi',
      'Aksi Korporasi',
      'Market Insight',
    ]
  }
});

const headers = [
  { text: 'Judul Artikel', value: 'title' },
  { text: 'Penulis', value: 'author' },
  { text: 'Kategori', value: 'category' },
  { text: 'Pilihan Editor', value: 'badge' },
  { text: 'Status', value: 'status' },
  { text: 'Tgl Publish', value: 'published_at', type: 'datetime' }
];

const selectedItems = ref([]);
const reviewingArticle = ref(null);
const activeReviewTab = ref('content'); // content, seo, raw
const activeTab = ref(props.filters?.status || 'all');
const authorTypeFilter = ref(props.filters?.author_type || 'all');
const searchInput = ref(props.filters?.search || '');

const isMitra = (item) => {
  if (!item) return false;
  const authorObj = typeof item.author === 'object' ? item.author : (item.user || null);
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
  router.get(route('admin.articles.index'), {
    search: searchInput.value,
    status: activeTab.value,
    author_type: authorTypeFilter.value
  }, {
    preserveState: true,
    preserveScroll: true
  });
};

const isLoadingReview = ref(false);
const reviewPreviewError = ref('');
const reviewPreviewCache = new Map();

const loadReviewPreview = async (item, { force = false } = {}) => {
  if (!item?.id) return;

  if (!force && reviewPreviewCache.has(item.id)) {
    const cached = reviewPreviewCache.get(item.id);
    if (reviewingArticle.value?.id === item.id) {
      reviewingArticle.value = {
        ...reviewingArticle.value,
        ...cached,
        cover_image: item.cover_image ?? cached.cover_image,
      };
    }
    reviewPreviewError.value = '';
    isLoadingReview.value = false;
    return;
  }

  isLoadingReview.value = true;
  reviewPreviewError.value = '';

  try {
    const response = await fetch(route('admin.articles.preview', item.id), {
      headers: {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
      },
      credentials: 'same-origin',
    });

    if (!response.ok) {
      throw new Error(`HTTP ${response.status}`);
    }

    const data = await response.json();
    reviewPreviewCache.set(item.id, data);

    if (reviewingArticle.value?.id === item.id) {
      reviewingArticle.value = {
        ...reviewingArticle.value,
        ...data,
        cover_image: reviewingArticle.value.cover_image ?? data.cover_image,
      };
    }
  } catch (err) {
    reviewPreviewError.value = 'Gagal memuat isi konten dan parameter SEO artikel.';
    Swal.fire({
      icon: 'error',
      title: 'Gagal Memuat Pratinjau',
      text: reviewPreviewError.value,
      confirmButtonColor: '#10b981',
      background: '#121614',
      color: '#cbd5e1',
    });
  } finally {
    if (reviewingArticle.value?.id === item.id) {
      isLoadingReview.value = false;
    }
  }
};

const openReviewModal = (item) => {
  reviewingArticle.value = { ...item };
  activeReviewTab.value = 'content';
  loadReviewPreview(item);
};

const closeReviewModal = () => {
  reviewingArticle.value = null;
  isLoadingReview.value = false;
  reviewPreviewError.value = '';
};

const handleEdit = (item) => {
  router.get(route('admin.articles.edit', item.id));
};

const handleApprove = async (item) => {
  const result = await Swal.fire({
    title: 'Approve Artikel Mitra',
    text: `Apakah Anda yakin ingin menyetujui dan mempublikasikan artikel "${item.title}"?`,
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
    if (reviewingArticle.value?.id === item.id) {
      closeReviewModal();
    }
    router.post(route('admin.articles.approve', item.id));
  }
};

const handleReject = async (item) => {
  const { value: text } = await Swal.fire({
    title: 'Kirim Catatan Revisi / Tolak Artikel',
    input: 'textarea',
    inputLabel: `Berikan catatan revisi detail untuk mitra "${item.title}"`,
    inputPlaceholder: 'Tuliskan catatan revisi di sini (misal: Harap lengkapi sumber data grafik dan gunakan bahasa riset yang netral)...',
    inputAttributes: {
      'aria-label': 'Catatan revisi artikel'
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
        return 'Catatan revisi wajib diisi agar mitra paham perbaikan yang harus dilakukan!';
      }
    }
  });

  if (text) {
    if (reviewingArticle.value?.id === item.id) {
      closeReviewModal();
    }
    router.post(route('admin.articles.reject', item.id), {
      rejection_reason: text
    });
  }
};

const toggleEditorPick = (item) => {
  router.patch(route('admin.articles.toggle-editor-pick', item.id), {}, {
    preserveScroll: true
  });
};

const quickEditArticle = ref(null);
const quickCoverPreview = ref(null);
const quickMetaForm = useForm({
  category: '',
  badge: '',
  image: null,
});

const isQuickLegacyCategory = computed(() => {
  const current = String(quickEditArticle.value?.category || '').trim();
  return Boolean(current && !props.categoryOptions.includes(current));
});

const openQuickMetaModal = (item) => {
  quickEditArticle.value = item;
  quickMetaForm.clearErrors();
  quickMetaForm.category = item.category || '';
  quickMetaForm.badge = item.badge || '';
  quickMetaForm.image = null;
  quickCoverPreview.value = item.cover_image || null;
};

const closeQuickMetaModal = () => {
  quickEditArticle.value = null;
  quickCoverPreview.value = null;
  quickMetaForm.reset();
  quickMetaForm.clearErrors();
};

const handleQuickCoverChange = (e) => {
  const file = e.target.files?.[0];
  if (file) {
    quickMetaForm.image = file;
    quickCoverPreview.value = URL.createObjectURL(file);
  }
};

const submitQuickMetadata = () => {
  if (!quickEditArticle.value) return;

  quickMetaForm.post(route('admin.articles.quick-metadata', quickEditArticle.value.id), {
    forceFormData: true,
    preserveScroll: true,
    onSuccess: () => {
      reviewPreviewCache.delete(quickEditArticle.value.id);
      closeQuickMetaModal();
    },
    onError: (errors) => {
      const firstError = Object.values(errors)[0] || 'Gagal memperbarui metadata artikel.';
      Swal.fire({
        icon: 'error',
        title: 'Gagal Simpan Cepat',
        text: firstError,
        confirmButtonColor: '#10b981',
        background: '#121614',
        color: '#cbd5e1',
      });
    },
  });
};

const handleDelete = async (item) => {
  const result = await Swal.fire({
    title: 'Konfirmasi Hapus',
    text: `Apakah Anda yakin ingin menghapus artikel "${item.title}"?`,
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
    if (reviewingArticle.value?.id === item.id) {
      closeReviewModal();
    }
    router.delete(route('admin.articles.destroy', item.id));
  }
};

const handleBulkDelete = async () => {
  if (selectedItems.value.length === 0) return;
  const result = await Swal.fire({
    title: 'Konfirmasi Hapus Massal',
    text: `Apakah Anda yakin ingin menghapus ${selectedItems.value.length} artikel yang dipilih?`,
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
    router.delete(route('admin.articles.bulk-destroy'), {
      data: { ids: selectedItems.value },
      onSuccess: () => {
        selectedItems.value = [];
      }
    });
  }
};
</script>

<template>
  <Head title="Artikel Edukasi" />

  <AdminLayout>
    <div class="space-y-8">
      <!-- Title Page -->
      <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
          <h2 class="text-3xl font-extrabold tracking-tight text-white flex items-center gap-3">
            <LibraryBig class="w-8 h-8 text-emerald-500" />
            Artikel Edukasi
          </h2>
          <p class="text-sm text-slate-400 mt-1">Kelola dan review artikel riset edukasi dari mitra serta tim internal.</p>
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
            :href="route('admin.articles.create')"
            class="inline-flex items-center px-4 py-2.5 bg-emerald-600 hover:bg-emerald-700 text-sm font-semibold text-white rounded-xl shadow-lg shadow-emerald-600/20 transition-all cursor-pointer"
          >
            <Plus class="w-4.5 h-4.5 mr-1.5" />
            Tambah Artikel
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
              <span class="px-1.5 py-0.5 rounded-full text-[10px] bg-slate-800 text-slate-300 font-mono">{{ statusCounts?.all || 0 }}</span>
            </button>
            <button 
              @click="filterByStatus('pending')" 
              :class="['px-3.5 py-1.5 rounded-xl text-xs font-bold transition-all flex items-center gap-2 cursor-pointer', activeTab === 'pending' ? 'bg-amber-500/20 text-amber-300 border border-amber-500/40 shadow-sm' : 'text-slate-400 hover:bg-slate-800/60 hover:text-slate-200']"
            >
              <span>Menunggu Approval</span>
              <span class="px-1.5 py-0.5 rounded-full text-[10px] bg-amber-500/30 text-amber-200 font-mono">{{ statusCounts?.pending || 0 }}</span>
            </button>
            <button 
              @click="filterByStatus('published')" 
              :class="['px-3.5 py-1.5 rounded-xl text-xs font-bold transition-all flex items-center gap-2 cursor-pointer', activeTab === 'published' ? 'bg-emerald-500/20 text-emerald-300 border border-emerald-500/40 shadow-sm' : 'text-slate-400 hover:bg-slate-800/60 hover:text-slate-200']"
            >
              <span>Published</span>
              <span class="px-1.5 py-0.5 rounded-full text-[10px] bg-emerald-500/30 text-emerald-200 font-mono">{{ statusCounts?.published || 0 }}</span>
            </button>
            <button 
              @click="filterByStatus('rejected')" 
              :class="['px-3.5 py-1.5 rounded-xl text-xs font-bold transition-all flex items-center gap-2 cursor-pointer', activeTab === 'rejected' ? 'bg-rose-500/20 text-rose-300 border border-rose-500/40 shadow-sm' : 'text-slate-400 hover:bg-slate-800/60 hover:text-slate-200']"
            >
              <span>Perlu Revisi</span>
              <span class="px-1.5 py-0.5 rounded-full text-[10px] bg-rose-500/30 text-rose-200 font-mono">{{ statusCounts?.rejected || 0 }}</span>
            </button>
            <button 
              @click="filterByStatus('draft')" 
              :class="['px-3.5 py-1.5 rounded-xl text-xs font-bold transition-all flex items-center gap-2 cursor-pointer', activeTab === 'draft' ? 'bg-slate-700/50 text-slate-200 border border-slate-600/40 shadow-sm' : 'text-slate-400 hover:bg-slate-800/60 hover:text-slate-200']"
            >
              <span>Draft</span>
              <span class="px-1.5 py-0.5 rounded-full text-[10px] bg-slate-700 text-slate-300 font-mono">{{ statusCounts?.draft || 0 }}</span>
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

      <div class="grid grid-cols-1 gap-8 items-start">
        <!-- Articles List -->
        <div>
          <DataTable 
            :items="articles.data" 
            :headers="headers" 
            :pagination="articles.links"
            selectable
            v-model:selectedItems="selectedItems"
            search-placeholder="Cari judul artikel, kategori, atau nama penulis..."
            search-key="title"
            @edit="handleEdit"
            @delete="handleDelete"
          >
            <template #cell(author)="{ item }">
              <div class="flex items-center gap-2">
                <span class="font-medium text-slate-200">
                  {{ typeof item.author === 'object' && item.author !== null ? item.author.name : item.author }}
                </span>
                <span v-if="isMitra(item)" class="inline-flex items-center gap-1 px-2 py-0.5 bg-cyan-500/10 text-cyan-400 border border-cyan-500/30 rounded-md text-[10px] font-bold">
                  <ShieldCheck class="w-3 h-3 text-cyan-400" />
                  Mitra
                </span>
              </div>
            </template>

            <template #cell(status)="{ item }">
              <div class="flex items-center gap-2 flex-wrap">
                <span 
                  v-if="item.status === 'published'" 
                  class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-500/10 text-emerald-400 border border-emerald-500/20"
                >
                  Published
                </span>
                <span 
                  v-else-if="item.status === 'pending_approval'" 
                  class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-amber-500/10 text-amber-400 border border-amber-500/20"
                >
                  Menunggu Approval
                </span>
                <span 
                  v-else-if="item.status === 'rejected'" 
                  class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-rose-500/10 text-rose-400 border border-rose-500/20"
                  :title="item.rejection_reason ? 'Catatan Revisi: ' + item.rejection_reason : 'Artikel Perlu Revisi'"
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
                  title="Review Isian & Konten Lengkap Artikel Ini"
                >
                  <Eye class="w-3.5 h-3.5" />
                  Review Isian
                </button>

                <!-- Action Buttons: Approve & Reject (Minta Revisi) -->
                <div v-if="item.status === 'pending_approval' || item.status === 'rejected'" class="flex items-center gap-1.5">
                  <button 
                    @click="handleApprove(item)"
                    class="inline-flex items-center gap-1 px-2.5 py-1 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg text-xs font-semibold shadow-sm transition-all cursor-pointer"
                    title="Approve & Publish Artikel Ini"
                  >
                    <CheckCircle class="w-3.5 h-3.5" />
                    Approve
                  </button>

                  <button 
                    @click="handleReject(item)"
                    class="inline-flex items-center gap-1 px-2.5 py-1 bg-rose-600/90 hover:bg-rose-700 text-white rounded-lg text-xs font-semibold shadow-sm transition-all cursor-pointer"
                    title="Tolak & Kirim Catatan Revisi via Email ke Mitra"
                  >
                    <XCircle class="w-3.5 h-3.5" />
                    Tolak / Revisi
                  </button>
                </div>
              </div>
            </template>

            <template #cell(badge)="{ item }">
              <button 
                @click="toggleEditorPick(item)"
                class="flex items-center justify-center p-1.5 rounded-lg transition-colors border"
                :class="item.badge ? 'bg-amber-500/10 text-amber-500 border-amber-500/30 hover:bg-amber-500/20' : 'bg-slate-800 text-slate-500 border-slate-700 hover:bg-slate-700 hover:text-slate-300'"
                :title="item.badge ? 'Hapus dari Pilihan Editor' : 'Jadikan Pilihan Editor'"
              >
                <Crown class="w-4 h-4" v-if="item.badge" />
                <Star class="w-4 h-4" v-else />
              </button>
            </template>

            <!-- Custom Actions Slot -->
            <template #actions="{ item }">
              <div class="flex items-center justify-end gap-1">
                <button 
                  @click="openQuickMetaModal(item)" 
                  class="p-2 text-amber-400 hover:bg-amber-950/40 rounded-lg transition-colors cursor-pointer"
                  title="Edit Cepat Kategori, Badge & Cover"
                >
                  <Tag class="w-4 h-4" />
                </button>
                <button 
                  @click="openReviewModal(item)" 
                  class="p-2 text-cyan-400 hover:bg-cyan-950/40 rounded-lg transition-colors"
                  title="Review Isian Artikel"
                >
                  <Eye class="w-4 h-4" />
                </button>
                <button 
                  @click="handleEdit(item)" 
                  class="p-2 text-emerald-400 hover:bg-emerald-600/10 rounded-lg transition-colors"
                  title="Edit Artikel"
                >
                  <Edit2 class="w-4 h-4" />
                </button>
                <button 
                  @click="handleDelete(item)" 
                  class="p-2 text-rose-400 hover:bg-rose-600/10 rounded-lg transition-colors"
                  title="Hapus Artikel"
                >
                  <Trash2 class="w-4 h-4" />
                </button>
              </div>
            </template>
          </DataTable>
        </div>
      </div>

    </div>

    <!-- MODAL TOOLS REVIEW ISIAN ARTIKEL -->
    <div v-if="reviewingArticle" class="fixed inset-0 z-50 bg-black/85 backdrop-blur-md flex items-center justify-center p-4 overflow-y-auto">
      <div class="bg-[#121614] border border-emerald-500/40 rounded-2xl w-full max-w-4xl shadow-2xl overflow-hidden my-8 space-y-0 flex flex-col max-h-[90vh]">
        
        <!-- Modal Header -->
        <div class="p-6 bg-[#090b0a] border-b border-emerald-950/40 flex items-start justify-between gap-4 shrink-0">
          <div>
            <div class="flex items-center gap-2 flex-wrap mb-1.5">
              <span class="px-2.5 py-0.5 rounded bg-emerald-950 text-emerald-400 border border-emerald-800 text-[10px] font-extrabold uppercase tracking-wider">
                {{ reviewingArticle.category || 'Edukasi' }}
              </span>
              <span v-if="reviewingArticle.is_paid" class="px-2.5 py-0.5 rounded bg-amber-500/20 text-amber-300 border border-amber-500/30 text-[10px] font-extrabold uppercase tracking-wider">
                PREMIUM
              </span>
              <span v-if="reviewingArticle.status === 'pending_approval'" class="px-2.5 py-0.5 rounded bg-amber-500/20 text-amber-300 border border-amber-500/30 text-[10px] font-bold">
                Menunggu Approval
              </span>
              <span v-else-if="reviewingArticle.status === 'published'" class="px-2.5 py-0.5 rounded bg-emerald-500/20 text-emerald-300 border border-emerald-500/30 text-[10px] font-bold">
                Published
              </span>
              <span v-else-if="reviewingArticle.status === 'rejected'" class="px-2.5 py-0.5 rounded bg-rose-500/20 text-rose-300 border border-rose-500/30 text-[10px] font-bold">
                Perlu Revisi
              </span>
              <span v-else class="px-2.5 py-0.5 rounded bg-slate-800 text-slate-400 text-[10px] font-bold">
                Draft
              </span>
            </div>
            <h3 class="text-xl font-extrabold text-white leading-snug">
              {{ $formatEditorialTitle(reviewingArticle.title) }}
            </h3>
            <p class="text-xs text-slate-400 mt-1">
              Penulis: <strong class="text-emerald-400">{{ typeof reviewingArticle.author === 'object' && reviewingArticle.author !== null ? reviewingArticle.author.name : reviewingArticle.author }}</strong>
              <span class="mx-2">•</span>
              Dibuat: {{ new Date(reviewingArticle.created_at).toLocaleString('id-ID', { day: 'numeric', month: 'long', year: 'numeric', hour: '2-digit', minute: '2-digit' }) }} WIB
            </p>
          </div>
          <button @click="closeReviewModal" class="text-slate-400 hover:text-white p-1 rounded-lg hover:bg-slate-800 transition-colors">
            <X class="w-6 h-6" />
          </button>
        </div>

        <!-- Rejection Reason Alert if available -->
        <div v-if="reviewingArticle.rejection_reason" class="p-4 bg-rose-500/10 border-b border-rose-500/30 flex items-start gap-3 shrink-0">
          <AlertTriangle class="w-5 h-5 text-rose-400 shrink-0 mt-0.5" />
          <div class="text-xs text-rose-200 leading-relaxed">
            <strong class="font-bold text-rose-300 block mb-0.5">Catatan Revisi Terakhir (Terkirim ke Email Mitra):</strong>
            {{ reviewingArticle.rejection_reason }}
          </div>
        </div>

        <!-- Modal Tab Navigation -->
        <div class="flex items-center border-b border-emerald-950/40 bg-[#0d110f] px-6 shrink-0 gap-6">
          <button 
            @click="activeReviewTab = 'content'"
            :class="[
              activeReviewTab === 'content' ? 'text-emerald-400 border-emerald-500 font-extrabold' : 'text-slate-400 border-transparent hover:text-slate-200',
              'py-3 text-xs uppercase tracking-wider border-b-2 flex items-center gap-2 transition-all cursor-pointer'
            ]"
          >
            <FileText class="w-4 h-4" />
            Pratinjau Isi Artikel
          </button>
          <button 
            @click="activeReviewTab = 'seo'"
            :class="[
              activeReviewTab === 'seo' ? 'text-emerald-400 border-emerald-500 font-extrabold' : 'text-slate-400 border-transparent hover:text-slate-200',
              'py-3 text-xs uppercase tracking-wider border-b-2 flex items-center gap-2 transition-all cursor-pointer'
            ]"
          >
            <Search class="w-4 h-4" />
            Inspeksi SEO & Meta Parameters
          </button>
          <button 
            @click="activeReviewTab = 'raw'"
            :class="[
              activeReviewTab === 'raw' ? 'text-emerald-400 border-emerald-500 font-extrabold' : 'text-slate-400 border-transparent hover:text-slate-200',
              'py-3 text-xs uppercase tracking-wider border-b-2 flex items-center gap-2 transition-all cursor-pointer'
            ]"
          >
            <Code class="w-4 h-4" />
            Kode HTML Raw
          </button>
        </div>

        <!-- Modal Body Content -->
        <div class="p-6 overflow-y-auto space-y-6 flex-1 bg-[#090b0a]">
          <div v-if="isLoadingReview" class="py-16 text-center space-y-3">
            <div class="w-8 h-8 mx-auto rounded-full border-2 border-emerald-500/30 border-t-emerald-400 animate-spin"></div>
            <p class="text-xs font-semibold text-slate-400">Memuat isi konten &amp; parameter SEO artikel...</p>
          </div>

          <div v-else-if="reviewPreviewError" class="py-12 px-6 text-center bg-rose-500/10 border border-rose-500/30 rounded-xl space-y-3">
            <AlertTriangle class="w-7 h-7 mx-auto text-rose-400" />
            <p class="text-xs text-rose-200 font-semibold">{{ reviewPreviewError }}</p>
            <button
              type="button"
              @click="loadReviewPreview(reviewingArticle, { force: true })"
              class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold rounded-xl transition-all cursor-pointer"
            >
              Coba Muat Ulang
            </button>
          </div>

          <!-- TAB 1: PRATINJAU KONTEN ARTIKEL LENGKAP -->
          <div v-else-if="activeReviewTab === 'content'" class="space-y-6">
            <!-- Cover & Excerpt -->
            <div v-if="reviewingArticle.cover_image" class="rounded-xl overflow-hidden border border-emerald-950/40 bg-[#121614] p-3">
              <img :src="reviewingArticle.cover_image" alt="Cover Article" class="w-full max-h-[260px] object-cover rounded-lg" />
            </div>

            <div v-if="reviewingArticle.excerpt" class="p-4 bg-emerald-950/20 border border-emerald-500/20 rounded-xl">
              <span class="text-[10px] font-extrabold text-emerald-400 uppercase tracking-wider block mb-1">Ringkasan Short Excerpt:</span>
              <p class="text-xs text-slate-300 leading-relaxed"><em>{{ reviewingArticle.excerpt }}</em></p>
            </div>

            <!-- Full Rendered Body -->
            <div class="p-6 bg-[#121614] border border-emerald-950/40 rounded-xl shadow-inner text-slate-200 space-y-4 text-sm leading-relaxed article-review-body">
              <div v-if="reviewingArticle.content" v-html="reviewingArticle.content"></div>
              <div v-else class="text-center py-8 text-slate-500 italic">Artikel ini belum memiliki isi konten teks.</div>
            </div>
          </div>

          <!-- TAB 2: INSPEKSI 10 KOLOM SEO & META -->
          <div v-else-if="activeReviewTab === 'seo'" class="space-y-6">
            <!-- Live Google Preview Card -->
            <div class="p-5 bg-[#121614] border border-emerald-950/40 rounded-xl space-y-2">
              <span class="text-xs font-bold text-slate-400 uppercase tracking-wider block">Pratinjau Hasil Pencarian Google:</span>
              <div class="p-4 bg-[#090b0a] rounded-lg border border-slate-800 space-y-1">
                <span class="text-xs text-slate-400 block truncate">https://researchavenir.com/artikel/{{ reviewingArticle.slug || 'slug-artikel' }}</span>
                <h4 class="text-base font-semibold text-emerald-400 hover:underline cursor-pointer truncate">
                  {{ $formatEditorialTitle(reviewingArticle.seo_title || reviewingArticle.title) }}
                </h4>
                <p class="text-xs text-slate-400 line-clamp-2 leading-relaxed">
                  {{ reviewingArticle.meta_description || reviewingArticle.excerpt || 'Tidak ada meta description.' }}
                </p>
              </div>
            </div>

            <!-- 10 Parameters Grid -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
              <div class="p-4 bg-[#121614] border border-emerald-950/40 rounded-xl space-y-1">
                <span class="text-[10px] font-extrabold text-emerald-400 uppercase">SEO Title</span>
                <p class="text-xs text-slate-200 font-semibold">{{ reviewingArticle.seo_title || '-' }}</p>
              </div>
              <div class="p-4 bg-[#121614] border border-emerald-950/40 rounded-xl space-y-1">
                <span class="text-[10px] font-extrabold text-emerald-400 uppercase">SEO Keywords</span>
                <p class="text-xs text-slate-200 font-semibold">{{ reviewingArticle.seo_keywords || '-' }}</p>
              </div>
              <div class="p-4 bg-[#121614] border border-emerald-950/40 rounded-xl space-y-1 md:col-span-2">
                <span class="text-[10px] font-extrabold text-emerald-400 uppercase">Meta Description</span>
                <p class="text-xs text-slate-300 leading-relaxed">{{ reviewingArticle.meta_description || '-' }}</p>
              </div>
              <div class="p-4 bg-[#121614] border border-emerald-950/40 rounded-xl space-y-1">
                <span class="text-[10px] font-extrabold text-emerald-400 uppercase">Canonical URL</span>
                <p class="text-xs text-slate-300 truncate">{{ reviewingArticle.canonical_url || '-' }}</p>
              </div>
              <div class="p-4 bg-[#121614] border border-emerald-950/40 rounded-xl space-y-1">
                <span class="text-[10px] font-extrabold text-emerald-400 uppercase">Schema Type</span>
                <p class="text-xs text-slate-200 font-semibold">{{ reviewingArticle.schema_type || 'Article' }}</p>
              </div>
              <div class="p-4 bg-[#121614] border border-emerald-950/40 rounded-xl space-y-1 md:col-span-2">
                <span class="text-[10px] font-extrabold text-emerald-400 uppercase">Open Graph Title & Description</span>
                <p class="text-xs text-slate-200 font-semibold">{{ reviewingArticle.og_title || '-' }}</p>
                <p class="text-xs text-slate-400 mt-1">{{ reviewingArticle.og_description || '-' }}</p>
              </div>
              <div v-if="reviewingArticle.structured_data" class="p-4 bg-[#121614] border border-emerald-950/40 rounded-xl space-y-1 md:col-span-2">
                <span class="text-[10px] font-extrabold text-emerald-400 uppercase">JSON-LD Structured Data</span>
                <pre class="p-3 bg-[#090b0a] rounded text-[11px] font-mono text-emerald-400 overflow-x-auto max-h-40">{{ reviewingArticle.structured_data }}</pre>
              </div>
            </div>
          </div>

          <!-- TAB 3: KODE HTML RAW -->
          <div v-else-if="activeReviewTab === 'raw'" class="space-y-4">
            <div class="p-4 bg-[#121614] border border-emerald-950/40 rounded-xl">
              <span class="text-xs font-bold text-slate-400 uppercase tracking-wider block mb-2">Kode HTML Raw Artikel:</span>
              <textarea 
                readonly
                :value="reviewingArticle.content || ''" 
                class="w-full bg-[#090b0a] p-4 text-xs font-mono text-emerald-400 rounded-lg border border-slate-800 h-80 focus:outline-none"
              ></textarea>
            </div>
          </div>

        </div>

        <!-- Modal Footer Actions -->
        <div class="p-4 bg-[#090b0a] border-t border-emerald-950/40 flex flex-wrap items-center justify-between gap-3 shrink-0">
          <div class="flex items-center gap-2">
            <button 
              @click="handleEdit(reviewingArticle)"
              class="px-4 py-2 bg-slate-800 hover:bg-slate-700 text-slate-200 text-xs font-semibold rounded-xl flex items-center gap-1.5 transition-all cursor-pointer"
            >
              <Edit2 class="w-4 h-4 text-emerald-400" />
              Edit Artikel Ini
            </button>
          </div>
          <div class="flex items-center gap-3 flex-wrap">
            <button 
              @click="closeReviewModal"
              class="px-4 py-2 bg-slate-800 hover:bg-slate-700 text-slate-300 text-xs font-semibold rounded-xl transition-all cursor-pointer"
            >
              Tutup
            </button>

            <!-- Reject / Revision Button inside Modal -->
            <button 
              v-if="reviewingArticle.status !== 'draft'"
              @click="handleReject(reviewingArticle)"
              class="px-4 py-2 bg-rose-600/90 hover:bg-rose-700 text-white text-xs font-bold rounded-xl shadow-lg shadow-rose-600/20 flex items-center gap-1.5 transition-all cursor-pointer"
            >
              <XCircle class="w-4 h-4" />
              Tolak & Kirim Catatan Revisi
            </button>

            <!-- Approve Button inside Modal -->
            <button 
              v-if="reviewingArticle.status !== 'published'"
              @click="handleApprove(reviewingArticle)"
              class="px-5 py-2 bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold rounded-xl shadow-lg shadow-emerald-600/20 flex items-center gap-1.5 transition-all cursor-pointer"
            >
              <CheckCircle class="w-4 h-4" />
              Approve & Publish Sekarang
            </button>
          </div>
        </div>

      </div>
    </div>

    <!-- MODAL EDIT CEPAT KATEGORI, BADGE & COVER -->
    <div v-if="quickEditArticle" class="fixed inset-0 z-50 bg-black/80 backdrop-blur-sm flex items-center justify-center p-4 overflow-y-auto">
      <div class="bg-[#121614] border border-emerald-500/40 rounded-2xl w-full max-w-lg shadow-2xl overflow-hidden my-8">
        <div class="p-5 bg-[#090b0a] border-b border-emerald-950/40 flex items-start justify-between gap-4">
          <div>
            <h3 class="text-base font-extrabold text-white flex items-center gap-2">
              <Tag class="w-4 h-4 text-emerald-400" />
              Edit Cepat Kategori, Badge &amp; Cover
            </h3>
            <p class="text-xs text-slate-400 mt-1 line-clamp-2">{{ quickEditArticle.title }}</p>
          </div>
          <button type="button" @click="closeQuickMetaModal" class="text-slate-400 hover:text-white p-1 rounded-lg hover:bg-slate-800 transition-colors cursor-pointer">
            <X class="w-5 h-5" />
          </button>
        </div>

        <form @submit.prevent="submitQuickMetadata" class="p-5 space-y-4">
          <div class="p-3 bg-emerald-950/25 border border-emerald-500/25 rounded-xl text-[11px] text-emerald-200 leading-relaxed">
            Simpan cepat ini hanya memperbarui <strong>kategori</strong>, <strong>badge</strong>, dan <strong>cover</strong>. Konten HTML, slug, status, dan 10 kolom SEO tidak ditulis ulang, serta urutan <code>updated_at</code> tidak berubah.
          </div>

          <div class="space-y-1">
            <label for="quick-category" class="text-xs font-bold text-slate-400 uppercase tracking-wider">Kategori</label>
            <select
              id="quick-category"
              v-model="quickMetaForm.category"
              class="w-full bg-[#090b0a] border border-emerald-950/40 rounded-xl px-4 py-2.5 text-sm text-slate-100 focus:outline-none focus:border-emerald-500 transition-all"
            >
              <option value="">-- Pilih Kategori --</option>
              <option v-if="isQuickLegacyCategory" :value="quickEditArticle.category">
                {{ quickEditArticle.category }} (Legacy)
              </option>
              <option v-for="cat in categoryOptions" :key="cat" :value="cat">{{ cat }}</option>
            </select>
            <div v-if="quickMetaForm.errors.category" class="text-xs text-rose-400 font-semibold">
              {{ quickMetaForm.errors.category }}
            </div>
          </div>

          <div class="space-y-1.5">
            <div class="flex items-center justify-between gap-2">
              <label for="quick-badge" class="text-xs font-bold text-slate-400 uppercase tracking-wider">Badge (Opsional)</label>
              <div class="flex items-center gap-1.5">
                <button
                  type="button"
                  @click="quickMetaForm.badge = 'Pilihan Editor'"
                  class="px-2 py-0.5 text-[10px] font-bold rounded-md bg-amber-500/15 text-amber-300 border border-amber-500/30 hover:bg-amber-500/25 cursor-pointer"
                >
                  Set Pilihan Editor
                </button>
                <button
                  type="button"
                  @click="quickMetaForm.badge = ''"
                  class="px-2 py-0.5 text-[10px] font-bold rounded-md bg-slate-800 text-slate-300 border border-slate-700 hover:bg-slate-700 cursor-pointer"
                >
                  Kosongkan
                </button>
              </div>
            </div>
            <input
              id="quick-badge"
              v-model="quickMetaForm.badge"
              type="text"
              class="w-full bg-[#090b0a] border border-emerald-950/40 rounded-xl px-4 py-2.5 text-sm text-slate-100 placeholder-slate-600 focus:outline-none focus:border-emerald-500 transition-all"
              placeholder="Contoh: Pilihan Editor, Deep Dive"
            />
            <div v-if="quickMetaForm.errors.badge" class="text-xs text-rose-400 font-semibold">
              {{ quickMetaForm.errors.badge }}
            </div>
          </div>

          <div class="space-y-1.5">
            <label for="quick-cover" class="text-xs font-bold text-slate-400 uppercase tracking-wider">Cover Image (Opsional)</label>
            <div class="relative border-2 border-dashed border-emerald-950/50 bg-[#090b0a] rounded-xl p-4 flex flex-col items-center justify-center text-center cursor-pointer hover:border-emerald-500/50 transition-all min-h-[120px]">
              <input
                id="quick-cover"
                type="file"
                accept="image/*"
                class="absolute inset-0 w-full h-full opacity-0 cursor-pointer"
                @change="handleQuickCoverChange"
              />
              <img
                v-if="quickCoverPreview"
                :src="quickCoverPreview"
                alt="Cover Preview"
                class="max-h-[120px] max-w-full object-contain rounded"
              />
              <div v-else class="flex flex-col items-center gap-1.5 text-slate-400">
                <ImageIcon class="w-5 h-5 text-emerald-400" />
                <span class="text-xs">Klik untuk memilih gambar cover baru (maks 5MB)</span>
              </div>
            </div>
            <div v-if="quickMetaForm.errors.image" class="text-xs text-rose-400 font-semibold">
              {{ quickMetaForm.errors.image }}
            </div>
          </div>

          <div class="pt-2 flex items-center justify-end gap-2 border-t border-emerald-950/40">
            <button
              type="button"
              @click="closeQuickMetaModal"
              class="px-4 py-2 bg-slate-800 hover:bg-slate-700 text-slate-300 text-xs font-semibold rounded-xl transition-all cursor-pointer"
            >
              Batal
            </button>
            <button
              type="submit"
              :disabled="quickMetaForm.processing"
              class="inline-flex items-center px-4 py-2 bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 text-white text-xs font-bold rounded-xl shadow-lg shadow-emerald-600/20 transition-all cursor-pointer"
            >
              <Save class="w-3.5 h-3.5 mr-1.5" />
              {{ quickMetaForm.processing ? 'Menyimpan...' : 'Simpan Perubahan' }}
            </button>
          </div>
        </form>
      </div>
    </div>
  </AdminLayout>
</template>

<style>
.article-review-body p {
  margin-bottom: 1rem;
}
.article-review-body h1,
.article-review-body h2,
.article-review-body h3,
.article-review-body h4 {
  color: #ffffff;
  font-weight: 800;
  margin-top: 1.5rem;
  margin-bottom: 0.75rem;
}
.article-review-body img {
  max-width: 100%;
  border-radius: 0.75rem;
  margin: 1rem auto;
}
</style>
