<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import {
  ArrowRight,
  ArrowUp,
  Bookmark,
  Calendar,
  Check,
  Clock3,
  Download,
  Eye,
  FileText,
  Heart,
  LockKeyhole,
  Link2,
  MessageCircle,
  Share2,
  Sparkles,
  TrendingDown,
  TrendingUp,
  UserCheck,
} from 'lucide-vue-next';
import Navbar from '@/Components/V2/Navbar.vue';
import Footer from '@/Components/V2/Footer.vue';
import { useToast } from '@/Composables/useToast';

const props = defineProps({
  research: { type: Object, required: true },
  relatedResearches: { type: Array, default: () => [] },
});

const page = usePage();
const user = computed(() => page.props.auth?.user ?? null);
const isLoggedIn = computed(() => Boolean(user.value));

const researchRef = ref(null);
const isLocked = computed(() => props.research.is_paid && !props.research.is_unlocked);
const isLiked = ref(props.research.is_liked ?? false);
const likesCount = ref(props.research.likes_count ?? 0);
const isLikeLoading = ref(false);

const isBookmarked = ref(props.research.is_bookmarked ?? false);
const isBookmarkLoading = ref(false);

const sharesCount = ref(props.research.shares_count ?? 0);
const shareOpen = ref(false);
const feedback = ref('');
const showScrollTop = ref(false);

const form = useForm({
  content: '',
});

const author = computed(() => props.research.author?.name || (typeof props.research.author === 'string' ? props.research.author : 'Tim Avenir Research'));
const authorRole = computed(() => props.research.author_role || props.research.author?.position || 'Senior Equity Analyst');
const authorAvatar = computed(() => props.research.author?.profile_photo_url || null);
const authorInitials = computed(() => (author.value || 'AR')
  .split(/\s+/)
  .slice(0, 2)
  .map((part) => part.charAt(0))
  .join('')
  .toUpperCase());

const description = computed(() => String(props.research.subtitle || props.research.content || '').replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 160));

const recommendation = computed(() => String(props.research.recommendation || 'BUY').trim().toUpperCase());
const recommendationTone = computed(() => {
  if (recommendation.value.includes('BUY') || recommendation.value.includes('BELI')) return 'rec-buy';
  if (recommendation.value.includes('SELL') || recommendation.value.includes('JUAL')) return 'rec-sell';
  return 'rec-hold';
});

const parseTargetNumber = (raw) => {
  let clean = String(raw ?? '').replace(/[^\d.,-]/g, '').trim();
  if (!clean || clean === '-') return null;
  if (/^-?\d{1,3}(\.\d{3})+(,\d+)?$/.test(clean)) {
    clean = clean.replace(/\./g, '').replace(',', '.');
  } else if (/^-?\d{1,3}(,\d{3})+(\.\d+)?$/.test(clean)) {
    clean = clean.replace(/,/g, '');
  } else {
    clean = clean.replace(',', '.');
  }
  const num = Number(clean);
  return Number.isFinite(num) ? num : null;
};

const formatTargetPrice = (raw) => {
  const val = String(raw ?? '').trim();
  if (!val || val === '-' || /^n\/a$/i.test(val)) return null;
  const usdMatch = val.match(/^(US\$|\$|USD)\s*(.+)$/i);
  if (usdMatch) {
    const num = parseTargetNumber(usdMatch[2]);
    if (num === null || num <= 0) return null;
    return `US$${num.toLocaleString('id-ID', { maximumFractionDigits: 2 })}`;
  }
  const fxMatch = val.match(/^(S\$|SGD|EUR|RM)\s*(.+)$/i);
  if (fxMatch) {
    const num = parseTargetNumber(fxMatch[2]);
    if (num === null || num <= 0) return null;
    return `${fxMatch[1].toUpperCase()} ${num.toLocaleString('id-ID', { maximumFractionDigits: 2 })}`;
  }
  const stripped = val.replace(/^Rp\.?\s*/i, '');
  const num = parseTargetNumber(stripped);
  if (num === null || num <= 0) return null;
  return `Rp ${num.toLocaleString('id-ID', { maximumFractionDigits: 2 })}`;
};

const formattedTargetPrice = computed(() => formatTargetPrice(props.research.target_price));

const isUpsidePositive = computed(() => {
  if (!props.research.upside) return true;
  return !String(props.research.upside).includes('-');
});

const isHtmlFormat = computed(() => {
  return props.research.format_type === 'html' || Boolean(props.research.content?.includes('art-page') || props.research.content?.includes('av-') || props.research.content?.includes('<table') || props.research.content?.includes('<canvas'));
});

const openAuth = (tab = 'login') => router.visit(tab === 'register' ? '/register' : '/login');
const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content ?? '';

const toast = useToast();

const updateScrollTop = () => {
  showScrollTop.value = window.scrollY > 480;
};
const scrollToTop = () => window.scrollTo({ top: 0, behavior: 'smooth' });

const showFeedback = (message, type = 'success') => {
  feedback.value = message;
  window.setTimeout(() => { feedback.value = ''; }, 2600);
  if (type === 'success') {
    toast.success(message);
  } else if (type === 'error') {
    toast.error(message);
  } else if (type === 'warning') {
    toast.warning(message);
  } else {
    toast.info(message);
  }
};

// ── Table responsive wrapper & script execution for Chart.js ──
const enhanceContent = async () => {
  await nextTick();
  const container = researchRef.value;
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

  const scripts = Array.from(container.querySelectorAll('script'));
  for (const oldScript of scripts) {
    const srcAttr = oldScript.getAttribute('src');
    if (srcAttr) {
      if ((srcAttr.includes('chart') || srcAttr.includes('Chart')) && typeof window.Chart !== 'undefined') {
        oldScript.remove();
        continue;
      }
      const existing = document.querySelector(`script[src="${srcAttr}"]`);
      if (existing && (typeof window.Chart !== 'undefined' || !srcAttr.includes('chart'))) {
        oldScript.remove();
        continue;
      }
      await new Promise((resolve) => {
        const newScript = document.createElement('script');
        Array.from(oldScript.attributes).forEach((attr) => newScript.setAttribute(attr.name, attr.value));
        newScript.onload = resolve;
        newScript.onerror = resolve;
        document.head.appendChild(newScript);
      });
      oldScript.remove();
    } else {
      const inlineScript = document.createElement('script');
      Array.from(oldScript.attributes).forEach((attr) => inlineScript.setAttribute(attr.name, attr.value));
      inlineScript.textContent = oldScript.textContent;
      oldScript.remove();
      document.body.appendChild(inlineScript);
    }
  }
};

