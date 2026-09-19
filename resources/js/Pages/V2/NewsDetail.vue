<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { ArrowRight, ArrowUp, Clock3, Eye, Heart, Link2, LockKeyhole, MessageCircle, Share2 } from 'lucide-vue-next';
import Navbar from '@/Components/V2/Navbar.vue';
import Footer from '@/Components/V2/Footer.vue';

const props = defineProps({ news: { type: Object, required: true }, relatedNews: { type: Array, default: () => [] } });
const page = usePage();
const user = computed(() => page.props.auth?.user ?? null);
const isLocked = computed(() => props.news.is_paid && !props.news.is_unlocked);
const newsRef = ref(null);
const form = useForm({ content: '' });
const isLiked = ref(props.news.is_liked ?? false);
const likesCount = ref(props.news.likes_count ?? 0);
const sharesCount = ref(props.news.shares_count ?? 0);
const shareOpen = ref(false);
const feedback = ref('');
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
const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content ?? '';
const showFeedback = (message) => { feedback.value = message; window.setTimeout(() => { feedback.value = ''; }, 2600); };

const enhanceContent = async () => {
  await nextTick();
  const container = newsRef.value;
  if (!container) return;
  container.querySelectorAll('table').forEach((table) => {
    if (!table.parentElement?.classList.contains('article-table-scroll')) {
      const wrapper = document.createElement('div');
      wrapper.className = 'article-table-scroll';
      table.parentNode.insertBefore(wrapper, table);
      wrapper.appendChild(table);
    }
  });
  container.querySelectorAll('p, div').forEach((el) => {
    const text = el.textContent.trim();
    if (/^(sumber|source|catatan|ket\.|keterangan|data:)/i.test(text)) {
      el.classList.add('article-caption-source');
    }
  });
  container.querySelectorAll('div, section, blockquote, aside').forEach((box) => {
    const text = box.textContent.slice(0, 80);
    if (/avenir view/i.test(text) || /takeaway/i.test(text)) {
      box.classList.add('avenir-view-dark-box');
    }
  });
};

const toggleLike = async () => {
  if (!user.value) return router.visit('/login');
  try {
    const response = await fetch(`/interaction/news/${props.news.id}/like`, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf(), Accept: 'application/json' } });
    const data = await response.json(); isLiked.value = data.is_liked; likesCount.value = data.likes_count;
  } catch { showFeedback('Kami tidak dapat menyimpan reaksi Anda.'); }
};
const shareUrl = () => window.location.href;
const shareText = () => `${props.news.title} - Avenir Research`;
const recordShare = async () => {
  try {
    const response = await fetch(`/interaction/news/${props.news.id}/share`, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf(), Accept: 'application/json' } });
    if (!response.ok) return;
    const data = await response.json(); sharesCount.value = data.shares_count;
  } catch { /* Sharing remains available when the counter cannot be updated. */ }
};
const share = async () => {
  if (navigator.share && window.matchMedia('(max-width: 767px)').matches) {
    try { await navigator.share({ title: props.news.title, text: shareText(), url: shareUrl() }); } catch { return; }
    recordShare();
    return;
  }
  shareOpen.value = !shareOpen.value;
};
const shareInstagram = async () => {
  if (navigator.share) {
    try {
      await navigator.share({ title: props.news.title, text: shareText(), url: shareUrl() });
      recordShare(); shareOpen.value = false;
      return;
    } catch { return; }
  }
  copyLink();
};
const copyLink = async () => {
  try { await navigator.clipboard.writeText(shareUrl()); showFeedback('Tautan berita disalin.'); recordShare(); shareOpen.value = false; } catch { showFeedback('Tautan tidak dapat disalin.'); }
};
const submitComment = () => {
  if (!user.value) return router.visit('/login');
  form.post(`/interaction/news/${props.news.id}/comment`, { preserveScroll: true, onSuccess: () => form.reset() });
};

