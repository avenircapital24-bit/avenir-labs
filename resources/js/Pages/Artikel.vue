<script setup>
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { ref, computed } from 'vue';
import LazyImage from '@/Components/LazyImage.vue';
import NewNavbar from '@/Components/NewNavbar.vue';
import NewMarketStrip from '@/Components/NewMarketStrip.vue';
import NewFooter from '@/Components/NewFooter.vue';



const props = defineProps({
    articles: Array,
    editorPicks: Array,
    trendingArticles: Array,
    populerTopics: Array,
});

const page = usePage();
const user = computed(() => page.props.auth?.user);
const menuOpen = ref(false);
const openAuth = (tab = 'login') => {
    menuOpen.value = false;
    router.visit(tab === 'register' ? '/register' : '/login');
};

const categories = computed(() => {
    let result = ['Semua'];
    if (props.articles && props.articles.length > 0) {
        const badges = props.articles
            .map(a => a.badge)
            .filter(badge => badge && badge.trim() !== '');
        const uniqueBadges = [...new Set(badges)].sort();
        result = [...result, ...uniqueBadges];
    }
    return result;
});
const selectedCategory = ref('Semua');
const searchQuery = ref('');
const sortOrder = ref('Terbaru');
const displayCount = ref(5);

const filteredArticles = computed(() => {
    let result = props.articles || [];

    if (selectedCategory.value !== 'Semua') {
        result = result.filter(a => a.badge && a.badge.toLowerCase() === selectedCategory.value.toLowerCase());
    }

    if (searchQuery.value) {
        const q = searchQuery.value.toLowerCase();
        result = result.filter(a => (a.title && a.title.toLowerCase().includes(q)) || (a.excerpt && a.excerpt.toLowerCase().includes(q)));
    }

    // Sort logic
    if (sortOrder.value === 'Terbaru') {
        result = result.sort((a, b) => new Date(b.created_at || 0) - new Date(a.created_at || 0));
    } else {
        result = result.sort((a, b) => new Date(a.created_at || 0) - new Date(b.created_at || 0));
    }

    return result;
});

const featuredArticle = computed(() => filteredArticles.value[0]);
const recentArticles = computed(() => filteredArticles.value.slice(1, displayCount.value));

const loadMore = () => {
    displayCount.value += 4;
};

const newsletterEmail = ref('');
const subscribeNewsletter = () => {
    newsletterEmail.value = '';
    alert('Terima kasih telah berlangganan!');
};

// Mock function for read_time if not provided
const getReadTime = (article) => article.read_time || Math.floor(Math.random() * 5 + 5);
</script>

