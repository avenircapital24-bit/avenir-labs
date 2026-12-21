<script setup>
import { ref, computed, watch, onMounted, onUnmounted } from 'vue';
import { Head, useForm, Link, usePage } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { 
  Save, ChevronLeft, Image as ImageIcon, Eye, FileCode, CheckCircle, Info,
  Table, Target, AlertTriangle, Code, Minus, Maximize2, Minimize2, BarChart3, X, Check, Trash2,
  AlignLeft, AlignCenter, AlignRight, RotateCw, Crop
} from '@lucide/vue';
import { QuillEditor } from '@vueup/vue-quill';
import Quill from 'quill';
import '@vueup/vue-quill/dist/vue-quill.snow.css';
import QuillBetterTable from 'quill-better-table';
import 'quill-better-table/dist/quill-better-table.css';

import Cropper from 'cropperjs';
import 'cropperjs/dist/cropper.css';

try {
  if (Quill && typeof Quill.register === 'function') {
    Quill.register({
      'modules/better-table': QuillBetterTable
    }, true);
  }
} catch (e) {}

import SeoFormAccordion from '@/Components/Admin/SeoFormAccordion.vue';
import Swal from 'sweetalert2';

const props = defineProps({
  article: {
    type: Object,
    default: null
  },
  categoryOptions: {
    type: Array,
    default: () => [
      'Analisis Saham',
      'Makro & Ekonomi',
      'Sektor & Industri',
      'Edukasi',
      'Strategi Investasi',
      'Aksi Korporasi',
      'Market Insight',
    ]
  }
});

const isEdit = !!props.article;

const isLegacyCategory = computed(() => {
  const current = String(props.article?.category || '').trim();
  return Boolean(current && !props.categoryOptions.includes(current));
});

const normalizeStatus = (raw) => {
  if (!raw) return 'published';
  if (raw === 'pending' || raw === 'menunggu_approval') return 'pending_approval';
  return raw;
};

