/* ---------- Jendela ---------- */
let target = null; // editor yang sedang dilayani jendela
function open(id) { const d = $(id); d.showModal(); const b = d.querySelector('.dbody'); if (b) b.scrollTop = 0; }
const close = id => $(id).close();
all('dialog').forEach(d => {
  d.addEventListener('click', e => { if (e.target === d || e.target.closest('[data-close]')) d.close(); });
  d.addEventListener('close', () => { if (d.contains($('toast'))) document.body.append($('toast')); });
});

function importFile(ed) {
  const i = document.createElement('input');
  i.type = 'file';
  i.accept = '.html,.htm,text/html';
  i.hidden = true; i.setAttribute('aria-label', 'Pilih file HTML');
  document.body.append(i); // iPhone butuh inputnya ada di halaman
  i.addEventListener('change', async () => { if (i.files[0]) loadHTML(ed, await i.files[0].text()); i.remove(); });
  i.click();
}
function loadHTML(ed, text) {
  const doc = new DOMParser().parseFromString(text, 'text/html');
  const judul = $(ed.p + '-judul'), ringkas = $(ed.p + '-ringkas');
  const isiJudul = () => { // baru dijalankan kalau file ini memang jadi isi tulisannya, bukan cuma disisipkan atau dibatalkan
    const filled = [];
    const t = (doc.querySelector('h1') || doc.querySelector('title') || {}).textContent, m = doc.querySelector('meta[name=description]');
    if (t && t.trim() && !judul.value.trim()) { judul.value = t.trim().replace(/\s+/g, ' ').slice(0, 255); judul.dispatchEvent(new Event('input', { bubbles: true })); filled.push('judul'); }
    const milik = all('meta[property="og:url"],meta[property="og:site_name"]', doc).some(x => /researchavenir\.com|^Avenir Research$/i.test(x.content || ''));
    const kan = slugDariTautan((doc.querySelector('link[rel=canonical]') || { getAttribute() {} }).getAttribute('href'), milik);
    if (m && m.content && !ringkas.value.trim()) { ringkas.value = m.content.trim(); filled.push('ringkasan'); }
    const T = dataTerbit(ed.p), kunci = kan && kan.p === ed.p && !(T && T.id) && !tangan(ed.p, 'seo5') ? kan.slug : '';
    if (kunci) setTerbit(ed.p, { slug: kunci });
    return { ikut: filled.length ? `, ${filled.join(' dan ')} ikut terisi` : '', kunci };
  };
  const sembunyi = jejak(text).sembunyi;
  let isi = [all('style,link[rel=stylesheet],script', doc.head).map(e => e.outerHTML).join('\n'), doc.body.innerHTML.trim()].filter(Boolean).join('\n');
  if (sembunyi || jejak(isi).sembunyi) isi = tanpaSembunyi(text);
  const J = jejak(isi), special = J.ada || !!bacaHTML(isi).querySelector('style,link[rel~=stylesheet]');
  if (ed.empty()) return gantiIsi({ ed, isi, special, isiJudul, J, sembunyi });
  $('m-info').textContent = `Sudah ada ${ed.count().toLocaleString('id-ID')} kata di sini. Tulisan yang sekarang sudah disimpan di Tinjau, Versi.`;
  saveVersion(ed.p, 'Sebelum import');
  importSiap = { ed, isi, special, isiJudul, J, sembunyi };
  open('d-import');
}
let importSiap = null;
const DIBUANG = 'File ini menyembunyikan skrip, jadi bagian itu dibuang. Cek lagi isinya sebelum terbit.';
function gantiIsi({ ed, isi, special, isiJudul, J, sembunyi }) {
  const p = ed.p, luar = () => [p + '-terbit', p + '-judul', p + '-ringkas'].map(i => [i, $(i).value]), sebelum = luar(), { ikut, kunci } = isiJudul(), sesudah = luar();
  const beda = sesudah.filter(([, v], n) => v !== sebelum[n][1]).map(([i]) => i), nilai = L => Object.fromEntries(L);
  let ikutPindah = beda;
  const pindah = (dari, ke) => { // urungkan dan ulangi import: slug, judul, dan ringkasan ikut, kecuali yang sudah diubah lagi sesudahnya
    ikutPindah = ikutPindah.filter(i => $(i).value === dari[i]);
    ikutPindah.forEach(i => { $(i).value = ke[i]; if (i !== p + '-terbit') $(i).dispatchEvent(new Event('input', { bubbles: true })); });
    touch();
  };
  ed.set(isi, { raw: special, diam: true, luar: { balik: () => pindah(nilai(sesudah), nilai(sebelum)), ulang: () => pindah(nilai(sebelum), nilai(sesudah)) } });
  touch();
  const pesan = J.ada ? `File ini membawa ${sebutJejak(J)}, jadi dibuka di Kode HTML. Semuanya ikut terbit, pastikan memang kamu yang masukin.` : special ? 'File ini punya CSS, jadi dibuka di Kode HTML biar nggak ada yang hilang.' : `File HTML masuk ke editor${ikut}.`;
  const tutup = kunci ? ` Alamatnya dikunci ke ${kunci}, karena filenya dari tulisan yang sudah terbit.` : '';
  toast((sembunyi ? DIBUANG + (J.ada ? ' ' + pesan : '') : pesan) + tutup, sembunyi || J.ada || kunci ? { lama: 9000, aksi: kunci ? [['Ini tulisan baru', () => { lepasTerbit(ed.p); toast('Oke, alamatnya ikut judul lagi.'); }]] : undefined } : undefined);
}
$('m-ganti').addEventListener('click', () => { const s = importSiap; close('d-import'); gantiIsi(s); });
$('m-sisip').addEventListener('click', () => {
  const s = importSiap;
  close('d-import');
  s.ed.insert(s.ed.isRaw() ? s.isi : wrapLoose(muat(s.isi).html));
  toast(`${s.sembunyi ? DIBUANG + ' ' : ''}${s.J.ada ? `File ini membawa ${sebutJejak(s.J)} yang ikut terbit. Cek di Kode HTML.` : `File HTML disisipkan.`} Bisa diurungkan.`, s.sembunyi || s.J.ada ? { lama: 9000 } : undefined);
});

