<script setup>
import { ref, computed, watch, onMounted, onUnmounted } from 'vue';
import { Head, useForm, Link } from '@inertiajs/vue3';
import MitraLayout from '@/Layouts/MitraLayout.vue';
import { 
  Save, ChevronLeft, Image as ImageIcon, Table as TableIcon, BarChart3, 
  Maximize2, Minimize2, Trash2, X, Eye, HelpCircle, FileText, Info, AlertTriangle,
  AlignLeft, AlignCenter, AlignRight, RotateCw
} from 'lucide-vue-next';
import { QuillEditor, Quill } from '@vueup/vue-quill';
import '@vueup/vue-quill/dist/vue-quill.snow.css';

if (Quill) {
  try {
    const BlockEmbed = Quill.import('blots/block/embed');
    class CustomTableBlot extends BlockEmbed {
      static create(value) {
        const node = super.create();
        node.setAttribute('class', 'custom-table-wrapper my-6 overflow-x-auto');
        if (typeof value === 'string') {
          node.innerHTML = value;
        } else if (value && value.html) {
          node.innerHTML = value.html;
        }
        return node;
      }
      static value(node) {
        return node.innerHTML;
      }
    }
    CustomTableBlot.blotName = 'customTable';
    CustomTableBlot.tagName = 'div';
    CustomTableBlot.className = 'custom-table-wrapper';
    Quill.register(CustomTableBlot, true);
  } catch (e) {}
}

