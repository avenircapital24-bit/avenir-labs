<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue';
import axios from 'axios';

const currentSymbol = ref('');
const activeFilter = ref('all'); // 'all' | 'research' | 'article'
const isLoading = ref(false);
const errorMessage = ref('');
const isViewActive = ref(false);

const researches = ref([]);
const articles = ref([]);

// Cache per ticker agar perpindahan tab tetap instan
const contentCache = new Map();

let emitenSwitchedHandler = null;
let emitenSwitchingHandler = null;
let tabSwitchedHandler = null;

function normalizeSymbol(raw) {
  if (!raw || typeof raw !== 'string') return '';
  return raw.toUpperCase().trim().replace(/\.JK$/i, '');
}

function detectInitialSymbol() {
  if (typeof window === 'undefined') return '';
  const sel = document.getElementById('emSel') || document.getElementById('emSelMobile');
  if (sel && sel.value) return normalizeSymbol(sel.value);
  if (window.__INITIAL_SYMBOL__) return normalizeSymbol(window.__INITIAL_SYMBOL__);
  return '';
}

async function fetchTickerContent(symbol, force = false) {
  const clean = normalizeSymbol(symbol);
  if (!clean) return;

  currentSymbol.value = clean;
  errorMessage.value = '';

  if (!force && contentCache.has(clean)) {
    const cached = contentCache.get(clean);
    researches.value = cached.researches || [];
    articles.value = cached.articles || [];
    return;
  }

  isLoading.value = true;
  try {
    const res = await axios.get(`/api/terminal/content/${encodeURIComponent(clean)}`);
    if (normalizeSymbol(currentSymbol.value) !== clean) return;

    const data = res.data || {};
    const nextResearches = Array.isArray(data.researches) ? data.researches : [];
    const nextArticles = Array.isArray(data.articles) ? data.articles : [];

    contentCache.set(clean, {
      researches: nextResearches,
      articles: nextArticles,
    });

    researches.value = nextResearches;
    articles.value = nextArticles;
  } catch (err) {
    if (normalizeSymbol(currentSymbol.value) !== clean) return;
    errorMessage.value = 'Gagal memuat riset & artikel untuk emiten ini.';
  } finally {
    if (normalizeSymbol(currentSymbol.value) === clean) {
      isLoading.value = false;
    }
  }
}

const combinedItems = computed(() => {
  if (activeFilter.value === 'research') return researches.value;
  if (activeFilter.value === 'article') return articles.value;
  return [...researches.value, ...articles.value].sort((a, b) => (b.sort_ts || 0) - (a.sort_ts || 0));
});

const counts = computed(() => ({
  all: researches.value.length + articles.value.length,
  research: researches.value.length,
  article: articles.value.length,
}));

function formatTargetPrice(val) {
  if (val === null || val === undefined || val === '') return '';
  const num = Number(String(val).replace(/[^\d.-]/g, ''));
  if (!Number.isFinite(num) || num <= 0) return String(val);
  return `Rp ${num.toLocaleString('id-ID')}`;
}

onMounted(() => {
  const initSym = detectInitialSymbol();
  if (initSym) {
    currentSymbol.value = initSym;
  }

  emitenSwitchingHandler = (e) => {
    const code = normalizeSymbol(e?.detail?.code);
    if (!code) return;
    currentSymbol.value = code;
    activeFilter.value = 'all';
    if (isViewActive.value) {
      fetchTickerContent(code);
    }
  };

  emitenSwitchedHandler = (e) => {
    const code = normalizeSymbol(e?.detail?.code);
    if (!code) return;
    currentSymbol.value = code;
    if (isViewActive.value) {
      fetchTickerContent(code);
    }
  };

  tabSwitchedHandler = (e) => {
    const view = e?.detail?.view;
    isViewActive.value = view === 'content';
    if (view === 'content') {
      const sym = currentSymbol.value || detectInitialSymbol();
      if (sym) {
        fetchTickerContent(sym);
      }
    }
  };

  window.addEventListener('emiten-switching', emitenSwitchingHandler);
  window.addEventListener('emiten-switched', emitenSwitchedHandler);
  window.addEventListener('terminal-tab-switched', tabSwitchedHandler);
});

onUnmounted(() => {
  if (emitenSwitchingHandler) window.removeEventListener('emiten-switching', emitenSwitchingHandler);
  if (emitenSwitchedHandler) window.removeEventListener('emiten-switched', emitenSwitchedHandler);
  if (tabSwitchedHandler) window.removeEventListener('terminal-tab-switched', tabSwitchedHandler);
});
</script>