onMounted(() => {
  enhanceContent();
  window.addEventListener('scroll', updateScrollTop, { passive: true });
});
onBeforeUnmount(() => window.removeEventListener('scroll', updateScrollTop));
watch(() => props.news.content, enhanceContent);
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
        <nav class="flex min-h-12 items-center gap-2 border-b border-brand-border px-3 font-mono text-[10px] font-bold uppercase tracking-[.1em] text-brand-muted sm:px-6" aria-label="Breadcrumb"><Link href="/" class="transition hover:text-brand-emerald">Beranda</Link><span aria-hidden="true">/</span><Link href="/news" class="transition hover:text-brand-emerald">Market News</Link><span aria-hidden="true">/</span><span class="truncate text-brand-ink" aria-current="page">{{ news.category || 'Berita' }}</span></nav>
        <header class="news-detail-hero border-b-2 border-brand-ink px-3 py-10 sm:px-6 sm:py-14">
          <div class="max-w-full sm:max-w-[1050px]"><div class="flex flex-wrap items-center gap-x-3 gap-y-2 font-mono text-[10px] font-bold uppercase tracking-[.12em]"><span v-if="news.category" class="text-brand-emerald">{{ news.category }}</span><span v-if="news.is_paid" class="inline-flex items-center gap-1.5 border border-brand-emerald/45 px-2 py-1 text-brand-emerald"><LockKeyhole :size="11" /> Premium</span><span v-if="news.sentiment" class="sentiment-badge" :class="sentimentTone">{{ sentimentLabel }}</span></div><h1 class="mt-5 max-w-full text-[clamp(2rem,4.5vw,4.5rem)] font-black leading-[.96] tracking-[-.06em] text-brand-ink sm:max-w-[22ch]">{{ news.title }}</h1><div class="mt-8 flex flex-wrap gap-x-3 gap-y-2 font-mono text-[10px] leading-5 text-brand-muted"><span>Oleh {{ author }}</span><span aria-hidden="true">/</span><time>{{ news.published_at || 'Terbaru' }}</time><span v-if="news.source" aria-hidden="true">/</span><span v-if="news.source">{{ news.source }}</span></div></div>
        </header>
        <figure v-if="news.cover_image" class="border-b border-brand-border bg-brand-soft">
          <img :src="news.cover_image" :alt="news.title" class="h-[clamp(240px,52vw,620px)] w-full object-cover" />
        </figure>
        <div class="news-actions mx-auto max-w-[1180px] px-4 sm:px-6 lg:px-0" aria-label="Interaksi berita"><button type="button" class="news-action" :class="isLiked ? 'text-brand-emerald' : ''" @click="toggleLike"><Heart :size="15" :fill="isLiked ? 'currentColor' : 'none'" /> {{ likesCount }} suka</button><span class="news-stat"><Eye :size="15" /> {{ news.views_count ?? 0 }} dibaca</span><div class="relative"><button type="button" class="news-action" :aria-expanded="shareOpen" aria-controls="news-share-menu" @click="share"><Share2 :size="15" /> {{ sharesCount }} bagikan</button><div v-if="shareOpen" id="news-share-menu" class="share-menu" role="menu" aria-label="Bagikan berita"><a class="share-menu-link" :href="`https://wa.me/?text=${encodeURIComponent(`${shareText()} ${shareUrl()}`)}`" target="_blank" rel="noopener" aria-label="Bagikan ke WhatsApp" title="WhatsApp" @click="recordShare"><svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413Z"/></svg></a><a class="share-menu-link" :href="`https://x.com/intent/tweet?text=${encodeURIComponent(shareText())}&url=${encodeURIComponent(shareUrl())}`" target="_blank" rel="noopener" aria-label="Bagikan di X" title="X" @click="recordShare"><svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M18.244 2.25h3.308l-7.227 8.26 8.502 11.24H16.17l-5.214-6.817L4.99 21.75H1.68l7.73-8.835L1.254 2.25H8.08l4.713 6.231zm-1.161 17.52h1.833L7.084 4.126H5.117z"/></svg></a><a class="share-menu-link" :href="`https://www.threads.net/intent/post?text=${encodeURIComponent(`${shareText()} ${shareUrl()}`)}`" target="_blank" rel="noopener" aria-label="Bagikan di Threads" title="Threads" @click="recordShare"><svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M18.263 11.097c-.03-3.486-1.92-5.586-5.111-5.586-2.13 0-3.922.963-4.863 2.499l2.062 1.438c.535-.843 1.272-1.543 2.628-1.543 1.528 0 2.318.85 2.544 2.431a15 15 0 0 0-2.236-.173c-4.125 0-6.068 1.867-6.068 4.336s1.943 3.99 4.804 3.99c3.139 0 5.013-2.115 5.781-4.735.798.361 1.348 1.204 1.348 2.47 0 3.387-3.907 5.232-7.22 5.232-4.885 0-8.077-3.207-8.077-8.424 0-6.392 4.223-10.487 9.9-10.487 3.808 0 5.69 1.671 6.97 3.914l2.108-1.475C21.44 2.078 18.331 0 13.663 0 6.227 0 1.168 5.277 1.168 12.934c0 7 4.953 11.066 10.856 11.066 4.878 0 9.809-2.846 9.809-7.716 0-2.545-1.46-4.231-3.569-5.187m-6.33 4.855c-1.077 0-2.026-.512-2.026-1.453 0-1.483 1.822-1.934 3.606-1.934.678 0 1.34.045 1.927.173-.422 1.927-1.671 3.215-3.508 3.214Z"/></svg></a><a class="share-menu-link" :href="`https://www.linkedin.com/sharing/share-offsite/?url=${encodeURIComponent(shareUrl())}`" target="_blank" rel="noopener" aria-label="Bagikan di LinkedIn" title="LinkedIn" @click="recordShare"><svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M20.447 20.452h-3.554v-5.569c0-1.328-.027-3.037-1.852-3.037-1.853 0-2.136 1.445-2.136 2.939v5.667H9.351V9h3.414v1.561h.046c.477-.9 1.637-1.85 3.37-1.85 3.601 0 4.267 2.37 4.267 5.455v6.286zM5.337 7.433a2.062 2.062 0 0 1-2.063-2.065 2.064 2.064 0 1 1 2.063 2.065zm1.782 13.019H3.555V9h3.564v11.452zM22.225 0H1.771C.792 0 0 .774 0 1.729v20.542C0 23.227.792 24 1.771 24h20.451C23.2 24 24 23.227 24 22.271V1.729C24 .774 23.2 0 22.222 0h.003z"/></svg></a><a class="share-menu-link" :href="`https://www.facebook.com/sharer/sharer.php?u=${encodeURIComponent(shareUrl())}`" target="_blank" rel="noopener" aria-label="Bagikan di Facebook" title="Facebook" @click="recordShare"><svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.47h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.47h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z"/></svg></a><button type="button" class="share-menu-link" aria-label="Bagikan di Instagram" title="Instagram" @click="shareInstagram"><svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2.163c3.204 0 3.584.012 4.85.07 3.252.148 4.771 1.691 4.919 4.919.058 1.265.069 1.645.069 4.849 0 3.205-.012 3.584-.069 4.849-.149 3.225-1.664 4.771-4.919 4.919-1.266.058-1.644.07-4.85.07-3.204 0-3.584-.012-4.849-.07-3.26-.149-4.771-1.699-4.919-4.92-.058-1.265-.07-1.644-.07-4.849 0-3.204.013-3.583.07-4.849.149-3.227 1.664-4.771 4.919-4.919 1.266-.057 1.645-.069 4.849-.069zM12 0C8.741 0 8.333.014 7.053.072 2.695.272.273 2.69.073 7.052.014 8.333 0 8.741 0 12c0 3.259.014 3.668.072 4.948.2 4.358 2.618 6.78 6.98 6.98C8.333 23.986 8.741 24 12 24c3.259 0 3.668-.014 4.948-.072 4.354-.2 6.782-2.618 6.979-6.98.059-1.28.073-1.689.073-4.948 0-3.259-.014-3.667-.072-4.947-.196-4.354-2.617-6.78-6.979-6.98C15.668.014 15.259 0 12 0zm0 5.838a6.162 6.162 0 1 0 0 12.324 6.162 6.162 0 0 0 0-12.324zM12 16a4 4 0 1 1 0-8 4 4 0 0 1 0 8zm6.406-11.845a1.44 1.44 0 1 0 0 2.881 1.44 1.44 0 0 0 0-2.881z"/></svg></button><button type="button" class="share-menu-link" aria-label="Salin tautan" title="Salin tautan" @click="copyLink"><Link2 :size="16" /></button></div></div></div>
        <div class="news-detail-layout mx-auto mt-10 max-w-[1180px] px-4 sm:mt-14 sm:px-6 lg:grid lg:grid-cols-[minmax(0,780px)_minmax(240px,1fr)] lg:gap-14 lg:px-0">
        <section class="min-w-0">
          <div ref="newsRef" class="news-rich-content public-rich-content" v-html="news.content" />
          <div v-if="isLocked" class="premium-gate mt-12" role="region" aria-label="Akses premium"><div><p class="font-mono text-[10px] font-bold uppercase tracking-[.14em] text-emerald-300">Akses premium</p><h2 class="mt-4 max-w-[15ch] text-[clamp(2rem,4vw,3.6rem)] font-black leading-[.94] tracking-[-.055em]">Buka analisis pasar secara utuh.</h2><p class="mt-5 max-w-[50ch] text-sm leading-6 text-white/70">Akun gratis memberi Anda jalur ke trial. Paket Pro membuka Research Desk, artikel premium, dan Market News.</p></div><div class="premium-gate-actions"><Link :href="user ? '/langganan' : '/register'" class="inline-flex min-h-11 items-center justify-between bg-emerald-300 px-4 text-xs font-black text-[#07110b] transition hover:bg-white">{{ user ? 'Pilih akses' : 'Buat akun gratis' }} <ArrowRight :size="15" /></Link><Link href="/langganan" class="inline-flex min-h-11 items-center justify-center border border-white/30 px-4 text-xs font-bold text-white transition hover:border-emerald-300 hover:text-emerald-200">Bandingkan paket</Link></div></div>
          <section class="comments-section" aria-labelledby="comments-title">
            <div class="comments-heading">
              <div><p class="font-mono text-[10px] font-bold uppercase tracking-[.12em] text-brand-emerald">Diskusi pembaca</p><h2 id="comments-title" class="mt-2 text-[clamp(1.6rem,6vw,2.25rem)] font-black leading-none tracking-[-.05em]">Komentar</h2></div>
              <div class="comments-count" :aria-label="`${news.comments_count ?? 0} komentar`"><MessageCircle :size="16" /><strong>{{ news.comments_count ?? 0 }}</strong><span>komentar</span></div>
            </div>
            <form v-if="user" class="comment-form" @submit.prevent="submitComment">
              <label class="grid gap-2"><span class="font-mono text-[10px] font-bold uppercase tracking-[.1em] text-brand-muted">Tanggapan Anda</span><textarea v-model="form.content" rows="4" required class="comment-input" placeholder="Bagikan pandangan atau pertanyaan Anda."></textarea></label>
              <p v-if="form.errors.content" class="mt-2 text-xs text-red-600">{{ form.errors.content }}</p>
              <button type="submit" class="comment-submit" :disabled="form.processing">{{ form.processing ? 'Mengirim…' : 'Kirim komentar' }}</button>
            </form>
            <p v-else class="comment-login">Masuk untuk ikut berdiskusi. <Link href="/login">Masuk</Link></p>
            <ol v-if="news.comments?.length" class="comments-list" aria-label="Daftar komentar">
              <li v-for="comment in news.comments" :key="comment.id" class="comment-item"><div class="comment-avatar" aria-hidden="true">{{ comment.author_name?.charAt(0) }}</div><div class="min-w-0 flex-1"><div class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1"><strong class="text-sm text-brand-ink">{{ comment.author_name }}</strong><time class="font-mono text-[10px] text-brand-muted">{{ comment.date }}</time></div><p class="mt-2 whitespace-pre-wrap text-sm leading-6 text-brand-muted">{{ comment.content }}</p></div></li>
            </ol>
            <p v-else class="comments-empty">Belum ada komentar. Mulai diskusinya.</p>
          </section>
        </section>
        <aside v-if="relatedNews.length" class="related-news mt-12 border-t border-brand-border pt-8 lg:sticky lg:top-24 lg:mt-0 lg:self-start lg:border-t-0 lg:border-l lg:pl-8 lg:pt-0" aria-labelledby="related-news-title"><div class="flex items-end justify-between gap-4 border-b-2 border-brand-ink pb-4"><h2 id="related-news-title" class="text-2xl font-black leading-none tracking-[-.05em]">Berita terkait</h2><span class="font-mono text-[10px] text-brand-muted">{{ relatedNews.length }}</span></div><div class="divide-y divide-brand-border"><Link v-for="item in relatedNews" :key="item.id" :href="`/news/${item.slug}`" class="group block py-5"><p class="font-mono text-[10px] font-bold uppercase tracking-[.1em] text-brand-emerald">{{ item.category || 'Market news' }}</p><h3 class="mt-2 text-base font-black leading-[1.12] tracking-[-.03em] transition group-hover:text-brand-emerald">{{ item.title }}</h3><p class="mt-3 flex items-center gap-2 font-mono text-[10px] text-brand-muted"><Clock3 :size="12" /> {{ item.published_at || 'Terbaru' }}</p></Link></div><Link href="/news" class="mt-5 inline-flex items-center gap-2 font-mono text-[10px] font-bold uppercase tracking-[.1em] text-brand-emerald transition hover:text-brand-ink">Semua berita <ArrowRight :size="13" /></Link></aside>
        </div>
      </article>
    </main>
    <button v-show="showScrollTop" type="button" class="scroll-top-button" aria-label="Kembali ke atas" @click="scrollToTop"><ArrowUp :size="18" /></button>
    <Transition name="feedback"><p v-if="feedback" class="news-feedback" role="status">{{ feedback }}</p></Transition>
    <Footer />
  </div>
