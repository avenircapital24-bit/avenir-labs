import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const isi = readFileSync(new URL('../../resources/js/terminal/avenir-terminal-engine.js', import.meta.url), 'utf8');
const css = readFileSync(new URL('../../public/css/avenir-terminal-rapi.css', import.meta.url), 'utf8');
const ambil = (awal, akhir) => { const a = isi.indexOf(awal), b = isi.indexOf(akhir, a); assert.ok(a >= 0 && b > a, awal); return isi.slice(a, b); };

function siapkan(grafik) {
  const dok = { documentElement: { dataset: { theme: 'dark' } } }, kejadian = [], antre = [];
  const win = { innerHeight: 800, dispatchEvent: e => kejadian.push(e.type) };
  const f = new Function('document', 'window', 'Chart', 'requestAnimationFrame', 'Event',
    ambil('function getTerminalChartTheme()', "if (typeof document !== 'undefined' && typeof MutationObserver") +
    '; return { getTerminalChartTheme, updateTerminalChartTheme };');
  const m = f(dok, win, { instances: grafik }, k => antre.push(k), class { constructor(t) { this.type = t; } });
  return { ...m, dok, kejadian, jalan: () => { while (antre.length) antre.shift()(); } };
}
const buat = (m, top) => {
  const t = m.getTerminalChartTheme(), titik = [{ x: 1, warna: t.muted }];
  return { ctx: {}, cat: 0, update() { this.cat++; }, canvas: { getBoundingClientRect: () => ({ width: 300, top, bottom: top + 200 }) },
    config: { options: { scales: { x: { ticks: { color: t.muted }, grid: { color: t.grid }, min: 5 } }, plugins: { tooltip: { backgroundColor: t.tag, bodyColor: t.text } } },
      data: { datasets: [{ data: titik, borderColor: t.utama, backgroundColor: ['#22c98d', t.muted] }] } } };
};

test('ganti tema menukar semua warna grafik tanpa menyentuh data, dan kembali persis', () => {
  const g = {}, m = siapkan(g); g.a = buat(m, 100); g.b = buat(m, 5000);
  const awal = JSON.stringify(g.a.config);
  m.dok.documentElement.dataset.theme = 'light'; m.updateTerminalChartTheme();
  const t = m.getTerminalChartTheme(), c = g.a.config;
  assert.equal(c.options.scales.x.ticks.color, t.muted); assert.equal(c.options.scales.x.grid.color, t.grid);
  assert.equal(c.options.plugins.tooltip.backgroundColor, t.tag); assert.equal(c.data.datasets[0].borderColor, t.utama);
  assert.deepEqual(c.data.datasets[0].backgroundColor, ['#22c98d', t.muted]);
  assert.equal(c.data.datasets[0].data[0].warna, '#97AEA1', 'isi data tidak disentuh'); assert.equal(c.options.scales.x.min, 5);
  assert.equal(g.a.cat, 1, 'yang terlihat dicat saat itu juga'); assert.equal(g.b.cat, 0, 'yang di luar layar menyusul');
  m.jalan(); assert.equal(g.b.cat, 1);
  m.dok.documentElement.dataset.theme = 'dark'; m.updateTerminalChartTheme(); m.jalan();
  assert.equal(JSON.stringify(g.a.config), awal);
});

test('ganti tema tidak membangun ulang menu Fundamental', () => {
  assert.match(isi, /addEventListener\('resize',\(\)=>\{if\(!_gantiTema&&view==='financial'&&active\)renderFinancial\(\);\}\)/);
});

test('warna Sankey dan tabel lewat variabel yang punya nilai terang dan gelap', () => {
  const gelap = css.match(/html\s*\{[^}]*--sk-utama[^}]*\}/)[0], terang = css.match(/html\[data-theme="light"\]\s*\{[^}]*--sk-utama[^}]*\}/)[0];
  const dipakai = new Set([...isi.matchAll(/var\((--(?:sk|warna)-[a-z-]+)\)/g)].map(x => x[1]));
  assert.ok(dipakai.size > 8);
  for (const v of dipakai) { assert.ok(gelap.includes(v + ':'), v + ' gelap'); assert.ok(terang.includes(v + ':'), v + ' terang'); }
  assert.doesNotMatch(isi, /style="[^"]*color:\$\{C\.mut\}/);
});
