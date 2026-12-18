import assert from 'node:assert/strict';
import { createAvenirTradingEngine } from '../resources/js/Composables/Watchlist/avenirPicksEngine.js';

const days = ['2026-12-01', '2026-12-02', '2026-12-03', '2026-12-04'];
const market = { DEMO: { n: 'Demo', c: [100, 100, 120, 125], o: [100, 100, 120, 125], h: [100, 100, 120, 125], l: [100, 100, 120, 125] } };
const engine = createAvenirTradingEngine({ days }, {}, {
  regime: () => ({ level: 'normal', exposure: 80 }), slots: () => [1], waterfill: () => [],
}, []);
const options = { days, market, first: 0, signalAt: () => [], config: { initial: 100000, buyFee: 0, sellFee: 0, slippage: 1 } };
const buy = { id: 'buy', s: 'DEMO', side: 'B', src: 'manual', status: 'isi', fillPx: 100, fillLot: 1, fillDate: days[1] };
const sell = { ...buy, id: 'sell', side: 'S', fillPx: 125, fillDate: days[3] };
const base = engine.simulate(options);
assert.equal(base.nav, 100000);
const adjusted = engine.simulate({ ...options, adjustments: [buy, buy, { ...buy, id: 'model', src: 'model Buy' }, { ...buy, id: 'queued', status: 'antre' }, { ...buy, id: 'invalid', fillLot: 100 }, sell] });
assert.deepEqual(adjusted.points.map(p => p.nav), [100000, 100000, 102000, 102500]);
assert.equal(adjusted.points[2].active[0].manual, true);
assert.equal(adjusted.active.length, 0);
assert.equal(adjusted.realized, 2500);
assert.deepEqual(adjusted.orders.map(order => order.reason), ['ORDER_DESK', 'ORDER_DESK']);
assert.equal(adjusted.skipped.length, 1);
assert.deepEqual(engine.simulate({ ...options, adjustments: [buy, sell] }).points, adjusted.points);
console.log('OK: penyesuaian bertahan, NAV rekonsiliasi, dan replay tidak menggandakan fill.');