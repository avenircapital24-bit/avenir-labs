<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { ArrowRight, ArrowUp, Bookmark, Clock3, Eye, Heart, Link2, MessageCircle, Share2 } from 'lucide-vue-next';
import Navbar from '@/Components/V2/Navbar.vue';
import Footer from '@/Components/V2/Footer.vue';

const props = defineProps({
  article: { type: Object, required: true },
  relatedArticles: { type: Array, default: () => [] },
});
const page = usePage();
const user = computed(() => page.props.auth?.user ?? null);
const articleRef = ref(null);
const isLocked = computed(() => props.article.is_paid && !props.article.is_unlocked);
const isLiked = ref(props.article.is_liked ?? false);
const likesCount = ref(props.article.likes_count ?? 0);
const isBookmarked = ref(props.article.is_bookmarked ?? false);
const isBookmarkLoading = ref(false);
const sharesCount = ref(props.article.shares_count ?? 0);
const shareOpen = ref(false);
const feedback = ref('');
const showScrollTop = ref(false);
const form = useForm({ content: '' });
const author = computed(() => props.article.author?.name || (typeof props.article.author === 'string' ? props.article.author : 'Tim Avenir Research'));
const description = computed(() => String(props.article.excerpt || props.article.content || '').replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 160));
const sentiment = computed(() => String(props.article.sentiment || '').trim().toLowerCase());
const sentimentLabel = computed(() => {
  if (sentiment.value.includes('posit') || sentiment.value.includes('bullish')) return 'Sentimen positif';
  if (sentiment.value.includes('negat') || sentiment.value.includes('bearish')) return 'Sentimen negatif';
  return 'Sentimen netral';
});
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
  container.querySelectorAll('p, div').forEach((el) => {
    const text = el.textContent.trim();
    if (/^(sumber|source|catatan|ket\.|keterangan|data:)/i.test(text)) {
      el.classList.add('article-caption-source');
    }
  });
  container.querySelectorAll('div, section, blockquote, aside').forEach((box) => {
    const text = box.textContent.slice(0, 100);
    if (/avenir view/i.test(text) || /takeaway/i.test(text) || /kesimpulan/i.test(text)) {
      box.classList.add('avenir-view-dark-box');
    }
  });

  // Normalize inline text colors that cause low contrast
  container.querySelectorAll('span, p, b, strong, em, div').forEach((el) => {
    const inlineColor = el.style.color ? el.style.color.toLowerCase().trim() : '';
    if (
      inlineColor === '#fff' ||
      inlineColor === '#ffffff' ||
      inlineColor === 'white' ||
      inlineColor.startsWith('rgb(255') ||
      inlineColor.startsWith('rgb(254') ||
      inlineColor.startsWith('rgb(24')
    ) {
      const parentDark = el.closest('.dark-card, .dark-box, .bg-dark, [style*="background:#0"], [style*="background:#1"], [style*="background:#2"], [style*="background-color:#0"], [style*="background-color:#1"], [style*="background-color:#2"]');
      if (!parentDark) {
        el.style.color = 'var(--brand-ink)';
        if (el.tagName === 'B' || el.tagName === 'STRONG' || el.style.fontWeight === 'bold') {
          el.style.fontWeight = '750';
        }
      }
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
const commentsCount = computed(() => props.article.comments_count ?? props.article.comments?.length ?? 0);
const scrollToComments = () => {
  const el = document.getElementById('article-comments') || document.getElementById('comments-title');
  if (el) {
    el.scrollIntoView({ behavior: 'smooth' });
  }
};
const toggleLike = async () => {
  if (!user.value) return router.visit('/login');
  try {
    const response = await fetch(`/interaction/article/${props.article.id}/like`, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf(), Accept: 'application/json' } });
    const data = await response.json(); isLiked.value = data.is_liked; likesCount.value = data.likes_count;
  } catch { showFeedback('Kami tidak dapat menyimpan reaksi Anda.'); }
};
const toggleBookmark = async () => {
  if (!user.value) return router.visit('/login');
  if (isBookmarkLoading.value) return;
  isBookmarkLoading.value = true;
  try {
    const response = await fetch(`/artikel/${props.article.id}/bookmark`, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-CSRF-TOKEN': csrf(),
        Accept: 'application/json',
      },
    });
    const data = await response.json();
    isBookmarked.value = data.is_bookmarked;
    showFeedback(data.is_bookmarked ? 'Artikel disimpan ke koleksi.' : 'Artikel dihapus dari koleksi.');
  } catch {
    showFeedback('Gagal memperbarui bookmark.');
  } finally {
    isBookmarkLoading.value = false;
  }
};
const shareUrl = () => window.location.href;
const shareText = () => `${props.article.title} - Avenir Research`;
const recordShare = async () => {
  try {
    const response = await fetch(`/interaction/article/${props.article.id}/share`, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf(), Accept: 'application/json' } });
    if (!response.ok) return;
    const data = await response.json(); sharesCount.value = data.shares_count;
  } catch { /* Sharing remains available when the counter cannot be updated. */ }
};
const share = async () => {
  if (navigator.share && window.matchMedia('(max-width: 767px)').matches) {
    try { await navigator.share({ title: props.article.title, text: shareText(), url: shareUrl() }); } catch { return; }
    recordShare();
    return;
  }
  shareOpen.value = !shareOpen.value;
};
const copyLink = async () => {
  try { await navigator.clipboard.writeText(shareUrl()); showFeedback('Tautan artikel disalin.'); recordShare(); shareOpen.value = false; } catch { showFeedback('Tautan tidak dapat disalin.'); }
};
const shareInstagram = async () => {
  if (navigator.share) {
    try {
      await navigator.share({ title: props.article.title, text: shareText(), url: shareUrl() });
      recordShare(); shareOpen.value = false;
      return;
    } catch { return; }
  }
  copyLink();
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
    <meta property="og:type" content="article" /><meta property="og:title" :content="`${article.title} | Avenir Research`" />
    <meta property="og:description" :content="description" />
    <meta v-if="article.cover_image" property="og:image" :content="article.cover_image" />
  </Head>
  <div class="avenir-v2 editorial-bg-theme min-h-[100dvh] overflow-x-clip bg-brand-paper text-brand-ink antialiased">
    <a href="#article-detail-main" class="public-skip-link">Lewati ke konten utama</a>
    <Navbar :user="user" active="articles" @auth-request="openAuth" />
    <main id="article-detail-main" tabindex="-1" class="mx-auto w-full max-w-[1440px] bg-brand-surface">
      <article class="pb-14 sm:pb-20">
        <nav class="article-detail-breadcrumb hidden min-h-11 items-center gap-2 px-4 text-[13px] font-medium text-brand-muted sm:flex" aria-label="Breadcrumb"><Link href="/" class="transition hover:text-brand-accent">Beranda</Link><span aria-hidden="true">/</span><Link href="/artikel" class="transition hover:text-brand-accent">Artikel</Link><span aria-hidden="true">/</span><span class="truncate text-brand-ink" aria-current="page">{{ article.category || 'Jurnal Avenir' }}</span></nav>
        <header class="article-detail-hero px-4 pt-4 pb-3.5 sm:pt-7 sm:pb-6">
          <div class="w-full max-w-full sm:max-w-[1050px]"><div class="article-detail-kicker flex flex-wrap items-center gap-x-2.5 gap-y-1 text-[13px] font-semibold">
            <span class="text-brand-accent">{{ article.category || 'Artikel' }}</span>
            <span v-if="article.sentiment" class="sentiment-badge has-prefix">{{ sentimentLabel }}</span>
          </div>
          <h1 class="article-detail-title mt-2.5 w-full max-w-full text-[clamp(1.85rem,3vw,2.5rem)] font-semibold leading-[1.2] tracking-[-.038em] text-brand-ink sm:mt-4">{{ $formatEditorialTitle(article.title) }}</h1>
          <div class="article-detail-meta mt-[9px] flex flex-wrap items-center gap-x-2 gap-y-1 text-[13px] leading-5 text-brand-muted sm:mt-4">
            <span>Oleh {{ author }}</span>
            <span aria-hidden="true">·</span>
            <time>{{ article.published_at || 'Terbaru' }}</time>
            <span v-if="article.read_time" class="hidden sm:inline" aria-hidden="true">·</span>
            <span v-if="article.read_time" class="hidden sm:inline">{{ article.read_time }} menit baca</span>
            <span class="hidden sm:inline" aria-hidden="true">·</span><span class="hidden sm:inline-flex items-center gap-1">
              <Eye :size="12" /> {{ article.views_count ?? 0 }} tayangan
            </span>
          </div>
        </div>
      </header>
        <figure v-if="article.cover_image" class="article-detail-cover bg-brand-soft">
          <img :src="article.cover_image" :alt="article.title" class="article-detail-cover-img" />
        </figure>
        <div class="article-actions mx-auto px-4" aria-label="Interaksi artikel">
          <button type="button" class="article-action" :class="isLiked ? 'text-brand-accent font-semibold' : ''" :aria-pressed="isLiked" :aria-label="`${likesCount} suka`" @click="toggleLike">
            <Heart :size="18" :fill="isLiked ? 'currentColor' : 'none'" aria-hidden="true" />
            <span>{{ likesCount }}</span>
          </button>
          <button type="button" class="article-action" :aria-label="`${commentsCount} komentar`" @click="scrollToComments">
            <MessageCircle :size="18" aria-hidden="true" />
            <span>{{ commentsCount }}</span>
          </button>
          <button
            type="button"
            class="article-action article-action-icon-mobile"
            :class="isBookmarked ? 'text-brand-accent font-semibold' : ''"
            :disabled="isBookmarkLoading"
            :aria-pressed="isBookmarked"
            :aria-label="isBookmarked ? 'Hapus dari artikel tersimpan' : 'Simpan artikel'"
            :title="isBookmarked ? 'Tersimpan' : 'Simpan'"
            @click="toggleBookmark"
          >
            <Bookmark :size="18" :fill="isBookmarked ? 'currentColor' : 'none'" aria-hidden="true" />
            <span class="article-action-label-secondary">{{ isBookmarked ? 'Tersimpan' : 'Simpan' }}</span>
          </button>
          <div class="relative">
            <button
              type="button"
              class="article-action article-action-icon-mobile"
              :aria-expanded="shareOpen"
              aria-controls="article-share-menu"
              aria-label="Bagikan artikel"
              title="Bagikan"
              @click="share"
            >
              <Share2 :size="18" aria-hidden="true" />
              <span class="article-action-label-secondary">Bagikan</span>
            </button>
            <div v-if="shareOpen" id="article-share-menu" class="share-menu" role="menu" aria-label="Bagikan artikel"><a class="share-menu-link" :href="`https://wa.me/?text=${encodeURIComponent(`${shareText()} ${shareUrl()}`)}`" target="_blank" rel="noopener" aria-label="Bagikan ke WhatsApp" title="WhatsApp" @click="recordShare"><svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413Z"/></svg></a><a class="share-menu-link" :href="`https://x.com/intent/tweet?text=${encodeURIComponent(shareText())}&url=${encodeURIComponent(shareUrl())}`" target="_blank" rel="noopener" aria-label="Bagikan di X" title="X" @click="recordShare"><svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M18.244 2.25h3.308l-7.227 8.26 8.502 11.24H16.17l-5.214-6.817L4.99 21.75H1.68l7.73-8.835L1.254 2.25H8.08l4.713 6.231zm-1.161 17.52h1.833L7.084 4.126H5.117z"/></svg></a><a class="share-menu-link" :href="`https://www.threads.net/intent/post?text=${encodeURIComponent(`${shareText()} ${shareUrl()}`)}`" target="_blank" rel="noopener" aria-label="Bagikan di Threads" title="Threads" @click="recordShare"><svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M18.263 11.097c-.03-3.486-1.92-5.586-5.111-5.586-2.13 0-3.922.963-4.863 2.499l2.062 1.438c.535-.843 1.272-1.543 2.628-1.543 1.528 0 2.318.85 2.544 2.431a15 15 0 0 0-2.236-.173c-4.125 0-6.068 1.867-6.068 4.336s1.943 3.99 4.804 3.99c3.139 0 5.013-2.115 5.781-4.735.798.361 1.348 1.204 1.348 2.47 0 3.387-3.907 5.232-7.22 5.232-4.885 0-8.077-3.207-8.077-8.424 0-6.392 4.223-10.487 9.9-10.487 3.808 0 5.69 1.671 6.97 3.914l2.108-1.475C21.44 2.078 18.331 0 13.663 0 6.227 0 1.168 5.277 1.168 12.934c0 7 4.953 11.066 10.856 11.066 4.878 0 9.809-2.846 9.809-7.716 0-2.545-1.46-4.231-3.569-5.187m-6.33 4.855c-1.077 0-2.026-.512-2.026-1.453 0-1.483 1.822-1.934 3.606-1.934.678 0 1.34.045 1.927.173-.422 1.927-1.671 3.215-3.508 3.214Z"/></svg></a><a class="share-menu-link" :href="`https://www.linkedin.com/sharing/share-offsite/?url=${encodeURIComponent(shareUrl())}`" target="_blank" rel="noopener" aria-label="Bagikan di LinkedIn" title="LinkedIn" @click="recordShare"><svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M20.447 20.452h-3.554v-5.569c0-1.328-.027-3.037-1.852-3.037-1.853 0-2.136 1.445-2.136 2.939v5.667H9.351V9h3.414v1.561h.046c.477-.9 1.637-1.85 3.37-1.85 3.601 0 4.267 2.37 4.267 5.455v6.286zM5.337 7.433a2.062 2.062 0 0 1-2.063-2.065 2.064 2.064 0 1 1 2.063 2.065zm1.782 13.019H3.555V9h3.564v11.452zM22.225 0H1.771C.792 0 0 .774 0 1.729v20.542C0 23.227.792 24 1.771 24h20.451C23.2 24 24 23.227 24 22.271V1.729C24 .774 23.2 0 22.222 0h.003z"/></svg></a><a class="share-menu-link" :href="`https://www.facebook.com/sharer/sharer.php?u=${encodeURIComponent(shareUrl())}`" target="_blank" rel="noopener" aria-label="Bagikan di Facebook" title="Facebook" @click="recordShare"><svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.47h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.47h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z"/></svg></a><button type="button" class="share-menu-link" aria-label="Bagikan di Instagram" title="Instagram" @click="shareInstagram"><svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2.163c3.204 0 3.584.012 4.85.07 3.252.148 4.771 1.691 4.919 4.919.058 1.265.069 1.645.069 4.849 0 3.205-.012 3.584-.069 4.849-.149 3.225-1.664 4.771-4.919 4.919-1.266.058-1.644.07-4.85.07-3.204 0-3.584-.012-4.849-.07-3.26-.149-4.771-1.699-4.919-4.92-.058-1.265-.07-1.644-.07-4.849 0-3.204.013-3.583.07-4.849.149-3.227 1.664-4.771 4.919-4.919 1.266-.057 1.645-.069 4.849-.069zM12 0C8.741 0 8.333.014 7.053.072 2.695.272.273 2.69.073 7.052.014 8.333 0 8.741 0 12c0 3.259.014 3.668.072 4.948.2 4.358 2.618 6.78 6.98 6.98C8.333 23.986 8.741 24 12 24c3.259 0 3.668-.014 4.948-.072 4.354-.2 6.782-2.618 6.979-6.98.059-1.28.073-1.689.073-4.948 0-3.259-.014-3.667-.072-4.947-.196-4.354-2.617-6.78-6.979-6.98C15.668.014 15.259 0 12 0zm0 5.838a6.162 6.162 0 1 0 0 12.324 6.162 6.162 0 0 0 0-12.324zM12 16a4 4 0 1 1 0-8 4 4 0 0 1 0 8zm6.406-11.845a1.44 1.44 0 1 0 0 2.881 1.44 1.44 0 0 0 0-2.881z"/></svg></button><button type="button" class="share-menu-link" aria-label="Salin tautan" title="Salin tautan" @click="copyLink"><Link2 :size="16" /></button></div>
          </div>
        </div>
        <div class="article-detail-layout mx-auto mt-8 px-4 sm:mt-12 lg:grid lg:grid-cols-[minmax(0,780px)_minmax(240px,1fr)] lg:gap-14">
          <section class="min-w-0">
            <div ref="articleRef" class="article-rich-content public-rich-content" v-html="article.content" />
            <div v-if="isLocked" class="premium-gate mt-12" role="region" aria-label="Akses premium">
              <div>
                <p class="premium-gate-eyebrow">Akses premium</p>
                <h2 class="premium-gate-title mt-3">Buka riset lengkap dan konteksnya.</h2>
                <p class="premium-gate-desc mt-3 max-w-[50ch] text-sm leading-6">Akun gratis memberi Anda jalur ke trial. Paket Pro membuka Research Desk, artikel premium, dan Market News.</p>
              </div>
              <div class="premium-gate-actions">
                <Link :href="user ? '/langganan' : '/register'" class="premium-gate-btn-primary inline-flex min-h-11 items-center justify-between px-4">{{ user ? 'Pilih akses' : 'Buat akun gratis' }} <ArrowRight :size="15" /></Link>
                <Link href="/langganan" class="premium-gate-btn-secondary inline-flex min-h-11 items-center justify-center px-4">Bandingkan paket</Link>
              </div>
            </div>
            <section id="article-comments" class="comments-section" aria-labelledby="comments-title">
              <div class="comments-heading">
                <div>
                  <p class="text-[13px] font-semibold text-brand-accent">Diskusi pembaca</p>
                  <h2 id="comments-title" class="mt-1.5 text-[clamp(1.5rem,5vw,2.1rem)] font-semibold leading-tight tracking-[-.035em] text-brand-ink">Komentar</h2>
                </div>
                <div class="comments-count" :aria-label="`${commentsCount} komentar`"><MessageCircle :size="16" /><strong>{{ commentsCount }}</strong><span>komentar</span></div>
              </div>
              <form v-if="user" class="comment-form" @submit.prevent="submitComment">
                <label class="grid gap-2"><span class="text-[13px] font-semibold text-brand-muted">Tanggapan Anda</span><textarea v-model="form.content" rows="4" required class="comment-input" placeholder="Bagikan pandangan atau pertanyaan Anda."></textarea></label>
                <p v-if="form.errors.content" class="mt-2 text-xs text-red-600">{{ form.errors.content }}</p>
                <button type="submit" class="comment-submit" :disabled="form.processing">{{ form.processing ? 'Mengirim…' : 'Kirim komentar' }}</button>
              </form>
              <p v-else class="comment-login">Masuk untuk ikut berdiskusi. <Link href="/login">Masuk</Link></p>
              <ol v-if="article.comments?.length" class="comments-list" aria-label="Daftar komentar">
                <li v-for="comment in article.comments" :key="comment.id" class="comment-item"><div class="comment-avatar" aria-hidden="true">{{ comment.author_name?.charAt(0) }}</div><div class="min-w-0 flex-1"><div class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1"><strong class="text-sm text-brand-ink">{{ comment.author_name }}</strong><time class="font-mono text-[11px] text-brand-muted">{{ comment.date }}</time></div><p class="mt-2 whitespace-pre-wrap text-sm leading-6 text-brand-muted">{{ comment.content }}</p></div></li>
              </ol>
              <p v-else class="comments-empty">Belum ada komentar. Mulai diskusinya.</p>
            </section>
          </section>
          <aside v-if="relatedArticles.length" class="related-articles mt-12 border-t border-brand-border pt-8 lg:sticky lg:top-24 lg:mt-0 lg:self-start lg:border-l lg:border-t-0 lg:pl-8 lg:pt-0" aria-labelledby="related-articles-title">
            <div class="flex items-end justify-between gap-4 pb-3">
              <h2 id="related-articles-title" class="text-2xl font-semibold leading-none tracking-[-.025em] text-brand-ink">Artikel Lainnya</h2>
              <span class="text-xs font-medium text-brand-muted">{{ relatedArticles.length }}</span>
            </div>
            <div class="divide-y divide-brand-border">
              <Link v-for="item in relatedArticles" :key="item.id" :href="`/artikel/${item.slug}`" class="group block py-4">
                <p class="text-[12px] font-semibold text-brand-accent">{{ item.category || 'Jurnal Avenir' }}</p>
                <h3 class="mt-1.5 text-base font-semibold leading-[1.32] tracking-[-.02em] text-brand-ink transition-colors group-hover:text-brand-accent">{{ $formatEditorialTitle(item.title) }}</h3>
                <p class="mt-2.5 flex items-center gap-1.5 text-[12px] text-brand-muted"><Clock3 :size="12" /> {{ item.published_at || 'Terbaru' }}</p>
              </Link>
            </div>
            <Link href="/artikel" class="mt-4 inline-flex items-center gap-1.5 text-[13px] font-semibold text-brand-link transition-colors hover:text-brand-link-hover hover:underline">Semua artikel <ArrowRight :size="13" /></Link>
          </aside>
        </div>
      </article>
    </main><button v-show="showScrollTop" type="button" class="scroll-top-button" aria-label="Kembali ke atas" @click="scrollToTop"><ArrowUp :size="18" /></button><Transition name="feedback"><p v-if="feedback" class="article-feedback" role="status">{{ feedback }}</p></Transition><Footer />
  </div>
</template>

<style scoped>
@reference "../../../css/app.css";

#article-detail-main, #article-comments { scroll-margin-top: 84px; }
.article-detail-hero { position: static !important; margin-top: 0 !important; scroll-margin-top: 84px; }
.article-detail-cover { border-radius: 8px; overflow: hidden; }
.article-detail-cover-img { display: block; width: 100%; height: auto; aspect-ratio: 16 / 9; object-fit: contain; }
.article-detail-title { font-weight: 650; }
.article-detail-layout { display: grid; grid-template-columns: minmax(0, 780px) minmax(240px, 1fr); gap: 3.5rem; }
.article-actions { display: flex; flex-wrap: nowrap; align-items: center; justify-content: flex-start; gap: 1.75rem; border-bottom: 1px solid var(--brand-border); padding: 0.4rem 0; font-family: var(--font-sans); font-size: 0.8125rem; font-weight: 500; }
.article-action { display: inline-flex; min-height: 2.75rem; align-items: center; gap: 0.45rem; border: 0; background: transparent; padding: 0.5rem 0.35rem; color: var(--brand-muted); white-space: nowrap; cursor: pointer; transition: color 0.18s ease; }
.article-action:hover { color: var(--brand-accent); }
.share-menu { @apply absolute right-0 top-[calc(100%+.45rem)] z-30 flex gap-[.35rem] rounded-lg border border-brand-border bg-brand-surface p-[.4rem] shadow-[0_12px_30px_rgba(0,0,0,.15)]; }
.share-menu-link { @apply relative grid size-10 flex-none place-items-center rounded-md text-brand-ink transition-colors duration-200; }
.share-menu-link:hover { @apply bg-brand-soft text-brand-accent; }
.share-menu-link::after { content:attr(title); position:absolute; bottom:calc(100% + 6px); left:50%; transform:translateX(-50%); white-space:nowrap; background:var(--brand-ink); color:var(--brand-paper); font-family:var(--font-mono); font-size:9px; font-weight:700; letter-spacing:.04em; padding:3px 7px; border-radius:4px; opacity:0; pointer-events:none; transition:opacity .15s; }
.share-menu-link:hover::after { opacity:1; }
.article-rich-content :deep(*) { @apply max-w-full; }
.article-rich-content :deep(p), .article-rich-content :deep(li) { @apply max-w-[68ch] text-base leading-[1.75] text-brand-ink; }
.article-rich-content :deep(p) { @apply mb-[1.6rem]; }
.article-rich-content :deep(h2) { @apply mb-[1.15rem] mt-[2.25rem] max-w-[24ch] border-t border-brand-border pt-[1.2rem] text-[clamp(1.5rem,2vw,1.625rem)] font-bold leading-[1.3] tracking-tight; }
.article-rich-content :deep(h3) { @apply mb-[.9rem] mt-[1.5rem] text-[clamp(1.1875rem,1.5vw,1.25rem)] font-bold leading-[1.4] tracking-tight; }
.article-rich-content :deep(a) { @apply font-bold text-brand-emerald underline underline-offset-[.18em]; }.article-rich-content :deep(ul), .article-rich-content :deep(ol) { @apply mb-[1.8rem] max-w-[66ch] pl-[1.3rem]; }.article-rich-content :deep(img), .article-rich-content :deep(iframe) { @apply my-8 block h-auto w-full; }.article-rich-content :deep(iframe) { @apply min-h-[300px]; }.article-rich-content :deep(.article-table-scroll) { @apply my-8 w-full overflow-x-auto border border-brand-border; }.article-rich-content :deep(table) { @apply w-max min-w-full border-collapse text-[.82rem]; }.article-rich-content :deep(th), .article-rich-content :deep(td) { @apply min-w-32 border border-brand-border px-[.85rem] py-[.7rem] text-left; }.article-rich-content :deep(th) { @apply bg-brand-soft font-mono text-[.68rem] uppercase; }
.premium-gate {
  display: grid;
  gap: 1.5rem;
  padding: clamp(1.25rem, 3.5vw, 2.25rem);
  background: var(--brand-soft);
  color: var(--brand-ink);
  border: 1px solid var(--brand-border);
  border-radius: 11px;
  box-shadow: none;
}
.premium-gate-eyebrow {
  color: var(--brand-accent);
  font-size: 0.8125rem;
  font-weight: 650;
  line-height: 1.4;
}
.premium-gate-title {
  color: var(--brand-ink);
  font-size: clamp(1.32rem, 2.8vw, 1.88rem);
  line-height: 1.2;
  font-weight: 650;
  letter-spacing: -0.03em;
  max-width: 30ch;
}
.premium-gate-desc {
  color: var(--brand-muted);
}
.premium-gate-actions { @apply grid min-w-[min(100%,17rem)] content-end gap-3; }
.premium-gate-btn-primary,
.premium-gate-btn-secondary {
  border-radius: 8px;
  font-size: 0.875rem;
  font-weight: 650;
  line-height: 1.35;
  transition: filter 0.18s ease, background-color 0.18s ease;
}
.premium-gate-btn-primary {
  background: var(--brand-primary);
  color: var(--brand-primary-ink);
  border: 1px solid var(--brand-primary);
}
.premium-gate-btn-secondary {
  background: transparent;
  color: var(--brand-primary);
  border: 1px solid var(--brand-border);
}
.premium-gate-btn-primary:hover,
.premium-gate-btn-secondary:hover {
  filter: brightness(0.93);
}
.comments-section { margin-top: clamp(3rem, 8vw, 5rem); border-top: 1px solid var(--brand-border); padding-top: 1.5rem; }
.comments-heading { @apply flex items-end justify-between gap-4 border-b border-brand-border pb-[1.15rem]; }
.comments-count { display: inline-flex; flex: none; align-items: center; gap: 0.4rem; color: var(--brand-accent); font-size: 0.8125rem; font-weight: 600; }
.comments-count strong { font-size: 1rem; letter-spacing: 0; }
.comment-form { @apply mt-6; }
.comment-input { width: 100%; resize: vertical; border: 1px solid var(--brand-border); border-radius: 8px; background: var(--brand-paper); padding: 0.85rem 1rem; color: var(--brand-ink); font-size: 0.9rem; line-height: 1.55; outline: none; }
.comment-input::placeholder { color: var(--brand-muted); }
.comment-input:focus { border-color: var(--brand-accent); box-shadow: 0 0 0 2px color-mix(in srgb, var(--brand-focus) 22%, transparent); }
.comment-submit { min-height: 2.75rem; margin-top: 0.75rem; border-radius: 8px; background: var(--brand-primary); padding: 0.65rem 1.1rem; color: var(--brand-primary-ink); font-size: 0.8125rem; font-weight: 650; transition: background-color 0.18s ease, transform 0.18s ease; }
.comment-submit:hover { background: var(--brand-primary-hover); }
.comment-submit:active { transform: translateY(1px); }
.comment-submit:disabled { cursor: wait; opacity: 0.65; }
.comment-login { @apply mt-6 text-[.9rem] leading-[1.6] text-brand-muted; }.comment-login :deep(a) { color: var(--brand-link); font-weight: 650; text-decoration: underline; text-underline-offset: 0.18em; }
.comments-list { @apply mt-6 border-t border-brand-border; }.comment-item { @apply flex gap-3 border-b border-brand-border py-5; }.comment-avatar { display: grid; width: 2rem; height: 2rem; flex: none; place-items: center; border-radius: 6px; background: var(--brand-soft); color: var(--brand-accent); font-family: var(--font-mono); font-size: 0.75rem; font-weight: 700; }.comments-empty { @apply mt-6 text-[.9rem] text-brand-muted; }
.sentiment-badge { display: inline-flex; align-items: center; padding: 0; border: 0; background: transparent; color: var(--brand-muted); font-weight: 600; }
.sentiment-badge.has-prefix::before { content: '·'; margin-inline-end: 0.45rem; color: var(--brand-muted); }
.scroll-top-button { position: fixed; bottom: 1rem; right: 1rem; z-index: 40; display: grid; width: 2.75rem; height: 2.75rem; place-items: center; border: 1px solid var(--brand-border); border-radius: 8px; background: var(--brand-ink); color: var(--brand-paper); box-shadow: 0 10px 24px rgba(0,0,0,.2); transition: transform 0.18s ease, background-color 0.18s ease; }
.scroll-top-button:hover { transform: translateY(-2px); background: var(--brand-primary); color: var(--brand-primary-ink); }
.article-feedback { @apply fixed bottom-4 left-1/2 z-60 w-max max-w-[calc(100%-2rem)] -translate-x-1/2 rounded-lg border border-brand-border bg-brand-surface px-4 py-3 text-[.8rem] text-brand-ink shadow-[0_10px_30px_rgba(0,0,0,.15)]; }.feedback-enter-active,.feedback-leave-active { @apply transition duration-200; }.feedback-enter-from,.feedback-leave-to { @apply translate-y-2 opacity-0; }
.article-rich-content :deep([class^="av-"]),
.article-rich-content :deep([class*="av-"]) {
  padding: 0 !important;
  margin: 0 !important;
  max-width: 100% !important;
  background: transparent !important;
  border: none !important;
  box-shadow: none !important;
}
.article-rich-content :deep([class^="av-"]) *,
.article-rich-content :deep([class*="av-"]) * {
  box-sizing: border-box;
}
.article-rich-content :deep([class^="av-"]) p,
.article-rich-content :deep([class*="av-"]) p,
.article-rich-content :deep([class^="av-"]) li,
.article-rich-content :deep([class*="av-"]) li {
  color: var(--brand-ink) !important;
  font-size: inherit;
  line-height: 1.85;
  margin-bottom: 1.6rem;
  text-align: left;
}
.article-rich-content :deep([class^="av-"]) strong,
.article-rich-content :deep([class*="av-"]) strong,
.article-rich-content :deep([class^="av-"]) b,
.article-rich-content :deep([class*="av-"]) b {
  color: var(--brand-ink) !important;
  font-weight: 750;
}
.article-rich-content :deep([class^="av-"]) em,
.article-rich-content :deep([class*="av-"]) em {
  color: var(--brand-muted) !important;
  font-style: italic;
}
.article-rich-content :deep([class^="av-"]) h2,
.article-rich-content :deep([class*="av-"]) h2 {
  color: var(--brand-ink) !important;
  font-size: clamp(1.4rem, 2.5vw, 1.85rem);
  line-height: 1.25;
  letter-spacing: -0.02em;
  font-weight: 800;
  margin: 2.5rem 0 1rem;
}
.article-rich-content :deep([class*="-eyebrow"]) {
  color: #d97706 !important;
  font-size: 0.75rem;
  font-weight: 800;
  letter-spacing: 0.14em;
  text-transform: uppercase;
  margin-bottom: 0.8rem;
}
.article-rich-content :deep([class*="-deck"]) {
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
.article-rich-content :deep([class*="-facts"]) {
  display: flex;
  flex-wrap: wrap;
  margin: 0 0 2rem;
  border-bottom: 1px solid var(--brand-border);
}
.article-rich-content :deep([class*="-fact"]) {
  flex: 1 1 140px;
  padding: 0.8rem 1rem 1rem 0;
  margin-right: 1rem;
}
.article-rich-content :deep([class*="-fact"]:not(:last-child)) {
  border-right: 1px solid var(--brand-border);
}
.article-rich-content :deep([class*="-fact"] small) {
  display: block;
  margin-bottom: 4px;
  color: var(--brand-muted) !important;
  font-size: 0.65rem;
  letter-spacing: 0.1em;
  text-transform: uppercase;
  font-weight: 700;
}
.article-rich-content :deep([class*="-fact"] b) {
  display: block;
  color: var(--brand-ink) !important;
  font-size: 1.25rem;
  line-height: 1.2;
  font-weight: 800;
}
.article-rich-content :deep([class*="-note"]) {
  margin: 2rem 0;
  padding: 1.15rem 1.35rem;
  border-left: 3px solid #d97706;
  background: var(--brand-soft);
  color: var(--brand-ink) !important;
  text-align: left;
}
.article-rich-content :deep([class*="-note"] p) {
  margin: 0;
  color: var(--brand-ink) !important;
}
.article-rich-content :deep([class*="-warn"]) {
  margin: 2rem 0;
  padding: 1.15rem 1.35rem;
  border-left: 3px solid #ef4444;
  background: var(--brand-soft);
  color: var(--brand-ink) !important;
  text-align: left;
}
.article-rich-content :deep([class*="-warn"] p) {
  margin: 0;
  color: var(--brand-ink) !important;
}
.article-rich-content :deep([class*="-quote"]) {
  position: relative;
  margin: 2.5rem auto;
  padding: 1.75rem 1.75rem 1.5rem 3rem;
  border-left: 4px solid #d97706;
  background: var(--brand-soft);
}
.article-rich-content :deep([class*="-quote"]::before) {
  content: "\201C";
  position: absolute;
  left: 0.8rem;
  top: 0.2rem;
  color: #d97706;
  opacity: 0.6;
  font-size: 3rem;
  line-height: 1;
}
.article-rich-content :deep([class*="-quote"] p) {
  margin: 0;
  color: var(--brand-ink) !important;
  font-size: 1.05rem;
  line-height: 1.6;
  font-weight: 600;
  font-style: italic;
  text-align: left;
}
.article-rich-content :deep([class*="-quote"] cite) {
  display: block;
  margin-top: 0.8rem;
  color: #d97706 !important;
  font-size: 0.75rem;
  font-style: normal;
  font-weight: 800;
  letter-spacing: 0.1em;
  text-transform: uppercase;
}
.article-rich-content :deep([class*="-cap"]),
.article-rich-content :deep([class*="-src"]),
.article-rich-content :deep([class*="-disc"]),
.article-rich-content :deep(figcaption),
.article-rich-content :deep(.article-caption-source),
.article-rich-content :deep(.art-sources),
.article-rich-content :deep(.art-source),
.article-rich-content :deep(.ss-src) {
  font-size: 0.8125rem !important;
  line-height: 1.55 !important;
  color: var(--brand-muted) !important;
  margin-top: 0.5rem !important;
  margin-bottom: 2rem !important;
  font-style: italic !important;
  display: block !important;
  text-align: left !important;
}
.article-rich-content :deep([class*="-cap"]) *,
.article-rich-content :deep([class*="-src"]) *,
.article-rich-content :deep([class*="-disc"]) *,
.article-rich-content :deep(figcaption) *,
.article-rich-content :deep(.article-caption-source) *,
.article-rich-content :deep(.art-sources) *,
.article-rich-content :deep(.art-source) *,
.article-rich-content :deep(.ss-src) * {
  font-size: inherit !important;
  line-height: inherit !important;
  color: inherit !important;
  font-style: inherit !important;
}
.article-rich-content :deep(.avenir-view-dark-box),
.article-rich-content :deep([class*="avenir-view"]),
.article-rich-content :deep([class*="-take"]),
.article-rich-content :deep([style*="background:#0"]),
.article-rich-content :deep([style*="background:#1"]),
.article-rich-content :deep([style*="background: #0"]),
.article-rich-content :deep([style*="background: #1"]),
.article-rich-content :deep([style*="background-color:#0"]),
.article-rich-content :deep([style*="background-color:#1"]),
.article-rich-content :deep([style*="background-color: #0"]),
.article-rich-content :deep([style*="background-color: #1"]),
.article-rich-content :deep([style*="rgb(6,"]),
.article-rich-content :deep([style*="rgb(11,"]),
.article-rich-content :deep([style*="rgb(16,"]),
.article-rich-content :deep([style*="rgb(17,"]) {
  color: #e8f0eb !important;
}
.article-rich-content :deep(.avenir-view-dark-box) p,
.article-rich-content :deep([class*="avenir-view"]) p,
.article-rich-content :deep([class*="-take"] p),
.article-rich-content :deep([style*="background:#0"] p),
.article-rich-content :deep([style*="background:#1"] p),
.article-rich-content :deep([style*="background: #0"] p),
.article-rich-content :deep([style*="background: #1"] p),
.article-rich-content :deep([style*="background-color:#0"] p),
.article-rich-content :deep([style*="background-color:#1"] p),
.article-rich-content :deep([style*="background-color: #0"] p),
.article-rich-content :deep([style*="background-color: #1"] p),
.article-rich-content :deep([style*="rgb(6,"] p),
.article-rich-content :deep([style*="rgb(11,"] p),
.article-rich-content :deep([style*="rgb(16,"] p),
.article-rich-content :deep([style*="rgb(17,"] p) {
  color: #e8f0eb !important;
}
.article-rich-content :deep(.avenir-view-dark-box) strong,
.article-rich-content :deep(.avenir-view-dark-box) b,
.article-rich-content :deep([class*="avenir-view"]) strong,
.article-rich-content :deep([class*="avenir-view"]) b,
.article-rich-content :deep([class*="-take"]) strong,
.article-rich-content :deep([class*="-take"]) b {
  color: #ffffff !important;
  font-weight: 750;
}
.article-rich-content :deep(.avenir-view-dark-box) [class*="label"],
.article-rich-content :deep(.avenir-view-dark-box) > div:first-child,
.article-rich-content :deep([class*="-take-label"]) {
  color: #34d399 !important;
  font-weight: 800;
  letter-spacing: 0.12em;
}



@media (min-width: 640px) {
  main > article > :is(.article-detail-breadcrumb, .article-detail-hero, .article-detail-cover, .article-actions, .article-detail-layout) {
    width: calc(100% - 48px);
    max-width: none;
    margin-inline: auto;
    padding-inline: 0;
    min-width: 0;
  }
  .article-detail-layout > * {
    min-width: 0;
    max-width: 100%;
  }
  .premium-gate {
    grid-template-columns: minmax(0, 1fr) minmax(13rem, 0.52fr);
    align-items: end;
  }
}
@media (min-width: 1024px) {
  main > article > :is(.article-detail-breadcrumb, .article-detail-hero, .article-detail-cover, .article-actions, .article-detail-layout) {
    width: min(1190px, calc(100% - 68px));
  }
}
@media (max-width:1023px) { .article-detail-layout { display: block; } }
@media (max-width:639px) {
  main { border-inline: 0; }
  .article-detail-hero {
    padding: 1rem 1rem 0.875rem !important;
  }
  .article-detail-hero .article-detail-title {
    width: 100%;
    max-width: 100%;
    font-size: clamp(1.375rem, 5.8vw, 1.5rem) !important;
    line-height: 1.24 !important;
    letter-spacing: -0.025em !important;
    font-weight: 650 !important;
    margin-top: 0.5rem !important;
    overflow: visible !important;
    text-overflow: clip !important;
    white-space: normal !important;
    display: block !important;
    -webkit-line-clamp: unset !important;
    overflow-wrap: break-word !important;
    word-break: normal !important;
  }
  .article-detail-hero .article-detail-meta {
    margin-top: 9px !important;
  }
  .article-detail-cover {
    margin-inline: 16px;
  }
  .article-detail-layout {
    margin-top: 1.25rem;
  }
  .premium-gate {
    padding: 1rem;
    gap: 1.25rem;
  }
  .article-rich-content :deep(p),
  .article-rich-content :deep(li) {
    font-size: 12.75px !important;
    line-height: 1.65 !important;
  }
  .article-rich-content :deep([class^="av-"]) p,
  .article-rich-content :deep([class*="av-"]) p,
  .article-rich-content :deep([class^="av-"]) li,
  .article-rich-content :deep([class*="av-"]) li {
    font-size: 12.75px !important;
    line-height: 1.65 !important;
    margin-bottom: 14px !important;
    text-align: left !important;
  }
  .article-rich-content :deep([class*="-deck"]) {
    padding: 14px 14px !important;
    font-size: 13.5px !important;
    line-height: 1.65 !important;
    margin-bottom: 18px !important;
  }
  .article-rich-content :deep([class*="-quote"] p) {
    font-size: 13.5px !important;
    line-height: 1.65 !important;
    font-style: italic !important;
  }
  .article-rich-content :deep([class*="-facts"]) {
    margin-bottom: 18px !important;
  }
  .article-rich-content :deep([class*="-fact"]) {
    flex: 1 1 120px !important;
    padding: 8px 8px 10px 0 !important;
    margin-right: 8px !important;
  }
  .article-rich-content :deep([class*="-fact"] b) {
    font-size: 16px !important;
  }
  .article-rich-content :deep(h1) {
    font-size: clamp(1.375rem, 5.8vw, 1.5rem) !important;
    line-height: 1.24 !important;
    font-weight: 800 !important;
    margin-top: 1.5rem !important;
    margin-bottom: 0.75rem !important;
  }
  .article-rich-content :deep(h2),
  .article-rich-content :deep([class^="av-"]) h2,
  .article-rich-content :deep([class*="av-"]) h2 {
    font-size: 17.25px !important;
    line-height: 1.3 !important;
    font-weight: 700 !important;
    margin-top: 1.35rem !important;
    margin-bottom: 0.65rem !important;
    padding-top: 0.75rem !important;
  }
  .article-rich-content :deep(h3) {
    font-size: 14.25px !important;
    line-height: 1.4 !important;
    font-weight: 700 !important;
    margin-top: 1.15rem !important;
    margin-bottom: 0.5rem !important;
  }
  .article-rich-content :deep(h4),
  .article-rich-content :deep(h5),
  .article-rich-content :deep(h6) {
    font-size: 13px !important;
    line-height: 1.4 !important;
    font-weight: 600 !important;
    margin-top: 1rem !important;
    margin-bottom: 0.5rem !important;
  }
  .article-rich-content :deep([style*="font-size"]:not(h1):not(h2):not(h3):not(h4)) {
    font-size: 12.75px !important;
    line-height: 1.65 !important;
  }
  .article-rich-content :deep(table),
  .article-rich-content :deep(td) {
    font-size: 10.5px !important;
  }
  .article-rich-content :deep(th) {
    font-size: 8.25px !important;
  }
  .article-rich-content :deep([class*="-cap"]),
  .article-rich-content :deep([class*="-src"]),
  .article-rich-content :deep([class*="-disc"]),
  .article-rich-content :deep(figcaption),
  .article-rich-content :deep(.article-caption-source),
  .article-rich-content :deep(.art-sources),
  .article-rich-content :deep(.art-source),
  .article-rich-content :deep(.ss-src) {
    font-size: 9px !important;
    line-height: 1.5 !important;
  }
  .article-actions {
    justify-content: space-between;
    padding: 0.2rem 1rem;
    gap: 0.5rem;
  }
  .article-action {
    min-height: 2.75rem;
    padding: 0.5rem 0.25rem;
    font-size: 0.8125rem;
  }
  .article-action svg {
    flex: none;
  }
  .share-menu {
    @apply fixed inset-x-4 bottom-[calc(1rem+env(safe-area-inset-bottom))] top-auto gap-3 overflow-x-auto;
    scrollbar-width: none;
  }
  .share-menu::-webkit-scrollbar {
    @apply hidden;
  }
  .share-menu-link {
    @apply size-12;
  }
  .comments-section {
    @apply mt-14 pt-5;
  }
  .comments-heading {
    @apply items-center;
  }
  .comments-count {
    @apply size-10 justify-center rounded-md border border-brand-border;
  }
  .comments-count span,
  .comments-count svg {
    @apply hidden;
  }
  .comment-form {
    @apply mt-5;
  }
  .comment-input {
    @apply min-h-30 p-[.9rem];
  }
  .comment-submit {
    @apply w-full;
  }
  .comment-item {
    @apply gap-[.65rem] py-[1.1rem];
  }
}
@media (max-width:340px) {
  .article-action-label-secondary { display: none; }
  .article-action-icon-mobile {
    min-width: 2.75rem;
    min-height: 2.75rem;
    justify-content: center;
    padding: 0.5rem;
  }
}
</style>
