<script setup>
import { ref, computed } from 'vue';
import { 
  FileText, 
  Code, 
  Eye, 
  Bot, 
  Layers, 
  Sparkles, 
  TrendingUp, 
  Newspaper, 
  BookOpen, 
  RefreshCw, 
  ChevronDown, 
  ChevronUp, 
  Search, 
  UploadCloud, 
  Paperclip, 
  Trash2,
  Plus,
  Monitor,
  Smartphone
} from '@lucide/vue';
import { QuillEditor } from '@vueup/vue-quill';
import '@vueup/vue-quill/dist/vue-quill.snow.css';
import SpamScoreCard from './SpamScoreCard.vue';
import {
  generateBenefitListSnippet,
  generateInsightBoxSnippet,
  generateCtaWithFallbackSnippet,
  generateHighlightBoxSnippet,
  generateDisclaimerSnippet,
  generateDividerSnippet,
  generateImageSnippet,
  wrapRichTextInEmailShell
} from '@/Utils/emailTemplates';
import Swal from 'sweetalert2';

const props = defineProps({
  form: {
    type: Object,
    required: true
  },
  currentCategoryObject: {
    type: Object,
    required: true
  },
  currentCategoryTemplate: {
    type: Object,
    required: true
  },
  categoryPublishedItems: {
    type: Array,
    default: () => []
  },
  spamReport: {
    type: Object,
    required: true
  },
  renderedPreviewHtml: {
    type: String,
    required: true
  }
});

const emit = defineEmits([
  'selectPublication', 
  'reloadCategoryTemplate', 
  'openPromptModal', 
  'openPreviewModal'
]);

const editorMode = ref('visual'); // 'visual' | 'code'
const isStep2SourceDrawerOpen = ref(false);
const step2DrawerSearch = ref('');
const quillInstance = ref(null);
const previewDevice = ref('desktop');

const editorOptions = {
  theme: 'snow',
  placeholder: 'Tulis konten email secara bebas di sini atau gunakan bilah snippet komponen di atas...',
  modules: {
    toolbar: [
      [{ header: [1, 2, 3, false] }],
      ['bold', 'italic', 'underline', 'strike'],
      [{ color: [] }, { background: [] }],
      [{ list: 'ordered' }, { list: 'bullet' }],
      ['blockquote', 'link'],
      ['clean']
    ]
  }
};

const filteredDrawerItems = computed(() => {
  if (!step2DrawerSearch.value) return props.categoryPublishedItems;
  const q = step2DrawerSearch.value.toLowerCase();
  return props.categoryPublishedItems.filter(item => 
    (item.title && item.title.toLowerCase().includes(q)) || 
    (item.excerpt && item.excerpt.toLowerCase().includes(q))
  );
});

const onQuillReady = (quill) => {
  quillInstance.value = quill;
};

const insertSnippetIntoEditor = (snippetHtml) => {
  if (editorMode.value === 'code') {
    props.form.body_content = (props.form.body_content || '') + '\n' + snippetHtml;
    return;
  }
  
  if (quillInstance.value) {
    const range = quillInstance.value.getSelection(true) || { index: quillInstance.value.getLength(), length: 0 };
    quillInstance.value.clipboard.dangerouslyPasteHTML(range.index, snippetHtml);
    props.form.body_content = quillInstance.value.root.innerHTML;
  } else {
    props.form.body_content = (props.form.body_content || '') + '\n' + snippetHtml;
  }
};

const promptInsertImage = async () => {
  const { value: formValues } = await Swal.fire({
    title: 'Sisipkan Gambar',
    html: `
      <div class="space-y-3 text-left">
        <div>
          <label class="block text-xs font-semibold text-gray-700 mb-1">URL Gambar (Wajib)</label>
          <input id="swal-img-url" class="swal2-input !m-0 !w-full !text-xs" placeholder="https://domain.com/gambar.jpg">
        </div>
        <div>
          <label class="block text-xs font-semibold text-gray-700 mb-1">Teks Alt / Deskripsi (Opsional)</label>
          <input id="swal-img-alt" class="swal2-input !m-0 !w-full !text-xs" placeholder="Grafik Kinerja Emiten">
        </div>
        <div>
          <label class="block text-xs font-semibold text-gray-700 mb-1">Tautan Link saat Gambar Diklik (Opsional)</label>
          <input id="swal-img-link" class="swal2-input !m-0 !w-full !text-xs" placeholder="https://researchavenir.com/desk-brief">
        </div>
      </div>
    `,
    focusConfirm: false,
    showCancelButton: true,
    confirmButtonText: 'Sisipkan',
    cancelButtonText: 'Batal',
    confirmButtonColor: '#10b981',
    preConfirm: () => {
      const url = document.getElementById('swal-img-url').value;
      if (!url) {
        Swal.showValidationMessage('URL Gambar wajib diisi');
        return false;
      }
      return {
        url,
        alt: document.getElementById('swal-img-alt').value || 'Gambar Email',
        linkUrl: document.getElementById('swal-img-link').value || '',
      };
    }
  });

  if (formValues) {
    insertSnippetIntoEditor(generateImageSnippet(formValues));
  }
};

