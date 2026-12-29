<script setup>
/** Flow satu emiten. Kiriman dan hitungannya sama dengan menu Flow Terminal (`terminal/flow`), di sini cuma ditampilkan ringkas. */
import { computed, ref, shallowRef, watch } from 'vue';
import axios from 'axios';
import { Link } from '@inertiajs/vue3';
import GrafikGaris from './GrafikGaris.vue';
import Keterangan from '@/Pages/AvenirTerminal/Partials/Keterangan.vue';
import { aksi, asingResmi, buka, irisan, jumlahkan, netAsing, ringkasan, tabelBroker } from '@/terminal/flow/hitung.mjs';
import { harga, rentang, ringkas, rupiah, tanggal } from '@/terminal/flow/format.mjs';
import { smartMoney } from '@/terminal/flow/smart-money.mjs';
import { teksSmartMoney } from '@/terminal/flow/teks-smart-money.mjs';

const props = defineProps({ kode: { type: String, required: true } });
const SESI = 120, RENTANG = [[1, 'Harian'], [5, '5 hari'], [20, '1 bulan']], BARIS = 5;
const simpanan = new Map(); // emiten yang sudah dibuka tidak diambil lagi selama halamannya terbuka
const kiriman = shallowRef(null), galat = ref(''), sesi = ref(1);

async function ambil(k) {
  galat.value = '';
  kiriman.value = simpanan.get(k) ?? null;
  if (kiriman.value) return;
  try {
    const { data } = await axios.get(`/api/my-avenir/flow/${k}`, { timeout: 30000 });
    if (!data.gagal) simpanan.set(k, data);
    if (k === props.kode) kiriman.value = data;
  } catch {
    if (k === props.kode) galat.value = `Data flow ${k} gagal diambil.`;
  }
}
watch(() => props.kode, ambil, { immediate: true });

const data = computed(() => (kiriman.value?.isi ? buka(kiriman.value.isi) : null));
const hasil = computed(() => (data.value ? smartMoney(data.value, data.value.sesi.at(-1).d) : null));
const teks = computed(() => (hasil.value?.siap ? teksSmartMoney(hasil.value) : null));
const arahWarna = { '#22c98d': 'naik', '#ff5c72': 'turun' };
const lpm = computed(() => { const R = hasil.value.R.slice(-SESI), nol = R[0].lpm; return R.map((r) => ({ d: r.d, v: (r.lpm - nol) * 100 })); });
const hari = (d) => Date.parse(`${d}T00:00:00Z`) / 864e5;
const adv = (v) => `${v > 0 ? '+' : ''}${Math.round(v).toLocaleString('id-ID')}% ADV`;

const broker = computed(() => {
  const s = irisan(data.value.sesi, data.value.sesi.length - 1, sesi.value), m = jumlahkan(s), t = tabelBroker(m, true), r = ringkasan(m);
  return { per: rentang(s[0].d, s.at(-1).d), aksi: aksi(r.beli, r.jual), baris: Array.from({ length: Math.min(BARIS, Math.max(t.beli.length, t.jual.length)) }, (_, i) => [t.beli[i], t.jual[i]]),
    asing: netAsing(s, data.value.reg).reduce((a, b) => a + b, 0), resmi: asingResmi(data.value.harga, s[0].d, s.at(-1).d) };
});
const tertinggal = computed(() => { const h = data.value.harga.d.at(-1), s = data.value.sesi.at(-1).d; return h > s ? `Data broker baru sampai ${tanggal(s)}, harga sudah ${tanggal(h)}.` : ''; });
const polos = (x) => x.replace(/^— /, ''); // tanda datar Terminal tidak diperlukan di samping tulisannya
const arah = (v) => (v > 0 ? 'naik' : v < 0 ? 'turun' : 'tetap');
</script>

