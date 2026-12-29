import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';

const engineSrc = fs.readFileSync(new URL('../../resources/js/terminal/avenir-terminal-engine.js', import.meta.url), 'utf8');

function extractSlice(src, startMarker, endMarker) {
  const s = src.indexOf(startMarker);
  assert.notEqual(s, -1, `Marker start not found: ${startMarker}`);
  const e = src.indexOf(endMarker, s);
  assert.notEqual(e, -1, `Marker end not found: ${endMarker}`);
  return src.slice(s, e);
}

const isoWeekFn = extractSlice(engineSrc, 'function getISOWeekKey(', '}\n') + '}\n';
const chdrawBlock = extractSlice(
  engineSrc,
  '/* ---------- PERSISTENSI GAMBAR CHART PER USER & SIMBOL ---------- */',
  'function chFillIdxSel()'
);

function createHarness(fetchImpl) {
  const timers = new Map();
  let nextTimerId = 1;
  const drawBtn = {
    title: '',
    classes: new Set(),
    classList: {
      add(c) { drawBtn.classes.add(c); },
      remove(c) { drawBtn.classes.delete(c); },
    },
  };
  let currentDraws = [];
  const avc = {
    state: { data: null },
    draws: () => currentDraws,
    setDraws(list) { currentDraws = Array.isArray(list) ? list : []; },
  };
  const ch = { sym: 'BBCA', show: 'emiten', tf: 'D' };
  const windowObj = { addEventListener() {} };
  const sandbox = {
    window: windowObj,
    document: {
      cookie: 'XSRF-TOKEN=test-token',
      getElementById: (id) => (id === 'chDrawBtn' ? drawBtn : null),
      querySelector: () => null,
    },
    fetch: fetchImpl,
    console: { warn() {} },
    setTimeout(fn, ms) {
      const id = nextTimerId++;
      timers.set(id, { fn, ms });
      return id;
    },
    clearTimeout(id) {
      timers.delete(id);
    },
    Date,
    Math,
    JSON,
    Array,
    Object,
    String,
    Number,
    isFinite,
    encodeURIComponent,
    decodeURIComponent,
    CH: ch,
    AVC: avc,
  };
  vm.createContext(sandbox);
  vm.runInContext(
    isoWeekFn + '\n' + chdrawBlock + '\nthis.__api = { CHDRAW, drToAnchor, drFromAnchor, chDrawLoad, chDrawFlush, chDrawSave, chDrawFlushPending, chSyncDraws, chOnDraws };',
    sandbox
  );
  return {
    api: sandbox.__api,
    CH: ch,
    AVC: avc,
    drawBtn,
    timers,
    getDraws: () => currentDraws,
    flushAllTimers() {
      const pending = Array.from(timers.entries());
      timers.clear();
      pending.forEach(([, t]) => t.fn());
    },
  };
}

const dailyDates = [
  '2026-10-05', '2026-10-06', '2026-10-07', '2026-10-08', '2026-10-09',
  '2026-10-12', '2026-10-13', '2026-10-14', '2026-10-15', '2026-10-16',
];
const weeklyDates = ['2026-10-09', '2026-10-16'];
const monthlyDates = ['2026-09-30', '2026-10-30'];

