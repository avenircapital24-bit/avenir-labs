<script setup>
/**
 * Dialog pengaturan grafik, dipakai Technical dan Smart Money. Di HP satu layar penuh: daftar bagian, lalu isinya dengan contoh grafik di atas.
 * Di layar lebar satu jendela yang bisa digeser, dengan grafik aslinya tetap terlihat. Tiap perubahan langsung tampak;
 * Batal mengembalikan semuanya, Oke menyimpannya. `atur` dari `pakaiTampilan`.
 */
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import { BAGIAN, DAFTAR, TEMPLAT_MAKS, bacaTemplat, barisTampil, bawaan, hapusTemplat, simpanTemplat } from '@/terminal/grafik/pengaturan.mjs';
import Keterangan from '../Keterangan.vue';
import PilihMenu from '../PilihMenu.vue';
import BarisStatus from './BarisStatus.vue';
import Ikon from './Ikon.vue';
import PilihWarna from './PilihWarna.vue';

const props = defineProps({ atur: { type: Object, required: true }, bagan: { type: Function, required: true }, ciri: { type: Object, required: true }, status: { type: Object, default: null }, gaya: { type: Object, default: () => ({}) } });
const NAMA = { naik: 'naik', turun: 'turun', tepiNaik: 'garis tepi naik', tepiTurun: 'garis tepi turun', sumbuNaik: 'sumbu naik', sumbuTurun: 'sumbu turun', volNaik: 'volume naik', volTurun: 'volume turun', garis: 'garis harga', latar: 'latar', latar2: 'latar bawah', tegak: 'garis bantu tegak', datar: 'garis bantu datar', pemisah: 'garis antarpanel', silang: 'crosshair', airmark: 'watermark', teks: 'tulisan skala', skala: 'garis skala' };
const { atur } = props, { tampil, skala } = atur, wadah = document.fullscreenElement ?? 'body', dulu = document.activeElement;
const hp = ref(window.innerWidth <= 768), bagian = ref(hp.value ? null : 'simbol'), papanWarna = ref(null), akar = ref(null), isi = ref(null), contoh = ref(null), geser = reactive({ x: 0, y: 0 });
const menu = reactive({ buka: false, menamai: false, nama: '', daftar: bacaTemplat(atur.akun), hapus: null, galat: '' }), isianNama = ref(null);
const ciri = computed(() => ({ ...props.ciri, tampil })), kini = computed(() => BAGIAN.find(b => b.k === bagian.value)), baris = computed(() => (kini.value ? barisTampil(kini.value.isi, ciri.value) : []));
const warnaBaris = b => [...(b.warna ?? []), ...(b.warnaLagi?.(ciri.value) ?? [])];
let cermin = null, penjaga = null;

const nilai = b => (b.s ? skala[b.s] : tampil[b.k]);
const pasang = (b, v) => { if (b.s) atur.ubahSkala(b.s, v); else tampil[b.k] = v; };
const bukaBagian = k => { bagian.value = k; papanWarna.value = null; nextTick(() => { if (isi.value) isi.value.scrollTop = 0; }); };

/* ---------- titik tiga: bawaan dan templat ---------- */
function kembalikan() { atur.ganti(bawaan()); ['persen', 'log', 'rasio'].forEach(k => { if (skala[k]) atur.ubahSkala(k, false); }); if (!skala.otomatis) atur.ubahSkala('otomatis', true); tutupMenu(); }
function tutupMenu() { Object.assign(menu, { buka: false, menamai: false, nama: '', hapus: null, galat: '' }); }
async function namai() { menu.menamai = true; menu.galat = ''; await nextTick(); isianNama.value?.focus(); }
function simpanBaru() {
  if (!menu.nama.trim()) return; const d = simpanTemplat(atur.akun, menu.nama, tampil);
  if (d) { menu.daftar = d; menu.menamai = false; menu.nama = ''; } else menu.galat = menu.daftar.length >= TEMPLAT_MAKS ? `Paling banyak ${TEMPLAT_MAKS} templat.` : 'Templat tidak bisa disimpan di peramban ini.';
}
function buang(n) { if (menu.hapus !== n) { menu.hapus = n; return; } menu.daftar = hapusTemplat(atur.akun, n); menu.hapus = null; }

