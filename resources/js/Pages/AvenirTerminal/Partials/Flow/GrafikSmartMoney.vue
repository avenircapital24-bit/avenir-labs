<script setup>
/**
 * Grafik Avenir Smart Money di atas mesin yang sama dengan menu Technical (`terminal/grafik/bagan.mjs`): geser, cubit, tarik sumbu,
 * garis antarpanel, layar penuh, dan alat lukisnya sama. Yang khas di sini hanya lapisannya: LPM di sumbu kiri, pita fase, label Dow,
 * panel intensitas, dan panel inventory dengan average cost.
 */
import { computed, onBeforeUnmount, onMounted, reactive, ref, shallowRef, watch } from 'vue';
import { buatBagan } from '@/terminal/grafik/bagan.mjs';
import { rapikan, teksTanggal } from '@/terminal/grafik/pengaturan.mjs';
import { FASE, arsirSideways } from '@/terminal/flow/smart-money.mjs';
import { KELOMPOK_LAPISAN, barAwal } from '@/terminal/flow/lapisan.mjs';
import { bacaGambar, simpanGambar } from '@/terminal/flow/gambar-sme.mjs';
import { persenTanda, poin, rasio, ringkas, tanggal } from '@/terminal/flow/format.mjs';
import AlatLukis from '../Teknikal/AlatLukis.vue';
import BarisStatus from '../Teknikal/BarisStatus.vue';
import GambarTerpilih from '../Teknikal/GambarTerpilih.vue';
import Ikon from '../Teknikal/Ikon.vue';
import NavigasiGrafik from '../Teknikal/NavigasiGrafik.vue';
import PengaturanGrafik from '../Teknikal/PengaturanGrafik.vue';
import { pakaiLukis, pakaiPenuh } from '../Teknikal/pakaiLukis';
import { pakaiTampilan } from '../Teknikal/pakaiTampilan';
import '../Teknikal/grafik.css';
import { BIRU, HIJAU, MERAH } from './warna';

const props = defineProps({ hasil: { type: Object, required: true }, lapisan: { type: Object, required: true }, banyak: { type: Number, default: 0 }, kode: { type: String, required: true } });
defineEmits(['tukar']);
const LPM = '#2fb5a5', MODAL = '#e8873a', RITEL = '#c792ea', MA20 = '#f2c14e', MA60 = '#b794f6', KUNCI = 'avSme.v1';
const JUDUL = { int: 'Intensitas big money', inv: 'Inventory big money' };
/** `sub` punya panel sendiri, `price` menumpang di panel harga; `vol` di dasar panel harga. */
const DEF = { vol: { pane: 'sub' }, ma20: { pane: 'price' }, ma60: { pane: 'price' }, avg: { pane: 'price' }, kohort: { pane: 'price' }, lpm: { pane: 'price' }, int: { pane: 'sub' }, inv: { pane: 'sub' } };

const simpanan = (() => { try { return JSON.parse(localStorage.getItem(KUNCI)) || {}; } catch { return {}; } })();
const atur = reactive({ magnet: !!simpanan.magnet, tetap: !!simpanan.tetap, panel: simpanan.panel ?? {} });
const skala = reactive({ log: simpanan.log === true, persen: simpanan.persen === true, rasio: simpanan.rasio === true, otomatis: true });
const simpan = () => { try { localStorage.setItem(KUNCI, JSON.stringify({ ...atur, log: skala.log, persen: skala.persen, rasio: skala.rasio })); } catch { /* penyimpanan ditutup peramban */ } };

