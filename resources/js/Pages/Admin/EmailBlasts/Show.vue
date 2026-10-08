<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { ref, computed } from 'vue';
import { 
  Mail, 
  ArrowLeft, 
  Send, 
  Clock, 
  CheckCircle2, 
  AlertCircle, 
  XCircle, 
  RefreshCw, 
  Search, 
  CheckCircle, 
  FileText, 
  User, 
  ShieldAlert, 
  Sparkles,
  Eye,
  Monitor,
  Smartphone,
  ChevronDown,
  ChevronUp,
  Paperclip,
  ExternalLink
} from '@lucide/vue';
import Swal from 'sweetalert2';
import axios from 'axios';

const props = defineProps({
  blast: Object,
  recipients: Object,
  filters: Object,
});

const search = ref(props.filters?.search || '');
const statusFilter = ref(props.filters?.status || '');
const isPreviewOpen = ref(true);
const previewDevice = ref('desktop');

const handleFilter = () => {
  router.get(
    route('admin.email-blasts.show', props.blast.id),
    { search: search.value, status: statusFilter.value },
    { preserveState: true, replace: true }
  );
};

const renderedEmailHtml = computed(() => {
  if (!props.blast.body_content) {
    if (props.blast.mode === 'brevo_template') {
      return `<div style="text-align: center; padding: 40px; color: #94a3b8; font-family: sans-serif;">
        <h3 style="color: #ffffff; margin-bottom: 8px;">Template Eksternal Brevo (ID: ${props.blast.brevo_template_id})</h3>
        <p>Konten email ini dikelola langsung di dashboard template Brevo Anda.</p>
      </div>`;
    }
    return '<p style="text-align: center; padding: 40px; color: #64748b;">Belum ada konten pesan dalam campaign ini.</p>';
  }

  return props.blast.body_content
    .replace(/\{\{name\}\}/g, 'Budi Santoso')
    .replace(/\{\{email\}\}/g, 'budi.santoso@example.com');
});

const dispatchBlast = () => {
  Swal.fire({
    title: 'Kirim Email Campaign Sekarang?',
    text: `Campaign "${props.blast.title}" akan segera diproses ke antrean Brevo.`,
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
      router.post(route('admin.email-blasts.dispatch', props.blast.id));
    }
  });
};

