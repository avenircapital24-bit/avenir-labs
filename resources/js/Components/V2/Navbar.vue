<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import { AlertCircle, BadgeCheck, BarChart3, Bookmark, BookOpen, ChevronDown, FileText, Globe, LayoutDashboard, LogOut, Menu, Moon, Newspaper, Orbit, Sun, Terminal, UserRound, Users, X } from 'lucide-vue-next';
import ToastContainer from '@/Components/V2/ToastContainer.vue';
import { useToast } from '@/Composables/useToast';

const props = defineProps({
  user: { type: Object, default: null },
  active: { type: String, default: '' },
});

const emit = defineEmits(['auth-request']);
const menuOpen = ref(false);
const menuButton = ref(null);
const accountOpen = ref(false);
const accountMenu = ref(null);
const makroDropdownOpen = ref(false);
const mobileMakroOpen = ref(false);
const makroMenu = ref(null);
const isDark = ref(false);
const userInitials = computed(() => {
  const name = props.user?.name?.trim();
  if (!name) return 'A';

  return name
    .split(/\s+/)
    .slice(0, 2)
    .map((part) => part.charAt(0))
    .join('')
    .toUpperCase();
});

const isEmailVerified = computed(() => {
  const u = props.user;
  if (!u) return false;
  if (u.roles?.some((r) => r.name === 'admin' || r.name === 'tim_internal')) return true;
  return Boolean(u.email_verified_at || u.has_verified_email);
});

const canAccessWorkspace = computed(() => {
  const roles = props.user?.roles || [];
  return roles.some((r) => ['admin', 'tim_internal', 'mitra', 'kontributor'].includes(r.name));
});

const auth = computed(() => usePage().props.auth ?? {});
const isPaidSubscriber = computed(() => Boolean(auth.value.isPaidSubscriber));
const isTrial = computed(() => Boolean(auth.value.isTrial));

const subscribeButtonConfig = computed(() => {
  if (isPaidSubscriber.value) {
    let tier = auth.value.tierName;
    if (!tier) {
      const pkgId = auth.value.activePackageId || '';
      if (pkgId.startsWith('pro_')) tier = 'Basic';
      else if (pkgId.startsWith('plat_')) tier = 'Pro';
      else if (pkgId.startsWith('bundle_')) tier = 'Platinum';
      else tier = 'Platinum';
    }
    return {
      label: tier,
      href: '/profile',
      class: 'border border-brand-emerald/50 bg-brand-emerald/15 text-brand-emerald hover:bg-brand-emerald hover:text-brand-primary-ink font-bold',
    };
  }
  if (isTrial.value) {
    return {
      label: 'Trial 7 Hari',
      href: '/langganan',
      class: 'bg-amber-400 text-[#07110b] hover:bg-white font-bold',
    };
  }
  return {
    label: 'Langganan',
    href: '/langganan',
    class: 'bg-brand-emerald text-brand-primary-ink hover:bg-brand-ink hover:text-brand-paper',
  };
});

const primaryLinks = [
  { label: 'Berita', href: '/news', key: 'news', icon: Newspaper },
  { label: 'Artikel', href: '/artikel', key: 'articles', icon: FileText },
  { label: 'Riset', href: '/katalog', key: 'research', icon: BookOpen },
  {
    label: 'Dashboard Makro',
    href: '/dashboard-makro/domestik',
    key: 'desk-brief',
    rel: 'nofollow',
    icon: BarChart3,
    children: [
      { label: 'Domestik Makro', href: '/dashboard-makro/domestik', icon: BarChart3 },
      { label: 'Global Macro Monitor', href: '/dashboard-makro/global', icon: Globe },
    ],
  },
  { label: 'Watchlist', href: '/desk-brief/watchlist', key: 'watchlist', rel: 'nofollow', icon: Bookmark },
  { label: 'Ownership', href: '/desk-brief/ownership-intelligence', key: 'ownership', rel: 'nofollow', icon: Users },
  { label: 'Terminal', href: '/avenir-terminal', key: 'terminal', rel: 'nofollow', icon: Terminal },
];

