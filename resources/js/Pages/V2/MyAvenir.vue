<script setup>
import { computed, nextTick, onMounted, ref } from 'vue';
import { Head } from '@inertiajs/vue3';
import PublicLayout from '@/Layouts/PublicLayout.vue';
import IntiAgen from '@/Components/MyAvenir/IntiAgen.vue';
import PanelAktivitas from '@/Components/MyAvenir/PanelAktivitas.vue';
import PanelData from '@/Components/MyAvenir/PanelData.vue';
import PanelMakro from '@/Components/MyAvenir/PanelMakro.vue';
import PanelPantauan from '@/Components/MyAvenir/PanelPantauan.vue';
import PanelMisi from '@/Components/MyAvenir/PanelMisi.vue';
import PanelTesis from '@/Components/MyAvenir/PanelTesis.vue';
import Keterangan from '@/Pages/AvenirTerminal/Partials/Keterangan.vue';
import Percakapan from '@/Components/MyAvenir/Percakapan.vue';
import { useMyAvenir } from '@/Composables/useMyAvenir';

const props = defineProps({
  keadaan: { type: Object, required: true },
  data: { type: Object, required: true },
  asli: { type: Boolean, default: false }, // true: admin, membaca data Avenir
  pantauan: { type: Array, default: () => [] },
});

const ma = useMyAvenir(props.keadaan, props.data);
const { keadaan, data, memuat, galatData, makro, galatMakro, memuatMakro, sibuk, galat, terkirim, status, berjalan, usulan, alertBaru } = ma;
const jeda = computed(() => keadaan.value.agen.status === 'jeda');
const panel = ref('fundamental');
const obrolan = ref(null), makroPilih = ref('bi'), panelMakro = ref(null);
onMounted(() => { if (props.asli) ma.ambilMakro(); });

// Di HP dan tablet satu bagian tampil sekali. Di desktop semuanya terlihat dan pilihan ini tidak dipakai.
const tab = ref('agent');
const TAB = computed(() => [['agent', 'Agent', 0], ['misi', 'Misi', usulan.value.length], ['tesis', 'Tesis', 0], ['data', 'Data', 0], ['aktivitas', 'Aktivitas', alertBaru.value.length]]);

const ubahMisi = (id, ke) => ma.minta(`misi-${id}`, `/misi/${id}`, { status: ke });
const kabar = ref(null); // hasil Cek sekarang yang tidak menemukan apa pun, ditulis di misinya
async function periksa(id) {
  kabar.value = null;
  const lalu = keadaan.value.kejadian[0]?.id;
  if (!(await ma.minta(`periksa-${id}`, `/misi/${id}/periksa`))) return;
  if (keadaan.value.kejadian.some((k) => k.id > lalu && k.alert)) tab.value = 'agent';
  else kabar.value = { id, isi: keadaan.value.kejadian.filter((k) => k.id > lalu && k.jenis === 'cek' && k.judul.startsWith('Belum')).map((k) => k.judul).join(' ') || 'Sudah dicek, tidak ada yang baru.' };
}
const misiAlert = computed(() => berjalan.value.filter((m) => alertBaru.value.some((k) => k.misi_id === m.id)).length);
const revisi = async (id) => { if (await ma.minta('revisi', `/kejadian/${id}/tesis`)) tab.value = 'tesis'; };
const simpanTesis = (id, isi) => ma.minta('tesis', `/tesis/${id}`, isi);
function bukaData(x, kode) {
  tab.value = 'data';
  if (x.startsWith('makro:')) {
    makroPilih.value = x.slice(6);
    nextTick(() => panelMakro.value?.$el.scrollIntoView({ block: 'start' }));
    return;
  }
  panel.value = x;
  if (kode) ma.buka(kode);
}
const mulaiMisi = () => { tab.value = 'agent'; nextTick(() => obrolan.value?.fokus(data.value.saran.find((x) => x.startsWith('Pantau')))); };
</script>

