<script setup>
import { ref, computed, watch } from 'vue';
import { 
  LayoutGrid, 
  Palette, 
  Undo2, 
  Redo2, 
  Monitor, 
  Smartphone, 
  Eye, 
  Check, 
  MoreVertical, 
  GripVertical, 
  Trash2, 
  Copy, 
  ChevronUp, 
  ChevronDown, 
  Plus, 
  Heading, 
  AlignLeft, 
  Image as ImageIcon, 
  PlayCircle, 
  MousePointerClick, 
  Code2, 
  Award, 
  Share2, 
  Code, 
  Minus, 
  TrendingUp, 
  Compass, 
  Maximize2,
  Settings,
  X,
  Pencil,
  PanelTop,
  PanelBottom,
  RotateCcw,
  Edit2
} from '@lucide/vue';
import { 
  BLOCK_TYPES, 
  createDefaultBlock, 
  getPlainBlocks,
  getBlocksForPublication,
  blocksToEmailHtml 
} from '@/Utils/emailTemplates';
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
  currentCategoryObject: {
    type: Object,
    required: true
  }
});

const emit = defineEmits(['update:content', 'openPreview']);

// Layout states
const sidebarTab = ref('content'); // 'content' | 'style'
const contentSubTab = ref('blocks'); // 'blocks' | 'sections'
const previewDevice = ref('desktop'); // 'desktop' | 'mobile'
const selectedBlockId = ref(null);
const activeTheme = ref('light');
const isDirty = ref(false);
const isUploadingImage = ref(false);

// Header & Footer Editable Configuration
const defaultHeaderConfig = {
  showHeader: true,
  logoType: 'text', // 'text' | 'image'
  brandName: 'AVENIR',
  brandSuffix: 'RESEARCH',
  logoImageUrl: '',
  rightLinkText: 'researchavenir.com →',
  rightLinkUrl: 'https://researchavenir.com'
};

const defaultFooterConfig = {
  showFooter: true,
  companyName: 'PT Avenir Fortuna Corporindo',
  address: 'Jakarta, Indonesia',
  unsubscribeText: 'Email ini dikirim ke {{email}} • Kelola Preferensi / Unsubscribe',
  unsubscribeUrl: 'https://researchavenir.com/profile'
};

const headerConfig = ref({ ...defaultHeaderConfig });
const footerConfig = ref({ ...defaultFooterConfig });

const selectHeader = () => {
  selectedBlockId.value = 'HEADER_SECTION';
};

const selectFooter = () => {
  selectedBlockId.value = 'FOOTER_SECTION';
};

const resetHeader = () => {
  headerConfig.value = { ...defaultHeaderConfig };
  recordHistory();
  compileAndSync();
};

const resetFooter = () => {
  footerConfig.value = { ...defaultFooterConfig };
  recordHistory();
  compileAndSync();
};

// Undo / Redo history
const history = ref([]);
const historyIndex = ref(-1);

// Blocks state
const blocks = ref([]);
const draggedIndex = ref(null);
const dragOverIndex = ref(null);
const dragOverPosition = ref(null);
// Tipe blok dari palet yang sedang diseret (lebih andal daripada dataTransfer custom MIME)
const draggedPaletteType = ref(null);

// Switch global theme with automatic typography contrast adaptation
const setTheme = (themeName) => {
  activeTheme.value = themeName;
  if (themeName === 'light' || themeName === 'formal') {
    blocks.value.forEach(b => {
      if (b.type === 'title' && (b.props.color === '#ffffff' || !b.props.color)) {
        b.props.color = '#0f172a';
      }
    });
  } else if (themeName === 'dark') {
    blocks.value.forEach(b => {
      if (b.type === 'title' && (b.props.color === '#0f172a' || !b.props.color)) {
        b.props.color = '#ffffff';
      }
    });
  }
  recordHistory();
  compileAndSync();
};

// Load publication into visual blocks
const loadPublication = (item) => {
  if (!item) return;
  const pubBlocks = getBlocksForPublication(item);

  // If currently in light or formal mode, adapt title color
  if (activeTheme.value === 'light' || activeTheme.value === 'formal') {
    pubBlocks.forEach(b => {
      if (b.type === 'title') {
        b.props.color = '#0f172a';
      }
    });
  }

  blocks.value = JSON.parse(JSON.stringify(pubBlocks));
  if (item.title) {
    props.form.subject = `[${item.typeBadge || 'Riset'}] ${item.title}`;
    props.form.title = `[Publikasi] ${item.title}`;
  }
  selectedBlockId.value = null;
  recordHistory();
  compileAndSync();

  Swal.fire({
    toast: true,
    position: 'top-end',
    icon: 'success',
    title: 'Publikasi Dimuat ke Kanvas!',
    text: `"${item.title}" berhasil dimuat ke editor visual.`,
    showConfirmButton: false,
    timer: 2500,
    background: '#121815',
    color: '#ffffff'
  });
};

defineExpose({
  loadPublication,
  setTheme,
  selectHeader,
  selectFooter,
  headerConfig,
  footerConfig
});

const getDynamicCalloutClass = (block) => {
  const isLight = activeTheme.value === 'light' || activeTheme.value === 'formal';
  const variant = block.props?.variant || 'emerald';
  if (isLight) {
    if (variant === 'sky') return 'bg-sky-50 border-sky-200 border-l-sky-500 text-sky-950';
    if (variant === 'amber') return 'bg-amber-50 border-amber-200 border-l-amber-500 text-amber-950';
    if (variant === 'dark') return 'bg-slate-100 border-slate-300 border-l-slate-700 text-slate-900';
    return 'bg-emerald-50 border-emerald-200 border-l-emerald-600 text-emerald-950';
  } else {
    if (variant === 'sky') return 'bg-sky-950/30 border-sky-400/40 border-l-sky-400 text-sky-200';
    if (variant === 'amber') return 'bg-amber-950/30 border-amber-400/40 border-l-amber-400 text-amber-200';
    if (variant === 'dark') return 'bg-[#090d0b] border-[#1f2e26] border-l-gray-400 text-gray-300';
    return 'bg-[#0c120f] border-emerald-500/40 border-l-emerald-400 text-emerald-300';
  }
};

// Icons mapping for Brevo Blocks
const iconMap = {
  title: Heading,
  text: AlignLeft,
  image: ImageIcon,
  video: PlayCircle,
  button: MousePointerClick,
  dynamic: Code2,
  logo: Award,
  social: Share2,
  html: Code,
  divider: Minus,
  product: TrendingUp,
  navigation: Compass,
  spacer: Maximize2
};

// Initialize with plain starter blocks
blocks.value = getPlainBlocks();
recordHistory();
compileAndSync();

// Record history for Undo / Redo
function recordHistory() {
  if (historyIndex.value < history.value.length - 1) {
    history.value = history.value.slice(0, historyIndex.value + 1);
  }
  history.value.push(JSON.parse(JSON.stringify({
    blocks: blocks.value,
    headerConfig: headerConfig.value,
    footerConfig: footerConfig.value
  })));
  historyIndex.value = history.value.length - 1;
  isDirty.value = true;
}

const canUndo = computed(() => historyIndex.value > 0);
const canRedo = computed(() => historyIndex.value < history.value.length - 1);

const undo = () => {
  if (!canUndo.value) return;
  historyIndex.value--;
  const state = JSON.parse(JSON.stringify(history.value[historyIndex.value]));
  if (state.blocks) {
    blocks.value = state.blocks;
    if (state.headerConfig) headerConfig.value = state.headerConfig;
    if (state.footerConfig) footerConfig.value = state.footerConfig;
  } else {
    blocks.value = state;
  }
  compileAndSync(false);
};

const redo = () => {
  if (!canRedo.value) return;
  historyIndex.value++;
  const state = JSON.parse(JSON.stringify(history.value[historyIndex.value]));
  if (state.blocks) {
    blocks.value = state.blocks;
    if (state.headerConfig) headerConfig.value = state.headerConfig;
    if (state.footerConfig) footerConfig.value = state.footerConfig;
  } else {
    blocks.value = state;
  }
  compileAndSync(false);
};

// Compile blocks to HTML and sync
function compileAndSync(shouldRecord = true) {
  const compiled = blocksToEmailHtml(blocks.value, {
    theme: activeTheme.value,
    subject: props.form.subject || 'Siaran Avenir Research',
    preheader: props.form.subject || 'Informasi terbaru dari Avenir Research.',
    header: headerConfig.value,
    footer: footerConfig.value
  });
  props.form.body_content = compiled;
  emit('update:content', compiled);
  if (shouldRecord) {
    isDirty.value = true;
  }
}

// Watch blocks deep changes
watch(
  blocks,
  () => {
    compileAndSync(false);
  },
  { deep: true }
);

// Watch headerConfig changes
watch(
  headerConfig,
  () => {
    compileAndSync(false);
  },
  { deep: true }
);

// Watch footerConfig changes
watch(
  footerConfig,
  () => {
    compileAndSync(false);
  },
  { deep: true }
);

// Active selected block
const selectedBlock = computed(() => {
  return blocks.value.find(b => b.id === selectedBlockId.value) || null;
});

const selectBlock = (id) => {
  selectedBlockId.value = id;
};

// Add block
const addBlock = (type, insertIndex = null) => {
  const newBlock = createDefaultBlock(type);
  if (insertIndex !== null) {
    const safeIndex = Math.max(0, Math.min(insertIndex, blocks.value.length));
    blocks.value.splice(safeIndex, 0, newBlock);
  } else {
    blocks.value.push(newBlock);
  }
  selectedBlockId.value = newBlock.id;
  recordHistory();
  compileAndSync();
};

// Remove block
const removeBlock = (index, e) => {
  if (e) e.stopPropagation();
  if (blocks.value.length <= 1) {
    Swal.fire({
      icon: 'info',
      title: 'Minimal 1 Blok',
      text: 'Email harus memiliki minimal satu blok konten.',
      background: '#121815',
      color: '#ffffff',
      confirmButtonColor: '#10b981'
    });
    return;
  }
  const removedId = blocks.value[index]?.id;
  blocks.value.splice(index, 1);
  if (selectedBlockId.value === removedId) {
    selectedBlockId.value = null;
  }
  recordHistory();
  compileAndSync();
};

// Duplicate block
const duplicateBlock = (index, e) => {
  if (e) e.stopPropagation();
  const source = blocks.value[index];
  const clone = JSON.parse(JSON.stringify(source));
  clone.id = 'blk_' + Math.random().toString(36).substring(2, 9);
  blocks.value.splice(index + 1, 0, clone);
  selectedBlockId.value = clone.id;
  recordHistory();
  compileAndSync();
};

// Move block
const moveBlock = (index, direction, e) => {
  if (e) e.stopPropagation();
  const target = index + direction;
  if (target < 0 || target >= blocks.value.length) return;
  const item = blocks.value.splice(index, 1)[0];
  blocks.value.splice(target, 0, item);
  recordHistory();
  compileAndSync();
};

// Image file upload (drag & drop / file picker) into image blocks
const uploadImageFile = async (file) => {
  if (!file || !file.type?.startsWith('image/')) return null;

  if (file.size > 5 * 1024 * 1024) {
    Swal.fire({
      icon: 'error',
      title: 'Ukuran Gambar Terlalu Besar',
      text: 'Maksimal 5MB per gambar.',
      background: '#121815',
      color: '#ffffff',
      confirmButtonColor: '#10b981'
    });
    return null;
  }

  isUploadingImage.value = true;
  const formData = new FormData();
  formData.append('image', file);

  try {
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content ?? '';
    const res = await fetch(route('admin.email-blasts.upload-image'), {
      method: 'POST',
      headers: {
        'X-CSRF-TOKEN': csrfToken,
        'Accept': 'application/json',
      },
      body: formData,
    });

    const data = await res.json().catch(() => ({}));
    if (!res.ok) {
      const validationMessage = Object.values(data.errors || {}).flat()[0];
      throw new Error(validationMessage || data.message || `Upload HTTP status ${res.status}`);
    }

    if (data.success && data.url) return data;
    throw new Error(data.message || 'Upload gagal');
  } catch (err) {
    console.error('Image upload error:', err);
    Swal.fire({
      icon: 'error',
      title: 'Gagal Mengunggah Gambar',
      text: err.message || 'Terjadi kesalahan saat mengunggah gambar.',
      background: '#121815',
      color: '#ffffff',
      confirmButtonColor: '#10b981'
    });
    return null;
  } finally {
    isUploadingImage.value = false;
  }
};

