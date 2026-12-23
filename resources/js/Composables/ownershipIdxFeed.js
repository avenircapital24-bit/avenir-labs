function finiteNumber(value) {
  if (value == null || String(value).trim() === '') return null;
  const number = Number(value);
  return Number.isFinite(number) ? number : null;
}

export function idxTransactionKey(ticker, row, date, delta) {
  return row.pdfUrl || `${ticker}|${row.investor}|${date}|${delta}`;
}

export function isValidIdxTransaction(row, delta) {
  const holder = String(row.investor ?? '').trim();
  if (!holder || /^(-|—|null|none|pengendali\s*\/\s*direksi|tidak ditampilkan|not displayed)$/i.test(holder)) return false;
  if (!Number.isSafeInteger(delta) || delta === 0) return false;

  const before = finiteNumber(row.prevShares ?? row.sharesPrev);
  const after = finiteNumber(row.latestShares ?? row.sharesNow);
  if ([before, after].some((shares) => shares != null && (!Number.isSafeInteger(shares) || shares < 0))) return false;
  if (before != null && after != null && after - before !== delta) return false;

  const price = finiteNumber(row.avgPrice);
  const value = finiteNumber(row.totalValue);
  if ((row.totalValue != null && (value == null || value < 0)) || (row.avgPrice != null && (price == null || price < 0))) return false;
  // Legacy rows can combine a position delta with a nominal from a different trade quantity.
  // Allow for average price rounded to two decimal places.
  return price == null || price === 0 || value == null ||
    Math.abs(Math.abs(delta) * price - value) <= Math.abs(delta) * 0.005 + 0.01;
}