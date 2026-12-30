/* ================= Order Desk =================
   Catatan portofolio Avenir Picks dan Avenir Investing yang tampil di versi lama halaman Technical Labs (?lama=1). Halaman yang sekarang memakai simulasi otomatis. Nggak ada order yang dikirim ke broker.
   Rumusnya di orderdesk-hitung.js. Usulan Avenir Picks dihitung mesin yang sama dengan halaman Watchlist, di browser ini. */
const OD_NAMA = { picks: 'Avenir Picks', invest: 'Avenir Investing' }, OD_SITUS = { picks: '/desk-brief/watchlist?lama=1#avenir-picks', invest: '/desk-brief/watchlist?lama=1#avenir-investing' };
S.pf = load('pf') === 'invest' ? 'invest' : 'picks';
const OD = { st: '', asof: null, pasar: null, galat: '', kirim: new Set() };
let odMemo = {};
/* Semua hitungan satu portofolio, dihitung ulang cuma kalau datanya berubah */
function od() {
  /* Waktu data dibaca ulang, panel yang sedang terbuka memakai data terakhir dulu */
  const d = K('orderdesk') || odMemo.d, kunci = [d, VER, S.pf, OD.st, d.order.length].map(x => typeof x === 'object' ? (x.no_ ||= ++nomorBaru) : x).join('|');
  if (odMemo.kunci === kunci) return odMemo;
  d.peta ||= new Map(d.saham.map(([k, nama, tutup]) => [k, { nama, tutup }]));
  const pf = S.pf, cfg = d.konfig[pf], tutup = k => d.peta.get(k)?.tutup ?? null, order = d.order.filter(o => (o.pf || 'picks') === pf), p = odPorto(cfg, order, tutup), picks = pf === 'picks', siap = !picks || !d.hari || OD.st === 'siap';
  odMemo = { kunci, d, pf, cfg, tutup, order, p, picks, siap, g: picks ? OD.pasar?.g : null, kandidat: picks ? OD.pasar?.kandidat || [] : odKandidatInvest(d.indeks, tutup), usulan: siap && d.asof ? odUsulan(pf, p, cfg, order, d.asof, OD.pasar?.rows || [], d.indeks, tutup).map(u => ({ ...u, id: `${u.s}.${u.a}` })) : [], tanggal: odTanggal(d.asof, CMS.hari) };
  if (picks && d.hari) odNyala(d);
  setTimeout(odSimpanRencana, 0);
  return odMemo;
}
const odNama = k => od().d.peta.get(k)?.nama || k, odSisi = s => s === 'B' ? 'Beli' : 'Jual', odTgl = s => s ? thn(idx(s)) : '-', odSlTp = x => x.sl ? `${nf(x.sl)} / ${x.tp ? nf(x.tp) : '-'}` : '-';
const odNaik = (v, f) => `<span class="${v > 0 ? 'up' : v < 0 ? 'down' : ''}">${sg(v, f)}</span>`, odPersen = (v, d = 1) => nf(v, d) + '%';

/* Data semua saham buat mesinnya beberapa MB, jadi diambil sekali setelah halamannya tampil, lalu dipakai terus */
function odNyala(d) {
  if (OD.asof === d.asof && OD.st) return;
  Object.assign(OD, { asof: d.asof, st: 'jalan', pasar: null, model: undefined });
  API.menu('orderdesk', { mesin: 1 }).then(async x => {
    if (x.uni?.days?.at(-1) !== d.asof) throw new Error('Data harganya baru berganti. Muat ulang data dulu.');
    await new Promise(ok => setTimeout(ok, 0));
    const m = mesinPicks(), E = m.createAvenirPicksEngine(x.uni, x.benchmarks), T_ = m.createAvenirTradingEngine(x.uni, x.benchmarks, E);
    OD.pasar = odPasarPicks(E, T_, x.uni.days.length); OD.jalankan = () => x.uni.days.length < 26 ? null : T_.run(x.uni.days.length - 1, {}); OD.st = 'siap';
  }).catch(e => { console.warn(e); OD.st = 'gagal'; OD.galat = e.message; }).then(() => { if (S.view === 'kelola' && S.tab === 'orderdesk') render(true); });
}
ACT.odmesin = () => { OD.st = ''; render(true); };
ACT.odpf = pf => { S.pf = pf; save('pf', pf); for (const k in S.l) if (k.startsWith('od')) delete S.l[k]; closeD(); render(true); };
/* Usulan hari ini disimpan sekali sebagai riwayat trading plan di situs, sama seperti waktu halaman lama dibuka */
function odSimpanRencana() {
  const m = odMemo; if (!m.d || K('orderdesk') !== m.d || S.pf !== m.pf || !m.p.seeded || !m.siap || !m.usulan.length || !m.d.asof || m.d.rencana.includes(m.pf) || OD.kirim.has(m.pf + m.d.asof)) return;
  OD.kirim.add(m.pf + m.d.asof);
  API.act('plan.save', { pf: m.pf, date: m.d.asof, items: m.usulan.map(u => ({ s: u.s, a: u.a, side: u.side, lot: u.lot, px: u.px, type: u.type, note: u.note })), kunci: kunciBaru(), catatan_log: `Usulan ${OD_NAMA[m.pf]} ${m.d.asof} disimpan` }).then(() => m.d.rencana.push(m.pf)).catch(e => console.warn('Usulan hari ini belum tersimpan', e.message));
}

