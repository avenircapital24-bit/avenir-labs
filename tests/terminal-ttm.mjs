// TTM hanya dari empat kuartal berurutan. Jalankan: node tests/terminal-ttm.mjs
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
const kode = readFileSync(new URL('../resources/js/terminal/avenir-terminal-engine.js', import.meta.url), 'utf8');
const awal = kode.indexOf('function nomorKuartal('), akhir = kode.indexOf('function getOrBuildFinData(', awal);
const { nomorKuartal, ttmPada, ttmSum } = new Function(kode.slice(awal, akhir) + ';return { nomorKuartal, ttmPada, ttmSum };')();

const lengkap = { labels: ['25 Q1', '25 Q2', '25 Q3', '25 Q4', '26 Q1'] }, bolong = { labels: ['25 Q1', '25 Q2', '25 Q3', '25 Q4', '26 Q2'] };
assert.equal(nomorKuartal(lengkap, 0), 101); assert.equal(nomorKuartal({ labels: ['1Q26'] }, 0), 105); assert.equal(nomorKuartal({ labels: ['Q4 2025'] }, 0), 104);
assert.deepEqual(['2024 Q1', '24 Q4', '4Q24', '2021 Q2'].map(l => nomorKuartal({ labels: [l] }, 0)), [97, 100, 100, 86], 'angka tahun tidak terbaca sebagai kuartal');
assert.equal(nomorKuartal({ periods: ['2025-12-31'] }, 0), 104); assert.equal(nomorKuartal({ labels: ['FY 25'] }, 0), null);
assert.deepEqual(ttmSum([1, 2, 3, 4, 5], lengkap), [null, null, null, 10, 14]);
assert.deepEqual(ttmSum([1, 2, 3, 4, 5], bolong), [null, null, null, 10, null], 'kuartal yang hilang tidak diganti kuartal lebih lama');
assert.deepEqual(ttmSum([1, null, 3, 4, 5], lengkap), [null, null, null, null, null]);
assert.equal(ttmPada(bolong, [1, 2, 3, 4, 5], 4, [null, null, null, 10, 13]), 13, 'nilai TTM dari server tetap dipakai');
assert.equal(ttmPada(lengkap, [1, 2, 3, 4, 5], 2, [4, 6, 8, 10, 14]), null, 'taksiran setahun tiga kuartal pertama tidak dipakai');
console.log('terminal-ttm: lolos');
