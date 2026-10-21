<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import DataTable from '@/Components/DataTable.vue';
import { Head, useForm, router } from '@inertiajs/vue3';
import { Bell, Plus, Send, Trash2, Link as LinkIcon, Edit, Mail } from 'lucide-vue-next';
import { ref, computed, watch, watchEffect } from 'vue';
import Swal from 'sweetalert2';

const tableHeaders = [
  { text: 'Isi Notifikasi & Headline', value: 'title' },
  { text: 'Kategori', value: 'category' },
  { text: 'Target Audience', value: 'target_audience' },
  { text: 'Status / Waktu', value: 'published_at' }
];

const props = defineProps({
  notifications: Array,
  userList: {
    type: Array,
    default: () => []
  },
  subscriberList: {
    type: Array,
    default: () => []
  },
  publishedArticles: {
    type: Array,
    default: () => []
  },
  publishedNews: {
    type: Array,
    default: () => []
  },
  publishedResearch: {
    type: Array,
    default: () => []
  }
});

function getTodayString() {
  const d = new Date();
  const year = d.getFullYear();
  const month = String(d.getMonth() + 1).padStart(2, '0');
  const day = String(d.getDate()).padStart(2, '0');
  return `${year}-${month}-${day}`;
}

function getCurrentTimeString() {
  const d = new Date();
  const hours = String(d.getHours()).padStart(2, '0');
  const minutes = String(d.getMinutes()).padStart(2, '0');
  return `${hours}:${minutes}`;
}

const broadcastDate = ref(getTodayString());
const broadcastTime = ref(getCurrentTimeString());

const form = useForm({
  category: 'ARTIKEL',
  title: '',
  excerpt: '',
  url: '',
  target_audience: 'Semua User',
  target_emails: [],
  published_at: '',
});

watch(() => form.target_emails.length, (newCount) => {
  if (newCount > 0) {
    form.target_audience = 'Pilih Email Spesifik (Multi-Select)';
  } else if (form.target_audience === 'Pilih Email Spesifik (Multi-Select)') {
    form.target_audience = 'Semua User';
  }
});

watchEffect(() => {
  if (broadcastDate.value && broadcastTime.value) {
    form.published_at = `${broadcastDate.value} ${broadcastTime.value}:00`;
  } else if (broadcastDate.value) {
    form.published_at = `${broadcastDate.value} 09:00:00`;
  } else {
    form.published_at = '';
  }
});

function setPresetNow() {
  broadcastDate.value = getTodayString();
  broadcastTime.value = getCurrentTimeString();
}

function setPresetTomorrowMorning() {
  const d = new Date();
  d.setDate(d.getDate() + 1);
  const year = d.getFullYear();
  const month = String(d.getMonth() + 1).padStart(2, '0');
  const day = String(d.getDate()).padStart(2, '0');
  broadcastDate.value = `${year}-${month}-${day}`;
  broadcastTime.value = '09:00';
}

const isEditing = ref(false);
const editId = ref(null);
const emailSearch = ref('');
const showEmailDropdown = ref(false);
const customEmailInput = ref('');

const selectedContentId = ref('');
const selectedContentTitle = ref('');
const contentSearchQuery = ref('');
const isContentDropdownOpen = ref(false);

const availableContentList = computed(() => {
  const cat = (form.category || '').toUpperCase();
  if (cat === 'ARTIKEL') return props.publishedArticles || [];
  if (cat === 'NEWS') return props.publishedNews || [];
  if (cat === 'RISET BARU' || cat === 'KATALOG') return props.publishedResearch || [];
  return [
    ...(props.publishedArticles || []),
    ...(props.publishedNews || []),
    ...(props.publishedResearch || [])
  ];
});

const filteredContentList = computed(() => {
  const q = contentSearchQuery.value.toLowerCase().trim();
  if (!q) return availableContentList.value;
  return availableContentList.value.filter(item =>
    item.title.toLowerCase().includes(q) || (item.url && item.url.toLowerCase().includes(q))
  );
});

