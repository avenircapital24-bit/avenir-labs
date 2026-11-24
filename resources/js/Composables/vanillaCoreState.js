// Central Core State & Helper Functions for Ownership Intelligence

export function cleanCorpName(s) {
  if (!s) return '';
  let str = String(s).toUpperCase();
  str = str.replace(/\((PERSERO|PERSEROAN TERBATAS|PERSEROAN)\)/gi, ' ');
  str = str.replace(/,?\s*\b(PT|TBK|PERSERO|LTD|PTE|INC|CORP|HOLDINGS|HOLDING)\b\.?/gi, ' ');
  str = str.replace(/[^A-Z0-9\s]/g, ' ');
  return str.replace(/\s+/g, ' ').trim();
}

export const KNOWN_STOCK_ALIASES = {
  'BANK CENTRAL ASIA': 'BBCA',
  'BCA': 'BBCA',
  'BANK RAKYAT INDONESIA': 'BBRI',
  'BRI': 'BBRI',
  'BANK MANDIRI': 'BMRI',
  'MANDIRI': 'BMRI',
  'BANK NEGARA INDONESIA': 'BBNI',
  'BNI': 'BBNI',
  'BANK BTPN': 'BTPN',
  'BANK TABUNGAN PENSIUNAN NASIONAL': 'BTPN',
  'BANK BTPN SYARIAH': 'BTPS',
  'BTPN SYARIAH': 'BTPS',
  'BANK CIMB NIAGA': 'BNGA',
  'CIMB NIAGA': 'BNGA',
  'BANK PERMATA': 'BNLI',
  'BANK DANAMON': 'BDMN',
  'TELKOM INDONESIA': 'TLKM',
  'TELEKOMUNIKASI INDONESIA': 'TLKM',
  'ASTRA INTERNATIONAL': 'ASII',
  'PT ASTRA INTERNATIONAL': 'ASII',
  'BARITO PACIFIC': 'BRPT',
  'PT BARITO PACIFIC': 'BRPT',
  'BARITO PACIFIC TBK': 'BRPT',
  'PT BARITO PACIFIC TBK': 'BRPT',
  'BARITO RENEWABLES': 'BREN',
  'BARITO RENEWABLES ENERGY': 'BREN',
  'PT BARITO RENEWABLES ENERGY TBK': 'BREN',
  'CHANDRA ASRI': 'TPIA',
  'CHANDRA ASRI PACIFIC': 'TPIA',
  'PT CHANDRA ASRI PACIFIC TBK': 'TPIA',
  'PETRINDO JAYA KREASI': 'CUAN',
  'PT PETRINDO JAYA KREASI TBK': 'CUAN',
  'PETROSEA': 'PTRO',
  'PT PETROSEA TBK': 'PTRO',
  'SARATOGA INVESTAMA SEDAYA': 'SRTG',
  'PT SARATOGA INVESTAMA SEDAYA': 'SRTG',
  'SARATOGA INVESTAMA': 'SRTG',
  'MEDCO ENERGI INTERNASIONAL': 'MEDC',
  'PT MEDCO ENERGI INTERNASIONAL TBK': 'MEDC',
  'AMMAN MINERAL INTERNASIONAL': 'AMMN',
  'PT AMMAN MINERAL INTERNASIONAL TBK': 'AMMN',
  'INDOFOOD SUKSES MAKMUR': 'INDF',
  'INDOFOOD CBP': 'ICBP',
  'UNILEVER INDONESIA': 'UNVR',
  'ADARO ENERGY': 'ADRO',
  'ADARO ENERGY INDONESIA': 'ADRO',
  'SEMEN INDONESIA': 'SMGR',
  'JASA MARGA': 'JSMR',
  'MNC ASIA HOLDING': 'BHIT',
  'PT MNC ASIA HOLDING TBK': 'BHIT',
  'MNC ASIA': 'BHIT',
  'MNC INVESTAMA': 'BHIT',
  'GLOBAL MEDIACOM': 'BMTR',
  'PT GLOBAL MEDIACOM TBK': 'BMTR',
  'MNC VISION NETWORKS': 'IPTV',
  'MNC DIGITAL ENTERTAINMENT': 'MSIN',
  'MEDIA NUSANTARA CITRA': 'MNCN',
  'PT MEDIA NUSANTARA CITRA TBK': 'MNCN',
  'MNC LAND': 'KPIG',
  'PT MNC LAND TBK': 'KPIG',
  'MNC KAPITAL INDONESIA': 'BCAP',
  'PT MNC KAPITAL INDONESIA TBK': 'BCAP',
  'MNC BANK': 'BABP'
};

export function fmtPct(x) {
  return (x == null || isNaN(x)) ? '-' : `${(+x).toFixed(2)}%`;
}

export function fmtShares(n) {
  n = +n || 0;
  const s = n < 0 ? '-' : '';
  n = Math.abs(n);
  if (n >= 1e12) return s + (n / 1e12).toFixed(2) + 'T';
  if (n >= 1e9) return s + (n / 1e9).toFixed(2) + 'B';
  if (n >= 1e6) return s + (n / 1e6).toFixed(2) + 'M';
  if (n >= 1e3) return s + (n / 1e3).toFixed(1) + 'K';
  return s + Math.round(n).toLocaleString('id-ID');
}

export function shortLabel(s, n = 24) {
  s = s || '';
  return s.length > n ? s.slice(0, n - 1) + '…' : s;
}

export function monthLabel(d) {
  if (!d) return '—';
  const MN = { '01': 'Jan', '02': 'Feb', '03': 'Mar', '04': 'Apr', '05': 'Mei', '06': 'Jun', '07': 'Juli', '08': 'Agu', '09': 'Sep', '10': 'Okt', '11': 'Nov', '12': 'Des' };
  const m = String(d).match(/(\d{4})-(\d{2})-(\d{2})/);
  return m ? `${MN[m[2]] || m[2]} ${m[1]}` : d;
}

export function shortMonthLabel(s) {
  if (!s) return '—';
  const m = String(s).match(/^(\d{4})-(\d{2})/);
  if (!m) return s;
  const MN = { '01': 'Jan', '02': 'Feb', '03': 'Mar', '04': 'Apr', '05': 'Mei', '06': 'Jun', '07': 'Jul', '08': 'Agu', '09': 'Sep', '10': 'Okt', '11': 'Nov', '12': 'Des' };
  const yr = m[1].slice(-2);
  return `${MN[m[2]] || m[2]} '${yr}`;
}
