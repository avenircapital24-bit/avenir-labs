<script setup>
/**
 * Panel grafik harga menu Technical: bilah atas, alat lukis di kiri (di HP satu baris yang bisa digeser), panel indikator, dan rentang di bawah.
 * Menggambarnya diurus `terminal/grafik/bagan.mjs`; data, gambar, dan indikator tersimpan diurus mesin Terminal lewat `window.avenirGrafik`.
 */
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, shallowRef } from 'vue';
import { buatBagan, JENIS, teksHarga, teksTanggal } from '@/terminal/grafik/bagan.mjs';
import { ALAT, KELOMPOK } from '@/terminal/grafik/gambar.mjs';
import Keterangan from '../Keterangan.vue';
import PilihMenu from '../PilihMenu.vue';
import Ikon from './Ikon.vue';

const RENTANG = ['1W', '1M', '3M', '6M', 'YTD', '1Y', '3Y', '5Y', 'ALL'], INTERVAL = [['D', 'Harian'], ['W', 'Mingguan'], ['M', 'Bulanan']];
const WARNA = ['#e0a940', '#4d9fff', '#22c98d', '#ff5c72', '#b794f6', '#4dd0e1', '#ff9f43', '#9aa5b1'], KUNCI = 'avGrafik.v1';

function baca() { try { return JSON.parse(localStorage.getItem(KUNCI)) || {}; } catch { return {}; } }
const simpanan = baca(), hp = ref(window.innerWidth <= 768);
const atur = reactive({ jenis: JENIS.some(j => j[0] === simpanan.jenis) ? simpanan.jenis : 'candle', log: !!simpanan.log, persen: !!simpanan.persen, magnet: !!simpanan.magnet, tetap: !!simpanan.tetap, bilah: simpanan.bilah !== false, lipat: simpanan.lipat === true, lipatHp: simpanan.lipatHp !== false });
const simpan = () => { try { localStorage.setItem(KUNCI, JSON.stringify(atur)); } catch { /* penyimpanan ditutup peramban */ } };

const kartu = ref(null), kanvas = ref(null), isian = ref(null);
const keadaan = reactive({ sym: '', tf: 'D', range: '1Y' }), pesan = ref('Memuat grafik'), info = shallowRef(null), inds = shallowRef([]), tata = shallowRef([]), kanan = ref(60);
const alat = ref(null), buka = ref(null), pilih = shallowRef(null), mundur = ref(false), maju = ref(false), otomatis = ref(true), kunci = ref(false), sembunyi = ref(false), penuh = ref(false), lukis = ref(false), sorot = ref(null), teks = ref(null), hapus = ref(false);
const terakhir = reactive(Object.fromEntries(KELOMPOK.map(([k, d]) => [k, d[0]])));
let bagan = null;
const G = () => window.avenirGrafik;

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
function pakai(k, kelompok) { buka.value = null; if (kelompok) terakhir[kelompok] = k; alat.value = alat.value === k ? null : k; if (alat.value && sembunyi.value) tukarSembunyi(); bagan?.setTool(alat.value); }
function tukarBilah() { G()?.cobaLagi(); buka.value = null; if (hp.value) { lukis.value = !lukis.value; if (!lukis.value) { alat.value = null; bagan?.setTool(null); } } else { atur.bilah = !atur.bilah; simpan(); } }
function tukar(k) { atur[k] = !atur[k]; simpan(); if (k === 'log') bagan?.setLog(atur.log); else if (k === 'persen') bagan?.setPersen(atur.persen); else bagan?.setOpsi({ magnet: atur.magnet, tetap: atur.tetap }); }
function tukarKunci() { kunci.value = !kunci.value; bagan?.setOpsi({ kunci: kunci.value }); }
function tukarSembunyi() { sembunyi.value = !sembunyi.value; bagan?.setOpsi({ sembunyi: sembunyi.value }); }
function bersihkan(k) { hapus.value = false; if (k !== 'ind') bagan?.clearDraws(); if (k !== 'gambar') bagan?.clearInds(); }
function gantiJenis(k) { atur.jenis = k; simpan(); bagan?.setType(k); }
function mintaTeks(q, awal = '') { return new Promise(selesai => { teks.value = { x: Math.min(q.x, kanvas.value.clientWidth - kanan.value - 190), y: q.y, isi: awal, selesai }; nextTick(() => { isian.value?.focus({ preventScroll: true }); isian.value?.select(); }); }); }
function tutupTeks(jadi) { const t = teks.value; if (!t) return; teks.value = null; t.selesai(jadi ? t.isi : null); }
async function ubahTeks() { const p = pilih.value, isi = await mintaTeks({ x: 40, y: 60 }, p.text); if (isi?.trim()) bagan.ubahPilihan({ text: isi.trim().slice(0, 200) }); }
const aturInd = (x, e) => window.AvInd?.openGear(bagan.inds().find(i => i.id === x.id), e.currentTarget.getBoundingClientRect());

