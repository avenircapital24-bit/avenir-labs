<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { ArrowRight, ArrowUp, Bookmark, Clock3, Eye, Heart, Link2, LockKeyhole, MessageCircle, Share2 } from 'lucide-vue-next';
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
const isBookmarked = ref(props.news.is_bookmarked ?? false);
const isBookmarkLoading = ref(false);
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
const showScrollTop = ref(false);
const updateScrollTop = () => { showScrollTop.value = window.scrollY > 480; };
const scrollToTop = () => window.scrollTo({ top: 0, behavior: 'smooth' });
const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content ?? '';
const showFeedback = (message) => { feedback.value = message; window.setTimeout(() => { feedback.value = ''; }, 2600); };

const hasCustomHtml = computed(() => {
  if (!props.news?.content) return false;
  const content = props.news.content;
  return (
    content.includes('av-article') ||
    content.includes('art-page') ||
    content.includes('<style') ||
    content.includes('class="av-') ||
    content.includes("class='av-")
  );
});

const executeEmbeddedScripts = () => {
  nextTick(() => {
    const container = newsRef.value;
    if (!container) return;
    const scripts = container.querySelectorAll('script');
    scripts.forEach((oldScript) => {
      if (oldScript.src) {
        const newScript = document.createElement('script');
        Array.from(oldScript.attributes).forEach((attr) => {
          newScript.setAttribute(attr.name, attr.value);
        });
        oldScript.remove();
        document.head.appendChild(newScript);
      } else {
        const inlineScript = document.createElement('script');
        Array.from(oldScript.attributes).forEach((attr) => {
          inlineScript.setAttribute(attr.name, attr.value);
        });
        inlineScript.textContent = oldScript.textContent;
        oldScript.remove();
        document.body.appendChild(inlineScript);
      }
    });
  });
};

const enhanceContent = async () => {
  await nextTick();
  executeEmbeddedScripts();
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

  if (!hasCustomHtml.value) {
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
  }
};

