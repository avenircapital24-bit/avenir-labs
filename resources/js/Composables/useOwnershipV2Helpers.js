/**
 * Shared formatting and normalization helpers for Ownership Intelligence V2.
 */
import PRD_EXTRAS from '@/../data/ownership_prd_extras.json';

export const OI_COLORS = {
  green: 'var(--green, var(--status-up, #15803D))',
  red: 'var(--red, var(--status-down, #B91C1C))',
  amber: 'var(--amber, var(--status-warn, #B45309))',
  blue: 'var(--blue, #1769AA)',
  muted: 'var(--muted, var(--brand-muted, #52635A))',
  text: 'var(--ink, var(--brand-ink, #101914))',
  line: 'var(--line, var(--brand-border, #CFDAD3))',
  wheel: [
    'var(--green, var(--status-up, #15803D))',
    'var(--blue, #1769AA)',
    'var(--violet, #6D28D9)',
    'var(--amber, var(--status-warn, #B45309))',
    'var(--teal, #0F766E)',
    'var(--red, var(--status-down, #B91C1C))',
    'var(--muted, var(--brand-muted, #52635A))',
  ],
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
  const numeric = s.match(/^(\d{1,2})[-/](\d{1,2})[-/](\d{4})$/);
  if (numeric) {
    const [, day, month, year] = numeric;
    const d = new Date(Date.UTC(Number(year), Number(month) - 1, Number(day)));
    if (d.getUTCDate() !== Number(day) || d.getUTCMonth() !== Number(month) - 1) return { urut: 0, label: s };
    return parseDateSortable(`${year}-${month.padStart(2, '0')}-${day.padStart(2, '0')}`);
  }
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

/**
 * Filter roster manajemen aktif untuk ticker tertentu sesuai prototype
 */
export function getRosterAktif(tkr, latestDate = '') {
  if (typeof window === 'undefined') return [];
  const data = window.AVENIR_MANAGEMENT_ROSTER || [];
  const target = String(tkr || '').toUpperCase();
  return data.filter((m) => {
    return String(m.ticker || '').toUpperCase() === target
      && (!m.start_date || !latestDate || m.start_date <= latestDate)
      && (!m.end_date || !latestDate || m.end_date >= latestDate)
      && m.verified === true;
  });
}

/**
 * Normalisasi status pengendali
 */
export function jenisPengendali(e) {
  const s = String(e?.controller || '').trim().toUpperCase();
  return s === 'CONTROLLER' ? 'Pengendali'
    : s === 'AFFILIATE OF THE CONTROLLER' ? 'Afiliasi pengendali' : '';
}

/**
 * Koleksi insider komprehensif (KSEI >=1% + Laporan IDX + window.AVENIR_MANAGEMENT_ROSTER)
 */
export function koleksiInsider(tkr, edges = [], idxDisclosures = [], latestDate = '', monthlySatu = []) {
  const target = String(tkr || '').toUpperCase();
  const roster = getRosterAktif(target, latestDate);
  const rosterMap = new Map();

  // Hitung peta saldo sebelumnya dari monthlyData.satu (snapshot bulanan KSEI 1%)
  // Jika tersedia >= 2 snapshot, ambil 2 terakhir untuk pembanding delta
  const prevSatuMap = new Map();
  const latestSatuMap = new Map();
  if (Array.isArray(monthlySatu) && monthlySatu.length >= 2) {
    const sPrev = monthlySatu[monthlySatu.length - 2];
    const sCurr = monthlySatu[monthlySatu.length - 1];
    ((sPrev?.issuers || {})[target] || []).forEach((x) => {
      const k = normalizeInvestorName(x.investor);
      if (k) prevSatuMap.set(k, (prevSatuMap.get(k) || 0) + (Number(x.shares) || 0));
    });
    ((sCurr?.issuers || {})[target] || []).forEach((x) => {
      const k = normalizeInvestorName(x.investor);
      if (k) latestSatuMap.set(k, (latestSatuMap.get(k) || 0) + (Number(x.shares) || 0));
    });
  }

  // 1. Catat dari Laporan IDX
  (idxDisclosures || []).forEach((c) => {
    const pos = String(c.position || '').trim();
    if (!pos || !/\b(direksi|direktur|komisaris|dewan komisaris|president director|vice president director|commissioner|director)\b/i.test(pos)) return;
    const norm = normalizeInvestorName(c.investor);
    if (!norm || rosterMap.has(norm)) return;
    rosterMap.set(norm, {
      name: c.investor,
      role: pos,
      shares: c.latestShares != null ? Number(c.latestShares) : null,
      pct: c.latestPct != null ? Number(c.latestPct) : null,
      source: 'Laporan IDX',
      date: c.date || '',
    });
  });

  // 2. Tambah dari window.AVENIR_MANAGEMENT_ROSTER jika ada
  roster.forEach((m) => {
    const norm = normalizeInvestorName(m.name);
    if (!norm) return;
    if (!rosterMap.has(norm)) {
      rosterMap.set(norm, {
        name: m.name,
        role: m.role || 'Manajemen',
        shares: m.shares != null ? Number(m.shares) : null,
        pct: m.pct != null ? Number(m.pct) : null,
        source: m.source || 'Dokumen resmi - perlu rujukan',
        date: '',
      });
    }
  });

  // 3. Gabungkan KSEI >= 1%
  const byNorm = new Map();
  const out = [];

  (edges || [])
    .filter((e) => String(e.ticker || '').toUpperCase() === target && Number(e.pct || 0) >= 1)
    .forEach((e) => {
      const norm = normalizeInvestorName(e.investor);
      const roleObj = rosterMap.get(norm);
      const status = jenisPengendali(e);

      // Hitung delta: dari edge.delta_shares, atau bandingkan dari 2 snapshot monthlyData.satu
      let delta = e.delta_shares != null ? Number(e.delta_shares) : null;
      if (delta == null && prevSatuMap.size > 0) {
        const curShares = e.shares != null ? Number(e.shares) : (latestSatuMap.get(norm) ?? null);
        if (prevSatuMap.has(norm)) {
          const prevShares = prevSatuMap.get(norm);
          if (curShares != null) delta = curShares - prevShares;
        } else if (curShares != null && latestSatuMap.has(norm)) {
          // Investor baru muncul di snapshot terbaru
          delta = curShares;
        }
      }

      const aksi = delta == null ? '—' : delta > 0 ? 'Buy' : delta < 0 ? 'Sell' : 'Tetap';
      const warna = delta == null ? OI_COLORS.muted : delta > 0 ? OI_COLORS.green : delta < 0 ? OI_COLORS.red : OI_COLORS.muted;
      const item = {
        name: e.investor,
        shares: e.shares != null ? Number(e.shares) : null,
        pct: e.pct != null ? Number(e.pct) : null,
        delta,
        aksi,
        warna,
        classification: e.classification || '—',
        domicile: e.domicile || '',
        status,
        role: roleObj ? roleObj.role : '',
        verifiedRole: !!roleObj,
        source: 'KSEI ≥1%',
        issuer: target,
      };
      byNorm.set(norm, item);
      out.push(item);
    });

  // 4. Masukkan manajemen yang belum masuk KSEI >= 1%
  rosterMap.forEach((m, norm) => {
    if (!byNorm.has(norm)) {
      let delta = null;
      if (prevSatuMap.size > 0 && m.shares != null) {
        if (prevSatuMap.has(norm)) {
          delta = Number(m.shares) - prevSatuMap.get(norm);
        }
      }
      const aksi = delta == null ? '—' : delta > 0 ? 'Buy' : delta < 0 ? 'Sell' : 'Tetap';
      const warna = delta == null ? OI_COLORS.muted : delta > 0 ? OI_COLORS.green : delta < 0 ? OI_COLORS.red : OI_COLORS.muted;

      out.push({
        name: m.name,
        shares: m.shares,
        pct: m.pct,
        delta,
        aksi,
        warna,
        classification: 'Manajemen',
        domicile: '',
        status: '',
        role: m.role,
        verifiedRole: true,
        source: m.source,
        issuer: target,
      });
    }
  });

  return out.sort((a, b) => (b.pct || 0) - (a.pct || 0));
}

/**
 * Menyatukan riwayat kepemilikan historis (KSEI 1% + Laporan IDX + window.AVENIR_MANAGEMENT_HOLDINGS)
 */
export function riwayatPemegang(tkr, investor, satuSeries = [], idxChanges = []) {
  const target = String(tkr || '').toUpperCase();
  const targetNorm = normalizeInvestorName(investor);
  if (!target || !targetNorm) return [];

  const points = (satuSeries || []).map((s) => {
    const rows = ((s.issuers || {})[target] || []).filter(
      (x) => normalizeInvestorName(x.investor) === targetNorm
    );
    const shares = rows.length ? rows.reduce((a, b) => a + (Number(b.shares) || 0), 0) : null;
    const pct = rows.length ? rows.reduce((a, b) => a + (Number(b.pct) || 0), 0) : null;
    return {
      date: String(s.date || ''),
      shares,
      pct,
      observed: rows.length > 0,
      source: rows.length > 0 ? 'KSEI ≥1%' : 'Tidak masuk cakupan ≥1%',
    };
  });

  // Observasi resmi Laporan IDX
  (idxChanges || []).forEach((c) => {
    if (String(c.ticker || '').toUpperCase() !== target) return;
    if (normalizeInvestorName(c.investor) !== targetNorm) return;
    const parsed = parseDateSortable(c.date || '');
    const isoDate = parsed.urut
      ? `${String(parsed.urut).slice(0, 4)}-${String(parsed.urut).slice(4, 6)}-${String(parsed.urut).slice(6, 8)}`
      : String(c.date || '');
    if (!isoDate) return;
    const sh = c.latestShares != null ? Number(c.latestShares) : null;
    const pc = c.latestPct != null ? Number(c.latestPct) : null;
    const obs = sh != null || pc != null;
    const idx = points.findIndex((p) => p.date === isoDate);
    if (idx < 0) {
      points.push({
        date: isoDate,
        shares: sh,
        pct: pc,
        observed: obs,
        source: 'Laporan IDX',
      });
    } else if (!points[idx].observed && obs) {
      points[idx] = { date: isoDate, shares: sh, pct: pc, observed: true, source: 'Laporan IDX' };
    }
  });

  // Observasi tambahan dari window.AVENIR_MANAGEMENT_HOLDINGS jika didefinisikan
  if (typeof window !== 'undefined' && Array.isArray(window.AVENIR_MANAGEMENT_HOLDINGS)) {
    window.AVENIR_MANAGEMENT_HOLDINGS
      .filter((x) => x.verified === true && String(x.ticker || '').toUpperCase() === target && normalizeInvestorName(x.name) === targetNorm)
      .forEach((x) => {
        const isoDate = String(x.as_of || '');
        if (!isoDate) return;
        const sh = x.shares != null ? Number(x.shares) : null;
        const pc = x.pct != null ? Number(x.pct) : null;
        const obs = sh != null || pc != null;
        const idx = points.findIndex((p) => p.date === isoDate);
        if (idx < 0) {
          points.push({
            date: isoDate,
            shares: sh,
            pct: pc,
            observed: obs,
            source: x.source || 'Laporan kepemilikan manajemen',
          });
        } else if (!points[idx].observed && obs) {
          points[idx] = { date: isoDate, shares: sh, pct: pc, observed: true, source: x.source || 'Laporan kepemilikan manajemen' };
        }
      });
  }

  return points.sort((a, b) => String(a.date).localeCompare(String(b.date)));
}

/**
 * Pemetaan alias emiten dan korporasi untuk identifikasi kepemilikan (Holding by Entity)
 */
export const ENTITY_HOLDING_ALIASES = {
  'MNC ASIA HOLDING': 'BHIT',
  'PT MNC ASIA HOLDING TBK': 'BHIT',
  'MNC ASIA': 'BHIT',
  'MNC INVESTAMA': 'BHIT',
  'PT MNC INVESTAMA TBK': 'BHIT',
  'GLOBAL MEDIACOM': 'BMTR',
  'PT GLOBAL MEDIACOM TBK': 'BMTR',
  'MNC VISION NETWORKS': 'IPTV',
  'PT MNC VISION NETWORKS TBK': 'IPTV',
  'MNC DIGITAL ENTERTAINMENT': 'MSIN',
  'PT MNC DIGITAL ENTERTAINMENT TBK': 'MSIN',
  'MEDIA NUSANTARA CITRA': 'MNCN',
  'PT MEDIA NUSANTARA CITRA TBK': 'MNCN',
  'MNC LAND': 'KPIG',
  'PT MNC LAND TBK': 'KPIG',
  'MNC KAPITAL INDONESIA': 'BCAP',
  'PT MNC KAPITAL INDONESIA TBK': 'BCAP',
  'MNC BANK': 'BABP',
  'PT BANK MNC INTERNASIONAL TBK': 'BABP',
  'ASTRA INTERNATIONAL': 'ASII',
  'PT ASTRA INTERNATIONAL': 'ASII',
  'PT ASTRA INTERNATIONAL TBK': 'ASII',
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
  'PT SARATOGA INVESTAMA SEDAYA TBK': 'SRTG',
  'SARATOGA INVESTAMA': 'SRTG',
  'MEDCO ENERGI INTERNASIONAL': 'MEDC',
  'PT MEDCO ENERGI INTERNASIONAL TBK': 'MEDC',
  'AMMAN MINERAL INTERNASIONAL': 'AMMN',
  'PT AMMAN MINERAL INTERNASIONAL TBK': 'AMMN',
  'INDOFOOD SUKSES MAKMUR': 'INDF',
  'PT INDOFOOD SUKSES MAKMUR TBK': 'INDF',
  'INDOFOOD CBP': 'ICBP',
  'INDOFOOD CBP SUKSES MAKMUR': 'ICBP',
  'PT INDOFOOD CBP SUKSES MAKMUR TBK': 'ICBP',
  'UNILEVER INDONESIA': 'UNVR',
  'PT UNILEVER INDONESIA TBK': 'UNVR',
  'ADARO ENERGY': 'ADRO',
  'ADARO ENERGY INDONESIA': 'ADRO',
  'PT ADARO ENERGY INDONESIA TBK': 'ADRO',
  'SEMEN INDONESIA': 'SMGR',
  'PT SEMEN INDONESIA (PERSERO) TBK': 'SMGR',
  'JASA MARGA': 'JSMR',
  'PT JASA MARGA (PERSERO) TBK': 'JSMR',
  'TELKOM INDONESIA': 'TLKM',
  'PT TELKOM INDONESIA (PERSERO) TBK': 'TLKM',
  'TELEKOMUNIKASI INDONESIA': 'TLKM',
  'BANK CENTRAL ASIA': 'BBCA',
  'PT BANK CENTRAL ASIA TBK': 'BBCA',
  'BANK RAKYAT INDONESIA': 'BBRI',
  'PT BANK RAKYAT INDONESIA (PERSERO) TBK': 'BBRI',
  'BANK MANDIRI': 'BMRI',
  'PT BANK MANDIRI (PERSERO) TBK': 'BMRI',
  'BANK NEGARA INDONESIA': 'BBNI',
  'PT BANK NEGARA INDONESIA (PERSERO) TBK': 'BBNI',
  'KALBE FARMA': 'KLBF',
  'PT KALBE FARMA TBK': 'KLBF',
};

/**
 * Mengambil daftar kepemilikan yang dimiliki oleh suatu entitas / emiten di saham lain
 * (Holding by Entity: Misal BHIT memegang saham di BMTR, KPIG, BCAP, MNCN, dll.)
 */
export function getHoldingsByEntity(tickerOrKey, edges = [], entities = {}, masterStocks = {}) {
  if (!tickerOrKey) return [];
  const rawKey = String(tickerOrKey).trim();
  const ticker = rawKey.replace(/^E:/, '').toUpperCase();
  const rawNorm = normalizeInvestorName(rawKey);

  // Ambil profil entitas jika ada
  const entity = (entities && (entities[`E:${ticker}`] || entities[rawKey])) || {};
  const ms = (masterStocks && (masterStocks[ticker] || {})) || {};
  const compName = entity.name || entity.label || ms.name || '';
  const compNorm = normalizeInvestorName(compName);

  const matched = [];
  const seenTickers = new Set();

  (edges || []).forEach((e) => {
    if (!e) return;
    const fromKey = String(e.from || '').trim();
    const invName = String(e.investor || '').trim();
    const invNorm = normalizeInvestorName(invName);
    const targetTicker = String(e.ticker || e.issuer || e.to || '').replace(/^E:/, '').toUpperCase();
    if (!targetTicker) return;

    let isMatch = false;

    // 1. Direct key match: from === 'E:BHIT'
    if (fromKey === `E:${ticker}` || fromKey === rawKey) {
      isMatch = true;
    }
    // 2. Alias match: misal 'PT MNC ASIA HOLDING TBK' di-alias ke 'BHIT'
    else if (ENTITY_HOLDING_ALIASES[invNorm] === ticker || ENTITY_HOLDING_ALIASES[invName.toUpperCase()] === ticker) {
      isMatch = true;
    }
    // 3. Nama perusahaan emiten cocok dengan nama investor (hanya jika bukan sekadar kode ticker 4 huruf)
    else if (compNorm && compNorm !== ticker && compNorm.length >= 6 && invNorm === compNorm) {
      isMatch = true;
    }
    // 4. Jika rawKey bukan E: (misal I:LO KHENG HONG), cocokkan nama investor langsung
    else if (rawKey.startsWith('I:') && (fromKey === rawKey || invNorm === rawNorm)) {
      isMatch = true;
    }

    if (isMatch) {
      // Pastikan tidak duplikat untuk ticker yang sama (jika ada, gabungkan atau pilih terbesar)
      const existing = matched.find((m) => m.ticker === targetTicker);
      if (existing) {
        existing.shares = (existing.shares || 0) + (Number(e.shares) || 0);
        existing.pct = (existing.pct || 0) + (Number(e.pct) || 0);
      } else {
        const targetEntity = (entities && entities[`E:${targetTicker}`]) || {};
        const targetMs = (masterStocks && masterStocks[targetTicker]) || {};
        matched.push({
          ticker: targetTicker,
          issuerName: targetMs.name || targetEntity.name || targetEntity.label || targetTicker,
          shares: Number(e.shares) || 0,
          pct: Number(e.pct) || 0,
          classification: e.classification || '—',
          localForeign: e.local_foreign === 'F' ? 'Asing' : e.local_foreign === 'L' ? 'Lokal' : '—',
          investor: invName,
          logoUrl: targetMs.logo_url || targetEntity.logo_url || '',
          sector: targetMs.sector || targetEntity.sector || '',
          isSelf: targetTicker === ticker,
        });
      }
    }
  });

  // Urutkan dari porsi terbesar
  return matched.sort((a, b) => (b.pct || 0) - (a.pct || 0));
}

/**
 * =====================================================================
 * HELPER LOGIKA HARGA EOD & RADAR KEPEMILIKAN (LBRE)
 * =====================================================================
 */

/**
 * Ambil harga penutupan EOD pada atau sebelum tanggal tgl
 */
export function getEodClose(ticker, tgl = null, eodSource = null) {
  const eod = eodSource || (typeof window !== 'undefined' ? window.AVENIR_EOD : null);
  if (!eod || !eod.days || !eod.c) return null;
  const t = String(ticker || '').toUpperCase().trim();
  const series = getAdjustedEodSeries(t, eod, null)?.pxs;
  if (!series || !series.length) return null;

  let idx = -1;
  if (!tgl) {
    idx = eod.days.length - 1;
  } else {
    for (let i = eod.days.length - 1; i >= 0; i--) {
      if (eod.days[i] <= tgl) {
        idx = i;
        break;
      }
    }
  }
  if (idx < 0) idx = eod.days.length - 1;

  // Mundur jika harga 0 (tidak diperdagangkan)
  for (let i = idx; i >= 0; i--) {
    const val = Number(series[i]);
    if (val > 0) {
      return { price: val, date: eod.days[i] };
    }
  }
  return null;
}

export function fmtDeltaRupiahShort(val) {
  if (val == null || isNaN(val)) return '—';
  const n = Number(val);
  const sign = n > 0 ? '+' : n < 0 ? '-' : '';
  const abs = Math.abs(n);
  if (abs >= 1e12) return `${sign}Rp ${(abs / 1e12).toFixed(2).replace('.', ',')} T`;
  if (abs >= 1e9) return `${sign}Rp ${(abs / 1e9).toFixed(1).replace('.', ',')} M`;
  if (abs >= 1e6) return `${sign}Rp ${(abs / 1e6).toFixed(1).replace('.', ',')} jt`;
  return `${sign}Rp ${Math.round(abs).toLocaleString('id-ID')}`;
}

export function getLbrePeriods(lbreData) {
  if (!lbreData || typeof lbreData !== 'object') return [];
  return Object.keys(lbreData).sort();
}

export function getLbreRecord(ticker, period = null, lbreData = null) {
  const data = lbreData || (typeof window !== 'undefined' ? window.LBRE : null);
  if (!data) return null;
  const t = String(ticker || '').toUpperCase().trim();
  const periods = getLbrePeriods(data);
  if (!periods.length) return null;

  if (period && data[period] && data[period][t]) {
    return data[period][t];
  }
  // Ambil periode terbaru yang memiliki laporan untuk ticker ini
  for (let i = periods.length - 1; i >= 0; i--) {
    const p = periods[i];
    if (data[p] && data[p][t]) {
      return data[p][t];
    }
  }
  return null;
}

export function getLbreFreeFloat(r, key = '% Saham Free Float') {
  if (!r || !Array.isArray(r.freefloat)) return null;
  const x = r.freefloat.find((f) => f && f.ket && f.ket.startsWith(key));
  return x || null;
}

export function getLbreLt5(r, key) {
  if (!r || !Array.isArray(r.lt5)) return null;
  const x = r.lt5.find((f) => f && f.ket === key);
  return x || null;
}

export function ringkasLbre(r) {
  if (!r) return null;
  const sid = r.sid || {};
  const f = getLbreFreeFloat(r, '% Saham Free Float') || {};
  const tr5 = getLbreLt5(r, 'Saham Treasuri') || {};
  const m = (r.mgmt || []).filter((x) => x.prev != null && x.now != null && x.prev !== x.now);
  const big = (r.big || []).filter((x) => x.prev !== x.now);
  const mNet = m.reduce((a, x) => a + (Number(x.now || 0) - Number(x.prev || 0)), 0);

  const afRaw = (r.freefloat || []).find((x) => x && x.ket && x.ket.includes('Afiliasi dari Pengendali'));
  const afChg = afRaw && afRaw.now != null && afRaw.prev != null ? (afRaw.now - afRaw.prev) : 0;
  const sharesRow = (r.freefloat || []).find((x) => x && x.ket && x.ket.includes('tercatat di Bursa'));
  const sharesNow = sharesRow ? sharesRow.now : null;

  return {
    ticker: r.ticker,
    nama: r.nama,
    period: r.period,
    koreksi: !!r.koreksi,
    bae: r.bae || '',
    nomor: r.nomor || '',
    sent: r.sent || '',
    sidNow: sid.now != null ? Number(sid.now) : null,
    sidPrev: sid.prev != null ? Number(sid.prev) : null,
    sidChg: sid.now != null && sid.prev != null ? (sid.now - sid.prev) : (sid.chg != null ? sid.chg : null),
    sidPct: sid.prev ? (100 * (sid.now - sid.prev) / sid.prev) : null,
    ffNow: f.now != null ? Number(f.now) : null,
    ffPrev: f.prev != null ? Number(f.prev) : null,
    ffChg: f.now != null && f.prev != null ? (f.now - f.prev) : null,
    trNow: tr5.now != null ? Number(tr5.now) : null,
    trChg: tr5.now != null && tr5.prev != null ? (tr5.now - tr5.prev) : null,
    mgmt: m,
    mNet,
    big,
    afChg,
    sharesNow,
    ubo: (r.ubo || []).map((u) => u.nama).filter((v, i, a) => v && a.indexOf(v) === i),
  };
}

export function hitungTemuanLbre(summaries = []) {
  const out = [];
  summaries.forEach((s) => {
    if (!s) return;
    // 1. Free float berubah >= 0.5 poin
    if (s.ffChg != null && Math.abs(s.ffChg) >= 0.5) {
      out.push({
        w: Math.abs(s.ffChg) * 3,
        ticker: s.ticker,
        color: s.ffChg < 0 ? OI_COLORS.red : OI_COLORS.green,
        text: `Free float ${s.ffChg < 0 ? 'turun' : 'naik'} ${Math.abs(s.ffChg).toFixed(2)} poin ke ${s.ffNow?.toFixed(2)}%`,
      });
    }
    // 2. Jumlah pemegang (SID) berubah >= 3%
    if (s.sidPct != null && Math.abs(s.sidPct) >= 3) {
      out.push({
        w: Math.abs(s.sidPct),
        ticker: s.ticker,
        color: s.sidChg > 0 ? OI_COLORS.green : OI_COLORS.red,
        text: `Jumlah pemegang ${s.sidChg > 0 ? 'naik' : 'turun'} ${Math.abs(s.sidChg).toLocaleString('id-ID')} (${s.sidPct > 0 ? '+' : ''}${s.sidPct.toFixed(1)}%) ke ${s.sidNow?.toLocaleString('id-ID')}`,
      });
    }
    // 3. Pemegang >= 5% berubah
    (s.big || []).forEach((b) => {
      const d = (Number(b.nowPct) || 0) - (Number(b.prevPct) || 0);
      const chgShares = (Number(b.now) || 0) - (Number(b.prev) || 0);
      out.push({
        w: 6 + Math.abs(d) * 5,
        ticker: s.ticker,
        color: chgShares >= 0 ? OI_COLORS.green : OI_COLORS.red,
        text: `${b.nama} ${chgShares >= 0 ? 'menambah' : 'mengurangi'} ${Math.abs(chgShares).toLocaleString('id-ID')} saham (${b.prevPct}% → ${b.nowPct}%)`,
      });
    });
    // 4. Direksi / Komisaris berubah
    (s.mgmt || []).forEach((m) => {
      const chg = (Number(m.now) || 0) - (Number(m.prev) || 0);
      out.push({
        w: 5,
        ticker: s.ticker,
        color: chg >= 0 ? OI_COLORS.green : OI_COLORS.red,
        text: `${m.jabatan} ${m.nama} ${chg >= 0 ? 'menambah' : 'mengurangi'} ${Math.abs(chg).toLocaleString('id-ID')} saham (${Number(m.prev).toLocaleString('id-ID')} → ${Number(m.now).toLocaleString('id-ID')})`,
      });
    });
    // 5. Afiliasi pengendali (<5%) berubah
    if (s.afChg && s.sharesNow && Math.abs(s.afChg) / s.sharesNow >= 0.001) {
      out.push({
        w: 5 + 300 * Math.abs(s.afChg) / s.sharesNow,
        ticker: s.ticker,
        color: s.afChg > 0 ? OI_COLORS.red : OI_COLORS.green,
        text: `Afiliasi pengendali (porsi <5%) ${s.afChg > 0 ? 'menambah' : 'mengurangi'} ${Math.abs(s.afChg).toLocaleString('id-ID')} saham (${(100 * Math.abs(s.afChg) / s.sharesNow).toFixed(2)}% dari saham tercatat)`,
      });
    }
    // 6. Saham treasuri berubah
    if (s.trChg) {
      out.push({
        w: 4,
        ticker: s.ticker,
        color: s.trChg > 0 ? OI_COLORS.amber : OI_COLORS.muted,
        text: `Saham treasuri ${s.trChg > 0 ? 'bertambah' : 'berkurang'} ${Math.abs(s.trChg).toLocaleString('id-ID')} (buyback / penjualan kembali)`,
      });
    }
  });

  return out.sort((a, b) => b.w - a.w);
}

/* ---------- Fase 2: LBRE Management, BAE Detail & IDX Daily Sync ---------- */

const BULAN_PENDEK = ['', 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
const BULAN_PANJANG = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

export function perLbreLabel(p) {
  if (!p || !String(p).includes('-')) return p || '';
  const [y, m] = String(p).split('-');
  return `${BULAN_PANJANG[Number(m)] || m} ${y}`;
}

export function perLbreShort(p) {
  if (!p || !String(p).includes('-')) return p || '';
  const [y, m] = String(p).split('-');
  return `${BULAN_PENDEK[Number(m)] || m} ${y.slice(2)}`;
}

export function bulanLalu(p) {
  const parts = String(p || '').split('-').map(Number);
  if (parts.length < 2) return p;
  let [y, m] = parts;
  m -= 1;
  if (!m) {
    m = 12;
    y -= 1;
  }
  return `${y}-${m < 10 ? '0' : ''}${m}`;
}

export function akhirBulan(p) {
  const [y, m] = String(p || '').split('-').map(Number);
  if (!y || !m) return '';
  const d = new Date(Date.UTC(y, m, 0));
  return d.toISOString().slice(0, 10);
}

export function kunciNama(n) {
  return String(n || '').toLowerCase().replace(/[^a-z]/g, '');
}

export function levDistance(a, b) {
  const m = a.length;
  const n = b.length;
  const d = [];
  for (let i = 0; i <= m; i++) d[i] = [i];
  for (let k = 0; k <= n; k++) d[0][k] = k;
  for (let i = 1; i <= m; i++) {
    for (let k = 1; k <= n; k++) {
      d[i][k] = Math.min(
        d[i - 1][k] + 1,
        d[i][k - 1] + 1,
        d[i - 1][k - 1] + (a[i - 1] === b[k - 1] ? 0 : 1)
      );
    }
  }
  return d[m][n];
}

export function samaNama(a, b) {
  const ka = kunciNama(a);
  const kb = kunciNama(b);
  if (!ka || !kb) return false;
  return ka === kb || (ka.slice(0, 6) === kb.slice(0, 6) && levDistance(ka, kb) <= 2);
}

export function judulText(s) {
  return String(s || '')
    .toLowerCase()
    .replace(/(^|[\s\/(])([a-z])/g, (_, b, c) => b + c.toUpperCase());
}

export function jabL(r, nama) {
  const list = (r && r.baeLamp && r.baeLamp.jabatan) || [];
  const k = kunciNama(nama);
  return list.find((y) => {
    const q = kunciNama(y.nama);
    return (
      samaNama(y.nama, nama) ||
      (k.length >= 8 && (q.startsWith(k) || k.startsWith(q))) ||
      (k.length >= 8 && q.startsWith(k.slice(0, 10)))
    );
  }) || null;
}

export function jabD(r, m) {
  if (!m) return '';
  const x = jabL(r, m.nama);
  return x && x.jabatan ? judulText(x.jabatan) : (m.jabatan || '');
}

export function namaD(r, m) {
  if (!m) return '';
  const x = jabL(r, m.nama);
  if (x && /\($/.test(String(m.nama || '').replace(/\s*\w*$/, '(')) && x.nama.length > String(m.nama || '').length) {
    return judulText(x.nama);
  }
  return m.nama || '';
}

function getIdxDisclosuresAfter(ticker, nama, tgl, historyData) {
  const changes = historyData?.insiderData?.changes || [];
  const lapIdx = (typeof window !== 'undefined' && Array.isArray(window.LAPORAN_IDX)) ? window.LAPORAN_IDX : [];
  const out = [];

  changes.forEach((c) => {
    if (c.source !== 'IDX') return;
    if (c.ticker !== ticker) return;
    const cDate = String(c.date || '');
    if (!cDate || cDate <= tgl) return;
    if (!samaNama(c.investor, nama)) return;
    out.push({
      tanggalLapor: cDate,
      sahamSesudah: c.latestShares,
      suaraSesudah: c.latestPct,
    });
  });

  lapIdx.forEach((x) => {
    if (x.ticker !== ticker) return;
    if (!x.tanggalLapor || x.tanggalLapor <= tgl) return;
    if (!samaNama(x.pelapor, nama)) return;
    out.push({
      tanggalLapor: x.tanggalLapor,
      sahamSesudah: x.sahamSesudah,
      suaraSesudah: x.suaraSesudah,
    });
  });

  return out.sort((a, b) => String(a.tanggalLapor).localeCompare(String(b.tanggalLapor)));
}

export function posisiManajemen(lbreData, ticker, historyData = null) {
  if (!lbreData || !ticker) return [];
  const P = getLbrePeriods(lbreData).filter((p) => lbreData[p]?.[ticker]);
  if (!P.length) return [];
  const p = P[P.length - 1];
  const r = lbreData[p][ticker];
  const tgl = akhirBulan(p);
  const tot = getLbreLt5(r, 'Total')?.now || getLbreFreeFloat(r, 'Jumlah saham tercatat')?.now;
  const porsi = (sh, rep) => (tot && sh != null ? (100 * sh) / tot : rep);

  return (r.mgmt || [])
    .map((m) => {
      const idxList = getIdxDisclosuresAfter(ticker, m.nama, tgl, historyData);
      const x = idxList[idxList.length - 1] || null;
      const shares = x && x.sahamSesudah != null ? x.sahamSesudah : m.now;
      const pct = x && x.suaraSesudah != null ? x.suaraSesudah : porsi(m.now, m.nowPct);
      const delta = x && x.sahamSesudah != null && m.now != null
        ? x.sahamSesudah - m.now
        : (m.prev != null && m.now != null ? m.now - m.prev : null);
      return {
        nama: namaD(r, m),
        jabatan: jabD(r, m),
        status: m.pengendali ? 'Pengendali' : m.afiliasi ? 'Afiliasi pengendali' : '',
        lbre: m.now,
        lbrePct: m.nowPct,
        lbreDelta: m.prev != null && m.now != null ? m.now - m.prev : null,
        periode: p,
        shares,
        pct,
        delta,
        sumber: x ? `Laporan IDX ${x.tanggalLapor}` : `Registrasi ${perLbreShort(p)}`,
        idx: idxList,
      };
    })
    .sort((a, b) => (b.shares || 0) - (a.shares || 0));
}

export function syncManagementFromLbre(lbreData, historyData = null) {
  if (typeof window === 'undefined' || !lbreData) return;
  const baseRoster = Array.isArray(window.__BASE_MANAGEMENT_ROSTER)
    ? window.__BASE_MANAGEMENT_ROSTER
    : (window.__BASE_MANAGEMENT_ROSTER = (window.AVENIR_MANAGEMENT_ROSTER || []).slice());
  const baseHoldings = Array.isArray(window.__BASE_MANAGEMENT_HOLDINGS)
    ? window.__BASE_MANAGEMENT_HOLDINGS
    : (window.__BASE_MANAGEMENT_HOLDINGS = (window.AVENIR_MANAGEMENT_HOLDINGS || []).slice());

  const roster = baseRoster.slice();
  const hold = baseHoldings.slice();

  const periods = getLbrePeriods(lbreData);
  const tickerSet = new Set();
  periods.forEach((p) => {
    Object.keys(lbreData[p] || {}).forEach((t) => tickerSet.add(t));
  });

  tickerSet.forEach((t) => {
    posisiManajemen(lbreData, t, historyData).forEach((m) => {
      roster.push({
        ticker: t,
        name: m.nama,
        role: m.jabatan,
        verified: true,
        shares: m.shares,
        pct: m.pct,
        delta: m.delta,
        status: m.status,
        source: m.sumber,
      });
    });

    const pList = periods.filter((p) => lbreData[p]?.[t]);
    pList.forEach((p, idx) => {
      (lbreData[p][t].mgmt || []).forEach((m) => {
        if (idx === 0 && m.prev != null) {
          hold.push({
            ticker: t,
            name: m.nama,
            as_of: akhirBulan(bulanLalu(p)),
            shares: m.prev,
            pct: m.prevPct,
            verified: true,
            source: `Registrasi ${perLbreShort(p)} (kolom sebelumnya)`,
          });
        }
        hold.push({
          ticker: t,
          name: m.nama,
          as_of: akhirBulan(p),
          shares: m.now,
          pct: m.nowPct,
          verified: true,
          source: `Registrasi ${perLbreShort(p)}`,
        });
      });
    });
  });

  window.AVENIR_MANAGEMENT_ROSTER = roster;
  window.AVENIR_MANAGEMENT_HOLDINGS = hold;
}

/* ---------- Fase 3 & 4: Portofolio Pemegang Saham & Grup Konglomerasi ---------- */

export const PF_COLORS = ['#5B8DEF', '#3DC9E0', '#8BD94A', '#F2C94C', '#F2994A', '#B589F5', '#2BD4B0', '#E8742C'];

export const JENIS_COLORS = {
  Signifikan: 'var(--amber, var(--status-warn, #B45309))',
  Relasi: 'var(--muted, var(--brand-muted, #52635A))',
  'Klaim sumber': 'var(--violet, #6D28D9)',
  Terkendali: 'var(--green, var(--status-up, #15803D))',
  'Diduga afiliasi': 'var(--amber, var(--status-warn, #B45309))',
  Minor: 'var(--blue, #1769AA)',
  Minoritas: 'var(--blue, #1769AA)',
  Manual: 'var(--blue, #1769AA)',
};

function parsePfPct(x) {
  const m = String(x || '').replace(/\s/g, '').replace('%', '').replace(/\./g, '').replace(',', '.');
  const v = parseFloat(m);
  return isFinite(v) ? v : null;
}

const _outEdgesCache = new WeakMap();
function getOutEdgesMap(data) {
  if (!data) return {};
  if (data.outEdges && typeof data.outEdges === 'object' && Object.keys(data.outEdges).length > 0) {
    return data.outEdges;
  }
  if (_outEdgesCache.has(data)) return _outEdgesCache.get(data);
  const map = {};
  (data.edges || []).forEach((e) => {
    if (!e || !e.from) return;
    if (!map[e.from]) map[e.from] = [];
    map[e.from].push(e);
  });
  _outEdgesCache.set(data, map);
  return map;
}

export function pfKunci(data, nama, key) {
  const entities = data?.entities || {};
  const outEdges = getOutEdgesMap(data);
  const eks = {};
  const pre = {};
  Object.keys(entities).forEach((k) => {
    const e = entities[k];
    if (!e || e.kind !== 'investor' || !(outEdges[k] || []).length) return;
    const q = kunciNama(e.label || e.name);
    if (!q) return;
    (eks[q] = eks[q] || []).push(k);
    (pre[q.slice(0, 6)] = pre[q.slice(0, 6)] || []).push(k);
  });

  if (key && key.startsWith('E:')) {
    const ticker = key.slice(2).toUpperCase();
    const en = entities[key] || {};
    const ms = (typeof window !== 'undefined' && window.MASTER_STOCKS && window.MASTER_STOCKS[ticker]) || {};
    const fullName = en.name || ms.name || (en.label && en.label.toUpperCase() !== ticker ? en.label : '') || '';
    const q0 = fullName ? kunciNama(normalizeInvestorName(fullName)) : '';
    const qRaw = fullName ? kunciNama(fullName).replace(/tbk$/, '') : '';
    const ksSet = new Set((outEdges[key] || []).length ? [key] : []);
    Object.keys(entities).forEach((k) => {
      const e = entities[k];
      if (!e || e.kind !== 'investor' || !(outEdges[k] || []).length) return;
      const eName = String(e.label || e.name || '');
      const qNorm = kunciNama(normalizeInvestorName(eName));
      const qPlain = kunciNama(eName).replace(/tbk$/, '');
      if (
        (q0 && q0.length >= 6 && qNorm === q0) ||
        (qRaw && qRaw.length >= 6 && qPlain === qRaw) ||
        ENTITY_HOLDING_ALIASES[normalizeInvestorName(eName)] === ticker
      ) {
        ksSet.add(k);
      }
    });
    return Array.from(ksSet);
  }
  if (key && (outEdges[key] || []).length) return [key];
  const q = kunciNama(nama);
  if (eks[q]) return eks[q];
  return (pre[q.slice(0, 6)] || []).filter((k) => levDistance(kunciNama(entities[k]?.label || entities[k]?.name), q) <= 2);
}

export function pfKumpul(data, lbreData, historyData, nama, key) {
  const outEdges = getOutEdgesMap(data);
  const latestDate = data?.stats?.latestDate || '—';
  const rows = {};
  const tidak = [];

  pfKunci(data, nama, key).forEach((k) => {
    (outEdges[k] || []).forEach((e) => {
      if (!rows[e.ticker]) {
        rows[e.ticker] = {
          t: e.ticker,
          emiten: e.issuer,
          saham: 0,
          pct: 0,
          src: `KSEI ≥1% · ${latestDate}`,
        };
      }
      rows[e.ticker].saham += e.shares || 0;
      rows[e.ticker].pct += e.pct || 0;
    });
  });

  if (key && key.startsWith('E:')) {
    const msMap = (typeof window !== 'undefined' && window.MASTER_STOCKS) || {};
    getHoldingsByEntity(key, data?.edges || [], data?.entities || {}, msMap).forEach((h) => {
      if (!rows[h.ticker]) {
        rows[h.ticker] = {
          t: h.ticker,
          emiten: h.issuerName || h.ticker,
          saham: h.shares || 0,
          pct: h.pct || 0,
          src: `KSEI ≥1% · ${latestDate}`,
        };
      }
    });
  }

  if (lbreData) {
    const periods = getLbrePeriods(lbreData);
    const tkSet = new Set();
    periods.forEach((p) => Object.keys(lbreData[p] || {}).forEach((t) => tkSet.add(t)));

    tkSet.forEach((t) => {
      const r = getLbreRecord(lbreData, t);
      if (!r) return;
      const tot = getLbreLt5(r, 'Total')?.now || getLbreFreeFloat(r, 'Jumlah saham tercatat')?.now;
      const mgmtMatch = posisiManajemen(lbreData, t, historyData).find((x) => samaNama(x.nama, nama));
      if (mgmtMatch && mgmtMatch.shares) {
        rows[t] = {
          t,
          emiten: r.nama,
          saham: mgmtMatch.shares,
          pct: mgmtMatch.pct,
          src: `${mgmtMatch.sumber} · ${mgmtMatch.jabatan}`,
        };
      } else {
        const bigMatch = (r.big || []).find((x) => samaNama(x.nama, nama));
        if (bigMatch && bigMatch.now) {
          rows[t] = {
            t,
            emiten: r.nama,
            saham: bigMatch.now,
            pct: bigMatch.nowPct,
            src: `Registrasi ${perLbreShort(r.period)} · ≥5%`,
          };
        }
      }

      (r.ubo || []).forEach((u) => {
        if (!samaNama(String(u.nama || '').replace(/\*/g, ''), nama)) return;
        const pctU = parsePfPct(u.kepemilikan);
        if (pctU == null || !tot) return;
        tidak.push({
          t,
          emiten: r.nama,
          lewat: u.langsung === 'Ya' ? 'Langsung' : (u.pemegangLangsung || '—'),
          pct: pctU,
          saham: (tot * pctU) / 100,
        });
      });
    });
  }

  return { rows: Object.values(rows), tidak };
}

export function buildGroupTotalSharesMap(data) {
  const map = {};
  (data?.edges || []).forEach((e) => {
    if (e.pct > 0.3 && e.shares) {
      const v = (e.shares / e.pct) * 100;
      if (!map[e.ticker] || e.pct > map[e.ticker].p) {
        map[e.ticker] = { p: e.pct, v };
      }
    }
  });
  return map;
}

export function buildGroupPortfolio(data, eodData, viaData, g, totalSharesMap = null) {
  const totMap = totalSharesMap || buildGroupTotalSharesMap(data);
  const V = (viaData || {})[g.label || g.nama] || {};
  const m = {};

  function isi(t, nama, pct, jenis, via = '', top = '', st = '') {
    const tot = totMap[t]?.v || null;
    const eod = getEodClose(t, null, eodData);
    const saham = tot && pct != null ? (tot * pct) / 100 : null;
    m[t] = {
      t,
      nama,
      pct,
      jenis,
      via,
      top,
      st,
      saham,
      px: eod ? eod.price : null,
      nilai: saham && eod ? saham * eod.price : null,
      key: `E:${t}`,
    };
  }

  (g.issuers || []).forEach((i) => {
    const v = V[i.ticker];
    let pct = null;
    let jenis = 'Relasi';
    let via = '';
    let st = '';
    const top = v ? v.top : '';
    if (v) {
      const ya = (v.rows || []).filter((r) => r.hit === 'Ya' && r.pct);
      via = ya.map((r) => r.h).join(' + ');
      st = ya.length ? ya[0].st : (v.rows?.[0]?.st || '');
      if (v.minor) {
        if (v.known) {
          pct = v.pct;
          jenis = v.peran === 'Pengendali (diuji)' ? 'Terkendali' : String(v.peran || '').startsWith('Signifikan') ? 'Signifikan' : 'Minoritas';
        }
      } else {
        pct = i.controllerPct;
        jenis = 'Terkendali';
      }
    } else if (!String(i.jenis || '').startsWith('Minoritas')) {
      pct = i.controllerPct;
      jenis = 'Terkendali';
    }
    isi(i.ticker, i.issuer, pct, jenis, via, top, st);
  });

  (g.holdings || g.claims || []).forEach((h) => {
    if (h.ticker && h.pct != null && !m[h.ticker]) {
      isi(
        h.ticker,
        h.issuer || h.ticker,
        h.pct,
        h.suspected ? 'Diduga afiliasi' : h.controlling ? 'Terkendali' : 'Minoritas',
        h.holder || ''
      );
    }
  });

  (g.manualIssuers || []).forEach((h) => {
    if (h.ticker && h.pct != null && !m[h.ticker]) {
      isi(h.ticker, h.issuer || h.ticker, h.pct, 'Manual');
    }
  });

  const rows = Object.values(m).sort((a, b) => (b.nilai || 0) - (a.nilai || 0) || (a.pct == null) - (b.pct == null));
  const ada = rows.filter((r) => r.pct != null);
  return {
    rows,
    total: rows.reduce((a, r) => a + (r.nilai || 0), 0),
    n: ada.length,
    relasi: rows.length - ada.length,
  };
}

export function findGroupForEntity(data, viaData, key, rows, nama) {
  const groupsObj = data?.groups || {};
  const list = Object.entries(groupsObj).map(([name, g]) => ({
    ...g,
    nama: name,
    label: g.label || name,
    issuers: Array.isArray(g.issuers) ? g.issuers : [],
  }));
  if (!list.length) return null;

  let best = null;
  if (key.startsWith('E:')) {
    const t = key.slice(2);
    list.forEach((g) => {
      const it = g.issuers.find((x) => (typeof x === 'string' ? x : x.ticker) === t);
      if (!it) return;
      const v = ((viaData || {})[g.label] || {})[t];
      const ctrlPct = typeof it === 'object' ? (it.controllerPct || 0) : 0;
      const jenis = typeof it === 'object' ? it.jenis : '';
      const p = v ? (v.minor ? (v.known ? v.pct : 0) : ctrlPct) : (String(jenis || '').startsWith('Minoritas') ? 0 : ctrlPct);
      if (p > 0 && (!best || p > best.p)) best = { g, p };
    });
    return best ? best.g : null;
  }

  const uboMatch = list.find((g) => g.ubo && samaNama(g.ubo, nama));
  if (uboMatch) return uboMatch;

  const ctl = (rows || []).filter((r) => r.ctl === 'CONTROLLER' || r.pct >= 20).map((r) => r.t);
  list.forEach((g) => {
    const set = g.issuers.map((i) => (typeof i === 'string' ? i : i.ticker));
    const ov = ctl.filter((t2) => set.includes(t2)).length + ((rows || []).some((r) => r.t === g.jangkar && r.pct >= 5) ? 1 : 0);
    if (ov && (!best || ov > best.ov)) best = { g, ov };
  });
  return best ? best.g : null;
}

/* ---------- Fase 5: Grafik Nilai Portofolio & Grup Konglomerasi EOD (PRD 27 Nov 2026) ---------- */

export const AVENIR_ANAK_DEFAULT = {
  'ENERGIA PRIMA NUSANTARA': 'UNTR',
  EPN: 'UNTR',
  'KARYA SUPRA PERKASA': 'UNTR',
  'PROFESIONAL TELEKOMUNIKASI INDONESIA': 'TOWR',
  PROTELINDO: 'TOWR',
  IFORTE: 'TOWR',
  'IFORTE SOLUSI INFOTEK': 'TOWR',
};

export const AKUISISI_DATES = [
  {
    ticker: 'BYAN',
    match: /JHONLIN|ISAM|LOW TUCK KWONG|ELAINE/i,
    date: '2026-10-07',
    label: 'Pembelian 30,25% BYAN (PT Jhonlin Baratama)',
    isNewAcquisition: true,
  },
];

const CORP_STOP_TOKENS = new Set([
  'PT', 'TBK', 'PERSERO', 'PERSEROAN', 'TERBATAS', 'PERUSAHAAN',
  'LIMITED', 'LTD', 'PTE', 'CORP', 'INC', 'CV', 'IR', 'DRS', 'DR', 'HJ', 'H',
]);

function cleanHolderTokens(name) {
  return String(name || '')
    .toUpperCase()
    .replace(/[^A-Z0-9\s]/g, ' ')
    .split(/\s+/)
    .filter((t) => t && !CORP_STOP_TOKENS.has(t));
}

export function isInternalCrossingPair(nameA, nameB) {
  const tokA = cleanHolderTokens(nameA);
  const tokB = cleanHolderTokens(nameB);
  if (!tokA.length || !tokB.length) return false;
  // 1. Shared significant word >= 4 chars
  const setB = new Set(tokB);
  if (tokA.some((t) => t.length >= 4 && setB.has(t))) return true;
  // 2. Acronym match (e.g. DAM <-> Danantara Asset Management)
  if (tokA.length === 1 && tokA[0].length >= 2 && tokB.length >= 2) {
    const initialsB = tokB.map((t) => t[0]).join('');
    if (tokA[0] === initialsB) return true;
  }
  if (tokB.length === 1 && tokB[0].length >= 2 && tokA.length >= 2) {
    const initialsA = tokA.map((t) => t[0]).join('');
    if (tokB[0] === initialsA) return true;
  }
  return false;
}

const _crossingIgnoredCache = new WeakMap();
function getFilteredChanges(data) {
  const changes = data?.changes || [];
  if (!changes.length) return [];
  if (_crossingIgnoredCache.has(changes)) return _crossingIgnoredCache.get(changes);

  const ignoredIdx = new Set();
  const byTicker = new Map();
  changes.forEach((c, idx) => {
    const t = String(c?.ticker || '').toUpperCase();
    if (!t) return;
    if (!byTicker.has(t)) byTicker.set(t, []);
    byTicker.get(t).push({ c, idx });
  });

  byTicker.forEach((list) => {
    const news = list.filter((x) => x.c.direction === 'NEW');
    const exits = list.filter((x) => x.c.direction === 'EXIT');
    news.forEach((nItem) => {
      const nSh = Math.abs(Number(nItem.c.latestShares || nItem.c.deltaShares || 0));
      if (!nSh) return;
      for (const eItem of exits) {
        if (ignoredIdx.has(eItem.idx)) continue;
        const eSh = Math.abs(Number(eItem.c.prevShares || eItem.c.deltaShares || 0));
        if (!eSh) continue;
        const diffRatio = Math.abs(nSh - eSh) / Math.max(nSh, eSh);
        if (diffRatio < 0.05 && isInternalCrossingPair(nItem.c.investor, eItem.c.investor)) {
          ignoredIdx.add(nItem.idx);
          ignoredIdx.add(eItem.idx);
          break;
        }
      }
    });
  });

  const filtered = changes.filter((_, idx) => !ignoredIdx.has(idx));
  _crossingIgnoredCache.set(changes, filtered);
  return filtered;
}

export function toIsoDate(rawDate, fallbackIso = '') {
  const s = String(rawDate || '').trim();
  if (/^\d{4}-\d{2}-\d{2}$/.test(s)) return s;
  const p = parseDateSortable(s);
  if (p.urut) {
    const u = String(p.urut);
    return `${u.slice(0, 4)}-${u.slice(4, 6)}-${u.slice(6, 8)}`;
  }
  return fallbackIso;
}

export function fmtIdDateFull(isoDate) {
  if (!isoDate || !/^\d{4}-\d{2}-\d{2}$/.test(isoDate)) return isoDate || '—';
  const [y, m, d] = isoDate.split('-').map(Number);
  return `${d} ${BULAN_NAMES[m - 1] || m} ${y}`;
}

/**
 * Bangun portofolio grup langsung dari struktur avenir_konglo.json (mendukung mode 'L' = Nilai Langsung & 'T' = Look-Through)
 */
export function buildKongloGroupPortfolio(data, eodData, kongloGroup, mode = 'L', totalSharesMap = null) {
  const totMap = totalSharesMap || buildGroupTotalSharesMap(data);
  const entities = data?.entities || {};
  const msMap = (typeof window !== 'undefined' && window.MASTER_STOCKS) || {};

  const issuersList = Array.isArray(kongloGroup?.issuers) ? kongloGroup.issuers : [];
  const rawRows = Array.isArray(kongloGroup?.rows) ? kongloGroup.rows : [];

  let totalL = 0;
  let totalT = 0;

  const built = issuersList.map((iss) => {
    const t = iss.t;
    const pT = Math.min(100, Number(iss.p || 0));
    const pL = Math.min(pT, Number(iss.ld != null ? iss.ld : pT));
    const pct = mode === 'L' ? pL : pT;
    const tot = totMap[t]?.v || null;
    const eod = getEodClose(t, null, eodData);
    const px = eod ? eod.price : null;

    const sahamL = tot && pL > 0 ? (tot * pL) / 100 : 0;
    const sahamT = tot && pT > 0 ? (tot * pT) / 100 : 0;
    const nilaiL = sahamL && px ? sahamL * px : 0;
    const nilaiT = sahamT && px ? sahamT * px : 0;
    totalL += nilaiL;
    totalT += nilaiT;

    const saham = mode === 'L' ? sahamL : sahamT;
    const nilai = mode === 'L' ? (pL > 0 && saham && px ? nilaiL : null) : (pT > 0 && saham && px ? nilaiT : null);
    const ent = entities[`E:${t}`] || {};
    const nama = msMap[t]?.name || ent.companyName || ent.name || ent.label || t;
    const viaClean = (iss.holders || [])
      .map((h) => String(h || '').split(';')[0].trim())
      .filter(Boolean)
      .join(', ');
    const viaTag = (iss.viaTags || []).join(', ');

    return {
      t,
      nama,
      pct: pct > 0 ? pct : 0,
      pctDirect: pL,
      pctEffective: pT,
      jenis: iss.jenis || (pT >= 50 ? 'Terkendali' : pT >= 20 ? 'Signifikan' : 'Minoritas'),
      via: viaClean,
      viaTag,
      top: iss.top1Holder || '',
      st: (iss.statuses || [])[0] || '',
      saham: saham > 0 ? saham : null,
      px,
      eodDate: eod?.date || '',
      nilai,
      key: `E:${t}`,
      holdersRaw: iss.holders || [],
    };
  });

  // Active rows first (sorted by nilai desc), followed by zero-direct reflected rows when in 'L' mode
  const activeRows = built
    .filter((r) => r.pct > 0)
    .sort((a, b) => (b.nilai || 0) - (a.nilai || 0) || b.pct - a.pct);
  const reflectedRows = mode === 'L'
    ? built.filter((r) => r.pct <= 0 && r.pctEffective > 0).sort((a, b) => b.pctEffective - a.pctEffective)
    : [];

  const total = activeRows.reduce((a, r) => a + (r.nilai || 0), 0);
  const terkendaliRows = activeRows.filter((r) => r.jenis === 'Terkendali');
  const terkendaliTotal = terkendaliRows.reduce((a, r) => a + (r.nilai || 0), 0);

  return {
    rows: [...activeRows, ...reflectedRows],
    activeRows,
    reflectedRows,
    kongloRows: rawRows,
    total,
    totalDirect: totalL,
    totalLookThrough: totalT,
    terkendaliCount: terkendaliRows.length,
    terkendaliTotal,
    n: activeRows.length,
    relasi: reflectedRows.length,
    mode,
  };
}

function holderMatchesGroupIssuer(investorName, holderStrings = [], anakMap = AVENIR_ANAK_DEFAULT) {
  const invNorm = normalizeInvestorName(investorName);
  if (!invNorm || invNorm.length < 3) return false;
  const invToks = cleanHolderTokens(investorName);

  for (const rawH of holderStrings) {
    const cleanH = String(rawH || '').split(';')[0];
    const parts = cleanH.split(/[,+]/);
    for (const part of parts) {
      const head = normalizeInvestorName(part.replace(/\([^()]*\)/g, ' '));
      if (!head) continue;
      if (head === invNorm || (head.length >= 5 && (invNorm.includes(head) || head.includes(invNorm)))) {
        return true;
      }
      const pToks = cleanHolderTokens(head);
      if (pToks.length >= 2 && invToks.length >= 2) {
        const overlap = pToks.filter((tk) => tk.length >= 4 && invToks.includes(tk));
        if (overlap.length >= 2) return true;
      }
    }
  }
  if (anakMap[invNorm]) return true;
  return false;
}

/**
 * Deteksi langkah perubahan kepemilikan (pfLangkah) sesuai PRD Bagian 5
 */
export function pfLangkahForGroup(data, portfolio) {
  if (!data || !portfolio?.activeRows?.length) return [];
  const changes = getFilteredChanges(data);
  if (!changes.length) return [];

  const latestKseiIso = toIsoDate(data?.stats?.latestDate, '2026-10-30') || '2026-10-30';
  const anakMap = (typeof window !== 'undefined' && window.AVENIR_ANAK) || AVENIR_ANAK_DEFAULT;
  const steps = [];

  portfolio.activeRows.forEach((row) => {
    if (!row.saham || row.saham <= 0) return;
    const t = row.t;
    const holders = row.holdersRaw?.length ? row.holdersRaw : (row.via ? [row.via] : []);
    if (!holders.length) return;

    // PRD Bagian 5.3 Langkah 4: Tabel riset AKUISISI (contoh: BYAN 7 Okt 2026 oleh Jhonlin/Haji Isam)
    // Jika emiten dicocokkan ke tabel AKUISISI_DATES, transaksi akuisisi definitif wajib dimasukkan
    // agar sebelum tanggal akuisisi saham = 0 (nilai tidak dihitung dari awal tahun).
    const ak = AKUISISI_DATES.find((a) => a.ticker === t && holders.some((h) => a.match.test(String(h))));
    if (ak && ak.isNewAcquisition) {
      steps.push({
        date: ak.date,
        ticker: t,
        effDelta: row.saham, // Pembelian penuh posisi baru di tanggal akuisisi
        exactDate: true,
        holders: holders,
        isNewAcquisition: true,
        label: ak.label || `Akuisisi ${t}`,
      });
      return;
    }

    const matchedChanges = changes.filter((c) => {
      if (String(c.ticker || '').toUpperCase() !== t) return false;
      return holderMatchesGroupIssuer(c.investor, holders, anakMap);
    });
    if (!matchedChanges.length) return;

    // Group matched changes by effective date
    const byDate = new Map();
    matchedChanges.forEach((c) => {
      const isIdx = c.source === 'Laporan IDX' || Boolean(c.pdfUrl);
      const hasBoth = c.latestShares != null && c.prevShares != null;
      let rawDelta = hasBoth ? (Number(c.latestShares) - Number(c.prevShares)) : Number(c.deltaShares || 0);
      if (!hasBoth && (c.direction === 'SELL' || c.direction === 'DECREASE' || c.direction === 'EXIT')) {
        rawDelta = -Math.abs(rawDelta);
      }
      if (!rawDelta) return;

      const legalPct = Number(c.latestPct || c.prevPct || row.pct || 0);
      const k = legalPct > 0 ? Math.min(1, (row.pct || legalPct) / legalPct) : 1;
      const effDelta = rawDelta * k;

      let stepIso = latestKseiIso;
      let exactDate = false;
      if (isIdx && c.date) {
        stepIso = toIsoDate(c.date, latestKseiIso);
        exactDate = true;
      } else {
        const ak = AKUISISI_DATES.find((a) => a.ticker === t && a.match.test(String(c.investor || '')));
        if (ak) {
          stepIso = ak.date;
          exactDate = true;
        } else if (c.date) {
          stepIso = toIsoDate(c.date, latestKseiIso);
        }
      }

      const prev = byDate.get(stepIso) || { date: stepIso, ticker: t, effDelta: 0, exactDate: true, holders: new Set() };
      prev.effDelta += effDelta;
      prev.exactDate = prev.exactDate && exactDate;
      if (c.investor) prev.holders.add(c.investor);
      byDate.set(stepIso, prev);
    });

    byDate.forEach((st) => {
      // Abaikan langkah kecil (< 2% saham baris)
      if (Math.abs(st.effDelta) < 0.02 * row.saham) return;
      steps.push({
        date: st.date,
        ticker: t,
        effDelta: st.effDelta,
        exactDate: st.exactDate,
        holders: Array.from(st.holders),
      });
    });
  });

  return steps.sort((a, b) => a.date.localeCompare(b.date));
}

/**
 * Deteksi langkah perubahan kepemilikan untuk pemegang saham individu / entitas tunggal
 */
export function pfLangkahForEntity(data, rows = [], keluar = [], entityKey = '', investorName = '') {
  if (!data) return [];
  const changes = getFilteredChanges(data);
  if (!changes.length) return [];

  const latestKseiIso = toIsoDate(data?.stats?.latestDate, '2026-10-30') || '2026-10-30';
  const rowMap = new Map((rows || []).map((r) => [r.t, r]));
  const steps = [];

  changes.forEach((c) => {
    const t = String(c.ticker || '').toUpperCase();
    if (!t) return;
    const matchFrom = entityKey && c.from === entityKey;
    const matchName = investorName && samaNama(c.investor, investorName);
    if (!matchFrom && !matchName) return;

    const r = rowMap.get(t);
    const isExit = c.direction === 'EXIT' && !r;
    if (!r && !isExit) return;

    const isIdx = c.source === 'Laporan IDX' || Boolean(c.pdfUrl);
    const hasBoth = c.latestShares != null && c.prevShares != null;
    let effDelta = hasBoth ? (Number(c.latestShares) - Number(c.prevShares)) : Number(c.deltaShares || 0);
    if (isExit && c.prevShares) {
      effDelta = -Math.abs(Number(c.prevShares));
    } else if (!hasBoth && (c.direction === 'SELL' || c.direction === 'DECREASE' || c.direction === 'EXIT')) {
      effDelta = -Math.abs(effDelta);
    }
    if (!effDelta) return;
    if (r && r.saham > 0 && Math.abs(effDelta) < 0.02 * r.saham) return;

    let stepIso = latestKseiIso;
    let exactDate = false;
    if (isIdx && c.date) {
      stepIso = toIsoDate(c.date, latestKseiIso);
      exactDate = true;
    } else {
      const ak = AKUISISI_DATES.find((a) => a.ticker === t && a.match.test(String(c.investor || '')));
      if (ak) {
        stepIso = ak.date;
        exactDate = true;
      } else if (c.date) {
        stepIso = toIsoDate(c.date, latestKseiIso);
      }
    }

    steps.push({
      date: stepIso,
      ticker: t,
      effDelta,
      exactDate,
      holders: c.investor ? [c.investor] : [],
      isExit,
    });
  });

  return steps.sort((a, b) => a.date.localeCompare(b.date));
}

function getRangeCutoffIso(lastIso, rangeKey) {
  if (!lastIso || !/^\d{4}-\d{2}-\d{2}$/.test(lastIso)) return '';
  const [y, m, d] = lastIso.split('-').map(Number);
  if (rangeKey === 'YTD') {
    return `${y}-01-01`;
  }
  const dt = new Date(Date.UTC(y, m - 1, d));
  if (rangeKey === '1B') dt.setUTCMonth(dt.getUTCMonth() - 1);
  else if (rangeKey === '3B') dt.setUTCMonth(dt.getUTCMonth() - 3);
  else if (rangeKey === '6B') dt.setUTCMonth(dt.getUTCMonth() - 6);
  else if (rangeKey === '1Y') dt.setUTCFullYear(dt.getUTCFullYear() - 1);
  return dt.toISOString().slice(0, 10);
}

/**
 * Hitung deret nilai harian portofolio EOD (pfSeri) sesuai PRD Bagian 4-6
 */
export function pfSeri(activeRows, steps = [], eodSource = null, rangeKey = 'YTD') {
  const eod = eodSource || (typeof window !== 'undefined' ? window.AVENIR_EOD : null);
  const days = eod?.days;
  const cMap = eod?.c;
  if (!Array.isArray(days) || days.length < 2 || !cMap) return null;

  // Kumpulkan daftar ticker aktif + ticker yang sempat dimiliki lalu EXIT
  const baseShares = new Map();
  (activeRows || []).forEach((r) => {
    const sh = Number(r?.saham ?? r?.sh ?? 0);
    if (r?.t && sh > 0) {
      baseShares.set(r.t, (baseShares.get(r.t) || 0) + sh);
    }
  });
  (steps || []).forEach((st) => {
    if (st?.ticker && !baseShares.has(st.ticker)) {
      baseShares.set(st.ticker, 0);
    }
  });

  const tickers = Array.from(baseShares.keys());
  if (!tickers.length) return null;

  // Forward-fill + backfill harga penutupan EOD (split-adjusted) per ticker di seluruh deret hari bursa
  const ffPrices = new Map();
  tickers.forEach((t) => {
    const raw = getAdjustedEodSeries(t, eod, null)?.pxs;
    if (!Array.isArray(raw) || !raw.length) return;
    const arr = new Float64Array(days.length);
    let lastPx = 0;
    let firstPx = 0;
    for (let i = 0; i < days.length; i++) {
      const v = Number(raw[i] || 0);
      if (v > 0) {
        if (!firstPx) firstPx = v;
        lastPx = v;
      }
      arr[i] = lastPx;
    }
    if (firstPx > 0) {
      for (let i = 0; i < days.length && arr[i] === 0; i++) {
        arr[i] = firstPx;
      }
      ffPrices.set(t, arr);
    }
  });

  if (!ffPrices.size) return null;

  const lastIso = days[days.length - 1];
  const cutoffIso = getRangeCutoffIso(lastIso, rangeKey);
  let startIdx = 0;
  if (cutoffIso) {
    const found = days.findIndex((d) => d >= cutoffIso);
    startIdx = found >= 0 ? found : 0;
  }
  if (days.length - startIdx < 2) {
    startIdx = Math.max(0, days.length - 2);
  }

  // Kelompokkan step-changes per ticker
  const stepsByTicker = new Map();
  (steps || []).forEach((st) => {
    if (!stepsByTicker.has(st.ticker)) stepsByTicker.set(st.ticker, []);
    stepsByTicker.get(st.ticker).push(st);
  });

  const points = [];
  let maxPoint = null;
  let minPoint = null;

  for (let i = startIdx; i < days.length; i++) {
    const d = days[i];
    let val = 0;
    // Mark-to-market posisi kepemilikan saat ini di seluruh rentang harga EOD
    // agar tidak muncul patahan/jurang Rp0 saat pelaporan 1% baru dimulai di tengah tahun.
    ffPrices.forEach((pxArr, t) => {
      const px = pxArr[i];
      if (px <= 0) return;
      const sh = baseShares.get(t) || 0;
      if (sh > 0) {
        val += sh * px;
      }
    });
    const pt = { date: d, label: fmtIdDateFull(d), value: val };
    points.push(pt);
    if (!maxPoint || val > maxPoint.value) maxPoint = pt;
    if (!minPoint || val < minPoint.value) minPoint = pt;
  }

  if (points.length < 2) return null;

  const first = points[0];
  const last = points[points.length - 1];
  const deltaRp = last.value - first.value;
  const deltaPct = first.value > 0 ? (deltaRp / first.value) * 100 : 0;

  // Filter langkah perubahan yang jatuh di dalam jendela tanggal grafik (setelah hari pertama)
  const visibleStepsMap = new Map();
  (steps || []).forEach((st) => {
    if (st.date > first.date && st.date <= last.date) {
      // Cari titik hari bursa terdekat >= st.date
      const idx = points.findIndex((p) => p.date >= st.date);
      if (idx > 0) {
        const snapDate = points[idx].date;
        const cur = visibleStepsMap.get(snapDate) || {
          date: st.date,
          snapDate,
          pointIdx: idx,
          items: [],
          hasUncertainDate: false,
        };
        cur.items.push(st);
        if (!st.exactDate) cur.hasUncertainDate = true;
        visibleStepsMap.set(snapDate, cur);
      }
    }
  });

  return {
    rangeKey,
    points,
    first,
    last,
    deltaRp,
    deltaPct,
    maxPoint,
    minPoint,
    visibleSteps: Array.from(visibleStepsMap.values()),
  };
}







/**
 * Menyaring dan menyusun daftar investor individu non-pengendali (Smart Money)
 * lengkap dengan estimasi nilai portofolio berbasis harga EOD.
 */
export function buildSmartMoneyList(data, eodData, kongloData = null) {
  if (!data || !data.entities || !data.edges) return [];
  const ents = data.entities || {};
  const edges = data.edges || [];
  const audits = data.audits || {};
  const groups = data.groups || {};

  const baku = (s) =>
    String(s || '')
      .toUpperCase()
      .replace(/[.,]/g, ' ')
      .replace(/\b(PT|TBK|PERSERO|IR|DR|DRS|H|HJ|SH|MH|MBA|MSC|PHD)\b/g, ' ')
      .replace(/[^A-Z0-9\s]/g, ' ')
      .replace(/\s+/g, ' ')
      .trim();

  // Kumpulkan nama pengendali / keluarga konglomerasi dari kongloData & groups
  const groupTokens = [];
  const addToken = (raw) => {
    const b = baku(String(raw || '').replace(/\d+[.,]?\d*%?/g, ''));
    // Lo Kheng Hong adalah investor individu Smart Money, bukan konglomerasi
    if (b.length >= 7 && b !== 'LO KHENG HONG' && !groupTokens.includes(b)) groupTokens.push(b);
  };
  if (kongloData && Array.isArray(kongloData.groups)) {
    kongloData.groups.forEach((g) => {
      const hasControl = (g.rows || []).some((r) => Math.max(r.p || 0, r.e || 0) >= 20);
      if (!hasControl) return;
      (g.rows || []).forEach((r) => {
        String(r.h || '').split(/->|\+|,|\(|\)|;|×/).forEach(addToken);
      });
      String(g.label || '').split(/[\/–]/).forEach((n) => {
        addToken(n.replace(/\b(Group|Keluarga|Family)\b/gi, ''));
      });
    });
  }
  Object.values(groups).forEach((g) => {
    (g.members || []).forEach(addToken);
    addToken(String(g.label || '').replace(/\b(Group|Keluarga|Family)\b/gi, ''));
  });

  const milikGrup = (nama) => {
    const b = baku(nama);
    if (b.length < 5) return false;
    for (const gTok of groupTokens) {
      if (b === gTok || (gTok.length >= 9 && b.indexOf(gTok) >= 0) || (b.length >= 9 && gTok.indexOf(b) >= 0)) {
        return true;
      }
    }
    return false;
  };

  const corpRe = /\b(PT|CV|TBK|LTD|LIMITED|PTE|CORP|INC|BANK|ASURANSI|DANA PENSIUN|REKSA DANA|YAYASAN|KOPERASI|PEMERINTAH|NEGARA|SECURITIES|SEKURITAS|ASSET|MANAGEMENT|INVESTMENT|HOLDING|CAPITAL|VENTURA|TRUST|FOUNDATION|UNIVERSITY|MINISTRY|DJS|BPJS)\b/i;

  const invMap = new Map();
  for (const e of edges) {
    if (!e || !e.from || !e.to || !e.to.startsWith('E:')) continue;
    const shares = Number(e.shares || 0);
    if (shares <= 0) continue;

    // Wajib Individual (sesuai HTML acuan: e.classification === 'Individual')
    const cls = e.classification || '';
    const fromEnt = ents[e.from] || {};
    const label = String(e.investor || fromEnt.label || e.from.replace(/^[EIUBO]+:/, '')).trim();
    if (!label || corpRe.test(label)) continue;
    if (cls && cls !== 'Individual') continue;
    if (!cls && fromEnt.kind !== 'investor') continue;

    if (!invMap.has(e.from)) {
      invMap.set(e.from, {
        key: e.from,
        name: label,
        edges: [],
        ctl: false,
        maxPct: 0,
      });
    }
    const bucket = invMap.get(e.from);
    if (
      e.controller === 'CONTROLLER' ||
      e.controller === 'AFFILIATE OF THE CONTROLLER' ||
      fromEnt.isController
    ) {
      bucket.ctl = true;
    }
    const tkr = e.to.slice(2).toUpperCase();
    const au = audits[e.to];
    if (au && Array.isArray(au.controllers) && au.controllers.some((c) => baku(c) === baku(label))) {
      bucket.ctl = true;
    }
    bucket.maxPct = Math.max(bucket.maxPct, Number(e.pct || 0));
    bucket.edges.push(e);
  }

  // Hitung tanggal awal YTD untuk estimasi Return YTD
  const days = eodData?.days || [];
  const ytdIdx = days.findIndex((d) => d >= '2026-01-01');
  const startIdx = ytdIdx >= 0 ? ytdIdx : 0;

  const list = [];
  for (const inv of invMap.values()) {
    if (inv.ctl || inv.maxPct >= 25 || milikGrup(inv.name)) continue;

    const rows = [];
    let totalVal = 0;
    let totalStartVal = 0;
    let activityVal = 0;

    for (const e of inv.edges) {
      const tkr = (e.ticker || e.to.slice(2)).toUpperCase();
      const shares = Number(e.shares || 0);
      const pxObj = getEodClose(tkr, null, eodData);
      const px = pxObj?.price || 0;
      const val = shares * px;
      if (val <= 0) continue;

      // Estimasi harga awal YTD
      const arr = eodData?.c?.[tkr];
      let startPx = px;
      if (arr && arr.length > startIdx) {
        for (let i = startIdx; i < arr.length; i++) {
          if (arr[i] > 0) {
            startPx = arr[i];
            break;
          }
        }
      }
      totalStartVal += shares * startPx;
      totalVal += val;

      const ds = Number(e.delta_shares || 0);
      const dp = Number(e.delta_pct || 0);
      const dir = e.direction || '';
      if (ds && (dir === 'INCREASE' || dir === 'DECREASE' || dir === 'NEW' || dir === 'EXIT' || dir === 'BUY' || dir === 'SELL')) {
        activityVal += Math.abs(ds * px);
      }

      const toEnt = ents[e.to] || {};
      rows.push({
        ticker: tkr,
        issuer: toEnt.companyName || toEnt.label || tkr,
        pct: Number(e.pct || 0),
        shares,
        price: px,
        val,
        ds,
        dp,
        dir,
        _eodDate: pxObj?.date || null,
      });
    }

    if (!rows.length || totalVal <= 0) continue;
    rows.sort((a, b) => b.val - a.val || b.pct - a.pct);
    rows.forEach((r) => {
      r.weight = totalVal > 0 ? (r.val / totalVal) * 100 : 0;
    });

    const recentChanges = rows
      .filter((r) => r.ds && (r.dir === 'INCREASE' || r.dir === 'DECREASE' || r.dir === 'NEW' || r.dir === 'EXIT' || r.dir === 'BUY' || r.dir === 'SELL'))
      .sort((a, b) => Math.abs(b.ds * b.price) - Math.abs(a.ds * a.price))
      .slice(0, 2);

    const retPct = totalStartVal > 0 ? ((totalVal - totalStartVal) / totalStartVal) * 100 : null;

    list.push({
      key: inv.key,
      name: inv.name,
      rows,
      totalVal,
      issuerCount: rows.length,
      topTicker: rows[0]?.ticker || '—',
      topVal: rows[0]?.val || 0,
      retPct,
      activityVal,
      recentChanges,
    });
  }

  return list.sort((a, b) => b.totalVal - a.totalVal);
}

/* ============================================================================
 * PRD 2 Des 2026 Helpers: Perubahan 1%/5% per Konglomerasi, Foto 4 Grup,
 * 4-Sumber Aktivitas Trading, Return 1 Thn (posisi baru sejak beli), & IHSG
 * ============================================================================ */

export const GROUP_PHOTOS = PRD_EXTRAS?.FOTO || {};

export const GROUP_SUBTITLES = {
  'Djarum Group – Keluarga Hartono': 'Hartono bersaudara',
  'Bayan / Low Tuck Kwong': 'Low Tuck Kwong',
  'Prajogo Pangestu': 'Prajogo Pangestu',
  'Salim Group': 'Anthony Salim',
};

export const PIN_GROUPS = [
  'Djarum Group – Keluarga Hartono',
  'Bayan / Low Tuck Kwong',
  'Prajogo Pangestu',
  'Salim Group',
];

export const GROUP_KEYWORDS = {
  'Djarum Group – Keluarga Hartono': ['HARTONO', 'DJARUM'],
  'Bayan / Low Tuck Kwong': ['LOW TUCK KWONG'],
  'Prajogo Pangestu': ['PRAJOGO PANGESTU'],
  'Salim Group': ['ANTHONI SALIM', 'ANTHONY SALIM', 'SALIM', 'INDOLIFE', 'FIRST PACIFIC'],
  'Jardine Matheson Southeast Asia Limited': ['JARDINE', 'ASTRA', 'SAKA INDUSTRIAL ARJAYA'],
};

export function getGroupInitials(label) {
  const words = String(label || '')
    .replace(/[–/\-]/g, ' ')
    .replace(/\b(Group|Keluarga|Family)\b/gi, '')
    .split(/\s+/)
    .filter(Boolean);
  if (!words.length) return '?';
  return ((words[0] || '?')[0] + (words[1] ? words[1][0] : '')).toUpperCase();
}

export function getTickerLogoUrl(tkr, masterStocksMap = null) {
  const code = String(tkr || '').toUpperCase().trim();
  if (!code) return '';
  const ms = masterStocksMap || (typeof window !== 'undefined' ? window.MASTER_STOCKS : null) || {};
  const entry = ms[code];
  if (entry?.logo_url) return entry.logo_url;
  if (entry?.logo) {
    const raw = String(entry.logo);
    return raw.startsWith('http') || raw.startsWith('data:')
      ? raw
      : `data:image/png;base64,${raw}`;
  }
  if (typeof window !== 'undefined' && window.LOGOS?.[code]) return window.LOGOS[code];
  return `https://assets.stockbit.com/logos/companies/${code}.png`;
}

export function getGroupPhoto(label) {
  if (!label) return null;
  if (GROUP_PHOTOS[label]) return GROUP_PHOTOS[label];
  const norm = (s) =>
    String(s || '')
      .toLowerCase()
      .replace(/^(drs|dr|ir|h|hj)\.?\s+/i, '')
      .replace(/[–—]/g, '-')
      .replace(/\s+/g, ' ')
      .trim();
  const target = norm(label);
  if (
    target === 'pemerintah ri / bumn' ||
    target === 'pemerintah ri' ||
    target === 'bumn' ||
    target.includes('danantara') ||
    target.startsWith('pemerintah republik indonesia')
  ) {
    const danantara = GROUP_PHOTOS['Pemerintah Republik Indonesia – BUMN & Danantara'];
    if (danantara) return danantara;
  }
  const aliasMap = {
    'jardine matheson southeast asia limited': 'Jardine Matheson Shouteast Asia Limited',
    'kelauarga fangiono': 'First Resources Group – Keluarga Fangiono',
    'djoko sutanto / alfa': 'Alfamart Group / Keluarga Djoko Susanto',
  };
  if (aliasMap[target] && GROUP_PHOTOS[aliasMap[target]]) {
    return GROUP_PHOTOS[aliasMap[target]];
  }
  for (const [k, v] of Object.entries(GROUP_PHOTOS)) {
    const nk = norm(k);
    if (nk === target || target.startsWith(nk + ' ') || nk.startsWith(target + ' ')) return v;
  }
  const prefix = target.split(/\s*[-/]\s*/)[0].trim();
  if (prefix.length >= 5) {
    for (const [k, v] of Object.entries(GROUP_PHOTOS)) {
      if (norm(k).split(/\s*[-/]\s*/)[0].trim() === prefix) return v;
    }
  }
  return null;
}

export function buildKongloDirectory(kongloData, entities = {}) {
  const groups = (Array.isArray(kongloData?.groups) ? kongloData.groups : []).filter(
    (g) => !/^lo\s+kheng\s+hong$/i.test(String(g.label || '').trim())
  );
  return groups.map((g) => {
    const tk = {};
    const ent = [];
    const kw = (GROUP_KEYWORDS[g.label] || []).slice();
    const addEnt = (n) => {
      const b = normalizeInvestorName(n);
      if (b.length >= 5 && !/^[A-Z]{3,5}$/.test(b) && !/^VIA \d/.test(b) && !ent.includes(b)) {
        ent.push(b);
      }
    };
    (g.rows || []).forEach((r) => {
      const tkr = String(r.t || '').toUpperCase();
      if (tkr) {
        tk[tkr] = r;
        const lbl = entities?.[`E:${tkr}`]?.label;
        if (lbl) addEnt(lbl);
      }
      [r.h, r.h0].forEach((h) => {
        String(h || '')
          .split(/->|,/)
          .forEach((part) => addEnt(part.replace(/\([^)]*\)/g, '').replace(/×.*$/, '')));
      });
    });
    return { label: g.label, tk, ent, kw };
  });
}

export function isMemberOfKongloGroup(g, investor) {
  if (!g) return false;
  const b = normalizeInvestorName(investor);
  if (b.length < 5) return false;
  for (const k of g.kw || []) {
    if (b.includes(k)) return true;
  }
  for (const e of g.ent || []) {
    if (b === e || (e.length >= 8 && b.includes(e)) || (b.length >= 8 && e.includes(b))) {
      return true;
    }
  }
  return false;
}

const KNOWN_OWNERSHIP_SPLITS = {
  BBCA: [['2021-10-13', 5]],
  BYAN: [['2022-12-02', 10]],
  BMRI: [['2023-04-04', 2]],
  PTRO: [['2025-01-03', 10]],
  CUAN: [['2025-07-15', 10]],
  RDTX: [['2026-11-24', 20]],
  PRDA: [['2026-12-18', 5]],
  PBSA: [['2026-10-14', 2]],
  MLPT: [['2025-11-03', 25]],
};
const STD_SPLIT_RATIOS = [2, 3, 4, 5, 8, 10, 12, 15, 20, 25, 50, 100];
const _adjustedEodCache = new WeakMap();

function nearestStdSplit(rawRatio) {
  let best = STD_SPLIT_RATIOS[0];
  for (const s of STD_SPLIT_RATIOS) {
    if (Math.abs(rawRatio - s) / s < Math.abs(rawRatio - best) / best) best = s;
  }
  return best;
}

function getAdjustedEodSeries(tkr, E, W) {
  if (!E || !E.c || !Array.isArray(E.c[tkr])) return null;
  let byTicker = _adjustedEodCache.get(E);
  if (!byTicker) {
    byTicker = new Map();
    _adjustedEodCache.set(E, byTicker);
  }
  const cacheKey = W ? `${tkr}|W` : tkr;
  if (byTicker.has(cacheKey)) return byTicker.get(cacheKey);

  const days = [];
  const pxs = [];
  const eDays = Array.isArray(E.days) ? E.days : [];
  if (W && Array.isArray(W.days) && W.c && Array.isArray(W.c[tkr])) {
    const eStart = eDays[0] || '9999-99-99';
    for (let j = 0; j < W.days.length; j++) {
      if (W.days[j] < eStart) {
        days.push(W.days[j]);
        pxs.push(Number(W.c[tkr][j]) || 0);
      }
    }
  }
  const eArr = E.c[tkr];
  for (let i = 0; i < eArr.length; i++) {
    days.push(eDays[i] || '');
    pxs.push(Number(eArr[i]) || 0);
  }

  // 1. Clean 1-3 day split/data glitches (e.g. MLPT 2026-07-20)
  for (let i = 1; i < pxs.length - 1;) {
    const prevPx = pxs[i - 1];
    const curPx = pxs[i];
    if (!(prevPx > 0 && curPx > 0)) { i++; continue; }
    if (Math.max(curPx / prevPx, prevPx / curPx) >= 2.5) {
      let fixed = false;
      for (let j = i + 1; j < Math.min(pxs.length, i + 4); j++) {
        const nextPx = pxs[j];
        if (!(nextPx > 0)) continue;
        if (Math.max(nextPx / prevPx, prevPx / nextPx) <= 1.65 && Math.max(curPx / nextPx, nextPx / curPx) >= 2.5) {
          const ref = (prevPx + nextPx) / 2.0;
          for (let k = i; k < j; k++) {
            const pk = pxs[k];
            if (!(pk > 0)) continue;
            const bestS = nearestStdSplit(Math.max(pk / ref, ref / pk));
            if (Math.abs(Math.max(pk / ref, ref / pk) - bestS) / bestS <= 0.35) {
              pxs[k] = pk > ref ? pk / bestS : pk * bestS;
            }
          }
          i = j;
          fixed = true;
          break;
        }
      }
      if (fixed) continue;
    }
    i++;
  }

  // 2. Backward corporate-action split adjustment (known splits + auto-detect)
  const knownIdxRatios = {};
  const kList = KNOWN_OWNERSHIP_SPLITS[tkr] || [];
  for (const [exD, ratio] of kList) {
    for (let idx = 1; idx < days.length; idx++) {
      if (String(days[idx]) >= exD && String(days[idx - 1]) < exD) {
        knownIdxRatios[idx] = Number(ratio);
        break;
      }
    }
  }

  const adj = pxs.slice();
  if (adj.length >= 2) {
    let cumSplit = 1.0;
    let cd = 0;
    for (let i = adj.length - 1; i > 0; i--) {
      if (knownIdxRatios[i]) {
        cumSplit *= knownIdxRatios[i];
        cd = 8;
        adj[i - 1] = adj[i - 1] > 0 ? adj[i - 1] / cumSplit : 0;
        continue;
      }
      if (cd > 0) {
        cd--;
        adj[i - 1] = adj[i - 1] > 0 ? adj[i - 1] / cumSplit : 0;
        continue;
      }
      const cPrev = pxs[i - 1];
      const cCurr = pxs[i];
      const dayGap = days[i] && days[i - 1]
        ? (Date.parse(days[i]) - Date.parse(days[i - 1])) / 86400000
        : 1;
      if (dayGap <= 10 && cPrev > 0 && cCurr > 0 && Math.min(cPrev, cCurr) >= 25) {
        const ratio = cPrev / cCurr;
        if (ratio >= 1.75 || (ratio <= 0.57 && cumSplit > 1)) {
          const wb = pxs.slice(Math.max(0, i - 5), i).filter((v) => v > 0).sort((a, b) => a - b);
          const wa = pxs.slice(i, Math.min(pxs.length, i + 5)).filter((v) => v > 0).sort((a, b) => a - b);
          if (wb.length >= 2 && wa.length >= 2) {
            const medB = wb[Math.floor(wb.length / 2)];
            const medA = wa[Math.floor(wa.length / 2)];
            const medR = ratio >= 1.75 ? medB / medA : medA / medB;
            const bestS = nearestStdSplit(medR);
            if (Math.abs(medR - bestS) / bestS <= 0.25) {
              cumSplit = ratio >= 1.75 ? cumSplit * bestS : Math.max(1, cumSplit / bestS);
              cd = 8;
            }
          }
        }
      }
      adj[i - 1] = adj[i - 1] > 0 ? adj[i - 1] / cumSplit : 0;
    }
  }

  const series = { days, pxs: adj };
  byTicker.set(cacheKey, series);
  return series;
}

export function pxAtDate(ticker, targetDate, eodData) {
  const E = eodData || (typeof window !== 'undefined' ? window.AVENIR_EOD : null);
  const W = typeof window !== 'undefined' ? window.AVENIR_EODW : null;
  const tkr = String(ticker || '').toUpperCase();
  const series = getAdjustedEodSeries(tkr, E, W);
  if (!series || !series.pxs.length) return 0;
  const { days, pxs } = series;
  const lastNz = (c, i) => {
    while (i >= 0 && !c[i]) i--;
    return i < 0 ? 0 : Number(c[i]) || 0;
  };
  if (!targetDate) return lastNz(pxs, pxs.length - 1);
  if (days.length && targetDate >= days[0]) {
    let i = days.length - 1;
    while (i > 0 && days[i] > targetDate) i--;
    return lastNz(pxs, i);
  }
  return 0;
}

const MONTHS_ID_SHORT = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

export function fmtDateShortId(d) {
  const a = String(d || '').split('-');
  if (a.length !== 3) return String(d || '');
  return `${Number(a[2])} ${MONTHS_ID_SHORT[Number(a[1]) - 1] || a[1]}`;
}

export function fmtDateLongId(d) {
  const a = String(d || '').split('-');
  if (a.length !== 3) return String(d || '');
  return `${Number(a[2])} ${MONTHS_ID_SHORT[Number(a[1]) - 1] || a[1]} ${a[0]}`;
}

function groupMovementRows(rows, kongloDir, eodData) {
  const res = [];
  kongloDir.forEach((g) => {
    const rr = rows
      .filter((r) => g.tk[r.t] && isMemberOfKongloGroup(g, r.inv))
      .map((r) => ({ ...r }));
    let beli = 0;
    let jual = 0;
    let nBeli = 0;
    let nJual = 0;
    const emitenSet = new Set();
    rr.forEach((r) => {
      const lastPx = pxAtDate(r.t, null, eodData);
      r.rp = r.ds * lastPx;
      emitenSet.add(r.t);
      if (r.ds > 0) {
        beli += r.rp;
        nBeli++;
      } else {
        jual += r.rp;
        nJual++;
      }
    });
    rr.sort((a, b) => Math.abs(b.rp) - Math.abs(a.rp));
    res.push({
      g,
      rows: rr,
      beli,
      jual,
      nBeli,
      nJual,
      net: beli + jual,
      gross: beli - jual,
      nEmiten: emitenSet.size,
    });
  });

  res.sort((a, b) => {
    const pa = PIN_GROUPS.indexOf(a.g.label);
    const pb = PIN_GROUPS.indexOf(b.g.label);
    if (pa >= 0 || pb >= 0) return (pa < 0 ? 99 : pa) - (pb < 0 ? 99 : pb);
    return b.gross - a.gross;
  });
  return res;
}

export function computeKongloMove1(satuSeries, idxA, idxB, kongloDir, eodData) {
  const A = satuSeries?.[idxA];
  const B = satuSeries?.[idxB];
  if (!A || !B) return { groups: [], ket: '' };
  const tk = new Set([...Object.keys(A.issuers || {}), ...Object.keys(B.issuers || {})]);
  const rows = [];
  tk.forEach((t) => {
    const la = {};
    const ki = {};
    (A.issuers?.[t] || []).forEach((x) => {
      const k = normalizeInvestorName(x.investor);
      if (!la[k]) la[k] = { sh: 0, p: 0, inv: x.investor };
      la[k].sh += Number(x.shares || 0);
      la[k].p += Number(x.pct || 0);
    });
    (B.issuers?.[t] || []).forEach((x) => {
      const k = normalizeInvestorName(x.investor);
      if (!ki[k]) ki[k] = { sh: 0, p: 0, inv: x.investor };
      ki[k].sh += Number(x.shares || 0);
      ki[k].p += Number(x.pct || 0);
    });
    Object.keys(ki).forEach((k) => {
      const n = ki[k];
      const p = la[k];
      const ds = n.sh - (p ? p.sh : 0);
      if (ds) {
        rows.push({
          t,
          inv: n.inv,
          dari: p ? p.p : null,
          ke: n.p,
          dp: n.p - (p ? p.p : 0),
          ds,
          jenis: p ? (ds > 0 ? 'Tambah' : 'Kurangi') : 'Baru',
        });
      }
    });
    Object.keys(la).forEach((k) => {
      if (ki[k]) return;
      const p = la[k];
      rows.push({
        t,
        inv: p.inv,
        dari: p.p,
        ke: null,
        dp: -p.p,
        ds: -p.sh,
        jenis: 'Keluar',
      });
    });
  });
  return {
    groups: groupMovementRows(rows, kongloDir, eodData),
    ket: `${A.date} → ${B.date}`,
  };
}

export function computeKongloMove5(snapshots, idxA, idxB, kongloDir, eodData) {
  if (!Array.isArray(snapshots) || !snapshots.length) return { groups: [], ket: '' };
  const slice = snapshots.slice(idxA, idxB + 1);
  const out = {};
  slice.forEach((s) => {
    const dLabel = s.dateNow || s.date || '';
    Object.keys(s.issuers || {}).forEach((t) => {
      (s.issuers[t] || []).forEach((r) => {
        const chg = Number(r.change || 0);
        if (!chg) return;
        const k = `${t}|${normalizeInvestorName(r.investor)}`;
        if (!out[k]) {
          out[k] = {
            t,
            inv: r.investor,
            ds: 0,
            hari: 0,
            dari: r.pctPrev ?? null,
            ke: r.pctNow ?? null,
            akhir: dLabel,
            broker: r.broker || '',
            jenis: '',
          };
        }
        const o = out[k];
        o.ds += chg;
        o.hari++;
        o.ke = r.pctNow ?? o.ke;
        o.akhir = dLabel;
        if (o.dari == null) o.dari = r.pctPrev ?? null;
        if (r.pctPrev != null && r.pctNow != null) {
          if (r.pctPrev < 5 && r.pctNow >= 5) o.jenis = 'Masuk ≥5%';
          else if (r.pctPrev >= 5 && r.pctNow < 5) o.jenis = 'Keluar <5%';
        }
      });
    });
  });
  const rows = Object.values(out).map((o) => {
    o.dp = o.ke != null && o.dari != null ? o.ke - o.dari : null;
    if (!o.jenis) o.jenis = o.ds > 0 ? 'Tambah' : 'Kurangi';
    return o;
  });
  const firstLabel = snapshots[idxA]?.dateNow || snapshots[idxA]?.date || '';
  const lastLabel = snapshots[idxB]?.dateNow || snapshots[idxB]?.date || '';
  return {
    groups: groupMovementRows(rows, kongloDir, eodData),
    ket: idxA === idxB ? firstLabel : `${firstLabel} → ${lastLabel}`,
  };
}

const _splitFactorCache = new WeakMap();

function getSplitFactorsByTicker(sr) {
  if (!Array.isArray(sr) || sr.length < 2) return null;
  if (_splitFactorCache.has(sr)) return _splitFactorCache.get(sr);

  const monthTotals = new Map();
  sr.forEach((s, i) => {
    const issuers = s?.issuers || {};
    Object.keys(issuers).forEach((t) => {
      const tkr = t.toUpperCase();
      let sumSh = 0;
      let sumPct = 0;
      (issuers[t] || []).forEach((e) => {
        const sh = Number(e?.shares || 0);
        const pct = Number(e?.pct || 0);
        if (sh > 0 && pct > 0) {
          sumSh += sh;
          sumPct += pct;
        }
      });
      if (sumPct > 1.0 && sumSh > 0) {
        if (!monthTotals.has(tkr)) monthTotals.set(tkr, new Array(sr.length).fill(0));
        monthTotals.get(tkr)[i] = sumSh / (sumPct / 100);
      }
    });
  });

  const monthFactors = {};
  const monthDates = sr.map((s) => s?.date || '');
  monthTotals.forEach((arr, tkr) => {
    let latestTot = 0;
    for (let i = arr.length - 1; i >= 0; i--) {
      if (arr[i] > 0) {
        latestTot = arr[i];
        break;
      }
    }
    if (!latestTot) return;
    const fArr = new Array(sr.length).fill(1);
    let hasSplit = false;
    for (let i = 0; i < arr.length; i++) {
      if (arr[i] > 0) {
        const rawRatio = latestTot / arr[i];
        if (rawRatio >= 1.8 || rawRatio <= 0.55) {
          const rounded = Math.round(rawRatio);
          fArr[i] = (rounded >= 2 && Math.abs(rawRatio - rounded) < 0.02 * rawRatio) ? rounded : rawRatio;
          hasSplit = true;
        }
      }
    }
    if (hasSplit) {
      // Backfill earlier missing months with the earliest known split factor
      let carry = 1;
      for (let i = fArr.length - 1; i >= 0; i--) {
        if (arr[i] > 0) carry = fArr[i];
        else fArr[i] = carry;
      }
      monthFactors[tkr] = fArr;
    }
  });

  const res = { monthFactors, monthDates };
  _splitFactorCache.set(sr, res);
  return res;
}

function getSplitFactorAtDate(splitMap, tkr, isoDate) {
  const fArr = splitMap?.monthFactors?.[tkr];
  const dates = splitMap?.monthDates;
  if (!fArr || !dates || !dates.length) return 1;
  if (!isoDate || isoDate <= dates[0]) return fArr[0] || 1;
  for (let i = dates.length - 1; i >= 0; i--) {
    if (dates[i] && dates[i] <= isoDate) return fArr[i] || 1;
  }
  return fArr[0] || 1;
}

export function buildPrdAktivitas(entityObj, rawData, historyData, eodData) {
  const nk = normalizeInvestorName(entityObj?.name || entityObj?.nama || '');
  const isGroup = !!entityObj?.isGroup;
  const matchFn = entityObj?.matchFn || ((n) => normalizeInvestorName(n) === nk);
  const okTicker = (t) => !entityObj?.tikMap || !!entityObj.tikMap[t];

  const sr = rawData?.monthlyData?.satu || historyData?.monthlyData?.satu || [];
  const splitMap = getSplitFactorsByTicker(sr);
  const dly = [];

  // 1. Laporan IDX (POJK 4/2024)
  const lapIdx = [
    ...(Array.isArray(rawData?.laporanIdx) ? rawData.laporanIdx : []),
    ...(Array.isArray(rawData?.laporan_idx) ? rawData.laporan_idx : []),
    ...(Array.isArray(historyData?.laporanIdx) ? historyData.laporanIdx : []),
    ...(Array.isArray(historyData?.laporan_idx) ? historyData.laporan_idx : []),
    ...(Array.isArray(PRD_EXTRAS?.LAPORAN_IDX) ? PRD_EXTRAS.LAPORAN_IDX : []),
    ...(typeof window !== 'undefined' && Array.isArray(window.LAPORAN_IDX) ? window.LAPORAN_IDX : []),
  ];
  const seenLap = new Set();
  lapIdx.forEach((L) => {
    if (!L || !okTicker(L.ticker) || !matchFn(L.pelapor)) return;
    (L.transaksi || []).forEach((x) => {
      const k = `${L.nomor || ''}|${L.ticker}|${x.tanggal}|${x.saham}`;
      if (seenLap.has(k)) return;
      seenLap.add(k);
      const beli = /pembel|beli|penambahan/i.test(String(x.jenis || ''));
      dly.push({
        t: String(L.ticker).toUpperCase(),
        d: x.tanggal,
        ds: beli ? Number(x.saham || 0) : -Number(x.saham || 0),
        px: Number(x.harga || 0) || null,
        sum: `Laporan IDX${x.tujuan ? ` · ${x.tujuan}` : ''}`,
      });
    });
  });

  // 2. Riset Perpindahan Kepemilikan Avenir (dampak === 'Transaksi')
  const splitParties = (x) =>
    String(x || '')
      .split(/;|\s+\+\s+/)
      .map((z) => z.replace(/\(.*?\)/g, '').trim())
      .filter((z) => z.length > 2);

  const pindahList = (typeof window !== 'undefined' && Array.isArray(window.AVENIR_PINDAH) && window.AVENIR_PINDAH.length)
    ? window.AVENIR_PINDAH
    : (Array.isArray(PRD_EXTRAS?.AVENIR_PINDAH) ? PRD_EXTRAS.AVENIR_PINDAH : []);

  pindahList.forEach((x) => {
    if (!x || !x.d || x.dampak !== 'Transaksi' || !x.saham) return;
    const lbl = isGroup ? (entityObj.name || entityObj.nama) : null;
    const ke = splitParties(x.ke);
    const dari = splitParties(x.dari);
    const beli = (lbl && x.gk === lbl) || ke.some(matchFn);
    const jual = (lbl && x.gd === lbl) || (dari.length === 1 && dari.some(matchFn));
    if (beli === jual) return;
    String(x.t || '')
      .split(/;\s*/)
      .forEach((t) => {
        const tkr = t.trim().toUpperCase();
        if (tkr && okTicker(tkr)) {
          dly.push({
            t: tkr,
            d: x.d,
            ds: beli ? Number(x.saham) : -Number(x.saham),
            px: null,
            sum: `${x.jenis || 'Transaksi'} · ${beli ? `dari ${x.dari}` : `ke ${x.ke}`}`,
          });
        }
      });
  });

  // 3. KSEI >= 5% harian (dedup +-4 hari terhadap sumber 1-2)
  const snaps = [
    ...(rawData?.insiderData?.snapshots || []),
    ...(historyData?.insiderData?.snapshots || historyData?.snapshots || []),
  ];
  const seenDates = new Set();
  snaps.forEach((sn) => {
    const d = toIsoDate(sn.dateNow || sn.date);
    if (!d || seenDates.has(d)) return;
    seenDates.add(d);
    Object.keys(sn.issuers || {}).forEach((t) => {
      const tkr = t.toUpperCase();
      if (!okTicker(tkr)) return;
      (sn.issuers[t] || []).forEach((r) => {
        if (r.source && /laporan\s*idx/i.test(String(r.source))) return;
        const chg = Number(r.change || 0);
        if (!chg || !matchFn(r.investor)) return;
        const dup = dly.some(
          (z) =>
            z.t === tkr &&
            Math.abs(Date.parse(z.d) - Date.parse(d)) <= 4 * 864e5 &&
            Math.sign(z.ds) === Math.sign(chg)
        );
        if (dup) return;
        dly.push({ t: tkr, d, ds: chg, px: null, sum: 'KSEI ≥5% harian' });
      });
    });
  });

  // 4. Sisa KSEI 1% bulanan (dinormalisasi ke unit saham pasca-split agar selaras dengan harga EOD)
  dly.forEach((x) => {
    const f = getSplitFactorAtDate(splitMap, x.t, x.d);
    if (f !== 1) {
      x.ds *= f;
      if (x.px) x.px /= f;
    }
  });

  const rows = [];
  const shAtMonth = (i, t) => {
    if (!okTicker(t)) return 0;
    const l = sr[i]?.issuers?.[t] || [];
    let x = 0;
    l.forEach((e) => {
      if (matchFn(e.investor)) x += Number(e.shares || 0);
    });
    const f = splitMap?.monthFactors?.[t]?.[i] || 1;
    return x * f;
  };

  const tickers = new Set();
  sr.forEach((s) => Object.keys(s.issuers || {}).forEach((t) => tickers.add(t.toUpperCase())));

  for (let i = 1; i < sr.length; i++) {
    const d0 = sr[i - 1].date;
    const d1 = sr[i].date;
    tickers.forEach((t) => {
      const a = shAtMonth(i - 1, t);
      const b = shAtMonth(i, t);
      if (!a && !b) return;
      let ds = b - a;
      dly.forEach((x) => {
        if (x.t === t && x.d > d0 && x.d <= d1) ds -= x.ds;
      });
      if (Math.abs(ds) > Math.max(0.5, 0.002 * Math.max(a, b))) {
        rows.push({
          t,
          d: d1,
          d0,
          ds,
          px: null,
          sum: `KSEI 1% bulanan, tanpa tanggal pasti (${fmtDateShortId(d0)}–${fmtDateShortId(d1)})`,
        });
      }
    });
  }

  dly.forEach((x) => rows.push({ ...x }));
  rows.forEach((r) => {
    const px = r.px || pxAtDate(r.t, r.d, eodData) || pxAtDate(r.t, null, eodData);
    r.v = Math.abs(r.ds) * px;
    r.beli = r.ds > 0;
  });

  return rows;
}

export function porsiAtMonth(entityObj, ticker, monthIdx, rawData, historyData) {
  const sr = rawData?.monthlyData?.satu || historyData?.monthlyData?.satu || [];
  const list = sr[monthIdx]?.issuers?.[ticker] || [];
  const nk = normalizeInvestorName(entityObj?.name || entityObj?.nama || '');
  const matchFn = entityObj?.matchFn || ((n) => normalizeInvestorName(n) === nk);
  let p = 0;
  list.forEach((e) => {
    if (matchFn(e.investor)) p += Number(e.pct || 0);
  });
  return p;
}

export function computePrdReturn(entityObj, holdList, rawData, historyData, eodData, precomputedAktivitas = null) {
  const E = eodData || (typeof window !== 'undefined' ? window.AVENIR_EOD : null);
  if (!E || !Array.isArray(E.days) || !E.days.length) return null;
  const ev = precomputedAktivitas || buildPrdAktivitas(entityObj, rawData, historyData, E);

  // Use the exact same time-weighted 1Y series as the detail chart so card & chart always match
  const tw = computeTimeWeightedVsIhsg(entityObj, holdList, ev, E);
  if (tw && Array.isArray(tw.portPoints) && tw.portPoints.length >= 2) {
    return tw.portPoints[tw.portPoints.length - 1][1];
  }

  const lastDay = E.days[E.days.length - 1];
  const parts = lastDay.split('-');
  const oneYearAgo = `${Number(parts[0]) - 1}-${parts[1]}-${parts[2]}`;

  let now = 0;
  let then = 0;
  (holdList || []).forEach((h) => {
    const tkr = (h.ticker || h.t || '').toUpperCase();
    const sh = Number(h.shares ?? h.sh ?? h.saham ?? h.s ?? 0);
    if (!tkr || sh <= 0) return;
    const isNew = porsiAtMonth(entityObj, tkr, 0, rawData, historyData) === 0;
    const buyDates = isNew
      ? ev.filter((r) => r.t === tkr && r.ds > 0).map((r) => r.d).sort()
      : [];
    const p0 = buyDates.length ? pxAtDate(tkr, buyDates[0], E) : pxAtDate(tkr, oneYearAgo, E);
    const p1 = pxAtDate(tkr, null, E);
    if (p0 > 0 && p1 > 0) {
      now += sh * p1;
      then += sh * p0;
    }
  });
  return then > 0 ? 100 * (now / then - 1) : null;
}

export function getAvIHSG(eodData = null) {
  const E = eodData || (typeof window !== 'undefined' ? window.AVENIR_EOD : null);
  if (E && E.ihsg && Array.isArray(E.ihsg.d) && E.ihsg.d.length && Array.isArray(E.ihsg.c)) {
    return E.ihsg;
  }
  if (typeof window !== 'undefined' && window.AVENIR_IHSG && Array.isArray(window.AVENIR_IHSG.d)) {
    return window.AVENIR_IHSG;
  }
  return PRD_EXTRAS?.AVENIR_IHSG || null;
}

export function computeTimeWeightedVsIhsg(entityObj, holdList, aktivitasRows, eodData) {
  const ih = getAvIHSG(eodData);
  const E = eodData || (typeof window !== 'undefined' ? window.AVENIR_EOD : null);
  const W = typeof window !== 'undefined' ? window.AVENIR_EODW : null;
  if (!ih || !Array.isArray(ih.d) || !E || !Array.isArray(E.days) || !E.days.length) return null;

  const idx = {};
  ih.d.forEach((d, i) => {
    idx[d] = Number(ih.c[i] || 0);
  });

  const lastDay = E.days[E.days.length - 1];
  const oneYearAgo = `${Number(lastDay.slice(0, 4)) - 1}${lastDay.slice(4)}`;
  const combinedDays = [
    ...((W && Array.isArray(W.days)) ? W.days.filter((d) => d < E.days[0]) : []),
    ...E.days,
  ];
  let lastIhsg = 0;
  const ihsgFirstDay = ih.d[0] || '';
  combinedDays.forEach((d) => {
    if (idx[d] > 0) {
      lastIhsg = idx[d];
    } else if (lastIhsg > 0 && d >= ihsgFirstDay) {
      idx[d] = lastIhsg;
    }
  });
  let dias = combinedDays.filter((d) => idx[d] > 0 && d >= oneYearAgo);
  if (dias.length < 8) dias = combinedDays.filter((d) => idx[d] > 0).slice(-8);
  if (dias.length < 2) return null;

  const ev = aktivitasRows || [];
  const shAt = (tkr, shNow, d) => {
    let x = shNow;
    for (let i = 0; i < ev.length; i++) {
      if (ev[i].t === tkr && ev[i].d > d) x -= ev[i].ds;
    }
    return Math.max(0, x);
  };

  let nav = 1;
  const i0 = idx[dias[0]];
  const portPoints = [[dias[0], 0]];
  const ihsgPoints = [[dias[0], 0]];

  for (let i = 1; i < dias.length; i++) {
    let a0 = 0;
    let a1 = 0;
    (holdList || []).forEach((h) => {
      const tkr = (h.ticker || h.t || '').toUpperCase();
      const shNow = Number(h.shares ?? h.sh ?? h.saham ?? h.s ?? 0);
      const q = shAt(tkr, shNow, dias[i - 1]);
      if (!q) return;
      const p0 = pxAtDate(tkr, dias[i - 1], E);
      const p1 = pxAtDate(tkr, dias[i], E);
      if (p0 > 0 && p1 > 0) {
        a0 += q * p0;
        a1 += q * p1;
      }
    });
    if (a0 > 0) nav *= a1 / a0;
    portPoints.push([dias[i], 100 * (nav - 1)]);
    ihsgPoints.push([dias[i], 100 * (idx[dias[i]] / i0 - 1)]);
  }

  return {
    startDate: dias[0],
    endDate: dias[dias.length - 1],
    portPoints,
    ihsgPoints,
    portRet: portPoints[portPoints.length - 1][1],
    ihsgRet: ihsgPoints[ihsgPoints.length - 1][1],
  };
}

