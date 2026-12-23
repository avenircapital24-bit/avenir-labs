/* ================= Order Desk =================
   Uang portofolio dihitung ulang dari order yang terisi, jadi kas, posisi, dan laba nggak pernah beda dari riwayatnya. */
const sahamKode = k => K('orderdesk').saham.find(x => x.kode === k);
function porto(pf = S.pf) {
  const d = K('orderdesk'), P = d.porto[pf], pos = {}, jual = []; let kas_ = P.modal;
  for (const o of d.order.filter(o => o.pf === pf && o.status === 'isi').sort((a, b) => a.isi.day - b.isi.day || a.no - b.no)) {
    const n = o.isi.px * o.isi.lot * 100, p = pos[o.kode] ||= { id: o.kode, kode: o.kode, lot: 0, modal: 0, day: o.isi.day };
    if (o.side === 'B') { const b = n * (1 + P.beli / 100); kas_ -= b; p.lot += o.isi.lot; p.modal += b; p.sl = o.sl ?? p.sl; p.tp = o.tp ?? p.tp; }
    else { const rata = p.modal / p.lot, b = n * (1 - P.jual / 100); kas_ += b; jual.push({ id: o.id, o, kode: o.kode, lot: o.isi.lot, beli: rata / 100, px: o.isi.px, laba: b - rata * o.isi.lot, pct: b / (rata * o.isi.lot) - 1, day: o.isi.day }); p.modal -= rata * o.isi.lot; p.lot -= o.isi.lot; }
    if (p.lot <= 0) delete pos[o.kode];
  }
  const antre = d.order.filter(o => o.pf === pf && o.status === 'antre'), list = Object.values(pos);
  for (const p of list) { p.kini = sahamKode(p.kode).harga; p.nilai = p.kini * p.lot * 100; p.laba = p.nilai - p.modal; }
  const saham = sum(list, p => p.nilai), nav = kas_ + saham, pesan = sum(antre.filter(o => o.side === 'B'), o => o.px * o.lot * 100 * (1 + P.beli / 100));
  for (const p of list) p.bobot = p.nilai / nav;
  return { P, pf, kas: kas_, bebas: kas_ - pesan, pesan, list, jual, antre, saham, nav, laba: sum(list, p => p.laba), real: sum(jual, x => x.laba) };
}
const sisi = s => s === 'B' ? '<span class="up">Beli</span>' : '<span class="down">Jual</span>';
const STATUS_ORDER = { antre: ['Antre', 'warn'], isi: ['Terisi', 'up'], batal: ['Batal', ''] };
const naikTurun = (v, f = pc) => `<span class="${v > 0 ? 'up' : v < 0 ? 'down' : ''}">${sg(v, f)}</span>`;
KEL.orderdesk = {
  label: 'Order Desk', ket: 'Portofolio, order, dan rencana transaksi buat Avenir Picks dan Avenir Investing.',
  judul(d) { if (!d.porto[S.pf].mulai) return `${esc(d.porto[S.pf].nama)} belum dimulai`; const n = porto().antre.length, u = d.usulan.filter(x => x.pf === S.pf).length; return n ? `${n} order masih antre` : u ? `${u} usulan nunggu diputuskan` : 'Nggak ada order yang antre'; },
  samping: d => saringGrafik('pf', S.pf, Object.entries(d.porto).map(([k, p]) => [k, p.nama.replace('Avenir ', '')]), 'Portofolio'),
  alat: d => (d.porto[S.pf].mulai ? B(ic('plus') + 'Buat order', 'open:order:baru', 'main') : ''),
  angka(d) { const p = porto(); if (!p.P.mulai) return [['Modal awal', rp(p.P.modal), 'belum dipakai'], ['Batas satu saham', `${p.P.batas}%`, 'dari nilai portofolio'], ['Kondisi pasar', esc(d.pasar.label), `target ${d.pasar.saham}% di saham`], ['Biaya', `${nf(p.P.beli, 2)}% / ${nf(p.P.jual, 2)}%`, 'beli dan jual']];
    return [['Nilai portofolio', rp(p.nav), `${naikTurun(p.nav / p.P.modal - 1)} dari modal ${rp(p.P.modal)}`], ['Kas bebas', rp(p.bebas), p.pesan ? `${rp(p.pesan)} dipesan order beli` : 'nggak ada yang dipesan'], ['Porsi saham', pc(p.saham / p.nav, 0), `${p.list.length} emiten, target ${d.pasar.saham}%`], ['Laba berjalan', `<span class="${p.laba >= 0 ? 'up' : 'down'}">${sg(p.laba, rp)}</span>`, `sudah direalisasi ${sg(p.real, rp)}`]]; },
  bagian(d) {
    if (!d.porto[S.pf].mulai) return { mulai: { l: 'Mulai', isi: () => grid(sec('Mulai portofolio ini', 'Pilih salah satu. Bisa diurungkan.', `<div class="dua-pilih"><div><b>Dari portofolio model</b><p>${d.model.invest.length} emiten langsung masuk antrean beli: ${esc(d.model.invest.map(x => x[0]).join(', '))}.</p>${B('Pakai portofolio model', 'kel:porto.model:' + S.pf, 'main')}</div><div><b>Mulai kosong</b><p>Modal ${rp(d.porto[S.pf].modal)} utuh sebagai kas, order dibuat satu per satu.</p>${B('Mulai kosong', 'kel:porto.kosong:' + S.pf)}</div></div>`)) } };
    const p = porto();
    return {
      saham: { l: 'Konsensus hari ini', n: d.saham.filter(x => x.plan).length, isi: () => grid(polos(daftar('odsaham'))) },
      usulan: { l: 'Usulan', n: L.odusulan.data().length, isi: () => grid(polos(daftar('odusulan'))) },
      antre: { l: 'Order antre', n: p.antre.length, isi: () => grid(polos(daftar('odantre'))) },
      posisi: { l: 'Portofolio', n: p.list.length, isi: () => grid(polos(daftar('odposisi'))) },
      jual: { l: 'Realized', n: p.jual.length, isi: () => grid(polos(daftar('odjual'))) },
      riwayat: { l: 'Riwayat order', n: L.odriwayat.data().length, isi: () => grid(polos(daftar('odriwayat'))) },
      aturan: { l: 'Aturan', isi: () => grid(sec('Aturan yang dipakai waktu mengecek order', esc(p.P.nama), facts([['Batas satu saham', `${p.P.batas}% dari nilai portofolio`], ['Target porsi saham', `${d.pasar.saham}% saat pasar ${esc(d.pasar.label.toLowerCase())}`], ['Biaya beli', `${nf(p.P.beli, 2)}%`], ['Biaya jual', `${nf(p.P.jual, 2)}%`], ['Satu lot', '100 lembar']]), '', 'w6'), sec('Fraksi harga BEI', 'Harga limit harus kelipatan ini.', facts([['Di bawah Rp200', 'Rp1'], ['Rp200 sampai di bawah Rp500', 'Rp2'], ['Rp500 sampai di bawah Rp2.000', 'Rp5'], ['Rp2.000 sampai di bawah Rp5.000', 'Rp10'], ['Rp5.000 ke atas', 'Rp25']]), '', 'w6')) },
    };
  },
};
const kodeNama = { l: 'Kode', v: x => x.kode, sub: x => esc(namaEmiten(x.kode)), s: x => x.kode };
L.odsaham = {
  menu: 'orderdesk', satuan: 'saham', hint: 'Cari kode atau nama', data: () => K('orderdesk').saham.map(x => ({ id: x.kode, ...x })), cari: x => x.kode + ' ' + x.nama,
  tab: { l: 'Saringan konsensus', opsi: () => [['semua', 'Semua'], ['plan', 'Masuk plan'], ['skor', 'Skor +3 ke atas'], ['naik', 'Naik 13% ke atas']], cocok: (x, v) => v === 'semua' || (v === 'plan' ? x.plan > 0 : v === 'skor' ? x.skor >= 3 : x.ubah >= .13) },
  kolom: [{ ...kodeNama, sub: x => `${esc(x.nama)}${x.plan ? ' <span class="lbl">Plan</span>' : ''}` }, { l: 'Harga', num: 1, v: x => nf(x.harga), s: x => x.harga }, { l: 'Hari ini', num: 1, v: x => naikTurun(x.ubah), s: x => x.ubah }, { l: 'Skor', num: 1, v: x => '+' + x.skor, s: x => x.skor }, { l: 'Teknikal', num: 1, drop: 1, v: x => `${x.tek}/4`, s: x => x.tek }, { l: 'Plan', num: 1, v: x => x.plan ? nf(x.plan, 1) + '%' : '-', s: x => x.plan }, { l: 'SL dan TP', num: 1, drop: 1, v: x => `${nf(x.sl)} / ${nf(x.tp)}`, s: x => x.sl }, { l: 'Asing 5 hari', num: 1, drop: 1, v: x => naikTurun(x.asing), s: x => x.asing }],
  detail(x) { const p = porto(), punya = p.list.find(y => y.kode === x.kode); return { title: `${esc(x.kode)}, ${esc(x.nama)}`, body: `<div><p class="big">${nf(x.harga)}</p><p>${naikTurun(x.ubah)} hari ini</p></div>${facts([['Skor konsensus', '+' + x.skor], ['Teknikal', `${x.tek} dari 4 sinyal`], ['Porsi di plan', x.plan ? nf(x.plan, 1) + '% NAV' : 'Nggak masuk plan'], ['Stop loss', nf(x.sl)], ['Take profit', nf(x.tp)], ['Asing 5 hari', naikTurun(x.asing)], ['Dimiliki sekarang', punya ? `${nf(punya.lot)} lot, ${pc(punya.bobot)} NAV` : 'Belum ada']])}`, foot: (punya ? B('Jual', 'push:order:S.' + x.kode) : '') + B('Beli', 'push:order:B.' + x.kode, 'main') }; },
  kosong: ['Screener belum jalan hari ini', 'Hasilnya muncul setelah data penutupan masuk.'],
};
const kolomOrder = [{ ...kodeNama, sub: x => `${sisi(x.side)} ${nf(x.lot)} lot` }, { l: 'Harga', num: 1, v: x => nf(x.px), s: x => x.px }, { l: 'Nilai', num: 1, v: x => rp(x.px * x.lot * 100), s: x => x.px * x.lot }];
L.odusulan = {
  menu: 'orderdesk', satuan: 'usulan', hint: 'Cari kode', data: () => K('orderdesk').usulan.filter(x => x.pf === S.pf), cari: x => x.kode + ' ' + namaEmiten(x.kode),
  kolom: [...kolomOrder, { l: 'Alasan', w: 1, hp: '', v: x => esc(x.alasan) }],
  detail: x => ({ title: `Usulan ${x.side === 'B' ? 'beli' : 'jual'} ${esc(x.kode)}`, body: `<div><p class="big">${nf(x.lot)} lot</p><p>di harga ${nf(x.px)}, nilainya ${rp(x.px * x.lot * 100)}</p></div><p class="say">${esc(x.alasan)}.</p>${facts([['Stop loss', x.sl ? nf(x.sl) : '-'], ['Take profit', x.tp ? nf(x.tp) : '-'], ['Harga sekarang', nf(sahamKode(x.kode)?.harga ?? x.px)]])}`, foot: B('Abaikan', 'kel:usul.abai:' + x.id) + B('Periksa order', 'push:order:' + x.id, 'main') }),
  kosong: ['Semua usulan sudah diputuskan', 'Usulan baru datang dari screener setelah penutupan.'],
};
L.odantre = {
  menu: 'orderdesk', satuan: 'order', hint: 'Cari kode', data: () => porto().antre, cari: x => x.kode + ' ' + namaEmiten(x.kode),
  kolom: [...kolomOrder, { l: 'Tipe', drop: 1, v: x => x.tipe === 'open' ? 'Harga pembukaan' : 'Limit' }, { l: 'Dieksekusi', v: x => lama(x.day), s: x => x.day }],
  detail: x => detailOrder(x), kosong: ['Nggak ada order yang antre', 'Buat order baru, atau ambil dari usulan.', B('Buat order', 'open:order:baru')],
};
L.odposisi = {
  menu: 'orderdesk', satuan: 'emiten', hint: 'Cari kode', data: () => porto().list, cari: x => x.kode + ' ' + namaEmiten(x.kode),
  kolom: [kodeNama, { l: 'Lot', num: 1, v: x => nf(x.lot), s: x => x.lot }, { l: 'Rata-rata beli', hp: 'Rata-rata', num: 1, v: x => nf(x.modal / x.lot / 100), s: x => x.modal / x.lot }, { l: 'Harga', num: 1, drop: 1, v: x => nf(x.kini), s: x => x.kini }, { l: 'Nilai', num: 1, v: x => rp(x.nilai), s: x => x.nilai }, { l: 'Bobot', num: 1, v: x => pc(x.bobot), s: x => x.bobot }, { l: 'Laba', num: 1, v: x => naikTurun(x.laba / x.modal), s: x => x.laba / x.modal }],
  detail: x => ({ title: `${esc(x.kode)}, ${esc(namaEmiten(x.kode))}`, body: `<div><p class="big ${x.laba >= 0 ? 'up' : 'down'}">${sg(x.laba, rp)}</p><p>${sg(x.laba / x.modal, pc)} sejak ${thn(x.day)}, sudah termasuk biaya beli</p></div>${x.sl && x.kini <= x.sl ? '<p class="say"><b class="down">Sudah di bawah stop loss.</b></p>' : x.tp && x.kini >= x.tp ? '<p class="say"><b class="up">Sudah lewat take profit.</b></p>' : ''}${facts([['Lot', nf(x.lot)], ['Rata-rata beli', nf(x.modal / x.lot / 100)], ['Harga sekarang', nf(x.kini)], ['Nilai', rpx(x.nilai)], ['Bobot', `${pc(x.bobot)} dari batas ${porto().P.batas}%`], ['Stop loss', x.sl ? nf(x.sl) : '-'], ['Take profit', x.tp ? nf(x.tp) : '-']])}`, foot: B('Jual', 'push:order:S.' + x.kode) + B('Tambah', 'push:order:B.' + x.kode, 'main') }),
  kosong: ['Belum punya saham', 'Posisi muncul setelah order beli terisi.', B('Buat order', 'open:order:baru')],
};
L.odjual = {
  menu: 'orderdesk', satuan: 'transaksi jual', hint: 'Cari kode', data: () => porto().jual, cari: x => x.kode + ' ' + namaEmiten(x.kode),
  kolom: [{ ...kodeNama, sub: x => `${nf(x.lot)} lot` }, { l: 'Dijual', v: x => tgl(x.day), s: x => x.day }, { l: 'Rata-rata beli', hp: 'Beli', num: 1, v: x => nf(x.beli), s: x => x.beli }, { l: 'Harga jual', hp: 'Jual', num: 1, v: x => nf(x.px), s: x => x.px }, { l: 'Hasil', num: 1, v: x => naikTurun(x.pct), s: x => x.pct }, { l: 'Laba rugi', num: 1, v: x => naikTurun(x.laba, rp), s: x => x.laba }],
  detail: x => detailOrder(x.o), kosong: ['Belum ada yang dijual', 'Hasil jual, sudah dipotong biaya, tampil di sini.'],
};
L.odriwayat = {
  menu: 'orderdesk', satuan: 'order', hint: 'Cari kode', data: () => K('orderdesk').order.filter(x => x.pf === S.pf).sort((a, b) => b.no - a.no), cari: x => x.kode + ' ' + namaEmiten(x.kode),
  saring: [{ k: 'st', l: 'Semua status', o: () => Object.entries(STATUS_ORDER).map(([k, v]) => [k, v[0]]), cocok: (x, v) => x.status === v }, { k: 'sd', l: 'Beli dan jual', o: () => [['B', 'Beli'], ['S', 'Jual']], cocok: (x, v) => x.side === v }],
  kolom: [...kolomOrder, { l: 'Tanggal', v: x => tgl(x.isi?.day ?? x.day), s: x => x.isi?.day ?? x.day }, { l: 'Sumber', drop: 1, v: x => esc(x.sumber === 'manual' ? 'Manual' : x.sumber === 'model' ? 'Portofolio model' : 'Usulan') }, { l: 'Status', hp: '', v: x => tag(...STATUS_ORDER[x.status]), s: x => x.status }],
  detail: x => detailOrder(x), kosong: ['Belum ada order', 'Semua order, termasuk yang batal, tercatat di sini.'],
};
const detailOrder = x => ({
  title: `${x.side === 'B' ? 'Beli' : 'Jual'} ${esc(x.kode)}`, body: `<div><p class="big">${nf(x.isi?.lot ?? x.lot)} lot</p><p>di harga ${nf(x.isi?.px ?? x.px)}, nilainya ${rp((x.isi?.px ?? x.px) * (x.isi?.lot ?? x.lot) * 100)}</p></div>${facts([['Status', tag(...STATUS_ORDER[x.status])], ['Tipe', x.tipe === 'open' ? 'Harga pembukaan' : `Limit ${nf(x.px)}`], [x.isi ? 'Terisi' : 'Dieksekusi', thn(x.isi?.day ?? x.day)], ['Stop loss', x.sl ? nf(x.sl) : '-'], ['Take profit', x.tp ? nf(x.tp) : '-'], ...(x.catatan ? [['Catatan', esc(x.catatan)]] : [])])}`,
  foot: x.status === 'antre' ? B('Batalkan', 'push:yakin:order.batal:' + x.id, 'bad') + B('Ubah', 'push:order:ubah.' + x.id) + B('Tandai terisi', 'push:form:orderisi:' + x.id, 'main') : B('Tutup', S.stack.length > 1 ? 'pop' : 'close'),
});
YAKIN['order.batal'] = r => { const x = K('orderdesk').order.find(o => o.id === r); return x && x.status === 'antre' && { judul: 'Batalkan order ini?', isi: `${x.side === 'B' ? 'Beli' : 'Jual'} ${nf(x.lot)} lot <b>${esc(x.kode)}</b> di ${nf(x.px)}. ${x.side === 'B' ? 'Kas yang dipesan balik jadi kas bebas.' : ''}`, tombol: 'Batalkan order', lakukan: () => change('order.cancel', { id: r }, `Order ${x.kode} dibatalkan`, 'Order Desk', () => { const o = K('orderdesk').order.find(o => o.id === r); if (o) o.status = 'batal'; }) }; };
F.orderisi = {
  ambil: r => K('orderdesk').order.find(o => o.id === r && o.status === 'antre'), judul: x => `${x.side === 'B' ? 'Beli' : 'Jual'} ${esc(x.kode)} sudah terisi`, tombol: 'Simpan', pesan: 'Isi sesuai konfirmasi dari sekuritas. Kas dan posisi dihitung ulang dari sini.',
  isi: x => [{ k: 'hpx', l: 'Harga terisi', t: 'uang', w: 1, min: 1, d: x.px, s: 1 }, { k: 'hlot', l: 'Lot terisi', t: 'angka', w: 1, min: 1, maks: x.lot, d: x.lot, s: 1, h: `Paling banyak ${nf(x.lot)} lot. Sisanya dianggap batal.` }, { k: 'hday', l: 'Tanggal terisi', t: 'date', w: 1, d: Math.min(T, x.day) }],
  cek: (v, x) => !Number.isInteger(v.hlot) ? ['hlot', 'Lot harus bilangan bulat'] : v.hday > T ? ['hday', 'Tanggalnya belum lewat'] : x.side === 'B' && v.hpx * v.hlot * 100 * (1 + porto(x.pf).P.beli / 100) > porto(x.pf).kas ? ['hpx', 'Kasnya nggak cukup'] : null,
  simpan: (v, x) => ({ nama: 'order.fill', data: { id: x.id, px: v.hpx, lot: v.hlot, tanggal: iso(v.hday) }, pesan: `Order ${x.kode} terisi ${nf(v.hlot)} lot`, jenis: 'Order Desk', fn: () => { const o = K('orderdesk').order.find(o => o.id === x.id); if (o) { o.status = 'isi'; o.isi = { px: v.hpx, lot: v.hlot, day: v.hday }; } } }),
};
/* Tiket order. id: baru, id usulan, "B.KODE", "S.KODE", atau "ubah.id" */
function awalOrder(id) {
  const d = K('orderdesk'), [a, b] = id.split('.'), dasar = { side: 'B', kode: '', tipe: 'limit', px: null, lot: null, sl: null, tp: null, day: hariBursaDepan(), catatan: '', sumber: 'manual' };
  if (a === 'ubah') return d.order.find(o => o.id === b && o.status === 'antre');
  if (id === 'baru') return dasar;
  if (a === 'B' || a === 'S') { const x = sahamKode(b); return x && { ...dasar, side: a, kode: b, px: x.harga, ...(a === 'B' ? { sl: x.sl, tp: x.tp } : { lot: porto().list.find(p => p.kode === b)?.lot }) }; }
  const u = d.usulan.find(x => x.id === id); return u && { ...dasar, ...u, sumber: 'usulan' };
}
function hariBursaDepan() { let i = T + 1; while ([0, 6].includes(at(i).getUTCDay())) i++; return i; }
DET.order = id => {
  if (!K('orderdesk')) return; const x = awalOrder(id); if (!x) return;
  const f = (k, l, v, o = '', tangga) => `<div><label class="label" for="or-${k}">${l}</label>${tangga ? `<div class="tangga"><button type="button" class="ib" data-do="orlangkah:${k}:-1" aria-label="Kurangi ${l.toLowerCase()}">−</button><input class="in" id="or-${k}" ${o} value="${esc(v ?? '')}" autocomplete="off"><button type="button" class="ib" data-do="orlangkah:${k}:1" aria-label="Tambah ${l.toLowerCase()}">+</button></div>` : `<input class="in" id="or-${k}" ${o} value="${esc(v ?? '')}" autocomplete="off">`}</div>`, n = v => v == null ? '' : nf(v);
  return {
    title: id.startsWith('ubah.') ? 'Ubah order' : 'Order baru', body: `<p class="say">Portofolio ${esc(porto().P.nama)}</p><div class="fields dua-">
      <div><label class="label" for="or-side">Beli atau jual</label><select class="in" id="or-side">${opsi([['B', 'Beli'], ['S', 'Jual']], x.side)}</select></div>
      <div><label class="label" for="or-kode">Kode saham</label><input class="in" id="or-kode" list="or-daftar" maxlength="6" placeholder="Misalnya SRYA" value="${esc(x.kode)}" autocomplete="off" autocapitalize="characters"><datalist id="or-daftar">${K('orderdesk').saham.map(s => `<option value="${esc(s.kode)}">${esc(s.nama)}</option>`).join('')}</datalist></div>
      <div class="penuh"><label class="label" for="or-tipe">Tipe</label><select class="in" id="or-tipe">${opsi([['limit', 'Limit, di harga yang ditentukan'], ['open', 'Di harga pembukaan']], x.tipe)}</select></div>
      ${f('px', 'Harga', n(x.px), 'inputmode="numeric"', 1)}${f('lot', 'Lot', n(x.lot), 'inputmode="numeric"', 1)}
      <div class="penuh"><span class="label" id="or-cepat">Isi lot dari porsi NAV</span><div class="seg" role="group" aria-labelledby="or-cepat">${[2, 5, 10, 15, 20].filter(p => p <= porto().P.batas).map(p => `<button type="button" data-do="orporsi:${p}">${p}%</button>`).join('')}</div></div>
      ${f('sl', 'Stop loss', n(x.sl), 'inputmode="numeric"')}${f('tp', 'Take profit', n(x.tp), 'inputmode="numeric"')}
      <div class="penuh"><label class="label" for="or-day">Tanggal eksekusi</label><input class="in" id="or-day" type="date" min="${iso(T)}" value="${iso(x.day)}"></div>
      <div class="penuh"><label class="label" for="or-catatan">Catatan</label><input class="in" id="or-catatan" maxlength="120" value="${esc(x.catatan)}" autocomplete="off"></div></div><div id="or-hit" aria-live="polite">${hitungOrder({ side: x.side, kode: x.kode, tipe: x.tipe, px: x.px, lot: x.lot, sl: x.sl, tp: x.tp, day: x.day }, id).html}</div>`,
    foot: B('Batal', S.stack.length > 1 ? 'pop' : 'close') + B(id.startsWith('ubah.') ? 'Simpan order' : 'Masukkan antrean', 'orkirim:' + id, 'main'),
  };
};
const bacaOrder = () => ({ side: $('or-side').value, kode: $('or-kode').value.trim().toUpperCase(), tipe: $('or-tipe').value, px: keAngka($('or-px').value), lot: keAngka($('or-lot').value), sl: $('or-sl').value.trim() ? keAngka($('or-sl').value) : null, tp: $('or-tp').value.trim() ? keAngka($('or-tp').value) : null, day: $('or-day').value ? idx($('or-day').value) : NaN, catatan: $('or-catatan').value.trim() });
function hitungOrder(o, id) {
  const p = porto(), lama_ = id.startsWith('ubah.') ? awalOrder(id) : null, s = sahamKode(o.kode), punya = p.list.find(x => x.kode === o.kode), lain = p.antre.filter(x => x !== lama_ && x.kode === o.kode), salah = [];
  const n = o.px * o.lot * 100, biaya = n * (o.side === 'B' ? p.P.beli : p.P.jual) / 100, tot = o.side === 'B' ? n + biaya : n - biaya, bebas = p.bebas + (lama_?.side === 'B' ? lama_.px * lama_.lot * 100 * (1 + p.P.beli / 100) : 0);
  const sah = s && o.px > 0 && Number.isInteger(o.lot) && o.lot > 0, bobot = sah ? ((punya?.nilai || 0) + sum(lain.filter(x => x.side === 'B'), x => x.px * x.lot * 100) + (o.side === 'B' ? n : -n)) / p.nav : 0;
  if (!o.kode) salah.push(['kode', 'Isi kode sahamnya dulu']); else if (!s) salah.push(['kode', `Kode ${o.kode} nggak ada di daftar saham`]);
  if (!(o.px > 0)) salah.push(['px', 'Isi harganya dulu']); else if (o.tipe === 'limit' && o.px % fraksi(o.px)) salah.push(['px', `Harga harus kelipatan Rp${fraksi(o.px)}`]);
  if (!(Number.isInteger(o.lot) && o.lot > 0)) salah.push(['lot', 'Isi jumlah lot, bilangan bulat']);
  if (o.sl != null && !(o.sl > 0)) salah.push(['sl', 'Stop loss harus angka']); if (o.tp != null && !(o.tp > 0)) salah.push(['tp', 'Take profit harus angka']);
  if (o.side === 'B' && o.px > 0 && o.sl >= o.px) salah.push(['sl', 'Stop loss harus di bawah harga beli']);
  if (o.side === 'B' && o.px > 0 && o.tp != null && o.tp <= o.px) salah.push(['tp', 'Take profit harus di atas harga beli']);
  if (!(o.day >= T)) salah.push(['day', 'Pilih tanggal hari ini atau sesudahnya']); else if ([0, 6].includes(at(o.day).getUTCDay())) salah.push(['day', 'Bursa tutup di akhir pekan']);
  if (sah && o.side === 'B' && tot > bebas) salah.push(['lot', `Kas bebasnya kurang ${rp(tot - bebas)}`]);
  if (sah && o.side === 'B' && bobot > p.P.batas / 100 + 1e-9) salah.push(['lot', `Lewat batas ${p.P.batas}% per saham`]);
  if (sah && o.side === 'S') { const sisa = (punya?.lot || 0) - sum(lain.filter(x => x.side === 'S'), x => x.lot); if (o.lot > sisa) salah.push(['lot', sisa > 0 ? `Yang bisa dijual cuma ${nf(sisa)} lot` : `Belum punya ${o.kode} yang bisa dijual`]); }
  return { salah, html: sah ? `${facts([['Nilai order', rpx(n)], [`Biaya ${nf(o.side === 'B' ? p.P.beli : p.P.jual, 2)}%`, rpx(biaya)], [o.side === 'B' ? 'Total bayar' : 'Uang diterima', rpx(tot)], ['Bobot setelah order', pc(Math.max(0, bobot))], ['Kas bebas setelah order', rpx(o.side === 'B' ? bebas - tot : bebas)]])}${salah.length ? `<p class="say"><b class="down">${esc(salah[0][1])}.</b></p>` : ''}` : `<p class="bantu">${s ? `${esc(s.nama)}, harga terakhir ${nf(s.harga)}. ` : ''}Isi kode, harga, dan lot buat lihat biayanya.</p>` };
}
Object.assign(ACT, {
  orlangkah(k, d) { const e = $('or-' + k); let v = keAngka(e.value) || (k === 'px' ? sahamKode($('or-kode').value.trim().toUpperCase())?.harga || 0 : 0); if (k === 'px') { const f = fraksi(+d < 0 ? v - 1 : v); v = +d < 0 ? Math.ceil(v / f) * f - f : Math.floor(v / f) * f + f; } else v += +d; e.value = v > 0 ? nf(v) : ''; ubahTiket(); },
  orporsi(n) { const p = porto(), px = keAngka($('or-px').value); if (!(px > 0)) return toast('Isi harganya dulu'); const jual = $('or-side').value === 'S', l = Math.floor(p.nav * n / 100 / (px * 100 * (1 + (jual ? 0 : p.P.beli) / 100))); $('or-lot').value = l > 0 ? nf(l) : ''; ubahTiket(); },
  orkirim(id) {
    const o = bacaOrder(), { salah } = hitungOrder(o, id); for (const e of all('[aria-invalid]', $('insp'))) e.removeAttribute('aria-invalid');
    if (salah.length) { $('or-hit').innerHTML = hitungOrder(o, id).html; const e = $('or-' + salah[0][0]); e.setAttribute('aria-invalid', 'true'); e.focus(); return toast(salah[0][1]); }
    const a = awalOrder(id), isi_ = { ...o, sl: o.sl, tp: o.tp }, pf = S.pf, ubah = id.startsWith('ubah.') && a.id, baru = idBaru('O');
    change(ubah ? 'order.update' : 'order.queue', { ...isi_, day: undefined, tanggal: iso(o.day), portofolio: pf, id: ubah || undefined }, `${ubah ? 'Order diubah' : 'Order masuk antrean'}, ${o.side === 'B' ? 'beli' : 'jual'} ${nf(o.lot)} lot ${o.kode}`, 'Order Desk', () => {
      const d = K('orderdesk'), y = ubah && d.order.find(z => z.id === ubah); if (y) return void Object.assign(y, isi_);
      d.order.push({ id: baru, no: Math.max(0, ...d.order.map(z => z.no)) + 1, pf, status: 'antre', isi: null, sumber: a.sumber, ...isi_ }); if (a.sumber === 'usulan') d.usulan = d.usulan.filter(z => z.id !== id);
    });
  },
});
function ubahTiket() { const id = S.stack.at(-1)?.id; if ($('or-hit') && id) $('or-hit').innerHTML = hitungOrder(bacaOrder(), id).html; }
document.addEventListener('input', e => { if (e.target.id?.startsWith('or-')) { e.target.removeAttribute('aria-invalid'); if (e.target.id === 'or-kode' && !$('or-px').value) { const s = sahamKode(e.target.value.trim().toUpperCase()); if (s) $('or-px').value = nf(s.harga); } ubahTiket(); } });
AKSI['usul.abai'] = r => { const x = K('orderdesk').usulan.find(u => u.id === r); if (x) change('order.skip', { id: r }, `Usulan ${x.kode} diabaikan`, 'Order Desk', () => { const d = K('orderdesk'); d.usulan = d.usulan.filter(u => u.id !== r); }); };
AKSI['porto.kosong'] = pf => change('portfolio.start', { portofolio: pf, model: false }, `${K('orderdesk').porto[pf].nama} dimulai kosong`, 'Order Desk', () => { K('orderdesk').porto[pf].mulai = true; });
AKSI['porto.model'] = pf => { const l = K('orderdesk').model[pf].map(x => [idBaru('O'), ...x]), i = hariBursaDepan(); change('portfolio.start', { portofolio: pf, model: true }, `${K('orderdesk').porto[pf].nama} dimulai, ${l.length} order masuk antrean`, 'Order Desk', () => { const d = K('orderdesk'); d.porto[pf].mulai = true; let no = Math.max(0, ...d.order.map(z => z.no)); for (const [id, kode, lot, px] of l) d.order.push({ id, no: ++no, pf, side: 'B', kode, tipe: 'limit', px, lot, day: i, status: 'antre', sumber: 'model', sl: null, tp: null, catatan: '', isi: null }); }); };