const toggleLike = async () => {
  if (!user.value) return router.visit('/login');
  try {
    const response = await fetch(`/interaction/news/${props.news.id}/like`, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf(), Accept: 'application/json' } });
    const data = await response.json(); isLiked.value = data.is_liked; likesCount.value = data.likes_count;
  } catch { showFeedback('Kami tidak dapat menyimpan reaksi Anda.'); }
};
const toggleBookmark = async () => {
  if (!user.value) return router.visit('/login');
  if (isBookmarkLoading.value) return;
  isBookmarkLoading.value = true;
  try {
    const response = await fetch(`/news/${props.news.id}/bookmark`, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-CSRF-TOKEN': csrf(),
        Accept: 'application/json',
      },
    });
    const data = await response.json();
    isBookmarked.value = data.is_bookmarked;
    showFeedback(data.is_bookmarked ? 'Berita disimpan ke koleksi.' : 'Berita dihapus dari koleksi.');
  } catch {
    showFeedback('Gagal memperbarui bookmark.');
  } finally {
    isBookmarkLoading.value = false;
  }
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
    <main id="news-detail-main" tabindex="-1" class="mx-auto w-full max-w-[1440px] bg-brand-surface">
      <article class="pb-14 sm:pb-20">
        <nav class="news-detail-breadcrumb hidden min-h-11 items-center gap-2 px-4 text-[13px] font-medium text-brand-muted sm:flex" aria-label="Breadcrumb"><Link href="/" class="transition hover:text-brand-accent">Beranda</Link><span aria-hidden="true">/</span><Link href="/news" class="transition hover:text-brand-accent">Market News</Link><span aria-hidden="true">/</span><span class="truncate text-brand-ink" aria-current="page">{{ news.category || 'Berita' }}</span></nav>
        <header class="news-detail-hero px-4 pt-4 pb-3.5 sm:pt-7 sm:pb-6">
          <div class="w-full max-w-full sm:max-w-[1050px]"><div v-if="news.category || news.is_paid || news.sentiment" class="news-detail-kicker flex flex-wrap items-center gap-x-2.5 gap-y-1 text-[13px] font-semibold"><span v-if="news.category" class="text-brand-accent">{{ news.category }}</span><span v-if="news.is_paid" class="inline-flex items-center gap-1 text-brand-accent"><LockKeyhole :size="12" aria-hidden="true" /> Premium</span><span v-if="news.sentiment" class="sentiment-badge" :class="{ 'has-prefix': news.category || news.is_paid }">{{ sentimentLabel }}</span></div><h1 class="news-detail-title mt-2.5 w-full max-w-full text-[clamp(1.85rem,3vw,2.5rem)] font-semibold leading-[1.2] tracking-[-.038em] text-brand-ink sm:mt-4">{{ $formatEditorialTitle(news.title) }}</h1><div class="news-detail-meta mt-[9px] flex flex-wrap items-center gap-x-2 gap-y-1 text-[13px] leading-5 text-brand-muted sm:mt-4"><span>Oleh {{ author }}</span><span aria-hidden="true">·</span><time>{{ news.published_at || 'Terbaru' }}</time><span v-if="news.source" class="hidden sm:inline" aria-hidden="true">·</span><span v-if="news.source" class="hidden sm:inline">{{ news.source }}</span></div></div>
        </header>
        <figure v-if="news.cover_image" class="news-detail-cover bg-brand-soft">
          <img :src="news.cover_image" :alt="news.title" class="news-detail-cover-img" />
        </figure>
        <div class="news-actions mx-auto max-w-[1180px] px-4 sm:px-6 lg:px-0" aria-label="Interaksi berita">
          <button type="button" class="news-action" :class="isLiked ? 'text-brand-emerald font-semibold' : ''" :aria-pressed="isLiked" :aria-label="`${likesCount} suka`" @click="toggleLike">
            <Heart :size="18" :fill="isLiked ? 'currentColor' : 'none'" aria-hidden="true" />
            <span>{{ likesCount }}</span>
          </button>
          <span class="news-stat" :aria-label="`${news.views_count ?? 0} dibaca`">
            <Eye :size="18" aria-hidden="true" />
            <span>{{ news.views_count ?? 0 }}</span>
          </span>
          <button
            type="button"
            class="news-action news-action-icon-mobile"
            :class="isBookmarked ? 'text-brand-emerald font-semibold' : ''"
            :disabled="isBookmarkLoading"
            :aria-pressed="isBookmarked"
            :aria-label="isBookmarked ? 'Hapus dari berita tersimpan' : 'Simpan berita'"
            :title="isBookmarked ? 'Tersimpan' : 'Simpan'"
            @click="toggleBookmark"
          >
            <Bookmark :size="18" :fill="isBookmarked ? 'currentColor' : 'none'" aria-hidden="true" />
            <span class="news-action-label-secondary">{{ isBookmarked ? 'Tersimpan' : 'Simpan' }}</span>
          </button>
          <div class="relative">
            <button
              type="button"
              class="news-action news-action-icon-mobile"
              :aria-expanded="shareOpen"
              aria-controls="news-share-menu"
              aria-label="Bagikan berita"
              title="Bagikan"
              @click="share"
            >
              <Share2 :size="18" aria-hidden="true" />
              <span class="news-action-label-secondary">Bagikan</span>
            </button>
            <div v-if="shareOpen" id="news-share-menu" class="share-menu" role="menu" aria-label="Bagikan berita"><a class="share-menu-link" :href="`https://wa.me/?text=${encodeURIComponent(`${shareText()} ${shareUrl()}`)}`" target="_blank" rel="noopener" aria-label="Bagikan ke WhatsApp" title="WhatsApp" @click="recordShare"><svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413Z"/></svg></a><a class="share-menu-link" :href="`https://x.com/intent/tweet?text=${encodeURIComponent(shareText())}&url=${encodeURIComponent(shareUrl())}`" target="_blank" rel="noopener" aria-label="Bagikan di X" title="X" @click="recordShare"><svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M18.244 2.25h3.308l-7.227 8.26 8.502 11.24H16.17l-5.214-6.817L4.99 21.75H1.68l7.73-8.835L1.254 2.25H8.08l4.713 6.231zm-1.161 17.52h1.833L7.084 4.126H5.117z"/></svg></a><a class="share-menu-link" :href="`https://www.threads.net/intent/post?text=${encodeURIComponent(`${shareText()} ${shareUrl()}`)}`" target="_blank" rel="noopener" aria-label="Bagikan di Threads" title="Threads" @click="recordShare"><svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M18.263 11.097c-.03-3.486-1.92-5.586-5.111-5.586-2.13 0-3.922.963-4.863 2.499l2.062 1.438c.535-.843 1.272-1.543 2.628-1.543 1.528 0 2.318.85 2.544 2.431a15 15 0 0 0-2.236-.173c-4.125 0-6.068 1.867-6.068 4.336s1.943 3.99 4.804 3.99c3.139 0 5.013-2.115 5.781-4.735.798.361 1.348 1.204 1.348 2.47 0 3.387-3.907 5.232-7.22 5.232-4.885 0-8.077-3.207-8.077-8.424 0-6.392 4.223-10.487 9.9-10.487 3.808 0 5.69 1.671 6.97 3.914l2.108-1.475C21.44 2.078 18.331 0 13.663 0 6.227 0 1.168 5.277 1.168 12.934c0 7 4.953 11.066 10.856 11.066 4.878 0 9.809-2.846 9.809-7.716 0-2.545-1.46-4.231-3.569-5.187m-6.33 4.855c-1.077 0-2.026-.512-2.026-1.453 0-1.483 1.822-1.934 3.606-1.934.678 0 1.34.045 1.927.173-.422 1.927-1.671 3.215-3.508 3.214Z"/></svg></a><a class="share-menu-link" :href="`https://www.linkedin.com/sharing/share-offsite/?url=${encodeURIComponent(shareUrl())}`" target="_blank" rel="noopener" aria-label="Bagikan di LinkedIn" title="LinkedIn" @click="recordShare"><svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M20.447 20.452h-3.554v-5.569c0-1.328-.027-3.037-1.852-3.037-1.853 0-2.136 1.445-2.136 2.939v5.667H9.351V9h3.414v1.561h.046c.477-.9 1.637-1.85 3.37-1.85 3.601 0 4.267 2.37 4.267 5.455v6.286zM5.337 7.433a2.062 2.062 0 0 1-2.063-2.065 2.064 2.064 0 1 1 2.063 2.065zm1.782 13.019H3.555V9h3.564v11.452zM22.225 0H1.771C.792 0 0 .774 0 1.729v20.542C0 23.227.792 24 1.771 24h20.451C23.2 24 24 23.227 24 22.271V1.729C24 .774 23.2 0 22.222 0h.003z"/></svg></a><a class="share-menu-link" :href="`https://www.facebook.com/sharer/sharer.php?u=${encodeURIComponent(shareUrl())}`" target="_blank" rel="noopener" aria-label="Bagikan di Facebook" title="Facebook" @click="recordShare"><svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.47h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.47h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z"/></svg></a><button type="button" class="share-menu-link" aria-label="Bagikan di Instagram" title="Instagram" @click="shareInstagram"><svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2.163c3.204 0 3.584.012 4.85.07 3.252.148 4.771 1.691 4.919 4.919.058 1.265.069 1.645.069 4.849 0 3.205-.012 3.584-.069 4.849-.149 3.225-1.664 4.771-4.919 4.919-1.266.058-1.644.07-4.85.07-3.204 0-3.584-.012-4.849-.07-3.26-.149-4.771-1.699-4.919-4.92-.058-1.265-.07-1.644-.07-4.849 0-3.204.013-3.583.07-4.849.149-3.227 1.664-4.771 4.919-4.919 1.266-.057 1.645-.069 4.849-.069zM12 0C8.741 0 8.333.014 7.053.072 2.695.272.273 2.69.073 7.052.014 8.333 0 8.741 0 12c0 3.259.014 3.668.072 4.948.2 4.358 2.618 6.78 6.98 6.98C8.333 23.986 8.741 24 12 24c3.259 0 3.668-.014 4.948-.072 4.354-.2 6.782-2.618 6.979-6.98.059-1.28.073-1.689.073-4.948 0-3.259-.014-3.667-.072-4.947-.196-4.354-2.617-6.78-6.979-6.98C15.668.014 15.259 0 12 0zm0 5.838a6.162 6.162 0 1 0 0 12.324 6.162 6.162 0 0 0 0-12.324zM12 16a4 4 0 1 1 0-8 4 4 0 0 1 0 8zm6.406-11.845a1.44 1.44 0 1 0 0 2.881 1.44 1.44 0 0 0 0-2.881z"/></svg></button><button type="button" class="share-menu-link" aria-label="Salin tautan" title="Salin tautan" @click="copyLink"><Link2 :size="16" /></button></div>
          </div>
        </div>
        <div class="news-detail-layout mx-auto mt-10 max-w-[1180px] px-4 sm:mt-14 sm:px-6 lg:grid lg:grid-cols-[minmax(0,780px)_minmax(240px,1fr)] lg:gap-14 lg:px-0">
        <section class="min-w-0">
          <div
            ref="newsRef"
            class="news-rich-content"
            :class="{ 'has-custom-html': hasCustomHtml, 'public-rich-content': !hasCustomHtml }"
            v-html="news.content"
          />
          <div
            v-if="news.source && news.source_url"
            class="mt-6 flex flex-wrap items-center justify-between gap-3 border border-brand-border bg-brand-soft/40 p-4 font-mono text-xs text-brand-muted"
          >
            <span>Sumber Berita: <strong class="text-brand-ink">{{ news.source }}</strong></span>
            <a
              :href="news.source_url"
              target="_blank"
              rel="nofollow noopener noreferrer"
              class="inline-flex items-center gap-1.5 font-bold text-brand-emerald hover:underline"
            >
              Baca di portal asal <ArrowRight :size="13" />
            </a>
          </div>
          <div v-if="isLocked" class="premium-gate mt-12" role="region" aria-label="Akses premium"><div><p class="premium-gate-eyebrow">Akses premium</p><h2 class="premium-gate-title mt-3">Buka analisis pasar secara utuh.</h2><p class="premium-gate-desc mt-3 max-w-[50ch] text-sm leading-6">Akun gratis memberi Anda jalur ke trial. Paket Pro membuka Research Desk, artikel premium, dan Market News.</p></div><div class="premium-gate-actions"><Link :href="user ? '/langganan' : '/register'" class="premium-gate-btn-primary inline-flex min-h-11 items-center justify-between px-4">{{ user ? 'Pilih akses' : 'Buat akun gratis' }} <ArrowRight :size="15" /></Link><Link href="/langganan" class="premium-gate-btn-secondary inline-flex min-h-11 items-center justify-center px-4">Bandingkan paket</Link></div></div>
          <section class="comments-section" aria-labelledby="comments-title">
            <div class="comments-heading">
              <div><p class="text-[13px] font-semibold text-brand-accent">Diskusi pembaca</p><h2 id="comments-title" class="mt-1.5 text-[clamp(1.5rem,5vw,2.1rem)] font-semibold leading-tight tracking-[-.035em] text-brand-ink">Komentar</h2></div>
              <div class="comments-count" :aria-label="`${news.comments_count ?? 0} komentar`"><MessageCircle :size="16" /><strong>{{ news.comments_count ?? 0 }}</strong><span>komentar</span></div>
            </div>
            <form v-if="user" class="comment-form" @submit.prevent="submitComment">
              <label class="grid gap-2"><span class="text-[13px] font-semibold text-brand-muted">Tanggapan Anda</span><textarea v-model="form.content" rows="4" required class="comment-input" placeholder="Bagikan pandangan atau pertanyaan Anda."></textarea></label>
              <p v-if="form.errors.content" class="mt-2 text-xs text-red-600">{{ form.errors.content }}</p>
              <button type="submit" class="comment-submit" :disabled="form.processing">{{ form.processing ? 'Mengirim…' : 'Kirim komentar' }}</button>
            </form>
            <p v-else class="comment-login">Masuk untuk ikut berdiskusi. <Link href="/login">Masuk</Link></p>
            <ol v-if="news.comments?.length" class="comments-list" aria-label="Daftar komentar">
              <li v-for="comment in news.comments" :key="comment.id" class="comment-item"><div class="comment-avatar" aria-hidden="true">{{ comment.author_name?.charAt(0) }}</div><div class="min-w-0 flex-1"><div class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1"><strong class="text-sm text-brand-ink">{{ comment.author_name }}</strong><time class="font-mono text-[11px] text-brand-muted">{{ comment.date }}</time></div><p class="mt-2 whitespace-pre-wrap text-sm leading-6 text-brand-muted">{{ comment.content }}</p></div></li>
            </ol>
            <p v-else class="comments-empty">Belum ada komentar. Mulai diskusinya.</p>
          </section>
        </section>
        <aside v-if="relatedNews.length" class="related-news mt-12 border-t border-brand-border pt-8 lg:sticky lg:top-24 lg:mt-0 lg:self-start lg:border-t-0 lg:border-l lg:pl-8 lg:pt-0" aria-labelledby="related-news-title"><div class="flex items-end justify-between gap-4 pb-3"><h2 id="related-news-title" class="text-2xl font-semibold leading-none tracking-[-.025em] text-brand-ink">Berita Terkait</h2><span class="text-xs font-medium text-brand-muted">{{ relatedNews.length }}</span></div><div class="divide-y divide-brand-border"><Link v-for="item in relatedNews" :key="item.id" :href="`/news/${item.slug}`" class="group block py-4"><p class="text-[12px] font-semibold text-brand-accent">{{ item.category || 'Market news' }}</p><h3 class="mt-1.5 text-base font-semibold leading-[1.32] tracking-[-.02em] text-brand-ink transition group-hover:text-brand-accent">{{ $formatEditorialTitle(item.title) }}</h3><p class="mt-2.5 flex items-center gap-1.5 text-[12px] text-brand-muted"><Clock3 :size="12" /> {{ item.published_at || 'Terbaru' }}</p></Link></div><Link href="/news" class="mt-4 inline-flex items-center gap-1.5 text-[13px] font-semibold text-brand-link transition hover:text-brand-link-hover hover:underline">Semua berita <ArrowRight :size="13" /></Link></aside>
        </div>
      </article>
    </main>
    <button v-show="showScrollTop" type="button" class="scroll-top-button" aria-label="Kembali ke atas" @click="scrollToTop"><ArrowUp :size="18" /></button>
    <Transition name="feedback"><p v-if="feedback" class="news-feedback" role="status">{{ feedback }}</p></Transition>
    <Footer />
  </div>
