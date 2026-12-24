<script setup>
import { ref, computed, watch, onMounted, onUnmounted } from 'vue';
import { Head, useForm, Link } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { 
  Save, ChevronLeft, Image as ImageIcon, Eye, FileCode, CheckCircle, Info,
  Table as TableIcon, Target, AlertTriangle, Code, Minus, Maximize2, Minimize2, BarChart3, X, Check, Trash2,
  AlignLeft, AlignCenter, AlignRight, RotateCw, Crop, HelpCircle
} from 'lucide-vue-next';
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

    const Inline = Quill.import('blots/inline');
    if (Inline) {
      class CustomTableBtnFormat extends Inline {
        static blotName = 'customTableBtn';
        static tagName = 'span';
      }
      class CustomChartBtnFormat extends Inline {
        static blotName = 'customChartBtn';
        static tagName = 'span';
      }
      Quill.register(CustomTableBtnFormat, true);
      Quill.register(CustomChartBtnFormat, true);
    }
  }
} catch (e) {}

import SeoFormAccordion from '@/Components/Admin/SeoFormAccordion.vue';

const props = defineProps({
  research: {
    type: Object,
    default: null
  },
  canUseHtmlFormat: {
    type: Boolean,
    default: false
  },
  authorPosition: {
    type: String,
    default: ''
  }
});

const isEdit = !!props.research;

