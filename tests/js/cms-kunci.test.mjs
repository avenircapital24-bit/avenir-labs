import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import vm from 'node:vm';

/* Web Settings, Kunci API, dan bagian Sumber di Data Makro */
const baca = (n) => readFileSync(new URL(`../../resources/js/admin-cms/dashboard/${n}.js`, import.meta.url), 'utf8');
const data = {
    kunciapi: { rows: [{ id: 'fmp', nama: 'Financial Modeling Prep', kelompok: 'Data makro', guna: 'x', dari: 'cms', akhir: 'WXYZ', rusak: false, ubah: 364 }, { id: 'data_go_kr', nama: 'data.go.kr', kelompok: 'Data makro', guna: 'x', dari: null, akhir: null, rusak: false, ubah: null }] },
    makro: { seri: [{ id: 'idx_ks11', nama: 'KOSPI' }, { id: 'idx_dax', nama: 'DAX 40' }], sumber: [{ id: 'fmp', nama: 'FMP', isi: 'x', nyala: true, kunci: false }, { id: 'phei', nama: 'PHEI', isi: 'x', nyala: false, kunci: null }], tarik: [{ nama: 'FMP', hasil: 'gagal', waktu: 1, baris: 0, pesan: 'gagal: idx_dax', sukses: null, rinci: { luar: ['idx_ks11'], gagal: ['idx_dax'], masuk: 9 } }] },
};
let kirim = [];
const kotak = {
    T: 364, KEL: {}, L: {}, F: {}, YAKIN: {}, DET: {}, ACT: {}, AKSI: {}, S: {}, D: { kel: data }, K: (k) => data[k], bisaHapus() {}, cbg: () => ({}), perHari: () => null, setTimeout() {}, clearTimeout() {},
    nf: (v) => String(v), esc: (s) => String(s ?? '').replace(/[<>"]/g, '_'), thn: (i) => `hari ${i}`, tag: (l) => l, ic: () => '', B: (t, d) => `[${t}|${d}]`, facts: (l) => l.map((x) => x.join(': ')).join('\n'),
    sec: (h, p, b, t = '') => `${h} ${p} ${b} ${t}`, grid: (...x) => x.join('\n'), polos: (x) => x, change: (n, p) => { kirim.push([n, p]); return Promise.resolve(false); },
};
vm.runInNewContext(`${baca('menu-makro')}\n${baca('menu-kunci')}\nObject.assign(globalThis, { panelKunci, mkHalamanSumber });`, kotak);
const { panelKunci, mkHalamanSumber, F, AKSI } = kotak;

test('kunci yang terisi cuma menampilkan empat karakter terakhir', () => {
    const h = panelKunci();
    assert.ok(h.includes('berakhiran <b>WXYZ</b>') && h.includes('Belum diisi'));
    assert.ok(h.includes('kunci.tes:fmp') && !h.includes('kunci.tes:data_go_kr') && !h.includes('kunci.hapus:data_go_kr'));
});

test('kolom kuncinya kolom password, jadi nggak ikut draf, dan yang kosong nggak dikirim', () => {
    const f = F.kunciapi, x = f.ambil('data_go_kr');
    assert.equal(f.isi(x)[0].t, 'password'); assert.ok(f.cek({ isi: '' }, x)); assert.ok(f.cek({ isi: 'a b c' }, x)); assert.equal(f.cek({ isi: 'kunci-buatan' }, x), null);
    assert.equal(f.isi(f.ambil('fmp'))[0].d, undefined);
});

test('hasil penarikan menyebut indeks yang gagal dan yang di luar paket', () => {
    const h = mkHalamanSumber(data.makro);
    for (const s of ['Yang gagal: DAX 40', 'Di luar paket langganan: KOSPI', '9 angka lain tetap masuk', 'Kuncinya belum diisi', 'mk.sync']) assert.ok(h.includes(s), s);
});

test('mengubah satu sumber tidak mengubah yang lain', () => {
    kirim = []; AKSI['mk.sumber']('phei', true); AKSI['mk.sumber']('fmp', false);
    assert.deepEqual(JSON.parse(JSON.stringify(kirim)), [['makro.sumber', { nyala: ['fmp', 'phei'] }], ['makro.sumber', { nyala: [] }]]);
});
