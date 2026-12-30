<script setup>
/**
 * Inti agent: bola titik yang geraknya mengikuti keadaan sebenarnya, bukan hiasan yang selalu sama.
 * Satu satelit untuk satu misi yang berjalan, dan warnanya berubah kalau misinya punya alert yang belum dibaca.
 */
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';

const props = defineProps({
  keadaan: { type: String, default: 'siap' }, // siap, berjaga, menunggu, bekerja, jeda, lalu selama suara dipakai: dengar, cari, bicara
  misi: { type: Number, default: 0 },
  alert: { type: Number, default: 0 },
});

const TITIK = 460;
const GERAK = { // putaran, riak, denyut, tenaga suara
  siap: [0.2, 0.035, 0.015, 0], berjaga: [0.26, 0.05, 0.02, 0], menunggu: [0.14, 0.03, 0.055, 0], bekerja: [1.1, 0.14, 0.03, 0], jeda: [0, 0, 0, 0],
  dengar: [0.1, 0.02, 0.035, 0.1], cari: [1.5, 0.16, 0.02, 0], bicara: [0.35, 0.05, 0, 0.17],
};
// Perangkat yang meminta gerak dikurangi: bolanya diam, cuma terang redup. Isinya kecepatan dan dalamnya.
const REDUP = { siap: [1, 0.2], berjaga: [1.2, 0.22], menunggu: [1.6, 0.3], bekerja: [3.4, 0.45], dengar: [2.2, 0.4], cari: [4, 0.5], bicara: [0, 0.6], jeda: [0, 0] };
const GELANG = { dengar: -1, bicara: 1 }; // lingkar yang mengecil ke bola waktu mendengar, dan melebar dari bola waktu bicara
const kanvas = ref(null);
let tenaga = 0, tuju = 0, ucapanLalu = -9, gambarLalu = 0, terang = 1;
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
  const besar = R * (1 + gerak[2] * Math.sin(waktu * 2.4) + gerak[3] * tenaga);
  ctx.clearRect(0, 0, lebar, tinggi);

  // Dua lingkar tipis tempat satelit berjalan
  const lingkar = [[R * 1.42, 0.3, -0.32], [R * 1.72, 0.24, 0.22]];
  ctx.lineWidth = 1; ctx.strokeStyle = warna.garis; ctx.globalAlpha = 1;
  for (const [a, b, k] of lingkar) { ctx.beginPath(); ctx.ellipse(cx, cy, a, a * b, k, 0, Math.PI * 2); ctx.stroke(); }

  const arah = tenang?.matches ? 0 : GELANG[props.keadaan] ?? 0;
  const dalam = besar * 1.04, tepi = Math.min(lebar, tinggi) / 2 - 1; // lingkar terluar tidak keluar kanvas
  ctx.strokeStyle = warna.titik;
  for (let i = 0; arah && i < 3; i++) {
    const f = (waktu * (arah > 0 ? 0.62 : 0.42) + i / 3) % 1, jauh = arah > 0 ? f : 1 - f;
    ctx.globalAlpha = Math.sin(f * Math.PI) * (arah > 0 ? 0.2 + 0.45 * tenaga : 0.3 + 0.4 * tenaga);
    ctx.beginPath(); ctx.arc(cx, cy, dalam + jauh * Math.max(0, Math.min(besar * 0.32, tepi - dalam)), 0, Math.PI * 2); ctx.stroke();
  }

  // Waktu mencari, satu pita terang menyapu bolanya dari atas ke bawah
  const pita = ['cari', 'bekerja'].includes(props.keadaan) && !tenang?.matches ? ((waktu * 0.8) % 1) * 2.8 - 1.4 : null, besarTitik = 1 + 0.55 * tenaga * (props.keadaan === 'bicara' ? 1 : 0.6);
  ctx.fillStyle = jeda ? warna.redup : warna.titik;
  for (const [x0, y0, z0] of bola) {
    const riak = 1 + gerak[1] * Math.sin(x0 * 4.2 + waktu * 2.1) * Math.cos(y0 * 3.6 - waktu * 1.4);
    const x1 = x0 * c + z0 * s, z1 = z0 * c - x0 * s, y1 = y0 * cm - z1 * sm, z2 = z1 * cm + y0 * sm, dekat = (z2 + 1) / 2;
    const sorot = pita === null ? 1 : 0.45 + 0.9 * Math.exp(-((y1 - pita) ** 2) * 9);
    ctx.globalAlpha = Math.min(1, ((jeda ? 0.12 : 0.16) + dekat * (jeda ? 0.38 : 0.8)) * terang * sorot);
    ctx.beginPath(); ctx.arc(cx + x1 * besar * riak, cy + y1 * besar * riak, (0.55 + dekat * 1.25) * besarTitik, 0, Math.PI * 2); ctx.fill();
  }

  ctx.globalAlpha = 1;
  for (let i = 0; i < Math.min(props.misi, 5); i++) {
    const [a, b, k] = lingkar[i % 2], t = waktu * (i % 2 ? -0.32 : 0.42) + i * 2.1, ex = Math.cos(t) * a, ey = Math.sin(t) * a * b;
    ctx.fillStyle = i < props.alert ? warna.alert : warna.titik;
    ctx.beginPath(); ctx.arc(cx + ex * Math.cos(k) - ey * Math.sin(k), cy + ex * Math.sin(k) + ey * Math.cos(k), 4, 0, Math.PI * 2); ctx.fill();
  }
}
/** Suara bawaan peramban tidak memberi volume. Dipakai kejadian per kata kalau ada, dan irama mirip suku kata kalau tidak ada. */
function ukurTenaga(dt) {
  if (props.keadaan === 'bicara' && waktu - ucapanLalu > 0.7) tuju = Math.sin(waktu * 1.3) > -0.82 ? 0.25 + 0.75 * Math.abs(Math.sin(waktu * 8.2) * Math.sin(waktu * 3.1 + 1)) : 0.08;
  else tuju *= Math.exp(-dt * (props.keadaan === 'dengar' ? 2.2 : 5));
  tenaga += (tuju - tenaga) * Math.min(1, dt * 16);
}
/** Satu kata terdengar atau diucapkan */
function hentak(kuat = 1) { tuju = kuat; ucapanLalu = waktu; }
defineExpose({ hentak });

