<script setup>
import { ref, watch } from 'vue';
import { Head, useForm, Link } from '@inertiajs/vue3';
import MitraLayout from '@/Layouts/MitraLayout.vue';
import { 
  Save, ChevronLeft, Image as ImageIcon, Info, Table, Target, 
  AlertTriangle, Minus, Eye, Trash2, RotateCcw, RotateCw, FileText
} from '@lucide/vue';
import { QuillEditor } from '@vueup/vue-quill';
import '@vueup/vue-quill/dist/vue-quill.snow.css';
import SeoFormAccordion from '@/Components/Admin/SeoFormAccordion.vue';

const props = defineProps({
  article: {
    type: Object,
    default: null
  }
});

const isEdit = !!props.article;

const form = useForm({
  _method: isEdit ? 'PUT' : 'POST',
  title: props.article?.title || '',
  category: props.article?.category || 'Edukasi',
  badge: props.article?.badge || '',
  excerpt: props.article?.excerpt || '',
  content: props.article?.content || '',
  is_paid: props.article?.is_paid ? true : false,
  status: props.article?.status === 'draft' ? 'draft' : 'pending_approval',
  image: '',
  seo_title: props.article?.seo_title || '',
  meta_description: props.article?.meta_description || '',
  seo_keywords: props.article?.seo_keywords || '',
  canonical_url: props.article?.canonical_url || '',
  og_title: props.article?.og_title || '',
  og_description: props.article?.og_description || '',
  og_image: props.article?.og_image || '',
  schema_type: props.article?.schema_type || 'Article',
  structured_data: props.article?.structured_data || ''
});

const localContent = ref(form.content);

watch(localContent, (newVal) => {
  form.content = newVal;
});

watch(() => form.content, (newVal) => {
  if (localContent.value !== newVal) {
    localContent.value = newVal;
  }
});

const imagePreview = ref(props.article?.cover_image || null);
const isDragging = ref(false);

const handleImageChange = (e) => {
  const file = e.target.files[0];
  if (file) {
    form.image = file;
    imagePreview.value = URL.createObjectURL(file);
  }
};

const handleDrop = (e) => {
  isDragging.value = false;
  const file = e.dataTransfer.files[0];
  if (file && file.type.startsWith('image/')) {
    form.image = file;
    imagePreview.value = URL.createObjectURL(file);
  }
};

const submitWithStatus = (targetStatus) => {
  form.status = targetStatus;
  if (isEdit) {
    form.post(route('mitra.articles.update', props.article.id), {
      forceFormData: true,
      preserveScroll: true
    });
  } else {
    form.post(route('mitra.articles.store'), {
      forceFormData: true
    });
  }
};

const handlePreview = () => {
  const previewWindow = window.open('', '_blank');
  if (previewWindow) {
    previewWindow.document.write(`
      <html>
        <head>
          <title>Pratinjau Riset - ${form.title || 'Tanpa Judul'}</title>
          <script src="https://cdn.tailwindcss.com"><\/script>
          <style>body { background: #090b0a; color: #f8fafc; font-family: system-ui, sans-serif; padding: 2rem; }</style>
        </head>
        <body class="max-w-4xl mx-auto space-y-6">
          <div class="border-b border-emerald-900/50 pb-4">
            <span class="text-xs font-bold text-emerald-400 uppercase tracking-widest">[Pratinjau Artikel Riset Mitra]</span>
            <h1 class="text-3xl font-extrabold text-white mt-2">${form.title || 'Judul Riset...'}</h1>
            <p class="text-sm text-slate-400 mt-2 italic">${form.excerpt || ''}</p>
          </div>
          <div class="prose prose-invert max-w-none leading-relaxed">${localContent.value || '<p class="text-slate-500 italic">Belum ada isi konten...</p>'}</div>
        </body>
      </html>
    `);
  }
};

const quillInstance = ref(null);
const editorImageInputRef = ref(null);
const isUploadingEditorImage = ref(false);

const quillModules = {
  toolbar: [
    [{ header: [1, 2, 3, 4, 5, 6, false] }],
    ['bold', 'italic', 'underline', 'strike'],
    [{ color: [] }, { background: [] }],
    [{ align: [] }],
    [{ list: 'ordered' }, { list: 'bullet' }],
    [{ indent: '-1' }, { indent: '+1' }],
    ['blockquote', 'code-block'],
    ['link', 'image'],
    ['clean']
  ]
};

