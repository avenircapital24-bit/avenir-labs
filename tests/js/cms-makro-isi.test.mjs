import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import vm from 'node:vm';

/* Membaca angka, tanggal, dan baris tempelan di Data Makro. Salah baca di sini langsung tampil di Dashboard Makro. */
const baca = (n) => readFileSync(new URL(`../../resources/js/admin-cms/dashboard/${n}.js`, import.meta.url), 'utf8');
const DAY = 864e5, T = 364, HARI = Date.parse('2026-12-30T00:00:00Z');
const kotak = {
    T, KEL: {}, L: {}, F: {}, YAKIN: {}, DET: {}, ACT: {}, S: {}, K: () => null, bisaHapus() {}, cbg: () => ({}), perHari: () => null, document: { addEventListener() {} },
    nf: (v, d = 0) => new Intl.NumberFormat('id-ID', { minimumFractionDigits: d, maximumFractionDigits: d }).format(v), esc: (s) => String(s ?? '').replace(/[&<>"]/g, (c) => `&#${c.charCodeAt(0)};`),
    idx: (s) => Math.round((Date.parse(s + 'T00:00:00Z') - HARI) / DAY) + T, iso: (i) => new Date(HARI + (i - T) * DAY).toISOString().slice(0, 10), thn: (i) => `hari ${i}`, tag: (l) => l, ic: () => '', B: (t, d) => `<button data-do="${d}">${t}</button>`,
    td: (v, o = '') => `<td ${o}>${v}</td>`, table: (h, r) => `<table>${r.join('')}</table>`, grid: (...x) => x.join(''), polos: (x) => x,
};
vm.runInNewContext(`${baca('menu-makro')}\n${baca('menu-makro-isi')}\nObject.assign(globalThis, { mkAngka, mkTanggal, mkBacaTempel, mkHalamanIsi, mkIkut, mkKumpul });`, kotak);
const { mkAngka, mkTanggal, mkBacaTempel, mkHalamanIsi, mkIkut, mkKumpul, S, DET, ACT } = kotak;

const SERI = [
    { id: 'usdidr', nama: 'USD/IDR', wilayah: 'domestik', satuan: 'IDR', per: 'daily', batas: [10000, 30000], sendiri: false },
    { id: 'sbn_1y', nama: 'SBN 1 Tahun', wilayah: 'domestik', satuan: '%', per: 'daily', batas: [1, 25], sendiri: false },
    { id: 'idx_spx', nama: 'S&P 500', wilayah: 'global', satuan: 'pts', per: 'daily', batas: [2000, 30000], sendiri: false },
    { id: 'idx_ks11', nama: 'KOSPI', wilayah: 'global', satuan: 'pts', per: 'daily', batas: [1300, 22000], sendiri: false },
    { id: 'bi_rate', nama: 'BI Rate', wilayah: 'domestik', satuan: '%', per: 'monthly', batas: [2, 15], sendiri: true },
    { id: 'cpi_yoy', nama: 'Inflasi (IHK YoY)', wilayah: 'domestik', satuan: '%', per: 'monthly', batas: [-5, 30], sendiri: false },
    { id: 'gdp_yoy', nama: 'Pertumbuhan PDB (YoY)', wilayah: 'domestik', satuan: '%', per: 'quarterly', batas: [-20, 30], sendiri: false },
];
const polos = (x) => JSON.parse(JSON.stringify(x));

test('angka gaya Indonesia dan Inggris', () => {
    for (const [s, b, v] of [['7,6723', [1, 25], 7.6723], ['7.6723', [1, 25], 7.6723], ['7,672', [1, 25], 7.672], ['18.495', [10000, 30000], 18495], ['18,495.00', null, 18495], ['3.950,52', null, 3950.52], ['3,950.52', null, 3950.52], ['5246', null, 5246], ['0,220', [-5, 5], 0.22], ['-1.650', [-20, 20], -1.65], ['−6', null, -6], ['7,67%', [1, 25], 7.67], ['1.234.567', null, 1234567], ['Rp 18.495', [10000, 30000], 18495]]) {
        assert.equal(mkAngka(s, b).v, v, s);
    }
    for (const [s, b] of [['', null], ['n/a', null], ['1.234', [-3000, 3000]], ['1.234', null], ['1.23.4', null], ['3.950,52,1', null], ['12,34.5', null]]) assert.ok(mkAngka(s, b).galat, s);
});

test('tanggal selalu hari dulu, dan tanggal yang nggak ada ditolak', () => {
    for (const [s, h] of [['30/12/2026', '2026-12-30'], ['2026-12-30', '2026-12-30'], ['5/6/2026', '2026-06-05'], ['30-12-26', '2026-12-30'], ['30 Des 2026', '2026-12-30'], ['1 Agustus 2026', '2026-08-01'], ['12/30/2026', null], ['31/11/2026', null], ['kemarin', null], ['', null]]) assert.equal(mkTanggal(s), h, s);
});

test('baris tempelan dari spreadsheet, titik koma, garis tegak, dan koma', () => {
    const l = polos(mkBacaTempel('Seri\tTanggal\tNilai\tSumber\nsbn_1y\t30/12/2026\t7,6723\tPHEI\n\nSBN 1Y; 29/12/2026; 7,66\n| KOSPI | 2026-12-30 | 5.246,43 | KRX |\nidx_spx,2026-12-30,7430.93,S&P\nInflasi; Nov 2026; 3,01; BPS\nPertumbuhan PDB; 3Q26; 5,04; BPS\nBI Rate; 16/12/2026; 6,25; BI; https://www.bi.go.id/id/rdg; RDG', SERI, 'Sumber umum', 'https://contoh.test/umum'));
    assert.deepEqual(l.map((x) => [x.st, x.id, x.per, x.nilai, x.sumber]), [
        [undefined, 'sbn_1y', '2026-12-30', 7.6723, 'PHEI'], [undefined, 'sbn_1y', '2026-12-29', 7.66, 'Sumber umum'], [undefined, 'idx_ks11', '2026-12-30', 5246.43, 'KRX'], [undefined, 'idx_spx', '2026-12-30', 7430.93, 'S&P'],
        [undefined, 'cpi_yoy', '2026-11-30', 3.01, 'BPS'], [undefined, 'gdp_yoy', '2026-09-30', 5.04, 'BPS'], [undefined, 'bi_rate', '2026-12-16', 6.25, 'BI'],
    ]);
    assert.equal(l[6].catatan, 'RDG');
    assert.deepEqual([l[0].tautan, l[6].tautan], ['https://contoh.test/umum', 'https://www.bi.go.id/id/rdg']);
});

test('tautan sumber wajib, lengkap, dan tanpa kunci', () => {
    const satu = (t) => mkBacaTempel(`sbn_1y; 30/12/2026; 7,67; PHEI${t ? `; ${t}` : ''}`, SERI)[0];
    assert.equal(satu('https://www.phei.co.id/data?hari=30').st, undefined);
    for (const t of ['', 'https://phei', 'https://a.test/x?apikey=abc', 'https://a.test/x?hari=1&access_token=abc', 'https://nama:sandi@a.test/x']) assert.equal(satu(t).st, 'tolak', t);
});

test('baris yang meragukan ditolak, bukan ditebak', () => {
    for (const s of ['sbn_1y,30/12/2026,7,67,PHEI', 'idx_ks11,30/12/2026,5,246.43,KRX', 'Emas; 30/12/2026; 2600; LBMA', 'sbn_1y; 30/12/2026', 'sbn_1y; 30/12/2026; 7,67', 'sbn_1y; Des 2026; 7,67; PHEI', 'cpi_yoy; tahun lalu; 3; BPS', 'BI Rate; Des 2026; 6,25; BI']) {
        const l = mkBacaTempel(s, SERI); assert.equal(l.length, 1, s); assert.equal(l[0].st, 'tolak', s); assert.ok(l[0].pesan, s);
    }
});

test('halamannya memuat semua seri, dan yang diketik tetap ada waktu digambar ulang', () => {
    const d = { seri: SERI, manual: [], harian: [{ id: 'sbn_1y', per: 'daily', nilai: 7.7, day: 357, status: 'api', sumber: '<b>x</b>' }] };
    S.mki = { b: { sbn_1y: { n: '7,67' }, idx_ks11: { n: '5246', t: '29/12/2026', s: 'KRX' }, cpi_yoy: { n: '3,1' } }, tgl: '2026-12-30', sumber: 'PHEI', tautan: 'https://contoh.test/a' };
    const h = mkHalamanIsi(d);
    for (const x of SERI) assert.ok(h.includes(`data-mki="${x.id}:n"`), x.id);
    assert.ok(h.includes('value="7,67"') && !h.includes('<b>x</b>'));
    kotak.K = () => d;
    assert.deepEqual(polos(mkKumpul()).map((x) => [x.id, x.per, x.nilai, x.sumber, x.st]), [['sbn_1y', '2026-12-30', 7.67, 'PHEI', undefined], ['idx_ks11', '2026-12-29', 5246, 'KRX', undefined], ['cpi_yoy', undefined, undefined, 'PHEI', 'tolak']]);
});

test('yang menimpa angka otomatis atau meloncat nggak ikut sebelum dicentang', () => {
    const x = (o) => ({ id: 'sbn_1y', nama: 'SBN 1 Tahun', satuan: '%', per: '2026-12-30', periode: '2026-12-30', nilai: 7.67, sumber: 'PHEI', yakin: false, loncat: false, banding: 7.6, bandingPer: '2026-12-29', ...o });
    const l = [x({ st: 'baru' }), x({ st: 'ganti', lama: 7.5 }), x({ st: 'otomatis', lama: 7.5, sumberLama: '<i>' }), x({ st: 'baru', loncat: true }), x({ st: 'sama' }), x({ st: 'tolak', pesan: 'x' })];
    assert.equal(mkIkut(l).length, 2);
    S.stack = [{}]; S.mkp = { asal: 'isi', l };
    const h = DET.mkpratinjau();
    assert.equal(h.body.match(/data-mkyakin/g).length, 2); assert.ok(h.foot.includes('Simpan 2 angka') && !h.body.includes('<i>'));
    l[2].yakin = true; let kirim; kotak.change = (n, p) => { kirim = [n, p]; };
    ACT.mksimpan(); assert.equal(kirim[0], 'makro.banyak'); assert.deepEqual(polos(kirim[1].baris).map((b) => b.yakin), [false, false, true]);
});