test('drToAnchor and drFromAnchor round-trip across D, W, M timeframes and clamp offset', () => {
  const { api } = createHarness(async () => ({ ok: true, json: async () => ({ success: true }) }));

  const aD = api.drToAnchor({ i: 2.4, p: 9525.123456 }, dailyDates, 'D');
  assert.deepEqual({ ...aD }, { t: '2026-10-07', o: 0.4, p: 9525.1235 });
  const backD = api.drFromAnchor(aD, dailyDates, 'D');
  assert.ok(Math.abs(backD.i - 2.4) < 1e-6);
  assert.equal(backD.p, 9525.1235);

  // Weekly mapping anchors to same ISO week bar
  const aW = api.drFromAnchor({ t: '2026-10-07', o: 0, p: 9500 }, weeklyDates, 'W');
  assert.equal(aW.i, 0);
  const roundW = api.drToAnchor({ i: 1.2, p: 9600 }, weeklyDates, 'W');
  assert.equal(roundW.o, 1);

  // Monthly mapping anchors to same YYYY-MM bar
  const aM = api.drFromAnchor({ t: '2026-10-14', o: 0, p: 9700 }, monthlyDates, 'M');
  assert.equal(aM.i, 1);
  const roundM = api.drToAnchor({ i: 1.5, p: 9700 }, monthlyDates, 'M');
  assert.equal(roundM.o, 10.5);

  // Offset clamp check
  const clamped = api.drToAnchor({ i: 999999, p: 1000 }, dailyDates, 'M');
  assert.equal(clamped.o, 100000);
});

test('chSyncDraws and chOnDraws preserve hidden out-of-range drawings until clear', async () => {
  const oldHidden = { type: 'hline', color: '#e0a940', pts: [{ t: '2024-01-05', o: 0, p: 8000 }] };
  const visible = { type: 'hline', color: '#22c98d', pts: [{ t: '2026-10-07', o: 0, p: 9500 }] };
  const h = createHarness(async () => ({
    ok: true,
    json: async () => ({ success: true, drawings: [oldHidden, visible] }),
  }));

  h.AVC.state.data = { is1D: false, dates: dailyDates };
  h.api.chSyncDraws();
  await new Promise(r => setImmediate(r));

  assert.equal(h.getDraws().length, 1);
  assert.equal(h.api.CHDRAW.hidden.BBCA.length, 1);
  assert.equal(h.api.CHDRAW.hidden.BBCA[0].pts[0].t, '2024-01-05');

  // Edit/delete visible drawing -> hidden drawing must stay in cache
  h.AVC.setDraws([]);
  h.api.chOnDraws('delete');
  assert.equal(h.api.CHDRAW.cache.BBCA.length, 1);
  assert.equal(h.api.CHDRAW.cache.BBCA[0].pts[0].t, '2024-01-05');

  // Clear all -> hidden drawing must also be cleared
  h.api.chOnDraws('clear');
  assert.equal(h.api.CHDRAW.cache.BBCA.length, 0);
  assert.equal(h.api.CHDRAW.hidden.BBCA.length, 0);
});

test('switching symbols quickly flushes previous ticker immediately and isolates drawings', async () => {
  const calls = [];
  const server = {
    BBCA: [{ type: 'hline', color: '#e0a940', pts: [{ t: '2026-10-07', o: 0, p: 9500 }] }],
    ADRO: [],
  };
  const h = createHarness(async (url, opts = {}) => {
    const sym = url.split('/').pop();
    const method = opts.method || 'GET';
    calls.push({ method, sym, body: opts.body ? JSON.parse(opts.body) : null });
    if (method === 'PUT') {
      server[sym] = JSON.parse(opts.body).drawings;
      return { ok: true, status: 200, json: async () => ({ success: true, symbol: sym, count: server[sym].length }) };
    }
    return { ok: true, status: 200, json: async () => ({ success: true, symbol: sym, drawings: server[sym] || [] }) };
  });

  // Load BBCA
  h.AVC.state.data = { is1D: false, dates: dailyDates };
  h.api.chSyncDraws();
  await new Promise(r => setImmediate(r));
  assert.equal(h.getDraws().length, 1);

  // Add second drawing on BBCA (debounced) then immediately switch to ADRO
  h.AVC.setDraws([
    ...h.getDraws(),
    { type: 'vline', color: '#4d9fff', pts: [{ i: 4, p: 9600 }] },
  ]);
  h.api.chOnDraws('add');
  assert.equal(calls.filter(c => c.method === 'PUT' && c.sym === 'BBCA').length, 0);

  await h.api.chDrawFlushPending('BBCA');
  assert.equal(calls.filter(c => c.method === 'PUT' && c.sym === 'BBCA').length, 1);
  assert.equal(server.BBCA.length, 2);

  // Switch to ADRO -> must not show BBCA drawings
  h.CH.sym = 'ADRO';
  h.api.chSyncDraws();
  await new Promise(r => setImmediate(r));
  assert.equal(h.getDraws().length, 0);

  // Switch back to BBCA -> 2 drawings restored
  h.CH.sym = 'BBCA';
  h.api.chSyncDraws();
  assert.equal(h.getDraws().length, 2);
});

