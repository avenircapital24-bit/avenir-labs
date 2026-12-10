<script setup>
import { ref, watch, computed } from 'vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import DataTable from '@/Components/DataTable.vue';
import { Head, router } from '@inertiajs/vue3';
import { Users, Trash2, FileSpreadsheet, Clock, Crown, UserX, ShieldCheck } from 'lucide-vue-next';
import Swal from 'sweetalert2';
import Multiselect from '@vueform/multiselect';
import '@vueform/multiselect/themes/default.css';

const props = defineProps({
  users: Object,
  availableRoles: Array,
  filters: Object,
  tabCounts: {
    type: Object,
    default: () => ({})
  }
});

const tabs = [
  { key: 'subscriber_active', label: 'Subscriber', description: 'Paket berbayar yang masih aktif', icon: Crown },
  { key: 'free', label: 'Gratis', description: 'Belum pernah memakai trial atau premium', icon: Users },
  { key: 'trial_active', label: 'Trial', description: 'Akses uji coba yang masih berjalan', icon: Clock },
  { key: 'non_active', label: 'Non aktif', description: 'Trial atau premium yang telah berakhir', icon: UserX },
];

const activeTab = ref(props.filters?.tab || 'subscriber_active');

const packageLabels = {
  bundle_bulan: 'Pro + Platinum (Bulanan)',
  bundle_tahun: 'Pro + Platinum (Tahunan)',
  plat_bulan: 'Platinum (Bulanan)',
  plat_tahun: 'Platinum (Tahunan)',
  pro_bulan: 'Pro (Bulanan)',
  pro_tahun: 'Pro (Tahunan)',
};

const headersMap = {
  subscriber_active: [
    { text: 'Subscriber', value: 'name' },
    { text: 'Role', value: 'roles' },
    { text: 'Aktivasi', value: 'email_verified_at' },
    { text: 'Paket & periode', value: 'subscription_package' },
    { text: 'Akses hingga', value: 'subscription_ends_at' },
    { text: 'No HP', value: 'phone_number' },
    { text: 'Grup WA', value: 'wa_group_joined_at' },
    { text: 'Bergabung', value: 'created_at', type: 'date' }
  ],
  free: [
    { text: 'Pengguna', value: 'name' },
    { text: 'Role', value: 'roles' },
    { text: 'Aktivasi', value: 'email_verified_at' },
    { text: 'Status akses', value: 'access_status' },
    { text: 'No HP', value: 'phone_number' },
    { text: 'Grup WA', value: 'wa_group_joined_at' },
    { text: 'Bergabung', value: 'created_at', type: 'date' }
  ],
  trial_active: [
    { text: 'Pengguna', value: 'name' },
    { text: 'Role', value: 'roles' },
    { text: 'Aktivasi', value: 'email_verified_at' },
    { text: 'Mulai trial', value: 'trial_started_at' },
    { text: 'Berakhir', value: 'subscription_ends_at' },
    { text: 'No HP', value: 'phone_number' },
    { text: 'Grup WA', value: 'wa_group_joined_at' },
    { text: 'Bergabung', value: 'created_at', type: 'date' }
  ],
  non_active: [
    { text: 'Pengguna', value: 'name' },
    { text: 'Role', value: 'roles' },
    { text: 'Aktivasi', value: 'email_verified_at' },
    { text: 'Akses terakhir', value: 'subscription_package' },
    { text: 'Berakhir', value: 'subscription_ends_at' },
    { text: 'No HP', value: 'phone_number' },
    { text: 'Grup WA', value: 'wa_group_joined_at' },
    { text: 'Bergabung', value: 'created_at', type: 'date' }
  ]
};

const headers = computed(() => headersMap[activeTab.value] || headersMap.subscriber_active);

const selectedItems = ref([]);
const filterActivation = ref(props.filters?.activation || 'all');
const filterPackageTier = ref(props.filters?.package_tier || 'all');
const filterPeriod = ref(props.filters?.period || 'all');
const sortBy = ref(props.filters?.sort || 'newest');

