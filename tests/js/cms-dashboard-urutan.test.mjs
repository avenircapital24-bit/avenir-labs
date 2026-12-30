import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import test from 'node:test';
import vm from 'node:vm';
import gabung from '../../vite-gabung.js';

/* Semua bagian dashboard jadi satu blok. Nama yang dipakai sebelum barisnya dibaca membuat seluruh dashboard kosong, dan build tidak menangkapnya. */
for (const nama of ['dashboard', 'mitra']) {
    test(`${nama}.js bisa dibaca sampai habis, tidak ada nama yang dipakai sebelum dibuat`, () => {
        const file = fileURLToPath(new URL(`../../resources/js/admin-cms/${nama}.js`, import.meta.url));
        const { code } = gabung().transform.call({ addWatchFile() {} }, readFileSync(file, 'utf8'), file);
        const apaSaja = new Proxy(function () {}, { get: (_, k) => (k === Symbol.toPrimitive ? () => '' : k === Symbol.iterator ? [][Symbol.iterator].bind([]) : k === 'then' ? undefined : k === 'length' ? 0 : apaSaja), apply: () => apaSaja, construct: () => apaSaja, set: () => true });
        const isi = Object.fromEntries(['document', 'window', 'location', 'history', 'localStorage', 'sessionStorage', 'navigator', 'matchMedia', 'fetch', 'addEventListener', 'setTimeout', 'setInterval', 'requestAnimationFrame', 'getComputedStyle', 'ResizeObserver', 'IntersectionObserver', 'innerWidth', 'customElements', 'CSS', 'MutationObserver', 'URL', 'URLSearchParams', 'Blob', 'FormData', 'Image', 'File', 'DOMParser'].map((k) => [k, apaSaja]));
        try {
            vm.runInNewContext(code, { ...isi, console, HTMLElement: class {}, scrollY: 0, fetch: () => new Promise(() => {}) });
        } catch (e) {
            assert.doesNotMatch(String(e?.message), /before initialization|is not defined/);
            throw e;
        }
    });
}
