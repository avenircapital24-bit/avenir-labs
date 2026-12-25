<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';
import PublicLayout from '@/Layouts/PublicLayout.vue';
import { pasang } from '@/WatchlistV3/tampilan/index.js';
import { siapkan } from '@/WatchlistV3/tampilan/siapkan.js';

const props = defineProps({
  /** Tanggal data, cakupan, dan rekam jejak. Isi tiap tab diambil saat tabnya dibuka. Null: datanya belum pernah disusun. */
  meta: { type: Object, default: null },
  tesisSegera: { type: Boolean, default: false },
  /** Aturan simulasi Avenir Picks sudah ditetapkan. Selama belum, angkanya ditandai sebagai angka uji. */
  picksFinal: { type: Boolean, default: false },
});

const akar = ref(null);
let lepas = null;
onMounted(() => { lepas = !props.meta ? siapkan(akar.value) : pasang(akar.value, { meta: props.meta, tesisSegera: props.tesisSegera, picksFinal: props.picksFinal }); });
onBeforeUnmount(() => lepas?.());
</script>

<template>
  <PublicLayout active="watchlist">
    <section
      ref="akar"
      aria-label="Watchlist saham Bursa Efek Indonesia"
      class="wl mx-auto min-w-0 w-full max-w-[1440px] border-x border-brand-border bg-brand-paper"
    />
  </PublicLayout>
</template>