const activationOptions = [
    { value: 'all', label: 'Semua Aktivasi' },
    { value: 'verified', label: 'Aktif' },
    { value: 'unverified', label: 'Belum Aktif' }
];

const packageTierOptions = [
  { value: 'all', label: 'Semua paket' },
  { value: 'pro', label: 'Pro' },
  { value: 'premium', label: 'Premium' },
  { value: 'bundle', label: 'Bundle' },
];

const periodOptions = [
  { value: 'all', label: 'Semua periode' },
  { value: 'monthly', label: 'Bulanan' },
  { value: 'yearly', label: 'Tahunan' },
];

const sortOptions = [
  { value: 'newest', label: 'Terbaru bergabung' },
  { value: 'package', label: 'Paket A–Z' },
  { value: 'period', label: 'Periode terpendek' },
  { value: 'expiry', label: 'Akses segera berakhir' },
];

const activeTabDetail = computed(() => tabs.find((tab) => tab.key === activeTab.value) || tabs[0]);

const formatDate = (value) => value
  ? new Intl.DateTimeFormat('id-ID', { day: 'numeric', month: 'short', year: 'numeric' }).format(new Date(value))
  : null;

const daysRemaining = (value) => {
  if (!value) return null;
  const difference = new Date(value).getTime() - Date.now();
  const days = Math.ceil(difference / 86_400_000);
  if (days < 0) return `${Math.abs(days)} hari lalu`;
  if (days === 0) return 'Berakhir hari ini';
  return `${days} hari lagi`;
};

const packageName = (item) => {
  if (item.subscription_package_id === 'trial') return 'Trial gratis';
  return item.subscription_package_name || packageLabels[item.subscription_package_id] || 'Premium';
};

const packagePeriod = (item) => {
  if (item.subscription_package_id === 'trial') return '7 hari akses penuh';
  if (item.subscription_period_text) return item.subscription_period_text;
  if (item.subscription_duration_days) return `${item.subscription_duration_days} hari`;
  return 'Akses premium';
};

const packageTier = (item) => {
  const packageId = item.subscription_package_id || '';
  if (packageId.startsWith('bundle_')) return 'Bundle';
  if (packageId.startsWith('plat_')) return 'Premium';
  if (packageId.startsWith('pro_')) return 'Pro';
  if (packageId === 'trial') return 'Trial';
  return 'Premium';
};

const packageTierClass = (item) => ({
  Pro: 'bg-sky-500/10 text-sky-300 border-sky-400/25',
  Premium: 'bg-amber-500/10 text-amber-300 border-amber-400/25',
  Bundle: 'bg-emerald-500/15 text-emerald-300 border-emerald-400/30',
  Trial: 'bg-violet-500/10 text-violet-300 border-violet-400/25',
}[packageTier(item)] || 'bg-slate-800 text-slate-300 border-slate-700');

const trialStartDate = (item) => {
  if (item.trial_started_at) return item.trial_started_at;
  if (!item.subscription_ends_at) return null;

  const startedAt = new Date(item.subscription_ends_at);
  startedAt.setDate(startedAt.getDate() - 7);
  return startedAt;
};

const currentParams = (search = props.filters?.search || '') => ({
  search,
  tab: activeTab.value,
  activation: filterActivation.value,
  package_tier: filterPackageTier.value,
  period: filterPeriod.value,
  sort: sortBy.value,
});

const switchTab = (tab) => {
  activeTab.value = tab;
  selectedItems.value = [];
  router.get(
    route('admin.users.index'),
    currentParams(),
    { preserveState: true, preserveScroll: true, replace: true }
  );
};

const handleSearch = (searchQuery) => {
  router.get(
    route('admin.users.index'),
    currentParams(searchQuery),
    { preserveState: true, preserveScroll: true, replace: true }
  );
};

watch([filterActivation, filterPackageTier, filterPeriod, sortBy], () => {
  handleSearch(props.filters?.search || '');
});