const kartu = ref(null), kanvas = ref(null), info = shallowRef(null), tata = shallowRef([]), sisi = ref([60, 0]), gagal = ref(false), hp = ref(window.innerWidth <= 768), melukis = ref(false), menu = ref(null);
let bagan = null, tunggu = 0, kodeGambar = '';
const { l, kabar } = pakaiLukis({ bagan: () => bagan, atur, simpan, lebar: () => kanvas.value.clientWidth - sisi.value[0] });
function ubahSkala(k, v) { if (k !== 'otomatis') skala[k] = v; ({ log: b => b.setLog(v), persen: b => b.setPersen(v), rasio: b => b.setRasio(v), otomatis: b => b.setAuto(v) })[k](bagan); }
const { atur: setelan, tampil, gaya } = pakaiTampilan({ bagan: () => bagan, skala, ubahSkala, sesudahSimpan: simpan }), dialog = setelan.buka;
Object.assign(kabar, { judul: () => [props.kode, 'Harian'], onSkala: a => { skala.otomatis = a; }, onRasio: v => { if (skala.rasio !== v) { skala.rasio = v; if (!dialog.value) simpan(); } } });
const { penuh, layarPenuh } = pakaiPenuh({ sesudah: () => bagan?.aturSentuh(), bolehKeluar: () => { if (dialog.value) return false; const ada = menu.value || l.buka || l.hapus; menu.value = null; l.tutupMenu(); return !ada; } });

const angka = (v, d = 0) => v.toLocaleString('id-ID', { maximumFractionDigits: d });
const seribu = v => (Math.abs(v) >= 1e6 ? angka(v / 1e6, 1) + 'M' : Math.abs(v) >= 1000 ? angka(v / 1000, v >= 1e4 || v % 1000 === 0 ? 0 : 1) + 'K' : angka(v));
/** Sumbunya hari bursa: hari yang ada harganya tetapi broker summary-nya kosong tetap punya tempat, dengan r = null. */
const baris = computed(() => {
  const { P, R } = props.hasil, ada = new Map(R.map(r => [r.i, r])), a = [];
  for (let i = R[0].i; i <= R.at(-1).i; i++) { const r = ada.get(i) ?? null; if (r || P.vol[i] > 0) a.push({ i, d: P.d[i], r }); }
  return a;
});
/** Bar pertama rentang yang dipilih. LPM dibaca dari sini, jadi nilainya di awal rentang selalu nol. */
const mulai = computed(() => { const r = props.banyak ? props.hasil.R.at(-props.banyak) ?? props.hasil.R[0] : props.hasil.R[0]; return Math.max(0, baris.value.findIndex(b => b.r === r)); });
const lpm = computed(() => { const nol = baris.value[mulai.value].r.lpm; return baris.value.map(b => (b.r ? (b.r.lpm - nol) * 100 : null)); });

