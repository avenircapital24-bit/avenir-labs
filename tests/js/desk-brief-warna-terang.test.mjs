// node --test tests/js/desk-brief-warna-terang.test.mjs
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const baca = p => readFileSync(new URL(`../../${p}`, import.meta.url), 'utf8');
// composable mengimpor vue, jadi yang diuji hanya bagian hitungan warnanya
const sumber = baca('resources/js/Composables/useTemaTerang.js');
const { warnaTerang } = new Function(`${sumber.slice(sumber.indexOf('const PADANAN'), sumber.indexOf('/** terang:')).replace('export function', 'function')}; return { warnaTerang };`)();

const cahaya = hex => {
  const [r, g, b] = [1, 3, 5].map(i => parseInt(hex.slice(i, i + 2), 16) / 255)
    .map(v => (v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4));
  return 0.2126 * r + 0.7152 * g + 0.0722 * b;
};
const kontras = (a, b) => { const [x, y] = [cahaya(a), cahaya(b)].sort((p, q) => q - p); return (x + 0.05) / (y + 0.05); };

const panel4 = baca('resources/js/Pages/DeskBrief/Partials/DeskBriefPanel4.vue');
const panel7 = baca('resources/js/Pages/DeskBrief/Partials/DeskBriefPanel7.vue');

test('semua warna seri Desk Brief terbaca di kartu putih', () => {
  const pal = panel7.match(/const PAL = \[(.*?)\]/s)[1].match(/#\w{6}/g);
  const seri = [...pal, '#FFFFFF', '#E5E7EB', '#35D68F', '#F2596E', '#E9B44C', '#4EA8C9', '#B91C1C', '#EF4444', '#F59E0B', '#10B981', '#047857', '#3B82F6', '#60A5FA', '#059669'];
  seri.forEach(w => ['#FFFFFF', '#F0F4F0'].forEach(latar => {
    assert.ok(kontras(warnaTerang(w), latar) >= 4.5, `${w} menjadi ${warnaTerang(w)} di ${latar}`);
  }));
});

test('warna yang tidak dikenali dibiarkan', () => {
  assert.equal(warnaTerang('var(--green)'), 'var(--green)');
  assert.equal(warnaTerang(undefined), undefined);
});

test('garis utama panel 4 dan label panel 7 tidak lagi putih tetap', () => {
  assert.ok(!/color: '#FFFFFF'|return '#FFFFFF'|: \['#FFFFFF', '#35D68F', '#F2596E'\](?!\.map)/.test(panel4));
  assert.ok(!/fillStyle = item\.hl \?/.test(panel7));
});
