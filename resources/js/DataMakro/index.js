// Halaman Dashboard Makro: Indonesia dan Global memakai tujuh tab yang sama, jadi pindah wilayah tetap di tab yang sama.
import '../WatchlistV3/tampilan/gaya.css';
import './gaya.css';
import axios from 'axios';
import { kosong } from '../WatchlistV3/tampilan/alat.js';
import { hariTgl, umur } from './format.js';

export const TAB = [['ringkasan', 'Ringkasan'], ['indikator', 'Indikator'], ['konsensus', 'Konsensus'], ['obligasi', 'Obligasi'], ['pasar', 'Pasar'], ['seri', 'Seri historis'], ['quant', 'Quant Lab']];
export const WILAYAH = { domestik: ['Indonesia', () => import('./indonesia.js').then(m => m.buatIndonesia)], global: ['Global', () => import('./global.js').then(m => m.buatGlobal)] };
/** Alamat bagian dari halaman lama tetap bisa dibuka. */
const LAMA = { kurva: 'obligasi', ekonomi: 'indikator', aset: 'pasar' };
const simpan = new Map();
const ambil = w => { if (!simpan.has(w)) simpan.set(w, axios.get('/dashboard-makro/data/' + w, { headers: { Accept: 'application/json' }, timeout: 45000 }).then(r => { if (typeof r.data !== 'object') throw { response: { status: /\/login/.test(r.request?.responseURL || '') ? 401 : 403 } }; return r.data; }).catch(e => { simpan.delete(w); throw e; })); return simpan.get(w); };

export const bacaTab = hash => { const h = (hash || '').replace('#', ''), id = LAMA[h] || h; return TAB.some(t => t[0] === id) ? id : 'ringkasan'; };

/**
 * @param opsi { wilayah, pindah(wilayah, tab), pasar(host) } pindah membuka wilayah lain; pasar memasang isi tab Pasar Indonesia
 * @returns fungsi untuk melepas halaman
 */
