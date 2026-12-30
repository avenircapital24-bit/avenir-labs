<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { Head } from '@inertiajs/vue3';
import PublicLayout from '@/Layouts/PublicLayout.vue';
import { pasang } from '@/WatchlistV3/tampilan/index.js';

const props = defineProps({
  /** Tanggal data, cakupan, dan rekam jejak. Isi tiap tab diambil saat tabnya dibuka.  */
  meta: { type: Object, required: true },
  tesisSegera: { type: Boolean, default: false },
  /** Kotak tanya jawab Analis AI di tab AI Screener. Mati selama layanannya belum dinyalakan di server. */
  analisAi: { type: Boolean, default: false },
});

const akar = ref(null);
let lepas = null;
onMounted(() => { lepas = pasang(akar.value, { meta: props.meta, tesisSegera: props.tesisSegera, analisAi: props.analisAi }); });
onBeforeUnmount(() => lepas?.());
</script>

<template>
  <Head title="Technical Labs">
    <meta name="description" content="Screener harian saham Bursa Efek Indonesia, screener fundamental, portofolio simulasi Avenir Picks, serta tesis dan forecast teknikal oleh Avenir Research." />
  </Head>
  <PublicLayout active="watchlist">
    <section
      ref="akar"
      aria-label="Technical Labs, screener saham Bursa Efek Indonesia"
      class="wl mx-auto min-w-0 w-full max-w-[1440px] border-x border-brand-border bg-brand-paper"
    />
  </PublicLayout>
</template>
