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
  Sparkles,
  Pencil
} from '@lucide/vue';
import { 
  BLOCK_TYPES, 
  createDefaultBlock, 
  getDefaultBlocksForCategory, 
  getBlocksForPresetTemplate,
  EMAIL_PRESET_TEMPLATES,
  blocksToEmailHtml 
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
  }
});

const emit = defineEmits(['update:content', 'openPreview']);

// Layout states
const sidebarTab = ref('content'); // 'content' | 'style'
const contentSubTab = ref('blocks'); // 'blocks' | 'templates' | 'sections'
const previewDevice = ref('desktop'); // 'desktop' | 'mobile'
const selectedBlockId = ref(null);
const selectedTemplateId = ref('research_report');
const isDirty = ref(false);

// Undo / Redo history
const history = ref([]);
const historyIndex = ref(-1);

// Blocks state
const blocks = ref([]);
const draggedIndex = ref(null);
const dragOverIndex = ref(null);

// Apply a preset template into visual blocks
const applyTemplateToCanvas = (tpl) => {
  selectedTemplateId.value = tpl.id;
  const newBlocks = getBlocksForPresetTemplate(tpl.id);
  blocks.value = JSON.parse(JSON.stringify(newBlocks));
  if (tpl.defaultSubject && (!props.form.subject || props.form.subject.startsWith('['))) {
    props.form.subject = tpl.defaultSubject;
  }
  selectedBlockId.value = null;
  recordHistory();
  compileAndSync();

  Swal.fire({
    toast: true,
    position: 'top-end',
    icon: 'success',
    title: 'Template Diterapkan!',
    text: `Template "${tpl.name}" berhasil dimuat ke kanvas. Silakan edit konten di bawah.`,
    showConfirmButton: false,
    timer: 2500,
    background: '#121815',
    color: '#ffffff'
  });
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

// Initialize with default blocks
blocks.value = getDefaultBlocksForCategory(props.currentCategoryObject?.id || 'research');
recordHistory();
compileAndSync();

// Record history for Undo / Redo
function recordHistory() {
  if (historyIndex.value < history.value.length - 1) {
    history.value = history.value.slice(0, historyIndex.value + 1);
  }
  history.value.push(JSON.parse(JSON.stringify(blocks.value)));
  historyIndex.value = history.value.length - 1;
  isDirty.value = true;
}

const canUndo = computed(() => historyIndex.value > 0);
const canRedo = computed(() => historyIndex.value < history.value.length - 1);

const undo = () => {
  if (!canUndo.value) return;
  historyIndex.value--;
  blocks.value = JSON.parse(JSON.stringify(history.value[historyIndex.value]));
  compileAndSync(false);
};

const redo = () => {
  if (!canRedo.value) return;
  historyIndex.value++;
  blocks.value = JSON.parse(JSON.stringify(history.value[historyIndex.value]));
  compileAndSync(false);
};

// Compile blocks to HTML and sync
function compileAndSync(shouldRecord = true) {
  const compiled = blocksToEmailHtml(blocks.value, {
    subject: props.form.subject || 'Siaran Avenir Research',
    preheader: props.form.subject || 'Informasi terbaru dari Avenir Research.'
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

// Active selected block
const selectedBlock = computed(() => {
  return blocks.value.find(b => b.id === selectedBlockId.value) || null;
});

const selectBlock = (id) => {
  selectedBlockId.value = id;
};

// Add block
const addBlock = (type, targetIndex = null) => {
  const newBlock = createDefaultBlock(type);
  if (targetIndex !== null && targetIndex >= 0) {
    blocks.value.splice(targetIndex + 1, 0, newBlock);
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

// HTML5 Drag & Drop handlers
const onPaletteDragStart = (e, type) => {
  e.dataTransfer.effectAllowed = 'copy';
  e.dataTransfer.setData('application/avenir-block-type', type);
};

const onCanvasBlockDragStart = (e, index) => {
  draggedIndex.value = index;
  e.dataTransfer.effectAllowed = 'move';
  e.dataTransfer.setData('text/plain', index.toString());
};

const onCanvasBlockDragOver = (e, index) => {
  e.preventDefault();
  dragOverIndex.value = index;
};

const onCanvasBlockDragLeave = () => {
  dragOverIndex.value = null;
};

const onCanvasBlockDrop = (e, dropIndex) => {
  e.preventDefault();
  const paletteType = e.dataTransfer.getData('application/avenir-block-type');
  if (paletteType) {
    addBlock(paletteType, dropIndex);
  } else if (draggedIndex.value !== null && draggedIndex.value !== dropIndex) {
    const item = blocks.value.splice(draggedIndex.value, 1)[0];
    blocks.value.splice(dropIndex, 0, item);
    recordHistory();
    compileAndSync();
  }
  draggedIndex.value = null;
  dragOverIndex.value = null;
};

const onCanvasRootDrop = (e) => {
  const paletteType = e.dataTransfer.getData('application/avenir-block-type');
  if (paletteType) {
    e.preventDefault();
    addBlock(paletteType);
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
            <div>
              <label class="block text-[10px] font-bold uppercase text-gray-400 mb-1">URL Gambar</label>
              <input v-model="selectedBlock.props.url" type="text" class="w-full bg-[#090d0b] border border-[#1f2e26] rounded-xl px-3 py-2 text-xs text-white focus:outline-none focus:border-emerald-500 font-mono" />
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

        <!-- View B: Brevo Blocks Grid & Templates Panel -->
        <div v-else class="space-y-4">
          <!-- Secondary Tabs: Blocks | Templates | Sections -->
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
              @click="contentSubTab = 'templates'"
              :class="[
                'pb-1.5 border-b-2 transition cursor-pointer flex items-center gap-1',
                contentSubTab === 'templates' ? 'border-emerald-400 text-emerald-400 font-bold' : 'border-transparent text-gray-400 hover:text-white'
              ]"
            >
              <Sparkles class="w-3.5 h-3.5" />
              <span>Templates</span>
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
              @click="addBlock(bType.type)"
              class="h-20 p-2 rounded-xl bg-[#121815] border border-[#1f2e26] hover:border-emerald-500/60 hover:bg-[#16241e] transition flex flex-col items-center justify-between text-center cursor-grab active:cursor-grabbing group select-none shadow-sm"
              :title="bType.description"
            >
              <!-- 6 Dots Grab Handle Indicator -->
              <span class="text-[9px] text-gray-600 group-hover:text-emerald-400 font-mono tracking-widest leading-none">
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

          <!-- TAB 2: Templates Gallery (Select template to load & edit on canvas) -->
          <div v-else-if="contentSubTab === 'templates'" class="space-y-2.5">
            <p class="text-[10px] text-gray-400 leading-snug">
              Pilih template baku di bawah untuk memuat tata letak lengkap ke kanvas, lalu edit setiap elemen secara bebas:
            </p>

            <div 
              v-for="tpl in EMAIL_PRESET_TEMPLATES" 
              :key="tpl.id"
              @click="applyTemplateToCanvas(tpl)"
              :class="[
                'p-3 rounded-xl border text-left cursor-pointer transition flex flex-col justify-between group shadow-sm',
                selectedTemplateId === tpl.id 
                  ? 'bg-emerald-500/10 border-emerald-500/40 ring-1 ring-emerald-500/30' 
                  : 'bg-[#121815] border-[#1f2e26] hover:border-emerald-500/40 hover:bg-[#16241e]'
              ]"
            >
              <div class="flex items-center justify-between gap-1 mb-1">
                <span class="text-[9px] font-bold px-1.5 py-0.5 rounded bg-emerald-500/10 text-emerald-400 border border-emerald-500/20 font-mono">
                  {{ tpl.badge || 'TEMPLATE' }}
                </span>
                <span v-if="selectedTemplateId === tpl.id" class="text-[10px] text-emerald-400 font-bold flex items-center gap-1">
                  <Check class="w-3 h-3" /> Aktif
                </span>
              </div>
              <h5 class="text-xs font-bold text-gray-100 group-hover:text-white">
                {{ tpl.name }}
              </h5>
              <p class="text-[10px] text-gray-400 line-clamp-2 mt-1">{{ tpl.description }}</p>
              
              <div class="mt-2.5 pt-2 border-t border-[#1f2e26] flex items-center justify-between text-[10px]">
                <span class="text-emerald-400 font-semibold group-hover:underline">Terapkan ke Kanvas &rarr;</span>
                <span class="text-gray-500 font-mono">{{ tpl.category }}</span>
              </div>
            </div>
          </div>

          <!-- TAB 3: Ready-to-use Section Packs -->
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
        @dragover.prevent
        @drop="onCanvasRootDrop"
      >
        <!-- Email Paper Container -->
        <div 
          :class="[
            'transition-all duration-300 bg-[#121815] border border-[#1f2e26] rounded-2xl shadow-2xl p-6 sm:p-8 space-y-4 min-h-[500px] flex flex-col',
            previewDevice === 'mobile' ? 'w-[360px]' : 'w-full max-w-[580px]'
          ]"
        >
          <!-- FIXED HEADER (Always present at top) -->
          <div class="relative pb-4 border-b border-[#1f2e26] select-none group/hdr">
            <div class="flex items-center justify-between">
              <span class="text-sm font-extrabold tracking-wider text-emerald-400 uppercase">
                AVENIR <span class="text-white">RESEARCH</span>
              </span>
              <span class="text-[11px] text-gray-400 font-medium">researchavenir.com &rarr;</span>
            </div>
            <div class="absolute -top-3 right-0 opacity-0 group-hover/hdr:opacity-100 transition text-[9px] font-bold text-gray-500 bg-[#090d0b] px-2 py-0.5 rounded border border-[#1f2e26]">
              Header Baku (Otomatis)
            </div>
          </div>

          <!-- Dynamic Canvas Blocks List (Editable body content) -->
          <div class="space-y-3 flex-1">
            <div 
              v-for="(block, index) in blocks"
              :key="block.id"
              draggable="true"
              @dragstart="onCanvasBlockDragStart($event, index)"
              @dragover="onCanvasBlockDragOver($event, index)"
              @dragleave="onCanvasBlockDragLeave"
              @drop="onCanvasBlockDrop($event, index)"
              @click="selectBlock(block.id)"
              :class="[
                'relative group rounded-xl p-3 transition border cursor-pointer select-text',
                selectedBlockId === block.id 
                  ? 'border-emerald-500 ring-2 ring-emerald-500/20 bg-[#16221c]/40' 
                  : 'border-transparent hover:border-emerald-500/40 hover:bg-[#16221c]/20',
                dragOverIndex === index ? 'border-t-4 border-t-emerald-400' : ''
              ]"
            >
              <!-- Floating Hover / Selected Actions Toolbar -->
              <div 
                class="absolute -top-3.5 right-2 opacity-0 group-hover:opacity-100 transition flex items-center gap-1 bg-[#090d0b] border border-[#1f2e26] px-1.5 py-0.5 rounded-lg shadow-lg z-20"
                :class="{ '!opacity-100': selectedBlockId === block.id }"
              >
                <div class="cursor-grab active:cursor-grabbing p-1 text-gray-400 hover:text-emerald-400" title="Tarik untuk memindahkan urutan">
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
              <div v-if="block.type === 'navigation'" class="py-2 border-b border-[#1f2e26] flex items-center justify-center flex-wrap gap-4 text-xs font-semibold text-gray-300">
                <span v-for="(link, lKey) in (block.props.links || [])" :key="lKey" class="hover:text-emerald-400 text-gray-300 transition">
                  {{ link.label }}
                </span>
              </div>

              <!-- TITLE -->
              <div v-else-if="block.type === 'title'" :class="['my-1', block.props.align === 'center' ? 'text-center' : (block.props.align === 'right' ? 'text-right' : 'text-left')]">
                <span v-if="block.props.badge" class="inline-block text-[10px] font-bold px-2 py-0.5 rounded bg-emerald-500/10 text-emerald-400 border border-emerald-500/20 mb-1.5 uppercase font-mono">
                  {{ block.props.badge }}
                </span>
                <h2 :style="{ fontSize: block.props.size || '24px', color: block.props.color || '#ffffff' }" class="font-bold leading-tight">
                  {{ block.props.text || 'Some title here' }}
                </h2>
              </div>

              <!-- TEXT -->
              <div v-else-if="block.type === 'text'" class="text-xs text-gray-300 leading-relaxed whitespace-pre-line my-1">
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
              <div v-else-if="block.type === 'image'" class="my-2 text-center">
                <img :src="block.props.url" :alt="block.props.alt" class="rounded-lg max-w-full h-auto mx-auto border border-[#1f2e26]" />
                <p v-if="block.props.caption" class="text-[11px] text-gray-500 mt-1">{{ block.props.caption }}</p>
              </div>

              <!-- VIDEO -->
              <div v-else-if="block.type === 'video'" class="my-2 relative rounded-lg overflow-hidden border border-[#1f2e26] group/vid">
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
                :class="[
                  'my-2 p-3.5 rounded-lg border-l-4 border',
                  block.props.variant === 'sky' 
                    ? 'bg-sky-950/30 border-sky-400/40 border-l-sky-400 text-sky-200' 
                    : (block.props.variant === 'amber' 
                      ? 'bg-amber-950/30 border-amber-400/40 border-l-amber-400 text-amber-200' 
                      : (block.props.variant === 'dark' 
                        ? 'bg-[#090d0b] border-[#1f2e26] border-l-gray-400 text-gray-300' 
                        : 'bg-[#0c120f] border-emerald-500/40 border-l-emerald-400 text-emerald-300'))
                ]"
              >
                <h5 class="text-xs font-bold text-white mb-1">{{ block.props.title }}</h5>
                <p class="text-xs">{{ block.props.content }}</p>
              </div>

              <!-- PRODUCT / EMITEN -->
              <div v-else-if="block.type === 'product'" class="my-2 p-3.5 rounded-xl bg-[#0c120f] border border-[#1f2e26]">
                <div class="flex items-center justify-between mb-1.5">
                  <div class="flex items-center gap-1.5">
                    <span class="text-xs font-bold px-1.5 py-0.5 rounded bg-emerald-500/20 text-emerald-400 font-mono">{{ block.props.ticker }}</span>
                    <span class="text-xs font-semibold text-white">{{ block.props.companyName }}</span>
                    <span v-if="block.props.recommendation" class="text-[10px] font-bold px-1.5 py-0.2 rounded bg-sky-500/20 text-sky-400 border border-sky-500/30">
                      {{ block.props.recommendation }}
                    </span>
                  </div>
                  <span class="text-xs font-bold text-emerald-400">TP: {{ block.props.targetPrice }}</span>
                </div>
                <p class="text-[11px] text-gray-400">{{ block.props.description }}</p>
              </div>

              <!-- DIVIDER -->
              <div 
                v-else-if="block.type === 'divider'" 
                :style="{ borderTopStyle: block.props.style || 'solid', borderColor: block.props.color || '#1f2e26' }" 
                class="my-3 border-t"
              ></div>

              <!-- SPACER -->
              <div v-else-if="block.type === 'spacer'" :style="{ height: block.props.height || '24px' }" class="border border-dashed border-[#1f2e26]/50 flex items-center justify-center text-[10px] text-gray-600">
                Spacer ({{ block.props.height || '24px' }})
              </div>

              <!-- SOCIAL -->
              <div v-else-if="block.type === 'social'" class="my-2 text-center text-xs text-gray-400 space-x-3">
                <span class="text-emerald-400">Website</span> &bull;
                <span class="text-sky-400">LinkedIn</span> &bull;
                <span class="text-gray-300">Twitter/X</span> &bull;
                <span class="text-teal-400">Telegram</span>
              </div>

              <!-- HTML -->
              <div v-else-if="block.type === 'html'" class="my-2 p-2 rounded bg-[#090d0b] border border-[#1f2e26] font-mono text-[11px] text-emerald-400" v-html="block.props.code"></div>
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

          <!-- FIXED FOOTER (Always present at bottom) -->
          <div class="relative pt-4 border-t border-[#1f2e26] text-center text-[10px] text-gray-500 space-y-1 select-none group/ftr">
            <p class="text-gray-400 font-medium">PT Avenir Riset Indonesia &bull; Financial Intelligence &bull; Jakarta</p>
            <p class="text-[9px] text-gray-500">Disclaimer: Informasi bersifat edukasi & analisis independen.</p>
            <p class="text-emerald-400/80">Email dikirim ke <span class="font-mono">&#123;&#123;email&#125;&#125;</span> &bull; Kelola Preferensi / Unsubscribe</p>
            <div class="absolute -top-3 right-0 opacity-0 group-hover/ftr:opacity-100 transition text-[9px] font-bold text-gray-500 bg-[#090d0b] px-2 py-0.5 rounded border border-[#1f2e26]">
              Footer Baku (Otomatis)
            </div>
          </div>
        </div>
      </div>

    </div>

  </div>
</template>
