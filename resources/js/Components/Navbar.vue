<script setup>
import { Link, router, usePage } from '@inertiajs/vue3';
import { authStore } from '@/Stores/authStore';
import { ref, computed, onMounted, onBeforeUnmount, watch } from 'vue';

const props = defineProps({
  isSidebarCollapsed: {
    type: Boolean,
    default: false
  }
});

const emit = defineEmits(['toggleCollapse']);

const page = usePage();
const user = computed(() => page.props.auth?.user);
const notifications = computed(() => page.props.notifications ?? []);
const hasNotifications = computed(() => notifications.value.length > 0);

const hasRole = (roleName) => {
    return user.value?.roles?.some(r => r.name === roleName) || false;
};

const isAdmin = computed(() => hasRole('admin') || hasRole('tim_internal'));
const isMitra = computed(() => hasRole('mitra'));
const isEmailVerified = computed(() => {
    if (isAdmin.value) return true;
    return !!(user.value?.email_verified_at || user.value?.has_verified_email);
});

const dropdownOpen = ref(false);
const notifOpen = ref(false);
const isSidebarOpen = ref(false);
const notifRef = ref(null);
const userMenuRef = ref(null);

// Active URL Matching Helper
function isUrlActive(href) {
    if (!href) return false;
    const currentPath = page.url.split('?')[0].replace(/\/$/, '') || '/';
    const targetPath = href.split('?')[0].replace(/\/$/, '') || '/';

    if (targetPath === '/') {
        return currentPath === '/';
    }

    if (currentPath === targetPath) {
        return true;
    }

    if (targetPath === '/katalog' && (currentPath.startsWith('/katalog') || page.component === 'Katalog' || page.component === 'User/Dashboard' || page.component === 'KatalogDetail')) {
        return true;
    }
    if (targetPath === '/artikel' && (currentPath.startsWith('/artikel') || page.component.startsWith('Artikel'))) {
        return true;
    }
    if (targetPath === '/news' && (currentPath.startsWith('/news') || page.component.startsWith('News'))) {
        return true;
    }
    if (targetPath === '/profile' && currentPath.startsWith('/profile')) {
        return true;
    }
    if (targetPath === '/watchlist' && (currentPath.startsWith('/watchlist') || page.component.startsWith('Watchlist/Personal'))) {
        return true;
    }

    return false;
}

// Programmatic Navigation Handler (Guarantees Instant SPA Navigation)
function navigateTo(href) {
    if (!href) return;
    const currentPath = page.url.split('?')[0].replace(/\/$/, '') || '/';
    const targetPath = href.split('?')[0].replace(/\/$/, '') || '/';
    
    isSidebarOpen.value = false;
    dropdownOpen.value = false;

    if (currentPath === targetPath) {
        return;
    }

    router.visit(href);
}

// Avatar Error Handling & URL Computation
const avatarLoadFailed = ref(false);

watch(() => user.value?.profile_photo_url, () => {
    avatarLoadFailed.value = false;
});

const userAvatarUrl = computed(() => {
    if (!user.value) return null;
    if (user.value.profile_photo_url && !user.value.profile_photo_url.includes('favicon.png')) {
        return user.value.profile_photo_url;
    }
    if (user.value.profile_photo_path) {
        if (user.value.profile_photo_path.startsWith('http://') || user.value.profile_photo_path.startsWith('https://')) {
            return user.value.profile_photo_path;
        }
        return '/storage/' + user.value.profile_photo_path.replace(/^\/+/, '');
    }
    return null;
});

const hasCustomAvatar = computed(() => {
    return !avatarLoadFailed.value && !!userAvatarUrl.value;
});

const userInitial = computed(() => {
    if (user.value?.name) {
        return user.value.name.trim().charAt(0).toUpperCase();
    }
    return 'U';
});

const handleAvatarError = () => {
    avatarLoadFailed.value = true;
};

const handleLogout = () => {
    dropdownOpen.value = false;
    isSidebarOpen.value = false;
    router.post('/logout');
};

