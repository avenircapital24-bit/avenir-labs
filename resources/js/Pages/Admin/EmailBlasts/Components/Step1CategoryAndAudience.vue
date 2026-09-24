<script setup>
import { ref, computed } from 'vue';
import { 
  Users, 
  Sparkles, 
  Search, 
  FileText, 
  Layers, 
  ArrowRight, 
  Eye, 
  Check, 
  HelpCircle,
  TrendingUp,
  Newspaper,
  BookOpen,
  Calendar,
  Gift,
  Info,
  BarChart3,
  Plus,
  X,
  Trash2,
  Mail
} from '@lucide/vue';

const props = defineProps({
  form: {
    type: Object,
    required: true
  },
  emailCategories: {
    type: Array,
    required: true
  },
  selectedCategory: {
    type: String,
    required: true
  },
  currentCategoryObject: {
    type: Object,
    required: true
  },
  currentCategoryTemplate: {
    type: Object,
    required: true
  },
  categoryPublishedItems: {
    type: Array,
    default: () => []
  },
  userList: {
    type: Array,
    default: () => []
  },
  subscriberList: {
    type: Array,
    default: () => []
  },
  estimatedAudienceCount: {
    type: Number,
    default: 0
  },
  availableRoles: {
    type: Array,
    default: () => []
  }
});

const defaultDbRoles = [
  { id: 'user', label: 'User Biasa (Member)', description: 'Pengguna umum terdaftar di platform' },
  { id: 'subscriber', label: 'Subscriber (Berbayar)', description: 'Member aktif paket langganan riset' },
  { id: 'mitra', label: 'Mitra Analis', description: 'Mitra analis riset pasar modal' },
  { id: 'tim_internal', label: 'Tim Internal', description: 'Staff internal dan analis Avenir' },
  { id: 'editor', label: 'Editor Konten', description: 'Tim kurasi artikel dan berita' },
  { id: 'client', label: 'Client', description: 'Klien enterprise atau institusi' },
  { id: 'admin', label: 'Administrator', description: 'Superadmin pengelola platform' },
];

const computedRoles = computed(() => {
  if (props.availableRoles && props.availableRoles.length > 0) {
    return props.availableRoles.map(r => {
      if (typeof r === 'string') {
        const found = defaultDbRoles.find(dr => dr.id === r);
        return found || { id: r, label: r, description: `Role: ${r}` };
      }
      return r;
    });
  }
  return defaultDbRoles;
});

const emit = defineEmits([
  'update:selectedCategory', 
  'selectCategory', 
  'selectPublication', 
  'nextStep'
]);

const publishedSearchQuery = ref('');

const filteredPublishedItems = computed(() => {
  if (!publishedSearchQuery.value) return props.categoryPublishedItems;
  const q = publishedSearchQuery.value.toLowerCase();
  return props.categoryPublishedItems.filter(item => 
    (item.title && item.title.toLowerCase().includes(q)) || 
    (item.excerpt && item.excerpt.toLowerCase().includes(q))
  );
});

const onCategoryClick = (cat) => {
  emit('update:selectedCategory', cat.id);
  emit('selectCategory', cat);
};

// --- Manual Email List (UX Friendly Chips + Type & Add) ---
const newEmailInput = ref('');
const emailInputError = ref('');

// Initialize selected_emails from raw_emails if needed (e.g. edit mode)
if (!props.form.target_criteria.selected_emails) {
  props.form.target_criteria.selected_emails = [];
}
if (props.form.target_criteria.raw_emails && props.form.target_criteria.selected_emails.length === 0) {
  const parsed = String(props.form.target_criteria.raw_emails)
    .split(/[\r\n,;\s]+/)
    .map(e => e.trim().toLowerCase())
    .filter(e => /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(e));
  props.form.target_criteria.selected_emails = Array.from(new Set(parsed));
}

