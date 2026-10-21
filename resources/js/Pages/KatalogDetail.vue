<script setup>
import { Head, usePage, Link, useForm, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import Paywall from '@/Components/Paywall.vue';
import { computed, ref, onMounted, watch, nextTick } from 'vue';

const props = defineProps({
    research: {
        type: Object,
        required: true,
    }
});

const researchRef = ref(null);

const executeEmbeddedScripts = async () => {
    await nextTick();
    const container = researchRef.value || document.querySelector('.guest-lock-content');
    if (!container) return;

    // Reset fallback classes if present
    container.querySelectorAll('.inst-chart').forEach(el => el.classList.remove('cjs-off'));

    const scripts = Array.from(container.querySelectorAll('script'));
    if (scripts.length === 0) return;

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
                Array.from(oldScript.attributes).forEach(attr => {
                    newScript.setAttribute(attr.name, attr.value);
                });
                newScript.onload = resolve;
                newScript.onerror = resolve;
                document.head.appendChild(newScript);
            });
            oldScript.remove();
        } else {
            const inlineScript = document.createElement('script');
            Array.from(oldScript.attributes).forEach(attr => {
                inlineScript.setAttribute(attr.name, attr.value);
            });
            inlineScript.textContent = oldScript.textContent;
            oldScript.remove();
            document.body.appendChild(inlineScript);
        }
    }
};

const wrapTablesInScrollContainer = () => {
    nextTick(() => {
        const container = researchRef.value || document.querySelector('.guest-lock-content') || document.querySelector('.summary-card');
        if (!container) return;

        const tables = container.querySelectorAll('table');
        tables.forEach(table => {
            let parent = table.parentElement;
            const pClass = parent ? (parent.getAttribute('class') || '') : '';

            if (parent && (
                parent.classList.contains('table-responsive-wrapper') ||
                parent.classList.contains('art-table-wrap') ||
                pClass.includes('tblwrap')
            )) {
                parent.style.cssText = 'width: 100% !important; max-width: 100% !important; min-width: 0px !important; overflow-x: auto !important; -webkit-overflow-scrolling: touch !important; display: block !important; margin: 1.5rem 0 !important;';
                table.style.minWidth = '650px';
                return;
            }

            const wrapper = document.createElement('div');
            wrapper.className = 'table-responsive-wrapper';
            wrapper.style.cssText = 'width: 100% !important; max-width: 100% !important; min-width: 0px !important; overflow-x: auto !important; -webkit-overflow-scrolling: touch !important; margin: 1.5rem 0 !important; border-radius: 8px; border: 1px solid rgba(255,255,255,0.08); background: #090b0a; display: block !important;';
            table.style.minWidth = '650px';
            table.parentNode.insertBefore(wrapper, table);
            wrapper.appendChild(table);
        });
    });
};

onMounted(() => {
    executeEmbeddedScripts();
    wrapTablesInScrollContainer();
});

watch(() => props.research?.content, () => {
    executeEmbeddedScripts();
    wrapTablesInScrollContainer();
});

const page = usePage();
const isLoggedIn = computed(() => !!page.props.auth?.user);

// Terkunci jika is_paid dan tidak unlocked
const isLocked = computed(() => props.research.is_paid && !props.research.is_unlocked);

const hasCustomHtml = computed(() => {
    if (!props.research?.content) return false;
    const content = props.research.content;
    return (
        content.includes('art-page') ||
        content.includes('av-') ||
        content.includes('-facts') ||
        content.includes('-fact') ||
        content.includes('-deck') ||
        content.includes('-eyebrow') ||
        content.includes('-cap') ||
        content.includes('-fig') ||
        content.includes('av-ai-institutional') ||
        content.includes('dcf-box') ||
        content.includes('<style') ||
        content.includes('<table') ||
        content.includes('<section') ||
        content.includes('<svg') ||
        content.includes('<iframe') ||
        content.includes('class=')
    );
});

// Format HTML Interaktif (pilihan admin/tim_internal atau legacy html)
const isHtmlFormat = computed(() => {
    return props.research.format_type === 'html' || hasCustomHtml.value;
});

// Deteksi apakah konten bawaan (migrasi) memiliki .hero sendiri
const hasCustomHero = computed(() => {
    if (!props.research.content) return false;
    return /class=['"][a-zA-Z0-9_-]*hero['"]/i.test(props.research.content);
});

const formattedPrice = computed(() => {
    if (!props.research.target_price) return null;
    if (isNaN(props.research.target_price)) return props.research.target_price;
    return Number(props.research.target_price).toLocaleString('id-ID');
});

const formattedDate = computed(() => {
    if (!props.research.created_at) return 'TBA';
    const date = new Date(props.research.created_at);
    return isNaN(date.getTime()) ? props.research.created_at : date.toLocaleDateString('id-ID', { day: 'numeric', month: 'long', year: 'numeric' });
});

// ── Komentar ──────────────────────────────────────────────────────────────
const commentForm = useForm({
    content: '',
    guest_name: ''
});

const submitComment = () => {
    commentForm.post(`/interaction/research/${props.research.id}/comment`, {
        preserveScroll: true,
        onSuccess: () => commentForm.reset('content'),
    });
};

// ── Like ──────────────────────────────────────────────────────────────────
const isLiked = ref(props.research.is_liked ?? false);
const likesCount = ref(props.research.likes_count ?? 0);
const isLikeLoading = ref(false);

const handleLike = async () => {
    if (isLikeLoading.value) return;
    isLikeLoading.value = true;
    try {
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content ?? '';
        const res = await fetch(`/interaction/research/${props.research.id}/like`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
                'Accept': 'application/json',
            },
        });
        const data = await res.json();
        isLiked.value = data.is_liked;
        likesCount.value = data.likes_count;
    } catch (e) {
        console.error('Like error:', e);
    } finally {
        isLikeLoading.value = false;
    }
};

