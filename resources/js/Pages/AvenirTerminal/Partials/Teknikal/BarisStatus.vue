<script setup>
/** Baris harga di pojok kiri atas grafik: nama, interval, tanggal, OHLC, perubahan, dan volume, sesuai pengaturannya. */
import { computed } from 'vue';
import { teksHarga } from '@/terminal/grafik/bagan.mjs';
import { teksTanggal, teksVolume } from '@/terminal/grafik/pengaturan.mjs';

const props = defineProps({ info: { type: Object, required: true }, tampil: { type: Object, required: true }, kode: { type: String, default: '' }, interval: { type: String, default: '' }, denganRupiah: { type: Boolean, default: false } });
const h = v => teksHarga(v, props.tampil.desimal);
const nama = computed(() => { const n = window.byCode?.get?.(props.kode)?.n; return { kode: [props.kode], nama: [n || props.kode], keduanya: [props.kode, n], mati: [] }[props.tampil.nama].filter(Boolean); });
const tandai = v => (v > 0 ? '+' : v < 0 ? '−' : '');
const beda = computed(() => { const i = props.info; if (i.beda == null) return ''; const p = `${tandai(i.chg)}${Math.abs(i.chg).toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}%`; return props.denganRupiah ? `${tandai(i.beda)}${h(Math.abs(i.beda))} (${p})` : p; });
</script>

<template>
  <div class="gt-ohlc"><b v-if="nama[0]">{{ nama[0] }}</b><i v-if="nama[1]" class="nm">{{ nama[1] }}</i><i v-if="interval && tampil.interval">{{ interval }}</i><i v-if="tampil.tanggal" class="tgl">{{ teksTanggal(info.date, tampil.format, tampil.hari) }}</i>
    <span v-if="tampil.ohlc" :class="info.naik ? 'naik' : 'turun'"><u>O</u>{{ h(info.open) }}<u>H</u>{{ h(info.high) }}<u>L</u>{{ h(info.low) }}<u>C</u>{{ h(info.close) }}</span><em v-if="tampil.beda && beda" :class="info.beda < 0 ? 'turun' : 'naik'">{{ beda }}</em><em v-if="tampil.vol" class="vol"><u>Vol</u>{{ teksVolume(info.vol) }}</em></div>
</template>
