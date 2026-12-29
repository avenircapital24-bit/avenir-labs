<script setup>
import { computed, ref } from 'vue';
import Keterangan from '@/Pages/AvenirTerminal/Partials/Keterangan.vue';

const props = defineProps({ misi: { type: Array, required: true }, sibuk: { type: String, default: '' }, jeda: Boolean, kabar: { type: Object, default: null } });
const emit = defineEmits(['ubah', 'periksa', 'mulai']);
const STATUS = { usulan: 'Menunggu persetujuan', berjalan: 'Berjalan', jeda: 'Dijeda', dihentikan: 'Dihentikan' };
const semua = ref(false);
const aktif = computed(() => props.misi.filter((m) => m.status !== 'dihentikan'));
const lama = computed(() => props.misi.filter((m) => m.status === 'dihentikan'));
</script>

<template>
  <section aria-labelledby="judul-misi">
    <h2 id="judul-misi">Misi<Keterangan nama="Misi"><p>Pekerjaan yang kamu titipkan ke agent. Agent menyusun rencananya dulu dan baru mulai sesudah kamu setujui.</p><p>Di versi contoh ini pengecekannya kamu jalankan sendiri. Jadwal otomatis menyusul.</p></Keterangan></h2>
    <p v-if="!aktif.length" class="kosong">Belum ada misi. <button type="button" class="tautan" @click="emit('mulai')">Titipkan yang pertama</button></p>
    <ul>
      <li v-for="m in aktif" :key="m.id" class="misi">
        <p class="status" :data-status="m.status">{{ m.kode }}, {{ STATUS[m.status].toLowerCase() }}</p>
        <p class="tujuan">{{ m.tujuan }}</p>
        <ul class="pemicu"><li v-for="p in m.pemicu" :key="p">{{ p }}</li></ul>
        <div class="aksi">
          <template v-if="m.status === 'usulan'">
            <button type="button" class="utama" :disabled="!!sibuk" @click="emit('ubah', m.id, 'berjalan')">Setujui</button>
            <button type="button" :disabled="!!sibuk" @click="emit('ubah', m.id, 'dihentikan')">Batalkan</button>
          </template>
          <template v-else>
            <button v-if="m.status === 'berjalan'" type="button" :disabled="!!sibuk || jeda" @click="emit('periksa', m.id)">{{ sibuk === `periksa-${m.id}` ? 'Mengecek' : 'Cek sekarang' }}</button>
            <button type="button" :disabled="!!sibuk" @click="emit('ubah', m.id, m.status === 'jeda' ? 'berjalan' : 'jeda')">{{ m.status === 'jeda' ? 'Lanjutkan' : 'Jeda' }}</button>
            <button type="button" :disabled="!!sibuk" @click="emit('ubah', m.id, 'dihentikan')">Hentikan</button>
          </template>
        </div>
        <p v-if="kabar?.id === m.id" class="kabar" role="status">{{ kabar.isi }}</p>
      </li>
    </ul>
    <template v-if="lama.length">
      <button type="button" class="tautan" :aria-expanded="semua" @click="semua = !semua">{{ semua ? 'Sembunyikan' : 'Lihat' }} {{ lama.length }} yang dihentikan</button>
      <ul v-if="semua" class="lama"><li v-for="m in lama" :key="m.id">{{ m.tujuan }}</li></ul>
    </template>
  </section>
</template>

<style scoped>
.misi { padding: 12px 0; border-top: 1px solid var(--brand-border); }
.misi:first-child { border-top: 0; padding-top: 2px; }
.status { display: flex; align-items: center; gap: 6px; font-size: 12px; color: var(--brand-muted); }
.status::before { content: ''; width: 7px; height: 7px; border-radius: 50%; background: var(--brand-border); }
.status[data-status=berjalan]::before { background: var(--status-up); }
.status[data-status=usulan]::before { background: var(--ma-kuning); }
.tujuan { margin-top: 3px; font-weight: 600; line-height: 1.4; overflow-wrap: anywhere; }
.pemicu { margin-top: 5px; font-size: 12.5px; line-height: 1.45; color: var(--brand-muted); }
.pemicu li { padding-left: 11px; position: relative; }
.pemicu li::before { content: ''; position: absolute; left: 1px; top: .62em; width: 4px; height: 4px; border-radius: 50%; background: currentColor; }
.kabar { margin-top: 7px; font-size: 12.5px; color: var(--brand-muted); }
.lama { margin-top: 6px; font-size: 12.5px; color: var(--brand-muted); }
.lama li { padding: 4px 0; overflow-wrap: anywhere; }
</style>
