<script setup>
import { computed, ref } from 'vue';
import FlowGrafik from './FlowGrafik.vue';
import FlowInfo from './FlowInfo.vue';
import FlowPilih from './FlowPilih.vue';
import { ACUAN, BELAKANG, bolong, hargaPada, lompatan, penyumbang, ubahHarga } from '@/terminal/flow/hitung.mjs';
import { harga, persenTanda, poin, rentang, tanggal } from '@/terminal/flow/format.mjs';
import { BIRU, HIJAU, MERAH, KUNING, namaBroker } from './warna';

const props = defineProps({ data: { type: Object, required: true }, akhir: { type: Number, required: true } });
const rentangGrafik = ref(63);

const sampai = computed(() => props.data.sesi[props.akhir].d);
const deret = computed(() => props.data.indeks.filter(r => r.d <= sampai.value));
const kini = computed(() => deret.value.at(-1));
const awal = computed(() => deret.value.at(-1 - BELAKANG)?.d ?? null);
const lewat = computed(() => (awal.value ? bolong(props.data.harga, props.data.sesi, awal.value, sampai.value).length : 0));
const gerakHarga = computed(() => (awal.value ? ubahHarga(props.data.harga, awal.value, sampai.value) : null));
const lompat = computed(() => (awal.value ? lompatan(props.data.harga, awal.value, sampai.value) : null));

const ARTI = {
  akumulasi: ['Akumulasi', 'naik', 'Transaksi beli yang besar lebih dominan dari biasanya, dan dorongannya masih bertambah.'],
  'akumulasi-lemah': ['Akumulasi melemah', 'jaga', 'Transaksi beli yang besar masih dominan, tapi dorongannya berkurang dalam lima sesi terakhir.'],
  distribusi: ['Distribusi', 'turun', 'Transaksi jual yang besar lebih dominan dari biasanya, dan tekanannya masih bertambah.'],
  'distribusi-reda': ['Distribusi mereda', 'jaga', 'Transaksi jual yang besar masih dominan, tapi tekanannya berkurang dalam lima sesi terakhir.'],
  netral: ['Netral', 'biasa', 'Transaksi besar di sisi beli dan jual tidak jauh dari kebiasaannya.'],
};
const arti = computed(() => ARTI[kini.value?.status] ?? ['Belum bisa dibaca', 'biasa', `Data broker baru ${deret.value.length} sesi. Arahnya baru bisa dibaca setelah lebih dari ${ACUAN} sesi.`]);

const kalimatHarga = computed(() => {
  if (gerakHarga.value == null) return '';
  const g = gerakHarga.value, r = rentang(awal.value, sampai.value);
  return Math.abs(g) < 0.0005 ? `Harga tidak berubah pada ${r}.` : `Harga ${g > 0 ? 'naik' : 'turun'} ${persenTanda(Math.abs(g)).replace('+', '')} pada ${r}.`;
});

const angka = computed(() => {
  const k = kini.value; if (!k) return [];
  const arah = v => (v == null ? '' : v > 0 ? 'naik' : v < 0 ? 'turun' : '');
  const beli = (1 + k.tekanan) / 2;
  return [
    { nama: 'Indeks dari acuan', nilai: k.selisih == null ? '-' : poin(k.selisih) + ' poin', kelas: arah(k.selisih), sub: k.acuan == null ? `indeks ${poin(k.nilai).replace('+', '')}` : `${poin(k.nilai).replace('+', '')} lawan ${poin(k.acuan).replace('+', '')}` },
    { nama: 'Dorongan 5 sesi', nilai: k.dorong == null ? '-' : poin(k.dorong) + ' poin', kelas: arah(k.dorong), sub: k.biasa == null ? '' : `di luar gerak biasa ${poin(k.biasa)}` },
    { nama: 'Tekanan sesi ini', nilai: `${Math.round(beli * 100)}% beli`, kelas: arah(k.tekanan), sub: `${100 - Math.round(beli * 100)}% jual, ${tanggal(k.d, false)}` },
    { nama: 'Harga 5 sesi', nilai: persenTanda(gerakHarga.value), kelas: arah(gerakHarga.value), sub: lompat.value ? `basis harga berubah ${tanggal(lompat.value, false)}` : `tutup ${harga(hargaPada(props.data.harga, sampai.value)?.c)}` },
  ];
});

const pendorong = computed(() => {
  const s = props.data.sesi.slice(Math.max(0, props.akhir - BELAKANG + 1), props.akhir + 1), r = penyumbang(s);
  const naik = r.filter(x => x.poin > 0).slice(0, 4), turun = r.filter(x => x.poin < 0).slice(0, 4);
  const besar = Math.max(1e-9, ...[...naik, ...turun].map(x => Math.abs(x.poin)));
  return { n: s.length, sisi: [['Mendorong naik', naik, 'naik'], ['Menekan turun', turun, 'turun']], besar };
});