const toggleLike = async () => {
  if (isLikeLoading.value) return;
  isLikeLoading.value = true;
  try {
    const response = await fetch(`/interaction/research/${props.research.id}/like`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf(), Accept: 'application/json' },
    });
    const data = await response.json();
    isLiked.value = data.is_liked;
    likesCount.value = data.likes_count;
  } catch {
    showFeedback('Gagal menyimpan reaksi suka.');
  } finally {
    isLikeLoading.value = false;
  }
};

const toggleBookmark = async () => {
  if (!isLoggedIn.value) {
    toast.error('Silakan masuk ke akun Anda terlebih dahulu untuk menyimpan bookmark riset.', { title: 'Akses Masuk Diperlukan' });
    return router.visit('/login');
  }
  if (isBookmarkLoading.value) return;
  isBookmarkLoading.value = true;
  try {
    const response = await fetch(`/katalog/${props.research.id}/bookmark`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf(), Accept: 'application/json' },
    });
    const data = await response.json();
    isBookmarked.value = data.is_bookmarked;
    showFeedback(data.is_bookmarked ? 'Laporan disimpan ke bookmark.' : 'Laporan dihapus dari bookmark.');
  } catch {
    showFeedback('Gagal memperbarui bookmark.', 'error');
  } finally {
    isBookmarkLoading.value = false;
  }
};

const shareUrl = () => window.location.href;
const shareText = () => `${props.research.title} - Avenir Research`;
const recordShare = async () => {
  try {
    const response = await fetch(`/interaction/research/${props.research.id}/share`, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf(), Accept: 'application/json' } });
    if (!response.ok) return;
    const data = await response.json(); sharesCount.value = data.shares_count;
  } catch { /* Sharing remains available when the counter cannot be updated. */ }
};
const share = async () => {
  if (navigator.share && window.matchMedia('(max-width: 767px)').matches) {
    try { await navigator.share({ title: props.research.title, text: shareText(), url: shareUrl() }); } catch { return; }
    recordShare();
    return;
  }
  shareOpen.value = !shareOpen.value;
};
const shareInstagram = async () => {
  if (navigator.share) {
    try {
      await navigator.share({ title: props.research.title, text: shareText(), url: shareUrl() });
      recordShare(); shareOpen.value = false;
      return;
    } catch { return; }
  }
  copyLink();
};
const copyLink = async () => {
  try { await navigator.clipboard.writeText(shareUrl()); showFeedback('Tautan riset disalin ke clipboard.'); recordShare(); shareOpen.value = false; } catch { showFeedback('Tautan tidak dapat disalin.', 'error'); }
};

const submitComment = () => {
  if (!isLoggedIn.value) return router.visit('/login');
  form.post(`/interaction/research/${props.research.id}/comment`, {
    preserveScroll: true,
    onSuccess: () => {
      form.reset('content');
      showFeedback('Komentar Anda berhasil dikirim.');
    },
  });
};

onMounted(() => {
  enhanceContent();
  window.addEventListener('scroll', updateScrollTop, { passive: true });
});

onBeforeUnmount(() => {
  window.removeEventListener('scroll', updateScrollTop);
});

watch(() => props.research.content, enhanceContent);
</script>

