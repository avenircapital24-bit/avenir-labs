// Tab Avenir Picks: portofolio model yang dihitung ulang dari database sejak awal.
import { esc, num, pct, rp, tgl, uang } from '../format.js';
import { angka, catatan, csv, emiten, kosong, nada, persen, pilihan, saklar, strip, tabel, unduh } from './alat.js';
import { gambar } from './grafik.js';
import { polaPada } from '../mesin/pola.js';
import { kartuPola, labelPola, teksPola } from './pola.js';

const ALASAN = { ENTRY: 'Beli', STOP: 'Cut loss', STOP_GAP: 'Cut loss, gap turun', STOP_TRAIL: 'Trailing stop', CORPORATE: 'Aksi korporasi' };
const BULAN = { '1m': 1, '3m': 3, '6m': 6, '1y': 12 }, UKURAN = 12;
const mundur = (d, n) => { const [y, m, h] = d.split('-').map(Number), akhir = new Date(Date.UTC(y, m - n, 0)).getUTCDate(); return new Date(Date.UTC(y, m - 1 - n, Math.min(h, akhir))).toISOString().slice(0, 10); };
/** Tanda bahwa harga order bukan harga pembukaan, karena pembukaannya kosong di berkas bursa. */
const hargaOrder = (v, tutup) => rp(v) + (tutup ? '<small>penutupan</small>' : '');
const rupiah = v => `<span class="${nada(v)}">${v < 0 ? '−' : ''}Rp${num(Math.abs(v), 0)}</span>`, jutaan = v => `<span class="${nada(v)}">${uang(v)}</span>`;

