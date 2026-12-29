<script setup>
import { computed, reactive, ref, watch } from 'vue';
import Putusan from './Putusan.vue';
import { angka, waktu } from '@/Composables/useMyAvenir';
import { LABEL } from '@/Composables/useStudio';

const props = defineProps({ hasil: { type: Object, required: true }, rubrik: { type: Object, required: true }, sibuk: { type: String, default: '' }, kirim: { type: Function, required: true } });
const nilai = computed(() => props.hasil.nilai[0] ?? null);
const menilai = ref(false);
const x = reactive({ skor: { kelengkapan: 0, tesis: 0, misi: 0 }, label: [], koreksi: '' });
function mulai() { Object.assign(x, { skor: Object.fromEntries(Object.keys(x.skor).map((k) => [k, nilai.value?.skor[k] ?? 0])), label: [...(nilai.value?.label ?? [])], koreksi: nilai.value?.koreksi ?? '' }); menilai.value = true; }
watch(() => props.hasil.id, () => { menilai.value = false; });
const skor = (k) => nilai.value?.skor[k] ?? props.hasil.periksa.skor[k];
const simpan = async () => { if (await props.kirim('nilai', `/hasil/${props.hasil.id}/nilai`, { dasar: nilai.value?.versi ?? 0, ...x })) menilai.value = false; };
const putus = (p) => props.kirim('putus', `/hasil/${props.hasil.id}/putusan`, { versi: nilai.value.versi, ...p });
</script>

<template>
  <div class="hasil">
    <p v-for="k in hasil.periksa.kritis" :key="k" class="kritis">{{ k }}</p>
    <blockquote>{{ hasil.jawaban.isi }}<ul v-if="hasil.jawaban.lampiran?.baris"><li v-for="[n, a, b] in hasil.jawaban.lampiran.baris" :key="n">{{ n }}: {{ angka(a) }} jadi {{ angka(b) }}</li></ul>
      <footer v-if="hasil.jawaban.lampiran?.sumber">{{ hasil.jawaban.lampiran.sumber }}, {{ hasil.jawaban.lampiran.per }}</footer></blockquote>
    <ul class="cek"><li v-for="[n, ok] in hasil.periksa.rinci" :key="n" :data-ok="ok"><b>{{ ok ? 'Cocok' : 'Tidak' }}</b> {{ n }}</li></ul>
    <form @submit.prevent="simpan">
      <table>
        <thead><tr><th scope="col">Rubrik versi {{ hasil.rubrik_versi }}</th><th scope="col">Nilai</th><th scope="col">Dari</th></tr></thead>
        <tbody>
          <tr v-for="b in rubrik.bagian" :key="b.kunci"><th scope="row">{{ b.nama }}<small v-if="!b.orang"> otomatis</small></th>
            <td><input v-if="menilai && b.orang" v-model.number="x.skor[b.kunci]" type="number" min="0" :max="b.bobot" step="any" :aria-label="`Nilai ${b.nama}`" required><template v-else>{{ skor(b.kunci) == null ? 'belum' : angka(skor(b.kunci)) }}</template></td><td>{{ b.bobot }}</td></tr>
        </tbody>
        <tfoot v-if="nilai && !menilai"><tr><th scope="row">Total, nilai versi {{ nilai.versi }}</th><td>{{ angka(nilai.total) }}</td><td>100</td></tr></tfoot>
      </table>
      <template v-if="menilai">
        <fieldset><legend>Jenis kesalahan</legend><label v-for="(n, k) in LABEL" :key="k" class="centang"><input v-model="x.label" type="checkbox" :value="k"> {{ n }}</label></fieldset>
        <label>Koreksi<textarea v-model="x.koreksi" rows="2" maxlength="1000" /></label>
        <div class="aksi"><button type="submit" class="utama" :disabled="!!sibuk">Simpan nilai versi {{ (nilai?.versi ?? 0) + 1 }}</button><button type="button" @click="menilai = false">Batal</button></div>
      </template>
    </form>
    <template v-if="nilai && !menilai">
      <p v-if="nilai.label.length || nilai.koreksi" class="ket">{{ [nilai.label.map((l) => LABEL[l]).join(', '), nilai.koreksi].filter(Boolean).join('. ') }}</p>
      <p class="ket">Dinilai {{ nilai.oleh }}, {{ waktu(nilai.waktu) }}. <template v-if="nilai.putusan">{{ nilai.putusan.setuju ? 'Disetujui' : 'Dikembalikan' }} {{ nilai.putusan.oleh }}<template v-if="nilai.putusan.catatan">: {{ nilai.putusan.catatan }}</template></template><template v-else>Menunggu reviewer lain.</template></p>
    </template>
    <Putusan v-if="hasil.bolehPutus && !menilai" apa="nilai" :sibuk="sibuk" @putus="putus" />
    <div v-if="!menilai" class="aksi"><button type="button" :disabled="!!sibuk" @click="mulai">{{ nilai ? 'Nilai ulang' : 'Beri nilai' }}</button></div>
  </div>
</template>