const form = useForm({
  _method: isEdit ? 'PUT' : 'POST',
  title: props.article?.title || '',
  category: props.article?.category || 'Edukasi',
  primary_ticker: props.article?.primary_ticker || '',
  badge: props.article?.badge || '',
  sentiment: props.article?.sentiment || '',
  excerpt: props.article?.excerpt || '',
  content: props.article?.content || '',
  is_paid: props.article?.is_paid ? true : false,
  status: normalizeStatus(props.article?.status),
  rejection_reason: props.article?.rejection_reason || '',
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

const page = usePage();

const hasTitle = computed(() => {
  return Boolean(form.title && form.title.trim() !== '');
});

const isFormValid = computed(() => {
  if (!hasTitle.value) return false;
  if (form.status === 'rejected' && (!form.rejection_reason || form.rejection_reason.trim() === '')) {
    return false;
  }
  return true;
});

const primaryButtonLabel = computed(() => {
  switch (form.status) {
    case 'draft':
      return 'Simpan Draft';
    case 'pending_approval':
      return 'Simpan (Menunggu Approval)';
    case 'rejected':
      return 'Simpan & Kirim Revisi';
    default:
      return isEdit ? 'Perbarui & Publish' : 'Simpan & Publish';
  }
});

const hasRawHtmlTags = (str) => {
  if (typeof str !== 'string' || !str) return false;
  return (
    str.includes('<!DOCTYPE') ||
    str.includes('<html') ||
    str.includes('<style') ||
    str.includes('<table') ||
    str.includes('<section') ||
    str.includes('<svg') ||
    str.includes('<iframe') ||
    str.includes('class=') ||
    str.includes('av-ss') ||
    str.includes('ss-facts') ||
    str.includes('art-page') ||
    str.includes('av-ai-institutional')
  );
};

const isRawHtmlMode = ref(hasRawHtmlTags(props.article?.content || form.content));
const initialContent = ref(props.article?.content || '');
const fileInputRef = ref(null);

const onEditorContentUpdate = (newHtml) => {
  if (quillInstance.value && quillInstance.value.root) {
    form.content = quillInstance.value.root.innerHTML;
  } else {
    form.content = newHtml;
  }
};

const handleHtmlFileUpload = (e) => {
  const file = e.target.files[0];
  if (!file) return;
  const reader = new FileReader();
  reader.onload = (event) => {
    const rawHtml = event.target.result;
    form.content = rawHtml;
    isRawHtmlMode.value = true;

    if (!form.title || form.title.trim() === '') {
      const match = rawHtml.match(/<title[^>]*>(.*?)<\/title>/i) || rawHtml.match(/<h1[^>]*>(.*?)<\/h1>/i);
      if (match && match[1]) {
        form.title = match[1].replace(/<[^>]*>/g, '').trim();
      }
    }
  };
  reader.readAsText(file);
};

const imagePreview = ref(props.article?.cover_image || null);
const isDragging = ref(false);

const quickMetaForm = useForm({
  category: props.article?.category || '',
  badge: props.article?.badge || '',
  image: null,
});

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

const saveQuickMetadata = () => {
  if (!isEdit || !props.article?.id) return;

  quickMetaForm.clearErrors();
  quickMetaForm.category = form.category || '';
  quickMetaForm.badge = form.badge || '';
  quickMetaForm.image = form.image instanceof File ? form.image : null;

  quickMetaForm.post(route('admin.articles.quick-metadata', props.article.id), {
    forceFormData: true,
    preserveScroll: true,
    preserveState: true,
    onSuccess: (updatedPage) => {
      form.image = '';
      if (updatedPage?.props?.article?.cover_image) {
        imagePreview.value = updatedPage.props.article.cover_image;
      }
    },
    onError: (errors) => {
      const firstError = Object.values(errors)[0] || 'Gagal memperbarui kategori, badge, atau cover.';
      Swal.fire({
        icon: 'error',
        title: 'Gagal Simpan Cepat',
        text: firstError,
        confirmButtonColor: '#10b981',
        background: '#121614',
        color: '#cbd5e1',
      });
    },
  });
};

const formRef = ref(null);

const saveArticle = () => {
  if (formRef.value && !formRef.value.reportValidity()) return;
  submit();
};

const saveAsDraft = () => {
  if (!hasTitle.value) {
    formRef.value?.reportValidity();
    return;
  }
  form.status = 'draft';
  submit();
};

// Process any Base64 images to permanent storage before submit
const processBase64ImagesInContent = async (htmlContent) => {
  if (!htmlContent || !htmlContent.includes('data:image/')) {
    return htmlContent;
  }

  const parser = new DOMParser();
  const doc = parser.parseFromString(htmlContent, 'text/html');
  const imgs = doc.querySelectorAll('img[src^="data:image/"]');

  if (imgs.length === 0) return htmlContent;

  const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content ?? '';

  for (const img of imgs) {
    const base64Src = img.getAttribute('src');
    try {
      const res = await fetch(route('admin.articles.upload-base64'), {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'X-CSRF-TOKEN': csrfToken,
          'Accept': 'application/json',
        },
        body: JSON.stringify({ image_base64: base64Src }),
      });
      const data = await res.json();
      if (data.url) {
        img.setAttribute('src', data.url);
      }
    } catch (err) {
      console.error('Failed to convert base64 image:', err);
    }
  }

  return doc.body.innerHTML;
};

const submit = async (onSuccessCb = null, onErrorCb = null) => {
  let html = form.content;
  if (!isRawHtmlMode.value && quillInstance.value?.root) {
    html = quillInstance.value.root.innerHTML;
  }
  if (html && html.includes('data:image/')) {
    html = await processBase64ImagesInContent(html);
  }
  form.content = html;

  const options = {
    forceFormData: true,
    preserveScroll: true,
    onSuccess: (page) => {
      if (typeof onSuccessCb === 'function') onSuccessCb(page);
    },
    onError: (errors) => {
      if (typeof onErrorCb === 'function') onErrorCb(errors);
    }
  };

  if (isEdit) {
    form.post(route('admin.articles.update', props.article.id), options);
  } else {
    form.post(route('admin.articles.store'), options);
  }
};

const quillInstance = ref(null);
const editorImageInputRef = ref(null);
const isUploadingEditorImage = ref(false);

const toolbarOptions = [
  ['undo', 'redo'],
  [{ header: [1, 2, 3, 4, 5, 6, false] }],
  ['bold', 'italic', 'underline', 'strike'],
  [{ color: [] }, { background: [] }],
  [{ align: [] }],
  [{ list: 'ordered' }, { list: 'bullet' }],
  [{ indent: '-1' }, { indent: '+1' }],
  ['blockquote', 'code-block'],
  ['link', 'image', 'customTableBtn', 'customChartBtn'],
  ['clean']
];

const editorOptions = computed(() => {
  return {
    theme: 'snow',
    modules: {
      toolbar: toolbarOptions,
      table: false,
      'better-table': {
        operationMenu: {
          items: {
            unmergeCells: { text: 'Bagi Sel' }
          }
        }
      },
      keyboard: {
        bindings: QuillBetterTable ? QuillBetterTable.keyboardBindings : {}
      }
    }
  };
});

const addTooltipsToQuillToolbar = (quill) => {
  const toolbarContainer = quill.container.previousSibling;
  if (!toolbarContainer) return;

  const tooltipMap = [
    { selector: '.ql-undo', title: 'Urungkan Perubahan (Undo - Ctrl+Z)' },
    { selector: '.ql-redo', title: 'Ulangi Perubahan (Redo - Ctrl+Y)' },
    { selector: '.ql-header .ql-picker-label', title: 'Pilih Format Judul & Paragraf (Heading 1-6)' },
    { selector: '.ql-bold', title: 'Teks Tebal / Bold (Ctrl+B)' },
    { selector: '.ql-italic', title: 'Teks Miring / Italic (Ctrl+I)' },
    { selector: '.ql-underline', title: 'Garis Bawah / Underline (Ctrl+U)' },
    { selector: '.ql-strike', title: 'Coret Teks / Strikethrough' },
    { selector: '.ql-color .ql-picker-label', title: 'Ubah Warna Teks (Font Color)' },
    { selector: '.ql-background .ql-picker-label', title: 'Ubah Warna Latar / Stabilo (Highlight Color)' },
    { selector: '.ql-align .ql-picker-label', title: 'Perataan Teks (Kiri, Tengah, Kanan, Justify)' },
    { selector: '.ql-list[value="ordered"]', title: 'Daftar Berurutan Angka (1, 2, 3)' },
    { selector: '.ql-list[value="bullet"]', title: 'Daftar Poin / Bullet List' },
    { selector: '.ql-indent[value="-1"]', title: 'Kurangi Indentasi Paragraf' },
    { selector: '.ql-indent[value="+1"]', title: 'Tambah Indentasi Paragraf' },
    { selector: '.ql-blockquote', title: 'Format Kutipan Teks (Blockquote)' },
    { selector: '.ql-code-block', title: 'Format Blok Kode Program / HTML' },
    { selector: '.ql-link', title: 'Sisipkan / Edit Link URL' },
    { selector: '.ql-image', title: 'Unggah / Sisipkan Gambar' },
    { selector: '.ql-customTableBtn', title: 'Buat & Sisipkan Tabel Manual / Copas Excel' },
    { selector: '.ql-customChartBtn', title: 'Buat & Sisipkan Grafik Riset' },
    { selector: '.ql-clean', title: 'Hapus Semua Format Teks (Clear Formatting)' }
  ];

  tooltipMap.forEach(({ selector, title }) => {
    const els = toolbarContainer.querySelectorAll(selector);
    els.forEach(el => {
      el.setAttribute('title', title);
      el.setAttribute('aria-label', title);
      const label = el.querySelector('.ql-picker-label');
      if (label) {
        label.setAttribute('title', title);
        label.setAttribute('aria-label', title);
      }
    });
  });
};

const savedSelectionIndex = ref(null);
const pendingInsertIndex = ref(null);

const lockInsertIndex = () => {
  let idx = null;
  if (quillInstance.value) {
    try {
      const sel = quillInstance.value.getSelection();
      if (sel && typeof sel.index === 'number') {
        idx = sel.index;
      }
    } catch (e) {}
  }
  if (idx === null || idx === undefined) {
    idx = savedSelectionIndex.value;
  }
  if ((idx === null || idx === undefined) && quillInstance.value) {
    idx = Math.max(0, quillInstance.value.getLength() - 1);
  }
  pendingInsertIndex.value = idx;
};

const triggerImageUpload = () => {
  lockInsertIndex();
  if (editorImageInputRef.value) {
    editorImageInputRef.value.value = '';
    editorImageInputRef.value.click();
  } else {
    const tempInput = document.createElement('input');
    tempInput.type = 'file';
    tempInput.accept = 'image/*';
    tempInput.onchange = (e) => handleEditorImageChange(e);
    tempInput.click();
  }
};

const activeSelectedImage = ref(null);

const handleEditorImageClick = (e) => {
  if (!quillInstance.value || !quillInstance.value.root) return;
  try {
    let target = e.target;
    if (target && target.tagName === 'IMG' && quillInstance.value.root.contains(target)) {
      if (activeSelectedImage.value && activeSelectedImage.value !== target) {
        activeSelectedImage.value.classList.remove('ring-4', 'ring-emerald-500', 'rounded-lg');
      }
      target.classList.add('ring-4', 'ring-emerald-500', 'rounded-lg');
      activeSelectedImage.value = target;
      return;
    }
  } catch (err) {}

  if (activeSelectedImage.value && (!e.target || !e.target.closest('.image-control-card'))) {
    activeSelectedImage.value.classList.remove('ring-4', 'ring-emerald-500', 'rounded-lg');
    activeSelectedImage.value = null;
  }
};

const resizeSelectedImage = (sizePercent) => {
  if (!activeSelectedImage.value) return;
  activeSelectedImage.value.style.width = sizePercent + '%';
  activeSelectedImage.value.style.height = 'auto';
  if (quillInstance.value?.root) {
    form.content = quillInstance.value.root.innerHTML;
  }
};

const alignSelectedImage = (align) => {
  if (!activeSelectedImage.value) return;
  const parentP = activeSelectedImage.value.closest('p') || activeSelectedImage.value.parentElement;
  if (parentP) {
    if (align === 'left') {
      parentP.style.textAlign = 'left';
    } else if (align === 'center') {
      parentP.style.textAlign = 'center';
    } else if (align === 'right') {
      parentP.style.textAlign = 'right';
    }
  }
  if (quillInstance.value?.root) {
    form.content = quillInstance.value.root.innerHTML;
  }
};

const deleteSelectedImage = () => {
  if (!activeSelectedImage.value) return;
  const parentP = activeSelectedImage.value.closest('p');
  activeSelectedImage.value.remove();
  if (parentP && parentP.children.length === 0 && !parentP.textContent.trim()) {
    parentP.remove();
  }
  activeSelectedImage.value = null;
  if (quillInstance.value?.root) {
    form.content = quillInstance.value.root.innerHTML;
  }
};

const getSafeImageSrc = (src) => {
  if (!src) return '';
  if (src.startsWith('data:') || src.startsWith('blob:') || src.startsWith('/storage/') || src.includes(window.location.host)) {
    return src;
  }
  return `/api/proxy-image?url=${encodeURIComponent(src)}`;
};

const rotateImageDirectly = () => {
  if (!activeSelectedImage.value) return;
  const img = activeSelectedImage.value;
  const canvas = document.createElement('canvas');
  const ctx = canvas.getContext('2d');
  const imageObj = new Image();
  imageObj.crossOrigin = 'anonymous';
  imageObj.onload = () => {
    try {
      canvas.width = imageObj.height || 400;
      canvas.height = imageObj.width || 400;
      ctx.translate(canvas.width / 2, canvas.height / 2);
      ctx.rotate((90 * Math.PI) / 180);
      ctx.drawImage(imageObj, -imageObj.width / 2, -imageObj.height / 2);
      img.src = canvas.toDataURL('image/png');
      if (quillInstance.value?.root) {
        form.content = quillInstance.value.root.innerHTML;
      }
    } catch (err) {
      console.error('Failed to rotate image:', err);
    }
  };
  imageObj.onerror = () => {
    if (!imageObj.src.includes('/api/proxy-image')) {
      imageObj.src = `/api/proxy-image?url=${encodeURIComponent(img.src)}`;
    }
  };
  imageObj.src = getSafeImageSrc(img.src);
};

// ----------------------------------------------------
// IMAGE CROP MODAL LOGIC (Cropper.js)
// ----------------------------------------------------
const showCropModal = ref(false);
const cropImageSrc = ref('');
const cropImageElement = ref(null);
let cropperInstance = null;
const cropAspectRatio = ref(NaN);

const openCropModal = () => {
  if (!activeSelectedImage.value) return;
  cropImageSrc.value = getSafeImageSrc(activeSelectedImage.value.src);
  showCropModal.value = true;

  setTimeout(() => {
    if (cropImageElement.value) {
      if (cropperInstance) {
        cropperInstance.destroy();
      }
      cropperInstance = new Cropper(cropImageElement.value, {
        aspectRatio: cropAspectRatio.value,
        viewMode: 1,
        autoCropArea: 0.9,
        responsive: true,
        background: false,
        checkCrossOrigin: false,
      });
    }
  }, 150);
};

const changeCropAspectRatio = (ratio) => {
  cropAspectRatio.value = ratio;
  if (cropperInstance) {
    cropperInstance.setAspectRatio(ratio);
  }
};

const rotateCropper = (degree) => {
  if (cropperInstance) {
    cropperInstance.rotate(degree);
  }
};

const zoomCropper = (delta) => {
  if (cropperInstance) {
    cropperInstance.zoom(delta);
  }
};

const resetCropper = () => {
  if (cropperInstance) {
    cropperInstance.reset();
  }
};

const applyCroppedImage = () => {
  if (!cropperInstance || !activeSelectedImage.value) return;

  const canvas = cropperInstance.getCroppedCanvas({
    maxWidth: 2000,
    maxHeight: 2000,
    fillColor: '#fff',
    imageSmoothingEnabled: true,
    imageSmoothingQuality: 'high',
  });

  if (canvas) {
    const croppedDataUrl = canvas.toDataURL('image/png', 0.92);
    activeSelectedImage.value.src = croppedDataUrl;
    if (quillInstance.value?.root) {
      form.content = quillInstance.value.root.innerHTML;
    }
  }

  closeCropModal();
};

const closeCropModal = () => {
  if (cropperInstance) {
    cropperInstance.destroy();
    cropperInstance = null;
  }
  showCropModal.value = false;
};

const lastClickedParagraphNode = ref(null);

const handleEditorInteraction = (e) => {
  if (!quillInstance.value || !quillInstance.value.root) return;

  try {
    const sel = quillInstance.value.getSelection();
    if (sel && typeof sel.index === 'number') {
      savedSelectionIndex.value = sel.index;
    }
  } catch (err) {}

  if (e && e.target) {
    let target = e.target;
    const root = quillInstance.value.root;
    while (target && target !== root && target.parentNode !== root) {
      target = target.parentNode;
    }
    if (target && target.parentNode === root) {
      lastClickedParagraphNode.value = target;
    }
  }
};

const onEditorReady = (quill) => {
  quillInstance.value = quill;

  const QuillClass = quill.constructor || Quill;
  if (QuillClass && typeof QuillClass.import === 'function') {
    try {
      const BlockEmbed = QuillClass.import('blots/block/embed');
      class CustomTableBlot extends BlockEmbed {
        static blotName = 'customTable';
        static tagName = 'div';
        static className = 'custom-table-wrapper';

        static create(value) {
          const node = super.create();
          if (typeof value === 'string') {
            node.innerHTML = value;
          } else if (value && value.html) {
            node.innerHTML = value.html;
          }
          return node;
        }

        static value(node) {
          return { html: node.innerHTML };
        }
      }

      QuillClass.register('blots/customTable', CustomTableBlot, true);
      QuillClass.register('formats/customTable', CustomTableBlot, true);
      QuillClass.register(CustomTableBlot, true);
    } catch (e) {
      console.warn('CustomTableBlot registration warning:', e);
    }
  }

  // Automatic Clipboard Paste Sanitizer: Strip inline dark text colors, white backgrounds & squashed margins
  if (quill.clipboard && typeof quill.clipboard.addMatcher === 'function') {
    try {
      quill.clipboard.addMatcher(Node.ELEMENT_NODE, (node, delta) => {
        if (node && node.style) {
          node.style.removeProperty('margin');
          node.style.removeProperty('margin-top');
          node.style.removeProperty('margin-bottom');
          node.style.removeProperty('padding');
          node.style.removeProperty('line-height');
        }
        delta.ops.forEach(op => {
          if (op.attributes) {
            if (op.attributes.color) {
              const col = String(op.attributes.color).toLowerCase();
              if (col === '#000000' || col === '#000' || col === 'black' || col.includes('0, 0, 0') || col.includes('33, 37, 41') || col.includes('rgb(0,') || col.includes('rgb(17,') || col.includes('rgb(21,')) {
                delete op.attributes.color;
              }
            }
            if (op.attributes.background) {
              const bg = String(op.attributes.background).toLowerCase();
              if (bg === '#ffffff' || bg === '#fff' || bg === 'white' || bg.includes('255, 255, 255')) {
                delete op.attributes.background;
              }
            }
          }
        });
        return delta;
      });
    } catch (e) {}
  }

  quill.on('selection-change', (range) => {
    if (range && typeof range.index === 'number') {
      if (pendingInsertIndex.value === null) {
        savedSelectionIndex.value = range.index;
      }
    }
  });

  // Patch quill.selection.normalizedToRange & getRange to prevent "r is null" crashes in Quill core when focus is lost during toolbar actions
  if (quill.selection) {
    if (typeof quill.selection.normalizedToRange === 'function') {
      const origNormalizedToRange = quill.selection.normalizedToRange.bind(quill.selection);
      quill.selection.normalizedToRange = function(range) {
        if (!range) return null;
        try {
          return origNormalizedToRange(range);
        } catch (e) {
          return null;
        }
      };
    }

    if (typeof quill.selection.getRange === 'function') {
      const origGetRange = quill.selection.getRange.bind(quill.selection);
      quill.selection.getRange = function() {
        try {
          return origGetRange();
        } catch (e) {
          const fallbackIdx = (pendingInsertIndex.value !== null && pendingInsertIndex.value !== undefined)
            ? pendingInsertIndex.value
            : ((savedSelectionIndex.value !== null && savedSelectionIndex.value !== undefined)
                ? savedSelectionIndex.value
                : Math.max(0, quill.getLength() - 1));
          return [{ index: fallbackIdx, length: 0 }, null];
        }
      };
    }
  }

  // Render SVG icons for Undo, Redo, Table & Chart inside Quill toolbar
  const undoBtn = quill.container.previousSibling?.querySelector('.ql-undo');
  if (undoBtn) {
    undoBtn.innerHTML = `<svg viewBox="0 0 24 24" width="18" height="18" stroke="currentColor" stroke-width="2" fill="none" stroke-linecap="round" stroke-linejoin="round"><path d="M3 7v6h6"/><path d="M21 17a9 9 0 0 0-9-9 9 9 0 0 0-6 2.3L3 13"/></svg>`;
  }

  const redoBtn = quill.container.previousSibling?.querySelector('.ql-redo');
  if (redoBtn) {
    redoBtn.innerHTML = `<svg viewBox="0 0 24 24" width="18" height="18" stroke="currentColor" stroke-width="2" fill="none" stroke-linecap="round" stroke-linejoin="round"><path d="M21 7v6h-6"/><path d="M3 17a9 9 0 0 1 9-9 9 9 0 0 1 6 2.3l3 2.7"/></svg>`;
  }

  const tableBtn = quill.container.previousSibling?.querySelector('.ql-customTableBtn');
  if (tableBtn) {
    tableBtn.innerHTML = `<svg viewBox="0 0 24 24" width="18" height="18" stroke="currentColor" stroke-width="2" fill="none" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 9h18"/><path d="M3 15h18"/><path d="M9 3v18"/><path d="M15 3v18"/></svg>`;
  }

  const chartBtn = quill.container.previousSibling?.querySelector('.ql-customChartBtn');
  if (chartBtn) {
    chartBtn.innerHTML = `<svg viewBox="0 0 24 24" width="18" height="18" stroke="currentColor" stroke-width="2" fill="none" stroke-linecap="round" stroke-linejoin="round"><path d="M3 3v18h18"/><path d="m19 9-5 5-4-4-3 3"/></svg>`;
  }

  const toolbar = quill.getModule('toolbar');
  const insertBetterTableDirectly = () => {
    if (!quillInstance.value) return;
    const quill = quillInstance.value;

    lockInsertIndex();
    let targetIdx = pendingInsertIndex.value ?? savedSelectionIndex.value;
    if (targetIdx === null || targetIdx === undefined || targetIdx < 0) {
      targetIdx = Math.max(0, quill.getLength() - 1);
    }
    
    if (quill.root) {
      try {
        quill.root.focus();
      } catch (e) {}
    }

    let tableClass = "w-full text-sm border-collapse border border-emerald-500/50 bg-[#0d110f] rounded-xl overflow-hidden shadow-2xl my-6";
    let headerCellClass = "p-3 text-left font-bold bg-emerald-950/90 text-emerald-300 border border-emerald-500/40";
    let cellClass = "p-3 border border-emerald-500/30 text-slate-200 bg-[#090b0a]";

    let htmlContent = `<table class="${tableClass}"><thead><tr class="header-row"><th class="${headerCellClass}" contenteditable="true">Header 1</th><th class="${headerCellClass}" contenteditable="true">Header 2</th><th class="${headerCellClass}" contenteditable="true">Header 3</th></tr></thead><tbody><tr><td class="${cellClass}" contenteditable="true"><br></td><td class="${cellClass}" contenteditable="true"><br></td><td class="${cellClass}" contenteditable="true"><br></td></tr><tr><td class="${cellClass}" contenteditable="true"><br></td><td class="${cellClass}" contenteditable="true"><br></td><td class="${cellClass}" contenteditable="true"><br></td></tr><tr><td class="${cellClass}" contenteditable="true"><br></td><td class="${cellClass}" contenteditable="true"><br></td><td class="${cellClass}" contenteditable="true"><br></td></tr></tbody></table>`.trim();

    let inserted = false;
    try {
      quill.insertEmbed(targetIdx, 'customTable', { html: htmlContent }, 'user');
      try {
        quill.setSelection(targetIdx + 1, 0, 'user');
      } catch (e) {}
      inserted = true;
    } catch (err) {
      console.warn('insertEmbed customTable error, trying fallback:', err);
    }

    if (!inserted) {
      const fullWrapperHtml = `<p><br></p>\n<div class="custom-table-wrapper my-6 overflow-x-auto">\n${htmlContent}\n</div>\n<p><br></p>`;
      insertHtmlSnippet(fullWrapperHtml);
    }

    setTimeout(() => {
      if (quillInstance.value?.root) {
        form.content = quillInstance.value.root.innerHTML;
        const tables = quillInstance.value.root.querySelectorAll('table');
        if (tables.length > 0) {
          const lastTable = tables[tables.length - 1];
          lastTable.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }
      }
    }, 60);
  };

  if (toolbar) {
    toolbar.addHandler('undo', () => quill.history.undo());
    toolbar.addHandler('redo', () => quill.history.redo());
    toolbar.addHandler('image', triggerImageUpload);
    toolbar.addHandler('table', insertBetterTableDirectly);
    toolbar.addHandler('customTableBtn', insertBetterTableDirectly);
    toolbar.addHandler('customChartBtn', () => openChartModal());
  }

  setTimeout(() => {
    const imageBtns = document.querySelectorAll('.ql-image');
    imageBtns.forEach(btn => {
      btn.onmousedown = (e) => e.preventDefault();
      btn.onclick = (e) => {
        e.preventDefault();
        e.stopPropagation();
        triggerImageUpload();
      };
    });
    const tableBtns = document.querySelectorAll('.ql-table, .ql-customTableBtn');
    tableBtns.forEach(btn => {
      btn.onmousedown = (e) => e.preventDefault();
      btn.onclick = (e) => {
        e.preventDefault();
        e.stopPropagation();
        insertBetterTableDirectly();
      };
    });
    const chartBtns = document.querySelectorAll('.ql-customChartBtn');
    chartBtns.forEach(btn => {
      btn.onclick = (e) => {
        e.preventDefault();
        e.stopPropagation();
        openChartModal();
      };
    });
  }, 200);

  addTooltipsToQuillToolbar(quill);
  quill.root.addEventListener('paste', handleEditorPaste);
  quill.root.addEventListener('click', (e) => {
    updateActiveTableCell(e);
    handleEditorImageClick(e);
    handleEditorInteraction(e);
  });
  quill.root.addEventListener('keyup', (e) => {
    updateActiveTableCell(e);
    handleEditorInteraction(e);
  });
  quill.root.addEventListener('mousedown', handleEditorInteraction);
  quill.root.addEventListener('focus', handleEditorInteraction);
};

const ensureValidQuillSelection = (quill, targetIndex) => {
  if (!quill || !quill.root) return;
  try {
    quill.root.focus();
    const sel = window.getSelection();
    if (sel) {
      const range = document.createRange();
      if (quill.root.lastChild) {
        range.selectNodeContents(quill.root.lastChild);
        range.collapse(false);
      } else {
        range.selectNodeContents(quill.root);
        range.collapse(false);
      }
      sel.removeAllRanges();
      sel.addRange(range);
    }
  } catch (e) {}

  try {
    const validIdx = Math.max(0, Math.min(targetIndex ?? 0, quill.getLength() - 1));
    quill.setSelection(validIdx, 0, 'silent');
  } catch (e) {}
};

const handleEditorPaste = async (e) => {
  const clipboardData = e.clipboardData || window.clipboardData;
  if (!clipboardData) return;

  const htmlData = clipboardData.getData('text/html');

  // Handle pasted article content from web pages (Detik, CNBC, Kompas, etc.)
  if (htmlData && (htmlData.includes('<img') || htmlData.includes('<p') || htmlData.includes('<h'))) {
    try {
      const parser = new DOMParser();
      const doc = parser.parseFromString(htmlData, 'text/html');
      
      // Clean up & fix external images
      const imgs = doc.querySelectorAll('img');
      imgs.forEach(img => {
        let realSrc = img.getAttribute('data-src') || 
                      img.getAttribute('data-original') || 
                      img.getAttribute('data-lazy-src') || 
                      img.getAttribute('data-actualsrc') ||
                      img.getAttribute('src');

        if (realSrc) {
          if (realSrc.startsWith('//')) {
            realSrc = 'https:' + realSrc;
          }
          img.setAttribute('src', realSrc);
        }
        img.removeAttribute('srcset');
        img.removeAttribute('data-src');
        img.removeAttribute('loading');
        img.style.maxWidth = '100%';
        img.style.height = 'auto';
      });

      // Unwrap figure/picture containers for Quill 1.3 compatibility
      const figures = doc.querySelectorAll('figure, picture');
      figures.forEach(fig => {
        const img = fig.querySelector('img');
        if (img && fig.parentNode) {
          const p = doc.createElement('p');
          p.className = 'my-4 text-center';
          p.appendChild(img.cloneNode(true));
          fig.parentNode.replaceChild(p, fig);
        }
      });

      // Strip inline squashed spacing & font colors from Word/Docs/Websites
      const allStyledElements = doc.querySelectorAll('*');
      allStyledElements.forEach(el => {
        if (el.style) {
          el.style.removeProperty('margin');
          el.style.removeProperty('margin-top');
          el.style.removeProperty('margin-bottom');
          el.style.removeProperty('padding');
          el.style.removeProperty('line-height');
          
          const col = String(el.style.color || '').toLowerCase();
          if (col.includes('rgb(0,') || col.includes('rgb(17,') || col.includes('rgb(33,') || col === 'black' || col === '#000' || col === '#000000') {
            el.style.removeProperty('color');
          }
          const bg = String(el.style.backgroundColor || '').toLowerCase();
          if (bg.includes('255, 255, 255') || bg === 'white' || bg === '#fff' || bg === '#ffffff') {
            el.style.removeProperty('background-color');
            el.style.removeProperty('background');
          }
        }
        if (el.tagName === 'DIV' && !el.classList.contains('custom-table-wrapper') && !el.classList.contains('chart-embed-wrapper')) {
          const p = doc.createElement('p');
          p.innerHTML = el.innerHTML;
          el.parentNode?.replaceChild(p, el);
        }
      });

      // Convert double <br> into separate paragraphs
      const pElements = doc.querySelectorAll('p');
      pElements.forEach(p => {
        if (p.innerHTML.includes('<br><br>') || p.innerHTML.includes('<br/><br/>')) {
          const parts = p.innerHTML.split(/(?:<br\s*\/?>\s*){2,}/gi);
          if (parts.length > 1) {
            const frag = doc.createDocumentFragment();
            parts.forEach(part => {
              if (part.trim()) {
                const newP = doc.createElement('p');
                newP.innerHTML = part.trim();
                frag.appendChild(newP);
              }
            });
            p.parentNode?.replaceChild(frag, p);
          }
        }
      });

      const cleanedHtml = doc.body.innerHTML;
      if (cleanedHtml && cleanedHtml.trim()) {
        e.preventDefault();
        e.stopPropagation();
        lockInsertIndex();
        insertHtmlSnippet(cleanedHtml);
        return;
      }
    } catch (pasteErr) {
      console.warn('HTML Paste cleaning error:', pasteErr);
    }
  }

  // Handle plain text paste with multiple line breaks (e.g. from Word/Notepad/PDF)
  const plainText = clipboardData.getData('text/plain');
  if (!htmlData && plainText && plainText.includes('\n')) {
    const paragraphs = plainText.split(/\r?\n\r?\n+/);
    if (paragraphs.length > 1) {
      e.preventDefault();
      e.stopPropagation();
      const formattedHtml = paragraphs
        .map(p => p.trim())
        .filter(p => p.length > 0)
        .map(p => `<p>${p.replace(/\r?\n/g, '<br>')}</p>`)
        .join('');
      lockInsertIndex();
      insertHtmlSnippet(formattedHtml);
      return;
    }
  }

  // Handle direct file blobs pasted from clipboard
  const items = clipboardData.items;
  if (items) {
    for (let i = 0; i < items.length; i++) {
      const item = items[i];
      if (item.type.indexOf('image') !== -1) {
        e.preventDefault();
        e.stopPropagation();
        const file = item.getAsFile();
        if (file) {
          lockInsertIndex();
          await uploadAndInsertImage(file);
        }
      }
    }
  }

  setTimeout(async () => {
    if (form.content && form.content.includes('data:image/')) {
      form.content = await processBase64ImagesInContent(form.content);
    }
  }, 100);
};

const uploadAndInsertImage = async (file) => {
  isUploadingEditorImage.value = true;
  try {
    const formData = new FormData();
    formData.append('image', file);
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content ?? '';

    const res = await fetch(route('admin.articles.upload-image'), {
      method: 'POST',
      headers: {
        'X-CSRF-TOKEN': csrfToken,
        'Accept': 'application/json',
      },
      body: formData,
    });

    if (!res.ok) {
      throw new Error(`Upload HTTP status ${res.status}`);
    }

    const data = await res.json();
    if (data.url) {
      insertImageToQuill(data.url);
      return;
    }
  } catch (err) {
    console.error('Upload error, using fallback:', err);
    const reader = new FileReader();
    reader.onload = async (evt) => {
      const base64Url = evt.target.result;
      insertImageToQuill(base64Url);
    };
    reader.readAsDataURL(file);
  } finally {
    isUploadingEditorImage.value = false;
  }
};

const handleEditorImageChange = async (e) => {
  const file = e.target?.files ? e.target.files[0] : null;
  if (!file) return;
  if (pendingInsertIndex.value === null) {
    lockInsertIndex();
  }
  await uploadAndInsertImage(file);
  if (e.target) e.target.value = '';
};

const insertImageToQuill = (url) => {
  if (quillInstance.value && !isRawHtmlMode.value) {
    try {
      let index = null;
      if (pendingInsertIndex.value !== null && pendingInsertIndex.value !== undefined) {
        index = pendingInsertIndex.value;
        pendingInsertIndex.value = null;
      }
      if ((index === null || index === undefined) && savedSelectionIndex.value !== null) {
        index = savedSelectionIndex.value;
      }
      if (index === null || index === undefined) {
        index = Math.max(0, quillInstance.value.getLength() - 1);
      }

      quillInstance.value.focus();
      quillInstance.value.insertEmbed(index, 'image', url, 'user');
      
      const nextIndex = index + 1;
      quillInstance.value.insertText(nextIndex, '\n', 'user');
      quillInstance.value.setSelection(nextIndex + 1, 0, 'user');
      savedSelectionIndex.value = nextIndex + 1;
      return;
    } catch (e) {
      console.warn('Fallback insertEmbed:', e);
    }
  }

  const imageSnippet = `<p class="my-4"><img src="${url}" alt="Grafik Riset Saham" /></p>`;
  insertHtmlSnippet(imageSnippet);
};

const openTableModal = () => {
  lockInsertIndex();
  showTableModal.value = true;
};

const openChartModal = () => {
  lockInsertIndex();
  showChartModal.value = true;
};

const showPreviewModal = ref(false);

const openPreviewModal = () => {
  if (quillInstance.value && quillInstance.value.root && !isRawHtmlMode.value) {
    form.content = quillInstance.value.root.innerHTML;
  }
  showPreviewModal.value = true;
};

const formatParagraphSpacing = () => {
  if (!quillInstance.value || !quillInstance.value.root) return;
  const root = quillInstance.value.root;
  const paras = root.querySelectorAll('p, div:not(.custom-table-wrapper)');
  paras.forEach(p => {
    if (p.style) {
      p.style.removeProperty('margin');
      p.style.removeProperty('margin-top');
      p.style.removeProperty('margin-bottom');
      p.style.removeProperty('padding');
      p.style.removeProperty('line-height');
    }
  });
  form.content = root.innerHTML;
};



const insertHtmlSnippet = (snippetHtml) => {
  if (!snippetHtml || !snippetHtml.trim()) return;

  const cleanSnippet = (snippetHtml || '')
    .replace(/<th([^>]*)>\s*<p>(.*?)<\/p>\s*<\/th>/gi, '<th$1>$2</th>')
    .replace(/<td([^>]*)>\s*<p>(.*?)<\/p>\s*<\/td>/gi, '<td$1>$2</td>');

  if (quillInstance.value && quillInstance.value.root && !isRawHtmlMode.value) {
    const quill = quillInstance.value;
    const rootEl = quill.root;

    let targetIndex = pendingInsertIndex.value ?? savedSelectionIndex.value;
    pendingInsertIndex.value = null;

    const children = Array.from(rootEl.children || []);

    const tempContainer = document.createElement('div');
    tempContainer.innerHTML = cleanSnippet;

    let insertBeforeChild = null;

    if (lastClickedParagraphNode.value && lastClickedParagraphNode.value.parentNode === rootEl) {
      insertBeforeChild = lastClickedParagraphNode.value.nextSibling;
    } else if (children.length > 0 && targetIndex !== null && targetIndex !== undefined && targetIndex >= 0) {
      let currLen = 0;
      for (let child of children) {
        currLen += (child.textContent || '').length + 1;
        if (currLen >= targetIndex) {
          insertBeforeChild = child.nextSibling;
          break;
        }
      }
    }

    let firstInsertedNode = null;
    while (tempContainer.firstChild) {
      const node = tempContainer.firstChild;
      if (!firstInsertedNode) firstInsertedNode = node;
      if (insertBeforeChild && insertBeforeChild.parentNode === rootEl) {
        rootEl.insertBefore(node, insertBeforeChild);
      } else {
        rootEl.appendChild(node);
      }
    }

    if (!rootEl.innerHTML || !rootEl.innerHTML.trim()) {
      rootEl.innerHTML = cleanSnippet + '<p><br></p>';
    }

    // 4. Sync Vue reactive model immediately
    form.content = rootEl.innerHTML;

    // 5. Smooth scroll inserted element into view & move focus safely in DOM
    setTimeout(() => {
      try {
        if (firstInsertedNode) {
          if (typeof firstInsertedNode.scrollIntoView === 'function') {
            firstInsertedNode.scrollIntoView({ behavior: 'smooth', block: 'center' });
          }
          const sel = window.getSelection();
          if (sel) {
            const range = document.createRange();
            range.setStartAfter(firstInsertedNode);
            range.collapse(true);
            sel.removeAllRanges();
            sel.addRange(range);
          }
        }
      } catch (e) {}
    }, 100);
  } else {
    form.content = (form.content || '') + '\n<p><br></p>' + cleanSnippet;
  }
};

const insertValuationTable = () => {
  const tableHtml = `
<table class="w-full text-sm border-collapse my-6 border border-emerald-950/40 bg-[#090b0a] rounded-xl overflow-hidden shadow-xl">
  <thead>
    <tr class="bg-emerald-950/70 text-emerald-300 font-bold border-b border-emerald-900/50">
      <th class="p-3 text-left">Metrik Keuangan / Valuasi</th>
      <th class="p-3 text-right">2023A</th>
      <th class="p-3 text-right">2024A</th>
      <th class="p-3 text-right">2025F</th>
      <th class="p-3 text-right">2026F</th>
    </tr>
  </thead>
  <tbody class="divide-y divide-emerald-950/30 text-slate-200">
    <tr>
      <td class="p-3 font-medium text-slate-300">Pendapatan (Rp Miliar)</td>
      <td class="p-3 text-right">12.500</td>
      <td class="p-3 text-right">14.200</td>
      <td class="p-3 text-right">16.800</td>
      <td class="p-3 text-right">19.500</td>
    </tr>
    <tr>
      <td class="p-3 font-medium text-slate-300">Laba Bersih (Rp Miliar)</td>
      <td class="p-3 text-right">1.800</td>
      <td class="p-3 text-right">2.100</td>
      <td class="p-3 text-right">2.650</td>
      <td class="p-3 text-right">3.100</td>
    </tr>
    <tr>
      <td class="p-3 font-medium text-slate-300">EPS (Rp)</td>
      <td class="p-3 text-right">180</td>
      <td class="p-3 text-right">210</td>
      <td class="p-3 text-right">265</td>
      <td class="p-3 text-right">310</td>
    </tr>
    <tr>
      <td class="p-3 font-medium text-slate-300">P/E Ratio (x)</td>
      <td class="p-3 text-right font-semibold text-emerald-400">15,2x</td>
      <td class="p-3 text-right font-semibold text-emerald-400">13,1x</td>
      <td class="p-3 text-right font-semibold text-emerald-400">10,4x</td>
      <td class="p-3 text-right font-semibold text-emerald-400">8,9x</td>
    </tr>
    <tr>
      <td class="p-3 font-medium text-slate-300">ROE (%)</td>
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
<div class="my-6 p-5 rounded-2xl border border-emerald-500/30 bg-emerald-950/20 text-slate-100 shadow-xl">
  <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
    <span class="text-xs font-black uppercase px-3 py-1 rounded-lg bg-emerald-500 text-slate-950 tracking-wider">REKOMENDASI: BUY</span>
    <span class="text-sm font-extrabold text-emerald-400">Target Price: Rp 4.500 (+25% Upside)</span>
  </div>
  <p class="text-sm font-bold text-slate-200 mb-1">Tesis Utama Investasi:</p>
  <ul class="text-xs text-slate-300 space-y-1.5 list-disc pl-5">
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
<div class="my-6 p-5 rounded-2xl border border-rose-500/30 bg-rose-950/20 text-rose-200 shadow-xl">
  <strong class="font-extrabold text-rose-400 text-sm block mb-1">⚠️ Risiko Utama Investasi:</strong>
  <ul class="text-xs text-rose-300/90 space-y-1 list-disc pl-5">
    <li>Volatilitas harga komoditas utama dan nilai tukar mata uang asing.</li>
    <li>Potensi perlambatan permintaan di pasar domestik maupun global.</li>
    <li>Perubahan regulasi tarif perpajakan atau kebijakan pemerintah sektor terkait.</li>
  </ul>
</div>
<p></p>
  `;
  insertHtmlSnippet(riskHtml);
};

// ----------------------------------------------------
// FULLSCREEN DISTRACTION-FREE EDITOR MODE LOGIC
// ----------------------------------------------------
const isFullscreenEditor = ref(false);

const toggleFullscreenEditor = () => {
  isFullscreenEditor.value = !isFullscreenEditor.value;
  if (isFullscreenEditor.value) {
    document.body.style.overflow = 'hidden';
  } else {
    document.body.style.overflow = '';
  }
};

const handleKeyDown = (e) => {
  if (e.key === 'Escape' && isFullscreenEditor.value) {
    isFullscreenEditor.value = false;
    document.body.style.overflow = '';
  }
};

onMounted(() => {
  window.addEventListener('keydown', handleKeyDown);
});

onUnmounted(() => {
  window.removeEventListener('keydown', handleKeyDown);
  document.body.style.overflow = '';
});

// ----------------------------------------------------
// DYNAMIC TABLE CONTEXT TOOLBAR LOGIC (Fixed Floating Pill)
// ----------------------------------------------------
const activeTableTd = ref(null);

const updateActiveTableCell = () => {
  if (!quillInstance.value) return;
  try {
    const sel = window.getSelection();
    if (sel && sel.rangeCount > 0) {
      const range = sel.getRangeAt(0);
      let node = range.startContainer;
      if (node.nodeType === 3) node = node.parentNode;
      
      const td = node.closest('td, th');
      if (td && quillInstance.value.root.contains(td)) {
        // Clear previous active cell
        const previousActive = quillInstance.value.root.querySelectorAll('.active-table-cell');
        previousActive.forEach(el => el.classList.remove('active-table-cell'));

        // Highlight clicked cell only inside table
        td.classList.add('active-table-cell');
        activeTableTd.value = td;
        return;
      }
    }
  } catch (e) {}

  if (quillInstance.value) {
    const previousActive = quillInstance.value.root.querySelectorAll('.active-table-cell');
    previousActive.forEach(el => el.classList.remove('active-table-cell'));
  }
  activeTableTd.value = null;
};

const getBetterTableModule = () => {
  if (quillInstance.value) {
    try {
      return quillInstance.value.getModule('better-table');
    } catch (e) {}
  }
  return null;
};

const addRowToTable = () => {
  const bt = getBetterTableModule();
  if (bt && typeof bt.insertRowBelow === 'function') {
    bt.insertRowBelow();
    if (quillInstance.value?.root) form.content = quillInstance.value.root.innerHTML;
    return;
  }

  if (!activeTableTd.value) return;
  const tr = activeTableTd.value.closest('tr');
  if (!tr) return;

  const newTr = tr.cloneNode(true);
  const cells = newTr.querySelectorAll('td, th');
  cells.forEach(cell => {
    cell.textContent = '...';
  });

  tr.parentNode.insertBefore(newTr, tr.nextSibling);
  if (quillInstance.value) {
    form.content = quillInstance.value.root.innerHTML;
  }
};

const deleteRowFromTable = () => {
  const bt = getBetterTableModule();
  if (bt && typeof bt.deleteRow === 'function') {
    bt.deleteRow();
    if (quillInstance.value?.root) form.content = quillInstance.value.root.innerHTML;
    return;
  }

  if (!activeTableTd.value) return;
  const tr = activeTableTd.value.closest('tr');
  if (!tr) return;

  const tbodyOrTable = tr.parentNode;
  tr.remove();

  if (tbodyOrTable.querySelectorAll('tr').length === 0) {
    const table = tbodyOrTable.closest('table');
    if (table) table.remove();
  }

  activeTableTd.value = null;
  if (quillInstance.value) {
    form.content = quillInstance.value.root.innerHTML;
  }
};

const addColumnToTable = () => {
  const bt = getBetterTableModule();
  if (bt && typeof bt.insertColumnRight === 'function') {
    bt.insertColumnRight();
    if (quillInstance.value?.root) form.content = quillInstance.value.root.innerHTML;
    return;
  }

  if (!activeTableTd.value) return;
  const cellIndex = activeTableTd.value.cellIndex;
  const table = activeTableTd.value.closest('table');
  if (!table) return;

  const rows = table.querySelectorAll('tr');
  rows.forEach((row, rIdx) => {
    const cells = row.children;
    if (cells[cellIndex]) {
      const newCell = document.createElement('td');
      newCell.className = cells[cellIndex].className;
      newCell.setAttribute('contenteditable', 'true');
      newCell.textContent = rIdx === 0 ? 'Header' : 'Data';
      row.insertBefore(newCell, cells[cellIndex].nextSibling);
    }
  });

  if (quillInstance.value) {
    form.content = quillInstance.value.root.innerHTML;
  }
};

const deleteColumnFromTable = () => {
  const bt = getBetterTableModule();
  if (bt && typeof bt.deleteColumn === 'function') {
    bt.deleteColumn();
    if (quillInstance.value?.root) form.content = quillInstance.value.root.innerHTML;
    return;
  }

  if (!activeTableTd.value) return;
  const cellIndex = activeTableTd.value.cellIndex;
  const table = activeTableTd.value.closest('table');
  if (!table) return;

  const rows = table.querySelectorAll('tr');
  rows.forEach(row => {
    const cells = row.children;
    if (cells[cellIndex]) {
      cells[cellIndex].remove();
    }
  });

  if (table.querySelectorAll('td').length === 0) {
    table.remove();
  }

  activeTableTd.value = null;
  if (quillInstance.value) {
    form.content = quillInstance.value.root.innerHTML;
  }
};

const deleteEntireTable = () => {
  const bt = getBetterTableModule();
  if (bt && typeof bt.deleteTable === 'function') {
    bt.deleteTable();
    if (quillInstance.value?.root) form.content = quillInstance.value.root.innerHTML;
    return;
  }

  if (!activeTableTd.value) return;
  const table = activeTableTd.value.closest('table');
  if (table) table.remove();
  activeTableTd.value = null;

  if (quillInstance.value) {
    form.content = quillInstance.value.root.innerHTML;
  }
};

// ----------------------------------------------------
// MANUAL & EXCEL CONVERTER TABLE GENERATOR MODAL LOGIC
// ----------------------------------------------------
const showTableModal = ref(false);
const tableInputMode = ref('excel'); // 'excel' or 'manual'
const tableRows = ref(4);
const tableCols = ref(4);
const tableTheme = ref('emerald'); // emerald, slate, transparent
const rawTableExcelText = ref('');

const clearTableModalData = () => {
  rawTableExcelText.value = '';
};

const parsedTableFromExcel = computed(() => {
  const raw = (rawTableExcelText.value || '').trim();
  if (!raw) return null;

  const lines = raw.split(/\r?\n/).filter(l => l.trim().length > 0);
  if (lines.length === 0) return null;

  const firstLine = lines[0];
  let delimiter = '\t';
  if (firstLine.includes('\t')) delimiter = '\t';
  else if (firstLine.includes(';')) delimiter = ';';
  else if (firstLine.includes(',')) delimiter = ',';

  const headers = parseCsvRow(firstLine, delimiter);
  const rows = [];
  for (let i = 1; i < lines.length; i++) {
    rows.push(parseCsvRow(lines[i], delimiter));
  }
  return { headers, rows };
});

const insertManualTable = () => {
  const rows = Math.max(1, Math.min(20, parseInt(tableRows.value) || 4));
  const cols = Math.max(1, Math.min(10, parseInt(tableCols.value) || 4));

  const bt = getBetterTableModule();

  if (tableInputMode.value === 'excel' && parsedTableFromExcel.value) {
    const { headers, rows: tableData } = parsedTableFromExcel.value;
    const totalRows = tableData.length + 1;
    const totalCols = headers.length;

    if (bt && typeof bt.insertTable === 'function') {
      bt.insertTable(totalRows, totalCols);
      setTimeout(() => {
        try {
          const tableEl = quillInstance.value.root.querySelector('table.quill-better-table, table');
          if (tableEl) {
            const trs = tableEl.querySelectorAll('tr');
            if (trs[0]) {
              const ths = trs[0].querySelectorAll('td, th');
              headers.forEach((h, i) => {
                if (ths[i]) ths[i].textContent = h || '';
              });
            }
            tableData.forEach((r, rIdx) => {
              const tr = trs[rIdx + 1];
              if (tr) {
                const tds = tr.querySelectorAll('td, th');
                r.forEach((cellVal, cIdx) => {
                  if (tds[cIdx]) tds[cIdx].textContent = cellVal || '';
                });
              }
            });
            form.content = quillInstance.value.root.innerHTML;
          }
        } catch (err) {
          console.warn('Better table populate error:', err);
        }
      }, 50);
    } else {
      let tableClass = "w-full text-sm border-collapse border border-emerald-950/40 bg-[#090b0a] rounded-xl overflow-hidden shadow-xl";
      let headerCellClass = "p-3 text-left font-bold bg-emerald-950/90 text-emerald-300 border border-emerald-950/50";
      let cellClass = "p-3 border border-emerald-950/30 text-slate-200";

      let html = `<p><br></p>\n<div class="custom-table-wrapper my-6 overflow-x-auto">\n<table class="${tableClass}">\n<tr class="header-row">\n`;
      headers.forEach(h => {
        html += `<td class="${headerCellClass}" contenteditable="true">${h || '-'}</td>\n`;
      });
      html += `</tr>\n`;
      tableData.forEach(r => {
        html += `<tr>\n`;
        headers.forEach((_, colIdx) => {
          html += `<td class="${cellClass}" contenteditable="true">${r[colIdx] !== undefined ? r[colIdx] : ''}</td>\n`;
        });
        html += `</tr>\n`;
      });
      html += `</table>\n</div>\n<p><br></p>`;
      insertHtmlSnippet(html);
    }
  } else {
    if (bt && typeof bt.insertTable === 'function') {
      bt.insertTable(rows, cols);
      setTimeout(() => {
        if (quillInstance.value?.root) form.content = quillInstance.value.root.innerHTML;
      }, 50);
    } else {
      let tableClass = "w-full text-sm border-collapse border border-emerald-950/40 bg-[#090b0a] rounded-xl overflow-hidden shadow-xl";
      let headerCellClass = "p-3 text-left font-bold bg-emerald-950/90 text-emerald-300 border border-emerald-950/50";
      let cellClass = "p-3 border border-emerald-950/30 text-slate-200";

      let html = `<p><br></p>\n<div class="custom-table-wrapper my-6 overflow-x-auto">\n<table class="${tableClass}">\n<tr class="header-row">\n`;
      for (let c = 1; c <= cols; c++) {
        html += `<td class="${headerCellClass}" contenteditable="true">Header ${c}</td>\n`;
      }
      html += `</tr>\n`;

      for (let r = 1; r <= rows; r++) {
        html += `<tr>\n`;
        for (let c = 1; c <= cols; c++) {
          html += `<td class="${cellClass}" contenteditable="true"></td>\n`;
        }
        html += `</tr>\n`;
      }
      html += `</table>\n</div>\n<p><br></p>`;

      insertHtmlSnippet(html);
    }
  }

  showTableModal.value = false;
};

// ----------------------------------------------------
// MANUAL & EXCEL/CSV CHART GENERATOR MODAL LOGIC (QuickChart Engine)
// ----------------------------------------------------
const showChartModal = ref(false);
const chartInputMode = ref('excel'); // 'excel' or 'manual'
const chartTitle = ref('');
const chartType = ref('line'); // line (default for stock historical), bar, pie, doughnut
const chartLabels = ref('2021, 2022, 2023, 2024, 2025F');
const chartValues = ref('32.2, 51.4, 60.4, 63.5, 71.0');
const chartThemeColor = ref('#10b981'); // Emerald

// Interactive Column Selection & Filtering State
const selectedXColumnIndex = ref(0);
const selectedSeriesIndices = ref([1]);
const reverseDataOrder = ref(true); // default true for historical stock CSVs (newest first -> reverse to oldest first)
const maxDataLimit = ref('50'); // '30', '50', '100', 'all'
const rawExcelCsvText = ref(''); // Default EMPTY as requested!

const clearChartModalData = () => {
  rawExcelCsvText.value = '';
  chartTitle.value = '';
  chartLabels.value = '';
  chartValues.value = '';
  selectedSeriesIndices.value = [];
  selectedXColumnIndex.value = 0;
};

const handleCsvFileUpload = (e) => {
  const file = e.target.files[0];
  if (!file) return;
  const reader = new FileReader();
  reader.onload = (evt) => {
    rawExcelCsvText.value = evt.target.result || '';
  };
  reader.readAsText(file);
};

const parseCsvRow = (str, sep) => {
  const result = [];
  let current = '';
  let inQuotes = false;
  for (let i = 0; i < str.length; i++) {
    const char = str[i];
    if (char === '"' || char === "'") {
      inQuotes = !inQuotes;
    } else if (char === sep && !inQuotes) {
      result.push(current.trim().replace(/^["']|["']$/g, ''));
      current = '';
    } else {
      current += char;
    }
  }
  result.push(current.trim().replace(/^["']|["']$/g, ''));
  return result;
};

const parseFormattedNumber = (valStr) => {
  if (!valStr || typeof valStr !== 'string') return 0;
  let s = valStr.trim();
  if (!s) return 0;

  // Strip percentage sign
  s = s.replace(/%$/, '').trim();

  // Strip volume / multiplier suffix if any (e.g. B, M, K)
  const lastChar = s.slice(-1).toUpperCase();
  if (['B', 'M', 'K'].includes(lastChar)) {
    s = s.slice(0, -1).trim();
  }

  // Indonesian / European format vs US format
  if (s.includes('.') && s.includes(',')) {
    if (s.lastIndexOf('.') < s.lastIndexOf(',')) {
      s = s.replace(/\./g, '').replace(',', '.');
    } else {
      s = s.replace(/,/g, '');
    }
  } else if (s.includes(',')) {
    s = s.replace(',', '.');
  }

  const num = parseFloat(s);
  return isNaN(num) ? 0 : num;
};

const parsedCsvRawStructure = computed(() => {
  const raw = rawExcelCsvText.value || '';
  const lines = raw.trim().split(/\r?\n/).filter(line => line.trim().length > 0);
  if (lines.length === 0) return { headers: [], rows: [], delimiter: ',' };

  const firstLine = lines[0];
  let delimiter = ',';
  if (firstLine.includes('\t')) delimiter = '\t';
  else if (firstLine.includes(';')) delimiter = ';';

  let headers = parseCsvRow(firstLine, delimiter);
  // Remove empty trailing header fields (e.g. trailing comma)
  while (headers.length > 0 && !headers[headers.length - 1]) {
    headers.pop();
  }

  const rows = [];
  for (let i = 1; i < lines.length; i++) {
    const cols = parseCsvRow(lines[i], delimiter);
    if (cols.some(c => c.length > 0)) {
      rows.push(cols);
    }
  }

  return { headers, rows, delimiter };
});

const detectedCsvColumns = computed(() => {
  const { headers } = parsedCsvRawStructure.value;
  return headers.map((header, idx) => ({
    index: idx,
    label: header || `Kolom ${idx + 1}`
  }));
});

const isClosePriceHeader = (headerLabel) => {
  if (!headerLabel) return false;
  const s = headerLabel.toLowerCase().trim();
  return (
    s === 'harga' ||
    s === 'close' ||
    s === 'penutupan' ||
    s === 'terakhir' ||
    s === 'last' ||
    s.includes('close') ||
    s.includes('harga') ||
    s.includes('penutupan')
  );
};

const isSecondaryOhlcHeader = (headerLabel) => {
  if (!headerLabel) return false;
  const s = headerLabel.toLowerCase().trim();
  return (
    s.includes('open') ||
    s.includes('pembukaan') ||
    s.includes('high') ||
    s.includes('tinggi') ||
    s.includes('low') ||
    s.includes('rendah') ||
    s.includes('vol') ||
    s.includes('prb') ||
    s.includes('chg') ||
    s.includes('%')
  );
};

// Auto adjust selected series when CSV text / columns change (Auto select Close price only!)
watch(detectedCsvColumns, (cols) => {
  if (cols.length > 1) {
    // Auto detect X axis (Date / Tanggal)
    const dateCol = cols.find(c => {
      const lbl = c.label.toLowerCase();
      return lbl.includes('tanggal') || lbl.includes('date') || lbl.includes('tahun') || lbl.includes('waktu');
    });
    if (dateCol) {
      selectedXColumnIndex.value = dateCol.index;
    } else {
      selectedXColumnIndex.value = 0;
    }

    // Auto select ONLY the Close / Harga column (eliminating Open, High, Low, Vol)
    const closeCol = cols.find(c => c.index !== selectedXColumnIndex.value && isClosePriceHeader(c.label));
    if (closeCol) {
      selectedSeriesIndices.value = [closeCol.index];
    } else {
      const primaryDataCol = cols.find(c => c.index !== selectedXColumnIndex.value && !isSecondaryOhlcHeader(c.label));
      if (primaryDataCol) {
        selectedSeriesIndices.value = [primaryDataCol.index];
      } else {
        const availableDataCols = cols.filter(c => c.index !== selectedXColumnIndex.value).map(c => c.index);
        selectedSeriesIndices.value = availableDataCols.length > 0 ? [availableDataCols[0]] : [];
      }
    }
  } else {
    selectedSeriesIndices.value = [];
  }
}, { immediate: true });

const toggleSeriesColumn = (colIdx) => {
  const idx = selectedSeriesIndices.value.indexOf(colIdx);
  if (idx > -1) {
    selectedSeriesIndices.value.splice(idx, 1);
  } else {
    selectedSeriesIndices.value.push(colIdx);
  }
};

const selectAllSeriesColumns = () => {
  selectedSeriesIndices.value = detectedCsvColumns.value
    .filter(c => c.index !== selectedXColumnIndex.value)
    .map(c => c.index);
};

const resetToFirstSeriesColumn = () => {
  const closeCol = detectedCsvColumns.value.find(
    c => c.index !== selectedXColumnIndex.value && isClosePriceHeader(c.label)
  );
  if (closeCol) {
    selectedSeriesIndices.value = [closeCol.index];
  } else {
    const firstData = detectedCsvColumns.value.find(c => c.index !== selectedXColumnIndex.value);
    if (firstData) {
      selectedSeriesIndices.value = [firstData.index];
    }
  }
};

const parsedChartData = computed(() => {
  if (chartInputMode.value === 'excel') {
    const { headers, rows } = parsedCsvRawStructure.value;
    if (rows.length === 0) return { labels: [], datasets: [] };

    let processedRows = [...rows];

    if (reverseDataOrder.value) {
      processedRows.reverse();
    }

    if (maxDataLimit.value !== 'all') {
      const limit = parseInt(maxDataLimit.value) || 50;
      if (processedRows.length > limit) {
        processedRows = processedRows.slice(-limit);
      }
    }

    const xIdx = selectedXColumnIndex.value;
    const labels = processedRows.map(r => r[xIdx] || '');

    const activeSeries = selectedSeriesIndices.value.length > 0
      ? selectedSeriesIndices.value
      : (headers.length > 1 ? [1] : []);

    const palette = ['#10b981', '#3b82f6', '#f59e0b', '#f43f5e', '#8b5cf6', '#06b6d4', '#ec4899', '#eab308', '#a855f7'];

    const datasets = activeSeries.map((sIdx, colorIdx) => {
      const seriesLabel = headers[sIdx] || `Seri ${sIdx + 1}`;
      const seriesData = processedRows.map(r => parseFormattedNumber(r[sIdx]));

      return {
        label: seriesLabel,
        data: seriesData,
        backgroundColor: chartType.value === 'line' ? 'transparent' : palette[colorIdx % palette.length],
        borderColor: palette[colorIdx % palette.length],
        borderWidth: 2,
        fill: chartType.value === 'line' ? false : true
      };
    });

    return { labels, datasets };
  } else {
    const labels = (chartLabels.value || '').split(',').map(s => s.trim());
    const values = (chartValues.value || '').split(',').map(s => parseFormattedNumber(s.trim()));

    return {
      labels,
      datasets: [{
        label: chartTitle.value || 'Data Riset',
        data: values,
        backgroundColor: chartType.value === 'line' ? 'rgba(16, 185, 129, 0.2)' : chartThemeColor.value,
        borderColor: chartThemeColor.value,
        borderWidth: 2,
        fill: chartType.value === 'line'
      }]
    };
  }
});

const previewChartUrl = computed(() => {
  const { labels, datasets } = parsedChartData.value;

  const chartConfig = {
    type: chartType.value || 'line',
    data: {
      labels: labels,
      datasets: datasets
    },
    options: {
      title: {
        display: !!chartTitle.value,
        text: chartTitle.value,
        fontColor: '#ffffff',
        fontSize: 16,
        fontStyle: 'bold'
      },
      legend: {
        display: datasets.length > 1 || (datasets[0] && datasets[0].label !== 'Data Riset'),
        labels: { fontColor: '#cbd5e1' }
      },
      scales: (chartType.value === 'pie' || chartType.value === 'doughnut') ? {} : {
        xAxes: [{ ticks: { fontColor: '#94a3b8' }, gridLines: { color: 'rgba(255,255,255,0.1)' } }],
        yAxes: [{ ticks: { fontColor: '#94a3b8' }, gridLines: { color: 'rgba(255,255,255,0.1)' } }]
      }
    }
  };

  return `https://quickchart.io/chart?c=${encodeURIComponent(JSON.stringify(chartConfig))}&bkg=transparent&w=800&h=420&f=png`;
});

const insertManualChart = () => {
  const chartHtml = `<p class="my-6 text-center"><img src="${previewChartUrl.value}" alt="${chartTitle.value}" class="max-w-full rounded-xl border border-emerald-950/40 shadow-xl inline-block" /><br/><em class="text-xs text-slate-400 mt-1.5 inline-block">Sumber: Olahan Data Riset Analis (${chartTitle.value})</em></p><p></p>`;
  insertHtmlSnippet(chartHtml);
  showChartModal.value = false;
};

const insertDivider = () => {
  const hrHtml = `<hr class="my-8 border-t border-emerald-950/60" /><p></p>`;
  insertHtmlSnippet(hrHtml);
};
</script>

<template>
  <Head :title="isEdit ? 'Edit Artikel' : 'Tambah Artikel'" />

  <AdminLayout>
    <div class="space-y-8 pb-12">
      <!-- Header -->
      <div class="flex items-center justify-between">
        <div class="flex items-center gap-4">
          <Link :href="route('admin.articles.index')" class="p-2 bg-[#121614] border border-emerald-950/25 hover:bg-[#090b0a] rounded-xl text-slate-400 hover:text-slate-200 transition-colors">
            <ChevronLeft class="w-5 h-5" />
          </Link>
          <div>
            <h2 class="text-3xl font-extrabold tracking-tight text-white">
              {{ isEdit ? 'Edit Artikel' : 'Tambah Artikel' }}
            </h2>
            <p class="text-sm text-slate-400 mt-1">
              Isi detail dan artikel panjang HTML menggunakan editor profesional di bawah ini.
            </p>
          </div>
        </div>

        <!-- LIVE PREVIEW BUTTON AT HEADER -->
        <button 
          type="button" 
          @click="openPreviewModal"
          class="px-4 py-2.5 bg-emerald-950/80 hover:bg-emerald-900 border border-emerald-500/40 text-emerald-300 text-xs font-bold rounded-xl flex items-center gap-2 transition-all cursor-pointer shadow-lg shadow-emerald-950/40 active:scale-95"
        >
          <Eye class="w-4 h-4 text-emerald-400" />
          <span>👁️ Pratinjau / Preview Live</span>
        </button>
      </div>

      <!-- Approval Notice Banner if Pending Approval -->
      <div v-if="props.article?.status === 'pending_approval'" class="p-4 bg-amber-500/10 border border-amber-500/30 rounded-xl flex items-center justify-between gap-4 text-amber-300 text-xs">
        <div class="flex items-center gap-3">
          <Info class="w-5 h-5 shrink-0 text-amber-400" />
          <div>
            <strong class="font-bold text-amber-200 block">Artikel Menunggu Approval:</strong>
            Artikel ini dibuat/diajukan oleh {{ typeof props.article.author === 'object' ? props.article.author?.name : props.article.author }}. Ubah status ke "Published" lalu simpan untuk menayangkan, atau pilih "Ditolak" untuk mengirim catatan revisi.
          </div>
        </div>
      </div>

      <form ref="formRef" @submit.prevent="saveArticle" class="bg-[#121614] border border-emerald-950/30 rounded-2xl overflow-hidden shadow-xl shadow-slate-950/20">
        <div class="p-6 md:p-8 space-y-6">
          <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            <!-- Title -->
            <div class="space-y-1 md:col-span-2">
              <label for="title" class="text-xs font-bold text-slate-400 uppercase tracking-wider">Judul Artikel</label>
              <input 
                id="title"
                v-model="form.title"
                type="text" 
                required
                class="w-full bg-[#090b0a] border border-emerald-950/40 rounded-xl px-4 py-2.5 text-sm text-slate-100 placeholder-slate-650 focus:outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 transition-all"
              />
              <div v-if="form.errors.title" class="text-xs text-rose-500 font-semibold">{{ form.errors.title }}</div>
            </div>

            <!-- Category & Badge -->
            <div class="space-y-1">
              <label for="category" class="text-xs font-bold text-slate-400 uppercase tracking-wider">Kategori</label>
              <select
                id="category"
                v-model="form.category"
                class="w-full bg-[#090b0a] border border-emerald-950/40 rounded-xl px-4 py-2.5 text-sm text-slate-100 focus:outline-none focus:border-emerald-500 transition-all"
              >
                <option value="">-- Pilih Kategori --</option>
                <option v-if="isLegacyCategory" :value="props.article.category">{{ props.article.category }} (Legacy)</option>
                <option v-for="cat in categoryOptions" :key="cat" :value="cat">{{ cat }}</option>
              </select>
              <p v-if="isLegacyCategory && form.category === props.article.category" class="text-[11px] text-amber-400/90">
                Artikel ini masih memakai kategori legacy. Anda dapat tetap mempertahankannya atau memilih kategori baku di atas.
              </p>
              <div v-if="form.errors.category || quickMetaForm.errors.category" class="text-xs text-rose-500 font-semibold">
                {{ form.errors.category || quickMetaForm.errors.category }}
              </div>
            </div>
            
            <div class="space-y-1">
              <label for="badge" class="text-xs font-bold text-slate-400 uppercase tracking-wider">Badge (Opsional)</label>
              <input 
                id="badge"
                v-model="form.badge"
                type="text" 
                class="w-full bg-[#090b0a] border border-emerald-950/40 rounded-xl px-4 py-2.5 text-sm text-slate-100 placeholder-slate-650 focus:outline-none focus:border-emerald-500 transition-all"
                placeholder="Contoh: Hot, Trending, Info"
              />
            </div>

            <div class="space-y-1">
              <label for="primary_ticker" class="text-xs font-bold text-slate-400 uppercase tracking-wider">Emiten Utama (Opsional)</label>
              <input 
                id="primary_ticker"
                v-model="form.primary_ticker"
                @input="form.primary_ticker = (form.primary_ticker || '').toUpperCase()"
                type="text" 
                maxlength="20"
                class="w-full bg-[#090b0a] border border-emerald-950/40 rounded-xl px-4 py-2.5 text-sm font-mono text-slate-100 placeholder-slate-650 focus:outline-none focus:border-emerald-500 transition-all"
                placeholder="Contoh: AADI, BBCA (kosongkan jika artikel umum/makro)"
              />
              <p class="text-[11px] text-slate-500">Isi hanya jika artikel membahas emiten tersebut sebagai topik utama agar muncul di tab Riset &amp; Artikel Terminal.</p>
            </div>

            <div class="space-y-1">
              <label for="sentiment" class="text-xs font-bold text-slate-400 uppercase tracking-wider">Sentimen</label>
              <select id="sentiment" v-model="form.sentiment" class="w-full bg-[#090b0a] border border-emerald-950/40 rounded-xl px-4 py-2.5 text-sm text-slate-100 focus:outline-none focus:border-emerald-500 transition-all">
                <option value="">Tidak ditampilkan</option>
                <option value="positive">Positif</option>
                <option value="neutral">Netral</option>
                <option value="negative">Negatif</option>
              </select>
            </div>

            <!-- Status -->
            <div class="space-y-1">
              <label for="status" class="text-xs font-bold text-slate-400 uppercase tracking-wider">Status Artikel</label>
              <select 
                id="status"
                v-model="form.status"
                class="w-full bg-[#090b0a] border border-emerald-950/40 rounded-xl px-4 py-2.5 text-sm text-slate-100 focus:outline-none focus:border-emerald-500 transition-all"
              >
                <option value="published">Published</option>
                <option value="pending_approval">Menunggu Approval</option>
                <option value="draft">Draft</option>
                <option value="rejected">Ditolak</option>
              </select>
              <div v-if="form.errors.status" class="text-xs text-rose-500 font-semibold">{{ form.errors.status }}</div>
            </div>

            <!-- Catatan Revisi (saat status Ditolak) -->
            <div v-if="form.status === 'rejected'" class="space-y-1 md:col-span-2">
              <label for="rejection_reason" class="text-xs font-bold text-rose-400 uppercase tracking-wider">Catatan Revisi untuk Mitra (Wajib)</label>
              <textarea
                id="rejection_reason"
                v-model="form.rejection_reason"
                rows="3"
                required
                placeholder="Tuliskan catatan revisi yang perlu diperbaiki oleh penulis/mitra..."
                class="w-full bg-[#090b0a] border border-rose-500/40 rounded-xl px-4 py-3 text-sm text-slate-100 focus:outline-none focus:border-rose-500 transition-all resize-none"
              ></textarea>
              <div v-if="form.errors.rejection_reason" class="text-xs text-rose-500 font-semibold">{{ form.errors.rejection_reason }}</div>
            </div>

            <!-- Premium Checkbox -->
            <div class="space-y-1 flex items-center pt-5">
              <label class="flex items-center gap-2 cursor-pointer bg-[#090b0a] border border-emerald-950/40 p-4 rounded-xl w-full">
                <input type="checkbox" v-model="form.is_paid" class="w-5 h-5 rounded text-emerald-600 focus:ring-emerald-500 bg-slate-900 border-slate-700" />
                <span class="text-sm font-semibold text-slate-200">Jadikan Artikel PREMIUM (Terkunci)</span>
              </label>
            </div>
            
            <!-- Cover Image -->
            <div class="space-y-1 md:col-span-2">
              <label for="image" class="text-xs font-bold text-slate-400 uppercase tracking-wider">Cover Image Artikel</label>
              <div 
                @dragover.prevent="isDragging = true"
                @dragleave.prevent="isDragging = false"
                @drop.prevent="handleDrop"
                :class="[
                  isDragging ? 'border-emerald-500 bg-emerald-500/5' : 'border-emerald-950/40 bg-[#090b0a]',
                  'border-2 border-dashed rounded-xl p-4 flex flex-col items-center justify-center text-center cursor-pointer transition-all duration-300 relative min-h-[120px]'
                ]"
              >
                <input 
                  id="image"
                  type="file" 
                  class="absolute inset-0 w-full h-full opacity-0 cursor-pointer" 
                  accept="image/*"
                  @change="handleImageChange"
                />

                <div v-if="imagePreview" class="relative group max-h-[100px] rounded overflow-hidden">
                  <img 
                    :src="imagePreview" 
                    alt="Cover Preview" 
                    class="max-w-full max-h-[100px] object-contain"
                  />
                </div>
                <div v-else class="flex flex-col items-center gap-2">
                  <div class="p-2 bg-emerald-500/10 rounded-lg text-emerald-400 border border-emerald-500/20">
                    <ImageIcon class="w-5 h-5" />
                  </div>
                  <div>
                    <p class="text-xs font-semibold text-slate-200">Klik atau Drag Cover ke sini</p>
                    <p class="text-[10px] text-slate-500 mt-0.5">Maks 5MB (JPG, PNG)</p>
                  </div>
                </div>
              </div>
              <div v-if="quickMetaForm.errors.image" class="text-xs text-rose-500 font-semibold mt-1">
                {{ quickMetaForm.errors.image }}
              </div>

              <!-- Quick Save Metadata & Cover Panel (Edit Mode Only) -->
              <div v-if="isEdit" class="mt-3 p-3.5 bg-[#090b0a] border border-emerald-500/25 rounded-xl flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div class="text-xs text-slate-400 leading-relaxed">
                  <strong class="text-emerald-300 font-bold block">Simpan Cepat Metadata Tanpa Rewrite</strong>
                  Hanya memperbarui <span class="text-slate-200 font-semibold">kategori</span>, <span class="text-slate-200 font-semibold">badge</span>, dan <span class="text-slate-200 font-semibold">cover</span>. Konten HTML, slug, status, dan 10 kolom SEO tidak diubah.
                </div>
                <button
                  type="button"
                  @click="saveQuickMetadata"
                  :disabled="quickMetaForm.processing"
                  class="shrink-0 inline-flex items-center justify-center px-4 py-2 bg-emerald-600/20 hover:bg-emerald-600/30 border border-emerald-500/40 text-emerald-300 text-xs font-bold rounded-xl transition-all cursor-pointer disabled:opacity-50"
                >
                  <Save class="w-3.5 h-3.5 mr-1.5" />
                  {{ quickMetaForm.processing ? 'Menyimpan...' : 'Simpan Kategori, Badge & Cover Saja' }}
                </button>
              </div>
            </div>
          </div>

          <div class="space-y-1 mt-6">
            <label for="excerpt" class="text-xs font-bold text-slate-400 uppercase tracking-wider">Excerpt / Ringkasan Pendek</label>
            <textarea 
              id="excerpt"
              v-model="form.excerpt"
              rows="3"
              class="w-full bg-[#090b0a] border border-emerald-950/40 rounded-xl px-4 py-3 text-sm text-slate-100 focus:outline-none focus:border-emerald-500 transition-all resize-none"
            ></textarea>
          </div>

          <!-- Professional WordPress/Blogspot Style Editor Section for Admin -->
          <div :class="[
            isFullscreenEditor 
              ? 'fixed inset-0 z-50 bg-[#060807] p-6 overflow-y-auto flex flex-col gap-4 animate-fade-in' 
              : 'space-y-3 mt-6'
          ]">
            <!-- Header & Visual/HTML Mode Switcher -->
            <div class="flex flex-wrap items-center justify-between gap-3 bg-[#090b0a] p-3 rounded-xl border border-emerald-950/40 shadow-sm">
              <div class="flex items-center gap-2">
                <span class="text-xs font-extrabold uppercase tracking-wider text-emerald-400 px-2 py-0.5 rounded bg-emerald-950/60 border border-emerald-800/40">
                  ISI ARTIKEL RESEARCH (ADMIN)
                </span>
                <span class="text-xs text-slate-400 font-medium">
                  {{ isFullscreenEditor ? 'Mode Fullscreen (Tekan ESC untuk keluar)' : 'Editor Visual & HTML Raw' }}
                </span>
              </div>

              <div class="flex items-center gap-2 flex-wrap">
                <!-- Live Preview Button inside Editor Header -->
                <button 
                  type="button" 
                  @click="openPreviewModal"
                  class="px-3 py-1.5 bg-emerald-950/80 hover:bg-emerald-900 border border-emerald-500/40 text-emerald-300 text-xs font-bold rounded-lg flex items-center gap-1.5 transition-all cursor-pointer shadow-sm active:scale-95"
                  title="Tampilkan Pratinjau Tampilan Artikel Sebelum Disimpan"
                >
                  <Eye class="w-3.5 h-3.5 text-emerald-400" />
                  <span>👁️ Pratinjau Live</span>
                </button>

                <!-- Mode Switcher Tabs -->
                <div class="inline-flex p-1 bg-[#121614] border border-emerald-950/50 rounded-xl">
                  <button 
                    type="button" 
                    @click="isRawHtmlMode = false"
                    :class="[
                      !isRawHtmlMode ? 'bg-emerald-600 text-white shadow-md' : 'text-slate-400 hover:text-slate-200',
                      'px-3 py-1 rounded-lg text-xs font-semibold flex items-center gap-1.5 transition-all cursor-pointer'
                    ]"
                  >
                    <Eye class="w-3.5 h-3.5" />
                    Editor Visual
                  </button>
                  <button 
                    type="button" 
                    @click="isRawHtmlMode = true"
                    :class="[
                      isRawHtmlMode ? 'bg-emerald-600 text-white shadow-md' : 'text-slate-400 hover:text-slate-200',
                      'px-3 py-1 rounded-lg text-xs font-semibold flex items-center gap-1.5 transition-all cursor-pointer'
                    ]"
                  >
                    <Code class="w-3.5 h-3.5" />
                    Kode HTML (Raw)
                  </button>
                </div>

                <!-- Fullscreen Toggle Button -->
                <button 
                  type="button" 
                  @click="toggleFullscreenEditor"
                  :class="[
                    isFullscreenEditor 
                      ? 'bg-emerald-600 hover:bg-emerald-500 text-white shadow-lg border-emerald-400' 
                      : 'bg-[#121614] hover:bg-emerald-950/80 border-emerald-500/30 text-emerald-300',
                    'px-3 py-1.5 border rounded-lg text-xs font-bold flex items-center gap-1.5 transition-all cursor-pointer shadow-sm active:scale-95'
                  ]"
                  :title="isFullscreenEditor ? 'Keluar Mode Layar Penuh (Esc)' : 'Mode Layar Penuh / Distraction-Free (Fullscreen)'"
                >
                  <Maximize2 v-if="!isFullscreenEditor" class="w-3.5 h-3.5 text-emerald-400" />
                  <Minimize2 v-else class="w-3.5 h-3.5 text-white" />
                  <span>{{ isFullscreenEditor ? 'Keluar Fullscreen' : 'Mode Fullscreen' }}</span>
                </button>
              </div>
            </div>

            <!-- Equity Research Fast Insert Toolstrip -->
            <div class="flex flex-wrap items-center gap-2 p-2 bg-[#090b0a]/80 border border-emerald-950/30 rounded-xl">
              <span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider px-2">Alat Riset:</span>
              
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
                class="px-2.5 py-1.5 bg-[#121614] hover:bg-emerald-950/80 border border-emerald-500/30 rounded-lg text-xs font-semibold text-emerald-400 flex items-center gap-1.5 transition-all cursor-pointer disabled:opacity-50"
                title="Unggah & Sisipkan Gambar/Grafik ke Sela-Sela Tulisan"
              >
                <ImageIcon class="w-3.5 h-3.5" />
                {{ isUploadingEditorImage ? 'Uploading...' : 'Sisipkan Gambar/Grafik' }}
              </button>

              <!-- Manual & CSV/Excel Chart Button -->
              <button 
                type="button" 
                @click="openChartModal" 
                class="px-2.5 py-1.5 bg-[#121614] hover:bg-emerald-950/80 border border-emerald-500/30 rounded-lg text-xs font-semibold text-emerald-300 flex items-center gap-1.5 transition-all cursor-pointer"
                title="Buat & Sisipkan Grafik Riset Saham dari Copas Excel/CSV atau Manual"
              >
                <BarChart3 class="w-3.5 h-3.5 text-emerald-400" />
                + Buat Grafik Riset
              </button>

              <!-- Rapikan Paragraf Button -->
              <button 
                type="button" 
                @click="formatParagraphSpacing" 
                class="px-2.5 py-1.5 bg-[#121614] hover:bg-emerald-950/80 border border-emerald-500/30 rounded-lg text-xs font-semibold text-emerald-300 flex items-center gap-1.5 transition-all cursor-pointer"
                title="Rapikan spasi dan jarak antar paragraf yang rapat setelah copy-paste"
              >
                <AlignLeft class="w-3.5 h-3.5 text-emerald-400" />
                Rapikan Paragraf
              </button>

              <!-- Insert Valuation Table -->
              <button 
                type="button" 
                @click="insertValuationTable" 
                class="px-2.5 py-1.5 bg-[#121614] hover:bg-emerald-950/80 border border-emerald-500/30 rounded-lg text-xs font-semibold text-emerald-300 flex items-center gap-1.5 transition-all cursor-pointer"
                title="Sisipkan Tabel Keuangan/Valuasi Saham Siap Isi"
              >
                <Table class="w-3.5 h-3.5 text-emerald-400" />
                Tabel Valuasi
              </button>

              <!-- Insert Target Price Box -->
              <button 
                type="button" 
                @click="insertTargetPriceBox" 
                class="px-2.5 py-1.5 bg-[#121614] hover:bg-emerald-950/80 border border-emerald-500/30 rounded-lg text-xs font-semibold text-emerald-300 flex items-center gap-1.5 transition-all cursor-pointer"
                title="Sisipkan Box Tesis & Target Price Rekomendasi"
              >
                <Target class="w-3.5 h-3.5 text-emerald-400" />
                Target Price & Tesis
              </button>

              <!-- Insert Risk Box -->
              <button 
                type="button" 
                @click="insertRiskBox" 
                class="px-2.5 py-1.5 bg-[#121614] hover:bg-emerald-950/80 border border-rose-500/30 rounded-lg text-xs font-semibold text-rose-300 flex items-center gap-1.5 transition-all cursor-pointer"
                title="Sisipkan Box Catatan Risiko Utama"
              >
                <AlertTriangle class="w-3.5 h-3.5 text-rose-400" />
                Box Catatan Risiko
              </button>

              <!-- Insert HR Divider -->
              <button 
                type="button" 
                @click="insertDivider" 
                class="px-2.5 py-1.5 bg-[#121614] hover:bg-slate-800 border border-slate-700 rounded-lg text-xs font-semibold text-slate-300 flex items-center gap-1.5 transition-all cursor-pointer"
                title="Sisipkan Garis Pembatas Bab"
              >
                <Minus class="w-3.5 h-3.5" />
                Garis Pembatas
              </button>

              <!-- HTML File Upload for Admin -->
              <input 
                type="file" 
                ref="fileInputRef" 
                accept=".html,.htm,.txt" 
                class="hidden" 
                @change="handleHtmlFileUpload" 
              />
              <button 
                type="button" 
                @click="fileInputRef?.click()" 
                class="px-2.5 py-1.5 bg-[#121614] hover:bg-slate-800 border border-slate-700 rounded-lg text-xs font-semibold text-slate-300 flex items-center gap-1.5 transition-all cursor-pointer ml-auto"
                title="Upload File HTML Lengkap"
              >
                <FileCode class="w-3.5 h-3.5 text-amber-400" />
                Import File HTML
              </button>
            </div>

            <!-- CANVA / NOTION STYLE FLOATING TABLE CONTEXT MENU CARD -->
            <div 
              v-if="activeTableTd" 
              class="fixed bottom-6 right-6 z-50 bg-[#121614]/95 backdrop-blur-xl border-2 border-emerald-500/80 rounded-2xl p-4 shadow-2xl space-y-3 w-64 animate-fade-in text-slate-100"
            >
              <div class="flex items-center justify-between border-b border-emerald-950/60 pb-2">
                <div class="flex items-center gap-2">
                  <TableIcon class="w-4 h-4 text-emerald-400" />
                  <span class="text-xs font-extrabold tracking-wide uppercase text-white">Opsi Tabel</span>
                </div>
                <button type="button" @click="activeTableTd = null" class="text-slate-400 hover:text-white p-0.5 cursor-pointer">
                  <X class="w-4 h-4" />
                </button>
              </div>

              <div class="space-y-1.5 text-xs font-medium">
                <!-- Hapus 1 baris -->
                <button 
                  type="button" 
                  @click="deleteRowFromTable" 
                  class="w-full px-3 py-2 bg-[#090b0a] hover:bg-rose-950/60 border border-rose-500/20 text-rose-300 rounded-xl flex items-center justify-between transition-all cursor-pointer shadow-sm active:scale-95"
                >
                  <div class="flex items-center gap-2">
                    <Trash2 class="w-4 h-4 text-rose-400" />
                    <span>Hapus 1 baris</span>
                  </div>
                </button>

                <!-- Tambahkan 1 baris -->
                <button 
                  type="button" 
                  @click="addRowToTable" 
                  class="w-full px-3 py-2 bg-emerald-950/60 hover:bg-emerald-900/80 border border-emerald-500/30 text-emerald-300 rounded-xl flex items-center justify-between transition-all cursor-pointer shadow-sm active:scale-95"
                >
                  <div class="flex items-center gap-2">
                    <Plus class="w-4 h-4 text-emerald-400" />
                    <span>Tambahkan 1 baris</span>
                  </div>
                </button>

                <div class="h-px bg-emerald-950/60 my-1"></div>

                <!-- Hapus 1 kolom -->
                <button 
                  type="button" 
                  @click="deleteColumnFromTable" 
                  class="w-full px-3 py-2 bg-[#090b0a] hover:bg-rose-950/60 border border-rose-500/20 text-rose-300 rounded-xl flex items-center justify-between transition-all cursor-pointer shadow-sm active:scale-95"
                >
                  <div class="flex items-center gap-2">
                    <Trash2 class="w-4 h-4 text-rose-400" />
                    <span>Hapus 1 kolom</span>
                  </div>
                </button>

                <!-- Tambahkan 1 kolom -->
                <button 
                  type="button" 
                  @click="addColumnToTable" 
                  class="w-full px-3 py-2 bg-emerald-950/60 hover:bg-emerald-900/80 border border-emerald-500/30 text-emerald-300 rounded-xl flex items-center justify-between transition-all cursor-pointer shadow-sm active:scale-95"
                >
                  <div class="flex items-center gap-2">
                    <Plus class="w-4 h-4 text-emerald-400" />
                    <span>Tambahkan 1 kolom</span>
                  </div>
                </button>

                <div class="h-px bg-emerald-950/60 my-1"></div>

                <!-- Hapus Tabel Entirely -->
                <button 
                  type="button" 
                  @click="deleteEntireTable" 
                  class="w-full px-3 py-2 bg-rose-900/40 hover:bg-rose-800/80 border border-rose-500/50 text-rose-200 font-bold rounded-xl flex items-center justify-between transition-all cursor-pointer shadow-md active:scale-95"
                >
                  <div class="flex items-center gap-2">
                    <X class="w-4 h-4 text-rose-300" />
                    <span>Hapus Seluruh Tabel</span>
                  </div>
                </button>
              </div>
            </div>

            <!-- FLOATING IMAGE MANIPULATION CARD -->
            <div 
              v-if="activeSelectedImage" 
              class="image-control-menu fixed bottom-6 left-1/2 -translate-x-1/2 z-50 bg-[#121614]/95 backdrop-blur-xl border-2 border-emerald-500/80 rounded-2xl p-3 shadow-2xl flex items-center gap-3 text-slate-100 animate-fade-in"
            >
              <div class="flex items-center gap-1.5 border-r border-emerald-950/60 pr-3">
                <ImageIcon class="w-4 h-4 text-emerald-400" />
                <span class="text-xs font-bold text-white">Kelola Gambar</span>
              </div>

              <!-- Quick Rotate, Crop & Edit -->
              <div class="flex items-center gap-1.5 border-r border-emerald-950/60 pr-3">
                <button type="button" @click="openCropModal" class="px-2.5 py-1 bg-emerald-950/80 hover:bg-emerald-900 border border-emerald-500/40 text-xs font-bold text-emerald-300 rounded-lg flex items-center gap-1.5 cursor-pointer shadow-sm active:scale-95" title="Buka Tool Potong Gambar (Crop Tool)">
                  <Crop class="w-3.5 h-3.5 text-emerald-400" />
                  <span>Potong / Crop</span>
                </button>
                <button type="button" @click="rotateImageDirectly" class="px-2.5 py-1 bg-[#090b0a] hover:bg-emerald-950 text-xs font-semibold text-emerald-300 rounded-lg border border-emerald-950/40 flex items-center gap-1.5 cursor-pointer" title="Putar Gambar 90 Derajat">
                  <RotateCw class="w-3.5 h-3.5 text-emerald-400" />
                  <span>Putar 90°</span>
                </button>
              </div>

              <!-- Size Options -->
              <div class="flex items-center gap-1 border-r border-emerald-950/60 pr-3">
                <span class="text-[10px] text-slate-400 uppercase font-bold mr-1">Ukuran:</span>
                <button type="button" @click="resizeSelectedImage('25%')" class="px-2 py-1 bg-[#090b0a] hover:bg-emerald-950 text-xs font-semibold text-emerald-300 rounded-lg border border-emerald-950/40 cursor-pointer">25%</button>
                <button type="button" @click="resizeSelectedImage('50%')" class="px-2 py-1 bg-[#090b0a] hover:bg-emerald-950 text-xs font-semibold text-emerald-300 rounded-lg border border-emerald-950/40 cursor-pointer">50%</button>
                <button type="button" @click="resizeSelectedImage('75%')" class="px-2 py-1 bg-[#090b0a] hover:bg-emerald-950 text-xs font-semibold text-emerald-300 rounded-lg border border-emerald-950/40 cursor-pointer">75%</button>
                <button type="button" @click="resizeSelectedImage('100%')" class="px-2 py-1 bg-[#090b0a] hover:bg-emerald-950 text-xs font-semibold text-emerald-300 rounded-lg border border-emerald-950/40 cursor-pointer">100%</button>
              </div>

              <!-- Alignment Options -->
              <div class="flex items-center gap-1 border-r border-emerald-950/60 pr-3">
                <span class="text-[10px] text-slate-400 uppercase font-bold mr-1">Posisi:</span>
                <button type="button" @click="alignSelectedImage('left')" class="p-1 bg-[#090b0a] hover:bg-emerald-950 text-slate-300 hover:text-white rounded-lg border border-emerald-950/40 cursor-pointer" title="Rata Kiri">
                  <AlignLeft class="w-4 h-4" />
                </button>
                <button type="button" @click="alignSelectedImage('center')" class="p-1 bg-[#090b0a] hover:bg-emerald-950 text-slate-300 hover:text-white rounded-lg border border-emerald-950/40 cursor-pointer" title="Rata Tengah">
                  <AlignCenter class="w-4 h-4" />
                </button>
                <button type="button" @click="alignSelectedImage('right')" class="p-1 bg-[#090b0a] hover:bg-emerald-950 text-slate-300 hover:text-white rounded-lg border border-emerald-950/40 cursor-pointer" title="Rata Kanan">
                  <AlignRight class="w-4 h-4" />
                </button>
              </div>

              <!-- Delete Image -->
              <button type="button" @click="deleteSelectedImage" class="px-2.5 py-1 bg-rose-950/60 hover:bg-rose-900 border border-rose-500/30 text-rose-300 text-xs font-semibold rounded-lg flex items-center gap-1 cursor-pointer">
                <Trash2 class="w-3.5 h-3.5 text-rose-400" />
                <span>Hapus</span>
              </button>

              <button type="button" @click="activeSelectedImage.classList.remove('ring-4', 'ring-emerald-500', 'rounded-lg'); activeSelectedImage = null;" class="text-slate-400 hover:text-white p-1 cursor-pointer">
                <X class="w-4 h-4" />
              </button>
            </div>

            <!-- WYSIWYG Visual Editor Mode -->
            <div 
              v-if="!isRawHtmlMode" 
              @paste="handleQuillPaste" 
              :class="[
                'bg-[#090b0a] border border-emerald-950/40 rounded-xl quill-wrapper article-editor-preview shadow-inner',
                isFullscreenEditor ? 'flex-1 flex flex-col min-h-[calc(100vh-200px)]' : ''
              ]"
            >
              <QuillEditor 
                :options="editorOptions"
                v-model:content="form.content" 
                contentType="html"
                @ready="onEditorReady"
                :style="{ minHeight: isFullscreenEditor ? 'calc(100vh - 280px)' : '480px', color: 'white' }"
              />
            </div>
            
            <!-- Raw HTML Code Editor Mode -->
            <div v-else class="bg-[#090b0a] border border-emerald-950/40 rounded-xl overflow-hidden shadow-inner">
              <div class="px-4 py-2 bg-[#121614] border-b border-emerald-950/40 text-xs font-semibold text-slate-400 flex items-center justify-between">
                <span>Mode Kode HTML Raw (WordPress Text Mode)</span>
                <span>Mendukung Tag HTML Kompleks & Class `.dcf-box`</span>
              </div>
              <textarea 
                v-model="form.content"
                class="w-full bg-transparent p-4 text-sm font-mono text-emerald-400 focus:outline-none focus:ring-1 focus:ring-emerald-500 leading-relaxed"
                style="min-height: 480px;"
                placeholder="Paste atau tuliskan kode HTML lengkap riset di sini..."
              ></textarea>
            </div>
          </div>

          <!-- Section Optimasi SEO & Meta Tags -->
          <SeoFormAccordion 
            :form="form" 
            :default-title="form.title" 
            :default-excerpt="form.excerpt" 
            :default-image="imagePreview" 
            content-type="Article" 
          />

        </div>

        <div class="px-6 py-4 bg-[#090b0a]/40 border-t border-emerald-950/30 flex items-center justify-between">
          <!-- Live Preview Action Button at Bottom -->
          <button 
            type="button" 
            @click="openPreviewModal"
            class="px-4 py-2.5 bg-emerald-950/80 hover:bg-emerald-900 border border-emerald-500/40 text-emerald-300 text-xs font-bold rounded-xl flex items-center gap-2 transition-all cursor-pointer active:scale-95"
          >
            <Eye class="w-4 h-4 text-emerald-400" />
            <span>👁️ Pratinjau / Preview Live</span>
          </button>

          <div class="flex items-center gap-3">
            <button
              v-if="form.status !== 'draft'"
              type="button"
              @click="saveAsDraft"
              :disabled="form.processing || !hasTitle"
              class="inline-flex items-center px-4 py-2.5 bg-slate-800 hover:bg-slate-700 disabled:opacity-50 text-xs font-bold text-slate-200 rounded-xl transition-all cursor-pointer"
            >
              <Save class="w-3.5 h-3.5 mr-1.5 text-slate-400" />
              Simpan Draft
            </button>

            <button 
              type="submit" 
              :disabled="form.processing || !isFormValid"
              :class="[
                form.status === 'rejected'
                  ? 'bg-rose-600 hover:bg-rose-700 shadow-rose-600/20'
                  : 'bg-emerald-600 hover:bg-emerald-700 shadow-emerald-600/20',
                'inline-flex items-center px-5 py-2.5 disabled:opacity-50 text-sm font-semibold text-white rounded-xl shadow-lg transition-all duration-200 cursor-pointer'
              ]"
            >
              <Save class="w-4 h-4 mr-2" />
              {{ primaryButtonLabel }}
            </button>
          </div>
        </div>
      </form>
    </div>

    <!-- LIVE ARTICLE PREVIEW MODAL -->
    <div v-if="showPreviewModal" class="fixed inset-0 z-[100] flex items-center justify-center p-4 bg-slate-950/80 backdrop-blur-md animate-fade-in overflow-y-auto">
      <div class="bg-[#0e1210] border border-emerald-500/30 rounded-2xl w-full max-w-4xl max-h-[90vh] flex flex-col shadow-2xl overflow-hidden my-auto">
        <!-- Modal Header -->
        <div class="flex items-center justify-between px-6 py-4 border-b border-emerald-950/60 bg-[#121614]">
          <div class="flex items-center gap-2.5">
            <div class="p-2 bg-emerald-500/10 rounded-xl text-emerald-400 border border-emerald-500/20">
              <Eye class="w-5 h-5" />
            </div>
            <div>
              <h3 class="text-base font-bold text-white">Live Preview / Pratinjau Tampilan Artikel Admin</h3>
              <p class="text-xs text-slate-400">Tampilan persis yang akan dilihat oleh pembaca di halaman publik</p>
            </div>
          </div>
          <button type="button" @click="showPreviewModal = false" class="text-slate-400 hover:text-white p-1.5 rounded-lg hover:bg-slate-800 transition-colors cursor-pointer">
            <X class="w-5 h-5" />
          </button>
        </div>

        <!-- Modal Content Preview Body -->
        <div class="p-6 md:p-8 overflow-y-auto space-y-6 flex-1 text-slate-100">
          <!-- Category & Status Badge -->
          <div class="flex items-center gap-2 flex-wrap">
            <span class="px-3 py-1 bg-emerald-950/80 text-emerald-300 border border-emerald-800/50 rounded-full text-xs font-bold uppercase tracking-wider">
              {{ form.category || 'Artikel Riset' }}
            </span>
            <span v-if="form.tags" class="text-xs text-slate-400 font-medium">
              Tags: {{ form.tags }}
            </span>
          </div>

          <!-- Article Title -->
          <h1 class="text-2xl md:text-4xl font-extrabold text-white leading-tight tracking-tight">
            {{ form.title || 'Judul Artikel Belum Diisi' }}
          </h1>

          <!-- Excerpt -->
          <p v-if="form.excerpt" class="text-base text-slate-300 italic border-l-4 border-emerald-500 pl-4 py-1 bg-emerald-950/20 rounded-r-xl">
            {{ form.excerpt }}
          </p>

          <!-- Cover Image -->
          <div v-if="imagePreview" class="rounded-2xl overflow-hidden border border-emerald-950/40 shadow-xl max-h-[400px]">
            <img :src="imagePreview" alt="Cover Preview" class="w-full h-full object-cover max-h-[400px]" />
          </div>

          <!-- Formatted Article Content Body -->
          <div class="border-t border-emerald-950/60 pt-6 mt-6">
            <div class="text-xs font-bold uppercase tracking-widest text-emerald-400 mb-4 flex items-center gap-2">
              <span>Isi Artikel</span>
              <div class="h-px flex-1 bg-emerald-950/60"></div>
            </div>
            <div 
              v-if="form.content" 
              class="prose prose-invert prose-emerald max-w-none text-slate-200 leading-relaxed text-sm md:text-base space-y-4 quill-wrapper ql-editor px-0"
              v-html="form.content"
            ></div>
            <div v-else class="text-sm text-slate-500 italic py-8 text-center bg-[#090b0a] rounded-xl border border-dashed border-emerald-950/40">
              (Belum ada isi konten artikel yang ditulis)
            </div>
          </div>
        </div>

        <!-- Modal Footer -->
        <div class="px-6 py-4 bg-[#090b0a] border-t border-emerald-950/60 flex items-center justify-between">
          <span class="text-xs text-slate-400">Mode Pratinjau Admin</span>
          <button 
            type="button" 
            @click="showPreviewModal = false" 
            class="px-5 py-2.5 bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold rounded-xl shadow-lg shadow-emerald-600/20 transition-all cursor-pointer active:scale-95"
          >
            Tutup Pratinjau & Lanjutkan Edit
          </button>
        </div>
      </div>
    </div>

    <!-- MODAL GENERATOR & CONVERTER TABEL EXCEL/CSV MANUAL -->
    <div v-if="showTableModal" class="fixed inset-0 z-50 bg-black/80 backdrop-blur-sm flex items-center justify-center p-4 overflow-y-auto">
      <div class="bg-[#121614] border border-emerald-500/30 rounded-2xl p-6 max-w-3xl w-full shadow-2xl space-y-5 my-8">
        <div class="flex items-center justify-between border-b border-emerald-950/50 pb-3">
          <div class="flex items-center gap-2">
            <TableIcon class="w-5 h-5 text-emerald-400" />
            <h3 class="text-lg font-bold text-white">Buat & Sisipkan Tabel Riset</h3>
          </div>
          <button @click="showTableModal = false" class="text-slate-400 hover:text-white p-1 cursor-pointer">
            <X class="w-5 h-5" />
          </button>
        </div>

        <div class="space-y-4">
          <!-- Input Mode Switcher -->
          <div class="flex bg-[#090b0a] p-1 rounded-xl border border-emerald-950/40">
            <button 
              type="button" 
              @click="tableInputMode = 'excel'" 
              class="flex-1 py-2 text-xs font-bold rounded-lg transition-all cursor-pointer"
              :class="tableInputMode === 'excel' ? 'bg-emerald-600 text-white shadow-md' : 'text-slate-400 hover:text-white'"
            >
              📊 Copas Excel / CSV ke Tabel (Cara Tercepat)
            </button>
            <button 
              type="button" 
              @click="tableInputMode = 'manual'" 
              class="flex-1 py-2 text-xs font-bold rounded-lg transition-all cursor-pointer"
              :class="tableInputMode === 'manual' ? 'bg-emerald-600 text-white shadow-md' : 'text-slate-400 hover:text-white'"
            >
              ✍️ Builder Tabel Manual
            </button>
          </div>

          <!-- Mode Copas Excel / CSV -->
          <div v-if="tableInputMode === 'excel'" class="space-y-3">
            <div>
              <label class="text-xs font-bold text-slate-400 uppercase tracking-wider block mb-1">Copas Tabel Dari Excel / Google Sheets</label>
              <textarea 
                v-model="rawTableExcelText" 
                rows="6" 
                class="w-full bg-[#090b0a] border border-emerald-950/40 rounded-xl p-3 text-xs font-mono text-slate-200 focus:outline-none focus:border-emerald-500 leading-relaxed" 
                placeholder="Salin/Copy tabel dari Microsoft Excel atau Google Sheets lalu Paste (Ctrl+V) di sini..."
              ></textarea>
              <p class="text-[11px] text-slate-400 italic mt-1">💡 Cukup blok sel tabel di Excel ➔ tekan Ctrl+C ➔ Paste (Ctrl+V) di sini. Tabel HTML otomatis terbentuk rapi.</p>
            </div>
          </div>

          <!-- Mode Manual Builder -->
          <div v-else class="space-y-4">
            <div class="grid grid-cols-2 gap-4">
              <div>
                <label class="text-xs font-bold text-slate-400 uppercase tracking-wider block mb-1">Jumlah Baris (Row)</label>
                <input type="number" min="1" max="20" v-model="tableRows" class="w-full bg-[#090b0a] border border-emerald-950/40 rounded-xl p-2.5 text-sm text-slate-100 focus:outline-none focus:border-emerald-500" />
              </div>
              <div>
                <label class="text-xs font-bold text-slate-400 uppercase tracking-wider block mb-1">Jumlah Kolom (Col)</label>
                <input type="number" min="1" max="10" v-model="tableCols" class="w-full bg-[#090b0a] border border-emerald-950/40 rounded-xl p-2.5 text-sm text-slate-100 focus:outline-none focus:border-emerald-500" />
              </div>
            </div>
          </div>

          <!-- Selection Tema Tabel -->
          <div>
            <label class="text-xs font-bold text-slate-400 uppercase tracking-wider block mb-1">Tema / Style Visual Tabel</label>
            <select v-model="tableTheme" class="w-full bg-[#090b0a] border border-emerald-950/40 rounded-xl p-2.5 text-sm text-slate-100 focus:outline-none focus:border-emerald-500">
              <option value="emerald">Tabel Riset Ekuitas (Emerald Dark Header)</option>
              <option value="slate">Tabel Standar (Slate Dark Header)</option>
              <option value="transparent">Tabel Minimalis Transparan</option>
            </select>
          </div>

          <!-- Pratinjau Live Hasil Tabel -->
          <div class="space-y-1">
            <label class="text-xs font-bold text-slate-400 uppercase tracking-wider block">Pratinjau Hasil Tabel:</label>
            <div class="bg-[#090b0a] border border-emerald-950/40 rounded-xl p-4 max-h-[260px] overflow-auto">
              <table v-if="tableInputMode === 'excel' && parsedTableFromExcel" class="w-full text-xs border-collapse border border-emerald-950/40 bg-[#0d110f] rounded-lg overflow-hidden">
                <thead>
                  <tr class="bg-emerald-950/80 text-emerald-300 font-bold border-b border-emerald-900/50">
                    <th v-for="(h, idx) in parsedTableFromExcel.headers" :key="idx" class="p-2.5 text-left border border-emerald-900/40">{{ h || `Header ${idx+1}` }}</th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-emerald-950/40 text-slate-200">
                  <tr v-for="(row, rIdx) in parsedTableFromExcel.rows" :key="rIdx" class="hover:bg-emerald-950/20">
                    <td v-for="(_, cIdx) in parsedTableFromExcel.headers" :key="cIdx" class="p-2.5 border border-emerald-950/30">
                      {{ row[cIdx] !== undefined ? row[cIdx] : '' }}
                    </td>
                  </tr>
                </tbody>
              </table>

              <div v-else-if="tableInputMode === 'excel'" class="text-center py-6 text-xs text-slate-500">
                Belum ada data tabel yang di-copas. Silakan paste tabel dari Excel ke dalam textarea di atas.
              </div>

              <table v-else class="w-full text-xs border-collapse border border-emerald-950/40 bg-[#0d110f] rounded-lg overflow-hidden">
                <thead>
                  <tr class="bg-emerald-950/80 text-emerald-300 font-bold border-b border-emerald-900/50">
                    <th v-for="c in Math.min(10, Math.max(1, parseInt(tableCols) || 4))" :key="c" class="p-2.5 text-left border border-emerald-900/40">Header {{ c }}</th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-emerald-950/40 text-slate-200">
                  <tr v-for="r in Math.min(20, Math.max(1, parseInt(tableRows) || 4))" :key="r" class="hover:bg-emerald-950/20">
                    <td v-for="c in Math.min(10, Math.max(1, parseInt(tableCols) || 4))" :key="c" class="p-2.5 border border-emerald-950/30"></td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>
        </div>

        <div class="flex items-center justify-between pt-2 border-t border-emerald-950/40">
          <button 
            type="button" 
            @click="clearTableModalData" 
            class="px-3 py-2 bg-rose-950/60 hover:bg-rose-900 border border-rose-500/30 text-rose-300 text-xs font-semibold rounded-xl flex items-center gap-1.5 transition-all cursor-pointer active:scale-95"
            title="Bersihkan Isi Data Tabel"
          >
            <Trash2 class="w-3.5 h-3.5 text-rose-400" />
            <span>Hapus / Clear Data</span>
          </button>

          <div class="flex items-center gap-3">
            <button type="button" @click="showTableModal = false" class="px-4 py-2 bg-slate-800 hover:bg-slate-700 text-slate-300 text-xs font-semibold rounded-xl cursor-pointer">Batal</button>
            <button type="button" @click="insertManualTable" class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold rounded-xl shadow-lg shadow-emerald-600/20 cursor-pointer">Sisipkan Tabel ke Artikel</button>
          </div>
        </div>
      </div>
    </div>

    <!-- MODAL GENERATOR GRAFIK RISET MANUAL & EXCEL/CSV MULTI-SERIES -->
    <div v-if="showChartModal" class="fixed inset-0 z-50 bg-black/80 backdrop-blur-sm flex items-center justify-center p-4 overflow-y-auto">
      <div class="bg-[#121614] border border-emerald-500/30 rounded-2xl p-6 max-w-2xl w-full shadow-2xl space-y-5 my-8">
        <div class="flex items-center justify-between border-b border-emerald-950/50 pb-3">
          <div class="flex items-center gap-2">
            <BarChart3 class="w-5 h-5 text-emerald-400" />
            <h3 class="text-lg font-bold text-white">Buat Grafik Riset Saham</h3>
          </div>
          <button @click="showChartModal = false" class="text-slate-400 hover:text-white p-1 cursor-pointer">
            <X class="w-5 h-5" />
          </button>
        </div>

        <div class="space-y-4">
          <!-- Input Mode Tab Switcher -->
          <div class="flex bg-[#090b0a] p-1 rounded-xl border border-emerald-950/40">
            <button 
              type="button" 
              @click="chartInputMode = 'excel'" 
              class="flex-1 py-2 text-xs font-bold rounded-lg transition-all cursor-pointer"
              :class="chartInputMode === 'excel' ? 'bg-emerald-600 text-white shadow-md' : 'text-slate-400 hover:text-white'"
            >
              📊 Copas Excel / CSV (Multi-Kolom Pilihan)
            </button>
            <button 
              type="button" 
              @click="chartInputMode = 'manual'" 
              class="flex-1 py-2 text-xs font-bold rounded-lg transition-all cursor-pointer"
              :class="chartInputMode === 'manual' ? 'bg-emerald-600 text-white shadow-md' : 'text-slate-400 hover:text-white'"
            >
              ✍️ Input Manual (1 Seri)
            </button>
          </div>

          <div>
            <label class="text-xs font-bold text-slate-400 uppercase tracking-wider block mb-1">Judul Grafik</label>
            <input type="text" v-model="chartTitle" class="w-full bg-[#090b0a] border border-emerald-950/40 rounded-xl p-2.5 text-sm text-slate-100 focus:outline-none focus:border-emerald-500" placeholder="Contoh: Pergerakan Harga Histori Composite / BBRI" />
          </div>

          <div class="grid grid-cols-2 gap-4">
            <div>
              <label class="text-xs font-bold text-slate-400 uppercase tracking-wider block mb-1">Tipe Grafik</label>
              <select v-model="chartType" class="w-full bg-[#090b0a] border border-emerald-950/40 rounded-xl p-2.5 text-sm text-slate-100 focus:outline-none focus:border-emerald-500">
                <option value="line">Grafik Garis (Line Chart - Rekomendasi Histori Saham)</option>
                <option value="bar">Diagram Batang (Bar Chart)</option>
                <option value="pie">Diagram Lingkaran (Pie Chart)</option>
                <option value="doughnut">Diagram Donut (Doughnut Chart)</option>
              </select>
            </div>
            <div v-if="chartInputMode === 'manual'">
              <label class="text-xs font-bold text-slate-400 uppercase tracking-wider block mb-1">Warna Tema Grafik</label>
              <select v-model="chartThemeColor" class="w-full bg-[#090b0a] border border-emerald-950/40 rounded-xl p-2.5 text-sm text-slate-100 focus:outline-none focus:border-emerald-500">
                <option value="#10b981">Emerald Green</option>
                <option value="#3b82f6">Cyan Blue</option>
                <option value="#f59e0b">Amber Gold</option>
                <option value="#f43f5e">Rose Red</option>
              </select>
            </div>
            <div v-else class="flex flex-col justify-end">
              <label class="text-xs font-bold text-slate-400 uppercase tracking-wider block mb-1">Upload File CSV (Opsional)</label>
              <input type="file" accept=".csv,.txt" @change="handleCsvFileUpload" class="text-xs text-slate-400 file:mr-3 file:py-2 file:px-3 file:rounded-xl file:border-0 file:text-xs file:font-semibold file:bg-emerald-950/80 file:text-emerald-300 hover:file:bg-emerald-900 cursor-pointer" />
            </div>
          </div>

          <!-- Mode Excel / CSV Input Area -->
          <div v-if="chartInputMode === 'excel'" class="space-y-3">
            <div>
              <label class="text-xs font-bold text-slate-400 uppercase tracking-wider block mb-1">Copas Data Dari Excel / CSV</label>
              <textarea 
                v-model="rawExcelCsvText" 
                rows="5" 
                class="w-full bg-[#090b0a] border border-emerald-950/40 rounded-xl p-3 text-xs font-mono text-slate-200 focus:outline-none focus:border-emerald-500 leading-relaxed" 
                placeholder="Tanggal, Harga, Pembukaan, Tinggi, Rendah, Vol., Prb.%"
              ></textarea>
              <p class="text-[11px] text-slate-400 italic mt-1">💡 Anda dapat meng-copas data tabel Excel/Google Sheets atau mengunggah file CSV dari pihak ketiga (Investing, Yahoo Finance, IDX).</p>
            </div>

            <!-- Interactive Column Selector Controls -->
            <div v-if="detectedCsvColumns.length > 0" class="p-3.5 bg-[#090b0a] border border-emerald-950/50 rounded-xl space-y-3">
              <div class="flex items-center justify-between border-b border-emerald-950/40 pb-2">
                <span class="text-xs font-bold text-emerald-400 uppercase tracking-wider flex items-center gap-1.5">
                  <Info class="w-4 h-4 text-emerald-400" /> Filter Kolom Data Grafik
                </span>
                <span class="text-[11px] text-slate-400">Terdeteksi {{ detectedCsvColumns.length }} Kolom ({{ parsedCsvRawStructure.rows.length }} Baris)</span>
              </div>

              <!-- Pick X Axis Column & Sampling -->
              <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                  <label class="text-[11px] font-bold text-slate-300 uppercase tracking-wider block mb-1">Sumbu X (Label Waktu/Tanggal)</label>
                  <select v-model="selectedXColumnIndex" class="w-full bg-[#121614] border border-emerald-900/40 rounded-lg p-2 text-xs text-slate-200 focus:outline-none focus:border-emerald-500">
                    <option v-for="col in detectedCsvColumns" :key="col.index" :value="col.index">
                      {{ col.label }} (Kolom {{ col.index + 1 }})
                    </option>
                  </select>
                </div>

                <div>
                  <label class="text-[11px] font-bold text-slate-300 uppercase tracking-wider block mb-1">Jumlah Baris Data Tampil</label>
                  <select v-model="maxDataLimit" class="w-full bg-[#121614] border border-emerald-900/40 rounded-lg p-2 text-xs text-slate-200 focus:outline-none focus:border-emerald-500">
                    <option value="30">30 Data Terakhir</option>
                    <option value="50">50 Data Terakhir (Rekomendasi)</option>
                    <option value="100">100 Data Terakhir</option>
                    <option value="all">Tampilkan Semua Baris Data</option>
                  </select>
                </div>
              </div>

              <!-- Select Data Series Columns (Pills / Checkboxes) -->
              <div>
                <div class="flex items-center justify-between mb-1.5">
                  <label class="text-[11px] font-bold text-slate-300 uppercase tracking-wider">Pilih Kolom Seri yang Ditampilkan</label>
                  <div class="flex gap-2">
                    <button type="button" @click="resetToFirstSeriesColumn" class="text-[10px] text-emerald-400 hover:underline font-semibold cursor-pointer">🎯 Hanya Harga Close</button>
                    <span class="text-slate-600">|</span>
                    <button type="button" @click="selectAllSeriesColumns" class="text-[10px] text-slate-400 hover:underline font-semibold cursor-pointer">Pilih Semua Kolom</button>
                  </div>
                </div>

                <div class="text-[11px] text-emerald-400/90 bg-emerald-950/40 p-2 rounded-lg border border-emerald-900/40 italic flex items-center gap-1.5 mb-2">
                  <span>💡</span> Kolom Open, High, Low, & Vol dieliminasi secara otomatis agar grafik tetap bersih.
                </div>
                
                <div class="flex flex-wrap gap-2 pt-1">
                  <template v-for="col in detectedCsvColumns" :key="col.index">
                    <button 
                      v-if="col.index !== selectedXColumnIndex"
                      type="button" 
                      @click="toggleSeriesColumn(col.index)"
                      :class="[
                        'px-2.5 py-1.5 rounded-lg text-xs font-semibold flex items-center gap-1.5 transition-all border cursor-pointer',
                        selectedSeriesIndices.includes(col.index) 
                          ? 'bg-emerald-950 border-emerald-500 text-emerald-300 shadow-sm' 
                          : 'bg-[#121614] border-slate-800 text-slate-400 hover:text-slate-200'
                      ]"
                    >
                      <Check v-if="selectedSeriesIndices.includes(col.index)" class="w-3.5 h-3.5 text-emerald-400" />
                      <span>{{ col.label }}</span>
                    </button>
                  </template>
                </div>
              </div>

              <!-- Data Order Reverse Toggle -->
              <div class="flex items-center gap-2 pt-1 border-t border-emerald-950/30">
                <input type="checkbox" id="reverseOrderAdmin" v-model="reverseDataOrder" class="rounded border-emerald-900 bg-[#121614] text-emerald-600 focus:ring-emerald-500 cursor-pointer" />
                <label for="reverseOrderAdmin" class="text-xs text-slate-300 cursor-pointer">
                  Balik Urutan Data (Lama ➔ Baru). <span class="text-slate-500 italic">(Aktifkan untuk file histori saham yang urutannya terbaru di paling atas)</span>
                </label>
              </div>
            </div>
          </div>

          <!-- Mode Input Manual -->
          <div v-else class="space-y-3">
            <div>
              <label class="text-xs font-bold text-slate-400 uppercase tracking-wider block mb-1">Label Sumbu X (Pisahkan dengan koma)</label>
              <input type="text" v-model="chartLabels" class="w-full bg-[#090b0a] border border-emerald-950/40 rounded-xl p-2.5 text-sm text-slate-100 focus:outline-none focus:border-emerald-500" placeholder="2021, 2022, 2023, 2024, 2025F" />
            </div>

            <div>
              <label class="text-xs font-bold text-slate-400 uppercase tracking-wider block mb-1">Nilai Data (Pisahkan dengan koma)</label>
              <input type="text" v-model="chartValues" class="w-full bg-[#090b0a] border border-emerald-950/40 rounded-xl p-2.5 text-sm text-slate-100 focus:outline-none focus:border-emerald-500" placeholder="32.2, 51.4, 60.4, 63.5, 71.0" />
            </div>
          </div>

          <!-- Live Preview Chart Box -->
          <div class="space-y-1">
            <div class="flex items-center justify-between">
              <label class="text-xs font-bold text-slate-400 uppercase tracking-wider block">Pratinjau Hasil Grafik:</label>
              <span class="text-[11px] text-slate-400" v-if="parsedChartData.datasets.length > 0">
                {{ parsedChartData.labels.length }} Titik Data | {{ parsedChartData.datasets.length }} Seri Output
              </span>
            </div>
            <div class="bg-[#090b0a] border border-emerald-950/40 rounded-xl p-3 flex justify-center items-center min-h-[180px]">
              <img :src="previewChartUrl" alt="Chart Preview" class="max-h-[220px] object-contain rounded" />
            </div>
          </div>
        </div>

        <div class="flex items-center justify-between pt-2 border-t border-emerald-950/40">
          <button 
            type="button" 
            @click="clearChartModalData" 
            class="px-3 py-2 bg-rose-950/60 hover:bg-rose-900 border border-rose-500/30 text-rose-300 text-xs font-semibold rounded-xl flex items-center gap-1.5 transition-all cursor-pointer active:scale-95"
            title="Bersihkan / Reset Isi Data Grafik"
          >
            <Trash2 class="w-3.5 h-3.5 text-rose-400" />
            <span>Hapus / Reset Data</span>
          </button>

          <div class="flex items-center gap-3">
            <button type="button" @click="showChartModal = false" class="px-4 py-2 bg-slate-800 hover:bg-slate-700 text-slate-300 text-xs font-semibold rounded-xl cursor-pointer">Batal</button>
            <button type="button" @click="insertManualChart" class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold rounded-xl shadow-lg shadow-emerald-600/20 cursor-pointer">Sisipkan Grafik ke Artikel</button>
          </div>
        </div>
      </div>
    </div>

    <!-- CROP GAMBAR MODAL (Cropper.js) -->
    <div v-if="showCropModal" class="fixed inset-0 z-[110] bg-black/85 backdrop-blur-md flex items-center justify-center p-4 overflow-y-auto animate-fade-in">
      <div class="bg-[#121614] border border-emerald-500/40 rounded-2xl p-6 max-w-3xl w-full shadow-2xl space-y-5 my-auto">
        <!-- Header -->
        <div class="flex items-center justify-between border-b border-emerald-950/60 pb-3">
          <div class="flex items-center gap-2">
            <div class="p-2 bg-emerald-500/10 rounded-xl text-emerald-400 border border-emerald-500/20">
              <Crop class="w-5 h-5" />
            </div>
            <div>
              <h3 class="text-lg font-bold text-white">Potong & Edit Gambar (Crop Tool)</h3>
              <p class="text-xs text-slate-400">Atur rasio pemotongan, rotasi, zoom, dan posisi gambar secara presisi</p>
            </div>
          </div>
          <button type="button" @click="closeCropModal" class="text-slate-400 hover:text-white p-1.5 rounded-lg hover:bg-slate-800 transition-colors cursor-pointer">
            <X class="w-5 h-5" />
          </button>
        </div>

        <!-- Cropper Container -->
        <div class="bg-[#090b0a] border border-emerald-950/50 rounded-xl p-3 max-h-[450px] flex items-center justify-center overflow-hidden">
          <img ref="cropImageElement" :src="cropImageSrc" class="max-w-full max-h-[400px] block" />
        </div>

        <!-- Toolbar Controls -->
        <div class="flex flex-wrap items-center justify-between gap-3 bg-[#090b0a] p-3 rounded-xl border border-emerald-950/40 text-xs">
          <!-- Aspect Ratios -->
          <div class="flex items-center gap-1.5 flex-wrap">
            <span class="font-bold text-slate-400 uppercase tracking-wider mr-1">Rasio:</span>
            <button type="button" @click="changeCropAspectRatio(NaN)" :class="[isNaN(cropAspectRatio) ? 'bg-emerald-600 text-white font-bold' : 'bg-[#121614] text-slate-300 hover:text-white', 'px-2.5 py-1 rounded-lg border border-emerald-950/40 cursor-pointer']">Bebas</button>
            <button type="button" @click="changeCropAspectRatio(16/9)" :class="[cropAspectRatio === 16/9 ? 'bg-emerald-600 text-white font-bold' : 'bg-[#121614] text-slate-300 hover:text-white', 'px-2.5 py-1 rounded-lg border border-emerald-950/40 cursor-pointer']">16:9</button>
            <button type="button" @click="changeCropAspectRatio(4/3)" :class="[cropAspectRatio === 4/3 ? 'bg-emerald-600 text-white font-bold' : 'bg-[#121614] text-slate-300 hover:text-white', 'px-2.5 py-1 rounded-lg border border-emerald-950/40 cursor-pointer']">4:3</button>
            <button type="button" @click="changeCropAspectRatio(1)" :class="[cropAspectRatio === 1 ? 'bg-emerald-600 text-white font-bold' : 'bg-[#121614] text-slate-300 hover:text-white', 'px-2.5 py-1 rounded-lg border border-emerald-950/40 cursor-pointer']">1:1</button>
          </div>

          <!-- Action Buttons (Rotate, Zoom, Flip) -->
          <div class="flex items-center gap-1.5 flex-wrap">
            <button type="button" @click="rotateCropper(-90)" class="px-2 py-1 bg-[#121614] hover:bg-emerald-950 text-slate-200 rounded-lg border border-emerald-950/40 cursor-pointer" title="Putar Kiri 90°">↩️ Putar -90°</button>
            <button type="button" @click="rotateCropper(90)" class="px-2 py-1 bg-[#121614] hover:bg-emerald-950 text-slate-200 rounded-lg border border-emerald-950/40 cursor-pointer" title="Putar Kanan 90°">↪️ Putar +90°</button>
            <button type="button" @click="zoomCropper(0.1)" class="px-2 py-1 bg-[#121614] hover:bg-emerald-950 text-slate-200 rounded-lg border border-emerald-950/40 cursor-pointer" title="Perbesar">🔍+</button>
            <button type="button" @click="zoomCropper(-0.1)" class="px-2 py-1 bg-[#121614] hover:bg-emerald-950 text-slate-200 rounded-lg border border-emerald-950/40 cursor-pointer" title="Perkecil">🔍-</button>
            <button type="button" @click="resetCropper" class="px-2 py-1 bg-slate-800 hover:bg-slate-700 text-slate-200 rounded-lg cursor-pointer" title="Reset Pemotongan">🔄 Reset</button>
          </div>
        </div>

        <!-- Footer Actions -->
        <div class="flex items-center justify-between pt-2 border-t border-emerald-950/40">
          <button type="button" @click="closeCropModal" class="px-4 py-2 bg-slate-800 hover:bg-slate-700 text-slate-300 text-xs font-semibold rounded-xl cursor-pointer">Batal</button>
          <button type="button" @click="applyCroppedImage" class="px-5 py-2 bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold rounded-xl shadow-lg shadow-emerald-600/20 cursor-pointer flex items-center gap-1.5">
            <Check class="w-4 h-4" />
            <span>Terapkan Potongan Gambar</span>
          </button>
        </div>
      </div>
    </div>
  </AdminLayout>
