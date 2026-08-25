<script setup>
import { ref, watch, computed } from 'vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import DataTable from '@/Components/DataTable.vue';
import { Head, router } from '@inertiajs/vue3';
import { Users, Trash2, FileSpreadsheet, Download, CheckCircle2, AlertCircle } from 'lucide-vue-next';
import Swal from 'sweetalert2';
import Multiselect from '@vueform/multiselect';
import '@vueform/multiselect/themes/default.css';

const props = defineProps({
  users: Object,
  availableRoles: Array,
  filters: Object
});

const headers = [
  { text: 'Nama', value: 'name' },
  { text: 'Email', value: 'email' },
  { text: 'Aktivasi', value: 'email_verified_at' },
  { text: 'Jabatan / Posisi', value: 'position' },
  { text: 'Status Sub', value: 'is_subscriber' },
  { text: 'Masa Aktif', value: 'subscription_ends_at', type: 'date' },
  { text: 'No HP', value: 'phone_number' },
  { text: 'Role', value: 'roles' },
  { text: 'Daftar Sejak', value: 'created_at', type: 'date' }
];

const selectedItems = ref([]);
const filterRole = ref(props.filters?.role || 'all');
const filterStatus = ref(props.filters?.status || 'all');
const filterActivation = ref(props.filters?.activation || 'all');

const roleOptions = computed(() => {
    return [
        { value: 'all', label: 'Semua Role' },
        ...props.availableRoles.map(r => ({ value: r, label: r }))
    ];
});

const statusOptions = [
    { value: 'all', label: 'Semua Sub' },
    { value: 'subscriber', label: 'Premium (Subscriber)' },
    { value: 'non_subscriber', label: 'Standard (Non-Subscriber)' }
];

const activationOptions = [
    { value: 'all', label: 'Semua Aktivasi' },
    { value: 'verified', label: 'Aktif' },
    { value: 'unverified', label: 'Belum Aktif' }
];

const handleSearch = (searchQuery) => {
  router.get(
    route('admin.users.index'),
    { 
      search: searchQuery, 
      role: filterRole.value, 
      status: filterStatus.value,
      activation: filterActivation.value
    },
    { preserveState: true, preserveScroll: true, replace: true }
  );
};

watch([filterRole, filterStatus, filterActivation], () => {
  handleSearch(props.filters?.search || '');
});

const handleExport = () => {
  const params = new URLSearchParams();
  if (props.filters?.search) params.append('search', props.filters.search);
  if (filterRole.value && filterRole.value !== 'all') params.append('role', filterRole.value);
  if (filterStatus.value && filterStatus.value !== 'all') params.append('status', filterStatus.value);
  if (filterActivation.value && filterActivation.value !== 'all') params.append('activation', filterActivation.value);
  
  const url = route('admin.users.export') + (params.toString() ? '?' + params.toString() : '');
  window.open(url, '_blank');
};

const updateRole = (userId, role) => {
  if (confirm(`Apakah Anda yakin ingin mengubah role user ini menjadi ${role}?`)) {
    router.put(route('admin.users.update-role', userId), { role: role }, {
      preserveScroll: true
    });
  }
};

const updatePosition = (userId, position) => {
  router.put(route('admin.users.update-position', userId), { position: position }, {
    preserveScroll: true
  });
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
            User Subscriber
          </h2>
          <p class="text-sm text-slate-400 mt-1">Daftar semua pengguna terdaftar, status aktivasi akun, status berlangganan, dan ekspor data ke Excel.</p>
        </div>
        
        <div class="flex items-center gap-3">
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

      <!-- DataTable -->
      <DataTable 
        :items="users.data" 
        :headers="headers" 
        :pagination="users.links"
        :server-search="true"
        :initial-search="filters?.search || ''"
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

        <template #cell(position)="{ item }">
          <input 
            type="text"
            :value="item.position || ''"
            @blur="updatePosition(item.id, $event.target.value)"
            @keyup.enter="$event.target.blur()"
            placeholder="Set Jabatan..."
            class="bg-[#090b0a] border border-emerald-950/50 text-slate-200 text-xs rounded-lg px-2 py-1 w-[140px] focus:outline-none focus:border-emerald-500"
          />
        </template>
        
        <template #cell(roles)="{ item }">
          <select 
            class="bg-[#090b0a] border border-emerald-950/50 text-slate-300 text-xs rounded-lg focus:ring-emerald-500 focus:border-emerald-500 block w-[120px] p-1.5"
            @change="updateRole(item.id, $event.target.value)"
            :disabled="item.roles.includes('admin')"
            :class="{'opacity-50 cursor-not-allowed': item.roles.includes('admin')}"
          >
            <option value="">-- Pilih Role --</option>
            <option v-for="role in availableRoles" :key="role" :value="role" :selected="item.roles.includes(role)">
              {{ role }}
            </option>
          </select>
        </template>
        
        <template #cell(is_subscriber)="{ item }">
            <span v-if="item.is_subscriber" class="px-2 py-0.5 text-[10px] font-bold rounded-md bg-emerald-500/20 text-emerald-400 border border-emerald-500/30">Premium</span>
            <span v-else class="px-2 py-0.5 text-[10px] font-bold rounded-md bg-blue-500/10 text-blue-400 border border-blue-500/30">Standard</span>
        </template>

        <template #cell(phone_number)="{ item }">
            {{ item.phone_number || '-' }}
        </template>

        <template #actions="{ item }">
          <div class="flex items-center justify-end gap-2">
            <button 
              v-if="!item.roles.includes('admin')"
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
          <div class="flex items-center gap-2 mr-2">
            <div class="w-[150px] z-20">
              <Multiselect
                v-model="filterActivation"
                :options="activationOptions"
                :searchable="false"
                placeholder="Filter Aktivasi"
                class="w-full text-sm"
              />
            </div>
            <div class="w-[160px] z-20">
              <Multiselect
                v-model="filterStatus"
                :options="statusOptions"
                :searchable="false"
                placeholder="Status Berlangganan"
                class="w-full text-sm"
              />
            </div>
            <div class="w-[150px] z-20">
              <Multiselect
                v-model="filterRole"
                :options="roleOptions"
                :searchable="true"
                placeholder="Filter Role"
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
