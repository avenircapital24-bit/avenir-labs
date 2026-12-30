// Dropdown Technical Labs. <select> aslinya tetap ada di halaman (tersembunyi) sebagai penyimpan nilai, jadi kode tiap tab
// tetap memakai .value dan event change biasa. Yang dilihat dan disentuh pembaca adalah tombol dan daftar buatan sendiri.
import { esc } from '../format.js';

const TINGGI = 340, JARAK = 4, TEPI = 8;
let urut = 0;

/** Letak daftar supaya selalu utuh di layar: di bawah tombol, atau di atasnya kalau di sana lebih lega. */
export function letak(tombol, layar, isi) {
  const bawah = layar.tinggi - tombol.bottom - JARAK - TEPI, atas = tombol.top - JARAK - TEPI, perlu = Math.min(isi.tinggi, TINGGI);
  const naik = bawah < perlu && atas > bawah, tinggi = Math.max(80, Math.min(perlu, naik ? atas : bawah));
  const lebar = Math.min(Math.max(tombol.width, isi.lebar), layar.lebar - 2 * TEPI);
  return { kiri: Math.max(TEPI, Math.min(tombol.left, layar.lebar - TEPI - lebar)), atas: naik ? tombol.top - JARAK - tinggi : tombol.bottom + JARAK, lebar, tinggi };
}