export function pasang(akar, opsi) {
  const { wilayah } = opsi;
  akar.innerHTML = `<header class="wl-kepala dm-kepala"><div><h1>Dashboard Makro</h1><p data-per></p></div><div class="wl-saklar dm-wilayah" role="group" aria-label="Wilayah">${Object.entries(WILAYAH).map(([id, [n]]) => `<button type="button" data-wilayah="${id}" aria-pressed="${id === wilayah}">${n}</button>`).join('')}</div></header>
    <div class="dm-jangkar"></div>
    <div class="dm-nav"><div class="wl-tab" role="tablist" aria-label="Bagian Dashboard Makro">${TAB.map(([id, n]) => `<button type="button" role="tab" id="dm-tab-${id}" aria-controls="dm-isi-${id}" data-tab="${id}">${n}</button>`).join('')}</div></div>
    ${TAB.map(([id]) => `<section role="tabpanel" id="dm-isi-${id}" aria-labelledby="dm-tab-${id}" class="wl-panel" hidden></section>`).join('')}
    <nav class="dm-lanjut" aria-label="Pindah bagian"></nav>
    <dialog class="wl-dialog" aria-label="Penjelasan"></dialog>`;
  const $ = s => akar.querySelector(s), dlg = $('dialog'), nav = $('.dm-nav'), bilah = $('.wl-tab'), panel = id => $('#dm-isi-' + id), sudah = new Set();
  let isi = null, kini = null, lepas = false; const putus = new AbortController(), { signal } = putus;

  const navbar = document.querySelector('[data-app-topbar]') || document.querySelector('[data-app-navbar]');
  const ukur = () => akar.style.setProperty('--dm-atas', `${navbar ? Math.round(navbar.getBoundingClientRect().height) : 0}px`);
  const tepi = () => { nav.classList.toggle('kiri', bilah.scrollLeft > 4); nav.classList.toggle('kanan', bilah.scrollLeft + bilah.clientWidth < bilah.scrollWidth - 4); };
  function galat(host, e, ulang) {
    const s = e?.response?.status, pesan = s === 401 || s === 419 ? ['Sesi Anda sudah berakhir.', 'Muat ulang halaman, lalu masuk lagi.'] : s === 403 ? ['Bagian ini tidak termasuk dalam paket Anda.', ''] : s >= 500 ? ['Server sedang bermasalah.', 'Coba lagi beberapa menit lagi.'] : ['Data belum bisa dimuat.', 'Periksa koneksi Anda, lalu coba lagi.'];
    if (!s) console.error(e);
    host.innerHTML = kosong(...pesan) + '<p class="wl-tengah"><button type="button" class="wl-tombol" data-ulang>Coba lagi</button></p>';
    host.querySelector('[data-ulang]').onclick = ev => { ev.stopPropagation(); ulang(); };
  }
  async function muatIsi() {
    if (isi) return isi;
    const [buat, data] = await Promise.all([WILAYAH[wilayah][1](), ambil(wilayah)]);
    isi ||= buat({}, data);
    const u = umur(isi.per); $('[data-per]').innerHTML = `Data riset per <b>${hariTgl(isi.per)}</b>${u > 7 ? ` <span class="sedang">${u} hari lalu</span>` : ''}`;
    return isi;
  }
  /** @param o { tulis: catat di alamat, atas: geser ke awal isi } */
  async function buka(id, { tulis = true, atas = true } = {}) {
    if (dlg.open) dlg.close();
    kini = id;
    akar.querySelectorAll('[role=tab]').forEach(b => { const on = b.dataset.tab === id; b.setAttribute('aria-selected', String(on)); b.tabIndex = on ? 0 : -1; if (on) bilah.scrollTo?.({ left: b.offsetLeft - (bilah.clientWidth - b.offsetWidth) / 2, behavior: tulis ? 'smooth' : 'auto' }); });
    for (const [t] of TAB) panel(t).hidden = t !== id;
    const n = TAB.findIndex(t => t[0] === id), sbl = TAB[n - 1], brk = TAB[n + 1];
    $('.dm-lanjut').innerHTML = `${sbl ? `<button type="button" data-ke="${sbl[0]}"><small>Sebelumnya</small>${sbl[1]}</button>` : '<span></span>'}${brk ? `<button type="button" data-ke="${brk[0]}"><small>Berikutnya</small>${brk[1]}</button>` : ''}`;
    if (tulis) history.replaceState(history.state, '', '#' + id);
    if (atas && $('.dm-jangkar').getBoundingClientRect().top < 0) $('.dm-jangkar').scrollIntoView({ block: 'start' });
    const host = panel(id); if (sudah.has(id)) return;
    if (id === 'pasar' && wilayah === 'domestik') { sudah.add(id); muatIsi().catch(() => {}); opsi.pasar?.(host); return; }
    if (!host.innerHTML) host.innerHTML = '<div class="wl-muat" role="status">Memuat data…</div>';
    try { const m = await muatIsi(); if (lepas) return; if (!sudah.has(id)) { host.innerHTML = ''; await new Promise(r => { host.hidden ? r() : requestAnimationFrame(() => r()); }); if (kini !== id) { host.innerHTML = ''; return; } sudah.add(id); m.tab[id](host); } } catch (e) { sudah.delete(id); if (!lepas) galat(host, e, () => { host.innerHTML = ''; buka(id, { tulis: false, atas: false }); }); }
  }
  const pindahHash = () => { const id = bacaTab(location.hash); if (id !== kini) buka(id, { tulis: false }); };

  bilah.addEventListener('click', e => { const b = e.target.closest('[data-tab]'); if (b) buka(b.dataset.tab); });
  bilah.addEventListener('keydown', e => {
    const n = TAB.findIndex(t => t[0] === e.target.dataset?.tab), k = { ArrowLeft: n - 1, ArrowRight: n + 1, Home: 0, End: TAB.length - 1 }[e.key];
    if (n < 0 || k === undefined) return;
    e.preventDefault(); const id = TAB[(k + TAB.length) % TAB.length][0]; buka(id); $('#dm-tab-' + id).focus({ preventScroll: true });
  });
  bilah.addEventListener('scroll', tepi, { passive: true });
  // Isi tab Pasar Indonesia mengatur kliknya sendiri.
  const luar = e => wilayah === 'domestik' && panel('pasar').contains(e.target);
  akar.addEventListener('click', e => {
    const b = e.target.closest('button'); if (!b || b.disabled || luar(e)) return; const d = b.dataset;
    if (d.wilayah) { if (d.wilayah !== wilayah) opsi.pindah(d.wilayah, kini); } else if (d.ke) buka(d.ke);
    else if (d.seri) { isi?.seri.pilih(d.seri); buka('seri'); }
    else if (d.info && isi) { const [j, t] = isi.INFO[d.info]; dlg.innerHTML = `<button type="button" class="wl-tutup" data-tutup aria-label="Tutup">×</button><div class="wl-isi"><h2>${j}</h2><p>${t}</p></div>`; dlg.showModal(); }
    else if (!d.tab && isi && b.closest('.wl-panel')) isi.klik(panel(kini), b, kini);
  }, { signal });
  akar.addEventListener('change', e => { if (isi && kini && !luar(e) && e.target.closest?.('.wl-panel')) isi.ubah(panel(kini), e); }, { signal });
  dlg.addEventListener('click', e => { if (e.target === dlg || e.target.closest('[data-tutup]')) dlg.close(); });
  const saatUbah = () => { ukur(); tepi(); };
  window.addEventListener('resize', saatUbah, { signal }); window.addEventListener('hashchange', pindahHash, { signal });
  ukur(); buka(bacaTab(location.hash), { tulis: false, atas: false }); tepi();
  return () => { lepas = true; putus.abort(); if (dlg.open) dlg.close(); akar.innerHTML = ''; };
}
