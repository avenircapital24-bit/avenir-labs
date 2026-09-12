<script setup>
import { computed } from 'vue';
import { Head } from '@inertiajs/vue3';
import PublicLayout from '@/Layouts/PublicLayout.vue';

const props = defineProps({
  page: {
    type: Object,
    required: true
  }
});

const contentSection = computed(() => {
  return props.page.sections.find(s => s.key === 'content');
});
</script>

<template>
  <Head :title="page.title" />

  <PublicLayout>
    <div class="page-dark-wrapper">
      <div class="generic-page">
        <!-- Header -->
        <div class="page-header">
          <h1>{{ page.title }}</h1>
        </div>

        <!-- Dynamic Content -->
        <div class="page-content" v-if="contentSection && contentSection.content">
          <div v-html="contentSection.content.body || contentSection.content"></div>
        </div>
        <div v-else class="text-center text-slate-500 py-12">
          Belum ada konten untuk halaman ini.
        </div>
      </div>
    </div>
  </PublicLayout>
</template>

<style scoped>
.page-dark-wrapper {
  background: var(--brand-paper);
  color: var(--brand-ink);
  min-height: 60dvh;
  position: relative;
  overflow-x: hidden;
  padding-top: 40px;
}

.generic-page {
  max-width: 860px;
  margin: 0 auto;
  padding: 40px 24px 100px;
  position: relative;
  z-index: 2;
}

.page-header {
  margin-bottom: 40px;
  padding-bottom: 24px;
  border-bottom: 4px solid var(--brand-ink);
}

.page-header h1 {
  font-size: clamp(42px, 7vw, 76px);
  font-weight: 900;
  letter-spacing: -.055em;
  line-height: .98;
  color: var(--brand-ink);
}

.page-content {
  font-size: 15px;
  line-height: 1.8;
  color: var(--brand-muted);
}

.page-content :deep(h2) {
  font-size: 24px;
  font-weight: 900;
  letter-spacing: -.035em;
  color: var(--brand-ink);
  margin-top: 40px;
  margin-bottom: 16px;
}

.page-content :deep(h3) {
  font-size: 20px;
  font-weight: 800;
  color: var(--brand-ink);
  margin-top: 32px;
  margin-bottom: 12px;
}

.page-content :deep(p) {
  margin-bottom: 20px;
}

.page-content :deep(ul) {
  list-style-type: disc;
  padding-left: 24px;
  margin-bottom: 24px;
}

.page-content :deep(ol) {
  list-style-type: decimal;
  padding-left: 24px;
  margin-bottom: 24px;
}

.page-content :deep(li) {
  margin-bottom: 8px;
}

.page-content :deep(a) {
  color: var(--brand-emerald);
  text-decoration: none;
}

.page-content :deep(a:hover) {
  text-decoration: underline;
}

.page-content :deep(strong), .page-content :deep(b) {
  color: var(--brand-ink);
  font-weight: 700;
}
</style>