// ── Bookmark ──────────────────────────────────────────────────────────────
const isBookmarked = ref(props.research.is_bookmarked ?? false);
const isBookmarkLoading = ref(false);

const handleBookmark = async () => {
    if (!isLoggedIn.value) {
        router.visit(route('login'));
        return;
    }
    if (isBookmarkLoading.value) return;
    isBookmarkLoading.value = true;
    try {
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content ?? '';
        const res = await fetch(`/katalog/${props.research.id}/bookmark`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
                'Accept': 'application/json',
            },
        });
        const data = await res.json();
        isBookmarked.value = data.is_bookmarked;
    } catch (e) {
        console.error('Bookmark error:', e);
    } finally {
        isBookmarkLoading.value = false;
    }
};

// ── Share ─────────────────────────────────────────────────────────────────
const toastVisible = ref(false);
const toastMessage = ref('');
let toastTimer = null;

const showToast = (msg) => {
    toastMessage.value = msg;
    toastVisible.value = true;
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => { toastVisible.value = false; }, 2500);
};

const sharesCount = ref(props.research.shares_count ?? 0);

const showComments = ref(false);
const toggleComments = () => {
    showComments.value = !showComments.value;
};

const handleShare = async () => {
    const url   = window.location.href;
    const title = props.research.title ?? 'Avenir Research';
    const text  = `${title} — Baca laporan riset saham di Avenir Research`;

    let shared = false;
    if (navigator.share) {
        try {
            await navigator.share({ title, text, url });
            shared = true;
        } catch (e) {
            // User cancelled
        }
    } else {
        try {
            await navigator.clipboard.writeText(url);
            showToast('Link berhasil disalin!');
            shared = true;
        } catch (e) {
            showToast('Gagal menyalin link.');
        }
    }

    if (shared) {
        try {
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content ?? '';
            const res = await fetch(`/interaction/research/${props.research.id}/share`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json',
                },
            });
            const data = await res.json();
            sharesCount.value = data.shares_count;
        } catch (e) {}
    }
};

const pageTitle = computed(() => {
  const baseTitle = props.research?.seo_title || props.research?.title || '';
  return `${baseTitle} | Avenir Research`;
});

const seoDescription = computed(() => {
  if (props.research?.meta_description) return props.research.meta_description;
  if (props.research?.subtitle) {
    return props.research.subtitle.replace(/<[^>]*>/g, '').trim().slice(0, 160);
  }
  if (props.research?.content) {
    return props.research.content.replace(/<[^>]*>/g, '').trim().slice(0, 160);
  }
  return 'Laporan riset saham komprehensif dan analisis dari Avenir Research.';
});

const seoKeywords = computed(() => {
  return props.research?.seo_keywords || props.research?.tags || props.research?.sector || null;
});

const ogTitle = computed(() => {
  const baseTitle = props.research?.og_title || props.research?.seo_title || props.research?.title || '';
  return `${baseTitle} | Avenir Research`;
});

const ogDescription = computed(() => {
  return props.research?.og_description || seoDescription.value;
});

