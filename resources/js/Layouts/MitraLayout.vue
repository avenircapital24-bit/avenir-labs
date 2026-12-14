<script setup>
import { ref, computed, watch } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import Swal from 'sweetalert2';
import { 
  LayoutDashboard, 
  FileText,
  LibraryBig,
  User, 
  Menu, 
  X, 
  LogOut, 
  ChevronDown,
  Search,
  ChevronLeft,
  ChevronRight,
  ExternalLink
} from '@lucide/vue';

const page = usePage();
const user = page.props.auth.user;
const isVerifiedMitra = computed(() => Boolean(page.props.auth?.user?.partner?.is_verified));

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
    items: [
      { name: 'Dashboard', href: route('mitra.dashboard'), icon: LayoutDashboard, current: route().current('mitra.dashboard') },
    ]
  },
  {
    title: 'CONTENT',
    items: [
      { name: 'Artikel Edukasi', href: route('mitra.articles.index'), icon: FileText, current: route().current('mitra.articles.*'), requiresVerified: true },
      { name: 'Katalog Riset', href: route('mitra.researches.index'), icon: LibraryBig, current: route().current('mitra.researches.*'), requiresVerified: true },
    ]
  },
  {
    title: 'PROFILE',
    items: [
      { name: 'Profile Mitra', href: route('mitra.profile'), icon: User, current: route().current('mitra.profile'), requiresVerified: true },
    ]
  }
];

const logout = () => {
  router.post(route('logout'));
};

function showVerificationPopup(message = null) {
  Swal.fire({
    title: 'Menunggu Verifikasi Mitra',
    text: message || 'Akses tab ini tersedia setelah admin memverifikasi akun Mitra Anda.',
    icon: 'warning',
    confirmButtonText: 'Mengerti',
    background: '#121614',
    color: '#cbd5e1'
  });
}

function handleNavigationClick(event, item) {
  if (item.requiresVerified && !isVerifiedMitra.value) {
    event.preventDefault();
    isSidebarOpen.value = false;
    showVerificationPopup();
  }
}

watch(
  () => page.props.flash?.warning,
  (warning) => {
    if (warning) showVerificationPopup(warning);
  },
  { immediate: true }
);
</script>

