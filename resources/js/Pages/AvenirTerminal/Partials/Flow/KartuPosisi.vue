<script setup>
import { computed, ref } from 'vue';
import FlowInfo from './FlowInfo.vue';
import FlowPilih from './FlowPilih.vue';
import { hargaNilai, hargaPada, posisi, potong } from '@/terminal/flow/hitung.mjs';
import { harga, rentang, ringkas, tanda, tanggal } from '@/terminal/flow/format.mjs';
import { namaBroker, warnaBroker } from './warna';

const props = defineProps({ data: { type: Object, required: true }, akhir: { type: Number, required: true }, terbaru: { type: Boolean, default: true } });
const lama = ref(60), urut = ref('transaksi'), naik = ref(false), semua = ref(false);

const potongan = computed(() => potong(props.data.sesi.slice(Math.max(0, props.akhir - lama.value + 1), props.akhir + 1), props.data.harga));
// Tanpa tanggal pilihan, posisi dinilai pada harga penutupan terakhir walau data brokernya lebih lama.
const nilai = computed(() => { const d = props.data.sesi[props.akhir].d; return props.terbaru ? hargaNilai(props.data.harga, d) : hargaPada(props.data.harga, d); });
const baris = computed(() => {
  const r = posisi(potongan.value.sesi, nilai.value?.c), k = urut.value, a = naik.value ? 1 : -1;
  return r.sort((x, y) => a * ((x[k] ?? -Infinity) - (y[k] ?? -Infinity)) || (x.kode < y.kode ? -1 : 1));
});
const tampil = computed(() => (semua.value ? baris.value : baris.value.slice(0, 10)));
const lamaAda = computed(() => baris.value.some(p => p.lama > 0));
const KOLOM = [['lot', 'Sisa lot'], ['rata', 'Modal'], ['belum', 'Unrealized'], ['realisasi', 'Realized'], ['total', 'Total']];
function atur(k) { if (urut.value === k) { if (naik.value) { urut.value = 'transaksi'; naik.value = false; } else naik.value = true; } else { urut.value = k; naik.value = false; } }
const arah = v => (v > 0 ? 'naik' : v < 0 ? 'turun' : '');
</script>

<template>
  <section class="card">
    <div class="chd">
      <div class="t">Posisi dan P/L Broker</div>
      <FlowInfo nama="Posisi dan P/L Broker">
        <p>Dihitung dari transaksi selama periode saja. Tiap sesi, beli masuk dulu ke persediaan, lalu jual keluar pada rata-rata modal saat itu. Realized adalah hasil jualnya dikurangi modal itu. Unrealized adalah sisa lot dinilai pada harga penutupan.</p>
        <p>Tanda bintang berarti broker itu juga menjual barang yang dibeli sebelum periode ini. Modal barang lama tidak diketahui, jadi tidak ikut dihitung.</p>
        <p>Angkanya gabungan semua nasabah broker itu, bukan satu pemilik, dan belum dikurangi biaya transaksi.</p>
      </FlowInfo>
    </div>
    <div class="flw-alat"><FlowPilih v-model="lama" label="Periode P/L" :pilihan="[[5, '5H'], [10, '10H'], [20, '1B'], [60, '3B'], [120, '6B']]" /></div>
    <p class="flw-sub">{{ rentang(potongan.sesi[0].d, potongan.sesi.at(-1).d) }}, {{ potongan.sesi.length }} sesi<template v-if="nilai">, dinilai di Rp{{ harga(nilai.c) }} (tutup {{ tanggal(nilai.d, false) }})<template v-if="nilai.lompat"> karena basis harga berubah {{ tanggal(nilai.lompat) }} dan data brokernya belum menyusul</template></template><template v-if="potongan.lompat">, dipotong karena basis harganya berubah</template></p>
    <table class="flw-tabel laba">
      <thead><tr><th class="k">Broker</th><th v-for="[k, t] in KOLOM" :key="k" :aria-sort="urut === k ? (naik ? 'ascending' : 'descending') : 'none'"><button type="button" :class="{ on: urut === k }" @click="atur(k)">{{ t }}<span v-if="urut === k">{{ naik ? '▴' : '▾' }}</span></button></th></tr></thead>
      <tbody>
        <tr v-for="p in tampil" :key="p.kode" :title="namaBroker(data.reg, p.kode)">
          <td class="k"><b :style="{ color: warnaBroker(data.reg, p.kode) }">{{ p.kode }}</b><sup v-if="p.lama > 0">*</sup></td>
          <td>{{ p.lot ? ringkas(p.lot) : '0' }}</td><td>{{ harga(p.rata) }}</td>
          <td :class="arah(p.belum)">{{ p.lot ? tanda(p.belum) : '-' }}</td><td :class="arah(p.realisasi)">{{ p.realisasi ? tanda(p.realisasi) : '-' }}</td><td class="tebal" :class="arah(p.total)">{{ p.total ? tanda(p.total) : '-' }}</td>
        </tr>
      </tbody>
    </table>
    <button v-if="baris.length > 10" type="button" class="flw-lagi" @click="semua = !semua">{{ semua ? 'Tampilkan 10 teratas' : `Tampilkan semua (${baris.length} broker)` }}</button>
    <p class="flw-catat">{{ urut === 'transaksi' ? 'Urut dari nilai transaksi terbesar. Tekan judul kolom untuk mengurutkan.' : '' }}<template v-if="lamaAda"> * ikut menjual barang lama yang modalnya tidak diketahui.</template></p>
  </section>
</template>
