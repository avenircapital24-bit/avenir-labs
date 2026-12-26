<script setup>
import PilihMenu from '../PilihMenu.vue';
/** Saringan investor dan pasar, dipakai Broker Summary dan Broker Flow. */
defineProps({ investor: { type: String, required: true }, pasar: { type: String, required: true }, nama: { type: String, required: true } });
defineEmits(['update:investor', 'update:pasar']);
</script>

<template>
  <PilihMenu :model-value="investor" :pilihan="[['ALL', 'Semua broker'], ['F', 'Broker asing'], ['D', 'Broker domestik']]" :nama="`Investor ${nama}`" @update:model-value="$emit('update:investor', $event)" />
  <PilihMenu :model-value="pasar" :pilihan="[['ALL', 'Semua pasar'], ['RG', 'Pasar reguler'], ['NG', 'Pasar nego']]" :nama="`Pasar ${nama}`" @update:model-value="$emit('update:pasar', $event)" />
</template>
