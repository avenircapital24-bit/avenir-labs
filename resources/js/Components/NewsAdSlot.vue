<script setup>
import { ref, onMounted, onBeforeUnmount } from 'vue';
import { ArrowUpRight } from '@lucide/vue';

const props = defineProps({
  ad: {
    type: Object,
    default: null,
  },
});

const slotRef = ref(null);
const impressionSent = ref(false);
const viewableSent = ref(false);
let observer = null;
let viewTimer = null;
let inView = false;

function sendAdEvent(eventType) {
  if (!props.ad?.id) return;
  if (new URLSearchParams(window.location.search).has('preview')) return;
  const payload = JSON.stringify({
    campaign_id: props.ad.id,
    slot_key: props.ad.slot_key || 'news_in_article',
    event_type: eventType,
    page_url: typeof window !== 'undefined' ? window.location.pathname : '',
  });

  fetch('/api/ads/track', {
    method: 'POST',
    headers: {
      'Content-Type': 'application/json',
      Accept: 'application/json',
      'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
    },
    body: payload,
    keepalive: true,
  }).catch(() => {});
}

function handleClick() {
  sendAdEvent('click');
}

function updateViewTimer() {
  if (!inView || document.visibilityState !== 'visible') {
    window.clearTimeout(viewTimer);
    viewTimer = null;
  } else if (!viewableSent.value && viewTimer === null) {
    const timer = window.setTimeout(() => {
      // Apply any threshold crossing still queued when the timer fires.
      applyIntersection(observer.takeRecords());
      if (viewTimer !== timer) return;
      viewTimer = null;
      if (inView && document.visibilityState === 'visible') {
        viewableSent.value = true;
        sendAdEvent('viewable');
      }
    }, 1000);
    viewTimer = timer;
  }
}

function applyIntersection(entries) {
  for (const entry of entries) {
    inView = entry.isIntersecting && entry.intersectionRatio >= 0.5;
    updateViewTimer();
  }
}

onMounted(() => {
  if (!props.ad?.id) return;

  if (!impressionSent.value) {
    impressionSent.value = true;
    sendAdEvent('impression');
  }

  if (typeof IntersectionObserver !== 'undefined' && slotRef.value) {
    observer = new IntersectionObserver(applyIntersection, { threshold: [0.5] });
    observer.observe(slotRef.value);
    document.addEventListener('visibilitychange', updateViewTimer);
  }
});

onBeforeUnmount(() => {
  if (observer) observer.disconnect();
  if (viewTimer) clearTimeout(viewTimer);
  document.removeEventListener('visibilitychange', updateViewTimer);
});
</script>

<template>
  <aside
    v-if="ad"
    ref="slotRef"
    class="mt-8 rounded-2xl border border-brand-border bg-brand-soft/60 p-5 sm:p-6 transition-colors"
    aria-label="Konten Sponsor"
  >
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
      <div class="min-w-0 space-y-1.5">
        <div class="inline-flex items-center gap-2">
          <span class="inline-block rounded-full border border-brand-border bg-brand-surface px-2.5 py-0.5 font-mono text-[10px] font-bold uppercase tracking-wider text-brand-muted">
            {{ ad.badge_text || 'Sponsor' }}
          </span>
          <span class="font-mono text-[10px] text-brand-muted">Slot Berita</span>
        </div>
        <h3 class="text-base sm:text-lg font-semibold leading-snug tracking-[-.015em] text-brand-ink">
          {{ ad.title }}
        </h3>
        <p v-if="ad.description" class="text-xs sm:text-sm leading-relaxed text-brand-muted max-w-[64ch]">
          {{ ad.description }}
        </p>
      </div>

      <a
        :href="ad.target_url"
        :target="ad.target_url?.startsWith('http') ? '_blank' : '_self'"
        :rel="ad.target_url?.startsWith('http') ? 'sponsored noopener noreferrer' : undefined"
        @click="handleClick"
        class="inline-flex shrink-0 items-center justify-center gap-2 rounded-xl bg-brand-accent px-4 py-2.5 text-xs sm:text-sm font-semibold text-white transition hover:opacity-90"
      >
        {{ ad.cta_label || 'Pelajari Selengkapnya' }}
        <ArrowUpRight :size="15" />
      </a>
    </div>
  </aside>
</template>