const odTunggu = () => OD.st === 'gagal' ? empty('Usulannya belum bisa dihitung', esc(OD.galat), B(ic('sync') + 'Coba lagi', 'odmesin')) : `<div class="rangka" role="status" aria-label="Menghitung konsensus"><div class="isi">${'<i class="g"></i>'.repeat(4)}</div></div>`;
const odBelum = m => m.usulan.filter(u => !u.pend);
KEL.orderdesk = {
  label: 'Order Desk', ket: 'Catatan portofolio Avenir Picks dan Avenir Investing yang tampil di versi lama Technical Labs. Halaman yang dilihat member sekarang memakai simulasi otomatis. Nggak ada order yang dikirim ke broker.',
  judul() { const m = od(), n = m.p.antre.length, u = odBelum(m).length; return !m.p.seeded ? `${OD_NAMA[m.pf]} belum dimulai` : n ? `${n} order masih antre` : !m.d.asof ? 'Data harganya belum ada' : !m.siap ? OD_NAMA[m.pf] : u ? `${u} usulan belum dieksekusi` : 'Nggak ada usulan yang perlu dieksekusi'; },
  samping: () => pilihan('odpf', S.pf, Object.entries(OD_NAMA).map(([k, n]) => [k, n.replace('Avenir ', '')]), v => 'odpf:' + v, { l: 'Portofolio', daftar: !wide() }),
  alat: () => keluar(OD_SITUS[S.pf], 'Lihat di versi lama') + B(ic('plus') + 'Buat order', 'open:order:baru', 'main'),
  angka() {
    const { p, picks, g, d, cfg } = od(), r = p.nav - p.modal;
    return [['Nilai portofolio', rp(p.nav), `${odNaik(p.modal > 0 ? r / p.modal * 100 : 0, v => odPersen(v, 2))}, ${sg(r, rp)} dari modal ${rp(p.modal)}`], ['Kas bebas', rp(p.freeCash), p.dipesan ? `kas ${rp(p.cash)}, ${rp(p.dipesan)} dipesan order antre` : p.cash < 0 ? `<span class="down">kasnya ${rp(p.cash)}</span>` : 'nggak ada yang dipesan'],
      ['Porsi saham', odPersen(p.equityPct), `${p.holdings.length} emiten, ${picks ? g ? `target ${nf(g.exposure)}%` : `batas ${nf(cfg.cap)}% per saham` : `batas ${nf(cfg.cap)}% per saham`}`], ['Laba berjalan', odNaik(p.floating, rp), `sudah direalisasi ${odNaik(p.realized, rp)}`]];
  },
  atas() { const m = od(); return m.p.seeded ? '' : grid(sec(`Mulai ${OD_NAMA[m.pf]}`, 'Portofolionya baru tampil di versi lama Technical Labs setelah dimulai.', odPilihMulai(m))); },
  bagian() {
    const m = od(), p = m.p;
    return {
      ...(p.antre.length ? { antre: { l: 'Order antre', n: p.antre.length, isi: () => grid(polos(daftar('odantre'))) } } : {}),
      usulan: { l: 'Usulan', n: m.siap ? m.usulan.length : null, isi: () => grid(!p.seeded ? polos(empty('Mulai portofolionya dulu', 'Setelah itu usulan dari model muncul di sini.')) : !m.siap ? polos(odTunggu()) : sec('Usulan buat sesi berikutnya', `Dari penutupan ${odTgl(m.d.asof)}. Lotnya dihitung dari nilai portofolio ${rp(p.nav)}.`, daftar('odusulan', odBelum(m).length > 1 ? `<div class="alat">${B(`Eksekusi semua (${odBelum(m).length})`, 'open:yakin:od.usul:semua', 'main')}</div>` : ''))) },
      posisi: { l: 'Portofolio', n: p.holdings.length, isi: () => grid(polos(daftar('odposisi'))) },
      kandidat: { l: m.picks ? 'Konsensus' : 'Kandidat model', n: m.siap ? m.kandidat.length : null, isi: () => grid(!m.siap ? polos(odTunggu()) : sec(m.picks ? 'Konsensus screener hari ini' : 'Kandidat QVM Yield-15', odPasar(m), daftar('odkandidat'))) },
      jual: { l: 'Realized', n: p.realizedList.length, isi: () => grid(polos(daftar('odjual'))) },
      riwayat: { l: 'Riwayat order', n: m.order.length, isi: () => grid(polos(daftar('odriwayat'))) },
      aturan: { l: 'Aturan', isi: () => grid(sec('Aturan portofolio', OD_NAMA[m.pf], facts([['Modal awal', rpx(m.cfg.modal)], ['Batas bobot per saham', odPersen(m.cfg.cap, m.cfg.cap % 1 ? 1 : 0)], ['Biaya beli', odPersen(m.cfg.buyFee, 2)], ['Biaya jual', odPersen(m.cfg.sellFee, 2)], ['Satu lot', '100 lembar']]) + B('Ubah aturan', 'open:form:odaturan', 'penuh'), '', 'w6'), sec('Fraksi harga BEI', 'Dipakai tombol tambah dan kurang harga, dan harga usulan.', facts([['Di bawah Rp200', 'Rp1'], ['Rp200 sampai di bawah Rp500', 'Rp2'], ['Rp500 sampai di bawah Rp2.000', 'Rp5'], ['Rp2.000 sampai di bawah Rp5.000', 'Rp10'], ['Rp5.000 ke atas', 'Rp25']]), '', 'w6')) },
    };
  },
};
/* Kondisi pasar, buat yang mau tahu kenapa target porsinya segitu */
const odPasar = m => { const t = m.d.asof ? `Penutupan ${odTgl(m.d.asof)}` : 'Data harganya belum ada'; if (m.picks) return m.g ? `${t}. Pasar <b class="${{ waspada: 'warn', buruk: 'down' }[m.g.level] || 'up'}">${esc({ waspada: 'waspada', buruk: 'buruk' }[m.g.level] || 'normal')}</b>, target ${nf(m.g.exposure)}% di saham${m.g.flowScore != null ? `, Flow v2 ${nf(m.g.flowScore, 1)}` : ''}.` : t + '.'; const n = m.d.indeks?.next || m.d.indeks?.rebal?.at(-1)?.next; return `${t}.${n ? ` Rebalance berikutnya ${odTgl(n)}.` : ''}`; };
function odModel(m) {
  if (!m.picks) return m.model ??= odModelInvest(m.d.indeks, m.d.asof, m.tutup);
  if (OD.st !== 'siap') return null;
  if (OD.model === undefined) OD.model = odModelPicks(OD.jalankan(), m.d.asof, m.tutup);
  return OD.model;
}
function odPilihMulai(m) {
  const x = odModel(m), tunggu = m.picks && OD.st === 'jalan';
  return `<div class="dua-pilih"><div><b>Dari portofolio model</b><p>${x ? `${x.hold.length} saham, kas ${rp(x.cash)}, nilai ${rp(x.nav)} per ${odTgl(m.d.asof)}.` : tunggu ? 'Posisi modelnya sedang dihitung.' : 'Posisi modelnya belum bisa dihitung.'}</p>${x ? B('Mulai dari model', 'open:yakin:od.mulai:model', 'main') : tunggu ? '' : B('Coba lagi', 'odmesin')}</div><div><b>Mulai kosong</b><p>Modal ${rp(m.cfg.modal)} utuh sebagai kas, ordernya dibuat satu per satu.</p>${m.d.asof ? B('Mulai kosong', 'open:yakin:od.mulai:kosong') : ''}</div></div>`;
}