function jalan(t) {
  const pelan = tenang.matches;
  if (pelan && t - gambarLalu < 80) { bingkai = requestAnimationFrame(jalan); return; } // terang redup cukup 12 gambar per detik
  gambarLalu = t;
  const dt = Math.min(pelan ? 0.15 : 0.05, (t - lalu) / 1000 || 0); lalu = t;
  if (props.keadaan !== 'jeda') waktu += dt;
  ukurTenaga(dt);
  if (pelan) {
    const [cepat, dalam] = REDUP[props.keadaan] ?? REDUP.siap;
    const x = props.keadaan === 'bicara' ? tenaga : Math.min(1, 0.5 + 0.5 * Math.sin(waktu * cepat) + 0.6 * tenaga);
    terang += (1 - dalam + dalam * x - terang) * Math.min(1, dt * 7);
    gerak.fill(0);
    const isi = tenaga; tenaga = 0; gambar(); tenaga = isi;
    bingkai = props.keadaan === 'jeda' ? 0 : requestAnimationFrame(jalan);
    return;
  }
  terang = 1;
  const arah = GERAK[props.keadaan] ?? GERAK.siap;
  arah.forEach((v, i) => { gerak[i] += (v - gerak[i]) * Math.min(1, dt * 4); });
  putar += gerak[0] * dt;
  gambar();
  const berhenti = props.keadaan === 'jeda' && gerak[0] < 0.002;
  bingkai = berhenti ? 0 : requestAnimationFrame(jalan);
}
/** Berhenti kalau tidak terlihat atau tab disembunyikan, supaya hemat baterai */
function atur() {
  cancelAnimationFrame(bingkai); bingkai = 0;
  if (!ctx) return;
  if (!tampak || document.hidden) return gambar();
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