function toggleNotif() {
    notifOpen.value = !notifOpen.value;
    dropdownOpen.value = false;
}

function closeNotif() {
    notifOpen.value = false;
}

function formatDate(dateStr) {
    if (!dateStr) return '';
    const d = new Date(dateStr);
    return d.toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' });
}

const categoryColors = {
    'ARTIKEL':      { bg: 'rgba(99,102,241,0.14)', color: '#818cf8', border: 'rgba(99,102,241,0.3)' },
    'Artikel':      { bg: 'rgba(99,102,241,0.14)', color: '#818cf8', border: 'rgba(99,102,241,0.3)' },
    'NEWS':         { bg: 'rgba(251,146,60,0.14)', color: '#fb923c', border: 'rgba(251,146,60,0.3)' },
    'News':         { bg: 'rgba(251,146,60,0.14)', color: '#fb923c', border: 'rgba(251,146,60,0.3)' },
    'Riset Baru':   { bg: 'rgba(34,197,94,0.12)',  color: '#22c55e', border: 'rgba(34,197,94,0.25)' },
    'Info Sistem':  { bg: 'rgba(59,130,246,0.12)', color: '#60a5fa', border: 'rgba(59,130,246,0.25)' },
    'Promo / Event':{ bg: 'rgba(234,179,8,0.12)',  color: '#facc15', border: 'rgba(234,179,8,0.25)' },
    'Alert':        { bg: 'rgba(239,68,68,0.12)',  color: '#f87171', border: 'rgba(239,68,68,0.25)' },
    'General':      { bg: 'rgba(156,163,175,0.12)',color: '#9ca3af', border: 'rgba(156,163,175,0.25)' },
};

function catStyle(cat) {
    return categoryColors[cat] ?? categoryColors['General'];
}

