<script setup>
import { onMounted, ref } from 'vue';

const props = defineProps({
  adSlot: {
    type: String,
    default: '',
  },
  adFormat: {
    type: String,
    default: 'auto',
  },
  fullWidthResponsive: {
    type: String,
    default: 'true',
  },
  className: {
    type: String,
    default: '',
  },
});

const isLoaded = ref(false);

onMounted(() => {
  try {
    if (typeof window !== 'undefined') {
      (window.adsbygoogle = window.adsbygoogle || []).push({});
      isLoaded.value = true;
    }
  } catch (e) {
    // Gracefully ignore ad blocker errors
  }
});
</script>

<template>
  <div class="adsense-unit-wrapper my-6 overflow-hidden text-center" :class="className">
    <ins
      class="adsbygoogle block"
      style="display:block"
      data-ad-client="ca-pub-7190047001129861"
      :data-ad-slot="adSlot || undefined"
      :data-ad-format="adFormat"
      :data-full-width-responsive="fullWidthResponsive"
    ></ins>
  </div>
</template>

<style scoped>
.adsense-unit-wrapper {
  min-height: 90px;
}
</style>
