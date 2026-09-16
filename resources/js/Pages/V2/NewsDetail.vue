<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { ArrowRight, ArrowUp, Clock3, LockKeyhole } from 'lucide-vue-next';
import Navbar from '@/Components/V2/Navbar.vue';
import Footer from '@/Components/V2/Footer.vue';

const props = defineProps({ news: { type: Object, required: true }, relatedNews: { type: Array, default: () => [] } });
const page = usePage();
const user = computed(() => page.props.auth?.user ?? null);
const isLocked = computed(() => props.news.is_paid && !props.news.is_unlocked);
const openAuth = (tab = 'login') => router.visit(tab === 'register' ? '/register' : '/login');
const author = computed(() => props.news.author?.name || 'Tim Avenir Research');
const description = computed(() => String(props.news.excerpt || props.news.content || '').replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 160));
const sentiment = computed(() => String(props.news.sentiment || '').trim().toLowerCase());
const sentimentLabel = computed(() => {
  if (sentiment.value.includes('posit') || sentiment.value.includes('bullish')) return 'Sentimen positif';
  if (sentiment.value.includes('negat') || sentiment.value.includes('bearish')) return 'Sentimen negatif';
  return 'Sentimen netral';
});
const sentimentTone = computed(() => {
  if (sentiment.value.includes('posit') || sentiment.value.includes('bullish')) return 'sentiment-positive';
  if (sentiment.value.includes('negat') || sentiment.value.includes('bearish')) return 'sentiment-negative';
  return 'sentiment-neutral';
});
const showScrollTop = ref(false);
const updateScrollTop = () => { showScrollTop.value = window.scrollY > 480; };
const scrollToTop = () => window.scrollTo({ top: 0, behavior: 'smooth' });

onMounted(() => window.addEventListener('scroll', updateScrollTop, { passive: true }));
onBeforeUnmount(() => window.removeEventListener('scroll', updateScrollTop));
</script>

