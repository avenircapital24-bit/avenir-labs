<script setup>
import { computed } from 'vue';
import { Head, usePage } from '@inertiajs/vue3';
import Navbar from '@/Components/V2/Navbar.vue';
import Footer from '@/Components/V2/Footer.vue';

const props = defineProps({
  title: { type: String, default: 'Dashboard Makro | Avenir Research' },
  iframeSrc: { type: String, required: true },
});

const auth = computed(() => usePage().props.auth ?? {});
const resolvedSrc = computed(() => {
  const hash = typeof window !== 'undefined' ? window.location.hash : '';
  return `${props.iframeSrc}${hash}`;
});
</script>

<template>
  <Head :title="title" />
  <div class="min-h-screen flex flex-col bg-[#080E0A] text-[#E2EFE6]">
    <Navbar :user="auth.user" active="desk-brief" />
    <main class="flex-1 mx-auto w-full max-w-[1440px] border-x border-brand-border">
      <iframe
        :src="resolvedSrc"
        class="w-full h-[calc(100vh-64px)] border-0 block"
      />
    </main>
    <Footer />
  </div>
</template>
