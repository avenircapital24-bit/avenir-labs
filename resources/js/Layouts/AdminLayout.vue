<script setup>
import { ref, watch, onMounted, computed } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import Swal from 'sweetalert2';
import {
  LayoutDashboard,
  Settings as SettingsIcon,
  FileText,
  Newspaper,
  Users,
  Menu,
  X,
  LogOut,
  Layers,
  LibraryBig,
  ChevronDown,
  Search,
  Server,
  ChevronLeft,
  ChevronRight,
  CreditCard,
  UserCheck,
  Bell,
  BrainCircuit,
  Globe,
  Activity,
  Database,
  TrendingUp,
  ShieldAlert,
  Coins,
  Building2,
  Upload,
  FileSpreadsheet,
  Download,
  Mail
} from '@lucide/vue';
import axios from 'axios';

const page = usePage();
const user = page.props.auth.user;
const unreadIdxReportsCount = computed(() => page.props.admin_unread_idx_reports_count || 0);

const isNotificationsOpen = ref(false);
const recentIdxReports = ref([]);

const fetchRecentUnread = async () => {
  try {
    const res = await axios.get(route('admin.idx-financial-reports.recent-unread'));
    recentIdxReports.value = res.data.reports || [];
  } catch (e) {
    console.error(e);
  }
};

const toggleNotifications = () => {
  isNotificationsOpen.value = !isNotificationsOpen.value;
  if (isNotificationsOpen.value) {
    fetchRecentUnread();
  }
};

const showToast = (icon, title, text) => {
    let defaultTitle = 'Berhasil';
    if (icon === 'error') defaultTitle = 'Error';
    else if (icon === 'info') defaultTitle = 'Informasi';
    else if (icon === 'warning') defaultTitle = 'Peringatan';

    Swal.mixin({
        toast: true,
        position: 'top-end',
        showConfirmButton: false,
        timer: 4000,
        timerProgressBar: true,
        background: '#121614',
        color: '#f1f5f9',
        didOpen: (toast) => {
            toast.addEventListener('mouseenter', Swal.stopTimer)
            toast.addEventListener('mouseleave', Swal.resumeTimer)
        }
    }).fire({
        icon: icon,
        title: title || defaultTitle,
        text: text
    });
};

onMounted(() => {
    if (page.props.flash?.success) showToast('success', null, page.props.flash.success);
    if (page.props.flash?.error) showToast('error', null, page.props.flash.error);
    if (page.props.flash?.info) showToast('info', 'Informasi', page.props.flash.info);
    if (page.props.flash?.warning) showToast('warning', 'Peringatan', page.props.flash.warning);
});

watch(() => page.props.flash, (flash) => {
    if (flash?.success) showToast('success', null, flash.success);
    if (flash?.error) showToast('error', null, flash.error);
    if (flash?.info) showToast('info', 'Informasi', flash.info);
    if (flash?.warning) showToast('warning', 'Peringatan', flash.warning);
}, { deep: true });

const isSidebarOpen = ref(false);
const isSidebarCollapsed = ref(false);
const isUserMenuOpen = ref(false);

const avatarLoadFailed = ref(false);

const userAvatarUrl = computed(() => {
    if (!user) return null;
    if (user.profile_photo_url && !user.profile_photo_url.includes('favicon.png')) {
        return user.profile_photo_url;
    }
    if (user.profile_photo_path) {
        if (user.profile_photo_path.startsWith('http://') || user.profile_photo_path.startsWith('https://')) {
            return user.profile_photo_path;
        }
        return '/storage/' + user.profile_photo_path.replace(/^\/+/, '');
    }
    return null;
});

const hasCustomAvatar = computed(() => {
    return !avatarLoadFailed.value && !!userAvatarUrl.value;
});

const userInitial = computed(() => {
    return user?.name ? user.name.trim().charAt(0).toUpperCase() : 'U';
});

