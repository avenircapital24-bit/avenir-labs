<script setup>
import { computed, ref, toRef } from 'vue';
import FlowInfo from './FlowInfo.vue';
import FlowPilih from './FlowPilih.vue';
import FlowRentang from './FlowRentang.vue';
import FlowSaring from './FlowSaring.vue';
import { aksi, asingResmi, irisan, jumlahkan, netAsing, ringkasan, saring, tabelBroker } from '@/terminal/flow/hitung.mjs';
import { harga, persen, ringkas, tanda } from '@/terminal/flow/format.mjs';
import { pakaiSetelan } from './setelan';
import { NAMA_ASAL, NAMA_GOLONGAN, namaBroker, warnaBroker } from './warna';

const props = defineProps({ data: { type: Object, required: true }, akhir: { type: Number, required: true } });
const emit = defineEmits(['broker']);
const atur = pakaiSetelan(), { summary } = atur, bersih = toRef(atur, 'net'), semua = ref(false), pilih = ref(null);

const potongan = computed(() => irisan(props.data.sesi, props.akhir, atur.rentang.ringkas));
const tersaring = computed(() => saring(props.data, potongan.value, summary.pasar, summary.investor)), m = computed(() => jumlahkan(tersaring.value));
const net = computed(() => ringkasan(m.value));
const hasil = computed(() => tabelBroker(m.value, bersih.value));
const baris = computed(() => {
  const n = Math.max(hasil.value.beli.length, hasil.value.jual.length), b = semua.value ? n : Math.min(n, 12);
  return { n, isi: Array.from({ length: b }, (_, i) => [hasil.value.beli[i], hasil.value.jual[i]]) };
});
const tindak = computed(() => aksi(net.value.beli, net.value.jual));
const persenAksi = computed(() => Math.round(Math.abs(tindak.value.condong) * 100));
const arah = v => (v > 0 ? 'naik' : v < 0 ? 'turun' : '');
const angka = computed(() => {
  const { beli, jual } = net.value, jml = a => a.reduce((s, x) => s + x.nilai, 0), s = potongan.value, resmi = asingResmi(props.data.harga, s[0].d, s.at(-1).d);
  const asing = netAsing(tersaring.value, props.data.reg).reduce((a, b) => a + b, 0);
  return [
    { nama: 'Net beli terbesar', nilai: beli[0]?.kode ?? '-', warna: beli[0] && warnaBroker(props.data.reg, beli[0].kode), sub: ringkas(beli[0]?.nilai) },
    { nama: 'Net jual terbesar', nilai: jual[0]?.kode ?? '-', warna: jual[0] && warnaBroker(props.data.reg, jual[0].kode), sub: ringkas(jual[0]?.nilai) },
    { nama: 'Net beli', nilai: ringkas(jml(beli)), kelas: 'naik', sub: `${beli.length} broker` },
    { nama: 'Net jual', nilai: ringkas(jml(jual)), kelas: 'turun', sub: `${jual.length} broker` },
    { nama: 'Top 3 net beli', nilai: persen(net.value.tigaBeli, 0), sub: '' },
    { nama: 'Net broker asing', nilai: tanda(asing), kelas: arah(asing), sub: '' },
    { nama: 'Net asing resmi', nilai: resmi == null ? '-' : tanda(resmi), kelas: arah(resmi), sub: '' },
    { nama: 'Broker aktif', nilai: String(m.value.size), sub: '' },
  ];
});
const info = computed(() => { const r = props.data.reg[pilih.value]; return pilih.value ? { nama: namaBroker(props.data.reg, pilih.value), asal: r ? `${NAMA_ASAL[r.asal] ?? '-'}, ${NAMA_GOLONGAN[r.golongan] ?? '-'}` : '' } : null; });
</script>

