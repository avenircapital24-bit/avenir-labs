<script setup>
/** Saringan investor dan pasar, dipakai Broker Summary dan Broker Flow. */
defineProps({ investor: { type: String, required: true }, pasar: { type: String, required: true }, nama: { type: String, required: true } });
defineEmits(['update:investor', 'update:pasar']);
</script>

<template>
  <select :value="investor" :aria-label="`Investor ${nama}`" @change="$emit('update:investor', $event.target.value)"><option value="ALL">Semua investor</option><option value="F">Broker asing</option><option value="D">Broker domestik</option></select>
  <select :value="pasar" :aria-label="`Pasar ${nama}`" @change="$emit('update:pasar', $event.target.value)"><option value="ALL">Semua pasar</option><option value="RG">Pasar reguler</option><option value="NG">Pasar nego</option></select>
</template>