/** Data harga untuk mesin grafik. Harga yang tidak ada di data ditandai, tidak dikarang. */
const dataHarga = computed(() => {
  const { P } = props.hasil, B = baris.value, ambil = (k, f = v => v) => B.map(b => f(P[k][b.i])), tanpa = B.map(b => P.tanpa.has(b.d));
  return { dates: B.map(b => b.d), open: B.map(b => (P.o[b.i] > 0 ? P.o[b.i] : P.c[b.i])), high: ambil('h'), low: ambil('l'), close: ambil('c', v => (v > 0 ? v : null)), vol: ambil('vol', v => v || 0), kosong: ambil('o', v => !(v > 0)), tanpaH: tanpa, tanpaL: tanpa };
});
const seri = computed(() => {
  const { K } = props.hasil, B = baris.value, isi = f => B.map(b => (b.r ? f(b.r) : null)), titik = true, modal = isi(r => r.cost ?? null);
  let a = 0, b = 0; const asing = isi(r => (a += r.g.as / r.adv)), ritel = isi(r => (b += r.g.ri / r.adv));
  const garis = (data, color, lain) => ({ lines: [{ data, color, w: 1.4, ...lain }] });
  return {
    vol: { bars: { data: dataHarga.value.vol } },
    ma20: garis(B.map(x => K.ma20[x.i]), MA20), ma60: garis(B.map(x => K.ma60[x.i]), MA60, { dash: [4, 3] }),
    avg: garis(modal, MODAL, { titik }),
    // yang dibaca bentuknya, keduanya mulai dari titik yang sama di tepi kiri grafik; angkanya ada di kotak nilai saat grafik ditahan
    kohort: { lines: [{ data: asing, color: BIRU, w: 1.3, skala: 'bentuk', dariTepi: true, titik }, { data: ritel, color: RITEL, w: 1.3, dash: [2, 2], skala: 'bentuk', dariTepi: true, titik }] },
    lpm: garis(lpm.value, LPM, { w: 1.8, skala: 'kiri', nama: 'LPM', fmt: v => poin(v, 0), titik }),
    int: {
      bars: { data: isi(r => (r.intensitas == null ? 0 : (r.hari === 'jual' ? -1 : 1) * Math.log2(1 + r.intensitas))), warna: isi(r => ({ beli: 'rgba(34,201,141,', jual: 'rgba(255,92,114,' }[r.hari] ?? 'rgba(150,156,168,') + (r.intensitas >= 1.5 ? '.9)' : '.4)')) },
      levels: [-1, 1], zero: true, simetri: 1.3, ruang: 0.2, tanda: skalaIntensitas, fmt: v => (Math.abs(v) < 0.05 ? '0' : `${v > 0 ? '+' : '−'}${angka(2 ** Math.abs(v) - 1, Math.abs(v) < 1.5 && Math.abs(v) % 1 > 0.01 ? 1 : 0)}×`),
    },
    inv: { zero: true, ruang: 0.42, fmt: seribu, lines: [{ data: isi(r => r.inv), color: LPM, w: 1.4, langkah: true, isi: 'rgba(47,181,165,.16)', titik }, { data: modal, color: MODAL, w: 1.3, dash: [3, 2], langkah: true, skala: 'kiri', nama: 'Avg', fmt: seribu, titik }] },
  };
});
/** Baris keterangan di atas kanvas: garis yang sedang menyala di panel harga, warnanya dan putus-putusnya sama dengan garisnya. */
const NAMA = [['kohort', 'Asing', 0], ['kohort', 'Ritel', 1], ['lpm', 'LPM', 0], ['avg', 'Avg cost', 0], ['ma20', 'MA20', 0], ['ma60', 'MA60', 0]];
const keterangan = computed(() => NAMA.filter(([k]) => props.lapisan[k]).map(([k, nama, n]) => { const g = seri.value[k].lines[n]; return { nama, warna: g.color, putus: !!g.dash }; }));
const datar = computed(() => arsirSideways(baris.value.map(b => b.r)));
/** Skala log: 1×, 2×, 4×, dan seterusnya, sebanyak yang muat tanpa berdempetan. */
function skalaIntensitas(q) {
  const px = q.h / (q.hi - q.lo), pakai = []; let atas = Infinity;
  [256, 128, 64, 32, 16, 8, 4, 2, 1].map(k => Math.log2(1 + k)).forEach(v => { if (v > q.hi * 0.8 || (atas - v) * px < 17 || v * px < 13) return; atas = v; pakai.push(v); });
  return [0, ...pakai.flatMap(v => [v, -v])];
}

