<script setup>
/** Rentang satu kartu: periode siap pakai, atau tanggal mulai dan sampai lewat tombol kalender. Nilainya banyak sesi, 'ytd', atau 'semua'. */
import { computed, inject, ref } from 'vue';
import PilihMenu from '../PilihMenu.vue';
import DialogTanggal from './DialogTanggal.vue';
import { irisan } from '@/terminal/flow/hitung.mjs';
import { rentang, rentangPendek } from '@/terminal/flow/format.mjs';

const props = defineProps({ modelValue: { type: [String, Number], required: true }, nama: { type: String, required: true }, sesi: { type: Array, required: true }, akhir: { type: Number, required: true } });
const emit = defineEmits(['update:modelValue']);
const PERIODE = [[1, 'Harian'], [3, '3 hari'], [5, '5 hari'], [10, '10 hari'], [20, '1 bulan'], [60, '3 bulan'], [120, '6 bulan'], ['ytd', 'Tahun ini'], [250, '1 tahun'], ['semua', 'Semua'], ['sendiri', 'Dari tanggal']];
const gantiAkhir = inject('flow-ganti-akhir', () => {}), atur = ref(false);
const periode = computed(() => (PERIODE.some(p => p[0] === props.modelValue) ? props.modelValue : 'sendiri'));
const hari = computed(() => props.sesi.map(s => s.d)), kini = computed(() => irisan(props.sesi, props.akhir, props.modelValue));
/** Awal rentang kalau ujungnya digeser ke sesi d: banyak sesinya tetap. */
const awal = d => irisan(props.sesi, hari.value.indexOf(d), props.modelValue)[0].d;

function pilih(v) { if (v === 'sendiri') atur.value = true; else emit('update:modelValue', v); }
function terapkan({ mulai, sampai }) {
  if (mulai) emit('update:modelValue', hari.value.indexOf(sampai) - hari.value.indexOf(mulai) + 1);
  if (sampai !== hari.value[props.akhir]) gantiAkhir(sampai);
}
</script>

<template>
  <span class="flw-rentang">
    <PilihMenu :model-value="periode" :pilihan="PERIODE" :nama="`Rentang ${nama}`" @update:model-value="pilih" />
    <button type="button" class="flw-kalender" aria-haspopup="dialog" :aria-label="`Tanggal ${nama}: ${rentang(kini[0].d, kini.at(-1).d)}`" @click="atur = true">
      <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h16v14H4zM4 10.5h16M8 3.5V7M16 3.5V7" /></svg><span>{{ rentangPendek(kini[0].d, kini.at(-1).d) }}</span>
    </button>
    <DialogTanggal v-if="atur" :judul="nama" :hari="hari" :sampai="hari[akhir]" :awal="awal" @pilih="terapkan" @tutup="atur = false" />
  </span>
</template>
