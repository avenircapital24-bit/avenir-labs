<script setup>
import { nextTick, onMounted, ref, watch } from 'vue';
import { ArrowUp, MicOff } from 'lucide-vue-next';
import Keterangan from '@/Pages/AvenirTerminal/Partials/Keterangan.vue';
import { angka, waktu } from '@/Composables/useMyAvenir';

const props = defineProps({
  pesan: { type: Array, required: true }, misi: { type: Array, required: true }, tesis: { type: Array, required: true }, saran: { type: Array, required: true },
  asli: Boolean, sibuk: { type: String, default: '' }, terkirim: { type: String, default: '' }, galat: { type: String, default: '' }, kirim: { type: Function, required: true },
});
const emit = defineEmits(['ubah', 'revisi', 'data']);
const isi = ref(''), daftar = ref(null), kotak = ref(null);

const statusMisi = (id) => props.misi.find((m) => m.id === id)?.status ?? 'dihentikan';
const sudahMasuk = (p) => props.tesis.some((t) => t.riwayat.some((v) => v.kejadian_id === p.lampiran.kejadian_id));
const terisi = (p) => p.lampiran.baris.filter((b) => b[1] !== null);
// Kartu lama belum membawa catatan dan tidak mencatat sebabnya, jadi cuma disebut belum terbaca
const catatan = (p) => { const x = p.lampiran.baris.filter((b) => b[1] === null).map((b) => b[0]); return p.lampiran.catatan ?? (x.length ? `Belum terbaca waktu kartu ini dibuat: ${x.join(', ')}. Tanyakan lagi untuk data terbarunya.` : ''); };
const uang = (x, j) => (j === 'persen' ? `${angka(x)}%` : `Rp${angka(x)} B`);

async function kirimkan(teks = isi.value) {
  const x = teks.trim();
  if (!x || props.sibuk) return;
  isi.value = ''; tinggiKotak();
  if (!(await props.kirim(x)) && !isi.value) { isi.value = x; tinggiKotak(); }
}
function tinggiKotak() { nextTick(() => { const k = kotak.value; if (k) { k.style.height = 'auto'; k.style.height = `${Math.min(k.scrollHeight, 132)}px`; } }); }
function enter(e) { if (!e.shiftKey && !e.isComposing) { e.preventDefault(); kirimkan(); } }
const keBawah = () => nextTick(() => { if (daftar.value) daftar.value.scrollTop = daftar.value.scrollHeight; });
onMounted(keBawah);
watch(() => [props.pesan.at(-1)?.id, props.terkirim], keBawah);
defineExpose({ fokus: (x) => { if (x) isi.value = x; tinggiKotak(); kotak.value?.focus(); } });
</script>

