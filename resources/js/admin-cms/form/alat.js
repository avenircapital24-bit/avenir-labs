/* ================= ALAT EDITOR: jendela kecil, panel samping, versi, pintasan ================= */
/* ---- Jendela isian serbaguna ---- */
let askDone = null;
function ask(title, fields, ok, done) {
  $('d-tanya-t').textContent = title;
  $('q-isi').innerHTML = fields.map(f => `<div class="field"><label class="label" for="q-${f.id}"><span>${esc(f.label)}</span></label>${f.area ? `<textarea class="in" id="q-${f.id}" rows="4" placeholder="${esc(f.ph || '')}">${esc(f.val || '')}</textarea>` : `<input class="in" id="q-${f.id}" type="text" autocomplete="off" placeholder="${esc(f.ph || '')}" value="${esc(f.val || '')}">`}${f.help ? `<p class="help">${esc(f.help)}</p>` : ''}</div>`).join('');
  $('q-ok').textContent = ok;
  askDone = () => { const v = {}; fields.forEach(f => { v[f.id] = $('q-' + f.id).value.trim(); }); const err = done(v); if (typeof err === 'string') return toast(err); close('d-tanya'); };
  open('d-tanya');
  $('q-' + fields[0].id).focus();
}
$('q-ok').addEventListener('click', () => askDone && askDone());
$('q-isi').addEventListener('keydown', e => { if (e.key === 'Enter' && e.target.tagName === 'INPUT') { e.preventDefault(); askDone(); } });