const seoImage = computed(() => {
  const img = props.research?.og_image || props.research?.image;
  if (img) {
    if (img.startsWith('http')) {
      return img;
    }
    const cleanImg = img.replace(/^\//, '');
    if (!cleanImg.startsWith('storage/') && !cleanImg.startsWith('images/') && !cleanImg.startsWith('assets/')) {
      return `https://researchavenir.com/storage/${cleanImg}`;
    }
    return `https://researchavenir.com/${cleanImg}`;
  }
  return 'https://researchavenir.com/images/hero_laptop.png';
});

const pageUrl = computed(() => {
  return props.research?.canonical_url || `https://researchavenir.com/katalog/${props.research?.slug || ''}`;
});

const schemaType = computed(() => props.research?.schema_type || 'Article');

const jsonLdSchema = computed(() => {
  if (props.research?.structured_data) {
    try {
      return typeof props.research.structured_data === 'string' ? JSON.parse(props.research.structured_data) : props.research.structured_data;
    } catch (e) {
      // Fallback to auto generated
    }
  }

  return {
    '@context': 'https://schema.org',
    '@type': schemaType.value,
    'headline': props.research?.seo_title || props.research?.title || '',
    'description': seoDescription.value,
    'image': [seoImage.value],
    'datePublished': props.research?.created_at || '',
    'dateModified': props.research?.updated_at || props.research?.created_at || '',
    'author': {
      '@type': 'Person',
      'name': props.research?.author?.name || 'Avenir Research Team',
      'jobTitle': props.research?.author_role || 'Senior Equity Analyst'
    },
    'publisher': {
      '@type': 'Organization',
      'name': 'Avenir Research',
      'logo': {
        '@type': 'ImageObject',
        'url': 'https://researchavenir.com/favicon.png'
      }
    },
    'mainEntityOfPage': {
      '@type': 'WebPage',
      '@id': pageUrl.value
    }
  };
});
</script>

<template>
    <Head>
        <title>{{ pageTitle }}</title>
        <meta name="description" :content="seoDescription" />
        <meta v-if="seoKeywords" name="keywords" :content="seoKeywords" />
        <meta name="robots" content="index, follow, max-snippet:-1, max-image-preview:large" />
        <link rel="canonical" :href="pageUrl" />

        <meta property="og:title" :content="ogTitle" />
        <meta property="og:description" :content="ogDescription" />
        <meta property="og:type" content="article" />
        <meta property="og:url" :content="pageUrl" />
        <meta property="og:image" :content="seoImage" />

        <meta name="twitter:card" content="summary_large_image" />
        <meta name="twitter:title" :content="ogTitle" />
        <meta name="twitter:description" :content="ogDescription" />
        <meta name="twitter:image" :content="seoImage" />

        <!-- GEO Tags -->
        <meta name="geo.region" content="ID" />
        <meta name="geo.placename" content="Indonesia" />
        <meta name="geo.position" content="-0.789275;113.921327" />
        <meta name="ICBM" content="-0.789275, 113.921327" />
        <meta name="language" content="id-ID" />

        <!-- JSON-LD Article Schema -->
        <component :is="'script'" type="application/ld+json">
            {{ JSON.stringify(jsonLdSchema) }}
        </component>
    </Head>

  <AppLayout>
    <div :id="'page-' + research.slug" class="kdp-page" :class="{ 'has-custom-content': isHtmlFormat || hasCustomHtml || hasCustomHero }">
      <!-- Background glows -->
      <div class="kdp-glow kdp-glow-tr hidden md:block"></div>
      <div class="kdp-glow kdp-glow-bl hidden md:block"></div>

      <!-- ─── MOBILE-FIRST HERO BANNER ─────────────────────────────────── -->
      <div v-if="!hasCustomHero" class="kdp-hero-modern">
        <div class="kdp-hero-bg">
          <img v-if="research.image" :src="research.image" :alt="research.title" class="w-full h-full object-cover" />
          <div v-else class="w-full h-full bg-slate-800"></div>
          <div class="kdp-hero-overlay"></div>
        </div>

        <!-- Top Nav Icons -->
        <div class="kdp-top-nav">
          <Link href="/katalog" class="kdp-icon-btn" aria-label="Kembali ke Katalog">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="15 18 9 12 15 6"/></svg>
          </Link>
          <div class="flex gap-3">
            <button class="kdp-icon-btn" @click="handleShare" aria-label="Bagikan">
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M4 12v8a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-8"/><polyline points="16 6 12 2 8 6"/><line x1="12" y1="2" x2="12" y2="15"/></svg>
            </button>
            <button
              class="kdp-icon-btn"
              :class="{ 'kdp-icon-btn--active': isBookmarked }"
              @click="handleBookmark"
              :disabled="isBookmarkLoading"
              aria-label="Bookmark"
            >
              <svg width="18" height="18" viewBox="0 0 24 24" :fill="isBookmarked ? 'currentColor' : 'none'" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M19 21l-7-5-7 5V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z"/></svg>
            </button>
          </div>
        </div>


        <div class="kdp-hero-content">
          <div class="kdp-hero-info">
            <!-- Premium Badge -->
            <div v-if="research.is_premium" class="kdp-badge-premium-gold mb-4">
              <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
              PREMIUM
              <svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" class="ml-1 opacity-70"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
            </div>

            <!-- Ticker & Company Name -->
            <div class="kdp-company-row">
              <span class="kdp-ticker" v-if="research.ticker">{{ research.ticker }}</span>
              <span class="kdp-company-name">{{ research.company_name || research.sector || 'Perusahaan' }}</span>
            </div>

            <!-- Title -->
            <h1 class="kdp-h1-modern">{{ $formatEditorialTitle(research.title) }}</h1>

            <!-- Meta Row -->
            <div class="kdp-meta-modern">
              <span>Tanggal Terbit: {{ formattedDate }}</span>
              <span class="dot">•</span>
              <span class="flex items-center gap-1" v-if="research.is_premium">
                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                Premium Report
              </span>
              <span class="flex items-center gap-1" v-else>
                Free Report
              </span>
            </div>

            <!-- Author Info -->
            <div class="kdp-author-row">
              <div class="kdp-author-avatar">
                <img v-if="research.author?.profile_photo_url" :src="research.author.profile_photo_url" alt="Author" class="w-full h-full object-cover">
                <svg v-else width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
              </div>
              <div class="kdp-author-details">
                <div class="flex items-center gap-2">
                  <span class="kdp-author-name">{{ research.author ? research.author.name : 'Tim Avenir Research' }}</span>
                  <span class="kdp-author-badge">
                    <svg width="10" height="10" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm-2 15l-5-5 1.41-1.41L10 14.17l7.59-7.59L19 8l-9 9z"/></svg>
                    Avenir Research
                  </span>
                </div>
                <div class="kdp-author-role">{{ research.author_role || research.author?.position || 'Senior Equity Analyst' }}</div>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- Stats Bar -->
      <div v-if="!hasCustomHero" class="kdp-stats-bar-wrapper">
        <div class="kdp-container">
          <div class="kdp-stats-bar">
            <button
              class="kdp-stat-item kdp-stat-btn"
              :class="{ 'is-active': isLiked }"
              @click="handleLike"
              :disabled="isLikeLoading"
            >
              <svg width="18" height="18" viewBox="0 0 24 24" :fill="isLiked ? 'currentColor' : 'none'" stroke="currentColor" stroke-width="2"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/></svg>
              <span><strong>{{ likesCount }}</strong> Suka</span>
            </button>
            <div class="kdp-stat-sep"></div>
            <button
              class="kdp-stat-item kdp-stat-btn"
              @click="toggleComments"
            >
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
              <span><strong>{{ research.comments_count ?? 0 }}</strong> Komentar</span>
            </button>
            <div class="kdp-stat-sep"></div>
            <button
              class="kdp-stat-item kdp-stat-btn"
              @click="handleShare"
            >
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><line x1="8.59" y1="13.51" x2="15.42" y2="17.49"/><line x1="15.41" y1="6.51" x2="8.59" y2="10.49"/></svg>
              <span><strong>{{ sharesCount }}</strong> Bagikan</span>
            </button>
            <div class="kdp-stat-sep"></div>
            <button
              class="kdp-stat-item kdp-stat-btn"
              :class="{ 'is-active': isBookmarked }"
              @click="handleBookmark"
              :disabled="isBookmarkLoading"
              :aria-label="isBookmarked ? 'Hapus Bookmark' : 'Tambah Bookmark'"
            >
              <svg width="18" height="18" viewBox="0 0 24 24" :fill="isBookmarked ? 'currentColor' : 'none'" stroke="currentColor" stroke-width="2"><path d="M19 21l-7-5-7 5V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z"/></svg>
              <span>{{ isBookmarked ? 'Disimpan' : 'Simpan' }}</span>
            </button>
          </div>
        </div>
      </div>

      <!-- Comments Section (Toggled) -->
      <div v-show="showComments" class="kdp-container mt-4 mb-8">
        <div class="comments-card w-full">
          <h3 class="comments-title">Komentar</h3>

          <form @submit.prevent="submitComment" class="comment-form mb-8">
            <div v-if="!isLoggedIn" class="mb-4">
              <input v-model="commentForm.guest_name" type="text" placeholder="Nama Anda (Guest)" class="w-full bg-[#1e293b] text-white border border-slate-700 rounded-lg px-4 py-2 focus:outline-none focus:border-emerald-500" />
            </div>
            <div class="mb-4">
              <textarea v-model="commentForm.content" rows="3" placeholder="Tulis komentar atau pertanyaan Anda di sini..." class="w-full bg-[#1e293b] text-white border border-slate-700 rounded-lg px-4 py-3 focus:outline-none focus:border-emerald-500" required></textarea>
              <div v-if="commentForm.errors.content" class="text-red-400 text-sm mt-1">{{ commentForm.errors.content }}</div>
            </div>
            <div class="flex justify-end">
              <button type="submit" :disabled="commentForm.processing" class="bg-emerald-600 hover:bg-emerald-500 text-white font-bold py-2 px-6 rounded-lg transition-colors disabled:opacity-50">
                Kirim Komentar
              </button>
            </div>
          </form>

          <div class="comments-list space-y-6">
            <div v-if="research.comments && research.comments.length === 0" class="text-slate-500 text-sm italic">
              Belum ada komentar. Jadilah yang pertama!
            </div>
            <div v-for="comment in research.comments" :key="comment.id" class="comment-item">
              <div class="flex justify-between items-start mb-2">
                <div class="font-bold text-emerald-400">{{ comment.author_name }}</div>
                <div class="text-xs text-slate-500">{{ comment.date }}</div>
              </div>
              <p class="text-slate-300 text-sm whitespace-pre-wrap">{{ comment.content }}</p>
            </div>
          </div>
        </div>
      </div>

      <!-- Toast Notification -->
      <Transition name="toast">
        <div v-if="toastVisible" class="kdp-toast" role="status" aria-live="polite">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>
          {{ toastMessage }}
        </div>
      </Transition>


      <!-- Action Card Widget (Gambar 2) - HANYA TAMPIL jika Format = PDF, diletakkan di bawah Stats Bar & Komentar -->
      <div v-if="!isHtmlFormat" class="kdp-container my-6">
        <div class="action-card w-full">
          <!-- Metrics Grid -->
          <div class="ac-metrics-grid mb-5">
            <div class="ac-metric-box">
              <div class="ac-metric-lbl">Target Price</div>
              <div class="ac-metric-val">Rp {{ formattedPrice || '-' }}</div>
            </div>
            <div class="ac-metric-box text-center">
              <div class="ac-metric-lbl">Upside</div>
              <div class="ac-metric-val" :class="research.upside && research.upside.includes('-') ? 'text-red-400' : 'text-emerald-400'">{{ research.upside || '-' }}</div>
            </div>
            <div class="ac-metric-box items-end">
              <div class="ac-metric-lbl">Rekomendasi</div>
              <div class="ac-metric-badge" :class="research.recommendation === 'BUY' ? 'bg-emerald-500/10 text-emerald-400 border-emerald-500/20' : (research.recommendation === 'SELL' ? 'bg-red-500/10 text-red-400 border-red-500/20' : 'bg-amber-500/10 text-amber-400 border-amber-500/20')">{{ research.recommendation || 'BUY' }}</div>
            </div>
          </div>

          <div class="ac-info-grid mb-6">
            <div class="ac-info-item">
              <div class="ac-info-lbl">Sektor</div>
              <div class="ac-info-val text-white">{{ research.sector || 'Perbankan' }}</div>
            </div>
            <div class="ac-info-item">
              <div class="ac-info-lbl">Tipe Laporan</div>
              <div class="ac-info-val text-white">{{ research.report_type || 'Equity Research' }}</div>
            </div>
            <div class="ac-info-item">
              <div class="ac-info-lbl">Frekuensi Update</div>
              <div class="ac-info-val text-white">Premium Report</div>
            </div>
          </div>

          <!-- Posisi download konsisten; state terkunci ditutup oleh access layer -->
          <div class="ac-actions">
            <div v-if="isLocked" class="ac-download-lock">
              <button type="button" disabled class="ac-btn-download ac-btn-download--blurred" aria-hidden="true">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
                Unduh PDF Lengkap
              </button>
              <span class="ac-download-gate" aria-label="Unduhan khusus pelanggan premium">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><rect x="3" y="11" width="18" height="10" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                Khusus premium
              </span>
            </div>
            <template v-else>
              <a v-if="research.pdf_path" :href="`/katalog/${research.id}/download`" target="_blank" download class="ac-btn-download shadow-lg shadow-emerald-500/20">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
                Unduh PDF Lengkap
              </a>
              <button v-else disabled class="ac-btn-disabled">
                PDF Belum Tersedia
              </button>
            </template>
          </div>
        </div>
      </div>

      <!-- ─── MAIN CONTENT AREA ──────────────────────────────── -->
      <div class="kdp-content-area" :class="{ 'is-custom': isHtmlFormat || hasCustomHero }">
        <div class="kdp-container">

          <!-- Full HTML Content (Format HTML Interaktif / Legacy Custom HTML) -->
          <div v-if="isHtmlFormat || hasCustomHero" class="guest-lock-wrap my-6" :class="{ 'is-guest': isLocked }">

            <!-- Custom Breadcrumb for Legacy Custom Hero Pages -->
            <div v-if="hasCustomHero" class="kdp-custom-breadcrumb">
              <a href="/katalog" class="kdp-bc-link-custom">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><polyline points="15 18 9 12 15 6"/></svg>
                Katalog Riset
              </a>
            </div>

            <div ref="researchRef" class="guest-lock-content" :class="{ 'db-content': !isHtmlFormat && !hasCustomHtml }" v-html="research.content" />
            <Paywall v-if="isLocked" />
          </div>

          <!-- Standard PDF-Centric Layout -->
          <div v-else class="summary-card w-full">
            <div class="guest-lock-wrap" :class="{ 'is-guest': isLocked }">
              <div class="guest-lock-content" :class="{ 'db-content': !isHtmlFormat && !hasCustomHtml }">
                <div v-if="research.content" v-html="research.content"></div>
                <div v-else-if="research.subtitle" v-html="research.subtitle"></div>
                <div v-else class="empty-summary text-slate-400">
                  Ringkasan detail belum tersedia untuk laporan ini. Silakan unduh dokumen PDF untuk membaca analisis selengkapnya.
                </div>
              </div>
              <Paywall v-if="isLocked" />
            </div>
          </div>

        </div>
      </div>

      <!-- Sticky Bottom Action Bar (Mobile Only - Hanya untuk Format PDF) -->
      <div v-if="research.format_type === 'pdf' && !isLocked" class="kdp-sticky-bottom block md:hidden">
         <template>
            <a v-if="research.pdf_path" :href="`/katalog/${research.id}/download`" target="_blank" download class="ac-btn-download w-full shadow-lg shadow-emerald-500/20">
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
              Unduh PDF Lengkap
            </a>
            <button v-else disabled class="ac-btn-disabled w-full">
              PDF Belum Tersedia
            </button>
         </template>
      </div>

    </div>
  </AppLayout>
</template>

<style>

/* New Modern Mobile-First Hero */
.kdp-hero-modern {
  position: relative;
  width: 100%;
  min-height: 340px;
  display: flex;
  flex-direction: column;
  justify-content: flex-end;
}
@media (min-width: 900px) {
  .kdp-hero-modern {
    min-height: 480px;
    padding-bottom: 24px;
  }
}

.kdp-hero-bg {
  position: absolute;
  inset: 0;
  z-index: 0;
}
.kdp-hero-overlay {
  position: absolute;
  inset: 0;
  background: linear-gradient(180deg, rgba(9,11,10,0.1) 0%, rgba(9,11,10,0.85) 60%, #090b0a 100%);
}

.kdp-hero-content {
  position: relative;
  z-index: 10;
  padding: 0 0;
  width: 100%;
  max-width: 1200px;
  margin: 0 auto;
}

.kdp-top-nav {
  position: absolute;
  top: 0;
  left: 0;
  right: 0;
  padding: 16px 20px;
  display: flex;
  justify-content: space-between;
  align-items: center;
}
@media (min-width: 900px) {
  .kdp-top-nav {
    padding: 24px 32px;
  }
}

.kdp-icon-btn {
  display: flex;
  align-items: center;
  justify-content: center;
  width: 40px;
  height: 40px;
  border-radius: 50%;
  background: rgba(0,0,0,0.4);
  backdrop-filter: blur(8px);
  color: #fff;
  transition: all 0.2s;
  border: 1px solid rgba(255,255,255,0.1);
}
.kdp-icon-btn:hover {
  background: rgba(0,0,0,0.6);
  border-color: rgba(255,255,255,0.2);
}

.kdp-hero-info {
  padding: 80px 20px 20px;
}
@media (min-width: 900px) {
  .kdp-hero-info {
    padding: 100px 32px 0;
  }
}

.kdp-badge-premium-gold {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  background: transparent;
  border: 1px solid rgba(251, 191, 36, 0.4);
  color: #fbbf24;
  font-size: 10px;
  font-weight: 700;
  padding: 4px 10px;
  border-radius: 6px;
  letter-spacing: 0.05em;
}

.kdp-company-row {
  display: flex;
  align-items: center;
  gap: 8px;
  margin-bottom: 8px;
}
.kdp-ticker {
  font-size: 16px;
  font-weight: 700;
  color: #fff;
  letter-spacing: 0.05em;
}
.kdp-company-name {
  font-size: 14px;
  color: #94a3b8;
}

.kdp-h1-modern {
  font-size: 26px;
  font-weight: 700;
  color: #fff;
  line-height: 1.3;
  margin-bottom: 12px;
}
@media (min-width: 900px) {
  .kdp-h1-modern {
    font-size: 40px;
    max-width: 800px;
  }
}

.kdp-meta-modern {
  display: flex;
  align-items: center;
  gap: 8px;
  font-size: 12px;
  color: #94a3b8;
  margin-bottom: 24px;
}
.kdp-meta-modern .dot {
  font-size: 10px;
}

.kdp-author-row {
  display: flex;
  align-items: center;
  gap: 12px;
}
.kdp-author-avatar {
  width: 44px;
  height: 44px;
  border-radius: 50%;
  background: #1e293b;
  overflow: hidden;
  display: flex;
  align-items: center;
  justify-content: center;
  color: #64748b;
  border: 1px solid rgba(255,255,255,0.1);
}
.kdp-author-avatar img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}
.kdp-author-name {
  font-size: 14px;
  font-weight: 700;
  color: #fff;
}
.kdp-author-badge {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  font-size: 10px;
  font-weight: 600;
  color: #10B981;
  background: rgba(16,185,129,0.1);
  padding: 2px 6px;
  border-radius: 4px;
}
.kdp-author-role {
  font-size: 12px;
  color: #64748b;
  margin-top: 2px;
}

/* Stats Bar */
.kdp-stats-bar-wrapper {
  border-bottom: 1px solid rgba(255,255,255,0.05);
}
.kdp-stats-bar {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 16px 0;
}
.kdp-stat-item {
  flex: 1;
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 6px;
  color: #64748b;
  font-size: 12px;
}
.kdp-stat-item svg {
  color: #94a3b8;
}
.kdp-stat-item strong {
  color: #fff;
  font-size: 13px;
}
.kdp-stat-sep {
  width: 1px;
  height: 32px;
  background: rgba(255,255,255,0.08);
}


/* New Layout CSS */
.kdp-split-layout {
  display: grid;
  grid-template-columns: 1fr 340px;
  gap: 32px;
}
@media (max-width: 900px) {
  .kdp-split-layout {
    grid-template-columns: 1fr;
  }
}

.kdp-summary-col {
  min-width: 0;
}

/* Custom Breadcrumb for Legacy HTML */
.kdp-custom-breadcrumb {
  max-width: 1120px;
  margin: 0 auto;
  padding: 24px 28px 0;
}
.kdp-bc-link-custom {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  color: #10b981; /* emerald-500 */
  font-size: 14px;
  font-weight: 600;
  text-decoration: none;
  transition: all 0.2s ease;
}
.kdp-bc-link-custom:hover {
  color: #059669; /* emerald-600 */
  transform: translateX(-2px);
}

.summary-card {
  padding: 0;
}
@media (min-width: 900px) {
  .summary-card {
    background: #111413;
    border: 1px solid rgba(255, 255, 255, 0.05);
    border-radius: 16px;
    padding: 32px;
    box-shadow: 0 10px 30px rgba(0, 0, 0, 0.2);
  }
}

.summary-title {
  font-size: 18px;
  font-weight: 700;
  color: #fff;
  margin-bottom: 16px;
}
@media (min-width: 900px) {
  .summary-title {
    font-size: 20px;
    margin-bottom: 24px;
    padding-bottom: 16px;
    border-bottom: 1px solid rgba(255, 255, 255, 0.05);
  }
}

/* Action Card / Metrics Box */
.action-card, .action-card-mobile {
  background: #111413;
  border: 1px solid rgba(255, 255, 255, 0.05);
  border-radius: 16px;
  padding: 20px;
  box-shadow: 0 10px 30px rgba(0, 0, 0, 0.2);
}

.ac-metrics-grid {
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  gap: 12px;
}
.ac-metric-box {
  display: flex;
  flex-direction: column;
  gap: 8px;
}
.ac-metric-lbl {
  font-size: 10.5px;
  color: #64748b;
  font-weight: 500;
}
.ac-metric-val {
  font-size: 13.5px;
  font-weight: 700;
  color: #fff;
}
.ac-metric-badge {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  padding: 4px 6px;
  border-radius: 4px;
  font-size: 10px;
  font-weight: 700;
  border: 1px solid transparent;
  width: max-content;
}

.ac-info-grid {
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  gap: 12px;
  border-top: 1px solid rgba(255,255,255,0.05);
  padding-top: 16px;
}
.ac-info-item {
  display: flex;
  flex-direction: column;
  gap: 6px;
}
.ac-info-lbl {
  font-size: 10px;
  color: #64748b;
}
.ac-info-val {
  font-size: 11px;
  color: #fff;
  font-weight: 500;
}

.ac-btn-download {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  width: 100%;
  background: #10B981;
  color: #fff;
  padding: 14px 20px;
  border-radius: 8px;
  font-weight: 700;
  font-size: 14px;
  transition: all 0.2s;
  text-decoration: none;
}
.ac-btn-download:hover {
  background: #059669;
  transform: translateY(-2px);
}

.ac-download-lock {
  position: relative;
  width: 100%;
  min-height: 50px;
  overflow: hidden;
  border-radius: 8px;
  background: #0d1512;
}
.ac-btn-download--blurred {
  filter: blur(3px);
  opacity: 0.34;
  pointer-events: none;
  transform: scale(1.015);
}
.ac-download-gate {
  position: absolute;
  inset: 0;
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 7px;
  color: #ecfdf5;
  background: rgba(9, 18, 14, 0.64);
  border: 1px solid rgba(52, 211, 153, 0.26);
  border-radius: 8px;
  font-size: 13px;
  font-weight: 700;
  text-decoration: none;
  backdrop-filter: blur(3px);
  transition: background-color 0.2s ease, border-color 0.2s ease, transform 0.2s ease;
}

.ac-btn-disabled {
  display: flex;
  align-items: center;
  justify-content: center;
  width: 100%;
  background: #1e293b;
  color: #64748b;
  padding: 14px 20px;
  border-radius: 8px;
  font-weight: 600;
  font-size: 14px;
  cursor: not-allowed;
  border: 1px dashed rgba(255, 255, 255, 0.1);
}

/* Guest lock positioning and styles */
.guest-lock-wrap {
  position: relative;
  min-height: 200px;
}

.guest-lock-content {
  filter: none;
  pointer-events: auto;
  user-select: auto;
  color: #cbd5e1;
  line-height: 1.7;
}

/* When article is locked */
.guest-lock-wrap.is-guest .guest-lock-content {
  filter: blur(8px);
  pointer-events: none;
  user-select: none;
  max-height: 400px;
  overflow: hidden;
  -webkit-mask-image: linear-gradient(180deg, #000 0%, #000 50%, transparent 100%);
  mask-image: linear-gradient(180deg, #000 0%, #000 50%, transparent 100%);
}

/* ── Page wrapper ── */
.kdp-page {
  background-color: var(--bg, #090b0a);
  color: var(--t, #cbd5e1);
  min-height: calc(100vh - 52px);
  position: relative;
  overflow: hidden;
  font-family: 'Roboto', sans-serif;
}

.kdp-glow {
  position: absolute;
  border-radius: 50%;
  filter: blur(140px);
  pointer-events: none;
  z-index: 0;
  opacity: 0.12;
}
.kdp-glow-tr { top: -10%; right: -5%; width: 500px; height: 500px; background: radial-gradient(circle, #10B981 0%, transparent 70%); }
.kdp-glow-bl { bottom: 5%; left: -10%; width: 600px; height: 600px; background: radial-gradient(circle, rgba(16, 185, 129, 0.8) 0%, transparent 70%); }

/* ── Shared container ── */
.kdp-container {
  max-width: 1200px;
  margin: 0 auto;
  padding: 0 12px;
  position: relative;
  z-index: 2;
}
@media (min-width: 900px) {
  .kdp-container {
    padding: 0 32px;
  }
}

/* Sticky Bottom for Mobile */
.kdp-sticky-bottom {
  position: fixed;
  bottom: 0;
  left: 0;
  right: 0;
  padding: 16px 20px;
  background: rgba(9, 11, 10, 0.9);
  backdrop-filter: blur(10px);
  border-top: 1px solid rgba(255,255,255,0.05);
  z-index: 50;
}

/* ── Content area ── */
.kdp-content-area {
  padding: 24px 0 100px;
  position: relative;
  z-index: 2;
}
@media (min-width: 900px) {
  .kdp-content-area {
    padding: 48px 0 80px;
  }
}

/* Content - Typography Improvements for all content including custom HTML */
.guest-lock-content,
.db-content {
  font-size: 15px !important;
  line-height: 1.65 !important;
  color: #cbd5e1 !important;
  text-align: justify;
}

/* Remove huge gaps caused by empty paragraphs */
.guest-lock-content p:empty,
.db-content p:empty,
.guest-lock-content p:has(br:only-child),
.db-content p:has(br:only-child) {
  display: none !important;
}

/* Comments Section */
.comments-card {
  background: #111413;
  border: 1px solid rgba(255, 255, 255, 0.05);
  border-radius: 16px;
  padding: 20px;
  box-shadow: 0 10px 30px rgba(0, 0, 0, 0.2);
}
@media (min-width: 900px) {
  .comments-card {
    padding: 32px;
  }
}
.comments-title {
  font-size: 18px;
  font-weight: 700;
  color: #fff;
  margin-bottom: 20px;
  padding-bottom: 16px;
  border-bottom: 1px solid rgba(255, 255, 255, 0.05);
}
.comment-item {
  padding: 16px;
  background: rgba(255,255,255,0.02);
  border: 1px solid rgba(255,255,255,0.05);
  border-radius: 12px;
}

.guest-lock-content p,
.db-content p {
  margin: 0 0 1rem !important;
  font-size: 15px !important;
  line-height: 1.65 !important;
}

/* Fix huge spaces from consecutive <br> tags */
.db-content br + br {
  display: none !important;
}

/* Styling for lists */
.db-content ul, .guest-lock-content ul {
  list-style-type: disc;
  padding-left: 1.5rem;
  margin-bottom: 1.25rem !important;
  color: #cbd5e1;
}
.db-content li, .guest-lock-content li {
  margin-bottom: 0.5rem;
  font-size: 15px !important;
  line-height: 1.65 !important;
}

/* Highlight strong text */
.db-content strong,
.db-content b,
.guest-lock-content strong,
.guest-lock-content b {
  color: #fff;
  font-weight: 600;
}

/* Bookmark active state — top nav button */
.kdp-icon-btn--active {
  background: rgba(16, 185, 129, 0.15) !important;
  border-color: rgba(16, 185, 129, 0.4) !important;
  color: #10B981 !important;
}

/* Button in stats bar */
.kdp-stat-btn {
  background: none;
  border: none;
  cursor: pointer;
  padding: 0;
  transition: color 0.2s, transform 0.15s;
}
.kdp-stat-btn:hover {
  color: #10B981;
  transform: scale(1.05);
}
.kdp-stat-btn.is-active {
  color: #10B981;
}
.kdp-stat-btn.is-active svg {
  color: #10B981;
}
.kdp-stat-btn:disabled {
  opacity: 0.6;
  cursor: not-allowed;
}

/* Toast Notification */
.kdp-toast {
  position: fixed;
  bottom: 96px;
  left: 50%;
  transform: translateX(-50%);
  background: rgba(16, 185, 129, 0.15);
  backdrop-filter: blur(12px);
  border: 1px solid rgba(16, 185, 129, 0.3);
  color: #10B981;
  font-size: 13px;
  font-weight: 600;
  padding: 10px 20px;
  border-radius: 999px;
  display: flex;
  align-items: center;
  gap: 8px;
  z-index: 200;
  white-space: nowrap;
  pointer-events: none;
}
@media (min-width: 900px) {
  .kdp-toast {
    bottom: 32px;
  }
}

/* Toast Transition */
.toast-enter-active,
.toast-leave-active {
  transition: opacity 0.25s ease, transform 0.25s ease;
}
.toast-enter-from,
.toast-leave-to {
  opacity: 0;
  transform: translateX(-50%) translateY(10px);
}

/* Responsive Scrollable Table Container for Readers */
.table-responsive-wrapper,
.art-table-wrap,
.ss-tblwrap,
.bf-tblwrap,
[class*="-tblwrap"] {
  width: 100% !important;
  max-width: 100% !important;
  overflow-x: auto !important;
  -webkit-overflow-scrolling: touch !important;
  margin: 1.5rem 0 !important;
  display: block !important;
  border-radius: 8px;
  border: 1px solid rgba(255, 255, 255, 0.08);
}

.katalog-detail-page table,
.summary-card table,
.guest-lock-content table,
.db-content table {
  width: 100% !important;
  min-width: 550px !important;
  border-collapse: collapse !important;
  margin: 0 !important;
  background-color: #090b0a !important;
  border-radius: 0.75rem !important;
  border: 1px solid rgba(16, 185, 129, 0.3) !important;
  box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.4) !important;
  display: table !important;
}

.katalog-detail-page tr,
.summary-card tr,
.guest-lock-content tr,
.db-content tr {
  display: table-row !important;
}

.katalog-detail-page th,
.summary-card th,
.guest-lock-content th,
.db-content th {
  display: table-cell !important;
  background-color: rgba(6, 78, 59, 0.85) !important;
  color: #6ee7b7 !important;
  font-weight: 700 !important;
  padding: 12px 16px !important;
  border: 1px solid rgba(16, 185, 129, 0.3) !important;
  text-align: left !important;
  min-width: 120px !important;
  white-space: nowrap !important;
}

.katalog-detail-page td,
.summary-card td,
.guest-lock-content td,
.db-content td {
  display: table-cell !important;
  padding: 12px 16px !important;
  border: 1px solid rgba(16, 185, 129, 0.2) !important;
  color: #e2e8f0 !important;
  background-color: #0d110f !important;
  min-width: 120px !important;
}

.katalog-detail-page tr:nth-child(even) td,
.summary-card tr:nth-child(even) td,
.guest-lock-content tr:nth-child(even) td,
.db-content tr:nth-child(even) td {
  background-color: #121614 !important;
}

</style>
