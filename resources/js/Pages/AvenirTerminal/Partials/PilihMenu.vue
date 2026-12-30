<script setup>
/**
 * Pengganti <select> di Terminal: tombol dengan menu kecil di bawahnya, supaya HP tidak membuka pemilih bawaannya.
 * Perilakunya mengikuti <select>: fokus tetap di tombol, panah, Home, End, Enter, Escape, dan ketik awal kata.
 * `bintang` (kalau diisi) memberi tombol bintang di tiap pilihan; pemakainya yang menyimpan dan mengurutkannya.
 * `pilihan` berisi [nilai, teks]; nilai dikirim apa adanya, dan hanya kalau berubah.
 */
import { computed, nextTick, onBeforeUnmount, ref, useId } from 'vue';

const props = defineProps({ modelValue: { type: [String, Number], default: null }, pilihan: { type: Array, required: true }, nama: { type: String, required: true }, bintang: { type: Array, default: null } });
const emit = defineEmits(['update:modelValue', 'bintang']);

const JARAK = 4, TEPI = 8, TINGGI = 440;
const id = useId(), tombol = ref(null), daftar = ref(null), buka = ref(false), sorot = ref(-1), letak = ref({}), wadah = ref('body');
const terpilih = computed(() => props.pilihan.findIndex(p => String(p[0]) === String(props.modelValue)));
let ketikan = '', jeda = 0, penjaga = null;

function atur() {
  const t = tombol.value?.getBoundingClientRect(), d = daftar.value; if (!t || !d) return;
  const L = document.documentElement.clientWidth, T = window.innerHeight;
  if (t.bottom < 0 || t.top > T) return tutup();
  const isi = Math.min(TINGGI, d.scrollHeight + 2), bawah = T - t.bottom - JARAK - TEPI, atas = t.top - JARAK - TEPI, naik = bawah < isi && atas > bawah;
  const lebar = Math.min(Math.max(t.width, Math.ceil(d.getBoundingClientRect().width)), L - 2 * TEPI);
  letak.value = { minWidth: `${Math.min(t.width, L - 2 * TEPI)}px`, maxHeight: `${Math.max(96, Math.min(TINGGI, naik ? atas : bawah))}px`, left: `${Math.max(TEPI, Math.min(t.left, L - TEPI - lebar))}px`,
    ...(naik ? { bottom: `${T - t.top + JARAK}px` } : { top: `${t.bottom + JARAK}px` }) };
}
const kelihatan = () => nextTick(() => daftar.value?.children[sorot.value]?.scrollIntoView({ block: 'nearest' }));
const ikuti = e => { if (e.target !== daftar.value) atur(); };

async function tampilkan() {
  if (buka.value || !props.pilihan.length) return;
  wadah.value = document.fullscreenElement ?? 'body'; sorot.value = Math.max(0, terpilih.value); letak.value = {}; buka.value = true;
  tombol.value.focus({ preventScroll: true });
  // tombol Kembali di Android menutup menu, bukan meninggalkan halaman
  if ('CloseWatcher' in window) { penjaga = new window.CloseWatcher(); penjaga.onclose = () => { penjaga = null; tutup(); }; }
  window.addEventListener('scroll', ikuti, true); window.addEventListener('resize', atur);
  await nextTick(); atur(); await nextTick();
  const d = daftar.value, o = d?.children[sorot.value]; if (o) d.scrollTop = o.offsetTop - (d.clientHeight - o.offsetHeight) / 2;
}
function tutup() {
  buka.value = false; ketikan = ''; window.removeEventListener('scroll', ikuti, true); window.removeEventListener('resize', atur);
  const p = penjaga; penjaga = null; p?.destroy();
}
function ambil(i) { const p = props.pilihan[i]; tutup(); if (p && i !== terpilih.value) emit('update:modelValue', p[0]); }
const pindah = i => { sorot.value = Math.max(0, Math.min(props.pilihan.length - 1, i)); kelihatan(); };

