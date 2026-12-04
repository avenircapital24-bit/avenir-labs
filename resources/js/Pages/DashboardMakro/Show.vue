<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { Head, usePage } from '@inertiajs/vue3';
import Navbar from '@/Components/V2/Navbar.vue';
import Footer from '@/Components/V2/Footer.vue';

const props = defineProps({
  title: { type: String, default: 'Dashboard Makro | Avenir Research' },
  iframeSrc: { type: String, required: true },
});

const auth = computed(() => usePage().props.auth ?? {});
const frameRef = ref(null);
const resolvedSrc = computed(() => {
  const hash = typeof window !== 'undefined' ? window.location.hash : '';
  return `${props.iframeSrc}${hash}`;
});
let resizeObserver = null;
let mutationObserver = null;

const syncHeight = () => {
  const frame = frameRef.value;
  if (!frame) return;
  try {
    const doc = frame.contentDocument || frame.contentWindow?.document;
    if (!doc) return;
    const h = Math.max(
      doc.body?.scrollHeight || 0,
      doc.documentElement?.scrollHeight || 0,
      800
    );
    frame.style.height = `${h}px`;
  } catch {
    // ignore cross-origin if any
  }
};

const onFrameLoad = () => {
  syncHeight();
  const frame = frameRef.value;
  try {
    const doc = frame?.contentDocument || frame?.contentWindow?.document;
    if (doc?.body && typeof ResizeObserver !== 'undefined') {
      resizeObserver?.disconnect();
      resizeObserver = new ResizeObserver(() => syncHeight());
      resizeObserver.observe(doc.body);
    }
    if (doc?.body && typeof MutationObserver !== 'undefined') {
      mutationObserver?.disconnect();
      mutationObserver = new MutationObserver(() => syncHeight());
      mutationObserver.observe(doc.body, { childList: true, subtree: true, attributes: true });
    }
  } catch {
    // ignore
  }
};

onMounted(() => {
  window.addEventListener('resize', syncHeight);
});

onBeforeUnmount(() => {
  window.removeEventListener('resize', syncHeight);
  resizeObserver?.disconnect();
  mutationObserver?.disconnect();
});
</script>

<template>
  <Head :title="title" />
  <div class="min-h-screen flex flex-col bg-[#080E0A] text-[#E2EFE6]">
    <Navbar :user="auth.user" active="desk-brief" />
    <main class="flex-1 w-full">
      <iframe
        ref="frameRef"
        :src="resolvedSrc"
        class="w-full border-0 block overflow-hidden"
        style="min-height: 85vh;"
        @load="onFrameLoad"
      />
    </main>
    <Footer />
  </div>
</template>
