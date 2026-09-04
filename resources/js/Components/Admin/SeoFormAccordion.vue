<script setup>
import { ref, computed } from 'vue';
import { Search, Globe, Share2, ChevronDown, ChevronUp, Sparkles, FileJson } from '@lucide/vue';

const props = defineProps({
  form: {
    type: Object,
    required: true
  },
  defaultTitle: {
    type: String,
    default: ''
  },
  defaultExcerpt: {
    type: String,
    default: ''
  },
  defaultImage: {
    type: String,
    default: ''
  },
  contentType: {
    type: String,
    default: 'Article' // Article | NewsArticle | Report
  }
});

const isOpen = ref(false);

const titleCharCount = computed(() => (props.form.seo_title || props.defaultTitle || '').length);
const descCharCount = computed(() => (props.form.meta_description || props.defaultExcerpt || '').length);

const previewTitle = computed(() => props.form.seo_title || props.defaultTitle || 'Judul Konten Avenir');
const previewDesc = computed(() => props.form.meta_description || props.defaultExcerpt || 'Deskripsi ringkas konten Avenir yang akan muncul di mesin pencarian Google dan pratinjau sosial media.');
const previewOgTitle = computed(() => props.form.og_title || previewTitle.value);
const previewOgDesc = computed(() => props.form.og_description || previewDesc.value);
const previewOgImage = computed(() => props.form.og_image || props.defaultImage || '/favicon.png');

const jsonLdPreview = computed(() => {
  if (props.form.structured_data) {
    try {
      return JSON.stringify(JSON.parse(props.form.structured_data), null, 2);
    } catch (e) {
      return props.form.structured_data;
    }
  }

  return JSON.stringify({
    "@context": "https://schema.org",
    "@type": props.form.schema_type || props.contentType,
    "headline": previewTitle.value,
    "description": previewDesc.value,
    "image": [previewOgImage.value],
    "mainEntityOfPage": {
      "@type": "WebPage",
      "@id": props.form.canonical_url || "https://researchavenir.com/..."
    },
    "publisher": {
      "@type": "Organization",
      "name": "Avenir Research",
      "logo": {
        "@type": "ImageObject",
        "url": "https://researchavenir.com/favicon.png"
      }
    }
  }, null, 2);
});
</script>

