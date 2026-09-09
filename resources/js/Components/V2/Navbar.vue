<script setup>
import { nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Link } from '@inertiajs/vue3';
import { Menu, Moon, Sun, X } from 'lucide-vue-next';

const props = defineProps({
  user: { type: Object, default: null },
  active: { type: String, default: '' },
});

const emit = defineEmits(['auth-request']);
const menuOpen = ref(false);
const menuButton = ref(null);
const isDark = ref(false);

const primaryLinks = [
  { label: 'Berita', href: '/news', key: 'news' },
  { label: 'Artikel', href: '/artikel', key: 'articles' },
  { label: 'Riset', href: '/katalog', key: 'research' },
  { label: 'Desk Brief', href: '/desk-brief', key: 'desk-brief' },
  { label: 'Watchlist', href: '/desk-brief/watchlist', key: 'watchlist' },
  { label: 'Ownership', href: '/desk-brief/ownership-intelligence', key: 'ownership' },
  { label: 'Terminal', href: '/avenir-terminal', key: 'terminal' },
];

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

const handleKeydown = (event) => {
  if (event.key === 'Escape') closeMenu({ restoreFocus: true });
};

const requestAuth = (tab = 'login') => {
  closeMenu();
  emit('auth-request', tab);
};

watch(menuOpen, (open) => {
  document.body.style.overflow = open ? 'hidden' : '';
});

watch(() => props.active, () => closeMenu());

onMounted(() => {
  const savedTheme = localStorage.getItem('avenir-theme');
  const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
  applyTheme(savedTheme ? savedTheme === 'dark' : prefersDark);
  window.addEventListener('keydown', handleKeydown);
});

onBeforeUnmount(() => {
  document.body.style.overflow = '';
  window.removeEventListener('keydown', handleKeydown);
});
</script>

<template>
  <header class="sticky top-0 z-40 w-full border-b border-white/15 bg-brand-header text-brand-header-text">
    <div class="mx-auto flex h-[62px] sm:h-[68px] w-full max-w-[1440px] items-center justify-between gap-2 px-3 sm:px-6 lg:grid lg:grid-cols-[minmax(150px,auto)_minmax(0,1fr)_auto] lg:gap-6 lg:px-10 xl:px-12">
      <Link href="/v2" class="inline-flex w-fit shrink-0 items-center" aria-label="Avenir Research, halaman utama V2">
        <img
          src="/images/logo.png"
          alt="Avenir Research"
          width="154"
          height="42"
          class="block h-auto w-[120px] object-contain xs:w-[134px] sm:w-[150px]"
        >
      </Link>

      <nav class="hidden min-w-0 items-center justify-center gap-3 lg:flex xl:gap-5" aria-label="Navigasi utama">
        <Link
          v-for="item in primaryLinks"
          :key="item.key"
          :href="item.href"
          class="relative whitespace-nowrap py-2 text-[12px] font-bold leading-none text-white/78 transition-colors hover:text-white xl:text-[13px]"
          :class="props.active === item.key ? 'text-white after:absolute after:inset-x-0 after:-bottom-[22px] after:h-[3px] after:bg-brand-emerald' : ''"
          :aria-current="props.active === item.key ? 'page' : undefined"
        >
          {{ item.label }}
        </Link>
      </nav>

      <div class="flex items-center justify-end gap-1.5 sm:gap-3">
        <button
          type="button"
          class="inline-grid size-8 sm:size-9 place-items-center border border-white/25 text-white/85 transition-colors hover:border-brand-emerald hover:text-brand-emerald"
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
          class="hidden whitespace-nowrap px-1 text-[12px] font-bold text-white/78 transition-colors hover:text-white xl:inline-flex"
          @click="requestAuth('login')"
        >
          Masuk
        </button>
        <Link
          v-else
          href="/profile"
          class="hidden whitespace-nowrap px-1 text-[12px] font-bold text-white/78 transition-colors hover:text-white xl:inline-flex"
        >
          Profil
        </Link>

        <!-- Subscribe button visible on both mobile and desktop -->
        <Link
          :href="user ? '/dashboard' : '/langganan'"
          class="inline-flex min-h-8 sm:min-h-9 items-center justify-center whitespace-nowrap bg-brand-emerald px-2.5 sm:px-4 text-[11px] sm:text-[11px] font-black text-white transition-colors hover:bg-white hover:text-brand-header"
        >
          <span class="sm:hidden">{{ user ? 'Workspace' : 'Langganan' }}</span>
          <span class="hidden sm:inline">{{ user ? 'Buka Workspace' : 'Langganan' }}</span>
        </Link>

        <button
          ref="menuButton"
          type="button"
          class="inline-grid size-8 sm:size-10 place-items-center text-white lg:hidden"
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
      class="absolute inset-x-0 top-[69px] max-h-[calc(100dvh-69px)] overflow-y-auto border-b border-white/15 bg-brand-header px-4 pb-6 text-brand-header-text shadow-2xl sm:px-6 lg:hidden"
      aria-label="Menu mobile"
    >
      <div class="border-b border-white/15 py-3 text-[11px] font-black uppercase tracking-[0.12em] text-brand-emerald">
        Berita dan Intelijen
      </div>
      <Link
        v-for="item in primaryLinks"
        :key="`mobile-${item.key}`"
        :href="item.href"
        class="flex min-h-12 items-center border-b border-white/10 text-[15px] font-bold transition-colors hover:text-brand-emerald"
        :class="props.active === item.key ? 'text-brand-emerald' : 'text-white/88'"
        :aria-current="props.active === item.key ? 'page' : undefined"
        @click="closeMenu()"
      >
        {{ item.label }}
      </Link>

      <div class="border-b border-white/15 py-3 pt-6 text-[11px] font-black uppercase tracking-[0.12em] text-brand-emerald">
        Perusahaan
      </div>
      <Link
        v-for="item in companyLinks"
        :key="`mobile-${item.key}`"
        :href="item.href"
        class="flex min-h-12 items-center border-b border-white/10 text-[15px] font-bold transition-colors hover:text-brand-emerald"
        :class="props.active === item.key ? 'text-brand-emerald' : 'text-white/88'"
        :aria-current="props.active === item.key ? 'page' : undefined"
        @click="closeMenu()"
      >
        {{ item.label }}
      </Link>

      <div class="grid grid-cols-2 gap-3 pt-5">
        <button
          v-if="!user"
          type="button"
          class="min-h-11 border border-white/30 px-4 text-[13px] font-bold text-white"
          @click="requestAuth('login')"
        >
          Masuk
        </button>
        <Link
          v-else
          href="/profile"
          class="inline-flex min-h-11 items-center justify-center border border-white/30 px-4 text-[13px] font-bold text-white"
          @click="closeMenu()"
        >
          Profil
        </Link>
        <Link
          :href="user ? '/dashboard' : '/langganan'"
          class="inline-flex min-h-11 items-center justify-center bg-brand-emerald px-4 text-[13px] font-black text-white"
          @click="closeMenu()"
        >
          {{ user ? 'Workspace' : 'Langganan' }}
        </Link>
      </div>
    </nav>
  </header>
</template>