const navigationGroups = [
  {
    title: 'MAIN MENU',
    roles: ['admin', 'tim_internal'],
    items: [
      { name: 'Dashboard', href: route('admin.dashboard'), icon: LayoutDashboard, current: route().current('admin.dashboard') },
    ]
  },
  {
    title: 'CONTENT MANAGEMENT',
    roles: ['admin', 'tim_internal'],
    items: [
      { name: 'Order Desk', href: route('admin.order-desk.index'), icon: TrendingUp, current: route().current('admin.order-desk.*'), external: true },
      { name: 'AI Usage & Logs', href: route('admin.ai-usage.index'), icon: BrainCircuit, current: route().current('admin.ai-usage.*') },
      { name: 'Desk Brief', href: route('admin.desk-brief.index'), icon: Activity, current: route().current('admin.desk-brief.index') || route().current('admin.desk-brief.edit') },
      { name: 'Data Makro', href: route('admin.macro.index'), icon: Activity, current: route().current('admin.macro.*') },
      { name: 'Ownership Intel', href: route('admin.desk-brief.ownership.index'), icon: Database, current: route().current('admin.desk-brief.ownership.*') },
      { name: 'Rekap Sinyal Konsensus', href: route('admin.watchlist-recap.index'), icon: FileSpreadsheet, current: route().current('admin.watchlist-recap.*') },
      { name: 'Katalog Riset', href: route('admin.katalog-riset.index'), icon: FileText, current: route().current('admin.katalog-riset.*') },
      { name: 'News (Berita Pasar)', href: route('admin.news.index'), icon: Newspaper, current: route().current('admin.news.*') },
      { name: 'Artikel Edukasi', href: route('admin.articles.index'), icon: LibraryBig, current: route().current('admin.articles.*') },
    ]
  },
  // {
  //   title: 'AVENIR AI ENGINES',
  //   roles: ['admin', 'tim_internal'],
  //   items: [
  //     { name: 'Research AI', href: route('admin.research-generator.index'), icon: BrainCircuit, current: route().current('admin.research-generator.*') },
  //     { name: 'News AI Generator', href: route('admin.news-generator.index'), icon: Globe, current: route().current('admin.news-generator.*') },
  //     { name: 'AI Logs (Audit)', href: route('admin.ai-logs.index'), icon: Activity, current: route().current('admin.ai-logs.*'), roles: ['admin'] },
  //     { name: 'Activity Logs', href: route('admin.activity-logs.index'), icon: ShieldAlert, current: route().current('admin.activity-logs.*'), roles: ['admin'] },
  //   ]
  // },
  {
    title: 'COMMUNITY & FINANCE',
    roles: ['admin'],
    items: [
      { name: 'Paket Langganan', href: route('admin.packages.index'), icon: CreditCard, current: route().current('admin.packages.*') },
      { name: 'Pembayaran', href: route('admin.payments.index'), icon: CreditCard, current: route().current('admin.payments.*') },
      { name: 'Pool Mitra', href: route('admin.pool.index'), icon: Coins, current: route().current('admin.pool.*') },
      { name: 'Mitra Analis', href: route('admin.mitra.index'), icon: UserCheck, current: route().current('admin.mitra.*') },
      { name: 'Tim Internal', href: route('admin.tim-internal.index'), icon: Users, current: route().current('admin.tim-internal.*') },
      { name: 'Subscriber', href: route('admin.users.index'), icon: Users, current: route().current('admin.users.*') },
      { name: 'Email Marketing', href: route('admin.email-blasts.index'), icon: Mail, current: route().current('admin.email-blasts.*'), roles: ['admin', 'tim_internal'] },
      // { name: 'Notifikasi & Blast', href: route('admin.notifications.index'), icon: Bell, current: route().current('admin.notifications.*') },
    ]
  },
    {
    title: 'IDX MONITORING',
    roles: ['admin', 'tim_internal'],
    items: [
      { name: 'Lapkeu IDX', href: route('admin.idx-financial-reports.index'), icon: FileSpreadsheet, current: route().current('admin.idx-financial-reports.*') },
    ]
  },
  {
    title: 'SYSTEM & CMS',
    roles: ['admin', 'tim_internal'],
    items: [
      { name: 'Emiten Hub', href: route('admin.emitens.index'), icon: TrendingUp, current: route().current('admin.emitens.*'), roles: ['admin'] },
      { name: 'Master Emiten', href: route('admin.master-stock.index'), icon: Building2, current: route().current('admin.master-stock.*'), roles: ['admin'] },
      { name: 'EOD Uploads', href: route('admin.eod-uploads.index'), icon: Upload, current: route().current('admin.eod-uploads.*'), roles: ['admin', 'tim_internal'] },
      { name: 'Financial Ratios', href: route('admin.financial-ratios.index'), icon: Database, current: route().current('admin.financial-ratios.*'), roles: ['admin', 'tim_internal'] },
      { name: 'Kurs Valuta (USD/IDR)', href: route('admin.exchange-rates.index'), icon: Coins, current: route().current('admin.exchange-rates.*'), roles: ['admin'] },
      { name: 'MCP & Sektor Engine', href: route('admin.mcp-connector.index'), icon: BrainCircuit, current: route().current('admin.mcp-connector.*'), roles: ['admin', 'tim_internal'] },
      { name: 'Web Settings', href: route('admin.settings.index'), icon: SettingsIcon, current: route().current('admin.settings.index'), roles: ['admin'] },
    ]
  }
];