</template>

<style>
/* Adjusting quill editor dark theme & WordPress style rich toolbar */
.quill-wrapper .ql-toolbar {
  background: #121614 !important;
  border: none !important;
  border-bottom: 1px solid rgba(255, 255, 255, 0.1) !important;
  padding: 10px !important;
}

.quill-wrapper .ql-container {
  border: none !important;
  font-family: inherit !important;
  font-size: 15px !important;
  line-height: 1.7 !important;
}

.quill-wrapper .ql-editor {
  min-height: 480px;
  color: #f1f5f9 !important;
  padding: 20px !important;
}

.quill-wrapper .ql-editor p,
.quill-wrapper .ql-editor div:not(.custom-table-wrapper):not(.chart-embed-wrapper) {
  margin-bottom: 1.25rem !important;
  line-height: 1.75 !important;
}

.quill-wrapper .ql-editor h1,
.quill-wrapper .ql-editor h2,
.quill-wrapper .ql-editor h3,
.quill-wrapper .ql-editor h4 {
  color: #ffffff !important;
  font-weight: 800 !important;
  margin-top: 1.5rem !important;
  margin-bottom: 0.75rem !important;
}

.quill-wrapper .ql-stroke {
  stroke: #94a3b8 !important;
}

.quill-wrapper .ql-fill {
  fill: #94a3b8 !important;
}

