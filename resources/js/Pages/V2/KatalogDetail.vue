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
const commentsOpen = ref(false);
const feedback = ref('');
const showScrollTop = ref(false);

const form = useForm({
  content: '',
  guest_name: '',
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

const formattedTargetPrice = computed(() => {
  if (!props.research.target_price) return null;
  if (isNaN(props.research.target_price)) return props.research.target_price;
  return Number(props.research.target_price).toLocaleString('id-ID');
});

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

const share = async () => {
  const payload = {
    title: props.research.title,
    text: `${props.research.title} — Avenir Research`,
    url: window.location.href,
  };
  let shared = false;
  try {
    if (navigator.share) {
      await navigator.share(payload);
      shared = true;
    } else {
      await navigator.clipboard.writeText(payload.url);
      showFeedback('Tautan riset disalin ke clipboard.');
      shared = true;
    }
  } catch {
    return;
  }

  if (shared) {
    try {
      const response = await fetch(`/interaction/research/${props.research.id}/share`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf(), Accept: 'application/json' },
      });
      const data = await response.json();
      sharesCount.value = data.shares_count;
    } catch {
      // share count failure is non-fatal
    }
  }
};

const submitComment = () => {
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
        <nav class="flex min-h-12 items-center gap-2 border-b border-brand-border px-3 font-mono text-[10px] font-bold uppercase tracking-[.1em] text-brand-muted sm:px-6 lg:px-12" aria-label="Breadcrumb">
          <Link href="/" class="transition hover:text-brand-emerald">Beranda</Link>
          <span aria-hidden="true">/</span>
          <Link href="/katalog" class="transition hover:text-brand-emerald">Katalog Riset</Link>
          <span aria-hidden="true">/</span>
          <span class="truncate text-brand-ink" aria-current="page">{{ research.ticker || research.sector || 'Equity Research' }}</span>
        </nav>

        <!-- Editorial Header -->
        <header class="border-b-2 border-brand-ink px-3 py-10 sm:px-6 sm:py-14 lg:px-12 lg:py-16">
          <div class="max-w-[1100px]">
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
            <h1 class="mt-5 max-w-[19ch] text-[clamp(2.55rem,6vw,6.5rem)] font-black leading-[.92] tracking-[-.07em] text-brand-ink">
              {{ research.title }}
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
                  Rp {{ formattedTargetPrice }}
                </span>
              </div>
              <div>
                <span class="block font-mono text-[9px] font-bold uppercase tracking-[0.14em] text-brand-muted">Potensi Upside</span>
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
          <img :src="research.image" :alt="research.title" class="mx-auto aspect-[16/8] max-h-[680px] w-full object-cover" />
        </figure>

        <!-- Realtime Action Bar & Stats Bar -->
        <div class="mx-auto flex max-w-[1180px] flex-wrap border-b border-brand-border font-mono text-[10px] font-bold uppercase tracking-[.08em]">
          <button type="button" class="article-action" :class="isLiked ? 'text-brand-emerald' : ''" @click="toggleLike">
            <Heart :size="15" :fill="isLiked ? 'currentColor' : 'none'" /> {{ likesCount }} suka
          </button>
          <button type="button" class="article-action" @click="commentsOpen = !commentsOpen">
            <MessageCircle :size="15" /> {{ research.comments_count ?? 0 }} komentar
          </button>
          <span class="article-stat">
            <Eye :size="15" /> {{ research.views_count ?? 0 }} tayangan
          </span>
          <button type="button" class="article-action" :class="isBookmarked ? 'text-brand-emerald' : ''" @click="toggleBookmark">
            <Bookmark :size="15" :fill="isBookmarked ? 'currentColor' : 'none'" /> {{ isBookmarked ? 'Tersimpan' : 'Simpan' }}
          </button>
          <button type="button" class="article-action" @click="share">
            <Share2 :size="15" /> {{ sharesCount }} bagikan
          </button>

          <!-- Direct PDF Download action on top bar for quick access -->
          <a
            v-if="research.pdf_path && !isLocked"
            :href="`/katalog/${research.id}/download`"
            target="_blank"
            download
            class="article-action ml-auto bg-brand-emerald/10 text-brand-emerald hover:bg-brand-emerald hover:text-white"
          >
            <Download :size="15" /> Unduh PDF
          </a>
        </div>

        <!-- Comments Drawer / Collapsible Section -->
        <section v-if="commentsOpen" class="mx-auto max-w-[1180px] border-b border-brand-border px-3 py-8 sm:px-6 lg:px-0" aria-labelledby="comments-title">
          <div class="max-w-[780px]">
            <h2 id="comments-title" class="text-2xl font-black tracking-[-.04em]">Komentar & Diskusi Analisis</h2>
            <form class="mt-5" @submit.prevent="submitComment">
              <div v-if="!isLoggedIn" class="mb-3">
                <label class="block">
                  <span class="font-mono text-[10px] font-bold uppercase tracking-[.1em] text-brand-muted">Nama Anda (Tamu)</span>
                  <input
                    v-model="form.guest_name"
                    type="text"
                    placeholder="Nama Lengkap"
                    class="mt-1 block h-10 w-full border border-brand-border bg-brand-paper px-3 text-xs text-brand-ink outline-none focus:border-brand-emerald"
                  />
                </label>
              </div>
              <label class="grid gap-2">
                <span class="font-mono text-[10px] font-bold uppercase tracking-[.1em] text-brand-muted">Tanggapan Anda</span>
                <textarea
                  v-model="form.content"
                  rows="4"
                  required
                  class="w-full border border-brand-border bg-brand-paper p-3 text-sm outline-none placeholder:text-brand-muted focus:border-brand-emerald"
                  placeholder="Tulis pertanyaan seputar valuasi, proyeksi pendapatan, atau tesis investasi emiten ini."
                ></textarea>
              </label>
              <p v-if="form.errors.content" class="mt-2 text-xs text-red-600">{{ form.errors.content }}</p>
              <button class="mt-3 min-h-11 bg-brand-ink px-5 text-xs font-bold text-brand-paper transition hover:bg-brand-emerald" :disabled="form.processing">
                {{ form.processing ? 'Mengirim…' : 'Kirim Komentar' }}
              </button>
            </form>

            <ol v-if="research.comments?.length" class="mt-8 divide-y divide-brand-border border-t border-brand-border">
              <li v-for="comment in research.comments" :key="comment.id" class="py-5">
                <div class="flex flex-wrap justify-between gap-2 font-mono text-[10px]">
                  <strong class="text-brand-ink">{{ comment.author_name }}</strong>
                  <time class="text-brand-muted">{{ comment.date }}</time>
                </div>
                <p class="mt-2 whitespace-pre-wrap text-sm leading-6 text-brand-muted">{{ comment.content }}</p>
              </li>
            </ol>
            <p v-else class="mt-6 font-mono text-xs text-brand-muted">Belum ada diskusi untuk laporan ini. Jadilah yang pertama berkomentar.</p>
          </div>
        </section>

        <!-- Main Content Layout (Split Screen: Rich Content vs Sticky Sidebar) -->
        <div class="news-detail-layout mx-auto mt-10 max-w-[1180px] px-3 sm:mt-14 sm:px-6 lg:grid lg:grid-cols-[minmax(0,760px)_minmax(280px,1fr)] lg:gap-14 lg:px-0">
          <!-- Left Column: Rich Content / PDF Summary -->
          <section class="min-w-0">
            <!-- PDF Download Box (for PDF format) -->
            <div v-if="!isHtmlFormat" class="mb-10 border border-brand-border bg-brand-soft p-6 sm:p-8">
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

                <div class="shrink-0">
                  <a
                    v-if="!isLocked && research.pdf_path"
                    :href="`/katalog/${research.id}/download`"
                    target="_blank"
                    download
                    class="inline-flex min-h-11 items-center justify-center gap-2 border border-brand-emerald bg-brand-emerald px-5 font-mono text-[11px] font-black uppercase tracking-[0.1em] text-white transition-colors hover:bg-brand-ink"
                  >
                    <Download :size="15" /> Unduh Dokumen PDF
                  </a>
                  <button
                    v-else-if="!isLocked"
                    disabled
                    class="inline-flex min-h-11 cursor-not-allowed items-center justify-center gap-2 border border-brand-border bg-brand-surface px-5 font-mono text-[11px] font-bold uppercase tracking-[0.1em] text-brand-muted opacity-60"
                  >
                    PDF Sedang Diproses
                  </button>
                  <Link
                    v-else
                    href="/langganan"
                    class="inline-flex min-h-11 items-center justify-center gap-2 border border-amber-500/40 bg-amber-500/10 px-5 font-mono text-[11px] font-bold uppercase tracking-[0.1em] text-amber-700 transition-colors hover:bg-amber-500 hover:text-white dark:text-amber-300"
                  >
                    <LockKeyhole :size="13" /> Buka Akses PDF
                  </Link>
                </div>
              </div>
            </div>

            <!-- Rich Body Content -->
            <div ref="researchRef" class="article-rich-content public-rich-content">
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
                  <dd class="font-black text-brand-ink">Rp {{ formattedTargetPrice || '—' }}</dd>
                </div>
                <div class="flex items-center justify-between py-2.5">
                  <dt class="text-brand-muted">Potensi Upside</dt>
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
                    {{ item.title }}
                  </h3>
                  <div class="mt-2 flex items-center justify-between font-mono text-[9px] text-brand-muted">
                    <span v-if="item.target_price">TP: Rp {{ isNaN(item.target_price) ? item.target_price : Number(item.target_price).toLocaleString('id-ID') }}</span>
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
      <ArrowUp :size="18" /><span>Ke atas</span>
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
.article-action:hover {
  background: var(--brand-soft);
  color: var(--brand-emerald);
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
  font-size: clamp(1rem, 1.2vw, 1.125rem);
  line-height: 1.85;
}
.article-rich-content :deep(p) {
  margin: 0 0 1.6rem;
}
.article-rich-content :deep(h2) {
  max-width: 24ch;
  margin: 3.5rem 0 1.15rem;
  padding-top: 1.2rem;
  border-top: 1px solid var(--brand-border);
  font-size: clamp(1.65rem, 3vw, 2.45rem);
  font-weight: 900;
  letter-spacing: -0.045em;
  line-height: 1;
}
.article-rich-content :deep(h3) {
  margin: 2.2rem 0 0.9rem;
  font-size: 1.3rem;
  font-weight: 800;
  letter-spacing: -0.025em;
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
  background: #101713;
  color: #f4f8f5;
  border: 1px solid rgba(110, 231, 161, 0.35);
  box-shadow: 10px 10px 0 rgba(37, 168, 115, 0.2);
}
.premium-gate-actions {
  display: grid;
  gap: 0.75rem;
  align-content: end;
  min-width: min(100%, 17rem);
}
@media (min-width: 640px) {
  .premium-gate {
    grid-template-columns: minmax(0, 1fr) minmax(13rem, 0.52fr);
    align-items: end;
  }
}

.scroll-top-button {
  position: fixed;
  right: 1rem;
  bottom: 1rem;
  z-index: 40;
  display: inline-flex;
  min-height: 2.75rem;
  align-items: center;
  gap: 0.45rem;
  border: 1px solid var(--brand-border);
  background: var(--brand-ink);
  padding: 0.65rem 0.8rem;
  color: var(--brand-paper);
  font-family: var(--font-mono);
  font-size: 0.65rem;
  font-weight: 700;
  letter-spacing: 0.08em;
  text-transform: uppercase;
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
</style>