const applyImageToBlock = (block, file, uploadedImage) => {
  block.props.url = uploadedImage.url;
  block.props.storagePath = uploadedImage.path || '';
  block.props.mime = uploadedImage.mime || file.type || '';
  if (!block.props.alt) block.props.alt = file.name;
  recordHistory();
  compileAndSync();
};

const onImageDrop = async (e, block) => {
  e.preventDefault();
  e.stopPropagation();
  const file = Array.from(e.dataTransfer?.files || []).find(f => f.type.startsWith('image/'));
  if (!file) return;
  const uploadedImage = await uploadImageFile(file);
  if (uploadedImage) applyImageToBlock(block, file, uploadedImage);
};

const onImageFileInput = async (e, block) => {
  const file = e.target.files?.[0];
  e.target.value = '';
  if (!file) return;
  const uploadedImage = await uploadImageFile(file);
  if (uploadedImage) applyImageToBlock(block, file, uploadedImage);
};

// HTML5 Drag & Drop handlers
const getDraggedPaletteType = (e) => {
  return draggedPaletteType.value
    || e?.dataTransfer?.getData('application/avenir-block-type')
    || null;
};

const resetDragState = () => {
  draggedIndex.value = null;
  draggedPaletteType.value = null;
  dragOverIndex.value = null;
  dragOverPosition.value = null;
};

const onPaletteDragStart = (e, type) => {
  draggedPaletteType.value = type;
  e.dataTransfer.effectAllowed = 'copy';
  // Sertakan text/plain sebagai fallback (Safari hanya mendukung tipe standar)
  e.dataTransfer.setData('application/avenir-block-type', type);
  e.dataTransfer.setData('text/plain', type);
};

const onPaletteDragEnd = () => {
  resetDragState();
};

const onCanvasBlockDragStart = (e, index) => {
  draggedIndex.value = index;
  draggedPaletteType.value = null;
  e.dataTransfer.effectAllowed = 'move';
  e.dataTransfer.setData('application/avenir-block-index', index.toString());
  e.dataTransfer.setData('text/plain', index.toString());
};

const onCanvasBlockDragEnd = () => {
  resetDragState();
};

const onCanvasBlockDragOver = (e, index) => {
  // Saat menyeret berkas gambar dari OS, jangan tampilkan indikator urutan blok
  if (Array.from(e.dataTransfer?.types || []).includes('Files')) {
    dragOverIndex.value = null;
    dragOverPosition.value = null;
    return;
  }

  const paletteType = getDraggedPaletteType(e);
  if (!paletteType && draggedIndex.value === null) {
    dragOverIndex.value = null;
    dragOverPosition.value = null;
    return;
  }

  e.preventDefault();
  e.dataTransfer.dropEffect = paletteType ? 'copy' : 'move';
  dragOverIndex.value = index;
  const bounds = e.currentTarget.getBoundingClientRect();
  dragOverPosition.value = e.clientY < bounds.top + (bounds.height / 2) ? 'before' : 'after';
};

const onCanvasBlockDrop = (e, dropIndex) => {
  // Biarkan file dari OS diteruskan ke canvas root agar dibuat sebagai image block.
  if (Array.from(e.dataTransfer?.types || []).includes('Files')) {
    dragOverIndex.value = null;
    dragOverPosition.value = null;
    return;
  }

  const paletteType = getDraggedPaletteType(e);
  const isPaletteType = paletteType && BLOCK_TYPES.some(b => b.type === paletteType);
  if (!isPaletteType && draggedIndex.value === null) return;

  e.preventDefault();
  e.stopPropagation(); // hindari handler root ikut menambah blok (double add)
  const insertIndex = dropIndex + (dragOverPosition.value === 'after' ? 1 : 0);

  if (isPaletteType) {
    addBlock(paletteType, insertIndex);
  } else if (draggedIndex.value !== null) {
    const sourceIndex = draggedIndex.value;
    const adjustedInsertIndex = sourceIndex < insertIndex ? insertIndex - 1 : insertIndex;

    if (adjustedInsertIndex !== sourceIndex) {
      const item = blocks.value.splice(sourceIndex, 1)[0];
      blocks.value.splice(adjustedInsertIndex, 0, item);
      selectedBlockId.value = item.id;
      recordHistory();
      compileAndSync();
    }
  }
  resetDragState();
};

const onCanvasRootDragOver = (e) => {
  const types = Array.from(e.dataTransfer?.types || []);
  if (types.includes('Files') || draggedPaletteType.value) {
    e.dataTransfer.dropEffect = 'copy';
  } else {
    e.dataTransfer.dropEffect = 'move';
  }
};

const onCanvasRootDragLeave = (e) => {
  if (!e.currentTarget.contains(e.relatedTarget)) {
    dragOverIndex.value = null;
    dragOverPosition.value = null;
  }
};

const onCanvasRootDrop = async (e) => {
  const paletteType = getDraggedPaletteType(e);
  const isPaletteType = paletteType && BLOCK_TYPES.some(b => b.type === paletteType);
  if (isPaletteType) {
    e.preventDefault();
    addBlock(paletteType);
    resetDragState();
    return;
  }

  const file = Array.from(e.dataTransfer?.files || []).find(f => f.type.startsWith('image/'));
  if (file) {
    e.preventDefault();
    const uploadedImage = await uploadImageFile(file);
    if (uploadedImage) {
      const newBlock = createDefaultBlock('image');
      newBlock.props.url = uploadedImage.url;
      newBlock.props.storagePath = uploadedImage.path || '';
      newBlock.props.mime = uploadedImage.mime || file.type || '';
      newBlock.props.alt = file.name;
      blocks.value.push(newBlock);
      selectedBlockId.value = newBlock.id;
      recordHistory();
      compileAndSync();
    }
    resetDragState();
    return;
  }

  // Menjatuhkan blok pada area kosong canvas memindahkannya ke urutan terakhir.
  if (draggedIndex.value !== null) {
    e.preventDefault();
    const sourceIndex = draggedIndex.value;
    if (sourceIndex !== blocks.value.length - 1) {
      const item = blocks.value.splice(sourceIndex, 1)[0];
      blocks.value.push(item);
      selectedBlockId.value = item.id;
      recordHistory();
      compileAndSync();
    }
    resetDragState();
  }
};
</script>