<template>
  <Head title="My Avenir"><meta head-key="robots" name="robots" content="noindex, nofollow"></Head>
  <PublicLayout active="my-avenir">
    <div class="ma" :data-tab="tab">
      <header class="kepala">
        <h1>My Avenir</h1>
        <p class="demo">{{ asli ? 'Demo admin' : 'Demo, data contoh' }}</p>
        <Keterangan v-if="asli" nama="Data yang tersambung"><p>Sudah tersambung ke data Avenir: harga penutupan, laporan keuangan, teknikal, kepemilikan, watchlist-mu, flow dan Smart Money, angka Dashboard Makro, serta daftar riset dan artikel Avenir.</p><p>Belum tersambung: berita dan metrik risiko Terminal. Jawaban agent masih aturan tetap, belum AI, dan pengecekan misi belum terjadwal.</p></Keterangan>
        <button type="button" :disabled="!!sibuk" @click="ma.minta('status', '/status', { status: jeda ? 'aktif' : 'jeda' })">{{ jeda ? 'Lanjutkan agent' : 'Jeda agent' }}</button>
      </header>

      <nav class="tab" aria-label="Bagian My Avenir">
        <button v-for="[k, n, j] in TAB" :key="k" type="button" :aria-current="tab === k ? 'true' : undefined" @click="tab = k">{{ n }}<span v-if="j" class="jumlah">{{ j }}<span class="sr-only"> baru</span></span></button>
      </nav>

      <div class="isi-ma">
        <div class="kiri">
          <PanelPantauan v-if="asli" class="panel" data-bagian="data" :pantauan="pantauan" :kode="data.kode" :sibuk="memuat ? 'data' : ''" @buka="ma.buka" />
          <PanelMisi class="panel" data-bagian="misi" :misi="keadaan.misi" :sibuk="sibuk" :jeda="jeda" :kabar="kabar" @ubah="ubahMisi" @periksa="periksa" @mulai="mulaiMisi" />
          <PanelAktivitas class="panel" data-bagian="aktivitas" :kejadian="keadaan.kejadian" :sibuk="sibuk" :tersembunyi="keadaan.tersembunyi" @dibaca="ma.minta('dibaca', '/dibaca')" @hapus="ma.minta('hapus', '', { yakin: true }, 'delete')" />
        </div>

        <div class="tengah" data-bagian="agent"><div class="lekat">
          <div class="panggung">
            <IntiAgen :keadaan="status.kunci" :misi="berjalan.length" :alert="misiAlert" />
          </div>
          <p class="status-agent" role="status"><b>{{ status.tulisan }}</b><template v-if="alertBaru.length && !sibuk">, {{ alertBaru.length }} alert belum dibaca</template></p>
          <Percakapan ref="obrolan" :pesan="keadaan.pesan" :misi="keadaan.misi" :tesis="keadaan.tesis" :saran="data.saran" :asli="asli" :sibuk="sibuk" :terkirim="terkirim" :galat="galat" :kirim="ma.kirim" @ubah="ubahMisi" @revisi="revisi" @data="bukaData" />
        </div></div>

        <div class="kanan">
          <PanelTesis class="panel" data-bagian="tesis" :tesis="keadaan.tesis" :kode="data.kode" :sibuk="sibuk" :simpan="simpanTesis" />
          <PanelData v-model="panel" class="panel" data-bagian="data" :data="data" :asli="asli" :memuat="memuat" :galat="galatData" @buka="ma.buka" />
          <PanelMakro v-if="asli" ref="panelMakro" v-model="makroPilih" class="panel" data-bagian="data" :isi="makro" :memuat="memuatMakro" :galat="galatMakro" @ulang="ma.ambilMakro" />
        </div>
      </div>
      <p v-if="galat && tab !== 'agent'" class="galat-hp" role="alert">{{ galat }}</p>
    </div>
  </PublicLayout>
</template>

