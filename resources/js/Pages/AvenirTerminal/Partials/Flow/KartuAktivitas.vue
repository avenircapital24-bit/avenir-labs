<script setup>
import { computed, ref, watch } from 'vue';
import FlowGrafik from './FlowGrafik.vue';
import FlowInfo from './FlowInfo.vue';
import FlowPilih from './FlowPilih.vue';
import { brokerUtama, harian, jumlahkan, kumulatif, potong } from '@/terminal/flow/hitung.mjs';
import { bulan, rentang, ringkas, tanda, tanggal } from '@/terminal/flow/format.mjs';
import { DERET, namaBroker } from './warna';

const props = defineProps({ data: { type: Object, required: true }, akhir: { type: Number, required: true }, broker: { type: String, default: null } });
const emit = defineEmits(['update:broker']);
const tampil = ref('garis'), lama = ref(60), satuan = ref('nilai'), tambah = ref([]), mati = ref([]), geserBulan = ref(0);
const MAKS = DERET.length;

const potongan = computed(() => potong(props.data.sesi.slice(Math.max(0, props.akhir - lama.value + 1), props.akhir + 1), props.data.harga));
const jumlah = computed(() => jumlahkan(potongan.value.sesi));
const utama = computed(() => brokerUtama(jumlah.value, 3));
const deret = computed(() => [...new Set([...utama.value, ...tambah.value])].slice(0, MAKS));
const warna = k => DERET[deret.value.indexOf(k) % MAKS];
const semuaKode = computed(() => [...props.data.sesi.reduce((s, x) => { for (const k of x.isi.keys()) s.add(k); return s; }, new Set())].sort());
const lain = computed(() => semuaKode.value.filter(k => !deret.value.includes(k)));

// Broker yang dipilih dari tabel Broker Summary dibuka di kalendernya.
watch(() => props.broker, k => { if (k) { tampil.value = 'kalender'; geserBulan.value = 0; } });
const kalBroker = computed(() => props.broker ?? utama.value[0] ?? semuaKode.value[0]);

function tukar(k) { mati.value = mati.value.includes(k) ? mati.value.filter(x => x !== k) : [...mati.value, k]; }
function pakai(e) { const k = e.target.value; e.target.value = ''; if (!k) return; tambah.value = [...tambah.value, k].slice(-(MAKS - utama.value.length)); mati.value = mati.value.filter(x => x !== k); }

const grafik = computed(() => {
  // Garis memakai hari bursa sebagai sumbu, jadi hari yang datanya kosong terlihat sebagai celah.
  const sesi = potongan.value.sesi, posisi = new Map(sesi.map((s, i) => [s.d, i])), dari = sesi[0].d, sampai = sesi.at(-1).d;
  const tgl = [...new Set([...props.data.harga.d.filter(d => d >= dari && d <= sampai), ...posisi.keys()])].sort();
  const nyala = deret.value.filter(k => !mati.value.includes(k));
  const seri = nyala.map(k => { const v = kumulatif(sesi, k, satuan.value); return { kode: k, jenis: 'garis', warna: warna(k), tebal: 1.7, data: tgl.map(d => (posisi.has(d) ? v[posisi.get(d)] : null)) }; });
  return { tgl, seri, kosong: tgl.filter(d => !posisi.has(d)), panel: [{ tinggi: 230, nol: true, tulis: v => ringkas(v), seri }] };
});
const baca = i => { const g = grafik.value; return { judul: tanggal(g.tgl[i]), baris: g.seri.every(s => s.data[i] == null) ? [{ nama: 'Data broker', nilai: 'kosong' }] : g.seri.map(s => ({ nama: s.kode, nilai: tanda(s.data[i]), warna: s.warna })) }; };

const kalender = computed(() => {
  const [y, m] = props.data.sesi[props.akhir].d.split('-').map(Number), t = new Date(Date.UTC(y, m - 1 + geserBulan.value, 1)), Y = t.getUTCFullYear(), M = t.getUTCMonth();
  const net = harian(props.data.sesi.slice(0, props.akhir + 1), kalBroker.value), ada = new Set(props.data.sesi.slice(0, props.akhir + 1).map(s => s.d)), hargaAda = new Set(props.data.harga.d);
  const petak = []; let besar = 0, total = 0, hariAktif = 0;
  for (let h = 1, n = new Date(Date.UTC(Y, M + 1, 0)).getUTCDate(); h <= n; h++) {
    const w = new Date(Date.UTC(Y, M, h)).getUTCDay(); if (w === 0 || w === 6) continue;
    if (!petak.length) for (let i = 1; i < w; i++) petak.push(null);
    const d = `${Y}-${String(M + 1).padStart(2, '0')}-${String(h).padStart(2, '0')}`, v = net.get(d)?.[satuan.value] ?? null;
    if (v != null) { besar = Math.max(besar, Math.abs(v)); total += v; hariAktif++; }
    petak.push({ h, d, v, ket: v != null ? null : ada.has(d) ? '0' : hargaAda.has(d) && d <= props.data.sesi[props.akhir].d ? 'kosong' : '' });
  }
  const awal = props.data.sesi[0].d.slice(0, 7), ini = `${Y}-${String(M + 1).padStart(2, '0')}`;
  return { judul: bulan(Y, M + 1), petak, besar, total, hariAktif, bisaMundur: ini > awal, bisaMaju: geserBulan.value < 0 };
});
const latar = p => (p?.v ? { background: `color-mix(in srgb, ${p.v > 0 ? 'var(--flw-naik)' : 'var(--flw-turun)'} ${Math.round(10 + 40 * Math.sqrt(Math.abs(p.v) / kalender.value.besar))}%, transparent)` } : null);
</script>

