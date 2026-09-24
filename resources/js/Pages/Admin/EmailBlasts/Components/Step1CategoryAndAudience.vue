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
  BarChart3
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
  }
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

      <div v-if="form.target_type === 'role'" class="p-4 bg-[#090d0b] rounded-xl border border-[#1f2e26] space-y-2">
        <span class="text-xs font-semibold text-gray-300 block">Pilih Role Pengguna:</span>
        <div class="flex flex-wrap gap-4">
          <label v-for="role in ['admin', 'analyst', 'user', 'mitra']" :key="role" class="flex items-center gap-2 text-xs text-gray-300 cursor-pointer">
            <input type="checkbox" :value="role" v-model="form.target_criteria.roles" class="accent-emerald-500 rounded" />
            <span class="capitalize">{{ role }}</span>
          </label>
        </div>
      </div>

      <div v-if="form.target_type === 'manual_list'" class="p-4 bg-[#090d0b] rounded-xl border border-[#1f2e26] space-y-2">
        <span class="text-xs font-semibold text-gray-300 block">Masukkan Alamat Email (Pisahkan dengan koma atau baris baru):</span>
        <textarea 
          v-model="form.target_criteria.raw_emails" 
          rows="3" 
          placeholder="investor1@example.com, member2@example.com"
          class="w-full bg-[#121815] border border-[#1f2e26] rounded-lg p-2.5 text-xs text-white focus:outline-none focus:border-emerald-500 resize-none font-mono"
        ></textarea>
      </div>
    </div>
  </div>
</template>