const grafik = computed(() => {
  const h = props.data.harga, semua = h.d.map((d, i) => [d, h.c[i]]).filter(([d]) => d <= sampai.value).slice(-rentangGrafik.value);
  const m = new Map(deret.value.map(r => [r.d, r])), tgl = semua.map(x => x[0]), titik = tgl.map(d => m.get(d) ?? null);
  return { tgl, tutup: semua.map(x => x[1]), titik, kosong: tgl.filter((d, i) => !titik[i] && d > (props.data.sesi[0]?.d ?? '')),
    panel: [
      { nama: 'Harga penutupan', tinggi: 170, tulis: harga, seri: [{ jenis: 'garis', data: semua.map(x => x[1]), warna: BIRU, tebal: 1.8 }] },
      ...(titik.some(r => r?.selisih != null) ? [{ nama: 'Indeks dari acuan (poin)', tinggi: 100, nol: true, tulis: (v, st) => poin(v, st < 1 ? 1 : 0), seri: [{ jenis: 'batang', data: titik.map(r => r?.selisih ?? null), warna: HIJAU, warnaMinus: MERAH }] }] : []),
    ] };
});
const baca = i => {
  const g = grafik.value, r = g.titik[i];
  return { judul: tanggal(g.tgl[i]), baris: [
    { nama: 'Harga', nilai: harga(g.tutup[i]), warna: BIRU },
    ...(r ? [{ nama: 'Indeks dari acuan', nilai: r.selisih == null ? '-' : poin(r.selisih), warna: r.selisih == null ? null : r.selisih >= 0 ? HIJAU : MERAH }, { nama: 'Tekanan', nilai: `${Math.round((1 + r.tekanan) * 50)}% beli` }, ...(r.status ? [{ nama: 'Status', nilai: ARTI[r.status][0] }] : [])] : [{ nama: 'Data broker', nilai: 'kosong', warna: KUNING }]),
  ] };
};
</script>

<template>
  <section class="card flw-lebar">
    <div class="chd">
      <div class="t">Smart Money</div>
      <FlowInfo nama="Smart Money">
        <p>Tiap broker ditimbang menurut besar rata-rata transaksinya. Broker yang belanja dalam order besar lebih berpengaruh daripada yang belanja banyak order kecil. Selisih beli dan jual tertimbang itu menggerakkan indeks tiap sesi.</p>
        <p>Acuan adalah posisi indeks yang biasa, dihitung dari {{ ACUAN }} sesi sebelumnya dan laju geraknya dalam 60 sesi. Di atas acuan berarti beli besar lebih dominan dari biasanya, di bawah acuan berarti jual besar yang lebih dominan.</p>
        <p>Kartu ini menggambarkan yang sudah terjadi. Pada pengujian 67 emiten, statusnya tidak terbukti meramal arah harga berikutnya. Datanya per broker, bukan per investor.</p>
      </FlowInfo>
    </div>
    <div class="flw-sm">
      <div class="flw-sm-kiri">
        <div class="flw-status" :class="arti[1]"><strong>{{ arti[0] }}</strong><p>{{ arti[2] }} {{ kalimatHarga }}</p></div>
        <dl class="flw-angka">
          <div v-for="a in angka" :key="a.nama"><dt>{{ a.nama }}</dt><dd :class="a.kelas">{{ a.nilai }}</dd><small>{{ a.sub }}</small></div>
        </dl>
        <p v-if="lewat" class="flw-catat">Lima sesi terakhir melompati {{ lewat }} hari bursa yang data brokernya kosong.</p>
        <div class="flw-dorong">
          <h4>Broker paling berpengaruh, {{ pendorong.n }} sesi terakhir <span>poin indeks</span></h4>
          <div class="flw-dua">
            <div v-for="[judul, isi, kelas] in pendorong.sisi" :key="judul">
              <h5>{{ judul }}</h5>
              <div v-for="p in isi" :key="p.kode" class="baris" :title="namaBroker(data.reg, p.kode)">
                <b>{{ p.kode }}</b><span><i :class="kelas" :style="{ width: Math.max(2, Math.abs(p.poin) / pendorong.besar * 100) + '%' }"></i></span><em>{{ poin(p.poin, 2) }}</em>
              </div>
              <p v-if="!isi.length" class="flw-catat">tidak ada</p>
            </div>
          </div>
        </div>
      </div>
      <div class="flw-sm-kanan">
        <FlowPilih v-model="rentangGrafik" label="Rentang grafik Smart Money" :pilihan="[[21, '1B'], [63, '3B'], [126, '6B'], [250, '1T']]" />
        <FlowGrafik :tanggal="grafik.tgl" :panel="grafik.panel" :kosong="grafik.kosong" :baca="baca" :label="`Harga ${data.kode} dan jarak Smart Money Index dari acuannya`" />
      </div>
    </div>
  </section>
</template>
