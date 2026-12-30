<script setup>
import { computed, nextTick, onMounted, ref, watch } from 'vue';
import { ArrowUp, Mic, Square, Volume2 } from 'lucide-vue-next';
import Keterangan from '@/Pages/AvenirTerminal/Partials/Keterangan.vue';
import { angka, waktu } from '@/Composables/useMyAvenir';
import { bacaanPesan, lisanPesan, ucapan, useSuara } from '@/Composables/useSuara';

const props = defineProps({
  pesan: { type: Array, required: true }, misi: { type: Array, required: true }, tesis: { type: Array, required: true }, saran: { type: Array, required: true },
  asli: Boolean, sibuk: { type: String, default: '' }, terkirim: { type: String, default: '' }, jawaban: { type: String, default: '' }, tahap: { type: String, default: '' }, ai: { type: Object, default: null }, galat: { type: String, default: '' }, kirim: { type: Function, required: true },
});
const emit = defineEmits(['ubah', 'revisi', 'data', 'suara', 'denyut', 'saklar']);
const isi = ref(''), daftar = ref(null), kotak = ref(null);

const statusMisi = (id) => props.misi.find((m) => m.id === id)?.status ?? 'dihentikan';
const sudahMasuk = (p) => props.tesis.some((t) => t.riwayat.some((v) => v.kejadian_id === p.lampiran.kejadian_id));
const terisi = (p) => p.lampiran.baris.filter((b) => b[1] !== null);
// Kartu lama belum membawa catatan dan tidak mencatat sebabnya, jadi cuma disebut belum terbaca
const catatan = (p) => { const x = p.lampiran.baris.filter((b) => b[1] === null).map((b) => b[0]); return p.lampiran.catatan ?? (x.length ? `Belum terbaca waktu kartu ini dibuat: ${x.join(', ')}. Tanyakan lagi untuk data terbarunya.` : ''); };
const uang = (x, j) => (j === 'persen' ? `${angka(x)}%` : `Rp${angka(x)} B`);

const { bisaBicara, bisaBaca, takBisaBaca, tanpaSuaraId, sesi, terdengar, membaca, galat: galatSuara, mulai, selesai, ajukan, potongJawaban, bacakan, diam } = useSuara((x) => emit('denyut', x));
// Bola agent di atas ikut keadaan suaranya. Bacaan lewat tombol Bacakan juga dihitung bicara.
watch([() => (membaca.value !== null || (sesi.value === 'jawab' && bisaBaca.value) ? 'bicara' : { dengar: 'dengar', cari: 'cari' }[sesi.value] ?? ''), () => !!sesi.value], ([x, ada]) => emit('suara', x, ada));
const SESI = { dengar: ['Mendengarkan', 'Bicara saja, langsung dijawab.'], cari: ['Mencari jawaban', ''], jawab: ['Menjawab', 'Jawabannya ada di percakapan.'] };
const kataSuara = computed(() => {
  if (!bisaBicara.value && takBisaBaca.value === 'peramban') return 'Peramban ini belum mendukung suara. Coba di Chrome.';
  return [
    !bisaBicara.value && 'Peramban ini belum bisa mendengar suara. Untuk bicara dengan agent, buka di Chrome.',
    !bisaBicara.value && bisaBaca.value && 'Jawabannya tetap bisa dibacakan.',
    takBisaBaca.value === 'peramban' && 'Jawabannya belum bisa dibacakan di peramban ini.',
    takBisaBaca.value === 'perangkat' && 'Belum ada suara yang terpasang di perangkat ini, jadi jawabannya belum bisa dibacakan.',
    tanpaSuaraId.value && 'Suara bahasa Indonesia belum terpasang di perangkat ini, jadi logatnya bisa terdengar asing.',
  ].filter(Boolean).join(' ');
});

