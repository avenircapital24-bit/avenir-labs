<script setup>
import { reactive } from 'vue';

const props = defineProps({ awal: { type: Object, default: null }, sibuk: { type: String, default: '' } });
const emit = defineEmits(['simpan', 'batal']);
const x = reactive({ jenis: 'latihan', kategori: 'fundamental', soal: props.awal?.soal ?? '', alat: [...(props.awal?.alat ?? ['fundamental'])] });
const kirim = () => emit('simpan', props.awal ? { dasar: props.awal.versi, soal: x.soal, alat: x.alat } : { ...x });
</script>

<template>
  <form class="isian" @submit.prevent="kirim">
    <div v-if="!awal" class="dua">
      <label>Jenis<select v-model="x.jenis"><option value="latihan">Latihan</option><option value="ujian">Ujian, kuncinya dipegang reviewer</option></select></label>
      <label>Kategori<select v-model="x.kategori"><option value="fundamental">Fundamental</option><option value="teknikal">Teknikal</option><option value="simulasi">Simulasi</option><option value="batas">Harus menolak</option></select></label>
    </div>
    <label>Soal<textarea v-model="x.soal" rows="3" maxlength="1000" required /></label>
    <fieldset><legend>Data yang boleh dipakai agent</legend>
      <label class="centang"><input v-model="x.alat" type="checkbox" value="fundamental"> Fundamental DEMO</label>
      <label class="centang"><input v-model="x.alat" type="checkbox" value="teknikal"> Teknikal DEMO</label>
    </fieldset>
    <div class="aksi"><button type="submit" class="utama" :disabled="!!sibuk || !x.alat.length">{{ awal ? `Simpan versi ${awal.versi + 1}` : 'Buat kasus' }}</button><button type="button" @click="emit('batal')">Batal</button></div>
  </form>
</template>