/* ================= Desk Brief ================= */
const FAKTOR = [['foreign', 'Arus asing'], ['breadth', 'Keluasan pasar'], ['momentum', 'Momentum'], ['volatility', 'Volatilitas'], ['sector', 'Rotasi sektor']];
const PENGGERAK = ['Flow / Liquidity', 'Macro / Rate', 'Market Internals', 'Sector Rotation', 'Earnings', 'Policy / Risk'];
const OPSIONAL = ['Financial Data & Ratio bulanan (.xlsx)', 'IHSG historis (.csv)', 'PDF riset harian buat bahan draft AI', 'Data makro (PDB, inflasi, M2, kurs dan flow)'];
const nadaSkor = s => s < 44 ? 'down' : s < 53 ? 'warn' : 'up';
KEL.deskbrief = {
  label: 'Desk Brief', ket: 'Unggah data harian, cek skor regime, lalu terbitkan narasinya.',
  judul(d) { const n = d.rows.filter(x => x.status === 'draft').length, k = Object.values(d.hariIni).filter(x => !x).length; return n ? `Brief ${tgl(d.rows.find(x => x.status === 'draft').day)} belum terbit` : k ? `${k} data hari ini belum diunggah` : 'Brief terakhir sudah terbit'; },
  alat: () => csvBtn('l.deskbrief') + B(ic('import') + 'Unggah data', 'open:form:deskdata', 'main'),
  angka(d) { const x = d.rows[0] || {}, y = d.rows[1]; return [['Skor regime', x.skor ?? '-', x.day == null ? 'belum ada brief' : `${esc(x.label)}, ${tgl(x.day)}`], ['Dari hari sebelumnya', y ? `<span class="${x.skor >= y.skor ? 'up' : 'down'}">${sg(x.skor - y.skor, nf)}</span>` : '-', y ? `sebelumnya ${y.skor}` : 'belum ada pembanding'], ['Data wajib hari ini', `${Object.values(d.hariIni).filter(Boolean).length} dari 2`, 'ringkasan saham dan arus asing'], ['Belum terbit', nf(d.rows.filter(r => r.status === 'draft').length), 'masih draft']]; },
  isi: d => grid(sec('Data hari ini', 'Harga dan volatilitas masuk otomatis.', `<ul class="checks">${[['ringkasan', 'Ringkasan Saham (.xlsx)', 'Buat keluasan pasar dan rotasi sektor'], ['flow', 'Foreign Flow (.xlsx)', 'Buat arus asing dan nilai transaksi']].map(([k, l, p]) => `<li class="${d.hariIni[k] ? '' : 'no'}">${ic(d.hariIni[k] ? 'check' : 'need')}<span>${l}</span><small>${d.hariIni[k] ? esc(d.hariIni[k]) : p}</small></li>`).join('')}</ul>${B(Object.values(d.hariIni).every(Boolean) ? 'Unggah ulang' : 'Unggah sekarang', 'open:form:deskdata', 'penuh')}<h4 class="anak">Nggak wajib</h4><ul class="polos-">${OPSIONAL.map(x => `<li>${esc(x)}</li>`).join('')}</ul>${B('Unggah data tambahan', 'open:form:desktambah', 'penuh')}`, '', 'w4 pendek'), polos(daftar('deskbrief'), 'w8')),
};
L.deskbrief = {
  satuan: 'brief', hint: 'Cari judul atau regime', data: () => K('deskbrief').rows, cari: x => `${x.judul} ${x.label} ${tglx(x.day)}`,
  tab: { opsi: () => [['semua', 'Semua'], ['draft', 'Draft'], ['published', 'Terbit']], ...cbg(x => x.status) },
  kolom: [{ l: 'Tanggal', v: x => tglx(x.day).replace(/ \d{4}$/, ''), sub: x => esc(x.judul), s: x => x.day }, { l: 'Regime', v: x => `<b class="${nadaSkor(x.skor)}">${x.skor}</b> ${esc(x.label)}`, s: x => x.skor, w: 1 }, { l: 'Status', hp: '', v: x => tag(x.status === 'draft' ? 'Draft' : 'Terbit', x.status === 'draft' ? 'warn' : 'up'), s: x => x.status }, { l: 'Diterbitkan', drop: 1, v: x => x.terbit == null ? '-' : tglJam(x.terbit, x.jam), s: x => x.terbit }],
  detail: x => ({
    title: tglx(x.day), lebar: true, body: `<div><p class="big ${nadaSkor(x.skor)}">${x.skor} dari 100</p><p>${esc(x.label)}</p></div><div><h3>Rincian perhitungan</h3><div class="bars">${FAKTOR.map(([k, l]) => bar(l, nf(x[k]), x[k] / 100, { full: 1 })).join('')}</div></div>
      <article class="naskah" aria-label="Pratinjau brief"><h4>${esc(x.judul)}</h4>${[['Baca pasar', x.baca], ['Artinya', x.arti], ['Yang dilakukan', x.aksi]].map(([h, p]) => `<p><b>${h}.</b> ${esc(p)}</p>`).join('')}${x.dorong ? `<p class="src">${Object.entries(x.dorong).filter(e => e[1]).map(([k, v]) => `${esc(k)} ${esc(v.toLowerCase())}`).join(', ')}</p>` : ''}</article>`,
    foot: B('Hapus', 'push:yakin:hapus.deskbrief:' + x.id, 'bad') + B('Edit narasi', 'push:form:narasi:' + x.id) + (x.status === 'draft' ? B('Terbitkan', 'kel:brief.terbit:' + x.id, 'main') : B('Jadikan draft', 'kel:brief.tarik:' + x.id)),
  }),
  kosong: ['Belum ada brief', 'Unggah data harian dulu, skornya dihitung otomatis.'],
};
bisaHapus('deskbrief', 'brief', 'hilang dari situs dan dari riwayat skor.', buangBaris('deskbrief'));
AKSI['brief.terbit'] = r => change('brief.publish', { id: r }, `Brief ${tgl(cariBaris('deskbrief', r).day)} terbit`, 'Desk Brief', () => ubahBaris('deskbrief', r, { status: 'published', terbit: T, jam: jamKini() }));
AKSI['brief.tarik'] = r => change('brief.unpublish', { id: r }, `Brief ${tgl(cariBaris('deskbrief', r).day)} balik jadi draft`, 'Desk Brief', () => ubahBaris('deskbrief', r, { status: 'draft', terbit: null, jam: '' }));
F.deskdata = {
  judul: () => 'Unggah data harian', tombol: 'Unggah dan hitung', ambil: () => null, pesan: 'Setelah dua file ini masuk, skor regime hari itu dihitung dan briefnya dibuat sebagai draft.',
  isi: [{ k: 'day', l: 'Tanggal data', t: 'date', w: 1, d: T }, { k: 'ringkasan', l: 'Ringkasan Saham', t: 'file', w: 1, accept: '.xlsx', h: 'File .xlsx dari situs BEI' }, { k: 'flow', l: 'Foreign Flow', t: 'file', w: 1, accept: '.xlsx', h: 'File .xlsx, nilai beli dan jual asing' }],
  cek: v => v.day > T ? ['day', 'Tanggalnya belum lewat'] : [0, 6].includes(at(v.day).getUTCDay()) ? ['day', 'Bursa tutup di akhir pekan'] : null,
  simpan: v => { const id = idBaru('B'); return { nama: 'brief.upload', data: { tanggal: iso(v.day), file: [...v.ringkasan, ...v.flow] }, pesan: `Data ${tgl(v.day)} masuk, brief dibuat sebagai draft`, jenis: 'Desk Brief', fn: () => { const d = K('deskbrief'); if (v.day === T) d.hariIni = { ringkasan: v.ringkasan[0], flow: v.flow[0] }; if (!d.rows.some(x => x.day === v.day)) { d.rows.push({ ...d.rows[0], id, day: v.day, status: 'draft', terbit: null, jam: '', judul: `Brief ${tgl(v.day)}, narasi belum ditulis`, baca: 'Belum ditulis.', arti: 'Belum ditulis.', aksi: 'Belum ditulis.', dorong: null }); d.rows.sort((a, b) => b.day - a.day); } } }; },
};
F.desktambah = {
  judul: () => 'Unggah data tambahan', tombol: 'Unggah', ambil: () => null,
  isi: [{ k: 'jenis', l: 'Jenis data', t: 'select', o: OPSIONAL }, { k: 'file', l: 'File', t: 'file', w: 1, multi: 1, accept: '.xlsx,.csv,.pdf', h: '.xlsx, .csv, atau .pdf' }],
  simpan: v => ({ nama: 'brief.extra', pesan: `${v.file.length} file tambahan diunggah`, jenis: 'Desk Brief', fn: () => {} }),
};
F.narasi = {
  judul: x => `Narasi ${tgl(x.day)}`, ambil: r => cariBaris('deskbrief', r), lebar: true,
  isi: x => [{ k: 'judul', l: 'Judul', w: 1, max: 90 }, { k: 'baca', l: 'Baca pasar', t: 'area', w: 1, h: 'Apa yang terjadi hari itu' }, { k: 'arti', l: 'Artinya', t: 'area', w: 1, r: 3 }, { k: 'aksi', l: 'Yang dilakukan', t: 'area', w: 1, r: 3 }, { t: 'judul', l: 'Penggerak pasar dan dampaknya' }, ...PENGGERAK.map((p, i) => ({ k: 'g' + i, l: p, t: 'select', s: 1, kosong: 'Nggak disebut', o: [['HIGH', 'Tinggi'], ['MEDIUM', 'Sedang'], ['LOW', 'Rendah']], d: x.dorong?.[p] })), { k: 'radar', l: 'Saham di radar', p: 'SRYA, NMPL', d: x.radar || '', h: 'Pisahkan dengan koma' }],
  simpan: (v, x) => ({ nama: 'brief.update', data: { id: x.id, ...v }, pesan: 'Narasi disimpan', jenis: 'Desk Brief', fn: () => ubahBaris('deskbrief', x.id, { judul: v.judul, baca: v.baca, arti: v.arti, aksi: v.aksi, radar: v.radar, dorong: Object.fromEntries(PENGGERAK.map((p, i) => [p, v['g' + i]])) }) }),
};