<template>
  <Head>
    <title>Artikel & Insight | Avenir Research</title>
    <meta name="description" content="Kumpulan artikel, edukasi investasi, dan analisis mendalam dari tim riset Avenir untuk membantu Anda memahami dinamika pasar modal Indonesia." />
    <meta name="robots" content="index, follow" />
    <link rel="canonical" href="https://researchavenir.com/artikel" />

    <meta property="og:title" content="Artikel & Insight | Avenir Research" />
    <meta property="og:description" content="Kumpulan artikel, edukasi investasi, dan analisis mendalam pasar modal." />
    <meta property="og:type" content="website" />
    <meta property="og:url" content="https://researchavenir.com/artikel" />
    <meta property="og:image" content="https://researchavenir.com/favicon.png" />

    <meta name="twitter:card" content="summary_large_image" />
    <meta name="twitter:title" content="Artikel & Insight | Avenir Research" />
    <meta name="twitter:description" content="Kumpulan artikel, edukasi investasi, dan analisis mendalam pasar modal." />
  </Head>

  <div class="artikel-page">
    <NewNavbar :user="user" active="articles" @auth-request="openAuth" />
    <NewMarketStrip />

    <main class="artikel-dashboard">
      <!-- Glow Backdrops -->
      <div class="radial-glow glow-top-left"></div>
      <div class="radial-glow glow-bottom-right"></div>

      <div class="dashboard-container">
        <header class="article-hero">
          <p class="eyebrow">JURNAL AVENIR</p>
          <div>
            <h1>Gagasan untuk membaca pasar lebih jernih.</h1>
            <p>Analisis, edukasi investasi, dan perspektif yang memberi konteks di balik pergerakan pasar.</p>
          </div>
        </header>


        <nav class="categories-row" aria-label="Filter kategori artikel">
          <button
            v-for="cat in categories"
            :key="cat"
            :class="['category-pill', selectedCategory === cat ? 'active' : '']"
            :aria-pressed="selectedCategory === cat"
            @click="selectedCategory = cat"
          >
            {{ cat }}
          </button>
        </nav>

        <div class="main-layout">
          <!-- ==================== LEFT COLUMN ==================== -->
          <div class="main-column">

            <!-- Featured Article -->
            <div v-if="featuredArticle" class="featured-article">
              <Link :href="'/artikel/' + featuredArticle.slug" class="featured-inner">
                <div class="featured-image">
                  <LazyImage v-if="featuredArticle.cover_image" :src="featuredArticle.cover_image" :alt="featuredArticle.title" class="w-full h-full" />
                  <div v-else class="placeholder-img"></div>
                  <div class="badge-cat" v-if="featuredArticle.badge">{{ featuredArticle.badge.toUpperCase() }}</div>
                </div>
                <div class="featured-content">
                  <div class="featured-label">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>
                    Artikel Unggulan
                  </div>
                  <h2 class="featured-title">{{ featuredArticle.title }}</h2>
                  <p class="featured-excerpt">{{ featuredArticle.excerpt }}</p>

                  <div class="author-meta">
                    <div class="author-avatar rounded-full overflow-hidden flex items-center justify-center bg-slate-800">
                      <img v-if="featuredArticle.author?.profile_photo_url" :src="featuredArticle.author.profile_photo_url" loading="lazy" alt="Author" class="w-full h-full object-cover" />
                      <img v-else :src="'https://ui-avatars.com/api/?name=' + encodeURIComponent(featuredArticle.author?.name || 'Tim Avenir') + '&background=10B981&color=fff'" loading="lazy" alt="Author" />
                    </div>
                    <div class="author-info">
                      <div class="author-name">{{ featuredArticle.author?.name || 'Tim Avenir' }}</div>
                      <div class="author-role">Tim Riset Avenir</div>
                    </div>
                  </div>

                  <div class="article-meta-bottom">
                    <span>
                      <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                      {{ getReadTime(featuredArticle) }} min read
                    </span>
                    <span>
                      <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                      {{ featuredArticle.published_at || 'Baru Saja' }}
                    </span>
                    <div class="flex items-center gap-4 ml-auto">
                      <span class="flex items-center gap-1.5 hover:text-rose-400 transition-colors">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/></svg>
                        {{ featuredArticle.likes_count || 0 }}
                      </span>
                      <span class="flex items-center gap-1.5 hover:text-blue-400 transition-colors">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/></svg>
                        {{ featuredArticle.comments_count || 0 }}
                      </span>
                      <span class="flex items-center gap-1.5 hover:text-emerald-400 transition-colors">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><line x1="8.59" y1="13.51" x2="15.42" y2="17.49"/><line x1="15.41" y1="6.51" x2="8.59" y2="10.49"/></svg>
                        {{ featuredArticle.shares_count || 0 }}
                      </span>
                    </div>
                  </div>
                </div>
              </Link>
            </div>

            <!-- Artikel Terbaru Section -->
            <div class="section-header">
              <h2>Artikel Terbaru</h2>
              <div class="sort-group">
                <label>Urutkan:</label>
                <select v-model="sortOrder">
                  <option value="Terbaru">Terbaru</option>
                  <option value="Terlama">Terlama</option>
                </select>
              </div>
            </div>

            <div class="recent-grid">
              <Link
                v-for="article in recentArticles"
                :key="article.id"
                :href="'/artikel/' + article.slug"
                class="recent-card"
              >
                <div class="recent-image">
                  <LazyImage v-if="article.cover_image" :src="article.cover_image" :alt="article.title" class="w-full h-full" />
                  <div v-else class="placeholder-img"></div>
                  <div class="badge-cat" v-if="article.badge">{{ article.badge.toUpperCase() }}</div>
                </div>
                <div class="recent-content">
                  <h3 class="recent-title">{{ article.title }}</h3>
                  <p class="recent-excerpt">{{ article.excerpt }}</p>

                  <div class="author-meta-small">
                    <div class="w-[28px] h-[28px] rounded-full overflow-hidden flex items-center justify-center bg-slate-800 shrink-0">
                      <img v-if="article.author?.profile_photo_url" :src="article.author.profile_photo_url" loading="lazy" alt="Author" class="w-full h-full object-cover" />
                      <img v-else :src="'https://ui-avatars.com/api/?name=' + encodeURIComponent(article.author?.name || 'Tim Avenir') + '&background=10B981&color=fff'" loading="lazy" alt="Author" class="w-full h-full" />
                    </div>
                    <div>
                      <div class="author-name">{{ article.author?.name || 'Tim Avenir' }}</div>
                      <div class="author-role">Analis Avenir</div>
                    </div>
                  </div>

                  <div class="article-meta-bottom small mt-auto">
                    <span>
                      <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                      {{ getReadTime(article) }} min read
                    </span>
                    <span>
                      <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                      {{ article.published_at || 'Baru Saja' }}
                    </span>
                    <div class="flex items-center gap-3 ml-auto">
                      <span class="flex items-center gap-1 hover:text-rose-400 transition-colors">
                        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/></svg>
                        {{ article.likes_count || 0 }}
                      </span>
                      <span class="flex items-center gap-1 hover:text-blue-400 transition-colors">
                        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/></svg>
                        {{ article.comments_count || 0 }}
                      </span>
                      <span class="flex items-center gap-1 hover:text-emerald-400 transition-colors">
                        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><line x1="8.59" y1="13.51" x2="15.42" y2="17.49"/><line x1="15.41" y1="6.51" x2="8.59" y2="10.49"/></svg>
                        {{ article.shares_count || 0 }}
                      </span>
                    </div>
                  </div>
                </div>
              </Link>
            </div>

            <div v-if="filteredArticles.length > displayCount" class="flex justify-center mt-6">
              <button class="load-more-btn" @click="loadMore">
                Muat lebih banyak artikel
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"/></svg>
              </button>
            </div>

            <!-- Pilihan Editor -->
            <div class="editor-picks-wrapper">
              <div class="editor-picks-header">
                <div class="crown-icon">
                  <svg width="24" height="24" viewBox="0 0 24 24" fill="#fbbf24" stroke="#fbbf24" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 4l3 12h14l3-12-6 7-4-7-4 7-6-7zm3 16h14"/></svg>
                </div>
                <div>
                  <h2>Pilihan Editor</h2>
                  <p>Artikel pilihan editor yang wajib Anda baca minggu ini.</p>
                </div>
              </div>
              <div class="editor-picks-grid">
                <Link
                  v-for="article in editorPicks"
                  :key="'editor-' + article.id"
                  :href="'/artikel/' + article.slug"
                  class="editor-pick-card"
                >
                  <div class="editor-pick-image">
                    <img v-if="article.cover_image" :src="article.cover_image" loading="lazy" :alt="article.title" />
                    <div v-else class="placeholder-img"></div>
                  </div>
                  <div class="editor-pick-content">
                    <div class="badge-cat-text" v-if="article.badge">{{ article.badge.toUpperCase() }}</div>
                    <h3 class="editor-pick-title">{{ article.title }}</h3>
                    <div class="editor-pick-meta">{{ getReadTime(article) }} min read</div>
                  </div>
                </Link>
              </div>
            </div>

          </div>

          <!-- ==================== RIGHT COLUMN (SIDEBAR) ==================== -->
          <div class="sidebar-column">

            <!-- Search -->
            <div class="search-input-wrapper">
              <svg class="search-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
              <input type="text" v-model="searchQuery" placeholder="Cari artikel..." class="search-input" />
            </div>

            <!-- Trending Artikel -->
            <div class="sidebar-box trending-box">
              <h3 class="sidebar-title">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#10b981" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M8.5 14.5A2.5 2.5 0 0011 12c0-1.38-.5-2-1-3-1.072-2.143-.224-4.054 2-6 .5 2.5 2 4.9 4 6.5 2 1.6 3 3.5 3 5.5a7 7 0 11-14 0c0-1.153.433-2.294 1-3a2.5 2.5 0 002.5 2.5z"/></svg>
                Trending Artikel
              </h3>
              <div class="trending-list">
                <Link
                  v-for="(article, index) in trendingArticles"
                  :key="'trend-' + article.id"
                  :href="'/artikel/' + article.slug"
                  class="trending-item"
                >
                  <div class="trending-num">{{ index + 1 }}</div>
                  <div class="trending-image">
                     <img v-if="article.cover_image" :src="article.cover_image" loading="lazy" :alt="article.title" />
                     <div v-else class="placeholder-img"></div>
                  </div>
                  <div class="trending-content">
                    <h4>{{ article.title }}</h4>
                    <div class="trending-meta">{{ getReadTime(article) }} min read &middot; {{ article.published_at || 'Baru Saja' }}</div>
                  </div>
                </Link>
              </div>
            </div>

            <!-- Topik Populer -->
            <div class="sidebar-box topics-box">
              <h3 class="sidebar-title">
                <span class="hash-icon">#</span> Topik Populer
              </h3>
              <div class="topics-list">
                <div v-for="topic in populerTopics" :key="topic.name" class="topic-pill">
                  <span class="topic-name">{{ topic.name }}</span>
                  <span class="topic-count">{{ topic.count }}</span>
                </div>
              </div>
            </div>

            <!-- Newsletter -->
            <div class="sidebar-box newsletter-box">
              <h3 class="text-[15px] font-bold text-white flex items-center gap-2 mb-3">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#10b981" stroke-width="2"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/></svg>
                Newsletter Avenir
              </h3>
              <p class="text-[13px] text-slate-400 leading-relaxed mb-5">Dapatkan analisis pasar, artikel eksklusif, dan insight terbaru langsung ke inbox Anda.</p>

              <form @submit.prevent="subscribeNewsletter" class="flex gap-2 mb-4">
                <input type="email" v-model="newsletterEmail" placeholder="Masukkan email Anda" required class="flex-1 bg-transparent border border-white/10 text-white px-3 py-2 rounded-lg text-[13px] focus:outline-none focus:border-emerald-500 focus:ring-1 focus:ring-emerald-500 h-[40px] w-full placeholder:text-slate-500" />
                <button type="submit" class="bg-emerald-500 hover:bg-emerald-600 text-white px-4 rounded-lg text-[13px] font-semibold transition-colors h-[40px] flex items-center justify-center whitespace-nowrap">Berlangganan</button>
              </form>
              <p class="text-[11px] text-slate-500">Kami menghargai privasi Anda. Unsubscribe kapan saja.</p>
            </div>

          </div>
        </div>
      </div>
    </main>
    <NewFooter />
  </div>
