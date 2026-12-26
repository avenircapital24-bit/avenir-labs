<script setup>
import { computed, ref } from 'vue';
import FlowInfo from './FlowInfo.vue';
import FlowRentang from './FlowRentang.vue';
import GrafikSmartMoney from './GrafikSmartMoney.vue';
import { irisan } from '@/terminal/flow/hitung.mjs';
import { FASE, smartMoney } from '@/terminal/flow/smart-money.mjs';
import { teksSmartMoney } from '@/terminal/flow/teks-smart-money.mjs';
import { bacaLapisan, LAPISAN, simpanLapisan } from '@/terminal/flow/lapisan.mjs';
import { tanggal } from '@/terminal/flow/format.mjs';
import { pakaiSetelan } from './setelan';

const props = defineProps({ data: { type: Object, required: true }, akhir: { type: Number, required: true }, terbaru: { type: Boolean, default: true } });
const { rentang } = pakaiSetelan(), lapisan = ref(bacaLapisan());

const hasil = computed(() => smartMoney(props.data, props.data.sesi[props.akhir].d, props.terbaru));
const teks = computed(() => (hasil.value.siap ? teksSmartMoney(hasil.value) : null));
/** Rincian satu bacaan, dibuka dengan ketukan; satu yang terbuka pada satu waktu. */
const rinci = ref(null), dibuka = computed(() => teks.value?.kotak.find(k => k.nama === rinci.value) ?? null);
const tukarRinci = n => { rinci.value = rinci.value === n ? null : n; };
const banyak = computed(() => (rentang.sme === 'semua' ? 0 : Math.max(2, irisan(props.data.sesi, props.akhir, rentang.sme).length)));
const tertinggal = computed(() => hasil.value.siap && hasil.value.kini.i < hasil.value.P.d.length - 1);
const legenda = ref(false), LEGENDA = [
  [['#22c98d', '#ff5c72'], 'Candle naik dan turun'], [['#2fb5a5'], 'LPM, sumbu kanan panel atas'], [['#e8873a'], 'Average cost big money'], [['#f2c14e'], 'MA20'], [['#b794f6'], 'MA60, garis putus', true],
  [['#4d9fff'], 'Broker institusi asing'], [['#c792ea'], 'Broker ritel, garis putus', true], [['arsir'], 'Area arsir berarti harga sideways'],
  [['#22c98d', '#ff5c72', '#969ca8'], 'Intensitas: net beli, net jual, seimbang. Pekat kalau 1,5× biasa atau lebih, skala log'], [['rgba(47,181,165,.45)'], 'Inventory big money, perkiraan lot'], [['#e8873a'], 'Average cost di panel inventory, sumbu kanan', true],
];
/** Ringkasan data di bawah keterangan: banyak broker di kelompok dan hari yang tekanannya dibatasi. */
const dasar = computed(() => { const R = hasil.value.R ?? []; return { awal: R[0]?.d, anggota: R.reduce((a, r) => a + r.g.nb, 0) / (R.length || 1), dibatasi: R.filter(r => r.dipotong).length }; });
function tukar(k) { lapisan.value = { ...lapisan.value, [k]: !lapisan.value[k] }; simpanLapisan(lapisan.value); }
</script>