// File Attachment handling
const onAttachmentChange = (e) => {
  const files = Array.from(e.target.files);
  if (!props.form.attachments) props.form.attachments = [];
  props.form.attachments.push(...files);
  e.target.value = '';
};

const removeAttachment = (index) => {
  props.form.attachments.splice(index, 1);
};
</script>

<template>
  <div class="space-y-6">
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
      <!-- Left Column: Form Inputs & Editor (7 cols) -->
      <div class="lg:col-span-7 space-y-5">
        <!-- Step 2 Top Banner: Sumber Data & Template Kategori -->
        <div class="bg-[#121815] border border-emerald-500/30 rounded-2xl p-4 shadow-xl space-y-3">
          <div class="flex items-center justify-between">
            <div class="flex items-center gap-2.5">
              <div class="p-2 rounded-xl bg-emerald-500/10 text-emerald-400 border border-emerald-500/20">
                <component :is="currentCategoryObject.icon" class="w-4 h-4" />
              </div>
              <div>
                <span class="text-[10px] font-bold uppercase tracking-wider text-emerald-400">Kategori Terpilih</span>
                <h4 class="text-xs sm:text-sm font-bold text-white">{{ currentCategoryObject.title }}</h4>
              </div>
            </div>

            <div class="flex items-center gap-2">
              <button 
                type="button" 
                @click="isStep2SourceDrawerOpen = !isStep2SourceDrawerOpen"
                class="px-3 py-1.5 bg-[#090d0b] hover:bg-gray-800 text-gray-300 hover:text-white border border-gray-800 rounded-xl text-xs font-semibold flex items-center gap-1.5 transition cursor-pointer"
              >
                <Layers class="w-3.5 h-3.5 text-emerald-400" />
                <span>{{ isStep2SourceDrawerOpen ? 'Tutup Pilihan Data' : 'Ganti Data / Template' }}</span>
                <component :is="isStep2SourceDrawerOpen ? ChevronUp : ChevronDown" class="w-3.5 h-3.5 text-gray-400" />
              </button>
            </div>
          </div>

          <!-- Collapsible Drawer -->
          <div v-if="isStep2SourceDrawerOpen" class="pt-3 border-t border-[#1f2e26] space-y-3">
            <div class="flex items-center justify-between gap-2">
              <span class="text-[11px] font-semibold text-gray-300">Pilih Publikasi untuk Diisikan ke Editor:</span>
              <button 
                type="button" 
                @click="emit('reloadCategoryTemplate')"
                class="text-[11px] font-bold text-emerald-400 hover:text-emerald-300 inline-flex items-center gap-1 cursor-pointer"
              >
                <RefreshCw class="w-3 h-3" />
                <span>Muat Ulang Template Baku</span>
              </button>
            </div>

            <!-- Search input -->
            <div v-if="categoryPublishedItems.length > 3" class="relative">
              <Search class="w-3 h-3 text-gray-400 absolute left-3 top-1/2 -translate-y-1/2" />
              <input 
                v-model="step2DrawerSearch" 
                type="text" 
                placeholder="Cari riset / berita / artikel..." 
                class="w-full bg-[#090d0b] border border-[#1f2e26] rounded-lg pl-7 pr-3 py-1 text-xs text-white placeholder-gray-500 focus:outline-none focus:border-emerald-500"
              />
            </div>

            <!-- List items -->
            <div v-if="filteredDrawerItems.length > 0" class="grid grid-cols-1 sm:grid-cols-2 gap-2 max-h-48 overflow-y-auto pr-1 custom-scrollbar">
              <div 
                v-for="item in filteredDrawerItems" 
                :key="item.id || item.title"
                @click="emit('selectPublication', item)"
                class="p-2.5 rounded-lg bg-[#090d0b] border border-[#1f2e26] hover:border-emerald-500 text-left cursor-pointer group transition"
              >
                <div class="flex items-center gap-1.5 mb-1">
                  <span class="text-[9px] font-bold px-1.5 py-0.2 rounded bg-emerald-500/10 text-emerald-400 border border-emerald-500/20 font-mono">
                    {{ item.typeBadge || 'RISET' }}
                  </span>
                  <span v-if="item.date" class="text-[10px] text-gray-400">{{ item.date }}</span>
                </div>
                <h5 class="text-xs font-semibold text-gray-200 group-hover:text-white truncate">
                  {{ item.title }}
                </h5>
              </div>
            </div>
            <div v-else class="text-center py-2 text-xs text-gray-400">
              Tidak ada data publikasi terikat langsung untuk format ini.
            </div>
          </div>
        </div>

        <!-- Subject & Preheader Card -->
        <div class="bg-[#121815] border border-[#1f2e26] rounded-2xl p-5 shadow-xl space-y-4">
          <div>
            <div class="flex items-center justify-between mb-1.5">
              <label class="block text-xs font-semibold text-gray-300">
                Subjek Email <span class="text-rose-400">*</span>
              </label>
              <span class="text-[11px] text-gray-400">{{ (form.subject || '').length }} karakter (ideal 30-60)</span>
            </div>
            <input 
              v-model="form.subject" 
              type="text" 
              placeholder="Contoh: [Riset Emiten] Analisis Valuasi & Target Harga Saham Terkini"
              class="w-full bg-[#090d0b] border border-[#1f2e26] rounded-xl px-3.5 py-2.5 text-xs text-white focus:outline-none focus:border-emerald-500 font-medium"
            />
          </div>
        </div>

        <!-- Editor Card -->
        <div class="bg-[#121815] border border-[#1f2e26] rounded-2xl p-5 shadow-xl space-y-4">
          <!-- Editor Mode & Helper Bar -->
          <div class="flex items-center justify-between flex-wrap gap-2 pb-3 border-b border-[#1f2e26]">
            <!-- Mode Switcher -->
            <div class="flex items-center bg-[#090d0b] p-1 rounded-xl border border-[#1f2e26]">
              <button 
                type="button" 
                @click="editorMode = 'visual'"
                :class="[
                  'px-3 py-1.5 rounded-lg text-xs font-semibold flex items-center gap-1.5 transition',
                  editorMode === 'visual' ? 'bg-emerald-500/20 text-emerald-300 border border-emerald-500/30' : 'text-gray-400 hover:text-white'
                ]"
              >
                <FileText class="w-3.5 h-3.5" />
                <span>Visual Editor (Rich Text)</span>
              </button>
              <button 
                type="button" 
                @click="editorMode = 'code'"
                :class="[
                  'px-3 py-1.5 rounded-lg text-xs font-semibold flex items-center gap-1.5 transition',
                  editorMode === 'code' ? 'bg-emerald-500/20 text-emerald-300 border border-emerald-500/30' : 'text-gray-400 hover:text-white'
                ]"
              >
                <Code class="w-3.5 h-3.5" />
                <span>Kode HTML (Direct)</span>
              </button>
            </div>

            <!-- AI Prompt Modal Button -->
            <button 
              type="button" 
              @click="emit('openPromptModal')"
              class="px-3 py-1.5 bg-emerald-500/10 hover:bg-emerald-500/20 text-emerald-400 border border-emerald-500/30 rounded-xl text-xs font-bold flex items-center gap-1.5 transition cursor-pointer"
            >
              <Bot class="w-3.5 h-3.5" />
              <span>Instruksi Prompt AI</span>
            </button>
          </div>

          <!-- Visual Snippets Toolbar -->
          <div class="p-3 bg-[#090d0b] rounded-xl border border-[#1f2e26] space-y-2">
            <span class="text-[11px] font-bold text-gray-300 block">Sisipkan Komponen Standar Avenir:</span>
            <div class="flex flex-wrap gap-1.5">
              <button 
                type="button" 
                @click="insertSnippetIntoEditor(generateBenefitListSnippet())"
                class="px-2.5 py-1 bg-[#121815] hover:bg-gray-800 text-gray-300 hover:text-white border border-[#1f2e26] rounded-lg text-[11px] font-semibold flex items-center gap-1 transition"
              >
                <Plus class="w-3 h-3 text-emerald-400" />
                <span>Poin Benefit 01-03</span>
              </button>
              <button 
                type="button" 
                @click="insertSnippetIntoEditor(generateInsightBoxSnippet())"
                class="px-2.5 py-1 bg-[#121815] hover:bg-gray-800 text-gray-300 hover:text-white border border-[#1f2e26] rounded-lg text-[11px] font-semibold flex items-center gap-1 transition"
              >
                <Plus class="w-3 h-3 text-emerald-400" />
                <span>Kotak Insight Hijau</span>
              </button>
              <button 
                type="button" 
                @click="insertSnippetIntoEditor(generateCtaWithFallbackSnippet())"
                class="px-2.5 py-1 bg-[#121815] hover:bg-gray-800 text-gray-300 hover:text-white border border-[#1f2e26] rounded-lg text-[11px] font-semibold flex items-center gap-1 transition"
              >
                <Plus class="w-3 h-3 text-emerald-400" />
                <span>Tombol CTA & Fallback</span>
              </button>
              <button 
                type="button" 
                @click="insertSnippetIntoEditor(generateHighlightBoxSnippet())"
                class="px-2.5 py-1 bg-[#121815] hover:bg-gray-800 text-gray-300 hover:text-white border border-[#1f2e26] rounded-lg text-[11px] font-semibold flex items-center gap-1 transition"
              >
                <Plus class="w-3 h-3 text-emerald-400" />
                <span>Kotak Sorotan</span>
              </button>
              <button 
                type="button" 
                @click="insertSnippetIntoEditor(generateDisclaimerSnippet())"
                class="px-2.5 py-1 bg-[#121815] hover:bg-gray-800 text-gray-300 hover:text-white border border-[#1f2e26] rounded-lg text-[11px] font-semibold flex items-center gap-1 transition"
              >
                <Plus class="w-3 h-3 text-emerald-400" />
                <span>Catatan Disclaimer</span>
              </button>
              <button 
                type="button" 
                @click="promptInsertImage"
                class="px-2.5 py-1 bg-[#121815] hover:bg-gray-800 text-gray-300 hover:text-white border border-[#1f2e26] rounded-lg text-[11px] font-semibold flex items-center gap-1 transition"
              >
                <Plus class="w-3 h-3 text-emerald-400" />
                <span>Sisipkan Gambar</span>
              </button>
              <button 
                type="button" 
                @click="insertSnippetIntoEditor(generateDividerSnippet())"
                class="px-2.5 py-1 bg-[#121815] hover:bg-gray-800 text-gray-300 hover:text-white border border-[#1f2e26] rounded-lg text-[11px] font-semibold flex items-center gap-1 transition"
              >
                <Plus class="w-3 h-3 text-emerald-400" />
                <span>Garis Pembatas</span>
              </button>
            </div>
          </div>

          <!-- Main Input Editor Area -->
          <div>
            <!-- Visual Editor Mode (Quill) -->
            <div v-show="editorMode === 'visual'" class="quill-dark-wrapper">
              <QuillEditor 
                v-model:content="form.body_content" 
                contentType="html" 
                :options="editorOptions"
                @ready="onQuillReady"
                style="min-height: 420px;"
              />
            </div>

            <!-- Code Editor Mode -->
            <div v-show="editorMode === 'code'">
              <textarea 
                v-model="form.body_content" 
                rows="18"
                placeholder="<!DOCTYPE html> ... Paste full HTML email di sini"
                class="w-full bg-[#090d0b] border border-[#1f2e26] rounded-xl p-3.5 text-xs text-emerald-400 font-mono focus:outline-none focus:border-emerald-500 leading-relaxed"
              ></textarea>
            </div>
          </div>
        </div>

        <!-- Attachments Card -->
        <div class="bg-[#121815] border border-[#1f2e26] rounded-2xl p-5 shadow-xl space-y-4">
          <div class="flex items-center justify-between">
            <div class="flex items-center gap-2">
              <Paperclip class="w-4 h-4 text-emerald-400" />
              <h4 class="text-xs sm:text-sm font-bold text-white">Lampiran File (PDF / Dokumen Riset)</h4>
            </div>
            <span class="text-[11px] text-gray-400">Maks. 5MB per file</span>
          </div>

          <!-- File upload drag box -->
          <label class="border-2 border-dashed border-[#1f2e26] hover:border-emerald-500/50 rounded-xl p-4 flex flex-col items-center justify-center gap-1.5 cursor-pointer bg-[#090d0b] transition">
            <UploadCloud class="w-5 h-5 text-emerald-400" />
            <span class="text-xs text-gray-300 font-semibold">Klik untuk memilih file lampiran</span>
            <span class="text-[10px] text-gray-400">Format: PDF, DOCX, XLSX, PNG, JPG</span>
            <input type="file" multiple @change="onAttachmentChange" class="hidden" />
          </label>

          <!-- List of attached files -->
          <div v-if="form.attachments && form.attachments.length > 0" class="space-y-1.5">
            <div 
              v-for="(file, idx) in form.attachments" 
              :key="idx" 
              class="p-2.5 rounded-lg bg-[#090d0b] border border-[#1f2e26] flex items-center justify-between text-xs"
            >
              <div class="flex items-center gap-2 min-w-0">
                <Paperclip class="w-3.5 h-3.5 text-emerald-400 shrink-0" />
                <span class="text-gray-200 truncate">{{ file.name || file.filename || 'Lampiran ' + (idx + 1) }}</span>
                <span v-if="file.size" class="text-[10px] text-gray-400 shrink-0">({{ Math.round(file.size / 1024) }} KB)</span>
              </div>
              <button 
                type="button" 
                @click="removeAttachment(idx)"
                class="p-1 text-gray-400 hover:text-rose-400 transition"
              >
                <Trash2 class="w-3.5 h-3.5" />
              </button>
            </div>
          </div>
        </div>
      </div>

      <!-- Right Column: Live Spam Score & Live Email Preview (5 cols) -->
      <div class="lg:col-span-5 space-y-5">
        <!-- Live Spam Scorer Card -->
        <SpamScoreCard :spamReport="spamReport" />

        <!-- Live Simulator Preview Card -->
        <div class="bg-[#121815] border border-[#1f2e26] rounded-2xl p-5 space-y-4 shadow-xl">
          <div class="flex items-center justify-between">
            <div class="flex items-center gap-2">
              <Eye class="w-4 h-4 text-emerald-400" />
              <h3 class="text-sm font-bold text-white">Live Simulator Preview</h3>
            </div>
            <button 
              type="button" 
              @click="emit('openPreviewModal')"
              class="text-xs font-bold text-emerald-400 hover:text-emerald-300 inline-flex items-center gap-1 cursor-pointer"
            >
              <span>Layar Penuh</span>
            </button>
          </div>

          <!-- Viewport Toggle -->
          <div class="flex items-center justify-between bg-[#090d0b] p-1 rounded-xl border border-[#1f2e26] text-xs">
            <span class="text-[11px] text-gray-400 px-2">Ukuran Layar:</span>
            <div class="flex items-center gap-1">
              <button 
                type="button" 
                @click="previewDevice = 'desktop'"
                :class="[
                  'px-2.5 py-1 rounded-lg font-semibold flex items-center gap-1 transition',
                  previewDevice === 'desktop' ? 'bg-emerald-500/20 text-emerald-300 border border-emerald-500/30' : 'text-gray-400 hover:text-white'
                ]"
              >
                <Monitor class="w-3 h-3" />
                <span>Desktop</span>
              </button>
              <button 
                type="button" 
                @click="previewDevice = 'mobile'"
                :class="[
                  'px-2.5 py-1 rounded-lg font-semibold flex items-center gap-1 transition',
                  previewDevice === 'mobile' ? 'bg-emerald-500/20 text-emerald-300 border border-emerald-500/30' : 'text-gray-400 hover:text-white'
                ]"
              >
                <Smartphone class="w-3 h-3" />
                <span>Mobile</span>
              </button>
            </div>
          </div>

          <!-- Iframe Frame -->
          <div class="bg-[#0b0f0d] border border-[#1f2e26] rounded-xl overflow-hidden p-2 flex justify-center">
            <div 
              :class="[
                'transition-all duration-300 bg-[#0b0f0d] rounded-lg overflow-hidden border border-[#1f2e26]',
                previewDevice === 'mobile' ? 'w-[320px]' : 'w-full'
              ]"
            >
              <iframe 
                :srcdoc="renderedPreviewHtml" 
                class="w-full h-[460px] border-none bg-[#0b0f0d]" 
                sandbox="allow-same-origin allow-popups"
                title="Live Preview"
              ></iframe>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>

