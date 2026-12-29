<script setup>
import { computed, ref, toRef } from 'vue';
import FlowGrafik from './FlowGrafik.vue';
import Keterangan from '../Keterangan.vue';
import FlowPilih from './FlowPilih.vue';
import FlowRentang from './FlowRentang.vue';
import FlowSaring from './FlowSaring.vue';
import { brokerUtama, irisan, jumlahkan, kumulatif, saring } from '@/terminal/flow/hitung.mjs';
import { harga, ringkas, tanda, tanggal } from '@/terminal/flow/format.mjs';
import { pakaiSetelan } from './setelan';
import { DERET, HIJAU, KUNING, MERAH, namaBroker, warnaBroker } from './warna';

const props = defineProps({ data: { type: Object, required: true }, akhir: { type: Number, required: true } });
const atur = pakaiSetelan(), satuan = toRef(atur, 'satuan'), lilin = toRef(atur, 'lilin'), dipilih = ref(null), daftar = ref(false), cari = ref('');

const tersaring = s => saring(props.data, s, atur.flow.pasar, atur.flow.investor), sesi = computed(() => tersaring(irisan(props.data.sesi, props.akhir, atur.rentang.flow)));
/** Awalnya tiga net beli dan tiga net jual terbesar sepanjang riwayat, tidak ikut berganti saat rentangnya diubah. */
const utama = brokerUtama(jumlahkan(tersaring(props.data.sesi)), 3);
const ada = computed(() => jumlahkan(tersaring(props.data.sesi.slice(0, props.akhir + 1))));
const deret = computed(() => (dipilih.value ?? utama).filter(k => ada.value.has(k)));
const warna = i => DERET[i % DERET.length];
const semua = computed(() => { const q = cari.value.trim().toLowerCase(); return [...ada.value.keys()].sort().map(k => ({ kode: k, nama: namaBroker(props.data.reg, k) })).filter(b => !q || b.kode.toLowerCase().includes(q) || b.nama.toLowerCase().includes(q)); });
function tukar(k) { dipilih.value = deret.value.includes(k) ? deret.value.filter(x => x !== k) : [...deret.value, k]; }

const grafik = computed(() => {
  // Sumbunya hari bursa, jadi hari yang datanya kosong terlihat sebagai celah.
  const s = sesi.value, posisi = new Map(s.map((x, i) => [x.d, i])), dari = s[0].d, sampai = s.at(-1).d, h = props.data.harga, iH = new Map(h.d.map((d, i) => [d, i]));
  const tgl = [...new Set([...h.d.filter(d => d >= dari && d <= sampai), ...posisi.keys()])].sort(), ambil = a => tgl.map(d => a[iH.get(d)] ?? null);
  const seri = deret.value.map((k, i) => { const v = kumulatif(s, k, satuan.value); return { kode: k, jenis: 'garis', warna: warna(i), tebal: 1.7, data: tgl.map(d => (posisi.has(d) ? v[posisi.get(d)] : null)) }; });
  const ohlc = lilin.value ? [{ jenis: 'lilin', kanan: true, o: ambil(h.o), h: ambil(h.h), l: ambil(h.l), data: ambil(h.c), warna: HIJAU, warnaMinus: MERAH }] : [];
  return { tgl, seri, harga: ohlc[0], kosong: tgl.filter(d => !posisi.has(d)), panel: [{ tinggi: 270, nol: true, tulis: v => ringkas(v), tulisKanan: harga, seri: [...ohlc, ...seri] }] };
});
const baca = i => {
  const g = grafik.value, b = [...g.seri].sort((x, y) => (y.data[i] ?? 0) - (x.data[i] ?? 0));
  const kosong = b.length > 0 && b.every(s => s.data[i] == null);
  return { judul: tanggal(g.tgl[i]), ket: kosong ? 'Garis dibiarkan putus, tidak ditebak.' : '', baris: [...(g.harga ? [{ nama: 'Harga', nilai: harga(g.harga.data[i]), warna: KUNING }] : []), ...(kosong ? [{ nama: 'Data broker', nilai: 'kosong' }] : b.map(s => ({ nama: s.kode, nilai: tanda(s.data[i]), warna: s.warna })))] };
};
</script>

<template>
  <section class="card">
    <div class="chd">
      <div class="t">Broker Flow<Keterangan nama="Broker Flow">
        <p>Garis: jumlah net beli tiap broker sejak awal rentang (sumbu kiri). Naik lebih banyak membeli, turun lebih banyak menjual. Candle: harganya (sumbu kanan). Garis datar berarti harga buka, tertinggi, dan terendah hari itu tidak ada di data, jadi yang tampil hanya penutupannya. Garis broker yang putus, dengan titik kecil di atas tanggalnya, berarti data brokernya kosong hari itu.</p>
        <p>Awalnya tampil tiga net beli dan tiga net jual terbesar sepanjang riwayat. Tekan satu broker untuk menghapusnya, atau Tambah broker untuk memilih yang lain.</p>
        <p>Saringan di sini juga berlaku di Broker Daily Activity, Posisi dan P/L Broker, dan Analisis lanjutan.</p>
      </Keterangan></div>
      <FlowRentang v-model="atur.rentang.flow" nama="Broker Flow" :sesi="data.sesi" :akhir="akhir" />
    </div>
    <div class="flw-alat">
      <FlowSaring :saringan="atur.flow" nama="Broker Flow" />
      <FlowPilih v-model="satuan" label="Satuan" :pilihan="[['nilai', 'Nilai'], ['lot', 'Volume']]" />
    </div>
    <p class="flw-sub">{{ satuan === 'nilai' ? 'Net kumulatif' : 'Lot net kumulatif' }}, {{ sesi.length }} sesi</p>
    <FlowGrafik v-if="sesi.length > 1" :tanggal="grafik.tgl" :panel="grafik.panel" :kosong="grafik.kosong" :baca="baca" label="Net beli kumulatif per broker dan harga" />
    <p v-else class="flw-kosong">Pilih rentang lebih dari satu sesi untuk melihat garisnya.</p>
    <div class="flw-chip">
      <button type="button" :class="{ mati: !lilin }" :aria-pressed="lilin" @click="lilin = !lilin"><i :style="{ background: KUNING }"></i>Harga</button>
      <button v-for="(k, i) in deret" :key="k" type="button" :title="namaBroker(data.reg, k)" :aria-label="`Hapus ${k} dari grafik`" @click="tukar(k)"><i :style="{ background: warna(i) }"></i>{{ k }} <span aria-hidden="true">×</span></button>
      <button type="button" :aria-expanded="daftar" @click="daftar = !daftar">{{ daftar ? 'Selesai' : 'Tambah broker' }}</button>
      <button v-if="dipilih" type="button" @click="dipilih = null">Pilihan awal</button>
    </div>
    <div v-if="daftar" class="flw-daftar">
      <input v-model="cari" type="search" placeholder="Cari kode atau nama broker" aria-label="Cari broker">
      <div><button v-for="b in semua" :key="b.kode" type="button" :aria-pressed="deret.includes(b.kode)" @click="tukar(b.kode)"><b :style="{ color: warnaBroker(data.reg, b.kode) }">{{ b.kode }}</b><span>{{ b.nama }}</span><em v-if="deret.includes(b.kode)">✓</em></button><p v-if="!semua.length" class="flw-kosong">Tidak ada broker yang cocok.</p></div>
    </div>
  </section>
</template>
