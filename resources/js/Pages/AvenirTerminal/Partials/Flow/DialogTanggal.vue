<script setup>
/**
 * Pemilih tanggal Flow: gulungan hari, bulan, dan tahun, atau tanggalnya diketik. `tunggal` memilih satu sesi,
 * selain itu tanggal awal dan akhir. Yang dikirim selalu hari yang ada data brokernya.
 */
import { computed, onMounted, ref, watch } from 'vue';
import Gulungan from './Gulungan.vue';
import { bacaTanggal, jepit, sesiPada } from '@/terminal/flow/tanggal.mjs';
import { bulan as namaBulan, tanggal } from '@/terminal/flow/format.mjs';

const props = defineProps({ judul: { type: String, required: true }, hari: { type: Array, required: true }, sampai: { type: String, required: true }, mulai: { type: String, default: null }, tunggal: { type: Boolean, default: false },
  /** Tanggal awal menurut pilihan periode kalau tanggal akhirnya `d`; dipakai selama tanggal awal belum dipilih sendiri. */
  awal: { type: Function, default: d => d } });
const emit = defineEmits(['pilih', 'tutup']);

const dialog = ref(null), bidang = ref(props.tunggal ? 'sampai' : 'mulai'), sendiri = ref(props.mulai), ujung = ref(props.sampai), ketikan = ref(''), salah = ref('');
const pertama = props.hari[0], terakhir = props.hari.at(-1);
const mulaiKini = computed(() => sendiri.value ?? props.awal(sesiPada(props.hari, ujung.value)));
const nilai = computed(() => (bidang.value === 'mulai' ? mulaiKini.value : ujung.value));
const batasan = b => (b === 'mulai' ? [pertama, sesiPada(props.hari, ujung.value)] : [sendiri.value ?? pertama, terakhir]), batas = computed(() => batasan(bidang.value));
const sesi = computed(() => sesiPada(props.hari, nilai.value));

function simpan(d) { const v = jepit(d, ...batas.value); if (bidang.value === 'mulai') sendiri.value = v; else ujung.value = v; }
const bagian = computed(() => nilai.value.split('-').map(Number));
const iso = (y, m, d) => `${y}-${String(m).padStart(2, '0')}-${String(d).padStart(2, '0')}`, akhirBulan = (y, m) => new Date(Date.UTC(y, m, 0)).getUTCDate();
const ganti = (y, m, d) => { salah.value = ''; simpan(iso(y, m, Math.min(d, akhirBulan(y, m)))); };
const deret = (a, b) => Array.from({ length: b - a + 1 }, (_, i) => a + i);
const pilihan = computed(() => {
  const [y, m] = bagian.value, [[y0, m0, d0], [y1, m1, d1]] = batas.value.map(x => x.split('-').map(Number));
  return { tahun: deret(y0, y1).map(v => [v, String(v)]), bulan: deret(y === y0 ? m0 : 1, y === y1 ? m1 : 12).map(v => [v, namaBulan(y, v).split(' ')[0]]),
    hari: deret(y === y0 && m === m0 ? d0 : 1, y === y1 && m === m1 ? d1 : akhirBulan(y, m)).map(v => [v, String(v)]) };
});

const tulis = d => d.split('-').reverse().join('/');
watch(nilai, d => { ketikan.value = tulis(d); }, { immediate: true });
function ketik() {
  const d = bacaTanggal(ketikan.value), [a, b] = batas.value;
  if (!d) { salah.value = 'Tulis tanggalnya seperti 23/12/2026.'; return false; }
  salah.value = d < a || d > b ? `Yang bisa dipilih ${tanggal(a)} sampai ${tanggal(b)}.` : '';
  simpan(d); ketikan.value = tulis(nilai.value); return !salah.value;
}
const pesan = computed(() => salah.value || (sesi.value !== nilai.value ? `${tanggal(nilai.value)} tidak ada data broker, jadi dipakai sesi ${tanggal(sesi.value)}.` : ''));
function selesai() {
  if (ketikan.value !== tulis(nilai.value) && !ketik()) return;
  emit('pilih', { mulai: sendiri.value && sesiPada(props.hari, sendiri.value), sampai: sesiPada(props.hari, ujung.value) }); dialog.value.close();
}
const pindah = b => { if (ketikan.value !== tulis(nilai.value) && !ketik()) return; salah.value = ''; bidang.value = b; };