</template>

<style scoped>
.news-rich-content {
  width: 100%;
  max-width: 100%;
  overflow-wrap: break-word;
}

/* ── DEFAULT TYPOGRAPHY (Hanya untuk berita standar tanpa custom template HTML) ── */
.news-rich-content.public-rich-content :deep(*) {
  max-width: 100%;
}
.news-rich-content.public-rich-content :deep(p),
.news-rich-content.public-rich-content :deep(li) {
  max-width: 68ch;
  color: var(--brand-ink);
  font-size: var(--article-body-size, 1rem);
  line-height: 1.75;
  font-weight: 400;
}
.news-rich-content.public-rich-content :deep(p) {
  margin: 0 0 1.6rem;
}
.news-rich-content.public-rich-content :deep(h2) {
  max-width: 24ch;
  margin: 2.25rem 0 1.15rem;
  padding-top: 1.2rem;
  border-top: 1px solid var(--brand-border);
  font-size: var(--article-h2-size, clamp(1.5rem, 2vw, 1.625rem));
  font-weight: 700;
  letter-spacing: -.025em;
  line-height: 1.3;
}
.news-rich-content.public-rich-content :deep(h3) {
  margin: 1.5rem 0 .9rem;
  font-size: var(--article-h3-size, clamp(1.1875rem, 1.5vw, 1.25rem));
  font-weight: 700;
  letter-spacing: -.025em;
  line-height: 1.4;
}
.news-rich-content.public-rich-content :deep(a) {
  color: var(--brand-emerald);
  font-weight: 700;
  text-decoration: underline;
  text-underline-offset: .18em;
}
.news-rich-content.public-rich-content :deep(ul),
.news-rich-content.public-rich-content :deep(ol) {
  max-width: 66ch;
  margin: 0 0 1.8rem;
  padding-left: 1.3rem;
}

