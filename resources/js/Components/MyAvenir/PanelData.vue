<script setup>
import { computed, defineAsyncComponent } from 'vue';
import GrafikGaris from './GrafikGaris.vue';
import PilihEmiten from './PilihEmiten.vue';
import Keterangan from '@/Pages/AvenirTerminal/Partials/Keterangan.vue';
import { angka } from '@/Composables/useMyAvenir';

// Hitungan Flow ikut Terminal dan kirimannya besar, jadi keduanya baru diambil waktu bagiannya dibuka
const PanelFlow = defineAsyncComponent(() => import('./PanelFlow.vue')), PanelRiset = defineAsyncComponent(() => import('./PanelRiset.vue'));

const props = defineProps({ data: { type: Object, required: true }, asli: Boolean, memuat: Boolean, galat: { type: String, default: '' } });
const emit = defineEmits(['buka']);
const panel = defineModel({ type: String, default: 'fundamental' });
const f = computed(() => props.data.fundamental), t = computed(() => props.data.teknikal), o = computed(() => props.data.kepemilikan), h = computed(() => props.data.harga);
const PANEL = computed(() => [['fundamental', 'Fundamental'], ['teknikal', 'Teknikal'], ...(o.value ? [['kepemilikan', 'Pemilik'], ['flow', 'Flow'], ['riset', 'Riset']] : [])]);
const buka = computed(() => (['kepemilikan', 'flow', 'riset'].includes(panel.value) && !o.value ? 'fundamental' : panel.value));
const isi = computed(() => props.data[buka.value] ?? {});
const empat = computed(() => f.value.kuartal.slice(-4));
const SEMUA = [['pendapatan', 'Pendapatan', 0], ['bahan_baku', 'Bahan baku', 0], ['laba_kotor', 'Laba kotor', 0], ['laba_usaha', 'Laba usaha', 0], ['laba_bersih', 'Laba bersih', 0], ['margin_kotor', 'Margin kotor %', 1], ['margin_bersih', 'Margin bersih %', 1]];
const ada = (k) => empat.value.some((q) => q[k] !== null);
const BARIS = computed(() => SEMUA.filter(([k]) => k in f.value.kuartal[0] && ada(k)));
const takAda = computed(() => SEMUA.filter(([k]) => k in f.value.kuartal[0] && !ada(k)).map(([, n]) => n.replace(' %', '').toLowerCase()));
// Bank dan emiten jasa sering tidak melaporkan laba kotor, jadi grafiknya memakai margin bersih
const margin = computed(() => (f.value.kuartal.some((q) => q.margin_kotor !== null) ? ['margin_kotor', 'Margin kotor'] : ['margin_bersih', 'Margin bersih']));
const adaMargin = computed(() => f.value.kuartal.filter((q) => (q[margin.value[0]] ?? null) !== null).length > 1);
const persen = (x) => `${angka(x)}%`, arah = (x) => (x < 0 ? 'turun' : x > 0 ? 'naik' : 'tetap'), harga = (x) => angka(x, 0);
const satuan = { harga, angka, persen, lebar: persen, kali: (x) => `${angka(x, 2)}x` };
const ukuran = computed(() => Object.values(t.value.ukuran));
const level = computed(() => !t.value.level ? [] : ['R2', 'R1', 'S1', 'S2'].map((k) => [k[0] === 'R' ? `Resistance ${k[1]}` : `Support ${k[1]}`, t.value.level[k]]));
</script>