.quill-wrapper .ql-picker {
  color: #94a3b8 !important;
}

.quill-wrapper .ql-picker-options {
  background-color: #121614 !important;
  border: 1px solid rgba(16, 185, 129, 0.3) !important;
  border-radius: 8px !important;
}

.quill-wrapper .ql-active .ql-stroke {
  stroke: #10b981 !important;
}

.quill-wrapper .ql-active .ql-fill {
  fill: #10b981 !important;
}

.quill-wrapper .ql-active {
  color: #10b981 !important;
}

/* Sticky Floating Quill Editor Toolbar on Scroll */
.quill-wrapper .ql-toolbar.ql-snow {
  position: sticky !important;
  top: 80px !important;
  z-index: 30 !important;
  background-color: #0d110f !important;
  border-bottom: 1px solid rgba(16, 185, 129, 0.4) !important;
  border-top-left-radius: 0.75rem !important;
  border-top-right-radius: 0.75rem !important;
  box-shadow: 0 10px 25px rgba(0, 0, 0, 0.95) !important;
}

.quill-wrapper .ql-container.ql-snow {
  border-bottom-left-radius: 0.75rem !important;
  border-bottom-right-radius: 0.75rem !important;
}

.quill-wrapper .ql-editor img {
  max-width: 100% !important;
  border-radius: 0.75rem !important;
  margin: 1rem auto !important;
  display: block !important;
  border: 1px solid rgba(16, 185, 129, 0.3) !important;
  box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.5) !important;
}

