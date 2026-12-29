<script setup>
/** Kotak cari emiten. Bisa dipakai dari papan ketik: panah, Enter, dan Escape. */
import { onBeforeUnmount, ref, useId } from 'vue';
import axios from 'axios';

defineProps({ sibuk: Boolean });
const emit = defineEmits(['pilih']);
const isi = ref(''), hasil = ref([]), sorot = ref(0), pesan = ref(''), id = useId();
let tunda = 0, nomor = 0;

function ketik() {
  clearTimeout(tunda);
  const q = isi.value.trim(), n = ++nomor;
  hasil.value = []; pesan.value = '';
  if (!q) return;
  tunda = setTimeout(async () => {
    try {
      const { data } = await axios.get('/api/my-avenir/cari', { params: { q }, timeout: 15000 });
      if (n !== nomor) return; // sudah ada ketikan yang lebih baru
      hasil.value = data; sorot.value = 0; pesan.value = data.length ? '' : 'Tidak ada emiten yang cocok.';
    } catch { if (n === nomor) pesan.value = 'Pencariannya gagal. Coba lagi.'; }
  }, 220);
}
function pilih(x) { if (!x) return; tutup(); emit('pilih', x.kode); }
function tutup() { clearTimeout(tunda); nomor++; isi.value = ''; hasil.value = []; pesan.value = ''; }
function geser(d) { if (hasil.value.length) sorot.value = (sorot.value + d + hasil.value.length) % hasil.value.length; }
onBeforeUnmount(tutup);
</script>

<template>
  <div class="cari">
    <input v-model="isi" type="search" role="combobox" autocomplete="off" autocapitalize="characters" spellcheck="false" maxlength="40" placeholder="Cari kode atau nama emiten" aria-label="Cari emiten" :aria-expanded="hasil.length > 0" :aria-controls="id" :aria-activedescendant="hasil.length ? `${id}-${sorot}` : undefined" :disabled="sibuk"
      @input="ketik" @keydown.down.prevent="geser(1)" @keydown.up.prevent="geser(-1)" @keydown.enter.prevent="pilih(hasil[sorot])" @keydown.esc="tutup" @blur="tutup">
    <ul v-show="hasil.length" :id="id" role="listbox" aria-label="Emiten yang cocok">
      <li v-for="(x, i) in hasil" :id="`${id}-${i}`" :key="x.kode" role="option" :aria-selected="i === sorot" @pointerdown.prevent @click="pilih(x)" @pointerenter="sorot = i"><b>{{ x.kode }}</b><span>{{ x.nama }}</span></li>
    </ul>
    <p v-if="pesan" class="ket" role="status">{{ pesan }}</p>
  </div>
</template>

<style scoped>
.cari { position: relative; margin-bottom: 10px; }
input { min-height: 34px; padding-block: 5px; }
input::placeholder { color: var(--brand-muted); opacity: 1; }
ul { position: absolute; z-index: 15; inset: calc(100% + 4px) 0 auto; max-height: 280px; overflow-y: auto; padding: 4px; border: 1px solid var(--brand-border); border-radius: 6px; background: var(--brand-surface); box-shadow: 0 8px 24px rgb(0 0 0 / .14); }
li { display: flex; gap: 10px; padding: 7px 8px; border-radius: 4px; font-size: 12.5px; cursor: pointer; }
li[aria-selected=true] { background: var(--brand-soft); }
li span { min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; color: var(--brand-muted); }
.ket { margin-top: 5px; font-size: 12px; color: var(--brand-muted); }
</style>