</template>

<style scoped>
.artikel-dashboard {
  background-color: #090b0a;
  color: #cbd5e1;
  font-family: 'Roboto', sans-serif;
  min-height: 100vh;
  position: relative;
  overflow-x: hidden;
  padding: 40px 24px 80px;
}

/* Glowing Background Vectors */
.radial-glow {
  position: absolute;
  border-radius: 50%;
  pointer-events: none;
  filter: blur(140px);
  z-index: 0;
  opacity: 0.6;
}
.glow-top-left {
  top: -100px;
  left: -100px;
  width: 500px;
  height: 500px;
  background: radial-gradient(circle, rgba(16, 185, 129, 0.08) 0%, transparent 80%);
}
.glow-bottom-right {
  bottom: -150px;
  right: -150px;
  width: 600px;
  height: 600px;
  background: radial-gradient(circle, rgba(16, 185, 129, 0.05) 0%, transparent 80%);
}

.dashboard-container {
  max-width: 1200px;
  margin: 0 auto;
  position: relative;
  z-index: 10;
}

.categories-row {
  display: flex;
  flex-wrap: wrap;
  gap: 12px;
}
.category-pill {
  background: transparent;
  border: 1px solid rgba(255, 255, 255, 0.1);
  color: #cbd5e1;
  padding: 6px 16px;
  border-radius: 20px;
  font-size: 13px;
  font-weight: 500;
  cursor: pointer;
  transition: all 0.2s;
}
.category-pill:hover {
  background: rgba(255, 255, 255, 0.05);
}
.category-pill.active {
  background: #10b981;
  border-color: #10b981;
  color: #fff;
}

