<script setup>
import { computed } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import NewNavbar from '@/Components/NewNavbar.vue';
import NewFooter from '@/Components/NewFooter.vue';

const props = defineProps({ user: { type: Object, required: true } });
const firstName = computed(() => props.user?.name?.trim().split(' ')[0] || 'Investor');
const membershipLabel = computed(() => props.user?.is_subscriber ? 'Subscriber aktif' : 'Akun reguler');
const workspaceLinks = [
  { index: '01', name: 'Desk Brief', meta: 'Pandangan pasar harian', href: '/desk-brief', action: 'Buka briefing' },
  { index: '02', name: 'Watchlist BEI', meta: 'Screener teknikal & fundamental', href: '/desk-brief/watchlist', action: 'Lihat screener' },
  { index: '03', name: 'Ownership Intelligence', meta: 'Peta kepemilikan lintas emiten', href: '/desk-brief/ownership-intelligence', action: 'Telusuri ownership' },
  { index: '04', name: 'Avenir Terminal', meta: 'Workspace analisis emiten', href: '/avenir-terminal', action: 'Buka terminal' },
];
</script>

<template>
  <Head><title>Market Intelligence Workspace · Avenir Research</title><meta name="description" content="Workspace personal untuk Desk Brief, Watchlist BEI, Ownership Intelligence, dan Avenir Terminal." /></Head>
  <div class="workspace-page">
    <NewNavbar :user="user" />
    <main>
      <section class="workspace-hero shell" aria-labelledby="workspace-title">
        <div class="hero-label"><span>MARKET INTELLIGENCE</span><span>{{ membershipLabel }}</span></div>
        <div class="hero-grid">
          <div><p class="eyebrow">WORKSPACE ANDA</p><h1 id="workspace-title">Selamat datang, {{ firstName }}.</h1></div>
          <p>Mulai dari ringkasan pasar, lanjutkan ke saham yang Anda pantau, lalu buka analisis lebih dalam ketika dibutuhkan.</p>
        </div>
      </section>

      <section class="market-section" aria-labelledby="market-today-title">
        <div class="shell market-grid">
          <div class="market-heading">
            <p class="eyebrow">MULAI DI SINI</p><h2 id="market-today-title">Market intelligence hari ini.</h2>
            <p>Desk Brief merangkum konteks utama sebelum Anda masuk ke screener atau analisis per emiten.</p><Link href="/desk-brief">Baca Desk Brief →</Link>
          </div>
          <dl class="market-guide">
            <div><dt>01</dt><dd><strong>Baca konteks</strong><span>Regime, flow, rotasi sektor, dan risiko pasar.</span></dd></div>
            <div><dt>02</dt><dd><strong>Temukan kandidat</strong><span>Saring peluang melalui Watchlist BEI.</span></dd></div>
            <div><dt>03</dt><dd><strong>Validasi emiten</strong><span>Periksa fundamental, transaksi, dan ownership.</span></dd></div>
          </dl>
        </div>
      </section>

      <section class="workspace-section shell" aria-labelledby="tools-title">
        <div class="section-heading"><div><p class="eyebrow">QUICK ACCESS</p><h2 id="tools-title">Ruang kerja utama</h2></div><span>4 MODUL</span></div>
        <div class="workspace-list">
          <Link v-for="item in workspaceLinks" :key="item.name" :href="item.href" class="workspace-item">
            <span class="item-index">{{ item.index }}</span><div><h3>{{ item.name }}</h3><p>{{ item.meta }}</p></div><span class="item-action">{{ item.action }} →</span>
          </Link>
        </div>
      </section>

      <section class="personal-section shell" aria-labelledby="personal-title">
        <div class="personal-primary"><p class="eyebrow">PERSONAL</p><h2 id="personal-title">Watchlist Saya</h2><p>Simpan emiten dari katalog atau Terminal, lalu kembali ke sini untuk melanjutkan pemantauan.</p><Link href="/watchlist">Buka watchlist saya →</Link></div>
        <aside class="account-panel" aria-labelledby="account-title">
          <div class="account-heading"><span id="account-title">Akun</span><Link href="/profile">Kelola profil</Link></div>
          <dl><div><dt>Nama</dt><dd>{{ user.name }}</dd></div><div><dt>Email</dt><dd>{{ user.email }}</dd></div><div><dt>Akses</dt><dd>{{ membershipLabel }}</dd></div></dl>
        </aside>
      </section>

      <section v-if="user.is_subscriber" class="community-section shell">
        <div><p class="eyebrow">MEMBER ACCESS</p><h2>Diskusi bersama komunitas.</h2></div><p>Ikuti pembahasan pasar dan sesi tanya jawab bersama tim Avenir Research.</p><a href="https://discord.gg/J2YHTNVm" target="_blank" rel="noopener noreferrer">Buka komunitas →</a>
      </section>
    </main>
    <NewFooter />
  </div>
</template>