/* ---------- Grafik ---------- */
const THEME = ['#1b7f52', '#0b7ea3', '#b26a00', '#c8324f', '#6b57d6', '#5d7a1e', '#a8482f', '#3f6fc6']; // minimal 3:1 di latar putih grafik
function ticks(min, max, n = 5) {
  if (min === max) { min -= Math.abs(min) * .1 || 1; max += Math.abs(max) * .1 || 1; }
  const rough = (max - min) / n, pow = 10 ** Math.floor(Math.log10(rough));
  const stepSize = [1, 2, 2.5, 5, 10].map(k => k * pow).find(s => s >= rough);
  const out = [];
  for (let k = Math.floor(min / stepSize + 1e-9); k <= Math.ceil(max / stepSize - 1e-9); k++) out.push(+(k * stepSize).toPrecision(12));
  return out;
}
const textW = (s, size) => String(s).length * size * .58;
function chartSVG({ type, labels, series, theme = 0 }) {
  const W = 380, S = 12.5, ink = '#43554a', color = i => THEME[(i + theme) % THEME.length];
  const text = (x, y, s, anchorAt = 'start', extra = '') => `<text x="${x.toFixed(1)}" y="${y.toFixed(1)}" text-anchor="${anchorAt}" font-size="${S}" fill="${ink}" ${extra}>${esc(s)}</text>`;
  const wrap = (H, inner) => `<svg xmlns="http://www.w3.org/2000/svg" viewBox="-14 -14 ${W + 28} ${H + 28}" width="${W + 28}" height="${H + 28}" font-family="Inter,Arial,sans-serif"><rect x="-13.5" y="-13.5" width="${W + 27}" height="${H + 27}" rx="6" fill="#ffffff" stroke="#ccd8ca"/>${inner}</svg>`; // latar sendiri, jadi terbaca di mode terang dan gelap
  if (type === 'pie' || type === 'doughnut') {
    let items = labels.map((l, i) => ({ l, v: series[0].values[i] })).filter(d => d.v > 0);
    if (items.length > 8) { items.sort((a, b) => b.v - a.v); items = [...items.slice(0, 7), { l: 'Lainnya', v: items.slice(7).reduce((s, d) => s + d.v, 0) }]; }
    const sum = items.reduce((s, d) => s + d.v, 0);
    if (!sum) return '';
    const H = Math.max(220, items.length * 24 + 24), R = 80, cx = 88, cy = H / 2, r0 = type === 'doughnut' ? 46 : 0;
    let a = -Math.PI / 2, out = '';
    items.forEach((d, i) => {
      const da = Math.min(d.v / sum * Math.PI * 2, Math.PI * 2 - 1e-4), b = a + da, big = da > Math.PI ? 1 : 0;
      const pt = (r, t) => `${(cx + r * Math.cos(t)).toFixed(2)} ${(cy + r * Math.sin(t)).toFixed(2)}`;
      out += `<path d="M${pt(R, a)}A${R} ${R} 0 ${big} 1 ${pt(R, b)}L${r0 ? `${pt(r0, b)}A${r0} ${r0} 0 ${big} 0 ${pt(r0, a)}` : `${cx} ${cy}`}Z" fill="${color(i)}" stroke="#ffffff" stroke-width="1.5"/>`;
      const y = H / 2 - items.length * 12 + i * 24 + 16, pct = (d.v / sum * 100).toLocaleString('id-ID', { maximumFractionDigits: 1 }) + '%';
      const room = Math.floor((W - 210 - textW(pct, S) - 12) / (S * .58)), name = String(d.l);
      out += `<rect x="188" y="${y - 10}" width="12" height="12" rx="3" fill="${color(i)}"/>` + text(208, y, name.length > room ? name.slice(0, room - 1) + '…' : name) + text(W - 4, y, pct, 'end', 'font-weight="600"');
      a = b;
    });
    return wrap(H, out);
  }
  const DES = T => Math.min(6, Math.max(0, ...T.map(t => (String(+t.toPrecision(9)).split('.')[1] || '').length)));
  const flat = series.flatMap(s => s.values).filter(Number.isFinite);
  if (!flat.length) return '';
  let lo = Math.min(...flat), hi = Math.max(...flat);
  if (type === 'bar') { lo = Math.min(0, lo); hi = Math.max(0, hi); }
  const T = ticks(lo, hi), des = DES(T), y0 = T[0], y1 = T.at(-1);
  // Legenda turun baris kalau tidak muat
  let legend = '', lx = 0, ly = 14;
  if (series.length > 1) series.forEach((s, i) => { const w = textW(s.name, S) + 30; if (lx && lx + w > W) { lx = 0; ly += 20; } legend += `<rect x="${lx}" y="${ly - 10}" width="12" height="12" rx="3" fill="${color(i)}"/>` + text(lx + 18, ly, s.name); lx += w; });
  const L = Math.max(...T.map(t => textW(fmt(t, des), S))) + 10, top = series.length > 1 ? ly + 24 : 12, H = top + 232, B = H - 26, R = W - 10;
  const X = i => type === 'bar' ? L + (i + .5) * (R - L) / labels.length : labels.length === 1 ? (L + R) / 2 : L + i * (R - L) / (labels.length - 1);
  const Y = v => B - (v - y0) / (y1 - y0) * (B - top);
  let out = legend + T.map(t => `<path d="M${L} ${Y(t).toFixed(1)}H${R}" stroke="${ink}" stroke-opacity="${t === 0 ? .7 : .25}"/>` + text(L - 6, Y(t) + 4, fmt(t, des), 'end')).join('');
  // Label sumbu X dijarangkan supaya tidak bertumpuk
  const lw = Math.max(...labels.map(l => textW(l, S))) + 12, every = Math.max(1, Math.ceil(lw * labels.length / (R - L)));
  labels.forEach((l, i) => {
    if (i % every) return;
    const half = textW(l, S) / 2, x = X(i);
    out += x + half > W ? text(W, H - 6, l, 'end') : x - half < 0 ? text(0, H - 6, l) : text(x, H - 6, l, 'middle');
  });
  if (type === 'bar') {
    const band = (R - L) / labels.length * .72, w = band / series.length;
    series.forEach((s, k) => s.values.forEach((v, i) => { if (Number.isFinite(v)) { const a = Y(Math.max(0, v)), h = Math.max(1, Math.abs(Y(v) - Y(0))); out += `<rect x="${(X(i) - band / 2 + k * w).toFixed(1)}" y="${a.toFixed(1)}" width="${Math.max(1, w - (w > 6 ? 2 : 0)).toFixed(1)}" height="${h.toFixed(1)}" rx="${w > 8 ? 2 : 0}" fill="${color(k)}"/>`; } }));
  } else {
    series.forEach((s, k) => {
      let d = '', pen = false;
      s.values.forEach((v, i) => { if (Number.isFinite(v)) { d += `${pen ? 'L' : 'M'}${X(i).toFixed(1)} ${Y(v).toFixed(1)}`; pen = true; } });
      const idx = s.values.map((v, i) => Number.isFinite(v) ? i : -1).filter(i => i >= 0);
      if (series.length === 1 && idx.length > 1) out += `<path d="${d}L${X(idx.at(-1)).toFixed(1)} ${B}L${X(idx[0]).toFixed(1)} ${B}Z" fill="${color(k)}" fill-opacity=".16"/>`;
      out += `<path d="${d}" fill="none" stroke="${color(k)}" stroke-width="2.25" stroke-linejoin="round" stroke-linecap="round"/>`;
      if (idx.length <= 12) idx.forEach(i => { out += `<circle cx="${X(i).toFixed(1)}" cy="${Y(s.values[i]).toFixed(1)}" r="3" fill="${color(k)}"/>`; });
    });
  }
  return wrap(H, out);
}
const G = { tab: 'copas', head: [], rows: [], on: new Set(), svg: '' };
const SKIP = /open|high|low|vol|pembukaan|tertinggi|terendah|tinggi|rendah|prb|perubahan|change|%/i, CLOSE = /close|penutupan|harga|price|terakhir|last/i;
const numeric = c => G.rows.some(r => baca(r[c]));
/* Format angka per kolom; kolom yang tidak memberi petunjuk ikut kolom lain */
function seriAngka(c) {
  const T = G.rows.map(r => r[c]).filter(s => s && !KOSONG.test(s)), x = +$('g-x').value, L = G.rows.flatMap(r => r.filter((_, i) => i !== x)).map(baca).filter(Boolean), en = L.some(a => a.b === 'en'), id = L.some(a => a.b === 'id'), pilih = $('g-angka').value;
  const F = pilih ? { f: pilih, ragu: '' } : format(T, en === id ? '' : en ? 'en' : 'id');
  return { ...F, contoh: contohRagu(T, F.ragu), campur: uniq(T.map(baca).filter(Boolean).map(a => a.jenis)).length > 1 };
}
function dateOrder(c) { // 1 kalau lama ke baru, -1 kalau baru ke lama, 0 kalau tidak ketahuan
  const v = G.rows.map(r => r[c]);
  const parse = mdy => v.map(s => { const m = s.match(/^(\d{1,2})[/.-](\d{1,2})[/.-](\d{2,4})$/); if (m) { const [d, mo] = mdy ? [m[2], m[1]] : [m[1], m[2]]; return +mo > 12 ? NaN : Date.UTC(+m[3] < 100 ? 2000 + +m[3] : +m[3], mo - 1, +d); } return /^\d{4}$/.test(s) ? Date.UTC(+s, 0) : /\d{4}/.test(s) ? Date.parse(s) : NaN; });
  let t = parse(false);
  if (t.some(Number.isNaN)) t = parse(true);
  if (t.length < 2 || t.some(Number.isNaN) || t[0] === t.at(-1)) return 0;
  return t[0] < t.at(-1) ? 1 : -1;
}
function readData() {
  const rows = parseTable($('g-data').value);
  const hasHead = rows.length > 1 && rows[0].slice(1).every(c => !baca(c));
  G.head = rows.length ? (hasHead ? rows[0].map((h, i) => h || `Kolom ${i + 1}`) : rows[0].map((_, i) => `Kolom ${i + 1}`)) : [];
  G.rows = hasHead ? rows.slice(1) : rows;
  $('g-filter').hidden = !G.rows.length;
  if (!G.rows.length) return draw();
  const x = Math.max(0, G.head.findIndex(h => /tanggal|date|tahun|year|periode|period|bulan|quarter|kuartal/i.test(h)));
  $('g-x').innerHTML = G.head.map((h, i) => `<option value="${i}"${i === x ? ' selected' : ''}>${esc(h)} (Kolom ${i + 1})</option>`).join('');
  const cols = G.head.map((_, i) => i).filter(i => i !== x && numeric(i));
  const good = cols.filter(i => !SKIP.test(G.head[i]));
  G.on = new Set(good.length ? good : cols.slice(0, 1));
  $('g-balik').checked = dateOrder(x) !== 1;
  chips();
  draw();
}
function chips() {
  const x = +$('g-x').value;
  G.on.delete(x);
  $('g-seri').innerHTML = G.head.map((h, i) => i === x || !numeric(i) ? '' : `<button type="button" class="chip" data-col="${i}" aria-pressed="${G.on.has(i)}">${esc(h)}</button>`).join('');
}
function draw() {
  let labels, series;
  if (G.tab === 'manual') {
    labels = $('g-label').value.split(',').map(s => s.trim()).filter(Boolean);
    const isi = $('g-nilai').value, T = isi.split(isi.includes(';') ? ';' : ',').map(s => s.trim()).filter(Boolean), F = format(T), v = T.map(s => num(s, F.f));
    G.catat = T.length !== labels.length ? `Ada ${T.length} nilai buat ${labels.length} label. Kalau angkanya pakai koma desimal, pisahkan dengan titik koma, contohnya 12,5; 13,1.` : v.some(Number.isNaN) ? 'Ada nilai yang bukan angka.' : F.ragu === '.' ? `${contohRagu(T, '.')} dibaca sebagai ribuan.` : '';
    series = [{ name: val('g-judul') || 'Seri', values: labels.map((_, i) => v[i] ?? NaN) }];
  } else {
    let rows = $('g-balik').checked ? [...G.rows].reverse() : G.rows;
    const n = +$('g-n').value;
    if (n) rows = rows.slice(-n);
    const x = +$('g-x').value || 0;
    labels = rows.map(r => r[x]);
    const F = new Map([...G.on].map(c => [c, seriAngka(c)])), R = [...F.values()].find(f => f.ragu), C = [...F].find(([, f]) => f.campur);
    series = [...G.on].sort((a, b) => a - b).map(c => ({ name: G.head[c], values: rows.map(r => num(r[c], F.get(c).f)) }));
    G.catat = R ? `${R.contoh} dibaca sebagai ${R.ragu === ',' ? 'desimal' : 'ribuan'}. Kalau bukan itu maksudnya, ganti Format angka.` : C ? `Satuan di kolom ${G.head[C[0]]} campur, cek lagi grafiknya.` : '';
    $('g-info').textContent = `Terdeteksi ${G.head.length} kolom, ${G.rows.length} baris.`;
  }
  G.svg = labels.length && series.length ? chartSVG({ type: $('g-tipe').value, labels, series, theme: G.tab === 'manual' ? +$('g-warna').value : 0 }) : '';
  G.src = G.svg && 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(G.svg).replace(/'/g, '%27');
  $('g-shot').innerHTML = G.svg ? `<img alt="Pratinjau grafik" src="${G.src}">` : 'Grafiknya muncul di sini begitu datanya diisi.';
  $('g-catat').textContent = G.catat || '';
  $('g-catat').hidden = !G.catat;
  $('g-stat').textContent = G.svg ? `${labels.length} titik data, ${/pie|dough/.test($('g-tipe').value) ? 1 : series.length} seri` : '';
}
function chartTab(t) {
  G.tab = t;
  all('[data-gtab]').forEach(b => b.setAttribute('aria-pressed', b.dataset.gtab === t));
  all('[data-gpane]').forEach(d => { d.hidden = d.dataset.gpane !== t; });
  draw();
}
function openChart(ed) { target = ed; draw(); open('d-grafik'); }
all('[data-gtab]').forEach(b => b.addEventListener('click', () => chartTab(b.dataset.gtab)));
$('g-data').addEventListener('input', readData);
$('g-file').addEventListener('change', async () => { const f = $('g-file').files[0]; if (f) { $('g-data').value = await f.text(); readData(); } });
$('g-x').addEventListener('change', () => { if (!G.on.size) G.on = new Set(G.head.map((_, i) => i).filter(i => i !== +$('g-x').value && numeric(i)).slice(0, 1)); chips(); draw(); });
['g-tipe', 'g-n', 'g-balik', 'g-warna', 'g-angka'].forEach(i => $(i).addEventListener('change', draw));
['g-label', 'g-nilai', 'g-judul'].forEach(i => $(i).addEventListener('input', draw));
$('g-seri').addEventListener('click', e => { const c = e.target.dataset.col; if (c === undefined) return; if (!G.on.delete(+c)) G.on.add(+c); chips(); draw(); });
$('g-close').addEventListener('click', () => { const x = +$('g-x').value, c = G.head.findIndex((h, i) => i !== x && CLOSE.test(h) && !SKIP.test(h) && numeric(i)); G.on = new Set([c >= 0 ? c : G.head.findIndex((_, i) => i !== x && numeric(i))].filter(i => i >= 0)); chips(); draw(); });
$('g-all').addEventListener('click', () => { G.on = new Set(G.head.map((_, i) => i).filter(i => i !== +$('g-x').value && numeric(i))); chips(); draw(); });
$('g-reset').addEventListener('click', () => { $('g-data').value = $('g-judul').value = $('g-sumber').value = ''; $('g-label').value = $('g-label').defaultValue; $('g-nilai').value = $('g-nilai').defaultValue; resetFile($('g-file')); readData(); });
$('g-ok').addEventListener('click', () => {
  if (!G.svg) return toast('Isi datanya dulu.');
  const judul = val('g-judul');
  close('d-grafik');
  target.insert(`<figure style="margin:16px 0">${judul ? `<p style="margin:0 0 8px"><strong>${esc(judul)}</strong></p>` : ''}<img src="${esc(G.src)}" alt="${esc(judul || 'Grafik riset')}" style="display:block;width:100%;max-width:540px;height:auto">${caption(val('g-sumber'))}</figure>`);
});

/* ---------- Kolom file ---------- */
const PDFJS = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/';
const script = src => new Promise((ok, no) => { const e = document.createElement('script'); e.src = src; e.onload = ok; e.onerror = no; document.head.append(e); });
async function firstPage(file) { // halaman depan PDF buat pratinjau
  if (!window.pdfjsLib) { await script(PDFJS + 'pdf.min.js'); await script(PDFJS + 'pdf.worker.min.js'); }
  const doc = await window.pdfjsLib.getDocument({ data: await file.arrayBuffer() }).promise;
  const pg = await doc.getPage(1), c = document.createElement('canvas');
  const v = pg.getViewport({ scale: 264 / pg.getViewport({ scale: 1 }).width });
  c.width = v.width; c.height = v.height;
  await pg.render({ canvasContext: c.getContext('2d'), viewport: v }).promise;
  return [c, doc.numPages];
}
const size = n => n < 1e5 ? Math.max(1, Math.round(n / 1024)) + ' KB' : (n / 1048576).toLocaleString('id-ID', { maximumFractionDigits: 1 }) + ' MB';
const COVER = {}, COVER_LAMA = {}; // COVER: pratinjau yang dipilih; COVER_LAMA: alamat cover tulisan yang sudah ada
const lukisLama = p => all('.drop input', FORM[p]).forEach(paintFile);
function fileLama(id) { // cover dan PDF yang sudah tersimpan di situs
  const m = /^([akn])-(cover|file)$/.exec(id), T = m && dataTerbit(m[1]);
  return T ? (m[2] === 'cover' ? T.cover : T.pdf) || '' : '';
}
const alamatPenuh = u => { try { const x = new URL(u, SITUS); return x.protocol === 'https:' ? x.href : ''; } catch { return ''; } };
function paintFile(input) {
  const box = input.closest('.drop'), pic = box.querySelector('.drop-pic'), b = box.querySelector('b'), s = box.querySelector('small'), f = input.files[0];
  if (!pic.dataset.blank) pic.dataset.blank = pic.innerHTML;
  pic.innerHTML = pic.dataset.blank;
  const lama = f ? '' : fileLama(input.id);
  box.classList.toggle('has-file', !!(f || lama));
  b.textContent = f ? f.name : lama ? (input.id === 'k-file' ? 'PDF yang sekarang' : 'Cover yang sekarang') : b.dataset.empty;
  s.textContent = f ? `${size(f.size)}. Ketuk buat ganti.` : lama ? 'Tetap dipakai. Ketuk buat ganti.' : s.dataset.empty;
  box.nextElementSibling.hidden = !(f || lama);
  const isCover = /^[akn]-cover$/.test(input.id);
  if (isCover) { if (/^blob:/.test(COVER[input.id[0]] || '')) URL.revokeObjectURL(COVER[input.id[0]]); COVER[input.id[0]] = ''; COVER_LAMA[input.id[0]] = lama && lama !== 'ada' ? alamatPenuh(lama) : ''; }
  if (isCover && COVER_LAMA[input.id[0]]) { const img = new Image(); img.alt = ''; img.src = COVER[input.id[0]] = COVER_LAMA[input.id[0]]; pic.replaceChildren(img); }
  if (f && f.type.startsWith('image/')) {
    const img = new Image(), url = URL.createObjectURL(f);
    img.alt = ''; img.src = url;
    pic.replaceChildren(img);
    if (isCover) COVER[input.id[0]] = url;
  }
  if (f && input.id === 'k-file') {
    s.textContent = `${size(f.size)}. Membaca halaman depan…`;
    firstPage(f).then(([c, n]) => { if (input.files[0] === f) { pic.replaceChildren(c); s.textContent = `${n} halaman, ${size(f.size)}. Ketuk buat ganti.`; } })
      .catch(() => { if (input.files[0] === f) s.textContent = `${size(f.size)}. Ketuk buat ganti.`; });
  }
}
function resetFile(input) { input.value = ''; paintFile(input); }
function checkFile(input) {
  const f = input.files[0], mb = +input.dataset.mb, types = input.accept.split(',');
  const ok = !f || types.some(t => t.endsWith('/*') ? f.type.startsWith(t.slice(0, -1)) : t.startsWith('.') ? f.name.toLowerCase().endsWith(t) : f.type === t);
  if (f && !ok) { input.value = ''; toast('Jenis filenya nggak cocok buat kolom ini.'); }
  else if (f && mb && f.size > mb * 1048576) { input.value = ''; toast(`Filenya lebih dari ${mb}MB. Kecilkan dulu, ya.`); }
  paintFile(input);
}
all('.drop').forEach(d => {
  const input = d.querySelector('input');
  input.addEventListener('change', () => { checkFile(input); touch(); });
  d.addEventListener('dragover', e => { e.preventDefault(); d.classList.add('is-over'); });
  d.addEventListener('dragleave', () => d.classList.remove('is-over'));
  d.addEventListener('drop', e => { e.preventDefault(); d.classList.remove('is-over'); if (e.dataTransfer.files.length) { input.files = e.dataTransfer.files; input.dispatchEvent(new Event('change', { bubbles: true })); } });
  paintFile(input);
});
all('[data-clear]').forEach(b => b.addEventListener('click', () => { const i = $(b.dataset.clear), p = i.id[0], T = !i.files.length && fileLama(i.id) ? dataTerbit(p) : null; if (T) { const k = /cover/.test(i.id) ? 'cover' : 'pdf'; delete T[k]; if (k === 'pdf') T.pdfHapus = true; setTerbit(p, T); } resetFile(i); i.dispatchEvent(new Event('change', { bubbles: true })); }));

/* ---------- Isian yang saling terhubung ---------- */
const slug = s => s.toLowerCase().normalize('NFD').replace(/(\d)[.,](?=\d{3}(?!\d))/g, '$1').replace(/(\d)[.,](?=\d)/g, '$1-').replace(/%/g, ' persen ').replace(/[^a-z0-9\s-]/g, '').trim().replace(/[\s-]+/g, '-');
let slugManual = false;
const STATUS = { // {n} diganti nama tulisannya
  published: ['Simpan & Publish', '{n} langsung tayang begitu disimpan.'],
  pending_approval: ['Kirim Approval', '{n} masuk antrean approval, belum tayang.'],
  draft: ['Simpan Draft', '{n} disimpan dan belum tayang.'],
  rejected: ['Simpan', '{n} ditandai ditolak dan nggak tayang.'],
};
function statusTulisan(p) { // [tulisan di tombol simpan, keterangannya]
  if (MITRA) return statusMitra(p);
  if (p === 'n') return statusNews();
  const T = dataTerbit(p) || {}, v = val(p + '-status');
  if (v === 'published' && T.jadwal) return ['Simpan Perubahan', 'Tetap tayang sesuai jadwal yang sudah diatur di dashboard.'];
  if (v === 'published' && T.id && T.st === 'published') return ['Simpan Perubahan', 'Perubahannya langsung tampil di situs.'];
  return STATUS[v].map(t => t.replace('{n}', NAMA_FORM[p]));
}
function grow() { all('.is-title').forEach(t => { t.style.height = 'auto'; if (t.scrollHeight) t.style.height = t.scrollHeight + 2 + 'px'; }); }
function titleHint(p) {
  const t = val(p + '-judul'), h = $(p + '-judul-h'), hint = [];
  if (p === 'a' && t.includes(':')) hint.push('Judul Avenir biasanya tanpa titik dua.');
  if (p === 'a' && t.length > 90) hint.push('Judulnya agak panjang, coba di bawah 90 karakter.');
  if (p === 'n' && t.length > 140) hint.push('Judulnya panjang. Di bawah 140 karakter lebih enak dibaca di kartu berita.');
  const K = kembar(p);
  setHTML(h, [...hint.map(esc), K ? tautKembar(K) : ''].filter(Boolean).join(' '));
  h.hidden = !hint.length && !K;
  return hint;
}
let upsideAuto = ''; // hasil hitungan terakhir, supaya upside lama nggak tertinggal waktu angkanya dihapus
const hargaDari = id => { const a = baca(val(id)); return a && a.b !== '?,' && !a.jenis ? num(val(id)) : NaN; }; // "8,700" tidak ditebak
function hitungUpside() {
  const now = hargaDari('k-harga'), to = hargaDari('k-target');
  if (!(now > 0) || !(to > 0)) return '';
  const u = (to / now - 1) * 100;
  return (u >= 0 ? '+' : '') + u.toLocaleString('id-ID', { maximumFractionDigits: 1 }) + '%';
}
function upside() {
  const u = hitungUpside(), box = $('k-upside');
  if (u) box.value = upsideAuto = u; else if (box.value && box.value === upsideAuto) { box.value = ''; upsideAuto = ''; }
}
/* Tanda di bawah kolom kalau isinya janggal. Tidak menghalangi simpan */
function janggal(id) {
  const v = val(id);
  if (id === 'n-jam') return jamKurang();
  if (!v) return '';
  if (id === 'n-link') return tautanOke(v) ? '' : 'Isi alamat lengkap, contohnya https://www.idx.co.id/...';
  if (/-(ticker|emiten)$/.test(id)) { const x = v.split(',').map(s => s.trim().toUpperCase()).filter(s => s && !KODE.has(s)); return x.length ? `${x.join(', ')} nggak ada di daftar emiten. Cek lagi kodenya.` : ''; }
  const a = baca(v);
  if (!a) return id === 'k-upside' ? 'Isi angka, contohnya +15%.' : 'Isi angka, contohnya 10.000.';
  if (id !== 'k-upside' && a.b === '?,') return `Pakai titik buat ribuan, ${a.d.replace(',', '.')}.`;
  return '';
}
function tandai() {
  ['a-emiten', 'k-ticker', 'k-harga', 'k-target', 'k-upside', 'n-link', 'n-jam'].forEach(id => {
    const e = $(id), f = e && e.closest('.field'), t = f && janggal(id);
    if (!f) return;
    let h = f.querySelector('[data-janggal]');
    if (!h) { h = document.createElement('p'); h.className = 'help bad'; h.dataset.janggal = ''; h.id = id + '-j'; f.append(h); e.setAttribute('aria-describedby', [e.getAttribute('aria-describedby'), h.id].filter(Boolean).join(' ')); }
    h.textContent = t; h.hidden = !t;
    e.setAttribute('aria-invalid', !!t);
  });
}
/* ---------- Daftar cek ---------- */
const ED = {};
const SOP = 1000; // SOP artikel Avenir: minimal 1.000 kata
function checks(p) {
  const pdf = $('k-pdf').checked, n = ED[p].count(), L = [];
  const aneh = (id, label) => { const t = janggal(id); if (t) add(label, false, false, id, t); };
  const add = (label, ok, need, to, note) => L.push({ label, ok: !!ok, need, to, note });
  add({ a: 'Judul Artikel', k: 'Judul Laporan Riset', n: 'Judul Berita' }[p], val(p + '-judul'), true, p + '-judul', 'Wajib diisi');
  if (p === 'n') cekNews(add);
  else if (p === 'a') {
    if (val('a-judul')) { const h = titleHint('a'); if (h.length) add('Gaya judul', false, false, 'a-judul', h.join(' ')); }
    add('Kategori', val('a-kategori'), true, 'a-kategori', 'Wajib dipilih');
    add('Isi Artikel', !ED.a.empty(), true, 'a-editor', 'Wajib diisi');
    add('Minimal 1.000 kata', n >= SOP, false, 'a-editor', `Baru ${n.toLocaleString('id-ID')} kata`);
    if (!MITRA) aneh('a-emiten', 'Emiten Utama');
    add('Excerpt', val('a-ringkas'), false, 'a-ringkas', 'Kosong');
    add('Cover', $('a-cover').files.length || fileLama('a-cover'), false, 'a-cover', 'Belum ada gambar');
  } else {
    if (pdf) { // riset lama yang sudah tayang tanpa file tetap bisa disimpan, asal ada isinya
      const T = dataTerbit('k') || {}, lama = T.st === 'published' && !T.pdfHapus && !ED.k.empty();
      add('File PDF Laporan', $('k-file').files.length || fileLama('k-file'), !lama, 'k-file', lama ? 'Belum ada file. Pasang PDF-nya, atau ganti ke format HTML' : 'Wajib buat format PDF');
    }
    else add('Isi Katalog Riset', !ED.k.empty(), true, 'k-editor', 'Wajib buat format HTML');
    add('Subtitle', val('k-ringkas'), false, 'k-ringkas', 'Kosong');
    add('Cover', $('k-cover').files.length || fileLama('k-cover'), false, 'k-cover', 'Belum ada gambar');
    const rek = val('k-rekom'), up = num(val('k-upside'));
    aneh('k-ticker', 'Ticker nggak dikenal'); aneh('k-target', 'Target Harga'); aneh('k-upside', 'Upside');
    if (/^(BUY|HOLD|SELL)$/.test(rek)) {
      add('Ticker', val('k-ticker'), false, 'k-ticker', `Rekomendasi ${rek} biasanya butuh ticker`);
      add('Target harga dan upside', val('k-target') && val('k-upside'), false, 'k-target', 'Belum lengkap');
      if ((rek === 'BUY' && up < 0) || (rek === 'SELL' && up > 0)) add('Arah rekomendasi', false, false, 'k-rekom', `${rek} tapi upside ${val('k-upside')}`);
    }
  }
  const k = lines => lines.filter(l => new RegExp(KUARTAL.source).test(lineText(l))).length, wrongQ = ED[p].isRaw() ? 0 : k(linesOf(ED[p].body));
  if (wrongQ) add('Penulisan kuartal', false, false, p + '-editor', 'Ada kuartal ditulis K, harusnya Q. Bisa dibenerin di Tinjau, Cek tulisan');
  if (SAMPLE.test(ED[p].get())) add('Angka contoh', false, false, p + '-editor', 'Masih ada angka bawaan dari Tabel Valuasi atau Target Price');
  const oke = seo(p), t = tangan(p, 'seo2') ? val(p + '-seo2').length : 0, d = tangan(p, 'seo3') ? val(p + '-seo3').length : 0; // yang otomatis sudah dirapikan sendiri
  if (t > 60) add('SEO Title', false, false, p + '-seo2', `${t} karakter, disarankan maksimal 60`);
  if (d > 160) add('Meta Description', false, false, p + '-seo3', `${d} karakter, disarankan maksimal 160`);
  const T = dataTerbit(p), S = val(p + '-seo5');
  if (val(p + '-judul') && !S) add('Slug URL', false, true, p + '-seo5', 'Wajib diisi. Judulnya nggak punya huruf yang bisa dipakai di alamat');
  if (kembar(p)) add('Tulisan kembar', false, false, p + '-judul', 'Judul atau alamatnya sama dengan yang sudah terbit. Buka artikel lamanya dari bawah judul');
  if (T && !T.bebas && S && T.slug !== S) add('Slug URL', false, false, p + '-seo5', 'Beda dari yang sudah terbit. Tautan lama mati kecuali dialihkan');
  if (!oke) add('Custom JSON-LD', false, true, p + '-jsonld', 'Belum valid');
  return L;
}
function goto(id) {
  ED[page].write(false);
  const e = $(id), panel = e.closest('[role=tabpanel]'), fold = e.closest('details');
  if (panel) openPanel(panel.id.split('-p-')[1]); else shut();
  for (let x = fold; x; x = x.parentElement.closest('details')) x.open = true;
  const box = e.type === 'file' ? e.closest('.drop') : e.dataset.pick ? e.nextElementSibling : e;
  box.scrollIntoView({ block: e.matches('.editor') ? 'start' : 'center', behavior: matchMedia('(prefers-reduced-motion:reduce)').matches ? 'auto' : 'smooth' });
  if (e.dataset.pick) box.querySelector('button').focus({ preventScroll: true });
  else if (e.matches('.editor')) ED[page].focus();
  else e.focus({ preventScroll: true });
}

/* ---------- Panel samping, jadi lembar bawah di HP ---------- */
let opener = null;
function openPanel(name) {
  const f = FORM[page], insp = f.querySelector('.insp');
  split(false);
  ED[page].write(false);
  all('.insp [role=tab]', f).forEach(t => { const on = t.dataset.panel === name; t.setAttribute('aria-selected', on); t.tabIndex = on ? 0 : -1; });
  all('.insp [role=tabpanel]', f).forEach(d => { d.hidden = d.id !== `${page}-p-${name}`; });
  if (wide() || insp.classList.contains('is-open')) return;
  opener = document.activeElement;
  insp.classList.add('is-open');
  document.querySelector('.scrim').hidden = false;
  document.body.style.overflow = 'hidden';
  f.querySelector('.canvas').inert = f.querySelector('.dock').inert = document.querySelector('.head').inert = true;
  $(`${page}-t-${name}`).focus({ preventScroll: true });
}
function shut() {
  document.querySelector('.scrim').hidden = true;
  document.querySelector('.head').inert = false;
  let was = false;
  for (const p in FORM) { const i = FORM[p].querySelector('.insp'); was = was || i.classList.contains('is-open'); i.classList.remove('is-open'); FORM[p].querySelector('.canvas').inert = FORM[p].querySelector('.dock').inert = false; }
  if (!was) return;
  document.body.style.overflow = '';
  if (opener && opener.isConnected) opener.focus({ preventScroll: true });
}
all('.tabs').forEach(t => { // geser ke bawah buat menutup, panah buat pindah tab
  let y = null;
  t.addEventListener('touchstart', e => { y = e.touches[0].clientY; }, { passive: true });
  t.addEventListener('touchend', e => { if (y !== null && e.changedTouches[0].clientY - y > 48) shut(); y = null; });
  t.addEventListener('keydown', e => {
    const d = { ArrowRight: 1, ArrowLeft: -1 }[e.key], list = all('[role=tab]', t), i = list.indexOf(e.target);
    if (!d || i < 0) return;
    e.preventDefault();
    const next = list[(i + d + list.length) % list.length];
    openPanel(next.dataset.panel);
    next.focus();
  });
});
let isSplit = false;
function split(on) {
  isSplit = on;
  for (const p in FORM) FORM[p].classList.toggle('is-split', on);
  document.querySelector('[data-split]').setAttribute('aria-pressed', on);
  if (on) paintLive();
}

/* ---------- Pilihan berbentuk tombol ---------- */
const TONE = { BUY: 'up', HOLD: 'mid', SELL: 'down', positive: 'up', neutral: 'mid', negative: 'down' };
all('select[data-pick]').forEach(s => {
  const box = document.createElement('div');
  box.className = 'pick ' + s.dataset.pick;
  box.setAttribute('role', 'radiogroup');
  box.setAttribute('aria-labelledby', s.id + '-l');
  box.innerHTML = [...s.options].filter(o => o.value || !/-kategori$/.test(s.id)).map(o => {
    const tone = TONE[o.value] || '', st = /^[ak]-status$/.test(s.id) ? STATUS[o.value].map(t => t.replace('{n}', NAMA_FORM[s.id[0]])) : s.id === 'n-status' && STATUS_NEWS[o.value];
    return `<button type="button" role="radio" data-v="${esc(o.value)}" class="${s.id === 'k-rekom' ? 'fill ' + tone : ''}">${/-sentimen$/.test(s.id) && tone ? `<i class="dot ${tone}"></i>` : ''}${st ? `<b>${esc(o.text)}</b><small>${esc(st[1])}</small>` : esc(o.text)}</button>`;
  }).join('');
  s.after(box);
  const set = b => { s.value = /-kategori$/.test(s.id) && s.value === b.dataset.v ? '' : b.dataset.v; syncPick(s); fire(s, 'change'); };
  box.addEventListener('click', e => { const b = e.target.closest('button'); if (b) set(b); });
  box.addEventListener('keydown', e => {
    const d = { ArrowRight: 1, ArrowDown: 1, ArrowLeft: -1, ArrowUp: -1 }[e.key], list = [...box.children], i = list.indexOf(e.target);
    if (!d || i < 0) return;
    e.preventDefault();
    const next = list[(i + d + list.length) % list.length];
    if (s.value !== next.dataset.v) set(next);
    next.focus();
  });
  syncPick(s);
});
function syncPick(s) {
  const list = [...s.nextElementSibling.children], on = list.find(b => b.dataset.v === s.value);
  list.forEach(b => { b.setAttribute('aria-checked', b === on); b.tabIndex = b === (on || list[0]) ? 0 : -1; });
}

/* ---------- Pencari ticker ---------- */
all('[data-ticker]').forEach(input => {
  const list = $(input.id + '-list');
  let found = [], at = 0, autoSector = '';
  const start = () => input.value.lastIndexOf(',') + 1;
  const hide = () => { list.hidden = true; input.setAttribute('aria-expanded', false); input.removeAttribute('aria-activedescendant'); };
  const mark = () => { [...list.children].forEach((b, i) => { b.setAttribute('aria-selected', i === at); if (i === at) { input.setAttribute('aria-activedescendant', b.id); b.scrollIntoView({ block: 'nearest' }); } }); };
  function search() {
    const q = input.value.slice(start()).trim().toLowerCase();
    if (!q) return hide();
    found = TICKERS.map(t => { const c = t.code.toLowerCase(), n = t.name.toLowerCase(); return [t, c === q ? 0 : c.startsWith(q) ? (n ? 1 : 2) : n.split(' ').some(w => w.startsWith(q)) ? 3 : q.length > 2 && n.includes(q) ? 4 : 9]; })
      .filter(x => x[1] < 9).sort((a, b) => a[1] - b[1]).slice(0, 8).map(x => x[0]);
    if (!found.length) return hide();
    at = 0;
    list.innerHTML = found.map((t, i) => `<button type="button" role="option" tabindex="-1" id="${list.id}-${i}" data-i="${i}"><b>${t.code}</b><span>${esc(t.name || t.sector)}${t.name ? `<small>${esc(t.sector)}</small>` : ''}</span></button>`).join('');
    list.hidden = false;
    input.setAttribute('aria-expanded', true);
    mark();
  }
  function choose(t) {
    const i = start();
    input.value = input.value.slice(0, i) + (i ? ' ' : '') + t.code;
    if (input.id === 'k-ticker' && (!val('k-sektor') || val('k-sektor') === autoSector)) $('k-sektor').value = autoSector = t.sector;
    hide();
    touch();
  }
  input.addEventListener('input', search);
  input.addEventListener('blur', hide);
  input.addEventListener('keydown', e => {
    if (list.hidden) { if (e.key === 'ArrowDown') { e.preventDefault(); search(); } return; }
    if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); at = (at + (e.key === 'ArrowDown' ? 1 : -1) + found.length) % found.length; mark(); }
    if (e.key === 'Enter') { e.preventDefault(); choose(found[at]); }
    if (e.key === 'Tab') hide();
    if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); hide(); }
  });
  list.addEventListener('mousedown', e => e.preventDefault());
  list.addEventListener('click', e => { const b = e.target.closest('button'); if (b) choose(found[b.dataset.i]); });
});
all('[data-fill]').forEach(b => b.addEventListener('click', () => { $(b.dataset.fill).value = b.textContent; touch(); }));

