<script setup>
import { onMounted, onUnmounted } from 'vue';

const props = defineProps({
  open: { type: Boolean, default: false },
  title: { type: String, default: '' },
  badge: { type: String, default: '' },
  badgeClass: { type: String, default: '' },
});

const emit = defineEmits(['close']);

function handleKey(e) {
  if (e.key === 'Escape' && props.open) {
    emit('close');
  }
}

onMounted(() => window.addEventListener('keydown', handleKey));
onUnmounted(() => window.removeEventListener('keydown', handleKey));
</script>

<template>
  <Teleport to="body">
    <div v-if="open" class="oi-root" style="min-height: 0;">
      <div class="ovModalBg" @click.self="emit('close')">
        <div class="ovModal" role="dialog" aria-modal="true">
          <div class="ovModalHead">
            <div class="ovModalTitle">
              <b>{{ title }}</b>
              <span v-if="badge" class="ovTag" :class="badgeClass" style="margin-left: 9px">{{ badge }}</span>
            </div>
            <button type="button" class="ovModalX" aria-label="Tutup" @click="emit('close')">✕</button>
          </div>
          <div class="ovModalBody">
            <slot />
          </div>
        </div>
      </div>
    </div>
  </Teleport>
</template>