<template>
  <div class="flow">
    <p v-if="galat" class="kosong" role="alert">{{ galat }} <button type="button" class="tautan" @click="ambil(kode)">Coba lagi</button></p>
    <p v-else-if="!kiriman" class="kosong" role="status">Mengambil data broker {{ kode }}.</p>
    <p v-else-if="kiriman.kosong" class="kosong">{{ kiriman.kosong }} <button v-if="kiriman.gagal" type="button" class="tautan" @click="ambil(kode)">Coba lagi</button></p>
    <template v-else>
      <p v-if="tertinggal" class="kosong tertinggal">{{ tertinggal }}</p>
      <h3>Smart Money<Keterangan nama="Smart Money"><p><b>Big money</b>: broker dengan nilai per transaksi besar. Kelompoknya dibentuk ulang tiap hari.</p><p><b>LPM</b>: net beli semua broker, ditimbang menurut besar transaksinya, dibagi rata-rata nilai 20 sesi (ADV). Naik terindikasi akumulasi, turun distribusi.</p><p>Hitungannya sama dengan menu Flow di Terminal. Belum terbukti memprediksi harga, satu broker mewakili banyak nasabah, dan ini bukan rekomendasi.</p></Keterangan></h3>
      <template v-if="teks">
        <p class="status"><b :data-arah="arahWarna[teks.warna]">{{ polos(`${teks.panah} ${teks.status}`) }}</b> {{ teks.inti }}</p>
        <GrafikGaris nama="LPM" :label="lpm.map((x) => tanggal(x.d))" :waktu="lpm.map((x) => hari(x.d))" :seri="[{ nama: `LPM ${lpm.length} sesi`, warna: 'var(--brand-accent)', nilai: lpm.map((x) => x.v) }]" :format="adv" :sumbu-y="(v) => v.toLocaleString('id-ID')" :tinggi="130" />
        <dl><div v-for="k in teks.kotak" :key="k.nama"><dt>{{ k.nama }}<small>{{ k.inti }}</small></dt><dd :data-arah="arahWarna[k.warna]">{{ polos(k.nilai) }}</dd></div></dl>
      </template>
      <p v-else class="kosong">Riwayat big money {{ kode }} baru {{ hasil.n }} sesi. Smart Money butuh paling sedikit 20.</p>

      <div class="kepala-broker">
        <h3>Broker</h3>
        <div class="pilih" role="group" aria-label="Rentang broker"><button v-for="[n, t] in RENTANG" :key="n" type="button" :aria-pressed="sesi === n" @click="sesi = n">{{ t }}</button></div>
      </div>
      <p class="kosong">{{ broker.per }}. Broker Action: {{ broker.aksi.nama }}.</p>
      <table>
        <thead><tr><th scope="col">Net beli</th><th scope="col">Nilai</th><th scope="col">Avg</th><th scope="col" class="sekat">Net jual</th><th scope="col">Nilai</th><th scope="col">Avg</th></tr></thead>
        <tbody><tr v-for="(b, i) in broker.baris" :key="i"><template v-for="(r, s) in b" :key="s"><td class="kode" :class="{ sekat: s }"><abbr v-if="r" :title="data.reg[r.kode]?.nama ?? 'Nama belum terdaftar'">{{ r.kode }}</abbr></td><td :data-arah="s ? 'turun' : 'naik'">{{ r ? ringkas(r.nilai) : '' }}</td><td>{{ r ? harga(r.rata) : '' }}</td></template></tr></tbody>
      </table>
      <dl><div><dt>Net broker asing</dt><dd :data-arah="arah(broker.asing)">{{ rupiah(broker.asing) }}</dd></div><div><dt>Net asing resmi bursa</dt><dd v-if="broker.resmi !== null" :data-arah="arah(broker.resmi)">{{ rupiah(broker.resmi) }}</dd><dd v-else class="hampa">kosong</dd></div></dl>
      <p class="sumber">{{ kiriman.sumber }}, {{ kiriman.per }}. <Link :href="`/desk-brief/terminal?symbol=${kode}`">Flow lengkap di Terminal</Link></p>
    </template>
  </div>
</template>

<style scoped>
h3 { display: flex; align-items: center; font-size: 13.5px; font-weight: 700; }
.tertinggal { margin-bottom: 8px; }
.status { margin: 4px 0 10px; line-height: 1.5; }
.status b { font-weight: 700; }
dl { margin-top: 10px; font-size: 12.5px; }
dl div { display: flex; justify-content: space-between; align-items: center; gap: 12px; padding: 6px 0; border-top: 1px solid var(--brand-border); }
dt { min-width: 0; line-height: 1.35; color: var(--brand-muted); }
dt small { display: block; font-size: 11.5px; }
dd { flex: none; font-weight: 650; white-space: nowrap; }
dd.hampa { font-weight: 400; color: var(--brand-muted); }
.kepala-broker { display: flex; align-items: center; justify-content: space-between; gap: 10px; margin: 16px 0 6px; }
.pilih { display: flex; }
.pilih button { border-radius: 0; margin-left: -1px; padding-inline: 9px; font-size: 12px; }
.pilih button:first-child { border-radius: 6px 0 0 6px; margin-left: 0; }
.pilih button:last-child { border-radius: 0 6px 6px 0; }
.pilih button[aria-pressed=true] { position: relative; border-color: var(--brand-accent); background: var(--brand-soft); color: var(--brand-accent); font-weight: 700; }
table { width: 100%; margin-top: 8px; border-collapse: collapse; font-size: 12.5px; }
th, td { padding: 6px 0 6px 6px; border-top: 1px solid var(--brand-border); text-align: right; font-weight: 500; white-space: nowrap; }
thead th { border-top: 0; font-size: 11.5px; color: var(--brand-muted); }
tr > :first-child, tr > .sekat { text-align: left; }
tr > :first-child { padding-left: 0; }
.sekat { padding-left: 14px; }
.kode { font-weight: 700; }
abbr { text-decoration: none; }
[data-arah=turun] { color: var(--status-down); }
[data-arah=naik] { color: var(--status-up); }
.sumber a { color: var(--brand-link); text-decoration: underline; text-underline-offset: 3px; }
</style>