/* ---------- Menu cepat: ketik / atau tombol Sisipkan ---------- */
const MENU = [
  ['Riset', 'grafik', 'Buat Grafik Riset', 'Garis, batang, lingkaran, donut', 'chart', 'chart csv excel'],
  ['Riset', 'tabel', 'Buat Tabel', 'Atau copas dari Excel', 'table', 'table excel'],
  ['Riset', 'valuasi', 'Tabel Valuasi', 'Pendapatan, laba, EPS, P/E, ROE', 'table', 'pe eps roe'],
  ['Riset', 'target', 'Target Price & Tesis', 'Rekomendasi dan alasannya', 'target', 'buy sell rekomendasi'],
  ['Riset', 'risiko', 'Box Catatan Risiko', 'Risiko utama investasi', 'warn', 'risk'],
  ['Riset', 'kerangka', 'Kerangka Riset', 'Enam subjudul siap diisi', 'frame', 'outline template'],
  ['Teks', 'h2', 'Heading 2', 'Judul bagian', 'h2', 'judul subjudul'],
  ['Teks', 'h3', 'Heading 3', 'Judul di dalam bagian', 'h3', 'judul subjudul'],
  ['Teks', 'insertUnorderedList', 'Daftar poin', 'Poin tanpa urutan', 'ul', 'list bullet'],
  ['Teks', 'insertOrderedList', 'Daftar angka', 'Langkah atau urutan', 'ol', 'list nomor'],
  ['Teks', 'blockquote', 'Kutipan', 'Kutip narasumber', 'quote', 'quote'],
  ['Teks', 'kotak', 'Kotak sorotan', 'Poin penting yang ditonjolkan', 'box', 'callout highlight'],
  ['Teks', 'catatan', 'Catatan kaki', 'Nomornya urut sendiri', 'foot', 'footnote referensi sumber'],
  ['Teks', 'daftarisi', 'Daftar isi', 'Dari heading, ikut berubah sendiri', 'list', 'toc'],
  ['Teks', 'garis', 'Garis Pembatas', 'Pisahkan dua bagian', 'line', 'hr divider'],
  ['File', 'gambar', 'Sisipkan Gambar/Grafik', 'JPG, PNG, WebP, atau GIF', 'img', 'image foto'],
  ['File', 'import', 'Import File HTML', 'Judul dan ringkasan ikut terisi', 'import', 'upload'],
];
const M = { open: false, items: [], at: 0, ed: null, slash: null };
const menu = $('menu');
function hideMenu() { M.open = false; menu.hidden = true; }
function markMenu() { all('button', menu).forEach((b, i) => { b.setAttribute('aria-selected', i === M.at); if (i === M.at) b.scrollIntoView({ block: 'nearest' }); }); }
function showMenu(ed, q, rect, slashAt) {
  M.items = MENU.filter(m => m.slice(1).join(' ').toLowerCase().includes(q));
  if (ed.isRaw()) M.items = M.items.filter(m => /^(grafik|valuasi|target|risiko|garis|gambar|import|kerangka)$/.test(m[1]));
  if (!M.items.length) return hideMenu();
  Object.assign(M, { open: true, at: 0, ed, slash: slashAt });
  let group = '';
  menu.innerHTML = M.items.map((m, i) => { const h = !q && m[0] !== group ? `<p>${group = m[0]}</p>` : ''; return `${h}<button type="button" role="option" tabindex="-1" data-i="${i}" data-k="${m[1]}">${icon(m[4])}<span><b>${esc(m[2])}</b><small>${esc(m[3])}</small></span></button>`; }).join('');
  menu.hidden = false;
  const h = menu.offsetHeight, w = menu.offsetWidth, below = rect.bottom + 6;
  menu.style.left = Math.max(12, Math.min(rect.left, innerWidth - w - 12)) + 'px';
  menu.style.top = (below + h > innerHeight - 8 ? Math.max(8, rect.top - 6 - h) : below) + 'px';
  menu.scrollTop = 0;
  markMenu();
}
const caretRect = r => { const b = r.getBoundingClientRect && r.getBoundingClientRect(); if (b && (b.width || b.height || b.top)) return b; const n = r.startContainer; return (n.nodeType === 1 ? n : n.parentElement).getBoundingClientRect(); };
function slash(ed) { // buka menu waktu "/" diketik di awal kata
  const s = getSelection(), n = s.anchorNode;
  const m = s.isCollapsed && n && n.nodeType === 3 && n.data.slice(0, s.anchorOffset).match(/(?:^|\s)\/([^\s/]{0,16})$/);
  if (!m) { if (M.slash) hideMenu(); return; }
  const from = s.anchorOffset - m[1].length - 1;
  showMenu(ed, m[1].toLowerCase(), caretRect(s.getRangeAt(0)), { n, from, len: m[1].length + 1 });
}
function pickMenu(i) {
  const m = M.items[i], { ed, slash: at } = M;
  hideMenu();
  if (at && at.n.isConnected) { // hapus "/kata" yang tadi diketik
    at.n.deleteData(at.from, at.len);
    const box = at.n.parentElement, r = document.createRange();
    if (!box.textContent && box !== ed.body) { box.innerHTML = '<br>'; r.setStart(box, 0); } else r.setStart(at.n, at.from);
    r.collapse(true);
    const s = getSelection(); s.removeAllRanges(); s.addRange(r);
  }
  ed.cmd(m[1]);
}
menu.addEventListener('mousedown', e => e.preventDefault());
menu.addEventListener('click', e => { const b = e.target.closest('button'); if (b) pickMenu(+b.dataset.i); });
document.addEventListener('pointerdown', e => { if (M.open && !e.target.closest('#menu,[data-menu]')) hideMenu(); });
document.addEventListener('keydown', e => {
  if (!M.open) { if (e.key === 'Escape' && !document.querySelector('dialog[open]')) { if (!pop.hidden) closePop(); else if (side.kind) side.close(); else shut(); } return; }
  if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { M.at = (M.at + (e.key === 'ArrowDown' ? 1 : -1) + M.items.length) % M.items.length; markMenu(); }
  else if (e.key === 'Enter' || e.key === 'Tab') pickMenu(M.at);
  else if (e.key === 'Escape') hideMenu();
  else return;
  e.preventDefault();
  e.stopPropagation();
}, true);

