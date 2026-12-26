// Pemilih pengganti <select>: panel dari bawah di HP, menu di bawah tombol di layar lebar.
import { esc } from '../WatchlistV3/format.js';

const SEMPIT = '(max-width: 640px)', polos = t => t.toLowerCase().normalize('NFKD').replace(/−/g, '-');
let urut = 0;

/** Tombol pembuka. */
export const tombolPemilih = (nama, isi, label) => `<button type="button" class="dm-pilih" data-pemilih="${nama}" aria-haspopup="dialog" aria-expanded="false" aria-label="${esc(label)}: ${esc(isi)}"><span>${esc(isi)}</span></button>`;
export function isiTombol(b, isi, label) { b.firstElementChild.textContent = isi; b.setAttribute('aria-label', `${label}: ${isi}`); }

/**
 * @param o { judul, nilai, grup: [[nama grup, [{ id, nama, cari }]]], saatPilih(id) }
 */
export function bukaPemilih(tombol, o) {
  const akar = tombol.closest('.wl'), id = 'dm-panel-' + ++urut, sempit = matchMedia(SEMPIT).matches, banyak = o.grup.reduce((n, g) => n + g[1].length, 0);
  const d = document.createElement('dialog');
  d.className = 'dm-panel' + (sempit ? ' bawah' : ''); d.setAttribute('aria-labelledby', id);
  d.innerHTML = `<div class="dm-panel-isi"><header><h2 id="${id}">${esc(o.judul)}</h2><button type="button" class="dm-panel-tutup" data-tutup aria-label="Tutup"></button></header>
    ${banyak > 12 ? `<div class="dm-cari"><input type="search" placeholder="Cari" aria-label="Cari ${esc(o.judul.toLowerCase())}" autocomplete="off" spellcheck="false" enterkeyhint="done"></div>` : ''}
    <div class="dm-daftar" role="listbox" aria-labelledby="${id}">${o.grup.map(([g, L], i) => `<div role="group" aria-labelledby="${id}-${i}"><h3 id="${id}-${i}">${esc(g)}</h3>${L.map(x => `<button type="button" role="option" tabindex="-1" data-nilai="${esc(x.id)}" data-cari="${esc(polos(`${x.nama} ${x.cari || ''} ${g}`))}" aria-selected="${x.id === o.nilai}"><span>${esc(x.nama)}</span></button>`).join('')}</div>`).join('')}<p class="dm-nihil" hidden>Tidak ada yang cocok.</p></div></div>`;
  akar.append(d);
  const cari = d.querySelector('input'), daftar = d.querySelector('.dm-daftar'), semua = [...d.querySelectorAll('[role=option]')], tampak = () => semua.filter(b => !b.hidden), putus = new AbortController(), { signal } = putus, html = document.documentElement, vv = window.visualViewport;

  function letak() {
    if (sempit) { d.style.setProperty('--dm-papan', `${vv ? Math.max(0, Math.round(innerHeight - vv.height - vv.offsetTop)) : 0}px`); return; }
    const k = tombol.getBoundingClientRect(), lebar = Math.min(Math.max(k.width, 340), innerWidth - 24), bawah = innerHeight - k.bottom - 18, atas = k.top - 18, naik = bawah < 300 && atas > bawah;
    Object.assign(d.style, { width: lebar + 'px', left: Math.max(12, Math.min(k.left, innerWidth - lebar - 12)) + 'px', top: naik ? 'auto' : k.bottom + 6 + 'px', bottom: naik ? innerHeight - k.top + 6 + 'px' : 'auto', maxHeight: Math.min(naik ? atas : bawah, 460) + 'px' });
  }
  const pilih = b => { d.close(); if (b.dataset.nilai !== o.nilai) o.saatPilih(b.dataset.nilai); };
  function saring() {
    const kata = polos(cari.value).split(/\s+/).filter(Boolean);
    semua.forEach(b => { b.hidden = !kata.every(k => b.dataset.cari.includes(k)); });
    d.querySelectorAll('[role=group]').forEach(g => { g.hidden = !g.querySelector('[role=option]:not([hidden])'); });
    d.querySelector('.dm-nihil').hidden = tampak().length > 0; daftar.scrollTop = 0;
  }

  d.addEventListener('click', e => { e.stopPropagation(); const b = e.target.closest('button'); if (b?.dataset.nilai) pilih(b); else if (e.target === d || b) d.close(); });
  d.addEventListener('keydown', e => {
    const L = tampak(), n = L.indexOf(document.activeElement);
    if (e.key === 'Enter' && e.target === cari) { e.preventDefault(); if (cari.value && L.length) pilih(L[0]); else if (sempit) cari.blur(); return; }
    const k = e.key === 'ArrowDown' ? n + 1 : e.key === 'ArrowUp' ? n - 1 : e.target === cari ? null : e.key === 'Home' ? 0 : e.key === 'End' ? L.length - 1 : null;
    if (k !== null) { e.preventDefault(); if (k < 0 && cari) cari.focus(); else L[Math.max(0, Math.min(k, L.length - 1))]?.focus(); } else if (cari && e.target !== cari && e.key.length === 1 && e.key !== ' ' && !e.ctrlKey && !e.metaKey && !e.altKey) cari.focus();
  });
  cari?.addEventListener('input', saring);
  d.addEventListener('close', () => { putus.abort(); tombol.setAttribute('aria-expanded', 'false'); if (sempit) html.style.overflow = ''; d.remove(); if (tombol.isConnected) tombol.focus({ preventScroll: true }); });
  if (sempit) { html.style.overflow = 'hidden'; vv?.addEventListener('resize', letak, { signal }); vv?.addEventListener('scroll', letak, { signal }); }
  else { window.addEventListener('resize', () => d.close(), { signal }); window.addEventListener('scroll', letak, { signal, passive: true }); }
  window.addEventListener('hashchange', () => d.close(), { signal });

  letak(); tombol.setAttribute('aria-expanded', 'true'); d.showModal();
  const kini = d.querySelector('[aria-selected=true]') || semua[0]; kini.focus({ preventScroll: true });
  daftar.scrollTop = kini.offsetTop - daftar.offsetTop - daftar.clientHeight / 2 + kini.offsetHeight / 2;
}