.main-layout {
  display: grid;
  grid-template-columns: 1fr 320px;
  gap: 32px;
}

@media (max-width: 1024px) {
  .main-layout {
    grid-template-columns: 1fr;
  }
}

/* --- Left Column --- */
.main-column {
  min-width: 0;
  display: flex;
  flex-direction: column;
  gap: 40px;
}

.placeholder-img {
  width: 100%;
  height: 100%;
  background: #1e293b;
}

/* Featured Article */
.featured-inner {
  display: flex;
  background: #111413;
  border: 1px solid rgba(255, 255, 255, 0.05);
  border-radius: 16px;
  overflow: hidden;
  text-decoration: none;
  transition: transform 0.2s, border-color 0.2s;
}
.featured-inner:hover {
  transform: translateY(-2px);
  border-color: rgba(16, 185, 129, 0.3);
}

.featured-image {
  flex: 1;
  position: relative;
  min-height: 250px;
}
.featured-image img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}
.badge-cat {
  position: absolute;
  top: 16px;
  left: 16px;
  background: rgba(16, 185, 129, 0.2);
  color: #10b981;
  border: 1px solid rgba(16, 185, 129, 0.3);
  padding: 4px 8px;
  border-radius: 6px;
  font-size: 10px;
  font-weight: 700;
  letter-spacing: 0.05em;
  backdrop-filter: blur(4px);
}

.featured-content {
  flex: 1;
  padding: 32px;
  display: flex;
  flex-direction: column;
}
.featured-label {
  display: flex;
  align-items: center;
  gap: 6px;
  color: #10b981;
  font-size: 12px;
  font-weight: 600;
  margin-bottom: 12px;
}
.featured-label svg {
  fill: #10b981;
}
.featured-title {
  font-size: 24px;
  font-weight: 700;
  color: #fff;
  line-height: 1.3;
  margin-bottom: 12px;
}
.featured-excerpt {
  font-size: 14px;
  color: #94a3b8;
  line-height: 1.6;
  margin-bottom: 24px;
  display: -webkit-box;
  -webkit-line-clamp: 3;
  -webkit-box-orient: vertical;
  overflow: hidden;
}

.author-meta {
  display: flex;
  align-items: center;
  gap: 12px;
  margin-bottom: 24px;
}
.author-avatar img {
  width: 40px;
  height: 40px;
  border-radius: 50%;
}
.author-name {
  font-size: 14px;
  font-weight: 600;
  color: #fff;
}
.author-role {
  font-size: 12px;
  color: #64748b;
}

.article-meta-bottom {
  display: flex;
  align-items: center;
  gap: 16px;
  margin-top: auto;
  font-size: 12px;
  color: #64748b;
}
.article-meta-bottom span {
  display: flex;
  align-items: center;
  gap: 6px;
}

@media (max-width: 768px) {
  .featured-inner {
    flex-direction: column;
  }
}

/* Section Header */
.section-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-bottom: 20px;
}
.section-header h2 {
  font-size: 20px;
  font-weight: 700;
  color: #fff;
}
.sort-group {
  display: flex;
  align-items: center;
  gap: 8px;
}
.sort-group label {
  font-size: 12px;
  color: #64748b;
}
.sort-group select {
  background: transparent;
  border: none;
  color: #fff;
  font-size: 13px;
  font-weight: 600;
  cursor: pointer;
}
.sort-group select:focus {
  outline: none;
}