/* ---------- Tombol format yang muncul di atas teks terpilih ---------- */
const bubble = $('bubble');
let bubbleTimer;
document.addEventListener('selectionchange', () => { clearTimeout(bubbleTimer); bubbleTimer = setTimeout(placeBubble, 120); });
function placeBubble() {
  const s = getSelection(), ed = ED[page];
  const on = wide() && ed && !ed.isRaw() && s.rangeCount && !s.isCollapsed && ed.body.contains(s.anchorNode) && s.toString().trim() && !document.querySelector('dialog[open]');
  bubble.hidden = !on;
  if (!on) return;
  const b = caretRect(s.getRangeAt(0)), w = bubble.offsetWidth, h = bubble.offsetHeight;
  bubble.style.left = Math.max(8, Math.min(b.left + b.width / 2 - w / 2, innerWidth - w - 8)) + 'px';
  bubble.style.top = Math.max(8, Math.min(b.top < h + 180 ? b.bottom + 14 : b.top - h - 8, innerHeight - h - 8)) + 'px';
}
bubble.addEventListener('mousedown', e => e.preventDefault());
bubble.addEventListener('click', e => { const b = e.target.closest('button'); if (b) ED[page].cmd(b.dataset.bub); });

let pending = null;
const checkList = L => L.map(c => `<li class="${c.ok ? 'is-ok' : c.need ? 'is-need' : ''}"><button type="button" data-goto="${c.to}">${icon(c.ok ? 'check' : c.need ? 'need' : 'dot')}<span>${esc(c.label)}${c.ok ? '' : `<small>${esc(c.note)}</small>`}</span></button></li>`).join('');
function openCheck(kind) {
  if (beda[page]) return tanyaSitus(page); // versi situs dan ubahan di sini belum dipilih
  pending = kind;
  hideMenu();
  const L = checks(page), draft = kind === 'draft', need = L.filter(c => c.need && !c.ok && (!draft || c.label === 'Custom JSON-LD')).length;
  $('c-list').innerHTML = checkList(L);
  $('c-ok').textContent = draft ? 'Simpan Draft' : statusTulisan(page)[0];
  $('c-ok').disabled = need > 0;
  $('c-draft').hidden = draft || val(page + '-status') === 'draft';
  $('c-info').textContent = draft && !need && (dataTerbit(page) || {}).st === 'published' ? 'Tulisan ini sedang tayang. Kalau disimpan sebagai draft, dia turun dari situs.' : draft && !need ? (val(page + '-judul') ? 'Draft boleh disimpan walau belum lengkap.' : 'Draft boleh disimpan walau belum lengkap. Judulnya jadi "Tanpa judul" dulu.') : need ? `${need} hal wajib belum lengkap. Ketuk buat langsung ke kolomnya.` : statusTulisan(page)[1];
  if (MITRA) cekMitra(page, draft);
  const J = jejak(ED[page].get());
  $('c-skrip').hidden = !J.ada && !J.sembunyi;
  $('c-skrip').textContent = [J.sembunyi && !MITRA && 'Ada skrip yang disembunyikan di HTML ini. Bagian itu dibuang waktu disimpan.', MITRA && (J.ada || J.sembunyi) ? 'Skrip dan konten sematan di isinya dibuang waktu disimpan.' : J.ada && !J.sembunyi && `Isinya membawa ${sebutJejak(J)}, dan semuanya jalan di layar pembaca. Pastikan memang kamu yang masukin.`].filter(Boolean).join(' ');
  open('d-cek');
}
const terbit = p => { const h = ED[p].get(), s = jejak(h).sembunyi ? tanpaSembunyi(h) : h; return ED[p].isRaw() ? s : isiAlt(s); }; // yang dikirim dan disalin
document.addEventListener('click', e => { const b = e.target.closest('[data-goto]'); if (b) { if ($('d-cek').open) close('d-cek'); goto(b.dataset.goto); } });
$('c-salin').addEventListener('click', () => copy(terbit(page), 'HTML isi tersalin.'));
function payload() {
  const out = {};
  all('[name]', FORM[page]).forEach(e => { if (e.type === 'radio') { if (e.checked) out[e.name] = e.value; } else if (e.type === 'checkbox') out[e.name] = e.checked; else if (e.type === 'file') out[e.name] = e.files[0] || null; else out[e.name] = e.value.trim() || null; });
  out.content = terbit(page);
  ['primary_ticker', 'ticker'].forEach(k => { if (out[k]) out[k] = out[k].toUpperCase(); });
  out[page === 'k' ? 'is_premium' : 'is_paid'] = !gratis(page); // selalu premium, kecuali tulisan lama yang memang gratis; termasuk draft, import, dan draft lama. Nama kolomnya beda di database
  if (!out.title && pending === 'draft') out.title = 'Tanpa judul'; // kolom title di database wajib isi
  if (!out.slug) out.slug = slug(out.title || '') + (out.title === 'Tanpa judul' ? '-' + Date.now().toString(36) : '') || (pending === 'draft' ? 'draft-' + Date.now().toString(36) : null); // slug artikel juga wajib
  if (page === 'n') out.published_at = waktuNews();
  if (pending === 'draft') out.status = 'draft'; // tombol Simpan Draft selalu menang
  if (page === 'k' && out.format_type !== 'pdf') { if ((dataTerbit('k') || {}).pdfHapus) out.pdf = null; else delete out.pdf; } // PDF lama cuma dihapus kalau memang ditekan hapus
  kirimSeo(page, out);
  return out;
}
let mengirim = false;
async function save(kind) {
  if (mengirim) return;
  mengirim = true;
  pending = kind;
  const p = page, B = [$('c-ok'), $('c-draft')], teks = B.map(b => b.textContent);
  B.forEach(b => { b.disabled = true; });
  $(kind === 'draft' && !$('c-draft').hidden ? 'c-draft' : 'c-ok').textContent = 'Mengirim…';
  try {
    if (idTerbit(p) && !await cekSebelumKirim(p)) return; // situs bisa berubah selama form ini terbuka
    const r = await API.save(p, payload());
    close('d-cek');
    simpanUtuh(p, 'Sudah terkirim');
    isiBaris(p, r.baris); // tulisannya tetap terbuka, sekarang dengan versi yang tersimpan di situs
    alamatTulisan(p);
    toast(r.pesan + (r.catatan ? ' ' + r.catatan : ''), { lama: 12000, aksi: [...(r.lihat ? [['Lihat di situs', () => window.open(r.lihat, '_blank', 'noopener')]] : []), ['Tulis baru', () => { kosongkanAman(p, 'Sebelum tulisan baru', 'Form siap buat tulisan baru.'); }]] });
  } catch (err) {
    if (err instanceof Berubah) { toast('Tulisan ini baru saja diubah orang lain. Tekan simpan sekali lagi buat mencocokkannya.', { lama: 9000 }); return; }
    toast(`Gagal menyimpan, isianmu masih utuh. Coba lagi${err && err.message ? ` (${err.message})` : ''}.`, { lama: 8000 });
  } finally {
    mengirim = false;
    B.forEach((b, i) => { b.disabled = false; b.textContent = teks[i]; });
  }
}
$('c-ok').addEventListener('click', () => save(pending));
$('c-draft').addEventListener('click', () => save('draft'));

