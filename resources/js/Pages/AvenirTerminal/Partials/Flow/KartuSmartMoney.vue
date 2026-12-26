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

const props = defineProps({ data: { type: Object, required: true }, akhir: { type: Number, required: true }, terbaru: { type: Boolean, default: true } });
const lama = ref('semua'), lapisan = ref(bacaLapisan());

const hasil = computed(() => smartMoney(props.data, props.data.sesi[props.akhir].d, props.terbaru));
const teks = computed(() => (hasil.value.siap ? teksSmartMoney(hasil.value) : null));
/** Rincian satu bacaan, dibuka dengan ketukan; satu yang terbuka pada satu waktu. */
const rinci = ref(null), dibuka = computed(() => teks.value?.kotak.find(k => k.nama === rinci.value) ?? null);
const tukarRinci = n => { rinci.value = rinci.value === n ? null : n; };
const banyak = computed(() => (lama.value === 'semua' ? 0 : Math.max(10, irisan(props.data.sesi, props.akhir, lama.value).length)));
const tertinggal = computed(() => hasil.value.siap && hasil.value.kini.i < hasil.value.P.d.length - 1);
const faseAda = computed(() => Object.keys(FASE).filter(f => (banyak.value ? hasil.value.R.slice(-banyak.value) : hasil.value.R).some(r => r.fase === f)).map(f => FASE[f]));
function tukar(k) { lapisan.value = { ...lapisan.value, [k]: !lapisan.value[k] }; simpanLapisan(lapisan.value); }
</script>

<template>
  <section class="card flw-lebar">
    <div class="chd">
      <div class="t">Avenir Smart Money</div>
      <FlowRentang v-if="hasil.siap" v-model="lama" nama="Smart Money" :sesi="data.sesi" :akhir="akhir" />
      <FlowInfo nama="Smart Money">
        <p><b>Big money</b> adalah broker yang rata-rata nilai per transaksinya besar: paling sedikit 1,5× pasar dan 1% nilai transaksi selama 90 hari terakhir, atau pada hari itu 3× pasar dan 5% nilai, atau lot per transaksinya 2× pasar dan 10% volume. Yang masuk lewat transaksi satu hari dihitung anggota selama 28 hari. Kelompoknya dibentuk ulang tiap hari.</p>
        <p><b>LPM</b> menjumlahkan net beli semua broker, ditimbang menurut besar transaksinya selama 28 hari, dibagi rata-rata nilai transaksi 20 sesi (ADV). Naik berarti pemain besar terindikasi akumulasi, turun terindikasi distribusi, datar berarti tidak ada tekanan berarti. Paling bermakna saat LPM naik ketika harga turun atau sideways.</p>
        <p><b>Intensitas</b> membandingkan nilai transaksi big money hari itu dengan kebiasaan 60 sesi. Batang ke atas berarti net beli, ke bawah net jual, abu-abu seimbang. Warnanya pekat kalau 1,5× biasa atau lebih. Skalanya log.</p>
        <p><b>Inventory</b> adalah perkiraan lot yang dipegang kelompok sejak awal data, garis putus oranye average cost-nya. <b>DTE</b> adalah perkiraan hari untuk melepas semuanya kalau menjual 20% dari volume harian, dengan rentang 30% sampai 10%.</p>
        <p><b>Fase Wyckoff</b> memadukan harga, MA20 dan MA60, struktur Dow, dan arah big money. Fase baru berlaku setelah lima sesi berturut-turut sama. HH dan HL menandai struktur naik, LH dan LL struktur turun. Bagian yang diarsir berarti harga sideways.</p>
        <p><b>Penampung</b> menghitung porsi net beli yang datang dari broker dengan nilai per transaksi 2× kebiasaannya sendiri.</p>
        <p>Bacaan ini belum terbukti memprediksi harga. Satu broker mewakili banyak nasabah, dan ini bukan rekomendasi. Dihitung dari {{ hasil.n }} sesi<template v-if="hasil.putus">, mulai {{ tanggal(hasil.putus.sampai) }} karena riwayat sebelumnya terputus</template>.</p>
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
        <small class="flw-zoom">Ctrl + roda untuk zoom, seret untuk geser</small>
      </div>
      <div v-if="lapisan.fase" class="flw-legenda"><span v-for="[w, t] in faseAda" :key="t"><i :style="{ background: w }"></i>{{ t }}</span></div>
    </template>
    <p v-else class="flw-kosong">Riwayat big money {{ data.kode }} baru {{ hasil.n }} sesi. LPM butuh paling sedikit 20 sesi.</p>
  </section>
</template>
