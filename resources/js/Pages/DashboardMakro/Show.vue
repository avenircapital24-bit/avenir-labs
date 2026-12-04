<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import { Head, usePage } from '@inertiajs/vue3';
import Navbar from '@/Components/V2/Navbar.vue';
import Footer from '@/Components/V2/Footer.vue';

const props = defineProps({
  title: { type: String, default: 'Dashboard Makro | Avenir Research' },
  styles: { type: String, default: '' },
  bodyHtml: { type: String, default: '' },
  scripts: { type: Array, default: () => [] },
});

const auth = computed(() => usePage().props.auth ?? {});
const styleEl = ref(null);
const injectedScripts = [];

const loadScript = (item) =>
  new Promise((resolve) => {
    const el = document.createElement('script');
    if (item.src) {
      el.src = item.src;
      el.async = false;
      el.onload = resolve;
      el.onerror = resolve;
    } else {
      el.textContent = item.code || '';
    }
    document.body.appendChild(el);
    injectedScripts.push(el);
    if (!item.src) resolve();
  });

onMounted(async () => {
  if (props.styles) {
    const el = document.createElement('style');
    el.setAttribute('data-makro-style', 'true');
    el.textContent = props.styles;
    document.head.appendChild(el);
    styleEl.value = el;
  }

  await nextTick();

  const root = document.getElementById('makro-root');
  if (root) {
    root.querySelectorAll('.avn-nav, .nav, .avn-foot, .foot, .disclaimer-foot, .bnav, .mob-nav').forEach((el) => el.remove());
  }

  for (const item of props.scripts) {
    try {
      await loadScript(item);
    } catch (e) {
      console.error('Makro script error:', e);
    }
  }

  document.dispatchEvent(new Event('DOMContentLoaded'));
  window.dispatchEvent(new Event('load'));
});

onBeforeUnmount(() => {
  if (styleEl.value && styleEl.value.parentNode) {
    styleEl.value.parentNode.removeChild(styleEl.value);
  }
  for (const el of injectedScripts) {
    if (el.parentNode) el.parentNode.removeChild(el);
  }
});
</script>

<template>
  <Head :title="title" />
  <div class="min-h-screen flex flex-col bg-[#080E0A] text-[#E2EFE6]">
    <Navbar :user="auth.user" active="desk-brief" />
    <main class="flex-1">
      <div id="makro-root" v-html="bodyHtml" />
    </main>
    <Footer />
  </div>
</template>
