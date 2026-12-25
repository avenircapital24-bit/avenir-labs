/* ================= TABEL =================
   Semua operasi bekerja di atas kisi (grid) supaya sel gabungan tetap benar.
   Gaya ditulis langsung di tiap sel dengan !important, karena CSS artikel di situs
   punya gaya tabel sendiri yang suka menimpa jarak dan garis. */
const TLINE = 'rgba(127,145,136,.38)';
const TPAD = { rapat: '5px 8px', normal: '8px 10px', lega: '12px 14px' };
const range2 = (a, b) => Array.from({ length: Math.max(0, b - a + 1) }, (_, i) => a + i);
const uniq = a => [...new Set(a)];
function rename(el, tag) { // ganti nama tag, isi dan atributnya tetap
  if (el.tagName === tag.toUpperCase()) return el;
  const n = document.createElement(tag);
  for (const a of el.attributes) n.setAttribute(a.name, a.value);
  n.append(...el.childNodes);
  el.replaceWith(n);
  return n;
}
function gridOf(table) {
  const rows = [...table.rows], g = rows.map(() => []), at = new Map();
  rows.forEach((tr, r) => {
    const end = r + [...tr.parentElement.rows].length - [...tr.parentElement.rows].indexOf(tr); // rowspan berhenti di batas thead/tbody
    let c = 0;
    for (const cell of tr.cells) {
      while (g[r][c]) c++;
      const cs = Math.max(1, cell.colSpan || 1), rs = Math.min(Math.max(1, cell.rowSpan || 1), end - r);
      at.set(cell, { r, c, rs, cs });
      for (let y = 0; y < rs; y++) for (let x = 0; x < cs; x++) if (g[r + y]) g[r + y][c + x] = cell;
      c += cs;
    }
  });
  return { rows, g, at, cols: Math.max(0, ...g.map(r => r.length)) };
}
const plain = cell => cell.textContent.replace(/[\u200b\u00a0]/g, ' ').trim();
const KOSONG = /^[-–—]$|^n\.?a\.?$/i;
const isNum = s => KOSONG.test(s) || !!baca(s);
/* Format angka satu tabel: pilihan penulis dulu, lalu petunjuk dari sel-sel lain */
const tabelFormat = t => { if (t.dataset.angka) return t.dataset.angka; const A = all('tbody td:not([data-hitung])', t).map(plain).map(baca).filter(Boolean), en = A.some(a => a.b === 'en'), id = A.some(a => a.b === 'id'); return en === id ? '' : en ? 'en' : 'id'; };
const kolomFormat = (t, texts) => t.dataset.angka ? { f: t.dataset.angka, ragu: '' } : format(texts, tabelFormat(t));
const headRows = t => t.tHead ? t.tHead.rows.length : 0;

/* Kotak sel antara dua sel, diperluas supaya sel gabungan ikut utuh */
function cellBox(table, a, b) {
  const G = gridOf(table), p = G.at.get(a), q = G.at.get(b || a);
  if (!p || !q) return null;
  let r1 = Math.min(p.r, q.r), c1 = Math.min(p.c, q.c), r2 = Math.max(p.r + p.rs, q.r + q.rs) - 1, c2 = Math.max(p.c + p.cs, q.c + q.cs) - 1, more = true;
  while (more) {
    more = false;
    for (const r of range2(r1, r2)) for (const c of range2(c1, c2)) {
      const o = G.at.get(G.g[r] && G.g[r][c]);
      if (!o) continue;
      if (o.r < r1) { r1 = o.r; more = true; } if (o.c < c1) { c1 = o.c; more = true; }
      if (o.r + o.rs - 1 > r2) { r2 = o.r + o.rs - 1; more = true; } if (o.c + o.cs - 1 > c2) { c2 = o.c + o.cs - 1; more = true; }
    }
  }
  return { G, r1, c1, r2, c2, cells: uniq(range2(r1, r2).flatMap(r => range2(c1, c2).map(c => G.g[r][c])).filter(Boolean)) };
}

