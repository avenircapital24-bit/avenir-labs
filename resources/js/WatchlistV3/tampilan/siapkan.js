// Dibuka saat data Watchlist belum pernah disusun di server ini: memintanya disusun, menunggu, lalu membuka halamannya.
import './gaya.css';
import axios from 'axios';
import { esc } from '../format.js';

const JEDA = 4000;

/** @param muat dipanggil sesudah datanya siap @returns fungsi untuk melepas halaman */
export function siapkan(akar, { http = axios, muat = () => location.reload(), jeda = JEDA } = {}) {
  let waktu, lepas = false, meminta = false, status = null;
  const tulis = (judul, isi, tombol = false) => {
    akar.innerHTML = `<header class="wl-kepala"><div><h1>Watchlist</h1><p>Screener harian, portofolio Avenir Picks, serta tesis dan forecast teknikal.</p></div></header>
      <div class="wl-kosong" role="status"><b>${esc(judul)}</b>${isi.map(t => `<p>${esc(t)}</p>`).join('')}</div>
      <p class="wl-tengah">${tombol ? '<button type="button" class="wl-tombol" data-ulang>Coba lagi</button> ' : ''}<a class="wl-tombol" href="?lama=1">Buka halaman lama</a></p>`;
    akar.querySelector('[data-ulang]')?.addEventListener('click', minta);
  };
  const tunggu = () => tulis('Data Watchlist sedang disusun dari database.', ['Halaman ini terbuka sendiri begitu selesai.']);
  function gagal(g) {
    const kode = g?.kode || (status ? `HTTP ${status}` : 'tanpa jawaban');
    tulis('Data Watchlist belum berhasil disusun.', [`Kode: ${kode}`, ...(g?.pesan ? [g.pesan] : [])], true);
  }

  // Penyusunan berjalan di dalam permintaan ini. Kalau koneksinya putus di tengah jalan, server tetap melanjutkan dan cek() yang mengabari.
  async function minta() {
    if (meminta) return;
    meminta = true; status = null; tunggu(); clearTimeout(waktu); waktu = setTimeout(cek, jeda);
    let data = null;
    try { ({ data } = await http.post('/api/watchlist/v3/susun', {}, { headers: { Accept: 'application/json' }, timeout: 600000 })); } catch (e) { status = e?.response?.status ?? null; }
    meminta = false;
    if (lepas) return;
    clearTimeout(waktu);
    if (data && baca(data)) return;
    waktu = setTimeout(cek, data ? 0 : jeda);
  }
  /** @returns true bila sudah ada kepastian */
  function baca(k) {
    if (k.siap) { muat(); return true; }
    if (!k.berjalan && !meminta) { gagal(k.gagal); return true; }
    return false;
  }
  async function cek() {
    let k = null;
    try { ({ data: k } = await http.get('/api/watchlist/v3/keadaan', { headers: { Accept: 'application/json' }, timeout: 20000 })); } catch (e) { const s = e?.response?.status; if (s === 401 || s === 403 || s === 419) { status = s; if (!lepas) gagal(null); return; } }
    if (lepas || (k && baca(k))) return;
    clearTimeout(waktu); waktu = setTimeout(cek, jeda);
  }

  minta();
  return () => { lepas = true; clearTimeout(waktu); akar.innerHTML = ''; };
}