<template>
  <Head>
    <title>{{ research.title }} | Avenir Research</title>
    <meta name="description" :content="description || 'Laporan riset pasar modal dan valuasi emiten dari Avenir Research.'" />
    <link rel="canonical" :href="`https://researchavenir.com/katalog/${research.slug}`" />
    <meta property="og:type" content="article" />
    <meta property="og:title" :content="`${research.title} | Avenir Research`" />
    <meta property="og:description" :content="description" />
    <meta v-if="research.image" property="og:image" :content="research.image" />
  </Head>

  <div class="avenir-v2 min-h-[100dvh] overflow-x-clip bg-brand-paper text-brand-ink antialiased">
    <a href="#research-detail-main" class="public-skip-link">Lewati ke konten utama</a>
    <Navbar :user="user" active="research" @auth-request="openAuth" />

    <main id="research-detail-main" tabindex="-1" class="mx-auto w-full max-w-[1440px] border-x border-brand-border bg-brand-surface">
      <article class="pb-14 sm:pb-20">
        <!-- Breadcrumb Nav -->
        <nav class="flex min-h-12 items-center gap-2 border-b border-brand-border px-3 font-mono text-[10px] font-bold uppercase tracking-[.1em] text-brand-muted sm:px-6 lg:px-0" aria-label="Breadcrumb">
          <Link href="/" class="transition hover:text-brand-emerald">Beranda</Link>
          <span aria-hidden="true">/</span>
          <Link href="/katalog" class="transition hover:text-brand-emerald">Katalog Riset</Link>
          <span aria-hidden="true">/</span>
          <span class="truncate text-brand-ink" aria-current="page">{{ research.ticker || research.sector || 'Equity Research' }}</span>
        </nav>

        <!-- Editorial Header -->
        <header class="katalog-detail-hero border-b-2 border-brand-ink px-3 py-10 sm:px-6 sm:py-14">
          <div class="max-w-full sm:max-w-[1050px]">
            <!-- Eyebrows Badges -->
            <div class="flex flex-wrap items-center gap-2.5 font-mono text-[10px] font-bold uppercase tracking-[.12em]">
              <span v-if="research.ticker" class="border border-brand-ink bg-brand-ink px-2.5 py-1 text-brand-paper">
                {{ research.ticker }}
              </span>
              <span v-if="research.company_name" class="text-brand-muted">
                {{ research.company_name }}
              </span>
              <span v-if="research.sector" class="border border-brand-border bg-brand-soft px-2.5 py-1 text-brand-ink">
                {{ research.sector }}
              </span>
              <span class="rec-badge" :class="recommendationTone">
                {{ recommendation }}
              </span>
              <span v-if="research.report_type" class="border border-brand-border bg-brand-surface px-2.5 py-1 text-brand-muted">
                {{ research.report_type }}
              </span>
              <span v-if="research.is_premium" class="inline-flex items-center gap-1 border border-brand-emerald/40 bg-brand-emerald/10 px-2 py-1 text-brand-emerald">
                <LockKeyhole :size="11" /> Premium
              </span>
            </div>

            <!-- Title -->
            <h1 class="mt-5 max-w-full text-[clamp(2rem,3vw,2.5rem)] font-black leading-[1.2] tracking-[-.025em] text-brand-ink sm:max-w-[22ch]">
              {{ $formatEditorialTitle(research.title) }}
            </h1>

            <!-- Subtitle / Excerpt -->
            <p v-if="research.subtitle" class="mt-6 max-w-[66ch] text-[15px] leading-7 text-brand-muted sm:text-base">
              {{ research.subtitle }}
            </p>

            <!-- Key Investment Metrics Strip (Target Price, Upside, Rec) -->
            <div v-if="formattedTargetPrice || research.upside" class="mt-8 grid grid-cols-2 gap-3 border border-brand-border bg-brand-soft p-4 sm:grid-cols-4 sm:p-5">
              <div>
                <span class="block font-mono text-[9px] font-bold uppercase tracking-[0.14em] text-brand-muted">Target Price</span>
                <span class="mt-1 block font-mono text-lg font-black tracking-tight text-brand-ink sm:text-xl">
                  {{ formattedTargetPrice || 'Tidak ada target' }}
                </span>
              </div>
              <div>
                <span class="block font-mono text-[9px] font-bold uppercase tracking-[0.14em] text-brand-muted">{{ isUpsidePositive || !research.upside ? 'Potensi Upside' : 'Potensi Downside' }}</span>
                <div class="mt-1 flex items-center gap-1 font-mono text-lg font-black sm:text-xl" :class="isUpsidePositive ? 'text-brand-emerald' : 'text-red-600 dark:text-red-400'">
                  <TrendingUp v-if="isUpsidePositive" :size="18" />
                  <TrendingDown v-else :size="18" />
                  <span>{{ research.upside || '—' }}</span>
                </div>
              </div>
              <div>
                <span class="block font-mono text-[9px] font-bold uppercase tracking-[0.14em] text-brand-muted">Rekomendasi</span>
                <span class="mt-1 block font-mono text-base font-black uppercase tracking-wider text-brand-ink sm:text-lg">
                  {{ recommendation }}
                </span>
              </div>
              <div>
                <span class="block font-mono text-[9px] font-bold uppercase tracking-[0.14em] text-brand-muted">Format Laporan</span>
                <span class="mt-1 flex items-center gap-1.5 font-mono text-xs font-bold text-brand-ink sm:text-sm">
                  <FileText :size="14" class="text-brand-emerald" />
                  {{ isHtmlFormat ? 'Interactive Web Brief' : 'Dokumen PDF Lengkap' }}
                </span>
              </div>
            </div>

            <!-- Author & Publication Metadata -->
            <div class="mt-8 flex flex-wrap items-center gap-4 border-t border-brand-border pt-6 font-mono text-[10px] leading-5 text-brand-muted sm:gap-6">
              <div class="flex items-center gap-2.5">
                <div class="grid size-8 shrink-0 place-items-center overflow-hidden border border-brand-border bg-brand-soft text-brand-ink font-bold">
                  <img v-if="authorAvatar" :src="authorAvatar" :alt="author" class="h-full w-full object-cover">
                  <span v-else>{{ authorInitials }}</span>
                </div>
                <div>
                  <div class="flex items-center gap-1.5 font-bold text-brand-ink">
                    <span>{{ author }}</span>
                    <span class="inline-flex items-center text-brand-emerald" title="Verified Analyst"><UserCheck :size="12" /></span>
                  </div>
                  <span class="text-[9px] text-brand-muted">{{ authorRole }}</span>
                </div>
              </div>
              <span class="hidden sm:inline" aria-hidden="true">/</span>
              <div class="flex items-center gap-1.5">
                <Calendar :size="13" />
                <time>{{ research.date || research.created_at || 'Terbaru' }}</time>
              </div>
              <span class="hidden sm:inline" aria-hidden="true">/</span>
              <div class="flex items-center gap-1.5 text-brand-emerald font-bold">
                <Sparkles :size="13" />
                <span>Avenir Equity Research Desk</span>
              </div>
            </div>
          </div>
        </header>

        <!-- Cover Image (If present) -->
        <figure v-if="research.image" class="border-b border-brand-border bg-brand-soft">
          <img :src="research.image" :alt="research.title" class="h-[clamp(240px,52vw,620px)] w-full object-cover" />
        </figure>

        <!-- Realtime Action Bar & Stats Bar -->
        <div class="article-actions mx-auto max-w-[1180px] px-0 sm:px-6 lg:px-0" aria-label="Interaksi riset">
          <button type="button" class="article-action" :class="isLiked ? 'text-brand-emerald font-bold' : ''" :disabled="isLikeLoading" :aria-pressed="isLiked" @click="toggleLike">
            <Heart :size="15" :fill="isLiked ? 'currentColor' : 'none'" /> {{ likesCount }} suka
          </button>

          <span class="article-stat">
            <Eye :size="15" /> {{ research.views_count ?? 0 }} tayangan
          </span>
          <button type="button" class="article-action" :class="isBookmarked ? 'text-brand-emerald font-bold' : ''" :disabled="isBookmarkLoading" :aria-pressed="isBookmarked" @click="toggleBookmark">
            <Bookmark :size="15" :fill="isBookmarked ? 'currentColor' : 'none'" /> {{ isBookmarked ? 'Tersimpan' : 'Simpan' }}
          </button>
          <div class="relative">
            <button type="button" class="article-action w-full" :aria-expanded="shareOpen" aria-controls="research-share-menu" @click="share">
              <Share2 :size="15" /> {{ sharesCount }} bagikan
            </button>
            <div v-if="shareOpen" id="research-share-menu" class="share-menu" role="menu" aria-label="Bagikan riset">
              <a class="share-menu-link" :href="`https://wa.me/?text=${encodeURIComponent(`${shareText()} ${shareUrl()}`)}`" target="_blank" rel="noopener" aria-label="Bagikan ke WhatsApp" title="WhatsApp" @click="recordShare"><svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.198-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413Z"/></svg></a>
              <a class="share-menu-link" :href="`https://x.com/intent/tweet?text=${encodeURIComponent(shareText())}&url=${encodeURIComponent(shareUrl())}`" target="_blank" rel="noopener" aria-label="Bagikan di X" title="X" @click="recordShare"><svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M18.244 2.25h3.308l-7.227 8.26 8.502 11.24H16.17l-5.214-6.817L4.99 21.75H1.68l7.73-8.835L1.254 2.25H8.08l4.713 6.231z"/></svg></a>
              <a class="share-menu-link" :href="`https://www.threads.net/intent/post?text=${encodeURIComponent(`${shareText()} ${shareUrl()}`)}`" target="_blank" rel="noopener" aria-label="Bagikan di Threads" title="Threads" @click="recordShare"><svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M18.263 11.097c-.03-3.486-1.92-5.586-5.111-5.586-2.13 0-3.922.963-4.863 2.499l2.062 1.438c.535-.843 1.272-1.543 2.628-1.543 1.528 0 2.318.85 2.544 2.431a15 15 0 0 0-2.236-.173c-4.125 0-6.068 1.867-6.068 4.336s1.943 3.99 4.804 3.99c3.139 0 5.013-2.115 5.781-4.735.798.361 1.348 1.204 1.348 2.47 0 3.387-3.907 5.232-7.22 5.232-4.885 0-8.077-3.207-8.077-8.424 0-6.392 4.223-10.487 9.9-10.487 3.808 0 5.69 1.671 6.97 3.914l2.108-1.475C21.44 2.078 18.331 0 13.663 0 6.227 0 1.168 5.277 1.168 12.934c0 7 4.953 11.066 10.856 11.066 4.878 0 9.809-2.846 9.809-7.716 0-2.545-1.46-4.231-3.569-5.187m-6.33 4.855c-1.077 0-2.026-.512-2.026-1.453 0-1.483 1.822-1.934 3.606-1.934.678 0 1.34.045 1.927.173-.422 1.927-1.671 3.215-3.508 3.214Z"/></svg></a>
              <a class="share-menu-link" :href="`https://www.linkedin.com/sharing/share-offsite/?url=${encodeURIComponent(shareUrl())}`" target="_blank" rel="noopener" aria-label="Bagikan di LinkedIn" title="LinkedIn" @click="recordShare"><svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M20.447 20.452h-3.554v-5.569c0-1.328-.027-3.037-1.852-3.037-1.853 0-2.136 1.445-2.136 2.939v5.667H9.351V9h3.414v1.561h.046c.477-.9 1.637-1.85 3.37-1.85 3.601 0 4.267 2.37 4.267 5.455v6.286zM5.337 7.433a2.062 2.062 0 0 1-2.063-2.065 2.064 2.064 0 1 1 2.063 2.065zm1.782 13.019H3.555V9h3.564v11.452zM22.225 0H1.771C.792 0 0 .774 0 1.729v20.542C0 23.227.792 24 1.771 24h20.451C23.2 24 24 23.227 24 22.271V1.729C24 .774 23.2 0 22.222 0h.003z"/></svg></a>
              <a class="share-menu-link" :href="`https://www.facebook.com/sharer/sharer.php?u=${encodeURIComponent(shareUrl())}`" target="_blank" rel="noopener" aria-label="Bagikan di Facebook" title="Facebook" @click="recordShare"><svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.47h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.47h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z"/></svg></a>
              <button type="button" class="share-menu-link" aria-label="Bagikan di Instagram" title="Instagram" @click="shareInstagram"><svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2.163c3.204 0 3.584.012 4.85.07 3.252.148 4.771 1.691 4.919 4.919.058 1.265.069 1.645.069 4.849 0 3.205-.012 3.584-.069 4.849-.149 3.225-1.664 4.771-4.919 4.919-1.266.058-1.644.07-4.85.07-3.204 0-3.584-.012-4.849-.07-3.26-.149-4.771-1.699-4.919-4.92-.058-1.265-.07-1.644-.07-4.849 0-3.204.013-3.583.07-4.849.149-3.227 1.664-4.771 4.919-4.919 1.266-.057 1.645-.069 4.849-.069zM12 0C8.741 0 8.333.014 7.053.072 2.695.272.273 2.69.073 7.052.014 8.333 0 8.741 0 12c0 3.259.014 3.668.072 4.948.2 4.358 2.618 6.78 6.98 6.98C8.333 23.986 8.741 24 12 24c3.259 0 3.668-.014 4.948-.072 4.354-.2 6.782-2.618 6.979-6.98.059-1.28.073-1.689.073-4.948 0-3.259-.014-3.667-.072-4.947-.196-4.354-2.617-6.78-6.979-6.98C15.668.014 15.259 0 12 0zm0 5.838a6.162 6.162 0 1 0 0 12.324 6.162 6.162 0 0 0 0-12.324zM12 16a4 4 0 1 1 0-8 4 4 0 0 1 0 8zm6.406-11.845a1.44 1.44 0 1 0 0 2.881 1.44 1.44 0 0 0 0-2.881z"/></svg></button>
              <button type="button" class="share-menu-link" aria-label="Salin tautan" title="Salin tautan" @click="copyLink"><Link2 :size="16" /></button>
            </div>
          </div>

          <!-- Direct PDF Download action on top bar for quick access -->
          <!-- <a
            v-if="research.pdf_path && !isLocked"
            :href="`/katalog/${research.id}/download`"
            target="_blank"
            download
            class="pdf-quick-action article-action ml-auto bg-brand-emerald/10 text-brand-emerald hover:bg-brand-emerald hover:text-white"
          >
            <Download :size="15" /> Unduh PDF
          </a> -->
        </div>

        <!-- Main Content Layout (Split Screen: Rich Content vs Sticky Sidebar) -->
        <div class="news-detail-layout mx-auto mt-10 max-w-[1180px] px-3 sm:mt-14 sm:px-6 lg:grid lg:grid-cols-[minmax(0,780px)_minmax(240px,1fr)] lg:gap-14 lg:px-0">
          <!-- Left Column: Rich Content / PDF Summary -->
          <section class="min-w-0">
            <!-- PDF Download Box -->
            <div class="mb-10 border border-brand-border bg-brand-soft p-6 sm:p-8">
              <div class="flex flex-col gap-5 sm:flex-row sm:items-center sm:justify-between">
                <div class="flex items-start gap-4">
                  <div class="grid size-12 shrink-0 place-items-center border border-brand-border bg-brand-paper text-brand-emerald">
                    <FileText :size="24" />
                  </div>
                  <div>
                    <h2 class="text-lg font-black tracking-[-.02em] text-brand-ink">Dokumen Riset Institusional</h2>
                    <p class="mt-1 text-xs leading-5 text-brand-muted">
                      Laporan lengkap berformat PDF berisikan model DCF, sensitivitas valuasi, dan peer comparison lengkap.
                    </p>
                  </div>
                </div>

                <div class="pdf-action-wrap shrink-0">
                  <a
                    v-if="!isLocked && research.pdf_path"
                    :href="`/katalog/${research.id}/download`"
                    target="_blank"
                    download
                    class="pdf-action inline-flex min-h-11 items-center justify-center gap-2 border border-brand-primary bg-brand-primary px-5 font-mono text-[11px] font-black uppercase tracking-[0.1em] text-brand-primary-ink transition-colors hover:bg-brand-ink hover:text-brand-paper"
                  >
                    <Download :size="15" /> Unduh Dokumen PDF
                  </a>
                  <button
                    v-else-if="!isLocked"
                    disabled
                    class="pdf-action inline-flex min-h-11 cursor-not-allowed items-center justify-center gap-2 border border-brand-border bg-brand-surface px-5 font-mono text-[11px] font-bold uppercase tracking-[0.1em] text-brand-muted opacity-60"
                  >
                    PDF Sedang Diproses
                  </button>
                  <Link
                    v-else
                    href="/langganan"
                    class="pdf-action inline-flex min-h-11 items-center justify-center gap-2 border border-amber-500/40 bg-amber-500/10 px-5 font-mono text-[11px] font-bold uppercase tracking-[0.1em] text-amber-700 transition-colors hover:bg-amber-500 hover:text-white dark:text-amber-300"
                  >
                    <LockKeyhole :size="13" /> Buka Akses PDF
                  </Link>
                </div>
              </div>
            </div>

            <!-- Rich Body Content -->
            <div
              ref="researchRef"
              class="article-rich-content public-rich-content"
            >
              <div v-if="research.content" v-html="research.content" />
              <div v-else-if="research.subtitle" class="text-base leading-relaxed text-brand-muted">
                {{ research.subtitle }}
              </div>
              <div v-else class="py-6 text-sm text-brand-muted">
                Ringkasan eksekutif sedang disiapkan. Silakan unduh dokumen PDF untuk membaca analisis komprehensif.
              </div>
            </div>

            <!-- Premium Paywall Gate (when locked) -->
            <div v-if="isLocked" class="premium-gate mt-12" role="region" aria-label="Akses premium">
              <div>
                <p class="font-mono text-[10px] font-bold uppercase tracking-[.14em] text-emerald-300">Akses Premium Diperlukan</p>
                <h2 class="mt-4 max-w-[16ch] text-[clamp(2rem,4vw,3.4rem)] font-black leading-[.94] tracking-[-.055em] text-white">
                  Buka valuasi lengkap dan dokumen riset ini.
                </h2>
                <p class="mt-5 max-w-[50ch] text-sm leading-6 text-white/70">
                  Dapatkan akses tanpa batas ke seluruh laporan equity research, model keuangan emiten, Avenir Terminal, dan WhatsApp VIP discussion.
                </p>
              </div>
              <div class="premium-gate-actions">
                <Link
                  :href="isLoggedIn ? '/langganan' : '/register'"
                  class="inline-flex min-h-11 items-center justify-between bg-emerald-300 px-4 text-xs font-black text-[#07110b] transition hover:bg-white"
                >
                  {{ isLoggedIn ? 'Pilih Paket Langganan' : 'Buat Akun Gratis' }} <ArrowRight :size="15" />
                </Link>
                <Link
                  href="/langganan"
                  class="inline-flex min-h-11 items-center justify-center border border-white/30 px-4 text-xs font-bold text-white transition hover:border-emerald-300 hover:text-emerald-200"
                >
                  Bandingkan Fitur Paket
                </Link>
              </div>
            </div>

            <!-- Comments Section -->
            <section id="research-comments" class="comments-section" aria-labelledby="comments-title">
              <div class="comments-heading">
                <div>
                  <p class="font-mono text-[10px] font-bold uppercase tracking-[.12em] text-brand-emerald">Diskusi pembaca</p>
                  <h2 id="comments-title" class="mt-2 text-[clamp(1.6rem,6vw,2.25rem)] font-black leading-none tracking-[-.05em]">Komentar</h2></div>
                <div class="comments-count" :aria-label="`${research.comments_count ?? 0} komentar`"><MessageCircle :size="16" /><strong>{{ research.comments_count ?? 0 }}</strong><span>komentar</span></div>
              </div>
              <form v-if="isLoggedIn" class="comment-form" @submit.prevent="submitComment">
                <label class="grid gap-2"><span class="font-mono text-[10px] font-bold uppercase tracking-[.1em] text-brand-muted">Tanggapan Anda</span><textarea v-model="form.content" rows="4" required class="comment-input" placeholder="Bagikan pandangan atau pertanyaan Anda."></textarea></label>
                <p v-if="form.errors.content" class="mt-2 text-xs text-red-600">{{ form.errors.content }}</p>
                <button type="submit" class="comment-submit" :disabled="form.processing">{{ form.processing ? 'Mengirim…' : 'Kirim komentar' }}</button>
              </form>
              <p v-else class="comment-login">Masuk untuk ikut berdiskusi. <Link href="/login">Masuk</Link></p>
              <ol v-if="research.comments?.length" class="comments-list" aria-label="Daftar komentar">
                <li v-for="comment in research.comments" :key="comment.id" class="comment-item"><div class="comment-avatar" aria-hidden="true">{{ comment.author_name?.charAt(0) }}</div><div class="min-w-0 flex-1"><div class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1"><strong class="text-sm text-brand-ink">{{ comment.author_name }}</strong><time class="font-mono text-[10px] text-brand-muted">{{ comment.date }}</time></div><p class="mt-2 whitespace-pre-wrap text-sm leading-6 text-brand-muted">{{ comment.content }}</p></div></li>
              </ol>
              <p v-else class="comments-empty">Belum ada komentar. Mulai diskusinya.</p>
            </section>
          </section>

          <!-- Right Column: Sidebar (Summary & Related Reports) -->
          <aside class="mt-12 space-y-8 border-t border-brand-border pt-8 lg:sticky lg:top-24 lg:mt-0 lg:self-start lg:border-t-0 lg:border-l lg:pl-8 lg:pt-0" aria-label="Informasi Tambahan Riset">
            <!-- Quick Summary Panel -->
            <div class="border border-brand-border bg-brand-surface p-5 sm:p-6">
              <h2 class="font-mono text-[10px] font-bold uppercase tracking-[0.14em] text-brand-emerald">
                Ringkasan Investasi
              </h2>
              <dl class="mt-4 divide-y divide-brand-border font-mono text-[10px] uppercase tracking-[0.08em]">
                <div class="flex items-center justify-between py-2.5">
                  <dt class="text-brand-muted">Kode Emiten</dt>
                  <dd class="font-black text-brand-ink">{{ research.ticker || '—' }}</dd>
                </div>
                <div class="flex items-center justify-between py-2.5">
                  <dt class="text-brand-muted">Target Price</dt>
                  <dd class="font-black text-brand-ink">{{ formattedTargetPrice || 'Tidak ada target' }}</dd>
                </div>
                <div class="flex items-center justify-between py-2.5">
                  <dt class="text-brand-muted">{{ isUpsidePositive || !research.upside ? 'Potensi Upside' : 'Potensi Downside' }}</dt>
                  <dd class="font-black" :class="isUpsidePositive ? 'text-brand-emerald' : 'text-red-500'">{{ research.upside || '—' }}</dd>
                </div>
                <div class="flex items-center justify-between py-2.5">
                  <dt class="text-brand-muted">Sektor Saham</dt>
                  <dd class="font-bold text-brand-ink">{{ research.sector || 'Umum' }}</dd>
                </div>
                <div class="flex items-center justify-between py-2.5">
                  <dt class="text-brand-muted">Tipe Riset</dt>
                  <dd class="font-bold text-brand-ink">{{ research.report_type || 'Equity Report' }}</dd>
                </div>
              </dl>
            </div>

            <!-- Related Research Reports -->
            <div v-if="relatedResearches?.length" class="border-t border-brand-border pt-6">
              <div class="flex items-end justify-between gap-4 border-b-2 border-brand-ink pb-3">
                <h2 class="text-xl font-black leading-none tracking-[-.04em]">Riset Terkait</h2>
                <span class="font-mono text-[10px] text-brand-muted">{{ relatedResearches.length }}</span>
              </div>
              <div class="divide-y divide-brand-border">
                <Link
                  v-for="item in relatedResearches"
                  :key="item.id"
                  :href="`/katalog/${item.slug}`"
                  class="group block py-4"
                >
                  <div class="flex items-center gap-2 font-mono text-[9px] font-bold uppercase tracking-[.1em]">
                    <span v-if="item.ticker" class="text-brand-emerald">{{ item.ticker }}</span>
                    <span v-if="item.sector" class="text-brand-muted">• {{ item.sector }}</span>
                    <span v-if="item.recommendation" class="ml-auto font-black text-brand-ink">{{ item.recommendation }}</span>
                  </div>
                  <h3 class="mt-1.5 text-sm font-black leading-[1.2] tracking-[-.02em] text-brand-ink transition group-hover:text-brand-emerald">
                    {{ $formatEditorialTitle(item.title) }}
                  </h3>
                  <div class="mt-2 flex items-center justify-between font-mono text-[9px] text-brand-muted">
                    <span v-if="formatTargetPrice(item.target_price)">TP: {{ formatTargetPrice(item.target_price) }}</span>
                    <span class="flex items-center gap-1"><Clock3 :size="11" /> {{ item.date || 'Terbaru' }}</span>
                  </div>
                </Link>
              </div>
              <Link href="/katalog" class="mt-4 inline-flex items-center gap-2 font-mono text-[10px] font-bold uppercase tracking-[.1em] text-brand-emerald transition hover:text-brand-ink">
                Semua Katalog Riset <ArrowRight :size="13" />
              </Link>
            </div>
          </aside>
        </div>
      </article>
    </main>

    <!-- Floating Back to Top Button -->
    <button v-show="showScrollTop" type="button" class="scroll-top-button" aria-label="Kembali ke atas" @click="scrollToTop">
      <ArrowUp :size="18" />
    </button>

    <!-- Floating Toast Feedback -->
    <Transition name="feedback">
      <p v-if="feedback" class="article-feedback" role="status">{{ feedback }}</p>
    </Transition>

    <Footer />
  </div>