/* ================= Katalog riset dan artikel =================
   Baris datang dari antrean redaksi dan konten yang sudah terbit, jadi review, jadwal, dan daftarnya ada di satu halaman. */
const STATUS_TULIS = { pending: ['Nunggu persetujuan', 'warn'], jadwal: ['Terjadwal', ''], draft: ['Draft', ''], ditolak: ['Perlu revisi', 'down'], terbit: ['Terbit', 'up'] };
const LENCANA = ['Insight', 'Analisis Makro', 'Analisis Pasar', 'Deep Dive', 'Corporate History', 'Bedah Pubex', 'Konglomerat Story', 'Thematic Research', 'Analisis Komoditas'];
const KATEGORI = ['Analisis Saham', 'Makro & Ekonomi', 'Sektor & Industri', 'Edukasi', 'Strategi Investasi', 'Aksi Korporasi', 'Market Insight'];
const TIPE_RISET = ['Equity Research', 'Thematic Research', 'Industry Research', 'Sector Research', 'Makro Research'];
const REK = ['BUY', 'HOLD', 'SELL'];
const acak = s => [...s].reduce((h, c) => (h * 33 + c.charCodeAt(0)) % 9973, 7);
function tulisan(t) {
  const u = K(t === 'r' ? 'katalog' : 'artikel'), info = x => { const h = acak(x.id + 'z'), k = t === 'r' ? kodeTulisan(x.id, x.cat) : ''; return { ...x, kode: k, rek: k ? rekRiset(k) : '', tipe: k ? 'Equity Research' : TIPE_RISET[1 + h % 4], format: h % 4 ? 'HTML interaktif' : 'PDF', lencana: h % 2 ? LENCANA[h % 9] : '', pilihan: h % 11 === 0, ...u.ubah[x.id] }; };
  return [...D.queue.filter(q => q.t === t).map(q => ({ id: q.id, naskah: true, judul: q.title, cat: q.cat, penulis: q.author, status: q.status, day: q.tayang ?? T - q.umur })), ...D.contents.filter(c => c.t === t && !u.hapus.includes(c.id)).map(c => ({ id: c.id, judul: c.title, cat: c.cat, penulis: c.author, status: 'terbit', day: c.day }))].map(info).sort((a, b) => b.day - a.day);
}
const asal = n => n === 'Tim Avenir' ? 'Tim internal' : 'Mitra';
const tabTulis = { opsi: () => [['semua', 'Semua'], ['pending', 'Nunggu persetujuan'], ['terbit', 'Terbit'], ['jadwal', 'Terjadwal'], ['ditolak', 'Perlu revisi'], ['draft', 'Draft']], ...cbg(x => x.status) };
/* Selama ada yang nunggu persetujuan, itu yang tampil duluan */
const tabTulisan = t => ({ ...tabTulis, awal: () => pendingTulis(t) ? 'pending' : 'semua' });
const saringPenulis = { k: 'asal', l: 'Semua penulis', o: () => ['Mitra', 'Tim internal'], cocok: (x, v) => asal(x.penulis) === v };
const massalTulis = menu => [{ k: 'setuju', l: 'Setujui', c: 'main', boleh: x => x.status === 'pending', lakukan: l => { const ids = l.map(x => x.id); change('article.approve', { ids, tanggal: iso(T) }, `${ids.length} tulisan disetujui dan terbit`, 'Konten', () => { for (const id of ids) { const q = naskah(id); if (q) { q.status = 'terbit'; q.tayang = T; q.umur = 0; } } }); } }, { k: 'hapus', l: 'Hapus', c: 'bad', lakukan: l => openD('yakin', `hapus.${menu}:${l.map(x => x.id).join(',')}`) }];
const hapusTulis = menu => ids => { D.queue = D.queue.filter(q => !ids.includes(q.id)); K(menu).hapus.push(...ids.filter(i => con(i))); };
const judulTulis = l => { const n = l.filter(x => x.status === 'pending').length; return n ? `${n} tulisan nunggu persetujuan` : `${nf(l.filter(x => x.status === 'terbit').length)} tulisan sudah terbit`; };
const figsTulis = t => { const id = t === 'r' ? 'katalog' : 'artikel', l = tulisan(t), n = s => l.filter(x => x.status === s).length, v = l.filter(x => !x.naskah).map(x => con(x.id)); return [['Terbit', nf(n('terbit')), 'tampil di situs', `kelist:${id}:terbit`], ['Nunggu persetujuan', nf(n('pending')), n('ditolak') ? `${n('ditolak')} lagi perlu revisi` : 'nggak ada yang perlu revisi', `kelist:${id}:pending`], ['Draft dan terjadwal', nf(n('draft') + n('jadwal')), `${n('jadwal')} sudah ada jadwalnya`], ['Tayangan 30 hari', nf(sum(v, c => D.views(c, T - 29, T))), 'dari yang masih terbit']]; };
const detailTulis = (menu, t) => x => ({
  title: t === 'r' ? 'Riset' : 'Artikel', body: `<div><p class="jdl">${esc(x.judul)}</p><p class="say" style="margin-top:4px;color:var(--mute)">${esc(x.penulis)}, ${asal(x.penulis).toLowerCase()} <span class="lbl">Premium</span></p></div>${facts([['Status', tag(...STATUS_TULIS[x.status])], [x.status === 'terbit' ? 'Terbit' : x.status === 'jadwal' ? 'Dijadwalkan' : 'Diubah', thn(x.day)], ...(t === 'r' ? [['Sektor', esc(x.cat)], ['Kode emiten', esc(x.kode || '-')], ['Rekomendasi', esc(x.rek || 'Tanpa rekomendasi')], ['Tipe', esc(x.tipe)], ['Format', x.format]] : [['Kategori', esc(x.cat)], ['Badge', esc(x.lencana || '-')], ['Pilihan editor', x.pilihan ? 'Ya' : 'Tidak']])])}<button type="button" class="link" data-do="push:${x.naskah ? 'art' : 'content'}:${esc(x.id)}">${x.naskah ? 'Review isian dan naskahnya' : 'Lihat tayangan dan pembacanya'}</button><p class="src">Tombol Buka di editor: ${KOSONG.charAt(0).toLowerCase() + KOSONG.slice(1)}</p>`,
  foot: tombolHapus(menu, x) + B('Edit cepat', `push:form:cepat${t}:${x.id}`) + keForm(t, 'Buka di editor', 'btn main'),
});
const statusTulis = x => { const q = x.naskah && x.status !== 'terbit' && naskah(x.id), ok = q && SYARAT(q).filter(y => y[0]).length; return tag(...STATUS_TULIS[x.status]) + (q ? `<small class="${ok === 5 ? 'up' : 'warn'}">${ok} dari 5 syarat</small>` : ''); };
const bukaTulis = menu => x => x.naskah ? 'open:art:' + x.id : `open:k:${menu}:${x.id}`;
/* Bagian bawah panel review. Cuma ada kalau dibuka dari halamannya, karena datanya dimuat di sana. */
const lainnyaTulis = q => { const menu = q.t === 'r' ? 'katalog' : 'artikel', x = K(menu) && cariBaris(menu, q.id); return x ? `<div><h3>Data tulisan</h3>${facts(q.t === 'r' ? [['Kode emiten', esc(x.kode || '-')], ['Rekomendasi', esc(x.rek || 'Tanpa rekomendasi')], ['Tipe', esc(x.tipe)], ['Format', x.format]] : [['Badge', esc(x.lencana || '-')], ['Pilihan editor', x.pilihan ? 'Ya' : 'Tidak']])}<div class="alat" style="margin:12px 0 0">${B('Edit cepat', `push:form:cepat${q.t}:${q.id}`)}${B('Hapus', `push:yakin:hapus.${menu}:${q.id}`, 'bad')}</div></div>` : ''; };
KEL.katalog = { label: 'Katalog Riset', ket: 'Semua riset, dari draft, review, sampai terbit. Ditulis di editor dan otomatis premium.', judul: () => judulTulis(tulisan('r')), alat: () => csvBtn('l.katalog') + keForm('r', ic('plus') + 'Tambah riset', 'btn main'), angka: () => figsTulis('r'), atas: () => jadwalTerbit('r'), isi: () => grid(polos(daftar('katalog'))) };
L.katalog = {
  satuan: 'riset', hint: 'Cari judul, kode, atau penulis', data: () => tulisan('r'), cari: x => `${x.judul} ${x.kode} ${x.penulis}`, tab: tabTulisan('r'),
  saring: [saringPenulis, { k: 'rek', l: 'Rekomendasi', o: () => [...REK, ['-', 'Tanpa rekomendasi']], cocok: (x, v) => (x.rek || '-') === v }], massal: massalTulis('katalog'), detail: detailTulis('katalog', 'r'), buka: bukaTulis('katalog'),
  kolom: [{ l: 'Judul', v: x => x.judul, sub: x => `${esc(x.penulis)}, ${asal(x.penulis).toLowerCase()}`, s: x => x.judul }, { l: 'Kode', v: x => esc(x.kode || '-'), s: x => x.kode || null }, { l: 'Rekomendasi', hp: '', v: x => x.rek ? `<span class="${{ BUY: 'up', SELL: 'down' }[x.rek] || ''}">${esc(x.rek)}</span>` : '<span class="mt">Tanpa</span>', s: x => x.rek || null }, { l: 'Tipe', drop: 1, v: x => esc(x.tipe), s: x => x.tipe }, { l: 'Status', hp: '', v: statusTulis, s: x => x.status }, { l: 'Tanggal', v: x => tgl(x.day), s: x => x.day }],
  kosong: ['Belum ada riset', 'Riset pertama ditulis di editor.'],
};
bisaHapus('katalog', 'riset', 'nggak tampil lagi di katalog. Data tayangannya tetap ada di laporan.', hapusTulis('katalog'));
F.cepatr = { judul: () => 'Edit cepat', ambil: r => cariBaris('katalog', r), isi: [{ k: 'kode', l: 'Kode emiten', s: 1, max: 6, besar: 1, h: 'Kosongkan kalau bukan satu emiten' }, { k: 'rek', l: 'Rekomendasi', t: 'select', s: 1, kosong: 'Tanpa rekomendasi', o: REK }, { k: 'tipe', l: 'Tipe riset', t: 'select', o: TIPE_RISET }, { k: 'cover', l: 'Ganti cover', t: 'file', icon: 'img', accept: '.jpg,.jpeg,.png,.webp', h: 'JPG atau PNG. Kosongkan kalau nggak diganti' }], cek: v => v.rek && !v.kode ? ['kode', 'Rekomendasi butuh kode emiten'] : null, simpan: (v, x) => simpanCepat('katalog', x, { kode: v.kode, rek: v.rek, tipe: v.tipe }, v) };
KEL.artikel = { label: 'Artikel Edukasi', ket: 'Semua artikel, dari draft, review, sampai terbit. Ditulis di editor dan otomatis premium.', judul: () => judulTulis(tulisan('a')), alat: () => csvBtn('l.artikel') + keForm('a', ic('plus') + 'Tulis artikel', 'btn main'), angka: () => figsTulis('a'), atas: () => jadwalTerbit('a'), isi: () => grid(polos(daftar('artikel'))) };
L.artikel = {
  satuan: 'artikel', hint: 'Cari judul, kategori, atau penulis', data: () => tulisan('a'), cari: x => `${x.judul} ${x.cat} ${x.penulis} ${x.lencana}`, tab: tabTulisan('a'),
  saring: [saringPenulis, { k: 'cat', l: 'Semua kategori', o: () => [...new Set(tulisan('a').map(x => x.cat))].sort(), cocok: (x, v) => x.cat === v }], massal: massalTulis('artikel'), detail: detailTulis('artikel', 'a'), buka: bukaTulis('artikel'),
  kolom: [{ l: 'Judul', v: x => x.judul, sub: x => `${esc(x.penulis)}, ${asal(x.penulis).toLowerCase()}${x.lencana ? `. ${esc(x.lencana)}` : ''}`, s: x => x.judul }, { l: 'Kategori', hp: '', v: x => esc(x.cat), s: x => x.cat }, { l: 'Pilihan editor', v: x => `<button type="button" class="bintang" data-do="kel:pilihan:${esc(x.id)}" aria-pressed="${x.pilihan}" aria-label="Pilihan editor, ${esc(x.judul)}">${ic('star')}</button>`, s: x => x.pilihan ? 0 : 1, c: x => x.pilihan ? 'ya' : 'tidak' }, { l: 'Status', hp: '', v: statusTulis, s: x => x.status }, { l: 'Tanggal', v: x => tgl(x.day), s: x => x.day }],
  kosong: ['Belum ada artikel', 'Artikel pertama ditulis di editor.'],
};
bisaHapus('artikel', 'artikel', 'nggak tampil lagi di situs. Data tayangannya tetap ada di laporan.', hapusTulis('artikel'));
F.cepata = { judul: () => 'Edit cepat', ambil: r => cariBaris('artikel', r), isi: x => [{ k: 'cat', l: 'Kategori', t: 'select', s: 1, o: [...new Set([...KATEGORI, x.cat])] }, { k: 'lencana', l: 'Badge', t: 'select', s: 1, kosong: 'Tanpa badge', o: LENCANA }, { k: 'cover', l: 'Ganti cover', t: 'file', icon: 'img', accept: '.jpg,.jpeg,.png,.webp', h: 'JPG atau PNG. Kosongkan kalau nggak diganti' }, { k: 'pilihan', l: 'Pilihan editor', t: 'switch' }], simpan: (v, x) => simpanCepat('artikel', x, { cat: v.cat, lencana: v.lencana, pilihan: v.pilihan }, v) };
const simpanCepat = (menu, x, isi_, v) => ({ nama: 'article.quick', data: { id: x.id, ...v }, pesan: 'Perubahan disimpan', jenis: 'Konten', fn: () => { const u = K(menu); u.ubah[x.id] = { ...u.ubah[x.id], ...isi_ }; const q = naskah(x.id); if (q && isi_.cat) q.cat = isi_.cat; } });
AKSI.pilihan = r => { const x = cariBaris('artikel', r), v = !x.pilihan; change('article.pick', { id: r, pilihan: v }, v ? 'Masuk pilihan editor' : 'Keluar dari pilihan editor', 'Konten', () => { const u = K('artikel'); u.ubah[r] = { ...u.ubah[r], pilihan: v }; }); };

