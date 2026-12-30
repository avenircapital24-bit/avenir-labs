<script setup>
/** Warna, tebal, dan kunci gambar yang terpilih, dan isian untuk alat Teks. */
import { nextTick, ref, watch } from 'vue';
import Ikon from './Ikon.vue';

const props = defineProps({ l: { type: Object, required: true } });
const WARNA = ['#e0a940', '#4d9fff', '#22c98d', '#ff5c72', '#b794f6', '#4dd0e1', '#ff9f43', '#9aa5b1'], isian = ref(null);
watch(() => props.l.teks, t => { if (t) nextTick(() => { isian.value?.focus({ preventScroll: true }); isian.value?.select(); }); });
</script>

<template>
  <div v-if="l.pilih" class="gt-lepas" role="toolbar" aria-label="Atur gambar terpilih">
    <template v-if="!l.pilih.lock && !l.kunci">
      <button v-for="c in WARNA" :key="c" type="button" class="w" :class="{ on: l.pilih.color === c }" :style="{ '--w': c }" :aria-label="`Warna ${c}`" @click="l.ubah({ color: c })"></button>
      <button type="button" :title="`Tebal ${l.pilih.w}`" :aria-label="`Tebal garis ${l.pilih.w}, ketuk untuk mengganti`" @click="l.ubah({ w: l.pilih.w % 4 + 1 })"><i class="tebal" :style="{ height: `${l.pilih.w}px` }"></i></button>
      <button v-if="l.pilih.type === 'text'" type="button" title="Ubah tulisan" aria-label="Ubah tulisan" @click="l.ubahTeks()"><Ikon n="text" /></button>
    </template>
    <button type="button" :class="{ on: l.pilih.lock }" :title="l.pilih.lock ? 'Buka kunci' : 'Kunci gambar'" :aria-label="l.pilih.lock ? 'Buka kunci gambar' : 'Kunci gambar'" @click="l.ubah({ lock: !l.pilih.lock })"><Ikon :n="l.pilih.lock ? 'kunci' : 'buka'" /></button>
    <button v-if="!l.pilih.lock && !l.kunci" type="button" title="Hapus gambar" aria-label="Hapus gambar" @click="l.hapusPilihan()"><Ikon n="hapus" /></button>
  </div>
  <div v-if="l.sambung" class="gt-lepas" role="toolbar" aria-label="Garis banyak titik"><span class="gt-ajak">{{ l.sambung < 2 ? 'Ketuk titik berikutnya' : `${l.sambung} titik` }}</span><button v-if="l.sambung > 1" type="button" class="gt-usai" @click="l.selesaiSambung()">Selesai</button></div>
  <form v-if="l.teks" class="gt-isian" @mousedown.self.prevent :style="{ left: `${Math.max(4, l.teks.x)}px`, top: `${l.teks.y > 60 ? l.teks.y - 54 : l.teks.y + 14}px` }" @submit.prevent="l.tutupTeks(true)"><input ref="isian" v-model="l.teks.isi" maxlength="200" placeholder="Tulis catatan" aria-label="Tulisan di grafik" @keydown.esc.stop="l.tutupTeks(false)"><button type="submit">Pasang</button></form>
</template>
