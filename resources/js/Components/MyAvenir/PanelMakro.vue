<script setup>
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import GrafikGaris from './GrafikGaris.vue';
import Keterangan from '@/Pages/AvenirTerminal/Partials/Keterangan.vue';
import { hariBulan, hariKuartal, hariTgl, num } from '@/DataMakro/format';

const props = defineProps({ isi: { type: Object, default: null }, memuat: Boolean, galat: { type: String, default: '' } });
const emit = defineEmits(['ulang']);
const pilih = defineModel({ type: String, default: 'bi' });
const WILAYAH = [['indonesia', 'Indonesia', 'domestik'], ['global', 'Global', 'global']];
const wilayah = computed(() => WILAYAH.find(([k]) => props.isi?.[k].some((x) => x.id === pilih.value)) ?? WILAYAH[0]);
const semua = computed(() => props.isi?.[wilayah.value[0]] ?? []);
const baris = computed(() => semua.value.filter((b) => !b.kosong));
const takAda = computed(() => [['Belum ada di data Avenir', false], ['Gagal dibaca', true]].map(([n, g]) => [n, semua.value.filter((b) => b.kosong && !!b.gagal === g).map((b) => b.nama)]).filter(([, d]) => d.length));
const x = computed(() => semua.value.find((b) => b.id === pilih.value));

const teks = (v) => { const [a, d, z] = x.value.bentuk; return `${v < 0 ? '-' : ''}${a}${num(Math.abs(v), d)}${z}`; };
const label = computed(() => x.value.titik.map(([h]) => ({ bulan: hariBulan, kuartal: hariKuartal, campur: h < 20788 ? hariBulan : hariTgl }[x.value.jarak] ?? hariTgl)(h))); // 20788: 1 Des 2026, sejak itu fed funds harian
// Sama dengan halaman makro: angka harian yang lewat 7 hari ditulis umurnya
const HARI_INI = Math.floor((Date.now() + 7 * 36e5) / 864e5), umur = (b) => { const n = b.jarak === 'hari' && b.titik.length ? HARI_INI - b.titik.at(-1)[0] : 0; return n > 7 ? `, ${n} hari lalu` : ''; };
const sumbuY = (v) => v.toLocaleString('id-ID', { maximumFractionDigits: 2 });
</script>

<template>
  <section aria-labelledby="judul-makro" :aria-busy="memuat">
    <header>
      <h2 id="judul-makro">Makro<Keterangan nama="Makro"><p>Angka yang sama dengan Dashboard Makro. Tiap baris menulis penerbit dan tanggalnya, dan yang belum ada disebut di bawah daftarnya.</p><p>Sebagian data diambil lewat FRED. This product uses the FRED® API but is not endorsed or certified by the Federal Reserve Bank of St. Louis.</p></Keterangan></h2>
      <Link :href="`/dashboard-makro/${wilayah[2]}`">Dashboard Makro</Link>
    </header>
    <p v-if="galat" class="kosong" role="alert">{{ galat }} <button type="button" class="tautan" @click="emit('ulang')">Muat lagi</button></p>
    <p v-else-if="!isi" class="kosong" role="status">Membaca angka makro.</p>
    <template v-if="isi">
      <div class="pilih" role="group" aria-label="Wilayah">
        <button v-for="[k, n] in WILAYAH" :key="k" type="button" :aria-pressed="wilayah[0] === k" @click="pilih = (isi[k].find((b) => !b.kosong) ?? isi[k][0]).id">{{ n }}</button>
      </div>
      <div v-if="x" class="rinci">
        <p v-if="x.kosong" class="kosong">{{ x.nama }}. {{ x.kosong }}</p>
        <template v-else>
          <GrafikGaris v-if="x.titik.length > 1" :key="x.id" :nama="x.nama" :label="label" :waktu="x.titik.map((t) => t[0])" :seri="[{ nama: x.nama, warna: 'var(--brand-accent)', nilai: x.titik.map((t) => t[1]) }]" :format="teks" :sumbu-y="sumbuY" :tangga="x.jarak === 'tangga'" :tinggi="130" />
          <p v-if="x.lalu" class="sumber">Sebelumnya {{ x.lalu.teks }} ({{ x.lalu.per }})</p>
        </template>
      </div>
      <ul v-if="baris.length">
        <li v-for="b in baris" :key="b.id">
          <button type="button" :aria-pressed="b.id === pilih" @click="pilih = b.id">
            <span class="nama">{{ b.nama }}<small>{{ b.sumber }}, {{ b.per }}{{ umur(b) }}</small></span>
            <b>{{ b.teks }}</b>
          </button>
        </li>
      </ul>
      <p v-for="[n, d] in takAda" :key="n" class="sumber">{{ n }}: {{ d.join(', ') }}. <button v-if="n === 'Gagal dibaca'" type="button" class="tautan" :disabled="memuat" @click="emit('ulang')">Muat lagi</button></p>
    </template>
  </section>
</template>

<style scoped>
section { scroll-margin-top: calc(var(--nav) + var(--tab)); }
header a { font-size: 12.5px; color: var(--brand-link); text-decoration: underline; text-underline-offset: 3px; }
.pilih { display: flex; margin-bottom: 10px; }
.pilih button { border-radius: 0; margin-left: -1px; }
.pilih button:first-child { border-radius: 6px 0 0 6px; margin-left: 0; }
.pilih button:last-child { border-radius: 0 6px 6px 0; }
.pilih button[aria-pressed=true] { position: relative; border-color: var(--brand-accent); background: var(--brand-soft); color: var(--brand-accent); font-weight: 700; }
.rinci { margin-bottom: 12px; }
ul { margin: 0 -8px; }
li { border-top: 1px solid var(--brand-border); }
.ma li button { width: 100%; display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 7px 8px; border: 0; border-radius: 0; background: none; font-size: 13px; text-align: left; }
.ma li button[aria-pressed=true] { background: var(--brand-soft); }
.nama { min-width: 0; font-weight: 500; line-height: 1.35; }
.nama small { display: block; margin-top: 1px; font-size: 11.5px; font-weight: 400; color: var(--brand-muted); overflow-wrap: anywhere; }
li b { flex: none; font-weight: 700; white-space: nowrap; }
</style>