/* ================= News ================= */
const SENTIMEN = [['neutral', 'Netral'], ['positive', 'Positif'], ['negative', 'Negatif']];
/* Berita yang tanggalnya belum lewat belum tampil di situs */
const stBerita = x => x.status === 'published' && x.day > T ? 'jadwal' : x.status, tagBerita = x => tag(...{ draft: ['Draft', 'warn'], jadwal: ['Terjadwal', ''], published: ['Terbit', 'up'] }[stBerita(x)]);
KEL.news = {
  label: 'News', ket: 'Berita pasar yang tampil di situs. Berita utama muncul paling atas di halaman depan. Ditulis di editor.',
  judul: d => { const n = d.rows.filter(x => x.status === 'draft').length; return `${nf(d.rows.filter(x => stBerita(x) === 'published' && x.day >= T - 6).length)} berita terbit minggu ini${n ? `, ${n} masih draft` : ''}`; },
  alat: () => csvBtn('l.news') + keForm('n', ic('plus') + 'Tulis berita', 'btn main'),
  angka: d => [['Terbit', nf(d.rows.filter(x => stBerita(x) === 'published').length), 'di daftar ini', 'kelist:news:published'], ['Draft', nf(d.rows.filter(x => x.status === 'draft').length), (n => n ? `${n} lagi terjadwal` : 'belum tampil')(d.rows.filter(x => stBerita(x) === 'jadwal').length), 'kelist:news:draft'], ['Berita utama', nf(d.rows.filter(x => x.utama).length), 'di halaman depan'], ['Premium', nf(d.rows.filter(x => x.tipe === 'Premium').length), 'cuma buat member']],
  isi: () => grid(polos(daftar('news'))),
};
const statusBerita = (l, st) => { const ids = l.map(x => x.id); change('news.status', { ids, status: st }, `${ids.length} berita ${st === 'published' ? 'terbit' : 'jadi draft'}`, 'News', () => ids.forEach(i => ubahBaris('news', i, { status: st }))); };
L.news = {
  satuan: 'berita', hint: 'Cari judul atau kategori', data: () => K('news').rows, cari: x => `${x.judul} ${x.kat} ${x.penulis}`,
  tab: { opsi: () => [['semua', 'Semua'], ['published', 'Terbit'], ['jadwal', 'Terjadwal'], ['draft', 'Draft']], ...cbg(stBerita) },
  saring: [{ k: 'tipe', l: 'Semua tipe', o: () => ['Gratis', 'Premium'], cocok: (x, v) => x.tipe === v }, { k: 'kat', l: 'Semua kategori', o: () => K('news').kategori, cocok: (x, v) => x.kat === v }],
  massal: [{ k: 'terbit', l: 'Terbitkan', c: 'main', boleh: x => x.status === 'draft', lakukan: l => statusBerita(l, 'published') }, { k: 'draft', l: 'Jadikan draft', boleh: x => x.status === 'published', lakukan: l => statusBerita(l, 'draft') }, { k: 'hapus', l: 'Hapus', c: 'bad', lakukan: l => openD('yakin', 'hapus.news:' + l.map(x => x.id).join(',')) }],
  kolom: [{ l: 'Judul', v: x => x.judul, sub: x => `${esc(x.media)}, ${esc(x.penulis)}`, s: x => x.judul }, { l: 'Kategori', hp: '', v: x => esc(x.kat), s: x => x.kat }, { l: 'Tipe', hp: '', v: x => x.tipe === 'Premium' ? '<span class="lbl">Premium</span>' : 'Gratis', s: x => x.tipe }, { l: 'Berita utama', v: x => `<button type="button" class="bintang" data-do="kel:news.utama:${esc(x.id)}" aria-pressed="${x.utama}" aria-label="Berita utama, ${esc(x.judul)}">${ic('star')}</button>`, s: x => x.utama ? 0 : 1, c: x => x.utama ? 'ya' : 'tidak' }, { l: 'Status', hp: '', v: tagBerita, s: stBerita }, { l: 'Tanggal', v: x => tglJam(x.day, x.jam), s: x => x.day + parseFloat(x.jam) / 100 }],
  detail: x => ({ title: 'Berita', body: `<div><p class="jdl">${esc(x.judul)}</p><p class="say" style="margin-top:4px;color:var(--mute)">${esc(x.media)}, ${esc(x.penulis)}</p></div>${facts([['Status', tagBerita(x)], ['Tanggal', `${thn(x.day)}, ${esc(x.jam)}`], ['Kategori', esc(x.kat)], ['Sentimen', esc(SENTIMEN.find(s => s[0] === x.sentimen)?.[1] || '-')], ['Tipe', esc(x.tipe)], ['Berita utama', x.utama ? 'Ya' : 'Tidak']])}<article class="naskah"><p>${esc(x.ringkas)}</p><p class="src">${esc(x.isi)}</p></article><p class="src">Judul, isi, jadwal, akses, cover, dan SEO diubah di editor. ${KOSONG}</p>`, foot: tombolHapus('news', x) + (x.status === 'draft' ? B('Terbitkan', 'kel:news.terbit:' + x.id) : B('Jadikan draft', 'kel:news.draft:' + x.id)) + keForm('n', 'Buka di editor', 'btn main', x.id) }),
  kosong: ['Belum ada berita', 'Tekan tombol di atas buat menulis berita pertama.'],
};
bisaHapus('news', 'berita', 'hilang dari situs. Link yang sudah dibagikan jadi nggak kebuka.', buangBaris('news'));
AKSI['news.terbit'] = r => statusBerita([{ id: r }], 'published'); AKSI['news.draft'] = r => statusBerita([{ id: r }], 'draft');
AKSI['news.utama'] = r => { const v = !cariBaris('news', r).utama; change('news.feature', { id: r, utama: v }, v ? 'Jadi berita utama' : 'Bukan berita utama lagi', 'News', () => ubahBaris('news', r, { utama: v })); };
/* Baris contoh diubah ke nama kolom tabel news, sesuai yang dibaca form */
function titipBerita(id) {
  const x = K('news') && cariBaris('news', id); if (!x) return;
  const baris = { id: x.id, title: x.judul, slug: x.judul.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, ''), category: x.kat, source: x.media, source_url: x.link || '', excerpt: x.ringkas, content: `<p>${esc(x.isi)}</p>`, cover_image: null, sentiment: x.sentimen, published_at: `${iso(x.day)}T${x.jam.replace('.', ':')}:00+07:00`, status: x.status, is_featured: x.utama ? 1 : 0, is_paid: x.tipe === 'Premium' ? 1 : 0 };
  try { localStorage.setItem('avenir-buka-news', JSON.stringify(baris)); } catch { /* mode privat */ }
}

