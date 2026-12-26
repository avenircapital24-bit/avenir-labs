<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import FlowInfo from './FlowInfo.vue';
import FlowRentang from './FlowRentang.vue';
import FlowTersaring from './FlowTersaring.vue';
import { irisan, jumlahkan, ringkasan, saring } from '@/terminal/flow/hitung.mjs';
import { ringkas } from '@/terminal/flow/format.mjs';
import { ASAL, NAMA_ASAL, warnaBroker } from './warna';
import { pakaiSetelan } from './setelan';
import { sebaran } from './sebaran';

const props = defineProps({ data: { type: Object, required: true }, akhir: { type: Number, required: true } });
const atur = pakaiSetelan(), kotak = ref(null), lebar = ref(320);
let pengamat = null;
onMounted(() => { pengamat = new ResizeObserver(([e]) => { const w = Math.round(e.contentRect.width); if (w > 0) lebar.value = w; }); pengamat.observe(kotak.value); });
onBeforeUnmount(() => pengamat?.disconnect());

const potongan = computed(() => irisan(props.data.sesi, props.akhir, atur.rentang.sebar));
const sankey = computed(() => { const r = ringkasan(jumlahkan(saring(props.data, potongan.value, atur.summary.pasar, atur.summary.investor))); return sebaran(r.beli, r.jual, lebar.value); });
const asal = [...Object.keys(ASAL).map(a => [NAMA_ASAL[a], ASAL[a]]), ['belum terdaftar', '#7a808c']];
</script>

<template>
  <section class="card">
    <div class="chd">
      <div class="t">Broker Distribution</div>
      <FlowRentang v-model="atur.rentang.sebar" nama="Broker Distribution" :sesi="data.sesi" :akhir="akhir" />
      <FlowInfo nama="Broker Distribution">
        <p>Delapan net beli terbesar di kiri dan delapan net jual terbesar di kanan. Lebar pitanya sebanding dengan nilai bersihnya, warnanya menurut asal broker.</p>
        <p>Pasangan pembeli dan penjual adalah perkiraan. Bursa tidak membuka siapa bertransaksi dengan siapa. Saringan broker dan pasar di Broker Summary ikut berlaku di sini.</p>
      </FlowInfo>
    </div>
    <FlowTersaring :saringan="atur.summary" dari="Broker Summary" />
    <div ref="kotak">
      <template v-if="sankey">
        <div class="flw-sebar-kepala"><span class="naik">Net beli</span><span class="turun">Net jual</span></div>
        <div class="fl-skwrap" :style="{ height: sankey.tinggi + 'px' }">
          <svg class="fl-sankey" :viewBox="`0 0 ${lebar} ${sankey.tinggi}`" preserveAspectRatio="none" :style="{ height: sankey.tinggi + 'px' }" role="img" aria-label="Sebaran net beli dan net jual broker, delapan terbesar tiap sisi">
            <defs><linearGradient v-for="(p, i) in sankey.pita" :id="'flwp' + i" :key="i" x1="0" x2="1"><stop offset="0" :stop-color="warnaBroker(data.reg, p.dari)" stop-opacity=".55" /><stop offset="1" :stop-color="warnaBroker(data.reg, p.ke)" stop-opacity=".55" /></linearGradient></defs>
            <path v-for="(p, i) in sankey.pita" :key="'p' + i" :d="p.d" :fill="`url(#flwp${i})`" />
            <rect v-for="b in [...sankey.kiri, ...sankey.kanan]" :key="b.kode" :x="b.x" :y="b.y" :width="sankey.tebal" :height="b.t" rx="2" :fill="warnaBroker(data.reg, b.kode)" />
          </svg>
          <template v-for="[sisi, isi] in [['l', sankey.kiri], ['r', sankey.kanan]]" :key="sisi">
            <div v-for="b in isi.filter(x => x.t >= 11)" :key="b.kode" class="fl-sklab" :class="sisi" :style="{ top: b.y + b.t / 2 + 'px', color: warnaBroker(data.reg, b.kode) }"><b>{{ b.kode }}</b><span v-if="b.t >= 24">{{ ringkas(b.nilai) }}</span></div>
          </template>
        </div>
      </template>
      <p v-else class="flw-kosong">Tidak ada net beli atau net jual pada rentang ini.</p>
    </div>
    <div class="flw-legenda"><span v-for="[t, w] in asal" :key="t"><i :style="{ background: w }"></i>{{ t }}</span></div>
  </section>
</template>