<template>
  <Head>
    <title>{{ news.title }} | Avenir Research</title>
    <meta name="description" :content="description || 'Berita pasar terbaru dari Avenir Research.'" />
    <link rel="canonical" :href="`https://researchavenir.com/news/${news.slug}`" />
    <meta property="og:type" content="article" />
    <meta property="og:title" :content="`${news.title} | Avenir Research`" />
    <meta property="og:description" :content="description" />
    <meta v-if="news.cover_image" property="og:image" :content="news.cover_image" />
  </Head>

  <div class="avenir-v2 min-h-[100dvh] overflow-x-clip bg-brand-paper text-brand-ink antialiased">
    <a href="#news-detail-main" class="public-skip-link">Lewati ke konten utama</a>
    <Navbar :user="user" active="news" @auth-request="openAuth" />
    <main id="news-detail-main" tabindex="-1" class="mx-auto w-full max-w-[1440px] border-x border-brand-border bg-brand-surface">
      <article class="pb-14 sm:pb-20">
        <nav class="flex min-h-12 items-center gap-2 border-b border-brand-border px-3 font-mono text-[10px] font-bold uppercase tracking-[.1em] text-brand-muted sm:px-6 lg:px-0" aria-label="Breadcrumb"><Link href="/" class="transition hover:text-brand-emerald">Beranda</Link><span aria-hidden="true">/</span><Link href="/news" class="transition hover:text-brand-emerald">Market News</Link><span aria-hidden="true">/</span><span class="truncate text-brand-ink" aria-current="page">{{ news.category || 'Berita' }}</span></nav>
        <header class="border-b-2 border-brand-ink px-3 py-10 sm:px-6 sm:py-14 lg:px-12 lg:py-20">
          <div class="max-w-[1050px]"><div class="flex flex-wrap items-center gap-x-3 gap-y-2 font-mono text-[10px] font-bold uppercase tracking-[.12em]"><span v-if="news.category" class="text-brand-emerald">{{ news.category }}</span><span v-if="news.is_paid" class="inline-flex items-center gap-1.5 border border-brand-emerald/45 px-2 py-1 text-brand-emerald"><LockKeyhole :size="11" /> Premium</span><span v-if="news.sentiment" class="sentiment-badge" :class="sentimentTone">{{ sentimentLabel }}</span></div><h1 class="mt-5 max-w-[19ch] text-[clamp(2.55rem,6vw,6.5rem)] font-black leading-[.92] tracking-[-.07em] text-brand-ink">{{ news.title }}</h1><div class="mt-8 flex flex-wrap gap-x-3 gap-y-2 font-mono text-[10px] leading-5 text-brand-muted"><span>Oleh {{ author }}</span><span aria-hidden="true">/</span><time>{{ news.published_at || 'Terbaru' }}</time><span v-if="news.source" aria-hidden="true">/</span><span v-if="news.source">{{ news.source }}</span></div></div>
        </header>
        <figure v-if="news.cover_image" class="border-b border-brand-border bg-brand-soft"><img :src="news.cover_image" :alt="news.title" class="mx-auto aspect-[16/8] max-h-[680px] w-full object-cover" /></figure>
        <div class="news-detail-layout mx-auto mt-10 max-w-[1180px] px-3 sm:mt-14 sm:px-6 lg:grid lg:grid-cols-[minmax(0,780px)_minmax(240px,1fr)] lg:gap-14 lg:px-0">
        <section class="min-w-0">
          <div class="news-rich-content public-rich-content" v-html="news.content" />
          <div v-if="isLocked" class="premium-gate mt-12" role="region" aria-label="Akses premium"><div><p class="font-mono text-[10px] font-bold uppercase tracking-[.14em] text-emerald-300">Akses premium</p><h2 class="mt-4 max-w-[15ch] text-[clamp(2rem,4vw,3.6rem)] font-black leading-[.94] tracking-[-.055em]">Buka analisis pasar secara utuh.</h2><p class="mt-5 max-w-[50ch] text-sm leading-6 text-white/70">Akun gratis memberi Anda jalur ke trial. Paket Pro membuka Research Desk, artikel premium, dan Market News.</p></div><div class="premium-gate-actions"><Link :href="user ? '/langganan' : '/register'" class="inline-flex min-h-11 items-center justify-between bg-emerald-300 px-4 text-xs font-black text-[#07110b] transition hover:bg-white">{{ user ? 'Pilih akses' : 'Buat akun gratis' }} <ArrowRight :size="15" /></Link><Link href="/langganan" class="inline-flex min-h-11 items-center justify-center border border-white/30 px-4 text-xs font-bold text-white transition hover:border-emerald-300 hover:text-emerald-200">Bandingkan paket</Link></div></div>
        </section>
        <aside v-if="relatedNews.length" class="related-news mt-12 border-t border-brand-border pt-8 lg:sticky lg:top-24 lg:mt-0 lg:self-start lg:border-t-0 lg:border-l lg:pl-8 lg:pt-0" aria-labelledby="related-news-title"><div class="flex items-end justify-between gap-4 border-b-2 border-brand-ink pb-4"><h2 id="related-news-title" class="text-2xl font-black leading-none tracking-[-.05em]">Berita terkait</h2><span class="font-mono text-[10px] text-brand-muted">{{ relatedNews.length }}</span></div><div class="divide-y divide-brand-border"><Link v-for="item in relatedNews" :key="item.id" :href="`/news/${item.slug}`" class="group block py-5"><p class="font-mono text-[10px] font-bold uppercase tracking-[.1em] text-brand-emerald">{{ item.category || 'Market news' }}</p><h3 class="mt-2 text-base font-black leading-[1.12] tracking-[-.03em] transition group-hover:text-brand-emerald">{{ item.title }}</h3><p class="mt-3 flex items-center gap-2 font-mono text-[10px] text-brand-muted"><Clock3 :size="12" /> {{ item.published_at || 'Terbaru' }}</p></Link></div><Link href="/news" class="mt-5 inline-flex items-center gap-2 font-mono text-[10px] font-bold uppercase tracking-[.1em] text-brand-emerald transition hover:text-brand-ink">Semua berita <ArrowRight :size="13" /></Link></aside>
        </div>
      </article>
    </main>
    <button v-show="showScrollTop" type="button" class="scroll-top-button" aria-label="Kembali ke atas" @click="scrollToTop"><ArrowUp :size="18" /><span>Ke atas</span></button>
    <Footer />
  </div>
