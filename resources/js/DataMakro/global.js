// Data Makro Global: isi tiap tab.
import { angka, batang, csv, nada, saklar, strip, tabel, unduh } from '../WatchlistV3/tampilan/alat.js';
import { garisKecil } from '../WatchlistV3/tampilan/grafik.js';
import { esc } from '../WatchlistV3/format.js';
import { LAMA, arah, bacaan, barisProyeksi, daftar, kartu, pilahan, utama, wadah } from './alat.js';
import { bendera } from './bendera.js';
import { deret, kuadran, kurva, peta } from './grafik.js';
import { hariBulan, hariKuartal, hariTgl, keHari, keIso, kunciBulan, num, tanda } from './format.js';
import { buatSeri } from './seri.js';
import { buatSilang } from './silang.js';

const H = 'var(--wl-utama)', B = 'var(--wl-biru)', K = 'var(--wl-sedang)', M = 'var(--wl-turun)', WARNA = [K, B, H, M];
const persen = v => num(v, 2) + '%', sp = (v, d) => num(v, d) + '%', warna = (v, d = 2, u = '') => v == null ? '–' : `<span class="${nada(v)}">${tanda(v, d)}${u}</span>`;
/** Imbal hasil naik berarti harga obligasi turun, jadi warnanya dibalik. */
const bp = v => v == null ? '–' : `<span class="${nada(-v)}">${tanda(v, 0)}</span>`;
const skorZ = z => `<span class="wl-skor${Math.abs(z) >= 2 ? ' lemah' : ''}">${tanda(z, 2)}</span>`;
const kuartal = q => String(q).replace(/^Q([1-4]) (?:20)?(\d\d)$/, '$1Q$2');
const TENOR = ['3M', '2Y', '5Y', '10Y', '30Y'], lipat = n => `<b class="dm-lipat">${n}</b>`;

export const INFO = {
  proyeksi: ['Proyeksi model', 'Keluaran model statistik Avenir, bukan konsensus analis. Pita menunjukkan rentang 68% dan 95%.'],
  skenario: ['Skenario kurva', 'Perubahan harga obligasi per tenor bila imbal hasil bergeser sesuai skenario, dihitung dari durasi. Hipotetis, bukan proyeksi.'],
  taylor: ['Aturan Taylor', 'Perkiraan suku bunga dari CPI YoY dan pengangguran. Hasilnya bergantung pada asumsi r* dan u*.'],
  resesi: ['Peluang resesi 12 bulan', 'Dihitung Avenir dengan koefisien model probit NY Fed dari selisih UST 10Y dan 3M. Bukan seri resmi NY Fed. Sinyal 2023 sampai 2024 tidak diikuti resesi.'],
  pca: ['Faktor kurva', 'PCA perubahan harian imbal hasil tiga tahun. Level menggeser seluruh kurva, slope mengubah kemiringannya.'],
  z: ['z-score dan persentil', 'Posisi nilai terakhir terhadap 252 hari perdagangan terakhir.'],
  korelasi: ['Korelasi return bulanan', 'Dihitung dari 36 bulan terakhir. Mendekati +1 bergerak searah, mendekati −1 berlawanan.'],
};

