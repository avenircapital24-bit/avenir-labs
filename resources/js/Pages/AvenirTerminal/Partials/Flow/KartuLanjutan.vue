<script setup>
/** Enam analisis tambahan. Semuanya terbuka di awal; yang ditutup tidak ikut dihitung. */
import { computed, reactive } from 'vue';
import FlowGrafik from './FlowGrafik.vue';
import FlowRentang from './FlowRentang.vue';
import { golongan, irisan, jumlahkan, mikro, netAsing, ringkasan, rotasi } from '@/terminal/flow/hitung.mjs';
import { harga, persen, poin, rentang, ringkas, tanda, tanggal } from '@/terminal/flow/format.mjs';
import { HIJAU, MERAH, TOSKA, UNGU, namaBroker, warnaBroker } from './warna';

const props = defineProps({ data: { type: Object, required: true }, akhir: { type: Number, required: true } });
const BAGIAN = [
  ['asal', 'Asing vs Domestik', 'net kumulatif menurut asal broker'], ['golongan', 'Net per Golongan Broker', 'institusi, ritel, campuran'], ['netharga', 'Net Flow vs Harga', 'net harian broker asing dan harga'],
  ['rotasi', 'Rotasi Broker', 'broker yang berbalik arah'], ['mikro', 'Mikrostruktur Aliran', 'konsentrasi, momentum, lead-lag'], ['analisis', 'Analisis', 'ringkasan pengumpul dan pelepas utama'],
];
const buka = reactive(Object.fromEntries(BAGIAN.map(([b]) => [b, true]))), lama = reactive({ asal: 'semua', golongan: 1, netharga: 'semua', rotasi: 'semua', mikro: 'semua', analisis: 1 });
const sesi = b => irisan(props.data.sesi, props.akhir, lama[b]);
const arah = v => (v > 0 ? 'naik' : v < 0 ? 'turun' : '');
const periode = b => { const s = sesi(b); return `${rentang(s[0].d, s.at(-1).d)}, ${s.length} sesi`; };

const asal = computed(() => {
  if (!buka.asal) return null;
  const s = sesi('asal'), net = netAsing(s, props.data.reg); let a = 0; const asing = net.map(v => (a += v)), lain = asing.map(v => -v);
  return { tgl: s.map(x => x.d), asing, lain, panel: [{ tinggi: 210, nol: true, tulis: v => ringkas(v), seri: [{ jenis: 'garis', data: asing, warna: MERAH, tebal: 1.8 }, { jenis: 'garis', data: lain, warna: UNGU, tebal: 1.8 }] }] };
});
const bacaAsal = i => ({ judul: tanggal(asal.value.tgl[i]), baris: [{ nama: 'Asing', nilai: tanda(asal.value.asing[i]), warna: MERAH }, { nama: 'Domestik', nilai: tanda(asal.value.lain[i]), warna: UNGU }] });

const perGolongan = computed(() => {
  if (!buka.golongan) return null;
  const isi = Object.entries(golongan(jumlahkan(sesi('golongan')), props.data.reg)).filter(([n, v]) => n !== 'tanpa golongan' || v !== 0);
  return { isi, besar: Math.max(1, ...isi.map(x => Math.abs(x[1]))) };
});
const netHarga = computed(() => {
  if (!buka.netharga) return null;
  const s = sesi('netharga'), net = netAsing(s, props.data.reg), h = new Map(props.data.harga.d.map((d, i) => [d, props.data.harga.c[i]])), tutup = s.map(x => h.get(x.d) ?? null);
  return { tgl: s.map(x => x.d), net, tutup, panel: [{ tinggi: 210, nol: true, tulis: v => ringkas(v), tulisKanan: harga, seri: [{ jenis: 'batang', data: net, warna: HIJAU, warnaMinus: MERAH }, { jenis: 'garis', kanan: true, data: tutup, warna: TOSKA, tebal: 1.6 }] }] };
});
const bacaNet = i => ({ judul: tanggal(netHarga.value.tgl[i]), baris: [{ nama: 'Net broker asing', nilai: tanda(netHarga.value.net[i]), warna: netHarga.value.net[i] >= 0 ? HIJAU : MERAH }, { nama: 'Harga', nilai: harga(netHarga.value.tutup[i]), warna: TOSKA }] });
const balik = computed(() => (buka.rotasi ? rotasi(sesi('rotasi')) : []));

const metrik = computed(() => {
  if (!buka.mikro) return [];
  const s = sesi('mikro'), m = mikro(s, jumlahkan(sesi('golongan')), props.data.reg, props.data.harga), dahulu = m.besok != null && Math.abs(m.besok) > 0.3;
  return [
    ['HHI konsentrasi net', Math.round(m.hhi).toLocaleString('id-ID'), m.hhi > 2500 ? 'sangat terkonsentrasi' : m.hhi > 1500 ? 'terkonsentrasi sedang' : 'tersebar', m.hhi > 2500 ? 'turun' : m.hhi > 1500 ? 'jaga' : 'naik'],
    ['Hari akumulasi dan distribusi', `${m.beli} : ${m.jual}`, `dari ${s.length} sesi`, m.beli >= m.jual ? 'naik' : 'turun'],
    ['Net aliran 3 sesi', tanda(m.tiga), 'momentum jangka pendek', arah(m.tiga)], ['Net aliran 10 sesi', tanda(m.sepuluh), 'momentum jangka menengah', arah(m.sepuluh)],
    ['Arah momentum', m.searah ? 'Selaras' : 'Berbalik', m.searah ? 'tren aliran konsisten' : 'aliran jangka pendek melawan tren', m.searah ? 'naik' : 'jaga'],
    ['Korelasi dengan return hari itu', poin(m.kini, 2), 'searah kalau positif', 'jaga'], ['Korelasi dengan return besoknya', poin(m.besok, 2), dahulu ? 'aliran mendahului harga' : 'tidak ada efek pendahulu yang jelas', dahulu ? 'naik' : ''],
  ];
});
const ringkasnya = computed(() => { if (!buka.analisis) return null; const r = ringkasan(jumlahkan(sesi('analisis')), true), jml = a => a.reduce((s, x) => s + x.nilai, 0); return { ...r, netBeli: jml(r.beli), netJual: jml(r.jual) }; });
</script>

