<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { ArrowRight, ArrowUp, Eye, Heart, MessageCircle, Share2 } from 'lucide-vue-next';
import Navbar from '@/Components/V2/Navbar.vue';
import Footer from '@/Components/V2/Footer.vue';

const props = defineProps({ article: { type: Object, required: true } });
const page = usePage();
const user = computed(() => page.props.auth?.user ?? null);
const articleRef = ref(null);
const isLocked = computed(() => props.article.is_paid && !props.article.is_unlocked);
const isLiked = ref(props.article.is_liked ?? false);
const likesCount = ref(props.article.likes_count ?? 0);
const sharesCount = ref(props.article.shares_count ?? 0);
const commentsOpen = ref(false);
const feedback = ref('');
const showScrollTop = ref(false);
const form = useForm({ content: '' });
const author = computed(() => props.article.author?.name || (typeof props.article.author === 'string' ? props.article.author : 'Tim Avenir Research'));
const description = computed(() => String(props.article.excerpt || props.article.content || '').replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 160));
const sentiment = computed(() => String(props.article.sentiment || '').trim().toLowerCase());
const sentimentLabel = computed(() => {
  if (sentiment.value === 'positive') return 'Sentimen positif';
  if (sentiment.value === 'negative') return 'Sentimen negatif';
  return 'Sentimen netral';
});
const sentimentTone = computed(() => `sentiment-${sentiment.value || 'neutral'}`);
const openAuth = (tab = 'login') => router.visit(tab === 'register' ? '/register' : '/login');
const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content ?? '';
const updateScrollTop = () => { showScrollTop.value = window.scrollY > 480; };
const scrollToTop = () => window.scrollTo({ top: 0, behavior: 'smooth' });

const enhanceContent = async () => {
  await nextTick();
  const container = articleRef.value;
  if (!container) return;
  container.querySelectorAll('table').forEach((table) => {
    if (!table.parentElement?.classList.contains('article-table-scroll')) {
      const wrapper = document.createElement('div');
      wrapper.className = 'article-table-scroll';
      table.parentNode.insertBefore(wrapper, table);
      wrapper.appendChild(table);
    }
  });
  for (const oldScript of Array.from(container.querySelectorAll('script'))) {
    if (oldScript.src && document.querySelector(`script[src="${oldScript.src}"]`)) { oldScript.remove(); continue; }
    const script = document.createElement('script');
    Array.from(oldScript.attributes).forEach((attribute) => script.setAttribute(attribute.name, attribute.value));
    script.textContent = oldScript.textContent;
    document.body.appendChild(script);
    oldScript.remove();
  }
};

const showFeedback = (message) => { feedback.value = message; window.setTimeout(() => { feedback.value = ''; }, 2600); };
const toggleLike = async () => {
  if (!user.value) return router.visit('/login');
  try {
    const response = await fetch(`/interaction/article/${props.article.id}/like`, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf(), Accept: 'application/json' } });
    const data = await response.json(); isLiked.value = data.is_liked; likesCount.value = data.likes_count;
  } catch { showFeedback('Kami tidak dapat menyimpan reaksi Anda.'); }
};
const share = async () => {
  const payload = { title: props.article.title, text: `${props.article.title} — Avenir Research`, url: window.location.href };
  try { if (navigator.share) await navigator.share(payload); else { await navigator.clipboard.writeText(payload.url); showFeedback('Tautan artikel disalin.'); } } catch { return; }
  try { const response = await fetch(`/interaction/article/${props.article.id}/share`, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf(), Accept: 'application/json' } }); const data = await response.json(); sharesCount.value = data.shares_count; } catch { /* share remains useful even if counter fails */ }
};
const submitComment = () => {
  if (!user.value) return router.visit('/login');
  form.post(`/interaction/article/${props.article.id}/comment`, { preserveScroll: true, onSuccess: () => { form.reset(); showFeedback('Komentar Anda terkirim.'); } });
};
onMounted(() => {
  enhanceContent();
  window.addEventListener('scroll', updateScrollTop, { passive: true });
});
onBeforeUnmount(() => window.removeEventListener('scroll', updateScrollTop));
watch(() => props.article.content, enhanceContent);
</script>