/* ---- Jendela pilihan di bawah tombol, jadi lembar bawah di HP ---- */
const COLORS = '000000 e60000 ff9900 ffff00 008a00 0066cc 9933ff ffffff facccc ffebcc ffffcc cce8cc cce0f5 ebd6ff bbbbbb f06666 ffc266 ffff66 66b966 66a3e0 c285ff 888888 a10000 b26b00 b2b200 006100 0047b2 6b24b2 444444 5c0000 663d00 666600 003700 002966 3d1466'.split(' ').map(c => '#' + c);
const AMAN = [['#1f9d6b', 'Hijau'], ['#d9534a', 'Merah'], ['#c98a12', 'Emas'], ['#2f86c9', 'Biru'], ['#8a6fd1', 'Ungu'], ['#7d8c85', 'Abu']]; // terbaca di latar gelap maupun terang
const LATAR = [['rgba(47,158,110,.18)', 'Hijau'], ['rgba(217,83,74,.18)', 'Merah'], ['rgba(201,138,18,.2)', 'Emas'], ['rgba(47,134,201,.18)', 'Biru'], ['rgba(127,145,136,.18)', 'Abu']];
const SIMBOL = [['Mata uang', 'Rp US$ € £ ¥ S$ ₩ ₹'], ['Hitungan', '± × ÷ ≈ ≠ ≤ ≥ % ‰ √ ∞ Σ Δ'], ['Rasio dan statistik', 'α β μ σ ρ ½ ¼ ¾ ² ³'], ['Arah', '▲ ▼ ↑ ↓ → ← ↗ ↘'], ['Tanda baca', '“ ” ‘ ’ – — … • § † ° © ® ™']];
const BAGIAN = {
  ringkas: ['Ringkasan investasi', 'Tesis, angka kunci, rekomendasi', () => `<h2>Ringkasan investasi</h2><p>[Tulis tesis utama dalam dua kalimat]</p><ul><li>[Angka yang paling mendukung tesis]</li><li>[Hal yang belum dihargai pasar]</li><li>[Risiko yang bisa membatalkan tesis]</li></ul>`],
  kinerja: ['Kinerja kuartal', 'Tabel YoY dan QoQ kosong', () => `<h2>Kinerja kuartal</h2><p>[Apa yang berubah dan apa penyebabnya]</p>${tableHTML([['Rp miliar', '3Q26', '2Q26', '3Q25', 'QoQ', 'YoY'], ['Pendapatan', '', '', '', '', ''], ['Laba kotor', '', '', '', '', ''], ['Laba usaha', '', '', '', '', ''], ['Laba bersih', '', '', '', '', '']], true)}<p data-sumber="1" style="margin:-6px 0 16px;${KECIL}">Sumber: [nama laporan]</p>`],
  peer: ['Perbandingan emiten', 'P/E, PBV, ROE, yield', () => `<h2>Perbandingan emiten</h2><p>[Kenapa pembandingnya ini]</p>${tableHTML([['Emiten', 'P/E (x)', 'PBV (x)', 'ROE (%)', 'Yield (%)'], ['', '', '', '', ''], ['', '', '', '', ''], ['', '', '', '', '']], true)}<p data-sumber="1" style="margin:-6px 0 16px;${KECIL}">Sumber: [nama sumber dan tanggal]</p>`],
  skenario: ['Tiga skenario harga', 'Bull, base, bear', () => `<h2>Tiga skenario harga</h2>${tableHTML([['Skenario', 'Asumsi utama', 'Target harga', 'Peluang'], ['Bull', '[asumsi]', '', ''], ['Base', '[asumsi]', '', ''], ['Bear', '[asumsi]', '', '']], true)}<p>[Skenario mana yang dipakai dan kenapa]</p>`],
  katalis: ['Katalis dan jadwal', 'Kejadian yang ditunggu', () => `<h2>Katalis dan jadwal</h2>${tableHTML([['Kejadian', 'Waktu', 'Dampak yang ditunggu'], ['', '', ''], ['', '', ''], ['', '', '']], true)}`],
  risiko: ['Risiko dan pembatal tesis', 'Apa yang bikin salah', () => `<h2>Risiko</h2><ul><li>[Risiko pertama dan ukuran dampaknya]</li><li>[Risiko kedua dan ukuran dampaknya]</li></ul><p>[Angka atau kejadian yang akan mengubah pandangan ini]</p>`],
};
const row = (cmd, arg, name, small = '', on = false) => `<button type="button" class="opt-row" data-cmd="${cmd}" data-arg="${esc(arg)}" aria-pressed="${on}"><b>${name}</b>${small ? `<small>${small}</small>` : ''}</button>`;
const sw = (c, n) => `<button type="button" data-warna="${c}" style="background:${c}" aria-label="${n}" title="${n}"></button>`;
const POP = {
  gaya: () => ['Gaya', `<div class="gaya-list">${['normal', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'blockquote', 'pre', 'kotak', 'sumber'].map(k => `<button type="button" class="opt-row g-${k}" data-cmd="${k}"><b>${NAMA[k === 'normal' ? 'p' : k]}</b></button>`).join('')}</div>`],
  warna: () => ['Warna teks', `<p>Aman di latar gelap dan terang</p><div class="colors six">${AMAN.map(([c, n]) => sw(c, n)).join('')}</div><p>Semua warna</p><div class="colors">${COLORS.map(c => sw(c, 'Warna ' + c)).join('')}</div><div class="pop-foot"><label class="link">Warna sendiri<input type="color" data-sendiri value="#1f9d6b"></label><button type="button" class="link" data-warna="">Hapus warna</button></div>`],
  stabilo: () => ['Warna latar atau stabilo', `<p>Aman di latar gelap dan terang</p><div class="colors six">${LATAR.map(([c, n]) => sw(c, n)).join('')}</div><p>Semua warna</p><div class="colors">${COLORS.map(c => sw(c, 'Warna ' + c)).join('')}</div><div class="pop-foot"><label class="link">Warna sendiri<input type="color" data-sendiri value="#f0c057"></label><button type="button" class="link" data-warna="">Hapus warna</button></div>`],
  kapital: () => ['Huruf besar kecil', row('kapital', 'kalimat', 'Awal kalimat besar') + row('kapital', 'kecil', 'huruf kecil semua') + row('kapital', 'besar', 'HURUF BESAR SEMUA') + row('kapital', 'kata', 'Tiap Kata Diawali Huruf Besar')],
  spasi: ed => { const e = (ed.linesNow()[0] || { l: { el: { style: {} } } }).l.el; return ['Spasi baris', [['', 'Bawaan', '1,7'], ['1.15', '1,15', 'Rapat'], ['1.5', '1,5', ''], ['2', '2,0', 'Renggang']].map(([v, n, s]) => row('baris', v, n, s, e.style.lineHeight === v)).join('') + '<p>Jarak paragraf</p>' + row('jarakatas', '16px', 'Tambah jarak di atas', '16') + row('jarakbawah', '24px', 'Tambah jarak di bawah', '24') + row('jarakbawah', '4px', 'Rapatkan jarak di bawah', '4')]; },
  daftar: () => ['Gaya daftar', '<p>Poin</p><div class="tiles">' + [['disc', '•'], ['circle', '○'], ['square', '▪'], ['"– "', '–']].map(([v, n]) => `<button type="button" data-cmd="daftar" data-arg='ul ${v}' aria-label="Poin ${n}">${n}</button>`).join('') + '</div><p>Angka dan huruf</p><div class="tiles">' + [['decimal', '1.'], ['lower-alpha', 'a.'], ['upper-alpha', 'A.'], ['lower-roman', 'i.'], ['upper-roman', 'I.']].map(([v, n]) => `<button type="button" data-cmd="daftar" data-arg="ol ${v}" aria-label="Urutan ${n}">${n}</button>`).join('') + '</div><p>Tekan Tab di dalam daftar buat turun satu tingkat, Shift+Tab buat naik.</p>' + row('indent', '', 'Turun satu tingkat') + row('outdent', '', 'Naik satu tingkat') + '<button type="button" class="opt-row" data-mulai><b>Mulai dari angka lain</b></button>'],
  tabel: () => ['Tabel', `<div class="kisi" data-kisi>${Array.from({ length: 64 }, (_, i) => `<button type="button" data-r="${(i >> 3) + 1}" data-c="${(i & 7) + 1}" tabindex="${i ? -1 : 0}" aria-label="${(i >> 3) + 1} baris, ${(i & 7) + 1} kolom"></button>`).join('')}</div><p data-ukuran>Pilih ukurannya</p>${row('tabel', '', 'Ukuran lain atau copas dari Excel')}${row('valuasi', '', 'Tabel Valuasi', 'Angka contoh')}`],
  simbol: () => ['Simbol', SIMBOL.map(([g, s]) => `<p>${g}</p><div class="tiles">${s.split(' ').map(x => `<button type="button" data-cmd="simbol" data-arg="${x}">${x}</button>`).join('')}</div>`).join('')],
  bagian: () => ['Bagian riset', Object.entries(BAGIAN).map(([k, b]) => `<button type="button" class="opt-row two" data-bagian="${k}"><b>${b[0]}</b><small>${b[1]}</small></button>`).join('') + row('kerangka', '', 'Kerangka Riset', 'Enam subjudul')],
  artikel: () => ['Link ke artikel Avenir', '<input class="in" data-cari="artikel" type="text" placeholder="Cari judul artikel" aria-label="Cari judul artikel" autocomplete="off"><div data-hasil></div><p>Contoh 30 judul terbit per 23 Des 2026. Di situs, pencariannya perlu disambungkan ke database.</p>'],
  emiten: () => ['Sebut emiten', '<input class="in" data-cari="emiten" type="text" placeholder="Kode atau nama, misalnya BBRI" aria-label="Cari emiten" autocomplete="off"><div data-hasil></div>'],
  garis: ed => { const t = ed.tableNow(), v = t && t.dataset.garis || 'baris'; return ['Garis tabel', [['baris', 'Garis antar baris'], ['semua', 'Semua garis'], ['luar', 'Garis luar saja'], ['tanpa', 'Tanpa garis']].map(([k, n]) => row('t:garis', k, n, '', v === k)).join('')]; },
  jarak: ed => { const t = ed.tableNow(), v = t && t.dataset.jarak || 'normal', f = t && t.style.fontSize; return ['Jarak dan ukuran isi sel', [['rapat', 'Rapat'], ['normal', 'Normal'], ['lega', 'Lega']].map(([k, n]) => row('t:jarak', k, n, '', v === k)).join('') + '<p>Ukuran huruf tabel</p>' + [['.78em', 'Kecil'], ['.86em', 'Sedang'], ['1em', 'Sama dengan tulisan']].map(([k, n]) => row('t:huruf', k, n, '', f === k || '0' + k === f)).join('')]; },
  isi: () => ['Warna sel', `<div class="colors six">${LATAR.map(([c, n]) => sw(c, n)).join('')}</div><div class="pop-foot"><button type="button" class="link" data-warna="">Hapus warna sel</button></div>`],
  gabung: () => ['Gabung sel', row('t:gabung', '', 'Gabung sel terpilih') + row('t:kanan', '', 'Gabung ke kanan') + row('t:bawah', '', 'Gabung ke bawah') + row('t:pisah', '', 'Pisahkan sel')],
  pilih: () => ['Pilih', row('t:baris', '', 'Satu baris') + row('t:kolom', '', 'Satu kolom') + row('t:semua', '', 'Seluruh tabel')],
  hitung: () => ['Hitung dari angka di atasnya', row('t:hitung', 'jumlah', 'Jumlah') + row('t:hitung', 'rata', 'Rata-rata')],
  ratatabel: () => ['Posisi isi sel', row('t:tegak', 'top', 'Atas') + row('t:tegak', 'middle', 'Tengah') + row('t:tegak', 'bottom', 'Bawah') + row('t:angka', '', 'Rapikan rata angka', 'Angka ke kanan')],
};
const pop = $('pop'), P0 = { name: '', ed: null, from: null };
function closePop() { if (pop.hidden) return; pop.hidden = true; if (P0.from) P0.from.setAttribute('aria-expanded', false); document.body.classList.remove('is-pop'); P0.name = ''; }
function openPop(name, ed, anchor) {
  if (P0.name === name && P0.from === anchor) return closePop();
  closePop();
  const [title, html] = POP[name](ed);
  Object.assign(P0, { name, ed, from: anchor && anchor.getBoundingClientRect ? anchor : null });
  pop.innerHTML = `<header><h3>${title}</h3><button type="button" class="ib" data-pop-tutup aria-label="Tutup">${icon('x')}</button></header><div class="pop-body">${html}</div>`;
  pop.setAttribute('aria-label', title);
  pop.dataset.isi = name;
  pop.hidden = false;
  pop.style.cssText = '';
  if (P0.from) P0.from.setAttribute('aria-expanded', true);
  if (wide()) {
    const b = P0.from && P0.from.isConnected ? P0.from.getBoundingClientRect() : ed.range ? caretRect(ed.range) : ed.root.getBoundingClientRect(), w = pop.offsetWidth, h = pop.offsetHeight;
    pop.style.left = Math.max(8, Math.min(b.left, innerWidth - w - 8)) + 'px';
    pop.style.top = Math.max(8, b.bottom + 6 + h > innerHeight - 8 && b.top - 6 - h > 8 ? b.top - 6 - h : Math.min(b.bottom + 6, Math.max(8, innerHeight - h - 8))) + 'px';
  } else document.body.classList.add('is-pop');
  const s = pop.querySelector('[data-cari]');
  if (s) { hits(''); if (wide()) s.focus(); }
}
async function hits(q) {
  const kind = pop.querySelector('[data-cari]').dataset.cari, out = pop.querySelector('[data-hasil]');
  if (kind === 'artikel') {
    let L;
    try { L = await API.searchArticles(q); } catch (e) { out.innerHTML = `<p>Pencariannya gagal (${esc(e.message)}).</p>`; return; }
    if (!pop.contains(out) || pop.querySelector('[data-cari]').value !== q) return; // sudah mengetik kata lain
    out.innerHTML = L.slice(0, 6).map(a => `<button type="button" class="opt-row two" data-link="${esc(a.u)}" data-teks="${esc(a.t)}"><b>${esc(a.t)}</b><small>${a.u.startsWith('/katalog') ? 'Katalog riset' : 'Artikel'}</small></button>`).join('') || '<p>Nggak ketemu. Coba kata lain dari judulnya.</p>';
  } else {
    const k = q.trim().toLowerCase(), L = k ? TICKERS.filter(t => t.code.toLowerCase().startsWith(k) || t.name.toLowerCase().includes(k)).slice(0, 6) : [];
    out.innerHTML = L.map(t => `<button type="button" class="opt-row two" data-sebut="${esc(t.name ? `${t.name} (${t.code})` : t.code)}"><b>${t.code}</b><small>${esc(t.name || t.sector)}</small></button>`).join('') || (k ? '<p>Nggak ketemu.</p>' : '<p>Ketik kode atau nama perusahaannya.</p>');
  }
}
pop.addEventListener('mousedown', e => { if (!e.target.closest('input')) e.preventDefault(); });
pop.addEventListener('input', e => { if (e.target.dataset.cari) hits(e.target.value); });
pop.addEventListener('change', e => { if ('sendiri' in e.target.dataset) { const { ed, name } = P0; closePop(); ed.paint(name === 'warna' ? 'color' : 'bg', e.target.value); } });
const lit = b => { const r = +b.dataset.r, c = +b.dataset.c; all('[data-kisi] button', pop).forEach(x => x.classList.toggle('on', +x.dataset.r <= r && +x.dataset.c <= c)); pop.querySelector('[data-ukuran]').textContent = `${r} baris x ${c} kolom`; };
for (const t of ['mouseover', 'focusin']) pop.addEventListener(t, e => { const b = e.target.closest('[data-kisi] button'); if (b) lit(b); });
pop.addEventListener('pointermove', e => { if (!pop.querySelector('[data-kisi]') || !document.elementFromPoint) return; const b = document.elementFromPoint(e.clientX, e.clientY), k = b && b.closest && b.closest('[data-kisi] button'); if (k) lit(k); });
pop.addEventListener('keydown', e => {
  if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); closePop(); return; }
  const b = e.target.closest('[data-kisi] button'), d = { ArrowRight: 1, ArrowLeft: -1, ArrowDown: 8, ArrowUp: -8 }[e.key];
  if (b && d) { e.preventDefault(); const L = all('[data-kisi] button', pop), n = L[L.indexOf(b) + d]; if (n) n.focus(); }
});
pop.addEventListener('click', e => {
  const b = e.target.closest('button');
  if (!b) return;
  const { ed, name } = P0, d = b.dataset;
  if ('popTutup' in d) return closePop();
  if (d.r) { closePop(); ed.insert(tableHTML(Array.from({ length: +d.r }, () => Array(+d.c).fill('')), +d.r > 1), true); return ed.tabTo('tabel'); }
  if (d.bagian) { closePop(); return ed.insert(BAGIAN[d.bagian][2]()); }
  if (d.link) { closePop(); return linkTo(ed, 'https://researchavenir.com' + d.link, d.teks); }
  if (d.sebut) { closePop(); return ed.type(d.sebut); }
  if ('mulai' in d) { closePop(); return ask('Mulai dari angka', [{ id: 'q', label: 'Angka pertama', val: '1' }], 'Terapkan', v => { if (!(parseInt(v.q, 10) > 0)) return 'Isi angka, misalnya 4.'; ed.cmd('mulai', parseInt(v.q, 10)); }); }
  if ('warna' in d) { if (name !== 'isi') closePop(); return name === 'isi' ? (closePop(), ed.cmd('t:isi', d.warna)) : ed.paint(name === 'warna' ? 'color' : 'bg', d.warna); }
  if (d.cmd) { if (name !== 'simbol') closePop(); ed.cmd(d.cmd, d.arg); }
});
document.addEventListener('pointerdown', e => { if (!pop.hidden && !e.target.closest('#pop,[data-pop]')) closePop(); });

