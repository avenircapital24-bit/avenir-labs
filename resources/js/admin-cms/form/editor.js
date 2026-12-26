/* ================= EDITOR ================= */
const CATATAN = '<section data-catatan style="margin-top:32px;font-size:calc(1em - 2px)"><hr><p><strong>Catatan kaki</strong></p><ol style="padding-left:20px"></ol></section>';
const KOTAK = 'margin:16px 0;padding:12px 16px;border-left:3px solid #2f9e6e;border-radius:3px;background:rgba(47,158,110,.1)';
const LEVELS = { ol: ['decimal', 'lower-alpha', 'lower-roman'], ul: ['disc', 'circle', 'square'] };
const NAMA = { p: 'Normal', h1: 'Heading 1', h2: 'Heading 2', h3: 'Heading 3', h4: 'Heading 4', h5: 'Heading 5', h6: 'Heading 6', blockquote: 'Kutipan', pre: 'Blok kode', kotak: 'Kotak sorotan', sumber: 'Baris sumber' };
const SIZES = [11, 12, 13, 14, 15, 16, 18, 20, 24, 28, 32];
const VV = window.visualViewport;
const paintbrush = { on: false, lock: false, m: null, b: null };

function makeEditor(p) {
  const root = $(p + '-editor'), body = $(p + '-isi'), raw = $(p + '-raw'), blok = $(p + '-blok'), paper = root.querySelector('.paper'), over = root.querySelector('.over');
  const ribbon = root.querySelector('.ribbon'), full = root.querySelector('[data-full]'), bars = root.querySelector('.ed-bar');
  const hist = { list: [], i: -1, timer: 0 };
  let rawLama = '';
  const find = { q: '', cs: false, ww: false, hits: [], i: -1 };
  let range = null, box = null, img = null, tabNow = 'beranda';
  const isRaw = () => !raw.hidden;
  const isEmpty = () => !body.textContent.replace(/\u200b/g, '').trim() && !body.querySelector('img,table,hr,svg,li');
  // Isi yang keluar ke situs: tanpa penanda milik editor
  const output = () => { let h = body.innerHTML.replace(/ contenteditable="false"/g, ''), o; if (h.includes('\u200b')) { do { o = h; h = h.replace(/<(\w+)[^<>]*>\u200b*<\/\1>/g, (m, t) => /\u200b/.test(m) && !/^(p|h\d|li|td|th)$/.test(t) ? '' : m.replace(/\u200b/g, '')); } while (h !== o); h = h.replace(/\u200b/g, ''); } return pulang(h); };
  const visual = () => isEmpty() ? '' : output();
  const get = () => isRaw() ? raw.value : visual();
  const load = h => { body.innerHTML = h; all('sup[data-cat],nav[data-isi]', body).forEach(e => e.setAttribute('contenteditable', 'false')); img = box = null; };

  /* ---- Kursor ---- */
  const pathOf = n => { const a = []; while (n && n !== body) { a.unshift(idx(n)); n = n.parentNode; } return a; };
  const nodeAt = path => path.reduce((n, i) => (n && n.childNodes[i]) || n, body);
  const inside = () => { const s = getSelection(); return s.rangeCount > 0 && body.contains(s.anchorNode); };
  const cur = () => inside() ? getSelection().getRangeAt(0) : range && body.contains(range.startContainer) ? range : null;
  function select(r) { const s = getSelection(); s.removeAllRanges(); s.addRange(r); range = r.cloneRange(); }
  function caretIn(el, atEnd) { const r = document.createRange(); r.selectNodeContents(el); r.collapse(!atEnd); select(r); }
  function caretAt(n, o) { const r = document.createRange(); r.setStart(n, o); r.collapse(true); select(r); }
  function focus() {
    if (inside() && document.activeElement === body) return;
    const r = range;
    body.focus({ preventScroll: true });
    if (r && body.contains(r.startContainer)) select(r);
    else { start(); caretIn(lastText(), true); }
  }
  const lastText = () => { let e = body.lastElementChild; if (e && e.matches('[data-catatan]')) e = e.previousElementSibling || e; if (!e || !/^(P|H\d)$/.test(e.tagName)) { const n = node('<p><br></p>').firstChild; if (e) e.after(n); else body.append(n); e = n; } return e; };
  function start() { if (!body.innerHTML.trim() || body.innerHTML === '<br>') body.innerHTML = '<p><br></p>'; }

  /* ---- Riwayat ---- */
  function record() {
    clearTimeout(hist.timer); hist.timer = 0;
    const h = body.innerHTML;
    if (hist.i >= 0 && hist.list[hist.i].h === h) return;
    const lama = hist.i >= 0 ? hist.list[hist.i].h : '';
    if (!hist.diam && lama.length > 400 && h.length < lama.length * .7) { const n = wordsIn(node('<div>' + lama + '</div>').firstChild); if (n > 80 && count() < n * .7) simpanVersi(p, { h: pulang(lama.replace(/ contenteditable="false"|\u200b/g, '')), n, raw: false }, 'Sebelum banyak dihapus'); }
    hist.huruf = 0;
    const r = inside() ? getSelection().getRangeAt(0) : null;
    hist.list.length = hist.i + 1;
    hist.list.push({ h, c: r && [pathOf(r.startContainer), r.startOffset] });
    let sum = hist.list.reduce((a, x) => a + x.h.length, 0);
    while (hist.list.length > 2 && (hist.list.length > 400 || sum > 3e7)) sum -= hist.list.shift().h.length;
    hist.i = hist.list.length - 1;
  }
  function step(d) {
    if (hist.timer) record();
    const s = hist.list[hist.i + d], tadi = hist.list[hist.i];
    if (!s) return;
    hist.i += d;
    body.innerHTML = s.h;
    img = box = null;
    if (s.c) { const n = nodeAt(s.c[0]); caretAt(n, Math.min(s.c[1], n.nodeType === 3 ? n.length : n.childNodes.length)); }
    if (d < 0 && tadi.luar) tadi.luar.balik(); // yang ikut berubah di luar editor, misalnya slug dari file yang diimpor
    if (d > 0 && s.luar) s.luar.ulang();
    changed(true);
    sync();
  }
  function changed(skip) {
    body.classList.toggle('is-empty', isEmpty());
    root.classList.toggle('is-blank', isRaw() ? !raw.value.trim() : isEmpty());
    if (!skip) { clearTimeout(hist.timer); hist.timer = setTimeout(() => { notes(); record(); }, 350); }
    words();
    drawOver();
    if (!root.querySelector('.find').hidden) search(true);
    touch(!skip);
    side.refresh(ed);
  }
  const act = fn => { focus(); record(); const v = fn(); notes(); record(); changed(true); sync(); return v; };
  /* Pindah atau ganti blok tanpa kehilangan posisi kursor */
  function keep(fn) {
    const r = cur(), s = r && [r.startContainer, r.startOffset, r.endContainer, r.endOffset], swap = new Map();
    const v = fn((a, b) => { if (a !== b) swap.set(a, b); return b; });
    if (s) {
      const fix = (n, o) => { while (swap.has(n)) n = swap.get(n); return body.contains(n) ? [n, Math.min(o, n.nodeType === 3 ? n.length : n.childNodes.length)] : null; };
      const a = fix(s[0], s[1]), b = fix(s[2], s[3]);
      if (a) { const q = document.createRange(); q.setStart(...a); if (b) q.setEnd(...b); else q.collapse(true); select(q); }
    }
    return v;
  }

  /* ---- Hitung kata ---- */
  function count() {
    const el = isRaw() ? new DOMParser().parseFromString(raw.value, 'text/html').body : body;
    return wordsIn(el);
  }
  function words() {
    const n = count(), goal = goalOf(p), menit = Math.max(1, Math.round(n / 200)), bar = root.querySelector('[data-goal]');
    const text = !n && !goal ? '0 kata' : goal ? `${n.toLocaleString('id-ID')} dari ${goal.toLocaleString('id-ID')} kata` : `${n.toLocaleString('id-ID')} kata`;
    all('[data-words]', root).forEach(e => { e.textContent = text + (n && e.dataset.words !== 'short' ? `, ${menit} menit baca` : ''); });
    bar.hidden = !goal;
    bar.firstElementChild.style.width = goal ? Math.min(100, n / goal * 100) + '%' : '0';
    bar.classList.toggle('is-done', goal > 0 && n >= goal);
  }
  function set(markup, opts = {}) {
    range = null;
    hist.diam = !!opts.diam; // sudah disimpan sebagai versi oleh pemanggilnya
    if (opts.raw) { mode('raw', true); raw.value = rawLama = markup; }
    else { if (isRaw()) mode('visual', true); load(muat(markup).html); }
    const lama = hist.list[hist.i];
    record();
    hist.diam = false;
    if (opts.luar) {
      if (lama && hist.list[hist.i] === lama) { hist.list.length = hist.i + 1; hist.list.push({ h: lama.h, c: lama.c }); hist.i++; } // isinya sama atau di Kode HTML: tetap satu langkah sendiri
      hist.list[hist.i].luar = opts.luar;
    }
    changed(true);
  }
  function mode(m, silent) {
    if ((m === 'raw') === isRaw()) return;
    let c = null;
    if (m === 'raw') { raw.value = rawLama = get(); write(false); showFind(false); }
    else { c = muat(raw.value); load(c.html); range = null; hist.diam = true; record(); hist.diam = false; }
    raw.hidden = m !== 'raw';
    paper.hidden = m === 'raw';
    root.classList.toggle('is-raw', m === 'raw');
    all('[data-mode]', root).forEach(b => b.setAttribute('aria-pressed', b.dataset.mode === m));
    body.classList.toggle('is-empty', isEmpty());
    if (c && !silent && (c.titipan || c.lepas)) toast([c.titipan && 'CSS, skrip, dan sematan tetap di tempatnya, di sini tampil sebagai label.', c.lepas && `${c.lepas} alamat yang nggak aman dibuang.`].filter(Boolean).join(' '));
  }

  /* ---- Baris dan blok yang sedang dipilih ---- */
  const cellNow = () => { const r = cur(), n = r && r.startContainer, e = n && (n.nodeType === 1 ? n : n.parentElement); return e && body.contains(e) ? e.closest('td,th') : null; };
  const tableNow = () => { const c = cellNow(); return c && c.closest('table'); };
  function picked() { // sel yang dipilih: hasil seret, atau sel tempat kursor
    const c = cellNow();
    if (!c) return null;
    const t = c.closest('table');
    if (box && box.t === t && t.contains(box.a) && t.contains(box.b)) return cellBox(t, box.a, box.b);
    const r = cur(), n = r.endContainer, e = (n.nodeType === 1 ? n : n.parentElement).closest('td,th');
    return cellBox(t, c, !r.collapsed && e && t.contains(e) ? e : c);
  }
  const many = () => { const B = picked(); return B && B.cells.length > 1 ? B.cells : null; };
  function linesNow() {
    const cells = many();
    if (cells) return cells.flatMap(c => linesOf(c)).map(l => ({ l, from: 0, to: lineLen(l) }));
    const r = cur();
    if (!r) return [];
    const list = linesOf(body).map(l => {
      const a = holds(l, r.startContainer, r.startOffset), b = holds(l, r.endContainer, r.endOffset);
      if (!a && !b && r.comparePoint(l.el, l.nodes.length ? idx(l.nodes[0]) : 0) !== 0) return null;
      return { l, from: a ? offsetIn(l, r.startContainer, r.startOffset) : 0, to: b ? offsetIn(l, r.endContainer, r.endOffset) : lineLen(l) };
    }).filter(Boolean);
    return list;
  }
  function blocksNow() { // blok untuk rata, spasi, dan gaya
    let L = linesNow();
    if (L.length > 1 && !many()) L = L.filter((x, i) => i < L.length - 1 || x.to > 0);
    L.forEach(x => { if (x.l.el === body) keep(() => { const q = document.createElement('p'); (x.l.nodes[0] || body.firstChild).before(q); q.append(...x.l.nodes); x.l.el = q; }); });
    return uniq(L.map(x => x.l.el));
  }
  const top = () => { // blok paling luar tempat kursor berada
    let n = cur() && cur().startContainer;
    if (n === body) n = body.childNodes[cur().startOffset] || body.lastElementChild;
    if (!n || !body.contains(n)) return lastText();
    while (n.parentNode !== body) n = n.parentNode;
    if (n.nodeType === 3) { const q = document.createElement('p'); n.before(q); q.append(n); n = q; }
    return n;
  };

  /* ---- Format teks ---- */
  function purge() { // buang penanda lebar nol yang sudah tidak perlu
    const w = document.createTreeWalker(body, 4), L = [];
    while (w.nextNode()) if (w.currentNode.data.includes('\u200b') && w.currentNode.length > 1) L.push(w.currentNode);
    L.forEach(t => { for (let i = t.data.indexOf('\u200b'); i >= 0 && t.length > 1; i = t.data.indexOf('\u200b')) t.deleteData(i, 1); });
  }
  const reselect = L => { if (!L.length) return; const a = L[0], b = L.at(-1), r = document.createRange(); r.setStart(...pointAt(a.l, a.from, true)); r.setEnd(...pointAt(b.l, b.to)); select(r); };
  function marksAt() {
    const r = cur();
    if (!r) return { x: [] };
    let n = r.startContainer;
    if (!r.collapsed && n.nodeType === 3 && r.startOffset === n.length) { const w = document.createTreeWalker(body, 4); w.currentNode = n; if (w.nextNode() && r.intersectsNode(w.currentNode)) n = w.currentNode; }
    if (n.nodeType === 1) n = n.childNodes[r.startOffset] || n.lastChild || n;
    const chain = [];
    for (n = n.nodeType === 3 || !isInline(n) ? n.parentNode : n; n && n !== body && isInline(n); n = n.parentNode) chain.unshift(n);
    return chain.reduce(addMark, { x: [] });
  }
  function format(fn) { // fn(tanda) mengembalikan tanda baru; dipakai semua tombol huruf
    act(() => {
      purge();
      const L = linesNow();
      if (!L.length) return;
      if (L.length === 1 && L[0].from === L[0].to && !many()) { // belum ada yang dipilih: berlaku buat ketikan berikutnya
        const { l, from } = L[0], m = fn(marksAt());
        let n = 0, hit = false;
        const runs = cutRuns(runsOf(l), from), out = [];
        for (const r of runs) { const len = r.n ? 1 : r.t.length; if (!hit && r.t === '\u200b' && (n === from || n + 1 === from)) { out.push({ t: r.t, m }); hit = n + 1; } else { if (!hit && n === from) { out.push({ t: '\u200b', m }); hit = n + 1; } out.push(r); } n += len; }
        if (!hit) { if (out.length === 1 && out[0].n && out[0].n.tagName === 'BR') out.length = 0; out.push({ t: '\u200b', m }); hit = out.reduce((a, r) => a + (r.n ? 1 : r.t.length), 0); }
        setRuns(l, out);
        let q = pointAt(l, hit);
        if (q[0].nodeType === 3 && !q[0].data.includes('\u200b')) q = pointAt(l, hit - 1, true), q[1] = 1;
        return caretAt(...q);
      }
      L.forEach(({ l, from, to }) => { if (to > from) mapRuns(l, from, to, r => ({ m: fn(r.m) })); });
      if (!many()) reselect(L); else caretIn(many()[0]);
    });
  }
  const isOn = kind => { const L = linesNow().filter(x => x.to > x.from); if (!L.length) return !!marksAt()[kind]; let any = false; const every = L.every(({ l, from, to }) => { let n = 0; return runsOf(l).every(r => { const s = n; n += r.n ? 1 : r.t.length; if (r.n || n <= from || s >= to || !r.t.trim()) return true; any = true; return !!r.m[kind]; }); }); return any && every; };
  function toggle(kind) { const on = isOn(kind); format(m => setMark(m, kind, !on)); }
  function paint(kind, color) { format(m => setMark(m, kind, color)); }
  function resize(d) { const now = parseFloat(marksAt().size) || 15; const next = d > 0 ? SIZES.find(s => s > now) : [...SIZES].reverse().find(s => s < now); if (next) format(m => setMark(m, 'size', next + 'px')); }
  function letterCase(k) {
    const L = linesNow();
    if (!L.some(x => x.to > x.from)) return toast('Pilih teksnya dulu.');
    act(() => {
      L.forEach(({ l, from, to }) => { const src = lineText(l).slice(from, to), out = CASE[k](src); if (out.length !== src.length) return; let n = 0; mapRuns(l, from, to, r => { const s = n; n += r.n ? 1 : r.t.length; return r.n ? {} : { t: out.slice(s, n) }; }); });
      reselect(L);
    });
  }
  function wipe() {
    act(() => {
      const L = linesNow(), one = L.length === 1 && L[0].from === L[0].to;
      const els = blocksNow();
      L.forEach(x => mapRuns(x.l, one ? 0 : x.from, one ? lineLen(x.l) : x.to, r => ({ m: { a: r.m.a, x: r.m.x.filter(e => e.tagName === 'SUP') } })));
      reselect(L);
      if (one || els.length > 1) keep(swap => els.forEach(e => { if (/^(P|H\d|PRE)$/.test(e.tagName)) { e = swap(e, rename(e, 'p')); e.removeAttribute('style'); e.removeAttribute('data-sumber'); } }));
    });
  }
  function brush(lock) { // salin format, seperti kuas di Word
    if (paintbrush.on) { const r = cur(); if (r && !r.collapsed) return dab(); paintbrush.on = false; return sync(); }
    const m = marksAt(), b = blocksNow()[0];
    Object.assign(paintbrush, { on: true, lock, m, b: b && { tag: b.tagName.toLowerCase(), style: b.getAttribute('style') || '' } });
    toast('Formatnya tersalin. Pilih teks lain buat menempelkannya.');
    sync();
  }
  function dab() {
    const { m, b, lock } = paintbrush, L = linesNow(), whole = L.length > 1 || (L[0] && L[0].from === 0 && L[0].to === lineLen(L[0].l));
    if (!lock) paintbrush.on = false;
    format(o => ({ ...m, a: o.a, x: o.x }));
    if (whole && b && /^(p|h\d)$/.test(b.tag)) act(() => { const els = blocksNow(); keep(swap => els.forEach(e => { if (/^(P|H\d)$/.test(e.tagName)) { e = swap(e, rename(e, b.tag)); if (b.style) e.setAttribute('style', b.style); else e.removeAttribute('style'); } })); });
  }

  /* ---- Gaya blok ---- */
  const wrapOf = (e, sel) => { const w = e && e.closest(sel); return w && w !== body && body.contains(w) ? w : null; };
  function blockTag() {
    const r = cur();
    if (!r) return 'p';
    const n = r.startContainer, e = (n.nodeType === 1 ? n : n.parentElement);
    if (!e || !body.contains(e)) return 'p';
    if (wrapOf(e, '[data-kotak]')) return 'kotak';
    if (wrapOf(e, 'blockquote')) return 'blockquote';
    const b = e.closest('p,h1,h2,h3,h4,h5,h6,pre');
    return b && body.contains(b) ? b.dataset.sumber ? 'sumber' : b.tagName.toLowerCase() : 'p';
  }
  const unwrap = w => { if (![...w.children].some(c => BLOCKS.includes(c.tagName))) { const q = document.createElement('p'); q.append(...w.childNodes); w.append(q); } w.replaceWith(...w.childNodes); };
  function blockTo(tag) {
    const now = blockTag();
    let refused = false;
    act(() => keep(swap => {
      let els = blocksNow();
      if (els.some(e => /^(TD|TH|FIGCAPTION)$/.test(e.tagName))) { refused = true; return; }
      if (/^(blockquote|kotak)$/.test(now)) { uniq(els.map(e => wrapOf(e, 'blockquote,[data-kotak]')).filter(Boolean)).forEach(w => { const had = [...w.childNodes]; unwrap(w); if (els.includes(w)) els = els.map(e => e === w ? swap(w, had[0].parentElement) : e); }); if (now === tag) return; }
      els = els.map(e => e.tagName === 'LI' ? swap(e, unlist(e)) : e).filter(e => /^(P|H\d|PRE|DIV)$/.test(e.tagName));
      if (/^(blockquote|kotak)$/.test(tag)) {
        const w = document.createElement(tag === 'kotak' ? 'div' : 'blockquote');
        if (tag === 'kotak') { w.dataset.kotak = '1'; w.setAttribute('style', KOTAK); }
        if (!els.length) return;
        els[0].before(w);
        w.append(...els.map(e => swap(e, rename(e, 'p'))));
        if (tag === 'kotak') { w.lastElementChild.style.marginBottom = '0'; }
        return;
      }
      els.forEach(e => {
        const wasSource = e.dataset.sumber;
        e = swap(e, rename(e, tag === 'sumber' ? 'p' : tag === now && tag !== 'p' && !wasSource ? 'p' : tag));
        if (wasSource) { e.removeAttribute('style'); delete e.dataset.sumber; }
        if (tag === 'sumber') { e.dataset.sumber = '1'; e.setAttribute('style', `margin:-6px 0 16px;${KECIL}`); }
      });
    }));
    if (refused) toast('Gaya judul nggak dipakai di dalam tabel. Buat judul kolom, nyalakan Baris judul di tab Tabel.');
  }
  function blockStyle(o) { act(() => blocksNow().forEach(e => { for (const k in o) e.style[k] = o[k]; if (!e.getAttribute('style')) e.removeAttribute('style'); })); }
  function align(v) {
    const B = picked();
    if (B) { // di tabel: kursor saja berarti satu kolom, sel terpilih berarti sel itu
      const G = B.G, cells = B.cells.length > 1 ? B.cells : uniq(G.g.map(r => r[B.c1])).filter(c => c && G.at.get(c).cs === 1);
      return act(() => { cells.forEach(c => { c.style.textAlign = v; }); if (!cells.length) cellNow().style.textAlign = v; });
    }
    blockStyle({ textAlign: v === 'left' ? '' : v });
  }

  /* ---- Daftar ---- */
  const kindOf = li => li.parentElement.tagName.toLowerCase();
  function levelStyle(list) { let n = 0; for (let e = list.parentElement; e && e !== body; e = e.parentElement) if (e.tagName === list.tagName) n++; if (n) list.style.listStyleType = LEVELS[list.tagName.toLowerCase()][n % 3]; }
  function unlist(li) { // butir daftar jadi paragraf biasa
    while (li.parentElement.parentElement.closest('li') && body.contains(li.parentElement.parentElement.closest('li'))) outdentLi(li);
    const list = li.parentElement, after = list.cloneNode(false), q = document.createElement('p');
    let n = li.nextElementSibling;
    while (n) { const x = n.nextElementSibling; after.append(n); n = x; }
    const subs = [...li.childNodes].filter(c => /^(UL|OL)$/.test(c.tagName));
    subs.forEach(s => s.remove());
    q.append(...li.childNodes);
    if (!q.childNodes.length) q.append(document.createElement('br'));
    list.after(q, ...subs);
    if (after.children.length) (subs.at(-1) || q).after(after);
    li.remove();
    if (!list.children.length) list.remove();
    return q;
  }
  function indentLi(li) {
    const prev = li.previousElementSibling;
    if (!prev) return false;
    let sub = prev.lastElementChild;
    if (!sub || !/^(UL|OL)$/.test(sub.tagName)) { sub = document.createElement(kindOf(li)); prev.append(sub); levelStyle(sub); }
    sub.append(li);
    return true;
  }
  function outdentLi(li) {
    const list = li.parentElement, outer = list.parentElement.closest('li');
    if (!outer || !body.contains(outer)) return false;
    const rest = [];
    for (let n = li.nextElementSibling; n; n = n.nextElementSibling) rest.push(n);
    if (rest.length) { let sub = li.lastElementChild; if (!sub || !/^(UL|OL)$/.test(sub.tagName)) { sub = list.cloneNode(false); li.append(sub); } sub.append(...rest); }
    outer.after(li);
    if (!list.children.length) list.remove();
    return true;
  }
  function listTo(tag, type, from) {
    act(() => keep(swap => {
      const els = blocksNow(), lis = els.map(e => e.closest('li')).filter(e => e && body.contains(e));
      if (els.some(e => /^(TD|TH|FIGCAPTION)$/.test(e.tagName))) { // di dalam sel
        els.forEach(e => { if (!/^(TD|TH)$/.test(e.tagName)) return; const L = document.createElement(tag), li = document.createElement('li'); L.style.cssText = 'margin:0;padding-left:18px'; if (type) L.style.listStyleType = type; li.append(...e.childNodes); L.append(li); e.append(L); });
        return;
      }
      if (lis.length && lis.length === els.length) {
        const same = lis.every(li => kindOf(li) === tag);
        if (same && !type && !from) { lis.forEach(li => swap(li, unlist(li))); return; }
        uniq(lis.map(li => li.parentElement)).forEach(l => { const n = swap(l, rename(l, tag)); if (type) n.style.listStyleType = type; else if (!same) { n.style.listStyleType = ''; levelStyle(n); } if (from) n.start = from; if (!n.getAttribute('style')) n.removeAttribute('style'); });
        return;
      }
      const list = document.createElement(tag), good = els.filter(e => /^(P|H\d|DIV|PRE)$/.test(e.tagName));
      if (!good.length) return;
      if (type) list.style.listStyleType = type;
      if (from) list.start = from;
      const before = good[0].previousElementSibling;
      good[0].before(list);
      good.forEach(e => { const li = document.createElement('li'); if (e.style.textAlign) li.style.textAlign = e.style.textAlign; li.append(...e.childNodes); if (!li.childNodes.length) li.append(document.createElement('br')); list.append(li); swap(e, li); e.remove(); });
      if (before && before.tagName === list.tagName && !type && !from) { before.append(...list.children); swap(list, before); list.remove(); }
    }));
  }
  function indent(d) {
    const els = blocksNow(), lis = uniq(els.map(e => e.closest('li')).filter(e => e && body.contains(e)));
    if (lis.length) return act(() => keep(swap => lis.forEach(li => { if (d > 0) indentLi(li); else if (!outdentLi(li)) swap(li, unlist(li)); })));
    act(() => blocksNow().forEach(e => { if (/^(TD|TH)$/.test(e.tagName)) return; const n = Math.max(0, Math.min(8, (parseFloat(e.style.marginLeft) || 0) / 2 + d)); e.style.marginLeft = n ? n * 2 + 'em' : ''; if (!e.getAttribute('style')) e.removeAttribute('style'); }));
  }

  /* ---- Pindah, gandakan, hapus blok ---- */
  function moveBlock(d) {
    const li = many() ? null : (() => { const r = cur(), e = r && (r.startContainer.nodeType === 1 ? r.startContainer : r.startContainer.parentElement); return e && e.closest('li'); })();
    const b = li && body.contains(li) ? li : top(), to = b && (d < 0 ? b.previousElementSibling : b.nextElementSibling);
    if (!to || to.matches('[data-catatan]') || b.matches('[data-catatan]')) return;
    act(() => keep(() => { if (d < 0) to.before(b); else to.after(b); }));
    reveal(b);
  }
  function copyBlock() { const b = top(); act(() => { const c = b.cloneNode(true); all('[id]', c).forEach(e => e.removeAttribute('id')); all('sup[data-cat]', c).forEach(e => e.remove()); b.after(c); caretIn(c); }); }
  function dropBlock() { const b = top(); act(() => { const n = b.nextElementSibling || b.previousElementSibling; b.remove(); img = null; start(); caretIn(n && n.isConnected ? n : lastText()); }); }

  /* ---- Menyisipkan ---- */
  function cut() { // hapus teks terpilih, dua paragraf yang terpotong disatukan
    const r = cur();
    if (!r || r.collapsed) return;
    const L = linesNow();
    if (L.length === 1) { const { l, from, to } = L[0]; replaceIn(l, from, to, ''); return caretAt(...pointAt(l, from)); }
    const a = L[0], b = L.at(-1), cells = a.l.el.closest('td,th') !== b.l.el.closest('td,th');
    if (cells) { L.forEach(({ l, from, to }) => { if (to > from) replaceIn(l, from, to, ''); }); return caretAt(...pointAt(a.l, a.from)); }
    const tail = cutRuns(runsOf(b.l), b.to);
    let n = 0;
    const rest = tail.filter(x => { const s = n; n += x.n ? 1 : x.t.length; return s >= b.to; }), head = [];
    n = 0;
    cutRuns(runsOf(a.l), a.from).forEach(x => { if (n < a.from) head.push(x); n += x.n ? 1 : x.t.length; });
    setRuns(a.l, [...head, ...rest]);
    L.slice(1).forEach(x => { const e = x.l.el; if (/^(P|H\d|PRE|LI)$/.test(e.tagName)) { const up = e.parentElement; e.remove(); if (up !== body && up && !up.children.length) up.remove(); } });
    const g = document.createRange(); g.setStartAfter(topOf(a.l.el)); if (topOf(b.l.el) && topOf(b.l.el) !== topOf(a.l.el) && body.contains(b.l.el)) { g.setEndBefore(topOf(b.l.el)); g.deleteContents(); }
    caretAt(...pointAt(a.l, a.from));
  }
  const topOf = e => { while (e && e.parentNode !== body) e = e.parentNode; return e; };
  function putInline(frag) { // sisipkan isi sebaris tepat di kursor
    start();
    cut();
    let r = cur() || (caretIn(lastText(), true), cur());
    if (r.startContainer === body) { caretIn(top(), true); r = cur(); }
    const last = frag.lastChild, host = r.startContainer.nodeType === 1 ? r.startContainer : null;
    if (!last) return;
    if (host && host.childNodes.length === 1 && host.firstChild.nodeName === 'BR') { host.firstChild.remove(); r.setStart(host, 0); r.collapse(true); }
    r.insertNode(frag);
    if (last.nodeType === 3) caretAt(last, last.length); else { const q = document.createRange(); q.setStartAfter(last); q.collapse(true); select(q); }
  }
  function type(text) { act(() => putInline(node(esc(text)))); }
  function putRaw(markup) { raw.setRangeText((raw.selectionStart ? '\n' : '') + markup + '\n', raw.selectionStart, raw.selectionEnd, 'end'); changed(true); }
  function insert(markup, stay) {
    if (isRaw()) return putRaw(markup);
    focus();
    record();
    start();
    cut();
    const frag = node(markup);
    [...frag.childNodes].forEach(n => { if (n.nodeType === 3 && !n.data.trim()) n.remove(); });
    const nodes = [...frag.childNodes];
    if (!nodes.length) return;
    if (nodes.every(isInline)) { putInline(frag); return done(); }
    if (cellNow() && !frag.querySelector('table,figure,hr')) { // di dalam sel, paragraf jadi baris baru
      const f = document.createDocumentFragment();
      nodes.forEach((n, i) => { if (i) f.append(document.createElement('br')); f.append(...(/^(UL|OL)$/.test(n.tagName) ? [n] : n.childNodes)); });
      putInline(f);
      return done();
    }
    let at = top();
    if (at && at.matches && at.matches('[data-catatan]')) at = at.previousElementSibling || (at.before(node('<p><br></p>')), at.previousElementSibling);
    const r = cur(), leaf = at && /^(P|H\d)$/.test(at.tagName) && r && at.contains(r.startContainer);
    const blank = at && /^(P|DIV)$/.test(at.tagName) && !at.textContent.replace(/\u200b/g, '').trim() && !at.querySelector('img,table,hr');
    if (leaf && !blank) {
      const l = { el: at, nodes: [...at.childNodes] }, pos = offsetIn(l, r.startContainer, r.startOffset), len = lineLen(l);
      if (pos > 0 && pos < len) { const q = document.createRange(); q.setStart(r.startContainer, r.startOffset); q.setEndAfter(at.lastChild); const tail = at.cloneNode(false); tail.append(q.extractContents()); at.after(tail); }
      if (pos === 0 && len) at.before(frag); else at.after(frag);
    } else if (at) at.after(frag); else body.append(frag);
    if (blank) at.remove();
    const last = nodes.at(-1);
    if (stay) { const c = last.querySelector && last.querySelector('td,th'); if (c) { caretIn(c); return done(last); } }
    if (/^(P|H\d)$/.test(last.tagName)) caretIn(last, true);
    else { let after = last.nextElementSibling; if (!after || after.matches('[data-catatan]')) { after = node('<p><br></p>').firstChild; last.after(after); } caretIn(after); }
    done(last);
  }
  function done(el) { body.focus({ preventScroll: true }); notes(); record(); changed(true); sync(); if (el) reveal(el); }
  const reveal = el => { if (el && el.scrollIntoView) el.scrollIntoView({ block: 'nearest' }); ensureCaret(); };

  /* ---- Catatan kaki dan daftar isi: nomor dan link selalu mengikuti tulisan ---- */
  function notes() {
    if (hitungUlang(body, cellNow())) toast('Totalnya dikosongkan, satuan di kolom itu campur.');
    let sec = body.querySelector('[data-catatan]');
    const refs = all('sup[data-cat]', body).filter(s => !sec || !sec.contains(s)), nav = body.querySelector('nav[data-isi]');
    if (!refs.length && sec) { if (!sec.contains(cur() && cur().startContainer)) sec.remove(); sec = null; }
    if (refs.length) {
      if (!sec) { refs.forEach(s => s.remove()); return; }
      if (sec !== body.lastElementChild) body.append(sec);
      const ol = sec.querySelector('ol'), order = [];
      refs.forEach(s => { const li = ol && [...ol.children].find(x => x.dataset.cat === s.dataset.cat); if (!li || order.includes(li)) s.remove(); else order.push(li); });
      if (ol) {
        [...ol.children].forEach(li => { if (!order.includes(li)) { const c = cur(); if (!(c && li.contains(c.startContainer)) || li.dataset.cat) li.remove(); } });
        order.forEach((li, i) => {
          if (ol.children[i] !== li) ol.insertBefore(li, ol.children[i] || null);
          const s = refs.find(x => x.dataset.cat === li.dataset.cat), a = s.firstElementChild, n = i + 1;
          if (li.id !== 'catatan-' + n) li.id = 'catatan-' + n;
          if (s.id !== 'rujukan-' + n) s.id = 'rujukan-' + n;
          if (a.textContent !== `[${n}]`) a.textContent = `[${n}]`;
          if (a.getAttribute('href') !== '#catatan-' + n) a.setAttribute('href', '#catatan-' + n);
        });
      }
    }
    if (nav) {
      const H = heads(), used = {};
      H.forEach(h => { let id = slug(h.textContent) || 'bagian'; used[id] = (used[id] || 0) + 1; if (used[id] > 1) id += '-' + used[id]; if (h.id !== id) h.id = id; });
      const m = tocHTML(H);
      if (nav.innerHTML !== m) nav.innerHTML = m;
    }
  }
  const heads = () => all('h1,h2,h3,h4', body).filter(h => h.textContent.trim() && !h.closest('td,th,[data-catatan]'));
  const tocHTML = H => `<p style="margin:0 0 6px"><strong>Daftar isi</strong></p><ul style="margin:0;padding-left:18px">${H.map(h => `<li${+h.tagName[1] > 2 ? ' style="margin-left:18px"' : ''}><a href="#${h.id}">${esc(h.textContent.trim())}</a></li>`).join('') || '<li>Belum ada heading</li>'}</ul>`;
  function addNote() {
    const at = cur(), n = at && at.startContainer;
    if (isRaw()) return;
    if (n && (n.nodeType === 1 ? n : n.parentElement).closest('[data-catatan],td,th,figcaption')) return toast('Catatan kaki dipasang di paragraf tulisan, bukan di sini.');
    ask('Catatan kaki', [{ id: 'q', label: 'Isi catatan', area: true, ph: 'Laporan keuangan BBRI 3Q26, catatan 12' }], 'Pasang Catatan', v => {
      if (!v.q) return 'Isi catatannya dulu.';
      act(() => {
        const id = 'c' + Date.now().toString(36);
        if (!body.querySelector('[data-catatan]')) body.append(node(CATATAN));
        body.querySelector('[data-catatan] ol').append(node(`<li data-cat="${id}">${esc(v.q)}</li>`));
        const r = cur(); if (r) { r.collapse(false); select(r); }
        putInline(node(`<sup data-cat="${id}" contenteditable="false"><a href="#">[0]</a></sup>`));
      });
    });
  }
  function addToc() { if (body.querySelector('nav[data-isi]')) return toast('Daftar isinya sudah ada dan ikut berubah sendiri.'); if (!heads().length) return toast('Bikin heading dulu, baru daftar isinya bisa dibuat.'); insert(`<nav data-isi="1" contenteditable="false" style="margin:16px 0;padding:12px 16px;border-radius:3px;background:rgba(127,145,136,.12)"></nav>`); }

  /* ---- Tabel ---- */
  function tableOp(op, arg) {
    const t = tableNow(), B = picked();
    if (!t || !B) return;
    const G = B.G, at = c => { if (c && t.contains(c)) caretIn(c); };
    if (op === 'gabung' && B.cells.length < 2) return toast('Pilih dua sel atau lebih dulu. Di HP, pakai Gabung ke kanan atau ke bawah.');
    if (/^(kanan|bawah)$/.test(op) && !(op === 'kanan' ? G.g[B.r1][B.c2 + 1] : G.g[B.r2 + 1] && G.g[B.r2 + 1][B.c1])) return toast(op === 'kanan' ? 'Nggak ada sel di kanannya.' : 'Nggak ada sel di bawahnya.');
    let msg = '', ragu = null;
    act(() => {
      if (op === 'atas') { addRow(t, B.r1, false); at(gridOf(t).g[B.r1][B.c1]); }
      if (op === 'addrow') { addRow(t, B.r2, true); at(gridOf(t).g[B.r2 + 1][B.c1]); }
      if (op === 'kiri') { addCol(t, B.c1, false); at(gridOf(t).g[B.r1][B.c1]); }
      if (op === 'addcol') { addCol(t, B.c2, true); at(gridOf(t).g[B.r1][B.c2 + 1]); }
      if (op === 'delrow') { const total = t.dataset.total && B.r2 === G.rows.length - 1; range2(B.r1, B.r2).reverse().forEach(r => delRow(t, r)); if (total) delete t.dataset.total; }
      if (op === 'delcol') range2(B.c1, B.c2).reverse().forEach(c => delCol(t, c));
      if (op === 'gabung' || op === 'kanan' || op === 'bawah') { const b = op === 'gabung' ? null : op === 'kanan' ? G.g[B.r1][B.c2 + 1] : G.g[B.r2 + 1][B.c1], v = mergeCells(t, B.cells[0], b || B.cells.at(-1)); if (v === 'judul') msg = 'Judul kolom dan isi tabel nggak bisa digabung.'; else at(v); }
      if (op === 'pisah' && !B.cells.filter(c => splitCell(t, c)).length) msg = 'Sel ini belum digabung.';
      if (op === 'judul') { if (headerRow(t, !headRows(t)) === false) msg = 'Pisahkan dulu sel gabungan di baris pertama.'; restyle(t); }
      if (op === 'total') { const v = totalRow(t, !t.dataset.total); if (v.campur) msg = CAMPUR; else if (v.rasio) msg = 'Kolom persen dan kali nggak dijumlah, jadi totalnya dikosongkan. Kalau perlu, pakai rata-rata.'; ragu = v; }
      if (op === 'belang') { if (t.dataset.belang) delete t.dataset.belang; else t.dataset.belang = '1'; restyle(t); }
      if (op === 'garis') { t.dataset.garis = arg; restyle(t); }
      if (op === 'jarak') { t.dataset.jarak = arg; restyle(t); }
      if (op === 'huruf') { t.style.fontSize = arg; restyle(t); }
      if (op === 'isi') { B.cells.forEach(c => { if (arg) c.dataset.isi = arg; else delete c.dataset.isi; }); restyle(t); }
      if (op === 'tegak') { B.cells.forEach(c => { c.dataset.tegak = arg; }); restyle(t); }
      if (op === 'angka') { alignNumbers(t); restyle(t); }
      if (op === 'sama') { setWidths(t, Array(G.cols).fill(100), true); }
      if (op === 'pas') autoWidth(t);
      if (op === 'urut') { const v = keep(() => sortBy(t, B.c1, +arg)); if (v === 'gabung') msg = 'Pisahkan dulu sel gabungannya, baru bisa diurutkan.'; else if (v === 'campur') msg = CAMPUR; else ragu = v; }
      if (op === 'hitung') { const c = cellNow(), p0 = G.at.get(c), v = columnValue(t, p0.c, p0.r, arg); if (v.campur) msg = CAMPUR; else if (!v.teks) msg = 'Belum ada angka di atas sel ini.'; else { catatHasil(c, arg, v); c.style.textAlign = 'right'; caretIn(c, true); ragu = v; } }
      if (op === 'del' || !t.rows.length || !gridOf(t).cols) { const w = boxOfTable(t), q = node('<p><br></p>').firstChild, src = w.nextElementSibling; if (src && src.dataset.sumber) src.remove(); w.replaceWith(q); caretIn(q); }
      if (t.isConnected && /^del/.test(op)) restyle(t);
      if (t.isConnected && tableNow() !== t) { const g = gridOf(t); at((g.g[Math.min(B.r1, g.rows.length - 1)] || [])[Math.min(B.c1, g.cols - 1)]); }
      box = null;
    });
    if (msg) toast(msg);
    else if (ragu && ragu.ragu) tanyaFormat(t, ragu, op, arg);
    if (op === 'baris' || op === 'kolom' || op === 'semua') {
      const c = op === 'baris' ? [G.g[B.r1][0], G.g[B.r2].at(-1)] : op === 'kolom' ? [G.g[0][B.c1], G.g.at(-1)[B.c2]] : [G.g[0][0], G.g.at(-1).at(-1)];
      box = { t, a: c[0], b: c[1] };
      drawOver();
      sync();
    }
  }
  function tanyaFormat(t, R, op, arg) { // angka seperti 1,125 bisa berarti dua hal, jadi penulis yang menentukan
    const koma = R.ragu === ',';
    toast(koma ? `${R.contoh} dibaca sebagai desimal (${R.contoh.replace(',', ' koma ')}).` : `${R.contoh} dibaca sebagai ribuan (${R.contoh.replace('.', '')}).`, { lama: 12000, aksi: [[koma ? 'Itu ribuan' : 'Itu desimal', () => { if (!t.isConnected) return; act(() => { t.dataset.angka = 'en'; if (op === 'urut') keep(() => sortBy(t, B0(t), +arg)); hitungUlang(t); }); toast('Dihitung ulang.'); }]] });
  }
  const B0 = t => { const c = cellNow(), p = c && gridOf(t).at.get(c); return p ? p.c : 0; };
  function nextCell(back) {
    const c = cellNow(), t = c.closest('table'), L = all('td,th', t), i = L.indexOf(c) + (back ? -1 : 1);
    box = null;
    if (L[i]) { const r = document.createRange(); r.selectNodeContents(L[i]); if (!plain(L[i])) r.collapse(true); select(r); reveal(L[i]); }
    else if (!back) act(() => { const n = gridOf(t).rows.length, tot = !!t.dataset.total; caretIn(addRow(t, n - 1 - (tot ? 1 : 0), true)); });
  }
  function tableSource() {
    const t = tableNow();
    if (!t) return;
    const w = boxOfTable(t), now = w.nextElementSibling && w.nextElementSibling.dataset.sumber ? w.nextElementSibling : null;
    ask('Sumber tabel', [{ id: 'q', label: 'Sumber', val: now ? now.textContent.replace(/^sumber\s*:\s*/i, '') : '', ph: 'Laporan keuangan 3Q26, BEI' }], 'Simpan Sumber', v => {
      act(() => { if (now) now.remove(); if (v.q) w.after(node(`<p data-sumber="1" style="margin:-6px 0 16px;${KECIL}">${esc(sumber(v.q))}</p>`)); });
    });
  }

  /* ---- Gambar ---- */
  const figNow = () => img && body.contains(img) ? img.closest('figure') || img : null;
  function pickImage(el) { img = el; if (el) { const f = figNow(); const r = document.createRange(); r.selectNode(el); range = null; if (f !== el || el.parentElement !== body) { r.collapse(true); range = r; } tabTo('gambar'); } sync(); drawOver(); }
  function imageOp(op, arg) {
    let f = figNow();
    if (!f) return;
    if (op === 'ganti') return openImage(ed, f);
    record();
    if (f === img && op !== 'hapus') { const w = document.createElement('figure'); w.style.margin = '16px 0'; const host = topOf(f); host.before(w); w.append(f); if (!host.textContent.trim() && !host.querySelector('img') && host.isConnected) host.remove(); f = w; }
    if (op === 'rata') { f.style.margin = arg === 'center' ? '16px auto' : arg === 'right' ? '16px 0 16px auto' : '16px 0'; f.style.textAlign = arg === 'left' ? '' : arg; if (!f.style.width && arg !== 'left') f.style.width = '75%'; f.dataset.rata = arg; img.style.width = '100%'; }
    if (op === 'lebar') { f.style.width = arg === '100' ? '' : arg + '%'; img.style.width = '100%'; if (f.dataset.rata && f.dataset.rata !== 'left') f.style.margin = f.dataset.rata === 'center' ? '16px auto' : '16px 0 16px auto'; }
    if (op === 'naik' || op === 'turun') { const h = topOf(f), to = op === 'naik' ? h.previousElementSibling : h.nextElementSibling; if (to && !to.matches('[data-catatan]')) { if (op === 'naik') to.before(h); else to.after(h); } }
    if (op === 'hapus') { const h = f === img ? f : topOf(f), n = h.nextElementSibling; h.remove(); img = null; start(); body.focus({ preventScroll: true }); caretIn(n || lastText()); tabTo('beranda'); }
    record();
    changed(true);
    sync();
    if (img) reveal(img);
  }

  /* ---- Cari dan ganti ---- */
  const F = k => root.querySelector(`.find [data-f=${k}]`);
  function showFind(on, rep) {
    const el = root.querySelector('.find');
    if (on && isRaw()) return toast('Cari dan ganti ada di Editor Visual.');
    el.hidden = !on;
    if (!on) { find.hits = []; find.i = -1; drawOver(); return; }
    el.classList.toggle('is-ganti', !!rep || el.classList.contains('is-ganti'));
    const r = cur(), s = r && !r.collapsed ? r.toString().trim() : '';
    if (s && s.length < 60 && !/\n/.test(s)) F('q').value = s;
    F('q').focus();
    F('q').select();
    search();
  }
  function search(stay) {
    const q = F('q').value;
    find.hits = [];
    if (q) {
      const e = q.replace(/[.*+?^${}()|[\]\\]/g, '\\$&').replace(/ /g, '[ \\u00a0]'), re = new RegExp(find.ww ? `(?<![\\p{L}\\p{N}])${e}(?![\\p{L}\\p{N}])` : e, find.cs ? 'gu' : 'giu');
      linesOf(body).forEach(l => { for (const m of lineText(l).matchAll(re)) find.hits.push({ l, from: m.index, to: m.index + m[0].length }); });
    }
    if (!stay) { const r = cur(); find.i = find.hits.length ? Math.max(0, r ? find.hits.findIndex(h => { const a = document.createRange(); a.setStart(...pointAt(h.l, h.from, true)); return a.compareBoundaryPoints(0, r) >= 0; }) : 0) : -1; }
    else find.i = Math.min(find.i, find.hits.length - 1);
    F('n').textContent = !q ? '' : find.hits.length ? `${find.i + 1} dari ${find.hits.length}` : 'Nggak ketemu';
    drawOver();
  }
  const rangeOf = h => { const r = document.createRange(); r.setStart(...pointAt(h.l, h.from, true)); r.setEnd(...pointAt(h.l, h.to)); return r; };
  function hop(d) {
    if (!find.hits.length) return;
    find.i = (find.i + d + find.hits.length) % find.hits.length;
    range = rangeOf(find.hits[find.i]);
    F('n').textContent = `${find.i + 1} dari ${find.hits.length}`;
    showRange(range);
    drawOver();
  }
  function replaceNow(every) {
    if (!find.hits.length) return;
    const to = F('r').value, n = every ? find.hits.length : 1, i = find.i;
    record();
    if (every) [...find.hits].reverse().forEach(h => { const l = linesOf(body).find(x => x.el === h.l.el && x.nodes[0] === h.l.nodes[0]) || h.l; replaceIn(l, h.from, h.to, to); find.hits.forEach(o => { if (o.l.el === h.l.el && o !== h && o.to <= h.from && o.l.nodes[0] === h.l.nodes[0]) o.l = l; }); });
    else { const h = find.hits[Math.max(0, i)]; replaceIn(h.l, h.from, h.to, to); }
    range = null;
    record();
    changed(true);
    search(true);
    if (every) toast(`${n} teks diganti. Bisa diurungkan.`);
    else { find.i = Math.min(i, find.hits.length - 1); if (find.hits.length) { find.i--; hop(1); } }
  }
  const showRange = r => { const e = r.startContainer.nodeType === 1 ? r.startContainer : r.startContainer.parentElement; if (e && e.scrollIntoView) e.scrollIntoView({ block: 'center' }); };

  /* ---- Rapikan ---- */
  function tidy() {
    const el = isRaw() ? document.createElement('div') : body;
    if (isRaw()) { saveVersion(p, 'Sebelum dirapikan'); el.innerHTML = muat(raw.value).html; } else record();
    let n = 0;
    all('p,h1,h2,h3,h4,h5,h6', el).forEach(e => {
      if (!e.textContent.replace(/[\u00a0\u200b]/g, ' ').trim() && !e.querySelector('img,svg,iframe') && !e.closest('td,th,li')) { e.remove(); n++; return; }
      const w = document.createTreeWalker(e, 4);
      while (w.nextNode()) { const t = w.currentNode.data.replace(/\u00a0/g, ' ').replace(/ {2,}/g, ' '); if (t !== w.currentNode.data) { w.currentNode.data = t; n++; } }
    });
    if (isRaw()) raw.value = rawLama = pulang(el.innerHTML.trim()); else start();
    record();
    changed(true);
    toast(n ? `${n} bagian dirapikan. ${isRaw() ? 'Versi sebelumnya ada di Tinjau, Versi.' : 'Bisa diurungkan.'}` : 'Paragrafnya sudah rapi.');
  }

  /* ---- Enter, spasi ajaib, dan tombol papan ketik ---- */
  function softBreak() { cut(); const r = cur(), br = document.createElement('br'); r.insertNode(br); const next = br.nextSibling; if (!next || (next.nodeType === 3 && !next.length && !next.nextSibling)) br.after(document.createElement('br')); const q = document.createRange(); q.setStartAfter(br); q.collapse(true); select(q); }
  function enter() { // true kalau sudah ditangani di sini
    const r = cur(), n = r.startContainer, e = n.nodeType === 1 ? n : n.parentElement, has = sel => { const x = e.closest(sel); return x && body.contains(x) && x !== body ? x : null; };
    if (has('td,th') && !has('li')) { softBreak(); return true; }
    const cap = has('figcaption');
    if (cap) { const q = node('<p><br></p>').firstChild; topOf(cap).after(q); caretIn(q); return true; }
    if (has('pre')) { cut(); const l = linesNow()[0]; putInline(node(l && l.from === lineLen(l.l) && !/\n$/.test(lineText(l.l)) ? '\n\n' : '\n')); const s = cur(); if (s.startContainer.nodeType === 3 && /\n\n$/.test(s.startContainer.data)) caretAt(s.startContainer, s.startContainer.length - 1); return true; }
    const h = has('h1,h2,h3,h4,h5,h6,[data-sumber]');
    if (h && r.collapsed) { const l = { el: h, nodes: [...h.childNodes] }; if (lineText(l).trim() && offsetIn(l, n, r.startOffset) >= lineLen(l)) { const q = node('<p><br></p>').firstChild; h.after(q); caretIn(q); return true; } }
    const w = has('blockquote,[data-kotak]'), q0 = has('p');
    if (w && q0 && !q0.textContent.replace(/\u200b/g, '').trim() && q0 === w.lastElementChild && w.children.length > 1) { q0.removeAttribute('style'); w.after(q0); caretIn(q0); return true; }
    if (q0 && q0.parentElement === body && /^-{3,}$/.test(q0.textContent.trim())) { const hr = document.createElement('hr'); q0.before(hr); q0.innerHTML = '<br>'; caretIn(q0); return true; }
    return false;
  }
  function magic() { // "## " jadi heading, "- " jadi daftar, "**teks**" jadi tebal
    const r = cur();
    if (!r || !r.collapsed || r.startContainer.nodeType !== 3) return;
    const x = linesNow()[0];
    if (!x) return;
    const { l, from } = x, text = lineText(l).slice(0, from).replace(/\u00a0/g, ' ');
    const b = text.match(/\*\*([^*\s](?:[^*]*[^*\s])?)\*\*$/);
    if (b) { record(); const s = from - b[0].length; replaceIn(l, from - 2, from, ''); replaceIn(l, s, s + 2, ''); mapRuns(l, s, s + b[1].length, q => ({ m: setMark(q.m, 'b', true) })); const end = s + b[1].length; const runs = cutRuns(runsOf(l), end); let n = 0, i = 0; while (i < runs.length && n < end) { n += runs[i].n ? 1 : runs[i].t.length; i++; } runs.splice(i, 0, { t: '\u200b', m: { x: [] } }); setRuns(l, runs); caretAt(...pointAt(l, end + 1)); return changed(); }
    if (!/^(P|DIV)$/.test(l.el.tagName) || l.el.parentElement !== body) return;
    const m = text.match(/^(#{1,6}|[-*•]|\d{1,2}[.)]|>) $/);
    if (!m) return;
    record();
    replaceIn(l, 0, from, '');
    caretIn(l.el);
    const k = m[1];
    if (k[0] === '#') blockTo('h' + k.length); else if (k === '>') blockTo('blockquote'); else if (/^\d/.test(k)) listTo('ol', '', parseInt(k, 10) > 1 ? parseInt(k, 10) : 0); else listTo('ul');
  }

  /* ---- Daftar perintah ---- */
  function command(c, arg) {
    if (/^t:/.test(c)) return c === 't:sumber' ? tableSource() : tableOp(c.slice(2), arg);
    if (/^g:/.test(c)) return imageOp(c.slice(2), arg);
    const both = { gambar: () => openImage(ed), grafik: () => openChart(ed), import: () => importFile(ed), rapi: tidy, kerangka: () => insert(OUTLINE), hitung: () => openStats(ed), versi: () => side.open('versi', ed), cek: () => side.open('cek', ed), pintasan: () => open('d-pintas'), simpanversi: () => { saveVersion(p, 'Disimpan manual'); toast('Versi ini disimpan. Lihat di Tinjau, Versi.'); }, terang: gantiTema };
    if (both[c]) return both[c]();
    if (BLOCK[c]) { insert(BLOCK[c]()); if (c === 'valuasi' || c === 'target') toast('Angkanya masih contoh. Ganti dulu sebelum terbit.'); return; }
    if (isRaw()) return;
    if (/^h[1-6]$/.test(c)) return blockTo(c);
    const one = {
      undo: () => step(-1), redo: () => step(1), tabel: () => openTable(ed), link: () => openLink(ed), warna: () => openPop('warna', ed, arg), stabilo: () => openPop('stabilo', ed, arg),
      bold: () => toggle('b'), italic: () => toggle('i'), underline: () => toggle('u'), strikeThrough: () => toggle('s'), sub: () => toggle('sub'), sup: () => toggle('sup'), kodebaris: () => toggle('code'),
      insertUnorderedList: () => listTo('ul'), insertOrderedList: () => listTo('ol'), daftar: () => { listTo(arg.slice(0, 2), arg.slice(3)); }, mulai: () => listTo('ol', '', +arg || 1),
      indent: () => indent(1), outdent: () => indent(-1), justifyLeft: () => align('left'), justifyCenter: () => align('center'), justifyRight: () => align('right'), justifyFull: () => align('justify'),
      blockquote: () => blockTo('blockquote'), pre: () => blockTo('pre'), kotak: () => blockTo('kotak'), sumber: () => blockTo('sumber'), normal: () => blockTo('p'), bersih: wipe,
      font: () => format(m => setMark(m, 'font', arg)), ukuran: () => format(m => setMark(m, 'size', arg)), besarkan: () => resize(1), kecilkan: () => resize(-1), kapital: () => letterCase(arg), kuas: () => brush(false), kuaskunci: () => brush(true),
      baris: () => blockStyle({ lineHeight: arg }), jarakatas: () => blockStyle({ marginTop: arg }), jarakbawah: () => blockStyle({ marginBottom: arg }), kiri: () => blockStyle({ marginLeft: arg }), kanan: () => blockStyle({ marginRight: arg }), pertama: () => blockStyle({ textIndent: arg }),
      naik: () => moveBlock(-1), turun: () => moveBlock(1), gandakan: copyBlock, hapusblok: dropBlock, cari: () => showFind(true), ganti: () => showFind(true, true), semua: () => { focus(); const r = document.createRange(); r.selectNodeContents(body); select(r); sync(); },
      catatan: addNote, daftarisi: addToc, simbol: () => type(arg), isi: () => side.open('isi', ed),
    };
    if (one[c]) one[c]();
  }

  /* ---- Pita ---- */
  function tabTo(k, byUser) {
    tabNow = k;
    all('[data-tab]', ribbon).forEach(b => b.setAttribute('aria-selected', b.dataset.tab === k));
    all('[data-grup]', ribbon).forEach(g => { g.hidden = g.dataset.grup !== k; });
    if (byUser && root.classList.contains('is-ciut')) root.classList.remove('is-ciut');
    const b = ribbon.querySelector(`[data-tab="${k}"]`);
    if (b && b.scrollIntoView && root.classList.contains('is-panel')) b.scrollIntoView({ block: 'nearest', inline: 'center' });
  }
  function sync() { // tombol menyala sesuai format di posisi kursor
    if (isRaw()) return;
    if (inside()) { const r = getSelection().getRangeAt(0); range = r.cloneRange(); if (img && !r.collapsed) img = null; }
    if (img && !body.contains(img)) img = null;
    const t = tableNow(), tag = blockTag(), m = marksAt(), els = cur() ? uniq(linesNow().slice(0, 1).map(x => x.l.el)) : [], e = els[0], li = e && e.closest('li'), list = li && body.contains(li) ? li.parentElement : null;
    const al = e ? e.style.textAlign || 'left' : 'left', kinds = { bold: 'b', italic: 'i', underline: 'u', strikeThrough: 's', sub: 'sub', sup: 'sup', kodebaris: 'code' };
    const aligns = { justifyLeft: /^(left|start)$/.test(al), justifyCenter: al === 'center', justifyRight: al === 'right', justifyFull: al === 'justify' };
    all('[data-cmd]', root).forEach(b => {
      const c = b.dataset.cmd;
      let on = null;
      if (kinds[c]) on = !!m[kinds[c]];
      else if (c in aligns) on = aligns[c];
      else if (c === 'insertUnorderedList') on = !!list && list.tagName === 'UL';
      else if (c === 'insertOrderedList') on = !!list && list.tagName === 'OL';
      else if (c === 'kuas') on = paintbrush.on;
      else if (c === 'link') on = !!m.a;
      else if (c === 'undo') { b.disabled = hist.i <= 0 && !hist.timer; } else if (c === 'redo') { b.disabled = hist.i >= hist.list.length - 1; }
      else if (t && c === 't:judul') on = !!headRows(t); else if (t && c === 't:total') on = !!t.dataset.total; else if (t && c === 't:belang') on = !!t.dataset.belang;
      else if (img && c === 'g:lebar') { const f = figNow(); on = b.dataset.arg === (f && parseInt(f.style.width, 10) || 100) + ''; } else if (img && c === 'g:rata') { const f = figNow(); on = b.dataset.arg === (f && f.dataset.rata || 'left'); }
      else if (/^(h\d|normal|blockquote|pre|kotak|sumber)$/.test(c)) on = c === (tag === 'p' ? 'normal' : tag);
      if (on !== null) b.setAttribute('aria-pressed', on);
    });
    blok.value = tag;
    all('[data-gaya-nama]', root).forEach(x => { x.textContent = NAMA[tag] || 'Normal'; });
    const fs = root.querySelector('[data-pilih=font]'), us = root.querySelector('[data-pilih=ukuran]');
    fs.value = [...fs.options].some(o => o.value === (m.font || '').replace(/"/g, '')) ? (m.font || '').replace(/"/g, '') : '';
    us.value = [...us.options].some(o => o.value === (m.size || '')) ? m.size || '' : '';
    if (e) for (const [k, prop] of [['baris', 'lineHeight'], ['jarakatas', 'marginTop'], ['jarakbawah', 'marginBottom'], ['kiri', 'marginLeft'], ['kanan', 'marginRight'], ['pertama', 'textIndent']]) { const s = root.querySelector(`[data-pilih=${k}]`); if (s) s.value = [...s.options].some(o => o.value === e.style[prop]) ? e.style[prop] : ''; }
    const show = (k, on) => { all(`[data-tab="${k}"],[data-konteks="${k}"]`, root).forEach(b => { b.hidden = !on; }); if (!on && tabNow === k) tabTo('beranda'); };
    show('tabel', !!t);
    show('gambar', !!img);
    const r = cur(), sel = r && !r.collapsed ? (r.toString().trim().match(/\S+/g) || []).length : 0;
    root.querySelector('[data-pilihan]').textContent = sel > 1 ? `${sel.toLocaleString('id-ID')} kata dipilih` : '';
    drawOver();
  }

  /* ---- Lapisan di atas kertas: pegangan tabel, gambar, sel terpilih, hasil cari ---- */
  const rel = (r, P) => `left:${r.left - P.left}px;top:${r.top - P.top}px;width:${r.width}px;height:${r.height}px`;
  let drawn = 0;
  function drawOver() { cancelAnimationFrame(drawn); drawn = requestAnimationFrame(paintOver); }
  function paintOver() {
    if (paper.hidden || !paper.isConnected) return;
    const P = paper.getBoundingClientRect(), out = [], t = !img && tableNow();
    find.hits.slice(0, 300).forEach((h, i) => { if (!h.l.el.isConnected) return; let R; try { R = rangeOf(h); } catch { return; } if (R.getClientRects) [...R.getClientRects()].forEach(b => out.push(`<i class="hit${i === find.i ? ' is-now' : ''}" style="${rel(b, P)}"></i>`)); });
    if (img && body.contains(img)) { const b = img.getBoundingClientRect(); out.push(`<div class="frame" style="${rel(b, P)}"><button type="button" data-besar aria-label="Geser buat mengubah lebar gambar"></button></div>`); }
    if (t) {
      const w = boxOfTable(t).getBoundingClientRect(), tr = t.getBoundingClientRect(), G = gridOf(t), B = many() ? picked() : null;
      if (B) B.cells.forEach(c => { const b = c.getBoundingClientRect(), l = Math.max(b.left, w.left), r = Math.min(b.right, w.right); if (r > l) out.push(`<i class="sel" style="${rel({ left: l, top: b.top, width: r - l, height: b.height }, P)}"></i>`); });
      const seen = new Set();
      G.rows.forEach((_, r) => { for (let c = 0; c < G.cols; c++) { const x = G.g[r][c], q = x && G.at.get(x); if (!x || q.c + q.cs - 1 !== c || seen.has(c)) continue; const b = x.getBoundingClientRect(); seen.add(c); if (b.right >= w.left && b.right <= w.right + 2) out.push(`<button type="button" class="grip" data-kolom="${c}" aria-label="Geser buat mengubah lebar kolom ${c + 1}" style="left:${b.right - P.left}px;top:${tr.top - P.top}px;height:${tr.height}px"></button>`); } });
      out.push(`<button type="button" class="more" data-cmd="t:addrow" aria-label="Tambah baris" title="Tambah baris" style="left:${w.left - P.left + w.width / 2}px;top:${tr.bottom - P.top}px">${icon('plus')}</button>`);
    }
    setHTML(over, out.join(''));
  }

  /* ---- Mode menulis di HP: judul dan pengaturan disembunyikan, alat pindah ke atas papan ketik ---- */
  function write(on) {
    if (on && (wide() || isRaw())) return;
    if (root.classList.contains('is-nulis') === on) return;
    const before = body.getBoundingClientRect().top;
    root.classList.toggle('is-nulis', on);
    document.body.classList.toggle('is-nulis', on);
    if (!on) { panel(false); document.activeElement === body && body.blur(); }
    const moved = body.getBoundingClientRect().top - before;
    if (on && moved) scrollBy(0, moved);
    if (!on) { grow(); root.scrollIntoView({ block: 'start' }); }
    root.querySelector('[data-judul]').textContent = val(p + '-judul') || 'Judul belum diisi';
    fit();
  }
  function panel(on) { // panel alat menggantikan papan ketik, seperti di Word versi HP
    if (root.classList.contains('is-panel') === on) return;
    const r = cur() && cur().cloneRange();
    root.classList.toggle('is-panel', on);
    body.inputMode = on ? 'none' : '';
    root.querySelector('[data-alat]').setAttribute('aria-pressed', on);
    body.blur();
    if (root.classList.contains('is-nulis')) { body.focus({ preventScroll: true }); if (r) select(r); }
    if (on) tabTo(img ? 'gambar' : tableNow() ? 'tabel' : tabNow);
    setTimeout(ensureCaret, 60);
  }
  function ensureCaret() { // kursor nggak boleh ketutup bar atas, alat, atau papan ketik
    const r = cur();
    if (!r || document.activeElement !== body || !r.getBoundingClientRect) return;
    const c = caretRect(r), topEdge = bars.getBoundingClientRect().bottom + 12, view0 = VV ? VV.offsetTop + VV.height : innerHeight;
    const tools = root.querySelector('.mbar'), low = root.classList.contains('is-nulis') ? (root.classList.contains('is-panel') ? ribbon : tools).getBoundingClientRect().top : view0 - (wide() ? 44 : 60), bottom = Math.min(view0, low || view0) - 20;
    const d = c.bottom > bottom ? c.bottom - bottom : c.top < topEdge && c.bottom > 0 ? c.top - topEdge : 0;
    if (Math.abs(d) > 2) (root.classList.contains('is-full') ? root : window).scrollBy(0, d);
  }
  const setFull = on => { root.classList.toggle('is-full', on); document.body.classList.toggle('is-fokus', on); full.setAttribute('aria-pressed', on); all('[data-fokus]', root).forEach(b => b.setAttribute('aria-pressed', on)); if (on && !isRaw()) { focus(); write(true); } drawOver(); };

  /* ---- Kejadian ---- */
  const tapTool = '[data-cmd],[data-menu],[data-pop],[data-tab],[data-alat],[data-full],[data-fokus],.grip,.more';
  root.addEventListener('mousedown', e => { if (e.target.closest(tapTool)) e.preventDefault(); });
  root.addEventListener('click', e => {
    const b = e.target.closest('button');
    if (!b || b.disabled) return;
    const d = b.dataset;
    if (d.cmd) command(d.cmd, d.arg);
    if (d.pop) openPop(d.pop, ed, b);
    if (d.tab) tabTo(d.tab, true);
    if (d.mode) { mode(d.mode); changed(true); }
    if ('menu' in d) { if (M.open) hideMenu(); else { if (wide()) focus(); showMenu(ed, '', b.getBoundingClientRect(), null); } }
    if ('full' in d || 'fokus' in d) setFull(!root.classList.contains('is-full'));
    if ('selesai' in d) { setFull(false); write(false); }
    if ('alat' in d) panel(!root.classList.contains('is-panel'));
    if (d.buka) { tabTo(d.buka, true); panel(true); }
    if ('ciut' in d) { root.classList.toggle('is-ciut'); b.setAttribute('aria-expanded', !root.classList.contains('is-ciut')); }
    if ('copy' in d) copy(get(), 'HTML tersalin. Bisa langsung ditempel di Kode HTML (Raw) di situs.');
    if (d.find) ({ next: () => hop(1), prev: () => hop(-1), satu: () => replaceNow(false), semua: () => replaceNow(true), tutup: () => { showFind(false); focus(); }, cs: () => { find.cs = !find.cs; b.setAttribute('aria-pressed', find.cs); search(); }, ww: () => { find.ww = !find.ww; b.setAttribute('aria-pressed', find.ww); search(); }, mode: () => { root.querySelector('.find').classList.toggle('is-ganti'); } })[d.find]();
    if (d.zoom) { view.zoom = Math.max(80, Math.min(160, d.zoom === '0' ? 100 : view.zoom + +d.zoom)); saveView(); syncView(); drawOver(); }
  });
  root.addEventListener('dblclick', e => { const b = e.target.closest('[data-cmd=kuas]'); if (b) { paintbrush.on = false; brush(true); } });
  blok.addEventListener('change', () => blockTo(blok.value));
  all('[data-pilih]', root).forEach(s => s.addEventListener('change', () => { command(s.dataset.pilih, s.value); if (wide()) body.focus({ preventScroll: true }); }));
  F('q').addEventListener('input', () => { search(); if (find.i >= 0) showRange(rangeOf(find.hits[find.i])); });
  all('.find input', root).forEach(i => i.addEventListener('keydown', e => {
    e.stopPropagation();
    if (e.key === 'Enter') { e.preventDefault(); if (i.dataset.f === 'r') replaceNow(false); else hop(e.shiftKey ? -1 : 1); }
    if (e.key === 'Escape') { e.preventDefault(); showFind(false); focus(); }
  }));
  body.addEventListener('focus', () => { if (!body.children.length) { start(); caretIn(body.firstElementChild); } requestAnimationFrame(() => write(true)); });
  body.addEventListener('beforeinput', e => {
    const k = e.inputType;
    if (hist.timer && /^(delete|insert)/.test(k) && cur() && !cur().collapsed) record(); // simpan dulu sebelum teks terpilih diganti
    if (k === 'historyUndo') { e.preventDefault(); step(-1); } if (k === 'historyRedo') { e.preventDefault(); step(1); }
    const f = { formatBold: 'bold', formatItalic: 'italic', formatUnderline: 'underline', formatStrikeThrough: 'strikeThrough' }[k];
    if (f) { e.preventDefault(); command(f); }
    if (k === 'insertParagraph' && inside() && enter()) { e.preventDefault(); changed(); ensureCaret(); }
    if (/^delete/.test(k) && img) { e.preventDefault(); imageOp('hapus'); }
    const cells = /^(delete|insertText)/.test(k) && many();
    if (cells) { e.preventDefault(); act(() => { cells.forEach(c => { c.innerHTML = '<br>'; }); caretIn(cells[0]); box = null; if (k === 'insertText' && e.data) putInline(node(esc(e.data))); }); }
  });
  body.addEventListener('input', e => {
    img = null;
    if (e.inputType === 'insertText' && e.data) { hist.huruf = (hist.huruf || 0) + e.data.length; if (/\s/.test(e.data) && hist.huruf > (body.innerHTML.length > 1e6 ? 120 : 12)) { notes(); record(); } } // undo mundur beberapa kata, bukan semuanya
    const loose = [...body.childNodes].filter(n => n.nodeType === 3 && n.data.trim());
    if (loose.length) keep(() => loose.forEach(n => { const q = document.createElement('p'); n.before(q); q.append(n); }));
    magic();
    changed();
    slash(ed);
    ensureCaret();
  });
  raw.addEventListener('input', () => { if (rawLama.length > 400 && raw.value.length < rawLama.length * .7) simpanVersi(p, { h: rawLama, n: wordsIn(new DOMParser().parseFromString(rawLama, 'text/html').body), raw: true }, 'Sebelum banyak dihapus'); rawLama = raw.value; changed(true); });
  let lepasTab = false;
  root.addEventListener('keydown', e => {
    if (!/^(Tab|Shift|Control|Alt|Meta)$/.test(e.key)) lepasTab = e.key === 'Escape';
    if (e.key === 'Escape' && !e.defaultPrevented) { if (paintbrush.on) { paintbrush.on = false; sync(); } else if (img) { img = null; sync(); } else if (root.classList.contains('is-full')) setFull(false); }
    if (isRaw() || !(e.target === body || body.contains(e.target))) return;
    if (e.key === 'Tab' && !e.ctrlKey && !e.altKey) {
      if (cellNow()) { e.preventDefault(); return nextCell(e.shiftKey); }
      if (lepasTab) { lepasTab = false; return; } // Esc lalu Tab: keluar dari area nulis
      e.preventDefault();
      return indent(e.shiftKey ? -1 : 1);
    }
    if (box && /^(Arrow|Home|End|Page)/.test(e.key) && !e.shiftKey) { box = null; drawOver(); }
    if (img && /^(Delete|Backspace)$/.test(e.key)) { e.preventDefault(); return imageOp('hapus'); }
    if (img && e.key === 'Enter') { e.preventDefault(); const q = node('<p><br></p>').firstChild; topOf(img).after(q); img = null; caretIn(q); return done(); }
    const k = SHORT.find(s => s.on(e));
    if (k) { e.preventDefault(); if (k.cmd === 'tutup') return; command(k.cmd, k.arg); }
  });
  body.addEventListener('paste', async e => {
    const d = e.clipboardData, pic = [...d.files].find(f => f.type.startsWith('image/')), markup = d.getData('text/html'), text = d.getData('text/plain');
    e.preventDefault();
    if (pic && !/<(p|table|li|h\d)\b/i.test(markup)) { const u = await unggah(pic); if (u) insert(figure(u, '', '')); return; }
    const r = cur();
    const milik = (markup.match(/data-avenir="([\w-]+)"/) || [])[1], url = text.trim();
    if (/^(https?:\/\/|www\.)[^\s<>"]+$/i.test(url) && !milik && (!markup || new DOMParser().parseFromString(markup, 'text/html').body.textContent.trim() === url)) return linkTo(ed, /^www/i.test(url) ? 'https://' + url : url, r && !r.collapsed ? null : url);
    if (cellNow() && text.includes('\t')) return fillCells(parseTable(text));
    if (milik) return tempelMilik(milik, markup);
    if (markup) { const c = cleanPaste(markup); if (!c) return; if (cellNow()) { const x = node(c); all('table', x).forEach(t => t.replaceWith(t.textContent)); const h = document.createElement('div'); h.append(x); return insert(h.innerHTML); } return insert(wrapLoose(c)); }
    if (text.includes('\t')) return insert(tableHTML(parseTable(text), true));
    const parts = text.replace(/\r/g, '').split(/\n+/).filter(s => s.trim());
    if (parts.length) insert(parts.length === 1 ? esc(parts[0]) : parts.map(s => `<p>${esc(s)}</p>`).join(''));
  });
  function fillCells(rows) { // tempel sel Excel ke tabel yang sudah ada, tabelnya melebar sendiri
    const t = tableNow(), B = picked();
    act(() => {
      while (gridOf(t).rows.length < B.r1 + rows.length) addRow(t, gridOf(t).rows.length - 1, true);
      while (gridOf(t).cols < B.c1 + rows[0].length) addCol(t, gridOf(t).cols - 1, true);
      const G = gridOf(t);
      rows.forEach((r, y) => r.forEach((v, x) => { const c = G.g[B.r1 + y][B.c1 + x]; if (c) c.innerHTML = v ? esc(v) : '<br>'; }));
      alignNumbers(t); restyle(t);
      caretIn(G.g[B.r1][B.c1]);
    });
  }
  /* Salin dan potong: gaya, kotak, dan bentuk tabel ikut. Tempelan dari editor ini dikenali lewat data-avenir */
  function isiSalinan() {
    const B = many() && picked(), wadah = document.createElement('div');
    if (B) {
      const t = tableNow(), q = t.cloneNode(false), sek = {}, teks = [];
      range2(B.r1, B.r2).forEach(r => {
        const tr = B.G.rows[r], k = tr.parentElement.tagName, s = sek[k] = sek[k] || q.appendChild(document.createElement(k)), n = document.createElement('tr');
        range2(B.c1, B.c2).forEach(c => { const x = B.G.g[r][c]; if (x && B.G.at.get(x).r === r && B.G.at.get(x).c === c) n.append(x.cloneNode(true)); });
        s.append(n);
        teks.push(range2(B.c1, B.c2).map(c => plain(B.G.g[r][c])).join('\t'));
      });
      if (B.r2 < B.G.rows.length - 1) delete q.dataset.total;
      q.style.minWidth = q.style.tableLayout = '';
      wadah.innerHTML = wrapTable(q);
      return [wadah, teks.join('\n')];
    }
    if (img) { const f = figNow() || img; wadah.append(f.cloneNode(true)); return [wadah, img.alt || '']; }
    const r = cur();
    if (!r || r.collapsed) return null;
    let isi = r.cloneContents(), n = r.commonAncestorContainer;
    if (n.nodeType !== 1) n = n.parentElement;
    const penuh = e => e.textContent.replace(/\s|\u200b/g, '') === r.toString().replace(/\s|\u200b/g, ''), jalur = [];
    for (let e = n; e && e !== body; e = e.parentElement) jalur.push(e);
    const sel = jalur.findIndex(e => /^(TD|TH)$/.test(e.tagName)), J = sel < 0 ? jalur : jalur.slice(0, sel);
    let atas = -1; // pembungkus terluar yang seluruh isinya ikut dipilih dan memang punya bentuk
    J.forEach((e, i) => { if (isInline(e) || /^(TABLE|TBODY|THEAD|TR)$/.test(e.tagName) || (penuh(e) && (e.tagName !== 'P' || e.getAttribute('style')))) atas = i; });
    J.slice(0, atas + 1).forEach(e => { const w = e.cloneNode(false); w.append(isi); isi = w; });
    wadah.append(isi);
    return [wadah, getSelection().toString().replace(/\u200b/g, '')];
  }
  function salin(e) {
    const s = isiSalinan();
    if (!s) return false;
    all('[contenteditable]', s[0]).forEach(x => x.removeAttribute('contenteditable'));
    clip.id = 'a' + Date.now().toString(36) + Math.random().toString(36).slice(2, 7);
    clip.html = s[0].innerHTML.replace(/\u200b/g, '');
    clip.cat = Object.fromEntries(all('sup[data-cat]', s[0]).map(x => [x.dataset.cat, (body.querySelector(`[data-catatan] li[data-cat="${x.dataset.cat}"]`) || { outerHTML: '' }).outerHTML]));
    e.clipboardData.setData('text/html', `<div data-avenir="${clip.id}">${pulang(clip.html)}</div>`);
    e.clipboardData.setData('text/plain', s[1]);
    e.preventDefault();
    return true;
  }
  function tempelMilik(id, markup) { // dari editor yang sama dipakai apa adanya; dari tab lain disaring dulu
    let h = clip.html;
    if (id !== clip.id) { const { doc } = bersihkan(markup, 'tempel'), w = doc.querySelector('[data-avenir]'); h = (w || doc.body).innerHTML; }
    const f = document.createElement('div');
    f.innerHTML = h;
    all('[data-catatan],nav[data-isi]', f).forEach(x => x.remove());
    all('sup[data-cat]', f).forEach(x => { // catatan kaki ikut pindah kalau dipotong, dan tidak dobel kalau disalin
      const li = id === clip.id && clip.cat[x.dataset.cat];
      if (!li || body.querySelector(`sup[data-cat="${x.dataset.cat}"]`)) return x.remove();
      if (!body.querySelector('[data-catatan]')) body.append(node(CATATAN));
      if (!body.querySelector(`[data-catatan] li[data-cat="${x.dataset.cat}"]`)) body.querySelector('[data-catatan] ol').append(node(li));
      x.setAttribute('contenteditable', 'false');
    });
    all('[id]', f).forEach(x => x.removeAttribute('id'));
    if (cellNow()) all('table', f).forEach(t => t.replaceWith(t.textContent));
    if (f.innerHTML) insert(wrapLoose(f.innerHTML));
  }
  body.addEventListener('copy', salin);
  body.addEventListener('cut', e => {
    const B = many() && picked();
    if (!salin(e)) return;
    if (B) act(() => { B.cells.forEach(c => { c.innerHTML = '<br>'; }); caretIn(B.cells[0]); box = null; });
    else if (img) imageOp('hapus');
    else act(cut);
  });
  /* Klik: gambar terpilih, area kosong di bawah jadi tempat nulis, seret antar sel memilih kotak */
  let from = null;
  body.addEventListener('mousedown', e => { const c = e.target.closest && e.target.closest('td,th'); if (e.shiftKey && c && cellNow() && c.closest('table') === tableNow()) { e.preventDefault(); box = { t: tableNow(), a: cellNow(), b: c }; return sync(); } box = null; from = c; });
  body.addEventListener('mouseover', e => { if (!from || !(e.buttons & 1)) return; const c = e.target.closest('td,th'); if (c && c !== from && c.closest('table') === from.closest('table')) { box = { t: from.closest('table'), a: from, b: c }; getSelection().collapse(from, 0); sync(); } else if (c === from && box) { box = null; sync(); } });
  addEventListener('mouseup', () => { from = null; });
  body.addEventListener('click', e => {
    if (e.target.tagName === 'IMG' && !e.target.dataset.simpan) return pickImage(e.target);
    if (img) { img = null; sync(); }
    if (e.target.closest('a')) e.preventDefault();
    if (e.target === body) { const last = body.lastElementChild; if (!last || e.clientY > last.getBoundingClientRect().bottom) { const r = cur(); if (!r || r.collapsed) { const el = lastText(), sec = body.querySelector('[data-catatan]'); if (!sec || e.clientY < sec.getBoundingClientRect().top || !sec.contains(r && r.startContainer)) { caretIn(el, true); sync(); } } } }
    if (paintbrush.on && cur() && !cur().collapsed) dab();
  });
  body.addEventListener('scroll', drawOver, true);
  /* Seret garis kolom dan sudut gambar */
  over.addEventListener('pointerdown', e => {
    const g = e.target.closest('.grip'), z = e.target.closest('[data-besar]');
    if (!g && !z) return;
    e.preventDefault();
    const x0 = e.clientX, el = g || z;
    if (el.setPointerCapture) el.setPointerCapture(e.pointerId);
    record();
    const t = g && tableNow(), W = t && measure(t), c = g && +g.dataset.kolom, f = z && figNow(), w0 = z && img.getBoundingClientRect().width, full0 = body.getBoundingClientRect().width - 2 * parseFloat(getComputedStyle(body).paddingLeft || 0);
    const move = ev => {
      const dx = ev.clientX - x0;
      if (g) { const w = [...W]; w[c] = Math.max(minCol(t, c), w[c] + dx); setWidths(t, w, w.reduce((a, b) => a + b, 0) <= boxOfTable(t).clientWidth + 2); el.style.transform = `translateX(${w[c] - W[c]}px)`; }
      else if (f && f !== img) { const q = Math.max(20, Math.min(100, Math.round((w0 + dx * (f.dataset.rata === 'center' ? 2 : 1)) / full0 * 20) * 5)); f.style.width = q === 100 ? '' : q + '%'; img.style.width = '100%'; const b = img.getBoundingClientRect(), P = paper.getBoundingClientRect(); el.parentElement.setAttribute('style', rel(b, P)); }
    };
    const up = () => { el.removeEventListener('pointermove', move); el.removeEventListener('pointerup', up); el.removeEventListener('pointercancel', up); if (t) restyle(t); record(); changed(true); };
    el.addEventListener('pointermove', move); el.addEventListener('pointerup', up); el.addEventListener('pointercancel', up);
  });
  /* Pegangan di kiri blok buat memindahkan (desktop) */
  const hand = root.querySelector('.hand'), line = root.querySelector('.drop-line');
  let held = null;
  const blockAt = y => [...body.children].find(b => { const r = b.getBoundingClientRect(); return y >= r.top - 6 && y <= r.bottom + 6; });
  paper.addEventListener('mousemove', e => { if (held || !wide()) return; const b = blockAt(e.clientY); hand.hidden = !b || b.matches('[data-catatan]') || isEmpty(); if (!hand.hidden) { hand._b = b; hand.style.top = b.getBoundingClientRect().top - paper.getBoundingClientRect().top + 'px'; } });
  paper.addEventListener('mouseleave', () => { if (!held) hand.hidden = true; });
  hand.addEventListener('pointerdown', e => { e.preventDefault(); held = hand._b; if (hand.setPointerCapture) hand.setPointerCapture(e.pointerId); held.classList.add('is-held'); });
  const spot = y => { const L = [...body.children].filter(b => !b.matches('[data-catatan]')); return L.find(b => { const r = b.getBoundingClientRect(); return y < r.top + r.height / 2; }) || null; };
  hand.addEventListener('pointermove', e => { if (!held) return; const b = spot(e.clientY), P = paper.getBoundingClientRect(), L = [...body.children].filter(x => !x.matches('[data-catatan]')); line.hidden = false; line.style.top = (b ? b.getBoundingClientRect().top - 6 : L.at(-1).getBoundingClientRect().bottom + 6) - P.top + 'px'; });
  const drop = e => {
    if (!held) return;
    const b = held, to = spot(e.clientY);
    held = null; line.hidden = true; b.classList.remove('is-held'); if (!b.className) b.removeAttribute('class');
    if (e.type === 'pointercancel' || to === b || (to && to === b.nextElementSibling)) return;
    record();
    keep(() => { if (to) to.before(b); else { const sec = body.querySelector('[data-catatan]'); if (sec) sec.before(b); else body.append(b); } });
    notes(); record(); changed(true);
  };
  hand.addEventListener('pointerup', drop); hand.addEventListener('pointercancel', drop);

  root.addEventListener('dragover', e => { if ([...e.dataTransfer.types].includes('Files')) { e.preventDefault(); root.classList.add('is-drop'); } });
  root.addEventListener('dragleave', () => root.classList.remove('is-drop'));
  root.addEventListener('drop', async e => {
    root.classList.remove('is-drop');
    const files = [...e.dataTransfer.files];
    if (!files.length) return;
    e.preventDefault();
    for (const f of files) {
      if (f.type.startsWith('image/')) { const u = await unggah(f); if (u) insert(figure(u, '', '')); }
      else if (/\.html?$/i.test(f.name)) loadHTML(ed, await f.text());
      else toast('Yang bisa diseret ke editor cuma gambar dan file HTML.');
    }
  });
  document.addEventListener('selectionchange', () => { if (page === p && inside()) { sync(); ensureCaret(); } });

  /* Pindah satu bagian penuh (heading dan isinya) dari daftar kerangka */
  function moveSection(h, d) {
    const H = heads().filter(x => x.parentElement === body), lv = +h.tagName[1], part = [h];
    for (let n = h.nextElementSibling; n && !(/^H[1-6]$/.test(n.tagName) && +n.tagName[1] <= lv) && !n.matches('[data-catatan]'); n = n.nextElementSibling) part.push(n);
    const same = H.filter(x => +x.tagName[1] <= lv), i = same.indexOf(h);
    if (d < 0 ? i < 1 : i < 0 || !same[i + 1]) return;
    record();
    if (d < 0) same[i - 1].before(...part);
    else { const q = same[i + 1]; let end = q; for (let n = q.nextElementSibling; n && !(/^H[1-6]$/.test(n.tagName) && +n.tagName[1] <= +q.tagName[1]) && !n.matches('[data-catatan]'); n = n.nextElementSibling) end = n; end.after(...part); }
    notes(); record(); changed(true);
  }
  const ed = { p, body, root, cmd: command, get, set, insert, focus, format, paint, changed, record, act, count, isRaw, mode, caretIn, caretAt, cur, select, type, heads, moveSection, reveal, write, panel, setFull, drawOver, ensureCaret, linesNow, marksAt, reselect, tableNow, step, sync, showFind, tabTo, putInline, figNow, pickImage, get range() { return range; }, get picked() { return picked(); }, state: () => ({ html: get(), raw: isRaw() }), empty: () => !get().replace(/<[^>]+>|\s|&nbsp;/g, '') && !/<(img|table|svg|iframe)/i.test(get()) };
  record();
  return ed;
}
const wordsIn = el => { let s = ''; (function w(n) { for (const c of n.childNodes) { if (c.nodeType === 3) s += c.data; else if (c.nodeType === 1 && !/^(STYLE|SCRIPT)$/.test(c.tagName) && !(c.dataset && c.dataset.cat && c.tagName === 'SUP')) { const b = !isInline(c) || c.tagName === 'BR'; if (b) s += ' '; w(c); if (b) s += ' '; } } })(el); return (s.replace(/\u200b/g, '').match(/[^\s]*[\p{L}\p{N}][^\s]*/gu) || []).length; };
const clip = { id: '', html: '', cat: {} }; // salinan terakhir dari editor ini
const CAMPUR = 'Satuan di kolom ini campur, jadi nggak dihitung. Samakan dulu satuannya.';
/* Lebar kolom sebenarnya di layar, dan lebar terkecil supaya teks tidak menabrak sel sebelah */
function measure(t) { const G = gridOf(t), w = widthsOf(t); return w.map((x, c) => { for (const r of G.g) { const e = r[c]; if (e && G.at.get(e).cs === 1 && e.offsetWidth) return e.offsetWidth; } return x; }); }
function minCol(t, c) { const G = gridOf(t); return Math.min(260, Math.max(48, ...uniq(G.g.map(r => r[c])).filter(e => e && G.at.get(e).cs === 1).map(e => { const s = plain(e), long = isNum(s) ? s : s.split(/\s+/).reduce((a, b) => b.length > a.length ? b : a, ''); return Math.ceil(long.length * 7.6) + 22; }))); }

/* Teks lepas di antara blok dibungkus paragraf */
function wrapLoose(markup) {
  const f = node(markup), out = document.createElement('div');
  if ([...f.childNodes].every(isInline)) return markup;
  let q = null;
  for (const n of [...f.childNodes]) {
    if (n.nodeType === 1 && BLOCKS.includes(n.tagName)) { q = null; out.append(n); }
    else if (n.textContent.trim() || n.nodeType === 1) { if (!q) { q = document.createElement('p'); out.append(q); } q.append(n); }
  }
  return out.innerHTML;
}
const figure = (src, alt, source, ket = '') => `<figure style="margin:16px 0"><img src="${esc(src)}" alt="${esc(alt)}" style="display:block;max-width:100%;height:auto;border-radius:4px">${caption(source, ket)}</figure>`;
const readURL = f => new Promise((ok, no) => { const r = new FileReader(); r.onload = () => ok(r.result); r.onerror = no; r.readAsDataURL(f); });
async function unggah(file) { // alamat gambarnya di situs, atau kosong kalau gagal
  if (!/^image\/(png|jpeg|gif|webp)$/.test(file.type)) { toast('Gambarnya harus JPG, PNG, WebP, atau GIF.'); return ''; }
  if (file.size > 10 * 1048576) { toast('Gambarnya lebih dari 10MB. Kecilkan dulu, ya.'); return ''; }
  toast('Mengunggah gambar…', { lama: 60000 });
  try { const u = await API.uploadImage(file); $('toast').hidden = true; return u; }
  catch (e) { toast(`Gambarnya gagal diunggah (${e.message}).`, { lama: 8000 }); return ''; }
}