<template>
  <Head>
    <title>{{ article.title }} | Avenir Research</title>
    <meta name="description" :content="description || 'Artikel riset dari Avenir Research.'" />
    <link rel="canonical" :href="`https://researchavenir.com/artikel/${article.slug}`" />
    <meta property="og:type" content="article" /><meta property="og:title" :content="`${article.title} | Avenir Research`" /><meta property="og:description" :content="description" /><meta v-if="article.cover_image" property="og:image" :content="article.cover_image" />
  </Head>
  <div class="avenir-v2 min-h-[100dvh] overflow-x-clip bg-brand-paper text-brand-ink antialiased">
    <a href="#article-detail-main" class="public-skip-link">Lewati ke konten utama</a><Navbar :user="user" active="articles" @auth-request="openAuth" />
    <main id="article-detail-main" tabindex="-1" class="mx-auto w-full max-w-[1440px] border-x border-brand-border bg-brand-surface">
      <article class="pb-14 sm:pb-20">
        <nav class="flex min-h-12 items-center gap-2 border-b border-brand-border px-3 font-mono text-[10px] font-bold uppercase tracking-[.1em] text-brand-muted sm:px-6 lg:px-0" aria-label="Breadcrumb"><Link href="/" class="transition hover:text-brand-emerald">Beranda</Link><span aria-hidden="true">/</span><Link href="/artikel" class="transition hover:text-brand-emerald">Artikel</Link><span aria-hidden="true">/</span><span class="truncate text-brand-ink" aria-current="page">{{ article.category || 'Jurnal Avenir' }}</span></nav>
        <header class="border-b-2 border-brand-ink px-3 py-10 sm:px-6 sm:py-14 lg:px-12 lg:py-20"><div class="max-w-[1050px]"><div class="flex flex-wrap items-center gap-2 font-mono text-[10px] font-bold uppercase tracking-[.14em]"><span class="text-brand-emerald">{{ article.category || 'Jurnal Avenir' }}</span><span v-if="article.sentiment" class="sentiment-badge" :class="sentimentTone">{{ sentimentLabel }}</span></div><h1 class="mt-5 max-w-[19ch] text-[clamp(2.55rem,6vw,6.5rem)] font-black leading-[.92] tracking-[-.07em]">{{ article.title }}</h1><p v-if="article.excerpt" class="mt-7 max-w-[62ch] text-[15px] leading-7 text-brand-muted">{{ article.excerpt }}</p><div class="mt-8 flex flex-wrap gap-x-3 gap-y-2 font-mono text-[10px] leading-5 text-brand-muted"><span>Oleh {{ author }}</span><span aria-hidden="true">/</span><time>{{ article.published_at || 'Terbaru' }}</time><span v-if="article.read_time" aria-hidden="true">/</span><span v-if="article.read_time">{{ article.read_time }} menit baca</span></div></div></header>
        <figure v-if="article.cover_image" class="border-b border-brand-border bg-brand-soft"><img :src="article.cover_image" :alt="article.title" class="mx-auto aspect-[16/8] max-h-[680px] w-full object-cover" /></figure>
        <div class="mx-auto flex max-w-[780px] flex-wrap border-b border-brand-border font-mono text-[10px] font-bold uppercase tracking-[.08em]"><button type="button" class="article-action" :class="isLiked ? 'text-brand-emerald' : ''" @click="toggleLike"><Heart :size="15" :fill="isLiked ? 'currentColor' : 'none'" /> {{ likesCount }} suka</button><button type="button" class="article-action" @click="commentsOpen = !commentsOpen"><MessageCircle :size="15" /> {{ article.comments_count ?? 0 }} komentar</button><span class="article-stat"><Eye :size="15" /> {{ article.views_count ?? 0 }} tayangan</span><button type="button" class="article-action" @click="share"><Share2 :size="15" /> {{ sharesCount }} bagikan</button></div>
        <section v-if="commentsOpen" class="mx-auto max-w-[780px] border-b border-brand-border px-3 py-8 sm:px-6" aria-labelledby="comments-title"><h2 id="comments-title" class="text-2xl font-black tracking-[-.04em]">Komentar</h2><form v-if="user" class="mt-5" @submit.prevent="submitComment"><label class="grid gap-2"><span class="font-mono text-[10px] font-bold uppercase tracking-[.1em] text-brand-muted">Tanggapan Anda</span><textarea v-model="form.content" rows="4" required class="w-full border border-brand-border bg-brand-paper p-3 text-sm outline-none placeholder:text-brand-muted focus:border-brand-emerald" placeholder="Tulis komentar atau pertanyaan Anda."></textarea></label><p v-if="form.errors.content" class="mt-2 text-xs text-red-600">{{ form.errors.content }}</p><button class="mt-3 min-h-11 bg-brand-ink px-4 text-xs font-bold text-brand-paper transition hover:bg-brand-emerald" :disabled="form.processing">{{ form.processing ? 'Mengirim…' : 'Kirim komentar' }}</button></form><p v-else class="mt-4 text-sm text-brand-muted">Masuk untuk ikut berdiskusi. <Link href="/login" class="font-bold text-brand-emerald underline">Masuk</Link></p><ol v-if="article.comments?.length" class="mt-7 divide-y divide-brand-border"><li v-for="comment in article.comments" :key="comment.id" class="py-5"><div class="flex flex-wrap justify-between gap-2 font-mono text-[10px]"><strong>{{ comment.author_name }}</strong><time class="text-brand-muted">{{ comment.date }}</time></div><p class="mt-2 whitespace-pre-wrap text-sm leading-6 text-brand-muted">{{ comment.content }}</p></li></ol></section>
        <section class="relative mx-auto mt-10 max-w-[780px] px-3 sm:mt-14 sm:px-6"><div ref="articleRef" class="article-rich-content public-rich-content" v-html="article.content" /><div v-if="isLocked" class="premium-gate mt-12"><div><p class="font-mono text-[10px] font-bold uppercase tracking-[.14em] text-emerald-300">Akses premium</p><h2 class="mt-4 max-w-[15ch] text-[clamp(2rem,4vw,3.6rem)] font-black leading-[.94] tracking-[-.055em]">Buka riset lengkap dan konteksnya.</h2><p class="mt-5 max-w-[50ch] text-sm leading-6 text-white/70">Akun gratis memberi Anda jalur ke trial. Paket Pro membuka Research Desk, artikel premium, dan Market News.</p></div><div class="premium-gate-actions"><Link :href="user ? '/langganan' : '/register'" class="inline-flex min-h-11 items-center justify-between bg-emerald-300 px-4 text-xs font-black text-[#07110b] transition hover:bg-white">{{ user ? 'Pilih akses' : 'Buat akun gratis' }} <ArrowRight :size="15" /></Link><Link href="/langganan" class="inline-flex min-h-11 items-center justify-center border border-white/30 px-4 text-xs font-bold text-white transition hover:border-emerald-300 hover:text-emerald-200">Bandingkan paket</Link></div></div></section>
      </article>
    </main><button v-show="showScrollTop" type="button" class="scroll-top-button" aria-label="Kembali ke atas" @click="scrollToTop"><ArrowUp :size="18" /><span>Ke atas</span></button><Transition name="feedback"><p v-if="feedback" class="article-feedback" role="status">{{ feedback }}</p></Transition><Footer />
  </div>
