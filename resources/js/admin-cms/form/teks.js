/* ================= MESIN TEKS =================
   Format teks tidak memakai document.execCommand (hasilnya beda tiap browser).
   Tiap baris dibaca jadi potongan teks dengan tanda formatnya, diubah, lalu
   ditulis ulang jadi HTML yang bersih: a > span > strong > em > u > s > sup/sub > code. */
const BLOCKS = 'P,H1,H2,H3,H4,H5,H6,BLOCKQUOTE,PRE,UL,OL,DIV,TABLE,FIGURE,HR,NAV,SECTION'.split(',');
const INLINE = /^(A|ABBR|B|BDI|BDO|BIG|CITE|CODE|DEL|DFN|EM|FONT|I|INS|KBD|LABEL|MARK|Q|S|SAMP|SMALL|SPAN|STRIKE|STRONG|SUB|SUP|TIME|TT|U|VAR|BR|IMG|SVG|WBR|PICTURE|CANVAS|VIDEO|AUDIO|BUTTON|INPUT)$/i;
const ATOM = /^(BR|IMG|SVG|WBR|PICTURE|CANVAS|VIDEO|AUDIO|BUTTON|INPUT)$/i;
const hasBlock = e => all('*', e).some(c => BLOCKS.includes(c.tagName));
const isInline = n => n.nodeType === 3 || (n.nodeType === 1 && INLINE.test(n.tagName));
const isAtom = n => n.nodeType === 1 && (ATOM.test(n.tagName) || n.getAttribute('contenteditable') === 'false' || hasBlock(n));
const nodeLen = n => n.nodeType === 3 ? n.length : n.nodeType !== 1 ? 0 : isAtom(n) ? 1 : [...n.childNodes].reduce((a, c) => a + nodeLen(c), 0);
const idx = n => [...n.parentNode.childNodes].indexOf(n);
const TAGM = { B: 'b', STRONG: 'b', I: 'i', EM: 'i', U: 'u', INS: 'u', S: 's', STRIKE: 's', DEL: 's', SUB: 'sub', SUP: 'sup', CODE: 'code' };
const PROP = { color: 'color', bg: 'backgroundColor', font: 'fontFamily', size: 'fontSize' };
const NEST = [['b', 'strong'], ['i', 'em'], ['u', 'u'], ['s', 's'], ['sup', 'sup'], ['sub', 'sub'], ['code', 'code']];

