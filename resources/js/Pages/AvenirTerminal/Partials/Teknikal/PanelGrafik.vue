<script setup>
/**
 * Panel grafik harga menu Technical: bilah atas, alat lukis di kiri (di HP satu baris yang bisa digeser), panel indikator, dan rentang di bawah.
 * Menggambarnya diurus `terminal/grafik/bagan.mjs`; data, gambar, dan indikator tersimpan diurus mesin Terminal lewat `window.avenirGrafik`.
 */
import { computed, onBeforeUnmount, onMounted, reactive, ref, shallowRef } from 'vue';
import { buatBagan, JENIS, teksHarga, teksTanggal } from '@/terminal/grafik/bagan.mjs';
import Keterangan from '../Keterangan.vue';
import PilihMenu from '../PilihMenu.vue';
import AlatLukis from './AlatLukis.vue';
import GambarTerpilih from './GambarTerpilih.vue';
import Ikon from './Ikon.vue';
import { pakaiLukis, pakaiPenuh } from './pakaiLukis';
import './grafik.css';

const RENTANG = ['1W', '1M', '3M', '6M', 'YTD', '1Y', '3Y', '5Y', 'ALL'], INTERVAL = [['D', 'Harian'], ['W', 'Mingguan'], ['M', 'Bulanan']];
const KUNCI = 'avGrafik.v1';

function baca() { try { return JSON.parse(localStorage.getItem(KUNCI)) || {}; } catch { return {}; } }
const simpanan = baca(), hp = ref(window.innerWidth <= 768);
const atur = reactive({ jenis: JENIS.some(j => j[0] === simpanan.jenis) ? simpanan.jenis : 'candle', log: !!simpanan.log, persen: !!simpanan.persen, magnet: !!simpanan.magnet, tetap: !!simpanan.tetap, bilah: simpanan.bilah !== false, lipat: simpanan.lipat === true, lipatHp: simpanan.lipatHp !== false, panel: simpanan.panel ?? {} });
const simpan = () => { try { localStorage.setItem(KUNCI, JSON.stringify(atur)); } catch { /* penyimpanan ditutup peramban */ } };

const kartu = ref(null), kanvas = ref(null);
const keadaan = reactive({ sym: '', tf: 'D', range: '1Y' }), pesan = ref('Memuat grafik'), info = shallowRef(null), inds = shallowRef([]), tata = shallowRef([]), kanan = ref(60);
const otomatis = ref(true), lukis = ref(false), sorot = ref(null);
let bagan = null;
const G = () => window.avenirGrafik;
const { l, kabar: kabarLukis } = pakaiLukis({ bagan: () => bagan, atur, simpan, lebar: () => kanvas.value.clientWidth - kanan.value });
const { penuh, layarPenuh } = pakaiPenuh({ sesudah: () => bagan?.aturSentuh(), bolehKeluar: () => { const menu = l.buka || l.hapus; l.tutupMenu(); return !menu && !document.querySelector('.avind-overlay.is-open,.avind-gear-pop.is-open'); } });

/** Di HP daftar indikator terlipat dari awal supaya candle tidak tertutup tulisan; pilihan pemakai diingat, terpisah dari desktop. */
const lipat = computed({ get: () => (hp.value ? atur.lipatHp : atur.lipat), set: v => { atur[hp.value ? 'lipatHp' : 'lipat'] = v; simpan(); } });
const bilahTampil = computed(() => (hp.value ? lukis.value : atur.bilah));
const nilai = computed(() => new Map((info.value?.inds ?? []).map(x => [x.id, x.nilai])));
const diHarga = computed(() => inds.value.filter(x => x.pane === 'price' || x.type === 'vol' || !x.on));
const diBawah = computed(() => tata.value.filter(t => t.id).map(t => ({ ...t, ind: inds.value.find(x => x.id === t.id) })).filter(t => t.ind));
const beda = computed(() => { const i = info.value; if (i?.beda == null) return ''; const t = v => (v > 0 ? '+' : v < 0 ? '−' : '') + teksHarga(Math.abs(v)); return `${t(i.beda)} (${i.chg > 0 ? '+' : i.chg < 0 ? '−' : ''}${Math.abs(i.chg).toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}%)`; });
const pilihanJenis = JENIS.map(([k, t]) => [k, t]);

