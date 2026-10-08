<script setup>
import { computed } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { ArrowLeft, ArrowRight, BookOpen, FileText } from 'lucide-vue-next';
import Navbar from '@/Components/V2/Navbar.vue';
import Footer from '@/Components/V2/Footer.vue';

const props = defineProps({
  contributor: { type: Object, required: true },
  researches: { type: Array, default: () => [] },
  articles: { type: Array, default: () => [] },
});

const page = usePage();
const user = computed(() => page.props.auth?.user ?? null);
const openAuth = (tab = 'login') => router.visit(tab === 'register' ? '/register' : '/login');
const totalWorks = computed(() => props.researches.length + props.articles.length);
const formatDate = (value) => {
  if (!value) return 'Tanggal belum tersedia';
  const date = new Date(value);
  if (Number.isNaN(date.getTime())) return value;
  return new Intl.DateTimeFormat('id-ID', { day: 'numeric', month: 'short', year: 'numeric' }).format(date);
};
</script>

<template>
  <Head>
    <title>{{ contributor.name }} | Kontributor Avenir Research</title>
    <meta name="description" :content="`Profil dan publikasi riset ${contributor.name} di Avenir Research.`">
  </Head>

  <div class="avenir-v2 min-h-[100dvh] overflow-x-clip bg-brand-paper text-brand-ink antialiased">
    <a href="#partner-content" class="public-skip-link">Lewati ke konten utama</a>
    <Navbar :user="user" active="contributor" @auth-request="openAuth" />

    <main id="partner-content" tabindex="-1" class="mx-auto w-full max-w-[1440px] border-x border-brand-border bg-brand-surface">
      <header class="border-b border-brand-border px-4 py-10 sm:px-6 sm:py-14 lg:px-12 lg:py-20">
        <Link href="/mitra#registered-contributors" class="inline-flex items-center gap-2 text-xs font-bold text-brand-muted transition hover:text-brand-emerald">
          <ArrowLeft :size="15" aria-hidden="true" /> Kembali ke daftar kontributor
        </Link>

        <div class="mt-9 grid gap-8 lg:grid-cols-[auto_minmax(0,1fr)_auto] lg:items-end">
          <img :src="contributor.avatar" :alt="contributor.name" class="size-28 border border-brand-border object-cover sm:size-36">
          <div>
            <p class="font-mono text-[10px] font-bold uppercase tracking-[0.16em] text-brand-emerald">Kontributor terverifikasi</p>
            <h1 class="mt-3 text-[clamp(2.4rem,6vw,5.6rem)] font-black leading-[0.9] tracking-[-0.06em]">{{ contributor.name }}</h1>
            <p class="mt-4 text-sm font-semibold text-brand-muted">{{ contributor.role }}</p>
            <div v-if="contributor.specializations?.length" class="mt-5 flex flex-wrap gap-2">
              <span v-for="item in contributor.specializations" :key="item" class="border border-brand-border bg-brand-paper px-3 py-1.5 text-[11px] font-bold">
                {{ item }}
              </span>
            </div>
          </div>
          <div class="grid grid-cols-3 border border-brand-border lg:min-w-72">
            <div class="border-r border-brand-border p-4">
              <strong class="block text-3xl font-black tabular-nums">{{ totalWorks }}</strong>
              <span class="font-mono text-[9px] uppercase tracking-wider text-brand-muted">Total karya</span>
            </div>
            <div class="border-r border-brand-border p-4">
              <strong class="block text-3xl font-black tabular-nums">{{ researches.length }}</strong>
              <span class="font-mono text-[9px] uppercase tracking-wider text-brand-muted">Riset</span>
            </div>
            <div class="p-4">
              <strong class="block text-3xl font-black tabular-nums">{{ articles.length }}</strong>
              <span class="font-mono text-[9px] uppercase tracking-wider text-brand-muted">Artikel</span>
            </div>
          </div>
        </div>
      </header>

      <section class="border-b border-brand-border px-4 py-10 sm:px-6 sm:py-14 lg:px-12" aria-labelledby="research-title">
        <div class="flex items-end justify-between gap-4 border-b-2 border-brand-ink pb-4">
          <div>
            <p class="font-mono text-[10px] font-bold uppercase tracking-[0.14em] text-brand-emerald">Research Desk</p>
            <h2 id="research-title" class="mt-2 text-3xl font-black tracking-[-0.04em] sm:text-4xl">Riset terbit</h2>
          </div>
          <BookOpen :size="22" aria-hidden="true" />
        </div>

        <div v-if="researches.length" class="divide-y divide-brand-border">
          <Link v-for="research in researches" :key="research.id" :href="`/katalog/${research.slug || research.id}`" class="group grid gap-3 py-6 transition hover:text-brand-emerald sm:grid-cols-[100px_minmax(0,1fr)_auto] sm:items-center">
            <span class="font-mono text-xs font-black">{{ research.ticker || 'RISET' }}</span>
            <div>
              <h3 class="text-lg font-black leading-tight">{{ $formatEditorialTitle(research.title) }}</h3>
              <p class="mt-1 text-xs text-brand-muted">{{ research.sector || 'Equity Research' }} · {{ formatDate(research.date || research.created_at) }}</p>
            </div>
            <ArrowRight :size="17" class="transition-transform group-hover:translate-x-1" aria-hidden="true" />
          </Link>
        </div>
        <p v-else class="border-b border-brand-border py-8 text-sm text-brand-muted">Belum ada riset yang diterbitkan.</p>
      </section>

      <section class="px-4 py-10 sm:px-6 sm:py-14 lg:px-12" aria-labelledby="article-title">
        <div class="flex items-end justify-between gap-4 border-b-2 border-brand-ink pb-4">
          <div>
            <p class="font-mono text-[10px] font-bold uppercase tracking-[0.14em] text-brand-emerald">Jurnal Avenir</p>
            <h2 id="article-title" class="mt-2 text-3xl font-black tracking-[-0.04em] sm:text-4xl">Artikel terbit</h2>
          </div>
          <FileText :size="22" aria-hidden="true" />
        </div>

        <div v-if="articles.length" class="grid gap-px bg-brand-border sm:grid-cols-2">
          <Link v-for="article in articles" :key="article.id" :href="`/artikel/${article.slug}`" class="group flex min-h-52 flex-col justify-between bg-brand-surface p-6 transition hover:bg-brand-paper">
            <div>
              <p class="font-mono text-[10px] text-brand-muted">{{ formatDate(article.published_at || article.created_at) }}</p>
              <h3 class="mt-3 text-xl font-black leading-tight group-hover:text-brand-emerald">{{ $formatEditorialTitle(article.title) }}</h3>
              <p v-if="article.excerpt" class="mt-3 line-clamp-2 text-sm leading-6 text-brand-muted">{{ article.excerpt }}</p>
            </div>
            <span class="mt-6 inline-flex items-center gap-2 text-xs font-black">Baca artikel <ArrowRight :size="14" aria-hidden="true" /></span>
          </Link>
        </div>
        <p v-else class="border-b border-brand-border py-8 text-sm text-brand-muted">Belum ada artikel yang diterbitkan.</p>
      </section>
    </main>

    <Footer />
  </div>
</template>
