<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { ref, computed, onMounted } from 'vue';
import { 
  Mail, 
  Plus, 
  Send, 
  Trash2, 
  Eye, 
  Edit, 
  Clock, 
  CheckCircle2, 
  AlertCircle, 
  XCircle, 
  RefreshCw, 
  Search, 
  Filter, 
  CheckCircle, 
  ExternalLink, 
  Sparkles, 
  X, 
  FileText, 
  Smartphone, 
  Monitor, 
  Copy,
  Paperclip
} from '@lucide/vue';
import Swal from 'sweetalert2';
import axios from 'axios';

const props = defineProps({
  blasts: Object,
  filters: Object,
});

const search = ref(props.filters?.search || '');
const statusFilter = ref(props.filters?.status || '');
const brevoStatus = ref({ checking: false, connected: false, email: '', credits: null, error: null });

// Preview Modal State
const isPreviewModalOpen = ref(false);
const activePreviewBlast = ref(null);
const previewDevice = ref('desktop'); // 'desktop' | 'mobile'

const openPreviewModal = (blast) => {
  activePreviewBlast.value = blast;
  isPreviewModalOpen.value = true;
};

const closePreviewModal = () => {
  isPreviewModalOpen.value = false;
  activePreviewBlast.value = null;
};

const renderedModalHtml = computed(() => {
  if (!activePreviewBlast.value || !activePreviewBlast.value.body_content) {
    if (activePreviewBlast.value?.mode === 'brevo_template') {
      return `<div style="text-align: center; padding: 40px; color: #94a3b8; font-family: sans-serif;">
        <h3 style="color: #ffffff; margin-bottom: 8px;">Template Eksternal Brevo (ID: ${activePreviewBlast.value.brevo_template_id})</h3>
        <p>Konten email ini dikelola langsung di dashboard template Brevo Anda.</p>
      </div>`;
    }
    return '<p style="text-align: center; padding: 40px; color: #64748b;">Belum ada konten pesan dalam campaign ini.</p>';
  }

  return activePreviewBlast.value.body_content
    .replace(/\{\{name\}\}/g, 'Budi Santoso')
    .replace(/\{\{email\}\}/g, 'budi.santoso@example.com');
});

const checkBrevoConnection = async () => {
  brevoStatus.value.checking = true;
  try {
    const res = await axios.get(route('admin.email-blasts.brevo-ping'));
    if (res.data.success && res.data.connected) {
      brevoStatus.value.connected = true;
      brevoStatus.value.email = res.data.account?.email || 'Connected';
      const credits = res.data.emailQuota?.credits;
      brevoStatus.value.credits = credits !== undefined ? credits : null;
      brevoStatus.value.error = null;
    } else {
      brevoStatus.value.connected = false;
      brevoStatus.value.error = res.data.message || 'API Key belum diset';
    }
  } catch (err) {
    brevoStatus.value.connected = false;
    brevoStatus.value.error = err.response?.data?.message || 'Gagal tersambung';
  } finally {
    brevoStatus.value.checking = false;
  }
};

onMounted(() => {
  checkBrevoConnection();
});

const handleSearch = () => {
  router.get(
    route('admin.email-blasts.index'),
    { search: search.value, status: statusFilter.value },
    { preserveState: true, replace: true }
  );
};

const dispatchBlast = (blast) => {
  if (brevoStatus.value.credits === 0) {
    Swal.fire({
      title: 'Kuota Email Habis',
      text: 'Campaign tidak dapat dikirim karena kuota pengiriman email Brevo sudah habis.',
      icon: 'error',
      confirmButtonColor: '#10b981',
      background: '#121614',
      color: '#f1f5f9',
    });
    return;
  }

  Swal.fire({
    title: 'Kirim Email Campaign Sekarang?',
    text: `Campaign "${blast.title}" akan segera dimasukkan ke antrean pengiriman email.`,
    icon: 'question',
    showCancelButton: true,
    confirmButtonColor: '#10b981',
    cancelButtonColor: '#64748b',
    confirmButtonText: 'Ya, Kirim Sekarang!',
    cancelButtonText: 'Batal',
    background: '#121614',
    color: '#f1f5f9',
  }).then((result) => {
    if (result.isConfirmed) {
      router.post(route('admin.email-blasts.dispatch', blast.id), {}, {
        preserveScroll: true,
      });
    }
  });
};

