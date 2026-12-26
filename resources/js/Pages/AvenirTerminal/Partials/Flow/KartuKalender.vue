<script setup>
import { computed, ref, watch } from 'vue';
import PilihMenu from '../PilihMenu.vue';
import FlowInfo from './FlowInfo.vue';
import FlowTersaring from './FlowTersaring.vue';
import { harian, jumlahkan, saring } from '@/terminal/flow/hitung.mjs';
import { bulan, harga, ringkas, tanda, tanggal } from '@/terminal/flow/format.mjs';
import { pakaiSetelan } from './setelan';
import { namaBroker } from './warna';

const props = defineProps({ data: { type: Object, required: true }, akhir: { type: Number, required: true }, broker: { type: String, default: null } });
const emit = defineEmits(['update:broker']);
const pilihan = ref(null);

const { flow } = pakaiSetelan(), sesi = computed(() => saring(props.data, props.data.sesi.slice(0, props.akhir + 1), flow.pasar, flow.investor));
/** Urut dari broker yang nilai transaksinya paling besar. */
const kode = computed(() => [...jumlahkan(sesi.value)].sort((a, b) => b[1][0] + b[1][1] - a[1][0] - a[1][1]).map(x => x[0]));
const kini = computed(() => (kode.value.includes(props.broker) ? props.broker : kode.value[0]));
const urutan = computed(() => kode.value.indexOf(kini.value));
const net = computed(() => harian(sesi.value, kini.value));
const bulanAda = computed(() => [...new Set([...net.value.keys()].map(d => d.slice(0, 7)))]);
const aktif = computed(() => (bulanAda.value.includes(pilihan.value) ? pilihan.value : bulanAda.value.at(-1)));
watch(kini, () => { pilihan.value = null; });
const pilih = k => emit('update:broker', k);

const kalender = computed(() => {
  if (!aktif.value) return null;
  const [Y, M] = aktif.value.split('-').map(Number), ada = new Set(sesi.value.map(s => s.d)), bursa = new Set(props.data.harga.d), petak = [];
  let nilai = 0, lot = 0, n = 0;
  for (let h = 1, z = new Date(Date.UTC(Y, M, 0)).getUTCDate(); h <= z; h++) {
    const w = new Date(Date.UTC(Y, M - 1, h)).getUTCDay(); if (w === 0 || w === 6) continue;
    if (!petak.length) for (let i = 1; i < w; i++) petak.push(null);
    const d = `${aktif.value}-${String(h).padStart(2, '0')}`, v = net.value.get(d);
    if (v) { nilai += v.nilai; lot += v.lot; n++; }
    petak.push({ h, d, v, ket: v || ada.has(d) || !bursa.has(d) || d > sesi.value.at(-1).d ? '' : 'kosong' });
  }
  return { judul: bulan(Y, M), petak, nilai, lot, n };
});
</script>

<template>
  <section id="flwKalender" class="card">
    <div class="chd">
      <div class="t">Broker Daily Activity</div>
      <FlowInfo nama="Broker Daily Activity">
        <p>Net harian satu broker. Hijau berarti hari itu lebih banyak membeli, merah lebih banyak menjual. Tiap kotak berisi nilai net, lot net, dan harga rata-rata transaksinya.</p>
        <p>Urutan brokernya dari yang nilai transaksinya paling besar. "Kosong" berarti hari bursa yang data brokernya belum ada. Saringan broker dan pasar di Broker Flow ikut berlaku di sini.</p>
      </FlowInfo>
    </div>
    <FlowTersaring :saringan="flow" dari="Broker Flow" />
    <div v-if="kini" class="flw-kal-alat">
      <button type="button" aria-label="Broker sebelumnya" :disabled="urutan <= 0" @click="pilih(kode[urutan - 1])">&lsaquo;</button>
      <PilihMenu :model-value="kini" :pilihan="kode.map(k => [k, `${k} ${namaBroker(data.reg, k)}`])" nama="Pilih broker" @update:model-value="pilih" />
      <button type="button" aria-label="Broker berikutnya" :disabled="urutan >= kode.length - 1" @click="pilih(kode[urutan + 1])">&rsaquo;</button>
      <PilihMenu :model-value="aktif" :pilihan="[...bulanAda].reverse().map(b => [b, bulan(...b.split('-').map(Number))])" nama="Pilih bulan" @update:model-value="pilihan = $event" />
    </div>
    <template v-if="kalender">
      <div class="flw-kal">
        <span v-for="h in ['Sen', 'Sel', 'Rab', 'Kam', 'Jum']" :key="h" class="hari">{{ h }}</span>
        <div v-for="(p, i) in kalender.petak" :key="i" :class="[{ isi: p }, p?.v && (p.v.nilai >= 0 ? 'beli' : 'jual')]" :title="p?.v ? `${tanggal(p.d)}: net ${tanda(p.v.nilai)}, ${tanda(p.v.lot)} lot, rata ${harga(p.v.rata)}` : null">
          <template v-if="p"><small>{{ p.h }}</small><template v-if="p.v"><b :class="p.v.nilai >= 0 ? 'naik' : 'turun'">{{ tanda(p.v.nilai) }}</b><em>{{ ringkas(Math.abs(p.v.lot)) }} lot</em><em>@{{ harga(p.v.rata) }}</em></template><em v-else>{{ p.ket }}</em></template>
        </div>
      </div>
      <p class="flw-catat">Net sebulan {{ tanda(kalender.nilai) }}, {{ tanda(kalender.lot) }} lot, {{ kalender.n }} hari aktif</p>
    </template>
    <p v-else class="flw-kosong">Tidak ada transaksi broker{{ flow.pasar === 'NG' ? ' di pasar nego' : '' }} sampai tanggal ini.</p>
  </section>
</template>
