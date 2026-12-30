<script setup>
import { computed, ref } from 'vue';
import Keterangan from '../Keterangan.vue';
import FlowRentang from './FlowRentang.vue';
import GrafikSmartMoney from './GrafikSmartMoney.vue';
import { irisan } from '@/terminal/flow/hitung.mjs';
import { FASE, smartMoney } from '@/terminal/flow/smart-money.mjs';
import { teksSmartMoney } from '@/terminal/flow/teks-smart-money.mjs';
import { bacaLapisan, simpanLapisan } from '@/terminal/flow/lapisan.mjs';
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
const LEGENDA = [
  [['#22c98d', '#ff5c72'], 'Candle naik dan turun'], [['#2fb5a5'], 'LPM, sumbu kiri panel atas'], [['#e8873a'], 'Average cost big money'], [['#f2c14e'], 'MA20'], [['#b794f6'], 'MA60, garis putus', true],
  [['#4d9fff'], 'Broker institusi asing'], [['#c792ea'], 'Broker ritel, garis putus', true], [['arsir'], 'Area arsir berarti harga sideways'],
  [['#22c98d', '#ff5c72', '#969ca8'], 'Intensitas: net beli, net jual, seimbang. Pekat kalau 1,5× biasa atau lebih, skala log'], [['rgba(47,181,165,.45)'], 'Inventory big money, perkiraan lot'], [['#e8873a'], 'Average cost di panel inventory, sumbu kiri', true],
];
/** Ringkasan data di bawah keterangan: banyak broker di kelompok dan hari yang tekanannya dibatasi. */
const dasar = computed(() => { const R = hasil.value.R ?? []; return { awal: R[0]?.d, anggota: R.reduce((a, r) => a + r.g.nb, 0) / (R.length || 1), dibatasi: R.filter(r => r.dipotong).length }; });
function tukar(k) { lapisan.value = { ...lapisan.value, [k]: !lapisan.value[k] }; simpanLapisan(lapisan.value); }
</script>