</template>

<style scoped>
.article-action,
.article-stat {
  display: inline-flex;
  min-height: 2.75rem;
  align-items: center;
  gap: 0.5rem;
  border-right: 1px solid var(--brand-border);
  padding: 0.65rem 0.85rem;
  color: var(--brand-muted);
  transition: color 0.18s ease, background-color 0.18s ease;
}
.article-actions {
  display: flex;
  flex-wrap: wrap;
  border-bottom: 1px solid var(--brand-border);
  font-family: var(--font-mono);
  font-size: 0.625rem;
  font-weight: 700;
  letter-spacing: 0.08em;
  text-transform: uppercase;
}
.share-menu {
  position: absolute;
  z-index: 30;
  top: calc(100% + 0.45rem);
  right: 0;
  display: flex;
  gap: 0.35rem;
  border: 1px solid var(--brand-border);
  background: var(--brand-surface);
  padding: 0.4rem;
  box-shadow: 0 12px 30px rgba(0,0,0,.15);
}
.share-menu-link {
  position: relative;
  display: grid;
  flex: none;
  place-items: center;
  width: 2.5rem;
  height: 2.5rem;
  color: var(--brand-ink);
  border-radius: 4px;
}
.share-menu-link:hover { background: var(--brand-soft); color: var(--brand-emerald); }
.share-menu-link::after { content: attr(title); position: absolute; bottom: calc(100% + 6px); left: 50%; transform: translateX(-50%); white-space: nowrap; background: var(--brand-ink); color: var(--brand-paper); font-family: var(--font-mono); font-size: 9px; padding: 3px 7px; border-radius: 3px; opacity: 0; pointer-events: none; }
.share-menu-link:hover::after { opacity: 1; }
.article-action:hover {
  background: var(--brand-soft);
  color: var(--brand-emerald);
}