test('failed GET blocks PUT overwrite, non-JSON PUT marks error, and 401/422 do not retry', async () => {
  let putCalls = 0;
  const hFailGet = createHarness(async (_url, opts = {}) => {
    if (opts.method === 'PUT') putCalls++;
    return { ok: false, status: 500, json: async () => ({}) };
  });
  hFailGet.AVC.state.data = { is1D: false, dates: dailyDates };
  hFailGet.api.chSyncDraws();
  await new Promise(r => setImmediate(r));
  assert.ok(hFailGet.api.CHDRAW.failed.BBCA);
  assert.ok(hFailGet.drawBtn.classes.has('err'));
  await hFailGet.api.chDrawFlush('BBCA', false);
  assert.equal(putCalls, 0);

  // HTML / non-JSON 200 response on PUT must NOT mark ok
  const hHtml = createHarness(async () => ({
    ok: true,
    status: 200,
    json: async () => { throw new SyntaxError('Unexpected token <'); },
  }));
  hHtml.api.CHDRAW.cache.BBCA = [];
  await hHtml.api.chDrawFlush('BBCA', false);
  assert.ok(hHtml.drawBtn.classes.has('err'));

  // 401 / 422 must NOT schedule retry timers
  for (const status of [401, 422]) {
    const hNoRetry = createHarness(async () => ({
      ok: false,
      status,
      json: async () => ({ success: false, message: 'err' }),
    }));
    hNoRetry.api.CHDRAW.cache.BBCA = [];
    await hNoRetry.api.chDrawFlush('BBCA', false);
    assert.ok(hNoRetry.drawBtn.classes.has('err'));
    assert.equal(hNoRetry.timers.size, 0, `Status ${status} should not schedule retry`);
  }
});

test('chDrawLoad and chDrawFlush handle indicators compatibly (omit when null/undefined, send object including empty items)', async () => {
  const sentBodies = [];
  const serverInd = { v: 1, items: [{ id: 'ma', params: { n: 20 }, on: true }] };
  const h = createHarness(async (url, opts = {}) => {
    const sym = url.split('/').pop();
    if (opts.method === 'PUT') {
      sentBodies.push({ sym, body: JSON.parse(opts.body) });
      return { ok: true, status: 200, json: async () => ({ success: true, symbol: sym, count: 0 }) };
    }
    if (sym === 'COCO') {
      return { ok: true, status: 200, json: async () => ({ success: true, symbol: sym, drawings: [], indicators: serverInd }) };
    }
    return { ok: true, status: 200, json: async () => ({ success: true, symbol: sym, drawings: [] }) };
  });

  // Legacy response without indicators -> CHDRAW.ind[sym] = null, PUT omits indicators
  await h.api.chDrawLoad('BBCA');
  assert.equal(h.api.CHDRAW.ind.BBCA, null);
  await h.api.chDrawFlush('BBCA', false);
  assert.equal(Object.prototype.hasOwnProperty.call(sentBodies[0].body, 'indicators'), false);

  // Response with indicators -> CHDRAW.ind[sym] stored and sent on PUT
  await h.api.chDrawLoad('COCO');
  assert.deepEqual(h.api.CHDRAW.ind.COCO, serverInd);
  await h.api.chDrawFlush('COCO', false);
  assert.deepEqual(sentBodies[1].body.indicators, serverInd);

  // Explicitly disabled all indicators ({ v: 1, items: [] }) MUST be sent
  const emptyInd = { v: 1, items: [] };
  h.api.CHDRAW.ind.COCO = emptyInd;
  await h.api.chDrawFlush('COCO', false);
  assert.deepEqual(sentBodies[2].body.indicators, emptyInd);
});