function notifUrl(url, category) {
    if (!url) return '#';
    
    let path = url;
    try {
        if (url.startsWith('http://') || url.startsWith('https://')) {
            const parsed = new URL(url);
            path = parsed.pathname;
        }
    } catch (e) {}

    const cat = (category || '').toUpperCase();
    let raw = path.replace(/\.html$/i, '').replace(/^\/+/, '');

    if (cat === 'ARTIKEL') {
        let slug = raw.replace(/^artikel\//i, '').replace(/^artikel-/i, '');
        return '/artikel/' + slug;
    }
    if (cat === 'NEWS') {
        let slug = raw.replace(/^news\//i, '');
        return '/news/' + slug;
    }
    if (cat === 'KATALOG' || cat === 'RISET BARU') {
        let slug = raw.replace(/^katalog\//i, '');
        return '/katalog/' + slug;
    }

    return path.startsWith('/') ? path : '/' + path;
}

const isNavigating = ref(false);
const navigatingHref = ref('');

let removeStartListener = null;
let removeFinishListener = null;

function isItemNavigating(href) {
    if (!isNavigating.value || !href || !navigatingHref.value) return false;
    const cleanNav = navigatingHref.value.split('?')[0].replace(/\/$/, '') || '/';
    const cleanHref = href.split('?')[0].replace(/\/$/, '') || '/';
    return cleanNav === cleanHref;
}

const targetNavName = computed(() => {
    if (!navigatingHref.value) return 'Halaman';
    for (const group of navigationGroups.value) {
        for (const item of group.items) {
            if (isItemNavigating(item.href)) return item.name;
        }
    }
    return 'Halaman';
});

function handleOutsideClick(e) {
    if (notifRef.value && !notifRef.value.contains(e.target)) {
        notifOpen.value = false;
    }
    if (userMenuRef.value && !userMenuRef.value.contains(e.target)) {
        dropdownOpen.value = false;
    }
}

function handleKeyDown(e) {
    if (e.key === 'Escape' && isSidebarOpen.value) {
        isSidebarOpen.value = false;
    }
}

onMounted(() => {
    removeStartListener = router.on('start', (event) => {
        isNavigating.value = true;
        navigatingHref.value = event.detail.visit.url.pathname || event.detail.visit.url.href || '';
    });
    removeFinishListener = router.on('finish', () => {
        isNavigating.value = false;
        navigatingHref.value = '';
    });

    document.addEventListener('mousedown', handleOutsideClick);
    document.addEventListener('keydown', handleKeyDown);
});

onBeforeUnmount(() => {
    if (removeStartListener) removeStartListener();
    if (removeFinishListener) removeFinishListener();
    document.removeEventListener('mousedown', handleOutsideClick);
    document.removeEventListener('keydown', handleKeyDown);
});

watch(isSidebarOpen, (isOpen) => {
    if (isOpen) {
        document.body.style.overflow = 'hidden';
    } else {
        document.body.style.overflow = '';
    }
});

const navigationGroups = computed(() => {
    const groups = [
        {
            title: 'MAIN MENU',
            items: [
                { name: 'Beranda', href: '/', icon: '🏠' },
                ...(user.value ? [{ name: 'Watchlist Saya', href: '/watchlist', icon: '⭐' }] : [])
            ]
        },
        {
            title: 'MARKET INTELLIGENCE',
            items: [
                { name: 'Desk Brief', href: '/desk-brief', icon: '⚡' },
                { name: 'Ownership Intel', href: '/desk-brief/ownership-intelligence', icon: '🕸️' },
                { name: 'Avenir Terminal', href: '/desk-brief/terminal', icon: '💻' },
                { name: 'Watchlist (BEI)', href: '/desk-brief/watchlist', icon: '🔍' }
            ]
        },
        {
            title: 'RESEARCH & BERITA',
            items: [
                { name: 'Katalog Riset', href: '/katalog', icon: '📑' },
                { name: 'Artikel Edukasi', href: '/artikel', icon: '✍️' },
                { name: 'News (Berita)', href: '/news', icon: '📰' }
            ]
        },
        {
            title: 'COMMUNITY & FINANCE',
            items: [
                { name: 'Paket Langganan', href: '/langganan', icon: '🎟️' },
                { name: 'Tentang Avenir', href: '/tentang', icon: '🏢' },
                { name: 'Research Partner', href: '/mitra', icon: '🤝' }
            ]
        }
    ];

    if (user.value) {
        const controlItems = [];
        if (isAdmin.value) controlItems.push({ name: 'Dashboard Admin', href: '/admin/dashboard', icon: '📊', highlight: true });
        if (isMitra.value) controlItems.push({ name: 'Dashboard Mitra', href: '/mitra/dashboard', icon: '📈', highlight: true });
        controlItems.push({ name: 'Profile Saya', href: '/profile', icon: '👤' });
        if (user.value?.is_subscriber) controlItems.push({ name: 'Discord VIP', href: 'https://discord.gg/J2YHTNVm', icon: '💬', external: true, discord: true });

        groups.push({
            title: 'PANEL KONTROL',
            items: controlItems
        });
    }

    return groups;
});
</script>

<template>
  <!-- Top Animated Progress Loader Bar when page is switching -->
  <div 
    v-if="isNavigating" 
    class="fixed top-0 left-0 right-0 h-1 bg-gradient-to-r from-emerald-500 via-teal-400 to-emerald-300 z-[100] animate-pulse shadow-[0_0_15px_#10b981]"
  ></div>

  <!-- Mobile Sidebar Backdrop Overlay -->
  <div 
    v-if="isSidebarOpen" 
    @click="isSidebarOpen = false" 
    class="fixed inset-0 z-40 bg-[#090b0a]/80 lg:hidden transition-opacity backdrop-blur-sm"
  ></div>

  <!-- PERSISTENT SIDEBAR FOR DESKTOP & DRAWER FOR MOBILE -->
  <aside 
    :class="[
      isSidebarOpen ? 'translate-x-0' : '-translate-x-full lg:translate-x-0',
      isSidebarCollapsed ? 'lg:w-20' : 'lg:w-72',
      'fixed top-0 bottom-0 left-0 z-50 w-72 bg-[#121614] border-r border-emerald-950/20 transition-all duration-300 ease-in-out flex flex-col justify-between shadow-2xl'
    ]"
  >
    <div class="flex flex-col flex-1 overflow-hidden">
      <!-- Sidebar Header / Logo -->
      <div :class="[isSidebarCollapsed ? 'lg:px-2 lg:justify-center' : 'px-6 justify-between', 'flex items-center h-20 border-b border-emerald-950/20 shrink-0']">
        <a href="/" @click.prevent="navigateTo('/')" class="flex items-center gap-3">
          <img src="/images/logo.png" :class="[isSidebarCollapsed ? 'h-6' : 'h-8', 'w-auto object-contain transition-all']" alt="Avenir" />
        </a>

        <!-- Mobile Close Button -->
        <button 
          @click="isSidebarOpen = false" 
          class="p-2 text-slate-400 rounded-lg hover:bg-slate-800 hover:text-white lg:hidden"
        >
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <line x1="18" y1="6" x2="6" y2="18"></line>
            <line x1="6" y1="6" x2="18" y2="18"></line>
          </svg>
        </button>
      </div>



      <!-- Navigation Links Groups -->
      <nav class="flex-1 px-3 py-4 space-y-5 overflow-y-auto custom-scrollbar">
        <div v-for="group in navigationGroups" :key="group.title">
          <h3 v-if="!isSidebarCollapsed" class="px-4 text-[10px] font-black tracking-widest text-emerald-600/70 uppercase mb-2">
            {{ group.title }}
          </h3>
          <div class="space-y-1">
            <template v-for="item in group.items" :key="item.name">
              <a 
                v-if="item.external" 
                :href="item.href" 
                target="_blank" 
                rel="noopener noreferrer"
                :class="[
                  item.discord ? 'bg-indigo-950/40 text-indigo-300 border-l-4 border-indigo-500' : 'text-slate-400 hover:bg-emerald-900/40 hover:text-slate-200 border-l-4 border-transparent',
                  isSidebarCollapsed ? 'lg:justify-center lg:px-0' : 'px-4',
                  'group flex items-center py-3 text-xs font-semibold rounded-r-xl transition-all duration-300'
                ]"
                :title="isSidebarCollapsed ? item.name : ''"
                @click="isSidebarOpen = false"
              >
                <span :class="[isSidebarCollapsed ? 'lg:mr-0' : 'mr-3', 'text-base shrink-0']">{{ item.icon }}</span>
                <span :class="[isSidebarCollapsed ? 'lg:hidden' : 'block', 'whitespace-nowrap truncate']">{{ item.name }}</span>
              </a>
              <Link 
                v-else 
                :href="item.href"
                :class="[
                  isItemNavigating(item.href)
                    ? 'bg-emerald-500/20 text-emerald-300 border-l-4 border-emerald-400 font-bold shadow-lg shadow-emerald-500/20 animate-pulse'
                    : isUrlActive(item.href) 
                      ? 'bg-gradient-to-r from-emerald-600/20 to-emerald-600/5 text-emerald-400 border-l-4 border-emerald-500 font-bold shadow-sm shadow-emerald-500/10' 
                      : item.highlight ? 'bg-emerald-950/30 text-emerald-300 border-l-4 border-emerald-600/50' : 'text-slate-400 hover:bg-emerald-900/40 hover:text-slate-200 border-l-4 border-transparent',
                  isSidebarCollapsed ? 'lg:justify-center lg:px-0' : 'px-4',
                  'group flex items-center py-3 text-xs font-semibold rounded-r-xl transition-all duration-300 cursor-pointer relative'
                ]"
                :title="isSidebarCollapsed ? (isItemNavigating(item.href) ? 'Memuat ' + item.name + '...' : item.name) : ''"
                @click="isSidebarOpen = false"
              >
                <span v-if="isItemNavigating(item.href)" :class="[isSidebarCollapsed ? 'lg:mr-0' : 'mr-3', 'shrink-0 flex items-center justify-center']">
                  <svg class="animate-spin h-4 w-4 text-emerald-400" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                  </svg>
                </span>
                <span v-else :class="[isSidebarCollapsed ? 'lg:mr-0' : 'mr-3', 'text-base shrink-0 transition-transform group-hover:scale-110']">{{ item.icon }}</span>

                <span :class="[isSidebarCollapsed ? 'lg:hidden' : 'block', 'whitespace-nowrap truncate flex-1']">{{ item.name }}</span>

                <span v-if="isItemNavigating(item.href) && !isSidebarCollapsed" class="ml-2 shrink-0">
                  <span class="w-2 h-2 rounded-full bg-emerald-400 animate-ping inline-block"></span>
                </span>
              </Link>
            </template>
          </div>
        </div>
      </nav>
    </div>

    <!-- Sidebar Footer / Profile Card & Collapse Toggle -->
    <div :class="[isSidebarCollapsed ? 'lg:p-2' : 'p-4', 'border-t border-emerald-950/20 bg-[#121614]/50']">
      <!-- Version & Collapse Toggle Row -->
      <div :class="[isSidebarCollapsed ? 'lg:px-0 lg:justify-center' : 'px-2 justify-between', 'mb-3 hidden lg:flex items-center text-[10px] text-slate-500 font-bold uppercase tracking-wider']">
        <div v-if="!isSidebarCollapsed" class="flex items-center gap-1.5">
          <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
          <span class="text-slate-400 font-extrabold text-[10px] tracking-widest">VER 2.5 LIVE</span>
        </div>
        <div>
          <button 
            @click="emit('toggleCollapse')"
            class="p-1.5 bg-slate-900 hover:bg-slate-800 border border-slate-800 rounded-lg text-slate-400 hover:text-white transition-colors cursor-pointer"
            title="Toggle Sidebar Collapse"
          >
            <svg v-if="!isSidebarCollapsed" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
              <polyline points="15 18 9 12 15 6"></polyline>
            </svg>
            <svg v-else width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
              <polyline points="9 18 15 12 9 6"></polyline>
            </svg>
          </button>
        </div>
      </div>

      <!-- Auth User Profile Card -->
      <div v-if="user" :class="[isSidebarCollapsed ? 'lg:px-0 lg:justify-center' : 'px-2 gap-3', 'flex items-center pt-2 border-t border-emerald-950/20']">
        <div class="w-10 h-10 rounded-full bg-slate-800 flex items-center justify-center font-bold text-emerald-400 border border-slate-700 shrink-0 overflow-hidden">
          <img v-if="hasCustomAvatar" :src="userAvatarUrl" :alt="user.name" class="w-full h-full object-cover" @error="handleAvatarError" />
          <span v-else>{{ userInitial }}</span>
        </div>
        <div :class="[isSidebarCollapsed ? 'lg:hidden' : 'block', 'flex-1 min-w-0 transition-opacity duration-300']">
          <div class="flex items-center gap-1.5">
            <p class="text-xs font-bold text-slate-200 truncate">{{ user.name }}</p>
            <span v-if="isEmailVerified" title="Akun Terverifikasi" class="text-emerald-400 shrink-0">
              <svg class="w-3.5 h-3.5 inline" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/></svg>
            </span>
            <span v-else title="Email Belum Diaktivasi" class="text-amber-400 shrink-0">
              <svg class="w-3.5 h-3.5 inline" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M8.257 3.099c.765-1.36 2.722-1.36 3.486 0l5.58 9.92c.75 1.334-.213 2.98-1.742 2.98H4.42c-1.53 0-2.493-1.646-1.743-2.98l5.58-9.92zM11 13a1 1 0 11-2 0 1 1 0 012 0zm-1-8a1 1 0 00-1 1v3a1 1 0 002 0V6a1 1 0 00-1-1z" clip-rule="evenodd"/></svg>
            </span>
          </div>
          <p class="text-[11px] text-slate-500 truncate">{{ user.email }}</p>
        </div>
        <button 
          :class="[isSidebarCollapsed ? 'lg:hidden' : 'block']"
          @click="handleLogout" 
          title="Keluar / Sign Out"
          class="p-2 text-slate-500 rounded-lg hover:bg-slate-900 hover:text-rose-400 transition-colors"
        >
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path>
            <polyline points="16 17 21 12 16 7"></polyline>
            <line x1="21" y1="12" x2="9" y2="12"></line>
          </svg>
        </button>
      </div>

      <!-- Guest Action Buttons in Sidebar -->
      <div v-else :class="[isSidebarCollapsed ? 'lg:hidden' : 'block', 'space-y-2 pt-2']">
        <button 
          @click="authStore.open('register'); isSidebarOpen = false" 
          class="w-full py-2 px-3 bg-gradient-to-r from-emerald-600 to-emerald-500 text-slate-950 font-bold text-xs rounded-xl shadow-lg shadow-emerald-500/20 hover:from-emerald-500 hover:to-emerald-400 transition-all text-center"
        >
          🎁 Free Trial 7 Hari
        </button>
        <div class="grid grid-cols-2 gap-2">
          <button 
            @click="authStore.open('login'); isSidebarOpen = false" 
            class="py-1.5 px-2 border border-slate-800 text-slate-300 font-semibold text-xs rounded-lg hover:border-slate-700 hover:text-white transition-colors text-center"
          >
            Sign In
          </button>
          <button 
            @click="authStore.open('register'); isSidebarOpen = false" 
            class="py-1.5 px-2 bg-emerald-950/60 text-emerald-400 font-bold text-xs rounded-lg border border-emerald-500/30 hover:bg-emerald-900/50 transition-colors text-center"
          >
            Daftar
          </button>
        </div>
      </div>
    </div>
  </aside>

  <!-- TOP STICKY HEADER BAR (Pushed right on desktop to align with persistent sidebar) -->
  <header 
    :class="[
      isSidebarCollapsed ? 'lg:pl-20' : 'lg:pl-72',
      'flex items-center justify-between h-20 px-6 md:px-8 border-b border-emerald-950/20 bg-[#121614]/40 backdrop-blur sticky top-0 z-30 transition-all duration-300'
    ]"
  >
    <div class="flex items-center gap-4 md:gap-6 flex-1 max-w-md">
      <!-- Mobile Hamburger Button -->
      <button 
        @click="isSidebarOpen = true" 
        class="p-2 text-slate-400 rounded-lg hover:bg-slate-800 hover:text-white lg:hidden"
        aria-label="Buka Menu Sidebar"
      >
        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
          <line x1="3" y1="6" x2="21" y2="6"></line>
          <line x1="3" y1="12" x2="21" y2="12"></line>
          <line x1="3" y1="18" x2="21" y2="18"></line>
        </svg>
      </button>
      
      <!-- Floating Search Bar removed as per revision request -->
      <div class="relative w-full hidden sm:block"></div>
    </div>

    <!-- Right Header Elements -->
    <div class="flex items-center gap-3 md:gap-5">
      <!-- Server / Navigation Status Indicator -->
      <div v-if="isNavigating" class="flex items-center gap-2 px-3.5 py-1.5 bg-emerald-500/20 border border-emerald-500/40 rounded-full text-[10px] font-bold text-emerald-300 uppercase tracking-wider animate-pulse">
        <svg class="animate-spin w-3.5 h-3.5 text-emerald-400" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
          <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
          <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
        </svg>
        <span>Memuat {{ targetNavName }}...</span>
      </div>
      <div v-else class="hidden sm:flex items-center gap-2 px-3 py-1.5 bg-emerald-500/10 border border-emerald-500/20 rounded-full text-[10px] font-bold text-emerald-450 uppercase tracking-wider">
        <span class="w-1.5 h-1.5 bg-emerald-500 rounded-full animate-ping"></span>
        Server: Online
      </div>

      <!-- Guest Header Actions -->
      <div v-if="!user" class="flex items-center gap-2">
        <button @click="authStore.open('login')" class="px-3.5 py-1.5 rounded-full text-xs font-semibold border border-slate-800 text-slate-300 hover:border-slate-700 hover:text-white transition-colors hidden sm:block">
          Sign In
        </button>
        <button @click="authStore.open('register')" class="px-3.5 py-1.5 rounded-full text-xs font-bold bg-gradient-to-r from-emerald-600 to-emerald-500 text-slate-950 hover:from-emerald-500 hover:to-emerald-400 transition-all shadow-md shadow-emerald-500/20">
          🎁 Free Trial 7 Hari
        </button>
      </div>

      <!-- Auth User Header Actions -->
      <template v-else>
        <!-- Discord VIP Server Link -->
        <a 
          v-if="user?.is_subscriber" 
          href="https://discord.gg/J2YHTNVm" 
          target="_blank" 
          rel="noopener noreferrer"
          class="hidden md:inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-gradient-to-r from-indigo-600 to-indigo-700 text-white font-bold text-[11px] uppercase tracking-wider shadow-md shadow-indigo-600/30 text-decoration-none hover:brightness-110 transition-all"
        >
          💬 Discord VIP
        </a>

        <!-- Profile Dropdown Button -->
        <div class="relative" ref="userMenuRef">
          <button 
            @click="dropdownOpen = !dropdownOpen"
            class="flex items-center gap-2.5 px-3 py-2 rounded-xl hover:bg-[#121614] border border-transparent hover:border-emerald-950/20 transition-all text-slate-200"
          >
            <div class="w-7 h-7 rounded-lg bg-emerald-600/10 border border-emerald-500/20 text-emerald-450 font-bold flex items-center justify-center text-xs overflow-hidden">
              <img v-if="hasCustomAvatar" :src="userAvatarUrl" :alt="user.name" class="w-full h-full object-cover" @error="handleAvatarError" />
              <span v-else>{{ userInitial }}</span>
            </div>
            <span class="text-xs font-semibold hidden md:inline-block max-w-[100px] truncate">{{ user.name }}</span>
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="text-slate-500 transition-transform duration-200" :class="{ 'rotate-180': dropdownOpen }">
              <polyline points="6 9 12 15 18 9"></polyline>
            </svg>
          </button>

          <!-- Profile Dropdown Popup -->
          <div 
            v-if="dropdownOpen" 
            class="absolute right-0 mt-2 w-56 rounded-2xl bg-[#121614] border border-emerald-950/20 shadow-xl shadow-slate-950/60 py-1.5 z-50 overflow-hidden"
          >
            <!-- User Status Header inside Dropdown -->
            <div class="px-4 py-2.5 border-b border-white/5 bg-slate-950/40">
              <p class="text-xs font-bold text-slate-200 truncate">{{ user.name }}</p>
              <div class="flex items-center gap-1 mt-0.5">
                <span v-if="isEmailVerified" class="inline-flex items-center gap-1 text-[10px] font-semibold text-emerald-400">
                  <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                  Terverifikasi
                </span>
                <span v-else class="inline-flex items-center gap-1 text-[10px] font-semibold text-amber-400">
                  <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 8v4m0 4h.01"/></svg>
                  Belum Aktivasi
                </span>
              </div>
            </div>
            <a v-if="user?.is_subscriber" href="https://discord.gg/J2YHTNVm" target="_blank" rel="noopener noreferrer" class="block px-4 py-2.5 text-xs font-bold text-indigo-400 hover:bg-slate-900 transition-colors border-b border-white/5" @click="dropdownOpen = false">
              💬 Discord VIP Member
            </a>
            <Link v-if="isAdmin" href="/admin/dashboard" class="block px-4 py-2.5 text-xs font-semibold text-emerald-400 hover:bg-slate-900 transition-colors" @click="dropdownOpen = false">
              📊 Dashboard Admin
            </Link>
            <Link v-if="isMitra" href="/mitra/dashboard" class="block px-4 py-2.5 text-xs font-semibold text-emerald-400 hover:bg-slate-900 transition-colors" @click="dropdownOpen = false">
              📈 Dashboard Mitra
            </Link>
            <Link href="/profile" class="block px-4 py-2.5 text-xs font-semibold text-slate-300 hover:bg-slate-900 transition-colors" @click="dropdownOpen = false">
              👤 Akun Saya
            </Link>
            <Link href="/watchlist" class="block px-4 py-2.5 text-xs font-semibold text-slate-300 hover:bg-slate-900 transition-colors" @click="dropdownOpen = false">
              ⭐ Watchlist Saya
            </Link>
            <Link v-if="!isAdmin && !isMitra" href="/langganan" class="block px-4 py-2.5 text-xs font-semibold text-slate-300 hover:bg-slate-900 transition-colors" @click="dropdownOpen = false">
              🎟️ Status Langganan
            </Link>
            <button 
              @click="handleLogout" 
              class="w-full text-left block px-4 py-2.5 text-xs font-bold text-rose-400 hover:bg-slate-900 transition-colors border-t border-slate-850"
            >
              Sign Out
            </button>
          </div>
        </div>
      </template>

      <!-- Notification Bell -->
      <div class="relative" ref="notifRef">
        <button 
          @click="toggleNotif" 
          class="relative p-2 text-slate-400 rounded-xl hover:bg-[#121614] hover:text-white border border-transparent hover:border-emerald-950/20 transition-all"
          :class="{ 'text-emerald-400 bg-emerald-950/20 border-emerald-500/30': notifOpen }"
          title="Notifikasi"
        >
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path>
            <path d="M13.73 21a2 2 0 0 1-3.46 0"></path>
          </svg>
          <span v-if="hasNotifications" class="absolute top-2 right-2 w-2 h-2 bg-emerald-500 rounded-full animate-ping"></span>
        </button>

        <!-- Notification Dropdown Popup -->
        <div 
          v-if="notifOpen" 
          class="absolute right-0 mt-2 w-80 rounded-2xl bg-[#121614] border border-emerald-950/20 shadow-xl shadow-slate-950/60 py-2 z-50 overflow-hidden"
        >
          <div class="flex items-center justify-between px-4 py-2 border-b border-white/5">
            <span class="text-xs font-bold text-white">Notifikasi</span>
            <span class="px-2 py-0.5 text-[10px] font-bold bg-emerald-500/20 text-emerald-400 rounded-full">{{ notifications.length }}</span>
          </div>
          <div class="max-h-80 overflow-y-auto custom-scrollbar">
            <div v-if="notifications.length === 0" class="p-6 text-center text-xs text-slate-500">
              Belum ada notifikasi.
            </div>
            <template v-else>
              <a
                v-for="notif in notifications"
                :key="notif.id"
                :href="notifUrl(notif.url, notif.category)"
                class="block p-3 hover:bg-white/5 border-b border-white/5 transition-colors"
                @click="closeNotif"
              >
                <span 
                  class="inline-block text-[9px] font-bold uppercase tracking-wider px-2 py-0.5 rounded-full border mb-1"
                  :style="{ background: catStyle(notif.category).bg, color: catStyle(notif.category).color, borderColor: catStyle(notif.category).border }"
                >{{ notif.category }}</span>
                <p class="text-xs font-semibold text-slate-200 line-clamp-2 leading-snug">{{ notif.title }}</p>
                <span class="text-[10px] text-slate-500 mt-1 block">{{ formatDate(notif.published_at) }}</span>
              </a>
            </template>
          </div>
        </div>
      </div>
    </div>
  </header>
</template>

<style>
.custom-scrollbar::-webkit-scrollbar {
    width: 4px;
}
.custom-scrollbar::-webkit-scrollbar-track {
    background: transparent;
}
.custom-scrollbar::-webkit-scrollbar-thumb {
    background: rgba(255, 255, 255, 0.1);
    border-radius: 4px;
}
.custom-scrollbar::-webkit-scrollbar-thumb:hover {
    background: rgba(255, 255, 255, 0.2);
}
.custom-scrollbar {
    scrollbar-width: thin;
    scrollbar-color: rgba(255, 255, 255, 0.1) transparent;
}
</style>
