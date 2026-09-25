<script setup>
import { ref, computed } from 'vue';
import { 
  FileText, 
  Code, 
  Eye, 
  Bot, 
  Layers, 
  Sparkles, 
  ChevronDown, 
  ChevronUp, 
  Search, 
  UploadCloud, 
  Paperclip, 
  Trash2,
  Plus,
  FileCode,
  Download,
  Check,
  Info,
  Monitor,
  Smartphone,
  Maximize2
} from '@lucide/vue';
import SpamScoreCard from './SpamScoreCard.vue';
import VisualBlockBuilder from './VisualBlockBuilder.vue';
import { EMAIL_PRESET_TEMPLATES } from '@/Utils/emailTemplates';
import Swal from 'sweetalert2';

const props = defineProps({
  form: {
    type: Object,
    required: true
  },
  selectedCategory: {
    type: String,
    default: 'research'
  },
  selectedTemplateId: {
    type: String,
    default: 'research_report'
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
  'selectTemplate',
  'reloadCategoryTemplate', 
  'openPromptModal', 
  'openPreviewModal'
]);

const categoryTemplates = computed(() => {
  return EMAIL_PRESET_TEMPLATES.filter(t => t.category === props.selectedCategory);
});

// Content Creation Mode: 'visual_builder' | 'import_html'
const contentMode = ref('visual_builder');

// Determine initial content mode based on existing content
if (props.form.body_content && (props.form.body_content.includes('<!DOCTYPE') || props.form.body_content.includes('<table role="presentation"'))) {
  contentMode.value = 'visual_builder';
}

const isStep2SourceDrawerOpen = ref(false);
const step2DrawerSearch = ref('');
const htmlFileInput = ref(null);
const importPreviewDevice = ref('desktop'); // 'desktop' | 'mobile'

const renderedLiveHtml = computed(() => {
  const raw = props.form.body_content || '';
  if (!raw.trim()) return '';
  return raw;
});

const filteredDrawerItems = computed(() => {
  if (!step2DrawerSearch.value) return props.categoryPublishedItems;
  const q = step2DrawerSearch.value.toLowerCase();
  return props.categoryPublishedItems.filter(item => 
    (item.title && item.title.toLowerCase().includes(q)) || 
    (item.excerpt && item.excerpt.toLowerCase().includes(q))
  );
});

// Switch content mode
const switchContentMode = (mode) => {
  if (mode === contentMode.value) return;
  contentMode.value = mode;
};

// Handle File HTML Upload (via client-side FileReader)
const triggerHtmlFilePicker = () => {
  if (htmlFileInput.value) {
    htmlFileInput.value.click();
  }
};

const onHtmlFileSelected = (event) => {
  const file = event.target.files?.[0];
  if (!file) return;

  if (!file.name.match(/\.(html|htm|txt)$/i)) {
    Swal.fire({
      icon: 'error',
      title: 'Format Berkas Salah',
      text: 'Harap pilih berkas dengan ekstensi .html atau .htm',
      background: '#121815',
      color: '#ffffff',
      confirmButtonColor: '#10b981'
    });
    event.target.value = '';
    return;
  }

  const reader = new FileReader();
  reader.onload = (e) => {
    const htmlString = e.target?.result;
    if (typeof htmlString === 'string') {
      props.form.body_content = htmlString;
      contentMode.value = 'import_html';

      Swal.fire({
        toast: true,
        position: 'top-end',
        icon: 'success',
        title: 'File HTML Berhasil Diimpor',
        text: `Berkas "${file.name}" (${Math.round(file.size / 1024)} KB) berhasil dimuat.`,
        showConfirmButton: false,
        timer: 3000,
        background: '#121815',
        color: '#ffffff'
      });
    }
  };
  reader.readAsText(file);
  event.target.value = '';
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

// Ref to VisualBlockBuilder component instance
const visualBuilderRef = ref(null);

const handleSelectPublication = (item) => {
  emit('selectPublication', item);
  if (visualBuilderRef.value?.loadPublication) {
    visualBuilderRef.value.loadPublication(item);
  }
};
</script>

<template>
  <div class="space-y-6">
    <!-- Hidden input for HTML file import -->
    <input 
      ref="htmlFileInput" 
      type="file" 
      accept=".html,.htm,.txt" 
      @change="onHtmlFileSelected" 
      class="hidden" 
    />

    <!-- Main Content Container: Full Width Clean Workspace -->
    <div class="space-y-5 w-full">
      
      <!-- Live Deliverability & Spam Score at Top -->
      <SpamScoreCard :spamReport="spamReport" />

      <!-- Mode Switcher Card: Visual Builder (Drag & Drop) vs Template HTML vs Import HTML -->
      <div class="bg-[#121815] border border-[#1f2e26] rounded-2xl p-4 shadow-xl space-y-3">
        <div class="flex items-center justify-between">
          <span class="text-[11px] font-bold uppercase tracking-wider text-emerald-400">Metode Pembuatan Konten</span>
          <div class="flex items-center gap-2">
            <button
              type="button"
              @click="emit('openPreviewModal')"
              class="text-xs text-emerald-400 hover:text-emerald-300 font-bold flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-emerald-500/10 border border-emerald-500/30 transition cursor-pointer"
            >
              <Eye class="w-3.5 h-3.5" />
              <span>Pratinjau Layar Penuh</span>
            </button>
          </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
          <!-- Mode 1: Drag & Drop Block Builder (Brevo Style) -->
          <button 
            type="button" 
            @click="switchContentMode('visual_builder')"
            :class="[
              'p-3 rounded-xl border text-left transition flex flex-col justify-between cursor-pointer',
              contentMode === 'visual_builder' 
                ? 'bg-emerald-500/10 border-emerald-500/40 text-white shadow-sm ring-1 ring-emerald-500/30' 
                : 'bg-[#090d0b] border-[#1f2e26] text-gray-400 hover:text-white hover:border-[#2f4438]'
            ]"
          >
            <div class="flex items-center justify-between mb-1.5">
              <div class="p-1.5 rounded-lg bg-emerald-500/10 text-emerald-400">
                <Sparkles class="w-4 h-4" />
              </div>
              <Check v-if="contentMode === 'visual_builder'" class="w-4 h-4 text-emerald-400" />
            </div>
            <div>
              <h5 class="text-xs font-bold text-gray-100">Drag & Drop Builder</h5>
              <p class="text-[10px] text-gray-400 mt-0.5 leading-snug">Pilih template dan edit setiap blok visual (teks, banner, tombol CTA, highlight emiten) secara langsung.</p>
            </div>
          </button>

          <!-- Mode 2: Impor / File HTML Baru -->
          <button 
            type="button" 
            @click="switchContentMode('import_html')"
            :class="[
              'p-3 rounded-xl border text-left transition flex flex-col justify-between cursor-pointer',
              contentMode === 'import_html' 
                ? 'bg-emerald-500/10 border-emerald-500/40 text-white shadow-sm ring-1 ring-emerald-500/30' 
                : 'bg-[#090d0b] border-[#1f2e26] text-gray-400 hover:text-white hover:border-[#2f4438]'
            ]"
          >
            <div class="flex items-center justify-between mb-1.5">
              <div class="p-1.5 rounded-lg bg-amber-500/10 text-amber-400">
                <FileCode class="w-4 h-4" />
              </div>
              <Check v-if="contentMode === 'import_html'" class="w-4 h-4 text-emerald-400" />
            </div>
            <div>
              <h5 class="text-xs font-bold text-gray-100">Impor / Custom HTML</h5>
              <p class="text-[10px] text-gray-400 mt-0.5 leading-snug">Upload berkas .html eksternal atau tulis kode HTML kustom mandiri.</p>
            </div>
          </button>
        </div>
      </div>

      <!-- Publication Data Drawer for Quick Fill (if items available) -->
      <div v-if="categoryPublishedItems.length > 0" class="bg-[#121815] border border-[#1f2e26] rounded-2xl p-3.5 shadow-xl space-y-2">
        <div class="flex items-center justify-between">
          <div class="flex items-center gap-2">
            <Layers class="w-4 h-4 text-emerald-400" />
            <span class="text-xs font-bold text-gray-200">Muat dari Publikasi Avenir:</span>
          </div>
          <button 
            type="button" 
            @click="isStep2SourceDrawerOpen = !isStep2SourceDrawerOpen"
            class="text-xs text-emerald-400 hover:text-emerald-300 font-semibold flex items-center gap-1 cursor-pointer"
          >
            <span>{{ isStep2SourceDrawerOpen ? 'Tutup' : 'Buka Pilihan (' + categoryPublishedItems.length + ' Item)' }}</span>
            <component :is="isStep2SourceDrawerOpen ? ChevronUp : ChevronDown" class="w-3 h-3" />
          </button>
        </div>

        <div v-if="isStep2SourceDrawerOpen" class="pt-2 border-t border-[#1f2e26] space-y-2">
          <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-2 max-h-40 overflow-y-auto pr-1 custom-scrollbar">
            <div 
              v-for="item in filteredDrawerItems" 
              :key="item.id || item.title"
              @click="handleSelectPublication(item)"
              class="p-2 rounded-lg bg-[#090d0b] border border-[#1f2e26] hover:border-emerald-500 text-left cursor-pointer group transition"
            >
              <span class="text-[9px] font-bold px-1.5 py-0.2 rounded bg-emerald-500/10 text-emerald-400 border border-emerald-500/20 font-mono mr-1.5">
                {{ item.typeBadge || 'RISET' }}
              </span>
              <span class="text-xs font-semibold text-gray-200 group-hover:text-white truncate">
                {{ item.title }}
              </span>
            </div>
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
            <span class="text-[11px] text-gray-400 font-mono">{{ (form.subject || '').length }} karakter</span>
          </div>
          <input 
            v-model="form.subject" 
            type="text" 
            placeholder="Contoh: [Riset Emiten] Analisis Valuasi & Target Harga Saham Terkini"
            class="w-full bg-[#090d0b] border border-[#1f2e26] rounded-xl px-3.5 py-2.5 text-xs text-white focus:outline-none focus:border-emerald-500 font-medium"
          />
        </div>
      </div>

      <!-- MAIN EDITOR AREA: Drag & Drop Visual Builder vs Side-by-Side Raw HTML & Live Preview -->
      <div v-if="contentMode === 'visual_builder'">
        <VisualBlockBuilder 
          ref="visualBuilderRef"
          :form="form" 
          :selectedCategory="selectedCategory"
          :selectedTemplateId="selectedTemplateId"
          :currentCategoryObject="currentCategoryObject" 
          @selectTemplate="(tpl) => emit('selectTemplate', tpl)"
          @openPreview="emit('openPreviewModal')"
        />
      </div>

      <!-- Alternative: Import / Raw HTML Editor with Side-by-Side Live Preview -->
      <div v-else class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
        
        <!-- Left Column: HTML Code Editor -->
        <div class="lg:col-span-6 bg-[#121815] border border-[#1f2e26] rounded-2xl p-4 sm:p-5 shadow-xl flex flex-col space-y-3.5">
          <!-- Top Editor Actions Bar -->
          <div class="flex items-center justify-between flex-wrap gap-2 pb-3 border-b border-[#1f2e26]">
            <div class="flex items-center gap-2">
              <Code class="w-4 h-4 text-amber-400" />
              <h4 class="text-xs sm:text-sm font-bold text-white">Editor Kode HTML Mandiri</h4>
            </div>

            <!-- Upload & AI Actions -->
            <div class="flex items-center gap-2">
              <button 
                type="button" 
                @click="triggerHtmlFilePicker"
                class="px-2.5 py-1.5 bg-[#090d0b] hover:bg-amber-500/10 text-amber-400 border border-amber-500/30 rounded-xl text-xs font-semibold flex items-center gap-1.5 transition cursor-pointer"
                title="Unggah berkas HTML"
              >
                <UploadCloud class="w-3.5 h-3.5" />
                <span class="hidden sm:inline">Unggah .html</span>
              </button>

              <button 
                type="button" 
                @click="emit('openPromptModal')"
                class="px-2.5 py-1.5 bg-emerald-500/10 hover:bg-emerald-500/20 text-emerald-400 border border-emerald-500/30 rounded-xl text-xs font-bold flex items-center gap-1.5 transition cursor-pointer"
              >
                <Bot class="w-3.5 h-3.5" />
                <span>Instruksi AI</span>
              </button>
            </div>
          </div>

          <!-- Variable Tags & Character Counter -->
          <div class="flex flex-wrap items-center justify-between gap-2 text-[11px] text-gray-400">
            <div class="flex items-center gap-1.5 flex-wrap">
              <span>Variabel:</span>
              <button 
                type="button" 
                @click="props.form.body_content = (props.form.body_content || '') + ' {{name}}'"
                class="px-2 py-0.5 rounded bg-emerald-500/10 text-emerald-400 border border-emerald-500/20 text-[10px] font-mono hover:bg-emerald-500/20 cursor-pointer"
                title="Nama Penerima"
              >
                + &#123;&#123;name&#125;&#125;
              </button>
              <button 
                type="button" 
                @click="props.form.body_content = (props.form.body_content || '') + ' {{email}}'"
                class="px-2 py-0.5 rounded bg-sky-500/10 text-sky-400 border border-sky-500/20 text-[10px] font-mono hover:bg-sky-500/20 cursor-pointer"
                title="Email Penerima"
              >
                + &#123;&#123;email&#125;&#125;
              </button>
            </div>
            <span class="font-mono text-[10px] text-gray-500">{{ (props.form.body_content || '').length }} karakter</span>
          </div>

          <!-- Raw HTML Textarea with Dark Obsidian IDE Look -->
          <div class="flex-1">
            <textarea 
              v-model="form.body_content" 
              rows="22"
              placeholder="<!DOCTYPE html>&#10;<html>&#10;  <head>...</head>&#10;  <body>&#10;    <!-- Ketik atau paste kode HTML email di sini -->&#10;  </body>&#10;</html>"
              class="w-full bg-[#090d0b] border border-[#1f2e26] rounded-xl p-3.5 text-xs text-emerald-400 font-mono focus:outline-none focus:border-emerald-500 leading-relaxed shadow-inner custom-scrollbar resize-y min-h-[480px]"
            ></textarea>
          </div>
        </div>

        <!-- Right Column: Visual Live Preview Frame -->
        <div class="lg:col-span-6 bg-[#121815] border border-[#1f2e26] rounded-2xl p-4 sm:p-5 shadow-xl flex flex-col space-y-3.5">
          <!-- Top Preview Header Bar -->
          <div class="flex items-center justify-between flex-wrap gap-2 pb-3 border-b border-[#1f2e26]">
            <div class="flex items-center gap-2">
              <Eye class="w-4 h-4 text-emerald-400" />
              <h4 class="text-xs sm:text-sm font-bold text-white">Visual Live Preview</h4>
              <span class="inline-flex items-center gap-1 text-[10px] px-2 py-0.5 rounded-full bg-emerald-500/10 text-emerald-400 border border-emerald-500/20 font-mono">
                <span class="w-1.5 h-1.5 rounded-full bg-emerald-400 animate-pulse"></span>
                Realtime
              </span>
            </div>

            <!-- Device Switcher & Fullscreen Action -->
            <div class="flex items-center gap-2">
              <div class="flex items-center bg-[#090d0b] p-0.5 rounded-xl border border-[#1f2e26]">
                <button
                  type="button"
                  @click="importPreviewDevice = 'desktop'"
                  :class="[
                    'p-1.5 rounded-lg text-xs font-semibold transition cursor-pointer',
                    importPreviewDevice === 'desktop' ? 'bg-emerald-500/20 text-emerald-300 border border-emerald-500/30' : 'text-gray-400 hover:text-white'
                  ]"
                  title="Tampilan Desktop"
                >
                  <Monitor class="w-3.5 h-3.5" />
                </button>
                <button
                  type="button"
                  @click="importPreviewDevice = 'mobile'"
                  :class="[
                    'p-1.5 rounded-lg text-xs font-semibold transition cursor-pointer',
                    importPreviewDevice === 'mobile' ? 'bg-emerald-500/20 text-emerald-300 border border-emerald-500/30' : 'text-gray-400 hover:text-white'
                  ]"
                  title="Tampilan Ponsel (Mobile)"
                >
                  <Smartphone class="w-3.5 h-3.5" />
                </button>
              </div>

              <button
                type="button"
                @click="emit('openPreviewModal')"
                class="p-1.5 text-gray-400 hover:text-white rounded-xl bg-[#090d0b] border border-[#1f2e26] hover:border-emerald-500/40 transition cursor-pointer"
                title="Pratinjau Layar Penuh"
              >
                <Maximize2 class="w-3.5 h-3.5" />
              </button>
            </div>
          </div>

          <!-- Canvas Container with Dotted Grid Pattern -->
          <div 
            class="flex-1 min-h-[480px] bg-[#060a08] border border-[#1f2e26] rounded-xl p-3 sm:p-4 flex justify-center items-start overflow-y-auto max-h-[640px] custom-scrollbar"
            style="background-image: radial-gradient(#1f2e26 1.5px, transparent 1.5px); background-size: 16px 16px;"
          >
            <!-- Rendered Iframe if content exists -->
            <div 
              v-if="renderedLiveHtml"
              :class="[
                'transition-all duration-200 bg-white rounded-xl shadow-2xl overflow-hidden border border-slate-700/50 w-full',
                importPreviewDevice === 'mobile' ? 'max-w-[360px] my-2' : 'max-w-[620px]'
              ]"
            >
              <iframe 
                :srcdoc="renderedLiveHtml" 
                class="w-full h-[540px] border-0 bg-white"
                sandbox="allow-popups allow-same-origin"
                title="Live HTML Preview"
              ></iframe>
            </div>

            <!-- Empty State Placeholder -->
            <div 
              v-else 
              class="h-[480px] w-full flex flex-col items-center justify-center text-center p-6 space-y-3"
            >
              <div class="p-3.5 rounded-2xl bg-[#121815] border border-[#1f2e26] text-gray-500">
                <Code class="w-8 h-8 text-gray-600" />
              </div>
              <div class="space-y-1 max-w-xs">
                <h5 class="text-xs font-bold text-gray-300">Pratinjau Live Masih Kosong</h5>
                <p class="text-[11px] text-gray-500 leading-relaxed">
                  Ketik atau tempel kode HTML di editor sebelah kiri untuk melihat hasil render visual secara langsung.
                </p>
              </div>
              <button 
                type="button" 
                @click="triggerHtmlFilePicker"
                class="px-3 py-1.5 bg-emerald-500/10 hover:bg-emerald-500/20 text-emerald-400 border border-emerald-500/30 rounded-xl text-xs font-semibold flex items-center gap-1.5 transition cursor-pointer"
              >
                <UploadCloud class="w-3.5 h-3.5" />
                <span>Unggah File HTML</span>
              </button>
            </div>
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
              class="p-1 text-gray-400 hover:text-rose-400 transition cursor-pointer"
            >
              <Trash2 class="w-3.5 h-3.5" />
            </button>
          </div>
        </div>
      </div>

    </div>
  </div>
