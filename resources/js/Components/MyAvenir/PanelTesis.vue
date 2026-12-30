<script setup>
import { computed, reactive, ref, watch } from 'vue';
import Keterangan from '@/Pages/AvenirTerminal/Partials/Keterangan.vue';
import { beda, waktu } from '@/Composables/useMyAvenir';

const props = defineProps({ tesis: { type: Array, required: true }, kode: { type: String, default: '' }, sibuk: { type: String, default: '' }, simpan: { type: Function, required: true } });
const BAGIAN = [['asumsi', 'Asumsi'], ['risiko', 'Risiko'], ['batal', 'Batal kalau']];
const dipilih = ref(null); // kosong berarti ikut emiten yang sedang dibuka
const t = computed(() => props.tesis.find((x) => x.kode === (dipilih.value ?? props.kode)) ?? props.tesis[0] ?? null);
const lihat = ref(null); // versi yang dibuka, kosong berarti yang berlaku
const ubah = ref(false);
const isian = reactive({ ringkas: '', asumsi: '', risiko: '', batal: '', alasan: '' });
let dasar = 0;

const versi = computed(() => t.value?.riwayat.find((v) => v.versi === (lihat.value ?? t.value.versi)) ?? null);
const perubahan = computed(() => { const lalu = t.value?.riwayat.find((v) => v.versi === versi.value?.versi - 1); return lalu ? beda(lalu.isi, versi.value.isi) : []; });
watch(() => [t.value?.id, t.value?.versi], () => { lihat.value = null; });
watch(() => t.value?.id, () => { ubah.value = false; });
watch(() => props.kode, () => { if (!ubah.value) dipilih.value = null; });

function mulai() {
  const i = t.value.riwayat[0].isi;
  Object.assign(isian, { ringkas: i.ringkas, asumsi: i.asumsi.join('\n'), risiko: i.risiko.join('\n'), batal: i.batal.join('\n'), alasan: '' });
  dasar = t.value.versi; lihat.value = null; ubah.value = true;
}
async function kirim() {
  const baris = (x) => x.split('\n').map((b) => b.trim()).filter(Boolean);
  if (await props.simpan(t.value.id, { versi: dasar, alasan: isian.alasan.trim(), isi: { ringkas: isian.ringkas.trim(), asumsi: baris(isian.asumsi), risiko: baris(isian.risiko), batal: baris(isian.batal) } })) ubah.value = false;
}
</script>

<template>
  <section aria-labelledby="judul-tesis">
    <header>
      <h2 id="judul-tesis">{{ t ? `Tesis ${t.kode}` : 'Tesis' }}<Keterangan nama="Tesis"><p>Alasanmu tertarik ke satu emiten, asumsinya, risikonya, dan hal yang membatalkannya.</p><p>Tiap perubahan jadi versi baru. Versi lama tetap tersimpan dan tidak bisa ditimpa.</p></Keterangan></h2>
      <button v-if="t && !ubah" type="button" @click="mulai">Ubah</button>
    </header>
    <div v-if="tesis.length > 1 && !ubah" class="versi" role="group" aria-label="Tesis emiten"><button v-for="x in tesis" :key="x.id" type="button" :aria-pressed="x.id === t.id" @click="dipilih = x.kode">{{ x.kode }}</button></div>
    <p v-if="!t" class="kosong">Tesis dibuat waktu misi pertamamu disetujui.</p>
    <form v-else-if="ubah" @submit.prevent="kirim">
      <label>Tesis<textarea v-model="isian.ringkas" rows="3" maxlength="1500" required /></label>
      <label v-for="[k, n] in BAGIAN" :key="k">{{ n }}, satu per baris<textarea v-model="isian[k]" rows="2" /></label>
      <label>Kenapa diubah<input v-model="isian.alasan" maxlength="300" required></label>
      <div class="aksi"><button type="submit" class="utama" :disabled="!!sibuk">Simpan versi {{ dasar + 1 }}</button><button type="button" @click="ubah = false">Batal</button></div>
    </form>
    <template v-else>
      <div v-if="t.riwayat.length > 1" class="versi" role="group" aria-label="Versi tesis">
        <button v-for="v in [...t.riwayat].reverse()" :key="v.versi" type="button" :aria-pressed="v.versi === versi.versi" @click="lihat = v.versi">v{{ v.versi }}</button>
      </div>
      <p class="ringkas">{{ versi.isi.ringkas }}</p>
      <template v-for="[k, n] in BAGIAN" :key="k">
        <template v-if="versi.isi[k].length"><h3>{{ n }}</h3><ul class="butir"><li v-for="x in versi.isi[k]" :key="x">{{ x }}</li></ul></template>
      </template>
      <div v-if="perubahan.length" class="beda">
        <h3>Berubah dari v{{ versi.versi - 1 }}</h3>
        <p v-for="b in perubahan" :key="b.tanda + b.nama + b.isi" :data-tanda="b.tanda"><b>{{ b.tanda === '+' ? 'Ditambah' : 'Dibuang' }}, {{ b.nama.toLowerCase() }}</b> {{ b.isi }}</p>
      </div>
      <p class="kaki">Versi {{ versi.versi }}<template v-if="versi.versi === t.versi"> (berlaku)</template>, {{ waktu(versi.waktu) }}. {{ versi.alasan }}</p>
    </template>
  </section>
</template>

<style scoped>
.versi { display: flex; flex-wrap: wrap; gap: 4px; margin-bottom: 8px; }
.versi button { min-height: 28px; padding: 2px 9px; }
.versi button[aria-pressed=true] { border-color: var(--brand-accent); background: var(--brand-soft); color: var(--brand-accent); font-weight: 700; }
.ringkas { line-height: 1.5; white-space: pre-line; overflow-wrap: anywhere; }
h3 { margin: 10px 0 2px; font-size: 12px; font-weight: 700; color: var(--brand-muted); }
.butir li { padding: 2px 0 2px 12px; position: relative; line-height: 1.45; overflow-wrap: anywhere; }
.butir li::before { content: ''; position: absolute; left: 1px; top: .78em; width: 4px; height: 4px; border-radius: 50%; background: var(--brand-muted); }
.beda { margin-top: 10px; padding: 1px 10px 8px; border-radius: 6px; background: var(--brand-soft); font-size: 12.5px; line-height: 1.45; }
.beda p { margin-top: 3px; overflow-wrap: anywhere; }
.beda b { font-weight: 650; }
.beda [data-tanda='-'] { color: var(--brand-muted); }
.kaki { margin-top: 10px; font-size: 12px; line-height: 1.45; color: var(--brand-muted); overflow-wrap: anywhere; }
form { display: grid; gap: 10px; }
label { display: grid; gap: 4px; font-size: 12px; font-weight: 650; color: var(--brand-muted); }
</style>
