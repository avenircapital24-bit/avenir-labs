import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { bacaTampilan, rapikan, simpanTampilan, warnaBerlaku } from '@/terminal/grafik/pengaturan.mjs';

/** Satu pengaturan tampilan untuk grafik Technical dan Smart Money, disimpan per akun di perangkat ini. */
let akunKini, tampil = null;
const terang = ref(false);
const lihatTema = () => { terang.value = document.documentElement.dataset.theme === 'light'; };

export function pasangTampil(t) { Object.assign(tampil, rapikan(t)); }

/**
 * `bagan()` mesin grafiknya (boleh belum ada). `skala` keadaan skala grafik itu { log, persen, otomatis, rasio }, dan
 * `ubahSkala(k, v)` cara mengubahnya. `sesudahSimpan` dipanggil saat pengaturannya disetujui.
 */
export function pakaiTampilan({ bagan, skala, ubahSkala, sesudahSimpan }) {
  const akun = usePage().props.auth?.user?.id ?? null;
  if (!tampil || akun !== akunKini) { akunKini = akun; tampil = reactive(bacaTampilan(akun)); }
  const buka = ref(false); let awal = null, awalSkala = null, tema = null;
  watch(tampil, t => bagan()?.setTampil(t), { deep: true });
  onMounted(() => { lihatTema(); tema = new MutationObserver(lihatTema); tema.observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] }); });
  onBeforeUnmount(() => { if (buka.value) d.batal(); tema?.disconnect(); });
  const d = {
    buka, akun, tampil, terang, skala, ubahSkala,
    mulai() { const B = bagan(); if (!B || buka.value) return; awal = JSON.stringify(tampil); awalSkala = { grafik: B.ambilSkala(), pilihan: { ...skala } }; buka.value = true; },
    /** Kembali persis seperti sebelum dialognya dibuka, termasuk rentang dan skala di layar. */
    batal() { buka.value = false; pasangTampil(JSON.parse(awal)); Object.assign(skala, awalSkala.pilihan); const B = bagan(); if (B) { B.setTampil(tampil); B.pasangSkala(awalSkala.grafik); } },
    setuju() { buka.value = false; simpanTampilan(akun, tampil); sesudahSimpan(); },
    ganti: pasangTampil,
    warna: k => warnaBerlaku(window.getTerminalChartTheme(), tampil, terang.value, k),
    gantiWarna(k, w) { const x = tampil.warna[terang.value ? 'terang' : 'gelap']; if (w == null) delete x[k]; else x[k] = w; },
    diganti: k => tampil.warna[terang.value ? 'terang' : 'gelap'][k] != null,
  };
  /** Gaya yang diturunkan ke tulisan HTML di atas kanvas: warna naik dan turun, latar, dan kepekatannya. */
  const gaya = computed(() => {
    const w = tampil.warna[terang.value ? 'terang' : 'gelap'], g = {};
    if (w.naik) g['--gt-naik'] = w.naik; if (w.turun) g['--gt-turun'] = w.turun; if (w.latar) g['--gt'] = w.latar;
    if (tampil.latarTulisan) g['--gt-alas'] = `${tampil.latarTulisan}%`; return g;
  });
  return { atur: d, tampil, gaya };
}
