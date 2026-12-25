/* Order Desk: kode lama (Pages/Admin/OrderDesk/Index.vue) dan rumus di dashboard baru dijalankan dengan data yang sama, hasilnya harus sama persis.
   node tests/orderdesk-hitung.mjs */
process.env.TZ = 'Asia/Jakarta';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { parse } from '@vue/compiler-sfc';
import * as Vue from 'vue';
import { fileURLToPath } from 'node:url';
import { dirname, resolve } from 'node:path';
import { createAvenirPicksEngine, createAvenirTradingEngine } from '../resources/js/Composables/Watchlist/avenirPicksEngine.js';
import { isiSisip } from '../vite-gabung.js';

const akar = resolve(dirname(fileURLToPath(import.meta.url)), '..'), baca = f => readFileSync(resolve(akar, f), 'utf8'), json = f => JSON.parse(baca(f));
const { uni, bench } = json('storage/app/watchlist_history_universe.json'), idx = json('resources/data/avenir_investing_index.json');
const asof = uni.days.at(-1), kode = Object.keys(uni.e), polos = x => JSON.parse(JSON.stringify(x));

/* Kode lama dijalankan apa adanya, cuma import dan permintaan ke servernya yang diganti */
const naskah = parse(baca('resources/js/Pages/Admin/OrderDesk/Index.vue')).descriptor.scriptSetup.content.replace(/^import[\s\S]*?from '[^']+';$/gm, '');
const lama = new Function('Vue', 'axios', 'props_', 'createAvenirPicksEngine', 'createAvenirTradingEngine', 'console', `const { ref, computed, watch } = Vue, onMounted = () => {}, defineProps = () => props_;
${naskah}
return { pf, orders, configs, portfolio, modelSeedPreview, picksCandidates, investCandidates, suggestions, regime, ticket, ticketSummary, ticketValidation, nextSessionDate, beiTick, roundBei, stepPrice, applyPctNav, setSide, doSeed, E, T };`);
const kirim = [], axios = { post: async (u, d) => { kirim.push([u, polos(d)]); return { data: /seed/.test(u) ? { config: { ...konfig('x'), seed: polos({ from: d.from, date: d.date, cash: d.cash, hold: d.hold, navs: d.navs, start: d.start }) } } : { plan_key: 'x' } }; } };
const konfig = (pf, o = {}) => ({ pf, modal: 1e8, buyFee: .15, sellFee: .25, cap: pf === 'invest' ? 10 : 20, seed: null, ...o });
const buka = (order, cfg, uni_ = uni) => lama(Vue, axios, { uni: uni_, benchmarks: bench, investingIndex: idx, initialOrders: order, initialConfigs: cfg, initialPlans: { picks: [], invest: [] } }, createAvenirPicksEngine, createAvenirTradingEngine, console);

/* Rumus baru, tanpa layar */
const baru = new Function(`${baca('resources/js/admin-cms/dashboard/orderdesk-hitung.js')}
return { odFraksi, odBulat, odLangkah, odLotPorsi, odTanggal, odPorto, odModelPicks, odModelInvest, odPasarPicks, odKandidatInvest, odUsulan, odNilaiOrder, odCek };`)();
const tutup = s => { const c = uni.e[s]?.c; if (c) for (let k = uni.days.length - 1; k >= 0; k--) if (c[k] > 0) return Number(c[k]); return null; };

let benih = 20261225; const acak = () => { benih = benih + 0x6D2B79F5 | 0; let t = Math.imul(benih ^ benih >>> 15, 1 | benih); t = t + Math.imul(t ^ t >>> 7, 61 | t) ^ t; return ((t ^ t >>> 14) >>> 0) / 4294967296; };
const bulat = (a, b) => a + Math.floor(acak() * (b - a + 1)), satu = l => l[bulat(0, l.length - 1)];
let n = 0; const sama = (a, b, ket) => { assert.deepEqual(polos(a), polos(b), ket); n++; };

/* 1. Fraksi harga, pembulatan, dan tombol tambah kurang */
const h0 = buka([], { picks: konfig('picks'), invest: konfig('invest') });
for (const px of [null, 0, -5, 1, 49.5, 199, 200, 201, 498, 499, 500, 1995, 1999, 2000, 4990, 4999, 5000, 5012, 9975, 118000, ...Array.from({ length: 400 }, () => bulat(1, 60000) / satu([1, 1, 3]))]) {
  sama(baru.odFraksi(px), h0.beiTick(px), 'fraksi ' + px); sama(baru.odBulat(px), h0.roundBei(px), 'bulat ' + px);
  for (const arah of [-1, 1]) { h0.ticket.value.src = 'x'; h0.ticket.value.px = px; h0.stepPrice(arah); sama(baru.odLangkah(px, arah), h0.ticket.value.px, `langkah ${px} ${arah}`); }
}
/* 2. Tanggal eksekusi bawaan, dibandingkan dengan yang dilihat admin di WIB */
for (let i = 0; i < 500; i++) { const d = new Date(Date.UTC(2026, 0, 1 + i)).toISOString().slice(0, 10); sama(baru.odTanggal(d), h0.nextSessionDate(d), 'tanggal ' + d); }