/* ---- Gaya ---- */
const important = (el, o) => { for (const k in o) if (o[k]) el.style.setProperty(k, o[k], 'important'); else el.style.removeProperty(k); };
function restyle(t) {
  const d = t.dataset, border = d.garis || 'baris', { rows, at } = gridOf(t), head = headRows(t), last = rows.length - 1;
  t.dataset.tabel = '1';
  for (const [cell, p] of at) {
    const isHead = p.r < head, isTotal = d.total && p.r + p.rs - 1 === last && !isHead, bottom = p.r + p.rs - 1 === last;
    const band = d.belang && !isHead && !isTotal && (p.r - head) % 2 === 1 ? 'rgba(127,145,136,.13)' : '';
    const fill = cell.dataset.isi || band;
    // tiap garis digambar satu kali oleh satu sel, supaya tetap utuh waktu kolom pertama dibekukan
    const garis = `1px solid ${TLINE}`, tebal = `2px solid ${TLINE}`, atasTotal = d.total && p.r + p.rs === last && last >= head, G4 = { top: '0', right: '0', bottom: '0', left: '0' };
    if (border === 'baris' && !bottom && !atasTotal) G4.bottom = garis;
    if (border === 'semua') { G4.right = garis; if (!atasTotal) G4.bottom = garis; if (p.r === 0) G4.top = garis; if (p.c === 0) G4.left = garis; }
    if (isHead && p.r + p.rs === head) G4.bottom = tebal;
    if (isTotal) G4.top = tebal;
    cell.style.removeProperty('border');
    for (const k in G4) cell.style.removeProperty('border-' + k);
    important(cell, { padding: TPAD[d.jarak || 'normal'], 'text-transform': 'none', 'font-size': 'inherit', 'background-color': fill || 'transparent' });
    for (const k in G4) important(cell, { ['border-' + k]: G4[k] });
    cell.style.fontWeight = isHead ? '600' : isTotal ? '700' : '';
    cell.style.verticalAlign = cell.dataset.tegak || (isHead ? 'bottom' : 'top');
    if (fill) cell.style.setProperty('--isi', fill); else cell.style.removeProperty('--isi');
    if (p.c === 0) cell.dataset.awal = '1'; else delete cell.dataset.awal; // kolom pertama, dibekukan waktu tabel digeser
    if (!cell.getAttribute('style')) cell.removeAttribute('style');
    if (!cell.innerHTML) cell.innerHTML = '<br>';
  }
  important(t, { 'border-collapse': 'separate', 'border-spacing': '0' });
  t.style.overflowWrap = 'normal';
  if (!t.style.fontSize) t.style.fontSize = '.86em';
  if (!t.querySelector('colgroup')) { t.style.width = '100%'; t.style.tableLayout = ''; t.style.minWidth = ''; }
  important(t, { border: border === 'luar' ? `1px solid ${TLINE}` : '' });
}
/* Angka rata kanan dan tidak patah; label kolom pertama dapat lebar yang wajar */
function alignNumbers(t) {
  const { g, at, cols, rows } = gridOf(t), head = headRows(t);
  for (let c = 0; c < cols; c++) {
    const col = range2(0, rows.length - 1).map(r => g[r][c]).filter(x => x && at.get(x).cs === 1), bodyCells = uniq(col.filter(x => at.get(x).r >= head)), filled = bodyCells.map(plain).filter(Boolean);
    const isN = c > 0 && filled.length > 0 && filled.every(isNum);
    uniq(col).forEach(x => {
      if (isN) { x.style.textAlign = 'right'; x.style.whiteSpace = 'nowrap'; x.style.minWidth = ''; }
      else if (c === 0) { const w = Math.max(0, ...uniq(col).map(y => plain(y).length)); x.style.whiteSpace = w && w <= 28 ? 'nowrap' : ''; x.style.minWidth = w && w <= 28 ? '' : '9em'; }
      else { x.style.whiteSpace = ''; x.style.minWidth = '7em'; }
    });
  }
}
function newTable(rows, head, o = {}) {
  const t = document.createElement('table'), tb = document.createElement('tbody');
  if (head) { const th = document.createElement('thead'); th.append(rowOf(rows[0], 'th')); t.append(th); }
  rows.slice(head ? 1 : 0).forEach(r => tb.append(rowOf(r, 'td')));
  t.append(tb);
  Object.assign(t.dataset, o);
  alignNumbers(t);
  restyle(t);
  return t;
}
function rowOf(cells, tag) { const tr = document.createElement('tr'); cells.forEach(x => { const c = document.createElement(tag); c.innerHTML = x === '' ? '<br>' : esc(x); tr.append(c); }); return tr; }
const SCROLL = 'overflow-x:auto;margin:16px 0';
const wrapTable = t => `<div style="${SCROLL}">${t.outerHTML}</div>`;
const tableHTML = (rows, head, o) => wrapTable(newTable(rows, head, o));
/* Tabel hasil tempel dari Excel, Word, atau web: struktur dan sel gabungan tetap, gayanya disamakan */
function adopt(t) {
  all('colgroup,caption', t).forEach(e => e.remove());
  all('td,th', t).forEach(c => {
    const al = c.style.textAlign || c.getAttribute('align') || '', cs = c.colSpan, rs = c.rowSpan;
    for (const a of [...c.attributes]) c.removeAttribute(a.name);
    if (cs > 1) c.colSpan = cs;
    if (rs > 1) c.rowSpan = rs;
    if (/^(right|center)$/.test(al)) c.style.textAlign = al;
    const ps = all('p,div', c);
    ps.forEach((p, i) => { if (i < ps.length - 1) p.after(document.createElement('br')); p.replaceWith(...p.childNodes); });
  });
  for (const a of [...t.attributes]) t.removeAttribute(a.name);
  all('tr', t).forEach(tr => { for (const a of [...tr.attributes]) tr.removeAttribute(a.name); if (![...tr.cells].some(plain) && !all('[rowspan]', t).length) tr.remove(); });
  if (!t.rows.length) return t;
  const first = [...t.rows[0].cells];
  if (!t.tHead && t.rows.length > 1 && first.every(c => c.rowSpan === 1) && (first.every(c => c.tagName === 'TH') || (first.filter(plain).length > 1 && first.slice(1).every(c => !isNum(plain(c)) || /^(19|20)\d\d[AEF]?$/i.test(plain(c))) && [...t.rows].slice(1).some(r => [...r.cells].some(c => plain(c) && isNum(plain(c))))))) headerRow(t, true);
  alignNumbers(t);
  restyle(t);
  return t;
}

