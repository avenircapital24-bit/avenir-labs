<script setup>
import { computed, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import Keterangan from '@/Pages/AvenirTerminal/Partials/Keterangan.vue';
import { waktu } from '@/Composables/useMyAvenir';

const props = defineProps({ kejadian: { type: Array, required: true }, sibuk: { type: String, default: '' }, tersembunyi: Boolean });
const emit = defineEmits(['dibaca', 'hapus']);
const semua = ref(false), yakin = ref(false);
const tampil = computed(() => (semua.value ? props.kejadian : props.kejadian.slice(0, 6)));
const baru = computed(() => props.kejadian.some((k) => k.alert && !k.dibaca));
</script>

<template>
  <section aria-labelledby="judul-aktivitas">
    <header>
      <h2 id="judul-aktivitas">Aktivitas<Keterangan nama="Aktivitas"><p>Catatan semua yang dikerjakan agent untuk akunmu. Catatannya cuma bertambah, tidak bisa diubah.</p></Keterangan></h2>
      <button v-if="baru" type="button" :disabled="!!sibuk" @click="emit('dibaca')">Tandai dibaca</button>
    </header>
    <p v-if="tersembunyi" class="kosong">Sebagian isi lamamu disembunyikan, karena akun ini tidak lagi bisa membaca data Avenir. Isinya tidak dihapus.</p>
    <p v-else-if="!kejadian.length" class="kosong">Belum ada yang dikerjakan.</p>
    <ol>
      <li v-for="k in tampil" :key="k.id" :data-alert="k.alert && !k.dibaca"><time :datetime="k.waktu">{{ waktu(k.waktu) }}</time><span><b v-if="k.alert">Alert. </b>{{ k.judul }}</span></li>
    </ol>
    <button v-if="kejadian.length > 6" type="button" class="tautan" :aria-expanded="semua" @click="semua = !semua">{{ semua ? 'Ringkas' : `Lihat ${kejadian.length} catatan` }}</button>
    <p class="studio"><Link href="/my-avenir/studio">Training Studio</Link>, internal</p>
    <div v-if="kejadian.length" class="hapus">
      <button v-if="!yakin" type="button" class="tautan" @click="yakin = true">Hapus semua memori agent</button>
      <template v-else><p>Misi, tesis, percakapan, dan catatanmu{{ tersembunyi ? ', termasuk yang disembunyikan,' : '' }} dihapus dan tidak bisa dikembalikan.</p><div class="aksi"><button type="button" class="bahaya" :disabled="!!sibuk" @click="emit('hapus'); yakin = false">Hapus semuanya</button><button type="button" @click="yakin = false">Batal</button></div></template>
    </div>
  </section>
</template>

<style scoped>
li { display: grid; grid-template-columns: 78px minmax(0, 1fr); gap: 8px; padding: 6px 0; border-top: 1px solid var(--brand-border); font-size: 12.5px; line-height: 1.45; }
li:first-child { border-top: 0; }
li span { overflow-wrap: anywhere; }
time { color: var(--brand-muted); }
[data-alert=true] b { color: var(--ma-kuning-teks); }
.studio { margin-top: 10px; font-size: 12.5px; color: var(--brand-muted); }
.studio a { color: var(--brand-link); font-weight: 600; text-decoration: underline; text-underline-offset: 3px; }
.hapus { margin-top: 10px; padding-top: 10px; border-top: 1px solid var(--brand-border); font-size: 12.5px; line-height: 1.45; }
</style>
