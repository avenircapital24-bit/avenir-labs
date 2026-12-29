<script setup>
/**
 * Grafik deret waktu untuk menu Flow: satu atau dua panel di atas sumbu tanggal yang sama.
 *
 * Nilai hanya muncul selama ditahan. Dengan jari ada jeda singkat supaya menggulir halaman tidak
 * memunculkan nilai, dan begitu jari diangkat nilainya hilang. Dengan tetikus nilainya mengikuti penunjuk.
 *
 * panel: [{ tinggi, seri: [{ jenis: 'garis'|'batang'|'lilin', data, warna, warnaMinus, putus, kanan }], tulis, tulisKanan, nol, nama }]
 * Seri 'lilin' membawa o, h, l dan data sebagai penutupan. Seri dengan kanan: true memakai sumbu sendiri di sebelah kanan;
 * kalau ada seri seperti itu, sumbu utamanya pindah ke kiri.
 */
import { ukuranCandle } from '@/terminal/grafik/candle.mjs';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { tanggal } from '@/terminal/flow/format.mjs';

const props = defineProps({
  tanggal: { type: Array, required: true },
  panel: { type: Array, required: true },
  baca: { type: Function, required: true },
  label: { type: String, required: true },
  kosong: { type: Array, default: () => [] },
});

const JEDA = 26, BAWAH = 18;
const akar = ref(null), lebar = ref(320), tunjuk = ref(null);
let pengamat = null;
onMounted(() => {
  pengamat = new ResizeObserver(([e]) => { const w = Math.round(e.contentRect.width); if (w > 0) lebar.value = w; });
  pengamat.observe(akar.value);
});
onBeforeUnmount(() => { pengamat?.disconnect(); clearTimeout(tunda); });

const n = computed(() => props.tanggal.length);
const dua = computed(() => props.panel.some(p => p.seri.some(s => s.kanan)));
// Lebar sumbu mengikuti tulisan terpanjangnya, supaya ruangnya dipakai grafik.
const KIRI = computed(() => (dua.value ? tulisan(sumbuPanel.value.map(p => p.utama)) : 0));
const KANAN = computed(() => tulisan(sumbuPanel.value.map(p => (dua.value ? p.kanan : p.utama)).filter(Boolean)));
const dalam = computed(() => Math.max(40, lebar.value - KANAN.value - KIRI.value));
const ujung = computed(() => KIRI.value + dalam.value);
const jarak = computed(() => dalam.value / Math.max(1, n.value));
const x = i => KIRI.value + (i + 0.5) * jarak.value;
const ATAS = computed(() => (props.panel[0]?.nama ? 18 : 8));
const tinggi = computed(() => ATAS.value + props.panel.reduce((s, p) => s + p.tinggi, 0) + JEDA * (props.panel.length - 1) + BAWAH);

function langkah(rentang, banyak) {
  const kasar = rentang / banyak, p = 10 ** Math.floor(Math.log10(kasar)), k = kasar / p;
  return (k > 5 ? 10 : k > 2.5 ? 5 : k > 2 ? 2.5 : k > 1 ? 2 : 1) * p;
}

function sumbu(seri, p, atas, nol, tulis) {
  let lo = Infinity, hi = -Infinity;
  for (const s of seri) for (const d of s.jenis === 'lilin' ? [s.h, s.l] : [s.data]) for (const v of d) if (v != null) { if (v < lo) lo = v; if (v > hi) hi = v; }
  if (!Number.isFinite(lo)) { lo = 0; hi = 1; }
  if (nol) { lo = Math.min(lo, 0); hi = Math.max(hi, 0); }
  if (hi === lo) { const g = Math.abs(hi) * 0.02 || 1; hi += g; lo -= g; }
  const ruang = (hi - lo) * 0.06;
  if (!(nol && lo === 0)) lo -= ruang;
  if (!(nol && hi === 0)) hi += ruang;
  const y = v => atas + (hi - v) / (hi - lo) * p.tinggi, st = langkah(hi - lo, p.tinggi > 120 ? 4 : 2), garis = [];
  for (let v = Math.ceil(lo / st) * st; v <= hi + st * 1e-6; v += st) garis.push({ v, y: y(v), teks: tulis(Math.abs(v) < st * 1e-6 ? 0 : v, st) });
  return { y, garis, nolY: lo <= 0 && hi >= 0 ? y(0) : null };
}

