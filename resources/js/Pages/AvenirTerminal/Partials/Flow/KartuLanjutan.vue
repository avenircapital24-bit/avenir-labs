<script setup>
/** Enam analisis tambahan. Dua pertama terbuka di awal, sisanya dibuka dengan satu ketukan dan baru dihitung saat itu. */
import { computed, reactive } from 'vue';
import FlowGrafik from './FlowGrafik.vue';
import FlowRentang from './FlowRentang.vue';
import FlowTersaring from './FlowTersaring.vue';
import { golongan, irisan, jumlahkan, mikro, netAsing, ringkasan, rotasi, saring } from '@/terminal/flow/hitung.mjs';
import { harga, persen, poin, ringkas, tanda, tanggal } from '@/terminal/flow/format.mjs';
import { pakaiSetelan } from './setelan';
import { HIJAU, MERAH, TOSKA, UNGU, namaBroker, warnaBroker } from './warna';

const props = defineProps({ data: { type: Object, required: true }, akhir: { type: Number, required: true } });
const BAGIAN = [
  ['asal', 'Asing vs Domestik', 'net kumulatif'], ['golongan', 'Net per Golongan Broker', 'institusi, ritel, campuran'], ['netharga', 'Net Flow vs Harga', 'net harian broker asing'],
  ['rotasi', 'Rotasi Broker', 'yang berbalik arah'], ['mikro', 'Mikrostruktur Aliran', 'konsentrasi dan momentum'], ['analisis', 'Analisis', 'pengumpul dan pelepas utama'],
];
const { rentang, flow, buka } = pakaiSetelan();
/** Golongan dan Analisis memakai rentang Broker Summary, yang lain punya rentang sendiri. */
const kunci = b => (b === 'golongan' || b === 'analisis' ? 'ringkas' : b);
const sesi = b => saring(props.data, irisan(props.data.sesi, props.akhir, rentang[kunci(b)]), flow.pasar, flow.investor);
const arah = v => (v > 0 ? 'naik' : v < 0 ? 'turun' : '');
const periode = b => `${irisan(props.data.sesi, props.akhir, rentang[kunci(b)]).length} sesi${kunci(b) === 'ringkas' ? ', sama dengan Broker Summary' : ''}`;
const jalan = a => { let n = 0; return a.map(v => (n += v)); };

/** Garis yang disembunyikan lewat legenda, satu per grafik: menekan yang tersisa menukar keduanya. */
const mati = reactive({ asal: null, netharga: null });
const tampil = (b, nama) => mati[b] !== nama, ketuk = (b, nama) => { mati[b] = tampil(b, nama) ? nama : null; };
const LEGENDA = { asal: [['asing', 'Broker asing', [MERAH]], ['domestik', 'Broker domestik', [UNGU]]], netharga: [['net', 'Net beli dan net jual broker asing', [HIJAU, MERAH]], ['harga', 'Harga (sumbu kanan)', [TOSKA]]] };

const asal = computed(() => {
  if (!buka.asal) return null;
  const s = sesi('asal'), asing = jalan(netAsing(s, props.data.reg)), lain = jalan(netAsing(s, props.data.reg, false));
  return { tgl: s.map(x => x.d), asing, lain, panel: [{ tinggi: 210, nol: true, tulis: v => ringkas(v), seri: [{ nama: 'asing', jenis: 'garis', data: asing, warna: MERAH, tebal: 1.8 }, { nama: 'domestik', jenis: 'garis', data: lain, warna: UNGU, tebal: 1.8 }].filter(x => tampil('asal', x.nama)) }] };
});
const bacaAsal = i => ({ judul: tanggal(asal.value.tgl[i]), baris: [tampil('asal', 'asing') && { nama: 'Asing', nilai: tanda(asal.value.asing[i]), warna: MERAH }, tampil('asal', 'domestik') && { nama: 'Domestik', nilai: tanda(asal.value.lain[i]), warna: UNGU }].filter(Boolean) });

