// Halaman Technical Labs: lima tab, satu dialog, dan pengambilan data per tab saat dibuka.
import './gaya.css';
import axios from 'axios';
import { esc, tglPanjang } from '../format.js';
import { buatAi } from './ai.js';
import { kosong, salin } from './alat.js';
import { pasangDropdown } from './dropdown.js';
import { buatInvesting } from './investing.js';
import { buatPicks } from './picks.js';
import { buatTesisTab } from './tesis.js';
import { buatTrading } from './trading.js';

const TAB = [['trading', 'Trading', 'trading', buatTrading], ['investing', 'Investing', 'investing', buatInvesting], ['ai', 'AI Screener', 'ai-screener', buatAi], ['picks', 'Avenir Picks', 'avenir-picks', buatPicks], ['tesis', 'Tesis & Forecast', 'tesis-forecast', buatTesisTab]];

/** @param opsi { meta, tesisSegera, analisAi } dari server @returns fungsi untuk melepas halaman */
export function pasang(akar, opsi) {
  // Tanpa akses, server mengalihkan ke halaman langganan (HTML), jadi jawaban yang bukan JSON dibaca sebagai akses ditolak.
  const simpan = new Map(), http = axios.create({ headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
  const ambil = jalur => { if (!simpan.has(jalur)) simpan.set(jalur, http.get('/api/watchlist/v3/' + jalur, { params: { v: opsi.meta.versi }, timeout: 45000 }).then(r => { if (typeof r.data !== 'object') throw { response: { status: 403 } }; return r.data; }).catch(e => { simpan.delete(jalur); throw e; })); return simpan.get(jalur); };

  akar.innerHTML = `<header class="wl-kepala"><div><h1>Technical Labs</h1><p>Screener harian, portofolio simulasi Avenir Picks, serta tesis dan forecast teknikal.</p></div><div><p>Data penutupan <b>${tglPanjang(opsi.meta.as_of)}</b></p><div class="wl-aksi"><button type="button" class="wl-tombol" data-bagikan>Bagikan</button><button type="button" class="wl-tombol" data-cetak>Cetak</button></div></div></header>
    <div class="wl-tab" role="tablist" aria-label="Bagian Technical Labs">${TAB.map(([id, nama]) => `<button type="button" role="tab" id="wl-tab-${id}" aria-controls="wl-isi-${id}" data-tab="${id}">${esc(nama).replace(' &amp; Forecast', '<span> &amp; Forecast</span>')}${id === 'tesis' && opsi.tesisSegera ? ' <small>segera</small>' : ''}</button>`).join('')}</div>
    ${TAB.map(([id]) => `<section role="tabpanel" id="wl-isi-${id}" aria-labelledby="wl-tab-${id}" class="wl-panel" hidden></section>`).join('')}
    <dialog class="wl-dialog" aria-label="Rincian"></dialog><div class="wl-kabar" role="status" hidden></div>`;
  const dlg = akar.querySelector('dialog'), kabarEl = akar.querySelector('.wl-kabar');
  const lepasDropdown = pasangDropdown(akar);
  let waktu;

  const ctx = {
    ...opsi, ambil, http, saham: k => ambil('saham/' + k),
    /** Pola harga dari Terminal. Kalau belum ada, tab lain tetap jalan tanpa pola. */
    pola: () => ambil('data/pola').catch(() => null),
    dialog(isi) {
      if (dlg.open) dlg.close();
      dlg.innerHTML = `<button type="button" class="wl-tutup" data-tutup aria-label="Tutup">×</button><div class="wl-isi">${isi}</div>`;
      dlg.showModal(); dlg.scrollTop = 0;
      return Object.assign(dlg.querySelector('.wl-isi'), { close: () => dlg.close() });
    },
    kabar(teks) { kabarEl.textContent = teks; kabarEl.hidden = false; clearTimeout(waktu); waktu = setTimeout(() => { kabarEl.hidden = true; }, 3500); },
    keAtas() { akar.scrollIntoView({ block: 'start', behavior: 'smooth' }); },
    /** Menjalankan pemuatan ulang isi tab, dengan pesan galat yang bisa dicoba lagi. */
    async jaga(host, kerja) {
      host.setAttribute('aria-busy', 'true');
      try { await kerja(); } catch (e) { galat(host, e, () => ctx.jaga(host, kerja)); }
      host.removeAttribute('aria-busy');
    },
  };
  function galat(host, e, ulang) {
    const s = e?.response?.status, pesan = s === 401 || s === 419 ? ['Sesi Anda sudah berakhir.', 'Muat ulang halaman, lalu masuk lagi.'] : s === 403 ? ['Bagian ini tidak termasuk dalam paket Anda.', ''] : s === 404 ? ['Data baru saja diperbarui.', 'Muat ulang halaman untuk membuka data terbaru.'] : s === 429 ? ['Terlalu banyak permintaan dalam waktu singkat.', 'Tunggu sebentar, lalu coba lagi.'] : s >= 500 ? ['Server sedang bermasalah.', 'Ini bukan dari koneksi Anda. Coba lagi beberapa menit lagi.'] : ['Data belum bisa dimuat.', 'Periksa koneksi Anda, lalu coba lagi.'];
    if (!s) console.error(e);
    host.innerHTML = kosong(...pesan) + '<p class="wl-tengah"><button type="button" class="wl-tombol">Coba lagi</button></p>';
    host.querySelector('button').onclick = ev => { ev.stopPropagation(); ulang(); };
  }

  const tab = Object.fromEntries(TAB.map(([id, , , buat]) => [id, buat(ctx)]));
  async function buka(id, tulis = true) {
    if (dlg.open) dlg.close();
    akar.querySelectorAll('[role=tab]').forEach(b => { const on = b.dataset.tab === id; b.setAttribute('aria-selected', String(on)); b.tabIndex = on ? 0 : -1; if (on && tulis) b.scrollIntoView?.({ block: 'nearest', inline: 'nearest' }); });
    for (const [t] of TAB) akar.querySelector('#wl-isi-' + t).hidden = t !== id;
    if (tulis) history.replaceState(history.state, '', '#' + TAB.find(t => t[0] === id)[2]);
    const host = akar.querySelector('#wl-isi-' + id);
    if (!host.innerHTML) host.innerHTML = '<div class="wl-muat" role="status">Memuat data…</div>';
    try { await tab[id].buka(host); } catch (e) { galat(host, e, () => { host.innerHTML = ''; buka(id); }); }
  }
  const rute = () => TAB.find(t => '#' + t[2] === location.hash)?.[0] || 'trading', pindah = () => buka(rute(), false);

  akar.querySelector('.wl-tab').addEventListener('click', e => { const b = e.target.closest('[data-tab]'); if (b) buka(b.dataset.tab); });
  akar.querySelector('.wl-tab').addEventListener('keydown', e => {
    const n = TAB.findIndex(t => t[0] === e.target.dataset?.tab), k = { ArrowLeft: n - 1, ArrowRight: n + 1, Home: 0, End: TAB.length - 1 }[e.key];
    if (n < 0 || k === undefined) return;
    e.preventDefault(); const id = TAB[(k + TAB.length) % TAB.length][0]; buka(id); akar.querySelector('#wl-tab-' + id).focus();
  });
  akar.querySelector('[data-cetak]').onclick = () => window.print();
  akar.querySelector('[data-bagikan]').onclick = async () => {
    if (navigator.share) { try { await navigator.share({ title: 'Avenir Technical Labs', url: location.href }); } catch { /* dibatalkan pembaca */ } return; }
    ctx.kabar(await salin(location.href) ? 'Tautan tersalin. Pembukanya perlu akun dengan akses Technical Labs.' : location.href);
  };
  dlg.addEventListener('click', e => { if (e.target === dlg || e.target.closest('[data-tutup]')) dlg.close(); });
  window.addEventListener('hashchange', pindah);
  pindah();
  return () => { lepasDropdown(); window.removeEventListener('hashchange', pindah); clearTimeout(waktu); if (dlg.open) dlg.close(); akar.innerHTML = ''; };
}
