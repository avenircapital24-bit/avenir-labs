<script setup>
import { computed, onBeforeUnmount, onMounted, ref, shallowRef } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import PublicLayout from '@/Layouts/PublicLayout.vue';
import { pasang } from '@/DataMakro/index.js';
import { tahanGrafik } from '@/DataMakro/tahan.js';

// Isi tab Pasar untuk Indonesia adalah Desk Brief, dimuat saat tabnya dibuka.
const DeskBrief = shallowRef(null);

const props = defineProps({ wilayah: { type: String, required: true } });

const akar = ref(null), hostPasar = ref(null), pasar = ref(null), galat = ref(false);
const judul = computed(() => `Dashboard Makro ${props.wilayah === 'global' ? 'Global' : 'Indonesia'} | Avenir Research`);
let lepas = null, lepasTahan = null;

async function muatPasar() {
  galat.value = false;
  try {
    const [modul, r] = await Promise.all([import('@/Pages/DeskBrief/Index.vue'), fetch('/dashboard-makro/pasar-saham-data', { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })]);
    if (!r.ok) throw new Error(`HTTP ${r.status}`);
    const isi = await r.json();
    DeskBrief.value = modul.default;
    pasar.value = isi;
  } catch { galat.value = true; }
}

onMounted(() => {
  lepas = pasang(akar.value, {
    wilayah: props.wilayah,
    pindah: (w, tab) => router.visit(`/dashboard-makro/${w}#${tab}`, { preserveScroll: true }),
    pasar: host => { hostPasar.value = host; lepasTahan?.(); lepasTahan = tahanGrafik(host); muatPasar(); },
  });
});
onBeforeUnmount(() => { hostPasar.value = null; lepasTahan?.(); lepas?.(); });
</script>

<template>
  <Head :title="judul" />
  <PublicLayout active="desk-brief">
    <section
      ref="akar"
      aria-label="Dashboard makro"
      class="wl dm mx-auto min-w-0 w-full max-w-[1440px] border-x border-brand-border bg-brand-paper"
    />
    <Teleport v-if="hostPasar" :to="hostPasar">
      <div v-if="galat" class="wl-kosong">
        <b>Data pasar belum bisa dimuat.</b>
        <p class="wl-tengah"><button type="button" class="wl-tombol" @click="muatPasar">Coba lagi</button></p>
      </div>
      <div v-else-if="!pasar" class="wl-muat" role="status">Memuat data…</div>
      <div v-else class="dm-pasar"><component :is="DeskBrief" v-bind="pasar" bare menyatu /></div>
    </Teleport>
  </PublicLayout>
</template>
