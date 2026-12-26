<script setup>
import { computed, ref } from 'vue';
import FlowInfo from './FlowInfo.vue';
import FlowPilih from './FlowPilih.vue';
import FlowRentang from './FlowRentang.vue';
import FlowSaring from './FlowSaring.vue';
import { aksi, asingResmi, irisan, jumlahkan, netAsing, ringkasan, saring } from '@/terminal/flow/hitung.mjs';
import { harga, persen, rentang, ringkas, tanda } from '@/terminal/flow/format.mjs';
import { NAMA_ASAL, NAMA_GOLONGAN, namaBroker, warnaBroker } from './warna';

const props = defineProps({ data: { type: Object, required: true }, akhir: { type: Number, required: true } });
const emit = defineEmits(['broker']);
const lama = ref(1), bersih = ref(true), semua = ref(false), pilih = ref(null), investor = ref('ALL'), pasar = ref('ALL');

const potongan = computed(() => irisan(props.data.sesi, props.akhir, lama.value));
const m = computed(() => jumlahkan(saring(props.data, potongan.value, pasar.value, investor.value)));
const net = computed(() => ringkasan(m.value, true));
const hasil = computed(() => (bersih.value ? net.value : ringkasan(m.value, false)));
const baris = computed(() => {
  const n = Math.max(hasil.value.beli.length, hasil.value.jual.length), b = semua.value ? n : Math.min(n, 12);
  return { n, isi: Array.from({ length: b }, (_, i) => [hasil.value.beli[i], hasil.value.jual[i]]) };
});
const tindak = computed(() => aksi(net.value.beli, net.value.jual));
const persenAksi = computed(() => Math.round(Math.abs(tindak.value.condong) * 100));
const arah = v => (v > 0 ? 'naik' : v < 0 ? 'turun' : '');
const angka = computed(() => {
  const { beli, jual } = net.value, jml = a => a.reduce((s, x) => s + x.nilai, 0), s = potongan.value, resmi = asingResmi(props.data.harga, s[0].d, s.at(-1).d);
  const asing = netAsing(saring(props.data, s, pasar.value, investor.value), props.data.reg).reduce((a, b) => a + b, 0);
  return [
    { nama: 'Net pembeli terbesar', nilai: beli[0]?.kode ?? '-', warna: beli[0] && warnaBroker(props.data.reg, beli[0].kode), sub: ringkas(beli[0]?.nilai) },
    { nama: 'Net penjual terbesar', nilai: jual[0]?.kode ?? '-', warna: jual[0] && warnaBroker(props.data.reg, jual[0].kode), sub: ringkas(jual[0]?.nilai) },
    { nama: 'Total net beli', nilai: ringkas(jml(beli)), kelas: 'naik', sub: `${beli.length} broker` },
    { nama: 'Total net jual', nilai: ringkas(jml(jual)), kelas: 'turun', sub: `${jual.length} broker` },
    { nama: 'Konsentrasi top 3', nilai: persen(net.value.tigaBeli, 0), sub: 'dari total net beli' },
    { nama: 'Net broker asing', nilai: tanda(asing), kelas: arah(asing), sub: s.length > 1 ? 'rentang ini' : 'sesi ini' },
    { nama: 'Net asing resmi', nilai: resmi == null ? '-' : tanda(resmi), kelas: arah(resmi), sub: 'data bursa' },
    { nama: 'Broker aktif', nilai: String(m.value.size), sub: `${s.length} sesi` },
  ];
});
const info = computed(() => { const r = props.data.reg[pilih.value]; return pilih.value ? { nama: namaBroker(props.data.reg, pilih.value), asal: r ? `${NAMA_ASAL[r.asal] ?? '-'}, ${NAMA_GOLONGAN[r.golongan] ?? '-'}` : '' } : null; });
</script>

<template>
  <section class="card">
    <div class="chd">
      <div class="t">Broker Summary</div>
      <FlowRentang v-model="lama" nama="Broker Summary" :sesi="data.sesi" :akhir="akhir" />
      <FlowInfo nama="Broker Summary">
        <p>Net berarti nilai beli dikurangi nilai jual tiap broker. Gross menampilkan beli dan jual apa adanya, jadi satu broker bisa muncul di dua sisi. Tekan kode broker untuk melihat namanya.</p>
        <p>Avg adalah rata-rata harga beli broker itu di sisi beli, dan rata-rata harga jualnya di sisi jual. Lot minus berarti lot bersihnya berlawanan dengan nilai bersihnya.</p>
        <p>Broker Action membandingkan net beli dan net jual satu, tiga, dan lima broker teratas. Selisih di atas 3% disebut akumulasi atau distribusi, di atas 12% big accumulation atau big distribution.</p>
        <p>Net broker asing dihitung dari broker milik asing. Net asing resmi adalah transaksi investor asing yang diumumkan bursa, jadi keduanya bisa berbeda.</p>
      </FlowInfo>
    </div>
    <div class="flw-alat">
      <FlowSaring v-model:investor="investor" v-model:pasar="pasar" nama="Broker Summary" />
      <FlowPilih v-model="bersih" label="Cara hitung" :pilihan="[[true, 'Net'], [false, 'Gross']]" />
    </div>
    <p class="flw-sub">{{ rentang(potongan[0].d, potongan.at(-1).d) }}, {{ potongan.length }} sesi, total transaksi Rp{{ ringkas(hasil.total) }}</p>
    <template v-if="baris.n">
      <dl class="flw-angka empat">
        <div v-for="a in angka" :key="a.nama"><dt>{{ a.nama }}</dt><dd :class="a.kelas" :style="a.warna ? { color: a.warna } : null">{{ a.nilai }}</dd><small>{{ a.sub }}</small></div>
      </dl>
      <div class="flw-aksi">
        <h4>Broker Action <span>{{ persenAksi ? `condong ${persenAksi}% ke sisi ${tindak.condong > 0 ? 'akumulasi' : 'distribusi'}` : 'seimbang' }}</span></h4>
        <div class="pita" role="img" :aria-label="`Broker Action: ${tindak.nama}`"><i :style="{ left: tindak.letak + '%' }"></i></div>
        <div class="skala"><span>Big dist</span><b :class="tindak.arah > 0 ? 'naik' : tindak.arah < 0 ? 'turun' : ''">{{ tindak.nama }}</b><span>Big acc</span></div>
        <p class="flw-catat">Tiga pembeli teratas {{ ringkas(tindak.beli3) }}, tiga penjual teratas {{ ringkas(tindak.jual3) }}.</p>
      </div>
      <table class="flw-tabel dua">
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
      <div v-if="info" class="flw-broker"><span><b>{{ pilih }}</b> {{ info.nama }}<template v-if="info.asal"> ({{ info.asal }})</template></span><button type="button" class="flw-tombol" @click="emit('broker', pilih)">Lihat aktivitasnya</button></div>
      <button v-if="baris.n > 12" type="button" class="flw-lagi" @click="semua = !semua">{{ semua ? 'Tampilkan 12 teratas' : `Tampilkan semua (${baris.n} baris)` }}</button>
    </template>
    <p v-else class="flw-kosong">Tidak ada transaksi broker {{ pasar === 'NG' ? 'di pasar nego ' : '' }}pada rentang ini.</p>
  </section>
</template>
