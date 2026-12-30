import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';

const blade = readFileSync(new URL('../../resources/views/app.blade.php', import.meta.url), 'utf8');
const skrip = [...blade.matchAll(/<script>([\s\S]*?)<\/script>/g)].map((m) => m[1]);
const pencoba = skrip.find((s) => s.includes('avenir:muat-ulang'));
const cadangan = skrip.find((s) => s.includes('Koneksi internet lambat'));

function halaman(simpanan = new Map()) {
    const pendengar = [], jadwal = [];
    const app = { children: [{ id: 'app-pre-loader' }], isi: '', set innerHTML(v) { this.isi = v; this.children = [{ id: /^<div id="([^"]+)"/.exec(v)?.[1] }]; } };
    const w = {
        muatUlang: 0,
        addEventListener: (nama, f) => pendengar.push(f),
        location: { reload: () => { w.muatUlang += 1; } },
        sessionStorage: simpanan === null
            ? { getItem() { throw new Error('ditutup'); } }
            : { getItem: (k) => simpanan.get(k) ?? null, setItem: (k, v) => simpanan.set(k, v) },
        document: { getElementById: (id) => (id === 'app' ? app : app.children.find((c) => c.id === id) ?? null) },
        setTimeout: (f, ms) => jadwal.push([ms, f]),
        Date, Number, String,
    };
    w.window = w;
    vm.runInNewContext(pencoba, w);
    vm.runInNewContext(cadangan, w);
    return { w, app, gagal: (src, tagName = 'SCRIPT') => pendengar.forEach((f) => f({ target: { tagName, src } })), lewat: (ms) => jadwal.filter((j) => j[0] === ms).forEach((j) => j[1]()) };
}

test('berkas aplikasi yang gagal dimuat ulang sekali saja', () => {
    const simpanan = new Map();
    const a = halaman(simpanan);
    a.gagal('https://contoh.test/build/assets/app.js');
    assert.equal(a.w.muatUlang, 1);
    const b = halaman(simpanan);
    b.gagal('https://contoh.test/build/assets/app.js');
    assert.equal(b.w.muatUlang, 0);
});

test('iklan yang diblokir, aplikasi yang sudah jalan, dan penyimpanan yang ditutup tidak memicu muat ulang', () => {
    const a = halaman();
    a.gagal('https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js');
    a.gagal('https://contoh.test/build/gambar.png', 'IMG');
    a.w.__vue_mounted = true;
    a.gagal('https://contoh.test/build/assets/app.js');
    assert.equal(a.w.muatUlang, 0);
    const b = halaman(null);
    b.gagal('https://contoh.test/build/assets/app.js');
    assert.equal(b.w.muatUlang, 0);
});

test('tulisan memuat berganti jadi gagal sesudah 30 detik, dan tidak muncul kalau aplikasi sudah jalan', () => {
    const a = halaman();
    a.lewat(12000);
    assert.match(a.app.isi, /Koneksi internet lambat/);
    a.lewat(30000);
    assert.match(a.app.isi, /Halaman belum berhasil dimuat/);
    assert.doesNotMatch(a.app.isi, /Koneksi internet lambat|animation:spin/);
    assert.match(a.app.isi, /Muat Ulang Halaman/);
    const b = halaman();
    b.w.__vue_mounted = true;
    b.lewat(12000);
    b.lewat(30000);
    assert.equal(b.app.isi, '');
});
