import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { compileTemplate, parse } from '@vue/compiler-sfc';

const filename = 'WatchlistPicks.vue';
const file = new URL('../resources/js/Pages/Watchlist/Components/WatchlistPicks.vue', import.meta.url);
const { descriptor, errors } = parse(readFileSync(file, 'utf8'), { filename });
assert.deepEqual(errors, []);
const template = descriptor.template.content;
assert.deepEqual(compileTemplate({ source: template, filename, id: 'picks' }).errors, []);
assert.match(template, /<div v-show="subTab === 'picks'">\s*<div ref="hostEl" id="avenirPicks" class="ap at"><\/div>\s*<details v-if="combinedPortfolio\?\.seeded"/);
assert.match(descriptor.scriptSetup.content, /onMounted\(\(\) => \{\s*startModelModule\(\);\s*loadCombinedState\(\);/);
console.log('OK: seed dan request Order Desk tidak menghalangi model konsensus.');