/* ---- Link ---- */
let linkOf = null;
function openLink(ed) {
  target = ed;
  const m = ed.marksAt(), L = ed.linesNow(), r = ed.cur();
  linkOf = m.a ? (() => { const n = r.startContainer; return (n.nodeType === 1 ? n.childNodes[r.startOffset] || n : n.parentElement).closest ? (n.nodeType === 1 ? n.childNodes[r.startOffset] || n : n.parentElement).closest('a') : null; })() : null;
  $('l-teks').value = linkOf ? linkOf.textContent : r && !r.collapsed ? r.toString().replace(/\u200b/g, '') : '';
  $('l-teks').disabled = !linkOf && L.length > 1;
  $('l-url').value = m.a ? m.a.getAttribute('href') : '';
  $('l-hapus').hidden = !m.a;
  open('d-link');
  $('l-url').focus();
}
function linkTo(ed, url, text) { // pakai teks terpilih kalau ada
  const a = document.createElement('a');
  a.href = url;
  const L = ed.linesNow().filter(x => x.to > x.from);
  ed.act(() => {
    if (L.length && (!text || L.length > 1 || ed.cur().toString().replace(/\u200b/g, '') === text || text === null)) { L.forEach(x => mapRuns(x.l, x.from, x.to, q => ({ m: { ...q.m, a } }))); ed.reselect(L); }
    else { a.textContent = text || url; const f = document.createDocumentFragment(); f.append(a); ed.putInline(f); }
  });
}
$('l-ok').addEventListener('click', () => {
  let url = val('l-url');
  if (!url) return toast('Isi URL-nya dulu.');
  if (!amanURL(url)) return toast('Alamat ini nggak bisa dipakai.');
  if (!/^([a-z][a-z0-9+.-]*:|\/|#)/i.test(url)) url = 'https://' + url;
  const text = val('l-teks');
  close('d-link');
  if (linkOf && linkOf.isConnected) target.act(() => { linkOf.setAttribute('href', url); if (text && linkOf.textContent !== text) linkOf.textContent = text; });
  else linkTo(target, url, $('l-teks').disabled ? null : text);
});
$('l-hapus').addEventListener('click', () => { close('d-link'); target.act(() => { if (linkOf && linkOf.isConnected) linkOf.replaceWith(...linkOf.childNodes); else target.linesNow().forEach(x => mapRuns(x.l, x.from, x.to, q => { const m = { ...q.m }; delete m.a; return { m }; })); }); });

/* ---- Gambar: baru atau mengubah yang ada ---- */
let figOf = null;
const splitCap = f => { const c = f && f.querySelector('figcaption'), t = c ? c.textContent.trim() : '', m = t.match(/^(.*?)\s*sumber\s*:\s*(.*)$/i); return m ? [m[1].trim(), m[2].trim()] : [t, '']; };
function openImage(ed, fig) {
  target = ed;
  figOf = fig || null;
  const im = fig && (fig.tagName === 'IMG' ? fig : fig.querySelector('img')), [k, s] = splitCap(fig);
  resetFile($('i-file'));
  $('i-alt').value = im ? im.alt : '';
  $('i-ket').value = k;
  $('i-sumber').value = s;
  $('i-shot').hidden = !im;
  if (im) $('i-shot').innerHTML = `<img alt="" src="${esc(im.src)}">`;
  $('d-gambar-t').textContent = fig ? 'Ubah Gambar' : 'Sisipkan Gambar';
  $('i-ok').textContent = fig ? 'Simpan Gambar' : 'Sisipkan Gambar';
  open('d-gambar');
}
$('i-file').addEventListener('change', async () => {
  const f = $('i-file').files[0];
  if (!f) { $('i-shot').hidden = !figOf; return; }
  $('i-shot').hidden = false;
  $('i-shot').innerHTML = `<img alt="" src="${esc(await readURL(f))}">`;
});
$('i-ok').addEventListener('click', async () => {
  const f = $('i-file').files[0];
  if (!f && !figOf) return toast('Pilih gambarnya dulu.');
  const b = $('i-ok'), src = f ? (b.disabled = true, await unggah(f)) : '';
  b.disabled = false;
  if (f && !src) return;
  close('d-gambar');
  if (!figOf) return target.insert(figure(src, val('i-alt'), val('i-sumber'), val('i-ket')));
  target.act(() => {
    let fig = figOf;
    if (fig.tagName === 'IMG') { const w = document.createElement('figure'); w.style.margin = '16px 0'; fig.before(w); w.append(fig); const q = w.parentElement; if (q.tagName === 'P') { q.after(w); if (!q.textContent.trim() && !q.children.length) q.remove(); } fig = w; }
    const im = fig.querySelector('img');
    if (src) im.src = src;
    im.alt = val('i-alt');
    all('figcaption', fig).forEach(c => c.remove());
    fig.append(node(caption(val('i-sumber'), val('i-ket'))));
  });
});

/* ---- Tabel dengan ukuran sendiri atau dari Excel ---- */
function openTable(ed) { target = ed; $('t-data').value = ''; open('d-tabel'); }
$('t-ok').addEventListener('click', () => {
  const head = $('t-head').checked;
  let rows = parseTable($('t-data').value);
  if (!rows.length) {
    const r = Math.min(50, Math.max(1, parseInt(val('t-baris'), 10) || 3)), c = Math.min(12, Math.max(1, parseInt(val('t-kolom'), 10) || 3));
    rows = Array.from({ length: r }, () => Array(c).fill(''));
    if (head) rows.unshift(Array.from({ length: c }, (_, i) => `Header ${i + 1}`));
  }
  close('d-tabel');
  target.insert(tableHTML(rows, head), true);
  target.tabTo('tabel');
});

/* ---- Tampilan kerja: ukuran huruf di editor. Tidak ikut ke artikel ---- */
const view = { zoom: 100, goal: { a: 1000, k: 0 } };
try { Object.assign(view, JSON.parse(localStorage.getItem('avenir-tampilan') || '{}')); } catch { /* bawaan */ }
const goalOf = p => view.goal[p] || 0;
function saveView() { try { localStorage.setItem('avenir-tampilan', JSON.stringify(view)); } catch { /* tidak apa-apa */ } }
function syncView() {
  document.documentElement.style.setProperty('--zoom', view.zoom / 100);
  all('[data-zoom="0"]').forEach(b => { b.textContent = view.zoom + '%'; });
}
/* ---- Mode gelap atau terang, pilihannya dipakai bersama dashboard dan halaman depan lewat localStorage "avenir-theme" ---- */
const temaNow = () => document.documentElement.dataset.theme === 'terang' ? 'terang' : 'gelap';
function setTema(t, simpan) {
  document.documentElement.dataset.theme = t;
  if (simpan) try { localStorage.setItem('avenir-theme', t === 'terang' ? 'light' : 'dark'); } catch { /* tidak apa-apa */ }
  const kata = `Gunakan mode ${t === 'terang' ? 'gelap' : 'terang'}`; // matahari saat gelap, bulan saat terang, seperti beranda
  all('[data-tema]').forEach(b => { b.setAttribute('aria-label', kata); b.title = kata; const [sun, moon] = all('svg', b); sun.toggleAttribute('hidden', t === 'terang'); moon.toggleAttribute('hidden', t !== 'terang'); });
  if (ED[page]) { grow(); ED[page].drawOver(); }
}
const gantiTema = () => setTema(temaNow() === 'terang' ? 'gelap' : 'terang', true);
document.addEventListener('click', e => { if (e.target.closest('[data-tema]')) gantiTema(); });
addEventListener('storage', e => { if (e.key === 'avenir-theme') setTema(e.newValue === 'light' ? 'terang' : 'gelap'); });

/* ---- Hitungan tulisan ---- */
function openStats(ed) {
  const B = ed.isRaw() ? new DOMParser().parseFromString(ed.get(), 'text/html').body : ed.body, t = (B.textContent || '').replace(/\u200b/g, ''), n = wordsIn(B), goal = goalOf(ed.p);
  const par = all('p,li', B).filter(e => e.textContent.trim()).length, rows = [['Kata', n], ['Karakter dengan spasi', t.length], ['Karakter tanpa spasi', t.replace(/\s/g, '').length], ['Paragraf dan butir', par], ['Heading', all('h1,h2,h3,h4,h5,h6', B).length], ['Tabel', all('table', B).length], ['Gambar dan grafik', all('img', B).length], ['Waktu baca', `${Math.max(n ? 1 : 0, Math.round(n / 200))} menit`]];
  target = ed;
  $('h-isi').innerHTML = rows.map(([a, b]) => `<li><span>${a}</span><b>${typeof b === 'number' ? b.toLocaleString('id-ID') : b}</b></li>`).join('');
  all('#h-target button').forEach(b => b.setAttribute('aria-pressed', +b.dataset.v === goal));
  open('d-hitung');
}
$('h-target').addEventListener('click', e => { const b = e.target.closest('button'); if (!b) return; view.goal = { ...view.goal, [target.p]: +b.dataset.v }; saveView(); all('#h-target button').forEach(x => x.setAttribute('aria-pressed', x === b)); target.changed(true); });

/* ---- Versi: salinan berkala di perangkat ini ---- */
const VKEY = 'avenir-versi-v1' + SIMPANAN;
const loadVersions = () => { let v = null; try { v = JSON.parse(localStorage.getItem(VKEY)); } catch { /* rusak, dianggap kosong */ } const L = k => v && Array.isArray(v[k]) ? v[k].filter(x => x && typeof x.h === 'string' && x.at) : []; return Object.fromEntries(Object.keys(FORM).map(k => [k, L(k)])); };
const banyakVersi = v => Object.keys(FORM).reduce((n, k) => n + (Array.isArray(v[k]) ? v[k].length : 0), 0), versiTertua = v => Object.keys(FORM).filter(k => Array.isArray(v[k]) && v[k].length).sort((x, y) => v[x][0].at - v[y][0].at)[0];
function storeVersions(v) { // kalau penyimpanan penuh, versi paling lama dibuang dulu
  const L = JSON.stringify(v);
  for (;;) {
    try { localStorage.setItem(VKEY, JSON.stringify(v)); return true; }
    catch { if (banyakVersi(v) < 2) { try { localStorage.setItem(VKEY, L); } catch { /* tetap yang lama */ } return false; } v[versiTertua(v)].shift(); }
  }
}
function simpanVersi(p, isi, label = '') { // isi: { h, n, raw }
  if (!isi.h && !isi.utuh) return false;
  const v = loadVersions(), last = v[p].at(-1);
  if (last && last.h === isi.h && (!isi.utuh || !last.utuh || JSON.stringify(last.utuh) === JSON.stringify(isi.utuh))) { if (!label) return true; last.label = label; last.u = $(p + '-terbit').value; if (isi.utuh) { last.utuh = isi.utuh; last.t = isi.t === undefined ? val(p + '-judul') : isi.t; } return storeVersions(v); }
  v[p].push({ at: Date.now(), n: isi.n, h: isi.h, raw: isi.raw, t: isi.t === undefined ? val(p + '-judul') : isi.t, u: $(p + '-terbit').value, label, ...(isi.utuh ? { utuh: isi.utuh } : {}) });
  while (v[p].length > 20) { const i = v[p].findIndex(x => !x.label); v[p].splice(i < 0 ? 0 : i, 1); }
  return storeVersions(v);
}
const saveVersion = (p, label) => simpanVersi(p, { h: ED[p].get(), n: ED[p].count(), raw: ED[p].isRaw() }, label);
const JEDA = 3 * 60000;
function autoVersion() { // tiap 3 menit. Tulisan yang banyak terhapus disimpan sendiri oleh editor, dari isi sebelum hilang
  for (const p in ED) {
    const last = loadVersions()[p].at(-1);
    if (!ED[p].empty() && (!last || (Date.now() - last.at > JEDA && last.h !== ED[p].get()))) saveVersion(p);
  }
}

/* ---- Cek tulisan ---- */
const KUARTAL = /\b([1-4])K\s?[’']?((?:20)?\d{2})(?!\d)/g;
function review(ed) {
  const L = [], B = ed.body, lines = linesOf(B), each = (re, fn) => lines.forEach(l => { for (const m of lineText(l).matchAll(re)) fn(l, m); });
  const add = (title, note, spots, fix) => { if (spots.length) L.push({ title, note, spots, fix }); };
  const Q = [], S = [], D = [], K = [];
  each(KUARTAL, (l, m) => Q.push({ l, from: m.index, to: m.index + m[0].length, now: m[0], fix: `${m[1]}Q${m[2]}` }));
  each(/ {2,}| +(?=[,.;:!?](?:\s|$))/g, (l, m) => S.push({ l, from: m.index, to: m.index + m[0].length, now: lineText(l).slice(Math.max(0, m.index - 12), m.index + 12).trim(), fix: /^[,.;:!?]/.test(lineText(l).slice(m.index + m[0].length)) ? '' : ' ' }));
  each(/(?<![\p{L}\p{N}-])(\p{L}{2,}) \1(?![\p{L}\p{N}-])/giu, (l, m) => D.push({ l, from: m.index, to: m.index + m[0].length, now: m[0] }));
  each(/\[[^\]\d][^\]]{2,}\]/g, (l, m) => K.push({ l, from: m.index, to: m.index + m[0].length, now: m[0] }));
  add('Kuartal ditulis K', 'Ditulis Q supaya nggak terbaca ribuan', Q, 'Ganti semua jadi Q');
  add('Teks panduan belum diganti', 'Masih ada isian dalam kurung siku', K);
  const T = all('table', B).filter(t => { const n = boxOfTable(t).nextElementSibling; return !(n && (n.dataset.sumber || /^\s*sumber/i.test(n.textContent))) && !(t.closest('figure') && t.closest('figure').querySelector('figcaption')); });
  add('Tabel tanpa sumber', 'Klik tabelnya, lalu Sumber di tab Tabel', T.map(t => ({ el: t, now: plain(t.rows[0].cells[0]) || 'Tabel' })));
  add('Gambar atau grafik tanpa sumber', 'Klik gambarnya, lalu Ubah di tab Gambar', all('img:not([data-simpan])', B).filter(i => { const c = i.closest('figure') && i.closest('figure').querySelector('figcaption'); return !c || !/sumber/i.test(c.textContent); }).map(i => ({ el: i, now: i.alt || 'Gambar' })));
  add('Gambar tanpa teks alternatif', 'Dipakai pembaca layar dan Google', all('img:not([alt]):not([data-simpan]),img[alt=""]', B).filter(i => !ketGambar(i)).map(i => ({ el: i, now: 'Gambar' })));
  add('Paragraf panjang', 'Lebih dari 120 kata, berat dibaca di HP', all('p', B).filter(e => wordsIn(e) > 120).map(e => ({ el: e, now: e.textContent.trim().slice(0, 40) + '…' })));
  add('Kata berulang', 'Cek apakah memang disengaja', D);
  add('Spasi berlebih', 'Spasi dobel atau spasi sebelum tanda baca', S, 'Rapikan semua');
  if (SAMPLE.test(ed.get())) L.unshift({ title: 'Angka contoh masih ada', note: 'Dari Tabel Valuasi atau Target Price', spots: all('table,div', B).filter(e => SAMPLE.test(e.innerHTML)).slice(-1).map(el => ({ el, now: 'Lihat bloknya' })) });
  const n = ed.count(), goal = goalOf(ed.p);
  if (goal && n < goal) L.unshift({ title: `Kurang ${(goal - n).toLocaleString('id-ID')} kata lagi`, note: `Sekarang ${n.toLocaleString('id-ID')} dari target ${goal.toLocaleString('id-ID')}`, spots: [] });
  if (n > 300 && !ed.heads().length) L.push({ title: 'Belum ada heading', note: 'Tulisan panjang lebih enak dibaca kalau dibagi', spots: [] });
  return L;
}

/* ---- Panel samping: kerangka, versi, cek tulisan ---- */
const side = {
  kind: '', ed: null, L: [], timer: 0,
  open(kind, ed) { if (this.kind === kind) return this.close(); if (ed.isRaw() && kind !== 'versi') return toast('Pindah ke Editor Visual dulu, ya.'); ed.panel(false); if (!wide() && document.activeElement === ed.body) ed.body.blur(); this.kind = kind; this.ed = ed; $('side').hidden = false; document.body.classList.add('is-side'); this.draw(); $('side').querySelector('.dbody').scrollTop = 0; $('side').querySelector('[data-side-tutup]').focus({ preventScroll: true }); },
  close() { this.kind = ''; $('side').hidden = true; document.body.classList.remove('is-side'); },
  refresh(ed) { if (this.kind && this.ed === ed) { clearTimeout(this.timer); this.timer = setTimeout(() => this.draw(), 250); } },
  draw() {
    if (!this.kind) return;
    const ed = this.ed, H = $('side-t'), B = $('side').querySelector('.dbody');
    if (this.kind === 'isi') {
      H.textContent = 'Kerangka tulisan';
      const L = this.L = ed.heads();
      B.innerHTML = L.length ? `<ol class="toc">${L.map((h, i) => { let n = 0; for (let e = h.nextElementSibling; e && !/^H[1-4]$/.test(e.tagName) && !e.matches('[data-catatan]'); e = e.nextElementSibling) n += wordsIn(e); return `<li style="--lv:${+h.tagName[1] - 1}"><button type="button" class="toc-go" data-ke="${i}"><b>${esc(h.textContent.trim())}</b><small>${n.toLocaleString('id-ID')} kata</small></button><button type="button" class="ib" data-geser="-1" data-i="${i}" aria-label="Naikkan bagian ${esc(h.textContent.trim())}" title="Naikkan bagian ini">${icon('up')}</button><button type="button" class="ib" data-geser="1" data-i="${i}" aria-label="Turunkan bagian ${esc(h.textContent.trim())}" title="Turunkan bagian ini">${icon('down')}</button></li>`; }).join('')}</ol>` : '<p>Belum ada heading. Ketik ## lalu spasi di awal baris, atau pilih Heading 2 di Gaya.</p>';
    }
    if (this.kind === 'versi') {
      H.textContent = 'Versi sebelumnya';
      const L = this.L = [...loadVersions()[ed.p]].reverse(), now = ed.count();
      B.innerHTML = `<button type="button" class="btn" data-simpan-versi>${icon('save')}Simpan versi sekarang</button><p>Tersimpan sendiri tiap 3 menit dan sebelum banyak tulisan hilang, sampai 20 versi di perangkat ini.</p>${L.length ? `<ol class="vers">${L.map((v, i) => `<li><button type="button" class="toc-go" data-versi="${i}"><b>${new Date(v.at).toLocaleString('id-ID', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' })}</b><small>${v.n.toLocaleString('id-ID')} kata${v.n !== now ? `, ${v.n > now ? '+' : ''}${(v.n - now).toLocaleString('id-ID')} dari sekarang` : ''}${v.label ? `. ${esc(v.label)}` : ''}</small></button><button type="button" class="link" data-pulihkan="${i}">Pulihkan</button></li>`).join('')}</ol>` : '<p>Belum ada versi tersimpan.</p>'}`;
    }
    if (this.kind === 'cek') {
      H.textContent = 'Cek tulisan';
      const L = this.L = review(ed);
      B.innerHTML = L.length ? `<ul class="cek">${L.map((c, i) => `<li><b>${esc(c.title)}${c.spots.length > 1 ? ` (${c.spots.length})` : ''}</b><small>${esc(c.note)}</small>${c.spots.slice(0, 5).map((s, j) => `<button type="button" class="cek-go" data-c="${i}" data-s="${j}">${esc(s.now)}${s.fix && s.fix.trim() ? `<i>${esc(s.fix)}</i>` : ''}</button>`).join('')}${c.fix ? `<button type="button" class="btn" data-benerin="${i}">${c.fix}</button>` : ''}</li>`).join('')}</ul>` : '<p>Nggak ada yang perlu dibenerin.</p>';
    }
  },
};
$('side').addEventListener('click', e => {
  const b = e.target.closest('button');
  if (!b) return;
  const d = b.dataset, ed = side.ed, go = () => { if (!wide()) side.close(); };
  if ('sideTutup' in d) return side.close();
  if (d.ke) { const h = side.L[+d.ke]; go(); ed.body.focus({ preventScroll: true }); ed.caretIn(h, true); h.scrollIntoView({ block: 'start' }); }
  if (d.geser) { ed.moveSection(side.L[+d.i], +d.geser); side.draw(); }
  if ('simpanVersi' in d) { saveVersion(ed.p, 'Disimpan manual'); side.draw(); }
  if (d.versi) { const v = side.L[+d.versi]; peekVersion(v); }
  if (d.pulihkan) restoreVersion(ed, side.L[+d.pulihkan]);
  if (d.c) { const s = side.L[+d.c].spots[+d.s]; go(); if (s.el) { if (s.el.tagName === 'IMG') ed.pickImage(s.el); else { const c = s.el.querySelector('td,th') || s.el; ed.body.focus({ preventScroll: true }); ed.caretIn(c); } s.el.scrollIntoView({ block: 'center' }); } else { const r = document.createRange(); r.setStart(...pointAt(s.l, s.from, true)); r.setEnd(...pointAt(s.l, s.to)); ed.body.focus({ preventScroll: true }); ed.select(r); (r.startContainer.parentElement || ed.body).scrollIntoView({ block: 'center' }); } }
  if (d.benerin) { const c = side.L[+d.benerin]; ed.act(() => fixSpots(ed, c.spots)); toast(`${c.spots.length} bagian dibenerin. Bisa diurungkan.`); side.draw(); }
});
function fixSpots(ed, spots) { // dari belakang ke depan supaya posisinya nggak bergeser
  const by = new Map();
  spots.forEach(s => by.set(s.l, [...(by.get(s.l) || []), s]));
  by.forEach((L, l) => L.sort((a, b) => b.from - a.from).forEach(s => { if (s.fix) replaceIn(l, s.from, s.to, s.fix); else replaceIn(l, s.from, s.to, ''); }));
}
function restoreVersion(ed, v) {
  if (v.utuh) { simpanUtuh(ed.p, 'Sebelum dipulihkan'); lupakanBeda(ed.p); pulihkanUtuh(ed.p, v); if ($('d-pratinjau').open) close('d-pratinjau'); side.draw(); return toast('Versinya dipulihkan, termasuk judul dan pengaturannya. Versi yang tadi juga disimpan.'); }
  saveVersion(ed.p, 'Sebelum dipulihkan');
  const e = $(ed.p + '-terbit'), lama = e.value, punyaId = u => { try { return !!JSON.parse(u).id; } catch { return false; } };
  const ganti = typeof v.u === 'string' && v.u !== lama && !punyaId(lama) && !punyaId(v.u); // slug yang dikunci oleh import ikut kembali ke keadaan versi itu
  if (ganti) { e.value = v.u; touch(); }
  ed.set(v.h, { raw: v.raw, diam: true, luar: ganti && { balik: () => { if (e.value === v.u) e.value = lama; }, ulang: () => { if (e.value === lama) e.value = v.u; } } }); if ($('d-pratinjau').open) close('d-pratinjau'); side.draw(); toast('Versinya dipulihkan. Versi yang tadi juga disimpan.');
}
function peekVersion(v) { paint(bigHost, v.h); open('d-pratinjau'); }

/* ---- Pintasan: satu daftar buat tombol dan lembar bantuannya ---- */
const key = (k, m = '') => e => (e.ctrlKey || e.metaKey) === m.includes('c') && e.altKey === m.includes('a') && e.shiftKey === m.includes('s') && (k.length > 1 ? e.code === k || e.key === k : e.key.toLowerCase() === k);
const SHORT = [
  ['Teks', 'Ctrl + B', 'Tebal', 'bold', '', key('b', 'c')], ['Teks', 'Ctrl + I', 'Miring', 'italic', '', key('i', 'c')], ['Teks', 'Ctrl + U', 'Garis bawah', 'underline', '', key('u', 'c')],
  ['Teks', 'Ctrl + Shift + X', 'Coret', 'strikeThrough', '', key('KeyX', 'cs')], ['Teks', 'Ctrl + .', 'Pangkat', 'sup', '', key('Period', 'c')], ['Teks', 'Ctrl + ,', 'Indeks bawah', 'sub', '', key('Comma', 'c')],
  ['Teks', 'Ctrl + ]', 'Besarkan huruf', 'besarkan', '', key('BracketRight', 'c')], ['Teks', 'Ctrl + [', 'Kecilkan huruf', 'kecilkan', '', key('BracketLeft', 'c')],
  ['Teks', 'Ctrl + Spasi', 'Hapus semua format', 'bersih', '', key('Space', 'c')], ['Teks', 'Ctrl + Alt + C', 'Salin atau tempel format', 'kuas', '', key('KeyC', 'ca')], ['Teks', 'Ctrl + K', 'Link', 'link', '', key('k', 'c')],
  ['Paragraf', 'Ctrl + Alt + 1 sampai 4', 'Heading 1 sampai 4', 'h1', '', key('Digit1', 'ca')], ['', '', '', 'h2', '', key('Digit2', 'ca')], ['', '', '', 'h3', '', key('Digit3', 'ca')], ['', '', '', 'h4', '', key('Digit4', 'ca')],
  ['Paragraf', 'Ctrl + Alt + 0', 'Normal', 'normal', '', key('Digit0', 'ca')], ['Paragraf', 'Ctrl + Shift + L', 'Daftar poin', 'insertUnorderedList', '', key('KeyL', 'cs')], ['Paragraf', 'Ctrl + Shift + 7', 'Daftar angka', 'insertOrderedList', '', key('Digit7', 'cs')],
  ['Paragraf', 'Ctrl + L, E, R, J', 'Rata kiri, tengah, kanan, kiri kanan', 'justifyLeft', '', key('l', 'c')], ['', '', '', 'justifyCenter', '', key('e', 'c')], ['', '', '', 'justifyRight', '', key('r', 'c')], ['', '', '', 'justifyFull', '', key('j', 'c')],
  ['Paragraf', 'Ctrl + M', 'Tambah indentasi', 'indent', '', key('KeyM', 'c')], ['Paragraf', 'Ctrl + Shift + M', 'Kurangi indentasi', 'outdent', '', key('KeyM', 'cs')], ['Paragraf', 'Alt + Shift + Atas atau Bawah', 'Pindahkan blok', 'naik', '', key('ArrowUp', 'as')], ['', '', '', 'turun', '', key('ArrowDown', 'as')],
  ['Kerja', 'Ctrl + Z, Ctrl + Y', 'Urungkan, ulangi', 'undo', '', key('z', 'c')], ['', '', '', 'redo', '', key('KeyZ', 'cs')], ['', '', '', 'redo', '', key('y', 'c')],
  ['Kerja', 'Ctrl + F, Ctrl + H', 'Cari, ganti', 'cari', '', key('f', 'c')], ['', '', '', 'ganti', '', key('h', 'c')], ['Kerja', 'Ctrl + Alt + F', 'Catatan kaki', 'catatan', '', key('KeyF', 'ca')], ['Kerja', 'F7', 'Cek tulisan', 'cek', '', key('F7')], ['Kerja', 'Ctrl + /', 'Lembar pintasan ini', 'pintasan', '', key('Slash', 'c')],
].map(([g, keys, name, cmd, arg, on]) => ({ g, keys, name, cmd, arg, on }));
const LAIN = [['Ketik langsung', '## lalu spasi', 'Heading 2 (jumlah # menentukan tingkatnya)'], ['Ketik langsung', '- lalu spasi', 'Daftar poin'], ['Ketik langsung', '1. lalu spasi', 'Daftar angka'], ['Ketik langsung', '> lalu spasi', 'Kutipan'], ['Ketik langsung', '**teks**', 'Tebal'], ['Ketik langsung', '--- lalu Enter', 'Garis pembatas'], ['Ketik langsung', '/', 'Menu sisipkan'], ['Tabel', 'Tab, Shift + Tab', 'Sel berikutnya, sel sebelumnya'], ['Tabel', 'Shift + klik', 'Pilih beberapa sel'], ['Kerja', 'Ctrl + S', 'Simpan draft di perangkat ini']];
{
  const G = new Map();
  [...SHORT.filter(s => s.keys).map(s => [s.g, s.keys, s.name]), ...LAIN].forEach(([g, k, n]) => G.set(g, [...(G.get(g) || []), [k, n]]));
  $('p-isi').innerHTML = [...G].map(([g, L]) => `<h4>${g}</h4><dl>${L.map(([k, n]) => `<div><dt>${esc(n)}</dt><dd>${esc(k)}</dd></div>`).join('')}</dl>`).join('');
}

/* ---- Papan ketik HP ---- */
function fit() { // jarak dari bawah layar ke tepi atas papan ketik
  const kb = VV ? Math.max(0, innerHeight - VV.height - VV.offsetTop) : 0;
  document.documentElement.style.setProperty('--kb', (kb > 60 ? Math.round(kb) : 0) + 'px');
  document.documentElement.style.setProperty('--vt', (VV && kb > 60 ? Math.round(VV.offsetTop) : 0) + 'px');
}
if (VV) for (const t of ['resize', 'scroll']) VV.addEventListener(t, () => { fit(); if (ED[page]) { ED[page].drawOver(); if (t === 'resize') ED[page].ensureCaret(); } });