</template>

<style scoped>
.news-rich-content :deep(*) { max-width: 100%; }
.news-rich-content :deep(p), .news-rich-content :deep(li) { max-width: 68ch; color: var(--brand-ink); font-size: clamp(1rem, 1.2vw, 1.125rem); line-height: 1.85; }
.news-rich-content :deep(p) { margin: 0 0 1.6rem; }
.news-rich-content :deep(h2) { max-width: 24ch; margin: 3.5rem 0 1.15rem; padding-top: 1.2rem; border-top: 1px solid var(--brand-border); font-size: clamp(1.65rem, 3vw, 2.45rem); font-weight: 900; letter-spacing: -.045em; line-height: 1; }
.news-rich-content :deep(h3) { margin: 2.2rem 0 .9rem; font-size: 1.3rem; font-weight: 800; letter-spacing: -.025em; }
.news-rich-content :deep(a) { color: var(--brand-emerald); font-weight: 700; text-decoration: underline; text-underline-offset: .18em; }
.news-rich-content :deep(ul), .news-rich-content :deep(ol) { max-width: 66ch; margin: 0 0 1.8rem; padding-left: 1.3rem; }
.news-rich-content :deep(img), .news-rich-content :deep(iframe) { display: block; width: 100%; height: auto; margin: 2rem 0; }
.news-rich-content :deep(iframe) { min-height: 300px; }
.news-rich-content :deep(table) { display: block; width: 100%; overflow-x: auto; border-collapse: collapse; font-size: .82rem; }
.news-rich-content :deep(th), .news-rich-content :deep(td) { min-width: 8rem; border: 1px solid var(--brand-border); padding: .7rem .85rem; text-align: left; }
.news-rich-content :deep(th) { background: var(--brand-soft); font-family: var(--font-mono); font-size: .68rem; text-transform: uppercase; }
.premium-gate { display:grid; gap:2rem; padding:clamp(1.5rem,4vw,3.25rem); background:#101713; color:#f4f8f5; border:1px solid rgba(110,231,161,.35); box-shadow:10px 10px 0 rgba(37,168,115,.2); }
.premium-gate-actions { display:grid; gap:.75rem; align-content:end; min-width:min(100%,17rem); }
.sentiment-badge { display:inline-flex; align-items:center; border:1px solid currentColor; padding:.3rem .5rem; font-weight:800; }
.sentiment-positive { color:#047857; background:#ecfdf5; }.sentiment-neutral { color:#a16207; background:#fffbeb; }.sentiment-negative { color:#b91c1c; background:#fef2f2; }
:global(html[data-theme='dark']) .sentiment-positive { color:#86efac; background:rgba(22,101,52,.38); }:global(html[data-theme='dark']) .sentiment-neutral { color:#fde68a; background:rgba(146,64,14,.35); }:global(html[data-theme='dark']) .sentiment-negative { color:#fca5a5; background:rgba(153,27,27,.38); }
.scroll-top-button { position:fixed; right:1rem; bottom:1rem; z-index:40; display:inline-flex; min-height:2.75rem; align-items:center; gap:.45rem; border:1px solid var(--brand-border); background:var(--brand-ink); padding:.65rem .8rem; color:var(--brand-paper); font-family:var(--font-mono); font-size:.65rem; font-weight:700; letter-spacing:.08em; text-transform:uppercase; box-shadow:0 10px 24px rgba(0,0,0,.2); transition:transform .18s ease, background-color .18s ease; }
.scroll-top-button:hover { transform:translateY(-2px); background:var(--brand-emerald); color:#07110b; }
@media (min-width:640px) { .premium-gate { grid-template-columns:minmax(0,1fr) minmax(13rem,.52fr); align-items:end; } }
</style>