<template>
  <div class="mitra-workspace min-h-screen bg-[#090b0a] text-slate-100 font-sans antialiased relative overflow-hidden">
    <!-- Mobile Sidebar Backdrop -->
    <div 
      v-if="isSidebarOpen" 
      @click="isSidebarOpen = false" 
      class="fixed inset-0 z-40 bg-[#090b0a]/80 lg:hidden transition-opacity"
    ></div>

    <!-- Sidebar for Mobile and Desktop -->
    <aside 
      :class="[
        isSidebarOpen ? 'translate-x-0' : '-translate-x-full lg:translate-x-0',
        isSidebarCollapsed ? 'lg:w-20' : 'lg:w-72',
        'fixed top-0 bottom-0 left-0 z-50 w-72 bg-[#121614] border-r border-emerald-950/20 transition-all duration-300 ease-in-out lg:fixed flex flex-col justify-between'
      ]"
    >
      <div>
        <!-- Sidebar Header / Logo -->
        <div :class="[isSidebarCollapsed ? 'lg:px-2 lg:justify-center' : 'px-6 justify-between', 'flex items-center h-20 border-b border-emerald-950/20']">
          <Link :href="route('mitra.dashboard')" class="flex items-center gap-3">
            <img src="/images/logo-navbar-light.png" :class="[isSidebarCollapsed ? 'h-4' : 'h-6', 'w-auto object-contain transition-all dark:hidden']" alt="AvenirLabs" />
            <img src="/images/logo-navbar-dark.png" :class="[isSidebarCollapsed ? 'h-4' : 'h-6', 'hidden w-auto object-contain transition-all dark:block']" alt="AvenirLabs" />
            <div v-if="!isSidebarCollapsed" class="transition-opacity duration-300">
              <h1 class="text-xs font-bold tracking-tight text-white uppercase">Mitra Panel</h1>
            </div>
          </Link>
          <button 
            @click="isSidebarOpen = false" 
            class="p-2 text-slate-400 rounded-lg hover:bg-slate-800 hover:text-white lg:hidden"
          >
            <X class="w-5 h-5" />
          </button>
        </div>

        <!-- Navigation Links -->
        <nav class="px-3 py-6 space-y-6 overflow-y-auto">
          <div v-for="group in navigationGroups" :key="group.title">
            <h3 v-if="!isSidebarCollapsed" class="px-4 text-[10px] font-black tracking-widest text-emerald-600/70 uppercase mb-2">
              {{ group.title }}
            </h3>
            <div class="space-y-1.5">
              <Link 
                v-for="item in group.items" 
                :key="item.name" 
                :href="item.href"
                @click.capture="handleNavigationClick($event, item)"
                :class="[
                  item.current 
                    ? 'bg-gradient-to-r from-emerald-600/15 to-emerald-600/5 text-emerald-400 border-l-4 border-emerald-500' 
                    : 'text-slate-450 hover:bg-emerald-900/55 hover:text-slate-200 border-l-4 border-transparent',
                  isSidebarCollapsed ? 'lg:justify-center lg:px-0' : 'px-4',
                  'group flex items-center py-3.5 text-sm font-semibold rounded-r-xl transition-all duration-300'
                ]"
                :title="isSidebarCollapsed ? item.name : ''"
              >
                <component 
                  :is="item.icon" 
                  :class="[
                    item.current ? 'text-emerald-400' : 'text-slate-500 group-hover:text-slate-350',
                    isSidebarCollapsed ? 'lg:mr-0' : 'mr-3',
                    'h-5 w-5 flex-shrink-0 transition-transform duration-300 group-hover:scale-105'
                  ]" 
                />
                <span :class="[isSidebarCollapsed ? 'lg:hidden' : 'block', 'whitespace-nowrap']">{{ item.name }}</span>
              </Link>
            </div>
          </div>
        </nav>
      </div>

      <!-- Sidebar Footer / Template Owner & Profile -->
      <div :class="[isSidebarCollapsed ? 'lg:p-2' : 'p-4', 'border-t border-emerald-950/20 bg-[#121614]/50']">
        <!-- Template Owner & Collapse Toggle Row -->
        <div :class="[isSidebarCollapsed ? 'lg:px-0 lg:justify-center' : 'px-2 justify-between', 'mb-4 flex items-center text-xxs text-slate-500 font-bold uppercase tracking-wider transition-opacity duration-300']">
          <div v-if="!isSidebarCollapsed" class="flex items-center gap-1">
            <Link href="/" class="inline-flex items-center gap-1.5 text-emerald-400 hover:text-emerald-300 transition-colors normal-case">
              <ExternalLink class="h-3.5 w-3.5" />
              Lihat Situs
            </Link>
          </div>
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
      <header class="flex items-center justify-between h-20 px-6 md:px-8 border-b border-emerald-950/20 bg-[#121614]/40 backdrop-blur sticky top-0 z-30">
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
              class="w-full bg-[#090b0a] border border-[#090b0a] rounded-xl pl-10 pr-4 py-2.5 text-xs text-slate-250 placeholder-slate-550 focus:outline-none focus:border-emerald-500 focus:ring-1 focus:ring-emerald-500 transition-colors"
            />
            <span class="absolute right-3.5 top-1/2 -translate-y-1/2 px-1.5 py-0.5 bg-slate-800 text-[10px] font-bold text-slate-500 rounded border border-slate-700">
              /
            </span>
          </div>
        </div>

        <!-- Right Header Elements -->
        <div class="flex items-center gap-2 sm:gap-4 lg:gap-6">
          <Link
            href="/"
            class="inline-flex min-h-10 items-center gap-2 rounded-xl border border-emerald-500/25 bg-emerald-600/10 px-3 text-xs font-bold text-emerald-400 transition-colors hover:border-emerald-400/50 hover:bg-emerald-600/20 hover:text-emerald-300"
            aria-label="Lihat situs utama Avenir"
          >
            <ExternalLink class="h-4 w-4" />
            <span class="hidden sm:inline">Lihat Situs</span>
          </Link>

          <!-- Profile dropdown -->
          <div class="relative">
            <button 
              @click="isUserMenuOpen = !isUserMenuOpen"
              class="flex items-center gap-2.5 px-3 py-2 rounded-xl hover:bg-[#121614] border border-transparent hover:border-emerald-950/20 transition-all text-slate-200"
            >
              <div class="w-7 h-7 rounded-lg bg-emerald-600/10 border border-emerald-500/20 text-emerald-450 font-bold flex items-center justify-center text-xs overflow-hidden">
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
              class="absolute right-0 mt-2 w-48 rounded-2xl bg-[#121614] border border-emerald-950/20 shadow-xl shadow-slate-950/50 py-1.5 z-20 overflow-hidden transform origin-top-right transition-all"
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
      <main class="flex-1 p-6 md:p-8 bg-[#090b0a]/60">
        <!-- Toast Notification Alert if session contains flash success/error -->
        <div v-if="$page.props.flash?.success" class="mb-6 p-4 bg-emerald-600/10 border border-emerald-500/20 text-emerald-400 rounded-xl flex items-center justify-between">
          <div class="flex items-center gap-2">
            <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
            <span class="text-sm font-medium">{{ $page.props.flash.success }}</span>
          </div>
        </div>
        <div v-if="$page.props.flash?.error" class="mb-6 p-4 bg-rose-600/10 border border-rose-500/20 text-rose-400 rounded-xl flex items-center justify-between">
          <div class="flex items-center gap-2">
            <span class="w-2 h-2 rounded-full bg-rose-500"></span>
            <span class="text-sm font-medium">{{ $page.props.flash.error }}</span>
          </div>
        </div>

        <slot />
      </main>
    </div>
  </div>