const syncRawEmails = () => {
  props.form.target_criteria.raw_emails = props.form.target_criteria.selected_emails.join(', ');
};

const validateEmail = (email) => {
  return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email);
};

const addManualEmails = (text) => {
  emailInputError.value = '';
  if (!text) return;

  const items = text
    .split(/[\r\n,;\s]+/)
    .map(s => s.trim().toLowerCase())
    .filter(Boolean);

  let addedCount = 0;
  let invalidCount = 0;

  items.forEach(email => {
    if (validateEmail(email)) {
      if (!props.form.target_criteria.selected_emails.includes(email)) {
        props.form.target_criteria.selected_emails.push(email);
        addedCount++;
      }
    } else {
      invalidCount++;
    }
  });

  if (invalidCount > 0 && addedCount === 0) {
    emailInputError.value = 'Format email tidak valid (contoh: user@domain.com)';
  } else {
    newEmailInput.value = '';
    syncRawEmails();
  }
};

const handleEmailKeydown = (e) => {
  if (e.key === 'Enter' || e.key === ',') {
    e.preventDefault();
    addManualEmails(newEmailInput.value);
  }
};

const handleEmailPaste = (e) => {
  const pastedText = e.clipboardData?.getData('text') || '';
  if (pastedText && (pastedText.includes(',') || pastedText.includes('\n') || pastedText.includes(' '))) {
    e.preventDefault();
    addManualEmails(pastedText);
  }
};

const removeManualEmail = (index) => {
  props.form.target_criteria.selected_emails.splice(index, 1);
  syncRawEmails();
};

const clearAllManualEmails = () => {
  props.form.target_criteria.selected_emails = [];
  props.form.target_criteria.raw_emails = '';
  newEmailInput.value = '';
  emailInputError.value = '';
};
</script>