</template>

<style scoped>
.news-rich-content :deep(*) { max-width: 100%; }
.news-rich-content :deep(p), .news-rich-content :deep(li) { max-width: 68ch; color: var(--brand-ink); font-size: clamp(1rem, 1.2vw, 1.125rem); line-height: 1.85; font-weight: 400 !important; }
.news-rich-content :deep(p) { margin: 0 0 1.6rem; }
.news-rich-content :deep(h2) { max-width: 24ch; margin: 3.5rem 0 1.15rem; padding-top: 1.2rem; border-top: 1px solid var(--brand-border); font-size: clamp(1.65rem, 3vw, 2.45rem); font-weight: 900; letter-spacing: -.045em; line-height: 1; }
.news-rich-content :deep(h3) { margin: 2.2rem 0 .9rem; font-size: 1.3rem; font-weight: 800; letter-spacing: -.025em; }
.news-rich-content :deep(a) { color: var(--brand-emerald); font-weight: 700; text-decoration: underline; text-underline-offset: .18em; }
.news-rich-content :deep(ul), .news-rich-content :deep(ol) { max-width: 66ch; margin: 0 0 1.8rem; padding-left: 1.3rem; }
.news-rich-content :deep(img), .news-rich-content :deep(iframe) { display: block; width: 100%; height: auto; margin: 2rem 0; }
.news-rich-content :deep(iframe) { min-height: 300px; }
.news-rich-content :deep(.article-table-scroll) { margin: 2rem 0; width: 100%; overflow-x: auto; border: 1px solid var(--brand-border); }
.news-rich-content :deep(table) { width: max-content; min-width: 100%; border-collapse: collapse; font-size: .82rem; }
.news-rich-content :deep(th), .news-rich-content :deep(td) { min-width: 8rem; border: 1px solid var(--brand-border); padding: .7rem .85rem; text-align: left; }
.news-rich-content :deep(th) { background: var(--brand-soft); font-family: var(--font-mono); font-size: .68rem; text-transform: uppercase; }