// My Avenir masih kerangka, jadi tautannya cuma muncul untuk yang boleh membukanya. Di layar 1024 sampai 1279 tempatnya di menu akun.
const navLinks = computed(() => (auth.value.myAvenir
  ? [...primaryLinks, { label: 'My Avenir', href: '/my-avenir', key: 'my-avenir', rel: 'nofollow', icon: Orbit, lebar: true }]
  : primaryLinks));

const companyLinks = [
  { label: 'Tentang Kami', href: '/tentang', key: 'about' },
  { label: 'Paket Langganan', href: '/langganan', key: 'subscription' },
  { label: 'Kontributor', href: '/mitra', key: 'contributor' },
];

const applyTheme = (dark) => {
  isDark.value = dark;
  document.documentElement.dataset.theme = dark ? 'dark' : 'light';
  document.documentElement.classList.toggle('dark', dark);
};

const toggleTheme = () => {
  const nextTheme = !isDark.value;
  applyTheme(nextTheme);
  localStorage.setItem('avenir-theme', nextTheme ? 'dark' : 'light');
};

const closeMenu = ({ restoreFocus = false } = {}) => {
  if (!menuOpen.value) return;
  menuOpen.value = false;
  if (restoreFocus) nextTick(() => menuButton.value?.focus());
};

const closeAccount = () => {
  accountOpen.value = false;
};

const handleKeydown = (event) => {
  if (event.key === 'Escape') {
    closeMenu({ restoreFocus: true });
    closeAccount();
    makroDropdownOpen.value = false;
  }
};

const handlePointerDown = (event) => {
  if (accountOpen.value && accountMenu.value && !accountMenu.value.contains(event.target)) {
    closeAccount();
  }
  if (makroDropdownOpen.value && makroMenu.value && !makroMenu.value.contains(event.target)) {
    makroDropdownOpen.value = false;
  }
};

const requestAuth = (tab = 'login') => {
  closeMenu();
  emit('auth-request', tab);
};

const logout = () => {
  closeAccount();
  closeMenu();
  router.post('/logout');
};

watch(menuOpen, (open) => {
  document.body.style.overflow = open ? 'hidden' : '';
});

watch(() => props.active, () => {
  closeMenu();
  closeAccount();
});

watch(() => props.user, () => closeAccount());
 
const page = usePage();
const { success, error, info, warning } = useToast();

let lastSeenFlash = null;
const handleFlashMessage = (flash) => {
  if (!flash) return;
  if (flash.success && flash.success !== lastSeenFlash) {
    lastSeenFlash = flash.success;
    const isWelcome = flash.success.toLowerCase().includes('selamat datang') || flash.success.toLowerCase().includes('berhasil masuk');
    success({
      title: isWelcome ? 'Selamat Datang!' : 'Berhasil',
      message: flash.success,
      duration: 4500,
    });
  } else if (flash.error && flash.error !== lastSeenFlash) {
    lastSeenFlash = flash.error;
    const isAuth = flash.error.toLowerCase().includes('masuk') || flash.error.toLowerCase().includes('login');
    error({
      title: isAuth ? 'Akses Masuk Diperlukan' : 'Pemberitahuan',
      message: flash.error,
      duration: 5000,
    });
  } else if (flash.warning && flash.warning !== lastSeenFlash) {
    lastSeenFlash = flash.warning;
    warning({
      title: 'Verifikasi Diperlukan',
      message: flash.warning,
      duration: 5500,
    });
  } else if (flash.info && flash.info !== lastSeenFlash) {
    lastSeenFlash = flash.info;
    info({
      title: 'Informasi',
      message: flash.info,
      duration: 5000,
    });
  }
};

watch(() => page.props.flash, (newFlash) => {
  handleFlashMessage(newFlash);
}, { deep: true });

onMounted(() => {
  handleFlashMessage(page.props.flash);
  const savedTheme = localStorage.getItem('avenir-theme');
  applyTheme(savedTheme ? savedTheme === 'dark' : true);
  window.addEventListener('keydown', handleKeydown);
  document.addEventListener('pointerdown', handlePointerDown);
});

onBeforeUnmount(() => {
  document.body.style.overflow = '';
  window.removeEventListener('keydown', handleKeydown);
  document.removeEventListener('pointerdown', handlePointerDown);
});
</script>