/** Tepi bawah baris harga di pojok kiri atas, dihitung dari tepi atas kanvas: dua baris di HP, satu baris di layar lebar. */
const dasarBaris = () => (hp.value ? 38 : 26), LABEL = 16;
const hias = {
  /** Area sideways. Hari yang data brokernya kosong tidak diarsir: garisnya dibiarkan putus, alasannya muncul saat ditahan. */
  belakang({ ctx, xAt, jarak, panel, terang, a, b, T, huruf }) {
    const B = baris.value, blok = (ya, warna, lalu) => { let s = null; ctx.fillStyle = warna; for (let k = Math.max(0, a - 1); k <= b + 1; k++) { const y = B[k] && ya(B[k], k); if (y && s == null) s = k; if (s != null && !y) { const x = xAt(s) - jarak / 2, w = xAt(k) - jarak / 2 - x; panel.forEach(p => ctx.fillRect(x, p.top, w, p.h)); lalu?.(x, w); s = null; } } };
    blok((x, k) => datar.value[k], terang ? 'rgba(16,20,17,.04)' : 'rgba(255,255,255,.035)');
    const kosong = []; blok(x => !x.r, 'transparent', (x, w) => kosong.push([x, w]));
    const p = panel.find(q => q.ind && !q.lipat); if (!p) return; ctx.font = huruf(); ctx.fillStyle = T.muted; ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
    kosong.forEach(([x, w]) => { if (w > 46) ctx.fillText('kosong', x + w / 2, p.top + p.h / 2); });
  },
  /** Label swing Dow di panel harga. */
  depan({ ctx, xAt, yAt, kiri, kanan, panel, T, huruf }) {
    if (!props.lapisan.dow) return; const { P, K, kini } = props.hasil, letak = new Map(baris.value.map((b, k) => [b.i, k])), p = panel[0];
    ctx.textAlign = 'center'; ctx.font = huruf(700); ctx.lineWidth = 3; ctx.lineJoin = 'round'; ctx.strokeStyle = T.bg;
    K.swing.forEach(v => {
      if (v.pasti > kini.i || v.label.length !== 2 || !letak.has(v.i)) return; const x = xAt(letak.get(v.i)); if (x < kiri - 8 || x > kanan + 8) return;
      const atas = v.t === 'H', dekat = [-2, -1, 0, 1, 2].map(q => v.i + q).filter(q => q >= 0 && q < P.h.length), ujung = atas ? Math.max(...dekat.map(q => P.h[q])) : Math.min(...dekat.map(q => P.l[q]));
      const tx = Math.max(kiri + 11, Math.min(kanan - 11, x)), ty = atas ? Math.max(dasarBaris() + LABEL - 2, yAt(ujung) - 4) : Math.min(p.top + p.h - 14, yAt(ujung) + 4);
      ctx.textBaseline = atas ? 'bottom' : 'top'; ctx.strokeText(v.label, tx, ty); ctx.fillStyle = v.label[0] === 'H' ? HIJAU : MERAH; ctx.fillText(v.label, tx, ty);
    });
  },
  /** Pita fase Wyckoff di tepi paling atas, dan titik redup di atas sumbu tanggal untuk hari yang data brokernya kosong. */
  atas({ ctx, xAt, jarak, panel, a, b, T }) {
    const B = baris.value, q = panel.at(-1), y = q.top + q.h - 3; ctx.fillStyle = T.muted; ctx.globalAlpha = 0.75; for (let k = a; k <= b; k++) if (B[k] && !B[k].r) { ctx.beginPath(); ctx.arc(xAt(k), y, 1.5, 0, 7); ctx.fill(); } ctx.globalAlpha = 1;
    if (!props.lapisan.fase) return; for (let k = Math.max(0, a - 1); k <= Math.min(B.length - 1, b + 1); k++) { const r = B[k].r; if (!r) continue; ctx.fillStyle = FASE[r.fase][0]; ctx.fillRect(xAt(k) - jarak / 2, 0, jarak + 0.6, 6); }
  },
};

const pasangLapisan = () => bagan.aturInds(Object.keys(DEF).map(k => ({ id: k, type: k, on: k === 'vol' || !!props.lapisan[k], color: LPM })));
const awal = () => bagan.fit(barAwal(hp.value, baris.value.length - mulai.value));
function pasang(rentangBaru = true) {
  if (!bagan) return; info.value = null; const D = dataHarga.value;
  bagan.setData(D, `${props.kode}|${D.dates.length}`); pasangLapisan(); bagan.setDraws(bacaGambar(props.kode, D.dates)); kodeGambar = props.kode;
  if (rentangBaru) awal(); else bagan.draw();
}
const tukarLukis = () => { melukis.value = !melukis.value; menu.value = null; if (!melukis.value) l.lepasAlat(); };