/* Media & Embeds */
.news-rich-content :deep(img),
.news-rich-content :deep(iframe) {
  display: block;
  width: 100%;
  height: auto;
  margin: 2rem 0;
}
.news-rich-content :deep(iframe) {
  min-height: 300px;
}
.news-rich-content :deep(.article-table-scroll) {
  margin: 2rem 0;
  width: 100%;
  overflow-x: auto;
  -webkit-overflow-scrolling: touch;
}

/* ── Caption / Source Standar untuk non-custom article ── */
.news-rich-content.public-rich-content :deep(.article-caption-source),
.news-rich-content.public-rich-content :deep(figcaption) {
  font-size: var(--article-caption-size, .75rem);
  line-height: 1.5;
  color: var(--brand-muted);
  margin-top: 0.5rem;
  margin-bottom: 2rem;
  font-style: italic;
  display: block;
  text-align: left;
}

.news-detail-cover {
  border-radius: 8px;
  overflow: hidden;
}
.news-detail-cover-img {
  display: block;
  width: 100%;
  height: auto;
  aspect-ratio: 16 / 9;
  object-fit: contain;
}
.news-detail-title {
  font-weight: 650;
}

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
.premium-gate-actions {
  display: grid;
  gap: 0.75rem;
  align-content: end;
  min-width: min(100%, 17rem);
}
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