.pdf-action-wrap {
  width: 100%;
}
.pdf-action {
  width: 100%;
  min-width: 14rem;
}

.rec-badge {
  display: inline-flex;
  align-items: center;
  border: 1px solid currentColor;
  padding: 0.25rem 0.6rem;
  font-weight: 900;
  letter-spacing: 0.08em;
}
.rec-buy {
  color: #047857;
  background: #ecfdf5;
}
.rec-sell {
  color: #b91c1c;
  background: #fef2f2;
}
.rec-hold {
  color: #a16207;
  background: #fffbeb;
}
:global(html[data-theme='dark']) .rec-buy {
  color: #86efac;
  background: rgba(22, 101, 52, 0.38);
}
:global(html[data-theme='dark']) .rec-sell {
  color: #fca5a5;
  background: rgba(153, 27, 27, 0.38);
}
:global(html[data-theme='dark']) .rec-hold {
  color: #fde68a;
  background: rgba(146, 64, 14, 0.35);
}

.article-rich-content :deep(*) {
  max-width: 100%;
}
.article-rich-content :deep(p),
.article-rich-content :deep(li) {
  max-width: 68ch;
  color: var(--brand-ink);
  font-size: var(--article-body-size, 1rem);
  line-height: 1.75;
}
.article-rich-content :deep(p) {
  margin: 0 0 1.6rem;
}
.article-rich-content :deep(h2) {
  max-width: 24ch;
  margin: 2.25rem 0 1.15rem;
  padding-top: 1.2rem;
  border-top: 1px solid var(--brand-border);
  font-size: var(--article-h2-size, clamp(1.5rem, 2vw, 1.625rem));
  font-weight: 700;
  letter-spacing: -.025em;
  line-height: 1.3;
}
.article-rich-content :deep(h3) {
  margin: 1.5rem 0 .9rem;
  font-size: var(--article-h3-size, clamp(1.1875rem, 1.5vw, 1.25rem));
  font-weight: 700;
  letter-spacing: -.025em;
  line-height: 1.4;
}
.article-rich-content :deep(a) {
  color: var(--brand-emerald);
  font-weight: 700;
  text-decoration: underline;
  text-underline-offset: 0.18em;
}
.article-rich-content :deep(ul),
.article-rich-content :deep(ol) {
  max-width: 66ch;
  margin: 0 0 1.8rem;
  padding-left: 1.3rem;
}
.article-rich-content :deep(img),
.article-rich-content :deep(iframe) {
  display: block;
  width: 100%;
  height: auto;
  margin: 2rem 0;
}
.article-rich-content :deep(iframe) {
  min-height: 300px;
}
.article-rich-content :deep(.article-table-scroll) {
  width: 100%;
  margin: 2rem 0;
  overflow-x: auto;
  border: 1px solid var(--brand-border);
}
.article-rich-content :deep(table) {
  width: max-content;
  min-width: 100%;
  border-collapse: collapse;
  font-size: 0.82rem;
}
.article-rich-content :deep(th),
.article-rich-content :deep(td) {
  min-width: 8rem;
  border: 1px solid var(--brand-border);
  padding: 0.7rem 0.85rem;
  text-align: left;
}
.article-rich-content :deep(th) {
  background: var(--brand-soft);
  font-family: var(--font-mono);
  font-size: 0.68rem;
  text-transform: uppercase;
}

