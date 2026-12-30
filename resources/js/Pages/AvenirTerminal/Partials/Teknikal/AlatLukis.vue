<script setup>
/**
 * Bilah alat lukis: di kiri grafik menurut kelompoknya, dan di HP satu baris di atasnya dengan satu daftar berisi semua alat.
 * Alat yang diberi bintang tampil lebih dulu. Keadaannya milik `pakaiLukis`.
 */
import { computed } from 'vue';
import { ALAT, KELOMPOK } from '@/terminal/grafik/gambar.mjs';
import Ikon from './Ikon.vue';
import { bintang, tukarBintang } from './pakaiBintang';

const props = defineProps({ l: { type: Object, required: true }, hp: { type: Boolean, default: false }, denganIndikator: { type: Boolean, default: false } });
const favorit = computed(() => bintang.alat.filter(a => ALAT[a]));
const depan = computed(() => (props.hp ? favorit.value.slice(0, 3) : []));
/** Di HP semua kelompok jadi satu daftar; di desktop satu tombol untuk satu kelompok. */
const kelompok = computed(() => [...(favorit.value.length ? [['Favorit', favorit.value]] : []), ...KELOMPOK]);
const semua = computed(() => (props.hp ? [['Semua alat', kelompok.value]] : kelompok.value.map(([k, d]) => [k, [[k, d]]])));
const kini = k => { const { l } = props; if (k === 'Semua alat') return l.alat && !depan.value.includes(l.alat) ? l.alat : l.umum; if (k === 'Favorit') return favorit.value.includes(l.terakhir[k]) ? l.terakhir[k] : favorit.value[0]; return l.terakhir[k]; };
const nyala = (k, isi) => (k === 'Favorit' ? props.l.buka === k : isi.some(([, d]) => d.includes(props.l.alat)) && !(props.hp && depan.value.includes(props.l.alat)));
const tekan = (k, isi) => { const { l } = props; l.hapus = false; if (props.hp || (k === 'Favorit' && favorit.value.length > 1)) l.buka = l.buka === k ? null : k; else l.pakai(kini(k), isi[0][0]); };
</script>

<template>
  <div class="gt-alat" role="toolbar" aria-label="Alat lukis">
    <button type="button" :class="{ on: !l.alat }" title="Kursor" aria-label="Kursor" @click="l.lepasAlat()"><Ikon n="kursor" /></button>
    <button v-for="a in depan" :key="a" type="button" :class="{ on: l.alat === a }" :title="ALAT[a]" :aria-label="ALAT[a]" @click="l.pakai(a)"><Ikon :n="a" /></button>
    <div v-for="[k, isi] in semua" :key="k" class="gt-kel">
      <button type="button" :class="{ on: nyala(k, isi), semua: hp }" :title="hp || k === 'Favorit' ? k : ALAT[kini(k)]" :aria-label="hp || k === 'Favorit' ? k : ALAT[kini(k)]" :aria-expanded="hp ? l.buka === k : null" @click="tekan(k, isi)"><Ikon :n="k === 'Favorit' ? 'bintang' : kini(k)" /></button>
      <button v-if="!hp && k !== 'Favorit' && isi[0][1].length > 1" type="button" class="gt-lagi" :aria-label="`Pilihan ${k}`" :aria-expanded="l.buka === k" @click="l.buka = l.buka === k ? null : k"></button>
      <div v-if="l.buka === k" class="gt-menu" :class="{ banyak: hp }">
        <template v-for="[nama, d] in isi" :key="nama"><h4>{{ nama }}</h4>
          <div v-for="a in d" :key="a" class="gt-pil"><button type="button" :class="{ on: l.alat === a }" @click="l.pakai(a, nama)"><Ikon :n="a" /><span>{{ ALAT[a] }}</span></button><button type="button" class="gt-bin" :aria-pressed="bintang.alat.includes(a)" :aria-label="`Favoritkan ${ALAT[a]}`" @click="tukarBintang('alat', a)"><Ikon n="bintang" /></button></div>
        </template>
      </div>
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