const cancelBlast = () => {
  Swal.fire({
    title: 'Batalkan Pengiriman?',
    text: `Pengiriman campaign ini akan dihentikan.`,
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
      router.post(route('admin.email-blasts.cancel', props.blast.id));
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
</script>

<template>
  <AdminLayout>
    <Head :title="`${blast.title} - Detail Email Marketing`" />

    <div class="space-y-6 max-w-6xl mx-auto pb-16">
      <!-- Back & Navigation -->
      <div class="flex items-center justify-between">
        <Link
          :href="route('admin.email-blasts.index')"
          class="inline-flex items-center gap-2 text-sm text-slate-400 hover:text-white transition-colors"
        >
          <ArrowLeft class="w-4 h-4" />
          Kembali ke Daftar Campaign
        </Link>

        <div class="flex items-center gap-2">

          <button
            v-if="['draft', 'scheduled'].includes(blast.status)"
            @click="dispatchBlast"
            class="px-3.5 py-1.5 bg-emerald-600 hover:bg-emerald-500 text-white rounded-xl text-xs font-semibold inline-flex items-center gap-1.5 transition-all shadow-lg shadow-emerald-950/40 cursor-pointer"
          >
            <CheckCircle class="w-3.5 h-3.5" />
            Kirim Sekarang
          </button>

          <button
            v-if="['scheduled', 'processing'].includes(blast.status)"
            @click="cancelBlast"
            class="px-3 py-1.5 bg-rose-600/20 hover:bg-rose-600/30 text-rose-300 border border-rose-500/40 rounded-xl text-xs font-semibold inline-flex items-center gap-1.5 transition-colors cursor-pointer"
          >
            <XCircle class="w-3.5 h-3.5" />
            Batalkan
          </button>
        </div>
      </div>

      <!-- Main Overview Card -->
      <div class="bg-[#121614] p-6 rounded-2xl border border-emerald-950/30 shadow-xl space-y-6">
        <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 pb-6 border-b border-emerald-950/30">
          <div>
            <div class="flex items-center gap-3">
              <h1 class="text-2xl font-bold text-white">{{ $formatEditorialTitle(blast.title) }}</h1>
              <div 
                class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold border"
                :class="getStatusBadge(blast.status).bg"
              >
                <component :is="getStatusBadge(blast.status).icon" class="w-3.5 h-3.5" />
                {{ getStatusBadge(blast.status).label }}
              </div>
            </div>
            <p class="text-xs text-slate-400 mt-1">
              Subjek: <strong class="text-slate-200">{{ blast.subject || 'Tanpa subjek' }}</strong> &bull; Dibuat oleh {{ blast.creator?.name || 'Admin' }}
            </p>
          </div>

          <div class="text-xs text-slate-400 text-right">
            <div>Pengirim: <strong class="text-slate-200">{{ blast.sender_name }}</strong> ({{ blast.sender_email }})</div>
            <div class="mt-0.5">Mode: <span class="uppercase font-mono text-emerald-400">{{ blast.mode }}</span></div>
            <div v-if="blast.attachments && blast.attachments.length > 0" class="mt-1 flex items-center justify-end gap-1 text-emerald-400">
              <Paperclip class="w-3.5 h-3.5" />
              <span>{{ blast.attachments.length }} File Lampiran</span>
            </div>
          </div>
        </div>

        <!-- Attached Files Showcase (If any) -->
        <div v-if="blast.attachments && blast.attachments.length > 0" class="p-3.5 bg-[#090b0a] border border-emerald-950/40 rounded-xl space-y-2">
          <div class="text-xs font-bold text-slate-300 flex items-center gap-1.5">
            <Paperclip class="w-4 h-4 text-emerald-400" />
            <span>Dokumen / File Terlampir:</span>
          </div>
          <div class="flex flex-wrap gap-2">
            <a 
              v-for="(att, idx) in blast.attachments" 
              :key="idx" 
              :href="att.url || '#'" 
              target="_blank"
              class="px-3 py-1.5 bg-[#121614] border border-emerald-900/40 hover:border-emerald-500/50 rounded-lg text-xs text-slate-200 flex items-center gap-2 transition-colors group"
            >
              <FileText class="w-3.5 h-3.5 text-emerald-400" />
              <span class="font-medium group-hover:text-emerald-300">{{ att.name }}</span>
              <span class="text-[10px] text-slate-500">({{ (att.size / 1024).toFixed(0) }} KB)</span>
              <ExternalLink class="w-3 h-3 text-slate-500 group-hover:text-emerald-400" />
            </a>
          </div>
        </div>

        <!-- Metrics KPI Cards -->
        <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
          <div class="bg-[#090b0a] p-4 rounded-xl border border-emerald-950/40">
            <div class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">Total Target</div>
            <div class="text-2xl font-black text-white mt-1">{{ blast.total_recipients || 0 }}</div>
            <div class="text-[11px] text-slate-500 mt-0.5">Penerima terdaftar</div>
          </div>

          <div class="bg-[#090b0a] p-4 rounded-xl border border-emerald-950/40">
            <div class="text-[11px] font-bold text-emerald-400 uppercase tracking-wider">Berhasil Terkirim</div>
            <div class="text-2xl font-black text-emerald-400 mt-1">{{ blast.sent_count }}</div>
            <div class="text-[11px] text-slate-500 mt-0.5">
              {{ blast.total_recipients > 0 ? ((blast.sent_count / blast.total_recipients) * 100).toFixed(1) : 0 }}% sukses
            </div>
          </div>

          <div class="bg-[#090b0a] p-4 rounded-xl border border-emerald-950/40">
            <div class="text-[11px] font-bold text-rose-400 uppercase tracking-wider">Gagal Terkirim</div>
            <div class="text-2xl font-black text-rose-400 mt-1">{{ blast.failed_count }}</div>
            <div class="text-[11px] text-slate-500 mt-0.5">
              {{ blast.total_recipients > 0 ? ((blast.failed_count / blast.total_recipients) * 100).toFixed(1) : 0 }}% error
            </div>
          </div>

          <div class="bg-[#090b0a] p-4 rounded-xl border border-emerald-950/40">
            <div class="text-[11px] font-bold text-blue-400 uppercase tracking-wider">Antrean Pending</div>
            <div class="text-2xl font-black text-blue-400 mt-1">
              {{ Math.max(0, (blast.total_recipients || 0) - (blast.sent_count + blast.failed_count)) }}
            </div>
            <div class="text-[11px] text-slate-500 mt-0.5">Belum diproses</div>
          </div>
        </div>

        <!-- Overall Progress Bar -->
        <div class="space-y-1.5">
          <div class="flex items-center justify-between text-xs text-slate-400">
            <span>Progress Pengiriman Email</span>
            <span>
              {{ blast.total_recipients > 0 ? (((blast.sent_count + blast.failed_count) / blast.total_recipients) * 100).toFixed(1) : 0 }}%
            </span>
          </div>
          <div class="w-full h-3 bg-slate-900 rounded-full overflow-hidden flex border border-emerald-950/40">
            <div 
              class="bg-emerald-500 h-full transition-all duration-500"
              :style="{ width: blast.total_recipients > 0 ? `${(blast.sent_count / blast.total_recipients) * 100}%` : '0%' }"
              title="Sukses"
            ></div>
            <div 
              class="bg-rose-500 h-full transition-all duration-500"
              :style="{ width: blast.total_recipients > 0 ? `${(blast.failed_count / blast.total_recipients) * 100}%` : '0%' }"
              title="Gagal"
            ></div>
          </div>
        </div>
      </div>

      <!-- Dedicated Body Preview Accordion Section -->
      <div class="bg-[#121614] rounded-2xl border border-emerald-950/30 overflow-hidden shadow-xl">
        <div 
          @click="isPreviewOpen = !isPreviewOpen"
          class="p-4 sm:p-5 flex items-center justify-between cursor-pointer hover:bg-[#090b0a]/60 transition-colors bg-[#090b0a]/30"
        >
          <div class="flex items-center gap-2.5">
            <Eye class="w-5 h-5 text-emerald-400" />
            <h2 class="text-sm font-bold text-white">Pratinjau Tampilan Isi Email (Rendered Preview)</h2>
          </div>

          <div class="flex items-center gap-3">
            <!-- Device Switcher inside Accordion -->
            <div v-if="isPreviewOpen" @click.stop class="hidden sm:flex items-center gap-1 bg-[#121614] p-1 rounded-xl border border-slate-800 text-xs">
              <button
                type="button"
                @click="previewDevice = 'desktop'"
                class="px-2.5 py-1 rounded-lg font-medium transition-all flex items-center gap-1"
                :class="previewDevice === 'desktop' ? 'bg-emerald-600 text-white' : 'text-slate-400 hover:text-white'"
              >
                <Monitor class="w-3 h-3" /> Desktop
              </button>
              <button
                type="button"
                @click="previewDevice = 'mobile'"
                class="px-2.5 py-1 rounded-lg font-medium transition-all flex items-center gap-1"
                :class="previewDevice === 'mobile' ? 'bg-emerald-600 text-white' : 'text-slate-400 hover:text-white'"
              >
                <Smartphone class="w-3 h-3" /> Mobile
              </button>
            </div>

            <ChevronUp v-if="isPreviewOpen" class="w-4 h-4 text-slate-400" />
            <ChevronDown v-else class="w-4 h-4 text-slate-400" />
          </div>
        </div>

        <div v-show="isPreviewOpen" class="p-4 sm:p-6 bg-[#090b0a] border-t border-emerald-950/30 flex justify-center">
          <div 
            class="transition-all duration-300 w-full"
            :class="previewDevice === 'mobile' ? 'max-w-sm border border-slate-800 rounded-3xl p-3 bg-[#0b0f0d] shadow-2xl' : 'max-w-3xl'"
          >
            <!-- Meta Bar Simulation -->
            <div class="p-3 mb-3 bg-[#121614] rounded-xl border border-emerald-950/40 text-xs text-slate-400 space-y-1">
              <div><strong>Pengirim:</strong> {{ blast.sender_name || 'Avenir' }} &lt;{{ blast.sender_email || 'noreply@avenir.co.id' }}&gt;</div>
              <div><strong>Penerima (Simulasi):</strong> Budi Santoso &lt;budi.santoso@example.com&gt;</div>
              <div><strong>Subjek:</strong> {{ blast.subject }}</div>
            </div>

            <!-- Body HTML -->
            <div 
              class="rounded-xl overflow-hidden border border-slate-800 bg-[#0b0f0d] p-1"
              v-html="renderedEmailHtml"
            ></div>
          </div>
        </div>
      </div>

      <!-- Recipient Log & Audit Table -->
      <div class="bg-[#121614] rounded-2xl border border-emerald-950/30 overflow-hidden shadow-xl">
        <div class="p-4 border-b border-emerald-950/30 flex flex-col md:flex-row gap-3 items-center justify-between bg-[#090b0a]/50">
          <div class="flex items-center gap-2">
            <User class="w-5 h-5 text-emerald-400" />
            <h2 class="text-sm font-bold text-white">Log Pengiriman Per-Penerima</h2>
          </div>

          <div class="flex items-center gap-3 w-full md:w-auto">
            <div class="relative flex-1 md:w-64">
              <Search class="w-3.5 h-3.5 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
              <input
                v-model="search"
                @keyup.enter="handleFilter"
                type="text"
                placeholder="Cari email penerima..."
                class="w-full pl-9 pr-3 py-1.5 bg-[#121614] border border-emerald-950/40 rounded-xl text-xs text-white placeholder:text-slate-500 focus:outline-none focus:border-emerald-500/50"
              />
            </div>

            <select
              v-model="statusFilter"
              @change="handleFilter"
              class="px-3 py-1.5 bg-[#121614] border border-emerald-950/40 rounded-xl text-xs text-slate-300 focus:outline-none focus:border-emerald-500/50"
            >
              <option value="">Semua Status</option>
              <option value="sent">Sent (Sukses)</option>
              <option value="pending">Pending</option>
              <option value="failed">Failed (Gagal)</option>
            </select>
          </div>
        </div>

        <div class="overflow-x-auto">
          <table class="w-full text-left text-xs text-slate-300">
            <thead class="bg-[#090b0a] text-[10px] font-bold uppercase tracking-wider text-slate-400 border-b border-emerald-950/30">
              <tr>
                <th class="py-3 px-4">Penerima</th>
                <th class="py-3 px-4">Status</th>
                <th class="py-3 px-4">Brevo Message ID</th>
                <th class="py-3 px-4">Error / Detail Diagnostik</th>
                <th class="py-3 px-4 text-right">Waktu Kirim</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-emerald-950/20">
              <tr v-if="!recipients.data || recipients.data.length === 0">
                <td colspan="5" class="py-8 text-center text-slate-500">
                  Tidak ada log penerima yang sesuai kriteria pencarian.
                </td>
              </tr>

              <tr 
                v-for="r in recipients.data" 
                :key="r.id"
                class="hover:bg-emerald-950/10 transition-colors"
              >
                <!-- Recipient Email & Name -->
                <td class="py-3 px-4 font-mono">
                  <div class="text-white font-medium">{{ r.email }}</div>
                  <div class="text-[11px] text-slate-500 font-sans">{{ r.name || 'Member' }}</div>
                </td>

                <!-- Status -->
                <td class="py-3 px-4">
                  <span 
                    v-if="r.status === 'sent'"
                    class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[11px] font-semibold bg-emerald-950/40 text-emerald-400 border border-emerald-800/40"
                  >
                    <CheckCircle2 class="w-3 h-3" /> Sent
                  </span>
                  <span 
                    v-else-if="r.status === 'failed'"
                    class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[11px] font-semibold bg-rose-950/40 text-rose-400 border border-rose-800/40"
                  >
                    <AlertCircle class="w-3 h-3" /> Failed
                  </span>
                  <span 
                    v-else
                    class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[11px] font-semibold bg-slate-800 text-slate-400 border border-slate-700"
                  >
                    <Clock class="w-3 h-3" /> Pending
                  </span>
                </td>

                <!-- Message ID -->
                <td class="py-3 px-4 font-mono text-[11px] text-slate-400">
                  {{ r.brevo_message_id || '-' }}
                </td>

                <!-- Error Message -->
                <td class="py-3 px-4 max-w-xs truncate text-[11px]" :class="r.error_message ? 'text-rose-300' : 'text-slate-500'">
                  {{ r.error_message || '-' }}
                </td>

                <!-- Timestamp -->
                <td class="py-3 px-4 text-right font-mono text-[11px] text-slate-400">
                  {{ r.sent_at ? new Date(r.sent_at).toLocaleString('id-ID') : '-' }}
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <!-- Pagination -->
        <div v-if="recipients.links && recipients.links.length > 3" class="p-3 border-t border-emerald-950/30 flex items-center justify-between text-xs text-slate-400 bg-[#090b0a]/30">
          <div>
            Menampilkan {{ recipients.from || 0 }} - {{ recipients.to || 0 }} dari {{ recipients.total }} penerima
          </div>
          <div class="flex items-center gap-1">
            <Link
              v-for="(link, i) in recipients.links"
              :key="i"
              :href="link.url || '#'"
              :class="[
                'px-2.5 py-1 rounded-lg font-medium transition-colors text-xs',
                link.active ? 'bg-emerald-600 text-white' : 'bg-slate-900 text-slate-400 hover:bg-slate-800 hover:text-white',
                !link.url ? 'opacity-40 pointer-events-none' : ''
              ]"
              v-html="link.label"
            />
          </div>
        </div>
      </div>
    </div>
  </AdminLayout>
</template>
