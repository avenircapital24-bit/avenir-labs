<script setup>
/** Papan warna di bawah barisnya: palet, warna sendiri, kepekatan, dan kembali ke bawaan. */
import { computed } from 'vue';
import { gabungWarna, uraiWarna } from '@/terminal/grafik/pengaturan.mjs';

const props = defineProps({ warna: { type: String, required: true }, diganti: { type: Boolean, default: false }, nama: { type: String, required: true } });
const emit = defineEmits(['ganti']);
const PALET = ['#ffffff', '#dfe5e1', '#b8c4bd', '#8d9c94', '#667469', '#47544c', '#2f3b34', '#1b2620', '#101914', '#000000',
  '#fca5a5', '#fdba74', '#fde047', '#bef264', '#86efac', '#5eead4', '#7dd3fc', '#93c5fd', '#c4b5fd', '#f9a8d4',
  '#f87171', '#fb923c', '#e0a940', '#84cc16', '#34d399', '#2fb5a5', '#38bdf8', '#4d9fff', '#a78bfa', '#f472b6',
  '#b91c1c', '#c2410c', '#a16207', '#4d7c0f', '#15803d', '#0f766e', '#0369a1', '#1d4ed8', '#6d28d9', '#be185d'];
const kini = computed(() => uraiWarna(props.warna)), alfa = computed(() => Math.round(kini.value.alfa * 100));
const ambil = hex => emit('ganti', gabungWarna(hex, kini.value.alfa < 0.05 ? 1 : kini.value.alfa));
</script>

<template>
  <div class="pw" role="group" :aria-label="`Warna ${nama}`">
    <div class="pw-palet"><button v-for="c in PALET" :key="c" type="button" :class="{ on: c === kini.hex }" :style="{ background: c }" :aria-label="c" :aria-pressed="c === kini.hex" @click="ambil(c)"></button></div>
    <div class="pw-bawah">
      <label class="pw-sendiri"><i :style="{ background: kini.hex }"></i><span>Warna lain</span><input type="color" :value="kini.hex" :aria-label="`Warna lain untuk ${nama}`" @input="ambil($event.target.value)"></label>
      <label class="pw-alfa"><span>Pekat</span><input type="range" min="0" max="100" step="5" :value="alfa" :aria-label="`Kepekatan ${nama}`" @input="emit('ganti', gabungWarna(kini.hex, $event.target.value / 100))"><output>{{ alfa }}%</output></label>
      <button type="button" class="pw-awal" :disabled="!diganti" @click="emit('ganti', null)">Bawaan</button>
    </div>
  </div>
</template>
