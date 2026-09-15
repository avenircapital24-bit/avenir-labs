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
  <div class="avenir-v2 auth-flow min-h-[100dvh] bg-brand-paper text-brand-ink">
    <a href="#auth-main" class="public-skip-link">Lewati ke formulir</a>
    <Navbar :user="user" @auth-request="openAuth" />

    <main id="auth-main" tabindex="-1" class="auth-flow-main">
      <section class="auth-flow-grid" aria-label="Akses akun Avenir Research">
        <aside class="auth-flow-intro">
          <p class="auth-flow-eyebrow">AKSES AMAN</p>
          <h1>Riset yang jernih dimulai dari ruang kerja yang aman.</h1>
          <p>Kelola akses ke riset ekuitas, laporan premium, dan perangkat analisis Avenir Research dalam satu akun.</p>
          <dl>
            <div><dt>01</dt><dd>Riset fundamental dan model valuasi</dd></div>
            <div><dt>02</dt><dd>Arsip laporan dan artikel pilihan</dd></div>
            <div><dt>03</dt><dd>Keamanan akun dengan verifikasi dua langkah</dd></div>
          </dl>
        </aside>

        <div class="auth-flow-panel">
          <div class="auth-flow-panel-label">AVENIR / ACCOUNT</div>
          <slot />
        </div>
      </section>
    </main>

    <Footer />
  </div>
</template>
