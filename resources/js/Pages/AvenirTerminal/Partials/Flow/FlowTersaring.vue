<script setup>
/** Baris kecil di kartu yang ikut saringan kartu lain. Hanya tampil selama saringannya dipakai. */
import { computed } from 'vue';
const props = defineProps({ saringan: { type: Object, required: true }, dari: { type: String, required: true } });
const isi = computed(() => [{ F: 'broker asing', D: 'broker domestik' }[props.saringan.investor], { RG: 'pasar reguler', NG: 'pasar nego' }[props.saringan.pasar]].filter(Boolean).join(', '));
</script>

<template>
  <p v-if="isi" class="flw-sub flw-tersaring">Hanya {{ isi }}, ikut saringan {{ dari }}. <button type="button" class="flw-buka" @click="Object.assign(saringan, { investor: 'ALL', pasar: 'ALL' })">Tampilkan semua</button></p>
</template>