<template>
  <div class="view" id="v-content">
    <div class="terminal-content-tab w-full space-y-5" style="grid-column: 1 / -1;">
      <!-- Header & Filter Bar -->
      <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-4 border-b border-[var(--border-soft,rgba(255,255,255,0.08))]">
        <div>
          <div class="flex items-center gap-2.5">
            <h2 class="text-base sm:text-lg font-extrabold tracking-tight text-[var(--text)]">
              Riset &amp; Artikel Emiten
            </h2>
            <span
              v-if="currentSymbol"
              class="px-2 py-0.5 text-[11px] font-mono font-bold bg-emerald-500/15 text-emerald-500 dark:text-emerald-300 border border-emerald-500/30 rounded"
            >
              {{ currentSymbol }}
            </span>
          </div>
          <p class="text-xs text-[var(--muted)] mt-1">
            Laporan riset dan artikel yang terhubung langsung ke emiten yang sedang dibuka.
          </p>
        </div>

        <!-- Filter Pills -->
        <div class="flex flex-wrap items-center gap-1.5 shrink-0">
          <button
            type="button"
            @click="activeFilter = 'all'"
            class="px-3 py-1.5 text-xs font-bold border rounded transition-colors cursor-pointer"
            :class="activeFilter === 'all'
              ? 'bg-emerald-500/15 text-emerald-500 dark:text-emerald-300 border-emerald-500/40'
              : 'bg-transparent text-[var(--muted)] border-[var(--border-soft,rgba(255,255,255,0.1))] hover:text-[var(--text)]'"
          >
            Semua ({{ counts.all }})
          </button>
          <button
            type="button"
            @click="activeFilter = 'research'"
            class="px-3 py-1.5 text-xs font-bold border rounded transition-colors cursor-pointer"
            :class="activeFilter === 'research'
              ? 'bg-emerald-500/15 text-emerald-500 dark:text-emerald-300 border-emerald-500/40'
              : 'bg-transparent text-[var(--muted)] border-[var(--border-soft,rgba(255,255,255,0.1))] hover:text-[var(--text)]'"
          >
            Laporan Riset ({{ counts.research }})
          </button>
          <button
            type="button"
            @click="activeFilter = 'article'"
            class="px-3 py-1.5 text-xs font-bold border rounded transition-colors cursor-pointer"
            :class="activeFilter === 'article'
              ? 'bg-emerald-500/15 text-emerald-500 dark:text-emerald-300 border-emerald-500/40'
              : 'bg-transparent text-[var(--muted)] border-[var(--border-soft,rgba(255,255,255,0.1))] hover:text-[var(--text)]'"
          >
            Artikel ({{ counts.article }})
          </button>
        </div>
      </div>

      <!-- Loading State -->
      <div v-if="isLoading" class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
        <div
          v-for="n in 3"
          :key="n"
          class="p-4 border border-[var(--border-soft,rgba(255,255,255,0.08))] bg-[var(--bg)] rounded-lg animate-pulse space-y-3"
        >
          <div class="h-36 w-full bg-slate-500/15 rounded"></div>
          <div class="h-3 w-24 bg-slate-500/20 rounded"></div>
          <div class="h-5 w-4/5 bg-slate-500/20 rounded"></div>
          <div class="h-3 w-full bg-slate-500/15 rounded"></div>
        </div>
      </div>

      <!-- Error State -->
      <div
        v-else-if="errorMessage"
        class="p-5 border border-red-500/30 bg-red-500/10 flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs text-red-400"
      >
        <span>{{ errorMessage }}</span>
        <button
          type="button"
          @click="fetchTickerContent(currentSymbol, true)"
          class="px-3 py-1.5 bg-red-500/20 hover:bg-red-500/30 border border-red-500/40 font-bold text-red-200 cursor-pointer self-start sm:self-auto"
        >
          Muat Ulang
        </button>
      </div>

      <!-- Empty State -->
      <div
        v-else-if="combinedItems.length === 0"
        class="p-8 sm:p-10 border border-[var(--border-soft,rgba(255,255,255,0.08))] bg-[var(--bg)] rounded-lg text-center space-y-2"
      >
        <div class="text-sm font-bold text-[var(--text)]">
          {{ activeFilter === 'research' ? 'Belum ada laporan riset untuk emiten ini.' : activeFilter === 'article' ? 'Belum ada artikel untuk emiten ini.' : 'Belum ada riset atau artikel untuk emiten ini.' }}
        </div>
        <p class="text-xs text-[var(--muted)] max-w-md mx-auto">
          Tab ini hanya menampilkan laporan riset dan artikel yang ditautkan ke kode emiten {{ currentSymbol || 'terpilih' }}.
        </p>
      </div>

      <!-- Content Cards -->
      <div v-else class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
        <a
          v-for="item in combinedItems"
          :key="`${item.type}-${item.id}`"
          :href="item.url"
          target="_blank"
          rel="noopener noreferrer"
          class="group flex flex-col justify-between border border-[var(--border-soft,rgba(255,255,255,0.08))] bg-[var(--bg)] hover:border-emerald-500/50 rounded-lg transition-all overflow-hidden shadow-sm"
        >
          <div class="flex-1 flex flex-col">
            <!-- Cover or Subtle Branded Banner -->
            <div class="w-full h-40 overflow-hidden border-b border-[var(--border-soft,rgba(255,255,255,0.08))] bg-gradient-to-br from-emerald-950/70 via-[#0d1813] to-[#0a110e] relative">
              <img
                v-if="item.image"
                :src="item.image"
                :alt="item.title"
                loading="lazy"
                class="w-full h-full object-cover group-hover:scale-[1.03] transition-transform duration-300"
              />
              <div v-else class="w-full h-full flex flex-col items-center justify-center gap-1.5 px-4 text-center">
                <span class="px-2.5 py-0.5 text-[11px] font-mono font-bold tracking-wider text-emerald-300 bg-emerald-500/15 border border-emerald-500/30 rounded">
                  {{ currentSymbol || 'AVENIR' }}
                </span>
                <span class="text-[11px] font-semibold text-slate-400">
                  {{ item.type === 'research' ? 'Laporan Riset Emiten' : 'Artikel Analisis' }}
                </span>
              </div>
            </div>

            <div class="p-4 space-y-2.5 flex-1">
              <!-- Badges -->
              <div class="flex flex-wrap items-center gap-1.5">
                <span
                  class="px-2 py-0.5 text-[10px] font-extrabold uppercase tracking-wider border rounded"
                  :class="item.type === 'research'
                    ? 'bg-emerald-500/15 text-emerald-500 dark:text-emerald-300 border-emerald-500/30'
                    : 'bg-sky-500/15 text-sky-500 dark:text-sky-300 border-sky-500/30'"
                >
                  {{ item.type === 'research' ? 'Riset' : 'Artikel' }}
                </span>

                <span
                  v-if="item.category"
                  class="px-2 py-0.5 text-[10px] font-semibold text-[var(--muted)] border border-[var(--border-soft,rgba(255,255,255,0.1))] rounded"
                >
                  {{ item.category }}
                </span>

                <span
                  v-if="item.recommendation"
                  class="px-2 py-0.5 text-[10px] font-bold bg-amber-500/15 text-amber-500 dark:text-amber-300 border border-amber-500/30 uppercase rounded"
                >
                  {{ item.recommendation }}
                </span>

                <span
                  v-if="item.is_premium"
                  class="px-2 py-0.5 text-[10px] font-bold bg-emerald-600/20 text-emerald-400 border border-emerald-500/30 rounded"
                >
                  Premium
                </span>
              </div>

              <!-- Title -->
              <h3 class="text-sm font-bold text-[var(--text)] group-hover:text-emerald-400 transition-colors leading-snug line-clamp-2">
                {{ item.title }}
              </h3>

              <!-- Subtitle / Excerpt -->
              <p v-if="item.subtitle" class="text-xs text-[var(--muted)] leading-relaxed line-clamp-3">
                {{ item.subtitle }}
              </p>

              <!-- Target Price / Upside if Research -->
              <div
                v-if="item.type === 'research' && (item.target_price || item.upside)"
                class="flex flex-wrap items-center gap-3 pt-1 text-[11px] font-mono text-[var(--text)]"
              >
                <span v-if="item.target_price">
                  TP: <strong class="text-emerald-400">{{ formatTargetPrice(item.target_price) }}</strong>
                </span>
                <span v-if="item.upside">
                  Upside: <strong class="text-emerald-400">{{ item.upside }}</strong>
                </span>
              </div>
            </div>
          </div>

          <!-- Footer Meta & CTA -->
          <div class="px-4 py-3 border-t border-[var(--border-soft,rgba(255,255,255,0.08))] flex items-center justify-between gap-2 text-[11px] text-[var(--muted)]">
            <span class="truncate">
              {{ item.author }}<template v-if="item.date_label"> · {{ item.date_label }}</template>
            </span>
            <span class="font-bold text-emerald-400 group-hover:translate-x-0.5 transition-transform shrink-0">
              Buka &rarr;
            </span>
          </div>
        </a>
      </div>
    </div>
  </div>
</template>