/* ---- Baris dan kolom ---- */
const blankLike = (ref, tag) => {
  const n = document.createElement(tag || (ref ? ref.tagName : 'td'));
  if (ref) { n.setAttribute('style', ref.getAttribute('style') || ''); for (const k of ['tegak']) if (ref.dataset[k]) n.dataset[k] = ref.dataset[k]; }
  n.innerHTML = '<br>';
  return n;
};
const place = (tr, cell, c, G, r) => { // taruh sel di kolom c pada baris r
  for (let x = c; x < G.cols; x++) { const k = G.g[r] && G.g[r][x]; if (k && k.parentElement === tr && G.at.get(k).r === r) return k.before(cell); }
  tr.append(cell);
};
function addRow(t, r, below) {
  const G = gridOf(t), at = below ? r + 1 : r, ref = G.rows[r], tr = document.createElement('tr'), seen = new Set();
  let first = null;
  for (let c = 0; c < G.cols; c++) {
    const up = G.g[at - 1] && G.g[at - 1][c], dn = G.g[at] && G.g[at][c];
    if (up && up === dn) { if (!seen.has(up)) { up.rowSpan = (up.rowSpan || 1) + 1; seen.add(up); } continue; }
    const like = G.g[r][c], n = blankLike(like, below && ref.parentElement.tagName === 'THEAD' ? 'td' : like && like.tagName);
    first = first || n;
    tr.append(n);
  }
  if (below && ref.parentElement.tagName === 'THEAD' && ref === ref.parentElement.lastElementChild) (t.tBodies[0] || t.createTBody()).prepend(tr);
  else if (below) ref.after(tr); else ref.before(tr);
  restyle(t);
  return first;
}
function addCol(t, c, right) {
  const G = gridOf(t), at = right ? c + 1 : c, seen = new Set();
  let first = null;
  G.rows.forEach((tr, r) => {
    const L = G.g[r][at - 1], R = G.g[r][at];
    if (L && L === R) { if (!seen.has(L)) { L.colSpan = (L.colSpan || 1) + 1; seen.add(L); } return; }
    const n = blankLike(null, r < headRows(t) ? 'th' : 'td');
    const like = G.g[r][c];
    if (like && c > 0) { n.style.textAlign = like.style.textAlign; n.style.whiteSpace = like.style.whiteSpace; }
    if (!n.style.whiteSpace) n.style.minWidth = '7em';
    first = first || n;
    place(tr, n, at, G, r);
  });
  const cols = all('col', t);
  if (cols.length) { const w = cols.map(x => parseFloat(x.style.width) || 80); w.splice(at, 0, w[Math.min(c, w.length - 1)]); setWidths(t, w, isFit(t)); }
  restyle(t);
  return first;
}
function delRow(t, r) {
  const G = gridOf(t), tr = G.rows[r];
  uniq(G.g[r]).forEach(cell => {
    if (!cell) return;
    const p = G.at.get(cell);
    if (p.r < r) cell.rowSpan = p.rs - 1;
    else if (p.rs > 1) { cell.rowSpan = p.rs - 1; place(G.rows[r + 1], cell, p.c, G, r + 1); }
  });
  tr.remove();
  if (t.tHead && !t.tHead.rows.length) t.tHead.remove();
}
function delCol(t, c) {
  const G = gridOf(t);
  uniq(G.g.map(r => r[c])).forEach(cell => { if (cell) { if (G.at.get(cell).cs > 1) cell.colSpan = G.at.get(cell).cs - 1; else cell.remove(); } });
  const cols = all('col', t);
  if (cols.length) { const w = cols.map(x => parseFloat(x.style.width) || 80); w.splice(c, 1); setWidths(t, w, isFit(t)); }
}
function mergeCells(t, a, b) {
  const B = cellBox(t, a, b), h = headRows(t);
  if (!B || B.cells.length < 2) return null;
  if (B.r1 < h && B.r2 >= h) return 'judul';
  const [main, ...rest] = B.cells;
  rest.forEach(c => { if (plain(c) || c.querySelector('img')) { if (plain(main)) main.append(document.createElement('br'), ...c.childNodes); else main.replaceChildren(...c.childNodes); } c.remove(); });
  main.colSpan = B.c2 - B.c1 + 1; main.rowSpan = B.r2 - B.r1 + 1;
  if (main.colSpan === 1) main.removeAttribute('colspan');
  if (main.rowSpan === 1) main.removeAttribute('rowspan');
  main.style.whiteSpace = '';
  for (let r = t.rows.length - 1; r >= 0; r--) if (!t.rows[r].cells.length) delRow(t, r); // baris yang habis digabung tidak ditinggal kosong
  if (main.rowSpan === 1) main.removeAttribute('rowspan');
  restyle(t);
  return main;
}
function splitCell(t, cell) {
  const G = gridOf(t), p = G.at.get(cell);
  if (!p || (p.rs === 1 && p.cs === 1)) return false;
  cell.removeAttribute('colspan'); cell.removeAttribute('rowspan');
  for (let y = 0; y < p.rs; y++) {
    let before = cell;
    for (let x = 0; x < p.cs; x++) {
      if (!x && !y) continue;
      const n = blankLike(cell);
      if (!y) { before.after(n); before = n; } else place(G.rows[p.r + y], n, p.c + p.cs, G, p.r + y);
    }
  }
  restyle(t);
  return true;
}
function headerRow(t, on) {
  if (on === !!headRows(t)) return;
  if (on) {
    const tr = t.rows[0];
    if ([...tr.cells].some(c => c.rowSpan > 1)) return false;
    (t.tHead || t.createTHead()).append(tr);
    [...tr.cells].forEach(c => rename(c, 'th'));
  } else {
    const rows = [...t.tHead.rows], tb = t.tBodies[0] || t.createTBody();
    rows.reverse().forEach(tr => { tb.prepend(tr); [...tr.cells].forEach(c => rename(c, 'td')); });
    t.tHead.remove();
  }
  return true;
}