/* ---------- Daftar ---------- */
const OD_AKSI = { Buy: ['Beli baru', 'plat'], Add: ['Tambah', 'plat'], Trim: ['Kurangi', ''], Sell: ['Jual habis', ''] };
const odKolKode = (sub, f = x => x.s) => ({ l: 'Kode', v: f, sub, s: f }), odCari = x => `${x.s} ${x.name || odNama(x.s)}`, odHarga = x => x.type === 'open' ? 'Pembukaan' : nf(x.px);
L.odusulan = {
  menu: 'orderdesk', satuan: 'usulan', hint: 'Cari kode atau nama', data: () => od().usulan, cari: odCari,
  massal: [{ k: 'jalan', l: 'Eksekusi', c: 'main', boleh: x => !x.pend, lakukan: l => openD('yakin', 'od.usul:' + l.map(x => x.id).join(',')) }],
  kolom: [odKolKode(x => `${esc(odNama(x.s))}${x.note ? `, ${esc(x.note.toLowerCase())}` : ''}`), { l: 'Model', hp: '', v: x => cap(...OD_AKSI[x.a]), s: x => x.a, c: x => x.a }, { l: 'Bobot', hp: 'Bobot', num: 1, v: x => `${odPersen(x.cur)} ke ${odPersen(x.tgt)}`, s: x => x.tgt }, { l: 'Lot', num: 1, v: x => nf(x.lot), s: x => x.lot }, { l: 'Harga', num: 1, v: odHarga, s: x => x.px }, { l: 'Nilai', hp: '', num: 1, pos: 'kanan', v: x => `<b class="${x.side === 'B' ? 'up' : 'down'}">${odSisi(x.side)} ${rp(x.lot * 100 * x.px)}</b>`, s: x => x.lot * x.px }, { l: 'SL / TP', num: 1, drop: 1, v: odSlTp }, { l: 'Status', hp: '', pos: 'status', v: x => x.pend ? tag('Sudah dieksekusi', 'diam') : tag('Belum', 'warn'), s: x => x.pend ? 1 : 0 }],
  detail: x => ({ title: `${OD_AKSI[x.a][0]} ${esc(x.s)}`, body: `<div><p class="big">${nf(x.lot)} lot</p><p>${odSisi(x.side).toLowerCase()} di ${x.type === 'open' ? `harga pembukaan, sekitar ${nf(x.px)}` : nf(x.px)}, nilainya ${rp(x.lot * 100 * x.px)}</p></div>${facts([['Nama', esc(odNama(x.s))], ['Model', esc(x.a) + (x.note ? `, ${esc(x.note.toLowerCase())}` : '')], ['Bobot sekarang', odPersen(x.cur)], ['Bobot target', odPersen(x.tgt)], ['SL / TP', odSlTp(x)], ['Status', x.pend ? tag('Sudah dieksekusi', 'diam') : tag('Belum dieksekusi', 'warn')]])}`, foot: x.pend ? B('Tutup', 'close') : B('Ubah', 'push:order:U.' + x.id) + B('Eksekusi', 'push:yakin:od.usul:' + x.id, 'main') }),
  kosong: ['Nggak ada usulan', 'Porsi portofolio sudah sama dengan modelnya. Usulan baru datang setelah data penutupan berikutnya.'],
};
const odKolomPicks = [{ ...odKolKode(x => `${esc(x.name)}${x.tag ? ` <span class="lbl">${esc(x.tag)}</span>` : ''}`) }, { l: 'Harga', hp: '', num: 1, pos: 'kanan', v: x => `<b>${nf(x.close)}</b><span class="hp">${odNaik(x.chg, v => odPersen(v, 2))}</span>`, s: x => x.close }, { l: 'Hari ini', xhp: 1, num: 1, v: x => odNaik(x.chg, v => odPersen(v, 2)), s: x => x.chg }, { l: 'Skor', num: 1, v: x => '+' + nf(x.net), s: x => x.net }, { l: 'Teknikal', num: 1, v: x => `${x.techScore}/4`, s: x => x.techScore }, { l: 'Plan', num: 1, v: x => x.planWeight ? odPersen(x.planWeight) : '-', s: x => x.planWeight }, { l: 'SL / TP', num: 1, drop: 1, v: odSlTp }, { l: 'Asing 5 hari', num: 1, drop: 1, v: x => x.fp5 == null ? '-' : odNaik(x.fp5, v => odPersen(v)), s: x => x.fp5 }];
const odKolomInvest = [odKolKode(x => esc(x.name)), { l: 'Sektor', hp: '', v: x => esc(x.sector || '-'), s: x => x.sector || null }, { l: 'Harga', hp: '', num: 1, pos: 'kanan', v: x => `<b>${nf(x.close)}</b>`, s: x => x.close }, { l: 'Bobot model', num: 1, v: x => odPersen(x.weight), s: x => x.weight }];
L.odkandidat = {
  menu: 'orderdesk', satuan: 'saham', hint: 'Cari kode atau nama', data: () => od().kandidat.map(x => ({ id: x.s, ...x })), cari: x => `${x.s} ${x.name}`,
  get tab() { return od().picks ? { l: 'Saringan konsensus', opsi: () => [['semua', 'Semua'], ['plan', 'Masuk plan'], ['k3', 'Skor +3'], ['naik', 'Naik 13% ke atas']], cocok: (x, v) => v === 'semua' || (v === 'plan' ? x.tag === 'Plan' : v === 'k3' ? x.net >= 3 : x.chg >= 13) } : undefined; },
  get kolom() { return od().picks ? odKolomPicks : odKolomInvest; },
  detail(x) { const { p, picks } = od(), h = p.holdings.find(y => y.s === x.s); return { title: `${esc(x.s)}, ${esc(x.name)}`, body: `<div><p class="big">${nf(x.close)}</p><p>${picks ? `${odNaik(x.chg, v => odPersen(v, 2))} hari ini` : 'penutupan terakhir'}</p></div>${facts([...(picks ? [['Skor konsensus', '+' + nf(x.net)], ['Teknikal', `${x.techScore} dari 4`], ['Porsi di plan', x.planWeight ? odPersen(x.planWeight) : 'Nggak masuk plan'], ['SL / TP', odSlTp(x)], ['Asing 5 hari', x.fp5 == null ? '-' : odNaik(x.fp5, v => odPersen(v))]] : [['Bobot model', odPersen(x.weight)], ['Sektor', esc(x.sector || '-')]]), ['Dimiliki sekarang', h ? `${nf(h.lot)} lot, ${odPersen(h.weight)}` : 'Belum ada']])}`, foot: (h ? B('Jual', 'push:order:J.' + x.s) : '') + B('Beli', 'push:order:K.' + x.s, 'main') }; },
  get kosong() { return od().picks ? ['Belum ada saham yang lolos', 'Konsensusnya butuh paling sedikit 26 hari data harga.'] : ['Model Avenir Investing belum ada', 'Daftarnya ikut data harga harian.']; },
};
const OD_STATUS = { antre: ['Antre', 'warn'], isi: ['Terisi', 'diam'], batal: ['Batal', 'mati'] }, odTag = x => tag(...(OD_STATUS[x.status] || [x.status, '']));
const odNilaiBaris = x => (x.fillPx ?? x.px) * (x.fillLot ?? x.lot) * 100, odKolNilai = { l: 'Nilai', hp: '', num: 1, pos: 'kanan', v: x => `<b class="${x.side === 'B' ? 'up' : 'down'}">${odSisi(x.side)} ${rp(odNilaiBaris(x))}</b>`, s: odNilaiBaris };
L.odantre = {
  menu: 'orderdesk', satuan: 'order', hint: 'Cari kode', data: () => od().p.antre, cari: odCari,
  kolom: [odKolKode(x => esc(x.note || odNama(x.s))), { l: 'Eksekusi', hp: '', v: x => odTgl(x.date), s: x => x.date }, { l: 'Harga', num: 1, v: odHarga, s: x => x.px }, { l: 'Lot', num: 1, v: x => nf(x.lot), s: x => x.lot }, odKolNilai, { l: 'SL / TP', num: 1, drop: 1, v: odSlTp }, { l: 'Sumber', drop: 1, v: x => esc(x.src), s: x => x.src }],
  detail: x => odDetail(x), kosong: ['Nggak ada order yang antre', 'Order baru langsung tercatat terisi.'],
};
L.odposisi = {
  menu: 'orderdesk', satuan: 'emiten', hint: 'Cari kode atau nama', data: () => od().p.holdings.map(x => ({ id: x.s, ...x })), cari: odCari,
  kolom: [odKolKode(x => esc(odNama(x.s))), { l: 'Lot', num: 1, v: x => nf(x.lot), s: x => x.lot }, { l: 'Rata-rata beli', hp: 'Rata-rata', num: 1, v: x => nf(x.avg, 1), s: x => x.avg }, { l: 'Harga', num: 1, v: x => nf(x.last), s: x => x.last }, { l: 'Nilai', num: 1, v: x => rp(x.value), s: x => x.value }, { l: 'Bobot', num: 1, v: x => odPersen(x.weight), s: x => x.weight }, { l: 'Laba', hp: '', num: 1, pos: 'kanan', v: x => `<b>${odNaik(x.pl, rp)}</b><span class="hp">${odNaik(x.plPct, v => odPersen(v, 2))}</span>`, s: x => x.pl }, { l: 'Persen', xhp: 1, num: 1, v: x => odNaik(x.plPct, v => odPersen(v, 2)), s: x => x.plPct }, { l: 'SL / TP', num: 1, drop: 1, v: odSlTp }],
  detail: x => ({ title: `${esc(x.s)}, ${esc(odNama(x.s))}`, body: `<div><p class="big ${x.pl >= 0 ? 'up' : 'down'}">${sg(x.pl, rp)}</p><p>${sg(x.plPct, v => odPersen(v, 2))} sejak ${odTgl(x.since)}, sudah termasuk biaya beli</p></div>${x.sl && x.last <= x.sl ? '<p class="say"><b class="down">Sudah di bawah stop loss.</b></p>' : x.tp && x.last >= x.tp ? '<p class="say"><b class="up">Sudah lewat take profit.</b></p>' : ''}${facts([['Lot', nf(x.lot)], ['Rata-rata beli', nf(x.avg, 1)], ['Penutupan terakhir', nf(x.last)], ['Nilai', rpx(x.value)], ['Bobot', `${odPersen(x.weight)}, batasnya ${nf(od().cfg.cap)}%`], ['SL / TP', odSlTp(x)], ['Sejak', odTgl(x.since)]])}`, foot: B('Jual', 'push:order:J.' + x.s) + B('Tambah', 'push:order:T.' + x.s, 'main') }),
  kosong: ['Belum punya saham', 'Isinya masih kas semua.', B('Buat order', 'open:order:baru')],
};
L.odjual = {
  menu: 'orderdesk', satuan: 'transaksi jual', hint: 'Cari kode', data: () => od().p.realizedList, cari: odCari,
  kolom: [odKolKode(x => `${nf(x.lot)} lot, ${esc(x.src)}`), { l: 'Dijual', hp: '', v: x => odTgl(x.date), s: x => x.date }, { l: 'Rata-rata beli', hp: 'Beli', num: 1, v: x => nf(x.avg, 1), s: x => x.avg }, { l: 'Harga jual', hp: 'Jual', num: 1, v: x => nf(x.px), s: x => x.px }, { l: 'Hasil', num: 1, hp: '', v: x => odNaik(x.pnlPct, v => odPersen(v, 2)), s: x => x.pnlPct }, { l: 'Laba rugi', hp: '', num: 1, pos: 'kanan', v: x => `<b>${odNaik(x.pnl, rp)}</b>`, s: x => x.pnl }],
  buka: x => 'open:k:odriwayat:' + x.id, kosong: ['Belum ada yang dijual', 'Hasil jual, sudah dipotong biaya, tampil di sini.'],
};
L.odriwayat = {
  menu: 'orderdesk', satuan: 'order', hint: 'Cari kode atau catatan', data: () => od().order, cari: x => `${odCari(x)} ${x.note || ''} ${x.src}`,
  saring: [{ k: 'st', l: 'Semua status', o: () => Object.entries(OD_STATUS).map(([k, v]) => [k, v[0]]), cocok: (x, v) => x.status === v }, { k: 'sd', l: 'Beli dan jual', o: () => [['B', 'Beli'], ['S', 'Jual']], cocok: (x, v) => x.side === v }],
  kolom: [odKolKode(x => esc(x.note || odNama(x.s))), { l: 'Sinyal', hp: '', v: x => odTgl(x.signal), s: x => x.signal }, { l: 'Order', v: x => `${nf(x.lot)} lot di ${nf(x.px)}`, s: x => x.lot }, { l: 'Terisi', v: x => x.status === 'isi' ? `${nf(x.fillLot ?? x.lot)} lot di ${nf(x.fillPx ?? x.px)}<small>${odTgl(x.fillDate || x.date)}</small>` : '-', s: x => x.fillDate }, odKolNilai, { l: 'Status', hp: '', pos: 'status', v: odTag, s: x => x.status }, { l: 'Sumber', drop: 1, v: x => esc(x.src), s: x => x.src }],
  detail: x => odDetail(x), kosong: ['Belum ada order', 'Semua order, termasuk yang batal, tercatat di sini.'],
};
const OD_KONEKTOR = 'mcp:picks';
const odDetail = x => { const k = x.src === OD_KONEKTOR, antre = x.status === 'antre'; return {
  title: `${odSisi(x.side)} ${esc(x.s)}`, body: `<div><p class="big">${nf(x.fillLot ?? x.lot)} lot</p><p>di ${nf(x.fillPx ?? x.px)}, nilainya ${rp(odNilaiBaris(x))}</p></div>${k ? `<p class="say">Order ini dari konektor Picks, jadi ${antre ? 'cuma bisa dibatalkan dari sini.' : 'cuma bisa diubah lewat konektornya.'}</p>` : ''}${facts([['Nama', esc(odNama(x.s))], ['Status', odTag(x)], ['Order', `${nf(x.lot)} lot di ${nf(x.px)}, ${x.type === 'open' ? 'pembukaan' : 'limit'}`], ...(x.status === 'isi' ? [['Terisi', `${nf(x.fillLot ?? x.lot)} lot di ${nf(x.fillPx ?? x.px)}`]] : []), [x.status === 'isi' ? 'Tanggal terisi' : 'Tanggal eksekusi', odTgl(x.fillDate || x.date)], ['Sinyal', odTgl(x.signal)], ['SL / TP', odSlTp(x)], ['Sumber', esc(x.src)], ...(x.note ? [['Catatan', esc(x.note)]] : [])])}`,
  foot: antre ? B('Batalkan', 'push:yakin:od.batal:' + x.id, 'bad') + (k ? '' : B('Tandai terisi', 'push:form:odisi:' + x.id, 'main')) : B('Tutup', S.stack.length > 1 ? 'pop' : 'close') + (k ? '' : B('Kembalikan ke antrean', 'push:yakin:od.buka:' + x.id)),
}; };

