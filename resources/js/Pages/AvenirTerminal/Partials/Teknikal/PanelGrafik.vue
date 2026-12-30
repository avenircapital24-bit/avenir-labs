<script setup>
/**
 * Panel grafik harga menu Technical: bilah atas, alat lukis di kiri (di HP satu baris yang bisa digeser), panel indikator, dan rentang di bawah.
 * Menggambarnya diurus `terminal/grafik/bagan.mjs`; data, gambar, dan indikator tersimpan diurus mesin Terminal lewat `window.avenirGrafik`.
 */
import { computed, onBeforeUnmount, onMounted, reactive, ref, shallowRef } from 'vue';
import { buatBagan, JENIS } from '@/terminal/grafik/bagan.mjs';
import { rapikan } from '@/terminal/grafik/pengaturan.mjs';
import Keterangan from '../Keterangan.vue';
import PilihMenu from '../PilihMenu.vue';
import AlatLukis from './AlatLukis.vue';
import BarisStatus from './BarisStatus.vue';
import GambarTerpilih from './GambarTerpilih.vue';
import Ikon from './Ikon.vue';
import NavigasiGrafik from './NavigasiGrafik.vue';
import PengaturanGrafik from './PengaturanGrafik.vue';
import { bintang, tukarBintang } from './pakaiBintang';
import { pakaiLukis, pakaiPenuh } from './pakaiLukis';
import { pakaiTampilan } from './pakaiTampilan';
import './grafik.css';

const RENTANG = ['1W', '1M', '3M', '6M', 'YTD', '1Y', '3Y', '5Y', 'ALL'], INTERVAL = [['D', 'Harian'], ['W', 'Mingguan'], ['M', 'Bulanan']];
const KUNCI = 'avGrafik.v1';

function baca() { try { return JSON.parse(localStorage.getItem(KUNCI)) || {}; } catch { return {}; } }
const simpanan = baca(), hp = ref(window.innerWidth <= 768);
const atur = reactive({ jenis: JENIS.some(j => j[0] === simpanan.jenis) ? simpanan.jenis : 'candle', magnet: !!simpanan.magnet, tetap: !!simpanan.tetap, bilah: simpanan.bilah !== false, lipat: simpanan.lipat === true, lipatHp: simpanan.lipatHp !== false, panel: simpanan.panel ?? {} });
const skala = reactive({ log: !!simpanan.log, persen: !!simpanan.persen, rasio: simpanan.rasio === true, otomatis: true });
const simpan = () => { try { localStorage.setItem(KUNCI, JSON.stringify({ ...atur, log: skala.log, persen: skala.persen, rasio: skala.rasio })); } catch { /* penyimpanan ditutup peramban */ } };

const kartu = ref(null), kanvas = ref(null);
const keadaan = reactive({ sym: '', tf: 'D', range: '1Y' }), pesan = ref('Memuat grafik'), info = shallowRef(null), inds = shallowRef([]), tata = shallowRef([]), sisi = ref([60, 0]);
const lukis = ref(false), sorot = ref(null);
let bagan = null;
const G = () => window.avenirGrafik;
const { l, kabar: kabarLukis } = pakaiLukis({ bagan: () => bagan, atur, simpan, lebar: () => kanvas.value.clientWidth - sisi.value[0] });
/** Mengubah skala tanpa menyimpannya; tombol di bawah grafik menyimpan sesudahnya, dialog menyimpan saat Oke. */
function ubahSkala(k, v) { if (k !== 'otomatis') skala[k] = v; ({ log: b => b.setLog(v), persen: b => b.setPersen(v), rasio: b => b.setRasio(v), otomatis: b => b.setAuto(v) })[k](bagan); }
const { atur: setelan, tampil, gaya } = pakaiTampilan({ bagan: () => bagan, skala, ubahSkala, sesudahSimpan: simpan }), dialog = setelan.buka;
const { penuh, layarPenuh } = pakaiPenuh({ sesudah: () => bagan?.aturSentuh(), bolehKeluar: () => { if (dialog.value) return false; const menu = l.buka || l.hapus; l.tutupMenu(); return !menu && !document.querySelector('.avind-overlay.is-open,.avind-gear-pop.is-open'); } });