/* ---- Angka: urutkan, jumlah, baris total ---- */
const cellNum = (c, f) => num(plain(c), f);
const columnCells = (t, c, upto) => { const G = gridOf(t); return uniq(range2(headRows(t), upto - 1).map(r => G.g[r] && G.g[r][c])).filter(x => x && G.at.get(x).cs === 1); };
function sortBy(t, c, dir) {
  const G = gridOf(t), h = headRows(t), end = G.rows.length - (t.dataset.total ? 1 : 0), rows = G.rows.slice(h, end);
  if (rows.some(tr => [...tr.cells].some(x => x.rowSpan > 1 || x.colSpan > 1))) return 'gabung';
  const S = rows.map((_, i) => plain(G.g[h + i][c])), isi = S.filter(s => s && !KOSONG.test(s)), F = kolomFormat(t, isi), waktu = isi.length > 0 && isi.every(s => !Number.isNaN(periode(s))), angka = !waktu && isi.length > 0 && isi.every(baca);
  if (angka && uniq(isi.map(s => baca(s).jenis)).length > 1) return 'campur';
  const nilai = s => waktu ? periode(s) : angka ? num(s, F.f) : NaN, key = rows.map((tr, i) => ({ tr, i, s: S[i], n: nilai(S[i]) }));
  key.sort((a, b) => (!a.s) - (!b.s) || (waktu || angka ? (Number.isNaN(a.n) - Number.isNaN(b.n)) || dir * (a.n - b.n) : dir * a.s.localeCompare(b.s, 'id', { numeric: true })) || a.i - b.i);
  const after = G.rows[end], home = rows[0] && rows[0].parentElement;
  key.forEach(k => after && after.parentElement === home ? after.before(k.tr) : home.append(k.tr));
  restyle(t);
  return angka && F.ragu ? { ragu: F.ragu, contoh: contohRagu(isi, F.ragu) } : true;
}
function columnValue(t, c, upto, kind) {
  const T = columnCells(t, c, upto).map(plain).filter(s => s && !KOSONG.test(s)), F = kolomFormat(t, T), H = hitungAngka(T, kind, F.f);
  return { ...H, ragu: H.teks && F.ragu, contoh: contohRagu(T, F.ragu) };
}
function isiSel(cell, text) { // ganti teksnya saja, format hurufnya tetap
  const w = document.createTreeWalker(cell, 4), n = w.nextNode();
  if (text && n && !w.nextNode() && n.data.trim()) n.data = text; else if (text) cell.textContent = text; else cell.innerHTML = '<br>';
}
function catatHasil(cell, kind, H) { cell.dataset.hitung = kind; cell.dataset.hasil = H.teks; isiSel(cell, H.teks); }
function totalRow(t, on) {
  if (!on) { if (t.dataset.total) { const G = gridOf(t); delRow(t, G.rows.length - 1); delete t.dataset.total; restyle(t); } return {}; }
  const n = gridOf(t).rows.length, info = {};
  addRow(t, n - 1, true);
  t.dataset.total = '1';
  const G = gridOf(t), r = G.rows.length - 1;
  G.g[r].forEach((cell, c) => {
    if (!cell || G.at.get(cell).r !== r) return;
    if (c === 0) { cell.textContent = 'Total'; return; }
    const texts = columnCells(t, c, r).map(plain).filter(s => s && !KOSONG.test(s));
    // persen, rasio, dan kolom tahun nggak masuk akal kalau dijumlah
    if (!texts.length || !texts.every(baca) || texts.some(s => /^(%|x|bps)$/.test(baca(s).jenis)) || texts.every(s => /^(19|20)\d\d$/.test(s))) { if (texts.length && texts.every(baca) && texts.some(s => /^(%|x|bps)$/.test(baca(s).jenis))) info.rasio = true; cell.innerHTML = '<br>'; return; }
    const H = columnValue(t, c, r, 'jumlah');
    if (H.campur) info.campur = true;
    if (H.ragu) { info.ragu = H.ragu; info.contoh = H.contoh; }
    catatHasil(cell, 'jumlah', H);
  });
  restyle(t);
  return info;
}
/* Total dan hasil hitung mengikuti angka di atasnya. Sel yang sudah diketik ulang penulis dibiarkan */
function hitungUlang(root, sibuk) {
  let kosong = false;
  all('[data-hitung]', root).forEach(cell => {
    const t = cell.closest('table'), p = t && gridOf(t).at.get(cell);
    if (!p || cell === sibuk) return;
    if (plain(cell) !== (cell.dataset.hasil || '')) { delete cell.dataset.hitung; delete cell.dataset.hasil; return; }
    const H = columnValue(t, p.c, p.r, cell.dataset.hitung);
    if (H.teks === (cell.dataset.hasil || '')) return;
    if (!H.teks) kosong = true;
    catatHasil(cell, cell.dataset.hitung, H);
  });
  return kosong;
}