.premium-gate {
  display: grid;
  gap: 2rem;
  padding: clamp(1.5rem, 4vw, 3.25rem);
  background: var(--brand-paper);
  color: var(--brand-ink);
  border: 1px solid rgba(110, 231, 161, 0.35);
  box-shadow: 10px 10px 0 rgba(37, 168, 115, 0.2);
}
:global(html[data-theme='dark']) .premium-gate {
  background: #101713;
  color: #f4f8f5;
}
.premium-gate-actions {
  display: grid;
  gap: 0.75rem;
  align-content: end;
  min-width: min(100%, 17rem);
}
@media (min-width: 640px) {
  .pdf-action-wrap {
    width: auto;
  }
  .premium-gate {
    grid-template-columns: minmax(0, 1fr) minmax(13rem, 0.52fr);
    align-items: end;
  }
}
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
@media (max-width: 1023px) {
  .news-detail-layout { display: block; }
}
.article-rich-content :deep([style*="background"]),
.article-rich-content :deep([style*="background-color"]),
.article-rich-content :deep(.bg-dark),
.article-rich-content :deep(.dark-card),
.article-rich-content :deep(.panel),
.article-rich-content :deep(.hero),
.article-rich-content :deep(.card),
.article-rich-content :deep(.box) {
  --brand-ink: #f4f8f5 !important;
  --brand-muted: #9ca3af !important;
  color: #f4f8f5 !important;
}
.article-rich-content :deep([style*="background"]) *,
.article-rich-content :deep([style*="background-color"]) *,
.article-rich-content :deep(.bg-dark) *,
.article-rich-content :deep(.dark-card) *,
.article-rich-content :deep(.panel) *,
.article-rich-content :deep(.hero) *,
.article-rich-content :deep(.card) *,
.article-rich-content :deep(.box) * {
  --brand-ink: #f4f8f5 !important;
  --brand-muted: #9ca3af !important;
  color: #f4f8f5 !important;
}
.article-rich-content :deep([style*="background"]) a,
.article-rich-content :deep([style*="background-color"]) a,
.article-rich-content :deep(.bg-dark) a,
.article-rich-content :deep(.dark-card) a,
.article-rich-content :deep(.panel) a,
.article-rich-content :deep(.card) a {
  color: #34d399 !important;
}

