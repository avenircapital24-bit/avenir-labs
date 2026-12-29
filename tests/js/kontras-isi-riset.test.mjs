// node --test tests/js/kontras-isi-riset.test.mjs
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const baca = p => readFileSync(new URL(`../../${p}`, import.meta.url), 'utf8');
const sumber = baca('resources/js/Composables/useKontrasIsi.js').replace(/import[^\n]+\n/, '').replace(/^export /gm, '');
const { uraiWarna, warnaPengganti, rapikanKontras, langkahKontras } = new Function(`${sumber}; return { uraiWarna, warnaPengganti, rapikanKontras, langkahKontras };`)();
const w = uraiWarna;
const bulat = c => c && c.map(v => Math.round(v * 100) / 100).map((v, i) => (i < 3 ? Math.round(v) : v));

// DOM tiruan secukupnya, jumlah pembacaan gaya ikut dihitung
const el = (css = {}, anak = [], tag = 'div') => {
  const atribut = {};
  const sebaris = {};
  const e = {
    css, anak, tag, atribut, sebaris, parentElement: null, isConnected: true, offsetHeight: 0,
    firstChild: css.teks ? { nodeType: 3, data: 'Teks', nextSibling: null } : null,
    semua: () => anak.flatMap(a => [a, ...a.semua()]),
    matches: pilihan => pilihan.split(', ').includes(tag),
    querySelectorAll: p => (p === '*' ? e.semua() : e.semua().filter(x => 'data-kontras' in x.atribut)),
    querySelector: p => e.querySelectorAll(p)[0] || null,
    getBoundingClientRect: () => ({ width: 0, left: 0, right: 0, top: 0, bottom: 0 }),
    hasAttribute: n => n in atribut,
    getAttribute: n => atribut[n] ?? null,
    setAttribute: (n, v) => { atribut[n] = v; },
    removeAttribute: n => { delete atribut[n]; },
    style: {
      getPropertyValue: n => sebaris[n] || '',
      getPropertyPriority: () => '',
      setProperty: (n, v) => { sebaris[n] = v; },
      removeProperty: n => { delete sebaris[n]; },
    },
  };
  anak.forEach(a => { a.parentElement = e; });
  return e;
};
const DASAR = { position: 'static', backgroundImage: 'none', backgroundColor: 'rgba(0, 0, 0, 0)' };
let dibaca = 0;
const gaya = (e, semu) => {
  dibaca++;
  if (semu) return e.css[semu];
  let warna = '';
  for (let x = e; x && !warna; x = x.parentElement) warna = x.sebaris.color || x.css.color || '';
  return { ...DASAR, ...e.css, color: warna || 'rgb(23, 33, 26)' };
};
const GELAP = 'rgb(15, 31, 23)';
const TERANG = 'rgb(244, 248, 245)';
const rapikan = kotak => rapikanKontras(el({}, [kotak]), gaya);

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
  const t = el({ teks: 1 });
  assert.equal(rapikan(el({ backgroundColor: GELAP }, [t])), 1);
  assert.equal(t.sebaris.color, TERANG);
  assert.equal(rapikan(el({ color: 'rgb(255, 255, 255)' }, [el({ teks: 1 })])), 0);
});

test('judul di atas foto dibiarkan', () => {
  const muda = { backgroundColor: 'rgb(238, 238, 238)', color: 'rgb(255, 255, 255)' };
  const teks = () => el({ teks: 1 });
  assert.equal(rapikan(el(muda, [teks()])), 1); // pembanding tanpa foto
  assert.equal(rapikan(el(muda, [el({ position: 'absolute' }, [], 'img'), teks()])), 0);
  assert.equal(rapikan(el(muda, [el({}, [], 'img'), el({ position: 'absolute' }, [teks()])])), 0);
  assert.equal(rapikan(el({ ...muda, '::before': { content: '""', position: 'absolute', backgroundImage: 'url("a.jpg")' } }, [teks()])), 0);
  assert.equal(rapikan(el({ ...muda, backgroundImage: 'url("a.jpg")' }, [teks()])), 0);
});

test('dihitung ulang tidak mengubah hasil, dan warna kembali kalau kotaknya sudah tidak gelap', () => {
  const t = el({ teks: 1 });
  const kotak = el({ backgroundColor: GELAP }, [t]);
  const wadah = el({}, [kotak]);
  rapikanKontras(wadah, gaya);
  rapikanKontras(wadah, gaya);
  assert.equal(t.sebaris.color, TERANG);
  kotak.css.backgroundColor = 'rgb(255, 255, 255)';
  rapikanKontras(wadah, gaya);
  assert.deepEqual([t.sebaris, t.atribut], [{}, {}]);
});

test('kerjanya sebanding dengan panjang laporan dan terbagi jadi banyak langkah', () => {
  const tabel = baris => el({ backgroundColor: 'rgb(255, 255, 255)' }, Array.from({ length: baris }, (_, i) => (
    el(i % 2 ? { backgroundColor: GELAP } : {}, Array.from({ length: 8 }, () => el({ teks: 1 }))))));
  [200, 2000].forEach(baris => {
    dibaca = 0;
    const kerja = langkahKontras(el({}, [tabel(baris)]), gaya);
    let langkah = 0;
    let r = kerja.next();
    for (; !r.done; r = kerja.next()) langkah++;
    assert.equal(r.value, baris * 4); // tulisan di baris gelap
    assert.ok(dibaca <= (baris * 9 + 1) * 3, `${dibaca} pembacaan gaya`);
    assert.ok(langkah > (baris * 9) / 50, `${langkah} langkah`);
  });
});

test('tombol dan tab dilewati, dan penilaian jalan sesudah skrip isi riset', () => {
  ['button', 'a', '[role="tab"]', '[onclick]'].forEach(s => assert.ok(sumber.match(/BISA_DIKLIK = '(.*)'/)[1].split(', ').includes(s), s));
  const vue = baca('resources/js/Pages/V2/KatalogDetail.vue');
  assert.ok(vue.lastIndexOf('rapikanKontras();') > vue.indexOf('document.body.appendChild(inlineScript)'));
});