const handleExport = () => {
  const params = new URLSearchParams();
  if (props.filters?.search) params.append('search', props.filters.search);
  if (activeTab.value) params.append('tab', activeTab.value);
  if (filterActivation.value && filterActivation.value !== 'all') params.append('activation', filterActivation.value);
  if (filterPackageTier.value && filterPackageTier.value !== 'all') params.append('package_tier', filterPackageTier.value);
  if (filterPeriod.value && filterPeriod.value !== 'all') params.append('period', filterPeriod.value);
  if (sortBy.value && sortBy.value !== 'newest') params.append('sort', sortBy.value);

  const url = route('admin.users.export') + (params.toString() ? '?' + params.toString() : '');
  window.open(url, '_blank');
};

const handleToggleActivation = async (item) => {
  const isCurrentlyActive = !!item.email_verified_at;
  const actionText = isCurrentlyActive ? 'menonaktifkan' : 'mengaktifkan';
  const confirmButtonText = isCurrentlyActive ? 'Ya, Nonaktifkan' : 'Ya, Aktifkan!';

  const result = await Swal.fire({
    title: 'Konfirmasi Aktivasi',
    text: `Apakah Anda yakin ingin ${actionText} akun user "${item.name}"?`,
    icon: 'question',
    showCancelButton: true,
    confirmButtonColor: isCurrentlyActive ? '#ef4444' : '#10b981',
    cancelButtonColor: '#64748b',
    confirmButtonText: confirmButtonText,
    cancelButtonText: 'Batal',
    background: '#121614',
    color: '#cbd5e1'
  });

  if (result.isConfirmed) {
    router.put(route('admin.users.toggle-activation', item.id), {}, {
      preserveScroll: true
    });
  }
};

const handleChangeRole = async (item) => {
  const currentRole = item.roles?.[0] || '';
  const inputOptions = Object.fromEntries(
    (props.availableRoles || []).map((role) => [role, role.replaceAll('_', ' ')])
  );

  const result = await Swal.fire({
    title: `Ubah role ${item.name}`,
    text: `Role saat ini: ${currentRole || 'belum ditetapkan'}`,
    input: 'select',
    inputOptions,
    inputValue: currentRole,
    inputPlaceholder: 'Pilih role',
    showCancelButton: true,
    confirmButtonColor: '#10b981',
    cancelButtonColor: '#64748b',
    confirmButtonText: 'Simpan role',
    cancelButtonText: 'Batal',
    background: '#121614',
    color: '#cbd5e1',
    inputValidator: (value) => !value && 'Pilih role untuk pengguna ini.'
  });

  if (result.isConfirmed && result.value && result.value !== currentRole) {
    router.put(route('admin.users.update-role', item.id), { role: result.value }, {
      preserveScroll: true
    });
  }
};

const handleEditPhone = async (item) => {
  const result = await Swal.fire({
    title: `No HP / WhatsApp (${item.name})`,
    input: 'text',
    inputValue: item.phone_number || '',
    inputPlaceholder: 'Contoh: 081234567890 atau 6281234567890',
    showCancelButton: true,
    confirmButtonColor: '#10b981',
    cancelButtonColor: '#64748b',
    confirmButtonText: 'Simpan',
    cancelButtonText: 'Batal',
    background: '#121614',
    color: '#cbd5e1',
  });

  if (result.isConfirmed) {
    router.post(
      `/admin/users/${item.id}/update-phone`,
      { phone_number: result.value ?? '' },
      { preserveScroll: true }
    );
  }
};

