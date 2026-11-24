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
    // 3. Nama perusahaan emiten cocok dengan nama investor
    else if (compNorm && (invNorm === compNorm || invNorm.includes(compNorm) || compNorm.includes(invNorm))) {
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
  const series = eod.c[t];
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





