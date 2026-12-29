// node --test tests/js/kontras-isi-riset.test.mjs
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const baca = p => readFileSync(new URL(`../../${p}`, import.meta.url), 'utf8');
const sumber = baca('resources/js/Composables/useKontrasIsi.js').replace(/import[^\n]+\n/, '').replace(/^export /gm, '');
const { uraiWarna, warnaPengganti, latarTampil } = new Function(`${sumber}; return { uraiWarna, warnaPengganti, latarTampil };`)();
const w = uraiWarna;
const bulat = c => c && c.map(v => Math.round(v * 100) / 100).map((v, i) => (i < 3 ? Math.round(v) : v));

// elemen tiruan secukupnya: gaya, induk, dan anak
const el = (gaya = {}, anak = [], media = false) => {
  const e = { gaya, anak, media, parentElement: null };
  anak.forEach(a => { a.parentElement = e; });
  e.semua = () => anak.flatMap(a => [a, ...a.semua()]);
  e.querySelectorAll = () => e.semua();
  e.contains = x => x === e || e.semua().includes(x);
  e.matches = () => media;
  e.getBoundingClientRect = () => ({ width: 0 });
  return e;
};
const gaya = (e, semu) => (semu ? e.gaya[semu] : { position: 'static', backgroundImage: 'none', backgroundColor: 'rgba(0, 0, 0, 0)', ...e.gaya });
const latar = (kotak, teks) => latarTampil(teks, el({}, [kotak]), gaya);

test('warna rgb, oklch bawaan Tailwind, dan hasil color-mix terbaca', () => {
  assert.deepEqual(bulat(w('rgba(1, 2, 3, 0.5)')), [1, 2, 3, 0.5]);
  assert.deepEqual(bulat(w('oklch(0.208 0.042 265.755)')), [15, 23, 43, 1]); // slate-900
  assert.deepEqual(bulat(w('oklch(97.9% 0.021 166.113)')), [236, 253, 245, 1]); // emerald-50
  assert.deepEqual(bulat(w('color(srgb 0.2 0.4 0.6 / 0.5)')), [51, 102, 153, 0.5]);
  assert.deepEqual(bulat(w('oklab(1 0 0)')), [255, 255, 255, 1]);
  assert.equal(w('color(display-p3 0 0 0)'), null);
});

test('hanya teks yang sulit dibaca yang diganti', () => {
  assert.equal(warnaPengganti(w('rgb(23, 33, 26)'), [w('rgb(15, 31, 23)')]), 'rgb(244, 248, 245)');
  assert.equal(warnaPengganti(w('rgb(244, 248, 245)'), [w('rgb(240, 253, 244)')]), 'rgb(23, 33, 26)');
  assert.equal(warnaPengganti(w('rgb(52, 211, 153)'), [w('rgb(15, 31, 23)')]), null);
  assert.equal(warnaPengganti(w('rgb(255, 255, 255)'), [w('rgb(255, 255, 255)'), w('rgb(15, 31, 23)')]), null);
});

test('latar dinilai dari kotak di dalam isi riset, bukan dari halaman', () => {
  const t = el();
  assert.deepEqual(latar(el({ backgroundColor: 'rgb(16, 23, 19)' }, [t]), t), [[16, 23, 19, 1]]);
  const u = el();
  assert.equal(latar(el({}, [u]), u), null);
});

test('judul di atas foto dibiarkan', () => {
  const dariFoto = (kotak, teks) => assert.equal(latar(kotak, teks), null);
  const a = el({ position: 'relative' });
  dariFoto(el({ backgroundColor: 'rgb(238, 238, 238)' }, [el({ position: 'absolute' }, [], true), a]), a);
  const b = el();
  dariFoto(el({ backgroundColor: 'rgb(238, 238, 238)' }, [el({}, [], true), el({ position: 'absolute' }, [b])]), b);
  const c = el();
  dariFoto(el({ backgroundColor: 'rgb(238, 238, 238)', '::before': { content: '""', position: 'absolute', backgroundImage: 'url("a.jpg")' } }, [c]), c);
  const d = el();
  dariFoto(el({ backgroundImage: 'url("a.jpg")', backgroundColor: 'rgb(238, 238, 238)' }, [d]), d);
});

test('tombol dan tab dilewati, dan penilaian jalan sesudah skrip isi riset', () => {
  ['button', 'a', '[role="tab"]', '[onclick]'].forEach(s => assert.ok(sumber.match(/BISA_DIKLIK = '(.*)'/)[1].split(', ').includes(s), s));
  const vue = baca('resources/js/Pages/V2/KatalogDetail.vue');
  assert.ok(vue.lastIndexOf('rapikanKontras();') > vue.indexOf('document.body.appendChild(inlineScript)'));
});