<style>
/* Quill Theme Overrides for Crystal Clear Readability */
.quill-dark-wrapper {
  background-color: #090d0b;
  border-radius: 0.75rem;
  overflow: hidden;
  border: 1px solid #1f2e26;
}

.quill-dark-wrapper .ql-toolbar.ql-snow {
  background-color: #0e1411;
  border: none;
  border-bottom: 1px solid #1f2e26;
  padding: 10px 14px;
}

.quill-dark-wrapper .ql-container.ql-snow {
  background-color: #090d0b;
  border: none;
  color: #f1f5f9;
  font-family: Arial, Arimo, Helvetica, sans-serif;
  font-size: 15px;
  line-height: 1.7;
}

/* Text editor content area */
.quill-dark-wrapper .ql-editor {
  min-height: 400px;
  color: #f1f5f9 !important;
  caret-color: #10b981;
  font-family: Arial, Arimo, Helvetica, sans-serif;
  padding: 18px 20px;
}

/* Ensure all paragraphs, spans, and headings are bright and visible */
.quill-dark-wrapper .ql-editor p,
.quill-dark-wrapper .ql-editor span,
.quill-dark-wrapper .ql-editor div,
.quill-dark-wrapper .ql-editor li {
  color: #e2e8f0;
  line-height: 1.7;
}