<template>
  <section class="card flw-lebar">
    <div class="chd">
      <div class="t">Avenir Smart Money<Keterangan nama="Smart Money">
        <p><b>Big money</b>: broker dengan nilai per transaksi besar. Syaratnya salah satu: 1,5× pasar dan 1% nilai transaksi selama 90 hari, 3× pasar dan 5% nilai hari itu, atau lot per transaksi 2× pasar dan 10% volume. Yang lolos karena satu hari saja dihitung 28 hari. Kelompoknya dibentuk ulang tiap hari.</p>
        <p><b>LPM</b>: net beli semua broker, ditimbang menurut besar transaksinya selama 28 hari, dibagi rata-rata nilai 20 sesi (ADV). Naik terindikasi akumulasi, turun distribusi, datar tidak ada tekanan berarti. Paling bermakna saat naik ketika harga turun atau sideways. Tekanan harian yang jauh di luar kebiasaan 60 sesi dibatasi.</p>
        <p><b>Intensitas</b>: nilai transaksi big money dibanding kebiasaan 60 sesi, skala log. Ke atas net beli, ke bawah net jual, abu-abu seimbang (net di bawah 10% transaksi kelompok dan di bawah 10% ADV). Pekat mulai 1,5× biasa.</p>
        <p><b>Inventory</b>: perkiraan lot yang dipegang kelompok sejak awal data. Garis putus oranye average cost-nya.</p>
        <p><b>DTE</b>: perkiraan hari untuk melepas semuanya dengan menjual 20% volume harian, rentangnya 30% sampai 10%.</p>
        <p><b>Fase Wyckoff</b>: gabungan harga, MA20 dan MA60, struktur Dow, dan arah big money. Distribusi dicari setelah reli, akumulasi setelah turun atau sideways. Markup dan markdown: harga dan MA20 di atas atau di bawah MA60 (golden cross atau death cross) dengan struktur searah. Fase baru berlaku setelah lima sesi berturut-turut sama.</p>
        <p><b>Struktur Dow</b>: HH dan HL naik, LH dan LL turun. Bagian yang diarsir berarti sideways.</p>
        <p><b>Penampung</b>: porsi net beli dari broker yang nilai per transaksinya 2× kebiasaannya sendiri. Indikasi dari pola transaksi, bukan kode broker.</p>
        <p><b>Asing dan ritel</b>: net beli broker institusi asing dan broker ritel. Mirae dan CGS tercatat institusi asing walau banyak nasabahnya ritel. Kedua garisnya mulai dari titik yang sama di tepi kiri grafik, jadi yang dibaca arahnya.</p>
        <p><b>Candle</b>: tanpa badan berarti harga bukanya tidak ada di data. Garis datar berarti harga buka, tertinggi, dan terendah hari itu tidak ada di data, jadi yang tampil hanya penutupannya.</p>
        <p>Belum terbukti memprediksi harga. Satu broker mewakili banyak nasabah, dan ini bukan rekomendasi.</p>
        <p v-if="hasil.siap">Avenir Smart Money v4.3, basis data Avenir. {{ hasil.n }} sesi sejak {{ tanggal(dasar.awal) }}<template v-if="hasil.putus">, karena riwayat sebelumnya terputus</template>. Rata-rata {{ dasar.anggota.toLocaleString('id-ID', { maximumFractionDigits: 1 }) }} broker di kelompok per hari, tekanan dibatasi di {{ dasar.dibatasi }} hari.</p>
      </Keterangan></div>
      <FlowRentang v-if="hasil.siap" v-model="rentang.sme" nama="Smart Money" :sesi="data.sesi" :akhir="akhir" />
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
      <GrafikSmartMoney :hasil="hasil" :lapisan="lapisan" :banyak="banyak" :kode="data.kode" @tukar="tukar"><template #legenda>
        <Keterangan nama="Grafik Smart Money"><div class="flw-legenda rinci">
        <h4>Membaca sumbunya</h4>
        <p><b>Kiri, LPM</b>: net beli kumulatif sejak awal rentang, dalam persen dari rata-rata nilai transaksi harian (ADV). +200 berarti setara dua hari transaksi biasa. Angkanya mulai dari nol di awal rentang.</p>
        <p><b>Kiri, Avg</b>: average cost big money dalam rupiah per saham. 9,7K berarti Rp9.700.</p>
        <p><b>Kanan</b>: harga, lalu intensitas (kali lipat dari biasanya), lalu inventory dalam lot.</p>
        <h4>Memakai grafiknya</h4>
        <p>Geser untuk melihat ke belakang dan cubit untuk memperbesar. Tarik sumbu harga atau tanggal untuk merenggangkan. Tarik garis antarpanel untuk mengubah tingginya, atau tekan panah di judul panel untuk melipatnya. Tahan sebentar untuk membaca angka satu hari. Ketuk dua kali untuk kembali.</p>
        <p>Panel bawah punya skala sendiri: tarik angka di sumbunya untuk memperbesar, atau geser isinya naik turun. Di HP, geser naik turun berlaku sesudah skalanya diperbesar. Ketuk dua kali di panelnya, atau tekan Auto di sumbunya, untuk kembali. Alat gambar juga bisa dipakai di sana.</p>
        <p>Garis yang putus, dengan titik kecil di atas tanggalnya, berarti data brokernya kosong hari itu. Average cost juga putus selama inventory 0.</p>
        <p>Pilihan lapisan, tinggi panel, dan gambar tersimpan di perangkat ini.</p>
        <h4>Warna</h4>
        <div><span v-for="[w, t, putus] in LEGENDA" :key="t"><em><i v-for="x in w" :key="x" :class="{ arsir: x === 'arsir', putus }" :style="x === 'arsir' ? null : { background: x, color: x }"></i></em>{{ t }}</span></div>
        <h4>Fase Wyckoff, pita paling atas</h4>
        <div><span v-for="[w, t] in Object.values(FASE)" :key="t"><em><i :style="{ background: w }"></i></em>{{ t }}</span></div>
        <h4>Membaca LPM</h4>
        <p>Naik: pemain besar terindikasi akumulasi. Turun: terindikasi distribusi. Datar: tidak ada tekanan berarti. Paling bermakna kalau LPM naik saat harga sideways atau turun.</p>
        </div></Keterangan>
      </template></GrafikSmartMoney>
    </template>
    <p v-else class="flw-kosong">Riwayat big money {{ data.kode }} baru {{ hasil.n }} sesi. LPM butuh paling sedikit 20 sesi.</p>
  </section>
</template>
