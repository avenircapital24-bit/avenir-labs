'use strict';
/* ------------------------------------------------------------------ *
 * SAMBUNGAN KE SITUS. Alamat dan token-nya dari resources/views/admin-cms/form.blade.php,
 * penerimanya app/Http/Controllers/Admin/Cms/TulisanController.php.
 * payload: isi form, kuncinya mengikuti nama kolom di database.
 * ------------------------------------------------------------------ */
const CMS = window.AVENIR_CMS;
const MITRA = !!CMS.mitra; // editor yang sama dipakai mitra, bedanya di mitra.js
const SIMPANAN = CMS.simpanan ? '-' + CMS.simpanan : ''; // simpanan di browser dipisah per akun mitra, draft admin tetap di tempatnya
const JENIS = { a: 'artikel', k: 'katalog', n: 'news' };
class Berubah extends Error {} // tulisannya sudah diubah orang lain sejak dibuka di sini
/* Token dari cookie ikut diperbarui waktu login lagi di tab lain, jadi form yang sudah lama terbuka tetap bisa menyimpan */
const tokenAman = () => { const m = /(?:^|; )XSRF-TOKEN=([^;]+)/.exec(document.cookie); return m ? { 'X-XSRF-TOKEN': decodeURIComponent(m[1]) } : { 'X-CSRF-TOKEN': CMS.csrf }; };
async function minta(alamat, opsi = {}) {
  let r;
  try { r = await fetch(alamat, { credentials: 'same-origin', ...opsi, headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', ...tokenAman(), ...opsi.headers } }); }
  catch { throw new Error('nggak ada koneksi ke situs'); }
  if (r.redirected && /\/login\b/.test(r.url)) r = { status: 401, json: async () => null };
  const d = await r.json().catch(() => null);
  if (r.ok && d) return d;
  if (r.status === 409) throw new Berubah('tulisannya sudah berubah di situs');
  if (r.status === 401 || r.status === 419) throw new Error('sesi loginmu habis, buka login di tab lain lalu coba lagi');
  if (r.status === 413) throw new Error('file atau isinya terlalu besar buat server');
  if (r.status === 403) throw new Error('akunmu nggak punya akses ke tulisan ini');
  if (r.status === 404) throw new Error('nggak ketemu di situs');
  if (r.status >= 500) throw new Error('server situs lagi bermasalah');
  const E = d && d.errors ? Object.values(d.errors).flat()[0] : d && d.message;
  throw new Error(E || `situs menjawab ${r.status}`);
}
const API = {
  async save(p, payload) {
    const T = dataTerbit(p) || {}, F = new FormData(), kolom = p === 'k' ? 'image' : 'cover_image';
    for (const k in payload) {
      const v = payload[k];
      if (k === kolom || k === 'pdf') { // file baru dikirim, file lama tetap dipakai, yang dihapus dikosongkan
        if (v instanceof File) F.append(k, v); else F.append(k + '_aksi', v ? 'tetap' : 'hapus');
      } else F.append(k, v === null || v === undefined ? '' : v === true ? '1' : v === false ? '0' : Array.isArray(v) ? JSON.stringify(v) : v);
    }
    if (!(kolom in payload)) F.append(kolom + '_aksi', 'tetap');
    if (p === 'k' && !('pdf' in payload)) F.append('pdf_aksi', 'tetap');
    if (T.id && T.rev) F.append('rev', T.rev);
    if (MITRA) { F.append('akun', CMS.akun); if (!T.id) F.append('kunci', kunciKirim(p)); }
    return minta(`${CMS.rute.tulisan}/${JENIS[p]}`, { method: 'POST', body: F });
  },
  async uploadImage(file) { // selalu mengembalikan alamat gambar di situs
    const F = new FormData();
    F.append('image', file);
    return (await minta(CMS.rute.gambar, { method: 'POST', body: F })).url;
  },
  penulis: CMS.penulis, // situs mengganti ini dengan penulis aslinya waktu halamannya ditampilkan
  async ambil(p, id) { return (await minta(`${CMS.rute.tulisan}/${JENIS[p]}/${encodeURIComponent(id)}`)).baris; }, // selalu versi terbaru, null kalau tidak ada
  async searchArticles(q) { return (await minta(`${CMS.rute.cari}?q=${encodeURIComponent(q)}`)).hasil; },
  async kembar(p, title, slug, id) { return (await minta(`${CMS.rute.judul}?` + new URLSearchParams({ jenis: JENIS[p], title, slug, id: id || '' }))).kembar; },
};

const $ = id => document.getElementById(id);
const all = (sel, root = document) => [...root.querySelectorAll(sel)];
const esc = s => String(s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
const val = id => { const e = $(id); return e ? e.value.trim() : ''; }; // Badge dan News nggak ada di editor mitra
const node = markup => { const t = document.createElement('template'); t.innerHTML = markup; return t.content; };
const icon = k => `<svg class="i" width="18" height="18" aria-hidden="true"><use href="#i-${k}"/></svg>`;
const wide = () => matchMedia('(min-width:1100px)').matches;
const setHTML = (el, markup) => { if (el._html !== markup) { el._html = markup; el.innerHTML = markup; } };
const FORM = { a: $('artikel'), k: $('katalog'), ...(MITRA ? {} : { n: $('news') }) };
const NAMA_FORM = { a: 'Artikel', k: 'Katalog', n: 'Berita' };
let page = 'a';
const fire = (el, type) => el.dispatchEvent(new Event(type, { bubbles: true }));

/* Pesan singkat di bawah layar. "aksi" menambah tombol; "tetap" membuatnya kembali muncul sampai masalahnya selesai */
let toastTimer, tetap = null;
function toast(text, o = {}) {
  const box = $('toast'), jendela = all('dialog[open]').pop();
  (jendela || document.body).append(box); // supaya tetap kelihatan di atas jendela
  box.textContent = text;
  box.classList.toggle('is-awas', !!o.tetap);
  if (o.aksi) { const d = document.createElement('div'); o.aksi.forEach(([nama, fn]) => { const b = document.createElement('button'); b.type = 'button'; b.textContent = nama; b.addEventListener('click', () => { if (o.tetap !== 'terus') box.hidden = true; fn(); }); d.append(b); }); box.append(d); }
  box.hidden = false;
  clearTimeout(toastTimer);
  if (o.tetap) { tetap = { id: o.id, text, o }; return; }
  toastTimer = setTimeout(() => { box.hidden = true; if (tetap) toast(tetap.text, tetap.o); }, o.lama || (o.aksi ? 8000 : 3600));
}
function lepasTetap(id) { if (!tetap || tetap.id !== id) return; const sama = $('toast').classList.contains('is-awas'); tetap = null; if (sama) $('toast').hidden = true; }
async function copy(text, done) {
  try { await navigator.clipboard.writeText(text); toast(done); }
  catch { toast('Browser ini nolak salin otomatis. Buka Kode HTML, lalu salin manual.'); }
}

/* ---------- Tabel dari Excel atau CSV ---------- */
function parseTable(text) {
  text = text.replace(/\r\n?/g, '\n').replace(/^\ufeff/, '').replace(/\n+$/, '');
  if (!text.trim()) return [];
  const first = text.split('\n')[0];
  const d = text.includes('\t') ? '\t' : first.includes(';') ? ';' : ',';
  const rows = [[]];
  let cell = '', quoted = false;
  for (let i = 0; i < text.length; i++) {
    const c = text[i];
    if (quoted) {
      if (c === '"' && text[i + 1] === '"') { cell += '"'; i++; }
      else if (c === '"') quoted = false;
      else cell += c;
    } else if (c === '"' && !cell.trim()) { quoted = true; cell = ''; }
    else if (c === d) { rows.at(-1).push(cell.trim()); cell = ''; }
    else if (c === '\n') { rows.at(-1).push(cell.trim()); cell = ''; rows.push([]); }
    else cell += c;
  }
  rows.at(-1).push(cell.trim());
  const out = rows.filter(r => r.some(Boolean));
  const width = Math.max(...out.map(r => r.length));
  return out.map(r => [...r, ...Array(width - r.length).fill('')]);
}
/* ---------- Blok riset, isinya sama dengan situs ---------- */
const BOX = 'margin:16px 0;padding:14px 16px;border-radius:4px;border:1px solid ';
const BLOCK = {
  valuasi: () => tableHTML([['Metrik Keuangan / Valuasi', '2023A', '2024A', '2025F', '2026F'], ['Pendapatan (Rp Miliar)', '12.500', '14.200', '16.800', '19.500'], ['Laba Bersih (Rp Miliar)', '1.800', '2.100', '2.650', '3.100'], ['EPS (Rp)', '180', '210', '265', '310'], ['P/E Ratio (x)', '15,2x', '13,1x', '10,4x', '8,9x'], ['ROE (%)', '18,5%', '19,2%', '21,0%', '22,4%']], true),
  target: () => `<div style="${BOX}#2f9e6e;background:rgba(47,158,110,.1)"><p style="margin:0 0 8px"><strong>REKOMENDASI: BUY</strong><br>Target Price: Rp 4.500 (+25% Upside)</p><p style="margin:0 0 4px"><strong>Tesis Utama Investasi:</strong></p><ul style="margin:0;padding-left:20px"><li>Pertumbuhan pendapatan konsisten didorong perluasan pangsa pasar dan efisiensi operasional.</li><li>Valuasi relatif menarik dengan potensi ekspansi Multiple P/E menuju rata-rata 5 tahun.</li><li>Neraca keuangan sehat dengan rasio Net Debt to Equity tetap berada di bawah 0,5x.</li></ul></div>`,
  risiko: () => `<div style="${BOX}#d9705f;background:rgba(217,112,95,.1)"><p style="margin:0 0 4px"><strong>Risiko Utama Investasi:</strong></p><ul style="margin:0;padding-left:20px"><li>Volatilitas harga komoditas utama dan nilai tukar mata uang asing.</li><li>Potensi perlambatan permintaan di pasar domestik maupun global.</li><li>Perubahan regulasi tarif perpajakan atau kebijakan pemerintah sektor terkait.</li></ul></div>`,
  garis: () => '<hr>',
};
const OUTLINE = ['Ringkasan', 'Kinerja keuangan', 'Valuasi', 'Katalis', 'Risiko', 'Kesimpulan'].map(t => `<h2>${t}</h2><p><br></p>`).join('');
const SAMPLE = /12\.500[\s\S]*14\.200[\s\S]*16\.800|Rp 4\.500 \(\+25% Upside\)/; // angka bawaan dari blok riset
const KECIL = 'font-size:calc(1em - 3px);line-height:1.5;opacity:.75'; // sumber dan keterangan: 3px di bawah teks utama
const sumber = s => s ? 'Sumber: ' + s.replace(/^sumber\s*:\s*/i, '') : '';
const capText = (ket, src) => [ket && (/[.!?]$/.test(ket) || !src ? ket : ket + '.'), sumber(src)].filter(Boolean).join(' ');
const caption = (src, ket = '') => src || ket ? `<figcaption style="margin-top:6px;${KECIL}">${esc(capText(ket, src))}</figcaption>` : '';

/* ---------- Bersihkan HTML ---------- *
 * Alamat memakai daftar izin, bukan daftar larangan.
 * muat():   HTML -> Editor Visual. CSS, skrip, dan sematan diganti label di tempatnya (isi aslinya di data-simpan),
 *           onclick dan posisi tetap dititipkan di data-x-*. Semuanya kembali seperti semula lewat pulang().
 * tempel:   semua itu dibuang, karena asalnya dari luar.
 * lihat:    untuk pratinjau, tidak ada yang bisa berjalan.
 * Pintu masuknya bersihkan(): dibaca ulang dan dibersihkan lagi sampai hasilnya tidak berubah, karena ada HTML yang
 * artinya berubah waktu dibaca kedua kali (elemen berisi teks mentah, MathML, dan isi HTML di dalam SVG). */
const ALAMAT = /^(href|src|srcset|action|formaction|xlink:href|poster|background|cite|data|ping|longdesc|manifest)$/i;
function amanURL(v, gambar) {
  const s = String(v).replace(/[\u0000-\u0020\u007f-\u00a0\u00ad\u200b-\u200f\u2028-\u202f\u2060\ufeff]/g, '');
  if (!/^[a-z][a-z0-9+.-]*:/i.test(s)) return true;
  return /^(https?|mailto|tel):/i.test(s) || (gambar && /^data:image\/(png|jpe?g|gif|webp|avif|svg\+xml)[;,]/i.test(s));
}
const SIMPAN = 'style,script,link,iframe,object,embed,noscript,template', SEBARIS = 'p,h1,h2,h3,h4,h5,h6,span,a,strong,em,b,i,u,s,sub,sup,pre,code,label,button';
const CAP = { MATH: 'Rumus', STYLE: 'CSS', LINK: 'CSS', SCRIPT: 'Skrip', IFRAME: 'Konten sematan', OBJECT: 'Konten sematan', EMBED: 'Konten sematan', SVG: 'Gambar interaktif' };
const labelSVG = t => `<svg xmlns="http://www.w3.org/2000/svg" width="${t.length * 7 + 20}" height="22"><rect width="100%" height="100%" rx="3" fill="#7f9188" fill-opacity=".25"/><text x="10" y="15" font-family="sans-serif" font-size="12" fill="#7f9188">${esc(t)}</text></svg>`;
function titip(e, doc, kenal) { // elemen yang tidak bisa diedit secara visual jadi label, posisinya tetap
  const asli = e.outerHTML, tag = e.tagName.toUpperCase();
  if (!utuh(asli)) { e.remove(); return 1; }
  kenal.add(asli);
  let nama = CAP[tag] || 'Kode';
  if (/^(IFRAME|EMBED)$/.test(tag)) { try { nama += ' ' + new URL(e.getAttribute('src'), 'https://researchavenir.com').hostname; } catch { /* tanpa alamat */ } }
  const n = doc.createElement(tag === 'SVG' || e.closest(SEBARIS) ? 'img' : 'hr');
  n.setAttribute('data-simpan', asli); n.setAttribute('data-nama', nama);
  if (n.tagName === 'IMG') { n.setAttribute('alt', nama); n.setAttribute('src', 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(tag === 'SVG' ? (/xmlns=/.test(asli) ? asli : asli.replace(/^<svg/i, '<svg xmlns="http://www.w3.org/2000/svg"')) : labelSVG(nama))); }
  const kisi = e.parentElement && e.parentElement.closest('table,ul,ol');
  if (kisi && /^(TABLE|THEAD|TBODY|TFOOT|TR|UL|OL)$/.test(e.parentElement.tagName)) { kisi.before(n); e.remove(); } else e.replaceWith(n);
  return 0;
}
const NS_SVG = 'http://www.w3.org/2000/svg', NS_MATH = 'http://www.w3.org/1998/Math/MathML';
const SVG_BOLEH = /^(svg|g|a|defs|symbol|use|image|path|rect|circle|ellipse|line|polyline|polygon|text|tspan|textPath|linearGradient|radialGradient|stop|clipPath|mask|pattern|marker|filter|fe[A-Z]\w*)$/;
const bacaHTML = h => new DOMParser().parseFromString(h, 'text/html');
const utuh = h => bacaHTML('<body>' + h).body.innerHTML === h && !/<\/noscript[\s\S]*<\/noscript/i.test(h); // artinya sama waktu dibaca ulang
function jinakkan(doc) { // elemen yang isinya bisa berubah jadi elemen lain waktu HTML-nya dibaca ulang
  const B = doc.body;
  all('math *', B).forEach(e => { if (e.namespaceURI !== NS_MATH || /^(mglyph|malignmark|annotation|annotation-xml)$/i.test(e.localName)) e.remove(); });
  all('svg *', B).forEach(e => { if (e.namespaceURI !== NS_SVG || !SVG_BOLEH.test(e.localName)) e.remove(); });
  all('xmp,plaintext,listing', B).forEach(e => { const p = doc.createElement('pre'); p.textContent = e.textContent; e.replaceWith(p); });
  all('noembed,noframes,mglyph,malignmark,annotation-xml,frameset,frame', B).forEach(e => e.remove());
  all('pre,textarea', B).forEach(e => { const n = e.firstChild; if (n && n.nodeType === 3 && /^[\r\n]/.test(n.data)) n.data = n.data.replace(/^[\r\n]+/, ''); });
}
function bersihkan(markup, cara) {
  const kenal = new Set();
  let doc = bacaHTML(markup), lepas = scrub(doc, cara, kenal, true), h = doc.body.innerHTML;
  for (let i = 0; i < 12; i++) {
    doc = bacaHTML(h);
    lepas += scrub(doc, cara, kenal, false);
    const lagi = doc.body.innerHTML;
    if (lagi === h) return { doc, lepas };
    h = lagi;
  }
  const teks = doc.body.textContent; // tidak pernah tenang: sisakan tulisannya saja
  doc.body.textContent = teks;
  return { doc, lepas: lepas + 1 };
}
function scrub(doc, cara, kenal, pertama) {
  const muat = cara === 'muat', B = doc.body;
  let lepas = 0;
  all('*', doc).forEach(e => { // titipan hanya sah kalau dibuat di sini
    if (!pertama && muat && (!e.hasAttribute('data-simpan') || kenal.has(e.getAttribute('data-simpan')))) return;
    for (const a of [...e.attributes]) if (/^data-(simpan|nama|x-)/i.test(a.name)) e.removeAttribute(a.name);
  });
  if (muat) B.prepend(...all('style,link[rel~=stylesheet],script', doc.head));
  all('*', B).forEach(e => { // alamat dan gaya
    const g = /^(img|image|source|picture)$/i.test(e.tagName);
    for (const a of [...e.attributes]) {
      const ok = !ALAMAT.test(a.name) ? !(/^(values|to|from|by)$/i.test(a.name) && /script:/i.test(a.value)) : /^srcset$/i.test(a.name) ? !/(^|,)\s*(?!https?:)[a-z][a-z0-9+.-]*:/i.test(a.value) : amanURL(a.value, g);
      if (ok) continue;
      e.removeAttribute(a.name); lepas++;
      if (g && /^src$/i.test(a.name)) e.remove();
    }
    if (/expression\s*\(|-moz-binding|behavior\s*:|javascript:/i.test(e.getAttribute('style') || '')) e.removeAttribute('style');
  });
  if (muat) {
    all('svg', B).forEach(e => { if (!e.parentElement.closest('svg') && e.querySelector('style,script,animate,animateMotion,animateTransform,set,foreignObject')) lepas += titip(e, doc, kenal); });
    all(SIMPAN, B).forEach(e => { if (e.isConnected && !e.parentElement.closest('object,noscript')) lepas += titip(e, doc, kenal); });
    jinakkan(doc);
    all('math', B).forEach(e => { lepas += titip(e, doc, kenal); });
  } else if (cara === 'lihat') all('iframe,object,embed', B).forEach(e => { const p = doc.createElement('div'); p.className = 'sematan'; p.textContent = 'Konten sematan tampil di situs'; e.replaceWith(p); });
  jinakkan(doc);
  all('meta,title,base,animate,animateMotion,animateTransform,set,foreignObject,foreignobject,' + SIMPAN, doc).forEach(e => e.remove());
  if (cara === 'tempel') all('input,select,textarea,datalist,dialog', B).forEach(e => e.remove());
  all('*', B).forEach(e => {
    if (e.hasAttribute('data-simpan')) return;
    for (const a of [...e.attributes]) if (/^on/i.test(a.name)) { if (muat && pertama) e.setAttribute('data-x-' + a.name.toLowerCase(), a.value); e.removeAttribute(a.name); }
    const st = e.getAttribute('style') || '';
    if (/position\s*:\s*(fixed|sticky)/i.test(st)) { if (muat) e.setAttribute('data-x-posisi', /fixed/i.test(st) ? 'fixed' : 'sticky'); e.setAttribute('style', st.replace(/position\s*:\s*(fixed|sticky)\s*(!important)?;?/gi, '')); }
  });
  const walker = doc.createNodeIterator(B, 128), notes = [];
  while (walker.nextNode()) notes.push(walker.referenceNode);
  notes.forEach(n => n.remove());
  return lepas;
}
/* Skrip, sematan, dan aksi (onclick dan sejenisnya) yang akan ikut terbit. HTML-nya dibaca berulang seperti yang bisa terjadi
   di situs, dan sembunyi berarti ada yang baru muncul di bacaan kedua atau sesudahnya. Tulisan biasa tidak pernah begitu. */
function jejak(markup) {
  const isi = akar => all('*', akar).flatMap(e => e.localName === 'template' && e.content ? [e, ...isi(e.content)] : [e]);
  const hitung = doc => {
    const J = { skrip: 0, sematan: 0, aksi: 0 };
    isi(doc).forEach(e => {
      if (e.localName === 'script' || (e.localName === 'meta' && /refresh/i.test(e.getAttribute('http-equiv') || ''))) J.skrip++;
      if (/^(iframe|object|embed|frame)$/.test(e.localName)) J.sematan++;
      for (const a of e.attributes) if (/^on/i.test(a.name) || (ALAMAT.test(a.name) && !/^srcset$/i.test(a.name) && !amanURL(a.value, true)) || (/^(values|to|from|by)$/i.test(a.name) && /script:/i.test(a.value))) J.aksi++;
    });
    return J;
  };
  const jumlah = J => J.skrip + J.sematan + J.aksi;
  let doc = bacaHTML(markup), h = doc.head.innerHTML + doc.body.innerHTML, J = hitung(doc), sembunyi = /<noscript/i.test(markup) && isi(doc).some(e => [...e.attributes].some(a => /<\/noscript/i.test(a.value)));
  const awal = jumlah(J);
  for (let i = 0; i < 12; i++) {
    doc = bacaHTML(h);
    const K = hitung(doc), lagi = doc.head.innerHTML + doc.body.innerHTML;
    if (jumlah(K) > awal) sembunyi = true;
    if (jumlah(K) > jumlah(J)) J = K;
    if (lagi === h) break;
    h = lagi;
  }
  return { ...J, ada: jumlah(J) > 0, sembunyi };
}
const tanpaSembunyi = markup => pulang(muat(markup).html); // yang ditulis terang-terangan tetap, yang tersembunyi dibuang
function sebutJejak(J) {
  const L = [J.skrip && `${J.skrip} skrip`, J.sematan && `${J.sematan} konten sematan`, J.aksi && `${J.aksi} aksi seperti onclick`].filter(Boolean);
  return L.length > 1 ? L.slice(0, -1).join(', ') + ' dan ' + L.at(-1) : L[0] || '';
}
function muat(markup) {
  const { doc, lepas } = bersihkan(markup, 'muat');
  return { html: doc.body.innerHTML.trim(), lepas, titipan: !!doc.body.querySelector('[data-simpan]') || /\sdata-x-on/.test(doc.body.innerHTML) };
}
function pulang(h) { // kebalikan muat(): label kembali jadi CSS, skrip, dan sematan aslinya
  if (!/data-simpan=|data-x-/.test(h)) return h;
  const t = document.createElement('template'), asli = [];
  t.innerHTML = h;
  all('[data-simpan]', t.content).forEach(e => { e.replaceWith(document.createComment('titip' + asli.length)); asli.push(e.getAttribute('data-simpan')); });
  all('*', t.content).forEach(e => { for (const a of [...e.attributes]) if (/^data-x-/.test(a.name)) { e.removeAttribute(a.name); if (a.name !== 'data-x-posisi') e.setAttribute(a.name.slice(7), a.value); else e.style.position = a.value; } });
  return t.innerHTML.replace(/<!--titip(\d+)-->/g, (_, i) => asli[i]);
}
function untukLihat(markup) {
  const css = all('style', bacaHTML(markup)).filter(e => !e.closest('svg')).map(e => `<style>${e.textContent.replace(/<(?=[/!])/g, '\\3c ')}</style>`).join(''); // </ di dalam CSS tidak bisa menutup tag style
  return { html: bersihkan(markup, 'lihat').doc.body.innerHTML.trim(), css };
}
/* Hasil tempel dari Word, Google Docs, Excel, atau web: bentuknya tetap, gaya bawaannya dibuang */
function cleanPaste(markup) {
  const awal = bacaHTML(markup);
  const semua = e => (e.getAttribute('style') || '').toLowerCase(), css = e => semua(e).replace(/(^|;)\s*mso-[\w-]+\s*:[^;]*/g, ''); // gaya khusus Word, seperti mso-bidi-font-weight, jangan ikut terbaca
  const lokal = all('img', awal).filter(e => !amanURL(e.getAttribute('src') || 'x:', true)).length;
  const { doc } = bersihkan(markup, 'tempel'), B = doc.body;
  if (lokal) toast('Gambar dari Word nggak ikut tertempel. Masukkan lewat Sisipkan, Gambar.');
  // Daftar dari Word aslinya paragraf dengan tanda mso-list
  let list = null;
  const asal = new Map(); // tiap daftar mencatat nomor daftar Word-nya
  all('p,h1,h2,h3,h4,h5,h6', B).forEach(e => {
    const m = semua(e).match(/mso-list:\s*(l\d+)\s+level(\d+)/);
    if (!m || e.closest('td,th')) { list = null; return; }
    const mark = all('span', e).find(x => /mso-list:\s*ignore/.test(semua(x))), sign = mark ? mark.textContent.trim() : '•', tag = /^(\d+|[a-z]|[ivxlc]+)[.)]/i.test(sign) ? 'ol' : 'ul', id = m[1], level = +m[2], buat = () => { const x = doc.createElement(tag); asal.set(x, id); return x; };
    if (mark) mark.remove();
    const li = doc.createElement('li');
    li.append(...e.childNodes);
    if (!list || list.end.nextElementSibling !== e) { const top = buat(); e.before(top); list = { stack: [top], end: top }; }
    while (list.stack.length > level) list.stack.pop();
    const kini = list.stack.length === level && list.stack.at(-1); // jenis tandanya ganti, atau penomorannya mulai lagi: daftar baru
    if (kini && (kini.localName !== tag || (tag === 'ol' && asal.get(kini) !== id))) {
      list.stack.pop();
      if (!list.stack.length) { const top = buat(); list.end.after(top); list = { stack: [top], end: top }; }
    }
    while (list.stack.length < level) { const host = list.stack.at(-1).lastElementChild || list.stack.at(-1).appendChild(doc.createElement('li')), sub = buat(); host.append(sub); list.stack.push(sub); }
    list.stack.at(-1).append(li);
    e.remove();
  });
  // Tebal, miring, dan kawan-kawan yang ditulis sebagai CSS dijadikan tag
  all('b[id^=docs-internal],b,strong', B).forEach(e => { if (/font-weight:\s*(normal|[1-4]00)/.test(css(e))) e.replaceWith(...e.childNodes); });
  all('span,font', B).forEach(e => {
    const s = css(e), inA = e.closest('a') || e.querySelector('a'), wraps = [];
    if (/font-weight:\s*(bold|[6-9]00)/.test(s) && !e.closest('h1,h2,h3,h4,h5,h6,th')) wraps.push('strong');
    if (/font-style:\s*italic/.test(s)) wraps.push('em');
    if (/text-decoration[^;]*underline/.test(s) && !inA) wraps.push('u');
    if (/text-decoration[^;]*line-through/.test(s)) wraps.push('s');
    if (/vertical-align:\s*super/.test(s)) wraps.push('sup');
    if (/vertical-align:\s*sub/.test(s)) wraps.push('sub');
    let kids = [...e.childNodes];
    if (kids.some(k => k.textContent.trim())) wraps.forEach(w => { const n = doc.createElement(w); n.append(...kids); e.append(n); kids = [n]; });
    e.replaceWith(...e.childNodes);
  });
  all('svg,math', B).forEach(e => e.remove());
  all('table', B).forEach(t => { if (t.closest('td,th')) t.replaceWith(...all('td,th', t).flatMap(c => [...c.childNodes, doc.createTextNode(' ')])); });
  all('*', B).forEach(e => {
    if (!e.isConnected) return;
    const al = (css(e).match(/text-align:\s*(center|right|justify)/) || [])[1] || (/^(center|right|justify)$/i.test(e.getAttribute('align') || '') && e.getAttribute('align'));
    for (const a of [...e.attributes]) if (!/^(href|src|alt|colspan|rowspan)$/i.test(a.name)) e.removeAttribute(a.name);
    if (al && /^(P|H\d|TD|TH|DIV|LI)$/.test(e.tagName)) e.style.textAlign = al.toLowerCase();
    if (/:/.test(e.tagName) || /^(CENTER|SECTION|ARTICLE|MAIN|HEADER|FOOTER|ASIDE|FORM|LABEL|BUTTON|SVG)$/.test(e.tagName) || (e.tagName === 'A' && !e.getAttribute('href'))) e.replaceWith(...e.childNodes);
  });
  all('br.Apple-interchange-newline', B).forEach(e => e.remove());
  all('div', B).reverse().forEach(e => { if ([...e.children].some(c => BLOCKS.includes(c.tagName))) e.replaceWith(...e.childNodes); else { const p = doc.createElement('p'); if (e.getAttribute('style')) p.setAttribute('style', e.getAttribute('style')); p.append(...e.childNodes); e.replaceWith(p); } });
  all('ul>ul,ul>ol,ol>ul,ol>ol', B).forEach(e => { if (e.previousElementSibling) e.previousElementSibling.append(e); });
  all('li>p', B).forEach(e => { if (e.nextElementSibling && e.nextElementSibling.tagName === 'P') e.after(doc.createElement('br')); e.replaceWith(...e.childNodes); });
  all('table', B).forEach(t => { adopt(t); if (!t.rows.length) return t.remove(); const box = doc.createElement('div'); box.setAttribute('style', SCROLL); t.replaceWith(box); box.append(t); });
  all('p,h1,h2,h3,h4,h5,h6', B).forEach(e => { if (!e.textContent.replace(/\u00a0/g, ' ').trim() && !e.querySelector('img') && !e.closest('td,th')) e.remove(); });
  if ([...B.children].some(c => BLOCKS.includes(c.tagName))) [...B.children].filter(e => e.tagName === 'BR').forEach(e => { // baris kosong Google Docs
    const tepi = d => { let n = e[d]; while (n && n.nodeType === 3 && !n.data.trim()) n = n[d]; return !n || (n.nodeType === 1 && (n.tagName === 'BR' || BLOCKS.includes(n.tagName))); };
    if (tepi('previousSibling') || tepi('nextSibling')) e.remove();
  });
  return bersihkan(B.innerHTML, 'tempel').doc.body.innerHTML.replace(/\r?\n/g, ' ').trim();
}
