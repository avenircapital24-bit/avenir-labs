import { nextTick, onBeforeUnmount, onMounted, reactive, ref } from 'vue';
import { KELOMPOK } from '@/terminal/grafik/gambar.mjs';

/**
 * Keadaan alat lukis satu grafik, dipakai Technical dan Smart Money. `bagan()` mesin grafiknya (boleh belum ada),
 * `atur` pilihan yang diingat (magnet, tetap), `lebar()` lebar kanvas tanpa sumbu harganya.
 */
export function pakaiLukis({ bagan, atur, simpan, lebar }) {
  const l = reactive({
    alat: null, buka: null, hapus: false, pilih: null, mundur: false, maju: false, kunci: false, sembunyi: false, teks: null, sambung: 0, umum: 'trend', atur,
    terakhir: Object.fromEntries(KELOMPOK.map(([k, d]) => [k, d[0]])),
    lepasAlat() { l.alat = null; bagan()?.setTool(null); },
    pakai(k, kelompok) { l.buka = null; if (kelompok) { l.terakhir[kelompok] = k; l.umum = k; } l.alat = l.alat === k ? null : k; if (l.alat && l.sembunyi) l.tukarSembunyi(); bagan()?.setTool(l.alat); },
    tukar(k) { atur[k] = !atur[k]; simpan(); bagan()?.setOpsi({ magnet: atur.magnet, tetap: atur.tetap }); },
    tukarKunci() { l.kunci = !l.kunci; bagan()?.setOpsi({ kunci: l.kunci }); },
    tukarSembunyi() { l.sembunyi = !l.sembunyi; bagan()?.setOpsi({ sembunyi: l.sembunyi }); },
    bersihkan(k) { l.hapus = false; if (k !== 'ind') bagan()?.clearDraws(); if (k !== 'gambar') bagan()?.clearInds(); },
    selesaiSambung() { bagan()?.selesaiSambung(); },
    ubah(o) { bagan()?.ubahPilihan(o); },
    hapusPilihan() { bagan()?.deleteSelected(); },
    mintaTeks: (q, awal = '') => new Promise(selesai => { l.teks = { x: Math.min(q.x, lebar() - 190), y: q.y, isi: awal, selesai }; }),
    tutupTeks(jadi) { const t = l.teks; if (!t) return; l.teks = null; t.selesai(jadi ? t.isi : null); },
    async ubahTeks() { const isi = await l.mintaTeks({ x: 40, y: 60 }, l.pilih.text); if (isi?.trim()) bagan()?.ubahPilihan({ text: isi.trim().slice(0, 200) }); },
    tutupMenu() { l.buka = null; l.hapus = false; },
  });
  /** Kabar dari mesin grafik; digabung ke opsi `buatBagan`. */
  const kabar = { mintaTeks: l.mintaTeks, onPilih: p => { l.pilih = p; }, onAlat: k => { l.alat = k; }, onSambung: n => { l.sambung = n; }, onRiwayat: (m, j) => { l.mundur = m; l.maju = j; } };
  return { l, kabar };
}

/** Layar penuh untuk satu grafik. Seluruh halaman yang masuk layar penuh, bukan kartunya, supaya menu dan dialog tetap tampak di atasnya. */
export function pakaiPenuh({ sesudah, bolehKeluar = () => true }) {
  const penuh = ref(false);
  async function layarPenuh(v = !penuh.value) {
    if (penuh.value === v) return; penuh.value = v; document.documentElement.classList.toggle('gt-penuh', v);
    try { if (v) await document.documentElement.requestFullscreen?.({ navigationUI: 'hide' }); else if (document.fullscreenElement) await document.exitFullscreen(); } catch { /* iPhone: cukup menutupi halaman */ }
    await nextTick(); sesudah?.();
  }
  const keluar = () => { if (!document.fullscreenElement) layarPenuh(false); }, papan = e => { if (e.key === 'Escape' && penuh.value && bolehKeluar(e)) layarPenuh(false); };
  onMounted(() => { document.addEventListener('fullscreenchange', keluar); window.addEventListener('keydown', papan); });
  onBeforeUnmount(() => { document.removeEventListener('fullscreenchange', keluar); window.removeEventListener('keydown', papan); layarPenuh(false); });
  return { penuh, layarPenuh };
}