@media (max-width: 639px) {
  .katalog-detail-hero { padding: 2rem 1rem; }
  .katalog-detail-hero h1, .research-header h1 {
    font-size: clamp(2rem, 3vw, 2.5rem) !important;
    line-height: 1.2 !important;
    letter-spacing: -0.03em !important;
    font-weight: 800 !important;
  }
  .katalog-detail-hero h1 + p { margin-top: 1.5rem; }

  .article-actions {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    width: 100%;
    margin: 0;
    padding: 0;
    border-bottom: 1px solid var(--brand-border);
  }
  .article-actions > *:nth-child(1) {
    border-right: 1px solid var(--brand-border);
    border-bottom: 1px solid var(--brand-border);
  }
  .article-actions > *:nth-child(2) {
    border-bottom: 1px solid var(--brand-border);
    border-right: none;
  }
  .article-actions > *:nth-child(3) {
    border-right: 1px solid var(--brand-border);
    border-bottom: none;
  }
  .article-actions > *:nth-child(4),
  .article-actions > *:nth-child(4) > .article-action {
    border-right: none;
    border-bottom: none;
  }
  .article-actions > .relative {
    width: 100%;
    min-width: 0;
  }
  .article-actions > .relative > .article-action {
    width: 100%;
  }
  .article-action,
  .article-stat {
    width: 100%;
    min-width: 0;
    min-height: 2.85rem;
    justify-content: center;
    gap: 0.35rem;
    padding: 0.75rem 0.35rem;
    font-size: 0.62rem;
    letter-spacing: 0.04em;
    white-space: nowrap;
  }
  .article-action svg,
  .article-stat svg {
    flex: none;
  }
  .article-action:disabled {
    cursor: wait;
    opacity: 0.55;
  }
  .article-actions > .pdf-quick-action {
    grid-column: 1 / -1;
    min-height: 2.85rem;
    justify-content: center;
    margin: 0;
    border-top: 1px solid var(--brand-border);
    border-right: none;
    border-bottom: none;
    background: color-mix(in srgb, var(--brand-emerald) 12%, transparent);
    font-size: 0.65rem;
    font-weight: 800;
  }
  .share-menu {
    position: fixed;
    right: 1rem;
    bottom: calc(1rem + env(safe-area-inset-bottom));
    top: auto;
    left: 1rem;
    gap: 0.75rem;
    overflow-x: auto;
    -webkit-overflow-scrolling: touch;
    scrollbar-width: none;
  }
  .share-menu::-webkit-scrollbar {
    display: none;
  }
  .share-menu-link {
    width: 3rem;
    height: 3rem;
  }
  .news-detail-layout { margin-top: 2.5rem; }
  .article-rich-content :deep(p),
  .article-rich-content :deep(li) {
    font-size: 0.9375rem !important;
    line-height: 1.75 !important;
  }
  .article-rich-content :deep(h1) {
    font-size: clamp(2rem, 3vw, 2.5rem) !important;
    line-height: 1.2 !important;
    font-weight: 800 !important;
  }
  .article-rich-content :deep(h2) {
    font-size: 1.5rem !important;
    line-height: 1.3 !important;
    margin-top: 1.35rem !important;
  }
  .article-rich-content :deep(h3) {
    font-size: 1.1875rem !important;
    line-height: 1.4 !important;
  }
  .article-rich-content :deep([style*="font-size"]:not(h1):not(h2):not(h3):not(h4)) {
    font-size: 0.9375rem !important;
    line-height: 1.65 !important;
  }
  .article-rich-content :deep(div),
  .article-rich-content :deep(section),
  .article-rich-content :deep(blockquote),
  .article-rich-content :deep(.card),
  .article-rich-content :deep(.box),
  .article-rich-content :deep(.panel) {
    padding-left: 0.85rem !important;
    padding-right: 0.85rem !important;
    margin-left: 0 !important;
    margin-right: 0 !important;
    width: 100% !important;
    max-width: 100% !important;
    box-sizing: border-box !important;
  }
  .article-rich-content :deep(p), .article-rich-content :deep(li) { font-size: .9375rem; line-height: 1.75; }
  .article-rich-content :deep(h2) { margin-top: 2.25rem; font-size: 1.5rem; line-height: 1.3; }
  .comments-section { margin-top: 3.5rem; padding-top: 1.25rem; }
  .comments-heading { align-items: center; }
  .comments-count { width: 2.5rem; height: 2.5rem; justify-content: center; border: 1px solid var(--brand-border); }
  .comments-count span, .comments-count svg { display: none; }
  .comment-form { margin-top: 1.25rem; }
  .comment-input { padding: .9rem; }
  .comment-input:not(input) { min-height: 7.5rem; }
  .comment-submit { width: 100%; }
  .comment-item { gap: .65rem; padding-block: 1.1rem; }
}