const HARI = { beli: ['net beli', HIJAU], jual: ['net jual', MERAH], seimbang: ['seimbang', null], diam: ['tidak ada transaksi', null] };
/** Kotak nilai: hanya selama grafik ditahan (jari) atau penunjuk di atasnya (tetikus). */
const isi = computed(() => {
  const b = info.value?.aktif ? baris.value[info.value.i] : null; if (!b) return null;
  const { P } = props.hasil, T = props.lapisan, { i, r } = b, volume = ['Volume', `${ringkas(P.vol[i])} lot`, null];
  if (!r) return { d: b.d, baris: [volume, ['Data broker', 'kosong', null]], ket: 'Garis dibiarkan putus, tidak ditebak.' };
  return { d: b.d, ket: (T.inv || T.avg) && !r.cost ? 'Average cost kosong karena inventory 0.' : '', baris: [
    volume,
    T.lpm && ['LPM', `${poin(lpm.value[info.value.i], 0)}% ADV`, LPM],
    T.ma20 && r.m20 && ['MA20', angka(r.m20), MA20], T.ma60 && r.m60 && ['MA60', angka(r.m60), MA60],
    ['Hari itu', HARI[r.hari][0] + (r.hari === 'diam' ? '' : ` ${persenTanda(r.bp, 0)} ADV`), HARI[r.hari][1]],
    T.int && ['Intensitas', `${rasio(r.intensitas)} biasa`, null],
    T.inv && ['Inventory', `${ringkas(r.inv)} lot`, LPM],
    (T.inv || T.avg) && r.cost && ['Average cost', angka(r.cost), MODAL],
    T.kohort && ['Asing hari itu', `${persenTanda(r.g.as / r.adv, 0)} ADV`, BIRU], T.kohort && ['Ritel hari itu', `${persenTanda(r.g.ri / r.adv, 0)} ADV`, RITEL],
    T.fase && ['Fase', FASE[r.fase][1], FASE[r.fase][0]],
  ].filter(Boolean) };
});
/** Angka di judul panel bawah: hari yang ditunjuk, atau hari terakhir kalau tidak ada yang ditunjuk. */
const nilaiBawah = computed(() => { const r = info.value && baris.value[info.value.i]?.r; return r ? { int: rasio(r.intensitas), warna: HARI[r.hari][1], inv: ringkas(r.inv), avg: r.cost ? angka(r.cost) : '–' } : { int: '–', warna: null, inv: '–', avg: '–' }; });
/** Kotaknya di sisi yang berseberangan dengan jari, dan di HP turun kalau yang ditahan bagian atas grafik. */
const letak = computed(() => { const { x, y } = info.value ?? {}, w = kanvas.value?.clientWidth ?? 0, [kn, kr] = sisi.value, panel = tata.value[0]; return [x > (w - kn + kr) / 2 ? { left: `${kr + 6}px`, right: 'auto' } : { right: `${kn + 6}px`, left: 'auto' }, hp.value && y != null && panel && y < panel.top + panel.h * 0.8 ? { top: 'auto', bottom: '30px' } : { top: hp.value ? '44px' : '30px' }]; });
const status = computed(() => (info.value ? { kiri: sisi.value[1], isi: { info: info.value, kode: props.kode }, ind: diBawah.value.slice(0, 1).map(t => ({ nama: JUDUL[t.id], nilai: t.id === 'int' ? [['↑ net beli', HIJAU], ['↓ net jual', MERAH]] : [['lot', LPM], ['avg cost', MODAL]] })) } : null)), CIRI = { jenis: 'candle', vol: true, sme: true };
/** Tanggal di kotak nilai mengikuti format yang dipilih. */
const hariIni = d => (tampil.format === 'panjang' && !tampil.hari ? tanggal(d) : teksTanggal(d, tampil.format, tampil.hari));
const diBawah = computed(() => tata.value.filter(t => JUDUL[t.id]));
const nyala = d => d.filter(([k]) => props.lapisan[k]).length;

const tuts = e => {
  if (e.target !== kartu.value) return; const n = baris.value.length, kini = info.value?.aktif ? info.value.i : null, k = { ArrowLeft: (kini ?? n) - 1, ArrowRight: (kini ?? n - 2) + 1 }[e.key];
  if (e.key === 'Escape') bagan?.silang(null); if (k === undefined) return; e.preventDefault(); bagan?.silang(Math.max(0, Math.min(n - 1, k)));
};
const diLuar = e => { if (menu.value && !e.target.closest?.('.gt-lap')) menu.value = null; if (!e.target.closest?.('.gt-kel,.gt-lepas')) l.tutupMenu(); };
const ukur = () => { hp.value = window.innerWidth <= 768; };