function selectContent(item) {
  selectedContentId.value = item.id;
  selectedContentTitle.value = item.title;
  form.title = item.title;
  form.url = item.url;
  form.excerpt = item.excerpt || '';
  if (item.category) {
    form.category = item.category;
  }
  isContentDropdownOpen.value = false;
  contentSearchQuery.value = '';
}

function clearContentSelection() {
  selectedContentId.value = '';
  selectedContentTitle.value = '';
  contentSearchQuery.value = '';
}

const allAvailableEmails = computed(() => {
  const map = new Map();
  (props.userList || []).forEach(u => {
    if (u.email) map.set(u.email.toLowerCase(), { email: u.email, name: u.name || u.email, type: 'User' });
  });
  (props.subscriberList || []).forEach(s => {
    if (s.email && !map.has(s.email.toLowerCase())) {
      map.set(s.email.toLowerCase(), { email: s.email, name: 'Subscriber', type: 'Subscriber' });
    }
  });
  return Array.from(map.values());
});

const filteredEmails = computed(() => {
  const q = emailSearch.value.toLowerCase().trim();
  const selected = new Set(form.target_emails.map(e => e.toLowerCase()));
  return allAvailableEmails.value.filter(item => {
    if (selected.has(item.email.toLowerCase())) return false;
    if (!q) return true;
    return item.email.toLowerCase().includes(q) || item.name.toLowerCase().includes(q);
  });
});

function toggleEmailSelect(email) {
  const idx = form.target_emails.indexOf(email);
  if (idx > -1) {
    form.target_emails.splice(idx, 1);
  } else {
    form.target_emails.push(email);
  }
}

function addCustomEmail() {
  const e = customEmailInput.value.trim();
  if (e && e.includes('@') && !form.target_emails.includes(e)) {
    form.target_emails.push(e);
    customEmailInput.value = '';
  }
}

function removeEmail(email) {
  const idx = form.target_emails.indexOf(email);
  if (idx > -1) form.target_emails.splice(idx, 1);
}

function selectAllUsers() {
  form.target_emails = allAvailableEmails.value.map(i => i.email);
}

function clearAllTargetEmails() {
  form.target_emails = [];
}

function submitForm() {
  // Auto capture custom email input if typed without pressing enter
  if (customEmailInput.value && customEmailInput.value.includes('@')) {
    addCustomEmail();
  }
  if (emailSearch.value && emailSearch.value.includes('@')) {
    toggleEmailSelect(emailSearch.value.trim());
    emailSearch.value = '';
  }

  // If specific audience selected but no emails in list, show warning
  if (form.target_audience === 'Pilih Email Spesifik (Multi-Select)' && form.target_emails.length === 0) {
    Swal.fire({
      icon: 'warning',
      title: 'Email Penerima Kosong',
      text: 'Harap pilih minimal 1 email spesifik dari daftar pencarian atau ketik email manual.',
      confirmButtonColor: '#00c878'
    });
    return;
  }

  if (isEditing.value) {
    form.put(route('admin.notifications.update', editId.value), {
      preserveScroll: true,
      onSuccess: () => resetForm(),
    });
  } else {
    form.post(route('admin.notifications.store'), {
      preserveScroll: true,
      onSuccess: () => resetForm(),
    });
  }
}

function resetForm() {
  form.reset();
  isEditing.value = false;
  editId.value = null;
}

function editNotification(notif) {
  isEditing.value = true;
  editId.value = notif.id;
  form.category = notif.category || 'Riset Baru';
  form.title = notif.title || '';
  form.excerpt = notif.excerpt || '';
  form.url = notif.url || '';
  window.scrollTo({ top: 0, behavior: 'smooth' });
}