function cari(huruf) {
  clearTimeout(jeda); jeda = setTimeout(() => { ketikan = ''; }, 600); ketikan += huruf.toLowerCase();
  const n = props.pilihan.length, sama = [...ketikan].every(h => h === ketikan[0]), kata = sama ? ketikan[0] : ketikan, mulai = sorot.value + (sama ? 1 : 0);
  for (let k = 0; k < n; k++) { const i = (mulai + k) % n; if (props.pilihan[i][1].toLowerCase().startsWith(kata)) return pindah(i); }
}
async function tekan(e) {
  if (e.ctrlKey || e.metaKey) return;
  const huruf = e.key.length === 1 && e.key !== ' ' && !e.altKey;
  if (!buka.value) { if (!huruf && !['ArrowDown', 'ArrowUp', 'Enter', ' '].includes(e.key)) return; e.preventDefault(); await tampilkan(); if (huruf) cari(e.key); return; }
  if (e.key === 'Tab') return ambil(sorot.value);
  const langkah = { ArrowDown: 1, ArrowUp: -1, PageDown: 8, PageUp: -8, Home: -Infinity, End: Infinity }[e.key];
  if (e.key === 'ArrowUp' && e.altKey) ambil(sorot.value);
  else if (langkah) pindah(sorot.value + langkah);
  else if (e.key === 'Enter' || (e.key === ' ' && !ketikan)) ambil(sorot.value);
  else if (e.key === 'Escape') { e.stopPropagation(); tutup(); }
  else if (huruf || e.key === ' ') cari(e.key);
  else return;
  e.preventDefault();
}
onBeforeUnmount(() => { clearTimeout(jeda); tutup(); });
</script>

<template>
  <button ref="tombol" type="button" class="pilih" role="combobox" aria-haspopup="listbox" :aria-label="nama" :aria-expanded="buka" :aria-controls="buka ? `${id}-daftar` : null" :aria-activedescendant="buka ? `${id}-${sorot}` : null" @click="buka ? tutup() : tampilkan()" @keydown="tekan" @blur="tutup">
    <span>{{ pilihan[terpilih]?.[1] ?? '' }}</span>
    <Teleport v-if="buka" :to="wadah">
      <div class="pilih-latar" @mousedown.prevent @click.stop="tutup"></div>
      <ul :id="`${id}-daftar`" ref="daftar" class="pilih-daftar" role="listbox" :aria-label="nama" :style="letak" @mousedown.prevent>
        <li v-for="([v, t], i) in pilihan" :id="`${id}-${i}`" :key="v" role="option" :aria-selected="i === terpilih" :class="{ sorot: i === sorot }" @click.stop="ambil(i)" @mousemove="sorot = i">{{ t }}<button v-if="bintang" type="button" tabindex="-1" class="pilih-bintang" :aria-pressed="bintang.includes(v)" :aria-label="`Favoritkan ${t}`" @click.stop="emit('bintang', v)"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3.500l2.600 5.400 5.900.8-4.300 4.100 1 5.900-5.200-2.800-5.200 2.800 1-5.900-4.300-4.100 5.900-.8z" /></svg></button></li>
      </ul>
    </Teleport>
  </button>
</template>

<style>
.pilih{display:inline-flex;align-items:center;gap:8px;min-width:0;text-align:left;cursor:pointer}
.pilih>span{flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.pilih::after{content:'';flex:none;width:6px;height:6px;margin:-3px 2px 0 0;border:solid currentColor;border-width:0 1.5px 1.5px 0;transform:rotate(45deg);opacity:.7}
.pilih[aria-expanded=true]::after{margin-top:3px;transform:rotate(225deg)}
.pilih-latar{position:fixed;inset:0;z-index:100000}
.pilih-daftar{position:fixed;z-index:100001;box-sizing:border-box;width:max-content;max-width:calc(100vw - 16px);margin:0;padding:4px;overflow-y:auto;overscroll-behavior:contain;list-style:none;border:1px solid var(--border);border-radius:4px;background:var(--panel);color:var(--text);box-shadow:0 10px 28px rgba(0,0,0,.28);font-family:var(--font-sans);font-size:12px;scrollbar-width:thin}
.pilih-daftar li{position:relative;padding:7px 28px 7px 10px;border-radius:3px;line-height:18px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;cursor:pointer;-webkit-tap-highlight-color:transparent}
.pilih-daftar li.sorot{background:var(--panel-alt)}
.pilih-daftar li[aria-selected=true]{color:var(--green);font-weight:600}
.pilih-daftar li[aria-selected=true]::after{content:'';position:absolute;right:12px;top:50%;width:4px;height:8px;margin-top:-6px;border:solid currentColor;border-width:0 1.8px 1.8px 0;transform:rotate(45deg)}
.pilih-daftar li:has(.pilih-bintang){padding-right:64px}.pilih-bintang{position:absolute;right:28px;top:0;bottom:0;display:flex;align-items:center;justify-content:center;width:32px;padding:0;border:0;background:none;color:var(--text-dim);cursor:pointer}
.pilih-bintang svg{width:15px;height:15px;fill:none;stroke:currentColor;stroke-width:1.7;stroke-linejoin:round}.pilih-bintang[aria-pressed=true]{color:#e0a940}.pilih-bintang[aria-pressed=true] svg{fill:currentColor}
@media(pointer:coarse){.pilih-daftar{font-size:13px}.pilih-daftar li{padding-top:10px;padding-bottom:10px}}
</style>
