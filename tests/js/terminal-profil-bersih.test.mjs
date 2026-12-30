import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';

// Profil menampilkan nilainya saja: sumber, halaman, tanggal laporan, dan cara hitung tetap di data, tidak di layar.
const akar = new URL('../../', import.meta.url), baca = p => fs.readFileSync(new URL(p, akar), 'utf8');
const src = baca('resources/js/terminal/avenir-terminal-engine.js'), vue = baca('resources/js/Pages/AvenirTerminal/Partials/TabProfile.vue');
const i = src.indexOf('const PROFILE_FACTS = ['), j = src.indexOf('const OWN_STATE=', i);
assert.ok(i >= 0 && j > i);

class El {
  constructor(tag) { this.tag = tag; this.anak = []; this.style = {}; this.dataset = {}; this.hidden = false; this.value = ''; }
  set textContent(t) { this.anak = [String(t)]; }
  get textContent() { return this.anak.map(a => typeof a === 'string' ? a : a.textContent).join(' '); }
  append(...a) { this.anak.push(...a); }
  replaceChildren(...a) { this.anak = a; }
  setAttribute() {}
  cari(tag, h = []) { for (const a of this.anak) if (a instanceof El) { if (a.tag === tag) h.push(a); a.cari(tag, h); } return h; }
}
const id = [...vue.matchAll(/ (?:id|isi)="(pf\w+)"/g)].map(m => m[1]);
function mesin() {
  const el = Object.fromEntries(id.map(x => [x, new El('div')]));
  const konteks = { el, console, Object, document: { getElementById: x => el[x] ?? null, createElement: t => new El(t) }, COMPANY_PROFILES: {}, satuan: v => 'N' + v, profilSatuan: () => ({}) };
  vm.createContext(konteks);
  vm.runInContext(src.slice(i, j) + '\n;globalThis.uji = { renderCompanyProfile, profilFakta, profilJabatan, profilStatusEntitas };', konteks);
  return { el, ...konteks.uji };
}
const M = mesin(), biasa = x => JSON.parse(JSON.stringify(x));
const detail = p => ({
  summary: p.ringkasan, facts: p.fakta, assets_unit: p.satuan_aset, sources: p.sumber, checked_at: p.dicek, missing: p.kosong ?? [], missing_reasons: p.sebab ?? {},
  people: Object.groupBy(p.orang.map(o => ({ body: o.badan, name: o.nama, position: o.jabatan, independent: o.independen, source: o.sumber, page: o.hlm })), o => o.body),
  entities: Object.groupBy(p.entitas.map(e => ({ kind: e.jenis, relation: e.hubungan, name: e.nama, activity: e.kegiatan, domicile: e.kedudukan, since: e.mulai_komersial, pct: e.persen, assets: e.total_aset, status: e.status ?? 'aktif', note: e.catatan, source: e.sumber, page: e.hlm })), e => e.kind),
});

test('nilai tanpa keterangan, label mengikuti isinya', () => {
  const f = (k, l, v) => biasa(M.profilFakta(k, l, v)), K = v => f('karyawan_tetap', 'Karyawan tetap', v);
  assert.deepEqual(f('modal_disetor', 'Modal disetor', 'Rp638.455.000.000 (dirupiahkan dengan kurs penutupan 3Q26)'), ['Modal disetor', 'Rp638.455.000.000']);
  assert.deepEqual(f('modal_disetor', 'Modal disetor', 'Rp1.000 (10 saham, nominal Rp100)'), ['Modal disetor', 'Rp1.000']);
  assert.deepEqual(f('telepon', 'Telepon', '(62-21) 2935 6888'), ['Telepon', '(62-21) 2935 6888']);
  assert.deepEqual(f('akuntan_publik', 'Akuntan publik', 'Purwanto Susanti & Surja (EY)'), ['Akuntan publik', 'Purwanto Susanti & Surja (EY)']);
  assert.deepEqual(K('1.274 karyawan (30 September 2026), yang tetap tidak dirinci'), ['Karyawan', '1.274']);
  assert.deepEqual(K('Rata-rata 900 karyawan grup (30 September 2026), yang tetap tidak dirinci'), ['Rata-rata karyawan grup', '900']);
  assert.deepEqual(K('11.938 karyawan (30 Juni 2026), 5.933 di antaranya tidak tetap'), ['Karyawan', '11.938']);
  assert.deepEqual(K('1.000 karyawan termasuk 400 awak kapal (30 September 2026), yang tetap tidak dirinci'), ['Karyawan termasuk awak kapal', '1.000']);
  assert.deepEqual(K('4.321'), ['Karyawan tetap', '4.321']);
  assert.deepEqual(K('4.321 (grup, per 31 Des 2025)'), ['Karyawan tetap grup', '4.321']);
  assert.deepEqual(K('Sekitar 1.200'), ['Karyawan tetap', 'Sekitar 1.200']);
  assert.equal(M.profilJabatan('Komisaris (efektif setelah persetujuan OJK)'), 'Calon Komisaris');
  assert.equal(M.profilJabatan('Direktur (Pelaksana Tugas Direktur Utama)'), 'Direktur (Pelaksana Tugas Direktur Utama)');
  assert.equal(M.profilStatusEntitas('Lewat PT A. Dalam likuidasi (akta 1 Juni 2026)'), 'Dalam likuidasi');
  assert.equal(M.profilStatusEntitas('Lewat PT A'), '');
  assert.equal(M.profilStatusEntitas('Melalui PT A. Digabung ke PT B, akta 23 Desember 2026'), 'Sudah digabung');
  assert.equal(M.profilStatusEntitas('Dialihkan ke PT B pada 12 November 2026'), 'Sudah dialihkan');
  assert.equal(M.profilStatusEntitas('Perjanjian bersyarat untuk digabung ke PT B, belum efektif'), '');
  assert.equal(M.profilStatusEntitas('Melalui PT A. Penerima penggabungan anak usaha, akta 23 Desember 2026'), '');
  assert.equal(M.profilStatusEntitas('Lewat PT A; tidak lagi beroperasi'), 'Tidak beroperasi');
});

