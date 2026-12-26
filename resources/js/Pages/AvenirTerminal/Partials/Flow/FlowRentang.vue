<script setup>
/** Pilihan rentang, sama di semua kartu Flow. Ujungnya selalu tanggal yang dipilih di atas halaman. */
import { ref } from 'vue';
const props = defineProps({ modelValue: { type: [String, Number], required: true }, nama: { type: String, required: true }, sesi: { type: Array, required: true }, akhir: { type: Number, required: true } });
const emit = defineEmits(['update:modelValue']);
const PILIHAN = [[1, 'Harian'], [3, '3 hari'], [5, '5 hari'], [10, '10 hari'], [20, '1 bulan'], [60, '3 bulan'], [120, '6 bulan'], ['ytd', 'Tahun ini'], [250, '1 tahun'], ['semua', 'Semua']];
const sendiri = ref(typeof props.modelValue === 'string' && props.modelValue.length === 10);
function pilih(e) {
  const v = e.target.value;
  sendiri.value = v === 'sendiri';
  emit('update:modelValue', sendiri.value ? props.sesi[Math.max(0, props.akhir - 19)].d : /^\d+$/.test(v) ? Number(v) : v);
}
</script>

<template>
  <span class="flw-rentang">
    <select :value="sendiri ? 'sendiri' : modelValue" :aria-label="`Rentang ${nama}`" @change="pilih">
      <option v-for="[v, t] in PILIHAN" :key="v" :value="v">{{ t }}</option><option value="sendiri">Dari tanggal</option>
    </select>
    <input v-if="sendiri" type="date" :aria-label="`Tanggal awal ${nama}`" :value="modelValue" :min="sesi[0].d" :max="sesi[akhir].d" @change="$event.target.value && emit('update:modelValue', $event.target.value)">
  </span>
</template>
