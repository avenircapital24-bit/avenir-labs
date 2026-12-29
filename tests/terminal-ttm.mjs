// TTM hanya dari empat kuartal berurutan. Jalankan: node tests/terminal-ttm.mjs
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
const kode = readFileSync(new URL('../resources/js/terminal/avenir-terminal-engine.js', import.meta.url), 'utf8');
const awal = kode.indexOf('function nomorKuartal('), akhir = kode.indexOf('function getOrBuildFinData(', awal);
const y0 = kode.indexOf('function setahunLalu('), y1 = kode.indexOf('const finLast=', y0), f0 = kode.indexOf('function fnYoY('), f1 = kode.indexOf('function drawFundAnalysis(', f0);
const { nomorKuartal, ttmPada, ttmSum, tanpaTaksiran, ebitdaTaksiran, calcYoYSeries, fnYoY, fnQoQ } = new Function(kode.slice(awal, akhir) + kode.slice(y0, y1) + kode.slice(f0, f1)
  + ';return { nomorKuartal, ttmPada, ttmSum, tanpaTaksiran, ebitdaTaksiran, calcYoYSeries, fnYoY, fnQoQ };')();

const lengkap = { labels: ['25 Q1', '25 Q2', '25 Q3', '25 Q4', '26 Q1'] }, bolong = { labels: ['25 Q1', '25 Q2', '25 Q3', '25 Q4', '26 Q2'] };
assert.equal(nomorKuartal(lengkap, 0), 101); assert.equal(nomorKuartal({ labels: ['1Q26'] }, 0), 105); assert.equal(nomorKuartal({ labels: ['Q4 2025'] }, 0), 104);
assert.deepEqual(['2024 Q1', '24 Q4', '4Q24', '2021 Q2'].map(l => nomorKuartal({ labels: [l] }, 0)), [97, 100, 100, 86], 'angka tahun tidak terbaca sebagai kuartal');
assert.equal(nomorKuartal({ periods: ['2025-12-31'] }, 0), 104); assert.equal(nomorKuartal({ labels: ['FY 25'] }, 0), null);
assert.deepEqual(ttmSum([1, 2, 3, 4, 5], lengkap), [null, null, null, 10, 14]);
assert.deepEqual(ttmSum([1, 2, 3, 4, 5], bolong), [null, null, null, 10, null], 'kuartal yang hilang tidak diganti kuartal lebih lama');
assert.deepEqual(ttmSum([1, null, 3, 4, 5], lengkap), [null, null, null, null, null]);
assert.equal(ttmPada(bolong, [1, 2, 3, 4, 5], 4, [null, null, null, 10, 13]), 13, 'nilai TTM dari server tetap dipakai');
assert.equal(ttmPada(lengkap, [1, 2, 3, 4, 5], 2, [4, 6, 8, 10, 14]), null, 'taksiran setahun tiga kuartal pertama tidak dipakai');
assert.equal(ttmPada({ ...lengkap, ttm_asli: true }, [1, 2, 3, 4, 5], 2, [null, 6, 8, 10, 14]), 8, 'data baru tidak lagi berisi taksiran');

// YoY: kuartal yang sama setahun lalu, tanpa pembanding kosong
assert.deepEqual(calcYoYSeries([10, 2, 3, 4, 15], lengkap), [null, null, null, null, 50]);
assert.deepEqual(calcYoYSeries([10, 20, 3, 4, 30], bolong), [null, null, null, null, 50], '2Q26 dibandingkan dengan 2Q25, bukan 1Q25');
assert.deepEqual(calcYoYSeries([10, null, 3, 4, 30], bolong), [null, null, null, null, null]);
assert.deepEqual(calcYoYSeries([10, 2, 3, 4, 15], lengkap, [12.34, null, null, null, 99]), [12.3, null, null, null, 50], 'YoY server hanya untuk pembanding di luar grafik');
assert.deepEqual(calcYoYSeries([-10, 2, 3, 4, 10], lengkap)[4], 200);
assert.equal(fnYoY([10, 20, 3, 4, 30], 4, bolong), 50); assert.equal(fnQoQ([10, 20, 3, 4, 30], 4, bolong), null); assert.equal(fnQoQ([10, 20, 3, 4, 30], 1, bolong), 100);

// Data lama: rasio yang laba setahunnya belum lengkap dikosongkan, data baru dibiarkan
const lama = tanpaTaksiran({ ...bolong, ni: [1, 2, 3, 4, 5], eps: [4, 6, 8, 10, 20], per: [1, 2, 3, 4, 5], pbv: [1, 1, 1, 1, 1] });
assert.deepEqual([lama.eps, lama.per, lama.pbv], [[null, null, null, 10, null], [null, null, null, 4, null], [1, 1, 1, 1, 1]]);
assert.deepEqual(tanpaTaksiran({ ...lengkap, ttm_asli: true, ni: [1, 2, 3, 4, 5], eps: [4, 6, 8, 10, 20] }).eps, [4, 6, 8, 10, 20]);

// EBITDA: pembagian rata saling meniadakan hanya kalau empat kuartalnya satu tahun buku
const e = { ...lengkap, ebitda_taksiran: [1, 1, 1, 1, null] };
assert.deepEqual([0, 3, 4].map(k => ebitdaTaksiran(e, k)), [1, 1, null]); assert.deepEqual([3, 4].map(k => ebitdaTaksiran(e, k, true)), [null, 1]);
assert.equal(ebitdaTaksiran({ ...lengkap, ebitda_taksiran: [2, null, null, null, null] }, 3, true), 2); assert.equal(ebitdaTaksiran(lengkap, 3), null);

// Keterangan periode di kartu Valuasi
const v0 = kode.indexOf('function ketPeriodeValuasi('), ket = new Function(kode.slice(v0, kode.indexOf('// [ANTI AI-SLOP', v0)) + ';return ketPeriodeValuasi;')();
assert.equal(ket('pe', '2026-09-30', '2026-12-23'), 'P/E terakhir memakai laba 12 bulan s.d. <b>3Q26</b>.');
assert.equal(ket('pe', '2026-06-30', '2026-12-23'), 'P/E terakhir memakai laba 12 bulan s.d. <b>2Q26</b>. Angka 3Q26 belum lengkap di data.');
assert.equal(ket('ps', '2025-12-31', '2026-03-31'), 'P/S terakhir memakai penjualan 12 bulan s.d. <b>4Q25</b>.');
assert.equal(ket('pb', '2025-09-30', '2026-01-02'), 'P/BV terakhir memakai ekuitas <b>3Q25</b>. Angka 4Q25 belum lengkap di data.'); assert.equal(ket('pe', null, '2026-01-02'), '');
console.log('terminal-ttm: lolos');
