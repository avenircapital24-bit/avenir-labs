// Quant Lab: dua deret dalam satu grafik dengan dua sumbu, beserta korelasinya.
import { angka, saklar, strip } from '../WatchlistV3/tampilan/alat.js';
import { deret } from './grafik.js';
import { bukaPemilih, isiTombol, tombolPemilih } from './pemilih.js';
import { hariBulan, hariTgl, keHari, kunciBulan, num, tanda } from './format.js';

const min = v => v < 0 ? '−' : '', a = Math.abs;
const TEKS = {
  bn: v => 'US$' + num(v, 0) + ' miliar', bps: v => num(v, 1) + ' bp', f1n: v => num(v, 1), usd: v => 'US$' + num(v, 0), usd2: v => 'US$' + num(v, 2), f2: v => num(v, 2), idr: v => num(v, 0), tri: v => 'US$' + num(v, 2) + ' T', pct: v => min(v) + num(a(v), 2) + '%', pp: v => tanda(v, 2),
};
const akhiran = { pct: '%' };
const SUMBER = {
  SBN10: 'DJPPR Kementerian Keuangan, riset Avenir', IHSG: 'BEI', BI: 'Bank Indonesia', INF: 'BPS', M2ID: 'Bank Indonesia', CADEV: 'Bank Indonesia', EMP: 'hitungan Avenir', PHK: 'model Avenir', BIFF: 'Bank Indonesia, Federal Reserve', BIZD: 'Alpha Vantage', BKLN: 'Alpha Vantage', KRE: 'Alpha Vantage', NDFI: 'FRED', SLOOS: 'FRED', CDS: 'riset Avenir, Bloomberg', TIPS: 'US Treasury', BE: 'US Treasury', DXR: 'FRED', SAHM: 'hitungan Avenir dari BLS', GOLD: 'Alpha Vantage', CU: 'Alpha Vantage', WTI: 'Alpha Vantage', BTC: 'Alpha Vantage', JPY: 'Alpha Vantage', IDR: 'Bank Indonesia (JISDOR), Alpha Vantage', M2: 'FRED', M2Y: 'FRED', Y10: 'US Treasury', Y2: 'US Treasury', S102: 'US Treasury', S103: 'US Treasury', EFFR: 'Federal Reserve', CPI: 'BLS', UN: 'BLS', CUAU: 'Alpha Vantage',
};
/** Nama singkat di pemilih, supaya satu baris di HP. Nama lengkapnya tampil di grafik. */
const PENDEK = {
  INF: 'Inflasi', EFFR: 'Fed funds', DXR: 'Dolar broad', BIFF: 'Selisih BI dan Fed', M2ID: 'Pertumbuhan M2', CDS: 'CDS 5Y', EMP: 'Tekanan valas', PHK: 'Peluang BI Rate naik', SBN10: 'SBN 10Y', Y10: 'UST 10Y', Y2: 'UST 2Y', NDFI: 'Kredit nonbank', BKLN: 'Pinjaman leveraged', KRE: 'Bank regional', BE: 'Breakeven 10Y', CUAU: 'Tembaga/emas', BIZD: 'BDC', M2Y: 'Pertumbuhan M2', CPI: 'Inflasi CPI', SLOOS: 'Kredit ketat', TIPS: 'Imbal hasil riil 10Y', SAHM: 'Sahm', UN: 'Pengangguran',
};
const RENTANG = [['3', '3T'], ['5', '5T'], ['10', '10T'], ['maks', 'Maks']];