/* ---------- layar penuh ---------- */
async function layarPenuh(v = !penuh.value) {
  if (penuh.value === v) return; penuh.value = v; document.documentElement.classList.toggle('gt-penuh', v);
  // seluruh halaman yang masuk layar penuh, bukan kartunya, supaya menu dan dialog tetap tampak di atasnya
  try { if (v) await document.documentElement.requestFullscreen?.({ navigationUI: 'hide' }); else if (document.fullscreenElement) await document.exitFullscreen(); } catch { /* iPhone: cukup menutupi halaman */ }
  await nextTick(); bagan?.aturSentuh();
}
const keluarPenuh = () => { if (!document.fullscreenElement) layarPenuh(false); };
const papan = e => { if (e.key !== 'Escape') return; if (buka.value || hapus.value) { buka.value = null; hapus.value = false; } else if (penuh.value && !document.querySelector('.avind-overlay.is-open,.avind-gear-pop.is-open')) layarPenuh(false); };
const diLuar = e => { if (!e.target.closest?.('.gt-kel,.gt-lepas')) { buka.value = null; hapus.value = false; } if (sorot.value && !e.target.closest?.('.gt-ind')) sorot.value = null; };
const ukur = () => { hp.value = window.innerWidth <= 768; };

function kabar({ detail: d }) {
  if (d.jenis === 'tutup') { alat.value = null; buka.value = null; lukis.value = false; return layarPenuh(false); }
  if (d.sym) Object.assign(keadaan, { sym: d.sym, tf: d.tf, range: d.range });
  pesan.value = d.jenis === 'pesan' ? d.teks : ''; if (d.jenis === 'pesan') { info.value = null; pilih.value = null; }
}

onMounted(() => {
  window.avenirBagan = (cv, o) => {
    bagan = buatBagan(cv, {
      ...o, mintaTeks, penuh: () => penuh.value,
      onInds: d => { bacaInd(d); o.onInds?.(d); },
      onInfo: i => { info.value = i; }, onTata: (t, k) => { tata.value = t; kanan.value = k; }, onPilih: p => { pilih.value = p; },
      onAlat: k => { alat.value = k; }, onRiwayat: (m, j) => { mundur.value = m; maju.value = j; }, onSkala: a => { otomatis.value = a; }, onAwal: () => G()?.awal(),
    });
    Object.assign(bagan.state, { type: atur.jenis, logY: atur.log, persen: atur.persen, magnet: atur.magnet, tetap: atur.tetap });
    return bagan;
  };
  window.addEventListener('terminal-grafik', kabar); window.addEventListener('resize', ukur); document.addEventListener('fullscreenchange', keluarPenuh); window.addEventListener('keydown', papan); document.addEventListener('pointerdown', diLuar, true);
  G()?.muat(hp.value ? '3M' : '1Y');
});
onBeforeUnmount(() => {
  window.removeEventListener('terminal-grafik', kabar); window.removeEventListener('resize', ukur); document.removeEventListener('fullscreenchange', keluarPenuh); window.removeEventListener('keydown', papan); document.removeEventListener('pointerdown', diLuar, true);
  layarPenuh(false); G()?.lepas(); bagan = null; delete window.avenirBagan;
});
</script>

