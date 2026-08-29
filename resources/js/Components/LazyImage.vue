<script setup>
import { ref, computed } from 'vue';

const props = defineProps({
  src: { type: String, required: true },
  alt: { type: String, default: '' },
  fallbackSrc: { type: String, default: '/images/hero_laptop.png' },
  class: { type: String, default: '' },
  aspectRatio: { type: String, default: 'auto' },
  objectFit: { type: String, default: 'cover' },
  eager: { type: Boolean, default: false },
});

const isLoaded = ref(false);
const hasError = ref(false);

const imgSrc = computed(() => {
  if (hasError.value) return props.fallbackSrc;
  if (!props.src) return props.fallbackSrc;
  return props.src;
});

function onLoad() {
  isLoaded.value = true;
}

function onError() {
  hasError.value = true;
  isLoaded.value = true;
}
</script>

<template>
  <div 
    class="relative overflow-hidden bg-slate-900/60 transition-opacity duration-300"
    :style="{ aspectRatio: aspectRatio }"
    :class="props.class"
  >
    <!-- Skeleton Pulse Loader while loading -->
    <div 
      v-if="!isLoaded" 
      class="absolute inset-0 bg-slate-800/60 animate-pulse flex items-center justify-center"
    >
      <svg class="w-5 h-5 text-slate-600 animate-spin" fill="none" viewBox="0 0 24 24">
        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3"></circle>
        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
      </svg>
    </div>

    <!-- Main Image -->
    <img
      :src="imgSrc"
      :alt="alt"
      :loading="eager ? 'eager' : 'lazy'"
      :decoding="eager ? 'sync' : 'async'"
      :fetchpriority="eager ? 'high' : 'low'"
      @load="onLoad"
      @error="onError"
      class="w-full h-full transition-all duration-500"
      :class="[
        isLoaded ? 'opacity-100 scale-100' : 'opacity-0 scale-95',
        objectFit === 'contain' ? 'object-contain' : 'object-cover'
      ]"
    />
  </div>
</template>