<template>
  <section class="card">
    <div class="chd">
      <div class="t">Broker Summary</div>
      <FlowRentang v-model="atur.rentang.ringkas" nama="Broker Summary" :sesi="data.sesi" :akhir="akhir" />
      <FlowInfo nama="Broker Summary">
        <p>Net mengurangkan jual dari beli tiap broker. Yang sisa lotnya positif adalah pembeli, yang negatif adalah penjual. Gross menampilkan beli dan jual apa adanya, jadi satu broker bisa muncul di dua sisi. Tekan kode broker untuk melihat namanya.</p>
        <p>Di mode Net, Avg adalah nilai net dibagi lot net, jadi angkanya bisa di luar kisaran harga kalau broker itu banyak membeli sekaligus menjual. Di mode Gross, Avg adalah rata-rata harga transaksinya.</p>
        <p>Broker Action membandingkan net beli dan net jual satu, tiga, dan lima broker teratas. Selisih di atas 3% disebut akumulasi atau distribusi, di atas 12% big accumulation atau big distribution. Persennya menunjukkan seberapa condong. Top 3 net beli adalah porsi tiga pembeli terbesar dari total net beli.</p>
        <p>Net broker asing dihitung dari broker milik asing. Net asing resmi adalah transaksi investor asing yang diumumkan bursa, jadi keduanya bisa berbeda. Saringan di kartu ini juga berlaku di Broker Distribution, dan rentangnya dipakai Net per Golongan, Analisis, dan HHI.</p>
      </FlowInfo>
    </div>
    <div class="flw-alat">
      <FlowSaring :saringan="summary" nama="Broker Summary" />
      <FlowPilih v-model="bersih" label="Cara hitung" :pilihan="[[true, 'Net'], [false, 'Gross']]" />
    </div>
    <p class="flw-sub"><template v-if="potongan.length > 1">{{ potongan.length }} sesi. </template>Total transaksi Rp{{ ringkas(net.total) }}</p>
    <template v-if="baris.n">
      <dl class="flw-ringkas">
        <div v-for="a in angka" :key="a.nama"><dt>{{ a.nama }}</dt><dd :class="a.kelas" :style="a.warna ? { color: a.warna } : null">{{ a.nilai }}</dd><small v-if="a.sub">{{ a.sub }}</small></div>
      </dl>
      <div class="flw-aksi">
        <h4>Broker Action <b :class="tindak.arah > 0 ? 'naik' : tindak.arah < 0 ? 'turun' : ''">{{ tindak.nama }}{{ persenAksi ? ` ${persenAksi}%` : '' }}</b></h4>
        <div class="pita" role="img" :aria-label="`Broker Action: ${tindak.nama}`"><i :style="{ left: tindak.letak + '%' }"></i></div>
        <div class="skala"><span>Big dist</span><span>Top 3 beli {{ ringkas(tindak.beli3) }}, jual {{ ringkas(tindak.jual3) }}</span><span>Big acc</span></div>
      </div>
      <table class="flw-tabel dua">
        <thead><tr><th class="no">#</th><th class="k naik">Beli</th><th>Nilai</th><th>Lot</th><th>Avg</th><th class="no sekat">#</th><th class="k turun">Jual</th><th>Nilai</th><th>Lot</th><th>Avg</th></tr></thead>
        <tbody>
          <tr v-for="(b, i) in baris.isi" :key="i">
            <template v-for="(r, s) in b" :key="s">
              <td class="no" :class="{ sekat: s === 1 }">{{ r ? i + 1 : '' }}</td><td class="k"><button v-if="r" type="button" :style="{ color: warnaBroker(data.reg, r.kode) }" :aria-pressed="pilih === r.kode" @click="pilih = pilih === r.kode ? null : r.kode">{{ r.kode }}</button></td>
              <td :class="s ? 'turun' : 'naik'">{{ r ? ringkas(r.nilai) : '' }}</td><td>{{ r ? ringkas(r.lot) : '' }}</td><td>{{ r ? harga(r.rata) : '' }}</td>
            </template>
          </tr>
        </tbody>
      </table>
      <div v-if="info" class="flw-broker"><span><b>{{ pilih }}</b> {{ info.nama }}<template v-if="info.asal"> ({{ info.asal }})</template></span><button type="button" class="flw-tombol" @click="emit('broker', pilih)">Lihat aktivitasnya</button></div>
      <button v-if="baris.n > 12" type="button" class="flw-lagi" @click="semua = !semua">{{ semua ? 'Tampilkan 12 teratas' : `Tampilkan semua (${baris.n} baris)` }}</button>
    </template>
    <p v-else class="flw-kosong">Tidak ada transaksi broker {{ summary.pasar === 'NG' ? 'di pasar nego ' : '' }}pada rentang ini.</p>
  </section>
</template>
