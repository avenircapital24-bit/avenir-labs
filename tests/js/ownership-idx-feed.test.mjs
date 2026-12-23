import assert from 'node:assert/strict';
import { test } from 'node:test';
import { idxTransactionKey, isValidIdxTransaction } from '../../resources/js/Composables/ownershipIdxFeed.js';

test('rejects LSIP-like row with missing or placeholder holder', () => {
  for (const investor of [null, '', 'null', 'Pengendali / Direksi']) {
    assert.equal(isValidIdxTransaction({ investor, prevShares: 100, latestShares: 1e12 }, 999999999900), false);
  }
});

test('rejects SQMI-like mismatch and accepts matching position and nominal', () => {
  const row = { investor: 'Example Investor', prevShares: 2445341129, latestShares: 2489183129, avgPrice: 53, totalValue: 232362600 };
  assert.equal(isValidIdxTransaction(row, 43842000), false);
  assert.equal(isValidIdxTransaction({ ...row, latestShares: 2449725329 }, 4384200), true);
  assert.equal(isValidIdxTransaction({ ...row, latestShares: 2449725329 }, -4384200), false);
});

test('history and core copies with same PDF share identity despite differing dates', () => {
  const row = { investor: 'Example Investor', pdfUrl: '/storage/idx_pdfs/report.pdf' };
  assert.equal(idxTransactionKey('TEST', row, '2026-12-15', 100), idxTransactionKey('TEST', row, '2026-12-21', 100));
});