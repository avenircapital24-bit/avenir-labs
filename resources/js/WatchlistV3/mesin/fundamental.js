// Rasio dari laporan keuangan yang sudah dirapikan untuk Terminal: rupiah penuh, kurs CMS, satu kuartal per angka. Sumbernya sama dengan
// Terminal, jadi P/E, ROE, dan labanya tidak berbeda antarhalaman.
const KOLOM = ['t', 'rev', 'ebt', 'ni', 'cfo', 'as', 'lb', 'eq', 'ibd', 'revT', 'niT', 'cfoT', 'fcfT', 'ragu'];

/* Satuan yang tertukar (rupiah penuh, ribuan, jutaan) terlihat dari lompatan ribuan kali, jauh di atas perubahan usaha biasa. */
const lompat = (a, b) => a > 0 && b > 0 && Math.max(a / b, b / a) > 100;
const satuanCampur = x => x.as > 0 && Math.max(Math.abs(x.rev || 0), Math.abs(x.ni || 0), Math.abs(x.eq || 0)) > 100 * x.as;
/** Kuartal lama yang satuannya beda dari kuartal sesudahnya dibuang bersama yang lebih lama, jadi pertumbuhannya kosong, bukan ribuan persen. */
function potongSalahSatuan(D) {
  const t = [...D.keys()].sort((a, b) => b - a);
  const i = t.findIndex((x, k) => k && (lompat(D.get(x).as, D.get(t[k - 1]).as) || satuanCampur(D.get(x))));
  if (i > 0) for (const x of t.slice(i)) D.delete(x);
}

/**
 * @param laporan { KODE: [[tahun * 4 + kuartal - 1, ...KOLOM]] }
 * @returns data deret per emiten, dan ragu: emiten yang satuan laporan terakhirnya tidak bisa dipastikan, jadi rasionya tidak dihitung.
 */
export function susunLaporan(laporan) {
  const data = {}, ragu = [];
  for (const [kode, baris] of Object.entries(laporan)) {
    const D = new Map(baris.map(b => [b[0], Object.fromEntries(KOLOM.map((k, i) => [k, b[i] ?? null]))]));
    if (!D.size) continue;
    potongSalahSatuan(D);
    if (D.get(terakhir(D)).ragu || satuanCampur(D.get(terakhir(D)))) ragu.push(kode); else data[kode] = D;
  }
  return { data, ragu: ragu.sort() };
}

const kuartal = (D, t, k) => D.get(t)?.[k] ?? null;
const jumlah = (D, t, n, k) => { let s = 0; for (let i = t - n + 1; i <= t; i++) { const x = kuartal(D, i, k); if (x == null) return null; s += x; } return s; };
/** Empat kuartal terakhir. Yang kuartalnya tidak lengkap memakai TTM Terminal, asal laporannya sudah lebih dari setahun. */
export const ttm = (D, t, k) => jumlah(D, t, 4, k) ?? (D.has(t - 4) ? kuartal(D, t, k + 'T') : null);
/** Kumulatif sejak awal tahun sampai kuartal t. */
const sejakAwal = (D, t, k) => jumlah(D, t, t % 4 + 1, k);
export const labelPeriode = t => `${t % 4 + 1}Q${String(Math.floor(t / 4)).slice(2)}`;
export const akhirKuartal = t => `${Math.floor(t / 4)}-${['03-31', '06-30', '09-30', '12-31'][t % 4]}`;
export const terakhir = D => Math.max(...D.keys());
const tumbuh = (a, b) => a != null && b != null && b > 0 ? 100 * (a / b - 1) : null;
/* Pendapatan nol di salah satu kuartalnya berarti angkanya tidak lengkap, jadi rasio pendapatannya dikosongkan. */
const pendapatan = (D, t) => { for (let i = t - 3; i <= t; i++) if (kuartal(D, i, 'rev') === 0) return null; return ttm(D, t, 'rev'); };
/* Laba bersih di atas 10 kali pendapatan (perusahaan investasi, pendapatan hampir nol) bukan marjin yang bisa dibaca. */
const marjin = (ni, rev) => { const m = rev > 0 && ni != null ? 100 * ni / rev : null; return m == null || Math.abs(m) > 1000 ? null : m; };
export const sektorKeuangan = m => /financ|bank|insur|keuangan|asuran/i.test((m.sector || '') + ' ' + (m.sub_industry || ''));

