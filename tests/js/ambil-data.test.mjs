import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import { ambilTeks, PESAN_LAMA } from '../../resources/js/Composables/ambilData.mjs';

// Halaman Ownership dulu memuat selamanya kalau server diam, karena permintaannya tidak punya batas waktu.
const jawab = (potongan, { jeda = 0, macet = false } = {}) => async (url, { signal }) => ({
  ok: true, status: 200,
  body: new ReadableStream({
    async start(c) {
      signal.addEventListener('abort', () => c.error(new DOMException('batal', 'AbortError')));
      for (const p of potongan) { await new Promise(r => setTimeout(r, jeda)); if (signal.aborted) return; c.enqueue(new TextEncoder().encode(p)); }
      if (!macet) c.close();
    },
  }),
});
const dengan = async (f, kerja) => { const asli = globalThis.fetch; globalThis.fetch = f; try { return await kerja(); } finally { globalThis.fetch = asli; } };

test('server yang diam atau berhenti di tengah dihentikan dengan pesan yang jelas', async () => {
  const diam = (url, { signal }) => new Promise((_, tolak) => signal.addEventListener('abort', () => tolak(new DOMException('batal', 'AbortError'))));
  await dengan(diam, () => assert.rejects(ambilTeks('/x', { diam: 30 }), { message: PESAN_LAMA }));
  await dengan(jawab(['{"a":'], { macet: true }), () => assert.rejects(ambilTeks('/x', { diam: 30 }), { message: PESAN_LAMA }));
});

test('unduhan pelan yang masih mengalir tidak diputus', async () => {
  assert.equal(await dengan(jawab(['{"a"', ':1', ',"b"', ':2', '}'], { jeda: 25 }), () => ambilTeks('/x', { diam: 60 })), '{"a":1,"b":2}');
});

test('jawaban gagal dan koneksi putus punya pesannya sendiri', async () => {
  await dengan(async () => ({ ok: false, status: 503 }), () => assert.rejects(ambilTeks('/x'), /kode 503/));
  await dengan(async () => { throw new TypeError('Failed to fetch'); }, () => assert.rejects(ambilTeks('/x'), /Tidak bisa terhubung/));
});

test('saat gagal layar pemuat tidak ditutup, supaya pesan dan Coba Lagi terlihat', () => {
  const src = fs.readFileSync(new URL('../../resources/js/Composables/useOwnershipLogic.js', import.meta.url), 'utf8');
  const muat = src.slice(src.indexOf('export async function loadOwnershipData'), src.indexOf('// Graph Traversal'));
  assert.doesNotMatch(muat, /dataLoaded\.value = true/);
  assert.doesNotMatch(src, /(?<![\w.])fetch\(/, 'semua permintaan punya batas waktu');
});