export function buatSilang(Q) {
  /** Harga pasar ditulis dengan tanggalnya, rilis bulanan dengan bulannya. */
  const waktu = k => Q.tgl?.[k] ? hariTgl(keHari(Q.tgl[k])) : kunciBulan(Q.last[k]);
  const nama = k => Q.lab[k][0], gabung = (a, b) => `${a} dan ${/^([A-Z0-9]{2,}|Bitcoin|Fed|Sahm)/.test(b) ? b : b[0].toLowerCase() + b.slice(1)}`, judul = c => gabung(nama(c.a), nama(c.b)), pendek = k => PENDEK[k] || nama(k), singkat = c => gabung(pendek(c.a), pendek(c.b));
  const grup = [...new Set(Q.ch.map(c => c.g))].map(g => [g.replace(' & ', ' dan '), Q.ch.filter(c => c.g === g).map(c => ({ id: c.id, nama: singkat(c), cari: judul(c) }))]);
  let pilih = Q.ch[0].id, rentang = 'maks';
  const kartu = () => `<section class="wl-kartu"><div class="dm-alat">${tombolPemilih('silang', singkat(Q.ch.find(c => c.id === pilih)), 'Pasangan data')}<div data-silang-rentang></div></div><div class="wl-grafik" data-silang-grafik></div><div data-silang-angka></div><p class="dm-sumber" data-silang-sumber></p></section>`;
  function lukis(host) {
    const c = Q.ch.find(x => x.id === pilih), A = Q.s[c.a], B = c.lag ? Q.s[c.b].map(p => [p[0] + c.lag * 30.44, p[1]]) : Q.s[c.b], fa = Q.lab[c.a][2], fb = Q.lab[c.b][2], akhir = Math.max(A.at(-1)[0], B.at(-1)[0]);
    const dari = Math.max(A[0][0], B[0][0], rentang === 'maks' ? -Infinity : akhir - rentang * 365.25), potong = t => t.filter(p => p[0] >= dari), $ = s => host.querySelector(s);
    isiTombol($('[data-pemilih]'), singkat(c), 'Pasangan data');
    $('[data-silang-rentang]').innerHTML = saklar('silangr', RENTANG, rentang, 'Rentang grafik');
    // Skala log (Bitcoin): digambar sebagai log, dibaca sebagai nilai aslinya.
    const lg = c.la ? Math.log10 : v => v, bk = c.la ? v => 10 ** v : v => v;
    deret($('[data-silang-grafik]'), {
      seri: [{ nama: nama(c.a), warna: 'var(--wl-sedang)', kiri: true, titik: potong(A).map(p => [p[0], lg(p[1])]), teks: v => TEKS[fa](bk(v)) }, { nama: nama(c.b) + (c.lag ? `, digeser ${c.lag} bulan` : '') + (c.ib ? ', sumbu dibalik' : ''), warna: 'var(--wl-biru)', titik: potong(B), balik: !!c.ib, teks: TEKS[fb] }],
      sumbu: (v, d) => num(v, d) + (akhiran[fb] || ''), sumbuKiri: (v, d) => c.la ? num(bk(v), 0) : num(v, d) + (akhiran[fa] || ''), tanggal: hariBulan, toleransi: 40, tinggi: host.clientWidth > 900 ? 320 : 0, label: judul(c),
    });
    $('[data-silang-angka]').innerHTML = strip([angka(nama(c.a), TEKS[fa](A.at(-1)[1]), waktu(c.a)), angka(nama(c.b), TEKS[fb](Q.s[c.b].at(-1)[1]), waktu(c.b)), angka('Korelasi 36 bulan', tanda(c.c36, 2)), angka('Korelasi penuh', tanda(c.c, 2), 'sejak ' + kunciBulan(c.n0)), ...(c.d ? [angka(c.d[2], tanda(c.d[0], 2), kunciBulan(c.d[1]))] : [])]);
    $('[data-silang-sumber]').textContent = 'Sumber: ' + [...new Set([c.a, c.b].map(k => Q.sumber?.[k] || SUMBER[k]))].join(', ');
  }
  return {
    kartu, lukis,
    klik(host, b) {
      if (b.dataset.pemilih === 'silang') bukaPemilih(b, { judul: 'Pilih pasangan data', nilai: pilih, grup, saatPilih: id => { pilih = id; lukis(host); } });
      else if (b.dataset.silangr) { rentang = b.dataset.silangr; lukis(host); }
    },
  };
}
