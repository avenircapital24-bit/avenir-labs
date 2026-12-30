<script setup>
/** Garis sederhana dengan garis bidik. Panah kiri dan kanan di papan ketik juga menggeser bidikannya. */
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

const props = defineProps({
  nama: { type: String, required: true },
  label: { type: Array, required: true },
  seri: { type: Array, required: true }, // [{ nama, warna, nilai: [] }]
  format: { type: Function, default: (x) => String(x) },
  tinggi: { type: Number, default: 150 },
  titik: { type: Boolean, default: false },
  waktu: { type: Array, default: null }, // hari tiap titik, untuk deret yang jarak tanggalnya tidak sama
  tangga: { type: Boolean, default: false }, // nilainya tetap sampai titik berikutnya, misalnya suku bunga acuan
  sumbuY: { type: Function, default: null },
});

const kotak = ref(null), lebar = ref(320), pilih = ref(null);
let ro;
onMounted(() => { ro = new ResizeObserver(([e]) => { if (e.contentRect.width) lebar.value = e.contentRect.width; }); ro.observe(kotak.value); });
onBeforeUnmount(() => ro?.disconnect());

const KIRI = 2, KANAN = 46, ATAS = 8, BAWAH = 20, TEPI = 14; // TEPI: setengah lebar tulisan sumbu, supaya yang pertama tidak menabrak yang kedua
const batas = computed(() => {
  const v = props.seri.flatMap((s) => s.nilai).filter((x) => x != null), a = Math.min(...v), b = Math.max(...v), kasar = (b - a || 1) / 2;
  const p = 10 ** Math.floor(Math.log10(kasar)), langkah = [1, 2, 5, 10].map((k) => k * p).find((k) => k >= kasar);
  const bawah = Math.floor(a / langkah) * langkah, atas = Math.ceil(b / langkah) * langkah;
  return { bawah, atas, garis: Array.from({ length: Math.round((atas - bawah) / langkah) + 1 }, (_, i) => bawah + i * langkah) };
});
// Letak tiap titik dari 0 sampai 1: menurut tanggalnya kalau ada, kalau tidak dibagi rata
const letak = computed(() => { const w = props.waktu, n = props.label.length, a = w?.[0], b = w?.at(-1); return props.label.map((_, i) => (w ? (w[i] - a) / (b - a || 1) : i / Math.max(1, n - 1))); });
const x = (i) => KIRI + TEPI + letak.value[i] * (lebar.value - KIRI - KANAN - 2 * TEPI);
const y = (v) => ATAS + ((batas.value.atas - v) / (batas.value.atas - batas.value.bawah || 1)) * (props.tinggi - ATAS - BAWAH);
const jalur = (n) => n.reduce((o, v, i) => (v == null ? o : `${o}${o ? (props.tangga ? `H${x(i).toFixed(1)}L` : 'L') : 'M'}${x(i).toFixed(1)} ${y(v).toFixed(1)}`), '');
const kini = computed(() => pilih.value ?? props.label.length - 1);
const sumbu = computed(() => {
  if (props.waktu) {
    // Dari yang terakhir ke belakang, tulisan yang terlalu dekat dilewati
    const o = [];
    for (let i = props.label.length - 1; i >= 0; i--) if (!o.length || x(o.at(-1).i) - x(i) >= 84) o.push({ l: props.label[i], i });
    return o;
  }
  const n = props.label.length, k = n <= 8 && lebar.value > 330 ? 1 : n <= 8 ? 2 : Math.ceil(n / 4);
  return props.label.map((l, i) => ({ l, i })).filter(({ i }) => (n - 1 - i) % k === 0);
});

function geser(e) {
  const r = kotak.value.getBoundingClientRect(), p = (e.clientX - r.left - KIRI - TEPI) / (r.width - KIRI - KANAN - 2 * TEPI);
  pilih.value = letak.value.reduce((a, v, i) => (Math.abs(v - p) < Math.abs(letak.value[a] - p) ? i : a), 0);
}
function papan(e) {
  const d = { ArrowLeft: -1, ArrowRight: 1 }[e.key];
  if (!d) return;
  e.preventDefault();
  pilih.value = Math.max(0, Math.min(props.label.length - 1, kini.value + d));
}
</script>

<template>
  <figure class="grafik">
    <figcaption>
      <span class="per">{{ label[kini] }}</span>
      <span v-for="s in seri" :key="s.nama" class="kunci"><i :style="{ background: s.warna }" />{{ s.nama }} <b>{{ s.nilai[kini] == null ? '-' : format(s.nilai[kini]) }}</b></span>
    </figcaption>
    <div ref="kotak" class="bidang" tabindex="0" role="img" :aria-label="`${nama}, ${label[kini]}: ${seri.map((s) => `${s.nama} ${s.nilai[kini] == null ? 'tidak ada' : format(s.nilai[kini])}`).join(', ')}`" @pointermove="geser" @pointerdown="geser" @pointerleave="pilih = null" @blur="pilih = null" @keydown="papan">
      <svg :width="lebar" :height="tinggi" aria-hidden="true">
        <g v-for="g in batas.garis" :key="g">
          <line :x1="KIRI" :x2="lebar - KANAN" :y1="y(g)" :y2="y(g)" class="kisi" />
          <text :x="lebar - KANAN + 7" :y="y(g) + 3.5">{{ (sumbuY ?? format)(g) }}</text>
        </g>
        <text v-for="s in sumbu" :key="s.i" :x="x(s.i)" :y="tinggi - 4" text-anchor="middle">{{ s.l }}</text>
        <line v-if="pilih !== null" :x1="x(kini)" :x2="x(kini)" :y1="ATAS" :y2="tinggi - BAWAH" class="bidik" />
        <path v-for="s in seri" :key="s.nama" :d="jalur(s.nilai)" :stroke="s.warna" class="garis" />
        <template v-for="s in seri" :key="s.nama">
          <template v-for="(v, i) in s.nilai" :key="i"><circle v-if="v != null && (i === kini || titik)" :cx="x(i)" :cy="y(v)" :r="i === kini ? 4.5 : 3" :fill="s.warna" class="bulat" /></template>
        </template>
      </svg>
    </div>
  </figure>
</template>

<style scoped>
.grafik { margin: 0; }
figcaption { display: flex; flex-wrap: wrap; gap: 2px 14px; margin-bottom: 6px; font-size: 12px; color: var(--brand-muted); }
.per { min-width: 44px; font-weight: 650; color: var(--brand-ink); }
.kunci { white-space: nowrap; display: inline-flex; align-items: center; gap: 5px; }
.kunci i { width: 12px; height: 2px; border-radius: 1px; }
.kunci b { font-weight: 650; color: var(--brand-ink); }
.bidang { touch-action: pan-y; border-radius: 4px; }
.bidang:focus-visible { outline: 2px solid var(--brand-focus); outline-offset: 2px; }
svg { display: block; overflow: visible; }
text { fill: var(--brand-muted); font-size: 11px; }
.kisi { stroke: var(--brand-border); stroke-width: 1; opacity: .6; }
.bidik { stroke: var(--brand-muted); stroke-width: 1; }
.garis { fill: none; stroke-width: 2; stroke-linecap: round; stroke-linejoin: round; }
.bulat { stroke: var(--brand-surface); stroke-width: 2; }
</style>