test('gambar yang dibuat sebelum gambar tersimpan dimuat disatukan, tidak hilang', async () => {
  const kirim = []; let lepas; const datang = new Promise(r => { lepas = r; });
  const tersimpan = { type: 'hline', color: '#4d9fff', pts: [{ t: '2026-10-07', o: 0, p: 9500 }] };
  const h = createHarness(async (_, o) => { if (o?.method === 'PUT') { kirim.push(JSON.parse(o.body)); return { ok: true, json: async () => ({ success: true }) }; } await datang; return { ok: true, json: async () => ({ success: true, drawings: [tersimpan], indicators: null }) }; });
  h.AVC.state.data = { dates: dailyDates, close: dailyDates.map(() => 9500) }; h.AVC.state.cacheKey = 'BBCA|D';
  h.api.chSyncDraws();
  h.AVC.setDraws([{ type: 'trend', color: '#e0a940', pts: [{ i: 1, p: 9400 }, { i: 6, p: 9700 }] }]); h.api.chOnDraws('add');
  h.api.chSyncDraws(); assert.equal(h.getDraws().length, 1, 'tetap tampak selama menunggu');
  assert.equal(kirim.length, 0, 'tidak menyimpan sebelum yang lama datang');
  lepas(); await h.api.CHDRAW.loading.BBCA; await new Promise(r => setTimeout(r, 0));
  assert.deepEqual([...h.getDraws().map(g => g.type)], ['hline', 'trend']);
  h.flushAllTimers(); await new Promise(r => setTimeout(r, 0));
  assert.deepEqual(kirim.at(-1).drawings.map(g => g.type), ['hline', 'trend']); assert.equal(kirim.at(-1).drawings[1].pts[0].t, '2026-10-06');
});

test('memuat gambar gagal: gambar baru ditahan dan disatukan saat percobaan berikutnya berhasil', async () => {
  let kali = 0; const kirim = [];
  const h = createHarness(async (_, o) => { if (o?.method === 'PUT') { kirim.push(JSON.parse(o.body)); return { ok: true, json: async () => ({ success: true }) }; } if (!kali++) return { ok: false, status: 500 }; return { ok: true, json: async () => ({ success: true, drawings: [], indicators: null }) }; });
  h.AVC.state.data = { dates: dailyDates, close: dailyDates.map(() => 9500) }; h.AVC.state.cacheKey = 'BBCA|D';
  h.api.chSyncDraws(); await h.api.CHDRAW.loading.BBCA;
  h.AVC.setDraws([{ type: 'vline', color: '#e0a940', pts: [{ i: 3, p: 9400 }] }]); h.api.chOnDraws('add'); assert.equal(kirim.length, 0);
  delete h.api.CHDRAW.failed.BBCA; h.api.chSyncDraws(); await h.api.CHDRAW.loading.BBCA; await new Promise(r => setTimeout(r, 0)); h.flushAllTimers();
  assert.deepEqual(kirim.at(-1).drawings.map(g => g.type), ['vline']);
});

test('gambar emiten sebelumnya tidak ikut disatukan ke emiten yang baru dipilih', async () => {
  const kirim = [];
  const h = createHarness(async (_, o) => { if (o?.method === 'PUT') kirim.push(o.body); return { ok: true, json: async () => ({ success: true, drawings: [], indicators: null }) }; });
  h.AVC.state.data = { dates: dailyDates, close: dailyDates.map(() => 9500) }; h.AVC.state.cacheKey = 'BBCA|D';
  h.AVC.setDraws([{ type: 'vline', color: '#e0a940', pts: [{ i: 3, p: 9400 }] }]); h.CH.sym = 'ANTM';
  await h.api.chDrawLoad('ANTM'); h.flushAllTimers(); assert.equal(kirim.length, 0); assert.equal(h.api.CHDRAW.cache.ANTM.length, 0);
});