.news-rich-content :deep(.article-caption-source),
.news-rich-content :deep(figcaption),
.news-rich-content :deep([class*="-cap"]),
.news-rich-content :deep([class*="-src"]),
.news-rich-content :deep([class*="-disc"]) {
  font-size: 0.8125rem !important;
  line-height: 1.55 !important;
  color: var(--brand-muted) !important;
  margin-top: 0.5rem !important;
  margin-bottom: 2rem !important;
  font-style: italic !important;
  display: block !important;
  text-align: left !important;
}
.news-rich-content :deep(.article-caption-source) *,
.news-rich-content :deep(figcaption) *,
.news-rich-content :deep([class*="-cap"]) *,
.news-rich-content :deep([class*="-src"]) *,
.news-rich-content :deep([class*="-disc"]) * {
  font-size: inherit !important;
  line-height: inherit !important;
  color: inherit !important;
  font-style: inherit !important;
}

/* ── Normalisasi Custom HTML Template (.av-article dsb) agar selaras dengan sistem editorial ── */
.news-rich-content :deep([class^="av-"]),
.news-rich-content :deep([class*="av-"]) {
  padding: 0 !important;
  margin: 0 !important;
  max-width: 100% !important;
  background: transparent !important;
  border: none !important;
  box-shadow: none !important;
}
.news-rich-content :deep([class^="av-"]) *,
.news-rich-content :deep([class*="av-"]) * {
  box-sizing: border-box;
}
.news-rich-content :deep([class^="av-"]) p,
.news-rich-content :deep([class*="av-"]) p,
.news-rich-content :deep([class^="av-"]) li,
.news-rich-content :deep([class*="av-"]) li {
  color: var(--brand-ink) !important;
  font-size: inherit;
  font-weight: 400 !important;
  line-height: 1.85;
  margin-bottom: 1.6rem;
  text-align: left;
}
.news-rich-content :deep([class^="av-"]) strong,
.news-rich-content :deep([class*="av-"]) strong,
.news-rich-content :deep([class^="av-"]) b,
.news-rich-content :deep([class*="av-"]) b {
  color: var(--brand-ink) !important;
  font-weight: 750 !important;
}
.news-rich-content :deep([class^="av-"]) em,
.news-rich-content :deep([class*="av-"]) em {
  color: var(--brand-muted) !important;
  font-style: italic;
}
.news-rich-content :deep([class^="av-"]) h2,
.news-rich-content :deep([class*="av-"]) h2 {
  color: var(--brand-ink) !important;
  font-size: clamp(1.4rem, 2.5vw, 1.85rem);
  line-height: 1.25;
  letter-spacing: -0.02em;
  font-weight: 800;
  margin: 2.5rem 0 1rem;
}
.news-rich-content :deep([class*="-eyebrow"]) {
  color: #d97706 !important;
  font-size: 0.75rem;
  font-weight: 800;
  letter-spacing: 0.14em;
  text-transform: uppercase;
  margin-bottom: 0.8rem;
}
.news-rich-content :deep([class*="-deck"]) {
  margin: 0 0 2rem;
  padding: 1.25rem 1.5rem;
  border-top: 1px solid rgba(240, 199, 101, 0.35);
  border-bottom: 1px solid rgba(240, 199, 101, 0.35);
  background: var(--brand-soft);
  color: var(--brand-ink) !important;
  font-size: 1.05rem;
  line-height: 1.75;
  text-align: left;
}
.news-rich-content :deep([class*="-facts"]) {
  display: flex;
  flex-wrap: wrap;
  margin: 0 0 2rem;
  border-bottom: 1px solid var(--brand-border);
}
.news-rich-content :deep([class*="-fact"]) {
  flex: 1 1 140px;
  padding: 0.8rem 1rem 1rem 0;
  margin-right: 1rem;
}
.news-rich-content :deep([class*="-fact"]:not(:last-child)) {
  border-right: 1px solid var(--brand-border);
}
.news-rich-content :deep([class*="-fact"] small) {
  display: block;
  margin-bottom: 4px;
  color: var(--brand-muted) !important;
  font-size: 0.65rem;
  letter-spacing: 0.1em;
  text-transform: uppercase;
  font-weight: 700;
}
.news-rich-content :deep([class*="-fact"] b) {
  display: block;
  color: var(--brand-ink) !important;
  font-size: 1.25rem;
  line-height: 1.2;
  font-weight: 800;
}
.news-rich-content :deep([class*="-note"]) {
  margin: 2rem 0;
  padding: 1.15rem 1.35rem;
  border-left: 3px solid #d97706;
  background: var(--brand-soft);
  color: var(--brand-ink) !important;
  text-align: left;
}
.news-rich-content :deep([class*="-note"] p) {
  margin: 0;
  color: var(--brand-ink) !important;
  font-weight: 400 !important;
}
.news-rich-content :deep([class*="-warn"]) {
  margin: 2rem 0;
  padding: 1.15rem 1.35rem;
  border-left: 3px solid #ef4444;
  background: var(--brand-soft);
  color: var(--brand-ink) !important;
  text-align: left;
}
.news-rich-content :deep([class*="-warn"] p) {
  margin: 0;
  color: var(--brand-ink) !important;
  font-weight: 400 !important;
}
.news-rich-content :deep([class*="-quote"]) {
  position: relative;
  margin: 2.5rem auto;
  padding: 1.75rem 1.75rem 1.5rem 3rem;
  border-left: 4px solid #d97706;
  background: var(--brand-soft);
}
.news-rich-content :deep([class*="-quote"]::before) {
  content: "\201C";
  position: absolute;
  left: 0.8rem;
  top: 0.2rem;
  color: #d97706;
  opacity: 0.6;
  font-size: 3rem;
  line-height: 1;
}
.news-rich-content :deep([class*="-quote"] p) {
  margin: 0;
  color: var(--brand-ink) !important;
  font-size: 1.05rem;
  line-height: 1.6;
  font-weight: 600;
  font-style: italic;
  text-align: left;
}
.news-rich-content :deep([class*="-quote"] cite) {
  display: block;
  margin-top: 0.8rem;
  color: #d97706 !important;
  font-size: 0.75rem;
  font-style: normal;
  font-weight: 800;
  letter-spacing: 0.1em;
  text-transform: uppercase;
}

