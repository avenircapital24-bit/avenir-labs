// node tests/dashboard-menu-akun.mjs: isi menu akun di HP benar-benar membuka halamannya.
// Browser membatalkan halaman yang sedang dibuka kalau history.back() jalan sesudahnya, jadi itu yang ditiru di sini.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const kode = readFileSync(new URL('../resources/js/admin-cms/dashboard/lapis.js', import.meta.url), 'utf8');
const tunggu = ms => new Promise(r => setTimeout(r, ms));

function layar({ desktop = false } = {}) {
  const dengar = {}, el = { menu: { hidden: true }, pal: { open: false, close() { this.open = false; lapis.selaras(); } } };
  const h = { menuju: null, batal: 0, riwayat: [null], rute: 0 };
  const buka = (cara, ke) => { h.menuju = { cara, ke }; };
  const history = {
    get state() { return h.riwayat.at(-1); },
    pushState(s) { h.riwayat.push(s); }, replaceState(s) { h.riwayat[h.riwayat.length - 1] = s; },
    back() { if (h.menuju) { h.menuju = null; h.batal++; } setTimeout(() => { h.riwayat.pop(); dengar.popstate({ state: h.riwayat.at(-1) }); }, 5); },
  };
  const location = { hash: '#member', assign: ke => buka('assign', ke), replace: ke => buka('replace', ke) };
  const unmenu = () => { if (el.menu.hidden) return; el.menu.hidden = true; lapis.selaras(); };
  const lapis = new Function('wide', 'S', '$', 'ACT', 'unmenu', 'closeD', 'route', 'history', 'location', 'addEventListener', `${kode}\nreturn { LAPIS, selaras, pergi, tautanLuar, keluarHalaman };`)(
    () => desktop, { stack: [] }, id => el[id], {}, unmenu, () => {}, () => { h.rute++; }, history, location, (n, f) => { dengar[n] = f; });
  const bukaMenu = async () => { el.menu.hidden = false; lapis.selaras(); await tunggu(5); };
  /* Urutannya sama dengan pendengar klik di app.js */
  const ketuk = async (href, lain = {}) => {
    const a = { target: lain.baru ? '_blank' : '', hasAttribute: () => false, getAttribute: () => href };
    const e = { button: 0, ...lain, target: { closest: () => a } }, luar = lapis.tautanLuar(e);
    if (luar) { lapis.keluarHalaman(luar); unmenu(); } else { unmenu(); if (href[0] === '#') lapis.pergi(href); }
    await tunggu(30); return luar;
  };
  return { h, el, lapis, dengar, bukaMenu, ketuk };
}

for (const href of ['/', '/profile', '/admin/dashboard-lama?lama=1']) {
  const hp = layar(); await hp.bukaMenu(); await hp.ketuk(href);
  assert.deepEqual([hp.h.menuju, hp.h.batal, hp.el.menu.hidden], [{ cara: 'replace', ke: href }, 0, true], `${href} di HP`);
  const lap = layar({ desktop: true }); await lap.bukaMenu(); await lap.ketuk(href);
  assert.deepEqual([lap.h.menuju, lap.h.batal], [{ cara: 'assign', ke: href }, 0], `${href} di laptop`);
}
{ /* Kembali dari situs: susunannya normal lagi dan menu bisa dibuka tutup seperti biasa */
  const x = layar(); await x.bukaMenu(); await x.ketuk('/'); x.h.menuju = null; x.h.riwayat.pop(); x.dengar.pageshow({ persisted: true }); await tunggu(20);
  assert.deepEqual([x.lapis.LAPIS.pergi, x.lapis.LAPIS.ada], [false, false]);
  await x.bukaMenu(); assert.equal(x.lapis.LAPIS.ada, true); x.el.menu.hidden = true; x.lapis.selaras(); await tunggu(30); assert.equal(x.lapis.LAPIS.ada, false);
}
{ /* Tab baru: halaman ini tetap terbuka, jadi langkah tambahannya tetap dibuang */
  const x = layar(); await x.bukaMenu(); assert.equal(await x.ketuk('/admin/tulis#artikel/baru', { baru: true }), null); assert.deepEqual([x.h.menuju, x.h.riwayat.length], [null, 1]);
}
{ /* Halaman lain dari pencarian, juga waktu langkah lamanya masih dibuang */
  const x = layar(); x.el.pal.open = true; x.lapis.selaras(); await tunggu(5); x.el.pal.close(); x.lapis.pergi('/admin/tulis'); await tunggu(30); assert.deepEqual([x.h.menuju?.ke, x.h.batal], ['/admin/tulis', 0]);
  const y = layar(); y.el.pal.open = true; y.lapis.selaras(); await tunggu(5); y.el.pal.close(); await tunggu(1); y.lapis.pergi('/admin/tulis'); await tunggu(30); assert.deepEqual([y.h.menuju?.ke, y.h.batal], ['/admin/tulis', 0]);
}
{ /* Situsnya lambat, menunya dibuka lalu ditutup lagi: halaman yang ditunggu nggak batal */
  const x = layar(); await x.bukaMenu(); await x.ketuk('/'); await x.bukaMenu(); x.el.menu.hidden = true; x.lapis.selaras(); await tunggu(30); assert.deepEqual([x.h.menuju?.ke, x.h.batal], ['/', 0]);
}
console.log('Menu akun di HP: semua lolos');
process.exit(0);
