<script setup>
/** Riset dan artikel Avenir untuk satu emiten. Isi lengkapnya dibuka di halamannya sendiri, yang memeriksa hak akses lagi. */
import { computed, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import Keterangan from '@/Pages/AvenirTerminal/Partials/Keterangan.vue';
import { useBagian } from '@/Composables/useMyAvenir';

const props = defineProps({ kode: { type: String, required: true } });
const { kiriman, galat, ulang } = useBagian('riset', () => props.kode);
const semua = ref(false), AWAL = 5;
const isi = computed(() => kiriman.value?.isi ?? []), tampil = computed(() => (semua.value ? isi.value : isi.value.slice(0, AWAL)));
</script>

<template>
  <div>
    <h3>Riset Avenir<Keterangan nama="Riset Avenir"><p>Tulisan Avenir yang sudah terbit, sama dengan daftar di Terminal. Draft dan yang masih dijadwalkan tidak ikut.</p><p>Tulisan premium dibuka sesuai hak akses akunmu. Rekomendasi dan harga target adalah pendapat penulisnya, jadi cuma ada di halaman tulisannya.</p></Keterangan></h3>
    <p v-if="galat || kiriman?.gagal" class="kosong" role="alert">{{ galat || kiriman.kosong }} <button type="button" class="tautan" @click="ulang">Coba lagi</button></p>
    <p v-else-if="!kiriman" class="kosong" role="status">Membaca riset {{ kode }}.</p>
    <p v-else-if="kiriman.kosong" class="kosong">{{ kiriman.kosong }}</p>
    <template v-else>
      <ul>
        <li v-for="x in tampil" :key="x.id">
          <Link :href="x.alamat">{{ x.judul }}</Link>
          <p v-if="x.ringkas" class="ringkas">{{ x.ringkas }}</p>
          <p class="sumber">{{ x.jenis }}{{ x.premium ? ' premium' : '' }}, {{ x.penulis }}, {{ x.tanggal ?? 'tanggal kosong' }}{{ x.terkunci ? '. Belum terbuka untuk akunmu' : '' }}</p>
        </li>
      </ul>
      <button v-if="isi.length > AWAL" type="button" class="tautan" :aria-expanded="semua" @click="semua = !semua">{{ semua ? 'Ringkas' : `Lihat ${isi.length} tulisan` }}</button>
    </template>
  </div>
</template>

<style scoped>
h3 { display: flex; align-items: center; font-size: 13.5px; font-weight: 700; }
ul { margin-top: 4px; }
li { padding: 9px 0; border-top: 1px solid var(--brand-border); }
li:first-child { border-top: 0; }
li a { font-weight: 650; line-height: 1.4; color: var(--brand-ink); overflow-wrap: anywhere; }
li a:hover { color: var(--brand-link); text-decoration: underline; text-underline-offset: 3px; }
.ringkas { margin-top: 3px; font-size: 12.5px; line-height: 1.5; color: var(--brand-muted); display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
.sumber { margin-top: 3px; }
</style>