const onEditorReady = (quill) => {
  quillInstance.value = quill;
  const toolbar = quill.getModule('toolbar');
  if (toolbar) {
    toolbar.addHandler('image', () => {
      editorImageInputRef.value?.click();
    });
  }
};

const handleUndo = () => {
  if (quillInstance.value?.history) {
    quillInstance.value.history.undo();
  }
};

const handleRedo = () => {
  if (quillInstance.value?.history) {
    quillInstance.value.history.redo();
  }
};

const handleEditorImageChange = async (e) => {
  const file = e.target.files[0];
  if (!file) return;

  isUploadingEditorImage.value = true;
  try {
    const formData = new FormData();
    formData.append('image', file);
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content ?? '';

    const res = await fetch(route('mitra.articles.upload-image'), {
      method: 'POST',
      headers: {
        'X-CSRF-TOKEN': csrfToken,
        'Accept': 'application/json',
      },
      body: formData,
    });

    const data = await res.json();
    if (data.url) {
      insertImageToQuill(data.url);
    }
  } catch (err) {
    console.error('Upload error, using base64 fallback:', err);
    const reader = new FileReader();
    reader.onload = (evt) => {
      insertImageToQuill(evt.target.result);
    };
    reader.readAsDataURL(file);
  } finally {
    isUploadingEditorImage.value = false;
    e.target.value = '';
  }
};

const insertImageToQuill = (url) => {
  const imageSnippet = `<p class="my-4 text-center"><img src="${url}" alt="Grafik Riset Saham" class="max-w-full rounded-xl border border-slate-300 shadow-md inline-block" /><br/><em class="text-xs text-slate-500 mt-1 inline-block">Sumber: Data Riset / Olahan Analis</em></p>`;
  
  if (quillInstance.value) {
    const range = quillInstance.value.getSelection(true) || { index: quillInstance.value.getLength() };
    quillInstance.value.clipboard.dangerouslyPasteHTML(range.index, imageSnippet);
    quillInstance.value.setSelection(range.index + 1);
  } else {
    localContent.value = (localContent.value || '') + '\n' + imageSnippet;
  }
};

const insertHtmlSnippet = (snippetHtml) => {
  if (quillInstance.value) {
    const range = quillInstance.value.getSelection(true) || { index: quillInstance.value.getLength() };
    quillInstance.value.clipboard.dangerouslyPasteHTML(range.index, snippetHtml);
    quillInstance.value.setSelection(range.index + 1);
  } else {
    localContent.value = (localContent.value || '') + '\n' + snippetHtml;
  }
};

const insertValuationTable = () => {
  const tableHtml = `
<table class="w-full text-sm border-collapse my-6 border border-slate-200 bg-white rounded-xl overflow-hidden shadow-sm">
  <thead>
    <tr class="bg-slate-100 text-slate-800 font-bold border-b border-slate-200">
      <th class="p-3 text-left">Metrik Keuangan / Valuasi</th>
      <th class="p-3 text-right">2023A</th>
      <th class="p-3 text-right">2024A</th>
      <th class="p-3 text-right">2025F</th>
      <th class="p-3 text-right">2026F</th>
    </tr>
  </thead>
  <tbody class="divide-y divide-slate-100 text-slate-700">
    <tr>
      <td class="p-3 font-medium">Pendapatan (Rp Miliar)</td>
      <td class="p-3 text-right">12.500</td>
      <td class="p-3 text-right">14.200</td>
      <td class="p-3 text-right">16.800</td>
      <td class="p-3 text-right">19.500</td>
    </tr>
    <tr>
      <td class="p-3 font-medium">Laba Bersih (Rp Miliar)</td>
      <td class="p-3 text-right">1.800</td>
      <td class="p-3 text-right">2.100</td>
      <td class="p-3 text-right">2.650</td>
      <td class="p-3 text-right">3.100</td>
    </tr>
    <tr>
      <td class="p-3 font-medium">EPS (Rp)</td>
      <td class="p-3 text-right">180</td>
      <td class="p-3 text-right">210</td>
      <td class="p-3 text-right">265</td>
      <td class="p-3 text-right">310</td>
    </tr>
    <tr>
      <td class="p-3 font-medium">P/E Ratio (x)</td>
      <td class="p-3 text-right font-bold text-emerald-600">15,2x</td>
      <td class="p-3 text-right font-bold text-emerald-600">13,1x</td>
      <td class="p-3 text-right font-bold text-emerald-600">10,4x</td>
      <td class="p-3 text-right font-bold text-emerald-600">8,9x</td>
    </tr>
    <tr>
      <td class="p-3 font-medium">ROE (%)</td>
      <td class="p-3 text-right">18,5%</td>
      <td class="p-3 text-right">19,2%</td>
      <td class="p-3 text-right">21,0%</td>
      <td class="p-3 text-right">22,4%</td>
    </tr>
  </tbody>
</table>
<p></p>
  `;
  insertHtmlSnippet(tableHtml);
};