/** Di HP daftar indikator terlipat dari awal supaya candle tidak tertutup tulisan; pilihan pemakai diingat, terpisah dari desktop. */
const lipat = computed({ get: () => (hp.value ? atur.lipatHp : atur.lipat), set: v => { atur[hp.value ? 'lipatHp' : 'lipat'] = v; simpan(); } });
const bilahTampil = computed(() => (hp.value ? lukis.value : atur.bilah));
const nilai = computed(() => new Map((info.value?.inds ?? []).map(x => [x.id, x.nilai])));
const diHarga = computed(() => inds.value.filter(x => x.pane === 'price' || x.type === 'vol' || !x.on));
const diBawah = computed(() => tata.value.filter(t => t.id).map(t => ({ ...t, ind: inds.value.find(x => x.id === t.id) })).filter(t => t.ind));
const namaInterval = computed(() => INTERVAL.find(x => x[0] === keadaan.tf)?.[1] ?? '');
const status = computed(() => (info.value ? { kiri: sisi.value[1], isi: { info: info.value, kode: keadaan.sym, interval: namaInterval.value, denganRupiah: true }, ind: inds.value.filter(x => x.on).slice(0, 2).map(x => ({ ...x, nilai: (nilai.value.get(x.id) || []).slice(0, 3) })) } : null));
const ciri = computed(() => ({ jenis: atur.jenis, vol: inds.value.some(x => x.type === 'vol' && x.on), sme: false }));
/** Jenis berbintang di atas, sisanya menurut urutan biasa. */
const pilihanJenis = computed(() => { const f = bintang.jenis.map(k => JENIS.find(j => j[0] === k)).filter(Boolean); return [...f, ...JENIS.filter(j => !f.includes(j))]; });

function bacaInd(daftar) {
  inds.value = daftar.map(x => { const d = window.IND_DEFS[x.type]; return { id: x.id, type: x.type, on: x.on, color: x.color, pane: d.pane, atur: d.p.length > 0 || ['obv', 'ad'].includes(x.type), nama: d.abbr || d.name, isian: [...d.p.filter(p => !p.pilihan).map(p => x.params[p.k]), ...d.p.filter(p => p.pilihan && x.params[p.k] !== 0).map(p => p.pilihan.find(q => q[0] === x.params[p.k])?.[1])].join(' ') }; });
}

