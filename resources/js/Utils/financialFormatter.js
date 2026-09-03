/**
 * Financial Number & Percentage Formatting Utilities
 * Custom tailored for Stock Analysis & Equity Research Dashboard (IDX standard)
 */

/**
 * Format raw financial values into readable Indonesian financial notation (T, M, Jt).
 * @param {number|string} val - Financial value (assumed in Miliar IDR by default, or raw IDR)
 * @param {string} unit - 'miliar' | 'billion' | 'raw'
 * @returns {string} Formatted string like "2,07T", "2,43T", "950 M"
 */
export function formatFinancialValue(val, unit = 'miliar') {
  if (val === null || val === undefined || isNaN(val) || val === '') return '—';
  
  const num = Number(val);
  const absNum = Math.abs(num);
  const sign = num < 0 ? '-' : '';

  if (unit === 'miliar' || unit === 'billion') {
    if (absNum >= 1000) {
      const trillions = absNum / 1000;
      return `${sign}${trillions.toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}T`;
    } else if (absNum >= 1) {
      const decimals = absNum % 1 === 0 ? 0 : 2;
      return `${sign}${absNum.toLocaleString('id-ID', { minimumFractionDigits: decimals, maximumFractionDigits: 2 })} M`;
    } else if (absNum > 0) {
      const millions = absNum * 1000;
      return `${sign}${millions.toLocaleString('id-ID', { minimumFractionDigits: 0, maximumFractionDigits: 1 })} Jt`;
    }
    return '0 M';
  }

  // Generic raw IDR formatting
  if (absNum >= 1e12) {
    return `${sign}${(absNum / 1e12).toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}T`;
  } else if (absNum >= 1e9) {
    return `${sign}${(absNum / 1e9).toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} M`;
  } else if (absNum >= 1e6) {
    return `${sign}${(absNum / 1e6).toLocaleString('id-ID', { minimumFractionDigits: 1, maximumFractionDigits: 1 })} Jt`;
  }

  return `${sign}${absNum.toLocaleString('id-ID', { maximumFractionDigits: 2 })}`;
}

/**
 * Format YoY percentage change with positive/negative sign.
 * @param {number|string} val - Percentage value
 * @returns {string} Formatted string like "+12.5%", "-90.9%"
 */
export function formatPercentage(val) {
  if (val === null || val === undefined || isNaN(val) || val === '') return '—';
  const num = Number(val);
  if (num === 0) return '0.0%';
  const sign = num > 0 ? '+' : '';
  return `${sign}${num.toFixed(1)}%`;
}

/**
 * Format quarter and year into short display string (e.g. 26 Q1)
 * @param {string|number} period - 'Q1', 'Q2', 'Q3', 'Q4' or year quarter string
 * @param {number} year - 2026 or 26
 * @returns {string} e.g. "26 Q1"
 */
export function formatPeriodLabel(period, year) {
  if (!period && !year) return '—';
  const yr = String(year || '').slice(-2);
  const qtr = String(period || '').toUpperCase();
  return `${yr} ${qtr}`.trim();
}