<template>
  <section aria-labelledby="judul-data" :aria-busy="memuat">
    <header>
      <h2 id="judul-data">Data {{ data.kode }}<Keterangan nama="Data"><template v-if="data.contoh"><p>{{ data.nama }} tidak ada di bursa. Semua angkanya karangan, untuk mencoba alurnya.</p></template><template v-else><p>Angkanya dari data Avenir yang juga dibaca Terminal. Tiap bagian menulis sumber dan tanggalnya, dan yang belum ada disebut di bagiannya.</p><p>Harganya penutupan harian, bukan harga saat ini.</p></template></Keterangan></h2>
      <span v-if="data.contoh" class="lencana">data contoh</span>
    </header>
    <PilihEmiten v-if="asli" :sibuk="memuat" @pilih="emit('buka', $event)" />
    <p v-if="galat" class="galat" role="alert">{{ galat }}</p>

    <div v-if="h" class="kartu-emiten">
      <p class="nama">{{ data.nama }}</p>
      <p v-if="h.kosong" class="kosong">{{ h.kosong }}</p>
      <template v-else>
        <p class="harga"><b>{{ harga(h.harga) }}</b> <span v-if="h.ubah !== null" :data-arah="arah(h.ubah)">{{ h.ubah > 0 ? '+' : '' }}{{ angka(h.ubah, 2) }}%</span></p>
        <p class="sumber">{{ h.sumber }}, {{ h.per }}</p>
        <p v-if="h.catatan" class="sumber">{{ h.catatan }}</p>
      </template>
    </div>

    <div class="pilih" role="group" aria-label="Jenis data">
      <button v-for="[k, n] in PANEL" :key="k" type="button" :aria-pressed="buka === k" @click="panel = k">{{ n }}</button>
    </div>

    <PanelFlow v-if="buka === 'flow'" :kode="data.kode" />
    <PanelRiset v-else-if="buka === 'riset'" :kode="data.kode" />
    <p v-else-if="isi.kosong" class="kosong">{{ isi.kosong }} <button v-if="isi.gagal" type="button" class="tautan" :disabled="memuat" @click="emit('buka', data.kode)">Coba lagi</button></p>
    <template v-else-if="buka === 'fundamental'">
      <GrafikGaris v-if="adaMargin" :nama="`${margin[1]} per kuartal`" :label="f.kuartal.map((q) => q.periode)" :seri="[{ nama: margin[1], warna: 'var(--brand-accent)', nilai: f.kuartal.map((q) => q[margin[0]]) }]" :format="persen" :tinggi="136" titik />
      <table>
        <thead><tr><th scope="col">{{ f.satuan }}</th><th v-for="q in empat" :key="q.periode" scope="col">{{ q.periode }}</th></tr></thead>
        <tbody><tr v-for="[k, n, d] in BARIS" :key="k"><th scope="row">{{ n }}</th><td v-for="q in empat" :key="q.periode" :class="{ hampa: q[k] === null }">{{ q[k] === null ? 'kosong' : angka(q[k], d) }}</td></tr></tbody>
      </table>
      <p v-if="takAda.length" class="sumber">Tidak ada di data laporannya: {{ takAda.join(', ') }}.</p>
      <p v-if="f.catatan" class="sumber">{{ f.catatan }}</p>
    </template>

    <template v-else-if="buka === 'teknikal'">
      <p v-if="!h" class="harga"><b>{{ harga(t.harga) }}</b> <span :data-arah="arah(t.ubah)">{{ t.ubah > 0 ? '+' : '' }}{{ persen(t.ubah) }}</span> penutupan</p>
      <GrafikGaris v-if="t.seri.length > 1" nama="Harga penutupan" :label="t.seri.map((s) => s.t ?? `Sesi ${s.s}`)" :seri="[{ nama: 'Harga', warna: 'var(--brand-ink)', nilai: t.seri.map((s) => s.c) }, { nama: 'MA 20', warna: 'var(--ma-kuning)', nilai: t.seri.map((s) => s.ma20) }]" :format="harga" :tinggi="170" />
      <p v-if="t.tanpa_indikator" class="kosong">Indikatornya tidak dihitung. {{ t.tanpa_indikator }}.</p>
      <dl v-else>
        <div v-for="u in ukuran" :key="u.l"><dt>{{ u.l }}</dt><dd>{{ satuan[u.j](u.v) }}</dd></div>
        <div v-for="[n, l] in level" :key="n"><dt>{{ n }}</dt><dd>{{ harga(l.v) }}</dd></div>
      </dl>
    </template>

    <template v-else>
      <table class="pemegang">
        <thead><tr><th scope="col">Pemegang saham</th><th scope="col">Porsi</th></tr></thead>
        <tbody>
          <tr v-for="(x, i) in o.pemegang" :key="i"><th scope="row">{{ x.nama }}<small v-if="x.asing"> asing</small></th><td>{{ angka(x.persen, 2) }}%</td></tr>
          <tr v-if="o.jumlah > o.pemegang.length"><th scope="row">{{ o.jumlah - o.pemegang.length }} pemegang lain di daftar</th><td /></tr>
          <tr><th scope="row">Di luar daftar</th><td>{{ angka(o.sisa, 2) }}%</td></tr>
        </tbody>
      </table>
      <p v-if="o.catatan" class="sumber">{{ o.catatan }}</p>
    </template>
    <p v-if="isi.sumber" class="sumber">{{ isi.sumber }}, {{ isi.per }}</p>
  </section>
</template>

<style scoped>
.pilih { display: flex; margin-bottom: 10px; overflow-x: auto; scrollbar-width: none; }
.pilih button { border-radius: 0; margin-left: -1px; padding-inline: 8px; flex: none; }
.pilih button:first-child { border-radius: 6px 0 0 6px; margin-left: 0; }
.pilih button:last-child { border-radius: 0 6px 6px 0; }
.pilih button[aria-pressed=true] { position: relative; border-color: var(--brand-accent); background: var(--brand-soft); color: var(--brand-accent); font-weight: 700; }
table { width: 100%; margin-top: 12px; border-collapse: collapse; font-size: 12.5px; }
th, td { padding: 6px 0 6px 6px; border-top: 1px solid var(--brand-border); text-align: right; font-weight: 500; white-space: nowrap; }
thead th { border-top: 0; font-size: 12px; color: var(--brand-muted); }
tr > :first-child { padding-left: 0; text-align: left; font-weight: 400; color: var(--brand-muted); }
td:last-child { font-weight: 700; }
td.hampa { font-weight: 400; color: var(--brand-muted); }
.pemegang th[scope=row] { white-space: normal; line-height: 1.4; overflow-wrap: anywhere; color: var(--brand-ink); }
.pemegang small { font-size: 11.5px; color: var(--brand-muted); }
.kartu-emiten { margin-bottom: 12px; }
.kartu-emiten .nama { font-weight: 600; line-height: 1.4; }
.kartu-emiten .harga { margin: 2px 0 0; }
.kartu-emiten .sumber { margin-top: 2px; }
.lencana { padding: 1px 7px; border: 1px solid currentColor; border-radius: 4px; font-size: 11.5px; font-weight: 650; color: var(--ma-kuning-teks); }
.galat { margin-bottom: 8px; font-size: 12.5px; color: var(--status-down); }
.harga { margin-bottom: 6px; font-size: 12.5px; color: var(--brand-muted); }
.harga b { font-size: 20px; font-weight: 720; letter-spacing: -.02em; color: var(--brand-ink); }
[data-arah=turun] { color: var(--status-down); font-weight: 650; }
[data-arah=naik] { color: var(--status-up); font-weight: 650; }
dl { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 0 18px; margin-top: 10px; font-size: 12.5px; }
dl div { display: flex; justify-content: space-between; gap: 10px; padding: 6px 0; border-top: 1px solid var(--brand-border); }
dt { color: var(--brand-muted); line-height: 1.35; }
dd { font-weight: 650; white-space: nowrap; }
</style>