</template>

<style>
html[data-theme='light'] .mitra-workspace {
  --mitra-bg: var(--brand-paper);
  --mitra-surface: var(--brand-surface);
  --mitra-soft: var(--brand-soft);
  --mitra-border: var(--brand-border);
  --mitra-ink: var(--brand-ink);
  --mitra-muted: var(--brand-muted);
  background: var(--mitra-bg) !important;
  color: var(--mitra-ink);
}

html[data-theme='light'] .mitra-workspace [class*="bg-[#090b0a]"],
html[data-theme='light'] .mitra-workspace [class*="bg-[#0a0d0b]"],
html[data-theme='light'] .mitra-workspace [class*="bg-[#121614]"],
html[data-theme='light'] .mitra-workspace [class*="bg-slate-900"],
html[data-theme='light'] .mitra-workspace [class*="bg-slate-800"],
html[data-theme='light'] .mitra-workspace [class*="bg-slate-700"] {
  background: var(--mitra-surface) !important;
}

html[data-theme='light'] .mitra-workspace [class*="border-emerald-950"],
html[data-theme='light'] .mitra-workspace [class*="border-slate-800"],
html[data-theme='light'] .mitra-workspace [class*="border-slate-700"],
html[data-theme='light'] .mitra-workspace [class*="border-white/"] {
  border-color: var(--mitra-border) !important;
}

html[data-theme='light'] .mitra-workspace [class~="text-white"]:not(a):not(button),
html[data-theme='light'] .mitra-workspace [class*="text-slate-100"]:not(a):not(button),
html[data-theme='light'] .mitra-workspace [class*="text-slate-200"]:not(a):not(button),
html[data-theme='light'] .mitra-workspace [class*="text-slate-300"]:not(a):not(button),
html[data-theme='light'] .mitra-workspace [class*="text-slate-250"]:not(a):not(button) {
  color: var(--mitra-ink) !important;
}