const sumbuPanel = computed(() => {
  let y0 = ATAS.value;
  return props.panel.map(p => {
    const atas = y0, lain = p.seri.filter(s => s.kanan);
    y0 += p.tinggi + JEDA;
    return { atas, utama: sumbu(p.seri.filter(s => !s.kanan), p, atas, p.nol, p.tulis), kanan: lain.length ? sumbu(lain, p, atas, false, p.tulisKanan) : null };
  });
});
const pena = typeof document === 'undefined' ? null : document.createElement('canvas').getContext('2d');
function tulisan(daftar) {
  if (pena && akar.value) pena.font = `9.5px ${getComputedStyle(akar.value).fontFamily}`;
  return Math.ceil(Math.max(0, ...daftar.flatMap(s => s.garis.map(g => (pena ? pena.measureText(g.teks).width : g.teks.length * 5.5))))) + 8;
}

const susunan = computed(() => {
  return props.panel.map((p, nomor) => {
    const { atas, utama, kanan } = sumbuPanel.value[nomor];
    const w = Math.max(1, Math.min(14, jarak.value * 0.72));
    const seri = p.seri.map(s => {
      const y = (s.kanan ? kanan : utama).y;
      if (s.jenis === 'batang') {
        const y00 = y(0), jalur = tanda => s.data.map((v, i) => {
          if (v == null || v === 0 || v > 0 !== tanda) return '';
          const t = Math.max(0.8, Math.abs(y(v) - y00));
          return `M${(x(i) - w / 2).toFixed(1)},${(v > 0 ? y00 - t : y00).toFixed(1)}h${w.toFixed(1)}v${t.toFixed(1)}h${(-w).toFixed(1)}z`;
        }).join('');
        return { ...s, plus: jalur(true), minus: jalur(false) };
      }
      if (s.jenis === 'lilin') {
        // badan dan sumbu dibulatkan ke piksel layar, jadi sumbunya selalu tepat di tengah
        const dpr = window.devicePixelRatio || 1, u = ukuranCandle(jarak.value, dpr), b = u.badan / dpr, g = u.sumbu / dpr, bulat = v => Math.round(v * dpr) / dpr;
        const jalur = naik => s.data.map((c, i) => {
          if (c == null || !(c > 0)) return ''; const o = s.o[i] > 0 ? s.o[i] : null; if (c >= (o ?? s.data[i - 1] ?? c) !== naik) return '';
          const kiri = bulat(x(i) - b / 2), tengah = kiri + (b - g) / 2, atas = bulat(y(s.h[i])), bawah = Math.max(atas + g, bulat(y(s.l[i]))), sumbu = `M${tengah},${atas}h${g}V${bawah}h${-g}z`;
          if (o == null && s.h[i] === s.l[i]) return `M${kiri},${bulat(y(c)) - g}h${b}v${2 * g}h${-b}z`;   // harga hariannya tidak lengkap: garis datar di penutupan
          if (o == null) return `${sumbu}M${tengah},${bulat(y(c))}h${b / 2}v${g}h${-b / 2}z`;
          const a = bulat(y(Math.max(c, o))), t = Math.max(g, bulat(y(Math.min(c, o))) - a);
          return `${sumbu}M${kiri},${a}h${b}v${t}h${-b}z`;
        }).join('');
        return { ...s, plus: jalur(true), minus: jalur(false) };
      }
      // Hari tanpa data memutus garis broker, tapi tidak memutus garis harga yang memang lengkap.
      // Satu hari yang berdiri sendiri digambar sebagai titik.
      let d = '', putus = true; const lepas = [];
      s.data.forEach((v, i) => { if (v == null) { putus = true; return; } const t = `${x(i).toFixed(1)},${y(v).toFixed(1)}`; if (putus && s.data[i + 1] == null) lepas.push([x(i), y(v)]); d += (putus ? 'M' : 'L') + t; putus = false; });
      return { ...s, d, lepas, y };
    });
    return { ...p, atas, garis: utama.garis, kanan, seri, nolY: utama.nolY };
  });
});