/* Recent Grid */
.recent-grid {
  display: grid;
  grid-template-columns: repeat(2, 1fr);
  gap: 24px;
}
.recent-card {
  background: #111413;
  border: 1px solid rgba(255, 255, 255, 0.05);
  border-radius: 12px;
  overflow: hidden;
  text-decoration: none;
  display: flex;
  flex-direction: column;
  transition: transform 0.2s, border-color 0.2s;
}
.recent-card:hover {
  transform: translateY(-2px);
  border-color: rgba(16, 185, 129, 0.3);
}
.recent-image {
  width: 100%;
  aspect-ratio: 16/9;
  position: relative;
}
.recent-image img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}
.recent-content {
  padding: 20px;
  display: flex;
  flex-direction: column;
  flex: 1;
}
.recent-title {
  font-size: 16px;
  font-weight: 600;
  color: #fff;
  line-height: 1.4;
  margin-bottom: 8px;
}
.recent-excerpt {
  font-size: 13px;
  color: #94a3b8;
  line-height: 1.5;
  margin-bottom: 16px;
  display: -webkit-box;
  -webkit-line-clamp: 2;
  -webkit-box-orient: vertical;
  overflow: hidden;
}
.author-meta-small {
  display: flex;
  align-items: center;
  gap: 8px;
  margin-bottom: 16px;
}
.author-meta-small img {
  width: 28px;
  height: 28px;
  border-radius: 50%;
}
.article-meta-bottom.small {
  font-size: 11px;
}

@media (max-width: 640px) {
  .recent-grid {
    grid-template-columns: 1fr;
  }
}

.load-more-btn {
  display: flex;
  align-items: center;
  gap: 8px;
  background: #111413;
  border: 1px solid rgba(255, 255, 255, 0.1);
  color: #cbd5e1;
  padding: 10px 20px;
  border-radius: 20px;
  font-size: 13px;
  font-weight: 500;
  cursor: pointer;
  transition: all 0.2s;
}
.load-more-btn:hover {
  background: rgba(255, 255, 255, 0.05);
  color: #fff;
}

/* Editor Picks */
.editor-picks-wrapper {
  background: #111413;
  border: 1px solid rgba(255, 255, 255, 0.05);
  border-radius: 16px;
  padding: 24px;
}
.editor-picks-header {
  display: flex;
  align-items: flex-start;
  gap: 16px;
  margin-bottom: 24px;
}
.crown-icon {
  background: rgba(251, 191, 36, 0.1);
  padding: 8px;
  border-radius: 8px;
}
.editor-picks-header h2 {
  font-size: 18px;
  font-weight: 700;
  color: #fff;
  margin-bottom: 4px;
}
.editor-picks-header p {
  font-size: 13px;
  color: #94a3b8;
}

.editor-picks-grid {
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  gap: 16px;
}
.editor-pick-card {
  display: flex;
  gap: 12px;
  text-decoration: none;
  background: rgba(255, 255, 255, 0.02);
  border: 1px solid rgba(255, 255, 255, 0.05);
  padding: 12px;
  border-radius: 12px;
  transition: background 0.2s;
}
.editor-pick-card:hover {
  background: rgba(255, 255, 255, 0.05);
}
.editor-pick-image {
  width: 70px;
  height: 70px;
  border-radius: 8px;
  overflow: hidden;
  flex-shrink: 0;
}
.editor-pick-image img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}
.editor-pick-content {
  display: flex;
  flex-direction: column;
  justify-content: center;
}
.badge-cat-text {
  font-size: 9px;
  color: #10b981;
  font-weight: 700;
  letter-spacing: 0.05em;
  margin-bottom: 4px;
}
.editor-pick-title {
  font-size: 13px;
  font-weight: 600;
  color: #fff;
  line-height: 1.4;
  margin-bottom: 6px;
  display: -webkit-box;
  -webkit-line-clamp: 2;
  -webkit-box-orient: vertical;
  overflow: hidden;
}
.editor-pick-meta {
  font-size: 11px;
  color: #64748b;
}

@media (max-width: 768px) {
  .editor-picks-grid {
    grid-template-columns: 1fr;
  }
}

/* --- Right Column --- */
.sidebar-box {
  background: #111413;
  border: 1px solid rgba(255, 255, 255, 0.05);
  border-radius: 12px;
  padding: 20px;
  margin-bottom: 20px;
}
.sidebar-title {
  font-size: 15px;
  font-weight: 700;
  color: #fff;
  display: flex;
  align-items: center;
  gap: 8px;
  margin-bottom: 20px;
}

/* Search */
.search-input-wrapper {
  position: relative;
  margin-bottom: 20px;
}
.search-icon {
  position: absolute;
  left: 14px;
  top: 50%;
  transform: translateY(-50%);
  color: #64748b;
}
.search-input {
  width: 100%;
  background: #111413;
  border: 1px solid rgba(255, 255, 255, 0.1);
  color: #fff;
  padding: 12px 16px 12px 40px;
  border-radius: 12px;
  font-size: 13.5px;
  transition: border-color 0.2s;
}
.search-input:focus {
  outline: none;
  border-color: rgba(16, 185, 129, 0.5);
}