/* ---------- alat lukis ---------- */
function tukarBilah() { G()?.cobaLagi(); l.buka = null; if (hp.value) { lukis.value = !lukis.value; if (!lukis.value) l.lepasAlat(); } else { atur.bilah = !atur.bilah; simpan(); } }
function tukar(k) { if (bagan) ubahSkala(k, !skala[k]); simpan(); }
/** Judul dan isian indikator sesuai pengaturannya; nama tombolnya selalu lengkap. */
const lengkap = x => `${x.nama} ${x.isian}`.trim(), teksInd = x => [tampil.judul && x.nama, tampil.isian && x.isian].filter(Boolean).join(' ');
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
      onInfo: i => { info.value = i; }, onTata: (t, kn, kr) => { tata.value = t; sisi.value = [kn, kr]; }, onTinggi: t => { atur.panel = t; simpan(); },
      onSkala: a => { skala.otomatis = a; }, onRasio: v => { if (skala.rasio !== v) { skala.rasio = v; if (!dialog.value) simpan(); } }, judul: () => [keadaan.sym, namaInterval.value], onAwal: () => G()?.awal(),
    });
    Object.assign(bagan.state, { type: atur.jenis, logY: skala.log, persen: skala.persen, rasio: skala.rasio, tampil: rapikan(tampil), magnet: atur.magnet, tetap: atur.tetap, tinggi: { ...atur.panel.tinggi }, lipat: { ...atur.panel.lipat } });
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
      <PilihMenu class="gt-jenis" nama="Jenis grafik" :model-value="atur.jenis" :pilihan="pilihanJenis" :bintang="bintang.jenis" @bintang="tukarBintang('jenis', $event)" @update:model-value="gantiJenis" />
      <button id="avIndBtn" type="button" class="gt-t" aria-haspopup="dialog" title="Indikator"><Ikon n="indikator" /><span>Indikator</span></button>
      <span v-if="!hp" class="gt-sela"></span>
      <button v-if="!hp" type="button" class="gt-t" :disabled="!l.mundur" title="Urungkan" aria-label="Urungkan" @click="bagan.undo()"><Ikon n="undo" /></button>
      <button v-if="!hp" type="button" class="gt-t" :disabled="!l.maju" title="Ulangi" aria-label="Ulangi" @click="bagan.redo()"><Ikon n="redo" /></button>
      <span class="gt-regang"></span>
      <button id="chDrawBtn" type="button" class="gt-t gt-pensil" title="Alat gambar (tersimpan otomatis)" aria-label="Alat gambar" :aria-pressed="bilahTampil" @click="tukarBilah"><Ikon n="brush" /></button>
      <button v-if="!hp" type="button" class="gt-t" title="Pengaturan grafik" aria-label="Pengaturan grafik" aria-haspopup="dialog" @click="setelan.mulai()"><Ikon n="setelan" /></button>
      <button type="button" class="gt-t" :title="penuh ? 'Keluar layar penuh' : 'Layar penuh'" :aria-label="penuh ? 'Keluar layar penuh' : 'Layar penuh'" @click="layarPenuh()"><Ikon :n="penuh ? 'kecil' : 'penuh'" /></button>
      <Keterangan nama="Grafik">
        <p>Geser untuk mundur, cubit atau putar roda tetikus untuk memperbesar. Di layar sentuh, tahan sebentar untuk melihat harga satu hari.</p>
        <p>Tarik sumbu harga atau sumbu tanggal untuk mengubah skalanya, dan garis antarpanel untuk mengubah tingginya. Tarik sampai habis atau tekan panah di judul panelnya untuk melipat. Ketuk dua kali untuk kembali.</p>
        <p>Panel indikator punya skala sendiri: tarik angka di sumbunya untuk memperbesar, atau geser isinya naik turun. Di HP, geser naik turun berlaku sesudah skalanya diperbesar. Ketuk dua kali di panelnya, atau tekan Auto di sumbunya, untuk kembali. Alat gambar juga bisa dipakai di sana.</p>
        <p>Datanya harga harian. Mingguan dan bulanan disusun dari harga harian, jadi tidak ada interval di bawah satu hari. Sebagian saham tidak punya harga pembukaan di Ringkasan Saham, misalnya di papan Akselerasi dan Pemantauan Khusus. Di sana badan candle ditarik dari penutupan sebelumnya, dan O ditulis &ldquo;–&rdquo;. Garis datar berarti harganya tidak bergerak hari itu, atau rentangnya tidak ada di data.</p>
        <p>Harga di sini belum disesuaikan dengan stock split, jadi harga bisa tampak melompat di tanggal split.</p>
        <p>Tanda Pola dan garis ZigZag dihitung ulang tiap ada harga baru, jadi bisa muncul terlambat, bergeser, atau hilang. Jangan dibaca sebagai sinyal yang sudah pasti.</p>
        <p>Indikator dan favorit tersimpan di akunmu dan sama di semua emiten. Gambar tersimpan di akunmu untuk tiap emiten. Jenis grafik, skala, tinggi panel, dan pengaturan grafik tersimpan di perangkat ini.</p>
      </Keterangan>
    </div>

    <div class="gt-badan">
      <AlatLukis v-show="bilahTampil" :l="l" :hp="hp" :dengan-indikator="true" />

      <div id="gtWadah" class="gt-wadah" :style="gaya">
        <canvas id="gtKanvas" ref="kanvas" role="img" :aria-label="`Grafik harga ${keadaan.sym}`" :style="{ visibility: pesan ? 'hidden' : null }"></canvas>
        <p v-if="pesan" class="gt-pesan">{{ pesan }}</p>
        <div v-else class="gt-leg" :style="{ left: sisi[1] ? `${sisi[1] + 7}px` : null, maxWidth: `calc(100% - ${sisi[0] + sisi[1] + 8}px)` }">
          <BarisStatus v-if="info" v-bind="status.isi" :tampil="tampil" />
          <template v-if="!lipat || diHarga.length < 2">
            <div v-for="x in diHarga" :key="x.id" class="gt-ind" :class="{ mati: !x.on, sorot: sorot === x.id }" @click="sorot = sorot === x.id ? null : x.id">
              <span v-if="teksInd(x)" class="gt-nm">{{ teksInd(x) }}</span><span v-if="x.on && tampil.nilai" class="gt-nl"><b v-for="([v, w], k) in (nilai.get(x.id) || []).slice(0, hp ? 3 : 5)" :key="k" :style="w ? { color: w } : null">{{ v }}</b></span>
              <span class="gt-tb"><button type="button" :aria-label="x.on ? `Sembunyikan ${lengkap(x)}` : `Tampilkan ${lengkap(x)}`" @click.stop="bagan.toggleInd(x.id)"><Ikon :n="x.on ? 'mata' : 'tutupMata'" /></button><button v-if="x.atur" type="button" :aria-label="`Atur ${lengkap(x)}`" @click.stop="aturInd(x, $event)"><Ikon n="atur" /></button><button type="button" :aria-label="`Hapus ${lengkap(x)}`" @click.stop="bagan.removeInd(x.id)"><Ikon n="silang" /></button></span>
            </div>
          </template>
          <button v-if="diHarga.length > 1" type="button" class="gt-lipat" :class="{ tutup: lipat }" :aria-expanded="!lipat" :aria-label="lipat ? `Tampilkan ${diHarga.length} indikator` : 'Ringkas daftar indikator'" @click="lipat = !lipat"><Ikon n="lipat" /><span v-if="lipat">{{ diHarga.length }} indikator</span></button>
        </div>
        <div v-for="t in pesan ? [] : diBawah" :key="t.id" class="gt-leg sub" :class="{ lipat: t.lipat }" :style="{ top: `${t.top + 2}px`, left: sisi[1] ? `${sisi[1] + 7}px` : null, maxWidth: `calc(100% - ${sisi[0] + sisi[1] + 8}px)` }">
          <div class="gt-ind" :class="{ sorot: sorot === t.id }" @click="sorot = sorot === t.id ? null : t.id">
            <span v-if="teksInd(t.ind)" class="gt-nm">{{ teksInd(t.ind) }}</span><span v-if="tampil.nilai" class="gt-nl"><b v-for="([v, w], k) in nilai.get(t.id) || []" :key="k" :style="w ? { color: w } : null">{{ v }}</b></span>
            <button type="button" class="gt-buka" :aria-expanded="!t.lipat" :aria-label="t.lipat ? `Buka panel ${lengkap(t.ind)}` : `Lipat panel ${lengkap(t.ind)}`" @click.stop="bagan.lipat(t.id)"><Ikon n="lipat" /></button>
            <span class="gt-tb"><button type="button" :aria-label="`Sembunyikan ${lengkap(t.ind)}`" @click.stop="bagan.toggleInd(t.id)"><Ikon n="mata" /></button><button v-if="t.ind.atur" type="button" :aria-label="`Atur ${lengkap(t.ind)}`" @click.stop="aturInd(t.ind, $event)"><Ikon n="atur" /></button><button type="button" :aria-label="`Hapus ${lengkap(t.ind)}`" @click.stop="bagan.removeInd(t.id)"><Ikon n="silang" /></button></span>
          </div>
        </div>
        <GambarTerpilih v-if="!pesan" :l="l" />
        <NavigasiGrafik v-if="tampil.navigasi && !pesan" :bagan="() => bagan" @awal="G()?.awal()" />
        <button v-if="!pesan" type="button" class="gt-setel" :class="{ kiri: tampil.letak === 'kiri' }" title="Pengaturan grafik" aria-label="Pengaturan grafik" aria-haspopup="dialog" @click="setelan.mulai()"><Ikon n="setelan" /></button>
      </div>
    </div>

    <div class="gt-bawah">
      <div class="gt-rentang" role="group" aria-label="Rentang"><button v-for="r in RENTANG" :key="r" type="button" :class="{ on: keadaan.range === r }" :aria-pressed="keadaan.range === r" @click="G()?.rentang(r)">{{ r }}</button></div>
      <div v-if="hp" class="gt-skala gt-kiri"><button type="button" class="gt-t" :disabled="!l.mundur" title="Urungkan" aria-label="Urungkan" @click="bagan.undo()"><Ikon n="undo" /></button><button type="button" class="gt-t" :disabled="!l.maju" title="Ulangi" aria-label="Ulangi" @click="bagan.redo()"><Ikon n="redo" /></button><button type="button" class="gt-t" title="Pengaturan grafik" aria-label="Pengaturan grafik" aria-haspopup="dialog" @click="setelan.mulai()"><Ikon n="setelan" /></button></div>
      <div class="gt-skala" role="group" aria-label="Skala harga"><button type="button" :class="{ on: skala.persen }" :aria-pressed="skala.persen" title="Skala persen dari bar pertama di layar" @click="tukar('persen')">%</button><button type="button" :class="{ on: skala.log }" :aria-pressed="skala.log" title="Skala logaritma" @click="tukar('log')">log</button><button type="button" :class="{ on: skala.otomatis }" :aria-pressed="skala.otomatis" title="Skala harga otomatis" @click="bagan?.setAuto()">auto</button></div>
    </div>
    <PengaturanGrafik v-if="dialog" :atur="setelan" :bagan="() => bagan" :ciri="ciri" :status="status" :gaya="gaya" />
  </div>
</template>
