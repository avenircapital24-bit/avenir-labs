/**
 * Favorit alat gambar, jenis grafik, dan indikator, tersimpan di akun. Salinan di perangkat dipakai supaya langsung tampil,
 * lalu diganti simpanan akun begitu datang. Bintang yang ditekan sebelum itu ditambahkan ke simpanan akun, bukan menimpanya.
 */
export const JENIS_FAVORIT = ['alat', 'jenis', 'indikator'];
export const ALAMAT_FAVORIT = '/api/terminal/chart-favorit';
const LAMA = ['avGrafik.bintang.v1', 'avInd.fav'];   // simpanan per perangkat sebelum favorit ikut akun
const daftar = v => (Array.isArray(v) ? [...new Set(v.filter(x => typeof x === 'string' && /^[a-z0-9_-]{1,20}$/i.test(x)))].slice(0, 100) : []);
const rapikan = x => Object.fromEntries(JENIS_FAVORIT.map(k => [k, daftar(x?.[k])]));

/** `isi` boleh objek reaktif: isinya diubah di tempat. `minta(metode, isi)` mengembalikan favorit akun, null kalau belum pernah disimpan, dan gagal kalau server menolak. */
export function buatFavorit({ isi, gudang, minta, ubah = () => {}, jeda = (f, ms) => setTimeout(f, ms) }) {
  let akun, generasi = 0, siap = false, memuat = null, antre = [], kirim = null, kotor = false, coba = 0;
  const kunci = () => `avGrafik.favorit.v1:${akun ?? 'tamu'}`;
  const ambil = k => { try { return JSON.parse(gudang()?.getItem(k) ?? 'null'); } catch { return null; } };
  const catat = () => { try { gudang()?.setItem(kunci(), JSON.stringify(isi)); } catch { /* penyimpanan ditutup peramban */ } };
  const pasang = x => { const b = rapikan(x); JENIS_FAVORIT.forEach(k => { isi[k] = b[k]; }); ubah(); };
  const terapkan = (x, [k, v, ada]) => ({ ...x, [k]: ada ? daftar([...x[k], v]) : x[k].filter(y => y !== v) });
  const lama = () => { const g = ambil(LAMA[0]), x = rapikan({ alat: g?.alat, jenis: g?.jenis, indikator: ambil(LAMA[1]) }); return JENIS_FAVORIT.some(k => x[k].length) ? x : null; };

  function muat() {
    if (siap || memuat || akun == null) return memuat ?? Promise.resolve();
    const g = generasi;
    memuat = minta('GET').then(x => {
      if (g !== generasi) return; siap = true; coba = 0;
      // akun yang belum punya simpanan mulai dari favorit di perangkat ini, sekali saja
      const bawaan = x ? null : lama(), dasar = rapikan(x ?? bawaan); if (bawaan) kotor = true;
      if (antre.length) kotor = true; pasang(antre.reduce(terapkan, dasar)); antre = []; catat(); simpan();
    }).catch(() => { if (g === generasi && coba < 3) { coba += 1; jeda(() => { if (g === generasi) { memuat = null; muat(); } }, 4000 * coba); } }).finally(() => { if (g === generasi && siap) memuat = null; });
    return memuat;
  }
  /** Satu kiriman pada satu waktu, supaya yang lama tidak pernah datang sesudah yang baru. */
  function simpan() {
    if (!siap || !kotor || kirim) return; kotor = false; const g = generasi;
    kirim = minta('PUT', rapikan(isi)).then(() => { if (g === generasi) coba = 0; }, () => { if (g !== generasi) return; kotor = true; if (coba < 3) { coba += 1; jeda(() => { if (g === generasi) simpan(); }, 4000 * coba); } })
      .finally(() => { if (g !== generasi) return; kirim = null; if (kotor && !coba) simpan(); });
  }
  return {
    /** Dipanggil sekali per akun. Tamu hanya memakai simpanan perangkat. */
    mulai(id) { if (akun === id && generasi) return; akun = id ?? null; generasi += 1; siap = false; memuat = null; kirim = null; antre = []; kotor = false; coba = 0; pasang(ambil(kunci()) ?? (akun == null ? lama() : null)); muat(); },
    tukar(k, v) {
      const ada = !isi[k].includes(v); pasang(terapkan(rapikan(isi), [k, v, ada])); catat(); if (akun == null) return ada;
      if (siap) { kotor = true; coba = 0; simpan(); } else { antre.push([k, v, ada]); if (!memuat || coba >= 3) { memuat = null; coba = 0; muat(); } } return ada;
    },
  };
}