const handleDelete = async (item) => {
  const result = await Swal.fire({
    title: 'Konfirmasi Hapus',
    text: `Apakah Anda yakin ingin menghapus user "${item.name}"?`,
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
    router.delete(route('admin.users.destroy', item.id));
  }
};

const handleBulkDelete = async () => {
  if (selectedItems.value.length === 0) return;
  const result = await Swal.fire({
    title: 'Konfirmasi Hapus Massal',
    text: `Apakah Anda yakin ingin menghapus ${selectedItems.value.length} user yang dipilih?`,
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
    router.delete(route('admin.users.bulk-destroy'), {
      data: { ids: selectedItems.value },
      onSuccess: () => {
        selectedItems.value = [];
      }
    });
  }
};
</script>

<template>
  <Head title="Kelola User Subscriber" />

  <AdminLayout>
    <div class="space-y-6 pb-12">
      <!-- Header -->
      <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4 border-b border-emerald-950/30 pb-4">
        <div>
          <h2 class="text-2xl font-extrabold tracking-tight text-white flex items-center gap-2">
            <Users class="w-6 h-6 text-emerald-500" />
            Kelola akses pengguna
          </h2>
          <p class="text-sm text-slate-400 mt-1">Pantau paket, periode akses, dan status setiap akun dalam satu tabel.</p>
        </div>

        <div class="flex w-full items-center justify-between gap-3 sm:w-auto sm:justify-start">
          <button
            @click="handleExport"
            class="inline-flex items-center gap-2 px-4 py-2 bg-emerald-600 hover:bg-emerald-500 text-white font-semibold text-xs rounded-lg transition-all shadow-lg shadow-emerald-600/20 active:scale-95 cursor-pointer"
            title="Export Data Terfilter ke File Excel"
          >
            <FileSpreadsheet class="w-4 h-4" />
            Export Excel
          </button>

          <div class="px-3 py-1.5 bg-emerald-500/10 border border-emerald-500/20 text-emerald-400 font-mono font-bold text-xs rounded-lg">
            {{ users.total }} USERS
          </div>
        </div>
      </div>

      <!-- Tabs -->
      <div class="grid grid-cols-2 gap-1 bg-[#090b0a] border border-emerald-950/30 rounded-xl p-1.5 sm:flex sm:w-fit">
        <button
          v-for="tab in tabs"
          :key="tab.key"
          @click="switchTab(tab.key)"
          class="inline-flex min-w-0 items-center justify-center gap-1.5 px-2.5 py-2 text-xs font-bold rounded-lg transition-all cursor-pointer sm:gap-2 sm:px-3.5"
          :class="activeTab === tab.key
            ? 'bg-emerald-600/20 text-emerald-400 shadow-sm'
            : 'text-slate-400 hover:text-slate-200 hover:bg-emerald-900/20'"
        >
          <component :is="tab.icon" class="w-3.5 h-3.5" />
          {{ tab.label }}
          <span class="min-w-5 px-1.5 py-0.5 rounded-md text-[10px] font-mono text-center"
            :class="activeTab === tab.key ? 'bg-emerald-400/15 text-emerald-300' : 'bg-slate-800/70 text-slate-400'"
          >{{ tabCounts[tab.key] || 0 }}</span>
        </button>
      </div>

      <div class="flex items-center gap-2 text-xs text-slate-400 -mt-3 px-1">
        <component :is="activeTabDetail.icon" class="w-3.5 h-3.5 text-emerald-500" />
        <span>{{ activeTabDetail.description }}</span>
      </div>

      <!-- DataTable -->
      <DataTable
        :items="users.data"
        :headers="headers"
        :pagination="users.links"
        :server-search="true"
        :initial-search="filters?.search || ''"
        mobile-card
        selectable
        v-model:selectedItems="selectedItems"
        search-placeholder="Cari nama, email, atau no HP..."
        @search="handleSearch"
        @delete="handleDelete"
      >
        <template #cell(email_verified_at)="{ item }">
          <button
            @click="handleToggleActivation(item)"
            type="button"
            class="inline-flex items-center gap-1.5 px-2.5 py-1 text-[11px] font-bold rounded-md transition-all cursor-pointer border shadow-sm active:scale-95"
            :class="item.email_verified_at
              ? 'bg-emerald-500/10 text-emerald-400 border-emerald-500/30 hover:bg-emerald-500/20'
              : 'bg-amber-500/10 text-amber-400 border-amber-500/30 hover:bg-amber-500/20'"
            :title="item.email_verified_at ? 'Klik untuk menonaktifkan akun' : 'Klik untuk mengaktifkan akun (bila URL aktivasi kadalwarsa)'"
          >
            <span class="w-1.5 h-1.5 rounded-full" :class="item.email_verified_at ? 'bg-emerald-400 shadow-sm shadow-emerald-400' : 'bg-amber-400 animate-pulse'"></span>
            <span>{{ item.email_verified_at ? 'Aktif' : 'Belum Aktif' }}</span>
          </button>
        </template>

        <template #cell(name)="{ item }">
          <div class="min-w-0 sm:min-w-[13rem]">
            <div class="font-semibold text-slate-100 leading-tight">{{ item.name }}</div>
            <div class="mt-1 text-xs text-slate-500 truncate max-w-[15rem]">{{ item.email }}</div>
          </div>
        </template>

        <template #cell(roles)="{ item }">
          <div v-if="item.roles?.length" class="flex flex-wrap gap-1">
            <span
              v-for="role in item.roles"
              :key="role"
              class="inline-flex rounded-md border border-emerald-500/20 bg-emerald-500/10 px-2 py-0.5 text-[10px] font-bold text-emerald-300"
            >
              {{ role.replaceAll('_', ' ') }}
            </span>
          </div>
          <span v-else class="text-xs text-slate-500">Belum ada role</span>
        </template>

        <template #cell(subscription_package)="{ item }">
          <div>
            <div class="flex items-center gap-1.5">
              <span class="inline-flex px-1.5 py-0.5 text-[10px] font-bold tracking-wide rounded border" :class="packageTierClass(item)">
                {{ packageTier(item) }}
              </span>

            </div>
            <div class="mt-1 text-[11px] text-slate-500">{{ packagePeriod(item) }}</div>
          </div>
        </template>

        <template #cell(subscription_ends_at)="{ item }">
          <div v-if="item.subscription_ends_at" class="tabular-nums">
            <div class="text-sm font-medium text-slate-200">{{ formatDate(item.subscription_ends_at) }}</div>
            <div class="mt-1 text-[11px]" :class="daysRemaining(item.subscription_ends_at)?.includes('lagi') ? 'text-emerald-400' : 'text-rose-400'">
              {{ daysRemaining(item.subscription_ends_at) }}
            </div>
          </div>
          <span v-else class="text-xs font-medium text-emerald-400">Akses tanpa batas</span>
        </template>

        <template #cell(trial_started_at)="{ item }">
          <div v-if="trialStartDate(item)">
            <div class="text-sm text-slate-200">{{ formatDate(trialStartDate(item)) }}</div>
            <div class="mt-1 text-[11px] text-slate-500">Trial 7 hari</div>
          </div>
          <span v-else class="text-slate-500">—</span>
        </template>

        <template #cell(access_status)>
          <span class="inline-flex px-2 py-0.5 text-[10px] font-bold rounded-md bg-slate-800 text-slate-300 border border-slate-700">Akses gratis</span>
        </template>

        <template #cell(phone_number)="{ item }">
          <button
            type="button"
            @click="handleEditPhone(item)"
            class="inline-flex items-center gap-1.5 text-xs text-slate-300 hover:text-emerald-400 transition-colors cursor-pointer"
            title="Klik untuk isi / ubah No HP"
          >
            <span>{{ item.phone_number || '+ Isi No HP' }}</span>
          </button>
        </template>

        <template #cell(wa_group_joined_at)="{ item }">
          <button
            type="button"
            @click="router.post(`/admin/users/${item.id}/toggle-wa-group`, {}, { preserveScroll: true })"
            :title="item.wa_group_joined_at ? `Sudah Gabung (${item.wa_group_joined_at}) - klik untuk ubah` : 'Belum gabung - klik untuk tandai Sudah Gabung'"
            :class="item.wa_group_joined_at
              ? 'inline-flex items-center gap-1 rounded-full bg-emerald-500/15 border border-emerald-500/30 px-2.5 py-0.5 text-[11px] font-semibold text-emerald-400 hover:bg-emerald-500/25 cursor-pointer transition-colors'
              : 'inline-flex items-center rounded-full bg-amber-500/10 border border-amber-500/25 px-2.5 py-0.5 text-[11px] font-medium text-amber-300 hover:bg-amber-500/20 cursor-pointer transition-colors'"
          >
            {{ item.wa_group_joined_at ? 'Sudah Gabung' : 'Belum' }}
          </button>
        </template>

        <template #actions="{ item }">
          <div class="flex items-center justify-end gap-2">
            <button
              @click="handleChangeRole(item)"
              class="inline-flex items-center gap-1.5 whitespace-nowrap rounded-lg border border-emerald-500/25 bg-emerald-500/10 px-2.5 py-2 text-xs font-semibold text-emerald-300 transition-colors hover:bg-emerald-500/20"
              title="Ubah role"
              aria-label="Ubah role pengguna"
            >
              <ShieldCheck class="h-4 w-4" />
              <span>Ubah role</span>
            </button>
            <button
              v-if="!item.roles?.includes('admin')"
              @click="handleDelete(item)"
              class="p-2 text-rose-400 hover:bg-rose-600/10 rounded-lg transition-colors"
              title="Hapus"
            >
              <Trash2 class="w-4 h-4" />
            </button>
            <span v-else class="text-emerald-500/50 text-[10px] font-bold tracking-wider px-2">PROTECTED</span>
          </div>
        </template>

        <template #actions-header>
          <div class="grid w-full grid-cols-2 gap-2 md:flex md:w-auto md:flex-wrap md:items-center md:gap-2">
            <div class="z-20 w-full md:w-[145px]">
              <Multiselect
                v-model="filterPackageTier"
                :options="packageTierOptions"
                :searchable="false"
                class="w-full text-sm"
              />
            </div>
            <div class="z-20 w-full md:w-[155px]">
              <Multiselect
                v-model="filterPeriod"
                :options="periodOptions"
                :searchable="false"
                class="w-full text-sm"
              />
            </div>
            <div class="z-20 w-full md:w-[150px]">
              <Multiselect
                v-model="filterActivation"
                :options="activationOptions"
                :searchable="false"
                placeholder="Filter Aktivasi"
                class="w-full text-sm"
              />
            </div>
            <div class="z-20 w-full md:w-[185px]">
              <Multiselect
                v-model="sortBy"
                :options="sortOptions"
                :searchable="false"
                class="w-full text-sm"
              />
            </div>
          </div>
          <button
            v-if="selectedItems.length > 0"
            @click="handleBulkDelete"
            class="inline-flex items-center px-4 py-2 bg-rose-600 hover:bg-rose-700 text-sm font-semibold text-white rounded-lg shadow-lg shadow-rose-600/20 transition-all cursor-pointer"
          >
            <Trash2 class="w-4 h-4 mr-1.5" />
            Hapus {{ selectedItems.length }}
          </button>
        </template>
      </DataTable>

    </div>
  </AdminLayout>
</template>

<style>
.multiselect {
  --ms-bg: #090b0a;
  --ms-bg-disabled: #121614;
  --ms-border-color: rgba(6, 78, 59, 0.4);
  --ms-border-width: 1px;
  --ms-border-color-active: #10b981;
  --ms-radius: 0.5rem;
  --ms-dropdown-bg: #121614;
  --ms-dropdown-border-color: rgba(6, 78, 59, 0.4);
  --ms-option-bg-pointed: rgba(16, 185, 129, 0.1);
  --ms-option-bg-selected: #059669;
  --ms-option-bg-selected-pointed: #047857;
  --ms-option-color-pointed: #e2e8f0;
  --ms-option-color-selected: #ffffff;
  --ms-font-color: #cbd5e1;
  --ms-empty-color: #64748b;
  --ms-caret-color: #94a3b8;
  --ms-clear-color: #94a3b8;
  --ms-spinner-color: #10b981;
  --ms-placeholder-color: #64748b;
}

.multiselect-dropdown {
  overflow-y: auto;
  z-index: 50;
}
</style>