async function blastNotification(item) {
  const targetLabel = item.target_audience || 'Semua User';
  let targetEmails = [];
  try {
    targetEmails = item.target_emails ? JSON.parse(item.target_emails || '[]') : [];
  } catch (e) {}

  const result = await Swal.fire({
    title: 'Kirim Email Blast Ulang?',
    html: `Notifikasi <strong>"${item.title}"</strong> akan dikirim via Email Blast ke target:<br><span class="text-emerald-400 font-bold font-mono text-sm mt-1 inline-block">${targetLabel}</span>`,
    icon: 'question',
    showCancelButton: true,
    confirmButtonColor: '#10b981',
    cancelButtonColor: '#64748b',
    confirmButtonText: 'Kirim Email Blast',
    cancelButtonText: 'Batal',
    background: '#121614',
    color: '#cbd5e1'
  });
  if (result.isConfirmed) {
    router.post(route('admin.notifications.blast', item.id), {
      target_audience: targetLabel,
      target_emails: targetEmails,
      excerpt: item.excerpt || ''
    }, {
      preserveScroll: true
    });
  }
}

async function deleteNotification(id) {
  const result = await Swal.fire({
    title: 'Konfirmasi Hapus',
    text: 'Apakah Anda yakin ingin menghapus notifikasi ini?',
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
    router.delete(route('admin.notifications.destroy', id), {
      preserveScroll: true
    });
  }
}

function formatDate(dateString) {
  if (!dateString) return '-';
  const d = new Date(dateString);
  return d.toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' });
}
</script>

<template>
  <Head title="Kelola Notifications" />

  <AdminLayout>
    <div class="space-y-6 pb-12">
      <!-- Title -->
      <div class="flex items-center justify-between border-b border-emerald-950/30 pb-4">
        <div>
          <h2 class="text-2xl font-extrabold tracking-tight text-white flex items-center gap-2">
            <Bell class="w-6 h-6 text-emerald-500" />
            Notifikasi & Broadcast
          </h2>
          <p class="text-sm text-slate-400 mt-1">Buat pemberitahuan baru dan kirim ke pengguna platform.</p>
        </div>
      </div>

      <!-- Create/Edit Form -->
      <div class="bg-[#121614] border border-emerald-950/30 rounded-2xl p-6 shadow-xl">
        <h3 class="text-lg font-bold text-white mb-4 flex items-center gap-2">
          <Plus v-if="!isEditing" class="w-5 h-5 text-emerald-500" />
          <Edit v-else class="w-5 h-5 text-emerald-500" />
          {{ isEditing ? 'Edit Notifikasi' : 'Buat Notifikasi Baru' }}
        </h3>
        
        <form @submit.prevent="submitForm" class="space-y-4">
          <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <!-- Tipe Notifikasi -->
            <div>
              <label class="block text-[10px] font-bold text-slate-500 uppercase tracking-widest mb-1">Tipe Notifikasi</label>
              <select v-model="form.category" class="w-full bg-[#090b0a] border border-emerald-950/50 text-white rounded-lg px-3 py-2 text-sm focus:ring-1 focus:ring-emerald-500 focus:border-emerald-500 outline-none transition-all">
                <option>ARTIKEL</option>
                <option>NEWS</option>
                <option>Riset Baru</option>
                <option>Info Sistem</option>
                <option>Promo / Event</option>
                <option>Alert</option>
              </select>
            </div>

            <!-- Select2 Searchable Dropdown Konten Terbit (Auto-Fill) -->
            <div class="relative">
              <div class="flex items-center justify-between mb-1">
                <label class="block text-[10px] font-bold text-emerald-400 uppercase tracking-widest">🔍 Cari {{ form.category }} Terbit (Select2 Auto-Fill)</label>
                <span v-if="selectedContentTitle" class="text-[10px] text-emerald-400 font-medium">Terpilih: 1 item</span>
              </div>
              
              <div class="relative">
                <input
                  type="text"
                  v-model="contentSearchQuery"
                  @focus="isContentDropdownOpen = true"
                  :placeholder="selectedContentTitle ? selectedContentTitle : `Ketik untuk cari judul ${form.category} terbit...`"
                  class="w-full bg-[#090b0a] border border-emerald-500/40 text-emerald-200 rounded-lg pl-3 pr-8 py-2 text-sm focus:ring-1 focus:ring-emerald-500 focus:border-emerald-500 outline-none transition-all cursor-pointer placeholder:text-slate-500 truncate"
                />
                <button
                  v-if="selectedContentId || contentSearchQuery"
                  type="button"
                  @click="clearContentSelection"
                  class="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-rose-400 text-xs font-bold p-1"
                  title="Reset Pilihan"
                >
                  ✕
                </button>
                <div v-else class="absolute right-3 top-1/2 -translate-y-1/2 text-emerald-500 pointer-events-none text-xs">
                  ▼
                </div>
              </div>

              <!-- Select2 Dropdown Popup List -->
              <div
                v-if="isContentDropdownOpen"
                class="absolute left-0 right-0 top-full mt-1 max-h-60 overflow-y-auto bg-[#121614] border border-emerald-500/50 rounded-xl shadow-2xl z-50 divide-y divide-white/5 custom-scrollbar"
              >
                <div v-if="filteredContentList.length === 0" class="px-4 py-3 text-xs text-slate-400 text-center italic">
                  Tidak ada {{ form.category }} yang cocok dengan "{{ contentSearchQuery }}"
                </div>
                <div
                  v-for="item in filteredContentList"
                  :key="item.id"
                  @click="selectContent(item)"
                  class="px-3 py-2.5 hover:bg-emerald-950/50 cursor-pointer flex items-center justify-between transition-colors group"
                  :class="{'bg-emerald-950/70 text-emerald-300': String(item.id) === String(selectedContentId)}"
                >
                  <div class="flex-1 pr-2 min-w-0">
                    <div class="text-xs font-semibold text-slate-200 group-hover:text-emerald-300 transition-colors truncate">
                      {{ $formatEditorialTitle(item.title) }}
                    </div>
                    <div class="text-[10px] text-slate-400 font-mono truncate mt-0.5">
                      {{ item.url }}
                    </div>
                  </div>
                  <span class="text-[10px] font-bold px-2 py-0.5 rounded bg-emerald-500/20 text-emerald-400 border border-emerald-500/30 whitespace-nowrap">
                    {{ item.category }}
                  </span>
                </div>
              </div>
            </div>
            
            <!-- Judul -->
            <div class="md:col-span-2">
              <label class="block text-[10px] font-bold text-slate-500 uppercase tracking-widest mb-1">Judul / Headline</label>
              <input type="text" v-model="form.title" placeholder="Contoh: Outlook Kuartal 3 2026 Tersedia" class="w-full bg-[#090b0a] border border-emerald-950/50 text-white rounded-lg px-3 py-2 text-sm focus:ring-1 focus:ring-emerald-500 focus:border-emerald-500 outline-none transition-all" required />
            </div>

            <!-- Excerpt / Highlight Konten -->
            <div class="md:col-span-2">
              <div class="flex items-center justify-between mb-1">
                <label class="block text-[10px] font-bold text-emerald-400 uppercase tracking-widest">📌 Highlight / Excerpt Ringkasan Konten (Tampil di Email Blast)</label>
                <span class="text-[10px] text-slate-400">Otomatis terisi jika pilih artikel/news terbit</span>
              </div>
              <textarea
                v-model="form.excerpt"
                rows="3"
                placeholder="Tulis ringkasan singkat / poin penting konten untuk menarik minat pembaca email..."
                class="w-full bg-[#090b0a] border border-emerald-950/60 text-emerald-100 rounded-lg p-3 text-sm focus:ring-1 focus:ring-emerald-500 focus:border-emerald-500 outline-none transition-all placeholder:text-slate-600"
              ></textarea>
            </div>
            
            <!-- Pesan / Link URL -->
            <div class="md:col-span-2">
              <label class="block text-[10px] font-bold text-slate-500 uppercase tracking-widest mb-1">Pesan / Link URL (Opsional)</label>
              <input type="text" v-model="form.url" placeholder="https://researchavenir.com/..." class="w-full bg-[#090b0a] border border-emerald-950/50 text-white rounded-lg px-3 py-2 text-sm focus:ring-1 focus:ring-emerald-500 focus:border-emerald-500 outline-none transition-all" />
            </div>

            <!-- Target Audience & Email Select2 Multi-Select -->
            <div class="md:col-span-2 space-y-2">
              <div class="flex items-center justify-between">
                <label class="block text-[10px] font-bold text-slate-500 uppercase tracking-widest">Target Audience & Email Penerima</label>
                <div class="flex items-center gap-2 text-xs">
                  <button type="button" @click="selectAllUsers" class="text-emerald-400 hover:underline">Pilih Semua User ({{ allAvailableEmails.length }})</button>
                  <span class="text-slate-600">|</span>
                  <button type="button" @click="clearAllTargetEmails" class="text-rose-400 hover:underline">Reset Pilihan</button>
                </div>
              </div>

              <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                <select v-model="form.target_audience" class="w-full bg-[#090b0a] border border-emerald-950/50 text-white rounded-lg px-3 py-2 text-sm focus:ring-1 focus:ring-emerald-500 focus:border-emerald-500 outline-none transition-all">
                  <option>Semua User</option>
                  <option>Mitra & Subscriber Aktif</option>
                  <option>User Trial</option>
                  <option>Pilih Email Spesifik (Multi-Select)</option>
                </select>

                <!-- Search & Add Custom Email -->
                <div class="relative">
                  <input
                    type="text"
                    v-model="emailSearch"
                    @focus="showEmailDropdown = true"
                    placeholder="Ketik cari nama / email..."
                    class="w-full bg-[#090b0a] border border-emerald-950/50 text-white rounded-lg px-3 py-2 text-sm focus:ring-1 focus:ring-emerald-500 focus:border-emerald-500 outline-none transition-all"
                  />
                  <!-- Dropdown Search Results -->
                  <div
                    v-if="showEmailDropdown && filteredEmails.length > 0"
                    class="absolute left-0 right-0 top-full mt-1 max-h-48 overflow-y-auto bg-[#121614] border border-emerald-950/80 rounded-lg shadow-2xl z-50 divide-y divide-white/5 custom-scrollbar"
                  >
                    <div
                      v-for="item in filteredEmails"
                      :key="item.email"
                      @click="toggleEmailSelect(item.email); showEmailDropdown = false;"
                      class="px-3 py-2 hover:bg-emerald-950/30 cursor-pointer flex items-center justify-between transition-colors"
                    >
                      <div>
                        <div class="text-xs font-bold text-slate-200">{{ item.name }}</div>
                        <div class="text-[10px] text-slate-400 font-mono">{{ item.email }}</div>
                      </div>
                      <span class="text-[10px] font-bold px-1.5 py-0.5 rounded bg-emerald-500/20 text-emerald-400 border border-emerald-500/30">{{ item.type }}</span>
                    </div>
                  </div>
                </div>
              </div>

              <!-- Selected Email Chips / Tags -->
              <div v-if="form.target_emails.length > 0" class="p-3 bg-[#090b0a] border border-emerald-950/40 rounded-xl space-y-2">
                <div class="flex items-center justify-between text-[11px] font-bold text-slate-400">
                  <span>Penerima Spesifik Terpilih ({{ form.target_emails.length }} email):</span>
                  <button type="button" @click="clearAllTargetEmails" class="text-rose-400 hover:underline">Hapus Semua</button>
                </div>
                <div class="flex flex-wrap gap-1.5 max-h-36 overflow-y-auto custom-scrollbar pt-1">
                  <span
                    v-for="email in form.target_emails"
                    :key="email"
                    class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-emerald-950/50 text-emerald-300 border border-emerald-500/30 text-xs font-medium"
                  >
                    {{ email }}
                    <button type="button" @click="removeEmail(email)" class="hover:text-rose-400 text-slate-400 font-bold">&times;</button>
                  </span>
                </div>
              </div>

              <!-- Manual Add Email Input -->
              <div class="flex items-center gap-2">
                <input
                  type="email"
                  v-model="customEmailInput"
                  @keyup.enter.prevent="addCustomEmail"
                  placeholder="Atau ketik email manual (misal: user@gmail.com) lalu tekan Enter..."
                  class="flex-1 bg-[#090b0a] border border-emerald-950/50 text-white rounded-lg px-3 py-1.5 text-xs focus:ring-1 focus:ring-emerald-500 outline-none"
                />
                <button
                  type="button"
                  @click="addCustomEmail"
                  class="px-3 py-1.5 bg-emerald-950/60 hover:bg-emerald-900/60 border border-emerald-800/40 text-emerald-400 text-xs font-bold rounded-lg transition-colors"
                >
                  + Tambah Email
                </button>
              </div>
            </div>

            <!-- Tanggal & Waktu Broadcast -->
            <div class="md:col-span-2 space-y-2">
              <div class="flex items-center justify-between">
                <label class="block text-[10px] font-bold text-slate-500 uppercase tracking-widest">Jadwal Tanggal & Waktu Broadcast</label>
                <div class="flex items-center gap-2 text-xs">
                  <button type="button" @click="setPresetNow" class="text-emerald-400 hover:underline font-medium">⚡ Sekarang (Realtime)</button>
                  <span class="text-slate-600">|</span>
                  <button type="button" @click="setPresetTomorrowMorning" class="text-emerald-400 hover:underline font-medium">🌅 Besok Pagi 09:00</button>
                </div>
              </div>

              <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                  <label class="block text-[10px] font-bold text-slate-400 uppercase mb-1">📅 Tanggal (Bulan/Hari/Tahun)</label>
                  <input
                    type="date"
                    v-model="broadcastDate"
                    class="w-full bg-[#090b0a] border border-emerald-950/50 text-white rounded-lg px-3 py-2 text-sm focus:ring-1 focus:ring-emerald-500 focus:border-emerald-500 outline-none transition-all"
                    required
                  />
                </div>
                <div>
                  <label class="block text-[10px] font-bold text-slate-400 uppercase mb-1">⏰ Waktu / Jam (Format 24 Jam)</label>
                  <input
                    type="time"
                    v-model="broadcastTime"
                    class="w-full bg-[#090b0a] border border-emerald-950/50 text-white rounded-lg px-3 py-2 text-sm focus:ring-1 focus:ring-emerald-500 focus:border-emerald-500 outline-none transition-all"
                    required
                  />
                </div>
              </div>
            </div>
          </div>

          <div class="flex items-center gap-3 pt-4 border-t border-emerald-950/30">
            <button type="submit" :disabled="form.processing" class="flex items-center gap-2 px-5 py-2 bg-emerald-500 hover:bg-emerald-400 text-white font-bold text-sm rounded-lg transition-colors disabled:opacity-50">
              <Send class="w-4 h-4" />
              {{ isEditing ? 'Simpan Perubahan' : 'Kirim / Jadwalkan' }}
            </button>
            <button v-if="isEditing" type="button" @click="resetForm" class="px-5 py-2 bg-[#090b0a] border border-emerald-950/50 hover:border-emerald-700 text-slate-300 font-bold text-sm rounded-lg transition-colors">
              Batal
            </button>
          </div>
        </form>
      </div>

      <!-- Existing Notifications List (DataTable Component) -->
      <div class="space-y-4">
        <div class="flex items-center justify-between">
          <h3 class="text-lg font-bold text-white flex items-center gap-2">
            <Bell class="w-5 h-5 text-emerald-500" />
            Riwayat Notifikasi
          </h3>
          <span class="text-xs text-slate-400 font-medium">Total: {{ (notifications || []).length }} Notifikasi</span>
        </div>

        <DataTable
          :items="notifications || []"
          :headers="tableHeaders"
          searchPlaceholder="Cari notifikasi berdasarkan judul, kategori, atau URL..."
          searchKey="title"
        >
          <template #cell(title)="{ item }">
            <div class="py-1">
              <div class="font-bold text-white mb-0.5 hover:text-emerald-400 transition-colors">{{ $formatEditorialTitle(item.title) }}</div>
              <div v-if="item.excerpt" class="text-xs text-slate-400 line-clamp-1 mb-1">{{ item.excerpt }}</div>
              <div class="flex items-center gap-1 text-[11px] text-emerald-500/80 font-mono truncate max-w-md">
                <LinkIcon class="w-3 h-3 flex-shrink-0" />
                <a :href="item.url" target="_blank" class="hover:underline truncate">{{ item.url || 'Tidak ada URL link' }}</a>
              </div>
            </div>
          </template>

          <template #cell(category)="{ item }">
            <span class="px-2.5 py-1 text-xs font-bold rounded-lg bg-emerald-500/10 text-emerald-400 border border-emerald-500/20 uppercase tracking-wider">
              {{ item.category || 'General' }}
            </span>
          </template>

          <template #cell(target_audience)="{ item }">
            <div class="text-xs font-medium">
              <span 
                v-if="item.target_audience && item.target_audience.includes('@')"
                class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-emerald-500/10 text-emerald-400 border border-emerald-500/30 text-xs font-mono font-bold"
                :title="item.target_audience"
              >
                <Mail class="w-3 h-3 text-emerald-400 flex-shrink-0" />
                <span>{{ item.target_audience }}</span>
              </span>
              <span 
                v-else-if="item.target_audience"
                class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-emerald-950/40 text-emerald-300 border border-emerald-800/40 text-xs font-semibold"
              >
                <span>{{ item.target_audience }}</span>
              </span>
              <span 
                v-else
                class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-slate-800/80 text-slate-300 border border-slate-700/50 text-xs font-semibold"
              >
                <span>Semua User</span>
              </span>
            </div>
          </template>

          <template #cell(published_at)="{ item }">
            <div>
              <div class="inline-flex items-center gap-1 px-2 py-0.5 text-[10px] font-extrabold rounded bg-emerald-500/20 text-emerald-300 border border-emerald-500/30">
                <span class="w-1.5 h-1.5 rounded-full bg-emerald-400 animate-pulse"></span>
                Terkirim / Active
              </div>
              <div class="text-[11px] text-slate-400 mt-1 font-mono">
                {{ formatDate(item.published_at || item.created_at) }}
              </div>
            </div>
          </template>

          <template #actions="{ item }">
            <div class="flex items-center justify-end gap-1.5">
              <button 
                @click="blastNotification(item)" 
                class="p-2 text-emerald-400 hover:text-emerald-300 hover:bg-emerald-500/20 border border-emerald-500/20 rounded-lg transition-colors flex items-center gap-1 text-xs font-bold"
                title="Kirim Email Blast Ulang"
              >
                <Mail class="w-3.5 h-3.5" />
                <span>Email Blast</span>
              </button>
              <button 
                @click="editNotification(item)" 
                class="p-2 text-slate-300 hover:text-emerald-400 hover:bg-emerald-500/10 border border-slate-700/50 rounded-lg transition-colors"
                title="Edit Notifikasi"
              >
                <Edit class="w-3.5 h-3.5" />
              </button>
              <button 
                @click="deleteNotification(item.id)" 
                class="p-2 text-slate-400 hover:text-rose-400 hover:bg-rose-500/10 border border-slate-700/50 rounded-lg transition-colors"
                title="Hapus Notifikasi"
              >
                <Trash2 class="w-3.5 h-3.5" />
              </button>
            </div>
          </template>
        </DataTable>
      </div>

    </div>
  </AdminLayout>
</template>
