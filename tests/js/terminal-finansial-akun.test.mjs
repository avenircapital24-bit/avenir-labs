import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';
import { satuan } from '../../resources/js/terminal/satuan.mjs';

// Menu Finansial menampilkan semua akun sejak dibuka, dan judul tidak diberi angka yang tidak ada di laporannya.
const src = fs.readFileSync(new URL('../../resources/js/Pages/AvenirTerminal/Partials/TabFs.vue', import.meta.url), 'utf8');
const potong = (awal, akhir) => {
  const i = src.indexOf(awal), j = src.indexOf(akhir, i);
  assert.ok(i >= 0 && j > i, `Penanda tidak ada: ${awal}`);
  return src.slice(i, j);
};
const b = (k, nama, induk, lvl, nilai, lain = {}) => ({ k, nama, induk, lvl, nilai: [nilai], peran: 'DETAIL', ...lain });
const contoh = [
  b('aset', 'Aset', null, 0, 300, { peran: 'HEADING', dihitung: 'jumlah' }),
  b('piutang', 'Piutang usaha', 'aset', 1, 100, { peran: 'HEADING', dihitung: 'rincian' }),
  b('piutang_rinci', 'Piutang rinci', 'piutang', 2, 100, { peran: 'HEADING', dihitung: 'rincian' }),
  b('ketiga', 'Piutang usaha pihak ketiga', 'piutang_rinci', 3, 60),
  b('berelasi', 'Piutang usaha pihak berelasi', 'piutang_rinci', 3, 40),
  b('oci', 'Pendapatan komprehensif lainnya, setelah pajak', null, 0, 5, { peran: 'HEADING', dihitung: 'rincian' }),
  b('revaluasi', 'Hasil revaluasi aset tetap', 'oci', 1, 5),
  b('beban', 'Beban bunga', null, 0, 7, { kurang: true }),
];
function menu() {
  const ref = value => ({ value }), computed = f => ({ get value() { return f(); } });
  const x = vm.createContext({ ref, computed, satuan, Math, Map, Set, jenis: ref('balance'), cari: ref(''), lipat: ref({}), laporan: ref({ baris: contoh }), mode: ref('currency'), uangTampil: ref('IDR'), pembagi: ref([]) });
  vm.runInContext(`${potong('const punyaAnak', '// ---- angka ----')}\n${potong('const perSaham', '/** Pembagi tampilan persen')}\n${potong('const uang = v', 'const merah')}\nthis.m = { baris, isi, lipatSatu, lipatSemua, semuaTerbuka };`, x);
  return x.m;
}
const akun = k => contoh.find(r => r.k === k);

test('semua akun terlihat begitu menu dibuka, urut seperti laporannya', () => {
  const m = menu();
  assert.deepEqual([...m.baris.value.map(r => r.k)], contoh.map(r => r.k));
  assert.equal(m.semuaTerbuka.value, true);
});

test('judul baru diberi jumlah saat rinciannya ditutup', () => {
  const m = menu();
  for (const k of ['aset', 'piutang', 'oci']) assert.equal(m.isi(akun(k), 0), '', k);
  m.lipatSatu(akun('piutang'));
  assert.equal(m.isi(akun('piutang'), 0), '100');
  assert.deepEqual([...m.baris.value.map(r => r.k)], ['aset', 'piutang', 'oci', 'revaluasi', 'beban']);
  m.lipatSatu(akun('piutang'));
  assert.equal(m.baris.value.length, contoh.length);
});

test('akun tetap memakai angkanya sendiri, pengurang ditulis dalam kurung', () => {
  const m = menu();
  assert.equal(m.isi(akun('ketiga'), 0), '60');
  assert.equal(m.isi(akun('beban'), 0), '(7)');
});