/* ── Callout / Data Card Boxes in News Content (Responsive Light & Dark Mode) ── */
.news-rich-content :deep(.avenir-view),
.news-rich-content :deep(.avenir-view-dark-box),
.news-rich-content :deep([class*="avenir-view"]),
.news-rich-content :deep([class*="-take"]),
.news-rich-content :deep([class*="-pov"]),
.news-rich-content :deep([class*="-card"]),
.news-rich-content :deep([class*="-box"]),
.news-rich-content :deep(.numbers) {
  margin: 28px 0 !important;
  padding: 20px 24px !important;
  border-radius: 4px !important;
  border: 1px solid var(--brand-border) !important;
  background: var(--brand-soft) !important;
  color: var(--brand-ink) !important;
  transition: background 0.2s ease, border-color 0.2s ease, color 0.2s ease;
}

.news-rich-content :deep(.numbers) div {
  display: flex;
  justify-content: space-between;
  gap: 16px;
  padding: 6px 0;
  border-bottom: 1px solid var(--brand-border);
}
.news-rich-content :deep(.numbers) div:last-child {
  border-bottom: none;
}
.news-rich-content :deep(.numbers) .head {
  font-weight: 750 !important;
  color: var(--brand-emerald) !important;
  border-bottom: 1px solid var(--brand-emerald);
  padding-bottom: 8px;
  margin-bottom: 6px;
}
.news-rich-content :deep(.pullquote) {
  margin: 30px 0;
  padding: 0 0 0 20px;
  border-left: 3px solid #f0c765;
  font-size: 1.1rem;
  line-height: 1.65;
  color: var(--brand-ink);
  font-style: italic;
}