/* ---------- menutup ---------- */
/** Escape dan tombol Kembali di Android mundur satu langkah; dari daftar bagian berarti batal. */
function mundur() { if (menu.buka) tutupMenu(); else if (papanWarna.value) papanWarna.value = null; else if (hp.value && bagian.value) bukaBagian(null); else atur.batal(); }
function jaga() { if (!('CloseWatcher' in window)) return; penjaga = new window.CloseWatcher(); penjaga.onclose = () => { penjaga = null; mundur(); if (atur.buka.value) jaga(); }; }
function papan(e) {
  e.stopPropagation(); if (e.key === 'Escape') { e.preventDefault(); return mundur(); }
  if (e.key !== 'Tab') return; const d = [...akar.value.querySelectorAll('button:not(:disabled),input,[tabindex="0"]')].filter(x => x.offsetParent), i = d.indexOf(document.activeElement);
  if (e.shiftKey ? i <= 0 : i === d.length - 1) { e.preventDefault(); d.at(e.shiftKey ? -1 : 0)?.focus(); }
}
function tarik(e) {
  if (hp.value || e.button || e.target.closest('button')) return; const { x, y } = geser, r = akar.value.getBoundingClientRect(), t = e.currentTarget; t.setPointerCapture(e.pointerId);
  const gerak = q => { geser.x = x + Math.max(-r.left - r.width + 120, Math.min(innerWidth - r.left - 120, q.clientX - e.clientX)); geser.y = y + Math.max(-r.top, Math.min(innerHeight - r.top - 48, q.clientY - e.clientY)); };
  t.addEventListener('pointermove', gerak); t.addEventListener('pointerup', () => t.removeEventListener('pointermove', gerak), { once: true });
}

/* ---------- contoh grafik di HP ---------- */
watch([() => hp.value && bagian.value, contoh], () => { if (contoh.value && !cermin) cermin = props.bagan()?.cermin(contoh.value, () => ['skala', 'kanvas'].includes(bagian.value)); else if (!contoh.value && cermin) { cermin.destroy(); cermin = null; } }, { flush: 'post' });
watch([tampil, skala], () => cermin?.segar(), { deep: true, flush: 'post' });
const ukur = () => { const v = window.innerWidth <= 768; if (v === hp.value) return; hp.value = v; geser.x = geser.y = 0; if (!v && !bagian.value) bagian.value = 'simbol'; };

onMounted(() => { window.addEventListener('resize', ukur); document.documentElement.classList.add('pg-buka'); jaga(); akar.value.focus({ preventScroll: true }); });
onBeforeUnmount(() => { window.removeEventListener('resize', ukur); document.documentElement.classList.remove('pg-buka'); cermin?.destroy(); const p = penjaga; penjaga = null; p?.destroy(); if (dulu?.isConnected) dulu.focus({ preventScroll: true }); });
</script>

