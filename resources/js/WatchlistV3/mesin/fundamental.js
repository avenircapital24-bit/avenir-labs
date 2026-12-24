// Laporan keuangan dari emiten_financials: menyamakan satuan dan mata uang, lalu menghitung rasio TTM.
const KOLOM = ['kode', 'year', 'quarter', 'currency', 'unit', 'rev', 'ebt', 'np', 'npp', 'as', 'lb', 'eq', 'ibd', 'cfo', 'cfi', 'sh'];
const ALIRAN = ['rev', 'ebt', 'ni', 'cfo', 'cfi'];
const num = x => x == null || x === '' || !Number.isFinite(Number(x)) ? null : Number(x);
const BATAS = Math.log(4);

/* Kolom unit di database berisi "full" meski banyak emiten tersimpan dalam ribuan, jutaan, atau USD.
   Skalanya ditentukan dengan mencocokkan ekuitas ke nilai buku per saham x saham tercatat, lalu berantai ke periode
   sebelumnya. Periode yang tidak cocok dengan skala mana pun tidak dipakai. */
function skala(row, acuan, kurs) {
  if (!row.eq || !acuan || Math.sign(row.eq) !== Math.sign(acuan)) return null;
  const usd = kurs.get(row.t);
  let best = null;
  for (const mata of ['IDR', 'USD']) {
    if (mata === 'USD' && !usd) continue;
    for (const k of [1, 1e3, 1e6, 1e9]) {
      const f = k * (mata === 'USD' ? usd[0] : 1);
      const d = Math.abs(Math.log(row.eq * f / acuan)) + (mata === (row.currency || 'IDR') ? 0 : 0.35); // utamakan mata uang yang tertulis
      if (!best || d < best.d) best = { d, saldo: f, alir: k * (mata === 'USD' ? usd[1] : 1) };
    }
  }
  return best.d <= BATAS ? best : null;
}

/** Deret kuartalan per emiten dalam rupiah penuh. t = year * 4 + kuartal - 1. */
export function susunLaporan(laporan, kursRows, emiten, saham) {
  const kurs = new Map(kursRows.map(([y, q, tutup, rata]) => [y * 4 + q - 1, [tutup, rata || tutup]]));
  const per = new Map();
  for (const a of laporan) {
    const r = Object.fromEntries(KOLOM.map((k, i) => [k, i < 5 && i !== 1 ? a[i] : num(a[i])]));
    const q = Number(String(r.quarter).replace(/\D/g, ''));
    if (!(q >= 1 && q <= 4)) continue;
    r.t = r.year * 4 + q - 1; r.q = q; r.ni = r.npp ?? r.np;
    if (!per.has(r.kode)) per.set(r.kode, new Map());
    const m = per.get(r.kode), lama = m.get(r.t);
    if (!lama || (lama.eq == null && r.eq != null)) m.set(r.t, r);
  }
  const out = {}, tolak = [];
  for (const m of emiten) {
    const rows = per.get(m.code), ls = saham(m.code), bv = num(m.book_value);
    if (!rows || !ls || !bv) continue;
    let acuan = bv * ls;
    const T = [...rows.keys()].sort((a, b) => b - a), D = new Map();
    for (const t of T) {
      const r = rows.get(t), s = skala(r, acuan, kurs);
      if (!s) { tolak.push([m.code, t]); continue; }
      const x = { t, q: r.q, eq: r.eq * s.saldo, lb: r.lb == null ? null : r.lb * s.saldo, as: r.as == null ? null : r.as * s.saldo, ibd: r.ibd == null ? null : r.ibd * s.saldo };
      for (const k of ALIRAN) x[k] = r[k] == null ? null : r[k] * s.alir; // kumulatif sejak awal tahun
      D.set(t, x); acuan = x.eq;
    }
    if (D.size) out[m.code] = D;
  }
  return { data: out, tolak };
}