export function buatGlobal(ctx, { statis: X, live }) {
  const { D, seri: S, Q, hitung: Z, aset: A } = X, akhir = a => a[a.length - 1], g = (h, n) => h.querySelector(`[data-g="${n}"]`), per = keHari(D.asof);
  const effr = D.ff_kini.nilai, effr0 = D.ff_dulu.nilai, cpi = D.cpi_yoy_sep, riil = effr - cpi, sp10 = D.spreads['2s10s'], T = D.tbl;
  const gabung = (a, b) => { const m = new Map(b); return a.filter(p => m.has(p[0])).map(p => [p[0], (p[1] - m.get(p[0])) * 100]); }, rata3 = a => a.slice(2).map((p, i) => [p[0], (a[i][1] + a[i + 1][1] + p[1]) / 3]);
  const s = (nama, titik, w = H, o = {}) => ({ nama, titik, warna: w, ...o }), putus = (nama, titik, w = K) => s(nama, titik, w, { putus: true });
  const pdb = akhir(D.q), sp5 = D.eq[0], ind = D.ind, bl = p => hariBulan(keHari(p)), hr = p => hariTgl(keHari(p)), kq = p => hariKuartal(keHari(p));
  const bln = { tanggal: hariBulan }, blnHari = { tanggal: d => d >= 20788 ? hariTgl(d) : hariBulan(d) }, sel = (d, u) => ({ ubah: 'selisih', desimal: d, satuanUbah: u, sumbu: num });
  const seri = buatSeri([
    ['u10', 'UST 10 tahun', 'Suku bunga', () => [s('UST 10Y', S['10Y'], B)], 'US Treasury'], ['u2', 'UST 2 tahun', 'Suku bunga', () => [s('UST 2Y', S['2Y'])], 'US Treasury'],
    ['curve', 'Kemiringan kurva', 'Suku bunga', () => [s('10Y dan 2Y', gabung(S['10Y'], S['2Y']), K), s('10Y dan 3M', gabung(S['10Y'], S['3M']), B)], 'US Treasury', { teks: v => num(v, 0) + ' bp', nol: true, ...sel(0, ' bp') }],
    ['effr', 'Fed funds dan UST 2 tahun', 'Suku bunga', () => [s('Fed funds', S.EFFR, H, { jenis: 'tangga' }), s('UST 2Y', S['2Y'], K)], 'Federal Reserve, US Treasury', blnHari], ['walcl', 'Neraca The Fed', 'Suku bunga', () => [s('Total aset', S.WALCL, B)], 'FRED', { teks: v => `US$${num(v, 2)} T`, sumbu: num, ubah: 'persen' }],
    ['cpi', 'Inflasi CPI YoY', 'Harga', () => [s('CPI', S.CPI, M), putus('Rata-rata 3 bulan', rata3(S.CPI))], 'BLS', bln], ['ccpi', 'CPI inti YoY', 'Harga', () => [s('CPI inti', S.CCPI, M), putus('CPI', S.CPI)], 'BLS', bln], ['cpce', 'PCE inti YoY', 'Harga', () => [s('PCE inti', S.CPCE, M), putus('CPI inti', S.CCPI)], 'BEA', bln],
    ['ret', 'Penjualan ritel YoY', 'Konsumen', () => [s('Penjualan ritel', S.RET), putus('Rata-rata 3 bulan', rata3(S.RET))], 'Sensus AS', { ...bln, nol: true }], ['rpce', 'Konsumsi riil YoY', 'Konsumen', () => [s('Konsumsi riil', S.RPCE), putus('Rata-rata 3 bulan', rata3(S.RPCE))], 'BEA', { ...bln, nol: true }],
    ['un', 'Pengangguran', 'Tenaga kerja', () => [s('Pengangguran', S.UN), putus('Rata-rata 3 bulan', rata3(S.UN))], 'BLS', { ...bln, teks: v => num(v, 1) + '%' }], ['nfp', 'Nonfarm payrolls, rata-rata 12 bulan', 'Tenaga kerja', () => [s('Per bulan', S.NFP)], 'BLS', { ...bln, teks: v => tanda(v, 0) + 'K', nol: true, ...sel(0, 'K') }],
    ['icsa', 'Klaim pengangguran mingguan', 'Tenaga kerja', () => [s('Klaim awal', S.ICSA, B), putus('Rata-rata 4 minggu', S.ICSA4)], 'Departemen Tenaga Kerja AS', { teks: v => num(v, 0) + 'K', ...sel(0, 'K') }], ['jol', 'Lowongan kerja JOLTS', 'Tenaga kerja', () => [s('Lowongan', S.JOL)], 'BLS', { ...bln, teks: v => num(v, 2) + ' juta', ...sel(2, ' juta') }],
    ['jwg', 'Selisih lowongan dan penganggur', 'Tenaga kerja', () => [s('% angkatan kerja', S.JWG)], 'BLS', { ...bln, teks: v => tanda(v, 2) + ' pp', nol: true, ...sel(2, ' pp') }], ['gdp', 'PDB riil YoY', 'Ekonomi', () => [s('PDB riil', S.GDP, H, { bulat: true })], 'BEA', { tanggal: hariKuartal, toleransi: 60 }],
    ['wti', 'Minyak WTI', 'Komoditas', () => [s('WTI', S.WTI, K)], 'EIA', { teks: v => 'US$' + num(v, 2), sumbu: num, ubah: 'persen' }],
  ].map(([id, nama, grup, f, sumber, o = {}]) => ({ id, nama, grup, sumber, ubah: 'bp', sumbu: sp, ...o, seri: f })), 'u10');
  const silang = buatSilang(X.silang);

  /* Indeks saham dunia */
  const indeks = X.indeks.map(r => ({ nama: r[1], v: r[4], nilai: r[3], tgl: r[5].replace('*', ''), grup: r[6].split(' '), lon: r[7], lat: r[8], pendek: r[9], dx: r[10], dy: r[11], jangkar: r[12], bendera: r[2], lama: r[13] }));
  const daftarIndeks = L => `<ul class="dm-indeks">${L.map(r => `<li>${bendera(r.bendera)}<div><b>${esc(r.nama)}</b><small>${esc(r.tgl)}${r.lama ? LAMA : ''}</small></div><div><b>${num(r.nilai, 2)}</b>${warna(r.v, 2, '%')}</div></li>`).join('')}</ul>`;
  const atribusi = X.atribusi ? `<p class="dm-sumber">${esc(X.atribusi)}</p>` : '';
  const lukisPeta = h => peta(g(h, 'peta'), { MP: X.peta, titik: indeks.filter(r => r.lon != null) });

  /** Tiap baris menulis tanggal datanya sendiri, karena rilisnya tidak terbit bersamaan. */
  function baca() {
    const naik = effr - effr0, laju = ind.cpi3m.nilai - cpi, dd = sp5.dd ?? 0;
    return [
      ['Kebijakan', ...(naik > 0.05 ? ['Pengetatan', 'turun'] : naik < -0.05 ? ['Pelonggaran', 'naik'] : ['Ditahan', 'sedang']), `Fed funds ${persen(effr)}`, `per ${hr(D.ff_kini.per)}, dari ${persen(effr0)} pada ${bl(D.ff_dulu.per)}`],
      ['Kurva', ...(sp10.last < 0 ? ['Terbalik', 'turun'] : sp10.pct <= 20 ? ['Mendatar', 'sedang'] : sp10.pct >= 80 ? ['Curam', 'sedang'] : ['Normal', 'naik']), `Selisih 10Y dan 2Y ${sp10.last} bp`, `persentil ${sp10.pct}, per ${hariTgl(per)}`],
      ['Inflasi', ...(laju > 0.2 ? ['Menguat lagi', 'turun'] : laju < -0.2 ? ['Mereda', 'naik'] : cpi > 3 ? ['Masih tinggi', 'turun'] : ['Terkendali', 'naik']), `CPI ${persen(cpi)}`, `${bl(ind.cpi.per)}, laju 3 bulan ${persen(ind.cpi3m.nilai)}`],
      ['Pertumbuhan', ...(pdb.gdp_yoy >= 2 ? ['Di atas tren', 'naik'] : pdb.gdp_yoy >= 1 ? ['Di bawah tren', 'sedang'] : ['Lemah', 'turun']), `PDB ${persen(pdb.gdp_yoy)}`, `${kuartal(pdb.q)}, pengangguran ${num(D.un, 1)}% di ${bl(ind.un.per)}`],
      ['Selera risiko', ...(dd <= -10 ? ['Lemah', 'turun'] : dd <= -3 ? ['Melemah', 'sedang'] : ['Kuat', 'naik']), `S&amp;P 500 ${tanda(dd)}% dari puncak`, `per ${hr(sp5.per || D.eqd)}`],
    ];
  }
  function ringkasan(h) {
    h.innerHTML = utama(live, [['ust_10y', 'UST 10 tahun', 'u10'], ['ust_2y', 'UST 2 tahun', 'u2'], ['t10y2y', 'Selisih 10Y dan 2Y', 'curve'], ['ust_3m', 'UST 3 bulan'], ['ust_5y', 'UST 5 tahun'], ['ust_30y', 'UST 30 tahun'], ['effr', 'Fed funds', 'effr'], ['us_cpi_yoy', 'Inflasi CPI AS', 'cpi'], ['us_unrate', 'Pengangguran AS', 'un'], ['vix', 'VIX'], ['dxy_broad', 'Dolar broad'], ['wti', 'Minyak WTI', 'wti']]) +
      kartu('Indeks global', `<div class="dm-indeks-global">${wadah('peta')}${daftarIndeks(indeks.filter(r => r.grup.includes('u')).slice(0, 6))}</div>`, { aksi: '<button type="button" class="wl-tautan" data-ke="pasar">Semua indeks</button>' }) +
      `${kartu('Bacaan', bacaan(baca()))}
      <p class="dm-sumber">Sebagian data diambil lewat FRED. This product uses the FRED® API but is not endorsed or certified by the Federal Reserve Bank of St. Louis. <a href="https://fred.stlouisfed.org/docs/api/terms_of_use.html" target="_blank" rel="noopener">Ketentuan FRED</a></p>${atribusi}`;
    lukisPeta(h);
  }
  function indikator(h) {
    const v = [['PDB riil YoY', tanda(pdb.gdp_yoy) + '%', kuartal(pdb.q)], ...(ind.pdbqoq ? [['PDB riil QoQ disetahunkan', tanda(ind.pdbqoq.nilai, 1) + '%', kq(ind.pdbqoq.per)]] : []), ['Inflasi CPI YoY', persen(cpi), bl(ind.cpi.per)], ['CPI 3 bulan disetahunkan', persen(ind.cpi3m.nilai), bl(ind.cpi3m.per)], ['CPI MoM', tanda(ind.cpimom.nilai) + '%', bl(ind.cpimom.per)], ['CPI inti YoY', persen(akhir(S.CCPI)[1]), hariBulan(akhir(S.CCPI)[0])], ['Pengangguran, rata-rata 3 bulan', `${num(D.un, 1)}%, ${persen(D.un_3m)}`, bl(ind.un.per)], ...(ind.nfp ? [['Payrolls sebulan', `${tanda(ind.nfp.nilai, 0)}K`, bl(ind.nfp.per)]] : []), ['Payrolls per bulan, rata-rata 12 bulan', `${tanda(akhir(S.NFP)[1], 0)}K`, hariBulan(akhir(S.NFP)[0])], ['Penjualan ritel YoY', `${tanda(akhir(S.RET)[1], 1)}%`, hariBulan(akhir(S.RET)[0])], ['Penjualan ritel YoY, rata-rata 3 bulan', `${tanda(akhir(rata3(S.RET))[1], 1)}%`, hariBulan(akhir(S.RET)[0])], ['Indikator Sahm, ambang 0,5', num(D.sahm, 2), bl(ind.un.per)], ['Fed funds riil', tanda(riil) + '%', hr(D.ff_kini.per)], ['UST 10 tahun riil', tanda(T['10Y'].last - cpi) + '%', hariTgl(per)]];
    h.innerHTML = `<div class="wl-dua">${kartu('Indikator ekonomi AS', tabel(['Indikator', 'Terakhir', 'Periode'], v.map(([a, b, c]) => [lipat(a), `<b>${b}</b>`, c]), 'Indikator ekonomi AS'))}${kartu('Pertumbuhan dan inflasi', wadah('kuadran'))}</div>`;
    kuadran(g(h, 'kuadran'), { titik: D.q.map(q => ({ nama: kuartal(q.q), x: q.gdp_yoy, y: q.cpi })), batas: [2, 2], sudut: ['Stagflasi', 'Memanas', 'Resesi', 'Ideal'], label: 'PDB dan inflasi AS per kuartal' });
  }
  const PJ = { cpi: ['Inflasi CPI', M], un: ['Pengangguran', H], u10: ['UST 10Y', B] };
  let pj = 'cpi';
  function proyeksi(h) {
    const o = X.P[pj], [nama, w] = PJ[pj];
    h.querySelector('[data-pj-isi]').innerHTML = saklar('pj', Object.entries(PJ).map(([k, v]) => [k, v[0]]), pj, 'Yang diproyeksikan');
    deret(g(h, 'pj'), { seri: [s(nama, o.hist, w), s('Proyeksi', [[o.lastd, o.last, o.last, o.last, o.last, o.last], ...o.fc], w, { putus: true, pita: true, lewatPertama: true })], teks: persen, sumbu: sp, tanggal: hariBulan, batas: o.lastd, awal: o.lastd, toleransi: 20, label: 'Proyeksi ' + nama });
    h.querySelector('[data-pj-tabel]').innerHTML = tabel(['Horizon', 'Proyeksi', 'Rentang 68%', 'Rentang 95%'], barisProyeksi([3, 6, 12].map(k => o.fc[k - 1]), persen, p => hariBulan(p[0])), 'Proyeksi ' + nama);
  }
  function konsensus(h) {
    const sel = c => `${c[2] ? `<b class="${arah[c[2]]}">${esc(c[0])}</b>` : esc(c[0])}${c[1] ? `<small>${esc(c[1])}</small>` : ''}`;
    h.innerHTML = kartu('Jadwal rilis AS', tabel(['Rilis', 'Jadwal, WIB', 'Sebelumnya'], X.rilis.map(b => [lipat(esc(b[0][0])) + (b[0][1] ? `<span class="wl-nama">${esc(b[0][1])}</span>` : ''), ...b.slice(1).map(sel)]), 'Jadwal rilis data AS')) +
      `<div class="wl-dua lebar">${kartu('Proyeksi', `<div data-pj-isi></div>${wadah('pj')}<div data-pj-tabel></div>`, { label: 'Model Avenir', info: 'proyeksi' })}${kartu('Aktual dibanding konsensus', tabel(['Data', 'Aktual', 'Konsensus', 'Selisih'], X.kejutan.map(b => [lipat(esc(b[0][0])), b[1][0], b[2][0], `<span class="${arah[b[3][2]]}">${b[3][0]}</span>`]), 'Aktual dibanding konsensus'))}</div>`;
    proyeksi(h);
  }

  /* Obligasi */
  let banding = '1Y';
  const nilaiBanding = { '1M': '1 bulan lalu', '3M': '3 bulan lalu', '1Y': '1 tahun lalu' };
  function lukisKurva(h) {
    h.querySelector('[data-banding-isi]').innerHTML = saklar('banding', Object.entries(nilaiBanding), banding, 'Bandingkan dengan');
    kurva(g(h, 'kurva'), { kategori: TENOR, awal: 3, seri: [{ nama: 'Terkini', warna: H, nilai: TENOR.map(k => D.curve.now[k]) }, { nama: hariTgl(keHari(D.ref[banding])), warna: B, putus: true, nilai: TENOR.map(k => D.curve[banding][k]) }], teks: persen, sumbu: sp, label: 'Kurva imbal hasil US Treasury' });
  }
  /** Perubahan harga per skenario = −durasi × perubahan imbal hasil, obligasi par per tenor. */
  function skenario(polos = false) {
    const f = polos ? v => +v.toFixed(2) : v => warna(v), bulat = d => v => polos ? +v.toFixed(d) : num(v, d);
    const Y = D.curve.now, n = { '2Y': 2, '5Y': 5, '10Y': 10, '30Y': 30 }, k = Object.keys(n);
    const dur = (y, t) => { const r = y / 100; return (1 - 1 / (1 + r / 2) ** (2 * t)) / r; };
    const titik = [[0.25, Y['3M']], [2, Y['2Y']], [5, Y['5Y']], [10, Y['10Y']], [30, Y['30Y']]], sisip = t => { for (let i = 1; i < titik.length; i++) if (t <= titik[i][0]) { const [a, ya] = titik[i - 1], [b, yb] = titik[i]; return ya + (yb - ya) * (t - a) / (b - a); } };
    const carry = t => Y[t] - Y['3M'] + (Y[t] - sisip(n[t] - 1)) * dur(sisip(n[t] - 1), n[t] - 1), harga = (t, d) => -dur(Y[t], n[t]) * d / 100;
    return [['Durasi', ...k.map(t => bulat(2)(dur(Y[t], n[t])))], ...[['Paralel +50 bp', 50, 50, 50, 50], ['Paralel −50 bp', -50, -50, -50, -50], ['Fed naik lagi (bear flattener)', 40, 25, 10, 0], ['Fed berbalik (bull steepener)', -60, -40, -20, -10], ['Premi tenor naik (bear steepener)', 0, 15, 35, 50]].map(([nm, ...d]) => [nm, ...d.map((x, i) => f(harga(k[i], x)))]), ['Carry dan roll-down 12 bulan', ...k.map(t => f(carry(t)))], ['Kenaikan imbal hasil impas (bp)', ...k.map(t => bulat(0)(carry(t) / dur(Y[t], n[t]) * 100))]];
  }
  const KEMIRINGAN = [['2s10s', 'Selisih 10Y dan 2Y'], ['10s3m', 'Selisih 10Y dan 3M'], ['30s10s', 'Selisih 30Y dan 10Y']];
  const csvPapan = () => [['Instrumen', 'Satuan', 'Satuan perubahan', 'Terakhir', '1 pekan', '1 bulan', '3 bulan', 'YTD', 'z-score', 'Persentil', 'Terendah 1 tahun', 'Tertinggi 1 tahun', 'Per'],
    ...TENOR.map(k => { const t = T[k]; return [`UST ${k}`, '%', 'bp', t.last, t.d1w, t.d1m, t.d3m, t.ytd, t.z, t.pct, t.lo, t.hi, D.asof]; }), ...KEMIRINGAN.map(([k, n]) => { const t = D.spreads[k]; return [n, 'bp', '', t.last, '', '', '', '', t.z, t.pct, t.min, t.max, D.asof]; }),
    ['Minyak WTI', 'US$ per barel', '%', D.wti.last, D.wti.d1w, D.wti.d1m, D.wti.d3m, D.wti.ytd, D.wti.z, D.wti.pct, D.wti.lo, D.wti.hi, D.wti.date]];
  function obligasi(h) {
    const w = D.wti, pw = v => warna(v, 1, '%');
    h.innerHTML = kartu('Papan skor', tabel(['Instrumen', 'Terakhir', '1 pekan', '1 bulan', '3 bulan', 'YTD', 'z-score', 'Persentil', 'Rentang 1 tahun', 'Tren 1 tahun'], [
      ...TENOR.map(k => { const t = T[k], id = { '2Y': 'u2', '10Y': 'u10' }[k]; return [id ? `<button type="button" class="wl-kode" data-seri="${id}">UST ${k}</button>` : `<b>UST ${k}</b>`, `<b>${persen(t.last)}</b>`, bp(t.d1w), bp(t.d1m), bp(t.d3m), bp(t.ytd), skorZ(t.z), t.pct, `${num(t.lo)}–${num(t.hi)}`, garisKecil(t.spark, 'Tren UST ' + k)]; }),
      ...KEMIRINGAN.map(([k, n]) => { const t = D.spreads[k]; return [`<button type="button" class="wl-kode dm-lipat" data-seri="curve">${n}</button>`, `<b>${t.last} bp</b>`, '–', '–', '–', '–', skorZ(t.z), t.pct, `${num(t.min, 0)}–${num(t.max, 0)}`, garisKecil(t.spark, n)]; }),
      [`<button type="button" class="wl-kode dm-lipat" data-seri="wti">Minyak WTI</button><span class="wl-nama">${hr(w.date)}</span>`, `<b>US$${num(w.last, 2)}</b>`, pw(w.d1w), pw(w.d1m), pw(w.d3m), pw(w.ytd), skorZ(w.z), w.pct, `${num(w.lo)}–${num(w.hi)}`, garisKecil(w.spark, 'Tren WTI')],
    ], 'Papan skor suku bunga AS'), { info: 'z', ket: `perubahan dalam bp, WTI dalam persen, per ${hariTgl(per)}`, aksi: '<button type="button" class="wl-tautan" data-csv="papan">Unduh CSV</button>' }) +
      `<div class="wl-dua">${kartu('Kurva Treasury', `<div data-banding-isi></div>${wadah('kurva')}`)}${kartu('Skenario kurva', tabel(['Perubahan harga, %', '2Y', '5Y', '10Y', '30Y'], skenario().map(([n, ...v]) => [lipat(n), ...v]), 'Skenario kurva Treasury'), { label: 'Simulasi', info: 'skenario', aksi: '<button type="button" class="wl-tautan" data-csv="skenario">Unduh CSV</button>' })}</div>`;
    lukisKurva(h);
  }

  /* Pasar */
  const PASAR = [['indeks', 'Indeks'], ['aset', 'Aset'], ['kinerja', 'Kinerja'], ['korelasi', 'Korelasi']], KINERJA = [['Kredit', ['KRE', 'BIZD', 'BKLN']], ['Komoditas', ['WTI', 'GOLD', 'SILVER', 'CU']], ['Valas', ['DXR', 'EUR', 'JPY', 'IDR']], ['Kripto', ['BTC', 'GOLD']]];
  const nama = Object.fromEntries(A.rows.map(r => [r.k, r.n]));
  let bagianPasar = 'indeks', grupAset = 'Ekuitas AS', kinerja = 1;
  const PASAR_ISI = {
    indeks: h => { h.innerHTML = kartu('Peta indeks', wadah('peta')) + `<div class="wl-kisi dm-tiga">${[['as', 'Asia'], ['eu', 'Eropa'], ['am', 'Amerika']].map(([k, n]) => kartu(n, daftarIndeks(indeks.filter(r => r.grup.includes(k))))).join('')}</div>${atribusi}`; lukisPeta(h); },
    aset: h => {
      const des = r => r.k === 'EUR' ? 4 : ['BTC', 'IDR', 'CU'].includes(r.k) ? 0 : 2, G = ['Ekuitas AS', ...A.grp], bunga = grupAset === 'Suku bunga AS', f = v => bunga ? v == null ? '–' : bp(v) : warna(v, 2, '%');
      const baris = grupAset === 'Ekuitas AS' ? D.eq.map(e => [`<b>${esc(e.n)}</b><span class="wl-nama">${hr(e.per || D.eqd)}</span>`, num(e.l, 2), f(e.nov), '–', f(e.ytd), '–', '–', f(e.dd)]) : A.rows.filter(r => r.g === grupAset).map(r => [`<b>${esc(r.n)}</b><span class="wl-nama">${kunciBulan(r.m)}</span>`, bunga ? persen(r.v) : num(r.v, des(r)), f(r.m1), f(r.m3), f(r.ytd), f(r.y1), r.vol == null ? '–' : bunga ? r.vol : num(r.vol, 1) + '%', f(r.dd)]);
      h.innerHTML = `<div class="dm-geser-pilihan">${saklar('aset', G.map(x => [esc(x), esc(x)]), esc(grupAset), 'Kelompok aset')}</div>` + kartu(esc(grupAset), tabel(['Aset', 'Terakhir', '1 bulan', '3 bulan', 'YTD', '1 tahun', 'Volatilitas', 'Dari puncak'], baris, grupAset), { ket: bunga ? 'perubahan dalam bp' : grupAset === 'Ekuitas AS' ? '1 bulan = November' : '', aksi: '<button type="button" class="wl-tautan" data-csv="aset">Unduh CSV</button>' });
    },
    kinerja: h => {
      const L = [...D.eq.map(e => [e.n, e.ytd]), ...A.rows.filter(r => r.t === 'p' && r.ytd != null).map(r => [r.n, r.ytd])].sort((a, b) => b[1] - a[1]), mx = Math.max(...L.map(x => Math.abs(x[1]))), ks = KINERJA[kinerja][1];
      h.innerHTML = `<div class="wl-dua">${kartu('Kinerja 12 bulan', `<div class="dm-geser-pilihan">${saklar('kinerja', KINERJA.map((x, i) => [i, x[0]]), kinerja, 'Kelompok aset')}</div>${wadah('kinerja')}`, { ket: 'awal = 100' })}${kartu('Kinerja sejak awal 2026', `<div class="dm-dua-arah">${L.map(([n, v]) => `<div><span>${esc(n)}</span><i><b class="${v >= 0 ? 'naik' : 'turun'}" style="width:${(Math.abs(v) / mx * 50).toFixed(1)}%"></b></i><em>${warna(v, 1, '%')}</em></div>`).join('')}</div>`, { ket: `indeks per ${hr(sp5.per || D.eqd)}, lainnya akhir ${[...new Set([A.rows.reduce((a, r) => r.m < a ? r.m : a, '9'), A.rows.reduce((a, r) => r.m > a ? r.m : a, '')])].map(kunciBulan).join(' sampai ')}` })}</div>`;
      deret(g(h, 'kinerja'), { seri: ks.map((k, i) => s(nama[k], A.reb[k], WARNA[i])), teks: v => num(v, 1), sumbu: num, tanggal: hariBulan, toleransi: 20, label: 'Kinerja 12 bulan' });
    },
    korelasi: h => { h.innerHTML = kartu('Korelasi return bulanan', `<div class="dm-korelasi">${tabel(['', ...A.ck.map(k => k[1])], A.ck.map((a, i) => [`<b>${a[1]}</b>`, ...A.ck.map((b, j) => i === j ? '<i>1</i>' : `<i class="${A.c[i][j] >= 0 ? 'naik' : 'turun'}" style="--k:${Math.round(Math.abs(A.c[i][j]) * 60)}%">${tanda(A.c[i][j], 2)}</i>`)]), 'Korelasi return bulanan')}</div>`, { info: 'korelasi', ket: `${kunciBulan(A.c0)} sampai ${kunciBulan(A.c1)}` }); },
  };
  const csvAset = () => [['Kelompok', 'Aset', 'Satuan perubahan', 'Terakhir', '1 bulan', 'November 2026', '3 bulan', 'YTD', '1 tahun', 'Volatilitas', 'Dari puncak', 'Per'],
    ...D.eq.map(e => ['Ekuitas AS', e.n, '%', e.l, '', e.nov ?? '', '', e.ytd ?? '', '', '', e.dd ?? '', e.per || D.eqd]), ...A.rows.map(r => [r.g, r.n, r.g === 'Suku bunga AS' ? 'bp' : '%', r.v, r.m1 ?? '', '', r.m3 ?? '', r.ytd ?? '', r.y1 ?? '', r.vol ?? '', r.dd ?? '', r.m])];
  function pasar(h) { h.innerHTML = pilahan(PASAR, bagianPasar) + '<div data-bagian-isi></div>'; PASAR_ISI[bagianPasar](h.querySelector('[data-bagian-isi]')); }

  /* Quant Lab */
  const QUANT = [['silang', 'Lintas aset'], ['kurva', 'Kurva'], ['risiko', 'Risiko'], ['kebijakan', 'Kebijakan']];
  let bagianQuant = 'silang';
  const QUANT_ISI = {
    silang: h => { h.innerHTML = silang.kartu(); silang.lukis(h); },
    kurva: h => {
      const p = Q.pca, nm = ['Level', 'Slope', 'Ujung pendek'], F = Q.fwd, br = (n, o) => [lipat(n), `${num(o.last, 0)} bp`, skorZ(o.z), o.pct, `${num(o.min, 0)} sampai ${num(o.max, 0)}`];
      h.innerHTML = `<div class="wl-dua">${kartu('Faktor kurva', p.var.map((v, i) => batang(nm[i], v, num(v, 1) + '%')).join('') + wadah('pca'), { info: 'pca', ket: `per ${hr(Q.per.pca)}` })}${kartu('Bentuk kurva', tabel(['Ukuran', 'Terakhir', 'z-score', 'Persentil', 'Rentang 1 tahun'], [br('Butterfly 2, 5, 10Y', Q.fly_2s5s10s), br('Selisih 5Y dan 2Y', Q.s2s5s), br('Selisih 30Y dan 5Y', Q.s5s30s), br('Selisih 30Y dan 10Y', Q.s10s30s)], 'Bentuk kurva') + daftar([['Forward 2Y, 3 tahun', `${persen(F['2y3y'])}, spot 5Y ${persen(F.spot['5Y'])}`], ['Forward 5Y, 5 tahun', `${persen(F['5y5y'])}, persentil ${Q.f5y5y.pct}`], ['Forward 10Y, 20 tahun', `${persen(F['10y20y'])}, spot 30Y ${persen(F.spot['30Y'])}`]]), { info: 'z' })}</div>` + kartu('Forward 5Y, 5 tahun ke depan', wadah('fwd'));
      kurva(g(h, 'pca'), { kategori: TENOR, awal: 4, seri: p.load.map((v, i) => ({ nama: nm[i], warna: [H, B, K][i], nilai: v })), teks: v => tanda(v, 2), sumbu: num, tinggi: 210, label: 'Bobot faktor per tenor' });
      deret(g(h, 'fwd'), { seri: [s('Forward 5y5y', Z.F5Y5Y, B, { isi: false })], teks: persen, sumbu: sp, label: 'Forward 5y5y' });
    },
    risiko: h => {
      const V = Q.vol, C = Q.corr;
      h.innerHTML = `<div class="wl-dua">${kartu('Volatilitas UST 10 tahun, 60 hari', wadah('vol'))}${kartu('Korelasi UST 10 tahun dan WTI, 60 hari', wadah('kor'))}</div><div class="wl-dua">${kartu('Tren', tabel(['Seri', 'Terakhir', 'vs MA50', 'vs MA200', '12 bulan'], ['2Y', '10Y', '30Y'].map(k => { const t = Q.trend[k]; return [`<b>UST ${k}</b>`, persen(t.last), bp(t.d50), bp(t.d200), bp(t.mom12)]; }), 'Tren imbal hasil'), { ket: `dalam bp, per ${hr(Q.per.tren)}` })}
        ${kartu('Volatilitas dan korelasi', tabel(['Ukuran', 'Jangka pendek', '1 tahun'], [['Volatilitas UST 10Y, 20 hari', `${num(V.y10_20, 1)} bp`, `${num(V.y10_1y, 1)} bp`], ['Volatilitas UST 2Y, 20 hari', `${num(V.y2_20, 1)} bp`, `${num(V.y2_1y, 1)} bp`], ['Volatilitas WTI, 20 hari', `${num(V.wti_20, 0)}%`, `${num(V.wti_1y, 0)}%`], ['Korelasi UST 10Y dan WTI, 60 hari', num(C.y10_wti_60, 2), num(C.y10_wti_252, 2)], ['Korelasi UST 10Y dan 2Y, 60 hari', num(C.y10_y2_60, 2), '–']].map(([n, ...v]) => [lipat(n), ...v]), 'Volatilitas dan korelasi'), { ket: `per ${hr(Q.per.vol)}` })}</div>`;
      deret(g(h, 'vol'), { seri: [s('Volatilitas', Z.VOL, M, { isi: true })], teks: v => num(v, 1) + ' bp', sumbu: num, min: 0, label: 'Volatilitas UST 10 tahun' });
      deret(g(h, 'kor'), { seri: [s('Korelasi', Z.CORR, K)], teks: v => tanda(v, 2), sumbu: num, min: -1, max: 1, label: 'Korelasi UST 10 tahun dan WTI' });
    },
    kebijakan: h => {
      const t = Q.taylor, R = X.resesi, k = akhir(R), bar = (n, v) => batang(n, v / 6.5 * 100, persen(v));
      h.innerHTML = `<div class="wl-dua">${kartu('Peluang resesi 12 bulan', strip([angka('Terakhir', num(k[1], 1) + '%', hariBulan(k[0]), k[1] >= 30 ? 'turun' : k[1] >= 20 ? 'sedang' : 'naik'), angka('Selisih 10Y dan 3M', num(k[2] * 100, 0) + ' bp')]) + wadah('resesi'), { label: 'Hitungan Avenir', info: 'resesi' })}${kartu('Fed funds dan aturan Taylor', bar('Fed funds', t.ff) + bar('Taylor, u* 4,2%', t.base) + bar('Taylor, u* 4,5%', t.low) + bar('Taylor, r* 1,0%', t.high) + bar('Hanya inflasi', t.infl_only), { ket: `fed funds per ${hr(D.ff_kini.per)}`, label: 'Model Avenir', info: 'taylor' })}</div>`;
      deret(g(h, 'resesi'), { seri: [s('Peluang resesi', R, K, { isi: true })], teks: v => num(v, 1) + '%', sumbu: sp, min: 0, tanggal: hariBulan, toleransi: 20, ref: [30, 'Ambang 30%'], label: 'Peluang resesi AS' });
    },
  };
  function quant(h) { h.innerHTML = pilahan(QUANT, bagianQuant) + '<div data-bagian-isi></div>'; QUANT_ISI[bagianQuant](h.querySelector('[data-bagian-isi]')); }

  return {
    per, INFO, seri, tab: { ringkasan, indikator, konsensus, obligasi, pasar, seri: h => seri.buka(h), quant },
    klik(h, b, tab) {
      const d = b.dataset, C = { papan: ['papan-skor-as', csvPapan], skenario: ['skenario-kurva-treasury', () => [['Skenario, perubahan harga %', '2Y', '5Y', '10Y', '30Y'], ...skenario(true)]], aset: ['lintas-aset', csvAset] }[d.csv];
      if (C) return unduh(`avenir-${C[0]}-${keIso(per)}.csv`, csv(C[1]()));
      if (d.pj) { pj = d.pj; proyeksi(h); } else if (d.banding) { banding = d.banding; lukisKurva(h); } else if (d.aset) { grupAset = d.aset; pasar(h); } else if (d.kinerja) { kinerja = +d.kinerja; pasar(h); } else if (d.bagian) { if (tab === 'pasar') { bagianPasar = d.bagian; pasar(h); } else { bagianQuant = d.bagian; quant(h); } } else silang.klik(h, b);
    },
  };
}
