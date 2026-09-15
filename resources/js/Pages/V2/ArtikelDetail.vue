<script setup>
import ArtikelDetail from '@/Pages/ArtikelDetail.vue';

const props = defineProps({
  article: {
    type: Object,
    required: true,
  },
});
</script>

<template>
  <ArtikelDetail v-bind="props" variant="v2" />
</template>