<style>
.ma { --ma-kuning: #B4691F; --ma-kuning-teks: #94520F; --ma-lencana: #94520F; --ma-lencana-teks: #FFFFFF; --nav: 66px; --kepala: 58px; --tab: 0px; max-width: 1440px; margin: 0 auto; border-inline: 1px solid var(--brand-border); background: var(--brand-paper); color: var(--brand-ink); font-size: 13.5px; }
html[data-theme=dark] .ma { --ma-kuning: #D08A3C; --ma-kuning-teks: #E3A760; --ma-lencana: #D08A3C; --ma-lencana-teks: #0B120D; }
.ma h2 { display: flex; align-items: center; font-size: 15px; font-weight: 720; letter-spacing: -.015em; }

.ma button { min-height: 32px; padding: 4px 11px; border: 1px solid var(--brand-border); border-radius: 6px; background: var(--brand-surface); font-size: 12.5px; font-weight: 600; line-height: 1.35; color: var(--brand-ink); cursor: pointer; transition: background-color .15s, border-color .15s, color .15s; }
.ma button:hover:not(:disabled) { border-color: var(--brand-accent); color: var(--brand-accent); }
.ma button:focus-visible, .ma input:focus-visible, .ma textarea:focus-visible { outline: 2px solid var(--brand-focus); outline-offset: 1px; }
.ma button:disabled { opacity: .5; cursor: default; }
.ma button.utama { border-color: var(--brand-primary); background: var(--brand-primary); color: var(--brand-primary-ink); }
.ma button.utama:hover:not(:disabled) { background: var(--brand-primary-hover); color: var(--brand-primary-ink); }
.ma button.bahaya { border-color: var(--status-down); color: var(--status-down); }
.ma button.tautan { min-height: 0; padding: 3px 0; border: 0; background: none; font-size: inherit; color: var(--brand-link); text-decoration: underline; text-underline-offset: 3px; }
.ma button.ket-ikon { min-height: 0; padding: 0; border: 0; background: none; }
@media (pointer: coarse) { .ma button { min-height: 38px; } .ma button.tautan { padding: 8px 0; } }
.ma textarea, .ma input { width: 100%; padding: 8px 11px; border: 1px solid var(--brand-border); border-radius: 6px; background: var(--brand-paper); font-size: 14px; font-weight: 400; line-height: 1.45; color: var(--brand-ink); }
.ma textarea::placeholder { color: var(--brand-muted); opacity: 1; }
@media (pointer: coarse) { .ma textarea, .ma input { font-size: 16px; } }
.ma .aksi { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 9px; }
.ma .kosong { line-height: 1.5; color: var(--brand-muted); }
.ma .sumber { margin-top: 8px; font-size: 12px; line-height: 1.45; color: var(--brand-muted); }

.ma .kepala { display: flex; align-items: center; gap: 12px; height: var(--kepala); padding: 0 24px; border-bottom: 1px solid var(--brand-border); }
.ma h1, .ma h2 { white-space: nowrap; }
.ma h1 { font-size: 22px; font-weight: 750; letter-spacing: -.035em; line-height: 1.2; }
.ma .demo { white-space: nowrap; padding: 2px 8px; border: 1px solid currentColor; border-radius: 4px; font-size: 12px; font-weight: 650; color: var(--ma-kuning-teks); }
.ma .kepala > button:last-child { flex: none; margin-left: auto; }

.ma .panel { padding: 16px 20px 18px; border-bottom: 1px solid var(--brand-border); }
.ma .panel > h2, .ma .panel > header { margin-bottom: 9px; }
.ma .panel > header { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 6px 10px; }
.ma .panel:last-child { border-bottom: 0; }

.ma .tengah { min-width: 0; background: var(--brand-surface); }
/* Inti, percakapan, dan kotak tulisnya selalu muat satu layar begitu halaman dibuka */
.ma .lekat { position: sticky; top: calc(var(--nav) + var(--tab)); display: flex; flex-direction: column; height: calc(100dvh - var(--nav) - var(--kepala) - var(--tab)); min-height: 440px; }
.ma .percakapan { flex: 1; }
.ma .panggung { flex: none; height: clamp(150px, 27dvh, 250px); }
.ma .status-agent { padding: 0 16px 10px; text-align: center; color: var(--brand-muted); }
.ma .status-agent b { font-weight: 700; color: var(--brand-ink); }
.ma .tab { display: none; }
.ma .galat-hp { display: none; }

@media (min-width: 1100px) {
  .ma .isi-ma { display: grid; grid-template-columns: minmax(250px, 300px) minmax(0, 1fr) minmax(320px, 380px); }
  .ma .tengah { border-inline: 1px solid var(--brand-border); }
}
@media (max-width: 1099.98px) {
  .ma { --tab: 43px; }
  .ma .tab { position: sticky; top: var(--nav); z-index: 20; height: var(--tab); display: flex; overflow-x: auto; border-bottom: 1px solid var(--brand-border); background: var(--brand-paper); scrollbar-width: none; }
  .ma .tab button { flex: 1 0 auto; min-height: 42px; padding: 0 10px; border: 0; border-bottom: 2px solid transparent; border-radius: 0; background: none; font-size: 13px; color: var(--brand-muted); }
  .ma .tab button[aria-current] { border-bottom-color: var(--brand-accent); color: var(--brand-ink); font-weight: 700; }
  .ma .jumlah { display: inline-block; min-width: 17px; margin-left: 5px; padding: 0 4px; border-radius: 9px; background: var(--ma-lencana); font-size: 11px; font-weight: 700; line-height: 17px; text-align: center; color: var(--ma-lencana-teks); }
  .ma [data-bagian] { display: none; }
  .ma[data-tab=agent] [data-bagian=agent], .ma[data-tab=misi] [data-bagian=misi], .ma[data-tab=tesis] [data-bagian=tesis], .ma[data-tab=data] [data-bagian=data], .ma[data-tab=aktivitas] [data-bagian=aktivitas] { display: block; }
  .ma .panggung { height: clamp(110px, 21dvh, 210px); }
  .ma .panel { max-width: 720px; margin-inline: auto; border-bottom: 0; }
  .ma .galat-hp { display: block; padding: 0 12px 14px; text-align: center; color: var(--status-down); }
}
@media (max-width: 639.98px) {
  .ma { --nav: 59px; --kepala: 52px; border-inline: 0; }
  .ma .kepala { padding: 0 12px; gap: 8px; }
  .ma h1 { font-size: 19px; }
  .ma .demo { font-size: 11.5px; padding: 1px 6px; }
  .ma .panel { padding: 14px 12px 18px; }
  .ma .daftar { padding-inline: 12px; }
  .ma .bawah { padding-inline: 12px; }
}

/* Gelembung keterangan memakai komponen Terminal, dengan warna halaman ini */
body:has(.ma) .ket-gelembung { --panel: var(--brand-surface); --border: var(--brand-border); --text: var(--brand-ink); --text-dim: var(--brand-muted); --green: var(--brand-accent); --amber: var(--brand-accent); }
.ma .ket-ikon { --text-dim: var(--brand-muted); --green: var(--brand-accent); }
</style>
