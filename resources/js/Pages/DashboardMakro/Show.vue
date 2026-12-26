<script setup>
import { computed, ref, onMounted, onUnmounted } from 'vue';
import { Head, usePage } from '@inertiajs/vue3';
import Navbar from '@/Components/V2/Navbar.vue';
import Footer from '@/Components/V2/Footer.vue';
import DeskBriefIndex from '@/Pages/DeskBrief/Index.vue';

const props = defineProps({
  title: { type: String, default: 'Dashboard Makro | Avenir Research' },
  iframeSrc: { type: String, required: true },
});

const auth = computed(() => usePage().props.auth ?? {});
const resolvedSrc = computed(() => {
  const hash = typeof window !== 'undefined' ? window.location.hash : '';
  return `${props.iframeSrc}${hash}`;
});

const activeTab = ref('dm-makro');
const macroHeaderHeight = ref(104);
const deskBriefData = ref(null);
const deskBriefLoading = ref(false);
const deskBriefError = ref(null);

const isPasarSaham = computed(() => activeTab.value === 'pasar');

async function loadDeskBriefData() {
  if (deskBriefData.value || deskBriefLoading.value) return;
  deskBriefLoading.value = true;
  deskBriefError.value = null;
  try {
    const res = await fetch('/dashboard-makro/pasar-saham-data', {
      headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
      credentials: 'same-origin',
    });
    if (!res.ok) throw new Error(`HTTP ${res.status}`);
    deskBriefData.value = await res.json();
  } catch (err) {
    deskBriefError.value = err?.message || 'Gagal memuat data Pasar Saham.';
  } finally {
    deskBriefLoading.value = false;
  }
}

function handleMessage(event) {
  const d = event?.data;
  if (!d || d.type !== 'dm-tab-change') return;
  activeTab.value = d.tab || 'dm-makro';
  if (typeof d.headerHeight === 'number' && d.headerHeight > 60 && d.headerHeight < 220) {
    macroHeaderHeight.value = d.headerHeight;
  }
  if (d.tab === 'pasar') {
    loadDeskBriefData();
  }
}

onMounted(() => {
  window.addEventListener('message', handleMessage);
  if (window.location.hash === '#pasar') {
    activeTab.value = 'pasar';
    loadDeskBriefData();
  }
});

onUnmounted(() => {
  window.removeEventListener('message', handleMessage);
});
</script>

<template>
  <Head :title="title" />
  <div class="min-h-screen flex flex-col bg-[#080E0A] text-[#E2EFE6]">
    <Navbar :user="auth.user" active="desk-brief" />
    <main class="flex-1 mx-auto w-full max-w-[1440px] border-x border-brand-border">
      <iframe
        :src="resolvedSrc"
        :style="isPasarSaham ? { height: `${macroHeaderHeight}px` } : {}"
        :class="isPasarSaham ? 'w-full border-0 block overflow-hidden' : 'w-full h-[calc(100vh-64px)] border-0 block'"
      />
      <section v-if="isPasarSaham" aria-label="Pasar Saham - Desk Brief" class="w-full min-w-0 bg-brand-paper">
        <div v-if="deskBriefLoading" class="flex items-center justify-center py-20 text-sm text-[#8CA396]">
          Memuat data Pasar Saham terbaru...
        </div>
        <div v-else-if="deskBriefError" class="flex flex-col items-center justify-center gap-3 py-16 text-sm text-rose-400">
          <span>{{ deskBriefError }}</span>
          <button
            type="button"
            class="rounded border border-emerald-500/40 bg-emerald-500/10 px-4 py-1.5 text-xs font-medium text-emerald-300 hover:bg-emerald-500/20"
            @click="loadDeskBriefData"
          >
            Muat Ulang
          </button>
        </div>
        <DeskBriefIndex v-else-if="deskBriefData" v-bind="deskBriefData" bare />
      </section>
    </main>
    <Footer />
  </div>
</template>