/** P/E, P/BV, dan ROE dari laporan terakhir. */
export function valuasi(D, mcap) {
  const t = terakhir(D), ni = ttm(D, t, 'ni'), eq = kuartal(D, t, 'eq');
  return { ratio_period: akhirKuartal(t), pe: ni > 0 ? mcap / ni : null, pbv: eq > 0 ? mcap / eq : null, roe: eq > 0 && ni != null ? 100 * ni / eq : null };
}

/** Rasio untuk tab Investing. Emiten tanpa laporan dua kuartal terakhir tidak ikut. */
export function rasioInvesting(data, emiten, harga, saham) {
  const semua = Object.values(data).map(terakhir), ramai = semua.filter(t => semua.filter(x => x === t).length >= 50), out = {};
  if (!ramai.length) return { periode: null, data: out };
  const baru = Math.max(...ramai);
  for (const m of emiten) {
    const D = data[m.code], px = harga(m.code), sh = saham(m.code);
    if (!D || !px || !sh) continue;
    const i = terakhir(D), L = D.get(i), ni = ttm(D, i, 'ni');
    if (i < baru - 1 || ni == null) continue;
    const ni3 = ttm(D, i - 12, 'ni'), ebt = ttm(D, i, 'ebt'), rev = pendapatan(D, i), cfo = ttm(D, i, 'cfo'), mcap = px * sh, pajak = ebt ? Math.max(0, Math.min(0.45, 1 - ni / ebt)) : 0.22, ev = L.lb == null ? null : mcap + L.lb;
    out[m.code] = {
      symbol: m.code, name: m.name, sector: m.sector, period: labelPeriode(i), isFinancial: sektorKeuangan(m), price: px, mcap,
      roe: L.eq > 0 ? 100 * ni / L.eq : null, per: ni > 0 ? mcap / ni : null, pbv: L.eq > 0 ? mcap / L.eq : null,
      der: L.eq > 0 && L.lb != null ? L.lb / L.eq : null, npm: marjin(ni, rev), ni_ttm: ni,
      eps_yoy: tumbuh(ni, ttm(D, i - 4, 'ni')), eps_cagr3: ni > 0 && ni3 > 0 ? 100 * ((ni / ni3) ** (1 / 3) - 1) : null, rev_yoy: rev == null ? null : tumbuh(kuartal(D, i, 'rev'), kuartal(D, i - 4, 'rev')),
      roic: ebt != null && L.lb != null && L.eq + L.lb > 0 ? 100 * ebt * (1 - pajak) / (L.eq + L.lb) : null, liab: L.lb,
      fcf_ttm: L.fcfT, cfo_q: L.cfo, cash_conv: cfo != null && ni ? cfo / ni : null, ev_ebit: ev != null && ebt > 0 ? ev / ebt : null,
    };
  }
  return { periode: labelPeriode(baru), data: out };
}

/** Pertumbuhan untuk AI Screener: kumulatif tahun berjalan terhadap periode sama setahun lalu, dan TTM. */
export function pertumbuhan(D, keu) {
  const i = terakhir(D), a = D.get(i), ni = ttm(D, i, 'ni');
  return {
    report_period: labelPeriode(i),
    profit_growth: tumbuh(sejakAwal(D, i, 'ni'), sejakAwal(D, i - 4, 'ni')), profit_growth_ttm: tumbuh(ni, ttm(D, i - 4, 'ni')), revenue_growth: keu ? null : tumbuh(sejakAwal(D, i, 'rev'), sejakAwal(D, i - 4, 'rev')),
    npm_ttm: keu ? null : marjin(ni, pendapatan(D, i)), der: keu || a.ibd == null || !(a.eq > 0) || a.ibd > (a.lb ?? 0) * 1.01 ? null : a.ibd / a.eq,
  };
}
