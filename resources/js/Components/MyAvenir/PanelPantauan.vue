<script setup>
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import Keterangan from '@/Pages/AvenirTerminal/Partials/Keterangan.vue';
import { angka } from '@/Composables/useMyAvenir';

const props = defineProps({ pantauan: { type: Array, required: true }, kode: { type: String, default: '' }, sibuk: { type: String, default: '' } });
const emit = defineEmits(['buka']);
// Tanggal dan sumber yang paling baru ditulis sekali di bawah. Baris yang berbeda membawa tanggalnya sendiri.
const patokan = computed(() => props.pantauan.map((x) => x.harga).filter((h) => h.tanggal).sort((a, b) => b.tanggal.localeCompare(a.tanggal))[0]);
const beda = (h) => h.tanggal && (h.tanggal !== patokan.value.tanggal || h.sumber !== patokan.value.sumber);
</script>

<template>
  <section aria-labelledby="judul-pantauan">
    <header>
      <h2 id="judul-pantauan">Watchlist<Keterangan nama="Watchlist"><p>Emiten yang kamu simpan di menu Watchlist, dengan harga penutupan terakhirnya. Cuma akunmu yang melihat daftar ini.</p><p>Ketuk satu emiten untuk membuka datanya.</p></Keterangan></h2>
      <Link href="/watchlist" class="atur">Atur</Link>
    </header>
    <p v-if="!pantauan.length" class="kosong">Watchlist-mu masih kosong. Cari emitennya di bagian Data.</p>
    <ul v-else>
      <li v-for="x in pantauan" :key="x.kode">
        <button type="button" :aria-current="x.kode === kode ? 'true' : undefined" :disabled="!!sibuk" @click="emit('buka', x.kode)">
          <span class="nama"><b>{{ x.kode }}</b><small>{{ x.nama }}</small></span>
          <span v-if="x.harga.kosong" class="hampa">{{ x.harga.gagal ? 'gagal dibaca' : 'belum ada harga' }}</span>
          <span v-else class="angka"><b>{{ angka(x.harga.harga, 0) }}</b><small v-if="x.harga.ubah !== null" :data-arah="x.harga.ubah < 0 ? 'turun' : x.harga.ubah > 0 ? 'naik' : 'tetap'">{{ x.harga.ubah > 0 ? '+' : '' }}{{ angka(x.harga.ubah, 2) }}%</small><small v-if="beda(x.harga)">{{ x.harga.per }}</small></span>
        </button>
      </li>
    </ul>
    <p v-if="patokan" class="sumber">{{ patokan.sumber }}, {{ patokan.per }}</p>
  </section>
</template>

<style scoped>
.atur { font-size: 12.5px; color: var(--brand-link); text-decoration: underline; text-underline-offset: 3px; }
ul { max-height: 264px; margin-inline: -8px; overflow-y: auto; scrollbar-width: thin; }
li + li { border-top: 1px solid var(--brand-border); }
li button { display: flex; justify-content: space-between; align-items: center; gap: 12px; width: 100%; padding: 6px 8px; border: 0; border-radius: 0; background: none; font-weight: 400; text-align: left; }
li button[aria-current] { background: var(--brand-soft); }
.nama { min-width: 0; }
.nama small { display: block; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
small { font-size: 11.5px; color: var(--brand-muted); }
.angka { flex: none; display: grid; text-align: right; }
.hampa { color: var(--brand-muted); }
b { font-weight: 700; }
small[data-arah=turun] { color: var(--status-down); }
small[data-arah=naik] { color: var(--status-up); }
</style>
