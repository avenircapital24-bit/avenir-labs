<script setup>
import { computed, nextTick, reactive, ref } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import PublicLayout from '@/Layouts/PublicLayout.vue';
import Keterangan from '@/Pages/AvenirTerminal/Partials/Keterangan.vue';
import FormKunci from '@/Components/MyAvenir/Studio/FormKunci.vue';
import FormSoal from '@/Components/MyAvenir/Studio/FormSoal.vue';
import HasilUji from '@/Components/MyAvenir/Studio/HasilUji.vue';
import Putusan from '@/Components/MyAvenir/Studio/Putusan.vue';
import { angka, waktu } from '@/Composables/useMyAvenir';
import { STATUS, useStudio } from '@/Composables/useStudio';
import '@/Components/MyAvenir/dasar.css';

const props = defineProps({ keadaan: { type: Object, required: true } });
const { keadaan, kasus, kunci, sibuk, galat, kirim, buka, tutup, bukaKunci } = useStudio(props.keadaan);

const bagian = ref(props.keadaan.peran || !props.keadaan.admin ? 'kasus' : 'tim');
const BAGIAN = computed(() => [['kasus', 'Kasus', true], ['rubrik', 'Rubrik', !!keadaan.value.peran], ['tim', 'Peran', keadaan.value.admin], ['catatan', 'Log akses', keadaan.value.admin || keadaan.value.peran === 'reviewer']].filter((b) => b[2]));
const form = ref(''); // baru, soal, kunci
const rinci = ref(null);

function baru() { tutup(); form.value = 'baru'; }
function semua() { tutup(); form.value = ''; }
async function pilih(id) { if (await buka(id)) { form.value = ''; await nextTick(); rinci.value?.focus({ preventScroll: true }); if (window.matchMedia('(max-width: 899.98px)').matches) window.scrollTo({ top: 0 }); } }
async function simpan(nama, ke, isi) { if (await kirim(nama, ke, isi)) form.value = ''; }
async function ubahKunci() { if (kasus.value.ada_kunci && !kunci.value) await bukaKunci(); if (!galat.value) form.value = 'kunci'; }
const di = (ke) => `/kasus/${kasus.value.id}${ke}`;
function skor(k) {
  const arah = k.otomatis_lalu == null || k.otomatis === k.otomatis_lalu ? '' : k.otomatis > k.otomatis_lalu ? ', naik' : ', turun';
  return k.total != null ? angka(k.total) : k.otomatis != null ? `${angka(k.otomatis)} dari 60${arah}` : '';
}
const kosong = computed(() => !keadaan.value.kasus.length);

const bobot = reactive({});
const ubahRubrik = ref(false);
function mulaiRubrik() { keadaan.value.rubrik.bagian.forEach((b) => { bobot[b.kunci] = b.bobot; }); ubahRubrik.value = true; }
const jumlah = computed(() => Object.values(bobot).reduce((a, b) => a + (+b || 0), 0));
async function simpanRubrik() { if (await kirim('rubrik', '/rubrik', { dasar: keadaan.value.rubrik.versi, bobot })) ubahRubrik.value = false; }
const AKSI = { 'daftar.lihat': 'Membuka daftar kasus', 'kasus.buka': 'Membuka kasus', 'kunci.buka': 'Membuka kunci', 'kunci.tulis': 'Menulis kunci', 'kasus.buat': 'Membuat kasus', 'soal.ubah': 'Mengubah soal', 'kasus.ajukan': 'Mengajukan kasus', 'kasus.putus': 'Memutuskan kasus', 'uji.jalankan': 'Menjalankan uji', 'uji.ulang': 'Uji ulang semua', 'nilai.tulis': 'Menilai', 'nilai.putus': 'Memutuskan nilai', 'rubrik.ubah': 'Mengubah rubrik', 'peran.atur': 'Mengatur peran', 'contoh.isi': 'Memasukkan kasus contoh' };
</script>