test('entitas yang sudah digabung, dialihkan, atau berhenti diberi status, dan daftar yang belum lengkap disebut di judulnya', () => {
  const data = JSON.parse(baca('database/data/profil-emiten.json')).emiten, hitung = {}, sebagian = [];
  for (const [kode, p] of Object.entries(data)) {
    M.renderCompanyProfile(kode, null, detail(p));
    if (M.el.pfSubsidiariesJudul.textContent !== 'Anak Usaha') sebagian.push(kode);
    for (const s of M.el.pfSubsidiaries.cari('small').map(t => t.textContent)) (hitung[kode] ??= {})[s] = (hitung[kode][s] ?? 0) + 1;
  }
  assert.deepEqual(sebagian.sort(), ['ALII', 'MAPI', 'MGLV', 'PNBN', 'ULTJ']);
  assert.equal(hitung.SMGR['Sudah digabung'], 10);
  assert.equal(hitung.INPP['Sudah dialihkan'], 1);
  assert.ok(!hitung.BBRI?.['Sudah digabung']);
  assert.ok(hitung.UNSP['Tidak beroperasi'] >= 11, JSON.stringify(hitung.UNSP));
});

test('semua emiten: tidak ada sumber atau keterangan di layar, total aset ada di dekat nama', () => {
  const data = JSON.parse(baca('database/data/profil-emiten.json')).emiten;
  let aset = 0;
  for (const [kode, p] of Object.entries(data)) {
    M.renderCompanyProfile(kode, null, detail(p));
    const bagian = id.filter(x => x !== 'pfCoDesc').map(x => M.el[x]), layar = bagian.map(e => e.textContent).join(' ');
    assert.doesNotMatch(layar, /Sumber:|dirupiahkan|tidak dirinci|https?:|LBRE|KSEI|\bhlm\b|Catatan \d|undefined|null|\(per |20\d\d\)/, kode);
    assert.equal(bagian.flatMap(e => e.cari('a')).length, 0, kode);
    for (const [id, jenis] of [['pfSubsidiaries', 'anak_usaha'], ['pfAssociates', 'asosiasi'], ['pfVenturesList', 'ventura_bersama']]) {
      const ada = p.entitas.filter(e => e.jenis === jenis && e.status !== 'dilepas' && e.total_aset != null).length;
      const sel = M.el[id].cari('td').filter(t => String(t.className).split(' ').includes('as'));
      assert.equal(sel.filter(t => t.textContent !== '-').length, ada, kode + ' ' + jenis);
      aset += ada;
    }
  }
  assert.ok(aset > 3000);
});

test('di HP total aset, mulai komersial, dan labelnya tetap tampil', () => {
  assert.doesNotMatch(vue, /\.profile-entities \.as \{ display: none/);
  assert.match(vue, /:is\(\.as, \.th\)::before \{ content: attr\(data-label\)/);
});

test('daftar pengurus yang belum lengkap disebut di judulnya', () => {
  M.renderCompanyProfile('ACRO', { segments: ['Hook dan loop'], segment_period: '2026-09-30', management_period: '2026-06', management: { directors: [['Budi', 'Direksi']], commissioners: [] } }, null);
  assert.equal(M.el.pfDirectorsJudul.textContent, 'Direksi (sebagian)');
  assert.equal(M.el.pfCommissionersJudul.textContent, 'Dewan Komisaris');
  assert.match(M.el.pfDirectors.textContent, /Budi Direksi/);
  assert.doesNotMatch(M.el.pfDirectors.textContent + M.el.pfCoDesc.textContent + M.el.pfCommissioners.textContent, /Sumber|LBRE|2026|Efektif/);
});

test('satu emiten satu jenis persen: judulnya "Kepemilikan efektif" hanya kalau persennya sudah dihitung sampai ke emitennya', () => {
  const data = JSON.parse(baca('database/data/profil-emiten.json')).emiten;
  const judul = k => { const { el, renderCompanyProfile } = mesin(); renderCompanyProfile(k, null, detail(data[k])); return [...new Set(Object.values(el).flatMap(x => x.cari('th')).map(x => x.textContent).filter(t => t.startsWith('Kepemilikan')))]; };
  for (const k of ['EMTK', 'NIRO', 'BRPT', 'SMDR', 'TOBA', 'BUMI']) assert.deepEqual(judul(k), ['Kepemilikan efektif'], k);
  for (const k of ['CUAN', 'PTRO', 'TPIA', 'LPKR', 'JPFA', 'BUVA', 'ITMG', 'BBCA', 'LSIP']) assert.deepEqual(judul(k), ['Kepemilikan'], k);
});