<template>
  <section aria-label="Percakapan dengan agent" class="percakapan">
    <div ref="daftar" class="daftar" role="log" aria-live="polite" tabindex="0" aria-label="Isi percakapan">
      <div v-if="!pesan.length && !terkirim" class="awal">
        <p>Titipkan satu pekerjaan, atau tanya soal datanya. {{ asli ? 'Jawabanku masih dari aturan tetap, belum AI. Angkanya dari data Avenir, dengan tanggal dan sumbernya.' : 'Aku masih versi contoh, jadi jawabanku dari aturan tetap dan datanya karangan.' }}</p>
      </div>
      <article v-for="p in pesan" :key="p.id" :class="p.peran">
        <p class="isi">{{ p.isi }}</p>
        <template v-if="p.lampiran">
          <div v-if="p.lampiran.jenis === 'misi'" class="kartu">
            <h3>Memantau {{ p.lampiran.kode }}</h3>
            <ul><li v-for="x in p.lampiran.pemicu" :key="x">{{ x }}</li></ul>
            <div v-if="statusMisi(p.lampiran.misi_id) === 'usulan'" class="aksi">
              <button type="button" class="utama" :disabled="!!sibuk" @click="emit('ubah', p.lampiran.misi_id, 'berjalan')">Setujui</button>
              <button type="button" :disabled="!!sibuk" @click="emit('ubah', p.lampiran.misi_id, 'dihentikan')">Batalkan</button>
            </div>
            <p v-else class="ket">{{ { berjalan: 'Sudah kamu setujui, misinya berjalan.', jeda: 'Misinya sedang dijeda.', dihentikan: 'Tidak dijalankan lagi.' }[statusMisi(p.lampiran.misi_id)] }}</p>
          </div>
          <div v-else-if="p.lampiran.jenis === 'simulasi'" class="kartu">
            <h3>{{ p.lampiran.judul }}</h3>
            <table><thead><tr><th scope="col">{{ p.lampiran.per }}</th><th scope="col">Sekarang</th><th scope="col">Simulasi</th></tr></thead>
              <tbody><tr v-for="[n, a, b, j] in p.lampiran.baris" :key="n"><th scope="row">{{ n }}</th><td>{{ uang(a, j) }}</td><td>{{ uang(b, j) }}</td></tr></tbody></table>
            <p class="ket">Anggapannya: {{ p.lampiran.asumsi.map((x) => x.charAt(0).toLowerCase() + x.slice(1)).join('; ') }}.</p>
          </div>
          <div v-else-if="p.lampiran.jenis === 'kartu'" class="kartu">
            <h3>{{ p.lampiran.judul }}</h3>
            <template v-for="([n, v, s, panel], i) in terisi(p)" :key="n">
              <p class="satu-data"><span>{{ n }}</span><b>{{ v }}</b></p>
              <button v-if="s !== terisi(p)[i + 1]?.[2]" type="button" class="tautan asal" @click="emit('data', panel, p.lampiran.kode)">{{ s }}</button>
            </template>
            <p v-if="catatan(p)" class="ket">{{ catatan(p) }}</p>
          </div>
          <div v-else-if="p.lampiran.jenis === 'pemicu'" class="aksi">
            <button type="button" @click="emit('data', p.lampiran.panel, p.lampiran.kode)">Lihat datanya</button>
            <span v-if="sudahMasuk(p)" class="ket">Sudah masuk ke tesis.</span>
            <button v-else type="button" class="utama" :disabled="!!sibuk" @click="emit('revisi', p.lampiran.kejadian_id)">Tambahkan ke risiko tesis</button>
          </div>
          <div v-else-if="p.lampiran.jenis === 'saran'" class="saran"><button v-for="s in p.lampiran.isi" :key="s" type="button" :disabled="!!sibuk" @click="kirimkan(s)">{{ s }}</button></div>
          <p v-if="p.lampiran.sumber" class="sumber"><button v-if="p.lampiran.jenis === 'sumber'" type="button" class="tautan" @click="emit('data', p.lampiran.panel, p.lampiran.kode)">{{ p.lampiran.sumber }}</button><template v-else>{{ p.lampiran.sumber }}</template>, {{ p.lampiran.per }}</p>
        </template>
        <time :datetime="p.waktu">{{ waktu(p.waktu) }}</time>
      </article>
      <article v-if="terkirim" class="pengguna"><p class="isi">{{ terkirim }}</p></article>
    </div>

    <div class="bawah">
      <p v-if="galat" class="galat" role="alert">{{ galat }}</p>
      <div v-if="!pesan.length" class="saran"><button v-for="s in saran" :key="s" type="button" :disabled="!!sibuk" @click="kirimkan(s)">{{ s }}</button></div>
      <form @submit.prevent="kirimkan()">
        <textarea ref="kotak" v-model="isi" rows="1" maxlength="1000" placeholder="Titipkan pekerjaan atau tanya datanya" aria-label="Pesan untuk agent" @input="tinggiKotak" @keydown.enter="enter" />
        <button type="submit" class="utama ikon" :disabled="!isi.trim() || !!sibuk" aria-label="Kirim"><ArrowUp :size="17" aria-hidden="true" /></button>
      </form>
      <p class="suara"><MicOff :size="13" aria-hidden="true" /> Suara belum aktif<Keterangan nama="Suara"><p>Nanti kamu bisa menahan tombol untuk bicara dan mendengar jawabannya. Sekarang belum ada yang merekam, dan halaman ini tidak meminta izin mikrofon.</p></Keterangan></p>
    </div>
  </section>