/* "Baris": deretan isi sebaris di dalam satu blok (paragraf, sel, butir daftar) */
function linesOf(root) {
  const out = [];
  (function walk(el) {
    let cur = null;
    const kids = [...el.childNodes], blocky = kids.some(n => n.nodeType === 1 && !isInline(n));
    for (const n of kids) {
      if (n.nodeType === 8) continue;
      if (isInline(n)) {
        if (!cur) { if (n.nodeType === 3 && !n.data.trim() && (blocky || /^(TR|TBODY|THEAD|TABLE|UL|OL)$/.test(el.tagName))) continue; cur = { el, nodes: [] }; out.push(cur); }
        cur.nodes.push(n);
      } else { cur = null; if (n.getAttribute('contenteditable') !== 'false') walk(n); }
    }
    if (!kids.length && /^(P|H[1-6]|LI|TD|TH|PRE|BLOCKQUOTE|FIGCAPTION|DIV)$/.test(el.tagName)) out.push({ el, nodes: [] });
  })(root);
  return out;
}
const lineLen = l => l.nodes.reduce((a, n) => a + nodeLen(n), 0);
const lineText = l => { let s = ''; const w = n => { if (n.nodeType === 3) s += n.data; else if (isAtom(n)) s += n.tagName === 'BR' ? '\n' : '\ufffc'; else n.childNodes.forEach(w); }; l.nodes.forEach(w); return s; };
const holds = (l, c, o) => l.nodes.some(n => n === c || (n.nodeType === 1 && n.contains(c))) || (c === l.el && (!l.nodes.length || (o >= idx(l.nodes[0]) && o <= idx(l.nodes.at(-1)) + 1)));
function offsetIn(l, c, o) {
  let n = 0, done = false;
  if (c === l.el) { l.nodes.forEach(x => { if (idx(x) < o) n += nodeLen(x); }); return n; }
  const w = x => {
    if (done) return;
    if (x === c) { n += x.nodeType === 3 ? o : [...x.childNodes].slice(0, o).reduce((a, k) => a + nodeLen(k), 0); done = true; return; }
    if (x.nodeType === 3 || isAtom(x)) { if (x.contains(c)) done = true; else n += nodeLen(x); } else x.childNodes.forEach(w);
  };
  l.nodes.forEach(w);
  return n;
}
function pointAt(l, off, start) {
  let n = off, res = null, last = null;
  const w = x => {
    if (res) return;
    if (x.nodeType === 3) { if (n < x.length || (n === x.length && !start)) { res = [x, n]; return; } n -= x.length; last = [x, x.length]; }
    else if (isAtom(x)) { if (!n) { res = [x.parentNode, idx(x)]; return; } n--; last = [x.parentNode, idx(x) + 1]; }
    else x.childNodes.forEach(w);
  };
  l.nodes.forEach(w);
  return res || last || [l.el, l.nodes.length ? idx(l.nodes.at(-1)) + 1 : 0];
}
function addMark(m, el) {
  const q = { ...m, x: [...m.x] }, c = el.cloneNode(false), k = TAGM[el.tagName], S = c.style;
  if (el.tagName === 'A') { q.a = c; return q; }
  for (const p in PROP) if (S[PROP[p]]) { q[p] = S[PROP[p]]; S[PROP[p]] = ''; }
  if (/^(bold|[6-9]00)$/.test(S.fontWeight)) { q.b = true; S.fontWeight = ''; }
  if (S.fontStyle === 'italic') { q.i = true; S.fontStyle = ''; }
  const deco = `${S.textDecoration} ${S.textDecorationLine || ''}`;
  if (/underline|line-through/.test(deco)) { if (/underline/.test(deco)) q.u = true; if (/line-through/.test(deco)) q.s = true; S.textDecoration = ''; if (S.textDecorationLine) S.textDecorationLine = ''; }
  if (el.tagName === 'FONT' && el.getAttribute('color')) { q.color = el.getAttribute('color'); c.removeAttribute('color'); }
  if (!c.getAttribute('style')) c.removeAttribute('style');
  if (k && !c.attributes.length) { q[k] = true; return q; }
  if (k && /^[bius]$/.test(k)) { q[k] = true; const s = document.createElement('span'); for (const a of c.attributes) s.setAttribute(a.name, a.value); q.x.push(s); return q; }
  if (/^(SPAN|FONT)$/.test(el.tagName) && !c.attributes.length) return q;
  q.x.push(c);
  return q;
}
function runsOf(l) {
  const out = [];
  const w = (n, m) => {
    if (n.nodeType === 3) { if (n.data) out.push({ t: n.data, m }); }
    else if (n.nodeType === 1) { if (isAtom(n)) out.push({ n, m }); else { const q = addMark(m, n); n.childNodes.forEach(k => w(k, q)); } }
  };
  l.nodes.forEach(n => w(n, { x: [] }));
  return out;
}
const styleKey = m => [m.color, m.bg, m.font, m.size].map(v => v || '').join('|');
function build(runs, lv = 0) {
  const f = document.createDocumentFragment();
  if (lv === 3 + NEST.length) { let t = null; runs.forEach(r => { if (r.n) { f.append(r.n); t = null; } else if (t) t.data += r.t; else f.append(t = document.createTextNode(r.t)); }); return f; }
  const key = lv === 0 ? m => m.a ? m.a.outerHTML : '' : lv === 1 ? m => m.x.map(e => e.outerHTML).join('') : lv === 2 ? m => styleKey(m) === '|||' ? '' : styleKey(m) : m => m[NEST[lv - 3][0]] ? '1' : '';
  for (let i = 0; i < runs.length;) {
    const k = key(runs[i].m);
    let j = i + 1;
    while (j < runs.length && key(runs[j].m) === k) j++;
    const inner = build(runs.slice(i, j), lv + 1), m = runs[i].m;
    if (!k) f.append(inner);
    else if (lv === 1) { const els = m.x.map(e => e.cloneNode(false)); els.reduce((a, b) => (a.append(b), b)); els.at(-1).append(inner); f.append(els[0]); }
    else {
      const e = lv === 0 ? m.a.cloneNode(false) : document.createElement(lv === 2 ? 'span' : NEST[lv - 3][1]);
      if (lv === 2) for (const p in PROP) if (m[p]) e.style[PROP[p]] = m[p];
      e.append(inner);
      f.append(e);
    }
    i = j;
  }
  return f;
}
function setRuns(l, runs) {
  const old = l.nodes, mark = document.createComment('');
  if (old.length) old[0].before(mark); else l.el.prepend(mark);
  old.forEach(n => n.remove()); // dilepas dulu, karena gambar dan ganti baris dipakai ulang di susunan baru
  const f = build(runs.filter(r => r.n || r.t));
  if (!f.childNodes.length) f.append(document.createElement('br'));
  l.nodes = [...f.childNodes];
  mark.replaceWith(f);
}
function cutRuns(runs, at) { // pecah potongan tepat di posisi "at"
  const out = [];
  let n = 0;
  for (const r of runs) { const len = r.n ? 1 : r.t.length; if (!r.n && at > n && at < n + len) out.push({ t: r.t.slice(0, at - n), m: r.m }, { t: r.t.slice(at - n), m: r.m }); else out.push(r); n += len; }
  return out;
}
function mapRuns(l, from, to, fn) {
  let n = 0;
  const runs = cutRuns(cutRuns(runsOf(l), from), to).map(r => { const s = n; n += r.n ? 1 : r.t.length; return s >= from && n <= to && n > s ? { ...r, ...fn(r) } : r; });
  setRuns(l, runs);
}
function replaceIn(l, from, to, text) {
  let n = 0, done = false;
  const out = [];
  cutRuns(cutRuns(runsOf(l), from), to).forEach(r => { const s = n; n += r.n ? 1 : r.t.length; if (s >= from && n <= to && n > s) { if (!done && !r.n) { out.push({ t: text, m: r.m }); done = true; } } else out.push(r); });
  setRuns(l, out);
}
const setMark = (m, kind, v) => { const q = { ...m }; if (v === null || v === false || v === '') delete q[kind]; else q[kind] = v; if (kind === 'sub' && v) delete q.sup; if (kind === 'sup' && v) delete q.sub; return q; };
const CASE = {
  besar: s => s.toLocaleUpperCase('id'), kecil: s => s.toLocaleLowerCase('id'),
  kata: s => s.toLocaleLowerCase('id').replace(/(^|[\s("“‘/-])(\p{L})/gu, (_, a, b) => a + b.toLocaleUpperCase('id')),
  kalimat: s => s.toLocaleLowerCase('id').replace(/(^\s*|[.!?]\s+)(\p{L})/gu, (_, a, b) => a + b.toLocaleUpperCase('id')),
};