function bacaInd(daftar) {
  inds.value = daftar.map(x => { const d = window.IND_DEFS[x.type]; return { id: x.id, type: x.type, on: x.on, color: x.color, pane: d.pane, atur: d.p.length > 0 || ['obv', 'ad'].includes(x.type), nama: [d.abbr || d.name, ...d.p.filter(p => !p.pilihan).map(p => x.params[p.k]), ...d.p.filter(p => p.pilihan && x.params[p.k] !== 0).map(p => p.pilihan.find(q => q[0] === x.params[p.k])?.[1])].join(' ') }; });
}

/* ---------- alat lukis ---------- */
function tukarBilah() { G()?.cobaLagi(); l.buka = null; if (hp.value) { lukis.value = !lukis.value; if (!lukis.value) l.lepasAlat(); } else { atur.bilah = !atur.bilah; simpan(); } }
function tukar(k) { atur[k] = !atur[k]; simpan(); if (k === 'log') bagan?.setLog(atur.log); else bagan?.setPersen(atur.persen); }
function gantiJenis(k) { atur.jenis = k; simpan(); bagan?.setType(k); }
const aturInd = (x, e) => window.AvInd?.openGear(bagan.inds().find(i => i.id === x.id), e.currentTarget.getBoundingClientRect());

const diLuar = e => { if (!e.target.closest?.('.gt-kel,.gt-lepas')) l.tutupMenu(); if (sorot.value && !e.target.closest?.('.gt-ind')) sorot.value = null; };
const ukur = () => { hp.value = window.innerWidth <= 768; };

function kabar({ detail: d }) {
  if (d.jenis === 'tutup') { l.alat = null; l.buka = null; lukis.value = false; return layarPenuh(false); }
  if (d.sym) Object.assign(keadaan, { sym: d.sym, tf: d.tf, range: d.range });
  pesan.value = d.jenis === 'pesan' ? d.teks : ''; if (d.jenis === 'pesan') { info.value = null; l.pilih = null; }
}

onMounted(() => {
  window.avenirBagan = (cv, o) => {
    bagan = buatBagan(cv, {
      ...o, ...kabarLukis, penuh: () => penuh.value,
      onInds: d => { bacaInd(d); o.onInds?.(d); },
      onInfo: i => { info.value = i; }, onTata: (t, k) => { tata.value = t; kanan.value = k; }, onTinggi: t => { atur.panel = t; simpan(); },
      onSkala: a => { otomatis.value = a; }, onAwal: () => G()?.awal(),
    });
    Object.assign(bagan.state, { type: atur.jenis, logY: atur.log, persen: atur.persen, magnet: atur.magnet, tetap: atur.tetap, tinggi: { ...atur.panel.tinggi }, lipat: { ...atur.panel.lipat } });
    return bagan;
  };
  window.addEventListener('terminal-grafik', kabar); window.addEventListener('resize', ukur); document.addEventListener('pointerdown', diLuar, true);
  G()?.muat(hp.value ? '3M' : '1Y');
});
onBeforeUnmount(() => {
  window.removeEventListener('terminal-grafik', kabar); window.removeEventListener('resize', ukur); document.removeEventListener('pointerdown', diLuar, true);
  G()?.lepas(); bagan = null; delete window.avenirBagan;
});
</script>