/* ---------- Pratinjau ---------- */
// Shadow DOM, supaya CSS dari file import tidak bocor ke form
const bigHost = $('p-host').attachShadow({ mode: 'open' }), liveHost = {};
for (const p in FORM) liveHost[p] = FORM[p].querySelector('[data-live]').attachShadow({ mode: 'open' });
let liveTimer;
function paintLive() { clearTimeout(liveTimer); liveTimer = setTimeout(() => { if (isSplit) paint(liveHost[page]); }, 180); }
function paint(host, other) {
  const p = page, chip = (t, c = '') => t ? `<span class="${c}">${esc(t)}</span>` : '';
  const c = untukLihat(other || ED[p].get()), css = c.css;
  const pdf = p === 'k' && $('k-pdf').checked && $('k-file').files[0];
  const akses = MITRA ? '' : chip(gratis(p) ? 'Gratis' : 'Premium', 'g');
  const tags = p === 'a' ? chip(val('a-kategori')) + chip(val('a-badge'), 'b') + chip(val('a-emiten').toUpperCase(), 'b') + ($('a-sentimen').value ? chip('Sentimen ' + $('a-sentimen').selectedOptions[0].text.toLowerCase(), 'b') : '') + akses
    : p === 'n' ? chip($('n-utama').checked && 'Berita utama', 's') + chip(val('n-kategori')) + ($('n-sentimen').value ? chip('Sentimen ' + $('n-sentimen').selectedOptions[0].text.toLowerCase(), 'b') : '') + akses
    : chip(val('k-ticker').toUpperCase()) + chip(val('k-sektor'), 'b') + chip(val('k-rekom'), 's') + chip(val('k-tipe'), 'b') + akses;
  const asal = p === 'n' && (val('n-sumber') || val('n-link')) ? `<p class="asal">Sumber: ${esc(val('n-sumber') || val('n-link'))}</p>` : '';
  const facts = p === 'k' ? [['Target Harga', val('k-target')], ['Upside', val('k-upside')]].filter(f => f[1]).map(f => `<div><small>${f[0]}</small><b>${esc(f[1])}</b></div>`).join('') : '';
  host.innerHTML = `<style>:host{display:block;contain:layout paint;--mint:var(--focus);color:var(--ink);font:15px/1.7 var(--tulis);overflow-wrap:break-word}*{box-sizing:border-box}.sematan{margin:16px 0;padding:20px;border:1px dashed var(--edge);border-radius:var(--r);color:var(--mute);font-size:13px;text-align:center}.tags{display:flex;flex-wrap:wrap;gap:6px;margin-bottom:12px}.tags span{padding:3px 10px;border-radius:var(--r);background:var(--acc-bg);color:var(--acc);font-size:12px;line-height:1.5}.tags .b{background:var(--raise);color:var(--soft)}.tags .s{background:var(--main);color:var(--main-ink)}.tags .g{background:var(--acc-bg);color:var(--acc)}h1.t{margin:0 0 12px;font-size:22px;line-height:1.25;letter-spacing:-.02em;text-wrap:balance}.lead{margin:0 0 20px;color:var(--soft)}.cover{display:block;width:100%;border-radius:4px;margin-bottom:20px}.facts{display:flex;gap:28px;margin-bottom:20px}.facts small{display:block;color:var(--mute);font-size:13px}.facts b{font-size:20px}.asal{margin:0 0 16px;color:var(--mute);font-size:13px}.pdf{padding:14px 16px;border:1px solid var(--line);border-radius:4px;margin-bottom:20px}.isi{border-top:1px solid var(--line);padding-top:16px}${ISI_CSS}</style>${css}<div class="tags">${tags}</div><h1 class="t">${esc(val(p + '-judul') || 'Judul belum diisi')}</h1>${val(p + '-ringkas') ? `<p class="lead">${esc(val(p + '-ringkas'))}</p>` : ''}${COVER[p] ? `<img class="cover" alt="" src="${COVER[p]}">` : ''}${asal}${facts ? `<div class="facts">${facts}</div>` : ''}${pdf ? `<div class="pdf">File PDF: ${esc(pdf.name)}</div>` : ''}<div class="isi">${c.html || '<p style="opacity:.7">Isinya masih kosong.</p>'}</div>`;
}
function preview() { ED[page].panel(false); paint(bigHost); open('d-pratinjau'); $('p-stage').scrollTop = 0; }
all('[data-size]').forEach(b => b.addEventListener('click', () => { all('[data-size]').forEach(x => x.setAttribute('aria-pressed', x === b)); $('p-stage').classList.toggle('is-phone', b.dataset.size === 'phone'); }));

