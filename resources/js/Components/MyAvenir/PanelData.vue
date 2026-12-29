<script setup>
import { computed } from 'vue';
import GrafikGaris from './GrafikGaris.vue';
import Keterangan from '@/Pages/AvenirTerminal/Partials/Keterangan.vue';
import { angka } from '@/Composables/useMyAvenir';

const props = defineProps({ data: { type: Object, required: true } });
const panel = defineModel({ type: String, default: 'fundamental' });
const f = computed(() => props.data.fundamental), t = computed(() => props.data.teknikal);
const empat = computed(() => f.value.kuartal.slice(-4));
const BARIS = [['pendapatan', 'Pendapatan', 0], ['bahan_baku', 'Bahan baku', 0], ['laba_kotor', 'Laba kotor', 0], ['laba_bersih', 'Laba bersih', 0], ['margin_kotor', 'Margin kotor %', 1]];
const persen = (x) => `${angka(x)}%`, harga = (x) => angka(x, 0);
const satuan = { harga, angka, persen, lebar: persen, kali: (x) => `${angka(x, 2)}x` };
const ukuran = computed(() => Object.values(t.value.ukuran));
const level = computed(() => ['R2', 'R1', 'S1', 'S2'].map((k) => [k[0] === 'R' ? `Resistance ${k[1]}` : `Support ${k[1]}`, t.value.level[k]]));
</script>

<template>
  <section aria-labelledby="judul-data">
    <header>
      <h2 id="judul-data">Data {{ f.kode }}<Keterangan nama="Data"><p>{{ f.nama }} tidak ada di bursa. Semua angkanya karangan, untuk mencoba alurnya.</p><p>Data emiten nyata disambungkan sesudah hak pakainya dipastikan.</p></Keterangan></h2>
      <div class="pilih" role="group" aria-label="Jenis data">
        <button type="button" :aria-pressed="panel === 'fundamental'" @click="panel = 'fundamental'">Fundamental</button>
        <button type="button" :aria-pressed="panel === 'teknikal'" @click="panel = 'teknikal'">Teknikal</button>
      </div>
    </header>

    <template v-if="panel === 'fundamental'">
      <GrafikGaris nama="Margin kotor per kuartal" :label="f.kuartal.map((q) => q.periode)" :seri="[{ nama: 'Margin kotor', warna: 'var(--brand-accent)', nilai: f.kuartal.map((q) => q.margin_kotor) }]" :format="persen" :tinggi="136" titik />
      <table>
        <thead><tr><th scope="col">{{ f.satuan }}</th><th v-for="q in empat" :key="q.periode" scope="col">{{ q.periode }}</th></tr></thead>
        <tbody><tr v-for="[k, n, d] in BARIS" :key="k"><th scope="row">{{ n }}</th><td v-for="q in empat" :key="q.periode">{{ angka(q[k], d) }}</td></tr></tbody>
      </table>
    </template>

    <template v-else>
      <p class="harga"><b>{{ harga(t.harga) }}</b> <span :data-arah="t.ubah < 0 ? 'turun' : 'naik'">{{ t.ubah > 0 ? '+' : '' }}{{ persen(t.ubah) }}</span> penutupan</p>
      <GrafikGaris nama="Harga penutupan" :label="t.seri.map((s) => `Sesi ${s.s}`)" :seri="[{ nama: 'Harga', warna: 'var(--brand-ink)', nilai: t.seri.map((s) => s.c) }, { nama: 'MA 20', warna: 'var(--ma-kuning)', nilai: t.seri.map((s) => s.ma20) }]" :format="harga" :tinggi="170" />
      <dl>
        <div v-for="u in ukuran" :key="u.l"><dt>{{ u.l }}</dt><dd>{{ satuan[u.j](u.v) }}</dd></div>
        <div v-for="[n, l] in level" :key="n"><dt>{{ n }}</dt><dd>{{ harga(l.v) }}</dd></div>
      </dl>
    </template>
    <p class="sumber">{{ f.sumber }}, {{ panel === 'fundamental' ? f.per : t.per }}</p>
  </section>
</template>

<style scoped>
.pilih { display: flex; }
.pilih button { border-radius: 0; margin-left: -1px; }
.pilih button:first-child { border-radius: 6px 0 0 6px; margin-left: 0; }
.pilih button:last-child { border-radius: 0 6px 6px 0; }
.pilih button[aria-pressed=true] { position: relative; border-color: var(--brand-accent); background: var(--brand-soft); color: var(--brand-accent); font-weight: 700; }
table { width: 100%; margin-top: 12px; border-collapse: collapse; font-size: 12.5px; }
th, td { padding: 6px 0 6px 6px; border-top: 1px solid var(--brand-border); text-align: right; font-weight: 500; white-space: nowrap; }
thead th { border-top: 0; font-size: 12px; color: var(--brand-muted); }
tr > :first-child { padding-left: 0; text-align: left; font-weight: 400; color: var(--brand-muted); }
td:last-child { font-weight: 700; }
.harga { margin-bottom: 6px; font-size: 12.5px; color: var(--brand-muted); }
.harga b { font-size: 20px; font-weight: 720; letter-spacing: -.02em; color: var(--brand-ink); }
[data-arah=turun] { color: var(--status-down); font-weight: 650; }
[data-arah=naik] { color: var(--status-up); font-weight: 650; }
dl { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 0 18px; margin-top: 10px; font-size: 12.5px; }
dl div { display: flex; justify-content: space-between; gap: 10px; padding: 6px 0; border-top: 1px solid var(--brand-border); }
dt { color: var(--brand-muted); line-height: 1.35; }
dd { font-weight: 650; white-space: nowrap; }
</style>