/* Light Mode: High-Contrast Crisp Text */
:global(html[data-theme='light']) .news-rich-content :deep(.avenir-view),
:global(html[data-theme='light']) .news-rich-content :deep(.avenir-view-dark-box),
:global(html[data-theme='light']) .news-rich-content :deep([class*="avenir-view"]),
:global(html[data-theme='light']) .news-rich-content :deep([class*="-take"]),
:global(html[data-theme='light']) .news-rich-content :deep([class*="-pov"]),
:global(html[data-theme='light']) .news-rich-content :deep([class*="-card"]),
:global(html[data-theme='light']) .news-rich-content :deep([class*="-box"]),
:global(html[data-theme='light']) .news-rich-content :deep(.numbers) {
  background: #f4f8f5 !important;
  border-color: #cbd3cd !important;
  color: #1e293b !important;
}
:global(html[data-theme='light']) .news-rich-content :deep(.avenir-view) :where(p, span, div, td, th, li),
:global(html[data-theme='light']) .news-rich-content :deep(.avenir-view-dark-box) :where(p, span, div, td, th, li),
:global(html[data-theme='light']) .news-rich-content :deep([class*="avenir-view"]) :where(p, span, div, td, th, li),
:global(html[data-theme='light']) .news-rich-content :deep([class*="-take"]) :where(p, span, div, td, th, li),
:global(html[data-theme='light']) .news-rich-content :deep([class*="-pov"]) :where(p, span, div, td, th, li),
:global(html[data-theme='light']) .news-rich-content :deep([class*="-card"]) :where(p, span, div, td, th, li),
:global(html[data-theme='light']) .news-rich-content :deep([class*="-box"]) :where(p, span, div, td, th, li),
:global(html[data-theme='light']) .news-rich-content :deep(.numbers) :where(p, span, div, td, th, li) {
  color: #1e293b !important;
  font-weight: 400;
}
:global(html[data-theme='light']) .news-rich-content :deep(.avenir-view) :where(strong, b),
:global(html[data-theme='light']) .news-rich-content :deep(.avenir-view-dark-box) :where(strong, b),
:global(html[data-theme='light']) .news-rich-content :deep([class*="avenir-view"]) :where(strong, b),
:global(html[data-theme='light']) .news-rich-content :deep([class*="-take"]) :where(strong, b),
:global(html[data-theme='light']) .news-rich-content :deep([class*="-card"]) :where(strong, b),
:global(html[data-theme='light']) .news-rich-content :deep([class*="-box"]) :where(strong, b),
:global(html[data-theme='light']) .news-rich-content :deep(.numbers) .head {
  color: #090d0b !important;
  font-weight: 750 !important;
}
:global(html[data-theme='light']) .news-rich-content :deep(.avenir-view-dark-box) > div:first-child,
:global(html[data-theme='light']) .news-rich-content :deep([class*="label"]),
:global(html[data-theme='light']) .news-rich-content :deep([class*="-take-label"]) {
  color: #007a4d !important;
  font-weight: 800;
  letter-spacing: 0.12em;
}