html[data-theme='light'] .mitra-workspace [class*="text-slate-400"],
html[data-theme='light'] .mitra-workspace [class*="text-slate-500"],
html[data-theme='light'] .mitra-workspace [class*="text-slate-550"],
html[data-theme='light'] .mitra-workspace [class*="text-slate-600"] {
  color: var(--mitra-muted) !important;
}

html[data-theme='light'] .mitra-workspace [class*="text-emerald-300"],
html[data-theme='light'] .mitra-workspace [class*="text-emerald-400"],
html[data-theme='light'] .mitra-workspace [class*="text-emerald-450"] {
  color: var(--brand-emerald) !important;
}

html[data-theme='light'] .mitra-workspace input,
html[data-theme='light'] .mitra-workspace select,
html[data-theme='light'] .mitra-workspace textarea,
html[data-theme='light'] .mitra-workspace .quill-wrapper .ql-toolbar.ql-snow,
html[data-theme='light'] .mitra-workspace .quill-wrapper .ql-container.ql-snow,
html[data-theme='light'] .mitra-workspace .quill-wrapper .ql-editor {
  background: var(--mitra-surface) !important;
  border-color: var(--mitra-border) !important;
  color: var(--mitra-ink) !important;
}

html[data-theme='light'] .mitra-workspace .quill-wrapper .ql-editor p,
html[data-theme='light'] .mitra-workspace .quill-wrapper .ql-editor span,
html[data-theme='light'] .mitra-workspace .quill-wrapper .ql-editor div,
html[data-theme='light'] .mitra-workspace .quill-wrapper .ql-editor li,
html[data-theme='light'] .mitra-workspace .quill-wrapper .ql-editor font,
html[data-theme='light'] .mitra-workspace .quill-wrapper .ql-editor h1,
html[data-theme='light'] .mitra-workspace .quill-wrapper .ql-editor h2,
html[data-theme='light'] .mitra-workspace .quill-wrapper .ql-editor h3,
html[data-theme='light'] .mitra-workspace .quill-wrapper .ql-editor h4 {
  color: var(--mitra-ink) !important;
}

html[data-theme='light'] .mitra-workspace .quill-wrapper .ql-stroke {
  stroke: var(--mitra-muted) !important;
}

html[data-theme='light'] .mitra-workspace .quill-wrapper .ql-fill {
  fill: var(--mitra-muted) !important;
}

html[data-theme='light'] .mitra-workspace .quill-wrapper .ql-picker,
html[data-theme='light'] .mitra-workspace .quill-wrapper .ql-picker-label,
html[data-theme='light'] .mitra-workspace .quill-wrapper .ql-picker-options {
  background: var(--mitra-surface) !important;
  border-color: var(--mitra-border) !important;
  color: var(--mitra-ink) !important;
}

html[data-theme='light'] .mitra-workspace .quill-wrapper .ql-editor table,
html[data-theme='light'] .mitra-workspace .quill-wrapper .ql-editor table td,
html[data-theme='light'] .mitra-workspace .quill-wrapper .ql-editor table th,
html[data-theme='light'] .mitra-workspace .quill-wrapper .ql-editor .custom-table-wrapper {
  background: var(--mitra-surface) !important;
  border-color: var(--mitra-border) !important;
  color: var(--mitra-ink) !important;
}

html[data-theme='light'] .mitra-workspace .mobile-card-table tbody tr {
  background: var(--mitra-surface) !important;
  border-color: var(--mitra-border) !important;
}

html[data-theme='light'] .mitra-workspace .mobile-card-table td::before {
  color: var(--mitra-muted) !important;
}

html[data-theme='light'] .mitra-workspace a[class*="bg-emerald-"],
html[data-theme='light'] .mitra-workspace button[class*="bg-emerald-"],
html[data-theme='light'] .mitra-workspace a[class*="bg-rose-"],
html[data-theme='light'] .mitra-workspace button[class*="bg-rose-"],
html[data-theme='light'] .mitra-workspace a[class*="bg-amber-"],
html[data-theme='light'] .mitra-workspace button[class*="bg-amber-"] {
  color: #ffffff !important;
}
</style>
