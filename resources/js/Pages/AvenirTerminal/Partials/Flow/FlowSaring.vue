<script setup>
import PilihMenu from '../PilihMenu.vue';
/** Saringan investor dan pasar di Broker Summary dan Broker Flow. `saringan` adalah bagian dari setelan bersama. */
defineProps({ saringan: { type: Object, required: true }, nama: { type: String, required: true } });
</script>

<template>
  <PilihMenu v-model="saringan.investor" :pilihan="[['ALL', 'Semua broker'], ['F', 'Broker asing'], ['D', 'Broker domestik']]" :nama="`Investor ${nama}`" />
  <PilihMenu v-model="saringan.pasar" :pilihan="[['ALL', 'Semua pasar'], ['RG', 'Pasar reguler'], ['NG', 'Pasar nego']]" :nama="`Pasar ${nama}`" />
</template>