const cancelBlast = (blast) => {
  Swal.fire({
    title: 'Batalkan Pengiriman?',
    text: `Pengiriman campaign "${blast.title}" akan dihentikan.`,
    icon: 'warning',
    showCancelButton: true,
    confirmButtonColor: '#ef4444',
    cancelButtonColor: '#64748b',
    confirmButtonText: 'Ya, Batalkan',
    cancelButtonText: 'Kembali',
    background: '#121614',
    color: '#f1f5f9',
  }).then((result) => {
    if (result.isConfirmed) {
      router.post(route('admin.email-blasts.cancel', blast.id), {}, {
        preserveScroll: true,
      });
    }
  });
};

const deleteBlast = (blast) => {
  Swal.fire({
    title: 'Hapus Campaign Ini?',
    text: `Campaign "${blast.title}" beserta seluruh riwayat penerimanya akan dihapus permanen.`,
    icon: 'warning',
    showCancelButton: true,
    confirmButtonColor: '#ef4444',
    cancelButtonColor: '#64748b',
    confirmButtonText: 'Ya, Hapus',
    cancelButtonText: 'Batal',
    background: '#121614',
    color: '#f1f5f9',
  }).then((result) => {
    if (result.isConfirmed) {
      router.delete(route('admin.email-blasts.destroy', blast.id), {
        preserveScroll: true,
      });
    }
  });
};



const getStatusBadge = (status) => {
  switch (status) {
    case 'completed':
      return { label: 'Selesai Terkirim', bg: 'bg-emerald-500/10 text-emerald-400 border-emerald-500/30', icon: CheckCircle2 };
    case 'processing':
      return { label: 'Sedang Mengirim', bg: 'bg-blue-500/10 text-blue-400 border-blue-500/30 animate-pulse', icon: RefreshCw };
    case 'scheduled':
      return { label: 'Dijadwalkan', bg: 'bg-amber-500/10 text-amber-400 border-amber-500/30', icon: Clock };
    case 'cancelled':
      return { label: 'Dibatalkan', bg: 'bg-slate-500/10 text-slate-400 border-slate-500/30', icon: XCircle };
    case 'failed':
      return { label: 'Gagal', bg: 'bg-rose-500/10 text-rose-400 border-rose-500/30', icon: AlertCircle };
    default:
      return { label: 'Draft', bg: 'bg-slate-500/10 text-slate-300 border-slate-500/30', icon: Mail };
  }
};

const formatTargetType = (type) => {
  switch (type) {
    case 'all_users': return 'Semua Pengguna';
    case 'subscription_status': return 'Status Langganan';
    case 'role': return 'Berdasarkan Role';
    case 'manual_list': return 'Daftar Manual';
    case 'custom_csv': return 'Import CSV / List';
    default: return type;
  }
};
</script>

