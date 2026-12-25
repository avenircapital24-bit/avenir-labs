/* Workspace mitra memakai file yang sama dengan dashboard admin. Tes ini memastikan bagian khusus adminnya benar-benar dibuang dan sisanya masih kode yang utuh.
   Jalankan: node tests/mitra-tanpa-kode-admin.mjs */
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import vm from 'node:vm';
import gabung from '../vite-gabung.js';

const satukan = (nama) => { const f = fileURLToPath(new URL(`../resources/js/admin-cms/${nama}.js`, import.meta.url)); return gabung().transform.call({ addWatchFile() {} }, readFileSync(f, 'utf8'), f).code; };
const mitra = satukan('mitra'), admin = satukan('dashboard');
new vm.Script(mitra);
for (const kata of ['payment.verify', 'pool.approve', 'member.remind', 'Bukti transfer', 'hargaTempo', '/admin/', 'lencanaPaket', '@admin']) {
    assert.ok(!mitra.includes(kata), `kode admin terbawa ke mitra: ${kata}`);
}
for (const kata of ['hargaTempo', 'lencanaPaket', 'Bukti transfer', 'petaChart']) assert.ok(admin.includes(kata), `hilang dari dashboard admin: ${kata}`);
for (const kata of ['const rng', 'function paintInsp', 'function grafik', 'const LAPIS']) assert.equal(mitra.split(kata).length, 2, `harus ada satu: ${kata}`);
console.log('OK: workspace mitra tidak membawa kode admin.');