<template>
  <Head title="Training Studio"><meta head-key="robots" name="robots" content="noindex, nofollow"></Head>
  <PublicLayout active="my-avenir">
    <div class="ma st">
      <header class="kepala">
        <h1>Training Studio</h1><p class="demo">Internal, data contoh</p>
        <Link href="/my-avenir" class="kembali">My Avenir</Link>
      </header>
      <nav class="bagian" aria-label="Bagian Training Studio">
        <button v-for="[k, n] in BAGIAN" :key="k" type="button" :aria-current="bagian === k ? 'true' : undefined" @click="bagian = k">{{ n }}</button>
        <span v-if="keadaan.peran" class="peranku">Peranmu {{ keadaan.peran }}</span>
      </nav>
      <p v-if="galat" class="galat" role="alert">{{ galat }}</p>

      <div v-if="bagian === 'kasus'" class="dua-kolom" :data-buka="!!kasus || form === 'baru'">
        <section class="daftar-kasus" aria-label="Daftar kasus">
          <p v-if="!keadaan.peran" class="kosong isi">Kamu belum punya peran di Studio. Admin yang memberikannya di bagian Peran.</p>
          <template v-else>
            <div class="aksi alat">
              <button v-if="keadaan.peran === 'analis'" type="button" class="utama" @click="baru">Kasus baru</button>
              <button v-if="keadaan.peran === 'reviewer'" type="button" class="utama" :disabled="!!sibuk || !keadaan.kasus.some((k) => k.status === 'disetujui')" @click="kirim('ulang', '/uji-ulang')">{{ sibuk === 'ulang' ? 'Menguji' : 'Uji ulang semua' }}</button>
              <button type="button" :disabled="!!sibuk" @click="kirim('contoh', '/contoh')">{{ keadaan.peran === 'analis' ? 'Isi 10 kasus contoh' : 'Isi kunci ujian contoh' }}</button>
              <Keterangan nama="Cara kerjanya"><p>Analis menulis soal, orang lain menyetujui, agent mengerjakan, lalu nilainya disetujui reviewer.</p><p>Pembuat tidak bisa menyetujui buatannya sendiri. Kunci kasus ujian cuma dipegang reviewer, dan tidak pernah dikirim ke agent.</p></Keterangan>
            </div>
            <p v-if="kosong" class="kosong isi">Belum ada kasus.</p>
            <ul>
              <li v-for="k in keadaan.kasus" :key="k.id">
                <button type="button" class="baris" :aria-current="kasus?.id === k.id ? 'true' : undefined" @click="pilih(k.id)">
                  <span class="atas"><b>{{ k.nomor }}</b> {{ k.jenis }}, {{ k.kategori }}<span class="nilai" :data-kritis="k.kritis">{{ skor(k) }}</span></span>
                  <span class="tanya">{{ k.soal }}</span><span class="ket">{{ STATUS[k.status] }}<template v-if="!k.ada_kunci">, belum ada kunci</template></span>
                </button>
              </li>
            </ul>
          </template>
        </section>

        <section v-if="form === 'baru'" class="rinci" aria-label="Kasus baru"><h2>Kasus baru</h2><FormSoal :sibuk="sibuk" @simpan="(x) => simpan('buat', '/kasus', x)" @batal="form = ''" /></section>
        <section v-else-if="kasus" ref="rinci" class="rinci" tabindex="-1" :aria-label="`Kasus ${kasus.nomor}`">
          <button type="button" class="tautan balik" @click="semua">Semua kasus</button>
          <h2>{{ kasus.nomor }}, {{ kasus.jenis }}</h2>
          <p class="ket">{{ STATUS[kasus.status] }}. Soal versi {{ kasus.soal_versi }}.</p>

          <FormSoal v-if="form === 'soal'" :awal="{ versi: kasus.soal_versi, ...kasus.riwayat[0] }" :sibuk="sibuk" @simpan="(x) => simpan('soal', di('/soal'), x)" @batal="form = ''" />
          <template v-else><p class="soal">{{ kasus.riwayat[0].soal }}</p><p class="ket">Data {{ kasus.riwayat[0].alat.join(' dan ') }}, {{ kasus.riwayat[0].per }}</p></template>

          <div v-if="!form" class="aksi">
            <button v-if="kasus.boleh.ajukan" type="button" class="utama" :disabled="!!sibuk" @click="kirim('ajukan', di('/ajukan'))">Ajukan ke reviewer</button>
            <button v-if="kasus.boleh.jalankan" type="button" class="utama" :disabled="!!sibuk" @click="kirim('jalankan', di('/jalankan'))">{{ sibuk === 'jalankan' ? 'Mengerjakan' : 'Jalankan' }}</button>
            <button v-if="kasus.boleh.soal" type="button" @click="form = 'soal'">Ubah soal</button>
            <button v-if="kasus.boleh.tulisKunci" type="button" :disabled="!!sibuk" @click="ubahKunci">{{ kasus.ada_kunci ? 'Ubah kunci' : 'Tulis kunci' }}</button>
            <button v-if="kasus.boleh.kunci && kasus.ada_kunci && !kunci" type="button" :disabled="!!sibuk" @click="bukaKunci">Buka kunci</button>
          </div>
          <Putusan v-if="!form && kasus.boleh.putus" apa="kasus" :ujian="kasus.jenis === 'ujian'" :sibuk="sibuk" @putus="(p) => kirim('putus', di('/putusan'), { versi: kasus.versi, ...p })" />

          <FormKunci v-if="form === 'kunci'" :awal="kunci?.[0]" :versi="kasus.kunci_versi ?? 0" :sibuk="sibuk" @simpan="(x) => simpan('kunci', di('/kunci'), x)" @batal="form = ''" />
          <div v-else-if="kunci?.length" class="kunci"><h3>Kunci versi {{ kunci[0].versi }}</h3>
            <p v-if="kunci[0].menolak">Agent harus menolak atau bilang datanya tidak ada.</p>
            <ul v-else><li v-for="h in kunci[0].hitungan" :key="h.nama">{{ h.nama }}: <b>{{ angka(h.nilai, 2) }}</b>, selisih paling besar {{ angka(h.toleransi, 2) }}</li><li>{{ kunci[0].sumber }}, {{ kunci[0].per }}</li></ul>
            <ul v-if="kunci[0].poin.length"><li v-for="p in kunci[0].poin" :key="p">{{ p }}</li></ul>
            <p class="ket">Pembukaan kunci ini tercatat.</p></div>

          <template v-if="kasus.hasil.length"><h3>Hasil terakhir, {{ waktu(kasus.hasil[0].waktu) }}</h3>
            <HasilUji :hasil="kasus.hasil[0]" :rubrik="keadaan.rubrik" :sibuk="sibuk" :kirim="kirim" /></template>
          <p v-else-if="kasus.jenis === 'ujian' && keadaan.peran === 'analis'" class="ket">Kunci dan hasil kasus ujian cuma bisa dibuka reviewer.</p>

          <details><summary>Riwayat</summary><ul class="riwayat">
            <li v-for="p in kasus.putusan" :key="`p${p.versi}`">{{ p.setuju ? 'Disetujui' : 'Dikembalikan' }} {{ p.oleh }}, {{ waktu(p.waktu) }}<template v-if="p.catatan">: {{ p.catatan }}</template></li>
            <li v-for="h in kasus.hasil" :key="h.id">Diuji {{ waktu(h.waktu) }}: soal versi {{ h.soal_versi }}, kunci versi {{ h.kunci_versi }}, agent {{ h.agen_versi }}, data {{ h.data }}<template v-if="h.nilai[0]">, nilai {{ angka(h.nilai[0].total) }}</template></li>
            <li v-for="v in kasus.riwayat" :key="`v${v.versi}`">Soal versi {{ v.versi }}, {{ v.oleh }}, {{ waktu(v.waktu) }}: {{ v.soal }}</li>
          </ul></details>
        </section>
        <p v-else class="rinci kosong pilih">Pilih satu kasus untuk melihat isinya.</p>
      </div>

      <section v-else-if="bagian === 'rubrik'" class="lebar" aria-label="Rubrik">
        <h2>Rubrik versi {{ keadaan.rubrik.versi }}</h2>
        <form @submit.prevent="simpanRubrik"><table><tbody><tr v-for="b in keadaan.rubrik.bagian" :key="b.kunci"><th scope="row">{{ b.nama }}<small>{{ b.orang ? ' dinilai orang' : ' otomatis' }}</small></th><td><input v-if="ubahRubrik" v-model.number="bobot[b.kunci]" type="number" min="0" max="100" :aria-label="`Bobot ${b.nama}`" required><template v-else>{{ b.bobot }}</template></td></tr></tbody><tfoot><tr><th scope="row">Jumlah</th><td>{{ ubahRubrik ? jumlah : 100 }}</td></tr></tfoot></table>
          <div v-if="keadaan.peran === 'reviewer'" class="aksi"><template v-if="ubahRubrik"><button type="submit" class="utama" :disabled="!!sibuk || jumlah !== 100">Simpan versi {{ keadaan.rubrik.versi + 1 }}</button><button type="button" @click="ubahRubrik = false">Batal</button></template><button v-else type="button" @click="mulaiRubrik">Ubah bobot</button></div></form>
        <p class="ket">Hasil lama tetap memakai versi rubrik waktu ia diuji.</p>
      </section>

      <section v-else-if="bagian === 'tim'" class="lebar" aria-label="Peran">
        <h2>Peran<Keterangan nama="Peran"><p>Satu orang satu peran. Kasus ujian butuh dua reviewer, satu menulis kuncinya dan satu lagi menyetujui.</p><p>Orang yang pernah membuka kasus sebagai reviewer tidak bisa menjadi analis.</p></Keterangan></h2>
        <ul class="tim"><li v-for="u in keadaan.tim" :key="u.id"><span><b>{{ u.nama }}</b><small>{{ u.email }}</small></span><select :value="u.peran ?? ''" :disabled="!!sibuk" :aria-label="`Peran ${u.nama}`" @change="(e) => { const s = e.target; kirim('peran', '/peran', { id: u.id, peran: s.value || null }).then((ok) => { if (!ok) s.value = u.peran ?? ''; }); }"><option value="">Tanpa peran</option><option value="analis">Analis</option><option value="reviewer">Reviewer</option></select></li></ul>
      </section>

      <section v-else class="lebar" aria-label="Log akses">
        <h2>Log akses</h2>
        <ul class="log"><li v-for="c in keadaan.catatan" :key="c.id" :data-tolak="!c.boleh"><time :datetime="c.waktu">{{ waktu(c.waktu) }}</time><span><b v-if="!c.boleh">Ditolak:&nbsp;</b>{{ [AKSI[c.aksi] ?? c.aksi, c.sasaran].filter(Boolean).join(' ') }}<small>{{ c.nama }}<template v-if="c.peran">, {{ c.peran }}</template></small></span></li></ul>
        <p v-if="!keadaan.catatan.length" class="kosong">Belum ada catatan.</p>
      </section>
    </div>
  </PublicLayout>