/* ---------- Draft otomatis di perangkat ini ---------- */
const KEY = 'avenir-form-v1' + SIMPANAN;
const fields = p => all('input[id],textarea[id],select[id]', FORM[p]).filter(e => e.type !== 'file' && !e.disabled && !/-(raw|blok)$/.test(e.id));
/* Bentuknya { page, slugManual, at, f: {id: nilai}, e: {a, k}, t: {a, k} }. Tiap form disimpan sendiri dan t mencatat
   waktunya, jadi tab yang membuka Katalog tidak menimpa tulisan Artikel di tab lain. */
const kotor = { a: false, k: false, n: false }, terbaca = { a: 0, k: 0, n: 0 }, disentuh = { a: false, k: false, n: false }, adaKotor = () => Object.values(kotor).some(Boolean);
let bentrok = null;
const bacaDraft = () => { try { const s = JSON.parse(localStorage.getItem(KEY)); return s && s.f ? { ...s, e: s.e || {}, t: s.t || { a: s.at || 0, k: s.at || 0, n: s.at || 0 } } : null; } catch { return null; } };
function isiForm(p) {
  const f = {};
  fields(p).forEach(e => { const cek = /checkbox|radio/.test(e.type), v = cek ? e.checked : e.value, d = cek ? e.defaultChecked : e.tagName === 'SELECT' ? ([...e.options].find(o => o.defaultSelected) || e.options[0]).value : e.defaultValue, m = bidangSeo(e.id), sl = p === 'k' && /-(slug|seo5)$/.test(e.id); if (m || sl ? (sl ? slugManual && v : tangan(p, m[2])) : v !== d) f[e.id] = v; }); // isian SEO otomatis tidak ikut draft
  return { f, e: ED[p].empty() ? null : ED[p].state() };
}
function collect() {
  const s = { page, slugManual, at: Date.now(), f: {}, e: {}, t: {} };
  for (const p in FORM) { const x = isiForm(p); Object.assign(s.f, x.f); if (x.e) s.e[p] = x.e; s.t[p] = terbaca[p] || s.at; }
  return s;
}
function gabung(s, p, x, at) { // ganti bagian satu form saja di draft yang tersimpan
  const out = { page, slugManual: p === 'k' ? slugManual : !!s.slugManual, at, f: {}, e: { ...s.e }, t: { ...s.t, [p]: at } };
  for (const id in s.f) if (!id.startsWith(p + '-')) out.f[id] = s.f[id];
  Object.assign(out.f, x.f);
  if (x.e) out.e[p] = x.e; else delete out.e[p];
  return out;
}
function apply(s, cuma) {
  for (const p in FORM) if (!cuma || p === cuma) { TANGAN[p].clear(); BIDANG.forEach(k => { if (s.f && s.f[`${p}-${k}`]) TANGAN[p].add(k); }); }
  for (const id in s.f || {}) { const e = $(id); if (!e || (cuma && !id.startsWith(cuma + '-'))) continue; if (/checkbox|radio/.test(e.type)) e.checked = s.f[id]; else { if (e.tagName === 'SELECT') pastikanPilihan(e, s.f[id]); e.value = s.f[id]; } }
  for (const p in FORM) if (!cuma || p === cuma) lukisLama(p);
  for (const p in s.e || {}) if (ED[p] && (!cuma || p === cuma)) ED[p].set(s.e[p].html, { raw: s.e[p].raw, diam: true });
  if (!cuma || cuma === 'k') { slugManual = !!s.slugManual; if (val('k-slug') !== val('k-seo5')) $('k-slug').value = $('k-seo5').value = val('k-seo5') && slugManual && !s.f['k-slug'] ? val('k-seo5') : val('k-slug'); const u = hitungUpside(); upsideAuto = u && u === val('k-upside') ? u : ''; }
}
const has = (s, p) => Object.keys(s.f).some(id => id.startsWith(p + '-') && $(id)) || !!s.e[p];
let ready = false, saveTimer, lastSaved = 0;
function tulisDraft(s) { // false kalau tidak muat; versi lama hanya dibuang kalau dengan itu draftnya benar-benar muat
  const h = JSON.stringify(s);
  try { localStorage.setItem(KEY, h); return true; } catch { /* penuh atau diblokir */ }
  let lama = null;
  try { lama = localStorage.getItem(VKEY); if (!lama) return false; localStorage.removeItem(VKEY); localStorage.setItem(KEY, h); } catch { try { if (lama) localStorage.setItem(VKEY, lama); } catch { /* diblokir */ } return false; }
  let v = null;
  try { v = JSON.parse(lama); } catch { return true; }
  while (v && banyakVersi(v)) { try { localStorage.setItem(VKEY, JSON.stringify(v)); break; } catch { v[versiTertua(v)].shift(); } }
  return true;
}
function saveNow(paksa) {
  clearTimeout(saveTimer); saveTimer = 0;
  let ok = true;
  for (const p in FORM) {
    if (!kotor[p]) continue;
    const s = bacaDraft() || { f: {}, e: {}, t: {} };
    if (paksa !== p && (s.t[p] || 0) > terbaca[p]) { tanyaBentrok(p); ok = false; continue; }
    const at = Math.max(Date.now(), (s.t[p] || 0) + 1);
    if (!tulisDraft(gabung(s, p, isiForm(p), at))) { gagalSimpan(); return false; }
    terbaca[p] = lastSaved = at;
    kotor[p] = false;
  }
  if (!ok) return false;
  lepasTetap('simpan');
  savedText();
  autoVersion();
  return true;
}
function gagalSimpan() {
  let hidup = true;
  try { localStorage.setItem('avenir-uji', '1'); localStorage.removeItem('avenir-uji'); } catch { hidup = false; }
  all('[data-saved]').forEach(e => { e.textContent = 'Belum tersimpan'; });
  toast(hidup ? 'Penyimpanan browser penuh, jadi tulisan terakhir ini belum tersimpan. Salin atau unduh dulu supaya aman.' : 'Browser ini nggak ngizinin simpan draft, jadi draft gagal tersimpan. Salin atau unduh dulu sebelum ditutup.', { tetap: true, id: 'simpan', aksi: [['Salin HTML', () => copy(ED[page].get(), 'HTML isi tersalin.')], ['Unduh HTML', unduh], ['Tutup', () => {}]] });
}
function unduh() {
  const a = document.createElement('a'), judul = val(page + '-judul');
  a.href = URL.createObjectURL(new Blob([`<!DOCTYPE html><html lang="id"><head><meta charset="utf-8"><title>${esc(judul)}</title></head><body>\n${ED[page].get()}\n</body></html>`], { type: 'text/html' }));
  a.download = (slug(judul) || 'tulisan') + '.html';
  document.body.append(a); a.click(); a.remove();
  setTimeout(() => URL.revokeObjectURL(a.href), 4000);
}
/* Form yang sama terbuka di dua tab dan dua-duanya diubah: pemakainya yang memilih, dan yang tidak dipilih masuk Versi */
function tanyaBentrok(p) {
  if (bentrok === p) return;
  bentrok = p;
  simpanUtuh(p, 'Dari tab ini, waktu bentrok'); // sudah aman walau tab ini ditutup sebelum memilih
  all('[data-saved]').forEach(e => { e.textContent = 'Belum tersimpan'; });
  toast(`${NAMA_FORM[p]} ini juga diubah di tab lain, dan versi di sana lebih baru.`, { tetap: true, id: 'bentrok', aksi: [
    ['Pakai yang di sini', () => { const s = bacaDraft(), x = (s && s.e[p]) || { html: '', raw: false }, f = s ? Object.fromEntries(Object.entries(s.f).filter(([id]) => id.startsWith(p + '-'))) : {}; if (x.html || Object.keys(f).length) simpanVersi(p, { h: x.html, raw: x.raw, n: wordsIn(new DOMParser().parseFromString(x.html, 'text/html').body), t: f[p + '-judul'] || '', utuh: { f, sm: !!s.slugManual } }, 'Dari tab lain'); selesai(); kotor[p] = true; saveNow(p); }],
    ['Ambil yang baru', () => { simpanUtuh(p, 'Sebelum ambil dari tab lain'); selesai(); ambilDraft(p); }],
  ] });
  const selesai = () => { bentrok = null; lepasTetap('bentrok'); };
}
function ambilDraft(p) { // muat ulang satu form dari penyimpanan
  const s = bacaDraft();
  if (!s) return;
  ready = false;
  FORM[p].reset();
  ED[p].set('', { diam: true });
  apply(s, p);
  terbaca[p] = s.t[p] || s.at;
  kotor[p] = disentuh[p] = false;
  ready = true;
  if (p === page) { grow(); refresh(); savedText(); }
}
addEventListener('storage', e => {
  if (e.key !== KEY || !ready) return;
  const s = bacaDraft();
  if (s) for (const p in FORM) if ((s.t[p] || 0) > terbaca[p]) { if (kotor[p] || (disentuh[p] && p === page && document.hasFocus())) tanyaBentrok(p); else ambilDraft(p); }
});
function savedText() {
  const x = isiForm(page), ada = !!x.e || Object.keys(x.f).length > 0, t = ada ? `Draft tersimpan ${new Date(terbaca[page] || Date.now()).toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' })}` : 'Belum ada isian';
  all('[data-saved]').forEach(e => { e.textContent = t; });
}
let calmTimer;
function touch(typing) { // dipanggil tiap ada perubahan; waktu mengetik, hitungan samping menunggu jeda supaya ketikan nggak tersendat
  if (!ready) return;
  kotor[page] = disentuh[page] = true;
  clearTimeout(calmTimer);
  if (typing === true) calmTimer = setTimeout(refresh, 220); else refresh();
  clearTimeout(saveTimer);
  all('[data-saved]').forEach(e => { e.textContent = 'Menyimpan…'; });
  saveTimer = setTimeout(saveNow, 700);
}
function facts(p) { // ringkasan pengaturan di bawah judul, ketuk buat mengubah
  const cover = $(p + '-cover').files.length, tone = TONE[$(p === 'k' ? 'k-rekom' : p + '-sentimen').value];
  const dot = tone ? `<i class="dot ${tone}"></i>` : ''; // titik warna dikirim terpisah, isian pemakai selalu di-escape
  const L = p === 'n' ? factsNews(dot) : p === 'a' ? [
    ['a-kategori', val('a-kategori'), 'Kategori'], ['a-emiten', val('a-emiten').toUpperCase(), 'Emiten'],
    ['a-sentimen', $('a-sentimen').value && 'Sentimen ' + $('a-sentimen').selectedOptions[0].text.toLowerCase(), 'Sentimen', dot],
    ['a-status', $('a-status').selectedOptions[0].text, 'Status'], ['a-cover', (cover || fileLama('a-cover')) && 'Cover', 'Cover'],
  ] : [
    ['k-ticker', val('k-ticker').toUpperCase(), 'Ticker'], ['k-sektor', val('k-sektor'), 'Sektor'],
    ['k-rekom', tone && $('k-rekom').value, 'Rekomendasi', dot], ['k-target', val('k-target') && 'Target ' + val('k-target'), 'Target harga'],
    ['k-status', $('k-status').selectedOptions[0].text, 'Status'], ['k-cover', (cover || fileLama('k-cover')) && 'Cover', 'Cover'],
  ];
  setHTML(FORM[p].querySelector('[data-facts]'), (MITRA ? faktaMitra(p, L) : L).filter(f => f[1] || f[2]).map(([to, v, empty, titik = '']) => `<button type="button" data-goto="${to}" class="${v ? '' : 'none'}">${v ? titik + esc(v) : icon('plus') + empty}</button>`).join('') + (p === 'n' || MITRA ? '' : `<span class="kunci${gratis(p) ? ' is-gratis' : ''}">${gratis(p) ? 'Gratis' : icon('lock') + 'Premium'}</span>`));
}
function gauge() { // posisi harga sekarang dan target pada satu garis
  const box = FORM.k.querySelector('[data-gauge]'), now = hargaDari('k-harga'), to = hargaDari('k-target'), rek = $('k-rekom').value;
  if (!(now > 0) || !(to > 0)) { box.className = 'gauge'; return setHTML(box, '<p>Isi target harga dan harga sekarang buat lihat jaraknya di sini.</p>'); }
  const u = (to / now - 1) * 100, span = Math.max(50, Math.ceil(Math.abs(u) / 50) * 50), at = 50 + u / span * 50; // harga sekarang selalu di tengah
  const odd = (rek === 'BUY' && u < 0) || (rek === 'SELL' && u > 0);
  box.className = 'gauge ' + (u > 0 ? 'up' : u < 0 ? 'down' : 'mid');
  const ends = [[now, 'Harga sekarang'], [to, 'Target Harga']].map(([v, t]) => `<span>${t}<b>Rp ${v.toLocaleString('id-ID')}</b></span>`).join('');
  setHTML(box, `<div class="num">${u >= 0 ? '+' : ''}${u.toLocaleString('id-ID', { maximumFractionDigits: 1 })}%</div><p>${odd ? `Rekomendasinya ${rek}, tapi targetnya ${u < 0 ? 'di bawah' : 'di atas'} harga sekarang.` : u >= 0 ? 'Potensi naik dari harga sekarang' : 'Potensi turun dari harga sekarang'}</p><div class="track"><i style="left:${Math.min(50, at)}%;width:${Math.abs(at - 50)}%"></i><s style="left:50%"></s><s style="left:${at}%"></s></div><div class="scale"><span>-${span}%</span><span>0</span><span>+${span}%</span></div><div class="ends">${ends}</div>`);
}
function meters(p) {
  all(`[data-meter^="${p}-"]`).forEach(m => {
    const n = val(m.dataset.meter).length, lo = +m.dataset.lo, hi = +m.dataset.hi;
    const k = m.dataset.meter.split('-')[1];
    m.hidden = !tangan(p, k); // yang otomatis sudah pas panjangnya
    m.className = 'meter ' + (n > hi ? 'down' : n && n < lo ? 'mid' : 'up');
    m.firstElementChild.style.width = Math.min(100, n / hi * 100) + '%';
  });
  setHTML(FORM[p].querySelector('[data-og]'), COVER[p] ? `<img alt="" src="${COVER[p]}">` : 'Cover tampil di sini');
}
const judulHalaman = () => { $('h1').textContent = (idTerbit(page) ? 'Ubah ' : 'Tambah ') + { a: 'Artikel', k: 'Katalog Riset', n: 'Berita' }[page]; };
function refresh() {
  judulHalaman();
  for (const p in FORM) if (p !== page) seo(p);
  seo(page);
  all('[data-count]').forEach(c => { const n = $(c.dataset.count).value.length; const m = bidangSeo(c.dataset.count), sendiri = !m || tangan(m[1], m[2]); c.textContent = sendiri ? `${n}/${c.dataset.max}` : n ? `${n} huruf` : ''; c.classList.toggle('is-over', sendiri && n > +c.dataset.max); }); // yang otomatis memang boleh lebih panjang
  for (const p in FORM) $(p + '-simpan').textContent = statusTulisan(p)[0];
  all('.is-draft').forEach(b => { b.hidden = $(b.parentElement.dataset.for + '-status').value === 'draft'; });
  const pdf = $('k-pdf').checked;
  FORM.k.querySelector('[data-only=pdf]').hidden = !pdf;
  FORM.k.querySelector('[data-opsional]').hidden = !pdf;
  all('select[data-pick]').forEach(syncPick);
  for (const p in FORM) titleHint(p);
  for (const p in FORM) FORM[p].querySelectorAll('[data-akses]').forEach(e => { e.hidden = (e.dataset.akses === 'gratis') !== gratis(p); });
  tandai();
  if (MITRA) segarkanMitra();
  const L = checks(page), ok = L.filter(c => c.ok).length, need = L.some(c => c.need && !c.ok), f = FORM[page];
  document.querySelector('[data-ready]').textContent = `${ok}/${L.length}`;
  document.querySelector('.ready').classList.toggle('is-need', need);
  f.querySelector('[data-ready2]').textContent = `${ok} dari ${L.length} siap`;
  setHTML(f.querySelector('[data-checks]'), checkList(L));
  facts(page);
  meters(page);
  gauge();
  if (isSplit) paintLive();
}

