import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';

// Kartu UBO di Profil yang isinya dari LBRE. Semua nama karangan.
const src = fs.readFileSync(new URL('../../resources/js/terminal/avenir-terminal-engine.js', import.meta.url), 'utf8');
const i = src.indexOf('function renderUboLbre('), j = src.indexOf('function drawOwnership(', i);
assert.ok(i >= 0 && j > i);

class El {
  constructor(tag) { this.tag = tag; this.anak = []; this.style = {}; this.hidden = false; }
  set textContent(t) { this.anak = [String(t)]; }
  get textContent() { return this.anak.map(a => typeof a === 'string' ? a : a.textContent).join(' '); }
  set innerHTML(_) { throw new Error('nama dari PDF tidak boleh lewat innerHTML'); }
  append(...a) { this.anak.push(...a); }
  prepend(...a) { this.anak.unshift(...a); }
  replaceChildren(...a) { this.anak = a; }
  cari(tag, h = []) { for (const a of this.anak) if (a instanceof El) { if (a.tag === tag) h.push(a); a.cari(tag, h); } return h; }
}
function gambar(data) {
  const el = Object.fromEntries(['pfUboCard', 'pfUboContent', 'pfUboKet', 'pfUboKetIsi'].map(id => [id, new El('div')]));
  const document = { getElementById: id => el[id], createElement: t => new El(t) };
  vm.runInNewContext(`${src.slice(i, j)}; renderUboLbre('AAAA', data)`, { document, data });
  return el;
}
const jalur = (persen, nama, ubo = [], lebih = {}) => ({ jenis: 'ubo', persen, asal: 'LBRE', simpul: nama ? [{ nama, kode: null, persen: null, di: null, simpulan: null }] : [], ubo: ubo.map(n => ({ nama: n, ket: null })), catatan: null, ...lebih });
const dasar = { periode: '2026-11', ubo: [{ nama: 'Budi Karangan', ket: null }], porsi: 45.78, rujukan: false, badan: false, lepas: null, grup: 'Grup Karangan' };

test('nama, porsi, grup, dan alurnya tampil tanpa sumber', () => {
  const el = gambar({ ...dasar, jalur: [jalur(45.78, 'PT Satu Karangan', ['Budi Karangan'])] }), t = el.pfUboContent.textContent;
  for (const x of ['Budi Karangan', '45,78%', 'Grup Karangan', 'PT Satu Karangan']) assert.ok(t.includes(x), x);
  assert.doesNotMatch(t+el.pfUboKetIsi.textContent, /LBRE|KSEI|Sumber|2026/);
  assert.equal(el.pfUboCard.style.display, 'block');
  assert.equal(el.pfUboKet.hidden, false);
});

test('mata rantai yang disambung tetap tampil, penjelasannya di tanda seru', () => {
  const j = jalur(60, 'PT Satu', ['Budi Karangan']); j.simpul.push({ nama: 'PT Beta', kode: 'BBBB', persen: 100, di: 'PT Satu', simpulan: 'LBRE BBBB 2026-10' });
  const el = gambar({ ...dasar, jalur: [j] });
  assert.match(el.pfUboContent.textContent, /BBBB · PT Beta/);
  assert.doesNotMatch(el.pfUboContent.textContent, /LBRE|2026/);
  assert.match(el.pfUboKetIsi.textContent, /mata rantai adalah simpulan/);
});

test('tiga jalur terbesar terbuka, jalur ke pemilik manfaat tidak pernah tersembunyi', () => {
  const el = gambar({ ...dasar, jalur: [jalur(0.4, '', ['Budi Karangan']), ...[10, 40, 30, 20].map(p => jalur(p, `PT P${p}`, [], { jenis: 'pengendali', periode: '2026-09' }))] });
  const [lipat] = el.pfUboContent.cari('details'), semua = el.pfUboContent.textContent, dalam = lipat.textContent, luar = semua.replace(dalam, '');
  for (const x of ['PT P40', 'PT P30', '0,40%']) assert.ok(luar.includes(x), x);
  for (const x of ['2 jalur lain', 'PT P20', 'PT P10']) assert.ok(dalam.includes(x), x);
});

test('tanpa UBO dan tanpa porsi tidak dikarang', () => {
  const t = gambar({ ...dasar, ubo: [], porsi: null, grup: null, jalur: [jalur(75, 'PT Satu', [], { jenis: 'pengendali', periode: '2026-09' })] }).pfUboContent.textContent;
  assert.match(t, /Belum disebut/);
  assert.doesNotMatch(t, /Porsi Kendali|Grup Korporasi|null|undefined/);
});

test('tanpa data, tanda serunya ikut hilang', () => assert.equal(gambar(null).pfUboKet.hidden, true));

test('panel UBO di atas anak usaha, bagian lain tetap di urutannya', () => {
  const vue = fs.readFileSync(new URL('../../resources/js/Pages/AvenirTerminal/Partials/TabProfile.vue', import.meta.url), 'utf8');
  assert.deepEqual([...vue.matchAll(/<h2 id="(pf-[\w-]+)"/g)].map(m => m[1]),
    ['pf-summary-title', 'pf-company-title', 'pf-ownership-title', 'pf-management-title', 'pf-ubo-title', 'pf-subsidiaries-title', 'pf-peers-title']);
});
