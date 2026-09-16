<script setup>
import NewsDetail from '@/Pages/NewsDetail.vue';

const props = defineProps({
  news: {
    type: Object,
    required: true,
  },
  relatedNews: {
    type: Array,
    default: () => [],
  },
});
</script>

<template>
  <NewsDetail v-bind="props" />
</template>