/* ---------- Kejadian umum ---------- */
document.addEventListener('input', e => {
  const id = e.target.id;
  if (!e.target.closest('form')) return;
  if (e.target.classList.contains('is-title')) { e.target.value = e.target.value.replace(/\n+/g, ' '); grow(); }
  if (id === 'k-slug' || id === 'k-seo5') { slugManual = val(id) !== ''; $(id === 'k-slug' ? 'k-seo5' : 'k-slug').value = $(id).value; } // dua kolom, satu slug
  if (id === 'k-slug') ditunda = val(id) ? '' : id;
  tandaiTangan(id);
  if (id === 'k-harga' || id === 'k-target') upside();
  touch(!id && !!e.target.isContentEditable);
});
document.addEventListener('change', e => { const id = e.target.id; if (ditunda === id) ditunda = ''; if (e.target.matches('select')) tandaiTangan(id); if (/^(k-slug|k-seo5|a-seo5|n-seo5)$/.test(id)) { e.target.value = slug(e.target.value); if (id[0] === 'k') $('k-slug').value = $('k-seo5').value = e.target.value; } if (e.target.closest('form')) touch(); });
all('.is-title').forEach(t => t.addEventListener('keydown', e => { if (e.key === 'Enter') e.preventDefault(); }));
all('form').forEach(f => f.addEventListener('submit', e => e.preventDefault()));
document.addEventListener('focusout', e => { if (ditunda && e.target.id === ditunda) { ditunda = ''; touch(); } });
document.addEventListener('click', e => {
  if (!e.target.closest('[data-tulisan-baru]')) return;
  const p = page, balik = lepasTerbit(p);
  $(p + '-seo5').focus();
  toast('Alamatnya ikut judul lagi.', { aksi: [['Urungkan', balik]] });
});
document.addEventListener('click', e => {
  const o = e.target.closest('[data-otomatis]');
  if (!o) return;
  const p = page, k = o.dataset.otomatis, J = $(p + '-jsonld'), lama = J.value, panel = $(p + '-p-seo');
  if (k === 'semua') J.value = '';
  const balik = keOtomatis(p, k === 'semua' ? BIDANG : [k]);
  (k === 'semua' ? panel.querySelector('summary') : $(`${p}-${k}`).matches('select') ? $(`${p}-${k}`).nextElementSibling.querySelector('[tabindex="0"]') : $(`${p}-${k}`)).focus();
  toast(k === 'semua' ? 'Semua isian SEO otomatis lagi.' : 'Isian ini otomatis lagi.', { aksi: [['Urungkan', () => { if (k === 'semua') J.value = lama; balik(); }]] });
});
document.addEventListener('click', e => {
  const b = e.target.closest('[data-save],[data-open-check],[data-preview],[data-reset],[data-panel],[data-shut],[data-split]');
  if (!b) return;
  if (b.dataset.save) openCheck(b.dataset.save);
  else if ('openCheck' in b.dataset) openCheck('main');
  else if ('preview' in b.dataset) preview();
  else if ('reset' in b.dataset) open('d-reset');
  else if (b.dataset.panel) openPanel(b.dataset.panel);
  else if ('shut' in b.dataset) shut();
  else if ('split' in b.dataset) split(!isSplit);
});
function kosongkan(p) {
  lupakanBeda(p);
  if (MITRA) lepasKunci(p);
  FORM[p].reset();
  ED[p].set('', { diam: true });
  TANGAN[p].clear(); ditunda = '';
  all('[data-lama]', FORM[p]).forEach(x => x.remove());
  if (p === 'k') { slugManual = false; upsideAuto = ''; }
  all('.drop input', FORM[p]).forEach(paintFile);
  kotor[p] = true;
  if (p === page) { grow(); refresh(); }
  saveNow(p);
}
$('r-ok').addEventListener('click', () => {
  const p = page;
  close('d-reset');
  kosongkanAman(p, 'Sebelum dikosongkan', 'Form sudah kosong.');
});
function kosongkanAman(p, label, pesan) { // bisa dikembalikan utuh
  const lama = isianUtuh(p);
  simpanUtuh(p, label);
  kosongkan(p);
  alamatTulisan(p);
  toast(pesan, { aksi: [['Kembalikan', () => { pasangUtuh(p, lama); toast('Isiannya kembali. File PDF dan cover perlu dipilih lagi.'); }]] });
}
document.addEventListener('keydown', e => { if ((e.ctrlKey || e.metaKey) && !e.shiftKey && e.key.toLowerCase() === 's') { e.preventDefault(); if (saveNow()) toast('Draft tersimpan di perangkat ini.'); else if (tetap) toast(tetap.text, tetap.o); } });
addEventListener('pagehide', () => {
  if (!ready) return;
  if (adaKotor()) saveNow();
  if (bentrok) simpanUtuh(bentrok, 'Dari tab ini, waktu bentrok');
});
addEventListener('beforeunload', e => { if (ready && adaKotor() && !saveNow()) e.preventDefault(); }); // draft gagal tersimpan: browser bertanya dulu
function show() {
  page = /^#katalog(?:\/|$)/.test(location.hash) ? 'k' : FORM.n && /^#news(?:\/|$)/.test(location.hash) ? 'n' : 'a';
  shut();
  hideMenu();
  for (const p in FORM) { FORM[p].hidden = p !== page; all(`[data-form=${p}]`).forEach(a => a.toggleAttribute('aria-current', p === page) && a.setAttribute('aria-current', 'page')); }
  all('[data-for]').forEach(e => { e.hidden = e.dataset.for !== page; });
  side.close();
  closePop();
  for (const p in ED) ED[p].write(false);
  judulHalaman();
  scrollTo(0, 0);
  grow();
  if (ready) { refresh(); savedText(); ruteTulisan(); }
}
addEventListener('hashchange', show);
addEventListener('resize', () => { grow(); fit(); closePop(); if (wide()) { shut(); for (const p in ED) ED[p].write(false); } else split(false); if (ED[page]) ED[page].drawOver(); });
if (document.fonts && document.fonts.ready) document.fonts.ready.then(grow);

/* ---------- Mulai ---------- */
syncView();
setTema(temaNow());
try { document.execCommand('defaultParagraphSeparator', false, 'p'); } catch { /* tidak didukung */ }
ED.a = makeEditor('a');
ED.k = makeEditor('k');
if (FORM.n) ED.n = makeEditor('n');
async function mulai() {
  const s = bacaDraft();
  if (s) { apply(s); for (const p in FORM) terbaca[p] = s.t[p] || s.at || 0; }
  ready = true;
  show();
  if (s) { savedText(); if (has(s, page) && !/\/./.test(location.hash)) toast('Draft terakhirmu dipulihkan. File PDF dan cover perlu dipilih lagi.'); }
  try { // emiten yang belum ada di daftar bawaan
    const { emiten } = await minta(CMS.rute.emiten);
    emiten.forEach(([code, name, sector]) => { const t = TICKERS.find(x => x.code === code); if (!t) { TICKERS.push({ code, name: name || '', sector: sector || '' }); KODE.add(code); } });
    refresh();
  } catch { /* daftar bawaan tetap dipakai */ }
}
mulai();
