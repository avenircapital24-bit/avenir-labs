/* ---------- Kolom teks berformat ----------
   Jenis kolom 'kaya' di form: tebal, miring, garis bawah, judul, daftar, dan link. Nilainya HTML, disimpan di textarea tersembunyi (fm-<kunci>),
   jadi draf, pemeriksaan, dan pengirimannya sama dengan kolom lain. Selama nggak diketik, isi aslinya nggak disentuh. */
const KAYA_TAG = { P: 'p', DIV: 'p', BR: 'br', B: 'strong', STRONG: 'strong', I: 'em', EM: 'em', U: 'u', S: 's', STRIKE: 's', DEL: 's', A: 'a', UL: 'ul', OL: 'ol', LI: 'li', H1: 'h1', H2: 'h2', H3: 'h3', H4: 'h3', BLOCKQUOTE: 'blockquote' };
const KAYA_BLOK = /^(P|UL|OL|H1|H2|H3|BLOCKQUOTE)$/;
/* Cuma tag di daftar itu yang lolos, tanpa atribut selain link http, https, dan mailto. Dipakai buat menampilkan naskah dan membersihkan tempelan. */
function bersihHtml(h) {
  const asal = new DOMParser().parseFromString(`<body>${h ?? ''}</body>`, 'text/html').body, ke = document.implementation.createHTMLDocument('').body;
  const salin = (dari, ke_) => {
    for (const n of dari.childNodes) {
      if (n.nodeType === 3) { ke_.append(n.data); continue; }
      if (n.nodeType !== 1 || /^(SCRIPT|STYLE|TEMPLATE|IFRAME|OBJECT|SVG|MATH|TITLE|TEXTAREA|SELECT|NOSCRIPT)$/i.test(n.tagName)) continue;
      const t = KAYA_TAG[n.tagName], url = t === 'a' ? n.getAttribute('href') || '' : '';
      if (!t || (t === 'a' && !/^(https?:\/\/|mailto:)/i.test(url)) || (t === 'p' && n.querySelector('p,div,ul,ol,h1,h2,h3,blockquote'))) { salin(n, ke_); continue; }
      const e = ke_.ownerDocument.createElement(t); if (t === 'a') { e.setAttribute('href', url); e.setAttribute('target', '_blank'); e.setAttribute('rel', 'noopener'); }
      salin(n, e); ke_.append(e);
    }
  };
  salin(asal, ke);
  /* Teks yang belum punya paragraf dibungkus, kalau di dalamnya sudah ada paragraf atau daftar */
  if ([...ke.children].some(e => KAYA_BLOK.test(e.tagName))) { let p; for (const n of [...ke.childNodes]) { if (n.nodeType === 1 && KAYA_BLOK.test(n.tagName)) { p = null; continue; } if (!p) { if (n.nodeType === 3 && !n.data.trim()) { n.remove(); continue; } p = ke.ownerDocument.createElement('p'); n.before(p); } p.append(n); } }
  return ke.innerHTML;
}
const kosongHtml = h => !teks(String(h ?? '').replace(/&nbsp;/g, ' '));
const KAYA_ALAT = [['formatBlock:h2', 'Judul', 'H'], ['bold', 'Tebal', '<b>B</b>'], ['italic', 'Miring', '<em>I</em>'], ['underline', 'Garis bawah', '<u>U</u>'], ['insertUnorderedList', 'Daftar', ic('list')], ['insertOrderedList', 'Daftar bernomor', '1.'], ['link', 'Link', ic('link')], ['polos', 'Hapus format', '<s>T</s>']];
const kotakKaya = (c, id, v) => `<div class="kaya"><div class="kaya-alat" role="toolbar" aria-label="Format ${esc(teks(c.l))}">${KAYA_ALAT.map(([k, l, i]) => `<button type="button" data-kaya="${k}" aria-label="${l}" title="${l}">${i}</button>`).join('')}</div><div class="kaya-link" hidden><input class="in" type="url" placeholder="https://" aria-label="Alamat link"><button type="button" class="btn" data-kaya="pakai">Pakai</button></div><teks-kaya contenteditable="true" role="textbox" aria-multiline="true" aria-label="${esc(teks(c.l))}" data-kosong="${esc(c.p || '')}"></teks-kaya><textarea id="${id}" hidden>${esc(v)}</textarea></div>`;
const kayaDari = e => { const k = e.closest('.kaya'); return { kotak: k, tulis: k.querySelector('teks-kaya'), nilai: k.querySelector('textarea'), link: k.querySelector('.kaya-link') }; };
const simpanKaya = k => { k.nilai.value = kosongHtml(k.tulis.innerHTML) ? '' : bersihHtml(k.tulis.innerHTML); k.tulis.classList.toggle('kosong', !k.nilai.value); };
let kayaPilih = null;
function formatKaya(b) {
  const k = kayaDari(b), [cmd, isi] = b.dataset.kaya.split(':'), sel = getSelection(), jalan = (c, x) => document.execCommand(c, false, x);
  if (cmd === 'link') { kayaPilih = sel.rangeCount && k.tulis.contains(sel.anchorNode) ? sel.getRangeAt(0).cloneRange() : null; k.link.hidden = !k.link.hidden; if (!k.link.hidden) { const a = sel.anchorNode?.parentElement?.closest('a'); k.link.querySelector('input').value = a && k.tulis.contains(a) ? a.getAttribute('href') : ''; k.link.querySelector('input').focus(); } return; }
  if (cmd === 'pakai') {
    const url = k.link.querySelector('input').value.trim(); if (url && !/^(https?:\/\/|mailto:)/i.test(url)) return toast('Linknya harus diawali https://');
    if (!kayaPilih || (url && kayaPilih.collapsed)) return toast('Blok dulu tulisan yang mau diberi link');
    k.tulis.focus(); sel.removeAllRanges(); sel.addRange(kayaPilih); url ? jalan('createLink', url) : jalan('unlink'); k.link.hidden = true; return simpanKaya(k);
  }
  k.tulis.focus();
  if (cmd === 'formatBlock') jalan('formatBlock', sel.anchorNode?.parentElement?.closest(isi) ? 'p' : isi); else if (cmd === 'polos') { jalan('removeFormat'); jalan('unlink'); jalan('formatBlock', 'p'); } else jalan(cmd);
  simpanKaya(k);
}
/* Isinya dibaca setelah panel selesai digambar, karena draf dikembalikan ke textarea sesudah itu */
if (!customElements.get('teks-kaya')) customElements.define('teks-kaya', class extends HTMLElement {
  connectedCallback() {
    queueMicrotask(() => { const n = this.closest('.kaya')?.querySelector('textarea'); if (!n || this.siap) return; this.siap = true; this.innerHTML = bersihHtml(n.value); this.classList.toggle('kosong', kosongHtml(n.value)); });
    this.addEventListener('focus', () => { try { document.execCommand('defaultParagraphSeparator', false, 'p'); } catch { /* nggak didukung */ } });
    this.addEventListener('input', () => simpanKaya(kayaDari(this)));
    /* Tombol pintas halaman (/ buat cari) nggak jalan selama mengetik di sini */
    this.addEventListener('keydown', e => { if (e.key !== 'Escape' && !((e.ctrlKey || e.metaKey) && e.key === 'k')) e.stopPropagation(); });
    this.addEventListener('paste', e => { const d = e.clipboardData; if (!d) return; e.preventDefault(); const h = d.getData('text/html'); h ? document.execCommand('insertHTML', false, bersihHtml(h)) : document.execCommand('insertText', false, d.getData('text/plain')); });
  }
});
document.addEventListener('mousedown', e => { if (e.target.closest?.('.kaya-alat button')) e.preventDefault(); });
document.addEventListener('click', e => {
  const b = e.target.closest?.('[data-kaya]'); if (b) return formatKaya(b);
  const l = e.target.closest?.('label[for]'), t = l && $(l.htmlFor); if (t?.hidden) t.closest('.kaya')?.querySelector('teks-kaya').focus();
});
/* File yang dipilih bertahap dikumpulkan jadi satu daftar, dan bisa dibuang satu per satu */
const ukuranFile = n => n >= 1048576 ? `${nf(n / 1048576, 1)} MB` : `${nf(Math.max(1, Math.round(n / 1024)))} KB`;
const daftarBerkas = k => { const l = BERKAS[k] || []; return l.length ? `<ul class="berkas">${l.map((f, i) => `<li><span>${esc(f.name)}</span><small>${ukuranFile(f.size)}</small><button type="button" class="ib" data-do="buangberkas:${i}:${esc(k)}" aria-label="Buang ${esc(f.name)}">${ic('x')}</button></li>`).join('')}</ul>` : ''; };
ACT.buangberkas = (i, k) => { BERKAS[k] = (BERKAS[k] || []).filter((_, j) => j !== +i); $('insp').dataset.jaga = '1'; tahan(); paintInsp(); };