<template>
  <section class="card flw-lebar flw-lanjut">
    <div class="chd"><div class="t">Analisis lanjutan</div></div>
    <div v-for="[b, judul, ket] in BAGIAN" :key="b" class="bagian" :class="{ buka: buka[b] }">
      <button type="button" class="kepala" :aria-expanded="!!buka[b]" @click="buka[b] = !buka[b]"><b>{{ judul }}</b><span>{{ ket }}</span><i aria-hidden="true">{{ buka[b] ? '−' : '+' }}</i></button>
      <div v-if="buka[b]" class="isi">
        <div class="flw-alat"><FlowRentang v-model="lama[b]" :nama="judul" :sesi="data.sesi" :akhir="akhir" /><p class="flw-sub">{{ periode(b) }}</p></div>
        <template v-if="b === 'asal'">
          <FlowGrafik v-if="asal.tgl.length > 1" :tanggal="asal.tgl" :panel="asal.panel" :baca="bacaAsal" label="Net kumulatif broker asing dan domestik" /><p v-else class="flw-kosong">Pilih rentang lebih dari satu sesi.</p>
          <div class="flw-legenda"><span><i :style="{ background: MERAH }"></i>Broker asing</span><span><i :style="{ background: UNGU }"></i>Broker domestik</span></div>
        </template>
        <div v-else-if="b === 'golongan'" class="flw-golongan">
          <div v-for="[n, v] in perGolongan.isi" :key="n" class="baris"><b>{{ n[0].toUpperCase() + n.slice(1) }}</b><span><i :class="arah(v)" :style="{ width: Math.abs(v) / perGolongan.besar * 50 + '%', [v < 0 ? 'right' : 'left']: '50%' }"></i></span><em :class="arah(v)">{{ tanda(v) }}</em></div>
          <p class="flw-catat">Golongan dilihat dari nasabah utama broker, bukan data per investor. Jumlahnya selalu nol karena tiap pembelian punya penjual.</p>
        </div>
        <template v-else-if="b === 'netharga'">
          <FlowGrafik :tanggal="netHarga.tgl" :panel="netHarga.panel" :baca="bacaNet" label="Net harian broker asing dan harga penutupan" />
          <div class="flw-legenda"><span><i :style="{ background: HIJAU }"></i>Net beli broker asing</span><span><i :style="{ background: MERAH }"></i>Net jual broker asing</span><span><i :style="{ background: TOSKA }"></i>Harga (sumbu kanan)</span></div>
        </template>
        <template v-else-if="b === 'rotasi'">
          <table v-if="balik.length" class="flw-tabel rotasi"><thead><tr><th class="k">Broker</th><th>Paruh awal</th><th>Paruh akhir</th><th>Perubahan</th></tr></thead>
            <tbody><tr v-for="r in balik" :key="r.kode" :title="namaBroker(data.reg, r.kode)"><td class="k"><b :style="{ color: warnaBroker(data.reg, r.kode) }">{{ r.kode }}</b></td><td :class="arah(r.dari)">{{ tanda(r.dari) }}</td><td :class="arah(r.ke)">{{ tanda(r.ke) }}</td><td class="jaga">{{ r.ke > r.dari ? 'jual ke beli' : 'beli ke jual' }}</td></tr></tbody></table>
          <p v-else class="flw-kosong">Tidak ada broker yang berbalik arah pada rentang ini.</p>
        </template>
        <dl v-else-if="b === 'mikro'" class="flw-metrik"><div v-for="[n, v, k, w] in metrik" :key="n"><dt>{{ n }}<small>{{ k }}</small></dt><dd :class="w">{{ v }}</dd></div></dl>
        <div v-else class="flw-analisis">
          <p>Net beli <b>{{ ringkas(ringkasnya.netBeli) }}</b> dari {{ ringkasnya.beli.length }} broker, net jual <b>{{ ringkas(ringkasnya.netJual) }}</b> dari {{ ringkasnya.jual.length }} broker.</p>
          <p v-if="ringkasnya.beli.length">Pengumpul utama: <template v-for="(x, i) in ringkasnya.beli.slice(0, 3)" :key="x.kode">{{ i ? ', ' : '' }}<b>{{ x.kode }}</b> ({{ ringkas(x.nilai) }})</template>. Ketiganya memegang {{ persen(ringkasnya.tigaBeli, 0) }} dari seluruh net beli.</p>
          <p v-if="ringkasnya.jual.length">Pelepas utama: <template v-for="(x, i) in ringkasnya.jual.slice(0, 3)" :key="x.kode">{{ i ? ', ' : '' }}<b>{{ x.kode }}</b> ({{ ringkas(x.nilai) }})</template>.</p>
        </div>
      </div>
    </div>
  </section>
</template>