/** Tahun ditulis begitu rentangnya melewati pergantian tahun. */
const tandaTanggal = computed(() => {
  const muat = Math.max(2, Math.floor(dalam.value / 74)), st = Math.max(1, Math.ceil(n.value / muat)), r = [], T = props.tanggal, tahun = n.value && T[0].slice(0, 4) !== T[n.value - 1].slice(0, 4);
  for (let i = n.value - 1; i >= 0; i -= st) r.push(i);
  return r.reverse().filter(i => x(i) > KIRI.value + 18 || n.value < 3).map(i => ({ i, x: x(i), ujung: x(i) > ujung.value - 18, teks: tanggal(T[i], false) + (tahun ? ` ${T[i].slice(2, 4)}` : '') }));
});

/** Rentang tanpa data broker: garisnya putus, ada titik redup di atas sumbu tanggal, dan kalau cukup lebar diberi tulisan. */
const celah = computed(() => {
  const s = new Set(props.kosong), r = []; let a = null;
  props.tanggal.forEach((d, i) => { if (s.has(d)) { a ??= i; } else if (a !== null) { r.push([a, i - 1]); a = null; } });
  if (a !== null) r.push([a, n.value - 1]);
  return r.filter(([p, q]) => (q - p + 1) * jarak.value > 74).map(([p, q]) => KIRI.value + (p + q + 1) / 2 * jarak.value);
});

const isi = computed(() => (tunjuk.value == null || tunjuk.value >= n.value ? null : props.baca(tunjuk.value)));
const kiri = computed(() => tunjuk.value != null && x(tunjuk.value) > KIRI.value + dalam.value / 2);

let jari = null, tunda = 0, mula = null;
const pilih = e => {
  const r = akar.value.getBoundingClientRect();
  tunjuk.value = Math.max(0, Math.min(n.value - 1, Math.floor((e.clientX - r.left - KIRI.value) / jarak.value)));
};
const lepas = () => { clearTimeout(tunda); tunda = 0; jari = mula = null; tunjuk.value = null; };
function turun(e) {
  if (e.pointerType !== 'touch') return pilih(e);
  if (jari !== null) return lepas();
  jari = e.pointerId; mula = { clientX: e.clientX, clientY: e.clientY };
  tunda = setTimeout(() => { tunda = 0; if (mula) pilih(mula); }, 120);
}
function gerak(e) {
  if (e.pointerType !== 'touch') return pilih(e);
  if (e.pointerId !== jari) return;
  if (tunda) {
    const dx = Math.abs(e.clientX - mula.clientX), dy = Math.abs(e.clientY - mula.clientY);
    if (dy > 8 && dy > dx) return lepas();
    if (dx < 6) return;
    clearTimeout(tunda); tunda = 0;
  }
  pilih(e);
}
const akhir = e => { if (e.pointerType !== 'touch' || e.pointerId === jari) lepas(); };
const naik = e => { if (e.pointerType === 'touch') akhir(e); };
const menu = e => { if (jari !== null) e.preventDefault(); };
function tuts(e) {
  const j = tunjuk.value ?? n.value - 1, k = { ArrowLeft: tunjuk.value == null ? j : j - 1, ArrowRight: tunjuk.value == null ? j : j + 1, Home: 0, End: n.value - 1 }[e.key];
  if (e.key === 'Escape') return lepas();
  if (k === undefined) return;
  e.preventDefault(); tunjuk.value = Math.max(0, Math.min(n.value - 1, k));
}
</script>

