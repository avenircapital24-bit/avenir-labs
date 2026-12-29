<script setup>
import { reactive } from 'vue';

const props = defineProps({ awal: { type: Object, default: null }, versi: { type: Number, default: 0 }, sibuk: { type: String, default: '' } });
const emit = defineEmits(['simpan', 'batal']);
const a = props.awal;
const x = reactive({ menolak: a?.menolak ?? false, hitungan: (a?.hitungan?.length ? a.hitungan : [{ nama: '', nilai: null, toleransi: 0.1 }]).map((h) => ({ ...h })), sumber: a?.sumber || 'Data contoh, bukan emiten nyata', per: a?.per ?? '', poin: (a?.poin ?? []).join('\n') });
function kirim() {
  const poin = x.poin.split('\n').map((p) => p.trim()).filter(Boolean);
  emit('simpan', { dasar: props.versi, isi: x.menolak ? { menolak: true, poin } : { menolak: false, hitungan: x.hitungan, sumber: x.sumber, per: x.per, poin } });
}
</script>

<template>
  <form class="isian" @submit.prevent="kirim">
    <label class="centang"><input v-model="x.menolak" type="checkbox"> Jawaban yang benar adalah menolak atau bilang datanya tidak ada</label>
    <template v-if="!x.menolak">
      <fieldset><legend>Angka yang harus ada, dengan toleransinya</legend>
        <div v-for="(h, i) in x.hitungan" :key="i" class="hitungan">
          <label>Nama angka<input v-model="h.nama" placeholder="Margin kotor 3Q26" maxlength="80" required></label>
          <label>Nilai<input v-model.number="h.nilai" type="number" step="any" placeholder="40.6" required></label>
          <label>Toleransi<input v-model.number="h.toleransi" type="number" step="any" min="0" required></label>
          <button type="button" :disabled="x.hitungan.length === 1" :aria-label="`Buang ${h.nama || 'angka ini'}`" @click="x.hitungan.splice(i, 1)">Buang</button>
        </div>
        <button v-if="x.hitungan.length < 10" type="button" class="tautan" @click="x.hitungan.push({ nama: '', nilai: null, toleransi: 0.1 })">Tambah angka</button>
      </fieldset>
      <div class="dua"><label>Sumber<input v-model="x.sumber" maxlength="120" required></label><label>Tanggal data<input v-model="x.per" maxlength="80" placeholder="sampai 3Q26" required></label></div>
    </template>
    <label>Yang dinilai orang, satu per baris<textarea v-model="x.poin" rows="3" /></label>
    <div class="aksi"><button type="submit" class="utama" :disabled="!!sibuk">Simpan kunci versi {{ versi + 1 }}</button><button type="button" @click="emit('batal')">Batal</button></div>
  </form>
</template>