<template>
  <Teleport :to="wadah">
    <div class="pg" :class="{ hp }" @keydown="papan">
      <section ref="akar" class="pg-kotak" role="dialog" aria-modal="true" aria-label="Pengaturan grafik" tabindex="-1" :style="hp ? null : { transform: `translate(${geser.x}px, ${geser.y}px)` }">
        <div class="pg-atas" @pointerdown="tarik">
          <button v-if="hp && kini" type="button" class="pg-ik" aria-label="Kembali" @click="bukaBagian(null)"><Ikon n="kiri" /></button>
          <h2>{{ hp && kini ? kini.nama : 'Pengaturan' }}</h2>
          <button type="button" class="pg-ik" aria-label="Tutup tanpa menyimpan" @click="atur.batal()"><Ikon n="silang" /></button>
        </div>

        <div class="pg-badan">
          <div v-if="!hp || !kini" class="pg-bagian" role="group" aria-label="Bagian pengaturan">
            <button v-for="b in BAGIAN" :key="b.k" type="button" :class="{ on: !hp && b.k === bagian }" :aria-current="!hp && b.k === bagian ? 'true' : null" @click="bukaBagian(b.k)"><Ikon :n="b.ikon" /><span>{{ b.nama }}</span><Ikon v-if="hp" class="ujung" n="kanan" /></button>
          </div>
          <div v-if="kini" class="pg-kanan">
            <div v-if="hp" class="pg-contoh gt-wadah" :style="gaya" aria-hidden="true"><canvas ref="contoh"></canvas><div v-if="status" class="gt-leg" :style="{ left: `${status.kiri + 6}px` }"><BarisStatus v-bind="status.isi" :tampil="tampil" /><div v-for="x in bagian === 'baris' ? status.ind : []" :key="x.nama" class="gt-ind"><span class="gt-nm">{{ [tampil.judul && x.nama, tampil.isian && x.isian].filter(Boolean).join(' ') }}</span><span v-if="tampil.nilai" class="gt-nl"><b v-for="([v, w], k) in x.nilai" :key="k" :style="w ? { color: w } : null">{{ v }}</b></span></div></div></div>
            <div ref="isi" class="pg-isi">
              <template v-for="b in baris" :key="b.judul ? `judul ${b.judul}` : b.t">
                <h3 v-if="b.judul">{{ b.judul }}</h3>
                <div v-else class="pg-baris" :class="{ diam: b.jenis === 'saklar' && b.warna && !nilai(b) }">
                  <component :is="b.jenis === 'saklar' ? 'button' : 'div'" class="pg-nama" v-bind="b.jenis === 'saklar' ? { type: 'button', tabindex: -1, 'aria-hidden': true } : {}" @click="b.jenis === 'saklar' && pasang(b, !nilai(b))">{{ b.t }}</component>
                  <Keterangan v-if="b.ket" :nama="b.t"><p>{{ b.ket }}</p></Keterangan>
                  <span class="pg-sela"></span>
                  <button v-for="w in warnaBaris(b)" :key="w" type="button" class="pg-warna" :class="{ buka: papanWarna === w }" :aria-label="`Warna ${NAMA[w]}`" :aria-expanded="papanWarna === w" @click="papanWarna = papanWarna === w ? null : w"><i :style="{ background: atur.warna(w) }"></i></button>
                  <button v-if="b.jenis === 'saklar'" type="button" class="pg-saklar" role="switch" :aria-checked="!!nilai(b)" :aria-label="b.t" @click="pasang(b, !nilai(b))"><i></i></button>
                  <PilihMenu v-else-if="b.jenis === 'pilih'" class="pg-pilih" :nama="b.t" :model-value="nilai(b)" :pilihan="DAFTAR[b.k]" @update:model-value="v => pasang(b, v)" />
                  <label v-else-if="b.jenis === 'geser'" class="pg-geser"><input type="range" min="0" max="100" step="5" :value="nilai(b)" :aria-label="b.t" @input="pasang(b, +$event.target.value)"><output>{{ nilai(b) }}%</output></label>
                  <PilihWarna v-if="warnaBaris(b).includes(papanWarna)" :nama="NAMA[papanWarna]" :warna="atur.warna(papanWarna)" :diganti="atur.diganti(papanWarna)" @ganti="w => atur.gantiWarna(papanWarna, w)" />
                </div>
              </template>
            </div>
          </div>
        </div>

        <div class="pg-kaki">
          <button type="button" class="pg-ik" aria-label="Bawaan dan templat" aria-haspopup="true" :aria-expanded="menu.buka" @click="menu.buka ? tutupMenu() : (menu.buka = true)"><Ikon n="titik" /></button>
          <span class="pg-sela"></span>
          <button type="button" class="pg-tombol" @click="atur.batal()">Batal</button>
          <button type="button" class="pg-tombol oke" @click="atur.setuju()">Oke</button>
          <template v-if="menu.buka">
            <div class="pg-tabir" @click="tutupMenu"></div>
            <div class="pg-menu" role="group" aria-label="Bawaan dan templat">
              <button type="button" @click="kembalikan"><Ikon n="ulang" />Kembalikan ke bawaan</button>
              <button v-if="!menu.menamai" type="button" @click="namai"><Ikon n="tambah" />Simpan sebagai templat</button>
              <form v-else @submit.prevent="simpanBaru"><input ref="isianNama" v-model="menu.nama" type="text" maxlength="30" placeholder="Nama templat" aria-label="Nama templat"><button type="submit" :disabled="!menu.nama.trim()">Simpan</button></form>
              <p v-if="menu.galat" role="alert">{{ menu.galat }}</p>
              <template v-if="menu.daftar.length">
                <h4>Terapkan templat</h4>
                <div class="pg-templat"><div v-for="x in menu.daftar" :key="x.nama"><button type="button" @click="atur.ganti(x.isi); tutupMenu()">{{ x.nama }}</button><button type="button" class="buang" :class="{ yakin: menu.hapus === x.nama }" :aria-label="`Hapus templat ${x.nama}`" @click="buang(x.nama)"><template v-if="menu.hapus === x.nama">Hapus?</template><Ikon v-else n="hapus" /></button></div></div>
              </template>
            </div>
          </template>
        </div>
      </section>
    </div>
  </Teleport>
</template>
