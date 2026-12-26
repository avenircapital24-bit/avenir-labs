<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import Keterangan from '../Keterangan.vue';
import FlowRentang from './FlowRentang.vue';
import { intensitas, irisan } from '@/terminal/flow/hitung.mjs';
import { persen, persenTanda, rasio, ringkas } from '@/terminal/flow/format.mjs';
import { pakaiSetelan } from './setelan';
import { namaBroker, warnaBroker } from './warna';

const props = defineProps({ data: { type: Object, required: true }, akhir: { type: Number, required: true } });
const { rentang: atur } = pakaiSetelan(), kotak = ref(null), lebar = ref(320), tunjuk = ref(null);
let pengamat = null;
onMounted(() => { pengamat = new ResizeObserver(([e]) => { const w = Math.round(e.contentRect.width); if (w > 0) lebar.value = w; }); pengamat.observe(kotak.value); });
onBeforeUnmount(() => pengamat?.disconnect());

const potongan = computed(() => irisan(props.data.sesi, props.akhir, atur.intensitas));
const r = computed(() => { const a = props.akhir + 1 - potongan.value.length; return intensitas(potongan.value, props.data.sesi.slice(Math.max(0, a - 20), a)); });
const lonjak = v => (v == null ? '-' : v === Infinity ? 'baru' : rasio(v, 2));
const angka = computed(() => [
  { nama: 'Broker aktif', nilai: String(r.value.baris.length) },
  { nama: 'Top 5', nilai: persen(r.value.lima) },
  { nama: 'HHI', nilai: Math.round(r.value.hhi).toLocaleString('id-ID'), sub: r.value.kelas, jaga: r.value.hhi >= 2500 },
  { nama: 'Tiket pasar', nilai: ringkas(r.value.tiket), sub: r.value.ubahTiket == null ? '' : persenTanda(r.value.ubahTiket, 0) },
  { nama: 'Intensitas', nilai: rasio(r.value.pasar, 2), sub: 'biasa', jaga: r.value.pasar >= 1.5 },
]);

/** Peta gelembung: 25 broker terbesar, sumbu datar log. Label dilewati kalau menimpa label yang lebih besar. */
const TINGGI = 270, ATAS = 14, BAWAH = 34, KIRI = 34;
const peta = computed(() => {
  const isi = r.value.baris.slice(0, 25).filter(x => x.porsi > 0); if (!isi.length) return null;
  const kecil = lebar.value < 520, lo = Math.log10(isi.at(-1).porsi * 0.8), hi = Math.log10(isi[0].porsi * 1.35), dalam = lebar.value - KIRI - 6;
  const x = v => KIRI + (Math.log10(v) - lo) / (hi - lo || 1) * dalam, y = v => ATAS + (1 - v) * (TINGGI - ATAS - BAWAH);
  const titik = isi.map(b => ({ ...b, x: x(b.porsi), y: y(b.beli), r: (kecil ? 3 : 4) + (kecil ? 7 : 10) * Math.sqrt(Math.min(b.tiket || 1, 5) / 5) })), label = [];
  for (const b of titik.slice(0, 14)) { const l = { kode: b.kode, x: Math.min(lebar.value - 10, b.x), y: b.y - b.r - 3 < 11 ? b.y + b.r + 10 : b.y - b.r - 3 }; if (!label.some(q => Math.abs(q.x - l.x) < 17 && Math.abs(q.y - l.y) < 11)) label.push(l); }
  const garis = [0.001, 0.002, 0.005, 0.01, 0.02, 0.05, 0.1, 0.2, 0.5].map(v => ({ v, x: x(v) })).filter(g => g.x >= KIRI + 6 && g.x <= lebar.value - 12);
  return { titik, label, garis: garis.filter((g, i) => !i || g.x - garis[i - 1].x > 30), y };
});
const pilihan = computed(() => peta.value?.titik.find(b => b.kode === tunjuk.value) ?? null);
function cari(e) {
  const k = e.currentTarget.getBoundingClientRect(), px = e.clientX - k.left, py = e.clientY - k.top; let d = 26, a = null;
  for (const b of peta.value.titik) { const j = Math.hypot(b.x - px, b.y - py) - b.r; if (j < d) { d = j; a = b.kode; } }
  tunjuk.value = a;
}
</script>