let sebabTerucap = '';
watch(sesi, (x) => { if (!x) sebabTerucap = ''; });
/** Satu pertanyaan lewat suara. null: percakapannya sudah tidak terlihat, jadi tidak dibacakan. */
async function tanyaSuara(teks) {
  // Rincian jawaban sebelumnya bisa masih ditulis waktu intinya sudah selesai dibacakan
  while (props.sibuk && terlihat()) await new Promise((r) => setTimeout(r, 200));
  return new Promise((jawab) => {
    const inti = (x) => jawab(terlihat() ? { ok: true, id: -1, lisan: ucapan(x) } : null);
    props.kirim(teks, { suara: true, inti }).then(async (ok) => {
      await nextTick();
      if (!terlihat()) return jawab(null);
      const p = props.pesan.at(-1);
      if (!ok || p?.peran !== 'agen') return jawab({ ok: false, lisan: props.galat || 'Agent belum bisa menjawab. Coba tanya lagi.' });
      // Sebab AI-nya tidak dipakai cukup diucapkan sekali per percakapan. Di layar tetap tertulis di tiap jawaban.
      const sebab = p.lampiran?.sebab, l = sebab && sebab === sebabTerucap ? { ...p.lampiran, sebab: null } : p.lampiran;
      sebabTerucap = sebab ?? '';
      jawab({ ok: true, id: p.id, lisan: lisanPesan({ ...p, lampiran: l }), pilihan: p.lampiran?.jenis === 'saran' && p.lampiran.isi.length <= 4 ? p.lampiran.isi : [] });
    });
  });
}
async function kirimkan(teks = isi.value) {
  const x = teks.trim();
  if (!x || props.sibuk) return;
  if (sesi.value) return ajukan(x);
  diam();
  isi.value = ''; tinggiKotak();
  if (!(await props.kirim(x)) && !isi.value) { isi.value = x; tinggiKotak(); }
}
/** Di HP percakapannya tersembunyi waktu tab lain dibuka, dan tombol Hentikan ikut tersembunyi */
const terlihat = () => !!daftar.value?.getClientRects().length;
function pindahTab() { nextTick(() => { if (!terlihat()) { selesai('Percakapannya berhenti karena tabnya ditinggal.'); diam(); } }); }
function tinggiKotak() { nextTick(() => { const k = kotak.value; if (k) { k.style.height = 'auto'; const t = k.scrollHeight + k.offsetHeight - k.clientHeight; k.style.height = `${Math.min(t, 132)}px`; k.style.overflowY = t > 132 ? 'auto' : 'hidden'; } }); }
function enter(e) { if (!e.shiftKey && !e.isComposing) { e.preventDefault(); kirimkan(); } }
// Kartu daftar bisa lebih tinggi dari layarnya, jadi berhenti di awal jawabannya supaya intinya tetap terbaca
const keBawah = () => nextTick(() => { const d = daftar.value; if (!d) return; d.scrollTop = d.scrollHeight; const a = d.lastElementChild; if (props.pesan.at(-1)?.lampiran?.daftar && !props.terkirim && a?.offsetHeight > d.clientHeight) d.scrollTop = a.offsetTop - d.offsetTop; });
onMounted(keBawah);
watch(() => [props.pesan.at(-1)?.id, props.terkirim, props.jawaban, props.tahap], keBawah);
const dolar = (x) => `US$${angka(x, 2)}`;
defineExpose({ pindahTab, fokus: (x) => { if (x) isi.value = x; tinggiKotak(); kotak.value?.focus(); } });
</script>

