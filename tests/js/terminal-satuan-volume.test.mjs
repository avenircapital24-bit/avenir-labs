import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';

const mesin = fs.readFileSync(new URL('../../resources/js/terminal/avenir-terminal-engine.js', import.meta.url), 'utf8');
const trNum = (v, d) => v.toLocaleString('id-ID', { minimumFractionDigits: d, maximumFractionDigits: d });
const fmtVol = new Function('trNum', `${mesin.match(/function fmtVol\(v\)\{[\s\S]*?toLocaleString\('id-ID'\); \}/)[0]}; return fmtVol;`)(trNum);

test('volume di grafik Technical memakai K, M, B, T', () => {
  assert.deepEqual([950, 1500, 49_190_000, 2_340_000_000, 1.2e12, -2e6, 0, null].map(fmtVol), ['950', '1,5 K', '49,19 M', '2,34 B', '1,20 T', '-2,00 M', '0', '—']);
});