const props = defineProps({
  research: {
    type: Object,
    default: null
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
  status: props.research?.status || 'pending_approval',
  is_premium: true, // Mitra research catalog is automatically premium upon approval
  pdf_path: props.research?.pdf_path || '',
  image: props.research?.image || '',
  subtitle: props.research?.subtitle || '',
  content: props.research?.content || ''
});

const initialContent = ref(props.research?.content || '');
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

const onEditorContentUpdate = (newHtml) => {
  if (quillInstance.value && quillInstance.value.root) {
    form.content = quillInstance.value.root.innerHTML;
  } else {
    form.content = newHtml;
  }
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
  form.is_premium = true;
  let html = quillInstance.value ? quillInstance.value.root.innerHTML : form.content;
  if (html && html.includes('data:image/')) {
    html = await processBase64ImagesInContent(html);
  }
  form.content = html;

  if (isEdit) {
    form.post(route('mitra.researches.update', props.research.id), {
      forceFormData: true,
      preserveScroll: true
    });
  } else {
    form.post(route('mitra.researches.store'), {
      forceFormData: true
    });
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
    editorImageInputRef.value.click();
  } else {
    const tempInput = document.createElement('input');
    tempInput.type = 'file';
    tempInput.accept = 'image/*';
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

const rotateImageDirectly = () => {
  if (!activeSelectedImage.value) return;
  const img = activeSelectedImage.value;
  const canvas = document.createElement('canvas');
  const ctx = canvas.getContext('2d');
  const imageObj = new Image();
  imageObj.crossOrigin = 'anonymous';
  imageObj.onload = () => {
    canvas.width = imageObj.height || 400;
    canvas.height = imageObj.width || 400;
    ctx.translate(canvas.width / 2, canvas.height / 2);
    ctx.rotate((90 * Math.PI) / 180);
    ctx.drawImage(imageObj, -imageObj.width / 2, -imageObj.height / 2);
    img.src = canvas.toDataURL('image/png');
    if (quillInstance.value?.root) {
      form.content = quillInstance.value.root.innerHTML;
    }
  };
  imageObj.src = img.src;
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
    toolbar.addHandler('customTableBtn', () => openTableModal());
    toolbar.addHandler('customChartBtn', () => openChartModal());
  }

  setTimeout(() => {
    const imageBtns = document.querySelectorAll('.ql-image');
    imageBtns.forEach(btn => {
      btn.onclick = (e) => {
        e.preventDefault();
        e.stopPropagation();
        triggerImageUpload();
      };
    });
    const tableBtns = document.querySelectorAll('.ql-customTableBtn');
    tableBtns.forEach(btn => {
      btn.onclick = (e) => {
        e.preventDefault();
        e.stopPropagation();
        openTableModal();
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

  // Handle pasted article content with external images (Detik, CNBC, Kompas, etc.)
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

      const cleanedHtml = doc.body.innerHTML;
      if (cleanedHtml && cleanedHtml.trim()) {
        e.preventDefault();
        lockInsertIndex();
        insertHtmlSnippet(cleanedHtml);
        return;
      }
    } catch (pasteErr) {
      console.warn('HTML Paste cleaning error:', pasteErr);
    }
  }

  // Handle direct file blobs pasted from clipboard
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

  setTimeout(async () => {
    let currentHtml = quillInstance.value ? quillInstance.value.root.innerHTML : form.content;
    if (currentHtml && currentHtml.includes('data:image/')) {
      form.content = await processBase64ImagesInContent(currentHtml);
    }
  }, 100);
};

const uploadAndInsertImage = async (file) => {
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
  if (quillInstance.value) {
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

  const imageSnippet = `<p class="my-4"><img src="${url}" alt="Gambar Riset Saham" /></p>`;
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
  if (quillInstance.value && quillInstance.value.root) {
    form.content = quillInstance.value.root.innerHTML;
  }
  showPreviewModal.value = true;
};



const insertHtmlSnippet = (snippetHtml) => {
  if (!snippetHtml || !snippetHtml.trim()) return;

  const cleanSnippet = (snippetHtml || '')
    .replace(/<th([^>]*)>\s*<p>(.*?)<\/p>\s*<\/th>/gi, '<th$1>$2</th>')
    .replace(/<td([^>]*)>\s*<p>(.*?)<\/p>\s*<\/td>/gi, '<td$1>$2</td>');

  if (quillInstance.value && quillInstance.value.root) {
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

// Dynamic Table Context Menu Logic
const activeTableTd = ref(null);

const updateActiveTableCell = (e) => {
  const td = e.target.closest('td, th');
  if (td && quillInstance.value && quillInstance.value.root.contains(td)) {
    if (activeTableTd.value && activeTableTd.value !== td) {
      activeTableTd.value.classList.remove('active-table-cell');
    }
    activeTableTd.value = td;
    td.classList.add('active-table-cell');
  } else {
    if (activeTableTd.value) {
      activeTableTd.value.classList.remove('active-table-cell');
      activeTableTd.value = null;
    }
  }
};

const addRowToTable = () => {
  if (!activeTableTd.value) return;
  const tr = activeTableTd.value.closest('tr');
  if (!tr) return;

  const newTr = tr.cloneNode(true);
  const cells = newTr.querySelectorAll('td, th');
  cells.forEach(cell => {
    cell.textContent = '...';
    cell.setAttribute('contenteditable', 'true');
  });

  tr.parentNode.insertBefore(newTr, tr.nextSibling);
  if (quillInstance.value) {
    form.content = quillInstance.value.root.innerHTML;
  }
};

const deleteRowFromTable = () => {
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
  if (!activeTableTd.value) return;
  const table = activeTableTd.value.closest('table');
  if (table) table.remove();
  activeTableTd.value = null;

  if (quillInstance.value) {
    form.content = quillInstance.value.root.innerHTML;
  }
};

// Manual & Excel Table Modal
const showTableModal = ref(false);
const tableInputMode = ref('excel');
const tableRows = ref(4);
const tableCols = ref(4);
const tableTheme = ref('emerald');
const rawTableExcelText = ref('');

const clearTableModalData = () => {
  rawTableExcelText.value = '';
};

const parseCsvRow = (line, delimiter) => {
  const result = [];
  let current = '';
  let inQuotes = false;
  for (let i = 0; i < line.length; i++) {
    const char = line[i];
    if (char === '"') {
      if (inQuotes && line[i + 1] === '"') {
        current += '"';
        i++;
      } else {
        inQuotes = !inQuotes;
      }
    } else if (char === delimiter && !inQuotes) {
      result.push(current.trim());
      current = '';
    } else {
      current += char;
    }
  }
  result.push(current.trim());
  return result;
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
  let tableClass = "w-full text-sm border-collapse border border-emerald-950/40 bg-[#090b0a] rounded-xl overflow-hidden shadow-xl";
  let headerCellClass = "p-3 text-left font-bold bg-emerald-950/90 text-emerald-300 border border-emerald-950/50";
  let cellClass = "p-3 border border-emerald-950/30 text-slate-200";

  if (tableTheme.value === 'slate') {
    tableClass = "w-full text-sm border-collapse border border-slate-800 bg-[#0f172a] rounded-xl overflow-hidden shadow-xl";
    headerCellClass = "p-3 text-left font-bold bg-slate-800 text-slate-200 border border-slate-700";
    cellClass = "p-3 border border-slate-800 text-slate-300";
  } else if (tableTheme.value === 'transparent') {
    tableClass = "w-full text-sm border-collapse border border-slate-700 rounded-xl overflow-hidden";
    headerCellClass = "p-3 text-left font-bold bg-slate-900/80 text-slate-200 border border-slate-700";
    cellClass = "p-3 border border-slate-800/60 text-slate-300";
  }

  let html = `<p><br></p>\n<div class="custom-table-wrapper my-6 overflow-x-auto">\n<table class="${tableClass}">\n<tr class="header-row">\n`;

  if (tableInputMode.value === 'excel' && parsedTableFromExcel.value) {
    const { headers, rows } = parsedTableFromExcel.value;
    headers.forEach(h => {
      html += `<td class="${headerCellClass}" contenteditable="true">${h || '-'}</td>\n`;
    });
    html += `</tr>\n`;
    rows.forEach(r => {
      html += `<tr>\n`;
      headers.forEach((_, colIdx) => {
        html += `<td class="${cellClass}" contenteditable="true">${r[colIdx] !== undefined ? r[colIdx] : ''}</td>\n`;
      });
      html += `</tr>\n`;
    });
  } else {
    const rows = Math.max(1, Math.min(20, parseInt(tableRows.value) || 4));
    const cols = Math.max(1, Math.min(10, parseInt(tableCols.value) || 4));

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
  }

  html += `</table>\n</div>\n<p><br></p>`;

  insertHtmlSnippet(html);
  showTableModal.value = false;
};

// Chart Modal Generator
const showChartModal = ref(false);
const chartInputMode = ref('excel');
const chartTitle = ref('');
const chartType = ref('line');
const chartLabels = ref('2021, 2022, 2023, 2024, 2025F');
const chartValues = ref('32.2, 51.4, 60.4, 63.5, 71.0');
const chartThemeColor = ref('#10b981');

const selectedXColumnIndex = ref(0);
const selectedSeriesIndices = ref([1]);
const reverseDataOrder = ref(true);
const maxDataLimit = ref('50');
const rawExcelCsvText = ref('');

const clearChartModalData = () => {
  rawExcelCsvText.value = '';
  chartTitle.value = '';
  chartLabels.value = '';
  chartValues.value = '';
  selectedSeriesIndices.value = [];
};

const toggleSeriesSelection = (index) => {
  const current = [...selectedSeriesIndices.value];
  const idxLoc = current.indexOf(index);
  if (idxLoc !== -1) {
    if (current.length > 1) current.splice(idxLoc, 1);
  } else {
    current.push(index);
  }
  selectedSeriesIndices.value = current;
};

const isSeriesSelected = (index) => selectedSeriesIndices.value.includes(index);

const parsedChartData = computed(() => {
  if (chartInputMode.value === 'manual') {
    const labels = chartLabels.value.split(',').map(s => s.trim()).filter(Boolean);
    const values = chartValues.value.split(',').map(s => parseFloat(s.trim())).filter(n => !isNaN(n));
    return {
      labels,
      datasets: [{ label: chartTitle.value || 'Metrik Utama', data: values, borderColor: chartThemeColor.value, backgroundColor: chartThemeColor.value + '33' }]
    };
  }

  const raw = (rawExcelCsvText.value || '').trim();
  if (!raw) return { labels: [], datasets: [] };

  const lines = raw.split(/\r?\n/).filter(l => l.trim().length > 0);
  if (lines.length === 0) return { labels: [], datasets: [] };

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

  if (rows.length === 0) return { labels: [], datasets: [] };

  let processedRows = [...rows];
  if (reverseDataOrder.value) {
    processedRows.reverse();
  }

  if (maxDataLimit.value !== 'all') {
    const limit = parseInt(maxDataLimit.value) || 50;
    if (processedRows.length > limit) {
      processedRows = processedRows.slice(processedRows.length - limit);
    }
  }

  const xIdx = selectedXColumnIndex.value >= 0 && selectedXColumnIndex.value < headers.length ? selectedXColumnIndex.value : 0;
  const labels = processedRows.map(r => r[xIdx] || '');

  const defaultColors = ['#10b981', '#3b82f6', '#f59e0b', '#ec4899', '#8b5cf6', '#06b6d4', '#f97316'];
  const datasets = [];

  selectedSeriesIndices.value.forEach((colIdx, idx) => {
    if (colIdx >= 0 && colIdx < headers.length && colIdx !== xIdx) {
      const seriesLabel = headers[colIdx] || `Seri ${colIdx + 1}`;
      const dataValues = processedRows.map(r => {
        const valStr = r[colIdx] ? r[colIdx].replace(/,/g, '').replace(/%/g, '').trim() : '';
        const valNum = parseFloat(valStr);
        return isNaN(valNum) ? null : valNum;
      });
      const color = defaultColors[idx % defaultColors.length];
      datasets.push({
        label: seriesLabel,
        data: dataValues,
        borderColor: color,
        backgroundColor: color + '33'
      });
    }
  });

  return { labels, datasets };
});

const previewChartUrl = computed(() => {
  const chartConfig = {
    type: chartType.value,
    data: {
      labels: parsedChartData.value.labels.length > 0 ? parsedChartData.value.labels : ['2021', '2022', '2023', '2024'],
      datasets: parsedChartData.value.datasets.length > 0 
        ? parsedChartData.value.datasets.map(ds => ({
            label: ds.label,
            data: ds.data,
            borderColor: ds.borderColor,
            backgroundColor: ds.backgroundColor,
            fill: chartType.value === 'line' ? false : true,
            borderWidth: 2
          }))
        : [{ label: 'Contoh', data: [10, 25, 45, 60], borderColor: '#10b981', backgroundColor: '#10b98133', fill: false }]
    },
    options: {
      title: { display: !!chartTitle.value, text: chartTitle.value || '', fontColor: '#ffffff' },
      legend: { display: true, labels: { fontColor: '#cbd5e1' } },
      scales: {
        xAxes: [{ ticks: { fontColor: '#94a3b8' }, gridLines: { color: 'rgba(255,255,255,0.05)' } }],
        yAxes: [{ ticks: { fontColor: '#94a3b8' }, gridLines: { color: 'rgba(255,255,255,0.1)' } }]
      }
    }
  };

  const encodedConfig = encodeURIComponent(JSON.stringify(chartConfig));
  return `https://quickchart.io/chart?c=${encodedConfig}&bkg=%23090b0a&w=600&h=300&devicePixelRatio=2`;
});

const insertManualChart = () => {
  const chartUrl = previewChartUrl.value;
  const imageSnippet = `<div class="my-6 text-center select-none" contenteditable="false"><img src="${chartUrl}" alt="${chartTitle.value || 'Grafik Riset'}" class="mx-auto rounded-xl border border-emerald-950/40 shadow-xl max-w-full" /><p class="text-xs text-slate-400 mt-2 font-medium">${chartTitle.value || 'Grafik Riset Saham'}</p></div><p><br></p>`;
  insertHtmlSnippet(imageSnippet);
  showChartModal.value = false;
};
</script>

<template>
  <Head :title="isEdit ? 'Edit Katalog Riset' : 'Tambah Katalog Riset'" />

  <MitraLayout>
    <div class="space-y-8 pb-12">
      <!-- Header -->
      <div class="flex items-center justify-between">
        <div class="flex items-center gap-4">
          <Link :href="route('mitra.researches.index')" class="p-2 bg-[#121614] border border-emerald-950/25 hover:bg-[#090b0a] rounded-xl text-slate-400 hover:text-slate-200 transition-colors">
            <ChevronLeft class="w-5 h-5" />
          </Link>
          <div>
            <h2 class="text-3xl font-extrabold tracking-tight text-white">
              {{ isEdit ? 'Edit Katalog Riset' : 'Tambah Katalog Riset' }}
            </h2>
            <p class="text-sm text-slate-400 mt-1">
              Isi detail dan laporan riset ekuitas lengkap menggunakan editor interaktif di bawah ini.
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

      <!-- Alert Catatan Revisi dari Tim Internal -->
      <div v-if="props.research?.rejection_reason" class="p-5 bg-rose-500/10 border-2 border-rose-500/40 rounded-xl flex items-start gap-4 text-rose-200 text-xs leading-relaxed shadow-lg">
        <AlertTriangle class="w-6 h-6 shrink-0 text-rose-400 mt-0.5" />
        <div class="space-y-1">
          <strong class="font-bold text-rose-300 text-sm block">⚠️ Catatan Revisi dari Tim Internal:</strong>
          <p class="text-xs text-rose-100 whitespace-pre-wrap font-medium leading-relaxed">{{ props.research.rejection_reason }}</p>
          <p class="text-[11px] text-rose-400/80 mt-1">Silakan perbaiki poin-poin di atas lalu simpan katalog dengan status <strong>"Kirim & Ajukan Approval"</strong> di bawah.</p>
        </div>
      </div>

      <!-- Info Banner Approval -->
      <div class="p-4 bg-amber-500/10 border border-amber-500/30 rounded-xl flex items-start gap-3 text-amber-300 text-xs leading-relaxed">
        <Info class="w-5 h-5 shrink-0 text-amber-400 mt-0.5" />
        <div>
          <strong class="font-bold text-amber-200 block mb-0.5">Alur Approval Katalog Riset Mitra:</strong>
          Katalog riset yang Anda buat tidak langsung terpublikasi secara otomatis ke publik. Setiap katalog riset wajib diajukan dengan status <strong>Menunggu Approval</strong> agar dapat direview, disetujui, dan dipublikasikan sebagai Katalog Premium oleh Tim Internal Avenir.
        </div>
      </div>

      <form @submit.prevent="form.status = 'pending_approval'; submit()" class="bg-[#121614] border border-emerald-950/30 rounded-2xl overflow-hidden shadow-xl shadow-slate-950/20">
        <div class="p-6 md:p-8 space-y-6">
          <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
            <!-- Title -->
            <div class="space-y-1 md:col-span-2">
              <label for="title" class="text-xs font-bold text-slate-400 uppercase tracking-wider">Judul Riset</label>
              <input 
                id="title"
                v-model="form.title"
                @input="onTitleInput"
                type="text" 
                required
                class="w-full bg-[#090b0a] border border-emerald-950/40 rounded-xl px-4 py-2.5 text-sm text-slate-100 placeholder-slate-650 focus:outline-none focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 transition-all"
                placeholder="Judul Analisis Ekuitas / Laporan Riset Saham..."
              />
              <div v-if="form.errors.title" class="text-xs text-rose-500 font-semibold">{{ form.errors.title }}</div>
            </div>

            <!-- Ticker & Sector -->
            <div class="space-y-1">
              <label for="ticker" class="text-xs font-bold text-slate-400 uppercase tracking-wider">Ticker</label>
              <input 
                id="ticker"
                v-model="form.ticker"
                type="text" 
                class="w-full bg-[#090b0a] border border-emerald-950/40 rounded-xl px-4 py-2.5 text-sm text-slate-100 placeholder-slate-650 focus:outline-none focus:border-emerald-500 transition-all uppercase"
                placeholder="Contoh: BBCA"
              />
            </div>
            
            <div class="space-y-1">
              <label for="sector" class="text-xs font-bold text-slate-400 uppercase tracking-wider">Sektor</label>
              <input 
                id="sector"
                v-model="form.sector"
                type="text" 
                class="w-full bg-[#090b0a] border border-emerald-950/40 rounded-xl px-4 py-2.5 text-sm text-slate-100 placeholder-slate-650 focus:outline-none focus:border-emerald-500 transition-all"
                placeholder="Contoh: Financial Services"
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
                <option value="NO RECOMMENDATIONS">NO RECOMMENDATIONS</option>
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
            <div class="space-y-1">
              <label for="pdf_path" class="text-xs font-bold text-slate-400 uppercase tracking-wider">File PDF Laporan</label>
              <div class="flex items-center gap-3">
                <input 
                  id="pdf_path"
                  type="file" 
                  accept=".pdf"
                  @change="handlePdfChange"
                  class="w-full bg-[#090b0a] border border-emerald-950/40 rounded-xl px-4 py-2 text-sm text-slate-100 focus:outline-none focus:border-emerald-500 transition-all file:mr-4 file:py-2 file:px-4 file:rounded-full file:border-0 file:text-xs file:font-semibold file:bg-emerald-500/10 file:text-emerald-500 hover:file:bg-emerald-500/20"
                />
                <a v-if="isEdit && typeof form.pdf_path === 'string' && form.pdf_path" :href="form.pdf_path" target="_blank" class="text-xs text-emerald-400 hover:underline whitespace-nowrap">Lihat PDF Saat Ini</a>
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
                    <p class="text-[10px] text-slate-500 mt-0.5">Maks 5MB (JPG, PNG, WebP)</p>
                  </div>
                </div>
              </div>
            </div>
            
          </div>

          <div class="space-y-1">
            <label for="subtitle" class="text-xs font-bold text-slate-400 uppercase tracking-wider">Subtitle / Short Summary</label>
            <textarea 
              id="subtitle"
              v-model="form.subtitle"
              rows="3"
              class="w-full bg-[#090b0a] border border-emerald-950/40 rounded-xl px-4 py-3 text-sm text-slate-100 focus:outline-none focus:border-emerald-500 transition-all resize-none"
              placeholder="Tuliskan ringkasan 2-3 kalimat mengenai poin penting tesis riset ini..."
            ></textarea>
          </div>

          <!-- Professional Visual Editor Section -->
          <div :class="[
            isFullscreenEditor 
              ? 'fixed inset-0 z-50 bg-[#060807] p-6 overflow-y-auto flex flex-col gap-4 animate-fade-in' 
              : 'space-y-3 mt-6'
          ]">
            <!-- Top Helper Action Bar -->
            <div class="flex flex-wrap items-center justify-between gap-3 bg-[#090b0a] p-3 rounded-xl border border-emerald-950/40 shadow-sm">
              <div class="flex items-center gap-2">
                <span class="text-xs font-extrabold uppercase tracking-wider text-emerald-400 px-2 py-0.5 rounded bg-emerald-950/60 border border-emerald-800/40">
                  ISI TESIS & LAPORAN RISET
                </span>
                <span class="text-xs text-slate-400 font-medium hidden sm:inline">
                  {{ isFullscreenEditor ? 'Mode Fullscreen (Tekan ESC untuk keluar)' : 'Arahkan kursor pada ikon untuk melihat fungsi tombol' }}
                </span>
              </div>

              <!-- Extra Helper Buttons for Manual Table, Chart Creation, Live Preview & FULLSCREEN -->
              <div class="flex items-center gap-2 flex-wrap">
                <button 
                  type="button" 
                  @click="openTableModal"
                  class="px-3 py-1.5 bg-[#121614] hover:bg-emerald-950/80 border border-emerald-500/30 rounded-lg text-xs font-semibold text-emerald-300 flex items-center gap-1.5 transition-all cursor-pointer shadow-sm active:scale-95"
                  title="Buat & Sisipkan Tabel Manual dengan Baris/Kolom Kustom"
                >
                  <TableIcon class="w-3.5 h-3.5 text-emerald-400" />
                  + Buat Tabel Manual
                </button>
                <button 
                  type="button" 
                  @click="openChartModal"
                  class="px-3 py-1.5 bg-[#121614] hover:bg-emerald-950/80 border border-emerald-500/30 rounded-lg text-xs font-semibold text-emerald-300 flex items-center gap-1.5 transition-all cursor-pointer shadow-sm active:scale-95"
                  title="Buat & Sisipkan Grafik Riset Saham (Bar, Line, Pie)"
                >
                  <BarChart3 class="w-3.5 h-3.5 text-emerald-400" />
                  + Buat Grafik Riset
                </button>

                <!-- Live Preview Button inside Editor Header -->
                <button 
                  type="button" 
                  @click="openPreviewModal"
                  class="px-3 py-1.5 bg-emerald-950/80 hover:bg-emerald-900 border border-emerald-500/40 text-emerald-300 text-xs font-bold rounded-lg flex items-center gap-1.5 transition-all cursor-pointer shadow-sm active:scale-95"
                  title="Tampilkan Pratinjau Tampilan Riset Sebelum Disimpan"
                >
                  <Eye class="w-3.5 h-3.5 text-emerald-400" />
                  <span>👁️ Pratinjau Live</span>
                </button>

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
            <div :class="[
              'bg-[#090b0a] border border-emerald-950/40 rounded-xl quill-wrapper shadow-inner',
              isFullscreenEditor ? 'flex-1 flex flex-col min-h-[calc(100vh-160px)]' : ''
            ]">
              <QuillEditor 
                theme="snow" 
                :toolbar="toolbarOptions"
                v-model:content="form.content" 
                contentType="html"
                @ready="onEditorReady"
                :style="{ minHeight: isFullscreenEditor ? 'calc(100vh - 230px)' : '480px', color: 'white' }"
              />
            </div>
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
                class="w-full px-3 py-2 bg-[#090b0a] hover:bg-emerald-950/60 border border-emerald-500/20 text-emerald-300 rounded-xl flex items-center justify-between transition-all cursor-pointer shadow-sm active:scale-95"
              >
                <div class="flex items-center gap-2">
                  <TableIcon class="w-4 h-4 text-emerald-400" />
                  <span>Tambahkan 1 baris</span>
                </div>
              </button>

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
                class="w-full px-3 py-2 bg-[#090b0a] hover:bg-emerald-950/60 border border-emerald-500/20 text-emerald-300 rounded-xl flex items-center justify-between transition-all cursor-pointer shadow-sm active:scale-95"
              >
                <div class="flex items-center gap-2">
                  <TableIcon class="w-4 h-4 text-emerald-400" />
                  <span>Tambahkan 1 kolom</span>
                </div>
              </button>

              <!-- Hapus Seluruh Tabel -->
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

            <!-- FLOATING IMAGE MANIPULATION CARD -->
            <div 
              v-if="activeSelectedImage" 
              class="image-control-menu fixed bottom-6 left-1/2 -translate-x-1/2 z-50 bg-[#121614]/95 backdrop-blur-xl border-2 border-emerald-500/80 rounded-2xl p-3 shadow-2xl flex items-center gap-3 text-slate-100 animate-fade-in"
            >
              <div class="flex items-center gap-1.5 border-r border-emerald-950/60 pr-3">
                <ImageIcon class="w-4 h-4 text-emerald-400" />
                <span class="text-xs font-bold text-white">Kelola Gambar</span>
              </div>

              <!-- Quick Rotate & Edit -->
              <div class="flex items-center gap-1 border-r border-emerald-950/60 pr-3">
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
          </div>
        </div>

        <div class="px-6 py-4 bg-[#090b0a]/40 border-t border-emerald-950/30 flex items-center justify-between">
          <!-- Live Preview Action Button at Bottom -->
          <button 
            type="button" 
            @click="openPreviewModal"
            class="px-4 py-2.5 bg-emerald-950/80 hover:bg-emerald-900 border border-emerald-500/40 text-emerald-300 text-xs font-bold rounded-xl flex items-center gap-2 transition-all cursor-pointer active:scale-95"
          >
            <Eye class="w-4 h-4 text-emerald-400" />
            <span>👁️ Pratinjau Live</span>
          </button>

          <div class="flex items-center gap-3">
            <button 
              type="button"
              @click="form.status = 'draft'; submit()"
              :disabled="form.processing"
              class="px-4 py-2.5 bg-slate-800 hover:bg-slate-700 disabled:opacity-50 text-xs font-bold text-slate-300 rounded-xl transition-all cursor-pointer"
            >
              Simpan Draft
            </button>

            <button 
              type="button" 
              @click="form.status = 'pending_approval'; submit()"
              :disabled="form.processing"
              class="inline-flex items-center px-5 py-2.5 bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 text-sm font-semibold text-white rounded-xl shadow-lg shadow-emerald-600/20 transition-all duration-200 cursor-pointer"
            >
              <Save class="w-4 h-4 mr-2" />
              {{ isEdit ? 'Perbarui & Ajukan Approval' : 'Kirim & Ajukan Approval' }}
            </button>
          </div>
        </div>
      </form>
    </div>

    <!-- MODAL GENERATOR TABEL MANUAL & EXCEL CONVERTER -->
    <div v-if="showTableModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/80 backdrop-blur-md animate-fade-in overflow-y-auto">
      <div class="bg-[#121614] border border-emerald-500/30 rounded-2xl w-full max-w-2xl p-6 shadow-2xl space-y-5 my-auto">
        <div class="flex items-center justify-between border-b border-emerald-950/60 pb-3">
          <div class="flex items-center gap-2.5">
            <div class="p-2 bg-emerald-500/10 rounded-xl text-emerald-400 border border-emerald-500/20">
              <TableIcon class="w-5 h-5" />
            </div>
            <div>
              <h3 class="text-base font-bold text-white">Buat & Sisipkan Tabel Riset</h3>
              <p class="text-xs text-slate-400">Pilih mode Copas dari Excel / CSV atau buat grid tabel manual</p>
            </div>
          </div>
          <button type="button" @click="showTableModal = false" class="text-slate-400 hover:text-white p-1 rounded-lg hover:bg-slate-800 transition-colors cursor-pointer">
            <X class="w-5 h-5" />
          </button>
        </div>

        <div class="flex bg-[#090b0a] p-1 rounded-xl border border-emerald-950/40">
          <button type="button" @click="tableInputMode = 'excel'" :class="['flex-1 py-2 text-xs font-bold rounded-lg transition-all cursor-pointer', tableInputMode === 'excel' ? 'bg-emerald-600 text-white shadow-md' : 'text-slate-400 hover:text-slate-200']">
            📊 Copas Excel / CSV ke Tabel (Cara Tercepat)
          </button>
          <button type="button" @click="tableInputMode = 'manual'" :class="['flex-1 py-2 text-xs font-bold rounded-lg transition-all cursor-pointer', tableInputMode === 'manual' ? 'bg-emerald-600 text-white shadow-md' : 'text-slate-400 hover:text-slate-200']">
            ✍️ Builder Tabel Manual
          </button>
        </div>

        <div v-if="tableInputMode === 'excel'" class="space-y-3">
          <div class="p-3 bg-emerald-950/30 border border-emerald-500/20 rounded-xl space-y-1">
            <div class="flex items-center gap-1.5 text-xs font-bold text-emerald-300">
              <HelpCircle class="w-3.5 h-3.5 text-emerald-400" />
              <span>Petunjuk Copas Excel / Google Sheets:</span>
            </div>
            <p class="text-xs text-slate-300 leading-relaxed">
              Blok sel tabel di Excel ➔ <kbd class="px-1.5 py-0.5 bg-slate-800 text-emerald-300 rounded text-[11px]">Ctrl+C</kbd> ➔ Paste di bawah <kbd class="px-1.5 py-0.5 bg-slate-800 text-emerald-300 rounded text-[11px]">Ctrl+V</kbd>. Sistem otomatis membuat tabel HTML rapi.
            </p>
          </div>
          <textarea v-model="rawTableExcelText" rows="6" class="w-full bg-[#090b0a] border border-emerald-950/40 rounded-xl p-3 text-xs text-slate-100 font-mono focus:outline-none focus:border-emerald-500" placeholder="Paste data tabel Excel/CSV di sini..."></textarea>
        </div>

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

        <div>
          <label class="text-xs font-bold text-slate-400 uppercase tracking-wider block mb-1">Tema / Style Visual Tabel</label>
          <select v-model="tableTheme" class="w-full bg-[#090b0a] border border-emerald-950/40 rounded-xl p-2.5 text-sm text-slate-100 focus:outline-none focus:border-emerald-500">
            <option value="emerald">Tabel Riset Ekuitas (Emerald Dark Header)</option>
            <option value="slate">Tabel Finansial Premium (Slate Header)</option>
            <option value="transparent">Tabel Minimalis (Transparent Dark)</option>
          </select>
        </div>

        <div class="space-y-1">
          <label class="text-xs font-bold text-slate-400 uppercase tracking-wider block">Pratinjau Hasil Tabel:</label>
          <div class="bg-[#090b0a] border border-emerald-950/40 rounded-xl p-3 max-h-[160px] overflow-auto">
            <table class="w-full text-xs border-collapse">
              <thead>
                <tr class="bg-emerald-950/70 text-emerald-300 font-bold">
                  <template v-if="parsedTableFromExcel && tableInputMode === 'excel'">
                    <th v-for="(h, idx) in parsedTableFromExcel.headers" :key="idx" class="p-2 border border-emerald-900/40 text-left">{{ h }}</th>
                  </template>
                  <template v-else>
                    <th v-for="c in parseInt(tableCols) || 4" :key="c" class="p-2 border border-emerald-900/40 text-left">Header {{ c }}</th>
                  </template>
                </tr>
              </thead>
              <tbody>
                <template v-if="parsedTableFromExcel && tableInputMode === 'excel'">
                  <tr v-for="(r, rIdx) in parsedTableFromExcel.rows.slice(0, 3)" :key="rIdx">
                    <td v-for="(c, cIdx) in parsedTableFromExcel.headers" :key="cIdx" class="p-2 border border-emerald-950/30 text-slate-300">{{ r[cIdx] !== undefined ? r[cIdx] : '' }}</td>
                  </tr>
                </template>
                <template v-else>
                  <tr v-for="r in Math.min(2, parseInt(tableRows) || 2)" :key="r">
                    <td v-for="c in parseInt(tableCols) || 4" :key="c" class="p-2 border border-emerald-950/30 text-slate-300"></td>
                  </tr>
                </template>
              </tbody>
            </table>
          </div>
        </div>

        <div class="flex items-center justify-between pt-2 border-t border-emerald-950/40">
          <button type="button" @click="clearTableModalData" class="px-3 py-2 bg-rose-950/60 hover:bg-rose-900 border border-rose-500/30 text-rose-300 text-xs font-semibold rounded-xl flex items-center gap-1.5 transition-all cursor-pointer active:scale-95">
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

    <!-- MODAL GENERATOR GRAFIK RISET -->
    <div v-if="showChartModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/80 backdrop-blur-md animate-fade-in overflow-y-auto">
      <div class="bg-[#121614] border border-emerald-500/30 rounded-2xl w-full max-w-2xl p-6 shadow-2xl space-y-5 my-auto">
        <div class="flex items-center justify-between border-b border-emerald-950/60 pb-3">
          <div class="flex items-center gap-2.5">
            <div class="p-2 bg-emerald-500/10 rounded-xl text-emerald-400 border border-emerald-500/20">
              <BarChart3 class="w-5 h-5" />
            </div>
            <div>
              <h3 class="text-base font-bold text-white">Buat & Sisipkan Grafik Riset Saham</h3>
              <p class="text-xs text-slate-400">Konversi data Excel/CSV atau manual menjadi grafik visual interaktif</p>
            </div>
          </div>
          <button type="button" @click="showChartModal = false" class="text-slate-400 hover:text-white p-1 rounded-lg hover:bg-slate-800 transition-colors cursor-pointer">
            <X class="w-5 h-5" />
          </button>
        </div>

        <div class="flex bg-[#090b0a] p-1 rounded-xl border border-emerald-950/40">
          <button type="button" @click="chartInputMode = 'excel'" :class="['flex-1 py-2 text-xs font-bold rounded-lg transition-all cursor-pointer', chartInputMode === 'excel' ? 'bg-emerald-600 text-white shadow-md' : 'text-slate-400 hover:text-slate-200']">
            📊 Copas Excel / CSV (Otomatis Multi-Kolom)
          </button>
          <button type="button" @click="chartInputMode = 'manual'" :class="['flex-1 py-2 text-xs font-bold rounded-lg transition-all cursor-pointer', chartInputMode === 'manual' ? 'bg-emerald-600 text-white shadow-md' : 'text-slate-400 hover:text-slate-200']">
            ✍️ Input Manual Sederhana
          </button>
        </div>

        <div class="grid grid-cols-2 gap-4">
          <div class="col-span-2 sm:col-span-1">
            <label class="text-xs font-bold text-slate-400 uppercase tracking-wider block mb-1">Judul Grafik</label>
            <input type="text" v-model="chartTitle" class="w-full bg-[#090b0a] border border-emerald-950/40 rounded-xl p-2.5 text-sm text-slate-100 focus:outline-none focus:border-emerald-500" placeholder="Contoh: Pertumbuhan Pendapatan BBCA (2020-2024)" />
          </div>
          <div class="col-span-2 sm:col-span-1">
            <label class="text-xs font-bold text-slate-400 uppercase tracking-wider block mb-1">Tipe Grafik Visual</label>
            <select v-model="chartType" class="w-full bg-[#090b0a] border border-emerald-950/40 rounded-xl p-2.5 text-sm text-slate-100 focus:outline-none focus:border-emerald-500">
              <option value="line">Grafik Garis (Line Chart - Tren Saham)</option>
              <option value="bar">Grafik Batang (Bar Chart - Perbandingan)</option>
              <option value="pie">Grafik Lingkaran (Pie Chart - Porsi)</option>
              <option value="doughnut">Grafik Donat (Doughnut Chart)</option>
            </select>
          </div>
        </div>

        <div v-if="chartInputMode === 'excel'" class="space-y-4">
          <div class="p-3 bg-emerald-950/30 border border-emerald-500/20 rounded-xl space-y-1">
            <div class="flex items-center gap-1.5 text-xs font-bold text-emerald-300">
              <HelpCircle class="w-3.5 h-3.5 text-emerald-400" />
              <span>Petunjuk Import Data Saham:</span>
            </div>
            <p class="text-xs text-slate-300 leading-relaxed">
              Copy seluruh tabel dari Excel/CSV ➔ Paste di bawah. Sistem otomatis mendeteksi kolom tanggal/tahun & memilih harga penutupan (Close).
            </p>
          </div>

          <div>
            <label class="text-xs font-bold text-slate-400 uppercase tracking-wider block mb-1">Data Excel / CSV (Paste di Sini)</label>
            <textarea v-model="rawExcelCsvText" rows="4" class="w-full bg-[#090b0a] border border-emerald-950/40 rounded-xl p-3 text-xs text-slate-100 font-mono focus:outline-none focus:border-emerald-500" placeholder="Paste data tabel dari Excel/CSV di sini..."></textarea>
          </div>
        </div>

        <div v-else class="space-y-4">
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
              <label class="text-xs font-bold text-slate-400 uppercase tracking-wider block mb-1">Label X-Axis (Sumbu Horizontal)</label>
              <input type="text" v-model="chartLabels" class="w-full bg-[#090b0a] border border-emerald-950/40 rounded-xl p-2.5 text-sm text-slate-100 focus:outline-none focus:border-emerald-500" placeholder="2021, 2022, 2023, 2024, 2025F" />
            </div>
            <div>
              <label class="text-xs font-bold text-slate-400 uppercase tracking-wider block mb-1">Nilai Data (Pisahkan dengan koma)</label>
              <input type="text" v-model="chartValues" class="w-full bg-[#090b0a] border border-emerald-950/40 rounded-xl p-2.5 text-sm text-slate-100 focus:outline-none focus:border-emerald-500" placeholder="32.2, 51.4, 60.4, 63.5, 71.0" />
            </div>
          </div>
        </div>

        <div class="space-y-1">
          <label class="text-xs font-bold text-slate-400 uppercase tracking-wider block">Pratinjau Hasil Grafik:</label>
          <div class="bg-[#090b0a] border border-emerald-950/40 rounded-xl p-3 flex justify-center items-center min-h-[180px]">
            <img :src="previewChartUrl" alt="Chart Preview" class="max-h-[220px] object-contain rounded" />
          </div>
        </div>

        <div class="flex items-center justify-between pt-2 border-t border-emerald-950/40">
          <button type="button" @click="clearChartModalData" class="px-3 py-2 bg-rose-950/60 hover:bg-rose-900 border border-rose-500/30 text-rose-300 text-xs font-semibold rounded-xl flex items-center gap-1.5 transition-all cursor-pointer active:scale-95">
            <Trash2 class="w-3.5 h-3.5 text-rose-400" />
            <span>Hapus / Reset Data</span>
          </button>
          <div class="flex items-center gap-3">
            <button type="button" @click="showChartModal = false" class="px-4 py-2 bg-slate-800 hover:bg-slate-700 text-slate-300 text-xs font-semibold rounded-xl cursor-pointer">Batal</button>
            <button type="button" @click="insertManualChart" class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold rounded-xl shadow-lg shadow-emerald-600/20 cursor-pointer">Sisipkan Grafik ke Laporan</button>
          </div>
        </div>
      </div>
    </div>

    <!-- LIVE RESEARCH PREVIEW MODAL -->
    <div v-if="showPreviewModal" class="fixed inset-0 z-[100] flex items-center justify-center p-4 bg-slate-950/80 backdrop-blur-md animate-fade-in overflow-y-auto">
      <div class="bg-[#0e1210] border border-emerald-500/30 rounded-2xl w-full max-w-4xl max-h-[90vh] flex flex-col shadow-2xl overflow-hidden my-auto">
        <!-- Modal Header -->
        <div class="flex items-center justify-between px-6 py-4 border-b border-emerald-950/60 bg-[#121614]">
          <div class="flex items-center gap-2.5">
            <div class="p-2 bg-emerald-500/10 rounded-xl text-emerald-400 border border-emerald-500/20">
              <Eye class="w-5 h-5" />
            </div>
            <div>
              <h3 class="text-base font-bold text-white">Live Preview / Pratinjau Tampilan Riset</h3>
              <p class="text-xs text-slate-400">Tampilan persis yang akan dilihat oleh pembaca di katalog publik</p>
            </div>
          </div>
          <button type="button" @click="showPreviewModal = false" class="text-slate-400 hover:text-white p-1.5 rounded-lg hover:bg-slate-800 transition-colors cursor-pointer">
            <X class="w-5 h-5" />
          </button>
        </div>

        <!-- Modal Content Preview Body -->
        <div class="p-6 md:p-8 overflow-y-auto space-y-6 flex-1 text-slate-100">
          <!-- Ticker & Recommendation Badges -->
          <div class="flex items-center gap-2 flex-wrap">
            <span v-if="form.ticker" class="px-3 py-1 bg-emerald-500/10 text-emerald-400 border border-emerald-500/30 rounded-full text-xs font-black uppercase tracking-wider">
              ${{ form.ticker }}
            </span>
            <span v-if="form.sector" class="px-3 py-1 bg-slate-800 text-slate-300 border border-slate-700 rounded-full text-xs font-semibold">
              {{ form.sector }}
            </span>
            <span class="px-3 py-1 bg-emerald-950/80 text-emerald-300 border border-emerald-800/50 rounded-full text-xs font-bold uppercase tracking-wider">
              {{ form.recommendation }}
            </span>
            <span v-if="form.target_price" class="px-3 py-1 bg-amber-500/10 text-amber-300 border border-amber-500/30 rounded-full text-xs font-bold">
              Target Price: Rp {{ form.target_price }} ({{ form.upside || '0%' }})
            </span>
          </div>

          <!-- Research Title -->
          <h1 class="text-2xl md:text-4xl font-extrabold text-white leading-tight tracking-tight">
            {{ form.title || 'Judul Riset Belum Diisi' }}
          </h1>

          <!-- Author Info & Position -->
          <div class="flex items-center gap-3 text-xs text-slate-400 border-b border-emerald-950/60 pb-4">
            <div class="w-7 h-7 rounded-full bg-emerald-500/20 text-emerald-400 font-bold flex items-center gap-1 justify-center border border-emerald-500/30 uppercase text-xs">
              {{ (form.author_role || 'A')[0] }}
            </div>
            <div>
              <p class="font-bold text-slate-200">{{ form.author_role || 'Research Analyst' }}</p>
              <p class="text-[11px] text-slate-400">{{ form.report_type }}</p>
            </div>
          </div>

          <!-- Subtitle / Short Summary -->
          <p v-if="form.subtitle" class="text-base text-slate-300 italic border-l-4 border-emerald-500 pl-4 py-1 bg-emerald-950/20 rounded-r-xl">
            {{ form.subtitle }}
          </p>

          <!-- Cover Image -->
          <div v-if="imagePreview" class="rounded-2xl overflow-hidden border border-emerald-950/40 shadow-xl max-h-[400px]">
            <img :src="imagePreview" alt="Cover Preview" class="w-full h-full object-cover max-h-[400px]" />
          </div>

          <!-- Formatted Research Content Body -->
          <div class="border-t border-emerald-950/60 pt-6 mt-6">
            <div class="text-xs font-bold uppercase tracking-widest text-emerald-400 mb-4 flex items-center gap-2">
              <span>Isi Tesis & Analisis Riset</span>
              <div class="h-px flex-1 bg-emerald-950/60"></div>
            </div>
            <div 
              v-if="form.content" 
              class="prose prose-invert prose-emerald max-w-none text-slate-200 leading-relaxed text-sm md:text-base space-y-4 quill-wrapper ql-editor px-0"
              v-html="form.content"
            ></div>
            <div v-else class="text-sm text-slate-500 italic py-8 text-center bg-[#090b0a] rounded-xl border border-dashed border-emerald-950/40">
              (Belum ada isi konten tesis riset yang ditulis)
            </div>
          </div>
        </div>

        <!-- Modal Footer -->
        <div class="px-6 py-4 bg-[#090b0a] border-t border-emerald-950/60 flex items-center justify-between">
          <span class="text-xs text-slate-400">Mode Pratinjau Penulis Riset</span>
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
  </MitraLayout>
</template>

<style>
/* High Contrast Dark Theme Toolbar */
.quill-wrapper .ql-toolbar.ql-snow {
  background: #121614 !important;
  border: 1px solid rgba(16, 185, 129, 0.3) !important;
  border-top-left-radius: 0.75rem !important;
  border-top-right-radius: 0.75rem !important;
  padding: 10px 14px !important;
}

.quill-wrapper .ql-container.ql-snow {
  background: #090b0a !important;
  border: 1px solid rgba(16, 185, 129, 0.3) !important;
  border-top: none !important;
  border-bottom-left-radius: 0.75rem !important;
  border-bottom-right-radius: 0.75rem !important;
  font-family: inherit !important;
  font-size: 15px !important;
  color: #f1f5f9 !important;
}

.quill-wrapper .ql-editor {
  padding: 1.25rem 1.5rem !important;
  line-height: 1.75 !important;
}

.quill-wrapper .ql-editor.ql-blank::before {
  color: #475569 !important;
  font-style: italic !important;
}

/* Toolbar Icons & Dropdowns */
.quill-wrapper .ql-stroke {
  stroke: #cbd5e1 !important;
}

.quill-wrapper .ql-fill {
  fill: #cbd5e1 !important;
}

.quill-wrapper .ql-picker {
  color: #cbd5e1 !important;
}

.quill-wrapper .ql-picker-options {
  background-color: #121614 !important;
  border: 1px solid rgba(16, 185, 129, 0.3) !important;
  box-shadow: 0 10px 25px rgba(0, 0, 0, 0.5) !important;
  border-radius: 0.5rem !important;
  padding: 6px !important;
}

.quill-wrapper .ql-picker-item:hover,
.quill-wrapper .ql-picker-label:hover {
  color: #34d399 !important;
}

.quill-wrapper .ql-picker-item:hover .ql-stroke,
.quill-wrapper .ql-picker-label:hover .ql-stroke {
  stroke: #34d399 !important;
}

.quill-wrapper button:hover .ql-stroke,
.quill-wrapper button.ql-active .ql-stroke {
  stroke: #34d399 !important;
}

.quill-wrapper button:hover .ql-fill,
.quill-wrapper button.ql-active .ql-fill {
  fill: #34d399 !important;
}

/* Headings Typography */
.quill-wrapper .ql-editor h1 {
  font-size: 1.875rem !important;
  font-weight: 800 !important;
  color: #ffffff !important;
  margin-top: 1.5rem !important;
  margin-bottom: 0.75rem !important;
  border-bottom: 1px solid rgba(16, 185, 129, 0.2);
  padding-bottom: 0.5rem;
}

.quill-wrapper .ql-editor h2 {
  font-size: 1.5rem !important;
  font-weight: 700 !important;
  color: #34d399 !important;
  margin-top: 1.25rem !important;
  margin-bottom: 0.5rem !important;
}

.quill-wrapper .ql-editor h3 {
  font-size: 1.25rem !important;
  font-weight: 600 !important;
  color: #f1f5f9 !important;
  margin-top: 1rem !important;
  margin-bottom: 0.5rem !important;
}

.quill-wrapper .ql-editor blockquote {
  border-left: 4px solid #10b981 !important;
  background: rgba(16, 185, 129, 0.05) !important;
  padding: 0.75rem 1.25rem !important;
  border-radius: 0 0.5rem 0.5rem 0 !important;
  margin: 1.25rem 0 !important;
  color: #cbd5e1 !important;
  font-style: italic !important;
}

.quill-wrapper .ql-editor pre.ql-syntax {
  background-color: #0d110f !important;
  border: 1px solid rgba(16, 185, 129, 0.2) !important;
  border-radius: 0.5rem !important;
  color: #a7f3d0 !important;
  padding: 1rem !important;
}

/* Images in Editor */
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
  margin: 1.5rem 0 !important;
  background-color: #090b0a !important;
  border-radius: 0.75rem !important;
  border: 1px solid rgba(16, 185, 129, 0.3) !important;
  box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.5) !important;
  display: table !important;
}

.quill-wrapper .ql-editor .custom-table-wrapper tr,
.quill-wrapper .ql-editor table tr {
  display: table-row !important;
}

.quill-wrapper .ql-editor .custom-table-wrapper td,
.quill-wrapper .ql-editor table td {
  display: table-cell !important;
  padding: 12px 16px !important;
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
</style>