</template>

<style scoped>
.percakapan { display: flex; flex-direction: column; min-height: 0; }
.daftar { flex: 1; min-height: 0; overflow-y: auto; overscroll-behavior: contain; padding: 4px 16px 12px; scrollbar-width: thin; }
.daftar:focus-visible { outline: 2px solid var(--brand-focus); outline-offset: -2px; }
.awal { max-width: 46ch; margin: 6px auto 0; text-align: center; line-height: 1.55; color: var(--brand-muted); }
article { max-width: 620px; margin: 0 auto; padding: 10px 0; }
.isi { line-height: 1.55; white-space: pre-line; overflow-wrap: anywhere; }
.pengguna { display: flex; flex-direction: column; align-items: flex-end; }
.pengguna .isi { max-width: 85%; padding: 7px 12px; border-radius: 8px; background: var(--brand-soft); }
time { display: block; margin-top: 3px; font-size: 11.5px; color: var(--brand-muted); }
.kartu { margin-top: 8px; padding: 10px 12px 12px; border: 1px solid var(--brand-border); border-radius: 8px; background: var(--brand-surface); }
.kartu h3 { font-size: 13.5px; font-weight: 700; }
.kartu ul { margin-top: 4px; line-height: 1.5; }
.kartu li { padding-left: 12px; position: relative; }
.kartu li::before { content: ''; position: absolute; left: 1px; top: .68em; width: 4px; height: 4px; border-radius: 50%; background: var(--brand-muted); }
table { width: 100%; margin-top: 6px; border-collapse: collapse; font-size: 13px; }
th, td { padding: 6px 0 6px 8px; border-top: 1px solid var(--brand-border); text-align: right; font-weight: 500; }
thead th { border-top: 0; font-size: 12px; color: var(--brand-muted); }
tr > :first-child { padding-left: 0; text-align: left; font-weight: 400; color: var(--brand-muted); }
td:last-child { font-weight: 700; }
.satu-data { display: flex; justify-content: space-between; gap: 14px; margin-top: 6px; padding-top: 6px; border-top: 1px solid var(--brand-border); font-size: 13px; line-height: 1.4; }
.satu-data span { flex: none; color: var(--brand-muted); }
.satu-data b { min-width: 0; font-weight: 700; text-align: right; overflow-wrap: anywhere; }
.ma .kartu .asal { display: block; margin-top: 3px; padding: 0; font-size: 11.5px; font-weight: 400; line-height: 1.4; text-align: left; color: var(--brand-muted); }
.ket { margin-top: 8px; font-size: 12.5px; line-height: 1.45; color: var(--brand-muted); }
.aksi .ket { margin: 0; align-self: center; }
.saran { display: flex; flex-wrap: wrap; gap: 6px; margin: 8px 0; }
.bawah .saran { justify-content: center; max-width: 620px; margin: 0 auto 10px; }
.saran button { text-align: left; font-weight: 500; }
.bawah { padding: 10px 16px 8px; border-top: 1px solid var(--brand-border); background: var(--brand-surface); }
form { display: flex; align-items: flex-end; gap: 8px; max-width: 620px; margin: 0 auto; }
form textarea { flex: 1; min-width: 0; resize: none; }
.ikon { display: grid; place-items: center; width: 40px; min-height: 40px; padding: 0; }
.suara { display: flex; align-items: center; justify-content: center; gap: 5px; margin-top: 7px; font-size: 12px; color: var(--brand-muted); }
.galat { max-width: 620px; margin: 0 auto 8px; font-size: 13px; line-height: 1.45; color: var(--status-down); }
</style>