<template>
  <AdminLayout>
    <Head title="Email Marketing & Broadcast - Admin Panel" />

    <div class="space-y-6">
      <!-- Header Section -->
      <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 bg-gradient-to-r from-[#121614] to-[#151c18] p-6 rounded-2xl border border-emerald-950/30 shadow-xl">
        <div class="flex items-center gap-4">
          <div class="p-3 bg-emerald-500/10 border border-emerald-500/20 rounded-xl text-emerald-400">
            <Mail class="w-8 h-8" />
          </div>
          <div>
            <h1 class="text-2xl font-black tracking-tight text-white flex items-center gap-3">
              Email Marketing & Broadcast
            </h1>
            <p class="text-sm text-slate-400 mt-0.5">
              Kelola email newsletter riset pasar, undangan webinar emiten, dan pengumuman platform.
            </p>
          </div>
        </div>

        <div class="flex flex-wrap items-center gap-3">
          <!-- Connection Status Pill -->
          <div 
            class="flex items-center gap-2 px-3 py-1.5 rounded-xl border text-xs font-medium cursor-pointer transition-all hover:bg-slate-800/60"
            :class="brevoStatus.connected ? 'bg-emerald-950/30 text-emerald-300 border-emerald-800/40' : 'bg-slate-900 text-slate-400 border-slate-800'"
            @click="checkBrevoConnection"
            title="Klik untuk tes ulang koneksi server email"
          >
            <div class="w-2 h-2 rounded-full" :class="brevoStatus.connected ? 'bg-emerald-400 animate-ping' : 'bg-amber-400'"></div>
            <span v-if="brevoStatus.checking">Cek Server...</span>
            <span v-else-if="brevoStatus.connected">
              Server Terhubung
              <template v-if="brevoStatus.credits !== null"> &bull; {{ brevoStatus.credits }} Kuota</template>
            </span>
            <span v-else>Server Belum Terhubung</span>
            <RefreshCw class="w-3.5 h-3.5 opacity-60" :class="{ 'animate-spin': brevoStatus.checking }" />
          </div>

          <Link
            :href="route('admin.email-blasts.create')"
            class="inline-flex items-center gap-2 px-4 py-2 bg-emerald-600 hover:bg-emerald-500 text-white rounded-xl text-sm font-semibold shadow-lg shadow-emerald-900/30 transition-all hover:scale-[1.02]"
          >
            <Plus class="w-4 h-4" />
            Buat Email Campaign Baru
          </Link>
        </div>
      </div>

      <!-- Filters & Search Bar -->
      <div class="bg-[#121614] p-4 rounded-xl border border-emerald-950/30 flex flex-col md:flex-row gap-3 items-center justify-between">
        <div class="flex flex-1 w-full md:w-auto items-center gap-3">
          <div class="relative flex-1 max-w-md">
            <Search class="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2" />
            <input
              v-model="search"
              @keyup.enter="handleSearch"
              type="text"
              placeholder="Cari judul campaign atau subjek email..."
              class="w-full pl-10 pr-4 py-2 bg-[#090b0a] border border-emerald-950/40 rounded-xl text-sm text-slate-100 placeholder:text-slate-500 focus:outline-none focus:border-emerald-500/50"
            />
          </div>

          <select
            v-model="statusFilter"
            @change="handleSearch"
            class="px-3 py-2 bg-[#090b0a] border border-emerald-950/40 rounded-xl text-sm text-slate-300 focus:outline-none focus:border-emerald-500/50 cursor-pointer"
          >
            <option value="">Semua Status</option>
            <option value="draft">Draft</option>
            <option value="scheduled">Dijadwalkan</option>
            <option value="processing">Sedang Mengirim</option>
            <option value="completed">Selesai</option>
            <option value="cancelled">Dibatalkan</option>
            <option value="failed">Gagal</option>
          </select>
        </div>

      
      </div>

      <!-- Table of Email Campaigns -->
      <div class="bg-[#121614] rounded-2xl border border-emerald-950/30 overflow-hidden shadow-xl">
        <div class="overflow-x-auto">
          <table class="w-full text-left text-sm text-slate-300">
            <thead class="bg-[#090b0a]/80 text-[11px] font-bold uppercase tracking-wider text-slate-400 border-b border-emerald-950/30">
              <tr>
                <th class="py-3.5 px-4">Campaign & Subjek</th>
                <th class="py-3.5 px-4">Target Audiens</th>
                <th class="py-3.5 px-4">Progress / Terkirim</th>
                <th class="py-3.5 px-4">Status</th>
                <th class="py-3.5 px-4">Jadwal / Waktu</th>
                <th class="py-3.5 px-4 text-right">Aksi</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-emerald-950/20">
              <tr v-if="!blasts.data || blasts.data.length === 0">
                <td colspan="6" class="py-12 text-center text-slate-500">
                  <Mail class="w-10 h-10 mx-auto opacity-30 mb-2" />
                  <p class="font-medium">Belum ada campaign email dibuat.</p>
                  <p class="text-xs mt-1 text-slate-600">Klik tombol "Buat Email Campaign Baru" untuk mulai menyusun pesan.</p>
                </td>
              </tr>

              <tr 
                v-for="blast in blasts.data" 
                :key="blast.id"
                class="hover:bg-emerald-950/10 transition-colors group"
              >
                <!-- Campaign & Subject (Clickable to Preview) -->
                <td class="py-4 px-4 max-w-xs">
                  <button
                    type="button"
                    @click="openPreviewModal(blast)"
                    class="text-left font-semibold text-white group-hover:text-emerald-300 transition-colors line-clamp-1 hover:underline cursor-pointer block"
                    title="Klik untuk melihat pratinjau isi email"
                  >
                    {{ $formatEditorialTitle(blast.title) }}
                  </button>
                  <div class="text-xs text-slate-400 mt-0.5 line-clamp-1">
                    {{ blast.subject || 'Tanpa subjek' }}
                  </div>
                  <div class="flex items-center gap-2 mt-1 text-[11px] text-slate-500">
                    <span>Oleh: {{ blast.creator?.name || 'Admin' }}</span>
                    <span v-if="blast.attachments && blast.attachments.length > 0" class="inline-flex items-center gap-0.5 text-emerald-400 bg-emerald-950/40 px-1.5 py-0.5 rounded border border-emerald-900/40">
                      <Paperclip class="w-3 h-3" /> {{ blast.attachments.length }} lampiran
                    </span>
                  </div>
                </td>

                <!-- Target Audience -->
                <td class="py-4 px-4">
                  <span class="inline-flex items-center px-2.5 py-0.5 rounded-lg text-xs font-medium bg-slate-800 text-slate-300 border border-slate-700/50">
                    {{ formatTargetType(blast.target_type) }}
                  </span>
                  <div class="text-[11px] text-slate-400 mt-1">
                    {{ blast.total_recipients || 0 }} penerima
                  </div>
                </td>

                <!-- Progress / Sent Count -->
                <td class="py-4 px-4 min-w-[160px]">
                  <div class="flex items-center justify-between text-xs mb-1">
                    <span class="text-emerald-400 font-semibold">{{ blast.sent_count }} sukses</span>
                    <span v-if="blast.failed_count > 0" class="text-rose-400 font-medium">{{ blast.failed_count }} gagal</span>
                  </div>
                  <div class="w-full h-1.5 bg-slate-800 rounded-full overflow-hidden flex">
                    <div 
                      class="bg-emerald-500 h-full transition-all duration-500"
                      :style="{ width: blast.total_recipients > 0 ? `${(blast.sent_count / blast.total_recipients) * 100}%` : '0%' }"
                    ></div>
                    <div 
                      class="bg-rose-500 h-full transition-all duration-500"
                      :style="{ width: blast.total_recipients > 0 ? `${(blast.failed_count / blast.total_recipients) * 100}%` : '0%' }"
                    ></div>
                  </div>
                </td>

                <!-- Status Badge -->
                <td class="py-4 px-4">
                  <div 
                    class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold border"
                    :class="getStatusBadge(blast.status).bg"
                  >
                    <component :is="getStatusBadge(blast.status).icon" class="w-3.5 h-3.5" />
                    {{ getStatusBadge(blast.status).label }}
                  </div>
                </td>

                <!-- Schedule / Time -->
                <td class="py-4 px-4 text-xs text-slate-400">
                  <div v-if="blast.scheduled_at" class="text-amber-300/90 font-mono">
                    {{ new Date(blast.scheduled_at).toLocaleString('id-ID', { dateStyle: 'short', timeStyle: 'short' }) }}
                  </div>
                  <div v-else-if="blast.completed_at" class="text-emerald-300/90 font-mono">
                    {{ new Date(blast.completed_at).toLocaleString('id-ID', { dateStyle: 'short', timeStyle: 'short' }) }}
                  </div>
                  <div v-else class="text-slate-500 font-mono">
                    {{ new Date(blast.created_at).toLocaleString('id-ID', { dateStyle: 'short', timeStyle: 'short' }) }}
                  </div>
                </td>

                <!-- Actions -->
                <td class="py-4 px-4 text-right">
                  <div class="flex items-center justify-end gap-1.5">
                    <!-- Quick Preview Email Body -->
                    <button
                      @click="openPreviewModal(blast)"
                      class="p-1.5 text-slate-400 hover:text-emerald-300 hover:bg-emerald-950/40 rounded-lg transition-colors cursor-pointer"
                      title="Lihat Pratinjau Isi Email (Preview)"
                    >
                      <Eye class="w-4 h-4" />
                    </button>



                    <!-- Dispatch Immediately (if draft/scheduled) -->
                    <button
                      v-if="['draft', 'scheduled'].includes(blast.status)"
                      @click="dispatchBlast(blast)"
                      :disabled="brevoStatus.credits === 0"
                      class="p-1.5 text-slate-400 hover:text-blue-400 hover:bg-blue-950/40 rounded-lg transition-colors cursor-pointer disabled:cursor-not-allowed disabled:opacity-30"
                      :title="brevoStatus.credits === 0 ? 'Kuota email Brevo habis' : 'Kirim Sekarang'"
                    >
                      <CheckCircle class="w-4 h-4" />
                    </button>

                    <!-- Cancel (if scheduled/processing) -->
                    <button
                      v-if="['scheduled', 'processing'].includes(blast.status)"
                      @click="cancelBlast(blast)"
                      class="p-1.5 text-slate-400 hover:text-amber-400 hover:bg-amber-950/40 rounded-lg transition-colors cursor-pointer"
                      title="Batalkan Pengiriman"
                    >
                      <XCircle class="w-4 h-4" />
                    </button>

                    <!-- Edit (if draft) -->
                    <Link
                      v-if="['draft', 'scheduled'].includes(blast.status)"
                      :href="route('admin.email-blasts.edit', blast.id)"
                      class="p-1.5 text-slate-400 hover:text-amber-300 hover:bg-amber-950/40 rounded-lg transition-colors"
                      title="Edit Campaign"
                    >
                      <Edit class="w-4 h-4" />
                    </Link>

                    <!-- Show Detail / Logs -->
                    <Link
                      :href="route('admin.email-blasts.show', blast.id)"
                      class="p-1.5 text-slate-400 hover:text-emerald-300 hover:bg-emerald-950/40 rounded-lg transition-colors"
                      title="Lihat Detail Statistik & Log Penerima"
                    >
                      <FileText class="w-4 h-4" />
                    </Link>

                    <!-- Delete (if not currently processing) -->
                    <button
                      v-if="blast.status !== 'processing'"
                      @click="deleteBlast(blast)"
                      class="p-1.5 text-slate-400 hover:text-rose-400 hover:bg-rose-950/40 rounded-lg transition-colors cursor-pointer"
                      title="Hapus Campaign"
                    >
                      <Trash2 class="w-4 h-4" />
                    </button>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <!-- Pagination -->
        <div v-if="blasts.links && blasts.links.length > 3" class="p-4 border-t border-emerald-950/30 flex items-center justify-between text-xs text-slate-400">
          <div>
            Menampilkan {{ blasts.from || 0 }} - {{ blasts.to || 0 }} dari total {{ blasts.total }} campaign
          </div>
          <div class="flex items-center gap-1">
            <Link
              v-for="(link, i) in blasts.links"
              :key="i"
              :href="link.url || '#'"
              :class="[
                'px-3 py-1.5 rounded-lg font-medium transition-colors',
                link.active ? 'bg-emerald-600 text-white' : 'bg-slate-900 text-slate-400 hover:bg-slate-800 hover:text-white',
                !link.url ? 'opacity-40 pointer-events-none' : ''
              ]"
              v-html="link.label"
            />
          </div>
        </div>
      </div>
    </div>

    <!-- Modal Pratinjau Email Visual (Body Preview Modal) -->
    <div 
      v-if="isPreviewModalOpen && activePreviewBlast"
      class="fixed inset-0 z-50 flex items-center justify-center p-4 sm:p-6 bg-black/80 backdrop-blur-sm transition-all"
    >
      <div 
        class="bg-[#121614] border border-emerald-950/40 rounded-2xl w-full max-w-4xl max-h-[90vh] flex flex-col shadow-2xl overflow-hidden animate-in fade-in zoom-in-95 duration-200"
      >
        <!-- Modal Header -->
        <div class="p-4 sm:p-5 border-b border-emerald-950/30 flex items-center justify-between bg-[#090b0a]/70">
          <div class="flex items-center gap-3">
            <div class="p-2 bg-emerald-500/10 border border-emerald-500/20 rounded-xl text-emerald-400">
              <Mail class="w-5 h-5" />
            </div>
            <div>
              <h3 class="text-base font-bold text-white line-clamp-1">
                {{ $formatEditorialTitle(activePreviewBlast.title) }}
              </h3>
              <p class="text-xs text-slate-400 line-clamp-1 mt-0.5">
                Subjek: <strong class="text-slate-200">{{ activePreviewBlast.subject || 'Tanpa subjek' }}</strong>
              </p>
            </div>
          </div>

          <div class="flex items-center gap-2">
            <!-- Device View Switcher -->
            <div class="hidden sm:flex items-center gap-1 bg-[#121614] p-1 rounded-xl border border-slate-800 text-xs">
              <button
                type="button"
                @click="previewDevice = 'desktop'"
                class="px-2.5 py-1 rounded-lg font-medium transition-all flex items-center gap-1"
                :class="previewDevice === 'desktop' ? 'bg-emerald-600 text-white' : 'text-slate-400 hover:text-white'"
              >
                <Monitor class="w-3.5 h-3.5" /> Desktop
              </button>
              <button
                type="button"
                @click="previewDevice = 'mobile'"
                class="px-2.5 py-1 rounded-lg font-medium transition-all flex items-center gap-1"
                :class="previewDevice === 'mobile' ? 'bg-emerald-600 text-white' : 'text-slate-400 hover:text-white'"
              >
                <Smartphone class="w-3.5 h-3.5" /> Mobile
              </button>
            </div>

            <button
              @click="closePreviewModal"
              class="p-2 text-slate-400 hover:text-white rounded-lg hover:bg-slate-800 transition-colors"
            >
              <X class="w-5 h-5" />
            </button>
          </div>
        </div>

        <!-- Modal Body Content -->
        <div class="flex-1 overflow-y-auto p-4 sm:p-6 bg-[#090b0a] flex justify-center custom-scrollbar">
          <div 
            class="transition-all duration-300 w-full"
            :class="previewDevice === 'mobile' ? 'max-w-sm border border-slate-800 rounded-3xl p-3 bg-[#0b0f0d] shadow-2xl' : 'max-w-2xl'"
          >
            <!-- Email Meta Bar Simulation -->
            <div class="p-3 mb-3 bg-[#121614] rounded-xl border border-emerald-950/40 text-xs text-slate-400 space-y-1">
              <div><strong>Subjek:</strong> {{ activePreviewBlast.subject }}</div>
              <div v-if="activePreviewBlast.attachments && activePreviewBlast.attachments.length > 0" class="flex items-center gap-1.5 text-emerald-400 font-medium">
                <Paperclip class="w-3.5 h-3.5" />
                <span>{{ activePreviewBlast.attachments.length }} File Lampiran: {{ activePreviewBlast.attachments.map(a => a.name).join(', ') }}</span>
              </div>
            </div>

            <!-- Rendered Email Body -->
            <div 
              class="rounded-xl overflow-hidden border border-slate-800 bg-[#0b0f0d] p-1"
              v-html="renderedModalHtml"
            ></div>
          </div>
        </div>

        <!-- Modal Footer Actions -->
        <div class="p-4 border-t border-emerald-950/30 bg-[#090b0a]/80 flex items-center justify-between">
          <div class="text-xs text-slate-400">
            Mode: <span class="uppercase font-mono text-emerald-400">{{ activePreviewBlast.mode }}</span>
          </div>

          <div class="flex items-center gap-2">
            <button
              type="button"
              @click="closePreviewModal"
              class="px-4 py-1.5 bg-emerald-600 hover:bg-emerald-500 text-white rounded-xl text-xs font-semibold transition-all cursor-pointer"
            >
              Tutup
            </button>
          </div>
        </div>
      </div>
    </div>
  </AdminLayout>
</template>