/* Dark Mode: Crisp Glowing Text */
:global(html[data-theme='dark']) .news-rich-content :deep(.avenir-view),
:global(html[data-theme='dark']) .news-rich-content :deep(.avenir-view-dark-box),
:global(html[data-theme='dark']) .news-rich-content :deep([class*="avenir-view"]),
:global(html[data-theme='dark']) .news-rich-content :deep([class*="-take"]),
:global(html[data-theme='dark']) .news-rich-content :deep([class*="-pov"]),
:global(html[data-theme='dark']) .news-rich-content :deep([class*="-card"]),
:global(html[data-theme='dark']) .news-rich-content :deep([class*="-box"]),
:global(html[data-theme='dark']) .news-rich-content :deep(.numbers) {
  background: #121614 !important;
  border-color: #2a342d !important;
  color: #e8f0eb !important;
}
:global(html[data-theme='dark']) .news-rich-content :deep(.avenir-view) :where(p, span, div, td, th, li),
:global(html[data-theme='dark']) .news-rich-content :deep(.avenir-view-dark-box) :where(p, span, div, td, th, li),
:global(html[data-theme='dark']) .news-rich-content :deep([class*="avenir-view"]) :where(p, span, div, td, th, li),
:global(html[data-theme='dark']) .news-rich-content :deep([class*="-take"]) :where(p, span, div, td, th, li),
:global(html[data-theme='dark']) .news-rich-content :deep([class*="-pov"]) :where(p, span, div, td, th, li),
:global(html[data-theme='dark']) .news-rich-content :deep([class*="-card"]) :where(p, span, div, td, th, li),
:global(html[data-theme='dark']) .news-rich-content :deep([class*="-box"]) :where(p, span, div, td, th, li),
:global(html[data-theme='dark']) .news-rich-content :deep(.numbers) :where(p, span, div, td, th, li) {
  color: #e8f0eb !important;
  font-weight: 400;
}
:global(html[data-theme='dark']) .news-rich-content :deep(.avenir-view) :where(strong, b),
:global(html[data-theme='dark']) .news-rich-content :deep(.avenir-view-dark-box) :where(strong, b),
:global(html[data-theme='dark']) .news-rich-content :deep([class*="avenir-view"]) :where(strong, b),
:global(html[data-theme='dark']) .news-rich-content :deep([class*="-take"]) :where(strong, b),
:global(html[data-theme='dark']) .news-rich-content :deep([class*="-card"]) :where(strong, b),
:global(html[data-theme='dark']) .news-rich-content :deep([class*="-box"]) :where(strong, b),
:global(html[data-theme='dark']) .news-rich-content :deep(.numbers) .head {
  color: #ffffff !important;
  font-weight: 750 !important;
}
:global(html[data-theme='dark']) .news-rich-content :deep(.avenir-view-dark-box) > div:first-child,
:global(html[data-theme='dark']) .news-rich-content :deep([class*="label"]),
:global(html[data-theme='dark']) .news-rich-content :deep([class*="-take-label"]) {
  color: #34d399 !important;
  font-weight: 800;
  letter-spacing: 0.12em;
}