/* ================= Pembayaran ================= */
const barisBayar = () => [...D.pendings.map(p => ({ id: p.id, st: 'tunggu', m: p.m, pkg: p.pkg, n: p.nominal, day: T - Math.floor((p.jam + 14.3) / 24), jam: p.jam, sampai: Math.max(mem(p.m).until, T) + pkgOf(p.pkg).days, beda: selisih(p) })), ...D.ditolak.map(p => ({ id: 'tolak|' + p.id, st: 'tolak', m: p.m, pkg: p.pkg, n: p.nominal, day: p.day, alasan: p.alasan, no: p.id })), ...[...D.payments].reverse().map(p => ({ id: `${p.m}|${p.day}`, st: 'cocok', m: p.m, pkg: p.pkg, n: uang(p), day: p.day, sampai: p.until, harga: p.price }))];
const STATUS_BAYAR = { tunggu: ['Nunggu dicek', 'warn'], cocok: ['Terverifikasi', 'up'], tolak: ['Ditolak', 'down'] };
KEL.pembayaran = {
  label: 'Pembayaran', ket: 'Cocokkan bukti transfer dengan harga paket. Akses member langsung aktif setelah diverifikasi.',
  judul: () => D.pendings.length ? `${D.pendings.length} transfer nunggu dicek` : 'Semua transfer sudah dicek',
  alat: () => { const n = D.pendings.filter(p => p.harga === p.nominal).length; return csvBtn('l.pembayaran') + (n > 1 ? B(`Verifikasi ${n} yang cocok`, 'verifyall', 'main') : ''); },
  angka: () => { const l = D.payments.filter(p => p.day >= awalBulan); return [['Nunggu dicek', nf(D.pendings.length), rp(sum(D.pendings, p => p.nominal)), 'kelist:pembayaran:tunggu'], ['Nominalnya beda', nf(D.pendings.filter(p => p.harga !== p.nominal).length), 'perlu dilihat satu-satu'], ['Masuk bulan ini', rp(sum(l, uang)), `${l.length} pembayaran`], ['Ditolak', nf(D.ditolak.length), 'sudah dikabari alasannya', 'kelist:pembayaran:tolak']]; },
  isi: () => grid(polos(daftar('pembayaran'))),
};
L.pembayaran = {
  satuan: 'pembayaran', hint: 'Cari nama atau nomor transaksi', data: barisBayar, cari: x => `${mem(x.m).name} ${x.m} ${x.no || x.id}`,
  tab: { opsi: () => [['tunggu', 'Nunggu dicek'], ['cocok', 'Terverifikasi'], ['tolak', 'Ditolak'], ['semua', 'Semua']], ...cbg(x => x.st) },
  saring: [{ k: 'pkg', l: 'Semua paket', o: () => D.packages.map(p => [p.id, p.name]), cocok: (x, v) => x.pkg === v }], buka: x => x.st === 'tunggu' ? 'open:pay:' + x.id : 'open:k:pembayaran:' + x.id,
  kolom: [{ l: 'Member', v: x => mem(x.m).name, sub: x => esc(x.m), s: x => mem(x.m).name }, { l: 'Jumlah', num: 1, v: x => `${rpx(x.n)}${x.beda?.kata ? ` <span class="warn">${x.beda.kata}</span>` : ''}`, s: x => x.n }, { l: 'Paket', hp: '', v: x => esc(pkgOf(x.pkg).name), s: x => pkgOf(x.pkg).name }, { l: 'Masuk', v: x => x.jam != null ? `${esc(x.jam)} jam lalu` : thn(x.day), s: x => x.day }, { l: 'Akses sampai', v: x => x.sampai ? thn(x.sampai) : '-', s: x => x.sampai ?? null }, { l: 'Status', hp: '', v: x => tag(...STATUS_BAYAR[x.st]), s: x => x.st }],
  detail: x => ({ title: x.st === 'tolak' ? 'Transfer ditolak' : 'Pembayaran', body: `<div><p class="big">${rpx(x.n)}</p><p>${esc(mem(x.m).name)}, ${esc(x.m)}</p></div><div class="proof">${ic('img')}<span>Bukti transfer tampil di sini</span></div>${facts([['Status', tag(...STATUS_BAYAR[x.st])], ['Paket', esc(pkgOf(x.pkg).name)], ['Durasi', `${pkgOf(x.pkg).days} hari`], [x.st === 'tolak' ? 'Ditolak' : 'Diverifikasi', thn(x.day)], ...(x.sampai ? [['Akses sampai', thn(x.sampai)]] : []), ...(x.alasan ? [['Alasan', esc(x.alasan)]] : [])])}`, foot: B('Lihat member', 'push:member:' + x.m) }),
  kosong: ['Belum ada pembayaran', 'Transfer dari member muncul di sini.'],
};