</template>

<style>
.quill-dark-wrapper .ql-toolbar.ql-snow {
  background-color: #090d0b;
  border-color: #1f2e26;
  border-top-left-radius: 0.75rem;
  border-top-right-radius: 0.75rem;
  padding: 0.75rem;
}
.quill-dark-wrapper .ql-toolbar.ql-snow .ql-stroke {
  stroke: #94a3b8;
}
.quill-dark-wrapper .ql-toolbar.ql-snow .ql-fill {
  fill: #94a3b8;
}
.quill-dark-wrapper .ql-toolbar.ql-snow .ql-picker {
  color: #94a3b8;
}
.quill-dark-wrapper .ql-toolbar.ql-snow .ql-picker-options {
  background-color: #121815;
  border-color: #1f2e26;
}
.quill-dark-wrapper .ql-container.ql-snow {
  background-color: #090d0b;
  border-color: #1f2e26;
  border-bottom-left-radius: 0.75rem;
  border-bottom-right-radius: 0.75rem;
  font-family: ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
  font-size: 0.875rem;
  color: #f1f5f9;
}
.quill-dark-wrapper .ql-editor {
  min-height: 420px;
  line-height: 1.65;
}
.quill-dark-wrapper .ql-editor.ql-blank::before {
  color: #64748b;
  font-style: normal;
}
</style>