.sentiment-badge {
  display: inline-flex;
  align-items: center;
  padding: 0;
  border: 0;
  background: transparent;
  color: var(--brand-muted);
  font-weight: 600;
}
.sentiment-badge.has-prefix::before {
  content: '·';
  margin-inline-end: 0.45rem;
  color: var(--brand-muted);
}

#news-detail-main, .comments-section { scroll-margin-top: 84px; }
.news-detail-hero { position: static !important; margin-top: 0 !important; scroll-margin-top: 84px; }
.scroll-top-button { position:fixed; right:1rem; bottom:1rem; z-index:40; display:grid; place-items:center; width:2.75rem; height:2.75rem; border:1px solid var(--brand-border); border-radius:8px; background:var(--brand-ink); color:var(--brand-paper); box-shadow:0 10px 24px rgba(0,0,0,.2); transition:transform .18s ease, background-color .18s ease; }
.scroll-top-button:hover { transform:translateY(-2px); background:var(--brand-primary); color:var(--brand-primary-ink); }
.news-actions { display:flex; flex-wrap:nowrap; align-items:center; justify-content:flex-start; gap:1.75rem; border-bottom:1px solid var(--brand-border); padding:.4rem 0; font-family:var(--font-sans); font-size:.8125rem; font-weight:500; }
.news-action { display:inline-flex; min-height:2.75rem; align-items:center; gap:.45rem; border:0; background:transparent; padding:.5rem .35rem; color:var(--brand-muted); white-space:nowrap; cursor:pointer; transition:color .18s ease; }
.news-action:hover { color:var(--brand-accent); }
.news-stat { display:inline-flex; min-height:2.75rem; align-items:center; gap:.45rem; border:0; background:transparent; padding:.5rem .35rem; color:var(--brand-muted); white-space:nowrap; cursor:default; pointer-events:none; }
.share-menu { position:absolute; z-index:30; top:calc(100% + .45rem); right:0; display:flex; gap:.35rem; border:1px solid var(--brand-border); border-radius:8px; background:var(--brand-surface); padding:.4rem; box-shadow:0 12px 30px rgba(0,0,0,.15); }.share-menu-link { display:grid; flex:none; place-items:center; width:2.5rem; height:2.5rem; position:relative; color:var(--brand-ink); transition:background-color .18s ease, color .18s ease; border-radius:6px; }.share-menu-link:hover { background:var(--brand-soft); color:var(--brand-accent); }.share-menu-link::after { content:attr(title); position:absolute; bottom:calc(100% + 6px); left:50%; transform:translateX(-50%); white-space:nowrap; background:var(--brand-ink); color:var(--brand-paper); font-family:var(--font-mono); font-size:9px; font-weight:700; letter-spacing:.04em; padding:3px 7px; border-radius:4px; opacity:0; pointer-events:none; transition:opacity .15s; }.share-menu-link:hover::after { opacity:1; }
.news-feedback { position:fixed; z-index:60; bottom:1rem; left:50%; transform:translateX(-50%); width:max-content; max-width:calc(100% - 2rem); border:1px solid var(--brand-border); border-radius:8px; background:var(--brand-surface); padding:.75rem 1rem; color:var(--brand-ink); font-size:.8rem; box-shadow:0 10px 30px rgba(0,0,0,.15); }.feedback-enter-active,.feedback-leave-active { transition:opacity .18s, transform .18s; }.feedback-enter-from,.feedback-leave-to { opacity:0; transform:translate(-50%,.5rem); }
.comments-section { margin-top:clamp(3rem,8vw,5rem); padding-top:1.5rem; border-top:1px solid var(--brand-border); }
.comments-heading { display:flex; align-items:end; justify-content:space-between; gap:1rem; padding-bottom:1.15rem; border-bottom:1px solid var(--brand-border); }
.comments-count { display:inline-flex; flex:none; align-items:center; gap:.4rem; color:var(--brand-accent); font-size:.8125rem; font-weight:600; }
.comments-count strong { font-size:1rem; letter-spacing:0; }
.comment-form { margin-top:1.5rem; }
.comment-input { width:100%; resize:vertical; border:1px solid var(--brand-border); border-radius:8px; background:var(--brand-paper); padding:.85rem 1rem; color:var(--brand-ink); font-size:.9rem; line-height:1.55; outline:none; }
.comment-input::placeholder { color:var(--brand-muted); }.comment-input:focus { border-color:var(--brand-accent); box-shadow:0 0 0 2px color-mix(in srgb, var(--brand-focus) 22%, transparent); }
.comment-submit { min-height:2.75rem; margin-top:.75rem; border-radius:8px; background:var(--brand-primary); padding:.65rem 1.1rem; color:var(--brand-primary-ink); font-size:.8125rem; font-weight:650; transition:background-color .18s ease, transform .18s ease; }.comment-submit:hover { background:var(--brand-primary-hover); }.comment-submit:active { transform:translateY(1px); }.comment-submit:disabled { cursor:wait; opacity:.65; }
.comment-login { margin-top:1.5rem; color:var(--brand-muted); font-size:.9rem; line-height:1.6; }.comment-login :deep(a) { color:var(--brand-link); font-weight:650; text-decoration:underline; text-underline-offset:.18em; }
.comments-list { margin-top:1.5rem; border-top:1px solid var(--brand-border); }.comment-item { display:flex; gap:.75rem; padding:1.25rem 0; border-bottom:1px solid var(--brand-border); }.comment-avatar { display:grid; flex:none; place-items:center; width:2rem; height:2rem; border-radius:6px; background:var(--brand-soft); color:var(--brand-accent); font-family:var(--font-mono); font-size:.75rem; font-weight:700; }.comments-empty { margin-top:1.5rem; color:var(--brand-muted); font-size:.9rem; }
@media (min-width:640px) {
  main > article > :is(.news-detail-breadcrumb, .news-detail-hero, .news-detail-cover, .news-actions, .news-detail-layout) {
    width: calc(100% - 48px);
    max-width: none;
    margin-inline: auto;
    padding-inline: 0;
    min-width: 0;
  }
  .news-detail-layout > * {
    min-width: 0;
    max-width: 100%;
  }
  .premium-gate { grid-template-columns:minmax(0,1fr) minmax(13rem,.52fr); align-items:end; }
}
@media (min-width:1024px) {
  main > article > :is(.news-detail-breadcrumb, .news-detail-hero, .news-detail-cover, .news-actions, .news-detail-layout) {
    width: min(1190px, calc(100% - 68px));
  }
}
@media (max-width:639px) {
  main { border-inline:0; }
  .news-detail-hero { padding:1rem 1rem .875rem; }
  .news-detail-hero .news-detail-title { width:100%; max-width:100%; font-size:clamp(1.625rem, 6.8vw, 1.75rem); font-weight:650; line-height:1.22; letter-spacing:-.025em; overflow:visible; text-overflow:clip; white-space:normal; display:block; -webkit-line-clamp:unset; overflow-wrap:break-word; word-break:normal; }
  .news-detail-hero .news-detail-meta { margin-top:9px; }
  .news-detail-cover { margin-inline: 16px; }
  .news-actions { justify-content:space-between; padding:.2rem 1rem; gap:.5rem; }
  .news-action,.news-stat { min-height:2.75rem; padding:.5rem .25rem; font-size:.8125rem; }
  .news-action svg,.news-stat svg { flex:none; }
  .news-detail-layout { margin-top:1.25rem; }
  .news-rich-content.public-rich-content :deep(p),
  .news-rich-content.public-rich-content :deep(li) { font-size:.9375rem; line-height:1.75; font-weight:400; }
  .news-rich-content.public-rich-content :deep(h2) { margin-top:2.25rem; font-size:1.5rem; line-height:1.3; }
  .news-rich-content.public-rich-content :deep(h3) { margin-top:1.5rem; font-size:1.1875rem; line-height:1.4; }
  .news-rich-content :deep(iframe) { min-height:220px; }
  .news-rich-content :deep(th), .news-rich-content :deep(td) { padding:.6rem .7rem; }
  .premium-gate { padding:1rem; gap:1.25rem; }
  .comments-section { margin-top:3.5rem; padding-top:1.25rem; }
  .comments-heading { align-items:center; }
  .comments-count { width:2.5rem; height:2.5rem; justify-content:center; border:1px solid var(--brand-border); border-radius:6px; }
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
@media (max-width:340px) {
  .news-action-label-secondary { display:none; }
  .news-action-icon-mobile { min-width:2.75rem; min-height:2.75rem; justify-content:center; padding:.5rem; }
}
</style>
