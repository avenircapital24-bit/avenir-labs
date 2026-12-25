// Data Makro Indonesia: isi tiap tab.
import { angka, batang, csv, kosong, nada, saklar, strip, tabel, unduh } from '../WatchlistV3/tampilan/alat.js';
import { esc, tgl } from '../WatchlistV3/format.js';
import { arah, asal, bacaan, barisProyeksi, daftar, hidup, kartu, nilaiHidup, nilaiLalu, pilahan, utama, wadah, waktuHidup } from './alat.js';
import { deret, kuadran, kurva } from './grafik.js';
import { hariBulan, hariKuartal, hariRentang, hariTgl, keHari, num, tanda } from './format.js';
import { buatSeri } from './seri.js';
import { buatSilang } from './silang.js';

const H = 'var(--wl-utama)', B = 'var(--wl-biru)', K = 'var(--wl-sedang)', M = 'var(--wl-turun)', N = 'var(--wl-naik)', persen = v => num(v, 2) + '%', TARGET = [1.5, 3.5];
const warna = (v, d = 2, u = '') => `<span class="${nada(v)}">${tanda(v, d)}${u}</span>`;
const INDIKATOR = ['bi_rate', 'cpi_yoy', 'core_cpi_yoy', 'gdp_yoy', 'unemployment_rate', 'ikk', 'retail_sales', 'credit_growth', 'current_account', 'pmi_manufaktur', 'trade_balance', 'cadangan_devisa', 'm2_yoy'];
const NAMA = { bi_rate: 'BI Rate', cpi_yoy: 'Inflasi YoY', core_cpi_yoy: 'Inflasi inti YoY', gdp_yoy: 'PDB YoY', unemployment_rate: 'Pengangguran terbuka', ikk: 'Keyakinan konsumen', retail_sales: 'Penjualan eceran YoY', credit_growth: 'Kredit perbankan YoY', current_account: 'Transaksi berjalan', pmi_manufaktur: 'PMI manufaktur', trade_balance: 'Neraca perdagangan', cadangan_devisa: 'Cadangan devisa', m2_yoy: 'Uang beredar M2 YoY' };

/** Rilis yang selalu punya baris di jadwal: seri, nama, cara mengenalinya di kalender, dan panjang periodenya dalam bulan. */
const RILIS = [
  ['bi_rate', 'Keputusan BI Rate (RDG)', /RDG|BI.?Rate/i], ['cpi_yoy', 'Inflasi', /^(?!.*\binti\b).*(inflasi|\bIHK\b)/i, 1], ['gdp_yoy', 'PDB', /\bPDB\b|pertumbuhan ekonomi/i, 3],
  ['cadangan_devisa', 'Cadangan devisa', /cadangan devisa/i, 1], ['ikk', 'Keyakinan konsumen', /keyakinan konsumen|survei konsumen|\bIKK\b/i, 1], ['trade_balance', 'Neraca perdagangan', /neraca (per)?dagang/i, 1],
];

export const INFO = {
  pembanding: ['Pembanding Avenir', 'Keluaran model Avenir untuk rilis itu, bukan konsensus analis: aturan Taylor untuk BI Rate, proyeksi model untuk inflasi dan PDB, dan tekanan valas untuk cadangan devisa.'],
  proyeksi: ['Proyeksi model', 'Keluaran model statistik Avenir, bukan konsensus analis. Pita menunjukkan rentang 68% dan 95%.'],
  skenario: ['Skenario kurva', 'Perubahan harga obligasi per tenor bila imbal hasil bergeser sesuai skenario. Hipotetis, bukan proyeksi.'],
  taylor: ['Aturan Taylor', 'Perkiraan suku bunga dari inflasi dan kesenjangan output. Hasilnya bergantung pada asumsi suku bunga riil netral (r*).'],
  rdg: ['Peluang keputusan RDG', 'Model logit Avenir dari tekanan valas tiga bulan dan selisih inflasi dari target 2,5%, dilatih pada data sejak 2019.'],
  emp: ['Tekanan pasar valas', 'Indeks EMP dari perubahan kurs dan cadangan devisa. Di atas ambang berarti tekanan pelemahan rupiah tinggi.'],
  stres: ['Indeks stres', 'Rata-rata z-score dari volatilitas IHSG, pelemahan rupiah, drawdown, dan jual bersih asing.'],
};