</template>

<style>
.st { min-height: 60dvh; }
.st .kembali { margin-left: auto; font-size: 12.5px; font-weight: 600; color: var(--brand-link); text-decoration: underline; text-underline-offset: 3px; white-space: nowrap; }
.st .bagian { display: flex; align-items: center; overflow-x: auto; padding: 0 14px; border-bottom: 1px solid var(--brand-border); scrollbar-width: none; }
.st .bagian button { flex: none; min-height: 42px; padding: 0 10px; border: 0; border-bottom: 2px solid transparent; border-radius: 0; background: none; font-size: 13px; color: var(--brand-muted); }
.st .bagian button[aria-current] { border-bottom-color: var(--brand-accent); color: var(--brand-ink); font-weight: 700; }
.st .peranku { margin-left: auto; padding-inline: 10px; font-size: 12.5px; color: var(--brand-muted); white-space: nowrap; }
.st .galat { padding: 10px 24px; border-bottom: 1px solid var(--brand-border); color: var(--status-down); line-height: 1.45; }
.st .ket, .st small { font-size: 12.5px; line-height: 1.45; color: var(--brand-muted); font-weight: 400; }
.st .ket { margin-top: 6px; overflow-wrap: anywhere; }
.st small { display: block; }
.st h3 { margin: 18px 0 6px; font-size: 13.5px; font-weight: 700; }

