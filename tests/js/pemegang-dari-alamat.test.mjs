import test from 'node:test';
import assert from 'node:assert/strict';
import { bacaAlamat, kunciPemegang, namaPolos } from '../../resources/js/Composables/pemegangDariAlamat.mjs';

// Nama pemegang di Profil Terminal membuka pemegang itu di Ownership Intelligence.
const data = {
  entities: {
    'E:AKRA': { label: 'AKR Corporindo Tbk' }, 'E:ADRO': { label: 'Alamtri Resources Indonesia Tbk' },
    'I:PT ARTHAKENCANA RAYATAMA': { label: 'Pt Arthakencana Rayatama' }, 'I:JONI A': { label: 'Joni' }, 'I:JONI B': { label: 'Joni' }, 'I:GOVERNMENT OF NORWAY': { label: 'Government Of Norway' },
  },
  edges: [
    { from: 'I:PT ARTHAKENCANA RAYATAMA', to: 'E:AKRA', investor: 'Pt Arthakencana Rayatama' },
    { from: 'E:ADRO', to: 'E:AADI', investor: 'Alamtri Resources Indonesia Tbk', investor_raw: 'ALAMTRI RESOURCES INDONESIA TBK PT' },
    { from: 'I:JONI A', to: 'E:AIMS', investor: 'Joni' },
  ],
};

test('nama cocok walau titik, spasi, dan letak PT-nya beda', () => {
  for (const n of ['ARTHAKENCANA RAYATAMA PT', 'PT. ARTHAKENCANA RAYATAMA', 'Artha Kencana Rayatama, PT']) assert.equal(kunciPemegang(data, n, 'AKRA'), 'I:PT ARTHAKENCANA RAYATAMA', n);
  assert.equal(kunciPemegang(data, 'PT Alamtri Resources Indonesia Tbk', 'AADI'), 'E:ADRO');
  assert.equal(kunciPemegang(data, 'GOVERNMENT OF NORWAY', 'AKRA'), 'I:GOVERNMENT OF NORWAY', 'sudah tidak memegang emiten ini');
});

test('nama yang cuma mirip, tidak ada, atau dimiliki dua orang tidak dipilihkan', () => {
  assert.equal(kunciPemegang(data, 'ARTHAKENCANA', 'AKRA'), null);
  assert.equal(kunciPemegang(data, 'TIDAK ADA', 'AKRA'), null);
  assert.equal(kunciPemegang(data, 'Joni', 'AKRA'), null);
  assert.equal(kunciPemegang(data, 'Joni', 'AIMS'), 'I:JONI A', 'emitennya memastikan yang mana');
  assert.equal(kunciPemegang(data, 'PT', 'AKRA'), null);
  assert.equal(kunciPemegang({}, 'Joni', 'AIMS'), null);
  assert.equal(namaPolos('PT. A & B (Persero) Tbk'), 'A&B');
});

test('isi alamat dibatasi: kode emiten hanya huruf dan angka, nama hanya teks', () => {
  assert.deepEqual(bacaAlamat('?pemegang=Pt+A%26B&emiten=akra'), { nama: 'Pt A&B', emiten: 'AKRA' });
  assert.deepEqual(bacaAlamat('?emiten=%3Cb%3E'), { nama: '', emiten: '' });
  assert.equal(bacaAlamat('?pemegang=' + 'x'.repeat(999)).nama.length, 200);
  assert.deepEqual(bacaAlamat(''), { nama: '', emiten: '' });
});
