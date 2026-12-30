<script setup>
import { onMounted, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import { Moon, Sun } from 'lucide-vue-next';

defineProps({
  user: { type: Object, default: null },
  active: { type: String, default: '' },
});

const emit = defineEmits(['auth-request']);
const menuOpen = ref(false);
const isDark = ref(false);

const applyTheme = (dark) => {
  isDark.value = dark;
  document.documentElement.dataset.theme = dark ? 'dark' : 'light';
};

const toggleTheme = () => {
  const nextTheme = !isDark.value;
  applyTheme(nextTheme);
  localStorage.setItem('avenir-theme', nextTheme ? 'dark' : 'light');
};

onMounted(() => {
  const savedTheme = localStorage.getItem('avenir-theme');
  const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
  applyTheme(savedTheme ? savedTheme === 'dark' : prefersDark);
});

const requestAuth = (tab = 'login') => {
  menuOpen.value = false;
  emit('auth-request', tab);
};
</script>

<template>
  <header class="new-site-header">
    <div class="new-masthead new-shell">
      <Link href="/" class="new-wordmark" aria-label="Avenir Research, halaman utama">
        <img src="/images/logo.png" alt="Avenir Research" width="150" height="40">
      </Link>

      <nav class="new-corporate-nav" aria-label="Navigasi perusahaan">
        <Link href="/tentang" :aria-current="active === 'about' ? 'page' : undefined">Tentang Kami</Link>
        <Link href="/langganan" :aria-current="active === 'subscription' ? 'page' : undefined">Paket Langganan</Link>
        <Link href="/mitra" :aria-current="active === 'contributor' ? 'page' : undefined">Contributor</Link>
      </nav>

      <div class="new-header-actions">
        <button
          class="new-theme-toggle"
          type="button"
          :aria-label="isDark ? 'Gunakan mode terang' : 'Gunakan mode gelap'"
          :title="isDark ? 'Mode terang' : 'Mode gelap'"
          @click="toggleTheme"
        >
          <Sun v-if="isDark" :size="16" :stroke-width="1.8" aria-hidden="true" />
          <Moon v-else :size="16" :stroke-width="1.8" aria-hidden="true" />
        </button>
        <button v-if="!user" class="new-login-link" type="button" @click="requestAuth('login')">Masuk</button>
        <Link v-else href="/profile" class="new-login-link">Profil</Link>
        <Link v-if="user" href="/dashboard" class="new-workspace-button">WORKSPACE</Link>
        <Link v-else href="/langganan" class="new-subscribe-button">SUBSCRIBE</Link>
        <button
          class="new-menu-toggle"
          :class="{ 'is-open': menuOpen }"
          type="button"
          :aria-expanded="menuOpen"
          :aria-label="menuOpen ? 'Tutup menu' : 'Buka menu'"
          aria-controls="new-mobile-menu"
          @click="menuOpen = !menuOpen"
        >
          <span></span>
          <span></span>
          <span></span>
        </button>
      </div>
    </div>

    <div class="new-section-nav-wrap">
      <nav class="new-section-nav new-shell" aria-label="Navigasi utama">
        <div class="new-primary-links">
          <Link href="/artikel" :aria-current="active === 'articles' ? 'page' : undefined">Artikel</Link>
          <Link href="/news" :aria-current="active === 'news' ? 'page' : undefined">Berita</Link>
          <Link href="/katalog" :aria-current="active === 'research' ? 'page' : undefined">Research Desk</Link>
        </div>
        <div class="new-tool-links">
          <span>MARKET INTELLIGENCE</span>
          <a href="/dashboard-makro/domestik" rel="nofollow" :aria-current="active === 'desk-brief' ? 'page' : undefined">Dashboard Makro</a>
          <Link href="/desk-brief/watchlist" rel="nofollow" :aria-current="active === 'watchlist' ? 'page' : undefined">Technical Labs</Link>
          <Link href="/desk-brief/ownership-intelligence" rel="nofollow" :aria-current="active === 'ownership' ? 'page' : undefined">Ownership</Link>
          <Link href="/avenir-terminal" rel="nofollow" :aria-current="active === 'terminal' ? 'page' : undefined">Terminal</Link>
        </div>
      </nav>
    </div>

    <nav v-if="menuOpen" id="new-mobile-menu" class="new-mobile-menu" aria-label="Menu mobile">
      <Link href="/artikel" :aria-current="active === 'articles' ? 'page' : undefined" @click="menuOpen = false">Artikel</Link>
      <Link href="/news" :aria-current="active === 'news' ? 'page' : undefined" @click="menuOpen = false">Berita</Link>
      <Link href="/katalog" :aria-current="active === 'research' ? 'page' : undefined" @click="menuOpen = false">Research Desk</Link>
      <div class="new-mobile-label">MARKET INTELLIGENCE</div>
      <a href="/dashboard-makro/domestik" rel="nofollow" :aria-current="active === 'desk-brief' ? 'page' : undefined" @click="menuOpen = false">Dashboard Makro — Domestik</a>
      <a href="/dashboard-makro/global" rel="nofollow" @click="menuOpen = false">Dashboard Makro — Global</a>
      <Link href="/desk-brief/watchlist" rel="nofollow" :aria-current="active === 'watchlist' ? 'page' : undefined" @click="menuOpen = false">Technical Labs</Link>
      <Link href="/desk-brief/ownership-intelligence" rel="nofollow" :aria-current="active === 'ownership' ? 'page' : undefined" @click="menuOpen = false">Ownership Intelligence</Link>
      <Link href="/avenir-terminal" rel="nofollow" :aria-current="active === 'terminal' ? 'page' : undefined" @click="menuOpen = false">Terminal</Link>
      <div class="new-mobile-label">PERUSAHAAN</div>
      <Link href="/tentang" :aria-current="active === 'about' ? 'page' : undefined" @click="menuOpen = false">Tentang Kami</Link>
      <Link href="/langganan" :aria-current="active === 'subscription' ? 'page' : undefined" @click="menuOpen = false">Paket Langganan</Link>
      <Link href="/mitra" :aria-current="active === 'contributor' ? 'page' : undefined" @click="menuOpen = false">Contributor</Link>
      <button v-if="!user" type="button" @click="requestAuth('login')">Masuk</button>
      <Link v-else href="/profile" @click="menuOpen = false">Kelola Profil</Link>
      <Link v-if="user" href="/dashboard" class="new-mobile-workspace" @click="menuOpen = false">Buka Workspace</Link>
    </nav>
  </header>
</template>

<style scoped>
.new-site-header { --emerald:var(--brand-accent, #1C3327); --primary:var(--brand-primary, #1C3327); --primary-ink:var(--brand-primary-ink, #FFFFFF); --ink:var(--brand-ink, #111713); --paper:var(--brand-paper, #F5F8F6); position:relative; z-index:20; border-bottom:1px solid var(--brand-border, var(--ink)); background:var(--brand-surface, var(--paper)); color:var(--ink); font-family:system-ui; }
.new-shell { width:min(100% - 48px,1440px); margin-inline:auto; }
.new-masthead { min-height:72px; display:grid; grid-template-columns:240px minmax(0,1fr) auto; align-items:center; gap:32px; }
.new-wordmark { display:inline-flex; width:fit-content; text-decoration:none; }
.new-wordmark img { width:150px; height:40px; display:block; object-fit:contain; }
.new-corporate-nav,.new-header-actions,.new-section-nav,.new-primary-links,.new-tool-links { display:flex; align-items:center; }
.new-corporate-nav { justify-content:center; width:100%; gap:clamp(18px,2vw,34px); }
.new-corporate-nav a,.new-login-link { border:0; background:transparent; color:var(--ink); font:inherit; font-size:13px; font-weight:600; text-decoration:none; cursor:pointer; }
.new-corporate-nav a:hover,.new-login-link:hover,.new-section-nav a:hover { color:var(--emerald); text-decoration:underline; text-underline-offset:4px; }
.new-corporate-nav a[aria-current='page'],.new-section-nav a[aria-current='page'] { color:var(--emerald); text-decoration:underline; text-underline-offset:5px; }
.new-header-actions { gap:18px; }
.new-theme-toggle { width:32px; height:32px; display:inline-grid; place-items:center; border:1px solid color-mix(in srgb, var(--ink) 35%, transparent); background:transparent; color:var(--ink); cursor:pointer; transition:background-color 160ms ease,color 160ms ease,border-color 160ms ease; }
.new-theme-toggle:hover { border-color:var(--emerald); background:var(--emerald); color:var(--paper); }
.new-subscribe-button,.new-workspace-button { min-height:40px; display:inline-flex; align-items:center; justify-content:center; padding:0 18px; border:1px solid var(--primary); background:var(--primary); color:var(--primary-ink)!important; font-size:11px; font-weight:900; letter-spacing:.08em; text-decoration:none; transition:background-color 160ms ease,border-color 160ms ease,transform 160ms ease; }
.new-subscribe-button:hover,.new-workspace-button:hover { border-color:var(--ink); background:var(--ink); color:var(--paper)!important; }
.new-subscribe-button:active,.new-workspace-button:active { transform:translateY(1px); }
.new-menu-toggle { width:40px; height:40px; display:none; flex-direction:column; align-items:center; justify-content:center; gap:5px; padding:0; border:0; background:transparent; color:var(--ink); cursor:pointer; }
.new-menu-toggle span { width:22px; height:2px; display:block; background:currentColor; transition:transform 160ms ease, opacity 160ms ease; }
.new-menu-toggle.is-open span:nth-child(1) { transform:translateY(7px) rotate(45deg); }
.new-menu-toggle.is-open span:nth-child(2) { opacity:0; }
.new-menu-toggle.is-open span:nth-child(3) { transform:translateY(-7px) rotate(-45deg); }
.new-section-nav-wrap { border-top:1px solid var(--ink); }
.new-section-nav { min-height:46px; justify-content:space-between; }
.new-primary-links { gap:28px; }
.new-tool-links { gap:clamp(16px,1.8vw,28px); }
.new-section-nav a { color:var(--ink); font-size:14px; font-weight:800; text-decoration:none; }
.new-tool-links>span { padding-right:18px; border-right:1px solid var(--ink); color:var(--emerald); font-size:9px; font-weight:900; letter-spacing:.1em; }
.new-mobile-menu { display:none; }
.new-mobile-label { min-height:34px; display:flex; align-items:end; padding:0 16px 8px; border-bottom:1px solid var(--ink); background:var(--ink); color:var(--emerald); font-size:9px; font-weight:900; letter-spacing:.12em; }
.new-site-header a:focus-visible,.new-site-header button:focus-visible { outline:3px solid var(--emerald); outline-offset:3px; }
@media (max-width:1180px) { .new-masthead { grid-template-columns:210px minmax(0,1fr) auto; gap:18px; } .new-corporate-nav { gap:16px; } .new-corporate-nav a { font-size:12px; } .new-section-nav a { font-size:12px; } .new-tool-links>span { padding-right:12px; } }
@media (max-width:900px) { .new-shell { width:min(100% - 32px,1440px); } .new-masthead { min-height:64px; grid-template-columns:1fr auto; } .new-corporate-nav,.new-login-link,.new-section-nav-wrap { display:none; } .new-header-actions { gap:12px; } .new-menu-toggle { display:flex; } .new-mobile-menu { display:grid; grid-template-columns:1fr; border-top:1px solid var(--ink); } .new-mobile-menu a,.new-mobile-menu button { min-height:50px; display:flex; align-items:center; padding:0 16px; border:0; border-bottom:1px solid var(--ink); background:var(--paper); color:var(--ink); font:inherit; font-size:13px; font-weight:800; text-align:left; text-decoration:none; } .new-mobile-menu a[aria-current='page'] { color:var(--emerald); } .new-mobile-menu .new-mobile-workspace { background:var(--emerald); color:var(--paper); } }
@media (max-width:560px) { .new-shell { width:min(100% - 24px,1440px); } .new-wordmark img { width:132px; height:auto; } .new-subscribe-button,.new-workspace-button { min-height:36px; padding-inline:12px; font-size:9px; } }
@media (prefers-reduced-motion:reduce) { .new-site-header * { transition-duration:.01ms!important; } }
:global(html[data-theme='dark']) .new-site-header { --ink:#e8eee9; --paper:#111613; --emerald:#25a873; }
</style>
