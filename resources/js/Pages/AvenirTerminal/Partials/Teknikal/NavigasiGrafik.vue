<script setup>
/** Tombol geser dan perbesar di bawah tengah grafik; tampil kalau dinyalakan di pengaturan. */
import Ikon from './Ikon.vue';
const props = defineProps({ bagan: { type: Function, required: true } });
const emit = defineEmits(['awal']);
const geser = arah => { const B = props.bagan(); B?.geserBar(arah * Math.max(1, Math.round(B.lebarBar() * 0.2))); };
</script>

<template>
  <div class="gt-navi" role="group" aria-label="Geser dan perbesar grafik">
    <button type="button" title="Perkecil" aria-label="Perkecil" @click="bagan()?.perbesar(1.25)"><Ikon n="kurang" /></button>
    <button type="button" title="Perbesar" aria-label="Perbesar" @click="bagan()?.perbesar(0.8)"><Ikon n="tambah" /></button>
    <button type="button" title="Geser ke kiri" aria-label="Geser ke kiri" @click="geser(-1)"><Ikon n="kiri" /></button>
    <button type="button" title="Geser ke kanan" aria-label="Geser ke kanan" @click="geser(1)"><Ikon n="kanan" /></button>
    <button type="button" title="Kembali ke tampilan awal" aria-label="Kembali ke tampilan awal" @click="emit('awal')"><Ikon n="ulang" /></button>
  </div>
</template>