const hasRole = (allowedRoles) => {
  if (!allowedRoles) return true;
  if (user.roles && Array.isArray(user.roles)) {
    return user.roles.some(r => allowedRoles.includes(r.name));
  }
  return false;
};

const filteredNavigationGroups = navigationGroups.filter(group => hasRole(group.roles)).map(group => {
  return {
    ...group,
    items: group.items.filter(item => hasRole(item.roles))
  };
});

const logout = () => {
  router.post(route('logout'));
};
</script>

<template>
  <div class="admin-layout min-h-screen bg-[#08110D] text-slate-100 font-sans antialiased relative overflow-hidden">
    <!-- Mobile Sidebar Backdrop -->
    <div
      v-if="isSidebarOpen"
      @click="isSidebarOpen = false"
      class="fixed inset-0 z-40 bg-[#08110D]/80 lg:hidden transition-opacity"
    ></div>

    <!-- Sidebar for Mobile and Desktop -->
    <aside
      :class="[
        isSidebarOpen ? 'translate-x-0' : '-translate-x-full lg:translate-x-0',
        isSidebarCollapsed ? 'lg:w-20' : 'lg:w-72',
        'fixed top-0 bottom-0 left-0 z-50 w-72 bg-[#14241C] border-r border-[#263F32] transition-all duration-300 ease-in-out lg:fixed flex flex-col justify-between'
      ]"
    >
      <div class="flex flex-col flex-1 overflow-hidden">
        <!-- Sidebar Header / Logo -->
        <div :class="[isSidebarCollapsed ? 'lg:px-2 lg:justify-center' : 'px-6 justify-between', 'flex items-center h-20 border-b border-[#263F32] shrink-0']">
          <Link :href="route('admin.dashboard')" class="flex items-center gap-3">
            <img src="/images/logo-navbar-dark.png" :class="[isSidebarCollapsed ? 'h-4' : 'h-6', 'w-auto object-contain transition-all']" alt="AvenirLabs" />
            <div v-if="!isSidebarCollapsed" class="transition-opacity duration-300">
              <h1 class="admin-brand-title text-xs font-bold tracking-tight text-white uppercase">Admin Panel</h1>
            </div>
          </Link>
          <button
            @click="isSidebarOpen = false"
            class="p-2 text-slate-400 rounded-lg hover:bg-slate-800 hover:text-white lg:hidden"
          >
            <X class="w-5 h-5" />
          </button>
        </div>

        <nav class="admin-sidebar-nav flex-1 px-3 py-6 space-y-6 overflow-y-auto custom-scrollbar">
          <div v-for="group in filteredNavigationGroups" :key="group.title">
            <h3 v-if="!isSidebarCollapsed" class="admin-sidebar-section-title px-4 text-[10px] font-black tracking-widest text-[#5CD69C]/75 uppercase mb-2">
              {{ group.title }}
            </h3>
            <div class="space-y-1.5">
              <template v-for="item in group.items" :key="item.name">
                <a
                  v-if="item.external"
                  :href="item.href"
                  :class="[
                    item.current
                      ? 'bg-[#1C3327] text-[#5CD69C] border-l-4 border-[#5CD69C]'
                      : 'text-slate-450 hover:bg-[#1C3327]/60 hover:text-slate-200 border-l-4 border-transparent',
                    isSidebarCollapsed ? 'lg:justify-center lg:px-0' : 'px-4',
                    'admin-sidebar-menu-link group flex items-center py-3.5 text-sm font-semibold rounded-r-xl transition-all duration-300'
                  ]"
                  :title="isSidebarCollapsed ? item.name : ''"
                >
                  <component
                    :is="item.icon"
                    :class="[
                      item.current ? 'text-[#5CD69C]' : 'text-slate-500 group-hover:text-slate-350',
                      isSidebarCollapsed ? 'lg:mr-0' : 'mr-3',
                      'h-5 w-5 flex-shrink-0 transition-transform duration-300 group-hover:scale-105'
                    ]"
                  />
                  <span :class="[isSidebarCollapsed ? 'lg:hidden' : 'block', 'whitespace-nowrap']">{{ item.name }}</span>
                </a>
                <Link
                  v-else
                  :href="item.href"
                  :class="[
                    item.current
                      ? 'bg-[#1C3327] text-[#5CD69C] border-l-4 border-[#5CD69C]'
                      : 'text-slate-450 hover:bg-[#1C3327]/60 hover:text-slate-200 border-l-4 border-transparent',
                    isSidebarCollapsed ? 'lg:justify-center lg:px-0' : 'px-4',
                    'admin-sidebar-menu-link group flex items-center py-3.5 text-sm font-semibold rounded-r-xl transition-all duration-300'
                  ]"
                  :title="isSidebarCollapsed ? item.name : ''"
                >
                  <component
                    :is="item.icon"
                    :class="[
                      item.current ? 'text-[#5CD69C]' : 'text-slate-500 group-hover:text-slate-350',
                      isSidebarCollapsed ? 'lg:mr-0' : 'mr-3',
                      'h-5 w-5 flex-shrink-0 transition-transform duration-300 group-hover:scale-105'
                    ]"
                  />
                  <span :class="[isSidebarCollapsed ? 'lg:hidden' : 'block', 'whitespace-nowrap']">{{ item.name }}</span>
                </Link>
              </template>
            </div>
          </div>
        </nav>
      </div>

      <!-- Sidebar Footer / Template Owner & Profile -->
      <div :class="[isSidebarCollapsed ? 'lg:p-2' : 'p-4', 'border-t border-[#263F32] bg-[#14241C]/80']">
        <!-- Collapse Toggle Row -->
        <div :class="[isSidebarCollapsed ? 'lg:px-0 lg:justify-center' : 'px-2 justify-end', 'mb-4 flex items-center transition-opacity duration-300']">
          <!-- Collapse Toggle for Desktop -->
          <div class="hidden lg:block">
            <button
              @click="isSidebarCollapsed = !isSidebarCollapsed"
              class="p-1.5 bg-slate-900 hover:bg-slate-800 border border-slate-800 rounded-lg text-slate-400 hover:text-white transition-colors cursor-pointer"
            >
              <ChevronLeft v-if="!isSidebarCollapsed" class="w-4 h-4" />
              <ChevronRight v-else class="w-4 h-4" />
            </button>
          </div>
        </div>

        <div :class="[isSidebarCollapsed ? 'lg:px-0 lg:justify-center' : 'px-2 gap-3', 'flex items-center pt-3 border-t border-emerald-950/20']">
          <div class="w-10 h-10 rounded-full bg-slate-800 flex items-center justify-center font-bold text-emerald-450 border border-slate-700 shrink-0 overflow-hidden">
            <img v-if="hasCustomAvatar" :src="userAvatarUrl" :alt="user.name" class="w-full h-full object-cover" @error="avatarLoadFailed = true" />
            <span v-else>{{ userInitial }}</span>
          </div>
          <div :class="[isSidebarCollapsed ? 'lg:hidden' : 'block', 'flex-1 min-w-0 transition-opacity duration-300']">
            <p class="text-sm font-semibold text-slate-200 truncate">{{ user.name }}</p>
            <p class="text-xs text-slate-550 truncate">{{ user.email }}</p>
          </div>
          <button
            :class="[isSidebarCollapsed ? 'lg:hidden' : 'block']"
            @click="logout"
            title="Keluar"
            class="p-2 text-slate-500 rounded-lg hover:bg-slate-900 hover:text-rose-400 transition-colors"
          >
            <LogOut class="w-5 h-5" />
          </button>
        </div>
      </div>
    </aside>

    <!-- Main Content Wrapper -->
    <div
      :class="[
        isSidebarCollapsed ? 'lg:pl-20' : 'lg:pl-72',
        'flex flex-col min-h-screen transition-all duration-300 ease-in-out'
      ]"
    >
      <!-- Top header bar (Sticky Glassmorphic) -->
      <header class="flex items-center justify-between h-20 px-6 md:px-8 border-b border-[#263F32] bg-[#14241C]/60 backdrop-blur sticky top-0 z-30">
        <div class="flex items-center gap-6 flex-1 max-w-md">
          <button
            @click="isSidebarOpen = true"
            class="p-2 text-slate-400 rounded-lg hover:bg-slate-800 hover:text-white lg:hidden"
          >
            <Menu class="w-6 h-6" />
          </button>

          <!-- Floating search bar -->
          <div class="relative w-full hidden sm:block">
            <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-500">
              <Search class="w-4 h-4" />
            </span>
            <input
              type="text"
              placeholder="Ketik '/' untuk mencari..."
              class="w-full bg-[#08110D] border border-[#263F32] rounded-xl pl-10 pr-4 py-2.5 text-xs text-slate-250 placeholder-slate-550 focus:outline-none focus:border-[#5CD69C] focus:ring-1 focus:ring-[#5CD69C] transition-colors"
            />
            <span class="absolute right-3.5 top-1/2 -translate-y-1/2 px-1.5 py-0.5 bg-slate-800 text-[10px] font-bold text-slate-500 rounded border border-slate-700">
              /
            </span>
          </div>
        </div>

        <!-- Right Header Elements -->
        <div class="flex items-center gap-2 sm:gap-3">
          <!-- IDX Financial Reports Notification Bell Dropdown -->
          <div class="relative">
            <button
              @click="toggleNotifications"
              class="relative p-2 text-slate-400 hover:text-white hover:bg-slate-800 rounded-xl transition-colors cursor-pointer"
              title="Notifikasi Laporan Keuangan IDX"
              aria-label="Notifikasi Laporan Keuangan IDX"
            >
              <Bell class="w-5 h-5" />
              <span
                v-if="unreadIdxReportsCount > 0"
                class="absolute top-1.5 right-1.5 flex h-4 min-w-4 items-center justify-center rounded-full bg-amber-500 px-1 text-[9px] font-black text-slate-950 animate-pulse"
              >
                {{ unreadIdxReportsCount > 99 ? '99+' : unreadIdxReportsCount }}
              </span>
            </button>

            <!-- Dropdown Backdrop -->
            <div
              v-if="isNotificationsOpen"
              @click="isNotificationsOpen = false"
              class="fixed inset-0 z-40"
            ></div>

            <!-- Dropdown Popover -->
            <div
              v-if="isNotificationsOpen"
              class="absolute right-0 mt-2 w-80 sm:w-96 rounded-2xl bg-[#1C3327] border border-[#263F32] shadow-2xl shadow-slate-950/90 p-3 z-50 overflow-hidden transform origin-top-right transition-all"
            >
              <div class="flex items-center justify-between border-b border-[#263F32] pb-2.5 px-2">
                <div class="flex items-center gap-2">
                  <FileSpreadsheet class="w-4 h-4 text-[#5CD69C]" />
                  <h4 class="text-xs font-bold text-white uppercase tracking-wider">Lapkeu IDX Terbaru</h4>
                </div>
                <span v-if="unreadIdxReportsCount > 0" class="text-[10px] font-bold text-amber-400 bg-amber-500/10 border border-amber-500/20 px-2 py-0.5 rounded-md">
                  {{ unreadIdxReportsCount }} Baru
                </span>
              </div>

              <div class="py-2 max-h-72 overflow-y-auto space-y-1.5 custom-scrollbar">
                <div
                  v-for="rep in recentIdxReports"
                  :key="rep.id"
                  class="p-2.5 rounded-xl bg-[#08110D] border border-[#263F32] hover:border-[#5CD69C]/40 transition-colors flex items-start justify-between gap-2.5"
                >
                  <div class="min-w-0">
                    <div class="flex items-center gap-1.5">
                      <span class="font-mono text-[10px] font-black text-emerald-400 bg-emerald-500/10 px-1.5 py-0.5 rounded">
                        {{ rep.ticker }}
                      </span>
                      <span class="text-[10px] font-semibold text-slate-400">
                        {{ rep.period }} {{ rep.year }}
                      </span>
                    </div>
                    <p class="text-xs font-bold text-slate-200 truncate mt-1">{{ rep.emiten_name }}</p>
                  </div>
                  <a
                    v-if="rep.xlsx_file_url"
                    :href="rep.xlsx_file_url"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="shrink-0 p-1.5 bg-emerald-500/10 hover:bg-emerald-500 hover:text-white border border-emerald-500/25 rounded-lg text-emerald-400 text-[10px] font-bold inline-flex items-center gap-1 transition-colors"
                    title="Download XLSX"
                  >
                    <Download class="w-3 h-3" /> XLSX
                  </a>
                </div>

                <div v-if="recentIdxReports.length === 0" class="text-center py-6 text-slate-500 text-xs">
                  <p>Tidak ada laporan baru yang belum dibaca.</p>
                </div>
              </div>

              <div class="border-t border-emerald-950/30 pt-2 px-1">
                <Link
                  :href="route('admin.idx-financial-reports.index')"
                  @click="isNotificationsOpen = false"
                  class="w-full inline-flex items-center justify-center py-2 text-xs font-bold text-emerald-400 hover:text-emerald-300 hover:bg-emerald-500/10 rounded-xl transition-colors"
                >
                  Buka Monitoring Lapkeu IDX →
                </Link>
              </div>
            </div>
          </div>

          <!-- Compact return action: icon-only on small screens -->
          <Link
            :href="route('home')"
            title="Kembali ke halaman utama"
            aria-label="Kembali ke halaman utama"
            class="group inline-flex h-9 items-center gap-2 rounded-lg border border-[#5CD69C]/25 bg-[#1C3327]/70 px-2.5 text-xs font-semibold text-[#ECF3EE] transition-all duration-200 hover:-translate-y-px hover:border-[#5CD69C]/50 hover:bg-[#1C3327] hover:text-[#5CD69C] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#5CD69C]/70 active:translate-y-0 active:scale-[0.98] sm:px-3"
          >
            <Globe class="h-4 w-4 shrink-0 text-[#5CD69C] transition-transform duration-200 group-hover:-rotate-6" />
            <span class="hidden md:inline">View Site</span>
          </Link>

          <!-- Server Status Indicator -->
          <div class="hidden lg:flex items-center gap-2 px-3 py-1.5 bg-emerald-500/10 border border-emerald-500/25 rounded-full text-[10px] font-bold text-[#34D399] uppercase tracking-wider">
            <span class="w-1.5 h-1.5 bg-[#34D399] rounded-full animate-ping"></span>
            Server: Online
          </div>

          <!-- Profile dropdown -->
          <div class="relative">
            <button
              @click="isUserMenuOpen = !isUserMenuOpen"
              class="flex items-center gap-2.5 px-3 py-2 rounded-xl hover:bg-[#1C3327] border border-transparent hover:border-[#263F32] transition-all text-slate-200"
            >
              <div class="w-7 h-7 rounded-lg bg-[#1C3327] border border-[#5CD69C]/30 text-[#5CD69C] font-bold flex items-center justify-center text-xs overflow-hidden">
                <img v-if="hasCustomAvatar" :src="userAvatarUrl" :alt="user.name" class="w-full h-full object-cover" @error="avatarLoadFailed = true" />
                <span v-else>{{ userInitial }}</span>
              </div>
              <span class="text-xs font-semibold hidden md:inline-block">{{ user.name }}</span>
              <ChevronDown class="w-4 h-4 text-slate-500 transition-transform duration-200" :class="{ 'rotate-180': isUserMenuOpen }" />
            </button>
            <div
              v-if="isUserMenuOpen"
              @click="isUserMenuOpen = false"
              class="fixed inset-0 z-10"
            ></div>
            <div
              v-if="isUserMenuOpen"
              class="absolute right-0 mt-2 w-48 rounded-2xl bg-[#1C3327] border border-[#263F32] shadow-xl shadow-slate-950/50 py-1.5 z-20 overflow-hidden transform origin-top-right transition-all"
            >
              <Link
                :href="route('profile.edit')"
                class="block px-4 py-2.5 text-xs font-semibold text-slate-350 hover:bg-slate-900 transition-colors"
              >
                Profile Settings
              </Link>
              <button
                @click="logout"
                class="w-full text-left block px-4 py-2.5 text-xs font-bold text-rose-400 hover:bg-slate-900 transition-colors border-t border-slate-850"
              >
                Sign Out
              </button>
            </div>
          </div>
        </div>
      </header>

      <!-- Main Panel Page -->
      <main class="flex-1 p-6 md:p-8 bg-[#08110D]/70">
        <slot />
      </main>
    </div>
  </div>
</template>

<style>
.custom-scrollbar::-webkit-scrollbar {
    width: 4px;
}
.custom-scrollbar::-webkit-scrollbar-track {
    background: transparent;
}
.custom-scrollbar::-webkit-scrollbar-thumb {
    background: color-mix(in srgb, var(--brand-muted) 24%, transparent);
    border-radius: 4px;
}
.custom-scrollbar::-webkit-scrollbar-thumb:hover {
    background: color-mix(in srgb, var(--brand-muted) 38%, transparent);
}
.custom-scrollbar {
    scrollbar-width: thin;
    scrollbar-color: color-mix(in srgb, var(--brand-muted) 24%, transparent) transparent;
}

.scrollbar-hide::-webkit-scrollbar {
    display: none;
}
.scrollbar-hide {
    -ms-overflow-style: none;
    scrollbar-width: none;
}

@media (max-width: 767px) {
    .admin-brand-title {
        font-size: 15px !important;
    }

    .admin-sidebar-section-title {
        font-size: 12px !important;
    }

    .admin-sidebar-menu-link {
        font-size: 9.75px !important;
    }
}
</style>