<template>
  <div ref="kartu" class="card gt" :class="{ penuh, 'pakai-alat': alat }">
    <div class="gt-atas">
      <strong class="gt-kode">{{ keadaan.sym || '–' }}</strong>
      <div class="gt-seg" role="group" aria-label="Interval"><button v-for="[k, t] in INTERVAL" :key="k" type="button" :class="{ on: keadaan.tf === k }" :aria-pressed="keadaan.tf === k" :title="t" @click="G()?.interval(k)">{{ k }}</button></div>
      <PilihMenu class="gt-jenis" nama="Jenis grafik" :model-value="atur.jenis" :pilihan="pilihanJenis" @update:model-value="gantiJenis" />
      <button id="avIndBtn" type="button" class="gt-t" aria-haspopup="dialog" title="Indikator"><Ikon n="indikator" /><span>Indikator</span></button>
      <span v-if="!hp" class="gt-sela"></span>
      <button v-if="!hp" type="button" class="gt-t" :disabled="!mundur" title="Urungkan" aria-label="Urungkan" @click="bagan.undo()"><Ikon n="undo" /></button>
      <button v-if="!hp" type="button" class="gt-t" :disabled="!maju" title="Ulangi" aria-label="Ulangi" @click="bagan.redo()"><Ikon n="redo" /></button>
      <span class="gt-regang"></span>
      <button id="chDrawBtn" type="button" class="gt-t gt-pensil" title="Alat gambar (tersimpan otomatis)" aria-label="Alat gambar" :aria-pressed="bilahTampil" @click="tukarBilah"><Ikon n="brush" /></button>
      <button v-if="!hp" id="btnFullTv" type="button" class="gt-t" title="Buka grafik di widget TradingView" aria-label="Buka grafik di widget TradingView"><Ikon n="luar" /><span>TradingView</span></button>
      <button type="button" class="gt-t" :title="penuh ? 'Keluar layar penuh' : 'Layar penuh'" :aria-label="penuh ? 'Keluar layar penuh' : 'Layar penuh'" @click="layarPenuh()"><Ikon :n="penuh ? 'kecil' : 'penuh'" /></button>
      <Keterangan nama="Grafik">
        <p>Geser untuk mundur, cubit atau putar roda tetikus untuk memperbesar. Di layar sentuh, tahan sebentar untuk melihat harga satu hari.</p>
        <p>Tarik sumbu harga atau sumbu tanggal untuk mengubah skalanya, dan garis antarpanel untuk mengubah tingginya. Ketuk dua kali untuk kembali.</p>
        <p>Datanya harga harian. Mingguan dan bulanan disusun dari harga harian, jadi tidak ada interval di bawah satu hari. Candle tanpa badan berarti harga pembukaannya tidak ada di data. Garis datar berarti harga buka, tertinggi, dan terendah hari itu tidak ada di data, jadi yang tampil hanya penutupannya.</p>
        <p>Harga di sini belum disesuaikan dengan stock split, jadi harga bisa tampak melompat di tanggal split.</p>
        <p>Tanda Pola dan garis ZigZag dihitung ulang tiap ada harga baru, jadi bisa muncul terlambat, bergeser, atau hilang. Jangan dibaca sebagai sinyal yang sudah pasti.</p>
        <p>Gambar dan indikator tersimpan di akunmu untuk tiap emiten. Jenis grafik dan skala tersimpan di perangkat ini.</p>
      </Keterangan>
    </div>

    <div class="gt-badan">
      <div v-show="bilahTampil" class="gt-alat" role="toolbar" aria-label="Alat lukis">
        <button type="button" :class="{ on: !alat }" title="Kursor" aria-label="Kursor" @click="alat = null; bagan?.setTool(null)"><Ikon n="kursor" /></button>
        <div v-for="[k, d] in KELOMPOK" :key="k" class="gt-kel">
          <button type="button" :class="{ on: d.includes(alat) }" :title="ALAT[terakhir[k]]" :aria-label="ALAT[terakhir[k]]" @click="hp && d.length > 1 && !d.includes(alat) ? (buka = buka === k ? null : k) : pakai(terakhir[k], k)"><Ikon :n="terakhir[k]" /></button>
          <button v-if="d.length > 1" type="button" class="gt-lagi" :aria-label="`Pilihan ${k}`" :aria-expanded="buka === k" @click="buka = buka === k ? null : k"></button>
          <div v-if="buka === k" class="gt-menu"><h4>{{ k }}</h4><button v-for="a in d" :key="a" type="button" :class="{ on: alat === a }" @click="pakai(a, k)"><Ikon :n="a" />{{ ALAT[a] }}</button></div>
        </div>
        <hr>
        <button type="button" :class="{ on: atur.magnet }" :aria-pressed="atur.magnet" title="Magnet: titik menempel ke harga candle" aria-label="Magnet" @click="tukar('magnet')"><Ikon n="magnet" /></button>
        <button type="button" :class="{ on: atur.tetap }" :aria-pressed="atur.tetap" title="Tetap memakai alat yang sama" aria-label="Tetap memakai alat yang sama" @click="tukar('tetap')"><Ikon n="tetap" /></button>
        <button type="button" :class="{ on: kunci }" :aria-pressed="kunci" title="Kunci semua gambar" aria-label="Kunci semua gambar" @click="tukarKunci"><Ikon :n="kunci ? 'kunci' : 'buka'" /></button>
        <button type="button" :class="{ on: sembunyi }" :aria-pressed="sembunyi" title="Sembunyikan semua gambar" aria-label="Sembunyikan semua gambar" @click="tukarSembunyi"><Ikon :n="sembunyi ? 'tutupMata' : 'mata'" /></button>
        <div class="gt-kel">
          <button type="button" title="Hapus semua" aria-label="Hapus semua" :aria-expanded="hapus" @click="hapus = !hapus; buka = null"><Ikon n="hapus" /></button>
          <div v-if="hapus" class="gt-menu bawah"><button type="button" @click="bersihkan('gambar')">Hapus semua gambar</button><button type="button" @click="bersihkan('ind')">Hapus semua indikator</button><button type="button" @click="bersihkan('semua')">Hapus gambar dan indikator</button></div>
        </div>
      </div>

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
        <div v-for="t in pesan ? [] : diBawah" :key="t.id" class="gt-leg sub" :style="{ top: `${t.top + 2}px`, maxWidth: `calc(100% - ${kanan + 8}px)` }">
          <div class="gt-ind" :class="{ sorot: sorot === t.id }" @click="sorot = sorot === t.id ? null : t.id">
            <span class="gt-nm">{{ t.ind.nama }}</span><span class="gt-nl"><b v-for="([v, w], k) in nilai.get(t.id) || []" :key="k" :style="w ? { color: w } : null">{{ v }}</b></span>
            <span class="gt-tb"><button type="button" :aria-label="`Sembunyikan ${t.ind.nama}`" @click.stop="bagan.toggleInd(t.id)"><Ikon n="mata" /></button><button v-if="t.ind.atur" type="button" :aria-label="`Atur ${t.ind.nama}`" @click.stop="aturInd(t.ind, $event)"><Ikon n="atur" /></button><button type="button" :aria-label="`Hapus ${t.ind.nama}`" @click.stop="bagan.removeInd(t.id)"><Ikon n="silang" /></button></span>
          </div>
        </div>
        <div v-if="pilih && !pesan" class="gt-lepas" role="toolbar" aria-label="Atur gambar terpilih">
          <template v-if="!pilih.lock && !kunci">
            <button v-for="c in WARNA" :key="c" type="button" class="w" :class="{ on: pilih.color === c }" :style="{ '--w': c }" :aria-label="`Warna ${c}`" @click="bagan.ubahPilihan({ color: c })"></button>
            <button type="button" :title="`Tebal ${pilih.w}`" :aria-label="`Tebal garis ${pilih.w}, ketuk untuk mengganti`" @click="bagan.ubahPilihan({ w: pilih.w % 4 + 1 })"><i class="tebal" :style="{ height: `${pilih.w}px` }"></i></button>
            <button v-if="pilih.type === 'text'" type="button" title="Ubah tulisan" aria-label="Ubah tulisan" @click="ubahTeks"><Ikon n="text" /></button>
          </template>
          <button type="button" :class="{ on: pilih.lock }" :title="pilih.lock ? 'Buka kunci' : 'Kunci gambar'" :aria-label="pilih.lock ? 'Buka kunci gambar' : 'Kunci gambar'" @click="bagan.ubahPilihan({ lock: !pilih.lock })"><Ikon :n="pilih.lock ? 'kunci' : 'buka'" /></button>
          <button v-if="!pilih.lock && !kunci" type="button" title="Hapus gambar" aria-label="Hapus gambar" @click="bagan.deleteSelected()"><Ikon n="hapus" /></button>
        </div>
        <form v-if="teks" class="gt-isian" @mousedown.self.prevent :style="{ left: `${Math.max(4, teks.x)}px`, top: `${teks.y > 60 ? teks.y - 54 : teks.y + 14}px` }" @submit.prevent="tutupTeks(true)"><input ref="isian" v-model="teks.isi" maxlength="200" placeholder="Tulis catatan" aria-label="Tulisan di grafik" @keydown.esc.stop="tutupTeks(false)"><button type="submit">Pasang</button></form>
      </div>
    </div>

    <div class="gt-bawah">
      <div class="gt-rentang" role="group" aria-label="Rentang"><button v-for="r in RENTANG" :key="r" type="button" :class="{ on: keadaan.range === r }" :aria-pressed="keadaan.range === r" @click="G()?.rentang(r)">{{ r }}</button></div>
      <div v-if="hp" class="gt-skala gt-kiri"><button type="button" class="gt-t" :disabled="!mundur" title="Urungkan" aria-label="Urungkan" @click="bagan.undo()"><Ikon n="undo" /></button><button type="button" class="gt-t" :disabled="!maju" title="Ulangi" aria-label="Ulangi" @click="bagan.redo()"><Ikon n="redo" /></button><button id="btnFullTv" type="button" class="gt-t" title="Buka grafik di widget TradingView" aria-label="Buka grafik di widget TradingView"><Ikon n="luar" /><span>TradingView</span></button></div>
      <div class="gt-skala" role="group" aria-label="Skala harga"><button type="button" :class="{ on: atur.persen }" :aria-pressed="atur.persen" title="Skala persen dari bar pertama di layar" @click="tukar('persen')">%</button><button type="button" :class="{ on: atur.log }" :aria-pressed="atur.log" title="Skala logaritma" @click="tukar('log')">log</button><button type="button" :class="{ on: otomatis }" :aria-pressed="otomatis" title="Skala harga otomatis" @click="bagan?.setAuto()">auto</button></div>
    </div>
  </div>