/* Trending */
.trending-list {
  display: flex;
  flex-direction: column;
  gap: 16px;
}
.trending-item {
  display: flex;
  align-items: center;
  gap: 12px;
  text-decoration: none;
  group: hover;
}
.trending-num {
  font-size: 18px;
  font-weight: 700;
  color: #10b981;
  width: 20px;
  text-align: center;
}
.trending-image {
  width: 60px;
  height: 45px;
  border-radius: 6px;
  overflow: hidden;
  flex-shrink: 0;
}
.trending-image img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}
.trending-content h4 {
  font-size: 13px;
  font-weight: 600;
  color: #cbd5e1;
  line-height: 1.4;
  margin-bottom: 4px;
  display: -webkit-box;
  -webkit-line-clamp: 2;
  -webkit-box-orient: vertical;
  overflow: hidden;
  transition: color 0.2s;
}
.trending-item:hover h4 {
  color: #fff;
}
.trending-meta {
  font-size: 11px;
  color: #64748b;
}

/* Topics */
.hash-icon {
  color: #10b981;
  font-weight: 400;
  font-size: 18px;
}
.topics-list {
  display: flex;
  flex-wrap: wrap;
  gap: 10px;
}
.topic-pill {
  background: rgba(255, 255, 255, 0.03);
  border: 1px solid rgba(255, 255, 255, 0.05);
  border-radius: 16px;
  padding: 6px 12px;
  display: flex;
  align-items: center;
  gap: 8px;
  font-size: 12px;
  color: #cbd5e1;
  transition: background 0.2s;
  cursor: pointer;
}
.topic-pill:hover {
  background: rgba(255, 255, 255, 0.08);
}
.topic-count {
  color: #64748b;
  font-size: 11px;
}

