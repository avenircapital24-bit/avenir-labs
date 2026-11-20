/**
 * Shared formatting and normalization helpers for Ownership Intelligence V2.
 */

export const OI_COLORS = {
  green: '#35D68F',
  red: '#F2596E',
  amber: '#E9B44C',
  blue: '#4EA8C9',
  muted: '#5A7268',
  text: '#E6EFE9',
  line: '#1D2E26',
  wheel: ['#35D68F', '#4EA8C9', '#9b6cff', '#E9B44C', '#2dd4bf', '#F2596E', '#8fa39b'],
};

export const INST_CLASSES = [
  'BANK', 'PRIVATE BANK', 'TRUSTEE BANK', 'CENTRAL BANK',
  'MUTUAL FUNDS (MF)', 'SECURITIES COMPANY (SC)', 'PENSION FUNDS (PF)',
  'INSURANCE (IS)', 'FINANCIAL INSTITUTIONAL (IB)',
  'INVESTMENT MANAGER', 'INVESTMENT ADVISORS', 'EXCHANGE TRADED FUNDS',
  'HEDGE FUND', 'PRIVATE EQUITY', 'VENTURE CAPITAL', 'SOVEREIGN WEALTH FUND',
  'BROKERAGE FIRMS', 'INVESTMENT FUND SELLING AGENT',
];

export function isInstitutionalClass(cls) {
  const normalized = String(cls || '')
    .trim()
    .replace(/^(Local|Foreign)_/i, '')
    .trim()
    .toUpperCase();
  return INST_CLASSES.includes(normalized);
}

export function fmtNum(v, decimals = 0) {
  if (v == null || isNaN(v)) return '—';
  return Number(v).toLocaleString('id-ID', {
    minimumFractionDigits: decimals,
    maximumFractionDigits: decimals,
  });
}

export function fmtPct(v, decimals = 2) {
  if (v == null || isNaN(v)) return '—';
  return `${Number(v).toFixed(decimals)}%`;
}

export function fmtDeltaPct(v) {
  if (v == null || isNaN(v)) return '—';
  const n = Number(v);
  return `${n > 0 ? '+' : ''}${n.toFixed(2)}%`;
}

export function fmtDeltaPp(v) {
  if (v == null || isNaN(v)) return '—';
  const n = Number(v);
  return `${n > 0 ? '+' : ''}${n.toFixed(2)} pp`;
}

export function fmtSharesShort(v) {
  if (v == null || isNaN(v)) return '—';
  const n = Number(v);
  const a = Math.abs(n);
  const sign = n < 0 ? '−' : '';
  if (a >= 1e12) return `${sign}${(a / 1e12).toFixed(2).replace('.', ',')}T`;
  if (a >= 1e9) return `${sign}${(a / 1e9).toFixed(2).replace('.', ',')}M`;
  if (a >= 1e6) return `${sign}${(a / 1e6).toFixed(2).replace('.', ',')}jt`;
  if (a >= 1e3) return `${sign}${(a / 1e3).toFixed(1).replace('.', ',')}rb`;
  return `${sign}${fmtNum(a)}`;
}

export function fmtRupiahShort(v) {
  if (v == null || isNaN(v)) return '—';
  const a = Math.abs(Number(v));
  if (a >= 1e12) return `Rp${(a / 1e12).toFixed(2).replace('.', ',')} T`;
  if (a >= 1e9) return `Rp${(a / 1e9).toFixed(2).replace('.', ',')} M`;
  if (a >= 1e6) return `Rp${(a / 1e6).toFixed(2).replace('.', ',')} jt`;
  return `Rp${fmtNum(Math.round(a))}`;
}

export function truncateText(t, n = 36) {
  const s = String(t || '');
  return s.length > n ? `${s.slice(0, n - 1)}…` : s;
}

export function normalizeInvestorName(t) {
  return String(t || '')
    .toUpperCase()
    .replace(/[.,]/g, ' ')
    .replace(/\b(PT|TBK|PERSERO)\b/g, ' ')
    .replace(/\s+/g, ' ')
    .trim();
}

const BULAN_MAP = {
  JAN: '01', JANUARI: '01', JANUARY: '01',
  FEB: '02', FEBRUARI: '02', FEBRUARY: '02',
  MAR: '03', MARET: '03', MARCH: '03',
  APR: '04', APRIL: '04',
  MAY: '05', MEI: '05',
  JUN: '06', JUNI: '06', JUNE: '06',
  JUL: '07', JULI: '07', JULY: '07',
  AUG: '08', AGU: '08', AGUSTUS: '08', AUGUST: '08',
  SEP: '09', SEPT: '09', SEPTEMBER: '09',
  OCT: '10', OKT: '10', OKTOBER: '10', OCTOBER: '10',
  NOV: '11', NOVEMBER: '11',
  DEC: '12', DES: '12', DESEMBER: '12', DECEMBER: '12',
};
const BULAN_NAMES = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

export function parseDateSortable(t) {
  const s = String(t || '').trim();
  const parts = s.includes('-') ? s.split('-') : s.split(/\s+/);
  if (parts.length === 3 && BULAN_MAP[parts[1]?.toUpperCase()]) {
    const dd = parts[0].padStart(2, '0');
    const bl = BULAN_MAP[parts[1].toUpperCase()];
    const yyyy = parts[2];
    return {
      urut: Number(`${yyyy}${bl}${dd}`),
      label: `${Number(dd)} ${BULAN_NAMES[Number(bl) - 1]} ${yyyy.slice(2)}`,
    };
  }
  if (parts.length === 3 && parts[0].length === 4) {
    return {
      urut: Number(`${parts[0]}${parts[1]}${parts[2]}`),
      label: `${Number(parts[2])} ${BULAN_NAMES[Number(parts[1]) - 1] || parts[1]} ${parts[0].slice(2)}`,
    };
  }
  return { urut: 0, label: s || '—' };
}

export function computeNakamoto50(pctsDescending) {
  let sum = 0;
  let count = 0;
  for (let i = 0; i < pctsDescending.length; i++) {
    sum += pctsDescending[i];
    count++;
    if (sum >= 50) return count;
  }
  return 0;
}

export function getControlLabel(top1, nak) {
  if (top1 >= 50) return 'Kendali mayoritas tunggal';
  if (nak >= 2 && nak <= 3) return 'Kendali koalisi';
  if (top1 >= 25) return 'Minoritas dominan';
  return 'Tersebar';
}