<style scoped>
:global(html){scroll-behavior:smooth;background:#fff!important}:global(body){margin:0;background:#fff!important}.workspace-page{--emerald:#008f5a;--ink:#111713;--paper:#fff;min-height:100dvh;background:var(--paper);color:var(--ink);font-family:'Roboto',Arial,sans-serif;font-size:16px;line-height:1.5;-webkit-font-smoothing:antialiased}.workspace-page *,.workspace-page *::before,.workspace-page *::after{box-sizing:border-box;border-radius:0!important}.workspace-page a{color:inherit}.workspace-page a:focus-visible{outline:3px solid var(--emerald);outline-offset:3px}.shell{width:min(100% - 48px,1440px);margin-inline:auto}.workspace-hero{padding-top:54px;padding-bottom:76px}.hero-label{display:flex;justify-content:space-between;gap:20px;padding-bottom:14px;border-bottom:1px solid var(--ink);color:var(--emerald);font-size:10px;font-weight:900;letter-spacing:.1em}.hero-grid{display:grid;grid-template-columns:minmax(0,1.55fr) minmax(280px,.55fr);align-items:end;gap:60px;padding-top:58px}.eyebrow{margin:0 0 14px;color:var(--emerald);font-size:10px;font-weight:900;letter-spacing:.1em}.hero-grid h1{max-width:12ch;margin:0;font-size:clamp(48px,7vw,92px);font-weight:900;letter-spacing:-.06em;line-height:.94;text-wrap:balance}.hero-grid>p{max-width:42ch;margin:0 0 6px;font-size:17px;line-height:1.65}.market-section{padding:68px 0 74px;background:var(--ink);color:var(--paper)}.market-grid{display:grid;grid-template-columns:minmax(0,1fr) minmax(340px,.75fr);gap:clamp(60px,10vw,150px)}.market-heading h2,.section-heading h2,.personal-section h2,.community-section h2{margin:0;font-size:clamp(32px,4vw,58px);font-weight:900;letter-spacing:-.045em;line-height:1;text-wrap:balance}.market-heading>p:not(.eyebrow){max-width:52ch;margin:24px 0 30px;line-height:1.65}.market-heading>a,.personal-primary>a,.community-section>a{display:inline-block;border-bottom:2px solid currentColor;font-size:12px;font-weight:900;text-decoration:none}.market-heading>a:hover,.community-section>a:hover{color:var(--emerald)}.market-guide{margin:0;border-top:1px solid var(--paper)}.market-guide>div{display:grid;grid-template-columns:42px 1fr;gap:18px;padding:18px 0;border-bottom:1px solid rgba(255,255,255,.4)}.market-guide dt{color:var(--emerald);font-size:11px;font-weight:900}.market-guide dd{display:grid;gap:4px;margin:0}.market-guide strong{font-size:14px}.market-guide span{color:#c7cec9;font-size:12px}.workspace-section{padding-top:78px;padding-bottom:86px}.section-heading{display:flex;align-items:end;justify-content:space-between;gap:24px;padding-bottom:18px;border-bottom:4px solid var(--ink)}.section-heading>span{color:var(--emerald);font-size:10px;font-weight:900;letter-spacing:.1em}.workspace-list{border-bottom:1px solid var(--ink)}.workspace-item{display:grid;grid-template-columns:60px minmax(0,1fr) auto;align-items:center;gap:24px;min-height:114px;padding:20px 16px 20px 0;border-bottom:1px solid var(--ink);text-decoration:none;transition:background-color 160ms ease,color 160ms ease,padding 160ms ease}.workspace-item:hover{padding-left:16px;background:var(--emerald);color:var(--paper)}.item-index{font-size:11px;font-weight:900}.workspace-item h3{margin:0;font-size:clamp(22px,2.5vw,34px);font-weight:900;letter-spacing:-.035em}.workspace-item p{margin:5px 0 0;font-size:12px}.item-action{font-size:12px;font-weight:900}.personal-section{display:grid;grid-template-columns:1fr 1fr;margin-bottom:80px;border:1px solid var(--ink)}.personal-primary{min-height:330px;padding:clamp(30px,4vw,56px);border-right:1px solid var(--ink)}.personal-primary>p:not(.eyebrow){max-width:46ch;margin:24px 0 38px;line-height:1.65}.personal-primary>a:hover{color:var(--emerald)}.account-panel{padding:clamp(30px,4vw,56px)}.account-heading{display:flex;justify-content:space-between;gap:20px;padding-bottom:16px;border-bottom:2px solid var(--ink);font-size:12px;font-weight:900}.account-heading a{color:var(--emerald);text-decoration:none}.account-panel dl{margin:0}.account-panel dl>div{display:grid;grid-template-columns:100px minmax(0,1fr);gap:20px;padding:16px 0;border-bottom:1px solid var(--ink);font-size:12px}.account-panel dt{font-weight:900}.account-panel dd{min-width:0;margin:0;overflow-wrap:anywhere;text-align:right}.community-section{display:grid;grid-template-columns:minmax(0,1fr) minmax(260px,.7fr) auto;align-items:center;gap:48px;margin-bottom:80px;padding:clamp(30px,4vw,54px);background:var(--emerald);color:var(--paper)}.community-section .eyebrow{color:var(--paper)}.community-section>p{max-width:42ch;margin:0;font-size:14px;line-height:1.6}.community-section>a{white-space:nowrap}
@media(max-width:820px){.shell{width:min(100% - 32px,1440px)}.hero-grid,.market-grid{grid-template-columns:1fr;gap:34px}.personal-section{grid-template-columns:1fr}.personal-primary{border-right:0;border-bottom:1px solid var(--ink)}.community-section{grid-template-columns:1fr;gap:24px}}
@media(max-width:560px){.shell{width:min(100% - 24px,1440px)}.workspace-hero{padding-top:36px;padding-bottom:58px}.hero-grid{padding-top:42px}.hero-grid h1{font-size:clamp(44px,13vw,62px)}.workspace-item{grid-template-columns:34px minmax(0,1fr);min-height:104px;padding-right:0}.item-action{grid-column:2}.personal-section,.community-section{width:100%;margin-bottom:54px}.account-panel dl>div{grid-template-columns:1fr;gap:5px}.account-panel dd{text-align:left}}
@media(prefers-reduced-motion:reduce){.workspace-page *,.workspace-page *::before,.workspace-page *::after{scroll-behavior:auto!important;transition-duration:.01ms!important}}
</style>