<template>
  <section id="flwAktivitas" class="card">
    <div class="chd">
      <div class="t">Aktivitas Broker</div>
      <FlowInfo nama="Aktivitas Broker">
        <p>Kumulatif menjumlahkan net beli tiap broker sejak awal periode. Garis naik berarti broker itu lebih banyak membeli, garis turun lebih banyak menjual. Awalnya tampil tiga net beli dan tiga net jual terbesar.</p>
        <p>Kalender menampilkan net beli satu broker per hari dalam sebulan.</p>
      </FlowInfo>
    </div>
    <div class="flw-alat">
      <FlowPilih v-model="tampil" label="Tampilan Aktivitas Broker" :pilihan="[['garis', 'Kumulatif'], ['kalender', 'Kalender']]" />
      <FlowPilih v-if="tampil === 'garis'" v-model="lama" label="Periode Aktivitas Broker" :pilihan="[[20, '1B'], [60, '3B'], [120, '6B'], [250, '1T']]" />
      <FlowPilih v-model="satuan" label="Satuan" :pilihan="[['nilai', 'Nilai'], ['lot', 'Lot']]" />
    </div>
    <template v-if="tampil === 'garis'">
      <p class="flw-sub">{{ rentang(potongan.sesi[0].d, potongan.sesi.at(-1).d) }}, {{ potongan.sesi.length }} sesi<template v-if="potongan.lompat">, dipotong karena basis harganya berubah</template></p>
      <FlowGrafik v-if="grafik.seri.length && potongan.sesi.length > 1" :tanggal="grafik.tgl" :panel="grafik.panel" :kosong="grafik.kosong" :baca="baca" label="Net beli kumulatif per broker" />
      <p v-else class="flw-kosong">{{ potongan.sesi.length > 1 ? 'Semua broker sedang dimatikan.' : 'Baru ada satu sesi, belum bisa digambar.' }}</p>
      <div class="flw-chip">
        <button v-for="k in deret" :key="k" type="button" :class="{ mati: mati.includes(k) }" :aria-pressed="!mati.includes(k)" :title="namaBroker(data.reg, k)" @click="tukar(k)"><i :style="{ background: warna(k) }"></i>{{ k }}</button>
        <select v-if="deret.length < MAKS && lain.length" aria-label="Tambah broker ke grafik" @change="pakai"><option value="">+ Broker</option><option v-for="k in lain" :key="k" :value="k">{{ k }} {{ namaBroker(data.reg, k) }}</option></select>
      </div>
    </template>
    <template v-else>
      <div class="flw-kal-alat">
        <select :value="kalBroker" aria-label="Pilih broker" @change="emit('update:broker', $event.target.value)"><option v-for="k in semuaKode" :key="k" :value="k">{{ k }} {{ namaBroker(data.reg, k) }}</option></select>
        <span class="flw-geser"><button type="button" aria-label="Bulan sebelumnya" :disabled="!kalender.bisaMundur" @click="geserBulan--">&lsaquo;</button><b>{{ kalender.judul }}</b><button type="button" aria-label="Bulan berikutnya" :disabled="!kalender.bisaMaju" @click="geserBulan++">&rsaquo;</button></span>
      </div>
      <div class="flw-kal">
        <span v-for="h in ['Sen', 'Sel', 'Rab', 'Kam', 'Jum']" :key="h" class="hari">{{ h }}</span>
        <div v-for="(p, i) in kalender.petak" :key="i" :class="{ isi: p }" :style="latar(p)"><template v-if="p"><small>{{ p.h }}</small><b v-if="p.v != null" :class="p.v > 0 ? 'naik' : p.v < 0 ? 'turun' : ''">{{ tanda(p.v) }}</b><em v-else>{{ p.ket }}</em></template></div>
      </div>
      <p class="flw-catat"><template v-if="kalender.hariAktif">Net {{ satuan === 'lot' ? 'lot' : 'nilai' }} sebulan {{ tanda(kalender.total) }} dari {{ kalender.hariAktif }} hari aktif.</template><template v-else>Tidak ada transaksi broker ini pada bulan ini.</template></p>
    </template>
  </section>
</template>