<template>
  <section class="card flw-lebar">
    <div class="chd">
      <div class="t">Avenir Smart Money</div>
      <FlowRentang v-if="hasil.siap" v-model="rentang.sme" nama="Smart Money" :sesi="data.sesi" :akhir="akhir" />
      <FlowInfo nama="Smart Money">
        <p><b>Big money</b> adalah broker yang rata-rata nilai per transaksinya besar: paling sedikit 1,5× pasar dan 1% nilai transaksi selama 90 hari terakhir, atau pada hari itu 3× pasar dan 5% nilai, atau lot per transaksinya 2× pasar dan 10% volume. Yang masuk lewat transaksi satu hari dihitung anggota selama 28 hari. Kelompoknya dibentuk ulang tiap hari.</p>
        <p><b>LPM</b> menjumlahkan net beli semua broker, ditimbang menurut besar transaksinya selama 28 hari, dibagi rata-rata nilai transaksi 20 sesi (ADV). Naik berarti pemain besar terindikasi akumulasi, turun terindikasi distribusi, datar berarti tidak ada tekanan berarti. Paling bermakna saat LPM naik ketika harga turun atau sideways. Tekanan satu hari yang jauh di luar kebiasaan 60 sesi dibatasi supaya tidak menguasai garisnya.</p>
        <p><b>Intensitas</b> membandingkan nilai transaksi big money hari itu dengan kebiasaan 60 sesi. Batang ke atas berarti net beli, ke bawah net jual, kalau net-nya paling sedikit 10% dari transaksi kelompok atau 10% ADV. Selain itu seimbang, warnanya abu-abu. Warnanya pekat kalau 1,5× biasa atau lebih. Skalanya log.</p>
        <p><b>Inventory</b> adalah perkiraan lot yang dipegang kelompok sejak awal data, garis putus oranye average cost-nya. <b>DTE</b> adalah perkiraan hari untuk melepas semuanya kalau menjual 20% dari volume harian, dengan rentang 30% sampai 10%.</p>
        <p><b>Fase Wyckoff</b> memadukan harga, MA20 dan MA60, struktur Dow, dan arah big money. Distribusi dicari setelah reli, akumulasi setelah penurunan atau sideways, markup dan markdown saat harga dan MA20 berada di atas atau di bawah MA60 (sesudah golden cross atau death cross) dan strukturnya searah. Fase baru berlaku setelah lima sesi berturut-turut sama. HH dan HL menandai struktur naik, LH dan LL struktur turun. Bagian yang diarsir berarti harga sideways.</p>
        <p><b>Penampung</b> menghitung porsi net beli yang datang dari broker dengan nilai per transaksi 2× kebiasaannya sendiri. Ini indikasi dari pola transaksi, bukan kode broker.</p>
        <p><b>Asing dan ritel</b> adalah net beli broker institusi asing dan broker ritel. Mirae dan CGS terdaftar sebagai institusi asing walau banyak nasabahnya ritel.</p>
        <p>Bacaan ini belum terbukti memprediksi harga. Satu broker mewakili banyak nasabah, dan ini bukan rekomendasi. </p>
        <p v-if="hasil.siap">Avenir Smart Money v4.3, basis data Avenir. {{ hasil.n }} sesi sejak {{ tanggal(dasar.awal) }}<template v-if="hasil.putus">, karena riwayat sebelumnya terputus</template>. Rata-rata {{ dasar.anggota.toLocaleString('id-ID', { maximumFractionDigits: 1 }) }} broker di kelompok per hari, tekanan dibatasi di {{ dasar.dibatasi }} hari.</p>
      </FlowInfo>
    </div>
    <template v-if="teks">
      <div class="flw-status" :style="{ borderColor: teks.warna }">
        <strong :style="{ color: teks.warna }"><span aria-hidden="true">{{ teks.panah }}</span> {{ teks.status }}</strong>
        <p>{{ teks.inti }} <button type="button" class="flw-buka" :aria-expanded="rinci === 'baca'" @click="tukarRinci('baca')">{{ rinci === 'baca' ? 'Tutup' : 'Selengkapnya' }}</button></p>
        <small v-if="tertinggal">Per {{ tanggal(teks.per) }}, harga sudah sampai {{ tanggal(hasil.P.d.at(-1)) }}</small>
        <div v-if="rinci === 'baca'" class="flw-rinci"><p class="tegas">{{ teks.judul }}</p><p>Fase Wyckoff: {{ teks.fase }}, per {{ tanggal(teks.per) }}.</p><p>{{ teks.kalimat }}</p></div>
      </div>
      <div class="flw-baca">
        <button v-for="k in teks.kotak" :key="k.nama" type="button" :class="{ buka: rinci === k.nama }" :aria-expanded="rinci === k.nama" @click="tukarRinci(k.nama)">
          <span>{{ k.nama }}</span><strong :style="k.warna ? { color: k.warna } : null">{{ k.nilai }}</strong><small>{{ k.inti }}</small>
        </button>
        <div v-if="dibuka" class="flw-rinci" aria-live="polite">
          <h4>{{ dibuka.nama }}<span>{{ dibuka.lengkap || dibuka.nilai }}</span></h4>
          <p v-if="dibuka.broker?.length" class="flw-kode"><span v-for="(b, i) in dibuka.broker" :key="i" :class="b.beli ? 'naik' : 'turun'">{{ b.kode }}</span></p>
          <p v-for="(b, i) in dibuka.baris" :key="i" :style="b.warna ? { color: b.warna } : null" :class="{ tegas: b.tebal }">{{ b.teks }}</p>
        </div>
      </div>
      <GrafikSmartMoney :hasil="hasil" :lapisan="lapisan" :banyak="banyak" :kode="data.kode" />
      <div class="flw-chip" role="group" aria-label="Lapisan grafik">
        <button v-for="[k, t, w] in LAPISAN" :key="k" type="button" :class="{ mati: !lapisan[k] }" :aria-pressed="lapisan[k]" @click="tukar(k)"><i :style="{ background: w }"></i>{{ t }}</button>
        <button type="button" class="legenda" :aria-expanded="legenda" @click="legenda = !legenda">{{ legenda ? 'Tutup legenda' : 'Legenda' }}</button>
        <small class="flw-zoom">Ctrl + roda untuk zoom, seret untuk geser</small>
      </div>
      <div v-if="legenda" class="flw-legenda rinci">
        <div><span v-for="[w, t, putus] in LEGENDA" :key="t"><em><i v-for="x in w" :key="x" :class="{ arsir: x === 'arsir', putus }" :style="x === 'arsir' ? null : { background: x, color: x }"></i></em>{{ t }}</span></div>
        <h4>Fase Wyckoff, pita paling atas</h4>
        <div><span v-for="[w, t] in Object.values(FASE)" :key="t"><em><i :style="{ background: w }"></i></em>{{ t }}</span></div>
        <h4>Membaca LPM</h4>
        <p>Naik: pemain besar terindikasi akumulasi. Turun: terindikasi distribusi. Datar: tidak ada tekanan berarti. Paling bermakna kalau LPM naik saat harga sideways atau turun.</p>
      </div>
    </template>
    <p v-else class="flw-kosong">Riwayat big money {{ data.kode }} baru {{ hasil.n }} sesi. LPM butuh paling sedikit 20 sesi.</p>
  </section>
</template>
