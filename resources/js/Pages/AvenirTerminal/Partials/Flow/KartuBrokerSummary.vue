<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import FlowInfo from './FlowInfo.vue';
import FlowPilih from './FlowPilih.vue';
import { jumlahkan, potong, ringkasan } from '@/terminal/flow/hitung.mjs';
import { harga, persen, rentang, ringkas, tanggal } from '@/terminal/flow/format.mjs';
import { ASAL, NAMA_ASAL, NAMA_GOLONGAN, namaBroker, warnaBroker } from './warna';
import { sebaran } from './sebaran';

const props = defineProps({ data: { type: Object, required: true }, akhir: { type: Number, required: true } });
const emit = defineEmits(['broker']);
const lama = ref(1), bersih = ref(true), tampil = ref('tabel'), semua = ref(false), pilih = ref(null);

const kotak = ref(null), lebar = ref(320);
let pengamat = null;
onMounted(() => { pengamat = new ResizeObserver(([e]) => { const w = Math.round(e.contentRect.width); if (w > 0) lebar.value = w; }); pengamat.observe(kotak.value); });
onBeforeUnmount(() => pengamat?.disconnect());

const potongan = computed(() => potong(props.data.sesi.slice(Math.max(0, props.akhir - lama.value + 1), props.akhir + 1), props.data.harga));
const hasil = computed(() => ringkasan(jumlahkan(potongan.value.sesi), bersih.value));
const baris = computed(() => {
  const n = Math.max(hasil.value.beli.length, hasil.value.jual.length), m = semua.value ? n : Math.min(n, 10);
  return { n, isi: Array.from({ length: m }, (_, i) => [hasil.value.beli[i], hasil.value.jual[i]]) };
});
const sankey = computed(() => { const r = ringkasan(jumlahkan(potongan.value.sesi), true); return sebaran(r.beli, r.jual, lebar.value); });
const periode = computed(() => rentang(potongan.value.sesi[0].d, potongan.value.sesi.at(-1).d));
const asalAda = computed(() => Object.keys(ASAL).map(a => [NAMA_ASAL[a], ASAL[a]]));
const info = computed(() => { const r = props.data.reg[pilih.value]; return pilih.value ? { nama: namaBroker(props.data.reg, pilih.value), asal: r ? `${NAMA_ASAL[r.asal] ?? '-'}, ${NAMA_GOLONGAN[r.golongan] ?? '-'}` : '' } : null; });
</script>