<template>
  <div class="rounded-2xl border border-[#1f2e26] bg-[#090d0b] overflow-hidden shadow-2xl flex flex-col min-h-[720px]">
    
    <!-- Top Brevo Header Bar -->
    <div class="h-14 bg-[#0d1410] border-b border-[#1f2e26] px-4 flex items-center justify-between gap-4 select-none">
      
      <!-- Left: Logo & Title & Undo/Redo & Save Status -->
      <div class="flex items-center gap-3 min-w-0">
        <div class="w-8 h-8 rounded-lg bg-emerald-500/20 border border-emerald-500/40 flex items-center justify-center text-emerald-400 font-extrabold text-sm shadow-sm">
          A
        </div>
        
        <div class="min-w-0">
          <div class="flex items-center gap-2">
            <span class="text-xs font-bold text-white truncate max-w-[180px] sm:max-w-xs">
              {{ form.title || form.subject || 'Email Blast Draft' }}
            </span>
          </div>
        </div>

        <div class="h-4 w-px bg-[#1f2e26] mx-1"></div>

        <!-- Undo & Redo Buttons -->
        <div class="flex items-center gap-1">
          <button
            type="button"
            @click="undo"
            :disabled="!canUndo"
            class="p-1.5 rounded-lg text-gray-400 hover:text-white hover:bg-[#16221c] disabled:opacity-30 disabled:cursor-not-allowed transition cursor-pointer"
            title="Urungkan (Undo)"
          >
            <Undo2 class="w-3.5 h-3.5" />
          </button>
          <button
            type="button"
            @click="redo"
            :disabled="!canRedo"
            class="p-1.5 rounded-lg text-gray-400 hover:text-white hover:bg-[#16221c] disabled:opacity-30 disabled:cursor-not-allowed transition cursor-pointer"
            title="Ulangi (Redo)"
          >
            <Redo2 class="w-3.5 h-3.5" />
          </button>
        </div>

        <!-- Status Indicator -->
        <span class="hidden md:inline-flex text-[11px] text-gray-400 ml-2 items-center gap-1.5">
          <span class="w-1.5 h-1.5 rounded-full bg-emerald-400"></span>
          <span>Perubahan tersinkron</span>
        </span>
      </div>

      <!-- Right: Device Toggle & Actions -->
      <div class="flex items-center gap-2 shrink-0">
        <!-- Device Switcher: Desktop vs Mobile -->
        <div class="flex items-center bg-[#090d0b] p-1 rounded-xl border border-[#1f2e26]">
          <button
            type="button"
            @click="previewDevice = 'desktop'"
            :class="[
              'p-1.5 rounded-lg text-xs font-semibold transition cursor-pointer',
              previewDevice === 'desktop' ? 'bg-emerald-500/20 text-emerald-300 border border-emerald-500/30' : 'text-gray-400 hover:text-white'
            ]"
            title="Tampilan Komputer (Desktop)"
          >
            <Monitor class="w-4 h-4" />
          </button>
          <button
            type="button"
            @click="previewDevice = 'mobile'"
            :class="[
              'p-1.5 rounded-lg text-xs font-semibold transition cursor-pointer',
              previewDevice === 'mobile' ? 'bg-emerald-500/20 text-emerald-300 border border-emerald-500/30' : 'text-gray-400 hover:text-white'
            ]"
            title="Tampilan Ponsel (Mobile)"
          >
            <Smartphone class="w-4 h-4" />
          </button>
        </div>

        <button
          type="button"
          @click="emit('openPreview')"
          class="px-3 py-1.5 bg-[#121815] hover:bg-gray-800 text-gray-200 border border-[#1f2e26] rounded-xl text-xs font-semibold flex items-center gap-1.5 transition cursor-pointer"
        >
          <Eye class="w-3.5 h-3.5 text-emerald-400" />
          <span class="hidden sm:inline">Preview & test</span>
        </button>
      </div>

    </div>

    <!-- Main Workspace Area: Sidebar (Navigation + Subpanel) + Canvas -->
    <div class="flex-1 grid grid-cols-1 md:grid-cols-12 overflow-hidden">
      
      <!-- LEFT COLUMN 1: Narrow Vertical Strip Tabs (Content vs Style) -->
      <div class="md:col-span-1 bg-[#0a0f0d] border-r border-[#1f2e26] p-2 flex md:flex-col items-center justify-start gap-3 select-none">
        <button
          type="button"
          @click="sidebarTab = 'content'"
          :class="[
            'flex flex-col items-center justify-center p-2 rounded-xl w-full text-center transition cursor-pointer',
            sidebarTab === 'content' ? 'bg-emerald-500/10 text-emerald-400 border border-emerald-500/30' : 'text-gray-400 hover:text-white hover:bg-[#121815]'
          ]"
        >
          <LayoutGrid class="w-5 h-5 mb-1" />
          <span class="text-[10px] font-bold">Content</span>
        </button>

        <button
          type="button"
          @click="sidebarTab = 'style'"
          :class="[
            'flex flex-col items-center justify-center p-2 rounded-xl w-full text-center transition cursor-pointer',
            sidebarTab === 'style' ? 'bg-emerald-500/10 text-emerald-400 border border-emerald-500/30' : 'text-gray-400 hover:text-white hover:bg-[#121815]'
          ]"
        >
          <Palette class="w-5 h-5 mb-1" />
          <span class="text-[10px] font-bold">Style</span>
        </button>
      </div>

      <!-- LEFT COLUMN 2: Secondary Panel (Blocks Grid / Block Settings) -->
      <div class="md:col-span-4 bg-[#0d1410] border-r border-[#1f2e26] p-4 flex flex-col overflow-y-auto max-h-[750px] custom-scrollbar">
        
        <!-- View A: Selected Block Settings (if block clicked) -->
        <div v-if="selectedBlock" class="space-y-4">
          <div class="flex items-center justify-between pb-3 border-b border-[#1f2e26]">
            <div class="flex items-center gap-2">
              <Settings class="w-4 h-4 text-emerald-400" />
              <h4 class="text-xs font-bold text-white uppercase tracking-wider">
                Edit {{ BLOCK_TYPES.find(b => b.type === selectedBlock.type)?.label || selectedBlock.type }}
              </h4>
            </div>
            <button
              type="button"
              @click="selectedBlockId = null"
              class="p-1 text-gray-400 hover:text-white rounded-lg hover:bg-[#16221c] transition cursor-pointer"
              title="Tutup Inspector"
            >
              <X class="w-4 h-4" />
            </button>
          </div>

          <!-- Specific Props Controls for ALL 13 Block Types -->

          <!-- 1. TITLE PROPS -->
          <div v-if="selectedBlock.type === 'title'" class="space-y-3">
            <div>
              <label class="block text-[10px] font-bold uppercase text-gray-400 mb-1">Teks Judul</label>
              <input v-model="selectedBlock.props.text" type="text" class="w-full bg-[#090d0b] border border-[#1f2e26] rounded-xl px-3 py-2 text-xs text-white focus:outline-none focus:border-emerald-500" placeholder="Tulis judul..." />
            </div>
            <div>
              <label class="block text-[10px] font-bold uppercase text-gray-400 mb-1">Badge Kategori (Opsional)</label>
              <input v-model="selectedBlock.props.badge" type="text" placeholder="Contoh: RISET TERKINI" class="w-full bg-[#090d0b] border border-[#1f2e26] rounded-xl px-3 py-2 text-xs text-white focus:outline-none focus:border-emerald-500" />
            </div>
            <div class="grid grid-cols-2 gap-2">
              <div>
                <label class="block text-[10px] font-bold uppercase text-gray-400 mb-1">Ukuran Font</label>
                <select v-model="selectedBlock.props.size" class="w-full bg-[#090d0b] border border-[#1f2e26] rounded-xl px-2.5 py-2 text-xs text-white focus:outline-none focus:border-emerald-500">
                  <option value="18px">Kecil (18px)</option>
                  <option value="20px">Sedang (20px)</option>
                  <option value="24px">Besar (24px)</option>
                  <option value="28px">Sangat Besar (28px)</option>
                  <option value="32px">Hero Title (32px)</option>
                </select>
              </div>
              <div>
                <label class="block text-[10px] font-bold uppercase text-gray-400 mb-1">Perataan</label>
                <select v-model="selectedBlock.props.align" class="w-full bg-[#090d0b] border border-[#1f2e26] rounded-xl px-2.5 py-2 text-xs text-white focus:outline-none focus:border-emerald-500">
                  <option value="left">Kiri</option>
                  <option value="center">Tengah</option>
                  <option value="right">Kanan</option>
                </select>
              </div>
            </div>
            <div>
              <label class="block text-[10px] font-bold uppercase text-gray-400 mb-1">Warna Judul</label>
              <div class="flex items-center gap-2">
                <button type="button" @click="selectedBlock.props.color = '#ffffff'" :class="['w-6 h-6 rounded-full bg-white border-2', selectedBlock.props.color === '#ffffff' ? 'border-emerald-400' : 'border-transparent']" title="Putih"></button>
                <button type="button" @click="selectedBlock.props.color = '#34d399'" :class="['w-6 h-6 rounded-full bg-[#34d399] border-2', selectedBlock.props.color === '#34d399' ? 'border-white' : 'border-transparent']" title="Emerald"></button>
                <button type="button" @click="selectedBlock.props.color = '#38bdf8'" :class="['w-6 h-6 rounded-full bg-[#38bdf8] border-2', selectedBlock.props.color === '#38bdf8' ? 'border-white' : 'border-transparent']" title="Sky"></button>
                <button type="button" @click="selectedBlock.props.color = '#fbbf24'" :class="['w-6 h-6 rounded-full bg-[#fbbf24] border-2', selectedBlock.props.color === '#fbbf24' ? 'border-white' : 'border-transparent']" title="Amber"></button>
                <input v-model="selectedBlock.props.color" type="text" class="flex-1 bg-[#090d0b] border border-[#1f2e26] rounded-xl px-2.5 py-1 text-xs text-white font-mono" placeholder="#ffffff" />
              </div>
            </div>
          </div>

          <!-- 2. TEXT PROPS -->
          <div v-else-if="selectedBlock.type === 'text'" class="space-y-3">
            <div>
              <div class="flex items-center justify-between mb-1">
                <label class="block text-[10px] font-bold uppercase text-gray-400">Konten Paragraf</label>
                <span class="text-[10px] text-gray-500">Mendukung Tag Variabel</span>
              </div>
              <textarea v-model="selectedBlock.props.content" rows="6" class="w-full bg-[#090d0b] border border-[#1f2e26] rounded-xl p-3 text-xs text-gray-200 leading-relaxed focus:outline-none focus:border-emerald-500 font-sans"></textarea>
            </div>
            <!-- Quick Tag Pills -->
            <div class="flex flex-wrap gap-1.5 items-center">
              <span class="text-[10px] text-gray-400">Sisipkan Tag:</span>
              <button 
                type="button" 
                @click="selectedBlock.props.content += ' {{name}}'"
                class="px-2 py-0.5 rounded bg-emerald-500/10 text-emerald-400 border border-emerald-500/20 text-[10px] font-mono hover:bg-emerald-500/20 cursor-pointer"
              >
                + &#123;&#123;name&#125;&#125;
              </button>
              <button 
                type="button" 
                @click="selectedBlock.props.content += ' {{email}}'"
                class="px-2 py-0.5 rounded bg-sky-500/10 text-sky-400 border border-sky-500/20 text-[10px] font-mono hover:bg-sky-500/20 cursor-pointer"
              >
                + &#123;&#123;email&#125;&#125;
              </button>
            </div>
          </div>

          <!-- 3. BUTTON PROPS -->
          <div v-else-if="selectedBlock.type === 'button'" class="space-y-3">
            <div>
              <label class="block text-[10px] font-bold uppercase text-gray-400 mb-1">Teks Tombol</label>
              <input v-model="selectedBlock.props.label" type="text" class="w-full bg-[#090d0b] border border-[#1f2e26] rounded-xl px-3 py-2 text-xs text-white font-bold focus:outline-none focus:border-emerald-500" />
            </div>
            <div>
              <label class="block text-[10px] font-bold uppercase text-gray-400 mb-1">Tautan Web URL</label>
              <input v-model="selectedBlock.props.url" type="text" class="w-full bg-[#090d0b] border border-[#1f2e26] rounded-xl px-3 py-2 text-xs text-emerald-400 focus:outline-none focus:border-emerald-500 font-mono" />
            </div>
            <div class="grid grid-cols-2 gap-2">
              <div>
                <label class="block text-[10px] font-bold uppercase text-gray-400 mb-1">Warna Tombol</label>
                <div class="flex items-center gap-1.5 flex-wrap">
                  <button type="button" @click="selectedBlock.props.backgroundColor = '#0284c7'" :class="['w-6 h-6 rounded-full bg-[#0284c7] border-2', selectedBlock.props.backgroundColor === '#0284c7' ? 'border-white' : 'border-transparent']" title="Sky Blue"></button>
                  <button type="button" @click="selectedBlock.props.backgroundColor = '#10b981'" :class="['w-6 h-6 rounded-full bg-[#10b981] border-2', selectedBlock.props.backgroundColor === '#10b981' ? 'border-white' : 'border-transparent']" title="Emerald Green"></button>
                  <button type="button" @click="selectedBlock.props.backgroundColor = '#f59e0b'" :class="['w-6 h-6 rounded-full bg-[#f59e0b] border-2', selectedBlock.props.backgroundColor === '#f59e0b' ? 'border-white' : 'border-transparent']" title="Amber Orange"></button>
                  <button type="button" @click="selectedBlock.props.backgroundColor = '#e11d48'" :class="['w-6 h-6 rounded-full bg-[#e11d48] border-2', selectedBlock.props.backgroundColor === '#e11d48' ? 'border-white' : 'border-transparent']" title="Rose Red"></button>
                  <button type="button" @click="selectedBlock.props.backgroundColor = '#121815'" :class="['w-6 h-6 rounded-full bg-[#121815] border-2', selectedBlock.props.backgroundColor === '#121815' ? 'border-white' : 'border-transparent']" title="Dark Slate"></button>
                </div>
              </div>
              <div>
                <label class="block text-[10px] font-bold uppercase text-gray-400 mb-1">Perataan</label>
                <select v-model="selectedBlock.props.align" class="w-full bg-[#090d0b] border border-[#1f2e26] rounded-xl px-2 py-1.5 text-xs text-white focus:outline-none focus:border-emerald-500">
                  <option value="center">Tengah</option>
                  <option value="left">Kiri</option>
                  <option value="right">Kanan</option>
                </select>
              </div>
            </div>
            <div class="flex items-center gap-2 pt-1">
              <input v-model="selectedBlock.props.fullWidth" type="checkbox" id="fullWidthBtn" class="rounded bg-[#090d0b] border-[#1f2e26] text-emerald-500 focus:ring-emerald-500" />
              <label for="fullWidthBtn" class="text-xs text-gray-300 select-none cursor-pointer">Lebar Penuh (100% Width)</label>
            </div>
          </div>

          <!-- 4. IMAGE PROPS -->
          <div v-else-if="selectedBlock.type === 'image'" class="space-y-3">
            <label
              :class="[
                'flex items-center justify-center gap-2 rounded-xl border border-dashed px-3 py-3 text-xs font-bold transition',
                isUploadingImage
                  ? 'pointer-events-none border-emerald-500/30 bg-emerald-500/5 text-emerald-500/60'
                  : 'cursor-pointer border-emerald-500/40 bg-emerald-500/10 text-emerald-400 hover:border-emerald-400 hover:bg-emerald-500/20'
              ]"
            >
              <ImageIcon class="w-4 h-4" />
              <span>{{ isUploadingImage ? 'Mengunggah gambar…' : (selectedBlock.props.url ? 'Ganti Gambar dari Komputer' : 'Upload Gambar dari Komputer') }}</span>
              <input
                type="file"
                accept="image/jpeg,image/png,image/webp,image/gif"
                class="hidden"
                @change="onImageFileInput($event, selectedBlock)"
              />
            </label>
            <p class="text-[10px] leading-relaxed text-gray-500">
              JPG, PNG, WebP, atau GIF, maksimal 5 MB. Gambar diunggah ke server dan URL publiknya dimasukkan ke badan email.
            </p>
            <div>
              <label class="block text-[10px] font-bold uppercase text-gray-400 mb-1">URL Gambar</label>
              <input v-model="selectedBlock.props.url" type="text" class="w-full bg-[#090d0b] border border-[#1f2e26] rounded-xl px-3 py-2 text-xs text-white focus:outline-none focus:border-emerald-500 font-mono" />
            </div>
            <div v-if="selectedBlock.props.mime" class="flex items-center justify-between gap-2 rounded-lg border border-[#1f2e26] bg-[#090d0b] px-2.5 py-1.5 text-[10px]">
              <span class="text-gray-500">MIME</span>
              <span class="truncate font-mono text-emerald-400">{{ selectedBlock.props.mime }}</span>
            </div>
            <div>
              <label class="block text-[10px] font-bold uppercase text-gray-400 mb-1">Teks Alt (Aksesibilitas)</label>
              <input v-model="selectedBlock.props.alt" type="text" class="w-full bg-[#090d0b] border border-[#1f2e26] rounded-xl px-3 py-2 text-xs text-white focus:outline-none focus:border-emerald-500" />
            </div>
            <div>
              <label class="block text-[10px] font-bold uppercase text-gray-400 mb-1">Teks Keterangan / Caption (Opsional)</label>
              <input v-model="selectedBlock.props.caption" type="text" placeholder="Contoh: Sumber: Bursa Efek Indonesia" class="w-full bg-[#090d0b] border border-[#1f2e26] rounded-xl px-3 py-2 text-xs text-white focus:outline-none focus:border-emerald-500" />
            </div>
            <div>
              <label class="block text-[10px] font-bold uppercase text-gray-400 mb-1">Tautan Klik Gambar (Opsional)</label>
              <input v-model="selectedBlock.props.linkUrl" type="text" placeholder="https://..." class="w-full bg-[#090d0b] border border-[#1f2e26] rounded-xl px-3 py-2 text-xs text-emerald-400 focus:outline-none focus:border-emerald-500 font-mono" />
            </div>
          </div>

          <!-- 5. VIDEO PROPS -->
          <div v-else-if="selectedBlock.type === 'video'" class="space-y-3">
            <div>
              <label class="block text-[10px] font-bold uppercase text-gray-400 mb-1">Judul Video</label>
              <input v-model="selectedBlock.props.title" type="text" class="w-full bg-[#090d0b] border border-[#1f2e26] rounded-xl px-3 py-2 text-xs text-white focus:outline-none focus:border-emerald-500" />
            </div>
            <div>
              <label class="block text-[10px] font-bold uppercase text-gray-400 mb-1">URL Video (YouTube / Zoom)</label>
              <input v-model="selectedBlock.props.videoUrl" type="text" class="w-full bg-[#090d0b] border border-[#1f2e26] rounded-xl px-3 py-2 text-xs text-emerald-400 focus:outline-none focus:border-emerald-500 font-mono" />
            </div>
            <div>
              <label class="block text-[10px] font-bold uppercase text-gray-400 mb-1">URL Thumbnail Gambar</label>
              <input v-model="selectedBlock.props.thumbnailUrl" type="text" class="w-full bg-[#090d0b] border border-[#1f2e26] rounded-xl px-3 py-2 text-xs text-white focus:outline-none focus:border-emerald-500 font-mono" />
            </div>
          </div>

          <!-- 6. DYNAMIC CONTENT / CALLOUT PROPS -->
          <div v-else-if="selectedBlock.type === 'dynamic'" class="space-y-3">
            <div>
              <label class="block text-[10px] font-bold uppercase text-gray-400 mb-1">Judul Kotak Sorotan</label>
              <input v-model="selectedBlock.props.title" type="text" class="w-full bg-[#090d0b] border border-[#1f2e26] rounded-xl px-3 py-2 text-xs text-white font-bold focus:outline-none focus:border-emerald-500" />
            </div>
            <div>
              <label class="block text-[10px] font-bold uppercase text-gray-400 mb-1">Isi Pesan Sorotan</label>
              <textarea v-model="selectedBlock.props.content" rows="4" class="w-full bg-[#090d0b] border border-[#1f2e26] rounded-xl p-3 text-xs text-gray-200 leading-relaxed focus:outline-none focus:border-emerald-500"></textarea>
            </div>
            <div>
              <label class="block text-[10px] font-bold uppercase text-gray-400 mb-1">Varian Warna Kotak</label>
              <select v-model="selectedBlock.props.variant" class="w-full bg-[#090d0b] border border-[#1f2e26] rounded-xl px-3 py-2 text-xs text-white focus:outline-none focus:border-emerald-500">
                <option value="emerald">Emerald (Riset / Pertumbuhan)</option>
                <option value="sky">Sky Blue (Informasi & Pengumuman)</option>
                <option value="amber">Amber (Peringatan & Tips)</option>
                <option value="dark">Dark Classic</option>
              </select>
            </div>
          </div>

          <!-- 7. LOGO PROPS -->
          <div v-else-if="selectedBlock.type === 'logo'" class="space-y-3">
            <div>
              <label class="block text-[10px] font-bold uppercase text-gray-400 mb-1">Nama Brand / Logo Teks</label>
              <input v-model="selectedBlock.props.text" type="text" class="w-full bg-[#090d0b] border border-[#1f2e26] rounded-xl px-3 py-2 text-xs text-white font-extrabold focus:outline-none focus:border-emerald-500" />
            </div>
            <div>
              <label class="block text-[10px] font-bold uppercase text-gray-400 mb-1">Subteks / Slogan</label>
              <input v-model="selectedBlock.props.subtext" type="text" class="w-full bg-[#090d0b] border border-[#1f2e26] rounded-xl px-3 py-2 text-xs text-gray-300 focus:outline-none focus:border-emerald-500" />
            </div>
            <div>
              <label class="block text-[10px] font-bold uppercase text-gray-400 mb-1">URL Tautan Logo</label>
              <input v-model="selectedBlock.props.url" type="text" class="w-full bg-[#090d0b] border border-[#1f2e26] rounded-xl px-3 py-2 text-xs text-emerald-400 font-mono focus:outline-none focus:border-emerald-500" />
            </div>
            <div>
              <label class="block text-[10px] font-bold uppercase text-gray-400 mb-1">Perataan</label>
              <select v-model="selectedBlock.props.align" class="w-full bg-[#090d0b] border border-[#1f2e26] rounded-xl px-3 py-2 text-xs text-white focus:outline-none focus:border-emerald-500">
                <option value="left">Kiri</option>
                <option value="center">Tengah</option>
                <option value="right">Kanan</option>
              </select>
            </div>
          </div>

          <!-- 8. PRODUCT / EMITEN PROPS -->
          <div v-else-if="selectedBlock.type === 'product'" class="space-y-3">
            <div class="grid grid-cols-2 gap-2">
              <div>
                <label class="block text-[10px] font-bold uppercase text-gray-400 mb-1">Ticker Saham</label>
                <input v-model="selectedBlock.props.ticker" type="text" class="w-full bg-[#090d0b] border border-[#1f2e26] rounded-xl px-3 py-2 text-xs text-white font-mono uppercase focus:outline-none focus:border-emerald-500" />
              </div>
              <div>
                <label class="block text-[10px] font-bold uppercase text-gray-400 mb-1">Rekomendasi</label>
                <select v-model="selectedBlock.props.recommendation" class="w-full bg-[#090d0b] border border-[#1f2e26] rounded-xl px-2 py-2 text-xs text-emerald-400 font-bold focus:outline-none focus:border-emerald-500">
                  <option value="BUY">BUY</option>
                  <option value="OVERWEIGHT">OVERWEIGHT</option>
                  <option value="HOLD">HOLD</option>
                  <option value="SELL">SELL</option>
                </select>
              </div>
            </div>
            <div class="grid grid-cols-2 gap-2">
              <div>
                <label class="block text-[10px] font-bold uppercase text-gray-400 mb-1">Nama Perusahaan</label>
                <input v-model="selectedBlock.props.companyName" type="text" class="w-full bg-[#090d0b] border border-[#1f2e26] rounded-xl px-3 py-2 text-xs text-white focus:outline-none focus:border-emerald-500" />
              </div>
              <div>
                <label class="block text-[10px] font-bold uppercase text-gray-400 mb-1">Target Harga (TP)</label>
                <input v-model="selectedBlock.props.targetPrice" type="text" class="w-full bg-[#090d0b] border border-[#1f2e26] rounded-xl px-3 py-2 text-xs text-emerald-400 font-bold focus:outline-none focus:border-emerald-500" />
              </div>
            </div>
            <div>
              <label class="block text-[10px] font-bold uppercase text-gray-400 mb-1">Ulasan Singkat / Analisis</label>
              <textarea v-model="selectedBlock.props.description" rows="3" class="w-full bg-[#090d0b] border border-[#1f2e26] rounded-xl p-2.5 text-xs text-gray-300 focus:outline-none focus:border-emerald-500"></textarea>
            </div>
          </div>

          <!-- 9. NAVIGATION PROPS -->
          <div v-else-if="selectedBlock.type === 'navigation'" class="space-y-3">
            <div class="flex items-center justify-between mb-1">
              <label class="block text-[10px] font-bold uppercase text-gray-400">Tautan Menu Navigasi</label>
              <button
                type="button"
                @click="selectedBlock.props.links.push({ label: 'Menu Baru', url: 'https://researchavenir.com' })"
                class="text-[10px] text-emerald-400 hover:underline font-bold flex items-center gap-0.5"
              >
                <Plus class="w-3 h-3" /> Tambah
              </button>
            </div>
            <div 
              v-for="(link, lIdx) in (selectedBlock.props.links || [])" 
              :key="lIdx"
              class="p-2 bg-[#090d0b] border border-[#1f2e26] rounded-xl space-y-1.5"
            >
              <div class="flex items-center gap-1.5">
                <input v-model="link.label" type="text" placeholder="Label Menu" class="w-1/3 bg-[#121815] border border-[#1f2e26] rounded-lg px-2 py-1 text-xs text-white focus:outline-none" />
                <input v-model="link.url" type="text" placeholder="https://..." class="flex-1 bg-[#121815] border border-[#1f2e26] rounded-lg px-2 py-1 text-xs text-emerald-400 font-mono focus:outline-none" />
                <button 
                  type="button" 
                  @click="selectedBlock.props.links.splice(lIdx, 1)"
                  class="p-1 text-gray-500 hover:text-rose-400 cursor-pointer"
                  title="Hapus Menu"
                >
                  <Trash2 class="w-3.5 h-3.5" />
                </button>
              </div>
            </div>
          </div>

          <!-- 10. SOCIAL PROPS -->
          <div v-else-if="selectedBlock.type === 'social'" class="space-y-3">
            <div>
              <label class="block text-[10px] font-bold uppercase text-gray-400 mb-1">Website URL</label>
              <input v-model="selectedBlock.props.website" type="text" class="w-full bg-[#090d0b] border border-[#1f2e26] rounded-xl px-3 py-2 text-xs text-emerald-400 font-mono focus:outline-none focus:border-emerald-500" />
            </div>
            <div>
              <label class="block text-[10px] font-bold uppercase text-gray-400 mb-1">LinkedIn URL</label>
              <input v-model="selectedBlock.props.linkedin" type="text" class="w-full bg-[#090d0b] border border-[#1f2e26] rounded-xl px-3 py-2 text-xs text-sky-400 font-mono focus:outline-none focus:border-emerald-500" />
            </div>
            <div>
              <label class="block text-[10px] font-bold uppercase text-gray-400 mb-1">Twitter / X URL</label>
              <input v-model="selectedBlock.props.twitter" type="text" class="w-full bg-[#090d0b] border border-[#1f2e26] rounded-xl px-3 py-2 text-xs text-gray-300 font-mono focus:outline-none focus:border-emerald-500" />
            </div>
            <div>
              <label class="block text-[10px] font-bold uppercase text-gray-400 mb-1">Telegram URL</label>
              <input v-model="selectedBlock.props.telegram" type="text" class="w-full bg-[#090d0b] border border-[#1f2e26] rounded-xl px-3 py-2 text-xs text-teal-400 font-mono focus:outline-none focus:border-emerald-500" />
            </div>
          </div>

          <!-- 11. DIVIDER PROPS -->
          <div v-else-if="selectedBlock.type === 'divider'" class="space-y-3">
            <div>
              <label class="block text-[10px] font-bold uppercase text-gray-400 mb-1">Gaya Garis Pemisah</label>
              <select v-model="selectedBlock.props.style" class="w-full bg-[#090d0b] border border-[#1f2e26] rounded-xl px-3 py-2 text-xs text-white focus:outline-none focus:border-emerald-500">
                <option value="solid">Garis Lurus (Solid)</option>
                <option value="dashed">Garis Putus-Putus (Dashed)</option>
                <option value="dotted">Titik-Titik (Dotted)</option>
              </select>
            </div>
            <div>
              <label class="block text-[10px] font-bold uppercase text-gray-400 mb-1">Warna Garis</label>
              <input v-model="selectedBlock.props.color" type="text" class="w-full bg-[#090d0b] border border-[#1f2e26] rounded-xl px-3 py-2 text-xs text-white font-mono focus:outline-none focus:border-emerald-500" />
            </div>
          </div>

          <!-- 12. SPACER PROPS -->
          <div v-else-if="selectedBlock.type === 'spacer'" class="space-y-3">
            <div>
              <label class="block text-[10px] font-bold uppercase text-gray-400 mb-1">Tinggi Ruang Kosong (Spacer)</label>
              <select v-model="selectedBlock.props.height" class="w-full bg-[#090d0b] border border-[#1f2e26] rounded-xl px-3 py-2 text-xs text-white focus:outline-none focus:border-emerald-500">
                <option value="12px">Sangat Rapat (12px)</option>
                <option value="20px">Kecil (20px)</option>
                <option value="28px">Sedang (28px)</option>
                <option value="40px">Besar (40px)</option>
                <option value="60px">Sangat Luas (60px)</option>
              </select>
            </div>
          </div>

          <!-- 13. RAW HTML PROPS -->
          <div v-else-if="selectedBlock.type === 'html'" class="space-y-3">
            <div>
              <label class="block text-[10px] font-bold uppercase text-gray-400 mb-1">Kode Raw HTML</label>
              <textarea v-model="selectedBlock.props.code" rows="8" class="w-full bg-[#090d0b] border border-[#1f2e26] rounded-xl p-3 text-xs text-emerald-400 font-mono leading-relaxed focus:outline-none focus:border-emerald-500" placeholder="<table>...</table>"></textarea>
            </div>
          </div>

          <button
            type="button"
            @click="selectedBlockId = null"
            class="w-full py-2 bg-emerald-600 hover:bg-emerald-500 text-white font-bold rounded-xl text-xs transition cursor-pointer shadow-sm mt-4 flex items-center justify-center gap-1.5"
          >
            <Check class="w-3.5 h-3.5" />
            <span>Selesai Mengedit Blok</span>
          </button>
        </div>

        <!-- View H: Header Email Settings Inspector -->
        <div v-else-if="selectedBlockId === 'HEADER_SECTION'" class="space-y-4">
          <div class="flex items-center justify-between pb-3 border-b border-[#1f2e26]">
            <div class="flex items-center gap-2">
              <PanelTop class="w-4 h-4 text-emerald-400" />
              <div>
                <h4 class="text-xs font-bold text-white uppercase tracking-wider">
                  Pengaturan Header Email
                </h4>
                <p class="text-[10px] text-gray-400">Bagian kop surat di paling atas email</p>
              </div>
            </div>
            <button
              type="button"
              @click="selectedBlockId = null"
              class="p-1 text-gray-400 hover:text-white rounded-lg hover:bg-[#16221c] transition cursor-pointer"
              title="Tutup Inspector"
            >
              <X class="w-4 h-4" />
            </button>
          </div>

          <!-- Toggle Show Header -->
          <div class="p-3 rounded-xl bg-[#121815] border border-[#1f2e26] flex items-center justify-between">
            <div>
              <span class="text-xs font-semibold text-gray-200">Tampilkan Header</span>
              <p class="text-[10px] text-gray-400">Aktifkan kop email pada siaran ini</p>
            </div>
            <button
              type="button"
              @click="headerConfig.showHeader = !headerConfig.showHeader"
              :class="[
                'w-10 h-6 rounded-full transition relative cursor-pointer',
                headerConfig.showHeader ? 'bg-emerald-500' : 'bg-gray-700'
              ]"
            >
              <span :class="['w-4 h-4 rounded-full bg-white absolute top-1 transition', headerConfig.showHeader ? 'right-1' : 'left-1']"></span>
            </button>
          </div>

          <div v-if="headerConfig.showHeader" class="space-y-3.5">
            <!-- Logo Type Selector: Text vs Image -->
            <div>
              <label class="block text-[10px] font-bold uppercase text-gray-400 mb-1.5">Tipe Logo / Identitas</label>
              <div class="grid grid-cols-2 gap-2">
                <button
                  type="button"
                  @click="headerConfig.logoType = 'text'"
                  :class="[
                    'py-2 px-3 rounded-xl border text-xs font-bold transition flex items-center justify-center gap-1.5 cursor-pointer',
                    headerConfig.logoType === 'text' 
                      ? 'bg-emerald-500/20 text-emerald-300 border-emerald-500/40 ring-1 ring-emerald-500/20' 
                      : 'bg-[#090d0b] text-gray-400 border-[#1f2e26] hover:text-white'
                  ]"
                >
                  <Heading class="w-3.5 h-3.5" />
                  <span>Teks Brand</span>
                </button>
                <button
                  type="button"
                  @click="headerConfig.logoType = 'image'"
                  :class="[
                    'py-2 px-3 rounded-xl border text-xs font-bold transition flex items-center justify-center gap-1.5 cursor-pointer',
                    headerConfig.logoType === 'image' 
                      ? 'bg-emerald-500/20 text-emerald-300 border-emerald-500/40 ring-1 ring-emerald-500/20' 
                      : 'bg-[#090d0b] text-gray-400 border-[#1f2e26] hover:text-white'
                  ]"
                >
                  <ImageIcon class="w-3.5 h-3.5" />
                  <span>Logo Gambar</span>
                </button>
              </div>
            </div>

            <!-- If Text Brand -->
            <div v-if="headerConfig.logoType === 'text'" class="grid grid-cols-2 gap-2">
              <div>
                <label class="block text-[10px] font-bold uppercase text-gray-400 mb-1">Nama Utama</label>
                <input 
                  v-model="headerConfig.brandName" 
                  type="text" 
                  placeholder="AVENIR"
                  class="w-full bg-[#090d0b] border border-[#1f2e26] rounded-xl px-3 py-2 text-xs text-white focus:outline-none focus:border-emerald-500 font-bold"
                />
              </div>
              <div>
                <label class="block text-[10px] font-bold uppercase text-gray-400 mb-1">Aksen / Sub-Brand</label>
                <input 
                  v-model="headerConfig.brandSuffix" 
                  type="text" 
                  placeholder="RESEARCH"
                  class="w-full bg-[#090d0b] border border-[#1f2e26] rounded-xl px-3 py-2 text-xs text-emerald-400 focus:outline-none focus:border-emerald-500 font-bold"
                />
              </div>
            </div>

            <!-- If Image Logo -->
            <div v-else class="space-y-1">
              <label class="block text-[10px] font-bold uppercase text-gray-400 mb-1">URL Gambar Logo (HTTPS)</label>
              <input 
                v-model="headerConfig.logoImageUrl" 
                type="text" 
                placeholder="https://example.com/logo.png"
                class="w-full bg-[#090d0b] border border-[#1f2e26] rounded-xl px-3 py-2 text-xs text-white focus:outline-none focus:border-emerald-500 font-mono"
              />
              <p class="text-[10px] text-gray-500">Gunakan URL gambar PNG transparan (tinggi disarankan ~28px).</p>
            </div>

            <!-- Right Link -->
            <div class="space-y-2 pt-2 border-t border-[#1f2e26]">
              <div>
                <label class="block text-[10px] font-bold uppercase text-gray-400 mb-1">Teks Tautan Kanan</label>
                <input 
                  v-model="headerConfig.rightLinkText" 
                  type="text" 
                  placeholder="researchavenir.com →"
                  class="w-full bg-[#090d0b] border border-[#1f2e26] rounded-xl px-3 py-2 text-xs text-white focus:outline-none focus:border-emerald-500"
                />
              </div>
              <div>
                <label class="block text-[10px] font-bold uppercase text-gray-400 mb-1">URL Tautan Kanan</label>
                <input 
                  v-model="headerConfig.rightLinkUrl" 
                  type="text" 
                  placeholder="https://researchavenir.com"
                  class="w-full bg-[#090d0b] border border-[#1f2e26] rounded-xl px-3 py-2 text-xs text-white focus:outline-none focus:border-emerald-500 font-mono"
                />
              </div>
            </div>

            <div class="pt-2">
              <button
                type="button"
                @click="resetHeader"
                class="w-full py-2 px-3 rounded-xl bg-[#090d0b] hover:bg-[#16221c] text-gray-400 hover:text-white border border-[#1f2e26] text-[11px] font-semibold flex items-center justify-center gap-1.5 transition cursor-pointer"
              >
                <RotateCcw class="w-3.5 h-3.5" />
                <span>Kembalikan Header Default</span>
              </button>
            </div>
          </div>

          <button
            type="button"
            @click="selectedBlockId = null"
            class="w-full py-2 bg-emerald-600 hover:bg-emerald-500 text-white font-bold rounded-xl text-xs transition cursor-pointer shadow-sm mt-3 flex items-center justify-center gap-1.5"
          >
            <Check class="w-3.5 h-3.5" />
            <span>Selesai Mengedit Header</span>
          </button>
        </div>

        <!-- View F: Footer Email Settings Inspector -->
        <div v-else-if="selectedBlockId === 'FOOTER_SECTION'" class="space-y-4">
          <div class="flex items-center justify-between pb-3 border-b border-[#1f2e26]">
            <div class="flex items-center gap-2">
              <PanelBottom class="w-4 h-4 text-emerald-400" />
              <div>
                <h4 class="text-xs font-bold text-white uppercase tracking-wider">
                  Pengaturan Footer Email
                </h4>
                <p class="text-[10px] text-gray-400">Informasi legal, domisili, dan unsubscribe</p>
              </div>
            </div>
            <button
              type="button"
              @click="selectedBlockId = null"
              class="p-1 text-gray-400 hover:text-white rounded-lg hover:bg-[#16221c] transition cursor-pointer"
              title="Tutup Inspector"
            >
              <X class="w-4 h-4" />
            </button>
          </div>

          <!-- Toggle Show Footer -->
          <div class="p-3 rounded-xl bg-[#121815] border border-[#1f2e26] flex items-center justify-between">
            <div>
              <span class="text-xs font-semibold text-gray-200">Tampilkan Footer</span>
              <p class="text-[10px] text-gray-400">Aktifkan bagian kaki email pada siaran ini</p>
            </div>
            <button
              type="button"
              @click="footerConfig.showFooter = !footerConfig.showFooter"
              :class="[
                'w-10 h-6 rounded-full transition relative cursor-pointer',
                footerConfig.showFooter ? 'bg-emerald-500' : 'bg-gray-700'
              ]"
            >
              <span :class="['w-4 h-4 rounded-full bg-white absolute top-1 transition', footerConfig.showFooter ? 'right-1' : 'left-1']"></span>
            </button>
          </div>

          <div v-if="footerConfig.showFooter" class="space-y-3.5">
            <div>
              <label class="block text-[10px] font-bold uppercase text-gray-400 mb-1">Nama Perusahaan / Entitas</label>
              <input 
                v-model="footerConfig.companyName" 
                type="text" 
                placeholder="PT Avenir Fortuna Corporindo"
                class="w-full bg-[#090d0b] border border-[#1f2e26] rounded-xl px-3 py-2 text-xs text-white focus:outline-none focus:border-emerald-500 font-semibold"
              />
            </div>

            <div>
              <label class="block text-[10px] font-bold uppercase text-gray-400 mb-1">Lokasi</label>
              <input 
                v-model="footerConfig.address" 
                type="text" 
                placeholder="Jakarta, Indonesia"
                class="w-full bg-[#090d0b] border border-[#1f2e26] rounded-xl px-3 py-2 text-xs text-white focus:outline-none focus:border-emerald-500"
              />
            </div>

            <div class="space-y-2 pt-2 border-t border-[#1f2e26]">
              <div>
                <label class="block text-[10px] font-bold uppercase text-gray-400 mb-1">Teks Unsubscribe & Preferensi</label>
                <input 
                  v-model="footerConfig.unsubscribeText" 
                  type="text" 
                  placeholder="Email ini dikirim ke {{email}} • Kelola Preferensi / Unsubscribe"
                  class="w-full bg-[#090d0b] border border-[#1f2e26] rounded-xl px-3 py-2 text-xs text-white focus:outline-none focus:border-emerald-500"
                />
              </div>

              <div>
                <label class="block text-[10px] font-bold uppercase text-gray-400 mb-1">URL Halaman Profil / Unsubscribe</label>
                <input 
                  v-model="footerConfig.unsubscribeUrl" 
                  type="text" 
                  placeholder="https://researchavenir.com/profile"
                  class="w-full bg-[#090d0b] border border-[#1f2e26] rounded-xl px-3 py-2 text-xs text-white focus:outline-none focus:border-emerald-500 font-mono"
                />
              </div>
            </div>

            <div class="pt-2">
              <button
                type="button"
                @click="resetFooter"
                class="w-full py-2 px-3 rounded-xl bg-[#090d0b] hover:bg-[#16221c] text-gray-400 hover:text-white border border-[#1f2e26] text-[11px] font-semibold flex items-center justify-center gap-1.5 transition cursor-pointer"
              >
                <RotateCcw class="w-3.5 h-3.5" />
                <span>Kembalikan Footer Default</span>
              </button>
            </div>
          </div>

          <button
            type="button"
            @click="selectedBlockId = null"
            class="w-full py-2 bg-emerald-600 hover:bg-emerald-500 text-white font-bold rounded-xl text-xs transition cursor-pointer shadow-sm mt-3 flex items-center justify-center gap-1.5"
          >
            <Check class="w-3.5 h-3.5" />
            <span>Selesai Mengedit Footer</span>
          </button>
        </div>

        <!-- View B: Style Tab (Global Color & Design Theme) -->
        <div v-else-if="sidebarTab === 'style'" class="space-y-4">
          <div class="pb-3 border-b border-[#1f2e26]">
            <h4 class="text-xs font-bold text-white uppercase tracking-wider flex items-center gap-1.5">
              <Palette class="w-4 h-4 text-emerald-400" />
              <span>Tema Desain Global Email</span>
            </h4>
            <p class="text-[10px] text-gray-400 mt-1">Pilih tema warna dan nuansa tampilan email yang akan dirender:</p>
          </div>

          <div class="space-y-2.5">
            <!-- 1. Dark Modern -->
            <div 
              @click="setTheme('dark')"
              :class="[
                'p-3.5 rounded-xl border text-left cursor-pointer transition flex flex-col justify-between group',
                activeTheme === 'dark' 
                  ? 'bg-emerald-500/10 border-emerald-500/50 ring-1 ring-emerald-500/30' 
                  : 'bg-[#121815] border-[#1f2e26] hover:border-emerald-500/40 hover:bg-[#16241e]'
              ]"
            >
              <div class="flex items-center justify-between mb-1.5">
                <span class="text-[10px] font-bold px-1.5 py-0.5 rounded bg-emerald-500/20 text-emerald-400 border border-emerald-500/30 font-mono">
                  DARK EDITORIAL
                </span>
                <span v-if="activeTheme === 'dark'" class="text-[10px] text-emerald-400 font-bold flex items-center gap-1">
                  <Check class="w-3.5 h-3.5" /> Aktif
                </span>
              </div>
              <h5 class="text-xs font-bold text-white">Dark Obsidian & Emerald</h5>
              <p class="text-[10px] text-gray-400 mt-0.5">Latar belakang gelap (#0b0f0d) dengan kontras teks putih dan aksen emerald modern.</p>
            </div>

            <!-- 2. Clean Light -->
            <div 
              @click="setTheme('light')"
              :class="[
                'p-3.5 rounded-xl border text-left cursor-pointer transition flex flex-col justify-between group',
                activeTheme === 'light' 
                  ? 'bg-sky-500/10 border-sky-500/50 ring-1 ring-sky-500/30' 
                  : 'bg-[#121815] border-[#1f2e26] hover:border-sky-500/40 hover:bg-[#16241e]'
              ]"
            >
              <div class="flex items-center justify-between mb-1.5">
                <span class="text-[10px] font-bold px-1.5 py-0.5 rounded bg-sky-500/20 text-sky-400 border border-sky-500/30 font-mono">
                  TERANG / CLEAN LIGHT
                </span>
                <span v-if="activeTheme === 'light'" class="text-[10px] text-sky-400 font-bold flex items-center gap-1">
                  <Check class="w-3.5 h-3.5" /> Aktif
                </span>
              </div>
              <h5 class="text-xs font-bold text-white">Putih Bersih & Slate</h5>
              <p class="text-[10px] text-gray-400 mt-0.5">Latar belakang putih bersih (#ffffff) dengan tipografi slate gelap untuk keterbacaan maksimal.</p>
            </div>

            <!-- 3. Formal Korporat -->
            <div 
              @click="setTheme('formal')"
              :class="[
                'p-3.5 rounded-xl border text-left cursor-pointer transition flex flex-col justify-between group',
                activeTheme === 'formal' 
                  ? 'bg-slate-500/10 border-slate-500/50 ring-1 ring-slate-500/30' 
                  : 'bg-[#121815] border-[#1f2e26] hover:border-slate-500/40 hover:bg-[#16241e]'
              ]"
            >
              <div class="flex items-center justify-between mb-1.5">
                <span class="text-[10px] font-bold px-1.5 py-0.5 rounded bg-slate-500/20 text-slate-300 border border-slate-500/30 font-mono">
                  FORMAL KORPORAT
                </span>
                <span v-if="activeTheme === 'formal'" class="text-[10px] text-slate-300 font-bold flex items-center gap-1">
                  <Check class="w-3.5 h-3.5" /> Aktif
                </span>
              </div>
              <h5 class="text-xs font-bold text-white">Struktur Resmi Institusi</h5>
              <p class="text-[10px] text-gray-400 mt-0.5">Format memo resmi eksekutif dengan struktur klasik dan tata kelola profesional.</p>
            </div>

            <!-- Header & Footer Shortcuts in Style Tab -->
            <div class="pt-3 border-t border-[#1f2e26] space-y-2">
              <span class="text-[10px] font-bold uppercase tracking-wider text-emerald-400 flex items-center gap-1.5">
                <PanelTop class="w-3.5 h-3.5" />
                <span>Kustomisasi Kop & Kaki Email</span>
              </span>
              <div class="grid grid-cols-2 gap-2">
                <button
                  type="button"
                  @click="selectHeader"
                  class="py-2 px-2.5 rounded-xl bg-[#090d0b] hover:bg-[#16221c] border border-[#1f2e26] hover:border-emerald-500/40 text-gray-300 hover:text-white text-xs font-semibold flex items-center justify-center gap-1.5 transition cursor-pointer"
                >
                  <PanelTop class="w-3.5 h-3.5 text-emerald-400" />
                  <span>Edit Header</span>
                </button>
                <button
                  type="button"
                  @click="selectFooter"
                  class="py-2 px-2.5 rounded-xl bg-[#090d0b] hover:bg-[#16221c] border border-[#1f2e26] hover:border-emerald-500/40 text-gray-300 hover:text-white text-xs font-semibold flex items-center justify-center gap-1.5 transition cursor-pointer"
                >
                  <PanelBottom class="w-3.5 h-3.5 text-emerald-400" />
                  <span>Edit Footer</span>
                </button>
              </div>
            </div>
          </div>
        </div>

        <!-- View C: Brevo Blocks Grid Panel -->
        <div v-else class="space-y-4">
          <!-- Standard Email Frame: Header & Footer Shortcut Bar -->
          <div class="p-3 rounded-xl bg-[#121815] border border-[#1f2e26] space-y-2 select-none">
            <div class="flex items-center justify-between text-[10px] font-bold uppercase tracking-wider text-emerald-400">
              <span class="flex items-center gap-1.5">
                <LayoutGrid class="w-3.5 h-3.5" />
                Elemen Kop & Kaki
              </span>
              <span class="text-gray-500 font-normal">Header & Footer</span>
            </div>
            <div class="grid grid-cols-2 gap-2">
              <button
                type="button"
                @click="selectHeader"
                :class="[
                  'py-1.5 px-2.5 rounded-lg border text-xs font-semibold flex items-center justify-center gap-1.5 transition cursor-pointer',
                  selectedBlockId === 'HEADER_SECTION'
                    ? 'bg-emerald-500/20 text-emerald-300 border-emerald-500/50'
                    : 'bg-[#090d0b] text-gray-300 border-[#1f2e26] hover:border-emerald-500/40 hover:text-white'
                ]"
              >
                <PanelTop class="w-3.5 h-3.5 text-emerald-400" />
                <span>Edit Header</span>
              </button>
              <button
                type="button"
                @click="selectFooter"
                :class="[
                  'py-1.5 px-2.5 rounded-lg border text-xs font-semibold flex items-center justify-center gap-1.5 transition cursor-pointer',
                  selectedBlockId === 'FOOTER_SECTION'
                    ? 'bg-emerald-500/20 text-emerald-300 border-emerald-500/50'
                    : 'bg-[#090d0b] text-gray-300 border-[#1f2e26] hover:border-emerald-500/40 hover:text-white'
                ]"
              >
                <PanelBottom class="w-3.5 h-3.5 text-emerald-400" />
                <span>Edit Footer</span>
              </button>
            </div>
          </div>

          <!-- Secondary Tabs: Blocks | Sections -->
          <div class="flex items-center gap-4 border-b border-[#1f2e26] pb-2 text-xs font-semibold select-none">
            <button
              type="button"
              @click="contentSubTab = 'blocks'"
              :class="[
                'pb-1.5 border-b-2 transition cursor-pointer',
                contentSubTab === 'blocks' ? 'border-emerald-400 text-emerald-400 font-bold' : 'border-transparent text-gray-400 hover:text-white'
              ]"
            >
              Blocks
            </button>
            <button
              type="button"
              @click="contentSubTab = 'sections'"
              :class="[
                'pb-1.5 border-b-2 transition cursor-pointer',
                contentSubTab === 'sections' ? 'border-emerald-400 text-emerald-400 font-bold' : 'border-transparent text-gray-400 hover:text-white'
              ]"
            >
              Sections
            </button>
          </div>

          <!-- TAB 1: Brevo 3-Column Blocks Grid -->
          <div v-if="contentSubTab === 'blocks'" class="grid grid-cols-3 gap-2">
            <div
              v-for="bType in BLOCK_TYPES"
              :key="bType.type"
              draggable="true"
              @dragstart="onPaletteDragStart($event, bType.type)"
              @dragend="onPaletteDragEnd"
              @click="addBlock(bType.type)"
              class="h-20 p-2 rounded-xl bg-[#121815] border border-[#1f2e26] hover:border-emerald-500/60 hover:bg-[#16241e] transition flex flex-col items-center justify-between text-center cursor-grab active:cursor-grabbing group select-none shadow-sm"
              :title="bType.description"
            >
              <!-- 6 Dots Grab Handle Indicator -->
              <span class="text-[10px] text-gray-600 group-hover:text-emerald-400 font-mono tracking-widest leading-none">
                :::
              </span>

              <!-- Icon -->
              <component
                :is="iconMap[bType.type] || AlignLeft"
                class="w-5 h-5 text-emerald-400 group-hover:scale-110 transition"
              />

              <!-- Label -->
              <span class="text-[10px] font-semibold text-gray-300 group-hover:text-white truncate w-full">
                {{ bType.label }}
              </span>
            </div>
          </div>

          <!-- TAB 2: Ready-to-use Section Packs -->
          <div v-else-if="contentSubTab === 'sections'" class="space-y-2">
            <p class="text-[10px] text-gray-400 leading-snug">
              Sisipkan paket bagian siap pakai ke bagian bawah email:
            </p>

            <div 
              @click="() => { addBlock('title'); addBlock('text'); }"
              class="p-2.5 rounded-xl bg-[#121815] border border-[#1f2e26] hover:border-emerald-500/50 cursor-pointer text-left group transition"
            >
              <h6 class="text-xs font-bold text-white group-hover:text-emerald-400">+ Section Judul & Paragraf</h6>
              <p class="text-[10px] text-gray-400 mt-0.5">Heading dengan paragraf penjelasan.</p>
            </div>

            <div 
              @click="() => { addBlock('product'); addBlock('dynamic'); }"
              class="p-2.5 rounded-xl bg-[#121815] border border-[#1f2e26] hover:border-emerald-500/50 cursor-pointer text-left group transition"
            >
              <h6 class="text-xs font-bold text-white group-hover:text-emerald-400">+ Section Riset Emiten</h6>
              <p class="text-[10px] text-gray-400 mt-0.5">Kartu harga saham + kotak catatan analis.</p>
            </div>

            <div 
              @click="() => { addBlock('button'); addBlock('social'); }"
              class="p-2.5 rounded-xl bg-[#121815] border border-[#1f2e26] hover:border-emerald-500/50 cursor-pointer text-left group transition"
            >
              <h6 class="text-xs font-bold text-white group-hover:text-emerald-400">+ Section CTA & Social Footer</h6>
              <p class="text-[10px] text-gray-400 mt-0.5">Tombol aksi Call to Action + link medsos.</p>
            </div>
          </div>
        </div>

      </div>

      <!-- RIGHT COLUMN: Dotted Grid Canvas & Centered Email Sheet -->
      <div 
        class="md:col-span-7 bg-[#060a08] p-4 sm:p-8 flex justify-center items-start overflow-y-auto max-h-[750px] custom-scrollbar"
        style="background-image: radial-gradient(#1f2e26 1.5px, transparent 1.5px); background-size: 16px 16px;"
        @dragover.prevent="onCanvasRootDragOver"
        @dragenter.prevent
        @dragleave="onCanvasRootDragLeave"
        @drop="onCanvasRootDrop"
      >
        <!-- Email Paper Container -->
        <div 
          :class="[
            'transition-all duration-300 rounded-2xl shadow-2xl p-6 sm:p-8 space-y-4 min-h-[500px] flex flex-col',
            activeTheme === 'light'
              ? 'bg-white border border-gray-200 text-slate-800'
              : (activeTheme === 'formal'
                ? 'bg-[#f8fafc] border border-slate-300 text-slate-900'
                : 'bg-[#121815] border border-[#1f2e26] text-gray-200'),
            previewDevice === 'mobile' ? 'w-[360px]' : 'w-full max-w-[580px]'
          ]"
        >
          <!-- EDITABLE HEADER (Click to Edit) -->
          <div 
            @click="selectHeader"
            :class="[
              'relative pb-4 border-b cursor-pointer transition select-none group/hdr rounded-xl p-2.5 -m-2.5',
              selectedBlockId === 'HEADER_SECTION' 
                ? 'border-emerald-500 ring-2 ring-emerald-500/40 bg-emerald-500/10' 
                : 'hover:border-emerald-500/40 hover:bg-emerald-500/5',
              activeTheme === 'light' ? 'border-gray-200' : (activeTheme === 'formal' ? 'border-slate-300' : 'border-[#1f2e26]')
            ]"
          >
            <!-- Hover/Active Badge Indicator -->
            <div 
              :class="[
                'absolute -top-3.5 right-2 transition text-[10px] font-bold px-2 py-0.5 rounded-full border flex items-center gap-1 shadow-sm z-10',
                selectedBlockId === 'HEADER_SECTION'
                  ? 'bg-emerald-500 text-black border-emerald-400 ring-2 ring-emerald-400/30 opacity-100 font-bold'
                  : 'opacity-0 group-hover/hdr:opacity-100 text-emerald-400 bg-[#090d0b] border-emerald-500/40'
              ]"
            >
              <Edit2 class="w-2.5 h-2.5" />
              <span>Header Email (Klik untuk Edit)</span>
            </div>

            <!-- Header Content if enabled -->
            <div v-if="headerConfig.showHeader" class="flex items-center justify-between">
              <!-- Logo Brand Text or Image -->
              <div class="flex items-center">
                <template v-if="headerConfig.logoType === 'image' && headerConfig.logoImageUrl">
                  <img :src="headerConfig.logoImageUrl" :alt="headerConfig.brandName" class="h-7 max-h-7 object-contain" />
                </template>
                <template v-else>
                  <span 
                    :class="[
                      'text-sm font-extrabold tracking-wider uppercase',
                      activeTheme === 'light' || activeTheme === 'formal' ? 'text-emerald-700' : 'text-emerald-400'
                    ]"
                  >
                    {{ headerConfig.brandName || 'AVENIR' }} 
                    <span :class="activeTheme === 'light' || activeTheme === 'formal' ? 'text-slate-900' : 'text-white'">
                      {{ headerConfig.brandSuffix || 'RESEARCH' }}
                    </span>
                  </span>
                </template>
              </div>

              <!-- Right Link -->
              <span 
                v-if="headerConfig.rightLinkText"
                :class="[
                  'text-[11px] font-medium hover:underline',
                  activeTheme === 'light' || activeTheme === 'formal' ? 'text-slate-500' : 'text-gray-400'
                ]"
              >
                {{ headerConfig.rightLinkText }}
              </span>
            </div>

            <!-- Placeholder if header disabled -->
            <div v-else class="text-center py-2 text-xs text-gray-500 border border-dashed border-[#1f2e26] rounded-lg">
              Header Dinonaktifkan &bull; Klik untuk mengaktifkan kembali
            </div>
          </div>

          <!-- Dynamic Canvas Blocks List (Editable body content) -->
          <div class="space-y-3 flex-1">
            <div 
              v-for="(block, index) in blocks"
              :key="block.id"
              @dragover="onCanvasBlockDragOver($event, index)"
              @drop="onCanvasBlockDrop($event, index)"
              @click="selectBlock(block.id)"
              :class="[
                'relative group rounded-xl p-3 transition border cursor-pointer select-text',
                selectedBlockId === block.id 
                  ? 'border-emerald-500 ring-2 ring-emerald-500/20 bg-[#16221c]/40' 
                  : 'border-transparent hover:border-emerald-500/40 hover:bg-[#16221c]/20',
                dragOverIndex === index && dragOverPosition === 'before' ? 'border-t-4 border-t-emerald-400' : '',
                dragOverIndex === index && dragOverPosition === 'after' ? 'border-b-4 border-b-emerald-400' : ''
              ]"
            >
              <!-- Floating Hover / Selected Actions Toolbar -->
              <div 
                class="absolute -top-3.5 right-2 opacity-0 group-hover:opacity-100 transition flex items-center gap-1 bg-[#090d0b] border border-[#1f2e26] px-1.5 py-0.5 rounded-lg shadow-lg z-20"
                :class="{ '!opacity-100': selectedBlockId === block.id }"
              >
                <div
                  draggable="true"
                  @dragstart.stop="onCanvasBlockDragStart($event, index)"
                  @dragend="onCanvasBlockDragEnd"
                  class="cursor-grab active:cursor-grabbing p-1 text-gray-400 hover:text-emerald-400"
                  title="Tarik untuk memindahkan urutan"
                >
                  <GripVertical class="w-3.5 h-3.5" />
                </div>
                <button 
                  type="button" 
                  @click.stop="selectBlock(block.id)" 
                  class="p-1 text-emerald-400 hover:text-emerald-300 font-bold flex items-center gap-1 text-[10px]"
                  title="Edit Komponen Ini"
                >
                  <Pencil class="w-3 h-3" />
                  <span class="hidden sm:inline">Edit</span>
                </button>
                <button type="button" @click="moveBlock(index, -1, $event)" :disabled="index === 0" class="p-1 text-gray-400 hover:text-white disabled:opacity-30" title="Geser ke Atas">
                  <ChevronUp class="w-3 h-3" />
                </button>
                <button type="button" @click="moveBlock(index, 1, $event)" :disabled="index === blocks.length - 1" class="p-1 text-gray-400 hover:text-white disabled:opacity-30" title="Geser ke Bawah">
                  <ChevronDown class="w-3 h-3" />
                </button>
                <button type="button" @click="duplicateBlock(index, $event)" class="p-1 text-gray-400 hover:text-sky-400" title="Duplikasi Blok">
                  <Copy class="w-3 h-3" />
                </button>
                <button type="button" @click="removeBlock(index, $event)" class="p-1 text-gray-400 hover:text-rose-400" title="Hapus Blok">
                  <Trash2 class="w-3 h-3" />
                </button>
              </div>

              <!-- Block Visual Representation On Canvas -->
              <!-- NAVIGATION -->
              <div 
                v-if="block.type === 'navigation'" 
                :class="[
                  'py-2 border-b flex items-center justify-center flex-wrap gap-4 text-xs font-semibold',
                  (activeTheme === 'light' || activeTheme === 'formal') ? 'border-slate-200 text-slate-700' : 'border-[#1f2e26] text-gray-300'
                ]"
              >
                <span 
                  v-for="(link, lKey) in (block.props.links || [])" 
                  :key="lKey" 
                  :class="[
                    'transition',
                    (activeTheme === 'light' || activeTheme === 'formal') ? 'text-slate-700 hover:text-emerald-700' : 'text-gray-300 hover:text-emerald-400'
                  ]"
                >
                  {{ link.label }}
                </span>
              </div>

              <!-- TITLE -->
              <div v-else-if="block.type === 'title'" :class="['my-1', block.props.align === 'center' ? 'text-center' : (block.props.align === 'right' ? 'text-right' : 'text-left')]">
                <span v-if="block.props.badge" class="inline-block text-[10px] font-bold px-2 py-0.5 rounded bg-emerald-500/10 text-emerald-600 dark:text-emerald-400 border border-emerald-500/20 mb-1.5 uppercase font-mono">
                  {{ block.props.badge }}
                </span>
                <h2 
                  :style="{ 
                    fontSize: block.props.size || '24px', 
                    color: (activeTheme === 'light' || activeTheme === 'formal') 
                      ? (block.props.color === '#ffffff' || !block.props.color ? '#0f172a' : block.props.color) 
                      : (block.props.color || '#ffffff') 
                  }" 
                  class="font-bold leading-tight"
                >
                  {{ block.props.text || 'Some title here' }}
                </h2>
              </div>

              <!-- TEXT -->
              <div 
                v-else-if="block.type === 'text'" 
                :class="[
                  'text-xs leading-relaxed whitespace-pre-line my-1',
                  (activeTheme === 'light' || activeTheme === 'formal') ? 'text-slate-800 font-normal' : 'text-gray-300'
                ]"
              >
                {{ block.props.content || 'Tulis paragraf teks di sini...' }}
              </div>

              <!-- BUTTON -->
              <div v-else-if="block.type === 'button'" :class="['my-3', block.props.align === 'center' ? 'text-center' : (block.props.align === 'right' ? 'text-right' : 'text-left')]">
                <div 
                  :style="{ backgroundColor: block.props.backgroundColor || '#0284c7', color: block.props.textColor || '#ffffff', borderRadius: block.props.borderRadius || '4px' }"
                  class="inline-block px-6 py-2.5 text-xs font-semibold shadow-md cursor-pointer hover:opacity-95"
                  :class="{ 'w-full block text-center': block.props.fullWidth }"
                >
                  {{ block.props.label || 'Call to action' }}
                </div>
              </div>

              <!-- IMAGE -->
              <div
                v-else-if="block.type === 'image'"
                class="my-2 text-center rounded-lg transition"
                @dragover.prevent
                @drop="onImageDrop($event, block)"
              >
                <template v-if="block.props.url">
                  <img :src="block.props.url" :alt="block.props.alt" :class="['rounded-lg max-w-full h-auto mx-auto border', (activeTheme === 'light' || activeTheme === 'formal') ? 'border-slate-200 shadow-sm' : 'border-[#1f2e26]']" />
                  <label
                    @click.stop
                    :class="[
                      'mt-2 inline-flex items-center gap-1.5 rounded-lg border px-2.5 py-1 text-[10px] font-bold transition',
                      isUploadingImage ? 'pointer-events-none opacity-60' : 'cursor-pointer',
                      (activeTheme === 'light' || activeTheme === 'formal')
                        ? 'border-slate-300 bg-white text-slate-600 hover:border-emerald-500 hover:text-emerald-700'
                        : 'border-[#1f2e26] bg-[#090d0b] text-gray-400 hover:border-emerald-500/50 hover:text-emerald-400'
                    ]"
                  >
                    <ImageIcon class="w-3.5 h-3.5" />
                    <span>{{ isUploadingImage ? 'Mengunggah…' : 'Ganti gambar' }}</span>
                    <input
                      type="file"
                      accept="image/jpeg,image/png,image/webp,image/gif"
                      class="hidden"
                      @change="onImageFileInput($event, block)"
                    />
                  </label>
                </template>
                <label
                  v-else
                  :class="['flex flex-col items-center justify-center gap-1.5 py-8 px-4 border-2 border-dashed rounded-lg cursor-pointer transition', isUploadingImage ? 'opacity-60 pointer-events-none' : '', (activeTheme === 'light' || activeTheme === 'formal') ? 'border-slate-300 hover:border-emerald-500 bg-slate-50' : 'border-[#1f2e26] hover:border-emerald-500/50 bg-[#090d0b]']"
                >
                  <ImageIcon class="w-6 h-6 text-emerald-500" />
                  <span :class="['text-[11px] font-semibold', (activeTheme === 'light' || activeTheme === 'formal') ? 'text-slate-600' : 'text-gray-400']">
                    {{ isUploadingImage ? 'Mengunggah gambar…' : 'Tarik & lepas gambar di sini, atau klik untuk memilih' }}
                  </span>
                  <input type="file" accept="image/jpeg,image/png,image/webp,image/gif" class="hidden" @change="onImageFileInput($event, block)" />
                </label>
                <p v-if="block.props.caption" :class="['text-[11px] mt-1', (activeTheme === 'light' || activeTheme === 'formal') ? 'text-slate-500' : 'text-gray-500']">{{ block.props.caption }}</p>
                <p v-if="block.props.url" :class="['text-[10px] mt-1', (activeTheme === 'light' || activeTheme === 'formal') ? 'text-slate-400' : 'text-gray-600']">
                  Tersimpan sebagai {{ block.props.mime || 'gambar' }} dan dikirim melalui URL publik
                </p>
              </div>

              <!-- VIDEO -->
              <div v-else-if="block.type === 'video'" :class="['my-2 relative rounded-lg overflow-hidden border group/vid', (activeTheme === 'light' || activeTheme === 'formal') ? 'border-slate-200 shadow-sm' : 'border-[#1f2e26]']">
                <img :src="block.props.thumbnailUrl" class="w-full h-36 object-cover" />
                <div class="absolute inset-0 bg-black/50 flex items-center justify-center">
                  <PlayCircle class="w-12 h-12 text-emerald-400 group-hover/vid:scale-110 transition" />
                </div>
                <div v-if="block.props.title" class="absolute bottom-2 left-2 right-2 bg-black/80 backdrop-blur-sm px-2.5 py-1.5 rounded text-xs text-white font-medium truncate">
                  {{ block.props.title }}
                </div>
              </div>

              <!-- DYNAMIC / CALLOUT -->
              <div 
                v-else-if="block.type === 'dynamic'" 
                :class="['my-2 p-3.5 rounded-lg border-l-4 border', getDynamicCalloutClass(block)]"
              >
                <h5 :class="['text-xs font-bold mb-1', (activeTheme === 'light' || activeTheme === 'formal') ? 'text-slate-900' : 'text-white']">{{ block.props.title }}</h5>
                <p class="text-xs">{{ block.props.content }}</p>
              </div>

              <!-- PRODUCT / EMITEN -->
              <div 
                v-else-if="block.type === 'product'" 
                :class="[
                  'my-2 p-3.5 rounded-xl border',
                  (activeTheme === 'light' || activeTheme === 'formal') 
                    ? 'bg-slate-50 border-slate-200 text-slate-800' 
                    : 'bg-[#0c120f] border-[#1f2e26] text-gray-200'
                ]"
              >
                <div class="flex items-center justify-between mb-1.5">
                  <div class="flex items-center gap-1.5">
                    <span :class="['text-xs font-bold px-1.5 py-0.5 rounded font-mono', (activeTheme === 'light' || activeTheme === 'formal') ? 'bg-emerald-100 text-emerald-800' : 'bg-emerald-500/20 text-emerald-400']">{{ block.props.ticker }}</span>
                    <span :class="['text-xs font-semibold', (activeTheme === 'light' || activeTheme === 'formal') ? 'text-slate-900' : 'text-white']">{{ block.props.companyName }}</span>
                    <span v-if="block.props.recommendation" :class="['text-[10px] font-bold px-1.5 py-0.2 rounded border', (activeTheme === 'light' || activeTheme === 'formal') ? 'bg-sky-100 text-sky-800 border-sky-300' : 'bg-sky-500/20 text-sky-400 border-sky-500/30']">
                      {{ block.props.recommendation }}
                    </span>
                  </div>
                  <span :class="['text-xs font-bold', (activeTheme === 'light' || activeTheme === 'formal') ? 'text-emerald-700' : 'text-emerald-400']">TP: {{ block.props.targetPrice }}</span>
                </div>
                <p :class="['text-[11px]', (activeTheme === 'light' || activeTheme === 'formal') ? 'text-slate-600' : 'text-gray-400']">{{ block.props.description }}</p>
              </div>

              <!-- DIVIDER -->
              <div 
                v-else-if="block.type === 'divider'" 
                :style="{ borderTopStyle: block.props.style || 'solid', borderColor: block.props.color || ((activeTheme === 'light' || activeTheme === 'formal') ? '#e2e8f0' : '#1f2e26') }" 
                class="my-3 border-t"
              ></div>

              <!-- SPACER -->
              <div v-else-if="block.type === 'spacer'" :style="{ height: block.props.height || '24px' }" :class="['border border-dashed flex items-center justify-center text-[10px]', (activeTheme === 'light' || activeTheme === 'formal') ? 'border-slate-300 text-slate-400' : 'border-[#1f2e26]/50 text-gray-600']">
                Spacer ({{ block.props.height || '24px' }})
              </div>

              <!-- SOCIAL -->
              <div v-else-if="block.type === 'social'" :class="['my-2 text-center text-xs space-x-3', (activeTheme === 'light' || activeTheme === 'formal') ? 'text-slate-600' : 'text-gray-400']">
                <span class="text-emerald-600 dark:text-emerald-400">Website</span> &bull;
                <span class="text-sky-600 dark:text-sky-400">LinkedIn</span> &bull;
                <span :class="(activeTheme === 'light' || activeTheme === 'formal') ? 'text-slate-700' : 'text-gray-300'">Twitter/X</span> &bull;
                <span class="text-teal-600 dark:text-teal-400">Telegram</span>
              </div>

              <!-- HTML -->
              <div v-else-if="block.type === 'html'" :class="['my-2 p-2 rounded border font-mono text-[11px]', (activeTheme === 'light' || activeTheme === 'formal') ? 'bg-slate-50 border-slate-200 text-emerald-800' : 'bg-[#090d0b] border-[#1f2e26] text-emerald-400']" v-html="block.props.code"></div>
            </div>

            <!-- Empty Canvas Drop Target -->
            <div 
              v-if="blocks.length === 0" 
              class="border-2 border-dashed border-[#1f2e26] rounded-xl p-8 text-center text-gray-500 space-y-2"
            >
              <p class="text-xs font-semibold">Kanvas email masih kosong</p>
              <p class="text-[10px]">Tarik atau klik blok di panel kiri untuk mulai menyusun.</p>
            </div>
          </div>

          <!-- EDITABLE FOOTER (Click to Edit) -->
          <div 
            @click="selectFooter"
            :class="[
              'relative pt-4 border-t text-center text-[10px] space-y-1.5 cursor-pointer transition select-none group/ftr rounded-xl p-2.5 -m-2.5',
              selectedBlockId === 'FOOTER_SECTION' 
                ? 'border-emerald-500 ring-2 ring-emerald-500/40 bg-emerald-500/10' 
                : 'hover:border-emerald-500/40 hover:bg-emerald-500/5',
              (activeTheme === 'light' || activeTheme === 'formal') ? 'border-slate-200 text-slate-500' : 'border-[#1f2e26] text-gray-500'
            ]"
          >
            <!-- Hover/Active Badge Indicator -->
            <div 
              :class="[
                'absolute -top-3.5 right-2 transition text-[10px] font-bold px-2 py-0.5 rounded-full border flex items-center gap-1 shadow-sm z-10',
                selectedBlockId === 'FOOTER_SECTION'
                  ? 'bg-emerald-500 text-black border-emerald-400 ring-2 ring-emerald-400/30 opacity-100 font-bold'
                  : 'opacity-0 group-hover/ftr:opacity-100 text-emerald-400 bg-[#090d0b] border-emerald-500/40'
              ]"
            >
              <Edit2 class="w-2.5 h-2.5" />
              <span>Footer Email (Klik untuk Edit)</span>
            </div>

            <!-- Footer Content if enabled -->
            <div v-if="footerConfig.showFooter" class="space-y-1">
              <p :class="[(activeTheme === 'light' || activeTheme === 'formal') ? 'text-slate-700 font-medium' : 'text-gray-400 font-medium']">
                <strong>{{ footerConfig.companyName }}</strong>
              </p>
              <p :class="[(activeTheme === 'light' || activeTheme === 'formal') ? 'text-slate-500' : 'text-gray-500']">
                {{ footerConfig.address }}
              </p>
              <p :class="[(activeTheme === 'light' || activeTheme === 'formal') ? 'text-emerald-700' : 'text-emerald-400/80']">
                {{ footerConfig.unsubscribeText }}
              </p>
              <p :class="[(activeTheme === 'light' || activeTheme === 'formal') ? 'text-slate-400' : 'text-gray-600']">
                &copy; {{ new Date().getFullYear() }} Avenir Research. All rights reserved.
              </p>
            </div>

            <!-- Placeholder if footer disabled -->
            <div v-else class="text-center py-2 text-xs text-gray-500 border border-dashed border-[#1f2e26] rounded-lg">
              Footer Dinonaktifkan &bull; Klik untuk mengaktifkan kembali
            </div>
          </div>
        </div>
      </div>

    </div>

  </div>
</template>