.quill-dark-wrapper .ql-editor h1 {
  color: #ffffff;
  font-size: 24px;
  font-weight: 800;
  margin-top: 18px;
  margin-bottom: 10px;
}

.quill-dark-wrapper .ql-editor h2 {
  color: #ffffff;
  font-size: 20px;
  font-weight: 700;
  margin-top: 16px;
  margin-bottom: 8px;
}

.quill-dark-wrapper .ql-editor h3 {
  color: #10b981;
  font-size: 16px;
  font-weight: 700;
  margin-top: 14px;
  margin-bottom: 6px;
}

.quill-dark-wrapper .ql-editor strong,
.quill-dark-wrapper .ql-editor b {
  color: #ffffff;
  font-weight: 700;
}

.quill-dark-wrapper .ql-editor a {
  color: #10b981;
  text-decoration: underline;
}

.quill-dark-wrapper .ql-editor blockquote {
  border-left: 3px solid #10b981;
  color: #94a3b8;
  padding-left: 14px;
  margin: 14px 0;
}

.quill-dark-wrapper .ql-editor ul,
.quill-dark-wrapper .ql-editor ol {
  padding-left: 20px;
  margin: 12px 0;
}

.quill-dark-wrapper .ql-editor.ql-blank::before {
  color: #64748b !important;
  font-style: italic;
  font-family: Arial, Arimo, Helvetica, sans-serif;
}