<template>
  <header data-app-navbar class="sticky top-0 z-40 w-full border-b border-brand-border bg-brand-header text-brand-header-text transition-colors">
    <div data-app-topbar class="mx-auto flex h-[58px] sm:h-[65px] w-full max-w-[1440px] items-center justify-between gap-2 px-3 sm:px-6 lg:grid lg:grid-cols-[minmax(150px,auto)_minmax(0,1fr)_auto] lg:gap-6">
      <Link href="/" class="inline-flex w-fit shrink-0 items-center" aria-label="AvenirLabs, halaman utama">
        <img
          :src="isDark ? '/images/logo-navbar-dark.png' : '/images/logo-navbar-light.png'"
          alt="AvenirLabs"
          width="154"
          height="24"
          class="block h-auto w-[108px] object-contain xs:w-[118px] sm:w-[124px]"
        >
      </Link>

      <nav class="hidden min-w-0 pl-4 gap-3 items-center justify-start lg:flex xl:gap-5" aria-label="Navigasi utama">
        <template v-for="item in navLinks" :key="item.key">
          <div v-if="item.children" ref="makroMenu" class="relative">
            <button
              type="button"
              class="relative inline-flex items-center gap-1 whitespace-nowrap py-2 text-[12px] font-bold leading-none text-brand-nav transition-colors hover:text-brand-ink xl:text-[13px] cursor-pointer"
              :class="props.active === item.key ? 'text-brand-ink after:absolute after:inset-x-0 after:-bottom-[22px] after:h-[3px] after:bg-brand-emerald' : ''"
              :aria-expanded="makroDropdownOpen"
              @click="makroDropdownOpen = !makroDropdownOpen"
            >
              <span>{{ item.label }}</span>
              <ChevronDown :size="14" class="transition-transform duration-200" :class="makroDropdownOpen ? 'rotate-180' : ''" aria-hidden="true" />
            </button>
            <div
              v-if="makroDropdownOpen"
              class="absolute left-0 top-full z-50 mt-2 w-56 rounded-lg border border-brand-border bg-brand-header p-1.5 shadow-xl"
            >
              <a
                v-for="child in item.children"
                :key="child.href"
                :href="child.href"
                rel="nofollow"
                class="flex items-center gap-2.5 rounded-md px-3 py-2 text-[13px] font-semibold text-brand-ink transition-colors hover:bg-brand-soft hover:text-brand-emerald"
                @click="makroDropdownOpen = false"
              >
                <component :is="child.icon" :size="15" class="text-brand-emerald shrink-0" aria-hidden="true" />
                <span>{{ child.label }}</span>
              </a>
            </div>
          </div>
          <Link
            v-else
            :href="item.href"
            :rel="item.rel"
            class="relative whitespace-nowrap py-2 text-[12px] font-bold leading-none text-brand-nav transition-colors hover:text-brand-ink xl:text-[13px]"
            :class="[item.lebar ? 'hidden xl:inline' : '', props.active === item.key ? 'text-brand-ink after:absolute after:inset-x-0 after:-bottom-[22px] after:h-[3px] after:bg-brand-emerald' : '']"
            :aria-current="props.active === item.key ? 'page' : undefined"
          >
            {{ item.label }}
          </Link>
        </template>
      </nav>

      <div class="flex items-center justify-end gap-1.5 sm:gap-3">
        <button
          type="button"
          class="inline-grid size-8 sm:size-9 place-items-center border border-brand-border text-brand-ink transition-colors hover:border-brand-emerald hover:text-brand-emerald cursor-pointer"
          :aria-label="isDark ? 'Gunakan mode terang' : 'Gunakan mode gelap'"
          :title="isDark ? 'Mode terang' : 'Mode gelap'"
          @click="toggleTheme"
        >
          <Sun v-if="isDark" :size="15" :stroke-width="1.8" aria-hidden="true" />
          <Moon v-else :size="15" :stroke-width="1.8" aria-hidden="true" />
        </button>

        <button
          v-if="!user"
          type="button"
          class="hidden whitespace-nowrap px-1 text-[12px] font-bold text-brand-nav transition-colors hover:text-brand-ink cursor-pointer xl:inline-flex"
          @click="requestAuth('login')"
        >
          Masuk
        </button>

        <!-- Dynamic Subscribe/Upgrade/Member button visible on both mobile and desktop -->
        <Link
          :href="subscribeButtonConfig.href"
          class="inline-flex min-h-8 sm:min-h-9 items-center justify-center whitespace-nowrap px-2.5 sm:px-4 text-[11px] font-black transition-colors"
          :class="subscribeButtonConfig.class"
        >
          <span>{{ subscribeButtonConfig.label }}</span>
        </Link>

        <div v-if="user" ref="accountMenu" class="relative hidden lg:block">
          <button
            type="button"
            class="inline-flex min-h-9 items-center gap-1 border border-brand-border px-1.5 text-brand-ink transition-colors hover:border-brand-emerald cursor-pointer"
            :class="accountOpen ? 'border-brand-emerald bg-brand-soft' : ''"
            :aria-expanded="accountOpen"
            :aria-label="`Buka menu akun ${user.name || ''}`.trim()"
            :title="user.name || 'Menu akun'"
            aria-haspopup="menu"
            aria-controls="v2-account-menu"
            @click="accountOpen = !accountOpen"
          >
            <span class="grid size-7 place-items-center bg-brand-emerald text-[10px] font-black uppercase tracking-[0.04em] text-brand-primary-ink">
              {{ userInitials }}
            </span>
            <ChevronDown :size="13" :class="accountOpen ? 'rotate-180' : ''" class="transition-transform" aria-hidden="true" />
            <span class="sr-only">Buka menu akun</span>
          </button>

          <div
            v-if="accountOpen"
            id="v2-account-menu"
            role="menu"
            class="absolute right-0 top-[calc(100%+12px)] z-50 w-64 border border-brand-border bg-brand-paper p-2 text-brand-ink shadow-2xl"
          >
            <div class="border-b border-brand-border px-3 py-3">
              <div class="flex items-center justify-between gap-2">
                <p class="truncate text-[13px] font-black text-brand-ink">{{ user.name || 'Pengguna Avenir' }}</p>
                <span
                  v-if="isEmailVerified"
                  class="inline-flex shrink-0 items-center gap-1 rounded bg-brand-emerald/10 px-1.5 py-0.5 text-[10px] font-bold text-brand-emerald border border-brand-emerald/25"
                  title="Akun telah terverifikasi"
                >
                  <BadgeCheck :size="12" :stroke-width="2.2" aria-hidden="true" />
                  Terverifikasi
                </span>
                <Link
                  v-else
                  href="/verify-email"
                  class="inline-flex shrink-0 items-center gap-1 rounded bg-amber-500/10 px-1.5 py-0.5 text-[10px] font-bold text-amber-600 dark:text-amber-400 border border-amber-500/25 transition-colors hover:bg-amber-500/20"
                  title="Klik untuk verifikasi email"
                  @click="closeAccount"
                >
                  <AlertCircle :size="12" :stroke-width="2.2" aria-hidden="true" />
                  Belum Verifikasi
                </Link>
              </div>
              <p v-if="user.email" class="mt-1 truncate text-[11px] text-brand-muted">{{ user.email }}</p>
            </div>
            <Link href="/profile" role="menuitem" class="flex min-h-11 items-center gap-3 px-3 text-[12px] font-bold hover:bg-brand-soft hover:text-brand-emerald" @click="closeAccount">
              <UserRound :size="16" aria-hidden="true" /> Profil Saya
            </Link>
            <Link v-if="auth.myAvenir" href="/my-avenir" role="menuitem" class="flex min-h-11 items-center gap-3 px-3 text-[12px] font-bold hover:bg-brand-soft hover:text-brand-emerald" @click="closeAccount">
              <Orbit :size="16" aria-hidden="true" /> My Avenir
            </Link>
            <Link href="/bookmarks" role="menuitem" class="flex min-h-11 items-center gap-3 px-3 text-[12px] font-bold hover:bg-brand-soft hover:text-brand-emerald" @click="closeAccount">
              <Bookmark :size="16" aria-hidden="true" /> Koleksi Tersimpan
            </Link>
            <Link
              v-if="canAccessWorkspace"
              href="/dashboard"
              role="menuitem"
              class="flex min-h-11 items-center gap-3 px-3 text-[12px] font-bold hover:bg-brand-soft hover:text-brand-emerald"
              @click="closeAccount"
            >
              <LayoutDashboard :size="16" aria-hidden="true" /> Workspace
            </Link>
            <button type="button" role="menuitem" class="flex min-h-11 w-full items-center gap-3 border-t border-brand-border px-3 text-left text-[12px] font-bold text-red-600 hover:bg-red-500/10" @click="logout">
              <LogOut :size="16" aria-hidden="true" /> Keluar
            </button>
          </div>
        </div>

        <button
          ref="menuButton"
          type="button"
          class="inline-grid size-8 sm:size-10 place-items-center text-brand-ink lg:hidden cursor-pointer"
          :aria-expanded="menuOpen"
          :aria-label="menuOpen ? 'Tutup menu' : 'Buka menu'"
          aria-controls="v2-mobile-menu"
          @click="menuOpen = !menuOpen"
        >
          <X v-if="menuOpen" :size="22" :stroke-width="2" aria-hidden="true" />
          <Menu v-else :size="22" :stroke-width="2" aria-hidden="true" />
        </button>
      </div>
    </div>

    <nav
      v-if="menuOpen"
      id="v2-mobile-menu"
      class="absolute inset-x-0 top-[62px] max-h-[calc(100dvh-62px)] overflow-y-auto border-b border-brand-border bg-brand-header px-4 pb-6 text-brand-header-text shadow-2xl sm:top-[68px] sm:max-h-[calc(100dvh-68px)] sm:px-6 lg:hidden"
      aria-label="Menu mobile"
    >
      <div class="border-b border-brand-border py-3 text-[11px] font-black uppercase tracking-[0.12em] text-brand-emerald">
        Berita dan Intelijen
      </div>
      <template v-for="item in navLinks" :key="`mobile-${item.key}`">
        <div v-if="item.children" class="border-b border-brand-border">
          <button
            type="button"
            class="flex min-h-12 w-full items-center justify-between text-[15px] font-bold transition-colors hover:text-brand-emerald cursor-pointer"
            :class="props.active === item.key ? 'text-brand-emerald' : 'text-brand-ink'"
            :aria-expanded="mobileMakroOpen"
            @click="mobileMakroOpen = !mobileMakroOpen"
          >
            <span class="flex items-center gap-3">
              <component :is="item.icon" :size="18" class="text-brand-muted shrink-0" aria-hidden="true" />
              <span>{{ item.label }}</span>
            </span>
            <ChevronDown :size="16" class="transition-transform duration-200" :class="mobileMakroOpen ? 'rotate-180' : ''" aria-hidden="true" />
          </button>
          <div v-if="mobileMakroOpen" class="pb-2 pl-8 space-y-1">
            <a
              v-for="child in item.children"
              :key="child.href"
              :href="child.href"
              rel="nofollow"
              class="flex min-h-10 items-center gap-2.5 rounded px-2 text-[14px] font-semibold text-brand-ink/90 transition-colors hover:bg-brand-soft hover:text-brand-emerald"
              @click="closeMenu()"
            >
              <component :is="child.icon" :size="15" class="text-brand-emerald shrink-0" aria-hidden="true" />
              <span>{{ child.label }}</span>
            </a>
          </div>
        </div>
        <Link
          v-else
          :href="item.href"
          :rel="item.rel"
          class="flex min-h-12 items-center gap-3 border-b border-brand-border text-[15px] font-bold transition-colors hover:text-brand-emerald"
          :class="props.active === item.key ? 'text-brand-emerald' : 'text-brand-ink'"
          :aria-current="props.active === item.key ? 'page' : undefined"
          @click="closeMenu()"
        >
          <component :is="item.icon" :size="18" class="text-brand-muted shrink-0" aria-hidden="true" />
          <span>{{ item.label }}</span>
        </Link>
      </template>

      <div class="border-b border-brand-border py-3 pt-6 text-[11px] font-black uppercase tracking-[0.12em] text-brand-emerald">
        Perusahaan
      </div>
      <Link
        v-for="item in companyLinks"
        :key="`mobile-${item.key}`"
        :href="item.href"
        class="flex min-h-12 items-center border-b border-brand-border text-[15px] font-bold transition-colors hover:text-brand-emerald"
        :class="props.active === item.key ? 'text-brand-emerald' : 'text-brand-ink'"
        :aria-current="props.active === item.key ? 'page' : undefined"
        @click="closeMenu()"
      >
        {{ item.label }}
      </Link>

      <div v-if="user" class="my-4 rounded border border-brand-border bg-brand-soft p-3">
        <div class="flex items-center justify-between gap-2">
          <div class="min-w-0">
            <p class="truncate text-[13px] font-bold text-brand-ink">{{ user.name || 'Pengguna' }}</p>
            <p v-if="user.email" class="truncate text-[11px] text-brand-muted">{{ user.email }}</p>
          </div>
          <span
            v-if="isEmailVerified"
            class="inline-flex shrink-0 items-center gap-1 rounded bg-brand-emerald/20 px-2 py-0.5 text-[10px] font-bold text-brand-emerald border border-brand-emerald/40"
          >
            <BadgeCheck :size="12" aria-hidden="true" /> Terverifikasi
          </span>
          <Link
            v-else
            href="/verify-email"
            class="inline-flex shrink-0 items-center gap-1 rounded bg-amber-500/20 px-2 py-0.5 text-[10px] font-bold text-amber-800 dark:text-amber-300 border border-amber-500/40"
            @click="closeMenu()"
          >
            <AlertCircle :size="12" aria-hidden="true" /> Belum Verifikasi
          </Link>
        </div>
      </div>

      <div class="grid grid-cols-2 gap-3 pt-2">
        <Link
          v-if="canAccessWorkspace"
          href="/dashboard"
          class="col-span-2 inline-flex min-h-12 items-center justify-center gap-2 bg-brand-emerald px-4 text-[13px] font-black text-brand-primary-ink transition-colors hover:bg-brand-ink hover:text-brand-paper"
          @click="closeMenu()"
        >
          <LayoutDashboard :size="17" aria-hidden="true" /> Buka Workspace
        </Link>
        <Link
          v-if="user"
          href="/bookmarks"
          class="col-span-2 inline-flex min-h-11 items-center justify-center gap-2 border border-brand-border px-4 text-[13px] font-bold text-brand-ink transition-colors hover:border-brand-emerald hover:text-brand-emerald"
          :class="props.active === 'bookmarks' ? 'border-brand-emerald text-brand-emerald bg-brand-soft' : ''"
          @click="closeMenu()"
        >
          <Bookmark :size="15" aria-hidden="true" /> Koleksi Tersimpan
        </Link>
        <button
          v-if="!user"
          type="button"
          class="min-h-11 border border-brand-border px-4 text-[13px] font-bold text-brand-ink cursor-pointer"
          @click="requestAuth('login')"
        >
          Masuk
        </button>
        <Link
          v-else
          href="/profile"
          class="inline-flex min-h-11 items-center justify-center border border-brand-border px-4 text-[13px] font-bold text-brand-ink"
          @click="closeMenu()"
        >
          Profil
        </Link>
        <Link
          :href="subscribeButtonConfig.href"
          class="inline-flex min-h-11 items-center justify-center px-4 text-[13px] font-black"
          :class="subscribeButtonConfig.class"
          @click="closeMenu()"
        >
          {{ subscribeButtonConfig.label }}
        </Link>
        <button
          v-if="user"
          type="button"
          class="col-span-2 inline-flex min-h-11 items-center justify-center gap-2 border border-red-400/40 px-4 text-[13px] font-bold text-red-700 dark:text-red-300 transition-colors hover:bg-red-500/10 hover:text-red-800 dark:hover:text-red-200 cursor-pointer"
          @click="logout"
        >
          <LogOut :size="16" aria-hidden="true" /> Keluar dari akun
        </button>
      </div>
    </nav>
    <ToastContainer />
  </header>
</template>