/* Explicit Table Layout Styles inside Quill Editor */
.quill-wrapper .ql-editor .custom-table-wrapper,
.quill-wrapper .ql-editor table {
  width: 100% !important;
  border-collapse: collapse !important;
  margin: 0.5rem 0 !important;
  background-color: #090b0a !important;
  border-radius: 0.5rem !important;
  border: 1px solid rgba(16, 185, 129, 0.3) !important;
  box-shadow: none !important;
  display: table !important;
}

.quill-wrapper .ql-editor .custom-table-wrapper tr,
.quill-wrapper .ql-editor table tr {
  display: table-row !important;
}

.quill-wrapper .ql-editor .custom-table-wrapper td,
.quill-wrapper .ql-editor table td {
  display: table-cell !important;
  padding: 10px 14px !important;
  border: 1px solid rgba(16, 185, 129, 0.2) !important;
  color: #e2e8f0 !important;
  background-color: #0d110f !important;
  min-width: 100px !important;
}

.quill-wrapper .ql-editor .custom-table-wrapper tr:first-child td,
.quill-wrapper .ql-editor table tr:first-child td {
  background-color: rgba(6, 78, 59, 0.95) !important;
  color: #6ee7b7 !important;
  font-weight: 700 !important;
  border-bottom: 2px solid rgba(16, 185, 129, 0.5) !important;
}

