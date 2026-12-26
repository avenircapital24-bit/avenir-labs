<script setup>
import { IKON } from './ikon';
defineProps({ n: { type: String, required: true } });
</script>
<!-- eslint-disable-next-line vue/no-v-html : isinya tetap, dari ikon.js -->
<template><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" v-html="IKON[n]"></svg></template>