.scroll-top-button {
  position: fixed;
  right: 1rem;
  bottom: 1rem;
  z-index: 40;
  display: grid;
  place-items: center;
  width: 2.75rem;
  height: 2.75rem;
  border: 1px solid var(--brand-border);
  background: var(--brand-ink);
  color: var(--brand-paper);
  box-shadow: 0 10px 24px rgba(0, 0, 0, 0.2);
  transition: transform 0.18s ease, background-color 0.18s ease;
}
.scroll-top-button:hover {
  transform: translateY(-2px);
  background: var(--brand-emerald);
  color: #07110b;
}

.article-feedback {
  position: fixed;
  z-index: 60;
  bottom: 1rem;
  left: 50%;
  transform: translateX(-50%);
  width: max-content;
  max-width: calc(100% - 2rem);
  border: 1px solid var(--brand-border);
  background: var(--brand-surface);
  padding: 0.75rem 1rem;
  color: var(--brand-ink);
  font-size: 0.8rem;
  box-shadow: 0 10px 30px rgba(0, 0, 0, 0.15);
}
.feedback-enter-active,
.feedback-leave-active {
  transition: opacity 0.18s, transform 0.18s;
}
.feedback-enter-from,
.feedback-leave-to {
  opacity: 0;
  transform: translate(-50%, 0.5rem);
}

@media (max-width: 760px) {
  .article-rich-content {
    min-width: 0;
    max-width: 100%;
  }

  .article-rich-content :deep(p),
  .article-rich-content :deep(li),
  .article-rich-content :deep([style*="font-size"]:not(h1):not(h2):not(h3):not(h4):not(.article-caption-source)) {
    font-size: 12.75px !important;
    line-height: 1.65 !important;
  }

  .article-rich-content.public-rich-content :deep(.article-caption-source) {
    font-size: 8.625px !important;
    line-height: 1.5 !important;
  }

  .article-rich-content :deep(h2) {
    font-size: 17.25px !important;
    line-height: 1.3 !important;
  }

  .article-rich-content :deep(h3) {
    font-size: 14.25px !important;
    line-height: 1.4 !important;
  }

  .article-rich-content :deep(.article-table-scroll) {
    width: 100%;
    max-width: 100%;
    max-height: 350px;
    min-width: 0;
    overflow-x: auto;
    overflow-y: auto;
    overscroll-behavior-x: contain;
    -webkit-overflow-scrolling: touch;
    scrollbar-width: thin;
    box-sizing: border-box;
  }

  .article-rich-content :deep(table) {
    width: max-content !important;
    min-width: 100% !important;
    max-width: none !important;
    table-layout: auto;
  }

  .article-rich-content :deep(td) {
    min-width: 7rem;
    padding: 0.55rem 0.65rem;
    font-size: 10.5px !important;
    white-space: nowrap;
  }

  .article-rich-content :deep(td *) {
    font-size: 10.5px !important;
  }

  .article-rich-content :deep(th) {
    min-width: 7rem;
    padding: 0.55rem 0.65rem;
    font-size: 8.25px !important;
    white-space: nowrap;
  }

  .article-rich-content :deep(th *) {
    font-size: 8.25px !important;
  }
}
</style>