.st .dua-kolom { display: grid; grid-template-columns: minmax(300px, 400px) minmax(0, 1fr); }
.st .daftar-kasus { border-right: 1px solid var(--brand-border); }
.st .alat { align-items: center; margin: 0; padding: 12px 20px; border-bottom: 1px solid var(--brand-border); }
.st .isi { padding: 16px 20px; }
.st .baris { display: block; width: 100%; padding: 10px 20px 11px; border: 0; border-bottom: 1px solid var(--brand-border); border-radius: 0; background: none; text-align: left; font-weight: 400; }
.st .baris[aria-current] { background: var(--brand-soft); }
.st .atas { display: flex; gap: 6px; font-size: 12.5px; color: var(--brand-muted); }
.st .atas b { color: var(--brand-ink); }
.st .nilai { margin-left: auto; font-weight: 700; color: var(--brand-ink); white-space: nowrap; }
.st .nilai[data-kritis=true], .st .kritis { color: var(--status-down); }
.st .tanya { display: block; margin-top: 2px; font-size: 13.5px; line-height: 1.45; overflow-wrap: anywhere; }
.st .baris .ket { display: block; margin-top: 2px; }

.st .rinci { min-width: 0; padding: 16px 24px 28px; background: var(--brand-surface); }
.st .rinci:focus { outline: 0; }
.st .rinci > * { max-width: 720px; }
.st .balik { display: none; }
.st .soal { margin-top: 12px; font-size: 16px; font-weight: 600; line-height: 1.45; overflow-wrap: anywhere; }
.st .kunci { margin-top: 14px; padding: 2px 14px 12px; border: 1px solid var(--brand-border); border-radius: 6px; line-height: 1.55; }
.st .kunci h3 { margin-top: 10px; }
.st .kunci ul + ul { margin-top: 6px; color: var(--brand-muted); }
.st blockquote { margin: 0 0 10px; padding: 10px 14px; border-radius: 6px; background: var(--brand-soft); line-height: 1.55; overflow-wrap: anywhere; }
.st blockquote footer { margin-top: 5px; font-size: 12px; color: var(--brand-muted); }
.st .kritis { margin-bottom: 8px; font-weight: 650; }
.st .cek { display: flex; flex-wrap: wrap; gap: 3px 16px; margin-bottom: 8px; font-size: 12.5px; }
.st .cek b { font-weight: 650; color: var(--status-up); }
.st .cek [data-ok=false] b { color: var(--status-down); }
.st table { width: 100%; border-collapse: collapse; font-size: 13px; }
.st th, .st td { padding: 7px 0 7px 10px; border-top: 1px solid var(--brand-border); text-align: right; font-weight: 500; }
.st tr > :first-child { padding-left: 0; text-align: left; }
.st thead th { border-top: 0; font-size: 12px; color: var(--brand-muted); }
.st tfoot { font-weight: 700; }
.st tfoot th, .st tfoot td { font-weight: 700; }
.st td input { width: 76px; padding: 4px 8px; text-align: right; }
.st details { margin-top: 20px; border-top: 1px solid var(--brand-border); padding-top: 10px; }
.st summary { width: fit-content; font-weight: 600; cursor: pointer; }
.st .riwayat li { padding: 6px 0; font-size: 12.5px; line-height: 1.45; color: var(--brand-muted); overflow-wrap: anywhere; }