export function buatIndonesia(ctx, { statis: X, live }) {
  const { S, Q, P, E } = X, akhir = a => a[a.length - 1], g = (h, n) => h.querySelector(`[data-g="${n}"]`), per = X.per;
  // Penerbit tiap tenor: kuotasi harian DJPPR sepanjang 2026, lalu sumber angka terakhirnya di database.
  const RIWAYAT_SBN = { 1: 'riwayat lama riset Avenir, sebagian titik 2025 dan 2026 masih dicocokkan', 5: 'sebelum 2026 riset Avenir' };
  const sumberSbn = n => [...new Set([[5, 10, 15, 20].includes(n) ? 'DJPPR Kementerian Keuangan' : '', hidup(live, `sbn_${n}y`)?.source || '', { 1: RIWAYAT_SBN[1], 3: RIWAYAT_SBN[1], 30: RIWAYAT_SBN[1], 5: RIWAYAT_SBN[5], 10: RIWAYAT_SBN[5] }[n] || ''])].filter(Boolean).join(', ');
  const seri = buatSeri([
    ['bi', 'BI Rate', 'Suku bunga', [{ jenis: 'tangga' }], 'Bank Indonesia'], ['real', 'Suku bunga riil', 'Suku bunga', [{ isi: true, warna: K }], 'Bank Indonesia, BPS', { tanggal: hariBulan, nol: true }],
    ['sbn', 'SBN 10 tahun', 'Suku bunga', [{ warna: B, celah: 45 }], sumberSbn(10), { toleransi: 30 }], ...[1, 3, 5, 15, 20, 30].filter(n => S['sbn' + n]?.length > 1).map(n => ['sbn' + n, `SBN ${n} tahun`, 'Suku bunga', [{ warna: B }], sumberSbn(n), { toleransi: 30 }]),
    ['sbnsl', 'Selisih SBN 10 dan 1 tahun', 'Suku bunga', [{ warna: K, isi: true }], 'hitungan Avenir dari SBN 10 dan 1 tahun', { teks: v => num(v, 0) + ' bp', sumbu: (v, d) => num(v, d), ubah: 'selisih', desimal: 0, satuanUbah: ' bp', nol: true }],
    ['infl', 'Inflasi YoY', 'Ekonomi', [{ warna: M }], 'BPS', { tanggal: hariBulan, pita: TARGET }], ['gdp', 'PDB YoY', 'Ekonomi', [{ bulat: true }], 'BPS', { tanggal: hariKuartal, nol: true, toleransi: 60 }], ['m2', 'M2 YoY', 'Ekonomi', [{ warna: B }], 'Bank Indonesia', { tanggal: hariBulan }],
    ['pmi', 'PMI manufaktur', 'Aktivitas', [{ bulat: true }], 'S&P Global', { tanggal: hariBulan, ...poin(1), ref: [50, 'Batas ekspansi 50'] }], ['ikk', 'Keyakinan konsumen', 'Aktivitas', [{ bulat: true, warna: K }], 'Bank Indonesia', { tanggal: hariBulan, ...poin(1), ref: [100, 'Batas optimistis 100'] }],
    ['cadev', 'Cadangan devisa', 'Eksternal', [{ warna: K, isi: true }], 'Bank Indonesia', { tanggal: hariBulan, teks: v => `US$${num(v, 1)} miliar`, sumbu: num, ubah: 'persen' }], ['nd', 'Neraca perdagangan', 'Eksternal', [{ jenis: 'batang', warna: M, warnaPlus: N }], 'BPS', { tanggal: hariBulan, teks: v => `US$${num(v, 2)} miliar`, sumbu: num, ubah: 'selisih', desimal: 2 }],
    ['ca', 'Transaksi berjalan', 'Eksternal', [{ jenis: 'batang', warna: M, warnaPlus: N }], 'Bank Indonesia', { tanggal: hariKuartal, teks: v => num(v, 1) + '% PDB', toleransi: 60 }], ['cds', 'CDS 5 tahun', 'Eksternal', [{ warna: M }], [...new Set([hidup(live, 'cds_5y')?.source, 'riwayat riset Avenir'])].filter(Boolean).join(', '), { teks: v => num(v, 1) + ' bp', sumbu: num, ubah: 'selisih', satuanUbah: ' bp' }],
    ['idr', 'USD/IDR', 'Pasar', [{ warna: B, isi: true }], 'Bank Indonesia (JISDOR), Alpha Vantage', { teks: v => num(v, 0), sumbu: num, ubah: 'persen' }], ['ihsg', 'IHSG', 'Pasar', [{ isi: true }], 'BEI', { teks: v => num(v, 0), sumbu: num, ubah: 'persen' }],
    ['flow', 'Arus asing kumulatif', 'Pasar', [{ warna: M, isi: true }], `BEI, pasar reguler, dijumlah sejak ${hariTgl(S.flow[0][0])}`, { teks: v => `Rp${num(v, 1)} T`, sumbu: num, ubah: 'selisih', satuanUbah: ' T', nol: true }], ['emp', 'Tekanan valas (EMP)', 'Pasar', [{ jenis: 'batang', warna: B, warnaPlus: M }], 'hitungan Avenir', { tanggal: hariBulan, ...poin(2), ref: [E.emp.thr, `Ambang ${num(E.emp.thr, 0)}`] }],
  ].map(([id, nama, grup, s, sumber, o = {}]) => ({ id, nama, grup, sumber, ubah: 'bp', sumbu: (v, d) => num(v, d) + '%', ...o, seri: () => s.map(q => ({ nama, warna: H, ...q, titik: S[id] })) })), 'bi');
  function poin(d) { return { teks: v => num(v, d), sumbu: num, ubah: 'selisih', desimal: d }; }
  const silang = buatSilang(X.silang);

  /* Ringkasan */
  function ringkasan(h) {
    const inf = akhir(S.infl), pdb = akhir(S.gdp), m2 = akhir(S.m2), cad = akhir(S.cadev);
    h.innerHTML = utama(live, [['bi_rate', 'BI Rate', 'bi'], ['cpi_yoy', 'Inflasi YoY', 'infl'], ['gdp_yoy', 'PDB YoY', 'gdp'], ['usdidr', 'USD/IDR', 'idr', v => num(v, 0)], ['sbn_10y', 'SBN 10 tahun', 'sbn'], ['cadangan_devisa', 'Cadangan devisa', 'cadev']]) +
      `<div class="wl-dua">${kartu('Bacaan', bacaan([['Kebijakan', 'Pengetatan', 'turun', `BI Rate ${persen(Q.taylor.bi)}`, `riil ${tanda(Q.real_bi)}%`], ['Rupiah', ...(Q.idr_1m > 0 ? ['Tertekan', 'turun'] : ['Menguat', 'naik']), `Rp${num(Q.idr, 0)} per US$`, `${tanda(Q.idr_1m)}% sebulan`], ['Inflasi', ...(inf[1] > TARGET[1] ? ['Di atas target', 'turun'] : inf[1] < TARGET[0] ? ['Di bawah target', 'sedang'] : ['Dalam target', 'naik']), persen(inf[1]), hariBulan(inf[0])], ['Pertumbuhan', 'Solid', 'naik', persen(pdb[1]), hariKuartal(pdb[0])], ['Likuiditas', 'Moderat', 'sedang', `M2 ${tanda(m2[1], 1)}%`, `cadangan devisa US$${num(cad[1], 1)} miliar`], ['Arus asing', ...(Q.flow_ytd < 0 ? ['Keluar', 'turun'] : ['Masuk', 'naik']), `Rp${num(Math.abs(Q.flow_ytd), 1)} T`, `${Q.flow_ytd < 0 ? 'jual' : 'beli'} bersih ${hariTgl(S.flow.at(-1)[0]).slice(-4)} di pasar reguler, per ${hariTgl(S.flow.at(-1)[0])}`]]), { ket: `per ${hariTgl(per.idr)}` })}
      ${kartu('USD/IDR', wadah('idr'), { aksi: '<button type="button" class="wl-tautan" data-seri="idr">Buka seri</button>' })}</div>`;
    const batas = per.idr - 365; deret(g(h, 'idr'), { seri: [{ nama: 'USD/IDR', warna: B, isi: true, titik: S.idr.filter(p => p[0] >= batas) }], teks: v => num(v, 0), sumbu: num, label: 'USD/IDR 12 bulan' });
  }
  /* Indikator */
  const barisIndikator = polos => INDIKATOR.map(k => {
    const s = hidup(live, k), nm = NAMA[k];
    if (!s) return polos ? [nm, '', '', '', ''] : [`<b>${nm}</b>`, '–', '–', '–', '<small>Belum tersedia</small>'];
    const beda = s.previous_value == null ? null : s.value - s.previous_value, d = s.unit === 'IDR' ? 0 : 2;
    return polos ? [nm, s.value, s.previous_value ?? '', beda == null ? '' : +beda.toFixed(4), s.period_label || s.as_of_date] : [`<b>${nm}</b><span class="wl-nama">${asal(s)}</span>`, `<b>${nilaiHidup(s)}</b>`, nilaiLalu(s), beda == null ? '–' : warna(beda, d), waktuHidup(s)];
  });
  function indikator(h) {
    h.innerHTML = kartu('Indikator ekonomi', tabel(['Indikator', 'Terakhir', 'Sebelumnya', 'Perubahan', 'Periode'], barisIndikator(), 'Indikator ekonomi'), { aksi: '<button type="button" class="wl-tautan" data-csv="indikator">Unduh CSV</button>' }) +
      `<div class="wl-kisi dm-tiga">${kartu('Pertumbuhan dan inflasi', wadah('kuadran'))}${kartu('PMI manufaktur', wadah('pmi'))}${kartu('Neraca perdagangan', wadah('nd'))}</div>`;
    kuadran(g(h, 'kuadran'), { titik: E.quad.map(q => ({ nama: hariKuartal(q[0]), x: q[1], y: q[2] })), batas: [5, 2.5], sudut: ['Lambat, inflasi tinggi', 'Cepat, inflasi tinggi', 'Lambat, inflasi rendah', 'Cepat, inflasi rendah'], label: 'PDB dan inflasi per kuartal' });
    deret(g(h, 'pmi'), { seri: [{ nama: 'PMI', warna: H, bulat: true, titik: S.pmi.slice(-13) }], teks: v => num(v, 1), sumbu: num, tanggal: hariBulan, ref: [50, 'Batas ekspansi 50'], label: 'PMI manufaktur' });
    deret(g(h, 'nd'), { seri: [{ nama: 'Neraca', jenis: 'batang', warna: M, warnaPlus: N, titik: S.nd.slice(-13) }], teks: v => `US$${num(v, 2)} miliar`, sumbu: num, tanggal: hariBulan, label: 'Neraca perdagangan' });
  }
  /* Konsensus */
  const PJ = { infl: ['Inflasi', M, persen, hariBulan, [3, 6, 12]], gdp: ['PDB', H, persen, hariKuartal, [1, 2, 4]], idr: ['USD/IDR', B, v => num(v, 0), hariBulan, [3, 6, 12]] };
  let pj = 'infl';
  function proyeksi(h) {
    const o = P[pj], [nama, w, teks, tg, hz] = PJ[pj], awal = [o.lastd, o.last, o.last, o.last, o.last, o.last];
    h.querySelector('[data-pj-isi]').innerHTML = saklar('pj', Object.entries(PJ).map(([k, v]) => [k, v[0]]), pj, 'Yang diproyeksikan');
    deret(g(h, 'pj'), { seri: [{ nama, warna: w, titik: o.hist, bulat: pj === 'gdp' }, { nama: 'Proyeksi', warna: w, putus: true, pita: true, lewatPertama: true, titik: [awal, ...o.fc] }], teks, sumbu: pj === 'idr' ? num : (v, d) => num(v, d) + '%', tanggal: tg, batas: o.lastd, awal: o.lastd, toleransi: pj === 'gdp' ? 60 : 20, label: 'Proyeksi ' + nama });
    h.querySelector('[data-pj-tabel]').innerHTML = tabel(['Horizon', 'Proyeksi', 'Rentang 68%', 'Rentang 95%'], barisProyeksi(hz.map(k => o.tab[k]), teks, p => tg(p[0])), 'Proyeksi ' + nama);
  }
  const HARI_INI = Math.floor((Date.now() + 252e5) / 864e5), namaPeriode = (d, n) => n === 3 ? hariKuartal(d) : hariBulan(d);
  /** Angka model untuk satu rilis. Kosong kalau modelnya tidak punya hitungan di periode itu. */
  function pembanding(kunci, hari) {
    if (kunci === 'bi_rate') { const T = Q.taylor, s = Math.round((T.bi - T.base) * 100); return [`Aturan Taylor ${persen(T.base)}`, s === 0 ? 'BI Rate sama dengan aturan' : `BI Rate ${Math.abs(s)} bp di ${s > 0 ? 'atas' : 'bawah'} aturan`]; }
    if (kunci === 'cadangan_devisa') return [`Tekanan valas ${num(E.emp.last)}`, `${hariBulan(keHari(E.emp.lastk + '-01'))}, ambang ${num(E.emp.thr)}`];
    const n = kunci === 'gdp_yoy' ? 3 : 1, p = { cpi_yoy: P.infl, gdp_yoy: P.gdp }[kunci]?.fc.find(p => namaPeriode(p[0], n) === namaPeriode(hari, n));
    return p ? [`Model ${persen(p[1])}`, `rentang 68% ${persen(p[2])} sampai ${persen(p[3])}`] : ['–'];
  }
  /** Periode di kalender ditulis orang, jadi hanya dicocokkan kalau bentuknya dikenali. */
  const periodeCocok = (label, p) => { const k = String(label || '').trim(), q = k.match(/^Q([1-4]) ?20(\d\d)$/i), s = q ? `${q[1]}Q${q[2]}` : k; return !/^[A-Z][a-z]{2} 20\d\d$|^[1-4]Q\d\d$/.test(s) || s === p; };
  /** Rilis berikutnya tiap seri. Periodenya melanjutkan angka terakhir, dan tanggalnya diambil dari kalender kalau sudah ada. */
  function rilisBerikut(L) {
    const lama = d => new Date(d * 864e5), maju = (d, n) => Date.UTC(lama(d).getUTCFullYear(), lama(d).getUTCMonth() + n + 1, 0) / 864e5;
    return RILIS.map(([kunci, nama, pola, bulan]) => {
      const s = hidup(live, kunci), akhirnya = s && keHari(s.as_of_date), hari = s && bulan ? maju(akhirnya, bulan) : null;
      // Rilis yang tanggalnya sudah lewat tetap ditunggu sampai angkanya masuk. RDG dua hari, jadi yang berdekatan dengan angka terakhir dianggap sudah masuk.
      const c = L.filter(c => pola.test(c.event_name) && !c.actual && (!s ? keHari(c.event_date) >= HARI_INI : keHari(c.event_date) > (hari ?? akhirnya + 5)) && (!hari || periodeCocok(c.period_label, namaPeriode(hari, bulan)))).sort((a, b) => a.event_date.localeCompare(b.event_date))[0];
      return { c, nama, periode: hari ? namaPeriode(hari, bulan) : c?.period_label, lalu: s ? [nilaiHidup(s), waktuHidup(s)] : ['–'], model: hari || !bulan ? pembanding(kunci, hari) : ['–'], urut: c ? keHari(c.event_date) : 1e6 };
    }).sort((a, b) => a.urut - b.urut);
  }
  function konsensus(h) {
    const L = (live.calendar || []).filter(c => !c.region || c.region === 'domestik'), depan = rilisBerikut(L), sisa = L.filter(c => !depan.some(d => d.c === c) && (c.actual || keHari(c.event_date) >= HARI_INI));
    const nama = (n, p) => `<b class="dm-lipat">${esc(n)}</b>${p ? `<span class="wl-nama">${esc(p)}</span>` : ''}`, jadwal = c => `${tgl(c.event_date)}${!c.actual && keHari(c.event_date) < HARI_INI ? '<small>Menunggu angka</small>' : `${c.time_wib ? `<small>${esc(c.time_wib)} WIB</small>` : ''}${/perkiraan/i.test(c.source || '') ? '<small>Perkiraan</small>' : ''}`}`, dua = ([a, b]) => `${a}${b ? `<small>${b}</small>` : ''}`;
    h.innerHTML = kartu('Jadwal rilis', tabel(['Rilis', 'Jadwal', 'Konsensus', 'Sebelumnya', 'Pembanding Avenir'], depan.map(d => [nama(d.nama, d.periode), d.c ? jadwal(d.c) : '<small>Tanggalnya belum diumumkan</small>', esc(d.c?.forecast || '–'), dua(d.lalu), dua(d.model)]), 'Jadwal rilis data Indonesia'), { info: 'pembanding' }) +
      (sisa.length ? kartu('Jadwal lainnya', tabel(['Rilis', 'Jadwal', 'Konsensus', 'Sebelumnya', 'Aktual'], sisa.map(c => [nama(c.event_name, c.period_label), jadwal(c), esc(c.forecast || '–'), esc(c.previous || '–'), c.actual ? `<b>${esc(c.actual)}</b>` : '<small>Belum terbit</small>']), 'Jadwal rilis lainnya')) : '') +
      `<div class="wl-dua lebar">${kartu('Proyeksi', `<div data-pj-isi></div>${wadah('pj')}<div data-pj-tabel></div>`, { label: 'Model Avenir', info: 'proyeksi' })}${kartu('Aktual dibanding konsensus', tabel(['Data', 'Aktual', 'Konsensus', 'Selisih'], X.kejutan.map(b => [`<b>${esc(b[0][0])}</b>`, b[1][0], b[2][0], `<span class="${arah[b[3][2]]}">${b[3][0]}</span>`]), 'Aktual dibanding konsensus'))}</div>`;
    proyeksi(h);
  }
  /* Obligasi */
  const barisSkenario = polos => { const f = polos ? v => v : v => warna(v), c = E.scen; return [['Durasi', ...c.dur.map(v => polos ? v : num(v, 2))], ...c.rows.map(([n, v]) => [n, ...v.map(f)]), ['Carry dan roll-down 12 bulan', ...c.carry.map(f)], ['Kenaikan imbal hasil impas (bp)', ...c.be.map(v => polos ? v : num(v, 0))]]; };
  /** Angka ringkas di bawah kurva SBN dan CDS, tiap angka dengan tanggal datanya. */
  function ringkasKurva() {
    const c = E.curve, k = n => c.ten.indexOf(n), a = k(2), b = k(10), bp = v => num(v * 100, 0) + ' bp', beda = v => `<span class="${nada(-v)}">${tanda(v * 100, 0)} bp</span>`, per = i => c.tgl?.[i] ? tgl(c.tgl[i]).slice(0, -5) : hariTgl(X.per.sbn).slice(0, -5), L = [];
    // Dihitung server dari hari yang dimiliki dua-duanya. Data riset lama memang satu tanggal.
    const s = c.tgl ? c.selisih : c.now[a] != null && c.now[b] != null ? { nilai: c.now[b] - c.now[a] } : null;
    if (s) L.push(angka('Selisih 10Y dan 2Y', bp(s.nilai), `per ${s.tgl ? tgl(s.tgl).slice(0, -5) : per(b)}, akhir 2025 ${bp(c.ytd[b] - c.ytd[a])}`));
    if (c.now[a] != null) L.push(angka('SBN 2Y dikurangi BI Rate', `${tanda((c.now[a] - Q.taylor.bi) * 100, 0)} bp`, `per ${per(a)}, BI Rate ${persen(Q.taylor.bi)}`));
    if (c.now[b] != null) L.push(angka('SBN 10Y sejak awal 2026', beda(c.now[b] - c.ytd[b]), `per ${per(b)}${c.now[a] != null ? `, 2Y ${tanda((c.now[a] - c.ytd[a]) * 100, 0)} bp${per(a) === per(b) ? '' : ` per ${per(a)}`}` : ''}`));
    return L.length ? strip(L) : '';
  }
  function ringkasCds() {
    const batas = keHari('2026-01-01'), dulu = S.cds.filter(p => p[0] < batas).at(-1), kini = S.cds.filter(p => p[0] >= batas), z = kini.at(-1); if (!z || !dulu) return '';
    const puncak = kini.reduce((a, p) => p[1] > a[1] ? p : a), v = z[1] - dulu[1];
    return strip([angka('Terakhir', num(z[1], 1) + ' bp', hariTgl(z[0])), angka('Sejak awal 2026', `<span class="${nada(-v)}">${tanda(v, 1)} bp</span>`, `akhir 2025 ${num(dulu[1], 1)} bp`), angka('Puncak 2026', num(puncak[1], 1) + ' bp', hariTgl(puncak[0]))]);
  }
  function obligasi(h) {
    const c = E.curve, i = c.now.map((v, k) => k).filter(k => c.now[k] != null), cds = hidup(live, 'cds_5y'), isi = v => v == null ? '–' : persen(v), pendek = t => t ? tgl(t) : '';
    // Tenor yang angkanya sudah lama tidak ikut digambar, tapi tetap tertulis di tabel dengan tanggalnya.
    const tenor = c.ten.map((t, k) => { const s = hidup(live, `sbn_${t}y`); return [`<b>${t}Y</b>`, c.now[k] != null ? `<b>${persen(c.now[k])}</b>` : isi(s?.value), isi(c.w1[k]) + (c.tglw1?.[k] ? ` <small>${tgl(c.tglw1[k]).slice(0, -5)}</small>` : ''), isi(c.ytd[k]), c.tgl?.[k] ? tgl(c.tgl[k]) : s ? tgl(s.as_of_date) : '–', s && s.as_of_date === c.tgl?.[k] ? esc(s.source) : [5, 10, 15, 20].includes(t) && c.tgl?.[k] ? 'DJPPR Kementerian Keuangan' : esc(s?.source || '–')]; });
    h.innerHTML = utama(live, [['sbn_2y', 'SBN 2 tahun'], ['sbn_5y', 'SBN 5 tahun', 'sbn5'], ['sbn_10y', 'SBN 10 tahun', 'sbn'], ['indonia', 'INDONIA']]) +
      `<div class="wl-dua">${kartu('Kurva SBN', wadah('kurva') + ringkasKurva(), { ket: c.tgl ? `per ${tgl(c.tgl.filter(Boolean).sort().at(-1))}` : `per ${hariTgl(per.sbn)}` })}${kartu('CDS 5 tahun', cds ? wadah('cds') + ringkasCds() : kosong('Data CDS belum tersedia.'), cds ? { ket: `${nilaiHidup(cds)}, ${waktuHidup(cds)}` } : {})}</div>` +
      (c.tgl ? kartu('Imbal hasil per tenor', tabel(['Tenor', 'Imbal hasil', 'Sepekan lalu', 'Akhir 2025', 'Per', 'Sumber'], tenor, 'Imbal hasil SBN per tenor')) : '') +
      kartu('Skenario kurva', tabel(['Perubahan harga, %', 'SBN 2Y', 'SBN 5Y', 'SBN 10Y'], barisSkenario().map(([n, ...v]) => [`<b class="dm-lipat">${n}</b>`, ...v]), 'Skenario kurva SBN'), { label: 'Simulasi', info: 'skenario', aksi: '<button type="button" class="wl-tautan" data-csv="skenario">Unduh CSV</button>' });
    kurva(g(h, 'kurva'), { kategori: i.map(k => c.ten[k] + 'Y'), awal: i.findIndex(k => c.ten[k] === 10), seri: [['Terkini', c.now, H, false, c.tgl], ['Sepekan lalu', c.w1, K, true, c.tglw1], ['Akhir 2025', c.ytd, B]].map(([nama, v, w, putus, per]) => ({ nama, warna: w, putus, nilai: i.map(k => v[k]), per: per && i.map(k => pendek(per[k])) })), teks: persen, sumbu: (v, d) => num(v, d) + '%', label: 'Kurva imbal hasil SBN' });
    if (cds) deret(g(h, 'cds'), { seri: [{ nama: 'CDS 5 tahun', warna: M, titik: S.cds.filter(p => p[0] >= Date.UTC(2025, 0, 1) / 864e5) }], teks: v => num(v, 1) + ' bp', sumbu: num, label: 'CDS Indonesia 5 tahun' });
  }
  /* Quant Lab */
  const BAGIAN = [['silang', 'Lintas aset'], ['bunga', 'Suku bunga'], ['rupiah', 'Rupiah'], ['risiko', 'Risiko']];
  let bagian = 'silang';
  const ISI = {
    silang: h => { h.innerHTML = silang.kartu(); silang.lukis(h); },
    bunga: h => {
      const T = Q.taylor, b = E.bi_prob, bar = (n, v) => batang(n, v / 7 * 100, persen(v));
      h.innerHTML = `<div class="wl-dua">${kartu('BI Rate dan aturan Taylor', bar('BI Rate', T.bi) + bar('Taylor, r* 1,5%', T.base) + bar('Taylor, r* 1,0%', T.r1) + bar('Taylor, r* 2,0%', T.r2) + bar('Tanpa gap output', T.nogap), { label: 'Model Avenir', info: 'taylor' })}
        ${kartu('Carry dan imbal hasil riil', daftar([['SBN 10 tahun', persen(Q.sbn)], ['UST 10 tahun', persen(Q.ust)], ['Selisih SBN dan UST', num(Q.spread, 0) + ' bp'], ['SBN 10 tahun riil', tanda(Q.real_sbn) + '%'], ['BI Rate riil', tanda(Q.real_bi) + '%'], ['Carry per volatilitas', num(E.fxcarry.ratio)], ['Titik impas USD/IDR 12 bulan', num(E.fxcarry.be_idr, 0)]]))}</div>` +
        kartu(`Peluang keputusan RDG ${b.rdg ? hariRentang(b.rdg) : '16–17 Des'}`, strip([angka('Naik', b.hike + '%', '', 'turun'), angka('Tahan', b.hold + '%'), angka('Turun', b.cut + '%', '', 'naik')]) + wadah('rdg'), { label: 'Model Avenir', info: 'rdg' });
      deret(g(h, 'rdg'), { seri: [{ nama: 'Peluang naik', warna: M, isi: true, titik: S.phike }], teks: v => num(v, 0) + '%', sumbu: (v, d) => num(v, d) + '%', min: 0, tanggal: hariBulan, toleransi: 20, label: 'Peluang kenaikan BI Rate' });
    },
    rupiah: h => {
      h.innerHTML = `<div class="wl-dua">${kartu('Tekanan pasar valas', wadah('emp'), { label: 'Model Avenir', info: 'emp' })}${kartu('Korelasi IHSG dan USD/IDR, 60 hari', wadah('kor'))}</div>`;
      deret(g(h, 'emp'), { seri: [{ nama: 'EMP', jenis: 'batang', warna: B, warnaPlus: M, titik: S.emp.filter(p => p[0] >= Date.UTC(2019, 0, 1) / 864e5) }], teks: v => num(v, 2), sumbu: num, tanggal: hariBulan, toleransi: 20, ref: [E.emp.thr, `Ambang ${num(E.emp.thr, 0)}`], label: 'Tekanan pasar valas' });
      deret(g(h, 'kor'), { seri: [{ nama: 'Korelasi', warna: B, titik: S.corr }], teks: v => num(v, 2), sumbu: num, min: -1, max: 1, label: 'Korelasi IHSG dan USD/IDR' });
    },
    risiko: h => {
      const s = E.stress, nm = ['Volatilitas IHSG 60 hari', 'Pelemahan rupiah 1 bulan', 'Drawdown IHSG', 'Jual bersih asing 20 hari'], r = [num(s.raw[0], 1) + '%', tanda(s.raw[1]) + '%', num(-s.raw[2], 1) + '%', `Rp${num(s.raw[3], 1)} T`], z = v => `<span class="${v > 0.5 ? 'turun' : v < -0.5 ? 'naik' : ''}">${tanda(v)}</span>`;
      h.innerHTML = `<div class="wl-dua">${kartu('Indeks stres', wadah('stres'), { label: 'Model Avenir', info: 'stres' })}${kartu('Komponen stres', tabel(['Komponen', 'Nilai', 'z-score'], [...nm.map((n, i) => [`<b class="dm-lipat">${n}</b>`, r[i], z(s.comp[i])]), ['<b>Indeks stres</b>', `persentil ${s.pct}`, `<b>${z(s.last)}</b>`]], 'Komponen stres'))}
        ${kartu('Drawdown IHSG', wadah('dd'))}${kartu('Volatilitas IHSG, 60 hari', wadah('vol'))}</div>` +
        kartu('Sensitivitas', tabel(['Ukuran', 'IHSG', 'USD/IDR'], [['Volatilitas 20 hari', num(Q.ihsg_vol20, 1) + '%', num(Q.idr_vol20, 1) + '%'], ['Volatilitas 1 tahun', num(Q.ihsg_vol1y, 1) + '%', num(Q.idr_vol1y, 1) + '%'], ['z-score 1 tahun', num(Q.ihsg_z), num(Q.idr_z)], ['Persentil 1 tahun', Q.ihsg_pct, Q.idr_pct], ['Beta IHSG ke USD/IDR', num(Q.beta_idr), '–'], ['Korelasi dengan arus asing reguler', num(Q.corr_flow), '–']].map(([n, ...v]) => [`<b class="dm-lipat">${n}</b>`, ...v]), 'Sensitivitas'));
      deret(g(h, 'stres'), { seri: [{ nama: 'Indeks stres', warna: K, isi: true, titik: S.stress }], teks: v => tanda(v, 2), sumbu: num, nol: true, label: 'Indeks stres pasar' });
      deret(g(h, 'dd'), { seri: [{ nama: 'Dari puncak', warna: M, isi: true, titik: S.dd }], teks: v => num(v, 1) + '%', sumbu: (v, d) => num(v, d) + '%', nol: true, label: 'Drawdown IHSG' });
      deret(g(h, 'vol'), { seri: [{ nama: 'Volatilitas', warna: K, isi: true, titik: S.vol }], teks: v => num(v, 1) + '%', sumbu: (v, d) => num(v, d) + '%', min: 0, label: 'Volatilitas IHSG' });
    },
  };
  function quant(h) { h.innerHTML = pilahan(BAGIAN, bagian) + '<div data-bagian-isi></div>'; ISI[bagian](h.querySelector('[data-bagian-isi]')); }

  return {
    per: per.idr, INFO, seri, tab: { ringkasan, indikator, konsensus, obligasi, seri: h => seri.buka(h), quant },
    klik(h, b) {
      if (b.dataset.pj) { pj = b.dataset.pj; proyeksi(h); } else if (b.dataset.bagian) { bagian = b.dataset.bagian; quant(h); } else if (b.dataset.csv === 'indikator') unduh('avenir-indikator-ekonomi.csv', csv([['Indikator', 'Terakhir', 'Sebelumnya', 'Perubahan', 'Periode'], ...barisIndikator(true)])); else if (b.dataset.csv === 'skenario') unduh('avenir-skenario-sbn.csv', csv([['Skenario', 'SBN 2Y', 'SBN 5Y', 'SBN 10Y'], ...barisSkenario(true)])); else silang.klik(h, b);
    },
  };
}