<template>
  <div class="space-y-6">
    <!-- Category Cards Selection -->
    <div class="bg-[#121815] border border-[#1f2e26] rounded-2xl p-5 sm:p-6 shadow-xl space-y-4">
      <div class="flex items-center justify-between">
        <div>
          <span class="text-[11px] font-bold uppercase tracking-wider text-emerald-400">Tahap 1: Klasifikasi Pesan</span>
          <h3 class="text-base sm:text-lg font-bold text-white">Pilih Jenis & Format Email Broadcast</h3>
        </div>
        <div class="hidden sm:flex items-center gap-1.5 px-3 py-1 rounded-full bg-emerald-500/10 border border-emerald-500/20 text-emerald-400 text-xs font-semibold">
          <Sparkles class="w-3.5 h-3.5" />
          <span>Template Otomatis Menyesuaikan</span>
        </div>
      </div>

      <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3.5">
        <div 
          v-for="cat in emailCategories" 
          :key="cat.id"
          @click="onCategoryClick(cat)"
          :class="[
            'p-4 rounded-xl border transition-all cursor-pointer relative flex flex-col justify-between text-left group select-none',
            selectedCategory === cat.id 
              ? 'bg-[#14201a] border-emerald-500 ring-1 ring-emerald-500/50 shadow-lg shadow-emerald-500/10' 
              : 'bg-[#090d0b] border-[#1f2e26] hover:border-emerald-500/40 hover:bg-[#0c120f]'
          ]"
        >
          <div>
            <div class="flex items-center justify-between mb-2.5">
              <div :class="['p-2 rounded-lg border', cat.iconBg]">
                <component :is="cat.icon" class="w-4 h-4" />
              </div>
              <span :class="['text-[10px] font-bold px-2 py-0.5 rounded-full border uppercase tracking-wider', cat.badgeColor]">
                {{ cat.badge }}
              </span>
            </div>

            <h4 :class="['text-xs sm:text-sm font-bold transition mb-1', selectedCategory === cat.id ? 'text-white' : 'text-gray-200 group-hover:text-white']">
              {{ cat.title }}
            </h4>
            <p class="text-[11px] text-gray-400 line-clamp-2 leading-relaxed">
              {{ cat.description }}
            </p>
          </div>

          <div class="mt-3 pt-2.5 border-t border-[#1f2e26] flex items-center justify-between text-[11px]">
            <span :class="selectedCategory === cat.id ? 'text-emerald-400 font-bold' : 'text-gray-500 group-hover:text-gray-300'">
              {{ selectedCategory === cat.id ? 'Terpilih' : 'Pilih Format Ini' }}
            </span>
            <div 
              v-if="selectedCategory === cat.id" 
              class="w-4 h-4 rounded-full bg-emerald-500 text-[#06120d] flex items-center justify-center font-bold"
            >
              <Check class="w-3 h-3 stroke-[3]" />
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- Category Detail & Dynamic Publication List -->
    <div class="bg-[#121815] border border-emerald-500/20 rounded-2xl p-5 sm:p-6 shadow-xl space-y-4">
      <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pb-3 border-b border-[#1f2e26]">
        <div class="flex items-center gap-3">
          <div class="p-2.5 rounded-xl bg-emerald-500/10 text-emerald-400 border border-emerald-500/20">
            <component :is="currentCategoryObject.icon" class="w-5 h-5" />
          </div>
          <div>
            <div class="flex items-center gap-2">
              <span class="text-[10px] font-bold uppercase tracking-wider text-emerald-400">Format Rekomendasi</span>
              <span class="text-[10px] px-2 py-0.5 rounded bg-emerald-500/10 text-emerald-300 border border-emerald-500/20 font-mono">{{ currentCategoryObject.title }}</span>
            </div>
            <h4 class="text-sm font-bold text-white">{{ currentCategoryTemplate.name }}</h4>
          </div>
        </div>

        <button 
          type="button" 
          @click="emit('nextStep')"
          class="inline-flex items-center justify-center gap-1.5 px-4 py-2 bg-emerald-500 hover:bg-emerald-400 text-[#06120d] font-bold text-xs rounded-xl shadow-lg shadow-emerald-500/10 transition cursor-pointer"
        >
          <span>Lanjut ke Konten & Editor</span>
          <ArrowRight class="w-4 h-4" />
        </button>
      </div>

      <!-- Two column details for category -->
      <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
        <!-- Left: Template Preview Card (5 cols) -->
        <div class="lg:col-span-5 bg-[#090d0b] border border-[#1f2e26] rounded-xl p-4 space-y-3">
          <div class="flex items-center justify-between">
            <span class="text-xs font-bold text-gray-300 flex items-center gap-1.5">
              <FileText class="w-3.5 h-3.5 text-emerald-400" />
              Pratinjau Template Baku
            </span>
            <span class="text-[10px] text-gray-400 font-mono">Deliverability Safe</span>
          </div>

          <p class="text-xs text-gray-400 leading-relaxed">
            {{ currentCategoryTemplate.description }}
          </p>

          <div class="bg-[#121815] border border-[#1f2e26] rounded-lg p-3 space-y-2">
            <div class="text-[11px] text-gray-400">
              <span class="font-semibold text-gray-300">Contoh Subjek:</span>
              <div class="text-emerald-400 font-medium font-mono text-[11px] mt-0.5 truncate">
                {{ currentCategoryTemplate.defaultSubject }}
              </div>
            </div>
          </div>

          <div class="pt-1 flex items-center justify-between text-[11px] text-gray-400">
            <span>Struktur: Header &bull; Hero h1 &bull; Poin 01-03 &bull; CTA &bull; Footer Legal</span>
          </div>
        </div>

        <!-- Right: Recent Published Items List (7 cols) -->
        <div class="lg:col-span-7 bg-[#090d0b] border border-[#1f2e26] rounded-xl p-4 space-y-3">
          <div class="flex items-center justify-between gap-2">
            <span class="text-xs font-bold text-gray-300 flex items-center gap-1.5">
              <Layers class="w-3.5 h-3.5 text-emerald-400" />
              Gunakan Data Publikasi Terbit (Opsional)
            </span>
            <span v-if="categoryPublishedItems.length > 0" class="text-[10px] px-2 py-0.5 rounded-full bg-gray-800 text-gray-300 font-mono">
              {{ categoryPublishedItems.length }} Tersedia
            </span>
          </div>

          <!-- Search Input -->
          <div v-if="categoryPublishedItems.length > 3" class="relative">
            <Search class="w-3.5 h-3.5 text-gray-400 absolute left-3 top-1/2 -translate-y-1/2" />
            <input 
              v-model="publishedSearchQuery" 
              type="text" 
              placeholder="Cari judul publikasi..." 
              class="w-full bg-[#121815] border border-[#1f2e26] rounded-lg pl-8 pr-3 py-1.5 text-xs text-white placeholder-gray-500 focus:outline-none focus:border-emerald-500"
            />
          </div>

          <!-- Items list container -->
          <div v-if="filteredPublishedItems.length > 0" class="space-y-2 max-h-56 overflow-y-auto pr-1 custom-scrollbar">
            <div 
              v-for="item in filteredPublishedItems" 
              :key="item.id || item.title"
              class="p-2.5 rounded-lg bg-[#121815] border border-[#1f2e26] hover:border-emerald-500/40 transition flex items-center justify-between gap-3 group text-left"
            >
              <div class="min-w-0 flex-1">
                <div class="flex items-center gap-2 mb-0.5">
                  <span class="text-[9px] font-bold px-1.5 py-0.2 rounded bg-emerald-500/10 text-emerald-400 border border-emerald-500/20 font-mono">
                    {{ item.typeBadge || 'RISET' }}
                  </span>
                  <span v-if="item.date" class="text-[10px] text-gray-400">{{ item.date }}</span>
                </div>
                <h5 class="text-xs font-semibold text-gray-200 group-hover:text-white truncate">
                  {{ item.title }}
                </h5>
              </div>

              <button 
                type="button" 
                @click="emit('selectPublication', item)"
                class="px-2.5 py-1 bg-emerald-500/10 hover:bg-emerald-500 text-emerald-400 hover:text-[#06120d] border border-emerald-500/20 rounded-lg text-[11px] font-bold transition shrink-0 cursor-pointer"
              >
                Gunakan Data Ini
              </button>
            </div>
          </div>

          <div v-else-if="categoryPublishedItems.length === 0" class="p-4 rounded-lg bg-[#121815]/60 border border-dashed border-[#1f2e26] text-center space-y-1">
            <p class="text-xs text-gray-400">Tidak ada data publikasi terikat langsung untuk format ini.</p>
            <p class="text-[11px] text-gray-400">Anda dapat langsung menggunakan template baku atau menulis manual di Langkah 2.</p>
          </div>
        </div>
      </div>
    </div>

    <!-- Sender Information -->
    <div class="bg-[#121815] border border-[#1f2e26] rounded-2xl p-5 sm:p-6 shadow-xl space-y-4">
      <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
        <div>
          <span class="text-[11px] font-bold uppercase tracking-wider text-emerald-400">Identitas Pengirim</span>
          <h3 class="text-base font-bold text-white">Profil & Domain Pengirim</h3>
        </div>
        <div class="flex items-center gap-2">
          <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md bg-emerald-500/10 border border-emerald-500/20 text-emerald-400 text-xs font-mono">
            <Check class="w-3.5 h-3.5" />
            @avenirresearch.web.id
          </span>
        </div>
      </div>

      <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div>
          <div class="flex items-center justify-between mb-1.5">
            <label class="block text-xs font-semibold text-gray-300">Nama Pengirim (Sender Name)</label>
            <span class="text-[10px] text-gray-400">Dapat diedit bebas</span>
          </div>
          <input 
            v-model="form.sender_name" 
            type="text" 
            placeholder="Tim Avenir Research" 
            class="w-full bg-[#090d0b] border border-[#1f2e26] rounded-xl px-3.5 py-2.5 text-xs text-white focus:outline-none focus:border-emerald-500 transition shadow-inner"
          />
        </div>
        <div>
          <div class="flex items-center justify-between mb-1.5">
            <label class="block text-xs font-semibold text-gray-300">Email Pengirim (Sender Email)</label>
            <span class="text-[10px] text-emerald-400 font-medium">✓ Terpilih Otomatis (Brevo)</span>
          </div>
          <input 
            :value="form.sender_email" 
            type="email" 
            readonly
            tabindex="-1"
            class="w-full bg-[#070b09] border border-[#1f2e26] text-gray-300 font-mono rounded-xl px-3.5 py-2.5 text-xs cursor-not-allowed select-all shadow-inner opacity-90"
          />
        </div>
      </div>
      <p class="text-[11px] text-gray-400 leading-relaxed">
        * Alamat email pengirim otomatis terkunci ke email resmi yang telah diverifikasi di Brevo sesuai kategori siaran. Anda dapat menyesuaikan <strong>Nama Pengirim</strong> di atas sesuai kebutuhan.
      </p>
    </div>

    <!-- Audience Selection -->
    <div class="bg-[#121815] border border-[#1f2e26] rounded-2xl p-5 sm:p-6 shadow-xl space-y-4">
      <div class="flex items-center justify-between">
        <div>
          <span class="text-[11px] font-bold uppercase tracking-wider text-emerald-400">Segmentasi Penerima</span>
          <h3 class="text-base font-bold text-white">Target Penerima Broadcast</h3>
        </div>
        <div class="px-3 py-1 rounded-full bg-emerald-500/10 border border-emerald-500/20 text-emerald-400 text-xs font-bold flex items-center gap-1.5">
          <Users class="w-3.5 h-3.5" />
          <span>Estimasi {{ estimatedAudienceCount }} Penerima</span>
        </div>
      </div>

      <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
        <label 
          :class="[
            'p-3.5 rounded-xl border cursor-pointer transition flex flex-col justify-between',
            form.target_type === 'all_users' ? 'bg-emerald-500/10 border-emerald-500/40 text-white' : 'bg-[#090d0b] border-[#1f2e26] text-gray-400 hover:text-white'
          ]"
        >
          <div class="flex items-center justify-between mb-2">
            <span class="text-xs font-bold">Semua Pengguna</span>
            <input type="radio" v-model="form.target_type" value="all_users" class="accent-emerald-500" />
          </div>
          <p class="text-[11px] text-gray-400">Kirim ke seluruh database pengguna terdaftar aktif.</p>
        </label>

        <label 
          :class="[
            'p-3.5 rounded-xl border cursor-pointer transition flex flex-col justify-between',
            form.target_type === 'subscription_status' ? 'bg-emerald-500/10 border-emerald-500/40 text-white' : 'bg-[#090d0b] border-[#1f2e26] text-gray-400 hover:text-white'
          ]"
        >
          <div class="flex items-center justify-between mb-2">
            <span class="text-xs font-bold">Status Langganan</span>
            <input type="radio" v-model="form.target_type" value="subscription_status" class="accent-emerald-500" />
          </div>
          <p class="text-[11px] text-gray-400">Filter berdasarkan status Pro Member, Trial, dll.</p>
        </label>

        <label 
          :class="[
            'p-3.5 rounded-xl border cursor-pointer transition flex flex-col justify-between',
            form.target_type === 'role' ? 'bg-emerald-500/10 border-emerald-500/40 text-white' : 'bg-[#090d0b] border-[#1f2e26] text-gray-400 hover:text-white'
          ]"
        >
          <div class="flex items-center justify-between mb-2">
            <span class="text-xs font-bold">Berdasarkan Role</span>
            <input type="radio" v-model="form.target_type" value="role" class="accent-emerald-500" />
          </div>
          <p class="text-[11px] text-gray-400">Filter berdasarkan role pengguna atau mitra.</p>
        </label>

        <label 
          :class="[
            'p-3.5 rounded-xl border cursor-pointer transition flex flex-col justify-between',
            form.target_type === 'manual_list' ? 'bg-emerald-500/10 border-emerald-500/40 text-white' : 'bg-[#090d0b] border-[#1f2e26] text-gray-400 hover:text-white'
          ]"
        >
          <div class="flex items-center justify-between mb-2">
            <span class="text-xs font-bold">Input Email Manual</span>
            <input type="radio" v-model="form.target_type" value="manual_list" class="accent-emerald-500" />
          </div>
          <p class="text-[11px] text-gray-400">Tentukan daftar alamat email spesifik secara manual.</p>
        </label>
      </div>

      <!-- Specific Filters based on target_type -->
      <div v-if="form.target_type === 'subscription_status'" class="p-4 bg-[#090d0b] rounded-xl border border-[#1f2e26] space-y-2">
        <span class="text-xs font-semibold text-gray-300 block">Pilih Status Langganan:</span>
        <div class="flex flex-wrap gap-4">
          <label v-for="status in ['active', 'trial', 'expired', 'cancelled']" :key="status" class="flex items-center gap-2 text-xs text-gray-300 cursor-pointer">
            <input type="checkbox" :value="status" v-model="form.target_criteria.statuses" class="accent-emerald-500 rounded" />
            <span class="capitalize">{{ status }}</span>
          </label>
        </div>
      </div>

      <!-- Role Selection Filter (Database Roles) -->
      <div v-if="form.target_type === 'role'" class="p-4 sm:p-5 bg-[#090d0b] rounded-xl border border-[#1f2e26] space-y-3">
        <div class="flex items-center justify-between">
          <div class="flex items-center gap-2">
            <span class="text-xs font-semibold text-gray-200">Pilih Role Pengguna di Database:</span>
            <span class="px-2 py-0.5 rounded-full bg-emerald-500/10 border border-emerald-500/20 text-emerald-400 text-[11px] font-mono">
              {{ form.target_criteria.roles.length }} Role Dipilih
            </span>
          </div>
          <span class="text-[11px] text-gray-400 hidden sm:inline">Pilih satu atau lebih role sasaran</span>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2.5">
          <label 
            v-for="role in computedRoles" 
            :key="role.id" 
            :class="[
              'p-3 rounded-xl border cursor-pointer transition flex items-start gap-3 select-none',
              form.target_criteria.roles.includes(role.id) 
                ? 'bg-emerald-500/10 border-emerald-500/40 text-white shadow-sm' 
                : 'bg-[#121815] border-[#1f2e26] text-gray-400 hover:text-white hover:border-[#2f4438]'
            ]"
          >
            <input 
              type="checkbox" 
              :value="role.id" 
              v-model="form.target_criteria.roles" 
              class="accent-emerald-500 rounded mt-0.5 w-4 h-4 cursor-pointer" 
            />
            <div class="flex flex-col min-w-0">
              <div class="flex items-center gap-1.5 flex-wrap">
                <span class="text-xs font-bold font-mono text-emerald-400">{{ role.id }}</span>
                <span class="text-xs font-semibold text-gray-200">({{ role.label }})</span>
              </div>
              <span class="text-[11px] text-gray-400 mt-0.5 leading-tight line-clamp-2">{{ role.description }}</span>
            </div>
          </label>
        </div>
      </div>

      <!-- Manual List Input (Chips + Type & Add) -->
      <div v-if="form.target_type === 'manual_list'" class="p-4 sm:p-5 bg-[#090d0b] rounded-xl border border-[#1f2e26] space-y-4">
        <div class="flex items-center justify-between">
          <div class="flex items-center gap-2">
            <span class="text-xs font-semibold text-gray-200">Daftar Email Penerima Manual</span>
            <span class="px-2 py-0.5 rounded-full bg-emerald-500/10 border border-emerald-500/20 text-emerald-400 text-[11px] font-mono font-medium">
              {{ (form.target_criteria.selected_emails || []).length }} Email
            </span>
          </div>
          <button 
            v-if="(form.target_criteria.selected_emails || []).length > 0"
            type="button" 
            @click="clearAllManualEmails"
            class="text-[11px] text-rose-400 hover:text-rose-300 flex items-center gap-1 transition cursor-pointer"
          >
            <Trash2 class="w-3 h-3" />
            <span>Hapus Semua</span>
          </button>
        </div>

        <!-- Input Bar with Add Button -->
        <div class="space-y-1.5">
          <div class="flex items-center gap-2">
            <div class="relative flex-1">
              <Mail class="w-4 h-4 text-gray-500 absolute left-3 top-1/2 -translate-y-1/2" />
              <input 
                v-model="newEmailInput"
                type="email"
                placeholder="Ketik email lalu tekan Enter (contoh: investor@domain.com)..."
                @keydown="handleEmailKeydown"
                @paste="handleEmailPaste"
                class="w-full bg-[#121815] border border-[#1f2e26] rounded-xl pl-9 pr-3.5 py-2.5 text-xs text-white placeholder-gray-500 focus:outline-none focus:border-emerald-500 transition shadow-inner font-mono"
              />
            </div>
            <button 
              type="button"
              @click="addManualEmails(newEmailInput)"
              class="px-4 py-2.5 bg-emerald-600 hover:bg-emerald-500 text-white rounded-xl text-xs font-semibold flex items-center gap-1.5 transition shadow-md active:scale-95 shrink-0 cursor-pointer"
            >
              <Plus class="w-3.5 h-3.5" />
              <span>Tambah</span>
            </button>
          </div>
          <p v-if="emailInputError" class="text-[11px] text-rose-400 font-medium">{{ emailInputError }}</p>
          <p class="text-[11px] text-gray-400">
            💡 <strong>Tips:</strong> Anda bisa mem-paste langsung puluhan email sekaligus yang dipisahkan oleh koma, spasi, atau baris baru.
          </p>
        </div>

        <!-- Tags / Chips List -->
        <div 
          v-if="(form.target_criteria.selected_emails || []).length > 0" 
          class="max-h-56 overflow-y-auto pr-1 flex flex-wrap gap-2 p-3 bg-[#121815] border border-[#1f2e26] rounded-xl"
        >
          <div 
            v-for="(email, idx) in form.target_criteria.selected_emails" 
            :key="email + idx"
            class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-emerald-500/10 border border-emerald-500/20 text-emerald-300 text-xs font-mono group hover:border-emerald-500/40 transition"
          >
            <span>{{ email }}</span>
            <button 
              type="button"
              @click="removeManualEmail(idx)"
              class="w-4 h-4 rounded-full hover:bg-rose-500/20 hover:text-rose-400 flex items-center justify-center text-gray-400 transition ml-0.5 cursor-pointer"
              title="Hapus email"
            >
              <X class="w-3 h-3" />
            </button>
          </div>
        </div>

        <div v-else class="py-6 text-center border border-dashed border-[#1f2e26] rounded-xl bg-[#121815]/50">
          <Mail class="w-7 h-7 text-gray-600 mx-auto mb-2" />
          <p class="text-xs text-gray-400 font-medium">Belum ada email yang ditambahkan</p>
          <p class="text-[11px] text-gray-400">Ketik satu per satu atau paste langsung daftar email target Anda di atas.</p>
        </div>
      </div>
    </div>
  </div>
</template>