.quill-wrapper .ql-editor .custom-table-wrapper tr:nth-child(even):not(:first-child) td,
.quill-wrapper .ql-editor table tr:nth-child(even):not(:first-child) td {
  background-color: #121614 !important;
}

/* Scoped Table Cell Selection Outline (Only inside table td) */
.quill-wrapper .ql-editor table td.active-table-cell {
  outline: 2px solid #10b981 !important;
  outline-offset: -1px !important;
  background-color: rgba(16, 185, 129, 0.2) !important;
}

/* Explicit Quill Better Table Dark Theme Styling */
.ql-editor table.quill-better-table {
  width: 100% !important;
  border-collapse: collapse !important;
  margin: 0.5rem 0 !important;
  background-color: #0d110f !important;
  border: 1.5px solid rgba(16, 185, 129, 0.4) !important;
  border-radius: 0.5rem !important;
  box-shadow: none !important;
}

.ql-editor table.quill-better-table td,
.ql-editor table.quill-better-table th {
  padding: 12px 16px !important;
  border: 1px solid rgba(16, 185, 129, 0.3) !important;
  color: #e2e8f0 !important;
  background-color: #090b0a !important;
  min-width: 90px !important;
  vertical-align: top !important;
}

.ql-editor table.quill-better-table tr:first-child td,
.ql-editor table.quill-better-table tr:first-child th {
  background-color: rgba(6, 78, 59, 0.95) !important;
  color: #6ee7b7 !important;
  font-weight: 700 !important;
  border-bottom: 2px solid rgba(16, 185, 129, 0.5) !important;
}

.ql-editor table.quill-better-table tr:nth-child(even):not(:first-child) td {
  background-color: #121614 !important;
}
</style>