const insertTargetPriceBox = () => {
  const thesisHtml = `
<div class="my-6 p-5 rounded-2xl border border-emerald-300 bg-emerald-50 text-slate-800 shadow-sm">
  <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
    <span class="text-xs font-black uppercase px-3 py-1 rounded-lg bg-emerald-600 text-white tracking-wider">REKOMENDASI: BUY</span>
    <span class="text-sm font-extrabold text-emerald-700">Target Price: Rp 4.500 (+25% Upside)</span>
  </div>
  <p class="text-sm font-bold text-slate-900 mb-1">Tesis Utama Investasi:</p>
  <ul class="text-xs text-slate-700 space-y-1.5 list-disc pl-5">
    <li>Pertumbuhan pendapatan konsisten didorong perluasan pangsa pasar dan efisiensi operasional.</li>
    <li>Valuasi relatif menarik dengan potensi ekspansi Multiple P/E menuju rata-rata 5 tahun.</li>
    <li>Neraca keuangan sehat dengan rasio Net Debt to Equity tetap berada di bawah 0,5x.</li>
  </ul>
</div>
<p></p>
  `;
  insertHtmlSnippet(thesisHtml);
};

const insertRiskBox = () => {
  const riskHtml = `
<div class="my-6 p-5 rounded-2xl border border-rose-300 bg-rose-50 text-rose-900 shadow-sm">
  <strong class="font-extrabold text-rose-700 text-sm block mb-1">⚠️ Risiko Utama Investasi:</strong>
  <ul class="text-xs text-rose-800 space-y-1 list-disc pl-5">
    <li>Volatilitas harga komoditas utama dan nilai tukar mata uang asing.</li>
    <li>Potensi perlambatan permintaan di pasar domestik maupun global.</li>
    <li>Perubahan regulasi tarif perpajakan atau kebijakan pemerintah sektor terkait.</li>
  </ul>
</div>
<p></p>
  `;
  insertHtmlSnippet(riskHtml);
};

const insertDivider = () => {
  const hrHtml = `<hr class="my-8 border-t border-slate-300" /><p></p>`;
  insertHtmlSnippet(hrHtml);
};
</script>

