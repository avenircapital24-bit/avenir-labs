<script setup>
import { ref, onMounted, watch, nextTick } from 'vue';
import { lbreData, lbreLoaded, eodData } from '@/Composables/useOwnershipLogic';

const props = defineProps({
  ticker: { type: String, required: true },
});

const emit = defineEmits(['open-holder-history']);
const containerRef = ref(null);

function syncGlobals() {
  if (typeof window === 'undefined') return;
  if (lbreData.value && typeof lbreData.value === 'object') {
    window.LBRE = lbreData.value;
    if (typeof window.setLbreData === 'function') {
      window.setLbreData(lbreData.value);
    }
  }
  if (eodData.value && eodData.value.days && eodData.value.c) {
    window.AVENIR_EOD = eodData.value;
  }
}

function renderLbre() {
  const host = containerRef.value;
  if (!host) return;

  const t = String(props.ticker || '').toUpperCase().trim();
  syncGlobals();

  if (typeof window.lbreIsi !== 'function' || (!lbreLoaded.value && !lbreData.value)) {
    host.innerHTML = `<div class="kosongGrafik">Memuat modul Laporan Bulanan Registrasi Pemegang Efek untuk ${t}…</div>`;
    return;
  }

  host.innerHTML = window.lbreIsi(t);

  nextTick(() => {
    if (typeof window.lbrePindai === 'function') {
      window.lbrePindai();
      requestAnimationFrame(() => {
        if (typeof window.lbrePindai === 'function') window.lbrePindai();
      });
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

watch([lbreData, lbreLoaded, eodData], () => {
  syncGlobals();
  renderLbre();
});

onMounted(() => {
  renderLbre();
  // Jika script lbre-radar-engine.js baru saja dimuat, render ulang setelah siap
  if (typeof window.lbreIsi !== 'function') {
    const checkInterval = setInterval(() => {
      if (typeof window.lbreIsi === 'function') {
        clearInterval(checkInterval);
        renderLbre();
      }
    }, 80);
    setTimeout(() => clearInterval(checkInterval), 5000);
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