/* 3. Mesin yang disisipkan waktu build sama dengan modul aslinya */
const mesin = new Function(`${isiSisip(baca('resources/js/admin-cms/dashboard/mesin-picks.js'), resolve(akar, 'resources/js/admin-cms/dashboard'), f => readFileSync(f, 'utf8'))}; return mesinPicks();`)();
const E = mesin.createAvenirPicksEngine(uni, bench), T = mesin.createAvenirTradingEngine(uni, bench, E), pasar = baru.odPasarPicks(E, T, uni.days.length);
sama(pasar.g, h0.regime.value, 'kondisi pasar'); sama(pasar.kandidat, h0.picksCandidates.value.map(({ tagCls, ...x }) => x), 'kandidat picks');
assert.ok(pasar.kandidat.length > 5 && pasar.rows.length > 0, 'data contohnya harus punya kandidat dan plan');
sama(baru.odKandidatInvest(idx, tutup), h0.investCandidates.value.map(({ tagCls, ...x }) => x), 'kandidat invest');

/* 4. Posisi model buat memulai portofolio, termasuk isian yang dikirim ke server */
const seedPicks = baru.odModelPicks(T.run(uni.days.length - 1, {}), asof, tutup), seedInvest = baru.odModelInvest(idx, asof, tutup);
sama(seedPicks, h0.modelSeedPreview.value, 'model picks'); assert.ok(seedPicks.hold.length > 0);
h0.pf.value = 'invest'; sama(seedInvest, h0.modelSeedPreview.value, 'model invest');
await h0.doSeed('model'); { const { nav, ...x } = seedInvest; sama({ from: 'model', ...x }, kirim[0][1], 'kiriman mulai dari model'); }

/* 5. Portofolio, usulan, dan tiket dengan ratusan susunan order acak: beli, jual sebagian, jual habis, jual tanpa punya, terisi sebagian, antre, batal, biaya nol */
const seedDari = m => m && { from: 'model', date: m.date, cash: m.cash, hold: m.hold, navs: m.navs, start: m.start };
for (let k = 0; k < 160; k++) {
  const pf = satu(['picks', 'invest']), kolam = [...Array.from({ length: 5 }, () => satu(kode)), ...pasar.rows.slice(0, 3).map(r => r.symbol), idx.holdings[0].symbol, seedPicks.hold[0].s];
  const order = Array.from({ length: bulat(0, 26) }, (_, i) => { const s = satu(kolam), px = Math.max(1, Math.round((tutup(s) || 100) * (.8 + acak() * .5))), lot = bulat(1, 90), status = satu(['isi', 'isi', 'isi', 'antre', 'batal']), date = uni.days[bulat(60, uni.days.length - 1)]; return { id: 'o' + i, pf: satu([pf, pf, pf, pf === 'picks' ? 'invest' : 'picks']), side: satu(['B', 'B', 'S']), s, type: satu(['limit', 'open']), px, lot, sl: satu([null, Math.round(px * .9)]), tp: satu([null, Math.round(px * 1.2)]), date, signal: satu([date, asof]), src: 'manual', note: null, status, fillPx: status === 'isi' ? px + satu([0, 0, 1]) : null, fillLot: status === 'isi' ? satu([lot, lot, Math.ceil(lot / 2)]) : null, fillDate: status === 'isi' ? satu([date, asof]) : null, created: `2026-11-0${bulat(1, 9)}T0${bulat(0, 9)}:00:00+07:00` }; });
  const cfg = { picks: konfig('picks', { modal: satu([1e8, 25e7]), buyFee: satu([.15, .1, 0]), sellFee: satu([.25, .3]), seed: satu([null, seedDari(seedPicks), { from: 'kosong', date: asof, cash: 1e8, hold: [], navs: [], start: asof }]) }), invest: konfig('invest', { seed: satu([null, seedDari(seedInvest)]) }) };
  const h = buka(polos(order), polos(cfg)); h.pf.value = pf; await Vue.nextTick();
  const c = cfg[pf], punya = order.filter(o => o.pf === pf), p = baru.odPorto(c, punya, tutup), a = h.portfolio.value;
  const { dipesan, antre, ...inti } = p; inti.realizedList = inti.realizedList.map(({ id, ...x }) => x);
  sama(inti, a, 'portofolio ' + k);
  sama(baru.odUsulan(pf, p, c, punya, asof, pasar.rows, idx, tutup), h.suggestions.value, 'usulan ' + k);
  for (let j = 0; j < 6; j++) {
    const s = satu([...kolam, 'ZZZZ', '']), cl = tutup(s) || 100, o = { s, side: satu(['B', 'S']), px: satu([cl, Math.round(cl * satu([.7, .98, 1.5])), 0]), lot: satu([0, 1, 7, 400, 90000]), sl: satu([null, Math.round(cl * .9), Math.round(cl * 1.6)]) };
    h.ticket.value = { ...h.ticket.value, ...o, src: 'model' }; await Vue.nextTick(); h.ticket.value.px = o.px; // ganti kode mengisi harga kosong dengan harga penutupan
    sama(baru.odNilaiOrder(o, c, p.nav), h.ticketSummary.value, 'nilai order'); const v = h.ticketValidation.value, w = baru.odCek(o, c, p, tutup, x => !!uni.e[x]);
    sama([w.salah.length, w.awas.length], [v.errors.length, v.warnings.length], `pemeriksaan ${JSON.stringify(o)} ${v.errors} ${v.warnings}`);
    if (o.px > 0) { const pc = satu([2, 5, 10, 15, 20]); h.applyPctNav(pc); sama(baru.odLotPorsi(pc, o.px, p.nav, c), h.ticket.value.lot, 'lot dari porsi'); }
  }
}
console.log(`OK: ${n} perbandingan, Order Desk baru sama dengan kode lama.`);