<template>
  <div class="bg-[#090b0a] border border-emerald-950/40 rounded-2xl overflow-hidden transition-all duration-300">
    <!-- Header Toggle -->
    <button 
      type="button"
      @click="isOpen = !isOpen"
      class="w-full p-4 md:p-5 flex items-center justify-between bg-[#121614] hover:bg-[#161c1a] border-b border-emerald-950/30 transition-colors text-left"
    >
      <div class="flex items-center gap-3">
        <div class="p-2 bg-emerald-500/10 rounded-xl text-emerald-400 border border-emerald-500/20">
          <Sparkles class="w-5 h-5" />
        </div>
        <div>
          <h3 class="text-base font-bold text-white flex items-center gap-2">
            Optimasi SEO & Meta Tags (Search Engine)
            <span class="text-[10px] font-semibold uppercase px-2 py-0.5 bg-emerald-500/10 border border-emerald-500/20 text-emerald-400 rounded-md">
              10 Kolom SEO
            </span>
          </h3>
          <p class="text-xs text-slate-400 mt-0.5">
            Atur SEO Title, Meta Description, Open Graph, Canonical URL, dan Structured Data JSON-LD.
          </p>
        </div>
      </div>
      <div class="text-slate-400">
        <ChevronUp v-if="isOpen" class="w-5 h-5" />
        <ChevronDown v-else class="w-5 h-5" />
      </div>
    </button>

    <!-- Body -->
    <div v-show="isOpen" class="p-6 space-y-6">
      
      <!-- Live Search & Social Media Preview Cards -->
      <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
        <!-- Google Search Snippet Preview -->
        <div class="bg-[#121614] border border-slate-800 p-4 rounded-xl space-y-1">
          <div class="flex items-center gap-2 text-xs text-slate-400 mb-2">
            <Search class="w-3.5 h-3.5 text-emerald-400" />
            <span class="font-bold text-slate-200">Pratinjau Google Search</span>
          </div>
          <div class="text-xs text-slate-400 flex items-center gap-1 truncate">
            <span>https://researchavenir.com</span>
            <span>›</span>
            <span class="text-slate-300 font-mono">{{ form.slug || 'slug-url' }}</span>
          </div>
          <div class="text-sm font-semibold text-blue-400 hover:underline truncate">
            {{ previewTitle }} | Avenir Research
          </div>
          <div class="text-xs text-slate-400 line-clamp-2 leading-relaxed">
            {{ previewDesc }}
          </div>
        </div>

        <!-- Social Media / Open Graph Card Preview -->
        <div class="bg-[#121614] border border-slate-800 p-4 rounded-xl space-y-2">
          <div class="flex items-center gap-2 text-xs text-slate-400 mb-2">
            <Share2 class="w-3.5 h-3.5 text-emerald-400" />
            <span class="font-bold text-slate-200">Pratinjau Open Graph (Social Share)</span>
          </div>
          <div class="bg-[#090b0a] border border-slate-800 rounded-lg overflow-hidden flex flex-col sm:flex-row gap-3 p-2">
            <div class="w-full sm:w-24 h-20 bg-slate-900 rounded overflow-hidden flex-shrink-0 flex items-center justify-center">
              <img :src="previewOgImage" alt="OG Image" class="w-full h-full object-cover" />
            </div>
            <div class="space-y-1 min-w-0 flex-1">
              <div class="text-xs font-bold text-slate-200 truncate">{{ previewOgTitle }}</div>
              <div class="text-[11px] text-slate-400 line-clamp-2 leading-snug">{{ previewOgDesc }}</div>
              <div class="text-[10px] text-slate-500 font-mono">researchavenir.com</div>
            </div>
          </div>
        </div>
      </div>

      <!-- Form Inputs Grid -->
      <div class="grid grid-cols-1 md:grid-cols-2 gap-6 pt-2">

        <!-- 1. Headline (Read only reference) -->
        <div class="space-y-1 md:col-span-2">
          <label class="text-xs font-bold text-slate-400 uppercase tracking-wider block">
            1. Headline Pembaca (Sama dengan Judul Utama)
          </label>
          <input 
            type="text" 
            :value="defaultTitle || form.title" 
            disabled 
            class="w-full bg-[#121614] border border-emerald-950/20 rounded-xl px-4 py-2 text-xs text-slate-400 cursor-not-allowed opacity-75"
          />
        </div>

        <!-- 2. SEO Title -->
        <div class="space-y-1 md:col-span-2">
          <div class="flex justify-between items-center">
            <label for="seo_title" class="text-xs font-bold text-slate-300 uppercase tracking-wider">
              2. SEO Title (Judul Search Engine)
            </label>
            <span class="text-[10px] font-semibold" :class="titleCharCount > 60 ? 'text-amber-400' : 'text-slate-500'">
              {{ titleCharCount }} / 60 Karakter (Disarankan)
            </span>
          </div>
          <input 
            id="seo_title"
            v-model="form.seo_title"
            type="text" 
            class="w-full bg-[#121614] border border-emerald-950/40 rounded-xl px-4 py-2.5 text-sm text-slate-100 placeholder-slate-650 focus:outline-none focus:border-emerald-500 transition-all"
            placeholder="KOSONGKAN jika ingin menggunakan Judul Utama"
          />
        </div>

        <!-- 3. Meta Description -->
        <div class="space-y-1 md:col-span-2">
          <div class="flex justify-between items-center">
            <label for="meta_description" class="text-xs font-bold text-slate-300 uppercase tracking-wider">
              3. Meta Description (Ringkasan Hasil Pencarian)
            </label>
            <span class="text-[10px] font-semibold" :class="descCharCount > 160 ? 'text-amber-400' : 'text-slate-500'">
              {{ descCharCount }} / 160 Karakter (Disarankan)
            </span>
          </div>
          <textarea 
            id="meta_description"
            v-model="form.meta_description"
            rows="3"
            class="w-full bg-[#121614] border border-emerald-950/40 rounded-xl px-4 py-2.5 text-sm text-slate-100 placeholder-slate-650 focus:outline-none focus:border-emerald-500 transition-all resize-none"
            placeholder="KOSONGKAN jika ingin menggunakan Excerpt / Ringkasan Konten"
          ></textarea>
        </div>

        <!-- 4. SEO Keywords -->
        <div class="space-y-1">
          <label for="seo_keywords" class="text-xs font-bold text-slate-300 uppercase tracking-wider">
            4. SEO Keywords (Opsional)
          </label>
          <input 
            id="seo_keywords"
            v-model="form.seo_keywords"
            type="text" 
            class="w-full bg-[#121614] border border-emerald-950/40 rounded-xl px-4 py-2.5 text-sm text-slate-100 placeholder-slate-650 focus:outline-none focus:border-emerald-500 transition-all"
            placeholder="Contoh: saham, riset ekuitas, BBCA, IHSG"
          />
        </div>

        <!-- 5. Slug URL -->
        <div class="space-y-1">
          <label for="seo_slug" class="text-xs font-bold text-slate-300 uppercase tracking-wider">
            5. Slug URL
          </label>
          <input 
            id="seo_slug"
            v-model="form.slug"
            type="text" 
            class="w-full bg-[#121614] border border-emerald-950/40 rounded-xl px-4 py-2.5 text-sm text-slate-100 placeholder-slate-650 focus:outline-none focus:border-emerald-500 transition-all"
            placeholder="otomatis-dari-judul"
          />
        </div>

        <!-- 6. Canonical URL -->
        <div class="space-y-1 md:col-span-2">
          <label for="canonical_url" class="text-xs font-bold text-slate-300 uppercase tracking-wider">
            6. Canonical URL (Mencegah Duplicate Content)
          </label>
          <input 
            id="canonical_url"
            v-model="form.canonical_url"
            type="text" 
            class="w-full bg-[#121614] border border-emerald-950/40 rounded-xl px-4 py-2.5 text-sm text-slate-100 placeholder-slate-650 focus:outline-none focus:border-emerald-500 transition-all"
            placeholder="KOSONGKAN untuk menggunakan URL publik halaman ini secara otomatis"
          />
        </div>

        <!-- 7. Open Graph Title -->
        <div class="space-y-1">
          <label for="og_title" class="text-xs font-bold text-slate-300 uppercase tracking-wider">
            7. Open Graph Title
          </label>
          <input 
            id="og_title"
            v-model="form.og_title"
            type="text" 
            class="w-full bg-[#121614] border border-emerald-950/40 rounded-xl px-4 py-2.5 text-sm text-slate-100 placeholder-slate-650 focus:outline-none focus:border-emerald-500 transition-all"
            placeholder="KOSONGKAN untuk menggunakan SEO Title"
          />
        </div>

        <!-- 8. Open Graph Description -->
        <div class="space-y-1">
          <label for="og_description" class="text-xs font-bold text-slate-300 uppercase tracking-wider">
            8. Open Graph Description
          </label>
          <input 
            id="og_description"
            v-model="form.og_description"
            type="text" 
            class="w-full bg-[#121614] border border-emerald-950/40 rounded-xl px-4 py-2.5 text-sm text-slate-100 placeholder-slate-650 focus:outline-none focus:border-emerald-500 transition-all"
            placeholder="KOSONGKAN untuk menggunakan Meta Description"
          />
        </div>

        <!-- 9. Open Graph Image -->
        <div class="space-y-1 md:col-span-2">
          <label for="og_image" class="text-xs font-bold text-slate-300 uppercase tracking-wider">
            9. Open Graph Image URL (Opsional Custom Banner)
          </label>
          <input 
            id="og_image"
            v-model="form.og_image"
            type="text" 
            class="w-full bg-[#121614] border border-emerald-950/40 rounded-xl px-4 py-2.5 text-sm text-slate-100 placeholder-slate-650 focus:outline-none focus:border-emerald-500 transition-all"
            placeholder="https://... KOSONGKAN untuk menggunakan Cover Image utama"
          />
        </div>

        <!-- 10. Structured Data Schema & JSON-LD Preview -->
        <div class="space-y-2 md:col-span-2 pt-2 border-t border-emerald-950/30">
          <div class="flex items-center justify-between">
            <label for="schema_type" class="text-xs font-bold text-slate-300 uppercase tracking-wider flex items-center gap-1.5">
              <FileJson class="w-4 h-4 text-emerald-400" />
              10. Structured Data Schema Type & JSON-LD
            </label>
            <select 
              id="schema_type"
              v-model="form.schema_type"
              class="bg-[#121614] border border-emerald-950/40 rounded-lg px-3 py-1 text-xs text-slate-200 focus:outline-none focus:border-emerald-500"
            >
              <option value="Article">Article</option>
              <option value="NewsArticle">NewsArticle</option>              <option value="Report">Report</option>
            </select>
          </div>
          
          <div>
            <textarea 
              v-model="form.structured_data"
              rows="5"
              class="w-full bg-[#121614] border border-emerald-950/40 rounded-xl p-3 text-xs font-mono text-emerald-400 focus:outline-none focus:border-emerald-500 transition-all resize-none"
              placeholder="Custom JSON-LD (KOSONGKAN untuk menggunakan Auto-Generated JSON-LD Schema)"
            ></textarea>
            <p class="text-[10px] text-slate-500 mt-1">
              Pratinjau JSON-LD Google Search Console (Auto-generated jika dikosongkan):
            </p>
            <pre class="bg-[#121614] p-3 rounded-lg text-[10px] font-mono text-slate-400 overflow-x-auto max-h-40 border border-slate-900 mt-1">{{ jsonLdPreview }}</pre>
          </div>
        </div>

      </div>

    </div>
  </div>
</template>