/** Mengganti semua <select> di dalam akar, termasuk yang baru digambar belakangan. @returns fungsi untuk melepasnya */
export function pasangDropdown(akar) {
  let buka = null, fokusLagi = null, ketikan = '', jeda;
  const semua = () => akar.querySelectorAll('select[data-dd]');
  const tanda = s => s.name ? `select[name="${s.name}"]` : [...s.attributes].filter(a => a.name.startsWith('data-') && a.name !== 'data-dd').map(a => `select[${a.name}]`)[0];
  const tulis = s => { const b = s.previousElementSibling, o = s.selectedOptions[0]; b.firstElementChild.textContent = o?.textContent ?? ''; b.disabled = s.disabled; };

  function ganti(s) {
    s.dataset.dd = ''; s.hidden = true; s.tabIndex = -1;
    const b = document.createElement('button');
    b.type = 'button'; b.className = 'wl-dd';
    // Diletakkan sebelum <select>, jadi label yang membungkusnya menunjuk ke tombol ini
    for (const [k, v] of [['role', 'combobox'], ['aria-haspopup', 'listbox'], ['aria-expanded', 'false']]) b.setAttribute(k, v);
    if (s.getAttribute('aria-label')) b.setAttribute('aria-label', s.getAttribute('aria-label'));
    b.innerHTML = '<span></span>';
    s.before(b); tulis(s);
    if (fokusLagi && s.matches(fokusLagi)) { fokusLagi = null; if (document.activeElement === document.body) b.focus({ preventScroll: true }); }
  }

  function tutup() {
    if (!buka) return;
    const { b, kotak } = buka; buka = null; ketikan = '';
    b.setAttribute('aria-expanded', 'false'); b.removeAttribute('aria-controls'); b.removeAttribute('aria-activedescendant'); kotak.remove();
  }
  function tempatkan() {
    if (!buka) return;
    const { b, kotak } = buka;
    if (!b.isConnected) return tutup();
    const r = b.getBoundingClientRect(), v = window.visualViewport, layar = { lebar: document.documentElement.clientWidth || window.innerWidth, tinggi: v?.height ?? window.innerHeight };
    if (r.bottom < 0 || r.top > layar.tinggi) return tutup();
    const p = letak(r, layar, { lebar: buka.lebar, tinggi: buka.tinggi });
    Object.assign(kotak.style, { left: p.kiri + 'px', top: p.atas + 'px', width: p.lebar + 'px', maxHeight: p.tinggi + 'px' });
  }
  function sorot(i, tengah) {
    const { b, kotak } = buka, el = kotak.children[i];
    if (!el) return;
    kotak.querySelector('.sorot')?.classList.remove('sorot'); el.classList.add('sorot'); buka.i = i; b.setAttribute('aria-activedescendant', el.id);
    const atas = el.offsetTop, bawah = atas + el.offsetHeight;
    if (tengah) kotak.scrollTop = atas - (kotak.clientHeight - el.offsetHeight) / 2;
    else if (atas < kotak.scrollTop) kotak.scrollTop = atas - 4; else if (bawah > kotak.scrollTop + kotak.clientHeight) kotak.scrollTop = bawah - kotak.clientHeight + 4;
  }
  function bukaDaftar(s) {
    tutup();
    const b = s.previousElementSibling, kotak = document.createElement('div'), id = 'wl-dd-' + ++urut;
    kotak.className = 'wl-dd-daftar'; kotak.id = id; kotak.setAttribute('role', 'listbox'); kotak.setAttribute('aria-label', s.getAttribute('aria-label') || s.closest('label')?.firstChild?.textContent.trim() || 'Pilihan');
    kotak.innerHTML = [...s.options].map((o, i) => `<div role="option" id="${id}-${i}" data-i="${i}" aria-selected="${i === s.selectedIndex}"${o.disabled ? ' aria-disabled="true"' : ''}>${esc(o.textContent)}</div>`).join('');
    // Di dalam dialog, daftarnya harus ikut dialog supaya tidak tertutup dan tetap bisa disentuh
    (s.closest('dialog') || akar).append(kotak);
    if (kotak.showPopover) { kotak.setAttribute('popover', 'manual'); kotak.showPopover(); }
    buka = { s, b, kotak, i: s.selectedIndex, lebar: Math.ceil(kotak.getBoundingClientRect().width) + 14, tinggi: kotak.scrollHeight + 2 };
    b.setAttribute('aria-expanded', 'true'); b.setAttribute('aria-controls', id);
    tempatkan(); sorot(s.selectedIndex, true); b.focus({ preventScroll: true });
  }
  function pilih(i) {
    const { s, b } = buka, o = s.options[i];
    if (!o || o.disabled) return;
    tutup(); b.focus({ preventScroll: true });
    if (i === s.selectedIndex) return;
    s.selectedIndex = i; tulis(s); fokusLagi = tanda(s) ?? null;
    s.dispatchEvent(new Event('change', { bubbles: true }));
  }
  const geser = (dari, arah, langkah = 1) => {
    const o = buka.s.options; let i = dari, akhir = dari;
    while (langkah > 0 && o[i + arah]) { i += arah; if (!o[i].disabled) { akhir = i; langkah--; } }
    return akhir;
  };

  const klik = e => {
    const item = e.target.closest?.('.wl-dd-daftar [role=option]'), b = e.target.closest?.('.wl-dd');
    if (item && buka) { e.stopPropagation(); pilih(+item.dataset.i); } else if (b && !b.disabled) { if (buka?.b === b) tutup(); else bukaDaftar(b.nextElementSibling); }
  };
  const tombol = e => {
    const b = e.target.closest?.('.wl-dd'), n = e.key;
    if (!b || e.ctrlKey || e.metaKey || e.altKey) return;
    const huruf = n.length === 1 && (n !== ' ' || ketikan);
    if (!buka) {
      if (!['ArrowDown', 'ArrowUp', 'Enter', ' '].includes(n) && !huruf) return;
      e.preventDefault(); bukaDaftar(b.nextElementSibling);
      if (!huruf) return;
    } else if (n === 'Tab') { tutup(); return; }
    if (n === 'Escape') { e.preventDefault(); e.stopPropagation(); tutup(); return; }
    if (n === 'Enter' || (n === ' ' && !huruf)) { e.preventDefault(); pilih(buka.i); return; }
    const jml = buka.s.options.length, ke = { ArrowDown: () => geser(buka.i, 1), ArrowUp: () => geser(buka.i, -1), PageDown: () => geser(buka.i, 1, 8), PageUp: () => geser(buka.i, -1, 8), Home: () => geser(-1, 1), End: () => geser(jml, -1) }[n];
    if (ke) { e.preventDefault(); sorot(ke()); return; }
    if (!huruf) return;
    e.preventDefault(); ketikan += n.toLowerCase(); clearTimeout(jeda); jeda = setTimeout(() => { ketikan = ''; }, 700);
    const teks = [...buka.s.options].map(o => o.disabled ? '' : o.textContent.trim().toLowerCase()), i = teks.findIndex(t => t.startsWith(ketikan)), j = i < 0 ? teks.findIndex(t => t.includes(ketikan)) : i;
    if (j >= 0) sorot(j);
  };
  const diLuar = e => { fokusLagi = null; if (buka && !buka.kotak.contains(e.target) && !buka.b.contains(e.target)) tutup(); };
  const gulir = e => { if (buka && e.target !== buka.kotak) tempatkan(); };
  const berubah = () => semua().forEach(tulis); // satu pilihan bisa mengubah pilihan lain di formulir yang sama
  const pindahFokus = e => { if (buka && e.target === buka.b && e.relatedTarget && !buka.kotak.contains(e.relatedTarget)) tutup(); };

  const amati = new MutationObserver(() => { akar.querySelectorAll('select:not([data-dd])').forEach(ganti); if (buka && !buka.b.isConnected) tutup(); });
  amati.observe(akar, { childList: true, subtree: true });
  akar.querySelectorAll('select:not([data-dd])').forEach(ganti);
  const pasangan = [[akar, 'click', klik], [akar, 'keydown', tombol], [akar, 'change', berubah], [akar, 'focusout', pindahFokus], [akar, 'close', tutup, true], [document, 'pointerdown', diLuar, true], [window, 'scroll', gulir, true], [window, 'resize', tempatkan]];
  for (const [el, nama, f, tangkap] of pasangan) el.addEventListener(nama, f, !!tangkap);
  return () => { tutup(); clearTimeout(jeda); amati.disconnect(); for (const [el, nama, f, tangkap] of pasangan) el.removeEventListener(nama, f, !!tangkap); };
}