</template>

<style>
.terminal-page-wrapper .card.gt{display:flex;flex-direction:column;padding:0 !important;overflow:visible !important;font-family:var(--font-sans);--gt:#08110d;--gt-k:rgba(236,243,238,.08)}
html[data-theme=light] .terminal-page-wrapper .card.gt{--gt:#f5f8f6;--gt-k:rgba(16,25,20,.07)}
.gt button{appearance:none;border:0;border-radius:4px;background:none;color:var(--text-dim);font:600 12px/1 var(--font-sans);cursor:pointer;-webkit-tap-highlight-color:transparent}
.gt svg{display:block;width:18px;height:18px;flex:none}
.gt button:focus-visible{outline:2px solid var(--green);outline-offset:-2px}
.gt-atas{display:flex;align-items:center;gap:2px;min-width:0;height:42px;padding:0 8px;border-bottom:1px solid var(--border)}
.gt-kode{margin-right:8px;color:var(--text);font-size:14px;font-weight:700}
.gt-atas button{display:inline-flex;align-items:center;justify-content:center;gap:6px;height:30px;min-width:30px;padding:0 7px}
.gt-atas .gt-jenis{gap:7px;padding:0 9px;color:var(--text)}
.gt-seg{display:flex}.gt-atas .gt-seg button{min-width:28px;padding:0 6px}
.gt-sela{width:1px;height:20px;margin:0 5px;background:var(--border)}.gt-regang{flex:1}
.gt .ket-ikon{height:16px;min-width:16px;margin:0 6px 0 8px;padding:0}
.gt-atas #avIndBtn{color:var(--text)}.gt-atas #btnFullTv{font-weight:500}
@media(hover:hover){.gt-atas button:hover:not(:disabled):not(.ket-ikon),.gt-alat button:hover,.gt-bawah button:hover,.gt-menu button:hover,.gt-lepas button:hover{background:var(--gt-k);color:var(--text)}}
.gt button.on,.gt-pensil[aria-pressed=true]{color:var(--green)}.gt-seg button.on,.gt-rentang button.on,.gt-alat button.on{background:color-mix(in srgb,var(--green) 14%,transparent)}
.gt button:disabled{opacity:.35;cursor:default}
.gt-pensil.err{color:var(--red) !important}
.gt-badan{display:flex;flex:none;min-height:0;height:clamp(480px,calc(100dvh - 250px),760px)}
.gt-alat{display:flex;flex:none;flex-direction:column;align-items:center;gap:1px;width:44px;padding:6px 0;border-right:1px solid var(--border)}
.gt-alat button{display:flex;align-items:center;justify-content:center;width:34px;height:34px}.gt-alat hr{width:24px;margin:5px 0;border:0;border-top:1px solid var(--border)}
.gt-kel{position:relative}
.gt-alat .gt-lagi{position:absolute;right:-5px;top:0;width:11px;height:34px;opacity:.7}.gt-lagi::after{content:'';width:4px;height:4px;border:solid currentColor;border-width:1.3px 1.3px 0 0;transform:rotate(45deg)}
.gt-menu{position:absolute;left:44px;top:-4px;z-index:6;min-width:196px;padding:4px;border:1px solid var(--border);border-radius:6px;background:var(--panel);box-shadow:0 10px 28px rgba(0,0,0,.32)}
.gt-menu.bawah{top:auto;bottom:-4px}
.gt-menu h4{margin:4px 8px 5px;color:var(--text-dim);font-size:10.5px;font-weight:600}
.gt-alat .gt-menu button{justify-content:flex-start;gap:9px;width:100%;height:32px;padding:0 9px;color:var(--text);font-weight:500;white-space:nowrap}.gt-alat .gt-menu button.on{color:var(--green)}
.gt-wadah{position:relative;flex:1;min-width:0;overflow:hidden;background:var(--gt);user-select:none;-webkit-user-select:none;-webkit-touch-callout:none}
.gt-wadah canvas{position:absolute;inset:0;width:100%;height:100%;display:block}.gt-wadah .gt-silang{pointer-events:none}
.gt-pesan{position:absolute;inset:0;display:flex;align-items:center;justify-content:center;margin:0;padding:20px;color:var(--text-dim);font-size:13px;text-align:center}
.gt-leg{position:absolute;left:8px;top:7px;z-index:2;pointer-events:none;font-size:12px;line-height:18px}
.gt-ohlc{display:flex;flex-wrap:wrap;gap:0 7px;color:var(--text)}.gt-ohlc b{font-weight:700}.gt-ohlc i{color:var(--text-dim);font-style:normal}.gt-ohlc span{font-variant-numeric:tabular-nums}
.gt-ohlc u{margin:0 2px 0 7px;color:var(--text-dim);text-decoration:none}.gt-ohlc u:first-child{margin-left:0}.gt-ohlc em{font-variant-numeric:tabular-nums;font-style:normal}
.gt-ohlc .naik{color:#34d399}.gt-ohlc .turun{color:#f87171}html[data-theme=light] .gt-ohlc .naik{color:#15803d}html[data-theme=light] .gt-ohlc .turun{color:#b91c1c}
.gt-ind{display:flex;width:max-content;max-width:calc(100% + 5px);align-items:center;gap:7px;margin-left:-5px;padding:0 5px;border-radius:4px;pointer-events:auto;cursor:default}
.gt-ind .gt-nm{color:var(--text-dim);white-space:nowrap}.gt-ind.mati{opacity:.5}
.gt-ind .gt-nl{display:flex;gap:7px;min-width:0;overflow:hidden;color:var(--text);font-variant-numeric:tabular-nums;white-space:nowrap}.gt-ind .gt-nl b{font-weight:500}
html[data-theme=light] .gt-ind .gt-nl b{filter:brightness(.72) saturate(1.3)}
.gt-ind .gt-tb{display:none}.gt-ind.sorot .gt-tb{display:flex}.gt-ind.sorot{background:var(--panel)}
@media(hover:hover){.gt-ind:hover .gt-tb{display:flex}.gt-ind:hover{background:var(--panel)}}
.gt-ind .gt-tb button{display:flex;align-items:center;justify-content:center;width:22px;height:18px}.gt-ind .gt-tb svg{width:14px;height:14px}
.gt-lipat{position:relative;display:inline-flex;align-items:center;gap:3px;height:16px;margin:2px 0 0 -3px;padding:0 4px;border:1px solid var(--border) !important;background:var(--gt) !important;pointer-events:auto;font-size:10px !important}.gt-lipat svg{width:12px;height:12px}.gt-lipat.tutup svg{transform:rotate(180deg)}
.gt-lepas{position:absolute;left:50%;top:8px;z-index:4;display:flex;align-items:center;gap:1px;padding:3px;border:1px solid var(--border);border-radius:6px;background:var(--panel);box-shadow:0 6px 18px rgba(0,0,0,.28);transform:translateX(-50%)}
.gt-lepas button{display:flex;align-items:center;justify-content:center;width:28px;height:28px}.gt-lepas .w{width:22px}.gt-lepas .w::before{content:'';width:13px;height:13px;border-radius:50%;background:var(--w)}.gt-lepas .w.on::before{outline:2px solid var(--w);outline-offset:2px}
.gt-lepas .tebal{width:15px;border-radius:2px;background:currentColor}
.gt-isian{position:absolute;z-index:5;display:flex;gap:4px;margin:0;padding:4px;border:1px solid var(--border);border-radius:6px;background:var(--panel);box-shadow:0 6px 18px rgba(0,0,0,.28)}
.gt-isian input{width:140px;height:30px;padding:0 8px;border:1px solid var(--border);border-radius:4px;background:var(--panel-alt);color:var(--text);font-size:13px}.gt-isian button{padding:0 9px;color:var(--green)}
.gt-bawah{display:flex;align-items:center;justify-content:space-between;gap:8px;height:38px;padding:0 8px;border-top:1px solid var(--border)}
.gt-rentang,.gt-skala{display:flex;gap:1px}.gt-bawah button{height:28px;min-width:32px;padding:0 7px}
.terminal-page-wrapper .card.gt.penuh{position:fixed !important;inset:0;z-index:9300;margin:0 !important;border:0 !important;border-radius:0 !important;background:var(--panel)}
.gt.penuh .gt-badan{flex:1;height:auto}
html.gt-penuh #v-risk{animation:none !important;transform:none !important;will-change:auto !important}
html.gt-penuh,html.gt-penuh body{overflow:hidden !important;overscroll-behavior:none}html.gt-penuh .mobile-bottom-nav{display:none !important}
@media(max-width:768px){
  .gt-atas{gap:0;height:44px;padding:0 4px 0 8px;overflow:hidden}.gt-kode{margin-right:4px;font-size:13px}
  .gt-atas button{height:36px;min-width:30px;padding:0 5px}.gt-atas .gt-jenis{max-width:108px;padding:0 6px}.gt-atas #avIndBtn span,.gt-sela{display:none}.gt-atas .gt-seg button{min-width:26px;padding:0 4px}
  .gt .ket-ikon{margin:0 4px 0 6px}
  .gt-badan{flex-direction:column;height:clamp(430px,64dvh,600px)}.gt.penuh .gt-badan{height:auto}
  .gt-alat{flex-direction:row;width:100%;height:42px;padding:0 4px;gap:0;border-right:0;border-bottom:1px solid var(--border);justify-content:space-between}
  .gt-alat>button,.gt-kel>button:first-child{width:32px;height:38px}.gt-alat hr{width:1px;height:20px;margin:0 2px;border:0;border-left:1px solid var(--border)}.gt-alat .gt-lagi{display:none}
  .gt-alat .gt-kel{position:static}.gt-alat{position:relative}.gt-menu,.gt-menu.bawah{left:6px;top:46px;bottom:auto;display:grid;grid-template-columns:1fr 1fr;width:calc(100% - 12px)}.gt-menu h4{grid-column:1/-1}.gt-alat .gt-menu button{height:40px}.gt-menu.bawah{grid-template-columns:1fr}
  .gt-wadah{width:100%}.gt-leg{left:6px;top:5px;font-size:11px;line-height:16px}.gt-ohlc{gap:0 6px}.gt-ohlc .tgl{margin-right:40%}.gt-ohlc u{margin-left:5px}.gt-ind .gt-tb button{width:34px;height:28px}.gt-ind.sorot{min-height:28px}.gt-ind .gt-tb svg{width:17px;height:17px}.gt-ind .gt-nl{gap:5px}
  .gt-lipat{height:20px;padding:0 6px 0 3px;font-size:10.5px !important}.gt-lipat::after{content:'';position:absolute;inset:-9px -10px}.gt-lepas{top:auto;bottom:32px;max-width:calc(100% - 12px)}.gt-lepas button{width:32px;height:36px}.gt-lepas .w{width:24px}
  .gt-bawah{height:auto;gap:4px;padding:4px;flex-wrap:wrap}.gt-rentang{flex:1 0 100%;display:grid;grid-template-columns:repeat(9,minmax(0,1fr))}.gt-bawah button{height:34px;min-width:0;padding:0}.gt-skala{margin-left:auto}.gt-skala button{min-width:44px;height:32px}.gt-kiri{margin:0}.gt-kiri button{display:inline-flex;align-items:center;justify-content:center;gap:5px}.gt-kiri #btnFullTv{padding:0 8px;font-weight:500}
}
@media(max-height:480px) and (orientation:landscape){.gt.penuh .gt-badan{flex-direction:row}.gt.penuh .gt-alat{flex-direction:column;width:42px;height:auto;overflow-y:auto;border-right:1px solid var(--border);border-bottom:0}.gt.penuh .gt-bawah{flex-wrap:nowrap}.gt.penuh .gt-rentang{flex:1 1 auto}}
.avind-pop-warna,.avind-pop-tebal{display:flex;gap:5px;margin:2px 0 8px}
.avind-pop-warna button{width:20px;height:20px;padding:0;border:2px solid transparent;border-radius:50%;cursor:pointer;background-clip:padding-box !important}.avind-pop-warna button.on{border-color:var(--text)}
.avind-pop-tebal button{display:flex;flex:1;align-items:center;justify-content:center;height:26px;border:1px solid var(--border);border-radius:4px;background:none;cursor:pointer}.avind-pop-tebal i{width:22px;background:var(--text);border-radius:2px}.avind-pop-tebal button.on{border-color:var(--green)}
</style>
