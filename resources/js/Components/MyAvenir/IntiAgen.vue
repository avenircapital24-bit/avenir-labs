<script setup>
/**
 * Inti agent: bola titik yang geraknya mengikuti keadaan sebenarnya, bukan hiasan yang selalu sama.
 * Satu satelit untuk satu misi yang berjalan, dan warnanya berubah kalau misinya punya alert yang belum dibaca.
 */
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';

const props = defineProps({
  keadaan: { type: String, default: 'siap' }, // siap, berjaga, menunggu, bekerja, jeda
  misi: { type: Number, default: 0 },
  alert: { type: Number, default: 0 },
});

const TITIK = 460;
const GERAK = { // putaran, riak, denyut
  siap: [0.12, 0.025, 0.012], berjaga: [0.2, 0.045, 0.02], menunggu: [0.1, 0.03, 0.055], bekerja: [0.85, 0.12, 0.03], jeda: [0, 0, 0],
};
const kanvas = ref(null);
let ctx, lebar = 0, tinggi = 0, bingkai = 0, lalu = 0, putar = 0.4, waktu = 0, warna = {}, tampak = true, pengamat = [], tenang;
const gerak = [...GERAK.siap];

const bola = Array.from({ length: TITIK }, (_, i) => {
  const y = 1 - (2 * (i + 0.5)) / TITIK, r = Math.sqrt(1 - y * y), a = i * Math.PI * (3 - Math.sqrt(5));
  return [Math.cos(a) * r, y, Math.sin(a) * r];
});

function bacaWarna() {
  const g = getComputedStyle(kanvas.value);
  warna = { titik: g.getPropertyValue('--brand-accent').trim(), redup: g.getPropertyValue('--brand-muted').trim(), garis: g.getPropertyValue('--brand-border').trim(), alert: g.getPropertyValue('--ma-kuning').trim() };
}
function ukur() {
  const k = kanvas.value, r = k?.getBoundingClientRect();
  if (!r?.width) return;
  const d = Math.min(2, window.devicePixelRatio || 1);
  [lebar, tinggi] = [r.width, r.height];
  k.width = Math.round(lebar * d); k.height = Math.round(tinggi * d);
  ctx.setTransform(d, 0, 0, d, 0, 0);
  gambar();
}
function gambar() {
  if (!lebar) return;
  const R = Math.min(tinggi * 0.36, lebar * 0.3), cx = lebar / 2, cy = tinggi / 2, jeda = props.keadaan === 'jeda';
  const s = Math.sin(putar), c = Math.cos(putar), miring = 0.38, sm = Math.sin(miring), cm = Math.cos(miring);
  const besar = R * (1 + gerak[2] * Math.sin(waktu * 2.4));
  ctx.clearRect(0, 0, lebar, tinggi);

  // Dua lingkar tipis tempat satelit berjalan
  const lingkar = [[R * 1.42, 0.3, -0.32], [R * 1.72, 0.24, 0.22]];
  ctx.lineWidth = 1; ctx.strokeStyle = warna.garis; ctx.globalAlpha = 1;
  for (const [a, b, k] of lingkar) { ctx.beginPath(); ctx.ellipse(cx, cy, a, a * b, k, 0, Math.PI * 2); ctx.stroke(); }

  ctx.fillStyle = jeda ? warna.redup : warna.titik;
  for (const [x0, y0, z0] of bola) {
    const riak = 1 + gerak[1] * Math.sin(x0 * 4.2 + waktu * 2.1) * Math.cos(y0 * 3.6 - waktu * 1.4);
    const x1 = x0 * c + z0 * s, z1 = z0 * c - x0 * s, y1 = y0 * cm - z1 * sm, z2 = z1 * cm + y0 * sm, dekat = (z2 + 1) / 2;
    ctx.globalAlpha = (jeda ? 0.12 : 0.16) + dekat * (jeda ? 0.38 : 0.8);
    ctx.beginPath(); ctx.arc(cx + x1 * besar * riak, cy + y1 * besar * riak, 0.55 + dekat * 1.25, 0, Math.PI * 2); ctx.fill();
  }

  ctx.globalAlpha = 1;
  for (let i = 0; i < Math.min(props.misi, 5); i++) {
    const [a, b, k] = lingkar[i % 2], t = waktu * (i % 2 ? -0.32 : 0.42) + i * 2.1, ex = Math.cos(t) * a, ey = Math.sin(t) * a * b;
    ctx.fillStyle = i < props.alert ? warna.alert : warna.titik;
    ctx.beginPath(); ctx.arc(cx + ex * Math.cos(k) - ey * Math.sin(k), cy + ex * Math.sin(k) + ey * Math.cos(k), 4, 0, Math.PI * 2); ctx.fill();
  }
}
function jalan(t) {
  const dt = Math.min(0.05, (t - lalu) / 1000 || 0); lalu = t;
  const tuju = GERAK[props.keadaan] ?? GERAK.siap;
  tuju.forEach((v, i) => { gerak[i] += (v - gerak[i]) * Math.min(1, dt * 4); });
  putar += gerak[0] * dt;
  if (props.keadaan !== 'jeda') waktu += dt;
  gambar();
  const berhenti = props.keadaan === 'jeda' && gerak[0] < 0.002;
  bingkai = berhenti ? 0 : requestAnimationFrame(jalan);
}
/** Diam kalau tidak terlihat, tab disembunyikan, atau perangkatnya meminta gerak dikurangi */
function atur() {
  cancelAnimationFrame(bingkai); bingkai = 0;
  if (!ctx) return;
  if (tenang?.matches || !tampak || document.hidden) return gambar();
  lalu = performance.now(); bingkai = requestAnimationFrame(jalan);
}

onMounted(() => {
  ctx = kanvas.value.getContext?.('2d');
  if (!ctx) return;
  tenang = window.matchMedia('(prefers-reduced-motion: reduce)');
  tenang.addEventListener('change', atur);
  bacaWarna();
  const uk = new ResizeObserver(ukur), lh = new IntersectionObserver(([e]) => { tampak = e.isIntersecting; atur(); }), tm = new MutationObserver(() => { bacaWarna(); gambar(); });
  uk.observe(kanvas.value); lh.observe(kanvas.value); tm.observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] });
  pengamat = [uk, lh, tm];
  document.addEventListener('visibilitychange', atur);
  atur();
});
onBeforeUnmount(() => {
  cancelAnimationFrame(bingkai); pengamat.forEach((p) => p.disconnect());
  tenang?.removeEventListener('change', atur); document.removeEventListener('visibilitychange', atur);
});
watch(() => [props.keadaan, props.misi, props.alert], atur);
</script>

<template>
  <canvas ref="kanvas" class="inti" aria-hidden="true" />
</template>

<style scoped>
.inti { display: block; width: 100%; height: 100%; }
</style>