const perGolongan = computed(() => {
  if (!buka.golongan) return null;
  const isi = Object.entries(golongan(jumlahkan(sesi('golongan')), props.data.reg)).filter(([n, v]) => n !== 'tanpa golongan' || v !== 0);
  return { isi, besar: Math.max(1, ...isi.map(x => Math.abs(x[1]))) };
});
const netHarga = computed(() => {
  if (!buka.netharga) return null;
  const s = sesi('netharga'), net = netAsing(s, props.data.reg), h = new Map(props.data.harga.d.map((d, i) => [d, props.data.harga.c[i]])), tutup = s.map(x => h.get(x.d) ?? null);
  return { tgl: s.map(x => x.d), net, tutup, panel: [{ tinggi: 210, nol: true, tulis: v => (tampil('netharga', 'net') ? ringkas(v) : ''), tulisKanan: harga, seri: [{ nama: 'net', jenis: 'batang', data: net, warna: HIJAU, warnaMinus: MERAH }, { nama: 'harga', jenis: 'garis', kanan: true, data: tutup, warna: TOSKA, tebal: 1.6 }].filter(x => tampil('netharga', x.nama)) }] };
});
const bacaNet = i => ({ judul: tanggal(netHarga.value.tgl[i]), baris: [tampil('netharga', 'net') && { nama: 'Net broker asing', nilai: tanda(netHarga.value.net[i]), warna: netHarga.value.net[i] >= 0 ? HIJAU : MERAH }, tampil('netharga', 'harga') && { nama: 'Harga', nilai: harga(netHarga.value.tutup[i]), warna: TOSKA }].filter(Boolean) });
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
const ringkasnya = computed(() => { if (!buka.analisis) return null; const r = ringkasan(jumlahkan(sesi('analisis'))), jml = a => a.reduce((s, x) => s + x.nilai, 0); return { ...r, netBeli: jml(r.beli), netJual: jml(r.jual) }; });
</script>

<template>
  <section class="card flw-lebar flw-lanjut">
    <div class="chd"><div class="t">Analisis lanjutan</div></div>
    <FlowTersaring :saringan="flow" dari="Broker Flow" />
    <div v-for="[b, judul, ket] in BAGIAN" :key="b" class="bagian" :class="{ buka: buka[b] }">
      <button type="button" class="kepala" :aria-expanded="!!buka[b]" @click="buka[b] = !buka[b]"><b>{{ judul }}</b><span>{{ ket }}</span><i aria-hidden="true">{{ buka[b] ? '−' : '+' }}</i></button>
      <div v-if="buka[b]" class="isi">
        <div class="flw-alat"><FlowRentang v-model="rentang[kunci(b)]" :nama="judul" :sesi="data.sesi" :akhir="akhir" /><p class="flw-sub">{{ periode(b) }}</p></div>
        <template v-if="b === 'asal'">
          <FlowGrafik v-if="asal.tgl.length > 1" :tanggal="asal.tgl" :panel="asal.panel" :baca="bacaAsal" label="Net kumulatif broker asing dan domestik" /><p v-else class="flw-kosong">Pilih rentang lebih dari satu sesi.</p>
        </template>
        <div v-else-if="b === 'golongan'" class="flw-golongan">
          <div v-for="[n, v] in perGolongan.isi" :key="n" class="baris"><b>{{ n[0].toUpperCase() + n.slice(1) }}</b><span><i :class="arah(v)" :style="{ width: Math.abs(v) / perGolongan.besar * 50 + '%', [v < 0 ? 'right' : 'left']: '50%' }"></i></span><em :class="arah(v)">{{ tanda(v) }}</em></div>
          <p class="flw-catat">Golongan dilihat dari nasabah utama broker, bukan data per investor. Kode yang belum terdaftar masuk Campuran.</p>
        </div>
        <template v-else-if="b === 'netharga'">
          <FlowGrafik :tanggal="netHarga.tgl" :panel="netHarga.panel" :baca="bacaNet" label="Net harian broker asing dan harga penutupan" />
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
        <div v-if="LEGENDA[b]" class="flw-legenda"><button v-for="[n, teks, warna] in LEGENDA[b]" :key="n" type="button" :aria-pressed="tampil(b, n)" @click="ketuk(b, n)"><i v-for="w in warna" :key="w" :style="{ background: w }"></i>{{ teks }}</button></div>
      </div>
    </div>
  </section>
</template>
