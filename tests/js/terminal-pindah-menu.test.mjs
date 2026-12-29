import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';

const src = fs.readFileSync(new URL('../../resources/js/terminal/avenir-terminal-engine.js', import.meta.url), 'utf8');
const i = src.indexOf('function go(v){'), j = src.indexOf("$$('.nv').forEach(n=>n.addEventListener", i);
assert.ok(i >= 0 && j > i);

function mesin() {
  const gulir = [];
  const ctx = {
    CustomEvent: class {}, setTimeout: f => f(), requestAnimationFrame: f => f(),
    $: () => null, $$: () => [], chKabar() {}, renderRisk() {}, renderFinancial() {},
    document: { getElementById: () => null, querySelector: () => ({}), documentElement: { scrollHeight: 5000 } },
    window: { scrollY: 3000, innerHeight: 800, dispatchEvent() {}, scrollTo: o => { gulir.push(o.top); ctx.window.scrollY = o.top; } },
  };
  vm.createContext(ctx);
  vm.runInContext("var view='financial';" + src.slice(i, j) + ';this.go=go;', ctx);
  return { ctx, gulir };
}

test('pindah menu kembali ke atas halaman', () => {
  const { ctx, gulir } = mesin();
  ctx.go('risk');
  assert.deepEqual(gulir, [0]);
});

test('memilih menu yang sama tidak menggeser halaman', () => {
  const { ctx, gulir } = mesin();
  ctx.go('financial');
  assert.deepEqual(gulir, []);
  assert.equal(ctx.window.scrollY, 3000);
});
