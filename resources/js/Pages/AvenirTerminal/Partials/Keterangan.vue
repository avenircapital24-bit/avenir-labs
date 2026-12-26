<script>
/** Hanya satu gelembung yang terbuka di seluruh Terminal. */
let tutupLain = null;
</script>

<script setup>
/**
 * Tanda seru kecil di samping judul. Ketukan membuka penjelasannya dalam gelembung di atas isi halaman, jadi kartunya tidak bergeser.
 * Isinya selalu ada di halaman (tersembunyi) supaya mesin grafik bisa mengisi lewat `isi`, id wadahnya.
 * Dengan `tombol`, pemicunya tombol bertulisan biasa, misalnya Legenda.
 */
import { nextTick, onBeforeUnmount, ref, useId } from 'vue';

defineProps({ nama: { type: String, required: true }, isi: { type: String, default: null }, tombol: { type: String, default: null } });

const TEPI = 8, JARAK = 10, LEBAR = 310, TINGGI = 270;
const id = useId(), ikon = ref(null), kotak = ref(null), buka = ref(false), letak = ref({}), arah = ref('bawah'), wadah = ref('body'), lanjut = ref(false);
let penjaga = null, tekan = null, bingkai = 0;

/** Ruang yang benar-benar terlihat: di bawah pilihan emiten yang menempel dan di atas menu bawah HP. */
function ruang() {
  const kena = s => { const e = document.querySelector(s), r = e?.getBoundingClientRect(); return r?.height && ['sticky', 'fixed'].includes(getComputedStyle(e).position) ? r : null; };
  // Tanda seru di kepala emiten letaknya di atas pilihan emiten, jadi pilihan itu bukan batas atasnya.
  const pilihan = document.querySelector('.th-hp-cari'), diBawah = pilihan && ikon.value.compareDocumentPosition(pilihan) & Node.DOCUMENT_POSITION_FOLLOWING;
  const cari = diBawah ? null : kena('.th-hp-cari'), nav = kena('.mobile-bottom-nav'), T = window.innerHeight;
  return { atas: cari && cari.top < T / 2 ? Math.max(0, cari.bottom) : 0, bawah: nav && nav.top > T / 2 ? Math.min(T, nav.top) : T };
}
function atur() {
  const r = ikon.value?.getBoundingClientRect(), k = kotak.value; if (!r || !k) return;
  const { atas, bawah } = ruang();
  if (!r.width || r.bottom <= atas || r.top >= bawah) return tutup(false);
  const L = document.documentElement.clientWidth, tengah = r.left + r.width / 2, lebar = Math.min(LEBAR, L - 2 * TEPI);
  k.style.width = `${lebar}px`;
  const tinggi = Math.min(TINGGI, k.firstElementChild.scrollHeight + 2), sisaBawah = bawah - r.bottom - TEPI, sisaAtas = r.top - atas - TEPI, naik = sisaBawah < tinggi && sisaAtas > sisaBawah;
  const kiri = Math.max(TEPI, Math.min(tengah - 28, L - TEPI - lebar)), sisa = naik ? sisaAtas : sisaBawah;
  if (sisa < Math.min(tinggi, 150)) {
    // layar sangat pendek (HP dimiringkan): gelembung pindah ke samping tanda serunya
    const kanan = L - r.right - JARAK - TEPI, diKanan = kanan >= r.left - JARAK - TEPI, l = Math.min(LEBAR, Math.max(200, diKanan ? kanan : r.left - JARAK - TEPI)), t = Math.min(tinggi, bawah - atas - 2 * TEPI);
    arah.value = 'samping';
    letak.value = { width: `${l}px`, maxHeight: `${t}px`, left: `${Math.max(TEPI, Math.min(L - TEPI - l, diKanan ? r.right + JARAK : r.left - JARAK - l))}px`, top: `${Math.max(atas + TEPI, Math.min(r.top - 12, bawah - TEPI - t))}px` };
    return;
  }
  arah.value = naik ? 'atas' : 'bawah';
  letak.value = { width: `${lebar}px`, maxHeight: `${Math.min(TINGGI, sisa)}px`, left: `${kiri}px`, '--x': `${Math.max(12, Math.min(lebar - 12, tengah - kiri))}px`, ...(naik ? { bottom: `${window.innerHeight - r.top + 2}px` } : { top: `${r.bottom + 2}px` }) };
}
/** Tepi bawahnya memudar selama masih ada tulisan di bawahnya. */
const cekLanjut = () => { const i = kotak.value?.firstElementChild; lanjut.value = !!i && i.scrollHeight - i.scrollTop - i.clientHeight > 4; };
/** Selama terbuka, posisi tanda serunya diperiksa tiap bingkai: guliran, HP yang diputar, dan halaman yang bergeser karena grafik baru dimuat semuanya diikuti. */
function awasi(dulu) {
  if (!buka.value) return;
  const r = ikon.value?.getBoundingClientRect(), kini = r && [r.left, r.top, window.innerWidth, window.innerHeight].join();
  if (kini !== dulu) atur();
  bingkai = requestAnimationFrame(() => awasi(kini));
}
const didalam = e => kotak.value?.contains(e.target) || ikon.value?.contains(e.target);
// Ketukan di luar menutup, guliran tidak. Tidak memakai click karena iPhone tidak mengirimnya untuk bagian yang bukan tombol.
const turun = e => { tekan = didalam(e) ? null : [e.clientX, e.clientY]; };
const naikJari = e => { if (tekan && Math.hypot(e.clientX - tekan[0], e.clientY - tekan[1]) < 10) tutup(false); tekan = null; };
const batal = () => { tekan = null; };
const papan = e => { if (e.key === 'Escape') { e.stopPropagation(); tutup(); } else if (e.key === 'Tab') tutup(); };
const DENGAR = [['pointerdown', turun], ['pointerup', naikJari], ['pointercancel', batal], ['keydown', papan]];