<template>
  <section class="card">
    <div class="chd">
      <div class="t">Broker Summary</div>
      <FlowInfo nama="Broker Summary">
        <p>Net berarti nilai beli dikurangi nilai jual tiap broker. Gross menampilkan beli dan jual apa adanya, jadi satu broker bisa muncul di dua sisi.</p>
        <p>Avg adalah rata-rata harga beli broker itu di sisi beli, dan rata-rata harga jualnya di sisi jual. Lot minus berarti lot bersihnya berlawanan dengan nilai bersihnya.</p>
        <p>Pada sebaran, pasangan pembeli dan penjual adalah perkiraan. Bursa tidak membuka siapa bertransaksi dengan siapa.</p>
      </FlowInfo>
    </div>
    <div class="flw-alat">
      <FlowPilih v-model="lama" label="Periode Broker Summary" :pilihan="[[1, 'Harian'], [5, '5H'], [10, '10H'], [20, '1B'], [60, '3B']]" />
      <FlowPilih v-model="tampil" label="Tampilan Broker Summary" :pilihan="[['tabel', 'Tabel'], ['sebaran', 'Sebaran']]" />
      <FlowPilih v-if="tampil === 'tabel'" v-model="bersih" label="Cara hitung" :pilihan="[[true, 'Net'], [false, 'Gross']]" />
    </div>
    <p class="flw-sub">{{ periode }}, {{ potongan.sesi.length }} sesi, total transaksi Rp{{ ringkas(hasil.total) }}<template v-if="potongan.lompat">. Dihitung sejak {{ tanggal(potongan.lompat) }} karena basis harganya berubah</template></p>
    <div ref="kotak">
      <template v-if="tampil === 'tabel'">
        <table v-if="baris.n" class="flw-tabel dua">
          <thead><tr><th class="k naik">Beli</th><th>Nilai</th><th>Lot</th><th>Avg</th><th class="k turun sekat">Jual</th><th>Nilai</th><th>Lot</th><th>Avg</th></tr></thead>
          <tbody>
            <tr v-for="(b, i) in baris.isi" :key="i">
              <template v-for="(r, s) in b" :key="s">
                <td class="k" :class="{ sekat: s === 1 }"><button v-if="r" type="button" :style="{ color: warnaBroker(data.reg, r.kode) }" :aria-pressed="pilih === r.kode" @click="pilih = pilih === r.kode ? null : r.kode">{{ r.kode }}</button></td>
                <td :class="s ? 'turun' : 'naik'">{{ r ? ringkas(r.nilai) : '' }}</td><td>{{ r ? ringkas(r.lot) : '' }}</td><td>{{ r ? harga(r.rata) : '' }}</td>
              </template>
            </tr>
          </tbody>
        </table>
        <p v-else class="flw-kosong">Tidak ada transaksi broker pada periode ini.</p>
        <div v-if="info" class="flw-broker"><span><b>{{ pilih }}</b> {{ info.nama }}<template v-if="info.asal"> ({{ info.asal }})</template></span><button type="button" class="flw-tombol" @click="emit('broker', pilih)">Lihat aktivitasnya</button></div>
        <button v-if="baris.n > 10" type="button" class="flw-lagi" @click="semua = !semua">{{ semua ? 'Tampilkan 10 teratas' : `Tampilkan semua (${baris.n} baris)` }}</button>
        <p v-if="hasil.tigaBeli != null && hasil.tigaJual != null" class="flw-catat">Tiga teratas memegang {{ persen(hasil.tigaBeli, 0) }} dari {{ bersih ? 'net beli' : 'nilai beli' }} dan {{ persen(hasil.tigaJual, 0) }} dari {{ bersih ? 'net jual' : 'nilai jual' }}.</p>
      </template>
      <template v-else-if="sankey">
        <div class="flw-sebar-kepala"><span class="naik">Net beli</span><span class="turun">Net jual</span></div>
        <div class="fl-skwrap" :style="{ height: sankey.tinggi + 'px' }">
          <svg class="fl-sankey" :viewBox="`0 0 ${lebar} ${sankey.tinggi}`" preserveAspectRatio="none" :style="{ height: sankey.tinggi + 'px' }" role="img" aria-label="Sebaran net beli dan net jual broker, delapan terbesar tiap sisi">
            <defs><linearGradient v-for="(p, i) in sankey.pita" :id="'flwp' + i" :key="i" x1="0" x2="1"><stop offset="0" :stop-color="warnaBroker(data.reg, p.dari)" stop-opacity=".55" /><stop offset="1" :stop-color="warnaBroker(data.reg, p.ke)" stop-opacity=".55" /></linearGradient></defs>
            <path v-for="(p, i) in sankey.pita" :key="'p' + i" :d="p.d" :fill="`url(#flwp${i})`" />
            <rect v-for="b in [...sankey.kiri, ...sankey.kanan]" :key="b.kode" :x="b.x" :y="b.y" :width="sankey.tebal" :height="b.t" rx="2" :fill="warnaBroker(data.reg, b.kode)" />
          </svg>
          <template v-for="[sisi, isi] in [['l', sankey.kiri], ['r', sankey.kanan]]" :key="sisi">
            <div v-for="b in isi.filter(x => x.t >= 11)" :key="b.kode" class="fl-sklab" :class="sisi" :style="{ top: b.y + b.t / 2 + 'px', color: warnaBroker(data.reg, b.kode) }"><b>{{ b.kode }}</b><span v-if="b.t >= 24">{{ ringkas(b.nilai) }}</span></div>
          </template>
        </div>
        <p class="flw-catat">Delapan net beli dan net jual terbesar. Pasangannya perkiraan.</p>
      </template>
      <p v-else class="flw-kosong">Tidak ada net beli atau net jual pada periode ini.</p>
    </div>
    <div class="flw-legenda"><span v-for="[t, w] in asalAda" :key="t"><i :style="{ background: w }"></i>{{ t }}</span></div>
  </section>
</template>