<template>
  <Head :title="isEdit ? 'Edit Artikel' : 'Tambah Artikel'" />

  <MitraLayout>
    <div class="space-y-6 pb-12">
      <!-- Header Bar & Quick Info -->
      <div class="flex flex-wrap items-center justify-between gap-4">
        <div class="flex items-center gap-3">
          <Link :href="route('mitra.articles.index')" class="p-2 bg-[#121614] border border-emerald-950/25 hover:bg-[#090b0a] rounded-xl text-slate-400 hover:text-slate-200 transition-colors">
            <ChevronLeft class="w-5 h-5" />
          </Link>
          <div>
            <h2 class="text-2xl font-extrabold tracking-tight text-white flex items-center gap-2">
              <FileText class="w-6 h-6 text-emerald-400" />
              {{ isEdit ? 'Edit Artikel Riset Mitra' : 'Buat Artikel Riset Baru' }}
            </h2>
            <p class="text-xs text-slate-400 mt-0.5">Editor dokumen artikel riset ekuitas gaya WordPress / Classic Editor.</p>
          </div>
        </div>

        <!-- Action Control Buttons Top Right (Like WordPress / Classic Editor) -->
        <div class="flex flex-wrap items-center gap-2">
          <Link 
            :href="route('mitra.articles.index')" 
            class="px-4 py-2 bg-rose-600/90 hover:bg-rose-700 text-xs font-bold text-white rounded-lg shadow-md transition-all flex items-center gap-1.5"
          >
            <Trash2 class="w-3.5 h-3.5" />
            Batal
          </Link>

          <button 
            type="button" 
            @click="handlePreview"
            class="px-4 py-2 bg-white hover:bg-slate-100 text-xs font-bold text-slate-800 rounded-lg shadow-md transition-all flex items-center gap-1.5 border border-slate-300 cursor-pointer"
          >
            <Eye class="w-3.5 h-3.5 text-slate-600" />
            Pratinjau
          </button>

          <button 
            type="button" 
            @click="submitWithStatus('draft')"
            :disabled="form.processing"
            class="px-4 py-2 bg-sky-500 hover:bg-sky-600 text-xs font-bold text-white rounded-lg shadow-md shadow-sky-500/20 transition-all flex items-center gap-1.5 cursor-pointer disabled:opacity-50"
          >
            <Save class="w-3.5 h-3.5" />
            Simpan Draft
          </button>

          <button 
            type="button" 
            @click="submitWithStatus('pending_approval')"
            :disabled="form.processing"
            class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-xs font-bold text-white rounded-lg shadow-md shadow-emerald-600/20 transition-all flex items-center gap-1.5 cursor-pointer disabled:opacity-50"
          >
            <Save class="w-4 h-4" />
            {{ isEdit ? 'Perbarui & Ajukan' : 'Kirim & Ajukan Approval' }}
          </button>
        </div>
      </div>

      <!-- Info Banner Approval -->
      <div class="p-3.5 bg-amber-500/10 border border-amber-500/30 rounded-xl flex items-start gap-3 text-amber-300 text-xs leading-relaxed">
        <Info class="w-4 h-4 shrink-0 text-amber-400 mt-0.5" />
        <div>
          <strong class="font-bold text-amber-200">Alur Pengajuan Mitra:</strong> Artikel akan disimpan dengan status <strong>Menunggu Approval</strong> untuk direview dan disetujui oleh Tim Internal Avenir sebelum terbit ke publik.
        </div>
      </div>

      <!-- Main Document Editor Paper Container (WordPress Classic Canvas Style) -->
      <div class="bg-white rounded-2xl shadow-2xl border border-slate-200 overflow-hidden text-slate-900">
        
        <!-- Document Title Input (Embedded on Paper Header) -->
        <div class="p-6 md:p-8 border-b border-slate-200 bg-slate-50/50">
          <input 
            v-model="form.title"
            type="text" 
            required
            class="w-full bg-transparent text-2xl md:text-3xl font-extrabold text-slate-900 placeholder-slate-400 focus:outline-none transition-all border-b-2 border-transparent focus:border-emerald-500 pb-2"
            placeholder="Tuliskan Judul Riset / Headline Artikel di Sini..."
          />
          <div v-if="form.errors.title" class="text-xs text-rose-600 font-semibold mt-1">{{ form.errors.title }}</div>

          <!-- Category, Badge & Premium Meta Bar -->
          <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mt-6 pt-4 border-t border-slate-200/80">
            <div>
              <label class="text-[11px] font-bold text-slate-500 uppercase tracking-wider block mb-1">Kategori</label>
              <input 
                v-model="form.category"
                type="text" 
                class="w-full bg-white border border-slate-300 rounded-lg px-3 py-1.5 text-xs text-slate-800 focus:outline-none focus:border-emerald-500"
                placeholder="Edukasi, Market Insight, Stock Pick"
              />
            </div>
            <div>
              <label class="text-[11px] font-bold text-slate-500 uppercase tracking-wider block mb-1">Badge (Opsional)</label>
              <input 
                v-model="form.badge"
                type="text" 
                class="w-full bg-white border border-slate-300 rounded-lg px-3 py-1.5 text-xs text-slate-800 focus:outline-none focus:border-emerald-500"
                placeholder="Hot, Trending, Info"
              />
            </div>
            <div class="flex items-end">
              <label class="flex items-center gap-2 cursor-pointer bg-slate-100 border border-slate-300 px-3 py-2 rounded-lg w-full">
                <input type="checkbox" v-model="form.is_paid" class="w-4 h-4 rounded text-emerald-600 focus:ring-emerald-500 bg-white border-slate-400" />
                <span class="text-xs font-semibold text-slate-800">Artikel PREMIUM (Terkunci)</span>
              </label>
            </div>
          </div>
        </div>

        <!-- Excerpt Input -->
        <div class="px-6 md:px-8 py-4 bg-slate-50/30 border-b border-slate-200">
          <label class="text-[11px] font-bold text-slate-500 uppercase tracking-wider block mb-1">Ringkasan Singkat (Excerpt)</label>
          <textarea 
            v-model="form.excerpt"
            rows="2"
            class="w-full bg-white border border-slate-300 rounded-lg px-3 py-2 text-xs text-slate-800 focus:outline-none focus:border-emerald-500 resize-none"
            placeholder="Ringkasan 2-3 kalimat mengenai tesis riset ini..."
          ></textarea>
        </div>

        <!-- Cover Image Section -->
        <div class="px-6 md:px-8 py-4 bg-slate-50/20 border-b border-slate-200">
          <label class="text-[11px] font-bold text-slate-500 uppercase tracking-wider block mb-1">Cover Image Artikel</label>
          <div 
            @dragover.prevent="isDragging = true"
            @dragleave.prevent="isDragging = false"
            @drop.prevent="handleDrop"
            :class="[
              isDragging ? 'border-emerald-500 bg-emerald-50' : 'border-slate-300 bg-slate-50',
              'border-2 border-dashed rounded-xl p-3 flex flex-col items-center justify-center text-center cursor-pointer transition-all relative min-h-[90px]'
            ]"
          >
            <input 
              type="file" 
              class="absolute inset-0 w-full h-full opacity-0 cursor-pointer" 
              accept="image/*"
              @change="handleImageChange"
            />
            <div v-if="imagePreview" class="relative max-h-[80px] rounded overflow-hidden">
              <img :src="imagePreview" alt="Cover Preview" class="max-h-[80px] object-contain" />
            </div>
            <div v-else class="flex items-center gap-2 text-slate-600">
              <ImageIcon class="w-4 h-4 text-emerald-600" />
              <span class="text-xs font-semibold">Klik atau Drag Cover Image ke sini (Maks 5MB)</span>
            </div>
          </div>
        </div>

        <!-- Equity Research Fast Toolstrip (Classic WordPress Tool Button Style) -->
        <div class="px-6 md:px-8 py-2.5 bg-slate-100 border-b border-slate-200 flex flex-wrap items-center gap-2">
          <span class="text-[11px] font-bold text-slate-600 uppercase tracking-wider pr-1">Sisipkan Sisipan Riset:</span>

          <!-- Undo & Redo -->
          <button type="button" @click="handleUndo" class="p-1.5 bg-white border border-slate-300 rounded hover:bg-slate-50 text-slate-700" title="Undo (Urungkan)">
            <RotateCcw class="w-3.5 h-3.5" />
          </button>
          <button type="button" @click="handleRedo" class="p-1.5 bg-white border border-slate-300 rounded hover:bg-slate-50 text-slate-700" title="Redo (Ulangi)">
            <RotateCw class="w-3.5 h-3.5" />
          </button>

          <span class="h-4 w-px bg-slate-300 mx-1"></span>

          <!-- Image File Upload -->
          <input 
            type="file" 
            ref="editorImageInputRef" 
            accept="image/*" 
            class="hidden" 
            @change="handleEditorImageChange" 
          />
          <button 
            type="button" 
            @click="editorImageInputRef?.click()" 
            :disabled="isUploadingEditorImage"
            class="px-2.5 py-1 bg-white hover:bg-emerald-50 border border-emerald-300 rounded text-xs font-semibold text-emerald-700 flex items-center gap-1.5 transition-all cursor-pointer disabled:opacity-50"
            title="Unggah Gambar / Grafik Riset ke Sela-Sela Tulisan"
          >
            <ImageIcon class="w-3.5 h-3.5 text-emerald-600" />
            {{ isUploadingEditorImage ? 'Uploading...' : 'Sisipkan Gambar/Grafik' }}
          </button>

          <!-- Insert Valuation Table -->
          <button 
            type="button" 
            @click="insertValuationTable" 
            class="px-2.5 py-1 bg-white hover:bg-slate-50 border border-slate-300 rounded text-xs font-semibold text-slate-700 flex items-center gap-1.5 transition-all cursor-pointer"
            title="Sisipkan Tabel Keuangan / Valuasi Saham"
          >
            <Table class="w-3.5 h-3.5 text-slate-600" />
            Tabel Valuasi
          </button>

          <!-- Insert Target Price Box -->
          <button 
            type="button" 
            @click="insertTargetPriceBox" 
            class="px-2.5 py-1 bg-white hover:bg-emerald-50 border border-emerald-300 rounded text-xs font-semibold text-emerald-800 flex items-center gap-1.5 transition-all cursor-pointer"
            title="Sisipkan Box Tesis & Target Price Rekomendasi"
          >
            <Target class="w-3.5 h-3.5 text-emerald-600" />
            Target Price & Tesis
          </button>

          <!-- Insert Risk Box -->
          <button 
            type="button" 
            @click="insertRiskBox" 
            class="px-2.5 py-1 bg-white hover:bg-rose-50 border border-rose-300 rounded text-xs font-semibold text-rose-800 flex items-center gap-1.5 transition-all cursor-pointer"
            title="Sisipkan Box Catatan Risiko Utama"
          >
            <AlertTriangle class="w-3.5 h-3.5 text-rose-600" />
            Box Catatan Risiko
          </button>

          <!-- Insert HR Divider -->
          <button 
            type="button" 
            @click="insertDivider" 
            class="px-2.5 py-1 bg-white hover:bg-slate-50 border border-slate-300 rounded text-xs font-semibold text-slate-700 flex items-center gap-1.5 transition-all cursor-pointer"
            title="Sisipkan Garis Pembatas Bab"
          >
            <Minus class="w-3.5 h-3.5" />
            Garis Pembatas
          </button>
        </div>

        <!-- Classic WYSIWYG Editor Paper Canvas -->
        <div class="quill-paper-wrapper min-h-[500px]">
          <QuillEditor 
            theme="snow" 
            v-model:content="localContent" 
            contentType="html"
            :modules="quillModules"
            @ready="onEditorReady"
            style="min-height: 500px; color: #1e293b;" 
          />
        </div>
      </div>

      <!-- Section Optimasi SEO & Meta Tags (10 Kolom SEO Standard) -->
      <div class="bg-[#121614] border border-emerald-950/30 rounded-2xl p-6">
        <SeoFormAccordion 
          :form="form" 
          :default-title="form.title" 
          :default-excerpt="form.excerpt" 
          :default-image="imagePreview" 
          content-type="Article" 
        />
      </div>

    </div>
  </MitraLayout>