async function tampilkan() {
  tutupLain?.(false); tutupLain = tutup;
  wadah.value = document.fullscreenElement ?? 'body'; letak.value = { visibility: 'hidden' }; buka.value = true;
  if ('CloseWatcher' in window) { penjaga = new window.CloseWatcher(); penjaga.onclose = () => { penjaga = null; tutup(); }; }
  DENGAR.forEach(([n, f]) => window.addEventListener(n, f, true));
  await nextTick(); awasi(); if (!buka.value) return;
  await nextTick(); if (kotak.value) { kotak.value.firstElementChild.scrollTop = 0; cekLanjut(); kotak.value.focus({ preventScroll: true }); }
}
function tutup(kembali = true) {
  if (!buka.value) return;
  buka.value = false; tekan = null; cancelAnimationFrame(bingkai); if (tutupLain === tutup) tutupLain = null;
  DENGAR.forEach(([n, f]) => window.removeEventListener(n, f, true));
  if (kembali || kotak.value?.contains(document.activeElement)) ikon.value?.focus({ preventScroll: true });
  const p = penjaga; penjaga = null; p?.destroy();
}
onBeforeUnmount(() => tutup(false));
</script>

<template>
  <button ref="ikon" type="button" :class="tombol ? 'legenda' : 'ket-ikon'" aria-haspopup="dialog" :aria-expanded="buka" :aria-controls="`${id}-ket`" :aria-label="tombol ? null : `Keterangan ${nama}`" @click.stop="buka ? tutup() : tampilkan()"><template v-if="tombol">{{ tombol }}</template><span v-else aria-hidden="true">!</span></button>
  <Teleport :to="wadah">
    <div v-show="buka" :id="`${id}-ket`" ref="kotak" class="ket-gelembung" :class="arah" role="dialog" :aria-label="tombol ? `${tombol} ${nama}` : `Keterangan ${nama}`" tabindex="-1" :style="letak">
      <div :id="isi" class="ket-isi" :class="{ lanjut }" @scroll.passive="cekLanjut"><slot /></div>
    </div>
  </Teleport>
</template>

<style>
.ket-ikon{position:relative;display:inline-flex;flex:none;align-items:center;justify-content:center;width:16px;height:16px;margin:0 0 0 7px;padding:0;border:0;background:none;vertical-align:0;cursor:pointer;-webkit-tap-highlight-color:transparent}
.ket-ikon::before{content:'';position:absolute;inset:-10px}
@media(pointer:coarse){.ket-ikon::before{inset:-14px}}
.ket-ikon>span{box-sizing:border-box;width:16px;height:16px;border:1.3px solid var(--text-dim);border-radius:50%;color:var(--text-dim);font:700 10.5px/13.4px var(--font-sans);letter-spacing:0;text-align:center;text-transform:none}
.ket-ikon:hover>span,.ket-ikon[aria-expanded=true]>span{border-color:var(--green);color:var(--green)}
.hero-catatan[hidden]{display:none}.hero-catatan .ket-ikon>span{border-color:var(--amber);color:var(--amber)}
.ket-ikon:focus-visible{outline:0}.ket-ikon:focus-visible>span{outline:2px solid var(--green);outline-offset:2px}
.ket-gelembung{position:fixed;z-index:100001;box-sizing:border-box;display:flex;border:1px solid var(--border);border-radius:6px;background:var(--panel);color:var(--text-dim);box-shadow:0 10px 28px rgba(0,0,0,.32);font-family:var(--font-sans);font-size:11.5px;line-height:1.5;outline:0;text-align:left}
.ket-gelembung::before{content:'';position:absolute;left:calc(var(--x) - 5px);width:9px;height:9px;border:solid var(--border);border-width:1px 0 0 1px;background:var(--panel);transform:rotate(45deg)}
.ket-gelembung.bawah::before{top:-5.5px}.ket-gelembung.atas::before{bottom:-5.5px;transform:rotate(225deg)}.ket-gelembung.samping::before{display:none}
.ket-isi{position:relative;flex:1;min-width:0;padding:10px 12px;overflow-y:auto;overscroll-behavior:contain;border-radius:6px;background:var(--panel);scrollbar-width:thin}
.ket-isi p{margin:0 0 6px;font-size:11.5px;line-height:1.5;color:inherit}.ket-isi>:last-child{margin-bottom:0}
.ket-isi.lanjut{-webkit-mask-image:linear-gradient(#000 calc(100% - 30px),transparent);mask-image:linear-gradient(#000 calc(100% - 30px),transparent)}
.ket-isi b{color:var(--text);font-weight:600}
.ket-isi .kecil{font-size:11px}
</style>