const kuartal = (D, t, k) => { const a = D.get(t), b = D.get(t - 1); if (!a || a[k] == null) return null; return a.q === 1 ? a[k] : b && b[k] != null ? a[k] - b[k] : null; };
/* Pendapatan kumulatif tidak mungkin mengecil di tahun yang sama. Bila terjadi (umumnya bank), rasio pendapatannya dikosongkan. */
const pendapatanRapi = (D, i) => { for (let t = i; t > i - 8; t--) { const x = kuartal(D, t, 'rev'); if (x != null && x < 0) return false; } return true; };
/* TTM = setahun penuh lalu + tahun berjalan - periode sama setahun lalu. */
export function ttm(D, t, k) {
  const a = D.get(t);
  if (!a || a[k] == null) return null;
  if (a.q === 4) return a[k];
  const penuh = D.get(t - a.q), lalu = D.get(t - 4);
  return penuh && lalu && penuh[k] != null && lalu[k] != null ? penuh[k] + a[k] - lalu[k] : null;
}
export const labelPeriode = t => `${t % 4 + 1}Q${String(Math.floor(t / 4)).slice(2)}`;
export const terakhir = D => Math.max(...D.keys());
const tumbuh = (a, b) => a != null && b != null && b > 0 ? 100 * (a / b - 1) : null;
export const sektorKeuangan = m => /financ|bank|insur|keuangan|asuran/i.test((m.sector || '') + ' ' + (m.sub_industry || ''));

/** Rasio untuk tab Investing. Emiten tanpa laporan dua kuartal terakhir tidak ikut. */
export function rasioInvesting(data, emiten, harga, saham) {
  const semua = Object.values(data).map(terakhir), baru = Math.max(...semua.filter(t => semua.filter(x => x === t).length >= 50)), out = {};
  for (const m of emiten) {
    const D = data[m.code], px = harga(m.code), sh = saham(m.code);
    if (!D || !px || !sh) continue;
    const i = terakhir(D), L = D.get(i), ni = ttm(D, i, 'ni');
    if (i < baru - 1 || ni == null) continue;
    const ni1 = ttm(D, i - 4, 'ni'), ni3 = ttm(D, i - 12, 'ni'), ebt = ttm(D, i, 'ebt'), rapi = pendapatanRapi(D, i), rev = rapi ? ttm(D, i, 'rev') : null, cfo = ttm(D, i, 'cfo'), cfi = ttm(D, i, 'cfi');
    const mcap = px * sh, pajak = ebt ? Math.max(0, Math.min(0.45, 1 - ni / ebt)) : 0.22, keu = sektorKeuangan(m);
    const ev = L.lb == null ? null : mcap + L.lb;
    out[m.code] = {
      symbol: m.code, name: m.name, sector: m.sector, period: labelPeriode(i), isFinancial: keu, price: px, mcap,
      roe: L.eq > 0 ? 100 * ni / L.eq : null, per: ni > 0 ? mcap / ni : null, pbv: L.eq > 0 ? mcap / L.eq : null,
      der: L.eq > 0 && L.lb != null ? L.lb / L.eq : null, npm: marjin(ni, rev), ni_ttm: ni,
      eps_yoy: tumbuh(ni, ni1), eps_cagr3: ni > 0 && ni3 > 0 ? 100 * ((ni / ni3) ** (1 / 3) - 1) : null, rev_yoy: rapi ? tumbuh(kuartal(D, i, 'rev'), kuartal(D, i - 4, 'rev')) : null,
      roic: ebt != null && L.lb != null && L.eq + L.lb > 0 ? 100 * ebt * (1 - pajak) / (L.eq + L.lb) : null, liab: L.lb,
      fcf_ttm: cfo != null && cfi != null ? cfo + cfi : null, cfo_q: kuartal(D, i, 'cfo'), cash_conv: cfo != null && ni ? cfo / ni : null,
      ev_ebit: ev != null && ebt > 0 ? ev / ebt : null,
    };
  }
  return { periode: labelPeriode(baru), data: out };
}
/* Laba bersih di atas 10 kali pendapatan (perusahaan investasi, pendapatan hampir nol) bukan marjin yang bisa dibaca. */
function marjin(ni, rev) { const m = rev > 0 && ni != null ? 100 * ni / rev : null; return m == null || Math.abs(m) > 1000 ? null : m; }

/** Pertumbuhan untuk AI Screener: kumulatif tahun berjalan terhadap periode sama setahun lalu, dan TTM. */
export function pertumbuhan(D, keu) {
  const i = terakhir(D), a = D.get(i), b = D.get(i - 4), rev = ttm(D, i, 'rev'), ni = ttm(D, i, 'ni');
  return {
    report_period: labelPeriode(i),
    profit_growth: tumbuh(a.ni, b?.ni), profit_growth_ttm: tumbuh(ni, ttm(D, i - 4, 'ni')), revenue_growth: keu ? null : tumbuh(a.rev, b?.rev),
    npm_ttm: keu ? null : marjin(ni, rev), der: keu || a.ibd == null || !(a.eq > 0) || a.ibd > (a.lb ?? 0) * 1.01 ? null : a.ibd / a.eq,
  };
}