<template>
  <section class="card">
    <div class="chd">
      <div class="t">Intensitas Broker<Keterangan nama="Intensitas Broker">
        <p>Aktivitas tiap broker pada rentang terpilih, dibanding 20 sesi sebelumnya.</p>
        <p><b>Partisipasi</b>: porsinya dari seluruh nilai beli dan jual.</p>
        <p><b>Beli</b>: porsi beli dari transaksinya sendiri. Di atas 50% dominan beli.</p>
        <p><b>Tiket</b>: nilai rata-rata per transaksi dibanding pasar. Di atas 1× lebih besar dari rata-rata.</p>
        <p><b>Lonjakan</b>: nilai harian dibanding kebiasaannya sendiri. "Baru" berarti tidak aktif 20 sesi sebelumnya.</p>
        <p><b>Aktif</b>: porsi hari broker itu bertransaksi.</p>
        <p><b>Top 5</b>: porsi lima broker terbesar. Tiket pasar dan intensitas pasar dibanding kebiasaan 20 sesi sebelumnya.</p>
        <p><b>HHI</b>: konsentrasi. Di bawah 1.500 rendah, sampai 2.500 sedang, di atasnya tinggi.</p>
        <p><b>Peta</b>: makin ke kanan makin besar porsinya, makin ke atas makin dominan beli, makin besar gelembung makin besar tiketnya. Tahan gelembungnya untuk melihat angkanya.</p>
      </Keterangan></div>
      <FlowRentang v-model="atur.intensitas" nama="Intensitas Broker" :sesi="data.sesi" :akhir="akhir" />
    </div>
    <p v-if="potongan.length > 1" class="flw-sub">{{ potongan.length }} sesi</p>
    <dl class="flw-ringkas"><div v-for="a in angka" :key="a.nama"><dt>{{ a.nama }}</dt><dd :class="{ jaga: a.jaga }">{{ a.nilai }}</dd><small v-if="a.sub">{{ a.sub }}</small></div></dl>
    <h4>Peta intensitas <span>gelembung besar berarti tiketnya besar</span></h4>
    <div ref="kotak" class="flw-peta">
      <svg v-if="peta" :width="lebar" :height="TINGGI" role="img" aria-label="Peta intensitas broker: porsi partisipasi dan porsi beli" @pointerdown="cari" @pointermove="cari" @pointerup="$event.pointerType === 'touch' && (tunjuk = null)" @pointercancel="tunjuk = null" @pointerleave="tunjuk = null" @contextmenu.prevent>
        <g v-for="v in [0, 0.25, 0.5, 0.75, 1]" :key="v"><line :x1="KIRI" :x2="lebar" :y1="peta.y(v)" :y2="peta.y(v)" :class="v === 0.5 ? 'tengah' : 'kisi'" /><text :x="KIRI - 5" :y="peta.y(v) + 3" text-anchor="end">{{ v * 100 }}%</text></g>
        <g v-for="g in peta.garis" :key="g.v"><line :x1="g.x" :x2="g.x" :y1="peta.y(1)" :y2="peta.y(0)" class="kisi" /><text :x="g.x" :y="TINGGI - 20" text-anchor="middle">{{ persen(g.v, g.v < 0.01 ? 1 : 0) }}</text></g>
        <text :x="lebar - 3" :y="peta.y(1) + 11" text-anchor="end">dominan beli</text><text :x="lebar - 3" :y="peta.y(0) - 5" text-anchor="end">dominan jual</text>
        <text :x="KIRI + (lebar - KIRI) / 2" :y="TINGGI - 5" text-anchor="middle">porsi partisipasi (skala log)</text><text :x="KIRI + 4" :y="peta.y(1) + 11">porsi beli</text>
        <circle v-for="b in peta.titik" :key="b.kode" :cx="b.x" :cy="b.y" :r="b.r" :fill="warnaBroker(data.reg, b.kode)" :stroke="warnaBroker(data.reg, b.kode)" :fill-opacity="tunjuk === b.kode ? 0.85 : 0.4" />
        <text v-for="l in peta.label" :key="'l' + l.kode" :x="l.x" :y="l.y" text-anchor="middle" class="kode" :style="{ fill: warnaBroker(data.reg, l.kode) }">{{ l.kode }}</text>
      </svg>
      <div v-if="pilihan" class="flw-nilai" :style="pilihan.x > lebar / 2 ? { left: '40px' } : { right: '4px' }">
        <b>{{ pilihan.kode }} {{ namaBroker(data.reg, pilihan.kode) }}</b>
        <div><span>Partisipasi</span><em>{{ persen(pilihan.porsi) }}</em></div><div><span>Beli</span><em>{{ persen(pilihan.beli, 0) }}</em></div><div><span>Tiket</span><em>{{ rasio(pilihan.tiket, 2) }} pasar</em></div><div><span>Lonjakan</span><em>{{ lonjak(pilihan.lonjak) }}</em></div>
      </div>
    </div>
    <table class="flw-tabel enam">
      <thead><tr><th class="k">Broker</th><th>Partisipasi</th><th>Beli</th><th>Tiket</th><th>Lonjakan</th><th>Aktif</th></tr></thead>
      <tbody>
        <tr v-for="b in r.baris.slice(0, 12)" :key="b.kode" :title="namaBroker(data.reg, b.kode)">
          <td class="k"><b :style="{ color: warnaBroker(data.reg, b.kode) }">{{ b.kode }}</b></td><td>{{ persen(b.porsi) }}</td>
          <td :class="b.beli >= 0.55 ? 'naik' : b.beli <= 0.45 ? 'turun' : ''">{{ persen(b.beli, 0) }}</td><td>{{ rasio(b.tiket, 2) }}</td><td :class="{ jaga: b.lonjak >= 2 }">{{ lonjak(b.lonjak) }}</td><td>{{ persen(b.aktif, 0) }}</td>
        </tr>
      </tbody>
    </table>
  </section>
</template>
