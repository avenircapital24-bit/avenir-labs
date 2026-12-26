<script setup>
import { computed, ref } from 'vue';
import FlowGrafik from './FlowGrafik.vue';
import FlowInfo from './FlowInfo.vue';
import FlowPilih from './FlowPilih.vue';
import { asing, golongan, jumlahkan } from '@/terminal/flow/hitung.mjs';
import { persen, rentang, ringkas, tanda, tanggal } from '@/terminal/flow/format.mjs';
import { HIJAU, KUNING, MERAH } from './warna';

const props = defineProps({ data: { type: Object, required: true }, akhir: { type: Number, required: true }, terbaru: { type: Boolean, default: true } });
const lama = ref(60);

const sampai = computed(() => { const d = props.data.sesi[props.akhir]?.d, h = props.data.harga.d.at(-1); return props.terbaru || !d ? h ?? d : d; });
const deret = computed(() => { const d = props.data.harga.d.filter(x => x <= sampai.value).slice(-lama.value); return d.length ? asing(props.data.harga, d[0], sampai.value) : []; });
const ada = computed(() => deret.value.filter(x => x.net != null));
const total = computed(() => ada.value.at(-1)?.kum ?? null);
const porsi = computed(() => (ada.value.length ? ada.value.reduce((s, x) => s + x.porsi, 0) / ada.value.length : null));
const beli = computed(() => ada.value.filter(x => x.net > 0).length);
const panel = computed(() => [
  { nama: 'Net asing harian', tinggi: 110, nol: true, tulis: v => ringkas(v), seri: [{ jenis: 'batang', data: deret.value.map(x => x.net), warna: HIJAU, warnaMinus: MERAH }] },
  { nama: 'Kumulatif', tinggi: 100, nol: true, tulis: v => ringkas(v), seri: [{ jenis: 'garis', data: deret.value.map(x => x.kum), warna: KUNING, tebal: 1.8 }] },
]);
const baca = i => { const x = deret.value[i]; return { judul: tanggal(x.d), baris: x.net == null ? [{ nama: 'Data asing', nilai: 'kosong' }] : [{ nama: 'Net asing', nilai: tanda(x.net), warna: x.net >= 0 ? HIJAU : MERAH }, { nama: 'Kumulatif', nilai: tanda(x.kum), warna: KUNING }, { nama: 'Porsi asing', nilai: persen(x.porsi, 0) }] }; };

const sesi = computed(() => (props.akhir < 0 ? [] : props.data.sesi.slice(Math.max(0, props.akhir - lama.value + 1), props.akhir + 1)));
const kelompok = computed(() => {
  if (!sesi.value.length) return null;
  const g = golongan(jumlahkan(sesi.value), props.data.reg), isi = [['Institusi', g.institusi], ['Ritel', g.ritel], ['Campuran', g.campuran]];
  return { isi, besar: Math.max(1, ...isi.map(x => Math.abs(x[1]))), periode: `${rentang(sesi.value[0].d, sesi.value.at(-1).d)}, ${sesi.value.length} sesi` };
});
const arah = v => (v > 0 ? 'naik' : v < 0 ? 'turun' : '');
</script>

<template>
  <section class="card">
    <div class="chd">
      <div class="t">Asing dan Golongan Broker</div>
      <FlowInfo nama="Asing dan Golongan Broker">
        <p>Arus asing memakai data resmi bursa, yaitu lembar yang dibeli dan dijual investor asing, dikalikan harga rata-rata hari itu. Broker milik asing tidak sama dengan investor asing, jadi keduanya tidak dicampur.</p>
        <p>Golongan broker dilihat dari nasabah utamanya: institusi, ritel, atau campuran. Ini penggolongan broker, bukan data per investor. Jumlah ketiganya selalu nol karena tiap pembelian punya penjual.</p>
      </FlowInfo>
    </div>
    <div class="flw-alat"><FlowPilih v-model="lama" label="Periode arus asing" :pilihan="[[5, '5H'], [20, '1B'], [60, '3B'], [120, '6B'], [250, '1T']]" /></div>
    <template v-if="ada.length">
      <p class="flw-sub">{{ rentang(deret[0].d, deret.at(-1).d) }}, {{ ada.length }} sesi</p>
      <dl class="flw-angka tiga">
        <div><dt>Net asing</dt><dd :class="arah(total)">{{ tanda(total) }}</dd></div>
        <div><dt>Hari net beli</dt><dd>{{ beli }} dari {{ ada.length }}</dd></div>
        <div><dt>Porsi transaksi</dt><dd>{{ persen(porsi, 0) }}</dd></div>
      </dl>
      <FlowGrafik :tanggal="deret.map(x => x.d)" :panel="panel" :baca="baca" :label="`Net beli asing ${data.kode}`" />
    </template>
    <p v-else class="flw-kosong">Data transaksi asing emiten ini belum ada.</p>
    <div v-if="kelompok" class="flw-golongan">
      <h4>Net beli per golongan broker <span>{{ kelompok.periode }}</span></h4>
      <div v-for="[n, v] in kelompok.isi" :key="n" class="baris"><b>{{ n }}</b><span><i :class="arah(v)" :style="{ width: Math.abs(v) / kelompok.besar * 50 + '%', [v < 0 ? 'right' : 'left']: '50%' }"></i></span><em :class="arah(v)">{{ tanda(v) }}</em></div>
    </div>
  </section>
</template>
