<script setup>
import { computed, ref, toRef } from 'vue';
import FlowInfo from './FlowInfo.vue';
import FlowPilih from './FlowPilih.vue';
import FlowRentang from './FlowRentang.vue';
import FlowTersaring from './FlowTersaring.vue';
import { hargaPada, irisan, posisi, saring } from '@/terminal/flow/hitung.mjs';
import { harga, persenTanda, ringkas, tanda, tanggal } from '@/terminal/flow/format.mjs';
import { pakaiSetelan } from './setelan';
import { namaBroker, warnaBroker } from './warna';

const props = defineProps({ data: { type: Object, required: true }, akhir: { type: Number, required: true }, terbaru: { type: Boolean, default: true } });
const atur = pakaiSetelan(), mode = toRef(atur, 'laba'), semua = ref(false), BANYAK = 15;

const potongan = computed(() => saring(props.data, irisan(props.data.sesi, props.akhir, atur.rentang.posisi), atur.flow.pasar, atur.flow.investor));
// Tanpa tanggal pilihan, posisi dinilai pada harga penutupan terakhir walau data brokernya lebih lama.
const nilai = computed(() => hargaPada(props.data.harga, props.terbaru ? null : props.data.sesi[props.akhir].d));
const kunci = computed(() => ({ total: 'total', realisasi: 'realisasi', belum: 'belum' })[mode.value]);
const semuaBaris = computed(() => posisi(potongan.value, nilai.value?.c).filter(p => (mode.value === 'realisasi' ? p.terjual > 0 : mode.value === 'belum' ? p.lot > 0 : true)).sort((a, b) => b.transaksi - a.transaksi));
/** Yang tampil dipilih dari nilai transaksinya, lalu diurutkan menurut P/L. */
const baris = computed(() => (semua.value ? [...semuaBaris.value] : semuaBaris.value.slice(0, BANYAK)).sort((a, b) => b[kunci.value] - a[kunci.value] || (a.kode < b.kode ? -1 : 1)));
/** Broker yang menjual lebih banyak daripada yang dibeli selama rentang. */
const lama = computed(() => (mode.value === 'belum' ? [] : baris.value).filter(p => p.lama > 0)), rinci = ref(false);
const arah = v => (v > 0 ? 'naik' : v < 0 ? 'turun' : '');
const selisih = p => (mode.value === 'belum' ? nilai.value.c : p.rataJual) - p.rataBeli;
const imbal = p => selisih(p) / p.rataBeli;
</script>