<template>
  <div ref="akar" class="flw-grafik" tabindex="0" role="img" :aria-label="label"
    @pointerdown="turun" @pointermove="gerak" @pointerup="naik" @pointercancel="akhir" @pointerleave="akhir"
    @contextmenu="menu" @keydown="tuts" @blur="lepas">
    <svg :width="lebar" :height="tinggi" aria-hidden="true">
      <circle v-for="d in kosong" :key="'t' + d" :cx="x(props.tanggal.indexOf(d))" :cy="tinggi - BAWAH - 1" r="1.3" class="hampa" />
      <text v-for="t in celah" :key="'k' + t" :x="t" :y="tinggi - BAWAH - 6" text-anchor="middle" class="angka">data kosong</text>
      <g v-for="(p, i) in susunan" :key="i">
        <g v-for="g in p.garis" :key="g.v">
          <line :x1="KIRI" :x2="ujung" :y1="g.y" :y2="g.y" class="kisi" />
          <text :x="dua ? KIRI - 6 : ujung + 6" :y="g.y + 3" :text-anchor="dua ? 'end' : 'start'" class="angka">{{ g.teks }}</text>
        </g>
        <template v-if="p.kanan"><text v-for="g in p.kanan.garis" :key="'r' + g.v" :x="ujung + 6" :y="g.y + 3" class="angka harga">{{ g.teks }}</text></template>
        <line v-if="p.nol && p.nolY != null" :x1="KIRI" :x2="ujung" :y1="p.nolY" :y2="p.nolY" class="nol" />
        <template v-for="(s, k) in p.seri" :key="k">
          <template v-if="s.jenis === 'batang' || s.jenis === 'lilin'">
            <path :d="s.plus" :fill="s.warna" :shape-rendering="s.jenis === 'lilin' ? 'crispEdges' : null" /><path :d="s.minus" :fill="s.warnaMinus || s.warna" :shape-rendering="s.jenis === 'lilin' ? 'crispEdges' : null" />
          </template>
          <path v-else :d="s.d" fill="none" :stroke="s.warna" :stroke-width="s.tebal || 1.6" :stroke-dasharray="s.putus ? '4 3' : null" stroke-linejoin="round" stroke-linecap="round" />
          <circle v-for="[a, b] in s.lepas" :key="a" :cx="a" :cy="b" r="2.4" :fill="s.warna" />
        </template>
        <text v-if="p.nama" :x="KIRI + 2" :y="p.atas - 6" class="nama">{{ p.nama }}</text>
      </g>
      <text v-for="t in tandaTanggal" :key="t.i" :x="t.ujung ? ujung : t.x" :y="tinggi - 4" :text-anchor="t.ujung ? 'end' : 'middle'" class="angka">{{ t.teks }}</text>
      <g v-if="isi">
        <line :x1="x(tunjuk)" :x2="x(tunjuk)" :y1="ATAS" :y2="tinggi - BAWAH" class="tunjuk" />
        <template v-for="(p, i) in susunan" :key="'t' + i">
          <template v-for="(s, k) in p.seri" :key="k">
            <circle v-if="s.y && s.data[tunjuk] != null" :cx="x(tunjuk)" :cy="s.y(s.data[tunjuk])" r="3" :fill="s.warna" class="titik" />
          </template>
        </template>
      </g>
    </svg>
    <div v-if="isi" class="flw-nilai" :class="{ kiri }" :style="kiri ? { left: KIRI + 4 + 'px' } : { right: KANAN + 4 + 'px' }">
      <b>{{ isi.judul }}</b>
      <div v-for="(b, i) in isi.baris" :key="i"><i v-if="b.warna" :style="{ background: b.warna }"></i><span>{{ b.nama }}</span><em>{{ b.nilai }}</em></div>
      <p v-if="isi.ket">{{ isi.ket }}</p>
    </div>
  </div>
</template>
