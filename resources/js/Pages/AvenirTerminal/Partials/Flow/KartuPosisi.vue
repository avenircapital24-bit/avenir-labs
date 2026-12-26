<script setup>
import { computed, ref } from 'vue';
import FlowInfo from './FlowInfo.vue';
import FlowPilih from './FlowPilih.vue';
import FlowRentang from './FlowRentang.vue';
import { hargaPada, irisan, posisi } from '@/terminal/flow/hitung.mjs';
import { harga, persenTanda, rentang, ringkas, tanda, tanggal } from '@/terminal/flow/format.mjs';
import { namaBroker, warnaBroker } from './warna';

const props = defineProps({ data: { type: Object, required: true }, akhir: { type: Number, required: true }, terbaru: { type: Boolean, default: true } });
const lama = ref(1), mode = ref('total'), semua = ref(false), BANYAK = 15;

const potongan = computed(() => irisan(props.data.sesi, props.akhir, lama.value));
// Tanpa tanggal pilihan, posisi dinilai pada harga penutupan terakhir walau data brokernya lebih lama.
const nilai = computed(() => hargaPada(props.data.harga, props.terbaru ? null : props.data.sesi[props.akhir].d));
const kunci = computed(() => ({ total: 'total', realisasi: 'realisasi', belum: 'belum' })[mode.value]);
const semuaBaris = computed(() => posisi(potongan.value, nilai.value?.c).filter(p => (mode.value === 'realisasi' ? p.terjual > 0 : mode.value === 'belum' ? p.lot > 0 : true)).sort((a, b) => b.transaksi - a.transaksi));
/** Yang tampil dipilih dari nilai transaksinya, lalu diurutkan menurut P/L. */
const baris = computed(() => (semua.value ? [...semuaBaris.value] : semuaBaris.value.slice(0, BANYAK)).sort((a, b) => b[kunci.value] - a[kunci.value] || (a.kode < b.kode ? -1 : 1)));
const lamaAda = computed(() => mode.value !== 'belum' && baris.value.some(p => p.lama > 0));
const arah = v => (v > 0 ? 'naik' : v < 0 ? 'turun' : '');
const selisih = p => (mode.value === 'belum' ? nilai.value.c - p.rata : p.rataJual - p.rataBeli);
const imbal = p => selisih(p) / (mode.value === 'belum' ? p.rata : p.rataBeli);
</script>

<template>
  <section class="card">
    <div class="chd">
      <div class="t">Posisi dan P/L Broker</div>
      <FlowRentang v-model="lama" nama="Posisi dan P/L" :sesi="data.sesi" :akhir="akhir" />
      <FlowInfo nama="Posisi dan P/L Broker">
        <p>Dihitung dari transaksi selama rentang saja. Tiap sesi, beli masuk dulu ke persediaan, lalu jual keluar pada rata-rata modal saat itu. Realized adalah hasil jual dikurangi modal itu. Unrealized adalah sisa lot dinilai pada harga penutupan. Total menjumlahkan keduanya.</p>
        <p>Tanda bintang berarti broker itu juga menjual barang yang dibeli sebelum rentang ini. Modal barang lama tidak diketahui, jadi tidak ikut dihitung.</p>
        <p>Tabel memuat {{ BANYAK }} broker dengan nilai transaksi terbesar, diurutkan menurut P/L. Angkanya gabungan semua nasabah broker itu dan belum dikurangi biaya transaksi.</p>
      </FlowInfo>
    </div>
    <div class="flw-alat"><FlowPilih v-model="mode" label="Jenis P/L" :pilihan="[['total', 'Total'], ['realisasi', 'Realized'], ['belum', 'Unrealized']]" /></div>
    <p v-if="potongan.length > 1 || mode !== 'realisasi'" class="flw-sub"><template v-if="potongan.length > 1">{{ rentang(potongan[0].d, potongan.at(-1).d) }}, {{ potongan.length }} sesi. </template><template v-if="nilai && mode !== 'realisasi'">Dinilai di {{ harga(nilai.c) }}, penutupan {{ tanggal(nilai.d, false) }}</template></p>
    <div v-if="baris.length" class="flw-geserkan">
      <table v-if="mode === 'total'" class="flw-tabel laba penuh">
        <thead><tr><th class="k">Broker</th><th>Sisa lot</th><th>Avg buy</th><th>Lot terjual</th><th>Avg sell</th><th>Realized</th><th>Un&shy;realized</th><th>Total</th></tr></thead>
        <tbody><tr v-for="p in baris" :key="p.kode" :title="namaBroker(data.reg, p.kode)">
          <td class="k"><b :style="{ color: warnaBroker(data.reg, p.kode) }">{{ p.kode }}</b><sup v-if="p.lama > 0">*</sup></td>
          <td>{{ p.lot ? ringkas(p.lot) : '-' }}</td><td>{{ harga(p.rata) }}</td><td>{{ p.terjual ? ringkas(p.terjual) : '-' }}</td><td>{{ harga(p.rataJual) }}</td>
          <td :class="arah(p.realisasi)">{{ p.terjual ? tanda(p.realisasi) : '-' }}</td><td :class="arah(p.belum)">{{ p.lot ? tanda(p.belum) : '-' }}</td><td class="tebal" :class="arah(p.total)">{{ p.lot || p.terjual ? tanda(p.total) : '-' }}</td>
        </tr></tbody>
      </table>
      <table v-else class="flw-tabel laba">
        <thead><tr><th class="k">Broker</th><th>Lot</th><th>Avg buy</th><th>{{ mode === 'belum' ? 'Harga akhir' : 'Avg sell' }}</th><th>Selisih</th><th>{{ mode === 'belum' ? 'Unrealized' : 'Realized' }}</th><th>Return</th></tr></thead>
        <tbody><tr v-for="p in baris" :key="p.kode" :title="namaBroker(data.reg, p.kode)">
          <td class="k"><b :style="{ color: warnaBroker(data.reg, p.kode) }">{{ p.kode }}</b><sup v-if="mode === 'realisasi' && p.lama > 0">*</sup></td>
          <td>{{ ringkas(mode === 'belum' ? p.lot : p.terjual) }}</td><td>{{ harga(mode === 'belum' ? p.rata : p.rataBeli) }}</td><td>{{ harga(mode === 'belum' ? nilai.c : p.rataJual) }}</td>
          <td :class="arah(selisih(p))">{{ selisih(p) > 0 ? '+' : '' }}{{ ringkas(Math.round(selisih(p))) }}</td><td class="tebal" :class="arah(p[kunci])">{{ tanda(p[kunci]) }}</td><td :class="arah(imbal(p))">{{ persenTanda(imbal(p)) }}</td>
        </tr></tbody>
      </table>
    </div>
    <p v-else class="flw-kosong">{{ mode === 'belum' ? 'Tidak ada broker yang masih memegang sisa lot pada rentang ini.' : 'Tidak ada lot yang dibeli lalu dijual pada rentang ini.' }}</p>
    <button v-if="semuaBaris.length > BANYAK" type="button" class="flw-lagi" @click="semua = !semua">{{ semua ? `Tampilkan ${BANYAK} teraktif` : `Tampilkan semua (${semuaBaris.length} broker)` }}</button>
    <p v-if="lamaAda" class="flw-catat">* ikut menjual barang lama, modalnya tidak diketahui.</p>
  </section>
</template>