/* Toolbar icons */
.quill-dark-wrapper .ql-snow .ql-stroke {
  stroke: #94a3b8 !important;
}

.quill-dark-wrapper .ql-snow .ql-fill {
  fill: #94a3b8 !important;
}

.quill-dark-wrapper .ql-snow .ql-picker {
  color: #94a3b8 !important;
}

.quill-dark-wrapper .ql-snow.ql-toolbar button:hover .ql-stroke,
.quill-dark-wrapper .ql-snow.ql-toolbar button:focus .ql-stroke,
.quill-dark-wrapper .ql-snow.ql-toolbar button.ql-active .ql-stroke {
  stroke: #10b981 !important;
}

.quill-dark-wrapper .ql-snow.ql-toolbar button:hover .ql-fill,
.quill-dark-wrapper .ql-snow.ql-toolbar button:focus .ql-fill,
.quill-dark-wrapper .ql-snow.ql-toolbar button.ql-active .ql-fill {
  fill: #10b981 !important;
}

.quill-dark-wrapper .ql-snow .ql-picker-options {
  background-color: #121815 !important;
  border-color: #1f2e26 !important;
  padding: 6px !important;
}

.quill-dark-wrapper .ql-snow .ql-picker-item {
  color: #cbd5e1 !important;
}

.quill-dark-wrapper .ql-snow .ql-picker-item:hover,
.quill-dark-wrapper .ql-snow .ql-picker-item.ql-selected {
  color: #10b981 !important;
}
</style>
