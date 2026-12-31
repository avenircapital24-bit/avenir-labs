<script setup>
import { Head } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
defineProps({ product: { type: Object, required: true }, meta: { type: Object, required: true } });
</script>

<template>
  <AppLayout>
    <Head :title="meta.title" />
    <article class="mx-auto w-full max-w-4xl px-5 py-10 sm:px-8 sm:py-16 break-words">
      <header class="border-b border-brand-border pb-8">
        <p class="mb-3 text-sm font-semibold tracking-wide text-brand-link">AvenirLabs · {{ product.name }}</p>
        <h1 class="text-3xl font-bold leading-tight sm:text-4xl">{{ product.heading }}</h1>
        <p class="mt-5 text-lg leading-relaxed text-brand-muted">{{ product.hero }}</p>
      </header>
      <section class="mt-8 rounded-2xl border border-brand-border bg-brand-surface p-5 sm:p-8" aria-labelledby="product-function">
        <h2 id="product-function" class="text-xl font-semibold">Fungsi dan metode</h2>
        <p class="mt-4 leading-relaxed">{{ product.function }}</p>
        <p class="mt-4 leading-relaxed">{{ product.method }}</p>
      </section>
      <section class="mt-5 rounded-2xl border border-brand-border bg-brand-surface p-5 sm:p-8" aria-labelledby="product-limits">
        <h2 id="product-limits" class="text-xl font-semibold">Cakupan dan batas data</h2>
        <p class="mt-4 leading-relaxed">{{ product.limitations }}</p>
        <p class="mt-4 text-sm text-brand-muted">Informasi fitur per 31 Desember 2026.</p>
      </section>
      <a href="/" class="mt-8 inline-flex min-h-11 items-center font-semibold text-brand-link underline underline-offset-4 focus-visible:outline-2 focus-visible:outline-offset-4">Kembali ke beranda AvenirLabs</a>
    </article>
  </AppLayout>
</template>
