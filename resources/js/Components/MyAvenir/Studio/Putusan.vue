<script setup>
import { ref } from 'vue';

defineProps({ sibuk: { type: String, default: '' }, apa: { type: String, required: true } });
const emit = defineEmits(['putus']);
const kembali = ref(false), catatan = ref('');
</script>

<template>
  <div class="aksi">
    <button type="button" class="utama" :disabled="!!sibuk" @click="emit('putus', { setuju: true })">Setujui {{ apa }}</button>
    <button v-if="!kembali" type="button" @click="kembali = true">Kembalikan</button>
  </div>
  <form v-if="kembali" class="isian" @submit.prevent="emit('putus', { setuju: false, catatan })">
    <label>Yang perlu dibetulkan<textarea v-model="catatan" rows="2" maxlength="500" required /></label>
    <div class="aksi"><button type="submit" :disabled="!!sibuk">Kembalikan dengan catatan</button><button type="button" @click="kembali = false">Batal</button></div>
  </form>
</template>
