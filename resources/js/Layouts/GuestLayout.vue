<script setup>
import { computed } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import Navbar from '@/Components/V2/Navbar.vue';
import Footer from '@/Components/V2/Footer.vue';

const page = usePage();
const user = computed(() => page.props.auth?.user ?? null);
const openAuth = (tab = 'login') => router.visit(tab === 'register' ? '/register' : '/login');
</script>

<template>
  <div class="avenir-v2 flex min-h-[100dvh] flex-col overflow-x-clip bg-brand-paper text-brand-ink antialiased">
    <a href="#auth-main" class="public-skip-link">Lewati ke formulir</a>
    <Navbar :user="user" @auth-request="openAuth" />
    <main id="auth-main" tabindex="-1" class="flex flex-1 items-center px-4 py-10 sm:px-8 sm:py-14 lg:px-12 lg:py-20">
      <section class="auth-shell mx-auto grid w-full max-w-[1120px] overflow-hidden border border-brand-border bg-brand-surface lg:grid-cols-[minmax(0,1.1fr)_minmax(360px,.9fr)]">
        <aside class="hidden border-r border-brand-border bg-brand-soft p-10 lg:block">
          <p class="font-mono text-[10px] font-bold uppercase tracking-[.14em] text-brand-emerald">Avenir Research</p>
          <h1 class="mt-5 max-w-[10ch] text-[clamp(2.7rem,4.7vw,4.75rem)] font-black leading-[.92] tracking-[-.065em]">Akses riset dengan konteks.</h1>
          <p class="mt-6 max-w-[42ch] text-sm leading-7 text-brand-muted">Amankan akun Anda untuk melanjutkan ke riset, berita pasar, dan perangkat analisis Avenir.</p>
          <div class="mt-12 border-t border-brand-border pt-5 font-mono text-[10px] leading-5 text-brand-muted">Gunakan kode autentikator dan simpan recovery code di tempat yang aman.</div>
        </aside>
        <div class="min-w-0 p-5 sm:p-8 lg:p-10"><slot /></div>
      </section>
    </main>
    <Footer />
  </div>
</template>
