<script setup>
import { ref, onMounted, watch, nextTick } from 'vue';
import { lbreData } from '@/Composables/useOwnershipLogic';

const props = defineProps({
  ticker: { type: String, required: true },
});

const emit = defineEmits(['open-holder-history']);
const containerRef = ref(null);

function renderLbre() {
  const host = containerRef.value;
  if (!host) return;

  const t = String(props.ticker || '').toUpperCase().trim();
  if (typeof window !== 'undefined' && lbreData.value && (!window.LBRE || Object.keys(window.LBRE).length === 0 || !window.LBRE['2026-10']?.[t])) {
    window.LBRE = lbreData.value;
  }

  if (typeof window.lbreIsi === 'function') {
    host.innerHTML = window.lbreIsi(t);
  } else {
    host.innerHTML = `<div class="kosongGrafik">Memuat modul Laporan Bulanan Registrasi Pemegang Efek untuk ${t}…</div>`;
  }

  nextTick(() => {
    if (typeof window.lbrePindai === 'function') {
      window.lbrePindai();
    }
    // Pasang listener pada baris riwayat jika ada
    host.querySelectorAll('.histRow').forEach((el) => {
      el.onclick = () => {
        const histName = el.dataset.hist;
        if (histName) {
          emit('open-holder-history', { name: histName, role: 'Direksi / Dewan Komisaris' });
        }
      };
    });
  });
}

watch(() => props.ticker, () => {
  renderLbre();
});

watch(lbreData, () => {
  if (typeof window !== 'undefined' && lbreData.value) {
    window.LBRE = lbreData.value;
  }
  renderLbre();
}, { deep: true });

onMounted(() => {
  renderLbre();
  // Jika script lbre-radar-engine.js baru saja dimuat, render ulang setelah interval singkat
  if (typeof window.lbreIsi !== 'function') {
    const checkInterval = setInterval(() => {
      if (typeof window.lbreIsi === 'function') {
        clearInterval(checkInterval);
        renderLbre();
      }
    }, 100);
    setTimeout(() => clearInterval(checkInterval), 3000);
  }
});
</script>

<template>
  <div class="lbreSubTabWrap">
    <div ref="containerRef" class="lbreContainer"></div>
  </div>
</template>

<style scoped>
.lbreSubTabWrap {
  padding: 4px 0;
  width: 100%;
}
.lbreContainer {
  width: 100%;
}
</style>