/** Tanda ‹ › di tiap tanggal: sesi sebelum atau sesudahnya, selama masih di dalam batasnya. */
function sebelah(b, d, arah) { const s = sesiPada(props.hari, d), i = props.hari.indexOf(s), t = arah > 0 ? props.hari[i + 1] : s < d ? s : props.hari[i - 1], [a, z] = batasan(b); return t >= a && t <= z ? t : null; }
function langkah(b, d, arah) { const t = sebelah(b, d, arah); if (!t) return; salah.value = ''; bidang.value = b; simpan(t); }

// papan ketik HP menutupi bagian bawah layar: lembarnya ikut naik
const naik = ref(0), ukur = () => { const v = window.visualViewport; naik.value = v ? Math.max(0, Math.round(window.innerHeight - v.height - v.offsetTop)) : 0; };
onMounted(() => { dialog.value.showModal(); window.visualViewport?.addEventListener('resize', ukur); });
function tutup() { window.visualViewport?.removeEventListener('resize', ukur); emit('tutup'); }
</script>

<template>
  <dialog ref="dialog" class="flw-tgl" :aria-label="judul" :style="{ marginBottom: naik ? `${naik}px` : null }" @close="tutup" @click="$event.target === dialog && dialog.close()">
    <form class="isi" @submit.prevent="selesai">
      <header><h3>{{ judul }}</h3><button type="button" class="x" aria-label="Tutup" @click="dialog.close()">&times;</button></header>
      <div v-if="!tunggal" class="bidang" role="group" aria-label="Tanggal yang diatur">
        <div v-for="[k, n, d] in [['mulai', 'Mulai', mulaiKini], ['sampai', 'Sampai', ujung]]" :key="k" :class="{ on: bidang === k }">
          <button type="button" class="geser" :aria-label="`${n} mundur satu sesi`" :disabled="!sebelah(k, d, -1)" @click="langkah(k, d, -1)">&lsaquo;</button>
          <button type="button" :aria-pressed="bidang === k" @click="pindah(k)"><small>{{ n }}</small>{{ tanggal(d) }}</button>
          <button type="button" class="geser" :aria-label="`${n} maju satu sesi`" :disabled="!sebelah(k, d, 1)" @click="langkah(k, d, 1)">&rsaquo;</button>
        </div>
      </div>
      <label class="ketik"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h16v14H4zM4 10.5h16M8 3.5V7M16 3.5V7" /></svg><input v-model="ketikan" type="text" inputmode="text" autocomplete="off" placeholder="HH/BB/TTTT" :aria-label="`Ketik tanggal ${tunggal ? '' : bidang}`" :aria-invalid="!!salah" @change="ketik"></label>
      <div :key="bidang" class="gulungan" autofocus>
        <Gulungan :model-value="bagian[2]" :isi="pilihan.hari" nama="Hari" @update:model-value="ganti(bagian[0], bagian[1], $event)" />
        <Gulungan :model-value="bagian[1]" :isi="pilihan.bulan" nama="Bulan" @update:model-value="ganti(bagian[0], $event, bagian[2])" />
        <Gulungan :model-value="bagian[0]" :isi="pilihan.tahun" nama="Tahun" @update:model-value="ganti($event, bagian[1], bagian[2])" />
      </div>
      <p class="pesan" role="status">{{ pesan }}</p>
      <p v-if="!tunggal" class="catat">Tanggal akhir berlaku untuk semua kartu.</p>
      <button type="submit" class="ok">Selesai</button>
    </form>
  </dialog>
</template>