const form = useForm({
  _method: isEdit ? 'PUT' : 'POST',
  title: props.research?.title || '',
  slug: props.research?.slug || '',
  author_role: props.authorPosition || props.research?.author_role || '',
  ticker: props.research?.ticker || '',
  sector: props.research?.sector || '',
  recommendation: props.research?.recommendation || 'NO RECOMMENDATIONS',
  target_price: props.research?.target_price || '',
  upside: props.research?.upside || '',
  report_type: props.research?.report_type || 'Equity Research',
  format_type: props.research?.format_type || 'pdf',
  is_premium: props.research?.is_premium ? true : false,
  pdf_path: null,
  image: props.research?.image || '',
  subtitle: props.research?.subtitle || '',
  content: props.research?.content || '',
  seo_title: props.research?.seo_title || '',
  meta_description: props.research?.meta_description || '',
  seo_keywords: props.research?.seo_keywords || '',
  canonical_url: props.research?.canonical_url || '',
  og_title: props.research?.og_title || '',
  og_description: props.research?.og_description || '',
  og_image: props.research?.og_image || '',
  schema_type: props.research?.schema_type || 'Article',
  structured_data: props.research?.structured_data || ''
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

const isRawHtmlMode = ref(hasRawHtmlTags(props.research?.content || form.content));

const isSlugTouched = ref(false);

const slugify = (text) => {
  if (!text) return '';
  return text
    .toString()
    .toLowerCase()
    .trim()
    .replace(/\s+/g, '-')
    .replace(/[^\w\-]+/g, '')
    .replace(/\-\-+/g, '-')
    .replace(/^-+/, '')
    .replace(/-+$/, '');
};

const onTitleInput = () => {
  if (!isSlugTouched.value) {
    form.slug = slugify(form.title);
  }
};

const onSlugInput = () => {
  isSlugTouched.value = true;
};

const fileInputRef = ref(null);

const handleHtmlFileUpload = (e) => {
  const file = e.target.files[0];
  if (!file) return;
  const reader = new FileReader();
  reader.onload = (event) => {
    const rawHtml = event.target.result;
    form.content = rawHtml;
    isRawHtmlMode.value = true;
  };
  reader.readAsText(file);
};

const imagePreview = ref(props.research?.image || null);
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

const handlePdfChange = (e) => {
  const file = e.target.files[0];
  if (file) {
    form.pdf_path = file;
  }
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
      const res = await fetch(route('mitra.articles.upload-base64'), {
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

const submit = async () => {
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
    preserveScroll: true
  };

  if (isEdit) {
    form.transform(({ pdf_path, ...data }) => pdf_path ? { ...data, pdf_path } : data).post(route('admin.katalog-riset.update', props.research.id), options);
  } else {
    form.transform(({ pdf_path, ...data }) => pdf_path ? { ...data, pdf_path } : data).post(route('admin.katalog-riset.store'), options);
  }
};

const quillInstance = ref(null);
const editorImageInputRef = ref(null);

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

const handleEditorInteraction = (e) => {
  if (!quillInstance.value || !quillInstance.value.root) return;
  try {
    const sel = quillInstance.value.getSelection();
    if (sel && typeof sel.index === 'number') {
      savedSelectionIndex.value = sel.index;
    }
  } catch (err) {}
};

const onEditorReady = (quill) => {
  quillInstance.value = quill;

  if (form.content && quill.root) {
    quill.root.innerHTML = form.content;
  }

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
    } catch (e) {}
  }

  // Automatic Clipboard Paste Sanitizer
  if (quill.clipboard && typeof quill.clipboard.addMatcher === 'function') {
    try {
      quill.clipboard.addMatcher(Node.ELEMENT_NODE, (node, delta) => {
        delta.ops.forEach(op => {
          if (op.attributes) {
            if (op.attributes.color) {
              const col = String(op.attributes.color).toLowerCase();
              if (col === '#000000' || col === '#000' || col === 'black' || col.includes('0, 0, 0') || col.includes('33, 37, 41')) {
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

const handleEditorPaste = async (e) => {
  const clipboardData = e.clipboardData || window.clipboardData;
  if (!clipboardData) return;

  const htmlData = clipboardData.getData('text/html');
  if (htmlData && htmlData.includes('<img')) {
    try {
      const parser = new DOMParser();
      const doc = parser.parseFromString(htmlData, 'text/html');
      const imgs = doc.querySelectorAll('img');

      imgs.forEach(img => {
        let realSrc = img.getAttribute('data-src') || 
                      img.getAttribute('data-original') || 
                      img.getAttribute('data-lazy-src') || 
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

      const cleanedHtml = doc.body.innerHTML;
      if (cleanedHtml && cleanedHtml.trim()) {
        e.preventDefault();
        lockInsertIndex();
        insertHtmlSnippet(cleanedHtml);
        return;
      }
    } catch (pasteErr) {}
  }

  const items = clipboardData.items;
  if (items) {
    for (let i = 0; i < items.length; i++) {
      const item = items[i];
      if (item.type.indexOf('image') !== -1) {
        e.preventDefault();
        const file = item.getAsFile();
        if (file) {
          lockInsertIndex();
          await uploadAndInsertImage(file);
        }
      }
    }
  }
};

const uploadAndInsertImage = async (file) => {
  if (!file) return;
  const formData = new FormData();
  formData.append('image', file);
  const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content ?? '';

  try {
    const res = await fetch(route('mitra.articles.upload-editor-image'), {
      method: 'POST',
      headers: {
        'X-CSRF-TOKEN': csrfToken,
        'Accept': 'application/json',
      },
      body: formData,
    });
    const data = await res.json();
    if (data.url) {
      insertHtmlSnippet(`<p class="my-4 text-center"><img src="${data.url}" class="max-w-full h-auto rounded-xl mx-auto shadow-md" alt="Research Image" /></p>`);
    }
  } catch (err) {
    console.error('Editor image upload failed:', err);
  }
};

const handleEditorImageChange = async (e) => {
  const file = e.target.files[0];
  if (file) {
    await uploadAndInsertImage(file);
  }
};

const insertHtmlSnippet = (htmlSnippet) => {
  if (!quillInstance.value) {
    form.content = (form.content || '') + htmlSnippet;
    return;
  }

  const quill = quillInstance.value;
  let targetIdx = pendingInsertIndex.value;
  if (targetIdx === null || targetIdx === undefined) {
    targetIdx = savedSelectionIndex.value;
  }
  if (targetIdx === null || targetIdx === undefined) {
    targetIdx = Math.max(0, quill.getLength() - 1);
  }

  try {
    quill.clipboard.dangerouslyPasteHTML(targetIdx, htmlSnippet, 'user');
    pendingInsertIndex.value = null;
    form.content = quill.root.innerHTML;
  } catch (e) {
    form.content = (form.content || '') + htmlSnippet;
  }
};

// ----------------------------------------------------
// TABLE GENERATOR & BETTER-TABLE HANDLERS
// ----------------------------------------------------
const showTableModal = ref(false);
const tableInputMode = ref('excel');
const rawTableExcelText = ref('');
const tableRows = ref(3);
const tableCols = ref(4);
const tableTheme = ref('emerald');
const activeTableTd = ref(null);

const insertBetterTableDirectly = () => {
  tableInputMode.value = 'excel';
  rawTableExcelText.value = '';
  showTableModal.value = true;
};

const parsedTableFromExcel = computed(() => {
  if (!rawTableExcelText.value || !rawTableExcelText.value.trim()) return null;

  const lines = rawTableExcelText.value.trim().split('\n');
  if (lines.length === 0) return null;

  const delimiter = lines[0].includes('\t') ? '\t' : ',';
  const rows = lines.map(line => line.split(delimiter).map(cell => cell.trim().replace(/^["']|["']$/g, '')));

  const headers = rows[0];
  const bodyRows = rows.slice(1);

  return { headers, rows: bodyRows };
});

const insertManualTable = () => {
  let html = '';
  if (tableInputMode.value === 'excel' && parsedTableFromExcel.value) {
    const { headers, rows } = parsedTableFromExcel.value;
    html = `<div class="custom-table-wrapper my-4 overflow-x-auto"><table class="w-full text-xs border-collapse"><thead><tr class="bg-emerald-950/80 text-emerald-300 font-bold border-b border-emerald-500/40">`;
    headers.forEach(h => {
      html += `<th class="p-3 border border-emerald-900/40 text-left font-bold">${h}</th>`;
    });
    html += `</tr></thead><tbody>`;
    rows.forEach((r, rIdx) => {
      const bgClass = rIdx % 2 === 0 ? 'bg-[#090b0a]' : 'bg-[#121614]';
      html += `<tr class="${bgClass}">`;
      headers.forEach((_, cIdx) => {
        html += `<td class="p-2.5 border border-emerald-950/30 text-slate-300">${r[cIdx] !== undefined ? r[cIdx] : ''}</td>`;
      });
      html += `</tr>`;
    });
    html += `</tbody></table></div><p><br></p>`;
  } else {
    const rows = parseInt(tableRows.value) || 3;
    const cols = parseInt(tableCols.value) || 4;

    html = `<div class="custom-table-wrapper my-4 overflow-x-auto"><table class="w-full text-xs border-collapse"><thead><tr class="bg-emerald-950/80 text-emerald-300 font-bold border-b border-emerald-500/40">`;
    for (let c = 1; c <= cols; c++) {
      html += `<th class="p-3 border border-emerald-900/40 text-left font-bold">Header ${c}</th>`;
    }
    html += `</tr></thead><tbody>`;
    for (let r = 1; r <= rows; r++) {
      const bgClass = r % 2 === 0 ? 'bg-[#090b0a]' : 'bg-[#121614]';
      html += `<tr class="${bgClass}">`;
      for (let c = 1; c <= cols; c++) {
        html += `<td class="p-2.5 border border-emerald-950/30 text-slate-300">Data ${r}-${c}</td>`;
      }
      html += `</tr>`;
    }
    html += `</tbody></table></div><p><br></p>`;
  }

  insertHtmlSnippet(html);
  showTableModal.value = false;
};

const updateActiveTableCell = (e) => {
  if (!e || !e.target) return;
  const td = e.target.closest('td') || e.target.closest('th');
  if (td) {
    if (activeTableTd.value && activeTableTd.value !== td) {
      activeTableTd.value.classList.remove('active-table-cell');
    }
    td.classList.add('active-table-cell');
    activeTableTd.value = td;
  }
};

const deleteRowFromTable = () => {
  if (!activeTableTd.value) return;
  const tr = activeTableTd.value.closest('tr');
  if (tr) tr.remove();
  activeTableTd.value = null;
  if (quillInstance.value?.root) {
    form.content = quillInstance.value.root.innerHTML;
  }
};

const deleteColumnFromTable = () => {
  if (!activeTableTd.value) return;
  const cellIndex = activeTableTd.value.cellIndex;
  const table = activeTableTd.value.closest('table');
  if (table && cellIndex !== undefined) {
    const rows = table.querySelectorAll('tr');
    rows.forEach(r => {
      if (r.children[cellIndex]) {
        r.children[cellIndex].remove();
      }
    });
  }
  activeTableTd.value = null;
  if (quillInstance.value?.root) {
    form.content = quillInstance.value.root.innerHTML;
  }
};

const deleteEntireTable = () => {
  if (!activeTableTd.value) return;
  const table = activeTableTd.value.closest('table') || activeTableTd.value.closest('.custom-table-wrapper');
  if (table) table.remove();
  activeTableTd.value = null;
  if (quillInstance.value?.root) {
    form.content = quillInstance.value.root.innerHTML;
  }
};

// ----------------------------------------------------
// CHART GENERATOR MODAL LOGIC
// ----------------------------------------------------
const showChartModal = ref(false);
const chartInputMode = ref('excel');
const chartTitle = ref('');
const chartType = ref('line');
const chartThemeColor = ref('#10b981');
const rawExcelCsvText = ref('');

const openChartModal = () => {
  chartTitle.value = '';
  rawExcelCsvText.value = '';
  showChartModal.value = true;
};

const insertChartToContent = () => {
  if (!rawExcelCsvText.value || !rawExcelCsvText.value.trim()) return;

  const lines = rawExcelCsvText.value.trim().split('\n');
  const delimiter = lines[0].includes('\t') ? '\t' : ',';

  const labels = [];
  const dataValues = [];

  lines.forEach(line => {
    const parts = line.split(delimiter);
    if (parts.length >= 2) {
      labels.push(parts[0].trim().replace(/^["']|["']$/g, ''));
      dataValues.push(parseFloat(parts[1].trim().replace(/[^\d.-]/g, '')) || 0);
    }
  });

  const chartConfigJson = JSON.stringify({
    title: chartTitle.value || 'Grafik Riset',
    type: chartType.value,
    labels: labels,
    datasets: [{
      label: chartTitle.value || 'Nilai',
      data: dataValues,
      borderColor: chartThemeColor.value,
      backgroundColor: chartThemeColor.value + '33'
    }]
  });

  const chartHtml = `<div class="custom-chart-wrapper my-6 p-4 bg-[#090b0a] border border-emerald-500/30 rounded-2xl text-center" data-chart-config='${chartConfigJson.replace(/'/g, "&apos;")}'>
    <h4 class="text-sm font-bold text-white mb-2">${chartTitle.value || 'Grafik Riset'}</h4>
    <div class="text-xs text-emerald-400 font-mono italic p-4 bg-[#121614] rounded-xl border border-emerald-950/40">[Grafik Interaktif: ${chartType.value.toUpperCase()} - ${labels.length} Data Poin]</div>
  </div><p><br></p>`;

  insertHtmlSnippet(chartHtml);
  showChartModal.value = false;
};

// FULLSCREEN EDITOR MODAL LOGIC
const isFullscreenEditor = ref(false);
const toggleFullscreenEditor = () => {
  isFullscreenEditor.value = !isFullscreenEditor.value;
};

const handleKeyDown = (e) => {
  if (e.key === 'Escape' && isFullscreenEditor.value) {
    isFullscreenEditor.value = false;
  }
};

onMounted(() => {
  window.addEventListener('keydown', handleKeyDown);
});

onUnmounted(() => {
  window.removeEventListener('keydown', handleKeyDown);
});

// LIVE PREVIEW MODAL
const showPreviewModal = ref(false);
const openPreviewModal = () => {
  if (!isRawHtmlMode.value && quillInstance.value?.root) {
    form.content = quillInstance.value.root.innerHTML;
  }
  showPreviewModal.value = true;
};
</script>

<template>
  <Head :title="isEdit ? 'Edit Katalog Riset' : 'Tambah Katalog Riset'" />

  <AdminLayout>
    <div class="space-y-8 pb-12">
      <!-- Header -->
      <div class="flex items-center gap-4">
        <Link :href="route('admin.katalog-riset.index')" class="p-2 bg-[#121614] border border-emerald-950/25 hover:bg-[#090b0a] rounded-xl text-slate-400 hover:text-slate-200 transition-colors">
          <ChevronLeft class="w-5 h-5" />
        </Link>
        <div>
          <h2 class="text-3xl font-extrabold tracking-tight text-white">
            {{ isEdit ? 'Edit Katalog Riset' : 'Tambah Katalog Riset' }}
          </h2>
          <p class="text-sm text-slate-400 mt-1">
            Kelola detail riset saham, publikasi laporan PDF, atau artikel analitis interaktif.
          </p>
        </div>
      </div>

      <form @submit.prevent="submit" class="bg-[#121614] border border-emerald-950/30 rounded-2xl overflow-hidden shadow-xl shadow-slate-950/20">
        <div class="p-6 md:p-8 space-y-6">
          <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            <!-- Title -->
            <div class="space-y-1 md:col-span-2">
              <label for="title" class="text-xs font-bold text-slate-400 uppercase tracking-wider">Judul Laporan Riset</label>
              <input 
                id="title"
                v-model="form.title"
                @input="onTitleInput"
                type="text" 
                required
                class="w-full bg-[#090b0a] border border-emerald-950/40 rounded-xl px-4 py-2.5 text-sm text-slate-100 placeholder-slate-650 focus:outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 transition-all"
              />
              <div v-if="form.errors.title" class="text-xs text-rose-500 font-semibold">{{ form.errors.title }}</div>
            </div>

            <!-- Slug -->
            <div class="space-y-1 md:col-span-2">
              <label for="slug" class="text-xs font-bold text-slate-400 uppercase tracking-wider">URL Slug (Otomatis)</label>
              <input 
                id="slug"
                v-model="form.slug"
                @input="onSlugInput"
                type="text" 
                required
                class="w-full bg-[#090b0a] border border-emerald-950/40 rounded-xl px-4 py-2.5 text-sm text-slate-100 placeholder-slate-650 focus:outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 transition-all font-mono"
              />
              <div v-if="form.errors.slug" class="text-xs text-rose-500 font-semibold">{{ form.errors.slug }}</div>
            </div>

            <!-- Format Type Switcher -->
            <div class="space-y-1 md:col-span-2">
              <label class="text-xs font-bold text-slate-400 uppercase tracking-wider block mb-1.5">Format Laporan Riset</label>
              <div class="grid grid-cols-2 gap-4">
                <label 
                  :class="[
                    form.format_type === 'pdf' ? 'bg-emerald-950/40 border-emerald-500 text-emerald-400' : 'bg-[#090b0a] border-emerald-950/40 text-slate-400',
                    'border p-4 rounded-xl cursor-pointer flex items-center gap-3 transition-all'
                  ]"
                >
                  <input type="radio" v-model="form.format_type" value="pdf" class="sr-only" />
                  <div class="w-4 h-4 rounded-full border border-emerald-500 flex items-center justify-center">
                    <div v-if="form.format_type === 'pdf'" class="w-2 h-2 rounded-full bg-emerald-500"></div>
                  </div>
                  <div>
                    <div class="font-bold text-sm text-slate-100">Upload Dokumen PDF</div>
                    <div class="text-xs opacity-75">Upload file PDF hasil riset lengkap (Rekomendasi)</div>
                  </div>
                </label>

                <label 
                  :class="[
                    form.format_type === 'article' ? 'bg-emerald-950/40 border-emerald-500 text-emerald-400' : 'bg-[#090b0a] border-emerald-950/40 text-slate-400',
                    'border p-4 rounded-xl cursor-pointer flex items-center gap-3 transition-all'
                  ]"
                >
                  <input type="radio" v-model="form.format_type" value="article" class="sr-only" />
                  <div class="w-4 h-4 rounded-full border border-emerald-500 flex items-center justify-center">
                    <div v-if="form.format_type === 'article'" class="w-2 h-2 rounded-full bg-emerald-500"></div>
                  </div>
                  <div>
                    <div class="font-bold text-sm text-slate-100">Artikel Interaktif (HTML)</div>
                    <div class="text-xs opacity-75">Ketik / copas analisis riset langsung di editor</div>
                  </div>
                </label>
              </div>
            </div>

            <!-- Ticker & Sector -->
            <div class="space-y-1">
              <label for="ticker" class="text-xs font-bold text-slate-400 uppercase tracking-wider">Kode Saham / Ticker (Opsional)</label>
              <input 
                id="ticker"
                v-model="form.ticker"
                type="text" 
                class="w-full bg-[#090b0a] border border-emerald-950/40 rounded-xl px-4 py-2.5 text-sm text-slate-100 placeholder-slate-650 focus:outline-none focus:border-emerald-500 transition-all font-mono uppercase"
                placeholder="Contoh: BBRI"
              />
            </div>

            <div class="space-y-1">
              <label for="sector" class="text-xs font-bold text-slate-400 uppercase tracking-wider">Sektor (Opsional)</label>
              <input 
                id="sector"
                v-model="form.sector"
                type="text" 
                class="w-full bg-[#090b0a] border border-emerald-950/40 rounded-xl px-4 py-2.5 text-sm text-slate-100 placeholder-slate-650 focus:outline-none focus:border-emerald-500 transition-all"
                placeholder="Contoh: Financials"
              />
            </div>

            <!-- Recommendation & Target Price -->
            <div class="space-y-1">
              <label for="recommendation" class="text-xs font-bold text-slate-400 uppercase tracking-wider">Rekomendasi</label>
              <select 
                id="recommendation"
                v-model="form.recommendation"
                class="w-full bg-[#090b0a] border border-emerald-950/40 rounded-xl px-4 py-2.5 text-sm text-slate-100 focus:outline-none focus:border-emerald-500 transition-all"
              >
                <option value="NO RECOMMENDATIONS">NO RECOMMENDATIONS (Default)</option>
                <option value="BUY">BUY</option>
                <option value="HOLD">HOLD</option>
                <option value="SELL">SELL</option>
              </select>
            </div>
            
            <div class="space-y-1">
              <label for="target_price" class="text-xs font-bold text-slate-400 uppercase tracking-wider">Target Harga</label>
              <input 
                id="target_price"
                v-model="form.target_price"
                type="text" 
                class="w-full bg-[#090b0a] border border-emerald-950/40 rounded-xl px-4 py-2.5 text-sm text-slate-100 focus:outline-none focus:border-emerald-500 transition-all"
                placeholder="Contoh: 10.000"
              />
            </div>

            <!-- Upside & Report Type -->
            <div class="space-y-1">
              <label for="upside" class="text-xs font-bold text-slate-400 uppercase tracking-wider">Upside</label>
              <input 
                id="upside"
                v-model="form.upside"
                type="text" 
                class="w-full bg-[#090b0a] border border-emerald-950/40 rounded-xl px-4 py-2.5 text-sm text-slate-100 focus:outline-none focus:border-emerald-500 transition-all"
                placeholder="Contoh: +15%"
              />
            </div>

            <div class="space-y-1">
              <label for="report_type" class="text-xs font-bold text-slate-400 uppercase tracking-wider">Tipe Laporan</label>
              <input 
                id="report_type"
                v-model="form.report_type"
                type="text" 
                class="w-full bg-[#090b0a] border border-emerald-950/40 rounded-xl px-4 py-2.5 text-sm text-slate-100 focus:outline-none focus:border-emerald-500 transition-all"
              />
            </div>
            
            <!-- File paths -->
            <div v-if="form.format_type === 'pdf'" class="space-y-1">
              <label for="pdf_path" class="text-xs font-bold text-slate-400 uppercase tracking-wider">File PDF Laporan</label>
              <div class="flex items-center gap-3">
                <input 
                  id="pdf_path"
                  type="file" 
                  accept=".pdf"
                  @change="handlePdfChange"
                  class="w-full bg-[#090b0a] border border-emerald-950/40 rounded-xl px-4 py-2 text-sm text-slate-100 focus:outline-none focus:border-emerald-500 transition-all file:mr-4 file:py-2 file:px-4 file:rounded-full file:border-0 file:text-xs file:font-semibold file:bg-emerald-500/10 file:text-emerald-500 hover:file:bg-emerald-500/20"
                />
                <a v-if="isEdit && props.research?.has_pdf" :href="`/katalog/${props.research.id}/download`" target="_blank" class="text-xs text-emerald-400 hover:underline whitespace-nowrap">Lihat PDF Saat Ini</a>
              </div>
            </div>

            <div class="space-y-1">
              <label for="image" class="text-xs font-bold text-slate-400 uppercase tracking-wider">Cover Image Laporan</label>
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
                    <p class="text-[10px] text-slate-500 mt-0.5">Maks 2MB (JPG, PNG)</p>
                  </div>
                </div>
              </div>
            </div>
            
            <div class="space-y-1 md:col-span-2">
              <label class="flex items-center gap-2 cursor-pointer bg-[#090b0a] border border-emerald-950/40 p-4 rounded-xl">
                <input type="checkbox" v-model="form.is_premium" class="w-5 h-5 rounded text-emerald-600 focus:ring-emerald-500 bg-slate-900 border-slate-700" />
                <span class="text-sm font-semibold text-slate-200">Jadikan Laporan PREMIUM (Terkunci)</span>
              </label>
            </div>
          </div>

          <div class="space-y-1 mt-6">
            <label for="subtitle" class="text-xs font-bold text-slate-400 uppercase tracking-wider">Subtitle / Short Summary</label>
            <textarea 
              id="subtitle"
              v-model="form.subtitle"
              rows="3"
              class="w-full bg-[#090b0a] border border-emerald-950/40 rounded-xl px-4 py-3 text-sm text-slate-100 focus:outline-none focus:border-emerald-500 transition-all resize-none"
            ></textarea>
          </div>

          <!-- Professional Rich Text Editor Section -->
          <div :class="[
            isFullscreenEditor 
              ? 'fixed inset-0 z-50 bg-[#060807] p-6 overflow-y-auto flex flex-col gap-4 animate-fade-in' 
              : 'space-y-3 mt-6'
          ]">
            <!-- Header & Visual/HTML Mode Switcher -->
            <div class="flex flex-wrap items-center justify-between gap-3 bg-[#090b0a] p-3 rounded-xl border border-emerald-950/40 shadow-sm">
              <div class="flex items-center gap-2">
                <span class="text-xs font-extrabold uppercase tracking-wider text-emerald-400 px-2 py-0.5 rounded bg-emerald-950/60 border border-emerald-800/40">
                  ISI KATALOG RISET (ADMIN)
                </span>
                <span class="text-xs text-slate-400 font-medium hidden sm:inline">
                  {{ isFullscreenEditor ? 'Mode Fullscreen (Tekan ESC untuk keluar)' : 'Arahkan kursor pada ikon untuk melihat fungsi tombol' }}
                </span>
              </div>

              <div class="flex items-center gap-2 flex-wrap">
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
                  class="px-2.5 py-1.5 bg-emerald-950/60 hover:bg-emerald-900 border border-emerald-500/30 rounded-lg text-xs font-semibold text-emerald-400 flex items-center gap-1.5 transition-all cursor-pointer shadow-sm active:scale-95"
                  title="Upload File HTML Riset"
                >
                  <FileCode class="w-3.5 h-3.5" />
                  <span>Upload File HTML</span>
                </button>

                <button 
                  type="button" 
                  @click="openChartModal"
                  class="px-3 py-1.5 bg-[#121614] hover:bg-emerald-950/80 border border-emerald-500/30 rounded-lg text-xs font-semibold text-emerald-300 flex items-center gap-1.5 transition-all cursor-pointer shadow-sm active:scale-95"
                  title="Buat & Sisipkan Grafik Riset (Bar, Line, Pie)"
                >
                  <BarChart3 class="w-3.5 h-3.5 text-emerald-400" />
                  + Buat Grafik
                </button>

                <!-- Live Preview Button -->
                <button 
                  type="button" 
                  @click="openPreviewModal"
                  class="px-3 py-1.5 bg-emerald-950/80 hover:bg-emerald-900 border border-emerald-500/40 text-emerald-300 text-xs font-bold rounded-lg flex items-center gap-1.5 transition-all cursor-pointer shadow-sm active:scale-95"
                  title="Tampilkan Pratinjau Tampilan Riset Sebelum Disimpan"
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

            <!-- Hidden Image Input for Editor Upload Handler -->
            <input 
              type="file" 
              ref="editorImageInputRef" 
              class="hidden" 
              accept="image/*" 
              @change="handleEditorImageChange" 
            />

            <!-- Main Quill Editor Container -->
            <div v-if="!isRawHtmlMode" :class="[
              'bg-[#090b0a] border border-emerald-950/40 rounded-xl quill-wrapper article-editor-preview shadow-inner',
              isFullscreenEditor ? 'flex-1 flex flex-col min-h-[calc(100vh-160px)]' : ''
            ]">
              <QuillEditor 
                :options="editorOptions"
                v-model:content="form.content" 
                contentType="html"
                @ready="onEditorReady"
                :style="{ minHeight: isFullscreenEditor ? 'calc(100vh - 230px)' : '480px', color: 'white' }"
              />
            </div>
            
            <div v-else class="bg-[#090b0a] border border-emerald-950/40 rounded-xl overflow-hidden shadow-inner">
              <textarea 
                v-model="form.content"
                class="w-full bg-transparent p-4 text-sm font-mono text-emerald-400 focus:outline-none focus:ring-1 focus:ring-emerald-500 leading-relaxed"
                :style="{ minHeight: isFullscreenEditor ? 'calc(100vh - 230px)' : '480px' }"
                placeholder="Paste atau ketik kode HTML lengkap di sini..."
              ></textarea>
            </div>

            <!-- FLOATING TABLE CONTEXT MENU CARD -->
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

                <button 
                  type="button" 
                  @click="deleteEntireTable" 
                  class="w-full px-3 py-2 bg-rose-950/80 hover:bg-rose-900 border border-rose-500/40 text-rose-200 font-bold rounded-xl flex items-center justify-between transition-all cursor-pointer shadow-md active:scale-95 mt-2"
                >
                  <div class="flex items-center gap-2">
                    <Trash2 class="w-4 h-4 text-rose-300" />
                    <span>Hapus Seluruh Tabel</span>
                  </div>
                </button>
              </div>
            </div>

            <!-- FLOATING IMAGE MANIPULATION CARD -->
            <div 
              v-if="activeSelectedImage" 
              class="image-control-card image-control-menu fixed bottom-6 left-1/2 -translate-x-1/2 z-[100] bg-[#121614]/95 backdrop-blur-xl border-2 border-emerald-500/80 rounded-2xl p-3 shadow-2xl flex items-center gap-3 text-slate-100 animate-fade-in"
            >
              <div class="flex items-center gap-1.5 border-r border-emerald-950/60 pr-3">
                <ImageIcon class="w-4 h-4 text-emerald-400" />
                <span class="text-xs font-bold text-white">Kelola Gambar</span>
              </div>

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

              <div class="flex items-center gap-1 border-r border-emerald-950/60 pr-3">
                <span class="text-[10px] text-slate-400 uppercase font-bold mr-1">Ukuran:</span>
                <button type="button" @click="resizeSelectedImage('25%')" class="px-2 py-1 bg-[#090b0a] hover:bg-emerald-950 text-xs font-semibold text-emerald-300 rounded-lg border border-emerald-950/40 cursor-pointer">25%</button>
                <button type="button" @click="resizeSelectedImage('50%')" class="px-2 py-1 bg-[#090b0a] hover:bg-emerald-950 text-xs font-semibold text-emerald-300 rounded-lg border border-emerald-950/40 cursor-pointer">50%</button>
                <button type="button" @click="resizeSelectedImage('75%')" class="px-2 py-1 bg-[#090b0a] hover:bg-emerald-950 text-xs font-semibold text-emerald-300 rounded-lg border border-emerald-950/40 cursor-pointer">75%</button>
                <button type="button" @click="resizeSelectedImage('100%')" class="px-2 py-1 bg-[#090b0a] hover:bg-emerald-950 text-xs font-semibold text-emerald-300 rounded-lg border border-emerald-950/40 cursor-pointer">100%</button>
              </div>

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

              <button type="button" @click="deleteSelectedImage" class="px-2.5 py-1 bg-rose-950/60 hover:bg-rose-900 border border-rose-500/30 text-rose-300 text-xs font-semibold rounded-lg flex items-center gap-1 cursor-pointer">
                <Trash2 class="w-3.5 h-3.5 text-rose-400" />
                <span>Hapus</span>
              </button>

              <button type="button" @click="activeSelectedImage.classList.remove('ring-4', 'ring-emerald-500', 'rounded-lg'); activeSelectedImage = null;" class="text-slate-400 hover:text-white p-1 cursor-pointer">
                <X class="w-4 h-4" />
              </button>
            </div>
          </div>

          <!-- Section Optimasi SEO & Meta Tags -->
          <SeoFormAccordion 
            :form="form" 
            :default-title="form.title" 
            :default-excerpt="form.subtitle" 
            :default-image="imagePreview" 
            content-type="Article" 
          />

        </div>

        <div class="px-6 py-4 bg-[#090b0a]/40 border-t border-emerald-950/30 flex justify-end">
          <button 
            type="submit" 
            :disabled="form.processing"
            class="inline-flex items-center px-5 py-2.5 bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 text-sm font-semibold text-white rounded-xl shadow-lg shadow-emerald-600/20 transition-all duration-200 cursor-pointer"
          >
            <Save class="w-4 h-4 mr-2" />
            {{ isEdit ? 'Perbarui Katalog' : 'Simpan Katalog' }}
          </button>
        </div>
      </form>
    </div>

    <!-- MODAL LIVE PREVIEW KATALOG RISET -->
    <div v-if="showPreviewModal" class="fixed inset-0 z-50 bg-black/80 backdrop-blur-md flex items-center justify-center p-4 overflow-y-auto">
      <div class="bg-[#121614] border border-emerald-500/30 rounded-2xl w-full max-w-4xl max-h-[90vh] flex flex-col shadow-2xl overflow-hidden my-auto">
        <div class="flex items-center justify-between p-4 border-b border-emerald-950/60 bg-[#090b0a]">
          <div class="flex items-center gap-2">
            <Eye class="w-5 h-5 text-emerald-400" />
            <h3 class="text-base font-bold text-white">Pratinjau Katalog Riset</h3>
          </div>
          <button type="button" @click="showPreviewModal = false" class="text-slate-400 hover:text-white p-1 rounded-lg hover:bg-slate-800 transition-colors cursor-pointer">
            <X class="w-5 h-5" />
          </button>
        </div>

        <div class="p-6 md:p-8 overflow-y-auto space-y-6 flex-1 bg-[#090b0a]">
          <div class="space-y-3">
            <div class="flex items-center gap-2 flex-wrap">
              <span v-if="form.ticker" class="px-3 py-1 bg-emerald-950 text-emerald-400 border border-emerald-800/40 text-xs font-bold rounded-full uppercase font-mono">{{ form.ticker }}</span>
              <span v-if="form.sector" class="px-3 py-1 bg-slate-800 text-slate-300 text-xs font-semibold rounded-full">{{ form.sector }}</span>
              <span v-if="form.recommendation" class="px-3 py-1 bg-emerald-600 text-white text-xs font-bold rounded-full uppercase">{{ form.recommendation }}</span>
            </div>
            <h1 class="text-2xl md:text-3xl font-extrabold text-white leading-tight">{{ form.title || 'Judul Riset Baru' }}</h1>
            <p v-if="form.subtitle" class="text-sm text-slate-300 leading-relaxed font-medium border-l-2 border-emerald-500 pl-3 py-1 bg-emerald-950/20 rounded-r-lg"><em>{{ form.subtitle }}</em></p>
          </div>

          <div v-if="imagePreview" class="rounded-xl overflow-hidden border border-emerald-950/50">
            <img :src="imagePreview" alt="Cover Preview" class="w-full max-h-[400px] object-cover" />
          </div>

          <div class="prose prose-invert max-w-none text-slate-200 text-sm leading-relaxed" v-html="form.content"></div>
        </div>

        <div class="p-4 bg-[#0d110f] border-t border-emerald-950/60 flex justify-end">
          <button type="button" @click="showPreviewModal = false" class="px-5 py-2 bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold rounded-xl cursor-pointer">Tutup Pratinjau</button>
        </div>
      </div>
    </div>

    <!-- MODAL GENERATOR TABEL MANUAL & EXCEL CONVERTER -->
    <div v-if="showTableModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/80 backdrop-blur-md overflow-y-auto">
      <div class="bg-[#121614] border border-emerald-500/30 rounded-2xl w-full max-w-2xl p-6 shadow-2xl space-y-5 my-auto">
        <div class="flex items-center justify-between border-b border-emerald-950/60 pb-3">
          <div class="flex items-center gap-2.5">
            <div class="p-2 bg-emerald-500/10 rounded-xl text-emerald-400 border border-emerald-500/20">
              <TableIcon class="w-5 h-5" />
            </div>
            <div>
              <h3 class="text-base font-bold text-white">Buat & Sisipkan Tabel</h3>
              <p class="text-xs text-slate-400">Pilih mode Copas dari Excel / CSV atau buat grid tabel manual</p>
            </div>
          </div>
          <button type="button" @click="showTableModal = false" class="text-slate-400 hover:text-white p-1 rounded-lg hover:bg-slate-800 transition-colors cursor-pointer">
            <X class="w-5 h-5" />
          </button>
        </div>

        <div class="flex bg-[#090b0a] p-1 rounded-xl border border-emerald-950/40">
          <button type="button" @click="tableInputMode = 'excel'" :class="['flex-1 py-2 text-xs font-bold rounded-lg transition-all cursor-pointer', tableInputMode === 'excel' ? 'bg-emerald-600 text-white shadow-md' : 'text-slate-400 hover:text-slate-200']">
            📊 Copas Excel / CSV ke Tabel
          </button>
          <button type="button" @click="tableInputMode = 'manual'" :class="['flex-1 py-2 text-xs font-bold rounded-lg transition-all cursor-pointer', tableInputMode === 'manual' ? 'bg-emerald-600 text-white shadow-md' : 'text-slate-400 hover:text-slate-200']">
            ✍️ Builder Tabel Manual
          </button>
        </div>

        <div v-if="tableInputMode === 'excel'" class="space-y-3">
          <textarea v-model="rawTableExcelText" rows="6" class="w-full bg-[#090b0a] border border-emerald-950/40 rounded-xl p-3 text-xs text-slate-100 font-mono focus:outline-none focus:border-emerald-500" placeholder="Paste data tabel Excel/CSV di sini..."></textarea>
        </div>

        <div v-else class="space-y-4">
          <div class="grid grid-cols-2 gap-4">
            <div>
              <label class="text-xs font-bold text-slate-400 uppercase tracking-wider block mb-1">Jumlah Baris</label>
              <input type="number" min="1" max="20" v-model="tableRows" class="w-full bg-[#090b0a] border border-emerald-950/40 rounded-xl p-2.5 text-sm text-slate-100 focus:outline-none focus:border-emerald-500" />
            </div>
            <div>
              <label class="text-xs font-bold text-slate-400 uppercase tracking-wider block mb-1">Jumlah Kolom</label>
              <input type="number" min="1" max="10" v-model="tableCols" class="w-full bg-[#090b0a] border border-emerald-950/40 rounded-xl p-2.5 text-sm text-slate-100 focus:outline-none focus:border-emerald-500" />
            </div>
          </div>
        </div>

        <div class="flex items-center justify-end gap-3 pt-2 border-t border-emerald-950/40">
          <button type="button" @click="showTableModal = false" class="px-4 py-2 bg-slate-800 hover:bg-slate-700 text-slate-300 text-xs font-semibold rounded-xl cursor-pointer">Batal</button>
          <button type="button" @click="insertManualTable" class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold rounded-xl shadow-lg shadow-emerald-600/20 cursor-pointer">Sisipkan Tabel</button>
        </div>
      </div>
    </div>

    <!-- MODAL GENERATOR GRAFIK -->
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
          <div>
            <label class="text-xs font-bold text-slate-400 uppercase tracking-wider block mb-1">Judul Grafik</label>
            <input type="text" v-model="chartTitle" class="w-full bg-[#090b0a] border border-emerald-950/40 rounded-xl p-2.5 text-sm text-slate-100 focus:outline-none focus:border-emerald-500" placeholder="Contoh: Pergerakan Harga Histori / Financials" />
          </div>

          <div class="grid grid-cols-2 gap-4">
            <div>
              <label class="text-xs font-bold text-slate-400 uppercase tracking-wider block mb-1">Tipe Grafik</label>
              <select v-model="chartType" class="w-full bg-[#090b0a] border border-emerald-950/40 rounded-xl p-2.5 text-sm text-slate-100 focus:outline-none focus:border-emerald-500">
                <option value="line">Grafik Garis (Line Chart)</option>
                <option value="bar">Diagram Batang (Bar Chart)</option>
                <option value="pie">Diagram Lingkaran (Pie Chart)</option>
                <option value="doughnut">Diagram Donut (Doughnut Chart)</option>
              </select>
            </div>
            <div>
              <label class="text-xs font-bold text-slate-400 uppercase tracking-wider block mb-1">Warna Tema Grafik</label>
              <select v-model="chartThemeColor" class="w-full bg-[#090b0a] border border-emerald-950/40 rounded-xl p-2.5 text-sm text-slate-100 focus:outline-none focus:border-emerald-500">
                <option value="#10b981">Emerald Green</option>
                <option value="#3b82f6">Cyan Blue</option>
                <option value="#f59e0b">Amber Gold</option>
                <option value="#f43f5e">Rose Red</option>
              </select>
            </div>
          </div>

          <div>
            <label class="text-xs font-bold text-slate-400 uppercase tracking-wider block mb-1">Copas Data Dari Excel / CSV</label>
            <textarea 
              v-model="rawExcelCsvText" 
              rows="5" 
              class="w-full bg-[#090b0a] border border-emerald-950/40 rounded-xl p-3 text-xs font-mono text-slate-200 focus:outline-none focus:border-emerald-500 leading-relaxed" 
              placeholder="2023, 100&#10;2024, 150&#10;2025, 200"
            ></textarea>
          </div>
        </div>

        <div class="flex items-center justify-end gap-3 pt-2 border-t border-emerald-950/40">
          <button type="button" @click="showChartModal = false" class="px-4 py-2 bg-slate-800 hover:bg-slate-700 text-slate-300 text-xs font-semibold rounded-xl cursor-pointer">Batal</button>
          <button type="button" @click="insertChartToContent" class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold rounded-xl shadow-lg shadow-emerald-600/20 cursor-pointer">Sisipkan Grafik</button>
        </div>
      </div>
    </div>

    <!-- MODAL CROPPER GAMBAR -->
    <div v-if="showCropModal" class="fixed inset-0 z-50 bg-black/85 backdrop-blur-md flex items-center justify-center p-4 overflow-y-auto">
      <div class="bg-[#121614] border border-emerald-500/30 rounded-2xl w-full max-w-3xl p-6 shadow-2xl space-y-5 my-auto">
        <div class="flex items-center justify-between border-b border-emerald-950/60 pb-3">
          <div class="flex items-center gap-2">
            <Crop class="w-5 h-5 text-emerald-400" />
            <h3 class="text-base font-bold text-white">Potong / Crop Gambar</h3>
          </div>
          <button type="button" @click="closeCropModal" class="text-slate-400 hover:text-white p-1 rounded-lg hover:bg-slate-800 transition-colors cursor-pointer">
            <X class="w-5 h-5" />
          </button>
        </div>

        <div class="bg-[#090b0a] border border-emerald-950/50 rounded-xl p-3 max-h-[450px] flex items-center justify-center overflow-hidden">
          <img ref="cropImageElement" :src="cropImageSrc" class="max-w-full max-h-[400px] block" />
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3 bg-[#090b0a] p-3 rounded-xl border border-emerald-950/40 text-xs">
          <div class="flex items-center gap-1.5 flex-wrap">
            <span class="font-bold text-slate-400 uppercase tracking-wider mr-1">Rasio:</span>
            <button type="button" @click="changeCropAspectRatio(NaN)" :class="[isNaN(cropAspectRatio) ? 'bg-emerald-600 text-white font-bold' : 'bg-[#121614] text-slate-300 hover:text-white', 'px-2.5 py-1 rounded-lg border border-emerald-950/40 cursor-pointer']">Bebas</button>
            <button type="button" @click="changeCropAspectRatio(16/9)" :class="[cropAspectRatio === 16/9 ? 'bg-emerald-600 text-white font-bold' : 'bg-[#121614] text-slate-300 hover:text-white', 'px-2.5 py-1 rounded-lg border border-emerald-950/40 cursor-pointer']">16:9</button>
            <button type="button" @click="changeCropAspectRatio(4/3)" :class="[cropAspectRatio === 4/3 ? 'bg-emerald-600 text-white font-bold' : 'bg-[#121614] text-slate-300 hover:text-white', 'px-2.5 py-1 rounded-lg border border-emerald-950/40 cursor-pointer']">4:3</button>
            <button type="button" @click="changeCropAspectRatio(1)" :class="[cropAspectRatio === 1 ? 'bg-emerald-600 text-white font-bold' : 'bg-[#121614] text-slate-300 hover:text-white', 'px-2.5 py-1 rounded-lg border border-emerald-950/40 cursor-pointer']">1:1</button>
          </div>

          <div class="flex items-center gap-1.5 flex-wrap">
            <button type="button" @click="rotateCropper(-90)" class="px-2 py-1 bg-[#121614] hover:bg-emerald-950 text-slate-200 rounded-lg border border-emerald-950/40 cursor-pointer">↩️ Putar -90°</button>
            <button type="button" @click="rotateCropper(90)" class="px-2 py-1 bg-[#121614] hover:bg-emerald-950 text-slate-200 rounded-lg border border-emerald-950/40 cursor-pointer">↪️ Putar +90°</button>
            <button type="button" @click="zoomCropper(0.1)" class="px-2 py-1 bg-[#121614] hover:bg-emerald-950 text-slate-200 rounded-lg border border-emerald-950/40 cursor-pointer">🔍+</button>
            <button type="button" @click="zoomCropper(-0.1)" class="px-2 py-1 bg-[#121614] hover:bg-emerald-950 text-slate-200 rounded-lg border border-emerald-950/40 cursor-pointer">🔍-</button>
            <button type="button" @click="resetCropper" class="px-2 py-1 bg-slate-800 hover:bg-slate-700 text-slate-200 rounded-lg cursor-pointer">🔄 Reset</button>
          </div>
        </div>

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
/* Adjusting quill editor dark theme & rich toolbar */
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

.quill-wrapper .ql-editor p {
  margin-bottom: 1rem;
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

/* Table Layout Styles inside Quill Editor */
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

.quill-wrapper .ql-editor table td.active-table-cell {
  outline: 2px solid #10b981 !important;
  outline-offset: -1px !important;
  background-color: rgba(16, 185, 129, 0.2) !important;
}

.ql-editor table.quill-better-table {
  width: 100% !important;
  border-collapse: collapse !important;
  margin: 0.5rem 0 !important;
  background-color: #0d110f !important;
  border: 1.5px solid rgba(16, 185, 129, 0.4) !important;
  border-radius: 0.5rem !important;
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