onMounted(() => {
  // Warna grafik datang dari mesin Terminal, yang bisa dimuat sedikit lebih lambat daripada datanya.
  let kali = 0; const coba = () => {
    if (!window.getTerminalChartTheme) { if (++kali > 40) gagal.value = true; else tunggu = setTimeout(coba, 250); return; }
    bagan = buatBagan(kanvas.value, { satuanVolume: 'lot',
      ...kabar, def: DEF, hitung: x => seri.value[x.type], hias, ketukAwal: true, ruangAtas: () => dasarBaris() + (props.lapisan.dow ? LABEL + 4 : 4), lapisanLuar: true, tinggiAwal: { int: 0.21, inv: 0.2 }, penuh: () => penuh.value,
      onInfo: i => { info.value = i; }, onTata: (t, kn, kr) => { tata.value = t; sisi.value = [kn, kr]; }, onTinggi: t => { atur.panel = t; simpan(); }, onAwal: awal,
      onDraws: () => { if (kodeGambar) simpanGambar(kodeGambar, bagan.draws(), dataHarga.value.dates); },
    });
    Object.assign(bagan.state, { logY: skala.log, persen: skala.persen, rasio: skala.rasio, tampil: rapikan(tampil), magnet: atur.magnet, tetap: atur.tetap, tinggi: { ...atur.panel.tinggi }, lipat: { ...atur.panel.lipat } });
    pasang();
  }; coba();
  window.addEventListener('resize', ukur); document.addEventListener('pointerdown', diLuar, true);
});
onBeforeUnmount(() => { clearTimeout(tunggu); window.removeEventListener('resize', ukur); document.removeEventListener('pointerdown', diLuar, true); bagan?.destroy(); bagan = null; });
watch(() => props.hasil, () => pasang(), { flush: 'post' });
watch(() => props.banyak, () => { if (bagan) { pasangLapisan(); awal(); } }, { flush: 'post' });
watch(() => props.lapisan, () => { if (bagan) { pasangLapisan(); bagan.draw(); } }, { flush: 'post' });
</script>