export function buatPicks(ctx) {
  let host, D, h, P = null;
  const pola = s => polaPada(P, s, h.p.date);
  const st = { at: null, rentang: 'all', mode: 'return', tab: 'aktif', hal: 1, cari: '', alasan: 'all', tanggal: '' }, $ = s => host.querySelector(s);

  /** Keadaan portofolio pada penutupan terpilih, hanya dari kejadian sampai tanggal itu. */
  function keadaan() {
    const titik = D.titik.slice(0, st.at + 1), p = titik.at(-1), selesai = D.selesai.filter(x => x.exitDate <= p.date), aktif = p.active.map(a => ({ ...a, nilai: a.qty * a.close, laba: a.qty * (a.close - a.avgCost), ret: 100 * (a.close / a.avgCost - 1), bobot: 100 * a.qty * a.close / p.nav })).sort((x, y) => y.bobot - x.bobot);
    return { titik, p, selesai, aktif, orders: D.orders.filter(x => x.date <= p.date), melayang: aktif.reduce((s, x) => s + x.laba, 0), risiko: 100 * aktif.reduce((s, x) => s + x.qty * Math.max(0, x.close - x.stop), 0) / p.nav, menang: selesai.length ? 100 * selesai.filter(x => x.pnl > 0).length / selesai.length : null, dd: Math.min(...titik.map(x => x.dd)) };
  }
  function jendela() {
    const akhir = h.p.date, n = BULAN[st.rentang];
    let i = 0; if (n) { const batas = mundur(akhir, n); for (let k = 0; k < h.titik.length; k++) if (h.titik[k].date <= batas) i = k; }
    const T = h.titik.slice(i), awal = T[0], ix = D.indeks, pos = new Map(ix.hari.map((d, k) => [d, k])), b = Object.fromEntries(['ihsg', 'lq45'].map(k => [k, ix[k][pos.get(awal.date)] ?? null]));
    return { awal, akhir: T.at(-1), basis: b, titik: T.map(p => { const k = pos.get(p.date), o = { date: p.date, nav: p.nav, kas: p.cash, picks: 100 * (p.nav / awal.nav - 1), dd: p.dd, real: p.realized / 1e6, layang: (p.nav - D.aturan.modal - p.realized) / 1e6 }; for (const x of ['ihsg', 'lq45']) { o[x + 'Harga'] = ix[x][k] ?? null; o[x] = b[x] && ix[x][k] ? 100 * (ix[x][k] / b[x] - 1) : null; } return o; }) };
  }
  const filterPasar = r => r === true ? ['Filter IHSG aktif', 'hingga 10 posisi', 'naik'] : r === false ? ['Filter IHSG nonaktif', `maksimal ${D.aturan.slotLemah} posisi`, 'turun'] : ['Belum bisa dinilai', `data IHSG belum lengkap, maksimal ${D.aturan.slotLemah} posisi`, 'sedang'];

  function grafik() {
    const w = jendela(), g = $('[data-grafik]'), lq = D.indeks.lq45.filter(x => x).length, el = D.indeks.ihsg;
    $('[data-ret]').innerHTML = persen(w.titik.at(-1).picks, 2);
    $('[data-kendali]').innerHTML = saklar('mode', [['return', 'Kinerja'], ['pnl', 'Laba rugi'], ['dd', 'Drawdown']], st.mode, 'Jenis grafik') + saklar('rentang', [['1m', '1B'], ['3m', '3B'], ['6m', '6B'], ['1y', '1T'], ['all', 'Maks']].map(([v, l]) => [v, l, BULAN[v] && mundur(h.p.date, BULAN[v]) < h.titik[0].date ? 'Riwayat belum sepanjang ini' : '']), st.rentang, 'Rentang grafik');
    const garis = st.mode === 'return' ? [{ kunci: 'picks', nama: 'Avenir Picks', warna: 'var(--wl-utama)' }, { kunci: 'ihsg', nama: 'IHSG', warna: 'var(--wl-sedang)', putus: true }] : st.mode === 'pnl' ? [{ kunci: 'real', nama: 'Terealisasi', warna: 'var(--wl-utama)' }, { kunci: 'layang', nama: 'Posisi aktif', warna: 'var(--wl-sedang)', putus: true }] : [{ kunci: 'dd', nama: 'Drawdown', warna: 'var(--wl-turun)' }];
    if (st.mode === 'return' && lq > el.length * 0.9) garis.push({ kunci: 'lq45', nama: 'LQ45', warna: 'var(--wl-biru)', putus: true });
    gambar(g, { titik: w.titik, garis, persen: st.mode !== 'pnl', akhiran: ' jt', desimal: 2, isi: st.mode !== 'pnl', label: 'Kinerja Avenir Picks', rincian: p => `kas ${num(100 * p.kas / p.nav, 0)}%` });
    const celah = w.titik.filter(p => !p.ihsgHarga).length;
    $('[data-catatangrafik]').innerHTML = st.mode !== 'return' ? '' : catatan([!w.basis.ihsg ? `IHSG tidak ditampilkan pada rentang ini karena nilainya pada ${tgl(w.awal.date)} belum tersedia.` : celah ? `IHSG kosong pada ${celah} sesi di rentang ini, jadi garisnya terputus dan tidak diisi perkiraan.` : '', lq > el.length * 0.9 ? '' : 'Pembanding LQ45 belum tersedia: riwayatnya di database belum lengkap.', 'Picks sudah bersih biaya, IHSG tanpa dividen.'].filter(Boolean).join(' '));
    const perHari = new Map(); for (const o of h.orders) { const x = perHari.get(o.date) || [0, 0]; x[o.side === 'BUY' ? 0 : 1]++; perHari.set(o.date, x); }
    const mx = Math.max(1, ...w.titik.map(p => Math.max(...(perHari.get(p.date) || [0])))), lebar = 1000 / w.titik.length;
    $('[data-aktivitas]').innerHTML = `<svg viewBox="0 0 1000 40" preserveAspectRatio="none" height="40" width="100%" aria-label="Aktivitas order per sesi">${w.titik.map((p, i) => { const x = perHari.get(p.date); return x ? `<g data-hari="${p.date}"><title>${tgl(p.date)}: ${x[0]} beli, ${x[1]} jual</title><rect x="${i * lebar}" width="${Math.max(lebar, 6)}" height="40" fill="transparent"/><rect x="${i * lebar}" y="${20 - 19 * x[0] / mx}" width="${Math.max(1.5, lebar * 0.8)}" height="${19 * x[0] / mx}" style="fill:var(--wl-naik)"/><rect x="${i * lebar}" y="21" width="${Math.max(1.5, lebar * 0.8)}" height="${19 * x[1] / mx}" style="fill:var(--wl-turun)"/></g>` : ''; }).join('')}</svg>`;
  }

  const nama = s => D.nama[s] || s, sahamBtn = (s, sub) => emiten(s, sub ?? nama(s), `data-saham="${s}"`);
  function isiTab() {
    const cocok = x => (!st.cari || x.symbol.includes(st.cari)) && (st.alasan === 'all' || (st.alasan === 'stop' ? ['STOP', 'STOP_GAP'].includes(x.reason) : x.reason === st.alasan)) && (!st.tanggal || x.date === st.tanggal);
    return st.tab === 'aktif' ? h.aktif.filter(x => !st.cari || x.symbol.includes(st.cari)) : st.tab === 'rencana' ? h.p.plan.filter(x => !st.cari || x.symbol.includes(st.cari)) : h.orders.filter(o => (st.tab === 'order' || o.side === 'SELL') && cocok(o)).reverse();
  }
  function jurnal() {
    const isi = isiTab(), berhal = ['realisasi', 'order'].includes(st.tab), hal = Math.max(1, Math.ceil(isi.length / UKURAN)), berikut = D.titik[st.at + 1]?.date; st.hal = Math.min(st.hal, hal);
    const B = berhal ? isi.slice((st.hal - 1) * UKURAN, st.hal * UKURAN) : isi, lot = D.aturan.lot;
    $('[data-tab]').innerHTML = saklar('jurnal', [['aktif', `Portofolio ${h.aktif.length}`], ['rencana', `Trading plan ${h.p.plan.length}`], ['realisasi', `Realisasi ${h.selesai.length}`], ['order', `Riwayat order ${h.orders.length}`]], st.tab, 'Isi portofolio');
    $('[data-alasan]').hidden = !berhal;
    const ket = { aktif: `Posisi per penutupan ${tgl(h.p.date)}. Return sudah termasuk biaya beli. Kolom Pola diambil dari Terminal, hanya keterangan dan tidak ikut menentukan pilihan.`, rencana: `Rencana untuk pembukaan ${berikut ? tgl(berikut) : 'sesi berikutnya'} dari sinyal penutupan ${tgl(h.p.date)}. Posisi yang sudah ada tetap ditahan sampai SL tersentuh. Kolom Pola diambil dari Terminal, hanya keterangan dan tidak ikut menentukan pilihan.`, realisasi: `Laba rugi bersih ${uang(h.p.realized)} dari ${h.selesai.length} penjualan.`, order: 'Sinyal penutupan diisi pada pembukaan sesi berikutnya, atau pada penutupannya bila harga pembukaan tidak ada.' }[st.tab];
    const tek = x => x == null ? '–' : `${x}/4`;
    const isiTabel = {
      aktif: [['Saham', 'Pola', 'Tanggal beli', 'Sesi', 'Lot', 'Harga beli', 'Terakhir', 'SL', 'TP1', 'Bobot', 'Laba rugi', 'Return', 'Teknikal', ''], x => [sahamBtn(x.symbol), labelPola(pola(x.symbol)), tgl(x.entryDate), x.age, num(x.qty / lot, 0), hargaOrder(x.avgEntry, x.diTutup), rp(x.close), rp(x.stop), x.tpHit ? 'tersentuh' : rp(x.target), num(x.bobot, 1) + '%', rupiah(x.laba), persen(x.ret, 2), tek(x.tek), `<button type="button" class="wl-tautan" data-siklus="${x.cyc}">Order</button>`]],
      rencana: [['Saham', 'Pola', 'Aksi', 'Bobot target', 'Terakhir', 'SL', 'TP1', 'Sinyal', 'Skor', 'Teknikal'], x => [sahamBtn(x.symbol), labelPola(pola(x.symbol)), 'Beli', '±' + num(100 / D.aturan.slot, 0) + '%', rp(x.last), rp(x.sl), rp(x.tp), x.model, x.net == null ? '–' : `<button type="button" class="wl-skor kuat" data-bukti="${x.symbol}">+${x.net}</button>`, tek(x.tek)]],
      realisasi: [['Saham', 'Masuk', 'Jual', 'Sesi', 'Lot', 'Harga beli', 'Harga jual', 'Alasan', 'Laba rugi', 'Return', ''], x => [sahamBtn(x.symbol), tgl(x.entryDate), tgl(x.date), x.age, num(x.qty / lot, 0), hargaOrder(x.entryPrice, x.beliDiTutup), rp(x.price), ALASAN[x.reason], rupiah(x.pnl), persen(x.returnPct, 2), `<button type="button" class="wl-tautan" data-siklus="${x.cycleId}">Order</button>`]],
      order: [['Saham', 'Tanggal', 'Aksi', 'Lot', 'Harga', 'Biaya', 'Arus kas', 'Alasan', ''], x => [sahamBtn(x.symbol), tgl(x.date), x.side === 'BUY' ? '<span class="naik">Beli</span>' : '<span class="turun">Jual</span>', num(x.qty / lot, 0), hargaOrder(x.price, x.side === 'BUY' && x.tanpaBuka), 'Rp' + num(x.fee, 0), rupiah(x.cashFlow), x.side === 'BUY' ? x.model : ALASAN[x.reason], `<button type="button" class="wl-tautan" data-siklus="${x.cycleId}">Order</button>`]],
    }[st.tab];
    $('[data-jurnal-isi]').innerHTML = catatan(ket + (st.tanggal ? ` Hanya ${tgl(st.tanggal)}. <button type="button" class="wl-tautan" data-semuatanggal>Tampilkan semua tanggal</button>` : '')) + (B.length ? tabel(isiTabel[0], B.map(isiTabel[1]), 'Rincian portofolio') : kosong(st.tab === 'rencana' ? 'Tidak ada rencana beli untuk sesi berikutnya.' : 'Tidak ada data pada tampilan ini.', st.tab === 'rencana' ? 'Slot sudah penuh, filter IHSG tidak aktif, atau belum ada sinyal yang memenuhi syarat.' : '')) +
      (berhal && hal > 1 ? `<div class="wl-halaman"><span>Halaman ${st.hal} dari ${hal}, ${num(isi.length, 0)} transaksi</span><button type="button" class="wl-tombol" data-hal="-1"${st.hal > 1 ? '' : ' disabled'}>Sebelumnya</button><button type="button" class="wl-tombol" data-hal="1"${st.hal < hal ? '' : ' disabled'}>Berikutnya</button></div>` : '');
  }

  /** Dari mana angkanya: backtest sampai buku disusun, tercatat harian sesudahnya. */
  const asalAngka = () => { const c = D.catatan; return `Bukan transaksi sungguhan. ${h.p.date > c.disusun ? `Sampai ${tgl(c.disusun)} hasil backtest, sesudahnya dicatat harian.` : 'Seluruhnya hasil backtest.'}${c.versi > 1 ? ` Perhitungan versi ${c.versi}.` : ''}`; };

  const keterangan = () => ['Keterangan', `Portofolio simulasi. ${asalAngka()}`];

  function lukis() {
    h = keadaan(); const p = h.p, f = filterPasar(p.reg);
    host.innerHTML = `<div class="wl-bar"><label>Tanggal evaluasi<select data-tanggal>${pilihan(D.titik.map((x, i) => [i, tgl(x.date)]).reverse(), st.at)}</select></label><p class="${f[2]}"><b>${f[0]}</b>, ${f[1]}</p><div class="wl-aksi"><button type="button" class="wl-tombol" data-a="aturan">Aturan portofolio</button><button type="button" class="wl-tombol" data-a="csv">Unduh CSV</button></div></div>
      ${strip([angka('Nilai portofolio simulasi', uang(p.nav), `modal ${uang(D.aturan.modal)}, ${tgl(D.titik[0].date)}`), angka('Return rentang', '<span data-ret></span>', 'sesuai rentang grafik'), angka('Laba terealisasi', jutaan(p.realized), `${h.selesai.length} penjualan`), angka('Laba belum terealisasi', jutaan(h.melayang), `${h.aktif.length} posisi`), angka('Kas', uang(p.cash), num(100 * p.cash / p.nav, 0) + '% dari portofolio')])}
      <section class="wl-kartu"><header><div><h3>Kinerja portofolio simulasi</h3><p class="wl-sub">${asalAngka()}</p></div><button type="button" class="wl-tautan" data-a="audit">Lihat angka harian</button></header><div class="wl-kendali" data-kendali></div><div class="wl-grafik" data-grafik></div><p class="wl-sub">Aktivitas order, hijau beli dan merah jual. Klik batang untuk melihat ordernya.</p><div class="wl-aktivitas" data-aktivitas></div><div data-catatangrafik></div></section>
      ${strip([angka('Win rate', h.menang == null ? '–' : num(h.menang, 1) + '%', `${h.selesai.filter(x => x.pnl > 0).length} dari ${h.selesai.length} trade untung`), angka('Drawdown terdalam', pct(h.dd, 1), 'dari puncak sebelumnya', 'turun'), angka('Risiko ke SL', num(h.risiko, 1) + '%', 'bila semua SL tersentuh'), angka('Total biaya', uang(p.fees), 'beli dan jual')])}
      <section class="wl-kartu"><div class="wl-kendali" data-tab></div><div class="wl-alat"><input type="search" placeholder="Cari kode saham" aria-label="Cari saham" data-cari value="${esc(st.cari)}"><select data-alasan aria-label="Alasan keluar">${pilihan([['all', 'Semua alasan'], ['stop', 'Cut loss'], ['STOP_TRAIL', 'Trailing stop'], ['CORPORATE', 'Aksi korporasi']], st.alasan)}</select></div><div data-jurnal-isi></div></section>
      ${catatan('Avenir Picks adalah portofolio simulasi yang dihitung dari harga di database, bukan transaksi rekening broker. Kinerja masa lalu tidak menjamin hasil berikutnya.')}`;
    grafik(); jurnal();
  }

  /* ---------- dialog ---------- */
  function aturan() {
    const a = D.aturan, L = [['Sinyal', `Breakout ${a.puncak} hari (tutup di atas tertinggi ${a.puncak} hari, nilai transaksi minimal ${num(a.kaliNilai, 1)}× rata-rata 20 hari dan ${uang(a.nilaiMin)}, di atas MA50) atau konsensus screener skor ${a.skorKonsensus} ke atas`], ['Prioritas', 'Lolos keduanya, lalu breakout dengan rasio nilai tertinggi, lalu konsensus dengan skor tertinggi'], ['Slot', `${a.slot} posisi, masing-masing sekitar ${num(100 / a.slot, 0)}% nilai portofolio`], ['Filter IHSG', `MA20 di atas MA50: hingga ${a.slot} posisi. Selain itu maksimal ${a.slotLemah} posisi, hanya breakout atau skor ${a.skorSaatLemah} ke atas. Bila data IHSG tidak lengkap, dianggap tidak aktif`], ['Masuk', 'Harga pembukaan sesi setelah sinyal. Bila harga pembukaannya kosong di berkas bursa, dipakai harga penutupan hari itu dan ditandai'], ['Keluar tanpa harga pembukaan', 'Di harga SL atau penutupan hari itu, mana yang lebih rendah'], ['SL awal', `Harga masuk dikurangi ${num(a.atrStop, 1)}× ATR14`], ['TP1', `Harga masuk ditambah ${num(a.atrTarget, 1)}× ATR14. Setelah tersentuh, SL mengikuti ${a.atrTrailing}× ATR di bawah penutupan tertinggi, minimal sedikit di atas harga masuk`], ['Keluar', 'Hanya lewat SL atau trailing stop'], ['Dilewati', `Harga melonjak lebih dari ${num(100 * a.lonjakan, 0)}% dalam ${a.jedaLonjakan} sesi terakhir (dugaan aksi korporasi)`], ['Pola harga', 'Dari menu Pola di Terminal. Hanya keterangan, tidak ikut menentukan pilihan'], ['Biaya beli dan jual', `${num(100 * a.beli, 2)}% dan ${num(100 * a.jual, 2)}%`], ['Modal awal', `${uang(a.modal)} pada ${tgl(D.titik[0].date)}`], ['Hari suspensi', a.hitungSuspensi ? 'Ikut dihitung, jadi ATR mengecil dan SL bisa merapat selama saham disuspensi' : 'Dilewati: ATR dan SL tidak bergerak selama saham tidak diperdagangkan'], ['Riwayat harga', `Sejak ${tgl(a.riwayatSejak)}`], ['Pencatatan', `Versi ${D.catatan.versi}, disusun ${tgl(D.catatan.disusun)}. Trade yang sudah tercatat tidak berubah bila data lama dibetulkan`]];
    ctx.dialog(`<h2>Aturan portofolio</h2><p>Bobot dan isi portofolio dihitung otomatis dari aturan ini dan tidak bisa diubah pembaca.</p><ul class="wl-daftar tegak">${L.map(([k, v]) => `<li><span>${k}</span><b>${v}</b></li>`).join('')}</ul>`);
  }
  function siklus(id) {
    const o = h.orders.filter(x => x.cycleId === id), a = h.aktif.find(x => x.cyc === id), jual = o.find(x => x.side === 'SELL'); if (!o.length) return;
    ctx.dialog(`<h2>${o[0].symbol}</h2><p class="wl-sub">${esc(nama(o[0].symbol))}. Trade #${id}, ${jual ? 'sudah ditutup' : 'masih dipegang'}.</p>` + strip([angka('Masuk', tgl(o[0].date), rp(o[0].price)), angka('Keluar', jual ? tgl(jual.date) : '–', jual ? rp(jual.price) : 'belum dijual'), angka('Laba rugi', jutaan(jual ? jual.pnl : a?.laba ?? 0), jual ? 'terealisasi' : 'belum terealisasi')]) + tabel(['Tanggal', 'Aksi', 'Lot', 'Harga', 'Biaya', 'Laba rugi'], o.map(x => [tgl(x.date), ALASAN[x.reason], num(x.qty / D.aturan.lot, 0), hargaOrder(x.price, x.side === 'BUY' && x.tanpaBuka), 'Rp' + num(x.fee, 0), x.pnl == null ? '–' : rupiah(x.pnl)]), 'Order trade ini') + catatan(`SL awal ${rp(o[0].stop)}, TP1 ${rp(o[0].target)}. Sinyal ${o[0].model} dari penutupan ${tgl(o[0].signalDate)}.`));
  }
  function bukti(s) {
    const x = h.p.plan.find(r => r.symbol === s);
    ctx.dialog(`<h2>${s}, skor +${x.net}</h2><p class="wl-sub">${esc(nama(s))}, penutupan ${tgl(h.p.date)}</p><h3>Screener yang menandai</h3><ul class="wl-keping">${(x.positif || []).map(n => `<li class="menarik">${esc(n)}</li>`).join('')}</ul>${x.peringatan?.length ? `<h3>Screener peringatan</h3><ul class="wl-keping">${x.peringatan.map(n => `<li class="hindari">${esc(n)}</li>`).join('')}</ul>` : ''}${catatan(`Teknikal ${x.tek ?? 0}/4: di atas MA5, MA5 di atas MA20, MACD di atas sinyal, dan RSI 50 sampai 75.`)}${kartuPola(pola(s), P, h.p.date)}`);
  }
  function riwayat(s) {
    const a = h.aktif.find(x => x.symbol === s), d = ctx.dialog(`<h2>${s}</h2><p class="wl-sub">${esc(nama(s))}</p><div data-isi>${kosong('Memuat harga…')}</div>`), el = d.querySelector('[data-isi]');
    ctx.saham(s).then(e => {
      if (!el.isConnected) return;
      const T = e.days.map((date, i) => ({ date, c: e.c[i] })).filter(x => x.c && x.date <= h.p.date), n = T.length - 1;
      if (n < 1) { el.innerHTML = kosong('Riwayat harga saham ini tidak ada pada jendela data halaman.', `Halaman menyimpan ${e.days.length} sesi terakhir, sejak ${tgl(e.days[0])}.`); return; }
      const batas = mundur(T[n].date, 1), i0 = Math.max(0, T.findLastIndex(x => x.date <= batas)), ret = k => n - k >= 0 ? 100 * (T[n].c / T[n - k].c - 1) : null, B = T.slice(i0).map((x, i, z) => ({ ...x, hari: i ? 100 * (x.c / z[i - 1].c - 1) : null, kum: 100 * (x.c / z[0].c - 1) }));
      el.innerHTML = strip([angka('Harga', rp(T[n].c), tgl(T[n].date)), angka('1 hari', persen(ret(1), 2)), angka('5 sesi', persen(ret(5), 2)), angka('1 bulan', persen(B.at(-1).kum, 2), `sejak ${tgl(B[0].date)}`), ...(a ? [angka('Return posisi', persen(a.ret, 2), `sejak ${tgl(a.entryDate)}`)] : [])]) + '<div class="wl-grafik"></div>' + tabel(['Tanggal', 'Penutupan', 'Harian', 'Kumulatif'], B.slice().reverse().map(x => [tgl(x.date), rp(x.c), persen(x.hari, 2), persen(x.kum, 2)]), 'Harga harian satu bulan') + kartuPola(pola(s), P, h.p.date);
      const g = el.querySelector('.wl-grafik'); gambar(g, { titik: B, garis: [{ kunci: 'c', nama: s, warna: 'var(--wl-utama)' }], isi: true, tinggi: 220, label: 'Harga ' + s });
    }).catch(() => { if (el.isConnected) el.innerHTML = kosong('Riwayat harga belum bisa dimuat.', 'Tutup lalu coba lagi.'); });
  }
  function audit() {
    const w = jendela(), t = w.titik.at(-1), k = v => v == null ? '–' : num(v, 2);
    const d = ctx.dialog(`<h2>Angka harian</h2><p class="wl-sub">${tgl(w.awal.date)} sampai ${tgl(w.akhir.date)}, ${w.titik.length} sesi. Return dihitung dari hari pertama rentang ini.</p>${catatan(keterangan()[1])}${strip([angka('Avenir Picks', persen(t.picks, 2)), angka('IHSG', t.ihsg == null ? '–' : persen(t.ihsg, 2), t.ihsg == null ? 'data belum lengkap' : ''), angka('Selisih', t.ihsg == null ? '–' : persen(t.picks - t.ihsg, 2), 'poin persentase')])}<button type="button" class="wl-tombol" data-unduh>Unduh CSV</button>${tabel(['Tanggal', 'Nilai portofolio', 'IHSG', 'Return Picks', 'Return IHSG'], w.titik.slice().reverse().map(p => [tgl(p.date), 'Rp' + num(p.nav, 0), k(p.ihsgHarga), persen(p.picks, 2), p.ihsg == null ? '–' : persen(p.ihsg, 2)]), 'Perbandingan harian')}`);
    d.querySelector('[data-unduh]').onclick = () => unduh(`Avenir_Picks_simulasi_IHSG_${w.awal.date}_${w.akhir.date}.csv`, csv([keterangan(), [], ['tanggal', 'nilai_portofolio', 'ihsg', 'lq45', 'return_picks_pct', 'return_ihsg_pct', 'return_lq45_pct'], ...w.titik.map(p => [p.date, p.nav, p.ihsgHarga, p.lq45Harga, p.picks, p.ihsg, p.lq45])]));
  }
  function keCsv() {
    const K = { aktif: ['symbol', 'entryDate', 'age', 'qty', 'avgEntry', 'avgCost', 'close', 'stop', 'target', 'bobot', 'laba', 'ret', 'model', 'pola'], rencana: ['symbol', 'last', 'sl', 'tp', 'model', 'net', 'tek', 'pola'] }[st.tab] || ['date', 'symbol', 'cycleId', 'signalDate', 'entryDate', 'side', 'qty', 'price', 'gross', 'fee', 'cashFlow', 'cost', 'pnl', 'returnPct', 'reason', 'stop', 'target', 'model'];
    unduh(`Avenir_Picks_simulasi_${st.tab}_${h.p.date}.csv`, csv([keterangan(), [], ['tanggal_evaluasi', ...K], ...isiTab().map(r => [h.p.date, ...K.map(k => k === 'pola' ? teksPola(pola(r.symbol)) : r[k] ?? '')])]));
  }

  return {
    async buka(el) {
      if (D) return;
      [D, P] = await Promise.all([ctx.ambil('data/picks'), ctx.pola()]); host = el; st.at = D.titik.length - 1; lukis();
      host.addEventListener('change', e => { if (e.target.matches('[data-tanggal]')) { st.at = +e.target.value; st.tanggal = ''; st.hal = 1; lukis(); } else if (e.target.matches('[data-alasan]')) { st.alasan = e.target.value; st.hal = 1; jurnal(); } });
      host.addEventListener('input', e => { if (e.target.matches('[data-cari]')) { st.cari = e.target.value.toUpperCase().trim(); st.hal = 1; jurnal(); } });
      host.addEventListener('click', e => {
        const b = e.target.closest('button,[data-hari]'); if (!b || b.disabled) return;
        const d = b.dataset;
        if (d.mode) { st.mode = d.mode; grafik(); } else if (d.rentang) { st.rentang = d.rentang; grafik(); }
        else if (d.jurnal) { st.tab = d.jurnal; st.hal = 1; st.tanggal = ''; jurnal(); } else if (d.hal) { st.hal += +d.hal; jurnal(); }
        else if (d.hari) { st.tab = 'order'; st.tanggal = d.hari; st.hal = 1; st.cari = $('[data-cari]').value = ''; jurnal(); $('[data-tab]').scrollIntoView({ block: 'center', behavior: 'smooth' }); }
        else if (d.semuatanggal !== undefined) { st.tanggal = ''; jurnal(); } else if (d.siklus) siklus(+d.siklus); else if (d.bukti) bukti(d.bukti); else if (d.saham) riwayat(d.saham);
        else ({ aturan, csv: keCsv, audit })[d.a]?.();
      });
    },
  };
}