/* Editorial surface and shared public navigation. */
:global(html) { scroll-behavior: smooth; scroll-padding-top: 96px; }
:global(html[data-theme='light']) { background: #fff !important; }
:global(html[data-theme='dark']) { background: #111613 !important; color-scheme: dark; }
:global(body) { margin: 0; }
:global(html[data-theme='light'] body) { background: #fff !important; }
:global(html[data-theme='dark'] body) { background: #111613 !important; }
.artikel-page { --ink: #111713; --paper: #fff; --muted: #667069; --emerald: #008f5a; min-height: 100dvh; overflow-x: clip; background: var(--paper); color: var(--ink); font-family: 'Roboto', Arial, sans-serif; font-size: 16px; line-height: 1.6; }
.artikel-page *, .artikel-page *::before, .artikel-page *::after { box-sizing: border-box; border-radius: 0 !important; }
.artikel-page a { color: inherit; }.artikel-page button, .artikel-page input, .artikel-page select { font: inherit; }
.artikel-page a:focus-visible, .artikel-page button:focus-visible, .artikel-page input:focus-visible { outline: 3px solid var(--emerald); outline-offset: 3px; }
.shell { width: min(100% - 48px, 1440px); margin-inline: auto; }
.site-header { position: relative; z-index: 20; background: var(--paper); border-bottom: 1px solid var(--ink); }
.masthead { min-height: 72px; display: grid; grid-template-columns: 240px minmax(0, 1fr) auto; align-items: center; gap: 32px; }
.wordmark { display: inline-flex; align-items: baseline; gap: 9px; width: fit-content; text-decoration: none; letter-spacing: -.05em; }.wordmark span { font-size: 27px; font-weight: 900; line-height: 1; }.wordmark small { color: var(--emerald); font-size: 9px; font-weight: 800; letter-spacing: .14em; }
.corporate-nav, .header-actions, .section-nav, .primary-links, .tool-links { display: flex; align-items: center; }.corporate-nav { gap: clamp(18px, 2vw, 34px); }.corporate-nav a, .login-link { border: 0; background: transparent; color: var(--ink); font-size: 13px; font-weight: 600; text-decoration: none; cursor: pointer; }.corporate-nav a:hover, .login-link:hover, .section-nav a:hover, .site-footer a:hover { color: var(--emerald); text-decoration: underline; text-underline-offset: 4px; }.header-actions { gap: 18px; }
.subscribe-button { min-height: 40px; display: inline-flex; align-items: center; justify-content: center; padding: 0 18px; background: var(--emerald); color: var(--paper) !important; font-size: 12px; font-weight: 900; letter-spacing: .08em; text-decoration: none; }.subscribe-button:hover { background: var(--ink); }.menu-toggle { display: none; border: 0; background: transparent; font-size: 12px; font-weight: 900; letter-spacing: .08em; cursor: pointer; }
.section-nav-wrap { border-top: 1px solid var(--ink); }.section-nav { min-height: 46px; justify-content: space-between; }.primary-links, .tool-links { gap: 28px; }.section-nav a { color: var(--ink); font-size: 14px; font-weight: 800; text-decoration: none; }.section-nav a[aria-current='page'] { color: var(--emerald); text-decoration: underline; text-underline-offset: 5px; }.tool-links > span { color: var(--emerald); font-size: 10px; font-weight: 900; letter-spacing: .12em; }.mobile-menu { display: none; }
.artikel-dashboard { min-height: auto; padding: 0 24px clamp(72px, 8vw, 112px); background: var(--paper); color: var(--ink); }
.radial-glow { display: none; }.dashboard-container { max-width: 1440px; }
.article-hero { display: grid; grid-template-columns: .46fr 1.54fr; gap: clamp(40px, 8vw, 140px); padding: clamp(72px, 9vw, 128px) clamp(24px, 5vw, 72px); border-inline: 1px solid var(--ink); border-bottom: 1px solid var(--ink); }
.eyebrow { margin: 0; color: var(--emerald); font-size: 11px; font-weight: 900; letter-spacing: .13em; }
.article-hero h1 { max-width: 13ch; margin: 0; color: var(--ink); font-size: clamp(48px, 6.6vw, 96px); font-weight: 900; letter-spacing: -.06em; line-height: .92; text-wrap: balance; }
.article-hero div > p { max-width: 56ch; margin: 28px 0 0; color: var(--ink); font-size: clamp(17px, 1.4vw, 20px); line-height: 1.65; }
.categories-row { gap: 8px 20px; margin-bottom: clamp(58px, 8vw, 100px); padding: 22px 0; border-bottom: 4px solid var(--ink); }.category-pill { padding: 0 0 3px; border: 0; border-bottom: 1px solid transparent; background: transparent; color: var(--muted); font-size: 13px; }.category-pill:hover, .category-pill.active { border-color: var(--emerald); background: transparent; color: var(--emerald); }
.main-layout { grid-template-columns: minmax(0, 1fr) 330px; gap: clamp(44px, 6vw, 84px); }.main-column { gap: 72px; }.placeholder-img { background: #eef2ef; }
.featured-inner { display: grid; grid-template-columns: 1.15fr .85fr; border: 1px solid var(--ink); background: var(--paper); }.featured-inner:hover { transform: none; border-color: var(--ink); }.featured-image { min-height: 420px; }.badge-cat { background: var(--emerald); color: var(--paper); border: 0; }.featured-content { padding: clamp(30px, 4vw, 54px); }.featured-title { color: var(--ink); font-size: clamp(30px, 3.2vw, 46px); letter-spacing: -.04em; line-height: 1.03; text-wrap: balance; }.featured-excerpt { max-width: 55ch; color: var(--muted); font-size: 16px; line-height: 1.65; }.author-name { color: var(--ink); }.author-role, .article-meta-bottom { color: var(--muted); }
.section-header { padding-bottom: 15px; border-bottom: 4px solid var(--ink); }.section-header h2 { color: var(--ink); font-size: clamp(30px, 3vw, 44px); letter-spacing: -.04em; }.sort-group label { color: var(--muted); }.sort-group select { color: var(--ink); }
.recent-grid { gap: 0; border-top: 1px solid var(--ink); border-left: 1px solid var(--ink); }.recent-card { border: 0; border-right: 1px solid var(--ink); border-bottom: 1px solid var(--ink); background: var(--paper); }.recent-card:hover { transform: none; background: #f7faf8; }.recent-title { color: var(--ink); font-size: 21px; letter-spacing: -.025em; line-height: 1.18; }.recent-excerpt { color: var(--muted); font-size: 15px; line-height: 1.6; }.load-more-btn { width: 100%; justify-content: center; border-color: var(--ink); background: var(--paper); color: var(--ink); }
.editor-picks-wrapper { padding: 30px 0 0; border: 0; border-top: 4px solid var(--ink); background: var(--paper); }.crown-icon { display: none; }.editor-picks-header h2 { color: var(--ink); font-size: 28px; }.editor-picks-header p { color: var(--muted); font-size: 15px; }.editor-picks-grid { gap: 0; }.editor-pick-card { padding: 16px; border-color: var(--ink); background: var(--paper); }.editor-pick-title, .trending-content h4 { color: var(--ink); }.sidebar-box { padding: 22px 0; border: 0; border-top: 4px solid var(--ink); background: var(--paper); }.sidebar-title, .sidebar-box h3 { color: var(--ink) !important; }.search-input { border-color: var(--ink); background: var(--paper); color: var(--ink); }.trending-item { padding-bottom: 14px; border-bottom: 1px solid rgba(17,23,19,.2); }.topic-pill { border-color: var(--ink); background: var(--paper); color: var(--ink); }.sidebar-box input[type='email'] { border-color: var(--ink) !important; color: var(--ink) !important; }.sidebar-box p { color: var(--muted) !important; }
.site-footer { padding: 34px 0; border-top: 1px solid var(--ink); }.footer-grid { display: grid; grid-template-columns: 1fr auto auto; align-items: end; gap: 48px; }.footer-wordmark { font-size: 20px; font-weight: 900; letter-spacing: -.03em; }.site-footer p { margin: 6px 0 0; font-size: 12px; }.site-footer nav { display: flex; flex-wrap: wrap; justify-content: flex-end; gap: 10px 24px; }.site-footer nav a { font-size: 12px; font-weight: 700; text-decoration: none; }.copyright { white-space: nowrap; }
@media (max-width: 1100px) { .masthead { grid-template-columns: 210px minmax(0,1fr) auto; gap: 18px; }.corporate-nav { gap: 16px; }.main-layout { grid-template-columns: 1fr; }.footer-grid { grid-template-columns: 1fr auto; }.copyright { grid-column: 1 / -1; } }
@media (max-width: 820px) { .shell { width: min(100% - 32px, 1440px); }.masthead { min-height: 64px; grid-template-columns: 1fr auto; }.corporate-nav, .login-link, .section-nav-wrap { display: none; }.menu-toggle { display: inline-block; }.mobile-menu { display: grid; grid-template-columns: 1fr 1fr; border-top: 1px solid var(--ink); }.mobile-menu a, .mobile-menu button { min-height: 50px; display: flex; align-items: center; padding: 0 16px; border: 0; border-right: 1px solid var(--ink); border-bottom: 1px solid var(--ink); background: var(--paper); color: var(--ink); font-size: 13px; font-weight: 800; text-decoration: none; }.featured-inner { grid-template-columns: 1fr; }.footer-grid { grid-template-columns: 1fr; align-items: start; gap: 26px; }.site-footer nav { justify-content: start; }.copyright { grid-column: auto; } }
@media (max-width: 680px) { .article-hero { width: 100%; grid-template-columns: 1fr; gap: 30px; padding: 58px 16px 66px; border-inline: 0; }.article-hero h1 { font-size: clamp(42px, 13vw, 60px); }.categories-row { margin-bottom: 58px; overflow-x: auto; flex-wrap: nowrap; }.category-pill { flex: none; } }
@media (max-width: 560px) { .shell { width: min(100% - 24px, 1440px); }.wordmark span { font-size: 23px; }.subscribe-button { min-height: 36px; padding-inline: 12px; font-size: 10px; }.artikel-dashboard { padding-inline: 12px; }.featured-image { min-height: 260px; }.recent-grid { grid-template-columns: 1fr; }.editor-picks-grid { grid-template-columns: 1fr; } }

:global(html[data-theme='dark'] .artikel-page) {
  --ink: #e8eee9;
  --paper: #111613;
  --muted: #a6b2aa;
  --emerald: #25a873;
  color-scheme: dark;
  -webkit-font-smoothing: antialiased;
  text-rendering: optimizeLegibility;
}
:global(html[data-theme='dark'] .artikel-dashboard),
:global(html[data-theme='dark'] .featured-inner),
:global(html[data-theme='dark'] .recent-card),
:global(html[data-theme='dark'] .editor-picks-wrapper),
:global(html[data-theme='dark'] .editor-pick-card),
:global(html[data-theme='dark'] .sidebar-box) {
  background: var(--paper);
}
:global(html[data-theme='dark'] .placeholder-img),
:global(html[data-theme='dark'] .featured-image) {
  background: #1b2520;
}
:global(html[data-theme='dark'] .recent-card:hover) {
  background: #18211d;
}
:global(html[data-theme='dark'] .trending-item) {
  border-bottom-color: rgba(232, 238, 233, .2);
}
:global(html[data-theme='dark'] .search-input),
:global(html[data-theme='dark'] .sidebar-box input[type='email']) {
  background: #18211d;
  color: var(--ink) !important;
}
:global(html[data-theme='dark'] .artikel-page .sidebar-box .text-white) {
  color: var(--ink) !important;
}
:global(html[data-theme='dark'] .artikel-page .sidebar-box .text-slate-400) {
  color: var(--muted) !important;
}
:global(html[data-theme='dark'] .artikel-page .sidebar-box .text-slate-500) {
  color: #8f9d94 !important;
}
:global(html[data-theme='dark'] .search-input::placeholder),
:global(html[data-theme='dark'] .sidebar-box input[type='email']::placeholder) {
  color: #8f9d94;
}
:global(html[data-theme='dark'] .topic-pill) {
  background: #18211d;
}
:global(html[data-theme='dark'] .artikel-page .newsletter-box),
:global(html[data-theme='dark'] .artikel-page .newsletter-box input) {
  background: #18211d !important;
  color: var(--ink) !important;
  border-color: rgba(232, 238, 233, .28) !important;
}
:global(html[data-theme='dark'] .artikel-page .newsletter-box input::placeholder) {
  color: #8f9d94 !important;
}
:global(html[data-theme='dark'] .artikel-page .newsletter-box button) {
  background: var(--emerald) !important;
  color: #0f1712 !important;
}
:global(html[data-theme='dark'] .artikel-page .featured-title),
:global(html[data-theme='dark'] .artikel-page .recent-title),
:global(html[data-theme='dark'] .artikel-page .editor-pick-title),
:global(html[data-theme='dark'] .artikel-page .trending-content h4) {
  color: var(--ink);
}

</style>