<template>
  <section aria-label="Percakapan dengan agent" class="percakapan">
    <div ref="daftar" class="daftar" role="log" aria-live="polite" tabindex="0" aria-label="Isi percakapan">
      <div v-if="!pesan.length && !terkirim" class="awal">
        <p>Titipkan satu pekerjaan, atau tanya soal datanya. {{ asli ? 'Angkanya dari data Avenir, dengan tanggal dan sumbernya.' : 'Aku masih versi contoh, jadi jawabanku dari aturan tetap dan datanya karangan.' }}</p>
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
          <div v-if="p.lampiran.daftar" class="kartu">
            <h3>{{ p.lampiran.daftar.judul }}</h3>
            <p v-if="p.lampiran.daftar.per" class="per">{{ p.lampiran.daftar.per }}</p>
            <ol v-if="p.lampiran.daftar.baris" class="emiten">
              <li v-for="[k, n, h, u, s] in p.lampiran.daftar.baris" :key="k"><button type="button" :aria-label="`Buka ${k}, ${n}`" @click="emit('data', 'teknikal', k)">
                <span class="nama"><b>{{ k }}</b><small>{{ n }}</small><small v-if="s" class="sebab">{{ s }}</small></span>
                <span class="harga"><b>{{ h }}</b><small v-if="u !== null" :class="u > 0 ? 'naik' : u < 0 ? 'turun' : ''">{{ u > 0 ? '+' : '' }}{{ angka(u, 2) }}%</small></span>
              </button></li>
            </ol>
            <ul v-if="p.lampiran.daftar.tautan" class="judul"><li v-for="[t, s, a] in p.lampiran.daftar.tautan" :key="a"><a :href="a" target="_blank" rel="noopener">{{ t }}</a><small>{{ s }}</small></li></ul>
            <p v-if="p.lampiran.daftar.ket" class="ket">Kriteria: {{ p.lampiran.daftar.ket }}</p>
            <p v-if="p.lampiran.daftar.catatan" class="ket">{{ p.lampiran.daftar.catatan }}</p>
          </div>
          <ul v-if="p.lampiran.rujukan?.length" class="rujukan" aria-label="Sumber data"><li v-for="x in p.lampiran.rujukan" :key="x.nama"><button v-if="x.panel" type="button" class="tautan" @click="emit('data', x.panel, x.kode)">{{ x.nama }}</button><span v-else>{{ x.nama }}</span><span v-if="x.per">{{ x.per }}</span></li></ul>
          <p v-if="p.lampiran.jenis === 'ai' && p.lampiran.catatan" class="ket">{{ p.lampiran.catatan }}</p>
          <p v-if="p.lampiran.sebab" class="ket">{{ p.lampiran.sebab }}, jadi ini jawaban dari aturan tetap.</p>
          <p v-if="p.lampiran.sumber" class="sumber"><button v-if="p.lampiran.jenis === 'sumber'" type="button" class="tautan" @click="emit('data', p.lampiran.panel, p.lampiran.kode)">{{ p.lampiran.sumber }}</button><template v-else>{{ p.lampiran.sumber }}</template>, {{ p.lampiran.per }}</p>
        </template>
        <p class="kaki"><time :datetime="p.waktu">{{ waktu(p.waktu) }}</time><button v-if="asli && bisaBaca && p.peran === 'agen'" type="button" class="tautan dengar" @click="bacakan(p.id, bacaanPesan(p))"><component :is="membaca === p.id ? Square : Volume2" :size="13" aria-hidden="true" />{{ membaca === p.id ? 'Hentikan' : 'Bacakan' }}</button></p>
      </article>
      <article v-if="terkirim" class="pengguna"><p class="isi">{{ terkirim }}</p></article>
      <article v-if="jawaban || tahap" class="agen"><p v-if="jawaban" class="isi">{{ jawaban.trim() }}</p><p v-if="tahap" class="ket">{{ tahap }}</p></article>
    </div>

    <div class="bawah">
      <p v-if="galat" class="galat" role="alert">{{ galat }}</p>
      <div v-if="!pesan.length" class="saran"><button v-for="s in saran" :key="s" type="button" :disabled="!!sibuk" @click="kirimkan(s)">{{ s }}</button></div>
      <div v-if="sesi" class="bilah" :data-sesi="sesi">
        <span class="gelombang" aria-hidden="true"><i /><i /><i /><i /></span>
        <p class="ucapan"><b>{{ SESI[sesi][0] }}</b><span>{{ terdengar || SESI[sesi][1] }}</span></p>
        <button v-if="sesi === 'jawab' && bisaBaca" type="button" @click="potongJawaban">Potong</button>
        <button type="button" class="utama" @click="selesai()">Selesai</button>
      </div>
      <form v-else @submit.prevent="kirimkan()">
        <textarea ref="kotak" v-model="isi" rows="1" maxlength="1000" placeholder="Tanya atau beri tugas" aria-label="Pesan untuk agent" @input="tinggiKotak" @keydown.enter="enter" />
        <button v-if="asli && bisaBicara" type="button" class="ikon" :disabled="!!sibuk" aria-label="Bicara dengan agent" @click="mulai(tanyaSuara)"><Mic :size="17" aria-hidden="true" /></button>
        <button type="submit" class="utama ikon" :disabled="!isi.trim() || !!sibuk" aria-label="Kirim"><ArrowUp :size="17" aria-hidden="true" /></button>
      </form>
      <template v-if="asli">
        <p v-if="galatSuara" class="suara" role="alert">{{ galatSuara }}</p>
        <p v-else-if="kataSuara" class="suara">{{ kataSuara }}</p>
        <p v-if="ai && ai.halangan" class="suara"><span>{{ ai.halangan }}. Sementara ini dijawab aturan tetap.<template v-if="ai.halangan.startsWith('Kunci')"> <a href="/admin/dashboard#kelola-setting-ai">Isi kunci</a></template></span></p>
        <p v-if="ai || bisaBicara || bisaBaca" class="suara">
          <template v-if="ai">
            AI
            <Keterangan nama="Jawaban AI">
              <p>Jawabannya ditulis AI lewat OpenRouter, angkanya dari data Avenir. Kalimat yang angkanya tidak ada di data itu tidak ditampilkan. AI tetap bisa salah memahami, jadi cek sumbernya.</p>
              <p>Yang dikirim: pertanyaanmu, beberapa pesan terakhir, dan data yang dibaca. Nama dan emailmu tidak ikut.</p>
              <p>Bulan ini {{ dolar(ai.terpakai) }} dari {{ dolar(ai.batas_bulan) }} untuk semua admin. Hari ini {{ ai.hari }} dari {{ ai.batas_hari }} pertanyaanmu.</p>
              <p><button type="button" class="tautan" :disabled="!!sibuk" @click="emit('saklar', !ai.nyala)">{{ ai.nyala ? 'Matikan AI untuk semua admin' : 'Nyalakan AI' }}</button></p>
            </Keterangan>
          </template>
          <template v-if="bisaBicara || bisaBaca">Suara</template>
          <Keterangan v-if="bisaBicara || bisaBaca" nama="Suara">
            <p v-if="bisaBicara">Tekan mikrofon sekali, lalu bicara. Pertanyaanmu langsung ke agent begitu kamu berhenti bicara, jawabannya dibacakan, lalu mikrofonnya mendengar lagi. Bilang "selesai" atau tekan Selesai untuk berhenti.</p>
            <p v-if="bisaBicara">Suaramu diubah jadi teks oleh peramban. Di Chrome dan sebagian peramban lain, suaranya dikirim ke layanan peramban itu. Avenir cuma menerima teksnya, suaranya tidak kami terima atau simpan.</p>
            <p v-if="bisaBaca">Bacaannya cuma memakai suara yang terpasang di HP atau komputermu.</p>
          </Keterangan>
        </p>
      </template>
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
.kaki { display: flex; align-items: center; gap: 12px; margin-top: 3px; font-size: 11.5px; color: var(--brand-muted); }
.ma .kaki .dengar { display: inline-flex; align-items: center; gap: 4px; color: var(--brand-muted); text-decoration: none; }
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
.per { font-size: 12px; color: var(--brand-muted); }
.kartu .emiten, .kartu .judul { margin-top: 6px; list-style: none; }
.kartu .emiten li, .kartu .judul li { padding: 0; border-top: 1px solid var(--brand-border); }
.kartu .emiten li::before, .kartu .judul li::before { content: none; }
.ma .kartu .emiten button { display: flex; justify-content: space-between; align-items: flex-start; gap: 12px; width: 100%; padding: 7px 2px; border: 0; border-radius: 4px; background: none; text-align: left; font-size: 13px; font-weight: 400; line-height: 1.35; }
.ma .kartu .emiten button:hover { background: var(--brand-soft); }
.emiten .nama { flex: 1; min-width: 0; } .emiten .harga { flex: none; text-align: right; }
.emiten small { display: block; } .emiten .nama small:not(.sebab) { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.emiten b { font-weight: 700; }
.emiten small, .judul small { font-size: 11.5px; color: var(--brand-muted); }
.emiten .naik { color: var(--status-up); } .emiten .turun { color: var(--status-down); }
.judul li { display: flex; flex-direction: column; padding: 6px 0; font-size: 13px; line-height: 1.4; }
.judul a { color: var(--brand-link); font-weight: 600; }
.rujukan { margin-top: 8px; font-size: 12px; line-height: 1.5; color: var(--brand-muted); }
.rujukan li { display: flex; flex-wrap: wrap; gap: 0 8px; }
.ma .rujukan button { padding: 0; font-size: 12px; font-weight: 500; }
.ket { margin-top: 8px; font-size: 12.5px; line-height: 1.45; color: var(--brand-muted); }
.aksi .ket { margin: 0; align-self: center; }
.saran { display: flex; flex-wrap: wrap; gap: 6px; margin: 8px 0; }
.bawah .saran { justify-content: center; max-width: 620px; margin: 0 auto 10px; }
.saran button { text-align: left; font-weight: 500; }
.bawah { padding: 10px 16px 8px; border-top: 1px solid var(--brand-border); background: var(--brand-surface); }
form { display: flex; align-items: flex-end; gap: 8px; max-width: 620px; margin: 0 auto; }
form textarea { flex: 1; min-width: 0; resize: none; overflow-y: hidden; scrollbar-width: thin; }
.ikon { display: grid; place-items: center; width: 40px; min-height: 40px; padding: 0; }
.bilah { display: flex; align-items: center; gap: 10px; max-width: 620px; min-height: 40px; margin: 0 auto; }
.ucapan { flex: 1; min-width: 0; font-size: 13px; line-height: 1.4; }
.ucapan b { display: block; font-size: 14px; font-weight: 700; color: var(--brand-accent); }
.ucapan span { display: -webkit-box; overflow: hidden; -webkit-box-orient: vertical; -webkit-line-clamp: 3; overflow-wrap: anywhere; color: var(--brand-muted); }
.gelombang { flex: none; display: flex; align-items: center; gap: 3px; height: 26px; }
.gelombang i { width: 3px; height: 8px; border-radius: 2px; background: var(--brand-accent); }
.gelombang i:nth-child(2) { height: 18px; } .gelombang i:nth-child(3) { height: 24px; } .gelombang i:nth-child(4) { height: 12px; }
.bilah[data-sesi="cari"] .gelombang i { height: 5px; background: var(--brand-muted); }
@media (prefers-reduced-motion: no-preference) {
  .gelombang i { animation: gelombang .9s ease-in-out infinite alternate; }
  .gelombang i:nth-child(2) { animation-delay: -.5s; } .gelombang i:nth-child(3) { animation-delay: -.2s; } .gelombang i:nth-child(4) { animation-delay: -.7s; }
  .bilah[data-sesi="cari"] .gelombang i { animation-duration: 1.6s; }
}
@keyframes gelombang { from { transform: scaleY(.45); } to { transform: scaleY(1); } }
.suara a { color: var(--brand-link); font-weight: 600; text-decoration: underline; text-underline-offset: 3px; }
.suara { display: flex; align-items: center; justify-content: center; gap: 5px; max-width: 620px; margin: 7px auto 0; font-size: 12px; line-height: 1.45; text-align: center; color: var(--brand-muted); }
.galat { max-width: 620px; margin: 0 auto 8px; font-size: 13px; line-height: 1.45; color: var(--status-down); }
</style>
