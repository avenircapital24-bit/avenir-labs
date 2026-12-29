<script setup>
/** Bilah alat lukis: di kiri grafik, dan di HP satu baris di atasnya. Keadaannya milik `pakaiLukis`. */
import { ALAT, KELOMPOK } from '@/terminal/grafik/gambar.mjs';
import Ikon from './Ikon.vue';

defineProps({ l: { type: Object, required: true }, hp: { type: Boolean, default: false }, denganIndikator: { type: Boolean, default: false } });
</script>

<template>
  <div class="gt-alat" role="toolbar" aria-label="Alat lukis">
    <button type="button" :class="{ on: !l.alat }" title="Kursor" aria-label="Kursor" @click="l.lepasAlat()"><Ikon n="kursor" /></button>
    <div v-for="[k, d] in KELOMPOK" :key="k" class="gt-kel">
      <button type="button" :class="{ on: d.includes(l.alat) }" :title="ALAT[l.terakhir[k]]" :aria-label="ALAT[l.terakhir[k]]" @click="hp && d.length > 1 && !d.includes(l.alat) ? (l.buka = l.buka === k ? null : k) : l.pakai(l.terakhir[k], k)"><Ikon :n="l.terakhir[k]" /></button>
      <button v-if="d.length > 1" type="button" class="gt-lagi" :aria-label="`Pilihan ${k}`" :aria-expanded="l.buka === k" @click="l.buka = l.buka === k ? null : k"></button>
      <div v-if="l.buka === k" class="gt-menu"><h4>{{ k }}</h4><button v-for="a in d" :key="a" type="button" :class="{ on: l.alat === a }" @click="l.pakai(a, k)"><Ikon :n="a" />{{ ALAT[a] }}</button></div>
    </div>
    <hr>
    <button type="button" :class="{ on: l.atur.magnet }" :aria-pressed="l.atur.magnet" title="Magnet: titik menempel ke harga candle" aria-label="Magnet" @click="l.tukar('magnet')"><Ikon n="magnet" /></button>
    <button type="button" :class="{ on: l.atur.tetap }" :aria-pressed="l.atur.tetap" title="Tetap memakai alat yang sama" aria-label="Tetap memakai alat yang sama" @click="l.tukar('tetap')"><Ikon n="tetap" /></button>
    <button type="button" :class="{ on: l.kunci }" :aria-pressed="l.kunci" title="Kunci semua gambar" aria-label="Kunci semua gambar" @click="l.tukarKunci()"><Ikon :n="l.kunci ? 'kunci' : 'buka'" /></button>
    <button type="button" :class="{ on: l.sembunyi }" :aria-pressed="l.sembunyi" title="Sembunyikan semua gambar" aria-label="Sembunyikan semua gambar" @click="l.tukarSembunyi()"><Ikon :n="l.sembunyi ? 'tutupMata' : 'mata'" /></button>
    <div class="gt-kel">
      <button type="button" title="Hapus semua" aria-label="Hapus semua" :aria-expanded="l.hapus" @click="l.hapus = !l.hapus; l.buka = null"><Ikon n="hapus" /></button>
      <div v-if="l.hapus" class="gt-menu bawah"><button type="button" @click="l.bersihkan('gambar')">Hapus semua gambar</button><template v-if="denganIndikator"><button type="button" @click="l.bersihkan('ind')">Hapus semua indikator</button><button type="button" @click="l.bersihkan('semua')">Hapus gambar dan indikator</button></template></div>
    </div>
  </div>
</template>