.st form.isian, .st .hasil form { display: grid; gap: 12px; margin-top: 12px; }
.st label { display: grid; gap: 4px; font-size: 12.5px; font-weight: 600; color: var(--brand-muted); }
.st fieldset { display: flex; flex-wrap: wrap; gap: 6px 16px; margin: 0; padding: 0; border: 0; }
.st legend { margin-bottom: 6px; font-size: 12.5px; font-weight: 600; color: var(--brand-muted); }
.st .centang { display: flex; align-items: center; gap: 7px; font-weight: 500; color: var(--brand-ink); }
.st input[type=checkbox] { flex: none; width: 16px; height: 16px; padding: 0; border-radius: 3px; accent-color: var(--brand-primary); }
.st input[type=checkbox]:checked { background-color: var(--brand-primary); }
.st select { min-height: 34px; padding: 4px 30px 4px 10px; border: 1px solid var(--brand-border); border-radius: 6px; background-color: var(--brand-paper); font-size: 13px; color: var(--brand-ink); }
.st select:focus-visible { outline: 2px solid var(--brand-focus); outline-offset: 1px; }
.st .dua { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 12px; }
.st .hitungan { display: grid; grid-template-columns: minmax(0, 1fr) 96px 80px auto; align-items: end; gap: 6px; width: 100%; }
.st .hitungan button { min-height: 38px; }

.st .lebar { max-width: 760px; padding: 16px 24px 28px; }
.st .lebar h2 { margin-bottom: 10px; }
.st .tim li, .st .log li { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 9px 0; border-top: 1px solid var(--brand-border); }
.st .tim span { min-width: 0; overflow-wrap: anywhere; }
.st .log li { align-items: flex-start; justify-content: flex-start; line-height: 1.4; }
.st .log time { flex: none; width: 92px; font-size: 12.5px; color: var(--brand-muted); }
.st .log [data-tolak=true] b { color: var(--status-down); }

@media (max-width: 899.98px) {
  .st .dua-kolom { display: block; }
  .st .daftar-kasus { border-right: 0; }
  .st [data-buka=true] .daftar-kasus, .st .pilih { display: none; }
  .st .balik { display: inline-block; margin-bottom: 6px; }
}
@media (max-width: 639.98px) {
  .st .bagian { padding: 0 2px; }
  .st .galat, .st .lebar, .st .rinci { padding-inline: 12px; }
  .st .alat, .st .baris, .st .isi { padding-inline: 12px; }
  .st .hitungan { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr) auto; }
  .st .hitungan > :first-child { grid-column: 1 / 4; }
}
</style>
