<script setup>
/** Tombol keterangan kecil di kepala kartu. Isinya terbuka di bawah kepala kartu, tidak menutupi angka. */
import { ref } from 'vue';
defineProps({ nama: { type: String, required: true } });
const buka = ref(false);
</script>

<template>
  <button type="button" class="flw-info" :aria-expanded="buka" :aria-label="`Keterangan ${nama}`" @click="buka = !buka">{{ buka ? 'Tutup' : 'Cara baca' }}</button>
  <div v-if="buka" class="flw-ket"><slot /></div>
</template>