<template>
  <div ref="kartu" class="card gt" :class="{ penuh, 'pakai-alat': l.alat }">
    <div class="gt-atas">
      <strong class="gt-kode">{{ keadaan.sym || '–' }}</strong>
      <div class="gt-seg" role="group" aria-label="Interval"><button v-for="[k, t] in INTERVAL" :key="k" type="button" :class="{ on: keadaan.tf === k }" :aria-pressed="keadaan.tf === k" :title="t" @click="G()?.interval(k)">{{ k }}</button></div>
      <PilihMenu class="gt-jenis" nama="Jenis grafik" :model-value="atur.jenis" :pilihan="pilihanJenis" @update:model-value="gantiJenis" />
      <button id="avIndBtn" type="button" class="gt-t" aria-haspopup="dialog" title="Indikator"><Ikon n="indikator" /><span>Indikator</span></button>
      <span v-if="!hp" class="gt-sela"></span>
      <button v-if="!hp" type="button" class="gt-t" :disabled="!l.mundur" title="Urungkan" aria-label="Urungkan" @click="bagan.undo()"><Ikon n="undo" /></button>
      <button v-if="!hp" type="button" class="gt-t" :disabled="!l.maju" title="Ulangi" aria-label="Ulangi" @click="bagan.redo()"><Ikon n="redo" /></button>
      <span class="gt-regang"></span>
      <button id="chDrawBtn" type="button" class="gt-t gt-pensil" title="Alat gambar (tersimpan otomatis)" aria-label="Alat gambar" :aria-pressed="bilahTampil" @click="tukarBilah"><Ikon n="brush" /></button>
      <button v-if="!hp" id="btnFullTv" type="button" class="gt-t" title="Buka grafik di widget TradingView" aria-label="Buka grafik di widget TradingView"><Ikon n="luar" /><span>TradingView</span></button>
      <button type="button" class="gt-t" :title="penuh ? 'Keluar layar penuh' : 'Layar penuh'" :aria-label="penuh ? 'Keluar layar penuh' : 'Layar penuh'" @click="layarPenuh()"><Ikon :n="penuh ? 'kecil' : 'penuh'" /></button>
      <Keterangan nama="Grafik">
        <p>Geser untuk mundur, cubit atau putar roda tetikus untuk memperbesar. Di layar sentuh, tahan sebentar untuk melihat harga satu hari.</p>
        <p>Tarik sumbu harga atau sumbu tanggal untuk mengubah skalanya, dan garis antarpanel untuk mengubah tingginya. Tarik sampai habis atau tekan panah di judul panelnya untuk melipat. Ketuk dua kali untuk kembali.</p>
        <p>Datanya harga harian. Mingguan dan bulanan disusun dari harga harian, jadi tidak ada interval di bawah satu hari. Candle tanpa badan berarti harga pembukaannya tidak ada di data. Garis datar berarti harga buka, tertinggi, dan terendah hari itu tidak ada di data, jadi yang tampil hanya penutupannya.</p>
        <p>Harga di sini belum disesuaikan dengan stock split, jadi harga bisa tampak melompat di tanggal split.</p>
        <p>Tanda Pola dan garis ZigZag dihitung ulang tiap ada harga baru, jadi bisa muncul terlambat, bergeser, atau hilang. Jangan dibaca sebagai sinyal yang sudah pasti.</p>
        <p>Gambar dan indikator tersimpan di akunmu untuk tiap emiten. Jenis grafik, skala, dan tinggi panel tersimpan di perangkat ini.</p>
      </Keterangan>
    </div>

    <div class="gt-badan">
      <AlatLukis v-show="bilahTampil" :l="l" :hp="hp" :dengan-indikator="true" />

      <div id="gtWadah" class="gt-wadah">
        <canvas id="gtKanvas" ref="kanvas" role="img" :aria-label="`Grafik harga ${keadaan.sym}`" :style="{ visibility: pesan ? 'hidden' : null }"></canvas>
        <p v-if="pesan" class="gt-pesan">{{ pesan }}</p>
        <div v-else class="gt-leg" :style="{ maxWidth: `calc(100% - ${kanan + 8}px)` }">
          <div v-if="info" class="gt-ohlc"><b>{{ keadaan.sym }}</b><i>{{ INTERVAL.find(x => x[0] === keadaan.tf)?.[1] }}</i><i class="tgl">{{ teksTanggal(info.date) }}</i>
            <span :class="info.naik ? 'naik' : 'turun'"><u>O</u>{{ teksHarga(info.open) }}<u>H</u>{{ teksHarga(info.high) }}<u>L</u>{{ teksHarga(info.low) }}<u>C</u>{{ teksHarga(info.close) }}</span><em v-if="beda" :class="info.beda < 0 ? 'turun' : 'naik'">{{ beda }}</em></div>
          <template v-if="!lipat || diHarga.length < 2">
            <div v-for="x in diHarga" :key="x.id" class="gt-ind" :class="{ mati: !x.on, sorot: sorot === x.id }" @click="sorot = sorot === x.id ? null : x.id">
              <span class="gt-nm">{{ x.nama }}</span><span v-if="x.on" class="gt-nl"><b v-for="([v, w], k) in (nilai.get(x.id) || []).slice(0, hp ? 3 : 5)" :key="k" :style="w ? { color: w } : null">{{ v }}</b></span>
              <span class="gt-tb"><button type="button" :aria-label="x.on ? `Sembunyikan ${x.nama}` : `Tampilkan ${x.nama}`" @click.stop="bagan.toggleInd(x.id)"><Ikon :n="x.on ? 'mata' : 'tutupMata'" /></button><button v-if="x.atur" type="button" :aria-label="`Atur ${x.nama}`" @click.stop="aturInd(x, $event)"><Ikon n="atur" /></button><button type="button" :aria-label="`Hapus ${x.nama}`" @click.stop="bagan.removeInd(x.id)"><Ikon n="silang" /></button></span>
            </div>
          </template>
          <button v-if="diHarga.length > 1" type="button" class="gt-lipat" :class="{ tutup: lipat }" :aria-expanded="!lipat" :aria-label="lipat ? `Tampilkan ${diHarga.length} indikator` : 'Ringkas daftar indikator'" @click="lipat = !lipat"><Ikon n="lipat" /><span v-if="lipat">{{ diHarga.length }} indikator</span></button>
        </div>
        <div v-for="t in pesan ? [] : diBawah" :key="t.id" class="gt-leg sub" :class="{ lipat: t.lipat }" :style="{ top: `${t.top + 2}px`, maxWidth: `calc(100% - ${kanan + 8}px)` }">
          <div class="gt-ind" :class="{ sorot: sorot === t.id }" @click="sorot = sorot === t.id ? null : t.id">
            <span class="gt-nm">{{ t.ind.nama }}</span><span class="gt-nl"><b v-for="([v, w], k) in nilai.get(t.id) || []" :key="k" :style="w ? { color: w } : null">{{ v }}</b></span>
            <button type="button" class="gt-buka" :aria-expanded="!t.lipat" :aria-label="t.lipat ? `Buka panel ${t.ind.nama}` : `Lipat panel ${t.ind.nama}`" @click.stop="bagan.lipat(t.id)"><Ikon n="lipat" /></button>
            <span class="gt-tb"><button type="button" :aria-label="`Sembunyikan ${t.ind.nama}`" @click.stop="bagan.toggleInd(t.id)"><Ikon n="mata" /></button><button v-if="t.ind.atur" type="button" :aria-label="`Atur ${t.ind.nama}`" @click.stop="aturInd(t.ind, $event)"><Ikon n="atur" /></button><button type="button" :aria-label="`Hapus ${t.ind.nama}`" @click.stop="bagan.removeInd(t.id)"><Ikon n="silang" /></button></span>
          </div>
        </div>
        <GambarTerpilih v-if="!pesan" :l="l" />
      </div>
    </div>

    <div class="gt-bawah">
      <div class="gt-rentang" role="group" aria-label="Rentang"><button v-for="r in RENTANG" :key="r" type="button" :class="{ on: keadaan.range === r }" :aria-pressed="keadaan.range === r" @click="G()?.rentang(r)">{{ r }}</button></div>
      <div v-if="hp" class="gt-skala gt-kiri"><button type="button" class="gt-t" :disabled="!l.mundur" title="Urungkan" aria-label="Urungkan" @click="bagan.undo()"><Ikon n="undo" /></button><button type="button" class="gt-t" :disabled="!l.maju" title="Ulangi" aria-label="Ulangi" @click="bagan.redo()"><Ikon n="redo" /></button><button id="btnFullTv" type="button" class="gt-t" title="Buka grafik di widget TradingView" aria-label="Buka grafik di widget TradingView"><Ikon n="luar" /><span>TradingView</span></button></div>
      <div class="gt-skala" role="group" aria-label="Skala harga"><button type="button" :class="{ on: atur.persen }" :aria-pressed="atur.persen" title="Skala persen dari bar pertama di layar" @click="tukar('persen')">%</button><button type="button" :class="{ on: atur.log }" :aria-pressed="atur.log" title="Skala logaritma" @click="tukar('log')">log</button><button type="button" :class="{ on: otomatis }" :aria-pressed="otomatis" title="Skala harga otomatis" @click="bagan?.setAuto()">auto</button></div>
    </div>
  </div>
</template>