</template>

<style scoped>
.article-action, .article-stat { display:inline-flex; min-height:2.75rem; align-items:center; gap:.5rem; border-right:1px solid var(--brand-border); padding:.65rem .85rem; color:var(--brand-muted); transition:color .18s ease, background-color .18s ease; }
.article-action:hover { background:var(--brand-soft); color:var(--brand-emerald); }
.article-rich-content :deep(*) { max-width:100%; }
.article-rich-content :deep(p), .article-rich-content :deep(li) { max-width:68ch; color:var(--brand-ink); font-size:clamp(1rem,1.2vw,1.125rem); line-height:1.85; }
.article-rich-content :deep(p) { margin:0 0 1.6rem; }.article-rich-content :deep(h2) { max-width:24ch; margin:3.5rem 0 1.15rem; padding-top:1.2rem; border-top:1px solid var(--brand-border); font-size:clamp(1.65rem,3vw,2.45rem); font-weight:900; letter-spacing:-.045em; line-height:1; }.article-rich-content :deep(h3) { margin:2.2rem 0 .9rem; font-size:1.3rem; font-weight:800; letter-spacing:-.025em; }.article-rich-content :deep(a) { color:var(--brand-emerald); font-weight:700; text-decoration:underline; text-underline-offset:.18em; }.article-rich-content :deep(ul), .article-rich-content :deep(ol) { max-width:66ch; margin:0 0 1.8rem; padding-left:1.3rem; }.article-rich-content :deep(img), .article-rich-content :deep(iframe) { display:block; width:100%; height:auto; margin:2rem 0; }.article-rich-content :deep(iframe) { min-height:300px; }.article-rich-content :deep(.article-table-scroll) { width:100%; margin:2rem 0; overflow-x:auto; border:1px solid var(--brand-border); }.article-rich-content :deep(table) { width:max-content; min-width:100%; border-collapse:collapse; font-size:.82rem; }.article-rich-content :deep(th), .article-rich-content :deep(td) { min-width:8rem; border:1px solid var(--brand-border); padding:.7rem .85rem; text-align:left; }.article-rich-content :deep(th) { background:var(--brand-soft); font-family:var(--font-mono); font-size:.68rem; text-transform:uppercase; }
.premium-gate { display:grid; gap:2rem; padding:clamp(1.5rem,4vw,3.25rem); background:#101713; color:#f4f8f5; border:1px solid rgba(110,231,161,.35); box-shadow:10px 10px 0 rgba(37,168,115,.2); }
.premium-gate-actions { display:grid; gap:.75rem; align-content:end; min-width:min(100%,17rem); }
@media (min-width:640px) { .premium-gate { grid-template-columns:minmax(0,1fr) minmax(13rem,.52fr); align-items:end; } }
.sentiment-badge { display:inline-flex; align-items:center; border:1px solid currentColor; padding:.3rem .5rem; font-weight:800; }.sentiment-positive { color:#047857; background:#ecfdf5; }.sentiment-neutral { color:#a16207; background:#fffbeb; }.sentiment-negative { color:#b91c1c; background:#fef2f2; }
:global(html[data-theme='dark']) .sentiment-positive { color:#86efac; background:rgba(22,101,52,.38); }:global(html[data-theme='dark']) .sentiment-neutral { color:#fde68a; background:rgba(146,64,14,.35); }:global(html[data-theme='dark']) .sentiment-negative { color:#fca5a5; background:rgba(153,27,27,.38); }
.scroll-top-button { position:fixed; right:1rem; bottom:1rem; z-index:40; display:inline-flex; min-height:2.75rem; align-items:center; gap:.45rem; border:1px solid var(--brand-border); background:var(--brand-ink); padding:.65rem .8rem; color:var(--brand-paper); font-family:var(--font-mono); font-size:.65rem; font-weight:700; letter-spacing:.08em; text-transform:uppercase; box-shadow:0 10px 24px rgba(0,0,0,.2); transition:transform .18s ease, background-color .18s ease; }.scroll-top-button:hover { transform:translateY(-2px); background:var(--brand-emerald); color:#07110b; }
.article-feedback { position:fixed; z-index:60; bottom:1rem; left:50%; transform:translateX(-50%); width:max-content; max-width:calc(100% - 2rem); border:1px solid var(--brand-border); background:var(--brand-surface); padding:.75rem 1rem; color:var(--brand-ink); font-size:.8rem; box-shadow:0 10px 30px rgba(0,0,0,.15); }.feedback-enter-active,.feedback-leave-active { transition:opacity .18s, transform .18s; }.feedback-enter-from,.feedback-leave-to { opacity:0; transform:translate(-50%,.5rem); }
</style>
