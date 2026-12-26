<script setup>
/** Satu kolom gulungan pemilih tanggal: digulir dengan jari, diketuk, atau digeser dengan panah. */
import { computed, nextTick, onBeforeUnmount, onMounted, ref, useId, watch } from 'vue';

const props = defineProps({ modelValue: { type: Number, required: true }, isi: { type: Array, required: true }, nama: { type: String, required: true } });
const emit = defineEmits(['update:modelValue']);
const TINGGI = 38, id = useId(), kotak = ref(null), sorot = ref(0);
const kini = computed(() => Math.max(0, props.isi.findIndex(x => x[0] === props.modelValue)));
let tunggu = 0;

const ke = (i, halus) => kotak.value?.scrollTo({ top: i * TINGGI, behavior: halus ? 'smooth' : 'instant' });
function pilih(i) { const j = Math.max(0, Math.min(props.isi.length - 1, i)); ke(j, true); if (j !== kini.value) emit('update:modelValue', props.isi[j][0]); }
function gulir() {
  const i = Math.max(0, Math.min(props.isi.length - 1, Math.round(kotak.value.scrollTop / TINGGI)));
  sorot.value = i; clearTimeout(tunggu);
  tunggu = setTimeout(() => { if (i !== kini.value) emit('update:modelValue', props.isi[i][0]); }, 110);
}
function tekan(e) {
  const n = { ArrowDown: 1, ArrowUp: -1, PageDown: 5, PageUp: -5, Home: -Infinity, End: Infinity }[e.key];
  if (n) { e.preventDefault(); pilih(kini.value + n); }
}
/** Kolom lain bisa mengubah isi kolom ini (31 menjadi 28 hari), jadi letaknya disamakan lagi dengan nilainya. */
watch([kini, () => props.isi.length], () => { sorot.value = kini.value; nextTick(() => { if (kotak.value && Math.round(kotak.value.scrollTop / TINGGI) !== kini.value) ke(kini.value, false); }); });
// letak awalnya baru bisa diatur sesudah lembarnya tampil
onMounted(() => { sorot.value = kini.value; requestAnimationFrame(() => ke(kini.value, false)); });
onBeforeUnmount(() => clearTimeout(tunggu));
</script>

<template>
  <ul ref="kotak" class="flw-gulung" role="listbox" tabindex="0" :aria-label="nama" :aria-activedescendant="`${id}-${kini}`" @scroll.passive="gulir" @keydown="tekan">
    <li v-for="([v, t], i) in isi" :id="`${id}-${i}`" :key="v" role="option" :aria-selected="i === kini" :class="{ sorot: i === sorot }" @click="pilih(i)">{{ t }}</li>
  </ul>
</template>