<template>
  <p v-if="gagal" class="flw-kosong">Grafik belum bisa dimuat. Muat ulang halaman untuk mencoba lagi.</p>
  <div v-else ref="kartu" class="gt gt-sme" :class="{ penuh, 'pakai-alat': l.alat }" tabindex="0" :aria-label="`Grafik Smart Money ${kode}. Tombol panah untuk membaca nilai per hari.`" @keydown="tuts">
    <div class="gt-atas">
      <div v-for="[nama, d] in KELOMPOK_LAPISAN" :key="nama" class="gt-lap">
        <button type="button" :class="{ buka: menu === nama }" aria-haspopup="true" :aria-expanded="menu === nama" @click="menu = menu === nama ? null : nama"><span class="ttk"><i v-for="[k, , w] in d.filter(x => lapisan[x[0]]).slice(0, 4)" :key="k" :style="{ background: w }"></i><i v-if="!nyala(d)" class="mati"></i></span>{{ nama }}<Ikon n="lipat" /></button>
        <div v-if="menu === nama" class="gt-daftar" role="group" :aria-label="`Lapisan ${nama}`">
          <button v-for="[k, t, w, ket] in d" :key="k" type="button" role="switch" :aria-checked="lapisan[k]" @click="$emit('tukar', k)"><i :style="{ background: w }"></i><span>{{ t }}<small>{{ ket }}</small></span><em></em></button>
        </div>
      </div>
      <span class="gt-regang"></span>
      <template v-if="melukis && !hp"><button type="button" class="gt-t" :disabled="!l.mundur" title="Urungkan" aria-label="Urungkan" @click="bagan.undo()"><Ikon n="undo" /></button><button type="button" class="gt-t" :disabled="!l.maju" title="Ulangi" aria-label="Ulangi" @click="bagan.redo()"><Ikon n="redo" /></button></template>
      <button type="button" class="gt-t gt-pensil" title="Alat gambar" aria-label="Alat gambar" :aria-pressed="melukis" @click="tukarLukis"><Ikon n="brush" /></button>
      <button type="button" class="gt-t gt-lebar" title="Pengaturan grafik" aria-label="Pengaturan grafik" aria-haspopup="dialog" @click="setelan.mulai()"><Ikon n="setelan" /></button>
      <button type="button" class="gt-t" :title="penuh ? 'Keluar layar penuh' : 'Layar penuh'" :aria-label="penuh ? 'Keluar layar penuh' : 'Layar penuh'" @click="layarPenuh()"><Ikon :n="penuh ? 'kecil' : 'penuh'" /></button>
      <slot name="legenda" />
    </div>
    <div v-if="keterangan.length" class="gt-ket" aria-label="Keterangan garis">
      <span v-for="g in keterangan" :key="g.nama"><i :class="{ putus: g.putus }" :style="{ '--w': g.warna }"></i>{{ g.nama }}</span>
    </div>
    <div class="gt-badan">
      <AlatLukis v-if="melukis" :l="l" :hp="hp" />
      <div class="gt-wadah" :style="gaya">
        <canvas ref="kanvas" role="img" :aria-label="`Harga ${kode}, LPM, intensitas, dan inventory big money`"></canvas>
        <div class="gt-leg" :style="{ left: `${sisi[1] + 7}px`, maxWidth: `calc(100% - ${sisi[0] + sisi[1] + 12}px)` }">
          <BarisStatus v-if="info" v-bind="status.isi" :tampil="tampil" />
        </div>
        <div v-for="t in diBawah" :key="t.id" class="gt-leg sub" :class="{ lipat: t.lipat }" :style="{ top: `${t.top + 2}px`, left: `${sisi[1] + 7}px`, maxWidth: `calc(100% - ${sisi[0] + sisi[1] + 8}px)` }">
          <div class="gt-ind"><button type="button" class="gt-buka" :aria-expanded="!t.lipat" :aria-label="t.lipat ? `Buka panel ${JUDUL[t.id]}` : `Lipat panel ${JUDUL[t.id]}`" @click="bagan.lipat(t.id)"><Ikon n="lipat" /></button><span v-if="tampil.judul" class="gt-nm">{{ JUDUL[t.id].split(' ')[0] }}<s class="lb"> big money</s></span>
            <span v-if="tampil.nilai && t.id === 'int' && !t.lipat" class="gt-nl"><b class="naik">↑ <s class="lb">net </s>beli</b><b class="turun">↓ <s class="lb">net </s>jual</b><b :style="{ color: nilaiBawah.warna }">{{ nilaiBawah.int }}</b></span><span v-else-if="tampil.nilai && !t.lipat" class="gt-nl"><b :style="{ color: LPM }">{{ nilaiBawah.inv }} lot</b><b :style="{ color: MODAL }">avg <s class="lb">cost </s>{{ nilaiBawah.avg }}</b></span></div>
        </div>
        <div v-if="isi" class="flw-nilai" :style="letak">
          <b>{{ hariIni(isi.d) }}</b>
          <div v-for="[n, v, w] in isi.baris" :key="n"><i :style="{ background: w || 'transparent' }"></i><span>{{ n }}</span><em>{{ v }}</em></div>
          <p v-if="isi.ket">{{ isi.ket }}</p>
        </div>
        <GambarTerpilih :l="l" />
        <NavigasiGrafik v-if="tampil.navigasi" :bagan="() => bagan" @awal="awal" />
        <button v-if="info" type="button" class="gt-setel" :class="{ kiri: tampil.letak === 'kiri' }" title="Pengaturan grafik" aria-label="Pengaturan grafik" aria-haspopup="dialog" @click="setelan.mulai()"><Ikon n="setelan" /></button>
        <div v-if="melukis && hp" class="gt-urung"><button type="button" :disabled="!l.mundur" aria-label="Urungkan" @click="bagan.undo()"><Ikon n="undo" /></button><button type="button" :disabled="!l.maju" aria-label="Ulangi" @click="bagan.redo()"><Ikon n="redo" /></button></div>
      </div>
    </div>
    <PengaturanGrafik v-if="dialog" :atur="setelan" :bagan="() => bagan" :ciri="CIRI" :status="status" :gaya="gaya" />
  </div>
</template>