/* ---- Lebar kolom ---- */
function widthsOf(t) {
  const G = gridOf(t), cols = all('col', t);
  if (cols.length === G.cols && cols.every(c => parseFloat(c.style.width))) return cols.map(c => parseFloat(c.style.width));
  return range2(0, G.cols - 1).map(c => { for (const r of G.g) { const x = r[c]; if (x && G.at.get(x).cs === 1 && x.offsetWidth) return x.offsetWidth; } return Math.round((t.offsetWidth || 600) / G.cols); });
}
function setWidths(t, w, fit) { // fit: muat di lebar tulisan, jadi ditulis dalam persen supaya tetap pas di layar lain
  const old = t.querySelector('colgroup'), g = document.createElement('colgroup'), sum = w.reduce((a, b) => a + b, 0) || 1;
  g.innerHTML = w.map(x => `<col style="width:${fit ? Math.round(x / sum * 1000) / 10 + '%' : Math.round(x) + 'px'}">`).join('');
  if (old) old.replaceWith(g); else t.prepend(g);
  t.style.tableLayout = 'fixed';
  t.style.width = fit ? '100%' : Math.round(sum) + 'px';
  t.style.minWidth = fit ? w.reduce((a, _, c) => a + minCol(t, c), 0) + 'px' : '100%';
  all('td,th', t).forEach(c => { c.style.minWidth = ''; if (c.style.whiteSpace && !isNum(plain(c))) c.style.whiteSpace = ''; });
}
const isFit = t => t.style.width === '100%';
function autoWidth(t) { const g = t.querySelector('colgroup'); if (g) g.remove(); t.style.tableLayout = t.style.minWidth = ''; t.style.width = '100%'; alignNumbers(t); restyle(t); }
const boxOfTable = t => { const w = t.parentElement; return w && w.tagName === 'DIV' && w.children.length === 1 && !w.hasAttribute('contenteditable') ? w : t; };