<template>
  <section class="card">
    <div class="chd">
      <div class="t">Posisi dan P/L Broker</div>
      <FlowRentang v-model="atur.rentang.posisi" nama="Posisi dan P/L" :sesi="data.sesi" :akhir="akhir" />
      <FlowInfo nama="Posisi dan P/L Broker">
        <p>Dihitung dari transaksi beli dan jual sepanjang rentang, selaras dengan Broker Summary. Avg buy dan Avg sell adalah rata-rata harga beli dan harga jual sepanjang rentang itu.</p>
        <p>Realized adalah (Avg sell − Avg buy) × lot terjual. Unrealized adalah sisa lot dinilai pada harga penutupan, dikurangi Avg buy. Total menjumlahkan keduanya.</p>
        <p>Tanda bintang berarti broker itu menjual lebih banyak daripada yang dibeli selama rentang ini. Kelebihannya adalah barang lama yang modalnya tidak diketahui, jadi tidak ikut dihitung.</p>
        <p>Tabel memuat {{ BANYAK }} broker dengan nilai transaksi terbesar, diurutkan menurut P/L. Angkanya gabungan semua nasabah broker itu dan belum dikurangi biaya transaksi. Saringan broker dan pasar di Broker Flow ikut berlaku di sini.</p>
        <p>Sumber: basis data Avenir, data broker sampai {{ tanggal(data.sesi.at(-1).d) }}.</p>
      </FlowInfo>
    </div>
    <div class="flw-alat"><FlowPilih v-model="mode" label="Jenis P/L" :pilihan="[['total', 'Total'], ['realisasi', 'Realized'], ['belum', 'Unrealized']]" /></div>
    <FlowTersaring :saringan="atur.flow" dari="Broker Flow" />
    <p v-if="potongan.length > 1 || mode !== 'realisasi'" class="flw-sub"><template v-if="potongan.length > 1">{{ potongan.length }} sesi. </template><template v-if="nilai && mode !== 'realisasi'">Dinilai di {{ harga(nilai.c) }}, penutupan {{ tanggal(nilai.d, false) }}</template></p>
    <div v-if="baris.length" class="flw-geserkan">
      <table v-if="mode === 'total'" class="flw-tabel laba penuh">
        <thead><tr><th class="k">Broker</th><th>Sisa lot</th><th>Avg buy</th><th>Lot terjual</th><th>Avg sell</th><th>Realized</th><th>Un&shy;realized</th><th>Total</th></tr></thead>
        <tbody><tr v-for="p in baris" :key="p.kode" :title="namaBroker(data.reg, p.kode)">
          <td class="k"><b :style="{ color: warnaBroker(data.reg, p.kode) }">{{ p.kode }}</b><sup v-if="p.lama > 0">*</sup></td>
          <td>{{ p.lot ? ringkas(p.lot) : '-' }}</td><td>{{ p.lot ? harga(p.rataBeli) : '-' }}</td><td>{{ p.terjual ? ringkas(p.terjual) : '-' }}</td><td>{{ p.terjual ? harga(p.rataJual) : '-' }}</td>
          <td :class="arah(p.realisasi)">{{ p.terjual ? tanda(p.realisasi) : '-' }}</td><td :class="arah(p.belum)">{{ p.lot ? tanda(p.belum) : '-' }}</td><td class="tebal" :class="arah(p.total)">{{ tanda(p.total) }}</td>
        </tr></tbody>
      </table>
      <table v-else class="flw-tabel laba">
        <thead><tr><th class="k">Broker</th><th>Lot</th><th>Avg buy</th><th>{{ mode === 'belum' ? 'Harga akhir' : 'Avg sell' }}</th><th>Selisih</th><th>{{ mode === 'belum' ? 'Unrealized' : 'Realized' }}</th><th>Return</th></tr></thead>
        <tbody><tr v-for="p in baris" :key="p.kode" :title="namaBroker(data.reg, p.kode)">
          <td class="k"><b :style="{ color: warnaBroker(data.reg, p.kode) }">{{ p.kode }}</b><sup v-if="mode === 'realisasi' && p.lama > 0">*</sup></td>
          <td>{{ ringkas(mode === 'belum' ? p.lot : p.terjual) }}</td><td>{{ harga(p.rataBeli) }}</td><td>{{ harga(mode === 'belum' ? nilai.c : p.rataJual) }}</td>
          <td :class="arah(selisih(p))">{{ selisih(p) > 0 ? '+' : '' }}{{ ringkas(Math.round(selisih(p))) }}</td><td class="tebal" :class="arah(p[kunci])">{{ tanda(p[kunci]) }}</td><td :class="arah(imbal(p))">{{ persenTanda(imbal(p)) }}</td>
        </tr></tbody>
      </table>
    </div>
    <p v-else class="flw-kosong">{{ mode === 'belum' ? 'Tidak ada broker yang masih memegang sisa lot pada rentang ini.' : 'Tidak ada lot yang dibeli lalu dijual pada rentang ini.' }}</p>
    <button v-if="semuaBaris.length > BANYAK" type="button" class="flw-lagi" @click="semua = !semua">{{ semua ? `Tampilkan ${BANYAK} teraktif` : `Tampilkan semua (${semuaBaris.length} broker)` }}</button>
    <p v-if="lama.length" class="flw-catat">* {{ lama.length }} broker ikut menjual {{ ringkas(lama.reduce((s, p) => s + p.lama, 0)) }} lot barang lama. <button type="button" class="flw-buka" :aria-expanded="rinci" @click="rinci = !rinci">{{ rinci ? 'Tutup' : 'Rincian' }}</button><template v-if="rinci"><br><span v-for="(p, i) in lama" :key="p.kode">{{ i ? ', ' : '' }}{{ p.kode }} {{ ringkas(p.lama) }}</span></template></p>
  </section>
</template>