/* ---------- Akibatnya di situs ----------
   Halaman Watchlist menghitung sampai penutupan terakhir. Yang tanggalnya sesudah itu baru ikut setelah data penutupannya masuk. */
const odKapan = tgl_ => { const { d, p, pf } = od(); return !p.seeded ? `${OD_NAMA[pf]} belum dimulai, jadi belum tampil di versi lama Technical Labs.` : tgl_ <= d.asof ? 'Kas, posisi, dan nilai portofolio di versi lama Technical Labs langsung berubah.' : `Ordernya langsung tercatat, dan posisi di versi lama Technical Labs berubah setelah data penutupan ${odTgl(tgl_)} masuk.`; };
const OD_URUNG = 'Bisa diurungkan selama belum ada tindakan lain di portofolio ini.', odOrder = r => od().d.order.find(o => o.id === r);
const odGanti = o => { const l = od().d.order, i = l.findIndex(x => x.id === o.id); if (i >= 0) l[i] = o; else l.unshift(o); };
const odIsi = u => ({ pf: S.pf, side: u.side, s: u.s, type: u.type, px: u.px, lot: u.lot, sl: u.sl || null, tp: u.tp || null, date: u.date, signal: od().d.asof, src: u.src, note: u.note || null });
const odDariUsul = u => odIsi({ ...u, date: od().tanggal, src: `model ${u.a}`, note: `Usulan model: ${u.a}` });
/* Setelah ordernya tercatat, yang dilihat berikutnya portofolionya */
const odKePosisi = ok => { if (ok && S.view === 'kelola' && S.tab === 'orderdesk') pergi('#kelola-orderdesk-posisi'); };
/* Dikerjakan berurutan seperti di server, supaya kasnya ketahuan cukup atau nggak dari awal */
function odCobaUrut(l) {
  const m = od(); let order = m.order; const salah = [];
  for (const u of l) { const o = odDariUsul(u), p = odPorto(m.cfg, order, m.tutup), c = odCek(o, m.cfg, p, m.tutup, k => m.d.peta.has(k)).salah[0]; if (c) salah.push(`${u.s}, ${c[1].toLowerCase()}`); else order = [...order, { ...o, id: 'x' + u.id, status: 'isi', fillPx: o.px, fillLot: o.lot, fillDate: o.date, created: '9' }]; }
  return { salah, p: odPorto(m.cfg, order, m.tutup) };
}
YAKIN['od.usul'] = r => {
  /* Yang dijual dicatat duluan, supaya hasilnya ikut jadi kas buat yang dibeli */
  const m = od(), l = (r === 'semua' ? odBelum(m) : r.split(',').map(i => m.usulan.find(u => u.id === i)).filter(u => u && !u.pend)).sort((a, b) => (a.side === 'B') - (b.side === 'B')); if (!l.length) return;
  const coba = odCobaUrut(l), n = s => l.filter(u => u.side === s), satu = l.length === 1 && l[0], minggu = at(idx(m.tanggal)).getUTCDay() % 6 === 0;
  return { judul: satu ? `Catat ${odSisi(satu.side).toLowerCase()} ${nf(satu.lot)} lot ${esc(satu.s)}?` : `Catat ${l.length} order sekaligus?`, isi: `${satu ? 'Ordernya' : 'Semuanya'} langsung dianggap terisi di harga usulan. ${odKapan(m.tanggal)}${satu ? '' : ' Kalau satu ditolak, semuanya batal.'} ${OD_URUNG}${coba.salah.length ? `<br><b class="warn">Kemungkinan ditolak:</b> ${esc(coba.salah.slice(0, 3).join('; '))}${coba.salah.length > 3 ? `, dan ${coba.salah.length - 3} lagi` : ''}. Kurangi yang dipilih, atau ubah lotnya dulu.` : ''}`,
    fakta: [...(satu ? [['Harga', odHarga(satu)], ['Nilai', rp(satu.lot * 100 * satu.px)]] : ['B', 'S'].filter(s => n(s).length).map(s => [`${odSisi(s)}, ${n(s).length} saham`, `${rp(sum(n(s), u => u.lot * 100 * u.px))}<br><span style="font-weight:400;font-size:12px;color:var(--mute)">${esc(n(s).map(u => u.s).join(', '))}</span>`])), ['Tanggal eksekusi', `${odTgl(m.tanggal)}${minggu ? '<br><span class="warn">hari libur bursa</span>' : ''}`], ['Kas bebas', `${rp(m.p.freeCash)} jadi ${rp(coba.p.freeCash)}`], ['Porsi saham', `${odPersen(m.p.equityPct)} jadi ${odPersen(coba.p.equityPct)}`]],
    tombol: satu ? 'Eksekusi' : `Eksekusi ${l.length} order`, c: 'main',
    lakukan: () => satu ? change('order.create', odDariUsul(satu), `${odSisi(satu.side)} ${nf(satu.lot)} lot ${satu.s} tercatat`, 'Order Desk', ref => odGanti(ref.order)) : change('order.batch', { order: l.map(odDariUsul) }, `${l.length} order tercatat`, 'Order Desk', ref => { for (const o of ref.order) odGanti(o); lst('odusulan').sel.clear(); }).then(odKePosisi) };
};
YAKIN['od.batal'] = r => { const x = odOrder(r); return x?.status === 'antre' && { judul: 'Batalkan order ini?', isi: `${odSisi(x.side)} ${nf(x.lot)} lot <b>${esc(x.s)}</b> di ${nf(x.px)}. ${x.side === 'B' ? 'Kas yang dipesan balik jadi kas bebas, juga di versi lama Technical Labs.' : 'Lotnya balik bisa dijual.'} ${OD_URUNG}`, tombol: 'Batalkan order', lakukan: () => change('order.cancel', { id: r }, `Order ${x.s} dibatalkan`, 'Order Desk', ref => odGanti(ref.order)) }; };
YAKIN['od.buka'] = r => { const x = odOrder(r), isi_ = x?.status === 'isi'; return x && x.status !== 'antre' && x.src !== OD_KONEKTOR && { judul: 'Kembalikan ke antrean?', isi: `${odSisi(x.side)} ${nf(x.lot)} lot <b>${esc(x.s)}</b>. ${isi_ ? `Catatan terisinya dihapus. ${x.side === 'B' ? 'Sahamnya keluar dari posisi, dan kasnya dipesan buat order ini.' : 'Sahamnya balik ke posisi, dan hasil jualnya hilang.'} ${odKapan(x.fillDate || x.date)}` : 'Kalau order beli, kasnya dipesan lagi.'} ${OD_URUNG}`, tombol: 'Kembalikan', c: isi_ ? 'bad' : 'main', lakukan: () => change('order.reopen', { id: r }, `Order ${x.s} balik ke antrean`, 'Order Desk', ref => odGanti(ref.order)) }; };
F.odisi = {
  ambil: r => { const x = odOrder(r); return x?.status === 'antre' && x.src !== OD_KONEKTOR ? x : null; }, judul: x => `${odSisi(x.side)} ${esc(x.s)} sudah terisi`, tombol: 'Tandai terisi', pesan: x => `${odKapan(x.date)} Sisa lot yang nggak terisi nggak ikut tercatat.`,
  isi: x => [{ k: 'px', l: 'Harga terisi (Rp)', t: 'angka', s: 1, w: 1, min: .01, d: x.px }, { k: 'lot', l: 'Lot terisi', t: 'angka', s: 1, w: 1, min: 1, maks: x.lot, bulat: 1, d: x.lot, h: `Paling banyak ${nf(x.lot)} lot` }, { k: 'tanggal', l: 'Tanggal terisi', t: 'date', w: 1, d: x.date }],
  simpan: (v, x) => ({ nama: 'order.fill', data: { id: x.id, px: v.px, lot: v.lot, tanggal: iso(v.tanggal) }, pesan: `Order ${x.s} terisi ${nf(v.lot)} lot`, jenis: 'Order Desk', fn: ref => odGanti(ref.order) }),
};
YAKIN['od.mulai'] = dari => {
  const m = od(); if (m.p.seeded || !m.d.asof) return; const x = dari === 'model' ? odModel(m) : { date: m.d.asof, cash: m.cfg.modal, hold: [], navs: [], start: m.d.asof, nav: m.cfg.modal }; if (!x) return;
  return { judul: `Mulai ${OD_NAMA[m.pf]} ${dari === 'model' ? 'dari model' : 'kosong'}?`, isi: `Portofolionya langsung tampil di versi lama Technical Labs, dan dari situ posisinya cuma berubah lewat order di sini. ${OD_URUNG} Setelah ada order, titik mulainya nggak bisa diganti lagi.`, fakta: [['Per tanggal', odTgl(x.date)], ['Saham', x.hold.length ? `${x.hold.length} emiten` : 'Belum ada'], ['Kas', rpx(x.cash)], ['Nilai portofolio', rpx(x.nav)]], tombol: 'Mulai', c: 'main',
    lakukan: () => change('portfolio.start', { pf: m.pf, from: dari, date: x.date, cash: x.cash, hold: x.hold, navs: x.navs, start: x.start }, `${OD_NAMA[m.pf]} dimulai${dari === 'model' ? `, ${x.hold.length} saham dari model` : ' kosong'}`, 'Order Desk', ref => { od().d.konfig[m.pf] = ref.konfig; }) };
};
F.odaturan = {
  judul: () => `Aturan ${OD_NAMA[S.pf]}`, ambil: () => null, tombol: 'Periksa dulu',
  isi: () => { const c = od().cfg; return [{ k: 'modal', l: 'Modal awal (Rp)', t: 'uang', s: 1, w: 1, min: 1, d: c.modal }, { k: 'cap', l: 'Batas bobot per saham (%)', t: 'angka', s: 1, w: 1, min: .5, maks: 100, d: c.cap }, { k: 'buyFee', l: 'Biaya beli (%)', t: 'angka', s: 1, w: 1, maks: 5, d: c.buyFee }, { k: 'sellFee', l: 'Biaya jual (%)', t: 'angka', s: 1, w: 1, maks: 5, d: c.sellFee }]; },
  cek: v => { const c = od().cfg; return Object.keys(v).every(k => v[k] === c[k]) ? ['modal', 'Belum ada yang diubah'] : null; },
  simpan: v => { S.odAturan = { pf: S.pf, v }; openD('yakin', 'od.aturan:x', true); },
};
YAKIN['od.aturan'] = () => {
  const a = S.odAturan; if (!a || a.pf !== S.pf) return; const m = od(), c = m.cfg, p = odPorto({ ...c, ...a.v }, m.order, m.tutup), hit = ['modal', 'buyFee', 'sellFee'].some(k => a.v[k] !== c[k]), f = (l, k, g) => a.v[k] === c[k] ? [] : [[l, `${g(c[k])} jadi ${g(a.v[k])}`]];
  return { judul: 'Pakai aturan ini?', isi: `${!hit ? 'Batas bobot cuma dipakai di tombol porsi waktu membuat order. Angka di situs nggak berubah.' : 'Semua order yang sudah lewat ikut dihitung ulang dengan angka ini, jadi kas, laba, dan garis nilai portofolio di versi lama Technical Labs berubah sejak awal.'} ${OD_URUNG}`, fakta: [...f('Modal awal', 'modal', rpx), ...f('Batas bobot', 'cap', v => odPersen(v, v % 1 ? 1 : 0)), ...f('Biaya beli', 'buyFee', v => odPersen(v, 2)), ...f('Biaya jual', 'sellFee', v => odPersen(v, 2)), ...(hit ? [['Nilai portofolio', `${rpx(m.p.nav)} jadi ${rpx(p.nav)}`]] : [])], tombol: 'Pakai aturan ini', c: hit ? 'bad' : 'main',
    lakukan: () => change('portfolio.rule', { pf: a.pf, ...a.v }, `Aturan ${OD_NAMA[a.pf]} disimpan`, 'Order Desk', ref => { od().d.konfig[a.pf] = ref.konfig; }).then(ok => { if (ok) { delete DRAF['form:odaturan']; S.odAturan = null; } }) };
};