.premium-gate { display:grid; gap:2rem; padding:clamp(1.5rem,4vw,3.25rem); background:#101713; color:#f4f8f5; border:1px solid rgba(110,231,161,.35); box-shadow:10px 10px 0 rgba(37,168,115,.2); }
.premium-gate-actions { display:grid; gap:.75rem; align-content:end; min-width:min(100%,17rem); }
.sentiment-badge { display:inline-flex; align-items:center; border:1px solid currentColor; padding:.3rem .5rem; font-weight:800; }
.sentiment-positive { color:#047857; background:#ecfdf5; }.sentiment-neutral { color:#a16207; background:#fffbeb; }.sentiment-negative { color:#b91c1c; background:#fef2f2; }
:global(html[data-theme='dark']) .sentiment-positive { color:#86efac; background:rgba(22,101,52,.38); }:global(html[data-theme='dark']) .sentiment-neutral { color:#fde68a; background:rgba(146,64,14,.35); }:global(html[data-theme='dark']) .sentiment-negative { color:#fca5a5; background:rgba(153,27,27,.38); }
.scroll-top-button { position:fixed; right:1rem; bottom:1rem; z-index:40; display:grid; place-items:center; width:2.75rem; height:2.75rem; border:1px solid var(--brand-border); background:var(--brand-ink); color:var(--brand-paper); box-shadow:0 10px 24px rgba(0,0,0,.2); transition:transform .18s ease, background-color .18s ease; }
.scroll-top-button:hover { transform:translateY(-2px); background:var(--brand-emerald); color:#07110b; }
.news-actions { display:flex; flex-wrap:wrap; border-bottom:1px solid var(--brand-border); font-family:var(--font-mono); font-size:.625rem; font-weight:700; letter-spacing:.08em; text-transform:uppercase; }
.news-action, .news-stat { display:inline-flex; min-height:2.75rem; align-items:center; gap:.5rem; border-right:1px solid var(--brand-border); padding:.65rem .85rem; color:var(--brand-muted); transition:color .18s ease, background-color .18s ease; }.news-action:hover { background:var(--brand-soft); color:var(--brand-emerald); }
.share-menu { position:absolute; z-index:30; top:calc(100% + .45rem); right:0; display:flex; gap:.35rem; border:1px solid var(--brand-border); background:var(--brand-surface); padding:.4rem; box-shadow:0 12px 30px rgba(0,0,0,.15); }.share-menu-link { display:grid; flex:none; place-items:center; width:2.5rem; height:2.5rem; position:relative; color:var(--brand-ink); transition:background-color .18s ease, color .18s ease; border-radius:4px; }.share-menu-link:hover { background:var(--brand-soft); color:var(--brand-emerald); }.share-menu-link::after { content:attr(title); position:absolute; bottom:calc(100% + 6px); left:50%; transform:translateX(-50%); white-space:nowrap; background:var(--brand-ink); color:var(--brand-paper); font-family:var(--font-mono); font-size:9px; font-weight:700; letter-spacing:.04em; padding:3px 7px; border-radius:3px; opacity:0; pointer-events:none; transition:opacity .15s; }.share-menu-link:hover::after { opacity:1; }
.news-feedback { position:fixed; z-index:60; bottom:1rem; left:50%; transform:translateX(-50%); width:max-content; max-width:calc(100% - 2rem); border:1px solid var(--brand-border); background:var(--brand-surface); padding:.75rem 1rem; color:var(--brand-ink); font-size:.8rem; box-shadow:0 10px 30px rgba(0,0,0,.15); }.feedback-enter-active,.feedback-leave-active { transition:opacity .18s, transform .18s; }.feedback-enter-from,.feedback-leave-to { opacity:0; transform:translate(-50%,.5rem); }
.comments-section { margin-top:clamp(3rem,8vw,6rem); padding-top:1.5rem; border-top:2px solid var(--brand-ink); }
.comments-heading { display:flex; align-items:end; justify-content:space-between; gap:1rem; padding-bottom:1.25rem; border-bottom:1px solid var(--brand-border); }
.comments-count { display:inline-flex; flex:none; align-items:center; gap:.4rem; color:var(--brand-emerald); font-family:var(--font-mono); font-size:.68rem; text-transform:uppercase; letter-spacing:.08em; }
.comments-count strong { font-size:1.05rem; letter-spacing:0; }
.comment-form { margin-top:1.5rem; }
.comment-input { width:100%; resize:vertical; border:1px solid var(--brand-border); background:var(--brand-paper); padding:.85rem 1rem; color:var(--brand-ink); font-size:.9rem; line-height:1.55; outline:none; }
.comment-input::placeholder { color:var(--brand-muted); }.comment-input:focus { border-color:var(--brand-emerald); box-shadow:0 0 0 2px color-mix(in srgb, var(--brand-emerald) 18%, transparent); }
.comment-submit { min-height:2.75rem; margin-top:.75rem; background:var(--brand-ink); padding:.65rem 1rem; color:var(--brand-paper); font-size:.75rem; font-weight:700; transition:background-color .18s ease, transform .18s ease; }.comment-submit:hover { background:var(--brand-emerald); color:#07110b; }.comment-submit:active { transform:translateY(1px); }.comment-submit:disabled { cursor:wait; opacity:.65; }
.comment-login { margin-top:1.5rem; color:var(--brand-muted); font-size:.9rem; line-height:1.6; }.comment-login :deep(a) { color:var(--brand-emerald); font-weight:700; text-decoration:underline; text-underline-offset:.18em; }
.comments-list { margin-top:1.5rem; border-top:1px solid var(--brand-border); }.comment-item { display:flex; gap:.75rem; padding:1.25rem 0; border-bottom:1px solid var(--brand-border); }.comment-avatar { display:grid; flex:none; place-items:center; width:2rem; height:2rem; background:var(--brand-soft); color:var(--brand-emerald); font-family:var(--font-mono); font-size:.75rem; font-weight:800; }.comments-empty { margin-top:1.5rem; color:var(--brand-muted); font-size:.9rem; }
@media (min-width:640px) { .premium-gate { grid-template-columns:minmax(0,1fr) minmax(13rem,.52fr); align-items:end; } }
@media (max-width:639px) {
  main { border-inline:0; }
  .news-detail-hero { padding:2rem 1rem; }
  .news-detail-hero h1 { overflow-wrap:anywhere; font-size:clamp(2rem,9vw,2.75rem); line-height:.96; letter-spacing:-.06em; }
  .news-detail-hero h1 + div { margin-top:1.5rem; }
  .news-actions { display:grid; grid-template-columns:repeat(3, minmax(0, 1fr)); width:100%; margin:0; padding:0; }
  .news-actions > .relative { min-width:0; }
  .news-action,.news-stat { width:100%; min-width:0; justify-content:center; gap:.35rem; padding:.7rem .35rem; font-size:.58rem; letter-spacing:.04em; }
  .news-action svg,.news-stat svg { flex:none; }
  .news-detail-layout { margin-top:2.5rem; }
  .news-rich-content :deep(p), .news-rich-content :deep(li) { font-size:1rem; line-height:1.78; font-weight:400 !important; }
  .news-rich-content :deep(h2) { margin-top:2.75rem; font-size:clamp(1.55rem,7vw,2rem); }
  .news-rich-content :deep(h3) { margin-top:2rem; }
  .news-rich-content :deep(iframe) { min-height:220px; }
  .news-rich-content :deep(th), .news-rich-content :deep(td) { padding:.6rem .7rem; }
  .premium-gate { gap:1.5rem; box-shadow:6px 6px 0 rgba(37,168,115,.2); }
  .comments-section { margin-top:3.5rem; padding-top:1.25rem; }
  .comments-heading { align-items:center; }
  .comments-count { width:2.5rem; height:2.5rem; justify-content:center; border:1px solid var(--brand-border); }
  .comments-count span,.comments-count svg { display:none; }
  .comment-form { margin-top:1.25rem; }
  .comment-input { min-height:7.5rem; padding:.9rem; }
  .comment-submit { width:100%; }
  .comment-item { gap:.65rem; padding-block:1.1rem; }
  .related-news { margin-top:3rem; }
  .scroll-top-button { right:.75rem; bottom:.75rem; }
  .share-menu { position:fixed; right:1rem; bottom:calc(1rem + env(safe-area-inset-bottom)); top:auto; left:1rem; gap:.75rem; overflow-x:auto; -webkit-overflow-scrolling:touch; scrollbar-width:none; }.share-menu::-webkit-scrollbar { display:none; }
  .share-menu-link { width:3rem; height:3rem; }
}
</style>