</template>

<style>
/* Classic WordPress / Ghost Light Document Styling for Quill Editor */
.quill-paper-wrapper .ql-toolbar {
  background: #f8fafc !important;
  border: none !important;
  border-bottom: 1px solid #e2e8f0 !important;
  padding: 8px 16px !important;
}

.quill-paper-wrapper .ql-container {
  border: none !important;
  font-family: Georgia, Cambria, "Times New Roman", Times, serif !important;
  font-size: 16px !important;
  line-height: 1.8 !important;
  background: #ffffff !important;
}

.quill-paper-wrapper .ql-editor {
  min-height: 500px;
  color: #1e293b !important;
  padding: 32px !important;
}

.quill-paper-wrapper .ql-editor.ql-blank::before {
  color: #94a3b8 !important;
  font-style: italic !important;
}

.quill-paper-wrapper .ql-editor p {
  margin-bottom: 1.25rem;
}

.quill-paper-wrapper .ql-editor h1,
.quill-paper-wrapper .ql-editor h2,
.quill-paper-wrapper .ql-editor h3,
.quill-paper-wrapper .ql-editor h4 {
  font-family: system-ui, -apple-system, sans-serif !important;
  color: #0f172a !important;
  font-weight: 800 !important;
  margin-top: 2rem !important;
  margin-bottom: 1rem !important;
}

.quill-paper-wrapper .ql-stroke {
  stroke: #475569 !important;
}

.quill-paper-wrapper .ql-fill {
  fill: #475569 !important;
}

.quill-paper-wrapper .ql-picker {
  color: #334155 !important;
}

.quill-paper-wrapper .ql-picker-options {
  background-color: #ffffff !important;
  border: 1px solid #cbd5e1 !important;
  border-radius: 8px !important;
  box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1) !important;
}

.quill-paper-wrapper .ql-active .ql-stroke {
  stroke: #059669 !important;
}

.quill-paper-wrapper .ql-active .ql-fill {
  fill: #059669 !important;
}

.quill-paper-wrapper .ql-active {
  color: #059669 !important;
}
</style>