/* ---------- Tiket order ----------
   id: baru, K.KODE dari konsensus, T.KODE tambah posisi, J.KODE jual posisi, atau U.usulan */
function odAwal(id) {
  const m = od(), [a, ...b] = id.split('.'), k = b[0], h = m.p.holdings.find(x => x.s === k), dasar = { s: '', side: 'B', type: 'limit', px: null, lot: 1, sl: null, tp: null, date: m.tanggal, src: 'manual', note: '' };
  if (id === 'baru') return dasar;
  if (a === 'K') { const c = m.kandidat.find(x => x.s === k); return c && { ...dasar, s: k, px: c.close, sl: m.picks ? odBulat(c.sl || c.close * .9) : null, tp: m.picks && c.tp ? odBulat(c.tp) : null }; }
  if (a === 'T' || a === 'J') return h && { ...dasar, s: k, side: a === 'T' ? 'B' : 'S', px: h.last, lot: a === 'T' ? 1 : h.lot, sl: h.sl, tp: h.tp, note: a === 'T' ? 'Tambah posisi' : 'Jual posisi' };
  const u = m.usulan.find(x => x.id === b.join('.')); return u && { ...dasar, s: u.s, side: u.side, type: u.type, px: u.px, lot: u.lot, sl: u.sl, tp: u.tp, src: `model ${u.a} (revisi)`, note: `Revisi usulan: ${u.a}` };
}
/* Database menyimpan dua angka desimal, jadi segitu juga yang ditulis di isian */
const odTeks = v => { if (v == null) return ''; v = Math.round(v * 100) / 100; return nf(v, String(v).split('.')[1]?.length || 0); }; const odBaca = s => String(s ?? '').trim() ? keAngka(s) : null;
const odBacaTiket = (v, awal) => ({ ...awal, side: v('side'), s: v('s').trim().toUpperCase(), type: v('type'), px: odBaca(v('px')) ?? 0, lot: odBaca(v('lot')) ?? 0, sl: odBaca(v('sl')), tp: odBaca(v('tp')), date: v('date'), note: v('note').trim() });
DET.order = id => {
  if (!K('orderdesk') && !odMemo.d) return; const x = odAwal(id); if (!x) return; const m = od(), draf = DRAF['order:' + id] || {}, teks_ = { side: x.side, s: x.s, type: x.type, px: odTeks(x.px), lot: odTeks(x.lot), sl: odTeks(x.sl), tp: odTeks(x.tp), date: x.date, note: x.note };
  const o = odBacaTiket(k => draf['or-' + k] ?? teks_[k], x), f = (k, l, atr, tangga) => { const i = `<input class="in" id="or-${k}" ${atr} value="${esc(teks_[k])}" autocomplete="off">`; return `<div><label class="label" for="or-${k}">${l}</label>${tangga ? `<div class="tangga"><button type="button" class="ib" data-do="orlangkah:${k}:-1" aria-label="Kurangi ${l.toLowerCase()}">−</button>${i}<button type="button" class="ib" data-do="orlangkah:${k}:1" aria-label="Tambah ${l.toLowerCase()}">+</button></div>` : i}</div>`; };
  return {
    title: 'Buat order', body: `<p class="say">${OD_NAMA[m.pf]}. Setelah diperiksa, ordernya langsung tercatat terisi.</p><div class="fields dua-">
      <div><label class="label" for="or-side">Beli atau jual</label><select class="in" id="or-side">${opsi([['B', 'Beli'], ['S', 'Jual']], x.side)}</select></div>
      <div><label class="label" for="or-s">Kode saham</label><input class="in" id="or-s" list="or-daftar" maxlength="8" placeholder="Misalnya BBRI" value="${esc(x.s)}" autocomplete="off" autocapitalize="characters"><datalist id="or-daftar">${m.d.saham.map(([k, n]) => `<option value="${esc(k)}">${esc(n)}</option>`).join('')}</datalist></div>
      <div class="penuh"><label class="label" for="or-type">Tipe order</label><select class="in" id="or-type">${opsi([['limit', 'Limit'], ['open', 'Di harga pembukaan (HAKA)']], x.type)}</select></div>
      ${f('px', 'Harga (Rp)', 'inputmode="decimal"', 1)}${f('lot', 'Lot', 'inputmode="numeric"', 1)}
      <div class="penuh" id="or-porsi" ${o.side === 'B' ? '' : 'hidden'}><span class="label" id="or-cepat">Isi lot dari porsi portofolio, batasnya ${nf(m.cfg.cap)}%</span><div class="seg" role="group" aria-labelledby="or-cepat">${[2, 5, 10, 15, 20].filter(p => p <= m.cfg.cap).map(p => `<button type="button" data-do="orporsi:${p}">${p}%</button>`).join('')}</div></div>
      ${f('sl', 'Stop loss', 'inputmode="decimal" placeholder="Opsional"')}${f('tp', 'Take profit', 'inputmode="decimal" placeholder="Opsional"')}
      <div class="penuh"><label class="label" for="or-date">Tanggal eksekusi</label><input class="in" id="or-date" type="date" value="${esc(x.date)}"></div>
      <div class="penuh"><label class="label" for="or-note">Catatan</label><input class="in" id="or-note" maxlength="120" value="${esc(x.note)}" autocomplete="off"></div></div><div id="or-hit" aria-live="polite">${odHitTiket(o)}</div>`,
    foot: B('Batal', S.stack.length > 1 ? 'pop' : 'close') + B('Periksa dulu', 'orperiksa:' + id, 'main'),
  };
};
const odCekTiket = o => { const m = od(), c = odCek(o, m.cfg, m.p, m.tutup, k => m.d.peta.has(k)); if (!Number.isInteger(o.lot) && o.lot > 0) c.salah.push(['lot', 'Lot harus bilangan bulat']); for (const [k, l] of [['px', 'Harga'], ['lot', 'Lot'], ['sl', 'Stop loss'], ['tp', 'Take profit']]) if (Number.isNaN(o[k]) || (['sl', 'tp'].includes(k) && o[k] != null && !(o[k] > 0))) c.salah.unshift([k, `${l} harus angka lebih dari nol`]); if (!/^\d{4}-\d\d-\d\d$/.test(o.date)) c.salah.push(['date', 'Tanggal eksekusinya belum diisi']); else if (at(idx(o.date)).getUTCDay() % 6 === 0) c.awas.push('Tanggal eksekusinya hari libur bursa'); return c; };
const odFaktaTiket = o => { const m = od(), n = odNilaiOrder(o, m.cfg, m.p.nav), beli = o.side === 'B'; return [['Nilai order', rpx(n.val)], [`Biaya ${odPersen(beli ? m.cfg.buyFee : m.cfg.sellFee, 2)}`, rpx(n.fee)], [beli ? 'Total bayar' : 'Uang diterima', `<b>${rpx(n.total)}</b>`], ['Bobot order ini', `${odPersen(n.weight, 2)} dari portofolio`], ...(beli ? [['Kas bebas setelahnya', rpx(m.p.freeCash - n.total)]] : []), ...(beli && o.sl > 0 ? [['Risiko sampai SL', `${rpx(n.risk)}, ${odPersen(n.riskPct, 2)}`]] : [])]; };
function odHitTiket(o) {
  const x = od().d.peta.get(o.s), nama = x ? `${esc(x.nama)}, penutupan ${x.tutup ? nf(x.tutup) : 'belum ada'}. ` : '';
  if (!x || !(o.px > 0) || !(o.lot > 0)) return `<p class="bantu">${nama}Isi kode, harga, dan lot buat lihat hitungannya.</p>`;
  const c = odCekTiket(o); return `<p class="bantu" style="margin-bottom:6px">${nama}Fraksinya Rp${odFraksi(o.px)}.</p>${facts(odFaktaTiket(o))}${[...c.salah.map(s => [s[1], 'down']), ...c.awas.map(s => [s, 'warn'])].map(([t, k]) => `<p class="say" style="margin-top:6px"><b class="${k}">${esc(t)}.</b></p>`).join('')}`;
}
const odTiketKini = () => odBacaTiket(k => $('or-' + k).value, odAwal(S.stack.at(-1).id)), odSegarkan = () => { if ($('or-hit')) $('or-hit').innerHTML = odHitTiket(odTiketKini()); };
Object.assign(ACT, {
  orlangkah(k, arah) { const e = $('or-' + k), v = odBaca(e.value) || 0; e.value = odTeks(k === 'px' ? odLangkah(v, +arah) : Math.max(1, (Math.trunc(v) || (+arah < 0 ? 1 : 0)) + +arah)); odSegarkan(); },
  orporsi(p) { const m = od(), n = odLotPorsi(+p, odBaca($('or-px').value), m.p.nav, m.cfg); if (n == null) return toast('Isi harganya dulu'); $('or-lot').value = odTeks(n); odSegarkan(); },
  orperiksa(id) {
    const o = odTiketKini(), { salah } = odCekTiket(o); for (const e of all('[aria-invalid]', $('insp'))) e.removeAttribute('aria-invalid');
    if (salah.length) { odSegarkan(); const e = $('or-' + salah[0][0]); e.setAttribute('aria-invalid', 'true'); e.focus(); return toast(salah[0][1]); }
    S.odTiket = { id, o }; openD('yakin', 'od.kirim:' + id, true);
  },
});
YAKIN['od.kirim'] = id => {
  const t = S.odTiket; if (!t || t.id !== id) return; const o = t.o, { awas } = odCekTiket(o);
  return { judul: `Catat ${odSisi(o.side).toLowerCase()} ${nf(o.lot)} lot ${esc(o.s)}?`, isi: `Ordernya langsung dianggap terisi di ${odTeks(o.px)}. ${odKapan(o.date)} ${OD_URUNG}${awas.length ? `<br><b class="warn">${esc(awas.join('. '))}.</b>` : ''}`, fakta: [['Portofolio', OD_NAMA[S.pf]], ['Tanggal eksekusi', odTgl(o.date)], ...odFaktaTiket(o)], tombol: `Catat ${odSisi(o.side).toLowerCase()}`, c: 'main',
    lakukan: () => change('order.create', odIsi(o), `${odSisi(o.side)} ${nf(o.lot)} lot ${o.s} tercatat`, 'Order Desk', ref => odGanti(ref.order)).then(ok => { if (ok) { delete DRAF['order:' + id]; S.odTiket = null; } odKePosisi(ok); }) };
};
/* Sama dengan tiket lama: ganti kode mengisi harga penutupannya, ganti ke jual mengisi lot yang bisa dijual */
document.addEventListener('input', e => {
  const k = /^or-(side|s|type|px|lot|sl|tp|date|note)$/.exec(e.target.id || '')?.[1]; if (!k || S.stack.at(-1)?.k !== 'order') return;
  e.target.removeAttribute('aria-invalid'); const m = od(), kode = $('or-s').value.trim().toUpperCase(), manual = odAwal(S.stack.at(-1).id).src === 'manual';
  if (k === 's') { const cl = m.tutup(kode); if (cl > 0 && kode !== e.target.dataset.lalu && (manual || !odBaca($('or-px').value))) $('or-px').value = odTeks(cl); e.target.dataset.lalu = kode; }
  if (k === 'side') { $('or-porsi').hidden = e.target.value !== 'B'; const h = m.p.holdings.find(x => x.s === kode); if (e.target.value === 'S' && h) { $('or-lot').value = odTeks(Math.max(1, odBisaJual(m.p, kode))); $('or-px').value = odTeks(h.last); } }
  odSegarkan();
});
